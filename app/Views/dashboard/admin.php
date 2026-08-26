<?php
/**
 * The administrator's overview: the health of the installation, not the diary.
 *
 * @var string $greeting
 * @var array  $counts
 * @var array  $summary
 * @var array  $period
 * @var array  $userStats
 * @var array  $roleBreakdown
 * @var array  $recentAudit
 * @var array  $failedLogins
 * @var array  $deliveries
 * @var array  $storage
 * @var array  $health
 */

use App\Core\Auth;
use App\Core\Dates;
use App\Core\Str;
use App\Core\Url;
use App\Support\Ui;
?>
<div class="page-head">
    <div class="page-head__text">
        <h1><?= Ui::e($greeting) ?>, <?= Ui::e(Auth::firstName()) ?></h1>
        <p class="page-head__meta">
            Administration overview
            <span class="dot-sep">·</span>
            <?= Ui::e(Dates::now()->format('l, j F Y')) ?>
        </p>
    </div>

    <div class="page-head__actions">
        <a class="btn btn--secondary" href="<?= Ui::e(Url::to('/admin/diagnostics')) ?>">
            <?= Ui::icon('activity') ?><span>Diagnostics</span>
        </a>
        <a class="btn btn--secondary" href="<?= Ui::e(Url::to('/dashboard')) ?>">
            <?= Ui::icon('dashboard') ?><span>Office dashboard</span>
        </a>
        <a class="btn btn--primary" href="<?= Ui::e(Url::to('/admin/settings')) ?>">
            <?= Ui::icon('settings') ?><span>Settings</span>
        </a>
    </div>
</div>

