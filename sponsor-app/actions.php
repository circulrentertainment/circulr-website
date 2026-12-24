<?php
declare(strict_types=1);
// Every form names one of these with "do". Who may use it is decided here, before it runs.
const DO_ANY = ['season', 'deliver', 'approval_ask', 'task_done', 'guest_in', 'guest_seat', 'auto_seat', 'save', 'my_password'];
const DO_OWNER = ['user_save', 'user_toggle', 'user_password', 'settings', 'demo_clear', 'demo_load', 'import'];
const DO_PUBLIC = ['portal' => ['p_guest', 'p_decline', 'p_basket', 'p_drop', 'p_order', 'p_approve'], 'proposal' => ['p_answer'], 'sign' => ['p_sign']];

function act(string $p, string $do): void
{
    $fn = 'do_' . $do;
    $ok = isset(DO_PUBLIC[$p]) ? in_array($do, DO_PUBLIC[$p], true)
        : ($do !== '' && strncmp($do, 'p_', 2) !== 0 && me() && (is_owner() || (!in_array($do, DO_OWNER, true) && (sees_money() || in_array($do, DO_ANY, true)))));
    if (!$ok || !preg_match('/^[a-z_]+$/', $do) || !function_exists($fn)) { http_response_code(403); plain('Not available', 'Your access doesn’t include that. Ask the owner if you need it.'); return; }
    $fn();
    back($p);
}
function need(?array $r): array { if (!$r) { flash('That isn’t here any more.', 'warn'); back(); } return $r; }
function pid(string $k = 'id'): int { return (int)post($k, 12); }

function do_season(): void { $_SESSION['season'] = post('season', 10); }

/** Saves any record from its form. */
function do_save(): void
{
    $t = post('t', 30); $id = pid();
    if (!isset(SCHEMA[$t]) || in_array($t, ['users', 'payments', 'files', 'activity', 'deal_lines', 'matches'], true) || (!sees_money() && !in_array($t, ['tasks', 'guests'], true))) { flash('That can’t be changed here.', 'err'); return; }
    $was = $id ? need(one($t, $id)) : []; $r = []; $err = '';
    foreach (SCHEMA[$t][2] as $f => $d) {
        if ($d[0][0] === '_') continue;
        if ($d[0] === 'bool') { $r[$f] = empty($_POST[$f]) ? 0 : 1; continue; }
        if (!isset($_POST[$f])) continue;
        $v = post($f, $d[0] === 'long' ? 60000 : 255);
        if (is_req($d) && $v === '') $err = $err ?: 'Fill in “' . $d[1] . '”.';
        if ($v === '' && in_array($d[0], ['num', 'money', 'date', 'ref'], true)) { $r[$f] = null; continue; }
        if ($d[0] === 'num') $v = (int)max(0, min(2000000000, num($v)));
        elseif ($d[0] === 'money') $v = round(max(0, min(99999999999, num($v))), 2);
        elseif ($d[0] === 'date' && !real_date($v)) $err = $err ?: 'Check the date in “' . $d[1] . '”.';
        elseif ($d[0] === 'email' && $v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) $err = $err ?: 'Check the email address.';
        elseif ($d[0] === 'url' && $v !== '') { if (!preg_match('~^https?://~i', $v)) $v = 'https://' . $v; if (!filter_var($v, FILTER_VALIDATE_URL)) $err = $err ?: 'Check the web address.'; }
        elseif ($d[0] === 'pick') { $l = array_keys($d[2]) === range(0, count($d[2]) - 1) ? $d[2] : array_keys($d[2]); if (!in_array($v, $l) && !($v === '' && end($d) === 'blank')) $v = (string)$l[0]; }
        elseif ($d[0] === 'season' && !in_array($v, season_list(), true)) $v = season();
        elseif ($d[0] === 'ref') { $v = (int)$v; if (!one($d[2], $v)) $err = $err ?: 'Choose “' . $d[1] . '” again.'; }
        $r[$f] = $v;
    }
    if ($t === 'contracts' && ($r['start_on'] ?? '') > ($r['end_on'] ?? '')) $err = $err ?: 'The end date is before the start date.';
    if ($t === 'contracts' && $id && $was['status'] === 'Signed' && isset($r['body']) && $r['body'] !== str_replace("\r\n", "\n", (string)$was['body']) && str_replace("\r\n", "\n", (string)$r['body']) !== str_replace("\r\n", "\n", (string)$was['body'])) $err = 'This contract is signed, so its wording can’t change. Add a new contract instead.';
    if ($t === 'events' && isset($r['time']) && $r['time'] !== '' && !preg_match('/^\d\d:\d\d$/', $r['time'])) $err = $err ?: 'Check the time.';
    if ($err) { flash($err, 'err'); $_SESSION['kept'] = $r; header('Location: ' . u('edit', ['t' => $t] + ($id ? ['id' => $id] : [])), true, 303); exit; }
    if (!$id) {
        if ($t === 'partners') $r += ['token' => new_token(), 'portal_on' => 1, 'touched' => date('Y-m-d')];
        if ($t === 'deals') $r += ['token' => new_token(), 'stage_at' => date('Y-m-d')];
        if ($t === 'contracts') $r += ['token' => new_token(), 'status' => 'Draft'];
        if ($t === 'rights') $r['partner_id'] = by_id('contracts')[$r['contract_id']]['partner_id'];
        if ($t === 'guests') $r += ['code' => strtoupper(bin2hex(random_bytes(4)))];
        if ($t === 'invoices') $r += ['no' => next_invoice_no($r['date']), 'status' => 'Draft'];
        if ($t === 'deliveries') $r += ['status' => 'To do'];
    }
    $new = put($t, $r, $id);
    if ($t === 'rights' && !$id && one('contracts', (int)$r['contract_id'])['status'] === 'Signed') schedule_right($new);
    if ($t === 'deals' && $id && $was['stage'] !== $r['stage']) put('deals', ['stage_at' => date('Y-m-d')], $id);
    flash(SCHEMA[$t][0] . ($id ? ' saved.' : ' added.'));
    unset($_SESSION['kept']);
    if (!$id && in_array($t, ['partners', 'deals', 'contracts', 'events', 'invoices', 'mailings', 'activations'], true)) go(['partners' => 'partner', 'deals' => 'deal', 'contracts' => 'contract', 'events' => 'event', 'invoices' => 'invoice', 'mailings' => 'mailing', 'activations' => 'activation'][$t], ['id' => $new]);
    $to = parse_url(post('then', 400));
    if (is_array($to) && !isset($to['host']) && ($to['path'] ?? '') === '/erp-sponsorships/') { header('Location: /erp-sponsorships/' . (isset($to['query']) ? '?' . $to['query'] : ''), true, 303); exit; }
}
/** To the Bin. What belongs only to it goes along, and comes back with it. */
const TRASH_WITH = ['contracts' => ['rights' => 'contract_id'], 'rights' => ['deliveries' => 'right_id'], 'deals' => ['deal_lines' => 'deal_id'], 'deliveries' => ['tasks' => 'delivery_id'], 'events' => ['guests' => 'event_id', 'allocations' => 'event_id', 'orders' => 'event_id'], 'partners' => ['contacts' => 'partner_id', 'contracts' => 'partner_id', 'deals' => 'partner_id', 'guests' => 'partner_id', 'allocations' => 'partner_id', 'orders' => 'partner_id', 'activations' => 'partner_id'], 'invoices' => ['payments' => 'invoice_id']];
function trash(string $t, int $id, string $at): void
{
    q("UPDATE {{$t}} SET gone = ? WHERE id = ? AND gone IS NULL", [$at, $id]);
    foreach (TRASH_WITH[$t] ?? [] as $c => $f) foreach (rows($c, "$f = ?", [$id]) as $r) trash($c, (int)$r['id'], $at);
}
function do_trash(): void
{
    $t = post('t', 30); $id = pid();
    if (!isset(SCHEMA[$t]) || in_array($t, ['users', 'activity'], true)) return;
    $r = need(one($t, $id));
    if ($t === 'invoices' && $r['status'] !== 'Draft') { flash('An invoice that was sent keeps its number, so it stays. Add a payment or edit it instead.', 'warn'); return; }
    trash($t, $id, date('Y-m-d H:i:s'));
    flash('Moved to the Bin. You can bring it back from there.');
    $to = ['partners' => 'partners', 'deals' => 'pipeline', 'contracts' => 'contracts', 'events' => 'events', 'invoices' => 'invoices', 'mailings' => 'mailings', 'activations' => 'reports', 'deliveries' => 'deliveries', 'assets' => 'inventory'][$t] ?? '';
    if ($to !== '') go($to);
}
function do_restore(): void
{
    $t = post('t', 30); if (!isset(SCHEMA[$t])) return;
    $at = val("SELECT gone FROM {{$t}} WHERE id = ?", [pid()]); $n = 0;
    if (!$at) return;
    foreach (SCHEMA as $k => $x) $n += q("UPDATE {{$k}} SET gone = NULL WHERE gone = ?", [$at])->rowCount();
    flash($n > 1 ? 'Brought back, with the ' . ($n - 1) . ' things that belong to it.' : 'Brought back.');
}

