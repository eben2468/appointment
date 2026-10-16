<?php
/**
 * The sign-in shell: a full-bleed institutional scene beside a quiet form.
 *
 * @var string $__content
 * @var string $title
 */

use App\Core\Csrf;
use App\Core\Dates;
use App\Core\Settings;
use App\Core\Url;
use App\Support\Ui;

$logo  = $logoUrl ?? null;
$photo = $loginImageUrl ?? null;

$university = $universityName ?? 'Valley View University';
$office     = $officeName ?? 'Office of the Vice-Chancellor';

// The dark overlay that carries the scene. It is always laid down — over the
// uploaded photograph, or over the drawn campus when none has been uploaded —
// so the wordmark keeps its contrast whatever the picture happens to be.
$scrim = Settings::isReady() ? Settings::loginImageOverlay() / 100 : .62;

// The monogram, used when no logo has been uploaded: the initials of the
// institution's name, at most three letters.
$initials = '';
foreach (preg_split('/\s+/', trim($university)) ?: [] as $word) {
    if ($word !== '' && ctype_alpha($word[0])) {
        $initials .= strtoupper($word[0]);
    }
}
$initials = substr($initials, 0, 3) ?: 'VVU';
?>
<!doctype html>
<html lang="en" data-base="<?= Ui::e(Url::basePath()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="<?= Ui::e(Csrf::token()) ?>">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#0B1F3A">
    <title><?= Ui::e(($title ?? 'Sign in') . ' · ' . ($appName ?? 'EAMS')) ?></title>
    <link rel="stylesheet" href="<?= Ui::e(Url::asset('css/app.css')) ?>">
    <?= Ui::faviconTags() ?>
</head>
<body>
<div class="auth">
    <?php if ($photo !== null): ?>
        <div class="auth__photo" style="background-image:url('<?= Ui::e($photo) ?>')" aria-hidden="true"></div>
    <?php endif; ?>

    <div class="auth__scrim" style="opacity:<?= Ui::e((string) round($scrim, 3)) ?>" aria-hidden="true"></div>

    <main class="auth__panel" id="main-content">
        <header class="auth__brand">
            <span class="auth__mark<?= $logo !== null ? ' auth__mark--image' : '' ?>">
                <?php if ($logo !== null): ?>
                    <img src="<?= Ui::e($logo) ?>" alt="">
                <?php else: ?>
                    <?= Ui::e($initials) ?>
                <?php endif; ?>
            </span>

            <span class="auth__brand-rule" aria-hidden="true"></span>

            <span class="auth__brand-text">
                <span class="auth__kicker"><?= Ui::e($university) ?></span>
                <span class="auth__wordmark">Appointments</span>
                <span class="auth__tagline"><?= Ui::e($office) ?></span>
            </span>
        </header>

        <div class="auth__card">
            <?= $__content ?>
        </div>
    </main>

    <footer class="auth__foot">
        &copy; <?= Dates::now()->format('Y') ?> <?= Ui::e($university) ?>. All rights reserved.
    </footer>
</div>

<?php if (!empty($flashes)): ?>
    <script type="application/json" data-flashes><?= json_encode($flashes, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php endif; ?>

<script src="<?= Ui::e(Url::asset('js/app.js')) ?>" defer></script>
</body>
</html>
