<?php
declare(strict_types=1);

namespace App\Support;

use App\Core\Database;
use App\Core\Dates;
use App\Core\Env;
use App\Core\Path;
use App\Core\Str;

/**
 * Secure file handling for supporting documents and branding images.
 *
 * Defences applied to every upload:
 *   • the extension must be on the allow-list;
 *   • the real MIME type is read with finfo, not taken from the browser;
 *   • extension and detected type must agree;
 *   • images are re-checked with getimagesize();
 *   • size limits are enforced server-side;
 *   • the stored filename is generated, never derived from user input;
 *   • documents are written outside the web root and streamed back through a
 *     controller that checks permissions first.
 */
final class Uploads
{
    private const MIME_MAP = [
        'pdf'  => ['application/pdf'],
        'doc'  => ['application/msword', 'application/vnd.ms-office', 'application/octet-stream'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        'xls'  => ['application/vnd.ms-excel', 'application/vnd.ms-office', 'application/octet-stream'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png'  => ['image/png'],
        'gif'  => ['image/gif'],
        'svg'  => ['image/svg+xml', 'text/plain', 'text/xml', 'application/xml'],
        'webp' => ['image/webp'],
    ];

    /**
     * Store a supporting document for an appointment.
     *
     * @return array{ok:bool,message:string,attachment_id?:int}
     */
    public static function storeAttachment(
        array $file,
        ?int $appointmentId,
        ?int $visitorId,
        ?int $userId,
        bool $fromVisitor = false
    ): array {
        $allowed = self::allowedExtensions();
        $check   = self::validate($file, $allowed, self::maxBytes());

        if (!$check['ok']) {
            return $check;
        }

        $extension  = $check['extension'];
        $storedName = Dates::now()->format('Ymd') . '-' . Str::randomToken(12) . '.' . $extension;
        $subFolder  = 'uploads/' . Dates::now()->format('Y/m');
        $directory  = Path::ensure(Path::storage($subFolder));
        $target     = $directory . '/' . $storedName;

        if (!@move_uploaded_file($file['tmp_name'], $target)) {
            // Fall back to copy for CLI-driven imports and demo seeding.
            if (!@copy($file['tmp_name'], $target)) {
                return ['ok' => false, 'message' => 'The file could not be saved. Please try again.'];
            }
        }

        @chmod($target, 0644);

        $id = Database::insert('attachments', [
            'appointment_id'      => $appointmentId,
            'visitor_id'          => $visitorId,
            'original_name'       => Str::limit(self::cleanName((string) $file['name']), 240, ''),
            'stored_name'         => $storedName,
            'relative_path'       => $subFolder . '/' . $storedName,
            'mime_type'           => $check['mime'],
            'size_bytes'          => (int) $file['size'],
            'uploaded_by'         => $userId,
            'uploaded_by_visitor' => $fromVisitor ? 1 : 0,
            'created_at'          => Dates::utcStamp(),
        ]);

        return ['ok' => true, 'message' => 'Document attached.', 'attachment_id' => $id];
    }

    /**
     * Store a branding image (logo) in the publicly served folder.
     *
     * @return array{ok:bool,message:string,path?:string}
     */
    public static function storeBranding(
        array $file,
        string $basename,
        ?array $allowedExtensions = null,
        ?int $maxBytes = null
    ): array {
        $check = self::validate(
            $file,
            $allowedExtensions ?? ['png', 'jpg', 'jpeg', 'svg', 'webp'],
            $maxBytes ?? 2 * 1024 * 1024
        );

        if (!$check['ok']) {
            return $check;
        }

        $extension = $check['extension'];

        if ($extension === 'svg') {
            $contents = (string) file_get_contents($file['tmp_name']);
            if (!self::svgIsSafe($contents)) {
                return [
                    'ok'      => false,
                    'message' => 'That SVG contains scripts or external references and was rejected. '
                        . 'Please upload a plain SVG or a PNG instead.',
                ];
            }
        }

        $directory = Path::ensure(Path::storage('public/branding'));

        // Remove any previous file for this slot so old logos do not accumulate.
        foreach (glob($directory . '/' . $basename . '.*') ?: [] as $existing) {
            @unlink($existing);
        }

        $storedName = $basename . '.' . $extension;

        if (!@move_uploaded_file($file['tmp_name'], $directory . '/' . $storedName)
            && !@copy($file['tmp_name'], $directory . '/' . $storedName)) {
            return ['ok' => false, 'message' => 'The image could not be saved.'];
        }

        @chmod($directory . '/' . $storedName, 0644);

        return ['ok' => true, 'message' => 'Image uploaded.', 'path' => 'branding/' . $storedName];
    }

    /**
     * @param string[] $allowedExtensions
     * @return array{ok:bool,message:string,extension?:string,mime?:string}
     */
    public static function validate(array $file, array $allowedExtensions, int $maxBytes): array
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

        if ($error !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'message' => self::errorMessage($error, $maxBytes)];
        }

        if (!is_file($file['tmp_name'])) {
            return ['ok' => false, 'message' => 'The upload did not arrive completely. Please try again.'];
        }

        $size = (int) ($file['size'] ?? 0);

        if ($size <= 0) {
            return ['ok' => false, 'message' => 'That file appears to be empty.'];
        }

        if ($size > $maxBytes) {
            return [
                'ok'      => false,
                'message' => 'That file is ' . Str::bytes($size) . '. The limit is ' . Str::bytes($maxBytes) . '.',
            ];
        }

        $extension = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));

        if ($extension === '' || !in_array($extension, $allowedExtensions, true)) {
            return [
                'ok'      => false,
                'message' => 'Only these file types are accepted: ' . strtoupper(implode(', ', $allowedExtensions)) . '.',
            ];
        }

        $mime = self::detectMime($file['tmp_name']);
        $expected = self::MIME_MAP[$extension] ?? [];

        if ($expected !== [] && !in_array($mime, $expected, true)) {
            return [
                'ok'      => false,
                'message' => 'The contents of that file do not match its ".' . $extension . '" name, so it was rejected.',
            ];
        }

        // Images get a second, stricter check.
        if (in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
            $info = @getimagesize($file['tmp_name']);
            if ($info === false) {
                return ['ok' => false, 'message' => 'That image could not be read. Please try a different file.'];
            }
        }

        return ['ok' => true, 'message' => 'Accepted.', 'extension' => $extension, 'mime' => $mime];
    }

    public static function detectMime(string $path): string
    {
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $mime = finfo_file($finfo, $path);
                finfo_close($finfo);

                if (is_string($mime) && $mime !== '') {
                    return $mime;
                }
            }
        }

        return 'application/octet-stream';
    }

    /** Reject SVGs carrying script, event handlers or external references. */
    private static function svgIsSafe(string $contents): bool
    {
        $lower = strtolower($contents);

        foreach (['<script', 'javascript:', 'onload=', 'onerror=', 'onclick=', '<foreignobject', '<!entity', 'xlink:href="http'] as $needle) {
            if (str_contains($lower, $needle)) {
                return false;
            }
        }

        return str_contains($lower, '<svg');
    }

    /** @return string[] */
    public static function allowedExtensions(): array
    {
        $configured = (string) Env::get('UPLOAD_ALLOWED', 'pdf,doc,docx,jpg,jpeg,png,xls,xlsx');

        $list = array_values(array_filter(array_map(
            static fn (string $value): string => strtolower(trim($value)),
            explode(',', $configured)
        )));

        return $list === [] ? ['pdf', 'jpg', 'png'] : $list;
    }

    public static function maxBytes(): int
    {
        return max(1, Env::int('UPLOAD_MAX_MB', 8)) * 1024 * 1024;
    }

    public static function absolutePath(string $relativePath): string
    {
        // Defensive: never allow traversal out of the storage directory.
        $clean = str_replace(['..', "\0"], '', str_replace('\\', '/', $relativePath));

        return Path::storage(ltrim($clean, '/'));
    }

    public static function delete(int $attachmentId): bool
    {
        $row = Database::first('SELECT * FROM attachments WHERE id = ?', [$attachmentId]);

        if ($row === null) {
            return false;
        }

        $path = self::absolutePath((string) $row['relative_path']);
        if (is_file($path)) {
            @unlink($path);
        }

        Database::delete('attachments', 'id = :id', ['id' => $attachmentId]);

        return true;
    }

    private static function cleanName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));

        return preg_replace('/[^\w\s.\-()]+/u', '', $name) ?: 'document';
    }

    private static function errorMessage(int $code, int $maxBytes): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE =>
                'That file is larger than the ' . Str::bytes($maxBytes) . ' limit.',
            UPLOAD_ERR_PARTIAL   => 'The upload was interrupted. Please try again.',
            UPLOAD_ERR_NO_FILE   => 'No file was selected.',
            UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE =>
                'The server could not store the file. Please contact IT support.',
            UPLOAD_ERR_EXTENSION => 'That file type is blocked by the server.',
            default              => 'The file could not be uploaded.',
        };
    }
}