// ---------- Selling ----------
function do_deal_lines(): void
{
    $d = need(one('deals', pid())); $A = by_id('assets'); $keep = [];
    $in = function (string $k, int $i): string { return clean($_POST['l'][$k][$i] ?? '', 200); };
    foreach (array_slice(is_array($_POST['l']['asset_id'] ?? null) ? array_keys($_POST['l']['asset_id']) : [], 0, 60) as $i) {
        $a = $A[(int)$in('asset_id', $i)] ?? null; $name = $a ? $a['name'] : $in('name', $i);
        if ($name === '' || !empty($_POST['l']['off'][$i])) continue;
        $keep[] = ['deal_id' => $d['id'], 'asset_id' => $a['id'] ?? null, 'name' => $name, 'category' => $a['category'] ?? 'Branding', 'freq' => $a ? ($a['unit'] === 'season' ? 'season' : $a['unit']) : 'once', 'qty' => max(1, (int)num($in('qty', $i))), 'times' => max(1, (int)num($in('times', $i))), 'price' => max(0, num($in('price', $i))), 'demo' => $d['demo']];
    }
    q('UPDATE {deal_lines} SET gone = ? WHERE deal_id = ? AND gone IS NULL', [date('Y-m-d H:i:s'), $d['id']]);
    foreach ($keep as $k) put('deal_lines', $k);
    put('deals', ['discount' => max(0, num($_POST['discount'] ?? 0))], (int)$d['id']);
    flash('Proposal saved.');
}
function do_deal_stage(): void
{
    $d = need(one('deals', pid())); $s = post('stage', 20);
    if (!isset(STAGES[$s])) return;
    put('deals', ['stage' => $s, 'stage_at' => date('Y-m-d')], (int)$d['id']);
    if ($s !== $d['stage']) note((int)$d['partner_id'], 'deal', $d['title'] . ': ' . $d['stage'] . ' → ' . $s);
    if (post('quiet', 1) === '1') { header('Content-Type: application/json'); echo '{"ok":true}'; exit; }
}
function do_deal_contract(): void
{
    $d = need(one('deals', pid()));
    if ($d['contract_id'] && one('contracts', (int)$d['contract_id'])) go('contract', ['id' => $d['contract_id']]);
    $lines = deal_lines((int)$d['id']);
    if (!$lines) { flash('Add at least one line to the proposal first.', 'warn'); return; }
    [$a, $b] = season_days($d['season'] ?: season());
    $c = ['title' => $d['title'], 'partner_id' => $d['partner_id'], 'season' => $d['season'] ?: season(), 'start_on' => max($a, min($b, date('Y-m-d'))), 'end_on' => $b, 'value' => deal_value($d), 'notice' => 30, 'status' => 'Draft', 'deal_id' => $d['id'], 'token' => new_token(), 'demo' => $d['demo']];
    $id = put('contracts', $c); $R = []; $A = by_id('assets'); $all = 0;
    foreach ($lines as $l) $all += $l['price'] * $l['qty'] * $l['times'];
    foreach ($lines as $l) {
        $as = $A[(int)$l['asset_id']] ?? null; $v = $l['price'] * $l['qty'] * $l['times'];
        $R[] = $r = ['name' => $l['name'], 'contract_id' => $id, 'partner_id' => $d['partner_id'], 'asset_id' => $l['asset_id'], 'category' => $l['category'], 'freq' => $l['freq'], 'qty' => $l['qty'], 'times' => $l['times'], 'value' => round($all > 0 ? $v / $all * $c['value'] : 0, 2), 'owner_id' => $as['owner_id'] ?? $d['owner_id'], 'approval' => $as['approval'] ?? 0, 'clause' => '3.' . (count($R) + 1), 'demo' => $d['demo']];
        put('rights', $r);
    }
    put('contracts', ['body' => contract_text($c, $R)], $id);
    put('deals', ['contract_id' => $id], (int)$d['id']);
    flash('Contract made from the proposal. Read it, then send it for signing.');
    go('contract', ['id' => $id]);
}

