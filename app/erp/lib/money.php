<?php
declare(strict_types=1);

function money(float $n, bool $symbol = true): string
{
    $neg = $n < 0;
    $n = abs(round($n, 2));
    $int = (string)floor($n);
    $dec = str_pad((string)round(($n - floor($n)) * 100), 2, '0', STR_PAD_LEFT);
    if ($dec === '100') { $int = (string)((int)$int + 1); $dec = '00'; }
    $last3 = substr($int, -3);
    $rest = substr($int, 0, -3);
    if ($rest !== '' && $rest !== false) $last3 = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest) . ',' . $last3;
    return ($neg ? '−' : '') . ($symbol ? '₹' : '') . $last3 . '.' . $dec;
}

function words_below_1000(int $n): string
{
    $o = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
    $t = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
    $s = '';
    if ($n >= 100) { $s = $o[intdiv($n, 100)] . ' Hundred'; $n %= 100; if ($n) $s .= ' '; }
    if ($n >= 20) $s .= $t[intdiv($n, 10)] . ($n % 10 ? '-' . $o[$n % 10] : '');
    elseif ($n > 0) $s .= $o[$n];
    return $s;
}

function words_int(int $n): string
{
    if ($n === 0) return 'Zero';
    $parts = [];
    foreach ([[10000000, 'Crore'], [100000, 'Lakh'], [1000, 'Thousand']] as [$v, $w]) {
        if ($n >= $v) {
            $q = intdiv($n, $v);
            $parts[] = ($q >= 1000 ? words_int($q) : words_below_1000($q)) . ' ' . $w;
            $n %= $v;
        }
    }
    if ($n) $parts[] = words_below_1000($n);
    return implode(' ', $parts);
}

/** "Rupees Two Lakh Thirty-Six Thousand and Fifty Paise Only" */
function amount_in_words(float $n): string
{
    $n = round(abs($n), 2);
    $r = (int)floor($n);
    $p = (int)round(($n - $r) * 100);
    if ($p === 100) { $r++; $p = 0; }
    return 'Rupees ' . words_int($r) . ($p ? ' and ' . words_below_1000($p) . ' Paise' : '') . ' Only';
}

function to_num($v): float
{
    $v = str_replace([',', '₹', ' '], '', (string)$v);
    return is_numeric($v) ? (float)$v : 0.0;
}

/** A price as typed in a quote sheet: "₹2,50,000++", "2.75L", "50K", "1.2 Cr". 0 when it isn't one plain price. */
function fee_num(string $s): float
{
    $s = preg_replace('/^(rs\.?|inr|₹)|(\+\+?|\/-)$/u', '', str_replace([',', ' '], '', mb_strtolower(trim($s))));
    if (!preg_match('/^₹?(\d+(?:\.\d+)?)(k|l|lakhs?|lacs?|cr|crores?)?$/u', $s, $m)) return 0.0;
    $u = $m[2] ?? '';
    return round((float)$m[1] * ($u === '' ? 1 : ($u === 'k' ? 1e3 : ($u[0] === 'l' ? 1e5 : 1e7))), 2);
}

/** A number for a form field: "1500.00" → "1500", "12.50" → "12.5", 1000 → "1000". */
function plain_num($v): string
{
    $v = number_format((float)$v, 2, '.', '');
    return rtrim(rtrim($v, '0'), '.');
}

/** Financial year label for a date: 2026-12-22 → "26-27". */
function fy_of(string $date): string
{
    $ts = strtotime($date) ?: time();
    $y = (int)date('Y', $ts);
    if ((int)date('n', $ts) < 4) $y--;
    return sprintf('%02d-%02d', $y % 100, ($y + 1) % 100);
}

function nice_date(?string $d): string
{
    if (!$d) return '';
    $ts = strtotime($d);
    return $ts ? date('j M Y', $ts) : '';
}

/** Amounts as on your invoices: 1,50,000 (paise only when there are any). */
function amt(float $n): string
{
    $s = money($n, false);
    return substr($s, -3) === '.00' ? substr($s, 0, -3) : $s;
}

/** Words as on your invoices: "One Lac Seventy Seven Thousand Only". */
function invoice_words(float $n): string
{
    $n = round(abs($n), 2);
    $r = (int)floor($n);
    $p = (int)round(($n - $r) * 100);
    if ($p === 100) { $r++; $p = 0; }
    $w = str_replace([' Lakh', '-'], [' Lac', ' '], words_int($r));
    return str_replace('-', ' ', $w . ($p ? ' and ' . words_below_1000($p) . ' Paise' : '') . ' Only');
}

/** 7th December 2026 */
function long_date(?string $d): string
{
    $ts = $d ? strtotime($d) : false;
    return $ts ? date('jS F Y', $ts) : '';
}
