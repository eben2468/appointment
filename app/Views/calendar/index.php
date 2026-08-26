<?php
/**
 * @var string $view
 * @var string $date
 * @var array  $monthCounts
 * @var string $monthLabel
 * @var array  $blocks
 * @var array  $holidays
 * @var array  $statuses
 * @var array  $categories
 * @var bool   $canManage
 * @var bool   $twelveHour
 * @var array  $todayStatus
 */

use App\Core\Auth;
use App\Core\Dates;
use App\Core\Url;
use App\Support\Ui;

// The statuses worth filtering by. The rest are reachable through "Everything".
$statusFilters = [
    'all'       => 'Every status',
    'scheduled' => 'Scheduled only',
    'pending'   => 'Awaiting approval',
    'completed' => 'Completed',
    'cancelled' => 'Cancelled',
    'no_show'   => 'No show',
];
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([['label' => 'Calendar']]) ?>
        <h1>Calendar</h1>
        <p class="page-head__meta">
            <?= Ui::e($monthLabel) ?>
            <span class="dot-sep">·</span>
            <?= (int) ($monthCounts['scheduled'] ?? 0) ?> scheduled,
            <?= (int) ($monthCounts['pending'] ?? 0) ?> pending
            <?php if ((int) ($monthCounts['minutes'] ?? 0) > 0): ?>
                <span class="dot-sep">·</span>
                <?= Ui::duration((int) $monthCounts['minutes']) ?> committed
            <?php endif; ?>
        </p>
    </div>

    <div class="page-head__actions">
        <?php if ($canManage): ?>
            <a class="btn btn--secondary" href="<?= Ui::e(Url::to('/availability')) ?>">
                <?= Ui::icon('calendar-x') ?><span>Block time</span>
            </a>
            <a class="btn btn--primary" href="<?= Ui::e(Url::to('/appointments/new')) ?>">
                <?= Ui::icon('plus') ?><span>New appointment</span>
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="grid grid--sidebar-right">
    <div class="stack">
        <div class="calendar">
            <div class="calendar__toolbar" data-calendar-toolbar>
                <div class="calendar__nav">
                    <button type="button" class="icon-btn" data-calendar-prev aria-label="Previous">
                        <?= Ui::icon('chevron-left') ?>
                    </button>
                    <button type="button" class="btn btn--secondary btn--sm" data-calendar-today>Today</button>
                    <button type="button" class="icon-btn" data-calendar-next aria-label="Next">
                        <?= Ui::icon('chevron-right') ?>
                    </button>
                </div>

                <span class="calendar__period" data-calendar-period><?= Ui::e($monthLabel) ?></span>

                <div class="calendar__tools">
                    <button type="button" class="icon-btn calendar__filter-toggle" data-filter-toggle
                            aria-expanded="false" aria-label="Filter the calendar" title="Filter the calendar">
                        <?= Ui::icon('filter') ?>
                    </button>

                    <div class="segmented" role="group" aria-label="Calendar view">
                        <button type="button" class="segmented__item<?= $view === 'month' ? ' is-active' : '' ?>"
                                data-calendar-view="month">Month</button>
                        <button type="button" class="segmented__item<?= $view === 'week' ? ' is-active' : '' ?>"
                                data-calendar-view="week">Week</button>
                        <button type="button" class="segmented__item<?= $view === 'day' ? ' is-active' : '' ?>"
                                data-calendar-view="day">Day</button>
                        <button type="button" class="segmented__item<?= $view === 'agenda' ? ' is-active' : '' ?>"
                                data-calendar-view="agenda">Agenda</button>
                    </div>
                </div>
            </div>

            <?php // Colour is the way in: every chip wears the colour of its category. ?>
            <div class="cal-filters" data-calendar-filters>
                <div class="cal-filters__chips">
                    <?php foreach ($categories as $category): ?>
                        <button type="button" class="cal-chip" aria-pressed="true"
                                data-filter="cat:<?= (int) $category['id'] ?>"
                                style="--chip:<?= Ui::e((string) $category['colour']) ?>">
                            <span class="cal-chip__key" aria-hidden="true"></span>
                            <span class="cal-chip__name"><?= Ui::e((string) $category['name']) ?></span>
                            <span class="cal-chip__count" data-filter-count>0</span>
                        </button>
                    <?php endforeach; ?>

                    <button type="button" class="cal-chip" aria-pressed="true"
                            data-filter="cat:0" style="--chip:#1557B0">
                        <span class="cal-chip__key" aria-hidden="true"></span>
                        <span class="cal-chip__name">Uncategorised</span>
                        <span class="cal-chip__count" data-filter-count>0</span>
                    </button>

                    <button type="button" class="cal-chip" aria-pressed="true"
                            data-filter="private" style="--chip:#3A3A44">
                        <span class="cal-chip__key" aria-hidden="true"></span>
                        <span class="cal-chip__name">Confidential</span>
                        <span class="cal-chip__count" data-filter-count>0</span>
                    </button>

                    <button type="button" class="cal-chip" aria-pressed="true"
                            data-filter="kind:block" style="--chip:#98A2B3">
                        <span class="cal-chip__key" aria-hidden="true"></span>
                        <span class="cal-chip__name">Blocked time</span>
                        <span class="cal-chip__count" data-filter-count>0</span>
                    </button>
                </div>

                <div class="cal-filters__foot">
                    <label class="sr-only" for="cal-status">Status</label>
                    <select class="select select--sm" id="cal-status" data-calendar-status>
                        <?php foreach ($statusFilters as $value => $label): ?>
                            <option value="<?= Ui::e($value) ?>"><?= Ui::e($label) ?></option>
                        <?php endforeach; ?>
                    </select>

                    <button type="button" class="btn btn--ghost btn--sm" data-filter-reset>
                        <?= Ui::icon('refresh') ?><span>Reset</span>
                    </button>
                </div>
            </div>

            <div data-calendar
                 data-view="<?= Ui::e($view) ?>"
                 data-date="<?= Ui::e($date) ?>"
                 data-can-manage="<?= $canManage ? '1' : '0' ?>"
                 data-twelve-hour="<?= $twelveHour ? '1' : '0' ?>">
                <div data-calendar-body>
                    <div style="padding:1.2rem">
                        <div class="skeleton skeleton--title"></div>
                        <div class="skeleton skeleton--block mb-2"></div>
                        <div class="skeleton skeleton--block"></div>
                    </div>
                </div>
            </div>

            <div class="calendar__foot">
                <span data-calendar-summary>Loading…</span>
                <span class="calendar__keys">
                    <span class="calendar__key"><kbd>←</kbd><kbd>→</kbd> move</span>
                    <span class="calendar__key"><kbd>T</kbd> today</span>
                    <span class="calendar__key"><kbd>M</kbd><kbd>W</kbd><kbd>D</kbd><kbd>A</kbd> views</span>
                </span>
            </div>
        </div>

        <?php if ($canManage): ?>
            <?= Ui::notice(
                'Drag an appointment to a different day or time to reschedule it — you will be asked for a reason and '
                . 'the visitor will be notified. Double-click an empty slot in week or day view to create one. '
                . 'Tap a date to open that day on its own.',
                'info',
                'Working with the calendar'
            ) ?>
        <?php endif; ?>
    </div>

    <div class="stack">
        <section class="card">
            <div class="card__head"><h2>This month</h2></div>
            <div class="card__body">
                <div class="facts">
                    <div class="fact">
                        <span class="fact__label">Total</span>
                        <span class="fact__value"><?= (int) ($monthCounts['total'] ?? 0) ?></span>
                    </div>
                    <div class="fact">
                        <span class="fact__label">Scheduled</span>
                        <span class="fact__value"><?= (int) ($monthCounts['scheduled'] ?? 0) ?></span>
                    </div>
                    <div class="fact">
                        <span class="fact__label">Completed</span>
                        <span class="fact__value"><?= (int) ($monthCounts['completed'] ?? 0) ?></span>
                    </div>
                    <div class="fact">
                        <span class="fact__label">Cancelled</span>
                        <span class="fact__value"><?= (int) ($monthCounts['cancelled'] ?? 0) ?></span>
                    </div>
                    <?php if ((int) ($monthCounts['private_count'] ?? 0) > 0): ?>
                        <div class="fact">
                            <span class="fact__label">Confidential</span>
                            <span class="fact__value"><?= (int) $monthCounts['private_count'] ?></span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <section class="card">
            <div class="card__head">
                <h2>Colour key</h2>
                <?php if (Auth::can('categories.manage')): ?>
                    <a class="btn btn--ghost btn--sm" href="<?= Ui::e(Url::to('/admin/categories')) ?>">
                        <span>Edit</span><?= Ui::icon('arrow-right') ?>
                    </a>
                <?php endif; ?>
            </div>
            <div class="card__body">
                <p class="tiny muted mt-0 mb-2">
                    Each appointment takes the colour of its category, so a week can be read at a glance.
                </p>

                <div class="legend legend--stacked">
                    <?php foreach ($categories as $category): ?>
                        <span class="legend__item">
                            <span class="legend__key" style="background:<?= Ui::e((string) $category['colour']) ?>"></span>
                            <span><?= Ui::e((string) $category['name']) ?></span>
                        </span>
                    <?php endforeach; ?>

                    <span class="legend__item">
                        <span class="legend__key" style="background:#3A3A44"></span>
                        <span>Confidential appointment</span>
                    </span>
                    <span class="legend__item">
                        <span class="legend__key" style="background:#98A2B3"></span>
                        <span>Blocked — leave, travel, engagements</span>
                    </span>
                    <span class="legend__item">
                        <span class="legend__key" style="background:#C9A227"></span>
                        <span>Public holiday</span>
                    </span>
                </div>

                <div class="divider divider--soft"></div>

                <p class="tiny muted mt-0 mb-2">
                    The status is shown by the dot on each chip.
                </p>

                <div class="legend legend--stacked">
                    <?php foreach ($statuses as $slug => $status): ?>
                        <span class="legend__item">
                            <span class="legend__dot" style="background:<?= Ui::e($status['colour']) ?>"></span>
                            <span><?= Ui::e($status['name']) ?></span>
                        </span>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <?php if ($blocks !== []): ?>
            <section class="card">
                <div class="card__head">
                    <h2>Blocked periods</h2>
                    <?php if (Auth::can('availability.manage')): ?>
                        <a class="btn btn--ghost btn--sm" href="<?= Ui::e(Url::to('/availability')) ?>">
                            <span>Manage</span><?= Ui::icon('arrow-right') ?>
                        </a>
                    <?php endif; ?>
                </div>

                <div class="card__body card__body--tight">
                    <?php foreach ($blocks as $block): ?>
                        <div class="row row--between small" style="padding:.35rem .4rem">
                            <span class="flex-1">
                                <strong><?= Ui::e($block['title']) ?></strong>
                                <span class="cell-sub"><?= Ui::e(Ui::reasonTypeLabel((string) $block['reason_type'])) ?></span>
                            </span>
                            <span class="tiny muted nowrap text-right">
                                <?= Ui::e(Dates::shortDate((string) $block['start_date'])) ?>
                                <?php if ($block['start_date'] !== $block['end_date']): ?>
                                    <br>to <?= Ui::e(Dates::shortDate((string) $block['end_date'])) ?>
                                <?php endif; ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($holidays !== []): ?>
            <section class="card">
                <div class="card__head"><h2>Public holidays</h2></div>
                <div class="card__body card__body--tight">
                    <?php foreach ($holidays as $holiday): ?>
                        <div class="row row--between small" style="padding:.3rem .4rem">
                            <span><?= Ui::e($holiday['name']) ?></span>
                            <span class="tiny muted nowrap">
                                <?= Ui::e((new DateTimeImmutable((string) $holiday['holiday_date']))->format('j M')) ?>
                                <?php if ((int) $holiday['is_recurring_yearly'] === 1): ?>
                                    <?= Ui::icon('refresh') ?>
                                <?php endif; ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                    <p class="tiny muted mt-2 mb-0" style="padding:0 .4rem">
                        Movable feasts such as Easter and Eid change each year and must be added by the office.
                    </p>
                </div>
            </section>
        <?php endif; ?>
    </div>
</div>
