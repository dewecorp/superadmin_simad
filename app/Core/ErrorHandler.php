<?php

declare(strict_types=1);

namespace App\Core;

use Throwable;

final class ErrorHandler
{
    public static function handle(Throwable $e): void
    {
        $status = $e instanceof HttpException ? $e->statusCode : 500;
        $request = new Request();
        $isApi = $request->isApi();
        $logLine = sprintf(
            "[%s] %s %s | %s: %s in %s:%d\n%s\n",
            date('Y-m-d H:i:s'),
            $request->method(),
            $request->path(),
            get_class($e),
            $e->getMessage(),
            $e->getFile(),
            $e->getLine(),
            $e->getTraceAsString()
        );
        @file_put_contents(SBM_STORAGE . '/logs/app.log', $logLine, FILE_APPEND | LOCK_EX);

        if ($isApi) {
            $message = ($status === 404) ? 'Endpoint tidak ditemukan.' : (($status >= 500 && !(bool) config('app.debug')) ? 'Terjadi kesalahan pada server.' : $e->getMessage());
            Response::json(['success' => false, 'message' => $message, 'code' => $status], $status);
        }

        http_response_code($status);
        if (!headers_sent()) {
            header('Content-Type: text/html; charset=utf-8');
        }
        if (Auth::check()) {
            View::render('errors/error', [
                'status' => $status,
                'message' => $e->getMessage(),
                'debug' => (bool) config('app.debug'),
                'exception' => $e,
            ]);
        } else {
            View::render('errors/minimal', [
                'status' => $status,
                'message' => $status === 404 ? 'Halaman tidak ditemukan.' : ($status === 403 ? 'Akses ditolak.' : 'Terjadi kesalahan.'),
                'debug' => (bool) config('app.debug'),
                'exception' => $e,
            ], null);
        }
        exit;
    }
}
