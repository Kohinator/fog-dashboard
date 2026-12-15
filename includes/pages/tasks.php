<?php
// includes/pages/tasks.php

$tasksData = $fog->getTasksData();

$stats          = $tasksData['stats'] ?? [];
$queue          = $tasksData['queue'] ?? [];
$capacity       = $tasksData['capacity'] ?? [];
$scheduledNext  = $tasksData['scheduled_next'] ?? [];
$completions    = $tasksData['completions'] ?? [];
$serverMeta     = $tasksData['server_meta'] ?? [
    'node'    => 'fog-primary',
    'ip'      => '10.0.0.1',
    'version' => 'v1.5.10',
    'label'   => 'ILLUSTRATIVE SNAPSHOT · NOT CONNECTED',
];

$activeCount = $stats['active_count'] ?? count($queue);
$isDemo      = method_exists($fog, 'isDemoMode') ? $fog->isDemoMode() : (defined('USE_DEMO_DATA') && USE_DEMO_DATA);
?>

<div class="tasks-page">
    <?php if ($isDemo): ?>
        <div class="demo-banner" role="status">
            <span class="demo-banner-icon" aria-hidden="true">
                <svg width="14" height="14" viewBox="0 0 14 14" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M8.75 0V4.2C8.75 4.65 9.1 5.05 9.4 5.5L13.78 11.93C14.15 12.47 13.76 14 12.25 14H1.75C0.24 14 -0.15 12.47 0.22 11.93L4.6 5.5C4.9 5.05 5.25 4.65 5.25 4.2V0" stroke="#087F79" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/>
                    <path d="M3.94 0H10.06" stroke="#087F79" stroke-width="1.4" stroke-linecap="round"/>
                </svg>
            </span>
            <strong class="demo-banner-badge">DEMO DATA</strong>
            <span class="demo-banner-text">Illustrative environment. No live server is connected.</span>
            <span class="demo-banner-meta">SNAPSHOT · 24 OCT 2026, 14:32 UTC</span>
        </div>
    <?php endif; ?>

    <!-- Page Header -->
    <div class="tasks-header">
        <div class="tasks-header-copy">
            <h1 class="tasks-title">Tasks</h1>
            <p class="tasks-subtitle">Monitor deployment and capture jobs, scheduled batches and task history.</p>
        </div>
        <div class="tasks-header-actions">
            <button type="button" class="btn-secondary-outline" id="exportHistoryBtn">
                <svg width="14" height="14" viewBox="0 0 14 14" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                    <path d="M7 8.75V1.75M9.91667 5.83333L7 8.75L4.08333 5.83333M12.25 8.75V11.0833C12.25 11.3928 12.1271 11.6895 11.9083 11.9083C11.6895 12.1271 11.3928 12.25 11.0833 12.25H2.91667C2.60725 12.25 2.3105 12.1271 2.09171 11.9083C1.87292 11.6895 1.75 11.3928 1.75 11.0833V8.75" stroke="#202B33" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <span>Export history</span>
            </button>
            <button type="button" class="btn-primary-teal" id="openCreateTaskBtn">
                <svg width="14" height="14" viewBox="0 0 14 14" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                    <path d="M7 1.4V12.6M1.4 7H12.6" stroke="#FFFFFF" stroke-width="1.6" stroke-linecap="round"/>
                </svg>
                <span>Create task</span>
            </button>
        </div>
    </div>

    <!-- 4 KPI Cards -->
    <div class="tasks-kpi-grid">
        <div class="tasks-kpi-card">
            <div class="tasks-kpi-label">Active tasks</div>
            <div class="tasks-kpi-value" id="kpiActiveCount"><?= (int)$activeCount ?></div>
            <div class="tasks-kpi-sub" id="kpiActiveSub"><?= htmlspecialchars($stats['active_sub'] ?? '3 deploying · 1 queued') ?></div>
        </div>
        <div class="tasks-kpi-card">
            <div class="tasks-kpi-label">Completed today</div>
            <div class="tasks-kpi-value" id="kpiCompletedCount"><?= (int)($stats['completed_today'] ?? 36) ?></div>
            <div class="tasks-kpi-sub"><?= htmlspecialchars($stats['completed_sub'] ?? '35 deployments · 1 capture') ?></div>
        </div>
        <div class="tasks-kpi-card">
            <div class="tasks-kpi-label">Aggregate throughput</div>
            <div class="tasks-kpi-value" id="kpiThroughput"><?= htmlspecialchars($stats['throughput'] ?? '16.1 GB/min') ?></div>
            <div class="tasks-kpi-sub" id="kpiThroughputSub"><?= htmlspecialchars($stats['throughput_sub'] ?? 'Across 3 unicast transfers') ?></div>
        </div>
        <div class="tasks-kpi-card">
            <div class="tasks-kpi-label">Next scheduled batch</div>
            <div class="tasks-kpi-value"><?= htmlspecialchars($stats['next_batch_time'] ?? '18:00') ?></div>
            <div class="tasks-kpi-sub"><?= htmlspecialchars($stats['next_batch_sub'] ?? 'Computer Lab B · 24 hosts') ?></div>
        </div>
    </div>

    <!-- Main 2-Column Content (Active Queue + Right Sidebar) -->
    <div class="tasks-main-split">
        <!-- Left: Active Queue -->
        <div class="tasks-queue-col">
            <div class="tasks-panel">
                <div class="tasks-panel-header">
                    <h2 class="tasks-panel-title" id="activeQueueTitle">Active queue · <?= count($queue) ?></h2>
                    <span class="tasks-panel-link-text"><?= htmlspecialchars($tasksData['snapshot_label'] ?? 'Snapshot at 14:32 UTC') ?></span>
                </div>

                <div class="queue-list" id="activeQueueList">
                    <?php if (empty($queue)): ?>
                        <div class="queue-empty">No active or queued imaging tasks right now.</div>
                    <?php else: ?>
                        <?php foreach ($queue as $job): ?>
                            <?php
                            $status    = strtolower($job['status'] ?? 'deploying');
                            $isQueued  = ($status === 'queued');
                            $taskId    = htmlspecialchars((string)($job['id'] ?? $job['host']));
                            $host      = htmlspecialchars((string)($job['host'] ?? ''));
                            $group     = htmlspecialchars((string)($job['group'] ?? ''));
                            $image     = htmlspecialchars((string)($job['image'] ?? ''));
                            $modeNode  = htmlspecialchars((string)($job['mode_node'] ?? 'Unicast deploy · fog-primary'));
                            $progress  = isset($job['progress']) ? max(0, min(100, (int)$job['progress'])) : 0;
                            $speed     = htmlspecialchars((string)($job['speed'] ?? ''));
                            $remaining = htmlspecialchars((string)($job['remaining'] ?? ''));
                            $queueMsg  = htmlspecialchars((string)($job['queue_message'] ?? 'Waiting for an available imaging slot'));
                            ?>
                            <div class="queue-item" data-task-id="<?= $taskId ?>" data-status="<?= htmlspecialchars($status) ?>">
                                <div class="queue-item-top">
                                    <span class="queue-host-icon" aria-hidden="true">
                                        <svg width="16" height="13" viewBox="0 0 16 13" fill="none" xmlns="http://www.w3.org/2000/svg">
                                            <rect x="0.8" y="0.8" width="14.4" height="9.2" rx="1.2" stroke="<?= $isQueued ? '#AA6B08' : '#087F79' ?>" stroke-width="1.4"/>
                                            <path d="M5.2 12.2H10.8M8 10V12.2" stroke="<?= $isQueued ? '#AA6B08' : '#087F79' ?>" stroke-width="1.4" stroke-linecap="round"/>
                                        </svg>
                                    </span>
                                    <span class="queue-host-name"><?= $host ?></span>
                                    <span class="queue-host-group"><?= $group ?></span>

                                    <?php if ($isQueued): ?>
                                        <span class="status-pill status-pill-queued">
                                            <span class="status-dot status-dot-queued"></span>
                                            <span>Queued</span>
                                        </span>
                                    <?php else: ?>
                                        <span class="status-pill status-pill-deploying">
                                            <span class="status-dot status-dot-deploying"></span>
                                            <span>Deploying</span>
                                        </span>
                                    <?php endif; ?>

                                    <button type="button" class="queue-cancel-btn" data-cancel-task="<?= $taskId ?>" data-host-name="<?= $host ?>">Cancel</button>
                                </div>

                                <div class="queue-item-bottom">
                                    <div class="queue-meta-col">
                                        <div class="queue-image-name"><?= $image ?></div>
                                        <div class="queue-mode-node"><?= $modeNode ?></div>
                                    </div>

                                    <div class="queue-progress-col">
                                        <?php if ($isQueued): ?>
                                            <div class="queue-waiting-text"><?= $queueMsg ?></div>
                                            <div class="queue-waiting-sub">Waiting for slot</div>
                                        <?php else: ?>
                                            <div class="queue-progress-row">
                                                <div class="queue-progress-track">
                                                    <div class="queue-progress-fill" style="width: <?= $progress ?>%;"></div>
                                                </div>
                                                <span class="queue-progress-pct"><?= $progress ?>%</span>
                                            </div>
                                            <div class="queue-speed-mono"><?= $speed ?></div>
                                        <?php endif; ?>
                                    </div>

                                    <div class="queue-eta-col">
                                        <div class="queue-eta-label">EST. REMAINING</div>
                                        <div class="queue-eta-value"><?= $remaining ?></div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Right: Imaging Capacity, Scheduled Next, Illustrative Progress -->
        <div class="tasks-side-col">
            <!-- Imaging capacity -->
            <div class="tasks-panel">
                <div class="tasks-panel-header">
                    <h2 class="tasks-panel-title">Imaging capacity</h2>
                </div>
                <div class="tasks-panel-body">
                    <div class="capacity-rows">
                        <div class="capacity-row">
                            <span class="capacity-key">Storage node</span>
                            <span class="capacity-val-mono"><?= htmlspecialchars($capacity['storage_node'] ?? 'fog-primary') ?></span>
                        </div>
                        <div class="capacity-row">
                            <span class="capacity-key">Active / max clients</span>
                            <span class="capacity-val-mono" id="capClients"><?= htmlspecialchars($capacity['active_max_clients'] ?? '3 / 3') ?></span>
                        </div>
                        <div class="capacity-row">
                            <span class="capacity-key">Queued</span>
                            <span class="capacity-val" id="capQueued"><?= htmlspecialchars($capacity['queued_label'] ?? '1 host') ?></span>
                        </div>
                        <div class="capacity-row">
                            <span class="capacity-key">Capture tasks</span>
                            <span class="capacity-val"><?= htmlspecialchars($capacity['capture_tasks'] ?? '0 active') ?></span>
                        </div>
                    </div>

                    <div class="capacity-badge-wrap" id="capBadgeWrap">
                        <?php if (!empty($capacity['all_slots_in_use'])): ?>
                            <span class="status-pill status-pill-queued">
                                <span class="status-dot status-dot-queued"></span>
                                <span>All slots in use</span>
                            </span>
                        <?php else: ?>
                            <span class="status-pill status-pill-deploying">
                                <span class="status-dot status-dot-deploying"></span>
                                <span>Slots available</span>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Scheduled next -->
            <div class="tasks-panel">
                <div class="tasks-panel-header">
                    <h2 class="tasks-panel-title">Scheduled next</h2>
                    <a href="index.php?page=reports" class="tasks-panel-link">View schedule ↗</a>
                </div>
                <div class="tasks-panel-body">
                    <div class="scheduled-summary">
                        <div class="scheduled-time"><?= htmlspecialchars($scheduledNext['time'] ?? '18:00') ?></div>
                        <div class="scheduled-details">
                            <div class="scheduled-target"><?= htmlspecialchars($scheduledNext['target'] ?? 'Computer Lab B') ?></div>
                            <div class="scheduled-meta"><?= htmlspecialchars($scheduledNext['meta'] ?? '24 hosts · Win11-Edu-24H2') ?></div>
                        </div>
                    </div>
                    <p class="scheduled-note"><?= htmlspecialchars($scheduledNext['note'] ?? 'Wake on LAN enabled. Hosts must be configured for network boot.') ?></p>
                </div>
            </div>

            <!-- Illustrative progress callout -->
            <div class="illustrative-callout">
                <div class="illustrative-callout-title">Illustrative progress</div>
                <p class="illustrative-callout-text">Task percentages are frozen demo values, not live telemetry.</p>
            </div>
        </div>
    </div>

    <!-- Recent completions -->
    <div class="tasks-panel tasks-completions-panel">
        <div class="tasks-panel-header">
            <h2 class="tasks-panel-title">Recent completions</h2>
            <a href="index.php?page=reports" class="tasks-panel-link">View full task history ↗</a>
        </div>

        <div class="completions-table-wrap">
            <table class="completions-table" id="recentCompletionsTable">
                <thead>
                    <tr>
                        <th>Host</th>
                        <th>Operation</th>
                        <th>Image</th>
                        <th>Finished (UTC)</th>
                        <th>Duration</th>
                        <th>Result</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($completions as $row): ?>
                        <?php $isSuccess = strtolower($row['result'] ?? 'success') === 'success'; ?>
                        <tr>
                            <td class="col-host-mono"><?= htmlspecialchars($row['host'] ?? '') ?></td>
                            <td class="col-muted"><?= htmlspecialchars($row['operation'] ?? 'Deploy') ?></td>
                            <td class="col-muted"><?= htmlspecialchars($row['image'] ?? '') ?></td>
                            <td class="col-time-mono"><?= htmlspecialchars($row['finished_utc'] ?? '') ?></td>
                            <td class="col-time-mono"><?= htmlspecialchars($row['duration'] ?? '') ?></td>
                            <td>
                                <?php if ($isSuccess): ?>
                                    <span class="status-pill status-pill-deploying">
                                        <span class="status-dot status-dot-deploying"></span>
                                        <span>Success</span>
                                    </span>
                                <?php else: ?>
                                    <span class="status-pill status-pill-queued">
                                        <span class="status-dot status-dot-queued"></span>
                                        <span><?= htmlspecialchars($row['result'] ?? 'Warning') ?></span>
                                    </span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Footer telemetry line -->
    <div class="tasks-footer-meta">
        <span><?= htmlspecialchars($serverMeta['node'] . ' · ' . $serverMeta['ip'] . ' · ' . $serverMeta['version']) ?></span>
        <span><?= htmlspecialchars($serverMeta['label']) ?></span>
    </div>
