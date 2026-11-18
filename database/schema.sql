CREATE TABLE IF NOT EXISTS users (
    id SERIAL PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    email VARCHAR(255) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role VARCHAR(50) NOT NULL CHECK (role IN ('admin_jurusan', 'dosen', 'mahasiswa_berpangkat', 'mahasiswa')),
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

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
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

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
    acted_at TIMESTAMPTZ NULL,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_doc_step_order UNIQUE (document_id, step_order)
);

CREATE INDEX IF NOT EXISTS idx_signing_steps_assigned ON signing_steps(assigned_user_id, status);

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
    status VARCHAR(32) NOT NULL DEFAULT 'VALID',
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_audit_logs_created_at ON audit_logs(id DESC);
