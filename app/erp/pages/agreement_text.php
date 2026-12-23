<?php
// The agreement wording for the invoice form as it stands now, while it is being typed. Saves nothing.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('invoices');
$prodById = [];
foreach (products(false) as $p) $prodById[(int)$p['id']] = $p;
$lines = lines_from_post($prodById);
[$dealId] = job_from_post();
$deal = $dealId ? deal($dealId) : null;
$party = ($_POST['party_id'] ?? '') === 'new' ? post('np_name', 200) : post('bill_name', 200);
$type = post('agree_type', 5);
if (post('agree_auto_type', 1) === '1') $type = invoice_agreement_type($lines, $deal);
$c = contract_draft(invoice_as_deal($lines, $party, post('event_ref', 200), $type === 'brand' ? 'brand' : 'show', $deal), null);
json_out(['title' => $c['title'], 'body' => $c['body'], 'type' => $type === 'brand' ? 'brand' : 'show', 'gaps' => contract_gaps($c['body'])]);
