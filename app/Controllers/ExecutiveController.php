<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Dates;
use App\Services\AppointmentService;
use App\Services\AvailabilityService;
use App\Services\FollowUpService;
use App\Services\ReportService;
use App\Services\VisitorService;
use App\Support\Ui;

/**
 * The Vice-Chancellor's own view.
 *
 * Deliberately quieter than the Secretary's workspace: what is happening today,
 * who is coming, what they want, and what was promised last time. No filters, no
 * registers, no administration.
 */
final class ExecutiveController extends Controller
{
    public function index(): void
    {
        $today = Dates::today();

        // The executive may always see the confidential detail of their own diary.
        $schedule = AvailabilityService::daySchedule($today, true);
        $nowMin   = Dates::toMinutes(Dates::nowTime());

        $upcoming = AppointmentService::upcoming(8, $today, true);
        $counts   = AppointmentService::dashboardCounts();

        // Requests the VC may decide on personally.
        $awaiting = Auth::can('appointments.approve')
            ? AppointmentService::pendingQueue(5)
            : [];

        $followUps = FollowUpService::dueNow(6, Auth::id());

        // Briefs for the rest of today and the next working day.
        $briefs = [];

        foreach ($schedule as $item) {
            if ($item['kind'] !== 'appointment'
                || Dates::toMinutes((string) $item['start']) < $nowMin
                || !in_array($item['status'], ['confirmed', 'rescheduled', 'checked_in'], true)) {
                continue;
            }

            $appointment = AppointmentService::find((int) $item['id']);

            if ($appointment === null) {
                continue;
            }

            $briefs[] = [
                'appointment' => $appointment,
                'visitor'     => $appointment['visitor_id'] !== null
                    ? VisitorService::briefing((int) $appointment['visitor_id'], (int) $appointment['id'])
                    : null,
            ];

            if (count($briefs) >= 3) {
                break;
            }
        }

        $period = ReportService::defaultPeriod();

        $this->view('executive/index', [
            'title'      => 'Executive dashboard',
            'greeting'   => Dates::greeting(),
            'schedule'   => $schedule,
            'nowMinutes' => $nowMin,
            'upcoming'   => $upcoming,
            'counts'     => $counts,
            'awaiting'   => $awaiting,
            'followUps'  => $followUps,
            'briefs'     => $briefs,
            'dayStatus'  => AvailabilityService::dayStatus($today, null, true),
            'monthSummary' => ReportService::summary($period),
            'periodLabel'  => ReportService::periodLabel($period),
            'mobileActions' => $this->mobileActions(),
        ]);
    }

    public function today(): void
    {
        $date = (string) $this->request->query('date', Dates::today());

        if (!\App\Core\Validator::isDate($date)) {
            $date = Dates::today();
        }

        $schedule = AvailabilityService::daySchedule($date, true);

        // A brief for every engagement on the day, so the whole day can be read
        // through in one sitting.
        $briefs = [];

        foreach ($schedule as $item) {
            if ($item['kind'] !== 'appointment') {
                continue;
            }

            $appointment = AppointmentService::find((int) $item['id']);

            if ($appointment === null) {
                continue;
            }

            $briefs[(int) $item['id']] = [
                'appointment' => $appointment,
                'visitor'     => $appointment['visitor_id'] !== null
                    ? VisitorService::briefing((int) $appointment['visitor_id'], (int) $appointment['id'])
                    : null,
                'notes'       => AppointmentService::notes((int) $appointment['id']),
            ];
        }

        $this->view('executive/today', [
            'title'      => 'Schedule for ' . Dates::shortDate($date),
            'date'       => $date,
            'schedule'   => $schedule,
            'briefs'     => $briefs,
            'nowMinutes' => Dates::toMinutes(Dates::nowTime()),
            'dayStatus'  => AvailabilityService::dayStatus($date, null, true),
            'previous'   => Dates::addDays($date, -1),
            'next'       => Dates::addDays($date, 1),
        ]);
    }

    /** A single, full briefing on one engagement. */
    public function brief(int $id): void
    {
        $appointment = AppointmentService::find($id);

        if ($appointment === null) {
            $this->notFound('That appointment could not be found.');
        }

        if (!AppointmentService::canSeePrivateDetail($appointment)) {
            $this->forbidden('This appointment is restricted.');
        }

        $this->view('executive/brief', [
            'title'       => 'Brief — ' . ($appointment['visitor_name'] ?? $appointment['title']),
            'appointment' => $appointment,
            'briefing'    => $appointment['visitor_id'] !== null
                ? VisitorService::briefing((int) $appointment['visitor_id'], $id)
                : null,
            'notes'       => AppointmentService::notes($id),
            'attachments' => AppointmentService::attachments($id),
            'followUps'   => FollowUpService::forAppointment($id),
        ]);
    }

    private function mobileActions(): string
    {
        return '<a class="btn btn--primary" href="' . Ui::e(\App\Core\Url::to('/executive/today')) . '">'
            . Ui::icon('calendar-check') . '<span>Today</span></a>'
            . '<a class="btn btn--secondary" href="' . Ui::e(\App\Core\Url::to('/calendar')) . '">'
            . Ui::icon('calendar') . '<span>Calendar</span></a>'
            . '<a class="btn btn--secondary" href="' . Ui::e(\App\Core\Url::to('/follow-ups')) . '">'
            . Ui::icon('clipboard-check') . '<span>Follow-ups</span></a>';
    }
}
