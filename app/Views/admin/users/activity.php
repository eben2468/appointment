<?php
/**
 * @var array $rows
 * @var bool  $failuresOnly
 * @var array $summary
 * @var array $lockedOut
 */

use App\Core\Dates;
use App\Core\Str;
use App\Core\Url;
use App\Support\Ui;
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([
            ['label' => 'Administration', 'href' => '/admin'],
            ['label' => 'Users', 'href' => '/admin/users'],
            ['label' => 'Sign-in activity'],
        ]) ?>
        <h1>Sign-in activity</h1>
        <p class="page-head__meta">
            Every attempt to sign in, successful or not, over the past thirty days.
        </p>
    </div>
</div>

<div class="stack">
    <section class="stat-row">
        <div class="stat">
            <span class="stat__label"><?= Ui::icon('log-in') ?>Attempts (30 days)</span>
            <span class="stat__value"><?= number_format((int) ($summary['total'] ?? 0)) ?></span>
        </div>
        <div class="stat stat--ok">
            <span class="stat__label"><?= Ui::icon('check-circle') ?>Successful</span>
            <span class="stat__value"><?= number_format((int) ($summary['successes'] ?? 0)) ?></span>
        </div>
        <div class="stat <?= (int) ($summary['failures'] ?? 0) > 20 ? 'stat--danger' : 'stat--warn' ?>">
            <span class="stat__label"><?= Ui::icon('alert-circle') ?>Failed</span>
            <span class="stat__value"><?= number_format((int) ($summary['failures'] ?? 0)) ?></span>
        </div>
        <div class="stat <?= $lockedOut !== [] ? 'stat--danger' : 'stat--muted' ?>">
            <span class="stat__label"><?= Ui::icon('lock') ?>Locked out now</span>
            <span class="stat__value"><?= count($lockedOut) ?></span>
        </div>
    </section>

    <?php if ($lockedOut !== []): ?>
        <section class="card card--flush">
            <div class="card__head">
                <div>
                    <h2>Accounts locked out</h2>
                    <div class="card__head-note">
                        Locks clear automatically. To clear one now, set the account status back to Active.
                    </div>
                </div>
            </div>
            <div class="table-wrap">
                <table class="table table--compact table--responsive">
                    <thead><tr><th>User</th><th>Role</th><th>Locked until</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($lockedOut as $row): ?>
                        <tr class="is-urgent">
                            <td data-label="User">
                                <?= Ui::person(trim($row['first_name'] . ' ' . $row['last_name']), (string) $row['email']) ?>
                            </td>
                            <td data-label="Role"><?= Ui::e($row['role_name']) ?></td>
                            <td data-label="Locked until"><?= Ui::e(Dates::humanStamp((string) $row['locked_until'])) ?></td>
                            <td class="is-actions" data-label="">
                                <a class="btn btn--secondary btn--sm"
                                   href="<?= Ui::e(Url::to('/admin/users/' . (int) $row['id'] . '/edit')) ?>">
                                    <?= Ui::icon('unlock') ?><span>Unlock</span>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>

    <div class="card card--flush">
        <?= Ui::tabs([
            ['label' => 'All attempts', 'href' => '/admin/sign-in-activity', 'active' => !$failuresOnly],
            ['label' => 'Failures only', 'href' => '/admin/sign-in-activity?failures=1',
             'icon' => 'alert-circle', 'active' => $failuresOnly],
        ]) ?>

        <?php if ($rows === []): ?>
            <?= Ui::empty('Nothing recorded', 'Sign-in attempts appear here.', 'log-in') ?>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table table--responsive">
                    <thead>
                        <tr><th>When</th><th>Account</th><th>Result</th><th>From</th><th>Device</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr class="<?= (int) $row['successful'] === 0 ? 'is-flagged' : '' ?>">
                            <td data-label="When">
                                <span class="cell-primary"><?= Ui::e(Dates::humanStamp((string) $row['created_at'])) ?></span>
                                <span class="cell-sub"><?= Ui::e(Dates::relative((string) $row['created_at'])) ?></span>
                            </td>
                            <td data-label="Account">
                                <?php if (!empty($row['first_name'])): ?>
                                    <a class="cell-link" href="<?= Ui::e(Url::to('/admin/users/' . (int) $row['user_id'])) ?>">
                                        <?= Ui::e(trim($row['first_name'] . ' ' . $row['last_name'])) ?>
                                    </a>
                                    <span class="cell-sub"><?= Ui::e($row['role_name'] ?? '') ?></span>
                                <?php else: ?>
                                    <span class="mono small"><?= Ui::e($row['identifier']) ?></span>
                                    <span class="cell-sub">No matching account</span>
                                <?php endif; ?>
                            </td>
                            <td data-label="Result">
                                <?= (int) $row['successful'] === 1
                                    ? Ui::status('confirmed', 'Signed in')
                                    : Ui::status('declined', (string) ($row['reason'] ?? 'Failed')) ?>
                            </td>
                            <td data-label="From"><span class="mono small"><?= Ui::e($row['ip_address']) ?></span></td>
                            <td data-label="Device">
                                <span class="small muted"><?= Ui::e(Str::limit((string) $row['user_agent'], 50)) ?></span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
