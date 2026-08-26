<?php
/**
 * @var array $visitor
 * @var array $statistics
 * @var array $appointments
 * @var array $notes
 * @var array $followUps
 * @var array $waiting
 */

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Dates;
use App\Core\Url;
use App\Support\Ui;

$id = (int) $visitor['id'];
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([
            ['label' => 'Visitors', 'href' => '/visitors'],
            ['label' => (string) $visitor['full_name']],
        ]) ?>

        <div class="row gap-2">
            <h1><?= Ui::e($visitor['full_name']) ?></h1>
            <?php if ((int) $visitor['is_vip'] === 1): ?><?= Ui::badge('Priority visitor', 'gold', 'star') ?><?php endif; ?>
            <?php if ((int) $visitor['is_blacklisted'] === 1): ?><?= Ui::badge('Blocked', 'danger', 'ban') ?><?php endif; ?>
        </div>

        <p class="page-head__meta">
            <?= Ui::e(trim(($visitor['position'] ?? '') . ($visitor['organization'] !== null ? ', ' . $visitor['organization'] : ''), ', ')
                ?: 'No organisation recorded') ?>
            <span class="dot-sep">·</span>
            on the register since <?= Ui::e(Dates::shortDate(substr((string) $visitor['created_at'], 0, 10))) ?>
        </p>
    </div>

    <div class="page-head__actions">
        <?php if (Auth::can('appointments.create')): ?>
            <a class="btn btn--primary" href="<?= Ui::e(Url::to('/appointments/new', ['visitor_id' => $id])) ?>">
                <?= Ui::icon('calendar-plus') ?><span>Book an appointment</span>
            </a>
        <?php endif; ?>

        <?php if (Auth::can('visitors.manage')): ?>
            <a class="btn btn--secondary" href="<?= Ui::e(Url::to('/visitors/' . $id . '/edit')) ?>">
                <?= Ui::icon('edit') ?><span>Edit</span>
            </a>
        <?php endif; ?>
    </div>
</div>

<?php if ((int) $visitor['is_blacklisted'] === 1): ?>
    <div class="mb-3">
        <?= Ui::notice(
            'This visitor is blocked. Requests submitted in their name through the public portal are refused, '
            . 'and they are directed to telephone the office instead.',
            'danger',
            'Blocked from online requests'
        ) ?>
    </div>
<?php endif; ?>

