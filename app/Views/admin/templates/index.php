<?php
/** @var array $grouped */

use App\Core\Dates;
use App\Core\Url;
use App\Support\Ui;

$channelMeta = [
    'email'    => ['Email', 'Sent through the configured mail driver, wrapped in the branded shell.', 'mail'],
    'sms'      => ['SMS', 'Short messages. Live once an SMS gateway is configured in the .env file.', 'phone'],
    'whatsapp' => ['WhatsApp', 'Live once WhatsApp Cloud API credentials are configured.', 'message'],
    'in_app'   => ['In-app', 'Shown in the notification tray.', 'bell'],
];
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([
            ['label' => 'Administration', 'href' => '/admin'],
            ['label' => 'Message templates'],
        ]) ?>
        <h1>Message templates</h1>
        <p class="page-head__meta">
            The wording of everything the system sends. You edit the words; the University branding, layout and
            footer are applied automatically, so a template cannot be broken by editing it.
        </p>
    </div>

    <div class="page-head__actions">
        <a class="btn btn--secondary" href="<?= Ui::e(Url::to('/notifications/log')) ?>">
            <?= Ui::icon('history') ?><span>Delivery log</span>
        </a>
    </div>
</div>

<div class="stack">
    <?php foreach ($channelMeta as $channel => [$label, $description, $iconName]): ?>
        <?php if (empty($grouped[$channel])) { continue; } ?>

        <section class="card card--flush">
            <div class="card__head">
                <div>
                    <h2><?= Ui::icon($iconName) ?> <?= Ui::e($label) ?></h2>
                    <div class="card__head-note"><?= Ui::e($description) ?></div>
                </div>
                <span class="small muted"><?= count($grouped[$channel]) ?> templates</span>
            </div>

            <div class="table-wrap">
                <table class="table table--responsive">
                    <thead>
                        <tr>
                            <th>Template</th><th>When it is sent</th>
                            <th class="is-numeric">Times used</th><th>Status</th>
                            <th><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($grouped[$channel] as $template): ?>
                        <tr data-href="<?= Ui::e(Url::to('/admin/templates/' . (int) $template['id'])) ?>"
                            class="<?= (int) $template['is_active'] === 0 ? 'is-muted' : '' ?>">
                            <td class="is-stacked" data-label="Template">
                                <span class="cell-primary"><?= Ui::e($template['name']) ?></span>
                                <span class="cell-sub mono"><?= Ui::e($template['slug']) ?></span>
                            </td>

                            <td data-label="When it is sent">
                                <span class="clamp-2 small"><?= Ui::e($template['description'] ?? '—') ?></span>
                            </td>

                            <td class="is-numeric" data-label="Times used">
                                <?= number_format((int) $template['sent_count']) ?>
                            </td>

                            <td data-label="Status">
                                <?= (int) $template['is_active'] === 1
                                    ? Ui::status('confirmed', 'In use')
                                    : Ui::status('cancelled', 'Switched off') ?>
                            </td>

                            <td class="is-actions" data-label="">
                                <div class="row-actions">
                                    <a class="icon-btn" target="_blank" rel="noopener"
                                       href="<?= Ui::e(Url::to('/admin/templates/' . (int) $template['id'] . '/preview')) ?>"
                                       title="Preview" aria-label="Preview"><?= Ui::icon('eye') ?></a>
                                    <a class="icon-btn"
                                       href="<?= Ui::e(Url::to('/admin/templates/' . (int) $template['id'])) ?>"
                                       title="Edit" aria-label="Edit"><?= Ui::icon('edit') ?></a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endforeach; ?>

    <?= Ui::notice(
        'Switching a template off stops that message being sent at all. For the confirmation and reminder templates '
        . 'that means visitors hear nothing, so leave them on unless you have a reason.',
        'warn',
        'Before you switch one off'
    ) ?>
</div>
