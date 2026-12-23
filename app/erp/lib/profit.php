<?php
/*
 * What each show, campaign and artist really earned, before GST. Money in comes from issued sales invoices and
 * event vouchers, artist fees from bills. When a deal has been invoiced but the artist's bill isn't in yet, the
 * fee typed on the deal stands in for it and the row says so.
 */

/** One job for each deal, each ticketed event, each invoice outside a deal, and each bill linked to nothing. */
function profit_jobs(string $a, string $b): array
{
    $live = "i.status IN ('issued','paid')";
    $inv = q("SELECT i.id, i.kind, i.number, i.inv_date, i.deal_id, i.event_id, i.linked_id, i.event_ref, i.taxable, i.commission, COALESCE(NULLIF(i.bill_name, ''), p.name) party,
        COALESCE((SELECT SUM(IF(n.adj < 0, -n.amount, n.amount)) FROM erp_notes n WHERE n.invoice_id = i.id), 0) notes FROM erp_invoices i LEFT JOIN erp_parties p ON p.id = i.party_id WHERE $live ORDER BY i.inv_date, i.id")->fetchAll();
    $lines = [];
    foreach (q("SELECT l.invoice_id, l.product_id, p.name, p.category, SUM(l.amount) amount FROM erp_invoice_lines l JOIN erp_invoices i ON i.id = l.invoice_id LEFT JOIN erp_products p ON p.id = l.product_id WHERE $live GROUP BY l.invoice_id, l.product_id, p.name, p.category")->fetchAll() as $l) $lines[(int)$l['invoice_id']][] = $l;
    $jobs = [];
    $deals = [];
    foreach (deal_rows() as $d) $deals[(int)$d['id']] = $d;
    $events = [];
    foreach (q('SELECT * FROM erp_events')->fetchAll() as $e) $events[(int)$e['id']] = $e;
    $open = function (string $key, array $x) use (&$jobs) { if (!isset($jobs[$key])) $jobs[$key] = $x + ['in' => 0.0, 'fees' => 0.0, 'other' => 0.0, 'artists' => [], 'plan' => false, 'bills' => 0, 'loose' => false]; };
    $jobOf = function (?int $deal, ?int $event) use ($deals, $events, $open): string {
        if ($deal && isset($deals[$deal])) {
            $d = $deals[$deal];
            $open('d' . $deal, ['title' => deal_label($d), 'sub' => $d['client'], 'url' => url('deal', ['id' => $deal]), 'date' => $d['event_date'], 'deal' => $deal]);
            return 'd' . $deal;
        }
        if ($event && isset($events[$event])) {
            $e = $events[$event];
            $open('e' . $event, ['title' => $e['name'], 'sub' => 'Ticketed event', 'url' => url('vouchers', ['event' => $event]), 'date' => $e['event_date']]);
            return 'e' . $event;
        }
        return '';
    };
    // Adds an amount to the artists its lines name. $k is in or fees.
    $share = function (string $key, int $id, float $amt, string $k) use (&$jobs, $lines) {
        $jobs[$key][$k] += $amt;
        $sum = array_sum(array_map(function ($l) { return (float)$l['amount']; }, $lines[$id] ?? []));
        foreach ($lines[$id] ?? [] as $l) {
            if (!$l['product_id'] || $sum == 0) continue;
            $p = (int)$l['product_id'];
            if (!isset($jobs[$key]['artists'][$p])) $jobs[$key]['artists'][$p] = ['name' => $l['name'], 'cat' => $l['category'], 'in' => 0.0, 'fees' => 0.0];
            $jobs[$key]['artists'][$p][$k] += $amt * (float)$l['amount'] / $sum;
        }
    };
    $home = [];
    foreach ($inv as $i) if ($i['kind'] === 'sale') {
        $key = $jobOf((int)$i['deal_id'], (int)$i['event_id']);
        if ($key === '') {
            $key = 'i' . $i['id'];
            $names = implode(', ', array_filter(array_column($lines[(int)$i['id']] ?? [], 'name'), 'strlen'));
            $open($key, ['title' => $i['event_ref'] !== '' ? $i['event_ref'] : ($names !== '' ? $names : $i['number']), 'sub' => $i['party'] . ' · ' . $i['number'], 'url' => url('invoice', ['id' => $i['id']]), 'date' => $i['inv_date']]);
        }
        if (!$jobs[$key]['date']) $jobs[$key]['date'] = $i['inv_date'];
        $home[(int)$i['id']] = $key;
        $share($key, (int)$i['id'], (float)$i['taxable'] + (float)$i['notes'], 'in');
    }
    foreach ($inv as $i) if ($i['kind'] === 'purchase') {
        $key = $jobOf((int)$i['deal_id'], (int)$i['event_id']);
        if ($key === '' && $i['linked_id']) $key = $home[(int)$i['linked_id']] ?? '';
        if ($key === '') {
            $key = 'b' . $i['id'];
            $open($key, ['title' => 'Bill ' . ($i['number'] !== '' ? $i['number'] : '#' . $i['id']), 'sub' => $i['party'], 'url' => url('invoice', ['id' => $i['id']]), 'date' => $i['inv_date'], 'loose' => true]);
            $jobs[$key]['loose'] = true;
        }
        if (!$jobs[$key]['date']) $jobs[$key]['date'] = $i['inv_date'];
        $jobs[$key]['bills']++;
        $share($key, (int)$i['id'], (float)$i['taxable'] + (float)$i['notes'], 'fees');
        if ((float)$i['commission'] > 0) $share($key, (int)$i['id'], (float)$i['commission'], 'in');
    }
    foreach (q('SELECT event_id, SUM(taxable) t FROM erp_vouchers WHERE cancelled = 0 GROUP BY event_id')->fetchAll() as $v) if (($key = $jobOf(null, (int)$v['event_id'])) !== '') $jobs[$key]['in'] += (float)$v['t'];
    foreach (q('SELECT * FROM erp_expenses WHERE deal_id IS NOT NULL OR event_id IS NOT NULL')->fetchAll() as $x) {
        $key = $jobOf((int)$x['deal_id'], (int)$x['event_id']);
        if ($key === '') continue;
        if (!$jobs[$key]['date']) $jobs[$key]['date'] = $x['exp_date'];
        $jobs[$key]['other'] += expense_cost($x);
    }
    foreach ($jobs as $key => &$j) {
        if (!empty($j['deal']) && $j['in'] > 0) {
            $d = $deals[$j['deal']];
            // Fees typed on the deal, for artists whose bill hasn't come yet
            foreach ($d['artists'] as $x) {
                $p = (int)$x['product_id'];
                $billed = $p ? ($j['artists'][$p]['fees'] ?? 0) > 0 : $j['bills'] > 0;
                if ((float)$x['artist_fee'] <= 0 || $billed || ($j['bills'] > 0 && count($d['artists']) === 1)) continue;
                $j['plan'] = true;
                $j['fees'] += (float)$x['artist_fee'];
                if ($p) {
                    if (!isset($j['artists'][$p])) $j['artists'][$p] = ['name' => $x['name'], 'cat' => '', 'in' => 0.0, 'fees' => 0.0];
                    $j['artists'][$p]['fees'] += (float)$x['artist_fee'];
                }
            }
            if ($j['other'] == 0 && (float)$d['other_cost'] > 0) { $j['other'] = (float)$d['other_cost']; $j['plan'] = true; }
        }
        $j['profit'] = round($j['in'] - $j['fees'] - $j['other'], 2);
    }
    unset($j);
    $jobs = array_filter($jobs, function ($j) use ($a, $b) { return $j['date'] >= $a && $j['date'] <= $b && (abs($j['in']) > 0.005 || abs($j['fees']) > 0.005 || abs($j['other']) > 0.005); });
    uasort($jobs, function ($x, $y) { return $y['profit'] <=> $x['profit']; });
    return $jobs;
}

/** The same jobs, added up for each artist: [product id => name, shows, in, fees, profit]. Services are left out. */
function profit_artists(array $jobs): array
{
    $out = [];
    foreach ($jobs as $j) foreach ($j['artists'] as $p => $x) {
        if (in_array($x['cat'], ['Service', 'Services'], true)) continue;
        if (!isset($out[$p])) $out[$p] = ['name' => $x['name'], 'shows' => 0, 'in' => 0.0, 'fees' => 0.0];
        $out[$p]['shows'] += $j['loose'] ? 0 : 1;
        $out[$p]['in'] += $x['in'];
        $out[$p]['fees'] += $x['fees'];
    }
    foreach ($out as &$x) $x['profit'] = round($x['in'] - $x['fees'], 2);
    unset($x);
    uasort($out, function ($x, $y) { return $y['profit'] <=> $x['profit']; });
    return $out;
}
