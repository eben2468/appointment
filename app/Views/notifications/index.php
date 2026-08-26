<?php
/**
 * @var array  $rows
 * @var array  $meta
 * @var string $filter
 * @var array  $query
 * @var int    $unread
 */

use App\Core\Auth;
use App\Core\Dates;
use App\Core\Url;
use App\Support\Ui;
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([['label' => 'Notifications']]) ?>
        <h1>Notifications</h1>
        <p class="page-head__meta">
            <?php if ($unread > 0): ?>
                <?= (int) $unread ?> unread
            <?php else: ?>
                Everything read
            <?php endif; ?>
            <span class="dot-sep">·</span>
            <?= number_format($meta['total']) ?> in total
        </p>
    </div>

    <div class="page-head__actions">
        <?php if ($unread > 0): ?>
            <button type="button" class="btn btn--secondary" data-mark-all-read>
                <?= Ui::icon('check') ?><span>Mark all as read</span>
            </button>
        <?php endif; ?>

        <?php if (Auth::can('notifications.send')): ?>
            <a class="btn btn--secondary" href="<?= Ui::e(Url::to('/notifications/log')) ?>">
                <?= Ui::icon('mail') ?><span>Delivery log</span>
            </a>
            <a class="btn btn--secondary" href="<?= Ui::e(Url::to('/notifications/reminders')) ?>">
                <?= Ui::icon('bell') ?><span>Reminders</span>
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="card card--flush">
    <?= Ui::tabs([
        ['label' => 'All', 'href' => '/notifications', 'active' => $filter !== 'unread'],
        ['label' => 'Unread', 'href' => '/notifications?filter=unread', 'icon' => 'bell',
         'active' => $filter === 'unread', 'count' => $unread],
    ]) ?>

    <?php if ($rows === []): ?>
        <?= Ui::empty(
            $filter === 'unread' ? 'Nothing unread' : 'No notifications yet',
            $filter === 'unread'
                ? 'You are up to date.'
                : 'The system will tell you here when a request arrives, an appointment is cancelled, or a '
                  . 'follow-up falls due.',
            'bell'
        ) ?>
    <?php else: ?>
        <div class="card__body card__body--flush">
            <?php foreach ($rows as $row): ?>
                <a class="notification notification--<?= Ui::e($row['severity']) ?><?= (int) $row['is_read'] === 0 ? ' is-unread' : '' ?>"
                   style="border-radius:0;border-bottom:1px solid var(--line-soft);padding:.8rem 1rem"
                   href="<?= Ui::e($row['link'] !== null ? Url::to($row['link']) : '#') ?>"
                   data-notification-id="<?= (int) $row['id'] ?>">
                    <span class="notification__icon"><?= Ui::icon((string) ($row['icon'] ?: 'bell')) ?></span>
                    <span class="notification__body">
                        <span class="notification__title"><?= Ui::e($row['title']) ?></span>
                        <?php if (!empty($row['message'])): ?>
                            <span class="notification__text"><?= Ui::e($row['message']) ?></span>
                        <?php endif; ?>
                        <span class="notification__time">
                            <?= Ui::e(Dates::humanStamp((string) $row['created_at'])) ?>
                            <span class="dot-sep">·</span>
                            <?= Ui::e(Dates::relative((string) $row['created_at'])) ?>
                        </span>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>

        <?= Ui::pagination($meta, $query) ?>
    <?php endif; ?>
</div>
