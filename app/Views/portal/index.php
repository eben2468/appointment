<?php
/**
 * The public homepage.
 *
 * Laid out as a landing page: a photographic banner with the invitation over
 * it, a card of practical facts lifted across its lower edge, a strip of
 * assurances, the office's own description beside a picture, the four steps,
 * and a closing invitation. Every photograph is optional — Settings → General
 * supplies them, and the page falls back to its own artwork without them.
 *
 * @var bool   $portalOpen
 * @var array  $window
 * @var array  $categories
 * @var array  $images      hero | about | cta, each a URL or null
 * @var int    $heroScrim   0-100, how strongly the colour sits over the banner
 */

use App\Core\Dates;
use App\Core\Settings;
use App\Core\Url;
use App\Support\Ui;

$hero  = $images['hero']  ?? null;
$about = $images['about'] ?? null;
$cta   = $images['cta']   ?? null;

$scrim = round(max(0, min(100, $heroScrim)) / 100, 3);

$notice   = Settings::int('min_notice_hours', 24);
$horizon  = Settings::int('max_advance_days', 120);
$earliest = Dates::humanDate($window['min']);

// The assurances strip. Content unchanged from the notes that were here before,
// only presented as cards rather than as a run of paragraphs.
$assurances = [
    ['clock', 'Give at least ' . $notice . ' hours&rsquo; notice',
        'Requests for the same day cannot be accepted online.'],
    ['calendar', 'Up to ' . $horizon . ' days ahead',
        'Earliest available: ' . Ui::e($earliest) . '.'],
    ['file-text', 'Say clearly what the matter is',
        'A specific purpose helps the office prepare, and gets you a faster answer.'],
    ['mail', 'Watch for our email',
        'We aim to respond within two working days.'],
];

