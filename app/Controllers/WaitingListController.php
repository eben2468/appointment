<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Response;
use App\Core\View;
use App\Services\AvailabilityService;
use App\Services\WaitingListService;

final class WaitingListController extends Controller
{
    private const PER_PAGE = 25;

    public function index(): void
    {
        $filters = [];

        foreach (['status', 'search', 'date'] as $key) {
            if ($this->request->filled($key)) {
                $filters[$key] = $this->request->query($key);
            }
        }

        $count  = WaitingListService::search($filters, 1, 0);
        $meta   = $this->paginate($count['total'], self::PER_PAGE, $this->request->page());
        $result = WaitingListService::search($filters, self::PER_PAGE, $meta['offset']);

        $summary = Database::first(
            'SELECT COUNT(*) AS total,
                    SUM(status = "waiting") AS waiting,
                    SUM(status = "notified") AS notified,
                    SUM(status = "converted") AS converted,
                    SUM(status = "expired") AS expired
             FROM waiting_list'
        ) ?? [];

        // For each waiting entry, is anything free on the day they asked for?
        $openings = [];

        foreach ($result['rows'] as $row) {
            if ((string) $row['status'] !== 'waiting') {
                continue;
            }

            $openings[(int) $row['id']] = count(AvailabilityService::availableSlots(
                (string) $row['preferred_date'],
                (int) $row['duration_minutes']
            ));
        }

        $this->view('waiting/index', [
            'title'    => 'Waiting list',
            'rows'     => $result['rows'],
            'meta'     => $meta,
            'filters'  => $filters,
            'query'    => array_filter($filters, static fn ($v): bool => is_scalar($v)),
            'summary'  => $summary,
            'openings' => $openings,
        ]);
    }

    public function convertPanel(int $id): void
    {
        $entry = WaitingListService::find($id);

        if ($entry === null) {
            $this->notFound('That waiting-list entry could not be found.');
        }

        Response::html(View::render('waiting/panels/convert', [
            'entry'       => $entry,
            'suggestions' => AvailabilityService::nextAvailable(
                max((string) $entry['preferred_date'], Dates::today()),
                (int) $entry['duration_minutes'],
                8
            ),
            'rooms'       => Database::all(
                'SELECT id, name, capacity FROM meeting_rooms WHERE status = "available" ORDER BY sort_order, name'
            ),
        ]));
    }

    public function convert(int $id): void
    {
        $data = $this->validate([
            'appointment_date' => 'required|date',
            'start_time'       => 'required|time',
            'duration_minutes' => 'nullable|integer|between:10,480',
            'room_id'          => 'nullable|integer',
        ], [
            'appointment_date' => 'Date',
            'start_time'       => 'Time',
        ]);

        $result = WaitingListService::convert(
            $id,
            $data['appointment_date'],
            $data['start_time'],
            isset($data['duration_minutes']) ? (int) $data['duration_minutes'] : null,
            !empty($data['room_id']) ? (int) $data['room_id'] : null
        );

        if ($this->request->isAjax()) {
            $result['ok']
                ? $this->ok($result['message'], ['redirect' => \App\Core\Url::to('/appointments/' . ($result['appointment_id'] ?? 0))])
                : $this->fail($result['message']);

            return;
        }

        $result['ok']
            ? $this->redirect('/appointments/' . ($result['appointment_id'] ?? 0), $result['message'])
            : $this->back(null, $result['message'], '/waiting-list');
    }

    public function status(int $id): void
    {
        $result = WaitingListService::setStatus($id, (string) $this->request->input('status', ''));

        if ($this->request->isAjax()) {
            $result['ok'] ? $this->ok($result['message']) : $this->fail($result['message']);

            return;
        }

        $result['ok']
            ? $this->redirect('/waiting-list', $result['message'])
            : $this->back(null, $result['message'], '/waiting-list');
    }
}
