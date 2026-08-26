<?php
/**
 * The appointment register.
 *
 * @var array $rows
 * @var array $meta
 * @var array $filters
 * @var array $query
 * @var array $categories
 * @var array $rooms
 * @var array $statuses
 * @var array $organisations
 * @var array $counts
 */

use App\Core\Auth;
use App\Core\Dates;
use App\Core\Url;
use App\Core\View;
use App\Support\Ui;

$currentStatus = is_array($filters['status'] ?? null) ? ($filters['status'][0] ?? '') : ($filters['status'] ?? '');
$activeFilters = array_filter($query, static fn ($v): bool => $v !== '' && $v !== null);
unset($activeFilters['page'], $activeFilters['sort']);
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([['label' => 'Appointments']]) ?>
        <h1>Appointments</h1>
        <p class="page-head__meta">
            <?= number_format($meta['total']) ?> record<?= $meta['total'] === 1 ? '' : 's' ?>
            <?php if ($activeFilters !== []): ?>
                matching your filters
            <?php else: ?>
                in the register
            <?php endif; ?>
        </p>
    </div>

    <div class="page-head__actions">
        <?php if (Auth::can('reports.export')): ?>
            <div class="dropdown">
                <button type="button" class="btn btn--secondary" data-dropdown-toggle aria-expanded="false">
                    <?= Ui::icon('download') ?><span>Export</span><?= Ui::icon('chevron-down') ?>
                </button>
                <div class="dropdown__panel">
                    <div class="dropdown__label">This view, with filters applied</div>
                    <a class="menu-item" href="<?= Ui::e(Url::to('/appointments/export', array_merge($query, ['format' => 'xlsx']))) ?>">
                        <?= Ui::icon('table') ?><span>Excel workbook (.xlsx)</span>
                    </a>
                    <a class="menu-item" href="<?= Ui::e(Url::to('/appointments/export', array_merge($query, ['format' => 'csv']))) ?>">
                        <?= Ui::icon('file-text') ?><span>Comma-separated values (.csv)</span>
                    </a>
                </div>
            </div>
        <?php endif; ?>

        <?php if (Auth::can('appointments.create')): ?>
            <a class="btn btn--primary" href="<?= Ui::e(Url::to('/appointments/new')) ?>">
                <?= Ui::icon('plus') ?><span>New appointment</span>
            </a>
        <?php endif; ?>
    </div>
</div>

<?= Ui::tabs([
    ['label' => 'All', 'href' => '/appointments', 'active' => $currentStatus === '' && empty($filters['upcoming']) && empty($filters['past'])],
    ['label' => 'Upcoming', 'href' => '/appointments?upcoming=1&status=confirmed', 'icon' => 'calendar-check',
     'active' => !empty($filters['upcoming']), 'count' => $counts['confirmed']],
    ['label' => 'Today', 'href' => '/appointments?date=' . Dates::today(), 'icon' => 'clock',
     'active' => ($filters['date'] ?? '') === Dates::today(), 'count' => $counts['today']],
    ['label' => 'Pending', 'href' => '/appointments?status=pending', 'icon' => 'inbox',
     'active' => $currentStatus === 'pending', 'count' => $counts['pending']],
    ['label' => 'Completed', 'href' => '/appointments?status=completed', 'icon' => 'check-circle',
     'active' => $currentStatus === 'completed'],
    ['label' => 'Cancelled', 'href' => '/appointments?status=cancelled', 'icon' => 'calendar-x',
     'active' => $currentStatus === 'cancelled'],
    ['label' => 'Past', 'href' => '/appointments?past=1', 'icon' => 'history', 'active' => !empty($filters['past'])],
]) ?>

