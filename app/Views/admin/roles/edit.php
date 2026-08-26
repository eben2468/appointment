<?php
/**
 * @var array $role
 * @var array $modules
 * @var array $granted
 * @var bool  $isSuper
 * @var int   $userCount
 * @var array $users
 * @var array $errors
 */

use App\Core\Csrf;
use App\Core\Url;
use App\Support\Ui;

$id = (int) $role['id'];
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([
            ['label' => 'Administration', 'href' => '/admin'],
            ['label' => 'Roles', 'href' => '/admin/roles'],
            ['label' => (string) $role['name']],
        ]) ?>
        <h1><?= Ui::e($role['name']) ?></h1>
        <p class="page-head__meta">
            <?= (int) $userCount ?> person/people hold this role.
            <?= $isSuper ? 'This role always holds every permission.' : 'Changes take effect on their next page load.' ?>
        </p>
    </div>
</div>

<?php if ($isSuper): ?>
    <div class="mb-3">
        <?= Ui::notice(
            'The Super Administrator holds every permission, now and after any future upgrade. This is what '
            . 'guarantees somebody can always administer the system, so it cannot be edited. To limit what somebody '
            . 'can do, give them a different role instead.',
            'gold',
            'This role cannot be changed'
        ) ?>
    </div>
<?php endif; ?>

<form method="post" action="<?= Ui::e(Url::to('/admin/roles/' . $id)) ?>" data-loading data-guard>
    <?= Csrf::field() ?>

    <div class="grid grid--sidebar-right">
        <div class="stack">
            <?php if (!$isSuper): ?>
                <section class="card">
                    <div class="card__head"><h2>About this role</h2></div>
                    <div class="card__body">
                        <?= Ui::field('name', 'Role name', 'text', [
                            'required' => true, 'value' => (string) $role['name'], 'errors' => $errors,
                        ]) ?>
                        <?= Ui::field('description', 'Description', 'text', [
                            'value'    => (string) ($role['description'] ?? ''),
                            'errors'   => $errors,
                            'optional' => true,
                            'hint'     => 'Shown when an administrator assigns this role to somebody.',
                        ]) ?>
                    </div>
                </section>
            <?php endif; ?>

            <?php foreach ($modules as $module => $permissions): ?>
                <section class="card">
                    <div class="card__head">
                        <h2 style="font-size:.95rem"><?= Ui::e($module) ?></h2>
                        <?php if (!$isSuper): ?>
                            <button type="button" class="copy-btn" data-toggle-module="<?= Ui::e($module) ?>">
                                <span>Select all</span>
                            </button>
                        <?php endif; ?>
                    </div>

                    <div class="card__body">
                        <div class="grid grid--2" style="gap:.5rem 1.4rem">
                            <?php foreach ($permissions as $permission): ?>
                                <?php $isGranted = $isSuper || in_array((int) $permission['id'], $granted, true); ?>
                                <label class="check">
                                    <input type="checkbox" name="permissions[]" value="<?= (int) $permission['id'] ?>"
                                           data-module="<?= Ui::e($module) ?>"
                                           <?= $isGranted ? 'checked' : '' ?>
                                           <?= $isSuper ? 'disabled' : '' ?>>
                                    <span class="check__text">
                                        <span class="check__title"><?= Ui::e($permission['name']) ?></span>
                                        <span class="check__hint mono"><?= Ui::e($permission['slug']) ?></span>
                                    </span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </section>
            <?php endforeach; ?>
        </div>

        <div class="stack">
            <?php if (!$isSuper): ?>
                <div class="card">
                    <div class="card__body">
                        <button type="submit" class="btn btn--primary btn--lg btn--block">
                            <?= Ui::icon('check') ?><span>Save the permissions</span>
                        </button>
                        <a class="btn btn--ghost btn--block mt-2" href="<?= Ui::e(Url::to('/admin/roles')) ?>">Cancel</a>
                    </div>
                </div>
            <?php endif; ?>

            <section class="card">
                <div class="card__head"><h2>Who holds this role</h2></div>
                <div class="card__body card__body--tight">
                    <?php if ($users === []): ?>
                        <p class="small muted mb-0" style="padding:.4rem">Nobody has this role at the moment.</p>
                    <?php else: ?>
                        <?php foreach ($users as $user): ?>
                            <a class="row row--between small" style="color:inherit;padding:.35rem .4rem"
                               href="<?= Ui::e(Url::to('/admin/users/' . (int) $user['id'])) ?>">
                                <span><?= Ui::e(trim($user['first_name'] . ' ' . $user['last_name'])) ?></span>
                                <?= Ui::status((string) $user['status'], ucfirst((string) $user['status'])) ?>
                            </a>
                        <?php endforeach; ?>

                        <?php if ($userCount > count($users)): ?>
                            <a class="small" style="padding:.35rem .4rem;display:block"
                               href="<?= Ui::e(Url::to('/admin/users', ['role_id' => $id])) ?>">
                                and <?= $userCount - count($users) ?> more…
                            </a>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </section>

            <?= Ui::notice(
                'Permissions are checked on the server before every action, not merely used to hide buttons. '
                . 'Removing one takes effect immediately, even for somebody already signed in.',
                'info',
                'How this is enforced'
            ) ?>
        </div>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-toggle-module]').forEach(function (button) {
        button.addEventListener('click', function () {
            var module = button.dataset.toggleModule;
            var boxes = document.querySelectorAll('[data-module="' + module + '"]:not([disabled])');
            var allOn = Array.from(boxes).every(function (b) { return b.checked; });

            boxes.forEach(function (box) { box.checked = !allOn; });
            button.querySelector('span').textContent = allOn ? 'Select all' : 'Clear all';
        });
    });
});
</script>
