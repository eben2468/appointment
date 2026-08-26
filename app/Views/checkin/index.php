<?php
/**
 * @var array  $expected
 * @var array  $inBuilding
 * @var array  $counts
 * @var string $today
 * @var int    $nowMinutes
 */

use App\Core\Csrf;
use App\Core\Dates;
use App\Core\Url;
use App\Support\Ui;
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([['label' => 'Check-in desk']]) ?>
        <h1>Check-in desk</h1>
        <p class="page-head__meta">
            <?= Ui::e(Dates::humanDate($today)) ?>
            <span class="dot-sep">·</span>
            <?= (int) $counts['arrived'] ?> of <?= (int) $counts['expected'] ?> expected visitors have arrived
        </p>
    </div>
</div>

<div class="stack">
    <section class="card card--crested">
        <div class="card__body">
            <div class="grid grid--2" style="gap:1.4rem">
                <div>
                    <p class="eyebrow mb-2">Find a visitor</p>
                    <form method="post" action="<?= Ui::e(Url::to('/checkin/lookup')) ?>" data-loading>
                        <?= Csrf::field() ?>
                        <div class="input-group has-lead">
                            <?= Ui::icon('search', 'icon lead') ?>
                            <label class="sr-only" for="checkin-term">Reference, name or telephone number</label>
                            <input class="input" type="search" id="checkin-term" name="term" required autofocus
                                   placeholder="APT-2026-000123, a name, or a telephone number">
                        </div>
                        <button type="submit" class="btn btn--primary btn--block mt-2">
                            <?= Ui::icon('search') ?><span>Find the appointment</span>
                        </button>
                    </form>
                </div>

                <div>
                    <p class="eyebrow mb-2">Or scan their code</p>
                    <div class="row row--top gap-2">
                        <div class="confirm__icon confirm__icon--info" style="width:44px;height:44px">
                            <?= Ui::icon('qr', 'icon icon-lg') ?>
                        </div>
                        <div class="flex-1">
                            <p class="small subtle mb-0">
                                Every confirmed appointment carries a QR code in its confirmation email. Scan it with
                                the desk scanner or a phone camera — it opens this system straight at that visitor's
                                check-in screen.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="stat-row">
        <div class="stat">
            <span class="stat__label"><?= Ui::icon('users') ?>Expected today</span>
            <span class="stat__value"><?= (int) $counts['expected'] ?></span>
        </div>
        <div class="stat stat--ok">
            <span class="stat__label"><?= Ui::icon('user-check') ?>Arrived</span>
            <span class="stat__value"><?= (int) $counts['arrived'] ?></span>
        </div>
        <div class="stat stat--info">
            <span class="stat__label"><?= Ui::icon('building') ?>In the building</span>
            <span class="stat__value"><?= (int) $counts['in_building'] ?></span>
        </div>
        <div class="stat stat--muted">
            <span class="stat__label"><?= Ui::icon('check-circle') ?>Finished</span>
            <span class="stat__value"><?= (int) $counts['completed'] ?></span>
        </div>
        <div class="stat <?= $counts['no_show'] > 0 ? 'stat--warn' : 'stat--muted' ?>">
            <span class="stat__label"><?= Ui::icon('user-x') ?>No-shows</span>
            <span class="stat__value"><?= (int) $counts['no_show'] ?></span>
        </div>
    </section>

    <?php if ($inBuilding !== []): ?>
        <section class="card card--flush">
            <div class="card__head">
                <div>
                    <h2>Currently in the building</h2>
                    <div class="card__head-note">Not yet checked out. Worth clearing at the end of the day.</div>
                </div>
            </div>

            <div class="table-wrap">
                <table class="table table--compact table--responsive">
                    <thead>
                        <tr><th>Visitor</th><th>Badge</th><th>Arrived</th><th>Where</th><th></th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($inBuilding as $row): ?>
                        <tr>
                            <td class="is-stacked" data-label="Visitor">
                                <?= Ui::person(
                                    (string) ($row['visitor_name'] ?? $row['title']),
                                    $row['visitor_organization'] ?? null
                                ) ?>
                                <span class="reference"><?= Ui::e($row['reference']) ?></span>
                            </td>
                            <td data-label="Badge"><span class="mono"><?= Ui::e($row['badge_no'] ?? '—') ?></span></td>
                            <td data-label="Arrived">
                                <?= Ui::e(Dates::humanStamp((string) $row['checked_in_at'])) ?>
                                <span class="cell-sub"><?= Ui::e(Dates::relative((string) $row['checked_in_at'])) ?></span>
                            </td>
                            <td data-label="Where"><?= Ui::e($row['room_name'] ?? '—') ?></td>
                            <td class="is-actions" data-label="">
                                <?= Ui::actionButton('check-out', '/api/appointments/' . (int) $row['id'] . '/check-out',
                                    'Check out', 'log-out', 'secondary', 'reload', true) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>

    <section class="card card--flush">
        <div class="card__head">
            <div>
                <h2>Expected today</h2>
                <div class="card__head-note">In time order. The current hour is highlighted.</div>
            </div>
        </div>

        <?php if ($expected === []): ?>
            <?= Ui::empty(
                'No visitors expected today',
                'Confirmed appointments for today would be listed here ready to check in.',
                'calendar'
            ) ?>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table table--responsive">
                    <thead>
                        <tr>
                            <th>Time</th><th>Visitor</th><th>Purpose</th><th>Where</th>
                            <th>Status</th><th><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($expected as $row): ?>
                        <?php
                        $appointmentId = (int) $row['id'];
                        $start = Dates::toMinutes((string) $row['start_time']);
                        $end   = Dates::toMinutes((string) $row['end_time']);
                        $isNow = $start <= $nowMinutes && $end > $nowMinutes;
                        $arrived = $row['checked_in_at'] !== null;
                        ?>
                        <tr class="<?= $isNow ? 'is-selected' : '' ?>
                                   <?= in_array((string) $row['status'], ['completed', 'no_show'], true) ? 'is-muted' : '' ?>">
                            <td data-label="Time">
                                <span class="cell-primary numeric"><?= Ui::e(Dates::humanTime((string) $row['start_time'])) ?></span>
                                <span class="cell-sub">
                                    <?= Ui::duration((int) $row['duration_minutes']) ?>
                                    <?php if ($isNow): ?> · now<?php endif; ?>
                                </span>
                            </td>

                            <td class="is-stacked" data-label="Visitor">
                                <?= Ui::person(
                                    (string) ($row['visitor_name'] ?? $row['title']),
                                    $row['visitor_organization'] ?? null,
                                    'sm',
                                    (int) ($row['visitor_is_vip'] ?? 0) === 1
                                ) ?>
                                <div class="row gap-1 mt-1">
                                    <span class="reference"><?= Ui::e($row['reference']) ?></span>
                                    <?php if ((int) $row['number_of_visitors'] > 1): ?>
                                        <?= Ui::badge((int) $row['number_of_visitors'] . ' people', 'ghost', 'users') ?>
                                    <?php endif; ?>
                                    <?php if (!empty($row['badge_no'])): ?>
                                        <?= Ui::badge('Badge ' . $row['badge_no'], 'navy') ?>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <td data-label="Purpose">
                                <span class="clamp-2"><?= Ui::e($row['purpose'] ?? '—') ?></span>
                            </td>

                            <td data-label="Where">
                                <?= Ui::e($row['room_name'] ?? $row['location_text'] ?? '—') ?>
                                <?php if ((string) $row['meeting_mode'] !== 'physical'): ?>
                                    <div class="mt-1"><?= Ui::modeBadge((string) $row['meeting_mode']) ?></div>
                                <?php endif; ?>
                            </td>

                            <td data-label="Status">
                                <?= Ui::status((string) $row['status']) ?>
                                <?php if ($arrived): ?>
                                    <span class="cell-sub">
                                        arrived <?= Ui::e(Dates::humanStamp((string) $row['checked_in_at'])) ?>
                                    </span>
                                <?php endif; ?>
                            </td>

                            <td class="is-actions" data-label="">
                                <div class="row gap-1">
                                    <?php if (in_array((string) $row['status'], ['confirmed', 'rescheduled'], true)): ?>
                                        <?= Ui::actionButton('check-in', '/api/appointments/' . $appointmentId . '/check-in',
                                            'Check in', 'user-check', 'primary', 'reload', true) ?>

                                        <?= Ui::actionButton('no-show', '/api/appointments/' . $appointmentId . '/no-show',
                                            'No-show', 'user-x', 'ghost', 'reload', true) ?>
                                    <?php elseif ((string) $row['status'] === 'checked_in'): ?>
                                        <button type="button" class="btn btn--secondary btn--sm"
                                                data-modal-load="/appointments/<?= $appointmentId ?>/panel/complete">
                                            <?= Ui::icon('check-circle') ?><span>Finished</span>
                                        </button>
                                    <?php endif; ?>

                                    <a class="icon-btn" href="<?= Ui::e(Url::to('/appointments/' . $appointmentId)) ?>"
                                       title="Open the appointment" aria-label="Open the appointment">
                                        <?= Ui::icon('eye') ?>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>
