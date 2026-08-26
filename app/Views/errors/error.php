<?php
/**
 * A single, friendly error page for every status code.
 *
 * @var int         $status
 * @var string      $message
 * @var string|null $reference
 * @var string|null $debugDetail
 */

use App\Core\Auth;
use App\Core\Url;
use App\Support\Ui;

$status = (int) ($status ?? 500);

$copy = match ($status) {
    403 => [
        'heading' => 'You do not have access to this page',
        'icon'    => 'lock',
        'variant' => 'warn',
        'help'    => 'If you believe you should be able to see it, ask the Secretary or the system administrator to check your role.',
    ],
    404 => [
        'heading' => 'We could not find that page',
        'icon'    => 'search',
        'variant' => 'info',
        'help'    => 'The link may be out of date, or the record may have been removed. Try starting again from the dashboard.',
    ],
    405 => [
        'heading' => 'That action is not available here',
        'icon'    => 'ban',
        'variant' => 'warn',
        'help'    => 'Please go back and try the action from the page it belongs to.',
    ],
    419 => [
        'heading' => 'Your session expired',
        'icon'    => 'timer',
        'variant' => 'warn',
        'help'    => 'For security, sessions end after a period of inactivity. Please sign in again.',
    ],
    429 => [
        'heading' => 'Too many attempts',
        'icon'    => 'hourglass',
        'variant' => 'warn',
        'help'    => 'This limit protects the office from automated abuse. Please wait a moment and try again.',
    ],
    503 => [
        'heading' => 'The system is temporarily unavailable',
        'icon'    => 'database',
        'variant' => 'danger',
        'help'    => 'This is usually brief. If it continues, the IT Directorate should check that the database service is running.',
    ],
    default => [
        'heading' => 'Something went wrong',
        'icon'    => 'alert-triangle',
        'variant' => 'danger',
        'help'    => 'The problem has been recorded. Please try again; if it happens repeatedly, quote the reference below when you report it.',
    ],
};
?>
<div class="error-page">
    <div class="card card--crested error-page__card">
        <div class="card__body">
            <div class="error-page__icon confirm__icon confirm__icon--<?= Ui::e($copy['variant'] === 'warn' ? '' : $copy['variant']) ?>">
                <?= Ui::icon($copy['icon'], 'icon icon-xl') ?>
            </div>

            <p class="error-page__code"><?= $status ?></p>
            <h1 class="error-page__title"><?= Ui::e($copy['heading']) ?></h1>

            <p class="lede error-page__lede"><?= Ui::e($message ?? '') ?></p>
            <p class="subtle small error-page__help"><?= Ui::e($copy['help']) ?></p>

            <?php if (!empty($reference)): ?>
                <div class="error-page__reference">
                    <div class="eyebrow mb-1">Reference for support</div>
                    <span class="reference" style="font-size:.95rem"><?= Ui::e($reference) ?></span>
                    <button type="button" class="copy-btn" data-copy="<?= Ui::e($reference) ?>"
                            data-copy-label="Error reference">
                        <?= Ui::icon('copy') ?><span>Copy</span>
                    </button>
                </div>
            <?php endif; ?>

            <div class="error-page__actions">
                <?php if (Auth::check()): ?>
                    <a class="btn btn--primary btn--lg" href="<?= Ui::e(Url::to(Auth::homePath())) ?>">
                        <?= Ui::icon('dashboard') ?><span>Back to my dashboard</span>
                    </a>
                <?php else: ?>
                    <a class="btn btn--primary btn--lg" href="<?= Ui::e(Url::to('/appointment')) ?>">
                        <?= Ui::icon('home') ?><span>Go to the appointment portal</span>
                    </a>
                    <a class="btn btn--secondary btn--lg" href="<?= Ui::e(Url::to('/login')) ?>">
                        <?= Ui::icon('log-in') ?><span>Staff sign-in</span>
                    </a>
                <?php endif; ?>

                <button type="button" class="btn btn--ghost btn--lg" onclick="history.back()">
                    <?= Ui::icon('arrow-left') ?><span>Go back</span>
                </button>
            </div>

            <?php if (!empty($debugDetail)): ?>
                <div class="error-page__debug">
                    <div class="notice notice--warn mb-2">
                        <?= Ui::icon('alert-triangle') ?>
                        <div>
                            <div class="notice__title">Developer detail</div>
                            <p>This appears because <code class="mono">APP_DEBUG</code> is on. Turn it off in
                            <code class="mono">.env</code> before this system is used in production.</p>
                        </div>
                    </div>
                    <pre class="mono small" style="background:var(--surface-3);border:1px solid var(--line);
                         border-radius:var(--r);padding:.9rem;overflow-x:auto;white-space:pre-wrap;color:var(--ink-600)"><?= Ui::e($debugDetail) ?></pre>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
