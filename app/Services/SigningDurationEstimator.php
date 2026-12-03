<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;
use Throwable;

class SigningDurationEstimator
{
    public const DEFAULT_SLA_HOURS = 72.0;

    /**
     * Format durasi jam ke label bahasa Indonesia yang mudah dibaca.
     */
    public static function formatDuration(float $hours, bool $withPrefix = true): string
    {
        $safeHours = max(0.0, $hours);
        $prefix = $withPrefix ? '± ' : '';

        if ($safeHours < 1.0) {
            return $prefix . '< 1 Jam';
        }

        if ($safeHours < 24.0) {
            $roundedHours = min(23, max(1, (int) round($safeHours)));
            return $prefix . $roundedHours . ' Jam';
        }

        $days = $safeHours / 24.0;
        return $prefix . number_format($days, 1, ',', '.') . ' Hari';
    }

    /**
     * Format durasi jam ke versi ringkas untuk chip/dropdown UI.
     */
    public static function formatShort(float $hours): string
    {
        $safeHours = max(0.0, $hours);

        if ($safeHours < 1.0) {
            return '~<1j';
        }

        if ($safeHours < 24.0) {
            $roundedHours = min(23, max(1, (int) round($safeHours)));
            return '~' . $roundedHours . 'j';
        }

        $days = $safeHours / 24.0;
        return '~' . number_format($days, 1, ',', '.') . 'h';
    }

