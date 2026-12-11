<?php
/**
 * @var array       $appointment
 * @var array       $timeline
 * @var bool        $canCancel
 * @var bool        $canReschedule
 * @var int         $cancelDeadlineHours
 * @var int         $rescheduleNoticeHours
 * @var float       $hoursAway
 * @var string|null $qrSvg
 * @var array       $messages
 * @var bool        $canMessage
 * @var bool        $awaitingAnswer
 */

use App\Core\Csrf;
use App\Core\Dates;
use App\Core\Settings;
use App\Core\Url;
use App\Services\NotificationService;
use App\Support\Ui;

$scheduled = in_array($appointment['status'], ['confirmed', 'rescheduled', 'checked_in'], true);
$closed    = in_array($appointment['status'], ['completed', 'declined', 'cancelled', 'no_show'], true);
?>
<div class="stack">
    <div class="row row--between row--top portal-title">
        <div>
            <?= Ui::breadcrumbs([
                ['label' => 'Appointments', 'href' => '/appointment'],
                ['label' => 'Check status', 'href' => '/appointment/status'],
                ['label' => (string) $appointment['reference']],
            ]) ?>
            <h1>Appointment <?= Ui::e($appointment['reference']) ?></h1>
            <p class="lede" style="font-size:.94rem">
                <?= Ui::e($appointment['purpose'] ?: $appointment['title']) ?>
            </p>
        </div>

        <div class="row">
            <a class="btn btn--secondary btn--sm"
               href="<?= Ui::e(Url::to('/appointment/print/' . $appointment['public_token'])) ?>"
               target="_blank" rel="noopener">
                <?= Ui::icon('printer') ?><span>Print</span>
            </a>
        </div>
    </div>

    <?php if ($appointment['status'] === 'confirmed' || $appointment['status'] === 'rescheduled'): ?>
        <?= Ui::notice(
            'Your appointment is confirmed for <strong>' . Ui::e(Dates::humanDate((string) $appointment['appointment_date']))
            . '</strong> at <strong>' . Ui::e(Dates::humanTime((string) $appointment['start_time'])) . '</strong>. '
            . 'Please arrive ten minutes early with photo identification and report to reception.',
            'ok',
            'Confirmed',
            true
        ) ?>
    <?php elseif ($appointment['status'] === 'pending'): ?>
        <?= Ui::notice(
            'Your request is with the Office of the Vice-Chancellor. We aim to respond within two working days.',
            'info',
            'Under review'
        ) ?>
    <?php elseif ($appointment['status'] === 'info_requested'): ?>
        <?= Ui::notice(
            'The office has asked you for further information before deciding. Please check your email and reply.',
            'warn',
            'More information needed'
        ) ?>
    <?php elseif ($appointment['status'] === 'declined'): ?>
        <?= Ui::notice(
            (string) ($appointment['decline_reason'] ?: 'The office was unable to grant this appointment.')
            . ' You are welcome to submit a fresh request.',
            'danger',
            'Not granted'
        ) ?>
    <?php elseif ($appointment['status'] === 'cancelled'): ?>
        <?= Ui::notice(
            (string) ($appointment['cancellation_reason'] ?: 'This appointment was cancelled.'),
            'warn',
            'Cancelled'
        ) ?>
    <?php elseif ($appointment['status'] === 'completed'): ?>
        <?= Ui::notice('Thank you for meeting the Vice-Chancellor. This appointment is closed.', 'ok', 'Completed') ?>
    <?php elseif ($appointment['status'] === 'no_show'): ?>
        <?= Ui::notice(
            'Our records show this appointment was not attended. If that is not right, please telephone the office.',
            'warn',
            'Recorded as not attended'
        ) ?>
    <?php endif; ?>

    <div class="grid grid--sidebar-right">
        <div class="stack">
            <?php if (!empty($awaitingAnswer) && !empty($canMessage)): ?>
                <div class="card msg-prompt">
                    <div class="card__head">
                        <div>
                            <h2>The office has suggested a new time</h2>
                            <div class="card__head-note">Please let them know whether it suits you.</div>
                        </div>
                    </div>
                    <div class="card__body stack">
                        <p class="mb-0">
                            <strong><?= Ui::e(Dates::humanDate((string) $appointment['appointment_date'])) ?></strong>
                            at <strong><?= Ui::e(Dates::humanTime((string) $appointment['start_time'])) ?></strong>
                            <?php if (!empty($appointment['original_date'])): ?>
                                <span class="muted small">
                                    (instead of <?= Ui::e(Dates::humanDate((string) $appointment['original_date'])) ?>
                                    at <?= Ui::e(Dates::humanTime((string) $appointment['original_start_time'])) ?>)
                                </span>
                            <?php endif; ?>
                        </p>
                        <?php if (!empty($appointment['reschedule_reason'])): ?>
                            <blockquote class="msg-quote"><?= nl2br(Ui::e((string) $appointment['reschedule_reason'])) ?></blockquote>
                        <?php endif; ?>

                        <div class="row" style="flex-wrap:wrap;gap:.6rem;align-items:flex-start">
                            <form method="post" action="<?= Ui::e(Url::to('/appointment/track/' . $appointment['public_token'] . '/message')) ?>" data-loading>
                                <?= Csrf::field() ?>
                                <input type="hidden" name="kind" value="accepted">
                                <button type="submit" class="btn btn--primary">
                                    <?= Ui::icon('check-circle') ?><span>Yes, this time suits me</span>
                                </button>
                            </form>

                            <details style="flex:1 1 16rem">
                                <summary class="btn btn--secondary" style="width:fit-content">
                                    <?= Ui::icon('calendar-x') ?><span>It doesn&rsquo;t suit me</span>
                                </summary>
                                <form method="post" action="<?= Ui::e(Url::to('/appointment/track/' . $appointment['public_token'] . '/message')) ?>" class="mt-3" data-loading>
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="kind" value="declined">
                                    <?= Ui::field('message', 'Tell the office why, or suggest another time', 'textarea', [
                                        'required'  => true,
                                        'rows'      => 3,
                                        'maxlength' => 2000,
                                    ]) ?>
                                    <button type="submit" class="btn btn--primary">
                                        <?= Ui::icon('send') ?><span>Send to the office</span>
                                    </button>
                                </form>
                            </details>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <div class="card">
                <div class="card__head">
                    <h2>Appointment details</h2>
                    <?= Ui::status((string) $appointment['status']) ?>
                </div>

                <div class="card__body">
                    <dl class="detail-list">
                        <dt>Reference</dt>
                        <dd><?= Ui::reference((string) $appointment['reference']) ?></dd>

                        <dt><?= $scheduled ? 'Date' : 'Requested date' ?></dt>
                        <dd>
                            <strong><?= Ui::e(Dates::humanDate((string) $appointment['appointment_date'])) ?></strong>
                            <?php if ($scheduled && $hoursAway > 0): ?>
                                <span class="muted small">
                                    (<?= Ui::e(Dates::relative(Dates::utcStamp($appointment['appointment_date'] . ' ' . $appointment['start_time']))) ?>)
                                </span>
                            <?php endif; ?>
                        </dd>

                        <dt><?= $scheduled ? 'Time' : 'Requested time' ?></dt>
                        <dd>
                            <strong><?= Ui::e(Dates::humanRange((string) $appointment['start_time'], (string) $appointment['end_time'])) ?></strong>
                            <span class="muted small">(<?= Ui::duration((int) $appointment['duration_minutes']) ?>)</span>
                        </dd>

                        <?php if ($appointment['original_date'] !== null && (string) $appointment['original_date'] !== (string) $appointment['appointment_date']): ?>
                            <dt>Originally</dt>
                            <dd class="muted" style="text-decoration:line-through">
                                <?= Ui::e(Dates::humanDate((string) $appointment['original_date'])) ?>
                                at <?= Ui::e(Dates::humanTime((string) $appointment['original_start_time'])) ?>
                            </dd>
                        <?php endif; ?>

                        <?php if ($scheduled): ?>
                            <dt>Where</dt>
                            <dd><?= Ui::e(NotificationService::locationText($appointment)) ?></dd>
                        <?php endif; ?>

                        <dt>Format</dt>
                        <dd><?= Ui::modeBadge((string) $appointment['meeting_mode']) ?></dd>

                        <dt>Category</dt>
                        <dd><?= Ui::category($appointment['category_name'] ?? null, $appointment['category_colour'] ?? null) ?></dd>

                        <dt>Purpose</dt>
                        <dd><?= Ui::e($appointment['purpose']) ?></dd>

                        <dt>People attending</dt>
                        <dd><?= (int) $appointment['number_of_visitors'] ?></dd>

                        <dt>Requested by</dt>
                        <dd>
                            <?= Ui::e($appointment['visitor_name']) ?>
                            <?php if (!empty($appointment['visitor_organization'])): ?>
                                <span class="cell-sub"><?= Ui::e($appointment['visitor_organization']) ?></span>
                            <?php endif; ?>
                        </dd>

                        <dt>Submitted</dt>
                        <dd><?= Ui::e(Dates::humanStamp((string) $appointment['created_at'])) ?></dd>
                    </dl>
                </div>
            </div>

            <?php if (!empty($canMessage) || !empty($messages)): ?>
                <div class="card" id="messages">
                    <div class="card__head">
                        <div>
                            <h2>Messages with the office</h2>
                            <div class="card__head-note">Write to the office here instead of replying by email. Their answers appear on this page too.</div>
                        </div>
                    </div>
                    <div class="card__body stack">
                        <?php if (!empty($messages)): ?>
                            <div class="msg-thread">
                                <?php foreach ($messages as $msg): ?>
                                    <div class="msg msg--<?= $msg['sender'] === 'office' ? 'office' : 'visitor' ?>">
                                        <div class="msg__meta">
                                            <strong><?= $msg['sender'] === 'office' ? Ui::e((string) Settings::officeName()) : 'You' ?></strong>
                                            <span class="dot-sep">·</span>
                                            <?= Ui::e(Dates::humanStamp((string) $msg['created_at'])) ?>
                                            <?php if ($msg['kind'] === 'accepted'): ?>
                                                <span class="badge badge--ok">Accepted the time</span>
                                            <?php elseif ($msg['kind'] === 'declined'): ?>
                                                <span class="badge badge--warn">Time does not suit</span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="msg__body"><?= nl2br(Ui::e((string) $msg['body'])) ?></div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <?php if (!empty($canMessage)): ?>
                            <form method="post" action="<?= Ui::e(Url::to('/appointment/track/' . $appointment['public_token'] . '/message')) ?>" data-loading>
                                <?= Csrf::field() ?>
                                <input type="hidden" name="kind" value="message">
                                <?= Ui::field('message', empty($messages) ? 'Send a message to the office' : 'Reply to the office', 'textarea', [
                                    'required'  => true,
                                    'rows'      => 3,
                                    'maxlength' => 2000,
                                ]) ?>
                                <button type="submit" class="btn btn--primary">
                                    <?= Ui::icon('send') ?><span>Send message</span>
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($canCancel || $canReschedule): ?>
                <div class="card">
                    <div class="card__head">
                        <div>
                            <h2>Change this appointment</h2>
                            <div class="card__head-note">
                                Please give as much notice as you can — the time can then be offered to someone else.
                            </div>
                        </div>
                    </div>

                    <div class="card__body stack">
                        <?php if ($canReschedule): ?>
                            <details>
                                <summary class="btn btn--secondary" style="width:fit-content">
                                    <?= Ui::icon('calendar-clock') ?><span>Ask for a different time</span>
                                </summary>

                                <form method="post"
                                      action="<?= Ui::e(Url::to('/appointment/track/' . $appointment['public_token'] . '/reschedule')) ?>"
                                      class="mt-3" data-loading>
                                    <?= Csrf::field() ?>

                                    <?= Ui::notice(
                                        'This sends a request to the office. Your existing appointment stands until they confirm a change.',
                                        'info'
                                    ) ?>

                                    <div class="field-row field-row--2 mt-3">
                                        <?= Ui::field('preferred_date', 'Date you would prefer', 'date', [
                                            'required' => true,
                                            'min'      => Dates::today(),
                                        ]) ?>
                                        <?= Ui::field('preferred_time', 'Time you would prefer', 'time', [
                                            'required' => true,
                                        ]) ?>
                                    </div>

                                    <?= Ui::field('reason', 'Why do you need to move it?', 'textarea', [
                                        'required'  => true,
                                        'rows'      => 3,
                                        'maxlength' => 400,
                                    ]) ?>

                                    <button type="submit" class="btn btn--primary">
                                        <?= Ui::icon('send') ?><span>Send this request to the office</span>
                                    </button>
                                </form>
                            </details>
                        <?php endif; ?>

                        <?php if ($canCancel): ?>
                            <details>
                                <summary class="btn btn--danger-quiet" style="width:fit-content">
                                    <?= Ui::icon('calendar-x') ?><span>Cancel this appointment</span>
                                </summary>

                                <form method="post"
                                      action="<?= Ui::e(Url::to('/appointment/track/' . $appointment['public_token'] . '/cancel')) ?>"
                                      class="mt-3" data-loading>
                                    <?= Csrf::field() ?>

                                    <?= Ui::notice(
                                        'Cancelling cannot be undone. You would need to submit a fresh request.',
                                        'warn'
                                    ) ?>

                                    <div class="mt-3">
                                        <?= Ui::field('reason', 'Reason for cancelling', 'textarea', [
                                            'required'  => true,
                                            'rows'      => 3,
                                            'maxlength' => 400,
                                            'hint'      => 'A brief reason helps the office plan.',
                                        ]) ?>
                                    </div>

                                    <button type="submit" class="btn btn--danger">
                                        <?= Ui::icon('calendar-x') ?><span>Cancel my appointment</span>
                                    </button>
                                </form>
                            </details>
                        <?php endif; ?>
                    </div>
                </div>
            <?php elseif (!$closed): ?>
                <?= Ui::notice(
                    sprintf(
                        'Changes can no longer be made online — cancellation closes %d hours before the appointment '
                        . 'and rescheduling %d hours before. Please telephone the office on %s.',
                        $cancelDeadlineHours,
                        $rescheduleNoticeHours,
                        (string) Settings::get('contact_phone', '')
                    ),
                    'warn',
                    'Too close to the appointment'
                ) ?>
            <?php endif; ?>
        </div>

        <div class="stack">
            <div class="card">
                <div class="card__head"><h2>Progress</h2></div>
                <div class="card__body">
                    <div class="tracker">
                        <?php foreach ($timeline as $stage): ?>
                            <div class="tracker__step is-<?= Ui::e($stage['state']) ?>">
                                <div class="tracker__title"><?= Ui::e($stage['label']) ?></div>
                                <?php if ($stage['note'] !== null): ?>
                                    <div class="tracker__meta"><?= Ui::e($stage['note']) ?></div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <?php if ($qrSvg !== null): ?>
                <div class="card">
                    <div class="card__body text-center">
                        <p class="eyebrow mb-2">Your arrival code</p>
                        <figure class="qr-panel" style="margin:0 auto">
                            <?= $qrSvg ?>
                            <figcaption>Show this at reception. Staff will scan it to check you in.</figcaption>
                        </figure>
                    </div>
                </div>
            <?php endif; ?>

            <div class="card card--tint">
                <div class="card__body">
                    <h3 style="font-size:.9rem" class="mb-1">Contact the office</h3>
                    <p class="small mb-0">
                        <?= Ui::e((string) Settings::get('contact_phone', '')) ?><br>
                        <a href="mailto:<?= Ui::e((string) Settings::get('contact_email', '')) ?>?subject=<?= Ui::e('Appointment ' . $appointment['reference']) ?>">
                            <?= Ui::e((string) Settings::get('contact_email', '')) ?>
                        </a>
                    </p>
                    <p class="tiny muted mt-2 mb-0">
                        Please quote reference <?= Ui::e($appointment['reference']) ?> in any correspondence.
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>
