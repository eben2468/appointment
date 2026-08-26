<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Str;
use App\Services\AppointmentService;

/**
 * The reception desk.
 *
 * Three ways to find a visitor: today's list, a reference or name typed in, or a
 * scanned QR code. The QR route carries the appointment's secret token, so it
 * identifies the record without the receptionist typing anything.
 */
final class CheckInController extends Controller
{
    public function index(): void
    {
        $today = Dates::today();

        $expected = Database::all(
            'SELECT a.*, v.full_name AS visitor_name, v.organization AS visitor_organization,
                    v.phone AS visitor_phone, v.is_vip AS visitor_is_vip,
                    c.name AS category_name, c.colour AS category_colour,
                    r.name AS room_name,
                    ci.checked_in_at, ci.checked_out_at, ci.badge_no, ci.party_size
             FROM appointments a
             LEFT JOIN visitors v ON v.id = a.visitor_id
             LEFT JOIN appointment_categories c ON c.id = a.category_id
             LEFT JOIN meeting_rooms r ON r.id = a.room_id
             LEFT JOIN check_ins ci ON ci.id = (
                 SELECT MAX(id) FROM check_ins WHERE appointment_id = a.id
             )
             WHERE a.appointment_date = ?
               AND a.status IN ("confirmed","rescheduled","checked_in","completed","no_show")
             ORDER BY a.start_time',
            [$today]
        );

        // Anyone still in the building, whichever day they arrived.
        $inBuilding = Database::all(
            'SELECT a.id, a.reference, a.title, a.appointment_date, a.start_time, a.is_private,
                    v.full_name AS visitor_name, v.organization AS visitor_organization,
                    r.name AS room_name,
                    ci.checked_in_at, ci.badge_no, ci.party_size
             FROM check_ins ci
             JOIN appointments a ON a.id = ci.appointment_id
             LEFT JOIN visitors v ON v.id = a.visitor_id
             LEFT JOIN meeting_rooms r ON r.id = a.room_id
             WHERE ci.checked_out_at IS NULL
             ORDER BY ci.checked_in_at DESC',
            []
        );

        $counts = [
            'expected'   => count($expected),
            'arrived'    => count(array_filter($expected, static fn (array $r): bool => $r['checked_in_at'] !== null)),
            'in_building'=> count($inBuilding),
            'no_show'    => count(array_filter($expected, static fn (array $r): bool => (string) $r['status'] === 'no_show')),
            'completed'  => count(array_filter($expected, static fn (array $r): bool => (string) $r['status'] === 'completed')),
        ];

        $this->view('checkin/index', [
            'title'      => 'Check-in desk',
            'expected'   => $this->redact($expected),
            'inBuilding' => $this->redact($inBuilding),
            'counts'     => $counts,
            'today'      => $today,
            'nowMinutes' => Dates::toMinutes(Dates::nowTime()),
            'found'      => null,
            'searchTerm' => '',
        ]);
    }

    /** Find an appointment by reference, name or telephone number. */
    public function lookup(): void
    {
        $data = $this->validate([
            'term' => 'required|string|min:2|max:120',
        ], ['term' => 'Reference, name or telephone number']);

        $term  = trim($data['term']);
        $like  = '%' . $term . '%';
        $digits = Str::normalisePhone($term);

        $rows = Database::all(
            'SELECT a.id
             FROM appointments a
             LEFT JOIN visitors v ON v.id = a.visitor_id
             WHERE (a.reference LIKE ? OR v.full_name LIKE ? OR v.email LIKE ?
                    OR (LENGTH(?) >= 6 AND v.phone_digits LIKE ?))
               AND a.appointment_date BETWEEN ? AND ?
             ORDER BY ABS(DATEDIFF(a.appointment_date, ?)), a.start_time
             LIMIT 12',
            [
                $like, $like, $like, $digits, '%' . $digits,
                Dates::addDays(Dates::today(), -2),
                Dates::addDays(Dates::today(), 7),
                Dates::today(),
            ]
        );

        $found = [];

        foreach ($rows as $row) {
            $appointment = AppointmentService::find((int) $row['id']);

            if ($appointment === null) {
                continue;
            }

            if (!AppointmentService::canSeePrivateDetail($appointment)) {
                $appointment = AppointmentService::redact($appointment);
            }

            $appointment['check_in'] = AppointmentService::checkInRecord((int) $row['id']);
            $found[]                 = $appointment;
        }

        $this->view('checkin/lookup', [
            'title'      => 'Check-in desk',
            'found'      => $found,
            'searchTerm' => $term,
        ]);
    }

    /** Landing page for a scanned QR code. */
    public function scan(string $token): void
    {
        $appointment = AppointmentService::findByToken($token);

        if ($appointment === null) {
            $this->view('checkin/scan', [
                'title'       => 'Code not recognised',
                'appointment' => null,
                'checkIn'     => null,
                'problem'     => 'That code does not match any appointment. Please check the visitor\'s confirmation '
                    . 'email, or search by name instead.',
            ]);

            return;
        }

        if (!AppointmentService::canSeePrivateDetail($appointment)) {
            $appointment = AppointmentService::redact($appointment);
        }

        // Practical warnings the receptionist needs at the desk.
        $problem = null;
        $today   = Dates::today();

        if ((string) $appointment['appointment_date'] !== $today) {
            $problem = (string) $appointment['appointment_date'] > $today
                ? 'This appointment is for ' . Dates::humanDate((string) $appointment['appointment_date'])
                  . ', not today. Please confirm with the visitor before checking them in.'
                : 'This appointment was for ' . Dates::humanDate((string) $appointment['appointment_date'])
                  . '. It is in the past.';
        } elseif (in_array((string) $appointment['status'], ['cancelled', 'declined'], true)) {
            $problem = 'This appointment was '
                . AppointmentService::statusLabel((string) $appointment['status'])
                . '. Please refer the visitor to the Secretary.';
        }

        $this->view('checkin/scan', [
            'title'       => 'Check in ' . ($appointment['visitor_name'] ?? 'visitor'),
            'appointment' => $appointment,
            'checkIn'     => AppointmentService::checkInRecord((int) $appointment['id']),
            'problem'     => $problem,
        ]);
    }

    /** Reduce private appointments for staff without the permission. */
    private function redact(array $rows): array
    {
        if (\App\Core\Auth::can('appointments.view_private')) {
            return $rows;
        }

        return array_map(
            static function (array $row): array {
                if ((int) ($row['is_private'] ?? 0) !== 1) {
                    return $row;
                }

                $row['visitor_name']         = 'Private appointment';
                $row['visitor_organization'] = null;
                $row['title']                = 'Private appointment';
                $row['purpose']              = null;
                $row['is_redacted']          = true;

                return $row;
            },
            $rows
        );
    }
}
