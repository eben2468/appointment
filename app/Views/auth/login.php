<?php
/**
 * @var array $demoAccounts
 * @var array $errors
 * @var array $old
 */

use App\Core\Csrf;
use App\Core\Url;
use App\Support\Ui;
?>
<h1>Staff log in</h1>

<form method="post" action="<?= Ui::e(Url::to('/login')) ?>" data-loading>
    <?= Csrf::field() ?>

    <div class="field<?= isset($errors['identifier']) ? ' is-invalid' : '' ?>">
        <label class="sr-only" for="identifier">Email address or username</label>
        <div class="input-group auth-box">
            <span class="auth-box__icon" aria-hidden="true"><?= Ui::icon('mail') ?></span>
            <input class="input" type="text" id="identifier" name="identifier"
                   value="<?= Ui::e($old['identifier'] ?? '') ?>"
                   autocomplete="username" required autofocus
                   placeholder="Email address">
        </div>
        <?php if (isset($errors['identifier'])): ?>
            <div class="field__error"><?= Ui::icon('alert-circle') ?><span><?= Ui::e($errors['identifier']) ?></span></div>
        <?php endif; ?>
    </div>

    <div class="field<?= isset($errors['password']) ? ' is-invalid' : '' ?>">
        <label class="sr-only" for="password">Password</label>
        <div class="input-group auth-box">
            <span class="auth-box__icon" aria-hidden="true"><?= Ui::icon('lock') ?></span>
            <input class="input" type="password" id="password" name="password"
                   autocomplete="current-password" required
                   placeholder="Password">
            <button type="button" class="password-toggle" data-password-toggle="password"
                    aria-label="Show password"><?= Ui::icon('eye') ?></button>
        </div>
        <?php if (isset($errors['password'])): ?>
            <div class="field__error"><?= Ui::icon('alert-circle') ?><span><?= Ui::e($errors['password']) ?></span></div>
        <?php endif; ?>
    </div>

    <div class="auth__row">
        <label class="check auth__remember">
            <input type="checkbox" name="remember" value="1">
            <span class="check__text"><span class="check__title">Keep me signed in</span></span>
        </label>

        <a class="auth__forgot" href="<?= Ui::e(Url::to('/forgot-password')) ?>">Forgot password?</a>
    </div>

    <button type="submit" class="btn btn--primary btn--lg btn--block">
        <span>Log in</span><?= Ui::icon('arrow-right') ?>
    </button>
</form>

<?php if ($demoAccounts !== []): ?>
    <div class="auth__or">or try a demonstration account</div>

    <div class="demo-accounts">
        <div class="demo-accounts__head">
            <?= Ui::icon('info') ?><span>Demonstration accounts</span>
        </div>

        <?php foreach ($demoAccounts as $account): ?>
            <button type="button" class="demo-account"
                    data-demo-email="<?= Ui::e($account['email']) ?>"
                    data-demo-password="<?= Ui::e($account['password']) ?>">
                <?= Ui::avatar($account['name'], 'sm', 'gold') ?>
                <span>
                    <strong><?= Ui::e($account['role']) ?></strong>
                    <span><?= Ui::e($account['email']) ?></span>
                </span>
                <span class="demo-account__use">Use this</span>
            </button>
        <?php endforeach; ?>
    </div>

    <p class="tiny muted mt-2">
        Loaded with the demonstration data &mdash; remove them from Settings &rarr; Demonstration data
        before the system carries real business.
    </p>
<?php endif; ?>

<div class="auth__meta">
    <div class="auth__public">
        <?= Ui::icon('landmark') ?>
        <span>
            <strong>Are you a visitor?</strong>
            Members of the public do not need an account —
            <a href="<?= Ui::e(Url::to('/appointment')) ?>">request an appointment here</a>.
        </span>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-demo-email]').forEach(function (button) {
        button.addEventListener('click', function () {
            document.getElementById('identifier').value = button.dataset.demoEmail;
            document.getElementById('password').value = button.dataset.demoPassword;
            document.getElementById('password').focus();
            window.EAMS.Toast.info('Filled in the ' + button.querySelector('strong').textContent
                + ' details. Press Log in to continue.');
        });
    });
});
</script>
