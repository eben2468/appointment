<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Response;
use App\Core\Settings;
use App\Core\Validator;
use App\Services\AuditService;
use App\Services\ReportService;
use App\Support\Pdf;
use App\Support\Spreadsheet;
use App\Support\Ui;

/**
 * Reports.
 *
 * Every figure is an aggregate over the appointments table for the chosen
 * period. Each report can be exported to PDF, Excel or CSV with the same filters
 * applied, so what is printed always matches what was on screen.
 */
final class ReportController extends Controller
{
    private const REPORTS = [
        'summary'       => ['Appointment summary', 'Totals by status, with completion and cancellation rates.', 'bar-chart'],
        'trends'        => ['Monthly trends', 'How demand has moved over the past year.', 'trending-up'],
        'categories'    => ['Categories', 'What the office is asked about, and how much time each subject takes.', 'pie-chart'],
        'visitors'      => ['Visitors', 'Who comes most often, and which organisations they represent.', 'users'],
        'rooms'         => ['Meeting rooms', 'How heavily each room is used.', 'door'],
        'cancellations' => ['Cancellations', 'What was called off, by whom, and why.', 'calendar-x'],
        'no-shows'      => ['No-shows', 'Visitors who did not attend, and repeat offenders.', 'user-x'],
        'demand'        => ['Demand patterns', 'Which days and hours are busiest.', 'clock'],
        'follow-ups'    => ['Follow-ups', 'What was promised after meetings, and whether it was done.', 'clipboard-check'],
    ];

    public function index(): void
    {
        $filters = $this->filters();

        $this->view('reports/index', [
            'title'      => 'Reports',
            'reports'    => self::REPORTS,
            'filters'    => $filters,
            'summary'    => ReportService::summary($filters),
            'trend'      => ReportService::monthlyTrend(12, []),
            'categories' => ReportService::byCategory($filters),
            'statuses'   => ReportService::byStatus($filters),
            'periodLabel'=> ReportService::periodLabel($filters),
            'options'    => $this->filterOptions(),
        ]);
    }

    public function show(string $report): void
    {
        if (!isset(self::REPORTS[$report])) {
            $this->notFound('There is no report by that name.');
        }

        $filters = $this->filters();

        $this->view('reports/show', array_merge([
            'title'       => self::REPORTS[$report][0],
            'report'      => $report,
            'meta'        => self::REPORTS[$report],
            'reports'     => self::REPORTS,
            'filters'     => $filters,
            'periodLabel' => ReportService::periodLabel($filters),
            'options'     => $this->filterOptions(),
        ], $this->dataFor($report, $filters)));
    }

    public function export(string $report, string $format): void
    {
        if (!isset(self::REPORTS[$report])) {
            $this->notFound('There is no report by that name.');
        }

        $format = strtolower($format);

        if (!in_array($format, ['pdf', 'xlsx', 'csv'], true)) {
            $this->notFound('That export format is not supported.');
        }

        $filters = $this->filters();
        $data    = $this->dataFor($report, $filters);
        $label   = self::REPORTS[$report][0];
        $period  = ReportService::periodLabel($filters);

        AuditService::log(
            'export',
            'Reports',
            sprintf('Exported the "%s" report (%s) as %s.', $label, $period, strtoupper($format)),
            'report',
            null
        );

        $filename = 'vvu-' . $report . '-' . Dates::today();

        if ($format === 'pdf') {
            Response::download($filename . '.pdf', $this->pdf($report, $label, $period, $filters, $data), 'application/pdf');

            return;
        }

        $sheet = $this->spreadsheet($report, $label, $period, $data);

        if ($format === 'csv') {
            Response::download($filename . '.csv', $sheet->csv(), Spreadsheet::MIME_CSV);

            return;
        }

        Response::download($filename . '.xlsx', $sheet->xlsx(), Spreadsheet::MIME_XLSX);
    }

    // ------------------------------------------------------------------ data

