<?php
/**
 * The notification list inside the bell dropdown. No layout — loaded over AJAX.
 *
 * @var array $rows
 */

use App\Core\Dates;
use App\Core\Url;
use App\Support\Ui;
?>
<?php if ($rows === []): ?>
    <div class="empty empty--tight">
        <div class="empty__icon"><?= Ui::icon('bell', 'icon icon-lg') ?></div>
        <div class="empty__title">Nothing new</div>
        <p class="empty__text">New requests, cancellations and follow-ups will appear here.</p>
    </div>
<?php else: ?>
    <?php foreach ($rows as $row): ?>
        <a class="notification notification--<?= Ui::e($row['severity']) ?><?= (int) $row['is_read'] === 0 ? ' is-unread' : '' ?>"
           href="<?= Ui::e($row['link'] !== null ? Url::to($row['link']) : Url::to('/notifications')) ?>"
           data-notification-id="<?= (int) $row['id'] ?>">
            <span class="notification__icon"><?= Ui::icon((string) ($row['icon'] ?: 'bell')) ?></span>
            <span class="notification__body">
                <span class="notification__title"><?= Ui::e($row['title']) ?></span>
                <?php if (!empty($row['message'])): ?>
                    <span class="notification__text"><?= Ui::e($row['message']) ?></span>
                <?php endif; ?>
                <span class="notification__time"><?= Ui::e(Dates::relative((string) $row['created_at'])) ?></span>
            </span>
        </a>
    <?php endforeach; ?>
<?php endif; ?>
