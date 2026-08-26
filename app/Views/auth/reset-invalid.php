<?php

use App\Core\Url;
use App\Support\Ui;
?>
<h1>That link has expired</h1>
<p>Password reset links are valid for a short time and can be used only once.</p>

<?= Ui::notice(
    'This is normal if the link is more than forty-five minutes old, or if it has already been used. '
    . 'Please request a new one.',
    'warn',
    'Nothing has changed'
) ?>

<a class="btn btn--primary btn--lg btn--block mt-3" href="<?= Ui::e(Url::to('/forgot-password')) ?>">
    <?= Ui::icon('refresh') ?><span>Request a new link</span>
</a>

<div class="auth__meta">
    <a href="<?= Ui::e(Url::to('/login')) ?>"><?= Ui::icon('arrow-left') ?> Back to sign in</a>
</div>
