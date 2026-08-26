<?php
/**
 * @var array $rows
 * @var array $counts
 * @var bool  $portalOpen
 */

use App\Core\Dates;
use App\Core\Url;
use App\Support\Ui;
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([['label' => 'My requests']]) ?>
        <h1>My appointment requests</h1>
        <p class="page-head__meta">
            Requests you have made to meet the Vice-Chancellor, and where each one stands.
        </p>
    </div>

    <div class="page-head__actions">
        <a class="btn btn--primary" href="<?= Ui::e(Url::to('/my/appointments/new')) ?>">
            <?= Ui::icon('calendar-plus') ?><span>Request an appointment</span>
        </a>
    </div>
</div>

<div class="stack">
    <section class="stat-row">
        <div class="stat">
            <span class="stat__label"><?= Ui::icon('clipboard') ?>All requests</span>
            <span class="stat__value"><?= (int) $counts['total'] ?></span>
        </div>
        <div class="stat stat--warn">
            <span class="stat__label"><?= Ui::icon('inbox') ?>Awaiting a decision</span>
            <span class="stat__value"><?= (int) $counts['pending'] ?></span>
        </div>
        <div class="stat stat--ok">
            <span class="stat__label"><?= Ui::icon('calendar-check') ?>Confirmed ahead</span>
            <span class="stat__value"><?= (int) $counts['upcoming'] ?></span>
        </div>
        <div class="stat stat--muted">
            <span class="stat__label"><?= Ui::icon('check-circle') ?>Meetings held</span>
            <span class="stat__value"><?= (int) $counts['completed'] ?></span>
        </div>
    </section>

    <div class="card card--flush">
        <div class="card__head">
            <h2>Your requests</h2>
        </div>

        <?php if ($rows === []): ?>
            <?= Ui::empty(
                'You have not requested an appointment yet',
                'Requests go to the Office of the Vice-Chancellor, who will confirm a time or come back to you '
                . 'with an alternative.',
                'calendar',
                '<a class="btn btn--primary btn--sm" href="' . Ui::e(Url::to('/my/appointments/new')) . '">'
                . Ui::icon('calendar-plus') . '<span>Make your first request</span></a>'
            ) ?>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table table--responsive">
                    <thead>
                        <tr>
                            <th>Reference</th><th>Subject</th><th>When</th>
                            <th>Where</th><th>Status</th><th><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr data-href="<?= Ui::e(Url::to('/my/appointments/' . (int) $row['id'])) ?>"
                            class="<?= in_array((string) $row['status'], ['cancelled', 'declined'], true) ? 'is-muted' : '' ?>">
                            <td data-label="Reference">
                                <span class="reference"><?= Ui::e($row['reference']) ?></span>
                                <span class="cell-sub">
                                    asked <?= Ui::e(Dates::relative((string) $row['created_at'])) ?>
                                </span>
                            </td>

                            <td class="is-stacked" data-label="Subject">
                                <span class="cell-primary"><?= Ui::e($row['purpose']) ?></span>
                                <?php if (!empty($row['category_name'])): ?>
                                    <div class="mt-1">
                                        <?= Ui::category($row['category_name'], $row['category_colour'] ?? null) ?>
                                    </div>
                                <?php endif; ?>
                            </td>

                            <td data-label="When">
                                <?= Ui::whenCell((string) $row['appointment_date'], (string) $row['start_time'], (string) $row['end_time']) ?>
                                <?php if ((string) $row['preferred_date'] !== (string) $row['appointment_date']): ?>
                                    <span class="cell-sub" style="text-decoration:line-through">
                                        asked for <?= Ui::e(Dates::shortDate((string) $row['preferred_date'])) ?>
                                    </span>
                                <?php endif; ?>
                            </td>

                            <td data-label="Where">
                                <?php if ((string) $row['meeting_mode'] !== 'physical'): ?>
                                    <?= Ui::modeBadge((string) $row['meeting_mode']) ?>
                                <?php else: ?>
                                    <?= Ui::e($row['room_name'] ?? 'To be confirmed') ?>
                                <?php endif; ?>
                            </td>

                            <td data-label="Status">
                                <?= Ui::status((string) $row['status']) ?>
                                <?php if ((string) $row['status'] === 'info_requested'): ?>
                                    <span class="cell-sub" style="color:var(--violet)">Please check your email</span>
                                <?php endif; ?>
                            </td>

                            <td class="is-actions" data-label="">
                                <div class="row-actions">
                                    <a class="icon-btn" href="<?= Ui::e(Url::to('/my/appointments/' . (int) $row['id'])) ?>"
                                       title="Open" aria-label="Open"><?= Ui::icon('eye') ?></a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <?= Ui::notice(
        'Requests are reviewed by the Office of the Vice-Chancellor in the order they arrive, taking urgency into '
        . 'account. You will be emailed as soon as a decision is made — there is no need to telephone to chase.',
        'info',
        'How requests are handled'
    ) ?>
</div>
