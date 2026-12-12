-- ============================================================================
-- Tandaku PostgreSQL Routines: Triggers, Functions, & Stored Procedures
-- Idempoten: aman dijalankan berulang kali melalui database/migrate.php
-- ============================================================================

-- ============================================================================
-- 1. TRIGGERS
-- ============================================================================

-- 1.1 Auto-isi kolom updated_at pada seluruh tabel yang memilikinya
CREATE OR REPLACE FUNCTION fn_set_updated_at()
RETURNS TRIGGER
LANGUAGE plpgsql
AS $$
BEGIN
    NEW.updated_at := CURRENT_TIMESTAMP;
    RETURN NEW;
END;
$$;

DROP TRIGGER IF EXISTS trg_users_updated_at ON users;
CREATE TRIGGER trg_users_updated_at
    BEFORE UPDATE ON users
    FOR EACH ROW
    EXECUTE FUNCTION fn_set_updated_at();

DROP TRIGGER IF EXISTS trg_user_positions_updated_at ON user_positions;
CREATE TRIGGER trg_user_positions_updated_at
    BEFORE UPDATE ON user_positions
    FOR EACH ROW
    EXECUTE FUNCTION fn_set_updated_at();

DROP TRIGGER IF EXISTS trg_user_pins_updated_at ON user_pins;
CREATE TRIGGER trg_user_pins_updated_at
    BEFORE UPDATE ON user_pins
    FOR EACH ROW
    EXECUTE FUNCTION fn_set_updated_at();

DROP TRIGGER IF EXISTS trg_user_signatures_updated_at ON user_signatures;
CREATE TRIGGER trg_user_signatures_updated_at
    BEFORE UPDATE ON user_signatures
    FOR EACH ROW
    EXECUTE FUNCTION fn_set_updated_at();

DROP TRIGGER IF EXISTS trg_documents_updated_at ON documents;
CREATE TRIGGER trg_documents_updated_at
    BEFORE UPDATE ON documents
    FOR EACH ROW
    EXECUTE FUNCTION fn_set_updated_at();

DROP TRIGGER IF EXISTS trg_signing_steps_updated_at ON signing_steps;
CREATE TRIGGER trg_signing_steps_updated_at
    BEFORE UPDATE ON signing_steps
    FOR EACH ROW
    EXECUTE FUNCTION fn_set_updated_at();

DROP TRIGGER IF EXISTS trg_role_permissions_updated_at ON role_permissions;
CREATE TRIGGER trg_role_permissions_updated_at
    BEFORE UPDATE ON role_permissions
    FOR EACH ROW
    EXECUTE FUNCTION fn_set_updated_at();

DROP TRIGGER IF EXISTS trg_document_templates_updated_at ON document_templates;
CREATE TRIGGER trg_document_templates_updated_at
    BEFORE UPDATE ON document_templates
    FOR EACH ROW
    EXECUTE FUNCTION fn_set_updated_at();

-- 1.2 Auto-nonaktifkan TTD lama saat user membuat / mengaktifkan TTD baru di user_signatures
CREATE OR REPLACE FUNCTION fn_deactivate_old_user_signatures()
RETURNS TRIGGER
LANGUAGE plpgsql
AS $$
BEGIN
    IF NEW.status = 'active' AND pg_trigger_depth() = 1 THEN
        UPDATE user_signatures
        SET status = 'inactive',
            deactivated_at = COALESCE(deactivated_at, CURRENT_TIMESTAMP),
            updated_at = CURRENT_TIMESTAMP
        WHERE user_id = NEW.user_id
          AND status = 'active'
          AND id IS DISTINCT FROM NEW.id;
    END IF;
    RETURN NEW;
END;
$$;

DROP TRIGGER IF EXISTS trg_user_signatures_deactivate_old ON user_signatures;
CREATE TRIGGER trg_user_signatures_deactivate_old
    BEFORE INSERT OR UPDATE OF status ON user_signatures
    FOR EACH ROW
    EXECUTE FUNCTION fn_deactivate_old_user_signatures();

-- 1.3 Blokir UPDATE dan DELETE pada tabel append-only (audit_logs & document_page_hashes)
CREATE OR REPLACE FUNCTION fn_block_immutable_records()
RETURNS TRIGGER
LANGUAGE plpgsql
AS $$
BEGIN
    RAISE EXCEPTION 'Operasi % pada tabel % diblokir: tabel ini bersifat append-only (anti-manipulasi).',
        TG_OP, TG_TABLE_NAME
        USING ERRCODE = '42501';
END;
$$;

DROP TRIGGER IF EXISTS trg_audit_logs_immutable ON audit_logs;
CREATE TRIGGER trg_audit_logs_immutable
    BEFORE UPDATE OR DELETE ON audit_logs
    FOR EACH ROW
    EXECUTE FUNCTION fn_block_immutable_records();

DROP TRIGGER IF EXISTS trg_document_page_hashes_immutable ON document_page_hashes;
CREATE TRIGGER trg_document_page_hashes_immutable
    BEFORE UPDATE OR DELETE ON document_page_hashes
    FOR EACH ROW
    EXECUTE FUNCTION fn_block_immutable_records();


-- ============================================================================
-- 2. FUNCTIONS
-- ============================================================================

-- 2.1 Cek status brute-force & kunci PIN di user_pins
CREATE OR REPLACE FUNCTION fn_check_pin_lock(
    p_user_id INT,
    p_max_attempts INT DEFAULT 5,
    p_lockout_seconds INT DEFAULT 900
)
RETURNS TABLE (
    is_locked BOOLEAN,
    failed_attempts INT,
    remaining_attempts INT,
    locked_until TIMESTAMPTZ,
    remaining_seconds INT
)
LANGUAGE plpgsql
AS $$
DECLARE
    v_row RECORD;
    v_elapsed NUMERIC;
    v_rem_sec INT;
