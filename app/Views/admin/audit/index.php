<?php
/**
 * @var array $rows
 * @var array $meta
 * @var array $filters
 * @var array $query
 * @var array $modules
 * @var array $actions
 * @var array $users
 * @var array $summary
 * @var int   $today
 * @var int   $retention
 */

use App\Core\Dates;
use App\Core\Str;
use App\Core\Url;
use App\Support\Ui;
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([
            ['label' => 'Administration', 'href' => '/admin'],
            ['label' => 'Activity log'],
        ]) ?>
        <h1>Activity log</h1>
        <p class="page-head__meta">
            Append-only. Nothing in this system edits or deletes an entry; they are removed only when they pass the
            <?= (int) $retention ?>-day retention period.
        </p>
    </div>

    <div class="page-head__actions">
        <div class="dropdown">
            <button type="button" class="btn btn--secondary" data-dropdown-toggle aria-expanded="false">
                <?= Ui::icon('download') ?><span>Export</span><?= Ui::icon('chevron-down') ?>
            </button>
            <div class="dropdown__panel">
                <div class="dropdown__label">With the current filters</div>
                <a class="menu-item" href="<?= Ui::e(Url::to('/admin/audit/export', array_merge($query, ['format' => 'xlsx']))) ?>">
                    <?= Ui::icon('table') ?><span>Excel workbook</span>
                </a>
                <a class="menu-item" href="<?= Ui::e(Url::to('/admin/audit/export', array_merge($query, ['format' => 'csv']))) ?>">
                    <?= Ui::icon('file-text') ?><span>CSV</span>
                </a>
            </div>
        </div>
    </div>
</div>

