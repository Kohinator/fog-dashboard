<?php
declare(strict_types=1);

/** @var array<string, mixed> $data */
$data = $data ?? [];

$banner = is_array($data['demo_banner'] ?? null) ? $data['demo_banner'] : [
    'badge' => 'DEMO DATA',
    'text' => 'Illustrative environment. No live server is connected.',
    'meta' => 'SNAPSHOT · 24 OCT 2026, 14:32 UTC',
];
$hero = is_array($data['hero'] ?? null) ? $data['hero'] : [
    'eyebrow' => 'FOG PROJECT · v1.5.10',
    'title' => 'From PXE boot to a ready-to-use PC.',
    'subtitle' => 'Find the workflow, setting or troubleshooting step you need.',
];
$topics = is_array($data['topics'] ?? null) ? $data['topics'] : [];
$topicsSummary = (string)($data['topics_summary'] ?? '36 articles · 8 topics');
$workflows = is_array($data['workflows'] ?? null) ? $data['workflows'] : [];
$beforeDeploy = is_array($data['before_deploy'] ?? null) ? $data['before_deploy'] : [
    'title' => 'Before you deploy',
    'text' => 'Imaging replaces data on the destination disk. Verify the selected host, assigned image and backup requirements before starting a deployment.',
];
$env = is_array($data['environment'] ?? null) ? $data['environment'] : [];
$networkRef = is_array($data['network_ref'] ?? null) ? $data['network_ref'] : [];
$serverMeta = is_array($data['server_meta'] ?? null) ? $data['server_meta'] : [
    'node' => 'fog-primary',
    'ip' => '10.0.0.1',
    'version' => 'v1.5.10',
    'label' => 'ILLUSTRATIVE SNAPSHOT · NOT CONNECTED',
];
?>
<div class="fd-page" id="docsPage">
    <?php if ($fog->isDemoMode()): ?>
    <div class="demo-banner">
        <span class="demo-tag"><?= htmlspecialchars((string)$banner['badge'], ENT_QUOTES, 'UTF-8') ?></span>
        <span><?= htmlspecialchars((string)$banner['text'], ENT_QUOTES, 'UTF-8') ?></span>
        <span class="demo-time"><?= htmlspecialchars((string)$banner['meta'], ENT_QUOTES, 'UTF-8') ?></span>
    </div>
    <?php endif; ?>

    <div class="page-header">
        <div>
            <h1 class="page-title">Documentation</h1>
            <p class="page-subtitle">Practical guides for network boot, imaging and day-to-day FOG administration.</p>
        </div>
        <div class="header-buttons">
            <a href="https://docs.fogproject.org/" target="_blank" rel="noopener noreferrer" class="btn btn-secondary">
                <span>FOG documentation ↗</span>
            </a>
        </div>
    </div>

    <div class="fd-hero">
        <div class="fd-hero-eyebrow fg-mono"><?= htmlspecialchars((string)$hero['eyebrow'], ENT_QUOTES, 'UTF-8') ?></div>
        <h2 class="fd-hero-title"><?= htmlspecialchars((string)$hero['title'], ENT_QUOTES, 'UTF-8') ?></h2>
        <p class="fd-hero-sub"><?= htmlspecialchars((string)$hero['subtitle'], ENT_QUOTES, 'UTF-8') ?></p>

        <div class="fd-search-box">
            <svg width="14" height="14" viewBox="0 0 14 14" fill="none"><path d="M12.25 12.25L9.718 9.718m1.365-3.301a4.667 4.667 0 11-9.333 0 4.667 4.667 0 019.333 0z" stroke="#94A4AD" stroke-width="1.5" stroke-linecap="round"/></svg>
            <input type="text" id="docSearchInput" placeholder="Search documentation...">
            <span class="fg-mono fd-search-caret">▾</span>
        </div>
    </div>

    <div class="fd-layout">
        <aside class="fd-topics-col">
            <div class="fd-topics-head">BROWSE TOPICS</div>
            <div class="fd-topics-list" id="docTopicsList">
                <button type="button" class="fd-topic-btn is-active" data-topic="all">All topics</button>
                <?php foreach ($topics as $t): ?>
                    <button type="button" class="fd-topic-btn" data-topic="<?= htmlspecialchars((string)($t['slug'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                        <?= htmlspecialchars((string)($t['label'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                    </button>
                <?php endforeach; ?>
            </div>
            <div class="fd-topics-foot fg-mono"><?= htmlspecialchars($topicsSummary, ENT_QUOTES, 'UTF-8') ?></div>
        </aside>

        <div class="fd-main-col">
            <div class="fd-section-bar">
                <span class="fd-section-heading">Essential workflows</span>
                <span class="fd-section-hint" id="docWorkflowCount">Start here · <?= count($workflows) ?> guides</span>
            </div>

            <div class="fd-cards-grid" id="docCardsGrid">
                <?php foreach ($workflows as $wf): ?>
                    <article class="fd-guide-card" data-topic="<?= htmlspecialchars((string)($wf['topic'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" data-search="<?= htmlspecialchars(strtolower((string)($wf['title'] ?? '') . ' ' . (string)($wf['desc'] ?? '') . ' ' . (string)($wf['tag'] ?? '')), ENT_QUOTES, 'UTF-8') ?>">
                        <div class="fd-guide-top">
                            <span class="fd-guide-icon">
                                <svg width="14" height="14" viewBox="0 0 14 14" fill="none"><path d="M2.917 1.75h5.25l2.916 2.917v7.583H2.917V1.75z" stroke="#087F79" stroke-width="1.4" stroke-linejoin="round"/></svg>
                            </span>
                            <span class="fd-read-time fg-mono"><?= htmlspecialchars((string)($wf['read_time'] ?? '5 min read'), ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                        <h3 class="fd-guide-title"><?= htmlspecialchars((string)($wf['title'] ?? ''), ENT_QUOTES, 'UTF-8') ?></h3>
                        <p class="fd-guide-desc"><?= htmlspecialchars((string)($wf['desc'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
                        <div class="fd-guide-foot">
                            <span class="fd-guide-tag fg-mono"><?= htmlspecialchars((string)($wf['tag'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                            <a href="<?= htmlspecialchars((string)($wf['url'] ?? '?page=overview'), ENT_QUOTES, 'UTF-8') ?>" class="fd-guide-link"><?= htmlspecialchars((string)($wf['link_label'] ?? ('Open ' . ucfirst((string)preg_replace('/^.*page=([a-z]+).*$/', '$1', (string)($wf['url'] ?? 'page=overview'))))), ENT_QUOTES, 'UTF-8') ?> →</a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>

            <div class="fs-notice-card">
                <div class="fs-notice-title"><?= htmlspecialchars((string)($beforeDeploy['title'] ?? 'Before you deploy'), ENT_QUOTES, 'UTF-8') ?></div>
                <p class="fs-notice-text"><?= htmlspecialchars((string)($beforeDeploy['text'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
            </div>
        </div>

        <aside class="fd-side-col">
            <div class="card">
                <div class="card-header">
                    <span class="card-title"><?= $fog->isDemoMode() ? 'Your demo environment' : 'Your FOG server' ?></span>
                </div>
                <div class="fc-side-body">
                    <div class="fc-side-kv">
                        <div class="fc-side-row"><span>Server</span><strong class="fg-mono"><?= htmlspecialchars((string)($env['server'] ?? 'fog-primary'), ENT_QUOTES, 'UTF-8') ?></strong></div>
                        <div class="fc-side-row"><span>Boot server</span><strong class="fg-mono"><?= htmlspecialchars((string)($env['boot_server'] ?? '10.0.0.1'), ENT_QUOTES, 'UTF-8') ?></strong></div>
                        <div class="fc-side-row"><span>Version</span><strong class="fg-mono"><?= htmlspecialchars((string)($env['version'] ?? 'v1.5.10'), ENT_QUOTES, 'UTF-8') ?></strong></div>
                        <div class="fc-side-row"><span>Inventory</span><strong class="fg-mono"><?= htmlspecialchars((string)($env['inventory'] ?? '248 hosts · 12 groups'), ENT_QUOTES, 'UTF-8') ?></strong></div>
                    </div>
                    <div class="fc-side-foot"><?= htmlspecialchars((string)($env['footnote'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <span class="card-title">Network quick reference</span>
                </div>
                <div class="fc-side-body">
                    <div class="fc-side-kv">
                        <?php foreach ($networkRef as $nr): ?>
                            <div class="fc-side-row">
                                <span><?= htmlspecialchars((string)($nr['label'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
                                <strong class="fg-mono"><?= htmlspecialchars((string)($nr['proto'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="fc-side-foot">Additional RPC ports may be required. See the network setup guide.</div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <span class="card-title">Need a second opinion?</span>
                </div>
                <div class="fc-links-body">
                    <div class="fc-links-foot">Search community solutions and include your FOG version, client type and task log when asking for help.</div>
                    <a href="https://forums.fogproject.org/" target="_blank" rel="noopener noreferrer" class="fc-doc-link">FOG community forums ↗</a>
                    <a href="https://github.com/FOGProject/fogproject/releases" target="_blank" rel="noopener noreferrer" class="fc-doc-link">FOG release notes ↗</a>
                </div>
            </div>
        </aside>
    </div>

    <div class="tasks-footer-meta">
        <span><?= htmlspecialchars((string)($serverMeta['node'] ?? 'fog-primary'), ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars((string)($serverMeta['ip'] ?? '10.0.0.1'), ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars((string)($serverMeta['version'] ?? 'v1.5.10'), ENT_QUOTES, 'UTF-8') ?></span>
        <span><?= htmlspecialchars((string)($serverMeta['label'] ?? 'ILLUSTRATIVE SNAPSHOT · NOT CONNECTED'), ENT_QUOTES, 'UTF-8') ?></span>
    </div>
</div>

<script>
(function() {
    const searchInput = document.getElementById('docSearchInput');
    const topicButtons = document.querySelectorAll('.fd-topic-btn');
    const cards = document.querySelectorAll('.fd-guide-card');
    const countLabel = document.getElementById('docWorkflowCount');
    let activeTopic = 'all';

    function applyFilter() {
        const q = (searchInput?.value || '').trim().toLowerCase();
        let visible = 0;

        cards.forEach((card) => {
            const t = card.getAttribute('data-topic') || '';
            const s = card.getAttribute('data-search') || '';
            const matchTopic = activeTopic === 'all' || t === activeTopic;
            const matchSearch = !q || s.includes(q);
            const show = matchTopic && matchSearch;
            card.hidden = !show;
            if (show) visible++;
        });

        if (countLabel) {
            countLabel.textContent = `Start here · ${visible} guides`;
        }
    }

    topicButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            activeTopic = btn.getAttribute('data-topic') || 'all';
            topicButtons.forEach((b) => b.classList.toggle('is-active', b === btn));
            applyFilter();
        });
    });

    searchInput?.addEventListener('input', applyFilter);
})();
</script>