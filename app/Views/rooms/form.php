<?php
/**
 * @var array|null $room
 * @var array      $upcoming
 * @var array      $errors
 * @var array      $old
 */

use App\Core\Csrf;
use App\Core\Dates;
use App\Core\Url;
use App\Support\Ui;

$editing  = $room !== null;
$id       = $editing ? (int) $room['id'] : 0;
$upcoming = $upcoming ?? [];

$value = static function (string $key, string $default = '') use ($old, $room): string {
    if (array_key_exists($key, $old)) {
        return (string) $old[$key];
    }

    if ($room !== null && array_key_exists($key, $room) && $room[$key] !== null) {
        return (string) $room[$key];
    }

    return $default;
};
?>
<div class="page-head">
    <div class="page-head__text">
        <?= Ui::breadcrumbs([
            ['label' => 'Meeting rooms', 'href' => '/rooms'],
            ['label' => $editing ? 'Edit' : 'Add a room'],
        ]) ?>
        <h1><?= $editing ? 'Edit ' . Ui::e($room['name']) : 'Add a meeting room' ?></h1>
        <p class="page-head__meta">
            Rooms are checked for clashes whenever an appointment is booked or moved.
        </p>
    </div>
</div>

<form method="post" action="<?= Ui::e($editing ? Url::to('/rooms/' . $id) : Url::to('/rooms')) ?>" data-loading data-guard>
    <?= Csrf::field() ?>

    <div class="grid grid--sidebar-right">
        <section class="card">
            <div class="card__head"><h2>Room details</h2></div>

            <div class="card__body">
                <div class="field-row field-row--2">
                    <?= Ui::field('name', 'Room name', 'text', [
                        'required'  => true,
                        'value'     => $value('name'),
                        'errors'    => $errors,
                        'maxlength' => 120,
                        'hint'      => 'As the office refers to it, for example "VC Boardroom".',
                    ]) ?>

                    <?= Ui::field('code', 'Short code', 'text', [
                        'value'     => $value('code'),
                        'errors'    => $errors,
                        'optional'  => true,
                        'maxlength' => 30,
                        'hint'      => 'Optional abbreviation, for example VCB.',
                    ]) ?>
                </div>

                <?= Ui::field('location', 'Where is it?', 'text', [
                    'value'     => $value('location'),
                    'errors'    => $errors,
                    'maxlength' => 180,
                    'hint'      => 'Building and floor. Included in confirmation emails so visitors can find it.',
                ]) ?>

                <div class="field-row field-row--2">
                    <?= Ui::field('capacity', 'Capacity', 'number', [
                        'required' => true,
                        'value'    => $value('capacity', '10'),
                        'errors'   => $errors,
                        'min'      => 1,
                        'max'      => 1000,
                        'hint'     => 'Seats, or participants for a virtual room.',
                    ]) ?>

                    <?= Ui::field('sort_order', 'Position in lists', 'number', [
                        'value'    => $value('sort_order', '100'),
                        'errors'   => $errors,
                        'min'      => 0,
                        'max'      => 9999,
                        'hint'     => 'Lower numbers appear first.',
                    ]) ?>
                </div>

                <?= Ui::field('facilities', 'Facilities', 'text', [
                    'value'     => $value('facilities'),
                    'errors'    => $errors,
                    'optional'  => true,
                    'maxlength' => 500,
                    'hint'      => 'Separate with commas: Projector, Video conferencing, Air conditioning.',
                ]) ?>

                <?= Ui::field('notes', 'Notes for the office', 'textarea', [
                    'value'     => $value('notes'),
                    'errors'    => $errors,
                    'optional'  => true,
                    'rows'      => 3,
                    'maxlength' => 2000,
                    'hint'      => 'Booking quirks, who holds the key, how to arrange refreshments.',
                ]) ?>
            </div>
        </section>

        <div class="stack">
            <section class="card">
                <div class="card__head"><h2>Type and status</h2></div>
                <div class="card__body">
                    <?= Ui::field('room_type', 'Room type', 'select', [
                        'required' => true,
                        'value'    => $value('room_type', 'physical'),
                        'errors'   => $errors,
                        'options'  => ['physical' => 'A physical room on campus', 'virtual' => 'A virtual meeting'],
                        'hint'     => 'Virtual rooms are never treated as double-booked.',
                    ]) ?>

                    <?= Ui::field('status', 'Status', 'select', [
                        'required' => true,
                        'value'    => $value('status', 'available'),
                        'errors'   => $errors,
                        'options'  => [
                            'available'   => 'Available for booking',
                            'maintenance' => 'Under maintenance — not bookable',
                            'retired'     => 'Retired — kept for history only',
                        ],
                    ]) ?>
                </div>
            </section>

            <?php if ($editing && $upcoming !== []): ?>
                <section class="card">
                    <div class="card__head">
                        <h2>Upcoming bookings</h2>
                        <span class="small muted"><?= count($upcoming) ?></span>
                    </div>
                    <div class="card__body card__body--tight">
                        <?php foreach ($upcoming as $booking): ?>
                            <a class="row row--between small" style="color:inherit;padding:.3rem .4rem"
                               href="<?= Ui::e(Url::to('/appointments/' . (int) $booking['id'])) ?>">
                                <span class="flex-1 truncate">
                                    <?= (int) $booking['is_private'] === 1
                                        ? 'Private appointment'
                                        : Ui::e($booking['title']) ?>
                                </span>
                                <span class="tiny muted nowrap">
                                    <?= Ui::e(Dates::shortDate((string) $booking['appointment_date'])) ?>
                                </span>
                            </a>
                        <?php endforeach; ?>
                        <p class="tiny muted mt-2 mb-0" style="padding:0 .4rem">
                            Marking the room unavailable does not move these — they keep their booking.
                        </p>
                    </div>
                </section>
            <?php endif; ?>

            <div class="card">
                <div class="card__body">
                    <button type="submit" class="btn btn--primary btn--lg btn--block">
                        <?= Ui::icon('check') ?><span><?= $editing ? 'Save changes' : 'Add the room' ?></span>
                    </button>
                    <a class="btn btn--ghost btn--block mt-2" href="<?= Ui::e(Url::to('/rooms')) ?>">Cancel</a>
                </div>
            </div>
        </div>
    </div>
</form>
