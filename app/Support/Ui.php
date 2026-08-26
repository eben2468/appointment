<?php
declare(strict_types=1);

namespace App\Support;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Dates;
use App\Core\Settings;
use App\Core\Str;
use App\Core\Url;
use App\Services\AppointmentService;
use App\Services\FollowUpService;

/**
 * View components.
 *
 * These are the small pieces of markup that appear on many screens — status
 * indicators, avatars, badges, pagination, empty states. Keeping them here rather
 * than repeating them in each template is what keeps the interface visually
 * consistent, and means a change to (say) how a private appointment is marked
 * happens in exactly one place.
 */
final class Ui
{
    // ---------------------------------------------------------------- basics

    public static function e(mixed $value): string
    {
        return Str::e($value);
    }

    public static function icon(string $name, string $classes = 'icon', ?string $label = null): string
    {
        return Icons::render($name, $classes, $label);
    }

    public static function csrf(): string
    {
        return Csrf::field();
    }

    /**
     * The browser icon, for the <head> of every layout.
     *
     * The University's own mark is used wherever a logo has been uploaded:
     * small PNGs derived from it when they exist, the logo itself if they do
     * not, and the drawn lettermark only when there is no logo at all — which
     * is also what an error page falls back to when the database is unreachable.
     */
    public static function faviconTags(): string
    {
        $tags  = [];
        $ready = Settings::isReady();

        $small = $ready ? Settings::iconUrl('favicon-32.png') : null;
        $large = $ready ? Settings::iconUrl('favicon-64.png') : null;
        $apple = $ready ? Settings::iconUrl('apple-touch-icon.png') : null;
        $logo  = $ready ? Settings::logoUrl() : null;

        if ($small !== null) {
            $tags[] = '<link rel="icon" type="image/png" sizes="32x32" href="' . Str::e($small) . '">';
        }

        if ($large !== null) {
            $tags[] = '<link rel="icon" type="image/png" sizes="64x64" href="' . Str::e($large) . '">';
        }

        // No derived icons yet: the logo itself is the right mark, even if it
        // is a heavier file than a favicon would normally be.
        if ($small === null && $large === null && $logo !== null) {
            $tags[] = '<link rel="icon" href="' . Str::e($logo) . '">';
        }

        if ($apple !== null) {
            $tags[] = '<link rel="apple-touch-icon" href="' . Str::e($apple) . '">';
        }

        // The drawn lettermark is the icon only while no logo has been
        // uploaded. It is never offered alongside the University's own mark:
        // Chromium prefers an SVG icon over any PNG whatever the rel says, so
        // declaring both is what leaves the placeholder in the tab.
        if ($tags === []) {
            $tags[] = '<link rel="icon" href="' . Str::e(Url::asset('img/favicon.svg')) . '" type="image/svg+xml">';
        }

        return implode("\n    ", $tags);
    }

    // --------------------------------------------------------------- status

    /** The dot-and-word status indicator. */
    public static function status(string $slug, ?string $label = null): string
    {
        $label ??= AppointmentService::statusLabel($slug);

        return sprintf(
            '<span class="status status--%s">%s</span>',
            Str::e($slug),
            Str::e($label)
        );
    }

    public static function badge(string $text, string $variant = '', string $iconName = ''): string
    {
        return sprintf(
            '<span class="badge%s">%s%s</span>',
            $variant !== '' ? ' badge--' . Str::e($variant) : '',
            $iconName !== '' ? self::icon($iconName) : '',
            Str::e($text)
        );
    }

    public static function priorityBadge(string $priority): string
    {
        if ($priority === 'normal' || $priority === '') {
            return '';
        }

        return sprintf(
            '<span class="badge badge--priority-%s">%s</span>',
            Str::e($priority),
            Str::e(ucfirst($priority))
        );
    }

    /** The confidential marker. Rendered wherever a private appointment appears. */
    public static function privateBadge(bool $withText = true): string
    {
        return '<span class="badge badge--private" title="Confidential appointment — details are restricted">'
            . self::icon('lock')
            . ($withText ? 'Private' : '')
            . '</span>';
    }

