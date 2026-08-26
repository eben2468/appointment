<?php
/**
 * Approve dialog. The Secretary can confirm as requested, or adjust the time,
 * room and format while approving.
 *
 * @var array $appointment
 * @var array $rooms
 * @var array $slotCheck
 */

use App\Core\Dates;
use App\Support\Ui;

$id = (int) $appointment['id'];
?>
<div class="modal__head">
    <div class="modal__head-text">
        <div class="modal__title">Approve this appointment</div>
        <div class="modal__sub">
            <?= Ui::e($appointment['visitor_name'] ?? $appointment['title']) ?>
            <span class="dot-sep">·</span>
            <span class="reference"><?= Ui::e($appointment['reference']) ?></span>
        </div>
    </div>
    <button type="button" class="modal__close" data-modal-close aria-label="Close"><?= Ui::icon('close') ?></button>
</div>

<form id="approve-form" data-approve-form>
    <div class="modal__body">
        <?php if (!$slotCheck['ok']): ?>
            <?= Ui::notice(
                $slotCheck['reason'] . ' You can still approve, but please choose a different time below.',
                'warn',
                'The requested time is no longer free'
            ) ?>
        <?php else: ?>
            <?= Ui::notice(
                'The requested time is free. Approving will confirm it and email the visitor with a QR code for reception.',
                'ok',
                'Ready to approve'
            ) ?>
        <?php endif; ?>

        <div class="fieldset mt-3" style="padding:.9rem">
            <div class="facts">
                <div class="fact">
                    <span class="fact__label">Requested</span>
                    <span class="fact__value"><?= Ui::e(Dates::shortDate((string) $appointment['appointment_date'])) ?></span>
                </div>
                <div class="fact">
                    <span class="fact__label">At</span>
                    <span class="fact__value"><?= Ui::e(Dates::humanTime((string) $appointment['start_time'])) ?></span>
                </div>
                <div class="fact">
                    <span class="fact__label">For</span>
                    <span class="fact__value"><?= Ui::duration((int) $appointment['duration_minutes']) ?></span>
                </div>
                <div class="fact">
                    <span class="fact__label">Purpose</span>
                    <span class="fact__value" style="font-weight:500"><?= Ui::e(\App\Core\Str::limit((string) $appointment['purpose'], 44)) ?></span>
                </div>
            </div>
        </div>

        <div class="field-row field-row--3 mt-3">
            <div class="field">
                <label class="field__label" for="ap-date">Date</label>
                <input class="input" type="date" id="ap-date" name="appointment_date"
                       value="<?= Ui::e($appointment['appointment_date']) ?>" required>
            </div>

            <div class="field">
                <label class="field__label" for="ap-time">Start time</label>
                <input class="input" type="time" id="ap-time" name="start_time"
                       value="<?= Ui::e(substr((string) $appointment['start_time'], 0, 5)) ?>" required>
            </div>

            <div class="field">
                <label class="field__label" for="ap-duration">Duration</label>
                <select class="select" id="ap-duration" name="duration_minutes">
                    <?php foreach ([15, 30, 45, 60, 90, 120, 180] as $minutes): ?>
                        <option value="<?= $minutes ?>" <?= (int) $appointment['duration_minutes'] === $minutes ? 'selected' : '' ?>>
                            <?= Ui::e(Dates::humanDuration($minutes)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="field">
            <label class="field__label" for="ap-room">Meeting room</label>
            <p class="field__hint">Rooms already taken at this time are marked. This list refreshes when you change the time.</p>
            <select class="select" id="ap-room" name="room_id" data-room-select>
                <option value="">Decide later</option>
                <?php foreach ($rooms as $room): ?>
                    <option value="<?= (int) $room['id'] ?>"
                            <?= (int) ($appointment['room_id'] ?? 0) === (int) $room['id'] ? 'selected' : '' ?>
                            <?= $room['free'] ? '' : 'disabled' ?>>
                        <?= Ui::e($room['name']) ?>
                        (<?= (int) $room['capacity'] ?> seats)<?= $room['free'] ? '' : ' — occupied' ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <?php if ((string) $appointment['meeting_mode'] === 'virtual'): ?>
            <div class="field">
                <label class="field__label" for="ap-link">Meeting link</label>
                <p class="field__hint">The visitor asked for an online meeting. This link is included in the confirmation email.</p>
                <input class="input" type="url" id="ap-link" name="virtual_link"
                       value="<?= Ui::e($appointment['virtual_link'] ?? '') ?>"
                       placeholder="https://meet.vvu.edu.gh/…">
            </div>
        <?php endif; ?>

        <div class="field">
            <label class="field__label" for="ap-message">
                Message to the visitor <span class="optional">optional</span>
            </label>
            <p class="field__hint">
                Added to the confirmation email. Use it for practical instructions — parking, which entrance,
                what to bring.
            </p>
            <textarea class="textarea" id="ap-message" name="message" rows="3" maxlength="800" data-counter
                      placeholder="Please report to the reception desk in the Administration Block."></textarea>
        </div>
    </div>

    <div class="modal__foot">
        <button type="button" class="btn btn--ghost" data-modal-close>Cancel</button>
        <button type="submit" class="btn btn--success" data-approve-submit>
            <?= Ui::icon('check-circle') ?><span>Approve and notify the visitor</span>
        </button>
    </div>
</form>

<script>
(function () {
    var form = document.getElementById('approve-form');
    if (!form) return;

    var dateField = form.querySelector('[name="appointment_date"]');
    var timeField = form.querySelector('[name="start_time"]');
    var durationField = form.querySelector('[name="duration_minutes"]');
    var roomSelect = form.querySelector('[data-room-select]');

    // Keep the room list honest as the time changes.
    async function refreshRooms() {
        if (!roomSelect || !dateField.value || !timeField.value) return;

        var current = roomSelect.value;

        try {
            var payload = await window.EAMS.request('/api/availability/rooms?date=' + dateField.value
                + '&start=' + timeField.value
                + '&duration=' + durationField.value
                + '&exclude=<?= $id ?>');

            roomSelect.innerHTML = '<option value="">Decide later</option>';

            payload.rooms.forEach(function (room) {
                var option = document.createElement('option');
                option.value = room.id;
                option.textContent = room.name + ' (' + room.capacity + ' seats)'
                    + (room.free ? '' : ' — ' + (room.note || 'occupied'));
                option.disabled = !room.free;
                if (String(room.id) === current && room.free) option.selected = true;
                roomSelect.appendChild(option);
            });
        } catch (error) {
            // Leave the existing list in place if the lookup fails.
        }
    }

    [dateField, timeField, durationField].forEach(function (field) {
        if (field) field.addEventListener('change', refreshRooms);
    });

    form.addEventListener('submit', async function (event) {
        event.preventDefault();

        var button = form.querySelector('[data-approve-submit]');
        button.classList.add('is-loading');
        button.disabled = true;

        var body = {
            appointment_date: dateField.value,
            start_time: timeField.value,
            duration_minutes: durationField.value,
            room_id: roomSelect ? roomSelect.value : '',
            message: (form.querySelector('[name="message"]') || {}).value || ''
        };

        var link = form.querySelector('[name="virtual_link"]');
        if (link) body.virtual_link = link.value;

        try {
            var payload = await window.EAMS.request('/api/appointments/<?= $id ?>/approve', {
                method: 'POST', json: body
            });

            window.EAMS.Toast.success(payload.message, 'Approved');
            window.EAMS.Modal.close();
            window.setTimeout(function () { window.location.reload(); }, 700);
        } catch (error) {
            window.EAMS.Toast.error(error.message);
            button.classList.remove('is-loading');
            button.disabled = false;
        }
    });
})();
</script>
