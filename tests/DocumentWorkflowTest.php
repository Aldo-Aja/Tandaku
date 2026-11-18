<?php

declare(strict_types=1);

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

require_once dirname(__DIR__) . '/vendor/autoload.php';

\App\Core\Env::load(dirname(__DIR__) . '/.env');

use App\Helpers\Session;
use App\Models\Document;

$passed = 0;
$failed = 0;

function assertTrue(bool $condition, string $label): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
}

function assertSameValue(mixed $expected, mixed $actual, string $label): void
{
    global $passed, $failed;
    if ($expected === $actual) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        $expStr = var_export($expected, true);
        $actStr = var_export($actual, true);
        echo "[FAIL] {$label} (expected {$expStr}, got {$actStr})\n";
    }
}

function renderViewString(string $viewPath, array $data = []): string
{
    extract($data);
    ob_start();
    include dirname(__DIR__) . '/views/pages/' . $viewPath . '.php';
    return (string) ob_get_clean();
}

function resetTestDbAndStorage(): void
{
    $db = \App\Core\Database::getConnection();
    if ($db) {
        $db->exec('TRUNCATE TABLE audit_logs, verification_codes, revision_notes, signatures, signing_steps, document_page_hashes, document_versions, documents, user_signatures RESTART IDENTITY CASCADE');
        $defaultPinHash = password_hash('123456', PASSWORD_DEFAULT);
        $db->prepare("UPDATE user_pins SET pin_hash = :hash, failed_attempts = 0, locked_until = NULL")->execute([':hash' => $defaultPinHash]);
    }
    foreach ([dirname(__DIR__) . '/storage/uploads/*.pdf', dirname(__DIR__) . '/storage/encrypted/*.enc'] as $globPattern) {
        foreach (glob($globPattern) ?: [] as $fPath) {
            @unlink($fPath);
        }
    }
}

/**
 * Fixture generator murni untuk unit test pagination/filter/render UI tanpa data dummy di model produksi.
 */
function makeFixtureDocs(int $count, array $owner, int $revisionCount = 6): array
{
    $docs = [];
    $baseTs = strtotime('2026-10-21 10:00:00');
    for ($i = 0; $i < $count; $i++) {
        $seq = 842 - $i;
        $ts = $baseTs - ($i * 86400);
        $iso = date('Y-m-d', $ts);
        $disp = date('d-m-Y', $ts);
        $isRev = $i < $revisionCount;
        $status = $isRev ? 'PERLU REVISI' : ($i % 3 === 0 ? 'SELESAI' : 'MENUNGGU TTD');
        $docs[] = [
            'id'              => sprintf('DOC-2026-%05d', $seq),
            'title'           => $i === 0 ? 'Lembar Pengesahan Sidang Tugas Akhir' : ($i % 2 === 0 ? "Surat Pengantar Magang #{$seq}" : "Permohonan Riset #{$seq}"),
            'category'        => $i % 2 === 0 ? 'Magang' : 'Tugas Akhir',
            'status'          => $status,
            'action_label'    => $status === 'PERLU REVISI' ? 'Ajukan Ulang' : ($status === 'SELESAI' ? 'Unduh' : 'Lihat'),
            'owner_email'     => $owner['email'],
            'owner_name'      => $owner['name'],
            'signer_emails'   => ['dosen@stu.pnj.ac.id'],
            'active_step_order' => 1,
            'submitted_iso'   => $iso,
            'submitted_at'    => $disp,
            'signed_iso'      => $status === 'SELESAI' ? $iso : '',
            'signed_at'       => $status === 'SELESAI' ? $disp : '',
            'current_stage'   => $status === 'SELESAI' ? 'Selesai Disahkan' : 'Dosen Pembimbing',
            'last_signer'     => 'Dr. Bambang Sutrisno, M.T.',
            'revision_note'   => $isRev ? 'Perbaiki lampiran berkas.' : '',
            'steps'           => [
                ['step_order' => 0, 'actor' => 'Mahasiswa', 'name' => $owner['name'], 'status' => 'completed', 'note' => 'Berkas PDF diunggah', 'time' => $disp],
                ['step_order' => 1, 'actor' => 'Dosen Pembimbing', 'name' => 'Dr. Bambang Sutrisno, M.T.', 'status' => $status === 'SELESAI' ? 'completed' : 'active', 'note' => 'Tahap aktif', 'time' => $disp],
                ['step_order' => 2, 'actor' => 'Koordinator Prodi', 'name' => 'Budi Santoso, S.T., M.Kom.', 'status' => $status === 'SELESAI' ? 'completed' : 'pending', 'note' => 'Belum dimulai', 'time' => ''],
                ['step_order' => 3, 'actor' => 'Pengesahan Kajur', 'name' => 'Dr. Eng. Rusmadi, S.T., M.T.', 'status' => $status === 'SELESAI' ? 'completed' : 'pending', 'note' => 'Belum dimulai', 'time' => ''],
            ],
            'files'           => [['name' => "Dokumen_{$seq}_v1.pdf", 'version' => 'v1', 'size' => '240 KB', 'date' => $disp]],
            'audit_logs'      => [],
        ];
    }
    return $docs;
}

resetTestDbAndStorage();

echo "=== 1. Unit & Access Control Tests (Clean Initial State + PostgreSQL Document Model) ===\n";

$dewi = ['id' => 4, 'name' => 'Dewi Lestari', 'email' => 'mahasiswa@stu.pnj.ac.id', 'role' => 'mahasiswa'];
$kahim = ['id' => 3, 'name' => 'Ahmad Fauzi (Ketua Himpunan)', 'email' => 'kahim@stu.pnj.ac.id', 'role' => 'mahasiswa_berpangkat'];
$newStudent = ['id' => 99, 'name' => 'Siti Baru', 'email' => 'baru@stu.pnj.ac.id', 'role' => 'mahasiswa'];
$dosen = ['id' => 2, 'name' => 'Dr. Bambang Sutrisno, M.T.', 'email' => 'dosen@stu.pnj.ac.id', 'role' => 'dosen'];
$budi = ['id' => 6, 'name' => 'Budi Santoso, S.T., M.Kom.', 'email' => 'budi.santoso@stu.pnj.ac.id', 'role' => 'dosen'];
$admin = ['id' => 1, 'name' => 'Admin Jurusan TIK', 'email' => 'admin@stu.pnj.ac.id', 'role' => 'admin_jurusan'];

// Verifikasi awal: PostgreSQL bersih tanpa file/TTD dummy bawaan
assertSameValue(0, count(Document::allForUser($dewi)), 'Initial clean state: Dewi Lestari sees 0 dummy documents');
assertSameValue(0, count(Document::allForUser($kahim)), 'Initial clean state: Kahim sees 0 dummy documents');
assertSameValue(0, count(Document::allForUser($dosen)), 'Initial clean state: Dosen sees 0 own dummy documents');
assertSameValue(0, count(Document::signingQueueForUser($dosen)), 'Initial clean state: Dosen signing queue has 0 dummy documents');
assertSameValue(0, count(Document::allForUser($admin)), 'Initial clean state: Admin sees 0 dummy documents');
assertSameValue(0, count(Document::revisionsForUser($dewi)), 'Initial clean state: Catatan Revisi has 0 dummy entries');

// Buat dokumen nyata di PostgreSQL untuk uji akses lintas-role & IDOR
$doc4Step = Document::recordSubmission($dewi, [
    'id'       => 'DOC-2026-00842',
    'title'    => 'Lembar Pengesahan Sidang Tugas Akhir',
    'category' => 'Tugas Akhir',
    'signers'  => ['1', '3', '4'], // 3 penandatangan = 4 tahap (Diajukan + 3)
    'size'     => '1.2 MB',
]);
$doc3Step = Document::recordSubmission($dewi, [
    'id'       => 'DOC-2026-00798',
    'title'    => 'Surat Izin Penelitian Lab TIK',
    'category' => 'Penelitian',
    'signers'  => ['1', '3'], // 2 penandatangan = 3 tahap
    'size'     => '850 KB',
]);
// Selesaikan $doc3Step di PostgreSQL (Dosen tahap 1 + Budi tahap 2 + Kriptografi)
Document::recordSignature($dosen, $doc3Step);
$doc3StepAfter1 = Document::findForUser('DOC-2026-00798', $dewi);
$finDoc3Meta = \App\Services\ProsesKriptografi::finalize($doc3StepAfter1, $budi);
Document::recordSignature($budi, $doc3StepAfter1, $finDoc3Meta);
$doc3Step = Document::findForUser('DOC-2026-00798', $dewi);

$docKahimUnit = Document::recordSubmission($kahim, [
    'id'       => 'DOC-2026-00839',
    'title'    => 'Proposal Kegiatan HIMA TIK 2026',
    'category' => 'Kemahasiswaan',
    'signers'  => ['1'],
    'size'     => '940 KB',
]);

$dewiDocsDb = Document::allForUser($dewi);
$kahimDocsDb = Document::allForUser($kahim);
$newStudentDocs = Document::allForUser($newStudent);
$dosenQueueDb = Document::signingQueueForUser($dosen);
$adminDocsDb = Document::allForUser($admin);

assertSameValue(2, count($dewiDocsDb), 'Dewi Lestari sees her 2 submitted PostgreSQL documents');
assertSameValue(1, count($kahimDocsDb), 'Ahmad Fauzi sees his 1 submitted PostgreSQL document');
assertSameValue(0, count($newStudentDocs), 'New student with no submissions sees 0 documents');
assertSameValue(3, count($dosenQueueDb), 'Dosen sees assigned documents across submitted & signed records');
assertSameValue(3, count($adminDocsDb), 'Admin sees metadata for all 3 PostgreSQL documents');

assertTrue(Document::findForUser('DOC-2026-00839', $dewi) === null, 'IDOR check: Dewi cannot access Kahim document DOC-2026-00839');
assertTrue(Document::findForUser('DOC-2026-00842', $kahim) === null, 'IDOR check: Kahim cannot access Dewi document DOC-2026-00842');
assertTrue(Document::findForUser('DOC-2026-00842', $dewi) !== null, 'Dewi can access her own document DOC-2026-00842');
assertTrue(Document::findForUser('DOC-2026-00798', $dewi) !== null, 'Dewi can access her completed document DOC-2026-00798');
assertTrue(Document::findForUser('NON-EXISTENT-999', $dewi) === null, 'Unknown document ID returns null');

$adminDoc00798 = Document::findForUser('DOC-2026-00798', $admin);
assertSameValue('Lihat', $adminDoc00798['action_label'] ?? null, 'Admin action label is Lihat even for SELESAI (no download)');

echo "\n=== 2. Condition 1: Banyak Dokumen + Pagination + Ellipsis ===\n";

$dewiDocs = makeFixtureDocs(52, $dewi, 6);
$kahimDocs = makeFixtureDocs(14, $kahim, 1);

$manyRes = Document::filterAndPaginate($dewiDocs, ['page' => '1', 'per_page' => '10', 'sort' => 'desc']);
assertSameValue(52, $manyRes['pagination']['total'], 'Many docs total is 52');
assertSameValue(6, $manyRes['pagination']['total_pages'], 'Many docs total_pages is 6 at per_page=10');
assertSameValue(10, count($manyRes['items']), 'Page 1 returns 10 items');
assertSameValue(1, $manyRes['pagination']['from'], 'Page 1 from=1');
assertSameValue(10, $manyRes['pagination']['to'], 'Page 1 to=10');

$manyHtml = renderViewString('document/index', [
    'userName'   => $dewi['name'],
    'userRole'   => $dewi['role'],
    'documents'  => $manyRes['items'],
    'categories' => $manyRes['categories'],
    'filters'    => $manyRes['filters'],
    'hasFilters' => $manyRes['has_filters'],
    'pagination' => $manyRes['pagination'],
]);

assertTrue(str_contains($manyHtml, 'Menampilkan 1-10 dari 52 data'), 'Many docs footer shows Menampilkan 1-10 dari 52 data');
assertTrue(str_contains($manyHtml, 'class="pagination-controls"'), 'Many docs renders pagination controls');
assertTrue(str_contains($manyHtml, 'class="pagination-ellipsis"'), 'Many docs renders ellipsis when total_pages > 5');
assertTrue(str_contains($manyHtml, 'DOC-2026-00842'), 'Many docs renders newest DOC-2026-00842 on page 1');
assertTrue(!str_contains($manyHtml, 'Lorem ipsum') && !str_contains($manyHtml, 'Belum Ada FIle'), 'No Lorem ipsum or typo in rendered HTML');

// Verify date format DD-MM-YYYY on all rendered dates
foreach ($manyRes['items'] as $item) {
    assertTrue((bool) preg_match('/^\d{2}-\d{2}-\d{4}$/', $item['submitted_at']), "Date {$item['submitted_at']} matches DD-MM-YYYY");
}

// Page clamping & invalid per_page fallback
$clampRes = Document::filterAndPaginate($dewiDocs, ['page' => '999', 'per_page' => '999', 'sort' => 'invalid']);
assertSameValue(10, $clampRes['pagination']['per_page'], 'Invalid per_page falls back to 10');
assertSameValue(6, $clampRes['pagination']['page'], 'Oversized page clamps to total_pages (6)');
assertSameValue('desc', $clampRes['pagination']['sort'], 'Invalid sort falls back to desc');

$negRes = Document::filterAndPaginate($dewiDocs, ['page' => '-5', 'per_page' => '5']);
assertSameValue(1, $negRes['pagination']['page'], 'Negative page clamps to 1');
assertSameValue(11, $negRes['pagination']['total_pages'], '52 docs at per_page=5 produces 11 pages');

echo "\n=== 3. Condition 2: Dokumen Sedikit (6 items, No Pagination Controls) ===\n";

$fewRes = Document::filterAndPaginate($dewiDocs, ['status' => 'PERLU REVISI', 'per_page' => '10']);
assertSameValue(6, $fewRes['pagination']['total'], 'Filtering PERLU REVISI yields 6 documents');
assertSameValue(1, $fewRes['pagination']['total_pages'], '6 docs with per_page=10 yields 1 page');
assertSameValue(1, $fewRes['pagination']['from'], 'Few docs from=1');
assertSameValue(6, $fewRes['pagination']['to'], 'Few docs to=6');

$fewHtml = renderViewString('document/index', [
    'userName'   => $dewi['name'],
    'userRole'   => $dewi['role'],
    'documents'  => $fewRes['items'],
    'categories' => $fewRes['categories'],
    'filters'    => $fewRes['filters'],
    'hasFilters' => $fewRes['has_filters'],
    'pagination' => $fewRes['pagination'],
]);

assertTrue(str_contains($fewHtml, 'Menampilkan 1-6 dari 6 data'), 'Few docs footer shows Menampilkan 1-6 dari 6 data');
assertTrue(!str_contains($fewHtml, 'class="pagination-controls"'), 'Few docs omits pagination-controls when total_pages === 1');
assertTrue(str_contains($fewHtml, 'id="documentPerPage"'), 'Few docs retains per_page selector');

// Changing per_page=5 on those same 6 items turns pagination ON
$fewPagedRes = Document::filterAndPaginate($dewiDocs, ['status' => 'PERLU REVISI', 'per_page' => '5']);
assertSameValue(2, $fewPagedRes['pagination']['total_pages'], '6 docs with per_page=5 yields 2 pages');
$fewPagedHtml = renderViewString('document/index', [
    'userName'   => $dewi['name'],
    'userRole'   => $dewi['role'],
    'documents'  => $fewPagedRes['items'],
    'categories' => $fewPagedRes['categories'],
    'filters'    => $fewPagedRes['filters'],
    'hasFilters' => $fewPagedRes['has_filters'],
    'pagination' => $fewPagedRes['pagination'],
]);
assertTrue(str_contains($fewPagedHtml, 'class="pagination-controls"'), 'Changing per_page=5 on 6 docs reveals pagination controls');

echo "\n=== 4. Condition 3: Belum Pernah Ada Dokumen (0 items) & Filtered Empty ===\n";

$emptyRes = Document::filterAndPaginate($newStudentDocs, []);
assertSameValue(0, $emptyRes['pagination']['total'], 'Empty user yields total=0');
assertSameValue(0, $emptyRes['pagination']['from'], 'Empty user yields from=0');
assertSameValue(0, $emptyRes['pagination']['to'], 'Empty user yields to=0');

$emptyHtml = renderViewString('document/index', [
    'userName'   => $newStudent['name'],
    'userRole'   => $newStudent['role'],
    'documents'  => $emptyRes['items'],
    'categories' => $emptyRes['categories'],
    'filters'    => $emptyRes['filters'],
    'hasFilters' => $emptyRes['has_filters'],
    'pagination' => $emptyRes['pagination'],
]);

assertTrue(str_contains($emptyHtml, '/assets/images/icon_dokumenkosong.svg'), 'Empty state renders icon_dokumenkosong.svg');
assertTrue(str_contains($emptyHtml, 'Belum Ada File'), 'Empty state renders Belum Ada File (typo fixed)');
assertTrue(str_contains($emptyHtml, 'Menampilkan 0 dari 0 data'), 'Empty state footer shows Menampilkan 0 dari 0 data');
assertTrue(!str_contains($emptyHtml, 'class="pagination-controls"'), 'Empty state omits pagination controls');
assertTrue(!str_contains($emptyHtml, 'Reset Filter'), 'Unfiltered empty user does not show Reset Filter button');

$xssSearchRes = Document::filterAndPaginate($dewiDocs, ['q' => '<script>alert(1)</script>']);
assertSameValue(0, $xssSearchRes['pagination']['total'], 'Unmatched XSS query returns 0 items');
$xssHtml = renderViewString('document/index', [
    'userName'   => $dewi['name'],
    'userRole'   => $dewi['role'],
    'documents'  => $xssSearchRes['items'],
    'categories' => $xssSearchRes['categories'],
    'filters'    => $xssSearchRes['filters'],
    'hasFilters' => $xssSearchRes['has_filters'],
    'pagination' => $xssSearchRes['pagination'],
]);
assertTrue(!str_contains($xssHtml, '<script>alert(1)</script>'), 'XSS payload in search query is escaped');
assertTrue(str_contains($xssHtml, '&lt;script&gt;alert(1)&lt;/script&gt;'), 'Escaped search text appears safely in chip');
assertTrue(str_contains($xssHtml, 'Reset Filter'), 'Filtered empty state provides Reset Filter link');

// Date filter edge cases (invalid dates ignored safely; valid range filters accurately)
$badDateRes = Document::filterAndPaginate($dewiDocs, ['date_from' => 'not-a-date', 'date_to' => '2026-99-99']);
assertSameValue(52, $badDateRes['pagination']['total'], 'Invalid date parameters are safely ignored');

$rangeRes = Document::filterAndPaginate($dewiDocs, ['date_from' => '2026-10-15', 'date_to' => '2026-10-20']);
assertSameValue(6, $rangeRes['pagination']['total'], 'Date range 2026-10-15..2026-10-20 matches exactly 6 docs');

$ascRes = Document::filterAndPaginate($dewiDocs, ['sort' => 'asc', 'per_page' => '5']);
assertTrue($ascRes['items'][0]['submitted_iso'] <= $ascRes['items'][1]['submitted_iso'], 'Ascending sort orders oldest first');

// Array query parameters should not throw Array-to-string conversion warnings
$arrParamRes = Document::filterAndPaginate($dewiDocs, [
    'q'         => ['bad'],
    'status'    => ['bad'],
    'category'  => ['bad'],
    'date_from' => ['bad'],
    'date_to'   => ['bad'],
    'sort'      => ['bad'],
    'page'      => ['bad'],
    'per_page'  => ['bad'],
]);
assertSameValue(52, $arrParamRes['pagination']['total'], 'Array query params fall back safely without warnings');

// Search chip clear link preserves per_page and sort
$chipRes = Document::filterAndPaginate($dewiDocs, ['q' => 'Magang', 'per_page' => '5', 'sort' => 'asc']);
$chipHtml = renderViewString('document/index', [
    'userName'   => $dewi['name'],
    'userRole'   => $dewi['role'],
    'documents'  => $chipRes['items'],
    'categories' => $chipRes['categories'],
    'filters'    => $chipRes['filters'],
    'hasFilters' => $chipRes['has_filters'],
    'pagination' => $chipRes['pagination'],
]);
assertTrue(str_contains($chipHtml, 'per_page=5') && str_contains($chipHtml, 'sort=asc'), 'Clear search chip preserves per_page and sort');

echo "\n=== 5. Conditions 4 & 5: Pelacakan Dokumen (4-Step Active & 3-Step 100% Completed) ===\n";

$html4Step = renderViewString('tracking/detail', [
    'userName' => $dewi['name'],
    'userRole' => $dewi['role'],
    'doc'      => $doc4Step,
]);

assertTrue(str_contains($html4Step, 'Semua pengajuan'), 'Tracking page uses back link Semua pengajuan');
assertTrue(str_contains($html4Step, '--step-count: 4;'), 'Frame 4 tracking renders 4 dynamic steps');
assertTrue(str_contains($html4Step, 'fa-hourglass-half'), 'Frame 4 active step renders hourglass icon');
assertTrue(!str_contains($html4Step, 'width: 100%;'), 'Frame 4 capsule fill is partial (not 100%)');
assertTrue(str_contains($html4Step, 'fa-solid fa-download') && !str_contains($html4Step, 'fa-arrow-down-to-line'), 'Tracking uses FA Free download icon instead of FA Pro icon');
assertTrue((bool) preg_match('/\d{2}-\d{2}-\d{4}/', $html4Step), 'File dates use DD-MM-YYYY format');

$html3Step = renderViewString('tracking/detail', [
    'userName' => $dewi['name'],
    'userRole' => $dewi['role'],
    'doc'      => $doc3Step,
]);

assertTrue(str_contains($html3Step, '--step-count: 3;'), 'Frame 5 tracking renders 3 dynamic steps');
assertTrue(str_contains($html3Step, 'width: 100%;'), 'Frame 5 completed tracking fills capsule 100%');
assertTrue(str_contains($html3Step, 'Unduh Dokumen Final'), 'Completed document shows Unduh Dokumen Final CTA');

$htmlAdminDetail = renderViewString('tracking/detail', [
    'userName' => $admin['name'],
    'userRole' => $admin['role'],
    'doc'      => $doc3Step,
]);
assertTrue(!str_contains($htmlAdminDetail, '/dokumen/unduh'), 'Admin detail view does not expose download links');
assertTrue(str_contains($htmlAdminDetail, 'fa-lock'), 'Admin detail view shows metadata-only lock indicator');

echo "\n=== 6. PostgreSQL Submission Integration ===\n";
Session::start();
$created = Document::recordSubmission($dewi, [
    'id'      => 'DOC-2026-00999',
    'title'   => 'Surat Pengantar Riset Mahasiswa',
    'signers' => ['1', '3'],
]);
$afterSubmit = Document::allForUser($dewi);
assertSameValue(3, count($afterSubmit), 'Submitting document increases Dewi DB count from 2 to 3');
assertSameValue('DOC-2026-00999', $afterSubmit[0]['id'], 'Newly submitted document appears first in user list');
assertSameValue(3, count($afterSubmit[0]['steps']), 'Submitted document with 2 signers creates 3 tracking steps (Diajukan + 2)');
assertSameValue(['dosen@stu.pnj.ac.id', 'budi.santoso@stu.pnj.ac.id'], $afterSubmit[0]['signer_emails'], 'Document derives signer_emails from real PostgreSQL directory');

$createdNoDosen = Document::recordSubmission($dewi, [
    'id'      => 'DOC-2026-00998',
    'title'   => 'Surat Kajur Saja',
    'signers' => ['4'],
]);
assertSameValue(['rusmadi@stu.pnj.ac.id'], $createdNoDosen['signer_emails'], 'Document with signer 4 assigns Kajur without hardcoding dosen@stu.pnj.ac.id');

echo "\n=== 6b. Meminta Dokumen View & Static Asset Checks (Frames 1-3) ===\n";
$sampleSigners = [
    ['id' => '1', 'name' => 'Dr. Bambang Sutrisno, M.T.', 'role' => 'Dosen Pembimbing'],
    ['id' => '2', 'name' => 'Iwan Sonjaya, S.T., M.T.', 'role' => 'Dosen Pengampu'],
    ['id' => '3', 'name' => 'Budi Santoso, S.T., M.Kom.', 'role' => 'Koordinator Prodi'],
    ['id' => '4', 'name' => 'Dr. Eng. Rusmadi, S.T., M.T.', 'role' => 'Ketua Jurusan TIK'],
    ['id' => '5', 'name' => 'Ahmad Fauzi', 'role' => 'Ketua Himpunan Mahasiswa TIK'],
];

$mintaFrame1Html = renderViewString('document/create', [
    'userName'   => $dewi['name'],
    'userRole'   => $dewi['role'],
    'signers'    => $sampleSigners,
    'maxSigners' => 4,
]);
assertTrue(str_contains($mintaFrame1Html, 'MEMINTA DOKUMEN'), 'Minta view renders MEMINTA DOKUMEN heading');
assertTrue(str_contains($mintaFrame1Html, 'Dewi Lestari | Jurusan Teknik Informatika &amp; Komputer PNJ'), 'Minta view renders real user subtitle');
assertTrue(!str_contains($mintaFrame1Html, 'Aldodos') && !str_contains($mintaFrame1Html, 'Lorem ipsum'), 'Minta view removes Figma placeholders (Aldodos/Lorem ipsum)');
assertTrue(!str_contains($mintaFrame1Html, 'localhost:3845'), 'Minta view has zero temporary Figma localhost asset URLs');
assertTrue(str_contains($mintaFrame1Html, '/assets/images/icon_upload_dokumen.svg'), 'Minta view uses local icon_upload_dokumen.svg');
assertTrue(str_contains($mintaFrame1Html, '/assets/images/icon_chevron_down.svg'), 'Minta view uses local icon_chevron_down.svg');
assertTrue(str_contains($mintaFrame1Html, '/assets/images/icon_plus_signer.svg'), 'Minta view uses local icon_plus_signer.svg');
assertTrue(str_contains($mintaFrame1Html, '/assets/images/icon_send_outline.svg'), 'Minta view uses local icon_send_outline.svg');
assertTrue(str_contains($mintaFrame1Html, 'id="signerStepTemplate"'), 'Minta view uses XSS-safe template for dynamic steps');
assertTrue(str_contains($mintaFrame1Html, 'Urutan Pertama') && !str_contains($mintaFrame1Html, 'id="signerSelect2"'), 'Frame 1 starts with only Urutan Pertama');
assertTrue(str_contains($mintaFrame1Html, 'for="docTitle"') && str_contains($mintaFrame1Html, 'for="documentFileInput"') && str_contains($mintaFrame1Html, 'for="signerSelect1"'), 'All form inputs have semantic labels');
assertTrue(str_contains($mintaFrame1Html, 'id="documentFileInput"') && str_contains($mintaFrame1Html, 'tabindex="-1"'), 'Hidden file input uses tabindex=-1 so keyboard focus goes straight to visible dropzone');
assertTrue(str_contains($mintaFrame1Html, 'submission-review-file-badge') && str_contains($mintaFrame1Html, 'submission-review-file-name'), 'Review badge includes truncation wrapper classes');

$mintaFrame2Html = renderViewString('document/create', [
    'userName'   => $dewi['name'],
    'userRole'   => $dewi['role'],
    'signers'    => $sampleSigners,
    'oldSigners' => ['1', '3'],
    'maxSigners' => 4,
]);
assertTrue(str_contains($mintaFrame2Html, 'id="signerSelect1"') && str_contains($mintaFrame2Html, 'id="signerSelect2"'), 'Frame 2 renders Urutan Pertama and Urutan Kedua selects');
assertTrue(!str_contains($mintaFrame2Html, 'id="signerSelect3"'), 'Frame 2 renders exactly 2 selects');

$mintaFrame3Html = renderViewString('document/create', [
    'userName'   => $dewi['name'],
    'userRole'   => $dewi['role'],
    'signers'    => $sampleSigners,
    'oldSigners' => ['1', '3', '4'],
    'maxSigners' => 4,
]);
assertTrue(str_contains($mintaFrame3Html, 'id="signerSelect1"') && str_contains($mintaFrame3Html, 'id="signerSelect2"') && str_contains($mintaFrame3Html, 'id="signerSelect3"'), 'Frame 3 renders Urutan Pertama, Kedua, and Ketiga selects');
assertTrue(!str_contains($mintaFrame3Html, 'id="signerSelect4"'), 'Frame 3 renders exactly 3 selects');

$mintaFrame4Html = renderViewString('document/create', [
    'userName'   => $dewi['name'],
    'userRole'   => $dewi['role'],
    'signers'    => $sampleSigners,
    'oldSigners' => ['1', '2', '3', '4'],
    'maxSigners' => 4,
]);
assertTrue(str_contains($mintaFrame4Html, 'Urutan Keempat'), '4-signer limit renders Urutan Keempat');
assertTrue(str_contains($mintaFrame4Html, 'id="btnAddSigner"') && str_contains($mintaFrame4Html, 'btn-add-signer-step d-none'), '4-signer state hides add button');

$mintaXssHtml = renderViewString('document/create', [
    'userName'   => $dewi['name'],
    'userRole'   => $dewi['role'],
    'signers'    => $sampleSigners,
    'oldTitle'   => '"><script>alert(1)</script>',
]);
assertTrue(!str_contains($mintaXssHtml, '<script>alert(1)</script>'), 'XSS in oldTitle is escaped');
assertTrue(str_contains($mintaXssHtml, '&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;'), 'Escaped title renders safely in input value');

foreach (['icon_upload_dokumen.svg', 'icon_chevron_down.svg', 'icon_plus_signer.svg', 'icon_send_outline.svg'] as $svgAsset) {
    $svgPath = dirname(__DIR__) . '/public/assets/images/' . $svgAsset;
    assertTrue(is_file($svgPath) && filesize($svgPath) > 50, "Local SVG asset {$svgAsset} exists and is non-empty");
}

echo "\n=== 6c. Ajukan TTD Catalog & Modal View + Asset Checks (Section 34:1916 Frames 1-2) ===\n";
$ajukanSampleTemplates = [
    [
        'slug'           => 'surat-pengantar-magang',
        'title'          => 'Surat Pengantar Magang',
        'category'       => 'Magang',
        'status'         => 'Baru Diperbarui',
        'badge'          => 'Baru Diperbarui',
        'description'    => 'Pengantar resmi jurusan untuk permohonan magang industri atau PKL ke perusahaan mitra.',
        'flow'           => ['Kaprodi', 'Kajur'],
        'reviewer'       => 'Admin Prodi',
        'version'        => 'Versi 2.1 | Diperbarui 12-10-2026',
        'letter_number'  => '0842/PL3.18/TIK/AK/2026',
        'body_paragraph' => 'Adalah benar mahasiswa aktif pada Jurusan Teknik Informatika dan Komputer Politeknik Negeri Jakarta.',
        'signers_detail' => [
            ['stage' => 'Koordinator Prodi', 'name' => 'Budi Santoso, S.T., M.Kom.', 'nip' => '198309142008121003'],
            ['stage' => 'Pengesahan Kajur', 'name' => 'Dr. Eng. Rusmadi, S.T., M.T.', 'nip' => '197511082001121001'],
        ],
    ],
];

$ajukanViewHtml = renderViewString('document/templates', [
    'userName'          => $dewi['name'],
    'userRole'          => $dewi['role'],
    'templates'         => $ajukanSampleTemplates,
    'allTemplatesCount' => 6,
    'statuses'          => ['Baru Diperbarui', 'Aktif'],
    'categories'        => ['Akademik', 'Kegiatan', 'Keterangan', 'Magang'],
    'filters'           => ['status' => '', 'category' => '', 'date_from' => '', 'date_to' => '', 'q' => ''],
    'hasFilters'        => false,
    'studentData'       => [
        'name'     => $dewi['name'],
        'nim'      => '2307411082',
        'prodi'    => 'D4 Teknik Informatika',
        'jurusan'  => 'Jurusan Teknik Informatika & Komputer (TIK)',
        'semester' => 'Semester VII (Tujuh)',
        'date'     => '16-11-2026',
    ],
]);

