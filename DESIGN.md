# DESIGN.md — Tandaku (Project Tandatangan Natif)

> Sumber visual: file Figma `Uy0eDEkRRsxGu6VCFMp1dn`, page 1 (frame layar bernama Login, Dashboard, Pelacakan Berkas, Catatan Revisi, Pengesahan PDF, Audit trail hash, Antrean/Bulk Sign, Verifikasi Upload/Code).
> Jika Figma dan dokumen ini berbeda, **Figma menang untuk tampilan**, kecuali poin di bagian "Aturan yang menimpa Figma" (aksesibilitas & keamanan).
> Frame `Planning produk e-TTD — Rencana MVP` dan frame `sampah` **bukan** acuan UI.

## 1. Arah Desain

Akademik-profesional, bersih, tenang, document-first. Aplikasi bernama **Tandaku** (logo bulu/pena + wordmark), dipakai di lingkungan Jurusan TIK PNJ.

Prinsip:
- hierarki jelas: judul halaman → status → aksi utama
- satu aksi dominan per area
- status dokumen mudah dibedakan (teks + ikon, bukan warna saja)
- komponen dipakai ulang; layout sama di semua halaman internal
- identitas dokumen (ID, hash, kode) selalu monospace

## 2. Tipografi

| Peran | Font | Catatan |
|---|---|---|
| UI utama | **Plus Jakarta Sans** (Regular 400, Medium 500, SemiBold 600, Bold 700) | satu-satunya font teks; keputusan proyek, menggantikan Inter yang dipakai di Figma |
| ID & kode | **JetBrains Mono** (Regular/Bold) | `DOC-2026-00842`, `REV-8801`, `LOG-99412`, hash SHA-256, kode verifikasi, "JURUSAN TIK\|PNJ" |

Fallback: `"Plus Jakarta Sans", "Jakarta Sans", system-ui, -apple-system, "Segoe UI", Arial, sans-serif` dan `"JetBrains Mono", ui-monospace, Menlo, Consolas, monospace`.

Catatan font: Figma saat ini masih memakai Inter. **Implementasi memakai Plus Jakarta Sans**; Figma perlu disamakan. Plus Jakarta Sans sedikit lebih lebar dari Inter, jadi cek ulang lebar kolom tabel, tombol, dan label uppercase agar tidak terpotong.

Skala (ukuran diambil dari Figma, dibulatkan):

| Elemen | Ukuran / berat |
|---|---|
| Judul halaman | 24–28px / 700 |
| Angka metrik | 26px / 700 |
| Judul kartu | 15–17.5px / 700 |
| Body & isi tabel | 13–13.5px / 400–500 |
| Meta kecil (ID, ukuran, tanggal) | 12px / 400, mono untuk ID |
| Eyebrow / kepala kolom tabel | 10.5–11.5px / 700, UPPERCASE, letter-spacing +0.04em |
| Tombol | 13–14px / 700 |

Aturan: teks yang harus dibaca (isi, pesan error, instruksi) minimal **12px**. Ukuran 10–11px hanya untuk label uppercase singkat.

## 3. Warna

Brand utama: **indigo/violet**. Dusty Grape (`#5B507A`) dan Powder Blue (`#9EADC8`) dari versi sebelumnya **dihapus**.

### Token