    /** @return array<string, mixed> */
    private function dataFor(string $report, array $filters): array
    {
        return match ($report) {
            'trends' => [
                'trend'   => ReportService::monthlyTrend(12, $filters),
                'summary' => ReportService::summary($filters),
            ],
            'categories' => [
                'categories' => ReportService::byCategory($filters),
                'modes'      => ReportService::byMode($filters),
                'summary'    => ReportService::summary($filters),
            ],
            'visitors' => [
                'top'           => ReportService::topVisitors($filters, 25),
                'organisations' => ReportService::topOrganisations($filters, 15),
                'mix'           => ReportService::visitorMix($filters),
                'summary'       => ReportService::summary($filters),
            ],
            'rooms' => [
                'rooms'   => ReportService::roomUtilisation($filters),
                'summary' => ReportService::summary($filters),
            ],
            'cancellations' => [
                'cancellations' => ReportService::cancellations($filters, 200),
                'summary'       => ReportService::summary($filters),
            ],
            'no-shows' => [
                'noShows' => ReportService::noShows($filters, 200),
                'summary' => ReportService::summary($filters),
            ],
            'demand' => [
                'byHour'    => ReportService::byHour($filters),
                'byWeekday' => ReportService::byWeekday($filters),
                'summary'   => ReportService::summary($filters),
            ],
            'follow-ups' => [
                'followUps' => ReportService::followUpSummary($filters),
                'summary'   => ReportService::summary($filters),
            ],
            default => [
                'summary'    => ReportService::summary($filters),
                'statuses'   => ReportService::byStatus($filters),
                'categories' => ReportService::byCategory($filters),
                'modes'      => ReportService::byMode($filters),
                'rows'       => ReportService::appointmentRows($filters, 500),
            ],
        };
    }

    // ------------------------------------------------------------------- PDF

