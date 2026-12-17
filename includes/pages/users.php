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
$users = is_array($data['users'] ?? null) ? $data['users'] : [];
$permissions = is_array($data['permissions'] ?? null) ? $data['permissions'] : [];
$serverMeta = is_array($data['server_meta'] ?? null) ? $data['server_meta'] : [
    'node' => 'fog-primary',
    'ip' => '10.0.0.1',
    'version' => 'v1.5.10',
    'label' => 'ILLUSTRATIVE SNAPSHOT · NOT CONNECTED',
];

$selectedUser = $users[0] ?? [
    'id' => 1,
    'username' => 'admin',
    'display_name' => 'Administrator',
    'role' => 'Administrator',
    'last_sign_in' => '24 Oct · 14:30',
    'source_ip' => '10.0.0.50',
    'state' => 'Active',
    'initials' => 'AD',
    'account_type' => 'Local console account',
    'password_changed' => '12 Oct 2026',
    'can_disable' => false,
];

$usersJson = json_encode($users, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
if (!is_string($usersJson)) {
    $usersJson = '[]';
}
?>
<div class="fu-page" id="usersPage">
    <?php if ($fog->isDemoMode()): ?>
    <div class="demo-banner">
        <span class="demo-tag"><?= htmlspecialchars((string)$banner['badge'], ENT_QUOTES, 'UTF-8') ?></span>
        <span><?= htmlspecialchars((string)$banner['text'], ENT_QUOTES, 'UTF-8') ?></span>
        <span class="demo-time"><?= htmlspecialchars((string)$banner['meta'], ENT_QUOTES, 'UTF-8') ?></span>
    </div>
    <?php endif; ?>

    <div class="page-header">
        <div>
            <h1 class="page-title">Users</h1>
            <p class="page-subtitle">Console accounts, administration roles and access review.</p>
        </div>
        <div class="header-buttons">
            <button type="button" class="btn btn-secondary" id="btnExportUsers">
                <svg width="14" height="14" viewBox="0 0 14 14" fill="none"><path d="M7 2.333v7.584m0-7.584L4.667 4.667M7 2.333l2.333 2.334M2.333 11.667h9.334" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                <span>Export users</span>
            </button>
            <button type="button" class="btn btn-primary" id="btnCreateUser">
                <svg width="14" height="14" viewBox="0 0 14 14" fill="none"><path d="M7 2.917v8.166M2.917 7h8.166" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
                <span>Create user</span>
            </button>
        </div>
    </div>

    <div class="fu-feedback" id="usersFeedback" hidden></div>

    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-label">Console accounts</div>
            <div class="stat-value"><?= htmlspecialchars((string)($stats['console_accounts'] ?? '7'), ENT_QUOTES, 'UTF-8') ?></div>
            <div class="stat-sub"><?= htmlspecialchars((string)($stats['console_sub'] ?? '6 active · 1 disabled'), ENT_QUOTES, 'UTF-8') ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Administrators</div>
            <div class="stat-value"><?= htmlspecialchars((string)($stats['administrators'] ?? '3'), ENT_QUOTES, 'UTF-8') ?></div>
            <div class="stat-sub"><?= htmlspecialchars((string)($stats['admin_sub'] ?? 'Full console access'), ENT_QUOTES, 'UTF-8') ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Technicians</div>
            <div class="stat-value"><?= htmlspecialchars((string)($stats['technicians'] ?? '2'), ENT_QUOTES, 'UTF-8') ?></div>
            <div class="stat-sub"><?= htmlspecialchars((string)($stats['tech_sub'] ?? 'Active operations accounts'), ENT_QUOTES, 'UTF-8') ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-label">Read-only accounts</div>
            <div class="stat-value"><?= htmlspecialchars((string)($stats['readonly_accounts'] ?? '1'), ENT_QUOTES, 'UTF-8') ?></div>
            <div class="stat-sub"><?= htmlspecialchars((string)($stats['readonly_sub'] ?? 'Inventory and reporting access'), ENT_QUOTES, 'UTF-8') ?></div>
        </div>
    </div>

    <div class="hosts-filter-bar">
        <div class="hosts-search-input">
            <svg width="14" height="14" viewBox="0 0 14 14" fill="none"><path d="M12.25 12.25L9.718 9.718m1.365-3.301a4.667 4.667 0 11-9.333 0 4.667 4.667 0 019.333 0z" stroke="#6D7A83" stroke-width="1.5" stroke-linecap="round"/></svg>
            <input type="text" id="userSearchInput" placeholder="Search username or display name...">
        </div>
        <div class="filter-select-wrap">
            <select class="filter-select" id="userRoleFilter" aria-label="Filter by role">
                <option value="all">All roles</option>
                <option value="administrator">Administrator</option>
                <option value="technician">Technician</option>
                <option value="read-only">Read only</option>
            </select>
            <span class="mono-muted">▾</span>
        </div>
        <div class="filter-select-wrap">
            <select class="filter-select" id="userStateFilter" aria-label="Filter by state">
                <option value="all">Active &amp; disabled</option>
                <option value="Active">Active</option>
                <option value="Disabled">Disabled</option>
            </select>
            <span class="mono-muted">▾</span>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <span class="card-title">User directory</span>
            <a href="?page=reports&amp;tab=audit" class="link-primary">Audit history ↗</a>
        </div>
        <div class="fi-table-wrap">
            <table class="fi-table" id="usersTable">
                <thead>
                    <tr>
                        <th>Username</th>
                        <th>Display name</th>
                        <th>Role</th>
                        <th>Last sign-in (UTC)</th>
                        <th>Source IP</th>
                        <th>State</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody id="usersTableBody">
                    <?php foreach ($users as $idx => $u): ?>
                        <?php $isActive = ((string)($u['state'] ?? 'Active')) === 'Active'; ?>
                        <tr class="fi-row <?= $idx === 0 ? 'is-selected' : '' ?>" data-user-id="<?= (int)($u['id'] ?? 0) ?>">
                            <td class="fi-td-name fg-mono"><?= htmlspecialchars((string)($u['username'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars((string)($u['display_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars((string)($u['role'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="fg-mono fi-td-mono"><?= htmlspecialchars((string)($u['last_sign_in'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="fg-mono fi-td-mono"><?= htmlspecialchars((string)($u['source_ip'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td>
                                <span class="fg-badge <?= $isActive ? 'fg-badge--deploying' : 'fg-badge--idle' ?>">
                                    <span class="fg-badge-dot"></span>
                                    <?= htmlspecialchars((string)($u['state'] ?? 'Active'), ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </td>
                            <td class="fi-td-dots"><button type="button" class="fx-dots" data-fog-menu="user" data-fog-id="<?= (int)($u['id'] ?? 0) ?>" title="Akce" aria-label="Akce">⋮</button></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="fu-bottom-grid">
        <div class="card">
            <div class="card-header">
                <span class="card-title">Role permissions</span>
                <a href="<?= htmlspecialchars($fog->webUrl('node=user'), ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" class="link-primary" title="Uživatelé ve webovém rozhraní FOG">Manage in FOG ↗</a>
            </div>
            <div class="fi-table-wrap">
                <table class="fi-table fu-perm-table">
                    <thead>
                        <tr>
                            <th>Capability</th>
                            <th>Administrator</th>
                            <th>Technician</th>
                            <th>Read only</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($permissions as $perm): ?>
                            <tr>
                                <td class="fi-td-name"><?= htmlspecialchars((string)($perm['capability'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= !empty($perm['admin']) ? '<span class="fu-check">✓ Allowed</span>' : '<span class="fu-dash">—</span>' ?></td>
                                <td><?= !empty($perm['tech']) ? '<span class="fu-check">✓ Allowed</span>' : '<span class="fu-dash">—</span>' ?></td>
                                <td><?= !empty($perm['readonly']) ? '<span class="fu-check">✓ Allowed</span>' : '<span class="fu-dash">—</span>' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card" id="userDetailCard">
            <div class="card-header">
                <span class="card-title" id="userDetailHeaderTitle"><?= htmlspecialchars((string)($selectedUser['username'] ?? 'admin') . ' · ' . (string)($selectedUser['display_name'] ?? 'Administrator'), ENT_QUOTES, 'UTF-8') ?></span>
                <button type="button" class="link-primary" id="btnEditUser">Edit user ↗</button>
            </div>
            <div class="fu-detail-body">
                <div class="fu-profile-head">
                    <div class="fu-avatar-lg" id="userDetailAvatar"><?= htmlspecialchars((string)($selectedUser['initials'] ?? 'AD'), ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="fu-profile-info">
                        <div class="fu-profile-name" id="userDetailName"><?= htmlspecialchars((string)($selectedUser['display_name'] ?? 'Administrator'), ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="fu-profile-sub" id="userDetailType"><?= htmlspecialchars((string)($selectedUser['account_type'] ?? 'Local console account'), ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                    <span class="fg-badge fg-badge--deploying">
                        <span class="fg-badge-dot"></span>
                        <span id="userDetailState"><?= htmlspecialchars((string)($selectedUser['state'] ?? 'Active'), ENT_QUOTES, 'UTF-8') ?></span>
                    </span>
                </div>

                <div class="fu-kv-list">
                    <div class="fu-kv-row">
                        <span class="fu-k">Last sign-in</span>
                        <span class="fu-v fg-mono" id="userDetailSignIn"><?= htmlspecialchars((string)($selectedUser['last_sign_in'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                    <div class="fu-kv-row">
                        <span class="fu-k">Password changed</span>
                        <span class="fu-v fg-mono" id="userDetailPwdChanged"><?= htmlspecialchars((string)($selectedUser['password_changed'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                </div>

                <div class="fu-detail-actions">
                    <button type="button" class="btn btn-secondary" id="btnResetPassword">Reset password</button>
                    <button type="button" class="btn btn-secondary" id="btnViewAuditLog">View audit log</button>
                    <button type="button" class="btn btn-secondary fx-text-danger" id="btnDeleteUser">Delete</button>
                </div>

                <div class="fu-detail-foot" id="userDetailFoot">The current administrator account cannot disable itself.</div>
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
    const users = <?= $usersJson ?>;
    window.fogItems = Object.assign(window.fogItems || {}, { user: users });
    if (!Array.isArray(users) || users.length === 0) return;

    let selectedId = users[0] ? users[0].id : 0;
    const tbody = document.getElementById('usersTableBody');
    const searchInput = document.getElementById('userSearchInput');
    const roleFilter = document.getElementById('userRoleFilter');
    const stateFilter = document.getElementById('userStateFilter');
    const feedback = document.getElementById('usersFeedback');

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

    function renderDetail(u) {
        if (!u) return;
        document.getElementById('userDetailHeaderTitle').textContent = `${u.username || ''} · ${u.display_name || ''}`;
        document.getElementById('userDetailAvatar').textContent = u.initials || 'US';
        document.getElementById('userDetailName').textContent = u.display_name || '';
        document.getElementById('userDetailType').textContent = u.account_type || 'Local console account';
        document.getElementById('userDetailState').textContent = u.state || 'Active';
        document.getElementById('userDetailSignIn').textContent = u.last_sign_in || '';
        document.getElementById('userDetailPwdChanged').textContent = u.password_changed || '';

        const foot = document.getElementById('userDetailFoot');
        if (foot) {
            foot.textContent = u.can_disable === false
                ? 'The current administrator account cannot disable itself.'
                : `Role: ${u.role} · Source IP: ${u.source_ip || '—'}`;
        }
    }

    function getFiltered() {
        const q = (searchInput?.value || '').trim().toLowerCase();
        const r = roleFilter?.value || 'all';
        const s = stateFilter?.value || 'all';

        return users.filter((u) => {
            const matchQ = !q ||
                String(u.username || '').toLowerCase().includes(q) ||
                String(u.display_name || '').toLowerCase().includes(q);
            const matchR = r === 'all' || u.role_slug === r;
            const matchS = s === 'all' || u.state === s;
            return matchQ && matchR && matchS;
        });
    }

    function renderTable() {
        const filtered = getFiltered();
        if (filtered.length > 0 && !filtered.some((x) => x.id === selectedId)) {
            selectedId = filtered[0].id;
        }

        tbody.innerHTML = filtered.map((u) => {
            const isSel = u.id === selectedId;
            const isActive = u.state === 'Active';
            return `<tr class="fi-row ${isSel ? 'is-selected' : ''}" data-user-id="${u.id}">
                <td class="fi-td-name fg-mono">${escapeHtml(u.username)}</td>
                <td>${escapeHtml(u.display_name)}</td>
                <td>${escapeHtml(u.role)}</td>
                <td class="fg-mono fi-td-mono">${escapeHtml(u.last_sign_in)}</td>
                <td class="fg-mono fi-td-mono">${escapeHtml(u.source_ip)}</td>
                <td>
                    <span class="fg-badge ${isActive ? 'fg-badge--deploying' : 'fg-badge--idle'}">
                        <span class="fg-badge-dot"></span>
                        ${escapeHtml(u.state)}
                    </span>
                </td>
                <td class="fi-td-dots"><button type="button" class="fx-dots" data-fog-menu="user" data-fog-id="${u.id}" title="Akce" aria-label="Akce">⋮</button></td>
            </tr>`;
        }).join('');

        const activeUser = users.find((x) => x.id === selectedId) || filtered[0];
        if (activeUser) renderDetail(activeUser);
    }

    tbody?.addEventListener('click', (e) => {
        const row = e.target.closest('tr[data-user-id]');
        if (!row) return;
        selectedId = Number(row.getAttribute('data-user-id'));
        renderTable();
    });

    [searchInput, roleFilter, stateFilter].forEach((el) => {
        el?.addEventListener('input', renderTable);
        el?.addEventListener('change', renderTable);
    });

    const current = () => users.find((x) => x.id === selectedId);
    const need = (fn) => () => { const it = current(); if (it) fn(it); else window.FogUI.toast('Nejdřív vyberte uživatele.', 'error'); };
    document.getElementById('btnResetPassword')?.addEventListener('click', need((it) => window.FogActions.resetPassword(it)));
    document.getElementById('btnViewAuditLog')?.addEventListener('click', need((it) => window.FogActions.userAudit(it)));
    document.getElementById('btnEditUser')?.addEventListener('click', need((it) => window.FogActions.editUser(it)));
    document.getElementById('btnDeleteUser')?.addEventListener('click', need((it) => window.FogActions.deleteUser(it)));
    document.getElementById('btnCreateUser')?.addEventListener('click', () => window.FogActions.createUser());
})();
</script>