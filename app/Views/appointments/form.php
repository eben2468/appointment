<?php
/**
 * Create or edit an appointment, from the office side.
 *
 * @var array|null $appointment  null when creating
 * @var array $categories
 * @var array $rooms
 * @var array $executives
 * @var array $prefill
 * @var int   $maxVisitors
 * @var array $allowedExt
 * @var array $errors
 * @var array $old
 */

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Dates;
use App\Core\Url;
use App\Support\Ui;

$editing = $appointment !== null;
$id      = $editing ? (int) $appointment['id'] : 0;

/** Value resolution order: submitted input, then the record, then a default. */
$value = static function (string $key, string $default = '') use ($old, $appointment): string {
    if (array_key_exists($key, $old)) {
        return (string) $old[$key];
    }

    if ($appointment !== null && array_key_exists($key, $appointment) && $appointment[$key] !== null) {
        return (string) $appointment[$key];
    }

    return $default;
};

$action = $editing ? Url::to('/appointments/' . $id) : Url::to('/appointments');
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs(array_filter([
            ['label' => 'Appointments', 'href' => '/appointments'],
            $editing ? ['label' => (string) $appointment['reference'], 'href' => '/appointments/' . $id] : null,
            ['label' => $editing ? 'Edit' : 'New appointment'],
        ])) ?>

        <h1><?= $editing ? 'Edit appointment' : 'New appointment' ?></h1>
        <p class="page-head__meta">
            <?php if ($editing): ?>
                <?= Ui::reference((string) $appointment['reference'], false) ?>
                <span class="dot-sep">·</span><?= Ui::status((string) $appointment['status']) ?>
            <?php else: ?>
                Use this when the office arranges a meeting directly, rather than through the public portal.
            <?php endif; ?>
        </p>
    </div>

    <div class="page-head__actions">
        <a class="btn btn--ghost" href="<?= Ui::e($editing ? Url::to('/appointments/' . $id) : Url::to('/appointments')) ?>">
            <?= Ui::icon('arrow-left') ?><span>Cancel</span>
        </a>
    </div>
</div>

