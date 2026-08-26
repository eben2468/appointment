<?php
/**
 * @var array|null $followUp
 * @var array $users
 * @var array $appointments
 * @var array $prefill
 * @var array $errors
 * @var array $old
 */

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Dates;
use App\Core\Url;
use App\Support\Ui;

$editing = $followUp !== null;
$id      = $editing ? (int) $followUp['id'] : 0;

$value = static function (string $key, string $default = '') use ($old, $followUp): string {
    if (array_key_exists($key, $old)) {
        return (string) $old[$key];
    }

    if ($followUp !== null && array_key_exists($key, $followUp) && $followUp[$key] !== null) {
        return (string) $followUp[$key];
    }

    return $default;
};

$appointmentOptions = ['' => 'Not linked to a meeting'];

foreach ($appointments as $appointment) {
    $label = $appointment['reference'] . ' — '
        . ((int) $appointment['is_private'] === 1 && !Auth::can('appointments.view_private')
            ? 'Private appointment'
            : ($appointment['visitor_name'] ?? $appointment['title']))
        . ' (' . Dates::shortDate((string) $appointment['appointment_date']) . ')';

    $appointmentOptions[$appointment['id']] = $label;
}
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs(array_filter([
            ['label' => 'Follow-ups', 'href' => '/follow-ups'],
            $editing ? ['label' => \App\Core\Str::limit((string) $followUp['task'], 30), 'href' => '/follow-ups/' . $id] : null,
            ['label' => $editing ? 'Edit' : 'New follow-up'],
        ])) ?>
        <h1><?= $editing ? 'Edit follow-up' : 'New follow-up' ?></h1>
        <p class="page-head__meta">
            Write it as an instruction, give it an owner and a realistic date. That is what makes it get done.
        </p>
    </div>
</div>

<form method="post" action="<?= Ui::e($editing ? Url::to('/follow-ups/' . $id) : Url::to('/follow-ups')) ?>"
      data-loading data-guard>
    <?= Csrf::field() ?>

    <div class="grid grid--sidebar-right">
        <section class="card">
            <div class="card__head"><h2>The task</h2></div>

            <div class="card__body">
                <?= Ui::field('task', 'What needs doing?', 'text', [
                    'required'    => true,
                    'value'       => $value('task'),
                    'errors'      => $errors,
                    'maxlength'   => 250,
                    'placeholder' => 'Send the revised memorandum to the Registrar',
                ]) ?>

                <?= Ui::field('description', 'Detail', 'textarea', [
                    'value'     => $value('description'),
                    'errors'    => $errors,
                    'optional'  => true,
                    'rows'      => 4,
                    'maxlength' => 4000,
                    'hint'      => 'Background, who to copy, where the file is — enough that somebody else could pick it up.',
                ]) ?>

                <?= Ui::field('appointment_id', 'Arising from which meeting?', 'select', [
                    'value'   => $value('appointment_id', $prefill['appointment_id'] > 0 ? (string) $prefill['appointment_id'] : ''),
                    'errors'  => $errors,
                    'options' => $appointmentOptions,
                    'hint'    => 'Linking it means the task appears in the visitor\'s brief next time they are seen.',
                ]) ?>

                <?php if ($editing): ?>
                    <div class="divider"></div>

                    <div class="field-row field-row--2">
                        <?= Ui::field('status', 'Status', 'select', [
                            'value'   => $value('status', 'pending'),
                            'options' => [
                                'pending'     => 'Pending',
                                'in_progress' => 'In progress',
                                'completed'   => 'Completed',
                                'cancelled'   => 'No longer needed',
                            ],
                        ]) ?>

                        <?= Ui::field('status_note', 'Note about the change', 'text', [
                            'optional'  => true,
                            'maxlength' => 250,
                            'hint'      => 'Appended to the progress notes with your name and the date.',
                        ]) ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <div class="stack">
            <section class="card">
                <div class="card__head"><h2>Who and when</h2></div>
                <div class="card__body">
                    <?= Ui::field('assigned_to', 'Owner', 'select', [
                        'value'   => $value('assigned_to', (string) Auth::id()),
                        'errors'  => $errors,
                        'options' => array_reduce(
                            $users,
                            static function (array $carry, array $user): array {
                                $carry[$user['id']] = $user['first_name'] . ' ' . $user['last_name']
                                    . ' — ' . $user['role_name'];

                                return $carry;
                            },
                            []
                        ),
                        'hint'    => 'They are notified when the task is assigned to them.',
                    ]) ?>

                    <?= Ui::field('due_date', 'Due by', 'date', [
                        'required' => true,
                        'value'    => $value('due_date', Dates::addDays(Dates::today(), 7)),
                        'errors'   => $errors,
                    ]) ?>

                    <?= Ui::field('priority', 'Priority', 'select', [
                        'required' => true,
                        'value'    => $value('priority', 'normal'),
                        'errors'   => $errors,
                        'options'  => [
                            'low'    => 'Low — when there is time',
                            'normal' => 'Normal',
                            'high'   => 'High — before anything else this week',
                            'urgent' => 'Urgent — today',
                        ],
                    ]) ?>

                    <?= Ui::field('notes', 'Progress notes', 'textarea', [
                        'value'     => $value('notes'),
                        'errors'    => $errors,
                        'optional'  => true,
                        'rows'      => 3,
                        'maxlength' => 4000,
                    ]) ?>
                </div>
            </section>

            <div class="card">
                <div class="card__body">
                    <button type="submit" class="btn btn--primary btn--lg btn--block">
                        <?= Ui::icon('check') ?><span><?= $editing ? 'Save changes' : 'Create the follow-up' ?></span>
                    </button>
                    <a class="btn btn--ghost btn--block mt-2"
                       href="<?= Ui::e($editing ? Url::to('/follow-ups/' . $id) : Url::to('/follow-ups')) ?>">Cancel</a>
                </div>
            </div>
        </div>
    </div>
</form>
