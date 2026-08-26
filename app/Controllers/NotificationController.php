<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Env;
use App\Core\Response;
use App\Core\Settings;
use App\Core\View;
use App\Services\NotificationService;
use App\Services\ReminderService;

/**
 * The notifications centre: what the system has told this user, what it has sent
 * to visitors, and what is queued to go out.
 */
final class NotificationController extends Controller
{
    private const PER_PAGE = 30;

    public function index(): void
    {
        $userId = (int) Auth::id();
        $filter = (string) $this->request->query('filter', 'all');

        $where    = ['user_id = :uid'];
        $bindings = ['uid' => $userId];

        if ($filter === 'unread') {
            $where[] = 'is_read = 0';
        }

        $clause = implode(' AND ', $where);
        $total  = (int) Database::value("SELECT COUNT(*) FROM notifications WHERE $clause", $bindings);
        $meta   = $this->paginate($total, self::PER_PAGE, $this->request->page());

        $rows = Database::all(
            "SELECT * FROM notifications WHERE $clause
             ORDER BY created_at DESC, id DESC
             LIMIT " . self::PER_PAGE . " OFFSET " . $meta['offset'],
            $bindings
        );

        $this->view('notifications/index', [
            'title'  => 'Notifications',
            'rows'   => $rows,
            'meta'   => $meta,
            'filter' => $filter,
            'query'  => ['filter' => $filter],
            'unread' => NotificationService::unreadCount($userId),
        ]);
    }

    /** The dropdown in the top bar. Rendered without a layout. */
    public function recent(): void
    {
        $rows = NotificationService::recent(null, 8);

        Response::html(View::render('notifications/recent', ['rows' => $rows]));
    }

    /** Everything the system has sent to visitors. */
    public function log(): void
    {
        $channel = (string) $this->request->query('channel', 'email');
        $status  = (string) $this->request->query('status', '');
        $page    = $this->request->page();

        if ($channel === 'sms' || $channel === 'whatsapp') {
            $where    = ['channel = :channel'];
            $bindings = ['channel' => $channel];

            if ($status !== '') {
                $where[]            = 'status = :status';
                $bindings['status'] = $status;
            }

            $clause = implode(' AND ', $where);
            $total  = (int) Database::value("SELECT COUNT(*) FROM sms_logs WHERE $clause", $bindings);
            $meta   = $this->paginate($total, self::PER_PAGE, $page);

            $rows = Database::all(
                "SELECT s.*, a.reference FROM sms_logs s
                 LEFT JOIN appointments a ON a.id = s.appointment_id
                 WHERE $clause ORDER BY s.created_at DESC
                 LIMIT " . self::PER_PAGE . " OFFSET " . $meta['offset'],
                $bindings
            );
        } else {
            $where    = ['1 = 1'];
            $bindings = [];

            if ($status !== '') {
                $where[]            = 'status = :status';
                $bindings['status'] = $status;
            }

            $clause = implode(' AND ', $where);
            $total  = (int) Database::value("SELECT COUNT(*) FROM email_logs WHERE $clause", $bindings);
            $meta   = $this->paginate($total, self::PER_PAGE, $page);

            $rows = Database::all(
                "SELECT e.*, a.reference FROM email_logs e
                 LEFT JOIN appointments a ON a.id = e.appointment_id
                 WHERE $clause ORDER BY e.created_at DESC
                 LIMIT " . self::PER_PAGE . " OFFSET " . $meta['offset'],
                $bindings
            );
        }

        $summary = Database::first(
            'SELECT COUNT(*) AS total,
                    SUM(status = "sent") AS sent,
                    SUM(status = "logged") AS logged,
                    SUM(status = "failed") AS failed
             FROM email_logs'
        ) ?? [];

        $this->view('notifications/log', [
            'title'    => 'Delivery log',
            'rows'     => $rows,
            'meta'     => $meta,
            'channel'  => $channel,
            'status'   => $status,
            'query'    => ['channel' => $channel, 'status' => $status],
            'summary'  => $summary,
            'driver'   => (string) Env::get('MAIL_DRIVER', 'log'),
            'smsOn'    => Settings::bool('sms_enabled', false),
        ]);
    }

    /** Reminders queued and already sent. */
    public function reminders(): void
    {
        $this->view('notifications/reminders', [
            'title'    => 'Reminders',
            'queued'   => ReminderService::queued(60),
            'history'  => ReminderService::history(40),
            'dueNow'   => count(ReminderService::due(500)),
            'settings' => [
                'first_enabled'  => Settings::bool('reminder_first_enabled', true),
                'first_hours'    => Settings::int('reminder_first_hours', 24),
                'second_enabled' => Settings::bool('reminder_second_enabled', true),
                'second_hours'   => Settings::int('reminder_second_hours', 1),
                'email'          => Settings::bool('email_enabled', true),
                'sms'            => Settings::bool('sms_enabled', false),
                'whatsapp'       => Settings::bool('whatsapp_enabled', false),
            ],
        ]);
    }
}
