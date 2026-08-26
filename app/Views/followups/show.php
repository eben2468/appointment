<?php
/**
 * @var array $followUp
 * @var array $related
 * @var array $users
 */

use App\Core\Auth;
use App\Core\Dates;
use App\Core\Url;
use App\Services\FollowUpService;
use App\Support\Ui;

$id      = (int) $followUp['id'];
$overdue = FollowUpService::isOverdue($followUp);
$done    = (string) $followUp['status'] === 'completed';
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([
            ['label' => 'Follow-ups', 'href' => '/follow-ups'],
            ['label' => \App\Core\Str::limit((string) $followUp['task'], 40)],
        ]) ?>

        <div class="row gap-2">
            <h1><?= Ui::e($followUp['task']) ?></h1>
            <?= Ui::followUpStatus($followUp) ?>
            <?= Ui::priorityBadge((string) $followUp['priority']) ?>
        </div>

        <p class="page-head__meta">
            Due <?= Ui::e(Dates::humanDate((string) $followUp['due_date'])) ?>
            <?php if ($overdue): ?>
                <span style="color:var(--danger)">
                    — <?= Ui::e(Dates::relative(Dates::utcStamp((string) $followUp['due_date'] . ' 09:00'))) ?>
                </span>
            <?php endif; ?>
            <span class="dot-sep">·</span>
            raised by <?= Ui::e(trim(($followUp['creator_first'] ?? '') . ' ' . ($followUp['creator_last'] ?? '')) ?: 'the office') ?>
        </p>
    </div>

    <div class="page-head__actions">
        <?php if (Auth::can('followups.manage')): ?>
            <a class="btn btn--secondary" href="<?= Ui::e(Url::to('/follow-ups/' . $id . '/edit')) ?>">
                <?= Ui::icon('edit') ?><span>Edit</span>
            </a>
        <?php endif; ?>
    </div>
</div>

<?php if ($overdue): ?>
    <div class="mb-3">
        <?= Ui::notice(
            'This was due on ' . Ui::e(Dates::humanDate((string) $followUp['due_date']))
            . '. Either complete it, or edit it and give a realistic new date.',
            'danger',
            'Overdue'
        ) ?>
    </div>
<?php endif; ?>