</div>

<!-- Create Task Modal -->
<div class="tasks-modal-backdrop" id="createTaskModal" hidden>
    <div class="tasks-modal" role="dialog" aria-modal="true" aria-labelledby="createTaskModalTitle">
        <div class="tasks-modal-header">
            <h3 id="createTaskModalTitle">Create imaging task</h3>
            <button type="button" class="tasks-modal-close" id="closeCreateTaskModal" aria-label="Close modal">✕</button>
        </div>
        <form id="createTaskForm" class="tasks-modal-form">
            <div class="form-field">
                <label for="newTaskHost">Target Host</label>
                <input type="text" id="newTaskHost" name="host" placeholder="e.g. LAB-B-007" required>
            </div>
            <div class="form-field">
                <label for="newTaskGroup">Group / Lab</label>
                <input type="text" id="newTaskGroup" name="group" value="Computer Lab B" required>
            </div>
            <div class="form-field">
                <label for="newTaskImage">Image</label>
                <select id="newTaskImage" name="image">
                    <option value="Win11-Edu-24H2">Win11-Edu-24H2</option>
                    <option value="Ubuntu-24.04-LTS">Ubuntu-24.04-LTS</option>
                    <option value="Win11-Lab-Base">Win11-Lab-Base</option>
                </select>
            </div>
            <div class="form-field">
                <label for="newTaskType">Operation</label>
                <select id="newTaskType" name="type">
                    <option value="Deploy">Unicast deploy</option>
                    <option value="Capture">Image capture</option>
                </select>
            </div>
            <div class="tasks-modal-actions">
                <button type="button" class="btn-secondary-outline" id="cancelCreateTaskBtn">Cancel</button>
                <button type="submit" class="btn-primary-teal">Queue task</button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    const queueList = document.getElementById('activeQueueList');
    const queueTitle = document.getElementById('activeQueueTitle');
    const kpiActiveCount = document.getElementById('kpiActiveCount');
    const kpiActiveSub = document.getElementById('kpiActiveSub');
    const capQueued = document.getElementById('capQueued');
    const capClients = document.getElementById('capClients');
    const capBadgeWrap = document.getElementById('capBadgeWrap');
    const modal = document.getElementById('createTaskModal');
    const openModalBtn = document.getElementById('openCreateTaskBtn');
    const closeModalBtn = document.getElementById('closeCreateTaskModal');
    const cancelModalBtn = document.getElementById('cancelCreateTaskBtn');
    const createForm = document.getElementById('createTaskForm');
    const exportBtn = document.getElementById('exportHistoryBtn');

    function recalculateCounters() {
        if (!queueList) return;
        const items = Array.from(queueList.querySelectorAll('.queue-item'));
        const deploying = items.filter(el => el.dataset.status === 'deploying').length;
        const queued = items.filter(el => el.dataset.status === 'queued').length;
        const total = items.length;

        if (queueTitle) {
            queueTitle.textContent = 'Active queue · ' + total;
        }
        if (kpiActiveCount) {
            kpiActiveCount.textContent = String(total);
        }
        if (kpiActiveSub) {
            kpiActiveSub.textContent = `${deploying} deploying · ${queued} queued`;
        }
        if (capQueued) {
            capQueued.textContent = queued === 1 ? '1 host' : `${queued} hosts`;
        }
        if (capClients) {
            capClients.textContent = `${deploying} / 3`;
        }
        if (capBadgeWrap) {
            if (deploying >= 3) {
                capBadgeWrap.innerHTML = `<span class="status-pill status-pill-queued"><span class="status-dot status-dot-queued"></span><span>All slots in use</span></span>`;
            } else {
                capBadgeWrap.innerHTML = `<span class="status-pill status-pill-deploying"><span class="status-dot status-dot-deploying"></span><span>Slots available</span></span>`;
            }
        }
    }

    function bindCancelButtons(root) {
        root.querySelectorAll('[data-cancel-task]').forEach(btn => {
            if (btn.dataset.bound === '1') return;
            btn.dataset.bound = '1';
            btn.addEventListener('click', function () {
                const item = this.closest('.queue-item');
                const hostName = this.dataset.hostName || 'task';
                if (!item) return;
                if (confirm(`Cancel task for ${hostName}?`)) {
                    item.remove();
                    recalculateCounters();
                }
            });
        });
    }

    if (queueList) {
        bindCancelButtons(queueList);
    }

    function toggleModal(show) {
        if (!modal) return;
        modal.hidden = !show;
        if (show) {
            const hostInput = document.getElementById('newTaskHost');
            if (hostInput) hostInput.focus();
        }
    }

    openModalBtn?.addEventListener('click', () => toggleModal(true));
    closeModalBtn?.addEventListener('click', () => toggleModal(false));
    cancelModalBtn?.addEventListener('click', () => toggleModal(false));
    modal?.addEventListener('click', (e) => {
        if (e.target === modal) toggleModal(false);
    });

    createForm?.addEventListener('submit', function (e) {
        e.preventDefault();
        const host = document.getElementById('newTaskHost').value.trim().toUpperCase();
        const group = document.getElementById('newTaskGroup').value.trim();
        const image = document.getElementById('newTaskImage').value;
        const type = document.getElementById('newTaskType').value;

        if (!host || !queueList) return;

        const emptyState = queueList.querySelector('.queue-empty');
        if (emptyState) emptyState.remove();

        const modeText = type === 'Capture' ? 'Image capture · fog-primary' : 'Unicast deploy · fog-primary';
        const card = document.createElement('div');
        card.className = 'queue-item';
        card.dataset.taskId = 'new-' + Date.now();
        card.dataset.status = 'queued';
        card.innerHTML = `
            <div class="queue-item-top">
                <span class="queue-host-icon" aria-hidden="true">
                    <svg width="16" height="13" viewBox="0 0 16 13" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <rect x="0.8" y="0.8" width="14.4" height="9.2" rx="1.2" stroke="#AA6B08" stroke-width="1.4"/>
                        <path d="M5.2 12.2H10.8M8 10V12.2" stroke="#AA6B08" stroke-width="1.4" stroke-linecap="round"/>
                    </svg>
                </span>
                <span class="queue-host-name">${escapeHtml(host)}</span>
                <span class="queue-host-group">${escapeHtml(group)}</span>
                <span class="status-pill status-pill-queued">
                    <span class="status-dot status-dot-queued"></span>
                    <span>Queued</span>
                </span>
                <button type="button" class="queue-cancel-btn" data-cancel-task="${card.dataset.taskId}" data-host-name="${escapeHtml(host)}">Cancel</button>
            </div>
            <div class="queue-item-bottom">
                <div class="queue-meta-col">
                    <div class="queue-image-name">${escapeHtml(image)}</div>
                    <div class="queue-mode-node">${escapeHtml(modeText)}</div>
                </div>
                <div class="queue-progress-col">
                    <div class="queue-waiting-text">Waiting for an available imaging slot</div>
                    <div class="queue-waiting-sub">Waiting for slot</div>
                </div>
                <div class="queue-eta-col">
                    <div class="queue-eta-label">EST. REMAINING</div>
                    <div class="queue-eta-value">Next available</div>
                </div>
            </div>
        `;

        queueList.appendChild(card);
        bindCancelButtons(card);
        recalculateCounters();
        createForm.reset();
        document.getElementById('newTaskGroup').value = 'Computer Lab B';
        toggleModal(false);
    });

    exportBtn?.addEventListener('click', function () {
        const table = document.getElementById('recentCompletionsTable');
        if (!table) return;
        const rows = Array.from(table.querySelectorAll('tr')).map(tr =>
            Array.from(tr.querySelectorAll('th, td')).map(cell => {
                const text = cell.innerText.trim().replace(/\s+/g, ' ');
                return '"' + text.replace(/"/g, '""') + '"';
            }).join(',')
        );
        const blob = new Blob([rows.join('\n')], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'fog-task-history-2026-10-24.csv';
        document.body.appendChild(a);
        a.click();
        a.remove();
        URL.revokeObjectURL(url);
    });

    function escapeHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }
})();
</script>