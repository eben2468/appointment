<?php
/**
 * @var array $appointment
 * @var array $users
 */

use App\Core\Auth;
use App\Core\Dates;
use App\Support\Ui;

$id = (int) $appointment['id'];
?>
<div class="modal__head">
    <div class="modal__head-text">
        <div class="modal__title">Add a follow-up</div>
        <div class="modal__sub">
            Arising from <?= Ui::e($appointment['title']) ?>
            <span class="dot-sep">·</span>
            <span class="reference"><?= Ui::e($appointment['reference']) ?></span>
        </div>
    </div>
    <button type="button" class="modal__close" data-modal-close aria-label="Close"><?= Ui::icon('close') ?></button>
</div>

<form id="followup-form">
    <div class="modal__body">
        <div class="field">
            <label class="field__label" for="fu-task">What needs doing? <span class="req">*</span></label>
            <p class="field__hint">Write it as an instruction, so anyone picking it up knows what to do.</p>
            <input class="input" type="text" id="fu-task" name="task" required maxlength="250" autofocus
                   placeholder="Send the revised memorandum to the Registrar">
        </div>

        <div class="field-row field-row--2">
            <div class="field">
                <label class="field__label" for="fu-assignee">Who owns it?</label>
                <select class="select" id="fu-assignee" name="assigned_to">
                    <?php foreach ($users as $user): ?>
                        <option value="<?= (int) $user['id'] ?>" <?= (int) $user['id'] === Auth::id() ? 'selected' : '' ?>>
                            <?= Ui::e($user['first_name'] . ' ' . $user['last_name']) ?>
                            — <?= Ui::e($user['role_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="field">
                <label class="field__label" for="fu-due">Due by <span class="req">*</span></label>
                <input class="input" type="date" id="fu-due" name="due_date" required
                       value="<?= Ui::e(Dates::addDays(Dates::today(), 7)) ?>">
            </div>
        </div>

        <div class="field">
            <label class="field__label" for="fu-priority">Priority</label>
            <select class="select" id="fu-priority" name="priority">
                <option value="low">Low — when there is time</option>
                <option value="normal" selected>Normal</option>
                <option value="high">High — before anything else this week</option>
                <option value="urgent">Urgent — today</option>
            </select>
        </div>

        <div class="field">
            <label class="field__label" for="fu-description">
                Detail <span class="optional">optional</span>
            </label>
            <textarea class="textarea" id="fu-description" name="description" rows="3" maxlength="3000"
                      data-counter placeholder="Background, who to copy, where the file is."></textarea>
        </div>
    </div>

    <div class="modal__foot">
        <button type="button" class="btn btn--ghost" data-modal-close>Cancel</button>
        <button type="submit" class="btn btn--primary" data-submit>
            <?= Ui::icon('clipboard-check') ?><span>Create the follow-up</span>
        </button>
    </div>
</form>

<script>
(function () {
    var form = document.getElementById('followup-form');
    if (!form) return;

    form.addEventListener('submit', async function (event) {
        event.preventDefault();

        var task = form.querySelector('[name="task"]');

        if (task.value.trim().length < 4) {
            task.classList.add('is-invalid');
            task.focus();
            window.EAMS.Toast.error('Please describe the task.');
            return;
        }

        var button = form.querySelector('[data-submit]');
        button.classList.add('is-loading');
        button.disabled = true;

        try {
            var payload = await window.EAMS.request('/api/appointments/<?= $id ?>/followup', {
                method: 'POST',
                json: {
                    task: task.value.trim(),
                    description: form.querySelector('[name="description"]').value,
                    assigned_to: form.querySelector('[name="assigned_to"]').value,
                    due_date: form.querySelector('[name="due_date"]').value,
                    priority: form.querySelector('[name="priority"]').value
                }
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