<form method="post" action="<?= Ui::e($action) ?>" enctype="multipart/form-data" data-loading data-guard>
    <?= Csrf::field() ?>

    <div class="grid grid--sidebar-right">
        <div class="stack">

            <!-- ===================================================== Visitor -->
            <?php if (!$editing): ?>
                <section class="card">
                    <div class="card__head">
                        <div>
                            <h2>Who is the meeting with?</h2>
                            <div class="card__head-note">
                                Search the visitor register first — it keeps one history per person.
                            </div>
                        </div>
                    </div>

                    <div class="card__body">
                        <div class="choice-grid mb-3">
                            <label class="choice is-selected">
                                <input type="radio" name="visitor_mode" value="existing" checked>
                                <span class="choice__icon"><?= Ui::icon('search') ?></span>
                                <span>
                                    <span class="choice__title">An existing visitor</span>
                                    <span class="choice__hint">Search by name, email or organisation</span>
                                </span>
                            </label>

                            <label class="choice">
                                <input type="radio" name="visitor_mode" value="new">
                                <span class="choice__icon"><?= Ui::icon('user-plus') ?></span>
                                <span>
                                    <span class="choice__title">Someone new</span>
                                    <span class="choice__hint">Add their details as you book</span>
                                </span>
                            </label>

                            <label class="choice">
                                <input type="radio" name="visitor_mode" value="internal">
                                <span class="choice__icon"><?= Ui::icon('landmark') ?></span>
                                <span>
                                    <span class="choice__title">An internal engagement</span>
                                    <span class="choice__hint">No external visitor — a meeting, a site visit</span>
                                </span>
                            </label>
                        </div>

                        <!-- Existing visitor -->
                        <div data-visitor-panel="existing">
                            <div class="field">
                                <label class="field__label" for="visitor-search">Search the visitor register</label>
                                <div class="input-group has-lead">
                                    <?= Ui::icon('search', 'icon lead') ?>
                                    <input class="input" type="search" id="visitor-search" autocomplete="off"
                                           placeholder="Type a name, email address or organisation…">
                                </div>
                                <input type="hidden" name="visitor_id" id="visitor-id"
                                       value="<?= Ui::e($prefill['visitor_id'] > 0 ? (string) $prefill['visitor_id'] : ($old['visitor_id'] ?? '')) ?>">
                                <?php if (isset($errors['visitor_id'])): ?>
                                    <div class="field__error"><?= Ui::icon('alert-circle') ?><span><?= Ui::e($errors['visitor_id']) ?></span></div>
                                <?php endif; ?>
                            </div>

                            <div id="visitor-result"></div>
                        </div>

                        <!-- New visitor -->
                        <div data-visitor-panel="new" class="hidden">
                            <div class="field-row field--2">
                                <?= Ui::field('full_name', 'Full name', 'text', [
                                    'value'  => $value('full_name'),
                                    'errors' => $errors,
                                    'hint'   => 'Include any title, for example Dr or Hon.',
                                ]) ?>
                            </div>

                            <div class="field-row field-row--2">
                                <?= Ui::field('email', 'Email address', 'email', [
                                    'value'  => $value('email'),
                                    'errors' => $errors,
                                    'hint'   => 'Needed to send the confirmation.',
                                    'attributes' => ['data-lookup' => 'email'],
                                ]) ?>
                                <?= Ui::field('phone', 'Telephone', 'tel', [
                                    'value'  => $value('phone'),
                                    'errors' => $errors,
                                    'attributes' => ['data-lookup' => 'phone'],
                                ]) ?>
                            </div>

                            <div class="field-row field-row--2">
                                <?= Ui::field('organization', 'Organisation', 'text', [
                                    'value' => $value('organization'), 'errors' => $errors, 'optional' => true,
                                ]) ?>
                                <?= Ui::field('position', 'Position', 'text', [
                                    'value' => $value('position'), 'errors' => $errors, 'optional' => true,
                                ]) ?>
                            </div>

                            <div id="duplicate-warning"></div>
                        </div>

                        <div data-visitor-panel="internal" class="hidden">
                            <?= Ui::notice(
                                'No visitor record will be created and no confirmation email will be sent. Use this for '
                                . 'management meetings, site visits and other internal engagements that still need to '
                                . 'occupy the diary.',
                                'info'
                            ) ?>
                        </div>
                    </div>
                </section>
            <?php endif; ?>

            <!-- ================================================== Appointment -->
            <section class="card">
                <div class="card__head"><h2>The appointment</h2></div>

                <div class="card__body">
                    <?= Ui::field('title', 'Title', 'text', [
                        'required' => true,
                        'value'    => $value('title'),
                        'errors'   => $errors,
                        'hint'     => 'What appears in the diary. For example: Meeting with Dr John Mensah.',
                        'maxlength'=> 190,
                    ]) ?>

                    <div class="field-row field-row--2">
                        <?= Ui::field('category_id', 'Category', 'select', [
                            'value'   => $value('category_id'),
                            'errors'  => $errors,
                            'options' => ['' => 'Uncategorised'] + array_column($categories, 'name', 'id'),
                            'attributes' => ['id' => 'category-select'],
                        ]) ?>

                        <?= Ui::field('priority', 'Priority', 'select', [
                            'value'   => $value('priority', 'normal'),
                            'errors'  => $errors,
                            'options' => [
                                'low' => 'Low', 'normal' => 'Normal', 'high' => 'High', 'urgent' => 'Urgent',
                            ],
                        ]) ?>
                    </div>

                    <?= Ui::field('purpose', 'Purpose', 'text', [
                        'value'    => $value('purpose'),
                        'errors'   => $errors,
                        'optional' => true,
                        'maxlength'=> 250,
                        'hint'     => 'One line describing the matter.',
                    ]) ?>

                    <?= Ui::field('description', 'Background and detail', 'textarea', [
                        'value'    => $value('description'),
                        'errors'   => $errors,
                        'optional' => true,
                        'rows'     => 4,
                        'maxlength'=> 5000,
                    ]) ?>
                </div>
            </section>

            <!-- ================================================ When and where -->
            <section class="card">
                <div class="card__head">
                    <div>
                        <h2>When and where</h2>
                        <div class="card__head-note">
                            The office may book outside the usual hours; you will be warned rather than blocked.
                        </div>
                    </div>
                </div>

                <div class="card__body">
                    <div class="field-row field-row--3">
                        <div class="field<?= isset($errors['appointment_date']) ? ' is-invalid' : '' ?>">
                            <label class="field__label" for="appointment_date">Date <span class="req">*</span></label>
                            <input class="input" type="date" id="appointment_date" name="appointment_date" required
                                   value="<?= Ui::e($value('appointment_date', $prefill['date'] ?: Dates::today())) ?>">
                            <?php if (isset($errors['appointment_date'])): ?>
                                <div class="field__error"><?= Ui::icon('alert-circle') ?><span><?= Ui::e($errors['appointment_date']) ?></span></div>
                            <?php endif; ?>
                        </div>

                        <div class="field<?= isset($errors['start_time']) ? ' is-invalid' : '' ?>">
                            <label class="field__label" for="start_time">Start time <span class="req">*</span></label>
                            <input class="input" type="time" id="start_time" name="start_time" required
                                   value="<?= Ui::e(substr($value('start_time', $prefill['time'] ?: '09:00'), 0, 5)) ?>">
                            <?php if (isset($errors['start_time'])): ?>
                                <div class="field__error"><?= Ui::icon('alert-circle') ?><span><?= Ui::e($errors['start_time']) ?></span></div>
                            <?php endif; ?>
                        </div>

                        <?= Ui::field('duration_minutes', 'Duration', 'select', [
                            'required' => true,
                            'value'    => $value('duration_minutes', '30'),
                            'errors'   => $errors,
                            'options'  => [
                                15 => '15 minutes', 30 => '30 minutes', 45 => '45 minutes',
                                60 => '1 hour', 90 => '1 hour 30 minutes', 120 => '2 hours', 180 => '3 hours',
                            ],
                            'attributes' => ['id' => 'duration-select'],
                        ]) ?>
                    </div>

                    <div id="slot-check" class="mb-3"></div>

                    <fieldset class="fieldset">
                        <legend>Format</legend>

                        <div class="choice-grid">
                            <?php
                            $modes = [
                                'physical'  => ['building', 'In person', 'On campus'],
                                'virtual'   => ['video', 'Online', 'A link is sent to the visitor'],
                                'telephone' => ['phone', 'Telephone', 'The office places the call'],
                            ];
                            $currentMode = $value('meeting_mode', 'physical');
                            ?>
                            <?php foreach ($modes as $modeValue => [$modeIcon, $modeLabel, $modeHint]): ?>
                                <label class="choice<?= $currentMode === $modeValue ? ' is-selected' : '' ?>">
                                    <input type="radio" name="meeting_mode" value="<?= Ui::e($modeValue) ?>"
                                           <?= $currentMode === $modeValue ? 'checked' : '' ?> data-mode-radio>
                                    <span class="choice__icon"><?= Ui::icon($modeIcon) ?></span>
                                    <span>
                                        <span class="choice__title"><?= Ui::e($modeLabel) ?></span>
                                        <span class="choice__hint"><?= Ui::e($modeHint) ?></span>
                                    </span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </fieldset>

                    <div data-mode-panel="physical" class="<?= $currentMode === 'physical' ? '' : 'hidden' ?>">
                        <div class="field">
                            <label class="field__label" for="room-select">Meeting room</label>
                            <p class="field__hint">Rooms occupied at this time are shown as unavailable.</p>
                            <select class="select" id="room-select" name="room_id">
                                <option value="">Decide later</option>
                                <?php foreach ($rooms as $room): ?>
                                    <option value="<?= (int) $room['id'] ?>"
                                            <?= $value('room_id') === (string) $room['id'] ? 'selected' : '' ?>>
                                        <?= Ui::e($room['name']) ?> (<?= (int) $room['capacity'] ?> seats)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <?= Ui::field('location_text', 'Or type a location', 'text', [
                            'value'    => $value('location_text'),
                            'errors'   => $errors,
                            'optional' => true,
                            'hint'     => 'For somewhere off campus, or a room not in the list.',
                        ]) ?>
                    </div>

                    <div data-mode-panel="virtual" class="<?= $currentMode === 'virtual' ? '' : 'hidden' ?>">
                        <?= Ui::field('virtual_link', 'Meeting link', 'url', [
                            'value'       => $value('virtual_link'),
                            'errors'      => $errors,
                            'placeholder' => 'https://meet.vvu.edu.gh/vc-office/…',
                            'hint'        => 'Included in the confirmation email. Leave empty to send it later.',
                        ]) ?>
                    </div>

                    <div data-mode-panel="telephone" class="<?= $currentMode === 'telephone' ? '' : 'hidden' ?>">
                        <?= Ui::notice('The office will place the call at the agreed time, using the number on the visitor\'s record.', 'info') ?>
                    </div>
                </div>
            </section>
        </div>

        <!-- ================================================== Right column -->
        <div class="stack">
            <section class="card">
                <div class="card__head"><h2>Settings</h2></div>

                <div class="card__body">
                    <?php if (!$editing): ?>
                        <fieldset class="fieldset" style="margin-bottom:1rem">
                            <legend>Status</legend>

                            <label class="choice is-selected mb-1">
                                <input type="radio" name="status" value="confirmed" checked>
                                <span class="choice__icon"><?= Ui::icon('check-circle') ?></span>
                                <span>
                                    <span class="choice__title">Confirmed</span>
                                    <span class="choice__hint">Straight onto the diary</span>
                                </span>
                            </label>

                            <label class="choice">
                                <input type="radio" name="status" value="pending">
                                <span class="choice__icon"><?= Ui::icon('inbox') ?></span>
                                <span>
                                    <span class="choice__title">Pending</span>
                                    <span class="choice__hint">For the Vice-Chancellor to approve</span>
                                </span>
                            </label>
                        </fieldset>
                    <?php endif; ?>

                    <?= Ui::field('number_of_visitors', 'People attending', 'number', [
                        'required' => true,
                        'value'    => $value('number_of_visitors', '1'),
                        'errors'   => $errors,
                        'min'      => 1,
                        'max'      => $maxVisitors,
                    ]) ?>

                    <?php if ($executives !== []): ?>
                        <?= Ui::field('assigned_to', 'Meeting with', 'select', [
                            'value'   => $value('assigned_to'),
                            'errors'  => $errors,
                            'options' => array_reduce(
                                $executives,
                                static function (array $carry, array $user): array {
                                    $carry[$user['id']] = $user['first_name'] . ' ' . $user['last_name']
                                        . ($user['job_title'] !== null ? ' — ' . $user['job_title'] : '');

                                    return $carry;
                                },
                                []
                            ),
                        ]) ?>
                    <?php endif; ?>

                    <div class="divider divider--soft"></div>

                    <?= Ui::switchField('is_private', 'Confidential appointment',
                        $value('is_private') === '1',
                        'Shown to other staff as "Private appointment" with no details. Only users with permission '
                        . 'to see confidential appointments can open it.') ?>

                    <?php if (!$editing): ?>
                        <?= Ui::switchField('allow_outside_hours', 'Allow outside office hours', false,
                            'Lets you book on a closed day or outside the working pattern. Clashes with other '
                            . 'appointments are still refused.') ?>

                        <?= Ui::switchField('notify', 'Email the visitor a confirmation', true,
                            'Only applies when the status is Confirmed and a visitor is attached.') ?>
                    <?php endif; ?>
                </div>
            </section>

            <section class="card">
                <div class="card__head"><h2>Attach a document</h2></div>
                <div class="card__body">
                    <label class="filedrop" data-filedrop>
                        <input type="file" name="document" accept="<?= Ui::e('.' . implode(',.', $allowedExt)) ?>">
                        <?= Ui::icon('paperclip', 'icon icon-lg') ?>
                        <span class="filedrop__title">Choose a file</span>
                        <span class="filedrop__hint"><?= Ui::e(strtoupper(implode(', ', $allowedExt))) ?></span>
                    </label>
                    <div class="file-list" data-filelist></div>
                </div>
            </section>

            <div class="card">
                <div class="card__body">
                    <button type="submit" class="btn btn--primary btn--lg btn--block">
                        <?= Ui::icon('check') ?>
                        <span><?= $editing ? 'Save changes' : 'Create the appointment' ?></span>
                    </button>

                    <a class="btn btn--ghost btn--block mt-2"
                       href="<?= Ui::e($editing ? Url::to('/appointments/' . $id) : Url::to('/appointments')) ?>">
                        Cancel
                    </a>
                </div>
            </div>
        </div>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var categoryDurations = <?= json_encode(array_column($categories, 'default_duration', 'id')) ?>;
    var confidentialCategories = <?= json_encode(array_values(array_map('intval',
        array_column(array_filter($categories, static fn (array $c): bool => (int) $c['is_confidential'] === 1), 'id')))) ?>;

    // ---- visitor mode -------------------------------------------------
    document.querySelectorAll('[name="visitor_mode"]').forEach(function (radio) {
        radio.addEventListener('change', function () {
            document.querySelectorAll('[data-visitor-panel]').forEach(function (panel) {
                panel.classList.toggle('hidden', panel.dataset.visitorPanel !== radio.value);
            });
        });
    });

    // ---- meeting format ----------------------------------------------
    document.querySelectorAll('[data-mode-radio]').forEach(function (radio) {
        radio.addEventListener('change', function () {
            document.querySelectorAll('[data-mode-panel]').forEach(function (panel) {
                panel.classList.toggle('hidden', panel.dataset.modePanel !== radio.value);
            });
        });
    });

    // ---- category defaults -------------------------------------------
    var categorySelect = document.getElementById('category-select');
    var durationSelect = document.getElementById('duration-select');
    var privateSwitch = document.querySelector('[name="is_private"][type="checkbox"]');
    var durationTouched = false;

    if (durationSelect) durationSelect.addEventListener('change', function () { durationTouched = true; });

    if (categorySelect) {
        categorySelect.addEventListener('change', function () {
            var id = parseInt(categorySelect.value, 10);

            if (!durationTouched && categoryDurations[id] && durationSelect) {
                var option = Array.from(durationSelect.options).find(function (o) {
                    return parseInt(o.value, 10) === parseInt(categoryDurations[id], 10);
                });
                if (option) durationSelect.value = option.value;
            }

            // "Personal / Private" implies confidentiality; suggest it.
            if (privateSwitch && confidentialCategories.indexOf(id) !== -1 && !privateSwitch.checked) {
                privateSwitch.checked = true;
                window.EAMS.Toast.info('This category is confidential by default, so the appointment has been '
                    + 'marked private. You can change that if you wish.');
            }
        });
    }

    // ---- visitor search ----------------------------------------------
    var search = document.getElementById('visitor-search');
    var result = document.getElementById('visitor-result');
    var hiddenId = document.getElementById('visitor-id');
    var searchTimer = null;

    if (search) {
        search.addEventListener('input', function () {
            window.clearTimeout(searchTimer);
            var term = search.value.trim();

            if (term.length < 2) { result.innerHTML = ''; return; }

            searchTimer = window.setTimeout(async function () {
                result.innerHTML = '<div class="skeleton" style="height:2.4rem"></div>';

                try {
                    var payload = await window.EAMS.request('/api/search?q=' + encodeURIComponent(term));
                    var group = (payload.groups || []).find(function (g) { return g.label === 'Visitors'; });

                    if (!group || !group.items.length) {
                        result.innerHTML = '<div class="notice notice--warn">' + window.EAMS.icon('alert-circle')
                            + '<div>No visitor found. Choose <strong>Someone new</strong> above to add them.</div></div>';
                        return;
                    }

                    result.innerHTML = '';

                    group.items.forEach(function (item) {
                        var visitorId = item.href.split('/').pop();
                        var button = document.createElement('button');
                        button.type = 'button';
                        button.className = 'choice mb-1';
                        button.style.width = '100%';
                        button.innerHTML = '<span class="choice__icon">' + window.EAMS.icon('user') + '</span>'
                            + '<span style="text-align:left"><span class="choice__title">'
                            + window.EAMS.escapeHtml(item.title) + '</span>'
                            + '<span class="choice__hint">' + window.EAMS.escapeHtml(item.meta) + '</span></span>';

                        button.addEventListener('click', function () {
                            hiddenId.value = visitorId;
                            search.value = item.title;
                            result.innerHTML = '<div class="notice notice--ok">' + window.EAMS.icon('check-circle')
                                + '<div><div class="notice__title">Existing visitor selected</div><p>'
                                + window.EAMS.escapeHtml(item.title) + ' — ' + window.EAMS.escapeHtml(item.meta)
                                + '</p></div></div>';

                            var titleField = document.querySelector('[name="title"]');
                            if (titleField && !titleField.value) titleField.value = 'Meeting with ' + item.title;
                        });

                        result.appendChild(button);
                    });
                } catch (error) {
                    result.innerHTML = '';
                }
            }, 320);
        });
    }

    // ---- returning-visitor check on the "new visitor" panel ------------
    var duplicateBox = document.getElementById('duplicate-warning');
    var lookupTimer = null;

    document.querySelectorAll('[data-lookup]').forEach(function (field) {
        field.addEventListener('blur', function () {
            window.clearTimeout(lookupTimer);

            lookupTimer = window.setTimeout(async function () {
                var email = (document.querySelector('[data-lookup="email"]') || {}).value || '';
                var phone = (document.querySelector('[data-lookup="phone"]') || {}).value || '';

                if (!email && !phone) return;

                try {
                    var payload = await window.EAMS.request('/api/visitors/lookup?email='
                        + encodeURIComponent(email) + '&phone=' + encodeURIComponent(phone));

                    if (!payload.found) { duplicateBox.innerHTML = ''; return; }

                    var v = payload.visitor;
                    var h = payload.history;

                    duplicateBox.innerHTML = '<div class="notice notice--gold">' + window.EAMS.icon('info')
                        + '<div><div class="notice__title">Existing visitor found</div>'
                        + '<p><strong>' + window.EAMS.escapeHtml(v.full_name) + '</strong>'
                        + (v.organization ? ' — ' + window.EAMS.escapeHtml(v.organization) : '')
                        + ' is already on the register with ' + h.total + ' appointment(s)'
                        + (h.last_visit ? ', last seen ' + window.EAMS.escapeHtml(h.last_visit) : '')
                        + '. Their record will be reused rather than duplicated.</p>'
                        + (v.blacklisted ? '<p><strong>This visitor is marked as blocked.</strong></p>' : '')
                        + '</div></div>';
                } catch (error) {
                    duplicateBox.innerHTML = '';
                }
            }, 220);
        });
    });

    // ---- live slot check ---------------------------------------------
    var dateField = document.getElementById('appointment_date');
    var timeField = document.getElementById('start_time');
    var slotBox = document.getElementById('slot-check');
    var slotTimer = null;

    async function checkSlot() {
        if (!dateField.value || !timeField.value) return;

        slotBox.innerHTML = '<div class="skeleton" style="height:2.6rem"></div>';

        try {
            var payload = await window.EAMS.request('/api/availability/slots?date=' + dateField.value
                + '&duration=' + durationSelect.value
                + '<?= $editing ? '&exclude=' . $id : '' ?>');

            var wanted = timeField.value.length === 5 ? timeField.value + ':00' : timeField.value;
            var match = (payload.slots || []).find(function (s) { return s.start === wanted; });

            if (payload.state === 'closed' || payload.state === 'holiday') {
                slotBox.innerHTML = '<div class="notice notice--warn">' + window.EAMS.icon('alert-triangle')
                    + '<div><div class="notice__title">' + window.EAMS.escapeHtml(payload.reason || 'The office is closed')
                    + '</div><p>Switch on "Allow outside office hours" if you mean to book anyway.</p></div></div>';
            } else if (match && match.available) {
                slotBox.innerHTML = '<div class="notice notice--ok">' + window.EAMS.icon('check-circle')
                    + '<div>That time is free — ' + payload.free_count + ' of ' + payload.total_count
                    + ' slots available on ' + window.EAMS.escapeHtml(payload.date_label) + '.</div></div>';
            } else if (match) {
                slotBox.innerHTML = '<div class="notice notice--danger">' + window.EAMS.icon('alert-circle')
                    + '<div><div class="notice__title">That time is not free</div><p>'
                    + window.EAMS.escapeHtml(match.reason) + '</p></div></div>';
            } else {
                slotBox.innerHTML = '<div class="notice notice--info">' + window.EAMS.icon('info')
                    + '<div>That is not one of the standard slots. The office may still book it; clashes are '
                    + 'checked when you save.</div></div>';
            }
        } catch (error) {
            slotBox.innerHTML = '';
        }
    }

    [dateField, timeField, durationSelect].forEach(function (field) {
        if (!field) return;
        field.addEventListener('change', function () {
            window.clearTimeout(slotTimer);
            slotTimer = window.setTimeout(checkSlot, 180);
        });
    });

    checkSlot();
});
</script>
