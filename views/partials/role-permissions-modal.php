<?php
use App\Helpers\Csrf;

$permGroup = $group ?? 'mahasiswa';
$permLabel = $modalRoleLabel ?? 'Mahasiswa';
$permMatrix = is_array($matrix ?? null) ? $matrix : [];
$superAdminView = !empty($isSuperAdmin);
?>
<div class="modal fade" id="modalRolePermissions" tabindex="-1" aria-labelledby="modalRolePermissionsLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered role-perm-modal-dialog">
        <div class="modal-content role-perm-modal-content">
            <form action="/peran/hak-akses" method="POST" class="role-perm-form">
                <?= Csrf::field() ?>
                <input type="hidden" name="group" value="<?= e($permGroup) ?>">

                <div class="role-perm-modal-header">
                    <div>
                        <h2 class="role-perm-modal-title mb-1" id="modalRolePermissionsLabel">Hak Akses Tugas</h2>
                        <p class="role-perm-modal-subtitle mb-0">
                            Pengaturan wewenang untuk peran <strong><?= e($permLabel) ?></strong>
                        </p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>

                <?php if ($permGroup === 'admin' && $superAdminView): ?>
                    <div class="role-perm-table-wrap">
                        <table class="table role-perm-table mb-0 align-middle">
                            <thead>
                                <tr>
                                    <th scope="col">TUGAS / HAK AKSES</th>
                                    <th scope="col" class="text-center">SUPER ADMIN</th>
                                    <th scope="col" class="text-center">ADMIN PRODI</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($permMatrix as $item):
                                    $taskKey = (string) ($item['task_key'] ?? '');
                                    $taskLabel = (string) ($item['task'] ?? $item['task_label'] ?? '');
                                    $allowSuper = (bool) ($item['admin'] ?? false);
                                    $allowProdi = (bool) ($item['admin_prodi'] ?? $allowSuper);
                                ?>
                                    <tr>
                                        <td>
                                            <span class="role-perm-task-label mb-0">
                                                <?= e($taskLabel) ?>
                                                <span class="role-perm-lock-tag" title="Dikunci oleh kebijakan keamanan sistem">
                                                    <i class="fa-solid fa-lock" aria-hidden="true"></i>
                                                    <span>Kebijakan Sistem</span>
                                                </span>
                                            </span>
                                        </td>
                                        <td class="text-center">
                                            <?php if ($allowSuper): ?>
                                                <input type="hidden" name="tasks[]" value="<?= e($taskKey) ?>">
                                            <?php endif; ?>
                                            <input
                                                type="checkbox"
                                                class="form-check-input role-perm-checkbox"
                                                aria-label="Super Admin: <?= e($taskLabel) ?>"
                                                <?= $allowSuper ? 'checked' : '' ?>
                                                disabled
                                                aria-disabled="true"
                                            >
                                        </td>
                                        <td class="text-center">
                                            <input
                                                type="checkbox"
                                                class="form-check-input role-perm-checkbox"
                                                aria-label="Admin Prodi: <?= e($taskLabel) ?>"
                                                <?= $allowProdi ? 'checked' : '' ?>
                                                disabled
                                                aria-disabled="true"
                                            >
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <p class="role-perm-policy-note mb-0">
                        <i class="fa-solid fa-shield-halved me-1" aria-hidden="true"></i>
                        Seluruh izin Super Admin &amp; Admin Prodi dikunci oleh standar pemisahan tugas: tidak dapat menandatangani, mendekripsi PDF, atau mengubah catatan audit.
                    </p>
                <?php else: ?>
                    <div class="role-perm-table-wrap">
                        <table class="table role-perm-table mb-0 align-middle">
                            <thead>
                                <tr>
                                    <th scope="col">TUGAS / HAK AKSES</th>
                                    <th scope="col" class="text-center">AKSI</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($permMatrix as $item):
                                    $taskKey = (string) ($item['task_key'] ?? '');
                                    $taskLabel = (string) ($item['task'] ?? $item['task_label'] ?? '');
                                    $isAllowed = match ($permGroup) {
                                        'dosen' => (bool) ($item['dosen'] ?? false),
                                        'admin' => (bool) ($item['admin'] ?? false),
                                        default => (bool) ($item['mahasiswa'] ?? false),
                                    };
                                    $lockVal = $item['locks'][$permGroup] ?? null;
                                    $isLocked = ($lockVal !== null);
                                    $inputId = 'permTask_' . preg_replace('/[^a-zA-Z0-9_]/', '_', $taskKey);
                                ?>
                                    <tr>
                                        <td>
                                            <label for="<?= e($inputId) ?>" class="role-perm-task-label mb-0">
                                                <?= e($taskLabel) ?>
                                                <?php if ($isLocked): ?>
                                                    <span class="role-perm-lock-tag" title="Dikunci oleh kebijakan keamanan sistem">
                                                        <i class="fa-solid fa-lock" aria-hidden="true"></i>
                                                        <span>Kebijakan Sistem</span>
                                                    </span>
                                                <?php endif; ?>
                                            </label>
                                        </td>
                                        <td class="text-center">
                                            <?php if ($isLocked && $isAllowed): ?>
                                                <input type="hidden" name="tasks[]" value="<?= e($taskKey) ?>">
                                            <?php endif; ?>
                                            <input
                                                type="checkbox"
                                                id="<?= e($inputId) ?>"
                                                name="<?= $isLocked ? '' : 'tasks[]' ?>"
                                                value="<?= e($taskKey) ?>"
                                                class="form-check-input role-perm-checkbox"
                                                <?= $isAllowed ? 'checked' : '' ?>
                                                <?= $isLocked ? 'disabled aria-disabled="true"' : '' ?>
                                            >
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>

                <div class="role-perm-modal-actions">
                    <button type="button" class="btn-role-modal-cancel" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn-role-modal-save">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>
