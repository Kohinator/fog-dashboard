<?php
declare(strict_types=1);

/** @var array{counts: array<string, int>, hosts: array<int, array<string, mixed>>, groups: array<int, string>} $data */
$counts = $data['counts'];
$allHosts = $data['hosts'];
$groups = $data['groups'];

// 1. Načtení filtrů a vybraného hosta z URL ($_GET)
$searchQuery = trim((string)($_GET['q'] ?? ''));
$selectedGroup = trim((string)($_GET['group'] ?? ''));
$selectedStatus = trim((string)($_GET['status'] ?? ''));
$bulkMode = isset($_GET['bulk']) && $_GET['bulk'] === '1';
$requestedHostId = isset($_GET['host_id']) ? (int)$_GET['host_id'] : 0;

// 2. Filtrování hostů v PHP
$filteredHosts = array_values(array_filter($allHosts, static function (array $h) use ($searchQuery, $selectedGroup, $selectedStatus): bool {
    if ($selectedGroup !== '' && ($h['group'] ?? '') !== $selectedGroup) {
        return false;
    }
    if ($selectedStatus !== '' && ($h['status'] ?? '') !== $selectedStatus) {
        return false;
    }
    if ($searchQuery !== '') {
        $haystack = strtolower(
            ($h['name'] ?? '') . ' ' .
            ($h['ip'] ?? '') . ' ' .
            ($h['mac'] ?? '') . ' ' .
            ($h['group'] ?? '') . ' ' .
            ($h['image'] ?? '')
        );
        if (!str_contains($haystack, strtolower($searchQuery))) {
            return false;
        }
    }
    return true;
}));

// 3. Určení aktuálně vybraného hosta pro pravý panel
$selectedHost = null;
if ($requestedHostId > 0) {
    foreach ($allHosts as $h) {
        if ((int)$h['id'] === $requestedHostId) {
            $selectedHost = $h;
            break;
        }
    }
}
if ($selectedHost === null) {
    foreach ($filteredHosts as $h) {
        if (!empty($h['selected'])) {
            $selectedHost = $h;
            break;
        }
    }
}
if ($selectedHost === null && !empty($filteredHosts)) {
    $selectedHost = $filteredHosts[0];
}

// Stránkování (25 na stránku)
$perPage = 25;
$totalFiltered = count($filteredHosts);
$pageCount = max(1, (int)ceil($totalFiltered / $perPage));
$currentPageNo = max(1, min($pageCount, (int)($_GET['p'] ?? 1)));
$pagedHosts = array_slice($filteredHosts, ($currentPageNo - 1) * $perPage, $perPage);
$isDemo = $fog->isDemoMode();

// Pomocná funkce pro sestavení URL se zachováním filtrů
$buildUrl = static function (array $overrides = []) use ($searchQuery, $selectedGroup, $selectedStatus, $bulkMode, $selectedHost, $currentPageNo): string {
    $params = [
        'page' => 'hosts',
        'q' => $searchQuery,
        'group' => $selectedGroup,
        'status' => $selectedStatus,
        'bulk' => $bulkMode ? '1' : '',
        'host_id' => $selectedHost ? (string)$selectedHost['id'] : '',
        'p' => $currentPageNo > 1 ? (string)$currentPageNo : '',
    ];
    foreach ($overrides as $k => $v) {
        $params[$k] = (string)$v;
    }
    $params = array_filter($params, static fn(string $v): bool => $v !== '');
    return '?' . http_build_query($params);
};
?>

<!-- DEMO BANNER -->
<?php if ($isDemo): ?>
<div class="demo-banner">
    <svg width="14" height="14" viewBox="0 0 14 14" fill="none">
        <path d="M5.25 0V4.2C5.25 4.43 5.18 4.67 5.04 4.87L2.15 9.1L0.21 11.93C-0.15 12.46 0.23 13.2 0.88 13.82C1.15 13.94 1.45 14 1.75 14H12.25C12.55 14 12.85 13.94 13.12 13.82C13.77 13.2 14.15 12.46 13.79 11.93L11.85 9.1L8.96 4.87C8.82 4.67 8.75 4.43 8.75 4.2V0M3.94 0H10.06M2.15 9.1H11.85" stroke="#087F79" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round"/>
    </svg>
    <span class="demo-badge">DEMO DATA</span>
    <span class="demo-text">Illustrative environment. No live server is connected.</span>
    <span class="demo-snapshot">SNAPSHOT · <?= gmdate('d M Y, H:i') ?> UTC</span>
