<?php
/**
 * @var array $categories
 * @var array $window
 * @var array $allowedExt
 * @var int   $maxUploadMb
 * @var array $user
 * @var array $errors
 * @var array $old
 */

use App\Core\Csrf;
use App\Core\Url;
use App\Support\Ui;

$value = static fn (string $key, string $default = ''): string => (string) ($old[$key] ?? $default);
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([
            ['label' => 'My requests', 'href' => '/my/appointments'],
            ['label' => 'New request'],
        ]) ?>
        <h1>Request an appointment</h1>
        <p class="page-head__meta">
            Your name, department and contact details are taken from your staff record, so you only need to say
            what the matter is and when suits you.
        </p>
    </div>
</div>

<form method="post" action="<?= Ui::e(Url::to('/my/appointments')) ?>" enctype="multipart/form-data"
      data-loading data-guard>
    <?= Csrf::field() ?>

    <div class="grid grid--sidebar-right">
        <div class="stack">
            <section class="card">
                <div class="card__head"><h2>What is it about?</h2></div>

                <div class="card__body">
                    <?= Ui::field('category_id', 'Subject', 'select', [
                        'required' => true,
                        'value'    => $value('category_id'),
                        'errors'   => $errors,
                        'options'  => ['' => 'Choose the subject…'] + array_column($categories, 'name', 'id'),
                        'attributes' => ['id' => 'category-select'],
                    ]) ?>

                    <?= Ui::field('purpose', 'In one line', 'text', [
                        'required'    => true,
                        'value'       => $value('purpose'),
                        'errors'      => $errors,
                        'maxlength'   => 200,
                        'placeholder' => 'Request for study leave to complete doctoral research',
                        'hint'        => 'This is what appears in the Vice-Chancellor\'s diary.',
                    ]) ?>

                    <?= Ui::field('description', 'The full picture', 'textarea', [
                        'required'  => true,
                        'value'     => $value('description'),
                        'errors'    => $errors,
                        'rows'      => 6,
                        'maxlength' => 4000,
                        'hint'      => 'Background, what you are asking for, and any decision you need. Say whether '
                            . 'you have already raised it with your Head of Department — it usually saves a step.',
                    ]) ?>

                    <div class="field">
                        <label class="field__label" for="document">
                            Supporting document <span class="optional">optional</span>
                        </label>
                        <p class="field__hint">
                            One file up to <?= (int) $maxUploadMb ?> MB.
                            Accepted: <?= Ui::e(strtoupper(implode(', ', $allowedExt))) ?>.
                        </p>
                        <label class="filedrop" data-filedrop>
                            <input type="file" id="document" name="document"
                                   accept="<?= Ui::e('.' . implode(',.', $allowedExt)) ?>">
                            <?= Ui::icon('paperclip', 'icon icon-lg') ?>
                            <span class="filedrop__title">Choose a file, or drag it here</span>
                            <span class="filedrop__hint">Memoranda, proposals, supporting correspondence</span>
                        </label>
                        <div class="file-list" data-filelist></div>
                    </div>
                </div>
            </section>

            <section class="card">
                <div class="card__head">
                    <div>
                        <h2>When would suit you?</h2>
                        <div class="card__head-note">Only times the Vice-Chancellor is genuinely free can be chosen.</div>
                    </div>
                </div>

                <div class="card__body">
                    <div class="grid grid--2" style="gap:1.4rem">
                        <div>
                            <div data-availability
                                 data-date-field="appointment_date"
                                 data-time-field="start_time"
                                 data-duration-field="duration-select"
                                 data-min="<?= Ui::e($window['min']) ?>"
                                 data-max="<?= Ui::e($window['max']) ?>"></div>
                        </div>

                        <div>
                            <div class="field<?= isset($errors['appointment_date']) ? ' is-invalid' : '' ?>">
                                <label class="field__label" for="appointment_date">Date <span class="req">*</span></label>
                                <input class="input" type="date" id="appointment_date" name="appointment_date" required readonly
                                       value="<?= Ui::e($value('appointment_date')) ?>"
                                       min="<?= Ui::e($window['min']) ?>" max="<?= Ui::e($window['max']) ?>">
                                <?php if (isset($errors['appointment_date'])): ?>
                                    <div class="field__error"><?= Ui::icon('alert-circle') ?><span><?= Ui::e($errors['appointment_date']) ?></span></div>
                                <?php endif; ?>
                            </div>

                            <div class="field<?= isset($errors['start_time']) ? ' is-invalid' : '' ?>">
                                <label class="field__label" for="start_time">Time <span class="req">*</span></label>
                                <input class="input" type="text" id="start_time" name="start_time" required readonly
                                       value="<?= Ui::e($value('start_time')) ?>" placeholder="Select from the list">
                                <?php if (isset($errors['start_time'])): ?>
                                    <div class="field__error"><?= Ui::icon('alert-circle') ?><span><?= Ui::e($errors['start_time']) ?></span></div>
                                <?php endif; ?>
                            </div>

                            <?= Ui::field('duration_minutes', 'How long do you need?', 'select', [
                                'required' => true,
                                'value'    => $value('duration_minutes', '30'),
                                'errors'   => $errors,
                                'options'  => [
                                    15 => '15 minutes', 30 => '30 minutes', 45 => '45 minutes',
                                    60 => '1 hour', 90 => '1 hour 30 minutes',
                                ],
                                'attributes' => ['id' => 'duration-select'],
                            ]) ?>

                            <div class="divider"></div>

                            <p class="eyebrow mb-2">A second choice</p>
                            <div class="field-row field-row--2">
                                <?= Ui::field('alternative_date', 'Date', 'date', [
                                    'value' => $value('alternative_date'), 'errors' => $errors, 'optional' => true,
                                    'min' => $window['min'], 'max' => $window['max'],
                                ]) ?>
                                <?= Ui::field('alternative_time', 'Time', 'time', [
                                    'value' => $value('alternative_time'), 'errors' => $errors, 'optional' => true,
                                ]) ?>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </div>

        <div class="stack">
            <section class="card">
                <div class="card__head"><h2>You</h2></div>
                <div class="card__body">
                    <div class="row row--top gap-2 mb-2">
                        <?= Ui::avatar(trim($user['first_name'] . ' ' . $user['last_name']), 'lg', 'solid') ?>
                        <div class="flex-1">
                            <div class="strong"><?= Ui::e(trim($user['first_name'] . ' ' . $user['last_name'])) ?></div>
                            <div class="small subtle"><?= Ui::e($user['job_title'] ?? '') ?></div>
                            <div class="small subtle"><?= Ui::e($user['department_name'] ?? '') ?></div>
                        </div>
                    </div>

                    <dl class="detail-list detail-list--compact">
                        <dt>Email</dt><dd><?= Ui::e($user['email']) ?></dd>
                        <dt>Telephone</dt><dd><?= Ui::e($user['phone'] ?? 'Not recorded') ?></dd>
                    </dl>

                    <p class="tiny muted mt-2 mb-0">
                        Wrong? Update them on <a href="<?= Ui::e(Url::to('/profile')) ?>">your profile</a>.
                    </p>
                </div>
            </section>

            <section class="card">
                <div class="card__head"><h2>Details</h2></div>
                <div class="card__body">
                    <?= Ui::field('meeting_mode', 'How would you like to meet?', 'select', [
                        'required' => true,
                        'value'    => $value('meeting_mode', 'physical'),
                        'errors'   => $errors,
                        'options'  => [
                            'physical'  => 'In person, at the VC\'s office',
                            'virtual'   => 'Online',
                            'telephone' => 'By telephone',
                        ],
                    ]) ?>

                    <?= Ui::field('number_of_visitors', 'How many will attend?', 'number', [
                        'required' => true,
                        'value'    => $value('number_of_visitors', '1'),
                        'errors'   => $errors,
                        'min'      => 1,
                        'max'      => 10,
                        'hint'     => 'Including yourself.',
                    ]) ?>

                    <?= Ui::field('priority', 'How urgent is it?', 'select', [
                        'value'   => $value('priority', 'normal'),
                        'errors'  => $errors,
                        'options' => [
                            'low'    => 'Not urgent',
                            'normal' => 'Normal',
                            'high'   => 'Time-sensitive',
                            'urgent' => 'Urgent — a deadline is at stake',
                        ],
                        'hint'    => 'Please reserve "urgent" for matters that genuinely cannot wait.',
                    ]) ?>
                </div>
            </section>

            <div class="card">
                <div class="card__body">
                    <button type="submit" class="btn btn--primary btn--lg btn--block">
                        <?= Ui::icon('send') ?><span>Submit my request</span>
                    </button>
                    <a class="btn btn--ghost btn--block mt-2" href="<?= Ui::e(Url::to('/my/appointments')) ?>">Cancel</a>
                </div>
            </div>
        </div>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var durations = <?= json_encode(array_column($categories, 'default_duration', 'id')) ?>;
    var category = document.getElementById('category-select');
    var duration = document.getElementById('duration-select');
    var touched = false;

    if (duration) duration.addEventListener('change', function () { touched = true; });

    if (category && duration) {
        category.addEventListener('change', function () {
            if (touched) return;

            var suggested = durations[category.value];
            if (!suggested) return;

            var option = Array.from(duration.options).find(function (o) {
                return parseInt(o.value, 10) === parseInt(suggested, 10);
            });

            if (option) {
                duration.value = option.value;
                duration.dispatchEvent(new Event('change', { bubbles: true }));
            }
        });
    }
});
</script>
