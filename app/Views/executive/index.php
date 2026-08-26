<?php
/**
 * The Vice-Chancellor's dashboard.
 *
 * @var string $greeting
 * @var array  $schedule
 * @var int    $nowMinutes
 * @var array  $upcoming
 * @var array  $counts
 * @var array  $awaiting
 * @var array  $followUps
 * @var array  $briefs
 * @var array  $dayStatus
 * @var array  $monthSummary
 * @var string $periodLabel
 */

use App\Core\Auth;
use App\Core\Dates;
use App\Core\Str;
use App\Core\Url;
use App\Support\Ui;

$engagementsToday = count(array_filter(
    $schedule,
    static fn (array $i): bool => $i['kind'] === 'appointment'
        && in_array($i['status'], ['confirmed', 'rescheduled', 'checked_in'], true)
));
?>
<div class="page-head">
    <div class="page-head__text">
        <h1><?= Ui::e($greeting) ?>, <?= Ui::e(Auth::firstName()) ?></h1>
        <p class="page-head__meta">
            <?= Ui::e(Dates::now()->format('l, j F Y')) ?>
            <span class="dot-sep">·</span>
            <?php if ($dayStatus['state'] === 'holiday'): ?>
                <?= Ui::e($dayStatus['note'] ?? 'Public holiday') ?> — the University is closed
            <?php elseif ($engagementsToday === 0): ?>
                Your diary is clear today
            <?php else: ?>
                <?= $engagementsToday ?> engagement<?= $engagementsToday === 1 ? '' : 's' ?> today
            <?php endif; ?>
        </p>
    </div>

    <div class="page-head__actions">
        <a class="btn btn--secondary" href="<?= Ui::e(Url::to('/executive/today')) ?>">
            <?= Ui::icon('file-text') ?><span>Read today&rsquo;s briefs</span>
        </a>
        <?php if (Auth::can('calendar.manage')): ?>
            <a class="btn btn--secondary" href="<?= Ui::e(Url::to('/appointments/new')) ?>">
                <?= Ui::icon('lock') ?><span>Add a private engagement</span>
            </a>
        <?php endif; ?>
        <a class="btn btn--primary" href="<?= Ui::e(Url::to('/calendar')) ?>">
            <?= Ui::icon('calendar') ?><span>My calendar</span>
        </a>
    </div>
</div>

