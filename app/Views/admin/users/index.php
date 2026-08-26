<?php
/**
 * @var array $rows
 * @var array $meta
 * @var array $filters
 * @var array $query
 * @var array $roles
 * @var array $departments
 * @var array $summary
 */

use App\Core\Auth;
use App\Core\Dates;
use App\Core\Url;
use App\Support\Ui;
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([
            ['label' => 'Administration', 'href' => '/admin'],
            ['label' => 'Users'],
        ]) ?>
        <h1>Users</h1>
        <p class="page-head__meta">
            <?= (int) ($summary['active'] ?? 0) ?> active
            <?php if ((int) ($summary['suspended'] ?? 0) > 0): ?>
                <span class="dot-sep">·</span><?= (int) $summary['suspended'] ?> suspended
            <?php endif; ?>
            <?php if ((int) ($summary['locked'] ?? 0) > 0): ?>
                <span class="dot-sep">·</span>
                <strong style="color:var(--warn)"><?= (int) $summary['locked'] ?> locked out</strong>
            <?php endif; ?>
        </p>
    </div>

    <div class="page-head__actions">
        <a class="btn btn--secondary" href="<?= Ui::e(Url::to('/admin/sign-in-activity')) ?>">
            <?= Ui::icon('history') ?><span>Sign-in activity</span>
        </a>
        <?php if (Auth::can('users.manage')): ?>
            <a class="btn btn--primary" href="<?= Ui::e(Url::to('/admin/users/new')) ?>">
                <?= Ui::icon('user-plus') ?><span>Add a user</span>
            </a>
        <?php endif; ?>
    </div>
</div>

<?php if ((int) ($summary['demo'] ?? 0) > 0): ?>
    <div class="mb-3">
        <?= Ui::notice(
            (int) $summary['demo'] . ' demonstration account(s) are active. They share a published password and are '
            . 'listed on the sign-in page. Remove them before the system carries real business.',
            'warn',
            'Demonstration accounts are still present'
        ) ?>
    </div>
<?php endif; ?>

