<div align="center">

# Tandaku
### Platform Tanda Tangan Digital Berjenjang & Verifikasi Kriptografis Kampus

<img src="public/assets/images/Logo_Tandaku.svg" alt="Tandaku Logo" width="160"/>

<br>
<br>

[![PHP](https://img.shields.io/badge/PHP-8.2%2B-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://www.php.net/)
[![PostgreSQL](https://img.shields.io/badge/PostgreSQL-14%2B-4169E1?style=for-the-badge&logo=postgresql&logoColor=white)](https://www.postgresql.org/)
[![Architecture](https://img.shields.io/badge/Architecture-PHP_Native_MVC-orange?style=for-the-badge)](composer.json)
[![Cryptography](https://img.shields.io/badge/Crypto-SHA--256_%7C_AES--256--GCM-success?style=for-the-badge)](#%EF%B8%8F-teknologi)
[![UI](https://img.shields.io/badge/UI-Bootstrap_5_%2B_Vanilla_JS-5E4AE3?style=for-the-badge)](https://getbootstrap.com/)
[![License](https://img.shields.io/badge/License-Proprietary-blue?style=for-the-badge)](composer.json)

**Jurusan Teknik Informatika dan Komputer (TIK) — Politeknik Negeri Jakarta (PNJ)**

</div>

---

## 📋 Daftar Isi

- [Tim Developer](#-tim-developer)
- [Tentang Proyek](#-tentang-proyek)
- [Fitur Unggulan](#-fitur-unggulan)
- [Demo & Screenshot](#-demo--screenshot)
- [Teknologi](#-teknologi)
- [Arsitektur Sistem](#-arsitektur-sistem)
- [Instalasi & Setup](#-instalasi--setup)
- [Penggunaan](#-penggunaan)
- [Routing & Endpoints](#-routing--endpoints)
- [Testing](#-testing)
- [Lisensi](#-lisensi)

---

## 👥 Tim Developer

| Nama | Peran | GitHub |
|------|-------|--------|
| **Revaldo Parikesit** | Full Stack Developer | `[@Aldo-Aja](https://github.com/Aldo-Aja)` |


---

## 🎯 Tentang Proyek

### Latar Belakang

Proses birokrasi pengesahan dokumen akademik dan kemahasiswaan di perguruan tinggi secara konvensional sering menghadapi berbagai kendala:
- **Waktu tunggu lama**: Berkas fisik tertahan berhari-hari saat dosen pembimbing, koordinator prodi, atau ketua jurusan sedang bertugas di luar kampus.
- **Rentan pemalsuan & manipulasi**: Tanda tangan basah dan stempel mudah dipindai atau ditiru, dan isi dokumen multi-halaman sulit dipastikan keutuhannya setelah ditandatangani.
- **Minim transparansi pelacakan**: Mahasiswa tidak mengetahui berkas berada di meja siapa atau alasan penolakan/revisi secara *real-time*.
- **Sulit diverifikasi pihak luar**: Perusahaan magang, instansi beasiswa, maupun mitra eksternal tidak memiliki sarana cepat untuk memastikan keaslian dokumen PDF yang diserahkan.

### Solusi yang Ditawarkan

**Tandaku** menjawab permasalahan tersebut melalui satu ekosistem pengesahan dokumen digital dari **mahasiswa → penandatangan berjenjang → sistem kriptografi → verifikasi publik**:

1. **Pengajuan Terstruktur** — Mahasiswa mengajukan dokumen PDF (atau menggunakan template resmi) yang otomatis memetakan rantai penandatangan sesuai role dan jabatan.
2. **Persetujuan Berjenjang & PIN 6-Digit** — Dosen maupun Mahasiswa Berpangkat meninjau, membubuhkan tanda tangan kanvas, atau meminta revisi dengan validasi PIN rahasia 6-digit.
3. **Finalisasi Kriptografis Otomatis** — Setelah tahap terakhir disahkan, sistem otomatis menghitung **SHA-256 Hash Chain antar-halaman** dan mengenkripsi berkas final dengan **AES-256-GCM** (`.enc`).
4. **Verifikasi Publik Terbuka** — Pihak eksternal (Guest) dapat memvalidasi keaslian dokumen tanpa login cukup dengan mengunggah PDF atau memasukkan kode verifikasi unik.

### Tujuan Proyek

- 🎯 **Tujuan Utama**: Mengotomatisasi, mempercepat, dan mengamankan alur tanda tangan dokumen akademik serta kemahasiswaan di Jurusan TIK PNJ dengan pembuktian integritas kriptografis.
- 📊 **Target Pengguna**: Mahasiswa reguler, Mahasiswa Berpangkat (Ketua Himpunan/KSM), Dosen (Pembimbing, Koordinator Prodi, Kajur), Admin Prodi, Super Admin Jurusan, serta pihak eksternal/publik.
- 💡 **Value Proposition**: Dibangun dengan **PHP Native 8.x + PostgreSQL** tanpa bloatware framework, memadukan *Page-by-Page SHA-256 Hash Chain*, enkripsi *at-rest* **AES-256-GCM** dengan *key wrapping*, serta kontrol akses berbasis role dan jabatan aktif (*Separation of Duties*).

---

## ✨ Fitur Unggulan

### Fitur Utama

| Fitur | Deskripsi | Keunggulan |
|-------|-----------|------------|
| **Pengajuan & Template Dokumen** | Pengajuan berkas PDF (`DOC-YYYY-XXXXX`) dengan metadata lengkap dan dukungan template surat resmi | Alur penandatangan ditentukan otomatis oleh server berdasarkan role & jabatan aktif |
| **Persetujuan Berjenjang & Bulk Sign** | Antrean pengesahan bertingkat (mis. *Dosen Pembimbing → Koordinator Prodi → Kajur*) dengan fitur tanda tangan massal | Penandatangan dapat mengesahkan banyak dokumen sekaligus atau meminta revisi dengan catatan spesifik |
| **Otorisasi PIN 6-Digit & Kanvas TTD** | Input tanda tangan HTML5 Canvas (*Master TTD*) dan pengamanan aksi tanda tangan dengan PIN 6-digit | Mencegah penyalahgunaan sesi; PIN di-hash (`password_hash`) dengan pembatasan percobaan gagal |
| **Hash Chain Antar-Halaman (SHA-256)** | Pembentukan rantai hash `H1..Hn` pada seluruh halaman PDF final sebelum enkripsi | Mengubah satu karakter, menukar urutan, atau menambah/menghapus halaman otomatis terdeteksi **Tidak Sah** |
| **Enkripsi At-Rest (AES-256-GCM)** | Penyimpanan berkas final terenkripsi `.enc` di luar webroot dengan IV 12-byte acak dan `auth_tag` | Kunci AES per dokumen dibungkus (*key wrapping*) oleh `APP_KEY` server; kunci plaintext tidak pernah disimpan |
| **Revisi & Versioning (`v1`, `v2`, ...)** | Penolakan dokumen menghasilkan kode revisi (`REV-XXXX`) dan memungkinkan unggah ulang versi terbaru | Riwayat revisi tercatat lengkap tanpa menimpa jejak audit versi sebelumnya |
| **Verifikasi Publik (Tanpa Login)** | Validasi keaslian PDF lewat unggah berkas atau lookup kode verifikasi | Siapa saja (perusahaan/instansi) dapat mengecek keabsahan dokumen tanpa membocorkan data sensitif |
| **Audit Trail Hash & Manajemen Peran** | Pemantauan log audit *append-only*, metrik durasi proses, manajemen akun, jabatan, dan status `active`/`inactive` | Pemisahan tugas ketat (*Separation of Duties*): Admin tidak bisa menandatangani atau membuka isi PDF pribadi |

### Fitur Tambahan

- **Pelacakan Berkas Real-Time** — Timeline interaktif menampilkan posisi tahap aktif, penanggung jawab, estimasi durasi, dan histori aksi.
- **Notifikasi Real-Time Antar-Role** — Pemberitahuan otomatis saat dokumen diajukan, disetujui, diminta revisi, maupun pengingat SLA dari pemantauan.
- **Pemantauan & Pengingat SLA** — Penandatangan/pemantau dapat mengirim pengingat untuk dokumen yang menunggu pengesahan.
- **Proteksi Bot (Google reCAPTCHA v2)** — Melindungi halaman autentikasi dan verifikasi publik dari penyalahgunaan otomatis.
- **PDF Viewer & Stamping Otomatis** — Pratinjau PDF terintegrasi di dalam aplikasi beserta pembubuhan tanda tangan digital pada halaman dokumen.

---

## 📸 Demo & Screenshot

### Akses Lokal

| Layanan | URL |
|---------|-----|
| 🌐 Aplikasi Web | `http://localhost:8000` |
| 🔍 Verifikasi Publik | `http://localhost:8000/verifikasi` |

### Screenshot Aplikasi

> Letakkan hasil tangkapan layar aplikasi Anda pada folder `docs/screenshots/` atau gunakan aset pratinjau yang tersedia:

- Halaman Login (`public/assets/images/LoginImage.png`)
- Pratinjau Dokumen (`public/assets/images/sample_doc_preview.png`)

*(Opsional: tambahkan screenshot Dasbor Mahasiswa, Antrean Pengesahan Dosen, Pelacakan Berkas, Audit Trail Hash, dan Verifikasi Publik pada `docs/screenshots/` lalu tampilkan di bagian ini.)*

---

## 🛠️ Teknologi

### Tech Stack

#### Frontend
```text
Templating   : PHP Native Views (Layouts & Reusable Partials)
UI Library   : Bootstrap 5.3 + Font Awesome 6 + Vanilla JavaScript
Typography   : Plus Jakarta Sans (UI) & JetBrains Mono (ID Dokumen, Hash, Kode)
Signature    : HTML5 Canvas (Input Tanda Tangan Digital)
```

#### Backend & Kriptografi
```text
Runtime      : PHP 8.2+ (MVC Native, PSR-4 Autoloading via Composer)
Database     : PostgreSQL 14+ dengan PDO_PGSQL (Prepared Statements, Emulate Prepares = false)
Cryptography : OpenSSL (AES-256-GCM + Key Wrapping), SHA-256 Page Hash Chain
PDF Engine   : PdfSignatureStamper (Stamping & Pemisahan Halaman Deterministik)
Security     : CSRF Token, Session Hardening (HttpOnly, SameSite), Google reCAPTCHA v2
```

#### Testing & Tooling
```text
Dependency   : Composer 2.0+
Testing      : Custom PHP E2E & Integration Suite (tests/DocumentWorkflowTest.php)
CLI Scripts  : composer serve, composer migrate, composer migrate:fresh, composer db:empty
```

### Alasan Pemilihan Teknologi

| Teknologi | Alasan Pemilihan |
|-----------|------------------|
| **PHP Native 8.x (MVC)** | Ringan tanpa overhead framework eksternal, kontrol penuh atas siklus request, session, dan alur kriptografi. |
| **PostgreSQL + PDO_PGSQL** | Mendukung transaksi ACID yang kuat, *CHECK constraint* ketat untuk status/role, dan *prepared statements* aman dari SQL Injection. |
| **OpenSSL AES-256-GCM** | Standar enkripsi terautentikasi (*Authenticated Encryption*) yang menjamin kerahasiaan sekaligus integritas berkas `.enc`. |
| **SHA-256 Hash Chain** | Menghubungkan hash antar-halaman secara berurutan sehingga modifikasi atau penukaran satu halaman pun langsung membatalkan keabsahan dokumen. |
| **Bootstrap 5 + Vanilla JS** | Antarmuka responsif, cepat dimuat, dan mudah dipelihara dengan komponen partial yang reusable. |

### Dependencies & Ekstensi Utama

Dari `composer.json` dan kebutuhan runtime PHP:
- **Autoloading**: `psr-4` (`App\` → `app/`) & helper global `app/Helpers/functions.php`
- **Ekstensi PHP Wajib**: `pdo_pgsql`, `openssl`, `mbstring`, `fileinfo`

---

## 🏗️ Arsitektur Sistem

### System Architecture

```text
┌─────────────────────────────  CLIENT (Browser)  ──────────────────────────────┐
│                                                                               │
│  Login (reCAPTCHA) ──▶ Role-Based Portal                                      │
│  ┌─────────────┐  ┌──────────────┐  ┌────────────────┐  ┌──────────────────┐  │
│  │  MAHASISWA  │  │    DOSEN /   │  │  SUPER ADMIN / │  │  GUEST (PUBLIK)  │  │
│  │  & KAHIM    │  │  PENANDATGN  │  │  ADMIN PRODI   │  │                  │  │
│  │ • Dashboard │  │ • Antrean    │  │ • Audit Trail  │  │ • Verifikasi PDF │  │
│  │ • Ajukan    │  │ • Pengesahan │  │ • Kelola Peran │  │ • Cek Kode Unik  │  │
│  │ • Revisi    │  │ • Bulk Sign  │  │ • Kelola Akun  │  │                  │  │
│  │ • Pelacakan │  │ • Master TTD │  │ • Monitoring   │  │                  │  │
│  └─────────────┘  └──────────────┘  └────────────────┘  └──────────────────┘  │
└───────────────────────────────────────┬───────────────────────────────────────┘
                                        │ HTTP / Form + CSRF
┌───────────────────────────────────────▼───────────────────────────────────────┐
│                      PHP NATIVE MVC (public/index.php)                        │
│                                                                               │
│  Controllers (Auth, Document, Signing, Revision, Tracking, Audit, Role, dll.) │
│  Helpers     (Auth Guard, Csrf, Session, Captcha)                             │
│  Services    ┌─────────────────────────────────────────────────────────────┐  │
│              │ ProsesKriptografi                                           │  │
│              │  ├── HashMachine   (SHA-256 Page-by-Page Hash Chain)        │  │
│              │  ├── EncryptMachine (AES-256-GCM + APP_KEY Key Wrapping)    │  │
│              │  └── PdfSignatureStamper                                    │  │
│              └─────────────────────────────────────────────────────────────┘  │
└──────────────────┬────────────────────────────────────────┬───────────────────┘
                   │ PDO_PGSQL                              │ File I/O (Non-Webroot)
        ┌──────────▼──────────┐                  ┌──────────▼──────────┐
        │   PostgreSQL 14+    │                  │  storage/           │
        │   (14 Tabel Inti)   │                  │  ├── uploads/       │
        └─────────────────────┘                  │  └── encrypted/     │
                                                 │      (*.enc)        │
                                                 └─────────────────────┘
```

### Database Schema (`database/schema.sql`)

```text
users                 -> id, name, email, password_hash, role, nim_nip, prodi, kelas, status
user_positions        -> id, user_id, position_name, valid_from, valid_until
user_pins             -> user_id, pin_hash, failed_attempts, locked_until
user_signatures       -> id, user_id, signature_path, valid_until, is_active
documents             -> id (DOC-YYYY-XXXXX), owner_id, title, category, status, current_version
document_versions     -> id, document_id, version_no, document_hash, page_count, enc_path, encrypted_key, iv, auth_tag
document_page_hashes  -> id, document_version_id, page_no, page_hash, chain_hash
signing_steps         -> id, document_id, step_order, required_role, required_position, assigned_user_id, status
signatures            -> id, document_version_id, step_id, signer_id, signed_at
revision_notes        -> id, document_id, rev_code (REV-XXXX), author_id, note, created_at
verification_codes    -> id, document_id, code, created_at
audit_logs            -> id, log_code (LOG-XXXXX), actor_id, document_id, action, details, created_at (append-only)
role_permissions      -> task_key, task_label, sort_order, allow_mahasiswa, allow_dosen, allow_admin, allow_admin_prodi
notifications         -> id, user_id, document_id, rev_code, type, title, message, target_url, is_read
```

### Folder Structure

```text
Tandaku/
├── app/
│   ├── Controllers/          # Auth, Audit, Dashboard, Document, MasterTtd, Notification,
│   │                         # Profile, Revision, Role, Signing, Tracking, Verification
│   ├── Core/                 # Controller.php, Database.php, Env.php, View.php
│   ├── Helpers/              # Auth.php, Captcha.php, Csrf.php, Session.php, functions.php
│   ├── Models/               # Document.php, Notification.php, User.php
│   └── Services/             # ProsesKriptografi.php, HashMachine.php, EncryptMachine.php,
│                             # PdfSignatureStamper.php, SigningDurationEstimator.php
├── database/
│   ├── migrate.php           # Runner otomatis pembuatan DB, schema, dan seeding
│   ├── schema.sql            # Definisi 14 tabel PostgreSQL & constraint
│   └── seed.sql              # Data awal akun demo, jabatan, PIN, dan permission
├── public/                   # Satu-satunya direktori yang dapat diakses web
│   ├── index.php             # Front controller & router aplikasi
│   ├── .htaccess             # URL rewriting Apache
│   └── assets/               # CSS, JS modular per halaman, vendor, dan gambar/SVG
├── storage/                  # Direktori aman di luar webroot
│   ├── uploads/              # Unggahan PDF sementara/proses
│   └── encrypted/            # Berkas final terenkripsi (.enc)
├── tests/
│   └── DocumentWorkflowTest.php  # Pengujian unit, RBAC/IDOR, kriptografi, dan E2E HTTP
├── views/
│   ├── layouts/              # main.php, auth.php, public.php
│   ├── pages/                # audit, auth, dashboard, document, master_ttd, notification,
│   │                         # profile, revision, role, signing, tracking, verification
│   └── partials/             # sidebar, status-badge, pdf-viewer, pin-input, captcha, dll.
├── .env.example              # Contoh konfigurasi environment
├── AGENTS.md                 # Aturan arsitektur, role, keamanan, dan guardrail
├── DESIGN.md                 # Spesifikasi token desain & komponen UI (Figma)
├── composer.json             # Autoload PSR-4 dan skrip CLI
└── README.md
```

---

## ⚙️ Instalasi & Setup

### Prerequisites

Pastikan lingkungan lokal Anda telah terpasang:
- **PHP** (`v8.1` atau `v8.2+`) dengan ekstensi aktif: `pdo_pgsql`, `openssl`, `mbstring`, `fileinfo`
- **PostgreSQL** (`v14` atau lebih tinggi)
- **Composer** (`v2.0+`)
- **Git**

### Langkah Instalasi

#### 1. Clone Repository

```bash
git clone https://github.com/<username>/Tandaku.git
cd Tandaku
```

#### 2. Install Autoloader Composer

```bash
composer install
```

#### 3. Konfigurasi Environment Variables

Salin `.env.example` menjadi `.env`:

```bash
copy .env.example .env    # Windows (CMD/PowerShell)
# cp .env.example .env    # Linux / macOS
```

Sesuaikan isi file `.env`:

```ini
APP_NAME=Tandaku
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost:8000

DB_HOST=127.0.0.1
DB_PORT=5432
DB_NAME=tandaku_db
DB_USER=postgres
DB_PASS=postgres

# 32-byte Master Key untuk pembungkus enkripsi (Base64)
APP_KEY=base64:dGVzdGtleXRlc3RrZXl0ZXN0a2V5dGVzdGtleTEyMzQ=

# Google reCAPTCHA v2 (Kunci Uji Coba Resmi Google / Test Keys)
RECAPTCHA_SITE_KEY=6LeIxAcTAAAAAJcZVRqyHh71UMIEGNQ_MXjiZKhI
RECAPTCHA_SECRET_KEY=6LeIxAcTAAAAAGG-vFI1TnRWxMZNFuojJ4WifJWe
```

#### 4. Migrasi & Seeding Database

```bash
composer migrate
```

> Skrip `database/migrate.php` akan otomatis membuat database `tandaku_db` jika belum ada, mengeksekusi `database/schema.sql`, dan mengisi data awal dari `database/seed.sql`.

---

## 🚀 Penggunaan

### Menjalankan Aplikasi

```bash
# Jalankan web server lokal PHP (http://localhost:8000)
composer serve

# Reset total database & jalankan seed ulang
composer migrate:fresh

# Kosongkan isi seluruh tabel tanpa menghapus struktur skema
composer db:empty
```

### Akun Demo

Seluruh akun seed menggunakan password: **`password123`** dan PIN otorisasi default: **`123456`** (untuk akun penandatangan).

| Role | Email | Password | Jabatan / Keterangan |
|------|-------|----------|----------------------|
| **Super Admin** | `admin@stu.pnj.ac.id` | `password123` | Super Admin Jurusan TIK |
| **Admin Prodi** | `admin.prodi@stu.pnj.ac.id` | `password123` | Admin Prodi Teknik Informatika |
| **Dosen** | `dosen@stu.pnj.ac.id` | `password123` | Dosen Pembimbing / Koordinator Prodi |
| **Dosen** | `budi.santoso@stu.pnj.ac.id` | `password123` | Koordinator Prodi Teknik Informatika |
| **Dosen** | `rusmadi@stu.pnj.ac.id` | `password123` | Ketua Jurusan TIK |
| **Dosen** | `iwan.sonjaya@stu.pnj.ac.id` | `password123` | Dosen Pengampu (TMJ) |
| **Mahasiswa Berpangkat** | `kahim@stu.pnj.ac.id` | `password123` | Ketua Himpunan Mahasiswa TIK |
| **Mahasiswa** | `mahasiswa@stu.pnj.ac.id` | `password123` | Mahasiswa Aktif Reguler (TI-3A) |

### User Guide

#### Untuk Mahasiswa & Mahasiswa Berpangkat
1. **Login** di `/login`, lalu atur tanda tangan digital dan PIN pada menu **Master TTD & PIN** (`/master-ttd`).
2. **Ajukan Dokumen** melalui `/ajukan` (pilih template atau unggah PDF baru via `/ajukan/form`).
3. **Pantau Progres** di **Pelacakan** (`/pelacakan`). Jika ada catatan perbaikan, unggah versi revisi (`v2`, `v3`) di menu **Revisi** (`/revisi`).
4. Khusus **Mahasiswa Berpangkat**, Anda juga dapat menandatangani dokumen kemahasiswaan pada tahap yang mensyaratkan jabatan aktif Anda di menu **Pengesahan** (`/pengesahan`).

#### Untuk Dosen (Pembimbing / Koordinator Prodi / Kajur)
1. **Atur Master TTD & PIN** di `/master-ttd` menggunakan kanvas HTML5 dan PIN 6-digit.
2. **Periksa Antrean** di `/pengesahan` atau `/antrean`, pratinjau PDF, lalu **Sahkan dengan PIN** atau gunakan **Bulk Sign** (`/pengesahan/bulk`).
3. Jika dokumen perlu diperbaiki, kirim **Catatan Revisi** melalui `/pengesahan/revisi`.

#### Untuk Super Admin & Admin Prodi
1. **Kelola Pengguna, Jabatan & Status** (`active` / `inactive`) di `/peran` (`Super Admin` lintas prodi; `Admin Prodi` khusus Mahasiswa & Dosen di prodi miliknya).
2. **Pantau Audit Trail Hash** di `/audit-trail` dan dokumen masuk/pemantauan di `/dokumen` serta `/pemantauan`.
3. Admin tidak dapat menandatangani dokumen maupun mengunduh/mendekripsi isi PDF pribadi pengguna.

#### Untuk Guest (Publik)
1. Buka `/verifikasi` tanpa perlu login.
2. Unggah berkas PDF final atau masukkan **kode verifikasi** dokumen untuk mengecek status keaslian (**Sah** atau **Tidak sah / tidak ditemukan**).

---

## 📚 Routing & Endpoints

Seluruh permintaan web diarahkan melalui front controller `public/index.php`:

#### Autentikasi & Profil
```http
GET|POST  /login                      # Halaman login & autentikasi pengguna (reCAPTCHA v2)
GET       /logout                     # Keluar sesi & invalidasi session
GET       /profil                     # Halaman pengaturan profil pengguna
POST      /profil/update              # Perbarui data profil
POST      /profil/password            # Ubah kata sandi pengguna
```

#### Dashboard, Dokumen & Pelacakan
```http
GET       /dashboard                  # Dasbor utama sesuai role pengguna
GET       /dokumen                    # Daftar dokumen / dokumen masuk (Admin)
POST      /dokumen/terima             # Terima dokumen masuk (Admin)
GET       /dokumen/pratinjau          # Pratinjau berkas PDF terotorisasi
GET       /dokumen/unduh              # Unduh berkas PDF final terdekripsi
GET       /pelacakan                  # Daftar pelacakan status dokumen
GET       /pelacakan/detail           # Detail timeline tahap pengesahan dokumen
```

#### Pengajuan & Revisi
```http
GET|POST  /ajukan                     # Katalog template & submit pengajuan dokumen
GET|POST  /ajukan/form                # Form pengajuan dokumen PDF baru
POST      /ajukan/instant             # Pengajuan instan dari template
GET       /ajukan/unduh               # Unduh template dokumen
GET|POST  /revisi                     # Daftar catatan revisi & unggah dokumen revisi (v2/v3)
```

#### Pengesahan, Bulk Sign & Master TTD
```http
GET|POST  /pengesahan                 # Antrean pengesahan & submit tanda tangan
GET       /pengesahan/detail          # Detail dokumen yang akan ditandatangani
GET       /pengesahan/preview         # Pratinjau PDF di halaman pengesahan
POST      /pengesahan/sign            # Proses tanda tangan dengan validasi PIN 6-digit
POST      /pengesahan/bulk            # Tanda tangan massal (Bulk Sign)
POST      /pengesahan/revisi          # Tolak / minta revisi dengan catatan
POST      /pemantauan/ingatkan        # Kirim pengingat SLA ke penandatangan aktif
GET       /master-ttd                 # Halaman manajemen tanda tangan kanvas & PIN
POST      /master-ttd/ttd             # Simpan/perbarui gambar tanda tangan
POST      /master-ttd/pin             # Atur atau ubah PIN 6-digit
```

#### Manajemen Peran, Audit & Notifikasi (Admin & Sistem)
```http
GET       /peran                      # Manajemen peran, hak akses & pengguna
GET|POST  /peran/mahasiswa            # Daftar, tambah (/tambah), & edit (/edit) mahasiswa
GET|POST  /peran/dosen                # Daftar, tambah (/tambah), & edit (/edit) dosen
GET|POST  /peran/admin                # Daftar, tambah (/tambah), & edit (/edit) admin
POST      /peran/status               # Aktivasi / Deactive status akun pengguna
POST      /peran/hak-akses            # Perbarui matriks hak akses role
GET       /audit-trail                # Audit Trail Hash & metrik sistem
GET       /notifikasi                 # Daftar notifikasi pengguna
POST      /notifikasi/baca            # Tandai satu notifikasi sudah dibaca
POST      /notifikasi/baca-semua      # Tandai semua notifikasi sudah dibaca
```

#### Verifikasi Publik
```http
GET|POST  /verifikasi                 # Portal verifikasi keaslian dokumen (Upload PDF / Kode)
```

---

## 🧪 Testing

### Running Tests

```bash
php tests/DocumentWorkflowTest.php
```

> Pastikan PostgreSQL aktif dan konfigurasi `.env` sudah sesuai sebelum menjalankan suite pengujian, karena skrip akan menguji integrasi langsung ke database serta alur HTTP end-to-end.

### Cakupan Pengujian (`tests/DocumentWorkflowTest.php`)

```text
1. Unit & Access Control (IDOR)   : Isolasi akses dokumen antar-mahasiswa, jabatan kedaluwarsa, & role guard
2. Pagination & Filter UI         : Kondisi banyak dokumen (>1 halaman), sedikit dokumen, & empty state
3. Pelacakan & Revisi             : Timeline 4-tahap aktif, 100% selesai, & alur revisi v1 -> v2
4. Pengesahan & Master TTD/PIN    : Validasi kanvas TTD, tanggal berlaku sertifikat, & PIN 6-digit
5. Live HTTP & Multi-Role E2E     : Siklus penuh Pengajuan -> Tanda Tangan Berjenjang -> Kriptografi -> Verifikasi
```

---

## 📄 Lisensi

Proyek ini dikembangkan untuk kebutuhan akademik dan digitalisasi administrasi di:
**Jurusan Teknik Informatika dan Komputer (TIK)**  
**Politeknik Negeri Jakarta (PNJ)** — Jl. Prof. Dr. G.A. Siwabessy, Kampus UI Depok.

Hak cipta dilindungi berdasarkan lisensi `proprietary` (`composer.json`).

---

<div align="center">

**Made with ❤️ for Jurusan TIK Politeknik Negeri Jakarta**

</div>
