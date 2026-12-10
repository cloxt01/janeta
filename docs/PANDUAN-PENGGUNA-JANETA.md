# Panduan Penggunaan JANETA
## Customer Care, Network Operation Center, dan Super Admin

**Aplikasi:** JANETA — JangkauNet NetOps Assistant  
**Branch dokumentasi:** `api-doc`  
**Jenis dokumen:** Panduan operasional pengguna  
**Bahasa:** Indonesia

---

## 1. Tentang JANETA

JANETA adalah aplikasi internal untuk membantu pekerjaan operasional pelanggan dan jaringan. Aplikasi menggabungkan pencarian informasi ONT, pemantauan perangkat, penanganan gangguan, provisioning ONT, serta pengelolaan akun dan hak akses.

Panduan ini berfokus pada tiga peran:

- **Customer Care (CC):** mencari informasi pelanggan dan ONT, membantu pemeriksaan awal, serta melakukan tindakan restart ONT yang diizinkan.
- **Network Operation Center (NOC):** melakukan pemeriksaan teknis jaringan, memantau port dan incident, mengelola tindakan ONT, serta menjalankan Auto Provision.
- **Super Admin:** memiliki seluruh hak akses aplikasi, termasuk pengelolaan pengguna, role, permission, perangkat, dan konfigurasi operasional yang tersedia.

Menu yang tampil dapat berbeda sesuai role dan permission akun. Jika menu atau tindakan tidak tersedia, jangan menggunakan akun orang lain; hubungi administrator JANETA untuk pemeriksaan hak akses.

## 2. Masuk dan keluar aplikasi

1. Buka alamat JANETA yang diberikan oleh administrator.
2. Masukkan email dan password akun.
3. Tekan **Login**.
4. Setelah berhasil, aplikasi membuka Dashboard sesuai hak akses akun.
5. Untuk mengakhiri sesi, gunakan menu **Logout**.

Gunakan akun masing-masing. Jangan membagikan password atau membiarkan sesi login terbuka di komputer bersama.

### Mengubah password sendiri

Buka menu pengaturan profil/password yang tersedia pada akun, masukkan password baru sesuai ketentuan aplikasi, lalu simpan. Jika tidak dapat masuk atau lupa password, hubungi administrator.

## 3. Ringkasan hak akses per peran

Hak akses berikut mengacu pada role bawaan yang didefinisikan pada konfigurasi akses JANETA di branch ini.

| Modul / tindakan | Customer Care | NOC | Super Admin |
|---|:---:|:---:|:---:|
| Dashboard | ✓ | ✓ | ✓ |
| Pencarian ONT berdasarkan ID pelanggan (live lookup) | ✓ | ✓ | ✓ |
| Pencarian ONT dari data snapshot | ✓ | ✓ | ✓ |
| Melihat status/progres request ONT | ✓ | ✓ | ✓ |
| Restart ONT | ✓ | ✓ | ✓ |
| Aktivasi ONT | — | ✓ | ✓ |
| Deaktivasi ONT | — | ✓ | ✓ |
| ONT Inspector / ringkasan kondisi ONT | — | ✓ | ✓ |
| Port Monitor | — | ✓ | ✓ |
| Daftar dan detail incident | ✓ | ✓ | ✓ |
| Auto Provision ONT | — | ✓ | ✓ |
| Peta ODP | — | ✓ | ✓ |
| Kelola OLT dan MikroTik | — | — | ✓ |
| Log aktivitas OLT, MikroTik, dan pengguna | — | — | ✓ |
| Kelola whitelist Telegram | — | — | ✓ |
| Kelola pengguna dan role | — | — | ✓ |
| Kelola permission / Access Control | — | — | ✓ |
| Melihat Live Location dan riwayat pengguna | — | — | ✓ |

**Catatan penting:**

- Tanda ✓ menunjukkan permission pada role bawaan, bukan jaminan bahwa perangkat atau layanan sedang online.
- Customer Care memiliki izin **restart** ONT, tetapi tidak memiliki izin aktivasi maupun deaktivasi.
- Permission `location.track` berarti akun dapat memberikan izin pelacakan lokasi perangkatnya sendiri. Itu tidak sama dengan izin melihat peta lokasi pengguna lain.
- Super Admin memperoleh seluruh permission yang terdaftar. Akses tertentu tetap bergantung pada konfigurasi perangkat, konektivitas, worker, scheduler, dan layanan pendukung.
- Administrator dapat memberikan permission tambahan secara langsung kepada akun. Karena itu, hak akses aktual dapat berbeda dari tabel role bawaan.

