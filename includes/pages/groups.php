<?php
declare(strict_types=1);

require_once __DIR__ . '/../FogClient.php';

/** @var FogClient $fogClient */
$fogClient = $fogClient ?? new FogClient();

if (!isset($data) || !isset($data['groups']) || !isset($data['summary'])) {
    $data = $fogClient->getGroupsData();
}

$isDemoMode = $fogClient->isDemoMode();
$summary = $data['summary'];
$groups = $data['groups'];
$availableImages = $data['images'];
$flashMessage = null;
$flashType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = (string)$_POST['action'];

    if ($action === 'create_group') {
        $newName = trim((string)($_POST['group_name'] ?? ''));
        $newDesc = trim((string)($_POST['group_description'] ?? ''));
        $newImage = trim((string)($_POST['group_image'] ?? 'Win11-Edu-24H2'));

        $res = $fogClient->createGroup($newName, $newDesc);
        $flashMessage = $res['message'];
        $flashType = $res['ok'] ? 'success' : 'error';

        if ($res['ok'] && $newName !== '') {
            if ($isDemoMode) {
                array_unshift($groups, [
                    'id' => count($groups) + 1,
                    'name' => $newName,
                    'subnet' => '10.0.' . (130 + count($groups)) . '.0/24',
                    'hosts_count' => 0,
                    'status' => 'idle',
                    'status_label' => 'Idle',
                    'detail_status_label' => 'All hosts idle',
                    'image' => $newImage,
                    'snapins_count' => 0,
                    'printer' => 'None',
                    'members' => [],
                ]);
                $summary['total_groups'] = (int)$summary['total_groups'] + 1;
            } else {
                $data = $fogClient->getGroupsData();
                $summary = $data['summary'];
                $groups = $data['groups'];
            }
        }
    } elseif ($action === 'deploy_group') {
        $groupId = (int)($_POST['target_group_id'] ?? 0);
        $groupName = trim((string)($_POST['target_group_name'] ?? 'Group'));

        $res = $fogClient->deployGroup($groupId);
        $flashMessage = $res['ok']
            ? "Deployment task queued for \"{$groupName}\"."
            : $res['message'];
        $flashType = $res['ok'] ? 'success' : 'error';
    }
}

$selectedGroup = $groups[0] ?? null;
$serverHost = defined('FOG_URL') ? (parse_url((string)constant('FOG_URL'), PHP_URL_HOST) ?: '10.0.0.1') : '10.0.0.1';
?>

