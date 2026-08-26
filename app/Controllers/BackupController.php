<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Env;
use App\Core\Response;
use App\Services\AuditService;
use App\Services\BackupService;

final class BackupController extends Controller
{
    public function index(): void
    {
        $this->view('admin/backups/index', [
            'title'      => 'Backups',
            'backups'    => BackupService::listBackups(),
            'statistics' => BackupService::statistics(),
            'retention'  => Env::int('BACKUP_RETENTION_DAYS', 30),
        ]);
    }

    public function create(): void
    {
        $label = (string) $this->request->input('label', '');

        // A large database can take a moment; give it room.
        @set_time_limit(300);

        $result = BackupService::create($label !== '' ? $label : null);

        if ($this->request->isAjax()) {
            $result['ok'] ? $this->ok($result['message']) : $this->fail($result['message']);

            return;
        }

        $result['ok']
            ? $this->redirect('/admin/backups', $result['message'])
            : $this->back(null, $result['message'], '/admin/backups');
    }

    public function download(string $name): void
    {
        $path = BackupService::pathFor($name);

        if ($path === null) {
            $this->notFound('That backup file could not be found.');
        }

        AuditService::log(
            'download_backup',
            'Administration',
            'Downloaded the backup file ' . basename($path) . '.',
            'backup',
            null
        );

        Response::stream($path, basename($path), 'application/sql', false);
    }

    public function destroy(string $name): void
    {
        BackupService::delete($name)
            ? $this->redirect('/admin/backups', 'Backup deleted.')
            : $this->back(null, 'That backup file could not be found.', '/admin/backups');
    }
}