// ---------- Contracts ----------
function do_contract_send(): void { $c = need(one('contracts', pid())); if ($c['status'] === 'Draft') { put('contracts', ['status' => 'Sent'], (int)$c['id']); note((int)$c['partner_id'], 'contract', 'Contract ready to sign: ' . $c['title']); } flash('The signing link is on. Send it with one of the buttons below.'); }
function do_contract_signed(): void
{
    $c = need(one('contracts', pid()));
    [$err] = save_upload('file', 'contract', (int)$c['id'], (int)$c['partner_id'], 'Signed copy');
    if ($err) { flash($err, 'err'); return; }
    $n = sign_contract((int)$c['id'], post('signer') ?: 'Signed on paper', '', '', 'Marked as signed by ' . me()['name']);
    flash('Signed. ' . n_of($n, 'delivery', 'deliveries') . ' planned for the season.');
}
function do_contract_text(): void { $c = need(one('contracts', pid())); if ($c['status'] === 'Signed') return; put('contracts', ['body' => contract_text($c, rows('rights', 'contract_id = ?', [$c['id']]))], (int)$c['id']); flash('The wording is fresh from the template and the rights below.'); }
function do_renewal(): void { $c = need(one('contracts', pid())); $s = post('renewal', 20); if (in_array($s, ['Not started', 'Talking', 'Offer sent', 'Renewed', 'Not renewing'], true)) put('contracts', ['renewal' => $s], (int)$c['id']); }
/** A deal for next season with the same rights, 10% up unless another figure is typed. */
function do_renew(): void
{
    $c = need(one('contracts', pid())); $up = 1 + max(-90, min(300, num($_POST['up'] ?? 10))) / 100; $next = season_of(date('Y-m-d', strtotime($c['end_on'] . ' +1 day')));
    if (!in_array($next, season_list(), true)) $next = season();
    $id = put('deals', ['title' => name_of('partners', $c['partner_id']) . ' ' . $next, 'partner_id' => $c['partner_id'], 'stage' => 'Proposal', 'season' => $next, 'close_on' => $c['end_on'], 'owner_id' => me()['id'], 'token' => new_token(), 'stage_at' => date('Y-m-d'), 'next_step' => 'Share the season report and this offer', 'intro' => 'Thank you for a great season together. Here is what we suggest for ' . $next . '.', 'demo' => $c['demo']]);
    foreach (rows('rights', 'contract_id = ?', [$c['id']]) as $r) { $u = max(1, (int)$r['qty']) * max(1, (int)$r['times']); put('deal_lines', ['deal_id' => $id, 'asset_id' => $r['asset_id'], 'name' => $r['name'], 'category' => $r['category'], 'freq' => $r['freq'], 'qty' => max(1, (int)$r['qty']), 'times' => max(1, (int)$r['times']), 'price' => round((float)$r['value'] / $u * $up, 2), 'demo' => $c['demo']]); }
    put('contracts', ['renewal' => 'Offer sent'], (int)$c['id']);
    flash('A renewal offer for ' . $next . ' is ready. Change anything before you share it.');
    go('deal', ['id' => $id]);
}
/** Rights approved in the contract reader. */
function do_reader_save(): void
{
    $j = json_decode(is_string($_POST['data'] ?? null) ? $_POST['data'] : '', true);
    $p = one('partners', pid('partner_id')); $new = post('new_partner');
    if (!is_array($j) || !is_array($j['rights'] ?? null) || !$j['rights']) { flash('No rights were ticked, so nothing was saved.', 'warn'); return; }
    if (!$p && $new === '') { flash('Choose the sponsor, or type a new one.', 'err'); return; }
    $a = post('start_on', 10); $b = post('end_on', 10);
    if (!real_date($a) || !real_date($b) || $a > $b) { flash('Check the start and end dates.', 'err'); return; }
    $partner = $p ? (int)$p['id'] : put('partners', ['name' => $new, 'tier' => 'Official', 'status' => 'Active', 'colour' => '#1f5fbf', 'token' => new_token(), 'portal_on' => 1, 'since' => $a, 'touched' => date('Y-m-d')]);
    by_id('partners', true);
    $id = put('contracts', ['title' => post('title') ?: name_of('partners', $partner) . ' ' . season_of($a), 'partner_id' => $partner, 'season' => season_of($a), 'start_on' => $a, 'end_on' => $b, 'value' => max(0, num($_POST['value'] ?? 0)), 'notice' => 30, 'status' => 'Draft', 'token' => new_token(), 'body' => post('text', 60000)]);
    [$err] = save_upload('file', 'contract', $id, $partner, 'The contract that was read');
    if ($err) flash($err, 'warn');
    foreach (array_slice($j['rights'], 0, 200) as $r) {
        if (!is_array($r) || clean($r['name'] ?? '') === '') continue;
        $as = one('assets', (int)(is_scalar($r['asset'] ?? 0) ? $r['asset'] : 0));
        put('rights', ['name' => clean($r['name']), 'contract_id' => $id, 'partner_id' => $partner, 'asset_id' => $as['id'] ?? null, 'category' => in_array($r['cat'] ?? '', CATS, true) ? $r['cat'] : 'Branding', 'freq' => isset(FREQS[$r['freq'] ?? '']) ? $r['freq'] : 'once', 'qty' => max(1, min(100000, (int)num($r['qty'] ?? 1))), 'times' => max(0, min(400, (int)num($r['times'] ?? 0))), 'value' => 0, 'owner_id' => $as['owner_id'] ?? me()['id'], 'approval' => empty($r['approval']) ? 0 : 1, 'clause' => clean($r['clause'] ?? '', 60), 'clause_text' => clean($r['text'] ?? '', 4000)]);
    }
    if (post('signed', 1) === '1') { $n = sign_contract($id, post('signer') ?: 'Signed on paper', '', '', 'Read in by ' . me()['name']); flash('Contract saved and ' . n_of($n, 'delivery', 'deliveries') . ' planned.'); }
    else flash('Contract saved as a draft.');
    go('contract', ['id' => $id]);
}

