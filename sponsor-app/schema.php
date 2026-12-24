<?php
declare(strict_types=1);
/*
 * Every table, and the form that edits it. db_ready() makes the tables from this list and adds columns that are new.
 * field => [type, label, extra]. Types: text long num money date time email phone url bool pick ref. A type that starts
 * with "_" is stored but never on a form. pick: extra is the list. ref: extra is the table.
 */
const SPO_VERSION = 1;
const STAGES = ['Lead' => 10, 'Contacted' => 25, 'Proposal' => 50, 'Negotiation' => 75, 'Won' => 100, 'Lost' => 0];
const OPEN_STAGES = ['Lead', 'Contacted', 'Proposal', 'Negotiation'];
const TIERS = ['Title', 'Principal', 'Official', 'Supplier', 'Prospect'];
const CATS = ['Branding', 'Digital', 'Activation', 'Hospitality', 'Naming', 'Content'];
const FREQS = ['event' => 'Every event', 'month' => 'Every month', 'season' => 'Once a season', 'once' => 'One time'];
const EVENT_TYPES = ['Watch party', 'Trivia night', 'Comedy show', 'Concert', 'Game night', 'Sponsor dinner'];
const DIETS = ['No preference', 'Veg', 'Non-veg', 'Jain', 'Vegan', 'Egg only'];
const SEGMENTS = ['Decision maker', 'Marketing', 'Finance', 'Agency', 'VIP guest'];
const CAT_COLOURS = ['Branding' => '#ec5100', 'Digital' => '#1f5fbf', 'Activation' => '#8a3ffc', 'Hospitality' => '#0f7b5f', 'Naming' => '#b3261e', 'Content' => '#8a6100'];

