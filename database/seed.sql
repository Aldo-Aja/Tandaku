-- Akun seed pengguna (password: password123)
INSERT INTO users (name, email, password_hash, role) VALUES
('Super Admin Jurusan TIK', 'admin@stu.pnj.ac.id', '$2y$10$GYQHlkrGN0SGyEVfgJ.eNeK7vcU9vGrH2K.aqG6TQl3gCDMbKEuLi', 'super_admin'),
('Admin Prodi Teknik Informatika', 'admin.prodi@stu.pnj.ac.id', '$2y$10$GYQHlkrGN0SGyEVfgJ.eNeK7vcU9vGrH2K.aqG6TQl3gCDMbKEuLi', 'admin_prodi'),
('Dr. Bambang Sutrisno, M.T.', 'dosen@stu.pnj.ac.id', '$2y$10$GYQHlkrGN0SGyEVfgJ.eNeK7vcU9vGrH2K.aqG6TQl3gCDMbKEuLi', 'dosen'),
('Ahmad Fauzi (Ketua Himpunan)', 'kahim@stu.pnj.ac.id', '$2y$10$GYQHlkrGN0SGyEVfgJ.eNeK7vcU9vGrH2K.aqG6TQl3gCDMbKEuLi', 'mahasiswa_berpangkat'),
('Dewi Lestari', 'mahasiswa@stu.pnj.ac.id', '$2y$10$GYQHlkrGN0SGyEVfgJ.eNeK7vcU9vGrH2K.aqG6TQl3gCDMbKEuLi', 'mahasiswa'),
('Iwan Sonjaya, S.T., M.T.', 'iwan.sonjaya@stu.pnj.ac.id', '$2y$10$GYQHlkrGN0SGyEVfgJ.eNeK7vcU9vGrH2K.aqG6TQl3gCDMbKEuLi', 'dosen'),
('Budi Santoso, S.T., M.Kom.', 'budi.santoso@stu.pnj.ac.id', '$2y$10$GYQHlkrGN0SGyEVfgJ.eNeK7vcU9vGrH2K.aqG6TQl3gCDMbKEuLi', 'dosen'),
('Dr. Eng. Rusmadi, S.T., M.T.', 'rusmadi@stu.pnj.ac.id', '$2y$10$GYQHlkrGN0SGyEVfgJ.eNeK7vcU9vGrH2K.aqG6TQl3gCDMbKEuLi', 'dosen')
ON CONFLICT (email) DO NOTHING;

-- Pastikan migrasi idempoten bagi DB yang sudah memiliki role lama admin_jurusan
UPDATE users
SET role = 'super_admin',
    name = CASE WHEN name = 'Admin Jurusan TIK' THEN 'Super Admin Jurusan TIK' ELSE name END
WHERE email = 'admin@stu.pnj.ac.id' AND role = 'admin_jurusan';

-- Jabatan aktif pengguna
INSERT INTO user_positions (user_id, position_name, valid_from, valid_until)
SELECT id, 'Ketua Himpunan Mahasiswa TIK', '2026-01-01', '2026-12-31'
FROM users WHERE email = 'kahim@stu.pnj.ac.id'
ON CONFLICT DO NOTHING;

INSERT INTO user_positions (user_id, position_name, valid_from, valid_until)
SELECT id, 'Dosen Pembimbing / Koordinator Prodi', '2025-01-01', '2027-12-31'
FROM users WHERE email = 'dosen@stu.pnj.ac.id'
ON CONFLICT DO NOTHING;

INSERT INTO user_positions (user_id, position_name, valid_from, valid_until)
SELECT id, 'Dosen Pengampu', '2025-01-01', '2027-12-31'
FROM users WHERE email = 'iwan.sonjaya@stu.pnj.ac.id'
ON CONFLICT DO NOTHING;

INSERT INTO user_positions (user_id, position_name, valid_from, valid_until)
SELECT id, 'Koordinator Prodi Teknik Informatika', '2025-01-01', '2027-12-31'
FROM users WHERE email = 'budi.santoso@stu.pnj.ac.id'
ON CONFLICT DO NOTHING;

