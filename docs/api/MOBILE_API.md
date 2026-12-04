# Vasetra Mobile API v1

Panduan integrasi aplikasi Flutter (Android & iOS) dengan backend Vasetra.

- **Base URL**: `{APP_URL}/api/v1`, contoh lokal `http://localhost/arunika-inventa/public/api/v1`
- **Format**: JSON (`Accept: application/json` wajib di setiap request)
- **Autentikasi**: Bearer token (Laravel Sanctum), header `Authorization: Bearer <token>`
- **Koleksi Postman**: [`Vasetra-Mobile-API.postman_collection.json`](Vasetra-Mobile-API.postman_collection.json)

> **Pembaruan 4 Des 2026** (aditif, aplikasi lama tetap jalan):
> - Endpoint baru **BAST** (berita acara serah terima): daftar, detail, konfirmasi "Saya terima", dan `print_url`
>   untuk cetak / simpan PDF. Lihat [3.20](#320-bast-berita-acara-serah-terima-).
> - `GET /me` → `features.handover_document` & `features.pending_handovers` (badge).
> - `GET /branch-transfers/{id}` → **`handover`** (BAST mutasi; `null` bila fitur tidak aktif / belum diterima).
> - Notifikasi `type = handover` → `target.screen = handover` (`id` = BAST).
> - Notifikasi tertutup otomatis: mutasi yang sudah **diterima / dibatalkan** menandai notifikasi "Mutasi aset masuk"
>   milik semua penerima sebagai dibaca (judul diganti "… sudah diterima"). Membuka detail mutasi / BAST juga
>   menandai notifikasinya dibaca. Aplikasi cukup memuat ulang `unread-count` setelah kembali dari layar detail.
> - Multi-PT: menyetujui / menolak **penghapusan aset** (`/approvals/disposal/{id}/…`) kini dibatasi cakupan cabang / PT
>   user (di luar cakupan → 404), sama dengan daftar di web.
> - Mutasi lama (diterima sebelum BAST aktif) otomatis dibuatkan BAST saat detailnya dibuka; data lain lewat
>   `php artisan bast:backfill` di server.
>
> **Pembaruan 2 Des 2026 (b)** (aditif): pembelian paket kini dikenai **pajak (PPN, bawaan 11%, diatur dari Backoffice)** dan
> bisa memakai **kode voucher** (persen / nominal). Pembelian tetap di web (`manage_url`); `GET /admin/subscription/payments`
> menambah `subtotal_amount`, `voucher_code`, `voucher_discount`, `tax_name`, `tax_rate`, `tax_amount`.
>
> **Pembaruan 2 Des 2026** (aditif, aplikasi lama tetap jalan):
> - **Multi-PT di aplikasi**: `GET /me` → `user.scope` (`all` / `entity` / `branch`), `GET /branches` → `entities[]` + `in_scope`,
>   dan parameter **`entity_id`** / `branch_id` di daftar & ringkasan. Lihat [Multi-PT](#multi-pt-holding--anak-pt--cabang).
> - `GET /me` → `user.position` (jabatan dari Struktur organisasi, Enterprise).
> - `GET /dashboard`: angka perusahaan (nilai aset, biaya, tren, komposisi) hanya terisi bila user punya `report.view`; penanda `company_stats`.
> - Notifikasi `asset_request` → `target.screen = asset_request`; `asset_disposal_request` → `approvals` (dulu keliru `maintenance_request`).
> - Audit trail login mobile menyimpan perangkat (`device_name`), versi aplikasi & IP.
>
> **Pembaruan 1 Des 2026** (semua aditif, aplikasi lama tetap jalan):
> - **Login multi-perangkat**: login di HP lain tidak lagi mengeluarkan HP pertama (penyebab "baru 1 menit tiba-tiba ter-logout"). Kirim `device_id` saat login. Lihat [3.1](#31-publik--autentikasi).
> - `GET /me` → objek baru **`features`** (fitur paket & pengaturan perusahaan, badge). Lihat [3.1](#31-publik--autentikasi).
> - **Checklist maintenance** saat Complete (`checklist[...]`). Lihat [3.6](#36-maintenance-).
> - Endpoint baru: **Persetujuan Saya** ([3.17](#317-persetujuan-saya-approval-berjenjang-)), **Permintaan Aset** ([3.18](#318-permintaan-aset-)), **Konfirmasi Pekerjaan** ([3.19](#319-konfirmasi-pekerjaan-pelapor-)).
> - Ringkasan tugas untuk aplikasi Flutter: [bagian 8](#8-daftar-pekerjaan-aplikasi-flutter).

---

## 1. Aturan umum

### Format respons

Sukses:

```json
{ "success": true, "message": "opsional", "data": { ... } }
```

Daftar ber-halaman menambahkan `pagination`:

```json
{
  "success": true,
  "data": { "assets": [ ... ] },
  "pagination": { "current_page": 1, "last_page": 3, "per_page": 20, "total": 47, "from": 1, "to": 20 }
}
```

Parameter `per_page` (1–100, default 20) dan `page` berlaku untuk semua endpoint ber-halaman.

Gagal:

```json
{ "success": false, "message": "Pesan untuk ditampilkan ke user", "code": "VALIDATION_ERROR", "errors": { "field": ["pesan"] } }
```

Tampilkan `message` ke user. Pakai `code` untuk logika aplikasi. `errors` hanya ada untuk kesalahan per-field.

### Kode error yang perlu ditangani

| HTTP | `code` | Tindakan di aplikasi |
|---|---|---|
| 401 | `UNAUTHENTICATED` | Token tidak valid/kedaluwarsa → hapus token, buka halaman login |
| 403 | `FORBIDDEN` | Tidak punya izin → sembunyikan fitur / tampilkan pesan |
| 403 | `SUBSCRIPTION_EXPIRED` | Langganan perusahaan berakhir → layar "Langganan berakhir" |
| 403 | `ACCOUNT_INACTIVE` | Akun dinonaktifkan admin |
| 403 | `EMAIL_NOT_VERIFIED` | Minta user verifikasi email (link dikirim via email) |
| 404 | `NOT_FOUND` | Data tidak ada / milik perusahaan lain |
| 422 | `VALIDATION_ERROR` dan kode khusus modul | Tampilkan `errors` di field form |
| 422 | `PLAN_LIMIT_REACHED` | Kuota aset/user/**cabang** paket penuh → info hubungi admin / upgrade |
| 404 | `ASSET_NOT_FOUND` | Scan audit: QR / kode bukan aset perusahaan ini → bunyi gagal, tetap di layar scan |
| 422 | `BRANCH_MISMATCH` | Serah terima ke user di cabang lain → pilih penerima dari `GET /lookups/users?asset_id=` |
| 403 | `BRANCH_RESTRICTED` | Fitur khusus kantor pusat (Vasetra AI) dibuka user cabang → sembunyikan tombol bila `user.branch_restricted = true` |
| 422 | `STORAGE_QUOTA_EXCEEDED` | Kuota penyimpanan penuh |
| 409 | `ALREADY_TAKEN` | Request sudah diambil teknisi lain (`message` menyebut namanya) → muat ulang daftar |
| 403 | `NOT_HANDLER` | Request sedang ditangani teknisi lain |
| 422 | `INVALID_STATUS` | Status request tidak sesuai (mis. ubah/batal setelah diambil) |
| 422 | `ACTIVE_REQUEST_EXISTS` | Aset masih punya request aktif (`data.request` berisi request tersebut) |
| 403 | `CANNOT_MODIFY_SELF` | Tidak boleh menonaktifkan/menghapus/mengganti role akun sendiri |
| 403 | `SYSTEM_ROLE` | Role Administrator tidak dapat diubah |
| 422 | `ROLE_IN_USE`, `IN_USE`, `USER_HAS_ASSETS` | Data masih dipakai, tidak bisa dihapus |
| 403 | `PASSWORD_CHANGE_REQUIRED` | Password awal (dibuat admin / hasil import) belum diganti → paksa layar ganti password. Yang tetap boleh: `/profile*`, `/account/delete`, `/devices`, `/notifications*`, `/logout`, `/app-info` |
| 403 | `COMPANY_SUSPENDED` | Perusahaan ditangguhkan tim Vasetra → hapus token, tampilkan pesan, kembali ke login |
| 426 | `UPGRADE_REQUIRED` | Versi aplikasi di bawah minimal → layar wajib update; `data.store_url` berisi link toko |
| 503 | `MAINTENANCE` | Mode pemeliharaan aplikasi aktif → layar "sedang pemeliharaan" + tombol coba lagi |
| 422 | `INVALID_PASSWORD` | Password salah saat hapus akun |
| 422 | `CHECKLIST_INVALID` | Checklist maintenance belum lengkap / di luar format → tampilkan `errors["checklist.{item_id}"]` di butir terkait |
| 422 | `APPROVAL_NOT_ALLOWED` | Tidak boleh memutuskan (pengajuan sendiri, bukan giliran Anda, sudah diputuskan) |
| 422 | `ALREADY_CONFIRMED` | Hasil pekerjaan sudah dikonfirmasi / dikomplain sebelumnya → muat ulang |
| 403 | `FEATURE_NOT_AVAILABLE` | Fitur Enterprise belum ada di paket → sembunyikan menu sesuai `features` di `/me` |
| 429 | `TOO_MANY_LOGIN_ATTEMPTS` | Login dikunci; tampilkan hitung mundur dari `retry_after` (detik) |
| 429 | `RATE_LIMITED` | Terlalu banyak request; coba lagi nanti |
| 500 | `SERVER_ERROR` | Tampilkan pesan umum + tombol coba lagi |

### Header wajib dari aplikasi

Kirim di **setiap** request agar server bisa memaksa update & mode pemeliharaan:

```
Accept: application/json
X-App-Platform: android        # android | ios | web
X-App-Version: 1.0.0           # versi aplikasi (pubspec.yaml)
```

Versi minimal, versi terbaru, link toko, dan mode pemeliharaan diatur di **Backoffice › Aplikasi mobile** (bukan .env).

**Saat dites di browser (Flutter web)** kirim `X-App-Platform: web` (`kIsWeb`). Server tidak menolaknya:
pengecekan versi & pemeliharaan memakai aturan **android**. Yang berbeda di web hanya pendaftaran
token push: `POST /devices` hanya menerima `android`/`ios`, jadi **lewati pendaftaran FCM saat `kIsWeb`**.

`X-App-Version` sebaiknya diambil otomatis dari `package_info_plus` (`PackageInfo.version`) agar selalu sama dengan `pubspec.yaml`.

### Bahasa (`X-App-Locale`)

```
X-App-Locale: id               # id | en — bahasa yang dipilih user di aplikasi
```

Pada request yang sudah login, server menyimpan nilainya ke `users.locale` (hanya bila berubah). Dipakai untuk:

- **Push notification**: judul & isi dikirim dalam bahasa penerima.
- **`GET /notifications`**: `title` & `message` diterjemahkan sesuai bahasa user saat ini.

Notifikasi lama (sebelum fitur ini) tetap tampil dengan teks aslinya. Dasbor web selalu berbahasa Indonesia.
Menambah teks notifikasi baru: pakai `App\Support\NotificationText::make()` lalu tambahkan terjemahannya di `lang/en.json`.

### Tanggal & angka

- Tanggal saja: `YYYY-MM-DD`. Tanggal+jam: ISO 8601 dengan zona waktu (`2026-11-05T13:35:57+07:00`).
- Uang dalam Rupiah (angka, tanpa format). Ukuran storage dalam **byte**.
- Kuota `limit: null` artinya **tanpa batas**.

### Upload file

Endpoint dengan file memakai `multipart/form-data`. Array file dikirim sebagai `asset_photos[]`, `photos[]`, dll.
Untuk endpoint `PUT` yang membawa file, kirim **POST** dengan field tambahan `_method=PUT`.

### Izin (permission)

`GET /me` mengembalikan `permissions` (daftar kode). Tampilkan menu/tombol hanya jika kode terkait ada:

| Fitur | Permission |
|---|---|
| Lihat semua aset | `asset.view` |
| Scan QR | `asset.view` / `asset.my` / `maintenance.create` (detail lengkap hanya untuk administrator & pemegang aset) |
| Menu **Aset Saya**, request saya, foto aset yang dipegang | `asset.my` (server juga menerima `asset.view` / `maintenance.create`) |
| Riwayat maintenance aset sendiri | `asset.my` → `GET /my-assets/{id}/maintenances` |
| Tambah aset | `asset.create` |
| Ubah aset, assign/transfer/return | `asset.edit` |
| Pindah lokasi aset | `asset.move` (riwayat lokasi: `asset.view` atau `asset.move`) |
| Penghapusan aset (rusak/hilang/dijual/dihibahkan) | `asset.dispose` — **hanya di dashboard web**; aplikasi cukup menampilkan statusnya |
| Hapus aset | `asset.delete` |
| Buat / ubah / batalkan request maintenance | `maintenance.create` |
| Lihat jadwal maintenance & request tim | `maintenance.view` |
| Ambil/progres/selesaikan request (teknisi) | `maintenance.edit` |
| Isi checklist saat Selesaikan (fitur `maintenance_checklist`) | `maintenance.edit` — tidak perlu izin lain (`maintenance.checklist` hanya untuk kelola template di web) |
| Grafik & ringkasan aset di Beranda + tab Laporan | `report.view` (export Excel: `report.export`) — Manager/Supervisor cukup dicentang ini di role-nya |
| Daftar user / tambah / ubah / hapus | `user.view` / `user.create` / `user.edit` / `user.delete` |
| Role: lihat / tambah / ubah / hapus / atur permission | `role.view` / `role.create` / `role.edit` / `role.delete` / `role.permission` |
| Kategori & subkategori | `category.*`, `subcategory.*` (`view`/`create`/`edit`/`delete`) |
| Vendor | `vendor.*` (`view`/`create`/`edit`/`delete`) |
| Audit trail, status langganan | hanya `user.is_administrator = true` |
| Cabang: lihat / tambah / ubah / hapus | `branch.view` / `branch.create` / `branch.edit` / `branch.delete` |
| Mutasi aset antar-cabang: kirim & batalkan / terima | `branch.transfer` / `branch.receive` |
| Audit fisik: lihat & laporan / buat-selesaikan-batalkan / scan | `asset_audit.view` / `asset_audit.create` / `asset_audit.scan` |
| Master lokasi: lihat / tambah / ubah / hapus | `location.view` / `location.create` / `location.edit` / `location.delete` |
| Permintaan Aset: ajukan / setujui (tanpa rantai atasan) / catat aset | `asset.request` / `asset.request_approve` / `asset.create` |
| Persetujuan Saya (rantai atasan) | semua user; isi daftar hanya tahap milik user |
| Konfirmasi Pekerjaan (pelapor) | semua user; hanya request miliknya, fitur `maintenance_confirmation` |

Server tetap memeriksa izin; aplikasi hanya menyesuaikan tampilan.

**Role bawaan** setiap perusahaan (role = hak akses, bukan jabatan):

| Role (`role_code`) | Untuk | Permission bawaan |
|---|---|---|
| Administrator (`administrator`) | Pengelola aplikasi | Semua (tidak dapat diubah) |
| Teknisi (`teknisi`) | Mengambil & mengerjakan request | `asset.view`, `asset.my`, `maintenance.view`, `maintenance.create`, `maintenance.edit`, `maintenance.history` |
| Karyawan (`karyawan`) | Memegang aset & membuat request | `asset.my`, `maintenance.create`, `maintenance.history` |

Role berlaku sama di semua cabang. **Administrator di Kantor Pusat** = admin perusahaan (semua cabang, paket, role, profil perusahaan);
**Administrator di cabang** = admin cabang (semua menu operasional, data cabangnya saja). `GET /me` → `user.is_company_admin`.
| Auditor (`auditor`) | Petugas audit fisik | `asset.view`, `asset.my`, `asset_audit.view`, `asset_audit.create`, `asset_audit.scan` |

Admin dapat mengubah permission Teknisi/Karyawan atau menambah role sendiri. Karena itu aplikasi harus selalu
membaca `permissions`, bukan menebak dari nama role.
Contoh: perusahaan membuat role **Montir** dengan `maintenance.view` + `maintenance.edit` → aplikasi otomatis
menampilkan tab Maintenance, tombol Ambil/Selesaikan & form checklist, sama seperti Teknisi. Jangan pernah memeriksa
`role_code == 'teknisi'` di aplikasi.

---

## 2. Alur aplikasi yang disarankan

1. **Splash** → `GET /app-info?platform=android&version=1.0.0`.
   - `update.required = true` → layar wajib update (tombol ke `store_url`).
   - `update.available = true` → tawarkan update (boleh dilewati).
   - `maintenance.active = true` → layar pemeliharaan.
2. Ada token tersimpan? → `GET /me`. Jika 401 / `COMPANY_SUSPENDED` → ke login.
3. **Login** → `POST /login` dan simpan `token` di secure storage (`flutter_secure_storage`).
4. Jika `user.must_change_password = true` → paksa ke layar ganti password (`PUT /profile/password`).
5. Jika `subscription.is_active = false` → layar "Langganan berakhir". Admin diarahkan ke web.
6. **Beranda** → `GET /dashboard`.
7. Setelah login & saat token FCM berubah → `POST /devices`. Saat logout → `POST /logout` dengan `fcm_token`.
8. Menu **Profil** wajib punya: link Kebijakan Privasi & Syarat Layanan (`app-info.links`) dan tombol **Hapus akun** (`POST /account/delete`) — syarat Google Play & App Store.
9. Logo perusahaan: `company.logo_url` di `/me` (null = tampilkan logo Vasetra).

Token berlaku **60 hari** (`expires_at` pada respons login). **Satu akun boleh login di beberapa perangkat**
(bawaan maks. 5, `MOBILE_MAX_DEVICES`). Bila melebihi, token yang paling lama tidak dipakai dicabut.

> **Catatan perbaikan "tiba-tiba ter-logout"**: sebelum 1 Des 2026 setiap login menghapus **semua** token akun itu.
> Login dengan akun yang sama di HP lain / emulator / Flutter web / tester lain membuat perangkat pertama
> mendapat 401 pada request berikutnya, sehingga aplikasi menampilkan "Sesi Anda telah berakhir". Aplikasi sudah
> menangani 401 dengan benar; perbaikannya ada di server.

---

## 3. Endpoint

Keterangan: 🔓 publik · 🔐 perlu token · 💳 perlu langganan aktif · 👑 khusus administrator

### 3.1 Publik & autentikasi

| Method | Path | Keterangan |
|---|---|---|
| GET | `/app-info` 🔓 | Versi minimal aplikasi, link store, waktu server |
| POST | `/login` 🔓 | Login (maks. 5 gagal → dikunci 15 menit) |
| POST | `/forgot-password` 🔓 | Kirim link reset password ke email |
| GET | `/me` 🔐 | Profil, perusahaan, permission, status langganan |
| POST | `/logout` 🔐 | Cabut token (dan token FCM perangkat bila dikirim) |

**POST /login**

```json
{
  "login": "email@perusahaan.com atau 0812xxxx",
  "password": "rahasia",
  "device_name": "Samsung A55",
  "device_id": "uuid-instalasi (disarankan)",
  "fcm_token": "opsional",
  "platform": "android"
}
```

Respons `data`: `token`, `token_type`, `expires_at`, dan isi yang sama dengan `GET /me`:

```json
{
  "token": "12|xxxxxxxx",
  "token_type": "Bearer",
  "expires_at": "2027-01-04T16:32:41+07:00",
  "user": {
    "id": 1, "name": "Depoy Dasril", "email": "…", "phone": "…", "nik": "…",
    "photo_url": null, "status": 1, "role": "Administrator", "role_code": "administrator",
    "is_administrator": true, "must_change_password": false, "email_verified": true,
    "last_login_at": "2026-11-05T13:35:57+07:00"
  },
  "company": { "id": 1, "name": "PT Arunika Solusi Inovasi", "code": "…", "logo_url": null },
  "permissions": ["asset.create", "asset.view", "…"],
  "subscription": {
    "is_active": true, "plan": "Free Trial", "plan_code": "FREE", "is_trial": true,
    "is_upgrade": false, "active_until": "2026-11-11", "days_left": 6, "queued_plan": null
  }
}
```

- `device_id` (opsional, disarankan): ID acak yang dibuat **sekali per instalasi** dan disimpan di secure storage
  (mis. `Uuid().v4()`). Login ulang dengan `device_id` yang sama hanya mencabut token lama dari perangkat itu.
  Tanpa `device_id`, token lama tidak dicabut (habis sendiri setelah 60 hari / batas perangkat).
- `device_name` sebaiknya nama model HP (mis. dari `device_info_plus`), bukan teks tetap "Vasetra Android".

Objek **`features`** (juga di `GET /me` & `/profile`) untuk menampilkan menu fitur Enterprise:

```json
"features": {
  "plan_features": ["org_structure", "approval_chain", "maintenance_checklist", "maintenance_confirmation"],
  "asset_requires_approval": true,
  "asset_direct_max_price": 1000000,
  "disposal_requires_approval": true,
  "maintenance_checklist": true,
  "maintenance_confirmation": true,
  "pending_approvals": 2,
  "pending_confirmations": 1
}
```

| Field | Pakai untuk |
|---|---|
| `asset_requires_approval` | `true` → tombol **Tambah aset** diganti **Ajukan permintaan aset** (kecuali user punya `asset.create_direct`). Nilai di bawah `asset_direct_max_price` boleh langsung dicatat |
| `maintenance_checklist` | Paket punya checklist; template per request ada di `data.checklist` detail request tim |
| `maintenance_confirmation` | Perusahaan mewajibkan konfirmasi pelapor → tampilkan menu **Konfirmasi Pekerjaan** |
| `pending_approvals` | Badge menu **Persetujuan Saya** (tampilkan menu bila > 0 atau `approval_chain` aktif) |
| `pending_confirmations` | Badge menu **Konfirmasi Pekerjaan** |
| `handover_document` | Paket punya BAST → tampilkan menu **Berita Acara (BAST)** |
| `pending_handovers` | Badge menu BAST (BAST yang menunggu konfirmasi user ini) |

**POST /forgot-password**: body `{ "email": "…" }`. Respons selalu sukses (untuk keamanan). Halaman reset password ada di web.

### 3.2 Profil & perangkat 🔐

| Method | Path | Body / Query |
|---|---|---|
| GET | `/profile` | sama dengan `/me` |
| PUT | `/profile` | `name`, `nik`, `phone` (email tidak bisa diubah) |
| PUT | `/profile/password` | `current_password`, `password` (min. 8), `password_confirmation`, `logout_other_devices` (bool, opsional) |
| POST | `/profile/photo` | multipart `photo` (jpg/png/webp, maks 5 MB) — respons = profil terbaru (`data.user.photo_url`) |
| DELETE | `/profile/photo` | hapus foto profil (`photo_url` jadi `null`) |
| POST | `/devices` | `fcm_token`, `platform` (`android`/`ios`), `device_name`?, `app_version`? |
| DELETE | `/devices` | `fcm_token` |
| POST | `/account/delete` | `password`, `reason`? — hapus akun sendiri |

**Foto profil**: server memotong bagian tengah menjadi persegi 512px (JPEG) dan menyimpannya di folder perusahaan
(`documents/{kode}/users/`) sehingga ikut kuota storage. Kuota penuh → 422 dengan `message` siap tampil.
Logo perusahaan (`company.logo_url`) juga berada di folder perusahaan (`documents/{kode}/company/`).

**POST /account/delete** — respons `data.status`:
- `deleted` → akun sudah dihapus & semua token dicabut. Hapus data lokal, kembali ke login.
- `company_pending` → user adalah **administrator terakhir**; dicatat sebagai permintaan penutupan perusahaan (diproses tim Vasetra ≤ 30 hari). Tampilkan `message`, akun masih bisa dipakai.

**app-info** (publik) juga berisi `links.privacy_policy`, `links.terms_of_service`, `links.delete_account`,
`features.push_notification`, `features.tera_ai`, dan `support_email`.

### 3.3 Notifikasi 🔐

| Method | Path | Keterangan |
|---|---|---|
| GET | `/notifications?filter=unread` | Daftar (ber-halaman) + `unread_count` |
| GET | `/notifications/unread-count` | Untuk badge lonceng |
| POST | `/notifications/{id}/read` | Tandai dibaca |
| POST | `/notifications/read-all` | Tandai semua dibaca |
| DELETE | `/notifications/{id}` | Hapus |

Setiap notifikasi punya `target` untuk navigasi:

```json
{ "id": "uuid", "type": "calendar_invitation", "title": "Undangan rapat", "message": "…",
  "target": { "screen": "calendar_event", "id": 12 }, "data": { … }, "is_read": false,
  "read_at": null, "created_at": "…" }
```

Nilai `target.screen`: `calendar_event`, `calendar`, `maintenance_request`, `maintenance`, `asset`, `subscription`,
`branch_transfer`, `asset_audit`, `handover` (BAST → `GET /handovers/{id}`), atau `target: null`.

Notifikasi yang sudah ditindaklanjuti lewat menu (mis. mutasi sudah diterima admin lain, BAST sudah dikonfirmasi)
otomatis menjadi **dibaca** di server. Setelah kembali dari layar detail, muat ulang `GET /notifications/unread-count`.

**Navigasi kalender**: `target.screen = calendar_event` → ambil detail via `GET /calendar/events/{id}` lalu tampilkan
detail event (bila 404 karena event sudah dihapus, tampilkan pesan lalu buka layar kalender).
Notifikasi rapat (`type: calendar_invitation`) hanya satu per aksi: *Undangan rapat*, *Rapat diperbarui*,
*Rapat dibatalkan*. Email undangan dikirim terpisah dan tidak lagi membuat notifikasi lonceng kedua.

### 3.4 Beranda 🔐💳

`GET /dashboard` berisi:
- `kpi`: total/aktif/aset saya/tanpa penanggung jawab, nilai aset, aset baru bulan ini & lalu, maintenance terlambat/hari ini/minggu ini/terbuka, biaya maintenance tahun ini, request pending/in progress.
- `trend`: 12 bulan (`label`, `new_assets`, `total_assets`, `maintenance`).
- `asset_conditions`, `asset_categories` (6 teratas).
- `upcoming_maintenance` (6), `recent_assets` (5), `subscription`, `unread_notifications`.
- `company_stats` (bool) = user punya `report.view`. Bila `false`, `kpi.asset_value`, `kpi.maintenance_cost_this_year` = 0 dan
  `trend`, `asset_conditions`, `asset_categories` = `[]` → sembunyikan grafik Beranda.
- Semua angka mengikuti cakupan user (cabang / PT). Holding & admin PT boleh mengirim `?entity_id=` atau `?branch_id=`
  (lihat [Multi-PT](#multi-pt-holding--anak-pt--cabang)).
- 👑 Tambahan untuk admin: `quota` (`users`/`assets`/`storage` → `used`, `limit`, `exceeded`) dan `recent_activity`.

### 3.5 Aset 🔐💳

| Method | Path | Izin | Keterangan |
|---|---|---|---|
| GET | `/assets?search=&branch_id=&category_id=` | asset.view | Semua aset perusahaan (cari **awalan** kode / kata di nama, merek, nomor seri). `category_id` = chip kategori (hanya menyaring daftar). `branch_id` = filter cabang, hanya berlaku untuk `user.branch_restricted = false` (user cabang otomatis cabangnya). Tiap aset berisi `branch`. Aset **dihapuskan** disembunyikan; tampilkan dengan `status=2` atau `include_disposed=1`. `status` = `0`/`1`/`2` memfilter status |
| GET | `/assets/{id}` | asset.view | Detail + foto (maks. 6) + riwayat maintenance |
| GET | `/assets/qr/{qrToken}` | asset.view / asset.my / maintenance.create | Hasil scan QR. `data.access` = `full` (pemegang, atau user dengan izin asset.view seperti administrator & teknisi: `asset` berisi detail lengkap) atau `limited` (user lain: `asset` hanya kode, nama, kategori, merek, model, kondisi, lokasi, status, `responsible_user.name`, `has_active_request`). `data.is_mine` = aset dipegang user. |
| GET | `/assets/photos/{photoId}` | asset.view | File foto (kirim header Authorization) |
| GET | `/assets/{id}/maintenances` | asset.view | Riwayat maintenance aset |
| GET | `/my-assets`, `/my-assets/{id}`, `/my-assets/{id}/maintenances` | asset.view | Aset yang dipegang user |
| POST | `/assets` | asset.create | Tambah aset (multipart) |
| PUT | `/assets/{id}` | asset.edit | Ubah aset (multipart → POST + `_method=PUT`) |
| DELETE | `/assets/{id}` | asset.delete | Hapus aset |
| GET | `/assets/{id}/assignments` | asset.view | Pemegang saat ini + riwayat penugasan |
| POST | `/assets/{id}/assign` | asset.edit | `user_id`, `start_at`?, `reason`?, `notes`? (otomatis transfer bila sudah dipegang orang lain) |
| POST | `/assets/{id}/return` | asset.edit | `end_at`?, `reason`?, `notes`? |
| GET | `/assets/{id}/locations` | asset.view / asset.move | Riwayat pindah lokasi (`history[]`: `from`, `to`, `moved_at`, `notes`, `created_by`) + `known_locations[]` untuk saran isian |
| POST | `/assets/{id}/location` | asset.move | `location` (wajib, maks. 255), `moved_at`? (Y-m-d, default hari ini, tidak boleh masa depan), `notes`? |

**Ringkasan di `GET /assets`** (dihitung dari SELURUH data, bukan hanya halaman yang dimuat — HP tidak perlu memuat semua aset):

```json
"data": {
  "assets": [ ... ],
  "summary": { "total": 120, "in_use": 80, "available": 40, "maintenance": 5, "disposed": 3 },
  "categories": [ { "id": 2, "name": "ELECTRICAL", "total": 64 }, { "id": null, "name": "Tanpa kategori", "total": 1 } ]
}
```

- Setiap item di `assets` (juga di `/my-assets`) berisi `responsible_user` `{id, name}` (null = belum dipegang),
  `has_active_request` (bool) dan `active_request` (`{id, request_type, status, ...}` atau null) → badge **Dipakai / Tersedia / Perawatan**.
- `summary.total` = aset belum dihapuskan; `in_use` (ada pemegang) + `available` (belum dipegang) = `total`;
  `maintenance` = aset dengan request maintenance aktif (menunggu / dikerjakan); `disposed` = aset dihapuskan.
- `categories` = jumlah aset (tanpa yang dihapuskan) per kategori, urut terbanyak → untuk chip kategori; kirim `category_id` saat chip dipilih.
- `summary` & `categories` mengikuti cabang (`branch_id` / cabang user) dan `search`, tetapi **tidak** berubah oleh `category_id` / `status`,
  sehingga angka di chip tetap terlihat walau satu chip dipilih. Tanpa pencarian, angka di-cache dan otomatis segar saat ada perubahan aset.

**Field tambah/ubah aset** (sama dengan form web):

| Field | Wajib | Catatan |
|---|---|---|
| `asset_name` | ✔ | maks. 255 |
| `category_id` | ✔ | dari `/lookups/categories` |
| `sub_category_id` | | harus milik kategori terpilih |
| `vendor_id` | ✔ | dari `/lookups/vendors` |
| `branch_id` | | hanya saat **tambah**. Kantor pusat boleh memilih cabang (dari `/branches`); user cabang otomatis cabangnya. Kosong = cabang user / Kantor Pusat. Pindah cabang setelahnya lewat Mutasi |
| `responsible_user_id` | | dari `/lookups/users?branch_id={cabang aset}` (hanya saat tambah; harus user di cabang aset) |
| `status` | ✔ | `1` aktif / `0` tidak aktif (`2` = dihapuskan, hanya lewat dashboard) |
| `maintenance_required` | ✔ (tambah) | `0`/`1`. Jika `1`: `maintenance_type`, `maintenance_trigger`, `maintenance_interval`, `maintenance_interval_unit`, `maintenance_start_date` wajib |
| `asset_condition` | | `new`/`used` |
| `brand`, `model`, `serial_number`, `description` | | |
| `location` | | nama lokasi dari `GET /locations?branch_id=` (cabang aset). Hanya saat **tambah**; setelah itu pakai `POST /assets/{id}/location` agar tercatat di riwayat |
| `purchase_date`, `purchase_price`, `purchase_invoice` | | |
| `warranty_start`, `warranty_end`, `warranty_note` | | `warranty_end` ≥ `warranty_start` |
| `depreciation_method`, `useful_life`, `residual_value`, `depreciation_start_date` | | |
| `asset_condition` | ✔ (tambah) | `new` (baru) / `used` (bekas) |
| `asset_photos[]` | | maks. **6** foto per aset (tambah: maks. 6 file; ubah: foto lama + baru maks. 6), jpg/png, ≤ 5 MB |
| `invoice_documents[]` | | maks. 5, pdf/jpg/png, ≤ 10 MB |
| `delete_images[]`, `delete_invoice_documents[]` | | hanya saat ubah: id foto/dokumen yang dihapus |

Saat **ubah**, kirim ulang semua nilai lama (form terisi dari `GET /assets/{id}`). Jadwal maintenance tidak diubah lewat endpoint ini.

`GET /assets/{id}` (juga respons POST/PUT) berisi nilai lama untuk form ubah: `vendor` `{id, name}`, `purchase_price`, `purchase_invoice`,
`depreciation_method`, `useful_life`, `residual_value`, `depreciation_start_date`, `branch`, `location`, dan
`invoice_documents` `[{id, original_name, url}]` (hapus dokumen lama: kirim id-nya di `delete_invoice_documents[]`). Field pembelian bernilai `null`
bila user tidak punya izin `asset.view` / `asset.edit` (mis. pemegang aset biasa).

**Status aset, garansi & penghapusan** (ada di daftar dan detail aset):

| Field | Isi |
|---|---|
| `status`, `status_label` | `0` Tidak aktif, `1` Aktif, `2` Dihapuskan |
| `is_disposed` | `true` bila aset sudah dihapuskan. Aset ini **terkunci**: ubah, assign/return, pindah lokasi, dan request maintenance ditolak `422` dengan `code: ASSET_DISPOSED`. Sembunyikan tombol-tombolnya |
| `warranty` | `start`, `end`, `status` (`none` / `active` / `expiring` ≤ 30 hari / `expired`), `status_label`, `days_left`; di detail juga `note` |
| `disposal` (detail) | `null`, atau `type` (`scrapped` / `lost` / `sold` / `donated` / `returned_vendor` / `other`), `type_label`, `date`, `book_value`, `proceeds`, `gain_loss` (negatif = rugi), `notes`, `document_url`, `created_by` |

Pengingat garansi dikirim otomatis (H-30, H-7, hari-H) ke administrator & user ber-izin `asset.edit` sebagai notifikasi tipe `asset_warranty` dengan `asset_id` (`target.screen` = `asset`).
Respons tambah/ubah berisi detail aset (format sama dengan `GET /assets/{id}`).

### 3.6 Maintenance 🔐💳

**Jadwal & riwayat** (`maintenance.view`)

| Method | Path | Query |
|---|---|---|
| GET | `/maintenances` | `scope` = `open`/`overdue`/`today`/`week`, `status` (pisah koma), `from`, `to`, `asset_id`, `search` |
| GET | `/maintenances/{id}` | detail + foto + tindakan |

**Request maintenance — alur kerja**

```
Pemohon (maintenance.create)           Tim maintenance (maintenance.edit)
────────────────────────────           ─────────────────────────────────
buat request ──── notifikasi ────────▶ semua anggota tim
(ubah / batal selama pending)          "Ambil" (siapa cepat dia dapat)
                                         ├─ yang berhasil → status in_progress
◀── notifikasi "dikerjakan oleh A" ──────┤
                                         └─ anggota lain: hilang dari antrean,
                                            notifikasinya berubah menjadi
                                            "sudah diambil — dikerjakan oleh A"
◀── notifikasi tiap progress ─────────── A menambah progress (+ foto)
◀── notifikasi "selesai" ─────────────── A menyelesaikan (+ foto hasil)
```

Tim maintenance = user dengan role aktif yang memiliki `maintenance.edit` (selain Administrator).
Bila perusahaan belum punya role teknisi, notifikasi request baru dikirim ke Administrator.

| Method | Path | Izin | Body / Query |
|---|---|---|---|
| POST | `/assets/{assetId}/requests` | maintenance.create | `request_type` (`maintenance`/`repair`/`problem`/`other`), `description` (5–5000). Jenis `problem` (laporan masalah) boleh untuk aset perusahaan mana pun; jenis lain hanya untuk aset yang dipegang user. |
| POST | `/assets/{assetId}/maintenance-request` | maintenance.create | `description` (pintasan jenis `maintenance`) |
| POST | `/assets/{assetId}/repair-request` | maintenance.create | `description` (pintasan jenis `repair`) |
| PUT | `/maintenance-requests/{id}` | maintenance.create | `description`, `request_type`? — hanya pemohon & selama `pending` |
| POST | `/maintenance-requests/{id}/cancel` | maintenance.create | Batalkan — hanya pemohon & selama `pending` |
| GET | `/maintenance-requests?status=&request_type=` | asset.view | Request milik user |
| GET | `/maintenance-requests/{id}` | asset.view | Detail + progress + hasil |
| GET | `/maintenance/team/requests?scope=&search=&request_type=` | maintenance.view | Lihat `scope` di bawah. Respons memuat `summary` |
| GET | `/maintenance/team/requests/{id}` | maintenance.view | |
| POST | `/maintenance/team/requests/{id}/take` | maintenance.edit (bukan Administrator) | pending → in_progress. Hanya teknisi: Administrator ditolak 403 `TECHNICIAN_ONLY`. Gagal: 409 `ALREADY_TAKEN`. Flag `can_take` di setiap request sudah memperhitungkan aturan ini |
| POST | `/maintenance/team/requests/{id}/progress` | maintenance.edit | `note` (5–5000), `photos[]` (maks. 10, ≤ 10 MB) |
| POST | `/maintenance/team/requests/{id}/complete` | maintenance.edit | `action_taken`, `maintenance_date`, `after_photos[]` (1–10), `technician_name`?, `vendor_id`?, `cost`?, `next_maintenance_date`?, `notes`?, **`checklist[item_id]`**, **`checklist_photo[item_id]`** (lihat *Checklist* di bawah) |

`scope` untuk daftar tim (cocok untuk tab di aplikasi):

| scope | Isi |
|---|---|
| `available` | Menunggu diambil (`pending`) |
| `in_progress` | Sedang dikerjakan siapa pun |
| `mine` | Sedang saya kerjakan |
| `history` | Selesai / dibatalkan |
| *(kosong)* | `pending` + `in_progress` (atau filter `status=`) |

`summary` = `{ "available": 3, "in_progress": 2, "mine": 1 }` untuk angka badge tab.

Setiap item request memuat penanda tampilan, jadi aplikasi tidak perlu menghitung sendiri:

```json
{
  "id": 21, "request_type": "repair", "request_type_label": "Perbaikan",
  "status": "in_progress", "status_label": "Sedang dikerjakan oleh Budi",
  "is_mine": false, "can_take": false, "can_work": false, "can_edit": false,
  "handler": { "id": 8, "name": "Budi" }, "...": "..."
}
```

- `can_take` → tampilkan tombol **Ambil**.
- `can_work` → tampilkan tombol **Progress** & **Selesaikan** (hanya teknisi yang mengambil).
- `can_edit` → pemohon boleh ubah / batalkan.
- Notifikasi request memiliki `target.screen = "maintenance_request"` dan `data.action` (`created`, `taken`, `progress`, `completed`, `closed`, `confirmed`, `confirmation_rejected`).
  Notifikasi `completed` dengan `data.needs_confirmation = true` → buka layar **Konfirmasi Pekerjaan**.

Field tambahan di setiap item request (null bila fitur tidak aktif):

```json
{
  "confirmation": {
    "status": "pending", "status_label": "Menunggu konfirmasi pelapor",
    "due_at": "2026-12-04T10:00:00+07:00", "confirmed_at": null, "confirmed_by": null, "note": null
  },
  "can_confirm": true,
  "follow_up_of_id": null
}
```

`confirmation.status`: `pending` · `confirmed` · `auto_confirmed` (tidak dijawab sampai batas) · `rejected` (dikomplain).
`follow_up_of_id` ≠ null → request ini lanjutan dari komplain request lain (tampilkan "Lanjutan dari #…").

**Checklist maintenance (fitur Enterprise `maintenance_checklist`)**

`GET /maintenance/team/requests/{id}` sekarang juga mengembalikan:

```json
"data": {
  "request": { "...": "..." },
  "checklist": {
    "id": 3, "name": "Checklist AC Split", "description": "…",
    "items": [
      { "id": 11, "label": "Filter dibersihkan", "type": "ok", "unit": null, "min_value": null, "max_value": null, "required": true, "help": null },
      { "id": 12, "label": "Suhu udara keluar", "type": "number", "unit": "°C", "min_value": 14, "max_value": 20, "required": true, "help": "Ukur 15 menit setelah AC menyala" },
      { "id": 13, "label": "Foto sesudah", "type": "photo", "required": true }
    ]
  },
  "checklist_result": null
}
```

- `checklist` hanya terisi saat request `in_progress` **dan** aset punya template (kategori/subkategori). `null` = Complete seperti biasa.
- `checklist_result` terisi setelah selesai (juga di `GET /maintenance-requests/{id}` milik pemohon):
  `template_name`, `issues_count`, `filled_by`, `filled_at`, `answers[]` (`label`, `type`, `value`, `display`, `unit`, `normal_range`, `photo_url`, `is_issue`).

Cara mengirim saat Complete (multipart):

| `type` | Field | Nilai |
|---|---|---|
| `ok` | `checklist[11]` | `ok` / `not_ok` |
| `yesno` | `checklist[id]` | `yes` / `no` |
| `number` | `checklist[12]` | angka (`18.5`); di luar `min_value`–`max_value` tetap diterima tapi ditandai "perlu perhatian" → beri warna merah di form |
| `text` | `checklist[id]` | teks ≤ 490 |
| `photo` | `checklist_photo[13]` | file JPG/PNG ≤ 10 MB |

Butir `required` yang kosong → **422 `CHECKLIST_INVALID`** dengan `errors["checklist.12"]`.
Aplikasi lama yang belum mengirim `checklist` masih diterima. Setelah semua user memakai aplikasi baru, server
dapat mewajibkannya dengan `MOBILE_CHECKLIST_REQUIRED=true`.

### 3.7 Kalender 🔐💳

| Method | Path | Keterangan |
|---|---|---|
| GET | `/calendar/events?from=&to=&type=` | Default bulan berjalan, maks. 120 hari |
| GET | `/calendar/events/{id}` | Detail meeting/pengumuman + peserta |
| POST | `/calendar/events` | `title`, `event_type` (`meeting`/`announcement`), `start_at`, `end_at`, `description`?, `location`?, `attendees[]` (id user) |
| PUT | `/calendar/events/{id}` | Sama dengan POST (hanya pembuat) |
| DELETE | `/calendar/events/{id}` | Batalkan agenda (peserta diberi tahu) |

Agenda dalam daftar memiliki `source`:
- `event` → buka detail via `event_id`.
- `maintenance_schedule` → buka aset via `asset_id`.
- `maintenance_request` → buka request via `request_id`.

`can_edit` menandai agenda yang boleh diubah user.

### 3.8 Data pilihan form 🔐💳

| Method | Path | Isi |
|---|---|---|
| GET | `/lookups/categories` | Kategori aktif + `sub_categories` |
| GET | `/lookups/vendors?search=` | Vendor aktif (maks. 200) |
| GET | `/lookups/users?search=&limit=&branch_id=&asset_id=` | User aktif (penanggung jawab, peserta meeting). `asset_id` = hanya user di cabang aset (serah terima); `branch_id` = filter cabang (mis. penanggung jawab saat tambah aset). User cabang selalu tersaring ke cabangnya |
| GET | `/lookups/options` | Enum (kondisi aset, tipe/interval maintenance, jenis agenda) + batas upload |

Simpan `/lookups/options` di cache. Data ini jarang berubah.

### 3.9 User & administrasi

| Method | Path | Akses | Keterangan |
|---|---|---|---|
| GET | `/users?search=&status=&role_id=` | 💳 user.view | Daftar user + jumlah aset |
| GET | `/users/{id}` | 💳 user.view | Detail + aset yang dipegang |
| GET | `/users/roles` | 💳 user.view | Pilihan role untuk form user (non-admin tidak melihat Administrator) |
| POST | `/users` | 💳 user.create | `name`, `nik`, `email`, `phone`, `role_id`, `status`, `send_verification_email` (bool) |
| PUT | `/users/{id}` | 💳 user.edit | Sama dengan POST; `password` + `password_confirmation` opsional |
| DELETE | `/users/{id}` | 💳 user.delete | Gagal `USER_HAS_ASSETS` bila masih memegang aset |
| GET | `/admin/subscription` | 👑 | Paket berjalan, paket dasar (saat upgrade), antrean, add-on, kuota & pemakaian, `manage_url` |
| GET | `/admin/subscription/payments` | 👑 | Riwayat pembayaran. `gross_amount` = total dibayar (sudah termasuk pajak). Rincian: `subtotal_amount` (sebelum voucher & pajak; `null` di transaksi lama), `voucher_code`, `voucher_discount`, `tax_name`, `tax_rate` (%), `tax_amount` |
| GET | `/admin/audit-logs?module=&event=&user_id=&from=&to=&search=` | 💳👑 | Audit trail |
| GET | `/admin/audit-logs/{id}` | 💳👑 | Detail (nilai lama & baru) |
| GET | `/admin/audit-logs/filters` | 💳👑 | Daftar modul & jenis aktivitas |

`/admin/subscription` tetap bisa diakses walau langganan sudah berakhir.

**Tambah user**: respons `data` = `user`, `default_password`, `email_sent`. Bila `email_sent = false`, tampilkan
`default_password` sekali ke admin agar bisa diinformasikan ke user (user wajib mengganti password saat login).
Kuota paket berlaku (`PLAN_LIMIT_REACHED`).

Pengaman yang berlaku untuk akses mobile:
- Hanya Administrator yang dapat memberi role Administrator atau mengubah/menghapus akun Administrator.
- User tidak dapat menonaktifkan, menghapus, atau mengganti role akunnya sendiri (`CANNOT_MODIFY_SELF`).

### 3.10 Role & permission 💳

| Method | Path | Izin | Keterangan |
|---|---|---|---|
| GET | `/roles?search=&status=` | role.view | Daftar role + `users_count`, `permissions_count`, `is_system` |
| GET | `/roles/permissions` | role.view | Katalog permission per modul (untuk layar checklist) |
| GET | `/roles/{id}` | role.view | Detail + `permission_ids` |
| POST | `/roles` | role.create | `role_name`, `status` |
| PUT | `/roles/{id}` | role.edit | `role_name`, `status` |
| DELETE | `/roles/{id}` | role.delete | Gagal `ROLE_IN_USE` bila masih dipakai user |
| PUT | `/roles/{id}/permissions` | role.permission | `permission_ids: [..]` — daftar **lengkap**; yang tidak dikirim dicabut |

Role Administrator (`is_system: true`) tidak dapat diubah (`SYSTEM_ROLE`). Selain Administrator, user tidak dapat
mengubah role yang sedang dipakainya sendiri.

### 3.11 Kategori, subkategori & vendor 💳

| Method | Path | Izin | Body / Query |
|---|---|---|---|
| GET | `/categories?search=&status=` | category.view | Ber-halaman, + jumlah subkategori & aset |
| GET | `/categories/{id}` | category.view | Detail + `sub_categories` |
| POST | `/categories` | category.create | `category_name`, `status`, `description`? — kode `CAT-01` dibuat otomatis |
| PUT | `/categories/{id}` | category.edit | sama dengan POST |
| DELETE | `/categories/{id}` | category.delete | Gagal `IN_USE` bila masih dipakai aset |
| POST | `/categories/{id}/sub-categories` | subcategory.create | `sub_category_name`, `status`, `description`? |
| PUT | `/sub-categories/{id}` | subcategory.edit | sama + `category_id`? (pindah kategori) |
| DELETE | `/sub-categories/{id}` | subcategory.delete | Gagal `IN_USE` bila masih dipakai aset |
| GET | `/vendors?search=&status=` | vendor.view | Ber-halaman |
| GET | `/vendors/{id}` | vendor.view | |
| POST | `/vendors` | vendor.create | `vendor_name`, `address`, `email`, `status`, `phone`?, `pic_name`?, `description`? |
| PUT | `/vendors/{id}` | vendor.edit | sama dengan POST |
| DELETE | `/vendors/{id}` | vendor.delete | |

Untuk dropdown di form aset tetap gunakan `/lookups/*` (lebih ringan, hanya data aktif).

**Tambah cepat dari form aset**: bila user punya `category.create` / `subcategory.create` / `vendor.create`, tampilkan
tombol **"+ Baru"** di samping dropdown; kirim `POST` di atas lalu pilih otomatis `data.category.id` / `data.sub_category.id` /
`data.vendor.id` dari respons dan muat ulang `/lookups/*`.

### 3.12 Vasetra AI 💳

| Method | Path | Body |
|---|---|---|
| POST | `/ai/ask` | `question` (maks. 500) |
| POST | `/ai/confirm` | `token` (64 karakter) |

Respons `ask` sama dengan panel AI di web. Bila jawaban berisi aksi yang perlu persetujuan (mis. membuat jadwal),
tampilkan ringkasannya lalu kirim `token`-nya ke `/ai/confirm` jika user setuju. Dibatasi 20 permintaan/menit.

- `message` berisi teks polos dengan baris baru (`\n`) dan poin `•` — tampilkan apa adanya (multi-line).
- `data.url` (opsional) = halaman web terkait; `data.items` (opsional) = daftar aset `{code, name, location, holder}`.
- Tera bisa dimatikan dari Backoffice (global / per perusahaan) → `ask` membalas **403** dengan `type = "disabled"`.
  Sembunyikan tombol Tera bila `app-info.features.tera_ai = false`.

### 3.13 Laporan 🔐💳

| Method | Path | Permission | Keterangan |
|---|---|---|---|
| GET | `/reports?range=this_month` | report.view | Data laporan lengkap (KPI, tren, kategori, lokasi, maintenance, ringkasan otomatis `highlights`) + daftar `presets` |
| GET | `/reports/download?format=xlsx&range=this_year` | report.export | Unduh file **Excel** (`xlsx`) atau **PowerPoint** (`pptx`) |

`range`: `this_week`, `last_week`, `this_month`, `last_month`, `this_quarter`, `this_year`, `last_year`, atau `custom` + `from` & `to` (`YYYY-MM-DD`).
Unduhan berupa file biner (bukan JSON) — simpan lalu buka dengan `open_filex` / share sheet.

**Laporan per cabang:** user kantor pusat boleh menambah `&branch_id=` (pilihan ada di `data.branches`; kosong = semua cabang). User cabang otomatis hanya cabangnya (parameter diabaikan). `data.report.meta.branch` berisi nama cabang (null = semua). Selalu dalam perusahaan sendiri.

### 3.14 Multi-cabang & mutasi aset 🔐💳

**Konsep**
- Setiap perusahaan punya **Kantor Pusat** (`is_head_office = true`) + cabang lain. Jumlah cabang dibatasi paket (Kantor Pusat ikut dihitung).
- **Setiap user terdaftar di satu cabang** (`user.branch` selalu terisi; user lama otomatis Kantor Pusat).
- `GET /me` → `user.branch` `{id, code, name, is_head_office}` dan `user.branch_restricted`:
  - `false` → **Administrator di Kantor Pusat** (`user.is_company_admin = true`): melihat **semua cabang** + boleh memfilter per cabang (aset, user, laporan, mutasi, audit).
  - `true` → semua user lain, **termasuk Administrator di cabang** (admin cabang) serta teknisi/karyawan Kantor Pusat: server otomatis hanya mengembalikan data cabangnya — aset, **user**, maintenance, request, mutasi, audit, laporan, notifikasi. Aplikasi tidak perlu menyaring sendiri.
- **Role sama untuk semua cabang** (Administrator, Teknisi, Karyawan, Auditor). Tidak ada role khusus cabang: cakupan data ditentukan cabang user.
- Izin tingkat perusahaan hanya untuk user Kantor Pusat: `subscription.*`, `role.*`, `branch.create`, `branch.delete`, profil perusahaan, audit trail.
  Administrator cabang tidak menerima kode-kode ini di `permissions` → sembunyikan menunya.
- **Teknisi** menerima request & notifikasi hanya untuk aset cabang yang dilayaninya:
  cabang sendiri, ditambah cabang yang **tidak punya teknisi** (otomatis dilayani teknisi Kantor Pusat) atau yang diatur
  "Maintenance ditangani oleh" (`service_branch_id`). Teknisi pusat **tidak** menerima notifikasi aset cabang yang punya teknisi sendiri.
  Bila tidak ada teknisi sama sekali → Administrator cabang aset (atau Administrator Kantor Pusat).
- **Serah terima aset hanya ke user di cabang yang sama dengan aset** → selain itu **422 `BRANCH_MISMATCH`**.
  Untuk memilih penerima pakai `GET /lookups/users?asset_id={id}` (sudah tersaring ke cabang aset).
  Saat aset dimutasi ke cabang lain, pemegang lamanya otomatis dilepas (tercatat "return").
- Data user (`/users`, `/users/{id}`) dan aset berisi `branch`. Tambah / ubah user menerima `branch_id` (kosong = Kantor Pusat;
  user cabang (termasuk Administrator cabang) selalu otomatis cabangnya). `GET /users?branch_id=` untuk filter (kantor pusat).

| Method | Path | Permission | Keterangan |
|---|---|---|---|
| GET | `/branches` | login | Daftar cabang aktif (`?include_inactive=1` untuk semua) + `quota` `{used, max (null = tanpa batas), remaining, can_add, plan}` + `my_branch_id` + `multi_branch`. Tiap cabang: `service_branch_id`, `effective_service_branch_id`, `has_technicians` |
| POST | `/branches` | branch.create | `branch_name`*, `address`, `phone`, `pic_name`, `status` (0/1), `service_branch_id` (opsional; kosong = otomatis: teknisi cabang sendiri → teknisi PT induk → Kantor Pusat; `"self"` atau id cabang itu sendiri = selalu teknisi cabang/PT itu sendiri). Kuota penuh → **422 `PLAN_LIMIT_REACHED`** (tampilkan `message` + ajakan upgrade di web) |
| PUT | `/branches/{id}` | branch.edit | body sama. Kantor Pusat tidak bisa dinonaktifkan |
| DELETE | `/branches/{id}` | branch.delete | **422 `IN_USE`** bila masih ada aset / user / mutasi tertunda. Kantor Pusat tidak bisa dihapus |
| GET | `/branch-transfers?status=sent\|received\|cancelled&q=&page=` | branch.transfer \| branch.receive | `data.transfers[]`, `data.counts`, `data.incoming_pending` (badge "perlu diterima") |
| GET | `/branch-transfers/assets?branch_id=&q=&page=` | branch.transfer | Aset cabang asal yang bisa dikirim (belum dihapuskan & tidak sedang dalam mutasi lain) |
| POST | `/branch-transfers` | branch.transfer | `from_branch_id`*, `to_branch_id`*, `asset_ids[]`* (1–200), `notes` → **201** |
| GET | `/branch-transfers/{id}` | branch.transfer \| branch.receive | Detail + `items[]` + `can_receive` + `can_cancel` + **`handover`** (BAST mutasi, format sama dengan daftar [3.20](#320-bast-berita-acara-serah-terima-); `null` bila fitur BAST tidak aktif / mutasi belum diterima) → tombol **Lihat BAST** membuka `handover.print_url` |
| POST | `/branch-transfers/{id}/receive` | branch.receive | `location` (opsional, lokasi baru di cabang tujuan), `receive_notes` → `data.moved`, `data.skipped` |
| POST | `/branch-transfers/{id}/cancel` | branch.transfer | Hanya selama `status = sent` |

#### Multi-PT (holding / anak PT / cabang)

Fitur paket `multi_entity` (Enterprise). Aturannya ditegakkan server; aplikasi hanya menampilkan pilihan filter.

| User | `user.scope.level` | Melihat | Filter yang ditampilkan |
|---|---|---|---|
| Administrator Kantor Pusat (holding) | `all` | semua PT & semua cabang | Semua PT · satu PT (`entity_id`) · satu cabang (`branch_id`) |
| Administrator di kantor induk PT B | `entity` | PT B + seluruh cabang di bawahnya; **tidak** melihat holding, PT lain & cabangnya | Semua cabang PT B · satu cabang PT B (`branch_id`) |
| User lain / Administrator cabang | `branch` | cabangnya sendiri | tidak ada filter |

`GET /me` → `user.scope`:

```json
"scope": {
  "level": "entity",
  "entity_id": 4,
  "entity_name": "PT Boga Rasa",
  "branch_ids": [4, 5, 6]
}
```

`branch_ids` = `null` untuk `all`. `entity_id`/`entity_name` = PT tempat user berada (holding = nama perusahaan).

`GET /branches` (aditif):
- `branches[]` **tetap berisi semua cabang perusahaan** (dipakai juga untuk tujuan mutasi). Tiap cabang membawa
  `in_scope` (boleh dipakai sebagai filter), `entity_id`, `tree_depth`, `entity_name`.
- `scope_branch_ids` (null = semua) dan `entities[]`: `{id, name, branch_name, is_head_office, branch_ids[]}`. Kosong bila
  perusahaan tidak memakai Multi-PT atau user level `branch`. Holding: entitas Kantor Pusat = cabang holding saja.

Parameter filter (opsional, selalu dibatasi cakupan user; nilai di luar cakupan **diabaikan**, bukan error):
- `entity_id` = semua cabang satu PT, `branch_id` = satu cabang (`branch_id` diutamakan bila keduanya dikirim).
- Berlaku di: `GET /assets` (+ `summary`/`categories`), `GET /dashboard`, `GET /reports` & `/reports/download`,
  `GET /maintenance/team/requests` (+ `summary`), `GET /branch-transfers` (asal **atau** tujuan), `GET /asset-audits`,
  `GET /locations`, `GET /lookups/users`.
- `GET /reports` juga mengembalikan `entities[]`, `entity_id` (PT terpilih) dan `branches[].entity_id` / `entity_name`.

**Alur mutasi:** cabang asal **kirim** (`status = sent`, aset masih milik cabang asal) → penerima di cabang tujuan mendapat
notifikasi (`type = branch_transfer`, `data.branch_transfer_id`) → buka detail → tombol **Terima** bila `can_receive = true`
→ aset pindah cabang & tercatat di riwayat lokasi. Pengirim bisa **Batalkan** selama belum diterima (`can_cancel`).
User cabang hanya boleh mengirim dari cabangnya sendiri (`from_branch_id` = `my_branch_id`).

### 3.15 Master lokasi 🔐💳

**Cabang** = kantor/kota (Kantor Pusat, Surabaya). **Lokasi** = tempat di dalam cabang (Lantai 1, Gudang, Ruang Finance).
Lokasi dipilih dari daftar (bukan diketik bebas) di form aset, pindah lokasi, terima mutasi, dan audit.

| Method | Path | Permission | Keterangan |
|---|---|---|---|
| GET | `/locations?branch_id=` | login | Lokasi aktif `{id, name, description, status, branch_id, branch_name}` (user cabang otomatis cabangnya) |
| POST | `/locations` | location.create \| asset.create \| asset.move | `name`*, `branch_id`, `description`, `status`. Nama ganda di cabang yang sama → 422 |
| PUT | `/locations/{id}` | location.edit | Nama baru ikut mengubah nama lokasi di semua aset |
| DELETE | `/locations/{id}` | location.delete | 422 `IN_USE` bila masih dipakai aset |

Aset: field `location` (nama) tetap ada. Saat menyimpan aset / pindah lokasi cukup kirim `location` = **nama lokasi dari daftar**
(server mencocokkan ke master; nama baru otomatis dibuat sebagai lokasi cabang aset). Saat aset dimutasi ke cabang lain,
lokasi lamanya dilepas — pilih lokasi cabang tujuan di `POST /branch-transfers/{id}/receive` (`location`).

### 3.16 Audit fisik aset (scan QR) 🔐💳

Cek fisik / inventarisasi aset tetap (bukan stok barang).

**Alur**
1. **Pengelola audit** (`asset_audit.create`, mis. Administrator / Auditor) membuat sesi: cabang, lokasi (opsional),
   dan **petugas** (opsional) — tiap petugas boleh diberi **area lokasi**. Petugas mendapat notifikasi
   (`type = asset_audit`, `data.asset_audit_id`).
2. **Petugas** scan dengan **akunnya masing-masing**; beberapa petugas bisa scan bersamaan. Bila audit punya petugas,
   hanya petugas & pengelola yang boleh scan (`can_scan`). Petugas melihat filter **`mine`** ("Tugas saya") = aset di areanya.
3. Pengelola **menyelesaikan** audit → yang belum dicek = tidak ditemukan; opsi perbarui lokasi aset yang salah lokasi.

| Method | Path | Permission | Keterangan |
|---|---|---|---|
| GET | `/asset-audits?status=in_progress\|completed\|cancelled&page=` | asset_audit.view \| scan | Daftar sesi (user cabang: audit cabangnya + audit tempat ia petugas) |
| GET | `/asset-audits/options` | asset_audit.* | `branches`, `my_branch_id`, `multi_branch`, `locations` `[{branch_id, branch_name, locations:[{id,name}]}]`, `assignee_candidates` `[{id,name,role,branch}]`, `conditions`, `filters` |
| POST | `/asset-audits` | asset_audit.create | `title`*, `branch_id`, `location_id`, `notes`, `assignees[]` `{user_id, location_id?}` → **201** |
| GET | `/asset-audits/{id}` | asset_audit.view \| scan | Detail + `summary` + `can_scan` + `can_manage` + `is_assignee` + `my_location_ids` + `team` |
| GET | `/asset-audits/{id}/items?filter=&q=&page=` | asset_audit.view \| scan | `filter`: `all`, `mine`, `pending`, `found`, `misplaced`, `other_branch`, `damaged`, `missing`, `extra` |
| POST | `/asset-audits/{id}/scan` | asset_audit.scan | `code`* (isi QR apa adanya), `location_id` (lokasi petugas saat ini; **kosong = lokasi tidak dicek**), `condition` (`good`/`minor_damage`/`major_damage`), `notes` |
| POST | `/asset-audits/{id}/items/{itemId}` | asset_audit.scan | `action`: `found` \| `missing` \| `reset` (aset tanpa label QR) |
| POST | `/asset-audits/{id}/mark-location` | asset_audit.scan | `location_id`* — tandai SEMUA yang belum dicek di lokasi itu = ditemukan → `data.marked` |
| POST | `/asset-audits/{id}/complete` | asset_audit.create | `apply_locations` (bool) |
| POST | `/asset-audits/{id}/cancel` | asset_audit.create | |
| GET | `/asset-audits/{id}/export` | asset_audit.view | File **Excel** (biner) |

**Status item (`state`)**
| state | Arti |
|---|---|
| `pending` | Belum dicek |
| `found` | Ditemukan (lokasi sesuai, atau lokasi tidak dicek) |
| `misplaced` | Ditemukan di lokasi lain dalam cabang yang sama (`expected_location` ≠ `found_location`) |
| `other_branch` | Aset milik cabang lain terbaca di audit ini (`expected_branch`) → perlu Mutasi bila memang pindah |
| `extra` | Aset cabang ini tetapi di luar daftar audit (mis. audit per lokasi) |
| `missing` | Tidak ditemukan (otomatis saat audit diselesaikan) |

`summary`: `{total, checked, pending, found, missing, misplaced, damaged, extra, other_branch, percent}` —
`found + missing + pending = total` (`found` sudah termasuk `misplaced`); `extra` & `other_branch` dihitung terpisah.
`team[]`: `{user_id, name, areas (null = bukan petugas, [] = semua lokasi), checked, pending}`.

Item: `{id, asset_id, code, name, state, in_scope, expected_branch_id, expected_branch, expected_location_id, expected_location,
found_location_id, found_location, location_mismatch, branch_mismatch, condition, condition_label, notes, checked_at, checked_by}`.

Respons **scan**: `message` (toast), `data.item`, `data.already_scanned`, `data.summary`. QR tidak dikenal → **404 `ASSET_NOT_FOUND`**;
bukan petugas → **403 `FORBIDDEN`**. Abaikan kode yang sama dalam ±2,5 detik di sisi aplikasi. Batas 240 scan/menit.
Saat beberapa petugas scan bersamaan, muat ulang `GET /asset-audits/{id}` berkala (mis. 20 detik) untuk progres terbaru.

### 3.17 Persetujuan Saya (approval berjenjang) 🔐💳

Tahap approval yang ditujukan ke user login, mengikuti rantai atasan di Struktur Organisasi (fitur `approval_chain`).
Jenis (`kind`): `disposal` (penghapusan aset) dan `asset_request` (permintaan aset).

| Method | Path | Body / Query |
|---|---|---|
| GET | `/approvals?tab=pending` | `tab` = `pending` (bawaan) / `history`; ber-halaman. `data.pending_count` untuk badge |
| POST | `/approvals/{kind}/{id}/approve` | `decision_note`? (≤ 500). `id` = id pengajuan (`request_id`) |
| POST | `/approvals/{kind}/{id}/reject` | `decision_note` wajib (5–500) |

Item daftar:

```json
{
  "step_id": 41, "kind": "asset_request", "kind_label": "Permintaan aset", "request_id": 9,
  "step_no": 1, "total_steps": 2, "is_last_step": false, "status": "pending", "note": null,
  "decided_at": null, "created_at": "2026-12-01T09:12:00+07:00",
  "request": { "request_no": "PA-202612-0009", "item_name": "Laptop staf baru", "quantity": 2, "total_estimate": 24000000, "...": "..." },
  "chain": [
    { "step_no": 1, "approver": "Rina (SPV)", "status": "pending", "decided_at": null, "note": null },
    { "step_no": 2, "approver": "Andi (Manager)", "status": "waiting", "decided_at": null, "note": null }
  ]
}
```

`request` untuk `disposal`: `request_no`, `type`/`type_label` (rusak/hilang/dijual/dihibahkan), `disposal_date`, `proceeds`,
`book_value`, `notes`, `document_url`, `requester`, `asset` (`code`, `name`, `location`, `purchase_price`).

Respons approve: `data.status` = `approved` (tahap terakhir) atau `forwarded` (+ `data.next_approver`). Reject: `rejected`.
Gagal: **422 `APPROVAL_NOT_ALLOWED`** (pengajuan sendiri, bukan giliran, sudah diputuskan).
Notifikasi: `type` = `asset_disposal_request` / `asset_request` → buka layar ini.

### 3.18 Permintaan Aset 🔐💳

Dipakai bila `features.asset_requires_approval = true`. Pengaju melihat permintaannya sendiri; penyetuju
(`asset.request_approve`) & pencatat (`asset.create`) melihat semua permintaan di cabangnya.

| Method | Path | Izin | Body / Query |
|---|---|---|---|
| GET | `/asset-requests` | asset.request / asset.request_approve / asset.create | `status` (`pending`/`approved`/`fulfilled`/`rejected`/`withdrawn`), `search`, `period` (`30`/`90`/`180`/`365`/`custom`, bawaan `90`), `from` & `to` (YYYY-MM-DD, bila `custom`). Status `pending` & `approved` selalu ikut, berapa pun umurnya |
| GET | `/asset-requests/{id}` | (yang boleh melihat) | detail + `chain` |
| POST | `/asset-requests` | asset.request | multipart: `item_name`, `quantity` (1–10000), `reason` (10–2000), `category_id`?, `estimated_price`? (per unit), `branch_id`?, `location`?, `for_user_id`?, `needed_by` (wajib, ≥ hari ini), `document`? (pdf/jpg/png ≤ 10 MB) |
| POST | `/asset-requests/{id}/approve` | penyetuju | `decision_note`? |
| POST | `/asset-requests/{id}/reject` | penyetuju | `decision_note` (5–500) |
| POST | `/asset-requests/{id}/withdraw` | pengaju | Tarik selama `pending` |

Item: `id`, `request_no`, `item_name`, `category`, `quantity`, `fulfilled_quantity`, `estimated_price`, `total_estimate`,
`branch`, `location`, `needed_by`, `reason`, `document_url`, `status`, `status_label`, `decision_note`, `decided_at`,
`requester`, `created_at`, **`can_withdraw`**, **`can_decide`**, `current_approver`.

Setelah disetujui, aset **dicatat di dashboard web** oleh petugas aset (form tambah aset terisi dari permintaan).

### 3.19 Konfirmasi Pekerjaan (pelapor) 🔐💳

Fitur Enterprise `maintenance_confirmation`, aktif bila `features.maintenance_confirmation = true`.
Setelah teknisi menyelesaikan request, pelapor mengecek hasilnya. Status request **tetap `completed`**.

| Method | Path | Body / Query |
|---|---|---|
| GET | `/maintenance-confirmations?tab=pending` | `tab` = `pending` / `history`. `data.pending_count`, `data.required` |
| POST | `/maintenance-confirmations/{id}/confirm` | — ("Sesuai") |
| POST | `/maintenance-confirmations/{id}/reject` | `note` wajib (5–1000) ("Belum beres") |

Item: `id`, `request_type`, `description`, `asset` (`code`, `name`), `handler`, `completed_at`, `action_taken`,
`after_photos[]` (URL), `checklist_result`, `confirmation` (`status`, `status_label`, `due_at`, `confirmed_at`, `confirmed_by`, `note`),
`can_confirm`, `follow_up_ids`.

- **Belum beres** → server otomatis membuat **request lanjutan** (atau menempelkan komplain ke request aktif aset itu)
  dan memberi tahu teknisi. Respons: `data.follow_up_request_id`, `data.follow_up_created`.
- Tidak dijawab sampai `due_at` → otomatis `auto_confirmed` (cron per jam).
- Sudah diputuskan → **422 `ALREADY_CONFIRMED`**. Paket tanpa fitur → **403 `FEATURE_NOT_AVAILABLE`**.

### 3.20 BAST (berita acara serah terima) 🔐💳

Fitur Enterprise `handover_document`, aktif bila `features.handover_document = true` (badge: `features.pending_handovers`).
BAST dibuat otomatis oleh server saat aset diserahkan / dialihkan / dikembalikan, dan saat mutasi antar-cabang diterima.
Penerima (Pihak II) mengonfirmasi dengan **Saya terima** (pengganti tanda tangan).

| Method | Path | Body / Query |
|---|---|---|
| GET | `/handovers?tab=mine\|all&status=pending&search=&page=` | `mine` = BAST saya (Pihak I / II). `all` = semua di cakupan cabang (izin `asset.edit`, lihat `data.can_view_all`). `data.handovers[]`, `data.pending_count`, `data.tab` |
| GET | `/handovers/{id}` | Detail + `items[]` (`code`, `name`, `category`, `brand`, `serial_number`, `condition`, `location`), `notes`, `confirm_note`, `confirmed_by` |
| POST | `/handovers/{id}/confirm` | `note`? (≤ 500, mis. "goresan kecil di sisi kiri"). Hanya Pihak II → selain itu **403 `FORBIDDEN`**; sudah dikonfirmasi → **422 `ALREADY_CONFIRMED`** |

Item daftar:

```json
{ "id": 7, "document_no": "BAST-202612-0003", "type": "assign", "type_label": "Serah terima aset",
  "status": "pending", "status_label": "Menunggu konfirmasi", "entity_name": "PT Boga Rasa", "branch_name": "Depok",
  "first_party": { "id": 3, "name": "Rina", "title": "GA Supervisor" },
  "second_party": { "id": 9, "name": "Budi", "title": null },
  "items_count": 1, "first_item": "Laptop Dell", "handed_at": "…", "confirmed_at": null,
  "branch_transfer_id": null, "can_confirm": true,
  "print_url": "https://vasetra.com/bast/7/print?expires=…&signature=…" }
```

- `type`: `assign` (serah terima), `transfer` (pengalihan), `return` (pengembalian), `branch_transfer` (mutasi antar-cabang).
- **Cetak / PDF**: buka `print_url` di browser HP (`url_launcher`, mode external). Halaman A4 dengan kop PT dan tombol
  "Cetak / simpan PDF". Tautan berlaku **30 menit**, jadi ambil ulang detail bila sudah lama, jangan disimpan.
- Pengembalian otomatis karena mutasi (pemegang lama dilepas) tidak dibuatkan BAST tersendiri; tercatat di riwayat aset
  dan BAST mutasinya.
- Paket tanpa fitur → **403 `FEATURE_NOT_AVAILABLE`**.

---

## 4. Langganan & pembayaran di aplikasi

Pembelian paket, perpanjangan, upgrade, dan add-on **tidak disediakan di aplikasi mobile**. Google Play dan App Store mewajibkan penjualan langganan digital di dalam aplikasi memakai sistem pembayaran mereka (dengan potongan komisi). Yang disarankan:

- Tampilkan status & kuota dari `/admin/subscription`.
- **Android**: boleh menampilkan teks "Kelola langganan di dashboard web" beserta `manage_url`.
- **iOS**: tampilkan informasi saja **tanpa tombol/tautan ke halaman pembelian**, agar aplikasi tidak ditolak saat review App Store.

---

## 5. Konfigurasi server (.env)

```
SANCTUM_EXPIRATION=86400          # menit (60 hari); kosongkan = tanpa batas
MOBILE_MAX_DEVICES=5              # perangkat login bersamaan per akun (1 = perilaku lama: satu sesi)
MOBILE_CHECKLIST_REQUIRED=false   # true setelah semua user memakai aplikasi yang mengirim checklist
MOBILE_SUPPORT_EMAIL=
FIREBASE_CREDENTIALS=storage/app/private/firebase.json   # service account Firebase (push ke HP)
```

Versi minimal/terbaru, link toko, mode pemeliharaan, serta saklar notifikasi browser & aplikasi
diatur di **Backoffice › Aplikasi mobile** (nilai `MOBILE_*` di .env hanya bawaan awal).

Cron server wajib aktif: `* * * * * php artisan schedule:run` (pengingat langganan, pembersihan token kedaluwarsa,
konfirmasi otomatis hasil perbaikan).

Mengecek nilai yang benar-benar dipakai server (setelah `php artisan optimize`, perubahan .env baru berlaku
setelah `php artisan optimize:clear && php artisan optimize`):

```
php artisan config:show sanctum.expiration
php artisan config:show mobile
```

---

## 6. Push notification (FCM)

Server mengirim lewat **FCM HTTP v1** setiap kali ada notifikasi baru (isi sama dengan `GET /notifications`):

```json
{
  "notification": { "title": "Request perbaikan baru", "body": "Laptop Dell · Budi" },
  "data": { "type": "maintenance", "url": "https://…/dashboard/maintenance-requests", "notification_id": "uuid", "...": "..." },
  "android": { "priority": "high", "notification": { "channel_id": "vasetra_default" } },
  "apns": { "payload": { "aps": { "sound": "default", "badge": 1 } } }
}
```

Di aplikasi:
- Buat Android notification channel `vasetra_default` (importance high).
- Saat notifikasi diketuk: tandai dibaca (`POST /notifications/{notification_id}/read`) lalu navigasi sesuai `type` / muat `GET /notifications`.
- Token yang tidak berlaku (aplikasi di-uninstall) otomatis dihapus server.
- Push bisa dimatikan dari Backoffice; notifikasi tetap tersedia di `GET /notifications`.

Persiapan Firebase (sekali): buat project di console.firebase.google.com → tambah app Android (& iOS) →
`google-services.json` / `GoogleService-Info.plist` untuk aplikasi → *Service accounts › Generate new private key*
untuk server (`FIREBASE_CREDENTIALS`).

## 7. Khusus web

Import/export Excel, cetak label QR, profil & logo perusahaan, dan pembelian/upgrade paket hanya di dashboard web.

---

## 8. Daftar pekerjaan aplikasi Flutter

Urutan yang disarankan (semua endpoint sudah tersedia di server):

1. **Login multi-perangkat** (`lib/models/auth_model.dart`, `lib/config/app_config.dart`)
   - Buat `device_id` sekali (UUID) lalu simpan di `SessionStorage`; kirim di `POST /login`.
   - `device_name` dari `device_info_plus` (mis. "Samsung SM-A556E") supaya mudah dikenali.
2. **Baca `features` dari `/me`** dan simpan di `Account` (`lib/entities/account.dart`); sembunyikan menu yang tidak aktif.
3. **Checklist saat Selesaikan** (layar complete teknisi)
   - Ambil `data.checklist` dari `GET /maintenance/team/requests/{id}`; render per `type` (OK/Tidak OK, Ya/Tidak, angka + satuan
     dengan warna merah bila di luar batas, teks, foto).
   - Kirim `checklist[id]` & `checklist_photo[id]` bersama form; tampilkan `errors["checklist.{id}"]` bila 422 `CHECKLIST_INVALID`.
   - Tampilkan `checklist_result` di detail request yang sudah selesai (teknisi & pemohon).
4. **Konfirmasi Pekerjaan** (menu baru untuk pemohon, badge `pending_confirmations`)
   - Daftar `GET /maintenance-confirmations`; tombol **Sesuai** dan **Belum beres** (wajib alasan).
   - Notifikasi `completed` + `needs_confirmation` membuka layar ini.
   - Di detail request: tampilkan `confirmation.status_label` dan tautan request lanjutan.
5. **Persetujuan Saya** (menu baru, badge `pending_approvals`): daftar + setujui / tolak (alasan wajib).
6. **Permintaan Aset**: bila `asset_requires_approval`, tombol tambah aset → form permintaan; daftar status; tarik permintaan.
7. Setelah versi baru tersebar: naikkan versi minimal di Backoffice › Aplikasi mobile, lalu set
   `MOBILE_CHECKLIST_REQUIRED=true` di server.

8. **Multi-PT** (lihat [Multi-PT](#multi-pt-holding--anak-pt--cabang)): baca `user.scope`; level `all`/`entity` → tampilkan
   filter PT → cabang dari `GET /branches` (`entities[]`, `branches[]` dengan `in_scope`), kirim `entity_id`/`branch_id`.
   Jangan menebak dari `branch_restricted` (admin PT juga `true`).
9. **Profil**: tampilkan `user.position` (jabatan, level, departemen, atasan) bila tidak null.
10. **Beranda**: grafik hanya bila `company_stats = true`.
11. **BAST** ([3.20](#320-bast-berita-acara-serah-terima-)): menu bila `features.handover_document`, badge `pending_handovers`;
    daftar (tab Saya / Semua), detail + tombol **Saya terima** (catatan opsional) + **Cetak / PDF** (`print_url`).
    Notifikasi `target.screen = handover` membuka detail. Di detail mutasi tampilkan tombol **Lihat BAST** bila `handover` tidak null.
12. **Kategori, subkategori & vendor** ([3.11](#311-kategori-subkategori--vendor-)): menu kelola (daftar, tambah, ubah,
    hapus, sesuai izin) + tombol **"+ Baru"** di form aset.

### Fitur web yang belum punya API (menyusul)

Sudah ada di dashboard web, endpoint mobile belum dibuat:

- **QR Keluhan** (`public_complaint`): halaman publik `/lapor/{token}` sudah bisa dibuka dari HP tanpa aplikasi.
  Daftar & tindak lanjut laporan untuk petugas belum ada di API.
- **Aset kelompok** (`asset_group`): kolom `quantity` & `unit` belum ikut di respons aset.
