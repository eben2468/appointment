<?php
/**
 * A one-page confirmation the visitor can print and bring with them.
 *
 * @var array       $appointment
 * @var string|null $qrSvg
 */

use App\Core\Dates;
use App\Core\Settings;
use App\Services\NotificationService;
use App\Support\Ui;

$scheduled = in_array($appointment['status'], ['confirmed', 'rescheduled', 'checked_in'], true);
?>
<div class="card pass">
    <div class="pass__head">
        <div class="pass__identity">
            <h1 class="pass__title"><?= $scheduled ? 'Appointment pass' : 'Appointment request' ?></h1>
            <p class="pass__sub">
                <?= $scheduled
                    ? 'Present this sheet at reception'
                    : 'Not yet scheduled &mdash; keep this for your records' ?>
            </p>
        </div>

        <div class="pass__ref">
            <span class="pass__ref-label">Reference</span>
            <span class="pass__ref-value"><?= Ui::e($appointment['reference']) ?></span>
        </div>
    </div>

    <div class="card__body">
        <?php // Status, date and time first — what the visitor checks at a glance. ?>
        <div class="facts pass__summary">
            <div class="fact">
                <span class="fact__label">Status</span>
                <span class="fact__value"><?= Ui::status((string) $appointment['status']) ?></span>
            </div>
            <div class="fact">
                <span class="fact__label">Date</span>
                <span class="fact__value"><?= Ui::e(Dates::humanDate((string) $appointment['appointment_date'])) ?></span>
            </div>
            <div class="fact">
                <span class="fact__label">Time</span>
                <span class="fact__value">
                    <?= Ui::e(Dates::humanRange((string) $appointment['start_time'], (string) $appointment['end_time'])) ?>
                    <span class="muted">(<?= Ui::duration((int) $appointment['duration_minutes']) ?>)</span>
                </span>
            </div>
        </div>

        <?php // Then the record itself, with the code beside it for reception. ?>
        <div class="pass__body">
            <div class="pass__facts">
                <dl class="detail-list">
                    <?php // Internal engagements carry a title rather than a visitor. ?>
                    <?php if (!empty($appointment['visitor_name'])): ?>
                        <dt>Visitor</dt>
                        <dd><strong><?= Ui::e($appointment['visitor_name']) ?></strong></dd>
                    <?php else: ?>
                        <dt>Meeting</dt>
                        <dd><strong><?= Ui::e($appointment['title']) ?></strong></dd>
                    <?php endif; ?>

                    <?php if (!empty($appointment['visitor_organization'])): ?>
                        <dt>Organisation</dt>
                        <dd><?= Ui::e($appointment['visitor_organization']) ?></dd>
                    <?php endif; ?>

                    <?php if (!empty($appointment['visitor_position'])): ?>
                        <dt>Position</dt>
                        <dd><?= Ui::e($appointment['visitor_position']) ?></dd>
                    <?php endif; ?>

                    <dt>Venue</dt>
                    <dd><?= Ui::e(NotificationService::locationText($appointment)) ?></dd>

                    <dt>Format</dt>
                    <dd><?= Ui::e(NotificationService::modeLabel((string) $appointment['meeting_mode'])) ?></dd>

                    <dt>Category</dt>
                    <dd><?= Ui::e($appointment['category_name'] ?? 'General') ?></dd>

                    <dt>Purpose</dt>
                    <dd><?= Ui::e($appointment['purpose']) ?></dd>

                    <dt>People attending</dt>
                    <dd><?= (int) $appointment['number_of_visitors'] ?></dd>
                </dl>
            </div>

            <?php if ($qrSvg !== null): ?>
                <figure class="qr-panel pass__qr">
                    <div style="width:150px;height:150px"><?= $qrSvg ?></div>
                    <figcaption>Scan at reception</figcaption>
                </figure>
            <?php endif; ?>
        </div>

        <?php if ($scheduled): ?>
            <div class="notice notice--gold mt-4">
                <?= Ui::icon('info') ?>
                <div>
                    <div class="notice__title">On the day</div>
                    <p style="margin:0">
                        Please arrive ten minutes early, bring photo identification, and report to the reception
                        desk in the Administration Block. Present this sheet or the code above so that reception
                        can check you in.
                    </p>
                </div>
            </div>
        <?php endif; ?>

        <div class="divider mt-4"></div>

        <?php // The layout's foot carries the University and the printing time. ?>
        <div class="row row--between small muted">
            <span>
                <?= Ui::e((string) Settings::get('office_address', '')) ?><br>
                <?= Ui::e((string) Settings::get('contact_phone', '')) ?> &middot;
                <?= Ui::e((string) Settings::get('contact_email', '')) ?>
            </span>
            <span class="text-right">This sheet is not transferable.</span>
        </div>
    </div>
</div>

<div class="row no-print mt-3" style="justify-content:center">
    <button type="button" class="btn btn--primary" onclick="window.print()">
        <?= Ui::icon('printer') ?><span>Print this page</span>
    </button>
    <button type="button" class="btn btn--ghost" onclick="window.close()">Close</button>
</div>
