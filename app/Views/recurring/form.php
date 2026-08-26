<?php
/**
 * @var array|null $series
 * @var array $categories
 * @var array $rooms
 * @var array $errors
 * @var array $old
 */

use App\Core\Csrf;
use App\Core\Dates;
use App\Core\Url;
use App\Support\Ui;

$editing = $series !== null;
$id      = $editing ? (int) $series['id'] : 0;

$value = static function (string $key, string $default = '') use ($old, $series): string {
    if (array_key_exists($key, $old)) {
        return (string) $old[$key];
    }

    if ($series !== null && array_key_exists($key, $series) && $series[$key] !== null) {
        return (string) $series[$key];
    }

    return $default;
};

$selectedDays = $editing && $series['days_of_week'] !== null
    ? array_map('intval', array_filter(explode(',', (string) $series['days_of_week']), 'strlen'))
    : [1];

if (isset($old['days_of_week']) && is_array($old['days_of_week'])) {
    $selectedDays = array_map('intval', $old['days_of_week']);
}

$frequency = $value('frequency', 'weekly');
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs(array_filter([
            ['label' => 'Recurring meetings', 'href' => '/recurring'],
            $editing ? ['label' => (string) $series['title'], 'href' => '/recurring/' . $id] : null,
            ['label' => $editing ? 'Edit' : 'New'],
        ])) ?>
        <h1><?= $editing ? 'Edit recurring meeting' : 'New recurring meeting' ?></h1>
        <p class="page-head__meta">
            Occurrences are generated up to four months ahead and topped up daily by the scheduled task.
        </p>
    </div>
</div>

