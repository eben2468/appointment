<?php
/**
 * One engagement, in full.
 *
 * @var array      $appointment
 * @var array|null $briefing
 * @var array      $notes
 * @var array      $attachments
 * @var array      $followUps
 */

use App\Core\Auth;
use App\Core\Dates;
use App\Core\Url;
use App\Services\NotificationService;
use App\Support\Ui;

$id     = (int) $appointment['id'];
$status = (string) $appointment['status'];
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([
            ['label' => 'Executive dashboard', 'href' => '/executive'],
            ['label' => 'Brief'],
        ]) ?>

        <div class="row gap-2">
            <h1><?= Ui::e($appointment['visitor_name'] ?? $appointment['title']) ?></h1>
            <?= Ui::status($status) ?>
            <?php if ((int) $appointment['is_private'] === 1): ?><?= Ui::privateBadge() ?><?php endif; ?>
        </div>

        <p class="page-head__meta">
            <?= Ui::e(Dates::humanDate((string) $appointment['appointment_date'])) ?>,
            <?= Ui::e(Dates::humanRange((string) $appointment['start_time'], (string) $appointment['end_time'])) ?>
            <span class="dot-sep">·</span>
            <?= Ui::e(NotificationService::locationText($appointment)) ?>
        </p>
    </div>

    <div class="page-head__actions no-print">
        <button type="button" class="btn btn--secondary" onclick="window.print()">
            <?= Ui::icon('printer') ?><span>Print</span>
        </button>
        <?php if (Auth::can('appointments.view')): ?>
            <a class="btn btn--secondary" href="<?= Ui::e(Url::to('/appointments/' . $id)) ?>">
                <?= Ui::icon('external') ?><span>Full record</span>
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="grid grid--sidebar-right">
    <div class="stack">
        <section class="card card--crested">
            <div class="card__head">
                <div>
                    <p class="eyebrow">The request</p>
                    <h2 style="font-size:1.05rem;margin-top:.2rem"><?= Ui::e($appointment['purpose'] ?: $appointment['title']) ?></h2>
                </div>
                <?= Ui::category($appointment['category_name'] ?? null, $appointment['category_colour'] ?? null) ?>
            </div>

            <div class="card__body">
                <?php if (!empty($appointment['description'])): ?>
                    <p style="white-space:pre-line;font-size:.95rem"><?= Ui::e($appointment['description']) ?></p>
                <?php else: ?>
                    <p class="subtle">No further detail was supplied with the request.</p>
                <?php endif; ?>

                <div class="divider"></div>

                <div class="facts">
                    <div class="fact">
                        <span class="fact__label">Format</span>
                        <span class="fact__value"><?= Ui::e(NotificationService::modeLabel((string) $appointment['meeting_mode'])) ?></span>
                    </div>
                    <div class="fact">
                        <span class="fact__label">Length</span>
                        <span class="fact__value"><?= Ui::duration((int) $appointment['duration_minutes']) ?></span>
                    </div>
                    <div class="fact">
                        <span class="fact__label">Attending</span>
                        <span class="fact__value"><?= (int) $appointment['number_of_visitors'] ?></span>
                    </div>
                    <div class="fact">
                        <span class="fact__label">Priority</span>
                        <span class="fact__value"><?= Ui::e(ucfirst((string) $appointment['priority'])) ?></span>
                    </div>
                </div>
            </div>
        </section>

        <?php if ($briefing !== null && ($briefing['previous'] !== [] || $briefing['notes'] !== [])): ?>
            <section class="card">
                <div class="card__head">
                    <div>
                        <h2>What happened before</h2>
                        <div class="card__head-note">
                            <?= (int) $briefing['statistics']['completed'] ?> previous meeting(s) with this office.
                        </div>
                    </div>
                </div>

                <div class="card__body">
                    <?php if ($briefing['previous'] !== []): ?>
                        <div class="table-wrap mb-3">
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
                        </div>
                    <?php endif; ?>

                    <?php if ($briefing['notes'] !== []): ?>
                        <p class="eyebrow mb-2">Notes from those meetings</p>
                        <div class="timeline">
                            <?php foreach ($briefing['notes'] as $note): ?>
                                <div class="timeline__item timeline__item--info">
                                    <div class="timeline__title"><?= Ui::e($note['author_name'] ?? 'Office') ?></div>
                                    <div class="timeline__meta"><?= Ui::e(Dates::humanStamp((string) $note['created_at'])) ?></div>
                                    <div class="timeline__body" style="white-space:pre-line"><?= Ui::e($note['note']) ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>

        <?php $forMe = array_filter($notes, static fn (array $n): bool => in_array($n['note_type'], ['briefing', 'general'], true)); ?>
        <?php if ($forMe !== []): ?>
            <section class="card">
                <div class="card__head"><h2>Notes on this meeting</h2></div>
                <div class="card__body">
                    <div class="timeline">
                        <?php foreach ($forMe as $note): ?>
                            <div class="timeline__item timeline__item--<?= $note['note_type'] === 'briefing' ? 'ok' : 'info' ?>">
                                <div class="timeline__title">
                                    <?= Ui::e($note['author_name'] ?? 'Office') ?>
                                    <?= Ui::badge(ucfirst((string) $note['note_type']), 'ghost') ?>
                                </div>
                                <div class="timeline__meta"><?= Ui::e(Dates::humanStamp((string) $note['created_at'])) ?></div>
                                <div class="timeline__body" style="white-space:pre-line"><?= Ui::e($note['note']) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>
        <?php endif; ?>
    </div>

    <div class="stack">
        <section class="card">
            <div class="card__head"><h2>Who you are meeting</h2></div>
            <div class="card__body">
                <div class="row row--top gap-2 mb-3">
                    <?= Ui::avatar((string) ($appointment['visitor_name'] ?? '?'), 'lg',
                        (int) ($appointment['visitor_is_vip'] ?? 0) === 1 ? 'gold' : 'solid') ?>
                    <div class="flex-1">
                        <div class="strong"><?= Ui::e($appointment['visitor_name'] ?? 'Internal engagement') ?></div>
                        <?php if (!empty($appointment['visitor_position'])): ?>
                            <div class="small subtle"><?= Ui::e($appointment['visitor_position']) ?></div>
                        <?php endif; ?>
                        <?php if (!empty($appointment['visitor_organization'])): ?>
                            <div class="small subtle"><?= Ui::e($appointment['visitor_organization']) ?></div>
                        <?php endif; ?>
                    </div>
                </div>

                <dl class="detail-list detail-list--compact">
                    <?php if (!empty($appointment['visitor_email'])): ?>
                        <dt>Email</dt><dd><?= Ui::e($appointment['visitor_email']) ?></dd>
                    <?php endif; ?>
                    <?php if (!empty($appointment['visitor_phone'])): ?>
                        <dt>Telephone</dt><dd><?= Ui::e($appointment['visitor_phone']) ?></dd>
                    <?php endif; ?>
                    <?php if (!empty($appointment['visitor_country'])): ?>
                        <dt>Country</dt><dd><?= Ui::e($appointment['visitor_country']) ?></dd>
                    <?php endif; ?>
                </dl>

                <?php if ($briefing !== null): ?>
                    <div class="divider divider--soft"></div>
                    <div class="facts">
                        <div class="fact">
                            <span class="fact__label">Met before</span>
                            <span class="fact__value"><?= (int) $briefing['statistics']['completed'] ?></span>
                        </div>
                        <?php if ($briefing['statistics']['no_show'] > 0): ?>
                            <div class="fact">
                                <span class="fact__label">No-shows</span>
                                <span class="fact__value" style="color:var(--warn)"><?= (int) $briefing['statistics']['no_show'] ?></span>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <?php if ($briefing !== null && $briefing['outstanding'] !== []): ?>
            <section class="card">
                <div class="card__head"><h2>Outstanding promises</h2></div>
                <div class="card__body card__body--tight">
                    <?php foreach ($briefing['outstanding'] as $task): ?>
                        <div class="row row--top gap-1 small" style="padding:.35rem .4rem">
                            <?= Ui::icon('flag') ?>
                            <span class="flex-1">
                                <?= Ui::e($task['task']) ?>
                                <span class="cell-sub">
                                    due <?= Ui::e(Dates::shortDate((string) $task['due_date'])) ?>,
                                    <?= Ui::e(trim(($task['first_name'] ?? '') . ' ' . ($task['last_name'] ?? '')) ?: 'unassigned') ?>
                                </span>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($followUps !== []): ?>
            <section class="card">
                <div class="card__head"><h2>Follow-ups from this meeting</h2></div>
                <div class="card__body card__body--tight">
                    <?php foreach ($followUps as $task): ?>
                        <a class="row row--between small" style="color:inherit;padding:.35rem .4rem"
                           href="<?= Ui::e(Url::to('/follow-ups/' . (int) $task['id'])) ?>">
                            <span class="flex-1 truncate"><?= Ui::e($task['task']) ?></span>
                            <?= Ui::followUpStatus($task) ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($attachments !== []): ?>
            <section class="card">
                <div class="card__head"><h2>Documents supplied</h2></div>
                <div class="card__body card__body--tight">
                    <div class="file-list">
                        <?php foreach ($attachments as $file): ?>
                            <div class="file-item">
                                <?= Ui::icon('paperclip') ?>
                                <a class="file-item__name" target="_blank" rel="noopener"
                                   href="<?= Ui::e(Url::to('/attachments/' . (int) $file['id'])) ?>">
                                    <?= Ui::e($file['original_name']) ?>
                                </a>
                                <span class="file-item__size"><?= Ui::bytes((int) $file['size_bytes']) ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <?php if (!in_array($status, ['completed', 'cancelled', 'declined', 'no_show'], true)): ?>
            <section class="card no-print">
                <div class="card__body stack stack--tight">
                    <?php if (Auth::can('appointments.notes')): ?>
                        <button type="button" class="btn btn--secondary btn--block"
                                data-modal-load="/appointments/<?= $id ?>/panel/note">
                            <?= Ui::icon('edit') ?><span>Add a note</span>
                        </button>
                    <?php endif; ?>

                    <?php if (Auth::can('appointments.complete')): ?>
                        <button type="button" class="btn btn--primary btn--block"
                                data-modal-load="/appointments/<?= $id ?>/panel/complete">
                            <?= Ui::icon('check-circle') ?><span>Record the outcome</span>
                        </button>
                    <?php endif; ?>

                    <?php if (Auth::can('followups.manage')): ?>
                        <button type="button" class="btn btn--ghost btn--block"
                                data-modal-load="/appointments/<?= $id ?>/panel/followup">
                            <?= Ui::icon('clipboard-check') ?><span>Note a follow-up</span>
                        </button>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>
    </div>
</div>
