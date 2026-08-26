<?php
/**
 * The public appointment request form — five steps, one page, no reloads.
 *
 * Every field is validated again on the server; the client-side checks here exist
 * only so the visitor is not sent back and forth.
 *
 * @var array $categories
 * @var array $window
 * @var int   $maxVisitors
 * @var int   $maxUploadMb
 * @var array $allowedExt
 * @var bool  $waitingList
 * @var array $prefill
 * @var array $old
 * @var array $errors
 */

use App\Core\Csrf;
use App\Core\Dates;
use App\Core\Settings;
use App\Core\Url;
use App\Support\Ui;

$value = static fn (string $key, string $default = ''): string => (string) ($old[$key] ?? $default);

$steps = [
    ['About you', 'Who we should expect'],
    ['The appointment', 'When and how'],
    ['Details', 'What it concerns'],
    ['Review', 'Check before sending'],
];

$durations = [15 => '15 minutes', 30 => '30 minutes', 45 => '45 minutes', 60 => '1 hour', 90 => '1 hour 30 minutes', 120 => '2 hours'];

$countries = ['Ghana', 'Nigeria', 'Togo', 'Côte d\'Ivoire', 'Burkina Faso', 'Kenya', 'South Africa',
    'United Kingdom', 'United States', 'Canada', 'China', 'India', 'Germany', 'Other'];
