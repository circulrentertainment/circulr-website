<?php
// Search results. With j=1, the few that show under the search box while typing.
$s = is_string($_GET['q'] ?? null) ? trim(clean_text($_GET['q'], 80)) : '';
if (isset($_GET['j'])) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['q' => $s, 'groups' => find_all($s, 4)], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    return;
}
$found = find_all($s, 60);
page_start('Search', 'search');
echo head_row('SEARCH', $s !== '' ? 'Results for “' . $s . '”' : 'Search');
if (mb_strlen(implode('', find_words($s))) < 2) echo '<section class="card"><p class="empty">Type at least two letters or numbers in the box above. You can search by name, invoice number, phone, email, city or amount.</p></section>';
elseif (!$found) echo '<section class="card"><p class="empty">Nothing found. Check the spelling, or try just one part of the name.</p></section>';
foreach ($found as [$title, $items, $more]): ?>
<section class="card flush"><div class="card-h"><h2><?= h($title) ?></h2><span class="muted small"><?= $more ? 'First ' . count($items) : count($items) . ' found' ?></span></div>
<div class="find-g"><?php foreach ($items as [$n, $sub, $to]) echo name_btn($to, $n, $sub); ?></div></section>
<?php endforeach;
page_end();