    public static function modeBadge(string $mode): string
    {
        return match ($mode) {
            'virtual'   => self::badge('Online', 'teal', 'video'),
            'telephone' => self::badge('Telephone', 'warn', 'phone'),
            default     => self::badge('In person', 'navy', 'building'),
        };
    }

    public static function followUpStatus(array $followUp): string
    {
        $display = FollowUpService::displayStatus($followUp);

        $label = match ($display) {
            'overdue'     => 'Overdue',
            'in_progress' => 'In progress',
            'completed'   => 'Completed',
            'cancelled'   => 'Cancelled',
            default       => 'Pending',
        };

        return self::status($display, $label);
    }

    // --------------------------------------------------------------- people

    public static function avatar(?string $name, string $size = '', string $variant = ''): string
    {
        $classes = 'avatar'
            . ($size !== '' ? ' avatar--' . $size : '')
            . ($variant !== '' ? ' avatar--' . $variant : '');

        return sprintf(
            '<span class="%s" aria-hidden="true">%s</span>',
            $classes,
            Str::e(Str::initials($name))
        );
    }

    /** Avatar + name + secondary line, the standard person cell. */
    public static function person(?string $name, ?string $meta = null, string $size = 'sm', bool $vip = false): string
    {
        $html = '<span class="person">' . self::avatar($name, $size, $vip ? 'gold' : '')
            . '<span class="person__text">'
            . '<span class="person__name">' . Str::e($name ?: '—')
            . ($vip ? ' ' . self::icon('star', 'icon', 'Priority visitor') : '')
            . '</span>';

        if ($meta !== null && $meta !== '') {
            $html .= '<span class="person__meta">' . Str::e($meta) . '</span>';
        }

        return $html . '</span></span>';
    }

    // -------------------------------------------------------------- content

    /** Category name preceded by its colour swatch. */
    public static function category(?string $name, ?string $colour = null): string
    {
        if ($name === null || $name === '') {
            return '<span class="muted">—</span>';
        }

        return sprintf(
            '<span class="row row--nowrap gap-1"><span class="swatch" style="background:%s"></span>%s</span>',
            Str::e($colour ?: '#667085'),
            Str::e($name)
        );
    }

    public static function reference(string $reference, bool $copyable = true): string
    {
        $html = '<span class="reference">' . Str::e($reference) . '</span>';

        if ($copyable) {
            $html .= ' <button type="button" class="copy-btn" data-copy="' . Str::e($reference)
                . '" data-copy-label="Reference" title="Copy the reference">'
                . self::icon('copy') . '<span class="sr-only">Copy reference</span></button>';
        }

        return $html;
    }

    /** Date and time on two lines, the standard "when" cell. */
    public static function whenCell(?string $date, ?string $start, ?string $end = null): string
    {
        if ($date === null) {
            return '<span class="muted">—</span>';
        }

        return '<span class="cell-primary">' . Str::e(Dates::shortDate($date)) . '</span>'
            . '<span class="cell-sub">' . Str::e(Dates::humanRange($start, $end)) . '</span>';
    }

    public static function empty(string $title, string $text = '', string $iconName = 'inbox', string $actionHtml = '', bool $tight = false): string
    {
        return '<div class="empty' . ($tight ? ' empty--tight' : '') . '">'
            . '<div class="empty__icon">' . self::icon($iconName, 'icon icon-lg') . '</div>'
            . '<div class="empty__title">' . Str::e($title) . '</div>'
            . ($text !== '' ? '<p class="empty__text">' . Str::e($text) . '</p>' : '')
            . $actionHtml
            . '</div>';
    }

    public static function notice(string $message, string $variant = 'info', ?string $title = null, bool $rawMessage = false): string
    {
        $iconName = match ($variant) {
            'ok'     => 'check-circle',
            'warn'   => 'alert-triangle',
            'danger' => 'alert-circle',
            'gold'   => 'star',
            default  => 'info',
        };

        return '<div class="notice notice--' . Str::e($variant) . '">'
            . self::icon($iconName)
            . '<div>'
            . ($title !== null ? '<div class="notice__title">' . Str::e($title) . '</div>' : '')
            . '<p>' . ($rawMessage ? $message : Str::e($message)) . '</p>'
            . '</div></div>';
    }

    // ----------------------------------------------------------- navigation

