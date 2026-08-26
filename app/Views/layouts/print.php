<?php
/**
 * The shell for anything meant to leave the building on paper: the visitor's
 * appointment pass and the Vice-Chancellor's briefing sheet.
 *
 * It is deliberately spare — a letterhead, the document, and a footer line —
 * and it is laid out for A4 first, with the screen view simply showing the
 * sheet on a desk.
 *
 * @var string      $__content
 * @var string      $title
 * @var string|null $documentKind  Short label printed beside the letterhead
 */

use App\Core\Dates;
use App\Core\Url;
use App\Support\Ui;

$logo = $logoUrl ?? null;
$kind = $documentKind ?? 'Official document';
?>
<!doctype html>
<html lang="en" data-base="<?= Ui::e(Url::basePath()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <?php // The title is what the browser prints in its own page header. ?>
    <title><?= Ui::e(($title ?? 'Document') . ' · ' . ($universityName ?? 'Valley View University')) ?></title>
    <link rel="stylesheet" href="<?= Ui::e(Url::asset('css/app.css')) ?>">
    <?= Ui::faviconTags() ?>
</head>
<body class="is-print-page">
<div class="sheet">
    <header class="sheet__letterhead">
        <span class="brandmark">
            <?php if ($logo !== null): ?>
                <img src="<?= Ui::e($logo) ?>" alt="">
            <?php else: ?>
                VVU
            <?php endif; ?>
        </span>

        <span class="sheet__identity">
            <span class="name"><?= Ui::e($universityName ?? 'Valley View University') ?></span>
            <span class="office"><?= Ui::e($officeName ?? 'Office of the Vice-Chancellor') ?></span>
        </span>

        <span class="sheet__kind"><?= Ui::e($kind) ?></span>
    </header>

    <main class="sheet__body">
        <?= $__content ?>
    </main>

    <footer class="sheet__foot">
        <span><?= Ui::e($universityName ?? 'Valley View University') ?> &middot; <?= Ui::e($officeName ?? 'Office of the Vice-Chancellor') ?></span>
        <span>Printed <?= Ui::e(Dates::now()->format('j F Y, H:i')) ?></span>
    </footer>
</div>
</body>
</html>
