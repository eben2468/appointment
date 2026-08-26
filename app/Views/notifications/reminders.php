<?php
/**
 * @var array $queued
 * @var array $history
 * @var int   $dueNow
 * @var array $settings
 */

use App\Core\Auth;
use App\Core\Dates;
use App\Core\Url;
use App\Services\ReminderService;
use App\Support\Ui;
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([
            ['label' => 'Notifications', 'href' => '/notifications'],
            ['label' => 'Reminders'],
        ]) ?>
        <h1>Reminders</h1>
        <p class="page-head__meta">
            Reminders are queued the moment an appointment is confirmed, and withdrawn if it is cancelled.
        </p>
    </div>

    <div class="page-head__actions">
        <a class="btn btn--secondary" href="<?= Ui::e(Url::to('/notifications/log')) ?>">
            <?= Ui::icon('mail') ?><span>Delivery log</span>
        </a>
        <?php if (Auth::can('settings.manage')): ?>
            <a class="btn btn--secondary" href="<?= Ui::e(Url::to('/admin/settings/notifications')) ?>">
                <?= Ui::icon('settings') ?><span>Reminder settings</span>
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="stack">
    <?php if ($dueNow > 10): ?>
        <?= Ui::notice(
            $dueNow . ' reminders are past their send time. This normally means the scheduled task is not running. '
            . 'Ask the IT Directorate to run <code class="mono">php bin/console.php maintenance:run</code> every '
            . 'fifteen minutes.',
            'danger',
            'Reminders are not going out',
            true
        ) ?>
    <?php elseif ($dueNow > 0): ?>
        <?= Ui::notice(
            $dueNow . ' reminder(s) are due and will go out on the next run of the scheduled task.',
            'info'
        ) ?>
    <?php endif; ?>

    <section class="card">
        <div class="card__head">
            <div>
                <h2>Current settings</h2>
                <div class="card__head-note">These determine when each reminder is queued.</div>
            </div>
        </div>

        <div class="card__body">
            <div class="facts">
                <div class="fact">
                    <span class="fact__label">First reminder</span>
                    <span class="fact__value">
                        <?= $settings['first_enabled']
                            ? (int) $settings['first_hours'] . ' hours before'
                            : '<span class="muted">Off</span>' ?>
                    </span>
                </div>
                <div class="fact">
                    <span class="fact__label">Second reminder</span>
                    <span class="fact__value">
                        <?= $settings['second_enabled']
                            ? (int) $settings['second_hours'] . ' hour(s) before'
                            : '<span class="muted">Off</span>' ?>
                    </span>
                </div>
                <div class="fact">
                    <span class="fact__label">Channels</span>
                    <span class="fact__value">
                        <?php
                        $channels = [];
                        if ($settings['email']) { $channels[] = 'Email'; }
                        if ($settings['sms']) { $channels[] = 'SMS'; }
                        if ($settings['whatsapp']) { $channels[] = 'WhatsApp'; }
                        ?>
                        <?= Ui::e($channels === [] ? 'None' : implode(', ', $channels)) ?>
                    </span>
                </div>
                <div class="fact">
                    <span class="fact__label">Queued now</span>
                    <span class="fact__value"><?= count($queued) ?></span>
                </div>
            </div>
        </div>
    </section>

    <div class="grid grid--2">
        <section class="card card--flush">
            <div class="card__head">
                <div>
                    <h2>Queued to go out</h2>
                    <div class="card__head-note">Soonest first.</div>
                </div>
            </div>

            <?php if ($queued === []): ?>
                <?= Ui::empty('Nothing queued',
                    'Reminders appear here once appointments are confirmed for a future date.', 'bell', '', true) ?>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table table--compact table--responsive">
                        <thead><tr><th>Sends</th><th>Appointment</th><th>When</th><th>Channel</th></tr></thead>
                        <tbody>
                        <?php foreach ($queued as $row): ?>
                            <?php $hidden = (int) $row['is_private'] === 1 && !Auth::can('appointments.view_private'); ?>
                            <tr>
                                <td data-label="Sends">
                                    <span class="cell-primary"><?= Ui::e(Dates::humanStamp((string) $row['remind_at'])) ?></span>
                                    <span class="cell-sub">
                                        <?= Ui::e(Dates::relative((string) $row['remind_at'])) ?>
                                        · <?= Ui::e(ReminderService::windowPhrase((int) $row['offset_minutes'])) ?>
                                    </span>
                                </td>
                                <td data-label="Appointment">
                                    <a class="reference" href="<?= Ui::e(Url::to('/appointments/' . (int) $row['appointment_id'])) ?>">
                                        <?= Ui::e($row['reference']) ?>
                                    </a>
                                    <span class="cell-sub">
                                        <?= $hidden ? 'Private appointment' : Ui::e($row['visitor_name'] ?? $row['title']) ?>
                                    </span>
                                </td>
                                <td data-label="When">
                                    <?= Ui::e(Dates::shortDate((string) $row['appointment_date'])) ?>
                                    <span class="cell-sub"><?= Ui::e(Dates::humanTime((string) $row['start_time'])) ?></span>
                                </td>
                                <td data-label="Channel"><?= Ui::badge(strtoupper((string) $row['channel']), 'ghost') ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section class="card card--flush">
            <div class="card__head">
                <div>
                    <h2>Recently handled</h2>
                    <div class="card__head-note">Sent, skipped or failed.</div>
                </div>
            </div>

            <?php if ($history === []): ?>
                <?= Ui::empty('Nothing sent yet', 'Once the scheduled task runs, its work is recorded here.',
                    'history', '', true) ?>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table table--compact table--responsive">
                        <thead><tr><th>When</th><th>Appointment</th><th>Channel</th><th>Outcome</th></tr></thead>
                        <tbody>
                        <?php foreach ($history as $row): ?>
                            <?php $hidden = (int) $row['is_private'] === 1 && !Auth::can('appointments.view_private'); ?>
                            <tr class="<?= (string) $row['status'] === 'failed' ? 'is-urgent' : '' ?>">
                                <td data-label="When">
                                    <?= Ui::e(Dates::humanStamp((string) ($row['sent_at'] ?? $row['remind_at']))) ?>
                                </td>
                                <td data-label="Appointment">
                                    <a class="reference" href="<?= Ui::e(Url::to('/appointments/' . (int) $row['appointment_id'])) ?>">
                                        <?= Ui::e($row['reference']) ?>
                                    </a>
                                    <span class="cell-sub">
                                        <?= $hidden ? 'Private appointment' : Ui::e($row['visitor_name'] ?? $row['title']) ?>
                                    </span>
                                </td>
                                <td data-label="Channel"><?= Ui::badge(strtoupper((string) $row['channel']), 'ghost') ?></td>
                                <td data-label="Outcome">
                                    <?= Ui::status(match ((string) $row['status']) {
                                        'sent'    => 'confirmed',
                                        'skipped' => 'cancelled',
                                        default   => 'declined',
                                    }, ucfirst((string) $row['status'])) ?>
                                    <?php if (!empty($row['error'])): ?>
                                        <span class="cell-sub"><?= Ui::e(\App\Core\Str::limit((string) $row['error'], 60)) ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <?= Ui::notice(
        'Reminders are never sent for an appointment that has been cancelled or declined — the queue is withdrawn '
        . 'at the moment of cancellation. Rescheduling an appointment re-plans its reminders around the new time.',
        'info',
        'How this behaves'
    ) ?>
</div>