---

# BAGIAN A — CUSTOMER CARE (CC)

## 4. Tugas utama Customer Care

Customer Care menggunakan JANETA untuk memperoleh informasi teknis awal sebelum memberikan jawaban atau meneruskan gangguan kepada NOC.

Aktivitas utama:

1. Memastikan identitas pelanggan melalui ID Customer.
2. Mengambil kondisi ONT dari OLT.
3. Memeriksa informasi perangkat dan status koneksi.
4. Melakukan restart ONT jika memang diperlukan dan telah mengikuti prosedur layanan.
5. Melihat incident yang mungkin berkaitan dengan gangguan pelanggan.

Customer Care tidak bertugas mengubah konfigurasi OLT, mengaktifkan/menonaktifkan ONT, atau menjalankan provisioning.

## 5. Mencari ONT pelanggan

1. Buka menu **Cari ONT**.
2. Masukkan **ID Customer** dengan benar.
3. Tekan **Cari Perangkat**.
4. JANETA memasukkan permintaan ke antrean pemrosesan OLT.
5. Tunggu tampilan proses sampai hasil tersedia.

Proses dapat menampilkan tahapan antrean dan pemrosesan. Jangan menekan tombol pencarian berkali-kali untuk permintaan yang sama. Tunggu sampai proses selesai atau tampilkan pesan kegagalan.

### Informasi yang perlu diperiksa

Saat hasil tersedia, periksa informasi yang ditampilkan, sesuai ketersediaan data:

- Identitas pelanggan dan deskripsi layanan.
- Nama OLT dan posisi ONT (frame/slot/port/ONT ID).
- Serial Number (SN) dan model ONT.
- Status ONT, misalnya online atau offline.
- Daya optik RX/TX dan parameter perangkat.
- Informasi WAN jika berhasil dibaca dari perangkat.
- Informasi Wi-Fi jika opsi pengambilan data Wi-Fi digunakan dan perangkat mendukungnya.

Nilai yang kosong atau tidak tersedia bukan berarti nilainya nol. Perhatikan waktu pembaruan data dan pesan dari JANETA.

### Jika pelanggan tidak ditemukan

- Pastikan ID Customer tidak salah ketik.
- Pastikan ID yang digunakan merupakan ID pelanggan yang terdaftar pada sistem sumber.
- Coba ulang satu kali setelah memastikan input benar.
- Jika tetap tidak ditemukan, catat ID pelanggan dan waktu pemeriksaan, lalu eskalasikan ke NOC.

## 6. Mencari ONT dari data snapshot

Fitur pencarian data ONT dapat membantu menemukan perangkat berdasarkan informasi yang telah dikumpulkan scraper, seperti:

- ID Customer.
- Nama pelanggan.
- Serial Number atau teks serial.
- Deskripsi ONT.

Gunakan hasil pencarian untuk menemukan perangkat yang tepat, lalu buka detailnya. Data snapshot merupakan hasil pengumpulan terakhir, sehingga waktu pembaruan harus diperhatikan. Untuk pemeriksaan langsung, gunakan fitur **Cari ONT** berdasarkan ID Customer.

## 7. Restart ONT oleh Customer Care

Restart hanya dilakukan setelah memastikan pelanggan dan perangkat yang dipilih benar serta sesuai SOP internal.

1. Cari ONT pelanggan.
2. Cocokkan nama/ID pelanggan, SN, OLT, dan posisi ONT.
3. Pastikan pelanggan sudah diberi informasi bahwa koneksi akan terputus sementara.
4. Pilih tindakan **Restart** pada perangkat.
5. Konfirmasi tindakan jika aplikasi memintanya.
6. Tunggu status request sampai selesai.
7. Lakukan pemeriksaan ulang untuk memastikan perangkat kembali online.

Permintaan restart diproses melalui antrean OLT. Status awal yang diterima berarti permintaan telah diterima aplikasi, bukan berarti ONT sudah berhasil restart.

