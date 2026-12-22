<?php
declare(strict_types=1);

const GST_STATES = [
    '01' => 'Jammu and Kashmir', '02' => 'Himachal Pradesh', '03' => 'Punjab', '04' => 'Chandigarh',
    '05' => 'Uttarakhand', '06' => 'Haryana', '07' => 'Delhi', '08' => 'Rajasthan', '09' => 'Uttar Pradesh',
    '10' => 'Bihar', '11' => 'Sikkim', '12' => 'Arunachal Pradesh', '13' => 'Nagaland', '14' => 'Manipur',
    '15' => 'Mizoram', '16' => 'Tripura', '17' => 'Meghalaya', '18' => 'Assam', '19' => 'West Bengal',
    '20' => 'Jharkhand', '21' => 'Odisha', '22' => 'Chhattisgarh', '23' => 'Madhya Pradesh', '24' => 'Gujarat',
    '26' => 'Dadra and Nagar Haveli and Daman and Diu', '27' => 'Maharashtra', '29' => 'Karnataka', '30' => 'Goa',
    '31' => 'Lakshadweep', '32' => 'Kerala', '33' => 'Tamil Nadu', '34' => 'Puducherry',
    '35' => 'Andaman and Nicobar Islands', '36' => 'Telangana', '37' => 'Andhra Pradesh', '38' => 'Ladakh',
    '97' => 'Other Territory', '96' => 'Outside India',
];

function state_name(string $code): string
{
    return GST_STATES[$code] ?? '';
}

function gstin_valid(string $g): bool
{
    return (bool)preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $g);
}

function pan_valid(string $p): bool
{
    return (bool)preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', $p);
}

/**
 * Works out every line's amount and tax and the invoice totals.
 * $intra: true = CGST + SGST (same state), false = IGST.
 */
function gst_totals(array $lines, bool $intra, float $tdsRate = 0): array
{
    $t = ['taxable' => 0.0, 'cgst' => 0.0, 'sgst' => 0.0, 'igst' => 0.0, 'lines' => [], 'by_rate' => []];
    foreach ($lines as $l) {
        $amount = round($l['qty'] * $l['rate'], 2);
        $tax = round($amount * $l['gst_rate'] / 100, 2);
        $l['amount'] = $amount;
        $l['tax'] = $tax;
        $t['lines'][] = $l;
        $t['taxable'] += $amount;
        if ($intra) {
            $half = round($tax / 2, 2);
            $t['cgst'] += $half;
            $t['sgst'] += $tax - $half;
        } else {
            $t['igst'] += $tax;
        }
        $k = rtrim(rtrim(number_format($l['gst_rate'], 2, '.', ''), '0'), '.');
        if (!isset($t['by_rate'][$k])) $t['by_rate'][$k] = ['taxable' => 0.0, 'tax' => 0.0];
        $t['by_rate'][$k]['taxable'] += $amount;
        $t['by_rate'][$k]['tax'] += $tax;
    }
    foreach (['taxable', 'cgst', 'sgst', 'igst'] as $k) $t[$k] = round($t[$k], 2);
    $t['total'] = round($t['taxable'] + $t['cgst'] + $t['sgst'] + $t['igst'], 2);
    $t['tds'] = round($t['taxable'] * $tdsRate / 100, 2);
    return $t;
}