    private function pdf(string $report, string $label, string $period, array $filters, array $data): string
    {
        $pdf = new Pdf($report === 'summary' || $report === 'visitors' ? 'landscape' : 'portrait');

        $pdf->setInstitution(Settings::universityName(), Settings::officeName())
            ->setHeading($label, $period)
            ->setFooterNote(Settings::officeName() . ' · Generated from live records');

        $summary = $data['summary'] ?? [];

        if ($summary !== []) {
            $pdf->heading('Overview');
            $pdf->statRow([
                'Total'     => $summary['total'],
                'Confirmed' => $summary['confirmed'] + $summary['rescheduled'],
                'Completed' => $summary['completed'],
                'Cancelled' => $summary['cancelled'],
            ]);
            $pdf->statRow([
                'Pending'    => $summary['pending'],
                'Declined'   => $summary['declined'],
                'No-shows'   => $summary['no_show'],
                'Visitors'   => $summary['total_visitors'],
            ]);
            $pdf->statRow([
                'Completion rate'   => $summary['completion_rate'] . '%',
                'Cancellation rate' => $summary['cancellation_rate'] . '%',
                'No-show rate'      => $summary['no_show_rate'] . '%',
                'Average length'    => $summary['average_minutes'] . ' min',
            ]);
        }

        switch ($report) {
            case 'trends':
                $pdf->heading('Appointments by month');
                $pdf->barChart(array_column($data['trend'], 'total', 'label'));

                $pdf->heading('Detail');
                $pdf->table(
                    ['Month', 'Total', 'Scheduled', 'Completed', 'Cancelled', 'Declined', 'No-show'],
                    array_map(
                        static fn (array $r): array => [
                            $r['label'], $r['total'], $r['scheduled'], $r['completed'],
                            $r['cancelled'], $r['declined'], $r['no_show'],
                        ],
                        $data['trend']
                    ),
                    [2, 1, 1, 1, 1, 1, 1],
                    ['left', 'right', 'right', 'right', 'right', 'right', 'right']
                );
                break;

            case 'categories':
                $pdf->heading('Appointments by category');
                $pdf->barChart(array_column($data['categories'], 'total', 'label'));

                $pdf->heading('Detail');
                $pdf->table(
                    ['Category', 'Total', 'Completed', 'Cancelled', 'No-show', 'Time booked'],
                    array_map(
                        static fn (array $r): array => [
                            $r['label'], $r['total'], $r['completed'], $r['cancelled'], $r['no_show'],
                            Dates::humanDuration((int) $r['minutes']),
                        ],
                        $data['categories']
                    ),
                    [2.6, 1, 1, 1, 1, 1.4],
                    ['left', 'right', 'right', 'right', 'right', 'right']
                );
                break;

            case 'visitors':
                $pdf->heading('Most frequent visitors');
                $pdf->table(
                    ['Visitor', 'Organisation', 'Total', 'Completed', 'Cancelled', 'No-show', 'Last seen'],
                    array_map(
                        static fn (array $r): array => [
                            $r['full_name'], $r['organization'] ?? '', $r['total'], $r['completed'],
                            $r['cancelled'], $r['no_show'], Dates::shortDate((string) $r['last_date']),
                        ],
                        $data['top']
                    ),
                    [2.4, 2.4, .8, 1, 1, 1, 1.4],
                    ['left', 'left', 'right', 'right', 'right', 'right', 'left']
                );

                if ($data['organisations'] !== []) {
                    $pdf->heading('By organisation');
                    $pdf->barChart(array_column($data['organisations'], 'total', 'label'));
                }
                break;

            case 'rooms':
                $pdf->heading('Room utilisation');
                $pdf->table(
                    ['Room', 'Type', 'Capacity', 'Bookings', 'Time booked', 'Visitors', 'Completed', 'Cancelled'],
                    array_map(
                        static fn (array $r): array => [
                            $r['label'], ucfirst((string) ($r['room_type'] ?? '')), $r['capacity'] ?? '',
                            $r['bookings'], Dates::humanDuration((int) $r['minutes']),
                            $r['visitors'], $r['completed'], $r['cancelled'],
                        ],
                        $data['rooms']
                    ),
                    [2.4, 1.1, 1, 1, 1.4, 1, 1.1, 1.1],
                    ['left', 'left', 'right', 'right', 'right', 'right', 'right', 'right']
                );
                break;

            case 'cancellations':
                $pdf->heading('Who cancelled');
                $pdf->barChart(array_column($data['cancellations']['split'], 'total', 'label'));

                $pdf->heading('Cancelled appointments');
                $pdf->table(
                    ['Reference', 'Date', 'Visitor', 'Category', 'Cancelled by', 'Reason'],
                    array_map(
                        static fn (array $r): array => [
                            $r['reference'],
                            Dates::shortDate((string) $r['appointment_date']),
                            (int) $r['is_private'] === 1 ? '[confidential]' : (string) ($r['visitor_name'] ?? ''),
                            (string) ($r['category_name'] ?? ''),
                            (int) $r['cancelled_by_visitor'] === 1
                                ? 'Visitor'
                                : (trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? '')) ?: 'Office'),
                            (string) ($r['cancellation_reason'] ?? ''),
                        ],
                        $data['cancellations']['rows']
                    ),
                    [1.4, 1.1, 1.8, 1.6, 1.4, 3],
                );
                break;

            case 'no-shows':
                $pdf->heading('No-shows');
                $pdf->table(
                    ['Reference', 'Date', 'Visitor', 'Organisation', 'Category', 'Their no-shows'],
                    array_map(
                        static fn (array $r): array => [
                            $r['reference'],
                            Dates::shortDate((string) $r['appointment_date']),
                            (int) $r['is_private'] === 1 ? '[confidential]' : (string) ($r['visitor_name'] ?? ''),
                            (string) ($r['visitor_organization'] ?? ''),
                            (string) ($r['category_name'] ?? ''),
                            (string) $r['visitor_no_shows'],
                        ],
                        $data['noShows']
                    ),
                    [1.4, 1.1, 2, 2, 1.6, 1.2],
                    ['left', 'left', 'left', 'left', 'left', 'right']
                );
                break;

