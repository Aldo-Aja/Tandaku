<?php
declare(strict_types=1);

/**
 * Partial Komponen Bulk Action Bar & Modal Konfirmasi PIN 6-Digit (Figma 61:5449 & 61:5939).
 */
$selectedCount = isset($checkedCount) ? max(0, (int) $checkedCount) : 0;
$isVisible = ($selectedCount > 0);
$pinLockInfo = isset($pinLock) && is_array($pinLock) ? $pinLock : [];
$isBulkPinLocked = !empty($pinLockInfo['locked']);
$bulkLockSeconds = max(0, (int) ($pinLockInfo['remaining_seconds'] ?? 0));
$bulkLockMsg = $isBulkPinLocked
    ? ((string) ($pinLockInfo['error'] ?? '') !== '' ? (string) $pinLockInfo['error'] : 'Terlalu banyak percobaan PIN yang gagal. Kolom PIN dikunci sementara selama 15 menit demi keamanan.')
    : '';
$bulkLockFormatted = sprintf('%02d:%02d', (int) floor($bulkLockSeconds / 60), $bulkLockSeconds % 60);
?>
<div
    class="bulk-action-bar dosen-bulk-bar <?= $isVisible ? '' : 'd-none' ?>"
    id="bulkActionBar"
    data-pin-locked="<?= $isBulkPinLocked ? '1' : '0' ?>"
    data-pin-lockout-seconds="<?= $bulkLockSeconds ?>"
    role="region"
    aria-label="Panel konfirmasi penandatanganan massal"
>
    <div class="bulk-action-bar-info">
        <span class="bulk-selected-pill font-mono">
            <span id="bulkSelectedCount"><?= $selectedCount ?></span> DIPILIH
        </span>
        <span class="bulk-action-bar-desc">
            Klik konfirmasi untuk memasukkan PIN 6-digit dan mengesahkan seluruh berkas terpilih sekaligus.
        </span>
    </div>

    <div class="bulk-action-bar-controls">
        <button
            type="button"
            class="btn-open-bulk-pin-modal"
            id="btnOpenBulkPinModal"
            <?= $isBulkPinLocked ? 'disabled aria-disabled="true"' : '' ?>
        >
            <img
                src="/assets/images/icon_bulk_sign.svg"
                alt=""
                width="20"
                height="16"
                class="bulk-sign-btn-icon"
                aria-hidden="true"
            >
            <span>Konfirmasi TTD Massal</span>
        </button>
    </div>
</div>

<!-- Modal Masukkan PIN 6-Digit untuk Bulk Sign (Figma 61:5939) -->
<div class="modal fade" id="bulkPinModal" tabindex="-1" aria-labelledby="bulkPinModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered dosen-pin-modal-dialog">
        <div class="modal-content dosen-pin-modal-content">
            <div class="dosen-pin-modal-header">
                <div>
                    <h2 class="signing-card-title mb-1" id="bulkPinModalTitle">Masukkan PIN 6-Digit</h2>
                    <p class="signing-card-subtitle mb-0">
                        Masukkan 6 digit PIN otorisasi untuk mengesahkan <strong id="bulkModalCountText"><?= $selectedCount ?></strong> dokumen terpilih secara massal.
                    </p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup modal PIN"></button>
            </div>

            <div class="dosen-pin-modal-body">
                <div class="signing-pin-boxes-wrap mb-3">
                    <?php partial('pin-input', [
                        'pinState'      => 'empty',
                        'inputPrefix'   => 'bulkPinDigit',
                        'hiddenInputId' => 'bulkPinInput',
                        'errorId'       => 'bulkPinError',
                        'pinDisabled'   => $isBulkPinLocked,
                        'groupLabelId'  => 'bulkPinModalTitle',
                        'formId'        => 'bulkSignForm',
                    ]); ?>
                    <div class="signing-validation-error <?= $isBulkPinLocked ? '' : 'd-none' ?>" id="bulkPinError" role="alert"><?= $isBulkPinLocked ? e($bulkLockMsg) : '' ?></div>
                    <div class="pin-lockout-countdown <?= $isBulkPinLocked ? '' : 'd-none' ?>" id="bulkPinLockBanner" role="status" aria-live="polite">
                        <i class="fa-solid fa-lock" aria-hidden="true"></i>
                        <span>Bisa diisi kembali dalam <strong id="bulkPinCountdown"><?= e($bulkLockFormatted) ?></strong></span>
                    </div>
                </div>

                <div class="dosen-visual-mode-group mb-3">
                    <label for="bulkVisualMode" class="dosen-visual-mode-label">Mode Visual Tanda Tangan</label>
                    <div class="dosen-visual-select-wrap">
                        <select name="visual_mode" id="bulkVisualMode" form="bulkSignForm" class="form-select dosen-visual-select">
                            <option value="qr_and_signature" selected>Kode QR + Tanda Tangan Visual</option>
                            <option value="signature_only">Tanda Tangan Visual Saja</option>
                            <option value="qr_only">Kode QR Saja</option>
                        </select>
                        <img
                            src="/assets/images/icon_chevron_down.svg"
                            alt=""
                            width="14"
                            height="8"
                            class="dosen-visual-chevron"
                            aria-hidden="true"
                        >
                    </div>
                </div>

                <button
                    type="submit"
                    form="bulkSignForm"
                    class="btn-confirm-ttd w-100"
                    id="btnConfirmBulkSign"
                    <?= $isBulkPinLocked ? 'disabled aria-disabled="true"' : '' ?>
                >
                    Konfirmasi TTD
                </button>
            </div>
        </div>
    </div>
</div>