assertTrue(str_contains($ajukanViewHtml, 'Ajukan Tanda Tangan'), 'Ajukan view renders Ajukan Tanda Tangan title');
assertTrue(str_contains($ajukanViewHtml, 'Semua Dokumen Terdaftar'), 'Ajukan view renders Semua Dokumen Terdaftar card header');
assertTrue(str_contains($ajukanViewHtml, 'Dewi Lestari | Jurusan Teknik Informatika &amp; Komputer PNJ'), 'Ajukan view renders real user subtitle');
assertTrue(!str_contains($ajukanViewHtml, 'Aldodos') && !str_contains($ajukanViewHtml, 'Lorem ipsum') && !str_contains($ajukanViewHtml, 'Miku'), 'Ajukan view has no Figma placeholder text');
assertTrue(!str_contains($ajukanViewHtml, 'localhost:3845'), 'Ajukan view has zero temporary Figma localhost URLs');
assertTrue(str_contains($ajukanViewHtml, 'for="templateFilterStatus"') && str_contains($ajukanViewHtml, 'for="templateFilterCategory"') && str_contains($ajukanViewHtml, 'for="templateFilterDateFrom"') && str_contains($ajukanViewHtml, 'for="templateFilterDateTo"'), 'Ajukan filter controls have semantic labels');
assertTrue(str_contains($ajukanViewHtml, 'href="/ajukan/unduh?template=surat-pengantar-magang"') && str_contains($ajukanViewHtml, '>Unduh<'), 'Ajukan template card renders Unduh link');
assertTrue(str_contains($ajukanViewHtml, 'class="template-btn-detail btn-trigger-detail"') && str_contains($ajukanViewHtml, 'Lihat Detail'), 'Ajukan template card renders Lihat Detail button');
assertTrue(str_contains($ajukanViewHtml, 'Pratinjau Dokumen Pengajuan') && str_contains($ajukanViewHtml, 'Data Terisi Otomatis') && str_contains($ajukanViewHtml, 'Langsung Ajukan Dokumen'), 'Ajukan modal renders header, Data Terisi Otomatis badge, and Langsung Ajukan Dokumen CTA');

$ajukanEmptyHtml = renderViewString('document/templates', [
    'userName'          => $dewi['name'],
    'userRole'          => $dewi['role'],
    'templates'         => [],
    'allTemplatesCount' => 6,
    'statuses'          => ['Baru Diperbarui', 'Aktif'],
    'categories'        => ['Magang'],
    'filters'           => ['status' => '', 'category' => '', 'date_from' => '', 'date_to' => '', 'q' => '<script>alert(1)</script>'],
    'hasFilters'        => true,
]);
assertTrue(str_contains($ajukanEmptyHtml, 'Belum Ada File') && str_contains($ajukanEmptyHtml, 'Reset Filter'), 'Ajukan empty filtered state renders empty-state partial with Reset Filter');
assertTrue(!str_contains($ajukanEmptyHtml, '<script>alert(1)</script>') && str_contains($ajukanEmptyHtml, '&lt;script&gt;alert(1)&lt;/script&gt;'), 'Ajukan search chip escapes XSS payload');

$ajukanSvgs = [
    'icon_template_doc.svg',
    'icon_flow_arrow.svg',
    'icon_template_reviewer.svg',
    'icon_template_clock.svg',
    'icon_template_download.svg',
    'icon_arrow_right_primary.svg',
    'icon_badge_auto_filled.svg',
    'icon_modal_close.svg',
    'icon_send_white.svg',
];
foreach ($ajukanSvgs as $svgAsset) {
    $svgPath = dirname(__DIR__) . '/public/assets/images/' . $svgAsset;
    assertTrue(is_file($svgPath) && filesize($svgPath) > 50, "Local Ajukan SVG asset {$svgAsset} exists and is non-empty");
    assertTrue(str_contains($ajukanViewHtml, '/assets/images/' . $svgAsset), "Ajukan view references /assets/images/{$svgAsset}");
}

echo "\n=== 6d. Catatan Revisi Model, View & Static Asset Checks (Section 34:1340 Frames 1-2) ===\n";
$revDoc743 = Document::recordSubmission($dewi, ['id' => 'DOC-2026-00743', 'title' => 'Proposal Pengajuan Magang Industri', 'category' => 'Magang', 'signers' => ['1']]);
Document::recordReviewerRevisionRequest($dosen, $revDoc743, ['rev_id' => 'REV-8738', 'revision_title' => 'Perbaiki Format Tanggal', 'revision_comment' => 'Sesuaikan format tanggal pelaksanaan.']);

$revDoc749 = Document::recordSubmission($dewi, ['id' => 'DOC-2026-00749', 'title' => 'Surat Persetujuan MBKM Semester VII', 'category' => 'Akademik', 'signers' => ['1']]);
Document::recordReviewerRevisionRequest($dosen, $revDoc749, ['rev_id' => 'REV-8740', 'revision_title' => 'Lengkapi Konversi SKS', 'revision_comment' => 'Tambahkan tabel konversi 20 SKS.']);

$revDoc841 = Document::recordSubmission($dewi, ['id' => 'DOC-2026-00841', 'title' => 'Lembar Persetujuan Sidang Tugas Akhir', 'category' => 'Tugas Akhir', 'signers' => ['1']]);
Document::recordReviewerRevisionRequest($dosen, $revDoc841, ['rev_id' => 'REV-8802', 'revision_title' => 'Perbaikan Judul TA', 'revision_comment' => 'Sesuaikan penulisan judul pada halaman pengesahan.']);
$rev8802Target = Document::findRevisionForUser('REV-8802', $dewi);
if ($rev8802Target !== null) {
    Document::recordRevisionSubmission($dewi, $rev8802Target, ['file_name' => 'Lembar_Persetujuan_Sidang_v2.pdf', 'size' => '1.1 MB', 'student_note' => 'Judul sudah diperbaiki.']);
}

$revDoc815 = Document::recordSubmission($dewi, ['id' => 'DOC-2026-00815', 'title' => 'Surat Pengantar Magang Industri TIK', 'category' => 'Magang', 'signers' => ['1']]);
Document::recordReviewerRevisionRequest($dosen, $revDoc815, ['rev_id' => 'REV-8803', 'revision_title' => 'Perbaiki Profil Mitra', 'revision_comment' => 'Lampirkan profil perusahaan tujuan magang.']);

$revDoc805 = Document::recordSubmission($kahim, ['id' => 'DOC-2026-00805', 'title' => 'Surat Izin Peminjaman Auditorium', 'category' => 'Kemahasiswaan', 'signers' => ['1']]);
Document::recordReviewerRevisionRequest($dosen, $revDoc805, ['rev_id' => 'REV-8795', 'revision_title' => 'Perjelas Jadwal Acara', 'revision_comment' => 'Sertakan rundown acara.']);
$rev8795Target = Document::findRevisionForUser('REV-8795', $kahim);
if ($rev8795Target !== null) {
    Document::recordRevisionSubmission($kahim, $rev8795Target, ['file_name' => 'Izin_Auditorium_v2.pdf', 'size' => '980 KB', 'student_note' => 'Rundown telah dilampirkan.']);
}

$revDoc812 = Document::recordSubmission($kahim, ['id' => 'DOC-2026-00812', 'title' => 'Surat Tugas Delegasi Hackathon PNJ', 'category' => 'Kemahasiswaan', 'signers' => ['1']]);
Document::recordReviewerRevisionRequest($dosen, $revDoc812, ['rev_id' => 'REV-8799', 'revision_title' => 'Lampirkan NIM Delegasi', 'revision_comment' => 'Tambahkan daftar NIM seluruh peserta.']);

$dewiRevs = Document::revisionsForUser($dewi);
$kahimRevs = Document::revisionsForUser($kahim);
$newStudentRevs = Document::revisionsForUser($newStudent);
$dosenRevs = Document::revisionsForUser($dosen);
$adminRevs = Document::revisionsForUser($admin);

assertSameValue(4, count($dewiRevs), 'Dewi Lestari has 4 PostgreSQL revision cards');
assertSameValue(2, count($kahimRevs), 'Ahmad Fauzi has 2 own PostgreSQL revision cards');
assertSameValue(0, count($newStudentRevs), 'New student with 0 submissions has 0 revision cards');
assertSameValue(0, count($dosenRevs), 'Dosen role returns 0 student revision cards (when none of his own docs are rejected)');
assertSameValue(0, count($adminRevs), 'Admin role returns 0 student revision cards');

foreach ($dewiRevs as $revEntry) {
    assertTrue((bool) preg_match('/^\d{2}-\d{2}-\d{4}$/', $revEntry['date']), "Revision date {$revEntry['date']} matches DD-MM-YYYY");
    assertTrue(!(bool) preg_match('/\d{4}-\d{2}-\d{2}/', $revEntry['reviewer_text']), "Reviewer text {$revEntry['reviewer_text']} uses DD-MM-YYYY instead of YYYY-MM-DD");
}

assertTrue(Document::findRevisionForUser('REV-8799', $dewi) === null, 'IDOR check: Dewi cannot access Kahim revision REV-8799');
assertTrue(Document::findRevisionForUser('DOC-2026-00812', $dewi) === null, 'IDOR check: Dewi cannot access Kahim revision by doc_id DOC-2026-00812');
assertTrue(Document::findRevisionForUser('REV-8803', $kahim) === null, 'IDOR check: Kahim cannot access Dewi revision REV-8803');
assertTrue(Document::findRevisionForUser('DOC-2026-00743', $dewi) !== null, 'Dewi can resolve her dynamic PERLU REVISI document DOC-2026-00743');
assertTrue(
    Document::findRevisionForUser('REV-8801', $dewi) === null
    && count(Document::revisionsForUser($dewi, 'REV-8801')) === 4
    && count(Document::revisionsForUser($dewi, 'DOC-2026-00815')) === 4,
    'revisionsForUser never fabricates a duplicate revision card for DOC-2026-00815 (REV-8803)'
);

// Frame 2 (34:1341): Active item has status perlu_revisi (index 0 -> REV-8803)
$revisiFrame2Html = renderViewString('revision/index', [
    'userName'       => $dewi['name'],
    'userRole'       => $dewi['role'],
    'revisions'      => $dewiRevs,
    'counts'         => ['all' => 4, 'perlu_revisi' => 3, 'selesai' => 1],
    'activeFilter'   => 'all',
    'selectedIndex'  => 0,
    'maxUploadBytes' => 10 * 1024 * 1024,
    'maxUploadLabel' => '10 MB',
]);

assertTrue(str_contains($revisiFrame2Html, 'Catatan Revisi'), 'Revisi Frame 2 renders Catatan Revisi title');
assertTrue(str_contains($revisiFrame2Html, 'Dewi Lestari | Jurusan Teknik Informatika &amp; Komputer PNJ'), 'Revisi Frame 2 renders real user subtitle');
assertTrue(
    !str_contains($revisiFrame2Html, 'Aldodos')
    && !str_contains($revisiFrame2Html, 'Lorem ipsum')
    && !str_contains($revisiFrame2Html, 'Miku')
    && !str_contains($revisiFrame2Html, 'Laporan ikan.pdf'),
    'Revisi view has zero Figma placeholder names/texts (Aldodos, Lorem ipsum, Miku, Laporan ikan.pdf)'
);
assertTrue(!str_contains($revisiFrame2Html, 'localhost:3845'), 'Revisi view has zero temporary Figma localhost URLs');
assertTrue(
    str_contains($revisiFrame2Html, 'Semua(4)')
    && str_contains($revisiFrame2Html, 'Perlu revisi(3)')
    && str_contains($revisiFrame2Html, 'Selesai(1)'),
    'Revisi view renders Semua(4), Perlu revisi(3), Selesai(1) filter tabs matching Figma 34:1344'
);
assertTrue(
    strpos($revisiFrame2Html, 'Semua(4)') < strpos($revisiFrame2Html, 'Perlu revisi(3)')
    && strpos($revisiFrame2Html, 'Perlu revisi(3)') < strpos($revisiFrame2Html, 'Selesai(1)'),
    'Revisi filter tabs follow exact Figma order: Semua -> Perlu revisi -> Selesai'
);
assertTrue(
    str_contains($revisiFrame2Html, 'fa-circle-exclamation')
    && str_contains($revisiFrame2Html, 'fa-circle-check'),
    'Revisi status badges pair icon + text (DESIGN.md §8 rule 1)'
);
$revisiViewSource = (string) file_get_contents(dirname(__DIR__) . '/views/pages/revision/index.php');
assertTrue(
    str_contains($revisiViewSource, "partial('status-badge'")
    && str_contains($revisiFrame2Html, 'status-badge bg-status-warning revision-badge-revisi text-status-warning')
    && str_contains($revisiFrame2Html, 'status-badge bg-status-processing revision-badge-sudah text-status-processing'),
    'Revisi view reuses status-badge.php partial with REVISI and SUDAH REVISI variants (AGENTS.md §5 & DESIGN.md §6)'
);
assertTrue(
    str_contains($revisiFrame2Html, 'Detail revisi: Surat Pengantar Magang Industri TIK')
    && str_contains($revisiFrame2Html, 'Reviewer: Dr. Bambang Sutrisno, M.T. | ' . date('d-m-Y')),
    'Revisi Frame 2 renders detail header with DD-MM-YYYY reviewer date'
);
assertTrue(
    str_contains($revisiFrame2Html, 'for="revisionPdfInput"')
    && str_contains($revisiFrame2Html, 'for="studentNotesInput"'),
    'Revisi form inputs have semantic labels'
);
assertTrue(
    str_contains($revisiFrame2Html, 'id="revisionSubmitRow"')
    && !str_contains($revisiFrame2Html, 'class="revision-submit-row d-none"'),
    'Revisi Frame 2 (perlu_revisi) shows Kirim submit button row'
);
assertTrue(
    !str_contains($revisiFrame2Html, 'class="revision-dropzone-figma is-readonly-dropzone"'),
    'Revisi Frame 2 (perlu_revisi) dropzone is interactive (not readonly)'
);

// Frame 1 (34:1434): Active item has status selesai / SUDAH REVISI (index 1 -> REV-8802)
$revisiFrame1Html = renderViewString('revision/index', [
    'userName'       => $dewi['name'],
    'userRole'       => $dewi['role'],
    'revisions'      => $dewiRevs,
    'counts'         => ['all' => 4, 'perlu_revisi' => 3, 'selesai' => 1],
    'activeFilter'   => 'all',
    'selectedIndex'  => 1,
    'maxUploadBytes' => 10 * 1024 * 1024,
    'maxUploadLabel' => '10 MB',
]);

assertTrue(
    str_contains($revisiFrame1Html, 'Detail revisi: Lembar Persetujuan Sidang Tugas Akhir'),
    'Revisi Frame 1 (selesai) renders selected completed revision title'
);
assertTrue(
    str_contains($revisiFrame1Html, 'class="revision-dropzone-figma is-readonly-dropzone"')
    && str_contains($revisiFrame1Html, 'aria-disabled="true"'),
    'Revisi Frame 1 (selesai) renders readonly dimmed dropzone matching Figma 34:1434'
);
assertTrue(
    str_contains($revisiFrame1Html, 'class="revision-submit-row d-none"'),
    'Revisi Frame 1 (selesai) hides Kirim button row matching Figma 34:1434'
);
assertTrue(
    str_contains($revisiFrame1Html, 'class="form-control revision-note-input is-readonly"')
    && str_contains($revisiFrame1Html, 'readonly'),
    'Revisi Frame 1 (selesai) renders student note input as readonly'
);

// Empty & XSS search state on Catatan Revisi
$revisiEmptyXssHtml = renderViewString('revision/index', [
    'userName'     => $dewi['name'],
    'userRole'     => $dewi['role'],
    'revisions'    => [],
    'counts'       => ['all' => 0, 'perlu_revisi' => 0, 'selesai' => 0],
    'activeFilter' => 'all',
    'searchQuery'  => '<script>alert("xss")</script>',
    'hasFilters'   => true,
]);
assertTrue(
    str_contains($revisiEmptyXssHtml, 'Belum Ada File')
    && str_contains($revisiEmptyXssHtml, 'Reset Filter'),
    'Revisi empty filtered state renders empty-state partial with Reset Filter'
);
assertTrue(
    !str_contains($revisiEmptyXssHtml, '<script>alert("xss")</script>')
    && str_contains($revisiEmptyXssHtml, '&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;'),
    'Revisi search chip escapes XSS payload'
);

$revisiSvgs = [
    'icon_revisi_upload.svg'       => ['width="58.5085"', 'height="65.197"'],
    'icon_revisi_selected_doc.svg' => ['width="60.5085"', 'height="75.6356"'],
    'icon_revisi_kirim.svg'        => ['width="24"', 'height="21"'],
];
foreach ($revisiSvgs as $svgAsset => [$wAttr, $hAttr]) {
    $svgPath = dirname(__DIR__) . '/public/assets/images/' . $svgAsset;
    assertTrue(is_file($svgPath) && filesize($svgPath) > 50, "Local Revisi SVG asset {$svgAsset} exists and is non-empty");
    assertTrue(
        str_contains($revisiFrame2Html, '/assets/images/' . $svgAsset)
        && str_contains($revisiFrame2Html, $wAttr)
        && str_contains($revisiFrame2Html, $hAttr),
        "Revisi view references {$svgAsset} with exact root geometry ({$wAttr} {$hAttr})"
    );
}

// Execute actual client-side JS from views/pages/revision/index.php via Node to test file selection, card switching, resetFileSelection(), draft note preservation, and tab filtering
if (preg_match('/<script>([\s\S]*?)<\/script>/', $revisiFrame2Html, $revScriptMatch)) {
    $jsCode = $revScriptMatch[1];
    $nodeHarnessFile = tempnam(sys_get_temp_dir(), 'tandaku_rev_js_') . '.mjs';
    $harnessSource = <<<'JS'
import fs from 'node:fs';
import vm from 'node:vm';

const scriptSource = fs.readFileSync(process.argv[2], 'utf8');

class ClassListMock {
    constructor(initial = []) { this.set = new Set(initial.filter(Boolean)); }
    add(...cls) { cls.forEach(c => this.set.add(c)); }
    remove(...cls) { cls.forEach(c => this.set.delete(c)); }
    toggle(c, force) {
        if (force === undefined) {
            if (this.set.has(c)) { this.set.delete(c); return false; }
            this.set.add(c); return true;
        }
        if (force) this.set.add(c); else this.set.delete(c);
        return Boolean(force);
    }
    contains(c) { return this.set.has(c); }
}

class ElementMock {
    constructor(id, classes = [], attrs = {}) {
        this.id = id;
        this.classList = new ClassListMock(classes);
        this.attrs = { ...attrs };
        this.listeners = {};
        this.textContent = '';
        this.value = attrs.value || '';
        this.disabled = Boolean(attrs.disabled);
        this.readOnly = Boolean(attrs.readonly);
        this.files = [];
        this.title = '';
        this.href = '';
    }
    setAttribute(k, v) { this.attrs[k] = String(v); }
    getAttribute(k) { return this.attrs[k] ?? null; }
    removeAttribute(k) { delete this.attrs[k]; }
    addEventListener(type, fn) {
        this.listeners[type] = this.listeners[type] || [];
        this.listeners[type].push(fn);
    }
    async dispatch(type, eventObj = {}) {
        const list = this.listeners[type] || [];
        for (const fn of list) {
            await fn({ preventDefault() {}, ...eventObj });
        }
    }
    contains() { return false; }
    focus() {}
    click() { this.clicked = true; }
    querySelector() { return new ElementMock('child'); }
}

const elementsById = {
    revisionTabEmptyState: new ElementMock('revisionTabEmptyState', ['d-none']),
    revisionDetailPanel: new ElementMock('revisionDetailPanel'),
    revisionForm: new ElementMock('revisionForm'),
    revisionIdInput: new ElementMock('revisionIdInput', [], { value: 'REV-8803' }),
    revisionDocIdInput: new ElementMock('revisionDocIdInput', [], { value: 'DOC-2026-00815' }),
    detailPanelTitle: new ElementMock('detailPanelTitle'),
    detailPanelSubtitle: new ElementMock('detailPanelSubtitle'),
    detailTrackLink: new ElementMock('detailTrackLink'),
    prevBoxLabel: new ElementMock('prevBoxLabel'),
    prevBoxTitle: new ElementMock('prevBoxTitle'),
    prevBoxDesc: new ElementMock('prevBoxDesc'),
    nextBoxLabel: new ElementMock('nextBoxLabel'),
    nextBoxTitle: new ElementMock('nextBoxTitle'),
    nextBoxDesc: new ElementMock('nextBoxDesc'),
    revisionPdfInput: new ElementMock('revisionPdfInput'),
    dropzoneContainer: new ElementMock('dropzoneContainer', [], { tabindex: '0', 'aria-disabled': 'false' }),
    dropzoneEmptyState: new ElementMock('dropzoneEmptyState'),
    dropzoneEmptyHint: new ElementMock('dropzoneEmptyHint'),
    dropzoneSelectedState: new ElementMock('dropzoneSelectedState', ['d-none']),
    selectedFileName: new ElementMock('selectedFileName'),
    selectedFileMeta: new ElementMock('selectedFileMeta'),
    revisionFileError: new ElementMock('revisionFileError', ['d-none']),
    revisionNoteLabel: new ElementMock('revisionNoteLabel'),
    studentNotesInput: new ElementMock('studentNotesInput', [], { value: 'Catatan awal' }),
    revisionNoteError: new ElementMock('revisionNoteError', ['d-none']),
    revisionSubmitRow: new ElementMock('revisionSubmitRow'),
    btnSubmitRevision: new ElementMock('btnSubmitRevision'),
};

const cards = [
    new ElementMock('card0', ['revision-list-item-card', 'active-card'], { 'data-index': '0', 'data-status': 'perlu_revisi', 'data-rev-id': 'REV-8803' }),
    new ElementMock('card1', ['revision-list-item-card'], { 'data-index': '1', 'data-status': 'selesai', 'data-rev-id': 'REV-8802' }),
    new ElementMock('card2', ['revision-list-item-card'], { 'data-index': '2', 'data-status': 'perlu_revisi', 'data-rev-id': 'REV-8740' }),
    new ElementMock('card3', ['revision-list-item-card'], { 'data-index': '3', 'data-status': 'perlu_revisi', 'data-rev-id': 'REV-8739' }),
];

const tabs = [
    new ElementMock('tabFilterAll', ['filter-tab-btn', 'active-tab'], { 'data-filter': 'all' }),
    new ElementMock('tabFilterPerluRevisi', ['filter-tab-btn'], { 'data-filter': 'perlu_revisi' }),
    new ElementMock('tabFilterSelesai', ['filter-tab-btn'], { 'data-filter': 'selesai' }),
];

let domReadyHandler = null;
const documentMock = {
    addEventListener(type, fn) { if (type === 'DOMContentLoaded') domReadyHandler = fn; },
    getElementById(id) { return elementsById[id] || null; },
    querySelectorAll(sel) {
        if (sel === '.revision-list-item-card') return cards;
        if (sel === '.filter-tab-btn') return tabs;
        return [];
    },
};

vm.runInNewContext(scriptSource, {
    document: documentMock,
    DataTransfer: class { constructor() { this.files = []; this.items = { add: (f) => this.files.push(f) }; } },
    Uint8Array,
    encodeURIComponent,
    parseInt,
    Math,
    Boolean,
    Array,
});

await domReadyHandler();

// 1. Select valid PDF on REV-8803
const pdfHeaderBytes = new Uint8Array([0x25, 0x50, 0x44, 0x46, 0x2D]).buffer;
const validPdfFile = {
    name: 'Magang_Perbaikan_v3.pdf',
    type: 'application/pdf',
    size: 204800,
    slice: () => ({ arrayBuffer: async () => pdfHeaderBytes }),
};
elementsById.revisionPdfInput.files = [validPdfFile];
elementsById.revisionPdfInput.value = 'C:\\fakepath\\Magang_Perbaikan_v3.pdf';
await elementsById.revisionPdfInput.dispatch('change');
await new Promise(r => setTimeout(r, 15));

const afterFileSelect = {
    selectedVisible: !elementsById.dropzoneSelectedState.classList.contains('d-none'),
    emptyHidden: elementsById.dropzoneEmptyState.classList.contains('d-none'),
    fileName: elementsById.selectedFileName.textContent,
};

// 2. Edit student note on REV-8803, switch to REV-8802 (selesai), and verify resetFileSelection + Frame 1 state
elementsById.studentNotesInput.value = 'Catatan draft baru REV-8803 yang diedit mahasiswa';
await elementsById.studentNotesInput.dispatch('input');

await cards[1].dispatch('click');
const onCompletedCard = {
    fileInputCleared: elementsById.revisionPdfInput.value === '',
    selectedHiddenAfterSwitch: elementsById.dropzoneSelectedState.classList.contains('d-none'),
    emptyVisibleAfterSwitch: !elementsById.dropzoneEmptyState.classList.contains('d-none'),
    dropzoneReadonly: elementsById.dropzoneContainer.classList.contains('is-readonly-dropzone'),
    submitRowHidden: elementsById.revisionSubmitRow.classList.contains('d-none'),
    noteReadOnly: elementsById.studentNotesInput.readOnly === true,
};

// 3. Switch back to REV-8803 (perlu_revisi) and verify draft note was preserved
await cards[0].dispatch('click');
const backOnRevisiCard = {
    preservedDraftNote: elementsById.studentNotesInput.value,
    submitRowVisible: !elementsById.revisionSubmitRow.classList.contains('d-none'),
    noteEditable: elementsById.studentNotesInput.readOnly === false,
};

// 3b. Select PDF on REV-8803, then switch to REV-8740 (another perlu_revisi card) and submit without choosing a file for REV-8740
elementsById.revisionPdfInput.files = [validPdfFile];
elementsById.revisionPdfInput.value = 'C:\\fakepath\\Magang_Perbaikan_v3.pdf';
await elementsById.revisionPdfInput.dispatch('change');
await new Promise(r => setTimeout(r, 15));
await cards[2].dispatch('click');
let submitPreventedOnCard2 = false;
await elementsById.revisionForm.dispatch('submit', { preventDefault() { submitPreventedOnCard2 = true; } });
const onSecondRevisiCardWithoutFile = {
    filesCleared: elementsById.revisionPdfInput.files.length === 0,
    submitPrevented: submitPreventedOnCard2,
    fileErrorShown: !elementsById.revisionFileError.classList.contains('d-none') && elementsById.revisionFileError.textContent.includes('wajib diunggah'),
};

// 4. Click Selesai(1) tab and verify filtering + auto-selection of REV-8802
await tabs[2].dispatch('click');
const afterTabSelesai = {
    card0Hidden: cards[0].classList.contains('d-none'),
    card1Visible: !cards[1].classList.contains('d-none'),
    activeRevId: elementsById.revisionIdInput.value,
};

console.log(JSON.stringify({ afterFileSelect, onCompletedCard, backOnRevisiCard, onSecondRevisiCardWithoutFile, afterTabSelesai }));
JS;
    $jsSourceFile = tempnam(sys_get_temp_dir(), 'tandaku_rev_src_') . '.js';
    file_put_contents($jsSourceFile, $jsCode);
    file_put_contents($nodeHarnessFile, $harnessSource);
    $nodeOut = shell_exec(sprintf('node "%s" "%s" 2>&1', $nodeHarnessFile, $jsSourceFile));
    @unlink($jsSourceFile);
    @unlink($nodeHarnessFile);

    $jsResult = is_string($nodeOut) ? json_decode(trim($nodeOut), true) : null;
    assertTrue(is_array($jsResult), 'Client-side Revisi JS executed cleanly in Node runtime');
    if (is_array($jsResult)) {
        assertTrue(
            ($jsResult['afterFileSelect']['selectedVisible'] ?? false) === true
            && ($jsResult['afterFileSelect']['emptyHidden'] ?? false) === true
            && ($jsResult['afterFileSelect']['fileName'] ?? '') === 'Magang_Perbaikan_v3.pdf',
            'Client-side JS: selecting a PDF swaps dropzone to Frame 2 selected state with filename'
        );
        assertTrue(
            ($jsResult['onCompletedCard']['fileInputCleared'] ?? false) === true
            && ($jsResult['onCompletedCard']['selectedHiddenAfterSwitch'] ?? false) === true
            && ($jsResult['onCompletedCard']['dropzoneReadonly'] ?? false) === true
            && ($jsResult['onCompletedCard']['submitRowHidden'] ?? false) === true
            && ($jsResult['onCompletedCard']['noteReadOnly'] ?? false) === true,
            'Client-side JS: switching from REV-8803 to REV-8802 (selesai) resets file input and transitions to Frame 1 readonly state'
        );
        assertSameValue(
            'Catatan draft baru REV-8803 yang diedit mahasiswa',
            $jsResult['backOnRevisiCard']['preservedDraftNote'] ?? '',
            'Client-side JS: switching back to REV-8803 preserves student draft note'
        );
        assertTrue(
            ($jsResult['onSecondRevisiCardWithoutFile']['filesCleared'] ?? false) === true
            && ($jsResult['onSecondRevisiCardWithoutFile']['submitPrevented'] ?? false) === true
            && ($jsResult['onSecondRevisiCardWithoutFile']['fileErrorShown'] ?? false) === true,
            'Client-side JS: switching between two perlu_revisi cards clears fileInput.files and blocks submitting without a new file'
        );
        assertTrue(
            ($jsResult['afterTabSelesai']['card0Hidden'] ?? false) === true
            && ($jsResult['afterTabSelesai']['card1Visible'] ?? false) === true
            && ($jsResult['afterTabSelesai']['activeRevId'] ?? '') === 'REV-8802',
            'Client-side JS: clicking Selesai tab filters cards and selects REV-8802'
        );
    }
}

echo "\n=== 6e. Antrean Dokumen, Bulk Sign, Pengesahan PDF & Cryptography Tests (Section 34:8262 Frames 1-5) ===\n";

use App\Models\User;
use App\Services\HashMachine;
use App\Services\EncryptMachine;
use App\Services\ProsesKriptografi;

// 1. Model & Queue Authorization Checks (PostgreSQL + Fixture Pagination)
$dosenQueue = Document::signingQueueForUser($dosen);
$dewiQueue = Document::signingQueueForUser($dewi);
$adminQueue = Document::signingQueueForUser($admin);
$kahimQueue = Document::signingQueueForUser($kahim);

assertSameValue(10, count($dosenQueue), 'Dosen PostgreSQL signing queue contains all 10 assigned documents');
assertSameValue(0, count($dewiQueue), 'Mahasiswa biasa has 0 documents in signing queue');
assertSameValue(0, count($adminQueue), 'Admin Jurusan has 0 documents in signing queue (cannot sign)');
assertSameValue(0, count($kahimQueue), 'Kahim has 0 documents waiting on his stage right now');
assertTrue(Document::findForSigning('DOC-2026-00839', $kahim) === null, 'Self-signing guard: Kahim cannot sign his own document DOC-2026-00839');
assertTrue(Document::findForSigning('DOC-2026-00842', $dosen) !== null, 'Dosen can find assigned document DOC-2026-00842 for signing');