INSERT INTO user_positions (user_id, position_name, valid_from, valid_until)
SELECT id, 'Ketua Jurusan TIK', '2025-01-01', '2027-12-31'
FROM users WHERE email = 'rusmadi@stu.pnj.ac.id'
ON CONFLICT DO NOTHING;

-- PIN otorisasi pengujian (PIN 6-digit: 123456) tanpa dummy TTD dan tanpa dummy dokumen
INSERT INTO user_pins (user_id, pin_hash)
SELECT id, '$2y$10$R9y0lja8MbAYB/1HoHQqx.C.LK6gemB5kfEpmoPVUsQYedfm7Vy9C'
FROM users
WHERE email IN (
    'dosen@stu.pnj.ac.id',
    'kahim@stu.pnj.ac.id',
    'mahasiswa@stu.pnj.ac.id',
    'iwan.sonjaya@stu.pnj.ac.id',
    'budi.santoso@stu.pnj.ac.id',
    'rusmadi@stu.pnj.ac.id'
)
ON CONFLICT (user_id) DO NOTHING;

-- Lengkapi profil akademik (NIM/NIP, prodi, kelas, tanggal_masuk, status) secara idempoten
UPDATE users SET nim_nip = '2207411028', prodi = 'Teknik Informatika', kelas = 'TI-3A', tanggal_masuk = COALESCE(tanggal_masuk, '2025-08-18'), status = 'active'
WHERE email = 'mahasiswa@stu.pnj.ac.id' AND prodi IS NULL;

UPDATE users SET nim_nip = '2207411015', prodi = 'Teknik Informatika', kelas = 'TI-5B', tanggal_masuk = COALESCE(tanggal_masuk, '2024-08-18'), status = 'active'
WHERE email = 'kahim@stu.pnj.ac.id' AND prodi IS NULL;

UPDATE users SET tanggal_masuk = '2025-08-18'
WHERE email = 'mahasiswa@stu.pnj.ac.id' AND tanggal_masuk IS NULL;

UPDATE users SET tanggal_masuk = '2024-08-18'
WHERE email = 'kahim@stu.pnj.ac.id' AND tanggal_masuk IS NULL;

UPDATE users SET nim_nip = '197805122003121002', prodi = 'Teknik Informatika', kelas = NULL, status = 'active'
WHERE email = 'dosen@stu.pnj.ac.id' AND prodi IS NULL;

UPDATE users SET nim_nip = '198103192006041001', prodi = 'Teknik Multimedia dan Jaringan', kelas = NULL, status = 'active'
WHERE email = 'iwan.sonjaya@stu.pnj.ac.id' AND prodi IS NULL;

UPDATE users SET nim_nip = '198309142008121003', prodi = 'Teknik Informatika', kelas = NULL, status = 'active'
WHERE email = 'budi.santoso@stu.pnj.ac.id' AND prodi IS NULL;

UPDATE users SET nim_nip = '197511082001121001', prodi = 'Teknik Informatika', kelas = NULL, status = 'active'
WHERE email = 'rusmadi@stu.pnj.ac.id' AND prodi IS NULL;

UPDATE users SET nim_nip = '199002102015041001', prodi = 'Jurusan TIK', kelas = NULL, status = 'active'
WHERE email = 'admin@stu.pnj.ac.id' AND prodi IS NULL;

UPDATE users SET nim_nip = '198804152014041002', prodi = 'Teknik Informatika', kelas = NULL, status = 'active'
WHERE email = 'admin.prodi@stu.pnj.ac.id' AND prodi IS NULL;

-- Matriks hak akses peran bawaan (9 tugas)
INSERT INTO role_permissions (task_key, task_label, sort_order, allow_mahasiswa, allow_dosen, allow_admin, allow_admin_prodi) VALUES
('ajukan_dokumen', 'Ajukan Dokumen Baru', 1, TRUE, TRUE, FALSE, FALSE),
('lihat_status', 'Lihat Status Pengajuan', 2, TRUE, TRUE, TRUE, TRUE),
('ttd_dokumen', 'Tanda Tangani Dokumen', 3, FALSE, TRUE, FALSE, FALSE),
('catatan_revisi', 'Beri Catatan Revisi', 4, FALSE, TRUE, FALSE, FALSE),
('pengesahan_final', 'Pengesahan Final PDF', 5, FALSE, TRUE, FALSE, FALSE),
('bulk_sign', 'Bulk Sign Dokumen', 6, FALSE, TRUE, FALSE, FALSE),
('akses_audit', 'Akses Audit Trail Hash', 7, FALSE, FALSE, TRUE, TRUE),
('kelola_peran', 'Kelola Pengguna & Peran', 8, FALSE, FALSE, TRUE, TRUE),
('master_ttd_pin', 'Atur Master TTD & PIN', 9, TRUE, TRUE, FALSE, FALSE)
ON CONFLICT (task_key) DO NOTHING;

