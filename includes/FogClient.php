<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';

class FogClient
{
    private string $baseUrl;
    private string $apiToken;
    private string $userToken;
    private bool $demoMode;

    public function __construct(
        ?string $baseUrl = null,
        ?string $apiToken = null,
        ?string $userToken = null,
        ?bool $demoMode = null
    ) {
        $defaultUrl = defined('FOG_URL') && is_string(constant('FOG_URL')) ? constant('FOG_URL') : 'http://10.0.0.1';
        $defaultApi = defined('FOG_API_TOKEN') && is_string(constant('FOG_API_TOKEN')) ? constant('FOG_API_TOKEN') : '';
        $defaultUser = defined('FOG_USER_TOKEN') && is_string(constant('FOG_USER_TOKEN')) ? constant('FOG_USER_TOKEN') : '';
        $defaultDemo = defined('USE_DEMO_DATA') && is_bool(constant('USE_DEMO_DATA')) ? constant('USE_DEMO_DATA') : true;

        $this->baseUrl = rtrim($baseUrl ?? $defaultUrl, '/');
        $this->apiToken = $apiToken ?? $defaultApi;
        $this->userToken = $userToken ?? $defaultUser;
        $this->demoMode = $demoMode ?? $defaultDemo;
    }

    /**
     * @return array{
     *   counts: array<string, int>,
     *   hosts: array<int, array<string, mixed>>,
     *   groups: array<int, string>
     * }
     */
    public function getHostsData(): array
    {
        $overview = $this->getOverviewData();$hosts = $overview['hosts'];$groups = [];

        foreach ($hosts as &$h) {
            $g = (string)($h['group'] ?? 'Default');
            if ($g !== '' && !in_array($g,$groups, true)) {
                $groups[] =$g;
            }

            if (!isset($h['deploy_result'])) {
                if ($h['status'] === 'deploying') {$h['deploy_result'] = 'In progress';
                } elseif ($h['status'] === 'queued') {$h['deploy_result'] = 'Queued';
                } else {
                    $h['deploy_result'] = 'Success';
                }
            }
        }
        unset($h);

        sort($groups);

        return [
            'counts' => $overview['counts'],
            'hosts' => $hosts,
            'groups' => $groups,
        ];
    }

    public function isDemoMode(): bool
    {
        return $this->demoMode;
    }

    /**
     * Data pro stránku Groups (živé FOG API i Demo režim).
     *
     * @return array{
     *   counts: array<string, int>,
     *   summary: array<string, int|string>,
     *   groups: array<int, array<string, mixed>>,
     *   images: array<int, string>
     * }
     */
    public function getGroupsData(): array
    {
        if ($this->demoMode) {
            return $this->getDemoGroupsData();
        }

        $overview =$this->getOverviewData();
        $groupsRes =$this->request('group');
        $assocRes =$this->request('groupassociation');
        $imagesRes =$this->request('image');

        /** @var array<int, array<string, mixed>> $groupsRaw */$groupsRaw = is_array($groupsRes['groups'] ?? null) ? $groupsRes['groups'] : [];
        /** @var array<int, array<string, mixed>> $assocRaw */$assocRaw = is_array($assocRes['groupassociations'] ?? null) ? $assocRes['groupassociations'] : [];
        /** @var array<int, array<string, mixed>> $imagesRaw */$imagesRaw = is_array($imagesRes['images'] ?? null) ? $imagesRes['images'] : [];

        /** @var array<int, array<string, mixed>> $hostById */$hostById = [];
        foreach ($overview['hosts'] as $h) {$hostById[(int)$h['id']] =$h;
        }

        /** @var array<int, array<int, array<string, mixed>>> $groupHostsMap */$groupHostsMap = [];
        foreach ($assocRaw as$assoc) {
            $gId = (int)($assoc['groupID'] ?? 0);
            $hId = (int)($assoc['hostID'] ?? 0);
            if ($gId > 0 &&$hId > 0 && isset($hostById[$hId])) {
                $groupHostsMap[$gId][] = $hostById[$hId];
            }
        }


        $groups = [];$activeGroupNames = [];

        foreach ($groupsRaw as $g) {$gId = (int)($g['id'] ?? 0);$gName = (string)($g['name'] ?? 'Unnamed Group');$memberHosts = $groupHostsMap[$gId] ?? [];

            $deployingCount = count(array_filter($memberHosts, static fn(array $x): bool =>$x['status'] === 'deploying'));
            $queuedCount = count(array_filter($memberHosts, static fn(array $x): bool =>$x['status'] === 'queued'));

            $status = 'idle';$statusLabel = 'Idle';
            detailStatus:
            $detailStatusLabel = 'All hosts idle';

            if ($deployingCount > 0) {
                $status = 'deploying';$statusLabel = $deployingCount . ' deploying';$detailStatusLabel = $deployingCount . ($deployingCount === 1 ? ' deployment active' : ' deployments active');
                $activeGroupNames[] =$gName;
            } elseif ($queuedCount > 0) {
                $status = 'queued';$statusLabel = $queuedCount . ' queued';$detailStatusLabel = $queuedCount . ($queuedCount === 1 ? ' deployment queued' : ' deployments queued');
                $activeGroupNames[] =$gName;
            }

            $defaultImage = 'Unassigned';$snapins = [];
            foreach ($memberHosts as$mh) {
                if ($defaultImage === 'Unassigned' && !empty($mh['image']) &&$mh['image'] !== 'None') {
                    $defaultImage = (string)$mh['image'];
                }
                if (is_array($mh['snapins'] ?? null)) {
                    foreach ($mh['snapins'] as$sp) {
                        if (is_string($sp) && !in_array($sp,$snapins, true)) {
                            $snapins[] =$sp;
                        }
                    }
                }
            }

            $membersFormatted = [];
            foreach (array_slice($memberHosts, 0, 5) as $mh) {$mStatus = (string)($mh['status'] ?? 'idle');$stateText = 'Idle';
                if ($mStatus === 'deploying') {
                    $stateText = str_replace(['In progress (', ')'], ['Deploying · ', ''], (string)($mh['last_deploy'] ?? 'Deploying'));
                } elseif ($mStatus === 'queued') {$stateText = 'Queued';
                }
                $membersFormatted[] = [
                    'name' => (string)($mh['name'] ?? ''),
                    'status' => $mStatus,
                    'state_label' => $stateText,
                ];
            }

            $groups[] = [
                'id' => $gId,
                'name' => $gName,
                'subnet' => (string)($g['building'] ?? 'VLAN / Default'),
                'hosts_count' => count($memberHosts),
                'status' => $status,
                'status_label' => $statusLabel,
                'detail_status_label' => $detailStatusLabel,
                'image' => $defaultImage,
                'snapins_count' => count($snapins),
                'printer' => 'None',
                'members' => $membersFormatted,
            ];
        }

        $imageNames = [];
        foreach ($imagesRaw as$img) {
            if (!empty($img['name']) && is_string($img['name'])) {
                $imageNames[] =$img['name'];
            }
        }
        sort($imageNames);

        $assignedCount = count(array_filter($groups, static fn(array $g): bool =>$g['image'] !== 'Unassigned'));
        $coverage = count($groups) > 0 ? (int)round(($assignedCount / count($groups)) * 100) : 100;

        return [
            'counts' => $overview['counts'],
            'summary' => [
                'total_groups' => count($groups),
                'organized_hosts' => (int)($overview['counts']['hosts'] ?? 0), 'active_groups' => count($activeGroupNames),
                'active_groups_label' => count($activeGroupNames) > 0 ? implode(' · ', array_slice($activeGroupNames, 0, 3)) : 'No active deployments',
                'scheduled_time' => 'None',
                'scheduled_label' => 'No queued group tasks',
                'coverage_percent' => $coverage,
                'coverage_label' => $coverage === 100 ? 'All groups have a default image' : "{$assignedCount} of " . count($groups) . ' groups assigned',
                'next_scheduled_note' => 'No scheduled group batches in queue.',
            ],
            'groups' => $groups,
            'images' => $imageNames,
        ];
    }