$fixtureQueue66 = array_map(static function (array $item): array {
    $item['status'] = 'MENUNGGU TTD';
    $item['action_label'] = 'Bubuhi';
    return $item;
}, makeFixtureDocs(66, $dewi, 0));
$dosenQueuePaged = Document::filterAndPaginate($fixtureQueue66, ['page' => '1', 'per_page' => '10'], true);
assertSameValue(66, $dosenQueuePaged['pagination']['total'], 'Dosen queue pagination total is 66');
assertSameValue('DOC-2026-00842', $dosenQueuePaged['items'][0]['id'] ?? '', 'Prioritized queue places DOC-2026-00842 first on Page 1 matching Figma Frame 1');
foreach ($dosenQueuePaged['items'] as $qItem) {
    assertSameValue('MENUNGGU TTD', $qItem['status'], "Page 1 queue item {$qItem['id']} has status MENUNGGU TTD");
    assertSameValue('Bubuhi', $qItem['action_label'], "Page 1 queue item {$qItem['id']} has action_label Bubuhi");
}

// 2. Role & Position Signing Authority + PIN Verification & Rate-Limiting
assertTrue(User::hasActiveSigningAuthority($dosen) === true, 'Dosen has active signing authority');
assertTrue(User::hasActiveSigningAuthority($kahim) === true, 'Kahim with active position has signing authority');
assertTrue(User::hasActiveSigningAuthority(array_merge($kahim, ['position_expired' => true])) === false, 'Kahim with expired position loses signing authority (AGENTS.md §4)');
assertTrue(User::hasActiveSigningAuthority($dewi) === false, 'Mahasiswa biasa has no signing authority');
assertTrue(User::hasActiveSigningAuthority($admin) === false, 'Admin Jurusan has no signing authority');

$pinValidCheck = User::verifyPin($dosen, '123456');
assertTrue($pinValidCheck['ok'] === true, 'Valid 6-digit PIN 123456 passes password_verify');

$pinFormatCheck = User::verifyPin($dosen, '12ab');
assertTrue($pinFormatCheck['ok'] === false && !$pinFormatCheck['locked'], 'Malformed non-6-digit PIN is rejected without lockout');

$rateLimitTestUser = ['id' => 999, 'email' => 'ratelimit_dosen@stu.pnj.ac.id', 'role' => 'dosen'];
for ($attempt = 1; $attempt <= 5; $attempt++) {
    $badPinRes = User::verifyPin($rateLimitTestUser, '000000');
    assertTrue($badPinRes['ok'] === false, "Wrong PIN attempt #{$attempt} is rejected");
    if ($attempt < 5) {
        assertSameValue(5 - $attempt, $badPinRes['remaining'], "Wrong PIN attempt #{$attempt} decrements remaining attempts");
    } else {
        assertTrue($badPinRes['locked'] === true && $badPinRes['remaining'] === 0, '5th wrong PIN attempt locks out signing');
    }
}
$lockedEvenWithValidPin = User::verifyPin($rateLimitTestUser, '123456');
assertTrue($lockedEvenWithValidPin['ok'] === false && $lockedEvenWithValidPin['locked'] === true, 'Locked-out user cannot sign even with correct PIN until lockout expires');

// 3. Cryptographic Services: HashMachine, EncryptMachine, ProsesKriptografi (AGENTS.md §2, §6.1, §6.2)
$onePagePdf = "%PDF-1.4\n1 0 obj\n<< /Type /Page /Contents 2 0 R >>\nendobj\n%%EOF\n";
$hash1 = HashMachine::compute($onePagePdf);
assertSameValue(1, $hash1['page_count'], '1-page PDF produces page_count=1');
assertSameValue($hash1['pages'][0]['page_hash'], $hash1['document_hash'], '1-page PDF documentHash equals H1');
assertTrue(HashMachine::verifyPdf($onePagePdf, $hash1['document_hash']), 'HashMachine::verifyPdf returns true for unmodified 1-page PDF');
assertTrue(!HashMachine::verifyPdf($onePagePdf . 'tampered', $hash1['document_hash']), 'HashMachine::verifyPdf detects modified 1-page PDF');

$twoPagePdf = ProsesKriptografi::buildFinalWatermarkedPdf($doc4Step, $dosen, 'A1B2C3D4');
$hash2 = HashMachine::compute($twoPagePdf);
assertSameValue(2, $hash2['page_count'], '2-page final PDF produces page_count=2');
assertTrue($hash2['pages'][0]['chain_hash'] !== $hash2['pages'][1]['chain_hash'], '2-page chain H2 differs from H1');
assertSameValue($hash2['pages'][1]['chain_hash'], $hash2['document_hash'], '2-page documentHash equals head of chain H2');
assertTrue(HashMachine::verifyPdf($twoPagePdf, $hash2['document_hash']), 'HashMachine::verifyPdf returns true for unmodified 2-page PDF');

// Tamper page 1, tamper page 2, swap pages, add 3rd page -> all must fail verification (AGENTS.md §4 QA)
$tamperedPage1Pdf = str_replace('POLITEKNIK NEGERI JAKARTA', 'POLITEKNIK NEGERI XXXXXXX', $twoPagePdf);
assertTrue(!HashMachine::verifyPdf($tamperedPage1Pdf, $hash2['document_hash']), 'Tampering page 1 invalidates documentHash');

$tamperedPage2Pdf = str_replace('SELESAI DISAHKAN', 'PALSU   DISAHKAN', $twoPagePdf);
assertTrue(!HashMachine::verifyPdf($tamperedPage2Pdf, $hash2['document_hash']), 'Tampering page 2 invalidates documentHash');

$extractedPages = HashMachine::extractDeterministicPages($twoPagePdf);
assertSameValue(2, count($extractedPages), 'extractDeterministicPages splits 2-page PDF into 2 deterministic chunks');
$swappedPagesPdf = $extractedPages[1] . $extractedPages[0];
assertTrue(!HashMachine::verifyPdf($swappedPagesPdf, $hash2['document_hash']), 'Swapping page order invalidates documentHash');

$addedPagePdf = $twoPagePdf . "\n7 0 obj\n<< /Type /Page /Parent 2 0 R >>\nendobj\n";
assertTrue(!HashMachine::verifyPdf($addedPagePdf, $hash2['document_hash']), 'Adding an extra page invalidates documentHash');

$nestedResourcesPdf = "%PDF-1.4\n2 0 obj << /Type /Pages /Kids [3 0 R 5 0 R] /Count 2 >> endobj\n"
    . "3 0 obj << /Resources << /Font << /F1 7 0 R >> >> /Type /Page /Parent 2 0 R >> endobj\n"
    . "5 0 obj << /Resources << /Font << /F1 7 0 R >> >> /Type /Page /Parent 2 0 R >> endobj\n";
$nestedHash = HashMachine::compute($nestedResourcesPdf);
assertSameValue(2, $nestedHash['page_count'], 'HashMachine splits 2-page PDF with nested /Resources before /Type /Page');
assertTrue(
    str_contains($twoPagePdf, '/Resources << /Font << /F1 7 0 R /F2 8 0 R >> >>')
    && str_contains($twoPagePdf, "\nxref\n")
    && str_contains($twoPagePdf, "startxref\n"),
    'buildFinalWatermarkedPdf includes valid /Resources font dictionaries and xref/trailer'
);

// Uploaded source PDF in storage/uploads/ should be preserved & watermarked during ProsesKriptografi::finalize()
$uploadsDir = dirname(__DIR__) . '/storage/uploads';
if (!is_dir($uploadsDir)) {
    mkdir($uploadsDir, 0750, true);
}
$fakeUploadName = bin2hex(random_bytes(16)) . '.pdf';
$fakeUploadPath = $uploadsDir . DIRECTORY_SEPARATOR . $fakeUploadName;
$sampleUploadedPdf = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n"
    . "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n"
    . "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>\nendobj\n"
    . "4 0 obj\n<< /Length 48 >>\nstream\nBT\n/F1 11 Tf\n1 0 0 1 50 770 Tm (KONTEN ASLI UPLOAD) Tj\nET\nendstream\nendobj\n"
    . "5 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n"
    . "xref\n0 6\n0000000000 65535 f \n0000000009 00000 n \n0000000058 00000 n \n0000000115 00000 n \n0000000241 00000 n \n0000000340 00000 n \n"
    . "trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n410\n%%EOF\n";
file_put_contents($fakeUploadPath, $sampleUploadedPdf);
$tempUploadEncDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tandaku_upload_enc_' . bin2hex(random_bytes(4));
$docWithUpload = $doc4Step;
$docWithUpload['files'] = [['name' => 'Dokumen_Kustom.pdf', 'stored_file' => $fakeUploadName, 'version' => 'v1', 'size' => '10 KB', 'date' => '21-10-2026']];
$finUploadRes = ProsesKriptografi::finalize($docWithUpload, $dosen, null, $tempUploadEncDir);
assertTrue(
    str_contains($finUploadRes['finalized_pdf_bytes'], 'KONTEN ASLI UPLOAD')
    && str_contains($finUploadRes['finalized_pdf_bytes'], 'DOC-2026-00842 . Kode:'),
    'ProsesKriptografi::finalize preserves uploaded PDF content and embeds footer watermark'
);
@unlink($tempUploadEncDir . DIRECTORY_SEPARATOR . $finUploadRes['encrypted_file']);
@rmdir($tempUploadEncDir);
@unlink($fakeUploadPath);

// PostgreSQL fail-closed check: mahasiswa_berpangkat with 0 rows in user_positions must return false
$unpositionedKahim = ['id' => 999999, 'email' => 'nopos@stu.pnj.ac.id', 'role' => 'mahasiswa_berpangkat'];
assertTrue(
    User::hasActiveSigningAuthority($unpositionedKahim) === false,
    'Mahasiswa Berpangkat with 0 rows in PostgreSQL user_positions is denied signing authority (fail-closed)'
);

// Mahasiswa Berpangkat assigned as signer on another student's submitted document can access & track it, but never Ajukan Ulang on PERLU REVISI
Session::start();
$assignedToKahimDoc = Document::recordSubmission($dewi, [
    'id'      => 'DOC-2026-00991',
    'title'   => 'Proposal Kegiatan Kolaborasi HIMA',
    'signers' => ['5'],
]);
assertTrue(
    Document::findForUser('DOC-2026-00991', $kahim) !== null
    && Document::findForSigning('DOC-2026-00991', $kahim) !== null,
    'Assigned Mahasiswa Berpangkat can both access and sign another student document assigned to them'
);
Document::recordReviewerRevisionRequest($kahim, $assignedToKahimDoc, [
    'revision_title'   => 'Perbaiki Lampiran',
    'revision_comment' => 'Lampirkan jadwal acara.',
]);
$kahimViewRevisiDoc = Document::findForUser('DOC-2026-00991', $kahim);
assertSameValue('Lihat', $kahimViewRevisiDoc['action_label'] ?? null, 'Assigned Mahasiswa Berpangkat gets Lihat (not Ajukan Ulang) on non-owned PERLU REVISI doc');
$_SESSION = [];

// EncryptMachine AES-256-GCM & Key Wrapping + Tamper Detection
$tempEncDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tandaku_enc_test_' . bin2hex(random_bytes(4));
$encMeta = EncryptMachine::encryptAndStore($twoPagePdf, $tempEncDir);
assertTrue((bool) preg_match('/^[a-f0-9]{32}\.enc$/', $encMeta['encrypted_file']), 'EncryptMachine writes random 32-hex .enc filename');
assertSameValue(24, strlen($encMeta['iv']), 'EncryptMachine generates 12-byte (24 hex) IV');
assertSameValue(32, strlen($encMeta['auth_tag']), 'EncryptMachine generates 16-byte (32 hex) GCM auth_tag');

$decryptedPdf = EncryptMachine::decryptFromStorage(
    $encMeta['encrypted_file'],
    $encMeta['encrypted_key'],
    $encMeta['iv'],
    $encMeta['auth_tag'],
    $tempEncDir
);
assertSameValue($twoPagePdf, $decryptedPdf, 'EncryptMachine decrypts .enc back to exact PDF plaintext');

// Tamper auth_tag -> decryption must fail
$flippedTag = ($encMeta['auth_tag'][0] === 'a' ? 'b' : 'a') . substr($encMeta['auth_tag'], 1);
assertTrue(
    EncryptMachine::decryptFromStorage($encMeta['encrypted_file'], $encMeta['encrypted_key'], $encMeta['iv'], $flippedTag, $tempEncDir) === null,
    'Tampered GCM auth_tag causes decryption to fail (returns null)'
);

// Tamper .enc file bytes on disk -> decryption must fail
$encFilePath = $tempEncDir . DIRECTORY_SEPARATOR . $encMeta['encrypted_file'];
$rawCipher = (string) file_get_contents($encFilePath);
file_put_contents($encFilePath, $rawCipher ^ str_repeat("\x01", strlen($rawCipher)));
assertTrue(
    EncryptMachine::decryptFromStorage($encMeta['encrypted_file'], $encMeta['encrypted_key'], $encMeta['iv'], $encMeta['auth_tag'], $tempEncDir) === null,
    'Modified .enc ciphertext on disk causes AES-256-GCM decryption to fail'
);
@unlink($encFilePath);
@rmdir($tempEncDir);

// 4. View & Static Asset Geometry Checks for All 5 Figma Frames (Section 34:8262)
$dosenSignSvgs = [
    'icon_bulk_sign.svg'             => ['width="24.6"', 'height="19.1009"'],
    'icon_checkbox_unchecked.svg'    => ['width="17.7514"', 'height="18"'],
    'icon_checkbox_checked_bg.svg'   => ['width="17.7514"', 'height="18"'],
    'icon_checkbox_checked_mark.svg' => ['width="10.3514"', 'height="9.12735"'],
    'icon_back_chevron.svg'          => ['width="6.92627"', 'height="12.0525"'],
];
foreach ($dosenSignSvgs as $svgAsset => [$wAttr, $hAttr]) {
    $svgPath = dirname(__DIR__) . '/public/assets/images/' . $svgAsset;
    assertTrue(is_file($svgPath) && filesize($svgPath) > 50, "Local Dosen SVG asset {$svgAsset} exists and is non-empty");
}

// Frame 1 (34:8263): Standard Antrean Dokumen Mode
$antreanFrame1Html = renderViewString('signing/index', [
    'userName'    => $dosen['name'],
    'userRole'    => $dosen['role'],
    'isAdmin'     => false,
    'documents'   => $dosenQueuePaged['items'],
    'categories'  => $dosenQueuePaged['categories'],
    'filters'     => $dosenQueuePaged['filters'],
    'hasFilters'  => $dosenQueuePaged['has_filters'],
    'pagination'  => $dosenQueuePaged['pagination'],
    'bulkMode'    => false,
    'selectedIds' => [],
]);
assertTrue(str_contains($antreanFrame1Html, 'Antrean Dokumen'), 'Frame 1 (34:8263) renders Antrean Dokumen title');
assertTrue(str_contains($antreanFrame1Html, 'Dr. Bambang Sutrisno, M.T. | Jurusan Teknik Informatika &amp; Komputer PNJ'), 'Frame 1 renders real Dosen subtitle');
assertTrue(
    !str_contains($antreanFrame1Html, 'Aldodos')
    && !str_contains($antreanFrame1Html, 'Aldo Larp Magazne')
    && !str_contains($antreanFrame1Html, 'Lembar Lorem')
    && !str_contains($antreanFrame1Html, 'Lorem ipsum')
    && !str_contains($antreanFrame1Html, 'Miku'),
    'Frame 1 has zero Figma placeholder texts'
);
assertTrue(!str_contains($antreanFrame1Html, 'localhost:3845'), 'Frame 1 has zero temporary Figma localhost URLs');
assertTrue(
    str_contains($antreanFrame1Html, 'class="btn-bulk-sign-header is-mode-standard"')
    && str_contains($antreanFrame1Html, '/assets/images/icon_bulk_sign.svg')
    && str_contains($antreanFrame1Html, 'width="24.6"')
    && str_contains($antreanFrame1Html, 'height="19.1009"'),
    'Frame 1 renders Bulk Sign button in standard purple mode with exact icon_bulk_sign.svg geometry'
);
assertTrue(
    str_contains($antreanFrame1Html, 'class="bulk-checkbox-col d-none"')
    && str_contains($antreanFrame1Html, 'class="text-center antrean-aksi-col "')
    && str_contains($antreanFrame1Html, 'Bubuhi'),
    'Frame 1 hides checkbox column and displays AKSI column with Bubuhi buttons'
);
assertTrue(
    str_contains($antreanFrame1Html, 'for="queueFilterStatus"')
    && str_contains($antreanFrame1Html, 'for="queueFilterCategory"')
    && str_contains($antreanFrame1Html, 'for="queueFilterDateFrom"')
    && str_contains($antreanFrame1Html, 'for="queueFilterDateTo"'),
    'Frame 1 filter controls all have semantic labels'
);

// Frame 4 (34:8495): Bulk Sign Mode Active, 0 Checked
$antreanFrame4Html = renderViewString('signing/index', [
    'userName'    => $dosen['name'],
    'userRole'    => $dosen['role'],
    'isAdmin'     => false,
    'documents'   => $dosenQueuePaged['items'],
    'categories'  => $dosenQueuePaged['categories'],
    'filters'     => $dosenQueuePaged['filters'],
    'hasFilters'  => $dosenQueuePaged['has_filters'],
    'pagination'  => $dosenQueuePaged['pagination'],
    'bulkMode'    => true,
    'selectedIds' => [],
]);
assertTrue(
    str_contains($antreanFrame4Html, 'class="btn-bulk-sign-header is-mode-bulk-idle"')
    && str_contains($antreanFrame4Html, 'is-bulk-mode')
    && !str_contains($antreanFrame4Html, 'is-bulk-mode has-bulk-selection'),
    'Frame 4 (34:8495) renders Bulk Sign button in idle slate mode and table in is-bulk-mode'
);
assertTrue(
    str_contains($antreanFrame4Html, 'class="bulk-checkbox-col "')
    && str_contains($antreanFrame4Html, '/assets/images/icon_checkbox_unchecked.svg')
    && str_contains($antreanFrame4Html, 'width="17.7514"')
    && str_contains($antreanFrame4Html, 'height="18"')
    && str_contains($antreanFrame4Html, 'class="text-center antrean-aksi-col "'),
    'Frame 4 shows unchecked checkbox column with exact geometry and keeps AKSI Bubuhi column visible'
);

// Frame 5 (34:8833): Bulk Sign Mode Active with Selected Documents
$antreanFrame5Html = renderViewString('signing/index', [
    'userName'    => $dosen['name'],
    'userRole'    => $dosen['role'],
    'isAdmin'     => false,
    'documents'   => $dosenQueuePaged['items'],
    'categories'  => $dosenQueuePaged['categories'],
    'filters'     => $dosenQueuePaged['filters'],
    'hasFilters'  => $dosenQueuePaged['has_filters'],
    'pagination'  => $dosenQueuePaged['pagination'],
    'bulkMode'    => true,
    'selectedIds' => ['DOC-2026-00842', 'DOC-2026-00839'],
]);
assertTrue(
    str_contains($antreanFrame5Html, 'class="btn-bulk-sign-header is-mode-bulk-ready"')
    && str_contains($antreanFrame5Html, 'is-bulk-mode has-bulk-selection'),
    'Frame 5 (34:8833) renders Bulk Sign button in ready purple mode and table with has-bulk-selection'
);
assertTrue(
    str_contains($antreanFrame5Html, '/assets/images/icon_checkbox_checked_bg.svg')
    && str_contains($antreanFrame5Html, '/assets/images/icon_checkbox_checked_mark.svg')
    && str_contains($antreanFrame5Html, 'width="10.3514"')
    && str_contains($antreanFrame5Html, 'height="9.12735"'),
    'Frame 5 renders checked checkbox SVGs with exact root geometry'
);
assertTrue(
    str_contains($antreanFrame5Html, 'class="text-center antrean-aksi-col d-none"')
    && str_contains($antreanFrame5Html, 'class="text-center antrean-aksi-cell d-none"'),
    'Frame 5 hides AKSI header and per-row Bubuhi buttons when documents are selected for Bulk Sign'
);
assertTrue(
    str_contains($antreanFrame5Html, '<span id="bulkSelectedCount">2</span> DIPILIH')
    && str_contains($antreanFrame5Html, 'Konfirmasi Bulk Sign'),
    'Frame 5 displays bulk-action-bar with 2 DIPILIH and Konfirmasi Bulk Sign'
);

// Frame 2 (34:8735): Pengesahan PDF — Sedang Mengisi PIN 6-Digit (partial state)
$detailFrame2Html = renderViewString('signing/detail', [
    'userName'   => $dosen['name'],
    'userRole'   => $dosen['role'],
    'doc'        => $doc4Step,
    'totalPages' => 2,
    'pinState'   => 'partial',
]);
assertTrue(
    str_contains($detailFrame2Html, 'Pengesahan PDF')
    && str_contains($detailFrame2Html, 'Semua pengajuan')
    && str_contains($detailFrame2Html, '/assets/images/icon_back_chevron.svg')
    && str_contains($detailFrame2Html, 'width="6.92627"')
    && str_contains($detailFrame2Html, 'height="12.0525"'),
    'Frame 2 (34:8735) renders Pengesahan PDF header and Semua pengajuan back link with exact chevron SVG geometry'
);
assertTrue(
    !str_contains($detailFrame2Html, 'Lorem ipsum')
    && !str_contains($detailFrame2Html, 'Lorem_ipsum_dolor.pdf')
    && !str_contains($detailFrame2Html, 'localhost:3845'),
    'Frame 2 has zero Figma placeholders and zero temporary localhost asset URLs'
);
assertTrue(
    str_contains($detailFrame2Html, 'class="btn-header-tanda-tangani is-pin-incomplete"')
    && !str_contains($detailFrame2Html, 'class="pin-boxes-row is-pin-complete"')
    && (bool) preg_match('/id="pinDigit4"\s+value="8"\s+class="pin-digit-box is-filled is-active-box"/', $detailFrame2Html),
    'Frame 2 renders Tanda Tangani button in incomplete slate state and slot 4 as active box (#4f39f6)'
);
assertTrue(
    str_contains($detailFrame2Html, 'Lembar_Persetujuan_Sidang_v2.pdf')
    && str_contains($detailFrame2Html, 'HALAMAN <span id="pdfCurrentPageNum">1</span> / <span id="pdfTotalPageNum">2</span>')
    && str_contains($detailFrame2Html, 'ZOOM 100%')
    && str_contains($detailFrame2Html, '/assets/images/sample_doc_preview.png')
    && str_contains($detailFrame2Html, 'width="531"')
    && str_contains($detailFrame2Html, 'height="636"'),
    'Frame 2 renders PDF viewer with filename, HALAMAN 1 / 2, ZOOM 100%, and sample_doc_preview.png'
);
assertTrue(
    str_contains($detailFrame2Html, 'Masukkan PIN 6-Digit')
    && str_contains($detailFrame2Html, 'Konfirmasi TTD')
    && str_contains($detailFrame2Html, 'Tolak / Minta Revisi')
    && str_contains($detailFrame2Html, 'Kirim Catatan Revisi')
    && str_contains($detailFrame2Html, 'for="pinDigit1"')
    && str_contains($detailFrame2Html, 'for="revisionReasonInput"')
    && str_contains($detailFrame2Html, 'for="revisionNoteTextarea"')
    && str_contains($detailFrame2Html, 'inputmode="numeric"')
    && str_contains($detailFrame2Html, 'autocomplete="off"'),
    'Frame 2 renders PIN card and Tolak / Minta Revisi card with accessible labels, inputmode=numeric, and autocomplete=off'
);

// Frame 3 (34:8783): Pengesahan PDF — PIN 6-Digit Terisi Penuh (complete state)
$detailFrame3Html = renderViewString('signing/detail', [
    'userName'   => $dosen['name'],
    'userRole'   => $dosen['role'],
    'doc'        => $doc4Step,
    'totalPages' => 2,
    'pinState'   => 'complete',
]);
assertTrue(
    str_contains($detailFrame3Html, 'class="btn-header-tanda-tangani is-pin-ready"')
    && str_contains($detailFrame3Html, 'class="pin-boxes-row is-pin-complete"')
    && substr_count($detailFrame3Html, 'pin-digit-box is-filled is-pin-complete') === 6,
    'Frame 3 (34:8783) renders Tanda Tangani button in ready purple state and all 6 PIN boxes in green completed state'
);

