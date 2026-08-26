<?php
/** @var array $series */

use App\Core\Dates;
use App\Core\Url;
use App\Services\RecurrenceService;
use App\Support\Ui;
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([['label' => 'Recurring meetings']]) ?>
        <h1>Recurring meetings</h1>
        <p class="page-head__meta">
            Standing commitments — the weekly management meeting, the monthly Council briefing. Occurrences are
            created ahead of time and can each be moved or cancelled on their own.
        </p>
    </div>

    <div class="page-head__actions">
        <a class="btn btn--primary" href="<?= Ui::e(Url::to('/recurring/new')) ?>">
            <?= Ui::icon('plus') ?><span>New recurring meeting</span>
        </a>
    </div>
</div>

<?php if ($series === []): ?>
    <div class="card">
        <?= Ui::empty(
            'No recurring meetings set up',
            'Set up the meetings that happen on a fixed rhythm. The system will place them on the calendar and keep '
            . 'the diary honest, so nothing else is booked over them.',
            'refresh',
            '<a class="btn btn--primary btn--sm" href="' . Ui::e(Url::to('/recurring/new')) . '">'
            . Ui::icon('plus') . '<span>Set up the first one</span></a>'
        ) ?>
    </div>
<?php else: ?>
    <div class="card card--flush">
        <div class="table-wrap">
            <table class="table table--responsive">
                <thead>
                    <tr>
                        <th>Meeting</th><th>Pattern</th><th>Room</th>
                        <th class="is-numeric">Upcoming</th><th>Runs until</th><th>Status</th>
                        <th><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($series as $row): ?>
                    <tr data-href="<?= Ui::e(Url::to('/recurring/' . (int) $row['id'])) ?>"
                        class="<?= (string) $row['status'] !== 'active' ? 'is-muted' : '' ?>">
                        <td class="is-stacked" data-label="Meeting">
                            <span class="cell-primary">
                                <?php if ((int) $row['is_private'] === 1): ?><?= Ui::icon('lock') ?><?php endif; ?>
                                <?= Ui::e($row['title']) ?>
                            </span>
                            <?php if (!empty($row['purpose'])): ?>
                                <span class="cell-sub"><?= Ui::e($row['purpose']) ?></span>
                            <?php endif; ?>
                            <?php if (!empty($row['category_name'])): ?>
                                <div class="mt-1"><?= Ui::category($row['category_name']) ?></div>
                            <?php endif; ?>
                        </td>

                        <td data-label="Pattern">
                            <span class="cell-primary"><?= Ui::e(RecurrenceService::describe($row)) ?></span>
                            <span class="cell-sub"><?= Ui::duration((int) $row['duration_minutes']) ?> each</span>
                        </td>

                        <td data-label="Room"><?= Ui::e($row['room_name'] ?? '—') ?></td>

                        <td class="is-numeric" data-label="Upcoming">
                            <span class="strong"><?= (int) $row['upcoming_count'] ?></span>
                            <span class="cell-sub"><?= (int) $row['occurrence_count'] ?> in all</span>
                        </td>

                        <td data-label="Runs until">
                            <?= $row['end_date'] === null
                                ? '<span class="muted">No end date</span>'
                                : Ui::e(Dates::shortDate((string) $row['end_date'])) ?>
                        </td>

                        <td data-label="Status">
                            <?= Ui::status(match ((string) $row['status']) {
                                'active' => 'confirmed',
                                'paused' => 'pending',
                                default  => 'cancelled',
                            }, ucfirst((string) $row['status'])) ?>
                        </td>

                        <td class="is-actions" data-label="">
                            <div class="row-actions">
                                <a class="icon-btn" href="<?= Ui::e(Url::to('/recurring/' . (int) $row['id'])) ?>"
                                   title="Open" aria-label="Open"><?= Ui::icon('eye') ?></a>
                                <a class="icon-btn" href="<?= Ui::e(Url::to('/recurring/' . (int) $row['id'] . '/edit')) ?>"
                                   title="Edit" aria-label="Edit"><?= Ui::icon('edit') ?></a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>