**Jangan** melakukan restart berulang ketika request sebelumnya masih berjalan. Jika gagal, simpan pesan error dan eskalasikan ke NOC.

## 8. Melihat incident pelanggan

1. Buka menu **Incident** jika tersedia.
2. Gunakan filter status untuk melihat incident aktif atau yang sudah selesai.
3. Cari berdasarkan ID pelanggan, nama OLT, ID incident, atau posisi port jika diketahui.
4. Buka detail incident untuk melihat pelanggan terdampak, waktu mulai gangguan, dan waktu pemulihan.

Gunakan informasi ini sebagai konteks saat menjawab pelanggan. Incident merupakan informasi gangguan jaringan; jangan menyimpulkan penyebab akhir hanya dari status incident.

## 9. Informasi yang disiapkan saat eskalasi ke NOC

Sertakan informasi berikut agar pemeriksaan teknis lebih cepat:

- ID Customer dan nama pelanggan.
- SN ONT.
- Nama OLT dan posisi frame/slot/port/ONT ID.
- Status ONT dan nilai RX power jika tersedia.
- Waktu pemeriksaan.
- Tindakan yang sudah dilakukan, termasuk hasil restart.
- Pesan error atau ID request jika ada.
- Apakah pelanggan lain di area/port yang sama mengalami gangguan.

Jangan mengirim password, API key, atau kredensial perangkat melalui tiket/chat eskalasi.

---

# BAGIAN B — NETWORK OPERATION CENTER (NOC)

## 10. Tugas utama NOC

NOC menggunakan JANETA untuk pemeriksaan dan penanganan teknis jaringan, antara lain:

- Memeriksa ONT dan parameter perangkat.
- Memantau kondisi port GPON.
- Meninjau incident dan pemulihan pelanggan.
- Menjalankan tindakan ONT yang diizinkan.
- Mengirim permintaan Auto Provision ONT.
- Melihat peta ODP sebagai referensi lokasi jaringan.

## 11. Pemeriksaan ONT

Gunakan **Cari ONT** untuk pemeriksaan langsung berdasarkan ID Customer. Untuk pencarian berdasarkan SN, nama pelanggan, atau deskripsi, gunakan fasilitas pencarian snapshot/ONT yang tersedia.

Gunakan **ONT Inspector** untuk melihat gambaran kondisi ONT dari data snapshot, antara lain:

- Total ONT dan jumlah ONT online.
- Distribusi vendor dan model.
- ONT dengan RX power yang perlu diperiksa.
- Perangkat dengan CPU, memory, atau temperatur tinggi.
- Daftar ONT dan filter yang tersedia.

ONT Inspector membaca data snapshot yang sudah dikumpulkan. Jika data terlihat lama, periksa waktu scrape terakhir dan status scheduler scraper sebelum menyimpulkan kondisi perangkat saat ini. Optical RX/TX tidak diperbarui oleh scheduler; untuk memeriksa daya optik terkini, lakukan **Cari ONT** melalui halaman ONT Lookup.

## 12. Port Monitor

Port Monitor digunakan untuk melihat ringkasan ONT pada port GPON berdasarkan data pemantauan yang tersedia.

1. Buka **Tools → Port Monitor**.
2. Pilih OLT yang akan diperiksa.
3. Tentukan frame sesuai kebutuhan.
4. Tekan **Muat ulang**.
5. Periksa ringkasan jumlah ONT dan tampilan port.

Status yang ditampilkan dapat mencakup:

- **Online:** ONT terdeteksi dalam kondisi online.
- **Offline:** ONT terdaftar tetapi tidak online.
- **LOS:** indikasi kehilangan sinyal optik.
- **Inactive / kosong:** port atau posisi tidak memiliki ONT aktif/terdeteksi, sesuai data yang tersedia.

Port Monitor menggunakan data snapshot hasil pengumpulan. Pada konfigurasi SSH, proses pengumpulan dilakukan oleh scraper melalui ONT Summary. Jika data belum tersedia, periksa scheduler scraper dan log terkait.

### Langkah analisis gangguan port

