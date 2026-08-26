<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Response;
use App\Core\Settings;
use App\Services\AuditService;
use App\Support\Spreadsheet;

/**
 * The activity log.
 *
 * Read-only by design. There is no edit or delete action anywhere in the
 * application, and no role is granted a permission that would allow one; the
 * only way entries leave is the retention prune in the scheduled task.
 */
final class AuditController extends Controller
{
    private const PER_PAGE = 40;

    public function index(): void
    {
        $filters = [];

        foreach (['search', 'module', 'action', 'user_id', 'from', 'to'] as $key) {
            if ($this->request->filled($key)) {
                $filters[$key] = $this->request->query($key);
            }
        }

        $count  = AuditService::search($filters, 1, 0);
        $meta   = $this->paginate($count['total'], self::PER_PAGE, $this->request->page());
        $result = AuditService::search($filters, self::PER_PAGE, $meta['offset']);

        $summary = Database::first(
            'SELECT COUNT(*) AS total,
                    COUNT(DISTINCT user_id) AS people,
                    MIN(created_at) AS earliest,
                    MAX(created_at) AS latest
             FROM audit_logs'
        ) ?? [];

        $today = (int) Database::value(
            'SELECT COUNT(*) FROM audit_logs WHERE DATE(created_at) = UTC_DATE()'
        );

        $this->view('admin/audit/index', [
            'title'     => 'Activity log',
            'rows'      => $result['rows'],
            'meta'      => $meta,
            'filters'   => $filters,
            'query'     => $filters,
            'modules'   => AuditService::modules(),
            'actions'   => AuditService::actions(),
            'users'     => Database::all(
                'SELECT id, first_name, last_name FROM users WHERE deleted_at IS NULL ORDER BY first_name'
            ),
            'summary'   => $summary,
            'today'     => $today,
            'retention' => Settings::int('audit_retention_days', 1095),
        ]);
    }

    public function export(): void
    {
        $filters = [];

        foreach (['search', 'module', 'action', 'user_id', 'from', 'to'] as $key) {
            if ($this->request->filled($key)) {
                $filters[$key] = $this->request->query($key);
            }
        }

        $result = AuditService::search($filters, 10000, 0);

        $sheet = new Spreadsheet();
        $sheet->addSheet(
            'Activity log',
            ['When (UTC)', 'User', 'Role', 'Action', 'Module', 'What happened', 'Record', 'IP address'],
            array_map(
                static fn (array $row): array => [
                    (string) $row['created_at'],
                    (string) $row['user_name'],
                    (string) ($row['user_role'] ?? ''),
                    (string) $row['action'],
                    (string) $row['module'],
                    (string) $row['description'],
                    trim(($row['record_type'] ?? '') . ' ' . ($row['record_id'] ?? '')),
                    (string) ($row['ip_address'] ?? ''),
                ],
                $result['rows']
            ),
            [20, 24, 20, 18, 18, 70, 18, 16],
            'Activity log — ' . Settings::officeName(),
            count($result['rows']) . ' entr(ies) · exported ' . Dates::now()->format('j M Y H:i')
        );

        AuditService::log(
            'export',
            'Audit',
            sprintf('Exported %d activity log entr(ies).', count($result['rows'])),
            'audit',
            null
        );

        if (strtolower((string) $this->request->query('format', 'xlsx')) === 'csv') {
            Response::download('activity-log-' . Dates::today() . '.csv', $sheet->csv(), Spreadsheet::MIME_CSV);

            return;
        }

        Response::download('activity-log-' . Dates::today() . '.xlsx', $sheet->xlsx(), Spreadsheet::MIME_XLSX);
    }
}