<form method="post" action="<?= Ui::e($editing ? Url::to('/recurring/' . $id) : Url::to('/recurring')) ?>"
      data-loading data-guard>
    <?= Csrf::field() ?>

    <div class="grid grid--sidebar-right">
        <div class="stack">
            <section class="card">
                <div class="card__head"><h2>The meeting</h2></div>
                <div class="card__body">
                    <?= Ui::field('title', 'Title', 'text', [
                        'required'  => true,
                        'value'     => $value('title'),
                        'errors'    => $errors,
                        'maxlength' => 175,
                        'hint'      => 'For example: Management Committee Meeting.',
                    ]) ?>

                    <?= Ui::field('purpose', 'Purpose', 'text', [
                        'value'     => $value('purpose'),
                        'errors'    => $errors,
                        'optional'  => true,
                        'maxlength' => 250,
                    ]) ?>

                    <div class="field-row field-row--2">
                        <?= Ui::field('category_id', 'Category', 'select', [
                            'value'   => $value('category_id'),
                            'errors'  => $errors,
                            'options' => ['' => 'Uncategorised'] + array_column($categories, 'name', 'id'),
                        ]) ?>

                        <?= Ui::field('room_id', 'Room', 'select', [
                            'value'   => $value('room_id'),
                            'errors'  => $errors,
                            'options' => ['' => 'No fixed room'] + array_reduce(
                                $rooms,
                                static function (array $carry, array $room): array {
                                    $carry[$room['id']] = $room['name'] . ' (' . $room['capacity'] . ')';

                                    return $carry;
                                },
                                []
                            ),
                        ]) ?>
                    </div>
                </div>
            </section>

            <section class="card">
                <div class="card__head"><h2>How often</h2></div>
                <div class="card__body">
                    <div class="field-row field-row--2">
                        <?= Ui::field('frequency', 'Repeats', 'select', [
                            'required' => true,
                            'value'    => $frequency,
                            'errors'   => $errors,
                            'options'  => [
                                'daily'   => 'Every day',
                                'weekly'  => 'Every week, on chosen days',
                                'monthly' => 'Every month, on a fixed date',
                                'custom'  => 'Custom — every few weeks',
                            ],
                            'attributes' => ['id' => 'frequency-select'],
                        ]) ?>

                        <?= Ui::field('interval_value', 'Every', 'select', [
                            'value'   => $value('interval_value', '1'),
                            'errors'  => $errors,
                            'options' => [
                                1 => '1 (every time)', 2 => '2 (alternate)', 3 => '3', 4 => '4', 6 => '6', 12 => '12',
                            ],
                            'hint'    => 'Days, weeks or months, depending on the choice above.',
                        ]) ?>
                    </div>

                    <div class="field" data-freq-panel="weekly" style="<?= in_array($frequency, ['weekly', 'custom'], true) ? '' : 'display:none' ?>">
                        <label class="field__label">On which days?</label>
                        <p class="field__hint">Choose one or more. A meeting on a closed day or a holiday is skipped.</p>

                        <div class="row" style="gap:.4rem">
                            <?php foreach ([1, 2, 3, 4, 5, 6, 0] as $dow): ?>
                                <label class="check">
                                    <input type="checkbox" name="days_of_week[]" value="<?= $dow ?>"
                                           <?= in_array($dow, $selectedDays, true) ? 'checked' : '' ?>>
                                    <span class="check__text">
                                        <span class="check__title"><?= Ui::e(substr(Dates::dayName($dow), 0, 3)) ?></span>
                                    </span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div data-freq-panel="monthly" style="<?= $frequency === 'monthly' ? '' : 'display:none' ?>">
                        <?= Ui::field('day_of_month', 'On which date of the month?', 'number', [
                            'value'  => $value('day_of_month', '15'),
                            'errors' => $errors,
                            'min'    => 1,
                            'max'    => 31,
                            'hint'   => 'In months with fewer days, the last day is used instead.',
                        ]) ?>
                    </div>

                    <div class="field-row field-row--3">
                        <div class="field">
                            <label class="field__label" for="rc-start">Start time <span class="req">*</span></label>
                            <input class="input" type="time" id="rc-start" name="start_time" required
                                   value="<?= Ui::e(substr($value('start_time', '08:00'), 0, 5)) ?>">
                        </div>

                        <?= Ui::field('duration_minutes', 'Length', 'select', [
                            'required' => true,
                            'value'    => $value('duration_minutes', '60'),
                            'errors'   => $errors,
                            'options'  => [
                                30 => '30 minutes', 45 => '45 minutes', 60 => '1 hour',
                                90 => '1 hour 30 minutes', 120 => '2 hours', 180 => '3 hours', 240 => '4 hours',
                            ],
                        ]) ?>

                        <?= Ui::field('start_date', 'First occurrence', 'date', [
                            'required' => true,
                            'value'    => $value('start_date', Dates::today()),
                            'errors'   => $errors,
                        ]) ?>
                    </div>

                    <?= Ui::field('end_date', 'Stop after', 'date', [
                        'value'    => $value('end_date'),
                        'errors'   => $errors,
                        'optional' => true,
                        'hint'     => 'Leave empty to run indefinitely.',
                    ]) ?>
                </div>
            </section>
        </div>

        <div class="stack">
            <section class="card">
                <div class="card__head"><h2>Options</h2></div>
                <div class="card__body">
                    <?php if ($editing): ?>
                        <?= Ui::field('status', 'Status', 'select', [
                            'value'   => $value('status', 'active'),
                            'errors'  => $errors,
                            'options' => [
                                'active' => 'Active — keep generating',
                                'paused' => 'Paused — stop generating new ones',
                                'ended'  => 'Ended',
                            ],
                        ]) ?>

                        <?= Ui::field('scope', 'Apply the changes to', 'select', [
                            'value'   => 'future',
                            'options' => [
                                'future' => 'Upcoming occurrences only',
                                'series' => 'The whole series, including past ones still open',
                            ],
                            'hint'    => 'Occurrences that already have notes against them are left alone.',
                        ]) ?>

                        <div class="divider divider--soft"></div>
                    <?php endif; ?>

                    <?= Ui::switchField('is_private', 'Confidential', $value('is_private') === '1',
                        'Every occurrence is created as a private appointment.') ?>
                </div>
            </section>

            <div class="card">
                <div class="card__body">
                    <button type="submit" class="btn btn--primary btn--lg btn--block">
                        <?= Ui::icon('check') ?>
                        <span><?= $editing ? 'Save the series' : 'Create the series' ?></span>
                    </button>
                    <a class="btn btn--ghost btn--block mt-2"
                       href="<?= Ui::e($editing ? Url::to('/recurring/' . $id) : Url::to('/recurring')) ?>">Cancel</a>
                </div>
            </div>

            <?= Ui::notice(
                'Occurrences are ordinary appointments once created, so any single one can be moved or cancelled '
                . 'without disturbing the pattern.',
                'info',
                'Good to know'
            ) ?>
        </div>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var select = document.getElementById('frequency-select');
    if (!select) return;

    var sync = function () {
        document.querySelectorAll('[data-freq-panel]').forEach(function (panel) {
            var show = (panel.dataset.freqPanel === 'weekly' && (select.value === 'weekly' || select.value === 'custom'))
                || (panel.dataset.freqPanel === select.value);
            panel.style.display = show ? '' : 'none';
        });
    };

    select.addEventListener('change', sync);
    sync();
});
</script>