<div class="grid grid--sidebar-right">
    <div class="stack">
        <section class="card">
            <div class="card__head"><h2>The task</h2></div>
            <div class="card__body">
                <p class="lede" style="font-size:1rem"><?= Ui::e($followUp['task']) ?></p>

                <?php if (!empty($followUp['description'])): ?>
                    <div class="divider divider--soft"></div>
                    <p class="eyebrow mb-1">Detail</p>
                    <p style="white-space:pre-line"><?= Ui::e($followUp['description']) ?></p>
                <?php endif; ?>

                <?php if (!empty($followUp['notes'])): ?>
                    <div class="divider divider--soft"></div>
                    <p class="eyebrow mb-1">Progress notes</p>
                    <p class="small" style="white-space:pre-line"><?= Ui::e($followUp['notes']) ?></p>
                <?php endif; ?>
            </div>

            <?php if (Auth::can('followups.manage') && !$done): ?>
                <div class="card__foot row">
                    <?php if ((string) $followUp['status'] === 'pending'): ?>
                        <button type="button" class="btn btn--secondary btn--sm" data-action="start"
                                data-endpoint="/api/followups/<?= $id ?>/status"
                                data-payload='{"status":"in_progress"}'
                                data-confirm-title="Mark this as in progress?"
                                data-confirm-label="Start work">
                            <?= Ui::icon('activity') ?><span>Start work on this</span>
                        </button>
                    <?php endif; ?>

                    <button type="button" class="btn btn--success btn--sm" data-action="complete"
                            data-endpoint="/api/followups/<?= $id ?>/status"
                            data-payload='{"status":"completed"}'
                            data-confirm-title="Mark this follow-up completed?"
                            data-confirm-message="Whoever raised it will be told."
                            data-confirm-label="Mark completed">
                        <?= Ui::icon('check-circle') ?><span>Mark completed</span>
                    </button>

                    <button type="button" class="btn btn--ghost btn--sm" data-action="cancel-followup"
                            data-endpoint="/api/followups/<?= $id ?>/status"
                            data-payload='{"status":"cancelled"}'
                            data-confirm-title="Cancel this follow-up?"
                            data-confirm-message="It stays on the record but no longer counts as outstanding."
                            data-confirm-label="Cancel the task">
                        <?= Ui::icon('ban') ?><span>No longer needed</span>
                    </button>

                    <?php if (Auth::can('followups.manage')): ?>
                        <button type="button" class="btn btn--ghost btn--sm ml-auto" data-action="delete"
                                data-endpoint="/api/followups/<?= $id ?>/delete" data-after="redirect">
                            <?= Ui::icon('trash') ?><span>Delete</span>
                        </button>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </section>

        <?php if (count($related) > 1): ?>
            <section class="card card--flush">
                <div class="card__head">
                    <h2>Other follow-ups from the same meeting</h2>
                </div>
                <div class="table-wrap">
                    <table class="table table--compact table--responsive">
                        <thead><tr><th>Task</th><th>Owner</th><th>Due</th><th>Status</th></tr></thead>
                        <tbody>
                        <?php foreach ($related as $row): ?>
                            <?php if ((int) $row['id'] === $id) { continue; } ?>
                            <tr data-href="<?= Ui::e(Url::to('/follow-ups/' . (int) $row['id'])) ?>">
                                <td data-label="Task"><?= Ui::e($row['task']) ?></td>
                                <td data-label="Owner">
                                    <?= Ui::e(trim(($row['assignee_first'] ?? '') . ' ' . ($row['assignee_last'] ?? '')) ?: 'Unassigned') ?>
                                </td>
                                <td data-label="Due"><?= Ui::e(Dates::shortDate((string) $row['due_date'])) ?></td>
                                <td data-label="Status"><?= Ui::followUpStatus($row) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php endif; ?>
    </div>

    <div class="stack">
        <section class="card">
            <div class="card__head"><h2>Details</h2></div>
            <div class="card__body">
                <dl class="detail-list detail-list--compact">
                    <dt>Owner</dt>
                    <dd>
                        <?php if (!empty($followUp['assignee_first'])): ?>
                            <?= Ui::person(trim($followUp['assignee_first'] . ' ' . $followUp['assignee_last'])) ?>
                        <?php else: ?>
                            <span class="muted">Unassigned</span>
                        <?php endif; ?>
                    </dd>

                    <dt>Due</dt>
                    <dd><?= Ui::e(Dates::humanDate((string) $followUp['due_date'])) ?></dd>

                    <dt>Priority</dt>
                    <dd><?= Ui::e(ucfirst((string) $followUp['priority'])) ?></dd>

                    <dt>Status</dt>
                    <dd><?= Ui::followUpStatus($followUp) ?></dd>

                    <dt>Raised</dt>
                    <dd><?= Ui::e(Dates::humanStamp((string) $followUp['created_at'])) ?></dd>

                    <?php if ($followUp['completed_at'] !== null): ?>
                        <dt>Completed</dt>
                        <dd>
                            <?= Ui::e(Dates::humanStamp((string) $followUp['completed_at'])) ?>
                            <span class="cell-sub">
                                by <?= Ui::e(trim(($followUp['completer_first'] ?? '') . ' ' . ($followUp['completer_last'] ?? ''))) ?>
                            </span>
                        </dd>
                    <?php endif; ?>
                </dl>
            </div>
        </section>

        <?php if (!empty($followUp['reference'])): ?>
            <section class="card">
                <div class="card__head"><h2>Arising from</h2></div>
                <div class="card__body">
                    <?php $hidden = (int) ($followUp['is_private'] ?? 0) === 1 && !Auth::can('appointments.view_private'); ?>

                    <dl class="detail-list detail-list--compact">
                        <dt>Appointment</dt>
                        <dd>
                            <a class="reference" href="<?= Ui::e(Url::to('/appointments/' . (int) $followUp['appointment_id'])) ?>">
                                <?= Ui::e($followUp['reference']) ?>
                            </a>
                        </dd>
                        <dt>Meeting</dt>
                        <dd><?= $hidden ? '<span class="muted">Private appointment</span>' : Ui::e($followUp['appointment_title'] ?? '—') ?></dd>
                        <dt>Held</dt>
                        <dd><?= Ui::e(Dates::humanDate((string) $followUp['appointment_date'])) ?></dd>
                        <?php if (!$hidden && !empty($followUp['visitor_name'])): ?>
                            <dt>Visitor</dt>
                            <dd><?= Ui::e($followUp['visitor_name']) ?></dd>
                        <?php endif; ?>
                    </dl>

                    <a class="btn btn--secondary btn--sm btn--block mt-2"
                       href="<?= Ui::e(Url::to('/appointments/' . (int) $followUp['appointment_id'])) ?>">
                        <?= Ui::icon('arrow-right') ?><span>Open the appointment</span>
                    </a>
                </div>
            </section>
        <?php endif; ?>
    </div>
</div>
