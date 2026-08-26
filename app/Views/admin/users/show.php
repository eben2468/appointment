<?php
/**
 * @var array $user
 * @var array $activity
 * @var array $audit
 * @var array $statistics
 */

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Dates;
use App\Core\Url;
use App\Support\Ui;

$id     = (int) $user['id'];
$isMe   = $id === Auth::id();
$locked = $user['locked_until'] !== null && (string) $user['locked_until'] > Dates::utcStamp();
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([
            ['label' => 'Administration', 'href' => '/admin'],
            ['label' => 'Users', 'href' => '/admin/users'],
            ['label' => trim($user['first_name'] . ' ' . $user['last_name'])],
        ]) ?>

        <div class="row gap-2">
            <h1><?= Ui::e(trim($user['first_name'] . ' ' . $user['last_name'])) ?></h1>
            <?= Ui::status((string) $user['status'], ucfirst((string) $user['status'])) ?>
            <?php if ($isMe): ?><?= Ui::badge('This is you', 'navy') ?><?php endif; ?>
            <?php if ((int) $user['is_demo'] === 1): ?><?= Ui::badge('Demonstration account', 'gold') ?><?php endif; ?>
        </div>

        <p class="page-head__meta">
            <?= Ui::e($user['role_name']) ?>
            <?php if (!empty($user['department_name'])): ?>
                <span class="dot-sep">·</span><?= Ui::e($user['department_name']) ?>
            <?php endif; ?>
            <span class="dot-sep">·</span>
            added <?= Ui::e(Dates::shortDate(substr((string) $user['created_at'], 0, 10))) ?>
        </p>
    </div>

    <div class="page-head__actions">
        <?php if (Auth::can('users.manage')): ?>
            <a class="btn btn--secondary" href="<?= Ui::e(Url::to('/admin/users/' . $id . '/edit')) ?>">
                <?= Ui::icon('edit') ?><span>Edit</span>
            </a>
        <?php endif; ?>
    </div>
</div>

<?php if ($locked): ?>
    <div class="mb-3">
        <?= Ui::notice(
            'This account is locked after too many failed sign-in attempts, until '
            . Ui::e(Dates::humanStamp((string) $user['locked_until']))
            . '. Setting the status back to Active clears the lock immediately.',
            'warn',
            'Locked out'
        ) ?>
    </div>
<?php endif; ?>