<div class="fg-page">
  <!-- 1. DEMO DATA BANNER -->
  <?php if ($isDemoMode): ?>
  <div class="fg-demo-banner">
    <svg width="14" height="14" viewBox="0 0 14 14" fill="none" aria-hidden="true">
      <path d="M5.25 1.5H8.75M5.25 1.5V4.2C5.25 4.43 5.18 4.67 5.04 4.87L1.21 10.43C0.66 11.24 1.24 12.35 2.22 12.35H11.78C12.76 12.35 13.34 11.24 12.79 10.43L8.96 4.87C8.82 4.67 8.75 4.43 8.75 4.2V1.5" stroke="#087F79" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/>
    </svg>
    <span class="fg-demo-badge">DEMO DATA</span>
    <span class="fg-demo-text">Illustrative environment. No live server is connected.</span>
    <span class="fg-demo-time fg-mono">SNAPSHOT · 24 OCT 2026, 14:32 UTC</span>
  </div>
  <?php endif; ?>

  <?php if ($flashMessage !== null): ?>
  <div class="fg-flash fg-flash--<?= htmlspecialchars($flashType, ENT_QUOTES, 'UTF-8') ?>" id="fgFlashBanner">
    <span><?= htmlspecialchars($flashMessage, ENT_QUOTES, 'UTF-8') ?></span>
    <button type="button" class="fg-flash-close" onclick="document.getElementById('fgFlashBanner').remove()">✕</button>
  </div>
  <?php endif; ?>

  <!-- 2. HEADER -->
  <div class="fg-header">
    <div>
      <h1 class="fg-title">Groups</h1>
      <p class="fg-subtitle">Organize hosts and apply shared imaging, software and printer assignments.</p>
    </div>
    <div class="fg-actions">
      <button type="button" class="fg-btn fg-btn-secondary" id="fgExportBtn">
        <svg width="14" height="14" viewBox="0 0 14 14" fill="none">
          <path d="M7 8.75V1.75M9.91667 5.83333L7 8.75L4.08333 5.83333M12.25 8.75V11.0833C12.25 11.3928 12.1271 11.6895 11.9083 11.9083C11.6895 12.1271 11.3928 12.25 11.0833 12.25H2.91667C2.60725 12.25 2.3105 12.1271 2.09171 11.9083C1.87292 11.6895 1.75 11.3928 1.75 11.0833V8.75" stroke="#202B33" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
        <span>Export groups</span>
      </button>
      <button type="button" class="fg-btn fg-btn-primary" id="fgOpenCreateModal">
        <svg width="14" height="14" viewBox="0 0 16 16" fill="none">
          <path d="M1 8H8M8 8H15M8 8V1M8 8V15" stroke="white" stroke-width="1.8" stroke-linecap="round"/>
        </svg>
        <span>Create group</span>
      </button>
    </div>
  </div>

  <!-- 3. KPI CARDS -->
  <div class="fg-kpi-grid">
    <div class="fg-kpi-card">
      <div class="fg-kpi-label">Host groups</div>
      <div class="fg-kpi-value"><?= (int)$summary['total_groups'] ?></div>
      <div class="fg-kpi-sub"><?= (int)$summary['organized_hosts'] ?> hosts organized</div>
    </div>
    <div class="fg-kpi-card">
      <div class="fg-kpi-label">Active groups</div>
      <div class="fg-kpi-value"><?= (int)$summary['active_groups'] ?></div>
      <div class="fg-kpi-sub"><?= htmlspecialchars((string)$summary['active_groups_label'], ENT_QUOTES, 'UTF-8') ?></div>
    </div>
    <div class="fg-kpi-card">
      <div class="fg-kpi-label">Scheduled deployment</div>
      <div class="fg-kpi-value"><?= htmlspecialchars((string)$summary['scheduled_time'], ENT_QUOTES, 'UTF-8') ?></div>
      <div class="fg-kpi-sub"><?= htmlspecialchars((string)$summary['scheduled_label'], ENT_QUOTES, 'UTF-8') ?></div>
    </div>
    <div class="fg-kpi-card">
      <div class="fg-kpi-label">Assignment coverage</div>
      <div class="fg-kpi-value"><?= (int)$summary['coverage_percent'] ?>%</div>
      <div class="fg-kpi-sub"><?= htmlspecialchars((string)$summary['coverage_label'], ENT_QUOTES, 'UTF-8') ?></div>
    </div>
  </div>

  <!-- 4. SEARCH & FILTER BAR -->
  <div class="fg-filters">
    <div class="fg-search-wrap">
      <svg width="14" height="14" viewBox="0 0 14 14" fill="none">
        <circle cx="6.1" cy="6.1" r="4.9" stroke="#6D7A83" stroke-width="1.5"/>
        <path d="M9.8 9.8L12.6 12.6" stroke="#6D7A83" stroke-width="1.5" stroke-linecap="round"/>
      </svg>
      <input type="text" id="fgSearchInput" class="fg-search-input" placeholder="Search groups or assigned images...">
    </div>

    <div class="fg-select-wrap">
      <svg width="13" height="13" viewBox="0 0 13 13" fill="none" aria-hidden="true">
        <path d="M1.5 2.5H11.5L7.75 7.1V10.5L5.25 11.5V7.1L1.5 2.5Z" stroke="#202B33" stroke-width="1.4" stroke-linejoin="round"/>
      </svg>
      <select id="fgImageFilter" class="fg-select" aria-label="Filter by image">
        <option value="all">All images</option>
        <?php foreach ($availableImages as $img): ?>
          <option value="<?= htmlspecialchars(strtolower((string)$img), ENT_QUOTES, 'UTF-8') ?>">
            <?= htmlspecialchars((string)$img, ENT_QUOTES, 'UTF-8') ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="fg-select-wrap">
      <svg width="13" height="13" viewBox="0 0 13 13" fill="none" aria-hidden="true">
        <path d="M1.5 2.5H11.5L7.75 7.1V10.5L5.25 11.5V7.1L1.5 2.5Z" stroke="#202B33" stroke-width="1.4" stroke-linejoin="round"/>
      </svg>
      <select id="fgActivityFilter" class="fg-select" aria-label="Filter by activity">
        <option value="all">All activity</option>
        <option value="deploying">Deploying</option>
        <option value="queued">Queued</option>
        <option value="idle">Idle</option>
      </select>
    </div>
  </div>

  <!-- 5. MAIN WORKSPACE (LEFT GRID + RIGHT INSPECTOR) -->
  <div class="fg-workspace">
    <!-- Levý sloupec -->
    <div class="fg-groups-col">
      <div class="fg-section-head">
        <span class="fg-section-title">All groups</span>
        <span class="fg-section-meta fg-mono" id="fgVisibleMeta"><?= (int)$summary['total_groups'] ?> TOTAL · DEFAULT VIEW</span>
      </div>

      <div class="fg-cards-grid" id="fgCardsGrid">
        <?php foreach ($groups as $index => $group): ?>
          <?php
            $status = (string)($group['status'] ?? 'idle');
            $badgeClass = match ($status) {
                'deploying' => 'fg-badge--deploying',
                'queued' => 'fg-badge--queued',
                default => 'fg-badge--idle',
            };
          ?>
          <div
            class="fg-group-card <?= $index === 0 ? 'is-selected' : '' ?>"
            data-group='<?= htmlspecialchars((string)json_encode($group, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>'
            data-name="<?= htmlspecialchars(strtolower((string)$group['name']), ENT_QUOTES, 'UTF-8') ?>"
            data-image="<?= htmlspecialchars(strtolower((string)$group['image']), ENT_QUOTES, 'UTF-8') ?>"
            data-status="<?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>"
            data-hosts="<?= (int)$group['hosts_count'] ?>"
            style="<?= $index >= 6 ? 'display:none;' : '' ?>"
          >
            <div class="fg-card-top">
              <div class="fg-card-icon">
                <svg width="16" height="16" viewBox="0 0 17 17" fill="none">
                  <path d="M8.5 1.5L15.5 4.8L8.5 8.1L1.5 4.8L8.5 1.5Z" stroke="#087F79" stroke-width="1.5" stroke-linejoin="round"/>
                  <path d="M1.5 8.5L8.5 11.8L15.5 8.5" stroke="#087F79" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                  <path d="M1.5 12.2L8.5 15.5L15.5 12.2" stroke="#087F79" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
              </div>
              <div class="fg-card-title-wrap">
                <div class="fg-card-name"><?= htmlspecialchars((string)$group['name'], ENT_QUOTES, 'UTF-8') ?></div>
                <div class="fg-card-subnet fg-mono"><?= htmlspecialchars((string)$group['subnet'], ENT_QUOTES, 'UTF-8') ?></div>
              </div>
              <div class="fg-card-dots" title="Group options">⋮</div>
            </div>

            <div class="fg-card-mid">
              <div class="fg-hosts-num">
                <span class="fg-hosts-count"><?= (int)$group['hosts_count'] ?></span>
                <span class="fg-hosts-unit">hosts</span>
              </div>
              <span class="fg-badge <?= $badgeClass ?>">
                <span class="fg-badge-dot"></span>
                <span><?= htmlspecialchars((string)$group['status_label'], ENT_QUOTES, 'UTF-8') ?></span>
              </span>
            </div>

            <div class="fg-card-bottom">
              <span class="fg-card-image"><?= htmlspecialchars((string)$group['image'], ENT_QUOTES, 'UTF-8') ?></span>
              <span class="fg-card-manage">Manage ↗</span>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

      <!-- Stránkování pod kartami -->
      <div class="fg-pagination-bar">
        <span class="fg-pagination-info" id="fgPaginationInfo">Showing 6 of 12 groups · 164 hosts in this view</span>
        <div class="fg-pagination-btns">
          <button type="button" class="fg-btn fg-btn-secondary fg-btn-sm" id="fgPrevPageBtn" style="display:none;">← Previous page</button>
          <button type="button" class="fg-btn fg-btn-secondary fg-btn-sm" id="fgNextPageBtn">Next page →</button>
        </div>
      </div>

      <!-- Spodní zelený informační banner -->
      <div class="fg-callout">
        <div class="fg-callout-title">Group settings apply to every member</div>
        <div class="fg-callout-desc">Review image and snapin assignments before scheduling a group deployment. A host can inherit settings from multiple groups.</div>
      </div>
    </div>

    <!-- Pravý sloupec (2 samostatné karty + poznámka dole) -->
    <?php if ($selectedGroup !== null): ?>
    <aside class="fg-right-col">
      <!-- Karta 1: Detail skupiny -->
      <div class="fg-panel-card">
        <div class="fg-panel-head">
          <h2 class="fg-panel-title" id="fgDetailName"><?= htmlspecialchars((string)$selectedGroup['name'], ENT_QUOTES, 'UTF-8') ?></h2>
          <a href="?page=hosts" class="fg-panel-link">Edit group ↗</a>
        </div>

        <div>
          <span class="fg-badge fg-badge--<?= htmlspecialchars((string)$selectedGroup['status'], ENT_QUOTES, 'UTF-8') ?>" id="fgDetailBadge">
            <span class="fg-badge-dot"></span>
            <span id="fgDetailStatusLabel"><?= htmlspecialchars((string)$selectedGroup['detail_status_label'], ENT_QUOTES, 'UTF-8') ?></span>
          </span>
        </div>

        <div class="fg-kv-list">
          <div class="fg-kv-row">
            <span class="fg-kv-key">Members</span>
            <span class="fg-kv-val fg-kv-val--bold" id="fgDetailMembers"><?= (int)$selectedGroup['hosts_count'] ?> hosts</span>
          </div>
          <div class="fg-kv-row">
            <span class="fg-kv-key">Default image</span>
            <span class="fg-kv-val fg-mono" id="fgDetailImage"><?= htmlspecialchars((string)$selectedGroup['image'], ENT_QUOTES, 'UTF-8') ?></span>
          </div>
          <div class="fg-kv-row">
            <span class="fg-kv-key">Snapins</span>
            <span class="fg-kv-val" id="fgDetailSnapins"><?= (int)$selectedGroup['snapins_count'] ?> assigned</span>
          </div>
          <div class="fg-kv-row">
            <span class="fg-kv-key">Printer</span>
            <span class="fg-kv-val fg-mono" id="fgDetailPrinter"><?= htmlspecialchars((string)$selectedGroup['printer'], ENT_QUOTES, 'UTF-8') ?></span>
          </div>
        </div>

        <form method="POST" class="fg-deploy-form">
          <input type="hidden" name="action" value="deploy_group">
          <input type="hidden" name="target_group_id" id="fgDeployTargetId" value="<?= (int)$selectedGroup['id'] ?>">
          <input type="hidden" name="target_group_name" id="fgDeployTargetName" value="<?= htmlspecialchars((string)$selectedGroup['name'], ENT_QUOTES, 'UTF-8') ?>">
          <button type="submit" class="fg-btn fg-btn-primary">
            <svg width="13" height="13" viewBox="0 0 13 13" fill="none" aria-hidden="true">
              <path d="M3.25 2.25L10.25 6.5L3.25 10.75V2.25Z" stroke="white" stroke-width="1.4" stroke-linejoin="round"/>
            </svg>
            <span>Deploy to group</span>
          </button>
        </form>
      </div>

      <!-- Karta 2: Group members -->
      <div class="fg-panel-card">
        <div class="fg-panel-head">
          <h3 class="fg-panel-title">Group members</h3>
          <a href="?page=hosts" class="fg-panel-link" id="fgManageAllLink">Manage all <?= (int)$selectedGroup['hosts_count'] ?> ↗</a>
        </div>

        <div class="fg-members-table">
          <div class="fg-members-thead">
            <span>Host</span>
            <span>State</span>
          </div>
          <div id="fgMembersList">
            <?php foreach ($selectedGroup['members'] as $m): ?>
              <?php
                $mStatus = (string)($m['status'] ?? 'idle');
                $mBadge = match ($mStatus) {
                    'deploying' => 'fg-badge--deploying',
                    'queued' => 'fg-badge--queued',
                    default => 'fg-badge--idle',
                };
              ?>
              <div class="fg-member-row">
                <span class="fg-member-host fg-mono"><?= htmlspecialchars((string)$m['name'], ENT_QUOTES, 'UTF-8') ?></span>
                <span class="fg-badge <?= $mBadge ?>">
                  <span class="fg-badge-dot"></span>
                  <span><?= htmlspecialchars((string)$m['state_label'], ENT_QUOTES, 'UTF-8') ?></span>
                </span>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>

      <!-- Poznámka pod pravými kartami -->
      <p class="fg-right-note">
        <?= htmlspecialchars((string)$summary['next_scheduled_note'], ENT_QUOTES, 'UTF-8') ?>
      </p>
    </aside>
    <?php endif; ?>
  </div>

  <!-- 6. PAGE FOOTER -->
  <footer class="fg-footer fg-mono">
    <span>fog-primary · <?= htmlspecialchars((string)$serverHost, ENT_QUOTES, 'UTF-8') ?> · v1.5.10</span>
    <span><?= $isDemoMode ? 'ILLUSTRATIVE SNAPSHOT · NOT CONNECTED' : 'LIVE FOG API · CONNECTED' ?></span>
  </footer>
