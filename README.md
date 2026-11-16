# Tandaku — Sistem Tanda Tangan Digital & Verifikasi Kriptografis

<p align="center">
  <img src="public/assets/images/Logo_Tandaku.svg" alt="Logo Tandaku" width="110" />
</p>

<p align="center">
  <strong>Platform Tanda Tangan Digital Berjenjang, Pengesahan PDF & Verifikasi Kriptografis Kampus</strong><br>
  Jurusan Teknik Informatika dan Komputer (TIK) — Politeknik Negeri Jakarta (PNJ)
</p>

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8.2%2B-777BB4?style=flat&logo=php&logoColor=white" alt="PHP Version">
  <img src="https://img.shields.io/badge/PostgreSQL-14%2B-4169E1?style=flat&logo=postgresql&logoColor=white" alt="PostgreSQL">
  <img src="https://img.shields.io/badge/Architecture-MVC%20Native%20(PSR--4)-orange?style=flat" alt="Architecture">
  <img src="https://img.shields.io/badge/Cryptography-SHA--256%20%7C%20AES--256--GCM-success?style=flat" alt="Cryptography">
  <img src="https://img.shields.io/badge/UI-Bootstrap%205%20%2B%20Plus%20Jakarta%20Sans-purple?style=flat" alt="UI">
  <img src="https://img.shields.io/badge/License-Proprietary-gray?style=flat" alt="License">
</p>

---

## 📖 Daftar Isi

