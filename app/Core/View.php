<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Plain-PHP template renderer with layouts, sections and partials.
 * All output is escaped explicitly through e() — there is no auto-echo of raw
 * model data anywhere in the view layer.
 */
final class View
{
    private static array $shared = [];
    private static array $sections = [];
    private static array $sectionStack = [];

    public static function share(string $key, mixed $value): void
    {
        self::$shared[$key] = $value;
    }

    public static function render(string $template, array $data = [], ?string $layout = null): string
    {
        $file = Path::views(str_replace('.', '/', $template) . '.php');

        if (!is_file($file)) {
            throw new \RuntimeException('View not found: ' . $template);
        }

        $content = self::capture($file, $data);

        if ($layout !== null) {
            $layoutFile = Path::views('layouts/' . $layout . '.php');
            if (!is_file($layoutFile)) {
                throw new \RuntimeException('Layout not found: ' . $layout);
            }

            $content = self::capture($layoutFile, array_merge($data, ['__content' => $content]));
        }

        return $content;
    }

    /** Render a partial from inside another view. */
    public static function partial(string $template, array $data = []): string
    {
        $file = Path::views(str_replace('.', '/', $template) . '.php');

        if (!is_file($file)) {
            return '<!-- missing partial: ' . Str::e($template) . ' -->';
        }

        return self::capture($file, $data);
    }

    private static function capture(string $file, array $data): string
    {
        $scope = array_merge(self::$shared, $data);

        ob_start();
        (static function (string $__file, array $__scope): void {
            extract($__scope, EXTR_SKIP);
            require $__file;
        })($file, $scope);

        return (string) ob_get_clean();
    }

    // ------------------------------------------------------------- sections

    public static function start(string $name): void
    {
        self::$sectionStack[] = $name;
        ob_start();
    }

    public static function stop(): void
    {
        $name = array_pop(self::$sectionStack);
        if ($name !== null) {
            self::$sections[$name] = (string) ob_get_clean();
        }
    }

    public static function section(string $name, string $default = ''): string
    {
        return self::$sections[$name] ?? $default;
    }

    public static function hasSection(string $name): bool
    {
        return isset(self::$sections[$name]) && trim(self::$sections[$name]) !== '';
    }

    public static function resetSections(): void
    {
        self::$sections     = [];
        self::$sectionStack = [];
    }
}
