<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Str;
use App\Services\AuditService;
use App\Services\AvailabilityService;

final class RoomController extends Controller
{
    public function index(): void
    {
        $date = (string) $this->request->query('date', Dates::today());

        if (!\App\Core\Validator::isDate($date)) {
            $date = Dates::today();
        }

        $rooms = Database::all(
            'SELECT r.*,
                    (SELECT COUNT(*) FROM appointments a
                      WHERE a.room_id = r.id AND a.appointment_date = ?
                        AND a.status IN ("confirmed","rescheduled","checked_in")) AS today_bookings,
                    (SELECT COUNT(*) FROM appointments a
                      WHERE a.room_id = r.id AND a.appointment_date >= ?
                        AND a.status IN ("confirmed","rescheduled","checked_in")) AS upcoming_bookings,
                    (SELECT COUNT(*) FROM appointments a WHERE a.room_id = r.id) AS total_bookings,
                    (SELECT COALESCE(SUM(a.duration_minutes), 0) FROM appointments a
                      WHERE a.room_id = r.id AND a.appointment_date >= ?) AS minutes_month
             FROM meeting_rooms r
             ORDER BY FIELD(r.status,"available","maintenance","retired"), r.sort_order, r.name',
            [$date, Dates::today(), Dates::startOfMonth(Dates::today())]
        );

        // Today's occupancy per room, so the Secretary can see what is free.
        $schedule = [];

        foreach ($rooms as $room) {
            $schedule[(int) $room['id']] = Database::all(
                'SELECT a.id, a.reference, a.title, a.start_time, a.end_time, a.status, a.is_private,
                        v.full_name AS visitor_name
                 FROM appointments a
                 LEFT JOIN visitors v ON v.id = a.visitor_id
                 WHERE a.room_id = ? AND a.appointment_date = ?
                   AND a.status IN ("confirmed","rescheduled","checked_in","completed")
                 ORDER BY a.start_time',
                [(int) $room['id'], $date]
            );
        }

        $this->view('rooms/index', [
            'title'     => 'Meeting rooms',
            'rooms'     => $rooms,
            'schedule'  => $schedule,
            'date'      => $date,
            'dayStatus' => AvailabilityService::dayStatus($date, null, true),
        ]);
    }

    public function create(): void
    {
        $this->view('rooms/form', ['title' => 'Add a meeting room', 'room' => null]);
    }

    public function store(): void
    {
        $data = $this->validated();

        $id = Database::insert('meeting_rooms', [
            'name'       => $data['name'],
            'code'       => $data['code'] ?? null,
            'location'   => $data['location'] ?? null,
            'capacity'   => (int) $data['capacity'],
            'facilities' => $data['facilities'] ?? null,
            'room_type'  => $data['room_type'],
            'status'     => $data['status'],
            'notes'      => $data['notes'] ?? null,
            'sort_order' => (int) ($data['sort_order'] ?? 100),
            'created_at' => Dates::utcStamp(),
            'updated_at' => Dates::utcStamp(),
        ]);

        AuditService::log('create', 'Meeting rooms', 'Added the meeting room "' . $data['name'] . '".', 'room', $id);

        $this->redirect('/rooms', 'Meeting room added.');
    }

    public function edit(int $id): void
    {
        $room = Database::first('SELECT * FROM meeting_rooms WHERE id = ?', [$id]);

        if ($room === null) {
            $this->notFound('That meeting room could not be found.');
        }

        $this->view('rooms/form', [
            'title'    => 'Edit ' . $room['name'],
            'room'     => $room,
            'upcoming' => Database::all(
                'SELECT a.id, a.reference, a.appointment_date, a.start_time, a.title, a.is_private, a.status
                 FROM appointments a
                 WHERE a.room_id = ? AND a.appointment_date >= ? AND a.status IN ("confirmed","rescheduled")
                 ORDER BY a.appointment_date, a.start_time LIMIT 10',
                [$id, Dates::today()]
            ),
        ]);
    }

    public function update(int $id): void
    {
        $room = Database::first('SELECT * FROM meeting_rooms WHERE id = ?', [$id]);

        if ($room === null) {
            $this->notFound('That meeting room could not be found.');
        }

        $data = $this->validated($id);

        // Warn rather than silently strand bookings.
        if ($data['status'] !== 'available' && $room['status'] === 'available') {
            $affected = (int) Database::value(
                'SELECT COUNT(*) FROM appointments
                 WHERE room_id = ? AND appointment_date >= ? AND status IN ("confirmed","rescheduled")',
                [$id, Dates::today()]
            );

            if ($affected > 0) {
                \App\Core\Session::flashInfo(sprintf(
                    '%d upcoming appointment(s) are still booked in this room. They keep the booking, but the room '
                    . 'cannot be chosen for anything new until it is available again.',
                    $affected
                ));
            }
        }

        Database::update('meeting_rooms', [
            'name'       => $data['name'],
            'code'       => $data['code'] ?? null,
            'location'   => $data['location'] ?? null,
            'capacity'   => (int) $data['capacity'],
            'facilities' => $data['facilities'] ?? null,
            'room_type'  => $data['room_type'],
            'status'     => $data['status'],
            'notes'      => $data['notes'] ?? null,
            'sort_order' => (int) ($data['sort_order'] ?? 100),
            'updated_at' => Dates::utcStamp(),
        ], 'id = :id', ['id' => $id]);

        AuditService::log('update', 'Meeting rooms', 'Updated the meeting room "' . $data['name'] . '".',
            'room', $id, $room, $data);

        $this->redirect('/rooms', 'Meeting room updated.');
    }

    public function destroy(int $id): void
    {
        $room = Database::first('SELECT * FROM meeting_rooms WHERE id = ?', [$id]);

        if ($room === null) {
            $this->notFound('That meeting room could not be found.');
        }

        $bookings = (int) Database::value('SELECT COUNT(*) FROM appointments WHERE room_id = ?', [$id]);

        if ($bookings > 0) {
            // Retire rather than delete, so the history keeps its room name.
            Database::update('meeting_rooms', [
                'status'     => 'retired',
                'updated_at' => Dates::utcStamp(),
            ], 'id = :id', ['id' => $id]);

            AuditService::log('retire', 'Meeting rooms',
                sprintf('Retired the meeting room "%s" (%d appointment(s) reference it).', $room['name'], $bookings),
                'room', $id);

            $this->redirect('/rooms', null,
                'This room has been used for ' . $bookings . ' appointment(s), so it has been retired rather than '
                . 'deleted. Past appointments keep the room name.');

            return;
        }

        Database::delete('meeting_rooms', 'id = :id', ['id' => $id]);

        AuditService::log('delete', 'Meeting rooms', 'Deleted the meeting room "' . $room['name'] . '".',
            'room', $id, $room, null);

        $this->redirect('/rooms', 'Meeting room deleted.');
    }

    private function validated(?int $ignoreId = null): array
    {
        return $this->validate([
            'name'       => 'required|string|min:2|max:120|unique:meeting_rooms,name' . ($ignoreId !== null ? ',' . $ignoreId : ''),
            'code'       => 'nullable|string|max:30',
            'location'   => 'nullable|string|max:180',
            'capacity'   => 'required|integer|between:1,1000',
            'facilities' => 'nullable|string|max:500',
            'room_type'  => 'required|in:physical,virtual',
            'status'     => 'required|in:available,maintenance,retired',
            'notes'      => 'nullable|string|max:2000',
            'sort_order' => 'nullable|integer|between:0,9999',
        ], [
            'name'      => 'Room name',
            'capacity'  => 'Capacity',
            'room_type' => 'Room type',
        ]);
    }
}
