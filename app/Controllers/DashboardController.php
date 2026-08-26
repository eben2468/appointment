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
use App\Services\NotificationService;
use App\Services\ReportService;
use App\Services\WaitingListService;
use App\Support\Ui;

/**
 * The Secretary's dashboard, and the administrator's overview.
 *
 * Everything shown here is counted from the database at the moment the page is
 * built. There are no cached or illustrative figures.
 */
final class DashboardController extends Controller
{
    public function index(): void
    {
        // The Vice-Chancellor has their own, quieter view.
        if (Auth::isVc()) {
            $this->redirect('/executive');

            return;
        }

        $today   = Dates::today();
        $counts  = AppointmentService::dashboardCounts();
        $seeAll  = Auth::can('appointments.view_private');

        $schedule = AvailabilityService::daySchedule($today, $seeAll);

        // Mark where "now" falls in today's timeline.
        $nowMinutes = Dates::toMinutes(Dates::nowTime());

        $upcoming  = AppointmentService::upcoming(6, $today, $seeAll);
        $pending   = AppointmentService::pendingQueue(5);
        $followUps = FollowUpService::dueNow(5);

        // The next engagement, for the briefing panel.
        $next = null;
        foreach ($schedule as $item) {
            if ($item['kind'] === 'appointment'
                && Dates::toMinutes((string) $item['start']) >= $nowMinutes
                && in_array($item['status'], ['confirmed', 'rescheduled', 'checked_in'], true)) {
                $next = $item;
                break;
            }
        }

        if ($next === null && $upcoming !== []) {
            $first = $upcoming[0];
            $next  = [
                'kind'      => 'appointment',
                'id'        => (int) $first['id'],
                'reference' => (string) $first['reference'],
                'title'     => (string) $first['title'],
                'start'     => (string) $first['start_time'],
                'end'       => (string) $first['end_time'],
                'date'      => (string) $first['appointment_date'],
                'status'    => (string) $first['status'],
                'is_private'=> (int) $first['is_private'] === 1,
            ];
        }

        $briefing = null;

        if ($next !== null && !empty($next['id'])) {
            $appointment = AppointmentService::find((int) $next['id']);

            if ($appointment !== null && $appointment['visitor_id'] !== null) {
                $briefing = [
                    'appointment' => AppointmentService::canSeePrivateDetail($appointment)
                        ? $appointment
                        : AppointmentService::redact($appointment),
                    'visitor'     => \App\Services\VisitorService::briefing(
                        (int) $appointment['visitor_id'],
                        (int) $appointment['id']
                    ),
                ];
            }
        }

        // Fourteen-day workload, for the mini chart.
        $workload = [];
        for ($offset = 0; $offset < 14; $offset++) {
            $date   = Dates::addDays($today, $offset);
            $status = AvailabilityService::dayStatus($date, null, true);

            $booked = (int) Database::value(
                'SELECT COUNT(*) FROM appointments WHERE appointment_date = ?
                 AND status IN ("confirmed","rescheduled","checked_in")',
                [$date]
            );

            $workload[] = [
                'label'  => Dates::shortDate($date),
                'short'  => (new \DateTimeImmutable($date))->format('j'),
                'total'  => $booked,
                'colour' => match ($status['state']) {
                    'closed', 'holiday' => '#CDD6E1',
                    'full'              => '#B54708',
                    default             => '#1557B0',
                },
            ];
        }

        $this->view('dashboard/index', [
            'title'      => 'Dashboard',
            'greeting'   => Dates::greeting(),
            'counts'     => $counts,
            'schedule'   => $schedule,
            'nowMinutes' => $nowMinutes,
            'upcoming'   => $upcoming,
            'pending'    => $pending,
            'followUps'  => $followUps,
            'briefing'   => $briefing,
            'workload'   => $workload,
            'waiting'    => WaitingListService::waitingCount(),
            'dayStatus'  => AvailabilityService::dayStatus($today, null, true),
            'mobileActions' => $this->mobileActions(),
        ]);
    }

    private function mobileActions(): string
    {
        $html = '';

        if (Auth::can('appointments.create')) {
            $html .= '<a class="btn btn--primary" href="' . Ui::e(\App\Core\Url::to('/appointments/new')) . '">'
                . Ui::icon('plus') . '<span>New</span></a>';
        }

        if (Auth::can('appointments.view')) {
            $html .= '<a class="btn btn--secondary" href="' . Ui::e(\App\Core\Url::to('/requests')) . '">'
                . Ui::icon('inbox') . '<span>Requests</span></a>';
        }

        if (Auth::can('calendar.view')) {
            $html .= '<a class="btn btn--secondary" href="' . Ui::e(\App\Core\Url::to('/calendar')) . '">'
                . Ui::icon('calendar') . '<span>Calendar</span></a>';
        }

        return $html;
    }

    // -------------------------------------------------------- administration

