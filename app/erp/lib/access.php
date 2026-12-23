<?php
/*
 * Who may do what. The owner may do everything. Everyone else gets only what the owner ticked for them.
 * access_needs() is the one list of what each page and button needs. erp_main() checks it before any page
 * runs, and team_html() uses the same list to leave out links and buttons a person can't use.
 * Anything not listed there is for the owner only.
 */

const ACCESS_OPS = ['view' => 'View', 'add' => 'Add', 'edit' => 'Edit', 'delete' => 'Delete'];
// area => [name, what it covers, what can be allowed]
const ACCESS_AREAS = [
    'dashboard' => ['Dashboard & profit', 'Totals for the whole business: sales, costs, bank and cash, and profit by show and artist', ['view']],
    'deals' => ['Deals, calendar & quotes', 'With fees, margins, contracts and campaign steps. Deals from Outreach stay hidden', ['view', 'add', 'edit', 'delete']],
    'invoices' => ['Sales invoices', 'With their payments, reminders, and credit and debit notes', ['view', 'add', 'edit', 'delete']],
    'bills' => ['Purchase bills', 'With their payments, commission and notes', ['view', 'add', 'edit', 'delete']],
    'vouchers' => ['Event vouchers', 'Vouchers and events', ['view', 'add', 'edit', 'delete']],
    'commissions' => ['Commission', 'The list only. Commission is set on purchase bills', ['view']],
    'expenses' => ['Expenses', '', ['view', 'add', 'edit', 'delete']],
    'cash' => ['Cash book', 'Lists all cash in and out, from every section', ['view', 'add', 'edit', 'delete']],
    'bank' => ['Bank statement', 'Shows every bank transaction. Add: upload. Edit: match, save and ignore lines', ['view', 'add', 'edit', 'delete']],
    'products' => ['Artists & services', 'With the usual fees you typed for them', ['view', 'add', 'edit']],
    'parties' => ['Clients & vendors', 'Their statements also need sales invoices or purchase bills', ['view', 'add', 'edit', 'delete']],
    'bookings' => ['Website bookings', 'Edit: change the status', ['view', 'edit']],
    'visitors' => ['Website visitors', 'Visitor counts for the public website', ['view']],
    'reports' => ['GST & TDS reports', 'Sales and purchases for the whole business', ['view']],
];

/** The signed-in team member, or null for the owner (and before sign-in). */
function erp_user(): ?array
{
    static $u = false;
    if ($u === false) {
        $u = null;
        if (!empty($_SESSION['staff'])) {
            $u = db()->prepare('SELECT * FROM erp_users WHERE id = ?');
            $u->execute([(int)$_SESSION['staff']]);
            $u = $u->fetch() ?: null;
            if ($u) $u['can'] = access_clean(json_decode($u['perms'], true));
        }
    }
    return $u;
}

/** Keeps only real areas and rights. Adding, editing or deleting always includes viewing. */
function access_clean($in): array
{
    $out = [];
    foreach (ACCESS_AREAS as $a => $x) {
        $got = is_array($in) && is_array($in[$a] ?? null) ? array_values(array_intersect($x[2], array_filter($in[$a], 'is_string'))) : [];
        if ($got && !in_array('view', $got, true)) array_unshift($got, 'view');
        if ($got) $out[$a] = $got;
    }
    return $out;
}

/** May this person do it? "a|b" means either one is enough. */
function can(string $area, string $op = 'view'): bool
{
    if (empty($_SESSION['staff'])) return ($_SESSION['uid'] ?? 0) === 1;
    $u = erp_user();
    if (!$u || !$u['active']) return false;
    foreach (explode('|', $area) as $a) if (array_intersect(explode('|', $op), $u['can'][$a] ?? [])) return true;
    return false;
}

function access_ok(?array $needs): bool
{
    if (empty($_SESSION['staff'])) return true;
    if ($needs === null) return false;
    foreach ($needs as $n) if (!can($n[0], $n[1])) return false;
    return true;
}

