<?php
/**
 * @var string $selector
 * @var string $token
 * @var string $email
 * @var string $name
 */

use App\Core\Csrf;
use App\Core\Url;
use App\Support\Ui;
?>
<h1>Choose a new password</h1>
<p>Hello <?= Ui::e($name) ?>. You are resetting the password for <strong><?= Ui::e($email) ?></strong>.</p>

<form method="post" action="<?= Ui::e(Url::to('/reset-password')) ?>" data-loading>
    <?= Csrf::field() ?>
    <input type="hidden" name="selector" value="<?= Ui::e($selector) ?>">
    <input type="hidden" name="token" value="<?= Ui::e($token) ?>">

    <div class="field<?= isset($errors['password']) ? ' is-invalid' : '' ?>">
        <label class="field__label" for="password">New password <span class="req">*</span></label>
        <p class="field__hint">At least 10 characters, including a capital letter, a lowercase letter and a number.</p>
        <div class="input-group">
            <input class="input" type="password" id="password" name="password" required
                   data-strength autocomplete="new-password" autofocus>
            <button type="button" class="password-toggle" data-password-toggle="password"
                    aria-label="Show password"><?= Ui::icon('eye') ?></button>
        </div>
        <?php if (isset($errors['password'])): ?>
            <div class="field__error"><?= Ui::icon('alert-circle') ?><span><?= Ui::e($errors['password']) ?></span></div>
        <?php endif; ?>
    </div>

    <?= Ui::field('password_confirmation', 'Confirm the new password', 'password', [
        'required'     => true,
        'errors'       => $errors ?? [],
        'autocomplete' => 'new-password',
    ]) ?>

    <button type="submit" class="btn btn--primary btn--lg btn--block">
        <?= Ui::icon('shield-check') ?><span>Save the new password</span>
    </button>
</form>

<div class="auth__meta">
    <p style="margin:0" class="small">
        Signing in elsewhere will be required again after this change — any "keep me signed in"
        sessions are ended.
    </p>
</div>
