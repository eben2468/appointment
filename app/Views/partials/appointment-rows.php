<?php
/**
 * The appointment table body, shared by the register and the requests queue.
 *
 * @var array $rows
 * @var bool  $showActions
 * @var bool  $showRequested  show what the visitor originally asked for
 */

use App\Core\Auth;
use App\Core\Dates;
use App\Core\Url;
use App\Support\Ui;

$showActions  = $showActions ?? true;
$showRequested = $showRequested ?? false;
?>
<?php foreach ($rows as $row): ?>
    <?php
    $id      = (int) $row['id'];
    $private = (int) $row['is_private'] === 1;
    $hidden  = !empty($row['is_redacted']);

    $rowClass = '';
    if ($private) {
        $rowClass = 'is-private';
    } elseif ((string) $row['priority'] === 'urgent') {
        $rowClass = 'is-urgent';
    } elseif ((string) $row['priority'] === 'high') {
        $rowClass = 'is-flagged';
    }
    ?>
    <tr class="<?= Ui::e($rowClass) ?>" data-href="<?= Ui::e(Url::to('/appointments/' . $id)) ?>">
        <td class="is-stacked" data-label="Visitor">
            <div class="row gap-1" style="flex-wrap:nowrap">
                <?php if ($hidden): ?>
                    <?= Ui::avatar(null, 'sm') ?>
                    <span class="person__text">
                        <span class="person__name"><?= Ui::icon('lock') ?> Private appointment</span>
                        <span class="person__meta">Details restricted</span>
                    </span>
                <?php else: ?>
                    <?= Ui::person(
                        $row['visitor_name'] ?? $row['title'],
                        $row['visitor_organization'] ?? ($row['purpose'] ?? null),
                        'sm',
                        (int) ($row['visitor_is_vip'] ?? 0) === 1
                    ) ?>
                <?php endif; ?>
            </div>

            <div class="row gap-1 mt-1">
                <span class="reference"><?= Ui::e($row['reference']) ?></span>
                <?= Ui::priorityBadge((string) $row['priority']) ?>
                <?php if ($private): ?><?= Ui::privateBadge(false) ?><?php endif; ?>
                <?php if ((int) $row['reschedule_count'] > 0): ?>
                    <span class="badge badge--teal" title="Rescheduled <?= (int) $row['reschedule_count'] ?> time(s)">
                        <?= Ui::icon('refresh') ?><?= (int) $row['reschedule_count'] ?>
                    </span>
                <?php endif; ?>
            </div>
        </td>

        <td data-label="When">
            <?= Ui::whenCell(
                (string) $row['appointment_date'],
                (string) $row['start_time'],
                (string) $row['end_time']
            ) ?>
            <?php if ($showRequested && !empty($row['preferred_date'])
                && (string) $row['preferred_date'] !== (string) $row['appointment_date']): ?>
                <span class="cell-sub" style="text-decoration:line-through">
                    asked for <?= Ui::e(Dates::shortDate((string) $row['preferred_date'])) ?>
                </span>
            <?php endif; ?>
        </td>

        <td data-label="Category">
            <?= $hidden
                ? '<span class="muted">—</span>'
                : Ui::category($row['category_name'] ?? null, $row['category_colour'] ?? null) ?>
        </td>

        <td data-label="Where">
            <?php if ($hidden): ?>
                <span class="muted">—</span>
            <?php elseif ((string) $row['meeting_mode'] !== 'physical'): ?>
                <?= Ui::modeBadge((string) $row['meeting_mode']) ?>
            <?php else: ?>
                <?= Ui::e($row['room_name'] ?? $row['location_text'] ?? '—') ?>
                <?php if ((int) $row['number_of_visitors'] > 1): ?>
                    <span class="cell-sub"><?= (int) $row['number_of_visitors'] ?> people</span>
                <?php endif; ?>
            <?php endif; ?>
        </td>

        <td data-label="Status"><?= Ui::status((string) $row['status']) ?></td>

        <?php if ($showActions): ?>
            <td class="is-actions" data-label="">
                <div class="row-actions">
                    <a class="icon-btn" href="<?= Ui::e(Url::to('/appointments/' . $id)) ?>"
                       title="Open" aria-label="Open appointment <?= Ui::e($row['reference']) ?>">
                        <?= Ui::icon('eye') ?>
                    </a>

                    <?php if (in_array((string) $row['status'], ['pending', 'info_requested'], true) && Auth::can('appointments.approve')): ?>
                        <?= Ui::iconAction('approve', '/api/appointments/' . $id . '/approve', 'Approve', 'check') ?>
                        <?= Ui::iconAction('decline', '/api/appointments/' . $id . '/decline', 'Decline', 'close') ?>
                    <?php endif; ?>

                    <?php if (in_array((string) $row['status'], ['confirmed', 'rescheduled'], true)): ?>
                        <?php if (Auth::can('appointments.checkin') && (string) $row['appointment_date'] === Dates::today()): ?>
                            <?= Ui::iconAction('check-in', '/api/appointments/' . $id . '/check-in', 'Check in', 'user-check') ?>
                        <?php endif; ?>
                        <?php if (Auth::can('appointments.reschedule')): ?>
                            <button type="button" class="icon-btn" title="Reschedule" aria-label="Reschedule"
                                    data-modal-load="/appointments/<?= $id ?>/panel/reschedule" data-modal-size="lg">
                                <?= Ui::icon('calendar-clock') ?>
                            </button>
                        <?php endif; ?>
                    <?php endif; ?>

                    <?php if ((string) $row['status'] === 'checked_in' && Auth::can('appointments.complete')): ?>
                        <button type="button" class="icon-btn" title="Mark completed" aria-label="Mark completed"
                                data-modal-load="/appointments/<?= $id ?>/panel/complete">
                            <?= Ui::icon('check-circle') ?>
                        </button>
                    <?php endif; ?>
                </div>
            </td>
        <?php endif; ?>
    </tr>
<?php endforeach; ?>
