<?php
/**
 * Appointment detail — every action the office can take on one appointment.
 *
 * @var array       $appointment
 * @var array       $notes
 * @var array       $history
 * @var array       $attachments
 * @var array       $followUps
 * @var array|null  $checkIn
 * @var array|null  $briefing
 * @var array       $auditTrail
 * @var string|null $qrSvg
 * @var string      $trackingUrl
 * @var array       $visitorMessages
 * @var int         $unreadMessages
 */

use App\Core\Auth;
use App\Core\Dates;
use App\Core\Str;
use App\Core\Url;
use App\Services\AppointmentService;
use App\Services\FollowUpService;
use App\Services\NotificationService;
use App\Support\Ui;

$id        = (int) $appointment['id'];
$status    = (string) $appointment['status'];
$private   = (int) $appointment['is_private'] === 1;
$pending   = in_array($status, ['pending', 'info_requested'], true);
$scheduled = in_array($status, ['confirmed', 'rescheduled'], true);
$closed    = in_array($status, ['completed', 'declined', 'cancelled', 'no_show'], true);
$api       = '/api/appointments/' . $id;
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([
            ['label' => 'Appointments', 'href' => '/appointments'],
            ['label' => (string) $appointment['reference']],
        ]) ?>

        <div class="row gap-2" style="margin-bottom:.3rem">
            <h1><?= Ui::e($private ? 'Private appointment' : ($appointment['visitor_name'] ?? $appointment['title'])) ?></h1>
            <?= Ui::status($status) ?>
            <?= Ui::priorityBadge((string) $appointment['priority']) ?>
            <?php if ($private): ?><?= Ui::privateBadge() ?><?php endif; ?>
        </div>

        <p class="page-head__meta">
            <?= Ui::reference((string) $appointment['reference']) ?>
            <span class="dot-sep">·</span>
            <?= Ui::e(Ui::sourceLabel((string) $appointment['source'])) ?>
            <span class="dot-sep">·</span>
            submitted <?= Ui::e(Dates::relative((string) $appointment['created_at'])) ?>
        </p>
    </div>

    <div class="page-head__actions">
        <?php if (Auth::can('appointments.edit')): ?>
            <a class="btn btn--secondary btn--sm" href="<?= Ui::e(Url::to('/appointments/' . $id . '/edit')) ?>">
                <?= Ui::icon('edit') ?><span>Edit</span>
            </a>
        <?php endif; ?>

        <div class="dropdown">
            <button type="button" class="btn btn--secondary btn--sm" data-dropdown-toggle aria-expanded="false">
                <?= Ui::icon('more') ?><span>More</span>
            </button>

            <div class="dropdown__panel">
                <a class="menu-item" href="<?= Ui::e(Url::to('/appointments/' . $id . '/print')) ?>" target="_blank" rel="noopener">
                    <?= Ui::icon('printer') ?><span>Print the briefing sheet</span>
                </a>
                <a class="menu-item" href="<?= Ui::e(Url::to('/appointments/' . $id . '/pdf')) ?>">
                    <?= Ui::icon('file-text') ?><span>Download as PDF</span>
                </a>

                <?php if (Auth::can('notifications.send')): ?>
                    <div class="menu-divider"></div>
                    <button type="button" class="menu-item" data-modal-load="/appointments/<?= $id ?>/panel/message">
                        <?= Ui::icon('send') ?><span>Send a message to the visitor</span>
                    </button>
                    <?php if ($scheduled): ?>
                        <button type="button" class="menu-item" data-action="send-reminder"
                                data-endpoint="<?= Ui::e($api . '/reminder') ?>" data-after="none">
                            <?= Ui::icon('bell') ?><span>Send a reminder now</span>
                        </button>
                    <?php endif; ?>
                <?php endif; ?>

                <?php if (!$closed && Auth::can('appointments.reschedule')): ?>
                    <div class="menu-divider"></div>
                    <button type="button" class="menu-item" data-modal-load="/appointments/<?= $id ?>/panel/reschedule"
                            data-modal-size="lg">
                        <?= Ui::icon('calendar-clock') ?><span>Reschedule</span>
                    </button>
                <?php endif; ?>

                <?php if ($scheduled && Auth::can('appointments.complete')): ?>
                    <button type="button" class="menu-item" data-action="no-show" data-endpoint="<?= Ui::e($api . '/no-show') ?>">
                        <?= Ui::icon('user-x') ?><span>Record a no-show</span>
                    </button>
                <?php endif; ?>

                <?php if (Auth::can('appointments.delete')): ?>
                    <div class="menu-divider"></div>
                    <button type="button" class="menu-item menu-item--danger" data-action="delete"
                            data-endpoint="<?= Ui::e($api . '/delete') ?>" data-after="redirect">
                        <?= Ui::icon('trash') ?><span>Delete this appointment</span>
                    </button>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="stack">

    <!-- ==================================================== Action bar -->
    <?php if (!$closed): ?>
        <section class="card card--crested no-print">
            <div class="card__body card__body--tight">
                <div class="row row--between">
                    <div class="row gap-2" style="flex:1 1 auto">
                        <?php if ($pending && Auth::can('appointments.approve')): ?>
                            <button type="button" class="btn btn--success"
                                    data-modal-load="/appointments/<?= $id ?>/panel/approve" data-modal-size="lg">
                                <?= Ui::icon('check-circle') ?><span>Approve</span>
                            </button>

                            <?= Ui::actionButton('decline', $api . '/decline', 'Decline', 'x-circle', 'danger-quiet') ?>

                            <?php if (Auth::can('appointments.reschedule')): ?>
                                <button type="button" class="btn btn--secondary"
                                        data-modal-load="/appointments/<?= $id ?>/panel/alternative" data-modal-size="lg">
                                    <?= Ui::icon('calendar-clock') ?><span>Suggest another time</span>
                                </button>
                            <?php endif; ?>

                            <button type="button" class="btn btn--ghost"
                                    data-action="request-info"
                                    data-endpoint="<?= Ui::e($api . '/request-info') ?>"
                                    data-confirm-title="Ask for more information?"
                                    data-confirm-message="The requester will be emailed and the request will wait until they reply."
                                    data-confirm-label="Send the query">
                                <?= Ui::icon('help') ?><span>Ask for more information</span>
                            </button>
                        <?php endif; ?>

                        <?php if ($scheduled): ?>
                            <?php if (Auth::can('appointments.checkin')): ?>
                                <?= Ui::actionButton('check-in', $api . '/check-in', 'Check the visitor in', 'user-check', 'primary') ?>
                            <?php endif; ?>

                            <?php if (Auth::can('appointments.complete')): ?>
                                <button type="button" class="btn btn--secondary"
                                        data-modal-load="/appointments/<?= $id ?>/panel/complete">
                                    <?= Ui::icon('check') ?><span>Mark completed</span>
                                </button>
                            <?php endif; ?>

                            <?php if (Auth::can('appointments.cancel')): ?>
                                <?= Ui::actionButton('cancel', $api . '/cancel', 'Cancel', 'calendar-x', 'danger-quiet') ?>
                            <?php endif; ?>
                        <?php endif; ?>

                        <?php if ($status === 'checked_in'): ?>
                            <?php if (Auth::can('appointments.complete')): ?>
                                <button type="button" class="btn btn--primary"
                                        data-modal-load="/appointments/<?= $id ?>/panel/complete">
                                    <?= Ui::icon('check-circle') ?><span>Meeting finished</span>
                                </button>
                            <?php endif; ?>

                            <?php if (Auth::can('appointments.checkin')): ?>
                                <?= Ui::actionButton('check-out', $api . '/check-out', 'Check out', 'log-out', 'secondary') ?>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>

                    <div class="row gap-1 flex-none">
                        <?php if (Auth::can('appointments.notes')): ?>
                            <button type="button" class="btn btn--ghost btn--sm"
                                    data-modal-load="/appointments/<?= $id ?>/panel/note">
                                <?= Ui::icon('edit') ?><span>Add a note</span>
                            </button>
                        <?php endif; ?>

                        <?php if (Auth::can('followups.manage')): ?>
                            <button type="button" class="btn btn--ghost btn--sm"
                                    data-modal-load="/appointments/<?= $id ?>/panel/followup">
                                <?= Ui::icon('clipboard-check') ?><span>Add a follow-up</span>
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </section>
    <?php else: ?>
        <?php
        $closedCopy = match ($status) {
            'completed' => ['ok', 'This meeting took place', 'Outcome: ' . Ui::outcomeLabel($appointment['outcome'])
                . ($appointment['completed_at'] !== null ? ' · recorded ' . Dates::humanStamp((string) $appointment['completed_at']) : '')],
            'declined'  => ['danger', 'This request was declined', (string) ($appointment['decline_reason'] ?: 'No reason was recorded.')],
            'cancelled' => ['warn', 'This appointment was cancelled'
                . ((int) $appointment['cancelled_by_visitor'] === 1 ? ' by the visitor' : ' by the office'),
                (string) ($appointment['cancellation_reason'] ?: 'No reason was recorded.')],
            default     => ['warn', 'The visitor did not attend', 'Recorded as a no-show. It appears in the no-show report.'],
        };
        ?>
        <?= Ui::notice($closedCopy[2], $closedCopy[0], $closedCopy[1]) ?>

        <?php if (Auth::can('appointments.notes') || Auth::can('followups.manage')): ?>
            <div class="row no-print">
                <?php if (Auth::can('appointments.notes')): ?>
                    <button type="button" class="btn btn--secondary btn--sm" data-modal-load="/appointments/<?= $id ?>/panel/note">
                        <?= Ui::icon('edit') ?><span>Add a note</span>
                    </button>
                <?php endif; ?>
                <?php if (Auth::can('followups.manage')): ?>
                    <button type="button" class="btn btn--secondary btn--sm" data-modal-load="/appointments/<?= $id ?>/panel/followup">
                        <?= Ui::icon('clipboard-check') ?><span>Add a follow-up</span>
                    </button>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($status === 'info_requested'): ?>
        <?= Ui::notice('The requester has been asked for more information and has not yet replied. '
            . 'Their reply will arrive by email, not through the system.', 'violet', 'Waiting on the requester') ?>
    <?php endif; ?>

    <?php if ((int) $appointment['reschedule_count'] > 0 && $appointment['original_date'] !== null): ?>
        <?= Ui::notice(sprintf(
            'Moved %d time%s. Originally %s at %s.%s',
            (int) $appointment['reschedule_count'],
            (int) $appointment['reschedule_count'] === 1 ? '' : 's',
            Dates::humanDate((string) $appointment['original_date']),
            Dates::humanTime((string) $appointment['original_start_time']),
            $appointment['reschedule_reason'] !== null ? ' Reason: ' . $appointment['reschedule_reason'] : ''
        ), 'teal', 'This appointment has been rescheduled') ?>
    <?php endif; ?>

    <div class="grid grid--sidebar-right">
        <!-- ================================================ Left column -->
        <div class="stack">

            <!-- Appointment -->
            <section class="card">
                <div class="card__head">
                    <h2>The appointment</h2>
                    <?php if ($appointment['approved_by'] !== null): ?>
                        <span class="small muted">
                            Approved by <?= Ui::e(trim(($appointment['approver_first_name'] ?? '') . ' ' . ($appointment['approver_last_name'] ?? ''))) ?>
                            <?= Ui::e(Dates::relative((string) $appointment['approved_at'])) ?>
                        </span>
                    <?php endif; ?>
                </div>

                <div class="card__body">
                    <div class="facts mb-3">
                        <div class="fact">
                            <span class="fact__label">Date</span>
                            <span class="fact__value"><?= Ui::e(Dates::humanDate((string) $appointment['appointment_date'])) ?></span>
                        </div>
                        <div class="fact">
                            <span class="fact__label">Time</span>
                            <span class="fact__value"><?= Ui::e(Dates::humanRange((string) $appointment['start_time'], (string) $appointment['end_time'])) ?></span>
                        </div>
                        <div class="fact">
                            <span class="fact__label">Duration</span>
                            <span class="fact__value"><?= Ui::duration((int) $appointment['duration_minutes']) ?></span>
                        </div>
                        <div class="fact">
                            <span class="fact__label">Attending</span>
                            <span class="fact__value"><?= (int) $appointment['number_of_visitors'] ?></span>
                        </div>
                    </div>

                    <dl class="detail-list">
                        <dt>Title</dt>
                        <dd><?= Ui::e($appointment['title']) ?></dd>

                        <dt>Purpose</dt>
                        <dd><?= Ui::e($appointment['purpose'] ?: '—') ?></dd>

                        <dt>Category</dt>
                        <dd><?= Ui::category($appointment['category_name'] ?? null, $appointment['category_colour'] ?? null) ?></dd>

                        <dt>Format</dt>
                        <dd><?= Ui::modeBadge((string) $appointment['meeting_mode']) ?></dd>

                        <dt>Venue</dt>
                        <dd>
                            <?= Ui::e(NotificationService::locationText($appointment)) ?>
                            <?php if (!empty($appointment['room_location'])): ?>
                                <span class="cell-sub"><?= Ui::e($appointment['room_location']) ?></span>
                            <?php endif; ?>
                        </dd>

                        <?php if (!empty($appointment['virtual_link'])): ?>
                            <dt>Meeting link</dt>
                            <dd>
                                <a href="<?= Ui::e($appointment['virtual_link']) ?>" target="_blank" rel="noopener noreferrer">
                                    <?= Ui::e(Str::limit((string) $appointment['virtual_link'], 52)) ?> <?= Ui::icon('external') ?>
                                </a>
                            </dd>
                        <?php endif; ?>

                        <dt>With</dt>
                        <dd>
                            <?= Ui::e(trim(($appointment['executive_first_name'] ?? '') . ' ' . ($appointment['executive_last_name'] ?? ''))
                                ?: 'The Vice-Chancellor') ?>
                        </dd>

                        <?php if (!empty($appointment['preferred_date'])
                            && (string) $appointment['preferred_date'] !== (string) $appointment['appointment_date']): ?>
                            <dt>Originally requested</dt>
                            <dd class="muted">
                                <?= Ui::e(Dates::humanDate((string) $appointment['preferred_date'])) ?>
                                at <?= Ui::e(Dates::humanTime((string) $appointment['preferred_time'])) ?>
                            </dd>
                        <?php endif; ?>

                        <?php if (!empty($appointment['alternative_date'])): ?>
                            <dt>Alternative offered by the visitor</dt>
                            <dd>
                                <?= Ui::e(Dates::humanDate((string) $appointment['alternative_date'])) ?>
                                <?php if (!empty($appointment['alternative_time'])): ?>
                                    at <?= Ui::e(Dates::humanTime((string) $appointment['alternative_time'])) ?>
                                <?php endif; ?>
                            </dd>
                        <?php endif; ?>

                        <dt>Created by</dt>
                        <dd>
                            <?= Ui::e(trim(($appointment['creator_first_name'] ?? '') . ' ' . ($appointment['creator_last_name'] ?? ''))
                                ?: 'The visitor, through the portal') ?>
                            <span class="cell-sub"><?= Ui::e(Dates::humanStamp((string) $appointment['created_at'])) ?></span>
                        </dd>
                    </dl>

                    <?php if (!empty($appointment['description'])): ?>
                        <div class="divider"></div>
                        <p class="eyebrow mb-2">Description as submitted</p>
                        <p class="mb-0" style="white-space:pre-line"><?= Ui::e($appointment['description']) ?></p>
                    <?php endif; ?>
                </div>
            </section>

            <!-- Visitor messages -->
            <?php if (\App\Services\VisitorMessageService::available()): ?>
            <section class="card" id="messages">
                <div class="card__head">
                    <div>
                        <h2>Messages with the visitor</h2>
                        <div class="card__head-note">
                            What the visitor writes from their tracking page, and your replies. Replies are emailed to the visitor and shown on their page.
                        </div>
                    </div>
                    <?php if ($unreadMessages > 0): ?>
                        <?= Ui::badge($unreadMessages . ' new', 'warn') ?>
                    <?php endif; ?>
                </div>

                <div class="card__body stack">
                    <?php if ($visitorMessages === []): ?>
                        <?= Ui::empty('No messages yet',
                            'When the visitor writes from their tracking page — for example to accept a suggested time — it appears here.',
                            'mail', '', true) ?>
                    <?php else: ?>
                        <div class="msg-thread">
                            <?php foreach ($visitorMessages as $msg): ?>
                                <div class="msg msg--<?= $msg['sender'] === 'office' ? 'office' : 'visitor' ?><?= $msg['sender'] === 'visitor' && (int) $msg['is_read'] === 0 ? ' is-new' : '' ?>">
                                    <div class="msg__meta">
                                        <strong><?= Ui::e((string) $msg['author_name']) ?></strong>
                                        <?= Ui::badge($msg['sender'] === 'office' ? 'Office' : 'Visitor', $msg['sender'] === 'office' ? 'ghost' : 'info') ?>
                                        <?php if ($msg['kind'] === 'accepted'): ?>
                                            <?= Ui::badge('Accepted the time', 'ok') ?>
                                        <?php elseif ($msg['kind'] === 'declined'): ?>
                                            <?= Ui::badge('Time does not suit', 'warn') ?>
                                        <?php endif; ?>
                                        <?php if ($msg['sender'] === 'visitor' && (int) $msg['is_read'] === 0): ?>
                                            <?= Ui::badge('New', 'danger') ?>
                                        <?php endif; ?>
                                        <span class="dot-sep">·</span>
                                        <?= Ui::e(Dates::humanStamp((string) $msg['created_at'])) ?>
                                    </div>
                                    <div class="msg__body"><?= nl2br(Ui::e((string) $msg['body'])) ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <?php if (Auth::can('appointments.view')): ?>
                        <form method="post" action="<?= Ui::e(Url::to('/appointments/' . $id . '/messages')) ?>" class="no-print" data-loading>
                            <?= \App\Core\Csrf::field() ?>
                            <?= Ui::field('message', 'Reply to the visitor', 'textarea', [
                                'required'  => true,
                                'rows'      => 3,
                                'maxlength' => 3000,
                                'hint'      => empty($appointment['visitor_email'])
                                    ? 'There is no email address on file, so the reply will only appear on their tracking page.'
                                    : 'Sent to ' . $appointment['visitor_email'] . ' and shown on their tracking page.',
                            ]) ?>
                            <button type="submit" class="btn btn--primary">
                                <?= Ui::icon('send') ?><span>Send reply</span>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </section>
            <?php endif; ?>

            <!-- Notes -->
            <section class="card">
                <div class="card__head">
                    <div>
                        <h2>Notes</h2>
                        <div class="card__head-note">Internal to the office. Notes are never shown to visitors.</div>
                    </div>
                    <?php if (Auth::can('appointments.notes')): ?>
                        <button type="button" class="btn btn--secondary btn--sm no-print"
                                data-modal-load="/appointments/<?= $id ?>/panel/note">
                            <?= Ui::icon('plus') ?><span>Add a note</span>
                        </button>
                    <?php endif; ?>
                </div>

                <div class="card__body">
                    <?php if ($notes === []): ?>
                        <?= Ui::empty('No notes yet',
                            'Record what was agreed, who else attended, or anything the Vice-Chancellor should know.',
                            'edit', '', true) ?>
                    <?php else: ?>
                        <div class="timeline">
                            <?php foreach ($notes as $note): ?>
                                <div class="timeline__item timeline__item--<?= $note['note_type'] === 'outcome' ? 'ok' : 'info' ?>">
                                    <div class="timeline__title">
                                        <?= Ui::e($note['author_name'] ?? 'Office') ?>
                                        <?= Ui::badge(ucfirst(str_replace('_', ' ', (string) $note['note_type'])), 'ghost') ?>
                                        <?php if ((int) $note['is_private'] === 0): ?>
                                            <?= Ui::badge('Shared with the visitor', 'teal') ?>
                                        <?php endif; ?>
                                    </div>
                                    <div class="timeline__meta"><?= Ui::e(Dates::humanStamp((string) $note['created_at'])) ?></div>
                                    <div class="timeline__body" style="white-space:pre-line"><?= Ui::e($note['note']) ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>

            <!-- Follow-ups -->
            <section class="card">
                <div class="card__head">
                    <h2>Follow-ups</h2>
                    <?php if (Auth::can('followups.manage')): ?>
                        <button type="button" class="btn btn--secondary btn--sm no-print"
                                data-modal-load="/appointments/<?= $id ?>/panel/followup">
                            <?= Ui::icon('plus') ?><span>Add</span>
                        </button>
                    <?php endif; ?>
                </div>

                <div class="card__body card__body--flush">
                    <?php if ($followUps === []): ?>
                        <?= Ui::empty('No follow-ups', 'Anything arising from this meeting can be tracked here.',
                            'clipboard-check', '', true) ?>
                    <?php else: ?>
                        <div class="table-wrap">
                            <table class="table table--compact table--responsive">
                                <thead>
                                    <tr><th>Task</th><th>Owner</th><th>Due</th><th>Status</th><th></th></tr>
                                </thead>
                                <tbody>
                                <?php foreach ($followUps as $task): ?>
                                    <tr>
                                        <td class="is-stacked" data-label="Task">
                                            <a class="cell-link" href="<?= Ui::e(Url::to('/follow-ups/' . (int) $task['id'])) ?>">
                                                <?= Ui::e($task['task']) ?>
                                            </a>
                                            <?= Ui::priorityBadge((string) $task['priority']) ?>
                                        </td>
                                        <td data-label="Owner">
                                            <?= Ui::e(trim(($task['assignee_first'] ?? '') . ' ' . ($task['assignee_last'] ?? '')) ?: 'Unassigned') ?>
                                        </td>
                                        <td data-label="Due"><?= Ui::e(Dates::shortDate((string) $task['due_date'])) ?></td>
                                        <td data-label="Status"><?= Ui::followUpStatus($task) ?></td>
                                        <td class="is-actions" data-label="">
                                            <?php if (Auth::can('followups.manage') && $task['status'] !== 'completed'): ?>
                                                <div class="row-actions">
                                                    <button type="button" class="icon-btn" title="Mark completed"
                                                            data-action="complete"
                                                            data-endpoint="/api/followups/<?= (int) $task['id'] ?>/status"
                                                            data-payload='{"status":"completed"}'
                                                            data-confirm-title="Mark this follow-up completed?"
                                                            data-confirm-label="Mark completed">
                                                        <?= Ui::icon('check') ?>
                                                    </button>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </section>

            <!-- History -->
            <section class="card">
                <div class="card__head">
                    <div>
                        <h2>History</h2>
                        <div class="card__head-note">Every change to this appointment, in order.</div>
                    </div>
                </div>

                <div class="card__body">
                    <div class="timeline">
                        <?php foreach ($history as $entry): ?>
                            <?php
                            $variant = match ((string) $entry['to_status']) {
                                'confirmed', 'completed'  => 'ok',
                                'declined', 'cancelled'   => 'danger',
                                'rescheduled', 'no_show'  => 'warn',
                                'checked_in'              => 'info',
                                default                   => '',
                            };
                            ?>
                            <div class="timeline__item <?= $variant !== '' ? 'timeline__item--' . $variant : '' ?>">
                                <div class="timeline__title">
                                    <?php if ($entry['from_status'] !== null): ?>
                                        <?= Ui::e(AppointmentService::statusLabel((string) $entry['from_status'])) ?>
                                        <?= Ui::icon('arrow-right') ?>
                                    <?php endif; ?>
                                    <?= Ui::e(AppointmentService::statusLabel((string) $entry['to_status'])) ?>
                                </div>

                                <div class="timeline__meta">
                                    <?= Ui::e($entry['changed_by_name'] ?? 'System') ?>
                                    <span class="dot-sep">·</span>
                                    <?= Ui::e(Dates::humanStamp((string) $entry['created_at'])) ?>
                                </div>

                                <?php if ($entry['from_date'] !== null && $entry['to_date'] !== null
                                    && ($entry['from_date'] !== $entry['to_date'] || $entry['from_time'] !== $entry['to_time'])): ?>
                                    <div class="timeline__body">
                                        <span class="muted" style="text-decoration:line-through">
                                            <?= Ui::e(Dates::shortDate((string) $entry['from_date'])) ?>
                                            <?= Ui::e(Dates::humanTime((string) $entry['from_time'])) ?>
                                        </span>
                                        <?= Ui::icon('arrow-right') ?>
                                        <strong>
                                            <?= Ui::e(Dates::shortDate((string) $entry['to_date'])) ?>
                                            <?= Ui::e(Dates::humanTime((string) $entry['to_time'])) ?>
                                        </strong>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($entry['reason'])): ?>
                                    <div class="timeline__body"><?= Ui::e($entry['reason']) ?></div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>
        </div>

        <!-- =============================================== Right column -->
        <div class="stack">

            <!-- Visitor -->
            <?php if ($appointment['visitor_id'] !== null): ?>
                <section class="card">
                    <div class="card__head">
                        <h2>Visitor</h2>
                        <?php if (Auth::can('visitors.view')): ?>
                            <a class="btn btn--ghost btn--sm" href="<?= Ui::e(Url::to('/visitors/' . (int) $appointment['visitor_id'])) ?>">
                                <span>Full record</span><?= Ui::icon('arrow-right') ?>
                            </a>
                        <?php endif; ?>
                    </div>

                    <div class="card__body">
                        <div class="row row--top gap-2 mb-3">
                            <?= Ui::avatar((string) $appointment['visitor_name'], 'lg',
                                (int) $appointment['visitor_is_vip'] === 1 ? 'gold' : '') ?>
                            <div class="flex-1">
                                <div class="strong"><?= Ui::e($appointment['visitor_name']) ?></div>
                                <?php if (!empty($appointment['visitor_position'])): ?>
                                    <div class="small subtle"><?= Ui::e($appointment['visitor_position']) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($appointment['visitor_organization'])): ?>
                                    <div class="small subtle"><?= Ui::e($appointment['visitor_organization']) ?></div>
                                <?php endif; ?>
                                <?php if ((int) $appointment['visitor_is_vip'] === 1): ?>
                                    <div class="mt-1"><?= Ui::badge('Priority visitor', 'gold', 'star') ?></div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <dl class="detail-list detail-list--compact">
                            <?php if (!empty($appointment['visitor_email'])): ?>
                                <dt>Email</dt>
                                <dd><a href="mailto:<?= Ui::e($appointment['visitor_email']) ?>"><?= Ui::e($appointment['visitor_email']) ?></a></dd>
                            <?php endif; ?>
                            <?php if (!empty($appointment['visitor_phone'])): ?>
                                <dt>Telephone</dt>
                                <dd><a href="tel:<?= Ui::e($appointment['visitor_phone']) ?>"><?= Ui::e($appointment['visitor_phone']) ?></a></dd>
                            <?php endif; ?>
                            <?php if (!empty($appointment['visitor_country'])): ?>
                                <dt>Country</dt>
                                <dd><?= Ui::e($appointment['visitor_country']) ?></dd>
                            <?php endif; ?>
                            <?php if (!empty($appointment['visitor_address'])): ?>
                                <dt>Address</dt>
                                <dd><?= Ui::e($appointment['visitor_address']) ?></dd>
                            <?php endif; ?>
                        </dl>
                    </div>
                </section>
            <?php endif; ?>

            <!-- Brief -->
            <?php if ($briefing !== null && $briefing['statistics']['total'] > 1): ?>
                <section class="card card--crested">
                    <div class="card__head">
                        <div>
                            <p class="eyebrow">Executive brief</p>
                            <h2 style="font-size:.95rem;margin-top:.2rem">History with this office</h2>
                        </div>
                    </div>

                    <div class="card__body">
                        <div class="facts mb-3">
                            <div class="fact">
                                <span class="fact__label">Previous meetings</span>
                                <span class="fact__value"><?= (int) $briefing['statistics']['completed'] ?></span>
                            </div>
                            <div class="fact">
                                <span class="fact__label">Last met</span>
                                <span class="fact__value">
                                    <?= $briefing['statistics']['last_visit'] === null ? 'Never'
                                        : Ui::e(Dates::shortDate((string) $briefing['statistics']['last_visit']['appointment_date'])) ?>
                                </span>
                            </div>
                            <?php if ($briefing['statistics']['cancelled'] > 0 || $briefing['statistics']['no_show'] > 0): ?>
                                <div class="fact">
                                    <span class="fact__label">Cancelled / no-show</span>
                                    <span class="fact__value">
                                        <?= (int) $briefing['statistics']['cancelled'] ?> / <?= (int) $briefing['statistics']['no_show'] ?>
                                    </span>
                                </div>
                            <?php endif; ?>
                        </div>

                        <?php if ($briefing['previous'] !== []): ?>
                            <p class="eyebrow mb-1">Previous meetings</p>
                            <?php foreach ($briefing['previous'] as $previous): ?>
                                <a class="row row--between small" style="padding:.32rem 0;color:inherit"
                                   href="<?= Ui::e(Url::to('/appointments/' . (int) $previous['id'])) ?>">
                                    <span class="flex-1 truncate"><?= Ui::e($previous['title']) ?></span>
                                    <span class="muted tiny nowrap"><?= Ui::e(Dates::shortDate((string) $previous['appointment_date'])) ?></span>
                                </a>
                            <?php endforeach; ?>
                        <?php endif; ?>

                        <?php if ($briefing['outstanding'] !== []): ?>
                            <div class="divider divider--soft"></div>
                            <p class="eyebrow mb-1">Outstanding from before</p>
                            <?php foreach ($briefing['outstanding'] as $task): ?>
                                <div class="row row--top gap-1 small" style="padding:.2rem 0">
                                    <?= Ui::icon('flag') ?>
                                    <span class="flex-1"><?= Ui::e($task['task']) ?>
                                        <span class="muted">— due <?= Ui::e(Dates::shortDate((string) $task['due_date'])) ?></span>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>

                        <?php if ($briefing['notes'] !== []): ?>
                            <div class="divider divider--soft"></div>
                            <p class="eyebrow mb-1">From the last meeting</p>
                            <p class="small subtle mb-0" style="white-space:pre-line"><?= Ui::e(
                                Str::limit((string) $briefing['notes'][0]['note'], 320)
                            ) ?></p>
                        <?php endif; ?>
                    </div>
                </section>
            <?php endif; ?>

            <!-- Check-in -->
            <?php if ($checkIn !== null): ?>
                <section class="card">
                    <div class="card__head"><h2>Attendance</h2></div>
                    <div class="card__body">
                        <dl class="detail-list detail-list--compact">
                            <dt>Badge</dt>
                            <dd class="mono"><?= Ui::e($checkIn['badge_no'] ?? '—') ?></dd>
                            <dt>Arrived</dt>
                            <dd>
                                <?= Ui::e(Dates::humanStamp((string) $checkIn['checked_in_at'])) ?>
                                <span class="cell-sub">by <?= Ui::e(trim(($checkIn['in_first'] ?? '') . ' ' . ($checkIn['in_last'] ?? ''))) ?></span>
                            </dd>
                            <dt>Left</dt>
                            <dd>
                                <?php if ($checkIn['checked_out_at'] !== null): ?>
                                    <?= Ui::e(Dates::humanStamp((string) $checkIn['checked_out_at'])) ?>
                                <?php else: ?>
                                    <span class="badge badge--info"><?= Ui::icon('clock') ?>Still in the building</span>
                                <?php endif; ?>
                            </dd>
                            <dt>Party size</dt>
                            <dd><?= (int) $checkIn['party_size'] ?></dd>
                            <?php if (!empty($checkIn['notes'])): ?>
                                <dt>Notes</dt>
                                <dd><?= Ui::e($checkIn['notes']) ?></dd>
                            <?php endif; ?>
                        </dl>
                    </div>
                </section>
            <?php endif; ?>

            <!-- QR + visitor link -->
            <?php if ($qrSvg !== null): ?>
                <section class="card">
                    <div class="card__body text-center">
                        <p class="eyebrow mb-2">Arrival code</p>
                        <figure class="qr-panel" style="margin:0 auto">
                            <div style="width:150px;height:150px"><?= $qrSvg ?></div>
                            <figcaption>Scan at reception to check this visitor in.</figcaption>
                        </figure>

                        <div class="divider divider--soft"></div>

                        <p class="eyebrow mb-1">The visitor&rsquo;s own link</p>
                        <button type="button" class="copy-btn" data-copy="<?= Ui::e($trackingUrl) ?>"
                                data-copy-label="Tracking link">
                            <?= Ui::icon('copy') ?><span>Copy the tracking link</span>
                        </button>
                    </div>
                </section>
            <?php endif; ?>

            <!-- Attachments -->
            <section class="card">
                <div class="card__head">
                    <h2>Documents</h2>
                    <span class="small muted"><?= count($attachments) ?></span>
                </div>

                <div class="card__body card__body--tight">
                    <?php if ($attachments === []): ?>
                        <p class="small muted mb-0" style="padding:.4rem">
                            No documents were attached to this request.
                        </p>
                    <?php else: ?>
                        <div class="file-list">
                            <?php foreach ($attachments as $file): ?>
                                <div class="file-item">
                                    <?= Ui::icon('paperclip') ?>
                                    <a class="file-item__name" href="<?= Ui::e(Url::to('/attachments/' . (int) $file['id'])) ?>"
                                       target="_blank" rel="noopener">
                                        <?= Ui::e($file['original_name']) ?>
                                    </a>
                                    <span class="file-item__size"><?= Ui::bytes((int) $file['size_bytes']) ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <p class="tiny muted mt-2 mb-0" style="padding:0 .4rem">
                            Documents are stored outside the web root and served only to signed-in staff.
                        </p>
                    <?php endif; ?>
                </div>
            </section>

            <!-- Audit -->
            <?php if ($auditTrail !== []): ?>
                <section class="card">
                    <div class="card__head">
                        <h2>Activity log</h2>
                        <a class="btn btn--ghost btn--sm" href="<?= Ui::e(Url::to('/admin/audit', ['search' => $appointment['reference']])) ?>">
                            <span>All entries</span><?= Ui::icon('arrow-right') ?>
                        </a>
                    </div>

                    <div class="card__body">
                        <div class="stack stack--tight">
                            <?php foreach ($auditTrail as $entry): ?>
                                <div class="small">
                                    <div><?= Ui::e($entry['description']) ?></div>
                                    <div class="tiny muted">
                                        <?= Ui::e($entry['user_name']) ?>
                                        <span class="dot-sep">·</span>
                                        <?= Ui::e(Dates::relative((string) $entry['created_at'])) ?>
                                        <?php if (!empty($entry['ip_address'])): ?>
                                            <span class="dot-sep">·</span><?= Ui::e($entry['ip_address']) ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </section>
            <?php endif; ?>
        </div>
    </div>
</div>
