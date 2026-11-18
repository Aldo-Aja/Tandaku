<?php
declare(strict_types=1);

/**
 * Partial Komponen Bulk Action Bar (DESIGN.md §5 & §6: n DIPILIH + Konfirmasi Bulk Sign).
 */
$selectedCount = isset($checkedCount) ? max(0, (int) $checkedCount) : 0;
$isVisible = ($selectedCount > 0);
?>
<div class="bulk-action-bar <?= $isVisible ? '' : 'd-none' ?>" id="bulkActionBar" role="region" aria-label="Panel konfirmasi penandatanganan massal">
    <div class="bulk-action-bar-info">
        <span class="bulk-selected-pill font-mono">
            <span id="bulkSelectedCount"><?= $selectedCount ?></span> DIPILIH
        </span>
        <span class="bulk-action-bar-desc">
            Masukkan PIN 6-digit penandatangan untuk mengesahkan seluruh berkas terpilih sekaligus.
        </span>
    </div>

    <div class="bulk-action-bar-controls">
        <div class="bulk-pin-field-wrap">
            <label for="bulkPinInput" class="visually-hidden">Masukkan PIN 6-Digit untuk Bulk Sign</label>
            <input
                type="password"
                name="pin"
                id="bulkPinInput"
                class="form-control bulk-pin-input font-mono"
                inputmode="numeric"
                pattern="[0-9]*"
                maxlength="6"
                autocomplete="off"
                placeholder="PIN 6-Digit"
                aria-describedby="bulkPinError"
            >
        </div>

        <button type="submit" class="btn-confirm-bulk-sign" id="btnConfirmBulkSign">
            <img
                src="/assets/images/icon_bulk_sign.svg"
                alt=""
                width="24.6"
                height="19.1009"
                class="bulk-sign-btn-icon"
                aria-hidden="true"
            >
            <span>Konfirmasi Bulk Sign</span>
        </button>
    </div>

    <div class="signing-validation-error d-none w-100 mt-1" id="bulkPinError" role="alert"></div>
</div>