<div class="grid grid--sidebar-right">
    <div class="stack">
        <section class="stat-row">
            <div class="stat">
                <span class="stat__label"><?= Ui::icon('check-circle') ?>Approved</span>
                <span class="stat__value"><?= (int) $statistics['approved'] ?></span>
            </div>
            <div class="stat">
                <span class="stat__label"><?= Ui::icon('calendar-plus') ?>Created</span>
                <span class="stat__value"><?= (int) $statistics['created'] ?></span>
            </div>
            <div class="stat">
                <span class="stat__label"><?= Ui::icon('inbox') ?>Own requests</span>
                <span class="stat__value"><?= (int) $statistics['requests'] ?></span>
            </div>
            <div class="stat stat--gold">
                <span class="stat__label"><?= Ui::icon('clipboard-check') ?>Open follow-ups</span>
                <span class="stat__value"><?= (int) $statistics['followups'] ?></span>
            </div>
        </section>

        <section class="card card--flush">
            <div class="card__head">
                <div>
                    <h2>What they have done</h2>
                    <div class="card__head-note"><?= number_format((int) $statistics['actions']) ?> recorded actions in all.</div>
                </div>
                <a class="btn btn--ghost btn--sm" href="<?= Ui::e(Url::to('/admin/audit', ['user_id' => $id])) ?>">
                    <span>Full log</span><?= Ui::icon('arrow-right') ?>
                </a>
            </div>

            <div class="card__body card__body--flush">
                <?php if ($audit === []): ?>
                    <?= Ui::empty('Nothing recorded', 'This account has not taken any action yet.', 'history', '', true) ?>
                <?php else: ?>
                    <?php foreach ($audit as $entry): ?>
                        <div style="padding:.55rem .95rem;border-bottom:1px solid var(--line-soft)">
                            <div class="row row--between row--top gap-2">
                                <span class="small flex-1"><?= Ui::e($entry['description']) ?></span>
                                <span class="tiny muted nowrap"><?= Ui::e(Dates::relative((string) $entry['created_at'])) ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </section>

        <section class="card card--flush">
            <div class="card__head"><h2>Sign-in history</h2></div>

            <?php if ($activity === []): ?>
                <?= Ui::empty('Never signed in', 'This account has not been used yet.', 'log-in', '', true) ?>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table table--compact table--responsive">
                        <thead><tr><th>When</th><th>Result</th><th>From</th><th>Device</th></tr></thead>
                        <tbody>
                        <?php foreach ($activity as $entry): ?>
                            <tr class="<?= (int) $entry['successful'] === 0 ? 'is-flagged' : '' ?>">
                                <td data-label="When">
                                    <span class="cell-primary"><?= Ui::e(Dates::humanStamp((string) $entry['created_at'])) ?></span>
                                    <span class="cell-sub"><?= Ui::e(Dates::relative((string) $entry['created_at'])) ?></span>
                                </td>
                                <td data-label="Result">
                                    <?= (int) $entry['successful'] === 1
                                        ? Ui::status('confirmed', 'Signed in')
                                        : Ui::status('declined', (string) ($entry['reason'] ?? 'Failed')) ?>
                                </td>
                                <td data-label="From"><span class="mono small"><?= Ui::e($entry['ip_address']) ?></span></td>
                                <td data-label="Device">
                                    <span class="small muted"><?= Ui::e(\App\Core\Str::limit((string) $entry['user_agent'], 44)) ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <div class="stack">
        <section class="card">
            <div class="card__body text-center">
                <?= Ui::avatar(trim($user['first_name'] . ' ' . $user['last_name']), 'xl', 'solid') ?>
                <h2 style="font-size:1.05rem;margin-top:.7rem">
                    <?= Ui::e(trim($user['first_name'] . ' ' . $user['last_name'])) ?>
                </h2>
                <p class="small subtle mb-2"><?= Ui::e($user['job_title'] ?? $user['role_name']) ?></p>
                <?= Ui::badge((string) $user['role_name'], 'navy', 'shield') ?>
            </div>
        </section>

        <section class="card">
            <div class="card__head"><h2>Account</h2></div>
            <div class="card__body">
                <dl class="detail-list detail-list--compact">
                    <dt>Email</dt><dd><?= Ui::e($user['email']) ?></dd>
                    <dt>Username</dt><dd><?= Ui::e($user['username'] ?? '—') ?></dd>
                    <dt>Telephone</dt><dd><?= Ui::e($user['phone'] ?? '—') ?></dd>
                    <dt>Department</dt><dd><?= Ui::e($user['department_name'] ?? '—') ?></dd>
                    <dt>Two-step verification</dt>
                    <dd><?= (int) $user['two_factor_enabled'] === 1
                        ? Ui::badge('On', 'ok', 'shield-check') : Ui::badge('Off', 'ghost') ?></dd>
                    <dt>Password changed</dt>
                    <dd><?= $user['password_changed_at'] === null
                        ? '<span class="muted">Never</span>'
                        : Ui::e(Dates::relative((string) $user['password_changed_at'])) ?></dd>
                    <dt>Last sign-in</dt>
                    <dd><?= $user['last_login_at'] === null
                        ? '<span class="muted">Never</span>'
                        : Ui::e(Dates::humanStamp((string) $user['last_login_at'])) ?></dd>
                    <dt>Failed attempts</dt><dd><?= (int) $user['failed_attempts'] ?></dd>
                </dl>
            </div>
        </section>

        <?php if (Auth::can('users.manage') && !$isMe): ?>
            <section class="card">
                <div class="card__head"><h2>Actions</h2></div>
                <div class="card__body stack stack--tight">
                    <form method="post" action="<?= Ui::e(Url::to('/admin/users/' . $id . '/reset-password')) ?>"
                          onsubmit="return confirm('Reset this password? Their current one stops working at once.')">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="send_email" value="1">
                        <button type="submit" class="btn btn--secondary btn--block">
                            <?= Ui::icon('key') ?><span>Reset the password and email it</span>
                        </button>
                    </form>

                    <form method="post" action="<?= Ui::e(Url::to('/admin/users/' . $id . '/reset-password')) ?>"
                          onsubmit="return confirm('Reset this password and show it to you on screen?')">
                        <?= Csrf::field() ?>
                        <button type="submit" class="btn btn--ghost btn--block">
                            <?= Ui::icon('eye') ?><span>Reset and show me the password</span>
                        </button>
                    </form>

                    <div class="divider divider--soft"></div>

                    <form method="post" action="<?= Ui::e(Url::to('/admin/users/' . $id . '/delete')) ?>"
                          onsubmit="return confirm('Remove this account? Their history stays in the activity log.')">
                        <?= Csrf::field() ?>
                        <button type="submit" class="btn btn--danger-quiet btn--block">
                            <?= Ui::icon('user-x') ?><span>Remove this account</span>
                        </button>
                    </form>

                    <p class="tiny muted mb-0">
                        Removing suspends the account and frees the email address. Appointments they approved keep
                        their name in the activity log.
                    </p>
                </div>
            </section>
        <?php endif; ?>
    </div>
</div>
