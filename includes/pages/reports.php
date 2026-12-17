<?php
declare(strict_types=1);

/** @var array<string, mixed> $data */
$data = $data ?? [];

$banner = is_array($data['demo_banner'] ?? null) ? $data['demo_banner'] : [
    'badge' => 'DEMO DATA',
    'text' => 'Illustrative environment. No live server is connected.',
    'meta' => 'SNAPSHOT · 24 OCT 2026, 14:32 UTC',
];
$dateRangeLabel = (string)($data['date_range_label'] ?? '18–24 Oct 2026 · Last 7 days');
$stats = is_array($data['stats'] ?? null) ? $data['stats'] : [];
$daily = is_array($data['daily_deployments'] ?? null) ? $data['daily_deployments'] : [];
$dailyTotalLabel = (string)($data['daily_total_label'] ?? '213 deployments · 7 days');
$outcomes = is_array($data['outcomes'] ?? null) ? $data['outcomes'] : [
    'rate_label' => '97.7%',
    'successful' => 210,
    'failed' => 5,
    'total_label' => '215 total',
    'caption' => '213 deployments + 2 captures · active jobs excluded',
];
$history = is_array($data['history'] ?? null) ? $data['history'] : [];
$hostInventory = is_array($data['host_inventory'] ?? null) ? $data['host_inventory'] : [];
$imageUsage = is_array($data['image_usage'] ?? null) ? $data['image_usage'] : [];
$auditHistory = is_array($data['audit_history'] ?? null) ? $data['audit_history'] : [];
$quickExports = is_array($data['quick_exports'] ?? null) ? $data['quick_exports'] : [];
$serverMeta = is_array($data['server_meta'] ?? null) ? $data['server_meta'] : [
    'node' => 'fog-primary',
    'ip' => '10.0.0.1',
    'version' => 'v1.5.10',
    'label' => 'ILLUSTRATIVE SNAPSHOT · NOT CONNECTED',
];

$maxCount = 1;
foreach ($daily as $d) {
    $c = (int)($d['count'] ?? 0);
    if ($c > $maxCount) {
        $maxCount = $c;
    }
}

