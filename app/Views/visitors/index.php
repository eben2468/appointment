<?php
/**
 * @var array $rows
 * @var array $meta
 * @var array $filters
 * @var array $query
 * @var array $organisations
 * @var array $summary
 */

use App\Core\Auth;
use App\Core\Dates;
use App\Core\Url;
use App\Support\Ui;

$types = [
    'public'       => 'Member of the public',
    'staff'        => 'University staff',
    'student'      => 'Student',
    'organisation' => 'Organisation',
    'government'   => 'Government',
    'media'        => 'Media',
    'partner'      => 'Partner institution',
];
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([['label' => 'Visitors']]) ?>
        <h1>Visitors</h1>
        <p class="page-head__meta">
            <?= number_format((int) ($summary['total'] ?? 0)) ?> people on the register
            <span class="dot-sep">·</span>
            <?= (int) ($summary['organisations'] ?? 0) ?> organisations
            <?php if ((int) ($summary['vip'] ?? 0) > 0): ?>
                <span class="dot-sep">·</span><?= (int) $summary['vip'] ?> marked priority
            <?php endif; ?>
        </p>
    </div>

    <div class="page-head__actions">
        <?php if (Auth::can('reports.export')): ?>
            <a class="btn btn--secondary" href="<?= Ui::e(Url::to('/visitors/export', $query)) ?>">
                <?= Ui::icon('download') ?><span>Export</span>
            </a>
        <?php endif; ?>
        <?php if (Auth::can('visitors.manage')): ?>
            <a class="btn btn--primary" href="<?= Ui::e(Url::to('/visitors/new')) ?>">
                <?= Ui::icon('user-plus') ?><span>Add visitor</span>
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="card card--flush">
    <form class="toolbar" method="get" action="<?= Ui::e(Url::to('/visitors')) ?>">
        <div class="toolbar__search">
            <?= Ui::icon('search') ?>
            <label class="sr-only" for="v-search">Search visitors</label>
            <input class="input" type="search" id="v-search" name="search" data-autosubmit
                   value="<?= Ui::e($filters['search'] ?? '') ?>"
                   placeholder="Name, email, telephone or organisation…">
        </div>

        <div class="toolbar__group">
            <label class="sr-only" for="v-type">Type</label>
            <select class="select" id="v-type" name="type" data-autosubmit>
                <option value="">Any type</option>
                <?php foreach ($types as $value => $label): ?>
                    <option value="<?= Ui::e($value) ?>" <?= ($filters['type'] ?? '') === $value ? 'selected' : '' ?>>
                        <?= Ui::e($label) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label class="sr-only" for="v-org">Organisation</label>
            <select class="select" id="v-org" name="organization" data-autosubmit>
                <option value="">Any organisation</option>
                <?php foreach ($organisations as $organisation): ?>
                    <option value="<?= Ui::e($organisation) ?>"
                            <?= ($filters['organization'] ?? '') === $organisation ? 'selected' : '' ?>>
                        <?= Ui::e(\App\Core\Str::limit($organisation, 38)) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="toolbar__spacer"></div>

        <div class="toolbar__group">
            <label class="check">
                <input type="checkbox" name="vip" value="1" data-autosubmit <?= !empty($filters['vip']) ? 'checked' : '' ?>>
                <span class="check__text"><span class="check__title">Priority only</span></span>
            </label>

            <label class="sr-only" for="v-sort">Order</label>
            <select class="select" id="v-sort" name="sort" data-autosubmit>
                <option value="recent" <?= ($filters['sort'] ?? 'recent') === 'recent' ? 'selected' : '' ?>>Recently added</option>
                <option value="name" <?= ($filters['sort'] ?? '') === 'name' ? 'selected' : '' ?>>By name</option>
                <option value="org" <?= ($filters['sort'] ?? '') === 'org' ? 'selected' : '' ?>>By organisation</option>
                <option value="busy" <?= ($filters['sort'] ?? '') === 'busy' ? 'selected' : '' ?>>Most appointments</option>
            </select>
        </div>
    </form>

    <?php if ($rows === []): ?>
        <?= Ui::empty(
            ($filters === []) ? 'The visitor register is empty' : 'No visitors match those filters',
            ($filters === [])
                ? 'People are added automatically when they request an appointment through the portal, '
                  . 'or you can add them here yourself.'
                : 'Try a different spelling, or clear the filters.',
            'users',
            ($filters === [] && Auth::can('visitors.manage'))
                ? '<a class="btn btn--primary btn--sm" href="' . Ui::e(Url::to('/visitors/new')) . '">'
                  . Ui::icon('user-plus') . '<span>Add the first visitor</span></a>'
                : '<a class="btn btn--secondary btn--sm" href="' . Ui::e(Url::to('/visitors')) . '">Clear the filters</a>'
        ) ?>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table table--responsive">
                <thead>
                    <tr>
                        <th>Visitor</th>
                        <th>Contact</th>
                        <th>Type</th>
                        <th class="is-numeric">Appointments</th>
                        <th>Last visit</th>
                        <th><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $row): ?>
                    <tr data-href="<?= Ui::e(Url::to('/visitors/' . (int) $row['id'])) ?>"
                        class="<?= (int) $row['is_blacklisted'] === 1 ? 'is-urgent' : ((int) $row['is_vip'] === 1 ? 'is-flagged' : '') ?>">
                        <td class="is-stacked" data-label="Visitor">
                            <?= Ui::person(
                                (string) $row['full_name'],
                                $row['organization'] ?: ($row['position'] ?? null),
                                'sm',
                                (int) $row['is_vip'] === 1
                            ) ?>
                            <?php if ((int) $row['is_blacklisted'] === 1): ?>
                                <div class="mt-1"><?= Ui::badge('Blocked', 'danger', 'ban') ?></div>
                            <?php endif; ?>
                        </td>

                        <td data-label="Contact">
                            <?php if (!empty($row['email'])): ?>
                                <a class="small" href="mailto:<?= Ui::e($row['email']) ?>"><?= Ui::e(\App\Core\Str::limit((string) $row['email'], 30)) ?></a>
                            <?php endif; ?>
                            <?php if (!empty($row['phone'])): ?>
                                <span class="cell-sub"><?= Ui::e($row['phone']) ?></span>
                            <?php endif; ?>
                            <?php if (empty($row['email']) && empty($row['phone'])): ?>
                                <span class="muted">No contact details</span>
                            <?php endif; ?>
                        </td>

                        <td data-label="Type">
                            <?= Ui::badge($types[$row['visitor_type']] ?? ucfirst((string) $row['visitor_type']), 'ghost') ?>
                        </td>

                        <td class="is-numeric" data-label="Appointments">
                            <span class="strong"><?= (int) $row['appointment_count'] ?></span>
                        </td>

                        <td data-label="Last visit">
                            <?= $row['last_visit_date'] === null
                                ? '<span class="muted">Never</span>'
                                : Ui::e(Dates::shortDate((string) $row['last_visit_date'])) ?>
                        </td>

                        <td class="is-actions" data-label="">
                            <div class="row-actions">
                                <a class="icon-btn" href="<?= Ui::e(Url::to('/visitors/' . (int) $row['id'])) ?>"
                                   title="Open record" aria-label="Open record"><?= Ui::icon('eye') ?></a>

                                <?php if (Auth::can('appointments.create')): ?>
                                    <a class="icon-btn"
                                       href="<?= Ui::e(Url::to('/appointments/new', ['visitor_id' => (int) $row['id']])) ?>"
                                       title="Book an appointment" aria-label="Book an appointment">
                                        <?= Ui::icon('calendar-plus') ?>
                                    </a>
                                <?php endif; ?>

                                <?php if (Auth::can('visitors.manage')): ?>
                                    <a class="icon-btn" href="<?= Ui::e(Url::to('/visitors/' . (int) $row['id'] . '/edit')) ?>"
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
