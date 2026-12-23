<?php
// The lines of an invoice, bill or quote: artist or service, what it was, city, code, quantity, rate and GST.

const LINE_GST_RATES = ['0', '5', '12', '18', '28'];

/** Reads the lines from the form. $prodById: every product, by id. */
function lines_from_post(array $prodById): array
{
    $L = $_POST['l'] ?? [];
    $lines = [];
    foreach ((array)($L['work'] ?? []) as $i => $w) {
        $isNewArtist = ($L['product_id'][$i] ?? '') === 'new';
        $pid = (int)($L['product_id'][$i] ?? 0);
        $pr = $isNewArtist ? null : ($prodById[$pid] ?? null);
        $newArtist = $isNewArtist ? clean_text($L['new_artist'][$i] ?? '', 200) : '';
        if ($isNewArtist && $newArtist !== '') $pr = ['name' => $newArtist];
        $row = [
            'product_id' => ($pr && !$isNewArtist) ? $pid : null,
            'new_artist' => $isNewArtist ? $newArtist : null,
            'work' => clean_text($w, 200),
            'city' => clean_text($L['city'][$i] ?? '', 80),
            'sac' => preg_replace('/[^0-9]/', '', clean_text($L['sac'][$i] ?? '', 10)),
            'qty' => to_num($L['qty'][$i] ?? 1) ?: 1,
            'rate' => to_num($L['rate'][$i] ?? 0),
            'gst_rate' => in_array((string)($L['gst_rate'][$i] ?? '18'), LINE_GST_RATES, true) ? (float)$L['gst_rate'][$i] : 18.0,
        ];
        $row['description'] = line_description($pr, $row['work'], $row['city']);
        if ($row['description'] === '' && $row['rate'] == 0) continue;
        $lines[] = $row;
    }
    return $lines;
}

/** Adds the artists or services typed as new to the catalogue, and gives their lines the id. */
function lines_new_artists(array $lines): array
{
    foreach ($lines as &$ln) {
        if ($ln['new_artist'] === null) continue;
        $found = q('SELECT id FROM erp_products WHERE LOWER(name) = LOWER(?) LIMIT 1', [$ln['new_artist']])->fetchColumn();
        if (!$found) {
            q("INSERT INTO erp_products (code, name, category, city, sac, gst_rate, active, source, created_at) VALUES (?, ?, 'Added in ERP', ?, ?, ?, 1, 'erp', NOW())",
              [next_product_code(), $ln['new_artist'], $ln['city'], $ln['sac'], $ln['gst_rate']]);
            $found = db()->lastInsertId();
            erp_log('artist_added', $ln['new_artist']);
        }
        $ln['product_id'] = (int)$found;
    }
    unset($ln);
    return $lines;
}

/** The lines as form fields. $fee is the catalogue's usual price that fills the rate in: client_fee or artist_fee. */
function lines_fields(array $lines, string $fee): string
{
    $groups = [];
    foreach (products() as $p) $groups[$p['category'] ?: 'Other'][] = $p;
    ksort($groups);
    if (isset($groups['Services'])) $groups = ['Services' => $groups['Services']] + $groups; // services first, then artists
    $works = ['Corporate Show', 'Brand Work', 'College Fest', 'Wedding', 'Private Party', 'Club Gig', 'Concert', 'Content Collaboration', 'Hosting', 'Travel & Stay'];
    foreach (q("SELECT DISTINCT work FROM erp_invoice_lines WHERE work <> '' ORDER BY work LIMIT 100")->fetchAll(PDO::FETCH_COLUMN) as $w) if (!in_array($w, $works, true)) $works[] = $w;
    ob_start(); ?>
    <datalist id="works"><?php foreach ($works as $w) echo '<option value="' . h($w) . '">'; ?></datalist>
    <div class="lines" data-lines>
    <?php foreach ($lines as $l): ?>
      <div class="line">
        <div class="l-art"><label>Artist or service<select name="l[product_id][]" data-prod><option value="">— Neither (type it in “What”) —</option>
          <?php if (can('products', 'add')): ?><option value="new"<?= ($l['new_artist'] ?? null) !== null ? ' selected' : '' ?>>+ New artist or service (type the name)</option><?php endif; ?>
          <?php foreach ($groups as $cat => $ps): ?><optgroup label="<?= h($cat) ?>"><?php foreach ($ps as $p): ?><option value="<?= (int)$p['id'] ?>" data-name="<?= h($p['name']) ?>" data-sac="<?= h($p['sac']) ?>" <?= (float)($p[$fee] ?? 0) > 0 ? 'data-fee="' . h(plain_num($p[$fee])) . '" ' : '' ?>data-gst="<?= h(rtrim(rtrim((string)$p['gst_rate'], '0'), '.')) ?>"<?= (int)$p['id'] === (int)($l['product_id'] ?? 0) ? ' selected' : '' ?>><?= h($p['name']) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?>
        </select></label>
          <input name="l[new_artist][]" value="<?= h((string)($l['new_artist'] ?? '')) ?>" maxlength="200" placeholder="Name of the artist or service" aria-label="New artist or service" data-newart<?= ($l['new_artist'] ?? null) !== null ? '' : ' hidden' ?>></div>
        <div class="l-work"><label>What<select data-worksel hidden><option value="">Choose…</option><?php foreach ($works as $w) echo '<option>' . h($w) . '</option>'; ?><option value="__other">+ Something else (type it)</option></select>
          <input name="l[work][]" value="<?= h($l['work'] ?? '') ?>" maxlength="200" list="works" placeholder="Corporate Show" aria-label="What it was" data-work></label></div>
        <label class="l-city">City<input name="l[city][]" value="<?= h($l['city'] ?? '') ?>" maxlength="80" placeholder="Mumbai" data-city></label>
        <label class="l-sac">HSN/SAC<input name="l[sac][]" value="<?= h($l['sac']) ?>" maxlength="10" inputmode="numeric"></label>
        <label class="l-qty">Qty<input name="l[qty][]" value="<?= h((float)$l['qty'] ? plain_num($l['qty']) : '1') ?>" inputmode="decimal" data-qty></label>
        <label class="l-rate">Rate (₹)<input name="l[rate][]" value="<?= (float)$l['rate'] ? h(plain_num($l['rate'])) : '' ?>" inputmode="decimal" class="rate" data-rate></label>
        <label class="l-gst">GST<select name="l[gst_rate][]" data-gstsel><?php foreach (LINE_GST_RATES as $g) echo '<option value="' . $g . '"' . ((float)$g === (float)$l['gst_rate'] ? ' selected' : '') . '>' . $g . '%</option>'; ?></select></label>
        <button type="button" class="x l-x" data-remove aria-label="Remove this line">×</button>
        <p class="l-prints">Prints as: <b data-prints>—</b></p>
      </div>
    <?php endforeach; ?>
    </div>
<?php
    return (string)ob_get_clean();
}
