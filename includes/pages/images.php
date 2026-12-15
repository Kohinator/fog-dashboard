<?php
declare(strict_types=1);

/** @var FogClient $fog */
/** @var array<string, mixed> $data */

$flashMessage = null;
$flashType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['fi_action'])) {
    $action = (string)$_POST['fi_action'];
    if ($action === 'create_image') {
        $res = $fog->createImage(
            (string)($_POST['image_name'] ?? ''),
            (int)($_POST['os_id'] ?? 9),
            (int)($_POST['image_type_id'] ?? 1),
            (string)($_POST['description'] ?? '')
        );
        $flashMessage = $res['message'];
        $flashType = $res['ok'] ? 'success' : 'error';
    } elseif ($action === 'trigger_task') {
        $imgId = (int)($_POST['image_id'] ?? 0);
        $taskKind = (string)($_POST['task_kind'] ?? 'deploy');
        $res = $fog->triggerImageTask($imgId, $taskKind);
        $flashMessage = $res['message'];
        $flashType = $res['ok'] ? 'success' : 'error';
    }
}

$summary = is_array($data['summary'] ?? null) ? $data['summary'] : [];
/** @var array<int, array<string, mixed>> $images */
$images = is_array($data['images'] ?? null) ? $data['images'] : [];
/** @var array<int, string> $storageGroups */
$storageGroups = is_array($data['storage_groups'] ?? null) ? $data['storage_groups'] : ['default'];
$latestCapture = is_array($data['latest_capture'] ?? null) ? $data['latest_capture'] : ['name' => 'Ubuntu-24.04-LTS', 'size' => '18.6 GB', 'time' => '14:18 UTC'];

$selectedImage = $images[0] ?? [
    'id' => 0,
    'name' => 'No image selected',
    'path' => '/images',
    'storage_group' => 'default',
    'partition' => 'GPT · UEFI',
    'source_host' => '-',
    'uncompressed' => '-',
    'assigned' => '0 hosts',
    'verified' => false,
    'full_capture' => '-',
];
?>

