# JANETA PHP

**JANETA (JangkauNet NetOps Assistant)** adalah aplikasi internal untuk mendukung kegiatan operasional Network Operations, khususnya pengelolaan dan monitoring jaringan serta perangkatnya.

> Status rilis: **Development**

## Fitur

- **Audit Log**: melacak aktivitas pengguna (login dan perubahan data).
- **OLT Activity**: mencatat dan menyimpan log aktivitas yang menggunakan layanan OLT.
- **Mikrotik Activity**: mencatat dan menyimpan log Mikrotik.
- **Live Location**: melacak lokasi pengguna.
- **User Management & Access Control**: mengelola akun, role, dan hak akses.
- **Port Monitoring**: menampilkan status port GPON OLT (PON Port Topology di dashboard) dari snapshot hasil scraper SSH.
- **Incident & GAMAS**: mendeteksi mass LOS per port dan per area (berdasarkan mapping Billing), lengkap dengan halaman detail dan notifikasi Telegram.
- **Auto Provision**: registrasi ONT Huawei otomatis dari AutoFind OLT.
- **ONT Inspector**: daftar dan filter seluruh ONT dari snapshot terakhir.
- **ONT Lookup (Interactive)**: menampilkan detail ONT dengan fitur interaktif.
- **Bot Telegram & Alarm**: notifikasi mass LOS dan pemulihan incident.
- **Realtime Update**: OLT Activity dan Mikrotik Activity diperbarui langsung lewat WebSocket (Laravel Reverb).

## Kebutuhan

- PHP 8.2 dengan ekstensi: `openssl`, `mbstring`, `sockets`, `pdo_mysql`, `gd`, `curl`, `snmp`
- Composer
- Node.js dan npm
- MySQL
- Web server (Nginx atau Apache)

## Instalasi

1. Salin `.env.example` menjadi `.env`.

    ```bash
    cp .env.example .env
    ```

2. Isi koneksi database utama JANETA, Billing eksternal, kredensial OLT, dan konfigurasi Telegram jika diperlukan.

    ```dotenv
    DB_CONNECTION=mysql
    DB_HOST=127.0.0.1
    DB_PORT=3306
    DB_DATABASE=janeta
    DB_USERNAME=<USERNAME-DBMU>
    DB_PASSWORD=<PASSWORD-DBMU>
    ```

3. Buat database MySQL.

    ```sql
    CREATE DATABASE janeta;
    ```

4. Pastikan koneksi `billing` di `.env` mengarah ke database Billing eksternal (read-only). Tabel snapshot (`ont_snapshots`, `ont_snapshots_log`, `olt_port_snapshots`) dibuat dan dikelola di database utama `janeta`. Folder `database/migrations/billing/` hanya berisi migration lama untuk deployment yang dulu menyimpan snapshot di Billing; folder itu tidak dijalankan oleh `php artisan migrate` dan tidak ada migration otomatis yang menyalin data dari Billing.

5. Jalankan:

    ```bash
    composer install
    php artisan key:generate
    php artisan migrate --seed
    npm install
    npm run build
    ```

   > Di Windows PowerShell gunakan `npm.cmd` sebagai pengganti `npm`.

6. Download sertifikat CA (`cacert.pem`) dari situs resmi curl, lalu atur di `php.ini`:

    ```ini
    curl.cainfo = /path/to/cacert.pem
    openssl.cafile = /path/to/cacert.pem
    ```

## Konfigurasi `.env`

Konfigurasi aplikasi dipusatkan di [config/janeta.php](config/janeta.php).

> Ganti semua nilai berformat `<PLACEHOLDER>` dengan nilai sesuai environment kamu.

### URL aplikasi

```dotenv
APP_URL=https://<APP_DOMAIN>
```

### Telegram dan alarm