$succCount = (int)($outcomes['successful'] ?? 210);
$failCount = (int)($outcomes['failed'] ?? 5);
$outSum = max(1, $succCount + $failCount);
$succPct = round(($succCount / $outSum) * 100, 1);
?>
<div class="fr-page" id="reportsPage">
    <?php if ($fog->isDemoMode()): ?>
    <div class="demo-banner">
        <span class="demo-tag"><?= htmlspecialchars((string)$banner['badge'], ENT_QUOTES, 'UTF-8') ?></span>
        <span><?= htmlspecialchars((string)$banner['text'], ENT_QUOTES, 'UTF-8') ?></span>
        <span class="demo-time"><?= htmlspecialchars((string)$banner['meta'], ENT_QUOTES, 'UTF-8') ?></span>
    </div>
    <?php endif; ?>

    <div class="page-header">
        <div>
            <h1 class="page-title">Reports</h1>
            <p class="page-subtitle">Deployment performance, task outcomes and operational history.</p>
        </div>
        <div class="header-buttons">
            <button type="button" class="btn btn-secondary" id="btnScheduleReport">
                <svg width="14" height="14" viewBox="0 0 14 14" fill="none"><path d="M7 2.333v7.584m0-7.584L4.667 4.667M7 2.333l2.333 2.334M2.333 11.667h9.334" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                <span>Schedule report</span>
            </button>
            <button type="button" class="btn btn-primary" id="btnExportReport">
                <svg width="14" height="14" viewBox="0 0 14 14" fill="none"><path d="M7 9.917V2.333m0 7.584L4.667 7.583M7 9.917l2.333-2.334M2.333 11.667h9.334" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                <span>Export report</span>
            </button>
        </div>
    </div>

    <div class="fr-feedback" id="reportsFeedback" hidden></div>

    <div class="fr-toolbar">
        <div class="fr-tabs" role="tablist">
            <button type="button" class="fr-tab is-active" data-tab="overview">Deployment overview</button>
            <button type="button" class="fr-tab" data-tab="inventory">Host inventory</button>
            <button type="button" class="fr-tab" data-tab="images">Image usage</button>
            <button type="button" class="fr-tab" data-tab="audit">Audit history</button>
        </div>
        <div class="fr-range-pill fg-mono"><?= htmlspecialchars($dateRangeLabel, ENT_QUOTES, 'UTF-8') ?></div>
    </div>

    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-label">Deployments</div>
            <div class="stat-value"><?= htmlspecialchars((string)($stats['deployments'] ?? '213'), ENT_QUOTES, 'UTF-8') ?></div>
            <div class="stat-sub is-accent"><?= htmlspecialchars((string)($stats['deployments_delta'] ?? '+18% vs previous 7 days'), ENT_QUOTES, 'UTF-8') ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Task success rate</div>
            <div class="stat-value"><?= htmlspecialchars((string)($stats['success_rate'] ?? '97.7%'), ENT_QUOTES, 'UTF-8') ?></div>
            <div class="stat-sub is-accent"><?= htmlspecialchars((string)($stats['success_sub'] ?? '210 of 215 tasks successful'), ENT_QUOTES, 'UTF-8') ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Average deploy time</div>
            <div class="stat-value"><?= htmlspecialchars((string)($stats['avg_deploy_time'] ?? '14m 12s'), ENT_QUOTES, 'UTF-8') ?></div>
            <div class="stat-sub is-accent"><?= htmlspecialchars((string)($stats['avg_deploy_sub'] ?? '1m 05s faster than prior period'), ENT_QUOTES, 'UTF-8') ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Data transferred</div>
            <div class="stat-value"><?= htmlspecialchars((string)($stats['data_transferred'] ?? '8.2 TB'), ENT_QUOTES, 'UTF-8') ?></div>
            <div class="stat-sub"><?= htmlspecialchars((string)($stats['data_transferred_sub'] ?? 'Deployment and capture traffic'), ENT_QUOTES, 'UTF-8') ?></div>
        </div>
    </div>

    <div class="fr-tab-panel is-active" data-panel="overview">
        <div class="fr-charts-grid">
            <div class="card">
                <div class="card-header">
                    <span class="card-title">Daily deployments</span>
                    <span class="mono-meta"><?= htmlspecialchars($dailyTotalLabel, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <div class="fr-chart-body">
                    <div class="fr-chart-area">
                        <div class="fr-y-axis fg-mono">
                            <span><?= $maxCount ?></span>
                            <span><?= (int)round($maxCount / 2) ?></span>
                            <span>0</span>
                        </div>
                        <div class="fr-bars-wrap">
                            <?php foreach ($daily as $bar): ?>
                                <?php
                                $cnt = (int)($bar['count'] ?? 0);
                                $pct = (int)round(($cnt / $maxCount) * 100);
                                $isHi = !empty($bar['highlight']);
                                ?>
                                <div class="fr-bar-col">
                                    <span class="fr-bar-val fg-mono"><?= $cnt ?></span>
                                    <div class="fr-bar-track">
                                        <div class="fr-bar-fill <?= $isHi ? 'is-highlight' : '' ?>" style="height: <?= $pct ?>%;"></div>
                                    </div>
                                    <span class="fr-bar-lbl fg-mono"><?= htmlspecialchars((string)($bar['label'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="fr-chart-foot">Unicast and multicast deployments · all storage groups · UTC</div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <span class="card-title">Task outcomes</span>
                    <span class="mono-meta"><?= htmlspecialchars((string)($outcomes['total_label'] ?? '215 total'), ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <div class="fr-outcomes-body">
                    <div class="fr-outcomes-top">
                        <div>
                            <div class="fr-outcome-pct"><?= htmlspecialchars((string)($outcomes['rate_label'] ?? '97.7%'), ENT_QUOTES, 'UTF-8') ?></div>
                            <div class="fr-outcome-kicker">TASK SUCCESS</div>
                        </div>
                        <div class="fr-outcome-counts">
                            <div class="fr-outcome-item">
                                <span class="dot dot-primary"></span>
                                <span>Successful</span>
                                <strong class="fg-mono"><?= $succCount ?></strong>
                            </div>
                            <div class="fr-outcome-item">
                                <span class="dot dot-warn"></span>
                                <span>Failed</span>
                                <strong class="fg-mono"><?= $failCount ?></strong>
                            </div>
                        </div>
                    </div>
                    <div class="fr-outcome-bar">
                        <span class="fr-outcome-ok" style="width: <?= $succPct ?>%;"></span>
                    </div>
                    <div class="fr-outcome-caption"><?= htmlspecialchars((string)($outcomes['caption'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <span class="card-title">Deployment history</span>
                <a href="?page=tasks" class="link-primary">View all <?= htmlspecialchars((string)($stats['deployments'] ?? '213'), ENT_QUOTES, 'UTF-8') ?> deployments ↗</a>
            </div>
            <div class="fi-table-wrap">
                <table class="fi-table">
                    <thead>
                        <tr>
                            <th>Host</th>
                            <th>Group</th>
                            <th>Image</th>
                            <th>Completed (UTC)</th>
                            <th>Duration</th>
                            <th>Result</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($history)): ?>
                            <tr><td colspan="6" class="col-muted">No completed deployment records available.</td></tr>
                        <?php else: ?>
                            <?php foreach ($history as $row): ?>
                                <tr>
                                    <td class="fi-td-name fg-mono"><?= htmlspecialchars((string)($row['host'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars((string)($row['group'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="fg-mono fi-td-mono"><?= htmlspecialchars((string)($row['image'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="fg-mono fi-td-mono"><?= htmlspecialchars((string)($row['completed'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="fg-mono fi-td-mono"><?= htmlspecialchars((string)($row['duration'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td>
                                        <span class="fg-badge fg-badge--deploying">
                                            <span class="fg-badge-dot"></span>
                                            <?= htmlspecialchars((string)($row['result'] ?? 'Success'), ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="fr-tab-panel" data-panel="inventory" hidden>
        <div class="card">
            <div class="card-header">
                <span class="card-title">Host inventory report</span>
                <span class="mono-meta"><?= count($hostInventory) ?> entries</span>
            </div>
            <div class="fi-table-wrap">
                <table class="fi-table">
                    <thead>
                        <tr>
                            <th>Host</th>
                            <th>MAC</th>
                            <th>IP address</th>
                            <th>OS</th>
                            <th>Assigned image</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($hostInventory as $hi): ?>
                            <tr>
                                <td class="fi-td-name fg-mono"><?= htmlspecialchars((string)($hi['host'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="fg-mono fi-td-mono"><?= htmlspecialchars((string)($hi['mac'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="fg-mono fi-td-mono"><?= htmlspecialchars((string)($hi['ip'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars((string)($hi['os'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="fg-mono fi-td-mono"><?= htmlspecialchars((string)($hi['image'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="fr-tab-panel" data-panel="images" hidden>
        <div class="card">
            <div class="card-header">
                <span class="card-title">Image usage summary</span>
                <span class="mono-meta"><?= count($imageUsage) ?> images</span>
            </div>
            <div class="fi-table-wrap">
                <table class="fi-table">
                    <thead>
                        <tr>
                            <th>Image</th>
                            <th>OS</th>
                            <th>Size</th>
                            <th>Deployments</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($imageUsage as $iu): ?>
                            <tr>
                                <td class="fi-td-name fg-mono"><?= htmlspecialchars((string)($iu['image'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars((string)($iu['os'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="fg-mono fi-td-mono"><?= htmlspecialchars((string)($iu['size'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="fg-mono fi-td-mono"><?= (int)($iu['deployments'] ?? 0) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="fr-tab-panel" data-panel="audit" hidden>
        <div class="card">
            <div class="card-header">
                <span class="card-title">Operational audit log</span>
                <span class="mono-meta"><?= count($auditHistory) ?> events</span>
            </div>
            <div class="fi-table-wrap">
                <table class="fi-table">
                    <thead>
                        <tr>
                            <th>Timestamp (UTC)</th>
                            <th>User</th>
                            <th>Action</th>
                            <th>Target</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($auditHistory as $ah): ?>
                            <tr>
                                <td class="fg-mono fi-td-mono"><?= htmlspecialchars((string)($ah['time'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="fi-td-name fg-mono"><?= htmlspecialchars((string)($ah['actor'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars((string)($ah['action'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="fg-mono fi-td-mono"><?= htmlspecialchars((string)($ah['target'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="fr-exports-grid">
        <button type="button" class="fr-export-card" data-export="Host inventory CSV">
            <span class="fr-export-title">Host inventory</span>
            <span class="fr-export-csv fg-mono">CSV ↗</span>
            <span class="fr-export-sub"><?= htmlspecialchars((string)($quickExports['host_inventory_sub'] ?? 'Hardware, network and group assignments'), ENT_QUOTES, 'UTF-8') ?></span>
        </button>
        <button type="button" class="fr-export-card" data-export="Image usage CSV">
            <span class="fr-export-title">Image usage</span>
            <span class="fr-export-csv fg-mono">CSV ↗</span>
            <span class="fr-export-sub"><?= htmlspecialchars((string)($quickExports['image_usage_sub'] ?? 'Deployment frequency and storage footprint'), ENT_QUOTES, 'UTF-8') ?></span>
        </button>
        <button type="button" class="fr-export-card" data-export="Task failures CSV">
            <span class="fr-export-title">Task failures</span>
            <span class="fr-export-csv fg-mono">CSV ↗</span>
            <span class="fr-export-sub"><?= htmlspecialchars((string)($quickExports['task_failures_sub'] ?? '5 failed tasks to investigate this week'), ENT_QUOTES, 'UTF-8') ?></span>
        </button>
    </div>

    <div class="tasks-footer-meta">
        <span><?= htmlspecialchars((string)($serverMeta['node'] ?? 'fog-primary'), ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars((string)($serverMeta['ip'] ?? '10.0.0.1'), ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars((string)($serverMeta['version'] ?? 'v1.5.10'), ENT_QUOTES, 'UTF-8') ?></span>
        <span><?= htmlspecialchars((string)($serverMeta['label'] ?? 'ILLUSTRATIVE SNAPSHOT · NOT CONNECTED'), ENT_QUOTES, 'UTF-8') ?></span>
    </div>
</div>

<script>
(function() {
    const tabs = document.querySelectorAll('.fr-tab');
    const panels = document.querySelectorAll('.fr-tab-panel');
    const feedback = document.getElementById('reportsFeedback');

    function showNotice(msg) {
        if (!feedback) return;
        feedback.hidden = false;
        feedback.textContent = msg;
    }

    tabs.forEach((tab) => {
        tab.addEventListener('click', () => {
            const target = tab.getAttribute('data-tab');
            tabs.forEach((t) => t.classList.toggle('is-active', t === tab));
            panels.forEach((p) => {
                const match = p.getAttribute('data-panel') === target;
                p.hidden = !match;
                p.classList.toggle('is-active', match);
            });
        });
    });

    // ?tab=audit apod. otevře rovnou danou záložku
    const wantTab = new URLSearchParams(location.search).get('tab');
    if (wantTab) document.querySelector(`.fr-tab[data-tab="${CSS.escape(wantTab)}"]`)?.click();

    document.getElementById('btnScheduleReport')?.addEventListener('click', () => {
        window.FogUI.openModal({
            title: 'Plánované reporty',
            html: '<p class="fx-confirm-text">FOG API neumí posílat reporty e-mailem. Report si stáhněte tlačítkem <strong>Export report</strong> (CSV), nebo použijte vestavěné reporty FOG (Report Management) přímo na FOG serveru.</p>',
        });
    });
})();
</script>