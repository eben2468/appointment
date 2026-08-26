<?php
/**
 * @var array  $found
 * @var string $searchTerm
 */

use App\Core\Dates;
use App\Core\Url;
use App\Support\Ui;
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([
            ['label' => 'Check-in desk', 'href' => '/checkin'],
            ['label' => 'Search results'],
        ]) ?>
        <h1>Search results</h1>
        <p class="page-head__meta">
            <?= count($found) ?> match<?= count($found) === 1 ? '' : 'es' ?> for
            &ldquo;<?= Ui::e($searchTerm) ?>&rdquo;, within a week either side of today.
        </p>
    </div>

    <div class="page-head__actions">
        <a class="btn btn--secondary" href="<?= Ui::e(Url::to('/checkin')) ?>">
            <?= Ui::icon('arrow-left') ?><span>Back to the desk</span>
        </a>
    </div>
</div>

<?php if ($found === []): ?>
    <div class="card">
        <?= Ui::empty(
            'Nothing found',
            'Check the spelling, or try the appointment reference from the visitor\'s confirmation email. '
            . 'The search covers a week either side of today — for anything older, use the full appointment register.',
            'search',
            '<a class="btn btn--secondary btn--sm" href="' . Ui::e(Url::to('/appointments', ['search' => $searchTerm]))
            . '">' . Ui::icon('list') . '<span>Search the whole register</span></a>'
        ) ?>
    </div>
<?php else: ?>
    <div class="stack">
        <?php foreach ($found as $appointment): ?>
            <?php
            $id      = (int) $appointment['id'];
            $checkIn = $appointment['check_in'] ?? null;
            $isToday = (string) $appointment['appointment_date'] === Dates::today();
            ?>
            <section class="card <?= $isToday ? 'card--crested' : '' ?>">
                <div class="card__head">
                    <div>
                        <h2 style="font-size:1rem">
                            <?= Ui::e($appointment['visitor_name'] ?? $appointment['title']) ?>
                            <?php if ((int) $appointment['is_private'] === 1): ?><?= Ui::icon('lock') ?><?php endif; ?>
                        </h2>
                        <div class="card__head-note">
                            <span class="reference"><?= Ui::e($appointment['reference']) ?></span>
                            <?php if (!empty($appointment['visitor_organization'])): ?>
                                <span class="dot-sep">·</span><?= Ui::e($appointment['visitor_organization']) ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="row gap-1">
                        <?php if ($isToday): ?><?= Ui::badge('Today', 'ok') ?><?php endif; ?>
                        <?= Ui::status((string) $appointment['status']) ?>
                    </div>
                </div>

                <div class="card__body">
                    <div class="facts">
                        <div class="fact">
                            <span class="fact__label">When</span>
                            <span class="fact__value">
                                <?= Ui::e(Dates::shortDate((string) $appointment['appointment_date'])) ?>,
                                <?= Ui::e(Dates::humanTime((string) $appointment['start_time'])) ?>
                            </span>
                        </div>
                        <div class="fact">
                            <span class="fact__label">Where</span>
                            <span class="fact__value"><?= Ui::e($appointment['room_name'] ?? $appointment['location_text'] ?? '—') ?></span>
                        </div>
                        <div class="fact">
                            <span class="fact__label">Party</span>
                            <span class="fact__value"><?= (int) $appointment['number_of_visitors'] ?></span>
                        </div>
                        <?php if ($checkIn !== null): ?>
                            <div class="fact">
                                <span class="fact__label">Arrived</span>
                                <span class="fact__value"><?= Ui::e(Dates::humanStamp((string) $checkIn['checked_in_at'])) ?></span>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="card__foot row">
                    <?php if (in_array((string) $appointment['status'], ['confirmed', 'rescheduled'], true)): ?>
                        <?= Ui::actionButton('check-in', '/api/appointments/' . $id . '/check-in',
                            'Check this visitor in', 'user-check', 'primary') ?>
                        <?= Ui::actionButton('no-show', '/api/appointments/' . $id . '/no-show',
                            'Record a no-show', 'user-x', 'ghost') ?>
                    <?php elseif ((string) $appointment['status'] === 'checked_in'): ?>
                        <?= Ui::actionButton('check-out', '/api/appointments/' . $id . '/check-out',
                            'Check out', 'log-out', 'secondary') ?>
                        <button type="button" class="btn btn--primary" data-modal-load="/appointments/<?= $id ?>/panel/complete">
                            <?= Ui::icon('check-circle') ?><span>Meeting finished</span>
                        </button>
                    <?php else: ?>
                        <span class="small muted">
                            No check-in action is available for an appointment that is
                            <?= Ui::e(strtolower(\App\Services\AppointmentService::statusLabel((string) $appointment['status']))) ?>.
                        </span>
                    <?php endif; ?>

                    <a class="btn btn--ghost ml-auto" href="<?= Ui::e(Url::to('/appointments/' . $id)) ?>">
                        <?= Ui::icon('external') ?><span>Open the appointment</span>
                    </a>
                </div>
            </section>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