<div class="stack">

    <!-- The next engagement, prominently -->
    <?php if ($briefs !== []): ?>
        <?php
        $next        = $briefs[0];
        $appointment = $next['appointment'];
        $visitor     = $next['visitor'];
        $isNow       = Dates::toMinutes((string) $appointment['start_time']) <= $nowMinutes
            && Dates::toMinutes((string) $appointment['end_time']) > $nowMinutes;
        ?>
        <section class="card card--crested">
            <div class="card__head">
                <div>
                    <p class="eyebrow"><?= $isNow ? 'Happening now' : 'Next engagement' ?></p>
                    <h2 style="font-size:1.15rem;margin-top:.25rem">
                        <?= Ui::e($appointment['visitor_name'] ?? $appointment['title']) ?>
                        <?php if ((int) $appointment['is_private'] === 1): ?><?= Ui::icon('lock') ?><?php endif; ?>
                    </h2>
                </div>

                <div class="text-right">
                    <div class="strong" style="font-size:1.05rem">
                        <?= Ui::e(Dates::humanTime((string) $appointment['start_time'])) ?>
                        – <?= Ui::e(Dates::humanTime((string) $appointment['end_time'])) ?>
                    </div>
                    <div class="small muted"><?= Ui::e($appointment['room_name'] ?? $appointment['location_text'] ?? '') ?></div>
                </div>
            </div>

            <div class="card__body">
                <div class="grid grid--2" style="gap:1.6rem">
                    <div>
                        <dl class="detail-list detail-list--compact">
                            <?php if (!empty($appointment['visitor_organization'])): ?>
                                <dt>Organisation</dt>
                                <dd><strong><?= Ui::e($appointment['visitor_organization']) ?></strong></dd>
                            <?php endif; ?>
                            <?php if (!empty($appointment['visitor_position'])): ?>
                                <dt>Position</dt>
                                <dd><?= Ui::e($appointment['visitor_position']) ?></dd>
                            <?php endif; ?>
                            <dt>Purpose</dt>
                            <dd><strong><?= Ui::e($appointment['purpose'] ?: $appointment['title']) ?></strong></dd>
                            <dt>Format</dt>
                            <dd><?= Ui::modeBadge((string) $appointment['meeting_mode']) ?></dd>
                            <dt>Party size</dt>
                            <dd><?= (int) $appointment['number_of_visitors'] ?></dd>
                        </dl>
                    </div>

                    <div>
                        <?php if ($visitor !== null): ?>
                            <div class="facts mb-3">
                                <div class="fact">
                                    <span class="fact__label">Previous meetings</span>
                                    <span class="fact__value"><?= (int) $visitor['statistics']['completed'] ?></span>
                                </div>
                                <div class="fact">
                                    <span class="fact__label">Last met</span>
                                    <span class="fact__value">
                                        <?= $visitor['statistics']['last_visit'] === null ? 'First visit'
                                            : Ui::e(Dates::shortDate((string) $visitor['statistics']['last_visit']['appointment_date'])) ?>
                                    </span>
                                </div>
                            </div>

                            <?php if ($visitor['outstanding'] !== []): ?>
                                <p class="eyebrow mb-1">Outstanding from last time</p>
                                <?php foreach (array_slice($visitor['outstanding'], 0, 3) as $task): ?>
                                    <div class="row row--top gap-1 small mb-1">
                                        <?= Ui::icon('flag') ?>
                                        <span class="flex-1"><?= Ui::e($task['task']) ?></span>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>

                            <?php if ($visitor['notes'] !== []): ?>
                                <p class="eyebrow mb-1 mt-2">Note from the last meeting</p>
                                <p class="small subtle mb-0"><?= Ui::e(Str::limit((string) $visitor['notes'][0]['note'], 220)) ?></p>
                            <?php endif; ?>
                        <?php else: ?>
                            <p class="small subtle mb-0">
                                An internal engagement, with no external visitor record.
                            </p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="card__foot row">
                <a class="btn btn--primary btn--sm" href="<?= Ui::e(Url::to('/executive/brief/' . (int) $appointment['id'])) ?>">
                    <?= Ui::icon('file-text') ?><span>Read the full brief</span>
                </a>

                <?php if (Auth::can('appointments.notes')): ?>
                    <button type="button" class="btn btn--secondary btn--sm"
                            data-modal-load="/appointments/<?= (int) $appointment['id'] ?>/panel/note">
                        <?= Ui::icon('edit') ?><span>Add a note</span>
                    </button>
                <?php endif; ?>

                <?php if (Auth::can('appointments.complete') && $isNow): ?>
                    <button type="button" class="btn btn--secondary btn--sm ml-auto"
                            data-modal-load="/appointments/<?= (int) $appointment['id'] ?>/panel/complete">
                        <?= Ui::icon('check-circle') ?><span>Meeting finished</span>
                    </button>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>

    <div class="grid grid--dash">
        <!-- Today -->
        <section class="card">
            <div class="card__head">
                <div>
                    <h2>Today</h2>
                    <div class="card__head-note"><?= Ui::e(Dates::now()->format('l, j F')) ?></div>
                </div>
                <a class="btn btn--ghost btn--sm" href="<?= Ui::e(Url::to('/executive/today')) ?>">
                    <span>With briefs</span><?= Ui::icon('arrow-right') ?>
                </a>
            </div>

            <div class="card__body">
                <?php if ($schedule === []): ?>
                    <?= Ui::empty(
                        'Nothing in the diary today',
                        $dayStatus['state'] === 'closed'
                            ? 'The office is closed today.'
                            : 'A clear day. Your Secretary will add anything that comes in.',
                        'calendar'
                    ) ?>
                <?php else: ?>
                    <div class="schedule">
                        <?php $nowShown = false; ?>
                        <?php foreach ($schedule as $item): ?>
                            <?php
                            $startMin = Dates::toMinutes((string) $item['start']);
                            $isNow    = $startMin <= $nowMinutes && Dates::toMinutes((string) $item['end']) > $nowMinutes;

                            if (!$nowShown && !$isNow && $startMin > $nowMinutes && $item['kind'] !== 'holiday'):
                                $nowShown = true; ?>
                                <div class="schedule__now"><span>Now</span></div>
                            <?php endif; ?>

                            <?php
                            $classes = 'schedule__item schedule__item--' . $item['kind'];
                            if ($item['is_private']) { $classes .= ' schedule__item--private'; }
                            if ($isNow) { $classes .= ' schedule__item--now'; }
                            $isLink = $item['kind'] === 'appointment';
                            $tag    = $isLink ? 'a' : 'div';
                            ?>

                            <<?= $tag ?> class="<?= Ui::e($classes) ?>"
                                <?= $isLink ? 'href="' . Ui::e(Url::to('/executive/brief/' . (int) $item['id'])) . '"' : '' ?>>
                                <span class="schedule__time">
                                    <?php if (!empty($item['all_day'])): ?>All day<?php else: ?>
                                        <?= Ui::e(Dates::humanTime((string) $item['start'])) ?>
                                        <small><?= Ui::e(Dates::humanTime((string) $item['end'])) ?></small>
                                    <?php endif; ?>
                                </span>

                                <span class="schedule__node"
                                      <?= $item['kind'] === 'appointment' && !$item['is_private']
                                          ? 'style="border-color:' . Ui::e($item['colour']) . '"' : '' ?>></span>

                                <span class="schedule__card">
                                    <span class="schedule__title">
                                        <?php if ($item['is_private']): ?><?= Ui::icon('lock') ?><?php endif; ?>
                                        <?= Ui::e($item['title']) ?>
                                    </span>
                                    <?php if (!empty($item['subtitle'])): ?>
                                        <span class="schedule__meta"><?= Ui::e($item['subtitle']) ?></span>
                                    <?php endif; ?>
                                    <span class="schedule__meta">
                                        <?php if ($item['kind'] === 'appointment'): ?>
                                            <?= Ui::status((string) $item['status']) ?>
                                            <?php if (!empty($item['location'])): ?>
                                                <span class="dot-sep">·</span><?= Ui::icon('map-pin') ?><?= Ui::e($item['location']) ?>
                                            <?php endif; ?>
                                        <?php elseif ($item['kind'] === 'block'): ?>
                                            <?= Ui::icon('ban') ?>Unavailable — <?= Ui::e($item['subtitle']) ?>
                                        <?php else: ?>
                                            <?= Ui::icon('flag') ?>University closed
                                        <?php endif; ?>
                                    </span>
                                </span>
                            </<?= $tag ?>>
                        <?php endforeach; ?>

                        <?php if (!$nowShown): ?><div class="schedule__now"><span>Now</span></div><?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <div class="stack">
            <!-- Awaiting my decision -->
            <?php if ($awaiting !== []): ?>
                <section class="card">
                    <div class="card__head">
                        <div>
                            <h2>For your decision</h2>
                            <div class="card__head-note">Requests your office has referred to you.</div>
                        </div>
                        <a class="btn btn--ghost btn--sm" href="<?= Ui::e(Url::to('/requests')) ?>">
                            <span>All</span><?= Ui::icon('arrow-right') ?>
                        </a>
                    </div>

                    <div class="card__body card__body--flush">
                        <?php foreach ($awaiting as $request): ?>
                            <div style="padding:.7rem .95rem;border-bottom:1px solid var(--line-soft)">
                                <div class="row row--between row--top">
                                    <a class="flex-1" style="color:inherit"
                                       href="<?= Ui::e(Url::to('/appointments/' . (int) $request['id'])) ?>">
                                        <div class="row gap-1">
                                            <span class="cell-primary"><?= Ui::e($request['visitor_name'] ?? $request['title']) ?></span>
                                            <?= Ui::priorityBadge((string) $request['priority']) ?>
                                        </div>
                                        <div class="small subtle clamp-2"><?= Ui::e($request['purpose']) ?></div>
                                        <div class="tiny muted mt-1">
                                            <?= Ui::e($request['visitor_organization'] ?? 'No organisation') ?>
                                            <span class="dot-sep">·</span>
                                            asks for <?= Ui::e(Dates::shortDate((string) $request['appointment_date'])) ?>
                                        </div>
                                    </a>

                                    <div class="row gap-1 flex-none">
                                        <?= Ui::iconAction('approve', '/api/appointments/' . (int) $request['id'] . '/approve',
                                            'Approve', 'check') ?>
                                        <?= Ui::iconAction('decline', '/api/appointments/' . (int) $request['id'] . '/decline',
                                            'Decline', 'close') ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>

            <!-- Upcoming -->
            <section class="card">
                <div class="card__head">
                    <h2>Coming up</h2>
                    <a class="btn btn--ghost btn--sm" href="<?= Ui::e(Url::to('/appointments', ['upcoming' => 1])) ?>">
                        <span>All</span><?= Ui::icon('arrow-right') ?>
                    </a>
                </div>

                <div class="card__body card__body--flush">
                    <?php if ($upcoming === []): ?>
                        <?= Ui::empty('Nothing scheduled ahead', 'Your Secretary will add appointments as they are confirmed.',
                            'calendar', '', true) ?>
                    <?php else: ?>
                        <?php foreach ($upcoming as $item): ?>
                            <a href="<?= Ui::e(Url::to('/executive/brief/' . (int) $item['id'])) ?>"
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
            </section>

            <!-- My follow-ups -->
            <section class="card">
                <div class="card__head">
                    <h2>Owed by me</h2>
                    <a class="btn btn--ghost btn--sm" href="<?= Ui::e(Url::to('/follow-ups')) ?>">
                        <span>All</span><?= Ui::icon('arrow-right') ?>
                    </a>
                </div>

                <div class="card__body card__body--flush">
                    <?php if ($followUps === []): ?>
                        <?= Ui::empty('Nothing outstanding', 'Follow-ups assigned to you appear here as they fall due.',
                            'check-circle', '', true) ?>
                    <?php else: ?>
                        <?php foreach ($followUps as $task): ?>
                            <div style="padding:.6rem .95rem;border-bottom:1px solid var(--line-soft)">
                                <div class="row row--between row--top">
                                    <a class="flex-1" style="color:inherit"
                                       href="<?= Ui::e(Url::to('/follow-ups/' . (int) $task['id'])) ?>">
                                        <div class="cell-primary small"><?= Ui::e($task['task']) ?></div>
                                        <div class="tiny muted mt-1">
                                            <?= Ui::followUpStatus($task) ?>
                                            <span class="dot-sep">·</span>
                                            due <?= Ui::e(Dates::shortDate((string) $task['due_date'])) ?>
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
        </div>
    </div>

    <!-- This month -->
    <section class="card">
        <div class="card__head">
            <div>
                <h2>This month at a glance</h2>
                <div class="card__head-note"><?= Ui::e($periodLabel) ?></div>
            </div>
            <?php if (Auth::can('reports.view')): ?>
                <a class="btn btn--ghost btn--sm" href="<?= Ui::e(Url::to('/reports')) ?>">
                    <?= Ui::icon('bar-chart') ?><span>Reports</span>
                </a>
            <?php endif; ?>
        </div>

        <div class="card__body">
            <div class="facts">
                <div class="fact">
                    <span class="fact__label">Engagements</span>
                    <span class="fact__value"><?= (int) $monthSummary['total'] ?></span>
                </div>
                <div class="fact">
                    <span class="fact__label">Completed</span>
                    <span class="fact__value"><?= (int) $monthSummary['completed'] ?></span>
                </div>
                <div class="fact">
                    <span class="fact__label">Time committed</span>
                    <span class="fact__value"><?= Ui::duration((int) $monthSummary['total_minutes']) ?></span>
                </div>
                <div class="fact">
                    <span class="fact__label">People seen</span>
                    <span class="fact__value"><?= (int) $monthSummary['total_visitors'] ?></span>
                </div>
                <div class="fact">
                    <span class="fact__label">Cancelled</span>
                    <span class="fact__value"><?= (int) $monthSummary['cancelled'] ?></span>
                </div>
                <div class="fact">
                    <span class="fact__label">No-shows</span>
                    <span class="fact__value"><?= (int) $monthSummary['no_show'] ?></span>
                </div>
            </div>
        </div>
    </section>
</div>
