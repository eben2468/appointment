<?php
/** @var string $notice */

use App\Core\Settings;
use App\Core\Url;
use App\Support\Ui;
?>
<div class="card card--crested" style="max-width:640px;margin:1.5rem auto">
    <div class="card__body" style="padding:2.2rem">
        <div class="empty__icon" style="margin-bottom:1rem"><?= Ui::icon('calendar-x', 'icon icon-lg') ?></div>

        <h1 style="font-size:1.35rem;margin-bottom:.5rem">Requests are closed at the moment</h1>

        <p class="lede" style="font-size:.95rem">
            <?= Ui::e($notice !== '' ? $notice : 'The Office of the Vice-Chancellor is not accepting new appointment requests at present.') ?>
        </p>

        <div class="divider"></div>

        <p class="small subtle">
            If your matter is urgent, please telephone the office on
            <strong><?= Ui::e((string) Settings::get('contact_phone', '')) ?></strong>
            or write to
            <a href="mailto:<?= Ui::e((string) Settings::get('contact_email', '')) ?>"><?= Ui::e((string) Settings::get('contact_email', '')) ?></a>.
        </p>

        <div class="row mt-3">
            <a class="btn btn--secondary" href="<?= Ui::e(Url::to('/appointment/status')) ?>">
                <?= Ui::icon('search') ?><span>Check an existing request</span>
            </a>
            <a class="btn btn--ghost" href="<?= Ui::e(Url::to('/appointment')) ?>">
                <?= Ui::icon('arrow-left') ?><span>Back to the portal</span>
            </a>
        </div>
    </div>
</div>