$steps = [
    ['01', 'search', 'Tell us about yourself',
        'Your name, how to reach you, and the organisation you represent if any.'],
    ['02', 'calendar', 'Choose a date and time',
        'The calendar shows only times the Vice-Chancellor is genuinely free. Offer an alternative in case '
        . 'your first choice changes.'],
    ['03', 'file-text', 'Describe the matter',
        'Set out what you wish to discuss and attach any supporting document.'],
    ['04', 'check-circle', 'Keep your reference',
        'You will be given a reference to check progress at any time.'],
];
?>
<div class="lp">

    <?php // ------------------------------------------------------------ banner ?>
    <section class="lp-hero<?= $hero !== null ? ' lp-hero--photo' : '' ?>"
             <?php if ($hero !== null): ?>style="background-image:url('<?= Ui::e($hero) ?>')"<?php endif; ?>>
        <span class="lp-hero__scrim" style="opacity:<?= Ui::e((string) $scrim) ?>" aria-hidden="true"></span>

        <div class="lp-hero__inner">
            <span class="lp-pill">
                <?= Ui::icon('landmark') ?>Request &middot; Meet &middot; Resolve
            </span>

            <h1>
                Request an appointment<br>
                with the <span class="lp-underline">Vice-Chancellor</span>
            </h1>

            <p>
                Submit a request to meet with the Vice-Chancellor. Your request will be reviewed by the
                Office of the Vice-Chancellor, and you will receive a written response by email.
            </p>

            <div class="lp-hero__actions">
                <?php if ($portalOpen): ?>
                    <a class="btn btn--primary btn--lg" href="<?= Ui::e(Url::to('/appointment/request')) ?>">
                        <?= Ui::icon('calendar-plus') ?><span>Request an appointment</span>
                    </a>
                <?php else: ?>
                    <span class="btn btn--primary btn--lg is-disabled">
                        <?= Ui::icon('calendar-x') ?><span>Requests are closed</span>
                    </span>
                <?php endif; ?>

                <a class="btn btn--ghost-light btn--lg" href="<?= Ui::e(Url::to('/appointment/status')) ?>">
                    <?= Ui::icon('search') ?><span>Check appointment status</span>
                </a>
            </div>
        </div>

        <?php // The floating chip, as on any such page — here it carries a fact. ?>
        <div class="lp-hero__chip">
            <span class="lp-hero__chip-icon"><?= Ui::icon('calendar-check') ?></span>
            <span>
                <strong><?= Ui::e($earliest) ?></strong>
                Earliest available date
            </span>
        </div>
    </section>

    <?php // ------------------------------------ the practical facts, lifted up ?>
    <section class="lp-bar" aria-label="At a glance">
        <div class="lp-bar__item">
            <span class="lp-bar__icon" aria-hidden="true"><?= Ui::icon('calendar-check') ?></span>
            <span class="lp-bar__label">Earliest date</span>
            <span class="lp-bar__value"><?= Ui::e($earliest) ?></span>
        </div>
        <div class="lp-bar__item">
            <span class="lp-bar__icon" aria-hidden="true"><?= Ui::icon('clock') ?></span>
            <span class="lp-bar__label">Notice required</span>
            <span class="lp-bar__value"><?= $notice ?> hours</span>
        </div>
        <div class="lp-bar__item">
            <span class="lp-bar__icon" aria-hidden="true"><?= Ui::icon('calendar') ?></span>
            <span class="lp-bar__label">Booking horizon</span>
            <span class="lp-bar__value"><?= $horizon ?> days ahead</span>
        </div>
        <div class="lp-bar__item">
            <span class="lp-bar__icon" aria-hidden="true"><?= Ui::icon('check-circle') ?></span>
            <span class="lp-bar__label">Requests</span>
            <span class="lp-bar__value <?= $portalOpen ? 'is-open' : 'is-closed' ?>">
                <?= $portalOpen ? 'Open' : 'Closed' ?>
            </span>
        </div>

        <a class="btn btn--primary lp-bar__cta"
           href="<?= Ui::e(Url::to($portalOpen ? '/appointment/request' : '/appointment/status')) ?>">
            <?= Ui::icon($portalOpen ? 'calendar-plus' : 'search') ?>
            <span><?= $portalOpen ? 'Start a request' : 'Check status' ?></span>
        </a>
    </section>

    <?php if (!$portalOpen): ?>
        <?= Ui::notice(
            (string) Settings::get('portal_closed_notice', 'The office is not accepting new requests at present.'),
            'warn',
            'Not accepting requests'
        ) ?>
    <?php endif; ?>

    <?php // ------------------------------------------------- assurances strip ?>
    <section class="lp-assure" aria-label="Before you request">
        <?php foreach ($assurances as [$iconName, $heading, $note]): ?>
            <div class="lp-assure__card">
                <span class="lp-assure__icon"><?= Ui::icon($iconName) ?></span>
                <strong><?= $heading ?></strong>
                <span><?= $note ?></span>
            </div>
        <?php endforeach; ?>
    </section>

    <?php // --------------------------------- what the office handles, and a picture ?>
    <section class="lp-split">
        <div class="lp-split__text">
            <p class="lp-eyebrow">Why this office</p>

            <h2>More than a<br>diary entry</h2>

            <p class="lp-lede">
                Choosing the right category helps your request reach the right desk. These are the matters the
                Office of the Vice-Chancellor takes directly.
            </p>

            <ul class="lp-ticks">
                <?php foreach ($categories as $category): ?>
                    <li>
                        <span class="lp-tick" style="background:<?= Ui::e($category['colour']) ?>">
                            <?= Ui::icon('check') ?>
                        </span>
                        <?= Ui::e($category['name']) ?>
                    </li>
                <?php endforeach; ?>
            </ul>

            <p class="small subtle">
                Matters that fall to another office &mdash; admissions, examination results, fees, or staff
                grievances at first instance &mdash; are usually referred on, which takes longer. If you are
                unsure, telephone the office on
                <strong><?= Ui::e((string) Settings::get('contact_phone', '')) ?></strong>.
            </p>

            <a class="btn btn--primary btn--lg mt-2" href="<?= Ui::e(Url::to('/appointment/request')) ?>">
                <?= Ui::icon('arrow-right') ?><span>Start a request</span>
            </a>
        </div>

        <div class="lp-split__figure<?= $about === null ? ' is-drawn' : '' ?>"
             <?php if ($about !== null): ?>style="background-image:url('<?= Ui::e($about) ?>')"<?php endif; ?>
             role="presentation"></div>
    </section>

    <?php // -------------------------------------------------------- the steps ?>
    <section class="lp-steps">
        <p class="lp-eyebrow lp-eyebrow--centre">How it works</p>
        <h2 class="lp-heading">Request an appointment in four steps</h2>

        <div class="lp-steps__grid">
            <?php foreach ($steps as [$number, $iconName, $heading, $copy]): ?>
                <article class="lp-step">
                    <span class="lp-step__icon"><?= Ui::icon($iconName) ?></span>
                    <span class="lp-step__no"><?= Ui::e($number) ?></span>
                    <h3><?= Ui::e($heading) ?></h3>
                    <p><?= Ui::e($copy) ?></p>
                </article>
            <?php endforeach; ?>
        </div>

        <p class="lp-steps__note">
            Your reference looks like
            <span class="reference">APT-<?= Dates::now()->format('Y') ?>-000123</span> &mdash; keep it safe.
        </p>
    </section>

    <?php // --------------------------------------------- the closing invitation ?>
    <section class="lp-cta<?= $cta !== null ? ' lp-cta--photo' : '' ?>"
             <?php if ($cta !== null): ?>style="background-image:url('<?= Ui::e($cta) ?>')"<?php endif; ?>>
        <span class="lp-cta__scrim" aria-hidden="true"></span>

        <div class="lp-cta__inner">
            <span class="lp-cta__mark"><?= Ui::icon('landmark', 'icon icon-lg') ?></span>

            <div class="lp-cta__text">
                <h2>Already made a request?</h2>
                <p>
                    Enter your reference together with the email address or telephone number you used, and you
                    will see the current position &mdash; received, under review, approved, rescheduled or completed.
                </p>
            </div>

            <a class="btn btn--light btn--lg" href="<?= Ui::e(Url::to('/appointment/status')) ?>">
                <?= Ui::icon('search') ?><span>Check appointment status</span>
            </a>
        </div>
    </section>
</div>