UPDATE role_permissions
SET allow_admin_prodi = TRUE
WHERE task_key IN ('lihat_status', 'akses_audit', 'kelola_peran')
  AND allow_admin_prodi = FALSE;

-- Notifikasi sistem awal yang idempoten (tanpa membuat dokumen dummy)
INSERT INTO notifications (user_id, document_id, rev_code, type, title, message, target_url, is_read, created_at)
SELECT u.id, NULL, NULL, 'info',
       'Selamat Datang di Portal Tandaku Jurusan TIK PNJ',
       'Akun Anda telah aktif. Pastikan informasi nama lengkap dan program studi pada Pengaturan Profil sudah sesuai sebelum mengajukan dokumen.',
       '/profil', FALSE, CURRENT_TIMESTAMP - INTERVAL '2 hours'
FROM users u
WHERE u.email IN ('mahasiswa@stu.pnj.ac.id', 'kahim@stu.pnj.ac.id', 'dosen@stu.pnj.ac.id')
  AND NOT EXISTS (
      SELECT 1 FROM notifications n
      WHERE n.user_id = u.id
        AND n.title = 'Selamat Datang di Portal Tandaku Jurusan TIK PNJ'
  );

INSERT INTO notifications (user_id, document_id, rev_code, type, title, message, target_url, is_read, created_at)
SELECT u.id, NULL, NULL, 'security',
       'Pembaruan Keamanan Akun & Enkripsi AES-256-GCM',
       'Seluruh dokumen yang telah disahkan otomatis diamankan dengan rantai hash SHA-256 antar-halaman dan enkripsi AES-256-GCM.',
       '/verifikasi', TRUE, CURRENT_TIMESTAMP - INTERVAL '1 day'
FROM users u
WHERE u.email IN ('mahasiswa@stu.pnj.ac.id', 'kahim@stu.pnj.ac.id', 'dosen@stu.pnj.ac.id')
  AND NOT EXISTS (
      SELECT 1 FROM notifications n
      WHERE n.user_id = u.id
        AND n.title = 'Pembaruan Keamanan Akun & Enkripsi AES-256-GCM'
  );

INSERT INTO notifications (user_id, document_id, rev_code, type, title, message, target_url, is_read, created_at)
SELECT u.id, NULL, NULL, 'info',
       'Selamat Datang di Panel Administrator Tandaku Jurusan TIK PNJ',
       'Anda dapat mengelola peran pengguna, memantau antrean dokumen berjenjang, dan memeriksa integritas log audit SHA-256.',
       '/peran', FALSE, CURRENT_TIMESTAMP - INTERVAL '2 hours'
FROM users u
WHERE u.email = 'admin@stu.pnj.ac.id'
  AND NOT EXISTS (
      SELECT 1 FROM notifications n
      WHERE n.user_id = u.id
        AND n.title = 'Selamat Datang di Panel Administrator Tandaku Jurusan TIK PNJ'
  );

INSERT INTO notifications (user_id, document_id, rev_code, type, title, message, target_url, is_read, created_at)
SELECT u.id, NULL, NULL, 'security',
       'Integritas Rantai Hash Audit Log Aktif & Terlindungi',
       'Seluruh perubahan peran, jabatan aktif, dan finalisasi kriptografis tercatat secara append-only pada Audit Trail Hash.',
       '/audit-trail', TRUE, CURRENT_TIMESTAMP - INTERVAL '1 day'
FROM users u
WHERE u.email = 'admin@stu.pnj.ac.id'
  AND NOT EXISTS (
      SELECT 1 FROM notifications n
      WHERE n.user_id = u.id
        AND n.title = 'Integritas Rantai Hash Audit Log Aktif & Terlindungi'
  );
