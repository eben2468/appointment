<?php
/**
 * @var array  $rooms
 * @var array  $schedule
 * @var string $date
 * @var array  $dayStatus
 */

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Dates;
use App\Core\Url;
use App\Support\Ui;
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([['label' => 'Meeting rooms']]) ?>
        <h1>Meeting rooms</h1>
        <p class="page-head__meta">
            Occupancy for <?= Ui::e(Dates::humanDate($date)) ?>
            <?php if ($dayStatus['state'] === 'closed'): ?>
                <span class="dot-sep">·</span>the office is closed
            <?php elseif ($dayStatus['state'] === 'holiday'): ?>
                <span class="dot-sep">·</span><?= Ui::e($dayStatus['note'] ?? 'public holiday') ?>
            <?php endif; ?>
        </p>
    </div>

    <div class="page-head__actions">
        <form method="get" action="<?= Ui::e(Url::to('/rooms')) ?>" class="row gap-1">
            <label class="sr-only" for="room-date">Show occupancy for</label>
            <input class="input" type="date" id="room-date" name="date" value="<?= Ui::e($date) ?>" data-autosubmit>
        </form>

        <?php if (Auth::can('rooms.manage')): ?>
            <a class="btn btn--primary" href="<?= Ui::e(Url::to('/rooms/new')) ?>">
                <?= Ui::icon('plus') ?><span>Add a room</span>
            </a>
        <?php endif; ?>
    </div>
</div>

<?php if ($rooms === []): ?>
    <div class="card">
        <?= Ui::empty('No meeting rooms yet',
            'Add the rooms the Vice-Chancellor uses so appointments can be assigned a venue and double-booking prevented.',
            'door',
            Auth::can('rooms.manage')
                ? '<a class="btn btn--primary btn--sm" href="' . Ui::e(Url::to('/rooms/new')) . '">'
                  . Ui::icon('plus') . '<span>Add the first room</span></a>'
                : ''
        ) ?>
    </div>
<?php else: ?>
    <div class="grid grid--2">
        <?php foreach ($rooms as $room): ?>
            <?php
            $roomId   = (int) $room['id'];
            $bookings = $schedule[$roomId] ?? [];
            $isVirtual = (string) $room['room_type'] === 'virtual';
            ?>
            <section class="card">
                <div class="card__head">
                    <div>
                        <h2 style="font-size:.98rem">
                            <?= Ui::icon($isVirtual ? 'video' : 'door') ?>
                            <?= Ui::e($room['name']) ?>
                            <?php if (!empty($room['code'])): ?>
                                <span class="mono muted"><?= Ui::e($room['code']) ?></span>
                            <?php endif; ?>
                        </h2>
                        <div class="card__head-note">
                            <?= Ui::e($room['location'] ?? 'No location recorded') ?>
                            <span class="dot-sep">·</span>
                            <?= (int) $room['capacity'] ?> <?= $isVirtual ? 'participants' : 'seats' ?>
                        </div>
                    </div>

                    <div class="row gap-1">
                        <?= Ui::status((string) $room['status'], match ((string) $room['status']) {
                            'available'   => 'Available',
                            'maintenance' => 'Under maintenance',
                            default       => 'Retired',
                        }) ?>

                        <?php if (Auth::can('rooms.manage')): ?>
                            <div class="dropdown">
                                <button type="button" class="icon-btn" data-dropdown-toggle
                                        aria-label="Room actions" aria-expanded="false"><?= Ui::icon('more') ?></button>
                                <div class="dropdown__panel">
                                    <a class="menu-item" href="<?= Ui::e(Url::to('/rooms/' . $roomId . '/edit')) ?>">
                                        <?= Ui::icon('edit') ?><span>Edit this room</span>
                                    </a>
                                    <a class="menu-item" href="<?= Ui::e(Url::to('/appointments', ['room_id' => $roomId])) ?>">
                                        <?= Ui::icon('list') ?><span>All appointments here</span>
                                    </a>
                                    <div class="menu-divider"></div>
                                    <form method="post" action="<?= Ui::e(Url::to('/rooms/' . $roomId . '/delete')) ?>"
                                          onsubmit="return confirm('Remove this room? If it has been used for appointments it will be retired instead of deleted.')">
                                        <?= Csrf::field() ?>
                                        <button type="submit" class="menu-item menu-item--danger">
                                            <?= Ui::icon('trash') ?><span>Remove this room</span>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="card__body">
                    <?php if (!empty($room['facilities'])): ?>
                        <div class="row mb-3" style="gap:.3rem">
                            <?php foreach (array_slice(array_map('trim', explode(',', (string) $room['facilities'])), 0, 6) as $facility): ?>
                                <span class="chip"><?= Ui::e($facility) ?></span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <div class="facts mb-3">
                        <div class="fact">
                            <span class="fact__label">On this day</span>
                            <span class="fact__value"><?= count($bookings) ?></span>
                        </div>
                        <div class="fact">
                            <span class="fact__label">Upcoming</span>
                            <span class="fact__value"><?= (int) $room['upcoming_bookings'] ?></span>
                        </div>
                        <div class="fact">
                            <span class="fact__label">This month</span>
                            <span class="fact__value"><?= Ui::duration((int) $room['minutes_month']) ?></span>
                        </div>
                        <div class="fact">
                            <span class="fact__label">All time</span>
                            <span class="fact__value"><?= (int) $room['total_bookings'] ?></span>
                        </div>
                    </div>

                    <p class="eyebrow mb-2">Occupancy on <?= Ui::e(Dates::shortDate($date)) ?></p>

                    <?php if ($bookings === []): ?>
                        <p class="small muted mb-0">
                            <?= Ui::icon('check-circle') ?> Free all day.
                        </p>
                    <?php else: ?>
                        <div class="stack stack--tight">
                            <?php foreach ($bookings as $booking): ?>
                                <?php $hidden = (int) $booking['is_private'] === 1 && !Auth::can('appointments.view_private'); ?>
                                <a class="row row--between small" style="color:inherit;padding:.28rem .1rem"
                                   href="<?= Ui::e(Url::to('/appointments/' . (int) $booking['id'])) ?>">
                                    <span class="numeric strong nowrap" style="min-width:6.5rem">
                                        <?= Ui::e(Dates::humanTime((string) $booking['start_time'])) ?>
                                        –<?= Ui::e(Dates::humanTime((string) $booking['end_time'])) ?>
                                    </span>
                                    <span class="flex-1 truncate">
                                        <?php if ($hidden): ?>
                                            <?= Ui::icon('lock') ?> Private appointment
                                        <?php else: ?>
                                            <?= Ui::e($booking['visitor_name'] ?? $booking['title']) ?>
                                        <?php endif; ?>
                                    </span>
                                    <?= Ui::status((string) $booking['status']) ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if (!empty($room['notes'])): ?>
                    <div class="card__foot"><?= Ui::e($room['notes']) ?></div>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
