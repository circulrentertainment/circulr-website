<?php
page('Mailings', 'mailings', 'Sell', btn(eu('mailings'), 'New mailing', true)); $R = []; foreach (rows('mailings', '1', [], 'id DESC') as $m) $R[] = [a(u('mailing', ['id' => $m['id']]), $m['title'], 'main') . '<br><small>' . h($m['subject']) . '</small>', h(implode(', ', array_filter([$m['tier'], $m['segment']])) ?: 'Everyone'), n_of(count(json_decode((string)$m['sent'], true) ?: []), 'person', 'people')];
echo '<section class="card">' . tbl(['Mailing', 'For', 'Sent to'], $R, 'Write once, then send it to each person from your own email or WhatsApp.') . '</section>'; page_end();
