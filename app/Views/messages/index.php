<?php
/**
 * @var array  $rows
 * @var array  $meta
 * @var string $filter
 * @var array  $query
 * @var int    $unread
 * @var bool   $available
 */

use App\Core\Dates;
use App\Core\Str;
use App\Core\Url;
use App\Support\Ui;
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([['label' => 'Visitor messages']]) ?>
        <h1>Visitor messages</h1>
        <p class="page-head__meta">
            <?= $unread > 0 ? (int) $unread . ' unread' : 'Everything read' ?>
            <span class="dot-sep">·</span>
            <?= number_format((int) $meta['total']) ?> <?= $filter === 'unread' ? 'unread' : 'in total' ?>
        </p>
    </div>
</div>

<?php if (!$available): ?>
    <?= Ui::notice('The messages table has not been created yet. Run <code>php bin/console.php migrate</code> on the server.', 'warn', 'One step left', true) ?>
<?php endif; ?>

<div class="card card--flush">
    <?= Ui::tabs([
        ['label' => 'All', 'href' => '/messages', 'active' => $filter !== 'unread'],
        ['label' => 'Unread', 'href' => '/messages?filter=unread', 'icon' => 'mail',
         'active' => $filter === 'unread', 'count' => $unread],
    ]) ?>

    <?php if ($rows === []): ?>
        <?= Ui::empty(
            $filter === 'unread' ? 'Nothing unread' : 'No messages yet',
            'Messages visitors send from their appointment tracking page — including accepting a suggested time — appear here. '
            . 'Every secretary and administrator also receives a copy by email.',
            'mail'
        ) ?>
    <?php else: ?>
        <div class="card__body card__body--flush">
            <?php foreach ($rows as $row): ?>
                <?php
                $isNew = (int) $row['is_read'] === 0;
                $icon  = match ($row['kind']) { 'accepted' => 'check-circle', 'declined' => 'calendar-x', default => 'mail' };
                $sev   = match ($row['kind']) { 'accepted' => 'success', 'declined' => 'warning', default => 'info' };
                ?>
                <a class="notification notification--<?= Ui::e($sev) ?><?= $isNew ? ' is-unread' : '' ?>"
                   style="border-radius:0;border-bottom:1px solid var(--line-soft);padding:.8rem 1rem"
                   href="<?= Ui::e(Url::to('/appointments/' . (int) $row['appointment_id'] . '#messages')) ?>">
                    <span class="notification__icon"><?= Ui::icon($icon) ?></span>
                    <span class="notification__body">
                        <span class="notification__title">
                            <?= Ui::e((string) $row['author_name']) ?>
                            <span class="muted small">· <?= Ui::e((string) $row['reference']) ?></span>
                            <?php if ($row['kind'] === 'accepted'): ?>
                                <?= Ui::badge('Accepted the time', 'ok') ?>
                            <?php elseif ($row['kind'] === 'declined'): ?>
                                <?= Ui::badge('Time does not suit', 'warn') ?>
                            <?php endif; ?>
                            <?php if ($isNew): ?><?= Ui::badge('New', 'danger') ?><?php endif; ?>
                        </span>
                        <span class="notification__text"><?= Ui::e(Str::limit((string) $row['body'], 260, '…')) ?></span>
                        <span class="notification__time">
                            <?= Ui::e(Dates::humanStamp((string) $row['created_at'])) ?>
                            <span class="dot-sep">·</span>
                            Appointment <?= Ui::e(Dates::shortDate((string) $row['appointment_date'])) ?>
                            at <?= Ui::e(Dates::humanTime((string) $row['start_time'])) ?>
                            <?php if (!$isNew && !empty($row['reader_first'])): ?>
                                <span class="dot-sep">·</span>
                                Read by <?= Ui::e(trim($row['reader_first'] . ' ' . $row['reader_last'])) ?>
                            <?php endif; ?>
                        </span>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>

        <?= Ui::pagination($meta, $query) ?>
    <?php endif; ?>
</div>
