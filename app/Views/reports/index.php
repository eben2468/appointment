<?php
/**
 * @var array  $reports
 * @var array  $filters
 * @var array  $summary
 * @var array  $trend
 * @var array  $categories
 * @var array  $statuses
 * @var string $periodLabel
 * @var array  $options
 */

use App\Core\Auth;
use App\Core\Url;
use App\Core\View;
use App\Support\Ui;
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([['label' => 'Reports']]) ?>
        <h1>Reports</h1>
        <p class="page-head__meta">
            <?= Ui::e($periodLabel) ?>
            <span class="dot-sep">·</span>
            every figure is counted from the appointment records, not estimated
        </p>
    </div>

    <?php if (Auth::can('reports.export')): ?>
        <div class="page-head__actions">
            <div class="dropdown">
                <button type="button" class="btn btn--primary" data-dropdown-toggle aria-expanded="false">
                    <?= Ui::icon('download') ?><span>Export the summary</span><?= Ui::icon('chevron-down') ?>
                </button>
                <div class="dropdown__panel">
                    <div class="dropdown__label">Current period and filters</div>
                    <a class="menu-item" href="<?= Ui::e(Url::to('/reports/summary/export/pdf', $filters)) ?>">
                        <?= Ui::icon('file-text') ?><span>PDF</span>
                    </a>
                    <a class="menu-item" href="<?= Ui::e(Url::to('/reports/summary/export/xlsx', $filters)) ?>">
                        <?= Ui::icon('table') ?><span>Excel workbook</span>
                    </a>
                    <a class="menu-item" href="<?= Ui::e(Url::to('/reports/summary/export/csv', $filters)) ?>">
                        <?= Ui::icon('list') ?><span>CSV</span>
                    </a>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<div class="stack">
    <div class="card card--flush">
        <?= View::partial('partials/report-filters', [
            'filters' => $filters, 'options' => $options, 'action' => '/reports',
        ]) ?>
    </div>

    <section class="stat-row">
        <div class="stat">
            <span class="stat__label"><?= Ui::icon('calendar') ?>Appointments</span>
            <span class="stat__value"><?= number_format($summary['total']) ?></span>
            <span class="stat__note"><?= (int) $summary['distinct_visitors'] ?> distinct visitors</span>
        </div>
        <div class="stat stat--ok">
            <span class="stat__label"><?= Ui::icon('check-circle') ?>Completed</span>
            <span class="stat__value"><?= number_format($summary['completed']) ?></span>
            <span class="stat__note"><strong><?= $summary['completion_rate'] ?>%</strong> of the period</span>
        </div>
        <div class="stat stat--warn">
            <span class="stat__label"><?= Ui::icon('calendar-x') ?>Cancelled</span>
            <span class="stat__value"><?= number_format($summary['cancelled']) ?></span>
            <span class="stat__note"><strong><?= $summary['cancellation_rate'] ?>%</strong> cancellation rate</span>
        </div>
        <div class="stat stat--danger">
            <span class="stat__label"><?= Ui::icon('user-x') ?>No-shows</span>
            <span class="stat__value"><?= number_format($summary['no_show']) ?></span>
            <span class="stat__note"><strong><?= $summary['no_show_rate'] ?>%</strong> did not attend</span>
        </div>
        <div class="stat stat--gold">
            <span class="stat__label"><?= Ui::icon('clock') ?>Time committed</span>
            <span class="stat__value" style="font-size:1.3rem"><?= Ui::duration((int) $summary['total_minutes']) ?></span>
            <span class="stat__note">averaging <?= $summary['average_minutes'] ?> min each</span>
        </div>
        <div class="stat stat--info">
            <span class="stat__label"><?= Ui::icon('timer') ?>Decision time</span>
            <span class="stat__value" style="font-size:1.3rem">
                <?= $summary['response_hours'] === null ? '—' : $summary['response_hours'] . ' hrs' ?>
            </span>
            <span class="stat__note">request to approval, on average</span>
        </div>
    </section>

    <div class="grid grid--dash">
        <section class="card">
            <div class="card__head">
                <div>
                    <h2>Appointments over the past year</h2>
                    <div class="card__head-note">Scheduled against completed and cancelled, month by month.</div>
                </div>
                <a class="btn btn--ghost btn--sm" href="<?= Ui::e(Url::to('/reports/trends', $filters)) ?>">
                    <span>Open</span><?= Ui::icon('arrow-right') ?>
                </a>
            </div>
            <div class="card__body">
                <?= Ui::chart('lines', $trend, [
                    'data-chart-series' => json_encode([
                        ['key' => 'total', 'label' => 'All appointments', 'colour' => '#1557B0'],
                        ['key' => 'completed', 'label' => 'Completed', 'colour' => '#067647'],
                        ['key' => 'cancelled', 'label' => 'Cancelled', 'colour' => '#B42318'],
                    ]),
                ]) ?>
            </div>
        </section>

        <section class="card">
            <div class="card__head">
                <h2>By status</h2>
            </div>
            <div class="card__body">
                <?= Ui::chart('distribution', $statuses) ?>
            </div>
        </section>
    </div>

    <section class="card">
        <div class="card__head">
            <div>
                <h2>What the office is asked about</h2>
                <div class="card__head-note"><?= Ui::e($periodLabel) ?></div>
            </div>
            <a class="btn btn--ghost btn--sm" href="<?= Ui::e(Url::to('/reports/categories', $filters)) ?>">
                <span>Full report</span><?= Ui::icon('arrow-right') ?>
            </a>
        </div>
        <div class="card__body">
            <?= Ui::chart('distribution', $categories) ?>
        </div>
    </section>

    <section>
        <h2 class="mb-2" style="font-size:1.05rem">All reports</h2>

        <div class="grid grid--3">
            <?php foreach ($reports as $slug => [$label, $description, $iconName]): ?>
                <a class="card" style="color:inherit" href="<?= Ui::e(Url::to('/reports/' . $slug, $filters)) ?>">
                    <div class="card__body">
                        <div class="row row--top gap-2">
                            <span class="choice__icon"><?= Ui::icon($iconName) ?></span>
                            <span class="flex-1">
                                <span class="strong" style="display:block;margin-bottom:.2rem"><?= Ui::e($label) ?></span>
                                <span class="small subtle"><?= Ui::e($description) ?></span>
                            </span>
                        </div>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    </section>
</div>