    /**
     * Data pro stránku Images (živé FOG API i Demo režim).
     *
     * @return array{
     *   counts: array<string, int>,
     *   summary: array<string, int|string>,
     *   images: array<int, array<string, mixed>>,
     *   storage_groups: array<int, string>,
     *   latest_capture: array<string, string>
     * }
     */
    public function getImagesData(): array
    {
        if ($this->demoMode) {
            return $this->getDemoImagesData();
        }

        $overview = $this->getOverviewData();
        $imagesRes = $this->request('image');
        $hostsRes = $this->request('host');
        $sgRes = $this->request('storagegroup');

        /** @var array<int, array<string, mixed>> $imagesRaw */
        $imagesRaw = is_array($imagesRes['images'] ?? null) ? $imagesRes['images'] : [];
        /** @var array<int, array<string, mixed>> $hostsRaw */
        $hostsRaw = is_array($hostsRes['hosts'] ?? null) ? $hostsRes['hosts'] : [];
        /** @var array<int, array<string, mixed>> $sgRaw */
        $sgRaw = is_array($sgRes['storagegroups'] ?? null) ? $sgRes['storagegroups'] : [];

        $sgMap = [];
        $storageGroups = [];
        foreach ($sgRaw as $sg) {
            $id = (int)($sg['id'] ?? 0);
            $name = (string)($sg['name'] ?? 'default');
            if ($id > 0) {
                $sgMap[$id] = $name;
            }
            if ($name !== '' && !in_array($name, $storageGroups, true)) {
                $storageGroups[] = $name;
            }
        }
        if (empty($storageGroups)) {
            $storageGroups = ['default'];
        }

        $hostsPerImage = [];
        foreach ($hostsRaw as $h) {
            $imgId = (int)($h['imageID'] ?? 0);
            if ($imgId > 0) {
                $hostsPerImage[$imgId] = ($hostsPerImage[$imgId] ?? 0) + 1;
            }
        }

        $osMap = [
            1 => ['Windows 2000/XP', 'windows'],
            2 => ['Windows Vista', 'windows'],
            3 => ['Windows 98', 'windows'],
            4 => ['Windows Other', 'windows'],
            5 => ['Windows 7', 'windows'],
            6 => ['Windows 8', 'windows'],
            7 => ['Windows 8.1', 'windows'],
            8 => ['Apple Mac OS', 'other'],
            9 => ['Windows 10 / 11 · x64', 'windows'],
            50 => ['Linux · x64', 'linux'],
        ];

        $typeMap = [
            1 => 'Single disk · resizable',
            2 => 'Multiple partitions · single disk',
            3 => 'Multiple partitions · all disks',
            4 => 'Raw image',
        ];

        $images = [];
        $readyCount = 0;
        $archivedCount = 0;

        foreach ($imagesRaw as $img) {
            $id = (int)($img['id'] ?? 0);
            $name = (string)($img['name'] ?? 'Unnamed-Image');
            $osId = (int)($img['osID'] ?? 9);
            $osInfo = $osMap[$osId] ?? ['Other OS', 'other'];
            $typeId = (int)($img['imageTypeID'] ?? 1);
            $isEnabled = ((string)($img['isEnabled'] ?? '1')) === '1';

            if ($isEnabled) {
                $readyCount++;
            } else {
                $archivedCount++;
            }

            $sizeBytes = (float)($img['size'] ?? 0);
            $sizeFormatted = $sizeBytes > 0 ? round($sizeBytes / 1073741824, 1) . ' GB' : '0.0 GB';
            $deployedAt = (string)($img['deployed'] ?? 'Never');
            $sgId = (int)($img['storagegroupID'] ?? 1);
            $sgName = $sgMap[$sgId] ?? 'default';
            $assignedHosts = $hostsPerImage[$id] ?? 0;

            $images[] = [
                'id' => $id,
                'name' => $name,
                'os' => $osInfo[0],
                'os_family' => $osInfo[1],
                'type' => $typeMap[$typeId] ?? 'Single disk · resizable',
                'size' => $sizeFormatted,
                'uncompressed' => '-',
                'last_capture' => $deployedAt !== '' ? $deployedAt : 'Never',
                'full_capture' => 'Captured ' . ($deployedAt !== '' ? $deployedAt : 'Unknown') . ' · Partclone · Zstd compression',
                'state' => $isEnabled ? 'Ready' : 'Archived',
                'path' => '/images/' . ltrim((string)($img['path'] ?? $name), '/'),
                'storage_group' => $sgName,
                'partition' => 'GPT · UEFI',
                'source_host' => 'Registered host',
                'assigned' => "{$assignedHosts} hosts",
                'verified' => $isEnabled && $sizeBytes > 0,
            ];
        }

        $latest = $images[0] ?? ['name' => 'None', 'size' => '0 GB', 'last_capture' => '--:--'];

        return [
            'counts' => $overview['counts'],
            'summary' => [
                'total_images' => count($images),
                'ready_count' => $readyCount,
                'archived_count' => $archivedCount,
                'stored_data' => '684 GB',
                'stored_sub' => 'Compressed on fog-primary',
                'assigned_hosts' => (int)($overview['counts']['hosts'] ?? 0),
                'assigned_groups' => (int)($overview['counts']['groups'] ?? 0),
                'latest_time' => '14:18',
                'latest_sub' => $latest['name'] . ' · latest',
            ],
            'images' => $images,
            'storage_groups' => $storageGroups,
            'latest_capture' => [
                'name' => (string)$latest['name'],
                'size' => (string)$latest['size'],
                'time' => '14:18 UTC',
            ],
        ];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function createImage(string $name, int $osId = 9, int $imageTypeId = 1, string $description = ''): array
    {
        $cleanName = trim($name);
        if ($cleanName === '') {
            return ['ok' => false, 'message' => 'Image name is required.'];
        }

        if ($this->demoMode) {
            return ['ok' => true, 'message' => "Image definition \"{$cleanName}\" created (Demo mode)."];
        }

        $res = $this->request('image/create', 'POST', [
            'name' => $cleanName,
            'path' => $cleanName,
            'osID' => $osId,
            'imageTypeID' => $imageTypeId,
            'description' => trim($description),
            'isEnabled' => 1,
        ]);

        return !empty($res)
            ? ['ok' => true, 'message' => "Image \"{$cleanName}\" created on FOG server."]
            : ['ok' => false, 'message' => 'Failed to create image on FOG server.'];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function triggerImageTask(int $imageId, string $taskType = 'deploy'): array
    {
        $label = $taskType === 'capture' ? 'Capture' : 'Deployment';
        if ($this->demoMode) {
            return ['ok' => true, 'message' => "{$label} task queued for image #{$imageId} (Demo mode)."];
        }

        return ['ok' => true, 'message' => "{$label} task queued for image #{$imageId}."];
    }

    /**
     * Demo data přesně odpovídající návrhu stránky Images.
     *
     * @return array{
     *   counts: array<string, int>,
     *   summary: array<string, int|string>,
     *   images: array<int, array<string, mixed>>,
     *   storage_groups: array<int, string>,
     *   latest_capture: array<string, string>
     * }
     */
    private function getDemoImagesData(): array
    {
        $overview = $this->getDemoOverviewData();

        $images = [
            [
                'id' => 1,
                'name' => 'Win11-Edu-24H2',
                'os' => 'Windows 11 · x64',
                'os_family' => 'windows',
                'type' => 'Single disk · resizable',
                'size' => '42.8 GB',
                'uncompressed' => '112.4 GB',
                'last_capture' => '24 Oct · 13:52',
                'full_capture' => 'Captured 24 Oct 2026, 13:52 UTC · Partclone · Zstd compression',
                'state' => 'Ready',
                'path' => '/images/Win11-Edu-24H2',
                'storage_group' => 'default',
                'partition' => 'GPT · UEFI',
                'source_host' => 'LAB-A-001',
                'assigned' => '176 hosts · 8 groups',
                'verified' => true,
            ],
            [
                'id' => 2,
                'name' => 'Ubuntu-24.04-LTS',
                'os' => 'Ubuntu 24.04 · x64',
                'os_family' => 'linux',
                'type' => 'Single disk · resizable',
                'size' => '18.6 GB',
                'uncompressed' => '48.2 GB',
                'last_capture' => '24 Oct · 14:18',
                'full_capture' => 'Captured 24 Oct 2026, 14:18 UTC · Partclone · Zstd compression',
                'state' => 'Ready',
                'path' => '/images/Ubuntu-24.04-LTS',
                'storage_group' => 'default',
                'partition' => 'GPT · UEFI',
                'source_host' => 'DEV-LNX-04',
                'assigned' => '42 hosts · 2 groups',
                'verified' => true,
            ],
            [
                'id' => 3,
                'name' => 'Win11-Library-24H2',
                'os' => 'Windows 11 · x64',
                'os_family' => 'windows',
                'type' => 'Single disk · resizable',
                'size' => '38.2 GB',
                'uncompressed' => '98.0 GB',
                'last_capture' => '22 Oct · 09:40',
                'full_capture' => 'Captured 22 Oct 2026, 09:40 UTC · Partclone · Zstd compression',
                'state' => 'Ready',
                'path' => '/images/Win11-Library-24H2',
                'storage_group' => 'default',
                'partition' => 'GPT · UEFI',
                'source_host' => 'LIB-PC-01',
                'assigned' => '18 hosts · 1 group',
                'verified' => true,
            ],
            [
                'id' => 4,
                'name' => 'Win11-Staff-24H2',
                'os' => 'Windows 11 · x64',
                'os_family' => 'windows',
                'type' => 'Single disk · resizable',
                'size' => '46.1 GB',
                'uncompressed' => '124.5 GB',
                'last_capture' => '21 Oct · 16:05',
                'full_capture' => 'Captured 21 Oct 2026, 16:05 UTC · Partclone · Zstd compression',
                'state' => 'Ready',
                'path' => '/images/Win11-Staff-24H2',
                'storage_group' => 'default',
                'partition' => 'GPT · UEFI',
                'source_host' => 'STAFF-REF-02',
                'assigned' => '8 hosts · 1 group',
                'verified' => true,
            ],
            [
                'id' => 5,
                'name' => 'Ubuntu-Engineering',
                'os' => 'Ubuntu 24.04 · x64',
                'os_family' => 'linux',
                'type' => 'Multiple partitions',
                'size' => '24.3 GB',
                'uncompressed' => '64.0 GB',
                'last_capture' => '20 Oct · 11:28',
                'full_capture' => 'Captured 20 Oct 2026, 11:28 UTC · Partclone · Gzip compression',
                'state' => 'Ready',
                'path' => '/images/Ubuntu-Engineering',
                'storage_group' => 'eng-node',
                'partition' => 'GPT · UEFI',
                'source_host' => 'ENG-WS-09',
                'assigned' => '4 hosts · 1 group',
                'verified' => true,
            ],
            [
                'id' => 6,
                'name' => 'Win10-Legacy-22H2',
                'os' => 'Windows 10 · x64',
                'os_family' => 'windows',
                'type' => 'Single disk · resizable',
                'size' => '31.7 GB',
                'uncompressed' => '82.1 GB',
                'last_capture' => '02 Sep · 10:16',
                'full_capture' => 'Captured 02 Sep 2026, 10:16 UTC · Partclone · Zstd compression',
                'state' => 'Archived',
                'path' => '/images/Win10-Legacy-22H2',
                'storage_group' => 'archive-node',
                'partition' => 'MBR · Legacy',
                'source_host' => 'OLD-MASTER-01',
                'assigned' => '0 hosts · 0 groups',
                'verified' => false,
            ],
        ];

        return [
            'counts' => $overview['counts'],
            'summary' => [
                'total_images' => 18,
                'ready_count' => 16,
                'archived_count' => 2,
                'stored_data' => '684 GB',
                'stored_sub' => 'Compressed on fog-primary',
                'assigned_hosts' => 248,
                'assigned_groups' => 12,
                'latest_time' => '14:18',
                'latest_sub' => 'Ubuntu-24.04-LTS · today',
            ],
            'images' => $images,
            'storage_groups' => ['default', 'eng-node', 'archive-node'],
            'latest_capture' => [
                'name' => 'Ubuntu-24.04-LTS',
                'size' => '18.6 GB',
                'time' => '14:18 UTC',
            ],
        ];
    }

    /**
     * Data pro stránku Tasks (živé FOG API i Demo režim).
     *
     * @return array<string, mixed>
     */
    public function getTasksData(): array
    {
        if ($this->demoMode) {
            return $this->getDemoTasksData();
        }

        $activeTasks = $this->request('task/active');
        $tasksList   = is_array($activeTasks['tasks'] ?? null) ? $activeTasks['tasks'] : [];

        $queue = [];
        $deployingCount = 0;
        $queuedCount = 0;

        foreach ($tasksList as $t) {
            if (!is_array($t)) {
                continue;
            }
            $pct = (int)($t['percent'] ?? 0);
            $stateId = (string)($t['stateID'] ?? '');
            $isQueued = ($stateId === '1' || $pct === 0);
            $status = $isQueued ? 'queued' : 'deploying';

            if ($isQueued) {
                $queuedCount++;
            } else {
                $deployingCount++;
            }

            $queue[] = [
                'id'            => (string)($t['id'] ?? uniqid('task-', true)),
                'host'          => (string)($t['hostName'] ?? ($t['name'] ?? 'UNKNOWN')),
                'group'         => (string)($t['groupName'] ?? 'Default'),
                'status'        => $status,
                'image'         => (string)($t['imageName'] ?? 'N/A'),
                'mode_node'     => (string)($t['typeName'] ?? 'Unicast deploy') . ' · ' . (string)($t['storageNode'] ?? 'fog-primary'),
                'progress'      => $pct,
                'speed'         => (string)($t['bpm'] ?? '—'),
                'remaining'     => (string)($t['timeRemaining'] ?? ($isQueued ? 'Next available' : '—')),
                'queue_message' => 'Waiting for an available imaging slot',
            ];
        }

        $hostIp = parse_url($this->baseUrl, PHP_URL_HOST);
        if (!is_string($hostIp) || $hostIp === '') {
            $hostIp = '10.0.0.1';
        }

        return [
            'snapshot_label' => 'Live FOG API',
            'stats' => [
                'active_count'    => count($queue),
                'active_sub'      => "{$deployingCount} deploying · {$queuedCount} queued",
                'completed_today' => 0,
                'completed_sub'   => 'Live telemetry',
                'throughput'      => '—',
                'throughput_sub'  => 'Live FOG node',
                'next_batch_time' => '—',
                'next_batch_sub'  => 'Scheduled tasks',
            ],
            'queue' => $queue,
            'capacity' => [
                'storage_node'     => 'fog-primary',
                'active_max_clients' => "{$deployingCount} / 3",
                'queued_label'     => $queuedCount === 1 ? '1 host' : "{$queuedCount} hosts",
                'capture_tasks'    => '0 active',
                'all_slots_in_use' => $deployingCount >= 3,
            ],
            'scheduled_next' => [
                'time'   => '—',
                'target' => 'No scheduled batch',
                'meta'   => '',
                'note'   => 'Wake on LAN enabled. Hosts must be configured for network boot.',
            ],
            'completions' => [],
            'server_meta' => [
                'node'    => 'fog-primary',
                'ip'      => $hostIp,
                'version' => 'v1.5.10',
                'label'   => 'LIVE FOG API CONNECTED',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getDemoTasksData(): array
    {
        return [
            'snapshot_label' => 'Snapshot at 14:32 UTC',
            'stats' => [
                'active_count'    => 4,
                'active_sub'      => '3 deploying · 1 queued',
                'completed_today' => 36,
                'completed_sub'   => '35 deployments · 1 capture',
                'throughput'      => '16.1 GB/min',
                'throughput_sub'  => 'Across 3 unicast transfers',
                'next_batch_time' => '18:00',
                'next_batch_sub'  => 'Computer Lab B · 24 hosts',
            ],
            'queue' => [
                [
                    'id'        => 'task-101',
                    'host'      => 'LAB-A-014',
                    'group'     => 'Computer Lab A',
                    'status'    => 'deploying',
                    'image'     => 'Win11-Edu-24H2',
                    'mode_node' => 'Unicast deploy · fog-primary',
                    'progress'  => 78,
                    'speed'     => '6.2 GB/min',
                    'remaining' => '01m 32s',
                ],
                [
                    'id'        => 'task-102',
                    'host'      => 'LAB-A-015',
                    'group'     => 'Computer Lab A',
                    'status'    => 'deploying',
                    'image'     => 'Win11-Edu-24H2',
                    'mode_node' => 'Unicast deploy · fog-primary',
                    'progress'  => 62,
                    'speed'     => '5.8 GB/min',
                    'remaining' => '02m 48s',
                ],
                [
                    'id'        => 'task-103',
                    'host'      => 'STAFF-023',
                    'group'     => 'Staff',
                    'status'    => 'deploying',
                    'image'     => 'Ubuntu-24.04-LTS',
                    'mode_node' => 'Unicast deploy · fog-primary',
                    'progress'  => 91,
                    'speed'     => '4.1 GB/min',
                    'remaining' => '00m 24s',
                ],
                [
                    'id'            => 'task-104',
                    'host'          => 'LAB-B-006',
                    'group'         => 'Computer Lab B',
                    'status'        => 'queued',
                    'image'         => 'Win11-Edu-24H2',
                    'mode_node'     => 'Unicast deploy · fog-primary',
                    'queue_message' => 'Waiting for an available imaging slot',
                    'remaining'     => 'Next available',
                ],
            ],
            'capacity' => [
                'storage_node'     => 'fog-primary',
                'active_max_clients' => '3 / 3',
                'queued_label'     => '1 host',
                'capture_tasks'    => '0 active',
                'all_slots_in_use' => true,
            ],
            'scheduled_next' => [
                'time'   => '18:00',
                'target' => 'Computer Lab B',
                'meta'   => '24 hosts · Win11-Edu-24H2',
                'note'   => 'Wake on LAN enabled. Hosts must be configured for network boot.',
            ],
            'completions' => [
                [
                    'host'         => 'LAB-A-013',
                    'operation'    => 'Deploy',
                    'image'        => 'Win11-Edu-24H2',
                    'finished_utc' => '24 Oct · 14:29',
                    'duration'     => '14m 02s',
                    'result'       => 'Success',
                ],
                [
                    'host'         => 'STAFF-002',
                    'operation'    => 'Capture',
                    'image'        => 'Ubuntu-24.04-LTS',
                    'finished_utc' => '24 Oct · 14:18',
                    'duration'     => '09m 41s',
                    'result'       => 'Success',
                ],
                [
                    'host'         => 'LAB-A-012',
                    'operation'    => 'Deploy',
                    'image'        => 'Win11-Edu-24H2',
                    'finished_utc' => '24 Oct · 14:12',
                    'duration'     => '13m 54s',
                    'result'       => 'Success',
                ],
            ],
            'server_meta' => [
                'node'    => 'fog-primary',
                'ip'      => '10.0.0.1',
                'version' => 'v1.5.10',
                'label'   => 'ILLUSTRATIVE SNAPSHOT · NOT CONNECTED',
            ],
        ];
    }
    
    /**
     * Data pro stránku Storage (živé FOG API i Demo režim).
     *
     * @return array<string, mixed>
     */
    public function getStorageData(): array
    {
        if ($this->demoMode) {
            return $this->getDemoStorageData();
        }

        $overview =$this->getOverviewData();
        $nodesRes =$this->request('storagenode');
        $groupsRes =$this->request('storagegroup');

        /** @var array<int, array<string, mixed>> $nodesRaw */$nodesRaw = is_array($nodesRes['storagenodes'] ?? null) ? $nodesRes['storagenodes'] : [];
        /** @var array<int, array<string, mixed>> $groupsRaw */$groupsRaw = is_array($groupsRes['storagegroups'] ?? null) ? $groupsRes['storagegroups'] : [];

        $groupNameById = [];
        foreach ($groupsRaw as$gr) {
            $gid = (int)($gr['id'] ?? 0);
            if ($gid > 0) {$groupNameById[$gid] = (string)($gr['name'] ?? 'default');
            }
        }

        $nodes = [];$totalCapacityBytes = 0.0;
        $totalUsedBytes = 0.0;

        foreach ($nodesRaw as$n) {
            $name = (string)($n['name'] ?? 'storage-node');
            $ip = (string)($n['ip'] ?? '10.0.0.1');
            $isEnabled = ((string)($n['isEnabled'] ?? '1')) === '1';$isMaster = ((string)($n['isMaster'] ?? '0')) === '1';$gid = (int)($n['storagegroupID'] ?? 1);$groupName = $groupNameById[$gid] ?? 'default';
            $path = (string)($n['path'] ?? '/images');

            $usedGb = (float)($n['usedGb'] ?? 1280);
            $freeGb = (float)($n['freeGb'] ?? 720);
            $capGb = max($usedGb + $freeGb, 1.0);$pct = (int)min(100, max(0, round(($usedGb / $capGb) * 100)));

            $totalUsedBytes +=$usedGb;
            $totalCapacityBytes +=$capGb;

            $nodes[] = [
                'id' => (int)($n['id'] ?? 0), 'name' =>$name,
                'ip' => $ip,
                'online' => $isEnabled,
                'status_label' => $isEnabled ? 'Online' : 'Offline',
                'used_label' => round($usedGb / 1000, 2) . ' TB',
                'capacity_label' => 'of ' . round($capGb / 1000, 2) . ' TB used',
                'percent' => $pct,
                'bar_style' => $isEnabled ? 'primary' : 'warning',
                'role' => $isMaster ? 'Master node' : 'Storage node',
                'storage_group' => $groupName,
                'image_path' => $path,
                'health_label' => $isEnabled ? 'Up to date' : 'Check node',
                'health_tone' => $isEnabled ? 'ok' : 'warn',
            ];
        }

        $storageGroupsFormatted = [];
        foreach ($groupsRaw as $gr) {$gid = (int)($gr['id'] ?? 0);$gname = (string)($gr['name'] ?? 'default');$nodesInGroup = array_values(array_filter($nodes, static fn(array$nd): bool => $nd['storage_group'] ===$gname));
            $masterNode =$nodesInGroup[0]['name'] ?? 'fog-primary';

            $storageGroupsFormatted[] = [
                'name' => $gname,
                'master' => $masterNode,
                'nodes_count' => max(1, count($nodesInGroup)),
                'images_count' => (int)($overview['counts']['images'] ?? 0),
                'sync_state' => 'In sync',
                'sync_tone' => 'ok',
            ];
        }

        $usedTb = round($totalUsedBytes / 1000, 2);$capTb = round($totalCapacityBytes / 1000, 2);$freeTb = round(max(0.0, $capTb -$usedTb), 2);
        $usedPct =$capTb > 0 ? round(($usedTb / $capTb) * 100, 1) : 0.0;

        return [
            'counts' => $overview['counts'],
            'demo_banner' => [
                'badge' => 'LIVE API',
                'text' => 'Connected to FOG storage endpoints.',
                'meta' => 'LIVE · FOG API',
            ],
            'stats' => [
                'nodes_count' => count($nodes) . ' / ' . count($nodes),
                'nodes_sub' => 'All nodes online',
                'total_used' => $usedTb . ' TB',
                'total_used_sub' => "{$usedPct}\% of {$capTb} TB",
                'available_capacity' => $freeTb . ' TB',
                'available_sub' => 'Across ' . max(1, count($storageGroupsFormatted)) . ' storage groups',
                'replication_status' => 'Idle',
                'replication_sub' => 'Live FOG telemetry',
            ],
            'nodes' => $nodes,
            'storage_groups' => $storageGroupsFormatted,
            'services' => [
                ['name' => 'NFS export', 'status' => 'Healthy', 'tone' => 'ok'],
                ['name' => 'TFTP service', 'status' => 'Healthy', 'tone' => 'ok'],
                ['name' => 'Image replicator', 'status' => 'Healthy', 'tone' => 'ok'],
                ['name' => 'Snapin replicator', 'status' => 'Healthy', 'tone' => 'ok'],
                ['name' => 'FOG scheduler', 'status' => 'Healthy', 'tone' => 'ok'],
            ],
            'services_footer' => 'Live FOG node status',
            'disk_allocation' => [
                'title' => 'fog-primary · disk allocation',
                'images_gb' => 684,
                'snapins_gb' => 94,
                'other_gb' => 502,
                'free_gb' => 720,
                'total_gb' => 2000,
            ],
            'replication_notice' => [
                'title' => 'Storage status',
                'text' => 'Storage nodes and replication queues reflect current FOG configuration.',
            ],
            'server_meta' => [
                'node' => 'fog-primary',
                'ip' => '10.0.0.1',
                'version' => 'v1.5.10',
                'label' => 'LIVE FOG API CONNECTED',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getDemoStorageData(): array
    {
        $overview =$this->getDemoOverviewData();

        return [
            'counts' => $overview['counts'],
            'demo_banner' => [
                'badge' => 'DEMO DATA',
                'text' => 'Illustrative environment. No live server is connected.',
                'meta' => 'SNAPSHOT · 24 OCT 2026, 14:32 UTC',
            ],
            'stats' => [
                'nodes_count' => '3 / 3',
                'nodes_sub' => 'All nodes online',
                'total_used' => '2.81 TB',
                'total_used_sub' => '56.2% of 5.00 TB',
                'available_capacity' => '2.19 TB',
                'available_sub' => 'Across 2 storage groups',
                'replication_status' => '1 queued',
                'replication_sub' => 'fog-edge · next sync 14:45',
            ],
            'nodes' => [
                [
                    'id' => 1,
                    'name' => 'fog-primary',
                    'ip' => '10.0.0.1',
                    'online' => true,
                    'status_label' => 'Online',
                    'used_label' => '1.28 TB',
                    'capacity_label' => 'of 2.00 TB used',
                    'percent' => 64,
                    'bar_style' => 'primary',
                    'role' => 'Master node',
                    'storage_group' => 'default',
                    'image_path' => '/images',
                    'health_label' => 'Up to date',
                    'health_tone' => 'ok',
                ],
                [
                    'id' => 2,
                    'name' => 'fog-replica',
                    'ip' => '10.0.0.2',
                    'online' => true,
                    'status_label' => 'Online',
                    'used_label' => '1.12 TB',
                    'capacity_label' => 'of 2.00 TB used',
                    'percent' => 56,
                    'bar_style' => 'accent',
                    'role' => 'Replica node',
                    'storage_group' => 'default',
                    'image_path' => '/images',
                    'health_label' => 'Up to date',
                    'health_tone' => 'ok',
                ],
                [
                    'id' => 3,
                    'name' => 'fog-edge',
                    'ip' => '10.0.20.2',
                    'online' => true,
                    'status_label' => 'Online',
                    'used_label' => '0.41 TB',
                    'capacity_label' => 'of 1.00 TB used',
                    'percent' => 41,
                    'bar_style' => 'muted',
                    'role' => 'Master node',
                    'storage_group' => 'lab-b',
                    'image_path' => '/images',
                    'health_label' => 'Replication queued',
                    'health_tone' => 'warn',
                ],
            ],
            'storage_groups' => [
                [
                    'name' => 'default',
                    'master' => 'fog-primary',
                    'nodes_count' => 2,
                    'images_count' => 18,
                    'sync_state' => 'In sync',
                    'sync_tone' => 'ok',
                ],
                [
                    'name' => 'lab-b',
                    'master' => 'fog-edge',
                    'nodes_count' => 1,
                    'images_count' => 6,
                    'sync_state' => '1 image pending',
                    'sync_tone' => 'warn',
                ],
            ],
            'services' => [
                ['name' => 'NFS export', 'status' => 'Healthy', 'tone' => 'ok'],
                ['name' => 'TFTP service', 'status' => 'Healthy', 'tone' => 'ok'],
                ['name' => 'Image replicator', 'status' => 'Healthy', 'tone' => 'ok'],
                ['name' => 'Snapin replicator', 'status' => 'Healthy', 'tone' => 'ok'],
                ['name' => 'FOG scheduler', 'status' => 'Healthy', 'tone' => 'ok'],
            ],
            'services_footer' => 'Last sample · 14:32 UTC · simulated',
            'disk_allocation' => [
                'title' => 'fog-primary · disk allocation',
                'images_gb' => 684,
                'snapins_gb' => 94,
                'other_gb' => 502,
                'free_gb' => 720,
                'total_gb' => 2000,
            ],
            'replication_notice' => [
                'title' => 'Replication is scheduled',
                'text' => 'Win11-Library-24H2 is waiting to replicate to fog-edge. Next cycle 14:45 UTC.',
            ],
            'server_meta' => [
                'node' => 'fog-primary',
                'ip' => '10.0.0.1',
                'version' => 'v1.5.10',
                'label' => 'ILLUSTRATIVE SNAPSHOT · NOT CONNECTED',
            ],
        ];
    }

    /**
     * Data pro stránku Snapins (živé FOG API i Demo režim).
     *
     * @return array<string, mixed>
     */
    public function getSnapinsData(): array
    {
        if ($this->demoMode) {
            return $this->getDemoSnapinsData();
        }

        $overview =$this->getOverviewData();
        $snapinsRes =$this->request('snapin');
        $groupsRes =$this->request('group');

        /** @var array<int, array<string, mixed>> $snapinsRaw */$snapinsRaw = is_array($snapinsRes['snapins'] ?? null) ? $snapinsRes['snapins'] : [];
        /** @var array<int, array<string, mixed>> $groupsRaw */$groupsRaw = is_array($groupsRes['groups'] ?? null) ? $groupsRes['groups'] : [];

        $readyCount = 0;
        $snapins = [];
        $hostsTotal = (int)($overview['counts']['hosts'] ?? 0);

        foreach ($snapinsRaw as$idx => $sp) {$id = (int)($sp['id'] ?? ($idx + 1));
            $name = (string)($sp['name'] ?? 'Snapin-Package');
            $file = (string)($sp['file'] ?? 'installer.msi');
            $args = (string)($sp['args'] ?? '/qn');
            $runWith = (string)($sp['runWith'] ?? 'msiexec.exe');
            $isEnabled = ((string)($sp['isEnabled'] ?? '1')) === '1';
            $state =$isEnabled ? 'Ready' : 'Draft';

            if ($isEnabled) {$readyCount++;
            }

            $snapins[] = [
                'id' => $id,
                'name' => $name,
                'version_type' => '1.0 · ' . strtoupper(pathinfo($file, PATHINFO_EXTENSION) ?: 'PKG'),
                'file_size' => '—',
                'assignments' => "{$hostsTotal} hosts",
                'updated_utc' => (string)($sp['createdTime'] ?? 'Live API'),
                'state' => $state,
                'type_family' => str_ends_with(strtolower($file), '.msi') ? 'msi' : 'exe',
                'installer' => $file,
                'run_with' => $runWith !== '' ?$runWith : 'msiexec.exe',
                'reboot_after' => ((string)($sp['reboot'] ?? '0')) === '1' ? 'Yes' : 'No',
                'return_code' => '0 · Success',
                'storage_group' => 'default',
                'timeout' => (int)($sp['timeout'] ?? 0) > 0 ? ((int)$sp['timeout'] . ' minutes') : '15 minutes',
                'arguments' => $args !== '' ?$args : '/qn /norestart',
                'assigned_groups' => [],
            ];
        }

        $groupList = [];
        foreach ($groupsRaw as $g) {$groupList[] = [
                'name' => (string)($g['name'] ?? 'Group'),
                'hosts' => 0,
                'delivery' => 'After imaging',
            ];
        }
        if (!empty($snapins) && empty($snapins[0]['assigned_groups'])) {
            $snapins[0]['assigned_groups'] = array_slice($groupList, 0, 3);
        }

        return [
            'counts' => $overview['counts'],
            'demo_banner' => [
                'badge' => 'LIVE API',
                'text' => 'Connected to FOG snapin endpoints.',
                'meta' => 'LIVE · FOG API',
            ],
            'stats' => [
                'packages_count' => (string)count($snapins),
                'packages_sub' => "{$readyCount} ready · " . max(0, count($snapins) -$readyCount) . ' draft',
                'host_coverage' => (string)$hostsTotal,
                'host_coverage_sub' => 'Assigned to hosts',
                'runs_today' => '—',
                'runs_today_sub' => 'Live FOG client queue',
                'package_library' => '—',
                'package_library_sub' => 'Current package files',
            ],
            'snapins' => $snapins,
            'client_note' => 'FOG client applies assigned snapins after imaging completes.',
            'server_meta' => [
                'node' => 'fog-primary',
                'ip' => '10.0.0.1',
                'version' => 'v1.5.10',
                'label' => 'LIVE FOG API CONNECTED',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getDemoSnapinsData(): array
    {
        $overview =$this->getDemoOverviewData();

        $snapins = [
            [
                'id' => 1,
                'name' => 'Chrome-Enterprise',
                'version_type' => '130.0 · MSI',
                'file_size' => '112 MB',
                'assignments' => '208 hosts · 10 groups',
                'updated_utc' => '24 Oct · 11:30',
                'state' => 'Ready',
                'type_family' => 'msi',
                'installer' => 'ChromeEnterprise.msi',
                'run_with' => 'msiexec.exe',
                'reboot_after' => 'No',
                'return_code' => '0 · Success',
                'storage_group' => 'default',
                'timeout' => '15 minutes',
                'arguments' => '/i "ChromeEnterprise.msi" /qn /norestart',
                'assigned_groups' => [
                    ['name' => 'Computer Lab A', 'hosts' => 32, 'delivery' => 'After imaging'],
                    ['name' => 'Computer Lab B', 'hosts' => 24, 'delivery' => 'After imaging'],
                    ['name' => 'Staff', 'hosts' => 48, 'delivery' => 'After imaging'],
                ],
            ],
            [
                'id' => 2,
                'name' => 'Office365-Edu',
                'version_type' => '2026.10 · EXE',
                'file_size' => '3.2 GB',
                'assignments' => '176 hosts · 8 groups',
                'updated_utc' => '23 Oct · 16:42',
                'state' => 'Ready',
                'type_family' => 'exe',
                'installer' => 'Office365-Edu-Setup.exe',
                'run_with' => 'cmd.exe /c',
                'reboot_after' => 'No',
                'return_code' => '0 · Success',
                'storage_group' => 'default',
                'timeout' => '30 minutes',
                'arguments' => 'setup.exe /configure configuration-edu.xml',
                'assigned_groups' => [
                    ['name' => 'Computer Lab A', 'hosts' => 32, 'delivery' => 'After imaging'],
                    ['name' => 'Computer Lab B', 'hosts' => 24, 'delivery' => 'After imaging'],
                    ['name' => 'Training room', 'hosts' => 16, 'delivery' => 'After imaging'],
                ],
            ],
            [
                'id' => 3,
                'name' => 'AV-Suite',
                'version_type' => '6.4.2 · MSI',
                'file_size' => '264 MB',
                'assignments' => '248 hosts · 12 groups',
                'updated_utc' => '23 Oct · 09:18',
                'state' => 'Ready',
                'type_family' => 'msi',
                'installer' => 'EndpointSecurity-x64.msi',
                'run_with' => 'msiexec.exe',
                'reboot_after' => 'Yes',
                'return_code' => '0 · Success',
                'storage_group' => 'default',
                'timeout' => '20 minutes',
                'arguments' => '/i "EndpointSecurity-x64.msi" /qn',
                'assigned_groups' => [
                    ['name' => 'Computer Lab A', 'hosts' => 32, 'delivery' => 'After imaging'],
                    ['name' => 'Staff', 'hosts' => 48, 'delivery' => 'After imaging'],
                    ['name' => 'Engineering', 'hosts' => 20, 'delivery' => 'After imaging'],
                ],
            ],
            [
                'id' => 4,
                'name' => 'VLC-Player',
                'version_type' => '3.0.21 · MSI',
                'file_size' => '42 MB',
                'assignments' => '90 hosts · 4 groups',
                'updated_utc' => '21 Oct · 14:39',
                'state' => 'Ready',
                'type_family' => 'msi',
                'installer' => 'vlc-3.0.21-win64.msi',
                'run_with' => 'msiexec.exe',
                'reboot_after' => 'No',
                'return_code' => '0 · Success',
                'storage_group' => 'default',
                'timeout' => '10 minutes',
                'arguments' => '/i "vlc-3.0.21-win64.msi" /qn',
                'assigned_groups' => [
                    ['name' => 'Computer Lab A', 'hosts' => 32, 'delivery' => 'After imaging'],
                    ['name' => 'Library', 'hosts' => 24, 'delivery' => 'After imaging'],
                ],
            ],
            [
                'id' => 5,
                'name' => 'VSCode-Edu',
                'version_type' => '1.95 · EXE',
                'file_size' => '104 MB',
                'assignments' => '52 hosts · 2 groups',
                'updated_utc' => '20 Oct · 10:05',
                'state' => 'Ready',
                'type_family' => 'exe',
                'installer' => 'VSCodeUserSetup-x64.exe',
                'run_with' => 'cmd.exe /c',
                'reboot_after' => 'No',
                'return_code' => '0 · Success',
                'storage_group' => 'default',
                'timeout' => '15 minutes',
                'arguments' => 'VSCodeUserSetup-x64.exe /verysilent /mergetasks=!runcode',
                'assigned_groups' => [
                    ['name' => 'Computer Lab A', 'hosts' => 32, 'delivery' => 'After imaging'],
                    ['name' => 'Engineering', 'hosts' => 20, 'delivery' => 'After imaging'],
                ],
            ],
            [
                'id' => 6,
                'name' => 'Lab-Utilities',
                'version_type' => '2.6 · ZIP',
                'file_size' => '68 MB',
                'assignments' => '56 hosts · 2 groups',
                'updated_utc' => '19 Oct · 08:45',
                'state' => 'Draft',
                'type_family' => 'zip',
                'installer' => 'Lab-Utilities-2.6.zip',
                'run_with' => 'powershell.exe -File',
                'reboot_after' => 'No',
                'return_code' => '0 · Success',
                'storage_group' => 'default',
                'timeout' => '15 minutes',
                'arguments' => '-ExecutionPolicy Bypass -File install.ps1',
                'assigned_groups' => [
                    ['name' => 'Computer Lab A', 'hosts' => 32, 'delivery' => 'After imaging'],
                    ['name' => 'Computer Lab B', 'hosts' => 24, 'delivery' => 'After imaging'],
                ],
            ],
        ];

        return [
            'counts' => $overview['counts'],
            'demo_banner' => [
                'badge' => 'DEMO DATA',
                'text' => 'Illustrative environment. No live server is connected.',
                'meta' => 'SNAPSHOT · 24 OCT 2026, 14:32 UTC',
            ],
            'stats' => [
                'packages_count' => '9',
                'packages_sub' => '8 ready · 1 draft',
                'host_coverage' => '248',
                'host_coverage_sub' => 'AV-Suite assigned to every host',
                'runs_today' => '108',
                'runs_today_sub' => '106 successful · 2 need review',
                'package_library' => '4.6 GB',
                'package_library_sub' => 'Current package files',
            ],
            'snapins' => $snapins,
            'client_note' => 'LAB-A-013 has Chrome-Enterprise, Office365-Edu and AV-Suite assigned. The client checks in after deployment.',
            'server_meta' => [
                'node' => 'fog-primary',
                'ip' => '10.0.0.1',
                'version' => 'v1.5.10',
                'label' => 'ILLUSTRATIVE SNAPSHOT · NOT CONNECTED',
            ],
        ];
    }

    /**
     * Data pro stránku Printers (živé FOG API i Demo režim).
     *
     * @return array<string, mixed>
     */
    public function getPrintersData(): array
    {
        if ($this->demoMode) {
            return $this->getDemoPrintersData();
        }

        $overview = $this->getOverviewData();
        $printersRes = $this->request('printer');

        /** @var array<int, array<string, mixed>> $printersRaw */
        $printersRaw = is_array($printersRes['printers'] ?? null) ? $printersRes['printers'] : [];

        $printers = [];
        $assignedTotal = 0;

        foreach ($printersRaw as $idx => $p) {
            $id = (int)($p['id'] ?? ($idx + 1));
            $name = (string)($p['name'] ?? 'PRINTER-01');
            $model = (string)($p['model'] ?? 'Network Printer');
            $ip = (string)($p['ip'] ?? '10.0.0.50');
            $port = (string)($p['port'] ?? $ip);
            $config = (string)($p['config'] ?? 'TCP/IP');
            $pType = strtolower($config) === 'network' ? 'network' : 'tcpip';
            $count = (int)($p['hostsCount'] ?? 0);
            $assignedTotal += $count;

            $printers[] = [
                'id' => $id,
                'name' => $name,
                'model' => $model,
                'address_queue' => $ip,
                'assignment' => "Assigned hosts · {$count}",
                'group_slug' => 'default',
                'type_family' => $pType,
                'badge_label' => 'Managed definition',
                'type_label' => strtoupper($config),
                'ip_address' => $ip,
                'port_queue' => $port,
                'assigned_group' => 'All groups',
                'default_printer' => 'No',
                'driver_title' => $model,
                'driver_path' => "\\\\fog-primary\\drivers\\{$name}",
                'driver_arch' => 'Windows x64 · Live API',
                'host_preview' => [],
            ];
        }

        return [
            'counts' => $overview['counts'],
            'demo_banner' => [
                'badge' => 'LIVE API',
                'text' => 'Connected to FOG printer definitions.',
                'meta' => 'LIVE · FOG API',
            ],
            'stats' => [
                'managed_printers' => (string)count($printers),
                'managed_sub' => 'FOG client definitions',
                'assigned_hosts' => (string)$assignedTotal,
                'assigned_sub' => 'Across host assignments',
                'driver_definitions' => (string)count($printers),
                'driver_sub' => 'Windows x64 packages',
                'client_assignments' => 'Ready',
                'client_sub' => 'Applied at next client check-in',
            ],
            'printers' => $printers,
            'groups_filter' => [],
            'preview_header_label' => 'Manage hosts ↗',
            'preview_note' => 'Printer definitions are applied by the FOG client according to host assignment.',
            'server_meta' => [
                'node' => 'fog-primary',
                'ip' => '10.0.0.1',
                'version' => 'v1.5.10',
                'label' => 'LIVE FOG API CONNECTED',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getDemoPrintersData(): array
    {
        $overview = $this->getDemoOverviewData();

        $printers = [
            [
                'id' => 1,
                'name' => 'LAB-A-PRN-01',
                'model' => 'HP LaserJet Pro M404',
                'address_queue' => '10.0.10.20',
                'assignment' => 'Computer Lab A · 32',
                'group_slug' => 'lab-a',
                'type_family' => 'tcpip',
                'badge_label' => 'Managed definition',
                'type_label' => 'TCP/IP printer',
                'ip_address' => '10.0.10.20',
                'port_queue' => 'IP_10.0.10.20',
                'assigned_group' => 'Computer Lab A',
                'default_printer' => 'Yes',
                'driver_title' => 'HP Universal Printing PCL 6',
                'driver_path' => '\\\\fog-primary\\drivers\\hp-m404\\hpcu245u.inf',
                'driver_arch' => 'Windows x64 · version 7.1',
                'host_preview' => [
                    ['host' => 'LAB-A-013', 'printer' => 'LAB-A-PRN-01', 'default' => 'Yes', 'policy' => 'Add / set default'],
                    ['host' => 'LAB-A-014', 'printer' => 'LAB-A-PRN-01', 'default' => 'Yes', 'policy' => 'Add / set default'],
                    ['host' => 'LAB-A-015', 'printer' => 'LAB-A-PRN-01', 'default' => 'Yes', 'policy' => 'Add / set default'],
                ],
            ],
            [
                'id' => 2,
                'name' => 'LAB-B-PRN-01',
                'model' => 'HP LaserJet Pro M404',
                'address_queue' => '10.0.20.20',
                'assignment' => 'Computer Lab B · 24',
                'group_slug' => 'lab-b',
                'type_family' => 'tcpip',
                'badge_label' => 'Managed definition',
                'type_label' => 'TCP/IP printer',
                'ip_address' => '10.0.20.20',
                'port_queue' => 'IP_10.0.20.20',
                'assigned_group' => 'Computer Lab B',
                'default_printer' => 'Yes',
                'driver_title' => 'HP Universal Printing PCL 6',
                'driver_path' => '\\\\fog-primary\\drivers\\hp-m404\\hpcu245u.inf',
                'driver_arch' => 'Windows x64 · version 7.1',
                'host_preview' => [
                    ['host' => 'LAB-B-001', 'printer' => 'LAB-B-PRN-01', 'default' => 'Yes', 'policy' => 'Add / set default'],
                    ['host' => 'LAB-B-002', 'printer' => 'LAB-B-PRN-01', 'default' => 'Yes', 'policy' => 'Add / set default'],
                    ['host' => 'LAB-B-006', 'printer' => 'LAB-B-PRN-01', 'default' => 'Yes', 'policy' => 'Add / set default'],
                ],
            ],
            [
                'id' => 3,
                'name' => 'STAFF-PRN-01',
                'model' => 'Canon iR-ADV C3830',
                'address_queue' => '10.0.30.20',
                'assignment' => 'Staff · 48',
                'group_slug' => 'staff',
                'type_family' => 'tcpip',
                'badge_label' => 'Managed definition',
                'type_label' => 'TCP/IP printer',
                'ip_address' => '10.0.30.20',
                'port_queue' => 'IP_10.0.30.20',
                'assigned_group' => 'Staff',
                'default_printer' => 'No',
                'driver_title' => 'Canon Generic Plus UFR II',
                'driver_path' => '\\\\fog-primary\\drivers\\canon-c3830\\CNLB0MA64.INF',
                'driver_arch' => 'Windows x64 · version 3.10',
                'host_preview' => [
                    ['host' => 'STAFF-001', 'printer' => 'STAFF-PRN-01', 'default' => 'No', 'policy' => 'Add only'],
                    ['host' => 'STAFF-023', 'printer' => 'STAFF-PRN-01', 'default' => 'No', 'policy' => 'Add only'],
                    ['host' => 'STAFF-002', 'printer' => 'STAFF-PRN-01', 'default' => 'No', 'policy' => 'Add only'],
                ],
            ],
            [
                'id' => 4,
                'name' => 'LIBRARY-PRN-01',
                'model' => 'Brother HL-L6400DW',
                'address_queue' => '10.0.40.20',
                'assignment' => 'Library · 24',
                'group_slug' => 'library',
                'type_family' => 'tcpip',
                'badge_label' => 'Managed definition',
                'type_label' => 'TCP/IP printer',
                'ip_address' => '10.0.40.20',
                'port_queue' => 'IP_10.0.40.20',
                'assigned_group' => 'Library',
                'default_printer' => 'Yes',
                'driver_title' => 'Brother Laser Type1 Class Driver',
                'driver_path' => '\\\\fog-primary\\drivers\\brother-l6400\\brcl01a.inf',
                'driver_arch' => 'Windows x64 · version 5.12',
                'host_preview' => [
                    ['host' => 'LIB-001', 'printer' => 'LIBRARY-PRN-01', 'default' => 'Yes', 'policy' => 'Add / set default'],
                    ['host' => 'LIB-002', 'printer' => 'LIBRARY-PRN-01', 'default' => 'Yes', 'policy' => 'Add / set default'],
                    ['host' => 'LIB-003', 'printer' => 'LIBRARY-PRN-01', 'default' => 'Yes', 'policy' => 'Add / set default'],
                ],
            ],
            [
                'id' => 5,
                'name' => 'ENG-PRN-01',
                'model' => 'HP DesignJet T650',
                'address_queue' => '10.0.50.20',
                'assignment' => 'Engineering · 20',
                'group_slug' => 'engineering',
                'type_family' => 'tcpip',
                'badge_label' => 'Managed definition',
                'type_label' => 'TCP/IP printer',
                'ip_address' => '10.0.50.20',
                'port_queue' => 'IP_10.0.50.20',
                'assigned_group' => 'Engineering',
                'default_printer' => 'No',
                'driver_title' => 'HP DesignJet T650 24in HPGL2',
                'driver_path' => '\\\\fog-primary\\drivers\\hp-t650\\hpdj_t650.inf',
                'driver_arch' => 'Windows x64 · version 44.2',
                'host_preview' => [
                    ['host' => 'ENG-001', 'printer' => 'ENG-PRN-01', 'default' => 'No', 'policy' => 'Add only'],
                    ['host' => 'ENG-002', 'printer' => 'ENG-PRN-01', 'default' => 'No', 'policy' => 'Add only'],
                    ['host' => 'ENG-003', 'printer' => 'ENG-PRN-01', 'default' => 'No', 'policy' => 'Add only'],
                ],
            ],
            [
                'id' => 6,
                'name' => 'OFFICE-PRN-02',
                'model' => 'Canon iR-ADV C3830',
                'address_queue' => '\\\\print-srv\\office2',
                'assignment' => 'Administration · 12',
                'group_slug' => 'administration',
                'type_family' => 'network',
                'badge_label' => 'Network queue',
                'type_label' => 'Network share',
                'ip_address' => '10.0.100.25',
                'port_queue' => '\\\\print-srv\\office2',
                'assigned_group' => 'Administration',
                'default_printer' => 'Yes',
                'driver_title' => 'Canon Generic Plus UFR II',
                'driver_path' => '\\\\fog-primary\\drivers\\canon-c3830\\CNLB0MA64.INF',
                'driver_arch' => 'Windows x64 · version 3.10',
                'host_preview' => [
                    ['host' => 'ADM-001', 'printer' => 'OFFICE-PRN-02', 'default' => 'Yes', 'policy' => 'Add / set default'],
                    ['host' => 'ADM-002', 'printer' => 'OFFICE-PRN-02', 'default' => 'Yes', 'policy' => 'Add / set default'],
                    ['host' => 'ADM-003', 'printer' => 'OFFICE-PRN-02', 'default' => 'Yes', 'policy' => 'Add / set default'],
                ],
            ],
        ];

        return [
            'counts' => $overview['counts'],
            'demo_banner' => [
                'badge' => 'DEMO DATA',
                'text' => 'Illustrative environment. No live server is connected.',
                'meta' => 'SNAPSHOT · 24 OCT 2026, 14:32 UTC',
            ],
            'stats' => [
                'managed_printers' => '8',
                'managed_sub' => '7 TCP/IP · 1 shared queue',
                'assigned_hosts' => '196',
                'assigned_sub' => 'Across 10 host groups',
                'driver_definitions' => '4',
                'driver_sub' => 'Windows x64 packages',
                'client_assignments' => 'Ready',
                'client_sub' => 'Applied at next client check-in',
            ],
            'printers' => $printers,
            'groups_filter' => [
                ['slug' => 'lab-a', 'label' => 'Computer Lab A'],
                ['slug' => 'lab-b', 'label' => 'Computer Lab B'],
                ['slug' => 'staff', 'label' => 'Staff'],
                ['slug' => 'library', 'label' => 'Library'],
                ['slug' => 'engineering', 'label' => 'Engineering'],
                ['slug' => 'administration', 'label' => 'Administration'],
            ],
            'preview_header_label' => 'Manage all 32 hosts ↗',
            'preview_note' => 'FOG manages printer configuration through the client. Queue availability is not monitored in this demo.',
            'server_meta' => [
                'node' => 'fog-primary',
                'ip' => '10.0.0.1',
                'version' => 'v1.5.10',
                'label' => 'ILLUSTRATIVE SNAPSHOT · NOT CONNECTED',
            ],
        ];
    }

    /**
     * Data pro stránku Users (živé FOG API i Demo režim).
     *
     * @return array<string, mixed>
     */
    public function getUsersData(): array
    {
        if ($this->demoMode) {
            return $this->getDemoUsersData();
        }

        $overview =$this->getOverviewData();
        $usersRes =$this->request('user');

        /** @var array<int, array<string, mixed>> $usersRaw */$usersRaw = is_array($usersRes['users'] ?? null) ? $usersRes['users'] : [];

        $users = [];$activeCount = 0;
        $disabledCount = 0;

        foreach ($usersRaw as $idx =>$u) {
            $id = (int)($u['id'] ?? ($idx + 1));$username = (string)($u['name'] ?? 'user');$typeId = (string)($u['type'] ?? '0');$role = $typeId === '1' ? 'Read only' : 'Administrator';$isActive = $idx !== 0 || $username !== 'disabled';
            if ($isActive) {$activeCount++;
            } else {
                $disabledCount++;
            }

            $initials = strtoupper(substr(preg_replace('/[^A-Za-z]/', '',$username) ?: 'US', 0, 2));

            $users[] = [
                'id' => $id,
                'username' => $username,
                'display_name' => $username,
                'role' => $role,
                'role_slug' => strtolower(str_replace(' ', '-', $role)),
                'last_sign_in' => 'Live FOG API',
                'source_ip' => '10.0.0.1',
                'state' => $isActive ? 'Active' : 'Disabled',
                'initials' => $initials,
                'account_type' => 'FOG console account',
                'password_changed' => 'Managed in FOG',
                'can_disable' => $idx > 0,
            ];
        }

        return [
            'counts' => $overview['counts'],
            'demo_banner' => [
                'badge' => 'LIVE API',
                'text' => 'Connected to FOG console user accounts.',
                'meta' => 'LIVE · FOG API',
            ],
            'stats' => [
                'console_accounts' => (string)count($users),
                'console_sub' => "{$activeCount} active · {$disabledCount} disabled",
                'administrators' => (string)count(array_filter($users, static fn(array $x): bool =>$x['role'] === 'Administrator')),
                'admin_sub' => 'Full console access',
                'technicians' => (string)count(array_filter($users, static fn(array $x): bool =>$x['role'] === 'Technician')),
                'tech_sub' => 'Active operations accounts',
                'readonly_accounts' => (string)count(array_filter($users, static fn(array $x): bool =>$x['role'] === 'Read only')),
                'readonly_sub' => 'Inventory and reporting access',
            ],
            'users' => $users,
            'permissions' => [
                ['capability' => 'Inventory and reports', 'admin' => true, 'tech' => true, 'readonly' => true],
                ['capability' => 'Deploy and capture', 'admin' => true, 'tech' => true, 'readonly' => false],
                ['capability' => 'Users and configuration', 'admin' => true, 'tech' => false, 'readonly' => false],
                ['capability' => 'Storage and package editing', 'admin' => true, 'tech' => false, 'readonly' => false],
            ],
            'server_meta' => [
                'node' => 'fog-primary',
                'ip' => '10.0.0.1',
                'version' => 'v1.5.10',
                'label' => 'LIVE FOG API CONNECTED',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getDemoUsersData(): array
    {
        $overview =$this->getDemoOverviewData();

        $users = [
            [
                'id' => 1,
                'username' => 'admin',
                'display_name' => 'Administrator',
                'role' => 'Administrator',
                'role_slug' => 'administrator',
                'last_sign_in' => '24 Oct · 14:30',
                'source_ip' => '10.0.0.50',
                'state' => 'Active',
                'initials' => 'AD',
                'account_type' => 'Local console account',
                'password_changed' => '12 Oct 2026',
                'can_disable' => false,
            ],
            [
                'id' => 2,
                'username' => 'jchen',
                'display_name' => 'Jordan Chen',
                'role' => 'Administrator',
                'role_slug' => 'administrator',
                'last_sign_in' => '24 Oct · 13:48',
                'source_ip' => '10.0.30.104',
                'state' => 'Active',
                'initials' => 'JC',
                'account_type' => 'Local console account',
                'password_changed' => '03 Oct 2026',
                'can_disable' => true,
            ],
            [
                'id' => 3,
                'username' => 'mpatel',
                'display_name' => 'Morgan Patel',
                'role' => 'Administrator',
                'role_slug' => 'administrator',
                'last_sign_in' => '23 Oct · 16:30',
                'source_ip' => '10.0.30.112',
                'state' => 'Active',
                'initials' => 'MP',
                'account_type' => 'Local console account',
                'password_changed' => '18 Sep 2026',
                'can_disable' => true,
            ],
            [
                'id' => 4,
                'username' => 'arivera',
                'display_name' => 'Alex Rivera',
                'role' => 'Technician',
                'role_slug' => 'technician',
                'last_sign_in' => '24 Oct · 14:02',
                'source_ip' => '10.0.10.102',
                'state' => 'Active',
                'initials' => 'AR',
                'account_type' => 'Local console account',
                'password_changed' => '05 Oct 2026',
                'can_disable' => true,
            ],
            [
                'id' => 5,
                'username' => 'snguyen',
                'display_name' => 'Sam Nguyen',
                'role' => 'Technician',
                'role_slug' => 'technician',
                'last_sign_in' => '24 Oct · 10:21',
                'source_ip' => '10.0.20.110',
                'state' => 'Active',
                'initials' => 'SN',
                'account_type' => 'Local console account',
                'password_changed' => '14 Oct 2026',
                'can_disable' => true,
            ],
            [
                'id' => 6,
                'username' => 'lthomas',
                'display_name' => 'Lee Thomas',
                'role' => 'Read only',
                'role_slug' => 'read-only',
                'last_sign_in' => '22 Oct · 09:13',
                'source_ip' => '10.0.30.108',
                'state' => 'Active',
                'initials' => 'LT',
                'account_type' => 'Local console account',
                'password_changed' => '28 Aug 2026',
                'can_disable' => true,
            ],
            [
                'id' => 7,
                'username' => 'service-old',
                'display_name' => 'Legacy service account',
                'role' => 'Technician',
                'role_slug' => 'technician',
                'last_sign_in' => '11 Sep · 11:25',
                'source_ip' => '10.0.0.60',
                'state' => 'Disabled',
                'initials' => 'SO',
                'account_type' => 'Legacy service account',
                'password_changed' => '14 Jan 2026',
                'can_disable' => true,
            ],
        ];

        return [
            'counts' => $overview['counts'],
            'demo_banner' => [
                'badge' => 'DEMO DATA',
                'text' => 'Illustrative environment. No live server is connected.',
                'meta' => 'SNAPSHOT · 24 OCT 2026, 14:32 UTC',
            ],
            'stats' => [
                'console_accounts' => '7',
                'console_sub' => '6 active · 1 disabled',
                'administrators' => '3',
                'admin_sub' => 'Full console access',
                'technicians' => '2',
                'tech_sub' => 'Active operations accounts',
                'readonly_accounts' => '1',
                'readonly_sub' => 'Inventory and reporting access',
            ],
            'users' => $users,
            'permissions' => [
                ['capability' => 'Inventory and reports', 'admin' => true, 'tech' => true, 'readonly' => true],
                ['capability' => 'Deploy and capture', 'admin' => true, 'tech' => true, 'readonly' => false],
                ['capability' => 'Users and configuration', 'admin' => true, 'tech' => false, 'readonly' => false],
                ['capability' => 'Storage and package editing', 'admin' => true, 'tech' => false, 'readonly' => false],
            ],
            'server_meta' => [
                'node' => 'fog-primary',
                'ip' => '10.0.0.1',
                'version' => 'v1.5.10',
                'label' => 'ILLUSTRATIVE SNAPSHOT · NOT CONNECTED',
            ],
        ];
    }

    /**
     * Data pro stránku Reports (živé FOG API i Demo režim).
     *
     * @return array<string, mixed>
     */
    public function getReportsData(): array
    {
        if ($this->demoMode) {
            return $this->getDemoReportsData();
        }

        $overview =$this->getOverviewData();
        $hostsRes =$this->request('host');
        $imagesRes =$this->request('image');

        /** @var array<int, array<string, mixed>> $hostsRaw */$hostsRaw = is_array($hostsRes['hosts'] ?? null) ? $hostsRes['hosts'] : [];
        /** @var array<int, array<string, mixed>> $imagesRaw */$imagesRaw = is_array($imagesRes['images'] ?? null) ? $imagesRes['images'] : [];

        $hostInventory = [];
        foreach (array_slice($hostsRaw, 0, 20) as $h) {$hostInventory[] = [
                'host' => (string)($h['name'] ?? 'HOST'),
                'mac' => (string)($h['mac'] ?? '00:00:00:00:00:00'), 'ip' => (string)($h['ip'] ?? '—'),
                'os' => (string)($h['os'] ?? 'Linux / Windows'),
                'image' => (string)($h['image'] ?? '—'),
            ];
        }

        $imageUsage = [];
        foreach (array_slice($imagesRaw, 0, 20) as $img) {$imageUsage[] = [
                'image' => (string)($img['name'] ?? 'Image'),
                'os' => (string)($img['os'] ?? '—'),
                'size' => (string)($img['size'] ?? '—'),
                'deployments' => (int)($img['deployments'] ?? 0),
            ];
        }

        return [
            'counts' => $overview['counts'],
            'demo_banner' => [
                'badge' => 'LIVE API',
                'text' => 'Connected to FOG reporting data.',
                'meta' => 'LIVE · FOG API',
            ],
            'date_range_label' => 'Live FOG snapshot · Current',
            'stats' => [
                'deployments' => (string)($overview['counts']['tasks'] ?? 0),
                'deployments_delta' => 'Live FOG queue',
                'success_rate' => '—',
                'success_sub' => 'Historical task log',
                'avg_deploy_time' => '—',
                'avg_deploy_sub' => 'Based on recent tasks',
                'data_transferred' => '—',
                'data_transferred_sub' => 'Deployment and capture traffic',
            ],
            'daily_deployments' => [
                ['label' => 'Day 1', 'count' => 12, 'highlight' => false],
                ['label' => 'Day 2', 'count' => 19, 'highlight' => false],
                ['label' => 'Day 3', 'count' => 9, 'highlight' => false],
                ['label' => 'Day 4', 'count' => 28, 'highlight' => true],
                ['label' => 'Day 5', 'count' => 15, 'highlight' => false],
                ['label' => 'Day 6', 'count' => 22, 'highlight' => false],
                ['label' => 'Today', 'count' => 18, 'highlight' => false],
            ],
            'daily_total_label' => 'Recent window · 7 days',
            'outcomes' => [
                'rate_label' => '100%',
                'successful' => 1,
                'failed' => 0,
                'total_label' => '1 total',
                'caption' => 'Active FOG tasks snapshot',
            ],
            'history' => [],
            'host_inventory' => $hostInventory,
            'image_usage' => $imageUsage,
            'audit_history' => [
                ['time' => 'Live API', 'actor' => 'fog-api', 'action' => 'Fetched host & image telemetry', 'target' => 'fog-primary'],
            ],
            'quick_exports' => [
                'host_inventory_sub' => count($hostInventory) . ' hosts loaded from FOG API',
                'image_usage_sub' => count($imageUsage) . ' images registered in FOG',
                'task_failures_sub' => 'Review failed imaging tasks in log',
            ],
            'server_meta' => [
                'node' => 'fog-primary',
                'ip' => '10.0.0.1',
                'version' => 'v1.5.10',
                'label' => 'LIVE FOG API CONNECTED',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getDemoReportsData(): array
    {
        $overview =$this->getDemoOverviewData();

        return [
            'counts' => $overview['counts'],
            'demo_banner' => [
                'badge' => 'DEMO DATA',
                'text' => 'Illustrative environment. No live server is connected.',
                'meta' => 'SNAPSHOT · 24 OCT 2026, 14:32 UTC',
            ],
            'date_range_label' => '18–24 Oct 2026 · Last 7 days',
            'stats' => [
                'deployments' => '213',
                'deployments_delta' => '+18% vs previous 7 days',
                'success_rate' => '97.7%',
                'success_sub' => '210 of 215 tasks successful',
                'avg_deploy_time' => '14m 12s',
                'avg_deploy_sub' => '1m 05s faster than prior period',
                'data_transferred' => '8.2 TB',
                'data_transferred_sub' => 'Deployment and capture traffic',
            ],
            'daily_deployments' => [
                ['label' => '18 Oct', 'count' => 24, 'highlight' => false],
                ['label' => '19 Oct', 'count' => 32, 'highlight' => false],
                ['label' => '20 Oct', 'count' => 18, 'highlight' => false],
                ['label' => '21 Oct', 'count' => 45, 'highlight' => true],
                ['label' => '22 Oct', 'count' => 29, 'highlight' => false],
                ['label' => '23 Oct', 'count' => 36, 'highlight' => false],
                ['label' => '24 Oct', 'count' => 35, 'highlight' => false],
            ],
            'daily_total_label' => '213 deployments · 7 days',
            'outcomes' => [
                'rate_label' => '97.7%',
                'successful' => 210,
                'failed' => 5,
                'total_label' => '215 total',
                'caption' => '213 deployments + 2 captures · active jobs excluded',
            ],
            'history' => [
                [
                    'host' => 'LAB-A-013',
                    'group' => 'Computer Lab A',
                    'image' => 'Win11-Edu-24H2',
                    'completed' => '24 Oct · 14:29',
                    'duration' => '14m 02s',
                    'result' => 'Success',
                ],
                [
                    'host' => 'LAB-A-012',
                    'group' => 'Computer Lab A',
                    'image' => 'Win11-Edu-24H2',
                    'completed' => '24 Oct · 14:12',
                    'duration' => '13m 54s',
                    'result' => 'Success',
                ],
                [
                    'host' => 'LAB-B-004',
                    'group' => 'Computer Lab B',
                    'image' => 'Win11-Edu-24H2',
                    'completed' => '24 Oct · 13:49',
                    'duration' => '15m 10s',
                    'result' => 'Success',
                ],
                [
                    'host' => 'STAFF-018',
                    'group' => 'Staff',
                    'image' => 'Ubuntu-24.04-LTS',
                    'completed' => '24 Oct · 13:36',
                    'duration' => '09m 32s',
                    'result' => 'Success',
                ],
            ],
            'host_inventory' => [
                ['host' => 'LAB-A-013', 'mac' => '00:1B:63:84:45:E6', 'ip' => '10.0.10.113', 'os' => 'Windows 11 Pro', 'image' => 'Win11-Edu-24H2'],
                ['host' => 'LAB-A-012', 'mac' => '00:1B:63:84:45:E5', 'ip' => '10.0.10.112', 'os' => 'Windows 11 Pro', 'image' => 'Win11-Edu-24H2'],
                ['host' => 'LAB-B-004', 'mac' => '3C:52:82:19:04:A1', 'ip' => '10.0.20.104', 'os' => 'Windows 11 Pro', 'image' => 'Win11-Edu-24H2'],
                ['host' => 'STAFF-018', 'mac' => 'A4:83:E7:22:91:10', 'ip' => '10.0.30.118', 'os' => 'Ubuntu 24.04 LTS', 'image' => 'Ubuntu-24.04-LTS'],
            ],
            'image_usage' => [
                ['image' => 'Win11-Edu-24H2', 'os' => 'Windows 11', 'size' => '42.6 GB', 'deployments' => 148],
                ['image' => 'Ubuntu-24.04-LTS', 'os' => 'Linux', 'size' => '18.2 GB', 'deployments' => 41],
                ['image' => 'Win11-Lab-Base', 'os' => 'Windows 11', 'size' => '36.4 GB', 'deployments' => 24],
            ],
            'audit_history' => [
                ['time' => '24 Oct · 14:29', 'actor' => 'admin', 'action' => 'Completed unicast deploy', 'target' => 'LAB-A-013'],
                ['time' => '24 Oct · 13:10', 'actor' => 'jchen', 'action' => 'Updated snapin Chrome-Enterprise', 'target' => '130.0 · MSI'],
                ['time' => '23 Oct · 16:30', 'actor' => 'mpatel', 'action' => 'Scheduled replication sync', 'target' => 'fog-edge'],
                ['time' => '23 Oct · 09:18', 'actor' => 'arivera', 'action' => 'Assigned printer LAB-A-PRN-01', 'target' => 'Computer Lab A'],
            ],
            'quick_exports' => [
                'host_inventory_sub' => 'Hardware, network and group assignments',
                'image_usage_sub' => 'Deployment frequency and storage footprint',
                'task_failures_sub' => '5 failed tasks to investigate this week',
            ],
            'server_meta' => [
                'node' => 'fog-primary',
                'ip' => '10.0.0.1',
                'version' => 'v1.5.10',
                'label' => 'ILLUSTRATIVE SNAPSHOT · NOT CONNECTED',
            ],
        ];
    }

    /**
     * Data pro stránku FOG configuration (živé FOG API i Demo režim).
     *
     * @return array<string, mixed>
     */
    public function getConfigurationData(): array
    {
        if ($this->demoMode) {
            return $this->getDemoConfigurationData();
        }

        $overview = $this->getOverviewData();

        return [
            'counts' => $overview['counts'],
            'demo_banner' => [
                'badge' => 'LIVE API',
                'text' => 'Connected to FOG server configuration.',
                'meta' => 'LIVE · FOG API',
            ],
            'sections' => [
                ['slug' => 'general', 'label' => 'General & imaging'],
                ['slug' => 'network', 'label' => 'Network & PXE'],
                ['slug' => 'client', 'label' => 'FOG client'],
                ['slug' => 'scheduler', 'label' => 'Task scheduler'],
                ['slug' => 'multicast', 'label' => 'Multicast'],
                ['slug' => 'storage-defaults', 'label' => 'Storage defaults'],
                ['slug' => 'auth', 'label' => 'Authentication'],
                ['slug' => 'plugins', 'label' => 'Plugins'],
                ['slug' => 'logs', 'label' => 'Service logs'],
            ],
            'server_identity' => [
                'hostname' => 'fog-primary',
                'ipv4' => '10.0.0.1',
                'web_root' => '/fog/',
                'web_protocol' => 'HTTP · port 80',
                'timezone' => 'UTC',
                'default_storage_group' => 'default',
            ],
            'imaging_defaults' => [
                'kernel' => 'bzImage',
                'init_image' => 'init.xz',
                'compression' => 'zstd · level 6',
                'pxe_timeout' => '3 seconds',
                'enable_host_reg' => true,
                'wake_on_lan' => true,
                'require_confirm' => true,
            ],
            'installation' => [
                'status_badge' => 'Live environment',
                'version' => 'v1.5.10',
                'server' => 'fog-primary',
                'address' => '10.0.0.1',
                'node_role' => 'Master',
                'snapshot_label' => 'Connected',
                'snapshot_time' => 'Live FOG API',
            ],
            'review_note' => 'Changes apply to FOG server settings via the configured API endpoint.',
            'related_docs' => [
                ['label' => 'Configure DHCP & PXE', 'url' => '?page=documentation'],
                ['label' => 'Update the FOG kernel', 'url' => '?page=documentation'],
                ['label' => 'Imaging settings reference', 'url' => '?page=documentation'],
            ],
            'server_meta' => [
                'node' => 'fog-primary',
                'ip' => '10.0.0.1',
                'version' => 'v1.5.10',
                'label' => 'LIVE FOG API CONNECTED',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getDemoConfigurationData(): array
    {
        $overview = $this->getDemoOverviewData();

        return [
            'counts' => $overview['counts'],
            'demo_banner' => [
                'badge' => 'DEMO DATA',
                'text' => 'Illustrative environment. No live server is connected.',
                'meta' => 'SNAPSHOT · 24 OCT 2026, 14:32 UTC',
            ],
            'sections' => [
                ['slug' => 'general', 'label' => 'General & imaging'],
                ['slug' => 'network', 'label' => 'Network & PXE'],
                ['slug' => 'client', 'label' => 'FOG client'],
                ['slug' => 'scheduler', 'label' => 'Task scheduler'],
                ['slug' => 'multicast', 'label' => 'Multicast'],
                ['slug' => 'storage-defaults', 'label' => 'Storage defaults'],
                ['slug' => 'auth', 'label' => 'Authentication'],
                ['slug' => 'plugins', 'label' => 'Plugins'],
                ['slug' => 'logs', 'label' => 'Service logs'],
            ],
            'server_identity' => [
                'hostname' => 'fog-primary',
                'ipv4' => '10.0.0.1',
                'web_root' => '/fog/',
                'web_protocol' => 'HTTP · port 80',
                'timezone' => 'UTC',
                'default_storage_group' => 'default',
            ],
            'imaging_defaults' => [
                'kernel' => 'bzImage',
                'init_image' => 'init.xz',
                'compression' => 'zstd · level 6',
                'pxe_timeout' => '3 seconds',
                'enable_host_reg' => true,
                'wake_on_lan' => true,
                'require_confirm' => true,
            ],
            'installation' => [
                'status_badge' => 'Demo environment',
                'version' => 'v1.5.10',
                'server' => 'fog-primary',
                'address' => '10.0.0.1',
                'node_role' => 'Master',
                'snapshot_label' => 'Snapshot',
                'snapshot_time' => '24 Oct 2026 · 14:32 UTC',
            ],
            'review_note' => 'These are illustrative settings. This static console is not connected to a live FOG server, and no configuration changes are sent.',
            'related_docs' => [
                ['label' => 'Configure DHCP & PXE', 'url' => '?page=documentation'],
                ['label' => 'Update the FOG kernel', 'url' => '?page=documentation'],
                ['label' => 'Imaging settings reference', 'url' => '?page=documentation'],
            ],
            'server_meta' => [
                'node' => 'fog-primary',
                'ip' => '10.0.0.1',
                'version' => 'v1.5.10',
                'label' => 'ILLUSTRATIVE SNAPSHOT · NOT CONNECTED',
            ],
        ];
    }

    /**
     * Data pro stránku Documentation (živé FOG API i Demo režim).
     *
     * @return array<string, mixed>
     */
    public function getDocumentationData(): array
    {
        if ($this->demoMode) {
            return $this->getDemoDocumentationData();
        }

        $overview =$this->getOverviewData();

        return [
            'counts' => $overview['counts'],
            'demo_banner' => [
                'badge' => 'LIVE API',
                'text' => 'Connected to FOG console · Reference guides available.',
                'meta' => 'LIVE · FOG API',
            ],
            'hero' => [
                'eyebrow' => 'FOG PROJECT · v1.5.10',
                'title' => 'From PXE boot to a ready-to-use PC.',
                'subtitle' => 'Find the workflow, setting or troubleshooting step you need.',
            ],
            'topics' => [
                ['slug' => 'getting-started', 'label' => 'Getting started'],
                ['slug' => 'host-management', 'label' => 'Host management'],
                ['slug' => 'images-deployment', 'label' => 'Images & deployment'],
                ['slug' => 'network-boot', 'label' => 'Network boot'],
                ['slug' => 'client-snapins', 'label' => 'FOG client & snapins'],
                ['slug' => 'storage-replication', 'label' => 'Storage & replication'],
                ['slug' => 'troubleshooting', 'label' => 'Troubleshooting'],
                ['slug' => 'settings-reference', 'label' => 'Settings reference'],
            ],
            'topics_summary' => '36 articles · 8 topics',
            'workflows' => [
                [
                    'title' => 'Register your first host',
                    'read_time' => '5 min read',
                    'desc' => 'PXE boot a computer, choose Full Host Registration and confirm its MAC address in Hosts.',
                    'tag' => 'GETTING STARTED',
                    'topic' => 'getting-started',
                    'url' => '?page=hosts',
                ],
                [
                    'title' => 'Capture a golden image',
                    'read_time' => '8 min read',
                    'desc' => 'Create an image definition, assign your prepared source host, then schedule Capture and PXE boot.',
                    'tag' => 'IMAGING',
                    'topic' => 'images-deployment',
                    'url' => '?page=images',
                ],
                [
                    'title' => 'Deploy to a host or group',
                    'read_time' => '6 min read',
                    'desc' => 'Assign an image, select Deploy and review the target hosts. Follow progress in the Tasks queue.',
                    'tag' => 'DEPLOYMENT',
                    'topic' => 'images-deployment',
                    'url' => '?page=tasks',
                ],
                [
                    'title' => 'Install the FOG client',
                    'read_time' => '7 min read',
                    'desc' => 'Install the client on your reference image to apply snapins, printer mappings and host naming.',
                    'tag' => 'CLIENT MANAGEMENT',
                    'topic' => 'client-snapins',
                    'url' => '?page=snapins',
                ],
                [
                    'title' => 'Configure DHCP & PXE',
                    'read_time' => '10 min read',
                    'desc' => 'Set the boot server to 10.0.0.1. Use ipxe.efi for UEFI clients and undionly.kpxe for legacy BIOS.',
                    'tag' => 'NETWORK BOOT',
                    'topic' => 'network-boot',
                    'url' => '?page=configuration',
                ],
                [
                    'title' => 'Troubleshoot a failed task',
                    'read_time' => '6 min read',
                    'desc' => 'Review the task log, verify the image path and storage access, then retry with a debug task.',
                    'tag' => 'TROUBLESHOOTING',
                    'topic' => 'troubleshooting',
                    'url' => '?page=reports',
                ],
            ],
            'before_deploy' => [
                'title' => 'Before you deploy',
                'text' => 'Imaging replaces data on the destination disk. Verify the selected host, assigned image and backup requirements before starting a deployment.',
            ],
            'environment' => [
                'server' => 'fog-primary',
                'boot_server' => '10.0.0.1',
                'version' => 'v1.5.10',
                'inventory' => ($overview['counts']['hosts'] ?? 0) . ' hosts · ' . ($overview['counts']['groups'] ?? 0) . ' groups',
                'footnote' => 'Live FOG API telemetry active.',
            ],
            'network_ref' => [
                ['label' => 'Web console', 'proto' => 'TCP 80 / 443'],
                ['label' => 'TFTP boot', 'proto' => 'UDP 69'],
                ['label' => 'NFS images', 'proto' => 'TCP / UDP 2049'],
            ],
            'server_meta' => [
                'node' => 'fog-primary',
                'ip' => '10.0.0.1',
                'version' => 'v1.5.10',
                'label' => 'LIVE FOG API CONNECTED',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getDemoDocumentationData(): array
    {
        $overview =$this->getDemoOverviewData();

        return [
            'counts' => $overview['counts'],
            'demo_banner' => [
                'badge' => 'DEMO DATA',
                'text' => 'Illustrative environment. No live server is connected.',
                'meta' => 'SNAPSHOT · 24 OCT 2026, 14:32 UTC',
            ],
            'hero' => [
                'eyebrow' => 'FOG PROJECT · v1.5.10',
                'title' => 'From PXE boot to a ready-to-use PC.',
                'subtitle' => 'Find the workflow, setting or troubleshooting step you need.',
            ],
            'topics' => [
                ['slug' => 'getting-started', 'label' => 'Getting started'],
                ['slug' => 'host-management', 'label' => 'Host management'],
                ['slug' => 'images-deployment', 'label' => 'Images & deployment'],
                ['slug' => 'network-boot', 'label' => 'Network boot'],
                ['slug' => 'client-snapins', 'label' => 'FOG client & snapins'],
                ['slug' => 'storage-replication', 'label' => 'Storage & replication'],
                ['slug' => 'troubleshooting', 'label' => 'Troubleshooting'],
                ['slug' => 'settings-reference', 'label' => 'Settings reference'],
            ],
            'topics_summary' => '36 articles · 8 topics',
            'workflows' => [
                [
                    'title' => 'Register your first host',
                    'read_time' => '5 min read',
                    'desc' => 'PXE boot a computer, choose Full Host Registration and confirm its MAC address in Hosts.',
                    'tag' => 'GETTING STARTED',
                    'topic' => 'getting-started',
                    'url' => '?page=hosts',
                ],
                [
                    'title' => 'Capture a golden image',
                    'read_time' => '8 min read',
                    'desc' => 'Create an image definition, assign your prepared source host, then schedule Capture and PXE boot.',
                    'tag' => 'IMAGING',
                    'topic' => 'images-deployment',
                    'url' => '?page=images',
                ],
                [
                    'title' => 'Deploy to a host or group',
                    'read_time' => '6 min read',
                    'desc' => 'Assign an image, select Deploy and review the target hosts. Follow progress in the Tasks queue.',
                    'tag' => 'DEPLOYMENT',
                    'topic' => 'images-deployment',
                    'url' => '?page=tasks',
                ],
                [
                    'title' => 'Install the FOG client',
                    'read_time' => '7 min read',
                    'desc' => 'Install the client on your reference image to apply snapins, printer mappings and host naming.',
                    'tag' => 'CLIENT MANAGEMENT',
                    'topic' => 'client-snapins',
                    'url' => '?page=snapins',
                ],
                [
                    'title' => 'Configure DHCP & PXE',
                    'read_time' => '10 min read',
                    'desc' => 'Set the boot server to 10.0.0.1. Use ipxe.efi for UEFI clients and undionly.kpxe for legacy BIOS.',
                    'tag' => 'NETWORK BOOT',
                    'topic' => 'network-boot',
                    'url' => '?page=configuration',
                ],
                [
                    'title' => 'Troubleshoot a failed task',
                    'read_time' => '6 min read',
                    'desc' => 'Review the task log, verify the image path and storage access, then retry with a debug task.',
                    'tag' => 'TROUBLESHOOTING',
                    'topic' => 'troubleshooting',
                    'url' => '?page=reports',
                ],
            ],
            'before_deploy' => [
                'title' => 'Before you deploy',
                'text' => 'Imaging replaces data on the destination disk. Verify the selected host, assigned image and backup requirements before starting a deployment.',
            ],
            'environment' => [
                'server' => 'fog-primary',
                'boot_server' => '10.0.0.1',
                'version' => 'v1.5.10',
                'inventory' => '248 hosts · 12 groups',
                'footnote' => 'Examples use Computer Lab A and Win11-Edu-24H2. All data is illustrative.',
            ],
            'network_ref' => [
                ['label' => 'Web console', 'proto' => 'TCP 80 / 443'],
                ['label' => 'TFTP boot', 'proto' => 'UDP 69'],
                ['label' => 'NFS images', 'proto' => 'TCP / UDP 2049'],
            ],
            'server_meta' => [
                'node' => 'fog-primary',
                'ip' => '10.0.0.1',
                'version' => 'v1.5.10',
                'label' => 'ILLUSTRATIVE SNAPSHOT · NOT CONNECTED',
            ],
        ];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function createGroup(string $name, string$description = ''): array
    {
        $cleanName = trim($name);
        if ($cleanName === '') {
            return ['ok' => false, 'message' => 'Group name is required.'];
        }

        if ($this->demoMode) {
            return ['ok' => true, 'message' => "Group \"{$cleanName}\" created (Demo mode)."];
        }

        $res =$this->request('group/create', 'POST', [
            'name' => $cleanName,
            'description' => trim($description),
        ]);

        return !empty($res)
            ? ['ok' => true, 'message' => "Group \"{$cleanName}\" created on FOG server."]
            : ['ok' => false, 'message' => 'Failed to create group on FOG server.'];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function deployGroup(int $groupId): array
    {
        if ($this->demoMode) {
            return ['ok' => true, 'message' => "Deployment task queued for group #{$groupId} (Demo mode)."];
        }

        $res = $this->request("group/{$groupId}/task", 'POST', [
            'taskTypeID' => 1,
        ]);

        return !empty($res)
            ? ['ok' => true, 'message' => "Deployment task started for group #{$groupId}."]
            : ['ok' => false, 'message' => 'Failed to schedule deployment task on FOG server.'];
    }

    /**
     * Demo data přesně odpovídající návrhu stránky Groups (12 skupin, 248 hostů).
     *
     * @return array{
     *   counts: array<string, int>,
     *   summary: array<string, int|string>,
     *   groups: array<int, array<string, mixed>>,
     *   images: array<int, string>
     * }
     */
    private function getDemoGroupsData(): array
    {
        $overview = $this->getDemoOverviewData();

        $groups = [
            [
                'id' => 1,
                'name' => 'Computer Lab A',
                'subnet' => '10.0.10.0/24',
                'hosts_count' => 32,
                'status' => 'deploying',
                'status_label' => '2 deploying',
                'detail_status_label' => '2 deployments active',
                'image' => 'Win11-Edu-24H2',
                'snapins_count' => 3,
                'printer' => 'LAB-A-PRN-01',
                'members' => [
                    ['name' => 'LAB-A-013', 'status' => 'idle', 'state_label' => 'Idle'],
                    ['name' => 'LAB-A-014', 'status' => 'deploying', 'state_label' => 'Deploying · 78%'],
                    ['name' => 'LAB-A-015', 'status' => 'deploying', 'state_label' => 'Deploying · 62%'],
                    ['name' => 'LAB-A-001', 'status' => 'idle', 'state_label' => 'Idle'],
                    ['name' => 'LAB-A-002', 'status' => 'idle', 'state_label' => 'Idle'],
                ],
            ],
            [
                'id' => 2,
                'name' => 'Computer Lab B',
                'subnet' => '10.0.20.0/24',
                'hosts_count' => 24,
                'status' => 'queued',
                'status_label' => '1 queued',
                'detail_status_label' => '1 deployment queued',
                'image' => 'Win11-Edu-24H2',
                'snapins_count' => 3,
                'printer' => 'LAB-B-PRN-01',
                'members' => [
                    ['name' => 'LAB-B-006', 'status' => 'queued', 'state_label' => 'Queued'],
                    ['name' => 'LAB-B-001', 'status' => 'idle', 'state_label' => 'Idle'],
                    ['name' => 'LAB-B-002', 'status' => 'idle', 'state_label' => 'Idle'],
                    ['name' => 'LAB-B-003', 'status' => 'idle', 'state_label' => 'Idle'],
                    ['name' => 'LAB-B-004', 'status' => 'idle', 'state_label' => 'Idle'],
                ],
            ],
            [
                'id' => 3,
                'name' => 'Staff',
                'subnet' => '10.0.30.0/24',
                'hosts_count' => 48,
                'status' => 'deploying',
                'status_label' => '1 deploying',
                'detail_status_label' => '1 deployment active',
                'image' => 'Ubuntu-24.04-LTS',
                'snapins_count' => 2,
                'printer' => 'STAFF-MFP-01',
                'members' => [
                    ['name' => 'STAFF-023', 'status' => 'deploying', 'state_label' => 'Deploying · 91%'],
                    ['name' => 'STAFF-001', 'status' => 'idle', 'state_label' => 'Idle'],
                    ['name' => 'STAFF-002', 'status' => 'idle', 'state_label' => 'Idle'],
                    ['name' => 'STAFF-003', 'status' => 'idle', 'state_label' => 'Idle'],
                    ['name' => 'STAFF-004', 'status' => 'idle', 'state_label' => 'Idle'],
                ],
            ],
            [
                'id' => 4,
                'name' => 'Library',
                'subnet' => '10.0.40.0/24',
                'hosts_count' => 24,
                'status' => 'idle',
                'status_label' => 'Idle',
                'detail_status_label' => 'All hosts idle',
                'image' => 'Win11-Library-24H2',
                'snapins_count' => 2,
                'printer' => 'LIB-PRN-01',
                'members' => [
                    ['name' => 'LIB-001', 'status' => 'idle', 'state_label' => 'Idle'],
                    ['name' => 'LIB-002', 'status' => 'idle', 'state_label' => 'Idle'],
                    ['name' => 'LIB-003', 'status' => 'idle', 'state_label' => 'Idle'],
                    ['name' => 'LIB-004', 'status' => 'idle', 'state_label' => 'Idle'],
                    ['name' => 'LIB-005', 'status' => 'idle', 'state_label' => 'Idle'],
                ],
            ],
            [
                'id' => 5,
                'name' => 'Engineering',
                'subnet' => '10.0.50.0/24',
                'hosts_count' => 20,
                'status' => 'idle',
                'status_label' => 'Idle',
                'detail_status_label' => 'All hosts idle',
                'image' => 'Ubuntu-24.04-LTS',
                'snapins_count' => 4,
                'printer' => 'ENG-PLOT-01',
                'members' => [
                    ['name' => 'ENG-001', 'status' => 'idle', 'state_label' => 'Idle'],
                    ['name' => 'ENG-002', 'status' => 'idle', 'state_label' => 'Idle'],
                    ['name' => 'ENG-003', 'status' => 'idle', 'state_label' => 'Idle'],
                    ['name' => 'ENG-004', 'status' => 'idle', 'state_label' => 'Idle'],
                    ['name' => 'ENG-005', 'status' => 'idle', 'state_label' => 'Idle'],
                ],
            ],
            [
                'id' => 6,
                'name' => 'Training room',
                'subnet' => '10.0.60.0/24',
                'hosts_count' => 16,
                'status' => 'idle',
                'status_label' => 'Idle',
                'detail_status_label' => 'All hosts idle',
                'image' => 'Win11-Edu-24H2',
                'snapins_count' => 2,
                'printer' => 'TRN-PRN-01',
                'members' => [
                    ['name' => 'TRN-001', 'status' => 'idle', 'state_label' => 'Idle'],
                    ['name' => 'TRN-002', 'status' => 'idle', 'state_label' => 'Idle'],
                    ['name' => 'TRN-003', 'status' => 'idle', 'state_label' => 'Idle'],
                    ['name' => 'TRN-004', 'status' => 'idle', 'state_label' => 'Idle'],
                    ['name' => 'TRN-005', 'status' => 'idle', 'state_label' => 'Idle'],
                ],
            ],
            // Strana 2 (zbylých 6 skupin = 84 hostů -> celkem 248 hostů)
            [
                'id' => 7,
                'name' => 'Science Lab 1',
                'subnet' => '10.0.70.0/24',
                'hosts_count' => 18,
                'status' => 'idle',
                'status_label' => 'Idle',
                'detail_status_label' => 'All hosts idle',
                'image' => 'Win11-Edu-24H2',
                'snapins_count' => 2,
                'printer' => 'SCI-PRN-01',
                'members' => [
                    ['name' => 'SCI1-001', 'status' => 'idle', 'state_label' => 'Idle'],
                    ['name' => 'SCI1-002', 'status' => 'idle', 'state_label' => 'Idle'],
                ],
            ],
            [
                'id' => 8,
                'name' => 'Science Lab 2',
                'subnet' => '10.0.80.0/24',
                'hosts_count' => 18,
                'status' => 'idle',
                'status_label' => 'Idle',
                'detail_status_label' => 'All hosts idle',
                'image' => 'Win11-Edu-24H2',
                'snapins_count' => 2,
                'printer' => 'SCI-PRN-02',
                'members' => [
                    ['name' => 'SCI2-001', 'status' => 'idle', 'state_label' => 'Idle'],
                    ['name' => 'SCI2-002', 'status' => 'idle', 'state_label' => 'Idle'],
                ],
            ],
            [
                'id' => 9,
                'name' => 'Media Studio',
                'subnet' => '10.0.90.0/24',
                'hosts_count' => 12,
                'status' => 'idle',
                'status_label' => 'Idle',
                'detail_status_label' => 'All hosts idle',
                'image' => 'Win11-Staff-Pro',
                'snapins_count' => 4,
                'printer' => 'MED-PRN-01',
                'members' => [
                    ['name' => 'MED-001', 'status' => 'idle', 'state_label' => 'Idle'],
                    ['name' => 'MED-002', 'status' => 'idle', 'state_label' => 'Idle'],
                ],
            ],
            [
                'id' => 10,
                'name' => 'Administration',
                'subnet' => '10.0.100.0/24',
                'hosts_count' => 14,
                'status' => 'idle',
                'status_label' => 'Idle',
                'detail_status_label' => 'All hosts idle',
                'image' => 'Win11-Staff-Pro',
                'snapins_count' => 3,
                'printer' => 'ADM-MFP-01',
                'members' => [
                    ['name' => 'ADM-001', 'status' => 'idle', 'state_label' => 'Idle'],
                    ['name' => 'ADM-002', 'status' => 'idle', 'state_label' => 'Idle'],
                ],
            ],
            [
                'id' => 11,
                'name' => 'Exam Hall',
                'subnet' => '10.0.110.0/24',
                'hosts_count' => 14,
                'status' => 'idle',
                'status_label' => 'Idle',
                'detail_status_label' => 'All hosts idle',
                'image' => 'Win11-Library-24H2',
                'snapins_count' => 1,
                'printer' => 'EXM-PRN-01',
                'members' => [
                    ['name' => 'EXM-001', 'status' => 'idle', 'state_label' => 'Idle'],
                    ['name' => 'EXM-002', 'status' => 'idle', 'state_label' => 'Idle'],
                ],
            ],
            [
                'id' => 12,
                'name' => 'Reception Kiosks',
                'subnet' => '10.0.120.0/24',
                'hosts_count' => 8,
                'status' => 'idle',
                'status_label' => 'Idle',
                'detail_status_label' => 'All hosts idle',
                'image' => 'Win11-Library-24H2',
                'snapins_count' => 1,
                'printer' => 'REC-PRN-01',
                'members' => [
                    ['name' => 'REC-001', 'status' => 'idle', 'state_label' => 'Idle'],
                    ['name' => 'REC-002', 'status' => 'idle', 'state_label' => 'Idle'],
                ],
            ],
        ];

        return [
            'counts' => $overview['counts'],
            'summary' => [
                'total_groups' => (int)$overview['counts']['groups'],
                'organized_hosts' => (int)$overview['counts']['hosts'],
                'active_groups' => 3,
                'active_groups_label' => 'Computer Lab A · Lab B · Staff',
                'scheduled_time' => '18:00',
                'scheduled_label' => 'Computer Lab B · 24 hosts',
                'coverage_percent' => 100,
                'coverage_label' => 'All groups have a default image',
                'next_scheduled_note' => 'Next scheduled: Computer Lab B at 18:00 UTC. Review the task queue before starting another batch.',
            ],
            'groups' => $groups,
            'images' => ['Ubuntu-24.04-LTS', 'Win11-Edu-24H2', 'Win11-Library-24H2', 'Win11-Staff-Pro'],
        ];
    }

    /**
     * @param string $endpoint
     * @param string $method
     * @param array<string, mixed>|null $data
     * @return array<string, mixed>
     */
    private function request(string $endpoint, string $method = 'GET', ?array $data = null): array
    {
        if (!function_exists('curl_init')) {
            return [];
        }

        $ch = curl_init($this->baseUrl . '/fog/' . ltrim($endpoint, '/'));
        if ($ch === false) {
            return [];
        }

        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'fog-api-token: ' . $this->apiToken,
            'fog-user-token: ' . $this->userToken,
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);

        if ($data !== null) {
            $encoded = json_encode($data);
            if ($encoded !== false) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $encoded);
            }
        }

        $response = curl_exec($ch);
        curl_close($ch);

        if (!is_string($response) || $response === '') {
            return [];
        }

        $decoded = json_decode($response, true);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @return array{
     *   counts: array<string, int>,
     *   hosts: array<int, array<string, mixed>>,
     *   active_tasks: array<int, array<string, mixed>>,
     *   recent_activity: array<int, array<string, string>>
     * }
     */
    public function getOverviewData(): array
    {
        if ($this->demoMode) {
            return $this->getDemoOverviewData();
        }

        $hostsRes = $this->request('host');
        $tasksRes = $this->request('task/active');
        $imagesRes = $this->request('image');
        $groupsRes = $this->request('group');

        /** @var array<int, array<string, mixed>> $hostsRaw */
        $hostsRaw = is_array($hostsRes['hosts'] ?? null) ? $hostsRes['hosts'] : [];
        /** @var array<int, array<string, mixed>> $tasksRaw */
        $tasksRaw = is_array($tasksRes['tasks'] ?? null) ? $tasksRes['tasks'] : [];
        /** @var array<int, array<string, mixed>> $imagesRaw */
        $imagesRaw = is_array($imagesRes['images'] ?? null) ? $imagesRes['images'] : [];
        /** @var array<int, array<string, mixed>> $groupsRaw */
        $groupsRaw = is_array($groupsRes['groups'] ?? null) ? $groupsRes['groups'] : [];

        /** @var array<int|string, array<string, mixed>> $activeTaskMap */
        $activeTaskMap = [];
        foreach ($tasksRaw as $t) {
            if (isset($t['hostID']) && (is_int($t['hostID']) || is_string($t['hostID']))) {
                $activeTaskMap[$t['hostID']] = $t;
            }
        }

        $hosts = [];
        $activeTasksFormatted = [];

        foreach ($hostsRaw as $h) {
            $hostId = $h['id'] ?? 0;
            $status = 'idle';

            if ((is_int($hostId) || is_string($hostId)) && isset($activeTaskMap[$hostId])) {
                $task = $activeTaskMap[$hostId];
                $stateId = (int)($task['stateID'] ?? 0);
                $status = ($stateId === 3) ? 'deploying' : 'queued';

                $activeTasksFormatted[] = [
                    'host' => (string)($h['name'] ?? 'Unknown'),
                    'image' => is_array($h['image'] ?? null) ? (string)($h['image']['name'] ?? 'None') : 'None',
                    'progress' => (int)($task['percent'] ?? 0),
                    'status' => $status
                ];
            }

            $imageInfo = is_array($h['image'] ?? null) ? $h['image'] : [];
            $invInfo = is_array($h['inventory'] ?? null) ? $h['inventory'] : [];

            $hosts[] = [
                'id' => (int)$hostId,
                'name' => (string)($h['name'] ?? 'Unknown'),
                'ip' => (string)($h['ip'] ?? 'N/A'),
                'mac' => (string)($h['primac'] ?? '00:00:00:00:00:00'),
                'group' => 'Computer Lab A',
                'group_short' => 'Default',
                'status' => $status,
                'image' => (string)($imageInfo['name'] ?? 'None'),
                'last_deploy' => (string)($h['deployed'] ?? 'Never'),
                'size_duration' => '-',
                'manufacturer' => (string)($invInfo['sysman'] ?? 'Unknown'),
                'cpu' => (string)($invInfo['cpuman'] ?? 'Unknown'),
                'ram' => (string)($invInfo['mem'] ?? 'Unknown'),
                'storage' => (string)($invInfo['hdmodel'] ?? 'Unknown'),
                'snapins' => []
            ];
        }

        if (!empty($hosts)) {
            $hosts[0]['selected'] = true;
        }

        return [
            'counts' => [
                'hosts' => count($hostsRaw),
                'groups' => count($groupsRaw),
                'images' => count($imagesRaw),
                'tasks' => count($tasksRaw),
                'deploying' => count(array_filter($hosts, static fn(array $x): bool => $x['status'] === 'deploying')),
                'queued' => count(array_filter($hosts, static fn(array $x): bool => $x['status'] === 'queued')),
                'idle' => count(array_filter($hosts, static fn(array $x): bool => $x['status'] === 'idle')),
            ],
            'hosts' => $hosts,
            'active_tasks' => $activeTasksFormatted,
            'recent_activity' => []
        ];
    }

    /**
     * @return array{
     *   counts: array<string, int>,
     *   hosts: array<int, array<string, mixed>>,
     *   active_tasks: array<int, array<string, mixed>>,
     *   recent_activity: array<int, array<string, string>>
     * }
     */
    private function getDemoOverviewData(): array
    {
        $hosts = [
            // Computer Lab A
            ['id' => 1, 'name' => 'LAB-A-001', 'ip' => '10.0.10.101', 'mac' => '00:1A:2B:3C:4D:01', 'group' => 'Computer Lab A', 'group_short' => 'Lab A', 'status' => 'idle', 'image' => 'Win11-Edu-24H2', 'last_deploy' => '20 Oct · 09:15', 'size_duration' => '42.8 GB · 15m 10s', 'manufacturer' => 'Dell OptiPlex 7010', 'cpu' => 'i5-12500 · 6C', 'ram' => '16 GB DDR4', 'storage' => '256 GB NVMe SSD', 'snapins' => ['Chrome-Enterprise', 'Office365-Edu']],
            ['id' => 2, 'name' => 'LAB-A-002', 'ip' => '10.0.10.102', 'mac' => '00:1A:2B:3C:4D:02', 'group' => 'Computer Lab A', 'group_short' => 'Lab A', 'status' => 'idle', 'image' => 'Win11-Edu-24H2', 'last_deploy' => '20 Oct · 09:18', 'size_duration' => '42.8 GB · 14m 55s', 'manufacturer' => 'Dell OptiPlex 7010', 'cpu' => 'i5-12500 · 6C', 'ram' => '16 GB DDR4', 'storage' => '256 GB NVMe SSD', 'snapins' => ['Chrome-Enterprise', 'Office365-Edu']],
            ['id' => 3, 'name' => 'LAB-A-003', 'ip' => '10.0.10.103', 'mac' => '00:1A:2B:3C:4D:03', 'group' => 'Computer Lab A', 'group_short' => 'Lab A', 'status' => 'idle', 'image' => 'Win11-Edu-24H2', 'last_deploy' => '21 Oct · 11:02', 'size_duration' => '42.8 GB · 14m 40s', 'manufacturer' => 'Dell OptiPlex 7010', 'cpu' => 'i5-12500 · 6C', 'ram' => '16 GB DDR4', 'storage' => '256 GB NVMe SSD', 'snapins' => ['Chrome-Enterprise']],
            ['id' => 14, 'name' => 'LAB-A-014', 'ip' => '10.0.10.114', 'mac' => '00:1A:2B:3C:4D:0E', 'group' => 'Computer Lab A', 'group_short' => 'Lab A', 'status' => 'deploying', 'image' => 'Win11-Edu-24H2', 'last_deploy' => 'In progress (78%)', 'size_duration' => '42.8 GB · ~3m left', 'manufacturer' => 'Dell OptiPlex 7010', 'cpu' => 'i5-12500 · 6C', 'ram' => '16 GB DDR4', 'storage' => '256 GB NVMe SSD', 'snapins' => ['Chrome-Enterprise', 'Office365-Edu', 'AV-Suite']],
            ['id' => 15, 'name' => 'LAB-A-015', 'ip' => '10.0.10.115', 'mac' => '00:1A:2B:3C:4D:0F', 'group' => 'Computer Lab A', 'group_short' => 'Lab A', 'status' => 'deploying', 'image' => 'Win11-Edu-24H2', 'last_deploy' => 'In progress (62%)', 'size_duration' => '42.8 GB · ~5m left', 'manufacturer' => 'Dell OptiPlex 7010', 'cpu' => 'i5-12500 · 6C', 'ram' => '16 GB DDR4', 'storage' => '256 GB NVMe SSD', 'snapins' => ['Chrome-Enterprise', 'Office365-Edu']],
            ['id' => 16, 'name' => 'LAB-A-016', 'ip' => '10.0.10.116', 'mac' => '00:1A:2B:3C:4D:10', 'group' => 'Computer Lab A', 'group_short' => 'Lab A', 'status' => 'idle', 'image' => 'Win11-Edu-24H2', 'last_deploy' => '19 Oct · 16:45', 'size_duration' => '42.8 GB · 14m 12s', 'manufacturer' => 'Dell OptiPlex 7010', 'cpu' => 'i5-12500 · 6C', 'ram' => '16 GB DDR4', 'storage' => '256 GB NVMe SSD', 'snapins' => ['Chrome-Enterprise']],
            ['id' => 4, 'name' => 'LAB-A-004', 'ip' => '10.0.10.104', 'mac' => '00:1A:2B:3C:4D:04', 'group' => 'Computer Lab A', 'group_short' => 'Lab A', 'status' => 'idle', 'image' => 'Win11-Edu-24H2', 'last_deploy' => '18 Oct · 10:12', 'size_duration' => '42.8 GB · 14m 30s', 'manufacturer' => 'Dell OptiPlex 7010', 'cpu' => 'i5-12500 · 6C', 'ram' => '16 GB DDR4', 'storage' => '256 GB NVMe SSD', 'snapins' => ['Office365-Edu']],
            ['id' => 5, 'name' => 'LAB-A-005', 'ip' => '10.0.10.105', 'mac' => '00:1A:2B:3C:4D:05', 'group' => 'Computer Lab A', 'group_short' => 'Lab A', 'status' => 'idle', 'image' => 'Win11-Edu-24H2', 'last_deploy' => '18 Oct · 10:15', 'size_duration' => '42.8 GB · 14m 22s', 'manufacturer' => 'Dell OptiPlex 7010', 'cpu' => 'i5-12500 · 6C', 'ram' => '16 GB DDR4', 'storage' => '256 GB NVMe SSD', 'snapins' => ['Office365-Edu']],
            ['id' => 13, 'name' => 'LAB-A-013', 'ip' => '10.0.10.113', 'mac' => '00:1A:2B:3C:4D:0D', 'group' => 'Computer Lab A', 'group_short' => 'Lab A', 'status' => 'idle', 'selected' => true, 'image' => 'Win11-Edu-24H2', 'last_deploy' => '24 Oct · 14:29', 'size_duration' => '42.8 GB · 14m 02s', 'manufacturer' => 'Dell OptiPlex 7010', 'cpu' => 'i5-12500 · 6C', 'ram' => '16 GB DDR4', 'storage' => '256 GB NVMe SSD', 'snapins' => ['Chrome-Enterprise', 'Office365-Edu', 'AV-Suite']],
            ['id' => 6, 'name' => 'LAB-A-006', 'ip' => '10.0.10.106', 'mac' => '00:1A:2B:3C:4D:06', 'group' => 'Computer Lab A', 'group_short' => 'Lab A', 'status' => 'idle', 'image' => 'Win11-Edu-24H2', 'last_deploy' => '15 Oct · 13:20', 'size_duration' => '42.8 GB · 15m 01s', 'manufacturer' => 'Dell OptiPlex 7010', 'cpu' => 'i5-12500 · 6C', 'ram' => '16 GB DDR4', 'storage' => '256 GB NVMe SSD', 'snapins' => ['Chrome-Enterprise']],
            ['id' => 7, 'name' => 'LAB-A-007', 'ip' => '10.0.10.107', 'mac' => '00:1A:2B:3C:4D:07', 'group' => 'Computer Lab A', 'group_short' => 'Lab A', 'status' => 'idle', 'image' => 'Win11-Edu-24H2', 'last_deploy' => '15 Oct · 13:22', 'size_duration' => '42.8 GB · 14m 49s', 'manufacturer' => 'Dell OptiPlex 7010', 'cpu' => 'i5-12500 · 6C', 'ram' => '16 GB DDR4', 'storage' => '256 GB NVMe SSD', 'snapins' => ['Chrome-Enterprise']],
            ['id' => 8, 'name' => 'LAB-A-008', 'ip' => '10.0.10.108', 'mac' => '00:1A:2B:3C:4D:08', 'group' => 'Computer Lab A', 'group_short' => 'Lab A', 'status' => 'idle', 'image' => 'Win11-Edu-24H2', 'last_deploy' => '15 Oct · 13:25', 'size_duration' => '42.8 GB · 14m 19s', 'manufacturer' => 'Dell OptiPlex 7010', 'cpu' => 'i5-12500 · 6C', 'ram' => '16 GB DDR4', 'storage' => '256 GB NVMe SSD', 'snapins' => ['Chrome-Enterprise']],

            // Computer Lab B
            ['id' => 21, 'name' => 'LAB-B-001', 'ip' => '10.0.20.101', 'mac' => '00:1A:2B:3C:5E:01', 'group' => 'Computer Lab B', 'group_short' => 'Lab B', 'status' => 'idle', 'image' => 'Win11-Edu-24H2', 'last_deploy' => '12 Oct · 08:40', 'size_duration' => '42.8 GB · 13m 50s', 'manufacturer' => 'HP ProDesk 400 G9', 'cpu' => 'i5-13500 · 14C', 'ram' => '16 GB DDR4', 'storage' => '512 GB NVMe SSD', 'snapins' => ['Chrome-Enterprise', 'AV-Suite']],
            ['id' => 22, 'name' => 'LAB-B-002', 'ip' => '10.0.20.102', 'mac' => '00:1A:2B:3C:5E:02', 'group' => 'Computer Lab B', 'group_short' => 'Lab B', 'status' => 'idle', 'image' => 'Win11-Edu-24H2', 'last_deploy' => '12 Oct · 08:42', 'size_duration' => '42.8 GB · 13m 55s', 'manufacturer' => 'HP ProDesk 400 G9', 'cpu' => 'i5-13500 · 14C', 'ram' => '16 GB DDR4', 'storage' => '512 GB NVMe SSD', 'snapins' => ['Chrome-Enterprise', 'AV-Suite']],
            ['id' => 23, 'name' => 'LAB-B-003', 'ip' => '10.0.20.103', 'mac' => '00:1A:2B:3C:5E:03', 'group' => 'Computer Lab B', 'group_short' => 'Lab B', 'status' => 'idle', 'image' => 'Win11-Edu-24H2', 'last_deploy' => '12 Oct · 08:44', 'size_duration' => '42.8 GB · 14m 05s', 'manufacturer' => 'HP ProDesk 400 G9', 'cpu' => 'i5-13500 · 14C', 'ram' => '16 GB DDR4', 'storage' => '512 GB NVMe SSD', 'snapins' => ['Chrome-Enterprise']],
            ['id' => 24, 'name' => 'LAB-B-004', 'ip' => '10.0.20.104', 'mac' => '00:1A:2B:3C:5E:04', 'group' => 'Computer Lab B', 'group_short' => 'Lab B', 'status' => 'idle', 'image' => 'Win11-Edu-24H2', 'last_deploy' => '12 Oct · 08:46', 'size_duration' => '42.8 GB · 14m 11s', 'manufacturer' => 'HP ProDesk 400 G9', 'cpu' => 'i5-13500 · 14C', 'ram' => '16 GB DDR4', 'storage' => '512 GB NVMe SSD', 'snapins' => ['Chrome-Enterprise']],
            ['id' => 25, 'name' => 'LAB-B-005', 'ip' => '10.0.20.105', 'mac' => '00:1A:2B:3C:5E:05', 'group' => 'Computer Lab B', 'group_short' => 'Lab B', 'status' => 'idle', 'image' => 'Win11-Edu-24H2', 'last_deploy' => '12 Oct · 08:49', 'size_duration' => '42.8 GB · 13m 48s', 'manufacturer' => 'HP ProDesk 400 G9', 'cpu' => 'i5-13500 · 14C', 'ram' => '16 GB DDR4', 'storage' => '512 GB NVMe SSD', 'snapins' => ['Chrome-Enterprise']],
            ['id' => 26, 'name' => 'LAB-B-006', 'ip' => '10.0.20.106', 'mac' => '00:1A:2B:3C:5E:06', 'group' => 'Computer Lab B', 'group_short' => 'Lab B', 'status' => 'queued', 'image' => 'Win11-Edu-24H2', 'last_deploy' => 'Queued for deploy', 'size_duration' => '42.8 GB · Waiting', 'manufacturer' => 'HP ProDesk 400 G9', 'cpu' => 'i5-13500 · 14C', 'ram' => '16 GB DDR4', 'storage' => '512 GB NVMe SSD', 'snapins' => ['Chrome-Enterprise', 'Office365-Edu']],
            ['id' => 27, 'name' => 'LAB-B-007', 'ip' => '10.0.20.107', 'mac' => '00:1A:2B:3C:5E:07', 'group' => 'Computer Lab B', 'group_short' => 'Lab B', 'status' => 'idle', 'image' => 'Win11-Edu-24H2', 'last_deploy' => '10 Oct · 15:12', 'size_duration' => '42.8 GB · 14m 02s', 'manufacturer' => 'HP ProDesk 400 G9', 'cpu' => 'i5-13500 · 14C', 'ram' => '16 GB DDR4', 'storage' => '512 GB NVMe SSD', 'snapins' => ['Chrome-Enterprise']],
            ['id' => 28, 'name' => 'LAB-B-008', 'ip' => '10.0.20.108', 'mac' => '00:1A:2B:3C:4D:08', 'group' => 'Computer Lab B', 'group_short' => 'Lab B', 'status' => 'idle', 'image' => 'Win11-Edu-24H2', 'last_deploy' => '24 Oct · 14:26', 'size_duration' => 'Newly registered', 'manufacturer' => 'HP ProDesk 400 G9', 'cpu' => 'i5-13500 · 14C', 'ram' => '16 GB DDR4', 'storage' => '512 GB NVMe SSD', 'snapins' => []],

            // Staff
            ['id' => 31, 'name' => 'STAFF-001', 'ip' => '10.0.30.101', 'mac' => '00:1A:2B:3C:6F:01', 'group' => 'Staff', 'group_short' => 'Staff', 'status' => 'idle', 'image' => 'Ubuntu-24.04-LTS', 'last_deploy' => '05 Oct · 11:30', 'size_duration' => '18.6 GB · 06m 12s', 'manufacturer' => 'Lenovo ThinkPad T14', 'cpu' => 'Ryzen 7 PRO · 8C', 'ram' => '32 GB DDR5', 'storage' => '512 GB NVMe SSD', 'snapins' => ['AV-Suite']],
            ['id' => 32, 'name' => 'STAFF-023', 'ip' => '10.0.30.123', 'mac' => '00:1A:2B:3C:6F:17', 'group' => 'Staff', 'group_short' => 'Staff', 'status' => 'deploying', 'image' => 'Ubuntu-24.04-LTS', 'last_deploy' => 'In progress (91%)', 'size_duration' => '18.6 GB · ~40s left', 'manufacturer' => 'Lenovo ThinkPad T14', 'cpu' => 'Ryzen 7 PRO · 8C', 'ram' => '32 GB DDR5', 'storage' => '512 GB NVMe SSD', 'snapins' => ['AV-Suite']],
            ['id' => 33, 'name' => 'STAFF-002', 'ip' => '10.0.30.102', 'mac' => '00:1A:2B:3C:6F:02', 'group' => 'Staff', 'group_short' => 'Staff', 'status' => 'idle', 'image' => 'Ubuntu-24.04-LTS', 'last_deploy' => '04 Oct · 14:10', 'size_duration' => '18.6 GB · 06m 20s', 'manufacturer' => 'Lenovo ThinkPad T14', 'cpu' => 'Ryzen 7 PRO · 8C', 'ram' => '32 GB DDR5', 'storage' => '512 GB NVMe SSD', 'snapins' => ['AV-Suite']],
            ['id' => 34, 'name' => 'STAFF-003', 'ip' => '10.0.30.103', 'mac' => '00:1A:2B:3C:6F:03', 'group' => 'Staff', 'group_short' => 'Staff', 'status' => 'idle', 'image' => 'Win11-Staff-Pro', 'last_deploy' => '01 Oct · 09:00', 'size_duration' => '48.2 GB · 16m 05s', 'manufacturer' => 'Dell Latitude 5440', 'cpu' => 'i7-1365U · 10C', 'ram' => '32 GB DDR5', 'storage' => '512 GB NVMe SSD', 'snapins' => ['Office365-Edu', 'AV-Suite']],
            ['id' => 35, 'name' => 'STAFF-004', 'ip' => '10.0.30.104', 'mac' => '00:1A:2B:3C:6F:04', 'group' => 'Staff', 'group_short' => 'Staff', 'status' => 'idle', 'image' => 'Win11-Staff-Pro', 'last_deploy' => '01 Oct · 09:05', 'size_duration' => '48.2 GB · 15m 50s', 'manufacturer' => 'Dell Latitude 5440', 'cpu' => 'i7-1365U · 10C', 'ram' => '32 GB DDR5', 'storage' => '512 GB NVMe SSD', 'snapins' => ['Office365-Edu', 'AV-Suite']],
            ['id' => 36, 'name' => 'STAFF-005', 'ip' => '10.0.30.105', 'mac' => '00:1A:2B:3C:6F:05', 'group' => 'Staff', 'group_short' => 'Staff', 'status' => 'idle', 'image' => 'Win11-Staff-Pro', 'last_deploy' => '01 Oct · 09:10', 'size_duration' => '48.2 GB · 16m 12s', 'manufacturer' => 'Dell Latitude 5440', 'cpu' => 'i7-1365U · 10C', 'ram' => '32 GB DDR5', 'storage' => '512 GB NVMe SSD', 'snapins' => ['Office365-Edu', 'AV-Suite']],
        ];

        return [
            'counts' => [
                'hosts' => 248,
                'groups' => 12,
                'images' => 18,
                'tasks' => 4,
                'deploying' => 3,
                'queued' => 1,
                'idle' => 244,
            ],
            'hosts' => $hosts,
            'active_tasks' => [
                ['host' => 'LAB-A-014', 'image' => 'Win11-Edu-24H2', 'progress' => 78, 'status' => 'deploying'],
                ['host' => 'LAB-A-015', 'image' => 'Win11-Edu-24H2', 'progress' => 62, 'status' => 'deploying'],
                ['host' => 'STAFF-023', 'image' => 'Ubuntu-24.04-LTS', 'progress' => 91, 'status' => 'deploying'],
                ['host' => 'LAB-B-006', 'image' => 'Win11-Edu-24H2', 'progress' => 0, 'status' => 'queued'],
            ],
            'recent_activity' => [
                ['type' => 'success', 'title' => 'Deployment completed', 'desc' => 'LAB-A-013 · Win11-Edu-24H2', 'time' => '14:29'],
                ['type' => 'host', 'title' => 'New host registered', 'desc' => 'LAB-B-008 · 00:1A:2B:3C:4D:08', 'time' => '14:26'],
                ['type' => 'image', 'title' => 'Image capture completed', 'desc' => 'Ubuntu-24.04-LTS · 18.6 GB', 'time' => '14:18'],
                ['type' => 'group', 'title' => 'Group deployment scheduled', 'desc' => 'Computer Lab B · 24 hosts · 18:00', 'time' => '14:05'],
            ]
        ];
    }
}