1. Periksa apakah hanya satu ONT atau banyak ONT pada port yang sama terdampak.
2. Cocokkan frame/slot/port dengan deskripsi lokasi atau ODP.
3. Periksa incident yang terkait dengan posisi port tersebut.
4. Jalankan ONT Lookup untuk memeriksa nilai optical RX/TX terkini dan status ONT yang terdampak.
5. Tentukan apakah gangguan bersifat individual atau berpotensi gangguan bersama.
6. Catat hasil pemeriksaan dan koordinasikan tindak lanjut lapangan bila diperlukan.

## 13. Incident

Menu **Incident** menampilkan gangguan yang direkam sistem, baik yang masih aktif maupun yang sudah pulih.

### Daftar incident

- Pilih status **Active** untuk gangguan yang belum selesai.
- Pilih **Resolved** untuk gangguan yang telah pulih.
- Pilih **All** untuk melihat keduanya.
- Gunakan pencarian berdasarkan nama OLT, ID pelanggan, ID incident, atau posisi frame/slot/port.

### Detail incident

Buka satu incident untuk melihat:

- OLT dan posisi port terdampak.
- Deskripsi port jika tersedia.
- Jumlah pelanggan/ONT terdampak.
- Waktu mulai gangguan.
- Status pemulihan masing-masing pelanggan.
- Waktu pemulihan dan jumlah pelanggan yang sudah pulih.

Incident dapat diperbarui oleh proses rekonsiliasi scraper. Port yang gagal dipindai tidak boleh dianggap telah pulih. Pastikan hasil pemindaian dan kondisi pelanggan sesuai sebelum menyatakan gangguan selesai.

## 14. Auto Provision ONT

Auto Provision digunakan untuk menyimpan permintaan provisioning berdasarkan SN dan paket layanan. Sistem menunggu AutoFind menemukan SN pada OLT, lalu memasukkan pekerjaan provisioning ke antrean secara otomatis.

### Sebelum mengirim permintaan

Pastikan:

- SN berasal dari label/perangkat yang benar.
- Paket layanan yang dipilih memang sesuai permintaan pelanggan.
- Paket yang tersedia berstatus aktif dan parameternya sudah disiapkan administrator.
- Data pelanggan (jika diisi) benar.

### Mengirim permintaan provisioning

1. Buka menu **Auto Provision**.
2. Masukkan **Serial Number (SN)** ONT.
3. Pilih **Paket Layanan**.
4. Isi **Customer ID** jika tersedia/diperlukan.
5. Periksa ulang data.
6. Tekan tombol simpan/kirim permintaan.
7. Pantau status permintaan pada daftar request.

SN dinormalisasi menjadi huruf kapital. Satu SN tidak dapat memiliki permintaan aktif/selesai yang duplikat.

### Arti status provisioning

| Status | Arti | Tindakan |
|---|---|---|
| `waiting_autofind` | Permintaan tersimpan dan menunggu AutoFind menemukan SN. | Tunggu hasil AutoFind; jangan membuat request duplikat. |
| `matched` | SN ditemukan dan dikaitkan dengan OLT. | Pekerjaan masuk antrean provisioning. |
| `processing` | Provisioning sedang dikerjakan. | Tunggu hasil; jangan mengulang proses. |
| `completed` | Proses provisioning selesai menurut aplikasi. | Lakukan verifikasi layanan/ONT sesuai SOP. |
| `failed` | Provisioning gagal atau perlu pemeriksaan. | Baca pesan error dan periksa kondisi OLT/ONT sebelum retry. |
| `cancelled` | Permintaan dibatalkan. | Buat permintaan baru hanya jika memang diperlukan. |

Jika SN sudah ditemukan oleh AutoFind, JANETA langsung mengantrekan provisioning. Jika belum ditemukan, permintaan tetap menunggu proses AutoFind terjadwal. Jika SN terdeteksi pada lebih dari satu OLT, sistem menandai permintaan gagal agar lokasi perangkat diperiksa terlebih dahulu.

### Retry dan pembatalan

- **Retry** hanya tersedia untuk permintaan berstatus gagal dan jika SN ditemukan kembali secara tunggal oleh AutoFind.
- **Cancel** hanya dapat dilakukan pada status menunggu AutoFind atau gagal.
- Request yang sudah matched, processing, atau completed tidak dapat dibatalkan melalui mekanisme ini.
- Jangan melakukan retry sebelum membaca pesan error dan memastikan penyebab kegagalan sudah ditangani.

### Verifikasi setelah provisioning

Setelah status completed:

