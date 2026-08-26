<?php
/**
 * Shown when a user may see the diary but not this particular appointment.
 * The record's existence is not concealed — that would make the calendar lie —
 * but nothing about it is disclosed.
 *
 * @var array $appointment
 */

use App\Core\Dates;
use App\Core\Url;
use App\Support\Ui;
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([
            ['label' => 'Appointments', 'href' => '/appointments'],
            ['label' => 'Private appointment'],
        ]) ?>
        <div class="row gap-2">
            <h1>Private appointment</h1>
            <?= Ui::privateBadge() ?>
        </div>
    </div>

    <div class="page-head__actions">
        <a class="btn btn--ghost" href="<?= Ui::e(Url::to('/appointments')) ?>">
            <?= Ui::icon('arrow-left') ?><span>Back to appointments</span>
        </a>
    </div>
</div>

<div class="card" style="max-width:600px">
    <div class="card__body">
        <div class="row row--top gap-2 mb-3">
            <div class="confirm__icon" style="background:#2A2A33;color:#F0EDE4"><?= Ui::icon('lock') ?></div>
            <div class="flex-1">
                <h2 style="font-size:1rem;margin-bottom:.3rem">The details are restricted</h2>
                <p class="small subtle mb-0">
                    This engagement has been marked confidential by the Office of the Vice-Chancellor. You can see
                    that the time is occupied, so the diary remains accurate, but not who it is with or what it
                    concerns.
                </p>
            </div>
        </div>

        <dl class="detail-list detail-list--compact">
            <dt>Date</dt>
            <dd><?= Ui::e(Dates::humanDate((string) $appointment['appointment_date'])) ?></dd>

            <dt>Time</dt>
            <dd><?= Ui::e(Dates::humanRange((string) $appointment['start_time'], (string) $appointment['end_time'])) ?></dd>

            <dt>Duration</dt>
            <dd><?= Ui::duration((int) $appointment['duration_minutes']) ?></dd>

            <dt>Status</dt>
            <dd><?= Ui::status((string) $appointment['status']) ?></dd>
        </dl>

        <div class="mt-3">
            <?= Ui::notice(
                'If you need access — for example to prepare a briefing — ask the Secretary or an administrator '
                . 'to grant you the "See details of confidential appointments" permission.',
                'info'
            ) ?>
        </div>
    </div>
</div>
