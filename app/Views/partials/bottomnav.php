<?php
/**
 * Bottom navigation, shown on handsets only.
 *
 * The four destinations each role actually works from, within reach of one
 * thumb, with the complete menu still available behind "More" — which opens
 * the same drawer as the top bar's toggle.
 */

use App\Core\Auth;
use App\Core\Url;
use App\Services\AppointmentService;
use App\Support\Ui;

$counts = [];

try {
    $counts = AppointmentService::dashboardCounts();
} catch (\Throwable) {
    $counts = [];
}

$pending   = (int) ($counts['pending'] ?? 0) + (int) ($counts['info_requested'] ?? 0);
$followups = (int) ($counts['followups_due'] ?? 0);

/** @var array<int, array{0:string, 1:string, 2:string, 3:int|null}> $items */
$items = [];

if (Auth::isVc()) {
    $items = [
        ['Dashboard', '/executive', 'dashboard', null],
        ['Today', '/executive/today', 'calendar-check', null],
        ['Calendar', '/calendar', 'calendar', null],
        ['Follow-ups', '/follow-ups', 'clipboard-check', $followups > 0 ? $followups : null],
    ];
} elseif (Auth::isStaff()) {
    $items = [
        ['My requests', '/my/appointments', 'clipboard', null],
        ['Request', '/my/appointments/new', 'calendar-plus', null],
        ['Notifications', '/notifications', 'bell', null],
    ];
} else {
    $candidates = [
        ['Dashboard', '/dashboard', 'dashboard', null, 'dashboard.view'],
        ['Requests', '/requests', 'inbox', $pending > 0 ? $pending : null, 'appointments.view'],
        ['Calendar', '/calendar', 'calendar', null, 'calendar.view'],
        ['Check-in', '/checkin', 'scan', null, 'appointments.checkin'],
        ['Visitors', '/visitors', 'users', null, 'visitors.view'],
    ];

    foreach ($candidates as [$label, $path, $iconName, $count, $permission]) {
        if (Auth::can($permission)) {
            $items[] = [$label, $path, $iconName, $count];
        }

        if (count($items) === 4) {
            break;
        }
    }
}
?>
<nav class="bottomnav" aria-label="Primary">
    <?php foreach ($items as [$label, $path, $iconName, $count]): ?>
        <a class="bottomnav__item<?= Url::isActive($path) ? ' is-active' : '' ?>"
           href="<?= Ui::e(Url::to($path)) ?>"
           <?= Url::isActive($path) ? 'aria-current="page"' : '' ?>>
            <?= Ui::icon($iconName) ?>
            <span class="bottomnav__label"><?= Ui::e($label) ?></span>
            <?php if ($count !== null && $count > 0): ?>
                <span class="bottomnav__count"><?= $count > 9 ? '9+' : (int) $count ?></span>
            <?php endif; ?>
        </a>
    <?php endforeach; ?>

    <button type="button" class="bottomnav__item" data-sidebar-toggle
            aria-expanded="false" aria-label="Open the full menu">
        <?= Ui::icon('menu') ?>
        <span class="bottomnav__label">More</span>
    </button>
</nav>
