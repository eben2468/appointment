<?php
/**
 * A staff member's view of their own request. Deliberately narrower than the
 * office view: no internal notes, no audit trail, no other people's business.
 *
 * @var array $appointment
 * @var array $history
 * @var array $attachments
 * @var array $notes
 * @var bool  $canCancel
 */

use App\Core\Csrf;
use App\Core\Dates;
use App\Core\Settings;
use App\Core\Url;
use App\Services\AppointmentService;
use App\Services\NotificationService;
use App\Support\Ui;

$id        = (int) $appointment['id'];
$status    = (string) $appointment['status'];
$scheduled = in_array($status, ['confirmed', 'rescheduled', 'checked_in'], true);
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([
            ['label' => 'My requests', 'href' => '/my/appointments'],
            ['label' => (string) $appointment['reference']],
        ]) ?>

        <div class="row gap-2">
            <h1><?= Ui::e($appointment['purpose'] ?: $appointment['title']) ?></h1>
            <?= Ui::status($status) ?>
        </div>

        <p class="page-head__meta">
            <?= Ui::reference((string) $appointment['reference']) ?>
            <span class="dot-sep">·</span>
            submitted <?= Ui::e(Dates::relative((string) $appointment['created_at'])) ?>
        </p>
    </div>
</div>

<?php if ($status === 'pending'): ?>
    <div class="mb-3"><?= Ui::notice(
        'Your request is with the Office of the Vice-Chancellor. You will be emailed as soon as a decision is made.',
        'info',
        'Awaiting a decision'
    ) ?></div>
<?php elseif ($status === 'info_requested'): ?>
    <div class="mb-3"><?= Ui::notice(
        'The office has written to you asking for more information. Please check your email and reply to them '
        . 'directly — your request waits until they hear back.',
        'warn',
        'They need more from you'
    ) ?></div>
<?php elseif ($scheduled): ?>
    <div class="mb-3"><?= Ui::notice(
        'Confirmed for <strong>' . Ui::e(Dates::humanDate((string) $appointment['appointment_date']))
        . '</strong> at <strong>' . Ui::e(Dates::humanTime((string) $appointment['start_time']))
        . '</strong>, ' . Ui::e(NotificationService::locationText($appointment))
        . '. Please arrive a few minutes early.',
        'ok',
        'Confirmed',
        true
    ) ?></div>
<?php elseif ($status === 'declined'): ?>
    <div class="mb-3"><?= Ui::notice(
        (string) ($appointment['decline_reason'] ?: 'The office was unable to grant this request.'),
        'danger',
        'Not granted'
    ) ?></div>
<?php elseif ($status === 'cancelled'): ?>
    <div class="mb-3"><?= Ui::notice(
        (string) ($appointment['cancellation_reason'] ?: 'This request was cancelled.'),
        'warn',
        'Cancelled'
    ) ?></div>
<?php elseif ($status === 'completed'): ?>
    <div class="mb-3"><?= Ui::notice('This meeting took place. Thank you.', 'ok', 'Completed') ?></div>
<?php endif; ?>

