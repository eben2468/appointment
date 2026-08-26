<?php
/**
 * @var array  $series
 * @var array  $occurrences
 * @var string $description
 * @var array  $nextDates
 */

use App\Core\Csrf;
use App\Core\Dates;
use App\Core\Url;
use App\Support\Ui;

$id    = (int) $series['id'];
$today = Dates::today();
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([
            ['label' => 'Recurring meetings', 'href' => '/recurring'],
            ['label' => (string) $series['title']],
        ]) ?>

        <div class="row gap-2">
            <h1><?= Ui::e($series['title']) ?></h1>
            <?= Ui::status(match ((string) $series['status']) {
                'active' => 'confirmed', 'paused' => 'pending', default => 'cancelled',
            }, ucfirst((string) $series['status'])) ?>
            <?php if ((int) $series['is_private'] === 1): ?><?= Ui::privateBadge() ?><?php endif; ?>
        </div>

        <p class="page-head__meta">
            <?= Ui::e($description) ?>
            <span class="dot-sep">·</span>
            <?= Ui::duration((int) $series['duration_minutes']) ?>
            <?php if (!empty($series['room_name'])): ?>
                <span class="dot-sep">·</span><?= Ui::e($series['room_name']) ?>
            <?php endif; ?>
        </p>
    </div>

    <div class="page-head__actions">
        <form method="post" action="<?= Ui::e(Url::to('/recurring/' . $id . '/generate')) ?>">
            <?= Csrf::field() ?>
            <button type="submit" class="btn btn--secondary">
                <?= Ui::icon('refresh') ?><span>Top up occurrences</span>
            </button>
        </form>

        <a class="btn btn--secondary" href="<?= Ui::e(Url::to('/recurring/' . $id . '/edit')) ?>">
            <?= Ui::icon('edit') ?><span>Edit</span>
        </a>
    </div>
</div>

<div class="grid grid--sidebar-right">
    <div class="stack">
        <section class="card card--flush">
            <div class="card__head">
                <div>
                    <h2>Occurrences</h2>
                    <div class="card__head-note">
                        Each one is a normal appointment — move or cancel any single meeting without affecting the rest.
                    </div>
                </div>
                <span class="small muted"><?= count($occurrences) ?> shown</span>
            </div>

            <?php if ($occurrences === []): ?>
                <?= Ui::empty('No occurrences yet',
                    'Press "Top up occurrences" to generate them, or check that the pattern produces dates in the future.',
                    'calendar', '', true) ?>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table table--compact table--responsive">
                        <thead>
                            <tr><th>Date</th><th>Time</th><th>Reference</th><th>Room</th><th>Status</th><th></th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($occurrences as $row): ?>
                            <tr data-href="<?= Ui::e(Url::to('/appointments/' . (int) $row['id'])) ?>"
                                class="<?= (string) $row['appointment_date'] < $today ? 'is-muted' : '' ?>">
                                <td data-label="Date">
                                    <span class="cell-primary"><?= Ui::e(Dates::shortDate((string) $row['appointment_date'])) ?></span>
                                    <?php if ((string) $row['appointment_date'] === $today): ?>
                                        <span class="cell-sub">Today</span>
                                    <?php endif; ?>
                                </td>
                                <td data-label="Time">
                                    <?= Ui::e(Dates::humanRange((string) $row['start_time'], (string) $row['end_time'])) ?>
                                </td>
                                <td data-label="Reference"><span class="reference"><?= Ui::e($row['reference']) ?></span></td>
                                <td data-label="Room"><?= Ui::e($row['room_name'] ?? '—') ?></td>
                                <td data-label="Status"><?= Ui::status((string) $row['status']) ?></td>
                                <td class="is-actions" data-label="">
                                    <div class="row-actions">
                                        <a class="icon-btn" href="<?= Ui::e(Url::to('/appointments/' . (int) $row['id'])) ?>"
                                           title="Open" aria-label="Open"><?= Ui::icon('eye') ?></a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <div class="stack">
        <section class="card">
            <div class="card__head"><h2>The pattern</h2></div>
            <div class="card__body">
                <dl class="detail-list detail-list--compact">
                    <dt>Repeats</dt>
                    <dd><?= Ui::e($description) ?></dd>

                    <dt>Length</dt>
                    <dd><?= Ui::duration((int) $series['duration_minutes']) ?></dd>

                    <dt>First occurrence</dt>
                    <dd><?= Ui::e(Dates::humanDate((string) $series['start_date'])) ?></dd>

                    <dt>Ends</dt>
                    <dd><?= $series['end_date'] === null
                        ? '<span class="muted">No end date</span>'
                        : Ui::e(Dates::humanDate((string) $series['end_date'])) ?></dd>

                    <dt>Category</dt>
                    <dd><?= Ui::e($series['category_name'] ?? '—') ?></dd>

                    <dt>Room</dt>
                    <dd><?= Ui::e($series['room_name'] ?? 'No fixed room') ?></dd>

                    <dt>Occurrences created</dt>
                    <dd><?= (int) $series['occurrence_count'] ?></dd>

                    <dt>Last generated</dt>
                    <dd><?= $series['last_generated'] === null
                        ? '<span class="muted">Never</span>'
                        : Ui::e(Dates::shortDate((string) $series['last_generated'])) ?></dd>

                    <dt>Created by</dt>
                    <dd><?= Ui::e(trim(($series['first_name'] ?? '') . ' ' . ($series['last_name'] ?? '')) ?: 'System') ?></dd>
                </dl>
            </div>
        </section>

        <?php if ($nextDates !== []): ?>
            <section class="card">
                <div class="card__head">
                    <div>
                        <h2>Pattern over the next 90 days</h2>
                        <div class="card__head-note">
                            What the rule produces. Dates skipped for holidays or clashes are not created.
                        </div>
                    </div>
                </div>
                <div class="card__body card__body--tight">
                    <div class="row" style="gap:.3rem">
                        <?php foreach (array_slice($nextDates, 0, 20) as $date): ?>
                            <span class="chip"><?= Ui::e(Dates::shortDate($date)) ?></span>
                        <?php endforeach; ?>
                        <?php if (count($nextDates) > 20): ?>
                            <span class="chip">+<?= count($nextDates) - 20 ?> more</span>
                        <?php endif; ?>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <?php if ((string) $series['status'] !== 'ended'): ?>
            <section class="card">
                <div class="card__body">
                    <p class="eyebrow mb-2">End this series</p>
                    <p class="small subtle mb-2">
                        The pattern stops producing new occurrences. Past meetings are kept for the record.
                    </p>

                    <form method="post" action="<?= Ui::e(Url::to('/recurring/' . $id . '/end')) ?>"
                          onsubmit="return confirm('End this recurring meeting?')">
                        <?= Csrf::field() ?>

                        <label class="check mb-2">
                            <input type="checkbox" name="cancel_upcoming" value="1" checked>
                            <span class="check__text">
                                <span class="check__title">Also cancel upcoming occurrences</span>
                                <span class="check__hint">
                                    Frees those times on the calendar. Leave unchecked to keep the meetings already
                                    scheduled.
                                </span>
                            </span>
                        </label>

                        <button type="submit" class="btn btn--danger-quiet btn--block">
                            <?= Ui::icon('ban') ?><span>End this series</span>
                        </button>
                    </form>
                </div>
            </section>
        <?php endif; ?>
    </div>
</div>
