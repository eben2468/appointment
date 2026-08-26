<?php
/**
 * The briefing sheet the Secretary prints for the Vice-Chancellor.
 *
 * @var array       $appointment
 * @var array       $notes
 * @var array|null  $briefing
 * @var string|null $qrSvg
 */

use App\Core\Dates;
use App\Core\Settings;
use App\Services\NotificationService;
use App\Support\Ui;
?>
<div class="card card--crested" style="margin-top:1.2rem">
    <div class="card__body" style="padding:2rem">

        <div class="row row--between row--top mb-4">
            <div>
                <p class="eyebrow mb-1"><?= Ui::e(Settings::officeName()) ?> — briefing sheet</p>
                <h1 style="font-size:1.4rem;font-family:var(--font-serif);margin-bottom:.25rem">
                    <?= Ui::e($appointment['visitor_name'] ?? $appointment['title']) ?>
                </h1>
                <p class="small subtle mb-0">
                    <?= Ui::e(Dates::humanDate((string) $appointment['appointment_date'])) ?>
                    at <?= Ui::e(Dates::humanRange((string) $appointment['start_time'], (string) $appointment['end_time'])) ?>
                    <span class="dot-sep">·</span><?= Ui::e(NotificationService::locationText($appointment)) ?>
                </p>
            </div>

            <div class="text-right">
                <div class="reference" style="font-size:.95rem"><?= Ui::e($appointment['reference']) ?></div>
                <div class="mt-1"><?= Ui::status((string) $appointment['status']) ?></div>
                <?php if ((int) $appointment['is_private'] === 1): ?>
                    <div class="mt-1"><?= Ui::privateBadge() ?></div>
                <?php endif; ?>
            </div>
        </div>

        <div class="grid grid--2" style="gap:1.6rem">
            <div>
                <h2 style="font-size:.8rem;letter-spacing:.08em;text-transform:uppercase;color:var(--ink-500);
                           border-bottom:1px solid var(--line);padding-bottom:.3rem;margin-bottom:.6rem">
                    The visitor
                </h2>

                <dl class="detail-list detail-list--compact">
                    <dt>Name</dt>
                    <dd><strong><?= Ui::e($appointment['visitor_name'] ?? '—') ?></strong></dd>
                    <?php if (!empty($appointment['visitor_position'])): ?>
                        <dt>Position</dt><dd><?= Ui::e($appointment['visitor_position']) ?></dd>
                    <?php endif; ?>
                    <?php if (!empty($appointment['visitor_organization'])): ?>
                        <dt>Organisation</dt><dd><?= Ui::e($appointment['visitor_organization']) ?></dd>
                    <?php endif; ?>
                    <?php if (!empty($appointment['visitor_email'])): ?>
                        <dt>Email</dt><dd><?= Ui::e($appointment['visitor_email']) ?></dd>
                    <?php endif; ?>
                    <?php if (!empty($appointment['visitor_phone'])): ?>
                        <dt>Telephone</dt><dd><?= Ui::e($appointment['visitor_phone']) ?></dd>
                    <?php endif; ?>
                    <?php if (!empty($appointment['visitor_country'])): ?>
                        <dt>Country</dt><dd><?= Ui::e($appointment['visitor_country']) ?></dd>
                    <?php endif; ?>
                    <dt>Party size</dt><dd><?= (int) $appointment['number_of_visitors'] ?></dd>
                </dl>
            </div>

            <div>
                <h2 style="font-size:.8rem;letter-spacing:.08em;text-transform:uppercase;color:var(--ink-500);
                           border-bottom:1px solid var(--line);padding-bottom:.3rem;margin-bottom:.6rem">
                    The meeting
                </h2>

                <dl class="detail-list detail-list--compact">
                    <dt>Category</dt><dd><?= Ui::e($appointment['category_name'] ?? 'Uncategorised') ?></dd>
                    <dt>Format</dt><dd><?= Ui::e(NotificationService::modeLabel((string) $appointment['meeting_mode'])) ?></dd>
                    <dt>Duration</dt><dd><?= Ui::duration((int) $appointment['duration_minutes']) ?></dd>
                    <dt>Priority</dt><dd><?= Ui::e(ucfirst((string) $appointment['priority'])) ?></dd>
                    <dt>Purpose</dt><dd><strong><?= Ui::e($appointment['purpose'] ?: '—') ?></strong></dd>
                </dl>
            </div>
        </div>

        <?php if (!empty($appointment['description'])): ?>
            <h2 class="mt-4" style="font-size:.8rem;letter-spacing:.08em;text-transform:uppercase;color:var(--ink-500);
                       border-bottom:1px solid var(--line);padding-bottom:.3rem;margin-bottom:.6rem">
                What the visitor wrote
            </h2>
            <p style="white-space:pre-line"><?= Ui::e($appointment['description']) ?></p>
        <?php endif; ?>

        <?php if ($briefing !== null && $briefing['statistics']['total'] > 1): ?>
            <h2 class="mt-4" style="font-size:.8rem;letter-spacing:.08em;text-transform:uppercase;color:var(--ink-500);
                       border-bottom:1px solid var(--line);padding-bottom:.3rem;margin-bottom:.6rem">
                History with this office
            </h2>

            <div class="facts mb-3">
                <div class="fact">
                    <span class="fact__label">Total requests</span>
                    <span class="fact__value"><?= (int) $briefing['statistics']['total'] ?></span>
                </div>
                <div class="fact">
                    <span class="fact__label">Meetings held</span>
                    <span class="fact__value"><?= (int) $briefing['statistics']['completed'] ?></span>
                </div>
                <div class="fact">
                    <span class="fact__label">Last met</span>
                    <span class="fact__value">
                        <?= $briefing['statistics']['last_visit'] === null ? 'First visit'
                            : Ui::e(Dates::humanDate((string) $briefing['statistics']['last_visit']['appointment_date'])) ?>
                    </span>
                </div>
                <?php if ($briefing['statistics']['no_show'] > 0): ?>
                    <div class="fact">
                        <span class="fact__label">No-shows</span>
                        <span class="fact__value"><?= (int) $briefing['statistics']['no_show'] ?></span>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($briefing['previous'] !== []): ?>
                <table class="table table--compact">
                    <thead><tr><th>Date</th><th>Subject</th><th>Outcome</th></tr></thead>
                    <tbody>
                    <?php foreach ($briefing['previous'] as $previous): ?>
                        <tr>
                            <td class="nowrap"><?= Ui::e(Dates::shortDate((string) $previous['appointment_date'])) ?></td>
                            <td><?= Ui::e($previous['title']) ?></td>
                            <td><?= Ui::e(Ui::outcomeLabel($previous['outcome'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>

            <?php if ($briefing['outstanding'] !== []): ?>
                <h2 class="mt-4" style="font-size:.8rem;letter-spacing:.08em;text-transform:uppercase;color:var(--ink-500);
                           border-bottom:1px solid var(--line);padding-bottom:.3rem;margin-bottom:.6rem">
                    Outstanding follow-ups
                </h2>
                <ul style="margin:0;padding-left:1.2rem">
                    <?php foreach ($briefing['outstanding'] as $task): ?>
                        <li style="margin-bottom:.3rem">
                            <?= Ui::e($task['task']) ?>
                            <span class="muted small">
                                — due <?= Ui::e(Dates::shortDate((string) $task['due_date'])) ?>,
                                <?= Ui::e(trim(($task['first_name'] ?? '') . ' ' . ($task['last_name'] ?? '')) ?: 'unassigned') ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        <?php endif; ?>

        <?php $briefingNotes = array_filter($notes, static fn (array $n): bool => in_array($n['note_type'], ['briefing', 'outcome'], true)); ?>
        <?php if ($briefingNotes !== []): ?>
            <h2 class="mt-4" style="font-size:.8rem;letter-spacing:.08em;text-transform:uppercase;color:var(--ink-500);
                       border-bottom:1px solid var(--line);padding-bottom:.3rem;margin-bottom:.6rem">
                Notes for the Vice-Chancellor
            </h2>

            <?php foreach ($briefingNotes as $note): ?>
                <div style="margin-bottom:.8rem">
                    <div class="small strong">
                        <?= Ui::e($note['author_name'] ?? 'Office') ?>
                        <span class="muted">— <?= Ui::e(Dates::humanStamp((string) $note['created_at'])) ?></span>
                    </div>
                    <div style="white-space:pre-line"><?= Ui::e($note['note']) ?></div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <div class="divider mt-4"></div>

        <div class="row row--between">
            <span class="tiny muted">
                <?= Ui::e(Settings::officeName()) ?>, <?= Ui::e(Settings::universityName()) ?><br>
                Prepared <?= Ui::e(Dates::now()->format('j M Y, H:i')) ?> ·
                <strong>Confidential — for the Vice-Chancellor's use</strong>
            </span>

            <?php if ($qrSvg !== null): ?>
                <figure class="qr-panel" style="margin:0;padding:.4rem">
                    <div style="width:88px;height:88px"><?= $qrSvg ?></div>
                </figure>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="row no-print mt-3" style="justify-content:center">
    <button type="button" class="btn btn--primary" onclick="window.print()">
        <?= Ui::icon('printer') ?><span>Print</span>
    </button>
    <a class="btn btn--secondary" href="<?= Ui::e(\App\Core\Url::to('/appointments/' . (int) $appointment['id'] . '/pdf')) ?>">
        <?= Ui::icon('download') ?><span>Download as PDF</span>
    </a>
    <button type="button" class="btn btn--ghost" onclick="window.close()">Close</button>
</div>
