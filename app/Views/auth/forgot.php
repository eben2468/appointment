<?php

use App\Core\Csrf;
use App\Core\Url;
use App\Support\Ui;
?>
<h1>Reset your password</h1>
<p>Enter the email address on your account and we will send you a link to choose a new password.</p>

<form method="post" action="<?= Ui::e(Url::to('/forgot-password')) ?>" data-loading>
    <?= Csrf::field() ?>

    <div class="field<?= isset($errors['email']) ? ' is-invalid' : '' ?>">
        <label class="sr-only" for="f-email">Email address</label>
        <div class="input-group auth-box">
            <span class="auth-box__icon" aria-hidden="true"><?= Ui::icon('mail') ?></span>
            <input class="input" type="email" id="f-email" name="email"
                   value="<?= Ui::e($old['email'] ?? '') ?>"
                   required autocomplete="username" autofocus
                   placeholder="name@vvu.edu.gh">
        </div>
        <?php if (isset($errors['email'])): ?>
            <div class="field__error"><?= Ui::icon('alert-circle') ?><span><?= Ui::e($errors['email']) ?></span></div>
        <?php endif; ?>
    </div>

    <button type="submit" class="btn btn--primary btn--lg btn--block">
        <?= Ui::icon('mail') ?><span>Send the reset link</span>
    </button>
</form>

<?= Ui::notice(
    'For your protection we do not say whether an address is registered. If you do not receive an email '
    . 'within a few minutes, check your junk folder or contact the IT Directorate.',
    'info',
    'What happens next'
) ?>

<div class="auth__meta">
    <a href="<?= Ui::e(Url::to('/login')) ?>"><?= Ui::icon('arrow-left') ?> Back to sign in</a>
</div>
