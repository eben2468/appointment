<?php
/** @var string $maskedEmail */

use App\Core\Csrf;
use App\Core\Url;
use App\Support\Ui;
?>
<h1>Two-step verification</h1>
<p>For added security we have emailed a six-character code to <strong><?= Ui::e($maskedEmail) ?></strong>.
Enter it below to finish signing in.</p>

<form method="post" action="<?= Ui::e(Url::to('/login/verify')) ?>" data-loading>
    <?= Csrf::field() ?>

    <div class="field">
        <label class="field__label" for="code">Verification code</label>
        <input class="code-input" type="text" id="code" name="code" maxlength="6"
               inputmode="text" autocomplete="one-time-code" autocapitalize="characters"
               spellcheck="false" required autofocus>
        <p class="field__hint mt-1">The code expires ten minutes after it was sent.</p>
    </div>

    <button type="submit" class="btn btn--primary btn--lg btn--block">
        <?= Ui::icon('shield-check') ?><span>Verify and sign in</span>
    </button>
</form>

<div class="auth__meta row row--between">
    <form method="post" action="<?= Ui::e(Url::to('/login/verify/resend')) ?>">
        <?= Csrf::field() ?>
        <button type="submit" class="btn btn--ghost btn--sm">
            <?= Ui::icon('refresh') ?><span>Send a new code</span>
        </button>
    </form>

    <form method="post" action="<?= Ui::e(Url::to('/logout')) ?>">
        <?= Csrf::field() ?>
        <button type="submit" class="btn btn--ghost btn--sm">Start again</button>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var input = document.getElementById('code');
    if (!input) return;

    input.addEventListener('input', function () {
        input.value = input.value.toUpperCase().replace(/[^A-Z0-9]/g, '');
        if (input.value.length === 6) input.form.requestSubmit();
    });
});
</script>