```css
:root {
  --font-sans: "Plus Jakarta Sans", "Jakarta Sans", system-ui, -apple-system, "Segoe UI", Arial, sans-serif;
  --font-mono: "JetBrains Mono", ui-monospace, Menlo, Consolas, monospace;

  /* Brand */
  --color-primary:        #5E4AE3; /* nav aktif, outline tile aksi, fokus, ikon aksi */
  --color-primary-strong: #4F39F6; /* tombol terisi (CTA), hover, bayangan tombol */
  --color-primary-soft:   #F5F3FF; /* latar highlight / info panel */
  --color-primary-border: #C7D2FE;
  --color-primary-text:   #4338CA; /* teks di atas primary-soft */

  /* Surface */
  --color-bg-app:     #F8FAFC;
  --color-surface:    #FFFFFF;
  --color-surface-alt:#FAFBFD;     /* header tabel, strip metrik */
  --color-border:     #E2E8F0;
  --color-border-strong: #CBD5E1;  /* input, tombol sekunder */

  /* Teks */
  --color-text:        #0F172A;
  --color-text-body:   #334155;
  --color-text-muted:  #64748B;
  --color-text-faint:  #94A3B8;    /* placeholder/ikon nonaktif SAJA, bukan teks bermakna */

  /* Status */
  --color-success:      #14A35C;   /* solid: ikon, banner sah */
  --color-success-text: #166534;
  --color-warning-bg:   #FFFBEB;
  --color-warning-border:#FCD34D;
  --color-warning-text: #92400E;
  --color-danger:       #DE3350;   /* solid: banner tidak sah */
  --color-danger-text:  #991B1B;

  /* Bentuk */
  --radius-xs: 5px;   /* badge kecil, kotak ikon */
  --radius-sm: 8px;
  --radius-md: 10px;  /* input, tombol */
  --radius-lg: 12px;  /* kartu, panel konten */
  --radius-xl: 24px;  /* panel login / portal verifikasi */

  --shadow-card:   0 6px 16px rgba(15, 23, 42, 0.04);
  --shadow-button: 0 2px 6px rgba(79, 57, 246, 0.20);
  --shadow-chip:   0 1px 4px rgba(100, 116, 139, 0.20);
}
```

Jangan hardcode hex di komponen. Bila Bootstrap 5 dipakai, override variabel `--bs-primary` dst. dari token ini.

### Pemetaan status

| Status | Teks (Indonesia) | Warna | Ikon |
|---|---|---|---|
| Menunggu TTD / Perlu Revisi | `MENUNGGU TTD`, `PERLU REVISI` | warning (`#FFFBEB` / `#FCD34D` / teks `#92400E`) | jam pasir / tanda seru |
| Diproses | `DIPROSES` | primary-soft + teks `#4338CA` | spinner/panah |
| Selesai disahkan / Sah / Terverifikasi / VALID | `SELESAI`, `VALID`, `Terverifikasi`, `Dokumen Sah` | success (`#166534` teks, `#14A35C` solid) | check |
| Tidak sah / Ditolak / Belum ditandatangani | `Dokumen Tidak sah / Tidak ditemukan`, `Belum Ditandatangani` | danger (`#991B1B` teks, `#DE3350` solid) | x / warning |

Tahap alur (`Diajukan → Dosen Pembimbing → Koordinator Prodi → Pengesahan Kajur`) memakai ikon centang (selesai), jam pasir (aktif/menunggu), dan lingkaran kosong (belum).

## 4. Layout

- Halaman internal: **sidebar 250px** (putih, border tipis primary-border) + **panel konten** putih berradius 12px dengan border `--color-border`, di atas `--color-bg-app`. Lebar desain 1440px.
- Topbar di panel: kolom pencarian 286×32 di kanan atas, placeholder `Cari dokumen, kode, atau hash...`.
- Sidebar: logo Tandaku di atas, item nav (ikon 15px + label 13.5px, jarak antar item ±50px), profil pengguna di bawah (avatar kotak inisial 26px `--color-primary`, nama, `JURUSAN TIK|PNJ` mono).
- Item nav aktif: teks + ikon `--color-primary`, bold.
- Halaman publik (Login, Portal Verifikasi): satu panel terpusat, radius 24px, tanpa sidebar.
- Mobile: sidebar menjadi `mobile-nav` (drawer/bottom bar). Figma baru desktop — layout mobile harus dirancang, jangan menebak-nebak lalu mengklaim "sesuai Figma".

### Pola Page Header (dipakai semua halaman internal)

