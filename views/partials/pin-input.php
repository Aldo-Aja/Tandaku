<?php
declare(strict_types=1);

/**
 * Partial Komponen Input PIN 6-Digit (DESIGN.md §5, §6, §10 & Figma 34:8768 / 34:8816).
 *
 * State yang didukung:
 * - 'empty'    : 6 kotak kosong, kotak pertama siap fokus
 * - 'partial'  : Frame 2 (34:8735) — 3 digit terisi (• • •), kotak ke-4 aktif (#4f39f6), kotak 5-6 kosong
 * - 'complete' : Frame 3 (34:8783) — 6 digit terisi penuh (• • • • • •) dengan border hijau (#288264)
 */
$state = isset($pinState) && is_string($pinState) && in_array($pinState, ['empty', 'partial', 'complete'], true)
    ? $pinState
    : 'empty';
$prefix = isset($inputPrefix) && is_string($inputPrefix) && $inputPrefix !== '' ? $inputPrefix : 'pinDigit';
$hiddenId = isset($hiddenInputId) && is_string($hiddenInputId) && $hiddenInputId !== '' ? $hiddenInputId : 'combinedPinInput';
$hiddenName = isset($hiddenInputName) && is_string($hiddenInputName) && $hiddenInputName !== '' ? $hiddenInputName : 'pin';
$digitsName = isset($digitsInputName) && is_string($digitsInputName) && $digitsInputName !== '' ? $digitsInputName : 'pin_digits[]';
$describedBy = isset($errorId) && is_string($errorId) && $errorId !== '' ? $errorId : 'pinValidationError';
$isDisabled = !empty($pinDisabled);
$formAttr = isset($formId) && is_string($formId) && trim($formId) !== ''
    ? ' form="' . e(trim($formId)) . '"'
    : '';
$groupAriaAttr = isset($groupLabelId) && is_string($groupLabelId) && $groupLabelId !== ''
    ? 'aria-labelledby="' . e($groupLabelId) . '"'
    : 'aria-label="Input 6 digit PIN otorisasi"';

if ($isDisabled) {
    $digitValues = ['', '', '', '', '', ''];
    $activeSlot = 0;
} elseif ($state === 'complete') {
    $digitValues = ['0', '0', '0', '0', '0', '0'];
    $activeSlot = 6;
} elseif ($state === 'partial') {
    $digitValues = ['1', '2', '3', '8', '', ''];
    $activeSlot = 4;
} else {
    $digitValues = ['', '', '', '', '', ''];
    $activeSlot = 1;
}

$combinedValue = implode('', $digitValues);
$isAllFilled = (!$isDisabled && strlen($combinedValue) === 6);
?>
<div class="pin-boxes-row <?= $isAllFilled ? 'is-pin-complete' : '' ?> <?= $isDisabled ? 'is-pin-locked' : '' ?>" data-pin-group="<?= e($prefix) ?>" data-hidden-target="<?= e($hiddenId) ?>" <?= $isDisabled ? 'data-pin-locked="1"' : '' ?> role="group" <?= $groupAriaAttr ?>>
    <input type="hidden" name="<?= e($hiddenName) ?>" id="<?= e($hiddenId) ?>" value="<?= e($combinedValue) ?>"<?= $formAttr ?>>

    <?php for ($slot = 1; $slot <= 6; $slot++):
        $val = $digitValues[$slot - 1] ?? '';
        $isFilled = ($val !== '');
        $isActive = (!$isDisabled && !$isAllFilled && $slot === $activeSlot);
        $inputId = $prefix . $slot;
        $boxClasses = ['pin-digit-box'];
        if ($isFilled) {
            $boxClasses[] = 'is-filled';
        }
        if ($isActive) {
            $boxClasses[] = 'is-active-box';
        }
        if ($isAllFilled) {
            $boxClasses[] = 'is-pin-complete';
        }
    ?>
        <div class="pin-digit-slot">
            <label for="<?= e($inputId) ?>" class="visually-hidden">Digit PIN ke-<?= $slot ?></label>
            <input
                type="password"
                name="<?= e($digitsName) ?>"
                id="<?= e($inputId) ?>"
                value="<?= e($val) ?>"
                class="<?= e(implode(' ', $boxClasses)) ?>"
                inputmode="numeric"
                pattern="[0-9]*"
                maxlength="1"
                autocomplete="off"
                data-pin-slot="<?= $slot ?>"
                aria-describedby="<?= e($describedBy) ?>"<?= $formAttr ?>
                <?= $isDisabled ? 'disabled aria-disabled="true"' : 'required' ?>
            >
        </div>
    <?php endfor; ?>
</div>