</div>
<?php endif; ?>

<!-- PAGE HEADER -->
<div class="page-header">
    <div>
        <h1 class="page-title">Hosts</h1>
        <p class="page-subtitle">Registered computers, network identities and imaging assignments.</p>
    </div>
    <div class="header-actions">
        <a href="#" class="btn btn-secondary" data-fog-action="importHosts">
            <svg width="14" height="14" viewBox="0 0 14 14" fill="none">
                <path d="M7 8.75V1.75M9.91667 5.83333L7 8.75L4.08333 5.83333M12.25 8.75V11.0833C12.25 11.3928 12.1271 11.6895 11.9083 11.9083C11.6895 12.1271 11.3928 12.25 11.0833 12.25H2.91667C2.60725 12.25 2.3105 12.1271 2.09171 11.9083C1.87292 11.6895 1.75 11.3928 1.75 11.0833V8.75" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            Import hosts
        </a>
        <a href="#" class="btn btn-primary" data-fog-action="registerHost">
            <svg width="14" height="14" viewBox="0 0 16 16" fill="none">
                <path d="M1 8H15M8 1V15" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
            </svg>
            Register a host
        </a>
    </div>
</div>

<!-- STAT CARDS -->
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-label">Registered hosts</div>
        <div class="stat-value"><?= (int)$counts['hosts'] ?></div>
        <div class="stat-sub">Across <?= (int)$counts['groups'] ?> groups</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Idle</div>
        <div class="stat-value"><?= (int)$counts['idle'] ?></div>
        <div class="stat-sub">No active imaging task</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Deploying</div>
        <div class="stat-value"><?= (int)$counts['deploying'] ?></div>
        <div class="stat-sub">Imaging tasks in progress</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Queued</div>
        <div class="stat-value"><?= (int)$counts['queued'] ?></div>
        <div class="stat-sub">Waiting for a free slot / PXE boot</div>
    </div>
</div>

<!-- FILTER TOOLBAR (ČISTÉ PHP FORMULÁŘOVÉ ODESÍLÁNÍ) -->
<form method="get" action="" class="hosts-filter-bar">
    <input type="hidden" name="page" value="hosts">
    <?php if ($selectedHost): ?>
        <input type="hidden" name="host_id" value="<?= (int)$selectedHost['id'] ?>">
    <?php endif; ?>
    <?php if ($bulkMode): ?>
        <input type="hidden" name="bulk" value="1">
    <?php endif; ?>

    <div class="hosts-search-input">
        <svg width="13" height="13" viewBox="0 0 13 13" fill="none">
            <circle cx="5.5" cy="5.5" r="4.5" stroke="#6D7A83" stroke-width="1.4"/>
            <path d="M9 9L12 12" stroke="#6D7A83" stroke-width="1.4" stroke-linecap="round"/>
        </svg>
        <input type="text"
               name="q"
               value="<?= htmlspecialchars($searchQuery) ?>"
               placeholder="Search hostname, IP address or MAC...">
    </div>

    <div class="filter-select-wrap">
        <svg width="12" height="12" viewBox="0 0 16 17" fill="none">
            <path d="M1.5 5.5L8 12L14.5 5.5" stroke="#202B33" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
        <select name="group" class="filter-select" onchange="this.form.submit()">
            <option value="">All groups</option>
            <?php foreach ($groups as $g): ?>
                <option value="<?= htmlspecialchars($g) ?>" <?= $selectedGroup === $g ? 'selected' : '' ?>>
                    <?= htmlspecialchars($g) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="filter-select-wrap">
        <svg width="12" height="12" viewBox="0 0 16 17" fill="none">
            <path d="M1.5 5.5L8 12L14.5 5.5" stroke="#202B33" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
        <select name="status" class="filter-select" onchange="this.form.submit()">
            <option value="">All statuses</option>
            <option value="idle" <?= $selectedStatus === 'idle' ? 'selected' : '' ?>>Idle</option>
            <option value="deploying" <?= $selectedStatus === 'deploying' ? 'selected' : '' ?>>In progress</option>
            <option value="queued" <?= $selectedStatus === 'queued' ? 'selected' : '' ?>>Queued</option>
        </select>
    </div>

    <?php if ($searchQuery !== '' || $selectedGroup !== '' || $selectedStatus !== ''): ?>
        <a href="?page=hosts" class="btn btn-secondary">Reset filters</a>
    <?php else: ?>
        <button type="submit" class="btn btn-secondary">
            <svg width="12" height="12" viewBox="0 0 16 17" fill="none">
                <path d="M1.5 5.5L8 12L14.5 5.5" stroke="#202B33" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            Apply filters
        </button>
    <?php endif; ?>