1. Baris atas: tautan balik `‹ Semua pengajuan` (kecil, muted).
2. Baris ID: `DOC-2026-xxxxx` (mono) + chip status.
3. Judul 24–28px bold.
4. Subjudul 13.5px muted (pemilik | jurusan).
5. Aksi utama di kanan atas (satu tombol terisi, mis. `Ajukan Ulang`, `Tanda Tangani`, `Bulk Sign (n)`).
6. Garis pemisah 1px `--color-border`.

## 5. Daftar Layar (sumber: Figma)

| Layar Figma | Isi utama | Komponen khas |
|---|---|---|
| Login | Email kampus, kata sandi (ikon mata), `Masuk Sekarang` | panel 24px, input 56px dengan kotak ikon |
| Dashboard (Dasbor Mahasiswa) | 4 metrik (Total, Menunggu TTD, Perlu Revisi, Selesai), tile `AJUKAN` & `MEMINTA`, tabel `Semua pengajuan` | metrics strip, action tile outline primary, document-table |
| Pelacakan Berkas | Header dokumen, metrik (Diajukan pada, Durasi di tahap ini, Standar SLA prodi), timeline 4 tahap, catatan review & riwayat revisi, daftar versi dokumen | status-timeline, revision-log, document-list |
| Catatan Revisi | Tab `Perlu Revisi / Selesai / Semua`, kartu REV-xxxx, panel detail revisi & unggah ulang (v1 vs v2, upload PDF maks 10 MB, catatan mahasiswa) | tabs, revision-card, file-upload |
| Pengesahan PDF | Viewer PDF (halaman, zoom), kartu `Masukkan PIN 6-Digit` + `Konfirmasi TTD`, kartu `Tolak / Minta Revisi` | pdf-viewer, pin-input, reject-form |
| Antrean Dokumen (frame tanpa nama, perlu diberi nama) | Tab `Menunggu TTD / Diproses / Selesai`, tabel dengan checkbox, SLA `2H / 3H`, bar `n DIPILIH` + `Konfirmasi Bulk Sign` | bulk-action-bar, sla-cell |
| Audit trail hash | Metrik (Total dokumen, Rata-rata durasi, Nyangkut), bar durasi tunggu per tahap, tabel `Riwayat rantai hash SHA-256` (LOG-id, pengguna, aktivitas, `prev -> hash`, VALID) | hash-chain-table, bar-chart |
| Verifikasi Upload / Code | Portal publik, tab `Unggah Dokumen` / `Cari Kode Verifikasi`, dropzone atau input kode | verification-portal |
| Verifikasi … Bener | Banner `Status : Dokumen Sah` hijau, info dokumen, daftar penanda tangan + badge `Terverifikasi` / `Belum Ditandatangani` | verification-result, signer-list |
| Verifikasi … salah | Banner merah `Dokumen Tidak sah / Tidak ditemukan` + 3 kemungkinan penyebab | verification-result (variant danger) |

Menu sidebar (urutan Figma): Dasbor Mahasiswa, Pelacakan Berkas, Catatan Revisi, Pengesahan PDF, Verifikasi Publik, Audit Trail Hash, Dokumen, Master TTD & PIN.
Layar **Dokumen** dan **Master TTD & PIN** ada di menu tetapi **belum didesain** di Figma.

## 6. Komponen Reusable (reuse-first)

Cek komponen yang ada → beri variant → baru buat komponen baru bila struktur/perilaku berbeda.

**Navigasi**: `navbar.php` (topbar+search), `sidebar.php`, `mobile-nav.php`
**Layout**: `page-header.php`, `section-card.php`, `content-container.php`, `metrics-strip.php`
**Feedback**: `alert.php`, `status-badge.php`, `empty-state.php`, `loading-state.php`
**Form**: `form-input.php`, `form-select.php`, `form-textarea.php`, `file-upload.php`, `pin-input.php`, `validation-message.php`
**Dokumen**: `document-table.php`, `document-list.php`, `document-status.php`, `status-timeline.php`, `revision-card.php`, `signer-list.php`, `pdf-viewer.php`, `hash-chain-table.php`, `verification-portal.php`, `verification-result.php`
**Aksi**: `primary-button.php`, `secondary-button.php`, `danger-button.php`, `confirm-modal.php`, `bulk-action-bar.php`

