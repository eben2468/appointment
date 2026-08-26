<?php
/**
 * @var array       $appointment
 * @var string|null $qrSvg
 */

use App\Core\Dates;
use App\Core\Settings;
use App\Core\Url;
use App\Support\Ui;
?>
<div class="stack">
    <div class="card card--crested">
        <div class="confirmation">
            <div class="success-mark"><?= Ui::icon('check', 'icon icon-xl') ?></div>

            <h1 style="font-size:1.42rem">Your appointment request has been received</h1>

            <p class="lede" style="font-size:.95rem;max-width:52ch;margin:.5rem auto 0">
                Thank you, <?= Ui::e(\App\Core\Str::firstName((string) $appointment['visitor_name'])) ?>.
                The Office of the Vice-Chancellor will review your request and reply by email.
            </p>

            <div class="confirmation__reference"><?= Ui::e($appointment['reference']) ?></div>

            <p class="small subtle" style="max-width:46ch;margin:0 auto 1.4rem">
                Please keep this reference. You will need it, together with your email address or telephone
                number, to check the status of your request.
                <button type="button" class="copy-btn" data-copy="<?= Ui::e($appointment['reference']) ?>"
                        data-copy-label="Reference">
                    <?= Ui::icon('copy') ?><span>Copy reference</span>
                </button>
            </p>

            <div class="row" style="justify-content:center">
                <a class="btn btn--primary"
                   href="<?= Ui::e(Url::to('/appointment/track/' . $appointment['public_token'])) ?>">
                    <?= Ui::icon('search') ?><span>Track this request</span>
                </a>
                <a class="btn btn--secondary"
                   href="<?= Ui::e(Url::to('/appointment/print/' . $appointment['public_token'])) ?>" target="_blank" rel="noopener">
                    <?= Ui::icon('printer') ?><span>Print a copy</span>
                </a>
            </div>
        </div>
    </div>

    <div class="grid grid--sidebar-right">
        <div class="card">
            <div class="card__head">
                <h2>What you asked for</h2>
                <?= Ui::status((string) $appointment['status']) ?>
            </div>

            <div class="card__body">
                <dl class="detail-list">
                    <dt>Reference</dt>
                    <dd><?= Ui::reference((string) $appointment['reference'], false) ?></dd>

                    <dt>Requested date</dt>
                    <dd><?= Ui::e(Dates::humanDate((string) $appointment['appointment_date'])) ?></dd>

                    <dt>Requested time</dt>
                    <dd>
                        <?= Ui::e(Dates::humanRange((string) $appointment['start_time'], (string) $appointment['end_time'])) ?>
                        <span class="muted small">(<?= Ui::duration((int) $appointment['duration_minutes']) ?>)</span>
                    </dd>

                    <?php if (!empty($appointment['alternative_date'])): ?>
                        <dt>Alternative offered</dt>
                        <dd>
                            <?= Ui::e(Dates::humanDate((string) $appointment['alternative_date'])) ?>
                            <?php if (!empty($appointment['alternative_time'])): ?>
                                at <?= Ui::e(Dates::humanTime((string) $appointment['alternative_time'])) ?>
                            <?php endif; ?>
                        </dd>
                    <?php endif; ?>

                    <dt>Category</dt>
                    <dd><?= Ui::category($appointment['category_name'] ?? null, $appointment['category_colour'] ?? null) ?></dd>

                    <dt>Purpose</dt>
                    <dd><?= Ui::e($appointment['purpose']) ?></dd>

                    <dt>Format</dt>
                    <dd><?= Ui::modeBadge((string) $appointment['meeting_mode']) ?></dd>

                    <dt>People attending</dt>
                    <dd><?= (int) $appointment['number_of_visitors'] ?></dd>
                </dl>
            </div>
        </div>

        <div class="stack">
            <div class="card">
                <div class="card__head"><h2>What happens next</h2></div>
                <div class="card__body">
                    <div class="tracker">
                        <div class="tracker__step is-done">
                            <div class="tracker__title">Request received</div>
                            <div class="tracker__meta"><?= Ui::e(Dates::humanStamp((string) $appointment['created_at'])) ?></div>
                        </div>
                        <div class="tracker__step is-current">
                            <div class="tracker__title">Under review by the office</div>
                            <div class="tracker__meta">Usually within two working days</div>
                        </div>
                        <div class="tracker__step">
                            <div class="tracker__title">Decision emailed to you</div>
                            <div class="tracker__meta">Approved, rescheduled, or with a reason if declined</div>
                        </div>
                        <div class="tracker__step">
                            <div class="tracker__title">Your meeting</div>
                            <div class="tracker__meta">With reminders beforehand</div>
                        </div>
                    </div>
                </div>
            </div>

            <?php if ($qrSvg !== null): ?>
                <div class="card">
                    <div class="card__body text-center">
                        <p class="eyebrow mb-2">Keep this for reception</p>
                        <figure class="qr-panel" style="margin:0 auto">
                            <?= $qrSvg ?>
                            <figcaption>
                                Present this code at reception once your appointment is confirmed.
                            </figcaption>
                        </figure>
                    </div>
                </div>
            <?php endif; ?>

            <div class="card card--tint">
                <div class="card__body">
                    <h3 style="font-size:.9rem" class="mb-1">Need to change something?</h3>
                    <p class="small subtle mb-0">
                        Telephone the office on <?= Ui::e((string) Settings::get('contact_phone', '')) ?>
                        or write to <a href="mailto:<?= Ui::e((string) Settings::get('contact_email', '')) ?>"><?= Ui::e((string) Settings::get('contact_email', '')) ?></a>,
                        quoting your reference.
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>
