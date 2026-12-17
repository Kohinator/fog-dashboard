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
$printers = is_array($data['printers'] ?? null) ? $data['printers'] : [];
$groupsFilter = is_array($data['groups_filter'] ?? null) ? $data['groups_filter'] : [];
$previewHeaderLabel = (string)($data['preview_header_label'] ?? 'Manage hosts ↗');
$previewNote = (string)($data['preview_note'] ?? 'FOG manages printer configuration through the client.');
$serverMeta = is_array($data['server_meta'] ?? null) ? $data['server_meta'] : [
    'node' => 'fog-primary',
    'ip' => '10.0.0.1',
    'version' => 'v1.5.10',
    'label' => 'ILLUSTRATIVE SNAPSHOT · NOT CONNECTED',
];

$selectedPrinter = $printers[0] ?? [
    'id' => 1,
    'name' => 'LAB-A-PRN-01',
    'model' => 'HP LaserJet Pro M404',
    'badge_label' => 'Managed definition',
    'type_label' => 'TCP/IP printer',
    'ip_address' => '10.0.10.20',
    'port_queue' => 'IP_10.0.10.20',
    'assigned_group' => 'Computer Lab A',
    'default_printer' => 'Yes',
    'driver_title' => 'HP Universal Printing PCL 6',
    'driver_path' => '\\\\fog-primary\\drivers\\hp-m404\\hpcu245u.inf',
    'driver_arch' => 'Windows x64 · version 7.1',
    'host_preview' => [],
];