BEGIN
    SELECT up.failed_attempts, up.first_failed_at, up.locked_until
    INTO v_row
    FROM user_pins up
    WHERE up.user_id = p_user_id
    LIMIT 1;

    IF NOT FOUND THEN
        RETURN QUERY SELECT FALSE, 0, p_max_attempts, NULL::TIMESTAMPTZ, 0;
        RETURN;
    END IF;

    IF v_row.locked_until IS NOT NULL AND v_row.locked_until > CURRENT_TIMESTAMP THEN
        v_rem_sec := LEAST(
            p_lockout_seconds,
            GREATEST(1, CEIL(EXTRACT(EPOCH FROM (v_row.locked_until - CURRENT_TIMESTAMP)))::INT)
        );
        RETURN QUERY SELECT TRUE, GREATEST(0, v_row.failed_attempts), 0, v_row.locked_until, v_rem_sec;
        RETURN;
    END IF;

    IF v_row.failed_attempts >= p_max_attempts THEN
        IF v_row.locked_until IS NULL AND v_row.first_failed_at IS NOT NULL THEN
            v_elapsed := FLOOR(EXTRACT(EPOCH FROM (CURRENT_TIMESTAMP - v_row.first_failed_at)));
            v_rem_sec := p_lockout_seconds - v_elapsed::INT;
            IF v_rem_sec > 0 THEN
                RETURN QUERY SELECT TRUE, v_row.failed_attempts, 0, v_row.first_failed_at + make_interval(secs => p_lockout_seconds), LEAST(p_lockout_seconds, v_rem_sec);
                RETURN;
            END IF;
        END IF;

        -- Masa kunci sudah habis: reset otomatis
        UPDATE user_pins
        SET failed_attempts = 0,
            first_failed_at = NULL,
            locked_until = NULL
        WHERE user_id = p_user_id;

        RETURN QUERY SELECT FALSE, 0, p_max_attempts, NULL::TIMESTAMPTZ, 0;
        RETURN;
    END IF;

    IF v_row.failed_attempts > 0 AND v_row.first_failed_at IS NOT NULL
       AND EXTRACT(EPOCH FROM (CURRENT_TIMESTAMP - v_row.first_failed_at)) >= p_lockout_seconds THEN
        UPDATE user_pins
        SET failed_attempts = 0,
            first_failed_at = NULL,
            locked_until = NULL
        WHERE user_id = p_user_id;

        RETURN QUERY SELECT FALSE, 0, p_max_attempts, NULL::TIMESTAMPTZ, 0;
        RETURN;
    END IF;

    RETURN QUERY SELECT
        FALSE,
        GREATEST(0, v_row.failed_attempts),
        GREATEST(0, p_max_attempts - GREATEST(0, v_row.failed_attempts)),
        NULL::TIMESTAMPTZ,
        0;
END;
$$;

-- 2.2 Catat kegagalan PIN secara atomik & kunci akun jika mencapai batas
CREATE OR REPLACE FUNCTION fn_record_pin_failure(
    p_user_id INT,
    p_fallback_pin_hash VARCHAR DEFAULT '',
    p_max_attempts INT DEFAULT 5,
    p_lockout_seconds INT DEFAULT 900
)
RETURNS TABLE (
    is_locked BOOLEAN,
    failed_attempts INT,
    remaining_attempts INT,
    locked_until TIMESTAMPTZ,
    remaining_seconds INT
)
LANGUAGE plpgsql
AS $$
DECLARE
    v_attempts INT;
    v_locked_until TIMESTAMPTZ;
    v_remaining INT;
    v_is_locked BOOLEAN;
    v_rem_sec INT;
BEGIN
    INSERT INTO user_pins (user_id, pin_hash, failed_attempts, first_failed_at, locked_until)
    VALUES (p_user_id, p_fallback_pin_hash, 1, CURRENT_TIMESTAMP, NULL)
    ON CONFLICT (user_id) DO UPDATE SET
        failed_attempts = CASE
            WHEN user_pins.first_failed_at IS NULL
                 OR EXTRACT(EPOCH FROM (CURRENT_TIMESTAMP - user_pins.first_failed_at)) >= p_lockout_seconds
                 OR (user_pins.locked_until IS NOT NULL AND user_pins.locked_until <= CURRENT_TIMESTAMP)
            THEN 1
            ELSE LEAST(p_max_attempts, user_pins.failed_attempts + 1)
        END,
        first_failed_at = CASE
            WHEN user_pins.first_failed_at IS NULL
                 OR EXTRACT(EPOCH FROM (CURRENT_TIMESTAMP - user_pins.first_failed_at)) >= p_lockout_seconds
                 OR (user_pins.locked_until IS NOT NULL AND user_pins.locked_until <= CURRENT_TIMESTAMP)
            THEN CURRENT_TIMESTAMP
            ELSE user_pins.first_failed_at
        END,
        locked_until = CASE
            WHEN (
                CASE
                    WHEN user_pins.first_failed_at IS NULL
                         OR EXTRACT(EPOCH FROM (CURRENT_TIMESTAMP - user_pins.first_failed_at)) >= p_lockout_seconds
                         OR (user_pins.locked_until IS NOT NULL AND user_pins.locked_until <= CURRENT_TIMESTAMP)
                    THEN 1
                    ELSE user_pins.failed_attempts + 1
                END
            ) >= p_max_attempts
            THEN CURRENT_TIMESTAMP + make_interval(secs => p_lockout_seconds)
            ELSE NULL
        END
    RETURNING user_pins.failed_attempts, user_pins.locked_until
    INTO v_attempts, v_locked_until;

    v_remaining := GREATEST(0, p_max_attempts - v_attempts);
    v_is_locked := (v_remaining = 0);
    IF v_is_locked AND v_locked_until IS NOT NULL THEN
        v_rem_sec := GREATEST(1, CEIL(EXTRACT(EPOCH FROM (v_locked_until - CURRENT_TIMESTAMP)))::INT);
    ELSIF v_is_locked THEN
        v_rem_sec := p_lockout_seconds;
    ELSE
        v_rem_sec := 0;
    END IF;

    RETURN QUERY SELECT v_is_locked, v_attempts, v_remaining, v_locked_until, v_rem_sec;
END;
$$;

-- 2.3 Reset percobaan gagal PIN setelah verifikasi berhasil
CREATE OR REPLACE FUNCTION fn_reset_pin_attempts(p_user_id INT)
RETURNS VOID
LANGUAGE plpgsql
AS $$
BEGIN
    UPDATE user_pins
    SET failed_attempts = 0,
        first_failed_at = NULL,
        locked_until = NULL
    WHERE user_id = p_user_id
      AND (failed_attempts <> 0 OR first_failed_at IS NOT NULL OR locked_until IS NOT NULL);
END;
$$;