?>
<div class="stack">
    <div class="portal-head">
        <?= Ui::breadcrumbs([
            ['label' => 'Appointments', 'href' => '/appointment'],
            ['label' => 'Request an appointment'],
        ]) ?>

        <h1>Request an appointment</h1>
        <p class="lede" style="max-width:62ch">
            Please complete the four short steps below. Fields marked
            <span class="req" aria-hidden="true">*</span> are required.
        </p>
    </div>

    <?php if ($errors !== []): ?>
        <?= Ui::notice(
            'Some details need attention. The step containing them is highlighted below.',
            'danger',
            'Your request was not sent'
        ) ?>
    <?php endif; ?>

    <form class="card" method="post" action="<?= Ui::e(Url::to('/appointment/request')) ?>"
          enctype="multipart/form-data" data-stepper data-guard novalidate>
        <?= Csrf::field() ?>

        <div class="card__body">
            <div class="stepper" role="list">
                <?php foreach ($steps as $index => [$label, $hint]): ?>
                    <div class="step<?= $index === 0 ? ' is-current' : '' ?>" data-step role="listitem">
                        <div class="step__marker" data-number="<?= $index + 1 ?>"><?= $index + 1 ?></div>
                        <div class="step__label"><?= Ui::e($label) ?></div>
                        <div class="step__hint"><?= Ui::e($hint) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- ============================================ Step 1 — About you -->
        <div class="step-panel is-active" data-step-panel data-step-title="About you">
            <div class="card__head">
                <div>
                    <h2>About you</h2>
                    <div class="card__head-note">So the office knows who to expect and how to reply.</div>
                </div>
            </div>

            <div class="card__body">
                <?= Ui::field('full_name', 'Full name', 'text', [
                    'required'   => true,
                    'value'      => $value('full_name'),
                    'errors'     => $errors,
                    'hint'       => 'Include any title you use, for example Dr, Prof., Hon., Rev.',
                    'maxlength'  => 150,
                    'attributes' => ['autocomplete' => 'name', 'data-review-label' => 'Full name'],
                ]) ?>

                <div class="field-row field-row--2">
                    <?= Ui::field('email', 'Email address', 'email', [
                        'required'   => true,
                        'value'      => $value('email'),
                        'errors'     => $errors,
                        'hint'       => 'All correspondence about this request goes here.',
                        'attributes' => ['autocomplete' => 'email', 'data-review-label' => 'Email address'],
                    ]) ?>

                    <?= Ui::field('phone', 'Telephone number', 'tel', [
                        'required'    => true,
                        'value'       => $value('phone'),
                        'errors'      => $errors,
                        'hint'        => 'A mobile number is best, in case we need to reach you quickly.',
                        'placeholder' => '024 411 2200',
                        'attributes'  => ['autocomplete' => 'tel', 'data-review-label' => 'Telephone'],
                    ]) ?>
                </div>

                <div class="field-row field-row--2">
                    <?= Ui::field('organization', 'Organisation', 'text', [
                        'value'      => $value('organization'),
                        'errors'     => $errors,
                        'optional'   => true,
                        'hint'       => 'The institution, company or group you represent.',
                        'maxlength'  => 180,
                        'attributes' => ['autocomplete' => 'organization', 'data-review-label' => 'Organisation'],
                    ]) ?>

                    <?= Ui::field('position', 'Position or title', 'text', [
                        'value'      => $value('position'),
                        'errors'     => $errors,
                        'optional'   => true,
                        'maxlength'  => 150,
                        'attributes' => ['autocomplete' => 'organization-title', 'data-review-label' => 'Position'],
                    ]) ?>
                </div>

                <div class="field-row field-row--2">
                    <?= Ui::field('country', 'Country', 'select', [
                        'value'      => $value('country', 'Ghana'),
                        'errors'     => $errors,
                        'options'    => array_combine($countries, $countries),
                        'attributes' => ['data-review-label' => 'Country'],
                    ]) ?>

                    <?= Ui::field('address', 'Address', 'text', [
                        'value'      => $value('address'),
                        'errors'     => $errors,
                        'optional'   => true,
                        'hint'       => 'Town or city is enough.',
                        'maxlength'  => 250,
                        'attributes' => ['data-review-label' => 'Address'],
                    ]) ?>
                </div>
            </div>
        </div>

        <!-- ==================================== Step 2 — The appointment -->
        <div class="step-panel" data-step-panel data-step-title="The appointment">
            <div class="card__head">
                <div>
                    <h2>The appointment</h2>
                    <div class="card__head-note">
                        Only times the Vice-Chancellor is genuinely free can be selected.
                    </div>
                </div>
            </div>

            <div class="card__body stack">
                <?= Ui::field('category_id', 'What does this concern?', 'select', [
                    'required'   => true,
                    'value'      => $value('category_id'),
                    'errors'     => $errors,
                    'options'    => ['' => 'Choose a category…'] + array_column($categories, 'name', 'id'),
                    'hint'       => 'This determines which desk prepares the briefing.',
                    'attributes' => ['data-review-label' => 'Category', 'id' => 'category-select'],
                ]) ?>

                <div class="field-row field-row--2">
                    <?= Ui::field('duration_minutes', 'How long do you need?', 'select', [
                        'required'   => true,
                        'value'      => $value('duration_minutes', '30'),
                        'errors'     => $errors,
                        'options'    => $durations,
                        'hint'       => 'Be realistic — short, focused meetings are easier to grant.',
                        'attributes' => ['data-review-label' => 'Duration', 'id' => 'duration-select'],
                    ]) ?>

                    <?= Ui::field('number_of_visitors', 'How many people will attend?', 'number', [
                        'required'   => true,
                        'value'      => $value('number_of_visitors', '1'),
                        'errors'     => $errors,
                        'min'        => 1,
                        'max'        => $maxVisitors,
                        'hint'       => 'Including yourself. Maximum ' . $maxVisitors . '.',
                        'attributes' => ['data-review-label' => 'Number attending'],
                    ]) ?>
                </div>

                <fieldset class="fieldset">
                    <legend>How would you like to meet?</legend>

                    <div class="choice-grid">
                        <?php
                        $modes = [
                            'physical'  => ['building', 'In person', 'At the Vice-Chancellor\'s office on campus'],
                            'virtual'   => ['video', 'Online', 'A meeting link will be sent with your confirmation'],
                            'telephone' => ['phone', 'By telephone', 'The office will call you at the agreed time'],
                        ];
                        $selectedMode = $value('meeting_mode', 'physical');
                        ?>
                        <?php foreach ($modes as $modeValue => [$modeIcon, $modeLabel, $modeHint]): ?>
                            <label class="choice<?= $selectedMode === $modeValue ? ' is-selected' : '' ?>">
                                <input type="radio" name="meeting_mode" value="<?= Ui::e($modeValue) ?>"
                                       <?= $selectedMode === $modeValue ? 'checked' : '' ?>
                                       data-review-label="Meeting format" required>
                                <span class="choice__icon"><?= Ui::icon($modeIcon) ?></span>
                                <span>
                                    <span class="choice__title"><?= Ui::e($modeLabel) ?></span>
                                    <span class="choice__hint"><?= Ui::e($modeHint) ?></span>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </fieldset>

                <fieldset class="fieldset">
                    <legend>Preferred date and time</legend>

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
                            <div class="field">
                                <label class="field__label" for="appointment_date">Date chosen <span class="req">*</span></label>
                                <input class="input" type="date" id="appointment_date" name="appointment_date"
                                       value="<?= Ui::e($value('appointment_date', $prefill['date'])) ?>"
                                       min="<?= Ui::e($window['min']) ?>" max="<?= Ui::e($window['max']) ?>"
                                       required readonly data-review-label="Preferred date">
                                <?php if (isset($errors['appointment_date'])): ?>
                                    <div class="field__error"><?= Ui::icon('alert-circle') ?><span><?= Ui::e($errors['appointment_date']) ?></span></div>
                                <?php endif; ?>
                            </div>

                            <div class="field">
                                <label class="field__label" for="start_time">Time chosen <span class="req">*</span></label>
                                <input class="input" type="text" id="start_time" name="start_time"
                                       value="<?= Ui::e($value('start_time', $prefill['time'])) ?>"
                                       required readonly data-review-label="Preferred time"
                                       placeholder="Select a time from the list">
                                <?php if (isset($errors['start_time'])): ?>
                                    <div class="field__error"><?= Ui::icon('alert-circle') ?><span><?= Ui::e($errors['start_time']) ?></span></div>
                                <?php endif; ?>
                            </div>

                            <div class="divider"></div>

                            <p class="eyebrow mb-2">If that time becomes unavailable</p>

                            <div class="field-row field-row--2">
                                <?= Ui::field('alternative_date', 'Alternative date', 'date', [
                                    'value'      => $value('alternative_date'),
                                    'errors'     => $errors,
                                    'optional'   => true,
                                    'min'        => $window['min'],
                                    'max'        => $window['max'],
                                    'attributes' => ['data-review-label' => 'Alternative date'],
                                ]) ?>

                                <?= Ui::field('alternative_time', 'Alternative time', 'time', [
                                    'value'      => $value('alternative_time'),
                                    'errors'     => $errors,
                                    'optional'   => true,
                                    'attributes' => ['data-review-label' => 'Alternative time'],
                                ]) ?>
                            </div>

                            <p class="field__hint">
                                Giving a second option often means your appointment is granted sooner.
                            </p>
                        </div>
                    </div>
                </fieldset>

                <?php if ($waitingList): ?>
                    <div class="hidden" data-waiting-list-toggle>
                        <?= Ui::notice(
                            'If no date suits, you can ask to be told when a time becomes free. Use the '
                            . '<a href="' . Ui::e(Url::to('/appointment')) . '">waiting list</a> link on the portal home page.',
                            'gold',
                            'Nothing available?',
                            true
                        ) ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- =========================================== Step 3 — Details -->
        <div class="step-panel" data-step-panel data-step-title="Details">
            <div class="card__head">
                <div>
                    <h2>What the meeting concerns</h2>
                    <div class="card__head-note">The clearer this is, the better prepared the office will be.</div>
                </div>
            </div>

            <div class="card__body">
                <?= Ui::field('purpose', 'Purpose in one line', 'text', [
                    'required'    => true,
                    'value'       => $value('purpose'),
                    'errors'      => $errors,
                    'maxlength'   => 200,
                    'placeholder' => 'For example: Memorandum of understanding on staff exchange',
                    'hint'        => 'This is what appears in the Vice-Chancellor\'s diary.',
                    'attributes'  => ['data-review-label' => 'Purpose'],
                ]) ?>

                <?= Ui::field('description', 'Full description', 'textarea', [
                    'required'    => true,
                    'value'       => $value('description'),
                    'errors'      => $errors,
                    'rows'        => 6,
                    'maxlength'   => 4000,
                    'hint'        => 'Set out the background, what you are asking for, and any decision you need. '
                        . 'At least twenty characters.',
                    'attributes'  => ['data-review-label' => 'Description'],
                ]) ?>

                <div class="field">
                    <label class="field__label" for="document">
                        Supporting document <span class="optional">optional</span>
                    </label>
                    <p class="field__hint">
                        One file, up to <?= (int) $maxUploadMb ?> MB.
                        Accepted: <?= Ui::e(strtoupper(implode(', ', $allowedExt))) ?>.
                    </p>

                    <label class="filedrop" data-filedrop>
                        <input type="file" id="document" name="document"
                               accept="<?= Ui::e('.' . implode(',.', $allowedExt)) ?>"
                               data-review-label="Attachment">
                        <?= Ui::icon('paperclip', 'icon icon-lg') ?>
                        <span class="filedrop__title">Choose a file, or drag it here</span>
                        <span class="filedrop__hint">Proposals, letters of introduction, agendas</span>
                    </label>

                    <div class="file-list" data-filelist></div>
                </div>

                <?= Ui::field('notes', 'Anything else we should know?', 'textarea', [
                    'value'      => $value('notes'),
                    'errors'     => $errors,
                    'optional'   => true,
                    'rows'       => 3,
                    'maxlength'  => 2000,
                    'hint'       => 'Accessibility needs, interpretation, parking, or names of others attending.',
                    'attributes' => ['data-review-label' => 'Additional notes'],
                ]) ?>
            </div>
        </div>

        <!-- ============================================ Step 4 — Review -->
        <div class="step-panel" data-step-panel data-step-title="Review">
            <div class="card__head">
                <div>
                    <h2>Review your request</h2>
                    <div class="card__head-note">Please check everything before sending. You can edit any section.</div>
                </div>
            </div>

            <div class="card__body">
                <div data-review></div>

                <div class="divider"></div>

                <label class="check">
                    <input type="checkbox" name="consent" value="1" required
                           <?= $value('consent') !== '' ? 'checked' : '' ?>>
                    <span class="check__text">
                        <span class="check__title">I confirm these details are correct <span class="req">*</span></span>
                        <span class="check__hint">
                            I understand that submitting a request does not guarantee an appointment, that the Office of
                            the Vice-Chancellor will respond by email, and that my details will be held in confidence
                            and used only to manage this appointment.
                        </span>
                    </span>
                </label>

                <?php if (isset($errors['consent'])): ?>
                    <div class="field__error"><?= Ui::icon('alert-circle') ?><span><?= Ui::e($errors['consent']) ?></span></div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card__foot row row--between">
            <button type="button" class="btn btn--ghost hidden" data-step-back>
                <?= Ui::icon('arrow-left') ?><span>Back</span>
            </button>

            <div class="row" style="margin-left:auto">
                <button type="button" class="btn btn--primary" data-step-next>
                    <span>Continue</span><?= Ui::icon('arrow-right') ?>
                </button>

                <button type="submit" class="btn btn--primary btn--lg hidden" data-step-submit>
                    <?= Ui::icon('send') ?><span>Send my request</span>
                </button>
            </div>
        </div>
    </form>

    <p class="small muted text-center">
        Need help? Telephone the Office of the Vice-Chancellor on
        <?= Ui::e((string) Settings::get('contact_phone', '')) ?>
        during office hours.
    </p>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // Match the requested duration to the chosen category's usual length,
    // unless the visitor has already picked one themselves.
    var categoryDurations = <?= json_encode(array_column($categories, 'default_duration', 'id')) ?>;
    var categorySelect = document.getElementById('category-select');
    var durationSelect = document.getElementById('duration-select');
    var touched = false;

    if (durationSelect) durationSelect.addEventListener('change', function () { touched = true; });

    if (categorySelect && durationSelect) {
        categorySelect.addEventListener('change', function () {
            if (touched) return;

            var suggested = categoryDurations[categorySelect.value];
            if (!suggested) return;

            var option = Array.from(durationSelect.options).find(function (o) {
                return parseInt(o.value, 10) === parseInt(suggested, 10);
            });

            if (option) {
                durationSelect.value = option.value;
                durationSelect.dispatchEvent(new Event('change', { bubbles: true }));
            }
        });
    }
});
</script>