    /**
     * Pagination control.
     *
     * @param array $meta output of Controller::paginate()
     */
    public static function pagination(array $meta, array $query = []): string
    {
        if ($meta['total'] === 0) {
            return '';
        }

        // Build links relative to the current path, preserving filters.
        $path  = strtok(Url::current(), '?') ?: '/';
        $build = static function (int $page) use ($path, $query): string {
            $query['page'] = $page;

            return Str::e($path . '?' . http_build_query($query));
        };

        $html = '<nav class="pagination" aria-label="Pagination">'
            . '<div class="pagination__info">Showing <strong>' . $meta['from'] . '</strong>–<strong>'
            . $meta['to'] . '</strong> of <strong>' . number_format($meta['total']) . '</strong></div>';

        if ($meta['pages'] > 1) {
            $html .= '<div class="pagination__pages">';

            $html .= $meta['page'] > 1
                ? '<a class="page-link" href="' . $build($meta['page'] - 1) . '" rel="prev" aria-label="Previous page">'
                  . self::icon('chevron-left') . '</a>'
                : '<span class="page-link is-disabled">' . self::icon('chevron-left') . '</span>';

            $window = 2;
            $shown  = [];

            for ($page = 1; $page <= $meta['pages']; $page++) {
                if ($page === 1
                    || $page === $meta['pages']
                    || abs($page - $meta['page']) <= $window) {
                    $shown[] = $page;
                }
            }

            $previous = 0;
            foreach ($shown as $page) {
                if ($previous > 0 && $page - $previous > 1) {
                    $html .= '<span class="page-ellipsis">…</span>';
                }

                $html .= $page === $meta['page']
                    ? '<span class="page-link is-active" aria-current="page">' . $page . '</span>'
                    : '<a class="page-link" href="' . $build($page) . '">' . $page . '</a>';

                $previous = $page;
            }

            $html .= $meta['page'] < $meta['pages']
                ? '<a class="page-link" href="' . $build($meta['page'] + 1) . '" rel="next" aria-label="Next page">'
                  . self::icon('chevron-right') . '</a>'
                : '<span class="page-link is-disabled">' . self::icon('chevron-right') . '</span>';

            $html .= '</div>';
        }

        return $html . '</nav>';
    }

    /** @param array<int, array{label:string,href?:string}> $items */
    public static function breadcrumbs(array $items): string
    {
        if ($items === []) {
            return '';
        }

        $html  = '<nav class="breadcrumbs" aria-label="Breadcrumb">';
        $last  = count($items) - 1;

        foreach ($items as $index => $item) {
            if ($index > 0) {
                $html .= self::icon('chevron-right');
            }

            if ($index === $last || empty($item['href'])) {
                $html .= '<span aria-current="page">' . Str::e($item['label']) . '</span>';
            } else {
                $html .= '<a href="' . Str::e(Url::to($item['href'])) . '">' . Str::e($item['label']) . '</a>';
            }
        }

        return $html . '</nav>';
    }

    /** @param array<int, array{label:string,href:string,count?:int,active?:bool}> $tabs */
    public static function tabs(array $tabs): string
    {
        $html = '<div class="tabs" role="tablist">';

        foreach ($tabs as $tab) {
            $active = !empty($tab['active']);

            $html .= '<a class="tab' . ($active ? ' is-active' : '') . '" href="' . Str::e(Url::to($tab['href'])) . '"'
                . ($active ? ' aria-current="page"' : '') . '>'
                . (isset($tab['icon']) ? self::icon($tab['icon']) : '')
                . Str::e($tab['label'])
                . (isset($tab['count']) && $tab['count'] > 0
                    ? '<span class="tab__count">' . (int) $tab['count'] . '</span>'
                    : '')
                . '</a>';
        }

        return $html . '</div>';
    }

    // --------------------------------------------------------------- action

