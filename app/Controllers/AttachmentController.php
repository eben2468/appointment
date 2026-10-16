<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Path;
use App\Core\Response;
use App\Services\AppointmentService;
use App\Services\AuditService;
use App\Support\Uploads;

/**
 * Serves uploaded documents.
 *
 * Files live outside the web root, so the only way to reach one is through this
 * controller — which checks that the user may see the appointment it belongs to
 * before streaming a single byte.
 */
final class AttachmentController extends Controller
{
    public function show(int $id): void
    {
        $file = Database::first('SELECT * FROM attachments WHERE id = ?', [$id]);

        if ($file === null) {
            $this->notFound('That document could not be found.');
        }

        // Inherit the permissions of the appointment it is attached to.
        if ($file['appointment_id'] !== null) {
            $appointment = AppointmentService::find((int) $file['appointment_id']);

            if ($appointment === null) {
                $this->notFound('That document is no longer available.');
            }

            if (!AppointmentService::canView($appointment)
                || !AppointmentService::canSeePrivateDetail($appointment)) {
                $this->forbidden('You do not have permission to open this document.');
            }
        } elseif (!Auth::can('visitors.view')) {
            $this->forbidden('You do not have permission to open this document.');
        }

        $path = Uploads::absolutePath((string) $file['relative_path']);

        if (!is_file($path)) {
            $this->notFound('The file is recorded but missing from storage. Please tell the IT Directorate.');
        }

        AuditService::log(
            'download',
            'Attachments',
            sprintf('Opened the document "%s".', $file['original_name']),
            'attachment',
            $id
        );

        // Never let the browser execute what it downloads.
        $mime   = (string) $file['mime_type'];
        $inline = in_array($mime, ['application/pdf', 'image/jpeg', 'image/png', 'image/gif', 'image/webp'], true);

        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; img-src 'self'; object-src 'none'");

        Response::stream($path, (string) $file['original_name'], $mime, $inline);
    }

    public function destroy(int $id): void
    {
        $file = Database::first('SELECT * FROM attachments WHERE id = ?', [$id]);

        if ($file === null) {
            $this->notFound('That document could not be found.');
        }

        if ($file['appointment_id'] !== null) {
            $appointment = AppointmentService::find((int) $file['appointment_id']);

            if ($appointment !== null && !AppointmentService::canSeePrivateDetail($appointment)) {
                $this->forbidden('You do not have permission to remove this document.');
            }
        }

        Uploads::delete($id);

        AuditService::log(
            'delete',
            'Attachments',
            sprintf('Deleted the document "%s".', $file['original_name']),
            'attachment',
            $id,
            $file,
            null
        );

        $this->back('Document removed.', null, '/appointments');
    }

    /**
     * Branding images (the university logo). Public by design — they appear on
     * the sign-in page and in emails — but the path is sanitised so nothing else
     * under storage/ can be reached.
     */
    public function publicFile(string $path): void
    {
        // chr(92) is a backslash: strip traversal, null bytes and Windows separators.
        $clean = str_replace(['..', "\0"], '', str_replace(chr(92), '/', $path));
        $full  = Path::storage('public/' . ltrim($clean, '/'));

        // Belt and braces: the resolved file must sit inside storage/public.
        $root = realpath(Path::storage('public'));
        $real = realpath($full);

        if ($root === false || $real === false || !is_file($real)
            || !str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
            $this->notFound('That file could not be found.');
        }

        $full = $real;

        $allowed = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
                    'gif' => 'image/gif', 'svg' => 'image/svg+xml', 'webp' => 'image/webp'];

        $extension = strtolower(pathinfo($full, PATHINFO_EXTENSION));

        if (!isset($allowed[$extension])) {
            $this->notFound('That file type cannot be served.');
        }

        header('Cache-Control: public, max-age=86400');
        header('X-Content-Type-Options: nosniff');
        // An SVG opened directly must never run script, even if one slipped past the upload filter.
        header("Content-Security-Policy: default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'; sandbox");

        Response::stream($full, basename($full), $allowed[$extension], true);
    }
}