// 5. Execute Client-Side JS for Antrean Dokumen (Frame 1 <-> Frame 4 <-> Frame 5) & Pengesahan PDF (Frame 2 <-> Frame 3 + PDF Viewer) in Node VM
if (
    preg_match('/<script>([\s\S]*?)<\/script>/', $antreanFrame1Html, $antreanScriptMatch)
    && preg_match('/<script>([\s\S]*?)<\/script>/', $detailFrame2Html, $detailScriptMatch)
) {
    $antreanJsFile = tempnam(sys_get_temp_dir(), 'tandaku_antrean_src_') . '.js';
    $detailJsFile = tempnam(sys_get_temp_dir(), 'tandaku_detail_src_') . '.js';
    $dosenNodeHarness = tempnam(sys_get_temp_dir(), 'tandaku_dosen_vm_') . '.mjs';

    file_put_contents($antreanJsFile, $antreanScriptMatch[1]);
    file_put_contents($detailJsFile, $detailScriptMatch[1]);

    $dosenHarnessCode = <<<'JS'
import fs from 'node:fs';
import vm from 'node:vm';

const antreanSource = fs.readFileSync(process.argv[2], 'utf8');
const detailSource = fs.readFileSync(process.argv[3], 'utf8');

class ClassListMock {
    constructor(initial = []) { this.set = new Set(initial.filter(Boolean)); }
    add(...cls) { cls.forEach(c => this.set.add(c)); }
    remove(...cls) { cls.forEach(c => this.set.delete(c)); }
    toggle(c, force) {
        if (force === undefined) {
            if (this.set.has(c)) { this.set.delete(c); return false; }
            this.set.add(c); return true;
        }
        if (force) this.set.add(c); else this.set.delete(c);
        return Boolean(force);
    }
    contains(c) { return this.set.has(c); }
}

class ElementMock {
    constructor(id, classes = [], attrs = {}) {
        this.id = id;
        this.classList = new ClassListMock(classes);
        this.attrs = { ...attrs };
        this.listeners = {};
        this.textContent = attrs.textContent || '';
        this.value = attrs.value || '';
        this.checked = Boolean(attrs.checked);
        this.disabled = Boolean(attrs.disabled);
        this.style = {};
        this.childrenMap = {};
        this.parentRow = null;
        this.parentCell = null;
    }
    setAttribute(k, v) { this.attrs[k] = String(v); }
    getAttribute(k) { return this.attrs[k] ?? null; }
    addEventListener(type, fn) {
        this.listeners[type] = this.listeners[type] || [];
        this.listeners[type].push(fn);
    }
    async dispatch(type, eventObj = {}) {
        const list = this.listeners[type] || [];
        for (const fn of list) {
            await fn({ preventDefault() {}, ...eventObj });
        }
    }
    closest(sel) {
        if (sel === '.bulk-checkbox-cell') return this.parentCell;
        if (sel === '.antrean-row') return this.parentRow;
        return null;
    }
    querySelector(sel) { return this.childrenMap[sel] || null; }
    focus() { this.focused = true; }
    submit() { this.submitted = true; }
}

// --- Part A: Antrean Dokumen JS (Frame 1 -> Frame 4 -> Frame 5 -> Frame 4 -> Frame 1) ---
const antreanEls = {
    btnBulkSignToggle: new ElementMock('btnBulkSignToggle', ['btn-bulk-sign-header', 'is-mode-standard']),
    antreanTable: new ElementMock('antreanTable', ['table', 'document-table', 'antrean-table']),
    bulkHeaderCol: new ElementMock('bulkHeaderCol', ['bulk-checkbox-col', 'd-none']),
    antreanAksiHeader: new ElementMock('antreanAksiHeader', ['antrean-aksi-col']),
    filterModeInput: new ElementMock('filterModeInput'),
    bulkActionBar: new ElementMock('bulkActionBar', ['bulk-action-bar', 'd-none']),
    bulkSelectedCount: new ElementMock('bulkSelectedCount', [], { textContent: '0' }),
    bulkPinInput: new ElementMock('bulkPinInput'),
    bulkPinError: new ElementMock('bulkPinError', ['d-none']),
    bulkSignForm: new ElementMock('bulkSignForm'),
};

const row1 = new ElementMock('row1', ['antrean-row']);
const cell1 = new ElementMock('cell1', ['bulk-checkbox-cell', 'd-none']);
cell1.childrenMap['.unchecked-svg'] = new ElementMock('u1', ['unchecked-svg']);
cell1.childrenMap['.bulk-checkbox-checked-wrap'] = new ElementMock('c1', ['bulk-checkbox-checked-wrap', 'd-none']);
const cb1 = new ElementMock('cb1', ['bulk-row-checkbox'], { value: 'DOC-2026-00842' });
cb1.parentRow = row1;
cb1.parentCell = cell1;

const row2 = new ElementMock('row2', ['antrean-row']);
const cell2 = new ElementMock('cell2', ['bulk-checkbox-cell', 'd-none']);
cell2.childrenMap['.unchecked-svg'] = new ElementMock('u2', ['unchecked-svg']);
cell2.childrenMap['.bulk-checkbox-checked-wrap'] = new ElementMock('c2', ['bulk-checkbox-checked-wrap', 'd-none']);
const cb2 = new ElementMock('cb2', ['bulk-row-checkbox'], { value: 'DOC-2026-00839' });
cb2.parentRow = row2;
cb2.parentCell = cell2;

const aksiCell1 = new ElementMock('aksi1', ['antrean-aksi-cell']);
const aksiCell2 = new ElementMock('aksi2', ['antrean-aksi-cell']);

let antreanReady = null;
const antreanDoc = {
    addEventListener(type, fn) { if (type === 'DOMContentLoaded') antreanReady = fn; },
    getElementById(id) { return antreanEls[id] || null; },
    querySelectorAll(sel) {
        if (sel === '.bulk-checkbox-cell') return [cell1, cell2];
        if (sel === '.antrean-aksi-cell') return [aksiCell1, aksiCell2];
        if (sel === '.bulk-row-checkbox') return [cb1, cb2];
        return [];
    },
};

vm.runInNewContext(antreanSource, { document: antreanDoc, Array, Boolean, String });
await antreanReady();

// Click Bulk Sign -> Frame 4
await antreanEls.btnBulkSignToggle.dispatch('click');
const stateFrame4 = {
    isBulkMode: antreanEls.antreanTable.classList.contains('is-bulk-mode'),
    btnIdle: antreanEls.btnBulkSignToggle.classList.contains('is-mode-bulk-idle'),
    checkboxColVisible: !antreanEls.bulkHeaderCol.classList.contains('d-none'),
    aksiHeaderVisible: !antreanEls.antreanAksiHeader.classList.contains('d-none'),
};

// Check cb1 & cb2 -> Frame 5
cb1.checked = true;
await cb1.dispatch('change');
cb2.checked = true;
await cb2.dispatch('change');
await antreanEls.btnBulkSignToggle.dispatch('click');
const stateFrame5 = {
    hasSelection: antreanEls.antreanTable.classList.contains('has-bulk-selection'),
    btnReady: antreanEls.btnBulkSignToggle.classList.contains('is-mode-bulk-ready'),
    aksiHeaderHidden: antreanEls.antreanAksiHeader.classList.contains('d-none'),
    aksiCellsHidden: aksiCell1.classList.contains('d-none') && aksiCell2.classList.contains('d-none'),
    checkedIconVisible: !cell1.childrenMap['.bulk-checkbox-checked-wrap'].classList.contains('d-none'),
    selectedCount: antreanEls.bulkSelectedCount.textContent,
    actionBarVisible: !antreanEls.bulkActionBar.classList.contains('d-none'),
    pinPromptShown: !antreanEls.bulkPinError.classList.contains('d-none') && antreanEls.bulkPinInput.focused === true,
};

// Uncheck both & click Bulk Sign -> back to Frame 1
cb1.checked = false;
await cb1.dispatch('change');
cb2.checked = false;
await cb2.dispatch('change');
await antreanEls.btnBulkSignToggle.dispatch('click');
const stateBackToFrame1 = {
    isBulkMode: antreanEls.antreanTable.classList.contains('is-bulk-mode'),
    btnStandard: antreanEls.btnBulkSignToggle.classList.contains('is-mode-standard'),
    checkboxColHidden: antreanEls.bulkHeaderCol.classList.contains('d-none'),
};

// --- Part B: Pengesahan PDF JS (Frame 2 <-> Frame 3 + PDF Viewer) ---
const pinBoxesRow = new ElementMock('pinBoxesRow', ['pin-boxes-row']);
const pinBoxes = [1, 2, 3, 4, 5, 6].map(i => new ElementMock('pinDigit' + i, ['pin-digit-box']));
const detailEls = {
    combinedPinInput: new ElementMock('combinedPinInput'),
    btnHeaderTandaTangani: new ElementMock('btnHeaderTandaTangani', ['btn-header-tanda-tangani', 'is-pin-incomplete']),
    pinSignForm: new ElementMock('pinSignForm'),
    pinValidationError: new ElementMock('pinValidationError', ['d-none']),
    rejectRevisionForm: new ElementMock('rejectRevisionForm'),
    revisionReasonInput: new ElementMock('revisionReasonInput'),
    revisionNoteTextarea: new ElementMock('revisionNoteTextarea'),
    rejectValidationError: new ElementMock('rejectValidationError', ['d-none']),
    btnPdfPrevPage: new ElementMock('btnPdfPrevPage', [], { disabled: true }),
    btnPdfNextPage: new ElementMock('btnPdfNextPage', [], { disabled: false }),
    pdfCurrentPageNum: new ElementMock('pdfCurrentPageNum', [], { textContent: '1' }),
    pdfTotalPageNum: new ElementMock('pdfTotalPageNum', [], { textContent: '2' }),
    btnPdfZoomOut: new ElementMock('btnPdfZoomOut'),
    btnPdfZoomIn: new ElementMock('btnPdfZoomIn'),
    pdfViewerZoomLabel: new ElementMock('pdfViewerZoomLabel', [], { textContent: 'ZOOM 100%' }),
    signingPdfPreviewImg: new ElementMock('signingPdfPreviewImg'),
    signingPdfPageSheet: new ElementMock('signingPdfPageSheet', ['signing-pdf-page2-sheet', 'd-none']),
    pdfSheetFrame: new ElementMock('pdfSheetFrame', ['signing-pdf-sheet-frame']),
    pdfSheetPageLabel: new ElementMock('pdfSheetPageLabel', [], { textContent: 'HALAMAN 2 / 2' }),
    pdfCanvasViewport: new ElementMock('pdfCanvasViewport'),
};

let detailReady = null;
const detailDoc = {
    addEventListener(type, fn) { if (type === 'DOMContentLoaded') detailReady = fn; },
    getElementById(id) { return detailEls[id] || null; },
    querySelector(sel) { if (sel === '.pin-boxes-row') return pinBoxesRow; return null; },
    querySelectorAll(sel) { if (sel === '.pin-digit-box') return pinBoxes; return []; },
};

vm.runInNewContext(detailSource, { document: detailDoc, Array, Boolean, String, Math, parseInt });
await detailReady();

// Paste 6 digits -> Frame 3
await pinBoxes[0].dispatch('paste', {
    clipboardData: { getData: () => '123456' },
});
const stateDetailFrame3 = {
    combinedPin: detailEls.combinedPinInput.value,
    rowComplete: pinBoxesRow.classList.contains('is-pin-complete'),
    allBoxesGreen: pinBoxes.every(b => b.classList.contains('is-pin-complete')),
    headerBtnReady: detailEls.btnHeaderTandaTangani.classList.contains('is-pin-ready'),
};

// Backspace on 6th box -> reverts to Frame 2
await pinBoxes[5].dispatch('keydown', { key: 'Backspace' });
const stateDetailBackToFrame2 = {
    combinedPin: detailEls.combinedPinInput.value,
    rowComplete: pinBoxesRow.classList.contains('is-pin-complete'),
    headerBtnIncomplete: detailEls.btnHeaderTandaTangani.classList.contains('is-pin-incomplete'),
};

// PDF Viewer Page & Zoom controls
await detailEls.btnPdfNextPage.dispatch('click');
await detailEls.btnPdfZoomIn.dispatch('click');
const pdfViewerState = {
    pageNum: detailEls.pdfCurrentPageNum.textContent,
    zoomLabel: detailEls.pdfViewerZoomLabel.textContent,
    zoomWidth: detailEls.pdfSheetFrame.style.width,
    page1ImgHidden: detailEls.signingPdfPreviewImg.classList.contains('d-none'),
    page2SheetVisible: !detailEls.signingPdfPageSheet.classList.contains('d-none'),
};

console.log(JSON.stringify({ stateFrame4, stateFrame5, stateBackToFrame1, stateDetailFrame3, stateDetailBackToFrame2, pdfViewerState }));
JS;

    file_put_contents($dosenNodeHarness, $dosenHarnessCode);
    $dosenNodeOut = shell_exec(sprintf('node "%s" "%s" "%s" 2>&1', $dosenNodeHarness, $antreanJsFile, $detailJsFile));
    @unlink($antreanJsFile);
    @unlink($detailJsFile);
    @unlink($dosenNodeHarness);

    $dosenJsRes = is_string($dosenNodeOut) ? json_decode(trim($dosenNodeOut), true) : null;
    assertTrue(is_array($dosenJsRes), 'Client-side Antrean & Pengesahan PDF JS executed cleanly in Node runtime');
    if (is_array($dosenJsRes)) {
        assertTrue(
            ($dosenJsRes['stateFrame4']['isBulkMode'] ?? false) === true
            && ($dosenJsRes['stateFrame4']['btnIdle'] ?? false) === true
            && ($dosenJsRes['stateFrame4']['checkboxColVisible'] ?? false) === true
            && ($dosenJsRes['stateFrame4']['aksiHeaderVisible'] ?? false) === true,
            'Client-side JS: clicking Bulk Sign transitions Frame 1 -> Frame 4 (checkboxes visible, AKSI visible, button slate)'
        );
        assertTrue(
            ($dosenJsRes['stateFrame5']['hasSelection'] ?? false) === true
            && ($dosenJsRes['stateFrame5']['btnReady'] ?? false) === true
            && ($dosenJsRes['stateFrame5']['aksiHeaderHidden'] ?? false) === true
            && ($dosenJsRes['stateFrame5']['aksiCellsHidden'] ?? false) === true
            && ($dosenJsRes['stateFrame5']['checkedIconVisible'] ?? false) === true
            && ($dosenJsRes['stateFrame5']['selectedCount'] ?? '') === '2'
            && ($dosenJsRes['stateFrame5']['actionBarVisible'] ?? false) === true
            && ($dosenJsRes['stateFrame5']['pinPromptShown'] ?? false) === true,
            'Client-side JS: checking rows transitions Frame 4 -> Frame 5 (AKSI column hidden, checked SVGs shown, 2 DIPILIH bar visible, header Bulk Sign prompts for PIN)'
        );
        assertTrue(
            ($dosenJsRes['stateBackToFrame1']['isBulkMode'] ?? true) === false
            && ($dosenJsRes['stateBackToFrame1']['btnStandard'] ?? false) === true
            && ($dosenJsRes['stateBackToFrame1']['checkboxColHidden'] ?? false) === true,
            'Client-side JS: unchecking and clicking Bulk Sign transitions Frame 4 -> Frame 1'
        );
        assertTrue(
            ($dosenJsRes['stateDetailFrame3']['combinedPin'] ?? '') === '123456'
            && ($dosenJsRes['stateDetailFrame3']['rowComplete'] ?? false) === true
            && ($dosenJsRes['stateDetailFrame3']['allBoxesGreen'] ?? false) === true
            && ($dosenJsRes['stateDetailFrame3']['headerBtnReady'] ?? false) === true,
            'Client-side JS: entering 6 digits transitions Pengesahan PDF from Frame 2 -> Frame 3 (green PIN boxes + purple Tanda Tangani button)'
        );
        assertTrue(
            ($dosenJsRes['stateDetailBackToFrame2']['combinedPin'] ?? '') === '12345'
            && ($dosenJsRes['stateDetailBackToFrame2']['rowComplete'] ?? true) === false
            && ($dosenJsRes['stateDetailBackToFrame2']['headerBtnIncomplete'] ?? false) === true,
            'Client-side JS: Backspace on 6th digit reverts Pengesahan PDF from Frame 3 -> Frame 2'
        );
        assertTrue(
            ($dosenJsRes['pdfViewerState']['pageNum'] ?? '') === '2'
            && ($dosenJsRes['pdfViewerState']['zoomLabel'] ?? '') === 'ZOOM 125%'
            && ($dosenJsRes['pdfViewerState']['zoomWidth'] ?? '') === '664px'
            && ($dosenJsRes['pdfViewerState']['page1ImgHidden'] ?? false) === true
            && ($dosenJsRes['pdfViewerState']['page2SheetVisible'] ?? false) === true,
            'Client-side JS: PDF viewer next-page and zoom-in buttons update page indicator, zoom percentage, frame width (664px), and switch to Page 2 sheet'
        );

// Dashboard role-aware rendering checks (Dosen vs Mahasiswa vs Mahasiswa Berpangkat)
$dosenDashView = renderViewString('dashboard/index', [
    'userName'            => $dosen['name'],
    'userRole'            => $dosen['role'],
    'isDosen'             => true,
    'hasSigningAuthority' => true,
    'tableTitle'          => 'Semua Pengajuan',
    'seeAllUrl'           => '/dokumen',
    'metrics'             => [
        'total'     => ['label' => 'TOTAL PENGAJUAN', 'count' => '0 Berkas', 'sub' => 'Dokumen terdaftar di sistem'],
        'waiting'   => ['label' => 'MENUNGGU TTD', 'count' => '0 Berkas', 'sub' => 'Dalam antrean verifikasi penandatangan'],
        'revision'  => ['label' => 'PERLU REVISI', 'count' => '0 Berkas', 'sub' => 'Tidak ada catatan revisi tertunda'],
        'completed' => ['label' => 'SELESAI DISAHKAN', 'count' => '0 Berkas', 'sub' => 'Dokumen sah & terenkripsi'],
    ],
    'documents'           => [],
    'pagination'          => ['total' => 0, 'per_page' => 10, 'per_options' => [5, 10, 25, 50], 'page' => 1, 'total_pages' => 1, 'from' => 0, 'to' => 0, 'sort' => 'desc'],
]);
assertTrue(
    str_contains($dosenDashView, 'DASBOR DOSEN')
    && str_contains($dosenDashView, 'TOTAL PENGAJUAN')
    && str_contains($dosenDashView, 'href="/ajukan"')
    && str_contains($dosenDashView, 'href="/minta"')
    && str_contains($dosenDashView, 'Semua Pengajuan')
    && str_contains($dosenDashView, 'href="/dokumen"'),
    'Dosen Dashboard view renders DASBOR DOSEN, TOTAL PENGAJUAN, AJUKAN & MEMINTA tiles, and Semua Pengajuan table (Figma 34:8096)'
);

$kahimDashView = renderViewString('dashboard/index', [
    'userName'            => $kahim['name'],
    'userRole'            => $kahim['role'],
    'isDosen'             => false,
    'hasSigningAuthority' => true,
    'tableTitle'          => 'Semua Pengajuan',
    'seeAllUrl'           => '/dokumen',
    'metrics'             => [
        'total'     => ['label' => 'TOTAL PENGAJUAN', 'count' => '14 Berkas', 'sub' => 'Dokumen terdaftar di sistem'],
        'waiting'   => ['label' => 'MENUNGGU TTD', 'count' => '2 Berkas', 'sub' => 'Dalam antrean verifikasi dosen'],
        'revision'  => ['label' => 'PERLU REVISI', 'count' => '1 Berkas', 'sub' => 'REV-8799 | Perlu perbaikan berkas'],
        'completed' => ['label' => 'SELESAI DISAHKAN', 'count' => '9 Berkas', 'sub' => 'Dokumen sah & terenkripsi'],
    ],
    'documents'           => array_slice($kahimDocs, 0, 5),
    'pagination'          => ['total' => 14, 'per_page' => 10, 'per_options' => [5, 10, 25, 50], 'page' => 1, 'total_pages' => 2, 'from' => 1, 'to' => 5, 'sort' => 'desc'],
]);
assertTrue(
    str_contains($kahimDashView, 'href="/ajukan"')
    && str_contains($kahimDashView, 'href="/minta"')
    && str_contains($kahimDashView, 'href="/pengesahan"'),
    'Mahasiswa Berpangkat Dashboard view renders AJUKAN, MEMINTA, and PENGESAHAN action tiles'
);
    }
}

echo "\n=== 6f. Master TTD & PIN Model, View, Asset & Client JS Tests (Section 34:11024) ===\n";
Session::start();
$_SESSION = [];

$masterTestUser = [
    'name'  => 'Dr. Bambang Unit Test',
    'email' => 'master.unit@stu.pnj.ac.id',
    'role'  => 'dosen',
];

$defaultSigState = \App\Models\User::getSignatureState($masterTestUser);
assertSameValue('', $defaultSigState['preview_src'] ?? null, 'Initial signature state has empty preview_src (zero dummy TTD)');
assertSameValue(false, $defaultSigState['is_default'] ?? true, 'Initial signature state is_default is false');
assertTrue(($defaultSigState['active_cert'] ?? 'x') === null, 'Initial signature state has null active_cert');
assertSameValue([], $defaultSigState['history'] ?? null, 'Initial signature state has empty history');

$makeTestPngDataUri = static function (int $width = 16, int $height = 16): string {
    $chunk = static function (string $type, string $data): string {
        $len = pack('N', strlen($data));
        $crc = pack('N', crc32($type . $data));
        return $len . $type . $data . $crc;
    };
    $ihdr = pack('NNCCCCC', $width, $height, 8, 6, 0, 0, 0);
    $row = "\x00" . str_repeat("\x10\x20\x30\xFF", $width);
    $rawPixels = str_repeat($row, $height);
    $idat = zlib_encode($rawPixels, ZLIB_ENCODING_DEFLATE);
    $png = "\x89PNG\r\n\x1a\n"
        . $chunk('IHDR', $ihdr)
        . $chunk('IDAT', $idat)
        . $chunk('IEND', '');
    return 'data:image/png;base64,' . base64_encode($png);
};

$validPngUri = $makeTestPngDataUri(24, 12);
$future90 = (new DateTimeImmutable('today'))->modify('+90 days')->format('Y-m-d');
$future120 = (new DateTimeImmutable('today'))->modify('+120 days')->format('Y-m-d');
$pastDate = (new DateTimeImmutable('today'))->modify('-5 days')->format('Y-m-d');
$tooFarDate = (new DateTimeImmutable('today'))->modify('+2500 days')->format('Y-m-d');

$badSvgSig = \App\Models\User::updateSignature($masterTestUser, 'data:image/svg+xml;base64,' . base64_encode('<svg></svg>'), $future90, '123456');
assertTrue(!$badSvgSig['ok'], 'updateSignature rejects SVG data URI (XSS prevention)');

$badFakePng = \App\Models\User::updateSignature($masterTestUser, 'data:image/png;base64,' . base64_encode(str_repeat('A', 200)), $future90, '123456');
assertTrue(!$badFakePng['ok'], 'updateSignature rejects non-PNG bytes disguised as data:image/png');

$badPastDate = \App\Models\User::updateSignature($masterTestUser, $validPngUri, $pastDate, '123456');
assertTrue(!$badPastDate['ok'], 'updateSignature rejects past valid_until date');

$badFarDate = \App\Models\User::updateSignature($masterTestUser, $validPngUri, $tooFarDate, '123456');
assertTrue(!$badFarDate['ok'], 'updateSignature rejects valid_until > 5 years');

$bombPngUri = $makeTestPngDataUri(5000, 1);
$badDimBomb = \App\Models\User::updateSignature($masterTestUser, $bombPngUri, $future90, '123456');
assertTrue(!$badDimBomb['ok'], 'updateSignature rejects oversized PNG dimensions (> 4096px)');

$todayIsoTest = (new DateTimeImmutable('today'))->format('Y-m-d');
$todaySigUser = ['name' => 'Today Expiry Test', 'email' => 'today.unit@stu.pnj.ac.id', 'role' => 'dosen'];
$okSigToday = \App\Models\User::updateSignature($todaySigUser, $validPngUri, $todayIsoTest, '123456');
assertTrue($okSigToday['ok'], 'updateSignature accepts valid_until = today');
$todaySigState = \App\Models\User::getSignatureState($todaySigUser);
assertSameValue('HARI INI', $todaySigState['active_cert']['badge'] ?? '', 'Signature expiring today displays HARI INI badge instead of 1 HARI');
assertSameValue(0, $todaySigState['active_cert']['days_left'] ?? -1, 'Signature expiring today has days_left = 0');

$expiredUser = ['name' => 'Expired Test', 'email' => 'expired.unit@stu.pnj.ac.id', 'role' => 'dosen'];
$_SESSION['user_signatures']['expired.unit@stu.pnj.ac.id'] = [
    [
        'signature_image' => $validPngUri,
        'valid_from'      => (new DateTimeImmutable('today'))->modify('-190 days')->format('Y-m-d'),
        'valid_until'     => (new DateTimeImmutable('today'))->modify('-10 days')->format('Y-m-d'),
        'status'          => 'active',
        'deactivated_at'  => null,
        'updated_at'      => (new DateTimeImmutable('today'))->modify('-190 days')->format('Y-m-d'),
    ],
];
$expiredState = \App\Models\User::getSignatureState($expiredUser);
assertTrue($expiredState['active_cert'] === null, 'Naturally expired certificate sets active_cert to null');
assertSameValue('Kedaluwarsa 10 Hari Lalu', $expiredState['history'][0]['subtitle'] ?? '', 'Naturally expired certificate calculates days since valid_until instead of updated_at');

$badPinSig = \App\Models\User::updateSignature($masterTestUser, $validPngUri, $future90, '999999');
assertTrue(!$badPinSig['ok'], 'updateSignature rejects wrong 6-digit PIN');

$okSig1 = \App\Models\User::updateSignature($masterTestUser, $validPngUri, $future90, '123456');
assertTrue($okSig1['ok'], 'updateSignature succeeds with valid PNG, future date, and valid PIN');

$afterSig1 = \App\Models\User::getSignatureState($masterTestUser);
assertTrue(str_starts_with((string) ($afterSig1['preview_src'] ?? ''), 'data:image/png;base64,'), 'Updated signature preview uses canonical PNG data URI');
assertSameValue('90 HARI', $afterSig1['active_cert']['badge'] ?? '', 'Updated signature calculates 90 HARI active badge');

$okSig2 = \App\Models\User::updateSignature($masterTestUser, $validPngUri, $future120, '123456');
assertTrue($okSig2['ok'], 'Second updateSignature succeeds and archives previous certificate');
$afterSig2 = \App\Models\User::getSignatureState($masterTestUser);
assertSameValue('120 HARI', $afterSig2['active_cert']['badge'] ?? '', 'Second update updates active badge to 120 HARI');
assertSameValue(1, count($afterSig2['history'] ?? []), 'Previous active certificate moves into NonAktif history');

// Unit tests for User::updatePin
$pinSameErr = \App\Models\User::updatePin($masterTestUser, '123456', '123456', '123456');
assertTrue(!$pinSameErr['ok'], 'updatePin rejects reusing the same PIN');

$pinMismatchErr = \App\Models\User::updatePin($masterTestUser, '123456', '654321', '654320');
assertTrue(!$pinMismatchErr['ok'], 'updatePin rejects mismatched confirm PIN');

$pinFormatErr = \App\Models\User::updatePin($masterTestUser, '123456', '12ab56', '12ab56');
assertTrue(!$pinFormatErr['ok'], 'updatePin rejects non-numeric new PIN');

$pinWrongOldErr = \App\Models\User::updatePin($masterTestUser, '000000', '654321', '654321');
assertTrue(!$pinWrongOldErr['ok'], 'updatePin rejects incorrect old PIN');

$pinUpdateOk = \App\Models\User::updatePin($masterTestUser, '123456', '654321', '654321');
assertTrue($pinUpdateOk['ok'], 'updatePin succeeds with valid old/new/confirm PIN');
assertTrue(\App\Models\User::verifyPin($masterTestUser, '654321')['ok'], 'verifyPin accepts newly updated PIN 654321');
assertTrue(!\App\Models\User::verifyPin($masterTestUser, '123456')['ok'], 'verifyPin rejects old PIN 123456 after update');

// Master TTD rate limit lockout check on updatePin
$masterRateUser = ['name' => 'Rate Test', 'email' => 'master.rate@stu.pnj.ac.id', 'role' => 'dosen'];
for ($mr = 1; $mr <= 5; $mr++) {
    \App\Models\User::updatePin($masterRateUser, '000000', '654321', '654321');
}
$masterLocked = \App\Models\User::updatePin($masterRateUser, '123456', '654321', '654321');
assertTrue(!$masterLocked['ok'] && !empty($masterLocked['locked']), 'updatePin enforces 5-attempt lockout even when 6th attempt uses valid old PIN');
$_SESSION = [];

// View & Asset Tests for views/pages/master_ttd/index.php
$masterSigSvgPath = dirname(__DIR__) . '/public/assets/images/signature_default_preview.svg';
assertTrue(is_file($masterSigSvgPath) && filesize($masterSigSvgPath) > 50, 'Local SVG signature_default_preview.svg exists and is non-empty');

$masterHistoryRes = Document::filterAndPaginate(Document::signedHistoryForUser($dosen), ['page' => '1', 'per_page' => '10', 'sort' => 'desc'], false);
$populatedSigState = [
    'preview_src' => '/assets/images/signature_default_preview.svg',
    'is_default'  => false,
    'active_cert' => [
        'title'        => 'Aktif s.d ' . date('d F Y', strtotime('+180 days')),
        'subtitle'     => 'Dibuat pada ' . date('d F Y'),
        'badge'        => '180 HARI',
        'badge_type'   => 'active',
        'days_left'    => 180,
        'valid_from'   => date('Y-m-d'),
        'valid_until'  => date('Y-m-d', strtotime('+180 days')),
    ],
    'history'     => [
        [
            'title'      => 'Masa Aktif Habis',
            'subtitle'   => 'Kedaluwarsa 1 Hari Lalu',
            'badge'      => 'NonAktif',
            'badge_type' => 'expired',
        ],
    ],
];
$masterViewHtml = renderViewString('master_ttd/index', [
    'userName'       => $dosen['name'],
    'userRole'       => $dosen['role'],
    'signatureState' => $populatedSigState,
    'documents'      => $masterHistoryRes['items'],
    'categories'     => $masterHistoryRes['categories'],
    'filters'        => $masterHistoryRes['filters'],
    'hasFilters'     => $masterHistoryRes['has_filters'],
    'pagination'     => $masterHistoryRes['pagination'],
]);

assertTrue(
    str_contains($masterViewHtml, 'Master TTD &amp; PIN')
    && str_contains($masterViewHtml, 'Tanda Tangan')
    && str_contains($masterViewHtml, 'Update TTD')
    && str_contains($masterViewHtml, 'PIN saat ini')
    && str_contains($masterViewHtml, 'Update PIN')
    && str_contains($masterViewHtml, 'Masa Aktif TTD')
    && str_contains($masterViewHtml, '180 HARI')
    && str_contains($masterViewHtml, 'NonAktif')
    && str_contains($masterViewHtml, 'Riwayat Pembubuhan')
    && str_contains($masterViewHtml, 'DIBUBUHI PADA')
    && str_contains($masterViewHtml, 'PENGIRIM')
    && str_contains($masterViewHtml, 'id="ttdSignatureCanvas"')
    && str_contains($masterViewHtml, 'Berlaku Sampai Tanggal')
    && str_contains($masterViewHtml, 'Bersihkan Canvas')
    && str_contains($masterViewHtml, 'Masukkan PIN Sebelumnya')
    && str_contains($masterViewHtml, 'Masukkan PIN Terbaru')
    && str_contains($masterViewHtml, 'Masukkan PIN Terbaru Verifikasi'),
    'Master TTD & PIN view renders all Frame 1 cards, Riwayat Pembubuhan table, and Frame 2 & 3 modals'
);
assertTrue(
    !str_contains($masterViewHtml, 'Lorem ipsum')
    && !str_contains($masterViewHtml, 'Aldodos')
    && !str_contains($masterViewHtml, 'Aldo Larp Magazne')
    && !str_contains($masterViewHtml, 'Miku')
    && !str_contains($masterViewHtml, 'localhost:3845'),
    'Master TTD & PIN view contains zero Figma placeholders and zero localhost:3845 URLs'
);
assertTrue(
    !str_contains($masterViewHtml, 'value="123456"') && !str_contains($masterViewHtml, '123456'),
    'Master TTD & PIN view never leaks plaintext PIN into DOM'
);

$masterEmptyRes = Document::filterAndPaginate([], ['q' => '<script>alert(9)</script>'], false);
$masterEmptyHtml = renderViewString('master_ttd/index', [
    'userName'       => $newStudent['name'],
    'userRole'       => $newStudent['role'],
    'signatureState' => $defaultSigState,
    'documents'      => $masterEmptyRes['items'],
    'categories'     => $masterEmptyRes['categories'],
    'filters'        => $masterEmptyRes['filters'],
    'hasFilters'     => $masterEmptyRes['has_filters'],
    'pagination'     => $masterEmptyRes['pagination'],
]);
assertTrue(
    str_contains($masterEmptyHtml, 'Belum Ada File')
    && str_contains($masterEmptyHtml, 'id="activeSignaturePreviewEmpty"')
    && str_contains($masterEmptyHtml, 'Belum ada TTD tersimpan')
    && !str_contains($masterEmptyHtml, '<script>alert(9)</script>')
    && str_contains($masterEmptyHtml, '&lt;script&gt;alert(9)&lt;/script&gt;'),
    'Master TTD & PIN empty/filtered state renders empty TTD placeholder and escapes XSS query'
);

// Node VM execution of Master TTD & PIN client-side JS (Canvas draw/clear + Update PIN validation)
$nodeVer = shell_exec('node -v 2>&1');
if (is_string($nodeVer) && str_starts_with(trim($nodeVer), 'v')) {
    preg_match('/<script>([\s\S]*?)<\/script>/', $masterViewHtml, $masterJsMatch);
    $masterJsCode = $masterJsMatch[1] ?? '';
    $masterJsBase = tempnam(sys_get_temp_dir(), 'tandaku_master_js_');
    $masterHarnessBase = tempnam(sys_get_temp_dir(), 'tandaku_master_harness_');
    $masterJsFile = $masterJsBase . '.js';
    $masterHarnessFile = $masterHarnessBase . '.cjs';
    file_put_contents($masterJsFile, $masterJsCode);

    $masterHarnessCode = <<<'JS'
const fs = require('fs');
const vm = require('vm');
const source = fs.readFileSync(process.argv[2], 'utf8');

function makeClassList(initial = []) {
  const set = new Set(initial);
  return {
    add: (...c) => c.forEach(x => set.add(x)),
    remove: (...c) => c.forEach(x => set.delete(x)),
    toggle: (c, force) => {
      if (force === true) { set.add(c); return true; }
      if (force === false) { set.delete(c); return false; }
      if (set.has(c)) { set.delete(c); return false; }
      set.add(c); return true;
    },
    contains: (c) => set.has(c),
  };
}

function makeEl(id, extra = {}) {
  const listeners = {};
  return Object.assign({
    id,
    value: '',
    textContent: '',
    classList: makeClassList(),
    attributes: {},
    style: {},
    setAttribute(k, v) { this.attributes[k] = String(v); },
    getAttribute(k) { return this.attributes[k] ?? null; },
    addEventListener(ev, fn) { (listeners[ev] = listeners[ev] || []).push(fn); },
    async dispatch(ev, payload = {}) {
      let prevented = false;
      const evt = Object.assign({
        preventDefault() { prevented = true; },
      }, payload);
      for (const fn of (listeners[ev] || [])) {
        await fn(evt);
      }
      return { prevented, evt };
    },
    focus() {},
    querySelector() { return null; },
    querySelectorAll() { return []; },
  }, extra);
}

const makePinGroup = (prefix, hiddenId) => {
  const hidden = makeEl(hiddenId);
  const boxes = Array.from({ length: 6 }, (_, i) => makeEl(prefix + (i + 1)));
  const row = makeEl(prefix + 'Row', {
    querySelectorAll(sel) { return sel === '.pin-digit-box' ? boxes : []; },
  });
  row.setAttribute('data-pin-group', prefix);
  row.setAttribute('data-hidden-target', hiddenId);
  return { row, hidden, boxes };
};

const ttdPin = makePinGroup('ttdPinDigit', 'ttdCombinedPinInput');
const oldPin = makePinGroup('oldPinDigit', 'oldPinInput');
const newPin = makePinGroup('newPinDigit', 'newPinInput');
const confirmPin = makePinGroup('confirmPinDigit', 'confirmPinInput');

const fakeCtx = {
  setTransform() {},
  clearRect() {},
  beginPath() {},
  moveTo() {},
  lineTo() {},
  stroke() {},
  closePath() {},
};

let canvasResizeCount = 0;
let canvasWidthBacking = 598;
let canvasHeightBacking = 241;
const canvasEl = makeEl('ttdSignatureCanvas', {
  getBoundingClientRect() { return { left: 0, top: 0, width: 595, height: 241 }; },
  getContext() { return fakeCtx; },
  toDataURL() { return 'data:image/png;base64,iVBORw0KGgo='; },
  setPointerCapture() {},
});
Object.defineProperty(canvasEl, 'width', {
  get() { return canvasWidthBacking; },
  set(v) { canvasResizeCount++; canvasWidthBacking = Math.trunc(v); },
});
Object.defineProperty(canvasEl, 'height', {
  get() { return canvasHeightBacking; },
  set(v) { canvasHeightBacking = Math.trunc(v); },
});

const els = {
  ttdSignatureCanvas: canvasEl,
  ttdCanvasPlaceholder: makeEl('ttdCanvasPlaceholder'),
  ttdSignatureData: makeEl('ttdSignatureData'),
  btnClearTtdCanvas: makeEl('btnClearTtdCanvas'),
  updateTtdModal: makeEl('updateTtdModal'),
  updateTtdForm: makeEl('updateTtdForm'),
  ttdValidUntil: makeEl('ttdValidUntil', { value: '2027-06-01', attributes: { min: '2026-11-17', max: '2031-11-16' } }),
  ttdModalError: makeEl('ttdModalError', { classList: makeClassList(['d-none']) }),
  updatePinModal: makeEl('updatePinModal'),
  updatePinForm: makeEl('updatePinForm'),
  pinModalError: makeEl('pinModalError', { classList: makeClassList(['d-none']) }),
  ttdCombinedPinInput: ttdPin.hidden,
  oldPinInput: oldPin.hidden,
  newPinInput: newPin.hidden,
  confirmPinInput: confirmPin.hidden,
};

let readyFn = null;
const pageRoot = makeEl('pageRoot');
pageRoot.setAttribute('data-open-modal', '');

const fakeDoc = {
  addEventListener(ev, fn) { if (ev === 'DOMContentLoaded') readyFn = fn; },
  getElementById(id) { return els[id] || null; },
  querySelector(sel) { return sel === '.master-ttd-page' ? pageRoot : null; },
  querySelectorAll(sel) {
    if (sel === '[data-pin-group]') return [ttdPin.row, oldPin.row, newPin.row, confirmPin.row];
    return [];
  },
};

// Simulate Windows 125% DPI scaling (fractional devicePixelRatio = 1.25)
vm.runInNewContext(source, { document: fakeDoc, window: { devicePixelRatio: 1.25 }, Array, Boolean, String, Math, parseInt });

(async () => {
  await readyFn();

  // 1. Submitting empty canvas should preventDefault and show error
  await ttdPin.boxes[0].dispatch('paste', { clipboardData: { getData: () => '123456' } });
  const emptyCanvasSubmit = await els.updateTtdForm.dispatch('submit');

  // 2. Drawing two strokes on 1.25 DPI scaling must NOT resize/wipe canvas on 2nd stroke
  await canvasEl.dispatch('pointerdown', { button: 0, clientX: 20, clientY: 30, pointerId: 1 });
  await canvasEl.dispatch('pointermove', { clientX: 80, clientY: 50 });
  await canvasEl.dispatch('pointerup', {});
  const resizesAfterStroke1 = canvasResizeCount;
  await canvasEl.dispatch('pointerdown', { button: 0, clientX: 90, clientY: 40, pointerId: 1 });
  await canvasEl.dispatch('pointermove', { clientX: 140, clientY: 70 });
  await canvasEl.dispatch('pointerup', {});
  const resizesAfterStroke2 = canvasResizeCount;

  // Past date before min should block submit client-side without losing drawn canvas
  els.ttdValidUntil.value = '2020-01-01';
  const pastDateSubmit = await els.updateTtdForm.dispatch('submit');
  els.ttdValidUntil.value = '2027-06-01';

  const drawnPlaceholderHidden = els.ttdCanvasPlaceholder.classList.contains('d-none');
  const drawnSubmit = await els.updateTtdForm.dispatch('submit');
  const exportedUri = els.ttdSignatureData.value;

  // 3. Clearing canvas restores placeholder and blocks submit again
  await els.btnClearTtdCanvas.dispatch('click');
  const clearedPlaceholderShown = !els.ttdCanvasPlaceholder.classList.contains('d-none');
  const afterClearSubmit = await els.updateTtdForm.dispatch('submit');

  // 4. Update PIN mismatch blocks submit; valid match allows submit
  await oldPin.boxes[0].dispatch('paste', { clipboardData: { getData: () => '123456' } });
  await newPin.boxes[0].dispatch('paste', { clipboardData: { getData: () => '654321' } });
  await confirmPin.boxes[0].dispatch('paste', { clipboardData: { getData: () => '654320' } });
  const pinMismatchSubmit = await els.updatePinForm.dispatch('submit');

  await confirmPin.boxes[0].dispatch('paste', { clipboardData: { getData: () => '654321' } });
  const pinValidSubmit = await els.updatePinForm.dispatch('submit');

  console.log(JSON.stringify({
    emptyCanvasPrevented: emptyCanvasSubmit.prevented,
    resizesAfterStroke1,
    resizesAfterStroke2,
    pastDatePrevented: pastDateSubmit.prevented,
    drawnPlaceholderHidden,
    drawnSubmitPrevented: drawnSubmit.prevented,
    exportedUri,
    clearedPlaceholderShown,
    afterClearPrevented: afterClearSubmit.prevented,
    pinMismatchPrevented: pinMismatchSubmit.prevented,
    pinValidPrevented: pinValidSubmit.prevented,
  }));
})();
JS;

    file_put_contents($masterHarnessFile, $masterHarnessCode);
    $masterNodeOut = shell_exec(sprintf('node "%s" "%s" 2>&1', $masterHarnessFile, $masterJsFile));
    @unlink($masterJsFile);
    @unlink($masterJsBase);
    @unlink($masterHarnessFile);
    @unlink($masterHarnessBase);

    $masterJsRes = is_string($masterNodeOut) ? json_decode(trim($masterNodeOut), true) : null;
    assertTrue(is_array($masterJsRes), 'Client-side Master TTD & PIN JS executed cleanly in Node runtime');
    if (is_array($masterJsRes)) {
        assertTrue(($masterJsRes['emptyCanvasPrevented'] ?? false) === true, 'Client JS: empty canvas prevents Update TTD submit');
        assertTrue(($masterJsRes['resizesAfterStroke1'] ?? 0) === 1 && ($masterJsRes['resizesAfterStroke2'] ?? 0) === 1, 'Client JS: fractional DPI (1.25) does not resize/wipe canvas on subsequent strokes');
        assertTrue(($masterJsRes['pastDatePrevented'] ?? false) === true, 'Client JS: past valid_until date prevents submit before losing canvas drawing');
        assertTrue(($masterJsRes['drawnPlaceholderHidden'] ?? false) === true, 'Client JS: drawing hides canvas placeholder');
        assertTrue(($masterJsRes['drawnSubmitPrevented'] ?? true) === false, 'Client JS: drawn canvas + valid date + 6-digit PIN allows Update TTD submit');
        assertSameValue('data:image/png;base64,iVBORw0KGgo=', $masterJsRes['exportedUri'] ?? '', 'Client JS: exports canvas PNG data URL to hidden signature_data');
        assertTrue(($masterJsRes['clearedPlaceholderShown'] ?? false) === true && ($masterJsRes['afterClearPrevented'] ?? false) === true, 'Client JS: Bersihkan Canvas resets canvas state and blocks empty submit');
        assertTrue(($masterJsRes['pinMismatchPrevented'] ?? false) === true, 'Client JS: Update PIN blocks mismatched confirm PIN');
        assertTrue(($masterJsRes['pinValidPrevented'] ?? true) === false, 'Client JS: Update PIN allows matching 6-digit new PIN');
    }
}

