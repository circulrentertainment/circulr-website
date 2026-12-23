<?php
/*
 * Commission you earn on a purchase bill: a share of the bill before GST, or an amount you type.
 * 'deduct' keeps it back from what you pay the vendor. 'separate' means they pay it to you.
 * Either way it counts as income on the bill's date.
 */

const COMMISSION_RATES = ['10', '15', '20'];

/** What a bill's commission takes off the amount you pay. */
function commission_held(array $inv): float
{
    return ($inv['commission_mode'] ?? '') === 'deduct' ? (float)$inv['commission'] : 0.0;
}

/** Reads the commission fields. Returns [rate, amount, mode, date received]. */
function commission_from_post(float $taxable): array
{
    $pick = (string)(is_scalar($_POST['comm'] ?? '') ? $_POST['comm'] ?? '' : '');
    $rate = in_array($pick, COMMISSION_RATES, true) ? (float)$pick : ($pick === 'pct' ? round(to_num($_POST['comm_pct'] ?? 0), 2) : 0.0);
    $amt = $pick === 'amt' ? round(to_num($_POST['comm_amt'] ?? 0), 2) : round($taxable * $rate / 100, 2);
    if ($pick === '') return [0.0, 0.0, '', null];
    $mode = ($_POST['comm_mode'] ?? '') === 'separate' ? 'separate' : 'deduct';
    $got = post('comm_got', 10);
    return [$rate, $amt, $mode, $mode === 'separate' && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $got, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $got : null];
}

function commission_error(array $c, float $taxable, float $payable): string
{
    if (($_POST['comm'] ?? '') === '' || !isset($_POST['comm'])) return '';
    [$rate, $amt, $mode] = $c;
    if ($rate < 0 || $rate > 100) return 'The commission must be between 0% and 100%.';
    if ($amt <= 0) return 'Type the commission, or choose “No commission”.';
    if ($amt > $taxable + 0.005) return 'The commission (' . money($amt) . ') is more than the bill before GST (' . money($taxable) . ').';
    if ($mode === 'deduct' && $amt > $payable + 0.005) return 'The commission (' . money($amt) . ') is more than what you pay on this bill (' . money($payable) . ').';
    return '';
}

function commission_store(int $id, array $c): void
{
    q('UPDATE erp_invoices SET commission_rate = ?, commission = ?, commission_mode = ?, commission_got = ? WHERE id = ?', array_merge($c, [$id]));
}

/** The fields, shared by the bill's page, the bill form and the upload page. $base shows the worked-out amount. */
function commission_fields(array $inv, ?float $base = null): string
{
    $rate = rtrim(rtrim(number_format((float)($inv['commission_rate'] ?? 0), 2, '.', ''), '0'), '.');
    $amt = (float)($inv['commission'] ?? 0);
    $pick = $amt <= 0 ? '' : ((float)$rate <= 0 ? 'amt' : (in_array($rate, COMMISSION_RATES, true) ? $rate : 'pct'));
    $o = '';
    foreach (['' => 'No commission', '10' => '10%', '15' => '15%', '20' => '20%', 'pct' => 'Another %', 'amt' => 'Custom amount (₹)'] as $k => $l) $o .= '<option value="' . $k . '"' . ((string)$k === $pick ? ' selected' : '') . '>' . $l . '</option>';
    $sep = ($inv['commission_mode'] ?? '') === 'separate';
    return '<div class="fields" data-comm' . ($base !== null ? ' data-base="' . h(number_format($base, 2, '.', '')) . '"' : '') . '>'
        . '<label>Your commission<select name="comm">' . $o . '</select></label>'
        . '<label data-c="pct" hidden>Commission %<input name="comm_pct" inputmode="decimal" value="' . ($pick === 'pct' ? h($rate) : '') . '"></label>'
        . '<label data-c="amt" hidden>Commission amount (₹)<input name="comm_amt" inputmode="decimal" value="' . ($pick === 'amt' ? h(number_format($amt, 2, '.', '')) : '') . '"></label>'
        . '<label data-c="any" hidden>How you get it<select name="comm_mode"><option value="deduct">Kept back: you pay the vendor less</option><option value="separate"' . ($sep ? ' selected' : '') . '>Paid to you separately</option></select></label>'
        . '<label data-c="sep" hidden>Received on (empty if not yet)<input type="date" name="comm_got" value="' . h((string)($inv['commission_got'] ?? '')) . '"></label>'
        . '<p class="hint span2" data-comm-say></p></div>';
}

/** Bills with commission dated in a period, newest first. */
function commission_rows(string $a, string $b): array
{
    return invoice_rows('purchase', "i.status IN ('issued','paid') AND i.commission > 0 AND i.inv_date BETWEEN ? AND ?", [$a, $b], 5000);
}
