<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/FogClient.php';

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
$page = is_string($rawPage) ? $rawPage : 'overview';

if (!array_key_exists($page, $allowedPages)) {
    $page = 'overview';
}

// KROK 1: Zpracování odhlášení a opětovného přihlášení
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    $_SESSION['fog_logged_in'] = false;
    header('Location: index.php?page=' . urlencode($page));
    exit;
}

if (isset($_GET['action']) && $_GET['action'] === 'login') {
    $_SESSION['fog_logged_in'] = true;
    $_SESSION['fog_user_name'] = 'Administrator';
    $_SESSION['fog_user_role'] = 'admin';
    $_SESSION['fog_user_initials'] = 'AD';
    header('Location: index.php?page=' . urlencode($page));
    exit;
}

$isLoggedIn = $_SESSION['fog_logged_in'] ?? true;
$currentUser = [
    'name' => (string)($_SESSION['fog_user_name'] ?? 'Administrator'),
    'role' => (string)($_SESSION['fog_user_role'] ?? 'admin'),
    'initials' => (string)($_SESSION['fog_user_initials'] ?? 'AD'),
];

$pageTitle = $allowedPages[$page];
$fog = new FogClient();

// Načtení dat podle zvolené stránky
$data = [];
switch ($page) {
    case 'overview':
        $data = $fog->getOverviewData();
        break;
    case 'hosts':
        $data = $fog->getHostsData();
        break;
    case 'groups':
        $data = $fog->getGroupsData();
        break;
    case 'images':
        $data = $fog->getImagesData();
        break;
    case 'tasks':
        $data = $fog->getTasksData();
        break;
    case 'storage':
        $data = $fog->getStorageData();
        break;
    case 'snapins':
        $data = $fog->getSnapinsData();
        break;
    case 'printers':
        $data = $fog->getPrintersData();
        break;
    case 'users':
        $data = $fog->getUsersData();
        break;
    case 'reports':
        $data = $fog->getReportsData();
        break;
    case 'configuration':
        $data = $fog->getConfigurationData();
        break;
    case 'documentation':
        $data = $fog->getDocumentationData();
        break;
    default:
        $data = $fog->getOverviewData();
        break;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FOG Console — <?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="app-layout">
        <?php include __DIR__ . '/includes/sidebar.php'; ?>

        <div class="main-wrapper">
            <?php include __DIR__ . '/includes/topbar.php'; ?>

            <main class="content-area">
                <?php if (!$isLoggedIn): ?>
                    <!-- KROK 4: Obrazovka po odhlášení -->
                    <div class="card" style="padding: 28px; max-width: 440px; margin: 40px auto; text-align: center;">
                        <h2 style="margin: 0 0 8px; font-size: 18px;">Signed out</h2>
                        <p style="margin: 0 0 20px; color: #6D7A83; font-size: 13px;">
                            Your FOG console session is currently signed out.
                        </p>
                        <a href="index.php?page=<?= urlencode($page) ?>&amp;action=login" class="btn btn-primary" style="display: inline-flex; justify-content: center;">
                            Sign back in as Administrator
                        </a>
                    </div>
                <?php else: ?>
                    <?php
                    $pageFile = __DIR__ . "/includes/pages/{$page}.php";
                    if (file_exists($pageFile)) {
                        include $pageFile;
                    } else {
                        $safeTitle = htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8');
                        echo "<div class='card' style='padding: 24px;'>Stránka <strong>{$safeTitle}</strong> nebyla nalezena.</div>";
                    }
                    ?>
                <?php endif; ?>
            </main>
        </div>
    </div>
    <script src="assets/app.js"></script>
</body>
</html>