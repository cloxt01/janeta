# JANETA — Auto Provision API

Dokumentasi integrasi API provisioning ONT untuk aplikasi eksternal.

## Base URL

`https://janeta.jangkaunet.com/api/v1/provisioning`

## Autentikasi

Kirim API key melalui header `X-API-Key` atau `Authorization: Bearer <API_KEY>`.
API client harus aktif. Jika pembatasan IP diaktifkan, IP pengirim harus diizinkan.
Jangan membagikan API key atau menyimpannya di frontend publik.

Header umum:

```http
Accept: application/json
Content-Type: application/json
X-API-Key: <API_KEY>
```

## Endpoint

| Method | Endpoint | Fungsi |
| --- | --- | --- |
| GET | /packages | Daftar paket aktif |
| POST | /requests | Buat request provisioning |
| GET | /requests | Daftar request |
| GET | /requests/{id} | Detail dan status request |

## 1. Daftar paket

```http
GET /api/v1/provisioning/packages
```

Pilih ID paket dari hasil endpoint ini untuk `package_id`. Paket menentukan OLT; tidak perlu mengirim `olt_id` atau `service_id`.

## 2. Buat request

```http
POST /api/v1/provisioning/requests
```

| Field | Wajib | Validasi |
| --- | --- | --- |
| serial_number | Ya | String 8–32 karakter, huruf dan angka |
| customer_id | Tidak | Nullable, maksimal 50 karakter; huruf, angka, titik, underscore, tanda hubung |
| description | Ya | Maksimal 100 karakter; huruf, angka, spasi, titik, underscore, tanda hubung |
| package_id | Ya | Integer, ID paket layanan yang tersedia |

Contoh:

```json
{
  "serial_number": "485754432A50C3AC",
  "customer_id": "1JN202506001971",
  "description": "1JN202506001971-VERA",
  "package_id": 1
}
```

```bash
curl -X POST 'https://janeta.jangkaunet.com/api/v1/provisioning/requests' \\
  -H 'Accept: application/json' \\
  -H 'Content-Type: application/json' \\
  -H 'X-API-Key: <API_KEY>' \\
  -d '{"serial_number":"485754432A50C3AC","customer_id":"1JN202506001971","description":"1JN202506001971-VERA","package_id":1}'
```

Gunakan ID paket yang benar dari endpoint packages. Contoh di atas bukan data paket aktual.

### Respons

HTTP 202 berarti request diterima, bukan berarti ONT sudah selesai diprovisioning. Contoh ilustrasi:

```json
{
  "success": true,
  "data": {
    "id": 123,
    "serial_number": "485754432A50C3AC",
    "olt_id": 1,
    "olt": "DUTA",
    "description": "1JN202506001971-VERA",
    "customer_id": "1JN202506001971",
    "package": "Paket Contoh",
    "status": "waiting_autofind",
    "status_url": "https://janeta.jangkaunet.com/api/v1/provisioning/requests/123",
    "created_at": "2026-12-28T10:00:00+07:00"
  },
  "meta": {}
}
```

## 3. Cek status

```http
GET /api/v1/provisioning/requests/123
```

Gunakan ID atau status_url dari respons POST. Periksa status secara berkala, jangan mengirim POST berulang untuk SN yang sama.

| Status | Arti |
| --- | --- |
| waiting_autofind | Menunggu ONT terdeteksi AutoFind |
| matched | SN cocok dan job provisioning masuk antrean |
| processing | Provisioning sedang diproses |
| completed | Provisioning selesai |
| failed | Provisioning gagal; periksa last_error |
| cancelled | Request dibatalkan |

Detail request mencakup id, serial_number, description, customer_id, package, olt, ont_id, status, last_error, created_at, dan updated_at.

## 4. Daftar request

```http
GET /api/v1/provisioning/requests?serial_number=485754432A50C3AC&status=completed&per_page=30&page=1
```

Semua filter opsional. status mengikuti daftar status di atas. per_page 1–100 (default 30), page minimal 1. Metadata pagination tersedia di meta.pagination.

## Alur provisioning

1. Ambil paket aktif dan pilih package_id.
2. Kirim request berisi SN, customer_id (opsional), description, dan package_id.
3. JANETA memvalidasi paket dan OLT terkait.
4. Jika SN ditemukan pada AutoFind terbaru di OLT paket, request menjadi matched dan job masuk antrean OLT. Jika belum ditemukan, status waiting_autofind.
5. Pantau status hingga completed, failed, atau cancelled.

Paket harus aktif, terhubung ke OLT aktif dengan SSH diaktifkan, dan memiliki ont_lineprofile_id, ont_srvprofile_id, gemport, serta vlan_id yang valid (> 0).

## Error

| HTTP | Code | Keterangan |
| --- | --- | --- |
| 401 | missing_api_key | API key tidak dikirim |
| 401 | invalid_api_key | API key tidak valid atau tidak aktif |
| 403 | ip_not_allowed | IP tidak diizinkan |
| 409 | duplicate_serial_number | SN sudah memiliki request aktif atau completed |
| 422 | package_inactive | Paket tidak aktif atau tidak ditemukan pada pemeriksaan controller |
| 422 | olt_unavailable | OLT paket tidak tersedia atau SSH tidak aktif |
| 422 | package_incomplete | Konfigurasi paket belum lengkap |
| 429 | Too Many Requests | Batas request terlampaui |

Validasi input juga dapat menghasilkan HTTP 422. Format error validasi dapat berbeda dari envelope controller.

Contoh error controller:

```json
{
  "success": false,
  "error": {
    "code": "duplicate_serial_number",
    "message": "SN ini sudah memiliki permintaan aktif atau sudah selesai.",
    "details": {
      "request_id": 123,
      "status": "completed"
    }
  }
}
```

## Rate limit

Route API menggunakan throttle 120 request/menit; endpoint POST requests juga dibatasi 10 request/menit. Jika menerima 429, tunggu sebelum mencoba lagi.

## Catatan integrasi

- SN dinormalisasi menjadi huruf kapital.
- customer_id dan description disimpan dengan trim.
- Jangan menganggap HTTP 202 sebagai status completed.
- Untuk SN yang sudah memiliki request aktif atau completed, gunakan endpoint detail berdasarkan request_id pada respons 409.
- Batas panjang di API tidak menjamin perangkat OLT menerima panjang description yang sama.