-- 2.4 Cek izin role user berdasarkan tabel users, user_positions, & role_permissions
CREATE OR REPLACE FUNCTION fn_check_role_permission(
    p_user_id INT,
    p_task_key VARCHAR
)
RETURNS BOOLEAN
LANGUAGE plpgsql
AS $$
DECLARE
    v_role VARCHAR(50);
    v_status VARCHAR(20);
    v_perm RECORD;
BEGIN
    SELECT LOWER(TRIM(role)), LOWER(TRIM(COALESCE(status, 'active')))
    INTO v_role, v_status
    FROM users
    WHERE id = p_user_id
    LIMIT 1;

    IF NOT FOUND OR v_status <> 'active' THEN
        RETURN FALSE;
    END IF;

    -- Mahasiswa berpangkat hanya boleh menandatangani/revisi selama jabatan masih berlaku (AGENTS.md §6.4)
    IF v_role = 'mahasiswa_berpangkat'
       AND p_task_key IN ('ttd_dokumen', 'catatan_revisi', 'pengesahan_final', 'bulk_sign') THEN
        RETURN EXISTS (
            SELECT 1
            FROM user_positions up
            WHERE up.user_id = p_user_id
              AND CURRENT_DATE BETWEEN up.valid_from AND up.valid_until
        );
    END IF;

    SELECT allow_mahasiswa, allow_dosen, allow_admin, allow_admin_prodi
    INTO v_perm
    FROM role_permissions
    WHERE task_key = p_task_key
    LIMIT 1;

    IF NOT FOUND THEN
        RETURN FALSE;
    END IF;

    IF v_role IN ('super_admin', 'admin_jurusan') THEN
        RETURN COALESCE(v_perm.allow_admin, FALSE);
    ELSIF v_role = 'admin_prodi' THEN
        RETURN COALESCE(v_perm.allow_admin_prodi, FALSE);
    ELSIF v_role = 'dosen' THEN
        RETURN COALESCE(v_perm.allow_dosen, FALSE);
    ELSE
        RETURN COALESCE(v_perm.allow_mahasiswa, FALSE);
    END IF;
END;
$$;

-- 2.5 Generate kode unik (DOC-YYYY-XXXXX, REV-XXXX, LOG-XXXXX) dengan advisory lock anti race-condition
CREATE OR REPLACE FUNCTION fn_generate_unique_code(p_prefix VARCHAR)
RETURNS VARCHAR
LANGUAGE plpgsql
AS $$
DECLARE
    v_prefix VARCHAR := UPPER(TRIM(COALESCE(p_prefix, '')));
    v_year VARCHAR(4);
    v_num BIGINT;
    v_code VARCHAR(32);
    v_exists BOOLEAN;
BEGIN
    PERFORM pg_advisory_xact_lock(hashtext('tandaku_unique_code_' || v_prefix));

    IF v_prefix = 'DOC' THEN
        v_year := to_char(CURRENT_TIMESTAMP, 'YYYY');
        SELECT COALESCE(MAX(id), 0) + 1 INTO v_num FROM documents;
        LOOP
            v_code := 'DOC-' || v_year || '-' || lpad(v_num::TEXT, 5, '0');
            SELECT EXISTS(SELECT 1 FROM documents WHERE doc_code = v_code) INTO v_exists;
            EXIT WHEN NOT v_exists;
            v_num := v_num + 1;
        END LOOP;
        RETURN v_code;

    ELSIF v_prefix = 'REV' THEN
        SELECT COALESCE(MAX(id), 0) + 1 INTO v_num FROM revision_notes;
        LOOP
            v_code := 'REV-' || lpad((8800 + v_num)::TEXT, 4, '0');
            SELECT EXISTS(SELECT 1 FROM revision_notes WHERE rev_code = v_code) INTO v_exists;
            EXIT WHEN NOT v_exists;
            v_num := v_num + 1;
        END LOOP;
        RETURN v_code;

    ELSIF v_prefix = 'LOG' THEN
        LOOP
            v_code := 'LOG-' || (10000 + floor(random() * 90000)::INT)::TEXT;
            SELECT EXISTS(SELECT 1 FROM audit_logs WHERE log_code = v_code) INTO v_exists;
            EXIT WHEN NOT v_exists;
        END LOOP;
        RETURN v_code;

    ELSE
        RAISE EXCEPTION 'Prefix kode unik tidak didukung: % (gunakan DOC, REV, atau LOG)', p_prefix;
    END IF;
END;
$$;

-- 2.6 Validasi integritas rantai hash pada audit_logs
CREATE OR REPLACE FUNCTION fn_validate_audit_hash_chain()
RETURNS TABLE (
    log_id INT,
    log_code VARCHAR,
    is_valid BOOLEAN,
    issue_detail TEXT
)
LANGUAGE plpgsql
AS $$
DECLARE
    v_rec RECORD;
    v_expected_prev CHAR(64) := repeat('0', 64);
    v_recomputed CHAR(64);
    v_row_valid BOOLEAN;
    v_issue TEXT;
BEGIN
    FOR v_rec IN
        SELECT al.id, al.log_code, al.activity, al.prev_hash, al.chain_hash, al.payload_hash
        FROM audit_logs al
        ORDER BY al.id ASC
    LOOP
        v_row_valid := TRUE;
        v_issue := 'OK';

        IF v_rec.chain_hash IS NULL OR v_rec.chain_hash !~ '^[0-9a-fA-F]{64}$' THEN
            v_row_valid := FALSE;
            v_issue := 'Format chain_hash tidak valid (bukan SHA-256 hex 64 karakter).';
        ELSIF v_rec.prev_hash IS NULL OR v_rec.prev_hash !~ '^[0-9a-fA-F]{64}$' THEN
            v_row_valid := FALSE;
            v_issue := 'Format prev_hash tidak valid (bukan SHA-256 hex 64 karakter).';
        ELSIF v_rec.prev_hash <> v_expected_prev THEN
            v_row_valid := FALSE;
            v_issue := 'Rantai hash terputus: prev_hash tidak cocok dengan chain_hash log sebelumnya.';
        ELSIF v_rec.payload_hash IS NOT NULL AND TRIM(v_rec.payload_hash) <> '' THEN
            -- MED-08: Hitung ulang SHA-256 chain_hash dari kolom tersimpan untuk mendeteksi manipulasi isi log
            v_recomputed := encode(
                sha256(convert_to(v_rec.prev_hash || '|' || COALESCE(v_rec.activity, '') || '|' || TRIM(v_rec.payload_hash), 'UTF8')),
                'hex'
            );
            IF LOWER(v_rec.chain_hash) <> LOWER(v_recomputed) THEN
                v_row_valid := FALSE;
                v_issue := 'Integritas isi log gagal: chain_hash tidak cocok dengan hasil perhitungan ulang SHA-256.';
            END IF;
        END IF;

        RETURN QUERY SELECT v_rec.id, v_rec.log_code, v_row_valid, v_issue;

        IF v_rec.chain_hash IS NOT NULL AND v_rec.chain_hash ~ '^[0-9a-fA-F]{64}$' THEN
            v_expected_prev := v_rec.chain_hash;
        END IF;
    END LOOP;