```dotenv
TELEGRAM_BOT_TOKEN=
TELEGRAM_API_URL=https://api.telegram.org
TELEGRAM_POLLING_TIMEOUT=30
JANETA_ALARM_INTERVAL=60
JANETA_ALARM_CHAT_ID=
JANETA_ALARM_LOS_THRESHOLD=8
JANETA_ALARM_SNAPSHOT_MAX_AGE_MINUTES=10
```

> `JANETA_ALARM_LOS_THRESHOLD` adalah jumlah ONT LOS pada satu port (atau satu area) yang dianggap gangguan massal. Default di kode `8`; `.env.example` mengisi `10`. `JANETA_ALARM_SNAPSHOT_MAX_AGE_MINUTES` membatasi umur snapshot yang dipakai monitor alarm.

### Realtime (Laravel Reverb)

```dotenv
BROADCAST_CONNECTION=reverb

REVERB_APP_ID=
REVERB_APP_KEY=
REVERB_APP_SECRET=

# Alamat publik yang dipakai browser (lewat Nginx, SSL ditangani Nginx)
REVERB_HOST=<APP_DOMAIN>
REVERB_PORT=443
REVERB_SCHEME=https

# Alamat server Reverb (internal, di belakang Nginx)
REVERB_SERVER_HOST=<REVERB_SERVER_HOST>
REVERB_SERVER_PORT=<REVERB_SERVER_PORT>

VITE_REVERB_APP_KEY="${REVERB_APP_KEY}"
VITE_REVERB_HOST="${REVERB_HOST}"
VITE_REVERB_PORT="${REVERB_PORT}"
VITE_REVERB_SCHEME="${REVERB_SCHEME}"
```

> Variabel `VITE_*` dibakar saat build. Setiap kali diubah, jalankan ulang `npm run build` lalu hard refresh browser.

## Menjalankan aplikasi

### Development

```bash
php artisan serve --host=0.0.0.0 --port=80
npm run dev        # atau: npm run build
php artisan reverb:start --debug
```

### Production

Jalankan sebagai service/worker terpisah (systemd, Supervisor, atau NSSM di Windows):

```bash
php artisan reverb:start --host=0.0.0.0 --port=<REVERB_SERVER_PORT>
php artisan queue:work --queue=router,olt
php artisan schedule:work
php artisan janeta:telegram
php artisan janeta:alarms
```