/** 'invoices' for a sales invoice, 'bills' for a purchase bill, '' when it doesn't exist. */
function access_doc(int $id, bool $note = false): string
{
    static $map = [];
    $t = $note ? 'n' : 'i';
    if (!isset($map[$t])) $map[$t] = q($note ? 'SELECT n.id, i.kind FROM erp_notes n JOIN erp_invoices i ON i.id = n.invoice_id' : 'SELECT id, kind FROM erp_invoices')->fetchAll(PDO::FETCH_KEY_PAIR);
    return isset($map[$t][$id]) ? ($map[$t][$id] === 'sale' ? 'invoices' : 'bills') : '';
}

/** The area an agreement belongs to. */
function access_contract(int $id): string
{
    return $id && q('SELECT invoice_id FROM erp_contracts WHERE id = ?', [$id])->fetchColumn() ? 'invoices' : 'deals';
}

/**
 * What a page (GET) or button (POST) needs: a list of [area, right], all of them required.
 * [] = anyone signed in. null = the owner only.
 */
function access_needs(string $route, array $get, ?array $post = null): ?array
{
    $id = max(0, (int)(is_scalar($get['id'] ?? 0) ? $get['id'] ?? 0 : 0));
    $isPost = $post !== null;
    $act = $isPost ? clean_text($post['act'] ?? '') : '';
    $kindArea = ($get['kind'] ?? '') === 'purchase' ? 'bills' : 'invoices';
    // One record on its own page: open it, add one, change it, or delete it
    $record = function (string $area, bool $exists) use ($isPost, $act): array {
        if (!$exists) return [[$area, 'add']];
        return [[$area, !$isPost ? 'view' : ($act === 'delete' ? 'delete' : 'edit')]];
    };
    if (strpos($route, 'outreach') === 0) return null; // the owner only, always
    switch ($route) {
        case 'logout': case 'security': return [];
        case 'dashboard': case 'commissions': case 'reports': case 'visitors': case 'invoices': case 'bills': case 'expenses': case 'parties': case 'events':
            return $isPost ? null : [[$route === 'events' ? 'vouchers' : $route, 'view']];
        case 'deals': case 'quotes': case 'quote_print': return $isPost && $route !== 'deals' ? null : [['deals', $isPost ? 'edit' : 'view']];
        case 'calendar': return [['deals', !$isPost ? 'view' : ($act === 'unblock' ? 'delete' : 'add')]];
        case 'deal': return [['deals', !$isPost ? 'view' : ($act === 'delete' ? 'delete' : 'edit')]];
        case 'deal_edit': case 'quote_edit': return $record('deals', $id > 0);
        case 'contract': case 'contract_print':
            if ($isPost && $route === 'contract_print') return null;
            // One made with an invoice goes with the invoices, the rest with the deals
            if ($id) return $record(access_contract($id), true);
            return !empty($get['invoice']) ? [['invoices', 'edit']] : [['deals', 'add']];
        case 'agreement_text': return [['invoices', 'add|edit']];
        case 'quote':
            if ($act === 'invoice') return [['deals', 'edit'], ['invoices', 'add']];
            return [['deals', !$isPost ? 'view' : ($act === 'delete' ? 'delete' : 'edit')]];
        case 'docfile': return $isPost ? null : [[($get['k'] ?? '') === 'tds' ? 'reports' : access_contract($id), 'view']];
        case 'reminders': return $isPost ? null : [['invoices', 'view']];
        case 'reminder': return [['invoices', $isPost ? 'edit' : 'view']];
        case 'party': return $isPost ? null : [['parties', 'view']];
        case 'statement': return $isPost ? null : [['parties', 'view'], ['invoices|bills', 'view']];
        case 'artist': return $isPost ? null : [['products', 'view']];
        case 'profit': return $isPost ? null : [['dashboard', 'view']];
        case 'tds':
            if (!$isPost) return [['reports', 'view']];
            if ($act === 'deposit') return [['bills', 'edit']];
            $side = $post['side'] ?? ''; // whose certificate it is
            $n = $side === 'in' ? [['invoices', 'edit']] : ($side === 'out' ? [['bills', 'edit']] : [['invoices|bills', 'edit']]);
            return array_merge([['reports', 'view']], $n);
        case 'bookings': return [['bookings', $isPost ? 'edit' : 'view']];
        case 'signature': return $isPost ? null : [['invoices|bills|vouchers|deals', 'view']]; // quotes and agreements print it too
        case 'gstcert': return $isPost ? null : [['parties', 'view']];
        case 'notes': return $isPost ? null : [[$kindArea, 'view']];
        case 'invoice_print': return $isPost ? null : [['invoices', 'view']];
        case 'voucher_print': return [['vouchers', 'view']];
        case 'note_print': return $isPost ? null : [[access_doc($id, true) ?: 'invoices|bills', 'view']];
        case 'invoicefile':
            if ($isPost) return null;
            $k = $get['k'] ?? '';
            return [[$k === 'expense' ? 'expenses' : (access_doc($id, $k === 'note') ?: 'invoices|bills'), 'view']];
        case 'invoice_import': return [[($get['kind'] ?? '') === 'expense' ? 'expenses' : $kindArea, 'add']];
        case 'invoice':
            $area = access_doc($id);
            if ($area === '') return [['invoices|bills', 'view']]; // the page says it doesn't exist
            if (!$isPost) return [[$area, 'view']];
            if ($act === 'issue') return [[$area, 'add|edit']];
            return [[$area, $act === 'delete' || $act === 'unpay' ? 'delete' : 'edit']];
        case 'invoice_edit':
            $area = access_doc($id);
            return $area === '' ? [[$kindArea, 'add']] : [[$area, 'edit']];
        case 'note_edit':
            if ($id) return $record(access_doc($id, true) ?: 'invoices|bills', true);
            $of = (int)(is_scalar($get['invoice'] ?? 0) ? $get['invoice'] ?? 0 : 0);
            return [[($of ? access_doc($of) : '') ?: $kindArea, 'add']];
        case 'expense_edit': return $record('expenses', $id > 0);
        case 'event_edit': return $record('vouchers', $id > 0);
        case 'voucher_edit':
            $n = $record('vouchers', $id > 0);
            if ($isPost && ($post['event_id'] ?? '') === 'new') $n[] = ['vouchers', 'add'];
            return $n;
        // These two save a new one when the number in the address isn't theirs
        case 'party_edit': return $record('parties', $id > 0 && (!$isPost || access_exists('erp_parties', $id)));
        case 'product_edit': return $record('products', $id > 0 && (!$isPost || access_exists('erp_products', $id)));
        case 'products':
            return [['products', !$isPost ? 'view' : ($act === 'import' ? 'add' : 'edit')]];
        case 'vouchers':
            return [['vouchers', !$isPost || $act === '' ? 'view' : ($act === 'delete' ? 'delete' : 'edit')]];
        case 'cash':
            if (!$isPost) return [['cash', 'view']];
            if ($act === 'delete') return [['cash', 'delete']];
            return [['cash', $act === 'save' && !($id && access_exists('erp_cash', $id)) ? 'add' : 'edit']];
        case 'bank':
            if (!$isPost) return [['bank', 'view']];
            if ($act === 'upload') return [['bank', 'add']];
            $n = [];
            if ($act === 'remove') $n[] = ['bank', 'delete'];
            if ($act === 'event') $n[] = ['vouchers', 'add'];
            if ($act !== 'remove' || isset($post['undo']) || isset($post['split'])) $n[] = ['bank', 'edit'];
            return $n;
    }
    return null;
}

