<?php
// Who visits the website and what they do there. The counts come from api/hit.php (lib/hits.php explains how).
$per = period_get('month');
$in = [$per['a'] . ' 00:00:00', $per['b'] . ' 23:59:59'];
$W = ' FROM site_hits WHERE at >= ? AND at <= ?';
$one = function (string $sql, array $more = []) use ($in): int { return (int)q($sql, array_merge($in, $more))->fetchColumn(); };
$all = function (string $sql, array $more = []) use ($in): array { return q($sql, array_merge($in, $more))->fetchAll(); };
$V = 'COUNT(DISTINCT visitor)'; // the code changes daily, so this is one per person per day

$visits = $one("SELECT $V$W AND kind = 'view'");
$views = $one("SELECT COUNT(*)$W AND kind = 'view'");
$steps = [];
foreach (['open' => 'Opened the form', 'step' => 'Reached the questions', 'start' => 'Started filling it in', 'sent' => 'Sent the request'] as $k => $l) $steps[$l] = $one("SELECT $V$W AND kind = ?", [$k]);
$opened = $steps['Opened the form'];
$sent = $steps['Sent the request'];
$first = q("SELECT MIN(at) FROM site_hits")->fetchColumn();

$days = [];
foreach ($all("SELECT DATE(at) d, $V n$W AND kind = 'view' GROUP BY DATE(at) ORDER BY d") as $r) $days[$r['d']] = (int)$r['n'];
$byMonth = false;
if ($days) {
    $a = max($per['from'] ?: key($days), key($days));
    $b = min($per['to'] ?: date('Y-m-d'), date('Y-m-d'));
    if ((strtotime($b) - strtotime($a)) / 86400 > 62) { // too many days for one bar each
        $byMonth = true;
        $m = [];
        for ($t = strtotime(substr($a, 0, 7) . '-01'); $t <= strtotime($b); $t = strtotime('+1 month', $t)) $m[date('Y-m', $t)] = 0;
        foreach ($days as $d => $n) $m[substr($d, 0, 7)] = ($m[substr($d, 0, 7)] ?? 0) + $n;
        $days = $m;
    } else {
        $m = [];
        for ($t = strtotime($a); $t <= strtotime($b); $t = strtotime('+1 day', $t)) $m[date('Y-m-d', $t)] = $days[date('Y-m-d', $t)] ?? 0;
        $days = $m;
    }
}

$pages = $all("SELECT page l, $V n, COUNT(*) v$W AND kind = 'view' GROUP BY page ORDER BY n DESC, v DESC LIMIT 15");
$artists = $all("SELECT label l, COUNT(DISTINCT CASE WHEN kind = 'open' THEN visitor END) o, COUNT(DISTINCT CASE WHEN kind = 'pick' THEN visitor END) k, COUNT(DISTINCT CASE WHEN kind = 'profile' THEN visitor END) p, COUNT(DISTINCT CASE WHEN kind = 'sent' THEN visitor END) s, COUNT(DISTINCT visitor) n$W AND kind IN ('open','pick','profile','sent') AND label <> '' AND label NOT LIKE '(%' GROUP BY label ORDER BY n DESC, o DESC, l LIMIT 25");
$sources = $all("SELECT IF(source = 'direct', 'Direct or unknown', source) l, $V n$W AND kind = 'view' AND source <> '' GROUP BY source ORDER BY n DESC LIMIT 12");
$left = $all("SELECT label l, $V n$W AND kind = 'left' AND label <> '' GROUP BY label ORDER BY n DESC LIMIT 8");
$errors = $all("SELECT label l, $V n$W AND kind = 'error' AND label <> '' GROUP BY label ORDER BY n DESC LIMIT 8");
$devices = $all("SELECT device l, $V n$W AND kind = 'view' AND device <> '' GROUP BY device ORDER BY n DESC");
$contacts = $all("SELECT label l, $V n$W AND kind = 'contact' AND label <> '' GROUP BY label ORDER BY n DESC LIMIT 6");

$names = ['/' => 'Home', '/artists/' => 'Artists', '/artists/stand-up-comedians/' => 'Stand-Up Comedians', '/artist-management/' => 'Artist Management', '/artists/stand-up-comedians/corporate-events/' => 'Comedians: corporate events', '/artists/stand-up-comedians/college-fests/' => 'Comedians: college fests', '/artists/stand-up-comedians/private-events/' => 'Comedians: private events',
    '/artists/musicians/' => 'Musicians', '/artists/content-creators/' => 'Content Creators', '/artists/others/' => 'Others',
    '/sponsorships/' => 'Sponsorships', '/events/' => 'Events', '/ips/' => 'IPs', '/the-hangout-club/' => 'The Hangout Club', '/formula-1-community/' => 'The Formula 1 Community', '/privacy/' => 'Privacy'];
$num = function (int $n): string { return number_format($n); };
$pct = function (int $n, int $of): string { return $of ? round(100 * $n / $of) . '%' : '—'; };
/** A list with a bar behind each number. */
$bars = function (array $rows, string $empty, int $of = 0) use ($num, $pct): string {
    if (!$rows) return '<p class="empty">' . h($empty) . '</p>';
    $max = max(1, max(array_map(function ($r) { return (int)$r['n']; }, $rows)));
    $o = '<ul class="hbars">';
    foreach ($rows as $r) $o .= '<li><span class="hb-l">' . h($r['l']) . '</span><span class="hb-n">' . $num((int)$r['n']) . ($of ? ' <span class="muted small">' . $pct((int)$r['n'], $of) . '</span>' : '') . '</span><span class="hb-t"><i style="width:' . round(100 * $r['n'] / $max, 1) . '%"></i></span></li>';
    return $o . '</ul>';
};