1. Cari ONT menggunakan SN atau ID pelanggan.
2. Pastikan ONT berada pada OLT dan posisi yang benar.
3. Periksa status online dan parameter optik.
4. Pastikan layanan pelanggan berjalan sesuai paket.
5. Catat hasil verifikasi.

Status completed bukan pengganti uji layanan end-to-end.

## 15. Aktivasi, deaktivasi, dan restart ONT

NOC memiliki permission untuk melakukan restart, aktivasi, dan deaktivasi ONT.

Sebelum tindakan:

1. Pastikan identitas pelanggan, SN, dan koordinat ONT benar.
2. Pastikan tiket/perintah kerja dan persetujuan operasional sesuai SOP.
3. Periksa dampak tindakan terhadap pelanggan.
4. Pilih tindakan yang benar dan pantau hasil request.

Aktivasi/deaktivasi berdampak langsung pada layanan. Gunakan hanya untuk tujuan operasional yang sah dan terdokumentasi.

## 16. Peta ODP

Gunakan menu peta ODP untuk melihat data ODP yang tersedia. Peta dapat membantu menghubungkan informasi pelanggan/port dengan lokasi distribusi jaringan.

Data peta bergantung pada file KMZ/KML yang telah diimpor oleh pihak yang memiliki izin. Jika titik ODP tidak tampil atau lokasinya tidak sesuai, laporkan kepada administrator untuk pemeriksaan data sumber.

---

# BAGIAN C — SUPER ADMIN

## 17. Tanggung jawab Super Admin

Super Admin bertanggung jawab atas administrasi dan keamanan penggunaan JANETA. Role ini memiliki semua permission yang terdaftar pada aplikasi, sehingga akun Super Admin harus dibatasi kepada personel yang benar-benar bertanggung jawab.

Tugas utama:

- Membuat dan menonaktifkan/menghapus akun sesuai kebijakan.
- Menetapkan role pengguna.
- Mengatur permission role dan permission khusus pengguna.
- Mengelola data koneksi OLT dan MikroTik.
- Mengelola whitelist Telegram.
- Memantau log aktivitas.
- Memeriksa lokasi pengguna jika kebijakan operasional mengizinkan.
- Memastikan konfigurasi pendukung aplikasi tersedia.

## 18. Mengelola pengguna

1. Buka menu **Users / Pengguna**.
2. Pilih tambah pengguna.
3. Isi nama, email, password awal, dan role.
4. Simpan akun.
5. Sampaikan kredensial awal melalui kanal yang aman dan minta pengguna mengganti password sesuai kebijakan.

Untuk mengubah akun:

1. Cari pengguna pada daftar.
2. Ubah nama atau email bila diperlukan.
3. Pilih role yang sesuai.
4. Isi password hanya jika memang ingin menggantinya; kosongkan jika tidak ingin mengubah password.
5. Simpan perubahan.

Akun yang sedang digunakan tidak dapat dihapus dari sesi itu sendiri. Periksa kembali pengguna dan role sebelum menyimpan perubahan.

### Role bawaan

| Nama role sistem | Nama tampilan | Penggunaan |
|---|---|---|
| `customer-care` | Customer Care | Pemeriksaan pelanggan dan tindakan terbatas sesuai permission. |
| `noc` | Network Operation Center | Operasional teknis jaringan dan provisioning. |
| `admin` | Admin | Administrasi operasional dan pengguna sesuai permission role Admin. |
| `super-admin` | Super Admin | Seluruh hak akses aplikasi. |

Gunakan nama role sistem yang tepat saat melakukan integrasi atau pemeriksaan teknis. Nama tampilan pada UI dapat berbeda dari nama internal.

## 19. Mengatur Access Control

Buka **Access Control** untuk mengelola role dan permission.

Halaman ini menyediakan:

- Daftar role.
- Daftar permission yang dikelompokkan berdasarkan modul.
- Jumlah pengguna pada setiap role.
- Pengaturan permission untuk role.
- Pengaturan role untuk pengguna.
- Permission langsung untuk pengguna tertentu.

### Prinsip pemberian akses