<div class="grid grid--sidebar-right">
    <div class="stack">
        <section class="card">
            <div class="card__head"><h2>Your request</h2></div>
            <div class="card__body">
                <dl class="detail-list">
                    <dt>Subject</dt>
                    <dd><?= Ui::category($appointment['category_name'] ?? null, $appointment['category_colour'] ?? null) ?></dd>

                    <dt>Purpose</dt>
                    <dd><strong><?= Ui::e($appointment['purpose']) ?></strong></dd>

                    <dt><?= $scheduled ? 'Date' : 'Requested date' ?></dt>
                    <dd><?= Ui::e(Dates::humanDate((string) $appointment['appointment_date'])) ?></dd>

                    <dt><?= $scheduled ? 'Time' : 'Requested time' ?></dt>
                    <dd>
                        <?= Ui::e(Dates::humanRange((string) $appointment['start_time'], (string) $appointment['end_time'])) ?>
                        <span class="muted small">(<?= Ui::duration((int) $appointment['duration_minutes']) ?>)</span>
                    </dd>

                    <?php if (!empty($appointment['preferred_date'])
                        && (string) $appointment['preferred_date'] !== (string) $appointment['appointment_date']): ?>
                        <dt>You originally asked for</dt>
                        <dd class="muted" style="text-decoration:line-through">
                            <?= Ui::e(Dates::humanDate((string) $appointment['preferred_date'])) ?>
                            at <?= Ui::e(Dates::humanTime((string) $appointment['preferred_time'])) ?>
                        </dd>
                    <?php endif; ?>

                    <?php if ($scheduled): ?>
                        <dt>Where</dt>
                        <dd><?= Ui::e(NotificationService::locationText($appointment)) ?></dd>
                    <?php endif; ?>

                    <dt>Format</dt>
                    <dd><?= Ui::modeBadge((string) $appointment['meeting_mode']) ?></dd>

                    <dt>Attending</dt>
                    <dd><?= (int) $appointment['number_of_visitors'] ?></dd>
                </dl>

                <?php if (!empty($appointment['description'])): ?>
                    <div class="divider"></div>
                    <p class="eyebrow mb-2">What you wrote</p>
                    <p class="mb-0" style="white-space:pre-line"><?= Ui::e($appointment['description']) ?></p>
                <?php endif; ?>
            </div>
        </section>

        <?php if ($notes !== []): ?>
            <section class="card">
                <div class="card__head">
                    <div>
                        <h2>Messages from the office</h2>
                        <div class="card__head-note">Notes the office has chosen to share with you.</div>
                    </div>
                </div>
                <div class="card__body">
                    <div class="timeline">
                        <?php foreach ($notes as $note): ?>
                            <div class="timeline__item timeline__item--info">
                                <div class="timeline__title"><?= Ui::e($note['author_name'] ?? 'The office') ?></div>
                                <div class="timeline__meta"><?= Ui::e(Dates::humanStamp((string) $note['created_at'])) ?></div>
                                <div class="timeline__body" style="white-space:pre-line"><?= Ui::e($note['note']) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <section class="card">
            <div class="card__head"><h2>Progress</h2></div>
            <div class="card__body">
                <div class="timeline">
                    <?php foreach ($history as $entry): ?>
                        <?php
                        $variant = match ((string) $entry['to_status']) {
                            'confirmed', 'completed' => 'ok',
                            'declined', 'cancelled'  => 'danger',
                            'rescheduled'            => 'warn',
                            default                  => 'info',
                        };
                        ?>
                        <div class="timeline__item timeline__item--<?= $variant ?>">
                            <div class="timeline__title">
                                <?= Ui::e(AppointmentService::statusLabel((string) $entry['to_status'])) ?>
                            </div>
                            <div class="timeline__meta"><?= Ui::e(Dates::humanStamp((string) $entry['created_at'])) ?></div>
                            <?php if (!empty($entry['reason'])): ?>
                                <div class="timeline__body"><?= Ui::e($entry['reason']) ?></div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
    </div>

    <div class="stack">
        <?php if ($attachments !== []): ?>
            <section class="card">
                <div class="card__head"><h2>Your documents</h2></div>
                <div class="card__body card__body--tight">
                    <div class="file-list">
                        <?php foreach ($attachments as $file): ?>
                            <div class="file-item">
                                <?= Ui::icon('paperclip') ?>
                                <a class="file-item__name" target="_blank" rel="noopener"
                                   href="<?= Ui::e(Url::to('/attachments/' . (int) $file['id'])) ?>">
                                    <?= Ui::e($file['original_name']) ?>
                                </a>
                                <span class="file-item__size"><?= Ui::bytes((int) $file['size_bytes']) ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($canCancel): ?>
            <section class="card">
                <div class="card__body">
                    <p class="eyebrow mb-2">Withdraw this request</p>
                    <p class="small subtle mb-2">
                        If the matter has been resolved another way, please withdraw the request so the time can be
                        offered to somebody else.
                    </p>

                    <details>
                        <summary class="btn btn--danger-quiet btn--block" style="justify-content:center">
                            <?= Ui::icon('calendar-x') ?><span>Withdraw my request</span>
                        </summary>

                        <form method="post" action="<?= Ui::e(Url::to('/my/appointments/' . $id . '/cancel')) ?>"
                              class="mt-3" data-loading>
                            <?= Csrf::field() ?>
                            <?= Ui::field('reason', 'Why are you withdrawing it?', 'textarea', [
                                'required' => true, 'rows' => 3, 'maxlength' => 400,
                            ]) ?>
                            <button type="submit" class="btn btn--danger btn--block">
                                <?= Ui::icon('check') ?><span>Confirm withdrawal</span>
                            </button>
                        </form>
                    </details>
                </div>
            </section>
        <?php endif; ?>

        <section class="card card--tint">
            <div class="card__body">
                <h3 style="font-size:.9rem" class="mb-1">Need to speak to the office?</h3>
                <p class="small mb-0">
                    <?= Ui::e((string) Settings::get('contact_phone', '')) ?><br>
                    <a href="mailto:<?= Ui::e((string) Settings::get('contact_email', '')) ?>">
                        <?= Ui::e((string) Settings::get('contact_email', '')) ?>
                    </a>
                </p>
                <p class="tiny muted mt-2 mb-0">Please quote <?= Ui::e($appointment['reference']) ?>.</p>
            </div>
        </section>
    </div>
</div>
