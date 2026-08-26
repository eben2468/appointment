<?php
/**
 * The whole day, with a brief for each engagement — designed to be read through
 * once, first thing, or printed and carried.
 *
 * @var string $date
 * @var array  $schedule
 * @var array  $briefs
 * @var int    $nowMinutes
 * @var array  $dayStatus
 * @var string $previous
 * @var string $next
 */

use App\Core\Auth;
use App\Core\Dates;
use App\Core\Str;
use App\Core\Url;
use App\Support\Ui;

$appointments = array_filter($schedule, static fn (array $i): bool => $i['kind'] === 'appointment');
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([
            ['label' => 'Executive dashboard', 'href' => '/executive'],
            ['label' => 'Schedule'],
        ]) ?>
        <h1><?= Ui::e(Dates::humanDate($date)) ?></h1>
        <p class="page-head__meta">
            <?= count($appointments) ?> engagement<?= count($appointments) === 1 ? '' : 's' ?>
            <?php if ($dayStatus['state'] === 'holiday'): ?>
                <span class="dot-sep">·</span><?= Ui::e($dayStatus['note'] ?? 'public holiday') ?>
            <?php elseif ($dayStatus['state'] === 'closed'): ?>
                <span class="dot-sep">·</span>the office is closed
            <?php endif; ?>
        </p>
    </div>

    <div class="page-head__actions no-print">
        <div class="btn-group">
            <a class="btn btn--secondary btn--sm" href="<?= Ui::e(Url::to('/executive/today', ['date' => $previous])) ?>"
               aria-label="Previous day"><?= Ui::icon('chevron-left') ?></a>
            <a class="btn btn--secondary btn--sm" href="<?= Ui::e(Url::to('/executive/today')) ?>">Today</a>
            <a class="btn btn--secondary btn--sm" href="<?= Ui::e(Url::to('/executive/today', ['date' => $next])) ?>"
               aria-label="Next day"><?= Ui::icon('chevron-right') ?></a>
        </div>

        <button type="button" class="btn btn--secondary" onclick="window.print()">
            <?= Ui::icon('printer') ?><span>Print the day</span>
        </button>
    </div>
</div>

<?php if ($schedule === []): ?>
    <div class="card">
        <?= Ui::empty(
            'Nothing in the diary',
            $dayStatus['state'] === 'closed'
                ? 'The office is closed on this date.'
                : 'No engagements are scheduled for this day.',
            'calendar'
        ) ?>
    </div>