- Terapkan prinsip **least privilege**: berikan akses minimum yang diperlukan untuk pekerjaan.
- Customer Care tidak perlu diberi akses aktivasi/deaktivasi atau provisioning.
- NOC diberi permission operasional yang dibutuhkan, bukan akses administrasi sistem tanpa alasan.
- Permission langsung pada pengguna dapat membuat hak akses efektif berbeda dari role. Periksa keduanya ketika menyelidiki akses yang tidak sesuai.
- Uji akses setelah perubahan dengan akun/role yang bersangkutan.

### Perlindungan role Super Admin

Role internal `super-admin` dilindungi dari perubahan nama, penghapusan, dan perubahan permission melalui pengelolaan role. Jangan membuat role lain dengan tujuan menggantikan perlindungan tersebut.

Pada instalasi awal, email Super Admin dapat ditentukan melalui `JANETA_SUPER_ADMIN_EMAIL` ketika menjalankan seeder Access Control. Pastikan akun dengan email tersebut sudah ada sebelum proses seeding.

## 20. Mengelola OLT

Buka menu **OLT** untuk melihat daftar perangkat OLT. Super Admin dapat:

- Menambahkan OLT.
- Mengubah nama/host dan konfigurasi koneksi.
- Mengaktifkan atau menonaktifkan OLT.
- Menguji koneksi layanan.
- Menghapus data OLT sesuai prosedur.

Konfigurasi dapat mencakup akses SSH dan/atau SNMP sesuai perangkat dan instalasi. Saat memperbarui data, masukkan kredensial baru hanya jika memang ingin menggantinya. Kredensial yang tidak ditampilkan kembali tidak berarti nilainya kosong.

**Peringatan:** perubahan host, port, username, password, atau status koneksi dapat mengganggu operasi NOC. Lakukan perubahan pada waktu yang disepakati dan uji koneksi setelah menyimpan.

## 21. Mengelola MikroTik

Buka menu **Router → MikroTik** untuk melihat dan mengelola perangkat router yang terdaftar.

Super Admin dapat menambah, mengubah, menghapus, menguji koneksi, dan menjalankan capture sesuai permission. Konfigurasi dapat menggunakan RouterOS API, SSH, atau SNMP sesuai pengaturan perangkat.

Periksa nama router, alamat host, port, metode koneksi, serta status aktif sebelum menyimpan. Jangan menaruh kredensial perangkat pada dokumentasi, tiket, atau pesan yang dapat diakses pihak tidak berwenang.

## 22. Whitelist Telegram

Buka menu perangkat/Telegram untuk mengelola whitelist bot.

Pastikan setiap identitas Telegram yang diberi akses ditautkan ke akun JANETA yang benar. Akses bot menggunakan role dan permission akun portal yang ditautkan. ID grup saja tidak otomatis memberikan hak akses kepada semua anggota.

Saat personel pindah tugas atau tidak lagi berwenang, cabut akses whitelist atau tautan akun sesuai prosedur keamanan.

## 23. Audit dan activity log

Gunakan menu log yang tersedia untuk memeriksa aktivitas:

- **OLT Activity:** aktivitas/request yang berkaitan dengan operasi OLT.
- **MikroTik Activity:** aktivitas yang dikumpulkan dari perangkat MikroTik.
- **User Activity / Audit Log:** aktivitas akun, login, dan perubahan data.

Log membantu penelusuran kejadian, tetapi bukan pengganti tiket kerja atau catatan perubahan resmi. Saat investigasi, catat waktu, akun, perangkat, jenis tindakan, status, dan hasilnya.

## 24. Live Location

Fitur lokasi bergantung pada permission dan persetujuan browser/perangkat pengguna.

- Pengguna harus memberikan izin lokasi pada perangkat/browser.
- `location.track` mengizinkan akun mengirim pembaruan lokasinya sendiri.
- `location.view` digunakan untuk melihat lokasi langsung.
- `location.history` digunakan untuk melihat riwayat lokasi.

Gunakan data lokasi hanya untuk kebutuhan operasional yang sah, dengan mengikuti kebijakan privasi dan ketentuan internal perusahaan.

---

## 25. Panduan penanganan masalah umum