function access_exists(string $table, int $id): bool
{
    static $seen = [];
    $k = $table . $id;
    if (!isset($seen[$k])) $seen[$k] = (bool)q('SELECT COUNT(*) FROM ' . $table . ' WHERE id = ?', [$id])->fetchColumn();
    return $seen[$k];
}

/** The first page this person may open. */
function home_route(): string
{
    foreach (array_keys(ERP_NAV) as $r) if (access_ok(access_needs($r, []))) return $r;
    return 'security';
}

function access_denied(string $route): void
{
    $msg = 'You don’t have access to do that. Ask the owner if you need it.';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($route === 'invoice_import' || ($route === 'bank' && in_array(post('act'), ['upload', 'event', 'ignore', 'unignore'], true)))) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
        return;
    }
    http_response_code(403);
    bare_start('No access');
    echo '<div class="card narrow stack"><h1>No access</h1><p>' . h($msg) . '</p><p>' . btn(url(home_route()), 'Back to the ERP', true) . '</p></div>';
    bare_end();
}

// ---------- the page as a team member sees it ----------

function html_attr(string $tag, string $name): ?string
{
    return preg_match('/\s' . $name . '="([^"]*)"/', $tag, $m) ? html_entity_decode($m[1], ENT_QUOTES, 'UTF-8') : null;
}

