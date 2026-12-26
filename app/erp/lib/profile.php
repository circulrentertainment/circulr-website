<?php
// One-page artist profiles: a branded A4 page to save as a PDF and send to brands. Owner only, like the rest of Outreach.

const PF_VER = '1'; // change it when the design does, so every PDF is made again
const PF_PHONE = '+91 92820 41414';
const PF_EMAILS = ['outreach@circulrentertainment.com', 'circulrentertainment@gmail.com'];

/** What an artist's page shows beyond their Outreach details, with every key set. */
function pf_data(array $a): array
{
    $d = json_decode((string)($a['pf'] ?? ''), true);
    $d = is_array($d) ? $d : [];
    $o = ['x' => 50, 'y' => 0, 'z' => 100, 'say' => '', 'aud' => '', 'yt' => '', 'yu' => '', 'sn' => '', 'sl' => '', 'v' => [], 'past' => []];
    foreach ($o as $k => $x) if (isset($d[$k]) && gettype($d[$k]) === gettype($x)) $o[$k] = $d[$k];
    $o['v'] = array_values(array_filter($o['v'], function ($r) { return is_array($r) && isset($r[0], $r[1]) && is_string($r[0]) && is_string($r[1]); }));
    $o['past'] = array_values(array_filter($o['past'], 'is_string'));
    return $o;
}

/** The uploaded photo's file, or '' when there is none. */
function pf_photo_file(array $a): string
{
    $f = CIRCULR_PRIVATE . '/artist-photos/' . basename((string)($a['photo'] ?? ''));
    return ($a['photo'] ?? '') !== '' && is_file($f) ? $f : '';
}

