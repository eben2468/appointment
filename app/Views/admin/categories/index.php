<?php
/**
 * @var array $rows
 * @var int   $inUse
 * @var array $palette
 */

use App\Core\Csrf;
use App\Core\Url;
use App\Support\Ui;
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([
            ['label' => 'Administration', 'href' => '/admin'],
            ['label' => 'Categories'],
        ]) ?>
        <h1>Appointment categories</h1>
        <p class="page-head__meta">
            What visitors choose on the request form. The category sets the default meeting length and decides
            whether the appointment is treated as confidential.
        </p>
    </div>
</div>

<div class="grid grid--sidebar-right">
    <div class="card card--flush">
        <div class="card__head">
            <div>
                <h2>Categories</h2>
                <div class="card__head-note">
                    Drag to reorder — the order here is the order on the public form.
                </div>
            </div>
            <span class="small muted"><?= count($rows) ?> categories</span>
        </div>

        <?php if ($rows === []): ?>
            <?= Ui::empty('No categories yet', 'Add the subjects the office handles.', 'list') ?>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table table--responsive" id="category-table">
                    <thead>
                        <tr>
                            <th style="width:2rem"><span class="sr-only">Order</span></th>
                            <th>Category</th><th>Default length</th><th class="is-numeric">Appointments</th>
                            <th>Settings</th><th><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody data-sortable>
                    <?php foreach ($rows as $row): ?>
                        <tr data-id="<?= (int) $row['id'] ?>" class="<?= (int) $row['is_active'] === 0 ? 'is-muted' : '' ?>">
                            <td data-label="">
                                <span class="drag-handle" style="cursor:grab;color:var(--ink-300)" title="Drag to reorder">
                                    <?= Ui::icon('menu') ?>
                                </span>
                            </td>

                            <td class="is-stacked" data-label="Category">
                                <span class="row gap-1">
                                    <span class="swatch" style="background:<?= Ui::e($row['colour']) ?>"></span>
                                    <span class="cell-primary"><?= Ui::e($row['name']) ?></span>
                                </span>
                                <?php if (!empty($row['description'])): ?>
                                    <span class="cell-sub"><?= Ui::e($row['description']) ?></span>
                                <?php endif; ?>
                            </td>

                            <td data-label="Default length"><?= Ui::duration((int) $row['default_duration']) ?></td>

                            <td class="is-numeric" data-label="Appointments">
                                <span class="strong"><?= (int) $row['appointment_count'] ?></span>
                                <?php if ((int) $row['upcoming_count'] > 0): ?>
                                    <span class="cell-sub"><?= (int) $row['upcoming_count'] ?> upcoming</span>
                                <?php endif; ?>
                            </td>

                            <td data-label="Settings">
                                <div class="row gap-1">
                                    <?php if ((int) $row['is_confidential'] === 1): ?>
                                        <?= Ui::badge('Confidential', 'ghost', 'lock') ?>
                                    <?php endif; ?>
                                    <?php if ((int) $row['is_active'] === 0): ?>
                                        <?= Ui::badge('Switched off', 'warn') ?>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <td class="is-actions" data-label="">
                                <div class="row-actions">
                                    <button type="button" class="icon-btn" title="Edit" aria-label="Edit"
                                            data-edit-category="<?= Ui::e(json_encode([
                                                'id'                => (int) $row['id'],
                                                'name'              => $row['name'],
                                                'description'       => $row['description'],
                                                'colour'            => $row['colour'],
                                                'default_duration'  => (int) $row['default_duration'],
                                                'requires_approval' => (int) $row['requires_approval'],
                                                'is_confidential'   => (int) $row['is_confidential'],
                                                'is_active'         => (int) $row['is_active'],
                                            ])) ?>">
                                        <?= Ui::icon('edit') ?>
                                    </button>

                                    <form method="post"
                                          action="<?= Ui::e(Url::to('/admin/categories/' . (int) $row['id'] . '/delete')) ?>"
                                          onsubmit="return confirm('Remove this category? If appointments use it, it will be switched off instead.')">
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

    <div class="stack">
        <form class="card" method="post" action="<?= Ui::e(Url::to('/admin/categories')) ?>"
              id="category-form" data-loading>
            <?= Csrf::field() ?>
            <input type="hidden" name="_category_id" id="category-id" value="">

            <div class="card__head">
                <h2 id="category-form-title">Add a category</h2>
            </div>

            <div class="card__body">
                <?= Ui::field('name', 'Name', 'text', [
                    'required' => true, 'errors' => $errors ?? [], 'maxlength' => 120,
                    'attributes' => ['id' => 'category-name'],
                ]) ?>

                <?= Ui::field('description', 'Description', 'text', [
                    'optional' => true, 'errors' => $errors ?? [], 'maxlength' => 250,
                    'hint' => 'Shown as a hint on the public form.',
                    'attributes' => ['id' => 'category-description'],
                ]) ?>

                <div class="field">
                    <label class="field__label" for="category-colour">Colour</label>
                    <p class="field__hint">Used on the calendar and in reports.</p>
                    <select class="select" id="category-colour" name="colour" required>
                        <?php foreach ($palette as $hex => $label): ?>
                            <option value="<?= Ui::e($hex) ?>"><?= Ui::e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="row gap-1 mt-2" id="colour-preview"></div>
                </div>

                <?= Ui::field('default_duration', 'Default length', 'select', [
                    'required' => true,
                    'value'    => '30',
                    'options'  => [
                        15 => '15 minutes', 20 => '20 minutes', 30 => '30 minutes', 45 => '45 minutes',
                        60 => '1 hour', 90 => '1 hour 30 minutes', 120 => '2 hours',
                    ],
                    'hint' => 'Suggested when somebody picks this category.',
                    'attributes' => ['id' => 'category-duration'],
                ]) ?>

                <div class="divider divider--soft"></div>

                <?= Ui::switchField('requires_approval', 'Requires approval', true,
                    'Requests in this category always wait for the office to decide.') ?>

                <?= Ui::switchField('is_confidential', 'Confidential by default', false,
                    'Appointments in this category are marked private, so their details are hidden from staff '
                    . 'without the permission to see them.') ?>

                <div id="active-switch" class="hidden">
                    <?= Ui::switchField('is_active', 'Available on the request form', true) ?>
                </div>
            </div>

            <div class="card__foot row">
                <button type="submit" class="btn btn--primary btn--block" id="category-submit">
                    <?= Ui::icon('plus') ?><span>Add the category</span>
                </button>
                <button type="button" class="btn btn--ghost btn--block hidden" id="category-cancel">Cancel</button>
            </div>
        </form>

        <?= Ui::notice(
            'A category used by existing appointments is switched off rather than deleted, so past reports keep '
            . 'their figures and old records keep their label.',
            'info',
            'Removing a category'
        ) ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('category-form');
    var title = document.getElementById('category-form-title');
    var submit = document.getElementById('category-submit');
    var cancel = document.getElementById('category-cancel');
    var activeSwitch = document.getElementById('active-switch');
    var baseAction = form.action;

    // Show the chosen colour as a swatch.
    var colour = document.getElementById('category-colour');
    var preview = document.getElementById('colour-preview');

    function drawPreview() {
        preview.innerHTML = '<span class="swatch" style="width:22px;height:22px;background:'
            + colour.value + '"></span><span class="small muted">'
            + colour.options[colour.selectedIndex].text + '</span>';
    }

    colour.addEventListener('change', drawPreview);
    drawPreview();

    // Switch the form between "add" and "edit".
    document.querySelectorAll('[data-edit-category]').forEach(function (button) {
        button.addEventListener('click', function () {
            var data = JSON.parse(button.dataset.editCategory);

            form.action = baseAction + '/' + data.id;
            title.textContent = 'Edit "' + data.name + '"';
            submit.querySelector('span').textContent = 'Save the changes';
            cancel.classList.remove('hidden');
            activeSwitch.classList.remove('hidden');

            document.getElementById('category-name').value = data.name || '';
            document.getElementById('category-description').value = data.description || '';
            document.getElementById('category-duration').value = data.default_duration;
            colour.value = data.colour;
            drawPreview();

            form.querySelector('[name="requires_approval"][type="checkbox"]').checked = data.requires_approval === 1;
            form.querySelector('[name="is_confidential"][type="checkbox"]').checked = data.is_confidential === 1;
            form.querySelector('[name="is_active"][type="checkbox"]').checked = data.is_active === 1;

            form.scrollIntoView({ behavior: 'smooth', block: 'center' });
        });
    });

    cancel.addEventListener('click', function () {
        form.reset();
        form.action = baseAction;
        title.textContent = 'Add a category';
        submit.querySelector('span').textContent = 'Add the category';
        cancel.classList.add('hidden');
        activeSwitch.classList.add('hidden');
        drawPreview();
    });

    // Drag to reorder.
    var tbody = document.querySelector('[data-sortable]');
    if (!tbody) return;

    var dragged = null;

    tbody.querySelectorAll('tr').forEach(function (row) {
        var handle = row.querySelector('.drag-handle');
        if (!handle) return;

        handle.addEventListener('mousedown', function () { row.draggable = true; });
        row.addEventListener('dragstart', function () { dragged = row; row.style.opacity = '.4'; });

        row.addEventListener('dragend', async function () {
            row.style.opacity = '';
            row.draggable = false;

            var order = Array.from(tbody.querySelectorAll('tr')).map(function (r) { return r.dataset.id; });

            try {
                await window.EAMS.request('/admin/categories/reorder', {
                    method: 'POST', json: { order: order }
                });
                window.EAMS.Toast.success('New order saved.');
            } catch (error) {
                window.EAMS.Toast.error(error.message);
            }
        });

        row.addEventListener('dragover', function (event) {
            event.preventDefault();
            if (!dragged || dragged === row) return;

            var box = row.getBoundingClientRect();
            var after = (event.clientY - box.top) > (box.height / 2);
            tbody.insertBefore(dragged, after ? row.nextSibling : row);
        });
    });
});
</script>
