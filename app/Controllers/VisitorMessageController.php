<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Services\AppointmentService;
use App\Services\AuditService;
use App\Services\VisitorMessageService;

/**
 * The office's inbox of messages visitors send from their tracking page, and
 * the office's replies to them.
 */
final class VisitorMessageController extends Controller
{
    public function index(): void
    {
        $filter = (string) $this->request->query('filter', 'all') === 'unread' ? 'unread' : 'all';
        $unread = VisitorMessageService::unreadCount();

        $total = $filter === 'unread' ? $unread : VisitorMessageService::inbox('all', 1, 0)['total'];
        $meta  = $this->paginate($total, VisitorMessageService::PER_PAGE, $this->request->page());
        $page  = VisitorMessageService::inbox($filter, VisitorMessageService::PER_PAGE, (int) $meta['offset']);

        $this->view('messages/index', [
            'title'     => 'Visitor messages',
            'rows'      => $page['rows'],
            'meta'      => $meta,
            'filter'    => $filter,
            'query'     => ['filter' => $filter],
            'unread'    => $unread,
            'available' => VisitorMessageService::available(),
        ]);
    }

    public function reply(int $id): void
    {
        $appointment = AppointmentService::find($id);

        if ($appointment === null) {
            $this->notFound('That appointment could not be found.');
        }

        if (!AppointmentService::canView($appointment) || !AppointmentService::canSeePrivateDetail($appointment)) {
            $this->forbidden('You may not reply on this appointment.');
        }

        if (!VisitorMessageService::available()) {
            $this->redirect('/appointments/' . $id, null, 'Run the database migration first (php bin/console.php migrate).');

            return;
        }

        $data = $this->validate([
            'message' => 'required|string|min:2|max:3000',
        ], [
            'message' => 'Reply',
        ]);

        $result = VisitorMessageService::fromOffice($appointment, (string) $data['message']);

        AuditService::log(
            'visitor_reply',
            'Appointments',
            sprintf('Replied to the visitor on %s.', $appointment['reference']),
            'appointment',
            $id
        );

        $this->redirect(
            '/appointments/' . $id . '#messages',
            $result['ok'] ? $result['message'] : null,
            $result['ok'] ? null : $result['message']
        );
    }
}