// ---------- Delivering ----------
function do_deliver(): void
{
    $d = need(one('deliveries', pid())); $id = (int)$d['id']; $up = [];
    if (isset($_POST['notes'])) $up['notes'] = post('notes', 4000);
    if (isset($_POST['reach'])) $up['reach'] = post('reach') === '' ? null : (int)max(0, min(2000000000, num($_POST['reach'])));
    if (isset($_POST['due']) && real_date(post('due', 10))) $up['due'] = post('due', 10);
    if (isset($_POST['owner_id']) && (!pid('owner_id') || one('users', pid('owner_id')))) $up['owner_id'] = pid('owner_id') ?: null;
    [$err, $f] = save_upload('file', 'proof', $id, (int)$d['partner_id'], post('caption'));
    $url = post('url', 250); $added = (bool)$f;
    if ($url !== '') { if (!preg_match('~^https?://~i', $url)) $url = 'https://' . $url; if (filter_var($url, FILTER_VALIDATE_URL)) { put('files', ['kind' => 'proof', 'ref_id' => $id, 'partner_id' => $d['partner_id'], 'name' => parse_url($url, PHP_URL_HOST) ?: 'Link', 'url' => $url, 'note' => post('caption'), 'by_id' => me()['id']]); $added = true; } else $err = $err ?: 'Check the link.'; }
    $to = post('status', 10);
    if ($to === 'Done' && $d['status'] !== 'Done') {
        if (in_array($d['approval'], ['Needed', 'Waiting', 'Changes'], true)) $err = $err ?: 'The sponsor has not approved the artwork yet. Get the approval first, or change the right so it doesn’t need one.';
        else { $up += ['status' => 'Done', 'done_at' => date('Y-m-d H:i:s'), 'done_by' => me()['id']]; note((int)$d['partner_id'], 'delivery', 'Delivered: ' . $d['title']); }
    } elseif ($to === 'To do' && $d['status'] === 'Done') $up += ['status' => 'To do', 'done_at' => null, 'done_by' => null];
    if ($up) put('deliveries', $up, $id);
    if ($err) flash($err, 'err');
    else flash(isset($up['done_at']) ? 'Done.' . ($added || files_of('proof', $id) ? ' The sponsor can see it on their page.' : ' Add a photo or link as proof when you can.') : ($added ? 'Proof added.' : 'Saved.'));
}
function do_approval_ask(): void
{
    $d = need(one('deliveries', pid()));
    [$err, $f] = save_upload('file', 'artwork', (int)$d['id'], (int)$d['partner_id'], post('caption'));
    if ($err || (!$f && !files_of('artwork', (int)$d['id']))) { flash($err ?: 'Add the artwork first: a PDF, JPG or PNG.', 'err'); return; }
    put('deliveries', ['approval' => 'Waiting'], (int)$d['id']);
    note((int)$d['partner_id'], 'approval', 'Artwork to approve: ' . $d['title']);
    flash('The artwork is on the sponsor’s page, waiting for their approval.');
}
function do_task_done(): void { $t = need(one('tasks', pid())); put('tasks', ['done_at' => $t['done_at'] ? null : date('Y-m-d H:i:s')], (int)$t['id']); }
function do_log_contact(): void { $p = need(one('partners', pid())); $k = post('kind', 20); $x = post('text', 220); if ($x === '') { flash('Write a few words about it.', 'warn'); return; } note((int)$p['id'], in_array($k, ['call', 'meeting', 'email', 'note'], true) ? $k : 'note', $x); put('partners', ['touched' => date('Y-m-d')], (int)$p['id']); flash('Added.'); }
function do_portal(): void { $p = need(one('partners', pid())); $w = post('what', 10); put('partners', $w === 'new' ? ['token' => new_token(), 'portal_on' => 1] : ['portal_on' => $w === 'on' ? 1 : 0], (int)$p['id']); flash($w === 'new' ? 'New link made. The old one no longer works.' : ($w === 'on' ? 'Their page is on.' : 'Their page is off. The link shows nothing.')); }