    /**
     * A workflow action button wired to the JS runtime.
     *
     * @param string $action   approve|decline|cancel|complete|no-show|check-in|…
     * @param string $endpoint API path
     */
    public static function actionButton(
        string $action,
        string $endpoint,
        string $label,
        string $iconName,
        string $variant = 'secondary',
        string $after = 'reload',
        bool $small = false,
        array $extra = []
    ): string {
        $attributes = [
            'type'          => 'button',
            'class'         => 'btn btn--' . $variant . ($small ? ' btn--sm' : ''),
            'data-action'   => $action,
            'data-endpoint' => $endpoint,
            'data-after'    => $after,
        ];

        foreach ($extra as $key => $value) {
            $attributes[$key] = $value;
        }

        $html = '<button';
        foreach ($attributes as $key => $value) {
            $html .= ' ' . $key . '="' . Str::e($value) . '"';
        }

        return $html . '>' . self::icon($iconName) . Str::e($label) . '</button>';
    }

    public static function iconAction(
        string $action,
        string $endpoint,
        string $label,
        string $iconName,
        string $after = 'reload'
    ): string {
        return '<button type="button" class="icon-btn" title="' . Str::e($label) . '" aria-label="' . Str::e($label) . '"'
            . ' data-action="' . Str::e($action) . '" data-endpoint="' . Str::e($endpoint) . '"'
            . ' data-after="' . Str::e($after) . '">' . self::icon($iconName) . '</button>';
    }

    // ------------------------------------------------------------ form bits

    public static function field(
        string $name,
        string $label,
        string $type = 'text',
        array $options = []
    ): string {
        $value    = (string) ($options['value'] ?? '');
        $required = !empty($options['required']);
        $errors   = $options['errors'] ?? [];
        $error    = $errors[$name] ?? null;
        $id       = $options['id'] ?? ('f-' . preg_replace('/[^a-z0-9]+/i', '-', $name));

        $attributes = '';
        foreach (($options['attributes'] ?? []) as $key => $attributeValue) {
            $attributes .= ' ' . $key . '="' . Str::e($attributeValue) . '"';
        }

        $html = '<div class="field' . ($error !== null ? ' is-invalid' : '') . '">'
            . '<label class="field__label" for="' . Str::e($id) . '">' . Str::e($label)
            . ($required ? ' <span class="req" aria-hidden="true">*</span>' : '')
            . (!empty($options['optional']) ? '<span class="optional">optional</span>' : '')
            . '</label>';

        if (!empty($options['hint'])) {
            $html .= '<p class="field__hint" id="' . Str::e($id) . '-hint">' . Str::e($options['hint']) . '</p>';
        }

        if ($type === 'textarea') {
            $html .= '<textarea class="textarea" id="' . Str::e($id) . '" name="' . Str::e($name) . '"'
                . ' rows="' . (int) ($options['rows'] ?? 4) . '"'
                . ($required ? ' required' : '')
                . (!empty($options['hint']) ? ' aria-describedby="' . Str::e($id) . '-hint"' : '')
                . (!empty($options['placeholder']) ? ' placeholder="' . Str::e($options['placeholder']) . '"' : '')
                . (!empty($options['maxlength']) ? ' maxlength="' . (int) $options['maxlength'] . '" data-counter' : '')
                . $attributes . '>' . Str::e($value) . '</textarea>';
        } elseif ($type === 'select') {
            $html .= '<select class="select" id="' . Str::e($id) . '" name="' . Str::e($name) . '"'
                . ($required ? ' required' : '') . $attributes . '>';

            foreach (($options['options'] ?? []) as $optionValue => $optionLabel) {
                $html .= '<option value="' . Str::e($optionValue) . '"'
                    . ((string) $optionValue === $value ? ' selected' : '') . '>'
                    . Str::e($optionLabel) . '</option>';
            }

            $html .= '</select>';
        } else {
            $html .= '<input class="input" type="' . Str::e($type) . '" id="' . Str::e($id) . '"'
                . ' name="' . Str::e($name) . '" value="' . Str::e($value) . '"'
                . ($required ? ' required' : '')
                . (!empty($options['hint']) ? ' aria-describedby="' . Str::e($id) . '-hint"' : '')
                . (!empty($options['placeholder']) ? ' placeholder="' . Str::e($options['placeholder']) . '"' : '')
                . (!empty($options['maxlength']) ? ' maxlength="' . (int) $options['maxlength'] . '"' : '')
                . (isset($options['min']) ? ' min="' . Str::e($options['min']) . '"' : '')
                . (isset($options['max']) ? ' max="' . Str::e($options['max']) . '"' : '')
                . (isset($options['step']) ? ' step="' . Str::e($options['step']) . '"' : '')
                . (!empty($options['autocomplete']) ? ' autocomplete="' . Str::e($options['autocomplete']) . '"' : '')
                . $attributes . '>';
        }

        if ($error !== null) {
            $html .= '<div class="field__error">' . self::icon('alert-circle') . '<span>' . Str::e($error) . '</span></div>';
        }

        return $html . '</div>';
    }