</div>

<!-- MODAL: CREATE GROUP -->
<div class="fg-modal-backdrop" id="fgCreateModal" aria-hidden="true">
  <div class="fg-modal">
    <div class="fg-section-head">
      <h3 class="fg-modal-title">Create new host group</h3>
      <button type="button" class="fg-modal-close" id="fgCloseCreateModal">✕</button>
    </div>
    <form method="POST" class="fg-modal-form">
      <input type="hidden" name="action" value="create_group">
      <div class="fg-field">
        <label for="group_name">Group name</label>
        <input type="text" id="group_name" name="group_name" placeholder="e.g. Computer Lab C" required>
      </div>
      <div class="fg-field">
        <label for="group_image">Default image</label>
        <select id="group_image" name="group_image">
          <?php foreach ($availableImages as $img): ?>
            <option value="<?= htmlspecialchars((string)$img, ENT_QUOTES, 'UTF-8') ?>">
              <?= htmlspecialchars((string)$img, ENT_QUOTES, 'UTF-8') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="fg-field">
        <label for="group_description">Description</label>
        <textarea id="group_description" name="group_description" rows="3" placeholder="Location, VLAN subnet or notes..."></textarea>
      </div>
      <div class="fg-modal-footer">
        <button type="button" class="fg-btn fg-btn-secondary" id="fgCancelCreateModal">Cancel</button>
        <button type="submit" class="fg-btn fg-btn-primary">Create group</button>
      </div>
    </form>
  </div>
