<?php

declare(strict_types=1);

namespace App\Core;

final class Pagination
{
    public static function links(array $meta): string
    {
        if (($meta['last_page'] ?? 1) <= 1) {
            return '';
        }
        $html = '<nav class="flex items-center justify-between gap-3 border-t border-slate-100 px-4 py-3">';
        $html .= '<p class="text-xs text-slate-500">Menampilkan ' . (($meta['offset'] ?? 0) + 1) . '–' . min($meta['total'], ($meta['offset'] ?? 0) + $meta['per_page']) . ' dari ' . number_format((int) $meta['total'], 0, ',', '.') . '</p>';
        $html .= '<div class="flex items-center gap-1">';
        $prevDisabled = $meta['page'] <= 1;
        $nextDisabled = $meta['page'] >= $meta['last_page'];
        $html .= '<a href="' . e(query_string(['page' => $meta['page'] - 1])) . '" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs ' . ($prevDisabled ? 'pointer-events-none opacity-40' : 'hover:bg-slate-50') . '">Sebelumnya</a>';
        $start = max(1, $meta['page'] - 2);
        $end = min($meta['last_page'], $meta['page'] + 2);
        for ($i = $start; $i <= $end; $i++) {
            $active = $i === $meta['page'];
            $html .= '<a href="' . e(query_string(['page' => $i])) . '" class="rounded-lg px-3 py-1.5 text-xs ' . ($active ? 'bg-[#0b2b4e] text-white' : 'border border-slate-200 hover:bg-slate-50') . '">' . $i . '</a>';
        }
        $html .= '<a href="' . e(query_string(['page' => $meta['page'] + 1])) . '" class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs ' . ($nextDisabled ? 'pointer-events-none opacity-40' : 'hover:bg-slate-50') . '">Berikutnya</a>';
        $html .= '</div></nav>';
        return $html;
    }
}