// ---------- Events and hospitality ----------
function do_guest_in(): void { $g = need(one('guests', pid())); $in = !$g['came_at']; put('guests', $in ? ['came_at' => date('Y-m-d H:i:s'), 'status' => 'Confirmed'] : ['came_at' => null], (int)$g['id']); }
function do_guest_seat(): void
{
    $g = need(one('guests', pid())); $t = one('tables', pid('table_id'));
    if ($t && (int)val("SELECT COUNT(*) FROM {guests} WHERE event_id = ? AND table_id = ? AND id <> ? AND gone IS NULL AND status <> 'Declined'", [$g['event_id'], $t['id'], $g['id']]) >= (int)$t['seats']) { flash($t['name'] . ' is full.', 'warn'); return; }
    put('guests', ['table_id' => $t['id'] ?? null], (int)$g['id']);
}
/** Keeps each sponsor's guests together, the biggest groups first. */
function do_auto_seat(): void
{
    $e = need(one('events', pid())); $free = [];
    foreach (rows('tables', '1', [], 'id') as $t) $free[(int)$t['id']] = (int)$t['seats'];
    foreach (q("SELECT table_id, COUNT(*) n FROM {guests} WHERE event_id = ? AND gone IS NULL AND status <> 'Declined' AND table_id IS NOT NULL GROUP BY table_id", [$e['id']]) as $x) if (isset($free[(int)$x['table_id']])) $free[(int)$x['table_id']] -= (int)$x['n'];
    $by = []; foreach (rows('guests', "event_id = ? AND status <> 'Declined' AND table_id IS NULL", [$e['id']]) as $g) $by[(int)$g['partner_id']][] = $g;
    uasort($by, function ($a, $b) { return count($b) <=> count($a); }); $n = 0; $left = 0;
    foreach ($by as $g) while ($g) {
        $fit = array_filter($free, function ($x) use ($g) { return $x >= count($g); });
        if ($fit) { asort($fit); $t = (int)key($fit); } else { arsort($free); $t = (int)key($free); if (!$free || $free[$t] < 1) { $left += count($g); break; } }
        for ($i = min(count($g), $free[$t]); $i > 0; $i--) { put('guests', ['table_id' => $t], (int)array_shift($g)['id']); $free[$t]--; $n++; }
    }
    flash(n_of($n, 'guest') . ' seated.' . ($left ? ' ' . n_of($left, 'guest') . ' still need a table: the room is full.' : ''), $left ? 'warn' : 'ok');
}
function do_order(): void { $o = need(one('orders', pid())); $s = post('status', 12); if (in_array($s, ['Requested', 'Confirmed', 'Cancelled'], true) && $o['status'] !== 'Invoiced') { put('orders', ['status' => $s], (int)$o['id']); note((int)$o['partner_id'], 'order', $s . ': ' . $o['qty'] . ' × ' . $o['name']); } }
function do_orders_invoice(): void
{
    $p = need(one('partners', pid('partner_id'))); $e = need(one('events', pid('event_id'))); $t = 0; $w = [];
    $list = rows('orders', "partner_id = ? AND event_id = ? AND status = 'Confirmed'", [$p['id'], $e['id']]);
    foreach ($list as $o) { $t += $o['qty'] * $o['price']; $w[] = $o['qty'] . ' × ' . $o['name']; }
    if (!$list) { flash('There are no confirmed extras to invoice.', 'warn'); return; }
    $id = put('invoices', ['partner_id' => $p['id'], 'title' => $e['name'] . ' extras', 'date' => date('Y-m-d'), 'due' => date('Y-m-d', strtotime('+15 days')), 'amount' => $t, 'gst' => '18', 'sac' => '998397', 'notes' => implode("\n", $w), 'no' => next_invoice_no(date('Y-m-d')), 'status' => 'Draft', 'demo' => $e['demo']]);
    foreach ($list as $o) put('orders', ['status' => 'Invoiced', 'invoice_id' => $id], (int)$o['id']);
    flash('Invoice made. Check it, then mark it as sent.'); go('invoice', ['id' => $id]);
}

// ---------- Money ----------
function do_invoice_plan(): void
{
    $c = need(one('contracts', pid())); $n = max(1, min(12, pid('parts'))); $first = real_date(post('first', 10)) ? post('first', 10) : date('Y-m-d'); $gap = max(1, min(12, pid('gap') ?: 1)); $left = (float)$c['value'];
    if ($left <= 0) { flash('Add the contract value first.', 'warn'); return; }
    if (rows('invoices', 'contract_id = ?', [$c['id']])) { flash('This contract already has invoices.', 'warn'); return; }
    for ($i = 1; $i <= $n; $i++) { $a = $i === $n ? $left : round((float)$c['value'] / $n, 2); $left = round($left - $a, 2); $d = date('Y-m-d', strtotime($first . ' +' . ($i - 1) * $gap . ' months')); put('invoices', ['partner_id' => $c['partner_id'], 'contract_id' => $c['id'], 'title' => $c['title'] . ($n > 1 ? " (part $i of $n)" : ''), 'date' => $d, 'due' => date('Y-m-d', strtotime($d . ' +15 days')), 'amount' => $a, 'gst' => '18', 'sac' => '998397', 'no' => next_invoice_no($d), 'status' => 'Draft', 'demo' => $c['demo']]); }
    flash(n_of($n, 'draft invoice') . ' made.');
}
function do_invoice_sent(): void { $i = need(one('invoices', pid())); put('invoices', ['status' => 'Sent'], (int)$i['id']); note((int)$i['partner_id'], 'invoice', 'Invoice ' . $i['no'] . ' sent'); flash('Marked as sent. It is on the sponsor’s page now.'); }
function do_invoice_reminded(): void { $i = need(one('invoices', pid())); put('invoices', ['reminded' => date('Y-m-d')], (int)$i['id']); note((int)$i['partner_id'], 'invoice', 'Reminded about ' . $i['no']); }
function do_pay(): void
{
    $i = need(one('invoices', pid())); $a = round(num($_POST['amount'] ?? 0), 2); $left = invoice_sums((int)$i['partner_id'])[(int)$i['id']]['left'];
    if ($i['status'] === 'Draft') { flash('Mark the invoice as sent first.', 'warn'); return; }
    if ($a <= 0 || $a > $left + 0.01) { flash('Type an amount up to ' . money($left) . '.', 'err'); return; }
    put('payments', ['invoice_id' => $i['id'], 'date' => real_date(post('date', 10)) ? post('date', 10) : date('Y-m-d'), 'amount' => $a, 'method' => post('method', 30), 'ref' => post('ref', 100), 'demo' => $i['demo']]);
    note((int)$i['partner_id'], 'payment', money($a) . ' received on ' . $i['no']); flash('Payment added.');
}
function do_mail_sent(): void { $m = need(one('mailings', pid())); $s = json_decode((string)$m['sent'], true) ?: []; $c = pid('contact'); if ($c) { $s[$c] = date('Y-m-d'); put('mailings', ['sent' => json_encode($s)], (int)$m['id']); } }
function do_match(): void { $p = need(one('partners', pid('partner_id'))); $r = ['partner_id' => $p['id'], 'title' => post('title') ?: 'Audience match']; foreach (['fans', 'customers', 'both_n', 'by_email', 'by_phone', 'new_n', 'new_fans'] as $k) $r[$k] = (int)max(0, min(2000000000, num($_POST[$k] ?? 0))); $r['spend'] = max(0, num($_POST['spend'] ?? 0)); if (!$r['fans'] || !$r['customers']) { flash('Choose both lists first.', 'warn'); return; } put('matches', $r); flash('Saved. Only the counts are kept, never the lists.'); }
function do_cue(): void { header('Content-Type: application/json; charset=utf-8'); echo json_encode(cue_answer(post('text', 500)), JSON_UNESCAPED_UNICODE); exit; }
function do_cue_do(): void { header('Content-Type: application/json; charset=utf-8'); echo json_encode(cue_do(post('job', 30), json_decode(is_string($_POST['args'] ?? null) ? $_POST['args'] : '', true) ?: []), JSON_UNESCAPED_UNICODE); exit; }

