<?php
/** @var array $appointment */

use App\Support\Ui;

$id = (int) $appointment['id'];
?>
<div class="modal__head">
    <div class="modal__head-text">
        <div class="modal__title">Add a note</div>
        <div class="modal__sub"><span class="reference"><?= Ui::e($appointment['reference']) ?></span></div>
    </div>
    <button type="button" class="modal__close" data-modal-close aria-label="Close"><?= Ui::icon('close') ?></button>
</div>

<form id="note-form">
    <div class="modal__body">
        <div class="field">
            <label class="field__label" for="nt-type">What kind of note?</label>
            <select class="select" id="nt-type" name="note_type">
                <option value="general">General — anything worth recording</option>
                <option value="briefing">Briefing — for the Vice-Chancellor to read beforehand</option>
                <option value="outcome">Outcome — what was decided at the meeting</option>
                <option value="internal">Internal — office administration only</option>
            </select>
        </div>

        <div class="field">
            <label class="field__label" for="nt-note">Note <span class="req">*</span></label>
            <textarea class="textarea" id="nt-note" name="note" rows="6" required maxlength="5000"
                      data-counter autofocus></textarea>
        </div>

        <?= Ui::notice(
            'Notes are held internally and are not visible to visitors or on the public tracking page.',
            'info'
        ) ?>
    </div>

    <div class="modal__foot">
        <button type="button" class="btn btn--ghost" data-modal-close>Cancel</button>
        <button type="submit" class="btn btn--primary" data-submit>
            <?= Ui::icon('check') ?><span>Save the note</span>
        </button>
    </div>
</form>

<script>
(function () {
    var form = document.getElementById('note-form');
    if (!form) return;

    form.addEventListener('submit', async function (event) {
        event.preventDefault();

        var note = form.querySelector('[name="note"]');

        if (note.value.trim().length < 3) {
            note.classList.add('is-invalid');
            note.focus();
            window.EAMS.Toast.error('Please write the note before saving.');
            return;
        }

        var button = form.querySelector('[data-submit]');
        button.classList.add('is-loading');
        button.disabled = true;

        try {
            var payload = await window.EAMS.request('/api/appointments/<?= $id ?>/note', {
                method: 'POST',
                json: { note: note.value.trim(), note_type: form.querySelector('[name="note_type"]').value }
            });

            window.EAMS.Toast.success(payload.message);
            window.EAMS.Modal.close();
            window.setTimeout(function () { window.location.reload(); }, 600);
        } catch (error) {
            window.EAMS.Toast.error(error.message);
            button.classList.remove('is-loading');
            button.disabled = false;
        }
    });
})();
</script>
