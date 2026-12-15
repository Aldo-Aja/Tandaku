<div align="center">

<img src="public/assets/images/Logo_Tandaku.svg" alt="Logo Tandaku" width="132" />

# Tandaku

**Sistem Pengesahan Dokumen Digital dan Verifikasi PDF untuk Kampus**

**[Tim Pengembang](#tim-dan-kontribusi)**<br>
Muhammad Rafli · Revaldo Parikesit · Aldo Ahmad Hirzi · Muhammad Rasya Adira Aulia<br>
Jurusan Teknik Informatika dan Komputer · Politeknik Negeri Jakarta

[![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777BB4?style=for-the-badge&logo=php&logoColor=white)](#persiapan)
[![PostgreSQL 14+](https://img.shields.io/badge/PostgreSQL-14%2B-4169E1?style=for-the-badge&logo=postgresql&logoColor=white)](#persiapan)
[![Bootstrap 5](https://img.shields.io/badge/UI-Bootstrap_5-5E4AE3?style=for-the-badge&logo=bootstrap&logoColor=white)](#4-arsitektur-dan-keamanan-dokumen)
[![SHA-256 dan AES-256-GCM](https://img.shields.io/badge/Integritas-SHA--256_%7C_AES--256--GCM-success?style=for-the-badge)](#mekanisme-anti-tampering)

**[Lihat video demo](#video-demo)** · **[Jalankan Tandaku](#2-tutorial-lokal)** · **[Lihat alur pengesahan](#siklus-pengesahan)**

</div>

---

## Abstrak

Surat magang, lembar pengesahan tugas akhir, dan dokumen kemahasiswaan sering memerlukan persetujuan beberapa pihak. Saat berkas berpindah tangan, pengaju perlu tahu siapa yang sedang meninjau dan versi mana yang harus diperbaiki. Tandaku menghimpun pengajuan, pelacakan, catatan revisi, dan persetujuan dengan PIN dalam satu aplikasi.

Sesudah seluruh tahap selesai, Tandaku menghitung hash berantai per halaman dan menyimpan PDF final terenkripsi. Penerima dokumen dapat memeriksa file yang dipegang dengan mengunggahnya, atau mencari catatan pengesahan menggunakan kode verifikasi dari PDF final.

**Kata kunci** · Pengesahan berjenjang · Integritas PDF · SHA-256 · AES-256-GCM · Verifikasi publik

## Daftar isi

1. [Ringkasan dan demo](#1-ringkasan-dan-demo)
2. [Tutorial lokal](#2-tutorial-lokal)
3. [Panduan menurut peran](#3-panduan-menurut-peran)
4. [Arsitektur dan keamanan dokumen](#4-arsitektur-dan-keamanan-dokumen)
5. [Referensi teknis](#5-referensi-teknis)
6. [Pengujian, pemecahan masalah, dan batasan](#6-pengujian-pemecahan-masalah-dan-batasan)

## 1. Ringkasan dan demo

Untuk surat pengantar magang, misalnya, mahasiswa mengunggah PDF dan memantau statusnya dari **Dokumen Saya**. Admin prodi menerima berkas, dosen memberi persetujuan atau catatan perbaikan, lalu mahasiswa mengunduh hasil akhir untuk diserahkan kepada pihak magang. Penerima dapat membuka portal verifikasi tanpa membuat akun.

### Video demo

https://github.com/Aldo-Aja/Tandaku/blob/main/docs/media/video-tandaku-kompres.mp4

> Durasi: 48 detik · Resolusi: 1080p ([Unduh video langsung](docs/media/video-tandaku.mp4))

### Fitur utama

| Bagian | Yang dapat dilakukan |
| --- | --- |
| Pengajuan | Unggah PDF melalui **Minta TTD** atau buat pengajuan dari template resmi melalui **Ajukan TTD**. |
| Pelacakan | Lihat tahap aktif, penandatangan, status, estimasi durasi, versi dokumen, dan catatan revisi. |
| Pengesahan | Tinjau PDF, pilih posisi gambar tanda tangan atau QR, konfirmasi dengan PIN enam digit, atau minta perbaikan. Penandatangan yang berwenang juga dapat memakai **TTD Massal**. |
| Pengelolaan | Terima pengajuan manual, pantau antrean, kirim pengingat, dan kelola akun sesuai cakupan peran admin. Super Admin juga mengelola template resmi. |
| Verifikasi | Unggah PDF final untuk dicocokkan dengan hash yang tersimpan atau gunakan kode verifikasi untuk mencari catatan dokumen yang telah disahkan. |

Server lokal menggunakan [halaman login](http://localhost:8000/login) dan [portal verifikasi](http://localhost:8000/verifikasi).

### Akun demo

Akun berikut dibuat oleh [seed lokal](database/seed.sql). Kata sandi awal semua akun demo adalah **`password123`**. Tabel mencantumkan PIN awal jika seed menyediakan PIN untuk akun tersebut. Gunakan akun ini di lingkungan lokal dengan data contoh.

| Peran | Email | Jabatan atau cakupan | PIN awal |
| --- | --- | --- | --- |
| Super Admin | `admin@stu.pnj.ac.id` | Jurusan TIK | — |
| Admin Prodi | `admin.prodi@stu.pnj.ac.id` | Teknik Informatika | — |
| Dosen | `dosen@stu.pnj.ac.id` | Dosen Pembimbing / Koordinator Prodi | `123456` |
| Dosen | `budi.santoso@stu.pnj.ac.id` | Koordinator Prodi Teknik Informatika | `123456` |
| Dosen | `rusmadi@stu.pnj.ac.id` | Ketua Jurusan TIK | `123456` |
| Dosen | `iwan.sonjaya@stu.pnj.ac.id` | Dosen Pengampu, Teknik Multimedia dan Jaringan | `123456` |
| Mahasiswa Berpangkat | `kahim@stu.pnj.ac.id` | Ketua Himpunan Mahasiswa TIK | `123456` |
| Mahasiswa | `mahasiswa@stu.pnj.ac.id` | Pengaju dari Teknik Informatika | `123456` |

Seed menyiapkan akun, profil, jabatan, PIN, dan izin awal. Untuk mencoba pengesahan bergambar, penandatangan perlu membuat tanda tangan aktif di **Kelola TTD & PIN**. Jabatan demo memiliki masa berlaku. Jika hak tanda tangan Mahasiswa Berpangkat sudah kedaluwarsa, perbarui masa jabatan akun uji melalui admin yang berwenang.

## 2. Tutorial lokal

Tutorial ini menghasilkan satu PDF yang selesai disahkan dan dapat diperiksa sebagai pengunjung. Gunakan database dan PDF contoh.

### Persiapan

- Git, PHP 8.2 atau lebih baru sebagai target lingkungan lokal, Composer 2, dan PostgreSQL 14 atau lebih baru.
- Ekstensi PHP `pdo_pgsql`, `openssl`, `mbstring`, `fileinfo`, dan `zlib`. Pastikan PHP yang digunakan Composer memuat ekstensi yang sama dengan PHP server.
- Akses ke PostgreSQL dan izin untuk membuat objek skema. Siapkan database terlebih dahulu jika akun PostgreSQL tidak boleh membuat database baru.
- Browser modern. Koneksi internet diperlukan untuk aset antarmuka yang dimuat dari CDN atau untuk CAPTCHA eksternal jika diaktifkan.

### Jalankan aplikasi

1. Ambil kode sumber dan siapkan autoloader.

   ```bash
   git clone https://github.com/Aldo-Aja/Tandaku.git
   cd Tandaku
   composer install
   ```

2. Salin konfigurasi contoh dengan perintah PowerShell berikut.

   ```powershell
   Copy-Item .env.example .env
   ```

   Di Linux atau macOS, gunakan perintah berikut.

   ```bash
   cp .env.example .env
   ```

3. Buka `.env`. Isi `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, dan `DB_PASS` sesuai PostgreSQL lokal. Gunakan `APP_ENV=local`, `APP_URL=http://localhost:8000`, dan `RECAPTCHA_ENABLED=false` untuk tutorial ini. Buat nilai acak bagi `APP_KEY` dengan perintah berikut, lalu simpan hasilnya di `.env`.

   ```bash
   php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
   ```

4. Terapkan skema, rutin PostgreSQL, dan akun demo. Jalankan server dari root proyek.

   ```bash
   composer migrate
   composer serve
   ```

5. Buka [http://localhost:8000/login](http://localhost:8000/login). Jalankan proses PHP dengan izin menulis ke `storage/`. Aplikasi membuat direktori penyimpanan yang dibutuhkan ketika fitur terkait digunakan.

### Coba satu pengajuan sampai selesai

1. Masuk sebagai `mahasiswa@stu.pnj.ac.id`. Pilih **Minta TTD**, masukkan judul dan kategori, pilih **Berjenjang** dengan satu penandatangan, lalu pilih akun dosen demo `dosen@stu.pnj.ac.id` dari katalog. Unggah PDF contoh berukuran maksimal 2 MB dan kirim pengajuan.
2. Masuk sebagai `admin.prodi@stu.pnj.ac.id`. Buka **Dokumen** dan terima pengajuan mahasiswa yang baru dibuat. Catatan pelacakan mahasiswa akan menunjukkan tahap penandatangan berikutnya.
3. Masuk sebagai `dosen@stu.pnj.ac.id`. Buat tanda tangan aktif di **Kelola TTD & PIN**, lalu buka **Pengesahan PDF**. Pilih dokumen tadi, periksa isi dan posisi tanda tangan, lalu konfirmasi menggunakan PIN demo `123456` jika belum diubah.
4. Masuk kembali sebagai mahasiswa. Temukan dokumen berstatus **Selesai** di **Dokumen Saya** dan unduh PDF final.
5. Buka [portal verifikasi](http://localhost:8000/verifikasi) dari sesi tanpa login. Unggah PDF final yang baru diunduh dan periksa hasil **Dokumen Sah**. Untuk mencoba jalur kedua, gunakan kode verifikasi dari footer atau tautan QR apabila tersedia pada hasil final.

Mulai dengan satu penandatangan untuk memeriksa alur dasar. Uji lebih lanjut dengan menambahkan tahap, mengaktifkan mode paralel, atau meminta revisi sebelum pengesahan.

## 3. Panduan menurut peran

| Peran | Tugas dan cakupan |
| --- | --- |
| Mahasiswa (`mahasiswa`) | Mengajukan dan melacak dokumen milik sendiri, menjawab catatan revisi, serta mengunduh hasil. |
| Mahasiswa Berpangkat (`mahasiswa_berpangkat`) | Menjalankan alur pengaju dan dapat mengesahkan dokumen lain ketika menjadi penandatangan tahap aktif dengan jabatan yang masih berlaku. |
| Dosen (`dosen`) | Meninjau dan mengesahkan dokumen yang ditugaskan, meminta revisi, mengelola gambar tanda tangan dan PIN, serta mengajukan dokumen jika izin pengajuan diaktifkan. |
| Admin Prodi (`admin_prodi`) | Menerima pengajuan, memantau antrean dan audit dalam prodi sendiri, serta mengelola akun mahasiswa dan dosen di cakupan prodinya. |
| Super Admin (`super_admin`) | Mengelola akun, peran, hak akses, template resmi, penerimaan pengajuan, pemantauan, dan audit lintas prodi. Peran warisan `admin_jurusan` diperlakukan sebagai Super Admin. |
| Pengunjung | Menggunakan portal verifikasi publik untuk PDF atau kode verifikasi. |

### Mengajukan dan melacak dokumen

- **Minta TTD** menerima satu PDF unggahan. Pengaju memilih satu sampai empat orang yang berbeda dari katalog penandatangan yang disediakan aplikasi. Mode **Berjenjang** mengaktifkan tahap sesuai urutan. Mode **Paralel** membuka tahap yang ditugaskan secara bersamaan. Jalur manual menunggu penerimaan admin sebelum masuk ke antrean penandatangan.
- **Ajukan TTD** menampilkan template yang dipublikasikan Super Admin. Pengajuan instan mengisi field yang telah dikonfigurasi dengan data profil, memakai daftar penandatangan dari katalog, dan langsung diteruskan ke antrean.
- **Pelacakan Berkas** menampilkan posisi dokumen, riwayat tahap, dan catatan peninjau. Jika status menjadi **Perlu Revisi**, buka **Catatan Revisi**, pilih catatan terkait, unggah PDF perbaikan, dan tambahkan penjelasan jika diperlukan. Sistem membuat versi baru dan mengulang seluruh tahap tanda tangan untuk versi tersebut.
- **Dokumen Saya** menyediakan pratinjau dan unduhan sesuai hak akses. Untuk verifikasi pihak ketiga, bagikan PDF final asli atau kode verifikasinya.

### Meninjau dan mengesahkan

1. Siapkan gambar tanda tangan dan masa berlakunya di **Kelola TTD & PIN** jika ingin membubuhkan gambar. Menu ini juga menyediakan perubahan PIN dan pemulihan PIN dengan konfirmasi kata sandi akun.
2. Buka **Pengesahan PDF**, pilih tugas aktif, lalu periksa halaman dan posisi pembubuhan. Tampilan tanda tangan saja, QR saja, atau kombinasi keduanya dipilih pada halaman pengesahan.
3. Konfirmasi dengan PIN enam digit. Gunakan **Tolak / Minta Revisi** untuk mengembalikan PDF kepada pengaju disertai catatan perbaikan.
4. Untuk **TTD Massal**, pilih dokumen yang memenuhi syarat di antrean, periksa pilihan, lalu konfirmasi dengan satu PIN. Tahap aktif dan kelayakan setiap dokumen diperiksa saat operasi dijalankan.

Pengaju tidak dapat menandatangani dokumennya sendiri melalui antrean. Akses untuk meninjau tahap berbeda dari hak mengunduh, yang diperiksa berdasarkan kepemilikan dokumen.

### Mengelola dan memantau

- **Dokumen** bagi admin menampilkan pengajuan yang perlu diterima. Cakupan Admin Prodi ditentukan dari prodi akun. Pratinjau sumber dapat tersedia untuk penerimaan berdasarkan cakupan tersebut selama berkas unggahan masih tersimpan. Unduhan isi dokumen dan dekripsi PDF final diperuntukkan bagi jalur pengguna yang berwenang.
- **Pemantauan Berkas** menampilkan antrean dan menyediakan **Ingatkan** untuk pengajuan yang memenuhi kondisi pengingat. **Audit Trail Hash** menampilkan riwayat aktivitas dan metrik durasi. Estimasi menggunakan data yang tersedia, dengan nilai bawaan tiga hari jika riwayat atau pengaturan yang relevan belum tersedia.
- **Manajemen Pengguna** menangani profil akun, jabatan, dan status `active`, `inactive`, atau `suspended`. Super Admin dapat mengelola akun admin dan matriks izin. Admin Prodi berfokus pada mahasiswa dan dosen di prodinya.
- **Template Dokumen** memungkinkan Super Admin mengunggah PDF template, menempatkan field yang akan diisi, mengatur penandatangan, dan mempublikasikannya ke katalog.

## 4. Arsitektur dan keamanan dokumen

Tandaku memakai **PHP native dengan pola MVC**, PostgreSQL melalui PDO, Bootstrap 5, JavaScript, Canvas untuk tanda tangan, dan PDF.js untuk pratinjau PDF. Perubahan tahap, versi, dan audit juga dijalankan melalui rutin PostgreSQL. Berkas PDF diproses melalui layanan PHP dan disimpan di luar direktori publik.

| Lokasi | Tanggung jawab |
| --- | --- |
| [`public/index.php`](public/index.php) | Front controller, rute aplikasi, bootstrap sesi, dan penanganan error. |
| [`app/Controllers/`](app/Controllers/) dan [`app/Models/`](app/Models/) | Menghubungkan aksi pengguna dengan otorisasi, data, dan transaksi. |
| [`app/Helpers/`](app/Helpers/) dan [`app/Core/`](app/Core/) | Sesi, CSRF, kontrol akses, pembatasan percobaan, konfigurasi, koneksi, dan rendering view. |
| [`app/Services/`](app/Services/) | Pemrosesan PDF, QR, estimasi tanda tangan, hash, dan enkripsi. |
| [`views/`](views/) dan [`public/assets/`](public/assets/) | Layout, halaman, komponen UI, stylesheet, JavaScript, dan aset browser. |
| [`database/`](database/) | Skema, trigger, prosedur, migrasi, dan akun demo. |
| `storage/uploads/`, `storage/templates/`, dan `storage/encrypted/` | Unggahan sumber, PDF template, dan PDF final dalam berkas `.enc`. Direktori ini berada di luar `public/` dan dikecualikan dari Git. |

### Siklus pengesahan

```mermaid
flowchart LR
    A[Unggah PDF manual] --> B[Penerimaan admin]
    B --> D[Antrean tanda tangan]
    C[Pengajuan instan dari template] --> D
    D --> E{Hasil peninjauan}
    E -->|Minta revisi| F[Unggah PDF versi baru]
    F --> D
    E -->|Tahap disahkan| G{Masih ada tahap}
    G -->|Ya| D
    G -->|Semua selesai| H[Finalisasi PDF dan hash]
    H --> I[Enkripsi, status selesai, dan audit]
    I --> J[Unduh oleh pengaju]
    I --> K[Verifikasi publik]
```

*Gambar 1. Alur pengajuan, revisi, pengesahan, dan verifikasi PDF di Tandaku.*

| Status dokumen | Arti |
| --- | --- |
| `MENUNGGU TTD` | Persetujuan masih tertunda. **Menunggu ACC Admin** adalah label tampilan untuk pengajuan manual yang belum diterima. |
| `DIPROSES` | Status antara yang dikenali skema dan filter. Gunakan tahap aktif pada Pelacakan Berkas untuk mengetahui posisi pengajuan. |
| `PERLU REVISI` | Penandatangan meminta perbaikan. Pengaju dapat membuat versi baru. |
| `SELESAI` | Seluruh tahap telah disahkan dan metadata finalisasi tersimpan. |

### Model data

| Kelompok | Tabel | Hubungan utama |
| --- | --- | --- |
| Identitas dan akses | `users`, `user_positions`, `role_permissions` | Akun memiliki peran dan status. Jabatan menggunakan rentang tanggal dan izin fitur dikelola sesuai peran. |
| Kredensial pengesahan | `user_pins`, `user_signatures` | Hash PIN, status penguncian PIN, serta gambar tanda tangan tersimpan dengan masa berlaku. |
| Dokumen dan versi | `documents`, `document_versions`, `revision_notes` | Dokumen memiliki versi PDF. Catatan revisi menghubungkan permintaan perbaikan dengan versi yang diajukan kembali. |
| Persetujuan | `signing_steps`, `signatures` | Tahap menetapkan urutan dan penandatangan yang ditugaskan. Bukti aksi disimpan per tahap dan versi. |
| Integritas dan verifikasi | `document_page_hashes`, `verification_codes`, `document_export_variants` | Versi final memiliki hash kepala rantai, rincian hash halaman, kode publik, dan hash varian kompresi yang didaftarkan sistem. |
| Operasional | `audit_logs`, `notifications`, `document_templates`, `rate_limits` | Audit kegiatan, notifikasi internal, template PDF, dan pencatatan pembatasan percobaan. |

Definisi kolom, relasi, dan constraint ada di [schema.sql](database/schema.sql). Logika transaksi pengajuan, persetujuan, dan revisi ada di [routines.sql](database/routines.sql).

Gunakan kode `DOC-…` untuk merujuk pengajuan, kode `REV-…` untuk catatan revisi, dan kode `LOG-…` untuk aktivitas audit. Portal publik menerima kode verifikasi yang dibubuhkan pada PDF final, terpisah dari kode pengajuan.

### Mekanisme anti-tampering

1. **Finalisasi PDF.** [ProsesKriptografi](app/Services/ProsesKriptografi.php) memproses PDF ketika tahap terakhir disahkan. Layanan membubuhkan tanda tangan atau QR sesuai pilihan yang tersimpan dan mencoba memasang watermark berisi identitas dokumen, kode verifikasi, serta waktu pengesahan pada footer.
2. **Hash chain per halaman.** [HashMachine](app/Services/HashMachine.php) menghitung SHA-256 atas representasi halaman dalam urutan PDF final. Rantai memakai prefix domain `TANDAKU-PAGE-v1`. Hash sebelumnya diteruskan sebagai 32 byte biner, dan kepala rantai disimpan dalam bentuk heksadesimal pada `document_versions.document_hash`. `document_page_hashes` menyimpan hash setiap halaman dan posisi rantainya.

   ```text
   D  = "TANDAKU-PAGE-v1"
   H1 = SHA-256(D || halaman_1)
   Hi = SHA-256(D || H(i-1) || halaman_i)
   document_hash = Hn
   ```

   Pada PDF satu halaman yang berhasil diurai, representasinya adalah byte PDF itu sendiri. Untuk PDF dengan banyak halaman yang berhasil diurai, [PdfToolkit](app/Services/PdfToolkit.php) membaca urutan halaman dan memasukkan digest seluruh PDF pada representasi halaman terakhir. Untuk struktur yang tidak dapat dipisahkan lewat parser, helper memakai pemisahan cadangan atau satu representasi berisi seluruh byte. Finalisasi dan verifikasi memakai helper yang sama agar perubahan isi, urutan, atau byte PDF menghasilkan hash yang berbeda.
3. **Enkripsi terautentikasi.** [EncryptMachine](app/Services/EncryptMachine.php) mengenkripsi PDF final dengan AES-256-GCM dan kunci acak per berkas. Database menyimpan nama berkas `.enc`, kunci dokumen terbungkus, IV, dan tag autentikasi. Master key berasal dari konfigurasi server. Dekripsi hanya berjalan melalui jalur yang memeriksa akses dokumen, dan perubahan ciphertext atau tag menyebabkan dekripsi gagal.
4. **Pencatatan dan audit.** Prosedur PostgreSQL mencatat hasil finalisasi, perubahan status, dan entri audit dalam transaksi. Pengendali mencoba membersihkan berkas terenkripsi yang terlanjur dibuat jika pencatatan gagal. Audit memiliki rantai hash tersendiri, yang mengaitkan entri dengan hash sebelumnya. Trigger database menolak perubahan dan penghapusan biasa pada audit serta hash per halaman.

### Arti hasil verifikasi

| Cara | Yang diperiksa |
| --- | --- |
| Unggah PDF | Server menghitung ulang hash berkas dan mencocokkannya dengan versi final atau varian kompresi yang didaftarkan Tandaku. Cara ini sesuai jika penerima ingin memeriksa file yang sedang dipegang. |
| Kode verifikasi atau QR | Server mencari catatan versi final berdasarkan kode. Hasil menunjukkan bahwa catatan pengesahan ada. Untuk memeriksa isi suatu salinan PDF, gunakan verifikasi unggah terhadap salinan tersebut. |
| Hasil sah | Portal menampilkan identitas dokumen, nama pengaju, email yang disamarkan, serta daftar dan waktu pengesahan penandatangan. |
| Hasil tidak sah atau tidak ditemukan | Portal menampilkan pesan umum saat kode atau hash belum terdaftar sebagai versi final atau ketika isi PDF berbeda. |

Kontrol pendukung mencakup token CSRF pada formulir, regenerasi ID sesi saat login, hash kata sandi dan PIN, pemeriksaan akses berdasarkan peran dan dokumen, serta pembatasan percobaan login, PIN, dan verifikasi publik.

## 5. Referensi teknis

### Konfigurasi

Lihat [.env.example](.env.example) untuk nama variabel yang tersedia. Simpan kredensial dan master key di konfigurasi lingkungan.

| Variabel | Kegunaan |
| --- | --- |
| `APP_ENV`, `APP_DEBUG` | Lingkungan dan tampilan error. Gunakan `production` dan `false` pada deployment. |
| `APP_URL` | URL dasar aplikasi untuk tautan QR dan pengaturan cookie. Gunakan URL HTTPS yang benar pada lingkungan produksi. |
| `SESSION_LIFETIME` | Batas idle sesi, dengan nilai bawaan 120 menit. |
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` | Parameter koneksi PostgreSQL. |
| `DB_SSLMODE` | Mode TLS koneksi PostgreSQL sesuai konfigurasi penyedia atau server database. |
| `APP_MASTER_KEY`, `APP_KEY` | Rahasia master untuk pembungkusan kunci berkas. `APP_MASTER_KEY` dipakai lebih dahulu jika diisi. Simpan nilai ini bersama prosedur backup agar PDF final yang sudah terenkripsi dapat dibuka saat pemulihan. |
| `RECAPTCHA_ENABLED`, `CAPTCHA_PROVIDER` | Mengaktifkan CAPTCHA di login dan memilih `recaptcha` atau `mtcaptcha`. |
| `RECAPTCHA_VERSION`, `RECAPTCHA_MIN_SCORE`, `RECAPTCHA_SITE_KEY`, `RECAPTCHA_SECRET_KEY` | Pengaturan reCAPTCHA v2/v3. Ambang skor digunakan pada mode v3. |
| `MTCAPTCHA_SITE_KEY`, `MTCAPTCHA_PRIVATE_KEY` | Pengaturan untuk penyedia MTCaptcha. |
| `SSO_LOGIN_URL` | URL tombol menuju portal SSO jika dikonfigurasi. |

Pada deployment, arahkan document root ke `public/`, siapkan penerusan rute ke `index.php`, dan berikan izin tulis `storage/` hanya kepada proses aplikasi yang membutuhkannya. Apache dapat memakai [public/.htaccess](public/.htaccess). Migrasi produksi menerapkan skema dan rutin tanpa akun demo, sehingga operator perlu menyiapkan akun admin awal melalui prosedur lingkungan tersebut.

### Perintah

| Perintah | Operasi |
| --- | --- |
| `composer install` | Siapkan autoloader Composer. |
| `composer serve` | Jalankan PHP server lokal pada `localhost:8000` dengan document root `public/`. |
| `composer migrate` | Terapkan skema dan rutin. Dalam lingkungan lokal, isi data seed. |
| `composer migrate:prod` | Terapkan skema dan rutin dengan `--no-seed`. |
| `composer migrate:fresh` | Hapus dan buat ulang skema `public`, lalu jalankan migrasi. Gunakan hanya pada database uji yang memang boleh direset. |
| `composer db:empty` | Kosongkan tabel skema `public` dan reset identitasnya. Operasi ini menghapus data termasuk akun. |

### Rute aplikasi

Tabel ini menjelaskan penggunaan rute oleh antarmuka browser. Rute mutasi menggunakan `POST`. Rincian parameter, alias, dan cabang respons ada pada [router aplikasi](public/index.php).

| Area | Halaman atau pembacaan `GET` | Aksi `POST` |
| --- | --- | --- |
| Sesi dan profil | `/login`, `/dashboard`, `/profil` | `/login`, `/logout`, `/profil/update`, `/profil/password` |
| Pengajuan dan template pengguna | `/ajukan`, `/ajukan/unduh`, `/minta` | `/ajukan/instant`, `/minta`, `/ajukan` |
| Dokumen dan pelacakan | `/dokumen`, `/dokumen/pratinjau`, `/dokumen/unduh`, `/pelacakan`, `/pelacakan/detail` | `/dokumen/terima`, `/dokumen/unduh-kustom` |
| Revisi | `/revisi` | `/revisi` |
| Pengesahan | `/pengesahan`, `/pengesahan/detail`, `/pengesahan/preview`, `/pengesahan/qr-preview` | `/pengesahan`, `/pengesahan/sign`, `/pengesahan/bulk`, `/pengesahan/revisi` |
| Tanda tangan dan PIN | `/master-ttd` | `/master-ttd/ttd`, `/master-ttd/pin`, `/master-ttd/pin/reset` |
| Pemantauan dan audit | `/pemantauan`, `/audit-trail`, `/audit-trail/durasi-dosen`, `/audit-trail/riwayat` | `/pemantauan/ingatkan` |
| Notifikasi | `/notifikasi` | `/notifikasi/baca`, `/notifikasi/buka`, `/notifikasi/baca-semua` |
| Pengguna | `/peran`, `/peran/mahasiswa`, `/peran/dosen`, `/peran/admin`, formulir `/tambah` dan `/edit` pada tiap kelompok | Formulir `/tambah` dan `/edit` pada tiap kelompok, `/peran/status`, `/peran/hak-akses` |
| Pengelolaan template | `/template-admin`, `/template-admin/editor`, `/template-admin/raw-pdf`, `/template-admin/preview-filled` | `/template-admin/store`, `/template-admin/save-fields`, `/template-admin/publish`, `/template-admin/delete` |
| Verifikasi publik | `/verifikasi` | `/verifikasi` |

Alias yang dipertahankan mencakup `/pengaturan-profil`, `/ajukan-ttd`, `/templates`, `/meminta`, `/ajukan/form`, `/catatan-revisi`, `/antrean`, `/pengesahan/tolak`, `/monitoring`, `/pengesahan/ingatkan`, `/master-ttd-pin`, `/pesan-notifikasi`, `/roles`, `/role-management`, `/manajemen-user`, dan `/verifikasi-publik`. Arahkan permintaan ke rute utama saat membuat tautan baru. `/pelacakan` tanpa `id` mengarahkan pengguna ke `/dokumen`. Rute detail memakai `id` dari kode pengajuan, dengan izin diperiksa lagi di server.

## 6. Pengujian, pemecahan masalah, dan batasan

### Pengujian

[DocumentWorkflowTest.php](tests/DocumentWorkflowTest.php) memuat pemeriksaan model, kontrol akses, rendering, JavaScript, hash dan enkripsi, serta skenario HTTP. Jalankan dalam salinan proyek dan database uji terpisah. Skrip dapat mengosongkan tabel dokumen, mereset PIN, dan menghapus berkas pada `storage/uploads/` serta `storage/encrypted/`. Pengujian HTTP menggunakan PHP cURL, dan beberapa pemeriksaan UI menjalankan Node.js.

```bash
php -l tests/DocumentWorkflowTest.php
php tests/DocumentWorkflowTest.php
```

**Status suite pada checkout ini.** Pemeriksaan sintaks gagal pada blok `try` yang belum tertutup mulai baris 2253. Perbaiki sintaks sebelum menjalankan suite penuh. Langkah tutorial dapat dipakai sebagai pemeriksaan manual sementara.

| Pemeriksaan manual | Hasil yang diharapkan |
| --- | --- |
| Ajukan PDF manual lalu terima sebagai admin yang berwenang. | Berkas muncul pada antrean penandatangan yang ditugaskan. |
| Selesaikan tahap pertama dari alur berjenjang. | Tahap berikutnya menjadi aktif, dan PDF final menunggu pengesahan terakhir. |
| Minta revisi lalu unggah versi baru. | Versi bertambah dan semua tahap persetujuan diulang. |
| Unduh PDF final lalu unggah ke portal. | Berkas asli berstatus **Sah**. Salinan yang isinya diedit gagal dicocokkan. |
| Gunakan akun mahasiswa lain untuk membuka dokumen contoh. | Akses dokumen ditolak. |
| Buka **Dokumen Saya**, **Pemantauan Berkas**, dan **Atur Unduh** di layar kecil. | Daftar tampil sekali, aksi utama dapat dijangkau, dan dialog tetap dapat digulir. |

### Pemecahan masalah

| Gejala | Yang perlu diperiksa |
| --- | --- |
| PHP menampilkan `could not find driver`. | Jalankan `php --ini` dan `php --ri pdo_pgsql` untuk memeriksa konfigurasi CLI. Aktifkan driver PostgreSQL pada PHP yang menjalankan server. |
| Koneksi database atau migrasi gagal. | Periksa layanan PostgreSQL, host, port, database, kredensial, `DB_SSLMODE`, dan izin skema. Lihat pesan terminal migrasi. |
| Akun demo gagal masuk. | Pastikan seed lokal telah dijalankan pada database yang dipakai server dan akun masih aktif. Periksa pengaturan CAPTCHA login. |
| Berkas belum muncul di antrean dosen. | Periksa penerimaan admin untuk pengajuan manual, identitas penandatangan, tahap aktif, dan masa berlaku jabatan jika berlaku. |
| Tanda tangan atau PIN ditolak. | Periksa masa aktif gambar tanda tangan, format PIN enam digit, dan status penguncian PIN. Gunakan pemulihan PIN dengan kata sandi akun jika diperlukan. |
| Unggah PDF ditolak. | Periksa ekstensi, MIME, struktur awal PDF, ukuran berkas, `upload_max_filesize`, dan `post_max_size` pada PHP server. |
| QR mengarah ke alamat yang keliru. | Periksa `APP_URL` yang dipakai saat gambar QR dibuat. |
| Unduhan PDF final gagal dibuka setelah pindah server. | Periksa kecocokan database, berkas `.enc`, dan master key yang digunakan saat finalisasi. |
| PDF hasil unduhan gagal diverifikasi. | Coba PDF final asli yang sesuai dengan versi pengesahan. File hasil penggabungan, edit, atau ekspor ulang memiliki isi atau representasi yang berbeda. |

### Batasan sistem

- **Format dan ukuran.** Pengajuan manual, revisi, unggahan template admin, serta verifikasi unggah menerima PDF hingga **2 MB** pada konfigurasi kode saat ini. Batas efektif dapat lebih rendah karena pengaturan PHP. PDF yang diproteksi kata sandi atau memakai struktur yang tidak didukung parser dapat gagal diproses meskipun unggahannya diterima.
- **Tanda tangan dan validasi.** Bukti persetujuan disimpan sebagai aksi, tahap, dan versi dokumen. Gambar dan QR menjadi penanda visual, sementara integritas PDF diperiksa dengan hash Tandaku. Dukungan penandatanganan berbasis sertifikat PKI/PAdES berada di luar cakupan implementasi ini.
- **Versi dan ekspor.** Penggabungan PDF menghasilkan salinan turunan di luar registrasi hash verifikasi. Kompresi murni yang dihasilkan dan didaftarkan Tandaku dapat diperiksa sebagai varian resmi. Unggahan PDF sumber dapat dibersihkan setelah finalisasi, sehingga riwayat versi tidak selalu menyertakan berkas lama yang dapat diunduh.
- **Berkas sumber hilang.** Jalur finalisasi saat ini bisa membentuk PDF ringkasan pengganti bila PDF sumber tidak dapat dibaca. Periksa isi PDF yang ditinjau dan hasil akhir jika penyimpanan unggahan mengalami gangguan.
- **Katalog dan peran.** Seed belum membuat dokumen contoh atau mempublikasikan template. Katalog dapat kosong sampai Super Admin menerbitkan template. Mahasiswa Berpangkat bergantung pada masa berlaku jabatan. Jalur **Tolak / Minta Revisi** menghasilkan permintaan revisi dalam model status dokumen saat ini.
- **Ketergantungan eksternal.** Aset antarmuka tertentu dimuat dari CDN. CAPTCHA login, bila diaktifkan, membutuhkan penyedia yang dapat dijangkau. Pratinjau PDF.js disertakan di dalam repo.

Proyek ini dikembangkan untuk Jurusan TIK PNJ. Acuan antarmuka ada di [DESIGN.md](DESIGN.md), sedangkan konteks produk dan aturan pengembangan ada di [AGENTS.md](AGENTS.md). Metadata lisensi proyek tercantum sebagai `proprietary` di [composer.json](composer.json).
