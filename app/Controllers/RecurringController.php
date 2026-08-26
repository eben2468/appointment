<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Session;
use App\Services\RecurrenceService;

final class RecurringController extends Controller
{
    public function index(): void
    {
        $this->view('recurring/index', [
            'title'  => 'Recurring meetings',
            'series' => RecurrenceService::all(),
        ]);
    }

    public function create(): void
    {
        $this->view('recurring/form', [
            'title'      => 'New recurring meeting',
            'series'     => null,
            'categories' => $this->categories(),
            'rooms'      => $this->rooms(),
        ]);
    }

    public function store(): void
    {
        $data   = $this->validated();
        $result = RecurrenceService::createSeries($data);

        if (!$result['ok']) {
            Session::flashInput($this->request->all());
            $this->back(null, $result['message'], '/recurring/new');

            return;
        }

        $this->redirect('/recurring/' . $result['id'], $result['message']);
    }

    public function show(int $id): void
    {
        $series = RecurrenceService::find($id);

        if ($series === null) {
            $this->notFound('That recurring meeting could not be found.');
        }

        $this->view('recurring/show', [
            'title'       => (string) $series['title'],
            'series'      => $series,
            'occurrences' => RecurrenceService::occurrences($id, 40),
            'description' => RecurrenceService::describe($series),
            'nextDates'   => RecurrenceService::occurrenceDates(
                $series,
                Dates::today(),
                Dates::addDays(Dates::today(), 90)
            ),
        ]);
    }

    public function edit(int $id): void
    {
        $series = RecurrenceService::find($id);

        if ($series === null) {
            $this->notFound('That recurring meeting could not be found.');
        }

        $this->view('recurring/form', [
            'title'      => 'Edit ' . $series['title'],
            'series'     => $series,
            'categories' => $this->categories(),
            'rooms'      => $this->rooms(),
        ]);
    }

    public function update(int $id): void
    {
        $data  = $this->validated();
        $scope = (string) $this->request->input('scope', 'future');

        $result = RecurrenceService::updateSeries($id, $data, in_array($scope, ['future', 'series'], true) ? $scope : 'future');

        if (!$result['ok']) {
            $this->back(null, $result['message'], '/recurring/' . $id . '/edit');

            return;
        }

        $this->redirect('/recurring/' . $id, $result['message']);
    }

    public function end(int $id): void
    {
        $result = RecurrenceService::endSeries($id, $this->request->boolean('cancel_upcoming'));

        $result['ok']
            ? $this->redirect('/recurring', $result['message'])
            : $this->back(null, $result['message'], '/recurring/' . $id);
    }

    /** Top up occurrences for one series on demand. */
    public function generate(int $id): void
    {
        $result = RecurrenceService::generate($id);

        $message = sprintf(
            '%d occurrence(s) created%s.',
            $result['created'],
            $result['skipped'] > 0 ? ', ' . $result['skipped'] . ' skipped' : ''
        );

        if ($result['clashes'] !== []) {
            Session::flashInfo('Skipped: ' . implode('; ', array_slice($result['clashes'], 0, 6)) . '.');
        }

        $this->redirect('/recurring/' . $id, $message);
    }

    private function validated(): array
    {
        $data = $this->validate([
            'title'            => 'required|string|min:3|max:175',
            'purpose'          => 'nullable|string|max:250',
            'category_id'      => 'nullable|integer|exists:appointment_categories,id',
            'room_id'          => 'nullable|integer',
            'frequency'        => 'required|in:daily,weekly,monthly,custom',
            'interval_value'   => 'nullable|integer|between:1,12',
            'day_of_month'     => 'nullable|integer|between:1,31',
            'start_date'       => 'required|date',
            'end_date'         => 'nullable|date',
            'start_time'       => 'required|time',
            'duration_minutes' => 'required|integer|between:15,480',
            'is_private'       => 'nullable',
            'status'           => 'nullable|in:active,paused,ended',
        ], [
            'title'      => 'Meeting title',
            'frequency'  => 'How often',
            'start_date' => 'Start date',
            'start_time' => 'Start time',
        ]);

        // days_of_week arrives as an array of checkbox values.
        $data['days_of_week'] = $this->request->array('days_of_week');

        return $data;
    }

    private function categories(): array
    {
        return Database::all(
            'SELECT id, name FROM appointment_categories WHERE is_active = 1 ORDER BY sort_order, name'
        );
    }

    private function rooms(): array
    {
        return Database::all(
            'SELECT id, name, capacity FROM meeting_rooms WHERE status = "available" ORDER BY sort_order, name'
        );
    }
}
