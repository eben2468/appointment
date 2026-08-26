<?php
/**
 * One report. The body switches on $report; the frame, filters and export menu
 * are shared so every report behaves the same way.
 *
 * @var string $report
 * @var array  $meta
 * @var array  $reports
 * @var array  $filters
 * @var string $periodLabel
 * @var array  $options
 * @var array  $summary
 */

use App\Core\Auth;
use App\Core\Dates;
use App\Core\Str;
use App\Core\Url;
use App\Core\View;
use App\Support\Ui;
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([
            ['label' => 'Reports', 'href' => '/reports'],
            ['label' => $meta[0]],
        ]) ?>
        <h1><?= Ui::e($meta[0]) ?></h1>
        <p class="page-head__meta">
            <?= Ui::e($meta[1]) ?>
            <span class="dot-sep">·</span>
            <?= Ui::e($periodLabel) ?>
        </p>
    </div>

    <div class="page-head__actions">
        <?php if (Auth::can('reports.export')): ?>
            <div class="dropdown">
                <button type="button" class="btn btn--primary" data-dropdown-toggle aria-expanded="false">
                    <?= Ui::icon('download') ?><span>Export</span><?= Ui::icon('chevron-down') ?>
                </button>
                <div class="dropdown__panel">
                    <div class="dropdown__label">This report, as shown</div>
                    <a class="menu-item" href="<?= Ui::e(Url::to('/reports/' . $report . '/export/pdf', $filters)) ?>">
                        <?= Ui::icon('file-text') ?><span>PDF</span>
                    </a>
                    <a class="menu-item" href="<?= Ui::e(Url::to('/reports/' . $report . '/export/xlsx', $filters)) ?>">
                        <?= Ui::icon('table') ?><span>Excel workbook</span>
                    </a>
                    <a class="menu-item" href="<?= Ui::e(Url::to('/reports/' . $report . '/export/csv', $filters)) ?>">
                        <?= Ui::icon('list') ?><span>CSV</span>
                    </a>
                </div>
            </div>
        <?php endif; ?>

        <button type="button" class="btn btn--secondary" onclick="window.print()">
            <?= Ui::icon('printer') ?><span>Print</span>
        </button>
    </div>
</div>