resetTestDbAndStorage();

echo "\n=== 7. Live HTTP Routing & Auth Guards Check ===\n";
$port = 18089;
$docRoot = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public';
$cmd = sprintf('php -S 127.0.0.1:%d -t "%s"', $port, $docRoot);
$nullDev = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
$descriptors = [
    0 => ['file', $nullDev, 'r'],
    1 => ['file', $nullDev, 'w'],
    2 => ['file', $nullDev, 'w'],
];
$proc = proc_open($cmd, $descriptors, $pipes, dirname(__DIR__));
usleep(600000);

$httpGet = static function (string $url): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT        => 5,
    ]);
    $raw = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    return [
        'status'  => $status,
        'headers' => substr((string) $raw, 0, $headerSize),
        'body'    => substr((string) $raw, $headerSize),
    ];
};

$unauthDocs = $httpGet("http://127.0.0.1:{$port}/dokumen");
assertSameValue(302, $unauthDocs['status'], 'Unauthenticated GET /dokumen returns 302 redirect');
assertTrue(str_contains($unauthDocs['headers'], 'Location: /login'), 'Unauthenticated GET /dokumen redirects to /login');

$unauthDetail = $httpGet("http://127.0.0.1:{$port}/pelacakan/detail?id=DOC-2026-00842");
assertSameValue(302, $unauthDetail['status'], 'Unauthenticated GET /pelacakan/detail returns 302 redirect');

$unauthDownload = $httpGet("http://127.0.0.1:{$port}/dokumen/unduh?id=DOC-2026-00798");
assertSameValue(302, $unauthDownload['status'], 'Unauthenticated GET /dokumen/unduh returns 302 redirect');

$cssResp = $httpGet("http://127.0.0.1:{$port}/assets/css/style.css");
assertSameValue(200, $cssResp['status'], 'Static CSS /assets/css/style.css returns 200');
assertTrue(str_contains($cssResp['body'], '.document-filter-bar'), 'CSS contains .document-filter-bar rules');
assertTrue(str_contains($cssResp['body'], '.submission-grid') && str_contains($cssResp['body'], '.signer-steps-frame'), 'CSS contains updated Meminta Dokumen layout rules');
assertTrue(str_contains($cssResp['body'], '.template-cards-grid') && str_contains($cssResp['body'], '.template-preview-modal-content') && str_contains($cssResp['body'], '.btn-instant-submit') && str_contains($cssResp['body'], '.template-tag-new.is-updated'), 'CSS contains updated Ajukan TTD catalog & modal rules');
assertTrue(
    str_contains($cssResp['body'], '.revision-master-detail-grid')
    && str_contains($cssResp['body'], '.revision-dropzone-figma.is-readonly-dropzone')
    && str_contains($cssResp['body'], '.btn-revision-kirim'),
    'CSS contains updated Catatan Revisi master-detail, readonly dropzone, and Kirim button rules'
);
if (preg_match('/Catatan Revisi Component[\s\S]*?(?=\/\* =+)/', $cssResp['body'], $revCssSectionMatch)) {
    preg_match_all('/font-size:\s*([0-9.]+)px/', $revCssSectionMatch[0], $revFontMatches);
    $revSmallFonts = array_filter($revFontMatches[1] ?? [], static fn(string $sz): bool => (float) $sz < 12.0);
    assertTrue(
        !empty($revFontMatches[1]) && empty($revSmallFonts),
        'All Catatan Revisi CSS font-size rules are >= 12px (DESIGN.md §8 rule 3)'
    );
} else {
    assertTrue(false, 'Located Catatan Revisi CSS section in style.css');
}

assertTrue(
    str_contains($cssResp['body'], '.btn-bulk-sign-header')
    && str_contains($cssResp['body'], '.signing-workspace-grid')
    && str_contains($cssResp['body'], '.pin-digit-box.is-pin-complete'),
    'CSS contains Antrean Dokumen, Bulk Sign, and Pengesahan PDF rules'
);
if (preg_match('/Antrean Dokumen, Bulk Sign & Pengesahan PDF[\s\S]*$/', $cssResp['body'], $dosenCssSectionMatch)) {
    preg_match_all('/font-size:\s*([0-9.]+)px/', $dosenCssSectionMatch[0], $dosenFontMatches);
    $dosenSmallFonts = array_filter($dosenFontMatches[1] ?? [], static fn(string $sz): bool => (float) $sz < 12.0);
    assertTrue(
        !empty($dosenFontMatches[1]) && empty($dosenSmallFonts),
        'All Antrean & Pengesahan PDF CSS font-size rules are >= 12px (DESIGN.md §8 rule 3)'
    );
} else {
    assertTrue(false, 'Located Antrean Dokumen, Bulk Sign & Pengesahan PDF CSS section in style.css');
}

$svgResp = $httpGet("http://127.0.0.1:{$port}/assets/images/icon_dokumenkosong.svg");
assertSameValue(200, $svgResp['status'], 'Static SVG /assets/images/icon_dokumenkosong.svg returns 200');
foreach (array_merge(['icon_upload_dokumen.svg', 'icon_chevron_down.svg', 'icon_plus_signer.svg', 'icon_send_outline.svg', 'signature_default_preview.svg'], $ajukanSvgs, array_keys($revisiSvgs), array_keys($dosenSignSvgs)) as $svgAsset) {
    $assetResp = $httpGet("http://127.0.0.1:{$port}/assets/images/{$svgAsset}");
    assertSameValue(200, $assetResp['status'], "Static SVG /assets/images/{$svgAsset} returns 200");
}

assertTrue(
    str_contains($cssResp['body'], '.master-ttd-cards-grid')
    && str_contains($cssResp['body'], '.master-ttd-canvas-wrap')
    && str_contains($cssResp['body'], '.master-ttd-cert-badge.is-active'),
    'CSS contains Master TTD & PIN cards and modal rules'
);

$unauthMasterTtd = $httpGet("http://127.0.0.1:{$port}/master-ttd");
assertSameValue(302, $unauthMasterTtd['status'], 'Unauthenticated GET /master-ttd returns 302 redirect');
assertTrue(str_contains($unauthMasterTtd['headers'], 'Location: /login'), 'Unauthenticated GET /master-ttd redirects to /login');

$unauthMasterTtdPin = $httpGet("http://127.0.0.1:{$port}/master-ttd-pin");
assertSameValue(302, $unauthMasterTtdPin['status'], 'Unauthenticated GET /master-ttd-pin returns 302 redirect');

$unauthMasterTtdPost = $httpGet("http://127.0.0.1:{$port}/master-ttd/ttd");
assertSameValue(302, $unauthMasterTtdPost['status'], 'Unauthenticated GET /master-ttd/ttd returns 302 redirect');

$unauthMasterPinPost = $httpGet("http://127.0.0.1:{$port}/master-ttd/pin");
assertSameValue(302, $unauthMasterPinPost['status'], 'Unauthenticated GET /master-ttd/pin returns 302 redirect');

$unauthPengesahan = $httpGet("http://127.0.0.1:{$port}/pengesahan");
assertSameValue(302, $unauthPengesahan['status'], 'Unauthenticated GET /pengesahan returns 302 redirect');
assertTrue(str_contains($unauthPengesahan['headers'], 'Location: /login'), 'Unauthenticated GET /pengesahan redirects to /login');

$unauthPengesahanDetail = $httpGet("http://127.0.0.1:{$port}/pengesahan/detail?id=DOC-2026-00842");
assertSameValue(302, $unauthPengesahanDetail['status'], 'Unauthenticated GET /pengesahan/detail returns 302 redirect');

$unauthPengesahanSign = $httpGet("http://127.0.0.1:{$port}/pengesahan/sign");
assertSameValue(302, $unauthPengesahanSign['status'], 'Unauthenticated GET /pengesahan/sign returns 302 redirect');

$unauthPengesahanBulk = $httpGet("http://127.0.0.1:{$port}/pengesahan/bulk");
assertSameValue(302, $unauthPengesahanBulk['status'], 'Unauthenticated GET /pengesahan/bulk returns 302 redirect');

$unauthPengesahanRevisi = $httpGet("http://127.0.0.1:{$port}/pengesahan/revisi");
assertSameValue(302, $unauthPengesahanRevisi['status'], 'Unauthenticated GET /pengesahan/revisi returns 302 redirect');

$unauthMinta = $httpGet("http://127.0.0.1:{$port}/minta");
assertSameValue(302, $unauthMinta['status'], 'Unauthenticated GET /minta returns 302 redirect');

$unauthAjukan = $httpGet("http://127.0.0.1:{$port}/ajukan");
assertSameValue(302, $unauthAjukan['status'], 'Unauthenticated GET /ajukan returns 302 redirect');

$unauthAjukanUnduh = $httpGet("http://127.0.0.1:{$port}/ajukan/unduh?template=surat-pengantar-magang");
assertSameValue(302, $unauthAjukanUnduh['status'], 'Unauthenticated GET /ajukan/unduh returns 302 redirect');

$unauthRevisi = $httpGet("http://127.0.0.1:{$port}/revisi");
assertSameValue(302, $unauthRevisi['status'], 'Unauthenticated GET /revisi returns 302 redirect');
assertTrue(str_contains($unauthRevisi['headers'], 'Location: /login'), 'Unauthenticated GET /revisi redirects to /login');

$unauthCatatanRevisi = $httpGet("http://127.0.0.1:{$port}/catatan-revisi");
assertSameValue(302, $unauthCatatanRevisi['status'], 'Unauthenticated GET /catatan-revisi returns 302 redirect');
assertTrue(str_contains($unauthCatatanRevisi['headers'], 'Location: /login'), 'Unauthenticated GET /catatan-revisi redirects to /login');

echo "\n=== 8. Authenticated End-to-End HTTP Flow (Clean Start -> PostgreSQL Multi-Role Cross-Account Lifecycle) ===\n";
$cookieFile = tempnam(sys_get_temp_dir(), 'tandaku_cookie_');
$kahimCookieFile = null;
$dosenCookieFile = null;
$adminCookieFile = null;

try {

$makeHttpClient = static function (string $jar): \Closure {
    return static function (string $url, ?array $postData = null, bool $multipart = false) use ($jar): array {
        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_COOKIEJAR      => $jar,
            CURLOPT_COOKIEFILE     => $jar,
        ];
        if ($postData !== null) {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = $multipart ? $postData : http_build_query($postData);
        }
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        return [
            'status'  => $status,
            'headers' => substr((string) $raw, 0, $headerSize),
            'body'    => substr((string) $raw, $headerSize),
        ];
    };
};

$httpWithCookie = $makeHttpClient($cookieFile);
$httpPostMultipart = static function (string $url, array $fields) use ($httpWithCookie): array {
    return $httpWithCookie($url, $fields, true);
};

$loginPage = $httpWithCookie("http://127.0.0.1:{$port}/login");
preg_match('/name="_csrf_token"\s+value="([^"]+)"/', $loginPage['body'], $csrfMatch);
$csrf = $csrfMatch[1] ?? '';
assertTrue($csrf !== '', 'Extracted CSRF token from /login');

$loginResp = $httpWithCookie("http://127.0.0.1:{$port}/login", [
    '_csrf_token'          => $csrf,
    'email'                => 'mahasiswa@stu.pnj.ac.id',
    'password'             => 'password123',
    'g-recaptcha-response' => 'test-recaptcha-token',
]);

