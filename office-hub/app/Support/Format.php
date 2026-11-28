<?php

namespace App\Support;

use Carbon\CarbonInterface;

class Format
{
    /** ₹ with Indian digit grouping: 12,34,567.00 */
    public static function inr($amount, bool $decimals = false): string
    {
        $amount = (float) $amount;
        $neg = $amount < 0;
        $amount = abs($amount);
        $whole = (string) (int) floor($amount);
        $frac = $decimals ? '.'.str_pad((string) round(($amount - floor($amount)) * 100), 2, '0', STR_PAD_LEFT) : '';
        if (strlen($whole) > 3) {
            $last3 = substr($whole, -3);
            $rest = substr($whole, 0, -3);
            $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
            $whole = $rest.','.$last3;
        }

        return ($neg ? '−' : '').'₹'.$whole.$frac;
    }

    /** Compact ₹ for KPI tiles: ₹4.2L, ₹1.3Cr */
    public static function inrShort($amount): string
    {
        $a = (float) $amount;
        if ($a >= 1e7) {
            return '₹'.rtrim(rtrim(number_format($a / 1e7, 2), '0'), '.').'Cr';
        }
        if ($a >= 1e5) {
            return '₹'.rtrim(rtrim(number_format($a / 1e5, 1), '0'), '.').'L';
        }

        return self::inr($a);
    }

    public static function days($n): string
    {
        $n = (float) $n;

        return rtrim(rtrim(number_format($n, 1), '0'), '.').' day'.($n == 1 ? '' : 's');
    }

    public static function date($d): string
    {
        return $d instanceof CarbonInterface ? $d->format('d M Y') : ($d ? (string) $d : '—');
    }

    /** Status word → badge tone. */
    public const TONES = [
        'ok' => ['approved', 'paid', 'received', 'active', 'present', 'done', 'in_use', 'wfh'],
        'warn' => ['pending', 'today', 'half_day', 'repair', 'high', 'leave', 'due'],
        'bad' => ['rejected', 'overdue', 'absent', 'left', 'retired'],
    ];

    public static function tone(?string $v): string
    {
        foreach (self::TONES as $tone => $words) {
            if (in_array($v, $words, true)) {
                return $tone;
            }
        }

        return 'plain';
    }

    public static function label(?string $v): string
    {
        return $v === null ? '—' : ucfirst(str_replace('_', ' ', $v));
    }

    /** Plain-text value of a list column (used for CSV and as the basis of cell()). */
    public static function plain($row, array $col, array $def): string
    {
        [$key, , $fmt] = $col + [2 => null];
        $v = data_get($row, $key);

        return match ($fmt) {
            'money' => $v === null ? '' : number_format((float) $v, 2, '.', ''),
            'date' => $v ? $v->format('Y-m-d') : '',
            'option' => (string) (\App\Http\Controllers\ResourceController::options($def['fields'][$key] ?? $def['filters'][$key] ?? [])[$v] ?? self::label($v)),
            'bool' => $v ? 'Yes' : 'No',
            'badge' => self::label($v),
            default => (string) ($v ?? ''),
        };
    }

    /** Escaped HTML for a list cell. */
    public static function cell($row, array $col, array $def): string
    {
        [$key, , $fmt] = $col + [2 => null];
        $v = data_get($row, $key);
        $text = e(self::plain($row, $col, $def));

        return match ($fmt) {
            'money' => '<span class="num">'.e(self::inr($v)).'</span>',
            'date' => $v ? e(self::date($v)) : '<span class="muted">—</span>',
            'badge' => '<span class="badge '.self::tone($v).'">'.$text.'</span>',
            'bool' => $v ? '<span class="badge ok">Yes</span>' : '<span class="badge plain">No</span>',
            'link' => '<a class="rowlink" href="'.e(route('m.show', [$def['slug'], $row->id])).'">'.($text !== '' ? $text : '#'.$row->id).'</a>',
            default => $text !== '' ? $text : '<span class="muted">—</span>',
        };
    }
}
