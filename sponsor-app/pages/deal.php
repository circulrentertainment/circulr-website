<?php
$d = need(one('deals', (int)get('id'))); $A = asset_stats($d['season']); $L = deal_lines((int)$d['id']); $v = deal_value($d); $won = $d['stage'] === 'Won';
page($d['title'], 'pipeline', a(u('pipeline'), 'Pipeline') . ' / ' . h(name_of('partners', $d['partner_id'])), btn(eu('deals', $d['id']), 'Edit details') . do_btn('deal_contract', ['id' => $d['id']], $d['contract_id'] ? 'Open the contract' : 'Make the contract', 'btn pri'));
echo '<ol class="steps">'; $past = true;
foreach (OPEN_STAGES as $s) { if ($s === $d['stage']) $past = false; echo '<li class="' . ($s === $d['stage'] ? 'on' : ($past && $d['stage'] !== 'Lost' ? 'was' : '')) . '">' . do_btn('deal_stage', ['id' => $d['id'], 'stage' => $s], h($s), 'step') . '</li>'; }
echo '<li class="' . ($won ? 'on' : '') . '">' . do_btn('deal_stage', ['id' => $d['id'], 'stage' => 'Won'], 'Won', 'step') . '</li><li class="lost ' . ($d['stage'] === 'Lost' ? 'on' : '') . '">' . do_btn('deal_stage', ['id' => $d['id'], 'stage' => 'Lost'], 'Lost', 'step') . '</li></ol>';
echo '<div class="two wide"><section class="card"><h2>What is in the proposal</h2>' . form_open('deal_lines', ['id' => $d['id']], 'lines') . '<div class="tw"><table class="tbl edit" data-lines><thead><tr><th>From inventory</th><th class="n">Each time</th><th class="n">Times</th><th class="n">Price for one (₹)</th><th class="n">Total</th><th>Remove</th></tr></thead><tbody>';
$row = function ($i, ?array $l) use ($A): string {
    $o = '<tr><td data-l="From inventory"><select name="l[asset_id][' . $i . ']" data-asset aria-label="Asset"><option value="">Something else…</option>'; $c = '';
    foreach ($A as $a) { if ($a['category'] !== $c) { $o .= ($c ? '</optgroup>' : '') . '<optgroup label="' . h($a['category']) . '">'; $c = $a['category']; } $o .= '<option value="' . $a['id'] . '" data-price="' . (float)$a['price'] . '" data-times="' . max(1, $a['times']) . '" data-free="' . $a['free'] . '"' . ($l && (int)$l['asset_id'] === (int)$a['id'] ? ' selected' : '') . '>' . h($a['name']) . ' (' . ($a['free'] > 0 ? $a['free'] . ' free' : 'none free') . ')</option>'; }
    $free = $l && $l['asset_id'] ? ($A[(int)$l['asset_id']]['free'] ?? 0) : 0;
    return $o . ($c ? '</optgroup>' : '') . '</select><input name="l[name][' . $i . ']" value="' . h($l['name'] ?? '') . '" placeholder="Name it" aria-label="Name"' . ($l && $l['asset_id'] ? ' hidden' : '') . '><small class="late" data-warn>' . ($l && $l['asset_id'] && $free < 0 ? 'Oversold by ' . (-$free) : '') . '</small></td>'
        . '<td class="n" data-l="Each time"><input name="l[qty][' . $i . ']" value="' . (int)($l['qty'] ?? 1) . '" inputmode="numeric" size="4" aria-label="Each time"></td><td class="n" data-l="Times"><input name="l[times][' . $i . ']" value="' . (int)($l['times'] ?? 1) . '" inputmode="numeric" size="4" aria-label="Times"></td><td class="n" data-l="Price for one"><input name="l[price][' . $i . ']" value="' . h(plain_n($l['price'] ?? 0)) . '" inputmode="decimal" size="9" aria-label="Price for one"></td><td class="n" data-l="Total"><b data-sum>' . ($l ? money($l['price'] * $l['qty'] * $l['times']) : '') . '</b></td><td><label class="rm"><input type="checkbox" name="l[off][' . $i . ']" value="1"><span>Remove</span></label></td></tr>';
};
foreach ($L as $i => $l) echo $row($i, $l);
if (!$L) echo $row(0, null);
echo '</tbody></table></div><template data-row>' . $row('__', null) . '</template><button type="button" class="btn sm" data-add>Add a line</button><div class="sumbox"><label>Discount (₹)<input name="discount" value="' . h(plain_n($d['discount'])) . '" inputmode="decimal"></label><p>Total before GST <b data-total>' . money($v) . '</b></p></div><button class="btn pri">Save the proposal</button></form></section><div class="stack">';
echo '<section class="card"><h2>Deal</h2>' . facts(['Sponsor' => partner_link($d['partner_id']), 'Season' => h($d['season']), 'Expected to close' => h(day($d['close_on'])), 'Owner' => person($d['owner_id']), 'Next step' => h($d['next_step']), 'Answer' => h($d['answer']), 'Opened by the sponsor' => $d['opened'] ? h(day($d['opened']) . date(', H:i', strtotime($d['opened']))) : 'Not yet']) . '</section>';
$link = site() . u('proposal', ['k' => $d['token']]);
echo '<section class="card"><h2>Share the proposal</h2>';
if (in_array($d['stage'], ['Lead', 'Contacted'], true)) echo '<p>The link opens once the deal is in Proposal.</p>' . do_btn('deal_stage', ['id' => $d['id'], 'stage' => 'Proposal'], 'Move to Proposal and open the link', 'btn pri');
elseif ($d['stage'] === 'Lost') echo '<p>This deal is lost, so its link is closed.</p>';
else echo '<p>A private page with your offer. They can say yes or ask to talk.</p>' . share_row((int)$d['partner_id'], $link, $d['title'] . ': our proposal', 'Here is our proposal for ' . $d['season'] . ':');
echo '</section></div></div>';
page_end();
