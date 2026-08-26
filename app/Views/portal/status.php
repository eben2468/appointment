<?php

use App\Core\Csrf;
use App\Core\Dates;
use App\Core\Settings;
use App\Core\Url;
use App\Support\Ui;
?>
<div class="stack">
    <div class="portal-head">
        <?= Ui::breadcrumbs([
            ['label' => 'Appointments', 'href' => '/appointment'],
            ['label' => 'Check status'],
        ]) ?>
        <h1>Check your appointment</h1>
        <p class="lede" style="max-width:58ch">
            Enter your appointment reference together with the email address or telephone number you used
            when you made the request.
        </p>
    </div>

    <div class="grid grid--sidebar-right">
        <form class="card" method="post" action="<?= Ui::e(Url::to('/appointment/status')) ?>" data-loading>
            <?= Csrf::field() ?>

            <div class="card__body">
                <?= Ui::field('reference', 'Appointment reference', 'text', [
                    'required'    => true,
                    'value'       => $old['reference'] ?? '',
                    'errors'      => $errors ?? [],
                    'placeholder' => 'APT-' . Dates::now()->format('Y') . '-000123',
                    'hint'        => 'From the email we sent when your request was received.',
                    'attributes'  => ['style' => 'font-family:var(--font-mono);letter-spacing:.04em'],
                ]) ?>

                <?= Ui::field('contact', 'Email address or telephone number', 'text', [
                    'required' => true,
                    'errors'   => $errors ?? [],
                    'hint'     => 'Whichever you supplied on the request. This confirms the request is yours.',
                ]) ?>

                <button type="submit" class="btn btn--primary btn--lg btn--block mt-3">
                    <?= Ui::icon('search') ?><span>Find my appointment</span>
                </button>
            </div>
        </form>

        <div class="stack">
            <div class="card card--crested">
                <div class="card__body">
                    <p class="eyebrow mb-2">Why we ask for both</p>
                    <p class="small subtle mb-0">
                        Appointment details are confidential. Requiring the reference <em>and</em> a matching
                        contact detail means nobody can look up somebody else's appointment by guessing a
                        reference number.
                    </p>
                </div>
            </div>

            <div class="card card--tint">
                <div class="card__body">
                    <h3 style="font-size:.9rem" class="mb-1">Lost your reference?</h3>
                    <p class="small subtle mb-2">
                        Search your email for a message from the Office of the Vice-Chancellor, including the
                        junk folder. If you still cannot find it, telephone the office.
                    </p>
                    <p class="small mb-0">
                        <strong><?= Ui::e((string) Settings::get('contact_phone', '')) ?></strong><br>
                        <a href="mailto:<?= Ui::e((string) Settings::get('contact_email', '')) ?>"><?= Ui::e((string) Settings::get('contact_email', '')) ?></a>
                    </p>
                </div>
            </div>

            <div class="card">
                <div class="card__body">
                    <h3 style="font-size:.9rem" class="mb-1">Have not made a request yet?</h3>
                    <a class="btn btn--secondary btn--block mt-1" href="<?= Ui::e(Url::to('/appointment/request')) ?>">
                        <?= Ui::icon('calendar-plus') ?><span>Request an appointment</span>
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
