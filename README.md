# Tandaku — Konfigurasi Database PostgreSQL (Barebones)

Proyek awal **Tandaku** (Tanda Tangan Digital Jurusan TIK PNJ) versi kosongan yang berfokus pada **konfigurasi & koneksi database PostgreSQL**.

---

## 📁 Struktur File Saat Ini

```text
Tandaku/
├── app/
│   └── Database.php       # Class koneksi PDO PostgreSQL (Namespace App\Database)
├── database/
│   ├── schema.sql         # Skema tabel database PostgreSQL
│   └── seed.sql           # Data uji coba akun & role
├── public/
│   ├── index.php          # Halaman tes status koneksi database
│   └── .htaccess
├── .env                   # Pengaturan kredensial database lokal
├── .env.example
├── composer.json          # Konfigurasi PSR-4 Autoload ("App\\": "app/")
└── assets/                # Logo & aset asli Tandaku
```

---

## ⚙️ Cara Mengatur Database

1. Buka file [`.env`](.env) dan sesuaikan kredensial PostgreSQL Anda:
   ```ini
   DB_HOST=127.0.0.1
   DB_PORT=5432
   DB_NAME=tandaku_db
   DB_USER=postgres
   DB_PASS=postgres
   ```

2. Jalankan server lokal:
   ```bash
   composer serve
   # ATAU:
   php -S localhost:8000 -t public
   ```

3. Buka browser di **`http://localhost:8000`** untuk melihat status koneksi database.
