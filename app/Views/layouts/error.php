<?php
/**
 * Standalone shell for the error pages. Deliberately dependency-free so it can
 * still render when the database or the session is unavailable.
 *
 * @var string $__content
 */

use App\Core\Url;
use App\Support\Ui;
?>
<!doctype html>
<html lang="en" data-base="<?= Ui::e(Url::basePath()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= (int) ($status ?? 500) ?> · <?= Ui::e($officeName ?? 'Office of the Vice-Chancellor') ?></title>
    <link rel="stylesheet" href="<?= Ui::e(Url::asset('css/app.css')) ?>">
    <?= Ui::faviconTags() ?>
</head>
<body>
<div class="portal">
    <header class="portal__masthead">
        <div class="portal__masthead-inner">
            <a class="portal__identity" href="<?= Ui::e(Url::to('/')) ?>" style="color:inherit">
                <span class="brandmark">VVU</span>
                <span>
                    <span class="name"><?= Ui::e($universityName ?? 'Valley View University') ?></span>
                    <span class="office"><?= Ui::e($officeName ?? 'Office of the Vice-Chancellor') ?></span>
                </span>
            </a>
        </div>
    </header>

    <main class="portal__body">
        <div class="portal__inner portal__inner--narrow">
            <?= $__content ?>
        </div>
    </main>
</div>
</body>
</html>