END;
$$;

-- 2.7 Helper internal untuk menambahkan entri audit_logs berantai secara atomik
CREATE OR REPLACE FUNCTION fn_append_audit_log(
    p_actor_user_id INT,
    p_actor_name VARCHAR,
    p_actor_role VARCHAR,
    p_document_id INT,
    p_activity TEXT,
    p_payload_hash TEXT,
    p_status VARCHAR DEFAULT 'VALID',
    p_explicit_log_code VARCHAR DEFAULT ''
)
RETURNS VARCHAR
LANGUAGE plpgsql
AS $$
DECLARE
    v_prev_hash CHAR(64);
    v_payload_norm CHAR(64);
    v_chain_hash CHAR(64);
    v_log_code VARCHAR(32);
    v_exists BOOLEAN;
BEGIN
    PERFORM pg_advisory_xact_lock(hashtext('tandaku_audit_log_chain'));

    SELECT al.chain_hash
    INTO v_prev_hash
    FROM audit_logs al
    ORDER BY al.id DESC
    LIMIT 1;

    IF v_prev_hash IS NULL OR TRIM(v_prev_hash) = '' THEN
        v_prev_hash := repeat('0', 64);
    END IF;

    IF COALESCE(TRIM(p_payload_hash), '') ~ '^[0-9a-fA-F]{64}$' THEN
        v_payload_norm := LOWER(TRIM(p_payload_hash));
    ELSE
        v_payload_norm := encode(sha256(convert_to(COALESCE(p_payload_hash, ''), 'UTF8')), 'hex');
    END IF;

    v_chain_hash := encode(
        sha256(convert_to(v_prev_hash || '|' || COALESCE(p_activity, '') || '|' || v_payload_norm, 'UTF8')),
        'hex'
    );

    IF TRIM(COALESCE(p_explicit_log_code, '')) <> '' THEN
        v_log_code := TRIM(p_explicit_log_code);
        SELECT EXISTS(SELECT 1 FROM audit_logs WHERE log_code = v_log_code) INTO v_exists;
        IF v_exists THEN
            v_log_code := fn_generate_unique_code('LOG');
        END IF;
    ELSE
        v_log_code := fn_generate_unique_code('LOG');
    END IF;

    INSERT INTO audit_logs (
        log_code, actor_user_id, actor_name, actor_role,
        document_id, activity, prev_hash, chain_hash, payload_hash, status
    )
    VALUES (
        v_log_code, p_actor_user_id, p_actor_name, p_actor_role,
        p_document_id, p_activity, v_prev_hash, v_chain_hash, v_payload_norm, p_status
    );

    RETURN v_log_code;
END;
$$;


-- ============================================================================
-- 3. STORED PROCEDURES
-- ============================================================================

-- 3.1 Submit dokumen baru: documents + document_versions + signing_steps + notifications + audit_logs
CREATE OR REPLACE PROCEDURE sp_submit_document(
    p_owner_user_id INT,
    p_title VARCHAR,
    p_category VARCHAR,
    p_department VARCHAR,
    p_flow_mode VARCHAR,
    p_sla_label VARCHAR,
    p_file_name VARCHAR,
    p_stored_upload_file VARCHAR,
    p_size_label VARCHAR,
    p_steps JSONB,
    p_actor_name VARCHAR,
    p_actor_role VARCHAR,
    p_explicit_doc_code VARCHAR DEFAULT '',
    INOUT out_document_id INT DEFAULT NULL,
    INOUT out_doc_code VARCHAR DEFAULT NULL,
    INOUT out_version_id INT DEFAULT NULL
)
LANGUAGE plpgsql
AS $$
DECLARE
    v_owner_status VARCHAR(20);
    v_step JSONB;
    v_step_order INT := 0;
    v_assigned_uid INT;
    v_is_parallel BOOLEAN := (LOWER(TRIM(COALESCE(p_flow_mode, 'berjenjang'))) = 'paralel');
    v_is_active_now BOOLEAN;
    v_payload_hash TEXT;
