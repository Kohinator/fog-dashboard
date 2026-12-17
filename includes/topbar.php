<?php
$page = $page ?? 'overview';
$isLoggedIn = $isLoggedIn ?? true;
$currentUser = $currentUser ?? [
    'name' => 'Administrator',
    'role' => 'admin',
    'initials' => 'AD',
];

// Notifikace ze skutečných dat (aktivní úlohy + chyba připojení)
$notifs = [];
if (isset($fog) && $fog instanceof FogClient) {
    $connErr = $fog->isDemoMode() ? '' : $fog->getConnectionError();
    if ($connErr !== '') {
        $notifs[] = ['url' => 'index.php?page=configuration#connection', 'msg' => 'FOG API connection problem', 'meta' => 'Configuration'];
    }
    $activeTasksN = (int)($data['counts']['tasks'] ?? 0);
    if ($activeTasksN > 0) {
        $notifs[] = ['url' => 'index.php?page=tasks', 'msg' => "<strong>{$activeTasksN}</strong> active imaging task(s)", 'meta' => 'Tasks'];
    }
    if ($fog->isDemoMode()) {
        $notifs[] = ['url' => 'index.php?page=configuration#connection', 'msg' => 'Demo mode is on – <strong>connect your FOG server</strong>', 'meta' => 'Configuration'];
    }
}
?>
<header class="topbar">
    <div class="breadcrumb">
        <button type="button" class="topbar-burger" id="sidebarToggle" aria-label="Toggle sidebar">
            <svg width="16" height="16" viewBox="0 0 16 16" fill="none">
                <path d="M2.5 4h11M2.5 8h11M2.5 12h11" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"/>
            </svg>
        </button>
        <span class="crumb-root">FOG console</span>
        <span class="crumb-sep">/</span>
        <span class="crumb-current"><?= htmlspecialchars($pageTitle ?? 'Overview', ENT_QUOTES, 'UTF-8') ?></span>
    </div>

    <div class="topbar-actions">
        <div class="topbar-search-wrap" id="topbarSearchWrap">
            <div class="search-box">
                <svg width="14" height="14" viewBox="0 0 14 14" fill="none">
                    <path d="M12.25 12.25L9.718 9.718m1.365-3.301a4.667 4.667 0 11-9.333 0 4.667 4.667 0 019.333 0z" stroke="#6D7A83" stroke-width="1.4" stroke-linecap="round"/>
                </svg>
                <input type="text" id="globalSearchInput" placeholder="Search hosts, images, tasks..." autocomplete="off">
                <span class="kbd">⌘K</span>
            </div>

            <div class="topbar-search-results" id="topbarSearchResults" role="listbox"></div>
        </div>

        <div class="topbar-notif-wrap" id="topbarNotifWrap">
            <button type="button" class="notif-btn" id="topbarAlertsBtn" aria-label="Notifications" aria-expanded="false" title="Notifications">
                <svg width="16" height="16" viewBox="0 0 16 16" fill="none">
                    <path d="M12 5.333a4 4 0 10-8 0c0 4.667-2 6-2 6h12s-2-1.333-2-6zM9.153 13.333a1.333 1.333 0 01-2.306 0" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <span class="notif-badge" id="topbarNotifBadge" <?= $notifs === [] ? 'hidden' : '' ?>><?= count($notifs) ?></span>
            </button>

            <div class="topbar-notif-menu" id="topbarNotifMenu" role="region" aria-label="Notifications">
                <div class="topbar-notif-head">
                    <span class="topbar-notif-title">Notifications</span>
                    <button type="button" class="topbar-notif-clear" id="btnMarkAllRead">Mark all read</button>
                </div>
                <div class="topbar-notif-list" id="topbarNotifList">
                    <?php if ($notifs === []): ?>
                        <div class="topbar-notif-item"><div class="topbar-notif-content"><div class="topbar-notif-msg">No new notifications.</div></div></div>
                    <?php endif; ?>
                    <?php foreach ($notifs as $n): ?>
                        <a href="<?= htmlspecialchars($n['url'], ENT_QUOTES, 'UTF-8') ?>" class="topbar-notif-item is-unread">
                            <span class="topbar-notif-dot"></span>
                            <div class="topbar-notif-content">
                                <div class="topbar-notif-msg"><?= $n['msg'] ?></div>
                                <div class="topbar-notif-meta fg-mono"><?= htmlspecialchars($n['meta'], ENT_QUOTES, 'UTF-8') ?></div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="topbar-user-wrap" id="topbarUserWrap">
            <button type="button" class="user-profile topbar-user-trigger" id="topbarUserBtn" aria-expanded="false" aria-haspopup="menu">
                <span class="avatar"><?= htmlspecialchars($currentUser['initials'], ENT_QUOTES, 'UTF-8') ?></span>
                <span><?= htmlspecialchars($isLoggedIn ? $currentUser['name'] : 'Signed out', ENT_QUOTES, 'UTF-8') ?></span>
                <span class="chevron">⌄</span>
            </button>

            <div class="topbar-user-menu" id="topbarUserMenu" role="menu">
                <div class="topbar-user-meta">
                    <div class="topbar-user-meta-name"><?= htmlspecialchars($currentUser['name'], ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="topbar-user-meta-role fg-mono"><?= $isLoggedIn ? 'Role: ' . htmlspecialchars($currentUser['role'], ENT_QUOTES, 'UTF-8') : 'Session inactive' ?></div>
                </div>
                <div class="topbar-menu-divider"></div>
                <a href="index.php?page=configuration#accounts" class="topbar-menu-item" role="menuitem">Dashboard accounts</a>
                <a href="index.php?page=users" class="topbar-menu-item" role="menuitem">FOG users</a>
                <a href="index.php?page=configuration" class="topbar-menu-item" role="menuitem">FOG configuration</a>
                <div class="topbar-menu-divider"></div>
                <?php if ($isLoggedIn): ?>
                    <a href="index.php?page=<?= urlencode($page) ?>&amp;action=logout" class="topbar-menu-item is-danger" role="menuitem">
                        Sign out
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</header>

<script>
(function() {
    // 1. User dropdown
    const userWrap = document.getElementById('topbarUserWrap');
    const userBtn = document.getElementById('topbarUserBtn');
    const userMenu = document.getElementById('topbarUserMenu');

    function closeUserMenu() {
        if (!userBtn || !userMenu) return;
        userMenu.classList.remove('is-open');
        userBtn.setAttribute('aria-expanded', 'false');
    }

    if (userBtn && userMenu) {
        userBtn.addEventListener('click', function(e) {
            e.stopPropagation();
            closeNotifMenu();
            const willOpen = !userMenu.classList.contains('is-open');
            userMenu.classList.toggle('is-open', willOpen);
            userBtn.setAttribute('aria-expanded', String(willOpen));
        });
    }

    // 2. Notifications dropdown
    const notifWrap = document.getElementById('topbarNotifWrap');
    const notifBtn = document.getElementById('topbarAlertsBtn');
    const notifMenu = document.getElementById('topbarNotifMenu');
    const notifBadge = document.getElementById('topbarNotifBadge');
    const markAllBtn = document.getElementById('btnMarkAllRead');

    function updateNotifBadge() {
        if (!notifBadge || !notifMenu) return;
        const unreadCount = notifMenu.querySelectorAll('.topbar-notif-item.is-unread').length;
        notifBadge.textContent = String(unreadCount);
        notifBadge.style.display = unreadCount > 0 ? 'inline-flex' : 'none';
    }

    function closeNotifMenu() {
        if (!notifBtn || !notifMenu) return;
        notifMenu.classList.remove('is-open');
        notifBtn.setAttribute('aria-expanded', 'false');
    }

    if (notifBtn && notifMenu) {
        notifBtn.addEventListener('click', function(e) {
            e.stopPropagation();
            closeUserMenu();
            closeSearchResults();
            const willOpen = !notifMenu.classList.contains('is-open');
            notifMenu.classList.toggle('is-open', willOpen);
            notifBtn.setAttribute('aria-expanded', String(willOpen));
        });
    }

    if (markAllBtn && notifMenu) {
        markAllBtn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            notifMenu.querySelectorAll('.topbar-notif-item.is-unread').forEach(function(item) {
                item.classList.remove('is-unread');
            });
            updateNotifBadge();
        });
    }

    // 3. Global search (⌘K / Ctrl+K + rychlé výsledky)
    const searchInput = document.getElementById('globalSearchInput');
    const searchResults = document.getElementById('topbarSearchResults');
    const searchItems = [
        { title: 'Overview', meta: 'Workspace · Dashboard', url: 'index.php?page=overview' },
        { title: 'Hosts', meta: 'Registered computers', url: 'index.php?page=hosts' },
        { title: 'Groups', meta: 'Host groups', url: 'index.php?page=groups' },
        { title: 'Images', meta: 'Imaging catalog', url: 'index.php?page=images' },
        { title: 'Tasks', meta: 'Active deployments & multicast queue', url: 'index.php?page=tasks' },
        { title: 'Storage', meta: 'Storage nodes', url: 'index.php?page=storage' },
        { title: 'Snapins', meta: 'Software packages', url: 'index.php?page=snapins' },
        { title: 'Printers', meta: 'Printer definitions', url: 'index.php?page=printers' },
        { title: 'Users', meta: 'Administrator, Technicians, Roles', url: 'index.php?page=users' },
        { title: 'Reports', meta: 'Deployment history & CSV exports', url: 'index.php?page=reports' },
        { title: 'FOG configuration', meta: 'PXE, Kernel, Server identity', url: 'index.php?page=configuration' },
        { title: 'Documentation', meta: 'Workflows & guides', url: 'index.php?page=documentation' }
    ];

    let dynamicItems = null;
    let loadingDynamic = false;
    const escT = function(v) { return String(v).replace(/[&<>"']/g, function(c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); };

    function closeSearchResults() {
        if (!searchResults) return;
        searchResults.classList.remove('is-open');
    }

    function renderSearchResults() {
        if (!searchInput || !searchResults) return;
        const q = searchInput.value.trim().toLowerCase();
        if (!q) {
            closeSearchResults();
            return;
        }
        const matches = searchItems.filter(function(item) {
            return item.title.toLowerCase().includes(q) || item.meta.toLowerCase().includes(q);
        });
        // Skutečné objekty z FOG (hosté, image, skupiny, snapiny)
        if (dynamicItems) {
            dynamicItems.forEach(function(item) {
                if (matches.length < 12 && item.title.toLowerCase().includes(q)) matches.push(item);
            });
        } else if (window.FogUI && !loadingDynamic) {
            loadingDynamic = true;
            window.FogUI.lists().then(function(l) {
                const enc = encodeURIComponent;
                dynamicItems = []
                    .concat((l.hosts || []).map(function(x) { return { title: x.name, meta: 'Host', url: 'index.php?page=hosts&host_id=' + x.id }; }))
                    .concat((l.groups || []).map(function(x) { return { title: x.name, meta: 'Group', url: 'index.php?page=groups&select=' + x.id }; }))
                    .concat((l.images || []).map(function(x) { return { title: x.name, meta: 'Image', url: 'index.php?page=images&select=' + x.id }; }))
                    .concat((l.snapins || []).map(function(x) { return { title: x.name, meta: 'Snapin', url: 'index.php?page=snapins&select=' + x.id }; }))
                    .concat((l.printers || []).map(function(x) { return { title: x.name, meta: 'Printer', url: 'index.php?page=printers&select=' + x.id }; }));
                renderSearchResults();
            });
        }

        if (matches.length === 0) {
            searchResults.innerHTML = '<div class="topbar-search-empty">No matching pages or items for "' +
                searchInput.value.replace(/</g, '&lt;') + '"</div>';
        } else {
            searchResults.innerHTML = matches.map(function(m) {
                return '<a href="' + m.url + '" class="topbar-search-item">' +
                    '<span class="topbar-search-title">' + escT(m.title) + '</span>' +
                    '<span class="topbar-search-meta fg-mono">' + escT(m.meta) + '</span>' +
                    '</a>';
            }).join('');
        }
        searchResults.classList.add('is-open');
    }

    if (searchInput) {
        searchInput.addEventListener('input', renderSearchResults);
        searchInput.addEventListener('focus', renderSearchResults);
    }

    document.addEventListener('click', function(e) {
        if (userWrap && !userWrap.contains(e.target)) {
            closeUserMenu();
        }
        if (notifWrap && !notifWrap.contains(e.target)) {
            closeNotifMenu();
        }
        if (searchResults && !searchResults.contains(e.target) && e.target !== searchInput) {
            closeSearchResults();
        }
    });

    document.addEventListener('keydown', function(e) {
        if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
            e.preventDefault();
            searchInput?.focus();
            renderSearchResults();
        } else if (e.key === 'Escape') {
            closeUserMenu();
            closeNotifMenu();
            closeSearchResults();
        }
    });

    updateNotifBadge();
})();
</script>