<?php else: ?>
    <div class="stack stack--loose">
        <?php foreach ($schedule as $item): ?>
            <?php if ($item['kind'] !== 'appointment'): ?>
                <section class="card <?= $item['kind'] === 'holiday' ? 'card--tint' : '' ?>">
                    <div class="card__body card__body--tight">
                        <div class="row gap-2">
                            <span class="numeric strong" style="min-width:8rem">
                                <?= !empty($item['all_day']) ? 'All day' : Ui::e(Dates::humanRange((string) $item['start'], (string) $item['end'])) ?>
                            </span>
                            <span class="flex-1">
                                <strong><?= Ui::e($item['title']) ?></strong>
                                <span class="muted"> — <?= Ui::e($item['subtitle']) ?></span>
                            </span>
                            <?= Ui::badge($item['kind'] === 'holiday' ? 'University closed' : 'Unavailable',
                                $item['kind'] === 'holiday' ? 'gold' : 'ghost') ?>
                        </div>
                    </div>
                </section>
                <?php continue; ?>
            <?php endif; ?>

            <?php
            $id      = (int) $item['id'];
            $brief   = $briefs[$id] ?? null;
            $current = $brief['appointment'] ?? null;
            $visitor = $brief['visitor'] ?? null;
            $isNow   = Dates::toMinutes((string) $item['start']) <= $nowMinutes
                && Dates::toMinutes((string) $item['end']) > $nowMinutes;
            ?>

            <section class="card <?= $isNow ? 'card--crested' : '' ?>">
                <div class="card__head">
                    <div>
                        <div class="row gap-2">
                            <span class="numeric strong" style="font-size:1.05rem">
                                <?= Ui::e(Dates::humanTime((string) $item['start'])) ?>
                                – <?= Ui::e(Dates::humanTime((string) $item['end'])) ?>
                            </span>
                            <?php if ($isNow): ?><?= Ui::badge('Now', 'danger') ?><?php endif; ?>
                            <?= Ui::status((string) $item['status']) ?>
                            <?php if ($item['is_private']): ?><?= Ui::privateBadge() ?><?php endif; ?>
                        </div>

                        <h2 style="font-size:1.05rem;margin-top:.35rem">
                            <?= Ui::e($current['visitor_name'] ?? $item['title']) ?>
                        </h2>

                        <?php if ($current !== null && !empty($current['visitor_organization'])): ?>
                            <div class="card__head-note">
                                <?= Ui::e($current['visitor_position'] ?? '') ?>
                                <?= !empty($current['visitor_position']) ? ', ' : '' ?>
                                <?= Ui::e($current['visitor_organization']) ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="text-right">
                        <div class="small strong"><?= Ui::e($item['location'] ?? '—') ?></div>
                        <div class="tiny muted">
                            <?= Ui::duration((int) ($current['duration_minutes'] ?? 0)) ?>
                            <?php if ((int) $item['visitors'] > 1): ?>
                                · <?= (int) $item['visitors'] ?> people
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <?php if ($current !== null): ?>
                    <div class="card__body">
                        <div class="grid grid--2" style="gap:1.6rem">
                            <div>
                                <p class="eyebrow mb-1">What they want</p>
                                <p class="mb-3"><strong><?= Ui::e($current['purpose'] ?: $current['title']) ?></strong></p>

                                <?php if (!empty($current['description'])): ?>
                                    <p class="small subtle" style="white-space:pre-line">
                                        <?= Ui::e(Str::limit((string) $current['description'], 420)) ?>
                                    </p>
                                <?php endif; ?>

                                <?php if (!empty($current['visitor_phone']) || !empty($current['visitor_email'])): ?>
                                    <div class="divider divider--soft"></div>
                                    <p class="tiny muted mb-0">
                                        <?= Ui::e($current['visitor_phone'] ?? '') ?>
                                        <?php if (!empty($current['visitor_email'])): ?>
                                            <?= !empty($current['visitor_phone']) ? ' · ' : '' ?>
                                            <?= Ui::e($current['visitor_email']) ?>
                                        <?php endif; ?>
                                    </p>
                                <?php endif; ?>
                            </div>

                            <div>
                                <?php if ($visitor !== null && $visitor['statistics']['total'] > 1): ?>
                                    <p class="eyebrow mb-2">History</p>
                                    <div class="facts mb-3">
                                        <div class="fact">
                                            <span class="fact__label">Met before</span>
                                            <span class="fact__value"><?= (int) $visitor['statistics']['completed'] ?> time(s)</span>
                                        </div>
                                        <div class="fact">
                                            <span class="fact__label">Last</span>
                                            <span class="fact__value">
                                                <?= $visitor['statistics']['last_visit'] === null ? '—'
                                                    : Ui::e(Dates::shortDate((string) $visitor['statistics']['last_visit']['appointment_date'])) ?>
                                            </span>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <p class="eyebrow mb-2">History</p>
                                    <p class="small subtle">First meeting with this office.</p>
                                <?php endif; ?>

                                <?php if ($visitor !== null && $visitor['outstanding'] !== []): ?>
                                    <p class="eyebrow mb-1">Outstanding</p>
                                    <?php foreach (array_slice($visitor['outstanding'], 0, 3) as $task): ?>
                                        <div class="row row--top gap-1 small mb-1">
                                            <?= Ui::icon('flag') ?>
                                            <span class="flex-1"><?= Ui::e($task['task']) ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>

                                <?php
                                $briefingNotes = array_filter(
                                    $brief['notes'] ?? [],
                                    static fn (array $n): bool => in_array($n['note_type'], ['briefing', 'outcome'], true)
                                );
                                ?>
                                <?php if ($briefingNotes !== []): ?>
                                    <p class="eyebrow mb-1 mt-2">Notes for you</p>
                                    <?php foreach (array_slice($briefingNotes, 0, 2) as $note): ?>
                                        <p class="small subtle mb-1" style="white-space:pre-line">
                                            <?= Ui::e(Str::limit((string) $note['note'], 260)) ?>
                                        </p>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="card__foot row no-print">
                        <a class="btn btn--secondary btn--sm" href="<?= Ui::e(Url::to('/executive/brief/' . $id)) ?>">
                            <?= Ui::icon('file-text') ?><span>Full brief</span>
                        </a>

                        <?php if (Auth::can('appointments.notes')): ?>
                            <button type="button" class="btn btn--ghost btn--sm" data-modal-load="/appointments/<?= $id ?>/panel/note">
                                <?= Ui::icon('edit') ?><span>Add a note</span>
                            </button>
                        <?php endif; ?>

                        <?php if (Auth::can('appointments.complete')
                            && in_array((string) $item['status'], ['confirmed', 'rescheduled', 'checked_in'], true)): ?>
                            <button type="button" class="btn btn--ghost btn--sm ml-auto"
                                    data-modal-load="/appointments/<?= $id ?>/panel/complete">
                                <?= Ui::icon('check-circle') ?><span>Record the outcome</span>
                            </button>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
