<?php
// Every artist used in outreach. Owner only. Separate from the brands: nothing here belongs to a brand.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('act') === 'roster') {
    [$n, $m] = or_add_roster();
    if ($n) or_log($n . ' artists added from the website');
    flash($n || $m ? ($n ? 'Added ' . $n . ($n === 1 ? ' artist' : ' artists') . ' from the website. ' : '') . ($m ? 'Filled empty boxes for ' . $m . ' already here.' : '') : 'Everyone on the website is already here.');
    redirect('outreach_artists');
}
$all = q('SELECT * FROM outreach_artists ORDER BY name')->fetchAll();
$s = clean_text($_GET['s'] ?? '', 80); $c = clean_text($_GET['c'] ?? '', 60); $need = !empty($_GET['need']);
$cats = [];
foreach ($all as $a) foreach (or_brands((string)$a['cats']) as $x) $cats[$x] = $x;
natcasesort($cats);
$n = count(array_filter($all, 'or_missing'));
$rows = array_filter($all, function ($a) use ($s, $c, $need) { return ($s === '' || mb_stripos($a['name'] . ' ' . $a['act'] . ' ' . $a['cats'] . ' ' . $a['note'], $s) !== false) && ($c === '' || in_array($c, or_brands((string)$a['cats']), true)) && (!$need || or_missing($a)); });
page_start('Manage Artists', 'outreach');
echo head_row('OUTREACH', 'Manage Artists', btn(url('outreach'), 'Back to Outreach') . '<form method="post">' . csrf_field() . '<input type="hidden" name="act" value="roster"><button class="btn" type="submit">Add website artists</button></form>' . btn(url('outreach_artist'), '+ Add an artist', true));
?>
<form class="filters" method="get"><input type="hidden" name="p" value="outreach_artists"><?php if ($need) echo '<input type="hidden" name="need" value="1">'; ?>
<a class="pill<?= $need ? '' : ' on' ?>" href="<?= h(url('outreach_artists')) ?>">All (<?= count($all) ?>)</a><a class="pill<?= $need ? ' on' : '' ?>" href="<?= h(url('outreach_artists', ['need' => 1])) ?>">Need details (<?= $n ?>)</a>
<?php if ($cats): ?><select name="c" aria-label="Brand category" data-autosubmit><option value="">All brand categories</option><?php foreach ($cats as $x) echo '<option' . ($x === $c ? ' selected' : '') . '>' . h($x) . '</option>'; ?></select><?php endif; ?>
<label class="inline"><span class="sr">Search</span><input name="s" type="search" value="<?= h($s) ?>" placeholder="Search artists"></label><button class="btn sm" type="submit">Search</button></form>
<section class="card flush"><?php if (!$rows): ?><p class="empty"><?= $all ? 'No matches.' : 'No artists yet.' ?></p><?php else: ?><div class="tw"><table class="t"><thead><tr><th scope="col">Artist</th><th scope="col">Gender</th><th scope="col">Followers</th><th scope="col">Suitable brand categories</th><th scope="col">Won’t do</th><th scope="col">Details</th></tr></thead><tbody>
<?php foreach ($rows as $a): $to = h(url('outreach_artist', ['id' => $a['id']])); $m = or_missing($a); $l = or_brands((string)$a['cats']); ?>
<tr><th scope="row"><a href="<?= $to ?>"><?= h($a['name']) ?></a><br><span class="small muted"><?= h($a['act']) ?></span></th><td><?= h(OR_GENDERS[$a['gender']][0] ?? '—') ?></td><td class="small"><?= h(implode(' · ', array_filter([$a['instagram'], $a['youtube']]))) ?: '—' ?></td><td><?= $l ? h(implode(', ', array_slice($l, 0, 4)) . (count($l) > 4 ? ' and ' . (count($l) - 4) . ' more' : '')) : '—' ?></td><td><?= h($a['wont_do']) ?: '—' ?></td>
<td><?= $m ? '<span class="chip s-part">Needs ' . h(count($m) === 1 ? $m[0] : count($m) . ' details') . '</span>' : '<span class="chip s-paid">Ready</span>' ?><br><a class="btn sm or-edit" href="<?= $to ?>" aria-label="<?= h('Edit ' . $a['name']) ?>">Edit</a></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<?php
page_end();
