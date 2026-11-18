-- Akun seed pengguna (password: password123)
INSERT INTO users (name, email, password_hash, role) VALUES
('Admin Jurusan TIK', 'admin@stu.pnj.ac.id', '$2y$10$GYQHlkrGN0SGyEVfgJ.eNeK7vcU9vGrH2K.aqG6TQl3gCDMbKEuLi', 'admin_jurusan'),
('Dr. Bambang Sutrisno, M.T.', 'dosen@stu.pnj.ac.id', '$2y$10$GYQHlkrGN0SGyEVfgJ.eNeK7vcU9vGrH2K.aqG6TQl3gCDMbKEuLi', 'dosen'),
('Ahmad Fauzi (Ketua Himpunan)', 'kahim@stu.pnj.ac.id', '$2y$10$GYQHlkrGN0SGyEVfgJ.eNeK7vcU9vGrH2K.aqG6TQl3gCDMbKEuLi', 'mahasiswa_berpangkat'),
('Dewi Lestari', 'mahasiswa@stu.pnj.ac.id', '$2y$10$GYQHlkrGN0SGyEVfgJ.eNeK7vcU9vGrH2K.aqG6TQl3gCDMbKEuLi', 'mahasiswa'),
('Iwan Sonjaya, S.T., M.T.', 'iwan.sonjaya@stu.pnj.ac.id', '$2y$10$GYQHlkrGN0SGyEVfgJ.eNeK7vcU9vGrH2K.aqG6TQl3gCDMbKEuLi', 'dosen'),
('Budi Santoso, S.T., M.Kom.', 'budi.santoso@stu.pnj.ac.id', '$2y$10$GYQHlkrGN0SGyEVfgJ.eNeK7vcU9vGrH2K.aqG6TQl3gCDMbKEuLi', 'dosen'),
('Dr. Eng. Rusmadi, S.T., M.T.', 'rusmadi@stu.pnj.ac.id', '$2y$10$GYQHlkrGN0SGyEVfgJ.eNeK7vcU9vGrH2K.aqG6TQl3gCDMbKEuLi', 'dosen')
ON CONFLICT (email) DO NOTHING;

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
