# Dokumentasi JANETA Scraper

> Dokumentasi ini mengikuti implementasi pada branch `feature/ont-snapshot-lifecycle` (PR #5). Branch ini berisi perubahan lifecycle snapshot yang masih menunggu merge ke `main`. Jalankan migrasi dan uji ke OLT produksi secara terencana sebelum mengaktifkannya.

## 1. Tujuan dan ruang lingkup

JANETA Scraper mengambil inventaris ONT langsung dari OLT Huawei MA5800 melalui SSH, lalu menyimpan kondisi inventaris terbaru ke database utama JANETA.

Prinsip desain:

- `ont_snapshots` adalah **inventaris ONT aktif/terdaftar di OLT**, bukan tabel log setiap kali scraping.
- Identitas ONT menggunakan `serial_number` yang unik secara global.
- Perubahan posisi F/S/P/ONT atau perpindahan antar-OLT memperbarui record berdasarkan serial number yang sama.
- ONT yang tidak ditemukan pada port yang berhasil dipindai dipindahkan ke `ont_snapshot_histories`.
- Port gagal atau tidak dipindai tidak boleh menjadi bukti bahwa ONT hilang.
- ONT dengan status LOS/offline tetap berada di `ont_snapshots` selama masih terdaftar pada OLT.
- Bulk scheduler mengambil **ONT Summary**. Pengambilan optical RX/TX dan WAN bukan bagian dari bulk scheduler.
- Proses scraper berjalan sinkron tanpa Laravel Queue.

Scraper berbeda dari ONT Lookup interaktif. Lookup dapat melakukan pembacaan detail per ONT dan data optical/WAN secara on-demand, sedangkan bulk scheduler menjaga inventaris ringkas tetap mutakhir.

## 2. Arsitektur

Komponen utama:

| Komponen | Lokasi | Tanggung jawab |
|---|---|---|
| Scheduler | `routes/console.php` | Menjalankan bulk scrape seluruh OLT aktif setiap menit. |
| CLI command | `app/Console/Commands/ScrapeOltCommand.php` | Menjalankan scrape satu OLT atau seluruh OLT. |
| Orkestrator | `app/Scraper/ScrapeManager.php` | Lock, sesi SSH, pencatatan run, penyimpanan, dan rekonsiliasi snapshot. |
| Driver Huawei | `app/Scraper/Huawei/HuaweiMa5800Scraper.php` | Menjalankan perintah Huawei dan mem-parsing tabel ONT. |
| Parser Huawei | `app/Scraper/Huawei/HuaweiParser.php` | Mengubah output CLI menjadi data terstruktur. |
| SSH session | `app/Scraper/Cli/` | Membuka, menjalankan perintah, dan menutup sesi SSH. |
| Model inventaris | `app/Models/OntSnapshot.php` | Record ONT yang masih aktif di inventaris. |
| Model histori | `app/Models/OntSnapshotHistory.php` | Record ONT yang sudah tidak ditemukan. |
| Model run | `app/Models/ScrapeRun.php` | Metadata dan status eksekusi scraping. |
| API | `app/Http/Controllers/Api/V1/` | Akses inventaris, eksekusi scrape, dan riwayat run. |

Alur tingkat tinggi:

```mermaid
flowchart TD
    A[Laravel Scheduler] --> B[scraper:scrape --all]
    B --> C[Pilih OLT aktif dan SSH aktif]
    C --> D[ScrapeManager]
    D --> E[Lock OLT dan slot SSH]
    E --> F[Buka sesi SSH]
    F --> G[Discovery board dan port GPON]
    G --> H[display ont info summary F/S/P]
    H --> I[Parse ONT Summary]
    I --> J[Checkpoint per port]
    J --> K[Upsert ont_snapshots berdasarkan SN]
    K --> L{Semua OLT sukses?}
    L -->|Ya| M[Rekonsiliasi port yang sukses dipindai]
    M --> N[Arsipkan ONT yang tidak ditemukan]
    N --> O[Hapus dari ont_snapshots]
    L -->|Tidak| P[Skip rekonsiliasi global]
    O --> Q[Selesai]
    P --> Q
```

## 3. Scheduler

Definisi scheduler berada di `routes/console.php`.

### 3.1 Bulk scrape seluruh OLT

Perintah terjadwal:

```bash
php artisan scraper:scrape --all
```

Jadwal:

| Pengaturan | Nilai |
|---|---|
| Interval | Setiap 1 menit |
| Target | Semua OLT dengan `is_active = true` dan `ssh_enabled = true` |
| Mode | ONT Summary |
| Queue | Tidak menggunakan queue |
| Overlap | Dicegah dengan `withoutOverlapping()` |
| Background | Ya, menggunakan `runInBackground()` |
| Log output | `storage/logs/scraper.log` |
| Enable/disable | `SCRAPER_SCHEDULE_ENABLED=true/false` |

Jika satu run masih berjalan, scheduler tidak memulai run penuh lain yang overlap.

Untuk mematikan scheduler scraper tanpa menghapus definisi jadwal:

```dotenv
SCRAPER_SCHEDULE_ENABLED=false
```

Setelah mengubah konfigurasi:

```bash
php artisan config:clear
php artisan config:cache
```

### 3.2 Incident port scraper

Ada task terpisah:

```bash
php artisan scraper:incident-ports
```

Task ini berjalan setiap menit hanya ketika terdapat incident yang belum selesai. Tujuannya memperbarui status ONT pada port terdampak, bukan menggantikan inventaris bulk. Output diarahkan ke `storage/logs/incident-scraper.log`.

### 3.3 Menjalankan Laravel Scheduler

Development:

```bash
php artisan schedule:work
```

Linux production, cron setiap menit:

```cron
* * * * * cd /path/to/janeta && php artisan schedule:run >> /dev/null 2>&1
```

Windows production dapat menjalankan `php artisan schedule:work` sebagai service (misalnya NSSM), atau membuat Windows Task Scheduler yang menjalankan `php artisan schedule:run` setiap menit.

Scheduler harus tetap hidup agar bulk scrape otomatis berjalan.

## 4. Alur scraping Huawei MA5800

### 4.1 Pemilihan OLT

Sumber konfigurasi OLT adalah tabel `olts` pada database utama JANETA.

Untuk mode `--all`, scraper memilih OLT dengan kondisi:

- `is_active = true`
- `ssh_enabled = true`

Koneksi harus menggunakan SSH melalui TCP. Username/password SSH diambil dari kolom SSH OLT; jika tidak tersedia, konfigurasi kredensial koneksi OLT yang kompatibel dapat digunakan sebagai fallback.

### 4.2 Inisialisasi sesi

Driver Huawei menjalankan perintah inisialisasi:

```text
enable
config
scroll 512
```

Error pada perintah inisialisasi diabaikan karena perangkat mungkin sudah berada pada mode yang sesuai.

### 4.3 Discovery board dan port

Jika daftar port tidak diberikan, scraper melakukan discovery board GPON berdasarkan:

- Frame yang dikonfigurasi: default `[0]`.
- Regex board GPON: `/(GP[A-Z]{2}|XG[A-Z]{2}|XS[A-Z]{2})$/i`.
- Status board harus normal.
- Jumlah port per board: default 16.

Jika discovery tidak menemukan board GPON, proses dihentikan dengan error. Port juga dapat ditentukan secara manual melalui opsi `--ports`.

### 4.4 Perintah ONT Summary

Untuk setiap port F/S/P, scraper menjalankan template:

```text
display ont info summary {f}/{s}/{p}
```

Contoh:

```text
display ont info summary 0/6/11
```

Hasilnya diparse menjadi daftar ONT pada port tersebut. Posisi frame, slot, dan port ditetapkan dari port yang sedang diproses, bukan bergantung pada output parser.

Data ringkasan yang menjadi sumber inventaris meliputi:

- Frame, slot, port, dan ONT ID.
- Serial number.
- Description.
- Control flag.
- Run state (misalnya online/offline).
- Last up time.
- Last down time.
- Last down cause.
- Distance, jika tersedia dari output yang diproses.

Bulk scheduler tidak mengambil optical RX/TX maupun WAN-info.

### 4.5 Checkpoint per port

Setiap port yang berhasil diproses langsung disimpan (checkpoint). Dengan demikian, bila koneksi terputus pada port berikutnya, hasil port yang sudah selesai tidak perlu menunggu seluruh OLT selesai untuk tersimpan.

Port yang berhasil tetapi kosong tetap dicatat sebagai port yang telah dipindai. Hal ini penting karena hasil kosong yang valid dapat menjadi dasar rekonsiliasi.

Port yang gagal, output error yang tidak dikenali sebagai port kosong, atau port yang tidak pernah dipindai tidak dimasukkan ke daftar rekonsiliasi.

### 4.6 Penanganan kegagalan

- Error per port dicatat pada hasil run.
- Tiga kegagalan perintah berturut-turut dapat dianggap sebagai sesi CLI yang rusak dan menghentikan proses.
- Run dapat berstatus `success`, `partial`, atau `failed`.
- Data checkpoint yang sudah tersimpan tidak dihapus hanya karena fase berikutnya gagal.
- Rekonsiliasi untuk mode `--all` ditunda sampai seluruh OLT selesai tanpa error.

## 5. Identitas dan lifecycle ONT

### 5.1 Serial number adalah identitas

`ont_snapshots.serial_number` menjadi unique key global. Nilai serial dinormalisasi (trim dan uppercase) sebelum disimpan.

Contoh: ONT dengan SN yang sama berpindah dari OLT A port 0/1/0 ke OLT B port 0/2/1. Scraper memperbarui record yang sama, termasuk `olt_id` dan posisi terbaru. Perpindahan posisi bukan alasan untuk membuat histori kehilangan.

### 5.2 Kapan ONT masuk histori?

ONT masuk `ont_snapshot_histories` apabila semua kondisi ini terpenuhi:

1. ONT sebelumnya tercatat pada `ont_snapshots`.
2. Port tempat ONT terakhir tercatat berhasil dipindai.
3. Hasil scan port tersebut tidak lagi memuat serial number ONT.
4. Rekonsiliasi dijalankan.

Saat diarsipkan, sistem menyalin informasi terakhir yang diketahui ke `ont_snapshot_histories`, lalu menghapus record aktif dari `ont_snapshots`.

### 5.3 Kondisi yang tidak menyebabkan pengarsipan

- ONT masih terdaftar tetapi statusnya LOS/offline.
- Port gagal diakses atau gagal diparse.
- Port tidak termasuk dalam daftar port yang dipindai.
- Scrape seluruh OLT mengalami kegagalan sehingga rekonsiliasi global ditunda.

Status LOS/offline adalah kondisi layanan ONT, bukan bukti bahwa ONT sudah dihapus dari konfigurasi OLT.

### 5.4 ONT kembali ditemukan

Jika serial number yang pernah diarsipkan muncul lagi pada scan berikutnya:

- Record baru dimasukkan kembali ke `ont_snapshots`.
- Histori sebelumnya tetap ada.
- Histori tidak dihapus saat ONT aktif kembali.

### 5.5 Perbedaan mode satu OLT dan semua OLT

- `scraper:scrape --all`: rekonsiliasi ditunda sampai semua OLT dalam run selesai tanpa error. Ini mencegah SN yang berpindah OLT diarsipkan hanya karena OLT tujuan belum dipindai.
- `scraper:scrape {olt}`: rekonsiliasi dilakukan untuk port yang berhasil dipindai pada OLT tersebut. Untuk perpindahan lintas OLT, mode `--all` lebih tepat karena cakupan inventarisnya menyeluruh.

### 5.6 Flow lifecycle

```mermaid
flowchart TD
    A[ONT ditemukan pada OLT] --> B[Upsert ont_snapshots berdasarkan SN]
    B --> C{Ditemukan pada scan berikutnya?}
    C -->|Ya| D[Update posisi dan atribut aktif]
    D --> B
    C -->|Tidak, port sukses dipindai| E[Salin data terakhir ke ont_snapshot_histories]
    E --> F[Hapus record dari ont_snapshots]
    C -->|Port gagal/tidak dipindai| G[Jangan ubah inventaris]
    F --> H{SN ditemukan lagi?}
    H -->|Ya| I[Insert kembali ke ont_snapshots]
    I --> B
    H -->|Belum| J[Tetap berada di histori]
```

## 6. Struktur tabel database

Semua tabel scraper berada di database utama JANETA (koneksi `mysql`). Database Billing eksternal bukan target penyimpanan snapshot.

### 6.1 `ont_snapshots`

Tujuan: menyimpan satu record untuk setiap serial number ONT yang saat ini masih ditemukan pada inventaris OLT.

| Kolom | Keterangan |
|---|---|
| `id` | Primary key. |
| `olt_id` | ID OLT tempat ONT saat ini ditemukan. |
| `frame`, `slot`, `port` | Posisi PON saat ini. |
| `ont_id` | ONT ID pada port tersebut. |
| `serial_number` | Serial number ONT; unique global dan wajib terisi. |
| `ont_vendor` | Vendor hasil pemetaan OUI/vendor. |
| `ont_model` | Model ONT jika diambil melalui proses model/detail yang sesuai. |
| `ont_dual_band` | Informasi dual-band dari mapping model. |
| `description` | Description ONT pada OLT. |
| `customer_id` | ID pelanggan hasil parsing description, bila cocok dengan format. |
| `customer_name` | Nama pelanggan hasil parsing description. |
| `control_flag` | Control flag dari OLT. |
| `run_state` | Status ONT dari OLT, misalnya online/offline. |
| `distance_m` | Jarak ONT dalam meter jika tersedia. |
| `last_up_time` | Waktu terakhir ONT up jika tersedia. |
| `last_down_time` | Waktu terakhir ONT down jika tersedia. |
| `last_down_cause` | Penyebab down terakhir jika tersedia. |
| `last_scraped_at` | Waktu data ONT terakhir diperbarui oleh scraper. |
| `created_at`, `updated_at` | Timestamp Laravel. |

Constraint penting: `UNIQUE(serial_number)`. Kombinasi posisi F/S/P/ONT bukan lagi identitas unik ONT.

> Kolom optical/WAN lama tidak menjadi bagian dari payload bulk scraper dan sudah dibersihkan oleh migration terkait.

### 6.2 `ont_snapshot_histories`

Tujuan: menyimpan snapshot terakhir saat ONT tidak lagi ditemukan pada port yang berhasil dipindai.

| Kolom | Keterangan |
|---|---|
| `id` | Primary key histori. |
| `serial_number` | SN ONT yang hilang dari inventaris aktif. |
| `olt_id` | OLT terakhir tempat ONT tercatat. |
| `frame`, `slot`, `port`, `ont_id` | Posisi terakhir yang diketahui. |
| `description` | Description terakhir. |
| `control_flag` | Control flag terakhir. |
| `run_state` | Run state terakhir. |
| `last_seen_at` | Waktu terakhir snapshot aktif diperbarui. |
| `removed_at` | Waktu ONT dipindahkan ke histori. |
| `last_run_id` | UUID scrape run yang melakukan rekonsiliasi. |
| `reason` | Alasan pengarsipan; saat ini `not_found`. |
| `snapshot_data` | JSON atribut snapshot terakhir. |
| `created_at`, `updated_at` | Timestamp histori. |

Histori tidak dibuat unik berdasarkan serial number karena satu ONT dapat hilang, aktif kembali, lalu hilang lagi pada waktu berbeda.

### 6.3 `scrape_runs`

Tujuan: metadata eksekusi scraper, bukan salinan seluruh data ONT.

| Kolom | Keterangan |
|---|---|
| `id` | Primary key. |
| `uuid` | UUID unik untuk satu run. |
| `olt_id` | OLT yang diproses. |
| `api_client_id` | Client API pemicu, null untuk scheduler/CLI. |
| `type` | `single_sn`, `single_fsp`, `bulk`, atau `test`. |
| `target` | SN, posisi ONT, atau daftar port/target. |
| `status` | `running`, `success`, `partial`, atau `failed`. |
| `total_onts` | Jumlah ONT hasil run. |
| `saved` | Apakah data run disimpan. |
| `error` | Pesan error utama bila gagal. |
| `meta` | JSON metadata, error per port, daftar port sukses, jumlah histori, dan waktu mulai. |
| `started_at`, `finished_at` | Waktu mulai dan selesai. |
| `duration_ms` | Durasi dalam milidetik. |
| `created_at`, `updated_at` | Timestamp Laravel. |

### 6.4 `api_clients`

Tujuan: autentikasi client API scraper.

Kolom utama:

- `name`: nama client.
- `key_hash`: hash SHA-256 API key; key asli tidak disimpan.
- `allowed_ips`: daftar IP/CIDR yang diizinkan, nullable berarti tidak dibatasi IP.
- `is_active`: status client.
- `last_used_at`: waktu terakhir API key dipakai.

### 6.5 Tabel terkait

| Tabel | Fungsi |
|---|---|
| `olts` | Konfigurasi perangkat OLT dan kredensial SSH. |
| `olt_port_snapshots` | Snapshot status port OLT yang digunakan fitur monitoring port. |
| `ont_snapshots` | Inventaris ONT aktif. |
| `ont_snapshot_histories` | Histori ONT yang tidak lagi ditemukan. |
| `scrape_runs` | Metadata eksekusi scraper. |
| `api_clients` | Identitas dan hak akses client API. |

Tabel `ont_snapshots_log` sudah dipensiunkan dan dihapus. Jangan membuat ulang tabel, model, atau proses penulisan ke tabel tersebut.

## 7. Perintah Artisan

### 7.1 Scrape satu OLT

```bash
php artisan scraper:scrape 1
```

Argumen dapat berupa ID atau nama OLT:

```bash
php artisan scraper:scrape OLT-PUSAT
```

### 7.2 Scrape seluruh OLT

```bash
php artisan scraper:scrape --all
```

### 7.3 Batasi port

```bash
php artisan scraper:scrape 1 --ports=0/1/0 --ports=0/1/1
```

Port menggunakan format `frame/slot/port`.

### 7.4 Opsi command

| Opsi | Fungsi |
|---|---|
| `--all` | Scrape seluruh OLT aktif dengan SSH aktif. Tidak boleh digabung dengan argumen OLT. |
| `--ports=F/S/P` | Membatasi scan ke port tertentu; dapat diulang. Tanpa opsi ini, port di-discovery otomatis. |
| `--detail` | Mengambil detail per ONT; jauh lebih lambat daripada summary. |
| `--smart` | Detail hanya untuk ONT baru atau yang statusnya berubah dibanding data detail sebelumnya. |
| `--model` | Mengambil model ONT untuk ONT online yang belum memiliki model. |
| `--no-save` | Tidak menyimpan hasil ke database. |
| `-v`, `-vv`, `-vvv` | Menampilkan log debug lebih detail. |

Contoh:

```bash
# Summary seluruh OLT
php artisan scraper:scrape --all

# Satu OLT, port tertentu
php artisan scraper:scrape 1 --ports=0/1/0 --ports=0/1/1

# Detail semua ONT pada satu OLT (operasi lebih lambat)
php artisan scraper:scrape 1 --detail

# Detail hanya ONT baru / status berubah
php artisan scraper:scrape 1 --smart

# Ambil model ONT yang belum memiliki model
php artisan scraper:scrape 1 --model

# Simulasi pembacaan tanpa menyimpan
php artisan scraper:scrape 1 --no-save
```

Mode detail dan model adalah operasi manual/khusus. Scheduler standar tetap menjalankan `scraper:scrape --all` tanpa opsi tersebut.

## 8. API Scraper

Base path:

```text
/api/v1
```

Semua endpoint pada grup ini menggunakan middleware API client dan rate limit 120 request per menit. Request scrape berjalan sinkron: HTTP request menunggu proses scraping selesai.

### 8.1 Autentikasi API key

Header:

```http
X-API-Key: jns_<API_KEY>
```

Bearer token juga diterima:

```http
Authorization: Bearer jns_<API_KEY>
```

Buat API client:

```bash
php artisan scraper:api-client "JANETA Core"
```

Batasi ke IP tertentu:

```bash
php artisan scraper:api-client "Billing Server" --ip=192.0.2.10 --ip=192.0.2.0/24
```

API key hanya ditampilkan saat dibuat. Simpan dengan aman karena database hanya menyimpan hash SHA-256. Untuk menonaktifkan client, ubah `api_clients.is_active` menjadi `false`.

### 8.2 Daftar OLT

```http
GET /api/v1/olts
GET /api/v1/olts/{olt}
```

Menampilkan informasi OLT dan jumlah ONT aktif pada `ont_snapshots`. Endpoint ini tidak membuka sesi SSH.

### 8.3 Test koneksi OLT

```http
POST /api/v1/olts/{olt}/test-connection
```

Membuka sesi SSH dan menguji komunikasi/perintah informasi OLT. Tidak menyimpan snapshot ONT.

### 8.4 Scrape berdasarkan serial number

```http
GET /api/v1/olts/{olt}/scrape/by-sn/{serial}
```

Contoh:

```bash
curl -H "X-API-Key: jns_..." \
  "https://janeta.example.com/api/v1/olts/1/scrape/by-sn/HWTC0A1B2C3D"
```

Melakukan pencarian langsung ke OLT. Endpoint ini dapat mengambil data detail ONT serta optical/WAN sesuai opsi implementasi lookup.

Query yang didukung controller:

- `optical=1|0`
- `wan=1|0`
- `save=1|0`
- `raw=1|0`

### 8.5 Scrape berdasarkan posisi

```http
GET /api/v1/olts/{olt}/scrape/ont/{f-s-p-ont}
```

Contoh:

```http
GET /api/v1/olts/1/scrape/ont/0-1-0-5
```

Pemisah posisi yang diterima: tanda minus, underscore, titik dua, atau titik.

### 8.6 Bulk scrape melalui API

```http
POST /api/v1/olts/{olt}/scrape/bulk
Content-Type: application/json
```

Contoh body:

```json
{
  "ports": ["0/1/0", "0/1/1"],
  "detail": false,
  "save": true,
  "raw": false
}
```

Jika `ports` tidak diberikan, scraper melakukan auto-discovery. Bulk API berjalan sinkron dan dapat memerlukan waktu cukup lama.

### 8.7 Membaca inventaris tersimpan

```http
GET /api/v1/olts/{olt}/onts
GET /api/v1/onts?sn={serial}
```

Filter yang tersedia:

| Parameter | Fungsi |
|---|---|
| `sn` | Pencarian serial number (pada endpoint lintas OLT wajib diisi). |
| `run_state` | Filter status ONT. |
| `fsp` | Filter frame/slot/port, contoh `0/1/0`. |
| `q` | Pencarian teks pada description. |
| `per_page` | Jumlah data per halaman; default 100, maksimum 500. |

Endpoint inventaris membaca database dan tidak menghubungi OLT.

### 8.8 Membaca riwayat scrape

```http
GET /api/v1/scrape-runs
GET /api/v1/scrape-runs/{uuid}
```

Filter daftar:

- `olt_id`
- `status`
- `per_page` (default 50, maksimum 200)

## 9. Format respons API

Controller menggunakan response envelope JANETA. Secara konseptual respons sukses memiliki data dan metadata:

```json
{
  "success": true,
  "data": {},
  "meta": {}
}
```

Metadata scrape dapat memuat:

- `run_id`: UUID scrape run.
- `olt`: identitas OLT.
- `saved`: apakah hasil disimpan.
- `total`: jumlah ONT hasil.
- `error_count`: jumlah error.
- `duration_ms`: durasi run.
- `archived_snapshots`: jumlah ONT yang dipindahkan ke histori.
- `scanned_ports`: daftar port yang berhasil dipindai.

Jika autentikasi gagal, API mengembalikan HTTP 401. Jika IP tidak diizinkan, HTTP 403.

## 10. Konfigurasi

Konfigurasi berada di `config/scraper.php`.

| Environment | Default | Fungsi |
|---|---:|---|
| `SCRAPER_DRIVER` | `huawei` | Driver OLT scraper. |
| `SCRAPER_SAVE_DEFAULT` | `true` | Simpan hasil secara default. |
| `SCRAPER_SCHEDULE_ENABLED` | `true` | Mengaktifkan scheduler scraper. |
| `SCRAPER_MAX_EXECUTION` | `1800` | Batas eksekusi request HTTP dalam detik; CLI tidak dibatasi oleh nilai ini. |
| `SCRAPER_LOCK_WAIT` | `20` | Waktu menunggu lock scraper/slot SSH. |
| `SCRAPER_LOCK_TTL` | `7200` | Masa berlaku lock dalam detik. |
| `SCRAPER_CONNECT_TIMEOUT` | `10` | Timeout koneksi SSH. |
| `SCRAPER_COMMAND_TIMEOUT` | `30` | Timeout setiap perintah CLI. |

Konfigurasi Huawei pada file yang sama:

| Key | Default | Fungsi |
|---|---:|---|
| `frames` | `[0]` | Frame untuk discovery otomatis. |
| `ports_per_board` | `16` | Jumlah port GPON per board. |
| `gpon_board_regex` | `/(GP[A-Z]{2}\|XG[A-Z]{2}\|XS[A-Z]{2})$/i` | Pengenal board GPON. |
| `init_commands` | `enable`, `config`, `scroll 512` | Inisialisasi CLI. |

Perintah CLI yang diizinkan dibatasi melalui regex `scraper.cli.allowed_commands` untuk menjaga akses tetap read-only.

> Catatan konfigurasi: komentar lama pada `config/scraper.php` yang menyebut default penyimpanan ke Billing tidak sesuai dengan desain database saat ini. Tabel snapshot JANETA berada pada koneksi utama `mysql`; Billing adalah database eksternal baca-saja.

## 11. Lock dan konkurensi

Scraper menggunakan dua lapis lock:

1. Lock per OLT: `scraper:olt:{olt_id}` mencegah dua bulk/lookup scraper non-paralel mengerjakan OLT yang sama.
2. Slot SSH: `olt-ssh:{olt_id}:slot:{n}` membatasi jumlah sesi SSH yang berjalan bersamaan. Batas default berasal dari `JANETA_SSH_MAX_SESSIONS` (default aplikasi 3).

Lock memakai cache Laravel. Gunakan cache driver bersama (misalnya Redis atau database) jika aplikasi berjalan pada lebih dari satu server agar lock dapat dikoordinasikan.

Jika OLT sedang digunakan, scraper menunggu sesuai `SCRAPER_LOCK_WAIT`; jika lock tidak didapat, proses mengembalikan error OLT busy dan menyarankan mencoba lagi.

## 12. Logging dan monitoring

Lokasi log:

| File | Isi |
|---|---|
| `storage/logs/scraper.log` | Output scheduler bulk scrape. |
| `storage/logs/incident-scraper.log` | Output incident port scraper. |
| `storage/logs/laravel.log` atau log harian | Log aplikasi dan detail driver scraper. |

Periksa juga tabel `scrape_runs` untuk status dan metadata run.

Contoh pemeriksaan SQL:

```sql
-- Run terbaru
SELECT uuid, olt_id, type, status, total_onts, saved,
       started_at, finished_at, duration_ms, error
FROM scrape_runs
ORDER BY id DESC
LIMIT 20;

-- Jumlah ONT aktif per OLT
SELECT olt_id, COUNT(*) AS total_onts
FROM ont_snapshots
GROUP BY olt_id
ORDER BY olt_id;

-- Histori ONT terbaru
SELECT serial_number, olt_id, frame, slot, port, ont_id,
       last_seen_at, removed_at, reason
FROM ont_snapshot_histories
ORDER BY removed_at DESC
LIMIT 50;

-- Cari SN pada inventaris aktif
SELECT *
FROM ont_snapshots
WHERE serial_number = UPPER(TRIM('HWTC0A1B2C3D'));

-- Cari histori berdasarkan SN
SELECT *
FROM ont_snapshot_histories
WHERE serial_number = UPPER(TRIM('HWTC0A1B2C3D'))
ORDER BY removed_at DESC;
```

## 13. Instalasi dan deployment

Pastikan koneksi database utama mengarah ke database JANETA:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=janeta
DB_USERNAME=<DB_USERNAME>
DB_PASSWORD=<DB_PASSWORD>
```

Pastikan setiap OLT sudah memiliki:

- `is_active = true`
- `ssh_enabled = true`
- `transport_type = tcp`
- Host dan SSH port yang benar.
- Username/password atau private key SSH yang valid.

Deploy kode pada branch yang berisi perubahan lifecycle, lalu jalankan:

```bash
composer install --no-interaction
php artisan optimize:clear
php artisan migrate --force
php artisan config:cache
```

Migration lifecycle melakukan perubahan penting:

1. Membuat `ont_snapshot_histories`.
2. Menormalkan serial number lama.
3. Menghapus duplikat SN lama dengan mempertahankan record terbaru.
4. Menghapus record dengan SN kosong/null.
5. Mengganti unique key posisi menjadi unique global `serial_number`.
6. Menghapus tabel legacy `ont_snapshots_log`.

**Penting:** backup database sebelum migration unique SN karena migration memang menghapus duplikat dan SN kosong dari inventaris aktif. Pastikan nama index lama pada database sesuai dengan yang diharapkan migration.

Jalankan scheduler setelah deployment:

```bash
php artisan schedule:work
```

Atau aktifkan cron/Windows Task Scheduler sesuai bagian Scheduler.

## 14. Troubleshooting

| Gejala | Pemeriksaan |
|---|---|
| Tidak ada OLT yang diproses | Pastikan `is_active` dan `ssh_enabled` aktif. |
| SSH gagal | Periksa host, port, username, password/private key, firewall, dan akses TCP. |
| Tidak ada board GPON | Periksa output `display board`, frame yang dikonfigurasi, dan `gpon_board_regex`. |
| Port gagal dipindai | Periksa output CLI dan `storage/logs/laravel.log`; port gagal tidak boleh dipakai untuk rekonsiliasi. |
| Run berstatus partial | Periksa daftar `errors` pada `scrape_runs.meta`. |
| ONT tidak muncul di snapshot | Periksa apakah summary port berhasil, SN tersedia, dan penyimpanan diaktifkan. |
| ONT masih ada meskipun LOS | Ini perilaku yang benar selama ONT masih terdaftar pada OLT. |
| ONT masuk histori | Periksa port, `last_seen_at`, `removed_at`, `last_run_id`, dan apakah port tersebut sukses dipindai. |
| OLT busy | Tunggu proses lain selesai; periksa lock dan proses scheduler yang masih berjalan. |
| Scheduler tidak berjalan | Pastikan `schedule:run`/ `schedule:work` aktif dan `SCRAPER_SCHEDULE_ENABLED=true`. |
| Error kolom wajib `frame` | Pastikan kode ScrapeManager terbaru yang menyertakan field posisi sudah terpasang. |

## 15. Batasan dan catatan operasional

- Scraper saat ini berfokus pada Huawei MA5800 melalui SSH. Driver lain memerlukan implementasi `OltScraper` sendiri.
- Bulk scheduler adalah inventaris ONT Summary, bukan pengumpul data optical atau WAN.
- ONT offline/LOS tidak otomatis diarsipkan.
- Histori mencatat peristiwa ONT tidak ditemukan beserta snapshot terakhir; histori ini bukan log semua perubahan atribut dan bukan log setiap perpindahan port.
- Scrape satu OLT tidak memiliki cakupan global untuk mendeteksi perpindahan SN ke OLT lain. Gunakan `--all` untuk rekonsiliasi inventaris seluruh OLT.
- API scrape sinkron; untuk bulk besar, gunakan scheduler/CLI daripada request HTTP yang memiliki timeout dari web server/proxy.
- Jangan menghapus record histori jika dibutuhkan sebagai jejak ONT yang pernah hilang.
- Tabel `ont_snapshots_log` sudah tidak digunakan. Metadata run berada di `scrape_runs`, sedangkan histori kehilangan ONT berada di `ont_snapshot_histories`.

---

**Dokumentasi sumber kode:** branch `feature/ont-snapshot-lifecycle` pada repository [cloxt01/janeta](https://github.com/cloxt01/janeta).

