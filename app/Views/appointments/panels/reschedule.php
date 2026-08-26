<?php
/**
 * Reschedule dialog: pick from suggested free slots, or set a time by hand.
 *
 * @var array $appointment
 * @var array $rooms
 * @var array $suggestions
 */

use App\Core\Dates;
use App\Support\Ui;

$id = (int) $appointment['id'];
?>
<div class="modal__head">
    <div class="modal__head-text">
        <div class="modal__title">Reschedule this appointment</div>
        <div class="modal__sub">
            Currently <?= Ui::e(Dates::humanDate((string) $appointment['appointment_date'])) ?>
            at <?= Ui::e(Dates::humanTime((string) $appointment['start_time'])) ?>
            <span class="dot-sep">·</span>
            <span class="reference"><?= Ui::e($appointment['reference']) ?></span>
        </div>
    </div>
    <button type="button" class="modal__close" data-modal-close aria-label="Close"><?= Ui::icon('close') ?></button>
</div>

<form id="reschedule-form">
    <div class="modal__body">
        <?php if ($suggestions !== []): ?>
            <p class="eyebrow mb-2">Next available times</p>
            <div class="row" style="gap:.4rem">
                <?php foreach ($suggestions as $slot): ?>
                    <button type="button" class="btn btn--secondary btn--sm" data-suggest
                            data-date="<?= Ui::e($slot['date']) ?>"
                            data-time="<?= Ui::e(substr($slot['start'], 0, 5)) ?>">
                        <?= Ui::e($slot['label']) ?>
                    </button>
                <?php endforeach; ?>
            </div>
            <div class="divider"></div>
        <?php endif; ?>

        <div class="field-row field-row--3">
            <div class="field">
                <label class="field__label" for="rs-date">New date <span class="req">*</span></label>
                <input class="input" type="date" id="rs-date" name="appointment_date"
                       value="<?= Ui::e($appointment['appointment_date']) ?>" required>
            </div>

            <div class="field">
                <label class="field__label" for="rs-time">New start time <span class="req">*</span></label>
                <input class="input" type="time" id="rs-time" name="start_time"
                       value="<?= Ui::e(substr((string) $appointment['start_time'], 0, 5)) ?>" required>
            </div>

            <div class="field">
                <label class="field__label" for="rs-duration">Duration</label>
                <select class="select" id="rs-duration" name="duration_minutes">
                    <?php foreach ([15, 30, 45, 60, 90, 120, 180] as $minutes): ?>
                        <option value="<?= $minutes ?>" <?= (int) $appointment['duration_minutes'] === $minutes ? 'selected' : '' ?>>
                            <?= Ui::e(Dates::humanDuration($minutes)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div id="rs-availability" class="mb-3"></div>

        <div class="field">
            <label class="field__label" for="rs-room">Meeting room</label>
            <select class="select" id="rs-room" name="room_id">
                <option value="">Leave unchanged</option>
                <?php foreach ($rooms as $room): ?>
                    <option value="<?= (int) $room['id'] ?>"
                            <?= (int) ($appointment['room_id'] ?? 0) === (int) $room['id'] ? 'selected' : '' ?>>
                        <?= Ui::e($room['name']) ?> (<?= (int) $room['capacity'] ?> seats)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="field">
            <label class="field__label" for="rs-reason">Reason for the change <span class="req">*</span></label>
            <p class="field__hint">
                Recorded in the activity log and included in the email to the visitor, so please word it for them.
            </p>
            <textarea class="textarea" id="rs-reason" name="reason" rows="2" required maxlength="400" data-counter
                      placeholder="The Vice-Chancellor has been called to an urgent Council matter."></textarea>
        </div>

        <div class="field">
            <label class="field__label" for="rs-message">
                Additional message <span class="optional">optional</span>
            </label>
            <textarea class="textarea" id="rs-message" name="message" rows="2" maxlength="600" data-counter
                      placeholder="We are sorry for the short notice and hope the new time is convenient."></textarea>
        </div>

        <label class="check">
            <input type="checkbox" name="silent" value="1">
            <span class="check__text">
                <span class="check__title">Do not email the visitor</span>
                <span class="check__hint">
                    Only for corrections you have already agreed with them by telephone. The change is still recorded.
                </span>
            </span>
        </label>
    </div>

    <div class="modal__foot">
        <button type="button" class="btn btn--ghost" data-modal-close>Cancel</button>
        <button type="submit" class="btn btn--primary" data-submit>
            <?= Ui::icon('calendar-clock') ?><span>Move the appointment</span>
        </button>
    </div>
</form>

<script>
(function () {
    var form = document.getElementById('reschedule-form');
    if (!form) return;

    var dateField = form.querySelector('[name="appointment_date"]');
    var timeField = form.querySelector('[name="start_time"]');
    var durationField = form.querySelector('[name="duration_minutes"]');
    var notice = document.getElementById('rs-availability');
    var checkTimer = null;

    form.querySelectorAll('[data-suggest]').forEach(function (button) {
        button.addEventListener('click', function () {
            dateField.value = button.dataset.date;
            timeField.value = button.dataset.time;
            form.querySelectorAll('[data-suggest]').forEach(function (b) { b.classList.remove('btn--primary'); });
            button.classList.add('btn--primary');
            checkSlot();
        });
    });

    // Tell the Secretary immediately whether the new time is actually free.
    async function checkSlot() {
        if (!dateField.value || !timeField.value) return;

        notice.innerHTML = '<div class="skeleton" style="height:2.6rem"></div>';

        try {
            var payload = await window.EAMS.request('/api/availability/slots?date=' + dateField.value
                + '&duration=' + durationField.value + '&exclude=<?= $id ?>');

            var wanted = timeField.value.length === 5 ? timeField.value + ':00' : timeField.value;
            var match = (payload.slots || []).find(function (slot) { return slot.start === wanted; });

            if (match && match.available) {
                notice.innerHTML = '<div class="notice notice--ok">' + window.EAMS.icon('check-circle')
                    + '<div>That time is free on ' + window.EAMS.escapeHtml(payload.date_label) + '.</div></div>';
            } else if (match) {
                notice.innerHTML = '<div class="notice notice--warn">' + window.EAMS.icon('alert-triangle')
                    + '<div><div class="notice__title">That time is not free</div><p>'
                    + window.EAMS.escapeHtml(match.reason) + '</p></div></div>';
            } else {
                notice.innerHTML = '<div class="notice notice--info">' + window.EAMS.icon('info')
                    + '<div>That time is outside the usual slot pattern. You may still set it — the office can '
                    + 'book outside office hours when it needs to.</div></div>';
            }
        } catch (error) {
            notice.innerHTML = '';
        }
    }

    [dateField, timeField, durationField].forEach(function (field) {
        field.addEventListener('change', function () {
            window.clearTimeout(checkTimer);
            checkTimer = window.setTimeout(checkSlot, 200);
        });
    });

    form.addEventListener('submit', async function (event) {
        event.preventDefault();

        var reason = form.querySelector('[name="reason"]');

        if (reason.value.trim().length < 3) {
            reason.classList.add('is-invalid');
            reason.focus();
            window.EAMS.Toast.error('Please give a reason for the change.');
            return;
        }

        var button = form.querySelector('[data-submit]');
        button.classList.add('is-loading');
        button.disabled = true;

        try {
            var payload = await window.EAMS.request('/api/appointments/<?= $id ?>/reschedule', {
                method: 'POST',
                json: {
                    appointment_date: dateField.value,
                    start_time: timeField.value,
                    duration_minutes: durationField.value,
                    room_id: form.querySelector('[name="room_id"]').value,
                    reason: reason.value.trim(),
                    message: form.querySelector('[name="message"]').value,
                    silent: form.querySelector('[name="silent"]').checked ? 1 : 0
                }
            });

            window.EAMS.Toast.success(payload.message, 'Rescheduled');
            window.EAMS.Modal.close();
            window.setTimeout(function () { window.location.reload(); }, 700);
        } catch (error) {
            window.EAMS.Toast.error(error.message);
            button.classList.remove('is-loading');
            button.disabled = false;
        }
    });

    checkSlot();
})();
</script>
