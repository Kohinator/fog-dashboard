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
        $overview = $this->getOverviewData();$hosts = $overview['hosts'];
        $groups = is_array($overview['group_names'] ?? null) ? $overview['group_names'] : [];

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
            'connection_error' => (string)($overview['connection_error'] ?? ''),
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
            foreach (array_slice($memberHosts, 0, 50) as $mh) {$mStatus = (string)($mh['status'] ?? 'idle');$stateText = 'Idle';
                if ($mStatus === 'deploying') {
                    $stateText = str_replace(['In progress (', ')'], ['Deploying · ', ''], (string)($mh['last_deploy'] ?? 'Deploying'));
                } elseif ($mStatus === 'queued') {$stateText = 'Queued';
                }
                $membersFormatted[] = [
                    'id' => (int)($mh['id'] ?? 0),
                    'name' => (string)($mh['name'] ?? ''),
                    'status' => $mStatus,
                    'state_label' => $stateText,
                ];
            }

            $groups[] = [
                'id' => $gId,
                'name' => $gName,
                'subnet' => (string)($g['description'] ?? '') !== '' ? (string)$g['description'] : 'No description',
                'description' => (string)($g['description'] ?? ''),
                'host_ids' => array_map(static fn(array $x): int => (int)$x['id'], $memberHosts),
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
                'organized_hosts' => count(array_unique(array_merge([], ...array_map(static fn(array $g): array => $g['host_ids'], $groups ?: [['host_ids' => []]])))), 'active_groups' => count($activeGroupNames),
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
        $imagesRaw = $this->listItems('image');
        $sgRaw = $this->listItems('storagegroup');
        $osRaw = $this->listItems('os');
        $typeRaw = $this->listItems('imagetype');

        $sgMap = [];
        foreach ($sgRaw as $sg) {
            $sgMap[(int)($sg['id'] ?? 0)] = (string)($sg['name'] ?? 'default');
        }
        $storageGroups = array_values(array_unique(array_values($sgMap))) ?: ['default'];
        $osMap = [];
        foreach ($osRaw as $o) {
            $osMap[(int)($o['id'] ?? 0)] = (string)($o['name'] ?? '');
        }
        $typeMap = [];
        foreach ($typeRaw as $t) {
            $typeMap[(int)($t['id'] ?? 0)] = (string)($t['name'] ?? '');
        }

        $hostsPerImage = [];
        $hostNamesPerImage = [];
        foreach ($overview['hosts'] as $h) {
            $imgId = (int)($h['image_id'] ?? 0);
            if ($imgId > 0) {
                $hostsPerImage[$imgId] = ($hostsPerImage[$imgId] ?? 0) + 1;
                $hostNamesPerImage[$imgId][] = (string)$h['name'];
            }
        }

        $images = [];
        $readyCount = 0;
        $archivedCount = 0;
        $totalBytes = 0.0;
        $latest = null;

        foreach ($imagesRaw as $img) {
            $id = (int)($img['id'] ?? 0);
            $name = (string)($img['name'] ?? 'Unnamed');
            $osId = (int)($img['osID'] ?? 0);
            $osArr = is_array($img['os'] ?? null) ? $img['os'] : [];
            $osName = (string)($osArr['name'] ?? ($osMap[$osId] ?? 'Unknown OS'));
            $osLower = strtolower($osName);
            $family = str_contains($osLower, 'windows') ? 'windows' : (str_contains($osLower, 'linux') ? 'linux' : 'other');
            $typeId = (int)($img['imageTypeID'] ?? 1);
            $typeArr = is_array($img['imagetype'] ?? null) ? $img['imagetype'] : [];
            $isEnabled = (string)($img['isEnabled'] ?? '1') === '1';
            $isEnabled ? $readyCount++ : $archivedCount++;

            $bytes = self::imageSizeBytes($img);
            $totalBytes += $bytes;
            $created = (string)($img['createdTime'] ?? '');
            $deployed = (string)($img['deployed'] ?? '');

            $sgNames = [];
            if (is_array($img['storagegroups'] ?? null)) {
                foreach ($img['storagegroups'] as $sg) {
                    $sid = is_array($sg) ? (int)($sg['id'] ?? 0) : (int)$sg;
                    if (isset($sgMap[$sid])) {
                        $sgNames[] = $sgMap[$sid];
                    }
                }
            }
            if ($sgNames === []) {
                $sgNames[] = $sgMap[(int)($img['storagegroupID'] ?? 1)] ?? 'default';
            }

            $row = [
                'id' => $id,
                'name' => $name,
                'description' => (string)($img['description'] ?? ''),
                'os' => $osName,
                'os_id' => $osId,
                'os_family' => $family,
                'type' => (string)($typeArr['name'] ?? ($typeMap[$typeId] ?? ('Type #' . $typeId))),
                'type_id' => $typeId,
                'size' => $bytes > 0 ? self::humanBytes($bytes) : 'Not captured',
                'uncompressed' => '—',
                'last_capture' => $bytes > 0 ? self::fogDate($created, '—') : 'Never',
                'full_capture' => 'Created ' . self::fogDate($created, '—') . ' by ' . (string)($img['createdBy'] ?? '?') . ' · last deployed ' . self::fogDate($deployed, 'never'),
                'state' => $isEnabled ? 'Ready' : 'Archived',
                'enabled' => $isEnabled,
                'path' => '/images/' . ltrim((string)($img['path'] ?? $name), '/'),
                'storage_group' => $sgNames[0],
                'partition' => (string)($img['protected'] ?? '0') === '1' ? 'Protected image' : 'Not protected',
                'source_host' => implode(', ', array_slice($hostNamesPerImage[$id] ?? [], 0, 3)) ?: '—',
                'assigned' => ($hostsPerImage[$id] ?? 0) . ' hosts',
                'verified' => $isEnabled && $bytes > 0,
            ];
            $images[] = $row;
            if ($bytes > 0 && ($latest === null || strcmp($created, (string)$latest['_created']) > 0)) {
                $latest = $row + ['_created' => $created];
            }
        }
        usort($images, static fn(array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));

        $latestTs = $latest !== null ? strtotime((string)$latest['_created']) : false;

        return [
            'counts' => $overview['counts'],
            'summary' => [
                'total_images' => count($images),
                'ready_count' => $readyCount,
                'archived_count' => $archivedCount,
                'stored_data' => self::humanBytes($totalBytes),
                'stored_sub' => 'Total size of all images',
                'assigned_hosts' => array_sum($hostsPerImage),
                'assigned_groups' => (int)($overview['counts']['groups'] ?? 0),
                'latest_time' => $latestTs ? date('d.m. H:i', $latestTs) : '—',
                'latest_sub' => $latest !== null ? $latest['name'] . ' · latest' : 'No captured image yet',
            ],
            'images' => $images,
            'storage_groups' => $storageGroups,
            'latest_capture' => [
                'name' => $latest['name'] ?? 'None',
                'size' => $latest['size'] ?? '—',
                'time' => $latestTs ? date('d M Y H:i', $latestTs) : '—',
            ],
            'server_meta' => $this->serverMeta(),
        ];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function createImage(string $name, int $osId = 9, int $imageTypeId = 1, string $description = '', int $storageGroupId = 1): array
    {
        $cleanName = trim($name);
        if ($cleanName === '' || !preg_match('/^[A-Za-z0-9._-]{1,64}$/', $cleanName)) {
            return ['ok' => false, 'message' => 'Neplatný název image (jen písmena, čísla, tečka, - a _ bez mezer).'];
        }

        $res = $this->act('image/create', 'POST', [
            'name' => $cleanName,
            'path' => $cleanName,
            'osID' => $osId,
            'imageTypeID' => $imageTypeId,
            'imagePartitionTypeID' => 1,
            'compress' => 6,
            'format' => 5,
            'description' => trim($description),
            'storagegroups' => [max(1, $storageGroupId)],
            'storagegroupID' => max(1, $storageGroupId),
            'isEnabled' => 1,
            'toReplicate' => 1,
        ], "Image {$cleanName} byl vytvořen. Teď ho přiřaďte hostu a spusťte Capture.");
        unset($res['data']);
        return $res;
    }

    /**
     * Deploy/capture pro konkrétní image – cílem je host nebo skupina.
     *
     * @return array{ok: bool, message: string}
     */
    public function triggerImageTask(int $imageId, string $taskType = 'deploy', int $hostId = 0, int $groupId = 0): array
    {
        if ($hostId > 0) {
            return $this->imageTaskForHost($hostId, $imageId, $taskType === 'capture' ? 'capture' : 'deploy');
        }
        if ($groupId > 0 && $taskType !== 'capture') {
            return $this->groupTask($groupId, self::TASK_DEPLOY, $imageId);
        }
        return ['ok' => false, 'message' => $taskType === 'capture'
            ? 'Pro capture vyberte zdrojového hosta.'
            : 'Vyberte cílového hosta nebo skupinu.'];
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

        $overview = $this->getOverviewData();
        $hostById = [];
        foreach ($overview['hosts'] as $h) {
            $hostById[(int)$h['id']] = $h;
        }
        $tasksList = $this->listItems('task/active', 'tasks');

        $queue = [];
        $deployingCount = 0;
        $queuedCount = 0;
        $captureCount = 0;
        $bpmTotal = 0.0;

        foreach ($tasksList as $t) {
            $pct = (int)($t['percent'] ?? 0);
            $status = self::hostStatusFromTask($t);
            $status === 'queued' ? $queuedCount++ : $deployingCount++;
            $typeName = self::taskTypeName($t);
            if ((int)($t['typeID'] ?? 0) === self::TASK_CAPTURE) {
                $captureCount++;
            }
            $hostArr = is_array($t['host'] ?? null) ? $t['host'] : [];
            $hostId = (int)($t['hostID'] ?? 0);
            $known = $hostById[$hostId] ?? [];
            $imageArr = is_array($t['image'] ?? null) ? $t['image'] : [];
            $nodeArr = is_array($t['storagenode'] ?? null) ? $t['storagenode'] : [];
            $stateArr = is_array($t['state'] ?? null) ? $t['state'] : [];
            $bpm = (string)($t['bpm'] ?? '');
            $bpmTotal += (float)$bpm;

            $queue[] = [
                'id' => (string)($t['id'] ?? ''),
                'host_id' => $hostId,
                'host' => (string)($hostArr['name'] ?? ($known['name'] ?? ('Host #' . $hostId))),
                'group' => (string)($known['group'] ?? ''),
                'status' => $status,
                'image' => (string)($imageArr['name'] ?? ($known['image'] ?? 'N/A')),
                'mode_node' => $typeName . ' · ' . (string)($nodeArr['name'] ?? 'storage node'),
                'progress' => $pct,
                'speed' => $bpm !== '' ? $bpm . ' /min' : '—',
                'remaining' => (string)($t['timeRemaining'] ?? '') !== '' ? (string)$t['timeRemaining'] : ($status === 'queued' ? 'Next available' : '—'),
                'queue_message' => (string)($stateArr['name'] ?? 'Queued') . ' · created ' . self::fogDate($t['createdTime'] ?? '', '—'),
            ];
        }

        // Dokončené úlohy (historie) – nejnovější nahoře
        $completions = [];
        $completedToday = 0;
        $today = date('Y-m-d');
        $allTasks = $this->listItems('task');
        usort($allTasks, static fn(array $a, array $b): int => (int)($b['id'] ?? 0) <=> (int)($a['id'] ?? 0));
        foreach ($allTasks as $t) {
            $stateId = (int)($t['stateID'] ?? 0);
            if ($stateId < 4) {
                continue;
            }
            $checkIn = (string)($t['checkInTime'] ?? '');
            $created = (string)($t['createdTime'] ?? '');
            if (str_starts_with($created, $today) && $stateId === 4) {
                $completedToday++;
            }
            if (count($completions) >= 15) {
                continue;
            }
            $hostArr = is_array($t['host'] ?? null) ? $t['host'] : [];
            $imageArr = is_array($t['image'] ?? null) ? $t['image'] : [];
            $hid = (int)($t['hostID'] ?? 0);
            $start = strtotime($created) ?: 0;
            $end = strtotime($checkIn) ?: 0;
            $completions[] = [
                'host' => (string)($hostArr['name'] ?? ($hostById[$hid]['name'] ?? ('Host #' . $hid))),
                'operation' => self::taskTypeName($t),
                'image' => (string)($imageArr['name'] ?? '—'),
                'finished_utc' => self::fogDate($checkIn !== '' ? $checkIn : $created, '—'),
                'duration' => (string)($t['timeElapsed'] ?? '') !== '' ? (string)$t['timeElapsed'] : ($start && $end > $start ? gmdate('H:i:s', $end - $start) : '—'),
                'result' => match ($stateId) {
                    4 => 'Success',
                    5 => 'Cancelled',
                    default => 'Failed',
                },
            ];
        }

        // Naplánované úlohy
        $scheduled = $this->listItems('scheduledtask');
        $nextSched = null;
        foreach ($scheduled as $s) {
            if ((string)($s['isActive'] ?? '1') !== '1') {
                continue;
            }
            $time = (int)($s['scheduleTime'] ?? 0);
            if ((string)($s['type'] ?? '') === 'S' && $time > time() && ($nextSched === null || $time < (int)$nextSched['scheduleTime'])) {
                $nextSched = $s;
            }
        }

        $maxClients = 0;
        $nodeName = $this->serverMeta()['node'];
        foreach ($this->listItems('storagenode') as $n) {
            if ((string)($n['isMaster'] ?? '0') === '1') {
                $maxClients = (int)($n['maxClients'] ?? 0);
            }
        }
        if ($maxClients <= 0) {
            $maxClients = 10;
        }

        return [
            'snapshot_label' => 'Live · ' . date('H:i:s'),
            'stats' => [
                'active_count' => count($queue),
                'active_sub' => "{$deployingCount} in progress · {$queuedCount} queued",
                'completed_today' => $completedToday,
                'completed_sub' => 'Finished tasks today',
                'throughput' => $bpmTotal > 0 ? round($bpmTotal, 1) . ' /min' : '—',
                'throughput_sub' => 'Sum of active transfers',
                'next_batch_time' => $nextSched ? date('H:i', (int)$nextSched['scheduleTime']) : '—',
                'next_batch_sub' => $nextSched ? (string)($nextSched['name'] ?? 'Scheduled task') : 'No scheduled tasks',
            ],
            'queue' => $queue,
            'capacity' => [
                'storage_node' => $nodeName,
                'active_max_clients' => "{$deployingCount} / {$maxClients}",
                'queued_label' => $queuedCount === 1 ? '1 host' : "{$queuedCount} hosts",
                'capture_tasks' => "{$captureCount} active",
                'all_slots_in_use' => $deployingCount >= $maxClients,
                'max_clients' => $maxClients,
            ],
            'scheduled_next' => [
                'time' => $nextSched ? date('d.m. H:i', (int)$nextSched['scheduleTime']) : '—',
                'target' => $nextSched ? (string)($nextSched['name'] ?? 'Scheduled task') : 'No scheduled task',
                'meta' => $nextSched ? (string)($nextSched['description'] ?? '') : '',
                'note' => 'Hosts must be configured for network (PXE) boot. Wake-on-LAN is sent when a task is created.',
            ],
            'completions' => $completions,
            'server_meta' => $this->serverMeta(),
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

        $overview = $this->getOverviewData();
        $nodesRaw = $this->listItems('storagenode');
        $groupsRaw = $this->listItems('storagegroup');
        $imagesRaw = $this->listItems('image');
        $snapinsRaw = $this->listItems('snapin');

        $groupNameById = [];
        foreach ($groupsRaw as $gr) {
            $groupNameById[(int)($gr['id'] ?? 0)] = (string)($gr['name'] ?? 'default');
        }

        $imagesBytes = 0.0;
        $imagesPerGroup = [];
        foreach ($imagesRaw as $img) {
            $imagesBytes += self::imageSizeBytes($img);
            $sgIds = [];
            if (is_array($img['storagegroups'] ?? null)) {
                foreach ($img['storagegroups'] as $sg) {
                    $sgIds[] = is_array($sg) ? (int)($sg['id'] ?? 0) : (int)$sg;
                }
            }
            if ($sgIds === []) {
                $sgIds[] = (int)($img['storagegroupID'] ?? 1);
            }
            foreach (array_unique($sgIds) as $sid) {
                $imagesPerGroup[$sid] = ($imagesPerGroup[$sid] ?? 0) + 1;
            }
        }
        $snapinBytes = 0.0;
        foreach ($snapinsRaw as $sp) {
            $snapinBytes += (float)($sp['size'] ?? 0);
        }

        $nodes = [];
        $totalCap = 0.0;
        $totalUsed = 0.0;
        $online = 0;
        $masterDisk = null;

        foreach ($nodesRaw as $n) {
            $id = (int)($n['id'] ?? 0);
            $name = (string)($n['name'] ?? 'storage-node');
            $ip = (string)($n['ip'] ?? '');
            $isEnabled = (string)($n['isEnabled'] ?? '1') === '1';
            $isMaster = (string)($n['isMaster'] ?? '0') === '1';
            $gid = (int)($n['storagegroupID'] ?? 1);
            $path = (string)($n['path'] ?? '/images');

            $disk = $isEnabled ? $this->nodeDiskUsage($ip, $path, (string)($n['webroot'] ?? '/fog')) : null;
            if ($disk !== null) {
                $online++;
                $totalCap += $disk['total'];
                $totalUsed += $disk['used'];
                if ($isMaster && $masterDisk === null) {
                    $masterDisk = $disk;
                }
            }
            $pct = $disk !== null && $disk['total'] > 0 ? (int)round($disk['used'] / $disk['total'] * 100) : 0;

            $nodes[] = [
                'id' => $id,
                'name' => $name,
                'ip' => $ip,
                'path' => $path,
                'storagegroup_id' => $gid,
                'max_clients' => (int)($n['maxClients'] ?? 0),
                'is_master' => $isMaster,
                'is_enabled' => $isEnabled,
                'online' => $disk !== null,
                'status_label' => !$isEnabled ? 'Disabled' : ($disk !== null ? 'Online' : 'Unreachable'),
                'used_label' => $disk !== null ? self::humanBytes($disk['used']) : '—',
                'capacity_label' => $disk !== null ? 'of ' . self::humanBytes($disk['total']) . ' used' : 'disk usage unavailable',
                'percent' => $pct,
                'bar_style' => $pct >= 90 ? 'warning' : 'primary',
                'role' => $isMaster ? 'Master node' : 'Storage node',
                'storage_group' => $groupNameById[$gid] ?? 'default',
                'image_path' => $path,
                'health_label' => !$isEnabled ? 'Disabled' : ($disk === null ? 'Check node' : ($pct >= 90 ? 'Low free space' : 'Healthy')),
                'health_tone' => ($isEnabled && $disk !== null && $pct < 90) ? 'ok' : 'warn',
            ];
        }

        $storageGroupsFormatted = [];
        foreach ($groupsRaw as $gr) {
            $gid = (int)($gr['id'] ?? 0);
            $inGroup = array_values(array_filter($nodes, static fn(array $nd): bool => $nd['storagegroup_id'] === $gid));
            $master = 'None';
            foreach ($inGroup as $nd) {
                if ($nd['is_master']) {
                    $master = $nd['name'];
                }
            }
            $allOnline = $inGroup !== [] && count(array_filter($inGroup, static fn(array $nd): bool => $nd['online'])) === count($inGroup);
            $storageGroupsFormatted[] = [
                'id' => $gid,
                'name' => (string)($gr['name'] ?? 'default'),
                'master' => $master,
                'nodes_count' => count($inGroup),
                'images_count' => $imagesPerGroup[$gid] ?? 0,
                'sync_state' => $inGroup === [] ? 'No nodes' : ($allOnline ? 'All nodes online' : 'Node offline'),
                'sync_tone' => $allOnline ? 'ok' : 'warn',
            ];
        }

        $free = max(0.0, $totalCap - $totalUsed);
        $usedPct = $totalCap > 0 ? round($totalUsed / $totalCap * 100, 1) : 0;
        $gb = static fn(float $b): float => round($b / 1073741824, 1);
        $mTotal = $masterDisk['total'] ?? 0.0;
        $mUsed = $masterDisk['used'] ?? 0.0;
        $meta = $this->serverMeta();

        return [
            'counts' => $overview['counts'],
            'demo_banner' => null,
            'stats' => [
                'nodes_count' => $online . ' / ' . count($nodes),
                'nodes_sub' => $online === count($nodes) ? 'All nodes online' : (count($nodes) - $online) . ' node(s) unreachable',
                'total_used' => $totalCap > 0 ? self::humanBytes($totalUsed) : '—',
                'total_used_sub' => $totalCap > 0 ? "{$usedPct}% of " . self::humanBytes($totalCap) : 'Disk usage unavailable',
                'available_capacity' => $totalCap > 0 ? self::humanBytes($free) : '—',
                'available_sub' => 'Across ' . count($storageGroupsFormatted) . ' storage group(s)',
                'replication_status' => count($imagesRaw) . ' images',
                'replication_sub' => self::humanBytes($imagesBytes) . ' stored in images',
            ],
            'nodes' => $nodes,
            'storage_groups' => $storageGroupsFormatted,
            'services' => [
                ['name' => 'FOG API', 'status' => 'Responding', 'tone' => 'ok'],
                ['name' => 'Storage nodes online', 'status' => $online . ' / ' . count($nodes), 'tone' => $online === count($nodes) ? 'ok' : 'warn'],
                ['name' => 'Active tasks', 'status' => (string)($overview['counts']['tasks'] ?? 0), 'tone' => 'ok'],
            ],
            'services_footer' => 'Last sample · ' . date('H:i:s'),
            'disk_allocation' => [
                'title' => $meta['node'] . ' · disk allocation',
                'images_gb' => $gb($imagesBytes),
                'snapins_gb' => $gb($snapinBytes),
                'other_gb' => max(0, $gb($mUsed) - $gb($imagesBytes) - $gb($snapinBytes)),
                'free_gb' => $gb(max(0.0, $mTotal - $mUsed)),
                'total_gb' => max(1, $gb($mTotal)),
            ],
            'replication_notice' => [
                'title' => 'Storage status',
                'text' => $totalCap > 0
                    ? 'Disk usage is read from each node\'s /fog/status/freespace.php.'
                    : 'Disk usage could not be read from the storage nodes (check that the nodes are reachable from this dashboard).',
            ],
            'server_meta' => $meta,
        ];
    }

    /**
     * Zjistí volné/obsazené místo na storage nodu (stejně jako FOG dashboard).
     *
     * @return array{total: float, used: float, free: float}|null
     */
    private function nodeDiskUsage(string $ip, string $path, string $webroot = '/fog'): ?array
    {
        if ($ip === '' || !function_exists('curl_init')) {
            return null;
        }
        $scheme = parse_url($this->baseUrl, PHP_URL_SCHEME) ?: 'http';
        $webroot = '/' . trim($webroot !== '' ? $webroot : '/fog', '/');
        $url = sprintf('%s://%s%s/status/freespace.php?path=%s', $scheme, $ip, $webroot, base64_encode($path));
        $ch = curl_init($url);
        if ($ch === false) {
            return null;
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 4,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
        ]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (!is_string($body) || $code !== 200) {
            return null;
        }
        $d = json_decode($body, true);
        if (!is_array($d) || !isset($d['free'], $d['used'])) {
            return null;
        }
        $free = (float)$d['free'];
        $used = (float)$d['used'];
        return ['total' => $free + $used, 'used' => $used, 'free' => $free];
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

        $overview = $this->getOverviewData();
        $snapinsRaw = $this->listItems('snapin');
        $assocRaw = $this->listItems('snapinassociation');
        $groupsRaw = $this->listItems('group');
        $groupAssoc = $this->listItems('groupassociation');
        $sgRaw = $this->listItems('storagegroup');

        $sgMap = [];
        foreach ($sgRaw as $sg) {
            $sgMap[(int)($sg['id'] ?? 0)] = (string)($sg['name'] ?? 'default');
        }
        $hostsBySnapin = [];
        foreach ($assocRaw as $a) {
            $hostsBySnapin[(int)($a['snapinID'] ?? 0)][(int)($a['hostID'] ?? 0)] = true;
        }
        $groupMembers = [];
        foreach ($groupAssoc as $a) {
            $groupMembers[(int)($a['groupID'] ?? 0)][(int)($a['hostID'] ?? 0)] = true;
        }

        $readyCount = 0;
        $snapins = [];
        $coveredHosts = [];
        $totalBytes = 0.0;

        foreach ($snapinsRaw as $sp) {
            $id = (int)($sp['id'] ?? 0);
            $file = (string)($sp['file'] ?? '');
            $isEnabled = (string)($sp['isEnabled'] ?? '1') === '1';
            $isEnabled && $readyCount++;
            $hosts = $hostsBySnapin[$id] ?? [];
            $coveredHosts += $hosts;
            $size = (float)($sp['size'] ?? 0);
            $totalBytes += $size;

            $assignedGroups = [];
            foreach ($groupsRaw as $g) {
                $members = $groupMembers[(int)($g['id'] ?? 0)] ?? [];
                $overlap = count(array_intersect_key($members, $hosts));
                if ($overlap > 0) {
                    $assignedGroups[] = [
                        'name' => (string)($g['name'] ?? 'Group'),
                        'hosts' => $overlap,
                        'delivery' => $overlap === count($members) ? 'All members' : 'Partial',
                    ];
                }
            }

            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            $runWith = (string)($sp['runWith'] ?? '');
            $sgId = (int)($sp['storagegroupID'] ?? 0);

            $snapins[] = [
                'id' => $id,
                'name' => (string)($sp['name'] ?? 'Snapin'),
                'description' => (string)($sp['description'] ?? ''),
                'version_type' => strtoupper($ext !== '' ? $ext : 'pkg'),
                'file_size' => $size > 0 ? self::humanBytes($size) : '—',
                'assignments' => count($hosts) . ' hosts',
                'assign_count' => count($hosts),
                'updated_utc' => self::fogDate($sp['createdTime'] ?? '', '—'),
                'state' => $isEnabled ? 'Ready' : 'Draft',
                'type_family' => in_array($ext, ['msi', 'exe', 'ps1', 'bat'], true) ? $ext : 'exe',
                'installer' => $file !== '' ? $file : '—',
                'file' => $file,
                'run_with' => $runWith !== '' ? $runWith : '(direct)',
                'runWith' => $runWith,
                'runWithArgs' => (string)($sp['runWithArgs'] ?? ''),
                'reboot_after' => (string)($sp['reboot'] ?? '0') === '1' ? 'Yes' : 'No',
                'reboot' => (string)($sp['reboot'] ?? '0') === '1',
                'return_code' => '0 · Success',
                'storage_group' => $sgMap[$sgId] ?? 'default',
                'timeout' => (int)($sp['timeout'] ?? 0) > 0 ? ((int)$sp['timeout'] . ' s') : 'No timeout',
                'timeout_raw' => (int)($sp['timeout'] ?? 0),
                'arguments' => trim($runWith . ' ' . (string)($sp['runWithArgs'] ?? '') . ' ' . $file . ' ' . (string)($sp['args'] ?? '')),
                'args' => (string)($sp['args'] ?? ''),
                'assigned_groups' => $assignedGroups,
            ];
        }
        usort($snapins, static fn(array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));

        return [
            'counts' => $overview['counts'],
            'demo_banner' => null,
            'stats' => [
                'packages_count' => (string)count($snapins),
                'packages_sub' => "{$readyCount} enabled · " . (count($snapins) - $readyCount) . ' disabled',
                'host_coverage' => (string)count($coveredHosts),
                'host_coverage_sub' => 'Hosts with at least one snapin',
                'runs_today' => (string)count(array_filter($overview['active_tasks'] ?? [], static fn(array $t): bool => str_contains(strtolower((string)($t['type'] ?? '')), 'snapin'))),
                'runs_today_sub' => 'Active snapin tasks',
                'package_library' => self::humanBytes($totalBytes),
                'package_library_sub' => 'Total package size',
            ],
            'snapins' => $snapins,
            'client_note' => 'The FOG client installs assigned snapins at its next check-in (after imaging or when a snapin task is created).',
            'server_meta' => $this->serverMeta(),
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
        $printersRaw = $this->listItems('printer');
        $assocRaw = $this->listItems('printerassociation');

        $hostById = [];
        foreach ($overview['hosts'] as $h) {
            $hostById[(int)$h['id']] = $h;
        }
        $assocByPrinter = [];
        foreach ($assocRaw as $a) {
            $assocByPrinter[(int)($a['printerID'] ?? 0)][] = $a;
        }

        $printers = [];
        $assignedHosts = [];
        $groupNames = [];

        foreach ($printersRaw as $p) {
            $id = (int)($p['id'] ?? 0);
            $name = (string)($p['name'] ?? 'Printer');
            $config = (string)($p['config'] ?? 'Local');
            $ip = (string)($p['ip'] ?? '');
            $assocs = $assocByPrinter[$id] ?? [];
            $preview = [];
            $groupsOfHosts = [];
            $isDefaultAny = false;
            foreach ($assocs as $a) {
                $hid = (int)($a['hostID'] ?? 0);
                $assignedHosts[$hid] = true;
                $isDefault = (string)($a['isDefault'] ?? '0') === '1';
                $isDefaultAny = $isDefaultAny || $isDefault;
                $host = $hostById[$hid] ?? null;
                if ($host !== null) {
                    $groupsOfHosts[$host['group']] = true;
                    if (count($preview) < 8) {
                        $preview[] = ['host' => $host['name'], 'group' => $host['group'], 'status' => $isDefault ? 'Default' : 'Installed'];
                    }
                }
            }
            $groupLabel = $groupsOfHosts === [] ? 'Not assigned' : implode(', ', array_slice(array_keys($groupsOfHosts), 0, 2));
            foreach (array_keys($groupsOfHosts) as $gn) {
                $groupNames[$gn] = true;
            }

            $printers[] = [
                'id' => $id,
                'name' => $name,
                'model' => (string)($p['model'] ?? ''),
                'address_queue' => $ip !== '' ? $ip : (string)($p['port'] ?? ''),
                'assignment' => 'Assigned hosts · ' . count($assocs),
                'group_slug' => strtolower((string)preg_replace('/[^a-z0-9]+/i', '-', $groupLabel)),
                'group_names' => array_keys($groupsOfHosts),
                'type_family' => strtolower($config) === 'network' ? 'network' : 'tcpip',
                'badge_label' => $config . ' printer',
                'type_label' => $config,
                'config' => $config,
                'ip_address' => $ip !== '' ? $ip : '—',
                'ip' => $ip,
                'port_queue' => (string)($p['port'] ?? ''),
                'port' => (string)($p['port'] ?? ''),
                'assigned_group' => $groupLabel,
                'default_printer' => $isDefaultAny ? 'Yes' : 'No',
                'driver_title' => (string)($p['model'] ?? '') !== '' ? (string)$p['model'] : 'No driver model',
                'driver_path' => (string)($p['file'] ?? '') !== '' ? (string)$p['file'] : '—',
                'file' => (string)($p['file'] ?? ''),
                'configFile' => (string)($p['configFile'] ?? ''),
                'driver_arch' => (string)($p['configFile'] ?? '') !== '' ? 'Config: ' . (string)$p['configFile'] : '',
                'description' => (string)($p['description'] ?? ''),
                'host_preview' => $preview,
            ];
        }
        usort($printers, static fn(array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));

        $filters = [];
        foreach (array_keys($groupNames) as $gn) {
            $filters[] = ['slug' => strtolower((string)preg_replace('/[^a-z0-9]+/i', '-', $gn)), 'label' => $gn];
        }

        return [
            'counts' => $overview['counts'],
            'demo_banner' => null,
            'stats' => [
                'managed_printers' => (string)count($printers),
                'managed_sub' => 'Printer definitions in FOG',
                'assigned_hosts' => (string)count($assignedHosts),
                'assigned_sub' => 'Hosts with at least one printer',
                'driver_definitions' => (string)count(array_filter($printers, static fn(array $p): bool => $p['file'] !== '')),
                'driver_sub' => 'Printers with a driver file',
                'client_assignments' => (string)count($assocRaw),
                'client_sub' => 'Host ↔ printer assignments',
            ],
            'printers' => $printers,
            'groups_filter' => $filters,
            'preview_header_label' => 'Manage hosts ↗',
            'preview_note' => 'Printers are installed by the FOG client at its next check-in.',
            'server_meta' => $this->serverMeta(),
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

        $overview = $this->getOverviewData();
        $usersRaw = $this->listItems('user');

        $users = [];
        foreach ($usersRaw as $u) {
            $id = (int)($u['id'] ?? 0);
            $username = (string)($u['name'] ?? 'user');
            $display = trim((string)($u['display'] ?? ''));
            $type = (int)($u['type'] ?? 0);
            $role = $type === 1 ? 'Mobile / Read only' : 'Administrator';
            $apiEnabled = (string)($u['api'] ?? '0') === '1';
            $initials = strtoupper(substr((string)preg_replace('/[^A-Za-z]/', '', $display !== '' ? $display : $username) ?: 'US', 0, 2));

            $users[] = [
                'id' => $id,
                'username' => $username,
                'display_name' => $display !== '' ? $display : $username,
                'display' => $display,
                'type' => $type,
                'role' => $role,
                'role_slug' => $type === 1 ? 'read-only' : 'administrator',
                'last_sign_in' => 'Created ' . self::fogDate($u['createdTime'] ?? '', '—'),
                'source_ip' => $apiEnabled ? 'API enabled' : 'API disabled',
                'state' => 'Active',
                'initials' => $initials,
                'account_type' => 'FOG console account' . ($apiEnabled ? ' · API access' : ''),
                'password_changed' => 'Created by ' . (string)($u['createdBy'] ?? '—'),
                'can_disable' => count($usersRaw) > 1,
            ];
        }
        usort($users, static fn(array $a, array $b): int => strnatcasecmp($a['username'], $b['username']));

        $admins = count(array_filter($users, static fn(array $x): bool => $x['type'] !== 1));
        $readonly = count($users) - $admins;

        return [
            'counts' => $overview['counts'],
            'demo_banner' => null,
            'stats' => [
                'console_accounts' => (string)count($users),
                'console_sub' => 'FOG user accounts',
                'administrators' => (string)$admins,
                'admin_sub' => 'Full console access',
                'technicians' => (string)count(array_filter($usersRaw, static fn(array $u): bool => (string)($u['api'] ?? '0') === '1')),
                'tech_sub' => 'Accounts with API access',
                'readonly_accounts' => (string)$readonly,
                'readonly_sub' => 'Mobile / limited accounts',
            ],
            'users' => $users,
            'permissions' => [
                ['capability' => 'Inventory and reports', 'admin' => true, 'tech' => true, 'readonly' => true],
                ['capability' => 'Deploy and capture', 'admin' => true, 'tech' => true, 'readonly' => true],
                ['capability' => 'Users and configuration', 'admin' => true, 'tech' => false, 'readonly' => false],
                ['capability' => 'Storage and package editing', 'admin' => true, 'tech' => false, 'readonly' => false],
            ],
            'server_meta' => $this->serverMeta(),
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

        $overview = $this->getOverviewData();
        $images = $this->getImagesData()['images'];
        $logs = $this->listItems('imaginglog');
        $allTasks = $this->listItems('task');

        $hostById = [];
        foreach ($overview['hosts'] as $h) {
            $hostById[(int)$h['id']] = $h;
        }

        // Posledních 7 dní – počet deployů z imaging logu
        $days = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-{$i} days"));
            $days[$d] = 0;
        }
        $deployCountByImage = [];
        $durations = [];
        $history = [];
        usort($logs, static fn(array $a, array $b): int => (int)($b['id'] ?? 0) <=> (int)($a['id'] ?? 0));
        foreach ($logs as $l) {
            $start = strtotime((string)($l['start'] ?? '')) ?: 0;
            $finish = strtotime((string)($l['finish'] ?? '')) ?: 0;
            $day = $start ? date('Y-m-d', $start) : '';
            $type = strtolower((string)($l['type'] ?? ''));
            $isDeploy = !str_contains($type, 'up') && !str_contains($type, 'capture');
            if ($isDeploy && isset($days[$day])) {
                $days[$day]++;
            }
            $img = (string)($l['image'] ?? '');
            if ($isDeploy && $img !== '') {
                $deployCountByImage[$img] = ($deployCountByImage[$img] ?? 0) + 1;
            }
            if ($start && $finish > $start) {
                $durations[] = $finish - $start;
            }
            if (count($history) < 50) {
                $hid = (int)($l['hostID'] ?? 0);
                $history[] = [
                    'host' => (string)($hostById[$hid]['name'] ?? ('Host #' . $hid)),
                    'group' => (string)($hostById[$hid]['group'] ?? '—'),
                    'image' => $img !== '' ? $img : '—',
                    'completed' => $finish ? date('d.m.Y H:i', $finish) : ($start ? 'Started ' . date('d.m. H:i', $start) : '—'),
                    'duration' => $start && $finish > $start ? gmdate('H:i:s', $finish - $start) : '—',
                    'result' => $finish ? 'Success' : 'Incomplete',
                ];
            }
        }

        $success = count(array_filter($allTasks, static fn(array $t): bool => (int)($t['stateID'] ?? 0) === 4));
        $failed = count(array_filter($allTasks, static fn(array $t): bool => in_array((int)($t['stateID'] ?? 0), [5, 6, 7], true)));
        $total = $success + $failed;
        $rate = $total > 0 ? round($success / $total * 100, 1) : 0;
        $avg = $durations !== [] ? (int)round(array_sum($durations) / count($durations)) : 0;

        $max = max(1, ...array_values($days));
        $daily = [];
        foreach ($days as $d => $c) {
            $daily[] = ['label' => $d === date('Y-m-d') ? 'Today' : date('D d.m.', strtotime($d)), 'count' => $c, 'highlight' => $c === $max && $c > 0];
        }

        $hostInventory = [];
        foreach ($overview['hosts'] as $h) {
            $hostInventory[] = [
                'host' => $h['name'],
                'mac' => $h['mac'],
                'ip' => $h['ip'],
                'os' => $h['manufacturer'] . ' · ' . $h['cpu'] . ' · ' . $h['ram'],
                'image' => $h['image'],
            ];
        }

        $imageUsage = [];
        foreach ($images as $img) {
            $imageUsage[] = [
                'image' => $img['name'],
                'os' => $img['os'],
                'size' => $img['size'],
                'deployments' => $deployCountByImage[$img['name']] ?? 0,
            ];
        }

        $audit = [];
        foreach ($this->getHistory('', 30) as $h) {
            $audit[] = ['time' => $h['time'], 'actor' => $h['actor'], 'action' => $h['action'], 'target' => $h['ip']];
        }

        return [
            'counts' => $overview['counts'],
            'demo_banner' => null,
            'date_range_label' => 'Last 7 days · ' . date('d.m.', strtotime('-6 days')) . ' – ' . date('d.m.Y'),
            'stats' => [
                'deployments' => (string)array_sum($days),
                'deployments_delta' => 'Deployments in the last 7 days',
                'success_rate' => $total > 0 ? $rate . '%' : '—',
                'success_sub' => "{$success} completed · {$failed} cancelled/failed (all time)",
                'avg_deploy_time' => $avg > 0 ? gmdate('H:i:s', $avg) : '—',
                'avg_deploy_sub' => 'Average imaging duration',
                'data_transferred' => (string)count($logs),
                'data_transferred_sub' => 'Imaging log entries',
            ],
            'daily_deployments' => $daily,
            'daily_total_label' => array_sum($days) . ' deployments · 7 days',
            'outcomes' => [
                'rate_label' => $total > 0 ? $rate . '%' : '—',
                'successful' => $success,
                'failed' => $failed,
                'total_label' => $total . ' total',
                'caption' => 'All finished FOG tasks',
            ],
            'history' => $history,
            'host_inventory' => $hostInventory,
            'image_usage' => $imageUsage,
            'audit_history' => $audit,
            'quick_exports' => [
                'host_inventory_sub' => count($hostInventory) . ' hosts',
                'image_usage_sub' => count($imageUsage) . ' images',
                'task_failures_sub' => $failed . ' cancelled / failed tasks',
            ],
            'server_meta' => $this->serverMeta(),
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
        $meta = $this->serverMeta();

        if ($this->demoMode) {
            $raw = [
                ['id' => 1, 'category' => 'General Settings', 'name' => 'FOG_HOST_LOOKUP', 'value' => '1', 'description' => 'Ping hosts to determine online status.'],
                ['id' => 2, 'category' => 'General Settings', 'name' => 'FOG_DEFAULT_LOCALE', 'value' => 'en', 'description' => 'Default language of the FOG web UI.'],
                ['id' => 3, 'category' => 'FOG Boot Settings', 'name' => 'FOG_PXE_MENU_TIMEOUT', 'value' => '3', 'description' => 'Seconds before the default PXE menu entry boots.'],
                ['id' => 4, 'category' => 'FOG Boot Settings', 'name' => 'FOG_TFTP_PXE_KERNEL', 'value' => 'bzImage', 'description' => 'Kernel used for 64-bit clients.'],
                ['id' => 5, 'category' => 'FOG Boot Settings', 'name' => 'FOG_PXE_BOOT_IMAGE', 'value' => 'init.xz', 'description' => 'Init image used for 64-bit clients.'],
                ['id' => 6, 'category' => 'Multicast Settings', 'name' => 'FOG_UDPCAST_MAXWAIT', 'value' => '10', 'description' => 'Max minutes to wait for clients before starting multicast.'],
                ['id' => 7, 'category' => 'FOG Quick Registration', 'name' => 'FOG_QUICKREG_AUTOPOP', 'value' => '0', 'description' => 'Auto-populate host name during quick registration.'],
                ['id' => 8, 'category' => 'API System', 'name' => 'FOG_API_ENABLED', 'value' => '1', 'description' => 'Enable the FOG REST API.'],
            ];
        } else {
            $raw = $this->listItems('setting');
        }

        $categories = [];
        foreach ($raw as $s) {
            $cat = trim((string)($s['category'] ?? '')) ?: 'Other';
            $name = (string)($s['name'] ?? '');
            $isSecret = (bool)preg_match('/PASS|TOKEN|SECRET|KEY$/i', $name);
            $categories[$cat][] = [
                'id' => (int)($s['id'] ?? 0),
                'name' => $name,
                'value' => (string)($s['value'] ?? ''),
                'description' => trim(strip_tags((string)($s['description'] ?? ''))),
                'secret' => $isSecret,
            ];
        }
        ksort($categories, SORT_NATURAL | SORT_FLAG_CASE);

        $sections = [];
        foreach ($categories as $cat => $items) {
            usort($items, static fn(array $a, array $b): int => strcmp($a['name'], $b['name']));
            $sections[] = [
                'slug' => 'cat-' . substr(md5($cat), 0, 8),
                'label' => $cat,
                'settings' => $items,
            ];
        }

        return [
            'counts' => $this->getOverviewData()['counts'],
            'sections' => $sections,
            'settings_count' => count($raw),
            'settings_error' => $this->demoMode ? '' : $this->lastError,
            'installation' => [
                'status_badge' => $this->demoMode ? 'Demo environment' : ($this->lastError === '' ? 'Live environment' : 'Connection error'),
                'version' => $meta['version'],
                'server' => $meta['node'],
                'address' => $meta['ip'],
                'node_role' => 'Master',
                'snapshot_label' => $this->demoMode ? 'Demo data' : 'Loaded from FOG API',
                'snapshot_time' => date('d M Y · H:i:s'),
            ],
            'review_note' => 'Changes are written directly to the FOG server global settings. Export a backup before changing boot or network settings.',
            'related_docs' => [
                ['label' => 'FOG documentation', 'url' => 'https://docs.fogproject.org/'],
                ['label' => 'FOG API (REST) reference', 'url' => 'https://docs.fogproject.org/en/latest/reference/api/'],
                ['label' => 'FOG forums', 'url' => 'https://forums.fogproject.org/'],
            ],
            'server_meta' => $meta,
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
        $meta = $this->serverMeta();

        return [
            'counts' => $overview['counts'],
            'demo_banner' => [
                'badge' => 'LIVE API',
                'text' => 'Connected to FOG console · Reference guides available.',
                'meta' => 'LIVE · FOG API',
            ],
            'hero' => [
                'eyebrow' => 'FOG PROJECT · ' . $meta['version'],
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
                    'desc' => 'Set the DHCP boot server (option 66) to ' . $meta['ip'] . '. Use ipxe.efi for UEFI clients and undionly.kpxe for legacy BIOS.',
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
                'server' => $meta['node'],
                'boot_server' => $meta['ip'],
                'version' => $meta['version'],
                'inventory' => ($overview['counts']['hosts'] ?? 0) . ' hosts · ' . ($overview['counts']['groups'] ?? 0) . ' groups',
                'footnote' => 'Live data from the FOG API.',
            ],
            'network_ref' => [
                ['label' => 'Web console', 'proto' => 'TCP 80 / 443'],
                ['label' => 'TFTP boot', 'proto' => 'UDP 69'],
                ['label' => 'NFS images', 'proto' => 'TCP / UDP 2049'],
            ],
            'server_meta' => $meta,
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

        $res = $this->act('group/create', 'POST', [
            'name' => $cleanName,
            'description' => trim($description),
        ], "Skupina {$cleanName} byla vytvořena.");
        unset($res['data']);
        return $res;
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function deployGroup(int $groupId, int $imageId = 0, bool $multicast = false): array
    {
        return $this->groupTask($groupId, $multicast ? self::TASK_MULTICAST : self::TASK_DEPLOY, $imageId);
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

    // =====================================================================
    //  HTTP vrstva (FOG REST API)
    // =====================================================================

    /** @var array<string, array<string, mixed>> */
    private array $getCache = [];
    private string $lastError = '';
    private int $lastHttpCode = 0;
    private string $lastBody = '';
    private string $connectionError = '';
    private bool $serverDown = false;

    /** První chyba spojení/autentizace během požadavku (pro banner v GUI). */
    public function getConnectionError(): string
    {
        return $this->connectionError;
    }

    public function getLastError(): string
    {
        return $this->lastError;
    }

    /**
     * Pošle požadavek na FOG API. Vrací dekódovaný JSON (nebo []).
     * Úspěch/neúspěch lze zjistit přes $this->lastHttpCode / lastError.
     *
     * @param array<string, mixed>|null $data
     * @return array<string, mixed>
     */
    private function request(string $endpoint, string $method = 'GET', ?array $data = null): array
    {
        $endpoint = ltrim($endpoint, '/');
        $cacheKey = $method . ' ' . $endpoint;
        if ($method === 'GET' && $data === null && isset($this->getCache[$cacheKey])) {
            $this->lastHttpCode = 200;
            $this->lastError = '';
            return $this->getCache[$cacheKey];
        }
        if ($method !== 'GET') {
            // Po jakékoli změně zahodíme cache, aby se načetla čerstvá data.
            $this->getCache = [];
        }

        $this->lastError = '';
        $this->lastHttpCode = 0;
        $this->lastBody = '';

        if ($this->serverDown) {
            // Server už v tomto požadavku jednou neodpověděl – nečekáme znovu na timeout.
            $this->lastError = $this->connectionError;
            return [];
        }

        if (!function_exists('curl_init')) {
            $this->lastError = 'PHP rozšíření cURL není zapnuté (php.ini → extension=curl).';
            return [];
        }

        $ch = curl_init($this->baseUrl . '/fog/' . $endpoint);
        if ($ch === false) {
            $this->lastError = 'Nelze inicializovat cURL.';
            return [];
        }

        $timeout = defined('FOG_TIMEOUT') ? (int)constant('FOG_TIMEOUT') : 10;
        $verify = defined('FOG_VERIFY_SSL') && constant('FOG_VERIFY_SSL');

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => min(5, max(1, $timeout)),
            CURLOPT_TIMEOUT => max(2, $timeout),
            CURLOPT_SSL_VERIFYPEER => $verify,
            CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => [
                'fog-api-token: ' . $this->apiToken,
                'fog-user-token: ' . $this->userToken,
                'Content-Type: application/json',
                'Accept: application/json',
            ],
        ]);

        if ($data !== null) {
            $encoded = json_encode($data);
            if ($encoded !== false) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $encoded);
            }
        }

        $response = curl_exec($ch);
        $this->lastHttpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            $this->lastError = 'FOG server nedostupný (' . $this->baseUrl . '): ' . $curlErr;
            $this->serverDown = true;
            if ($this->connectionError === '') {
                $this->connectionError = $this->lastError;
            }
            return [];
        }

        $this->lastBody = (string)$response;
        $decoded = json_decode($this->lastBody, true);

        if ($this->lastHttpCode < 200 || $this->lastHttpCode >= 300) {
            $this->lastError = $this->describeHttpError($this->lastHttpCode, $decoded);
            if ($this->connectionError === '' && in_array($this->lastHttpCode, [401, 403], true)) {
                $this->connectionError = $this->lastError;
            }
            return [];
        }

        $result = is_array($decoded) ? $decoded : [];
        if ($method === 'GET' && $data === null) {
            $this->getCache[$cacheKey] = $result;
        }
        return $result;
    }

    /**
     * @param mixed $decoded
     */
    private function describeHttpError(int $code, $decoded): string
    {
        $detail = '';
        if (is_array($decoded)) {
            $detail = (string)($decoded['error'] ?? $decoded['message'] ?? $decoded['msg'] ?? '');
        } elseif (is_string($decoded)) {
            $detail = $decoded;
        }
        if ($detail === '') {
            $detail = trim(strip_tags(substr($this->lastBody, 0, 200)));
        }

        $base = match (true) {
            $code === 401, $code === 403 => 'FOG odmítl tokeny (zkontrolujte FOG_API_TOKEN, User API Token a zapnuté API)',
            $code === 404 => 'Objekt nebo endpoint nenalezen (je FOG API zapnuté a URL správná?)',
            $code === 417 => 'FOG odmítl požadavek',
            $code >= 500 => 'Chyba na FOG serveru',
            default => 'FOG API vrátilo chybu',
        };

        return $base . " (HTTP {$code})" . ($detail !== '' ? ': ' . $detail : '');
    }

    private function lastOk(): bool
    {
        return $this->lastHttpCode >= 200 && $this->lastHttpCode < 300 && $this->lastError === '';
    }

    /**
     * Seznam objektů dané třídy (host, group, image, ...).
     *
     * @return array<int, array<string, mixed>>
     */
    private function listItems(string $endpoint, ?string $key = null): array
    {
        $res = $this->request($endpoint);
        $key ??= basename($endpoint) . 's';
        $items = $res[$key] ?? null;
        if (!is_array($items)) {
            // Některé verze FOG vrací seznam přímo nebo pod jiným klíčem.
            foreach ($res as $k => $v) {
                if ($k !== 'count' && is_array($v) && array_is_list($v)) {
                    $items = $v;
                    break;
                }
            }
        }
        return is_array($items) ? array_values(array_filter($items, 'is_array')) : [];
    }

    /**
     * @param array<string, mixed>|null $data
     * @return array{ok: bool, message: string, data?: array<string, mixed>}
     */
    private function act(string $endpoint, string $method, ?array $data, string $successMsg, string $demoMsg = ''): array
    {
        if ($this->demoMode) {
            return ['ok' => true, 'message' => ($demoMsg !== '' ? $demoMsg : $successMsg) . ' (Demo režim – na server se nic neodeslalo.)'];
        }
        $res = $this->request($endpoint, $method, $data);
        if ($this->lastOk()) {
            return ['ok' => true, 'message' => $successMsg, 'data' => $res];
        }
        return ['ok' => false, 'message' => $this->lastError !== '' ? $this->lastError : 'Neznámá chyba FOG API.'];
    }

    // =====================================================================
    //  Pomocné převody hodnot z FOG
    // =====================================================================

    private static function fogDate(mixed $value, string $fallback = 'Never'): string
    {
        $s = trim((string)$value);
        if ($s === '' || str_starts_with($s, '0000-00-00')) {
            return $fallback;
        }
        $ts = strtotime($s);
        return $ts ? date('d M Y · H:i', $ts) : $s;
    }

    private static function humanBytes(float $bytes): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }
        $units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
        $i = (int)floor(log($bytes, 1024));
        $i = max(0, min($i, count($units) - 1));
        return round($bytes / (1024 ** $i), $i >= 3 ? 2 : 1) . ' ' . $units[$i];
    }

    /**
     * Velikost image – FOG ukládá "size" jako součet oddílů oddělený ":".
     */
    private static function imageSizeBytes(array $img): float
    {
        $raw = (string)($img['srvsize'] ?? '');
        if ($raw === '' || $raw === '0') {
            $raw = (string)($img['size'] ?? '0');
        }
        $sum = 0.0;
        foreach (preg_split('/[:,]/', $raw) ?: [] as $part) {
            $sum += (float)$part;
        }
        return $sum;
    }

    private static function memLabel(string $mem): string
    {
        if (preg_match('/(\d+)\s*kB/i', $mem, $m)) {
            return round(((int)$m[1]) / 1048576) . ' GB';
        }
        return $mem !== '' ? $mem : 'Unknown';
    }

    private static function hostStatusFromTask(array $task): string
    {
        $stateId = (int)($task['stateID'] ?? 0);
        return $stateId === 3 ? 'deploying' : 'queued';
    }

    private static function taskTypeName(array $task): string
    {
        $type = is_array($task['type'] ?? null) ? $task['type'] : [];
        $name = (string)($type['name'] ?? '');
        if ($name !== '') {
            return $name;
        }
        return match ((int)($task['typeID'] ?? 0)) {
            1 => 'Deploy', 2 => 'Capture', 8 => 'Multicast', 10 => 'Hardware Inventory',
            12 => 'All Snapins', 13 => 'Single Snapin', 14 => 'Wake-Up', default => 'Task',
        };
    }

    /**
     * @return array{node: string, ip: string, version: string, label: string}
     */
    public function serverMeta(): array
    {
        $ip = parse_url($this->baseUrl, PHP_URL_HOST);
        $ip = is_string($ip) && $ip !== '' ? $ip : '10.0.0.1';
        if ($this->demoMode) {
            return ['node' => 'fog-primary', 'ip' => '10.0.0.1', 'version' => 'v1.5.10', 'label' => 'ILLUSTRATIVE SNAPSHOT · NOT CONNECTED'];
        }
        $node = 'fog-server';
        foreach ($this->listItems('storagenode') as $n) {
            if ((string)($n['isMaster'] ?? '0') === '1') {
                $node = (string)($n['name'] ?? $node);
                break;
            }
        }
        $label = $this->lastError === '' ? 'LIVE FOG API · CONNECTED' : 'FOG API · CONNECTION ERROR';
        return ['node' => $node, 'ip' => $ip, 'version' => $this->serverVersion(), 'label' => $label];
    }

    private ?string $versionCache = null;

    /** Verze FOG serveru (fog/service/getversion.php), jinak „FOG API“. */
    public function serverVersion(): string
    {
        if ($this->versionCache !== null) {
            return $this->versionCache;
        }
        $this->versionCache = 'FOG API';
        if ($this->demoMode || $this->serverDown || !function_exists('curl_init')) {
            return $this->versionCache;
        }
        $ch = curl_init($this->baseUrl . '/fog/service/getversion.php');
        if ($ch === false) {
            return $this->versionCache;
        }
        $verify = defined('FOG_VERIFY_SSL') && constant('FOG_VERIFY_SSL');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 4,
            CURLOPT_SSL_VERIFYPEER => $verify,
            CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
        ]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (is_string($body) && $code === 200 && preg_match('/^\s*(\d+\.\d+(?:\.\d+)*(?:[-.][A-Za-z0-9]+)?)\s*$/', $body, $m)) {
            $this->versionCache = 'v' . $m[1];
        }
        return $this->versionCache;
    }

    // =====================================================================
    //  Test připojení a seznamy pro formuláře
    // =====================================================================

    /**
     * @return array{ok: bool, message: string}
     */
    public function testConnection(): array
    {
        if (trim($this->apiToken) === '' || trim($this->userToken) === '') {
            return ['ok' => false, 'message' => 'Chybí FOG API token nebo User API token.'];
        }
        $res = $this->request('storagegroup');
        if (!$this->lastOk()) {
            return ['ok' => false, 'message' => $this->lastError];
        }
        $hosts = $this->listItems('host');
        $count = count($this->listItems('storagegroup'));
        return [
            'ok' => true,
            'message' => 'Připojeno k FOG serveru ' . $this->baseUrl . ' – nalezeno ' . count($hosts) . ' hostů a ' . $count . ' storage skupin.',
        ];
    }

    /**
     * Seznamy objektů (id + název) pro výběrová pole ve formulářích.
     *
     * @return array<string, array<int, array{id: int, name: string}>>
     */
    public function getLists(): array
    {
        $map = static function (array $items, string $nameKey = 'name'): array {
            $out = [];
            foreach ($items as $it) {
                $id = (int)($it['id'] ?? 0);
                if ($id > 0) {
                    $out[] = ['id' => $id, 'name' => (string)($it[$nameKey] ?? ('#' . $id))];
                }
            }
            usort($out, static fn(array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
            return $out;
        };

        if ($this->demoMode) {
            $ov = $this->getDemoOverviewData();
            $hosts = array_map(static fn(array $h): array => ['id' => (int)$h['id'], 'name' => (string)$h['name']], $ov['hosts']);
            $groups = array_map(static fn(array $g): array => ['id' => (int)$g['id'], 'name' => (string)$g['name']], $this->getDemoGroupsData()['groups']);
            $images = array_map(static fn(array $i): array => ['id' => (int)$i['id'], 'name' => (string)$i['name']], $this->getDemoImagesData()['images']);
            $snapins = array_map(static fn(array $s): array => ['id' => (int)$s['id'], 'name' => (string)$s['name']], $this->getDemoSnapinsData()['snapins']);
            $printers = array_map(static fn(array $p): array => ['id' => (int)$p['id'], 'name' => (string)$p['name']], $this->getDemoPrintersData()['printers']);
            return [
                'hosts' => $hosts,
                'groups' => $groups,
                'images' => $images,
                'snapins' => $snapins,
                'printers' => $printers,
                'storagegroups' => [['id' => 1, 'name' => 'default'], ['id' => 2, 'name' => 'branch-sites']],
                'os' => self::osOptions(),
                'imagetypes' => self::imageTypeOptions(),
            ];
        }

        $os = $map($this->listItems('os'));
        $types = $map($this->listItems('imagetype'));

        return [
            'hosts' => $map($this->listItems('host')),
            'groups' => $map($this->listItems('group')),
            'images' => $map($this->listItems('image')),
            'snapins' => $map($this->listItems('snapin')),
            'printers' => $map($this->listItems('printer')),
            'storagegroups' => $map($this->listItems('storagegroup')),
            'os' => $os !== [] ? $os : self::osOptions(),
            'imagetypes' => $types !== [] ? $types : self::imageTypeOptions(),
        ];
    }

    /** @return array<int, array{id: int, name: string}> */
    private static function osOptions(): array
    {
        return [
            ['id' => 9, 'name' => 'Windows 10 / 11'],
            ['id' => 7, 'name' => 'Windows 8.1'],
            ['id' => 5, 'name' => 'Windows 7'],
            ['id' => 50, 'name' => 'Linux'],
            ['id' => 51, 'name' => 'Chromium OS'],
            ['id' => 99, 'name' => 'Other'],
        ];
    }

    /** @return array<int, array{id: int, name: string}> */
    private static function imageTypeOptions(): array
    {
        return [
            ['id' => 1, 'name' => 'Single Disk - Resizable'],
            ['id' => 2, 'name' => 'Multiple Partition Image - Single Disk (Not Resizable)'],
            ['id' => 3, 'name' => 'Multiple Partition Image - All Disks (Not Resizable)'],
            ['id' => 4, 'name' => 'Raw Image (Sector By Sector, DD, Slow)'],
        ];
    }

    // =====================================================================
    //  AKCE – hosty
    // =====================================================================

    public const TASK_DEPLOY = 1;
    public const TASK_CAPTURE = 2;
    public const TASK_MULTICAST = 8;
    public const TASK_INVENTORY = 10;
    public const TASK_ALL_SNAPINS = 12;
    public const TASK_SINGLE_SNAPIN = 13;
    public const TASK_WAKEUP = 14;

    private static function normalizeMac(string $mac): string
    {
        $hex = strtolower((string)preg_replace('/[^0-9a-fA-F]/', '', $mac));
        if (strlen($hex) !== 12) {
            return '';
        }
        return implode(':', str_split($hex, 2));
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function createHost(string $name, string $mac, int $imageId = 0, int $groupId = 0, string $description = ''): array
    {
        $name = trim($name);
        $macNorm = self::normalizeMac($mac);
        if ($name === '' || !preg_match('/^[A-Za-z0-9_-]{1,15}$/', $name)) {
            return ['ok' => false, 'message' => 'Neplatný název hosta (max. 15 znaků, jen písmena, čísla, - a _).'];
        }
        if ($macNorm === '') {
            return ['ok' => false, 'message' => 'Neplatná MAC adresa (formát 00:11:22:33:44:55).'];
        }

        $payload = [
            'name' => $name,
            'macs' => [$macNorm],
            'primac' => $macNorm,
            'description' => $description,
        ];
        if ($imageId > 0) {
            $payload['imageID'] = $imageId;
        }

        $res = $this->act('host/create', 'POST', $payload, "Host {$name} ({$macNorm}) byl zaregistrován.");
        if ($res['ok'] && !$this->demoMode && $groupId > 0) {
            $newId = (int)($res['data']['id'] ?? 0);
            if ($newId <= 0) {
                foreach ($this->listItems('host') as $h) {
                    if (strcasecmp((string)($h['name'] ?? ''), $name) === 0) {
                        $newId = (int)$h['id'];
                        break;
                    }
                }
            }
            if ($newId > 0) {
                $g = $this->assignHostsToGroup([$newId], $groupId);
                if (!$g['ok']) {
                    $res['message'] .= ' Přiřazení do skupiny selhalo: ' . $g['message'];
                }
            }
        }
        unset($res['data']);
        return $res;
    }

    /**
     * @param array<string, mixed> $fields name, ip, description, imageID, mac
     * @return array{ok: bool, message: string}
     */
    public function updateHost(int $hostId, array $fields): array
    {
        if ($hostId <= 0) {
            return ['ok' => false, 'message' => 'Chybí ID hosta.'];
        }
        $payload = [];
        foreach (['name', 'description', 'ip'] as $k) {
            if (isset($fields[$k])) {
                $payload[$k] = trim((string)$fields[$k]);
            }
        }
        if (isset($fields['imageID'])) {
            $payload['imageID'] = (int)$fields['imageID'];
        }
        if (!empty($fields['mac'])) {
            $mac = self::normalizeMac((string)$fields['mac']);
            if ($mac === '') {
                return ['ok' => false, 'message' => 'Neplatná MAC adresa.'];
            }
            $payload['primac'] = $mac;
            $payload['macs'] = [$mac];
        }
        if (isset($payload['name']) && !preg_match('/^[A-Za-z0-9_-]{1,15}$/', $payload['name'])) {
            return ['ok' => false, 'message' => 'Neplatný název hosta (max. 15 znaků, jen písmena, čísla, - a _).'];
        }
        $res = $this->act("host/{$hostId}/edit", 'PUT', $payload, 'Host byl uložen.');
        unset($res['data']);
        return $res;
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function deleteHost(int $hostId): array
    {
        $res = $this->act("host/{$hostId}/delete", 'DELETE', null, "Host #{$hostId} byl smazán.");
        unset($res['data']);
        return $res;
    }

    /**
     * Vytvoří úlohu (deploy/capture/WOL/inventura/snapin) pro hosta.
     *
     * @param array<string, mixed> $extra
     * @return array{ok: bool, message: string}
     */
    public function hostTask(int $hostId, int $taskTypeId, array $extra = []): array
    {
        if ($hostId <= 0) {
            return ['ok' => false, 'message' => 'Chybí ID hosta.'];
        }
        $label = self::taskTypeName(['typeID' => $taskTypeId]);
        $payload = array_merge(['taskTypeID' => $taskTypeId], $extra);
        $res = $this->act("host/{$hostId}/task", 'POST', $payload, "Úloha {$label} byla zařazena pro hosta #{$hostId}.");
        unset($res['data']);
        return $res;
    }

    /**
     * Nastaví hostovi image a spustí deploy/capture.
     *
     * @return array{ok: bool, message: string}
     */
    public function imageTaskForHost(int $hostId, int $imageId, string $kind, bool $wol = true, bool $shutdown = false): array
    {
        if ($imageId > 0) {
            $upd = $this->updateHost($hostId, ['imageID' => $imageId]);
            if (!$upd['ok']) {
                return ['ok' => false, 'message' => 'Nepodařilo se nastavit image hostu: ' . $upd['message']];
            }
        }
        $type = $kind === 'capture' ? self::TASK_CAPTURE : self::TASK_DEPLOY;
        return $this->hostTask($hostId, $type, ['wol' => $wol ? 1 : 0, 'shutdown' => $shutdown ? 1 : 0]);
    }

    /**
     * Hromadná akce nad více hosty.
     *
     * @param array<int, int> $hostIds
     * @return array{ok: bool, message: string}
     */
    public function bulkHostTask(array $hostIds, int $taskTypeId, int $imageId = 0): array
    {
        $okCount = 0;
        $errors = [];
        foreach (array_unique(array_filter(array_map('intval', $hostIds))) as $id) {
            $r = $taskTypeId === self::TASK_DEPLOY && $imageId > 0
                ? $this->imageTaskForHost($id, $imageId, 'deploy')
                : $this->hostTask($id, $taskTypeId, ['wol' => 1]);
            if ($r['ok']) {
                $okCount++;
            } else {
                $errors[] = "#{$id}: " . $r['message'];
            }
        }
        $label = self::taskTypeName(['typeID' => $taskTypeId]);
        $msg = "{$label}: zařazeno pro {$okCount} hostů.";
        if ($errors) {
            $msg .= ' Chyby: ' . implode(' | ', array_slice($errors, 0, 3));
        }
        if ($this->demoMode) {
            $msg .= ' (Demo režim)';
        }
        return ['ok' => $okCount > 0 || $errors === [], 'message' => $msg];
    }

    // =====================================================================
    //  AKCE – skupiny
    // =====================================================================

    /**
     * @param array<int, int> $hostIds
     * @return array{ok: bool, message: string}
     */
    public function assignHostsToGroup(array $hostIds, int $groupId): array
    {
        if ($groupId <= 0) {
            return ['ok' => false, 'message' => 'Vyberte skupinu.'];
        }
        $hostIds = array_values(array_unique(array_filter(array_map('intval', $hostIds))));
        if ($hostIds === []) {
            return ['ok' => false, 'message' => 'Nevybrali jste žádné hosty.'];
        }
        if ($this->demoMode) {
            return ['ok' => true, 'message' => count($hostIds) . ' hostů přiřazeno do skupiny #' . $groupId . ' (Demo režim).'];
        }

        $existing = [];
        foreach ($this->listItems('groupassociation') as $a) {
            $existing[(int)($a['groupID'] ?? 0) . ':' . (int)($a['hostID'] ?? 0)] = true;
        }
        $added = 0;
        foreach ($hostIds as $hid) {
            if (isset($existing[$groupId . ':' . $hid])) {
                continue;
            }
            $this->request('groupassociation/create', 'POST', ['hostID' => $hid, 'groupID' => $groupId]);
            if (!$this->lastOk()) {
                return ['ok' => false, 'message' => "Přiřazení hosta #{$hid} selhalo: " . $this->lastError];
            }
            $added++;
        }
        return ['ok' => true, 'message' => "Do skupiny přidáno {$added} hostů (" . (count($hostIds) - $added) . ' už v ní bylo).'];
    }

    /**
     * Nastaví členy skupiny přesně podle seznamu: chybějící přidá, nezaškrtnuté odebere.
     *
     * @param array<int, int> $hostIds
     * @return array{ok: bool, message: string}
     */
    public function setGroupMembers(int $groupId, array $hostIds): array
    {
        if ($groupId <= 0) {
            return ['ok' => false, 'message' => 'Vyberte skupinu.'];
        }
        $wanted = array_values(array_unique(array_filter(array_map('intval', $hostIds))));
        if ($this->demoMode) {
            return ['ok' => true, 'message' => 'Skupina má teď ' . count($wanted) . ' členů (Demo režim – na server se nic neodeslalo.)'];
        }
        $current = [];
        foreach ($this->listItems('groupassociation') as $a) {
            if ((int)($a['groupID'] ?? 0) === $groupId) {
                $current[(int)($a['hostID'] ?? 0)] = (int)($a['id'] ?? 0);
            }
        }
        $added = 0;
        $removed = 0;
        foreach ($wanted as $hid) {
            if (isset($current[$hid])) {
                continue;
            }
            $this->request('groupassociation/create', 'POST', ['hostID' => $hid, 'groupID' => $groupId]);
            if (!$this->lastOk()) {
                return ['ok' => false, 'message' => "Přidání hosta #{$hid} selhalo: " . $this->lastError];
            }
            $added++;
        }
        foreach ($current as $hid => $assocId) {
            if (in_array($hid, $wanted, true) || $assocId <= 0) {
                continue;
            }
            $this->request("groupassociation/{$assocId}/delete", 'DELETE');
            if (!$this->lastOk()) {
                return ['ok' => false, 'message' => "Odebrání hosta #{$hid} selhalo: " . $this->lastError];
            }
            $removed++;
        }
        if ($added === 0 && $removed === 0) {
            return ['ok' => true, 'message' => 'Beze změny – členové skupiny zůstávají stejní.'];
        }
        return ['ok' => true, 'message' => "Členové skupiny uloženi: přidáno {$added}, odebráno {$removed}."];
    }

    /** Odkaz do původního webového rozhraní FOG (pro věci, které dashboard nespravuje). */
    public function webUrl(string $query = ''): string
    {
        return $this->baseUrl . '/fog/management/index.php' . ($query !== '' ? '?' . $query : '');
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function removeHostFromGroup(int $hostId, int $groupId): array
    {
        if ($this->demoMode) {
            return ['ok' => true, 'message' => 'Host odebrán ze skupiny (Demo režim).'];
        }
        foreach ($this->listItems('groupassociation') as $a) {
            if ((int)($a['groupID'] ?? 0) === $groupId && (int)($a['hostID'] ?? 0) === $hostId) {
                $id = (int)$a['id'];
                return $this->act("groupassociation/{$id}/delete", 'DELETE', null, 'Host byl odebrán ze skupiny.');
            }
        }
        return ['ok' => false, 'message' => 'Host v této skupině není.'];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function updateGroup(int $groupId, string $name, string $description = ''): array
    {
        $name = trim($name);
        if ($name === '') {
            return ['ok' => false, 'message' => 'Název skupiny je povinný.'];
        }
        $res = $this->act("group/{$groupId}/edit", 'PUT', ['name' => $name, 'description' => trim($description)], "Skupina {$name} byla uložena.");
        unset($res['data']);
        return $res;
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function deleteGroup(int $groupId): array
    {
        $res = $this->act("group/{$groupId}/delete", 'DELETE', null, "Skupina #{$groupId} byla smazána (hosté zůstali zachováni).");
        unset($res['data']);
        return $res;
    }

    /**
     * Nastaví image všem členům skupiny (stejně jako FOG GUI).
     *
     * @return array{ok: bool, message: string}
     */
    public function setGroupImage(int $groupId, int $imageId): array
    {
        if ($imageId <= 0) {
            return ['ok' => false, 'message' => 'Vyberte image.'];
        }
        if ($this->demoMode) {
            return ['ok' => true, 'message' => "Image #{$imageId} nastaven všem členům skupiny (Demo režim)."];
        }
        $ids = $this->groupMemberIds($groupId);
        if ($ids === []) {
            return ['ok' => false, 'message' => 'Skupina nemá žádné členy.'];
        }
        foreach ($ids as $hid) {
            $r = $this->updateHost($hid, ['imageID' => $imageId]);
            if (!$r['ok']) {
                return ['ok' => false, 'message' => "Host #{$hid}: " . $r['message']];
            }
        }
        return ['ok' => true, 'message' => 'Image nastaven pro ' . count($ids) . ' hostů ve skupině.'];
    }

    /**
     * @return array<int, int>
     */
    private function groupMemberIds(int $groupId): array
    {
        $ids = [];
        foreach ($this->listItems('groupassociation') as $a) {
            if ((int)($a['groupID'] ?? 0) === $groupId) {
                $ids[] = (int)($a['hostID'] ?? 0);
            }
        }
        return array_values(array_filter(array_unique($ids)));
    }

    /**
     * Úloha pro celou skupinu (deploy / multicast / capture není pro skupiny).
     *
     * @return array{ok: bool, message: string}
     */
    public function groupTask(int $groupId, int $taskTypeId, int $imageId = 0): array
    {
        if ($groupId <= 0) {
            return ['ok' => false, 'message' => 'Chybí ID skupiny.'];
        }
        if ($imageId > 0) {
            $set = $this->setGroupImage($groupId, $imageId);
            if (!$set['ok']) {
                return $set;
            }
        }
        $label = self::taskTypeName(['typeID' => $taskTypeId]);
        $res = $this->act("group/{$groupId}/task", 'POST', ['taskTypeID' => $taskTypeId, 'wol' => 1], "Úloha {$label} byla spuštěna pro skupinu #{$groupId}.");
        unset($res['data']);
        return $res;
    }

    // =====================================================================
    //  AKCE – image
    // =====================================================================

    /**
     * @return array{ok: bool, message: string}
     */
    public function updateImage(int $imageId, array $fields): array
    {
        $payload = [];
        foreach (['name', 'description', 'path'] as $k) {
            if (isset($fields[$k]) && trim((string)$fields[$k]) !== '') {
                $payload[$k] = trim((string)$fields[$k]);
            }
        }
        foreach (['osID', 'imageTypeID', 'isEnabled', 'storagegroupID'] as $k) {
            if (isset($fields[$k]) && $fields[$k] !== '') {
                $payload[$k] = (int)$fields[$k];
            }
        }
        $res = $this->act("image/{$imageId}/edit", 'PUT', $payload, 'Image byl uložen.');
        unset($res['data']);
        return $res;
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function deleteImage(int $imageId): array
    {
        $res = $this->act("image/{$imageId}/delete", 'DELETE', null, "Definice image #{$imageId} byla smazána (soubory na disku zůstávají).");
        unset($res['data']);
        return $res;
    }

    // =====================================================================
    //  AKCE – úlohy
    // =====================================================================

    /**
     * @return array{ok: bool, message: string}
     */
    public function cancelTask(int $taskId): array
    {
        if ($taskId <= 0) {
            return ['ok' => false, 'message' => 'Chybí ID úlohy.'];
        }
        $res = $this->act("task/{$taskId}/cancel", 'DELETE', null, "Úloha #{$taskId} byla zrušena.");
        if (!$res['ok'] && !$this->demoMode) {
            // Starší verze FOG: DELETE /fog/task/cancel s tělem.
            $res = $this->act('task/cancel', 'DELETE', ['id' => $taskId], "Úloha #{$taskId} byla zrušena.");
        }
        unset($res['data']);
        return $res;
    }

    // =====================================================================
    //  AKCE – snapiny
    // =====================================================================

    /**
     * @param array<string, mixed> $f
     * @return array{ok: bool, message: string}
     */
    public function saveSnapin(int $snapinId, array $f): array
    {
        $name = trim((string)($f['name'] ?? ''));
        if ($snapinId === 0 && $name === '') {
            return ['ok' => false, 'message' => 'Název snapinu je povinný.'];
        }
        $payload = [];
        $map = ['name' => 'name', 'file' => 'file', 'args' => 'args', 'runWith' => 'runWith', 'runWithArgs' => 'runWithArgs', 'description' => 'description'];
        foreach ($map as $in => $out) {
            if (isset($f[$in])) {
                $payload[$out] = trim((string)$f[$in]);
            }
        }
        if (isset($f['reboot'])) {
            $payload['reboot'] = !empty($f['reboot']) && $f['reboot'] !== '0' ? 1 : 0;
        }
        if (isset($f['timeout']) && $f['timeout'] !== '') {
            $payload['timeout'] = (int)$f['timeout'];
        }
        if ($snapinId === 0) {
            $payload += ['isEnabled' => 1, 'toReplicate' => 1, 'storagegroupID' => (int)($f['storagegroupID'] ?? 1)];
            $res = $this->act('snapin/create', 'POST', $payload, "Snapin {$name} byl vytvořen. Instalační soubor nahrajte na FOG server do /opt/fog/snapins.");
        } else {
            $res = $this->act("snapin/{$snapinId}/edit", 'PUT', $payload, 'Snapin byl uložen.');
        }
        unset($res['data']);
        return $res;
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function deleteSnapin(int $snapinId): array
    {
        $res = $this->act("snapin/{$snapinId}/delete", 'DELETE', null, "Snapin #{$snapinId} byl smazán.");
        unset($res['data']);
        return $res;
    }

    /**
     * Přiřadí snapin hostům (případně všem členům skupiny) a volitelně ho hned nasadí.
     *
     * @param array<int, int> $hostIds
     * @return array{ok: bool, message: string}
     */
    public function assignSnapin(int $snapinId, array $hostIds, int $groupId = 0, bool $deployNow = false): array
    {
        if ($groupId > 0 && !$this->demoMode) {
            $hostIds = array_merge($hostIds, $this->groupMemberIds($groupId));
        }
        $hostIds = array_values(array_unique(array_filter(array_map('intval', $hostIds))));
        if ($hostIds === [] && !$this->demoMode) {
            return ['ok' => false, 'message' => 'Nevybrali jste žádné hosty (nebo je skupina prázdná).'];
        }
        if ($this->demoMode) {
            return ['ok' => true, 'message' => 'Snapin přiřazen' . ($deployNow ? ' a nasazen' : '') . ' (Demo režim).'];
        }

        $existing = [];
        foreach ($this->listItems('snapinassociation') as $a) {
            $existing[(int)($a['snapinID'] ?? 0) . ':' . (int)($a['hostID'] ?? 0)] = true;
        }
        $added = 0;
        foreach ($hostIds as $hid) {
            if (!isset($existing[$snapinId . ':' . $hid])) {
                $this->request('snapinassociation/create', 'POST', ['hostID' => $hid, 'snapinID' => $snapinId]);
                if (!$this->lastOk()) {
                    return ['ok' => false, 'message' => "Přiřazení hosta #{$hid} selhalo: " . $this->lastError];
                }
                $added++;
            }
        }
        $msg = "Snapin přiřazen {$added} novým hostům.";
        if ($deployNow) {
            $queued = 0;
            foreach ($hostIds as $hid) {
                $r = $this->hostTask($hid, self::TASK_SINGLE_SNAPIN, ['deploySnapins' => $snapinId]);
                if ($r['ok']) {
                    $queued++;
                }
            }
            $msg .= " Nasazení zařazeno pro {$queued} hostů.";
        }
        return ['ok' => true, 'message' => $msg];
    }

    // =====================================================================
    //  AKCE – tiskárny
    // =====================================================================

    /**
     * @param array<string, mixed> $f
     * @return array{ok: bool, message: string}
     */
    public function savePrinter(int $printerId, array $f): array
    {
        $name = trim((string)($f['name'] ?? ''));
        if ($printerId === 0 && $name === '') {
            return ['ok' => false, 'message' => 'Název tiskárny je povinný.'];
        }
        $payload = [];
        foreach (['name', 'ip', 'port', 'model', 'file', 'configFile', 'description'] as $k) {
            if (isset($f[$k])) {
                $payload[$k] = trim((string)$f[$k]);
            }
        }
        if (isset($f['config'])) {
            $payload['config'] = in_array($f['config'], ['Network', 'iPrint', 'Cups', 'Local'], true) ? $f['config'] : 'Local';
        }
        if ($printerId === 0) {
            $payload += ['config' => 'Local'];
            if (($payload['port'] ?? '') === '' && ($payload['ip'] ?? '') !== '') {
                $payload['port'] = 'IP_' . $payload['ip'];
            }
            $res = $this->act('printer/create', 'POST', $payload, "Tiskárna {$name} byla přidána.");
        } else {
            $res = $this->act("printer/{$printerId}/edit", 'PUT', $payload, 'Tiskárna byla uložena.');
        }
        unset($res['data']);
        return $res;
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function deletePrinter(int $printerId): array
    {
        $res = $this->act("printer/{$printerId}/delete", 'DELETE', null, "Tiskárna #{$printerId} byla smazána.");
        unset($res['data']);
        return $res;
    }

    /**
     * @param array<int, int> $hostIds
     * @return array{ok: bool, message: string}
     */
    public function assignPrinter(int $printerId, array $hostIds, int $groupId = 0, bool $isDefault = false): array
    {
        if ($groupId > 0 && !$this->demoMode) {
            $hostIds = array_merge($hostIds, $this->groupMemberIds($groupId));
        }
        $hostIds = array_values(array_unique(array_filter(array_map('intval', $hostIds))));
        if ($this->demoMode) {
            return ['ok' => true, 'message' => 'Tiskárna přiřazena hostům (Demo režim).'];
        }
        if ($hostIds === []) {
            return ['ok' => false, 'message' => 'Nevybrali jste žádné hosty (nebo je skupina prázdná).'];
        }
        $existing = [];
        foreach ($this->listItems('printerassociation') as $a) {
            $existing[(int)($a['printerID'] ?? 0) . ':' . (int)($a['hostID'] ?? 0)] = true;
        }
        $added = 0;
        foreach ($hostIds as $hid) {
            if (isset($existing[$printerId . ':' . $hid])) {
                continue;
            }
            $this->request('printerassociation/create', 'POST', ['hostID' => $hid, 'printerID' => $printerId, 'isDefault' => $isDefault ? 1 : 0]);
            if (!$this->lastOk()) {
                return ['ok' => false, 'message' => "Přiřazení hosta #{$hid} selhalo: " . $this->lastError];
            }
            $added++;
        }
        return ['ok' => true, 'message' => "Tiskárna přiřazena {$added} hostům. FOG client ji nainstaluje při příštím check-inu."];
    }

    // =====================================================================
    //  AKCE – uživatelé FOG
    // =====================================================================

    /**
     * @param array<string, mixed> $f
     * @return array{ok: bool, message: string}
     */
    public function saveUser(int $userId, array $f): array
    {
        $payload = [];
        $name = trim((string)($f['name'] ?? ''));
        if ($name !== '') {
            if (!preg_match('/^[A-Za-z0-9._@-]{3,40}$/', $name)) {
                return ['ok' => false, 'message' => 'Neplatné uživatelské jméno (3–40 znaků: písmena, čísla, . _ - @).'];
            }
            $payload['name'] = $name;
        }
        if (isset($f['display'])) {
            $payload['display'] = trim((string)$f['display']);
        }
        if (isset($f['type']) && $f['type'] !== '') {
            $payload['type'] = (int)$f['type'];
        }
        $password = (string)($f['password'] ?? '');
        if ($password !== '') {
            if (strlen($password) < 8) {
                return ['ok' => false, 'message' => 'Heslo musí mít alespoň 8 znaků.'];
            }
            $payload['password'] = $password;
        }
        if ($userId === 0) {
            if ($name === '' || $password === '') {
                return ['ok' => false, 'message' => 'Uživatelské jméno a heslo jsou povinné.'];
            }
            $res = $this->act('user/create', 'POST', $payload + ['type' => 0], "Uživatel {$name} byl vytvořen.");
        } else {
            $res = $this->act("user/{$userId}/edit", 'PUT', $payload, $password !== '' && count($payload) === 1 ? 'Heslo bylo změněno.' : 'Uživatel byl uložen.');
        }
        unset($res['data']);
        return $res;
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function deleteUser(int $userId): array
    {
        $res = $this->act("user/{$userId}/delete", 'DELETE', null, "Uživatel #{$userId} byl smazán.");
        unset($res['data']);
        return $res;
    }

    /**
     * Záznamy historie (audit) FOG – volitelně filtrované podle uživatele.
     *
     * @return array<int, array{time: string, actor: string, action: string, ip: string}>
     */
    public function getHistory(string $user = '', int $limit = 50): array
    {
        if ($this->demoMode) {
            return [
                ['time' => '24 Oct 2026 · 14:30', 'actor' => $user ?: 'admin', 'action' => 'Signed in to FOG console', 'ip' => '10.0.0.50'],
                ['time' => '24 Oct 2026 · 14:05', 'actor' => $user ?: 'admin', 'action' => 'Scheduled group deployment Computer Lab B', 'ip' => '10.0.0.50'],
                ['time' => '23 Oct 2026 · 09:12', 'actor' => $user ?: 'admin', 'action' => 'Updated image Win11-Edu-24H2', 'ip' => '10.0.0.50'],
            ];
        }
        $rows = [];
        $items = $this->listItems('history', 'historys');
        if ($items === []) {
            $items = $this->listItems('history', 'histories');
        }
        usort($items, static fn(array $a, array $b): int => (int)($b['id'] ?? 0) <=> (int)($a['id'] ?? 0));
        foreach ($items as $h) {
            $actor = (string)($h['createdBy'] ?? '');
            if ($user !== '' && strcasecmp($actor, $user) !== 0) {
                continue;
            }
            $rows[] = [
                'time' => self::fogDate($h['createdTime'] ?? '', '—'),
                'actor' => $actor,
                'action' => (string)($h['info'] ?? ''),
                'ip' => (string)($h['ip'] ?? ''),
            ];
            if (count($rows) >= $limit) {
                break;
            }
        }
        return $rows;
    }

    // =====================================================================
    //  AKCE – storage
    // =====================================================================

    /**
     * @param array<string, mixed> $f
     * @return array{ok: bool, message: string}
     */
    public function saveStorageNode(int $nodeId, array $f): array
    {
        $payload = [];
        foreach (['name', 'ip', 'path', 'ftppath', 'snapinpath', 'user', 'pass', 'interface', 'description'] as $k) {
            if (isset($f[$k]) && (string)$f[$k] !== '') {
                $payload[$k] = trim((string)$f[$k]);
            }
        }
        foreach (['storagegroupID', 'maxClients', 'bandwidth', 'isMaster', 'isEnabled'] as $k) {
            if (isset($f[$k]) && $f[$k] !== '') {
                $payload[$k] = (int)$f[$k];
            }
        }
        if ($nodeId === 0) {
            if (empty($payload['name']) || empty($payload['ip'])) {
                return ['ok' => false, 'message' => 'Název a IP adresa nodu jsou povinné.'];
            }
            $payload += [
                'path' => '/images', 'ftppath' => $payload['path'] ?? '/images', 'snapinpath' => '/opt/fog/snapins',
                'storagegroupID' => 1, 'maxClients' => 10, 'isEnabled' => 1, 'isMaster' => 0, 'interface' => 'eth0',
            ];
            $res = $this->act('storagenode/create', 'POST', $payload, "Storage node {$payload['name']} byl přidán.");
        } else {
            $res = $this->act("storagenode/{$nodeId}/edit", 'PUT', $payload, 'Storage node byl uložen.');
        }
        unset($res['data']);
        return $res;
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function deleteStorageNode(int $nodeId): array
    {
        $res = $this->act("storagenode/{$nodeId}/delete", 'DELETE', null, "Storage node #{$nodeId} byl odebrán.");
        unset($res['data']);
        return $res;
    }

    // =====================================================================
    //  AKCE – globální nastavení FOG
    // =====================================================================

    /**
     * @param array<int|string, mixed> $values id => hodnota
     * @return array{ok: bool, message: string}
     */
    public function saveSettings(array $values): array
    {
        if ($values === []) {
            return ['ok' => true, 'message' => 'Nic ke změně.'];
        }
        if ($this->demoMode) {
            return ['ok' => true, 'message' => count($values) . ' nastavení uloženo (Demo režim – na server se nic neodeslalo).'];
        }
        $saved = 0;
        foreach ($values as $id => $value) {
            $id = (int)$id;
            if ($id <= 0) {
                continue;
            }
            $this->request("setting/{$id}/edit", 'PUT', ['value' => is_bool($value) ? ($value ? '1' : '0') : (string)$value]);
            if (!$this->lastOk()) {
                return ['ok' => false, 'message' => "Uloženo {$saved}, chyba u nastavení #{$id}: " . $this->lastError];
            }
            $saved++;
        }
        return ['ok' => true, 'message' => "Uloženo {$saved} nastavení FOG serveru."];
    }

    /**
     * @return array{
     *   counts: array<string, int>,
     *   hosts: array<int, array<string, mixed>>,
     *   active_tasks: array<int, array<string, mixed>>,
     *   recent_activity: array<int, array<string, string>>
     * }
     */
    public function getOverviewData(bool $withActivity = false): array
    {
        if ($this->demoMode) {
            return $this->getDemoOverviewData();
        }

        $hostsRaw = $this->listItems('host');
        $connectionError = $this->lastError;
        $tasksRaw = $this->listItems('task/active', 'tasks');
        $imagesRaw = $this->listItems('image');
        $groupsRaw = $this->listItems('group');
        $assocRaw = $this->listItems('groupassociation');
        $snapAssocRaw = $this->listItems('snapinassociation');
        $snapinsRaw = $this->listItems('snapin');

        $groupNames = [];
        foreach ($groupsRaw as $g) {
            $groupNames[(int)($g['id'] ?? 0)] = (string)($g['name'] ?? 'Group');
        }
        $hostGroups = [];
        foreach ($assocRaw as $a) {
            $gid = (int)($a['groupID'] ?? 0);
            if (isset($groupNames[$gid])) {
                $hostGroups[(int)($a['hostID'] ?? 0)][$gid] = $groupNames[$gid];
            }
        }
        $imageNames = [];
        $imageSizes = [];
        foreach ($imagesRaw as $img) {
            $imageNames[(int)($img['id'] ?? 0)] = (string)($img['name'] ?? '');
            $imageSizes[(int)($img['id'] ?? 0)] = self::imageSizeBytes($img);
        }
        $snapinNames = [];
        foreach ($snapinsRaw as $s) {
            $snapinNames[(int)($s['id'] ?? 0)] = (string)($s['name'] ?? '');
        }
        $hostSnapins = [];
        foreach ($snapAssocRaw as $a) {
            $sid = (int)($a['snapinID'] ?? 0);
            if (isset($snapinNames[$sid])) {
                $hostSnapins[(int)($a['hostID'] ?? 0)][] = $snapinNames[$sid];
            }
        }

        /** @var array<int, array<string, mixed>> $activeTaskMap */
        $activeTaskMap = [];
        foreach ($tasksRaw as $t) {
            $activeTaskMap[(int)($t['hostID'] ?? 0)] = $t;
        }

        $hosts = [];
        $activeTasksFormatted = [];

        foreach ($hostsRaw as $h) {
            $hostId = (int)($h['id'] ?? 0);
            $status = 'idle';
            $task = $activeTaskMap[$hostId] ?? null;
            $imageId = (int)($h['imageID'] ?? 0);
            $imageInfo = is_array($h['image'] ?? null) ? $h['image'] : [];
            $imageName = (string)($h['imagename'] ?? ($imageInfo['name'] ?? ($imageNames[$imageId] ?? '')));
            if ($imageName === '') {
                $imageName = 'None';
            }

            if ($task !== null) {
                $status = self::hostStatusFromTask($task);
                $activeTasksFormatted[] = [
                    'id' => (int)($task['id'] ?? 0),
                    'host' => (string)($h['name'] ?? 'Unknown'),
                    'image' => $imageName,
                    'type' => self::taskTypeName($task),
                    'progress' => (int)($task['percent'] ?? 0),
                    'status' => $status,
                ];
            }

            $inv = is_array($h['inventory'] ?? null) ? $h['inventory'] : [];
            $groups = $hostGroups[$hostId] ?? [];
            $primaryGroup = $groups !== [] ? (string)reset($groups) : 'Ungrouped';
            $manufacturer = trim((string)($inv['sysman'] ?? '') . ' ' . (string)($inv['sysproduct'] ?? ''));
            $cpu = trim((string)($inv['cpuversion'] ?? ''));
            if ($cpu === '') {
                $cpu = (string)($inv['cpuman'] ?? '');
            }
            $storage = trim((string)($inv['hdmodel'] ?? '') . ' ' . (string)($inv['hdsize'] ?? ''));
            $size = $imageSizes[$imageId] ?? 0.0;

            $lastDeploy = self::fogDate($h['deployed'] ?? '', 'Never');
            if ($task !== null) {
                $lastDeploy = $status === 'deploying'
                    ? self::taskTypeName($task) . ' in progress (' . (int)($task['percent'] ?? 0) . '%)'
                    : self::taskTypeName($task) . ' queued';
            }

            $mac = (string)($h['primac'] ?? '');
            if ($mac === '' && is_array($h['macs'] ?? null) && $h['macs'] !== []) {
                $first = $h['macs'][0];
                $mac = is_array($first) ? (string)($first['mac'] ?? '') : (string)$first;
            }

            $hosts[] = [
                'id' => $hostId,
                'name' => (string)($h['name'] ?? 'Unknown'),
                'description' => (string)($h['description'] ?? ''),
                'ip' => (string)($h['ip'] ?? '') !== '' ? (string)$h['ip'] : '—',
                'mac' => $mac !== '' ? $mac : '—',
                'group' => $primaryGroup,
                'group_short' => $primaryGroup,
                'group_ids' => array_keys($groups),
                'groups' => array_values($groups),
                'status' => $status,
                'task_id' => $task !== null ? (int)($task['id'] ?? 0) : 0,
                'image' => $imageName,
                'image_id' => $imageId,
                'last_deploy' => $lastDeploy,
                'deploy_result' => $task !== null ? ($status === 'deploying' ? 'In progress' : 'Queued') : ($lastDeploy === 'Never' ? 'Never deployed' : 'Deployed'),
                'size_duration' => $size > 0 ? self::humanBytes($size) : '—',
                'manufacturer' => $manufacturer !== '' ? $manufacturer : 'Unknown (run inventory)',
                'cpu' => $cpu !== '' ? $cpu : 'Unknown',
                'ram' => self::memLabel((string)($inv['mem'] ?? '')),
                'storage' => $storage !== '' ? $storage : 'Unknown',
                'snapins' => $hostSnapins[$hostId] ?? [],
                'ping' => (string)($h['pingstatus'] ?? ''),
            ];
        }

        usort($hosts, static fn(array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
        if (!empty($hosts)) {
            $hosts[0]['selected'] = true;
        }

        $result = [
            'counts' => [
                'hosts' => count($hosts),
                'groups' => count($groupsRaw),
                'images' => count($imagesRaw),
                'tasks' => count($tasksRaw),
                'deploying' => count(array_filter($hosts, static fn(array $x): bool => $x['status'] === 'deploying')),
                'queued' => count(array_filter($hosts, static fn(array $x): bool => $x['status'] === 'queued')),
                'idle' => count(array_filter($hosts, static fn(array $x): bool => $x['status'] === 'idle')),
            ],
            'hosts' => $hosts,
            'group_names' => array_values($groupNames),
            'active_tasks' => $activeTasksFormatted,
            'recent_activity' => [],
            'connection_error' => $connectionError,
        ];

        if ($withActivity) {
            $result['recent_activity'] = $this->recentActivity($hosts);
        }

        return $result;
    }

    /**
     * Poslední imaging záznamy (imaginglog) pro panel "Recent activity".
     *
     * @param array<int, array<string, mixed>> $hosts
     * @return array<int, array<string, string>>
     */
    private function recentActivity(array $hosts, int $limit = 6): array
    {
        $hostNames = [];
        foreach ($hosts as $h) {
            $hostNames[(int)$h['id']] = (string)$h['name'];
        }
        $logs = $this->listItems('imaginglog');
        usort($logs, static fn(array $a, array $b): int => (int)($b['id'] ?? 0) <=> (int)($a['id'] ?? 0));
        $out = [];
        foreach (array_slice($logs, 0, $limit) as $l) {
            $type = strtolower((string)($l['type'] ?? ''));
            $isCapture = str_contains($type, 'up') || str_contains($type, 'capture');
            $finished = (string)($l['finish'] ?? '');
            $ts = strtotime((string)($l['start'] ?? ''));
            $out[] = [
                'type' => $isCapture ? 'image' : 'success',
                'title' => ($isCapture ? 'Image capture' : 'Deployment') . (str_starts_with($finished, '0000') || $finished === '' ? ' started' : ' completed'),
                'desc' => ($hostNames[(int)($l['hostID'] ?? 0)] ?? ('Host #' . (int)($l['hostID'] ?? 0))) . ' · ' . (string)($l['image'] ?? ''),
                'time' => $ts ? date('d.m. H:i', $ts) : '',
            ];
        }
        return $out;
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