BEGIN
    SELECT LOWER(TRIM(COALESCE(status, 'active')))
    INTO v_owner_status
    FROM users
    WHERE id = p_owner_user_id;

    IF NOT FOUND OR v_owner_status <> 'active' THEN
        RAISE EXCEPTION 'Akun pengaju tidak ditemukan atau sedang nonaktif.';
    END IF;

    IF p_steps IS NULL OR jsonb_typeof(p_steps) <> 'array' OR jsonb_array_length(p_steps) = 0 THEN
        RAISE EXCEPTION 'Daftar penandatangan tujuan wajib diisi minimal 1 tahap.';
    END IF;

    IF TRIM(COALESCE(p_explicit_doc_code, '')) <> '' THEN
        out_doc_code := TRIM(p_explicit_doc_code);
    ELSE
        out_doc_code := fn_generate_unique_code('DOC');
    END IF;

    INSERT INTO documents (
        doc_code, title, category, owner_user_id, department,
        status, current_step_order, sla_label, flow_mode
    )
    VALUES (
        out_doc_code,
        p_title,
        COALESCE(NULLIF(TRIM(p_category), ''), 'Administrasi Akademik'),
        p_owner_user_id,
        COALESCE(NULLIF(TRIM(p_department), ''), 'Jurusan Teknik Informatika & Komputer PNJ'),
        'MENUNGGU TTD',
        1,
        COALESCE(NULLIF(TRIM(p_sla_label), ''), '3 Hari'),
        CASE WHEN v_is_parallel THEN 'paralel' ELSE 'berjenjang' END
    )
    RETURNING id INTO out_document_id;

    INSERT INTO document_versions (
        document_id, version_no, file_name, stored_upload_file, size_label, is_final
    )
    VALUES (
        out_document_id,
        1,
        p_file_name,
        NULLIF(TRIM(COALESCE(p_stored_upload_file, '')), ''),
        COALESCE(NULLIF(TRIM(p_size_label), ''), '100 KB'),
        FALSE
    )
    RETURNING id INTO out_version_id;

    FOR v_step IN SELECT * FROM jsonb_array_elements(p_steps)
    LOOP
        v_step_order := v_step_order + 1;
        v_assigned_uid := (v_step->>'assigned_user_id')::INT;

        IF v_assigned_uid IS NULL OR v_assigned_uid <= 0 OR v_assigned_uid = p_owner_user_id THEN
            RAISE EXCEPTION 'Penandatangan tahap % tidak valid atau menunjuk diri sendiri.', v_step_order;
        END IF;

        v_is_active_now := (v_step_order = 1 OR v_is_parallel);

        INSERT INTO signing_steps (
            document_id, step_order, stage_name, required_role, required_position,
            assigned_user_id, status, activated_at, note
        )
        VALUES (
            out_document_id,
            v_step_order,
            COALESCE(NULLIF(TRIM(v_step->>'stage_name'), ''), 'Penandatangan'),
            COALESCE(NULLIF(TRIM(v_step->>'required_role'), ''), 'dosen'),
            COALESCE(NULLIF(TRIM(v_step->>'required_position'), ''), COALESCE(v_step->>'stage_name', '')),
            v_assigned_uid,
            CASE WHEN v_is_active_now THEN 'active' ELSE 'pending' END,
            CASE WHEN v_is_active_now THEN CURRENT_TIMESTAMP ELSE NULL END,
            CASE WHEN v_is_active_now THEN 'Menunggu TTD' ELSE 'Belum dimulai' END
        );
        -- Catatan: Notifikasi 'Permintaan Tanda Tangan Baru' ke penandatangan
        -- baru dikirim setelah Admin menerima/memverifikasi berkas (acceptIncomingByAdmin).
    END LOOP;

    -- Notifikasi konfirmasi ke pengaju
    INSERT INTO notifications (
        user_id, document_id, rev_code, type, title, message, target_url
    )
    VALUES (
        p_owner_user_id,
        out_document_id,
        NULL,
        'info',
        'Dokumen Berhasil Diajukan',
        'Pengajuan ''' || p_title || ''' (' || out_doc_code || ') telah terkirim dan menunggu penerimaan berkas oleh Admin.',
        '/pelacakan/detail?id=' || out_doc_code
    );

    v_payload_hash := encode(
        sha256(convert_to(out_doc_code || '|' || p_title || '|' || p_owner_user_id::TEXT, 'UTF8')),
        'hex'
    );

    PERFORM fn_append_audit_log(
        p_owner_user_id,
        p_actor_name,
        p_actor_role,
        out_document_id,
        'Pengajuan Dokumen Baru (' || out_doc_code || ': ' || p_title || ')',
        v_payload_hash,
        'VALID',
        ''
    );
END;
$$;

-- 3.2 Proses TTD: signatures + signing_steps + documents + finalisasi (bila tahap akhir) + notifications + audit_logs
CREATE OR REPLACE PROCEDURE sp_process_signature(
    p_doc_code VARCHAR,
    p_signer_user_id INT,
    p_signer_name VARCHAR,
    p_signature_image TEXT DEFAULT NULL,
    p_place_page INT DEFAULT NULL,
    p_place_x NUMERIC DEFAULT NULL,
    p_place_y NUMERIC DEFAULT NULL,
    p_place_w NUMERIC DEFAULT NULL,
    p_crypto_meta JSONB DEFAULT '{}'::jsonb,
    INOUT out_is_final BOOLEAN DEFAULT FALSE,
    INOUT out_document_status VARCHAR DEFAULT NULL
)
LANGUAGE plpgsql
AS $$
DECLARE
    v_signer_status VARCHAR(20);
    v_doc RECORD;
    v_active_step RECORD;
    v_next_step RECORD;
    v_latest_ver RECORD;
    v_doc_hash TEXT;
    v_enc_file TEXT;
    v_enc_key TEXT;
    v_iv TEXT;
    v_auth_tag TEXT;
    v_page_count INT;
    v_ver_code TEXT;
    v_audit_log_id TEXT;
    v_page JSONB;
    v_step_note VARCHAR(255);
BEGIN
    SELECT LOWER(TRIM(COALESCE(status, 'active')))
    INTO v_signer_status
    FROM users
    WHERE id = p_signer_user_id;

    IF NOT FOUND OR v_signer_status <> 'active' THEN
        RAISE EXCEPTION 'Akun penandatangan tidak aktif atau tidak ditemukan.';
    END IF;

    SELECT *
    INTO v_doc
    FROM documents
    WHERE doc_code = p_doc_code
    FOR UPDATE;

    IF NOT FOUND OR v_doc.owner_user_id = p_signer_user_id OR v_doc.status <> 'MENUNGGU TTD' OR v_doc.admin_verified_at IS NULL THEN
        RAISE EXCEPTION 'Dokumen tidak tersedia untuk disahkan atau belum diterima oleh Admin.';
    END IF;

    IF LOWER(TRIM(COALESCE(v_doc.flow_mode, 'berjenjang'))) = 'paralel' THEN
        SELECT *
        INTO v_active_step
        FROM signing_steps
        WHERE document_id = v_doc.id
          AND assigned_user_id = p_signer_user_id
          AND status = 'active'
        ORDER BY step_order ASC
        LIMIT 1
        FOR UPDATE;

        IF NOT FOUND THEN
            RAISE EXCEPTION 'Tahap Anda sudah disahkan atau Anda tidak ditugaskan pada dokumen ini.';
        END IF;
    ELSE
        SELECT *
        INTO v_active_step
        FROM signing_steps
        WHERE document_id = v_doc.id
          AND status <> 'completed'
        ORDER BY step_order ASC
        LIMIT 1
        FOR UPDATE;

        IF NOT FOUND OR v_active_step.status <> 'active' OR v_active_step.assigned_user_id <> p_signer_user_id THEN
            RAISE EXCEPTION 'Belum giliran Anda. Penandatanganan wajib mengikuti urutan tahap yang ditentukan.';
        END IF;
    END IF;

    -- Validasi jabatan aktif untuk Mahasiswa Berpangkat (AGENTS.md §6.4)
    IF v_active_step.required_role = 'mahasiswa_berpangkat' THEN
        IF NOT EXISTS (
            SELECT 1
            FROM user_positions up
            WHERE up.user_id = p_signer_user_id
              AND CURRENT_DATE BETWEEN up.valid_from AND up.valid_until
        ) THEN
            RAISE EXCEPTION 'Masa jabatan Mahasiswa Berpangkat sudah berakhir sehingga tidak berwenang menandatangani.';
        END IF;
    END IF;

    SELECT id, version_no
    INTO v_latest_ver
    FROM document_versions
    WHERE document_id = v_doc.id
    ORDER BY version_no DESC
    LIMIT 1
    FOR UPDATE;

    IF NOT FOUND THEN
        RAISE EXCEPTION 'Versi berkas PDF dokumen tidak ditemukan.';
    END IF;

    v_step_note := CASE
        WHEN p_crypto_meta IS NULL OR p_crypto_meta = '{}'::jsonb THEN 'Disahkan tahap ini'
        ELSE 'Disahkan final'
    END;

    UPDATE signing_steps
    SET status = 'completed',
        note = v_step_note,
        acted_at = CURRENT_TIMESTAMP
    WHERE id = v_active_step.id;

    INSERT INTO signatures (
        document_id, document_version_id, signing_step_id, signer_user_id,
        signature_image, place_page, place_x, place_y, place_w
    )
    VALUES (
        v_doc.id, v_latest_ver.id, v_active_step.id, p_signer_user_id,
        p_signature_image, p_place_page, p_place_x, p_place_y, p_place_w
    )
    ON CONFLICT (signing_step_id, document_version_id) DO NOTHING;

    SELECT id, step_order, status, assigned_user_id
    INTO v_next_step
    FROM signing_steps
    WHERE document_id = v_doc.id
      AND status <> 'completed'
    ORDER BY step_order ASC
    LIMIT 1
    FOR UPDATE;

    IF FOUND THEN
        out_is_final := FALSE;
        out_document_status := 'MENUNGGU TTD';

        IF v_next_step.status <> 'active' THEN
            UPDATE signing_steps
            SET status = 'active',
                activated_at = CURRENT_TIMESTAMP,
                note = 'Menunggu TTD'
            WHERE id = v_next_step.id;
        END IF;

        UPDATE documents
        SET current_step_order = v_next_step.step_order,
            status = 'MENUNGGU TTD'
        WHERE id = v_doc.id;

        -- Notifikasi ke pemilik dokumen
        INSERT INTO notifications (
            user_id, document_id, rev_code, type, title, message, target_url
        )
        VALUES (
            v_doc.owner_user_id,
            v_doc.id,
            NULL,
            'signing',
            'Tahap Tanda Tangan Disetujui',
            p_signer_name || ' telah menandatangani dokumen ''' || v_doc.title || ''' (' || v_doc.doc_code || ') dan meneruskan ke tahap berikutnya.',
            '/pelacakan/detail?id=' || v_doc.doc_code
        );

        -- Notifikasi ke penandatangan tahap berikutnya
        IF v_next_step.assigned_user_id IS NOT NULL AND v_next_step.assigned_user_id <> p_signer_user_id THEN
            INSERT INTO notifications (
                user_id, document_id, rev_code, type, title, message, target_url
            )
            VALUES (
                v_next_step.assigned_user_id,
                v_doc.id,
                NULL,
                'signing',
                'Giliran Pengesahan Dokumen',
                'Dokumen ''' || v_doc.title || ''' (' || v_doc.doc_code || ') telah masuk ke giliran tahap tanda tangan Anda.',
                '/pengesahan/detail?id=' || v_doc.doc_code
            );
        END IF;

        PERFORM fn_append_audit_log(
            p_signer_user_id,
            p_signer_name,
            COALESCE(v_active_step.stage_name, 'Penandatangan'),
            v_doc.id,
            'Pengesahan Tahap ' || COALESCE(v_active_step.stage_name, 'Penandatangan') || ' (' || v_doc.doc_code || ')',
            encode(sha256(convert_to(v_doc.doc_code || '|step|' || v_active_step.step_order::TEXT || '|' || p_signer_user_id::TEXT, 'UTF8')), 'hex'),
            'VALID',
            ''
        );
    ELSE
        out_is_final := TRUE;
        out_document_status := 'SELESAI';

        v_doc_hash := COALESCE(p_crypto_meta->>'document_hash', '');
        v_enc_file := COALESCE(p_crypto_meta->>'encrypted_file', '');
        v_enc_key  := COALESCE(p_crypto_meta->>'encrypted_key', '');
        v_iv       := COALESCE(p_crypto_meta->>'iv', '');
        v_auth_tag := COALESCE(p_crypto_meta->>'auth_tag', '');
        v_page_count := GREATEST(1, COALESCE((p_crypto_meta->>'page_count')::INT, 1));
        v_ver_code := COALESCE(p_crypto_meta->>'verification_code', '');
        v_audit_log_id := COALESCE(p_crypto_meta->>'audit_log_id', '');

        IF v_doc_hash = '' OR v_enc_file = '' OR v_enc_key = '' OR v_iv = '' OR v_auth_tag = '' THEN
            RAISE EXCEPTION 'Metadata finalisasi kriptografis tidak lengkap.';
        END IF;

        UPDATE document_versions
        SET document_hash = v_doc_hash,
            page_count = v_page_count,
            encrypted_file = v_enc_file,
            encrypted_key = v_enc_key,
            iv = v_iv,
            auth_tag = v_auth_tag,
            is_final = TRUE
        WHERE id = v_latest_ver.id;

        IF jsonb_typeof(p_crypto_meta->'pages') = 'array' THEN
            FOR v_page IN SELECT * FROM jsonb_array_elements(p_crypto_meta->'pages')
            LOOP
                INSERT INTO document_page_hashes (
                    document_version_id, page_no, page_hash, chain_hash, domain_prefix
                )
                VALUES (
                    v_latest_ver.id,
                    COALESCE((v_page->>'page_no')::INT, 1),
                    COALESCE(v_page->>'page_hash', v_doc_hash),
                    COALESCE(v_page->>'chain_hash', v_doc_hash),
                    'TANDAKU-PAGE-v1'
                );
            END LOOP;
        END IF;

        IF v_ver_code <> '' THEN
            INSERT INTO verification_codes (document_id, document_version_id, code)
            VALUES (v_doc.id, v_latest_ver.id, v_ver_code)
            ON CONFLICT (code) DO NOTHING;
        END IF;

        UPDATE documents
        SET status = 'SELESAI',
            completed_at = CURRENT_TIMESTAMP
        WHERE id = v_doc.id;

        INSERT INTO notifications (
            user_id, document_id, rev_code, type, title, message, target_url
        )
        VALUES (
            v_doc.owner_user_id,
            v_doc.id,
            NULL,
            'success',
            'Dokumen Selesai Disahkan',
            'Dokumen ''' || v_doc.title || ''' (' || v_doc.doc_code || ') telah selesai disahkan dan difinalisasi secara kriptografis oleh ' || p_signer_name || '.',
            '/pelacakan/detail?id=' || v_doc.doc_code
        );

        PERFORM fn_append_audit_log(
            p_signer_user_id,
            p_signer_name,
            COALESCE(v_active_step.stage_name, 'Penandatangan'),
            v_doc.id,
            'Finalisasi Kriptografi & TTD Dokumen (' || v_doc.doc_code || ')',
            v_doc_hash,
            'VALID',
            v_audit_log_id
        );
    END IF;
END;
$$;

-- 3.3 Alur Revisi (Tahap A): Penandatangan mengajukan permintaan revisi
CREATE OR REPLACE PROCEDURE sp_request_revision(
    p_doc_code VARCHAR,
    p_reviewer_user_id INT,
    p_reviewer_name VARCHAR,
    p_rev_title VARCHAR,
    p_rev_comment TEXT,
    p_explicit_rev_code VARCHAR DEFAULT '',
    INOUT out_rev_code VARCHAR DEFAULT NULL
)
LANGUAGE plpgsql
AS $$
DECLARE
    v_reviewer_status VARCHAR(20);
    v_doc RECORD;
    v_active_step RECORD;
    v_target_ver_no INT;
    v_title VARCHAR(200);
BEGIN
    SELECT LOWER(TRIM(COALESCE(status, 'active')))
    INTO v_reviewer_status
    FROM users
    WHERE id = p_reviewer_user_id;

    IF NOT FOUND OR v_reviewer_status <> 'active' THEN
        RAISE EXCEPTION 'Akun peninjau tidak aktif atau tidak ditemukan.';
    END IF;

    SELECT *
    INTO v_doc
    FROM documents
    WHERE doc_code = p_doc_code
    FOR UPDATE;

    IF NOT FOUND OR v_doc.owner_user_id = p_reviewer_user_id OR v_doc.status <> 'MENUNGGU TTD' OR v_doc.admin_verified_at IS NULL THEN
        RAISE EXCEPTION 'Dokumen tidak sedang berada dalam tahap aktif untuk diminta revisi atau belum diterima oleh Admin.';
    END IF;

    SELECT *
    INTO v_active_step
    FROM signing_steps
    WHERE document_id = v_doc.id
      AND status <> 'completed'
    ORDER BY step_order ASC
    LIMIT 1
    FOR UPDATE;

    IF NOT FOUND OR v_active_step.status <> 'active' OR v_active_step.assigned_user_id <> p_reviewer_user_id THEN
        RAISE EXCEPTION 'Belum giliran Anda. Hanya penandatangan tahap aktif sesuai urutan yang dapat meminta revisi.';
    END IF;

    -- Validasi jabatan aktif untuk Mahasiswa Berpangkat (HIGH-07 / AGENTS.md §6.4)
    IF v_active_step.required_role = 'mahasiswa_berpangkat' THEN
        IF NOT EXISTS (
            SELECT 1
            FROM user_positions up
            WHERE up.user_id = p_reviewer_user_id
              AND CURRENT_DATE BETWEEN up.valid_from AND up.valid_until
        ) THEN
            RAISE EXCEPTION 'Masa jabatan Mahasiswa Berpangkat sudah berakhir sehingga tidak berwenang meminta revisi.';
        END IF;
    END IF;

    SELECT COALESCE(MAX(version_no), 1) + 1
    INTO v_target_ver_no
    FROM document_versions
    WHERE document_id = v_doc.id;

    IF TRIM(COALESCE(p_explicit_rev_code, '')) <> '' THEN
        out_rev_code := TRIM(p_explicit_rev_code);
    ELSE
        out_rev_code := fn_generate_unique_code('REV');
    END IF;

    v_title := COALESCE(NULLIF(TRIM(p_rev_title), ''), 'Catatan Perbaikan Dokumen');

    INSERT INTO revision_notes (
        rev_code, document_id, reviewer_user_id, target_version_no,
        title, summary, status
    )
    VALUES (
        out_rev_code, v_doc.id, p_reviewer_user_id, v_target_ver_no,
        v_title, COALESCE(p_rev_comment, ''), 'perlu_revisi'
    );

    UPDATE signing_steps
    SET status = 'revision',
        note = 'Perlu revisi',
        acted_at = CURRENT_TIMESTAMP
    WHERE id = v_active_step.id;

    UPDATE documents
    SET status = 'PERLU REVISI'
    WHERE id = v_doc.id;

    INSERT INTO notifications (
        user_id, document_id, rev_code, type, title, message, target_url
    )
    VALUES (
        v_doc.owner_user_id,
        v_doc.id,
        out_rev_code,
        'revision',
        'Dokumen Perlu Revisi',
        p_reviewer_name || ' meminta perbaikan pada dokumen ''' || v_doc.title || ''' (' || v_doc.doc_code || '): ' || v_title || '.',
        '/revisi?rev=' || out_rev_code
    );

    PERFORM fn_append_audit_log(
        p_reviewer_user_id,
        p_reviewer_name,
        COALESCE(v_active_step.stage_name, 'Peninjau'),
        v_doc.id,
        'Catatan Perbaikan Dokumen (' || out_rev_code || ' - ' || v_doc.doc_code || ')',
        encode(sha256(convert_to(out_rev_code || '|' || v_doc.doc_code || '|' || v_title, 'UTF8')), 'hex'),
        'PERLU REVISI',
        ''
    );
END;
$$;

-- 3.4 Alur Revisi (Tahap B): Pengaju mengunggah versi revisi (v2, v3, dst.)
CREATE OR REPLACE PROCEDURE sp_submit_revision_version(
    p_rev_code VARCHAR,
    p_owner_user_id INT,
    p_owner_name VARCHAR,
    p_owner_role VARCHAR,
    p_target_version_no INT,
    p_file_name VARCHAR,
    p_stored_upload_file VARCHAR,
    p_size_label VARCHAR,
    p_student_note TEXT,
    INOUT out_version_id INT DEFAULT NULL,
    INOUT out_version_no INT DEFAULT NULL
)
LANGUAGE plpgsql
AS $$
DECLARE
    v_rev RECORD;
    v_max_ver INT;
    v_step_signer RECORD;
BEGIN
    SELECT rn.id, rn.document_id, rn.reviewer_user_id, rn.status,
           d.owner_user_id, d.doc_code, d.title AS doc_title,
           COALESCE(d.flow_mode, 'berjenjang') AS flow_mode
    INTO v_rev
    FROM revision_notes rn
    JOIN documents d ON d.id = rn.document_id
    WHERE rn.rev_code = p_rev_code
    FOR UPDATE OF rn, d;

    IF NOT FOUND OR v_rev.owner_user_id <> p_owner_user_id OR v_rev.status <> 'perlu_revisi' THEN
        RAISE EXCEPTION 'Catatan revisi tidak valid atau sudah diselesaikan.';
    END IF;

    SELECT COALESCE(MAX(version_no), 1)
    INTO v_max_ver
    FROM document_versions
    WHERE document_id = v_rev.document_id;

    out_version_no := GREATEST(GREATEST(2, COALESCE(p_target_version_no, 2)), v_max_ver + 1);

    INSERT INTO document_versions (
        document_id, version_no, file_name, stored_upload_file, size_label, is_final
    )
    VALUES (
        v_rev.document_id,
        out_version_no,
        p_file_name,
        NULLIF(TRIM(COALESCE(p_stored_upload_file, '')), ''),
        COALESCE(NULLIF(TRIM(p_size_label), ''), '1.2 MB'),
        FALSE
    )
    RETURNING id INTO out_version_id;

    UPDATE revision_notes
    SET status = 'selesai',
        student_note = p_student_note,
        submitted_version_id = out_version_id,
        resolved_at = CURRENT_TIMESTAMP
    WHERE id = v_rev.id;

    -- Keamanan & Alur Revisi (CRIT-03 / AGENTS.md §2):
    -- Saat pengaju mengunggah versi baru (v2, v3, dst.), seluruh tahap tanda tangan diulang
    -- dari awal agar tidak ada tanda tangan versi lama yang dianggap menyetujui isi PDF baru.
    IF v_rev.flow_mode = 'paralel' THEN
        UPDATE signing_steps
        SET status = 'active',
            activated_at = CURRENT_TIMESTAMP,
            acted_at = NULL,
            note = 'Menunggu verifikasi ulang (revisi v' || out_version_no::TEXT || ')'
        WHERE document_id = v_rev.document_id;
    ELSE
        UPDATE signing_steps
        SET status = CASE WHEN step_order = 1 THEN 'active' ELSE 'pending' END,
            activated_at = CASE WHEN step_order = 1 THEN CURRENT_TIMESTAMP ELSE NULL END,
            acted_at = NULL,
            note = CASE
                WHEN step_order = 1 THEN 'Menunggu verifikasi ulang (revisi v' || out_version_no::TEXT || ')'
                ELSE 'Menunggu tahap sebelumnya'
            END
        WHERE document_id = v_rev.document_id;
    END IF;

    UPDATE documents
    SET status = 'MENUNGGU TTD',
        current_step_order = 1,
        completed_at = NULL
    WHERE id = v_rev.document_id;

    -- Notifikasi ke seluruh penandatangan yang tahapnya kembali aktif setelah revisi
    FOR v_step_signer IN
        SELECT DISTINCT assigned_user_id
        FROM signing_steps
        WHERE document_id = v_rev.document_id
          AND status = 'active'
          AND assigned_user_id IS NOT NULL
          AND assigned_user_id > 0
    LOOP
        INSERT INTO notifications (
            user_id, document_id, rev_code, type, title, message, target_url
        )
        VALUES (
            v_step_signer.assigned_user_id,
            v_rev.document_id,
            p_rev_code,
            'revision',
            'Berkas Revisi Diajukan Ulang',
            p_owner_name || ' telah mengunggah berkas perbaikan v' || out_version_no::TEXT || ' untuk ' || v_rev.doc_code || ' (' || p_rev_code || ' · ' || v_rev.doc_title || '). Seluruh tahap pengesahan dimulai ulang.',
            '/pengesahan?id=' || v_rev.doc_code
        );
    END LOOP;

    -- Beri tahu reviewer peminta revisi bila berbeda dari penandatangan tahap aktif
    IF v_rev.reviewer_user_id IS NOT NULL
       AND v_rev.reviewer_user_id > 0
       AND NOT EXISTS (
           SELECT 1 FROM signing_steps
           WHERE document_id = v_rev.document_id
             AND status = 'active'
             AND assigned_user_id = v_rev.reviewer_user_id
       ) THEN
        INSERT INTO notifications (
            user_id, document_id, rev_code, type, title, message, target_url
        )
        VALUES (
            v_rev.reviewer_user_id,
            v_rev.document_id,
            p_rev_code,
            'revision',
            'Berkas Revisi Diajukan Ulang',
            p_owner_name || ' telah mengunggah berkas perbaikan v' || out_version_no::TEXT || ' untuk ' || v_rev.doc_code || ' (' || p_rev_code || ' · ' || v_rev.doc_title || '). Alur pengesahan diulang dari tahap pertama.',
            '/pengesahan?id=' || v_rev.doc_code
        );
    END IF;

    PERFORM fn_append_audit_log(
        p_owner_user_id,
        p_owner_name,
        p_owner_role,
        v_rev.document_id,
        'Unggah Revisi Berkas (' || v_rev.doc_code || ' v' || out_version_no::TEXT || ')',
        encode(sha256(convert_to(p_rev_code || '|' || p_file_name || '|' || out_version_no::TEXT, 'UTF8')), 'hex'),
        'VALID',
        ''
    );
END;
$$;
