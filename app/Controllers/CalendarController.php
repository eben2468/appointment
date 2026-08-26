<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Settings;
use App\Core\Validator;
use App\Services\AppointmentService;
use App\Services\AvailabilityService;

/**
 * The calendar screen. The grid itself is drawn in the browser from
 * /api/calendar; this controller supplies the frame, the legend and the counts.
 */
final class CalendarController extends Controller
{
    public function index(): void
    {
        $view = (string) $this->request->query('view', 'month');

        if (!in_array($view, ['month', 'week', 'day', 'agenda'], true)) {
            $view = 'month';
        }

        $date = (string) $this->request->query('date', Dates::today());

        if (!Validator::isDate($date)) {
            $date = Dates::today();
        }

        $monthStart = Dates::startOfMonth($date);
        $monthEnd   = Dates::endOfMonth($date);

        $monthCounts = Database::first(
            'SELECT COUNT(*) AS total,
                    SUM(status IN ("confirmed","rescheduled","checked_in")) AS scheduled,
                    SUM(status = "pending") AS pending,
                    SUM(status = "completed") AS completed,
                    SUM(status = "cancelled") AS cancelled,
                    SUM(is_private = 1) AS private_count,
                    COALESCE(SUM(duration_minutes), 0) AS minutes
             FROM appointments WHERE appointment_date BETWEEN ? AND ?',
            [$monthStart, $monthEnd]
        ) ?? [];

        $blocks = Database::all(
            'SELECT * FROM blocked_times
             WHERE end_date >= ? AND start_date <= ?
             ORDER BY start_date LIMIT 8',
            [Dates::today(), Dates::addDays(Dates::today(), 60)]
        );

        $holidays = Database::all(
            'SELECT * FROM holidays
             WHERE holiday_date >= ? OR is_recurring_yearly = 1
             ORDER BY DATE_FORMAT(holiday_date, "%m-%d") LIMIT 12',
            [Dates::today()]
        );

        $this->view('calendar/index', [
            'title'       => 'Calendar',
            'view'        => $view,
            'date'        => $date,
            'monthCounts' => $monthCounts,
            'monthLabel'  => (new \DateTimeImmutable($date))->format('F Y'),
            'blocks'      => $blocks,
            'holidays'    => $holidays,
            'statuses'    => AppointmentService::statusCatalogue(),
            'categories'  => Database::all('SELECT id, name, colour FROM appointment_categories WHERE is_active = 1 ORDER BY sort_order, name'),
            'canManage'   => Auth::can('calendar.manage'),
            'twelveHour'  => str_contains(Dates::timeFormat(), 'A'),
            'todayStatus' => AvailabilityService::dayStatus(Dates::today(), null, true),
        ]);
    }
}