- [Tentang Tandaku](#-tentang-tandaku)
- [Latar Belakang & Masalah](#-latar-belakang--masalah)
- [Fitur Utama](#-fitur-utama)
- [Peran Pengguna & Hak Akses (RBAC)](#-peran-pengguna--hak-akses-rbac)
- [Alur Kerja Dokumen (Workflow)](#-alur-kerja-dokumen-workflow)
- [Spesifikasi Teknis & Kriptografi](#-spesifikasi-teknis--kriptografi)
- [Struktur Direktori Proyek](#-struktur-direktori-proyek)
- [Panduan Instalasi & Penggunaan](#-panduan-instalasi--penggunaan)
- [Kredensial Akun Uji Coba (Demo)](#-kredensial-akun-uji-coba-demo)
- [Daftar Perintah (CLI Scripts)](#-daftar-perintah-cli-scripts)
- [Keamanan & Standar Integritas](#-keamanan--standar-integritas)
- [Kontributor & Lisensi](#-kontributor--lisensi)

---

## 💡 Tentang Tandaku

**Tandaku** adalah sistem tanda tangan digital kampus yang dirancang untuk mengotomatisasi, mengamankan, dan menyederhanakan rantai birokrasi pengesahan dokumen akademik maupun kemahasiswaan di lingkungan **Jurusan TIK Politeknik Negeri Jakarta (PNJ)**.

Dibangun dengan prinsip **Native & Zero-Bloatware** (PHP Native 8.x + PostgreSQL), Tandaku menggabungkan kemudahan antarmuka modern yang bersih (*document-first*) dengan kekuatan pembuktian integritas data berstandar kriptografi industri:
1. **Hash Chaining Antar-Halaman** (*Page-by-Page SHA-256 Chain*) untuk menjamin tidak ada satu pun halaman berkas yang disisipkan, ditukar, atau diubah setelah disahkan.
2. **Enkripsi Dokumen At-Rest (AES-256-GCM)** dengan mekanisme pembungkusan kunci (*Key Wrapping*) agar dokumen final tersimpan secara aman.
3. **Pemberian Tanda Tangan Sah Berbasis PIN 6-Digit** untuk mencegah pemalsuan dan penyalahgunaan hak penandatanganan.
4. **Verifikasi Publik Terbuka** yang memungkinkan siapa saja (pihak ketiga, instansi luar, perusahaan magang) memvalidasi keabsahan dokumen tanpa perlu memiliki akun.

---

## 🎯 Latar Belakang & Masalah

Proses birokrasi dokumen fisik konvensional di perguruan tinggi kerap menghadapi tantangan:
- **Waktu tunggu lama**: Dokumen tertahan berhari-hari karena menunggu tanda tangan fisik pejabat/dosen yang sedang bertugas di luar kampus.
- **Rentan pemalsuan & manipulasi**: Tanda tangan basah dan stempel mudah dipindai atau ditiru, serta isi dokumen rentan diubah sebagian halamannya tanpa terdeteksi.
- **Kesulitan pelacakan**: Mahasiswa tidak mengetahui di meja/tahap mana berkas mereka sedang berada atau alasan mengapa berkas ditolak.
- **Ketiadaan sarana verifikasi instan**: Pihak luar (perusahaan magang, beasiswa, instansi pemerintah) sulit membuktikan keaslian dokumen yang diserahkan mahasiswa.

**Tandaku** menjawab seluruh masalah ini dalam satu ekosistem terpadu yang transparan, aman, dan dapat dipertanggungjawabkan secara hukum dan teknis.

---

## ✨ Fitur Utama

- 📑 **Pengajuan Dokumen Digital**: Mahasiswa dapat mengunggah berkas PDF (Surat Pengantar Magang, Lembar Pengesahan Tugas Akhir, Bebas Tanggungan Lab, dsb.) dengan metadata lengkap.
- 🔄 **Persetujuan Berjenjang (Multi-Stage Approval)**: Alur tanda tangan bertingkat otomatis sesuai jenis dokumen (misalnya: *Dosen Pembimbing → Koordinator Prodi → Ketua Jurusan*).
- ✍️ **Otorisasi & Pengesahan dengan PIN**: Penandatangan mengesahkan dokumen melalui verifikasi PIN 6-digit rahasia dan pembubuhan tanda tangan digital tersertifikasi.
- ⛓️ **Rantai Kriptografi Halaman PDF (Page Hash Chain)**: Setiap halaman PDF final diikat dalam satu rantai hash SHA-256 berurutan. Manipulasi satu karakter saja pada halaman mana pun akan merusak keabsahan berkas secara otomatis.
- 🔒 **Enkripsi At-Rest (AES-256-GCM)**: Dokumen final dienkripsi dengan kunci simetris unik yang dibungkus master key server dan disimpan dalam format aman `.enc`.
- 📝 **Alur Catatan Revisi & Versioning**: Penandatangan dapat menolak berkas dengan catatan perbaikan spesifik. Mahasiswa dapat memperbarui berkas menjadi versi berikutnya (`v2`, `v3`) tanpa kehilangan riwayat revisi.
- 📊 **Pelacakan Berkas Real-Time (Timeline Tracking)**: Pelacakan visual interaktif yang menampilkan tahapan dokumen, penanggung jawab aktif, batas waktu SLA, dan status verifikasi.
- 🛡️ **Audit Trail Hash (Admin Jurusan)**: Dasbor transparansi untuk memantau integritas log audit, metrik waktu proses rata-rata, dan deteksi dini dokumen yang nyangkut.
- 🔍 **Verifikasi Publik**: Portal terbuka bagi masyarakat atau instansi untuk memverifikasi keaslian dokumen secara instan lewat **unggah file PDF** atau **input kode verifikasi unik**.

---

## 👥 Peran Pengguna & Hak Akses (RBAC)

Sistem menerapkan prinsip *Role-Based Access Control* (RBAC) dan *Separation of Duties*:

| Role | Deskripsi & Tanggung Jawab | Hak Akses Utama |
|---|---|---|
| **Admin Jurusan** | Pengelola sistem dan pemantau kepatuhan akademik | Melihat Audit Trail Hash, metrik rata-rata durasi berkas, dokumen nyangkut, serta mengelola pengguna & jabatan. *(Tidak menandatangani berkas & tidak dapat mengintip isi berkas pribadi)* |
| **Dosen** | Dosen Pembimbing, Koordinator Program Studi, atau Ketua Jurusan | Mengelola PIN & tanda tangan pribadi, memeriksa antrean berkas pengesahan, membubuhkan tanda tangan (dengan validasi PIN), atau meminta revisi |
| **Mahasiswa Berpangkat** | Mahasiswa yang menjabat di organisasi resmi (Ketua Himpunan, Ketua KSM, BEM) | Mengajukan dokumen sekaligus berhak menandatangani dokumen kegiatan kemahasiswaan pada tahap yang mensyaratkan jabatannya selama masa jabatan masih aktif |
| **Mahasiswa** | Mahasiswa aktif reguler | Mengajukan dokumen PDF baru, memantau alur pengesahan berkas, mengunggah revisi, dan mengunduh berkas final yang telah sah |
| **Guest (Publik)** | Tamu, instansi mitra, atau pihak luar tanpa akun | Memverifikasi keabsahan dokumen via unggah PDF atau pencarian kode verifikasi |

---

## 🔄 Alur Kerja Dokumen (Workflow)

```mermaid
flowchart TD
    A["Mahasiswa Mengajukan Dokumen (PDF v1)"] --> B["Tahap 1: Dosen Pembimbing"]
    B -- "Minta Revisi" --> R["Mahasiswa Unggah Revisi (v2, v3)"]
    R --> B
    B -- "Setuju (Tanda Tangan + PIN)" --> C["Tahap 2: Koordinator Prodi"]
    C -- "Minta Revisi" --> R
    C -- "Setuju (Tanda Tangan + PIN)" --> D["Tahap 3: Pengesahan Kajur"]
    D -- "Minta Revisi" --> R
    D -- "Setuju (Tanda Tangan + PIN)" --> E["Pemrosesan Kriptografi & Finalisasi (Sistem)"]
    
    subgraph Kriptografi ["Pemrosesan Kriptografi Otomatis"]
        E --> F1["Jalur Hash: Hitung SHA-256 Chain per Halaman"]
        E --> F2["Jalur Enkripsi: Generate Kunci & Enkripsi AES-256-GCM"]
        F1 & F2 --> G["Simpan Hash Dokumen, Update Status 'Selesai', Simpan Berkas .enc"]
    end

    G --> H["Dokumen Sah & Siap Diunduh"]
    H --> I["Verifikasi Publik (Cek Keaslian via Kode / Upload PDF)"]
```

---

## 🛠️ Spesifikasi Teknis & Kriptografi

### Arsitektur Perangkat Lunak
- **Bahasa Backend**: PHP Native 8.2+ (Clean Architecture, MVC terpisah, tanpa overhead framework)
- **Database Engine**: PostgreSQL 14+ dengan PDO strict prepared statements (`PDO::ATTR_EMULATE_PREPARES = false`)
- **Autoloading**: Standar PSR-4 via Composer (`App\` mapped to `app/`)
- **Antarmuka Pengguna (UI)**: Bootstrap 5.3, Font Awesome 6, Vanilla JavaScript
- **Tipografi Resmi**: **Plus Jakarta Sans** (UI) dan **JetBrains Mono** (ID Dokumen, Hash, Kode)
- **Palet Warna**: Identitas Jurusan TIK bernuansa Indigo/Violet profesional (`#5E4AE3`)

### Rantai Kriptografi Halaman Dokumen (*Page Hash Chain*)
Integritas berkas dihitung dari berkas PDF final sebelum dienkripsi dengan formula *domain separation*:

$$\begin{aligned}
H_1 &= \text{SHA256}(\text{"TANDAKU-PAGE-v1"} \parallel \text{halaman}_1) \\
H_i &= \text{SHA256}(\text{"TANDAKU-PAGE-v1"} \parallel H_{i-1} \parallel \text{halaman}_i) \quad \text{untuk } i = 2 \dots n \\
\text{documentHash} &= H_n
\end{aligned}$$

- Untuk dokumen 1 halaman: $\text{documentHash} = H_1$.
- Nilai setiap hash halaman disimpan pada tabel `document_page_hashes`.
- Jika salah satu halaman diubah, disisipi, atau dibuang, verifikasi otomatis menghasilkan status **Tidak Sah**.

### Enkripsi Dokumen (*At-Rest Encryption*)
- Algoritma: **AES-256-GCM** via OpenSSL.
- Menggunakan IV acak 12-byte per berkas dan pemeriksaan Authentication Tag (`auth_tag`) ketat.
- Kunci AES dibuat secara acak per dokumen (`random_bytes(32)`), lalu **dibungkus (*key wrapping*)** menggunakan master key server dari `.env` (`APP_KEY`). Kunci plaintext tidak pernah disimpan di database atau disk.

---

## 📁 Struktur Direktori Proyek

```text
Tandaku/
├── app/
│   ├── Controllers/          # Pengendali alur request (Auth, Dashboard, Document, dll.)
│   │   ├── AuditController.php
│   │   ├── AuthController.php
│   │   ├── DashboardController.php
│   │   ├── DocumentController.php
│   │   ├── RevisionController.php
│   │   ├── SigningController.php
│   │   └── TrackingController.php
│   ├── Core/                 # Pondasi sistem (Controller, Database PDO, Env, View)
│   ├── Helpers/              # Fungsi pendukung (Auth Guard, CSRF, Session, Utility)
│   └── Models/               # Model data (User, Document, dll.)
├── database/
│   ├── migrate.php           # Database runner otomatis (create db, tables, & seeding)
│   ├── schema.sql            # Definisi skema tabel & relasi PostgreSQL
│   └── seed.sql              # Data awal pengujian akun & jabatan
├── public/                   # Satu-satunya webroot yang dapat diakses publik
│   ├── index.php             # Front controller & central router
│   ├── .htaccess             # Penulisan ulang URL Apache
│   └── assets/               # Berkas statis (CSS tokens, JS, logo SVG, gambar)
├── views/
│   ├── layouts/              # Template induk (main layout & auth layout)
│   ├── pages/                # Halaman antarmuka (Dashboard, Pengesahan, Pelacakan, dll.)
│   └── partials/             # Komponen reusable (Sidebar, Alert, Status Badge)
├── storage/                  # Direktori penyimpanan aman dokumen .enc (di luar webroot)
├── .env.example              # Contoh variabel lingkungan
├── AGENTS.md                 # Konvensi arsitektur, peran tim, dan aturan proyek
├── DESIGN.md                 # Spesifikasi token desain, tipografi, dan UI Figma
├── composer.json             # Konfigurasi dependensi dan skrip automasi
└── README.md                 # Dokumentasi utama proyek
```

---

## 🚀 Panduan Instalasi & Penggunaan

### 1. Prasyarat Sistem
Pastikan lingkungan lokal Anda telah terpasang:
- **PHP** minimal versi **8.1** atau **8.2+**
- Ekstensi PHP aktif: `pdo_pgsql`, `openssl`, `mbstring`, `fileinfo`
- **PostgreSQL** versi **14** ke atas
- **Composer** versi **2.0+**

### 2. Kloning Repositori & Instal Dependensi
```bash
# Clone repositori
git clone https://github.com/username/tandaku.git
cd tandaku

# Install autoloading
composer install
```

### 3. Konfigurasi Lingkungan (`.env`)
Salin file `.env.example` menjadi `.env`:
```bash
cp .env.example .env
```
Sesuaikan konfigurasi database dan kredensial PostgreSQL Anda:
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

# 32-byte Master Key Base64 untuk enkripsi dokumen
APP_KEY=base64:dGVzdGtleXRlc3RrZXl0ZXN0a2V5dGVzdGtleTEyMzQ=

# Google reCAPTCHA v2 (Kunci Uji Coba Resmi Google / Test Keys)
RECAPTCHA_SITE_KEY=6LeIxAcTAAAAAJcZVRqyHh71UMIEGNQ_MXjiZKhI
RECAPTCHA_SECRET_KEY=6LeIxAcTAAAAAGG-vFI1TnRWxMZNFuojJ4WifJWe
```

### 4. Eksekusi Migrasi & Seeding Database
Jalankan skrip migrasi bawaan Tandaku:
```bash
composer migrate
```
> *Catatan: Skrip ini akan otomatis membuat database `tandaku_db` bila belum ada, menyusun skema tabel (`schema.sql`), dan memasukkan akun seed pengujian (`seed.sql`).*

Jika ingin me-reset total database dari awal:
```bash
composer migrate:fresh
```

### 5. Jalankan Server Pengembangan
```bash
composer serve
```
Buka peramban Anda di alamat: **`http://localhost:8000`**

---

## 🔑 Kredensial Akun Uji Coba (Demo)

Gunakan akun berikut untuk mencoba alur kerja dari berbagai perspektif role:

| Role | Email Login | Password | Jabatan / Status |
|---|---|---|---|
| **Admin Jurusan** | `admin@stu.pnj.ac.id` | `password123` | Administrator Jurusan TIK |
| **Dosen** | `dosen@stu.pnj.ac.id` | `password123` | Koordinator Prodi TI |
| **Mahasiswa Berpangkat** | `kahim@stu.pnj.ac.id` | `password123` | Ketua Himpunan Mahasiswa TIK |
| **Mahasiswa** | `mahasiswa@stu.pnj.ac.id` | `password123` | Mahasiswa Aktif Reguler |

> 💡 **PIN Pengesahan Default**: Untuk aksi pengesahan dokumen pada akun Dosen dan Mahasiswa Berpangkat, gunakan PIN `123456`.

---

## ⚡ Daftar Perintah (CLI Scripts)

Daftar perintah singkat yang tersedia melalui Composer:

| Perintah | Deskripsi |
|---|---|
| `composer serve` | Menjalankan web server lokal PHP pada port `8000` |
| `composer migrate` | Membuat database, mengeksekusi tabel baru, dan melakukan seeding data awal |
| `composer migrate:fresh` | Menghapus seluruh tabel dan membangun ulang struktur serta seed dari awal |
| `composer db:empty` | Mengosongkan seluruh isi data tabel tanpa menghapus definisi skema |

---

## 🛡️ Keamanan & Standar Integritas

Tandaku menerapkan pedoman keamanan ketat untuk melindungi data civitas akademika:
- **Proteksi SQL Injection**: Seluruh komunikasi database wajib menggunakan prepared statement PDO tanpa emulasi query.
- **Proteksi CSRF**: Setiap formulir aksi mutasi data dilengkapi token CSRF satu kali pakai (*per-session token*).
- **Penyimpanan Kredensial Aman**: Password dan PIN di-hash menggunakan algoritma `bcrypt` / `Argon2id` via fungsi standar `password_hash()` (tidak ada teks biasa).
- **Session Hardening**: Cookie sesi diatur dengan atribut `HttpOnly`, `SameSite=Lax`, dan regenerasi Session ID pada setiap proses login.
- **Isolasi Berkas Dokumen**: Seluruh file dokumen asli dan berkas terenkripsi (`.enc`) disimpan di direktori `storage/` di luar *webroot* publik. Berkas tidak dapat diakses langsung melalui URL publik tanpa otorisasi controller.

---

## 🏛️ Kontributor & Lisensi

Proyek ini dikembangkan untuk kemajuan ekosistem digitalisasi akademik di:
**Jurusan Teknik Informatika dan Komputer (TIK)**  
**Politeknik Negeri Jakarta (PNJ)** — Jl. Prof. Dr. G.A. Siwabessy, Kampus UI Depok.

Dikembangkan dengan dedikasi untuk menghadirkan sistem administrasi kampus yang aman, transparan, dan berintegritas tinggi.

---
<p align="center">Made with ❤️ for Politeknik Negeri Jakarta</p>
