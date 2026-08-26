<?php
/**
 * The shared filter bar for every report.
 *
 * @var array  $filters
 * @var array  $options
 * @var string $action
 */

use App\Core\Url;
use App\Support\Ui;
?>
<form class="toolbar" method="get" action="<?= Ui::e(Url::to($action)) ?>">
    <div class="toolbar__group">
        <label class="sr-only" for="rp-from">From</label>
        <input class="input" type="date" id="rp-from" name="from" value="<?= Ui::e($filters['from'] ?? '') ?>"
               data-autosubmit title="From date">

        <span class="small muted">to</span>

        <label class="sr-only" for="rp-to">To</label>
        <input class="input" type="date" id="rp-to" name="to" value="<?= Ui::e($filters['to'] ?? '') ?>"
               data-autosubmit title="To date">
    </div>

    <div class="toolbar__group">
        <label class="sr-only" for="rp-category">Category</label>
        <select class="select" id="rp-category" name="category_id" data-autosubmit>
            <option value="">All categories</option>
            <?php foreach ($options['categories'] as $category): ?>
                <option value="<?= (int) $category['id'] ?>"
                        <?= (string) ($filters['category_id'] ?? '') === (string) $category['id'] ? 'selected' : '' ?>>
                    <?= Ui::e($category['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <label class="sr-only" for="rp-room">Room</label>
        <select class="select" id="rp-room" name="room_id" data-autosubmit>
            <option value="">All rooms</option>
            <?php foreach ($options['rooms'] as $room): ?>
                <option value="<?= (int) $room['id'] ?>"
                        <?= (string) ($filters['room_id'] ?? '') === (string) $room['id'] ? 'selected' : '' ?>>
                    <?= Ui::e($room['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <label class="sr-only" for="rp-status">Status</label>
        <select class="select" id="rp-status" name="status" data-autosubmit>
            <option value="">All statuses</option>
            <?php foreach ($options['statuses'] as $status): ?>
                <option value="<?= Ui::e($status['slug']) ?>"
                        <?= ($filters['status'] ?? '') === $status['slug'] ? 'selected' : '' ?>>
                    <?= Ui::e($status['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="toolbar__spacer"></div>

    <div class="toolbar__group">
        <?php
        $today = \App\Core\Dates::today();
        $quick = [
            'This month'   => [\App\Core\Dates::startOfMonth($today), \App\Core\Dates::endOfMonth($today)],
            'Last 90 days' => [\App\Core\Dates::addDays($today, -90), $today],
            'This year'    => [substr($today, 0, 4) . '-01-01', substr($today, 0, 4) . '-12-31'],
        ];
        ?>
        <?php foreach ($quick as $label => [$qFrom, $qTo]): ?>
            <a class="btn btn--ghost btn--sm<?= ($filters['from'] ?? '') === $qFrom && ($filters['to'] ?? '') === $qTo ? ' btn--secondary' : '' ?>"
               href="<?= Ui::e(Url::to($action, ['from' => $qFrom, 'to' => $qTo])) ?>">
                <?= Ui::e($label) ?>
            </a>
        <?php endforeach; ?>
    </div>
</form>