    /** @param array<string,string> $options value => label */
    public static function selectOptions(array $options, mixed $selected, ?string $placeholder = null): string
    {
        $html = '';

        if ($placeholder !== null) {
            $html .= '<option value="">' . Str::e($placeholder) . '</option>';
        }

        foreach ($options as $value => $label) {
            $html .= '<option value="' . Str::e($value) . '"'
                . ((string) $value === (string) $selected ? ' selected' : '') . '>'
                . Str::e($label) . '</option>';
        }

        return $html;
    }

    public static function switchField(string $name, string $label, bool $checked, ?string $hint = null): string
    {
        $id = 'sw-' . preg_replace('/[^a-z0-9]+/i', '-', $name);

        return '<div class="field">'
            . '<input type="hidden" name="' . Str::e($name) . '" value="0">'
            . '<label class="switch" for="' . Str::e($id) . '">'
            . '<input type="checkbox" id="' . Str::e($id) . '" name="' . Str::e($name) . '" value="1"'
            . ($checked ? ' checked' : '') . '>'
            . '<span class="switch__track"></span>'
            . '<span class="switch__label">' . Str::e($label) . '</span>'
            . '</label>'
            . ($hint !== null ? '<p class="field__hint" style="margin-top:.3rem;margin-left:3.1rem">' . Str::e($hint) . '</p>' : '')
            . '</div>';
    }

    // --------------------------------------------------------------- charts

    /** Mount point for a client-drawn chart. */
    public static function chart(string $type, array $data, array $attributes = []): string
    {
        $json = json_encode(array_values($data), JSON_UNESCAPED_UNICODE);

        $html = '<div data-chart="' . Str::e($type) . '" data-chart-data="' . Str::e((string) $json) . '"';

        foreach ($attributes as $key => $value) {
            $html .= ' ' . $key . '="' . Str::e(is_array($value) ? (string) json_encode($value) : (string) $value) . '"';
        }

        return $html . '></div>';
    }

    // ----------------------------------------------------------------- misc

    public static function relativeTime(?string $utcStamp): string
    {
        if ($utcStamp === null) {
            return '<span class="muted">—</span>';
        }

        return '<time datetime="' . Str::e($utcStamp) . '" title="' . Str::e(Dates::humanStamp($utcStamp)) . '">'
            . Str::e(Dates::relative($utcStamp)) . '</time>';
    }

    public static function duration(?int $minutes): string
    {
        return Str::e(Dates::humanDuration($minutes));
    }

    /** Only render the wrapped markup when the user holds the permission. */
    public static function ifCan(string $permission, string $html): string
    {
        return Auth::can($permission) ? $html : '';
    }

    public static function bytes(int $bytes): string
    {
        return Str::e(Str::bytes($bytes));
    }

    /** Human label for an outcome enum value. */
    public static function outcomeLabel(?string $outcome): string
    {
        return match ($outcome) {
            'completed'          => 'Completed',
            'follow_up_required' => 'Follow-up required',
            'referred'           => 'Referred elsewhere',
            'rescheduled'        => 'Rescheduled',
            'resolved'           => 'Matter resolved',
            'other'              => 'Other',
            default              => '—',
        };
    }

    public static function reasonTypeLabel(string $type): string
    {
        return match ($type) {
            'leave'      => 'Leave',
            'travel'     => 'Travel',
            'conference' => 'Conference',
            'personal'   => 'Personal',
            'official'   => 'Official engagement',
            'holiday'    => 'Holiday',
            default      => 'Other',
        };
    }

    public static function sourceLabel(string $source): string
    {
        return match ($source) {
            'public'    => 'Public portal',
            'staff'     => 'Staff request',
            'office'    => 'Created by the office',
            'recurring' => 'Recurring series',
            default     => 'Unknown',
        };
    }
}