| Gejala | Pemeriksaan awal | Tindak lanjut |
|---|---|---|
| Login ditolak | Periksa email, password, dan status akun. | Minta reset password kepada administrator. |
| Menu tidak terlihat | Periksa role dan permission akun. | Minta Super Admin memeriksa Access Control. |
| Pencarian ONT gagal | Periksa ID Customer dan koneksi OLT. | Catat pesan error dan eskalasi ke NOC. |
| Request ONT lama di antrean | Periksa worker queue OLT dan log aplikasi. | Hubungi pengelola layanan JANETA; jangan kirim request berulang. |
| Hasil ONT tidak terbaru | Periksa waktu snapshot/scrape terakhir. | Periksa scheduler scraper dan koneksi OLT. |
| Port Monitor tidak memiliki data | Periksa OLT aktif dan snapshot SSH/SNMP. | Periksa scheduler/collector serta log scraper/SNMP. |
| Provisioning menunggu AutoFind | Pastikan ONT menyala dan SN benar. | Tunggu AutoFind berjalan; periksa layanan scheduler. |
| Provisioning gagal | Baca pesan error pada request. | Periksa SN, OLT, paket, profil, VLAN, dan kondisi perangkat sebelum retry. |
| Status perangkat tidak berubah | Periksa koneksi dan status perangkat secara langsung. | Eskalasi dengan nama perangkat, waktu, dan hasil pengujian. |
| Update realtime tidak muncul | Periksa koneksi browser dan layanan Reverb. | Laporkan waktu kejadian dan halaman yang digunakan. |

## 26. Praktik keamanan dan operasional

1. Gunakan akun pribadi; jangan berbagi akun.
2. Jangan membagikan password, API key, token Telegram, community SNMP, atau kredensial perangkat.
3. Cocokkan ID pelanggan, SN, OLT, dan posisi ONT sebelum menjalankan tindakan.
4. Jangan mengulang request yang masih berjalan.
5. Dokumentasikan tindakan yang berdampak pada layanan pelanggan.
6. Gunakan permission minimum sesuai tugas.
7. Laporkan data pelanggan yang tidak sesuai atau data snapshot yang terlalu lama.
8. Jangan menganggap status antrean sebagai bukti bahwa operasi perangkat telah berhasil.
9. Untuk tindakan berisiko seperti deaktivasi ONT atau perubahan koneksi perangkat, ikuti persetujuan dan SOP internal.
10. Jika terjadi anomali, simpan waktu kejadian, identitas perangkat, ID request, dan pesan error tanpa menyertakan rahasia akses.

## 27. Catatan operasional untuk pengelola aplikasi

Panduan pengguna ini menjelaskan perilaku aplikasi yang terlihat oleh pengguna. Operasi tertentu membutuhkan layanan pendukung yang harus dijalankan oleh tim pengelola, antara lain:

- Worker queue untuk pekerjaan OLT dan MikroTik.
- Laravel Reverb untuk pembaruan status realtime.
- Scheduler untuk AutoFind, scraper, dan pengumpulan log.
- Koneksi database utama dan database snapshot/billing sesuai konfigurasi.
- Koneksi jaringan dari server JANETA menuju OLT, MikroTik, dan layanan eksternal.

Jika layanan pendukung berhenti, menu masih mungkin dapat dibuka tetapi proses dapat tertunda atau data tidak diperbarui. Pengguna sebaiknya melaporkan gejala kepada pengelola aplikasi, bukan mencoba mengubah konfigurasi server.

---

**Akhir dokumen — Panduan Penggunaan JANETA**

## 28. Melaporkan error dari halaman JANETA

Jika terjadi kesalahan teknis pada halaman, JANETA dapat menampilkan panel error yang berisi pesan, Request ID, halaman, metode request, status HTTP, dan detail teknis yang aman untuk dibagikan.

1. Baca pesan error yang muncul.
2. Pilih **Salin informasi** untuk menyalin detail dan Request ID.
3. Untuk error browser, JavaScript, atau jaringan, pilih **Kirim ke administrator** agar laporan diteruskan melalui Telegram.
4. Untuk error server, JANETA mengirim notifikasi otomatis kepada administrator. Salin Request ID jika perlu melakukan eskalasi lanjutan.

Laporan tidak menyertakan password, cookie, token, atau isi form. Jangan menambahkan rahasia akses saat mengirim laporan manual.

Administrator menerima notifikasi melalui Telegram jika akun Telegram mereka sudah ditautkan pada whitelist JANETA dan user terkait memiliki role Admin atau Super Admin.
