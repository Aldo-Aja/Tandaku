# AGENTS.md — Tandaku (Project Tandatangan Natif)

## 1. Tujuan

Dokumen ini adalah **satu-satunya file instruksi agent** untuk aplikasi tanda tangan digital kampus **Tandaku**. Tidak ada folder `skills/`; semua konteks produk, aturan role, dan guardrail ada di sini. UI mengikuti `DESIGN.md` (Figma). Alur kriptografi dan use case mengikuti model EAP (`Tandaku_EA_.EAP`).

Stack:
- PHP Native 8.x (tanpa framework backend)
- PostgreSQL + PDO_PGSQL
- Bootstrap 5 + JavaScript Vanilla
- HTML5 Canvas (input tanda tangan)
- OpenSSL (AES-256-GCM), SHA-256

## 2. Konteks Produk

Tandaku memproses pengajuan dokumen mahasiswa Jurusan TIK (PNJ) yang harus ditandatangani secara berjenjang, difinalisasi secara kriptografis, lalu dapat diverifikasi publik.

### Role akun (login)
Lima role akun utama (`super_admin`, `admin_prodi`, `dosen`, `mahasiswa_berpangkat`, `mahasiswa`), dengan kompatibilitas `admin_jurusan` diperlakukan setara `super_admin` untuk data warisan. Role dan status aktif disimpan di server dan hanya Admin berwenang yang dapat mengubahnya sesuai tingkatannya.

