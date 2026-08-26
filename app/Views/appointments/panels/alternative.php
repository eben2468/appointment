<?php
/**
 * Offer the requester a different time when the one they asked for cannot be met.
 *
 * @var array $appointment
 * @var array $suggestions
 */

use App\Core\Dates;
use App\Support\Ui;

$id = (int) $appointment['id'];
?>
<div class="modal__head">
    <div class="modal__head-text">
        <div class="modal__title">Suggest an alternative time</div>
        <div class="modal__sub">
            They asked for <?= Ui::e(Dates::humanDate((string) $appointment['appointment_date'])) ?>
            at <?= Ui::e(Dates::humanTime((string) $appointment['start_time'])) ?>
        </div>
    </div>
    <button type="button" class="modal__close" data-modal-close aria-label="Close"><?= Ui::icon('close') ?></button>
</div>

<form id="alternative-form">
    <div class="modal__body">
        <?= Ui::notice(
            'The appointment moves to the time you set and the visitor is emailed. It counts as scheduled, so the '
            . 'slot is held for them — but they can still tell you it does not suit.',
            'info',
            'What this does'
        ) ?>

        <?php if (!empty($appointment['alternative_date'])): ?>
            <div class="mt-3">
                <?= Ui::notice(
                    'The visitor offered <strong>' . Ui::e(Dates::humanDate((string) $appointment['alternative_date']))
                    . (!empty($appointment['alternative_time'])
                        ? ' at ' . Ui::e(Dates::humanTime((string) $appointment['alternative_time'])) : '')
                    . '</strong> as their own second choice.',
                    'gold',
                    'Their alternative',
                    true
                ) ?>
            </div>
        <?php endif; ?>

        <?php if ($suggestions !== []): ?>
            <p class="eyebrow mb-2 mt-3">Free times the office can offer</p>
            <div class="row" style="gap:.4rem">
                <?php foreach ($suggestions as $slot): ?>
                    <button type="button" class="btn btn--secondary btn--sm" data-suggest
                            data-date="<?= Ui::e($slot['date']) ?>"
                            data-time="<?= Ui::e(substr($slot['start'], 0, 5)) ?>">
                        <?= Ui::e($slot['label']) ?>
                    </button>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="field-row field-row--3 mt-3">
            <div class="field">
                <label class="field__label" for="alt-date">Proposed date <span class="req">*</span></label>
                <input class="input" type="date" id="alt-date" name="appointment_date" required
                       value="<?= Ui::e(!empty($appointment['alternative_date'])
                           ? $appointment['alternative_date']
                           : ($suggestions[0]['date'] ?? $appointment['appointment_date'])) ?>">
            </div>

            <div class="field">
                <label class="field__label" for="alt-time">Proposed time <span class="req">*</span></label>
                <input class="input" type="time" id="alt-time" name="start_time" required
                       value="<?= Ui::e(!empty($appointment['alternative_time'])
                           ? substr((string) $appointment['alternative_time'], 0, 5)
                           : substr((string) ($suggestions[0]['start'] ?? $appointment['start_time']), 0, 5)) ?>">
            </div>

            <div class="field">
                <label class="field__label" for="alt-duration">Duration</label>
                <select class="select" id="alt-duration" name="duration_minutes">
                    <?php foreach ([15, 30, 45, 60, 90, 120] as $minutes): ?>
                        <option value="<?= $minutes ?>" <?= (int) $appointment['duration_minutes'] === $minutes ? 'selected' : '' ?>>
                            <?= Ui::e(Dates::humanDuration($minutes)) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="field">
            <label class="field__label" for="alt-message">Explanation for the visitor <span class="req">*</span></label>
            <p class="field__hint">Included in the email. A brief, courteous reason works best.</p>
            <textarea class="textarea" id="alt-message" name="message" rows="3" required maxlength="700" data-counter
                      >The Vice-Chancellor already has a commitment at the time you requested. We can offer the time below instead.</textarea>
        </div>
    </div>

    <div class="modal__foot">
        <button type="button" class="btn btn--ghost" data-modal-close>Cancel</button>
        <button type="submit" class="btn btn--primary" data-submit>
            <?= Ui::icon('send') ?><span>Offer this time</span>
        </button>
    </div>
</form>

<script>
(function () {
    var form = document.getElementById('alternative-form');
    if (!form) return;

    form.querySelectorAll('[data-suggest]').forEach(function (button) {
        button.addEventListener('click', function () {
            form.querySelector('[name="appointment_date"]').value = button.dataset.date;
            form.querySelector('[name="start_time"]').value = button.dataset.time;
            form.querySelectorAll('[data-suggest]').forEach(function (b) { b.classList.remove('btn--primary'); });
            button.classList.add('btn--primary');
        });
    });

    form.addEventListener('submit', async function (event) {
        event.preventDefault();

        var button = form.querySelector('[data-submit]');
        button.classList.add('is-loading');
        button.disabled = true;

        try {
            var payload = await window.EAMS.request('/api/appointments/<?= $id ?>/suggest-alternative', {
                method: 'POST',
                json: {
                    appointment_date: form.querySelector('[name="appointment_date"]').value,
                    start_time: form.querySelector('[name="start_time"]').value,
                    duration_minutes: form.querySelector('[name="duration_minutes"]').value,
                    message: form.querySelector('[name="message"]').value
                }
            });

            window.EAMS.Toast.success(payload.message, 'Offered');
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