<div class="card card--flush">
    <form class="toolbar" method="get" action="<?= Ui::e(Url::to('/admin/users')) ?>">
        <div class="toolbar__search">
            <?= Ui::icon('search') ?>
            <label class="sr-only" for="u-search">Search users</label>
            <input class="input" type="search" id="u-search" name="search" data-autosubmit
                   value="<?= Ui::e($filters['search'] ?? '') ?>" placeholder="Name, email or job title…">
        </div>

        <div class="toolbar__group">
            <label class="sr-only" for="u-role">Role</label>
            <select class="select" id="u-role" name="role_id" data-autosubmit>
                <option value="">Any role</option>
                <?php foreach ($roles as $role): ?>
                    <option value="<?= (int) $role['id'] ?>"
                            <?= (string) ($filters['role_id'] ?? '') === (string) $role['id'] ? 'selected' : '' ?>>
                        <?= Ui::e($role['name']) ?> (<?= (int) $role['user_count'] ?>)
                    </option>
                <?php endforeach; ?>
            </select>

            <label class="sr-only" for="u-status">Status</label>
            <select class="select" id="u-status" name="status" data-autosubmit>
                <option value="">Any status</option>
                <option value="active" <?= ($filters['status'] ?? '') === 'active' ? 'selected' : '' ?>>Active</option>
                <option value="suspended" <?= ($filters['status'] ?? '') === 'suspended' ? 'selected' : '' ?>>Suspended</option>
                <option value="invited" <?= ($filters['status'] ?? '') === 'invited' ? 'selected' : '' ?>>Invited</option>
            </select>

            <label class="sr-only" for="u-dept">Department</label>
            <select class="select" id="u-dept" name="department_id" data-autosubmit>
                <option value="">Any department</option>
                <?php foreach ($departments as $department): ?>
                    <option value="<?= (int) $department['id'] ?>"
                            <?= (string) ($filters['department_id'] ?? '') === (string) $department['id'] ? 'selected' : '' ?>>
                        <?= Ui::e($department['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
    </form>

    <?php if ($rows === []): ?>
        <?= Ui::empty('No users match those filters', 'Try clearing a filter.', 'users',
            '<a class="btn btn--secondary btn--sm" href="' . Ui::e(Url::to('/admin/users')) . '">Clear the filters</a>') ?>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table table--responsive">
                <thead>
                    <tr>
                        <th>User</th><th>Role</th><th>Department</th>
                        <th>Last sign-in</th><th>Status</th>
                        <th><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $row): ?>
                    <?php
                    $locked = $row['locked_until'] !== null && (string) $row['locked_until'] > Dates::utcStamp();
                    $isMe   = (int) $row['id'] === Auth::id();
                    ?>
                    <tr data-href="<?= Ui::e(Url::to('/admin/users/' . (int) $row['id'])) ?>"
                        class="<?= $locked ? 'is-urgent' : '' ?><?= (string) $row['status'] === 'suspended' ? ' is-muted' : '' ?>">
                        <td class="is-stacked" data-label="User">
                            <?= Ui::person(
                                trim($row['first_name'] . ' ' . $row['last_name']),
                                (string) $row['email'],
                                'sm'
                            ) ?>
                            <div class="row gap-1 mt-1">
                                <?php if ($isMe): ?><?= Ui::badge('You', 'navy') ?><?php endif; ?>
                                <?php if ((int) $row['is_demo'] === 1): ?><?= Ui::badge('Demo', 'gold') ?><?php endif; ?>
                                <?php if ((int) $row['two_factor_enabled'] === 1): ?>
                                    <?= Ui::badge('2FA', 'ok', 'shield-check') ?>
                                <?php endif; ?>
                                <?php if ((int) $row['must_change_password'] === 1): ?>
                                    <?= Ui::badge('Must change password', 'warn') ?>
                                <?php endif; ?>
                            </div>
                        </td>

                        <td data-label="Role">
                            <?= Ui::e($row['role_name']) ?>
                            <?php if (!empty($row['job_title'])): ?>
                                <span class="cell-sub"><?= Ui::e($row['job_title']) ?></span>
                            <?php endif; ?>
                        </td>

                        <td data-label="Department"><?= Ui::e($row['department_name'] ?? '—') ?></td>

                        <td data-label="Last sign-in">
                            <?php if ($row['last_login_at'] === null): ?>
                                <span class="muted">Never</span>
                            <?php else: ?>
                                <span class="cell-primary"><?= Ui::e(Dates::relative((string) $row['last_login_at'])) ?></span>
                                <span class="cell-sub"><?= Ui::e($row['last_login_ip'] ?? '') ?></span>
                            <?php endif; ?>
                        </td>

                        <td data-label="Status">
                            <?= Ui::status((string) $row['status'], ucfirst((string) $row['status'])) ?>
                            <?php if ($locked): ?>
                                <span class="cell-sub" style="color:var(--danger)">
                                    Locked until <?= Ui::e(Dates::humanStamp((string) $row['locked_until'])) ?>
                                </span>
                            <?php endif; ?>
                        </td>

                        <td class="is-actions" data-label="">
                            <div class="row-actions">
                                <a class="icon-btn" href="<?= Ui::e(Url::to('/admin/users/' . (int) $row['id'])) ?>"
                                   title="Open" aria-label="Open"><?= Ui::icon('eye') ?></a>
                                <?php if (Auth::can('users.manage')): ?>
                                    <a class="icon-btn" href="<?= Ui::e(Url::to('/admin/users/' . (int) $row['id'] . '/edit')) ?>"
                                       title="Edit" aria-label="Edit"><?= Ui::icon('edit') ?></a>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?= Ui::pagination($meta, $query) ?>
    <?php endif; ?>
</div>