$printersJson = json_encode($printers, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
if (!is_string($printersJson)) {
    $printersJson = '[]';
}
?>
<div class="fpr-page" id="printersPage">
    <?php if ($fog->isDemoMode()): ?>
    <div class="demo-banner">
        <span class="demo-tag"><?= htmlspecialchars((string)$banner['badge'], ENT_QUOTES, 'UTF-8') ?></span>
        <span><?= htmlspecialchars((string)$banner['text'], ENT_QUOTES, 'UTF-8') ?></span>
        <span class="demo-time"><?= htmlspecialchars((string)$banner['meta'], ENT_QUOTES, 'UTF-8') ?></span>
    </div>
    <?php endif; ?>

    <div class="page-header">
        <div>
            <h1 class="page-title">Printers</h1>
            <p class="page-subtitle">Managed printer definitions, drivers and host assignments for the FOG client.</p>
        </div>
        <div class="header-buttons">
            <button type="button" class="btn btn-secondary" id="btnExportPrinters">
                <svg width="14" height="14" viewBox="0 0 14 14" fill="none"><path d="M7 2.333v7.584m0-7.584L4.667 4.667M7 2.333l2.333 2.334M2.333 11.667h9.334" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                <span>Export printers</span>
            </button>
            <button type="button" class="btn btn-primary" id="btnAddPrinter">
                <svg width="14" height="14" viewBox="0 0 14 14" fill="none"><path d="M7 2.917v8.166M2.917 7h8.166" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
                <span>Add printer</span>
            </button>
        </div>
    </div>

    <div class="fpr-feedback" id="printersFeedback" hidden></div>

    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-label">Managed printers</div>
            <div class="stat-value"><?= htmlspecialchars((string)($stats['managed_printers'] ?? '8'), ENT_QUOTES, 'UTF-8') ?></div>
            <div class="stat-sub"><?= htmlspecialchars((string)($stats['managed_sub'] ?? '7 TCP/IP · 1 shared queue'), ENT_QUOTES, 'UTF-8') ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Assigned hosts</div>
            <div class="stat-value"><?= htmlspecialchars((string)($stats['assigned_hosts'] ?? '196'), ENT_QUOTES, 'UTF-8') ?></div>
            <div class="stat-sub"><?= htmlspecialchars((string)($stats['assigned_sub'] ?? 'Across 10 host groups'), ENT_QUOTES, 'UTF-8') ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Driver definitions</div>
            <div class="stat-value"><?= htmlspecialchars((string)($stats['driver_definitions'] ?? '4'), ENT_QUOTES, 'UTF-8') ?></div>
            <div class="stat-sub"><?= htmlspecialchars((string)($stats['driver_sub'] ?? 'Windows x64 packages'), ENT_QUOTES, 'UTF-8') ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Client assignments</div>
            <div class="stat-value"><?= htmlspecialchars((string)($stats['client_assignments'] ?? 'Ready'), ENT_QUOTES, 'UTF-8') ?></div>
            <div class="stat-sub"><?= htmlspecialchars((string)($stats['client_sub'] ?? 'Applied at next client check-in'), ENT_QUOTES, 'UTF-8') ?></div>
        </div>
    </div>

    <div class="hosts-filter-bar">
        <div class="hosts-search-input">
            <svg width="14" height="14" viewBox="0 0 14 14" fill="none"><path d="M12.25 12.25L9.718 9.718m1.365-3.301a4.667 4.667 0 11-9.333 0 4.667 4.667 0 019.333 0z" stroke="#6D7A83" stroke-width="1.5" stroke-linecap="round"/></svg>
            <input type="text" id="printerSearchInput" placeholder="Search printer, address or model...">
        </div>
        <div class="filter-select-wrap">
            <select class="filter-select" id="printerGroupFilter" aria-label="Filter by group">
                <option value="all">All groups</option>
                <?php foreach ($groupsFilter as $gf): ?>
                    <option value="<?= htmlspecialchars((string)($gf['slug'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                        <?= htmlspecialchars((string)($gf['label'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <span class="mono-muted">▾</span>
        </div>
        <div class="filter-select-wrap">
            <select class="filter-select" id="printerTypeFilter" aria-label="Filter by printer type">
                <option value="all">All printer types</option>
                <option value="tcpip">TCP/IP printer</option>
                <option value="network">Network share</option>
            </select>
            <span class="mono-muted">▾</span>
        </div>
    </div>

    <div class="fpr-workspace">
        <div class="fpr-left-col">
            <div class="card">
                <div class="card-header">
                    <span class="card-title">Managed printer directory</span>
                    <span class="mono-meta" id="printerDefinitionsMeta"><?= count($printers) ?> of <?= count($printers) ?> definitions</span>
                </div>
                <div class="fi-table-wrap">
                    <table class="fi-table" id="printersTable">
                        <thead>
                            <tr>
                                <th>Printer</th>
                                <th>Model</th>
                                <th>Address / queue</th>
                                <th>Assignment</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody id="printersTableBody">
                            <?php foreach ($printers as $idx => $pr): ?>
                                <tr class="fi-row <?= $idx === 0 ? 'is-selected' : '' ?>" data-printer-id="<?= (int)($pr['id'] ?? 0) ?>">
                                    <td class="fi-td-name fg-mono"><?= htmlspecialchars((string)($pr['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars((string)($pr['model'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="fg-mono fi-td-mono"><?= htmlspecialchars((string)($pr['address_queue'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="fg-mono fi-td-mono"><?= htmlspecialchars((string)($pr['assignment'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="fi-td-dots"><button type="button" class="fx-dots" data-fog-menu="printer" data-fog-id="<?= (int)($pr['id'] ?? 0) ?>" title="Akce" aria-label="Akce">⋮</button></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="fi-table-footer">
                    <span id="printersFooterCount">Showing 1–<?= count($printers) ?> of <?= count($printers) ?> printers</span>
                    <div class="fi-pagination">
                        <span class="fi-page-disabled">‹ Previous</span>
                        <span>1</span>
                        <span class="fi-page-disabled">Next ›</span>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <span class="card-title">Host assignment preview</span>
                    <a href="?page=hosts" class="link-primary"><?= htmlspecialchars($previewHeaderLabel, ENT_QUOTES, 'UTF-8') ?></a>
                </div>
                <div class="fi-table-wrap">
                    <table class="fi-table">
                        <thead>
                            <tr>
                                <th>Host</th>
                                <th>Assigned printer</th>
                                <th>Default</th>
                                <th>Client policy</th>
                            </tr>
                        </thead>
                        <tbody id="printerPreviewBody">
                            <?php
                            $previewRows = is_array($selectedPrinter['host_preview'] ?? null) ? $selectedPrinter['host_preview'] : [];
                            if (empty($previewRows)): ?>
                                <tr>
                                    <td colspan="4" class="col-muted">No sample host assignments for this printer.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($previewRows as $pv): ?>
                                    <tr>
                                        <td class="fi-td-name fg-mono"><?= htmlspecialchars((string)($pv['host'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td class="fg-mono fi-td-mono"><?= htmlspecialchars((string)($pv['printer'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars((string)($pv['default'] ?? 'No'), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td class="col-muted"><?= htmlspecialchars((string)($pv['policy'] ?? 'Add only'), ENT_QUOTES, 'UTF-8') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="fpr-right-col">
            <div class="fpr-detail-card">
                <div class="fpr-detail-top">
                    <div class="fpr-detail-name fg-mono" id="printerDetailName"><?= htmlspecialchars((string)($selectedPrinter['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="fpr-detail-model" id="printerDetailModel"><?= htmlspecialchars((string)($selectedPrinter['model'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                </div>
                <div class="fpr-detail-body">
                    <div>
                        <span class="fg-badge fg-badge--deploying">
                            <span class="fg-badge-dot"></span>
                            <span id="printerDetailBadge"><?= htmlspecialchars((string)($selectedPrinter['badge_label'] ?? 'Managed definition'), ENT_QUOTES, 'UTF-8') ?></span>
                        </span>
                    </div>

                    <div class="fpr-kv-list">
                        <div class="fpr-kv-row">
                            <span class="fpr-k">Type</span>
                            <span class="fpr-v" id="printerDetailType"><?= htmlspecialchars((string)($selectedPrinter['type_label'] ?? 'TCP/IP printer'), ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        <div class="fpr-kv-row">
                            <span class="fpr-k">IP address</span>
                            <span class="fpr-v fg-mono" id="printerDetailIp"><?= htmlspecialchars((string)($selectedPrinter['ip_address'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        <div class="fpr-kv-row">
                            <span class="fpr-k">Port</span>
                            <span class="fpr-v fg-mono" id="printerDetailPort"><?= htmlspecialchars((string)($selectedPrinter['port_queue'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        <div class="fpr-kv-row">
                            <span class="fpr-k">Assigned group</span>
                            <span class="fpr-v" id="printerDetailGroup"><?= htmlspecialchars((string)($selectedPrinter['assigned_group'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        <div class="fpr-kv-row">
                            <span class="fpr-k">Default printer</span>
                            <span class="fpr-v" id="printerDetailDefault"><?= htmlspecialchars((string)($selectedPrinter['default_printer'] ?? 'No'), ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                    </div>

                    <div class="fpr-driver-box">
                        <div class="fpr-driver-label">Driver configuration</div>
                        <div class="fpr-driver-title" id="printerDriverTitle"><?= htmlspecialchars((string)($selectedPrinter['driver_title'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="fpr-driver-path fg-mono" id="printerDriverPath"><?= htmlspecialchars((string)($selectedPrinter['driver_path'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="fpr-driver-arch fg-mono" id="printerDriverArch"><?= htmlspecialchars((string)($selectedPrinter['driver_arch'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                    </div>

                    <div class="fpr-detail-actions">
                        <button type="button" class="btn btn-primary" id="btnEditPrinter">Edit printer</button>
                        <button type="button" class="btn btn-secondary" id="btnAssignPrinter">Assign to hosts</button>
                        <button type="button" class="btn btn-secondary fx-text-danger" id="btnDeletePrinter">Delete</button>
                    </div>
                </div>
            </div>

            <div class="fi-tip-box">
                <div class="fi-tip-title">Assignments, not live print status</div>
                <div class="fi-tip-desc"><?= htmlspecialchars($previewNote, ENT_QUOTES, 'UTF-8') ?></div>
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
    const printers = <?= $printersJson ?>;
    window.fogItems = Object.assign(window.fogItems || {}, { printer: printers });
    if (!Array.isArray(printers) || printers.length === 0) return;

    let selectedId = printers[0] ? printers[0].id : 0;
    const tbody = document.getElementById('printersTableBody');
    const previewBody = document.getElementById('printerPreviewBody');
    const searchInput = document.getElementById('printerSearchInput');
    const groupFilter = document.getElementById('printerGroupFilter');
    const typeFilter = document.getElementById('printerTypeFilter');
    const footerCount = document.getElementById('printersFooterCount');
    const defsMeta = document.getElementById('printerDefinitionsMeta');
    const feedback = document.getElementById('printersFeedback');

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
        document.getElementById('printerDetailName').textContent = item.name || '';
        document.getElementById('printerDetailModel').textContent = item.model || '';
        document.getElementById('printerDetailBadge').textContent = item.badge_label || 'Managed definition';
        document.getElementById('printerDetailType').textContent = item.type_label || 'TCP/IP printer';
        document.getElementById('printerDetailIp').textContent = item.ip_address || '';
        document.getElementById('printerDetailPort').textContent = item.port_queue || '';
        document.getElementById('printerDetailGroup').textContent = item.assigned_group || '';
        document.getElementById('printerDetailDefault').textContent = item.default_printer || 'No';
        document.getElementById('printerDriverTitle').textContent = item.driver_title || '';
        document.getElementById('printerDriverPath').textContent = item.driver_path || '';
        document.getElementById('printerDriverArch').textContent = item.driver_arch || '';

        const rows = Array.isArray(item.host_preview) ? item.host_preview : [];
        if (rows.length === 0) {
            previewBody.innerHTML = '<tr><td colspan="4" class="col-muted">No sample host assignments for this printer.</td></tr>';
            return;
        }
        previewBody.innerHTML = rows.map((r) => `<tr>
            <td class="fi-td-name fg-mono">${escapeHtml(r.host)}</td>
            <td class="fg-mono fi-td-mono">${escapeHtml(r.printer)}</td>
            <td>${escapeHtml(r.default || 'No')}</td>
            <td class="col-muted">${escapeHtml(r.policy || 'Add only')}</td>
        </tr>`).join('');
    }

    function getFiltered() {
        const q = (searchInput?.value || '').trim().toLowerCase();
        const g = groupFilter?.value || 'all';
        const t = typeFilter?.value || 'all';

        return printers.filter((item) => {
            const matchQ = !q ||
                String(item.name || '').toLowerCase().includes(q) ||
                String(item.model || '').toLowerCase().includes(q) ||
                String(item.address_queue || '').toLowerCase().includes(q);
            const matchG = g === 'all' || item.group_slug === g;
            const matchT = t === 'all' || item.type_family === t;
            return matchQ && matchG && matchT;
        });
    }

    function renderTable() {
        const filtered = getFiltered();
        if (filtered.length > 0 && !filtered.some((x) => x.id === selectedId)) {
            selectedId = filtered[0].id;
        }

        tbody.innerHTML = filtered.map((item) => {
            const isSel = item.id === selectedId;
            return `<tr class="fi-row ${isSel ? 'is-selected' : ''}" data-printer-id="${item.id}">
                <td class="fi-td-name fg-mono">${escapeHtml(item.name)}</td>
                <td>${escapeHtml(item.model)}</td>
                <td class="fg-mono fi-td-mono">${escapeHtml(item.address_queue)}</td>
                <td class="fg-mono fi-td-mono">${escapeHtml(item.assignment)}</td>
                <td class="fi-td-dots"><button type="button" class="fx-dots" data-fog-menu="printer" data-fog-id="${item.id}" title="Akce" aria-label="Akce">⋮</button></td>
            </tr>`;
        }).join('');

        if (footerCount) {
            footerCount.textContent = `Showing ${filtered.length > 0 ? 1 : 0}–${filtered.length} of ${printers.length} printers`;
        }
        if (defsMeta) {
            defsMeta.textContent = `${filtered.length} of ${printers.length} definitions`;
        }

        const activeItem = printers.find((x) => x.id === selectedId) || filtered[0];
        if (activeItem) renderDetail(activeItem);
    }

    tbody?.addEventListener('click', (e) => {
        const row = e.target.closest('tr[data-printer-id]');
        if (!row) return;
        selectedId = Number(row.getAttribute('data-printer-id'));
        renderTable();
    });

    [searchInput, groupFilter, typeFilter].forEach((el) => {
        el?.addEventListener('input', renderTable);
        el?.addEventListener('change', renderTable);
    });

    const current = () => printers.find((x) => x.id === selectedId);
    const need = (fn) => () => { const it = current(); if (it) fn(it); else window.FogUI.toast('Nejdřív vyberte tiskárnu.', 'error'); };
    document.getElementById('btnEditPrinter')?.addEventListener('click', need((it) => window.FogActions.editPrinter(it)));
    document.getElementById('btnAssignPrinter')?.addEventListener('click', need((it) => window.FogActions.assignPrinter(it)));
    document.getElementById('btnDeletePrinter')?.addEventListener('click', need((it) => window.FogActions.deletePrinter(it)));
    document.getElementById('btnAddPrinter')?.addEventListener('click', () => window.FogActions.addPrinter());
})();
</script>