<div class="stack">
    <section class="stat-row">
        <div class="stat">
            <span class="stat__label"><?= Ui::icon('calendar') ?>Total requests</span>
            <span class="stat__value"><?= (int) $statistics['total'] ?></span>
        </div>
        <div class="stat stat--ok">
            <span class="stat__label"><?= Ui::icon('check-circle') ?>Meetings held</span>
            <span class="stat__value"><?= (int) $statistics['completed'] ?></span>
        </div>
        <div class="stat <?= $statistics['upcoming'] > 0 ? 'stat--info' : 'stat--muted' ?>">
            <span class="stat__label"><?= Ui::icon('calendar-check') ?>Upcoming</span>
            <span class="stat__value"><?= (int) $statistics['upcoming'] ?></span>
            <?php if ($statistics['next_visit'] !== null): ?>
                <span class="stat__note">
                    next <strong><?= Ui::e(Dates::shortDate((string) $statistics['next_visit']['appointment_date'])) ?></strong>
                </span>
            <?php endif; ?>
        </div>
        <div class="stat <?= $statistics['no_show'] > 0 ? 'stat--warn' : 'stat--muted' ?>">
            <span class="stat__label"><?= Ui::icon('user-x') ?>Cancelled / no-show</span>
            <span class="stat__value"><?= (int) $statistics['cancelled'] ?> / <?= (int) $statistics['no_show'] ?></span>
        </div>
        <div class="stat stat--muted">
            <span class="stat__label"><?= Ui::icon('history') ?>Last visit</span>
            <span class="stat__value" style="font-size:1.05rem">
                <?= $statistics['last_visit'] === null ? 'Never'
                    : Ui::e(Dates::shortDate((string) $statistics['last_visit']['appointment_date'])) ?>
            </span>
        </div>
    </section>

    <div class="grid grid--sidebar-right">
        <div class="stack">
            <section class="card card--flush">
                <div class="card__head">
                    <h2>Appointment history</h2>
                    <span class="small muted"><?= count($appointments) ?> record(s)</span>
                </div>

                <?php if ($appointments === []): ?>
                    <?= Ui::empty('No appointments yet',
                        'When this person requests or is given an appointment it will be listed here.',
                        'calendar', '', true) ?>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="table table--compact table--responsive">
                            <thead>
                                <tr>
                                    <th>Reference</th><th>When</th><th>Purpose</th>
                                    <th>Category</th><th>Status</th><th>Outcome</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($appointments as $row): ?>
                                <tr data-href="<?= Ui::e(Url::to('/appointments/' . (int) $row['id'])) ?>">
                                    <td data-label="Reference">
                                        <span class="reference"><?= Ui::e($row['reference']) ?></span>
                                        <?php if ((int) $row['is_private'] === 1): ?>
                                            <div class="mt-1"><?= Ui::privateBadge(false) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="When">
                                        <?= Ui::whenCell((string) $row['appointment_date'], (string) $row['start_time'], (string) $row['end_time']) ?>
                                    </td>
                                    <td data-label="Purpose">
                                        <span class="clamp-2"><?= Ui::e($row['purpose'] ?: $row['title']) ?></span>
                                    </td>
                                    <td data-label="Category">
                                        <?= Ui::category($row['category_name'] ?? null, $row['category_colour'] ?? null) ?>
                                    </td>
                                    <td data-label="Status"><?= Ui::status((string) $row['status']) ?></td>
                                    <td data-label="Outcome"><?= Ui::e(Ui::outcomeLabel($row['outcome'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>

            <?php if ($followUps !== []): ?>
                <section class="card card--flush">
                    <div class="card__head"><h2>Follow-ups</h2></div>
                    <div class="table-wrap">
                        <table class="table table--compact table--responsive">
                            <thead><tr><th>Task</th><th>Owner</th><th>Due</th><th>Status</th></tr></thead>
                            <tbody>
                            <?php foreach ($followUps as $task): ?>
                                <tr data-href="<?= Ui::e(Url::to('/follow-ups/' . (int) $task['id'])) ?>">
                                    <td data-label="Task"><?= Ui::e($task['task']) ?></td>
                                    <td data-label="Owner">
                                        <?= Ui::e(trim(($task['assignee_first'] ?? '') . ' ' . ($task['assignee_last'] ?? '')) ?: 'Unassigned') ?>
                                    </td>
                                    <td data-label="Due"><?= Ui::e(Dates::shortDate((string) $task['due_date'])) ?></td>
                                    <td data-label="Status"><?= Ui::followUpStatus($task) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            <?php endif; ?>

            <?php if ($notes !== []): ?>
                <section class="card">
                    <div class="card__head">
                        <div>
                            <h2>Notes from previous meetings</h2>
                            <div class="card__head-note">Internal to the office.</div>
                        </div>
                    </div>
                    <div class="card__body">
                        <div class="timeline">
                            <?php foreach ($notes as $note): ?>
                                <div class="timeline__item timeline__item--info">
                                    <div class="timeline__title">
                                        <?= Ui::e($note['author_name'] ?? 'Office') ?>
                                        <?= Ui::badge(ucfirst(str_replace('_', ' ', (string) $note['note_type'])), 'ghost') ?>
                                    </div>
                                    <div class="timeline__meta">
                                        <a href="<?= Ui::e(Url::to('/appointments?search=' . urlencode((string) $note['reference']))) ?>">
                                            <?= Ui::e($note['reference']) ?>
                                        </a>
                                        <span class="dot-sep">·</span>
                                        <?= Ui::e(Dates::humanStamp((string) $note['created_at'])) ?>
                                    </div>
                                    <div class="timeline__body" style="white-space:pre-line"><?= Ui::e($note['note']) ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </section>
            <?php endif; ?>
        </div>

        <div class="stack">
            <section class="card">
                <div class="card__head"><h2>Contact details</h2></div>
                <div class="card__body">
                    <div class="row row--top gap-2 mb-3">
                        <?= Ui::avatar((string) $visitor['full_name'], 'xl', (int) $visitor['is_vip'] === 1 ? 'gold' : '') ?>
                        <div class="flex-1">
                            <div class="strong"><?= Ui::e($visitor['full_name']) ?></div>
                            <div class="small subtle"><?= Ui::e($visitor['position'] ?? '') ?></div>
                        </div>
                    </div>

                    <dl class="detail-list detail-list--compact">
                        <dt>Email</dt>
                        <dd>
                            <?php if (!empty($visitor['email'])): ?>
                                <a href="mailto:<?= Ui::e($visitor['email']) ?>"><?= Ui::e($visitor['email']) ?></a>
                            <?php else: ?><span class="muted">Not recorded</span><?php endif; ?>
                        </dd>

                        <dt>Telephone</dt>
                        <dd>
                            <?php if (!empty($visitor['phone'])): ?>
                                <a href="tel:<?= Ui::e($visitor['phone']) ?>"><?= Ui::e($visitor['phone']) ?></a>
                            <?php else: ?><span class="muted">Not recorded</span><?php endif; ?>
                        </dd>

                        <dt>Organisation</dt>
                        <dd><?= Ui::e($visitor['organization'] ?? '—') ?></dd>

                        <dt>Country</dt>
                        <dd><?= Ui::e($visitor['country'] ?? '—') ?></dd>

                        <dt>Address</dt>
                        <dd><?= Ui::e($visitor['address'] ?? '—') ?></dd>

                        <dt>Type</dt>
                        <dd><?= Ui::e(ucfirst((string) $visitor['visitor_type'])) ?></dd>
                    </dl>

                    <?php if (!empty($visitor['notes'])): ?>
                        <div class="divider divider--soft"></div>
                        <p class="eyebrow mb-1">Standing notes</p>
                        <p class="small mb-0" style="white-space:pre-line"><?= Ui::e($visitor['notes']) ?></p>
                    <?php endif; ?>
                </div>
            </section>

            <?php if ($waiting !== []): ?>
                <section class="card">
                    <div class="card__head"><h2>On the waiting list</h2></div>
                    <div class="card__body card__body--tight">
                        <?php foreach ($waiting as $entry): ?>
                            <div class="row row--between small" style="padding:.35rem .4rem">
                                <span><?= Ui::e(Dates::shortDate((string) $entry['preferred_date'])) ?></span>
                                <?= Ui::status((string) $entry['status']) ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>

            <?php if (Auth::can('visitors.delete') && $statistics['total'] === 0): ?>
                <section class="card">
                    <div class="card__body">
                        <p class="eyebrow mb-2">Remove this record</p>
                        <p class="small subtle mb-2">
                            This visitor has no appointments, so the record can be deleted outright.
                        </p>
                        <form method="post" action="<?= Ui::e(Url::to('/visitors/' . $id . '/delete')) ?>"
                              onsubmit="return confirm('Delete this visitor record permanently?')">
                            <?= Csrf::field() ?>
                            <button type="submit" class="btn btn--danger-quiet btn--sm btn--block">
                                <?= Ui::icon('trash') ?><span>Delete this visitor</span>
                            </button>
                        </form>
                    </div>
                </section>
            <?php endif; ?>
        </div>
    </div>
</div>