<div class="stack">
    <section class="stat-row">
        <div class="stat">
            <span class="stat__label"><?= Ui::icon('history') ?>Entries</span>
            <span class="stat__value"><?= number_format((int) ($summary['total'] ?? 0)) ?></span>
        </div>
        <div class="stat stat--info">
            <span class="stat__label"><?= Ui::icon('activity') ?>Today</span>
            <span class="stat__value"><?= number_format($today) ?></span>
        </div>
        <div class="stat stat--muted">
            <span class="stat__label"><?= Ui::icon('users') ?>People recorded</span>
            <span class="stat__value"><?= (int) ($summary['people'] ?? 0) ?></span>
        </div>
        <div class="stat stat--gold">
            <span class="stat__label"><?= Ui::icon('calendar') ?>Earliest entry</span>
            <span class="stat__value" style="font-size:1.05rem">
                <?= empty($summary['earliest']) ? '—' : Ui::e(Dates::shortDate(substr((string) $summary['earliest'], 0, 10))) ?>
            </span>
        </div>
    </section>

    <div class="card card--flush">
        <form class="toolbar" method="get" action="<?= Ui::e(Url::to('/admin/audit')) ?>">
            <div class="toolbar__search">
                <?= Ui::icon('search') ?>
                <label class="sr-only" for="a-search">Search the log</label>
                <input class="input" type="search" id="a-search" name="search" data-autosubmit
                       value="<?= Ui::e($filters['search'] ?? '') ?>"
                       placeholder="Description, person or record…">
            </div>

            <div class="toolbar__group">
                <label class="sr-only" for="a-module">Module</label>
                <select class="select" id="a-module" name="module" data-autosubmit>
                    <option value="">Any module</option>
                    <?php foreach ($modules as $module): ?>
                        <option value="<?= Ui::e($module) ?>" <?= ($filters['module'] ?? '') === $module ? 'selected' : '' ?>>
                            <?= Ui::e($module) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label class="sr-only" for="a-action">Action</label>
                <select class="select" id="a-action" name="action" data-autosubmit>
                    <option value="">Any action</option>
                    <?php foreach ($actions as $action): ?>
                        <option value="<?= Ui::e($action) ?>" <?= ($filters['action'] ?? '') === $action ? 'selected' : '' ?>>
                            <?= Ui::e(str_replace('_', ' ', $action)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label class="sr-only" for="a-user">Person</label>
                <select class="select" id="a-user" name="user_id" data-autosubmit>
                    <option value="">Anyone</option>
                    <?php foreach ($users as $user): ?>
                        <option value="<?= (int) $user['id'] ?>"
                                <?= (string) ($filters['user_id'] ?? '') === (string) $user['id'] ? 'selected' : '' ?>>
                            <?= Ui::e($user['first_name'] . ' ' . $user['last_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="toolbar__spacer"></div>

            <div class="toolbar__group">
                <label class="sr-only" for="a-from">From</label>
                <input class="input" type="date" id="a-from" name="from" data-autosubmit
                       value="<?= Ui::e($filters['from'] ?? '') ?>" title="From date">
                <label class="sr-only" for="a-to">To</label>
                <input class="input" type="date" id="a-to" name="to" data-autosubmit
                       value="<?= Ui::e($filters['to'] ?? '') ?>" title="To date">
            </div>
        </form>

        <?php if ($rows === []): ?>
            <?= Ui::empty(
                'Nothing matches those filters',
                'Try widening the dates, or clearing a filter.',
                'history',
                '<a class="btn btn--secondary btn--sm" href="' . Ui::e(Url::to('/admin/audit')) . '">Clear the filters</a>'
            ) ?>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table table--responsive">
                    <thead>
                        <tr><th>When</th><th>Who</th><th>What happened</th><th>Module</th><th>From</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <td data-label="When">
                                <span class="cell-primary"><?= Ui::e(Dates::humanStamp((string) $row['created_at'])) ?></span>
                                <span class="cell-sub"><?= Ui::e(Dates::relative((string) $row['created_at'])) ?></span>
                            </td>

                            <td data-label="Who">
                                <?php if ($row['user_id'] !== null): ?>
                                    <a class="cell-link" href="<?= Ui::e(Url::to('/admin/users/' . (int) $row['user_id'])) ?>">
                                        <?= Ui::e($row['user_name']) ?>
                                    </a>
                                <?php else: ?>
                                    <span class="cell-primary"><?= Ui::e($row['user_name']) ?></span>
                                <?php endif; ?>
                                <?php if (!empty($row['user_role'])): ?>
                                    <span class="cell-sub"><?= Ui::e($row['user_role']) ?></span>
                                <?php endif; ?>
                            </td>

                            <td class="is-stacked" data-label="What happened">
                                <span><?= Ui::e($row['description']) ?></span>
                                <?php if (!empty($row['record_type'])): ?>
                                    <span class="cell-sub">
                                        <?= Ui::e($row['record_type']) ?>
                                        <?= $row['record_id'] !== null ? '#' . (int) $row['record_id'] : '' ?>
                                        <?php if (!empty($row['before_json']) || !empty($row['after_json'])): ?>
                                            <button type="button" class="copy-btn" data-show-changes="<?= (int) $row['id'] ?>">
                                                <?= Ui::icon('list') ?><span>See what changed</span>
                                            </button>
                                        <?php endif; ?>
                                    </span>
                                <?php endif; ?>

                                <?php if (!empty($row['before_json']) || !empty($row['after_json'])): ?>
                                    <div class="hidden mt-1" id="changes-<?= (int) $row['id'] ?>">
                                        <div class="row" style="gap:.8rem;align-items:flex-start">
                                            <?php if (!empty($row['before_json'])): ?>
                                                <div class="flex-1">
                                                    <span class="eyebrow">Before</span>
                                                    <pre class="mono tiny" style="white-space:pre-wrap;background:var(--surface-3);
                                                         border:1px solid var(--line);border-radius:var(--r-sm);padding:.5rem;margin:.2rem 0 0"><?= Ui::e(
                                                        json_encode(json_decode((string) $row['before_json'], true), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: (string) $row['before_json']
                                                    ) ?></pre>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (!empty($row['after_json'])): ?>
                                                <div class="flex-1">
                                                    <span class="eyebrow">After</span>
                                                    <pre class="mono tiny" style="white-space:pre-wrap;background:var(--surface-3);
                                                         border:1px solid var(--line);border-radius:var(--r-sm);padding:.5rem;margin:.2rem 0 0"><?= Ui::e(
                                                        json_encode(json_decode((string) $row['after_json'], true), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: (string) $row['after_json']
                                                    ) ?></pre>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </td>

                            <td data-label="Module">
                                <?= Ui::badge((string) $row['module'], 'ghost') ?>
                                <span class="cell-sub"><?= Ui::e(str_replace('_', ' ', (string) $row['action'])) ?></span>
                            </td>

                            <td data-label="From">
                                <span class="mono small"><?= Ui::e($row['ip_address'] ?? '—') ?></span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?= Ui::pagination($meta, $query) ?>
        <?php endif; ?>
    </div>

    <?= Ui::notice(
        'Entries record the acting person\'s name as text, so the history stays readable even after an account is '
        . 'removed. Passwords, tokens and other secrets are replaced with "[redacted]" before anything is written.',
        'info',
        'How the log is kept'
    ) ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-show-changes]').forEach(function (button) {
        button.addEventListener('click', function () {
            var box = document.getElementById('changes-' + button.dataset.showChanges);
            if (!box) return;

            var hidden = box.classList.toggle('hidden');
            button.querySelector('span').textContent = hidden ? 'See what changed' : 'Hide the detail';
        });
    });
});
</script>
