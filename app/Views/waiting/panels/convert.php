<?php
/**
 * @var array $entry
 * @var array $suggestions
 * @var array $rooms
 */

use App\Core\Csrf;
use App\Core\Dates;
use App\Core\Url;
use App\Support\Ui;

$id = (int) $entry['id'];
?>
<div class="modal__head">
    <div class="modal__head-text">
        <div class="modal__title">Give this person an appointment</div>
        <div class="modal__sub">
            <?= Ui::e($entry['full_name']) ?>
            <?php if (!empty($entry['organization'])): ?>
                <span class="dot-sep">·</span><?= Ui::e($entry['organization']) ?>
            <?php endif; ?>
        </div>
    </div>
    <button type="button" class="modal__close" data-modal-close aria-label="Close"><?= Ui::icon('close') ?></button>
</div>

<form method="post" action="<?= Ui::e(Url::to('/waiting-list/' . $id . '/convert')) ?>" data-ajax="redirect">
    <?= Csrf::field() ?>

    <div class="modal__body">
        <div class="fieldset" style="padding:.9rem;margin-bottom:1rem">
            <div class="facts">
                <div class="fact">
                    <span class="fact__label">They asked for</span>
                    <span class="fact__value"><?= Ui::e(Dates::shortDate((string) $entry['preferred_date'])) ?></span>
                </div>
                <div class="fact">
                    <span class="fact__label">Their window</span>
                    <span class="fact__value">
                        <?php if ($entry['earliest_time'] !== null || $entry['latest_time'] !== null): ?>
                            <?= Ui::e($entry['earliest_time'] !== null ? Dates::humanTime((string) $entry['earliest_time']) : 'any') ?>
                            – <?= Ui::e($entry['latest_time'] !== null ? Dates::humanTime((string) $entry['latest_time']) : 'any') ?>
                        <?php else: ?>Any time<?php endif; ?>
                    </span>
                </div>
                <div class="fact">
                    <span class="fact__label">Needs</span>
                    <span class="fact__value"><?= Ui::duration((int) $entry['duration_minutes']) ?></span>
                </div>
            </div>

            <?php if (!empty($entry['purpose'])): ?>
                <p class="small subtle mt-2 mb-0"><strong>Purpose:</strong> <?= Ui::e($entry['purpose']) ?></p>
            <?php endif; ?>
        </div>

        <?php if ($suggestions !== []): ?>
            <p class="eyebrow mb-2">Free times from their preferred date onwards</p>
            <div class="row mb-3" style="gap:.4rem">
                <?php foreach ($suggestions as $slot): ?>
                    <button type="button" class="btn btn--secondary btn--sm" data-suggest
                            data-date="<?= Ui::e($slot['date']) ?>"
                            data-time="<?= Ui::e(substr($slot['start'], 0, 5)) ?>">
                        <?= Ui::e($slot['label']) ?>
                    </button>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <?= Ui::notice(
                'Nothing is free in the next six weeks for a meeting of this length. You can still set a time by '
                . 'hand, or leave them on the list.',
                'warn',
                'No free slots found'
            ) ?>
        <?php endif; ?>

        <div class="field-row field-row--3">
            <div class="field">
                <label class="field__label" for="wc-date">Date <span class="req">*</span></label>
                <input class="input" type="date" id="wc-date" name="appointment_date" required
                       value="<?= Ui::e($suggestions[0]['date'] ?? $entry['preferred_date']) ?>">
            </div>

            <div class="field">
                <label class="field__label" for="wc-time">Time <span class="req">*</span></label>
                <input class="input" type="time" id="wc-time" name="start_time" required
                       value="<?= Ui::e(substr((string) ($suggestions[0]['start'] ?? '09:00'), 0, 5)) ?>">
            </div>

            <?= Ui::field('duration_minutes', 'Duration', 'select', [
                'value'   => (string) $entry['duration_minutes'],
                'options' => [15 => '15 min', 30 => '30 min', 45 => '45 min', 60 => '1 hour', 90 => '1½ hours', 120 => '2 hours'],
            ]) ?>
        </div>

        <?= Ui::field('room_id', 'Meeting room', 'select', [
            'options' => ['' => 'Decide later'] + array_reduce(
                $rooms,
                static function (array $carry, array $room): array {
                    $carry[$room['id']] = $room['name'] . ' (' . $room['capacity'] . ' seats)';

                    return $carry;
                },
                []
            ),
        ]) ?>

        <?= Ui::notice(
            'The appointment is created as confirmed and the visitor receives the usual confirmation email with a '
            . 'QR code. Their waiting-list entry is marked as satisfied.',
            'info'
        ) ?>
    </div>

    <div class="modal__foot">
        <button type="button" class="btn btn--ghost" data-modal-close>Cancel</button>
        <button type="submit" class="btn btn--primary">
            <?= Ui::icon('calendar-check') ?><span>Create and confirm</span>
        </button>
    </div>
</form>

<script>
(function () {
    document.querySelectorAll('[data-suggest]').forEach(function (button) {
        button.addEventListener('click', function () {
            document.getElementById('wc-date').value = button.dataset.date;
            document.getElementById('wc-time').value = button.dataset.time;
            document.querySelectorAll('[data-suggest]').forEach(function (b) { b.classList.remove('btn--primary'); });
            button.classList.add('btn--primary');
        });
    });
})();
</script>
