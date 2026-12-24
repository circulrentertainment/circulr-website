<?php
$V = deal_values(); $D = rows('deals', "season = ? OR stage NOT IN ('Won','Lost')", [season()], 'close_on, id'); $by = array_fill_keys(array_keys(STAGES), []); $tot = $like = 0;
foreach ($D as $d) { $by[$d['stage']][] = $d; if (in_array($d['stage'], OPEN_STAGES, true)) { $tot += $V[$d['id']] ?? 0; $like += ($V[$d['id']] ?? 0) * STAGES[$d['stage']] / 100; } }
$won = count($by['Won']); $lost = count($by['Lost']);
page('Pipeline', 'pipeline', 'Sell', btn(eu('deals'), 'New deal', true));
echo '<div class="tiles">' . tile('Open deals', short($tot)) . tile('Likely', short($like), 'value × chance at each stage') . tile('Won this season', (string)$won, $won + $lost ? round($won / ($won + $lost) * 100) . '% of decided deals' : '') . '</div><div class="kan" data-kan>';
foreach ($by as $s => $list) {
    $sum = 0; foreach ($list as $d) $sum += $V[$d['id']] ?? 0;
    echo '<section class="col" data-stage="' . h($s) . '"><h2>' . h($s) . ' <small>' . count($list) . ' · ' . short($sum) . '</small></h2>';
    foreach ($list as $d) {
        $days = $d['stage_at'] ? (int)((time() - strtotime($d['stage_at'])) / 86400) : 0;
        echo '<article class="deal" draggable="true" data-id="' . $d['id'] . '">' . a(u('deal', ['id' => $d['id']]), $d['title'], 'main') . '<span class="pn">' . h(name_of('partners', $d['partner_id'])) . '</span><b>' . money((float)($V[$d['id']] ?? 0)) . '</b>'
            . ($d['answer'] !== '' && $s !== 'Won' ? '<small class="ok">' . h($d['answer']) . '</small>' : ($d['next_step'] !== '' && !in_array($s, ['Won', 'Lost'], true) ? '<small>' . h($d['next_step']) . '</small>' : ''))
            . '<footer>' . person($d['owner_id']) . '<small class="' . ($days > 21 && in_array($s, OPEN_STAGES, true) ? 'late' : '') . '">' . n_of(max(0, $days), 'day') . ' here</small></footer>'
            . form_open('deal_stage', ['id' => $d['id']], 'mv') . '<label class="sr" for="s' . $d['id'] . '">Move to</label><select id="s' . $d['id'] . '" name="stage" data-auto>' . options(array_keys(STAGES), $s) . '</select></form></article>';
    }
    echo '</section>';
}
echo '</div><p class="hint">Drag a deal to another column, or use the list on the card.</p>';
page_end();
