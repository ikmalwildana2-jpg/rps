<?php

function rps_dashboard_escape($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function rps_dashboard_url(string $basePath, string $path): string
{
    return rtrim($basePath, '/') . '/' . ltrim($path, '/');
}

function rps_dashboard_date($date): string
{
    $timestamp = is_string($date) ? strtotime($date) : false;
    if ($timestamp === false) {
        return '-';
    }

    $months = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
    ];

    return date('j', $timestamp) . ' ' . $months[(int) date('n', $timestamp)] . ' ' . date('Y', $timestamp);
}

function render_rps_dashboard(array $user, array $rows, string $basePath = ''): void
{
    $role = $user['role'] ?? '';
    $userId = $user['id'] ?? null;
    $userName = $user['nama'] ?? 'Pengguna';

    if ($role === 'dosen') {
        $rows = array_values(array_filter($rows, static function ($row) use ($userId): bool {
            return is_array($row)
                && isset($row['assignedTo'])
                && is_array($row['assignedTo'])
                && in_array($userId, $row['assignedTo'], true);
        }));
    }

    $statusMeta = [
        'draft' => ['label' => 'Draft', 'class' => 'draft'],
        'submitted' => ['label' => 'Menunggu review', 'class' => 'submitted'],
        'approved' => ['label' => 'Disetujui', 'class' => 'approved'],
        'revisi' => ['label' => 'Revisi', 'class' => 'revisi'],
    ];
    $roleCopy = [
        'admin' => 'Kelola kerangka RPS dan akun pengguna.', 
        'dosen' => 'Lengkapi RPS yang ditugaskan kepada Anda.',
        'koops' => 'Review RPS yang diajukan dosen.',
    ];
    $statuses = [];
    foreach ($statusMeta as $status => $meta) {
        $statuses[$status] = [
            'label' => $meta['label'],
            'class' => $meta['class'],
            'count' => 0,
        ];
    }

    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $status = $row['status'] ?? '';
        if (isset($statuses[$status])) {
            $statuses[$status]['count']++;
        }
    }

    usort($rows, static function ($left, $right): int {
        $leftUpdated = is_array($left) ? (string) ($left['updatedAt'] ?? '') : '';
        $rightUpdated = is_array($right) ? (string) ($right['updatedAt'] ?? '') : '';
        return strcmp($rightUpdated, $leftUpdated);
    });
    $recentRows = array_slice($rows, 0, 5);
    $rowCount = count($rows);
    ?>
    <div class="rps-dashboard">
        <div class="rps-dashboard__intro">
            <h1>Halo, <?= rps_dashboard_escape($userName) ?></h1>
            <p><?= rps_dashboard_escape($roleCopy[$role] ?? 'Selamat datang di Dashboard RPS.') ?></p>
        </div>

        <div class="rps-dashboard__stats">
            <?php foreach ($statuses as $status => $meta): ?>
                <a class="rps-card rps-stat-card rps-status--<?= rps_dashboard_escape($meta['class']) ?>"
                   href="<?= rps_dashboard_escape(rps_dashboard_url($basePath, '/rps?status=' . rawurlencode($status))) ?>">
                    <span class="rps-stat-card__count"><?= (int) $meta['count'] ?></span>
                    <span class="rps-stat-card__label"><?= rps_dashboard_escape($meta['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </div>

        <?php if ($role === 'koops' && $statuses['submitted']['count'] > 0): ?>
            <div class="rps-card rps-dashboard__notice">
                <p><?= (int) $statuses['submitted']['count'] ?> RPS menunggu review Anda.</p>
                <a href="<?= rps_dashboard_escape(rps_dashboard_url($basePath, '/rps?status=submitted')) ?>">Mulai review</a>
            </div>
        <?php endif; ?>

        <?php if ($rowCount > 0 && count($statuses) > 1): ?>
            <section class="rps-card rps-dashboard__distribution" aria-labelledby="rps-distribution-title">
                <h2 id="rps-distribution-title">Sebaran status RPS</h2>
                <div class="rps-distribution__items">
                    <?php foreach ($statuses as $meta): ?>
                        <?php if ($meta['count'] > 0): ?>
                            <div class="rps-distribution__item">
                                <div class="rps-distribution__label">
                                    <span><?= rps_dashboard_escape($meta['label']) ?></span>
                                    <span><?= (int) $meta['count'] ?></span>
                                </div>
                                <progress class="rps-progress rps-status--<?= rps_dashboard_escape($meta['class']) ?>"
                                          value="<?= (int) $meta['count'] ?>" max="<?= $rowCount ?>">
                                    <?= (int) $meta['count'] ?> dari <?= $rowCount ?>
                                </progress>
                            </div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <section class="rps-card rps-activity" aria-labelledby="rps-activity-title">
            <h2 id="rps-activity-title">Aktivitas terbaru</h2>
            <?php if (count($recentRows) === 0): ?>
                <p class="rps-activity__empty">Belum ada RPS.</p>
            <?php else: ?>
                <div class="rps-activity__list">
                    <?php foreach ($recentRows as $row): ?>
                        <?php
                        $status = $row['status'] ?? '';
                        $badge = $statusMeta[$status] ?? ['label' => 'Tidak diketahui', 'class' => 'unknown'];
                        $rpsId = (string) ($row['id'] ?? '');
                        $courseName = $row['identitas']['namaMK'] ?? 'RPS tanpa nama mata kuliah';
                        ?>
                        <a class="rps-activity__row"
                           href="<?= rps_dashboard_escape(rps_dashboard_url($basePath, '/rps/' . rawurlencode($rpsId))) ?>">
                            <span class="rps-activity__course">
                                <span class="rps-activity__name"><?= rps_dashboard_escape($courseName) ?></span>
                                <span class="rps-activity__date">Diperbarui <?= rps_dashboard_escape(rps_dashboard_date($row['updatedAt'] ?? null)) ?></span>
                            </span>
                            <span class="rps-badge rps-status--<?= rps_dashboard_escape($badge['class']) ?>">
                                <span class="rps-badge__dot" aria-hidden="true"></span>
                                <?= rps_dashboard_escape($badge['label']) ?>
                            </span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
    <?php
}