<div class="card card--flush">
    <form class="toolbar" method="get" action="<?= Ui::e(Url::to('/appointments')) ?>">
        <div class="toolbar__search">
            <?= Ui::icon('search') ?>
            <label class="sr-only" for="filter-search">Search appointments</label>
            <input class="input" type="search" id="filter-search" name="search" data-autosubmit
                   value="<?= Ui::e($filters['search'] ?? '') ?>"
                   placeholder="Reference, name, organisation, purpose…">
        </div>

        <div class="toolbar__group">
            <label class="sr-only" for="filter-status">Status</label>
            <select class="select" id="filter-status" name="status" data-autosubmit>
                <option value="">Any status</option>
                <?php foreach ($statuses as $slug => $status): ?>
                    <option value="<?= Ui::e($slug) ?>" <?= $currentStatus === $slug ? 'selected' : '' ?>>
                        <?= Ui::e($status['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label class="sr-only" for="filter-category">Category</label>
            <select class="select" id="filter-category" name="category_id" data-autosubmit>
                <option value="">Any category</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?= (int) $category['id'] ?>"
                            <?= (string) ($filters['category_id'] ?? '') === (string) $category['id'] ? 'selected' : '' ?>>
                        <?= Ui::e($category['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label class="sr-only" for="filter-room">Room</label>
            <select class="select" id="filter-room" name="room_id" data-autosubmit>
                <option value="">Any room</option>
                <?php foreach ($rooms as $room): ?>
                    <option value="<?= (int) $room['id'] ?>"
                            <?= (string) ($filters['room_id'] ?? '') === (string) $room['id'] ? 'selected' : '' ?>>
                        <?= Ui::e($room['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label class="sr-only" for="filter-mode">Format</label>
            <select class="select" id="filter-mode" name="mode" data-autosubmit>
                <option value="">Any format</option>
                <option value="physical" <?= ($filters['mode'] ?? '') === 'physical' ? 'selected' : '' ?>>In person</option>
                <option value="virtual" <?= ($filters['mode'] ?? '') === 'virtual' ? 'selected' : '' ?>>Online</option>
                <option value="telephone" <?= ($filters['mode'] ?? '') === 'telephone' ? 'selected' : '' ?>>Telephone</option>
            </select>
        </div>

        <div class="toolbar__spacer"></div>

        <div class="toolbar__group">
            <label class="sr-only" for="filter-from">From</label>
            <input class="input" type="date" id="filter-from" name="from" data-autosubmit
                   value="<?= Ui::e($filters['from'] ?? '') ?>" title="From date">

            <label class="sr-only" for="filter-to">To</label>
            <input class="input" type="date" id="filter-to" name="to" data-autosubmit
                   value="<?= Ui::e($filters['to'] ?? '') ?>" title="To date">

            <label class="sr-only" for="filter-sort">Order</label>
            <select class="select" id="filter-sort" name="sort" data-autosubmit>
                <option value="date_desc" <?= ($filters['sort'] ?? 'date_desc') === 'date_desc' ? 'selected' : '' ?>>Newest first</option>
                <option value="date_asc" <?= ($filters['sort'] ?? '') === 'date_asc' ? 'selected' : '' ?>>Oldest first</option>
                <option value="created" <?= ($filters['sort'] ?? '') === 'created' ? 'selected' : '' ?>>Recently added</option>
                <option value="visitor" <?= ($filters['sort'] ?? '') === 'visitor' ? 'selected' : '' ?>>By visitor</option>
                <option value="priority" <?= ($filters['sort'] ?? '') === 'priority' ? 'selected' : '' ?>>By priority</option>
            </select>

            <noscript><button type="submit" class="btn btn--secondary btn--sm">Apply</button></noscript>
        </div>
    </form>

    <?php if ($activeFilters !== []): ?>
        <div class="filter-summary">
            <?= Ui::icon('filter') ?>
            <span>Filtered by</span>
            <?php foreach ($activeFilters as $key => $val): ?>
                <span class="chip"><?= Ui::e(str_replace('_id', '', str_replace('_', ' ', (string) $key))) ?>:
                    <strong><?= Ui::e((string) $val) ?></strong></span>
            <?php endforeach; ?>
            <a class="copy-btn ml-auto" href="<?= Ui::e(Url::to('/appointments')) ?>">
                <?= Ui::icon('close') ?><span>Clear all</span>
            </a>
        </div>
    <?php endif; ?>

    <?php if ($rows === []): ?>
        <?= Ui::empty(
            $activeFilters === [] ? 'No appointments yet' : 'Nothing matches those filters',
            $activeFilters === []
                ? 'Appointments will appear here as requests arrive through the public portal or are created by the office.'
                : 'Try widening the date range, or clearing a filter.',
            'calendar',
            $activeFilters === []
                ? (Auth::can('appointments.create')
                    ? '<a class="btn btn--primary btn--sm" href="' . Ui::e(Url::to('/appointments/new')) . '">'
                      . Ui::icon('plus') . '<span>Create the first one</span></a>'
                    : '')
                : '<a class="btn btn--secondary btn--sm" href="' . Ui::e(Url::to('/appointments')) . '">Clear the filters</a>'
        ) ?>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table table--responsive">
                <thead>
                    <tr>
                        <th>Visitor</th>
                        <th>When</th>
                        <th>Category</th>
                        <th>Where</th>
                        <th>Status</th>
                        <th><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    <?= View::partial('partials/appointment-rows', ['rows' => $rows, 'showActions' => true]) ?>
                </tbody>
            </table>
        </div>

        <?= Ui::pagination($meta, $query) ?>
    <?php endif; ?>
</div>