/** The address of the photo to show: the uploaded one, else the larger one on the website, else ''. */
function pf_photo_url(array $a): string
{
    if (pf_photo_file($a) !== '') return url('outreach_photo', ['id' => $a['id'], 'v' => $a['photo']]);
    $w = '/img/wheel/' . trim(preg_replace('/[^a-z0-9]+/', '-', strtolower((string)$a['name'])), '-') . '.jpg';
    return is_file(rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/') . $w) ? $w : '';
}

/** "50k+ followers" → "50K+". '' when it doesn't start with a number. */
function pf_count(string $s): string
{
    return preg_match('/^\s*(\d[\d.,]*)\s*(k|m|l|lakh|cr|b)?\b\s*(\+?)/i', $s, $m) ? $m[1] . (strlen($m[2] ?? '') > 1 ? ' ' . strtolower($m[2]) : strtoupper($m[2] ?? '')) . ($m[3] ?? '') : '';
}

/** "@name" from an Instagram or YouTube link, or ''. */
function pf_handle(string $u): string
{
    if (preg_match('#instagram\.com/([A-Za-z0-9._]+)#i', $u, $m) || preg_match('#youtube\.com/@([\w.-]+)#iu', $u, $m)) return '@' . $m[1];
    return '';
}

/** The main sentence, from "Why brands should work with them", without a brand category. */
function pf_say(array $a): string
{
    return str_replace(['the {category} brand', '{category} brands', '{category}'], ['the brand', 'brands', 'your product'], (string)$a['fit']);
}

/** Past work as it reads on the page: brands in one line, whole sentences on their own. */
function pf_past_lines(array $names): array
{
    $brands = $lines = [];
    foreach ($names as $n) {
        $t = preg_replace('/^(he|she|they)\s+((has|have|was|were)\s+)?/i', '', $n, 1, $hit);
        if ($hit) $lines[] = mb_strtoupper(mb_substr($t, 0, 1)) . mb_substr($t, 1);
        else $brands[] = $n;
    }
    return array_merge($brands ? [or_list($brands)] : [], $lines);
}

/** The finished PDF's file, or ''. It is the one that goes with emails, so it never names past brands: which ones may be shown depends on who it goes to. */
function pf_pdf_file(array $a): string
{
    $f = CIRCULR_PRIVATE . '/artist-profiles/' . basename((string)($a['pf_pdf'] ?? ''));
    return ($a['pf_pdf'] ?? '') !== '' && is_file($f) ? $f : '';
}

/** Changes whenever anything on the emailed page does. */
function pf_mark(array $a): string { return md5(PF_VER . pf_poster($a, true)); }

/** 'none' (no photo yet), 'make' (the PDF is missing or out of date) or 'ready'. */
function pf_state(array $a): string
{
    if (pf_photo_url($a) === '') return 'none';
    return pf_pdf_file($a) !== '' && $a['pf_mark'] === pf_mark($a) ? 'ready' : 'make';
}

/** Says whether the artist's PDF goes with first emails, and makes it again by itself when something on it has changed. */
function pf_keep_box(array $a): string
{
    $s = pf_state($a);
    $see = ' <a href="' . h(url('outreach_profile_pdf', ['id' => $a['id']])) . '" target="_blank" rel="noopener">See it</a>';
    $say = function (string $k, string $html) use ($s): string { return '<span data-pf-say="' . $k . '"' . ($k === $s ? '' : ' hidden') . '>' . $html . '</span>'; };
    return '<p class="flash ' . ($s === 'none' ? 'warn' : 'info') . '" data-pf-keep="' . (int)$a['id'] . '" data-pf-state="' . $s . '" role="status">'
        . $say('ready', '<b>Profile PDF attached.</b> It goes with ' . h($a['first_name']) . '’s first email to each brand, not with follow-ups. It leaves out past brands.' . $see)
        . $say('make', 'Updating the profile PDF for emails. This takes a few seconds…')
        . $say('none', '<b>No profile PDF yet,</b> so first emails go without one. <a href="' . h(url('outreach_profile', ['id' => $a['id']])) . '">Add a photo to make it</a>')
        . $say('fail', 'The profile PDF couldn’t be updated just now. Refresh this page to try again.' . (pf_pdf_file($a) !== '' ? ' Until then, the earlier one is attached.' : ' Until then, first emails go without one.')) . '</p>';
}

/** The top of an artist's page: switch between their details and their profile PDF, and see whether each is ready. $on: 'edit' or 'pdf'. */
function pf_tabs(array $a, string $on): string
{
    $m = or_missing($a);
    $tab = function (string $k, string $page, string $l) use ($a, $on): string { return '<a class="btn' . ($k === $on ? ' dark" aria-current="page' : '') . '" href="' . h(url($page, ['id' => $a['id']])) . '">' . $l . '</a>'; };
    return '<nav class="card or-tabs" aria-label="' . h($a['name']) . '"><div>' . $tab('edit', 'outreach_artist', 'Edit details') . $tab('pdf', 'outreach_profile', 'Profile PDF') . '</div><div>'
        . ($a['is_exclusive'] ? '<span class="chip">Exclusive</span>' : '')
        . ($m ? '<span class="chip s-part">Needs ' . h(or_list($m)) . '</span>' : '<span class="chip s-paid">Ready</span>')
        . ['ready' => '<span class="chip s-paid">PDF ready</span>', 'make' => '<span class="chip s-part" data-pf-chip>PDF to make</span>', 'none' => '<span class="chip s-part">Needs a photo</span>'][pf_state($a)] . '</div></nav>';
}

/** What the outreach script attaches to a first email, or null. */
function pf_attach(array $a): ?array
{
    $f = pf_pdf_file($a);
    if ($f === '' || filesize($f) > 5 * 1048576) return null;
    return ['name' => trim(preg_replace('/[^A-Za-z0-9 .-]+/', '-', $a['name']), '- ') . ' - Circulr Entertainment.pdf', 'data' => base64_encode((string)file_get_contents($f))];
}

/** The page itself. Its styles are in profile.css, and profile.js fits the name and text to the space. $email: the version for emails, without past brands. */
function pf_poster(array $a, bool $email = false): string
{
    $p = pf_data($a);
    $img = pf_photo_url($a);
    $say = $p['say'] !== '' ? $p['say'] : pf_say($a);
    $aud = $p['aud'] !== '' ? $p['aud'] : (string)$a['audience'];
    $link = function (string $u, string $in): string { return or_url($u) ? '<a href="' . h($u) . '">' . $in . '</a>' : $in; };
    if ($p['yt'] !== '') { $a['youtube'] = $p['yt']; $a['yt_url'] = $p['yu']; } // only on this page: the emails say what's in the artist's Outreach details
    $nums = '';
    foreach ([['instagram', 'ig_url', 'Instagram followers'], ['youtube', 'yt_url', 'YouTube subscribers']] as [$c, $u, $l]) {
        if (($n = pf_count((string)$a[$c])) !== '') $nums .= '<div><b>' . h($n) . '</b><span>' . $link((string)$a[$u], $l . (($x = pf_handle((string)$a[$u])) !== '' ? '<br>' . h($x) : '')) . '</span></div>';
    }
    if ($p['sn'] !== '' && $p['sl'] !== '') $nums .= '<div><b>' . h($p['sn']) . '</b><span>' . h($p['sl']) . '</span></div>';
    $side = '';
    if ($p['v']) {
        $side .= '<h2>' . (stripos((string)$a['act'], 'stand-up') !== false ? 'Top stand-up videos' : 'Top videos') . '</h2>';
        foreach ($p['v'] as [$t, $n]) $side .= '<div class="v"><span>' . h($t) . '</span>' . ($n !== '' ? '<b>' . h($n) . ' views</b>' : '') . '</div>';
    }
    $keep = $email ? [] : array_values(array_intersect(array_column(or_past_list((string)$a['past']), 0), $p['past']));
    if ($keep) $side .= '<div class="pw"><h2>Past work</h2>' . implode('', array_map(function ($l) { return '<p>' . h($l) . '</p>'; }, pf_past_lines($keep))) . '</div>';
    $act = (string)$a['act'];
    return '<div class="pf" data-pf style="--x:' . (int)$p['x'] . '%;--y:' . (int)$p['y'] . '%;--z:' . ((int)$p['z'] / 100) . '">'
        . '<div class="ph">' . ($img !== '' ? '<img src="' . h($img) . '" alt="' . h($a['name']) . '" data-pf-img>' : '') . '</div>'
        . '<img class="logo" src="/img/circulr-wordmark.png" alt="Circulr">'
        . '<div class="name"><div class="act">' . h(mb_strtoupper(mb_substr($act, 0, 1)) . mb_substr($act, 1)) . '</div><h1 data-pf-name>' . h($a['name']) . '</h1></div>'
        . '<div class="nums">' . $nums . '</div>'
        . '<div class="body' . ($side === '' ? ' one' : '') . '" data-pf-body><section>' . ($say !== '' ? '<p class="say">' . h($say) . '</p>' : '') . ($aud !== '' ? '<p>' . h($aud) . '</p>' : '') . '</section>' . ($side !== '' ? '<section>' . $side . '</section>' : '') . '</div>'
        . '<div class="ft"><strong>Work with<br>' . h($a['first_name'] !== '' ? $a['first_name'] : $a['name']) . '</strong><div><a href="tel:' . str_replace(' ', '', PF_PHONE) . '">' . PF_PHONE . '</a><a href="mailto:' . PF_EMAILS[0] . '">' . PF_EMAILS[0] . '</a><a href="https://circulrentertainment.com">circulrentertainment.com</a><a href="mailto:' . PF_EMAILS[1] . '">' . PF_EMAILS[1] . '</a></div></div></div>';
}