| Role | Fungsi |
|---|---|
| Super Admin (`super_admin` / kompatibel `admin_jurusan`) | Mengelola seluruh program studi: pengguna, role, jabatan, aktivasi/`Deactive` akun, dan hak akses (termasuk akun `super_admin` dan `admin_prodi`); melihat audit trail hash dan metrik lintas prodi; menyetujui konfigurasi rantai tanda tangan per jenis dokumen (bila diputuskan PM). **Tidak menandatangani**, tidak mendekripsi/mengunduh isi PDF, dan tidak mengubah/menghapus audit log |
| Admin Prodi (`admin_prodi`) | Mengelola akun `Mahasiswa` dan `Dosen` (termasuk tambah, edit, aktivasi/`Deactive`, dan penugasan jabatan), serta memantau metadata dokumen, antrean, dan audit trail **hanya pada `prodi` miliknya**. **Dilarang** mengelola akun Admin (`super_admin` / `admin_prodi`), melihat/mengubah data prodi lain, menandatangani dokumen, mendekripsi/mengunduh isi PDF, atau mengubah/menghapus audit log |
| Dosen | Autentikasi, mengelola tanda tangan digital dan PIN, menandatangani / menolak / meminta revisi pada tahap aktifnya. Jabatan tahap berjenjang: Dosen Pembimbing, Koordinator Prodi, Kajur (lihat Keputusan Terbuka #2) |
| Mahasiswa Berpangkat | Mahasiswa dengan jabatan organisasi kemahasiswaan aktif (mis. Ketua Himpunan, Ketua KSM). Semua kemampuan Mahasiswa biasa, ditambah menandatangani pada tahap yang memang mensyaratkan jabatannya (jenis dokumen kemahasiswaan), selama jabatan masih berlaku |
| Mahasiswa | Mahasiswa biasa: mengajukan dokumen PDF, mengelola tanda tangan pengaju, memantau tahap, mengunggah revisi, mengunduh hasil, memverifikasi |

### Aktor non-akun
| Aktor | Fungsi |
|---|---|
| Guest (Publik) | Memverifikasi keaslian dokumen lewat unggah PDF atau kode verifikasi, tanpa login |
| Sistem | Aktor otomatis untuk Pemrosesan Kriptografi & Finalisasi |

### Matriks hak akses (usulan; ✓ = boleh, ✗ = tidak, "…" = bersyarat)
| Kemampuan | Super Admin | Admin Prodi | Dosen | Mhs Berpangkat | Mahasiswa |
|---|---|---|---|---|---|
| Login, kelola TTD & PIN sendiri | ✗ (profil/password saja) | ✗ (profil/password saja) | ✓ | ✓ | ✓ (TTD pengaju) |
| Mengajukan dokumen, revisi v2/v3 | ✗ | ✗ | ✗ | ✓ | ✓ |
| Memantau dan mengunduh dokumen | metadata saja (semua prodi) | metadata saja (prodi sendiri) | … yang ditugaskan | … miliknya | … miliknya |
| Menandatangani, menolak, minta revisi | ✗ | ✗ | … tahap aktifnya | … tahap aktif + jabatan berlaku | ✗ |
| Antrean Dokumen + Bulk Sign | ✗ | ✗ | ✓ | … bila punya tahap | ✗ |
| Audit Trail Hash dan metrik | ✓ (baca saja, semua prodi) | ✓ (baca saja, prodi sendiri) | ✗ | ✗ | ✗ |
| Kelola pengguna, role, jabatan, Deactive/Aktifkan | ✓ (semua role & prodi) | … Mhs & Dosen prodi sendiri saja | ✗ | ✗ | ✗ |
| Verifikasi keaslian dokumen | ✓ | ✓ | ✓ | ✓ | ✓ (Guest juga) |

Matriks ini adalah usulan sampai PM mengonfirmasi (Keputusan Terbuka #9 dan #10). Dokumen yang tidak ditugaskan kepada seorang pengguna tidak dapat dibuka, diunduh, atau didekripsi oleh pengguna itu, apa pun rolenya (termasuk Super Admin dan Admin Prodi).

### Status akun (`Deactive` & Aktivasi Ulang)
- Akun pengguna memiliki status `active`, `inactive` (`Deactive`), atau `suspended`.
- `Super Admin` dapat menonaktifkan (`Deactive`) atau mengaktifkan kembali akun Mahasiswa, Dosen, maupun Admin lain; `Admin Prodi` hanya dapat menonaktifkan/mengaktifkan kembali akun Mahasiswa dan Dosen pada `prodi` miliknya. Admin tidak dapat menonaktifkan dirinya sendiri.
- Setiap perubahan status akun wajib dicatat ke `audit_logs` (pelaku, target, status lama, status baru).
- Akun berstatus `inactive` atau `suspended` ditolak saat login (`Auth::attempt()`) dan sesi yang sedang berjalan otomatis diakhiri (`Auth::user()`).

### Use case (sesuai EAP)
1. Autentikasi Pengguna
2. Kelola Tanda Tangan Digital
3. Pengajuan Dokumen PDF
4. Menandatangani Dokumen, yang memicu (relasi) **Pemrosesan Kriptografi & Finalisasi** oleh Sistem
5. Verifikasi Keaslian Dokumen
6. Kelola Pengguna & Audit Sistem (Admin Jurusan)

### Alur utama
`Diajukan (Mahasiswa) → Dosen Pembimbing → Koordinator Prodi → Pengesahan Kajur → Pemrosesan Kriptografi & Finalisasi (Sistem) → PDF final terenkripsi + hash tersimpan`

Penandatangan tiap tahap ditentukan oleh **role dan jabatan** (Dosen dengan jabatan tertentu, atau Mahasiswa Berpangkat pada jenis dokumen kemahasiswaan), bukan oleh pilihan pengaju.

Dari tahap mana pun penandatangan dapat **menolak / meminta revisi**; mahasiswa mengunggah versi baru (v2, v3, …) dan alur diulang. Setiap tahap punya SLA (contoh Figma: standar prodi 3 hari).

### Alur Pemrosesan Kriptografi & Finalisasi (EAP: Activity + Sequence Diagram)
Dipicu setelah tanda tangan tahap terakhir selesai. Boundary `HalamanDokumen` mengirim PDF final ke control `ProsesKriptografi`, yang berkoordinasi dengan `HashMachine` dan `EncryptMachine`.

1. Terima Berkas PDF Final.
2. Fork menjadi dua jalur paralel:
   - **Jalur hash (HashMachine)**: periksa jumlah halaman. Jika `halaman > 1`, bentuk **hash chain antar halaman** lalu hitung SHA-256 untuk `documentHash`. Jika `halaman = 1`, langsung hitung SHA-256 atas halaman itu.
   - **Jalur enkripsi (EncryptMachine)**: generate kunci AES-256, lalu enkripsi berkas.
3. Merge. Simpan hash dan update status di Database.
4. Simpan berkas terenkripsi berformat `.enc` di Storage.
5. Catat Log Audit.
6. Konfirmasi selesai ke `HalamanDokumen`.

Langkah 3 sampai 5 dilakukan atomik dari sisi aplikasi: bila salah satu gagal, status tidak boleh berubah menjadi `Selesai`.

### Status dokumen (usulan, sesuai Figma)
`Menunggu TTD`, `Diproses`, `Perlu Revisi`, `Selesai (disahkan)`. Hasil verifikasi publik: `Sah` atau `Tidak sah / tidak ditemukan`. Status dihitung server dari event sah, bukan dari klik UI. **Daftar status final ditetapkan Project Manager + Database Manager** dan dikunci di CHECK constraint.

### Layar (lihat DESIGN.md §5)
Login, Dasbor Mahasiswa, Pelacakan Berkas, Catatan Revisi, Pengesahan PDF (PIN 6 digit), Antrean Dokumen + Bulk Sign, Audit Trail Hash, Verifikasi Publik (unggah / kode, hasil sah / tidak sah). Menu **Dokumen** dan **Master TTD & PIN** belum didesain.

### Identitas dokumen
`DOC-2026-00842` (dokumen), `REV-8801` (revisi), `LOG-99412` (log audit). Format ID dikunci Database Manager; ID tidak boleh dapat ditebak untuk membuka akses.

## 3. Sumber Kebenaran & Konflik

Baca sebelum bekerja: bagian 2 dokumen ini, bagian role sendiri, `DESIGN.md` bila menyentuh UI, dan model EAP bila menyentuh kriptografi, use case, atau alur finalisasi.

Urutan keputusan bila konflik:
1. Product scope → Project Manager (bagian 2 dokumen ini).
2. Security → Security Auditor (bagian 6).
3. Alur kriptografi & finalisasi → model EAP (bagian 2 dan 6).
4. Skema data → Database Manager.
5. Tampilan → `DESIGN.md` (Figma), kecuali "Aturan yang Menimpa Figma" di DESIGN.md §8.
6. Implementasi harus tetap PHP Native + PostgreSQL.

Frame Figma `Planning produk e-TTD — Rencana MVP` memuat rencana produk **berbeda** (UMKM, penerima tanpa akun, OTP email, teal). Jangan dipakai sebagai requirement sampai PM memutuskan mana yang berlaku.

## 4. Role Agent

### Project Manager
Prioritas, scope, acceptance criteria, dependency, Definition of Done. Menjaga bagian 2 tetap akurat dan menandai keputusan terbuka.

### Database Manager
- Skema PostgreSQL, constraint, index, migration SQL yang dapat diulang, transaksi, integritas.
- Tabel inti (usulan): users, user_positions (jabatan, masa mulai dan berakhir), documents, document_versions, signing_steps (urutan tahap per dokumen, memuat `required_role`, `required_position`, dan penandatangan yang ditugaskan), signatures, revision_notes, verification_codes, audit_logs, user_pins (hash), **document_page_hashes**.
- `users.role` memakai CHECK constraint / enum: `super_admin`, `admin_prodi`, `admin_jurusan` (kompatibilitas warisan setara `super_admin`), `dosen`, `mahasiswa_berpangkat`, `mahasiswa`. `user_positions` menyimpan jabatan (Ketua Himpunan, Ketua KSM, Koordinator Prodi, dst.) dengan `valid_from` / `valid_until`; status Mahasiswa Berpangkat diturunkan dari jabatan aktif, bukan dari flag manual yang bisa basi. Perubahan role, jabatan, dan status aktif/`Deactive` akun dicatat di audit log.
- `document_versions` menyimpan: `document_hash` (kepala chain, hex SHA-256), `page_count`, path `.enc`, `encrypted_key` (kunci AES terbungkus), `iv`, `auth_tag`. Tidak ada kolom kunci AES plaintext.
- `document_page_hashes`: `document_version_id`, `page_no`, `page_hash`, `chain_hash`; unik pada (`document_version_id`, `page_no`); append-only.
- Status & tahap memakai CHECK constraint / enum; timestamp `timestamptz`; FK dengan perilaku eksplisit.
- `audit_logs`: append-only (tanpa UPDATE/DELETE dari aplikasi). Hash-chain antar-log (`prev_hash`, `chain_hash`) bersifat **opsional**, diputuskan PM, dan terpisah dari hash chain dokumen.

### Backend Developer
- Auth dan otorisasi per role **dan** per dokumen lewat satu role guard + satu document authorization helper: hanya penandatangan tahap aktif yang boleh menandatangani; Mahasiswa dan Mahasiswa Berpangkat hanya dokumennya sendiri; Dosen hanya dokumen yang ditugaskan; Admin Jurusan metadata dan audit saja; Guest hanya verifikasi publik.
- Hak Mahasiswa Berpangkat diperiksa dari jabatan aktif di `user_positions` pada saat aksi (bukan saat login), sehingga jabatan yang berakhir langsung mencabut hak menandatangani.
- Role dan jabatan tidak pernah dibaca dari input klien (form, JSON, cookie, URL); selalu dari database di sisi server.
- Workflow tahap berjenjang; transisi status di dalam transaksi; submit tanda tangan idempoten (klik ganda tidak menggandakan).
- Implementasi **Pemrosesan Kriptografi & Finalisasi** sesuai bagian 2 sebagai satu service (`ProsesKriptografi`) yang memanggil helper hash (`HashMachine`) dan helper enkripsi (`EncryptMachine`).
- Hash chain per halaman dan `documentHash` sesuai bagian 6.
- Enkripsi AES-256-GCM dan penyimpanan `.enc` sesuai bagian 6.
- Verifikasi publik: unggah → hitung ulang chain → cocokkan `documentHash`; kode → lookup.
- PIN penandatangan: simpan dengan `password_hash`, bandingkan dengan `password_verify`, batasi percobaan.
- Validasi sisi server untuk semua input dan upload.

### Frontend Developer
- Implementasi `DESIGN.md`: partial/komponen reusable, responsif desktop + mobile, state form, canvas tanda tangan, viewer PDF, PIN input.
- Semua state: kosong, loading, error, sukses, nihil hasil.
- Tidak mengandalkan validasi JS saja; tidak menaruh data sensitif di DOM/URL/localStorage.

### Security Auditor
Mengaudit auth, otorisasi (IDOR, eskalasi role/jabatan), session, upload, SQL injection, XSS, CSRF, kriptografi, integritas dokumen, rate limit PIN/login/verifikasi publik. Secara khusus memeriksa:
- hash chain per halaman (urutan, domain separation, kasus 1 halaman, deteksi halaman yang diubah)
- penggunaan AES-256-GCM (IV unik, tag diverifikasi saat dekripsi, tidak ada mode tanpa autentikasi)
- penyimpanan kunci AES (hanya terbungkus, master key di luar storage)
- atomisitas finalisasi (hash, status, `.enc`, dan log audit konsisten)

Temuan critical/high memblokir rilis.

### QA Tester
Menguji alur berjenjang end-to-end, revisi v1→v2, penolakan, bulk sign, verifikasi sah dan tidak sah (file diubah, kode salah), otorisasi lintas role, negative case, responsif, regresi. Tambahan untuk finalisasi:
- dokumen 1 halaman dan banyak halaman
- ubah satu halaman, urutan halaman ditukar, halaman ditambah atau dihapus → verifikasi harus `Tidak sah`
- `.enc` dimodifikasi → dekripsi harus gagal
- kegagalan di tengah finalisasi → status tidak berubah

Tambahan lintas role:
- Mahasiswa mencoba membuka dokumen mahasiswa lain, menandatangani, atau mengakses halaman Admin → ditolak
- Mahasiswa Berpangkat dengan jabatan kedaluwarsa menandatangani → ditolak
- Mahasiswa Berpangkat menandatangani dokumen yang ia ajukan sendiri → ditolak
- Dosen menandatangani di luar tahap aktif atau dokumen yang tidak ditugaskan → ditolak
- Admin Jurusan mencoba menandatangani, mengunduh isi dokumen, atau mengubah audit log → ditolak
- Pengguna mengubah parameter role atau user id di request (IDOR, eskalasi) → diabaikan atau ditolak
- Perubahan role/jabatan oleh Admin Jurusan tercatat di audit log dan berlaku pada sesi yang sedang berjalan

## 5. Reuse-First

Sebelum menulis kode baru, cek yang sudah ada. Jangan salin markup/logika yang sama ke banyak file.

- **Frontend**: komponen di DESIGN.md §6 (satu `status-badge`, satu `page-header`, satu `document-table`, dll.).
- **Backend**: auth guard, role guard, CSRF helper, validator, file upload validator, redirect/response helper, document authorization, **hash helper (page hash, chain, document hash; dipakai finalisasi dan verifikasi publik)**, **encryption helper (AES-256-GCM, key wrapping)**, audit logger, transaction wrapper.
- **Database**: naming convention, timestamp, status check constraint, index umum, FK behavior, SQL script repeatable.
- **Security**: satu kontrol = satu helper/middleware; tidak ada versi berbeda per halaman. Rumus chain hanya ada di satu hash helper; finalisasi dan verifikasi memakai fungsi yang sama.

Struktur folder minimal (usulan; sesuaikan repo yang ada, jangan buat folder baru tanpa alasan):
```
public/        # satu-satunya yang bisa diakses web (index.php, assets)
app/           # helpers, services, controllers
views/         # layouts, partials (komponen reusable), pages
database/      # schema.sql, migrations/
storage/       # di luar webroot: berkas .enc, dll.
```

## 6. Security Baseline (berlaku semua role)

- Prepared statement PDO untuk semua query; `PDO::ATTR_EMULATE_PREPARES = false`.
- Password dan PIN: hash (`password_hash`), tidak pernah plaintext/log.
- Session: `session_regenerate_id` saat login, cookie `HttpOnly`, `Secure`, `SameSite`; timeout.
- CSRF token di setiap form/aksi mengubah data; escape output (`htmlspecialchars`) di semua view.
- Upload: validasi ekstensi + MIME + struktur PDF di server, batas ukuran (Figma: maks 10 MB untuk unggah revisi), nama file acak, simpan di luar webroot.
- Otorisasi diperiksa di server pada setiap akses dokumen, unduhan, audit, dan aksi tanda tangan.
- Verifikasi publik: rate limit, pesan error generik, tidak membocorkan metadata dokumen yang tidak sah.
- Error ke user aman: tanpa stack trace, kredensial DB, kunci, atau path sensitif.
- Gambar tanda tangan bukan bukti integritas; **hash kriptografis** yang menentukan keaslian.

### 6.1 Hash chain dokumen (antar halaman, sesuai EAP)

Dihitung atas **PDF final** (setelah tanda tangan terakhir), **sebelum** enkripsi.

- `H1 = SHA256("TANDAKU-PAGE-v1" || halaman_1)`
- `Hi = SHA256("TANDAKU-PAGE-v1" || H(i-1) || halaman_i)`, untuk `i = 2..n`
- `documentHash = Hn` (kepala chain)
- Dokumen 1 halaman: `documentHash = H1`.
- Prefix domain `TANDAKU-PAGE-v1` dan panjang tetap `H(i-1)` (32 byte) dipakai agar tidak ambigu; versi prefix disimpan agar rumus bisa berevolusi.
- Setiap `page_hash` dan `chain_hash` disimpan di `document_page_hashes`; `documentHash` disimpan di `document_versions`.
- Representasi "halaman" harus deterministik (cara memisahkan halaman ditetapkan Backend + Security, lihat Keputusan Terbuka #6) dan dipakai identik oleh finalisasi dan verifikasi.
- Perbandingan hash memakai `hash_equals`.
- Verifikasi publik: hitung ulang chain dari PDF yang diunggah, bandingkan `documentHash`. Bila berbeda, hasil ke publik hanya `Tidak sah / tidak ditemukan`; lokasi halaman yang berubah hanya untuk Admin / audit internal.
- Chain mendeteksi perubahan isi, penukaran urutan, serta penambahan atau penghapusan halaman.

### 6.2 Enkripsi dokumen at-rest

- AES-256-GCM via OpenSSL, IV acak 12 byte unik per berkas, `auth_tag` disimpan, dan dekripsi **wajib** gagal bila tag tidak cocok.
- Kunci AES dibuat per berkas (`random_bytes(32)`), lalu **dibungkus** dengan master key dari env/secret di luar storage dan di luar database. Yang disimpan di database hanya kunci terbungkus.
- Kunci AES plaintext dan master key tidak pernah disimpan bersama dokumen, tidak masuk log, tidak masuk repo.
- Hash dihitung dari plaintext (6.1), lalu berkas dienkripsi dan disimpan sebagai `.enc` dengan nama acak di `storage/`.
- Dekripsi hanya setelah otorisasi dokumen lolos, dan plaintext tidak ditulis ke disk permanen.

### 6.3 Audit log

- Append-only, ditulis lewat satu audit logger. Finalisasi mencatat satu entri `LOG-…` per dokumen/versi.
- Rantai antar-log (opsional, bagian 4) tidak menggantikan hash chain dokumen.

### 6.4 Otorisasi role dan jabatan

- Satu role guard dan satu document authorization helper; tidak ada pengecekan role ad hoc per halaman.
- Default deny: aksi tanpa aturan eksplisit ditolak.
- Hanya `Super Admin` (atau `Admin Prodi` terbatas pada Mahasiswa & Dosen di `prodi` miliknya) yang dapat mengubah role, jabatan, atau status aktif/`Deactive` akun, dan setiap perubahan dicatat di audit log dengan pelaku, target, nilai lama, dan nilai baru.
- Pemisahan tugas: `Super Admin` maupun `Admin Prodi` (serta role warisan `admin_jurusan`) tidak dapat menandatangani, tidak dapat mengubah atau menghapus audit log, dan tidak dapat mendekripsi dokumen yang tidak ditugaskan kepadanya. `Admin Prodi` tidak dapat mengelola akun Admin maupun mengakses/mengubah data `prodi` lain. Tidak ada pengguna yang dapat mengubah role, jabatan, atau status aktifnya sendiri.
- Penandatangan tahap diverifikasi ulang di server saat submit (role + jabatan berlaku + tahap aktif + PIN), tidak cukup dengan tombol di UI.
- Sesi pengguna yang rolenya atau jabatannya diubah harus memuat ulang haknya (invalidasi sesi atau cek ke database tiap aksi sensitif).
- Mahasiswa Berpangkat tidak boleh menandatangani dokumen yang ia ajukan sendiri.

## 7. Definition of Done

Fitur selesai jika:
- sesuai requirement, DESIGN.md, dan model EAP bila menyentuh alur kriptografi
- otorisasi per role/dokumen diperiksa
- validasi server tersedia
- query prepared statement
- tidak menduplikasi komponen/helper
- error handling aman
- state UI lengkap (kosong/loading/error/sukses)
- lulus QA (positif + negatif) dan tidak merusak regresi utama
- temuan security critical/high sudah ditangani

## 8. Workflow

Project Manager → Database Manager → Backend Developer → Frontend Developer → Security Auditor → QA Tester.

Fitur UI-heavy: Frontend dan Backend boleh paralel setelah kontrak data (field, status, endpoint) disepakati dan ditulis di deskripsi tugas.

## 9. Guardrails

- Tanpa framework backend; tidak mengganti PostgreSQL tanpa keputusan eksplisit.
- Tidak menganggap gambar tanda tangan sebagai bukti integritas.
- Tidak menyimpan password/PIN plaintext; tidak menyimpan kunci enkripsi bersama dokumen terenkripsi.
- Tidak membuat public blockchain. Hash chain di Tandaku adalah **hash chain antar halaman dokumen** (6.1), fitur internal untuk integritas dokumen. Hash-chain audit log (layar Audit Trail Hash di Figma) bersifat opsional dan terpisah.
- Tidak membuat dua implementasi rumus hash chain; satu helper dipakai finalisasi dan verifikasi.
- Tidak memakai mode enkripsi tanpa autentikasi (mis. ECB, CBC tanpa MAC).
- Tidak mengambil role atau jabatan dari input klien; tidak menyediakan jalur bagi pengguna untuk menaikkan role sendiri.
- Tidak menampilkan stack trace, kredensial, kunci, atau path sensitif.
- Tidak mengandalkan validasi JavaScript saja.
- Tidak menyalin teks placeholder Figma (`Lorem ipsum`, nama contoh) ke kode produksi.

## 10. Keputusan Terbuka (PM)

1. Daftar status final dan format ID (`DOC-`, `REV-`, `LOG-`).
2. Apakah rantai tanda tangan selalu 3 tahap (Dosen Pembimbing → Koordinator Prodi → Kajur) sebagai jabatan Dosen, atau dapat dikonfigurasi per jenis dokumen oleh Admin Jurusan.
3. Cakupan layar **Dokumen**, **Master TTD & PIN**, dan layar Admin yang belum ada di Figma.
4. Opacity watermark footer kiri-bawah (posisi sudah ditetapkan di DESIGN.md §9; belum ada di Figma).
5. Peran frame `Planning produk e-TTD` — arsipkan atau gabungkan.
6. Cara memisahkan dan menormalkan halaman PDF untuk hash chain (library seperti qpdf/FPDI, atau alternatif chain atas potongan byte tetap).
7. Hash-chain audit log: dipertahankan (opsional) atau dihapus.
8. Perbaikan di EAP: cabang `Halaman < 1` pada Activity Diagram sebaiknya `Halaman ≤ 1` atau `else`; tambahkan penyimpanan kunci AES terbungkus ke Activity/Sequence Diagram.
9. Jenis dokumen apa yang melibatkan Mahasiswa Berpangkat sebagai penandatangan, di tahap keberapa, dan apakah ia juga bisa menjadi pengaju untuk dokumen yang sama (usulan: tidak boleh menandatangani dokumennya sendiri).
10. Batas akses Admin Jurusan: metadata + audit saja (usulan), atau perlu akses ke isi dokumen tertentu; dan siapa yang mereset PIN penandatangan.
11. Daftar jabatan yang menghasilkan status Mahasiswa Berpangkat (Ketua Himpunan, Ketua KSM, lainnya) dan siapa yang memverifikasi masa jabatannya.
12. Perbarui EAP: use case dan aktor Mahasiswa Berpangkat dan Admin Jurusan, serta pisahkan aktor "Dosen" dan "Mahasiswa" sesuai role di atas.