<div class="stack">
    <div class="card card--flush no-print">
        <?= View::partial('partials/report-filters', [
            'filters' => $filters, 'options' => $options, 'action' => '/reports/' . $report,
        ]) ?>
    </div>

    <section class="stat-row">
        <div class="stat">
            <span class="stat__label"><?= Ui::icon('calendar') ?>Appointments</span>
            <span class="stat__value"><?= number_format($summary['total']) ?></span>
        </div>
        <div class="stat stat--ok">
            <span class="stat__label"><?= Ui::icon('check-circle') ?>Completed</span>
            <span class="stat__value"><?= number_format($summary['completed']) ?></span>
        </div>
        <div class="stat stat--warn">
            <span class="stat__label"><?= Ui::icon('calendar-x') ?>Cancelled</span>
            <span class="stat__value"><?= number_format($summary['cancelled']) ?></span>
        </div>
        <div class="stat stat--danger">
            <span class="stat__label"><?= Ui::icon('user-x') ?>No-shows</span>
            <span class="stat__value"><?= number_format($summary['no_show']) ?></span>
        </div>
    </section>

    <?php if ($summary['total'] === 0): ?>
        <div class="card">
            <?= Ui::empty(
                'No appointments in this period',
                'Widen the date range, or clear a filter, to see figures here.',
                'bar-chart',
                '<a class="btn btn--secondary btn--sm" href="' . Ui::e(Url::to('/reports/' . $report)) . '">Reset the filters</a>'
            ) ?>
        </div>
    <?php else: ?>

        <?php if ($report === 'trends'): ?>
            <section class="card">
                <div class="card__head"><h2>Month by month</h2></div>
                <div class="card__body">
                    <?= Ui::chart('lines', $trend, [
                        'data-chart-series' => json_encode([
                            ['key' => 'total', 'label' => 'All', 'colour' => '#1557B0'],
                            ['key' => 'completed', 'label' => 'Completed', 'colour' => '#067647'],
                            ['key' => 'cancelled', 'label' => 'Cancelled', 'colour' => '#B42318'],
                            ['key' => 'no_show', 'label' => 'No-show', 'colour' => '#B54708'],
                        ]),
                    ]) ?>
                </div>
            </section>

            <section class="card card--flush">
                <div class="card__head"><h2>Detail</h2></div>
                <div class="table-wrap">
                    <table class="table table--compact table--responsive">
                        <thead>
                            <tr>
                                <th>Month</th><th class="is-numeric">Total</th><th class="is-numeric">Scheduled</th>
                                <th class="is-numeric">Pending</th><th class="is-numeric">Completed</th>
                                <th class="is-numeric">Cancelled</th><th class="is-numeric">Declined</th>
                                <th class="is-numeric">No-show</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($trend as $row): ?>
                            <tr>
                                <td data-label="Month"><span class="cell-primary"><?= Ui::e($row['label']) ?></span></td>
                                <td class="is-numeric" data-label="Total"><strong><?= (int) $row['total'] ?></strong></td>
                                <td class="is-numeric" data-label="Scheduled"><?= (int) $row['scheduled'] ?></td>
                                <td class="is-numeric" data-label="Pending"><?= (int) $row['pending'] ?></td>
                                <td class="is-numeric" data-label="Completed"><?= (int) $row['completed'] ?></td>
                                <td class="is-numeric" data-label="Cancelled"><?= (int) $row['cancelled'] ?></td>
                                <td class="is-numeric" data-label="Declined"><?= (int) $row['declined'] ?></td>
                                <td class="is-numeric" data-label="No-show"><?= (int) $row['no_show'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>

        <?php elseif ($report === 'categories'): ?>
            <div class="grid grid--dash">
                <section class="card">
                    <div class="card__head"><h2>By category</h2></div>
                    <div class="card__body"><?= Ui::chart('distribution', $categories) ?></div>
                </section>
                <section class="card">
                    <div class="card__head"><h2>By format</h2></div>
                    <div class="card__body"><?= Ui::chart('distribution', $modes) ?></div>
                </section>
            </div>

            <section class="card card--flush">
                <div class="card__head"><h2>Detail</h2></div>
                <div class="table-wrap">
                    <table class="table table--responsive">
                        <thead>
                            <tr>
                                <th>Category</th><th class="is-numeric">Total</th><th class="is-numeric">Completed</th>
                                <th class="is-numeric">Cancelled</th><th class="is-numeric">No-show</th>
                                <th class="is-numeric">Time booked</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($categories as $row): ?>
                            <tr>
                                <td data-label="Category"><?= Ui::category($row['label'], $row['colour']) ?></td>
                                <td class="is-numeric" data-label="Total"><strong><?= (int) $row['total'] ?></strong></td>
                                <td class="is-numeric" data-label="Completed"><?= (int) $row['completed'] ?></td>
                                <td class="is-numeric" data-label="Cancelled"><?= (int) $row['cancelled'] ?></td>
                                <td class="is-numeric" data-label="No-show"><?= (int) $row['no_show'] ?></td>
                                <td class="is-numeric" data-label="Time booked"><?= Ui::duration((int) $row['minutes']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>

        <?php elseif ($report === 'visitors'): ?>
            <div class="grid grid--dash">
                <section class="card">
                    <div class="card__head"><h2>Organisations most often seen</h2></div>
                    <div class="card__body"><?= Ui::chart('distribution', $organisations) ?></div>
                </section>
                <section class="card">
                    <div class="card__head"><h2>New against returning</h2></div>
                    <div class="card__body"><?= Ui::chart('distribution', $mix) ?></div>
                </section>
            </div>

            <section class="card card--flush">
                <div class="card__head"><h2>Most frequent visitors</h2></div>
                <div class="table-wrap">
                    <table class="table table--responsive">
                        <thead>
                            <tr>
                                <th>Visitor</th><th>Contact</th><th class="is-numeric">Total</th>
                                <th class="is-numeric">Completed</th><th class="is-numeric">Cancelled</th>
                                <th class="is-numeric">No-show</th><th>Last seen</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($top as $row): ?>
                            <tr data-href="<?= Ui::e(Url::to('/visitors/' . (int) $row['id'])) ?>">
                                <td class="is-stacked" data-label="Visitor">
                                    <?= Ui::person((string) $row['full_name'], $row['organization'] ?? null, 'sm',
                                        (int) $row['is_vip'] === 1) ?>
                                </td>
                                <td data-label="Contact">
                                    <span class="small"><?= Ui::e($row['email'] ?? $row['phone'] ?? '—') ?></span>
                                </td>
                                <td class="is-numeric" data-label="Total"><strong><?= (int) $row['total'] ?></strong></td>
                                <td class="is-numeric" data-label="Completed"><?= (int) $row['completed'] ?></td>
                                <td class="is-numeric" data-label="Cancelled"><?= (int) $row['cancelled'] ?></td>
                                <td class="is-numeric" data-label="No-show">
                                    <?php if ((int) $row['no_show'] > 0): ?>
                                        <strong style="color:var(--warn)"><?= (int) $row['no_show'] ?></strong>
                                    <?php else: ?>0<?php endif; ?>
                                </td>
                                <td data-label="Last seen"><?= Ui::e(Dates::shortDate((string) $row['last_date'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>

        <?php elseif ($report === 'rooms'): ?>
            <section class="card card--flush">
                <div class="card__head">
                    <div>
                        <h2>Room utilisation</h2>
                        <div class="card__head-note">Bookings and total time committed in each room.</div>
                    </div>
                </div>
                <div class="table-wrap">
                    <table class="table table--responsive">
                        <thead>
                            <tr>
                                <th>Room</th><th>Type</th><th class="is-numeric">Capacity</th>
                                <th class="is-numeric">Bookings</th><th>Share of use</th>
                                <th class="is-numeric">Time booked</th><th class="is-numeric">Visitors</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php $maxBookings = max(1, max(array_map(static fn (array $r): int => (int) $r['bookings'], $rooms))); ?>
                        <?php foreach ($rooms as $row): ?>
                            <tr>
                                <td data-label="Room"><span class="cell-primary"><?= Ui::e($row['label']) ?></span></td>
                                <td data-label="Type">
                                    <?= $row['room_type'] === null ? '—' : Ui::badge(ucfirst((string) $row['room_type']), 'ghost') ?>
                                </td>
                                <td class="is-numeric" data-label="Capacity"><?= $row['capacity'] === null ? '—' : (int) $row['capacity'] ?></td>
                                <td class="is-numeric" data-label="Bookings"><strong><?= (int) $row['bookings'] ?></strong></td>
                                <td data-label="Share of use" style="min-width:9rem">
                                    <span class="meter">
                                        <span class="meter__fill" style="width:<?= round(((int) $row['bookings'] / $maxBookings) * 100) ?>%"></span>
                                    </span>
                                </td>
                                <td class="is-numeric" data-label="Time booked"><?= Ui::duration((int) $row['minutes']) ?></td>
                                <td class="is-numeric" data-label="Visitors"><?= (int) $row['visitors'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>

        <?php elseif ($report === 'cancellations'): ?>
            <section class="card">
                <div class="card__head"><h2>Who called them off</h2></div>
                <div class="card__body"><?= Ui::chart('distribution', $cancellations['split']) ?></div>
            </section>

            <section class="card card--flush">
                <div class="card__head"><h2>Cancelled appointments</h2></div>
                <?php if ($cancellations['rows'] === []): ?>
                    <?= Ui::empty('Nothing was cancelled', 'A good period.', 'check-circle', '', true) ?>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="table table--responsive">
                            <thead>
                                <tr><th>Reference</th><th>Was due</th><th>Visitor</th><th>Category</th>
                                    <th>Cancelled by</th><th>Reason</th></tr>
                            </thead>
                            <tbody>
                            <?php foreach ($cancellations['rows'] as $row): ?>
                                <?php $hidden = (int) $row['is_private'] === 1 && !Auth::can('appointments.view_private'); ?>
                                <tr data-href="<?= Ui::e(Url::to('/appointments/' . (int) $row['id'])) ?>">
                                    <td data-label="Reference"><span class="reference"><?= Ui::e($row['reference']) ?></span></td>
                                    <td data-label="Was due">
                                        <?= Ui::whenCell((string) $row['appointment_date'], (string) $row['start_time']) ?>
                                    </td>
                                    <td data-label="Visitor">
                                        <?= $hidden ? '<span class="muted">Private appointment</span>'
                                            : Ui::e($row['visitor_name'] ?? '—') ?>
                                        <?php if (!$hidden && !empty($row['visitor_organization'])): ?>
                                            <span class="cell-sub"><?= Ui::e($row['visitor_organization']) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Category"><?= Ui::e($row['category_name'] ?? '—') ?></td>
                                    <td data-label="Cancelled by">
                                        <?= (int) $row['cancelled_by_visitor'] === 1
                                            ? Ui::badge('The visitor', 'gold')
                                            : Ui::e(trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? '')) ?: 'The office') ?>
                                    </td>
                                    <td data-label="Reason">
                                        <span class="clamp-2 small"><?= Ui::e($row['cancellation_reason'] ?? '—') ?></span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>

        <?php elseif ($report === 'no-shows'): ?>
            <section class="card card--flush">
                <div class="card__head">
                    <div>
                        <h2>Visitors who did not attend</h2>
                        <div class="card__head-note">
                            The last column counts every no-show that visitor has, across all time.
                        </div>
                    </div>
                </div>

                <?php if ($noShows === []): ?>
                    <?= Ui::empty('No no-shows in this period', 'Everybody who was expected came.', 'check-circle', '', true) ?>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="table table--responsive">
                            <thead>
                                <tr><th>Reference</th><th>Was due</th><th>Visitor</th><th>Contact</th>
                                    <th>Category</th><th class="is-numeric">Their no-shows</th></tr>
                            </thead>
                            <tbody>
                            <?php foreach ($noShows as $row): ?>
                                <?php $hidden = (int) $row['is_private'] === 1 && !Auth::can('appointments.view_private'); ?>
                                <tr class="<?= (int) $row['visitor_no_shows'] > 1 ? 'is-flagged' : '' ?>"
                                    data-href="<?= Ui::e(Url::to('/appointments/' . (int) $row['id'])) ?>">
                                    <td data-label="Reference"><span class="reference"><?= Ui::e($row['reference']) ?></span></td>
                                    <td data-label="Was due">
                                        <?= Ui::whenCell((string) $row['appointment_date'], (string) $row['start_time']) ?>
                                    </td>
                                    <td data-label="Visitor">
                                        <?= $hidden ? '<span class="muted">Private appointment</span>'
                                            : Ui::e($row['visitor_name'] ?? '—') ?>
                                        <?php if (!$hidden && !empty($row['visitor_organization'])): ?>
                                            <span class="cell-sub"><?= Ui::e($row['visitor_organization']) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Contact">
                                        <span class="small"><?= $hidden ? '—' : Ui::e($row['visitor_email'] ?? $row['visitor_phone'] ?? '—') ?></span>
                                    </td>
                                    <td data-label="Category"><?= Ui::e($row['category_name'] ?? '—') ?></td>
                                    <td class="is-numeric" data-label="Their no-shows">
                                        <?php if ((int) $row['visitor_no_shows'] > 1): ?>
                                            <strong style="color:var(--danger)"><?= (int) $row['visitor_no_shows'] ?></strong>
                                        <?php else: ?>1<?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>

        <?php elseif ($report === 'demand'): ?>
            <section class="card">
                <div class="card__head">
                    <div>
                        <h2>Busiest hours</h2>
                        <div class="card__head-note">When appointments actually start.</div>
                    </div>
                </div>
                <div class="card__body"><?= Ui::chart('bars', $byHour, ['data-height' => '200']) ?></div>
            </section>

            <section class="card">
                <div class="card__head">
                    <div>
                        <h2>Busiest days of the week</h2>
                        <div class="card__head-note">Useful when deciding where to protect thinking time.</div>
                    </div>
                </div>
                <div class="card__body"><?= Ui::chart('bars', $byWeekday, ['data-height' => '200']) ?></div>
            </section>

        <?php elseif ($report === 'follow-ups'): ?>
            <section class="stat-row">
                <div class="stat">
                    <span class="stat__label"><?= Ui::icon('clipboard') ?>Tasks raised</span>
                    <span class="stat__value"><?= (int) $followUps['total'] ?></span>
                </div>
                <div class="stat stat--ok">
                    <span class="stat__label"><?= Ui::icon('check-circle') ?>Completed</span>
                    <span class="stat__value"><?= (int) $followUps['completed'] ?></span>
                </div>
                <div class="stat stat--info">
                    <span class="stat__label"><?= Ui::icon('activity') ?>Still open</span>
                    <span class="stat__value"><?= (int) ($followUps['pending'] + $followUps['in_progress']) ?></span>
                </div>
                <div class="stat <?= $followUps['overdue'] > 0 ? 'stat--danger' : 'stat--muted' ?>">
                    <span class="stat__label"><?= Ui::icon('alert-circle') ?>Overdue</span>
                    <span class="stat__value"><?= (int) $followUps['overdue'] ?></span>
                </div>
            </section>

            <section class="card card--flush">
                <div class="card__head"><h2>By owner</h2></div>
                <div class="table-wrap">
                    <table class="table table--responsive">
                        <thead>
                            <tr><th>Owner</th><th class="is-numeric">Tasks</th><th class="is-numeric">Completed</th>
                                <th class="is-numeric">Overdue</th><th>Completion</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($followUps['by_owner'] as $row): ?>
                            <?php $rate = (int) $row['total'] > 0 ? round(((int) $row['completed'] / (int) $row['total']) * 100) : 0; ?>
                            <tr>
                                <td data-label="Owner"><?= Ui::e(trim((string) $row['label']) ?: 'Unassigned') ?></td>
                                <td class="is-numeric" data-label="Tasks"><strong><?= (int) $row['total'] ?></strong></td>
                                <td class="is-numeric" data-label="Completed"><?= (int) $row['completed'] ?></td>
                                <td class="is-numeric" data-label="Overdue">
                                    <?php if ((int) $row['overdue'] > 0): ?>
                                        <strong style="color:var(--danger)"><?= (int) $row['overdue'] ?></strong>
                                    <?php else: ?>0<?php endif; ?>
                                </td>
                                <td data-label="Completion" style="min-width:9rem">
                                    <span class="meter">
                                        <span class="meter__fill <?= $rate >= 75 ? 'meter__fill--ok' : ($rate >= 40 ? 'meter__fill--warn' : 'meter__fill--danger') ?>"
                                              style="width:<?= $rate ?>%"></span>
                                    </span>
                                    <span class="cell-sub"><?= $rate ?>%</span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>

        <?php else: ?>
            <div class="grid grid--dash">
                <section class="card">
                    <div class="card__head"><h2>By status</h2></div>
                    <div class="card__body"><?= Ui::chart('distribution', $statuses) ?></div>
                </section>
                <section class="card">
                    <div class="card__head"><h2>By format</h2></div>
                    <div class="card__body"><?= Ui::chart('distribution', $modes) ?></div>
                </section>
            </div>

            <section class="card">
                <div class="card__head"><h2>By category</h2></div>
                <div class="card__body"><?= Ui::chart('distribution', $categories) ?></div>
            </section>

            <section class="card card--flush">
                <div class="card__head">
                    <div>
                        <h2>Appointments in this period</h2>
                        <div class="card__head-note">
                            Showing up to 500 records. Export for the complete set.
                        </div>
                    </div>
                </div>
                <div class="table-wrap">
                    <table class="table table--compact table--responsive">
                        <thead>
                            <tr><th>Reference</th><th>When</th><th>Visitor</th><th>Category</th>
                                <th>Room</th><th>Status</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach (array_slice($rows, 0, 500) as $row): ?>
                            <?php $hidden = (int) $row['is_private'] === 1 && !Auth::can('appointments.view_private'); ?>
                            <tr>
                                <td data-label="Reference"><span class="reference"><?= Ui::e($row['reference']) ?></span></td>
                                <td data-label="When">
                                    <?= Ui::whenCell((string) $row['appointment_date'], (string) $row['start_time'], (string) $row['end_time']) ?>
                                </td>
                                <td data-label="Visitor">
                                    <?= $hidden ? '<span class="muted">Private</span>' : Ui::e($row['visitor_name'] ?? '—') ?>
                                </td>
                                <td data-label="Category"><?= Ui::e($row['category_name'] ?? '—') ?></td>
                                <td data-label="Room"><?= Ui::e($row['room_name'] ?? '—') ?></td>
                                <td data-label="Status"><?= Ui::status((string) $row['status']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php endif; ?>
    <?php endif; ?>

    <p class="small muted text-center no-print">
        <?= Ui::e($meta[0]) ?> · <?= Ui::e($periodLabel) ?> ·
        generated <?= Ui::e(Dates::now()->format('j M Y, H:i')) ?> from live records.
    </p>
</div>
