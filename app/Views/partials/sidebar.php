<?php
/**
 * Primary navigation.
 *
 * The menu is assembled from the signed-in user's permissions, so a Secretary,
 * the Vice-Chancellor and an administrator each see only what they can actually
 * use — the same rules the controllers enforce.
 */

use App\Core\Auth;
use App\Core\Url;
use App\Services\AppointmentService;
use App\Services\FollowUpService;
use App\Support\Ui;

$counts = [];

try {
    $counts = AppointmentService::dashboardCounts();
} catch (\Throwable) {
    $counts = [];
}

$pending   = (int) ($counts['pending'] ?? 0) + (int) ($counts['info_requested'] ?? 0);
$followups = (int) ($counts['followups_due'] ?? 0);
$today     = (int) ($counts['today'] ?? 0);
$messages  = 0;

try {
    $messages = \App\Services\VisitorMessageService::unreadCount();
} catch (\Throwable) {
    $messages = 0;
}

/** @var array<int, array{label:string, items:array}> $groups */
$groups = [];

if (Auth::isVc()) {
    $groups[] = ['label' => 'Office of the Vice-Chancellor', 'items' => [
        ['Dashboard', '/executive', 'dashboard', null],
        ['Today\'s schedule', '/executive/today', 'calendar-check', $today > 0 ? $today : null],
        ['Calendar', '/calendar', 'calendar', null],
        ['Appointments', '/appointments', 'clipboard', null],
        ['Requests to approve', '/requests', 'inbox', $pending > 0 ? $pending : null],
    ]];

    $groups[] = ['label' => 'Follow through', 'items' => [
        ['Follow-ups', '/follow-ups', 'clipboard-check', $followups > 0 ? $followups : null],
        ['My availability', '/availability', 'calendar-clock', null],
        ['Reports', '/reports', 'bar-chart', null],
    ]];
} elseif (Auth::isStaff()) {
    $groups[] = ['label' => 'Appointments', 'items' => [
        ['My requests', '/my/appointments', 'clipboard', null],
        ['Request an appointment', '/my/appointments/new', 'calendar-plus', null],
    ]];
} else {
    // Secretary and administrator share the operational menu; individual items
    // are filtered by permission below.
    $groups[] = ['label' => 'Daily work', 'items' => [
        ['Dashboard', '/dashboard', 'dashboard', null, 'dashboard.view'],
        ['Requests', '/requests', 'inbox', $pending > 0 ? $pending : null, 'appointments.view'],
        ['Visitor messages', '/messages', 'mail', $messages > 0 ? $messages : null, 'appointments.view'],
        ['Appointments', '/appointments', 'clipboard', null, 'appointments.view'],
        ['Calendar', '/calendar', 'calendar', null, 'calendar.view'],
        ['Check-in desk', '/checkin', 'scan', null, 'appointments.checkin'],
    ]];

    $groups[] = ['label' => 'People and places', 'items' => [
        ['Visitors', '/visitors', 'users', null, 'visitors.view'],
        ['Meeting rooms', '/rooms', 'door', null, 'rooms.view'],
    ]];

    $groups[] = ['label' => 'The diary', 'items' => [
        ['Availability', '/availability', 'calendar-clock', null, 'availability.view'],
        ['Recurring meetings', '/recurring', 'refresh', null, 'recurring.manage'],
        ['Waiting list', '/waiting-list', 'hourglass', ($counts['waiting_list'] ?? 0) > 0 ? (int) $counts['waiting_list'] : null, 'waitlist.manage'],
    ]];

    $groups[] = ['label' => 'Follow through', 'items' => [
        ['Follow-ups', '/follow-ups', 'clipboard-check', $followups > 0 ? $followups : null, 'followups.view'],
        ['Notifications', '/notifications', 'bell', null, 'notifications.view'],
        ['Reports', '/reports', 'bar-chart', null, 'reports.view'],
    ]];

    $adminItems = [
        ['Users', '/admin/users', 'user-check', null, 'users.view'],
        ['Roles and permissions', '/admin/roles', 'shield-check', null, 'roles.manage'],
        ['Categories', '/admin/categories', 'list', null, 'categories.manage'],
        ['Departments', '/admin/departments', 'landmark', null, 'departments.manage'],
        ['Message templates', '/admin/templates', 'mail', null, 'templates.manage'],
        ['Activity log', '/admin/audit', 'history', null, 'audit.view'],
        ['Backups', '/admin/backups', 'database', null, 'backup.manage'],
        ['Settings', '/admin/settings', 'settings', null, 'settings.manage'],
    ];

    $groups[] = ['label' => 'Administration', 'items' => $adminItems];
}

$logo = $logoUrl ?? null;

// The single action the office reaches for most often, given the head of the
// menu. Staff request rather than schedule, so theirs points at the form.
$primaryAction = null;

if (Auth::isOffice() || Auth::can('appointments.create')) {
    $primaryAction = ['New appointment', '/appointments/new'];
} elseif (Auth::isStaff()) {
    $primaryAction = ['Request an appointment', '/my/appointments/new'];
}
?>
<aside class="sidebar" data-sidebar aria-label="Main navigation">
    <div class="sidebar__brand">
        <span class="brandmark">
            <?php if ($logo !== null): ?>
                <img src="<?= Ui::e($logo) ?>" alt="">
            <?php else: ?>
                VVU
            <?php endif; ?>
        </span>
        <span class="sidebar__brand-text">
            <span class="name"><?= Ui::e($universityName ?? 'Valley View University') ?></span>
            <span class="office"><?= Ui::e($officeName ?? 'Office of the Vice-Chancellor') ?></span>
        </span>
    </div>

    <?php if ($primaryAction !== null): ?>
        <div class="sidebar__action">
            <a class="btn btn--primary" href="<?= Ui::e(Url::to($primaryAction[1])) ?>">
                <?= Ui::icon('plus') ?><span><?= Ui::e($primaryAction[0]) ?></span>
            </a>
        </div>
    <?php endif; ?>

    <nav class="sidebar__nav">
        <?php foreach ($groups as $group): ?>
            <?php
            $visible = array_filter(
                $group['items'],
                static fn (array $item): bool => !isset($item[4]) || Auth::can($item[4])
            );
            ?>
            <?php if ($visible === []) { continue; } ?>

            <div class="nav-group">
                <div class="nav-group__label"><?= Ui::e($group['label']) ?></div>

                <?php foreach ($visible as [$label, $path, $iconName, $count]): ?>
                    <a class="nav-item<?= Url::isActive($path) ? ' is-active' : '' ?>"
                       href="<?= Ui::e(Url::to($path)) ?>"
                       data-label="<?= Ui::e($label) ?>"
                       <?= Url::isActive($path) ? 'aria-current="page"' : '' ?>>
                        <?= Ui::icon($iconName) ?>
                        <span><?= Ui::e($label) ?></span>
                        <?php if ($count !== null): ?>
                            <span class="nav-item__count<?= $count > 0 && in_array($label, ['Requests', 'Requests to approve', 'Follow-ups', 'Visitor messages'], true) ? ' nav-item__count--alert' : '' ?>">
                                <?= (int) $count ?>
                            </span>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    </nav>

    <div class="sidebar__foot">
        <?= Ui::e($appName ?? 'EAMS') ?><br>
        <a href="<?= Ui::e(Url::to('/appointment')) ?>" target="_blank" rel="noopener">
            Public portal <?= Ui::icon('external') ?>
        </a>
    </div>
</aside>
