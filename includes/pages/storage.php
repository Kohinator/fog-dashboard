<?php
declare(strict_types=1);

/** @var array<string, mixed> $data */
$data = $data ?? [];

$showBanner = $fog->isDemoMode();
$banner = is_array($data['demo_banner'] ?? null) ? $data['demo_banner'] : [
    'badge' => 'DEMO DATA',
    'text' => 'Illustrative environment. No live server is connected.',
    'meta' => 'SNAPSHOT · 24 OCT 2026, 14:32 UTC',
];
$stats = is_array($data['stats'] ?? null) ? $data['stats'] : [];
$nodes = is_array($data['nodes'] ?? null) ? $data['nodes'] : [];
$storageGroups = is_array($data['storage_groups'] ?? null) ? $data['storage_groups'] : [];
$services = is_array($data['services'] ?? null) ? $data['services'] : [];
$servicesFooter = (string)($data['services_footer'] ?? 'Last sample · 14:32 UTC');
$disk = is_array($data['disk_allocation'] ?? null) ? $data['disk_allocation'] : [
    'title' => 'fog-primary · disk allocation',
    'images_gb' => 684,
    'snapins_gb' => 94,
    'other_gb' => 502,
    'free_gb' => 720,
    'total_gb' => 2000,
];
$notice = is_array($data['replication_notice'] ?? null) ? $data['replication_notice'] : [
    'title' => 'Replication is scheduled',
    'text' => 'Win11-Library-24H2 is waiting to replicate to fog-edge. Next cycle 14:45 UTC.',
];
$serverMeta = is_array($data['server_meta'] ?? null) ? $data['server_meta'] : [
    'node' => 'fog-primary',
    'ip' => '10.0.0.1',
    'version' => 'v1.5.10',
    'label' => 'ILLUSTRATIVE SNAPSHOT · NOT CONNECTED',
];