if (str_contains($loginResp['headers'], 'Location: /dashboard')) {
    echo "[INFO] Authenticated via Google test reCAPTCHA key over HTTP.\n";

    // Clean initial state checks for Mahasiswa (0 docs, 0 revisions, 0 TTD)
    $dashResp = $httpWithCookie("http://127.0.0.1:{$port}/dashboard");
    assertSameValue(200, $dashResp['status'], 'HTTP GET /dashboard returns 200');
    assertTrue(
        str_contains($dashResp['body'], 'Semua Pengajuan') && str_contains($dashResp['body'], '0 Berkas'),
        'Dashboard initially displays clean 0 Berkas state'
    );

    $docZeroInitResp = $httpWithCookie("http://127.0.0.1:{$port}/dokumen");
    assertSameValue(200, $docZeroInitResp['status'], 'HTTP GET /dokumen returns 200 on empty DB');
    assertTrue(
        str_contains($docZeroInitResp['body'], 'icon_dokumenkosong.svg')
        && str_contains($docZeroInitResp['body'], 'Belum Ada File')
        && str_contains($docZeroInitResp['body'], 'Menampilkan 0 dari 0 data')
        && !str_contains($docZeroInitResp['body'], 'class="pagination-controls"'),
        'Clean initial /dokumen shows Belum Ada File and 0 dari 0 data'
    );

    $studentMasterInit = $httpWithCookie("http://127.0.0.1:{$port}/master-ttd");
    assertSameValue(200, $studentMasterInit['status'], 'Mahasiswa GET /master-ttd returns 200');
    assertTrue(
        str_contains($studentMasterInit['body'], 'Master TTD &amp; PIN')
        && str_contains($studentMasterInit['body'], 'Dewi Lestari')
        && str_contains($studentMasterInit['body'], 'Belum ada TTD tersimpan'),
        'Mahasiswa /master-ttd initially displays empty TTD placeholder without dummy SVG'
    );

    // Ajukan TTD catalog & instant submission checks
    $storageUploadsDir = dirname(__DIR__) . '/storage/uploads';
    $preTestUploads = is_dir($storageUploadsDir) ? (glob($storageUploadsDir . '/*.pdf') ?: []) : [];

    $ajukanPage = $httpWithCookie("http://127.0.0.1:{$port}/ajukan");
    assertSameValue(200, $ajukanPage['status'], 'Authenticated GET /ajukan returns 200');
    assertTrue(str_contains($ajukanPage['body'], '6 dari 6 template'), 'GET /ajukan shows 6 dari 6 template');
    assertTrue(str_contains($ajukanPage['body'], '<form action="/ajukan" method="get" class="topbar-search-wrapper'), 'Topbar search form targets /ajukan on /ajukan page');
    assertTrue(str_contains($ajukanPage['body'], 'Semua Dokumen Terdaftar') && str_contains($ajukanPage['body'], 'Lihat Detail') && str_contains($ajukanPage['body'], 'Unduh'), 'Live /ajukan renders catalog card elements');
    assertTrue(str_contains($ajukanPage['body'], 'Pratinjau Dokumen Pengajuan') && str_contains($ajukanPage['body'], 'Data Terisi Otomatis') && str_contains($ajukanPage['body'], 'Langsung Ajukan Dokumen'), 'Live /ajukan renders preview modal elements');
    assertTrue(!str_contains($ajukanPage['body'], 'Aldodos') && !str_contains($ajukanPage['body'], 'Lorem ipsum'), 'Live /ajukan contains no Aldodos/Lorem ipsum placeholders');

    $ajukanKeywordSearch = $httpWithCookie("http://127.0.0.1:{$port}/ajukan?q=Magang");
    assertSameValue(200, $ajukanKeywordSearch['status'], 'GET /ajukan?q=Magang returns 200');
    assertTrue(str_contains($ajukanKeywordSearch['body'], '2 dari 6 template') && str_contains($ajukanKeywordSearch['body'], 'Pencarian: &ldquo;Magang&rdquo;'), 'GET /ajukan?q=Magang filters to 2 templates with search chip');

    $ajukanStatusFilter = $httpWithCookie("http://127.0.0.1:{$port}/ajukan?status=Baru+Diperbarui");
    assertSameValue(200, $ajukanStatusFilter['status'], 'GET /ajukan?status=Baru+Diperbarui returns 200');
    assertTrue(str_contains($ajukanStatusFilter['body'], '2 dari 6 template'), 'Status filter Baru Diperbarui shows 2 dari 6 template');

    $ajukanCatFilter = $httpWithCookie("http://127.0.0.1:{$port}/ajukan?category=Magang");
    assertTrue(str_contains($ajukanCatFilter['body'], '2 dari 6 template'), 'Category filter Magang shows 2 dari 6 template');

    $ajukanDateFilter = $httpWithCookie("http://127.0.0.1:{$port}/ajukan?date_from=2026-10-01&date_to=2026-10-31");
    assertTrue(str_contains($ajukanDateFilter['body'], '2 dari 6 template'), 'Date range filter 2026-10-01..2026-10-31 shows 2 dari 6 template');

    $ajukanArraySafe = $httpWithCookie("http://127.0.0.1:{$port}/ajukan?status[]=bad&category[]=bad&date_from=invalid&q[]=bad");
    assertSameValue(200, $ajukanArraySafe['status'], 'GET /ajukan with array/invalid query params returns 200');
    assertTrue(!str_contains($ajukanArraySafe['body'], 'Warning:') && !str_contains($ajukanArraySafe['body'], 'Array to string'), 'GET /ajukan with array params leaks no PHP warnings');

    $ajukanEmptySearch = $httpWithCookie("http://127.0.0.1:{$port}/ajukan?q=TIDAK_ADA_TEMPLATE_XYZ");
    assertTrue(str_contains($ajukanEmptySearch['body'], '0 dari 6 template') && str_contains($ajukanEmptySearch['body'], 'Belum Ada File') && str_contains($ajukanEmptySearch['body'], 'Reset Filter'), 'GET /ajukan unmatched search renders empty state');

    $tplDownloadValid = $httpWithCookie("http://127.0.0.1:{$port}/ajukan/unduh?template=surat-pengantar-magang");
    assertSameValue(200, $tplDownloadValid['status'], 'GET /ajukan/unduh for valid template returns 200');
    assertTrue(str_starts_with($tplDownloadValid['body'], '%PDF-1.4'), 'Downloaded template PDF starts with %PDF-1.4');
    assertTrue(str_contains($tplDownloadValid['body'], 'Dewi Lestari'), 'Downloaded template PDF contains auto-filled student name');

    $tplDownloadInvalid = $httpWithCookie("http://127.0.0.1:{$port}/ajukan/unduh?template=../../etc/passwd");
    assertSameValue(302, $tplDownloadInvalid['status'], 'GET /ajukan/unduh with invalid/traversal slug redirects 302');
    assertTrue(str_contains($tplDownloadInvalid['headers'], 'Location: /ajukan'), 'GET /ajukan/unduh invalid slug redirects to /ajukan');

    preg_match('/name="_csrf_token"\s+value="([^"]+)"/', $ajukanPage['body'], $ajukanCsrfMatch);
    $ajukanCsrf = $ajukanCsrfMatch[1] ?? '';
    $badInstantResp = $httpWithCookie("http://127.0.0.1:{$port}/ajukan/instant", [
        '_csrf_token'    => $ajukanCsrf,
        'template_title' => '<script>Arbitrary Tampered Title</script>',
    ]);
    assertSameValue(302, $badInstantResp['status'], 'POST /ajukan/instant with unknown template redirects 302');
    assertTrue(str_contains($badInstantResp['headers'], 'Location: /ajukan'), 'POST /ajukan/instant rejects unknown template back to /ajukan');

    $badInstantSlugFallback = $httpWithCookie("http://127.0.0.1:{$port}/ajukan/instant", [
        '_csrf_token'    => $ajukanCsrf,
        'template_slug'  => 'tampered-slug',
        'template_title' => 'Surat Pengantar Magang',
    ]);
    assertTrue(str_contains($badInstantSlugFallback['headers'], 'Location: /ajukan'), 'POST /ajukan/instant rejects invalid slug even when valid title is supplied');

    $badInstantMismatch = $httpWithCookie("http://127.0.0.1:{$port}/ajukan/instant", [
        '_csrf_token'    => $ajukanCsrf,
        'template_slug'  => 'surat-pengantar-magang',
        'template_title' => 'Surat Rekomendasi Lomba',
    ]);
    assertTrue(str_contains($badInstantMismatch['headers'], 'Location: /ajukan'), 'POST /ajukan/instant rejects mismatched slug and title');

    $badInstantCsrfResp = $httpWithCookie("http://127.0.0.1:{$port}/ajukan/instant", [
        '_csrf_token'    => 'invalid-csrf-token',
        'template_title' => 'Surat Pengantar Magang',
    ]);
    assertTrue(str_contains($badInstantCsrfResp['headers'], 'Location: /ajukan'), 'POST /ajukan/instant with invalid CSRF redirects back to /ajukan');

    // Submit instant doc #1: Surat Pengantar Magang
    $submitResp = $httpWithCookie("http://127.0.0.1:{$port}/ajukan/instant", [
        '_csrf_token'    => $ajukanCsrf,
        'template_title' => 'Surat Pengantar Magang',
    ]);
    assertSameValue(302, $submitResp['status'], 'HTTP POST /ajukan/instant redirects 302');
    assertTrue(str_contains($submitResp['headers'], 'Location: /dokumen'), 'HTTP POST /ajukan/instant valid template redirects to /dokumen');
    $afterSubmitDocs = $httpWithCookie("http://127.0.0.1:{$port}/dokumen");
    assertTrue(str_contains($afterSubmitDocs['body'], 'Menampilkan 1-1 dari 1 data'), 'Submitting increases Dewi PostgreSQL doc count to 1');

    $instantMagangId = '';
    if (preg_match('/href="(\/pelacakan\/detail\?id=(DOC-2026-\d+))"[^>]*>\s*Surat Pengantar Magang/', $afterSubmitDocs['body'], $instantDocMatch)) {
        $instantMagangId = $instantDocMatch[2];
        $instantDlResp = $httpWithCookie("http://127.0.0.1:{$port}/dokumen/unduh?id=" . rawurlencode($instantMagangId));
        assertSameValue(200, $instantDlResp['status'], 'Downloading instant-submitted doc via /dokumen/unduh returns 200');
        assertTrue(str_starts_with($instantDlResp['body'], '%PDF-1.4') && str_contains($instantDlResp['body'], '0842/PL3.18/TIK/AK/2026') && str_contains($instantDlResp['body'], 'Dewi Lestari'), 'Instant-submitted doc download returns actual auto-filled template PDF, not generic receipt');
    } else {
        assertTrue(false, 'Could not locate newly submitted Surat Pengantar Magang in /dokumen');
    }

    // Submit instant doc #2 via template_slug: Surat Rekomendasi Lomba
    $submitBySlugResp = $httpWithCookie("http://127.0.0.1:{$port}/ajukan/instant", [
        '_csrf_token'   => $ajukanCsrf,
        'template_slug' => 'surat-rekomendasi-lomba',
    ]);
    assertTrue(str_contains($submitBySlugResp['headers'], 'Location: /dokumen'), 'HTTP POST /ajukan/instant via template_slug redirects to /dokumen');
    $afterSlugDocs = $httpWithCookie("http://127.0.0.1:{$port}/dokumen");
    assertTrue(str_contains($afterSlugDocs['body'], 'Menampilkan 1-2 dari 2 data'), 'Submitting via template_slug increases Dewi PostgreSQL doc count to 2');
    preg_match('/href="\/pelacakan\/detail\?id=(DOC-2026-\d+)"[^>]*>\s*Surat Rekomendasi Lomba/', $afterSlugDocs['body'], $lombaMatch);
    $instantLombaId = $lombaMatch[1] ?? '';

    // Submit instant doc #3 for Tolak / Minta Revisi test: Surat Izin Penelitian
    $httpWithCookie("http://127.0.0.1:{$port}/ajukan/instant", [
        '_csrf_token'   => $ajukanCsrf,
        'template_slug' => 'surat-izin-penelitian',
    ]);
    $afterIzinDocs = $httpWithCookie("http://127.0.0.1:{$port}/dokumen");
    preg_match('/href="\/pelacakan\/detail\?id=(DOC-2026-\d+)"[^>]*>\s*Surat Izin Penelitian/', $afterIzinDocs['body'], $izinMatch);
    $rejectTargetDocId = $izinMatch[1] ?? '';
    assertTrue($rejectTargetDocId !== '', 'Instant Surat Izin Penelitian persisted in PostgreSQL');

    // Array query param safety over live HTTP (no PHP Warning leaked)
    $arrHttp = $httpWithCookie("http://127.0.0.1:{$port}/dokumen?q[]=x&status[]=y&category[]=z");
    assertSameValue(200, $arrHttp['status'], 'HTTP GET /dokumen with array params returns 200');
    assertTrue(!str_contains($arrHttp['body'], 'Warning:') && !str_contains($arrHttp['body'], 'Array to string'), 'HTTP array query params leak no PHP warnings');

    $mintaPage = $httpWithCookie("http://127.0.0.1:{$port}/minta");
    assertSameValue(200, $mintaPage['status'], 'Authenticated GET /minta returns 200');
    assertTrue(str_contains($mintaPage['body'], 'MEMINTA DOKUMEN'), 'Live /minta renders MEMINTA DOKUMEN');
    assertTrue(str_contains($mintaPage['body'], 'Dewi Lestari | Jurusan Teknik Informatika &amp; Komputer PNJ'), 'Live /minta renders logged-in student subtitle');
    assertTrue(!str_contains($mintaPage['body'], 'Aldodos'), 'Live /minta contains no Aldodos placeholder');
    assertTrue(str_contains($mintaPage['body'], 'Maksimal 2 MB') || str_contains($mintaPage['body'], 'Maksimal 2.5 MB'), 'Live /minta displays accurate effective upload limit label');
    preg_match('/name="_csrf_token"\s+value="([^"]+)"/', $mintaPage['body'], $mintaCsrfMatch);
    $mintaCsrf = $mintaCsrfMatch[1] ?? '';

    // Validations on POST /ajukan (/minta)
    $badSignersResp = $httpWithCookie("http://127.0.0.1:{$port}/ajukan", [
        '_csrf_token' => $mintaCsrf,
        'title'       => 'Uji Signers String',
        'signers'     => '1',
    ]);
    assertSameValue(302, $badSignersResp['status'], 'POST /ajukan with non-array signers redirects cleanly instead of crashing');
    assertTrue(!str_contains($badSignersResp['body'], 'Fatal error') && !str_contains($badSignersResp['body'], 'TypeError'), 'No TypeError on non-array signers');

    $dupSignerResp = $httpWithCookie("http://127.0.0.1:{$port}/ajukan", [
        '_csrf_token' => $mintaCsrf,
        'title'       => 'Uji Duplikat Penandatangan',
        'signers'     => ['1', '1'],
    ]);
    assertTrue(str_contains($dupSignerResp['headers'], 'Location: /minta'), 'POST /ajukan with duplicate signers rejects back to /minta');
    $reloadedMintaAfterDup = $httpWithCookie("http://127.0.0.1:{$port}/minta");
    assertTrue(str_contains($reloadedMintaAfterDup['body'], 'value="Uji Duplikat Penandatangan"'), 'Validation failure preserves entered title across redirect');
    assertTrue(
        str_contains($reloadedMintaAfterDup['body'], 'id="signerSelect1"')
        && str_contains($reloadedMintaAfterDup['body'], 'id="signerSelect2"'),
        'Duplicate signer failure preserves both step rows (signerSelect1 & signerSelect2)'
    );

    $partialEmptyPdf = tempnam(sys_get_temp_dir(), 'partempty_');
    file_put_contents($partialEmptyPdf, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n");
    $partialEmptyResp = $httpPostMultipart("http://127.0.0.1:{$port}/ajukan", [
        '_csrf_token'   => $mintaCsrf,
        'title'         => 'Uji Slot Penandatangan Kosong',
        'signers[0]'    => '1',
        'signers[1]'    => '',
        'signers[2]'    => '3',
        'document_file' => new CURLFile($partialEmptyPdf, 'application/pdf', 'partial.pdf'),
    ]);
    assertTrue(str_contains($partialEmptyResp['headers'], 'Location: /minta'), 'POST /ajukan with partial empty signer slot rejects back to /minta');
    $reloadedAfterPartial = $httpWithCookie("http://127.0.0.1:{$port}/minta");
    assertTrue(
        str_contains($reloadedAfterPartial['body'], 'id="signerSelect1"')
        && str_contains($reloadedAfterPartial['body'], 'id="signerSelect2"')
        && str_contains($reloadedAfterPartial['body'], 'id="signerSelect3"'),
        'Partial empty signer failure preserves all 3 step slots'
    );
    @unlink($partialEmptyPdf);

    $tooManySignersResp = $httpWithCookie("http://127.0.0.1:{$port}/ajukan", [
        '_csrf_token' => $mintaCsrf,
        'title'       => 'Uji 5 Penandatangan',
        'signers'     => ['1', '2', '3', '4', '5'],
    ]);
    assertTrue(str_contains($tooManySignersResp['headers'], 'Location: /minta'), 'POST /ajukan with 5 signers rejects back to /minta');

    $noFileResp = $httpWithCookie("http://127.0.0.1:{$port}/ajukan", [
        '_csrf_token' => $mintaCsrf,
        'title'       => 'Uji Tanpa File',
        'signers'     => ['1', '3', '4'],
    ]);
    assertTrue(str_contains($noFileResp['headers'], 'Location: /minta'), 'POST /ajukan without PDF redirects back to /minta (rejected)');
    $reloadedMinta3Steps = $httpWithCookie("http://127.0.0.1:{$port}/minta");
    assertTrue(
        str_contains($reloadedMinta3Steps['body'], 'id="signerSelect1"')
        && str_contains($reloadedMinta3Steps['body'], 'id="signerSelect2"')
        && str_contains($reloadedMinta3Steps['body'], 'id="signerSelect3"'),
        'Validation failure preserves all 3 selected signer select controls'
    );

    $spoofFile = tempnam(sys_get_temp_dir(), 'spoof_');
    file_put_contents($spoofFile, '<html><script>alert(1)</script></html>');
    $spoofResp = $httpPostMultipart("http://127.0.0.1:{$port}/ajukan", [
        '_csrf_token'   => $mintaCsrf,
        'title'         => 'Uji Spoofed PDF',
        'signers[0]'    => '1',
        'document_file' => new CURLFile($spoofFile, 'application/pdf', 'evil.pdf'),
    ]);
    assertTrue(str_contains($spoofResp['headers'], 'Location: /minta'), 'POST /ajukan with spoofed .pdf rejects back to /minta');
    @unlink($spoofFile);

    $big22File = tempnam(sys_get_temp_dir(), 'big22pdf_');
    file_put_contents($big22File, "%PDF-1.4\n" . str_repeat('A', 2300000));
    $big22Resp = $httpPostMultipart("http://127.0.0.1:{$port}/ajukan", [
        '_csrf_token'   => $mintaCsrf,
        'title'         => 'Uji PDF 2.2MB',
        'signers[0]'    => '1',
        'document_file' => new CURLFile($big22File, 'application/pdf', 'mid_large.pdf'),
    ]);
    $reloadedAfter22 = $httpWithCookie("http://127.0.0.1:{$port}/minta");
    $iniUploadMax = ini_get('upload_max_filesize');
    if (strtoupper((string) $iniUploadMax) === '2M') {
        assertTrue(str_contains($big22Resp['headers'], 'Location: /minta'), '2.2 MB PDF rejects back to /minta when upload_max_filesize=2M');
        assertTrue(str_contains($reloadedAfter22['body'], 'tidak boleh melebihi 2 MB'), 'Error message matches effective 2 MB upload limit');
    } else {
        assertTrue(str_contains($big22Resp['headers'], 'Location: /dokumen'), '2.2 MB PDF succeeds when PHP upload limit >= 2.5 MB');
    }
    @unlink($big22File);

    $bigFile = tempnam(sys_get_temp_dir(), 'bigpdf_');
    file_put_contents($bigFile, "%PDF-1.4\n" . str_repeat('A', 2700000));
    $bigResp = $httpPostMultipart("http://127.0.0.1:{$port}/ajukan", [
        '_csrf_token'   => $mintaCsrf,
        'title'         => 'Uji PDF Terlalu Besar',
        'signers[0]'    => '1',
        'document_file' => new CURLFile($bigFile, 'application/pdf', 'large.pdf'),
    ]);
    assertTrue(str_contains($bigResp['headers'], 'Location: /minta'), 'POST /ajukan with oversized (>2.5MB) PDF rejects back to /minta');
    @unlink($bigFile);

    // Valid PDF upload #4 (Multi-stage: Stage 1 = Dosen ['1'], Stage 2 = Kahim ['5']) -> 3 tracking steps!
    $validPdf = tempnam(sys_get_temp_dir(), 'validpdf_');
    $validPdfBytes = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R /TandakuMarker (UNIQUE-UPLOAD-CHECK) >>\nendobj\n"
        . "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n"
        . "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>\nendobj\n"
        . "4 0 obj\n<< /Length 44 >>\nstream\nBT\n/F1 11 Tf\n1 0 0 1 50 770 Tm (DOKUMEN MULTI TAHAP) Tj\nET\nendstream\nendobj\n"
        . "5 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n"
        . "xref\n0 6\n0000000000 65535 f \n0000000009 00000 n \n0000000095 00000 n \n0000000152 00000 n \n0000000278 00000 n \n0000000373 00000 n \n"
        . "trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n443\n%%EOF\n";
    file_put_contents($validPdf, $validPdfBytes);
    $validUploadResp = $httpPostMultipart("http://127.0.0.1:{$port}/ajukan", [
        '_csrf_token'   => $mintaCsrf,
        'title'         => 'Dokumen Uji Upload Valid',
        'signers[0]'    => '1',
        'signers[1]'    => '5',
        'document_file' => new CURLFile($validPdf, 'application/pdf', 'valid_upload.pdf'),
    ]);
    assertTrue(str_contains($validUploadResp['headers'], 'Location: /dokumen'), 'POST /ajukan multi-stage PDF redirects to /dokumen');

    // Valid PDF upload #5 (Single-stage: Dosen ['1'] only, for 1-click sign + finalization test)
    $singleStageResp = $httpPostMultipart("http://127.0.0.1:{$port}/ajukan", [
        '_csrf_token'   => $mintaCsrf,
        'title'         => 'Surat Pengantar Riset Satu Tahap',
        'signers[0]'    => '1',
        'document_file' => new CURLFile($validPdf, 'application/pdf', 'single_stage.pdf'),
    ]);
    assertTrue(str_contains($singleStageResp['headers'], 'Location: /dokumen'), 'POST /ajukan single-stage PDF redirects to /dokumen');
    @unlink($validPdf);

    $afterUploadDocs = $httpWithCookie("http://127.0.0.1:{$port}/dokumen");
    assertTrue(str_contains($afterUploadDocs['body'], 'Dokumen Uji Upload Valid') && str_contains($afterUploadDocs['body'], 'Surat Pengantar Riset Satu Tahap'), 'Both uploaded documents appear on /dokumen');

    $multiStageDocId = '';
    if (preg_match('/href="(\/pelacakan\/detail\?id=(DOC-2026-\d+))"[^>]*>\s*Dokumen Uji Upload Valid/', $afterUploadDocs['body'], $newDocMatch)) {
        $multiStageDocId = $newDocMatch[2];
        $newDocDetailResp = $httpWithCookie("http://127.0.0.1:{$port}" . $newDocMatch[1]);
        assertTrue(str_contains($newDocDetailResp['body'], '--step-count: 3;'), 'Submitted doc with 2 signers creates 3 tracking steps (Diajukan + 2)');
        assertTrue(str_contains($newDocDetailResp['body'], 'Ketua Himpunan'), 'Tracking shows stage 2 Ketua Himpunan');
        $newDocDlResp = $httpWithCookie("http://127.0.0.1:{$port}/dokumen/unduh?id=" . rawurlencode($multiStageDocId));
        assertSameValue(200, $newDocDlResp['status'], 'Downloading newly uploaded document returns 200');
        assertSameValue($validPdfBytes, $newDocDlResp['body'], 'Download returns exact stored PDF bytes from outside webroot');

        $arrTrackHttp = $httpWithCookie("http://127.0.0.1:{$port}/pelacakan/detail?id[]=" . rawurlencode($multiStageDocId));
        assertSameValue(200, $arrTrackHttp['status'], 'HTTP GET /pelacakan/detail with array id[] falls back safely');
        assertTrue(!str_contains($arrTrackHttp['body'], 'Warning:') && !str_contains($arrTrackHttp['body'], 'Array to string'), 'HTTP tracking array id[] leaks no PHP warnings');
    } else {
        assertTrue(false, 'Could not locate link for newly submitted Dokumen Uji Upload Valid');
    }

    preg_match('/href="\/pelacakan\/detail\?id=(DOC-2026-\d+)"[^>]*>\s*Surat Pengantar Riset Satu Tahap/', $afterUploadDocs['body'], $singleMatch);
    $singleStageDocId = $singleMatch[1] ?? '';
    assertTrue($singleStageDocId !== '', 'Single-stage document persisted in PostgreSQL');

    // Student blocked from /pengesahan*
    $studentGetPengesahan = $httpWithCookie("http://127.0.0.1:{$port}/pengesahan");
    assertSameValue(302, $studentGetPengesahan['status'], 'Mahasiswa GET /pengesahan is blocked (302)');
    assertTrue(str_contains($studentGetPengesahan['headers'], 'Location: /dokumen'), 'Mahasiswa GET /pengesahan redirects to /dokumen');

    $studentPostSign = $httpWithCookie("http://127.0.0.1:{$port}/pengesahan/sign", [
        '_csrf_token' => $mintaCsrf,
        'doc_id'      => $singleStageDocId,
        'pin'         => '123456',
    ]);
    assertTrue(str_contains($studentPostSign['headers'], 'Location: /dokumen'), 'Mahasiswa POST /pengesahan/sign is blocked and redirects to /dokumen');

    // 6. Catatan Revisi (/revisi & /catatan-revisi) Live HTTP End-to-End Tests (Section 34:1340 Frames 1 & 2)
    $catatanRevisiAliasPage = $httpWithCookie("http://127.0.0.1:{$port}/catatan-revisi");
    assertSameValue(200, $catatanRevisiAliasPage['status'], 'Authenticated GET /catatan-revisi alias returns 200');
    assertTrue(str_contains($catatanRevisiAliasPage['body'], 'Catatan Revisi'), 'Live /catatan-revisi renders Catatan Revisi heading');

    $revisiPage = $httpWithCookie("http://127.0.0.1:{$port}/revisi");
    assertSameValue(200, $revisiPage['status'], 'Authenticated GET /revisi returns 200');
    assertTrue(str_contains($revisiPage['body'], 'Catatan Revisi'), 'Live /revisi renders Catatan Revisi heading');
    assertTrue(str_contains($revisiPage['body'], 'Dewi Lestari | Jurusan Teknik Informatika &amp; Komputer PNJ'), 'Live /revisi renders logged-in student subtitle');
    assertTrue(!str_contains($revisiPage['body'], 'Aldodos') && !str_contains($revisiPage['body'], 'Lorem ipsum') && !str_contains($revisiPage['body'], 'Laporan ikan.pdf'), 'Live /revisi contains zero Figma placeholders');
    assertTrue(str_contains($revisiPage['body'], '<form action="/revisi" method="get" class="topbar-search-wrapper'), 'Topbar search form targets /revisi on /revisi page');
    assertTrue(
        str_contains($revisiPage['body'], 'Semua(4)')
        && str_contains($revisiPage['body'], 'Perlu revisi(3)')
        && str_contains($revisiPage['body'], 'Selesai(1)'),
        'Live /revisi renders Semua(4), Perlu revisi(3), Selesai(1)'
    );
    assertTrue(
        !str_contains($revisiPage['body'], 'class="revision-submit-row d-none"'),
        'Default GET /revisi selects first perlu_revisi card (Frame 2) with visible Kirim button'
    );

    // Frame 1 (34:1434) via ?rev=REV-8802 or ?status=selesai
    $revisiCompletedPage = $httpWithCookie("http://127.0.0.1:{$port}/revisi?rev=REV-8802");
    assertSameValue(200, $revisiCompletedPage['status'], 'GET /revisi?rev=REV-8802 returns 200');
    assertTrue(
        str_contains($revisiCompletedPage['body'], 'Detail revisi: Lembar Persetujuan Sidang Tugas Akhir')
        && str_contains($revisiCompletedPage['body'], 'class="revision-dropzone-figma is-readonly-dropzone"')
        && str_contains($revisiCompletedPage['body'], 'class="revision-submit-row d-none"'),
        'GET /revisi?rev=REV-8802 renders Frame 1 (SUDAH REVISI) state with readonly dropzone and hidden Kirim button'
    );

    // Dynamic PERLU REVISI document resolution via ?id=DOC-2026-00743 and via ?q=DOC-2026-00743 / ?q=REV-8738
    $revisiDynamicPage = $httpWithCookie("http://127.0.0.1:{$port}/revisi?id=DOC-2026-00743");
    assertSameValue(200, $revisiDynamicPage['status'], 'GET /revisi?id=DOC-2026-00743 returns 200');
    assertTrue(str_contains($revisiDynamicPage['body'], 'REV-8738'), 'GET /revisi?id=DOC-2026-00743 resolves dynamic revision REV-8738');

    $revisiDynamicSearchPage = $httpWithCookie("http://127.0.0.1:{$port}/revisi?q=REV-8738");
    assertSameValue(200, $revisiDynamicSearchPage['status'], 'GET /revisi?q=REV-8738 returns 200');
    assertTrue(
        str_contains($revisiDynamicSearchPage['body'], 'Semua(1)')
        && str_contains($revisiDynamicSearchPage['body'], 'Surat Izin Penelitian Tugas Akhir'),
        'Topbar search GET /revisi?q=REV-8738 resolves dynamic catalog revision'
    );

    // Search filter on /revisi
    $revisiSearchPage = $httpWithCookie("http://127.0.0.1:{$port}/revisi?q=MBKM");
    assertSameValue(200, $revisiSearchPage['status'], 'GET /revisi?q=MBKM returns 200');
    assertTrue(
        str_contains($revisiSearchPage['body'], 'Semua(1)')
        && str_contains($revisiSearchPage['body'], 'Perlu revisi(1)')
        && str_contains($revisiSearchPage['body'], 'Selesai(0)')
        && str_contains($revisiSearchPage['body'], 'Pencarian: &ldquo;MBKM&rdquo;'),
        'GET /revisi?q=MBKM filters to 1 matching revision with search chip'
    );

    // Server-side empty tab state when ?q=MBKM&status=selesai has 0 items in Selesai tab
    $revisiEmptyTabPage = $httpWithCookie("http://127.0.0.1:{$port}/revisi?q=MBKM&status=selesai");
    assertSameValue(200, $revisiEmptyTabPage['status'], 'GET /revisi?q=MBKM&status=selesai returns 200');
    assertTrue(
        str_contains($revisiEmptyTabPage['body'], 'class="revision-tab-empty-box " id="revisionTabEmptyState"')
        && str_contains($revisiEmptyTabPage['body'], 'd-none" id="revisionDetailPanel"'),
        'GET /revisi?q=MBKM&status=selesai shows #revisionTabEmptyState and hides #revisionDetailPanel when tab has 0 items'
    );

    // When ?rev= is excluded by ?q=, it does not force activeFilter=all or select an unfilterable target
    $revisiExcludedTargetPage = $httpWithCookie("http://127.0.0.1:{$port}/revisi?rev=REV-8803&q=Sidang&status=selesai");
    assertSameValue(200, $revisiExcludedTargetPage['status'], 'GET /revisi?rev=REV-8803&q=Sidang&status=selesai returns 200');
    assertTrue(
        (bool) preg_match('/id="tabFilterSelesai"\s+aria-selected="true"/', $revisiExcludedTargetPage['body'])
        && str_contains($revisiExcludedTargetPage['body'], 'Detail revisi: Lembar Persetujuan Sidang Tugas Akhir')
        && str_contains($revisiExcludedTargetPage['body'], 'href="/revisi?status=selesai" class="doc-search-chip"'),
        'GET /revisi?rev=REV-8803&q=Sidang&status=selesai keeps Selesai tab active, selects matching REV-8802, and preserves status=selesai on clear-search chip'
    );

    // Array query param safety on /revisi
    $revisiArraySafe = $httpWithCookie("http://127.0.0.1:{$port}/revisi?status[]=bad&q[]=bad&id[]=bad&rev[]=bad");
    assertSameValue(200, $revisiArraySafe['status'], 'GET /revisi with array query params returns 200');
    assertTrue(!str_contains($revisiArraySafe['body'], 'Warning:') && !str_contains($revisiArraySafe['body'], 'Array to string'), 'GET /revisi with array params leaks no PHP warnings');

    // IDOR block on GET /revisi for another student's revision/document
    $revisiIdorGet = $httpWithCookie("http://127.0.0.1:{$port}/revisi?id=DOC-2026-00812");
    assertSameValue(302, $revisiIdorGet['status'], 'GET /revisi?id=DOC-2026-00812 (Kahim doc) redirects 302');
    assertTrue(str_contains($revisiIdorGet['headers'], 'Location: /revisi'), 'GET /revisi IDOR redirects safely to /revisi');

    preg_match('/name="_csrf_token"\s+value="([^"]+)"/', $revisiPage['body'], $revisiCsrfMatch);
    $revisiCsrf = $revisiCsrfMatch[1] ?? '';

    // Negative POST /revisi tests: invalid CSRF, IDOR, mismatched doc_id, already selesai, missing file, spoofed PDF, overlong note
    $revBadCsrf = $httpWithCookie("http://127.0.0.1:{$port}/revisi", [
        '_csrf_token' => 'bad-csrf-token',
        'rev_id'      => 'REV-8803',
        'doc_id'      => 'DOC-2026-00815',
    ]);
    assertTrue(str_contains($revBadCsrf['headers'], 'Location: /revisi'), 'POST /revisi with invalid CSRF redirects back to /revisi');

    $revIdorPost = $httpWithCookie("http://127.0.0.1:{$port}/revisi", [
        '_csrf_token' => $revisiCsrf,
        'rev_id'      => 'REV-8799',
        'doc_id'      => 'DOC-2026-00812',
    ]);
    assertTrue(str_contains($revIdorPost['headers'], 'Location: /revisi'), 'POST /revisi IDOR attempt on Kahim revision is rejected');

    $revMismatchPost = $httpWithCookie("http://127.0.0.1:{$port}/revisi", [
        '_csrf_token' => $revisiCsrf,
        'rev_id'      => 'REV-8803',
        'doc_id'      => 'DOC-2026-00749',
    ]);
    assertTrue(str_contains($revMismatchPost['headers'], 'Location: /revisi'), 'POST /revisi with mismatched rev_id and doc_id is rejected');

    $revAlreadyDonePost = $httpWithCookie("http://127.0.0.1:{$port}/revisi", [
        '_csrf_token' => $revisiCsrf,
        'rev_id'      => 'REV-8802',
        'doc_id'      => 'DOC-2026-00842',
    ]);
    assertTrue(str_contains($revAlreadyDonePost['headers'], 'Location: /revisi?rev=REV-8802'), 'POST /revisi on already-completed revision is rejected');

    // Missing PDF file preserves entered student_note
    $revMissingFile = $httpWithCookie("http://127.0.0.1:{$port}/revisi", [
        '_csrf_token'  => $revisiCsrf,
        'rev_id'       => 'REV-8740',
        'doc_id'       => 'DOC-2026-00749',
        'student_note' => 'Catatan revisi MBKM tersimpan saat gagal unggah.',
    ]);
    assertTrue(str_contains($revMissingFile['headers'], 'Location: /revisi?rev=REV-8740'), 'POST /revisi without PDF redirects back to /revisi?rev=REV-8740');
    $reloadedAfterRevMissing = $httpWithCookie("http://127.0.0.1:{$port}/revisi?rev=REV-8740");
    assertTrue(str_contains($reloadedAfterRevMissing['body'], 'Catatan revisi MBKM tersimpan saat gagal unggah.'), 'Failed POST /revisi preserves entered student_note');

    // Overlong student_note (>500 chars) rejected
    $revLongNote = $httpWithCookie("http://127.0.0.1:{$port}/revisi", [
        '_csrf_token'  => $revisiCsrf,
        'rev_id'       => 'REV-8803',
        'doc_id'       => 'DOC-2026-00815',
        'student_note' => str_repeat('X', 505),
    ]);
    assertTrue(str_contains($revLongNote['headers'], 'Location: /revisi?rev=REV-8803'), 'POST /revisi with >500 char note is rejected');

    // Spoofed non-PDF renamed .pdf rejected on POST /revisi
    $revSpoofFile = tempnam(sys_get_temp_dir(), 'revspoof_');
    file_put_contents($revSpoofFile, '<html>not a pdf</html>');
    $revSpoofResp = $httpPostMultipart("http://127.0.0.1:{$port}/revisi", [
        '_csrf_token'   => $revisiCsrf,
        'rev_id'        => 'REV-8803',
        'doc_id'        => 'DOC-2026-00815',
        'student_note'  => 'Coba unggah spoofed PDF',
        'revision_file' => new CURLFile($revSpoofFile, 'application/pdf', 'spoof_revisi.pdf'),
    ]);
    assertTrue(str_contains($revSpoofResp['headers'], 'Location: /revisi?rev=REV-8803'), 'POST /revisi with spoofed non-PDF rejects back to /revisi?rev=REV-8803');
    @unlink($revSpoofFile);

    // Valid PDF upload on POST /revisi transitions REV-8803 from perlu_revisi (Frame 2) to selesai (Frame 1) and updates DOC-2026-00815
    $revValidFile = tempnam(sys_get_temp_dir(), 'revvalid_');
    $revValidBytes = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /TandakuRevisi (REVISI-8803-V3-BYTES) >>\nendobj\n%%EOF\n";
    file_put_contents($revValidFile, $revValidBytes);
    $revValidResp = $httpPostMultipart("http://127.0.0.1:{$port}/revisi", [
        '_csrf_token'   => $revisiCsrf,
        'rev_id'        => 'REV-8803',
        'doc_id'        => 'DOC-2026-00815',
        'student_note'  => 'Profil industri mitra dan format SK 2026 telah diperbarui pada berkas v3.',
        'revision_file' => new CURLFile($revValidFile, 'application/pdf', 'Surat_Pengantar_Magang_v3.pdf'),
    ]);
    assertSameValue(302, $revValidResp['status'], 'Valid POST /revisi returns 302 redirect');
    assertTrue(str_contains($revValidResp['headers'], 'Location: /revisi?rev=REV-8803'), 'Valid POST /revisi redirects to /revisi?rev=REV-8803');

    $afterRevPage = $httpWithCookie("http://127.0.0.1:{$port}/revisi?rev=REV-8803");
    assertTrue(
        str_contains($afterRevPage['body'], 'Semua(4)')
        && str_contains($afterRevPage['body'], 'Perlu revisi(2)')
        && str_contains($afterRevPage['body'], 'Selesai(2)'),
        'Submitting REV-8803 updates tab counts from Perlu revisi(3)/Selesai(1) to Perlu revisi(2)/Selesai(2)'
    );
    assertTrue(
        str_contains($afterRevPage['body'], 'class="revision-dropzone-figma is-readonly-dropzone"')
        && str_contains($afterRevPage['body'], 'class="revision-submit-row d-none"')
        && str_contains($afterRevPage['body'], 'Profil industri mitra dan format SK 2026 telah diperbarui pada berkas v3.'),
        'Revised REV-8803 now renders in Frame 1 (SUDAH REVISI) state with submitted note'
    );

    // Double-submit / replay of REV-8803 is now blocked because status is selesai
    $revReplayResp = $httpPostMultipart("http://127.0.0.1:{$port}/revisi", [
        '_csrf_token'   => $revisiCsrf,
        'rev_id'        => 'REV-8803',
        'doc_id'        => 'DOC-2026-00815',
        'student_note'  => 'Percobaan kirim ganda',
        'revision_file' => new CURLFile($revValidFile, 'application/pdf', 'Surat_Pengantar_Magang_v3.pdf'),
    ]);
    assertTrue(str_contains($revReplayResp['headers'], 'Location: /revisi?rev=REV-8803'), 'Replay POST /revisi on newly completed revision redirects safely');
    $afterReplayPage = $httpWithCookie("http://127.0.0.1:{$port}/revisi?rev=REV-8803");
    assertTrue(!str_contains($afterReplayPage['body'], 'Percobaan kirim ganda'), 'Replay POST /revisi does not overwrite completed revision note');
    @unlink($revValidFile);

    // Downloading DOC-2026-00815 now streams the exact uploaded v3 revision PDF bytes
    $revDocDl = $httpWithCookie("http://127.0.0.1:{$port}/dokumen/unduh?id=DOC-2026-00815");
    assertSameValue(200, $revDocDl['status'], 'Downloading revised document DOC-2026-00815 returns 200');
    assertSameValue($revValidBytes, $revDocDl['body'], 'Downloading revised DOC-2026-00815 returns exact uploaded v3 PDF bytes');

    // Pelacakan detail for DOC-2026-00815 now shows MENUNGGU TTD, v3 PDF, and the submitted revision note in Catatan review & riwayat revisi
    $revTrackDetail = $httpWithCookie("http://127.0.0.1:{$port}/pelacakan/detail?id=DOC-2026-00815");
    assertSameValue(200, $revTrackDetail['status'], 'GET /pelacakan/detail?id=DOC-2026-00815 after revision submission returns 200');
    assertTrue(
        str_contains($revTrackDetail['body'], 'MENUNGGU TTD')
        && str_contains($revTrackDetail['body'], 'Surat_Pengantar_Magang_v3.pdf')
        && str_contains($revTrackDetail['body'], 'Profil industri mitra dan format SK 2026 telah diperbarui pada berkas v3.'),
        'Pelacakan detail for revised DOC-2026-00815 shows updated status, v3 file, and submitted revision history entry'
    );

    // Pelacakan detail for unsubmitted PERLU REVISI doc (DOC-2026-00749) shows reviewer revision entry (not empty state)
    $unsubmittedTrackDetail = $httpWithCookie("http://127.0.0.1:{$port}/pelacakan/detail?id=DOC-2026-00749");
    assertTrue(
        str_contains($unsubmittedTrackDetail['body'], 'REV-8740')
        && !str_contains($unsubmittedTrackDetail['body'], 'Belum ada catatan review atau riwayat revisi untuk dokumen ini.'),
        'Pelacakan detail for PERLU REVISI DOC-2026-00749 renders REV-8740 review note'
    );

    // Direct POST /catatan-revisi route alias submission test (REV-8740 / DOC-2026-00749)
    $catatanRevisiPdf = tempnam(sys_get_temp_dir(), 'catatanrev_');
    $catatanRevisiBytes = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /CatatanRevisiAlias (REV-8740-V2-ALIAS) >>\nendobj\n%%EOF\n";
    file_put_contents($catatanRevisiPdf, $catatanRevisiBytes);
    $catatanRevisiPostResp = $httpPostMultipart("http://127.0.0.1:{$port}/catatan-revisi", [
        '_csrf_token'   => $revisiCsrf,
        'rev_id'        => 'REV-8740',
        'doc_id'        => 'DOC-2026-00749',
        'student_note'  => 'Tabel konversi 20 SKS MBKM telah dilengkapi melalui endpoint /catatan-revisi.',
        'revision_file' => new CURLFile($catatanRevisiPdf, 'application/pdf', 'Surat_Persetujuan_MBKM_Semester_VII_v2.pdf'),
    ]);
    assertSameValue(302, $catatanRevisiPostResp['status'], 'Valid POST /catatan-revisi returns 302 redirect');
    assertTrue(str_contains($catatanRevisiPostResp['headers'], 'Location: /revisi?rev=REV-8740'), 'Valid POST /catatan-revisi redirects to /revisi?rev=REV-8740');
    $afterCatatanRevisiPost = $httpWithCookie("http://127.0.0.1:{$port}/catatan-revisi?rev=REV-8740");
    assertTrue(
        str_contains($afterCatatanRevisiPost['body'], 'Perlu revisi(1)')
        && str_contains($afterCatatanRevisiPost['body'], 'Selesai(3)')
        && str_contains($afterCatatanRevisiPost['body'], 'Tabel konversi 20 SKS MBKM telah dilengkapi melalui endpoint /catatan-revisi.'),
        'POST /catatan-revisi transitions REV-8740 to Selesai and updates counts to Perlu revisi(1), Selesai(3)'
    );
    @unlink($catatanRevisiPdf);

    // Mahasiswa biasa (Dewi) can access /master-ttd for her own TTD & PIN (AGENTS.md §2)
    $studentMasterTtd = $httpWithCookie("http://127.0.0.1:{$port}/master-ttd");
    assertSameValue(200, $studentMasterTtd['status'], 'Mahasiswa GET /master-ttd returns 200');
    assertTrue(
        str_contains($studentMasterTtd['body'], 'Master TTD &amp; PIN')
        && str_contains($studentMasterTtd['body'], 'Dewi Lestari'),
        'Mahasiswa /master-ttd renders Master TTD & PIN for Dewi Lestari'
    );

    // Mahasiswa biasa (Dewi) must be blocked from GET /pengesahan, POST /pengesahan/sign, POST /pengesahan/bulk, POST /pengesahan/revisi
    $studentGetPengesahan = $httpWithCookie("http://127.0.0.1:{$port}/pengesahan");
    assertSameValue(302, $studentGetPengesahan['status'], 'Mahasiswa GET /pengesahan is blocked (302)');
    assertTrue(str_contains($studentGetPengesahan['headers'], 'Location: /dokumen'), 'Mahasiswa GET /pengesahan redirects to /dokumen');

    $studentPostSign = $httpWithCookie("http://127.0.0.1:{$port}/pengesahan/sign", [
        '_csrf_token' => $revisiCsrf,
        'doc_id'      => 'DOC-2026-00842',
        'pin'         => '123456',
    ]);
    assertTrue(str_contains($studentPostSign['headers'], 'Location: /dokumen'), 'Mahasiswa POST /pengesahan/sign is blocked and redirects to /dokumen');

    $studentPostBulk = $httpWithCookie("http://127.0.0.1:{$port}/pengesahan/bulk", [
        '_csrf_token' => $revisiCsrf,
        'doc_ids'     => ['DOC-2026-00842'],
        'pin'         => '123456',
    ]);
    assertTrue(str_contains($studentPostBulk['headers'], 'Location: /dokumen'), 'Mahasiswa POST /pengesahan/bulk is blocked and redirects to /dokumen');

    $studentPostReject = $httpWithCookie("http://127.0.0.1:{$port}/pengesahan/revisi", [
        '_csrf_token'      => $revisiCsrf,
        'doc_id'           => 'DOC-2026-00842',
        'revision_title'   => 'Bypass Attempt',
        'revision_comment' => 'Bypass Attempt',
    ]);
    assertTrue(str_contains($studentPostReject['headers'], 'Location: /dokumen'), 'Mahasiswa POST /pengesahan/revisi is blocked and redirects to /dokumen');

    // Mahasiswa Berpangkat (kahim) self-signing block & valid non-self submission
    $httpWithCookie("http://127.0.0.1:{$port}/logout");
    $kahimCookieFile = tempnam(sys_get_temp_dir(), 'tandaku_kahim_cookie_');
    $httpKahim = static function (string $url, ?array $postData = null, bool $multipart = false) use ($kahimCookieFile): array {
        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_COOKIEJAR      => $kahimCookieFile,
            CURLOPT_COOKIEFILE     => $kahimCookieFile,
        ];
        if ($postData !== null) {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = $multipart ? $postData : http_build_query($postData);
        }
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        return [
            'status'  => $status,
            'headers' => substr((string) $raw, 0, $headerSize),
            'body'    => substr((string) $raw, $headerSize),
        ];
    };
    $kahimLoginPage = $httpKahim("http://127.0.0.1:{$port}/login");
    preg_match('/name="_csrf_token"\s+value="([^"]+)"/', $kahimLoginPage['body'], $kahimCsrfMatch);
    $kahimLoginResp = $httpKahim("http://127.0.0.1:{$port}/login", [
        '_csrf_token'          => $kahimCsrfMatch[1] ?? '',
        'email'                => 'kahim@stu.pnj.ac.id',
        'password'             => 'password123',
        'g-recaptcha-response' => 'test-recaptcha-token',
    ]);
    assertTrue(str_contains($kahimLoginResp['headers'], 'Location: /dashboard'), 'Kahim login succeeds');
    $kahimMinta = $httpKahim("http://127.0.0.1:{$port}/minta");
    assertSameValue(200, $kahimMinta['status'], 'Kahim GET /minta returns 200');
    assertTrue(!str_contains($kahimMinta['body'], 'value="5"'), 'Kahim /minta hides self-signer option (id=5)');
    preg_match('/name="_csrf_token"\s+value="([^"]+)"/', $kahimMinta['body'], $kahimMintaCsrfMatch);
    $kahimSelfSignPost = $httpKahim("http://127.0.0.1:{$port}/ajukan", [
        '_csrf_token' => $kahimMintaCsrfMatch[1] ?? '',
        'title'       => 'Uji Self Sign Kahim',
        'signers'     => ['5'],
    ]);
    assertTrue(str_contains($kahimSelfSignPost['headers'], 'Location: /minta'), 'Kahim self-sign attempt (signers[]=5) is rejected back to /minta');

    $kahimValidPdf = tempnam(sys_get_temp_dir(), 'kahimpdf_');
    file_put_contents($kahimValidPdf, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n");
    $kahimValidPost = $httpKahim("http://127.0.0.1:{$port}/ajukan", [
        '_csrf_token'   => $kahimMintaCsrfMatch[1] ?? '',
        'title'         => 'Proposal HIMA TIK Valid',
        'signers[0]'    => '1',
        'signers[1]'    => '3',
        'document_file' => new CURLFile($kahimValidPdf, 'application/pdf', 'proposal_hima.pdf'),
    ], true);
    assertTrue(str_contains($kahimValidPost['headers'], 'Location: /dokumen'), 'Kahim valid non-self submission redirects to /dokumen');
    $kahimDocsAfter = $httpKahim("http://127.0.0.1:{$port}/dokumen");
    assertTrue(str_contains($kahimDocsAfter['body'], 'Menampilkan 1-10 dari 15 data'), 'Kahim valid submission increases count from 14 to 15');
    @unlink($kahimValidPdf);

    // Kahim Ajukan TTD catalog, PDF template download & instant submission
    $kahimAjukan = $httpKahim("http://127.0.0.1:{$port}/ajukan");
    assertSameValue(200, $kahimAjukan['status'], 'Kahim GET /ajukan returns 200');
    assertTrue(str_contains($kahimAjukan['body'], '2207411015') && str_contains($kahimAjukan['body'], 'Ahmad Fauzi'), 'Kahim /ajukan populates student NIM and name');
    $kahimTplDl = $httpKahim("http://127.0.0.1:{$port}/ajukan/unduh?template=surat-rekomendasi-lomba");
    assertSameValue(200, $kahimTplDl['status'], 'Kahim GET /ajukan/unduh returns 200');
    assertTrue(str_starts_with($kahimTplDl['body'], '%PDF-1.4') && str_contains($kahimTplDl['body'], 'Ahmad Fauzi') && str_contains($kahimTplDl['body'], '2207411015'), 'Kahim template PDF embeds Kahim name and NIM');
    preg_match('/name="_csrf_token"\s+value="([^"]+)"/', $kahimAjukan['body'], $kahimAjukanCsrfMatch);
    $kahimInstantResp = $httpKahim("http://127.0.0.1:{$port}/ajukan/instant", [
        '_csrf_token'    => $kahimAjukanCsrfMatch[1] ?? '',
        'template_slug'  => 'surat-rekomendasi-lomba',
        'template_title' => 'Surat Rekomendasi Lomba',
    ]);
    assertTrue(str_contains($kahimInstantResp['headers'], 'Location: /dokumen'), 'Kahim POST /ajukan/instant redirects to /dokumen');
    $kahimDocsAfterInstant = $httpKahim("http://127.0.0.1:{$port}/dokumen");
    assertTrue(str_contains($kahimDocsAfterInstant['body'], 'Menampilkan 1-10 dari 16 data'), 'Kahim instant submission increases doc count from 15 to 16');
    assertTrue(str_contains($kahimDocsAfterInstant['body'], 'Surat Rekomendasi Lomba') && str_contains($kahimDocsAfterInstant['body'], 'Budi Santoso, S.T., M.Kom.'), 'Kahim instant submission assigns Kaprodi/Kajur (not self-sign)');

    // Kahim Catatan Revisi isolation & submission
    $kahimRevisi = $httpKahim("http://127.0.0.1:{$port}/revisi");
    assertSameValue(200, $kahimRevisi['status'], 'Kahim GET /revisi returns 200');
    assertTrue(
        str_contains($kahimRevisi['body'], 'Semua(2)')
        && str_contains($kahimRevisi['body'], 'Perlu revisi(1)')
        && str_contains($kahimRevisi['body'], 'Selesai(1)')
        && str_contains($kahimRevisi['body'], 'REV-8799')
        && !str_contains($kahimRevisi['body'], 'REV-8803'),
        'Kahim /revisi shows only Kahim revisions (REV-8799, REV-8795) and never Dewi revisions'
    );
    $kahimIdorRevGet = $httpKahim("http://127.0.0.1:{$port}/revisi?rev=REV-8803");
    assertSameValue(302, $kahimIdorRevGet['status'], 'Kahim GET /revisi?rev=REV-8803 (Dewi rev) redirects 302');

    preg_match('/name="_csrf_token"\s+value="([^"]+)"/', $kahimRevisi['body'], $kahimRevCsrfMatch);
    $kahimRevPdf = tempnam(sys_get_temp_dir(), 'kahimrevpdf_');
    file_put_contents($kahimRevPdf, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /KahimRevisi (REV-8799-V2) >>\nendobj\n%%EOF\n");
    $kahimRevPost = $httpKahim("http://127.0.0.1:{$port}/revisi", [
        '_csrf_token'   => $kahimRevCsrfMatch[1] ?? '',
        'rev_id'        => 'REV-8799',
        'doc_id'        => 'DOC-2026-00812',
        'student_note'  => 'Daftar NIM delegasi dan undangan Hackathon telah dilampirkan.',
        'revision_file' => new CURLFile($kahimRevPdf, 'application/pdf', 'Surat_Tugas_Delegasi_Hackathon_PNJ_v2.pdf'),
    ], true);
    assertTrue(str_contains($kahimRevPost['headers'], 'Location: /revisi?rev=REV-8799'), 'Kahim POST /revisi redirects to /revisi?rev=REV-8799');
    $kahimRevisiAfter = $httpKahim("http://127.0.0.1:{$port}/revisi?rev=REV-8799");
    assertTrue(
        str_contains($kahimRevisiAfter['body'], 'Perlu revisi(0)')
        && str_contains($kahimRevisiAfter['body'], 'Selesai(2)'),
        'Kahim submitting REV-8799 updates counts to Perlu revisi(0), Selesai(2)'
    );
    $kahimEmptyPerluTab = $httpKahim("http://127.0.0.1:{$port}/revisi?status=perlu_revisi");
    assertTrue(
        str_contains($kahimEmptyPerluTab['body'], 'class="revision-tab-empty-box " id="revisionTabEmptyState"')
        && str_contains($kahimEmptyPerluTab['body'], 'd-none" id="revisionDetailPanel"'),
        'Kahim GET /revisi?status=perlu_revisi when Perlu revisi(0) shows tab empty state and hides detail panel'
    );
    @unlink($kahimRevPdf);

    // Kahim self-signing block on /pengesahan?id=DOC-2026-00839, POST /pengesahan/sign, and POST /pengesahan/bulk
    $kahimSelfSignDetail = $httpKahim("http://127.0.0.1:{$port}/pengesahan?id=DOC-2026-00839");
    assertSameValue(302, $kahimSelfSignDetail['status'], 'Kahim GET /pengesahan?id=DOC-2026-00839 (own doc) redirects 302');
    assertTrue(str_contains($kahimSelfSignDetail['headers'], 'Location: /pengesahan'), 'Kahim self-sign detail attempt redirects to /pengesahan');

    $kahimSelfSignPost = $httpKahim("http://127.0.0.1:{$port}/pengesahan/sign", [
        '_csrf_token' => $kahimRevCsrfMatch[1] ?? '',
        'doc_id'      => 'DOC-2026-00839',
        'pin'         => '123456',
    ]);
    assertSameValue(302, $kahimSelfSignPost['status'], 'Kahim POST /pengesahan/sign on own doc redirects 302');
    assertTrue(str_contains($kahimSelfSignPost['headers'], 'Location: /pengesahan'), 'Kahim POST /pengesahan/sign on own doc is rejected');

    $kahimSelfBulkPost = $httpKahim("http://127.0.0.1:{$port}/pengesahan/bulk", [
        '_csrf_token' => $kahimRevCsrfMatch[1] ?? '',
        'doc_ids'     => ['DOC-2026-00839'],
        'pin'         => '123456',
    ]);
    assertSameValue(302, $kahimSelfBulkPost['status'], 'Kahim POST /pengesahan/bulk on own doc redirects 302');
    assertTrue(str_contains($kahimSelfBulkPost['headers'], 'Location: /pengesahan?mode=bulk'), 'Kahim POST /pengesahan/bulk on own doc is rejected');

    $kahimMasterPage = $httpKahim("http://127.0.0.1:{$port}/master-ttd");
    assertSameValue(200, $kahimMasterPage['status'], 'Kahim GET /master-ttd returns 200');
    assertTrue(
        str_contains($kahimMasterPage['body'], 'Master TTD &amp; PIN')
        && str_contains($kahimMasterPage['body'], 'DOC-2026-00839'),
        'Kahim /master-ttd shows Riwayat Pembubuhan documents including Kahim documents (not empty)'
    );

    $httpKahim("http://127.0.0.1:{$port}/logout");
    @unlink($kahimCookieFile);

    // Dosen role: aligned with Figma Sections 34:8096, 34:9060, 34:9731, 34:10836 & Sidebar 34:8261
    $dosenCookieFile = tempnam(sys_get_temp_dir(), 'tandaku_dosen_cookie_');
    $httpDosen = static function (string $url, ?array $postData = null) use ($dosenCookieFile): array {
        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_COOKIEJAR      => $dosenCookieFile,
            CURLOPT_COOKIEFILE     => $dosenCookieFile,
        ];
        if ($postData !== null) {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = http_build_query($postData);
        }
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        return [
            'status'  => $status,
            'headers' => substr((string) $raw, 0, $headerSize),
            'body'    => substr((string) $raw, $headerSize),
        ];
    };
    $dosenLoginPage = $httpDosen("http://127.0.0.1:{$port}/login");
    preg_match('/name="_csrf_token"\s+value="([^"]+)"/', $dosenLoginPage['body'], $dosenCsrfMatch);
    $dosenLoginResp = $httpDosen("http://127.0.0.1:{$port}/login", [
        '_csrf_token'          => $dosenCsrfMatch[1] ?? '',
        'email'                => 'dosen@stu.pnj.ac.id',
        'password'             => 'password123',
        'g-recaptcha-response' => 'test-recaptcha-token',
    ]);
    assertTrue(str_contains($dosenLoginResp['headers'], 'Location: /dashboard'), 'Dosen login succeeds');

    $dosenDashPage = $httpDosen("http://127.0.0.1:{$port}/dashboard");
    assertSameValue(200, $dosenDashPage['status'], 'Dosen GET /dashboard returns 200');
    assertTrue(
        str_contains($dosenDashPage['body'], 'DASBOR DOSEN')
        && str_contains($dosenDashPage['body'], 'TOTAL PENGAJUAN')
        && str_contains($dosenDashPage['body'], '0 Berkas')
        && str_contains($dosenDashPage['body'], 'href="/ajukan"')
        && str_contains($dosenDashPage['body'], 'href="/minta"')
        && str_contains($dosenDashPage['body'], 'Semua Pengajuan')
        && str_contains($dosenDashPage['body'], 'href="/dokumen"')
        && str_contains($dosenDashPage['body'], 'Catatan Revisi')
        && str_contains($dosenDashPage['body'], 'Pengesahan PDF')
        && str_contains($dosenDashPage['body'], 'Master TTD &amp; PIN')
        && str_contains($dosenDashPage['body'], 'href="/master-ttd"'),
        'Live Dosen /dashboard aligns with Figma 34:8096 & 34:11718 (DASBOR DOSEN, TOTAL PENGAJUAN, AJUKAN & MEMINTA tiles, Semua Pengajuan, Sidebar 5 items)'
    );

    $dosenDocsPage = $httpDosen("http://127.0.0.1:{$port}/dokumen");
    assertSameValue(200, $dosenDocsPage['status'], 'Dosen GET /dokumen returns 200');
    assertTrue(
        str_contains($dosenDocsPage['body'], 'Dokumen Saya')
        && str_contains($dosenDocsPage['body'], 'Ajukan TTD')
        && str_contains($dosenDocsPage['body'], 'Minta TTD')
        && str_contains($dosenDocsPage['body'], 'Semua Dokumen Terdaftar'),
        'Live Dosen /dokumen renders Dokumen Saya with Ajukan TTD & Minta TTD buttons (Figma 34:9060)'
    );

    $dosenMinta = $httpDosen("http://127.0.0.1:{$port}/minta");
    assertSameValue(200, $dosenMinta['status'], 'Dosen GET /minta returns 200');
    assertTrue(
        str_contains($dosenMinta['body'], 'MEMINTA DOKUMEN')
        && !str_contains($dosenMinta['body'], 'value="1"'),
        'Dosen /minta renders MEMINTA DOKUMEN and excludes self (signer id 1) from dropdown'
    );

    $dosenAjukan = $httpDosen("http://127.0.0.1:{$port}/ajukan");
    assertSameValue(200, $dosenAjukan['status'], 'Dosen GET /ajukan returns 200');

    $dosenAjukanUnduh = $httpDosen("http://127.0.0.1:{$port}/ajukan/unduh?template=surat-pengantar-magang");
    assertSameValue(200, $dosenAjukanUnduh['status'], 'Dosen GET /ajukan/unduh returns 200');
    assertTrue(str_starts_with($dosenAjukanUnduh['body'], '%PDF-'), 'Dosen template download returns valid PDF');

    // Anti-self-sign check on POST /ajukan (must reject choosing self signer id 1)
    preg_match('/name="_csrf_token"\s+value="([^"]+)"/', $dosenMinta['body'], $dosenFormCsrf);
    $dosenSelfAssignAttempt = $httpDosen("http://127.0.0.1:{$port}/ajukan", [
        '_csrf_token' => $dosenFormCsrf[1] ?? '',
        'title'       => 'Dokumen Self Sign Dosen Attempt',
        'signers'     => ['1'],
    ]);
    assertSameValue(302, $dosenSelfAssignAttempt['status'], 'Dosen self-assign POST /ajukan returns 302');
    assertTrue(str_contains($dosenSelfAssignAttempt['headers'], 'Location: /minta'), 'Dosen self-assign POST /ajukan is rejected back to /minta');

    // Valid instant submission by Dosen -> appears on Dosen /dashboard & /dokumen, but NOT on /pengesahan
    $dosenInstant = $httpDosen("http://127.0.0.1:{$port}/ajukan/instant", [
        '_csrf_token'    => $dosenFormCsrf[1] ?? '',
        'template_title' => 'Surat Pengantar Magang',
    ]);
    assertSameValue(302, $dosenInstant['status'], 'Dosen POST /ajukan/instant returns 302');
    assertTrue(str_contains($dosenInstant['headers'], 'Location: /dokumen'), 'Dosen POST /ajukan/instant redirects to /dokumen');

    $dosenDashAfterSubmit = $httpDosen("http://127.0.0.1:{$port}/dashboard");
    assertTrue(
        str_contains($dosenDashAfterSubmit['body'], '1 Berkas')
        && str_contains($dosenDashAfterSubmit['body'], 'Surat Pengantar Magang'),
        'Dosen /dashboard updates TOTAL PENGAJUAN to 1 Berkas and lists newly submitted document'
    );

    $dosenRevisi = $httpDosen("http://127.0.0.1:{$port}/revisi");
    assertSameValue(200, $dosenRevisi['status'], 'Dosen GET /revisi returns 200');
    assertTrue(str_contains($dosenRevisi['body'], 'Catatan Revisi'), 'Dosen /revisi renders Catatan Revisi page');

    // Master TTD & PIN Live HTTP End-to-End Tests (Section 34:11024)
    $dosenMasterPage = $httpDosen("http://127.0.0.1:{$port}/master-ttd");
    assertSameValue(200, $dosenMasterPage['status'], 'Dosen GET /master-ttd returns 200');
    assertTrue(
        str_contains($dosenMasterPage['body'], 'Master TTD &amp; PIN')
        && str_contains($dosenMasterPage['body'], 'Tanda Tangan')
        && str_contains($dosenMasterPage['body'], 'Update TTD')
        && str_contains($dosenMasterPage['body'], 'Update PIN')
        && str_contains($dosenMasterPage['body'], 'Masa Aktif TTD')
        && str_contains($dosenMasterPage['body'], 'Riwayat Pembubuhan')
        && str_contains($dosenMasterPage['body'], 'DOC-2026-00842')
        && str_contains($dosenMasterPage['body'], 'Dewi Lestari')
        && !str_contains($dosenMasterPage['body'], 'Lorem ipsum')
        && !str_contains($dosenMasterPage['body'], 'Aldodos')
        && !str_contains($dosenMasterPage['body'], 'Aldo Larp Magazne')
        && !str_contains($dosenMasterPage['body'], 'localhost:3845'),
        'Live GET /master-ttd renders all 3 cards, Riwayat Pembubuhan, and zero Figma placeholders'
    );

    $dosenMasterAlias = $httpDosen("http://127.0.0.1:{$port}/master-ttd-pin?status=SELESAI&q=Bebas&sort=asc&per_page=5");
    assertSameValue(200, $dosenMasterAlias['status'], 'Dosen GET /master-ttd-pin with filters returns 200');
    assertTrue(
        str_contains($dosenMasterAlias['body'], 'Pencarian: &ldquo;Bebas&rdquo;')
        && str_contains($dosenMasterAlias['body'], 'DOC-2026-00798'),
        'Live /master-ttd-pin filters Riwayat Pembubuhan accurately'
    );

    $dosenMasterSignedDateFilter = $httpDosen("http://127.0.0.1:{$port}/master-ttd?status=SELESAI&date_from=2026-10-17&date_to=2026-10-17");
    assertSameValue(200, $dosenMasterSignedDateFilter['status'], 'GET /master-ttd with DIBUBUHI PADA date filter returns 200');
    assertTrue(
        str_contains($dosenMasterSignedDateFilter['body'], 'DOC-2026-00798')
        && str_contains($dosenMasterSignedDateFilter['body'], '17-10-2026'),
        'Riwayat Pembubuhan filters SELESAI DOC-2026-00798 by its signing date 17-10-2026 (not submitted date 15-10-2026)'
    );

    $dosenMasterArrSafe = $httpDosen("http://127.0.0.1:{$port}/master-ttd?status[]=bad&category[]=bad&q[]=bad&page[]=bad&per_page[]=bad");
    assertSameValue(200, $dosenMasterArrSafe['status'], 'GET /master-ttd with array query params returns 200');
    assertTrue(!str_contains($dosenMasterArrSafe['body'], 'Warning:') && !str_contains($dosenMasterArrSafe['body'], 'Array to string'), 'GET /master-ttd with array params leaks no PHP warnings');

    preg_match('/name="_csrf_token"\s+value="([^"]+)"/', $dosenMasterPage['body'], $masterCsrfMatch);
    $masterCsrf = $masterCsrfMatch[1] ?? '';

    $preSigCountDb = 0;
    $testDbConn = \App\Core\Database::getConnection();
    if ($testDbConn) {
        $preSigCountDb = (int) $testDbConn->query("SELECT COALESCE(MAX(id), 0) FROM user_signatures")->fetchColumn();
    }

    // Negative POST /master-ttd/ttd: bad CSRF, invalid PNG, wrong PIN
    $ttdBadCsrf = $httpDosen("http://127.0.0.1:{$port}/master-ttd/ttd", [
        '_csrf_token'    => 'bad-csrf',
        'signature_data' => $validPngUri,
        'valid_until'    => $future90,
        'pin'            => '123456',
    ]);
    assertSameValue(302, $ttdBadCsrf['status'], 'POST /master-ttd/ttd with bad CSRF returns 302');
    assertTrue(str_contains($ttdBadCsrf['headers'], 'Location: /master-ttd'), 'POST /master-ttd/ttd with bad CSRF redirects to /master-ttd');

    $ttdBadImg = $httpDosen("http://127.0.0.1:{$port}/master-ttd/ttd", [
        '_csrf_token'    => $masterCsrf,
        'signature_data' => 'data:image/svg+xml;base64,' . base64_encode('<svg></svg>'),
        'valid_until'    => $future90,
        'pin'            => '123456',
    ]);
    assertSameValue(302, $ttdBadImg['status'], 'POST /master-ttd/ttd with SVG payload rejects 302');
    $masterAfterBadImg = $httpDosen("http://127.0.0.1:{$port}/master-ttd");
    assertTrue(str_contains($masterAfterBadImg['body'], 'data-open-modal="ttd"'), 'Failed POST /master-ttd/ttd flags Update TTD modal to reopen with error');

    // Valid POST /master-ttd/ttd
    $ttdValidResp = $httpDosen("http://127.0.0.1:{$port}/master-ttd/ttd", [
        '_csrf_token'    => $masterCsrf,
        'signature_data' => $validPngUri,
        'valid_until'    => $future90,
        'pin'            => '123456',
    ]);
    assertSameValue(302, $ttdValidResp['status'], 'Valid POST /master-ttd/ttd returns 302');
    $masterAfterValidTtd = $httpDosen("http://127.0.0.1:{$port}/master-ttd");
    assertTrue(
        str_contains($masterAfterValidTtd['body'], '90 HARI')
        && str_contains($masterAfterValidTtd['body'], 'data:image/png;base64,'),
        'Live /master-ttd displays updated PNG signature preview and 90 HARI badge after POST /master-ttd/ttd'
    );

    // Negative & Positive POST /master-ttd/pin
    $pinBadCsrf = $httpDosen("http://127.0.0.1:{$port}/master-ttd/pin", [
        '_csrf_token' => 'bad-csrf',
        'old_pin'     => '123456',
        'new_pin'     => '654321',
        'confirm_pin' => '654321',
    ]);
    assertSameValue(302, $pinBadCsrf['status'], 'POST /master-ttd/pin with bad CSRF returns 302');

    $pinMismatchHttp = $httpDosen("http://127.0.0.1:{$port}/master-ttd/pin", [
        '_csrf_token' => $masterCsrf,
        'old_pin'     => '123456',
        'new_pin'     => '654321',
        'confirm_pin' => '654322',
    ]);
    assertSameValue(302, $pinMismatchHttp['status'], 'POST /master-ttd/pin with mismatched confirm PIN redirects 302');
    $masterAfterPinErr = $httpDosen("http://127.0.0.1:{$port}/master-ttd");
    assertTrue(str_contains($masterAfterPinErr['body'], 'data-open-modal="pin"'), 'Failed POST /master-ttd/pin flags Update PIN modal to reopen with error');

    // Valid PIN update 123456 -> 654321, verify old 123456 is rejected, then restore 654321 -> 123456
    $pinValidHttp = $httpDosen("http://127.0.0.1:{$port}/master-ttd/pin", [
        '_csrf_token' => $masterCsrf,
        'old_pin'     => '123456',
        'new_pin'     => '654321',
        'confirm_pin' => '654321',
    ]);
    assertSameValue(302, $pinValidHttp['status'], 'Valid POST /master-ttd/pin (123456 -> 654321) returns 302');

    $ttdWithOldPinAfterUpdate = $httpDosen("http://127.0.0.1:{$port}/master-ttd/ttd", [
        '_csrf_token'    => $masterCsrf,
        'signature_data' => $validPngUri,
        'valid_until'    => $future120,
        'pin'            => '123456',
    ]);
    assertSameValue(302, $ttdWithOldPinAfterUpdate['status'], 'POST /master-ttd/ttd with old PIN 123456 is rejected after PIN change');
    $masterCheckRejectedOldPin = $httpDosen("http://127.0.0.1:{$port}/master-ttd");
    assertTrue(str_contains($masterCheckRejectedOldPin['body'], 'data-open-modal="ttd"'), 'Old PIN 123456 no longer authorizes TTD update after PIN change');

    $pinRestoreHttp = $httpDosen("http://127.0.0.1:{$port}/master-ttd/pin", [
        '_csrf_token' => $masterCsrf,
        'old_pin'     => '654321',
        'new_pin'     => '123456',
        'confirm_pin' => '123456',
    ]);
    assertSameValue(302, $pinRestoreHttp['status'], 'Restoring PIN 654321 -> 123456 succeeds cleanly');

    // Verify updated PIN propagates to /pengesahan/sign: change PIN 123456 -> 654321, reject old 123456 on /pengesahan/sign, then restore
    $pinPropagateResp = $httpDosen("http://127.0.0.1:{$port}/master-ttd/pin", [
        '_csrf_token' => $masterCsrf,
        'old_pin'     => '123456',
        'new_pin'     => '654321',
        'confirm_pin' => '654321',
    ]);
    assertSameValue(302, $pinPropagateResp['status'], 'POST /master-ttd/pin (123456 -> 654321) for /pengesahan propagation returns 302');

    $signWithOldPinBlocked = $httpDosen("http://127.0.0.1:{$port}/pengesahan/sign", [
        '_csrf_token' => $dosenFormCsrf[1] ?? '',
        'doc_id'      => 'DOC-2026-00842',
        'pin'         => '123456',
    ]);
    assertTrue(
        str_contains($signWithOldPinBlocked['headers'], 'Location: /pengesahan?id=DOC-2026-00842'),
        'Updated PIN in Master TTD & PIN immediately rejects old PIN 123456 on POST /pengesahan/sign'
    );

    $pinRestorePropResp = $httpDosen("http://127.0.0.1:{$port}/master-ttd/pin", [
        '_csrf_token' => $masterCsrf,
        'old_pin'     => '654321',
        'new_pin'     => '123456',
        'confirm_pin' => '123456',
    ]);
    assertSameValue(302, $pinRestorePropResp['status'], 'Restoring PIN 654321 -> 123456 succeeds cleanly');

    if ($testDbConn) {
        $cleanupStmt = $testDbConn->prepare("DELETE FROM user_signatures WHERE id > :max_id");
        $cleanupStmt->execute([':max_id' => $preSigCountDb]);
    }

    // Verify expired TTD certificate in user_signatures blocks POST /pengesahan/sign and redirects to /master-ttd
    if ($testDbConn) {
        $dosenDbRow = \App\Models\User::findByEmail('dosen@stu.pnj.ac.id');
        if ($dosenDbRow) {
            $expIns = $testDbConn->prepare("INSERT INTO user_signatures (user_id, signature_image, valid_from, valid_until, status) VALUES (:uid, :img, :vf, :vu, 'active')");
            $expIns->execute([
                ':uid' => (int) $dosenDbRow['id'],
                ':img' => $validPngUri,
                ':vf'  => date('Y-m-d', strtotime('-190 days')),
                ':vu'  => date('Y-m-d', strtotime('-5 days')),
            ]);
            $expId = (int) $testDbConn->lastInsertId();

            $signExpiredBlocked = $httpDosen("http://127.0.0.1:{$port}/pengesahan/sign", [
                '_csrf_token' => $dosenFormCsrf[1] ?? '',
                'doc_id'      => 'DOC-2026-00842',
                'pin'         => '123456',
            ]);
            assertTrue(
                str_contains($signExpiredBlocked['headers'], 'Location: /master-ttd'),
                'Expired TTD certificate blocks POST /pengesahan/sign and redirects to /master-ttd'
            );

            $delExp = $testDbConn->prepare("DELETE FROM user_signatures WHERE id = :id");
            $delExp->execute([':id' => $expId]);
        }
    }

    // Verify Dosen cannot sign their own submitted document on /pengesahan
    $dosenOwnDocsAfter = $httpDosen("http://127.0.0.1:{$port}/dokumen");
    if (preg_match('/(DOC-2026-\d{5})/', $dosenOwnDocsAfter['body'], $dosenOwnDocMatch)) {
        $dosenOwnDocId = $dosenOwnDocMatch[1];
        $dosenSelfQueueCheck = $httpDosen("http://127.0.0.1:{$port}/pengesahan?id=" . rawurlencode($dosenOwnDocId));
        assertSameValue(302, $dosenSelfQueueCheck['status'], 'Dosen GET /pengesahan?id=own_doc returns 302');
        assertTrue(str_contains($dosenSelfQueueCheck['headers'], 'Location: /pengesahan'), 'Dosen cannot open own submitted document on /pengesahan');

        $dosenSelfSignPost = $httpDosen("http://127.0.0.1:{$port}/pengesahan/sign", [
            '_csrf_token' => $dosenFormCsrf[1] ?? '',
            'doc_id'      => $dosenOwnDocId,
            'pin'         => '123456',
        ]);
        assertSameValue(302, $dosenSelfSignPost['status'], 'Dosen POST /pengesahan/sign on own doc returns 302');
        assertTrue(str_contains($dosenSelfSignPost['headers'], 'Location: /pengesahan'), 'Dosen POST /pengesahan/sign on own doc is rejected');
    }

    $storageEncryptedDir = dirname(__DIR__) . '/storage/encrypted';
    $preTestEncrypted = is_dir($storageEncryptedDir) ? (glob($storageEncryptedDir . '/*.enc') ?: []) : [];

    // Frame 1 (34:8263): GET /pengesahan
    $dosenQueuePage = $httpDosen("http://127.0.0.1:{$port}/pengesahan");
    assertSameValue(200, $dosenQueuePage['status'], 'Dosen GET /pengesahan returns 200');
    assertTrue(str_contains($dosenQueuePage['body'], 'Antrean Dokumen'), 'Live /pengesahan renders Antrean Dokumen heading');
    assertTrue(str_contains($dosenQueuePage['body'], 'Dr. Bambang Sutrisno, M.T. | Jurusan Teknik Informatika &amp; Komputer PNJ'), 'Live /pengesahan renders logged-in Dosen subtitle');
    assertTrue(str_contains($dosenQueuePage['body'], '<form action="/pengesahan" method="get" class="topbar-search-wrapper'), 'Topbar search targets /pengesahan on /pengesahan page');
    assertTrue(str_contains($dosenQueuePage['body'], 'class="btn-bulk-sign-header is-mode-standard"'), 'Live /pengesahan renders Frame 1 standard Bulk Sign button');
    assertTrue(str_contains($dosenQueuePage['body'], 'DOC-2026-00842') && str_contains($dosenQueuePage['body'], 'Bubuhi'), 'Live /pengesahan renders DOC-2026-00842 with Bubuhi action');
    assertTrue(!str_contains($dosenQueuePage['body'], 'Aldodos') && !str_contains($dosenQueuePage['body'], 'Aldo Larp Magazne') && !str_contains($dosenQueuePage['body'], 'Lembar Lorem'), 'Live /pengesahan contains zero Figma placeholders');

    // Frame 4 (34:8495): GET /pengesahan?mode=bulk
    $dosenBulkModePage = $httpDosen("http://127.0.0.1:{$port}/pengesahan?mode=bulk");
    assertSameValue(200, $dosenBulkModePage['status'], 'Dosen GET /pengesahan?mode=bulk returns 200');
    assertTrue(
        str_contains($dosenBulkModePage['body'], 'class="btn-bulk-sign-header is-mode-bulk-idle"')
        && str_contains($dosenBulkModePage['body'], 'class="bulk-checkbox-col "')
        && str_contains($dosenBulkModePage['body'], 'class="text-center antrean-aksi-col "'),
        'Live /pengesahan?mode=bulk renders Frame 4 state (checkboxes visible, AKSI visible, idle Bulk Sign button)'
    );

    // Frame 5 (34:8833): GET /pengesahan?mode=bulk&selected=DOC-2026-00842,DOC-2026-00839
    $dosenBulkSelectedPage = $httpDosen("http://127.0.0.1:{$port}/pengesahan?mode=bulk&selected=DOC-2026-00842,DOC-2026-00839");
    assertSameValue(200, $dosenBulkSelectedPage['status'], 'Dosen GET /pengesahan?mode=bulk&selected=... returns 200');
    assertTrue(
        str_contains($dosenBulkSelectedPage['body'], 'class="btn-bulk-sign-header is-mode-bulk-ready"')
        && str_contains($dosenBulkSelectedPage['body'], 'class="text-center antrean-aksi-col d-none"')
        && str_contains($dosenBulkSelectedPage['body'], '<span id="bulkSelectedCount">2</span> DIPILIH'),
        'Live /pengesahan?mode=bulk&selected=... renders Frame 5 state (AKSI hidden, 2 DIPILIH shown, ready Bulk Sign button)'
    );

    // Search & array param safety on /pengesahan
    $dosenQueueSearch = $httpDosen("http://127.0.0.1:{$port}/pengesahan?q=Sidang");
    assertSameValue(200, $dosenQueueSearch['status'], 'Dosen GET /pengesahan?q=Sidang returns 200');
    assertTrue(str_contains($dosenQueueSearch['body'], 'Pencarian: &ldquo;Sidang&rdquo;') && str_contains($dosenQueueSearch['body'], 'DOC-2026-00842'), 'GET /pengesahan?q=Sidang filters queue with search chip');

    $dosenQueueArraySafe = $httpDosen("http://127.0.0.1:{$port}/pengesahan?status[]=bad&category[]=bad&mode[]=bad&selected[][]=bad&q[]=bad");
    assertSameValue(200, $dosenQueueArraySafe['status'], 'GET /pengesahan with array query params returns 200');
    assertTrue(!str_contains($dosenQueueArraySafe['body'], 'Warning:') && !str_contains($dosenQueueArraySafe['body'], 'Array to string'), 'GET /pengesahan with array params leaks no PHP warnings');

    // Frame 2 / Empty server state: GET /pengesahan?id=DOC-2026-00842 (must never prefill or leak PIN via URL query params)
    $dosenDetailFrame2 = $httpDosen("http://127.0.0.1:{$port}/pengesahan?id=DOC-2026-00842&pin_state=partial");
    assertSameValue(200, $dosenDetailFrame2['status'], 'Dosen GET /pengesahan?id=DOC-2026-00842&pin_state=partial returns 200');
    assertTrue(
        str_contains($dosenDetailFrame2['body'], 'Pengesahan PDF')
        && str_contains($dosenDetailFrame2['body'], 'class="btn-header-tanda-tangani is-pin-incomplete"')
        && str_contains($dosenDetailFrame2['body'], 'Masukkan PIN 6-Digit')
        && str_contains($dosenDetailFrame2['body'], 'Tolak / Minta Revisi')
        && !str_contains($dosenDetailFrame2['body'], 'value="123456"'),
        'Live GET /pengesahan?id=DOC-2026-00842 renders empty PIN state and ignores ?pin_state=partial'
    );

    $dosenDetailFrame3 = $httpDosen("http://127.0.0.1:{$port}/pengesahan/detail?id=DOC-2026-00842&pin_state=complete");
    assertSameValue(200, $dosenDetailFrame3['status'], 'Dosen GET /pengesahan/detail?id=DOC-2026-00842&pin_state=complete returns 200');
    assertTrue(
        str_contains($dosenDetailFrame3['body'], 'class="btn-header-tanda-tangani is-pin-incomplete"')
        && !str_contains($dosenDetailFrame3['body'], 'class="pin-boxes-row is-pin-complete"')
        && !str_contains($dosenDetailFrame3['body'], 'value="123456"'),
        'Live GET /pengesahan/detail ignores ?pin_state=complete and never leaks plaintext PIN 123456 into DOM'
    );

    preg_match('/name="_csrf_token"\s+value="([^"]+)"/', $dosenDetailFrame2['body'], $signCsrfMatch);
    $signCsrf = $signCsrfMatch[1] ?? '';

    // Negative POST /pengesahan/sign: invalid CSRF, wrong PIN
    $signBadCsrf = $httpDosen("http://127.0.0.1:{$port}/pengesahan/sign", [
        '_csrf_token' => 'invalid-csrf-token',
        'doc_id'      => 'DOC-2026-00842',
        'pin'         => '123456',
    ]);
    assertSameValue(302, $signBadCsrf['status'], 'POST /pengesahan/sign with bad CSRF redirects 302');
    assertTrue(str_contains($signBadCsrf['headers'], 'Location: /pengesahan'), 'POST /pengesahan/sign with bad CSRF redirects to /pengesahan');

    $signWrongPin = $httpDosen("http://127.0.0.1:{$port}/pengesahan/sign", [
        '_csrf_token' => $signCsrf,
        'doc_id'      => 'DOC-2026-00842',
        'pin'         => '999999',
    ]);
    assertSameValue(302, $signWrongPin['status'], 'POST /pengesahan/sign with wrong PIN redirects 302');
    assertTrue(str_contains($signWrongPin['headers'], 'Location: /pengesahan?id=DOC-2026-00842'), 'POST /pengesahan/sign with wrong PIN redirects back to document Pengesahan PDF');

    // Positive POST /pengesahan/sign with valid 6-digit PIN (123456) on DOC-2026-00842 -> triggers ProsesKriptografi
    $signValidResp = $httpDosen("http://127.0.0.1:{$port}/pengesahan/sign", [
        '_csrf_token' => $signCsrf,
        'doc_id'      => 'DOC-2026-00842',
        'pin_digits'  => ['1', '2', '3', '4', '5', '6'],
    ]);
    assertSameValue(302, $signValidResp['status'], 'Valid POST /pengesahan/sign returns 302');
    assertTrue(str_contains($signValidResp['headers'], 'Location: /pengesahan'), 'Valid POST /pengesahan/sign redirects to /pengesahan');

    // Idempotent replay of POST /pengesahan/sign on already signed DOC-2026-00842
    $signReplayResp = $httpDosen("http://127.0.0.1:{$port}/pengesahan/sign", [
        '_csrf_token' => $signCsrf,
        'doc_id'      => 'DOC-2026-00842',
        'pin'         => '123456',
    ]);
    assertSameValue(302, $signReplayResp['status'], 'Replay POST /pengesahan/sign on already-signed doc returns 302');
    assertTrue(str_contains($signReplayResp['headers'], 'Location: /pengesahan'), 'Replay POST /pengesahan/sign is handled idempotently');

    // Verify DOC-2026-00842 is now SELESAI (100% progress bar on /pelacakan/detail) and downloads decrypted watermarked PDF
    $signedTrackResp = $httpDosen("http://127.0.0.1:{$port}/pelacakan/detail?id=DOC-2026-00842");
    assertSameValue(200, $signedTrackResp['status'], 'GET /pelacakan/detail?id=DOC-2026-00842 after signing returns 200');
    assertTrue(
        str_contains($signedTrackResp['body'], 'width: 100%;')
        && str_contains($signedTrackResp['body'], 'Pengesahan Digital &amp; Finalisasi Kriptografi Selesai'),
        'Signed DOC-2026-00842 shows 100% completed timeline and cryptographic finalization entry'
    );

    $signedDlResp = $httpDosen("http://127.0.0.1:{$port}/dokumen/unduh?id=DOC-2026-00842");
    assertSameValue(200, $signedDlResp['status'], 'Downloading finalized DOC-2026-00842 returns 200');
    assertTrue(
        str_starts_with($signedDlResp['body'], '%PDF-1.4')
        && str_contains($signedDlResp['body'], 'DOC-2026-00842 . Kode:'),
        'Downloaded finalized PDF is decrypted from .enc in memory and contains footer watermark (DESIGN.md §9 & AGENTS.md §6.2)'
    );

    // Bulk Sign (POST /pengesahan/bulk): negative & positive tests
    $bulkEmptyResp = $httpDosen("http://127.0.0.1:{$port}/pengesahan/bulk", [
        '_csrf_token' => $signCsrf,
        'pin'         => '123456',
    ]);
    assertTrue(str_contains($bulkEmptyResp['headers'], 'Location: /pengesahan?mode=bulk'), 'POST /pengesahan/bulk without doc_ids redirects to /pengesahan?mode=bulk');

    $bulkWrongPinResp = $httpDosen("http://127.0.0.1:{$port}/pengesahan/bulk", [
        '_csrf_token' => $signCsrf,
        'doc_ids'     => ['DOC-2026-00839', 'DOC-2026-00779'],
        'pin'         => '000000',
    ]);
    assertTrue(str_contains($bulkWrongPinResp['headers'], 'Location: /pengesahan?mode=bulk&selected=DOC-2026-00839%2CDOC-2026-00779'), 'POST /pengesahan/bulk with wrong PIN preserves selected IDs in redirect');

    $bulkWrongPinPage2Resp = $httpDosen("http://127.0.0.1:{$port}/pengesahan/bulk", [
        '_csrf_token' => $signCsrf,
        'doc_ids'     => ['DOC-2026-00839'],
        'pin'         => '000000',
        'page'        => '2',
        'per_page'    => '5',
        'sort'        => 'asc',
    ]);
    assertTrue(
        str_contains($bulkWrongPinPage2Resp['headers'], 'page=2')
        && str_contains($bulkWrongPinPage2Resp['headers'], 'per_page=5')
        && str_contains($bulkWrongPinPage2Resp['headers'], 'sort=asc'),
        'POST /pengesahan/bulk with wrong PIN preserves page, per_page, and sort in redirect'
    );

    $bulkValidResp = $httpDosen("http://127.0.0.1:{$port}/pengesahan/bulk", [
        '_csrf_token' => $signCsrf,
        'doc_ids'     => ['DOC-2026-00839', 'DOC-2026-00779'],
        'pin'         => '123456',
    ]);
    assertSameValue(302, $bulkValidResp['status'], 'Valid POST /pengesahan/bulk returns 302');
    assertTrue(str_contains($bulkValidResp['headers'], 'Location: /pengesahan'), 'Valid POST /pengesahan/bulk redirects to /pengesahan');

    $bulkSignedDetail = $httpDosen("http://127.0.0.1:{$port}/pelacakan/detail?id=DOC-2026-00839");
    assertTrue(str_contains($bulkSignedDetail['body'], 'width: 100%;'), 'Bulk-signed DOC-2026-00839 transitions to 100% completed SELESAI state');

    // Tolak / Minta Revisi (POST /pengesahan/revisi): negative & positive tests on MENUNGGU TTD document DOC-2026-00695
    $rejectMissingComment = $httpDosen("http://127.0.0.1:{$port}/pengesahan/revisi", [
        '_csrf_token'      => $signCsrf,
        'doc_id'           => 'DOC-2026-00695',
        'revision_title'   => 'Perbaikan Lampiran Presensi',
        'revision_comment' => '',
    ]);
    assertTrue(str_contains($rejectMissingComment['headers'], 'Location: /pengesahan?id=DOC-2026-00695'), 'POST /pengesahan/revisi without comment redirects back to document');
    $reloadedAfterRejectFail = $httpDosen("http://127.0.0.1:{$port}/pengesahan?id=DOC-2026-00695");
    assertTrue(str_contains($reloadedAfterRejectFail['body'], 'value="Perbaikan Lampiran Presensi"'), 'Failed POST /pengesahan/revisi preserves entered revision_title');

    $rejectValidResp = $httpDosen("http://127.0.0.1:{$port}/pengesahan/revisi", [
        '_csrf_token'      => $signCsrf,
        'doc_id'           => 'DOC-2026-00695',
        'revision_title'   => 'Perbaikan Lampiran Presensi',
        'revision_comment' => 'Mohon lampirkan daftar hadir peserta seminar yang telah ditandatangani moderator.',
    ]);
    assertSameValue(302, $rejectValidResp['status'], 'Valid POST /pengesahan/revisi returns 302');
    assertTrue(str_contains($rejectValidResp['headers'], 'Location: /pengesahan'), 'Valid POST /pengesahan/revisi redirects to /pengesahan');

    $rejectedTrackDetail = $httpDosen("http://127.0.0.1:{$port}/pelacakan/detail?id=DOC-2026-00695");
    assertTrue(
        str_contains($rejectedTrackDetail['body'], 'PERLU REVISI')
        && str_contains($rejectedTrackDetail['body'], 'Perbaikan Lampiran Presensi')
        && str_contains($rejectedTrackDetail['body'], 'Mohon lampirkan daftar hadir peserta seminar yang telah ditandatangani moderator.'),
        'Rejected DOC-2026-00695 transitions to PERLU REVISI and displays Dosen revision note in timeline'
    );

    // Live HTTP 5x Wrong PIN Lockout Test (using fresh Dosen session on DOC-2026-00689)
    // Wait: run 5 wrong PIN attempts on current Dosen session against DOC-2026-00689 (still MENUNGGU TTD), then verify 6th attempt with valid PIN 123456 is blocked!
    for ($pinTry = 1; $pinTry <= 5; $pinTry++) {
        $lockTryResp = $httpDosen("http://127.0.0.1:{$port}/pengesahan/sign", [
            '_csrf_token' => $signCsrf,
            'doc_id'      => 'DOC-2026-00689',
            'pin'         => '000000',
        ]);
        assertSameValue(302, $lockTryResp['status'], "Live HTTP wrong PIN attempt #{$pinTry} returns 302");
    }
    $lockedValidTry = $httpDosen("http://127.0.0.1:{$port}/pengesahan/sign", [
        '_csrf_token' => $signCsrf,
        'doc_id'      => 'DOC-2026-00689',
        'pin'         => '123456',
    ]);
    assertTrue(
        str_contains($lockedValidTry['headers'], 'Location: /pengesahan?id=DOC-2026-00689'),
        'Live HTTP 6th attempt even with valid PIN 123456 is rejected after 5x lockout'
    );
    $docAfterLockout = $httpDosen("http://127.0.0.1:{$port}/pelacakan/detail?id=DOC-2026-00689");
    assertTrue(
        str_contains($docAfterLockout['body'], 'MENUNGGU TTD') && !str_contains($docAfterLockout['body'], 'width: 100%;'),
        'Locked-out sign attempt does not finalize DOC-2026-00689'
    );

    // Clean up .enc files created during this test run
    $postTestEncrypted = is_dir($storageEncryptedDir) ? (glob($storageEncryptedDir . '/*.enc') ?: []) : [];
    foreach (array_diff($postTestEncrypted, $preTestEncrypted) as $testEncFile) {
        @unlink($testEncFile);
    }

    $httpDosen("http://127.0.0.1:{$port}/logout");
    @unlink($dosenCookieFile);

    // Logout and login as Admin Jurusan (fresh cookie jar) to test download and /minta + POST /ajukan block
    $httpWithCookie("http://127.0.0.1:{$port}/logout");
    $adminCookieFile = tempnam(sys_get_temp_dir(), 'tandaku_admin_cookie_');
    $httpAdmin = static function (string $url, ?array $postData = null) use ($adminCookieFile): array {
        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_COOKIEJAR      => $adminCookieFile,
            CURLOPT_COOKIEFILE     => $adminCookieFile,
        ];
        if ($postData !== null) {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = http_build_query($postData);
        }
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        return [
            'status'  => $status,
            'headers' => substr((string) $raw, 0, $headerSize),
            'body'    => substr((string) $raw, $headerSize),
        ];
    };
    $adminLoginPage = $httpAdmin("http://127.0.0.1:{$port}/login");
    preg_match('/name="_csrf_token"\s+value="([^"]+)"/', $adminLoginPage['body'], $adminCsrfMatch);
    $adminLoginResp = $httpAdmin("http://127.0.0.1:{$port}/login", [
        '_csrf_token'          => $adminCsrfMatch[1] ?? '',
        'email'                => 'admin@stu.pnj.ac.id',
        'password'             => 'password123',
        'g-recaptcha-response' => 'test-recaptcha-token',
    ]);
    assertTrue(str_contains($adminLoginResp['headers'], 'Location: /dashboard'), 'Admin Jurusan login succeeds');
    $adminDocsResp = $httpAdmin("http://127.0.0.1:{$port}/dokumen");
    assertSameValue(200, $adminDocsResp['status'], 'Admin GET /dokumen returns 200');
    assertTrue(!str_contains($adminDocsResp['body'], 'Ajukan TTD') && !str_contains($adminDocsResp['body'], 'Minta TTD'), 'Admin /dokumen hides Ajukan/Minta buttons');
    $adminDl = $httpAdmin("http://127.0.0.1:{$port}/dokumen/unduh?id=DOC-2026-00798");
    assertSameValue(302, $adminDl['status'], 'Admin Jurusan download attempt is blocked (302)');
    assertTrue(!str_starts_with($adminDl['body'], '%PDF-'), 'Admin Jurusan receives no PDF bytes');
    $adminMinta = $httpAdmin("http://127.0.0.1:{$port}/minta");
    assertTrue(str_contains($adminMinta['headers'], 'Location: /dokumen'), 'Admin GET /minta is blocked and redirects to /dokumen');
    $adminAjukan = $httpAdmin("http://127.0.0.1:{$port}/ajukan");
    assertTrue(str_contains($adminAjukan['headers'], 'Location: /dokumen'), 'Admin GET /ajukan is blocked and redirects to /dokumen');
    $adminAjukanUnduh = $httpAdmin("http://127.0.0.1:{$port}/ajukan/unduh?template=surat-pengantar-magang");
    assertTrue(str_contains($adminAjukanUnduh['headers'], 'Location: /dokumen'), 'Admin GET /ajukan/unduh is blocked and redirects to /dokumen');
    $adminInstant = $httpAdmin("http://127.0.0.1:{$port}/ajukan/instant", [
        '_csrf_token'    => $adminCsrfMatch[1] ?? '',
        'template_title' => 'Surat Pengantar Magang',
    ]);
    assertTrue(str_contains($adminInstant['headers'], 'Location: /dokumen'), 'Admin POST /ajukan/instant is blocked and redirects to /dokumen');
    $adminPostAjukan = $httpAdmin("http://127.0.0.1:{$port}/ajukan", [
        '_csrf_token' => $adminCsrfMatch[1] ?? '',
        'title'       => 'Admin Bypass Attempt',
        'signers'     => ['1'],
    ]);
    assertTrue(str_contains($adminPostAjukan['headers'], 'Location: /dokumen'), 'Admin POST /ajukan is blocked and redirects to /dokumen');
    $adminRevisi = $httpAdmin("http://127.0.0.1:{$port}/revisi");
    assertTrue(str_contains($adminRevisi['headers'], 'Location: /dokumen'), 'Admin GET /revisi is blocked and redirects to /dokumen');
    $adminPostRevisi = $httpAdmin("http://127.0.0.1:{$port}/revisi", [
        '_csrf_token' => $adminCsrfMatch[1] ?? '',
        'rev_id'      => 'REV-8803',
        'doc_id'      => 'DOC-2026-00815',
    ]);
    assertTrue(str_contains($adminPostRevisi['headers'], 'Location: /dokumen'), 'Admin POST /revisi is blocked and redirects to /dokumen');
    $adminPostCatatanRevisi = $httpAdmin("http://127.0.0.1:{$port}/catatan-revisi", [
        '_csrf_token' => $adminCsrfMatch[1] ?? '',
        'rev_id'      => 'REV-8803',
        'doc_id'      => 'DOC-2026-00815',
    ]);
    assertTrue(str_contains($adminPostCatatanRevisi['headers'], 'Location: /dokumen'), 'Admin POST /catatan-revisi is blocked and redirects to /dokumen');

    // Admin Jurusan can view /pemantauan monitoring but is strictly blocked from signing, bulk-signing, or rejecting documents (AGENTS.md §2 & §6.4)
    $adminPemantauan = $httpAdmin("http://127.0.0.1:{$port}/pemantauan");
    assertSameValue(200, $adminPemantauan['status'], 'Admin GET /pemantauan returns 200');
    assertTrue(str_contains($adminPemantauan['body'], 'Pemantauan Berkas Antrean'), 'Admin /pemantauan renders Pemantauan Berkas Antrean');

    // Open-redirect guard on POST /pemantauan/ingatkan with external Referer
    $chOpenRedir = curl_init("http://127.0.0.1:{$port}/pemantauan/ingatkan");
    curl_setopt_array($chOpenRedir, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_COOKIEJAR      => $adminCookieFile,
        CURLOPT_COOKIEFILE     => $adminCookieFile,
        CURLOPT_POST           => true,
        CURLOPT_REFERER        => 'https://evil.example/phish',
        CURLOPT_POSTFIELDS     => http_build_query([
            '_csrf_token' => $adminCsrfMatch[1] ?? '',
            'doc_id'      => 'DOC-2026-00842',
            'doc_title'   => 'Test',
            'signer_name' => 'Dosen',
        ]),
    ]);
    $openRedirRaw = (string) curl_exec($chOpenRedir);
    $openRedirHeaderSize = curl_getinfo($chOpenRedir, CURLINFO_HEADER_SIZE);
    $openRedirHeaders = substr($openRedirRaw, 0, $openRedirHeaderSize);
    curl_close($chOpenRedir);
    assertTrue(
        str_contains($openRedirHeaders, 'Location: /pemantauan') && !str_contains($openRedirHeaders, 'evil.example'),
        'POST /pemantauan/ingatkan rejects external Referer and prevents open redirect'
    );

    $adminSignDetail = $httpAdmin("http://127.0.0.1:{$port}/pengesahan/detail?id=DOC-2026-00842");
    assertSameValue(302, $adminSignDetail['status'], 'Admin GET /pengesahan/detail is blocked (302)');
    assertTrue(str_contains($adminSignDetail['headers'], 'Location: /dokumen'), 'Admin GET /pengesahan/detail redirects to /dokumen');

    $adminPostSign = $httpAdmin("http://127.0.0.1:{$port}/pengesahan/sign", [
        '_csrf_token' => $adminCsrfMatch[1] ?? '',
        'doc_id'      => 'DOC-2026-00842',
        'pin'         => '123456',
    ]);
    assertTrue(str_contains($adminPostSign['headers'], 'Location: /dokumen'), 'Admin POST /pengesahan/sign is blocked and redirects to /dokumen');

    $adminPostBulk = $httpAdmin("http://127.0.0.1:{$port}/pengesahan/bulk", [
        '_csrf_token' => $adminCsrfMatch[1] ?? '',
        'doc_ids'     => ['DOC-2026-00842'],
        'pin'         => '123456',
    ]);
    assertTrue(str_contains($adminPostBulk['headers'], 'Location: /dokumen'), 'Admin POST /pengesahan/bulk is blocked and redirects to /dokumen');

    $adminPostReject = $httpAdmin("http://127.0.0.1:{$port}/pengesahan/revisi", [
        '_csrf_token'      => $adminCsrfMatch[1] ?? '',
        'doc_id'           => 'DOC-2026-00842',
        'revision_title'   => 'Admin Attempt',
        'revision_comment' => 'Admin cannot reject',
    ]);
    assertTrue(str_contains($adminPostReject['headers'], 'Location: /dokumen'), 'Admin POST /pengesahan/revisi is blocked and redirects to /dokumen');

    // Admin Jurusan is blocked from /master-ttd, /master-ttd/ttd, /master-ttd/pin and sidebar hides Master TTD & PIN (AGENTS.md §2)
    $adminMasterGet = $httpAdmin("http://127.0.0.1:{$port}/master-ttd");
    assertSameValue(302, $adminMasterGet['status'], 'Admin GET /master-ttd is blocked (302)');
    assertTrue(str_contains($adminMasterGet['headers'], 'Location: /dashboard'), 'Admin GET /master-ttd redirects to /dashboard');

    $adminMasterPostTtd = $httpAdmin("http://127.0.0.1:{$port}/master-ttd/ttd", [
        '_csrf_token'    => $adminCsrfMatch[1] ?? '',
        'signature_data' => $validPngUri,
        'valid_until'    => $future90,
        'pin'            => '123456',
    ]);
    assertTrue(str_contains($adminMasterPostTtd['headers'], 'Location: /dashboard'), 'Admin POST /master-ttd/ttd is blocked and redirects to /dashboard');

    $adminMasterPostPin = $httpAdmin("http://127.0.0.1:{$port}/master-ttd/pin", [
        '_csrf_token' => $adminCsrfMatch[1] ?? '',
        'old_pin'     => '123456',
        'new_pin'     => '654321',
        'confirm_pin' => '654321',
    ]);
    assertTrue(str_contains($adminMasterPostPin['headers'], 'Location: /dashboard'), 'Admin POST /master-ttd/pin is blocked and redirects to /dashboard');

    $adminDashboardPage = $httpAdmin("http://127.0.0.1:{$port}/dashboard");
    assertTrue(!str_contains($adminDashboardPage['body'], 'href="/master-ttd"'), 'Admin Jurusan sidebar does not render Master TTD & PIN');

    $adminRolesPage = $httpAdmin("http://127.0.0.1:{$port}/peran");
    assertSameValue(200, $adminRolesPage['status'], 'Admin GET /peran returns 200');
    assertTrue(
        (bool) preg_match('/Atur Master TTD &amp; PIN\s*<\/td>\s*<td[^>]*>\s*<span class="matrix-check"[^>]*>✓<\/span>\s*<\/td>\s*<td[^>]*>\s*<span class="matrix-check"[^>]*>✓<\/span>\s*<\/td>\s*<td[^>]*>\s*<span class="matrix-dash"[^>]*>—<\/span>/s', $adminRolesPage['body']),
        'Admin /peran matrix accurately shows Atur Master TTD & PIN allowed for Mahasiswa & Dosen and denied for Admin'
    );

    @unlink($adminCookieFile);

    // 10. Regression test: Dosen-submitted doc -> rejected by Kahim -> Dosen resubmits v2 revision
    Session::start();
    $_SESSION = [];
    $dosenUnitUser = [
        'name'  => 'Dr. Bambang Sutrisno, M.T.',
        'email' => 'dosen@stu.pnj.ac.id',
        'role'  => 'dosen',
    ];
    $kahimUnitUser = [
        'name'  => 'Ahmad Fauzi',
        'email' => 'kahim@stu.pnj.ac.id',
        'role'  => 'mahasiswa_berpangkat',
    ];
    $dosenDoc = Document::recordSubmission($dosenUnitUser, [
        'title'   => 'Proposal Kegiatan Seminar Dosen TIK',
        'signers' => ['5'], // Ahmad Fauzi (Kahim)
        'size'    => '1.4 MB',
    ]);
    assertSameValue('Dosen', $dosenDoc['steps'][0]['actor'] ?? '', 'Dosen submission step 1 actor is Dosen');
    assertTrue(Document::findForSigning($dosenDoc['id'], $dosenUnitUser) === null, 'Dosen cannot sign own submitted doc');
    assertTrue(Document::findForSigning($dosenDoc['id'], $kahimUnitUser) !== null, 'Assigned Kahim can sign Dosen-submitted doc');

    Document::recordReviewerRevisionRequest($kahimUnitUser, $dosenDoc, [
        'rev_id'           => 'REV-9911',
        'revision_title'   => 'Perbaiki Anggaran Seminar',
        'revision_comment' => 'Mohon lampirkan rincian RAB terbaru pada halaman 2.',
    ]);
    $dosenOwnAfterReject = Document::ownDocumentsForUser($dosenUnitUser);
    $foundRejected = null;
    foreach ($dosenOwnAfterReject as $dItem) {
        if ($dItem['id'] === $dosenDoc['id']) {
            $foundRejected = $dItem;
            break;
        }
    }
    assertTrue($foundRejected !== null && $foundRejected['status'] === 'PERLU REVISI', 'Dosen own doc transitions to PERLU REVISI after Kahim rejection');
    assertSameValue('Ajukan Ulang', $foundRejected['action_label'] ?? '', 'Dosen rejected own doc has Ajukan Ulang action');

    $dosenRevTarget = Document::findRevisionForUser('REV-9911', $dosenUnitUser);
    assertTrue($dosenRevTarget !== null && $dosenRevTarget['status'] === 'perlu_revisi', 'Dosen finds REV-9911 in /revisi model');

    $resubmittedDosenRev = Document::recordRevisionSubmission($dosenUnitUser, $dosenRevTarget, [
        'file_name'    => 'Proposal_Seminar_v2.pdf',
        'size'         => '1.6 MB',
        'student_note' => 'RAB halaman 2 sudah diperbarui.',
    ]);
    assertSameValue('selesai', $resubmittedDosenRev['status'] ?? '', 'Dosen v2 revision transitions to selesai (SUDAH REVISI)');
    $foundAfterResubmit = Document::findRevisionForUser('REV-9911', $dosenUnitUser);
    assertTrue(
        $foundAfterResubmit !== null && $foundAfterResubmit['status'] === 'selesai' && $foundAfterResubmit['badge'] === 'SUDAH REVISI',
        'Dosen session-submitted doc revision remains findable as SUDAH REVISI after recordRevisionSubmission'
    );
    $dosenOwnAfterResubmit = Document::ownDocumentsForUser($dosenUnitUser);
    $foundResubmittedDoc = null;
    foreach ($dosenOwnAfterResubmit as $dItem) {
        if ($dItem['id'] === $dosenDoc['id']) {
            $foundResubmittedDoc = $dItem;
            break;
        }
    }
    assertTrue($foundResubmittedDoc !== null && $foundResubmittedDoc['status'] === 'MENUNGGU TTD', 'Dosen doc returns to MENUNGGU TTD after v2 revision submission');
    $_SESSION = [];

    // Clean up only PDF files created during this test run in storage/uploads/
    $postTestUploads = is_dir($storageUploadsDir) ? (glob($storageUploadsDir . '/*.pdf') ?: []) : [];
    foreach (array_diff($postTestUploads, $preTestUploads) as $testCreatedFile) {
        @unlink($testCreatedFile);
    }
} else {
    echo "[WARN] HTTP login skipped (external Google reCAPTCHA unreachable or rejected dummy token).\n";
}

@unlink($cookieFile);

proc_terminate($proc);
proc_close($proc);

echo "\nSUMMARY: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