            case 'demand':
                $pdf->heading('Busiest hours');
                $pdf->barChart(array_column($data['byHour'], 'total', 'label'));

                $pdf->heading('Busiest days');
                $pdf->barChart(array_column($data['byWeekday'], 'total', 'label'));
                break;

            case 'follow-ups':
                $followUps = $data['followUps'];

                $pdf->heading('Follow-up tasks');
                $pdf->statRow([
                    'Total'       => $followUps['total'],
                    'Completed'   => $followUps['completed'],
                    'Outstanding' => $followUps['pending'] + $followUps['in_progress'],
                    'Overdue'     => $followUps['overdue'],
                ]);

                $pdf->heading('By owner');
                $pdf->table(
                    ['Owner', 'Total', 'Completed', 'Overdue'],
                    array_map(
                        static fn (array $r): array => [trim((string) $r['label']), $r['total'], $r['completed'], $r['overdue']],
                        $followUps['by_owner']
                    ),
                    [3, 1, 1, 1],
                    ['left', 'right', 'right', 'right']
                );
                break;

            default:
                $pdf->heading('By status');
                $pdf->barChart(array_column($data['statuses'] ?? [], 'total', 'label'));

                $pdf->heading('By category');
                $pdf->barChart(array_column($data['categories'] ?? [], 'total', 'label'));

