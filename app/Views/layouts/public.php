<?php
/**
 * The public-facing portal shell.
 *
 * @var string $__content
 * @var string $title
 */

use App\Core\Csrf;
use App\Core\Dates;
use App\Core\Settings;
use App\Core\Url;
use App\Support\Ui;

$logo = $logoUrl ?? null;
$contactEmail = (string) Settings::get('contact_email', '');
$contactPhone = (string) Settings::get('contact_phone', '');
$address      = (string) Settings::get('office_address', '');

// The homepage carries its own full-bleed banner; every other portal page
// opens on a band of the campus photograph that its heading stands on.
$isHome     = isset($request) && $request->path() === '/appointment';
$bandPhoto  = Settings::isReady() ? (Settings::portalImageUrl('hero') ?? Settings::loginImageUrl()) : null;
$portalAttr = $bandPhoto !== null ? ' style="--portal-photo:url(\'' . Ui::e($bandPhoto) . '\')"' : '';
?>
<!doctype html>
<html lang="en" data-base="<?= Ui::e(Url::basePath()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="<?= Ui::e(Csrf::token()) ?>">
    <meta name="theme-color" content="#1E3A8A">
    <meta name="description" content="Request an appointment with the Vice-Chancellor of <?= Ui::e($universityName ?? 'Valley View University') ?>.">
    <title><?= Ui::e(($title ?? 'Appointments') . ' · ' . ($officeName ?? 'Office of the Vice-Chancellor')) ?></title>
    <link rel="stylesheet" href="<?= Ui::e(Url::asset('css/app.css')) ?>">
    <?= Ui::faviconTags() ?>
</head>
<body>
<a class="skip-link" href="#main-content">Skip to the main content</a>

<div class="portal <?= $isHome ? 'portal--home' : 'portal--inner' ?>"<?= $portalAttr ?>>
    <header class="portal__masthead">
        <div class="portal__masthead-inner">
            <a class="portal__identity" href="<?= Ui::e(Url::to('/appointment')) ?>" style="color:inherit">
                <span class="brandmark">
                    <?php if ($logo !== null): ?>
                        <img src="<?= Ui::e($logo) ?>" alt="">
                    <?php else: ?>
                        VVU
                    <?php endif; ?>
                </span>
                <span>
                    <span class="name"><?= Ui::e($universityName ?? 'Valley View University') ?></span>
                    <span class="office"><?= Ui::e($officeName ?? 'Office of the Vice-Chancellor') ?></span>
                </span>
            </a>

            <nav class="portal__nav" aria-label="Portal">
                <a href="<?= Ui::e(Url::to('/appointment')) ?>"
                   class="<?= $isHome ? 'is-active' : '' ?>">Home</a>
                <a href="<?= Ui::e(Url::to('/appointment/request')) ?>"
                   class="<?= Url::isActive('/appointment/request') ? 'is-active' : '' ?>">
                    <span class="portal__nav-long">Request an appointment</span>
                    <span class="portal__nav-short">Request</span>
                </a>
                <a href="<?= Ui::e(Url::to('/appointment/status')) ?>"
                   class="<?= Url::isActive('/appointment/status') ? 'is-active' : '' ?>">
                    <span class="portal__nav-long">Check status</span>
                    <span class="portal__nav-short">Status</span>
                </a>
            </nav>

            <a class="portal__signin" href="<?= Ui::e(Url::to('/login')) ?>">
                <?= Ui::icon('log-in') ?>
                <span class="portal__nav-long">Staff sign-in</span>
                <span class="portal__nav-short">Sign in</span>
            </a>
        </div>
    </header>

    <main class="portal__body" id="main-content">
        <div class="portal__inner<?= !empty($narrow) ? ' portal__inner--narrow' : '' ?>">
            <?= $__content ?>
        </div>
    </main>

    <footer class="portal__foot">
        <div class="portal__foot-inner">
            <div>
                <h4><?= Ui::e($officeName ?? 'Office of the Vice-Chancellor') ?></h4>
                <p style="margin:0"><?= Ui::e($address) ?></p>
            </div>
            <div>
                <h4>Contact</h4>
                <p style="margin:0">
                    <?php if ($contactPhone !== ''): ?>
                        <?= Ui::e($contactPhone) ?><br>
                    <?php endif; ?>
                    <?php if ($contactEmail !== ''): ?>
                        <a href="mailto:<?= Ui::e($contactEmail) ?>"><?= Ui::e($contactEmail) ?></a>
                    <?php endif; ?>
                </p>
            </div>
            <div>
                <h4>Appointments</h4>
                <p style="margin:0">
                    <a href="<?= Ui::e(Url::to('/appointment/request')) ?>">Make a request</a><br>
                    <a href="<?= Ui::e(Url::to('/appointment/status')) ?>">Check a request</a>
                </p>
            </div>
            <div>
                <h4>Office hours</h4>
                <p style="margin:0">
                    Monday to Thursday, 8:00 am – 5:00 pm<br>
                    Friday, 8:00 am – 2:00 pm<br>
                    Closed at weekends and on public holidays
                </p>
            </div>
        </div>

        <div class="portal__foot-base">
            <span>&copy; <?= Dates::now()->format('Y') ?> <?= Ui::e($universityName ?? 'Valley View University') ?>. All rights reserved.</span>
            <span>Appointment requests are treated in confidence.</span>
        </div>
    </footer>
</div>

<?php if (!empty($flashes)): ?>
    <script type="application/json" data-flashes><?= json_encode($flashes, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php endif; ?>

<script src="<?= Ui::e(Url::asset('js/app.js')) ?>" defer></script>
</body>
</html>