/** The route and query of an ERP address, or null for any other link. */
function html_route(string $href): ?array
{
    if (strncmp($href, '/erp/?', 6) !== 0) return null;
    parse_str((string)parse_url($href, PHP_URL_QUERY), $g);
    return isset($g['p']) && is_string($g['p']) ? [$g['p'], $g] : null;
}

/**
 * Leaves out links and buttons this person can't use, and locks forms they may only look at.
 * This is for tidiness: the server refuses those actions whatever the page shows.
 */
function team_html(string $html): string
{
    if (stripos(substr($html, 0, 40), '<!doctype html') === false) return $html; // a CSV, a file or JSON
    $route = is_string($_GET['p'] ?? null) ? $_GET['p'] : '';
    $locked = false;
    $out = '';
    $at = 0;
    while (($a = strpos($html, '<form', $at)) !== false && ($b = strpos($html, '</form>', $a)) !== false) {
        $out .= substr($html, $at, $a - $at);
        $form = substr($html, $a, $b + 7 - $a);
        $at = $b + 7;
        $tag = substr($form, 0, strpos($form, '>') + 1);
        if (html_attr($tag, 'method') !== 'post') { $out .= $form; continue; }
        [$r, $g] = html_route((string)html_attr($tag, 'action')) ?: [$route, $_GET];
        $ok = function (array $p) use ($r, $g): bool { return access_ok(access_needs($r, $g, $p)); };
        if (preg_match('/<input type="hidden" name="act" value="([^"]*)">/', $form, $m)) {
            if ($ok(['act' => $m[1]])) $out .= $form;
            continue;
        }
        $base = $ok([]);
        $form = preg_replace_callback('~<button\b[^>]*>.*?</button>~s', function ($m) use ($ok, $base) {
            $n = html_attr($m[0], 'name');
            if (in_array($n, ['act', 'undo', 'split'], true)) return $ok([$n => (string)html_attr($m[0], 'value')]) ? $m[0] : '';
            return $base || html_attr($m[0], 'formaction') !== null || html_attr($m[0], 'type') !== 'submit' ? $m[0] : '';
        }, $form) ?? $form;
        if (!$base) {
            $form = preg_replace('/<(input|select|textarea)(?=[\s>])(?![^>]*type="hidden")/', '<$1 disabled', $form) ?? $form;
            $form = preg_replace('/<button(?=[^>]*type="button")/', '<button disabled', $form) ?? $form;
            $form = '<form data-ro' . substr($form, 5);
            $locked = true;
        }
        $out .= $form;
    }
    $html = $out . substr($html, $at);
    $html = preg_replace_callback('~<a\b[^>]*>(.*?)</a>~s', function ($m) {
        $to = html_route((string)html_attr($m[0], 'href'));
        if (!$to) return $m[0];
        $text = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES, 'UTF-8'));
        if (access_ok(access_needs($to[0], $to[1]))) {
            return $text === 'Edit' && !access_ok(access_needs($to[0], $to[1], [])) ? str_replace('Edit', 'Open', $m[0]) : $m[0];
        }
        $button = preg_match('/\b(btn|bar-btn|pill|btn-link)\b/', (string)html_attr($m[0], 'class'));
        return $button || preg_match('/^(\+|Edit|Duplicate|Print|View all|Make |Create one|Add one)|→$/u', $text) ? "\x01" : $m[1];
    }, $html) ?? $html;
    $html = preg_replace('/\s*\x01\.?/', '', $html) ?? $html;
    if ($locked && substr($route, -5) === '_edit') {
        $html = preg_replace('~<h1>Edit (.)~u', '<h1>$1', $html, 1) ?? $html;
        $html = str_replace('<main class="main">', '<main class="main"><div class="flash info" role="status">You can look at this, but not change it.</div>', $html);
    }
    return $html;
}