    public function admin(): void
    {
        $counts = AppointmentService::dashboardCounts();
        $period = ReportService::defaultPeriod();

        $userStats = Database::first(
            'SELECT COUNT(*) AS total,
                    SUM(status = "active") AS active,
                    SUM(status = "suspended") AS suspended,
                    SUM(is_demo = 1) AS demo,
                    SUM(two_factor_enabled = 1) AS two_factor
             FROM users WHERE deleted_at IS NULL'
        ) ?? [];

        $roleBreakdown = Database::all(
            'SELECT r.name AS label, r.slug, COUNT(u.id) AS total
             FROM roles r
             LEFT JOIN users u ON u.role_id = r.id AND u.deleted_at IS NULL
             GROUP BY r.id, r.name, r.slug ORDER BY r.level'
        );

        $recentAudit = Database::all(
            'SELECT * FROM audit_logs ORDER BY created_at DESC, id DESC LIMIT 12'
        );

        $failedLogins = Database::all(
            'SELECT la.*, u.first_name, u.last_name
             FROM login_attempts la
             LEFT JOIN users u ON u.id = la.user_id
             WHERE la.successful = 0
             ORDER BY la.created_at DESC LIMIT 8'
        );

        $deliveries = Database::first(
            'SELECT COUNT(*) AS total,
                    SUM(status = "sent") AS sent,
                    SUM(status = "logged") AS logged,
                    SUM(status = "failed") AS failed
             FROM email_logs WHERE created_at >= ?',
            [Dates::utcNow()->modify('-30 days')->format('Y-m-d H:i:s')]
        ) ?? [];

        $storage = [
            'attachments' => (int) Database::value('SELECT COUNT(*) FROM attachments'),
            'bytes'       => (int) Database::value('SELECT COALESCE(SUM(size_bytes), 0) FROM attachments'),
            'backups'     => count(\App\Services\BackupService::listBackups()),
        ];

        $this->view('dashboard/admin', [
            'title'         => 'Administration',
            'greeting'      => Dates::greeting(),
            'counts'        => $counts,
            'summary'       => ReportService::summary($period),
            'period'        => $period,
            'userStats'     => $userStats,
            'roleBreakdown' => $roleBreakdown,
            'recentAudit'   => $recentAudit,
            'failedLogins'  => $failedLogins,
            'deliveries'    => $deliveries,
            'storage'       => $storage,
            'health'        => $this->healthChecks(),
        ]);
    }

    /**
     * Practical configuration warnings for the administrator.
     *
     * @return array<int, array{level:string,title:string,detail:string,action:?array}>
     */
    private function healthChecks(): array
    {
        $issues = [];

        if (\App\Core\Env::bool('APP_DEBUG', false)) {
            $issues[] = [
                'level'  => 'danger',
                'title'  => 'Debug mode is switched on',
                'detail' => 'Detailed error messages are being shown to users. Set APP_DEBUG=false in the .env file '
                    . 'before this system is used in earnest.',
                'action' => null,
            ];
        }

        if (strtolower((string) \App\Core\Env::get('MAIL_DRIVER', 'log')) === 'log') {
            $issues[] = [
                'level'  => 'warn',
                'title'  => 'Email is being recorded, not sent',
                'detail' => 'The mail driver is set to "log", so visitors are not receiving confirmations. '
                    . 'Set MAIL_DRIVER=smtp and supply your SMTP credentials.',
                'action' => ['label' => 'Notification settings', 'href' => '/admin/settings/notifications'],
            ];
        }

        $demoUsers = (int) Database::value('SELECT COUNT(*) FROM users WHERE is_demo = 1 AND deleted_at IS NULL');

        if ($demoUsers > 0) {
            $issues[] = [
                'level'  => 'warn',
                'title'  => $demoUsers . ' demonstration account(s) are still active',
                'detail' => 'These accounts share a published password and are listed on the sign-in page. '
                    . 'Remove the demonstration data before going live.',
                'action' => ['label' => 'Manage demonstration data', 'href' => '/admin/settings/general'],
            ];
        }

        if (!\App\Core\Env::bool('SESSION_SECURE', false)) {
            $issues[] = [
                'level'  => 'info',
                'title'  => 'Session cookies are not marked secure',
                'detail' => 'Once the site is served over HTTPS, set SESSION_SECURE=true so cookies are never '
                    . 'sent over an unencrypted connection.',
                'action' => null,
            ];
        }

        $overdueReminders = count(\App\Services\ReminderService::due(200));

        if ($overdueReminders > 15) {
            $issues[] = [
                'level'  => 'warn',
                'title'  => $overdueReminders . ' reminders are overdue',
                'detail' => 'This usually means the scheduled task is not running. Point cron (or Windows Task '
                    . 'Scheduler) at "php bin/console.php maintenance:run" every fifteen minutes.',
                'action' => null,
            ];
        }

        $lastBackup = \App\Services\BackupService::listBackups()[0] ?? null;

        if ($lastBackup === null) {
            $issues[] = [
                'level'  => 'warn',
                'title'  => 'No database backup has been taken',
                'detail' => 'Take one now, and schedule regular backups.',
                'action' => ['label' => 'Backups', 'href' => '/admin/backups'],
            ];
        } elseif ($lastBackup['created'] < time() - (14 * 86400)) {
            $issues[] = [
                'level'  => 'info',
                'title'  => 'The most recent backup is over a fortnight old',
                'detail' => 'Taken ' . Dates::relative(gmdate('Y-m-d H:i:s', $lastBackup['created'])) . '.',
                'action' => ['label' => 'Backups', 'href' => '/admin/backups'],
            ];
        }

        return $issues;
    }
}
