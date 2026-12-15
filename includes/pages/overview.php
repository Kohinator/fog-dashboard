<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config.php';

/**
 * @var array{
 *   counts: array<string, int>,
 *   hosts: array<int, array<string, mixed>>,
 *   active_tasks: array<int, array<string, mixed>>,
 *   recent_activity: array<int, array<string, string>>
 * } $data
 */
$data = $data ?? [
    'counts' => ['hosts' => 0, 'groups' => 0, 'images' => 0, 'tasks' => 0, 'deploying' => 0, 'queued' => 0, 'idle' => 0],
    'hosts' => [],
    'active_tasks' => [],
    'recent_activity' => []
];

/** @var array<string, array<int, array<string, mixed>>> $groupedHosts */
$groupedHosts = [
    'Computer Lab A' => [],
    'Computer Lab B' => [],
    'Staff' => []
];

/** @var array<string, mixed> $selectedHost */
$selectedHost = $data['hosts'][0] ?? [
    'name' => 'N/A',
    'status' => 'idle',
    'ip' => '0.0.0.0',
    'mac' => '00:00:00:00:00:00',
    'group' => 'None',
    'group_short' => 'None',
    'image' => 'None',
    'last_deploy' => '-',
    'size_duration' => '-',
    'manufacturer' => '-',
    'cpu' => '-',
    'ram' => '-',
    'storage' => '-',
    'snapins' => []
];

foreach ($data['hosts'] as $h) {
    $g = (string)($h['group'] ?? 'Computer Lab A');
    if (!isset($groupedHosts[$g])) {
        $groupedHosts[$g] = [];
    }
    $groupedHosts[$g][] = $h;
    if (!empty($h['selected'])) {
        $selectedHost = $h;
    }
}

$counts = $data['counts'];
?>

<?php if (USE_DEMO_DATA): ?>
<div class="demo-banner">
    <svg width="14" height="14" viewBox="0 0 14 14" fill="none">
        <path d="M8.16736 1.1662V4.66648C8.16728 4.86219 8.21642 5.05478 8.31027 5.22652L11.5244 11.107C11.6216 11.2847 11.6709 11.4847 11.6674 11.6872C11.6639 11.8897 11.6078 12.0878 11.5045 12.2621C11.4012 12.4363 11.2543 12.5807 11.0783 12.6809C10.9023 12.7812 10.7032 12.8338 10.5007 12.8338H3.50073C3.29818 12.8338 3.09912 12.7812 2.92311 12.6809C2.74711 12.5807 2.60023 12.4363 2.49693 12.2621C2.39363 12.0878 2.33747 11.8897 2.33398 11.6872C2.33048 11.4847 2.37977 11.2847 2.47699 11.107L5.69113 5.22652C5.78498 5.05478 5.83413 4.86219 5.83404 4.66648V1.1662M3.76478 8.75014H10.2362M4.95878 1.1662H9.04208" stroke-width="1.6" stroke-linecap="round" stroke="#087F79"/>
    </svg>
    <span class="demo-tag">DEMO DATA</span>
    <span class="demo-text">Illustrative environment. No live server is connected.</span>
    <span class="demo-time">SNAPSHOT · <?= strtoupper(gmdate('d M Y, H:i')) ?> UTC</span>
</div>
<?php endif; ?>

<div class="page-header">
    <div>
        <h1 class="page-title">Network overview</h1>
        <p class="page-subtitle">Select a host to view details and manage imaging.</p>
    </div>
    <div class="header-buttons">
        <button type="button" class="btn btn-secondary" onclick="alert('Otevře formulář registrace nového hosta')">
            <svg width="15" height="15" viewBox="0 0 15 15" fill="none"><path d="M3.12451 7.50001H11.8755M7.50001 3.12451V11.8755" stroke-width="1.6" stroke-linecap="round" stroke="#202B33"/></svg>
            Register a host
        </button>
        <button type="button" class="btn btn-primary" onclick="alert('Spustí hromadné nasazení image')">
            <svg width="15" height="15" viewBox="0 0 15 15" fill="none"><path d="M3.12451 3.12529C3.12445 2.90536 3.18242 2.68931 3.29258 2.49895C3.40275 2.30859 3.5612 2.15066 3.75193 2.04111C3.94267 1.93156 4.15894 1.87426 4.37891 1.87501C4.59888 1.87575 4.81475 1.93452 5.00474 2.04536L12.5038 6.41882C12.693 6.52861 12.8502 6.68614 12.9594 6.87567C13.0687 7.06519 13.1263 7.28007 13.1265 7.49884C13.1267 7.7176 13.0695 7.93258 12.9605 8.12229C12.8516 8.31201 12.6947 8.46981 12.5057 8.57993L5.00474 12.9546C4.81475 13.0655 4.59888 13.1242 4.37891 13.125C4.15894 13.1257 3.94267 13.0684 3.75193 12.9589C3.5612 12.8493 3.40275 12.6914 3.29258 12.5011C3.18242 12.3107 3.12445 12.0946 3.12451 11.8747V3.12529Z" stroke-width="1.6" stroke-linecap="round" stroke="white"/></svg>
            Deploy an image
        </button>
    </div>