</div>

<script>
(function () {
  const cards = Array.from(document.querySelectorAll('.fg-group-card'));
  const searchInput = document.getElementById('fgSearchInput');
  const topbarSearchInput = document.getElementById('globalSearchInput');
  const imageFilter = document.getElementById('fgImageFilter');
  const activityFilter = document.getElementById('fgActivityFilter');
  const visibleMeta = document.getElementById('fgVisibleMeta');
  const paginationInfo = document.getElementById('fgPaginationInfo');
  const prevPageBtn = document.getElementById('fgPrevPageBtn');
  const nextPageBtn = document.getElementById('fgNextPageBtn');
  const perPage = 6;
  let currentPage = 1;

  function renderView(externalQuery) {
    const rawQuery = typeof externalQuery === 'string'
      ? externalQuery
      : (searchInput?.value || '');
    const q = rawQuery.trim().toLowerCase();
    const img = imageFilter?.value || 'all';
    const act = activityFilter?.value || 'all';
    const isFiltered = Boolean(q || img !== 'all' || act !== 'all');

    const matched = cards.filter(card => {
      const name = card.dataset.name || '';
      const cardImg = card.dataset.image || '';
      const status = card.dataset.status || '';
      return (!q || name.includes(q) || cardImg.includes(q))
          && (img === 'all' || cardImg === img)
          && (act === 'all' || status === act);
    });

    const totalMatched = matched.length;
    const totalPages = Math.max(1, Math.ceil(totalMatched / perPage));
    if (currentPage > totalPages) currentPage = totalPages;

    const start = (currentPage - 1) * perPage;
    const end = start + perPage;

    cards.forEach(c => { c.style.display = 'none'; });

    let visibleHostsSum = 0;
    const pageSlice = matched.slice(start, end);
    pageSlice.forEach(c => {
      c.style.display = 'flex';
      visibleHostsSum += parseInt(c.dataset.hosts || '0', 10);
    });

    if (visibleMeta) {
      visibleMeta.textContent = isFiltered
        ? `${totalMatched} SHOWN · FILTERED VIEW`
        : `${cards.length} TOTAL · DEFAULT VIEW`;
    }

    if (paginationInfo) {
      paginationInfo.textContent = `Showing ${pageSlice.length} of ${totalMatched} groups · ${visibleHostsSum} hosts in this view`;
    }

    if (prevPageBtn) prevPageBtn.style.display = currentPage > 1 ? 'inline-flex' : 'none';
    if (nextPageBtn) nextPageBtn.style.display = currentPage < totalPages ? 'inline-flex' : 'none';
  }

  prevPageBtn?.addEventListener('click', () => {
    if (currentPage > 1) {
      currentPage--;
      renderView();
    }
  });

  nextPageBtn?.addEventListener('click', () => {
    currentPage++;
    renderView();
  });

  searchInput?.addEventListener('input', () => {
    currentPage = 1;
    if (topbarSearchInput) topbarSearchInput.value = searchInput.value;
    renderView();
  });

  topbarSearchInput?.addEventListener('input', () => {
    currentPage = 1;
    if (searchInput) searchInput.value = topbarSearchInput.value;
    renderView(topbarSearchInput.value);
  });

  document.addEventListener('keydown', (e) => {
    if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
      e.preventDefault();
      (searchInput || topbarSearchInput)?.focus();
    }
  });

  imageFilter?.addEventListener('change', () => { currentPage = 1; renderView(); });
  activityFilter?.addEventListener('change', () => { currentPage = 1; renderView(); });

  // Výběr skupiny do pravých karet
  cards.forEach(card => {
    card.addEventListener('click', () => {
      cards.forEach(c => c.classList.remove('is-selected'));
      card.classList.add('is-selected');

      const data = JSON.parse(card.dataset.group || '{}');
      if (!data.name) return;

      document.getElementById('fgDetailName').textContent = data.name;
      document.getElementById('fgDetailMembers').textContent = `${data.hosts_count ?? 0} hosts`;
      document.getElementById('fgDetailImage').textContent = data.image || '—';
      document.getElementById('fgDetailSnapins').textContent = `${data.snapins_count ?? 0} assigned`;
      document.getElementById('fgDetailPrinter').textContent = data.printer || 'None';
      document.getElementById('fgManageAllLink').textContent = `Manage all ${data.hosts_count ?? 0} ↗`;
      document.getElementById('fgDeployTargetId').value = data.id ?? 0;
      document.getElementById('fgDeployTargetName').value = data.name;

      const badge = document.getElementById('fgDetailBadge');
      badge.className = `fg-badge fg-badge--${data.status || 'idle'}`;
      document.getElementById('fgDetailStatusLabel').textContent = data.detail_status_label || data.status_label || 'All hosts idle';

      const membersEl = document.getElementById('fgMembersList');
      membersEl.innerHTML = (data.members && data.members.length)
        ? data.members.map(m => {
            const cls = m.status === 'deploying'
              ? 'fg-badge--deploying'
              : (m.status === 'queued' ? 'fg-badge--queued' : 'fg-badge--idle');
            return `
              <div class="fg-member-row">
                <span class="fg-member-host fg-mono">${m.name}</span>
                <span class="fg-badge ${cls}">
                  <span class="fg-badge-dot"></span>
                  <span>${m.state_label}</span>
                </span>
              </div>
            `;
          }).join('')
        : '<div class="fg-member-row"><span style="color:#6D7A83;">No members in this group</span></div>';
    });
  });

  // Export CSV
  document.getElementById('fgExportBtn')?.addEventListener('click', () => {
    const rows = [['ID', 'Group Name', 'Subnet', 'Hosts', 'Status', 'Default Image', 'Printer']];
    cards.forEach(card => {
      const d = JSON.parse(card.dataset.group || '{}');
      rows.push([d.id, d.name, d.subnet, d.hosts_count, d.status_label, d.image, d.printer]);
    });
    const csv = rows.map(r => r.map(v => `"${String(v ?? '').replace(/"/g, '""')}"`).join(',')).join('\n');
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = 'fog-groups-export.csv';
    link.click();
  });

  // Modal Create Group
  const modal = document.getElementById('fgCreateModal');
  const openModal = () => modal?.classList.add('is-open');
  const closeModal = () => modal?.classList.remove('is-open');

  document.getElementById('fgOpenCreateModal')?.addEventListener('click', openModal);
  document.getElementById('fgCloseCreateModal')?.addEventListener('click', closeModal);
  document.getElementById('fgCancelCreateModal')?.addEventListener('click', closeModal);
  modal?.addEventListener('click', (e) => {
    if (e.target === modal) closeModal();
  });
})();
</script>