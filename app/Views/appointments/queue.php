<?php
/**
 * The requests queue — what the Secretary works through each morning.
 *
 * @var array  $rows
 * @var array  $meta
 * @var string $tab
 * @var array  $tabCounts
 * @var string $search
 * @var array  $query
 */

use App\Core\Auth;
use App\Core\Url;
use App\Core\View;
use App\Support\Ui;

$copy = [
    'pending'     => ['Awaiting your decision', 'Requests submitted through the portal or by staff, in order of priority and then age.'],
    'info'        => ['Waiting on the requester', 'You have asked these people for more information. They are not yet decided.'],
    'alternative' => ['Alternative times offered', 'You proposed a different time. These are on the schedule but the visitor may still object.'],
    'decided'     => ['Declined and cancelled', 'Kept for the record and included in reports.'],
];
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([['label' => 'Requests']]) ?>
        <h1>Appointment requests</h1>
        <p class="page-head__meta"><?= Ui::e($copy[$tab][1] ?? '') ?></p>
    </div>

    <div class="page-head__actions">
        <a class="btn btn--secondary" href="<?= Ui::e(Url::to('/appointments')) ?>">
            <?= Ui::icon('clipboard') ?><span>Full register</span>
        </a>
        <?php if (Auth::can('appointments.create')): ?>
            <a class="btn btn--primary" href="<?= Ui::e(Url::to('/appointments/new')) ?>">
                <?= Ui::icon('plus') ?><span>New appointment</span>
            </a>
        <?php endif; ?>
    </div>
</div>

<?= Ui::tabs([
    ['label' => 'Pending', 'href' => '/requests?tab=pending', 'icon' => 'inbox',
     'active' => $tab === 'pending', 'count' => $tabCounts['pending']],
    ['label' => 'Awaiting reply', 'href' => '/requests?tab=info', 'icon' => 'help',
     'active' => $tab === 'info', 'count' => $tabCounts['info']],
    ['label' => 'Alternative offered', 'href' => '/requests?tab=alternative', 'icon' => 'calendar-clock',
     'active' => $tab === 'alternative', 'count' => $tabCounts['alternative']],
    ['label' => 'Declined & cancelled', 'href' => '/requests?tab=decided', 'icon' => 'x-circle',
     'active' => $tab === 'decided'],
]) ?>

<div class="card card--flush">
    <div class="card__head">
        <div>
            <h2><?= Ui::e($copy[$tab][0] ?? 'Requests') ?></h2>
            <div class="card__head-note"><?= number_format($meta['total']) ?> request<?= $meta['total'] === 1 ? '' : 's' ?></div>
        </div>
    </div>

    <form class="toolbar" method="get" action="<?= Ui::e(Url::to('/requests')) ?>">
        <input type="hidden" name="tab" value="<?= Ui::e($tab) ?>">
        <div class="toolbar__search">
            <?= Ui::icon('search') ?>
            <label class="sr-only" for="queue-search">Search requests</label>
            <input class="input" type="search" id="queue-search" name="search" data-autosubmit
                   value="<?= Ui::e($search) ?>" placeholder="Search this queue…">
        </div>
        <div class="toolbar__spacer"></div>
        <?php if ($tab === 'pending' && $meta['total'] > 0): ?>
            <span class="small muted">Oldest and highest priority appear first.</span>
        <?php endif; ?>
    </form>

    <?php if ($rows === []): ?>
        <?= Ui::empty(
            match ($tab) {
                'pending'     => 'No pending appointment requests',
                'info'        => 'Nobody is being chased for information',
                'alternative' => 'No alternative times outstanding',
                default       => 'Nothing declined or cancelled',
            },
            match ($tab) {
                'pending'     => 'The queue is clear. New requests from the public portal will appear here.',
                'info'        => 'When you ask a requester for more detail, their request moves here until they reply.',
                'alternative' => 'When you offer a different time, the appointment appears here until the visitor confirms.',
                default       => 'Declined and cancelled requests are kept here for the record.',
            },
            $tab === 'pending' ? 'check-circle' : 'inbox'
        ) ?>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table table--responsive">
                <thead>
                    <tr>
                        <th>Requester</th>
                        <th>Requested for</th>
                        <th>Category</th>
                        <th>Format</th>
                        <th>Status</th>
                        <th><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    <?= View::partial('partials/appointment-rows', [
                        'rows'          => $rows,
                        'showActions'   => true,
                        'showRequested' => true,
                    ]) ?>
                </tbody>
            </table>
        </div>

        <?= Ui::pagination($meta, $query) ?>
    <?php endif; ?>
</div>