                $pdf->heading('Appointments in this period');
                $pdf->table(
                    ['Reference', 'Date', 'Time', 'Visitor', 'Category', 'Status'],
                    array_map(
                        static fn (array $r): array => [
                            $r['reference'],
                            Dates::shortDate((string) $r['appointment_date']),
                            substr((string) $r['start_time'], 0, 5),
                            (int) $r['is_private'] === 1 ? '[confidential]' : (string) ($r['visitor_name'] ?? ''),
                            (string) ($r['category_name'] ?? ''),
                            (string) $r['status_name'],
                        ],
                        array_slice($data['rows'] ?? [], 0, 400)
                    ),
                    [1.5, 1.2, .9, 2.4, 2, 1.4]
                );
                break;
        }

        return $pdf->output();
    }

    // ------------------------------------------------------------ spreadsheet

    private function spreadsheet(string $report, string $label, string $period, array $data): Spreadsheet
    {
        $sheet   = new Spreadsheet();
        $caption = $period . ' · exported ' . Dates::now()->format('j M Y H:i') . ' · ' . Settings::officeName();

        switch ($report) {
            case 'trends':
                $sheet->addSheet('Monthly trends',
                    ['Month', 'Total', 'Scheduled', 'Pending', 'Completed', 'Cancelled', 'Declined', 'No-show'],
                    array_map(
                        static fn (array $r): array => [
                            $r['label'], $r['total'], $r['scheduled'], $r['pending'],
                            $r['completed'], $r['cancelled'], $r['declined'], $r['no_show'],
                        ],
                        $data['trend']
                    ),
                    [16, 10, 12, 10, 12, 12, 11, 10], $label, $caption);
                break;

            case 'categories':
                $sheet->addSheet('Categories',
                    ['Category', 'Total', 'Completed', 'Cancelled', 'No-show', 'Minutes booked'],
                    array_map(
                        static fn (array $r): array => [
                            $r['label'], $r['total'], $r['completed'], $r['cancelled'], $r['no_show'], $r['minutes'],
                        ],
                        $data['categories']
                    ),
                    [32, 10, 12, 12, 10, 15], $label, $caption);

                $sheet->addSheet('Formats', ['Format', 'Total'],
                    array_map(static fn (array $r): array => [$r['label'], $r['total']], $data['modes']),
                    [24, 10]);
                break;

            case 'visitors':
                $sheet->addSheet('Visitors',
                    ['Visitor', 'Organisation', 'Email', 'Telephone', 'Type', 'Total', 'Completed', 'Cancelled', 'No-show', 'Last seen'],
                    array_map(
                        static fn (array $r): array => [
                            $r['full_name'], $r['organization'] ?? '', $r['email'] ?? '', $r['phone'] ?? '',
                            ucfirst((string) $r['visitor_type']), $r['total'], $r['completed'],
                            $r['cancelled'], $r['no_show'], (string) $r['last_date'],
                        ],
                        $data['top']
                    ),
                    [28, 28, 26, 16, 14, 9, 11, 11, 10, 13], $label, $caption);

                $sheet->addSheet('Organisations', ['Organisation', 'Appointments', 'People', 'Completed'],
                    array_map(
                        static fn (array $r): array => [$r['label'], $r['total'], $r['people'], $r['completed']],
                        $data['organisations']
                    ),
                    [36, 14, 10, 12]);
                break;

            case 'rooms':
                $sheet->addSheet('Rooms',
                    ['Room', 'Type', 'Capacity', 'Bookings', 'Minutes', 'Visitors', 'Completed', 'Cancelled'],
                    array_map(
                        static fn (array $r): array => [
                            $r['label'], ucfirst((string) ($r['room_type'] ?? '')), $r['capacity'] ?? '',
                            $r['bookings'], $r['minutes'], $r['visitors'], $r['completed'], $r['cancelled'],
                        ],
                        $data['rooms']
                    ),
                    [28, 12, 11, 11, 11, 11, 12, 12], $label, $caption);
                break;

            case 'cancellations':
                $sheet->addSheet('Cancellations',
                    ['Reference', 'Date', 'Time', 'Visitor', 'Organisation', 'Category', 'Cancelled by', 'When', 'Reason'],
                    array_map(
                        static fn (array $r): array => [
                            $r['reference'], (string) $r['appointment_date'], substr((string) $r['start_time'], 0, 5),
                            (int) $r['is_private'] === 1 ? '[confidential]' : (string) ($r['visitor_name'] ?? ''),
                            (int) $r['is_private'] === 1 ? '' : (string) ($r['visitor_organization'] ?? ''),
                            (string) ($r['category_name'] ?? ''),
                            (int) $r['cancelled_by_visitor'] === 1
                                ? 'Visitor'
                                : (trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? '')) ?: 'Office'),
                            Dates::humanStamp((string) $r['cancelled_at']),
                            (string) ($r['cancellation_reason'] ?? ''),
                        ],
                        $data['cancellations']['rows']
                    ),
                    [16, 12, 8, 24, 24, 20, 18, 20, 46], $label, $caption);
                break;

            case 'no-shows':
                $sheet->addSheet('No-shows',
                    ['Reference', 'Date', 'Time', 'Visitor', 'Organisation', 'Email', 'Telephone', 'Category', 'Their no-shows'],
                    array_map(
                        static fn (array $r): array => [
                            $r['reference'], (string) $r['appointment_date'], substr((string) $r['start_time'], 0, 5),
                            (int) $r['is_private'] === 1 ? '[confidential]' : (string) ($r['visitor_name'] ?? ''),
                            (int) $r['is_private'] === 1 ? '' : (string) ($r['visitor_organization'] ?? ''),
                            (int) $r['is_private'] === 1 ? '' : (string) ($r['visitor_email'] ?? ''),
                            (int) $r['is_private'] === 1 ? '' : (string) ($r['visitor_phone'] ?? ''),
                            (string) ($r['category_name'] ?? ''),
                            $r['visitor_no_shows'],
                        ],
                        $data['noShows']
                    ),
                    [16, 12, 8, 24, 24, 26, 16, 20, 14], $label, $caption);
                break;

            case 'demand':
                $sheet->addSheet('By hour', ['Hour', 'Appointments'],
                    array_map(static fn (array $r): array => [$r['label'], $r['total']], $data['byHour']),
                    [16, 14], $label, $caption);

                $sheet->addSheet('By weekday', ['Day', 'Appointments'],
                    array_map(static fn (array $r): array => [$r['label'], $r['total']], $data['byWeekday']),
                    [16, 14]);
                break;

            case 'follow-ups':
                $followUps = $data['followUps'];

                $sheet->addSheet('Follow-ups by owner',
                    ['Owner', 'Total', 'Completed', 'Overdue'],
                    array_map(
                        static fn (array $r): array => [trim((string) $r['label']), $r['total'], $r['completed'], $r['overdue']],
                        $followUps['by_owner']
                    ),
                    [30, 10, 12, 10], $label, $caption);
                break;

            default:
                $summary = $data['summary'];

                $sheet->addSheet('Summary', ['Measure', 'Value'], [
                    ['Total appointments', $summary['total']],
                    ['Pending', $summary['pending']],
                    ['Confirmed', $summary['confirmed']],
                    ['Rescheduled', $summary['rescheduled']],
                    ['Completed', $summary['completed']],
                    ['Declined', $summary['declined']],
                    ['Cancelled', $summary['cancelled']],
                    ['No-shows', $summary['no_show']],
                    ['Confidential', $summary['private']],
                    ['Distinct visitors', $summary['distinct_visitors']],
                    ['Total people expected', $summary['total_visitors']],
                    ['Total minutes booked', $summary['total_minutes']],
                    ['Average length (minutes)', $summary['average_minutes']],
                    ['Completion rate (%)', $summary['completion_rate']],
                    ['Cancellation rate (%)', $summary['cancellation_rate']],
                    ['No-show rate (%)', $summary['no_show_rate']],
                    ['Average hours to decision', $summary['response_hours'] ?? ''],
                ], [34, 16], $label, $caption);

                $sheet->addSheet('Appointments',
                    ['Reference', 'Date', 'Start', 'End', 'Status', 'Category', 'Room', 'Visitor', 'Organisation', 'Purpose'],
                    array_map(
                        static fn (array $r): array => [
                            $r['reference'], (string) $r['appointment_date'],
                            substr((string) $r['start_time'], 0, 5), substr((string) $r['end_time'], 0, 5),
                            (string) $r['status_name'], (string) ($r['category_name'] ?? ''),
                            (string) ($r['room_name'] ?? ''),
                            (int) $r['is_private'] === 1 ? '[confidential]' : (string) ($r['visitor_name'] ?? ''),
                            (int) $r['is_private'] === 1 ? '' : (string) ($r['visitor_organization'] ?? ''),
                            (int) $r['is_private'] === 1 ? '[confidential]' : (string) ($r['purpose'] ?? ''),
                        ],
                        $data['rows']
                    ),
                    [16, 12, 8, 8, 16, 20, 18, 24, 24, 40]);
                break;
        }

        return $sheet;
    }

    // --------------------------------------------------------------- filters

    private function filters(): array
    {
        $period  = ReportService::defaultPeriod();
        $filters = [];

        $from = (string) $this->request->query('from', $period['from']);
        $to   = (string) $this->request->query('to', $period['to']);

        $filters['from'] = Validator::isDate($from) ? $from : $period['from'];
        $filters['to']   = Validator::isDate($to) ? $to : $period['to'];

        if ($filters['to'] < $filters['from']) {
            [$filters['from'], $filters['to']] = [$filters['to'], $filters['from']];
        }

        foreach (['category_id', 'room_id', 'status', 'mode', 'organization'] as $key) {
            if ($this->request->filled($key)) {
                $filters[$key] = $this->request->query($key);
            }
        }

        return $filters;
    }

    private function filterOptions(): array
    {
        return [
            'categories'    => Database::all('SELECT id, name FROM appointment_categories ORDER BY sort_order, name'),
            'rooms'         => Database::all('SELECT id, name FROM meeting_rooms ORDER BY sort_order, name'),
            'statuses'      => Database::all('SELECT slug, name FROM appointment_statuses ORDER BY sort_order'),
            'organisations' => \App\Services\VisitorService::organisations(),
        ];
    }
}
