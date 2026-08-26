<?php
/**
 * @var array $roles
 * @var int   $totalPermissions
 * @var array $modules
 */

use App\Core\Auth;
use App\Core\Url;
use App\Support\Ui;
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([
            ['label' => 'Administration', 'href' => '/admin'],
            ['label' => 'Roles and permissions'],
        ]) ?>
        <h1>Roles and permissions</h1>
        <p class="page-head__meta">
            <?= count($roles) ?> roles across <?= $totalPermissions ?> permissions.
            What is ticked here is exactly what the system checks before allowing an action.
        </p>
    </div>
</div>

<div class="stack">
    <div class="grid grid--2">
        <?php foreach ($roles as $role): ?>
            <?php
            $isSuper = (string) $role['slug'] === Auth::ROLE_SUPER_ADMIN;
            $count   = $isSuper ? $totalPermissions : (int) $role['permission_count'];
            $percent = $totalPermissions > 0 ? round(($count / $totalPermissions) * 100) : 0;
            ?>
            <section class="card">
                <div class="card__head">
                    <div>
                        <h2 style="font-size:1rem"><?= Ui::e($role['name']) ?></h2>
                        <div class="card__head-note"><?= Ui::e($role['description'] ?? '') ?></div>
                    </div>
                    <?php if ($isSuper): ?>
                        <?= Ui::badge('All permissions', 'navy', 'shield-check') ?>
                    <?php endif; ?>
                </div>

                <div class="card__body">
                    <div class="facts mb-3">
                        <div class="fact">
                            <span class="fact__label">People with this role</span>
                            <span class="fact__value"><?= (int) $role['user_count'] ?></span>
                        </div>
                        <div class="fact">
                            <span class="fact__label">Permissions</span>
                            <span class="fact__value"><?= $count ?> of <?= $totalPermissions ?></span>
                        </div>
                    </div>

                    <span class="meter">
                        <span class="meter__fill <?= $percent > 80 ? 'meter__fill--gold' : '' ?>"
                              style="width:<?= $percent ?>%"></span>
                    </span>
                </div>

                <div class="card__foot row">
                    <a class="btn btn--secondary btn--sm" href="<?= Ui::e(Url::to('/admin/roles/' . (int) $role['id'])) ?>">
                        <?= Ui::icon($isSuper ? 'eye' : 'edit') ?>
                        <span><?= $isSuper ? 'See the permissions' : 'Edit the permissions' ?></span>
                    </a>
                    <a class="btn btn--ghost btn--sm ml-auto"
                       href="<?= Ui::e(Url::to('/admin/users', ['role_id' => (int) $role['id']])) ?>">
                        <?= Ui::icon('users') ?><span>See the people</span>
                    </a>
                </div>
            </section>
        <?php endforeach; ?>
    </div>

    <?= Ui::notice(
        'The Super Administrator role always holds every permission, including any added by a future upgrade. '
        . 'That is deliberate: it means the system can never be locked out of its own administration.',
        'info',
        'Why one role cannot be edited'
    ) ?>

    <section class="card card--flush">
        <div class="card__head">
            <div>
                <h2>What each permission controls</h2>
                <div class="card__head-note">
                    Grouped by the part of the system it governs.
                </div>
            </div>
        </div>

        <div class="card__body">
            <?php foreach ($modules as $module => $permissions): ?>
                <div class="mb-3">
                    <p class="eyebrow mb-2"><?= Ui::e($module) ?></p>
                    <div class="table-wrap">
                        <table class="table table--compact">
                            <tbody>
                            <?php foreach ($permissions as $permission): ?>
                                <tr>
                                    <td style="width:32%"><span class="mono small"><?= Ui::e($permission['slug']) ?></span></td>
                                    <td><?= Ui::e($permission['name']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
</div>
