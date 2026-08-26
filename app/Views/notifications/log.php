<?php
/**
 * @var array  $rows
 * @var array  $meta
 * @var string $channel
 * @var string $status
 * @var array  $query
 * @var array  $summary
 * @var string $driver
 * @var bool   $smsOn
 */

use App\Core\Auth;
use App\Core\Dates;
use App\Core\Str;
use App\Core\Url;
use App\Support\Ui;

$isText = in_array($channel, ['sms', 'whatsapp'], true);
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([
            ['label' => 'Notifications', 'href' => '/notifications'],
            ['label' => 'Delivery log'],
        ]) ?>
        <h1>Delivery log</h1>
        <p class="page-head__meta">
            Every message the system has attempted to send to a visitor, with the outcome.
        </p>
    </div>

    <div class="page-head__actions">
        <a class="btn btn--secondary" href="<?= Ui::e(Url::to('/notifications/reminders')) ?>">
            <?= Ui::icon('bell') ?><span>Reminders</span>
        </a>
        <?php if (Auth::can('settings.manage')): ?>
            <a class="btn btn--secondary" href="<?= Ui::e(Url::to('/admin/settings/notifications')) ?>">
                <?= Ui::icon('settings') ?><span>Notification settings</span>
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="stack">
    <?php if ($driver === 'log'): ?>
        <?= Ui::notice(
            'The mail driver is set to <code class="mono">log</code>, so messages are recorded here and written to '
            . '<code class="mono">storage/logs/mail</code> but not actually delivered. Set '
            . '<code class="mono">MAIL_DRIVER=smtp</code> in the .env file, with your SMTP credentials, to send for real.',
            'warn',
            'Email is not being delivered',
            true
        ) ?>
    <?php endif; ?>

    <section class="stat-row">
        <div class="stat">
            <span class="stat__label"><?= Ui::icon('mail') ?>Messages</span>
            <span class="stat__value"><?= number_format((int) ($summary['total'] ?? 0)) ?></span>
        </div>
        <div class="stat stat--ok">
            <span class="stat__label"><?= Ui::icon('check-circle') ?>Sent</span>
            <span class="stat__value"><?= number_format((int) ($summary['sent'] ?? 0)) ?></span>
        </div>
        <div class="stat stat--muted">
            <span class="stat__label"><?= Ui::icon('file-text') ?>Recorded only</span>
            <span class="stat__value"><?= number_format((int) ($summary['logged'] ?? 0)) ?></span>
            <span class="stat__note">Driver was set to &ldquo;log&rdquo;</span>
        </div>
        <div class="stat <?= (int) ($summary['failed'] ?? 0) > 0 ? 'stat--danger' : 'stat--muted' ?>">
            <span class="stat__label"><?= Ui::icon('alert-circle') ?>Failed</span>
            <span class="stat__value"><?= number_format((int) ($summary['failed'] ?? 0)) ?></span>
        </div>
    </section>

    <div class="card card--flush">
        <?= Ui::tabs([
            ['label' => 'Email', 'href' => '/notifications/log?channel=email', 'icon' => 'mail',
             'active' => $channel === 'email'],
            ['label' => 'SMS', 'href' => '/notifications/log?channel=sms', 'icon' => 'phone',
             'active' => $channel === 'sms'],
            ['label' => 'WhatsApp', 'href' => '/notifications/log?channel=whatsapp', 'icon' => 'message',
             'active' => $channel === 'whatsapp'],
        ]) ?>

        <form class="toolbar" method="get" action="<?= Ui::e(Url::to('/notifications/log')) ?>">
            <input type="hidden" name="channel" value="<?= Ui::e($channel) ?>">
            <div class="toolbar__group">
                <label class="sr-only" for="log-status">Outcome</label>
                <select class="select" id="log-status" name="status" data-autosubmit>
                    <option value="">Any outcome</option>
                    <option value="sent" <?= $status === 'sent' ? 'selected' : '' ?>>Sent</option>
                    <option value="logged" <?= $status === 'logged' ? 'selected' : '' ?>>Recorded only</option>
                    <option value="failed" <?= $status === 'failed' ? 'selected' : '' ?>>Failed</option>
                    <option value="queued" <?= $status === 'queued' ? 'selected' : '' ?>>Queued</option>
                </select>
            </div>
            <div class="toolbar__spacer"></div>
            <span class="small muted"><?= number_format($meta['total']) ?> record(s)</span>
        </form>

        <?php if ($isText && !$smsOn): ?>
            <div class="filter-summary">
                <?= Ui::icon('info') ?>
                <span>SMS and WhatsApp are switched off in Settings, so nothing new is being queued on these channels.</span>
            </div>
        <?php endif; ?>

        <?php if ($rows === []): ?>
            <?= Ui::empty(
                'Nothing on this channel yet',
                'Messages appear here as the system sends confirmations, reschedules and reminders.',
                'inbox'
            ) ?>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table table--responsive">
                    <thead>
                        <tr>
                            <th>When</th><th>To</th>
                            <th><?= $isText ? 'Message' : 'Subject' ?></th>
                            <th>Template</th><th>Appointment</th><th>Outcome</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr class="<?= (string) $row['status'] === 'failed' ? 'is-urgent' : '' ?>">
                            <td data-label="When">
                                <span class="cell-primary"><?= Ui::e(Dates::humanStamp((string) $row['created_at'])) ?></span>
                                <span class="cell-sub"><?= Ui::e(Dates::relative((string) $row['created_at'])) ?></span>
                            </td>

                            <td data-label="To">
                                <?php if ($isText): ?>
                                    <span class="mono small"><?= Ui::e($row['to_phone']) ?></span>
                                <?php else: ?>
                                    <span class="small"><?= Ui::e($row['to_email']) ?></span>
                                    <?php if (!empty($row['to_name'])): ?>
                                        <span class="cell-sub"><?= Ui::e($row['to_name']) ?></span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>

                            <td class="is-stacked" data-label="Content">
                                <span class="clamp-2">
                                    <?= Ui::e($isText ? Str::limit((string) $row['message'], 130) : (string) $row['subject']) ?>
                                </span>
                            </td>

                            <td data-label="Template">
                                <?= !empty($row['template_slug'])
                                    ? Ui::badge(str_replace('_', ' ', (string) $row['template_slug']), 'ghost')
                                    : '<span class="muted">—</span>' ?>
                            </td>

                            <td data-label="Appointment">
                                <?php if (!empty($row['reference'])): ?>
                                    <a class="reference" href="<?= Ui::e(Url::to('/appointments/' . (int) $row['appointment_id'])) ?>">
                                        <?= Ui::e($row['reference']) ?>
                                    </a>
                                <?php else: ?>
                                    <span class="muted">—</span>
                                <?php endif; ?>
                            </td>

                            <td data-label="Outcome">
                                <?= Ui::status(match ((string) $row['status']) {
                                    'sent'   => 'confirmed',
                                    'logged' => 'completed',
                                    'failed' => 'declined',
                                    default  => 'pending',
                                }, match ((string) $row['status']) {
                                    'sent'   => 'Sent',
                                    'logged' => 'Recorded',
                                    'failed' => 'Failed',
                                    default  => 'Queued',
                                }) ?>
                                <?php if (!empty($row['error'])): ?>
                                    <span class="cell-sub" style="color:var(--danger)">
                                        <?= Ui::e(Str::limit((string) $row['error'], 80)) ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?= Ui::pagination($meta, $query) ?>
        <?php endif; ?>
    </div>
</div>
