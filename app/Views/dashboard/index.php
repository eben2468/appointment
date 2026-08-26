<?php
/**
 * The Secretary's dashboard.
 *
 * @var string $greeting
 * @var array  $counts
 * @var array  $schedule
 * @var int    $nowMinutes
 * @var array  $upcoming
 * @var array  $pending
 * @var array  $followUps
 * @var array|null $briefing
 * @var array  $workload
 * @var int    $waiting
 * @var array  $dayStatus
 */

use App\Core\Auth;
use App\Core\Dates;
use App\Core\Url;
use App\Services\FollowUpService;
use App\Support\Ui;

$today = Dates::today();
?>
<div class="page-head">
    <div class="page-head__text">
        <h1><?= Ui::e($greeting) ?>, <?= Ui::e(Auth::firstName()) ?></h1>
        <p class="page-head__meta">
            <?= Ui::e(Dates::now()->format('l, j F Y')) ?>
            <span class="dot-sep">·</span>
            <?php if ($dayStatus['state'] === 'holiday'): ?>
                <?= Ui::e($dayStatus['note'] ?? 'Public holiday') ?> — the University is closed
            <?php elseif ($dayStatus['state'] === 'closed'): ?>
                The office is closed today
            <?php else: ?>
                <?= (int) $counts['today'] ?> engagement<?= (int) $counts['today'] === 1 ? '' : 's' ?> today
                <?php if ($dayStatus['free'] > 0): ?>
                    <span class="dot-sep">·</span><?= (int) $dayStatus['free'] ?> slot<?= $dayStatus['free'] === 1 ? '' : 's' ?> still free
                <?php endif; ?>
            <?php endif; ?>
        </p>
    </div>

    <div class="page-head__actions">
        <?php if (Auth::can('appointments.create')): ?>
            <a class="btn btn--primary" href="<?= Ui::e(Url::to('/appointments/new')) ?>">
                <?= Ui::icon('calendar-plus') ?><span>New appointment</span>
            </a>
        <?php endif; ?>
        <?php if (Auth::can('visitors.manage')): ?>
            <a class="btn btn--secondary" href="<?= Ui::e(Url::to('/visitors/new')) ?>">
                <?= Ui::icon('user-plus') ?><span>Add visitor</span>
            </a>
        <?php endif; ?>
        <?php if (Auth::can('availability.manage')): ?>
            <a class="btn btn--secondary" href="<?= Ui::e(Url::to('/availability')) ?>">
                <?= Ui::icon('calendar-x') ?><span>Block time</span>
            </a>
        <?php endif; ?>
        <?php if (Auth::can('followups.manage')): ?>
            <a class="btn btn--secondary" href="<?= Ui::e(Url::to('/follow-ups/new')) ?>">
                <?= Ui::icon('clipboard-check') ?><span>New follow-up</span>
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="stack">

    <!-- ================================================= Overview figures -->
    <section class="stat-row" aria-label="Overview">
        <a class="stat" href="<?= Ui::e(Url::to('/appointments', ['date' => $today])) ?>">
            <span class="stat__label"><?= Ui::icon('calendar-check') ?>Today</span>
            <span class="stat__value"><?= (int) $counts['today'] ?></span>
            <span class="stat__note">
                <?php if ($counts['checked_in'] > 0): ?>
                    <strong><?= (int) $counts['checked_in'] ?></strong> checked in now
                <?php else: ?>
                    <?= (int) $counts['this_week'] ?> this week
                <?php endif; ?>
            </span>
        </a>

        <a class="stat <?= $counts['pending'] > 0 ? 'stat--warn' : '' ?>" href="<?= Ui::e(Url::to('/requests')) ?>">
            <span class="stat__label"><?= Ui::icon('inbox') ?>Pending requests</span>
            <span class="stat__value"><?= (int) $counts['pending'] ?></span>
            <span class="stat__note">
                <?php if ($counts['info_requested'] > 0): ?>
                    <strong><?= (int) $counts['info_requested'] ?></strong> awaiting the requester
                <?php elseif ($counts['pending'] > 0): ?>
                    Waiting for your review
                <?php else: ?>
                    Nothing waiting — well done
                <?php endif; ?>
            </span>
        </a>

        <a class="stat stat--ok" href="<?= Ui::e(Url::to('/appointments', ['status' => 'confirmed', 'upcoming' => 1])) ?>">
            <span class="stat__label"><?= Ui::icon('check-circle') ?>Confirmed</span>
            <span class="stat__value"><?= (int) $counts['confirmed'] ?></span>
            <span class="stat__note"><?= (int) $counts['upcoming'] ?> after today</span>
        </a>

        <a class="stat <?= $counts['followups_overdue'] > 0 ? 'stat--danger' : 'stat--gold' ?>"
           href="<?= Ui::e(Url::to('/follow-ups', ['status' => 'open'])) ?>">
            <span class="stat__label"><?= Ui::icon('clipboard-check') ?>Follow-ups due</span>
            <span class="stat__value"><?= (int) $counts['followups_due'] ?></span>
            <span class="stat__note">
                <?php if ($counts['followups_overdue'] > 0): ?>
                    <strong><?= (int) $counts['followups_overdue'] ?></strong> overdue
                <?php else: ?>
                    Nothing overdue
                <?php endif; ?>
            </span>
        </a>

        <a class="stat stat--muted" href="<?= Ui::e(Url::to('/reports/cancellations')) ?>">
            <span class="stat__label"><?= Ui::icon('calendar-x') ?>Cancelled this month</span>
            <span class="stat__value"><?= (int) $counts['cancelled_month'] ?></span>
            <span class="stat__note">
                <?= (int) $counts['no_show_month'] ?> no-show<?= (int) $counts['no_show_month'] === 1 ? '' : 's' ?>,
                <?= (int) $counts['completed_month'] ?> completed
            </span>
        </a>
    </section>

    <div class="grid grid--dash">

        <!-- ================================================== Left column -->
        <div class="stack">
            <!-- ============================================= Today's schedule -->
            <section class="card">
                <div class="card__head">
                    <div>
                        <h2>Today&rsquo;s schedule</h2>
                        <div class="card__head-note"><?= Ui::e(Dates::now()->format('l, j F')) ?></div>
                    </div>

                    <div class="row">
                        <a class="btn btn--ghost btn--sm" href="<?= Ui::e(Url::to('/calendar')) ?>">
                            <?= Ui::icon('calendar') ?><span>Full calendar</span>
                        </a>
                        <?php if (Auth::can('appointments.checkin')): ?>
                            <a class="btn btn--secondary btn--sm" href="<?= Ui::e(Url::to('/checkin')) ?>">
                                <?= Ui::icon('scan') ?><span>Check-in desk</span>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="card__body">
                    <?php if ($schedule === []): ?>
                        <?= Ui::empty(
                            'Nothing scheduled for today',
                            $dayStatus['state'] === 'closed'
                                ? 'The office is closed today, so no appointments have been arranged.'
                                : 'The Vice-Chancellor has a clear diary. Requests waiting for review are shown to the right.',
                            'calendar',
                            Auth::can('appointments.create')
                                ? '<a class="btn btn--secondary btn--sm" href="' . Ui::e(Url::to('/appointments/new'))
                                  . '">' . Ui::icon('plus') . '<span>Schedule something</span></a>'
                                : ''
                        ) ?>
                    <?php else: ?>
                        <div class="schedule">
                            <?php $nowShown = false; ?>
                            <?php foreach ($schedule as $item): ?>
                                <?php
                                $startMinutes = Dates::toMinutes((string) $item['start']);
                                $isNow = $startMinutes <= $nowMinutes
                                    && Dates::toMinutes((string) $item['end']) > $nowMinutes;

                                // Drop the "now" marker in the right place.
                                if (!$nowShown && !$isNow && $startMinutes > $nowMinutes && $item['kind'] !== 'holiday'):
                                    $nowShown = true;
                                    ?>
                                    <div class="schedule__now"><span>Now</span></div>
                                <?php endif; ?>

                                <?php
                                $classes = 'schedule__item';
                                $classes .= ' schedule__item--' . $item['kind'];
                                if ($item['is_private']) { $classes .= ' schedule__item--private'; }
                                if ($isNow) { $classes .= ' schedule__item--now'; }

                                $isLink = $item['kind'] === 'appointment' && Auth::can('appointments.view');
                                $tag    = $isLink ? 'a' : 'div';
                                ?>

                                <<?= $tag ?> class="<?= Ui::e($classes) ?>"
                                    <?= $isLink ? 'href="' . Ui::e(Url::to('/appointments/' . (int) $item['id'])) . '"' : '' ?>>

                                    <span class="schedule__time">
                                        <?php if (!empty($item['all_day'])): ?>
                                            All day
                                        <?php else: ?>
                                            <?= Ui::e(Dates::humanTime((string) $item['start'])) ?>
                                            <small><?= Ui::e(Dates::humanTime((string) $item['end'])) ?></small>
                                        <?php endif; ?>
                                    </span>

                                    <span class="schedule__node"
                                          <?= $item['kind'] === 'appointment' && !$item['is_private']
                                              ? 'style="border-color:' . Ui::e($item['colour']) . '"' : '' ?>></span>

                                    <span class="schedule__card">
                                        <span class="schedule__title">
                                            <?php if ($item['is_private']): ?>
                                                <?= Ui::icon('lock') ?>
                                            <?php endif; ?>
                                            <?= Ui::e($item['title']) ?>
                                        </span>

                                        <?php if (!empty($item['subtitle'])): ?>
                                            <span class="schedule__meta"><?= Ui::e($item['subtitle']) ?></span>
                                        <?php endif; ?>

                                        <span class="schedule__meta">
                                            <?php if ($item['kind'] === 'appointment'): ?>
                                                <?= Ui::status((string) $item['status']) ?>
                                                <?php if (!empty($item['location'])): ?>
                                                    <span class="dot-sep">·</span>
                                                    <?= Ui::icon('map-pin') ?><?= Ui::e($item['location']) ?>
                                                <?php endif; ?>
                                                <?php if ((int) $item['visitors'] > 1): ?>
                                                    <span class="dot-sep">·</span>
                                                    <?= Ui::icon('users') ?><?= (int) $item['visitors'] ?> people
                                                <?php endif; ?>
                                                <?php if (!empty($item['reference'])): ?>
                                                    <span class="dot-sep">·</span>
                                                    <span class="reference"><?= Ui::e($item['reference']) ?></span>
                                                <?php endif; ?>
                                            <?php elseif ($item['kind'] === 'block'): ?>
                                                <?= Ui::icon('ban') ?>Unavailable
                                            <?php else: ?>
                                                <?= Ui::icon('flag') ?>University closed
                                            <?php endif; ?>
                                        </span>
                                    </span>
                                </<?= $tag ?>>
                            <?php endforeach; ?>

                            <?php if (!$nowShown): ?>
                                <div class="schedule__now"><span>Now</span></div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>

            <!-- ============================================ The next fortnight -->
            <section class="card">
                <div class="card__head">
                    <div>
                        <h2>The next fortnight</h2>
                        <div class="card__head-note">Confirmed engagements per day. Grey days are closed or holidays.</div>
                    </div>
                    <a class="btn btn--ghost btn--sm" href="<?= Ui::e(Url::to('/availability')) ?>">
                        <?= Ui::icon('sliders') ?><span>Availability</span>
                    </a>
                </div>

                <div class="card__body">
                    <?= Ui::chart('bars', $workload, ['data-height' => '180', 'data-values' => '0']) ?>
                </div>
            </section>
        </div>

        <!-- ================================================= Right column -->
        <div class="stack">

            <!-- Executive brief -->
            <?php if ($briefing !== null): ?>
                <?php
                $appointment = $briefing['appointment'];
                $visitorInfo = $briefing['visitor'];
                $stats       = $visitorInfo['statistics'];
                ?>
                <section class="card card--crested">
                    <div class="card__head">
                        <div>
                            <p class="eyebrow">Next engagement — brief</p>
                            <h2 style="font-size:.98rem;margin-top:.2rem">
                                <?= Ui::e($appointment['visitor_name'] ?? $appointment['title']) ?>
                            </h2>
                        </div>
                        <?= Ui::status((string) $appointment['status']) ?>
                    </div>

                    <div class="card__body">
                        <div class="facts mb-3">
                            <div class="fact">
                                <span class="fact__label">When</span>
                                <span class="fact__value">
                                    <?= Ui::e(Dates::shortDate((string) $appointment['appointment_date'])) ?>,
                                    <?= Ui::e(Dates::humanTime((string) $appointment['start_time'])) ?>
                                </span>
                            </div>
                            <div class="fact">
                                <span class="fact__label">Length</span>
                                <span class="fact__value"><?= Ui::duration((int) $appointment['duration_minutes']) ?></span>
                            </div>
                            <?php if (!empty($appointment['room_name'])): ?>
                                <div class="fact">
                                    <span class="fact__label">Where</span>
                                    <span class="fact__value"><?= Ui::e($appointment['room_name']) ?></span>
                                </div>
                            <?php endif; ?>
                        </div>

                        <?php if (!empty($appointment['visitor_organization'])): ?>
                            <dl class="detail-list detail-list--compact mb-2">
                                <dt>Organisation</dt>
                                <dd><?= Ui::e($appointment['visitor_organization']) ?></dd>
                                <?php if (!empty($appointment['visitor_position'])): ?>
                                    <dt>Position</dt>
                                    <dd><?= Ui::e($appointment['visitor_position']) ?></dd>
                                <?php endif; ?>
                                <dt>Purpose</dt>
                                <dd><?= Ui::e($appointment['purpose']) ?></dd>
                            </dl>
                        <?php endif; ?>

                        <div class="divider divider--soft"></div>

                        <div class="facts">
                            <div class="fact">
                                <span class="fact__label">Previous meetings</span>
                                <span class="fact__value"><?= (int) $stats['completed'] ?></span>
                            </div>
                            <div class="fact">
                                <span class="fact__label">Last met</span>
                                <span class="fact__value">
                                    <?= $stats['last_visit'] === null
                                        ? '<span class="muted">First visit</span>'
                                        : Ui::e(Dates::shortDate((string) $stats['last_visit']['appointment_date'])) ?>
                                </span>
                            </div>
                            <?php if ($stats['no_show'] > 0): ?>
                                <div class="fact">
                                    <span class="fact__label">No-shows</span>
                                    <span class="fact__value" style="color:var(--warn)"><?= (int) $stats['no_show'] ?></span>
                                </div>
                            <?php endif; ?>
                        </div>

                        <?php if ($visitorInfo['outstanding'] !== []): ?>
                            <div class="mt-3">
                                <p class="eyebrow mb-1">Outstanding follow-up</p>
                                <?php foreach (array_slice($visitorInfo['outstanding'], 0, 2) as $task): ?>
                                    <div class="row row--top gap-1 small mb-1">
                                        <?= Ui::icon('flag') ?>
                                        <span class="flex-1">
                                            <?= Ui::e($task['task']) ?>
                                            <span class="muted">— due <?= Ui::e(Dates::shortDate((string) $task['due_date'])) ?></span>
                                        </span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($visitorInfo['notes'] !== []): ?>
                            <div class="mt-3">
                                <p class="eyebrow mb-1">From the last meeting</p>
                                <p class="small subtle clamp-2 mb-0">
                                    <?= Ui::e(\App\Core\Str::limit((string) $visitorInfo['notes'][0]['note'], 200)) ?>
                                </p>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="card__foot">
                        <a class="btn btn--secondary btn--sm btn--block"
                           href="<?= Ui::e(Url::to('/appointments/' . (int) $appointment['id'])) ?>">
                            <?= Ui::icon('file-text') ?><span>Open the full brief</span>
                        </a>
                    </div>
                </section>
            <?php endif; ?>

            <!-- Pending requests -->
            <section class="card">
                <div class="card__head">
                    <div>
                        <h2>Requests awaiting review</h2>
                        <?php if ($counts['pending'] > count($pending)): ?>
                            <div class="card__head-note"><?= (int) $counts['pending'] ?> in total</div>
                        <?php endif; ?>
                    </div>
                    <a class="btn btn--ghost btn--sm" href="<?= Ui::e(Url::to('/requests')) ?>">
                        <span>See all</span><?= Ui::icon('arrow-right') ?>
                    </a>
                </div>

                <div class="card__body card__body--flush">
                    <?php if ($pending === []): ?>
                        <?= Ui::empty(
                            'No pending appointment requests',
                            'New requests from the public portal will appear here for your decision.',
                            'inbox',
                            '',
                            true
                        ) ?>
                    <?php else: ?>
                        <?php foreach ($pending as $item): ?>
                            <div style="padding:.7rem .95rem;border-bottom:1px solid var(--line-soft)">
                                <div class="row row--between row--top">
                                    <a class="flex-1" href="<?= Ui::e(Url::to('/appointments/' . (int) $item['id'])) ?>"
                                       style="color:inherit">
                                        <div class="row gap-1" style="margin-bottom:.15rem">
                                            <span class="cell-primary"><?= Ui::e($item['visitor_name'] ?? $item['title']) ?></span>
                                            <?= Ui::priorityBadge((string) $item['priority']) ?>
                                            <?php if ((int) $item['visitor_is_vip'] === 1): ?>
                                                <?= Ui::icon('star', 'icon', 'Priority visitor') ?>
                                            <?php endif; ?>
                                        </div>
                                        <div class="small subtle clamp-2"><?= Ui::e($item['purpose']) ?></div>
                                        <div class="tiny muted mt-1">
                                            <?= Ui::e(Dates::shortDate((string) $item['appointment_date'])) ?>
                                            at <?= Ui::e(Dates::humanTime((string) $item['start_time'])) ?>
                                            <span class="dot-sep">·</span>
                                            asked <?= Ui::e(Dates::relative((string) $item['created_at'])) ?>
                                            <?php if ($item['status'] === 'info_requested'): ?>
                                                <span class="dot-sep">·</span><?= Ui::status('info_requested', 'Awaiting reply') ?>
                                            <?php endif; ?>
                                        </div>
                                    </a>

                                    <?php if (Auth::can('appointments.approve')): ?>
                                        <div class="row gap-1 flex-none">
                                            <?= Ui::iconAction('approve', '/api/appointments/' . (int) $item['id'] . '/approve',
                                                'Approve', 'check') ?>
                                            <?= Ui::iconAction('decline', '/api/appointments/' . (int) $item['id'] . '/decline',
                                                'Decline', 'close') ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>

            <!-- Follow-ups -->
            <section class="card">
                <div class="card__head">
                    <h2>Follow-ups due</h2>
                    <a class="btn btn--ghost btn--sm" href="<?= Ui::e(Url::to('/follow-ups')) ?>">
                        <span>See all</span><?= Ui::icon('arrow-right') ?>
                    </a>
                </div>

                <div class="card__body card__body--flush">
                    <?php if ($followUps === []): ?>
                        <?= Ui::empty('No follow-ups due', 'Tasks arising from meetings appear here as they fall due.',
                            'clipboard-check', '', true) ?>
                    <?php else: ?>
                        <?php foreach ($followUps as $task): ?>
                            <div style="padding:.62rem .95rem;border-bottom:1px solid var(--line-soft)">
                                <div class="row row--between row--top">
                                    <a class="flex-1" href="<?= Ui::e(Url::to('/follow-ups/' . (int) $task['id'])) ?>"
                                       style="color:inherit">
                                        <div class="cell-primary small"><?= Ui::e($task['task']) ?></div>
                                        <div class="tiny muted mt-1">
                                            <?= Ui::followUpStatus($task) ?>
                                            <span class="dot-sep">·</span>
                                            due <?= Ui::e(Dates::shortDate((string) $task['due_date'])) ?>
                                            <?php if (!empty($task['assignee_first'])): ?>
                                                <span class="dot-sep">·</span>
                                                <?= Ui::e($task['assignee_first'] . ' ' . $task['assignee_last']) ?>
                                            <?php endif; ?>
                                        </div>
                                    </a>

                                    <?php if (Auth::can('followups.manage')): ?>
                                        <?= Ui::iconAction('complete', '/api/followups/' . (int) $task['id'] . '/status',
                                            'Mark completed', 'check') ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>

            <!-- ===================================================== Coming up -->
        <section class="card">
            <div class="card__head">
                <h2>Coming up</h2>
                <a class="btn btn--ghost btn--sm" href="<?= Ui::e(Url::to('/appointments', ['upcoming' => 1])) ?>">
                    <span>See all</span><?= Ui::icon('arrow-right') ?>
                </a>
            </div>

            <div class="card__body card__body--flush">
                <?php if ($upcoming === []): ?>
                    <?= Ui::empty('Nothing scheduled yet', 'Approved appointments will be listed here.', 'calendar', '', true) ?>
                <?php else: ?>
                    <?php foreach ($upcoming as $item): ?>
                        <a href="<?= Ui::e(Url::to('/appointments/' . (int) $item['id'])) ?>"
                           style="display:block;padding:.62rem .95rem;border-bottom:1px solid var(--line-soft);color:inherit">
                            <div class="row row--between">
                                <div class="flex-1">
                                    <div class="cell-primary small">
                                        <?php if ((int) $item['is_private'] === 1): ?><?= Ui::icon('lock') ?><?php endif; ?>
                                        <?= Ui::e($item['visitor_name'] ?? $item['title']) ?>
                                    </div>
                                    <div class="tiny muted">
                                        <?= Ui::e($item['visitor_organization'] ?? ($item['purpose'] ?? '')) ?>
                                    </div>
                                </div>
                                <div class="text-right flex-none">
                                    <div class="small strong"><?= Ui::e(Dates::shortDate((string) $item['appointment_date'])) ?></div>
                                    <div class="tiny muted"><?= Ui::e(Dates::humanTime((string) $item['start_time'])) ?></div>
                                </div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <?php if ($waiting > 0): ?>
                <div class="card__foot">
                    <a href="<?= Ui::e(Url::to('/waiting-list')) ?>" class="row gap-1 small">
                        <?= Ui::icon('hourglass') ?>
                        <span><strong><?= (int) $waiting ?></strong> visitor(s) on the waiting list</span>
                    </a>
                </div>
            <?php endif; ?>
        </section>
        </div>
    </div>
</div>
