<?php
/**
 * @var array|null $user
 * @var array $roles
 * @var array $departments
 * @var array $errors
 * @var array $old
 */

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Url;
use App\Support\Ui;

$editing = $user !== null;
$id      = $editing ? (int) $user['id'] : 0;

$value = static function (string $key, string $default = '') use ($old, $user): string {
    if (array_key_exists($key, $old)) {
        return (string) $old[$key];
    }

    if ($user !== null && array_key_exists($key, $user) && $user[$key] !== null) {
        return (string) $user[$key];
    }

    return $default;
};

$myLevel = (int) (Auth::user()['role_level'] ?? 99);
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs(array_filter([
            ['label' => 'Administration', 'href' => '/admin'],
            ['label' => 'Users', 'href' => '/admin/users'],
            $editing ? ['label' => trim($user['first_name'] . ' ' . $user['last_name']), 'href' => '/admin/users/' . $id] : null,
            ['label' => $editing ? 'Edit' : 'Add a user'],
        ])) ?>
        <h1><?= $editing ? 'Edit user' : 'Add a user' ?></h1>
        <p class="page-head__meta">
            <?= $editing
                ? 'Changing a role takes effect the next time this person loads a page.'
                : 'A temporary password is generated. They will be made to change it when they first sign in.' ?>
        </p>
    </div>
</div>

<form method="post" action="<?= Ui::e($editing ? Url::to('/admin/users/' . $id) : Url::to('/admin/users')) ?>"
      data-loading data-guard>
    <?= Csrf::field() ?>

    <div class="grid grid--sidebar-right">
        <section class="card">
            <div class="card__head"><h2>Details</h2></div>

            <div class="card__body">
                <div class="field-row field-row--2">
                    <?= Ui::field('first_name', 'First name', 'text', [
                        'required' => true, 'value' => $value('first_name'), 'errors' => $errors,
                    ]) ?>
                    <?= Ui::field('last_name', 'Surname', 'text', [
                        'required' => true, 'value' => $value('last_name'), 'errors' => $errors,
                    ]) ?>
                </div>

                <?= Ui::field('email', 'Email address', 'email', [
                    'required' => true,
                    'value'    => $value('email'),
                    'errors'   => $errors,
                    'hint'     => 'Used to sign in, and for every notification the system sends them.',
                ]) ?>

                <div class="field-row field-row--2">
                    <?= Ui::field('username', 'Username', 'text', [
                        'value'    => $value('username'),
                        'errors'   => $errors,
                        'optional' => true,
                        'hint'     => 'An alternative to the email address at sign-in.',
                    ]) ?>
                    <?= Ui::field('phone', 'Telephone', 'tel', [
                        'value' => $value('phone'), 'errors' => $errors, 'optional' => true,
                    ]) ?>
                </div>

                <div class="field-row field-row--2">
                    <?= Ui::field('job_title', 'Job title', 'text', [
                        'value' => $value('job_title'), 'errors' => $errors, 'optional' => true,
                    ]) ?>
                    <?= Ui::field('department_id', 'Department', 'select', [
                        'value'   => $value('department_id'),
                        'errors'  => $errors,
                        'options' => ['' => 'Not stated'] + array_column($departments, 'name', 'id'),
                    ]) ?>
                </div>
            </div>
        </section>

        <div class="stack">
            <section class="card">
                <div class="card__head"><h2>Access</h2></div>
                <div class="card__body">
                    <div class="field<?= isset($errors['role_id']) ? ' is-invalid' : '' ?>">
                        <label class="field__label" for="role_id">Role <span class="req">*</span></label>
                        <p class="field__hint">
                            The role decides what this person can do. You cannot assign a role at or above your own.
                        </p>
                        <select class="select" id="role_id" name="role_id" required>
                            <?php foreach ($roles as $role): ?>
                                <?php
                                // The top administrator may assign anything; others only below themselves.
                                $allowed = $myLevel <= 10 || (int) $role['level'] > $myLevel;
                                ?>
                                <option value="<?= (int) $role['id'] ?>"
                                        <?= $value('role_id') === (string) $role['id'] ? 'selected' : '' ?>
                                        <?= $allowed ? '' : 'disabled' ?>>
                                    <?= Ui::e($role['name']) ?><?= $allowed ? '' : ' — above your level' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (isset($errors['role_id'])): ?>
                            <div class="field__error"><?= Ui::icon('alert-circle') ?><span><?= Ui::e($errors['role_id']) ?></span></div>
                        <?php endif; ?>
                    </div>

                    <?= Ui::field('status', 'Status', 'select', [
                        'required' => true,
                        'value'    => $value('status', 'active'),
                        'errors'   => $errors,
                        'options'  => [
                            'active'    => 'Active — may sign in',
                            'invited'   => 'Invited — account created, not yet used',
                            'suspended' => 'Suspended — cannot sign in',
                        ],
                    ]) ?>

                    <div class="divider divider--soft"></div>

                    <?= Ui::switchField('two_factor_enabled', 'Require two-step verification',
                        $value('two_factor_enabled') === '1',
                        'A one-time code is emailed to them at each sign-in.') ?>

                    <?php if (!$editing): ?>
                        <?= Ui::switchField('send_invitation', 'Email them their sign-in details', true,
                            'If you switch this off, the temporary password is shown to you once instead.') ?>
                    <?php endif; ?>
                </div>
            </section>

            <?php if ($editing): ?>
                <section class="card">
                    <div class="card__head"><h2>Role summary</h2></div>
                    <div class="card__body">
                        <?php foreach ($roles as $role): ?>
                            <?php if ((int) $role['id'] !== (int) $value('role_id')) { continue; } ?>
                            <p class="small subtle mb-2"><?= Ui::e($role['description'] ?? '') ?></p>
                            <a class="btn btn--secondary btn--sm btn--block"
                               href="<?= Ui::e(Url::to('/admin/roles/' . (int) $role['id'])) ?>">
                                <?= Ui::icon('shield-check') ?><span>See what this role may do</span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endif; ?>

            <div class="card">
                <div class="card__body">
                    <button type="submit" class="btn btn--primary btn--lg btn--block">
                        <?= Ui::icon('check') ?>
                        <span><?= $editing ? 'Save changes' : 'Create the account' ?></span>
                    </button>
                    <a class="btn btn--ghost btn--block mt-2"
                       href="<?= Ui::e($editing ? Url::to('/admin/users/' . $id) : Url::to('/admin/users')) ?>">Cancel</a>
                </div>
            </div>
        </div>
    </div>
</form>
