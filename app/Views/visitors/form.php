<?php
/**
 * @var array|null $visitor
 * @var array      $errors
 * @var array      $old
 */

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Url;
use App\Support\Ui;

$editing = $visitor !== null;
$id      = $editing ? (int) $visitor['id'] : 0;

$value = static function (string $key, string $default = '') use ($old, $visitor): string {
    if (array_key_exists($key, $old)) {
        return (string) $old[$key];
    }

    if ($visitor !== null && array_key_exists($key, $visitor) && $visitor[$key] !== null) {
        return (string) $visitor[$key];
    }

    return $default;
};

$countries = ['Ghana', 'Nigeria', 'Togo', 'Côte d\'Ivoire', 'Burkina Faso', 'Kenya', 'South Africa',
    'United Kingdom', 'United States', 'Canada', 'China', 'India', 'Germany', 'Other'];
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs(array_filter([
            ['label' => 'Visitors', 'href' => '/visitors'],
            $editing ? ['label' => (string) $visitor['full_name'], 'href' => '/visitors/' . $id] : null,
            ['label' => $editing ? 'Edit' : 'Add a visitor'],
        ])) ?>
        <h1><?= $editing ? 'Edit visitor' : 'Add a visitor' ?></h1>
        <p class="page-head__meta">
            <?= $editing
                ? 'Changes here apply to every appointment linked to this person.'
                : 'The register keeps one record per person, so their history stays together.' ?>
        </p>
    </div>
</div>

<form method="post" action="<?= Ui::e($editing ? Url::to('/visitors/' . $id) : Url::to('/visitors')) ?>"
      data-loading data-guard>
    <?= Csrf::field() ?>

    <div class="grid grid--sidebar-right">
        <section class="card">
            <div class="card__head"><h2>Details</h2></div>

            <div class="card__body">
                <?= Ui::field('full_name', 'Full name', 'text', [
                    'required'  => true,
                    'value'     => $value('full_name'),
                    'errors'    => $errors,
                    'hint'      => 'Include the title they use — Dr, Prof., Hon., Rev.',
                    'maxlength' => 150,
                ]) ?>

                <div class="field-row field-row--2">
                    <?= Ui::field('email', 'Email address', 'email', [
                        'value'  => $value('email'),
                        'errors' => $errors,
                        'hint'   => 'Used for confirmations and reminders.',
                    ]) ?>

                    <?= Ui::field('phone', 'Telephone', 'tel', [
                        'value'  => $value('phone'),
                        'errors' => $errors,
                        'hint'   => 'A mobile number, for reminders by SMS.',
                    ]) ?>
                </div>

                <?= Ui::notice(
                    'An email address or a telephone number is required — without one the office has no way to '
                    . 'confirm an appointment.',
                    'info'
                ) ?>

                <div class="field-row field-row--2 mt-3">
                    <?= Ui::field('organization', 'Organisation', 'text', [
                        'value' => $value('organization'), 'errors' => $errors, 'optional' => true, 'maxlength' => 180,
                    ]) ?>
                    <?= Ui::field('position', 'Position or title', 'text', [
                        'value' => $value('position'), 'errors' => $errors, 'optional' => true, 'maxlength' => 150,
                    ]) ?>
                </div>

                <div class="field-row field-row--2">
                    <?= Ui::field('country', 'Country', 'select', [
                        'value'   => $value('country', 'Ghana'),
                        'errors'  => $errors,
                        'options' => array_combine($countries, $countries),
                    ]) ?>
                    <?= Ui::field('address', 'Address', 'text', [
                        'value' => $value('address'), 'errors' => $errors, 'optional' => true, 'maxlength' => 250,
                    ]) ?>
                </div>

                <?= Ui::field('notes', 'Standing notes', 'textarea', [
                    'value'    => $value('notes'),
                    'errors'   => $errors,
                    'optional' => true,
                    'rows'     => 4,
                    'maxlength'=> 4000,
                    'hint'     => 'Anything the office should remember every time — a preference, an accessibility '
                        . 'need, a sensitivity. Held internally.',
                ]) ?>
            </div>
        </section>

        <div class="stack">
            <section class="card">
                <div class="card__head"><h2>Classification</h2></div>
                <div class="card__body">
                    <?= Ui::field('visitor_type', 'Visitor type', 'select', [
                        'required' => true,
                        'value'    => $value('visitor_type', 'public'),
                        'errors'   => $errors,
                        'options'  => [
                            'public'       => 'Member of the public',
                            'staff'        => 'University staff',
                            'student'      => 'Student',
                            'organisation' => 'Organisation or company',
                            'government'   => 'Government or ministry',
                            'media'        => 'Media',
                            'partner'      => 'Partner institution',
                        ],
                        'hint'     => 'Used in reports and to group the register.',
                    ]) ?>

                    <div class="divider divider--soft"></div>

                    <?= Ui::switchField('is_vip', 'Priority visitor', $value('is_vip') === '1',
                        'Marked in listings and in the executive brief, so their requests stand out.') ?>

                    <?php if (Auth::can('visitors.manage')): ?>
                        <?= Ui::switchField('is_blacklisted', 'Block from online requests',
                            $value('is_blacklisted') === '1',
                            'Requests in this person\'s name through the public portal are refused and they are asked '
                            . 'to telephone the office. Use sparingly, and note the reason above.') ?>
                    <?php endif; ?>
                </div>
            </section>

            <div class="card">
                <div class="card__body">
                    <button type="submit" class="btn btn--primary btn--lg btn--block">
                        <?= Ui::icon('check') ?>
                        <span><?= $editing ? 'Save changes' : 'Add to the register' ?></span>
                    </button>
                    <a class="btn btn--ghost btn--block mt-2"
                       href="<?= Ui::e($editing ? Url::to('/visitors/' . $id) : Url::to('/visitors')) ?>">Cancel</a>
                </div>
            </div>
        </div>
    </div>
</form>