// ---------- People and settings ----------
function do_user_save(): void
{
    $id = pid(); $u = $id ? need(one('users', $id)) : null; $r = ['name' => post('name', 80), 'job' => post('job', 80), 'phone' => post('phone', 30)];
    if ($r['name'] === '') { flash('Add a name.', 'err'); return; }
    if (!$u || $u['role'] !== 'owner') $r['role'] = post('role', 10) === 'full' ? 'full' : 'guest';
    $name = mb_strtolower(preg_replace('/[^A-Za-z0-9._-]/', '', post('username', 40))); $pw = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    if ($name !== '' && (!$u || $u['role'] !== 'owner')) {
        if (val('SELECT id FROM {users} WHERE username = ? AND id <> ?', [$name, $id])) { flash('That username is taken.', 'err'); return; }
        $r['username'] = $name;
        if ($pw === '' && !($u['pass'] ?? '')) { flash('Give them a password of at least 10 characters.', 'err'); return; }
    }
    if ($pw !== '') { if (mb_strlen($pw) < 10) { flash('Use at least 10 characters for the password.', 'err'); return; } $r += ['pass' => password_hash($pw, PASSWORD_DEFAULT), 'pv' => new_token()]; }
    if (!$u) $r += ['active' => 1, 'pv' => new_token()];
    put('users', $r, $id); flash($u ? 'Saved.' : $r['name'] . ' added.');
}
function do_user_toggle(): void { $u = need(one('users', pid())); if ($u['role'] === 'owner') return; put('users', ['active' => $u['active'] ? 0 : 1, 'pv' => new_token()], (int)$u['id']); flash($u['active'] ? $u['name'] . ' can no longer sign in.' : $u['name'] . ' can sign in again.'); }
function do_my_password(): void
{
    $m = me(); $pw = is_string($_POST['password'] ?? null) ? $_POST['password'] : ''; $old = is_string($_POST['old'] ?? null) ? $_POST['old'] : '';
    if (throttled()) { flash('Too many attempts. Wait 15 minutes.', 'err'); return; }
    if (!password_verify($old, $m['pass'])) { attempt(false); flash('Your current password isn’t right.', 'err'); return; }
    if (mb_strlen($pw) < ($m['role'] === 'owner' ? 12 : 10)) { flash('Use at least ' . ($m['role'] === 'owner' ? 12 : 10) . ' characters.', 'err'); return; }
    $pv = new_token(); put('users', ['pass' => password_hash($pw, PASSWORD_DEFAULT), 'pv' => $pv], (int)$m['id']); $_SESSION['pv'] = $pv; flash('Password changed. Other devices are signed out.');
}
function do_settings(): void { foreach (['company' => 160, 'address' => 500, 'gstin' => 20, 'pan' => 12, 'state' => 60, 'email' => 120, 'phone' => 30, 'bank' => 600, 'terms' => 2000, 'template' => 20000, 'thanks' => 300] as $k => $n) if (isset($_POST[$k])) setting($k, '', post($k, $n)); flash('Settings saved.'); }
function do_demo_clear(): void
{
    if (mb_strtoupper(post('sure', 20)) !== 'CLEAR') { flash('Type CLEAR to remove the dummy data.', 'warn'); return; }
    $n = 0; foreach (SCHEMA as $t => $x) $n += q("DELETE FROM {{$t}} WHERE demo = 1")->rowCount();
    setting('demo', '', '0'); flash('Dummy data removed: ' . $n . ' records. Your own sponsors and their records are still here.');
}
function do_demo_load(): void { if ((int)val('SELECT COUNT(*) FROM {partners} WHERE demo = 1')) { flash('The dummy data is already here.', 'warn'); return; } seed_demo(); flash('Dummy data loaded.'); }
/** Sponsors, contacts, inventory or events from a CSV. The first row holds the column names. */
function do_import(): void
{
    $t = post('t', 20); $f = $_FILES['file'] ?? null;
    if (!in_array($t, ['partners', 'contacts', 'assets', 'events', 'guests'], true) || !is_array($f) || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || $f['size'] > 3145728) { flash('Choose a CSV file up to 3 MB.', 'err'); return; }
    $h = fopen($f['tmp_name'], 'r'); $head = fgetcsv($h, 0, ',', '"', '\\') ?: []; $map = []; $n = 0; $skip = 0;
    $norm = function ($s) { return preg_replace('/[^a-z0-9]/', '', mb_strtolower(preg_replace('/\(.*?\)/', '', (string)$s))); };
    foreach ($head as $i => $c) foreach (SCHEMA[$t][2] as $k => $d) if ($d[0][0] !== '_' && in_array($norm($c), [$norm($k), $norm($d[1]), $norm(str_replace('_id', '', $k))], true)) $map[$i] = $k;
    if (!in_array('name', $map, true)) { flash('The first row needs a column called “Name”. Download a sample from this page to see the layout.', 'err'); fclose($h); return; }
    while (($row = fgetcsv($h, 0, ',', '"', '\\')) !== false && $n < 2000) {
        $r = []; $bad = false;
        foreach ($map as $i => $k) {
            $d = SCHEMA[$t][2][$k]; $v = clean($row[$i] ?? '', $d[0] === 'long' ? 4000 : 250);
            if ($d[0] === 'ref') { $x = $v === '' ? null : val("SELECT id FROM {{$d[2]}} WHERE " . (NAME_OF[$d[2]] ?? 'name') . ' = ? AND gone IS NULL', [$v]); if (!$x && $v !== '' && $d[2] === 'partners') $x = put('partners', ['name' => $v, 'tier' => 'Prospect', 'status' => 'Prospect', 'token' => new_token(), 'colour' => '#5f5951']); $v = $x ?: null; }
            elseif ($d[0] === 'date') { $ts = $v === '' ? false : strtotime(str_replace('/', '-', $v)); $v = $ts ? date('Y-m-d', $ts) : null; }
            elseif ($d[0] === 'num') $v = $v === '' ? null : (int)num($v);
            elseif ($d[0] === 'money') $v = $v === '' ? null : num($v);
            elseif ($d[0] === 'bool') $v = preg_match('/^(1|y|yes|true)$/i', $v) ? 1 : 0;
            elseif ($d[0] === 'pick') { $l = array_keys($d[2]) === range(0, count($d[2]) - 1) ? $d[2] : array_keys($d[2]); $hit = array_values(array_filter($l, function ($x) use ($v) { return strcasecmp((string)$x, $v) === 0; })); $v = $hit[0] ?? (end($d) === 'blank' ? '' : $l[0]); }
            if (is_req($d) && ($v === '' || $v === null)) $bad = true;
            $r[$k] = $v;
        }
        foreach (SCHEMA[$t][2] as $k => $d) if ($d[0][0] !== '_' && is_req($d) && !isset($r[$k])) $bad = true;
        if ($bad || val("SELECT id FROM {{$t}} WHERE name = ? AND gone IS NULL" . ($t === 'contacts' ? ' AND partner_id = ' . (int)$r['partner_id'] : '') . ($t === 'guests' ? ' AND event_id = ' . (int)$r['event_id'] : ''), [$r['name']])) { $skip++; continue; }
        if ($t === 'partners') $r += ['token' => new_token(), 'portal_on' => 1, 'tier' => 'Prospect', 'status' => 'Prospect', 'colour' => '#5f5951'];
        if ($t === 'guests') $r += ['code' => strtoupper(bin2hex(random_bytes(4))), 'status' => 'Invited'];
        put($t, $r); $n++;
    }
    fclose($h); flash("$n added." . ($skip ? " $skip skipped: already here, or a needed column was empty." : ''));
}

