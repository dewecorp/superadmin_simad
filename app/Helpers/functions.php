<?php

declare(strict_types=1);

use App\Core\Csrf;
use App\Core\Flash;
use App\Core\Settings;
use App\Core\Url;

if (!function_exists('e')) {
    function e(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('url')) {
    function url(string $path = ''): string
    {
        return Url::to($path);
    }
}

if (!function_exists('asset')) {
    /**
     * URL aset statis dengan penanda versi otomatis.
     *
     * Browser sering menyimpan app.js lama walau kode sudah berubah; stempel
     * waktu file memastikan perubahan JS/CSS langsung dipakai tanpa hard reload.
     */
    function asset(string $path): string
    {
        $relative = ltrim($path, '/');
        $url = SBM_ASSET_BASE . '/' . $relative;
        $file = SBM_ROOT . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'assets'
            . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
        if (is_file($file)) {
            $version = filemtime($file);
            if (is_int($version) && $version > 0) {
                $url .= '?v=' . $version;
            }
        }
        return $url;
    }
}

if (!function_exists('redirect')) {
    function redirect(string $path, int $status = 302): never
    {
        header('Location: ' . Url::to($path), true, $status);
        exit;
    }
}

if (!function_exists('back')) {
    function back(string $fallback = '/'): never
    {
        $ref = $_SERVER['HTTP_REFERER'] ?? '';
        $host = $_SERVER['HTTP_HOST'] ?? '';
        if ($ref !== '' && $host !== '' && str_contains($ref, $host)) {
            header('Location: ' . $ref);
            exit;
        }
        redirect($fallback);
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        return Csrf::token();
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return '<input type="hidden" name="_token" value="' . e(Csrf::token()) . '">';
    }
}

if (!function_exists('method_field')) {
    function method_field(string $method): string
    {
        return '<input type="hidden" name="_method" value="' . e(strtoupper($method)) . '">';
    }
}

if (!function_exists('flash')) {
    function flash(string $type, string $title, string $message = '', array $extra = []): void
    {
        Flash::set($type, $title, $message, $extra);
    }
}

if (!function_exists('old')) {
    function old(string $key, mixed $default = ''): mixed
    {
        return $_SESSION['_old'][$key] ?? $default;
    }
}

if (!function_exists('setting')) {
    function setting(string $key, mixed $default = null): mixed
    {
        return Settings::get($key, $default);
    }
}

if (!function_exists('money')) {
    function money(float|int|string|null $amount): string
    {
        return 'Rp ' . number_format((float) ($amount ?? 0), 0, ',', '.');
    }
}

if (!function_exists('date_id')) {
    function date_id(?string $date, string $format = 'd M Y'): string
    {
        if (!$date || str_starts_with($date, '0000-00-00')) {
            return '—';
        }
        $ts = strtotime($date);
        if ($ts === false) {
            return '—';
        }
        $english = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun', 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        $indonesian = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        return str_replace($english, $indonesian, date($format, $ts));
    }
}

if (!function_exists('datetime_id')) {
    function datetime_id(?string $date): string
    {
        return $date ? date('d/m/Y H:i', strtotime($date)) : '—';
    }
}

if (!function_exists('ago')) {
    function ago(?string $date): string
    {
        if (!$date) {
            return '—';
        }
        $diff = time() - strtotime($date);
        if ($diff < 60) return 'baru saja';
        if ($diff < 3600) return floor($diff / 60) . ' menit lalu';
        if ($diff < 86400) return floor($diff / 3600) . ' jam lalu';
        if ($diff < 2592000) return floor($diff / 86400) . ' hari lalu';
        return date_id($date);
    }
}

if (!function_exists('initials')) {
    function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $out = '';
        foreach (array_slice($parts, 0, 2) as $part) {
            $out .= mb_strtoupper(mb_substr($part, 0, 1));
        }
        return $out !== '' ? $out : '?';
    }
}

if (!function_exists('status_class')) {
    function status_class(string $status): string
    {
        return match ($status) {
            'active', 'paid', 'verified', 'done', 'published', 'installed', 'ok', 'converted', 'approved', 'clean', 'resolved' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
            'pending', 'draft', 'new', 'submitted', 'unpaid', 'waiting_verification', 'evaluating', 'in_progress', 'development', 'testing', 'renewal_due', 'waiting_customer', 'waiting_development', 'roadmap', 'downloading', 'pending_verification', 'unassigned', 'medium', 'open' => 'bg-amber-50 text-amber-700 ring-amber-600/20',
            'grace', 'high', 'critical', 'urgent', 'failed', 'rejected', 'expired' => 'bg-rose-50 text-rose-700 ring-rose-600/20',
            'suspended', 'cancelled', 'stopped', 'inactive', 'closed', 'archived', 'rolled_back', 'false_positive' => 'bg-slate-100 text-slate-600 ring-slate-500/20',
            default => 'bg-sky-50 text-sky-700 ring-sky-600/20',
        };
    }
}