<div class="stack">
    <?php if ($health !== []): ?>
        <section class="card">
            <div class="card__head">
                <div>
                    <h2>Things worth attending to</h2>
                    <div class="card__head-note">Checked against the current configuration.</div>
                </div>
                <?= Ui::badge(count($health) . ' item(s)', count($health) > 2 ? 'warn' : 'ghost') ?>
            </div>

            <div class="card__body stack stack--tight">
                <?php foreach ($health as $issue): ?>
                    <div class="notice notice--<?= Ui::e($issue['level'] === 'danger' ? 'danger' : ($issue['level'] === 'warn' ? 'warn' : 'info')) ?>">
                        <?= Ui::icon($issue['level'] === 'danger' ? 'alert-circle' : ($issue['level'] === 'warn' ? 'alert-triangle' : 'info')) ?>
                        <div class="flex-1">
                            <div class="notice__title"><?= Ui::e($issue['title']) ?></div>
                            <p><?= Ui::e($issue['detail']) ?></p>
                            <?php if ($issue['action'] !== null): ?>
                                <a class="btn btn--secondary btn--sm mt-1" href="<?= Ui::e(Url::to($issue['action']['href'])) ?>">
                                    <?= Ui::e($issue['action']['label']) ?><?= Ui::icon('arrow-right') ?>
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php else: ?>
        <?= Ui::notice(
            'No configuration problems found. Debug mode is off, email is configured, backups are current and the '
            . 'scheduled task is keeping up.',
            'ok',
            'The installation looks healthy'
        ) ?>
    <?php endif; ?>

    <section class="stat-row">
        <a class="stat" href="<?= Ui::e(Url::to('/admin/users')) ?>">
            <span class="stat__label"><?= Ui::icon('users') ?>User accounts</span>
            <span class="stat__value"><?= (int) ($userStats['total'] ?? 0) ?></span>
            <span class="stat__note">
                <?= (int) ($userStats['active'] ?? 0) ?> active,
                <?= (int) ($userStats['suspended'] ?? 0) ?> suspended
            </span>
        </a>
        <a class="stat stat--info" href="<?= Ui::e(Url::to('/appointments')) ?>">
            <span class="stat__label"><?= Ui::icon('calendar') ?>Appointments this month</span>
            <span class="stat__value"><?= number_format($summary['total']) ?></span>
            <span class="stat__note"><?= (int) $counts['pending'] ?> awaiting a decision</span>
        </a>
        <a class="stat stat--gold" href="<?= Ui::e(Url::to('/notifications/log')) ?>">
            <span class="stat__label"><?= Ui::icon('mail') ?>Messages (30 days)</span>
            <span class="stat__value"><?= number_format((int) ($deliveries['total'] ?? 0)) ?></span>
            <span class="stat__note">
                <?php if ((int) ($deliveries['failed'] ?? 0) > 0): ?>
                    <strong style="color:var(--danger)"><?= (int) $deliveries['failed'] ?> failed</strong>
                <?php else: ?>
                    none failed
                <?php endif; ?>
            </span>
        </a>
        <a class="stat stat--muted" href="<?= Ui::e(Url::to('/admin/audit')) ?>">
            <span class="stat__label"><?= Ui::icon('history') ?>Documents stored</span>
            <span class="stat__value"><?= (int) $storage['attachments'] ?></span>
            <span class="stat__note"><?= Ui::bytes((int) $storage['bytes']) ?> on disk</span>
        </a>
        <a class="stat <?= $storage['backups'] === 0 ? 'stat--danger' : 'stat--ok' ?>"
           href="<?= Ui::e(Url::to('/admin/backups')) ?>">
            <span class="stat__label"><?= Ui::icon('database') ?>Backups</span>
            <span class="stat__value"><?= (int) $storage['backups'] ?></span>
            <span class="stat__note"><?= $storage['backups'] === 0 ? 'None taken yet' : 'Kept on the server' ?></span>
        </a>
    </section>

    <div class="grid grid--dash">
        <section class="card card--flush">
            <div class="card__head">
                <div>
                    <h2>Recent activity</h2>
                    <div class="card__head-note">Every action anybody takes is recorded.</div>
                </div>
                <a class="btn btn--ghost btn--sm" href="<?= Ui::e(Url::to('/admin/audit')) ?>">
                    <span>Full log</span><?= Ui::icon('arrow-right') ?>
                </a>
            </div>

            <div class="card__body card__body--flush">
                <?php if ($recentAudit === []): ?>
                    <?= Ui::empty('Nothing recorded yet', 'Actions appear here as people use the system.', 'history', '', true) ?>
                <?php else: ?>
                    <?php foreach ($recentAudit as $entry): ?>
                        <div style="padding:.6rem .95rem;border-bottom:1px solid var(--line-soft)">
                            <div class="row row--between row--top gap-2">
                                <div class="flex-1">
                                    <div class="small"><?= Ui::e($entry['description']) ?></div>
                                    <div class="tiny muted mt-1">
                                        <?= Ui::e($entry['user_name']) ?>
                                        <?php if (!empty($entry['user_role'])): ?>
                                            <span class="dot-sep">·</span><?= Ui::e($entry['user_role']) ?>
                                        <?php endif; ?>
                                        <span class="dot-sep">·</span><?= Ui::e($entry['module']) ?>
                                    </div>
                                </div>
                                <span class="tiny muted nowrap"><?= Ui::e(Dates::relative((string) $entry['created_at'])) ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </section>

        <div class="stack">
            <section class="card">
                <div class="card__head">
                    <h2>Who uses the system</h2>
                    <a class="btn btn--ghost btn--sm" href="<?= Ui::e(Url::to('/admin/roles')) ?>">
                        <span>Roles</span><?= Ui::icon('arrow-right') ?>
                    </a>
                </div>

                <div class="card__body">
                    <div class="stack stack--tight">
                        <?php foreach ($roleBreakdown as $role): ?>
                            <a class="row row--between small" style="color:inherit"
                               href="<?= Ui::e(Url::to('/admin/users', ['role_id' => 0])) ?>">
                                <span><?= Ui::e($role['label']) ?></span>
                                <strong><?= (int) $role['total'] ?></strong>
                            </a>
                        <?php endforeach; ?>
                    </div>

                    <div class="divider divider--soft"></div>

                    <div class="facts">
                        <div class="fact">
                            <span class="fact__label">Two-step verification</span>
                            <span class="fact__value"><?= (int) ($userStats['two_factor'] ?? 0) ?> account(s)</span>
                        </div>
                        <?php if ((int) ($userStats['demo'] ?? 0) > 0): ?>
                            <div class="fact">
                                <span class="fact__label">Demonstration</span>
                                <span class="fact__value" style="color:var(--warn)"><?= (int) $userStats['demo'] ?></span>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            <section class="card card--flush">
                <div class="card__head">
                    <div>
                        <h2>Failed sign-ins</h2>
                        <div class="card__head-note">Worth a glance if something looks unusual.</div>
                    </div>
                    <a class="btn btn--ghost btn--sm" href="<?= Ui::e(Url::to('/admin/sign-in-activity', ['failures' => 1])) ?>">
                        <span>All</span><?= Ui::icon('arrow-right') ?>
                    </a>
                </div>

                <div class="card__body card__body--flush">
                    <?php if ($failedLogins === []): ?>
                        <?= Ui::empty('No failed attempts', 'Nothing to look at.', 'shield-check', '', true) ?>
                    <?php else: ?>
                        <?php foreach ($failedLogins as $attempt): ?>
                            <div class="row row--between small" style="padding:.5rem .95rem;border-bottom:1px solid var(--line-soft)">
                                <span class="flex-1">
                                    <span class="strong"><?= Ui::e($attempt['identifier']) ?></span>
                                    <span class="cell-sub">
                                        <?= Ui::e($attempt['reason'] ?? 'Failed') ?>
                                        <span class="dot-sep">·</span><?= Ui::e($attempt['ip_address']) ?>
                                    </span>
                                </span>
                                <span class="tiny muted nowrap"><?= Ui::e(Dates::relative((string) $attempt['created_at'])) ?></span>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>
        </div>
    </div>

    <section>
        <h2 class="mb-2" style="font-size:1.05rem">Administration</h2>

        <div class="grid grid--4">
            <?php
            $tiles = [
                ['Users', 'Accounts, roles and access', 'user-check', '/admin/users'],
                ['Roles and permissions', 'What each role may do', 'shield-check', '/admin/roles'],
                ['Categories', 'What the office is asked about', 'list', '/admin/categories'],
                ['Departments', 'University structure', 'landmark', '/admin/departments'],
                ['Message templates', 'The wording of every email and SMS', 'mail', '/admin/templates'],
                ['Meeting rooms', 'Venues and their capacity', 'door', '/rooms'],
                ['Activity log', 'Who did what, and when', 'history', '/admin/audit'],
                ['Backups', 'Protect the record', 'database', '/admin/backups'],
            ];
            ?>
            <?php foreach ($tiles as [$label, $description, $iconName, $href]): ?>
                <a class="card" style="color:inherit" href="<?= Ui::e(Url::to($href)) ?>">
                    <div class="card__body">
                        <div class="row row--top gap-2">
                            <span class="choice__icon"><?= Ui::icon($iconName) ?></span>
                            <span class="flex-1">
                                <span class="strong" style="display:block;margin-bottom:.15rem"><?= Ui::e($label) ?></span>
                                <span class="small subtle"><?= Ui::e($description) ?></span>
                            </span>
                        </div>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    </section>
</div>