    /**
     * Hitung estimasi durasi TTD per user secara batch (fallback: user_history -> stage_history -> default_sla).
     *
     * @param array<int, int|string> $userIds
     * @param array<int, string> $stageByUser
     * @return array<int, array{avg_hours: float, avg_days: float, sample_count: int, source: string, label: string, short_label: string, basis_text: string}>
     */
    public static function estimateMapForUsers(array $userIds, array $stageByUser = []): array
    {
        $cleanIds = [];
        foreach ($userIds as $rawId) {
            $uid = (int) $rawId;
            if ($uid > 0 && !in_array($uid, $cleanIds, true)) {
                $cleanIds[] = $uid;
            }
        }

        if (empty($cleanIds)) {
            return [];
        }

        $normalizedStages = [];
        foreach ($stageByUser as $rawUid => $rawStage) {
            $uid = (int) $rawUid;
            $stageName = trim((string) $rawStage);
            if ($uid > 0 && $stageName !== '') {
                $normalizedStages[$uid] = $stageName;
            }
        }

        $db = Database::getConnection();
        if (!$db) {
            $fallbackMap = [];
            foreach ($cleanIds as $uid) {
                $fallbackMap[$uid] = self::buildDefaultEntry();
            }
            return $fallbackMap;
        }

        $userStats = [];
        $stageStats = [];

        try {
            $startExpr = self::stepStartSqlExpression($db);

            $userPlaceholders = [];
            $userParams = [];
            foreach ($cleanIds as $idx => $uid) {
                $ph = ':uid_' . $idx;
                $userPlaceholders[] = $ph;
                $userParams[$ph] = $uid;
            }
            $userInSql = implode(', ', $userPlaceholders);

            $userStmt = $db->prepare("
                SELECT
                    ss.assigned_user_id AS user_id,
                    AVG(GREATEST(0, EXTRACT(EPOCH FROM (ss.acted_at - {$startExpr})) / 3600.0)) AS avg_hours,
                    COUNT(*) AS sample_count
                FROM signing_steps ss
                JOIN documents d ON d.id = ss.document_id
                WHERE ss.status = 'completed'
                  AND ss.acted_at IS NOT NULL
                  AND ss.assigned_user_id IN ({$userInSql})
                GROUP BY ss.assigned_user_id
            ");
            foreach ($userParams as $ph => $uid) {
                $userStmt->bindValue($ph, $uid, PDO::PARAM_INT);
            }
            $userStmt->execute();
            foreach ($userStmt->fetchAll() as $row) {
                $uid = (int) ($row['user_id'] ?? 0);
                if ($uid > 0) {
                    $userStats[$uid] = [
                        'avg_hours'    => max(0.0, (float) ($row['avg_hours'] ?? 0.0)),
                        'sample_count' => max(0, (int) ($row['sample_count'] ?? 0)),
                    ];
                }
            }

            // Kumpulkan stage_name yang perlu fallback (user tanpa riwayat selesai)
            $neededStages = [];
            foreach ($cleanIds as $uid) {
                $hasUserHistory = isset($userStats[$uid]) && $userStats[$uid]['sample_count'] >= 1;
                if (!$hasUserHistory && isset($normalizedStages[$uid])) {
                    $stageKey = mb_strtolower($normalizedStages[$uid], 'UTF-8');
                    $neededStages[$stageKey] = $stageKey;
                }
            }

            if (!empty($neededStages)) {
                $stagePlaceholders = [];
                $stageParams = [];
                $sIdx = 0;
                foreach ($neededStages as $stageKey) {
                    $ph = ':stage_' . $sIdx++;
                    $stagePlaceholders[] = $ph;
                    $stageParams[$ph] = $stageKey;
                }
                $stageInSql = implode(', ', $stagePlaceholders);

                $stageStmt = $db->prepare("
                    SELECT
                        LOWER(TRIM(ss.stage_name)) AS stage_key,
                        AVG(GREATEST(0, EXTRACT(EPOCH FROM (ss.acted_at - {$startExpr})) / 3600.0)) AS avg_hours,
                        COUNT(*) AS sample_count
                    FROM signing_steps ss
                    JOIN documents d ON d.id = ss.document_id
                    WHERE ss.status = 'completed'
                      AND ss.acted_at IS NOT NULL
                      AND LOWER(TRIM(ss.stage_name)) IN ({$stageInSql})
                    GROUP BY LOWER(TRIM(ss.stage_name))
                ");
                foreach ($stageParams as $ph => $val) {
                    $stageStmt->bindValue($ph, $val, PDO::PARAM_STR);
                }
                $stageStmt->execute();
                foreach ($stageStmt->fetchAll() as $row) {
                    $sKey = (string) ($row['stage_key'] ?? '');
                    if ($sKey !== '') {
                        $stageStats[$sKey] = [
                            'avg_hours'    => max(0.0, (float) ($row['avg_hours'] ?? 0.0)),
                            'sample_count' => max(0, (int) ($row['sample_count'] ?? 0)),
                        ];
                    }
                }
            }
        } catch (Throwable) {
            // Gunakan fallback default SLA bila query gagal
        }

        $result = [];
        foreach ($cleanIds as $uid) {
            if (isset($userStats[$uid]) && $userStats[$uid]['sample_count'] >= 1) {
                $avgHours = round($userStats[$uid]['avg_hours'], 2);
                $sampleCount = $userStats[$uid]['sample_count'];
                $result[$uid] = [
                    'avg_hours'    => $avgHours,
                    'avg_days'     => round($avgHours / 24.0, 2),
                    'sample_count' => $sampleCount,
                    'source'       => 'user_history',
                    'label'        => self::formatDuration($avgHours, true),
                    'short_label'  => self::formatShort($avgHours),
                    'basis_text'   => "Berdasarkan {$sampleCount} riwayat TTD selesai",
                ];
                continue;
            }

            $rawStage = $normalizedStages[$uid] ?? '';
            $stageKey = $rawStage !== '' ? mb_strtolower($rawStage, 'UTF-8') : '';
            if ($stageKey !== '' && isset($stageStats[$stageKey]) && $stageStats[$stageKey]['sample_count'] >= 1) {
                $avgHours = round($stageStats[$stageKey]['avg_hours'], 2);
                $sampleCount = $stageStats[$stageKey]['sample_count'];
                $result[$uid] = [
                    'avg_hours'    => $avgHours,
                    'avg_days'     => round($avgHours / 24.0, 2),
                    'sample_count' => $sampleCount,
                    'source'       => 'stage_history',
                    'label'        => self::formatDuration($avgHours, true),
                    'short_label'  => self::formatShort($avgHours),
                    'basis_text'   => "Berdasarkan {$sampleCount} riwayat tahap {$rawStage}",
                ];
                continue;
            }

            $result[$uid] = self::buildDefaultEntry();
        }

        return $result;
    }

    /**
     * Estimasi durasi TTD untuk satu pengguna.
     *
     * @return array{avg_hours: float, avg_days: float, sample_count: int, source: string, label: string, short_label: string, basis_text: string}
     */
    public static function estimateForUser(int $userId, ?string $stageName = null): array
    {
        if ($userId <= 0) {
            return self::buildDefaultEntry();
        }

        $stageMap = ($stageName !== null && trim($stageName) !== '')
            ? [$userId => trim($stageName)]
            : [];
        $map = self::estimateMapForUsers([$userId], $stageMap);

        return $map[$userId] ?? self::buildDefaultEntry();
    }

    /**
     * Hitung estimasi total durasi untuk daftar penandatangan (sequential/berjenjang = jumlah, paralel = maksimum).
     *
     * @param array<int, int|string> $userIds
     * @return array{total_hours: float, total_days: float, label: string, source_summary: string}
     */
    public static function estimateTotalForSigners(array $userIds, string $flowMode = 'sequential'): array
    {
        $cleanIds = [];
        foreach ($userIds as $rawId) {
            $uid = (int) $rawId;
            if ($uid > 0 && !in_array($uid, $cleanIds, true)) {
                $cleanIds[] = $uid;
            }
        }

        if (empty($cleanIds)) {
            return [
                'total_hours'    => 0.0,
                'total_days'     => 0.0,
                'label'          => '± 0 Jam',
                'source_summary' => 'Belum ada penandatangan dipilih',
            ];
        }

        $map = self::estimateMapForUsers($cleanIds);
        $modeNorm = strtolower(trim($flowMode));
        $isParallel = in_array($modeNorm, ['parallel', 'paralel'], true);

        $hoursList = [];
        $histCount = 0;
        $stageCount = 0;
        $slaCount = 0;

        foreach ($cleanIds as $uid) {
            $entry = $map[$uid] ?? self::buildDefaultEntry();
            $hoursList[] = (float) $entry['avg_hours'];
            if ($entry['source'] === 'user_history') {
                $histCount++;
            } elseif ($entry['source'] === 'stage_history') {
                $stageCount++;
            } else {
                $slaCount++;
            }
        }

        $totalHours = $isParallel ? max($hoursList) : array_sum($hoursList);
        $totalHours = round(max(0.0, $totalHours), 2);
        $totalDays = round($totalHours / 24.0, 2);

        $totalSigners = count($cleanIds);
        if ($histCount === $totalSigners) {
            $sourceSummary = "Berdasarkan riwayat TTD {$histCount} penandatangan";
        } elseif ($slaCount === $totalSigners) {
            $sourceSummary = 'Berdasarkan standar SLA prodi (3 Hari per tahap)';
        } else {
            $actualCount = $histCount + $stageCount;
            $sourceSummary = "Kombinasi {$actualCount} estimasi riwayat & {$slaCount} standar SLA prodi";
        }

        return [
            'total_hours'    => $totalHours,
            'total_days'     => $totalDays,
            'label'          => self::formatDuration($totalHours, true),
            'source_summary' => $sourceSummary,
        ];
    }

    /**
     * Hitung rata-rata durasi tunggu murni per tahap (hanya langkah completed/active/revision, tanpa pending).
     *
     * @return array<int, array{stage: string, avg_hours: float, avg_days: float, step_count: int, duration_label: string}>
     */
    public static function stageWaitAverages(?string $prodiScope = null): array
    {
        $db = Database::getConnection();
        if (!$db) {
            return [];
        }

        $scopedProdi = $prodiScope !== null ? trim($prodiScope) : null;
        if ($scopedProdi !== null && $scopedProdi === '') {
            return [];
        }

        try {
            $startExpr = self::stepStartSqlExpression($db);

            if ($scopedProdi !== null) {
                $stmt = $db->prepare("
                    SELECT
                        ss.stage_name,
                        COALESCE(AVG(GREATEST(0, EXTRACT(EPOCH FROM (COALESCE(ss.acted_at, CURRENT_TIMESTAMP) - {$startExpr})) / 3600.0)), 0) AS avg_hours,
                        COUNT(*) AS step_count
                    FROM signing_steps ss
                    JOIN documents d ON d.id = ss.document_id
                    JOIN users owner_u ON owner_u.id = d.owner_user_id
                    WHERE ss.status IN ('completed', 'active', 'revision')
                      AND LOWER(TRIM(COALESCE(owner_u.prodi, ''))) = LOWER(TRIM(:prodi))
                    GROUP BY ss.stage_name
                    ORDER BY avg_hours DESC, ss.stage_name ASC
                ");
                $stmt->execute([':prodi' => $scopedProdi]);
            } else {
                $stmt = $db->prepare("
                    SELECT
                        ss.stage_name,
                        COALESCE(AVG(GREATEST(0, EXTRACT(EPOCH FROM (COALESCE(ss.acted_at, CURRENT_TIMESTAMP) - {$startExpr})) / 3600.0)), 0) AS avg_hours,
                        COUNT(*) AS step_count
                    FROM signing_steps ss
                    JOIN documents d ON d.id = ss.document_id
                    WHERE ss.status IN ('completed', 'active', 'revision')
                    GROUP BY ss.stage_name
                    ORDER BY avg_hours DESC, ss.stage_name ASC
                ");
                $stmt->execute();
            }

            $rows = $stmt->fetchAll();
            $results = [];
            foreach ($rows as $row) {
                $avgHours = round(max(0.0, (float) ($row['avg_hours'] ?? 0.0)), 2);
                $results[] = [
                    'stage'          => (string) ($row['stage_name'] ?? ''),
                    'avg_hours'      => $avgHours,
                    'avg_days'       => round($avgHours / 24.0, 2),
                    'step_count'     => max(0, (int) ($row['step_count'] ?? 0)),
                    'duration_label' => self::formatDuration($avgHours, false),
                ];
            }

            return $results;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Hitung rata-rata durasi TTD selesai per dosen penandatangan.
     *
     * @return array<int, array{user_id: int, name: string, prodi: string, position: string, completed_count: int, avg_hours: float, avg_days: float, duration_label: string}>
     */
    public static function signerAverages(?string $prodiScope = null, ?int $limit = null): array
    {
        $db = Database::getConnection();
        if (!$db) {
            return [];
        }

        $scopedProdi = $prodiScope !== null ? trim($prodiScope) : null;
        if ($scopedProdi !== null && $scopedProdi === '') {
            return [];
        }

        $safeLimit = ($limit !== null && $limit > 0) ? min(1000, $limit) : null;

        try {
            $startExpr = self::stepStartSqlExpression($db);
            $scopeJoin = $scopedProdi !== null
                ? 'JOIN users owner_u ON owner_u.id = d.owner_user_id'
                : '';
            $scopeWhere = $scopedProdi !== null
                ? "AND LOWER(TRIM(COALESCE(owner_u.prodi, ''))) = LOWER(TRIM(:prodi))"
                : '';
            $limitClause = $safeLimit !== null ? 'LIMIT :limit' : '';

            $stmt = $db->prepare("
                SELECT
                    signer.id AS user_id,
                    signer.name,
                    COALESCE(signer.prodi, '') AS prodi,
                    COALESCE(pos.position_name, '') AS position,
                    COUNT(*) AS completed_count,
                    AVG(GREATEST(0, EXTRACT(EPOCH FROM (ss.acted_at - {$startExpr})) / 3600.0)) AS avg_hours
                FROM signing_steps ss
                JOIN documents d ON d.id = ss.document_id
                JOIN users signer ON signer.id = ss.assigned_user_id
                {$scopeJoin}
                LEFT JOIN LATERAL (
                    SELECT up.position_name
                    FROM user_positions up
                    WHERE up.user_id = signer.id
                    ORDER BY
                        (up.valid_from <= CURRENT_DATE AND up.valid_until >= CURRENT_DATE) DESC,
                        up.valid_until DESC,
                        up.id DESC
                    LIMIT 1
                ) pos ON TRUE
                WHERE ss.status = 'completed'
                  AND ss.acted_at IS NOT NULL
                  AND signer.role = 'dosen'
                  {$scopeWhere}
                GROUP BY signer.id, signer.name, signer.prodi, pos.position_name
                ORDER BY avg_hours ASC, completed_count DESC, signer.name ASC
                {$limitClause}
            ");

            if ($scopedProdi !== null) {
                $stmt->bindValue(':prodi', $scopedProdi, PDO::PARAM_STR);
            }
            if ($safeLimit !== null) {
                $stmt->bindValue(':limit', $safeLimit, PDO::PARAM_INT);
            }
            $stmt->execute();

            $rows = $stmt->fetchAll();
            $results = [];
            foreach ($rows as $row) {
                $avgHours = round(max(0.0, (float) ($row['avg_hours'] ?? 0.0)), 2);
                $results[] = [
                    'user_id'         => (int) ($row['user_id'] ?? 0),
                    'name'            => (string) ($row['name'] ?? ''),
                    'prodi'           => (string) ($row['prodi'] ?? ''),
                    'position'        => (string) ($row['position'] ?? ''),
                    'completed_count' => max(0, (int) ($row['completed_count'] ?? 0)),
                    'avg_hours'       => $avgHours,
                    'avg_days'        => round($avgHours / 24.0, 2),
                    'duration_label'  => self::formatDuration($avgHours, false),
                ];
            }

            return $results;
        } catch (Throwable) {
            return [];
        }
    }

    private static function buildDefaultEntry(): array
    {
        $avgHours = self::DEFAULT_SLA_HOURS;
        return [
            'avg_hours'    => $avgHours,
            'avg_days'     => round($avgHours / 24.0, 2),
            'sample_count' => 0,
            'source'       => 'default_sla',
            'label'        => self::formatDuration($avgHours, true),
            'short_label'  => self::formatShort($avgHours),
            'basis_text'   => 'Estimasi standar SLA prodi (belum ada riwayat TTD)',
        ];
    }

    private static function stepStartSqlExpression(PDO $db): string
    {
        try {
            $hasCol = (bool) $db->query("
                SELECT 1
                FROM information_schema.columns
                WHERE table_schema = 'public'
                  AND table_name = 'signing_steps'
                  AND column_name = 'activated_at'
            ")->fetchColumn();
            return $hasCol ? 'COALESCE(ss.activated_at, d.submitted_at)' : 'd.submitted_at';
        } catch (Throwable) {
            return 'd.submitted_at';
        }
    }
}
