<?php
/** @var array $rows */

use App\Core\Csrf;
use App\Core\Url;
use App\Support\Ui;
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([
            ['label' => 'Administration', 'href' => '/admin'],
            ['label' => 'Departments'],
        ]) ?>
        <h1>Departments</h1>
        <p class="page-head__meta">
            Faculties, schools and directorates. Used to place staff accounts and to group figures in reports.
        </p>
    </div>
</div>

<div class="grid grid--sidebar-right">
    <div class="card card--flush">
        <div class="card__head">
            <h2>Departments</h2>
            <span class="small muted"><?= count($rows) ?></span>
        </div>

        <?php if ($rows === []): ?>
            <?= Ui::empty('No departments yet', 'Add the faculties and directorates of the University.', 'landmark') ?>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table table--responsive">
                    <thead>
                        <tr><th>Department</th><th>Head</th><th>Contact</th>
                            <th class="is-numeric">Staff</th><th>Status</th><th></th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr class="<?= (int) $row['is_active'] === 0 ? 'is-muted' : '' ?>">
                            <td class="is-stacked" data-label="Department">
                                <span class="cell-primary"><?= Ui::e($row['name']) ?></span>
                                <?php if (!empty($row['code'])): ?>
                                    <span class="cell-sub mono"><?= Ui::e($row['code']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td data-label="Head"><?= Ui::e($row['head_name'] ?? '—') ?></td>
                            <td data-label="Contact">
                                <?php if (!empty($row['email'])): ?>
                                    <a class="small" href="mailto:<?= Ui::e($row['email']) ?>"><?= Ui::e($row['email']) ?></a>
                                <?php endif; ?>
                                <?php if (!empty($row['phone'])): ?>
                                    <span class="cell-sub"><?= Ui::e($row['phone']) ?></span>
                                <?php endif; ?>
                                <?php if (empty($row['email']) && empty($row['phone'])): ?>
                                    <span class="muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="is-numeric" data-label="Staff"><?= (int) $row['user_count'] ?></td>
                            <td data-label="Status">
                                <?= (int) $row['is_active'] === 1
                                    ? Ui::status('confirmed', 'Active')
                                    : Ui::status('cancelled', 'Switched off') ?>
                            </td>
                            <td class="is-actions" data-label="">
                                <div class="row-actions">
                                    <button type="button" class="icon-btn" title="Edit" aria-label="Edit"
                                            data-edit-department="<?= Ui::e(json_encode([
                                                'id'        => (int) $row['id'],
                                                'name'      => $row['name'],
                                                'code'      => $row['code'],
                                                'head_name' => $row['head_name'],
                                                'email'     => $row['email'],
                                                'phone'     => $row['phone'],
                                                'is_active' => (int) $row['is_active'],
                                            ])) ?>">
                                        <?= Ui::icon('edit') ?>
                                    </button>

                                    <form method="post"
                                          action="<?= Ui::e(Url::to('/admin/departments/' . (int) $row['id'] . '/delete')) ?>"
                                          onsubmit="return confirm('Remove this department?')">
                                        <?= Csrf::field() ?>
                                        <button type="submit" class="icon-btn" title="Remove" aria-label="Remove">
                                            <?= Ui::icon('trash') ?>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <form class="card" method="post" action="<?= Ui::e(Url::to('/admin/departments')) ?>"
          id="department-form" data-loading>
        <?= Csrf::field() ?>

        <div class="card__head"><h2 id="department-form-title">Add a department</h2></div>

        <div class="card__body">
            <?= Ui::field('name', 'Name', 'text', [
                'required' => true, 'errors' => $errors ?? [], 'maxlength' => 150,
                'attributes' => ['id' => 'department-name'],
            ]) ?>

            <?= Ui::field('code', 'Short code', 'text', [
                'optional' => true, 'errors' => $errors ?? [], 'maxlength' => 30,
                'attributes' => ['id' => 'department-code'],
            ]) ?>

            <?= Ui::field('head_name', 'Head of department', 'text', [
                'optional' => true, 'errors' => $errors ?? [], 'maxlength' => 150,
                'attributes' => ['id' => 'department-head'],
            ]) ?>

            <?= Ui::field('email', 'Email address', 'email', [
                'optional' => true, 'errors' => $errors ?? [],
                'attributes' => ['id' => 'department-email'],
            ]) ?>

            <?= Ui::field('phone', 'Telephone', 'tel', [
                'optional' => true, 'errors' => $errors ?? [],
                'attributes' => ['id' => 'department-phone'],
            ]) ?>

            <div id="department-active" class="hidden">
                <?= Ui::switchField('is_active', 'Active', true) ?>
            </div>
        </div>

        <div class="card__foot row">
            <button type="submit" class="btn btn--primary btn--block" id="department-submit">
                <?= Ui::icon('plus') ?><span>Add the department</span>
            </button>
            <button type="button" class="btn btn--ghost btn--block hidden" id="department-cancel">Cancel</button>
        </div>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('department-form');
    var title = document.getElementById('department-form-title');
    var submit = document.getElementById('department-submit');
    var cancel = document.getElementById('department-cancel');
    var activeBlock = document.getElementById('department-active');
    var baseAction = form.action;

    document.querySelectorAll('[data-edit-department]').forEach(function (button) {
        button.addEventListener('click', function () {
            var data = JSON.parse(button.dataset.editDepartment);

            form.action = baseAction + '/' + data.id;
            title.textContent = 'Edit "' + data.name + '"';
            submit.querySelector('span').textContent = 'Save the changes';
            cancel.classList.remove('hidden');
            activeBlock.classList.remove('hidden');

            document.getElementById('department-name').value = data.name || '';
            document.getElementById('department-code').value = data.code || '';
            document.getElementById('department-head').value = data.head_name || '';
            document.getElementById('department-email').value = data.email || '';
            document.getElementById('department-phone').value = data.phone || '';
            form.querySelector('[name="is_active"][type="checkbox"]').checked = data.is_active === 1;

            form.scrollIntoView({ behavior: 'smooth', block: 'center' });
        });
    });

    cancel.addEventListener('click', function () {
        form.reset();
        form.action = baseAction;
        title.textContent = 'Add a department';
        submit.querySelector('span').textContent = 'Add the department';
        cancel.classList.add('hidden');
        activeBlock.classList.add('hidden');
    });
});
</script>
