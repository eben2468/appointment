<?php
/** @var array $appointment */

use App\Core\Dates;
use App\Core\Settings;
use App\Core\Str;
use App\Support\Ui;

$id       = (int) $appointment['id'];
$hasEmail = !empty($appointment['visitor_email']);
$hasPhone = !empty($appointment['visitor_phone']);
$smsOn    = Settings::bool('sms_enabled', false);
?>
<div class="modal__head">
    <div class="modal__head-text">
        <div class="modal__title">Send a message to the visitor</div>
        <div class="modal__sub">
            <?= Ui::e($appointment['visitor_name'] ?? 'Visitor') ?>
            <?php if ($hasEmail): ?>
                <span class="dot-sep">·</span><?= Ui::e($appointment['visitor_email']) ?>
            <?php endif; ?>
        </div>
    </div>
    <button type="button" class="modal__close" data-modal-close aria-label="Close"><?= Ui::icon('close') ?></button>
</div>

<form id="message-form">
    <div class="modal__body">
        <?php if (!$hasEmail && !$hasPhone): ?>
            <?= Ui::notice(
                'There is no email address or telephone number on this visitor\'s record, so no message can be sent. '
                . 'Add contact details to the visitor record first.',
                'danger',
                'No contact details'
            ) ?>
        <?php else: ?>
            <div class="field">
                <label class="field__label" for="ms-channel">Send by</label>
                <select class="select" id="ms-channel" name="channel">
                    <option value="email" <?= $hasEmail ? '' : 'disabled' ?>>
                        Email<?= $hasEmail ? ' — ' . Ui::e($appointment['visitor_email']) : ' (no address on file)' ?>
                    </option>
                    <option value="sms" <?= $hasPhone && $smsOn ? '' : 'disabled' ?>>
                        SMS<?= $hasPhone ? ' — ' . Ui::e($appointment['visitor_phone']) : ' (no number on file)' ?>
                        <?= $smsOn ? '' : ' (SMS is switched off in Settings)' ?>
                    </option>
                    <option value="both" <?= $hasEmail && $hasPhone && $smsOn ? '' : 'disabled' ?>>Both</option>
                </select>
            </div>

            <div class="field">
                <label class="field__label" for="ms-subject">Subject <span class="req">*</span></label>
                <input class="input" type="text" id="ms-subject" name="subject" required maxlength="180"
                       value="<?= Ui::e('Your appointment with the Vice-Chancellor — ' . $appointment['reference']) ?>">
            </div>

            <div class="field">
                <label class="field__label" for="ms-body">Message <span class="req">*</span></label>
                <p class="field__hint">
                    Written in your name. The appointment reference, date and time are added automatically,
                    along with a link to the visitor's tracking page.
                </p>
                <textarea class="textarea" id="ms-body" name="body" rows="7" required maxlength="4000"
                          data-counter autofocus></textarea>
            </div>

            <p class="eyebrow mb-1">Quick wording</p>
            <div class="row" style="gap:.35rem">
                <button type="button" class="btn btn--ghost btn--sm" data-template="parking">Parking and entrance</button>
                <button type="button" class="btn btn--ghost btn--sm" data-template="documents">Bring documents</button>
                <button type="button" class="btn btn--ghost btn--sm" data-template="delay">Possible delay</button>
                <button type="button" class="btn btn--ghost btn--sm" data-template="confirm">Please confirm attendance</button>
            </div>

            <div class="mt-3">
                <?= Ui::notice(
                    'A copy of this message is filed against the appointment and recorded in the activity log.',
                    'info'
                ) ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="modal__foot">
        <button type="button" class="btn btn--ghost" data-modal-close>Cancel</button>
        <button type="submit" class="btn btn--primary" data-submit <?= (!$hasEmail && !$hasPhone) ? 'disabled' : '' ?>>
            <?= Ui::icon('send') ?><span>Send the message</span>
        </button>
    </div>
</form>

<script>
(function () {
    var form = document.getElementById('message-form');
    if (!form) return;

    var wording = {
        parking: 'Please use the main gate and tell the security officer you have an appointment with the '
            + 'Vice-Chancellor. Visitor parking is available beside the Administration Block, and reception is on the ground floor.',
        documents: 'Kindly bring photo identification and two hard copies of the documents you wish the '
            + 'Vice-Chancellor to consider.',
        delay: 'The Vice-Chancellor has a Council commitment immediately before your appointment, so there may be '
            + 'a short delay. We will keep you informed on the day and appreciate your patience.',
        confirm: 'Kindly confirm by return that you are still able to attend, so that the time can be released to '
            + 'someone else if your plans have changed.'
    };

    form.querySelectorAll('[data-template]').forEach(function (button) {
        button.addEventListener('click', function () {
            var body = form.querySelector('[name="body"]');
            body.value = (body.value ? body.value.trim() + '\n\n' : '') + wording[button.dataset.template];
            body.dispatchEvent(new Event('input', { bubbles: true }));
            body.focus();
        });
    });

    form.addEventListener('submit', async function (event) {
        event.preventDefault();

        var subject = form.querySelector('[name="subject"]');
        var body = form.querySelector('[name="body"]');

        if (body.value.trim().length < 10) {
            body.classList.add('is-invalid');
            body.focus();
            window.EAMS.Toast.error('Please write the message before sending.');
            return;
        }

        var button = form.querySelector('[data-submit]');
        button.classList.add('is-loading');
        button.disabled = true;

        try {
            var payload = await window.EAMS.request('/api/appointments/<?= $id ?>/message', {
                method: 'POST',
                json: {
                    subject: subject.value,
                    body: body.value.trim(),
                    channel: form.querySelector('[name="channel"]').value
                }
            });

            window.EAMS.Toast.success(payload.message, 'Sent');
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
