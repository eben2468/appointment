<?php
/**
 * @var array $rows
 * @var array $meta
 * @var array $filters
 * @var array $query
 * @var array $counts
 * @var array $mine
 * @var array $users
 */

use App\Core\Auth;
use App\Core\Dates;
use App\Core\Url;
use App\Services\FollowUpService;
use App\Support\Ui;

$status = $filters['status'] ?? 'open';
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([['label' => 'Follow-ups']]) ?>
        <h1>Follow-ups</h1>
        <p class="page-head__meta">
            What has to happen after the meetings.
            <?php if ($counts['overdue'] > 0): ?>
                <strong style="color:var(--danger)"><?= (int) $counts['overdue'] ?> overdue.</strong>
            <?php elseif ($counts['due_today'] > 0): ?>
                <strong><?= (int) $counts['due_today'] ?> due today.</strong>
            <?php else: ?>
                Nothing overdue.
            <?php endif; ?>
        </p>
    </div>

    <div class="page-head__actions">
        <?php if (Auth::can('followups.manage')): ?>
            <a class="btn btn--primary" href="<?= Ui::e(Url::to('/follow-ups/new')) ?>">
                <?= Ui::icon('plus') ?><span>New follow-up</span>
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="stack">
    <section class="stat-row">
        <a class="stat <?= $counts['overdue'] > 0 ? 'stat--danger' : 'stat--muted' ?>"
           href="<?= Ui::e(Url::to('/follow-ups', ['status' => 'overdue'])) ?>">
            <span class="stat__label"><?= Ui::icon('alert-circle') ?>Overdue</span>
            <span class="stat__value"><?= (int) $counts['overdue'] ?></span>
        </a>
        <a class="stat stat--warn" href="<?= Ui::e(Url::to('/follow-ups', ['status' => 'due_today'])) ?>">
            <span class="stat__label"><?= Ui::icon('clock') ?>Due today</span>
            <span class="stat__value"><?= (int) $counts['due_today'] ?></span>
        </a>
        <a class="stat" href="<?= Ui::e(Url::to('/follow-ups', ['status' => 'pending'])) ?>">
            <span class="stat__label"><?= Ui::icon('inbox') ?>Not started</span>
            <span class="stat__value"><?= (int) $counts['pending'] ?></span>
        </a>
        <a class="stat stat--info" href="<?= Ui::e(Url::to('/follow-ups', ['status' => 'in_progress'])) ?>">
            <span class="stat__label"><?= Ui::icon('activity') ?>In progress</span>
            <span class="stat__value"><?= (int) $counts['in_progress'] ?></span>
        </a>
        <a class="stat stat--ok" href="<?= Ui::e(Url::to('/follow-ups', ['assigned_to' => Auth::id(), 'status' => 'open'])) ?>">
            <span class="stat__label"><?= Ui::icon('user-check') ?>Mine, open</span>
            <span class="stat__value"><?= (int) ($mine['pending'] + $mine['in_progress']) ?></span>
            <?php if ($mine['overdue'] > 0): ?>
                <span class="stat__note"><strong><?= (int) $mine['overdue'] ?></strong> overdue</span>
            <?php endif; ?>
        </a>
    </section>

    <div class="card card--flush">
        <?= Ui::tabs([
            ['label' => 'Open', 'href' => '/follow-ups?status=open', 'active' => $status === 'open'],
            ['label' => 'Overdue', 'href' => '/follow-ups?status=overdue', 'icon' => 'alert-circle',
             'active' => $status === 'overdue', 'count' => $counts['overdue']],
            ['label' => 'Completed', 'href' => '/follow-ups?status=completed', 'icon' => 'check-circle',
             'active' => $status === 'completed'],
            ['label' => 'Everything', 'href' => '/follow-ups?status=all', 'active' => $status === 'all'],
        ]) ?>

        <form class="toolbar" method="get" action="<?= Ui::e(Url::to('/follow-ups')) ?>">
            <input type="hidden" name="status" value="<?= Ui::e($status) ?>">

            <div class="toolbar__search">
                <?= Ui::icon('search') ?>
                <label class="sr-only" for="fu-search">Search follow-ups</label>
                <input class="input" type="search" id="fu-search" name="search" data-autosubmit
                       value="<?= Ui::e($filters['search'] ?? '') ?>" placeholder="Task, appointment or visitor…">
            </div>

            <div class="toolbar__group">
                <label class="sr-only" for="fu-owner">Owner</label>
                <select class="select" id="fu-owner" name="assigned_to" data-autosubmit>
                    <option value="">Anyone</option>
                    <?php foreach ($users as $user): ?>
                        <option value="<?= (int) $user['id'] ?>"
                                <?= (string) ($filters['assigned_to'] ?? '') === (string) $user['id'] ? 'selected' : '' ?>>
                            <?= Ui::e($user['first_name'] . ' ' . $user['last_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label class="sr-only" for="fu-priority">Priority</label>
                <select class="select" id="fu-priority" name="priority" data-autosubmit>
                    <option value="">Any priority</option>
                    <?php foreach (['urgent' => 'Urgent', 'high' => 'High', 'normal' => 'Normal', 'low' => 'Low'] as $v => $l): ?>
                        <option value="<?= Ui::e($v) ?>" <?= ($filters['priority'] ?? '') === $v ? 'selected' : '' ?>>
                            <?= Ui::e($l) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="toolbar__spacer"></div>

            <div class="toolbar__group">
                <label class="sr-only" for="fu-sort">Order</label>
                <select class="select" id="fu-sort" name="sort" data-autosubmit>
                    <option value="due" <?= ($filters['sort'] ?? 'due') === 'due' ? 'selected' : '' ?>>By due date</option>
                    <option value="priority" <?= ($filters['sort'] ?? '') === 'priority' ? 'selected' : '' ?>>By priority</option>
                    <option value="created" <?= ($filters['sort'] ?? '') === 'created' ? 'selected' : '' ?>>Newest first</option>
                </select>
            </div>
        </form>

        <?php if ($rows === []): ?>
            <?= Ui::empty(
                match ($status) {
                    'overdue'   => 'Nothing is overdue',
                    'completed' => 'Nothing completed yet',
                    default     => 'No open follow-ups',
                },
                match ($status) {
                    'overdue'   => 'Everything due has been dealt with.',
                    'completed' => 'Completed tasks are kept here for the record.',
                    default     => 'Follow-ups are created from an appointment once the Vice-Chancellor has met '
                        . 'somebody and something needs doing.',
                },
                $status === 'overdue' ? 'check-circle' : 'clipboard-check'
            ) ?>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table table--responsive">
                    <thead>
                        <tr>
                            <th>Task</th><th>Arising from</th><th>Owner</th>
                            <th>Due</th><th>Priority</th><th>Status</th>
                            <th><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rows as $row): ?>
                        <?php $overdue = FollowUpService::isOverdue($row); ?>
                        <tr data-href="<?= Ui::e(Url::to('/follow-ups/' . (int) $row['id'])) ?>"
                            class="<?= $overdue ? 'is-urgent' : ((string) $row['priority'] === 'high' ? 'is-flagged' : '') ?>
                                   <?= (string) $row['status'] === 'completed' ? 'is-muted' : '' ?>">
                            <td class="is-stacked" data-label="Task">
                                <span class="cell-primary"><?= Ui::e($row['task']) ?></span>
                                <?php if (!empty($row['description'])): ?>
                                    <span class="cell-sub clamp-2"><?= Ui::e(\App\Core\Str::limit((string) $row['description'], 110)) ?></span>
                                <?php endif; ?>
                            </td>

                            <td data-label="Arising from">
                                <?php if (!empty($row['reference'])): ?>
                                    <?php $hidden = (int) ($row['is_private'] ?? 0) === 1 && !Auth::can('appointments.view_private'); ?>
                                    <a class="reference" href="<?= Ui::e(Url::to('/appointments/' . (int) $row['appointment_id'])) ?>">
                                        <?= Ui::e($row['reference']) ?>
                                    </a>
                                    <span class="cell-sub">
                                        <?= $hidden ? 'Private appointment' : Ui::e($row['visitor_name'] ?? $row['appointment_title'] ?? '') ?>
                                    </span>
                                <?php else: ?>
                                    <span class="muted">Standalone task</span>
                                <?php endif; ?>
                            </td>

                            <td data-label="Owner">
                                <?= Ui::e(trim(($row['assignee_first'] ?? '') . ' ' . ($row['assignee_last'] ?? '')) ?: 'Unassigned') ?>
                            </td>

                            <td data-label="Due">
                                <span class="<?= $overdue ? 'strong' : '' ?>" <?= $overdue ? 'style="color:var(--danger)"' : '' ?>>
                                    <?= Ui::e(Dates::shortDate((string) $row['due_date'])) ?>
                                </span>
                                <?php if ($overdue): ?>
                                    <span class="cell-sub" style="color:var(--danger)">
                                        <?= Ui::e(Dates::relative(Dates::utcStamp((string) $row['due_date'] . ' 09:00'))) ?>
                                    </span>
                                <?php endif; ?>
                            </td>

                            <td data-label="Priority"><?= Ui::priorityBadge((string) $row['priority']) ?: '—' ?></td>
                            <td data-label="Status"><?= Ui::followUpStatus($row) ?></td>

                            <td class="is-actions" data-label="">
                                <div class="row-actions">
                                    <a class="icon-btn" href="<?= Ui::e(Url::to('/follow-ups/' . (int) $row['id'])) ?>"
                                       title="Open" aria-label="Open"><?= Ui::icon('eye') ?></a>

                                    <?php if (Auth::can('followups.manage') && (string) $row['status'] !== 'completed'): ?>
                                        <?php if ((string) $row['status'] === 'pending'): ?>
                                            <button type="button" class="icon-btn" title="Start work"
                                                    data-action="start"
                                                    data-endpoint="/api/followups/<?= (int) $row['id'] ?>/status"
                                                    data-payload='{"status":"in_progress"}'
                                                    data-confirm-title="Mark this as in progress?"
                                                    data-confirm-label="Start work">
                                                <?= Ui::icon('activity') ?>
                                            </button>
                                        <?php endif; ?>

                                        <button type="button" class="icon-btn" title="Mark completed"
                                                data-action="complete"
                                                data-endpoint="/api/followups/<?= (int) $row['id'] ?>/status"
                                                data-payload='{"status":"completed"}'
                                                data-confirm-title="Mark this follow-up completed?"
                                                data-confirm-label="Mark completed">
                                            <?= Ui::icon('check') ?>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?= Ui::pagination($meta, $query) ?>
        <?php endif; ?>
    </div>
</div>
