<?php

declare(strict_types=1);

namespace App\Core;

abstract class Controller
{
    protected Request $request;

    public function __construct()
    {
        $this->request = new Request();
    }

    protected function view(string $view, array $data = [], ?string $layout = 'layouts/app'): void
    {
        View::render($view, $data, $layout);
    }

    protected function json(array $data, int $status = 200): never
    {
        Response::json($data, $status);
    }

    protected function authorize(string $permission): void
    {
        if (!Auth::check()) {
            redirect('/login');
        }
        if (!Auth::can($permission)) {
            throw new HttpException(403, 'Anda tidak memiliki izin untuk melakukan tindakan ini.');
        }
    }

    protected function abort(int $status, string $message = ''): never
    {
        throw new HttpException($status, $message);
    }

    protected function admin(): array
    {
        $admin = Auth::user();
        if (!$admin) {
            redirect('/login');
        }
        return $admin;
    }

    /**
     * Validate and return clean data. On failure: flash first error, keep old input, redirect back.
     */
    protected function validateOrBack(array $rules, ?string $backTo = null): array
    {
        $validator = Validator::make($this->request->all())->validate($rules);
        if ($validator->fails()) {
            $_SESSION['_old'] = $this->request->all();
            $_SESSION['_errors'] = $validator->errors();
            flash('error', 'Validasi Gagal', $validator->firstError() ?? 'Periksa kembali data.');
            back($backTo ?? '/');
        }
        unset($_SESSION['_old'], $_SESSION['_errors']);
        return $validator->clean();
    }

    protected function paginate(int $total, int $page, int $perPage = 15): array
    {
        $page = max(1, $page);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min($page, $lastPage);
        return [
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'last_page' => $lastPage,
            'offset' => ($page - 1) * $perPage,
        ];
    }

    protected function audit(string $action, ?string $entityType = null, ?string $entityId = null, ?string $description = null, array $metadata = []): void
    {
        Audit::log($action, $entityType, $entityId, $description, $metadata);
    }
}