Satu `status-badge.php` dipakai di dashboard, tabel, header, verifikasi; perbedaan lewat parameter `status`, bukan salinan markup.

## 7. Tombol

| Varian | Gaya |
|---|---|
| Primary | latar `--color-primary-strong`, teks putih, radius 10px, `--shadow-button` |
| Secondary | latar putih, border `--color-border-strong`, teks `--color-text` bold (tombol aksi di baris tabel: `Lihat`, `Unduh`, `Ajukan Ulang`) |
| Tile aksi | kotak outline 2px `--color-primary`, ikon besar + label UPPERCASE (`AJUKAN`, `MEMINTA`) |
| Danger | latar `--color-danger` / teks putih, untuk `Tolak`, hapus |

Maksimal satu Primary dominan per area. Target sentuh ≥ 44px di mobile.

## 8. Aturan yang Menimpa Figma

1. **Status tidak boleh hanya warna.** Di Figma tabel dashboard memakai teks berwarna saja; implementasi wajib menambah ikon + teks jelas.
2. **Kontras minimal WCAG AA (4.5:1 untuk teks).** `#94A3B8` di atas putih tidak lulus → pakai hanya untuk placeholder/dekorasi. Teks meta pakai `#64748B` atau lebih gelap.
3. **Teks bermakna ≥ 12px** (Figma memakai 9.5–10px di beberapa tempat).
4. Fokus keyboard terlihat (outline 2px `--color-primary`, offset 2px); semua input punya `<label>`; gunakan HTML semantik.
5. Format tanggal seragam (Figma campur `DD-MM-YYYY` dan `YYYY-MM-DD`): **tampilan `DD-MM-YYYY`**, penyimpanan/audit ISO 8601 dengan zona waktu.
6. Teks contoh Figma (`Lorem ipsum`, nama `Rasya Bau Kencur`, `LOREM`) adalah placeholder; jangan disalin ke kode. Salah ketik di Figma (`Verifikai`, `Admin Dasjborad`, `setula`) diperbaiki di implementasi.
7. Pesan error verifikasi publik tetap generik (tidak membocorkan apakah kode pernah ada).

## 9. Watermark Dokumen Final

Tidak ada di Figma; arahan dari pemilik proyek:
- bentuk: **watermark kecil di footer dokumen, pojok kiri bawah**, bukan watermark besar di tengah halaman
- posisi tetap dan konsisten di setiap halaman PDF final (margin kiri dan bawah sama di semua halaman)
- isi: Document ID dan/atau Kode Verifikasi (mis. `DOC-2026-00842 · Kode: A1B2C3D4`), font mono kecil
- tidak boleh menimpa isi dokumen, tanda tangan, atau nomor halaman; sediakan area footer kosong atau tempatkan di dalam margin
- hanya identitas visual dan petunjuk verifikasi; integritas ditentukan hash kriptografis (SHA-256)
- dibubuhkan server saat finalisasi PDF, bukan oleh klien

Belum diputuskan: opacity. Aturan lama 10% dibuat untuk watermark besar dan terlalu pudar untuk teks sekecil ini. Tetapkan nilai (usulan: abu `--color-text-muted` dengan opacity tinggi agar kode tetap terbaca dan bisa diketik di portal verifikasi) sebelum implementasi.

## 10. Aksesibilitas

- fokus terlihat, tombol & tautan dapat dibedakan
- form berlabel, error terhubung ke field
- status = teks + ikon + warna
- PIN input: bisa diisi keyboard, `inputmode="numeric"`, `autocomplete="off"`, tidak menampilkan digit setelah diketik
- viewer PDF: navigasi halaman & zoom lewat keyboard
- semantic HTML (`nav`, `main`, `table` dengan `th scope`)