</form>

<!-- MAIN CONTENT GRID -->
<div class="hosts-main-grid">
    <!-- LEFT COLUMN: TABLE + HOST MANAGEMENT -->
    <form method="post" action="#" class="hosts-left-col" id="hosts-bulk-form" onsubmit="return false;">
        <!-- HOST INVENTORY CARD -->
        <div class="card">
            <div class="card-header">
                <div class="card-title">Host inventory</div>
                <a href="<?= htmlspecialchars($buildUrl(['bulk' => $bulkMode ? '' : '1'])) ?>" class="bulk-toggle-link">
                    <?= $bulkMode ? 'Cancel selection' : 'Select hosts for bulk actions' ?>
                </a>
            </div>

            <div class="table-wrap">
                <table class="fog-table hosts-table">
                    <thead>
                        <tr>
                            <?php if ($bulkMode): ?>
                                <th style="width: 32px;">
                                    <input type="checkbox" id="bulk-select-all" title="Select all">
                                </th>
                            <?php endif; ?>
                            <th style="width: 120px;">Host</th>
                            <th style="width: 165px;">Network identity</th>
                            <th style="width: 115px;">Group</th>
                            <th>Assigned image</th>
                            <th style="width: 96px;">Status</th>
                            <th style="width: 24px;"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($filteredHosts)): ?>
                            <tr>
                                <td colspan="<?= $bulkMode ? 7 : 6 ?>" style="text-align: center; padding: 24px; color: var(--text-muted);">
                                    No hosts match the current filters.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($pagedHosts as $h): ?>
                                <?php
                                $isSelected = ($selectedHost && (int)$selectedHost['id'] === (int)$h['id']);
                                $statusClass = 'badge-' . $h['status'];
                                $statusLabel = ucfirst((string)$h['status']);
                                $rowUrl = $buildUrl(['host_id' => (string)$h['id']]);
                                ?>
                                <tr class="host-row <?= $isSelected ? 'selected' : '' ?>"
                                    onclick="window.location.href='<?= htmlspecialchars($rowUrl, ENT_QUOTES) ?>'">
                                    <?php if ($bulkMode): ?>
                                        <td class="fx-cb-cell" onclick="event.stopPropagation(); if (event.target === this) { this.querySelector('input').click(); }">
                                            <input type="checkbox" name="selected_hosts[]" class="host-bulk-cb" value="<?= (int)$h['id'] ?>">
                                        </td>
                                    <?php endif; ?>
                                    <td class="mono-bold"><?= htmlspecialchars((string)$h['name']) ?></td>
                                    <td class="mono-muted">
                                        <div><?= htmlspecialchars((string)$h['ip']) ?></div>
                                        <div><?= htmlspecialchars((string)$h['mac']) ?></div>
                                    </td>
                                    <td><?= htmlspecialchars((string)$h['group']) ?></td>
                                    <td><?= htmlspecialchars((string)$h['image']) ?></td>
                                    <td>
                                        <span class="badge <?= $statusClass ?>">
                                            <span class="badge-dot"></span>
                                            <?= $statusLabel ?>
                                        </span>
                                    </td>
                                    <td class="row-menu-cell" onclick="event.stopPropagation(); if (event.target === this) { this.querySelector('.fx-dots').click(); }"><button type="button" class="fx-dots" data-fog-menu="host" data-fog-item="<?= htmlspecialchars((string)json_encode($h), ENT_QUOTES, 'UTF-8') ?>" title="Akce" aria-label="Akce">⋮</button></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="table-footer">
                <div class="table-footer-info">
                    Showing <?= $totalFiltered === 0 ? 0 : (($currentPageNo - 1) * $perPage + 1) ?>–<?= min($totalFiltered, $currentPageNo * $perPage) ?> of <?= $totalFiltered ?> hosts<?= $totalFiltered !== (int)$counts['hosts'] ? ' (filtered from ' . (int)$counts['hosts'] . ')' : '' ?> · <?= $perPage ?> per page
                </div>
                <div class="table-pagination">
                    <?php if ($currentPageNo > 1): ?>
                        <a class="page-nav" href="<?= htmlspecialchars($buildUrl(['p' => $currentPageNo - 1])) ?>">‹ Previous</a>
                    <?php else: ?>
                        <span class="page-nav disabled">‹ Previous</span>
                    <?php endif; ?>
                    <span class="page-current"><?= $currentPageNo ?> / <?= $pageCount ?></span>
                    <?php if ($currentPageNo < $pageCount): ?>
                        <a class="page-nav" href="<?= htmlspecialchars($buildUrl(['p' => $currentPageNo + 1])) ?>">Next ›</a>
                    <?php else: ?>
                        <span class="page-nav disabled">Next ›</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- HOST MANAGEMENT CARD -->
        <div class="card">
            <div class="card-header">
                <div class="card-title">Host management</div>
            </div>
            <div class="host-mgmt-body">
                <button type="button" data-bulk="deploy" class="btn btn-secondary bulk-action-btn" disabled>
                    <svg width="13" height="13" viewBox="0 0 14 14" fill="none">
                        <path d="M2 1.5L12.5 7L2 12.5V1.5Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/>
                    </svg>
                    Deploy selected
                </button>
                <button type="button" data-bulk="wol" class="btn btn-secondary bulk-action-btn" disabled>
                    <svg width="13" height="13" viewBox="0 0 14 14" fill="none">
                        <path d="M7 1.2V7M10.7 3.85C11.45 4.58 11.96 5.52 12.17 6.53C12.37 7.55 12.27 8.6 11.87 9.56C11.48 10.52 10.81 11.34 9.95 11.92C9.09 12.5 8.07 12.81 7.04 12.81C6 12.81 4.99 12.51 4.12 11.94C3.26 11.37 2.58 10.55 2.18 9.59C1.78 8.64 1.67 7.58 1.87 6.57C2.06 5.55 2.56 4.61 3.28 3.87" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>
                    </svg>
                    Wake on LAN
                </button>
                <button type="button" data-bulk="group" class="btn btn-secondary bulk-action-btn" disabled>
                    <svg width="13" height="13" viewBox="0 0 14 7" fill="none">
                        <path d="M7 0.5L13.5 3.5L7 6.5L0.5 3.5L7 0.5Z" stroke="currentColor" stroke-width="1.3" stroke-linejoin="round"/>
                    </svg>
                    Assign to group
                </button>
                <button type="button" data-bulk="inventory" class="btn btn-secondary bulk-action-btn" disabled>Inventory</button>
                <button type="button" data-bulk="delete" class="btn btn-secondary bulk-action-btn fx-text-danger" disabled>Delete</button>
                <span class="host-mgmt-hint" id="host-mgmt-hint"><?= $bulkMode ? 'Select records to enable bulk actions.' : 'Click “Select hosts for bulk actions” to choose hosts.' ?></span>
            </div>
        </div>
    </form>

    <!-- RIGHT COLUMN: SELECTED HOST INSPECTOR -->
    <?php if ($selectedHost): ?>
    <div class="inspector-card">
        <div class="inspector-header">
            <div class="inspector-kicker">SELECTED HOST</div>
            <div class="inspector-hostname"><?= htmlspecialchars((string)$selectedHost['name']) ?></div>
            <div>
                <span class="badge badge-<?= htmlspecialchars((string)$selectedHost['status']) ?>">
                    <span class="badge-dot"></span>
                    <?= ucfirst((string)$selectedHost['status']) ?>
                </span>
            </div>
        </div>

        <div class="inspector-body">
            <div class="insp-kv-list">
                <div class="insp-kv-row">
                    <span class="insp-k">IP address</span>
                    <span class="insp-v mono"><?= htmlspecialchars((string)$selectedHost['ip']) ?></span>
                </div>
                <div class="insp-kv-row">
                    <span class="insp-k">MAC</span>
                    <span class="insp-v mono"><?= htmlspecialchars((string)$selectedHost['mac']) ?></span>
                </div>
                <div class="insp-kv-row">
                    <span class="insp-k">Group</span>
                    <span class="insp-v"><?= htmlspecialchars((string)$selectedHost['group']) ?></span>
                </div>
            </div>

            <div class="insp-section-title">Hardware</div>

            <div class="insp-kv-list">
                <div class="insp-kv-row">
                    <span class="insp-k">Model</span>
                    <span class="insp-v"><?= htmlspecialchars((string)$selectedHost['manufacturer']) ?></span>
                </div>
                <div class="insp-kv-row">
                    <span class="insp-k">CPU</span>
                    <span class="insp-v mono"><?= htmlspecialchars((string)$selectedHost['cpu']) ?></span>
                </div>
                <div class="insp-kv-row">
                    <span class="insp-k">RAM</span>
                    <span class="insp-v mono"><?= htmlspecialchars((string)$selectedHost['ram']) ?></span>
                </div>
                <div class="insp-kv-row">
                    <span class="insp-k">Storage</span>
                    <span class="insp-v mono"><?= htmlspecialchars((string)$selectedHost['storage']) ?></span>
                </div>
            </div>

            <div class="insp-deploy-box">
                <div class="insp-deploy-label">Last deployment</div>
                <div class="insp-deploy-image"><?= htmlspecialchars((string)$selectedHost['image']) ?></div>
                <div>
                    <span class="badge <?= $selectedHost['status'] === 'queued' ? 'badge-queued' : 'badge-deploying' ?>">
                        <span class="badge-dot"></span>
                        <?= htmlspecialchars((string)($selectedHost['deploy_result'] ?? 'Success')) ?>
                    </span>
                </div>
                <div class="insp-deploy-meta">
                    <?php
                    $parts = explode('·', (string)$selectedHost['size_duration']);
                    $duration = isset($parts[1]) ? trim($parts[1]) : (string)$selectedHost['size_duration'];
                    ?>
                    <?= htmlspecialchars((string)$selectedHost['last_deploy']) ?> · <?= htmlspecialchars($duration) ?>
                </div>
            </div>

            <?php $hostItem = htmlspecialchars((string)json_encode($selectedHost), ENT_QUOTES, 'UTF-8'); ?>
            <div class="insp-actions">
                <button type="button" class="btn btn-primary" data-fog-action="deployHost" data-fog-item="<?= $hostItem ?>">
                    <svg width="13" height="13" viewBox="0 0 14 14" fill="none">
                        <path d="M2 1.5L12.5 7L2 12.5V1.5Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/>
                    </svg>
                    Deploy image
                </button>
                <button type="button" class="btn btn-secondary" data-fog-action="editHost" data-fog-item="<?= $hostItem ?>">
                    Edit host
                </button>
            </div>
            <div class="fx-btn-row">
                <button type="button" class="btn-sub" data-fog-action="captureHost" data-fog-item="<?= $hostItem ?>">Capture</button>
                <button type="button" class="btn-sub" data-fog-action="wolHost" data-fog-item="<?= $hostItem ?>">Wake on LAN</button>
                <button type="button" class="btn-sub" data-fog-action="inventoryHost" data-fog-item="<?= $hostItem ?>">Inventory</button>
                <button type="button" class="btn-sub" data-fog-action="snapinsHost" data-fog-item="<?= $hostItem ?>">Snapins</button>
                <?php if (!empty($selectedHost['task_id'])): ?>
                    <button type="button" class="btn-sub" data-fog-action="cancelTask" data-fog-item="<?= htmlspecialchars((string)json_encode(['id' => $selectedHost['task_id'], 'host' => $selectedHost['name']]), ENT_QUOTES, 'UTF-8') ?>">Cancel task</button>
                <?php endif; ?>
                <button type="button" class="btn-sub danger" data-fog-action="deleteHost" data-fog-item="<?= $hostItem ?>">Delete</button>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php if ($bulkMode): ?>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const checkboxes = document.querySelectorAll('.host-bulk-cb');
    const selectAll = document.getElementById('bulk-select-all');
    const buttons = document.querySelectorAll('.bulk-action-btn');
    const hint = document.getElementById('host-mgmt-hint');

    function syncBulkButtons() {
        const count = document.querySelectorAll('.host-bulk-cb:checked').length;
        buttons.forEach(btn => btn.disabled = count === 0);
        if (hint) {
            hint.textContent = count > 0
                ? `${count} host(s) selected for bulk action.`
                : 'Select records to enable bulk actions.';
        }
    }

    selectAll?.addEventListener('change', () => {
        checkboxes.forEach(cb => cb.checked = selectAll.checked);
        syncBulkButtons();
    });

    checkboxes.forEach(cb => cb.addEventListener('change', syncBulkButtons));

    buttons.forEach(btn => btn.addEventListener('click', () => {
        const ids = Array.from(document.querySelectorAll('.host-bulk-cb:checked')).map(cb => Number(cb.value));
        window.FogActions.bulkHosts(btn.dataset.bulk, ids);
    }));
});
</script>
<?php endif; ?>