$totalGb = max(1.0, (float)($disk['total_gb'] ?? 2000));
$imagesPct = min(100.0, max(0.0, ((float)($disk['images_gb'] ?? 0) / $totalGb) * 100));
$snapinsPct = min(100.0, max(0.0, ((float)($disk['snapins_gb'] ?? 0) / $totalGb) * 100));
$otherPct = min(100.0, max(0.0, ((float)($disk['other_gb'] ?? 0) / $totalGb) * 100));
?>
<div class="fs-page">
    <?php if ($showBanner): ?>
    <div class="demo-banner">
        <span class="demo-tag"><?= htmlspecialchars((string)$banner['badge'], ENT_QUOTES, 'UTF-8') ?></span>
        <span><?= htmlspecialchars((string)$banner['text'], ENT_QUOTES, 'UTF-8') ?></span>
        <span class="demo-time"><?= htmlspecialchars((string)$banner['meta'], ENT_QUOTES, 'UTF-8') ?></span>
    </div>
    <?php endif; ?>

    <div class="page-header">
        <div>
            <h1 class="page-title">Storage</h1>
            <p class="page-subtitle">Storage nodes, image replication and capacity across your FOG environment.</p>
        </div>
        <div class="header-buttons">
            <?php $masterNode = null; foreach ($nodes as $nd) { if (!empty($nd['is_master']) || ($nd['role'] ?? '') === 'Master node') { $masterNode = $nd; break; } } $masterNode = $masterNode ?? ($nodes[0] ?? ['id' => 0]); ?>
            <button type="button" class="btn btn-secondary" data-fog-action="editStorageNode" data-fog-item="<?= htmlspecialchars((string)json_encode($masterNode), ENT_QUOTES, 'UTF-8') ?>">
                <svg width="14" height="14" viewBox="0 0 16 16" fill="none"><path d="M8 10a2 2 0 100-4 2 2 0 000 4z" stroke="currentColor" stroke-width="1.5"/><path d="M13.3 9.7l.9.7-.9 1.6-1.1-.4a5.2 5.2 0 01-1 .6l-.2 1.1H9l-.2-1.1a5.2 5.2 0 01-1-.6l-1.1.4-.9-1.6.9-.7a5.3 5.3 0 010-1.4l-.9-.7.9-1.6 1.1.4a5.2 5.2 0 011-.6L9 3.8h1.8l.2 1.1a5.2 5.2 0 011 .6l1.1-.4.9 1.6-.9.7a5.3 5.3 0 010 1.4z" stroke="currentColor" stroke-width="1.4"/></svg>
                <span>Storage settings</span>
            </button>
            <button type="button" class="btn btn-primary" data-fog-action="addStorageNode">
                <svg width="14" height="14" viewBox="0 0 14 14" fill="none"><path d="M7 2.917v8.166M2.917 7h8.166" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
                <span>Add storage node</span>
            </button>
        </div>
    </div>

    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-label">Storage nodes</div>
            <div class="stat-value"><?= htmlspecialchars((string)($stats['nodes_count'] ?? '3 / 3'), ENT_QUOTES, 'UTF-8') ?></div>
            <div class="stat-sub"><?= htmlspecialchars((string)($stats['nodes_sub'] ?? 'All nodes online'), ENT_QUOTES, 'UTF-8') ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Total used</div>
            <div class="stat-value"><?= htmlspecialchars((string)($stats['total_used'] ?? '2.81 TB'), ENT_QUOTES, 'UTF-8') ?></div>
            <div class="stat-sub"><?= htmlspecialchars((string)($stats['total_used_sub'] ?? '56.2% of 5.00 TB'), ENT_QUOTES, 'UTF-8') ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Available capacity</div>
            <div class="stat-value"><?= htmlspecialchars((string)($stats['available_capacity'] ?? '2.19 TB'), ENT_QUOTES, 'UTF-8') ?></div>
            <div class="stat-sub"><?= htmlspecialchars((string)($stats['available_sub'] ?? 'Across 2 storage groups'), ENT_QUOTES, 'UTF-8') ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Replication status</div>
            <div class="stat-value"><?= htmlspecialchars((string)($stats['replication_status'] ?? '1 queued'), ENT_QUOTES, 'UTF-8') ?></div>
            <div class="stat-sub"><?= htmlspecialchars((string)($stats['replication_sub'] ?? 'fog-edge · next sync 14:45'), ENT_QUOTES, 'UTF-8') ?></div>
        </div>
    </div>

    <div class="fs-nodes-grid">
        <?php foreach ($nodes as $node): ?>
            <?php
            $pct = (int)($node['percent'] ?? 0);
            $barStyle = (string)($node['bar_style'] ?? 'primary');
            $healthTone = (string)($node['health_tone'] ?? 'ok');
            ?>
            <div class="card fs-node-card">
                <div class="fs-node-top">
                    <div class="fs-node-identity">
                        <div class="fs-node-icon">
                            <svg width="16" height="16" viewBox="0 0 17 17" fill="none"><path d="M14.875 3.541c0 1.174-2.854 2.125-6.375 2.125S2.125 4.715 2.125 3.541 4.979 1.416 8.5 1.416s6.375.952 6.375 2.125zm0 0v9.918c0 1.173-2.854 2.125-6.375 2.125s-6.375-.952-6.375-2.125V3.541m12.75 4.959c0 1.173-2.854 2.125-6.375 2.125S2.125 9.673 2.125 8.5" stroke="#087F79" stroke-width="1.5" stroke-linecap="round"/></svg>
                        </div>
                        <div>
                            <div class="fs-node-name mono"><?= htmlspecialchars((string)($node['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                            <div class="fs-node-ip mono"><?= htmlspecialchars((string)($node['ip'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                        </div>
                    </div>
                    <span class="badge badge-deploying">
                        <span class="badge-dot"></span>
                        <?= htmlspecialchars((string)($node['status_label'] ?? 'Online'), ENT_QUOTES, 'UTF-8') ?>
                    </span>
                </div>

                <div class="fs-node-usage">
                    <div class="fs-node-usage-head">
                        <span class="fs-node-used"><?= htmlspecialchars((string)($node['used_label'] ?? '0 TB'), ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="fs-node-cap mono"><?= htmlspecialchars((string)($node['capacity_label'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                    <div class="fs-meter-track">
                        <div class="fs-meter-fill fs-meter-<?= htmlspecialchars($barStyle, ENT_QUOTES, 'UTF-8') ?>" style="width: <?= $pct ?>%;"></div>
                    </div>
                </div>

                <div class="fs-node-meta">
                    <div class="fs-kv-line">
                        <span class="fs-k">Role</span>
                        <span class="fs-v"><?= htmlspecialchars((string)($node['role'] ?? 'Master node'), ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                    <div class="fs-kv-line">
                        <span class="fs-k">Storage group</span>
                        <span class="fs-v mono"><?= htmlspecialchars((string)($node['storage_group'] ?? 'default'), ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                    <div class="fs-kv-line">
                        <span class="fs-k">Image path</span>
                        <span class="fs-v mono"><?= htmlspecialchars((string)($node['image_path'] ?? '/images'), ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                </div>

                <div class="fs-node-foot">
                    <span class="fs-health <?= $healthTone === 'warn' ? 'is-warn' : 'is-ok' ?>">
                        <?= htmlspecialchars((string)($node['health_label'] ?? 'Up to date'), ENT_QUOTES, 'UTF-8') ?>
                    </span>
                    <span class="fx-btn-row" style="margin:0"><a href="#" class="fs-manage-link" data-fog-action="editStorageNode" data-fog-item="<?= htmlspecialchars((string)json_encode($node), ENT_QUOTES, 'UTF-8') ?>">Manage node ↗</a><?php if (empty($node['is_master']) && ($node['role'] ?? '') !== 'Master node'): ?> <a href="#" class="fs-manage-link fx-text-danger" data-fog-action="deleteStorageNode" data-fog-item="<?= htmlspecialchars((string)json_encode($node), ENT_QUOTES, 'UTF-8') ?>">Remove</a><?php endif; ?></span>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="fs-mid-grid">
        <div class="card">
            <div class="card-header">
                <span class="card-title">Storage groups</span>
                <a href="<?= htmlspecialchars($fog->webUrl('node=storage'), ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" class="link-primary" title="Otevře správu storage ve webovém rozhraní FOG">Manage in FOG ↗</a>
            </div>
            <div class="fi-table-wrap">
                <table class="fi-table">
                    <thead>
                        <tr>
                            <th>Group</th>
                            <th>Master</th>
                            <th>Nodes</th>
                            <th>Images</th>
                            <th>Replication</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($storageGroups as $sg): ?>
                            <?php $tone = (string)($sg['sync_tone'] ?? 'ok'); ?>
                            <tr>
                                <td class="fi-td-name fg-mono"><?= htmlspecialchars((string)($sg['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="fg-mono"><?= htmlspecialchars((string)($sg['master'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="fg-mono"><?= (int)($sg['nodes_count'] ?? 1) ?></td>
                                <td class="fg-mono"><?= (int)($sg['images_count'] ?? 0) ?></td>
                                <td>
                                    <span class="fg-badge <?= $tone === 'warn' ? 'fg-badge--queued' : 'fg-badge--deploying' ?>">
                                        <span class="fg-badge-dot"></span>
                                        <?= htmlspecialchars((string)($sg['sync_state'] ?? 'In sync'), ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <span class="card-title"><?= htmlspecialchars((string)($serverMeta['node'] ?? 'FOG server'), ENT_QUOTES, 'UTF-8') ?> · service health</span>
                <a href="<?= htmlspecialchars($fog->webUrl('node=about&sub=logviewer'), ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" class="link-primary" title="Log viewer ve webovém rozhraní FOG">View logs ↗</a>
            </div>
            <div class="fs-services-body">
                <?php foreach ($services as $svc): ?>
                    <div class="fs-service-row">
                        <span class="fs-service-name"><?= htmlspecialchars((string)($svc['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="fs-service-status <?= ($svc['tone'] ?? 'ok') === 'ok' ? 'is-ok' : 'is-warn' ?>">• <?= htmlspecialchars((string)($svc['status'] ?? 'Healthy'), ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                <?php endforeach; ?>
                <div class="fs-service-foot mono"><?= htmlspecialchars($servicesFooter, ENT_QUOTES, 'UTF-8') ?></div>
            </div>
        </div>
    </div>

    <div class="fs-bottom-grid">
        <div class="card">
            <div class="card-header">
                <span class="card-title"><?= htmlspecialchars((string)($disk['title'] ?? 'fog-primary · disk allocation'), ENT_QUOTES, 'UTF-8') ?></span>
                <a href="<?= htmlspecialchars($fog->webUrl('node=storage'), ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" class="link-primary" title="Storage nody ve webovém rozhraní FOG">Storage nodes in FOG ↗</a>
            </div>
            <div class="fs-disk-body">
                <div class="fs-stacked-bar">
                    <span class="fs-stack-seg is-images" style="width: <?= $imagesPct ?>%;"></span>
                    <span class="fs-stack-seg is-snapins" style="width: <?= $snapinsPct ?>%;"></span>
                    <span class="fs-stack-seg is-other" style="width: <?= $otherPct ?>%;"></span>
                </div>
                <div class="fs-disk-legend">
                    <div class="fs-legend-col">
                        <div class="fs-legend-title"><span class="dot dot-primary"></span> Images</div>
                        <div class="fs-legend-val mono"><?= (int)($disk['images_gb'] ?? 684) ?> GB</div>
                    </div>
                    <div class="fs-legend-col">
                        <div class="fs-legend-title"><span class="dot dot-accent"></span> Snapins</div>
                        <div class="fs-legend-val mono"><?= (int)($disk['snapins_gb'] ?? 94) ?> GB</div>
                    </div>
                    <div class="fs-legend-col">
                        <div class="fs-legend-title"><span class="dot dot-muted"></span> Other</div>
                        <div class="fs-legend-val mono"><?= (int)($disk['other_gb'] ?? 502) ?> GB</div>
                    </div>
                    <div class="fs-legend-col">
                        <div class="fs-legend-title">Free</div>
                        <div class="fs-legend-val mono"><?= (int)($disk['free_gb'] ?? 720) ?> GB</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="fs-notice-card">
            <div class="fs-notice-title"><?= htmlspecialchars((string)($notice['title'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
            <p class="fs-notice-text"><?= htmlspecialchars((string)($notice['text'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
        </div>
    </div>

    <div class="tasks-footer-meta">
        <span><?= htmlspecialchars((string)($serverMeta['node'] ?? 'fog-primary'), ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars((string)($serverMeta['ip'] ?? '10.0.0.1'), ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars((string)($serverMeta['version'] ?? 'v1.5.10'), ENT_QUOTES, 'UTF-8') ?></span>
        <span><?= htmlspecialchars((string)($serverMeta['label'] ?? 'ILLUSTRATIVE SNAPSHOT · NOT CONNECTED'), ENT_QUOTES, 'UTF-8') ?></span>
    </div>
</div>