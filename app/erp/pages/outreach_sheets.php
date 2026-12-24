<?php
// Every quote sheet. Owner only: they hold artists' prices.
$rows = sheet_rows_all();
page_start('Quote Sheets', 'outreach');
echo head_row('ARTISTS', 'Quote Sheets', btn(url('outreach_artists'), 'Back to artists') . btn(url('outreach_counts'), 'Follower counts') . btn(url('outreach_sheet', ['new' => 1]), '+ New quote sheet') . btn(url('outreach_sheet', ['new' => 'file']), 'Upload a quote sheet', true)) . pf_auto();
?>
<p class="lead">Price lists you can edit, download as a branded PDF or share by link. Follower columns update by themselves on the 1st of each month. Prices only change when you change them.</p>
<section class="card flush"><?php if (!$rows): ?><p class="empty">No quote sheets yet. Click “Upload a quote sheet” to bring in the ones you have.</p><?php else: ?><div class="tw"><table class="t"><thead><tr><th scope="col">Quote sheet</th><th scope="col">Artists</th><th scope="col">Columns</th><th scope="col">Last edited</th><th scope="col">Share link</th><th scope="col"><span class="sr">Open</span></th></tr></thead><tbody>
<?php foreach ($rows as $s): $u = h(url('outreach_sheet', ['id' => $s['id']])); ?>
<tr><th scope="row"><a href="<?= $u ?>"><?= h($s['title']) ?></a><?php if ($s['sub'] !== ''): ?><br><span class="small muted"><?= h($s['sub']) ?></span><?php endif; ?></th><td><?= count($s['data']['rows']) ?></td><td class="small"><?= h(implode(', ', array_column($s['data']['cols'], 1))) ?></td><td class="nowrap"><?= h(nice_date(substr($s['updated_at'], 0, 10))) ?></td><td><?= $s['token'] !== '' ? '<span class="chip s-paid">On</span>' : '<span class="chip s-draft">Off</span>' ?></td>
<td class="nowrap"><a class="btn sm" href="<?= $u ?>" aria-label="<?= h('Open ' . $s['title']) ?>">Open</a> <a class="btn sm" href="<?= h(url('outreach_sheet', ['id' => $s['id'], 'edit' => 1])) ?>" aria-label="<?= h('Edit ' . $s['title']) ?>">Edit</a></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<?php
page_end(['profile.js']);