if (!function_exists('status_label')) {
    function status_label(string $status): string
    {
        $map = [
            'active' => 'Aktif', 'inactive' => 'Tidak Aktif', 'pending' => 'Belum Aktif', 'unassigned' => 'Belum Ditetapkan',
            'renewal_due' => 'Perlu Perpanjangan', 'grace' => 'Masa Tenggang',
            'expired' => 'Kedaluwarsa', 'suspended' => 'Ditangguhkan', 'cancelled' => 'Dibatalkan',
            'draft' => 'Draf', 'unpaid' => 'Belum Dibayar', 'waiting_verification' => 'Menunggu Verifikasi',
            'paid' => 'Lunas', 'rejected' => 'Ditolak', 'verified' => 'Terverifikasi',
            'new' => 'Baru', 'in_progress' => 'Diproses', 'waiting_customer' => 'Menunggu Pelanggan',
            'waiting_development' => 'Menunggu Pengembangan', 'done' => 'Selesai', 'closed' => 'Ditutup',
            'submitted' => 'Diajukan', 'evaluating' => 'Dalam Evaluasi', 'approved' => 'Disetujui',
            'roadmap' => 'Masuk Roadmap', 'development' => 'Dalam Pengembangan', 'testing' => 'Dalam Pengujian',
            'published' => 'Dipublikasikan', 'archived' => 'Diarsipkan', 'stopped' => 'Dihentikan',
            'installed' => 'Terpasang', 'failed' => 'Gagal', 'downloading' => 'Mengunduh',
            'rolled_back' => 'Dikembalikan', 'pending_installation' => 'Menunggu Instalasi',
            'waiting' => 'Menunggu', 'converted' => 'Terkonversi', 'rewarded' => 'Diberi Insentif',
            'ok' => 'Baik', 'unknown' => 'Tidak Diketahui',
            'critical' => 'Kritis', 'high' => 'Tinggi', 'medium' => 'Sedang', 'low' => 'Rendah',
            'clean' => 'Bersih', 'info' => 'Info', 'open' => 'Terbuka', 'acknowledged' => 'Diketahui',
            'resolved' => 'Selesai', 'false_positive' => 'False positive',
        ];
        return $map[$status] ?? ucwords(str_replace('_', ' ', $status));
    }
}

if (!function_exists('badge')) {
    function badge(string $status, ?string $label = null): string
    {
        return '<span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-medium ring-1 ring-inset ' . status_class($status) . '">'
            . e($label ?? status_label($status)) . '</span>';
    }
}

if (!function_exists('mask_secret')) {
    function mask_secret(?string $value): string
    {
        if (!$value) return '—';
        return str_repeat('•', 8) . substr($value, -4);
    }
}

if (!function_exists('array_get')) {
    function array_get(array $array, string $key, mixed $default = null): mixed
    {
        return $array[$key] ?? $default;
    }
}

if (!function_exists('component')) {
    function component(string $view, array $data = []): string
    {
        return App\Core\View::component($view, $data);
    }
}

if (!function_exists('selected')) {
    function selected(mixed $value, mixed $expected): string
    {
        return (string) $value === (string) $expected ? 'selected' : '';
    }
}

if (!function_exists('checked')) {
    function checked(mixed $value): string
    {
        return in_array((string) $value, ['1', 'on', 'true'], true) ? 'checked' : '';
    }
}

if (!function_exists('error_for')) {
    function error_for(string $field): string
    {
        return e($_SESSION['_errors'][$field] ?? '');
    }
}

if (!function_exists('status_options')) {
    function status_options(array $statuses, ?string $current = null): string
    {
        $html = '';
        foreach ($statuses as $status => $label) {
            $html .= '<option value="' . e($status) . '" ' . selected($current, $status) . '>' . e($label) . '</option>';
        }
        return $html;
    }
}

if (!function_exists('query_string')) {
    function query_string(array $overrides = []): string
    {
        $query = array_merge($_GET, $overrides);
        foreach ($query as $k => $v) {
            if ($v === null || $v === '') unset($query[$k]);
        }
        return $query ? '?' . http_build_query($query) : '';
    }
}

if (!function_exists('row_number')) {
    /**
     * Nomor urut baris tabel yang mengikuti halaman (offset pagination).
     */
    function row_number(array $meta = [], int $index = 0): int
    {
        return max(0, (int) ($meta['offset'] ?? 0)) + $index + 1;
    }
}
