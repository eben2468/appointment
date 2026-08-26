<?php
/**
 * Quick-create dialog, opened from a calendar cell.
 *
 * Deliberately shorter than the full form: the date and time are already known,
 * so this asks only for who, what and how long.
 *
 * @var array  $categories
 * @var array  $rooms
 * @var array  $executives
 * @var string $date
 * @var string $time
 * @var int    $maxVisitors
 */

use App\Core\Csrf;
use App\Core\Dates;
use App\Core\Url;
use App\Support\Ui;
?>
<div class="modal__head">
    <div class="modal__head-text">
        <div class="modal__title">New appointment</div>
        <div class="modal__sub">
            <?= Ui::e(Dates::humanDate($date)) ?>
            <?php if ($time !== ''): ?>
                at <?= Ui::e(Dates::humanTime($time)) ?>
            <?php endif; ?>
        </div>
    </div>
    <button type="button" class="modal__close" data-modal-close aria-label="Close"><?= Ui::icon('close') ?></button>
</div>

<form method="post" action="<?= Ui::e(Url::to('/appointments')) ?>" data-ajax="redirect">
    <?= Csrf::field() ?>
    <input type="hidden" name="appointment_date" value="<?= Ui::e($date) ?>">
    <input type="hidden" name="status" value="confirmed">
    <input type="hidden" name="allow_outside_hours" value="1">

    <div class="modal__body">
        <div class="field">
            <label class="field__label">Who is it with?</label>
            <div class="row" style="gap:.35rem;margin-bottom:.5rem">
                <label class="check">
                    <input type="radio" name="visitor_mode" value="new" checked data-quick-mode>
                    <span class="check__text"><span class="check__title">A visitor</span></span>
                </label>
                <label class="check">
                    <input type="radio" name="visitor_mode" value="internal" data-quick-mode>
                    <span class="check__text"><span class="check__title">Internal engagement</span></span>
                </label>
            </div>
        </div>

        <div data-quick-panel="new">
            <div class="field-row field-row--2">
                <?= Ui::field('full_name', 'Visitor name', 'text', ['required' => true]) ?>
                <?= Ui::field('email', 'Email address', 'email', [
                    'hint' => 'So the confirmation can be sent.',
                ]) ?>
            </div>

            <div class="field-row field-row--2">
                <?= Ui::field('phone', 'Telephone', 'tel', ['optional' => true]) ?>
                <?= Ui::field('organization', 'Organisation', 'text', ['optional' => true]) ?>
            </div>
        </div>

        <div class="divider divider--soft"></div>

        <?= Ui::field('title', 'Title', 'text', [
            'required'  => true,
            'maxlength' => 190,
            'hint'      => 'What appears in the diary.',
        ]) ?>

        <?= Ui::field('purpose', 'Purpose', 'text', ['optional' => true, 'maxlength' => 250]) ?>

        <div class="field-row field-row--3">
            <div class="field">
                <label class="field__label" for="qc-time">Start time <span class="req">*</span></label>
                <input class="input" type="time" id="qc-time" name="start_time" required
                       value="<?= Ui::e($time !== '' ? substr($time, 0, 5) : '09:00') ?>">
            </div>

            <?= Ui::field('duration_minutes', 'Duration', 'select', [
                'required' => true,
                'value'    => '30',
                'options'  => [15 => '15 min', 30 => '30 min', 45 => '45 min', 60 => '1 hour', 90 => '1½ hours', 120 => '2 hours'],
            ]) ?>

            <?= Ui::field('number_of_visitors', 'People', 'number', [
                'required' => true, 'value' => '1', 'min' => 1, 'max' => $maxVisitors,
            ]) ?>
        </div>

        <div class="field-row field-row--2">
            <?= Ui::field('category_id', 'Category', 'select', [
                'options' => ['' => 'Uncategorised'] + array_column($categories, 'name', 'id'),
            ]) ?>

            <?= Ui::field('room_id', 'Room', 'select', [
                'options' => ['' => 'Decide later'] + array_reduce(
                    $rooms,
                    static function (array $carry, array $room): array {
                        $carry[$room['id']] = $room['name'] . ' (' . $room['capacity'] . ')';

                        return $carry;
                    },
                    []
                ),
            ]) ?>
        </div>

        <input type="hidden" name="meeting_mode" value="physical">
        <input type="hidden" name="priority" value="normal">
        <input type="hidden" name="notify" value="1">

        <?= Ui::switchField('is_private', 'Confidential', false) ?>
    </div>

    <div class="modal__foot">
        <button type="button" class="btn btn--ghost" data-modal-close>Cancel</button>
        <a class="btn btn--secondary" href="<?= Ui::e(Url::to('/appointments/new', ['date' => $date, 'time' => $time])) ?>">
            <?= Ui::icon('external') ?><span>Full form</span>
        </a>
        <button type="submit" class="btn btn--primary">
            <?= Ui::icon('check') ?><span>Create</span>
        </button>
    </div>
</form>

<script>
(function () {
    document.querySelectorAll('[data-quick-mode]').forEach(function (radio) {
        radio.addEventListener('change', function () {
            var panel = document.querySelector('[data-quick-panel="new"]');
            if (panel) panel.classList.toggle('hidden', radio.value !== 'new');
        });
    });
})();
</script>