const SCHEMA = [
    'partners' => ['Sponsor', 'Sponsors', [
        'name' => ['text', 'Company name', 'req'], 'tier' => ['pick', 'Tier', TIERS], 'category' => ['text', 'Industry'], 'status' => ['pick', 'Status', ['Active', 'Prospect', 'Paused', 'Past']],
        'website' => ['url', 'Website'], 'city' => ['text', 'City'], 'state' => ['text', 'State'], 'address' => ['long', 'Billing address'], 'gstin' => ['text', 'GSTIN'], 'pan' => ['text', 'PAN'],
        'owner_id' => ['ref', 'Looked after by', 'users'], 'since' => ['date', 'Sponsor since'], 'colour' => ['colour', 'Colour'], 'notes' => ['long', 'Notes'],
        'token' => ['_text'], 'portal_on' => ['_bool'], 'portal_seen' => ['_dt'], 'touched' => ['_date']]],
    'contacts' => ['Contact', 'Contacts', [
        'name' => ['text', 'Name', 'req'], 'partner_id' => ['ref', 'Sponsor', 'partners', 'req'], 'title' => ['text', 'Job title'], 'email' => ['email', 'Email'], 'phone' => ['phone', 'Phone (with country code)'],
        'segment' => ['pick', 'Group', SEGMENTS], 'main' => ['bool', 'Main contact'], 'no_mail' => ['bool', 'Doesn’t want mailings'], 'notes' => ['long', 'Notes']]],
    'assets' => ['Asset', 'Inventory', [
        'name' => ['text', 'What you sell', 'req'], 'category' => ['pick', 'Category', CATS], 'unit' => ['pick', 'Available per', ['event', 'month', 'season']], 'capacity' => ['num', 'How many each time'],
        'price' => ['money', 'Usual price for one (₹)'], 'event_type' => ['pick', 'Only at (empty = every event)', EVENT_TYPES, '', 'blank'], 'owner_id' => ['ref', 'Usually delivered by', 'users'], 'approval' => ['bool', 'Sponsor approves the artwork first'], 'details' => ['long', 'Details for the proposal']]],
    'events' => ['Event', 'Events', [
        'name' => ['text', 'Event name', 'req'], 'type' => ['pick', 'Type', EVENT_TYPES], 'date' => ['date', 'Date', 'req'], 'time' => ['time', 'Doors open'], 'venue' => ['text', 'Venue'], 'city' => ['text', 'City'],
        'capacity' => ['num', 'Guests expected'], 'attended' => ['num', 'Attendance (after the event)'], 'reach' => ['num', 'Social reach (after the event)'], 'cutoff' => ['num', 'Guest names close, hours before'], 'notes' => ['long', 'Notes for the team']]],
    'deals' => ['Deal', 'Deals', [
        'title' => ['text', 'Deal name', 'req'], 'partner_id' => ['ref', 'Sponsor', 'partners', 'req'], 'stage' => ['pick', 'Stage', ['Lead', 'Contacted', 'Proposal', 'Negotiation', 'Won', 'Lost']], 'season' => ['season', 'Season'], 'close_on' => ['date', 'Expected to close'],
        'discount' => ['money', 'Discount (₹)'], 'owner_id' => ['ref', 'Owner', 'users'], 'next_step' => ['text', 'Next step'], 'intro' => ['long', 'Opening words on the proposal'], 'lost_why' => ['text', 'If lost, why'],
        'token' => ['_text'], 'opened' => ['_dt'], 'answer' => ['_text'], 'contract_id' => ['_num'], 'stage_at' => ['_date']]],
    'deal_lines' => ['Line', 'Lines', ['deal_id' => ['_num'], 'asset_id' => ['_num'], 'name' => ['_text'], 'category' => ['_text'], 'freq' => ['_text'], 'qty' => ['_num'], 'times' => ['_num'], 'price' => ['_money']]],
    'contracts' => ['Contract', 'Contracts', [
        'title' => ['text', 'Contract name', 'req'], 'partner_id' => ['ref', 'Sponsor', 'partners', 'req'], 'season' => ['season', 'Season'], 'start_on' => ['date', 'Starts', 'req'], 'end_on' => ['date', 'Ends', 'req'], 'value' => ['money', 'Value before GST (₹)'],
        'notice' => ['num', 'Notice period, days'], 'exclusive' => ['text', 'Exclusive category'], 'body' => ['long', 'Contract wording'],
        'status' => ['_text'], 'deal_id' => ['_num'], 'token' => ['_text'], 'signer' => ['_text'], 'signer_title' => ['_text'], 'signed_at' => ['_dt'], 'sign_img' => ['_long'], 'sign_log' => ['_text'], 'renewal' => ['_text'], 'opened' => ['_dt']]],
    'rights' => ['Right', 'Rights', [
        'name' => ['text', 'What was promised', 'req'], 'contract_id' => ['ref', 'Contract', 'contracts', 'req'], 'asset_id' => ['ref', 'From inventory', 'assets'], 'category' => ['pick', 'Category', CATS], 'freq' => ['pick', 'How often', FREQS],
        'qty' => ['num', 'How many each time'], 'value' => ['money', 'Value (₹)'], 'owner_id' => ['ref', 'Who delivers it', 'users'], 'approval' => ['bool', 'Sponsor approves the artwork first'], 'clause' => ['text', 'Clause in the contract'], 'clause_text' => ['long', 'Words in the contract'],
        'partner_id' => ['_num'], 'times' => ['_num']]],
    'deliveries' => ['Delivery', 'Deliveries', [
        'title' => ['text', 'Delivery', 'req'], 'due' => ['date', 'Due', 'req'], 'qty' => ['num', 'How many'], 'owner_id' => ['ref', 'Who delivers it', 'users'], 'event_id' => ['ref', 'Event', 'events'], 'reach' => ['num', 'Reach or people'], 'notes' => ['long', 'Notes'],
        'right_id' => ['_num'], 'partner_id' => ['_num'], 'status' => ['_text'], 'done_at' => ['_dt'], 'done_by' => ['_num'], 'approval' => ['_text'], 'approval_note' => ['_text']]],
    'tasks' => ['Task', 'Tasks', [
        'title' => ['text', 'Task', 'req'], 'due' => ['date', 'Due', 'req'], 'owner_id' => ['ref', 'Who', 'users'], 'partner_id' => ['ref', 'Sponsor', 'partners'], 'event_id' => ['ref', 'Event', 'events'], 'notes' => ['long', 'Notes'], 'delivery_id' => ['_num'], 'done_at' => ['_dt']]],
    'packages' => ['Package', 'Hospitality packages', ['name' => ['text', 'Package', 'req'], 'price' => ['money', 'Price per seat (₹)'], 'seats' => ['num', 'Seats per event'], 'includes' => ['long', 'What is included']]],
    'extras' => ['Extra', 'Extras', ['name' => ['text', 'Extra', 'req'], 'price' => ['money', 'Price for one (₹)'], 'stock' => ['num', 'Available per event'], 'details' => ['text', 'Short description']]],
    'tables' => ['Table', 'Tables', ['name' => ['text', 'Table', 'req'], 'zone' => ['text', 'Area'], 'seats' => ['num', 'Seats']]],
    'allocations' => ['Seats', 'Seat allocations', ['partner_id' => ['ref', 'Sponsor', 'partners', 'req'], 'event_id' => ['ref', 'Event', 'events', 'req'], 'package_id' => ['ref', 'Package', 'packages'], 'seats' => ['num', 'Seats'], 'paid' => ['bool', 'Sold on top of the contract']]],
    'guests' => ['Guest', 'Guests', [
        'name' => ['text', 'Name', 'req'], 'partner_id' => ['ref', 'Guest of', 'partners', 'req'], 'event_id' => ['ref', 'Event', 'events', 'req'], 'company' => ['text', 'Company'], 'title' => ['text', 'Job title'], 'email' => ['email', 'Email'], 'phone' => ['phone', 'Phone (with country code)'],
        'diet' => ['pick', 'Food', DIETS], 'allergy' => ['text', 'Allergies'], 'status' => ['pick', 'Status', ['Invited', 'Confirmed', 'Declined']], 'code' => ['_text'], 'table_id' => ['_num'], 'came_at' => ['_dt'], 'lead' => ['_text']]],
    'orders' => ['Order', 'Orders', ['partner_id' => ['ref', 'Sponsor', 'partners', 'req'], 'event_id' => ['ref', 'Event', 'events', 'req'], 'name' => ['text', 'What', 'req'], 'qty' => ['num', 'How many'], 'price' => ['money', 'Price for one (₹)'], 'status' => ['pick', 'Status', ['Basket', 'Requested', 'Confirmed', 'Invoiced', 'Cancelled']], 'extra_id' => ['_num'], 'invoice_id' => ['_num']]],
    'invoices' => ['Invoice', 'Invoices', [
        'partner_id' => ['ref', 'Sponsor', 'partners', 'req'], 'title' => ['text', 'For', 'req'], 'date' => ['date', 'Invoice date', 'req'], 'due' => ['date', 'Due', 'req'], 'amount' => ['money', 'Amount before GST (₹)'], 'gst' => ['pick', 'GST %', ['18', '12', '5', '0']], 'sac' => ['text', 'HSN/SAC'], 'notes' => ['long', 'Notes'],
        'no' => ['_text'], 'status' => ['_text'], 'contract_id' => ['_num'], 'reminded' => ['_date']]],
    'payments' => ['Payment', 'Payments', ['invoice_id' => ['_num'], 'date' => ['_date'], 'amount' => ['_money'], 'method' => ['_text'], 'ref' => ['_text']]],
    'activations' => ['Activation', 'Activations', [
        'title' => ['text', 'Activation', 'req'], 'partner_id' => ['ref', 'Sponsor', 'partners', 'req'], 'event_id' => ['ref', 'Event', 'events'], 'start_on' => ['date', 'Starts'], 'end_on' => ['date', 'Ends'], 'goal' => ['long', 'The goal, agreed before it ran'], 'metric' => ['text', 'What you count (samples, sign-ups, entries)'],
        'target' => ['num', 'Target'], 'actual' => ['num', 'Result'], 'reach' => ['num', 'People reached'], 'what' => ['long', 'What was done'], 'learned' => ['long', 'What you learned'], 'shared' => ['bool', 'Show the report to the sponsor']]],
    'mailings' => ['Mailing', 'Mailings', ['title' => ['text', 'Name for you', 'req'], 'subject' => ['text', 'Subject', 'req'], 'body' => ['long', 'Message'], 'tier' => ['pick', 'Only this tier', TIERS, '', 'blank'], 'segment' => ['pick', 'Only this group', SEGMENTS, '', 'blank'], 'sent' => ['_long']]],
    'matches' => ['Audience match', 'Audience matches', ['partner_id' => ['_num'], 'title' => ['_text'], 'fans' => ['_num'], 'customers' => ['_num'], 'both_n' => ['_num'], 'by_email' => ['_num'], 'by_phone' => ['_num'], 'new_n' => ['_num'], 'new_fans' => ['_num'], 'spend' => ['_money']]],
    'files' => ['File', 'Files', ['kind' => ['_text'], 'ref_id' => ['_num'], 'partner_id' => ['_num'], 'name' => ['_text'], 'mime' => ['_text'], 'path' => ['_text'], 'url' => ['_text'], 'note' => ['_text'], 'by_id' => ['_num']]],
    'activity' => ['Activity', 'Activity', ['partner_id' => ['_num'], 'who' => ['_text'], 'kind' => ['_text'], 'text' => ['_text']]],
    // totp, totp_last and codes are left from the old phone-code sign-in. Nothing reads them now.
    'users' => ['Person', 'Team', [
        'name' => ['text', 'Name', 'req'], 'job' => ['text', 'Job'], 'role' => ['pick', 'Access', ['full' => 'Full: sees amounts, sells and edits', 'guest' => 'Delivery only: tasks, proof and events, no amounts']], 'phone' => ['phone', 'WhatsApp (with country code)'],
        'username' => ['_text'], 'pass' => ['_text'], 'totp' => ['_text'], 'totp_last' => ['_num'], 'codes' => ['_long'], 'active' => ['_bool'], 'pv' => ['_text'], 'seen' => ['_dt']]],
];
// What each kind of record is called when it is shown by name
const NAME_OF = ['deals' => 'title', 'contracts' => 'title', 'deliveries' => 'title', 'tasks' => 'title', 'invoices' => 'no', 'activations' => 'title', 'mailings' => 'title', 'matches' => 'title'];