<div class="fi-page">
    <?php if ($fog->isDemoMode()): ?>
    <div class="fi-demo-banner">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 3h6"/><path d="M10 9h4"/><path d="M10 3v6L4 20a1 1 0 0 0 .85 1.5h14.3A1 1 0 0 0 20 20L14 9V3"/></svg>
        <span class="fi-demo-badge">DEMO DATA</span>
        <span class="fi-demo-text">Illustrative environment. No live server is connected.</span>
        <span class="fi-demo-time fi-mono">SNAPSHOT · 24 OCT 2026, 14:32 UTC</span>
    </div>
    <?php endif; ?>

    <?php if ($flashMessage !== null): ?>
    <div class="fi-flash fi-flash--<?= $flashType ?>" id="fiFlashBanner">
        <span><?= htmlspecialchars($flashMessage, ENT_QUOTES, 'UTF-8') ?></span>
        <button type="button" class="fi-flash-close" onclick="document.getElementById('fiFlashBanner').remove()">✕</button>
    </div>
    <?php endif; ?>

    <!-- Header -->
    <div class="fi-header">
        <div>
            <h1 class="fi-title">Images</h1>
            <p class="fi-subtitle">Manage deployment-ready disk images and verify capture metadata.</p>
        </div>
        <div class="fi-actions">
            <button type="button" class="fi-btn fi-btn-secondary" id="fiExportBtn">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                Export catalog
            </button>
            <button type="button" class="fi-btn fi-btn-primary" id="fiOpenCreateModal">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                Create image
            </button>
        </div>
    </div>

    <!-- KPI Row -->
    <div class="fi-kpi-grid">
        <div class="fi-kpi-card">
            <div class="fi-kpi-label">Image definitions</div>
            <div class="fi-kpi-value"><?= (int)($summary['total_images'] ?? count($images)) ?></div>
            <div class="fi-kpi-sub"><?= (int)($summary['ready_count'] ?? 0) ?> ready · <?= (int)($summary['archived_count'] ?? 0) ?> archived</div>
        </div>
        <div class="fi-kpi-card">
            <div class="fi-kpi-label">Stored image data</div>
            <div class="fi-kpi-value"><?= htmlspecialchars((string)($summary['stored_data'] ?? '684 GB'), ENT_QUOTES, 'UTF-8') ?></div>
            <div class="fi-kpi-sub"><?= htmlspecialchars((string)($summary['stored_sub'] ?? 'Compressed on fog-primary'), ENT_QUOTES, 'UTF-8') ?></div>
        </div>
        <div class="fi-kpi-card">
            <div class="fi-kpi-label">Assigned hosts</div>
            <div class="fi-kpi-value"><?= (int)($summary['assigned_hosts'] ?? 248) ?></div>
            <div class="fi-kpi-sub">Across <?= (int)($summary['assigned_groups'] ?? 12) ?> groups</div>
        </div>
        <div class="fi-kpi-card">
            <div class="fi-kpi-label">Latest capture</div>
            <div class="fi-kpi-value"><?= htmlspecialchars((string)($summary['latest_time'] ?? '14:18'), ENT_QUOTES, 'UTF-8') ?></div>
            <div class="fi-kpi-sub"><?= htmlspecialchars((string)($summary['latest_sub'] ?? 'Ubuntu-24.04-LTS · today'), ENT_QUOTES, 'UTF-8') ?></div>
        </div>
    </div>

    <!-- Filter Bar -->
    <div class="fi-filters">
        <div class="fi-search-wrap">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#6D7A83" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            <input type="text" class="fi-search-input" id="fiSearchInput" placeholder="Search image name or path...">
        </div>
        <div class="fi-select-wrap">
            <select class="fi-select" id="fiOsFilter">
                <option value="all">All operating systems</option>
                <option value="windows">Windows</option>
                <option value="linux">Linux / Ubuntu</option>
            </select>
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#202B33" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
        </div>
        <div class="fi-select-wrap">
            <select class="fi-select" id="fiStateFilter">
                <option value="all">Ready & archived</option>
                <option value="Ready">Ready only</option>
                <option value="Archived">Archived only</option>
            </select>
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#202B33" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
        </div>
        <div class="fi-select-wrap">
            <select class="fi-select" id="fiStorageFilter">
                <option value="all">Storage: all</option>
                <?php foreach ($storageGroups as $sg): ?>
                    <option value="<?= htmlspecialchars($sg, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($sg, ENT_QUOTES, 'UTF-8') ?></option>
                <?php endforeach; ?>
            </select>
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#202B33" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
        </div>
    </div>

    <!-- Imaging Catalog Table -->
    <div class="fi-card">
        <div class="fi-card-header">
            <span class="fi-card-title">Imaging catalog</span>
            <a href="?page=storage" class="fi-card-link">View storage usage ↗</a>
        </div>
        <div class="fi-table-wrap">
            <table class="fi-table" id="fiCatalogTable">
                <thead>
                    <tr>
                        <th style="width: 225px;">Image name</th>
                        <th style="width: 160px;">Operating system</th>
                        <th>Image type</th>
                        <th style="width: 100px;">Stored size</th>
                        <th style="width: 145px;">Last capture (UTC)</th>
                        <th style="width: 105px;">State</th>
                        <th style="width: 28px;"></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($images as $idx => $img): ?>
                    <tr class="fi-row <?= $idx === 0 ? 'is-selected' : '' ?>"
                        data-image="<?= htmlspecialchars((string)json_encode($img), ENT_QUOTES, 'UTF-8') ?>">
                        <td class="fi-td-name"><?= htmlspecialchars((string)$img['name'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars((string)$img['os'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars((string)$img['type'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="fi-mono fi-td-mono"><?= htmlspecialchars((string)$img['size'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="fi-mono fi-td-mono"><?= htmlspecialchars((string)$img['last_capture'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td>
                            <?php if (($img['state'] ?? 'Ready') === 'Ready'): ?>
                                <span class="fi-badge fi-badge--ready"><span class="fi-badge-dot"></span>Ready</span>
                            <?php else: ?>
                                <span class="fi-badge fi-badge--archived"><span class="fi-badge-dot"></span>Archived</span>
                            <?php endif; ?>
                        </td>
                        <td class="fi-td-dots">⋮</td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="fi-table-footer">
            <span id="fiTableCount">Showing 1–<?= count($images) ?> of <?= (int)($summary['total_images'] ?? count($images)) ?> images · 10 per page</span>
            <div class="fi-pagination">
                <span class="fi-page-disabled">‹ Previous</span>
                <strong style="color: #202B33;">1</strong>
                <span>Next ›</span>
            </div>
        </div>
    </div>

    <!-- Bottom Detail & Capture Activity -->
    <div class="fi-bottom-grid">
        <div class="fi-card">
            <div class="fi-card-header">
                <span class="fi-card-title" id="fiDetailTitle"><?= htmlspecialchars((string)$selectedImage['name'], ENT_QUOTES, 'UTF-8') ?></span>
                <a href="?page=images&edit=<?= (int)$selectedImage['id'] ?>" class="fi-card-link" id="fiEditLink">Edit image ↗</a>
            </div>
            <div class="fi-detail-body">
                <div class="fi-meta-cols">
                    <div>
                        <div class="fi-kv-row">
                            <span class="fi-kv-key">Image path</span>
                            <span class="fi-kv-val fi-mono" id="fiDetailPath"><?= htmlspecialchars((string)$selectedImage['path'], ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        <div class="fi-kv-row">
                            <span class="fi-kv-key">Storage group</span>
                            <span class="fi-kv-val fi-mono" id="fiDetailStorage"><?= htmlspecialchars((string)$selectedImage['storage_group'], ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        <div class="fi-kv-row">
                            <span class="fi-kv-key">Partition table</span>
                            <span class="fi-kv-val fi-mono" id="fiDetailPartition"><?= htmlspecialchars((string)$selectedImage['partition'], ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                    </div>
                    <div>
                        <div class="fi-kv-row">
                            <span class="fi-kv-key">Source host</span>
                            <span class="fi-kv-val fi-mono" id="fiDetailHost"><?= htmlspecialchars((string)$selectedImage['source_host'], ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        <div class="fi-kv-row">
                            <span class="fi-kv-key">Uncompressed</span>
                            <span class="fi-kv-val fi-mono" id="fiDetailUncompressed"><?= htmlspecialchars((string)$selectedImage['uncompressed'], ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        <div class="fi-kv-row">
                            <span class="fi-kv-key">Assigned</span>
                            <span class="fi-kv-val" id="fiDetailAssigned"><?= htmlspecialchars((string)$selectedImage['assigned'], ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                    </div>
                </div>

                <div class="fi-detail-actions">
                    <form method="POST" style="display:inline;">
                        <input type="hidden" name="fi_action" value="trigger_task">
                        <input type="hidden" name="task_kind" value="deploy">
                        <input type="hidden" name="image_id" id="fiDeployImageId" value="<?= (int)$selectedImage['id'] ?>">
                        <button type="submit" class="fi-btn fi-btn-primary">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polygon points="5 3 19 12 5 21 5 3"/></svg>
                            Deploy image
                        </button>
                    </form>
                    <form method="POST" style="display:inline;">
                        <input type="hidden" name="fi_action" value="trigger_task">
                        <input type="hidden" name="task_kind" value="capture">
                        <input type="hidden" name="image_id" id="fiCaptureImageId" value="<?= (int)$selectedImage['id'] ?>">
                        <button type="submit" class="fi-btn fi-btn-secondary">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="12" x2="2" y2="12"/><path d="M5.45 5.11L2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/></svg>
                            Schedule capture
                        </button>
                    </form>
                    <span class="fi-badge <?= !empty($selectedImage['verified']) ? 'fi-badge--ready' : 'fi-badge--archived' ?>" id="fiDetailVerified">
                        <span class="fi-badge-dot"></span><?= !empty($selectedImage['verified']) ? 'Capture verified' : 'Archived snapshot' ?>
                    </span>
                </div>

                <div class="fi-detail-footnote" id="fiDetailFootnote"><?= htmlspecialchars((string)$selectedImage['full_capture'], ENT_QUOTES, 'UTF-8') ?></div>
            </div>
        </div>

        <div class="fi-side-stack">
            <div class="fi-tip-box">
                <div class="fi-tip-title">Capture without overwriting a golden image</div>
                <div class="fi-tip-desc">Create a new image definition, assign a source host, then schedule a capture task. Confirm the destination path before PXE booting.</div>
            </div>

            <div class="fi-card">
                <div class="fi-card-header">
                    <span class="fi-card-title">Capture activity</span>
                    <a href="?page=tasks" class="fi-card-link">Open tasks ↗</a>
                </div>
                <div class="fi-activity-body">
                    <div class="fi-activity-name"><?= htmlspecialchars((string)$latestCapture['name'], ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="fi-activity-meta">
                        <span class="fi-badge fi-badge--ready"><span class="fi-badge-dot"></span>Completed</span>
                        <span class="fi-mono" style="font-size:10px; color:#6D7A83;"><?= htmlspecialchars((string)$latestCapture['size'] . ' · ' . (string)$latestCapture['time'], ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bottom Page Footer -->
    <footer class="fi-footer fi-mono">
        <span>fog-primary · <?= htmlspecialchars(defined('FOG_URL') ? (string)parse_url(FOG_URL, PHP_URL_HOST) : '10.0.0.1', ENT_QUOTES, 'UTF-8') ?> · v1.5.10</span>
        <span><?= $fog->isDemoMode() ? 'ILLUSTRATIVE SNAPSHOT · NOT CONNECTED' : 'CONNECTED TO FOG API' ?></span>
    </footer>
</div>

<!-- Create Image Modal -->
<div class="fi-modal-backdrop" id="fiCreateModal">
    <div class="fi-modal">
        <div class="fi-modal-head">
            <h2 class="fi-modal-title">Create image definition</h2>
            <button type="button" class="fi-modal-close" id="fiCloseCreateModal">✕</button>
        </div>
        <form method="POST" class="fi-modal-form">
            <input type="hidden" name="fi_action" value="create_image">
            <div class="fi-field">
                <label for="fiImageName">Image name</label>
                <input type="text" id="fiImageName" name="image_name" placeholder="e.g. Win11-Lab-25H1" required>
            </div>
            <div class="fi-field">
                <label for="fiOsId">Operating system</label>
                <select id="fiOsId" name="os_id">
                    <option value="9">Windows 10 / 11 · x64</option>
                    <option value="50">Linux / Ubuntu · x64</option>
                    <option value="8">Apple Mac OS</option>
                </select>
            </div>
            <div class="fi-field">
                <label for="fiTypeId">Image type</label>
                <select id="fiTypeId" name="image_type_id">
                    <option value="1">Single disk · resizable</option>
                    <option value="2">Multiple partitions · single disk</option>
                    <option value="3">Multiple partitions · all disks</option>
                </select>
            </div>
            <div class="fi-field">
                <label for="fiImageDesc">Description (optional)</label>
                <textarea id="fiImageDesc" name="description" rows="2" placeholder="Golden image notes..."></textarea>
            </div>
            <div class="fi-modal-footer">
                <button type="button" class="fi-btn fi-btn-secondary" id="fiCancelCreateModal">Cancel</button>
                <button type="submit" class="fi-btn fi-btn-primary">Create image</button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    const rows = Array.from(document.querySelectorAll('#fiCatalogTable tbody .fi-row'));
    const searchInput = document.getElementById('fiSearchInput');
    const osFilter = document.getElementById('fiOsFilter');
    const stateFilter = document.getElementById('fiStateFilter');
    const storageFilter = document.getElementById('fiStorageFilter');
    const countLabel = document.getElementById('fiTableCount');

    function selectRow(row) {
        rows.forEach(r => r.classList.remove('is-selected'));
        row.classList.add('is-selected');

        const d = JSON.parse(row.dataset.image || '{}');
        document.getElementById('fiDetailTitle').textContent = d.name || '';
        document.getElementById('fiDetailPath').textContent = d.path || '';
        document.getElementById('fiDetailStorage').textContent = d.storage_group || '';
        document.getElementById('fiDetailPartition').textContent = d.partition || '';
        document.getElementById('fiDetailHost').textContent = d.source_host || '';
        document.getElementById('fiDetailUncompressed').textContent = d.uncompressed || '';
        document.getElementById('fiDetailAssigned').textContent = d.assigned || '';
        document.getElementById('fiDetailFootnote').textContent = d.full_capture || '';
        document.getElementById('fiDeployImageId').value = d.id || 0;
        document.getElementById('fiCaptureImageId').value = d.id || 0;
        document.getElementById('fiEditLink').href = '?page=images&edit=' + (d.id || 0);

        const badge = document.getElementById('fiDetailVerified');
        if (d.verified) {
            badge.className = 'fi-badge fi-badge--ready';
            badge.innerHTML = '<span class="fi-badge-dot"></span>Capture verified';
        } else {
            badge.className = 'fi-badge fi-badge--archived';
            badge.innerHTML = '<span class="fi-badge-dot"></span>Archived snapshot';
        }
    }

    rows.forEach(row => row.addEventListener('click', () => selectRow(row)));

    function applyFilters() {
        const q = (searchInput.value || '').toLowerCase().trim();
        const osVal = osFilter.value;
        const stateVal = stateFilter.value;
        const storageVal = storageFilter.value;

        let visible = 0;
        rows.forEach(row => {
            const d = JSON.parse(row.dataset.image || '{}');
            const matchText = !q || (d.name || '').toLowerCase().includes(q) || (d.path || '').toLowerCase().includes(q);
            const matchOs = osVal === 'all' || d.os_family === osVal;
            const matchState = stateVal === 'all' || d.state === stateVal;
            const matchStorage = storageVal === 'all' || d.storage_group === storageVal;

            if (matchText && matchOs && matchState && matchStorage) {
                row.style.display = '';
                visible++;
            } else {
                row.style.display = 'none';
            }
        });
        countLabel.textContent = `Showing ${visible} matching images · 10 per page`;
    }

    [searchInput, osFilter, stateFilter, storageFilter].forEach(el => {
        el.addEventListener('input', applyFilters);
        el.addEventListener('change', applyFilters);
    });

    // Export CSV
    document.getElementById('fiExportBtn').addEventListener('click', () => {
        const csvRows = [['Image name', 'OS', 'Type', 'Stored size', 'Last capture', 'State', 'Path']];
        rows.forEach(row => {
            if (row.style.display !== 'none') {
                const d = JSON.parse(row.dataset.image || '{}');
                csvRows.push([d.name, d.os, d.type, d.size, d.last_capture, d.state, d.path]);
            }
        });
        const csv = 'data:text/csv;charset=utf-8,' + csvRows.map(r => r.map(v => `"${String(v ?? '').replace(/"/g, '""')}"`).join(',')).join('\n');
        const a = document.createElement('a');
        a.href = encodeURI(csv);
        a.download = 'fog-images-catalog.csv';
        document.body.appendChild(a);
        a.click();
        a.remove();
    });

    // Modal
    const modal = document.getElementById('fiCreateModal');
    document.getElementById('fiOpenCreateModal').addEventListener('click', () => modal.classList.add('is-open'));
    document.getElementById('fiCloseCreateModal').addEventListener('click', () => modal.classList.remove('is-open'));
    document.getElementById('fiCancelCreateModal').addEventListener('click', () => modal.classList.remove('is-open'));
    modal.addEventListener('click', (e) => { if (e.target === modal) modal.classList.remove('is-open'); });
})();
</script>