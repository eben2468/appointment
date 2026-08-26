<?php
/**
 * Landing page for a scanned QR code — built for a receptionist glancing at a
 * screen, so the essentials are large and the action is one tap.
 *
 * @var array|null  $appointment
 * @var array|null  $checkIn
 * @var string|null $problem
 */

use App\Core\Dates;
use App\Core\Url;
use App\Services\AppointmentService;
use App\Support\Ui;
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([
            ['label' => 'Check-in desk', 'href' => '/checkin'],
            ['label' => 'Scanned code'],
        ]) ?>
        <h1>Scanned code</h1>
    </div>

    <div class="page-head__actions">
        <a class="btn btn--secondary" href="<?= Ui::e(Url::to('/checkin')) ?>">
            <?= Ui::icon('arrow-left') ?><span>Back to the desk</span>
        </a>
    </div>
</div>

<?php if ($appointment === null): ?>
    <div class="card" style="max-width:560px">
        <div class="card__body">
            <div class="row row--top gap-2">
                <div class="confirm__icon confirm__icon--danger" style="width:46px;height:46px">
                    <?= Ui::icon('alert-circle', 'icon icon-lg') ?>
                </div>
                <div class="flex-1">
                    <h2 style="font-size:1rem;margin-bottom:.3rem">Code not recognised</h2>
                    <p class="small subtle mb-3"><?= Ui::e($problem ?? '') ?></p>
                    <a class="btn btn--primary" href="<?= Ui::e(Url::to('/checkin')) ?>">
                        <?= Ui::icon('search') ?><span>Search by name instead</span>
                    </a>
                </div>
            </div>
        </div>
    </div>
<?php else: ?>
    <?php
    $id       = (int) $appointment['id'];
    $status   = (string) $appointment['status'];
    $canCheck = in_array($status, ['confirmed', 'rescheduled'], true);
    ?>

    <?php if ($problem !== null): ?>
        <div class="mb-3"><?= Ui::notice($problem, 'warn', 'Please check before proceeding') ?></div>
    <?php endif; ?>

    <div class="card card--crested" style="max-width:720px">
        <div class="card__body" style="padding:1.8rem">
            <div class="row row--between row--top mb-4">
                <div class="row row--top gap-2">
                    <?= Ui::avatar((string) ($appointment['visitor_name'] ?? '?'), 'xl',
                        (int) ($appointment['visitor_is_vip'] ?? 0) === 1 ? 'gold' : 'solid') ?>
                    <div>
                        <h2 style="font-size:1.3rem;margin-bottom:.2rem">
                            <?= Ui::e($appointment['visitor_name'] ?? $appointment['title']) ?>
                        </h2>
                        <?php if (!empty($appointment['visitor_organization'])): ?>
                            <p class="subtle mb-1"><?= Ui::e($appointment['visitor_organization']) ?></p>
                        <?php endif; ?>
                        <?php if (!empty($appointment['visitor_position'])): ?>
                            <p class="small muted mb-0"><?= Ui::e($appointment['visitor_position']) ?></p>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="text-right">
                    <?= Ui::status($status) ?>
                    <div class="reference mt-1"><?= Ui::e($appointment['reference']) ?></div>
                </div>
            </div>

            <div class="facts mb-4">
                <div class="fact">
                    <span class="fact__label">Appointment</span>
                    <span class="fact__value" style="font-size:1.05rem">
                        <?= Ui::e(Dates::humanTime((string) $appointment['start_time'])) ?>
                        – <?= Ui::e(Dates::humanTime((string) $appointment['end_time'])) ?>
                    </span>
                </div>
                <div class="fact">
                    <span class="fact__label">Date</span>
                    <span class="fact__value"><?= Ui::e(Dates::shortDate((string) $appointment['appointment_date'])) ?></span>
                </div>
                <div class="fact">
                    <span class="fact__label">Venue</span>
                    <span class="fact__value"><?= Ui::e($appointment['room_name'] ?? $appointment['location_text'] ?? '—') ?></span>
                </div>
                <div class="fact">
                    <span class="fact__label">Party size</span>
                    <span class="fact__value"><?= (int) $appointment['number_of_visitors'] ?></span>
                </div>
            </div>

            <dl class="detail-list detail-list--compact">
                <dt>Purpose</dt>
                <dd><?= Ui::e($appointment['purpose'] ?? '—') ?></dd>
                <dt>Meeting with</dt>
                <dd><?= Ui::e(trim(($appointment['executive_first_name'] ?? '') . ' ' . ($appointment['executive_last_name'] ?? ''))
                    ?: 'The Vice-Chancellor') ?></dd>
                <?php if (!empty($appointment['visitor_phone'])): ?>
                    <dt>Telephone</dt>
                    <dd><?= Ui::e($appointment['visitor_phone']) ?></dd>
                <?php endif; ?>
            </dl>

            <?php if ($checkIn !== null): ?>
                <div class="mt-3">
                    <?= Ui::notice(
                        'Arrived ' . Ui::e(Dates::humanStamp((string) $checkIn['checked_in_at']))
                        . ', badge ' . Ui::e($checkIn['badge_no'] ?? '—')
                        . ($checkIn['checked_out_at'] !== null
                            ? '. Checked out ' . Ui::e(Dates::humanStamp((string) $checkIn['checked_out_at'])) . '.'
                            : '. Still in the building.'),
                        $checkIn['checked_out_at'] !== null ? 'info' : 'ok',
                        'Already checked in',
                        true
                    ) ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="card__foot row">
            <?php if ($canCheck): ?>
                <?= Ui::actionButton('check-in', '/api/appointments/' . $id . '/check-in',
                    'Check this visitor in', 'user-check', 'primary') ?>
                <?= Ui::actionButton('no-show', '/api/appointments/' . $id . '/no-show',
                    'Record a no-show', 'user-x', 'ghost') ?>
            <?php elseif ($status === 'checked_in'): ?>
                <button type="button" class="btn btn--primary" data-modal-load="/appointments/<?= $id ?>/panel/complete">
                    <?= Ui::icon('check-circle') ?><span>Meeting finished</span>
                </button>
                <?= Ui::actionButton('check-out', '/api/appointments/' . $id . '/check-out',
                    'Check out', 'log-out', 'secondary') ?>
            <?php endif; ?>

            <a class="btn btn--ghost ml-auto" href="<?= Ui::e(Url::to('/appointments/' . $id)) ?>">
                <?= Ui::icon('external') ?><span>Full appointment</span>
            </a>
        </div>
    </div>
<?php endif; ?>
