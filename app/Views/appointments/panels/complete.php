<?php
/**
 * Record the outcome of a meeting.
 *
 * @var array $appointment
 */

use App\Core\Dates;
use App\Support\Ui;

$id = (int) $appointment['id'];

$outcomes = [
    'completed'          => ['check-circle', 'Completed', 'The meeting took place and nothing further is needed.'],
    'follow_up_required' => ['clipboard-check', 'Follow-up required', 'Something must be done afterwards.'],
    'resolved'           => ['check', 'Matter resolved', 'The issue the visitor raised was settled at the meeting.'],
    'referred'           => ['arrow-up-right', 'Referred elsewhere', 'Passed to another office to handle.'],
    'other'              => ['more', 'Other', 'Explain in the notes below.'],
];
?>
<div class="modal__head">
    <div class="modal__head-text">
        <div class="modal__title">Record the outcome</div>
        <div class="modal__sub">
            <?= Ui::e($appointment['visitor_name'] ?? $appointment['title']) ?>
            <span class="dot-sep">·</span>
            <?= Ui::e(Dates::humanDate((string) $appointment['appointment_date'])) ?>
        </div>
    </div>
    <button type="button" class="modal__close" data-modal-close aria-label="Close"><?= Ui::icon('close') ?></button>
</div>

<form id="complete-form">
    <div class="modal__body">
        <p class="small subtle">
            Marking this completed closes the appointment and stops any further reminders. The outcome and the
            notes appear in the executive brief next time this visitor is seen.
        </p>

        <fieldset class="fieldset mt-3">
            <legend>Outcome</legend>

            <div class="stack stack--tight">
                <?php foreach ($outcomes as $value => [$iconName, $label, $hint]): ?>
                    <label class="choice<?= $value === 'completed' ? ' is-selected' : '' ?>">
                        <input type="radio" name="outcome" value="<?= Ui::e($value) ?>"
                               <?= $value === 'completed' ? 'checked' : '' ?>>
                        <span class="choice__icon"><?= Ui::icon($iconName) ?></span>
                        <span>
                            <span class="choice__title"><?= Ui::e($label) ?></span>
                            <span class="choice__hint"><?= Ui::e($hint) ?></span>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>
        </fieldset>

        <div class="field">
            <label class="field__label" for="cp-note">
                Meeting notes <span class="optional">recommended</span>
            </label>
            <p class="field__hint">
                What was discussed, what was agreed, who else attended. Held internally — never shown to the visitor.
            </p>
            <textarea class="textarea" id="cp-note" name="note" rows="5" maxlength="4000" data-counter
                      placeholder="The Vice-Chancellor agreed in principle to the staff exchange. The Registrar will circulate a revised draft by the end of the month."></textarea>
        </div>

        <div class="hidden" data-followup-block>
            <div class="divider"></div>
            <?= Ui::notice(
                'You have marked this as needing a follow-up. After saving, use "Add a follow-up" on the '
                . 'appointment to record the task, who owns it and when it is due.',
                'gold',
                'Remember the follow-up'
            ) ?>
        </div>
    </div>

    <div class="modal__foot">
        <button type="button" class="btn btn--ghost" data-modal-close>Cancel</button>
        <button type="submit" class="btn btn--primary" data-submit>
            <?= Ui::icon('check-circle') ?><span>Mark completed</span>
        </button>
    </div>
</form>

<script>
(function () {
    var form = document.getElementById('complete-form');
    if (!form) return;

    var block = form.querySelector('[data-followup-block]');

    form.querySelectorAll('[name="outcome"]').forEach(function (radio) {
        radio.addEventListener('change', function () {
            block.classList.toggle('hidden', radio.value !== 'follow_up_required');
        });
    });

    form.addEventListener('submit', async function (event) {
        event.preventDefault();

        var button = form.querySelector('[data-submit]');
        button.classList.add('is-loading');
        button.disabled = true;

        var outcome = form.querySelector('[name="outcome"]:checked');

        try {
            var payload = await window.EAMS.request('/api/appointments/<?= $id ?>/complete', {
                method: 'POST',
                json: {
                    outcome: outcome ? outcome.value : 'completed',
                    note: form.querySelector('[name="note"]').value
                }
            });

            window.EAMS.Toast.success(payload.message, 'Recorded');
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