page_start('Website visitors', 'visitors');
echo head_row('WHO VISITS THE WEBSITE AND WHAT THEY DO', 'Website visitors');
echo period_bar('visitors', $per);
if (!$first): ?>
<section class="card"><p class="empty">No visits counted yet. Counting starts with the first visit after this update goes live. Open the website on another phone to test it: visits from a browser you use for the ERP are left out.</p></section>
<?php page_end(); return; endif; ?>
<section class="kpis">
<div class="kpi dark"><div class="lab">Visits</div><div class="val"><?= $num($visits) ?></div><div class="sub">One person on one day</div></div>
<div class="kpi"><div class="lab">Pages opened</div><div class="val"><?= $num($views) ?></div><div class="sub"><?= $visits ? number_format($views / $visits, 1) . ' per visit' : '—' ?></div></div>
<div class="kpi"><div class="lab">Opened the booking form</div><div class="val"><?= $num($opened) ?></div><div class="sub"><?= $pct($opened, $visits) ?> of visits</div></div>
<div class="kpi"><div class="lab">Sent a request</div><div class="val acc"><?= $num($sent) ?></div><div class="sub"><?= $pct($sent, $opened) ?> of those who opened it</div></div>
</section>
<section class="card"><h2><?= $byMonth ? 'Visits each month' : 'Visits each day' ?></h2>
<?php if (!$days || !array_sum($days)): ?><p class="empty">No visits in this period.</p><?php else: $max = max($days); $n = count($days); $every = (int)ceil($n / 8); $i = 0; ?>
<div class="vchart" role="img" aria-label="<?= h(($byMonth ? 'Visits each month' : 'Visits each day') . ', highest ' . $max) ?>"><div class="vtop"><?= $num($max) ?></div><div class="vbars">
<?php foreach ($days as $d => $v): $lab = $byMonth ? date('M Y', strtotime($d . '-01')) : date('j M', strtotime($d)); ?><div class="vb" tabindex="0" data-tip="<?= h($lab . ': ' . $num($v) . ($v === 1 ? ' visit' : ' visits')) ?>"><i style="height:<?= round(100 * $v / $max, 1) ?>%"></i><?= $i++ % $every === 0 ? '<span>' . h($lab) . '</span>' : '' ?></div><?php endforeach; ?></div></div>
<details class="small"><summary>Show as a table</summary><div class="tw"><table class="t"><thead><tr><th scope="col"><?= $byMonth ? 'Month' : 'Day' ?></th><th scope="col" class="r">Visits</th></tr></thead><tbody><?php foreach (array_reverse($days, true) as $d => $v) echo '<tr><td>' . h($byMonth ? date('F Y', strtotime($d . '-01')) : nice_date($d)) . '</td><td class="r">' . $num($v) . '</td></tr>'; ?></tbody></table></div></details>
<?php endif; ?></section>
<div class="vgrid">
<section class="card"><h2>The booking form, step by step</h2><p class="muted small">How many people got to each step.</p>
<?= $opened ? $bars(array_map(function ($l, $n) { return ['l' => $l, 'n' => $n]; }, array_keys($steps), $steps), '', $opened) : '<p class="empty">Nobody opened the form in this period.</p>' ?></section>
<section class="card"><h2>Where people stopped</h2><p class="muted small">The last question touched before closing the form without sending.</p><?= $bars($left, 'Nobody left the form part-way in this period.') ?>
<?php if ($errors): ?><h3>Missed or wrong when they pressed Send</h3><?= $bars($errors, '') ?><?php endif; ?></section>
</div>
<section class="card flush"><div class="card-h"><h2>Artists people looked at</h2></div>
<?php if (!$artists): ?><p class="empty">Nobody tapped an artist in this period.</p><?php else: ?><div class="tw"><table class="t"><thead><tr><th scope="col">Artist</th><th scope="col" class="r">Opened the booking form</th><th scope="col" class="r">Shortlisted</th><th scope="col" class="r">Tapped their profile link</th><th scope="col" class="r">Sent a request</th></tr></thead><tbody>
<?php foreach ($artists as $r) echo '<tr><td><b>' . h($r['l']) . '</b></td><td class="r">' . $num((int)$r['o']) . '</td><td class="r">' . $num((int)$r['k']) . '</td><td class="r">' . $num((int)$r['p']) . '</td><td class="r">' . $num((int)$r['s']) . '</td></tr>'; ?></tbody></table></div><?php endif; ?></section>
<div class="vgrid">
<section class="card"><h2>Pages</h2><?= $bars(array_map(function ($r) use ($names) { return ['l' => $names[$r['l']] ?? $r['l'], 'n' => $r['n']]; }, $pages), 'No pages opened in this period.', $visits) ?></section>
<section class="card"><h2>Where visitors came from</h2><?= $bars($sources, 'No visits in this period.') ?></section>
<section class="card"><h2>Devices</h2><?= $bars($devices, 'No visits in this period.', $visits) ?></section>
<section class="card"><h2>Contact buttons tapped</h2><?= $bars($contacts, 'Nobody tapped a contact button in this period.') ?></section>
</div>
<p class="muted small">Counted since <?= h(nice_date(substr((string)$first, 0, 10))) ?>. These are estimates: the site uses no cookies, so someone who comes back on another day counts again, and people whose browser asks not to be tracked aren’t counted. Visits from any browser that has opened this ERP are left out too.</p>
<?php
page_end();
