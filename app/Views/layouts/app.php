<?php
/**
 * The signed-in application shell: sidebar, top bar, page content.
 *
 * @var string      $__content
 * @var string      $title
 * @var array|null  $currentUser
 * @var array        $flashes
 */

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Dates;
use App\Core\Url;
use App\Core\View;
use App\Support\Ui;

$pageTitle = ($title ?? 'Dashboard') . ' · ' . ($appName ?? 'EAMS');
?>
<!doctype html>
<html lang="en" data-base="<?= Ui::e(Url::basePath()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="<?= Ui::e(Csrf::token()) ?>">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#0B1F3A">
    <title><?= Ui::e($pageTitle) ?></title>
    <link rel="stylesheet" href="<?= Ui::e(Url::asset('css/app.css')) ?>">
    <?= Ui::faviconTags() ?>
</head>
<body>
<a class="skip-link" href="#main-content">Skip to the main content</a>

<div class="shell">
    <?= View::partial('partials/sidebar') ?>

    <div class="shell__main">
        <?= View::partial('partials/topbar', ['title' => $title ?? 'Dashboard']) ?>

        <main class="page<?= isset($pageClass) ? ' ' . Ui::e($pageClass) : '' ?>" id="main-content">
            <?= $__content ?>
        </main>

        <?php if (!empty($mobileActions)): ?>
            <div class="mobile-actions"><?= $mobileActions ?></div>
        <?php endif; ?>
    </div>
</div>

<?= View::partial('partials/bottomnav') ?>

<?php if (!empty($flashes)): ?>
    <script type="application/json" data-flashes><?= json_encode($flashes, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php endif; ?>

<script src="<?= Ui::e(Url::asset('js/app.js')) ?>" defer></script>
<?= $inlineScript ?? '' ?>
</body>
</html>
