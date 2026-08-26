<?php
/**
 * Top bar: page context, global search, notifications, account menu.
 *
 * @var string $title
 */

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Dates;
use App\Core\Url;
use App\Services\NotificationService;
use App\Support\Ui;

$user   = Auth::user();
$unread = 0;

try {
    $unread = NotificationService::unreadCount();
} catch (\Throwable) {
    $unread = 0;
}
?>
<header class="topbar">
    <button type="button" class="topbar__toggle" data-sidebar-toggle
            aria-expanded="false" aria-controls="main-content" aria-label="Open the menu">
        <?= Ui::icon('menu') ?>
    </button>

    <div class="topbar__context">
        <span class="title"><?= Ui::e($title) ?></span>
        <span class="date"><?= Ui::e(Dates::now()->format('l, j F Y')) ?></span>
    </div>

    <div class="topbar__spacer"></div>

    <?php if (Auth::can('appointments.view')): ?>
        <div class="global-search">
            <?= Ui::icon('search') ?>
            <label class="sr-only" for="global-search-input">Search appointments, visitors and organisations</label>
            <input type="search" id="global-search-input" data-global-search autocomplete="off"
                   placeholder="Search reference, name, organisation…">
            <kbd>/</kbd>
        </div>
    <?php endif; ?>

    <div class="topbar__actions">
        <?php // The menu carries "New appointment"; the desk action belongs here. ?>
        <?php if (Auth::can('appointments.checkin')): ?>
            <a class="btn btn--primary btn--sm" href="<?= Ui::e(Url::to('/checkin')) ?>">
                <?= Ui::icon('scan') ?><span>Check in a visitor</span>
            </a>
        <?php elseif (Auth::isOffice()): ?>
            <a class="btn btn--primary btn--sm" href="<?= Ui::e(Url::to('/appointments/new')) ?>">
                <?= Ui::icon('plus') ?><span>New appointment</span>
            </a>
        <?php endif; ?>

        <div class="dropdown">
            <button type="button" class="icon-btn" data-dropdown-toggle
                    data-dropdown-load="/notifications/recent"
                    aria-expanded="false" aria-haspopup="true"
                    aria-label="Notifications<?= $unread > 0 ? ', ' . $unread . ' unread' : '' ?>">
                <?= Ui::icon('bell') ?>
                <?php if ($unread > 0): ?>
                    <span class="icon-btn__dot"><?= $unread > 9 ? '9+' : $unread ?></span>
                <?php endif; ?>
            </button>

            <div class="dropdown__panel dropdown__panel--wide">
                <div class="dropdown__header row row--between">
                    <strong class="small">Notifications</strong>
                    <?php if ($unread > 0): ?>
                        <button type="button" class="copy-btn" data-mark-all-read>
                            <span>Mark all read</span>
                        </button>
                    <?php endif; ?>
                </div>

                <div class="scroll-y scroll-y--md" data-dropdown-body>
                    <div class="skeleton-row">
                        <div class="skeleton skeleton--avatar"></div>
                        <div class="flex-1">
                            <div class="skeleton skeleton--line mb-1"></div>
                            <div class="skeleton skeleton--line-short"></div>
                        </div>
                    </div>
                </div>

                <div class="menu-divider"></div>
                <a class="menu-item" href="<?= Ui::e(Url::to('/notifications')) ?>">
                    <?= Ui::icon('inbox') ?><span>See all notifications</span>
                </a>
            </div>
        </div>

        <div class="dropdown">
            <button type="button" class="user-chip" data-dropdown-toggle aria-expanded="false" aria-haspopup="true">
                <?= Ui::avatar(Auth::name(), '', Auth::isVc() ? 'solid' : '') ?>
                <span class="user-chip__text">
                    <span class="user-chip__name"><?= Ui::e(Auth::name()) ?></span>
                    <span class="user-chip__role"><?= Ui::e($user['role_name'] ?? '') ?></span>
                </span>
                <?= Ui::icon('chevron-down') ?>
            </button>

            <div class="dropdown__panel">
                <div class="dropdown__header">
                    <div class="small strong"><?= Ui::e(Auth::name()) ?></div>
                    <div class="tiny muted"><?= Ui::e($user['email'] ?? '') ?></div>
                    <?php if (!empty($user['is_demo'])): ?>
                        <div class="mt-1"><?= Ui::badge('Demonstration account', 'gold') ?></div>
                    <?php endif; ?>
                </div>

                <a class="menu-item" href="<?= Ui::e(Url::to('/profile')) ?>">
                    <?= Ui::icon('user') ?><span>My profile</span>
                </a>
                <a class="menu-item" href="<?= Ui::e(Url::to('/profile/security')) ?>">
                    <?= Ui::icon('shield') ?><span>Password and security</span>
                </a>
                <a class="menu-item" href="<?= Ui::e(Url::to('/notifications')) ?>">
                    <?= Ui::icon('bell') ?><span>Notifications</span>
                    <?php if ($unread > 0): ?><span class="menu-item__meta"><?= $unread ?> new</span><?php endif; ?>
                </a>

                <?php if (Auth::can('settings.manage')): ?>
                    <div class="menu-divider"></div>
                    <a class="menu-item" href="<?= Ui::e(Url::to('/admin/settings')) ?>">
                        <?= Ui::icon('settings') ?><span>System settings</span>
                    </a>
                <?php endif; ?>

                <div class="menu-divider"></div>

                <form method="post" action="<?= Ui::e(Url::to('/logout')) ?>">
                    <?= Csrf::field() ?>
                    <button type="submit" class="menu-item menu-item--danger">
                        <?= Ui::icon('log-out') ?><span>Sign out</span>
                    </button>
                </form>
            </div>
        </div>
    </div>
</header>
