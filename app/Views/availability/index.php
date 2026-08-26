<?php
/**
 * @var array $rules
 * @var array $blocks
 * @var array $holidays
 * @var array $preview
 * @var array $appointmentSettings
 */

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Dates;
use App\Core\Url;
use App\Support\Ui;

$canManage = Auth::can('availability.manage');
$today     = Dates::today();

$reasons = [
    'leave'      => 'Leave',
    'travel'     => 'Travel',
    'conference' => 'Conference',
    'official'   => 'Official engagement',
    'personal'   => 'Personal',
    'holiday'    => 'Holiday',
    'other'      => 'Other',
];
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([['label' => 'Availability']]) ?>
        <h1>Availability</h1>
        <p class="page-head__meta">
            When the Vice-Chancellor can be met. These settings govern the public portal, the calendar and every
            clash check in the system.
        </p>
    </div>

    <div class="page-head__actions">
        <a class="btn btn--secondary" href="<?= Ui::e(Url::to('/calendar')) ?>">
            <?= Ui::icon('calendar') ?><span>See the calendar</span>
        </a>
        <?php if (Auth::can('settings.manage')): ?>
            <a class="btn btn--secondary" href="<?= Ui::e(Url::to('/admin/settings/appointment')) ?>">
                <?= Ui::icon('sliders') ?><span>Booking rules</span>
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="stack">

    <!-- Current rules at a glance -->
    <section class="stat-row">
        <div class="stat">
            <span class="stat__label"><?= Ui::icon('clock') ?>Default meeting length</span>
            <span class="stat__value"><?= (int) $appointmentSettings['default_duration'] ?><small> min</small></span>
        </div>
        <div class="stat stat--gold">
            <span class="stat__label"><?= Ui::icon('hourglass') ?>Gap between meetings</span>
            <span class="stat__value"><?= (int) $appointmentSettings['buffer_minutes'] ?><small> min</small></span>
            <span class="stat__note">Protects against back-to-back meetings</span>
        </div>
        <div class="stat stat--info">
            <span class="stat__label"><?= Ui::icon('bell') ?>Minimum notice</span>
            <span class="stat__value"><?= (int) $appointmentSettings['min_notice_hours'] ?><small> hrs</small></span>
        </div>
        <div class="stat stat--muted">
            <span class="stat__label"><?= Ui::icon('calendar') ?>Booking window</span>
            <span class="stat__value"><?= (int) $appointmentSettings['max_advance_days'] ?><small> days</small></span>
        </div>
        <div class="stat <?= $appointmentSettings['block_pending'] ? 'stat--ok' : 'stat--warn' ?>">
            <span class="stat__label"><?= Ui::icon('lock') ?>Hold slots for pending</span>
            <span class="stat__value" style="font-size:1.15rem">
                <?= $appointmentSettings['block_pending'] ? 'Yes' : 'No' ?>
            </span>
            <span class="stat__note">
                <?= $appointmentSettings['block_pending']
                    ? 'Two people cannot request the same time'
                    : 'Several requests may compete for one slot' ?>
            </span>
        </div>
    </section>

    <!-- Fortnight preview -->
    <section class="card">
        <div class="card__head">
            <div>
                <h2>The next fortnight</h2>
                <div class="card__head-note">How these rules translate into actual availability.</div>
            </div>
        </div>

        <div class="card__body card__body--flush">
            <div class="table-wrap">
                <table class="table table--compact">
                    <thead>
                        <tr>
                            <th>Date</th><th>Day</th><th>Office hours</th>
                            <th class="is-numeric">Booked</th><th class="is-numeric">Free slots</th><th>State</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($preview as $day): ?>
                        <?php $rule = null; foreach ($rules as $r) { if ((int) $r['day_of_week'] === Dates::dayOfWeek($day['date'])) { $rule = $r; break; } } ?>
                        <tr class="<?= $day['date'] === $today ? 'is-selected' : '' ?>
                                   <?= in_array($day['status']['state'], ['closed', 'holiday', 'blocked'], true) ? 'is-muted' : '' ?>">
                            <td>
                                <span class="cell-primary"><?= Ui::e(Dates::shortDate($day['date'])) ?></span>
                                <?php if ($day['date'] === $today): ?>
                                    <span class="cell-sub">Today</span>
                                <?php endif; ?>
                            </td>
                            <td><?= Ui::e(Dates::dayName(Dates::dayOfWeek($day['date']))) ?></td>
                            <td>
                                <?php if ($rule !== null && (int) $rule['is_working_day'] === 1): ?>
                                    <?= Ui::e(Dates::humanTime((string) $rule['start_time'])) ?>
                                    – <?= Ui::e(Dates::humanTime((string) $rule['end_time'])) ?>
                                    <?php if ($rule['break_start'] !== null): ?>
                                        <span class="cell-sub">
                                            break <?= Ui::e(Dates::humanTime((string) $rule['break_start'])) ?>–<?= Ui::e(Dates::humanTime((string) $rule['break_end'])) ?>
                                        </span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="muted">Closed</span>
                                <?php endif; ?>
                            </td>
                            <td class="is-numeric"><?= (int) $day['booked'] ?></td>
                            <td class="is-numeric">
                                <?php if ($day['status']['total'] > 0): ?>
                                    <strong><?= (int) $day['status']['free'] ?></strong>
                                    <span class="muted">/ <?= (int) $day['status']['total'] ?></span>
                                <?php else: ?>
                                    <span class="muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php
                                $stateLabel = $day['status']['label'];
                                $stateSlug  = match ($day['status']['state']) {
                                    'open'    => 'confirmed',
                                    'limited' => 'pending',
                                    'full'    => 'declined',
                                    'holiday' => 'no_show',
                                    'blocked' => 'cancelled',
                                    default   => 'cancelled',
                                };
                                ?>
                                <?= Ui::status($stateSlug, $stateLabel) ?>
                                <?php if (!empty($day['status']['note'])): ?>
                                    <span class="cell-sub"><?= Ui::e($day['status']['note']) ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <!-- Weekly pattern -->
    <form class="card" method="post" action="<?= Ui::e(Url::to('/availability/hours')) ?>" data-loading>
        <?= Csrf::field() ?>

        <div class="card__head">
            <div>
                <h2>Weekly working pattern</h2>
                <div class="card__head-note">
                    Appointment slots are generated between the opening and closing times, skipping the break.
                </div>
            </div>
        </div>

        <div class="card__body card__body--flush">
            <div class="table-wrap">
                <table class="table table--responsive">
                    <thead>
                        <tr>
                            <th>Day</th><th>Open?</th><th>From</th><th>Until</th>
                            <th>Break from</th><th>Break until</th><th>Slot length</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rules as $rule): ?>
                        <?php $dow = (int) $rule['day_of_week']; ?>
                        <tr>
                            <td class="is-stacked" data-label="Day">
                                <span class="cell-primary"><?= Ui::e(Dates::dayName($dow)) ?></span>
                            </td>

                            <td data-label="Open?">
                                <input type="hidden" name="days[<?= $dow ?>][is_working_day]" value="0">
                                <label class="switch">
                                    <input type="checkbox" name="days[<?= $dow ?>][is_working_day]" value="1"
                                           <?= (int) $rule['is_working_day'] === 1 ? 'checked' : '' ?>
                                           <?= $canManage ? '' : 'disabled' ?>>
                                    <span class="switch__track"></span>
                                    <span class="sr-only">Office open on <?= Ui::e(Dates::dayName($dow)) ?></span>
                                </label>
                            </td>

                            <td data-label="From">
                                <input class="input" type="time" name="days[<?= $dow ?>][start_time]"
                                       value="<?= Ui::e(substr((string) $rule['start_time'], 0, 5)) ?>"
                                       <?= $canManage ? '' : 'disabled' ?>
                                       aria-label="Opening time on <?= Ui::e(Dates::dayName($dow)) ?>">
                            </td>

                            <td data-label="Until">
                                <input class="input" type="time" name="days[<?= $dow ?>][end_time]"
                                       value="<?= Ui::e(substr((string) $rule['end_time'], 0, 5)) ?>"
                                       <?= $canManage ? '' : 'disabled' ?>
                                       aria-label="Closing time on <?= Ui::e(Dates::dayName($dow)) ?>">
                            </td>

                            <td data-label="Break from">
                                <input class="input" type="time" name="days[<?= $dow ?>][break_start]"
                                       value="<?= Ui::e($rule['break_start'] !== null ? substr((string) $rule['break_start'], 0, 5) : '') ?>"
                                       <?= $canManage ? '' : 'disabled' ?>
                                       aria-label="Break start on <?= Ui::e(Dates::dayName($dow)) ?>">
                            </td>

                            <td data-label="Break until">
                                <input class="input" type="time" name="days[<?= $dow ?>][break_end]"
                                       value="<?= Ui::e($rule['break_end'] !== null ? substr((string) $rule['break_end'], 0, 5) : '') ?>"
                                       <?= $canManage ? '' : 'disabled' ?>
                                       aria-label="Break end on <?= Ui::e(Dates::dayName($dow)) ?>">
                            </td>

                            <td data-label="Slot length">
                                <select class="select" name="days[<?= $dow ?>][slot_minutes]" <?= $canManage ? '' : 'disabled' ?>
                                        aria-label="Slot length on <?= Ui::e(Dates::dayName($dow)) ?>">
                                    <?php foreach ([15, 20, 30, 45, 60] as $minutes): ?>
                                        <option value="<?= $minutes ?>" <?= (int) $rule['slot_minutes'] === $minutes ? 'selected' : '' ?>>
                                            <?= $minutes ?> min
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if ($canManage): ?>
            <div class="card__foot row row--between">
                <span class="small muted">
                    Changing the pattern does not move appointments already booked; you will be told how many now
                    fall outside it.
                </span>
                <button type="submit" class="btn btn--primary">
                    <?= Ui::icon('check') ?><span>Save the working pattern</span>
                </button>
            </div>
        <?php endif; ?>
    </form>

    <div class="grid grid--2">
        <!-- Blocked periods -->
        <section class="card card--flush">
            <div class="card__head">
                <div>
                    <h2>Blocked periods</h2>
                    <div class="card__head-note">Leave, travel, conferences and official engagements.</div>
                </div>
            </div>

            <?php if ($canManage): ?>
                <details>
                    <summary class="toolbar" style="cursor:pointer">
                        <span class="btn btn--secondary btn--sm"><?= Ui::icon('plus') ?><span>Block time</span></span>
                        <span class="small muted">The public portal stops offering it immediately.</span>
                    </summary>

                    <form method="post" action="<?= Ui::e(Url::to('/availability/block')) ?>"
                          style="padding:1rem;border-bottom:1px solid var(--line)" data-loading>
                        <?= Csrf::field() ?>

                        <?= Ui::field('title', 'What is it?', 'text', [
                            'required'    => true,
                            'maxlength'   => 150,
                            'placeholder' => 'Vice-Chancellors\' conference, Kumasi',
                        ]) ?>

                        <?= Ui::field('reason_type', 'Reason', 'select', [
                            'required' => true,
                            'options'  => $reasons,
                            'value'    => 'official',
                        ]) ?>

                        <div class="field-row field-row--2">
                            <?= Ui::field('start_date', 'First day', 'date', [
                                'required' => true, 'value' => $today, 'min' => Dates::addDays($today, -365),
                            ]) ?>
                            <?= Ui::field('end_date', 'Last day', 'date', [
                                'required' => true, 'value' => $today,
                            ]) ?>
                        </div>

                        <label class="check mb-2">
                            <input type="checkbox" name="is_all_day" value="1" checked data-allday-toggle>
                            <span class="check__text">
                                <span class="check__title">All day</span>
                                <span class="check__hint">Uncheck to block only part of the day.</span>
                            </span>
                        </label>

                        <div class="field-row field-row--2 hidden" data-time-fields>
                            <?= Ui::field('start_time', 'From', 'time', ['value' => '08:00']) ?>
                            <?= Ui::field('end_time', 'Until', 'time', ['value' => '12:00']) ?>
                        </div>

                        <?= Ui::field('notes', 'Notes', 'textarea', [
                            'optional' => true, 'rows' => 2, 'maxlength' => 500,
                        ]) ?>

                        <button type="submit" class="btn btn--primary btn--block">
                            <?= Ui::icon('calendar-x') ?><span>Block this period</span>
                        </button>
                    </form>
                </details>
            <?php endif; ?>

            <div class="card__body card__body--flush">
                <?php if ($blocks === []): ?>
                    <?= Ui::empty('Nothing blocked', 'Leave, travel and other absences will appear here.',
                        'calendar-x', '', true) ?>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="table table--compact table--responsive">
                            <thead><tr><th>Period</th><th>What</th><th>Reason</th><th></th></tr></thead>
                            <tbody>
                            <?php foreach ($blocks as $block): ?>
                                <?php $isPast = (string) $block['end_date'] < $today; ?>
                                <tr class="<?= $isPast ? 'is-muted' : '' ?>">
                                    <td data-label="Period">
                                        <span class="cell-primary"><?= Ui::e(Dates::shortDate((string) $block['start_date'])) ?></span>
                                        <?php if ($block['start_date'] !== $block['end_date']): ?>
                                            <span class="cell-sub">to <?= Ui::e(Dates::shortDate((string) $block['end_date'])) ?></span>
                                        <?php elseif ((int) $block['is_all_day'] === 0): ?>
                                            <span class="cell-sub">
                                                <?= Ui::e(Dates::humanTime((string) $block['start_time'])) ?>–<?= Ui::e(Dates::humanTime((string) $block['end_time'])) ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="What">
                                        <?= Ui::e($block['title']) ?>
                                        <?php if (!empty($block['notes'])): ?>
                                            <span class="cell-sub"><?= Ui::e(\App\Core\Str::limit((string) $block['notes'], 60)) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Reason">
                                        <?= Ui::badge(Ui::reasonTypeLabel((string) $block['reason_type']), 'ghost') ?>
                                        <?php if ($isPast): ?>
                                            <span class="cell-sub">Past</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="is-actions" data-label="">
                                        <?php if ($canManage): ?>
                                            <form method="post"
                                                  action="<?= Ui::e(Url::to('/availability/block/' . (int) $block['id'] . '/delete')) ?>"
                                                  onsubmit="return confirm('Remove this block? The time becomes available again.')">
                                                <?= Csrf::field() ?>
                                                <button type="submit" class="icon-btn" title="Remove" aria-label="Remove this block">
                                                    <?= Ui::icon('trash') ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <!-- Holidays -->
        <section class="card card--flush">
            <div class="card__head">
                <div>
                    <h2>Public holidays</h2>
                    <div class="card__head-note">The University is treated as closed on these dates.</div>
                </div>
            </div>

            <?php if ($canManage): ?>
                <details>
                    <summary class="toolbar" style="cursor:pointer">
                        <span class="btn btn--secondary btn--sm"><?= Ui::icon('plus') ?><span>Add a holiday</span></span>
                        <span class="small muted">Movable feasts change each year.</span>
                    </summary>

                    <form method="post" action="<?= Ui::e(Url::to('/availability/holiday')) ?>"
                          style="padding:1rem;border-bottom:1px solid var(--line)" data-loading>
                        <?= Csrf::field() ?>

                        <div class="field-row field-row--2">
                            <?= Ui::field('name', 'Holiday', 'text', [
                                'required' => true, 'maxlength' => 150, 'placeholder' => 'Good Friday',
                            ]) ?>
                            <?= Ui::field('holiday_date', 'Date', 'date', ['required' => true, 'value' => $today]) ?>
                        </div>

                        <label class="check mb-2">
                            <input type="checkbox" name="is_recurring_yearly" value="1">
                            <span class="check__text">
                                <span class="check__title">Falls on the same date every year</span>
                                <span class="check__hint">
                                    Leave unchecked for Easter, Eid and Farmers' Day, which move.
                                </span>
                            </span>
                        </label>

                        <button type="submit" class="btn btn--primary btn--block">
                            <?= Ui::icon('flag') ?><span>Add the holiday</span>
                        </button>
                    </form>
                </details>
            <?php endif; ?>

            <div class="card__body card__body--flush">
                <?php if ($holidays === []): ?>
                    <?= Ui::empty('No holidays recorded', 'Add the public holidays so nothing is booked on them.',
                        'flag', '', true) ?>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="table table--compact table--responsive">
                            <thead><tr><th>Holiday</th><th>Date</th><th>Recurs?</th><th></th></tr></thead>
                            <tbody>
                            <?php foreach ($holidays as $holiday): ?>
                                <tr>
                                    <td data-label="Holiday"><?= Ui::e($holiday['name']) ?></td>
                                    <td data-label="Date">
                                        <?= Ui::e((new DateTimeImmutable((string) $holiday['holiday_date']))->format(
                                            (int) $holiday['is_recurring_yearly'] === 1 ? 'j F' : 'j F Y'
                                        )) ?>
                                    </td>
                                    <td data-label="Recurs?">
                                        <?= (int) $holiday['is_recurring_yearly'] === 1
                                            ? Ui::badge('Every year', 'ok', 'refresh')
                                            : Ui::badge('This year only', 'ghost') ?>
                                    </td>
                                    <td class="is-actions" data-label="">
                                        <?php if ($canManage): ?>
                                            <form method="post"
                                                  action="<?= Ui::e(Url::to('/availability/holiday/' . (int) $holiday['id'] . '/delete')) ?>"
                                                  onsubmit="return confirm('Remove this holiday?')">
                                                <?= Csrf::field() ?>
                                                <button type="submit" class="icon-btn" title="Remove" aria-label="Remove this holiday">
                                                    <?= Ui::icon('trash') ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var toggle = document.querySelector('[data-allday-toggle]');
    var fields = document.querySelector('[data-time-fields]');

    if (toggle && fields) {
        var sync = function () { fields.classList.toggle('hidden', toggle.checked); };
        toggle.addEventListener('change', sync);
        sync();
    }
});
</script>
