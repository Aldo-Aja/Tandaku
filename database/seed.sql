-- Akun seed pengujian (password: password123)
INSERT INTO users (name, email, password_hash, role) VALUES
('Admin Jurusan TIK', 'admin@stu.pnj.ac.id', '$2y$10$GYQHlkrGN0SGyEVfgJ.eNeK7vcU9vGrH2K.aqG6TQl3gCDMbKEuLi', 'admin_jurusan'),
('Dr. Bambang Sutrisno, M.T.', 'dosen@stu.pnj.ac.id', '$2y$10$GYQHlkrGN0SGyEVfgJ.eNeK7vcU9vGrH2K.aqG6TQl3gCDMbKEuLi', 'dosen'),
('Ahmad Fauzi (Ketua Himpunan)', 'kahim@stu.pnj.ac.id', '$2y$10$GYQHlkrGN0SGyEVfgJ.eNeK7vcU9vGrH2K.aqG6TQl3gCDMbKEuLi', 'mahasiswa_berpangkat'),
('Dewi Lestari', 'mahasiswa@stu.pnj.ac.id', '$2y$10$GYQHlkrGN0SGyEVfgJ.eNeK7vcU9vGrH2K.aqG6TQl3gCDMbKEuLi', 'mahasiswa')
ON CONFLICT (email) DO NOTHING;

-- Jabatan aktif pengujian
INSERT INTO user_positions (user_id, position_name, valid_from, valid_until)
SELECT id, 'Ketua Himpunan Mahasiswa TIK', '2026-01-01', '2026-12-31'
FROM users WHERE email = 'kahim@stu.pnj.ac.id'
ON CONFLICT DO NOTHING;

INSERT INTO user_positions (user_id, position_name, valid_from, valid_until)
SELECT id, 'Koordinator Prodi Teknik Informatika', '2025-01-01', '2027-12-31'
FROM users WHERE email = 'dosen@stu.pnj.ac.id'
ON CONFLICT DO NOTHING;