// ---------- On the sponsor's own page ----------
function portal_partner(): array
{
    $k = get('k', 40);
    $p = preg_match('/^[0-9a-f]{32}$/', $k) ? (q('SELECT * FROM {partners} WHERE token = ? AND portal_on = 1 AND gone IS NULL', [$k])->fetch() ?: null) : null;
    if (!$p) { http_response_code(404); plain('This link isn’t open', 'Ask your contact at Circulr for a new link.'); exit; }
    return $p;
}
function portal_event(array $p): array
{
    $e = one('events', pid('event_id'));
    if (!$e || !val('SELECT COUNT(*) FROM {allocations} WHERE partner_id = ? AND event_id = ? AND gone IS NULL', [$p['id'], $e['id']])) { flash('That event isn’t open for you.', 'err'); back('portal', ['k' => $p['token']]); }
    return $e;
}
function do_p_guest(): void
{
    $p = portal_partner(); $e = portal_event($p); $id = pid();
    if (time() > guests_close($e)) { flash('Guest names for this event are closed. Message us and we’ll help.', 'warn'); return; }
    $g = $id ? one('guests', $id) : null;
    if ($id && (!$g || (int)$g['partner_id'] !== (int)$p['id'] || (int)$g['event_id'] !== (int)$e['id'])) { flash('That guest isn’t on your list.', 'err'); return; }
    $seats = (int)val('SELECT SUM(seats) FROM {allocations} WHERE partner_id = ? AND event_id = ? AND gone IS NULL', [$p['id'], $e['id']]);
    if (!$g && (int)val("SELECT COUNT(*) FROM {guests} WHERE partner_id = ? AND event_id = ? AND gone IS NULL AND status <> 'Declined'", [$p['id'], $e['id']]) >= $seats) { flash('All your seats have a name. Change one, or ask us for more seats.', 'warn'); return; }
    $r = ['name' => post('name', 80), 'company' => post('company', 80), 'title' => post('title', 80), 'email' => post('email', 120), 'phone' => post('phone', 30), 'diet' => in_array(post('diet'), DIETS, true) ? post('diet') : DIETS[0], 'allergy' => post('allergy', 120)];
    if ($r['name'] === '' || ($r['email'] !== '' && !filter_var($r['email'], FILTER_VALIDATE_EMAIL))) { flash($r['name'] === '' ? 'Add the guest’s name.' : 'Check the email address.', 'err'); return; }
    put('guests', $r + ($g ? [] : ['partner_id' => $p['id'], 'event_id' => $e['id'], 'status' => 'Confirmed', 'code' => strtoupper(bin2hex(random_bytes(4))), 'demo' => $e['demo']]), $id);
    note((int)$p['id'], 'portal', ($g ? 'Changed guest ' : 'Added guest ') . $r['name'] . ' for ' . $e['name'], $p['name'], (int)$p['demo']);
    flash($g ? 'Guest changed.' : $r['name'] . ' is on the list.');
}
function do_p_decline(): void { $p = portal_partner(); $e = portal_event($p); $g = one('guests', pid()); if ($g && (int)$g['partner_id'] === (int)$p['id'] && (int)$g['event_id'] === (int)$e['id'] && time() <= guests_close($e)) { put('guests', ['status' => 'Declined', 'table_id' => null], (int)$g['id']); note((int)$p['id'], 'portal', 'Took ' . $g['name'] . ' off for ' . $e['name'], $p['name'], (int)$p['demo']); flash('The seat is free for someone else.'); } }
function do_p_basket(): void
{
    $p = portal_partner(); $e = portal_event($p); $x = one('extras', pid('extra_id')); $n = max(1, min(50, pid('qty') ?: 1));
    if (!$x) return;
    if ((int)val("SELECT COALESCE(SUM(qty), 0) FROM {orders} WHERE extra_id = ? AND event_id = ? AND gone IS NULL AND status NOT IN ('Cancelled', 'Basket')", [$x['id'], $e['id']]) + $n > (int)$x['stock']) { flash('There aren’t that many left for this event.', 'warn'); return; }
    put('orders', ['partner_id' => $p['id'], 'event_id' => $e['id'], 'extra_id' => $x['id'], 'name' => $x['name'], 'qty' => $n, 'price' => $x['price'], 'status' => 'Basket', 'demo' => $p['demo']]);
    note((int)$p['id'], 'portal', 'Added ' . $n . ' × ' . $x['name'] . ' to the basket for ' . $e['name'], $p['name'], (int)$p['demo']); flash('In your basket. Send it when you’re ready.');
}
function do_p_drop(): void { $p = portal_partner(); $o = one('orders', pid()); if ($o && (int)$o['partner_id'] === (int)$p['id'] && $o['status'] === 'Basket') { put('orders', ['status' => 'Cancelled'], (int)$o['id']); note((int)$p['id'], 'portal', 'Took ' . $o['name'] . ' out of the basket', $p['name'], (int)$p['demo']); } }
function do_p_order(): void { $p = portal_partner(); $e = portal_event($p); $n = q("UPDATE {orders} SET status = 'Requested' WHERE partner_id = ? AND event_id = ? AND status = 'Basket' AND gone IS NULL", [$p['id'], $e['id']])->rowCount(); if ($n) { note((int)$p['id'], 'portal', 'Asked for extras for ' . $e['name'], $p['name'], (int)$p['demo']); flash('Sent. We’ll confirm it and add it to your invoice.'); } }
function do_p_approve(): void
{
    $p = portal_partner(); $d = one('deliveries', pid()); $yes = post('yes', 1) === '1'; $why = post('note', 250);
    if (!$d || (int)$d['partner_id'] !== (int)$p['id'] || $d['approval'] !== 'Waiting') return;
    if (!$yes && $why === '') { flash('Tell us what to change.', 'err'); return; }
    put('deliveries', ['approval' => $yes ? 'Approved' : 'Changes', 'approval_note' => $why], (int)$d['id']);
    note((int)$p['id'], 'portal', ($yes ? 'Approved the artwork: ' : 'Asked for changes: ') . $d['title'], $p['name'], (int)$p['demo']); flash($yes ? 'Approved. Thank you.' : 'Thanks. We’ll send a new version.');
}
function do_p_answer(): void
{
    $d = preg_match('/^[0-9a-f]{32}$/', get('k', 40)) ? q('SELECT * FROM {deals} WHERE token = ? AND gone IS NULL', [get('k', 40)])->fetch() : null;
    if (!$d || !in_array($d['stage'], ['Proposal', 'Negotiation'], true)) return;
    $yes = post('yes', 1) === '1'; $who = post('who', 80) ?: 'The sponsor'; $t = post('note', 200);
    put('deals', ['answer' => ($yes ? 'Said yes' : 'Wants to talk') . ($t !== '' ? ': ' . $t : ''), 'stage' => 'Negotiation', 'stage_at' => date('Y-m-d')], (int)$d['id']);
    note((int)$d['partner_id'], 'portal', $who . ($yes ? ' said yes to ' : ' wants to talk about ') . $d['title'], $who, (int)$d['demo']); flash($yes ? 'Thank you. We’ll send the contract next.' : 'Thank you. We’ll call you.');
}
function do_p_sign(): void
{
    $c = preg_match('/^[0-9a-f]{32}$/', get('k', 40)) ? q("SELECT * FROM {contracts} WHERE token = ? AND status = 'Sent' AND gone IS NULL", [get('k', 40)])->fetch() : null;
    if (!$c) return;
    $n = post('signer', 80); $img = is_string($_POST['sign_img'] ?? null) ? $_POST['sign_img'] : '';
    if ($n === '' || empty($_POST['agree'])) { flash('Type your full name and tick the box to sign.', 'err'); return; }
    if ($img !== '' && (strlen($img) > 200000 || !preg_match('~^data:image/png;base64,[A-Za-z0-9+/=]+$~D', $img) || strncmp((string)base64_decode(substr($img, 22)), "\x89PNG", 4) !== 0)) $img = '';
    sign_contract((int)$c['id'], $n, post('signer_title', 80), $img, 'Signed online on ' . date('j M Y, H:i') . ' IST. Text fingerprint ' . substr(hash('sha256', (string)$c['body']), 0, 16));
    flash('Signed. Thank you.');
}
function do_file_add(): void { $p = need(one('partners', pid())); [$e, $f] = save_upload('file', 'partner', (int)$p['id'], (int)$p['id'], post('caption')); flash($e ?: ($f ? 'File added.' : 'Choose a file first.'), $f ? 'ok' : 'err'); }
function do_lead(): void { $g = need(one('guests', pid())); $s = post('lead', 20); if (in_array($s, ['New', 'Called', 'Meeting', 'Not now'], true)) put('guests', ['lead' => $s], (int)$g['id']); }
/** A guest's company becomes a prospect with a deal of its own. */
function do_lead_deal(): void
{
    $g = need(one('guests', pid())); if ($g['company'] === '') { flash('Add the guest’s company first.', 'warn'); return; }
    $p = (int)val('SELECT id FROM {partners} WHERE name = ? AND gone IS NULL', [$g['company']]) ?: put('partners', ['name' => $g['company'], 'tier' => 'Prospect', 'status' => 'Prospect', 'colour' => '#5f5951', 'token' => new_token(), 'portal_on' => 0, 'owner_id' => me()['id'], 'touched' => date('Y-m-d'), 'demo' => $g['demo']]);
    if (!val('SELECT id FROM {contacts} WHERE partner_id = ? AND name = ? AND gone IS NULL', [$p, $g['name']])) put('contacts', ['name' => $g['name'], 'partner_id' => $p, 'title' => $g['title'], 'email' => $g['email'], 'phone' => $g['phone'], 'segment' => 'VIP guest', 'main' => 1, 'demo' => $g['demo']]);
    $d = put('deals', ['title' => $g['company'] . ' ' . season(), 'partner_id' => $p, 'stage' => 'Lead', 'season' => season(), 'owner_id' => me()['id'], 'token' => new_token(), 'stage_at' => date('Y-m-d'), 'next_step' => 'Follow up: came as a guest to ' . name_of('events', $g['event_id']), 'demo' => $g['demo']]);
    put('guests', ['lead' => 'Deal'], (int)$g['id']); by_id('partners', true); flash('New deal started from this guest.'); go('deal', ['id' => $d]);
}
