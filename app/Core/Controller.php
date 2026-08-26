<?php
declare(strict_types=1);

namespace App\Core;

use App\Services\AuditService;

abstract class Controller
{
    protected Request $request;

    public function __construct(Request $request)
    {
        $this->request = $request;
    }

    // ------------------------------------------------------------ rendering

    protected function view(string $template, array $data = [], string $layout = 'app'): void
    {
        View::resetSections();

        $data['flashes'] = Session::takeFlashes();
        $data['errors']  = Session::errors();
        $data['old']     = Session::oldInput();
        Session::clearInput();

        Response::html(View::render($template, $data, $layout));
    }

    protected function json(array $payload, int $status = 200): void
    {
        Response::json($payload, $status);
    }

    protected function ok(string $message = 'Done', array $extra = []): void
    {
        Response::ok($message, $extra);
    }

    protected function fail(string $message, int $status = 422, array $extra = []): void
    {
        Response::fail($message, $status, $extra);
    }

    protected function redirect(string $path, ?string $success = null, ?string $error = null): void
    {
        if ($success !== null) {
            Session::flashSuccess($success);
        }
        if ($error !== null) {
            Session::flashError($error);
        }

        Response::redirect($path);
    }

    protected function back(?string $success = null, ?string $error = null, string $fallback = '/'): void
    {
        if ($success !== null) {
            Session::flashSuccess($success);
        }
        if ($error !== null) {
            Session::flashError($error);
        }

        Response::back($fallback);
    }

    // ----------------------------------------------------------- validation

    /**
     * Validate the request. On failure: JSON errors for AJAX, or flash + redirect
     * back with the submitted values preserved.
     */
    protected function validate(array $rules, array $labels = [], ?array $data = null): array
    {
        $input     = $data ?? $this->request->all();
        $validator = Validator::make($input, $rules, $labels);

        if ($validator->fails()) {
            if ($this->request->isAjax()) {
                $this->fail($validator->firstError() ?? 'Please check the form and try again.', 422, [
                    'errors' => $validator->flatErrors(),
                ]);
                exit;
            }

            Session::flashInput($input, $validator->flatErrors());
            Session::flashError($validator->firstError() ?? 'Please correct the highlighted fields.');
            Response::back();
            exit;
        }

        // Return only the validated keys, so mass-assignment is impossible.
        $clean = [];
        foreach (array_keys($rules) as $field) {
            if (array_key_exists($field, $input)) {
                $clean[$field] = is_string($input[$field]) ? trim($input[$field]) : $input[$field];
            }
        }

        return $clean;
    }

    // ---------------------------------------------------------------- audit

    protected function audit(
        string $action,
        string $module,
        string $description,
        ?string $recordType = null,
        ?int $recordId = null,
        ?array $before = null,
        ?array $after = null
    ): void {
        AuditService::log($action, $module, $description, $recordType, $recordId, $before, $after);
    }

    // --------------------------------------------------------------- guards

    protected function authorize(string ...$permissions): void
    {
        Auth::authorize(...$permissions);
    }

    /** Abort with 404 when a record is missing or the user may not see it. */
    protected function notFound(string $message = 'The page you are looking for could not be found.'): never
    {
        throw new NotFoundException($message);
    }

    protected function forbidden(string $message = 'You do not have permission to view this page.'): never
    {
        throw new AuthorizationException($message);
    }

    /** Simple pagination metadata for listing screens. */
    protected function paginate(int $total, int $perPage, int $page): array
    {
        $pages = max(1, (int) ceil($total / max(1, $perPage)));
        $page  = min(max(1, $page), $pages);

        return [
            'total'    => $total,
            'per_page' => $perPage,
            'page'     => $page,
            'pages'    => $pages,
            'offset'   => ($page - 1) * $perPage,
            'from'     => $total === 0 ? 0 : (($page - 1) * $perPage) + 1,
            'to'       => min($total, $page * $perPage),
        ];
    }
}

final class NotFoundException extends \RuntimeException
{
}
