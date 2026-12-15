<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/Auth.php';
require_once __DIR__ . '/includes/FogClient.php';

Auth::start();

/** @var array<string, string> $allowedPages */
$allowedPages = [
    'overview' => 'Overview',
    'hosts' => 'Hosts',
    'groups' => 'Groups',
    'images' => 'Images',
    'tasks' => 'Tasks',
    'storage' => 'Storage',
    'snapins' => 'Snapins',
    'printers' => 'Printers',
    'users' => 'Users',
    'reports' => 'Reports',
    'configuration' => 'FOG configuration',
    'documentation' => 'Documentation',
];

$rawPage = $_GET['page'] ?? 'overview';
$page = is_string($rawPage) && array_key_exists($rawPage, $allowedPages) ? $rawPage : 'overview';
$action = (string)($_GET['action'] ?? '');
$authError = '';

// --- Odhlášení ---------------------------------------------------------------
if ($action === 'logout') {
    Auth::logout();
    header('Location: index.php');
    exit;
}

// --- Přihlášení ---------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['auth_action'] ?? '') === 'login') {
    if (!Auth::checkCsrf($_POST['csrf'] ?? null)) {
        $authError = 'Platnost formuláře vypršela, zkuste to znovu.';
    } elseif (Auth::login(trim((string)($_POST['username'] ?? '')), (string)($_POST['password'] ?? ''))) {
        // S výchozím účtem admin/admin rovnou na správu účtů.
        header('Location: ' . (Auth::usingDefaultAccount() ? 'index.php?page=configuration#accounts' : 'index.php?page=' . urlencode($page)));
        exit;
    } else {
        usleep(400000);
        $authError = 'Nesprávné jméno nebo heslo.';
    }
}

$isLoggedIn = Auth::isLoggedIn();
$userName = Auth::userName();
$currentUser = [
    'name' => $userName,
    'role' => 'admin',
    'initials' => strtoupper(substr((string)preg_replace('/[^A-Za-z]/', '', $userName) ?: 'AD', 0, 2)),
];

$pageTitle = $allowedPages[$page];
$fog = new FogClient();
$fogClient = $fog;

// --- Načtení dat podle stránky (jen po přihlášení) ----------------------------
$data = [];
if ($isLoggedIn) {
    $data = match ($page) {
        'overview' => $fog->getOverviewData(true),
        'hosts' => $fog->getHostsData(),
        'groups' => $fog->getGroupsData(),
        'images' => $fog->getImagesData(),
        'tasks' => $fog->getTasksData(),
        'storage' => $fog->getStorageData(),
        'snapins' => $fog->getSnapinsData(),
        'printers' => $fog->getPrintersData(),
        'users' => $fog->getUsersData(),
        'reports' => $fog->getReportsData(),
        'configuration' => $fog->getConfigurationData(),
        'documentation' => $fog->getDocumentationData(),
    };
    if (!isset($data['counts'])) {
        $data['counts'] = $fog->getOverviewData()['counts'];
    }
}
$apiError = (!$fog->isDemoMode() && $isLoggedIn) ? $fog->getConnectionError() : '';

$jsConfig = [
    'csrf' => Auth::csrfToken(),
    'demo' => $fog->isDemoMode(),
    'page' => $page,
    'api' => 'api.php',
];
?>
<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FOG Console — <?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css?v=<?= (int)@filemtime(__DIR__ . '/style.css') ?>">
    <script>window.FOG = <?= json_encode($jsConfig, JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
</head>
<body>
<?php if (!$isLoggedIn): ?>
    <div class="fog-auth-wrap">
        <form method="post" action="index.php?page=<?= urlencode($page) ?>" class="card fog-auth-card">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars(Auth::csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
            <div class="fog-auth-logo">FOG<span>Console</span></div>
            <input type="hidden" name="auth_action" value="login">
            <h2>Přihlášení</h2>
            <p>Přihlaste se do FOG konzole.</p>
            <label>Uživatelské jméno<input type="text" name="username" required autofocus autocomplete="username"></label>
            <label>Heslo<input type="password" name="password" required autocomplete="current-password"></label>
            <?php if ($authError !== ''): ?><div class="fog-auth-error"><?= htmlspecialchars($authError, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
            <button type="submit" class="btn btn-primary">Přihlásit</button>
            <?php if (Auth::usingDefaultAccount()): ?>
                <p class="fog-auth-hint">První přihlášení: <strong>admin</strong> / <strong>admin</strong>. Hned potom si vytvoříte vlastní účet.</p>
            <?php endif; ?>
        </form>
    </div>
<?php else: ?>
    <div class="app-layout">
        <?php include __DIR__ . '/includes/sidebar.php'; ?>

        <div class="main-wrapper">
            <?php include __DIR__ . '/includes/topbar.php'; ?>

            <main class="content-area">
                <?php if (Auth::usingDefaultAccount()): ?>
                    <div class="fog-api-error">
                        <strong>Bezpečnost:</strong> existuje výchozí účet <strong>admin</strong> s heslem <strong>admin</strong>. Vytvořte si vlastní účet, přihlaste se jím a výchozí účet smažte (nebo mu změňte heslo).
                        <a href="index.php?page=configuration#accounts">Účty dashboardu →</a>
                    </div>
                <?php endif; ?>
                <?php if ($apiError !== ''): ?>
                    <div class="fog-api-error">
                        <strong>FOG API:</strong> <?= htmlspecialchars($apiError, ENT_QUOTES, 'UTF-8') ?>
                        <a href="index.php?page=configuration#connection">Zkontrolovat připojení →</a>
                    </div>
                <?php endif; ?>
                <?php
                $pageFile = __DIR__ . "/includes/pages/{$page}.php";
                if (is_file($pageFile)) {
                    include $pageFile;
                } else {
                    echo "<div class='card' style='padding: 24px;'>Stránka nebyla nalezena.</div>";
                }
                ?>
            </main>
        </div>
    </div>
    <script src="assets/app.js?v=<?= (int)@filemtime(__DIR__ . '/assets/app.js') ?>"></script>
<?php endif; ?>
</body>
</html>
