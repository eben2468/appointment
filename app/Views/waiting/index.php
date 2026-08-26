<?php
/**
 * @var array $rows
 * @var array $meta
 * @var array $filters
 * @var array $query
 * @var array $summary
 * @var array $openings
 */

use App\Core\Csrf;
use App\Core\Dates;
use App\Core\Url;
use App\Support\Ui;
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([['label' => 'Waiting list']]) ?>
        <h1>Waiting list</h1>
        <p class="page-head__meta">
            People who could not get the day they wanted. When an appointment is cancelled or moved, the system writes
            to whoever has been waiting longest for a slot that now fits.
        </p>
    </div>
</div>

<div class="stack">
    <section class="stat-row">
        <a class="stat <?= (int) ($summary['waiting'] ?? 0) > 0 ? 'stat--warn' : 'stat--muted' ?>"
           href="<?= Ui::e(Url::to('/waiting-list', ['status' => 'waiting'])) ?>">
            <span class="stat__label"><?= Ui::icon('hourglass') ?>Still waiting</span>
            <span class="stat__value"><?= (int) ($summary['waiting'] ?? 0) ?></span>
        </a>
        <a class="stat stat--info" href="<?= Ui::e(Url::to('/waiting-list', ['status' => 'notified'])) ?>">
            <span class="stat__label"><?= Ui::icon('mail') ?>Told of an opening</span>
            <span class="stat__value"><?= (int) ($summary['notified'] ?? 0) ?></span>
            <span class="stat__note">Awaiting their response</span>
        </a>
        <a class="stat stat--ok" href="<?= Ui::e(Url::to('/waiting-list', ['status' => 'converted'])) ?>">
            <span class="stat__label"><?= Ui::icon('check-circle') ?>Given an appointment</span>
            <span class="stat__value"><?= (int) ($summary['converted'] ?? 0) ?></span>
        </a>
        <a class="stat stat--muted" href="<?= Ui::e(Url::to('/waiting-list', ['status' => 'expired'])) ?>">
            <span class="stat__label"><?= Ui::icon('history') ?>Expired</span>
            <span class="stat__value"><?= (int) ($summary['expired'] ?? 0) ?></span>
            <span class="stat__note">Their date has passed</span>
        </a>
    </section>

    <div class="card card--flush">
        <form class="toolbar" method="get" action="<?= Ui::e(Url::to('/waiting-list')) ?>">
            <div class="toolbar__search">
                <?= Ui::icon('search') ?>
                <label class="sr-only" for="wl-search">Search the waiting list</label>
                <input class="input" type="search" id="wl-search" name="search" data-autosubmit
                       value="<?= Ui::e($filters['search'] ?? '') ?>" placeholder="Name, email or organisation…">
            </div>

            <div class="toolbar__group">
                <label class="sr-only" for="wl-status">Status</label>
                <select class="select" id="wl-status" name="status" data-autosubmit>
                    <option value="">Any status</option>
                    <?php foreach (['waiting' => 'Still waiting', 'notified' => 'Told of an opening',
                                    'converted' => 'Given an appointment', 'expired' => 'Expired',
                                    'cancelled' => 'Withdrawn'] as $v => $l): ?>
                        <option value="<?= Ui::e($v) ?>" <?= ($filters['status'] ?? '') === $v ? 'selected' : '' ?>>
                            <?= Ui::e($l) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label class="sr-only" for="wl-date">Preferred date</label>
                <input class="input" type="date" id="wl-date" name="date" data-autosubmit
                       value="<?= Ui::e($filters['date'] ?? '') ?>" title="Preferred date">
            </div>
        </form>

        <?php if ($rows === []): ?>
            <?= Ui::empty(
                'Nobody is waiting',
                'When a day is fully booked, visitors can ask to be told if a time frees up. Those requests appear here.',
                'hourglass'
            ) ?>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table table--responsive">
                    <thead>
                        <tr>
                            <th>Who</th><th>Wants</th><th>Window</th><th>Purpose</th>
                            <th>Status</th><th>Now free?</th>
                            <th><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rows as $row): ?>
                        <?php
                        $entryId = (int) $row['id'];
                        $free    = $openings[$entryId] ?? null;
                        ?>
                        <tr class="<?= $free !== null && $free > 0 ? 'is-flagged' : '' ?>
                                   <?= in_array((string) $row['status'], ['expired', 'cancelled'], true) ? 'is-muted' : '' ?>">
                            <td class="is-stacked" data-label="Who">
                                <?= Ui::person((string) $row['full_name'], $row['organization'] ?? ($row['email'] ?? null)) ?>
                                <div class="tiny muted mt-1">
                                    joined <?= Ui::e(Dates::relative((string) $row['created_at'])) ?>
                                </div>
                            </td>

                            <td data-label="Wants">
                                <span class="cell-primary"><?= Ui::e(Dates::shortDate((string) $row['preferred_date'])) ?></span>
                                <span class="cell-sub">
                                    <?= Ui::duration((int) $row['duration_minutes']) ?>
                                    <?php if ((int) $row['flexible_dates'] === 1): ?>
                                        · flexible on the date
                                    <?php endif; ?>
                                </span>
                            </td>

                            <td data-label="Window">
                                <?php if ($row['earliest_time'] !== null || $row['latest_time'] !== null): ?>
                                    <?= Ui::e($row['earliest_time'] !== null ? Dates::humanTime((string) $row['earliest_time']) : 'any') ?>
                                    – <?= Ui::e($row['latest_time'] !== null ? Dates::humanTime((string) $row['latest_time']) : 'any') ?>
                                <?php else: ?>
                                    <span class="muted">Any time</span>
                                <?php endif; ?>
                            </td>

                            <td data-label="Purpose">
                                <span class="clamp-2"><?= Ui::e($row['purpose'] ?? '—') ?></span>
                                <?php if (!empty($row['category_name'])): ?>
                                    <span class="cell-sub"><?= Ui::e($row['category_name']) ?></span>
                                <?php endif; ?>
                            </td>

                            <td data-label="Status">
                                <?= Ui::status((string) $row['status'], match ((string) $row['status']) {
                                    'waiting'   => 'Waiting',
                                    'notified'  => 'Told of an opening',
                                    'converted' => 'Given an appointment',
                                    'expired'   => 'Expired',
                                    default     => 'Withdrawn',
                                }) ?>
                                <?php if ($row['notified_at'] !== null): ?>
                                    <span class="cell-sub">
                                        written to <?= Ui::e(Dates::relative((string) $row['notified_at'])) ?>
                                    </span>
                                <?php endif; ?>
                            </td>

                            <td data-label="Now free?">
                                <?php if ($free === null): ?>
                                    <span class="muted">—</span>
                                <?php elseif ($free > 0): ?>
                                    <?= Ui::badge($free . ' slot' . ($free === 1 ? '' : 's'), 'ok', 'check-circle') ?>
                                <?php else: ?>
                                    <?= Ui::badge('Still full', 'warn') ?>
                                <?php endif; ?>
                            </td>

                            <td class="is-actions" data-label="">
                                <div class="row-actions">
                                    <?php if (in_array((string) $row['status'], ['waiting', 'notified'], true)): ?>
                                        <button type="button" class="icon-btn" title="Give them an appointment"
                                                aria-label="Give them an appointment"
                                                data-modal-load="/waiting-list/<?= $entryId ?>/panel"
                                                data-modal-size="lg">
                                            <?= Ui::icon('calendar-plus') ?>
                                        </button>

                                        <button type="button" class="icon-btn" title="Withdraw from the list"
                                                aria-label="Withdraw from the list"
                                                data-action="withdraw"
                                                data-endpoint="/waiting-list/<?= $entryId ?>/status"
                                                data-payload='{"status":"cancelled"}'
                                                data-confirm-title="Take this person off the waiting list?"
                                                data-confirm-message="They will not be written to again about this request."
                                                data-confirm-label="Remove from the list">
                                            <?= Ui::icon('close') ?>
                                        </button>
                                    <?php elseif ((string) $row['status'] === 'converted' && $row['appointment_id'] !== null): ?>
                                        <a class="icon-btn" href="<?= Ui::e(Url::to('/appointments/' . (int) $row['appointment_id'])) ?>"
                                           title="Open the appointment" aria-label="Open the appointment">
                                            <?= Ui::icon('eye') ?>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?= Ui::pagination($meta, $query) ?>
        <?php endif; ?>
    </div>
</div>