function sql_type(string $t): string
{
    $m = ['num' => 'INT NULL', 'money' => 'DECIMAL(14,2) NULL', 'date' => 'DATE NULL', 'dt' => 'DATETIME NULL', 'bool' => 'TINYINT NOT NULL DEFAULT 0', 'ref' => 'INT NULL', 'long' => 'MEDIUMTEXT NULL'];
    return $m[ltrim($t, '_')] ?? "VARCHAR(255) NOT NULL DEFAULT ''";
}

/** Makes missing tables and columns. Runs only when SPO_VERSION is newer than what the database has. */
function db_ready(PDO $db): void
{
    $db->exec('CREATE TABLE IF NOT EXISTS ' . PRE . 'settings (k VARCHAR(80) PRIMARY KEY, v MEDIUMTEXT) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $has = (int)$db->query('SELECT v FROM ' . PRE . "settings WHERE k = 'version'")->fetchColumn();
    if ($has >= SPO_VERSION) return;
    $db->exec('CREATE TABLE IF NOT EXISTS ' . PRE . 'attempts (id INT AUTO_INCREMENT PRIMARY KEY, ip CHAR(64) NOT NULL, at DATETIME NOT NULL, ok TINYINT NOT NULL, KEY at (at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    foreach (SCHEMA as $t => [, , $fields]) {
        $name = PRE . $t;
        $def = function (string $f, array $d): array { return array_merge(["`$f` " . sql_type($d[0])], substr($f, -3) === '_id' ? ["KEY `$f` (`$f`)"] : []); };
        $cols = ['id INT AUTO_INCREMENT PRIMARY KEY', 'demo TINYINT NOT NULL DEFAULT 0', 'gone DATETIME NULL', 'made DATETIME NOT NULL'];
        foreach ($fields as $f => $d) $cols = array_merge($cols, $def($f, $d));
        $db->exec("CREATE TABLE IF NOT EXISTS $name (" . implode(', ', $cols) . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $have = $db->query("SHOW COLUMNS FROM $name")->fetchAll(PDO::FETCH_COLUMN); $new = [];
        foreach ($fields as $f => $d) if (!in_array($f, $have, true)) $new = array_merge($new, $def($f, $d));
        if ($new) $db->exec("ALTER TABLE $name ADD " . implode(', ADD ', $new));
    }
    $db->prepare('INSERT INTO ' . PRE . "settings (k, v) VALUES ('version', ?) ON DUPLICATE KEY UPDATE v = VALUES(v)")->execute([SPO_VERSION]);
}
