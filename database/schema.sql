CREATE TABLE IF NOT EXISTS users (
    id SERIAL PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    email VARCHAR(255) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role VARCHAR(50) NOT NULL CHECK (role IN ('super_admin', 'admin_prodi', 'admin_jurusan', 'dosen', 'mahasiswa_berpangkat', 'mahasiswa')),
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

ALTER TABLE users ADD COLUMN IF NOT EXISTS nim_nip VARCHAR(50) NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS prodi VARCHAR(120) NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS kelas VARCHAR(32) NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS tanggal_masuk DATE NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS status VARCHAR(20) NOT NULL DEFAULT 'active';
ALTER TABLE users ADD COLUMN IF NOT EXISTS signing_estimate_hours NUMERIC(6,2) NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS signing_estimate_note VARCHAR(120) NULL;

CREATE INDEX IF NOT EXISTS idx_users_role_status ON users(role, status);
CREATE INDEX IF NOT EXISTS idx_users_prodi_kelas ON users(prodi, kelas);

CREATE TABLE IF NOT EXISTS user_positions (
    id SERIAL PRIMARY KEY,
    user_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    position_name VARCHAR(255) NOT NULL,
    valid_from DATE NOT NULL,
    valid_until DATE NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_user_position UNIQUE (user_id, position_name)
);

CREATE INDEX IF NOT EXISTS idx_user_positions_user_id ON user_positions(user_id);

CREATE TABLE IF NOT EXISTS user_pins (
    id SERIAL PRIMARY KEY,
    user_id INT UNIQUE NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    pin_hash VARCHAR(255) NOT NULL,
    failed_attempts INT NOT NULL DEFAULT 0,
    first_failed_at TIMESTAMPTZ NULL,
    locked_until TIMESTAMPTZ NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

ALTER TABLE user_pins ADD COLUMN IF NOT EXISTS failed_attempts INT NOT NULL DEFAULT 0;
ALTER TABLE user_pins ADD COLUMN IF NOT EXISTS first_failed_at TIMESTAMPTZ NULL;
ALTER TABLE user_pins ADD COLUMN IF NOT EXISTS locked_until TIMESTAMPTZ NULL;

CREATE TABLE IF NOT EXISTS user_signatures (
    id SERIAL PRIMARY KEY,
    user_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    signature_image TEXT NOT NULL,
    valid_from DATE NOT NULL DEFAULT CURRENT_DATE,
    valid_until DATE NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'active' CHECK (status IN ('active', 'inactive', 'expired')),
    deactivated_at TIMESTAMPTZ NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_user_signatures_user_id ON user_signatures(user_id);

CREATE TABLE IF NOT EXISTS documents (
    id SERIAL PRIMARY KEY,
    doc_code VARCHAR(32) UNIQUE NOT NULL,
    title VARCHAR(255) NOT NULL,
    category VARCHAR(120) NOT NULL DEFAULT 'Administrasi Akademik',
    owner_user_id INT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    department VARCHAR(255) NOT NULL DEFAULT 'Jurusan Teknik Informatika & Komputer PNJ',
    status VARCHAR(32) NOT NULL DEFAULT 'MENUNGGU TTD' CHECK (status IN ('MENUNGGU TTD', 'DIPROSES', 'PERLU REVISI', 'SELESAI')),
    current_step_order INT NOT NULL DEFAULT 1,
    sla_label VARCHAR(50) NOT NULL DEFAULT '3 Hari',
    submitted_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at TIMESTAMPTZ NULL,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_documents_owner ON documents(owner_user_id);
CREATE INDEX IF NOT EXISTS idx_documents_status ON documents(status);
CREATE INDEX IF NOT EXISTS idx_documents_submitted_at ON documents(submitted_at DESC);

ALTER TABLE documents ADD COLUMN IF NOT EXISTS admin_verified_at TIMESTAMPTZ NULL;
ALTER TABLE documents ADD COLUMN IF NOT EXISTS admin_verified_by INT NULL REFERENCES users(id) ON DELETE SET NULL;
ALTER TABLE documents ADD COLUMN IF NOT EXISTS flow_mode VARCHAR(20) NOT NULL DEFAULT 'berjenjang';

CREATE TABLE IF NOT EXISTS document_versions (
    id SERIAL PRIMARY KEY,
    document_id INT NOT NULL REFERENCES documents(id) ON DELETE CASCADE,
    version_no INT NOT NULL DEFAULT 1,
    file_name VARCHAR(255) NOT NULL,
    stored_upload_file VARCHAR(255) NULL,
    size_label VARCHAR(32) NOT NULL DEFAULT '100 KB',
    document_hash CHAR(64) NULL,
    page_count INT NOT NULL DEFAULT 1,
    encrypted_file VARCHAR(255) NULL,
    encrypted_key TEXT NULL,
    iv VARCHAR(64) NULL,
    auth_tag VARCHAR(64) NULL,
    is_final BOOLEAN NOT NULL DEFAULT FALSE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_doc_version UNIQUE (document_id, version_no)
);

CREATE INDEX IF NOT EXISTS idx_document_versions_doc_id ON document_versions(document_id);

CREATE TABLE IF NOT EXISTS document_page_hashes (
    id SERIAL PRIMARY KEY,
    document_version_id INT NOT NULL REFERENCES document_versions(id) ON DELETE CASCADE,
    page_no INT NOT NULL,
    page_hash CHAR(64) NOT NULL,
    chain_hash CHAR(64) NOT NULL,
    domain_prefix VARCHAR(32) NOT NULL DEFAULT 'TANDAKU-PAGE-v1',
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_doc_page_hash UNIQUE (document_version_id, page_no)
);

CREATE TABLE IF NOT EXISTS signing_steps (
    id SERIAL PRIMARY KEY,
    document_id INT NOT NULL REFERENCES documents(id) ON DELETE CASCADE,
    step_order INT NOT NULL,
    stage_name VARCHAR(120) NOT NULL,
    required_role VARCHAR(50) NOT NULL CHECK (required_role IN ('dosen', 'mahasiswa_berpangkat')),
    required_position VARCHAR(120) NOT NULL DEFAULT '',
    assigned_user_id INT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    status VARCHAR(20) NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'active', 'completed', 'revision')),
    note VARCHAR(255) NOT NULL DEFAULT '',
    activated_at TIMESTAMPTZ NULL,
    acted_at TIMESTAMPTZ NULL,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_doc_step_order UNIQUE (document_id, step_order)
);

ALTER TABLE signing_steps ADD COLUMN IF NOT EXISTS activated_at TIMESTAMPTZ NULL;

CREATE INDEX IF NOT EXISTS idx_signing_steps_assigned ON signing_steps(assigned_user_id, status);
CREATE INDEX IF NOT EXISTS idx_signing_steps_signer_completed ON signing_steps(assigned_user_id, status) WHERE acted_at IS NOT NULL;

CREATE TABLE IF NOT EXISTS signatures (
    id SERIAL PRIMARY KEY,
    document_id INT NOT NULL REFERENCES documents(id) ON DELETE CASCADE,
    document_version_id INT NOT NULL REFERENCES document_versions(id) ON DELETE CASCADE,
    signing_step_id INT NOT NULL REFERENCES signing_steps(id) ON DELETE CASCADE,
    signer_user_id INT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    signed_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_signature_step_version UNIQUE (signing_step_id, document_version_id)
);

-- Posisi bebas tanda tangan pada PDF (pecahan 0..1 dari halaman yang tampil, titik acuan kiri-atas) + snapshot gambar TTD saat disahkan
ALTER TABLE signatures ADD COLUMN IF NOT EXISTS signature_image TEXT;
ALTER TABLE signatures ADD COLUMN IF NOT EXISTS place_page INT;
ALTER TABLE signatures ADD COLUMN IF NOT EXISTS place_x NUMERIC(7,6);
ALTER TABLE signatures ADD COLUMN IF NOT EXISTS place_y NUMERIC(7,6);
ALTER TABLE signatures ADD COLUMN IF NOT EXISTS place_w NUMERIC(7,6);

CREATE INDEX IF NOT EXISTS idx_signatures_signer ON signatures(signer_user_id, signed_at DESC);

CREATE TABLE IF NOT EXISTS revision_notes (
    id SERIAL PRIMARY KEY,
    rev_code VARCHAR(32) UNIQUE NOT NULL,
    document_id INT NOT NULL REFERENCES documents(id) ON DELETE CASCADE,
    reviewer_user_id INT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    target_version_no INT NOT NULL DEFAULT 2,
    title VARCHAR(200) NOT NULL,
    summary TEXT NOT NULL,
    status VARCHAR(24) NOT NULL DEFAULT 'perlu_revisi' CHECK (status IN ('perlu_revisi', 'selesai')),
    student_note TEXT NULL,
    submitted_version_id INT NULL REFERENCES document_versions(id) ON DELETE SET NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at TIMESTAMPTZ NULL
);

CREATE INDEX IF NOT EXISTS idx_revision_notes_doc ON revision_notes(document_id, created_at DESC);

CREATE TABLE IF NOT EXISTS verification_codes (
    id SERIAL PRIMARY KEY,
    document_id INT NOT NULL REFERENCES documents(id) ON DELETE CASCADE,
    document_version_id INT NOT NULL REFERENCES document_versions(id) ON DELETE CASCADE,
    code VARCHAR(32) UNIQUE NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS audit_logs (
    id SERIAL PRIMARY KEY,
    log_code VARCHAR(32) UNIQUE NOT NULL,
    actor_user_id INT NULL REFERENCES users(id) ON DELETE SET NULL,
    actor_name VARCHAR(255) NOT NULL,
    actor_role VARCHAR(100) NOT NULL,
    document_id INT NULL REFERENCES documents(id) ON DELETE SET NULL,
    activity TEXT NOT NULL,
    prev_hash CHAR(64) NULL,
    chain_hash CHAR(64) NULL,
    payload_hash CHAR(64) NULL,
    status VARCHAR(32) NOT NULL DEFAULT 'VALID',
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

ALTER TABLE audit_logs ADD COLUMN IF NOT EXISTS payload_hash CHAR(64) NULL;

CREATE INDEX IF NOT EXISTS idx_audit_logs_created_at ON audit_logs(id DESC);

CREATE TABLE IF NOT EXISTS role_permissions (
    id SERIAL PRIMARY KEY,
    task_key VARCHAR(64) UNIQUE NOT NULL,
    task_label VARCHAR(160) NOT NULL,
    sort_order INT NOT NULL DEFAULT 1,
    allow_mahasiswa BOOLEAN NOT NULL DEFAULT FALSE,
    allow_dosen BOOLEAN NOT NULL DEFAULT FALSE,
    allow_admin BOOLEAN NOT NULL DEFAULT FALSE,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS notifications (
    id SERIAL PRIMARY KEY,
    user_id INT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    document_id INT NULL REFERENCES documents(id) ON DELETE CASCADE,
    rev_code VARCHAR(32) NULL,
    type VARCHAR(50) NOT NULL DEFAULT 'info',
    title VARCHAR(200) NOT NULL,
    message TEXT NOT NULL,
    target_url VARCHAR(255) NULL,
    is_read BOOLEAN NOT NULL DEFAULT FALSE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_notifications_user_read_created
    ON notifications (user_id, is_read, created_at DESC);

ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check;
ALTER TABLE users ADD CONSTRAINT users_role_check
    CHECK (role IN ('super_admin', 'admin_prodi', 'admin_jurusan', 'dosen', 'mahasiswa_berpangkat', 'mahasiswa'));

ALTER TABLE role_permissions ADD COLUMN IF NOT EXISTS allow_admin_prodi BOOLEAN NOT NULL DEFAULT FALSE;

CREATE TABLE IF NOT EXISTS document_export_variants (
    id SERIAL PRIMARY KEY,
    document_id INT NOT NULL REFERENCES documents(id) ON DELETE CASCADE,
    document_version_id INT NOT NULL REFERENCES document_versions(id) ON DELETE CASCADE,
    variant_hash CHAR(64) NOT NULL,
    variant_type VARCHAR(24) NOT NULL DEFAULT 'compressed',
    created_by INT NULL REFERENCES users(id) ON DELETE SET NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_doc_export_variant_hash UNIQUE (document_version_id, variant_hash)
);

CREATE INDEX IF NOT EXISTS idx_doc_export_variants_hash ON document_export_variants(variant_hash);

CREATE TABLE IF NOT EXISTS document_templates (
    id SERIAL PRIMARY KEY,
    slug VARCHAR(120) UNIQUE NOT NULL,
    title VARCHAR(200) NOT NULL,
    category VARCHAR(120) NOT NULL DEFAULT 'Administrasi Akademik',
    description TEXT NOT NULL DEFAULT '',
    stored_pdf_file VARCHAR(255) NOT NULL,
    signer_ids_json TEXT NOT NULL DEFAULT '[]',
    fields_json TEXT NOT NULL DEFAULT '[]',
    is_published BOOLEAN NOT NULL DEFAULT FALSE,
    created_by INT NULL REFERENCES users(id) ON DELETE SET NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_document_templates_published ON document_templates(is_published, updated_at DESC);

-- Tabel rate limiting persisten (tahan bypass cookie/session) untuk /login, /verifikasi, dan reset PIN
CREATE TABLE IF NOT EXISTS rate_limits (
    bucket_key VARCHAR(128) PRIMARY KEY,
    attempts INT NOT NULL DEFAULT 0,
    window_started_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    locked_until TIMESTAMPTZ NULL,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_rate_limits_updated_at ON rate_limits(updated_at);

-- Indeks parsial hash dokumen final untuk verifikasi publik cepat (LOW-01)
CREATE INDEX IF NOT EXISTS idx_document_versions_final_hash
    ON document_versions (LOWER(document_hash))
    WHERE is_final = TRUE AND document_hash IS NOT NULL;

-- Constraint integritas status & tipe tabel inti secara idempoten (LOW-01)
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'chk_users_status') THEN
        ALTER TABLE users ADD CONSTRAINT chk_users_status
            CHECK (status IN ('active', 'inactive', 'suspended'));
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'chk_documents_flow_mode') THEN
        ALTER TABLE documents ADD CONSTRAINT chk_documents_flow_mode
            CHECK (flow_mode IN ('berjenjang', 'paralel'));
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'chk_audit_logs_status') THEN
        ALTER TABLE audit_logs ADD CONSTRAINT chk_audit_logs_status
            CHECK (status IN ('VALID', 'DIPROSES', 'PERLU REVISI', 'DITOLAK', 'TIDAK SAH', 'INVALID'));
    END IF;
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'chk_doc_export_variants_type') THEN
        ALTER TABLE document_export_variants ADD CONSTRAINT chk_doc_export_variants_type
            CHECK (variant_type IN ('compressed', 'merged'));
    END IF;
END $$;