Detail scheduler dan queue ada di bagian [Scheduler dan Queue](#scheduler-dan-queue).

Hentikan dengan aman saat deployment, dan restart Reverb setiap ada perubahan `.env`:

```bash
php artisan config:clear
```

Contoh service systemd untuk Reverb (`/etc/systemd/system/reverb.service`):

```ini
[Unit]
Description=Laravel Reverb
After=network.target

[Service]
User=www-data
Group=www-data
WorkingDirectory=/var/www/janeta
ExecStart=/usr/bin/php artisan reverb:start --host=0.0.0.0 --port=<REVERB_SERVER_PORT>
Restart=always
RestartSec=3

[Install]
WantedBy=multi-user.target
```

## Konfigurasi Nginx (HTTPS + WebSocket)

Contoh server block:

```nginx
server {
    listen 80;
    server_name <APP_DOMAIN>;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl;
    http2 on;
    server_name <APP_DOMAIN>;

    ssl_certificate     /path/to/fullchain.crt;
    ssl_certificate_key /path/to/private.key;
    ssl_protocols       TLSv1.2 TLSv1.3;
    ssl_ciphers         HIGH:!aNULL:!MD5;

    root  /path/to/janeta/public;
    index index.php index.html;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    # PHP (FastCGI / PHP-FPM)
    location ~ \.php$ {
        fastcgi_pass   <PHP_FPM_HOST>:<PHP_FPM_PORT>;
        fastcgi_index  index.php;
        fastcgi_param  SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include        fastcgi_params;
    }

    # WebSocket (Laravel Reverb)
    location /app/ {
        proxy_pass http://<REVERB_SERVER_HOST>:<REVERB_SERVER_PORT>;
        proxy_http_version 1.1;
        proxy_set_header Host $host;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "upgrade";
        proxy_read_timeout 3600s;
        proxy_send_timeout 3600s;
    }

    # HTTP API Reverb
    location /apps/ {
        proxy_pass http://<REVERB_SERVER_HOST>:<REVERB_SERVER_PORT>;
        proxy_http_version 1.1;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }
}
```

Catatan penting:

- Header `Connection` harus berisi literal `"upgrade"` (atau `$connection_upgrade` dari blok `map`).
- Komentar di Nginx memakai `#`, bukan `//`.

### Tes WebSocket

```bash
curl -i -N --max-time 5 -k \
  -H "Connection: Upgrade" -H "Upgrade: websocket" \
  -H "Sec-WebSocket-Version: 13" -H "Sec-WebSocket-Key: x3JJHMbDL1EzLkh9GBhXDw==" \
  https://<APP_DOMAIN>/app/<REVERB_APP_KEY>
```

Hasil yang benar: `HTTP/1.1 101 Switching Protocols` dan event `pusher:connection_established`.

## Dashboard

Setelah login, menu yang tersedia:

- **Dashboard (Network Intelligence)**: PON Port Topology, status armada OLT, dan ONT offline terbaru (widget dapat dikustomisasi per role).
- **Incident** (`/dashboard/incidents`): incident aktif dan selesai.
- **Auto Provision** (`/dashboard/auto-provision`): provisioning ONT dari AutoFind.
- **ONT Inspector** (`/dashboard/tools/ont-inspector`): daftar ONT dengan filter vendor, model, OLT, dan status.
- **Cari ONT** (`/dashboard/ont`): cari ID customer dan tampilkan lokasi, serial number, status, RX/TX power, suhu, voltage, serta data WAN.
- **OLT** (`/dashboard/olts`): tambah, edit, aktif/nonaktifkan, test koneksi, dan hapus OLT. Password lama tidak ditampilkan dan tidak berubah jika field password saat edit dikosongkan.
- **Router MikroTik** (`/dashboard/router/mikrotik`): kelola router, test koneksi, dan capture data.
- **Live Location** (`/dashboard/location/live`): lokasi dan riwayat lokasi pengguna.
- **Telegram**: kelola whitelist chat dan tautan ke akun portal.
- **Pengguna** dan **Access Control**: kelola akun, role, dan permission.
- **User Activity**: lihat aktivitas login dan perubahan data.
- **OLT Activity** dan **Mikrotik Activity**: log aktivitas dengan pembaruan realtime.

### Role

Hak akses memakai tabel `roles`, `permissions`, dan `role_user`, ditambah override per pengguna (grant/deny) di `user_permissions`. Setiap route dan channel realtime dijaga oleh permission (`permission:<nama>`). Role dan permission didefinisikan di `database/seeders/AccessControlSeeder.php`:

| Role | Keterangan |
|---|---|
| `super-admin` | Seluruh permission; tidak dapat dibatasi atau direset passwordnya oleh admin. |
| `admin` | Operasional dan manajemen pengguna. |
| `noc` | Operasional OLT/ONT, incident, dan Auto Provision. |
| `customer-care` | Lookup/pencarian ONT, restart ONT, dan melihat incident. |

Seeder dijalankan ulang dengan `php artisan db:seed --class=AccessControlSeeder`. Atur akun Super Admin lewat `JANETA_SUPER_ADMIN_EMAIL` di `.env`. Kolom `users.hris_role` tidak dipakai untuk pengecekan akses.

## Bot Telegram dan alarm

Bot Telegram (long polling):

```bash
php artisan janeta:telegram
```

Setiap ID user Telegram (`from.id`) pada whitelist harus ditautkan ke satu akun portal JANETA. Bot memakai role dan permission efektif akun tersebut untuk setiap command dan tombol; entri lama yang belum ditautkan ditolak sampai admin menghubungkannya dari menu whitelist. ID grup saja tidak memberi akses. `/check`, `/checksn`, dan `/findportont` memerlukan `ont.lookup`; `/findport` memerlukan `olt.port.scan`; `/active` dan `/deactive` memerlukan `ont.lookup` serta permission aktivasi/deaktivasi. Tombol restart, WLAN, aktivasi, dan deaktivasi memakai permission operasi portal masing-masing. Permission diperiksa lagi oleh worker sebelum menjalankan operasi OLT, sehingga perubahan akses portal juga berlaku untuk pekerjaan yang masih antre.

Command alarm membaca alarm aktif dari OLT dan mengirim notifikasi ke `JANETA_ALARM_CHAT_ID`. Pesan alarm dan pemulihan menyertakan ID serta URL langsung ke `/dashboard/incidents/{id}`; domain URL mengikuti konfigurasi `APP_URL`.

```bash
php artisan janeta:alarms
php artisan janeta:alarms --debug
```

Command selalu mencatat ringkasan scan dan pengiriman pesan ke `storage/logs/alarms.log`. Opsi `--debug` (atau `-v`) juga menampilkan progres setiap port di terminal dan mencatat detail per-port ke file tersebut; detail SSH OLT tetap masuk ke `storage/logs/olt-YYYY-MM-DD.log`. Pastikan kedua command ini dijalankan sebagai worker/service terpisah.

### SSL Telegram pada Windows

Jika request ke Telegram gagal karena sertifikat, pastikan `curl.cainfo` dan `openssl.cafile` di `php.ini` sudah mengarah ke `cacert.pem` (lihat langkah instalasi nomor 5), lalu restart PHP.

## Scheduler dan Queue

Task terjadwal didefinisikan di `routes/console.php`:

| Task | Interval | Keterangan |
|---|---|---|
| `janeta:collect-snmp` | Nonaktif | Jadwal otomatis dikomentari di `routes/console.php`. |
| `scraper:incident-ports` | Setiap menit saat ada incident aktif | Memindai status ONT saja pada port terdampak, berjalan di background bersama scrape penuh; output ditulis ke `storage/logs/incident-scraper.log`. |
| `scraper:scrape --all` | Setiap menit | Scrape ringkasan ONT dari OLT aktif ber-SSH saja; tidak mengambil detail per-ONT, optical, atau WAN. Run berjalan di background dan tidak overlap. Output ditulis ke `storage/logs/scraper.log`. |
| `janeta-mikrotik-log-collector` | Setiap 1 menit | Mengirim job `CollectMikrotikLogs` ke queue `router` untuk setiap router Mikrotik yang `is_active` dan `api_enabled`. |
| `janeta:olt-autofind` | Setiap menit | Membaca AutoFind seluruh OLT SSH aktif dan mencocokkan permintaan Auto Provision; tidak memakai queue. |

### ONT Scraper Huawei

Scraper terjadwal memakai tabel `olts` di database aplikasi dan menjalankan `display ont info summary F/S/P`. Status, identitas, waktu up/down, penyebab down, jarak, deskripsi, serta optical RX/TX dari tabel summary diproses ke snapshot `ont_snapshots` pada database utama (`mysql`). WAN tidak dikumpulkan oleh bulk scraper. API client dan riwayat scrape disimpan di database aplikasi. Tidak ada koneksi atau variabel `JANETA_DB_*` terpisah; gunakan koneksi `mysql` untuk seluruh data JANETA.

Jalankan satu OLT atau seluruh OLT aktif dengan SSH:

```bash
php artisan scraper:scrape 1
php artisan scraper:scrape --all
php artisan scraper:incident-ports
```

Jadwal otomatis berjalan tiap menit dan dapat dinonaktifkan dengan `SCRAPER_SCHEDULE_ENABLED=false`. Hanya OLT yang aktif dan `ssh_enabled` yang disertakan. Sesi SSH memakai kredensial SSH yang sudah tersimpan pada konfigurasi OLT; perintah CLI dibatasi ke whitelist read-only.

Saat incident aktif, `scraper:incident-ports` menginisialisasi sesi SSH OLT, lalu hanya mengambil tabel ONT Summary (`display ont info summary F/S/P`) untuk port terdampak. Setelah scan port berhasil, status ONT pada port tersebut direkonsiliasi ke incident. Incident ditandai selesai saat jumlah ONT yang masih down turun di bawah threshold yang tersimpan pada incident; ONT yang masih down tetap ditampilkan sebagai belum pulih. Pesan pemulihan menyertakan sisa ONT down dan dikirim jika `JANETA_ALARM_CHAT_ID` dikonfigurasi. Port yang gagal discan tidak direkonsiliasi. Optical dan WAN tidak dibaca oleh proses bulk maupun incident scraper.

PON Port Topology di dashboard membaca ringkasan port terbaru dari `olt_port_snapshots` di database utama (`mysql`). Tabel ini diisi oleh SSH scraper, termasuk port kosong; data per-ONT tetap tersimpan di `ont_snapshots`. Halaman tidak membuat koneksi SNMP atau SSH langsung. OLT tanpa SSH aktif tidak ditampilkan. Tabel ini dibuat melalui migration database utama.

Menu Incident di `/dashboard/incidents` menampilkan incident aktif dan selesai, ringkasan port, jumlah ONT terdampak, serta waktu down dan pemulihan per ONT. Akses diberikan kepada role Admin, Network Operation Center, dan Customer Care melalui permission `incident.view`; jalankan `php artisan db:seed --class=AccessControlSeeder` untuk memperbarui permission dan role yang sudah ada.

Optical RX/TX dan WAN hanya dibaca saat teknisi menjalankan **ONT Lookup** dan ditampilkan langsung pada hasil lookup; nilainya tidak disimpan ke snapshot maupun histori. Tombol **Remote ONT** tersedia di bagian WAN jika IP valid dan pengguna memiliki permission `ont.remote`. URL portal menggunakan `ONT_REMOTE_PORTAL_URL`, `{ip}` diganti dengan IP WAN, dan default di kode adalah `https://{ip}` (`.env.example` mengisi `http://{ip}`). Untuk database utama yang sudah pernah menyimpan kolom optical/WAN, jalankan migrasi pembersihan: `php artisan migrate --path=database/migrations/2026_12_10_150000_drop_unused_ont_optical_wan_columns.php`. Migrasi ini menghapus nilai historis kolom tersebut secara permanen.

API scraper berada di `/api/v1` dan memerlukan API key. Buat key dengan `php artisan scraper:api-client "Nama client"`; key hanya ditampilkan saat dibuat. Kirim lewat header `X-API-Key`. Endpoint konfigurasi OLT hanya-baca; endpoint scrape menjalankan perintah read-only dan menyimpan snapshot. Pengelolaan konfigurasi OLT tetap melalui aplikasi.

### Menjalankan scheduler

Development:

```bash
php artisan schedule:work
```

Production (Linux), tambahkan cron yang memanggil scheduler tiap menit:

```cron
* * * * * cd /path/to/janeta && php artisan schedule:run >> /dev/null 2>&1
```

Production (Windows): jalankan `php artisan schedule:work` sebagai service (misalnya NSSM), atau buat Task Scheduler yang memanggil `php artisan schedule:run` setiap menit.

### Menjalankan queue worker

Aplikasi memakai queue bernama berikut:

| Queue | Job | Keterangan |
|---|---|---|
| `olt` | `ProcessOltServices` | Memproses layanan OLT (lookup, restart, aktivasi, WLAN) dari portal dan Telegram. |
| `olt` | `ProcessAutoProvision` | Menjalankan provisioning ONT setelah SN cocok dengan AutoFind. |
| `router` | `CollectMikrotikLogs` | Mengumpulkan log Mikrotik (dikirim scheduler tiap 1 menit). |

Worker harus mendengarkan semua queue tersebut:

```bash
php artisan queue:work --queue=olt,router
```

Tanpa worker ini, log Mikrotik dan job OLT tidak akan diproses walaupun scheduler berjalan. Pastikan juga di `.env`:

```dotenv
QUEUE_CONNECTION=database   # atau redis; jangan sync
```


```bash
php artisan queue:restart
```

Contoh service systemd (`/etc/systemd/system/janeta-queue.service`):

```ini
[Unit]
Description=JANETA Queue Worker
After=network.target

[Service]
User=www-data
Group=www-data
WorkingDirectory=/var/www/janeta
ExecStart=/usr/bin/php artisan queue:work --queue=router,olt --sleep=1 --tries=1 --timeout=60
Restart=always
RestartSec=3

[Install]
WantedBy=multi-user.target
```

> Task Mikrotik mencatat baris log `info` per router setiap menit. Pantau ukuran `storage/logs/laravel.log`, dan gunakan driver log `daily` atau turunkan level log di production.

## Troubleshooting

| Gejala | Penyebab umum |
|---|---|
| Reverb tidak connect di browser | Build frontend lama atau cache. Jalankan `npm run build`, lalu hard refresh. |
| `400 Connection Upgrade MUST be requested` | Header `Connection` di Nginx salah (lihat bagian Nginx). |
| `502` pada `/app/` | Reverb belum jalan atau `<REVERB_SERVER_HOST>:<REVERB_SERVER_PORT>` tidak terjangkau dari Nginx. |
| WebSocket `101` lalu langsung putus | `allowed_origins` di `config/reverb.php` atau `REVERB_APP_KEY` tidak cocok. |
| Channel private gagal subscribe | Cek request `broadcasting/auth` (419/403/500) di tab Network. |
| Request ke Telegram gagal (SSL) | `cacert.pem` belum diatur di `php.ini`. |
| Log Mikrotik tidak bertambah | Scheduler atau queue worker belum jalan, atau worker tidak mendengarkan queue `router`. |
| Job OLT tidak diproses | Worker tidak mendengarkan queue `olt`. |
| Job menumpuk di tabel `jobs` | Queue worker mati. Jalankan ulang `queue:work --queue=router,olt`. |
| Data SNMP tidak update | Jadwal `janeta:collect-snmp` nonaktif secara default (dikomentari di `routes/console.php`). Jalankan manual `php artisan janeta:collect-snmp` atau aktifkan jadwalnya. |

---

Maintained by [@cloxt01](https://github.com/cloxt01)


## Auto Provision Huawei ONT

Fitur Auto Provision membaca `display ont autofind all` dari seluruh OLT SSH aktif setiap menit melalui scheduler (`janeta:olt-autofind`). ONT baru disimpan ke `olt_ont_autofind`; menu Auto Provision menampilkan status Pending/Error. Operator memilih paket dan mengisi customer ID untuk menjalankan `ont add` serta `service-port`.

Jalankan migrasi dan seeder:

```bash
php artisan migrate
php artisan db:seed --class=OltServicePackageSeeder
php artisan db:seed --class=AccessControlSeeder
php artisan schedule:work
```

Scan AutoFind berjalan langsung dari scheduler (tanpa queue), sedangkan eksekusi provisioning memakai job `ProcessAutoProvision` di queue `olt`, sehingga queue worker harus berjalan. Semua akses SSH memakai semaphore sesi per OLT di `OltService`. Setiap paket menyimpan `ont_lineprofile_id`, `ont_srvprofile_id`, `gemport`, dan `vlan_id` secara terpisah untuk konfigurasi ONT dan service-port.
