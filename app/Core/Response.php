<?php
declare(strict_types=1);

namespace App\Core;

final class Response
{
    public static function html(string $body, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: text/html; charset=UTF-8');
        echo $body;
    }

    public static function json(array $payload, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        header('X-Content-Type-Options: nosniff');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function ok(string $message = 'Done', array $extra = []): void
    {
        self::json(array_merge(['ok' => true, 'message' => $message], $extra));
    }

    public static function fail(string $message, int $status = 422, array $extra = []): void
    {
        self::json(array_merge(['ok' => false, 'message' => $message], $extra), $status);
    }

    public static function redirect(string $path, int $status = 302): void
    {
        header('Location: ' . (str_starts_with($path, 'http') ? $path : Url::to($path)), true, $status);
    }

    public static function back(string $fallback = '/'): void
    {
        $referer = $_SERVER['HTTP_REFERER'] ?? null;
        $host    = $_SERVER['HTTP_HOST'] ?? '';

        // Only follow a referer that points at this host (open-redirect guard).
        if ($referer !== null && (parse_url($referer, PHP_URL_HOST) === null || parse_url($referer, PHP_URL_HOST) === $host)) {
            header('Location: ' . $referer, true, 302);

            return;
        }

        self::redirect($fallback);
    }

    public static function download(string $filename, string $contents, string $mime = 'application/octet-stream'): void
    {
        $safe = preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) ?? 'download';

        header('Content-Type: ' . $mime);
        header('Content-Disposition: attachment; filename="' . $safe . '"');
        header('Content-Length: ' . strlen($contents));
        header('Cache-Control: private, max-age=0, must-revalidate');
        header('Pragma: public');
        echo $contents;
    }

    public static function stream(string $absolutePath, string $originalName, string $mime, bool $inline = true): void
    {
        $size = filesize($absolutePath) ?: 0;
        $safe = preg_replace('/[^A-Za-z0-9._ -]/', '_', $originalName) ?? 'file';

        header('Content-Type: ' . $mime);
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $safe . '"');
        header('Content-Length: ' . $size);
        header('X-Content-Type-Options: nosniff');
        readfile($absolutePath);
    }

    public static function noContent(): void
    {
        http_response_code(204);
    }
}