</div>

<div class="overview-top-grid">
    <!-- Levá karta: Lab network -->
    <div class="card network-card">
        <div class="card-header">
            <div class="card-header-left">
                <span class="card-title">Lab network</span>
                <div class="filter-tabs" id="groupFilterTabs">
                    <button type="button" class="filter-tab active" data-group="all">All groups</button>
                    <button type="button" class="filter-tab" data-group="Computer Lab A">Computer Lab A</button>
                    <button type="button" class="filter-tab" data-group="Computer Lab B">Computer Lab B</button>
                    <button type="button" class="filter-tab" data-group="Staff">Staff</button>
                </div>
            </div>
            <div class="card-header-right">
                <div class="legend">
                    <span class="legend-item"><span class="dot dot-primary"></span>Deploying</span>
                    <span class="legend-item"><span class="dot dot-warning"></span>Queued</span>
                    <span class="legend-item"><span class="dot dot-muted"></span>Idle</span>
                    <span class="legend-item"><span class="dot dot-accent"></span>Selected</span>
                </div>
                <span class="mono-meta"><?= (int)($counts['hosts'] ?? 0) ?> hosts · <?= (int)($counts['groups'] ?? 0) ?> groups</span>
            </div>
        </div>

        <div class="network-canvas">
            <div class="server-node">
                <div class="server-box">
                    <svg width="22" height="22" viewBox="0 0 22 22" fill="none">
                        <path d="M5.49956 5.49957H5.50872M5.49956 16.5005H5.50872M3.66608 1.83261H18.3339C19.3465 1.83261 20.1674 2.65349 20.1674 3.66609V7.33305C20.1674 8.34565 19.3465 9.16653 18.3339 9.16653H3.66608C2.65347 9.16653 1.8326 8.34565 1.8326 7.33305V3.66609C1.8326 2.65349 2.65347 1.83261 3.66608 1.83261ZM3.66608 12.8335H18.3339C19.3465 12.8335 20.1674 13.6544 20.1674 14.667V18.3339C20.1674 19.3465 19.3465 20.1674 18.3339 20.1674H3.66608C2.65347 20.1674 1.8326 19.3465 1.8326 18.3339V14.667C1.8326 13.6544 2.65347 12.8335 3.66608 12.8335Z" stroke-width="1.6" stroke-linecap="round" stroke="#4AC4B1"/>
                    </svg>
                </div>
                <div class="server-name">fog-primary</div>
                <div class="server-ip"><span class="dot dot-accent"></span>10.0.0.1</div>
            </div>

            <div class="groups-container">
                <div class="groups-col">
                    <!-- Computer Lab A -->
                    <div class="lab-section" data-lab-group="Computer Lab A">
                        <div class="lab-badge">COMPUTER LAB A</div>
                        <div class="hosts-grid">
                            <?php foreach ($groupedHosts['Computer Lab A'] as $host): ?>
                                <?php
                                $isSelected = !empty($host['selected']);
                                $hostStatus = htmlspecialchars((string)($host['status'] ?? 'idle'), ENT_QUOTES, 'UTF-8');
                                $hostJson = htmlspecialchars((string)json_encode($host), ENT_QUOTES, 'UTF-8');
                                $hostName = htmlspecialchars((string)($host['name'] ?? ''), ENT_QUOTES, 'UTF-8');
                                ?>
                                <button type="button"
                                        class="host-node status-<?= $hostStatus ?> <?= $isSelected ? 'is-selected' : '' ?>"
                                        data-host="<?= $hostJson ?>">
                                    <div class="host-icon-box">
                                        <svg width="16" height="16" viewBox="0 0 16 16" fill="none">
                                            <path d="M5.33311 14H10.6669M7.99999 11.3333V14M2.66623 2H13.3338C14.0702 2 14.6672 2.59695 14.6672 3.33333V10C14.6672 10.7364 14.0702 11.3333 13.3338 11.3333H2.66623C1.9298 11.3333 1.33279 10.7364 1.33279 10V3.33333C1.33279 2.59695 1.9298 2 2.66623 2Z" stroke-width="1.6" stroke-linecap="round"/>
                                        </svg>
                                    </div>
                                    <span class="host-label"><?= $hostName ?></span>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Computer Lab B -->
                    <div class="lab-section" data-lab-group="Computer Lab B">
                        <div class="lab-badge">COMPUTER LAB B</div>
                        <div class="hosts-grid">
                            <?php foreach ($groupedHosts['Computer Lab B'] as $host): ?>
                                <?php
                                $hostStatus = htmlspecialchars((string)($host['status'] ?? 'idle'), ENT_QUOTES, 'UTF-8');
                                $hostJson = htmlspecialchars((string)json_encode($host), ENT_QUOTES, 'UTF-8');
                                $hostName = htmlspecialchars((string)($host['name'] ?? ''), ENT_QUOTES, 'UTF-8');
                                ?>
                                <button type="button"
                                        class="host-node status-<?= $hostStatus ?>"
                                        data-host="<?= $hostJson ?>">
                                    <div class="host-icon-box">
                                        <svg width="16" height="16" viewBox="0 0 16 16" fill="none">
                                            <path d="M5.33311 14H10.6669M7.99999 11.3333V14M2.66623 2H13.3338C14.0702 2 14.6672 2.59695 14.6672 3.33333V10C14.6672 10.7364 14.0702 11.3333 13.3338 11.3333H2.66623C1.9298 11.3333 1.33279 10.7364 1.33279 10V3.33333C1.33279 2.59695 1.9298 2 2.66623 2Z" stroke-width="1.6" stroke-linecap="round"/>
                                        </svg>
                                    </div>
                                    <span class="host-label"><?= $hostName ?></span>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- Pravý sloupec v síti: Staff -->
                <div class="groups-col">
                    <div class="lab-section" data-lab-group="Staff">
                        <div class="lab-badge">STAFF</div>
                        <div class="hosts-grid cols-3">
                            <?php foreach ($groupedHosts['Staff'] as $host): ?>
                                <?php
                                $hostStatus = htmlspecialchars((string)($host['status'] ?? 'idle'), ENT_QUOTES, 'UTF-8');
                                $hostJson = htmlspecialchars((string)json_encode($host), ENT_QUOTES, 'UTF-8');
                                $hostName = htmlspecialchars((string)($host['name'] ?? ''), ENT_QUOTES, 'UTF-8');
                                ?>
                                <button type="button"
                                        class="host-node status-<?= $hostStatus ?>"
                                        data-host="<?= $hostJson ?>">
                                    <div class="host-icon-box">
                                        <svg width="16" height="16" viewBox="0 0 16 16" fill="none">
                                            <path d="M5.33311 14H10.6669M7.99999 11.3333V14M2.66623 2H13.3338C14.0702 2 14.6672 2.59695 14.6672 3.33333V10C14.6672 10.7364 14.0702 11.3333 13.3338 11.3333H2.66623C1.9298 11.3333 1.33279 10.7364 1.33279 10V3.33333C1.33279 2.59695 1.9298 2 2.66623 2Z" stroke-width="1.6" stroke-linecap="round"/>
                                        </svg>
                                    </div>
                                    <span class="host-label"><?= $hostName ?></span>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="more-hosts-pill">
                + <?= max(0, (int)($counts['hosts'] ?? 0) - count($data['hosts'])) ?> more hosts not shown · use group filter to narrow view
            </div>
        </div>

        <div class="card-footer-bar">
            <div class="status-summary">
                <span><span class="dot dot-primary"></span><?= (int)($counts['deploying'] ?? 0) ?> deploying</span>
                <span><span class="dot dot-warning"></span><?= (int)($counts['queued'] ?? 0) ?> queued</span>
                <span><span class="dot dot-muted"></span><?= (int)($counts['idle'] ?? 0) ?> idle</span>
            </div>
            <span class="mono-meta">fog-primary · 10.0.0.1</span>
        </div>
    </div>

    <!-- Pravý panel: Detail vybraného hosta -->
    <div class="inspector-card" id="hostInspector">
        <div class="inspector-top">
            <div class="inspector-header">
                <div class="inspector-identity">
                    <div class="inspector-icon">
                        <svg width="16" height="16" viewBox="0 0 16 16" fill="none">
                            <path d="M5.33311 14H10.6669M7.99999 11.3333V14M2.66623 2H13.3338C14.0702 2 14.6672 2.59695 14.6672 3.33333V10C14.6672 10.7364 14.0702 11.3333 13.3338 11.3333H2.66623C1.9298 11.3333 1.33279 10.7364 1.33279 10V3.33333C1.33279 2.59695 1.9298 2 2.66623 2Z" stroke-width="1.6" stroke-linecap="round" stroke="#4AC4B1"/>
                        </svg>
                    </div>
                    <div>
                        <div class="inspector-name" id="inspName"><?= htmlspecialchars((string)($selectedHost['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="inspector-status">
                            <span class="dot dot-muted" id="inspStatusDot"></span>
                            <span id="inspStatusText"><?= strtoupper(htmlspecialchars((string)($selectedHost['status'] ?? 'idle'), ENT_QUOTES, 'UTF-8')) ?></span>
                        </div>
                    </div>
                </div>
                <span class="esc-badge">ESC</span>
            </div>

            <div class="inspector-meta-grid">
                <div>
                    <div class="meta-label">IP ADDRESS</div>
                    <div class="meta-value" id="inspIp"><?= htmlspecialchars((string)($selectedHost['ip'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                </div>
                <div>
                    <div class="meta-label">MAC</div>
                    <div class="meta-value" id="inspMac"><?= htmlspecialchars((string)($selectedHost['mac'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                </div>
                <div>
                    <div class="meta-label">GROUP</div>
                    <div class="meta-value" id="inspGroup"><?= htmlspecialchars((string)($selectedHost['group_short'] ?? $selectedHost['group'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                </div>
            </div>
        </div>

        <div class="inspector-body">
            <!-- Last deployment -->
            <div class="insp-section">
                <div class="insp-section-title">Last deployment</div>
                <div class="deploy-box">
                    <div class="deploy-box-top">
                        <span class="deploy-image-name" id="inspImage"><?= htmlspecialchars((string)($selectedHost['image'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                        <span class="badge-success">SUCCESS</span>
                    </div>
                    <div class="deploy-box-meta">
                        <span id="inspLastDeploy"><?= htmlspecialchars((string)($selectedHost['last_deploy'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                        <span id="inspSizeDuration"><?= htmlspecialchars((string)($selectedHost['size_duration'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                </div>
            </div>

            <!-- Hardware -->
            <div class="insp-section">
                <div class="insp-section-title">Hardware</div>
                <div class="hw-list">
                    <div class="hw-row">
                        <span>Manufacturer</span>
                        <span class="mono-val" id="inspManuf"><?= htmlspecialchars((string)($selectedHost['manufacturer'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                    <div class="hw-row">
                        <span>CPU</span>
                        <span class="mono-val" id="inspCpu"><?= htmlspecialchars((string)($selectedHost['cpu'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                    <div class="hw-row">
                        <span>RAM</span>
                        <span class="mono-val" id="inspRam"><?= htmlspecialchars((string)($selectedHost['ram'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                    <div class="hw-row no-border">
                        <span>Storage</span>
                        <span class="mono-val" id="inspStorage"><?= htmlspecialchars((string)($selectedHost['storage'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                </div>
            </div>

            <!-- Deployment history -->
            <div class="insp-section">
                <div class="insp-section-header">
                    <span class="insp-section-title">Deployment history</span>
                    <span class="mono-meta">36 total</span>
                </div>
                <div class="mini-bar-chart">
                    <div class="bar h-10 muted"></div>
                    <div class="bar h-18 accent"></div>
                    <div class="bar h-10 muted"></div>
                    <div class="bar h-24 accent"></div>
                    <div class="bar h-14 primary"></div>
                    <div class="bar h-36 primary"></div>
                    <div class="bar h-28 primary"></div>
                    <div class="bar h-10 muted"></div>
                    <div class="bar h-20 accent"></div>
                    <div class="bar h-32 primary"></div>
                    <div class="bar h-16 accent"></div>
                    <div class="bar h-28 primary"></div>
                </div>
                <div class="mono-meta-sm">Last 12 weeks · all successful</div>
            </div>

            <!-- Assigned snapins -->
            <div class="insp-section">
                <div class="insp-section-title">Assigned snapins</div>
                <div class="snapins-wrap" id="inspSnapins">
                    <?php
                    $snapins = is_array($selectedHost['snapins'] ?? null) ? $selectedHost['snapins'] : [];
                    foreach ($snapins as $snap):
                    ?>
                        <span class="snapin-tag"><?= htmlspecialchars((string)$snap, ENT_QUOTES, 'UTF-8') ?></span>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="inspector-actions">
            <div class="insp-section-title">Actions</div>
            <div class="action-row-main">
                <button type="button" class="btn btn-primary flex-1" onclick="triggerHostAction('deploy')">
                    <svg width="13" height="13" viewBox="0 0 13 13" fill="none"><path d="M2.70789 2.70858C2.70783 2.51798 2.75807 2.33073 2.85355 2.16576C2.94902 2.00078 3.08635 1.8639 3.25165 1.76896C3.41696 1.67401 3.60439 1.62436 3.79503 1.62501C3.98567 1.62565 4.17276 1.67658 4.33742 1.77264L10.8366 5.56298C11.0006 5.65813 11.1368 5.79466 11.2315 5.95891C11.3262 6.12317 11.3761 6.3094 11.3763 6.49899C11.3764 6.68858 11.3268 6.8749 11.2324 7.03932C11.138 7.20374 11.0021 7.3405 10.8382 7.43594L4.33742 11.2274C4.17276 11.3234 3.98567 11.3743 3.79503 11.375C3.60439 11.3756 3.41696 11.326 3.25165 11.231C3.08635 11.1361 2.94902 10.9992 2.85355 10.8342C2.75807 10.6693 2.70783 10.482 2.70789 10.2914V2.70858Z" stroke-width="1.6" stroke-linecap="round" stroke="white"/></svg>
                    Deploy image
                </button>
                <button type="button" class="btn btn-secondary" onclick="triggerHostAction('capture')">
                    <svg width="13" height="13" viewBox="0 0 13 13" fill="none"><path d="M3.24973 3.24974H3.25514M3.24973 9.75026H3.25514M2.16631 1.0829H10.8337C11.432 1.0829 11.9171 1.56796 11.9171 2.16632V4.33316C11.9171 4.93152 11.432 5.41658 10.8337 5.41658H2.16631C1.56795 5.41658 1.08289 4.93152 1.08289 4.33316V2.16632C1.08289 1.56796 1.56795 1.0829 2.16631 1.0829ZM2.16631 7.58342H10.8337C11.432 7.58342 11.9171 8.06848 11.9171 8.66684V10.8337C11.9171 11.432 11.432 11.9171 10.8337 11.9171H2.16631C1.56795 11.9171 1.08289 11.432 1.08289 10.8337V8.66684C1.08289 8.06848 1.56795 7.58342 2.16631 7.58342Z" stroke-width="1.6" stroke-linecap="round" stroke="#202B33"/></svg>
                    Capture
                </button>
            </div>
            <div class="action-row-sub">
                <button type="button" class="btn-sub" onclick="triggerHostAction('edit')">Edit host</button>
                <button type="button" class="btn-sub" onclick="triggerHostAction('wol')">Wake on LAN</button>
                <button type="button" class="btn-sub danger" onclick="triggerHostAction('delete')">Delete host</button>
            </div>
        </div>

        <div class="inspector-footer">
            <span>DEMO DATA · Simulated host state</span>
            <span>14:29 UTC</span>
        </div>
    </div>
</div>

<!-- Spodní řada: Active tasks + Recent activity -->
<div class="overview-bottom-grid">
    <!-- Active tasks -->
    <div class="card flex-1">
        <div class="card-header">
            <div class="card-header-left">
                <span class="card-title">Active tasks</span>
                <span class="count-pill"><?= sprintf('%02d', count($data['active_tasks'])) ?></span>
            </div>
            <a href="?page=tasks" class="link-primary">View all ↗</a>
        </div>
        <div class="list-body">
            <?php foreach ($data['active_tasks'] as $task): ?>
                <div class="list-row">
                    <span class="task-host"><?= htmlspecialchars((string)($task['host'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="task-image"><?= htmlspecialchars((string)($task['image'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                    <?php if (($task['status'] ?? '') === 'deploying'): ?>
                        <div class="progress-wrap">
                            <div class="progress-track">
                                <div class="progress-fill" style="width: <?= (int)($task['progress'] ?? 0) ?>%"></div>
                            </div>
                            <span class="progress-pct"><?= (int)($task['progress'] ?? 0) ?>%</span>
                        </div>
                    <?php else: ?>
                        <div class="queued-status">
                            <span class="dot dot-warning"></span>
                            <span>Queued</span>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Recent activity -->
    <div class="card activity-card">
        <div class="card-header">
            <span class="card-title">Recent activity</span>
            <a href="?page=reports" class="link-primary">View log ↗</a>
        </div>
        <div class="list-body">
            <?php foreach ($data['recent_activity'] as $act): ?>
                <?php $actType = (string)($act['type'] ?? ''); ?>
                <div class="list-row">
                    <div class="activity-icon <?= ($actType === 'success' || $actType === 'image') ? 'is-accent' : '' ?>">
                        <svg width="11" height="11" viewBox="0 0 11 11" fill="none">
                            <path d="M9.16631 2.75L4.12515 7.7913L1.83371 5.4998" stroke-width="1.6" stroke-linecap="round" stroke="currentColor"/>
                        </svg>
                    </div>
                    <div class="activity-info">
                        <div class="activity-title"><?= htmlspecialchars((string)($act['title'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="activity-desc"><?= htmlspecialchars((string)($act['desc'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                    <span class="activity-time"><?= htmlspecialchars((string)($act['time'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<script>
document.querySelectorAll('.filter-tab').forEach(tab => {
    tab.addEventListener('click', () => {
        document.querySelectorAll('.filter-tab').forEach(t => t.classList.remove('active'));
        tab.classList.add('active');
        const group = tab.dataset.group;

        document.querySelectorAll('.lab-section').forEach(sec => {
            sec.style.display = (group === 'all' || sec.dataset.labGroup === group) ? 'flex' : 'none';
        });
    });
});

document.querySelectorAll('.host-node').forEach(node => {
    node.addEventListener('click', () => {
        document.querySelectorAll('.host-node').forEach(n => n.classList.remove('is-selected'));
        node.classList.add('is-selected');

        const host = JSON.parse(node.dataset.host || '{}');
        document.getElementById('inspName').textContent = host.name || '';
        document.getElementById('inspStatusText').textContent = (host.status || 'idle').toUpperCase();
        document.getElementById('inspIp').textContent = host.ip || '';
        document.getElementById('inspMac').textContent = host.mac || '';
        document.getElementById('inspGroup').textContent = host.group_short || host.group || '';
        document.getElementById('inspImage').textContent = host.image || '';
        document.getElementById('inspLastDeploy').textContent = host.last_deploy || '';
        document.getElementById('inspSizeDuration').textContent = host.size_duration || '';
        document.getElementById('inspManuf').textContent = host.manufacturer || '';
        document.getElementById('inspCpu').textContent = host.cpu || '';
        document.getElementById('inspRam').textContent = host.ram || '';
        document.getElementById('inspStorage').textContent = host.storage || '';

        const snapinsWrap = document.getElementById('inspSnapins');
        snapinsWrap.innerHTML = '';
        (host.snapins || []).forEach(s => {
            const span = document.createElement('span');
            span.className = 'snapin-tag';
            span.textContent = s;
            snapinsWrap.appendChild(span);
        });
    });
});

const searchInput = document.getElementById('globalSearchInput');
if (searchInput) {
    document.addEventListener('keydown', (e) => {
        if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
            e.preventDefault();
            searchInput.focus();
        }
    });

    searchInput.addEventListener('input', (e) => {
        const q = e.target.value.toLowerCase().trim();
        document.querySelectorAll('.host-node').forEach(node => {
            const host = JSON.parse(node.dataset.host || '{}');
            const match = (host.name || '').toLowerCase().includes(q) || (host.ip || '').toLowerCase().includes(q);
            node.style.opacity = match ? '1' : '0.2';
        });
    });
}

function triggerHostAction(action) {
    const hostName = document.getElementById('inspName').textContent;
    alert(`Akce "${action}" připravena k odeslání na FOG API pro stanici: ${hostName}`);
}
</script>