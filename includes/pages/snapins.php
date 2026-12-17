<?php
declare(strict_types=1);

/** @var array<string, mixed> $data */
$data = $data ?? [];

$banner = is_array($data['demo_banner'] ?? null) ? $data['demo_banner'] : [
    'badge' => 'DEMO DATA',
    'text' => 'Illustrative environment. No live server is connected.',
    'meta' => 'SNAPSHOT · 24 OCT 2026, 14:32 UTC',
];
$stats = is_array($data['stats'] ?? null) ? $data['stats'] : [];
$snapins = is_array($data['snapins'] ?? null) ? $data['snapins'] : [];
$clientNote = (string)($data['client_note'] ?? 'Snapins are delivered by the FOG client after imaging.');
$serverMeta = is_array($data['server_meta'] ?? null) ? $data['server_meta'] : [
    'node' => 'fog-primary',
    'ip' => '10.0.0.1',
    'version' => 'v1.5.10',
    'label' => 'ILLUSTRATIVE SNAPSHOT · NOT CONNECTED',
];

$selectedSnapin = $snapins[0] ?? [
    'id' => 1,
    'name' => 'Chrome-Enterprise',
    'installer' => 'ChromeEnterprise.msi',
    'run_with' => 'msiexec.exe',
    'reboot_after' => 'No',
    'return_code' => '0 · Success',
    'storage_group' => 'default',
    'timeout' => '15 minutes',
    'arguments' => '/i "ChromeEnterprise.msi" /qn /norestart',
    'assigned_groups' => [],
];
$snapinsJson = json_encode($snapins, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
if (!is_string($snapinsJson)) {
    $snapinsJson = '[]';
}
?>
<div class="fsn-page" id="snapinsPage">
    <?php if ($fog->isDemoMode()): ?>
    <div class="demo-banner">
        <span class="demo-tag"><?= htmlspecialchars((string)$banner['badge'], ENT_QUOTES, 'UTF-8') ?></span>
        <span><?= htmlspecialchars((string)$banner['text'], ENT_QUOTES, 'UTF-8') ?></span>
        <span class="demo-time"><?= htmlspecialchars((string)$banner['meta'], ENT_QUOTES, 'UTF-8') ?></span>
    </div>
    <?php endif; ?>

    <div class="page-header">
        <div>
            <h1 class="page-title">Snapins</h1>
            <p class="page-subtitle">Software packages and scripts delivered by the FOG client after imaging.</p>
        </div>
        <div class="header-buttons">
            <button type="button" class="btn btn-secondary" id="btnImportSnapin">
                <svg width="14" height="14" viewBox="0 0 14 14" fill="none"><path d="M7 9.917V2.333m0 7.584L4.667 7.583M7 9.917l2.333-2.334M2.333 11.667h9.334" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                <span>Export list</span>
            </button>
            <button type="button" class="btn btn-primary" id="btnCreateSnapin">
                <svg width="14" height="14" viewBox="0 0 14 14" fill="none"><path d="M7 2.917v8.166M2.917 7h8.166" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
                <span>Create snapin</span>
            </button>
        </div>
    </div>

    <div class="fsn-feedback" id="snapinsFeedback" hidden></div>

    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-label">Snapin packages</div>
            <div class="stat-value"><?= htmlspecialchars((string)($stats['packages_count'] ?? '9'), ENT_QUOTES, 'UTF-8') ?></div>
            <div class="stat-sub"><?= htmlspecialchars((string)($stats['packages_sub'] ?? '8 ready · 1 draft'), ENT_QUOTES, 'UTF-8') ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Host coverage</div>
            <div class="stat-value"><?= htmlspecialchars((string)($stats['host_coverage'] ?? '248'), ENT_QUOTES, 'UTF-8') ?></div>
            <div class="stat-sub"><?= htmlspecialchars((string)($stats['host_coverage_sub'] ?? 'AV-Suite assigned to every host'), ENT_QUOTES, 'UTF-8') ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Runs today</div>
            <div class="stat-value"><?= htmlspecialchars((string)($stats['runs_today'] ?? '108'), ENT_QUOTES, 'UTF-8') ?></div>
            <div class="stat-sub"><?= htmlspecialchars((string)($stats['runs_today_sub'] ?? '106 successful · 2 need review'), ENT_QUOTES, 'UTF-8') ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Package library</div>
            <div class="stat-value"><?= htmlspecialchars((string)($stats['package_library'] ?? '4.6 GB'), ENT_QUOTES, 'UTF-8') ?></div>
            <div class="stat-sub"><?= htmlspecialchars((string)($stats['package_library_sub'] ?? 'Current package files'), ENT_QUOTES, 'UTF-8') ?></div>
        </div>
    </div>

    <div class="hosts-filter-bar">
        <div class="hosts-search-input">
            <svg width="14" height="14" viewBox="0 0 14 14" fill="none"><path d="M12.25 12.25L9.718 9.718m1.365-3.301a4.667 4.667 0 11-9.333 0 4.667 4.667 0 019.333 0z" stroke="#6D7A83" stroke-width="1.5" stroke-linecap="round"/></svg>
            <input type="text" id="snapinSearchInput" placeholder="Search snapin name or installer...">
        </div>
        <div class="filter-select-wrap">
            <select class="filter-select" id="snapinTypeFilter" aria-label="Filter by type">
                <option value="all">All types</option>
                <option value="msi">MSI</option>
                <option value="exe">EXE</option>
                <option value="zip">ZIP</option>
            </select>
            <span class="mono-muted">▾</span>
        </div>
        <div class="filter-select-wrap">
            <select class="filter-select" id="snapinAssignmentFilter" aria-label="Filter by assignments">
                <option value="all">All assignments</option>
                <option value="assigned">Assigned</option>
                <option value="unassigned">Unassigned</option>
            </select>
            <span class="mono-muted">▾</span>
        </div>
        <div class="filter-select-wrap">
            <select class="filter-select" id="snapinStateFilter" aria-label="Filter by state">
                <option value="all">All states</option>
                <option value="Ready">Ready</option>
                <option value="Draft">Draft</option>
            </select>
            <span class="mono-muted">▾</span>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <span class="card-title">Software software package directory</span>
            <a href="?page=reports" class="link-primary">Client deployment log ↗</a>
        </div>
        <div class="fi-table-wrap">
            <table class="fi-table" id="snapinsTable">
                <thead>
                    <tr>
                        <th>Package name</th>
                        <th>Version / type</th>
                        <th>File size</th>
                        <th>Assignments</th>
                        <th>Updated (UTC)</th>
                        <th>State</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody id="snapinsTableBody">
                    <?php foreach ($snapins as $idx => $sp): ?>
                        <?php
                        $isReady = ((string)($sp['state'] ?? 'Ready')) === 'Ready';
                        $isSel = $idx === 0;
                        ?>
                        <tr class="fi-row <?= $isSel ? 'is-selected' : '' ?>" data-snapin-id="<?= (int)($sp['id'] ?? 0) ?>">
                            <td class="fi-td-name"><?= htmlspecialchars((string)($sp['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="fg-mono fi-td-mono"><?= htmlspecialchars((string)($sp['version_type'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="fg-mono fi-td-mono"><?= htmlspecialchars((string)($sp['file_size'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="fg-mono fi-td-mono"><?= htmlspecialchars((string)($sp['assignments'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="fg-mono fi-td-mono"><?= htmlspecialchars((string)($sp['updated_utc'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td>
                                <span class="fg-badge <?= $isReady ? 'fg-badge--deploying' : 'fg-badge--idle' ?>">
                                    <span class="fg-badge-dot"></span>
                                    <?= htmlspecialchars((string)($sp['state'] ?? 'Ready'), ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </td>
                            <td class="fi-td-dots"><button type="button" class="fx-dots" data-fog-menu="snapin" data-fog-id="<?= (int)($sp['id'] ?? 0) ?>" title="Akce" aria-label="Akce">⋮</button></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="fi-table-footer">
            <span id="snapinsFooterCount">Showing 1–<?= count($snapins) ?> of <?= count($snapins) ?> snapins</span>
            <div class="fi-pagination">
                <span class="fi-page-disabled">‹ Previous</span>
                <span>1</span>
                <span class="fi-page-disabled">Next ›</span>
            </div>
        </div>
    </div>

    <div class="fsn-bottom-grid">
        <div class="card" id="snapinDetailCard">
            <div class="card-header">
                <span class="card-title" id="snapinDetailTitle"><?= htmlspecialchars((string)($selectedSnapin['name'] ?? 'Chrome-Enterprise'), ENT_QUOTES, 'UTF-8') ?></span>
                <button type="button" class="link-primary" id="btnEditSnapin">Edit package</button>
            </div>
            <div class="fsn-detail-body">
                <div class="fi-meta-cols">
                    <div>
                        <div class="fi-kv-row">
                            <span class="fi-kv-key">Installer</span>
                            <span class="fi-kv-val fg-mono" id="snapinInstaller"><?= htmlspecialchars((string)($selectedSnapin['installer'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        <div class="fi-kv-row">
                            <span class="fi-kv-key">Run with</span>
                            <span class="fi-kv-val fg-mono" id="snapinRunWith"><?= htmlspecialchars((string)($selectedSnapin['run_with'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        <div class="fi-kv-row">
                            <span class="fi-kv-key">Reboot after</span>
                            <span class="fi-kv-val fg-mono" id="snapinReboot"><?= htmlspecialchars((string)($selectedSnapin['reboot_after'] ?? 'No'), ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        <div class="fi-kv-row">
                            <span class="fi-kv-key">Return code</span>
                            <span class="fi-kv-val fg-mono" id="snapinReturnCode"><?= htmlspecialchars((string)($selectedSnapin['return_code'] ?? '0 · Success'), ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                    </div>
                    <div>
                        <div class="fi-kv-row">
                            <span class="fi-kv-key">Storage group</span>
                            <span class="fi-kv-val fg-mono" id="snapinStorageGroup"><?= htmlspecialchars((string)($selectedSnapin['storage_group'] ?? 'default'), ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        <div class="fi-kv-row">
                            <span class="fi-kv-key">Timeout</span>
                            <span class="fi-kv-val fg-mono" id="snapinTimeout"><?= htmlspecialchars((string)($selectedSnapin['timeout'] ?? '15 minutes'), ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                    </div>
                </div>

                <div class="fsn-args-box">
                    <div class="fsn-args-label">SILENT INSTALL ARGUMENTS</div>
                    <code class="fsn-args-code" id="snapinArgs"><?= htmlspecialchars((string)($selectedSnapin['arguments'] ?? ''), ENT_QUOTES, 'UTF-8') ?></code>
                </div>

                <div class="fi-detail-actions">
                    <button type="button" class="btn btn-primary" id="btnDeploySnapin">▶ Deploy snapin</button>
                    <button type="button" class="btn btn-secondary" id="btnAssignSnapin">Assign to hosts</button>
                    <button type="button" class="btn btn-secondary" id="btnReplaceInstaller">Replace installer</button>
                    <button type="button" class="btn btn-secondary fx-text-danger" id="btnDeleteSnapin">Delete</button>
                </div>
            </div>
        </div>

        <div class="fi-side-stack">
            <div class="card">
                <div class="card-header">
                    <span class="card-title">Assigned groups</span>
                    <a href="?page=groups" class="link-primary">Manage assignments ↗</a>
                </div>
                <div class="fsn-groups-body" id="snapinAssignedGroups">
                    <?php
                    $groups = is_array($selectedSnapin['assigned_groups'] ?? null) ? $selectedSnapin['assigned_groups'] : [];
                    if (empty($groups)): ?>
                        <div class="fsn-empty-groups">No group assignments listed for this package.</div>
                    <?php else: ?>
                        <div class="fsn-groups-head">
                            <span>Group</span>
                            <span>Hosts</span>
                            <span>Delivery</span>
                        </div>
                        <?php foreach ($groups as $grp): ?>
                            <div class="fsn-group-row">
                                <span class="fsn-g-name"><?= htmlspecialchars((string)($grp['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                                <span class="fsn-g-hosts fg-mono"><?= (int)($grp['hosts'] ?? 0) ?></span>
                                <span class="fsn-g-deliv"><?= htmlspecialchars((string)($grp['delivery'] ?? 'After imaging'), ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <div class="fi-tip-box">
                <div class="fi-tip-title">Installed by the FOG client</div>
                <div class="fi-tip-desc"><?= htmlspecialchars($clientNote, ENT_QUOTES, 'UTF-8') ?></div>
            </div>
        </div>
    </div>

    <div class="tasks-footer-meta">
        <span><?= htmlspecialchars((string)($serverMeta['node'] ?? 'fog-primary'), ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars((string)($serverMeta['ip'] ?? '10.0.0.1'), ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars((string)($serverMeta['version'] ?? 'v1.5.10'), ENT_QUOTES, 'UTF-8') ?></span>
        <span><?= htmlspecialchars((string)($serverMeta['label'] ?? 'ILLUSTRATIVE SNAPSHOT · NOT CONNECTED'), ENT_QUOTES, 'UTF-8') ?></span>
    </div>
</div>

<script>
(function() {
    const snapins = <?= $snapinsJson ?>;
    window.fogItems = Object.assign(window.fogItems || {}, { snapin: snapins });
    if (!Array.isArray(snapins) || snapins.length === 0) return;

    let selectedId = snapins[0] ? snapins[0].id : 0;
    const tbody = document.getElementById('snapinsTableBody');
    const searchInput = document.getElementById('snapinSearchInput');
    const typeFilter = document.getElementById('snapinTypeFilter');
    const assignFilter = document.getElementById('snapinAssignmentFilter');
    const stateFilter = document.getElementById('snapinStateFilter');
    const footerCount = document.getElementById('snapinsFooterCount');
    const feedback = document.getElementById('snapinsFeedback');

    function showNotice(msg) {
        if (!feedback) return;
        feedback.hidden = false;
        feedback.textContent = msg;
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function renderDetail(item) {
        if (!item) return;
        document.getElementById('snapinDetailTitle').textContent = item.name || '';
        document.getElementById('snapinInstaller').textContent = item.installer || '';
        document.getElementById('snapinRunWith').textContent = item.run_with || '';
        document.getElementById('snapinReboot').textContent = item.reboot_after || 'No';
        document.getElementById('snapinReturnCode').textContent = item.return_code || '0 · Success';
        document.getElementById('snapinStorageGroup').textContent = item.storage_group || 'default';
        document.getElementById('snapinTimeout').textContent = item.timeout || '15 minutes';
        document.getElementById('snapinArgs').textContent = item.arguments || '';

        const groupsBox = document.getElementById('snapinAssignedGroups');
        const grps = Array.isArray(item.assigned_groups) ? item.assigned_groups : [];
        if (grps.length === 0) {
            groupsBox.innerHTML = '<div class="fsn-empty-groups">No group assignments listed for this package.</div>';
            return;
        }
        let html = '<div class="fsn-groups-head"><span>Group</span><span>Hosts</span><span>Delivery</span></div>';
        grps.forEach((g) => {
            html += `<div class="fsn-group-row">
                <span class="fsn-g-name">${escapeHtml(g.name)}</span>
                <span class="fsn-g-hosts fg-mono">${escapeHtml(g.hosts)}</span>
                <span class="fsn-g-deliv">${escapeHtml(g.delivery || 'After imaging')}</span>
            </div>`;
        });
        groupsBox.innerHTML = html;
    }

    function getFiltered() {
        const q = (searchInput?.value || '').trim().toLowerCase();
        const t = typeFilter?.value || 'all';
        const a = assignFilter?.value || 'all';
        const s = stateFilter?.value || 'all';

        return snapins.filter((item) => {
            const matchQ = !q ||
                String(item.name || '').toLowerCase().includes(q) ||
                String(item.installer || '').toLowerCase().includes(q);
            const matchT = t === 'all' || item.type_family === t;
            const isAssigned = !String(item.assignments || '').startsWith('0 ');
            const matchA = a === 'all' || (a === 'assigned' && isAssigned) || (a === 'unassigned' && !isAssigned);
            const matchS = s === 'all' || item.state === s;
            return matchQ && matchT && matchA && matchS;
        });
    }

    function renderTable() {
        const filtered = getFiltered();
        if (filtered.length > 0 && !filtered.some((x) => x.id === selectedId)) {
            selectedId = filtered[0].id;
        }

        tbody.innerHTML = filtered.map((item) => {
            const isSel = item.id === selectedId;
            const isReady = item.state === 'Ready';
            return `<tr class="fi-row ${isSel ? 'is-selected' : ''}" data-snapin-id="${item.id}">
                <td class="fi-td-name">${escapeHtml(item.name)}</td>
                <td class="fg-mono fi-td-mono">${escapeHtml(item.version_type)}</td>
                <td class="fg-mono fi-td-mono">${escapeHtml(item.file_size)}</td>
                <td class="fg-mono fi-td-mono">${escapeHtml(item.assignments)}</td>
                <td class="fg-mono fi-td-mono">${escapeHtml(item.updated_utc)}</td>
                <td>
                    <span class="fg-badge ${isReady ? 'fg-badge--deploying' : 'fg-badge--idle'}">
                        <span class="fg-badge-dot"></span>
                        ${escapeHtml(item.state)}
                    </span>
                </td>
                <td class="fi-td-dots"><button type="button" class="fx-dots" data-fog-menu="snapin" data-fog-id="${item.id}" title="Akce" aria-label="Akce">⋮</button></td>
            </tr>`;
        }).join('');

        if (footerCount) {
            footerCount.textContent = `Showing ${filtered.length > 0 ? 1 : 0}–${filtered.length} of ${snapins.length} snapins`;
        }

        const activeItem = snapins.find((x) => x.id === selectedId) || filtered[0];
        if (activeItem) renderDetail(activeItem);
    }

    tbody?.addEventListener('click', (e) => {
        const row = e.target.closest('tr[data-snapin-id]');
        if (!row) return;
        selectedId = Number(row.getAttribute('data-snapin-id'));
        renderTable();
    });

    [searchInput, typeFilter, assignFilter, stateFilter].forEach((el) => {
        el?.addEventListener('input', renderTable);
        el?.addEventListener('change', renderTable);
    });

    const current = () => snapins.find((x) => x.id === selectedId);
    const need = (fn) => () => { const it = current(); if (it) fn(it); else window.FogUI.toast('Nejdřív vyberte snapin.', 'error'); };
    document.getElementById('btnDeploySnapin')?.addEventListener('click', need((it) => window.FogActions.assignSnapin(it, true)));
    document.getElementById('btnReplaceInstaller')?.addEventListener('click', need((it) => window.FogActions.editSnapin(it)));
    document.getElementById('btnEditSnapin')?.addEventListener('click', need((it) => window.FogActions.editSnapin(it)));
    document.getElementById('btnAssignSnapin')?.addEventListener('click', need((it) => window.FogActions.assignSnapin(it, false)));
    document.getElementById('btnDeleteSnapin')?.addEventListener('click', need((it) => window.FogActions.deleteSnapin(it)));
    document.getElementById('btnCreateSnapin')?.addEventListener('click', () => window.FogActions.createSnapin());
    document.getElementById('btnImportSnapin')?.addEventListener('click', () => window.FogUI.exportTableToCsv('.fi-table', 'fog-snapins-' + new Date().toISOString().slice(0, 10) + '.csv'));
})();
</script>