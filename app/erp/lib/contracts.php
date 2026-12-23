<?php
/*
 * Agreements filled in from a deal (one with the client, one with each artist) or from a sales invoice. The wording is
 * plain text that the owner can change before printing. A line that starts with a number and a dot prints as a heading.
 * One made with an invoice has its invoice_id and deal_id 0. auto = 1 until someone changes its wording: it then follows the invoice.
 */

function contract(int $id): ?array
{
    return q('SELECT c.* FROM erp_contracts c LEFT JOIN erp_deals d ON d.id = c.deal_id LEFT JOIN erp_invoices i ON i.id = c.invoice_id
        WHERE c.id = ? AND (i.id IS NOT NULL OR (d.id IS NOT NULL' . deal_visible() . '))', [$id])->fetch() ?: null;
}

/** A deal's own agreements, and those made with its invoices. */
function contracts_for(int $dealId): array
{
    return q('SELECT * FROM erp_contracts WHERE deal_id = ?' . (can('invoices') ? ' OR invoice_id IN (SELECT id FROM erp_invoices WHERE deal_id = ?)' : '') . ' ORDER BY id', can('invoices') ? [$dealId, $dealId] : [$dealId])->fetchAll();
}

function invoice_contracts(int $invoiceId): array
{
    return q('SELECT * FROM erp_contracts WHERE invoice_id = ? ORDER BY id', [$invoiceId])->fetchAll();
}

/** What an agreement is about: [deal or null, invoice or null]. */
function contract_of(array $c): array
{
    $inv = !empty($c['invoice_id']) ? invoice((int)$c['invoice_id']) : null;
    return [$inv ? null : deal((int)$c['deal_id']), $inv];
}

/** An invoice's details in the shape contract_draft() reads. The deal it is for, if any, gives the date and place. */
function invoice_as_deal(array $lines, string $client, string $ref, string $type, ?array $deal): array
{
    $names = [];
    $fee = 0.0;
    foreach ($lines as $l) {
        $n = (string)($l['new_artist'] ?? '');
        if ($n === '' && !empty($l['product_id'])) $n = (string)q('SELECT name FROM erp_products WHERE id = ?', [$l['product_id']])->fetchColumn();
        if ($n !== '') $names[$n] = ['name' => $n];
        $fee += round((float)$l['qty'] * (float)$l['rate'], 2);
    }
    if (!$names) foreach ($lines as $l) if ((string)($l['description'] ?? '') !== '') $names[$l['description']] = ['name' => $l['description']];
    $d = ['type' => $type, 'client' => $client, 'client_fee' => round($fee, 2), 'artists' => array_values($names)];
    if ($deal) return $d + ['title' => $deal['title'] !== '' ? $deal['title'] : $ref, 'event_date' => $deal['event_date'], 'end_date' => $deal['end_date'], 'venue' => $deal['venue'], 'city' => $deal['city']];
    return $d + ['title' => $ref, 'event_date' => null, 'end_date' => null, 'venue' => '', 'city' => (string)($lines[0]['city'] ?? '')];
}

/** The starting wording for a saved invoice. */
function invoice_contract_draft(array $inv, string $type = ''): array
{
    $deal = $inv['deal_id'] ? deal((int)$inv['deal_id']) : null;
    return ['my_sign' => 1, 'auto' => 1] + contract_draft(invoice_as_deal($inv['lines'], bill_to($inv)['name'], (string)$inv['event_ref'], $type ?: invoice_agreement_type($inv['lines'], $deal), $deal), null);
}

/** A brand campaign or a show: from the deal, else from what the lines say. */
function invoice_agreement_type(array $lines, ?array $deal): string
{
    if ($deal) return $deal['type'] === 'brand' ? 'brand' : 'show';
    foreach ($lines as $l) if (preg_match('/brand|campaign|reel|influencer|content/i', (string)($l['work'] ?? '') . ' ' . (string)($l['description'] ?? ''))) return 'brand';
    return 'show';
}

function contract_insert(array $c): int
{
    q('INSERT INTO erp_contracts (deal_id, invoice_id, side, who, title, contract_date, body, my_sign, auto, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())',
      [(int)($c['deal_id'] ?? 0), $c['invoice_id'] ?? null, $c['side'], $c['who'], $c['title'], $c['contract_date'], $c['body'], (int)$c['my_sign'], (int)($c['auto'] ?? 0)]);
    return (int)db()->lastInsertId();
}

/** The agreement part of the invoice form, as posted. */
function agreement_from_post(): array
{
    return ['on' => isset($_POST['agree']), 'type' => post('agree_auto_type', 1) === '1' ? '' : (post('agree_type', 5) === 'brand' ? 'brand' : 'show'), 'title' => post('agree_title', 200), 'body' => str_replace("\r\n", "\n", post('agree_body', 30000)),
        'own' => post('agree_own', 1) === '1', 'sign' => isset($_POST['agree_sign'])];
}

/** Saves, changes or takes off the agreement made with an invoice. $was = the one it has now. Returns what to add to the message. */
function agreement_save(int $invoiceId, array $a, ?array $was): string
{
    if ($was && $was['status'] === 'signed') return ''; // changed only on its own page
    if (!$a['on']) {
        if (!$was) return '';
        if (!can('invoices', 'delete')) return ' The agreement was kept: you don’t have access to delete it.';
        contract_bin($was);
        erp_log('contract_deleted', $was['title']);
        return ' Its agreement is in the Bin.';
    }
    $inv = invoice($invoiceId);
    $c = invoice_contract_draft($inv, $a['type']);
    $c['my_sign'] = $a['sign'] ? 1 : 0;
    if ($a['own'] && $a['body'] !== '') { $c['body'] = $a['body']; $c['auto'] = 0; }
    if ($a['title'] !== '' && $a['own']) $c['title'] = $a['title'];
    if ($was) q('UPDATE erp_contracts SET who = ?, title = ?, body = ?, my_sign = ?, auto = ?, updated_at = NOW() WHERE id = ?', [$c['who'], $c['title'], $c['body'], $c['my_sign'], $c['auto'], $was['id']]);
    else { contract_insert(['invoice_id' => $invoiceId, 'contract_date' => $inv['inv_date']] + $c); erp_log('contract_saved', $c['title'] . ', ' . $c['who']); }
    return ' Agreement saved with it.';
}

/** True when the wording was changed by hand and no longer has the invoice's amount in it. */
function contract_fee_off(array $c, array $inv): bool
{
    if ($c['auto'] || $c['status'] === 'signed') return false;
    $n = function (string $s): string { return str_replace([',', ' '], '', $s); };
    return strpos($n($c['body']), (string)(int)floor((float)$inv['taxable'])) === false && strpos($n($c['body']), (string)(int)floor((float)$inv['total'])) === false;
}

function contract_file(array $c): string
{
    $f = (string)$c['file'];
    return preg_match('/^contract-\d+\.(pdf|jpg|png)$/', $f) && is_file(doc_dir('contracts') . '/' . $f) ? doc_dir('contracts') . '/' . $f : '';
}

function contract_chip(array $c): string
{
    return $c['status'] === 'signed' ? '<span class="chip s-paid">Signed</span>' : ($c['status'] === 'sent' ? '<span class="chip s-issued">Sent, not signed</span>' : '<span class="chip s-draft">Not sent</span>');
}

/** Starting wording for a deal. $artist is one of the deal's artist rows for an agreement with the artist, or null for the client's. */
function contract_draft(array $d, ?array $artist): array
{
    $biz = setting('biz_name', 'Circulr Entertainment');
    $brand = $d['type'] === 'brand';
    $names = $artist ? $artist['name'] : (deal_names($d) ?: '[artist]');
    $who = $artist ? $artist['name'] : ($d['client'] !== '' ? $d['client'] : '[client]');
    $fee = $artist ? (float)$artist['artist_fee'] : $d['client_fee'];
    $rs = $fee > 0 ? money($fee) . ' (' . amount_in_words($fee) . ')' : '₹[amount]';
    $when = $d['event_date'] ? deal_dates($d) : '[date]';
    $where = implode(', ', array_filter([$d['venue'], $d['city']], 'strlen')) ?: '[venue, city]';
    $title = $artist ? ($brand ? 'Artist agreement: brand campaign' : 'Artist agreement: performance') : ($brand ? 'Brand campaign agreement' : 'Artist booking agreement');
    $them = $artist ? 'the Artist' : 'the Client';
    $c = [];
    $c[] = ['What this covers', $brand
        ? ($artist ? "The Artist agrees to create and post content for " . ($d['client'] ?: '[brand]') . ", arranged by $biz." : "$biz will arrange for $names to create and post content for the Client.") . "\nContent to be made: [for example, 1 Instagram reel and 2 stories]\nTo be posted by: $when"
        : ($artist ? "The Artist agrees to perform at the event below, booked through $biz." : "$biz will provide $names to perform at the event below.") . "\nEvent: " . ($d['title'] !== '' ? $d['title'] : '[event name]') . "\nDate: $when\nVenue: $where\nLength of the performance: [minutes]\nReporting time: [time]"];
    $c[] = ['Fee', $artist
        ? "$biz will pay the Artist a fee of $rs.\nGST is added if the Artist is registered and gives a tax invoice. TDS is deducted as the law requires.\nPayment: [for example, within 7 days of the " . ($brand ? 'post going live' : 'event') . "]"
        : "The Client will pay $biz a fee of $rs, plus GST as applicable.\nIf the Client deducts TDS, it will give $biz the TDS certificate for it.\nPayment: 100% in advance, before the " . ($brand ? 'content is posted' : 'show') . ", to the bank account printed on the invoice."];
    if ($brand) {
        $c[] = ['Approvals', "The script is approved by the Client in writing before filming, and the finished content before posting.\nChanges included: [for example, 2 rounds]. Changes asked for after approval may cost extra."];
        $c[] = ['Use of the content', "The Client may share the original post from its own accounts. Paid advertising, whitelisting, cutting the content into new pieces, or using it elsewhere needs written agreement and may cost extra.\nHow long the post stays up: [for example, 90 days]"];
        $c[] = ['Disclosure', 'The post will be marked as a paid partnership, as the law and the platform’s rules require.'];
        $c[] = ['Results', 'The post link will be shared when it goes live, and its views, likes and comments within [7] days after that.'];
    } else {
        $c[] = ['Travel, stay and food', $artist ? "Travel, stay, local transport and food for the Artist and [number] others are arranged by: [the client / $biz]" : 'The Client will arrange and pay for travel, stay, local transport and food for the artist and [number] others, unless the invoice says otherwise.'];
        $c[] = ['Sound, lights and stage', $artist ? 'The Artist will share technical needs at least [7] days before the event.' : 'The Client will provide the stage, sound, lights, green room and security the artist needs. Technical needs will be shared at least [7] days before the event.'];
        $c[] = ['Recording', 'The performance may not be recorded, streamed or posted, apart from short clips by the audience, without written permission.'];
    }
    $c[] = ['Cancelling or changing the date', $artist
        ? "If the Artist can’t " . ($brand ? 'deliver' : 'perform') . ", the Artist will tell $biz at once and return any advance.\nIf the booking is cancelled for any other reason: [what the Artist keeps]"
        : "If the Client cancels, advance payments are [not refundable / refundable less costs].\nIf the artist can’t " . ($brand ? 'deliver' : 'perform') . ", $biz will offer another date or artist, or return the fee paid."];
    $c[] = ['Events nobody can control', 'Neither side is responsible for a delay or cancellation caused by something outside its control, such as extreme weather, illness, a government order or a strike. Both will try to agree a new date.'];
    if ($artist) $c[] = ['Working through ' . $biz, "The Artist will not agree further work directly with this client for [12] months without telling $biz."];
    $c[] = ['Keeping things private', 'Both sides will keep the fee and the terms of this agreement private.'];
    $c[] = ['Law', 'This agreement follows the laws of India. Disputes go to the courts of ' . (setting('biz_city') ?: 'Guwahati') . ', unless both sides agree another way.'];
    $body = '';
    foreach ($c as $i => [$h, $t]) $body .= ($i ? "\n\n" : '') . ($i + 1) . '. ' . $h . "\n" . $t;
    return ['side' => $artist ? 'artist' : 'client', 'who' => $who, 'title' => $title, 'contract_date' => date('Y-m-d'), 'body' => $body];
}

/** What still has to be filled in: every [square bracket] left in the text. */
function contract_gaps(string $body): array
{
    preg_match_all('/\[[^\]\n]{1,120}\]/u', $body, $m);
    return array_values(array_unique($m[0]));
}

function contract_doc(array $c, ?array $d, ?array $inv = null): string
{
    $p = $inv ? bill_to($inv) : ($c['side'] === 'client' && $d['party_id'] ? party((int)$d['party_id']) : null);
    if ($c['side'] === 'artist') foreach (parties('vendor') as $x) if (name_key($x['name']) === name_key($c['who'])) $p = $x;
    $biz = setting('biz_name', 'Circulr Entertainment');
    $lines = function (string $s): string { return implode('<br>', array_map('h', array_filter(array_map('trim', preg_split('/\R/', $s)), 'strlen'))); };
    $o = '<article class="page contract"><img class="c-logo" src="/img/circulr-wordmark.png" alt="Circulr"><h1>' . h($c['title']) . '</h1><p>Date: <b>' . h(long_date($c['contract_date'])) . '</b>' . ($inv && $inv['number'] !== '' && $c['side'] === 'client' ? '<br>For invoice: <b>' . h($inv['number']) . '</b>' : '') . '</p><p>This agreement is between:</p>'
        . '<div class="c-two"><div><b>' . h($biz) . '</b><br>' . $lines(setting('biz_address')) . (setting('biz_gstin') !== '' ? '<br>GSTIN: ' . h(setting('biz_gstin')) : '') . '</div>'
        . '<div><b>' . h($c['who']) . '</b> (' . ($c['side'] === 'artist' ? 'the Artist' : 'the Client') . ')' . ($p ? '<br>' . $lines((string)$p['address']) . ($p['gstin'] !== '' ? '<br>GSTIN: ' . h($p['gstin']) : ($p['pan'] !== '' ? '<br>PAN: ' . h($p['pan']) : '')) : '') . '</div></div>';
    foreach (preg_split('/\R{2,}/', trim($c['body'])) as $block) {
        $ls = preg_split('/\R/', trim($block));
        $o .= '<section>';
        if (preg_match('/^\d{1,2}\.\s+\S/', $ls[0])) $o .= '<h2>' . h(array_shift($ls)) . '</h2>';
        if ($ls) $o .= '<p>' . implode('<br>', array_map('h', $ls)) . '</p>';
        $o .= '</section>';
    }
    $f = CIRCULR_PRIVATE . '/signature.img';
    $mine = !empty($c['my_sign']) && is_file($f);
    return $o . '<div class="c-two c-sign"><div>Signed for <b>' . h($biz) . '</b><div class="c-line">' . ($mine ? '<img src="' . h(url('signature', ['v' => (string)filemtime($f)])) . '" alt="Signature">' : '') . '</div>' . ($mine ? 'Authorized Signatory<br>Date: ' . h(long_date($c['contract_date'])) : 'Name:<br>Date:') . '</div><div>Signed ' . ($c['side'] === 'artist' ? 'by' : 'for') . ' <b>' . h($c['who']) . '</b><div class="c-line"></div>Name:<br>Date:</div></div></article>';
}

function contract_bin(array $c): void
{
    $f = contract_file($c);
    $pdo = db();
    $pdo->beginTransaction();
    bin_put('contract', $c['title'], $c['who'] . ($f !== '' ? ' · with the signed copy' : ''), ['contract' => $c], $f !== '' ? ['doc' => $f] : []);
    q('DELETE FROM erp_contracts WHERE id = ?', [$c['id']]);
    $pdo->commit();
}

function contract_unbin(array $c, string $file): void
{
    $c['file'] = '';
    $id = bin_insert('erp_contracts', $c);
    if (($n = bin_file_back($file, doc_dir('contracts'), 'contract-' . $id)) !== '') q('UPDATE erp_contracts SET file = ? WHERE id = ?', [$n, $id]);
}
