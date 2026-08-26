<?php
/**
 * @var array $user
 * @var array $activity
 * @var int   $sessions
 */

use App\Core\Csrf;
use App\Core\Dates;
use App\Core\Settings;
use App\Core\Url;
use App\Support\Ui;

$twoFactorOn = (int) $user['two_factor_enabled'] === 1;
$required    = Settings::bool('require_2fa_admin', false) && (string) $user['role_slug'] === 'super-admin';
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([
            ['label' => 'My profile', 'href' => '/profile'],
            ['label' => 'Password and security'],
        ]) ?>
        <h1>Password and security</h1>
        <p class="page-head__meta">
            Your password was last changed
            <?= $user['password_changed_at'] === null
                ? 'when the account was created'
                : Ui::e(Dates::relative((string) $user['password_changed_at'])) ?>.
        </p>
    </div>
</div>

<div class="grid grid--sidebar-right">
    <div class="stack">
        <form class="card" method="post" action="<?= Ui::e(Url::to('/profile/security/password')) ?>" data-loading>
            <?= Csrf::field() ?>

            <div class="card__head">
                <div>
                    <h2>Change your password</h2>
                    <div class="card__head-note">
                        At least 10 characters, with a capital letter, a lowercase letter and a number.
                    </div>
                </div>
            </div>

            <div class="card__body">
                <?= Ui::field('current_password', 'Current password', 'password', [
                    'required'     => true,
                    'errors'       => $errors,
                    'autocomplete' => 'current-password',
                ]) ?>

                <div class="field<?= isset($errors['password']) ? ' is-invalid' : '' ?>">
                    <label class="field__label" for="new-password">New password <span class="req">*</span></label>
                    <div class="input-group">
                        <input class="input" type="password" id="new-password" name="password" required
                               data-strength autocomplete="new-password">
                        <button type="button" class="password-toggle" data-password-toggle="new-password"
                                aria-label="Show password"><?= Ui::icon('eye') ?></button>
                    </div>
                    <?php if (isset($errors['password'])): ?>
                        <div class="field__error"><?= Ui::icon('alert-circle') ?><span><?= Ui::e($errors['password']) ?></span></div>
                    <?php endif; ?>
                </div>

                <?= Ui::field('password_confirmation', 'Confirm the new password', 'password', [
                    'required' => true, 'errors' => $errors, 'autocomplete' => 'new-password',
                ]) ?>
            </div>

            <div class="card__foot row row--end">
                <button type="submit" class="btn btn--primary">
                    <?= Ui::icon('shield-check') ?><span>Change my password</span>
                </button>
            </div>
        </form>

        <section class="card">
            <div class="card__head">
                <div>
                    <h2>Two-step verification</h2>
                    <div class="card__head-note">
                        A one-time code is emailed to you each time you sign in.
                    </div>
                </div>
                <?= $twoFactorOn ? Ui::badge('On', 'ok', 'shield-check') : Ui::badge('Off', 'ghost') ?>
            </div>

            <div class="card__body">
                <?php if ($required && !$twoFactorOn): ?>
                    <?= Ui::notice(
                        'Your administrator has made two-step verification compulsory for administrator accounts, so '
                        . 'you will be asked for a code whether or not it is switched on here.',
                        'warn',
                        'Required by policy'
                    ) ?>
                <?php endif; ?>

                <p class="small subtle">
                    With this on, knowing your password is not enough — somebody would also need access to your
                    <?= Ui::e($user['email']) ?> inbox. It adds a step to every sign-in.
                </p>

                <form method="post" action="<?= Ui::e(Url::to('/profile/security/2fa')) ?>" class="mt-2">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="enable" value="<?= $twoFactorOn ? '0' : '1' ?>">
                    <button type="submit" class="btn <?= $twoFactorOn ? 'btn--secondary' : 'btn--primary' ?>">
                        <?= Ui::icon($twoFactorOn ? 'unlock' : 'lock') ?>
                        <span><?= $twoFactorOn ? 'Turn two-step verification off' : 'Turn two-step verification on' ?></span>
                    </button>
                </form>
            </div>
        </section>

        <section class="card card--flush">
            <div class="card__head">
                <div>
                    <h2>Sign-in activity</h2>
                    <div class="card__head-note">
                        Check this if you suspect somebody else has used your account.
                    </div>
                </div>
            </div>

            <?php if ($activity === []): ?>
                <?= Ui::empty('No activity recorded', 'Sign-ins will be listed here.', 'history', '', true) ?>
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
                                    <span class="small muted"><?= Ui::e(\App\Core\Str::limit((string) $entry['user_agent'], 46)) ?></span>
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
            <div class="card__head"><h2>Account</h2></div>
            <div class="card__body">
                <dl class="detail-list detail-list--compact">
                    <dt>Email</dt><dd><?= Ui::e($user['email']) ?></dd>
                    <dt>Role</dt><dd><?= Ui::e($user['role_name']) ?></dd>
                    <dt>Status</dt><dd><?= Ui::status((string) $user['status'], ucfirst((string) $user['status'])) ?></dd>
                    <dt>Last sign-in</dt>
                    <dd><?= $user['last_login_at'] === null ? '—' : Ui::e(Dates::humanStamp((string) $user['last_login_at'])) ?></dd>
                    <dt>From</dt><dd><span class="mono small"><?= Ui::e($user['last_login_ip'] ?? '—') ?></span></dd>
                    <dt>Remembered devices</dt><dd><?= (int) $sessions ?></dd>
                </dl>
            </div>
        </section>

        <?= Ui::notice(
            'Changing your password signs out every remembered device, so you will need to sign in again elsewhere.',
            'info',
            'Worth knowing'
        ) ?>

        <?= Ui::notice(
            'The office holds confidential information about visitors. Never share your password, and always sign out '
            . 'on a shared computer.',
            'gold',
            'Your responsibility'
        ) ?>
    </div>
</div>
