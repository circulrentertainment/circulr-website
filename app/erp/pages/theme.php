<?php
// Admin, Theme: the main colour and the font of the website, and of the ERP itself.
const THEME_FOR = ['site' => 'Website', 'erp' => 'ERP'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $for = post('for'); $act = post('act');
    if (!isset(THEME_FOR[$for]) || !in_array($act, ['save', 'reset'], true)) redirect('theme');
    $color = $act === 'reset' ? THEME_COLOR : theme_hex(post('color', 20)); $font = $act === 'reset' ? '' : post('font', 60);
    if ($color === '') { flash('That isn’t a colour code. It has a # and 6 letters or numbers, such as #ec5100.', 'err'); redirect('theme'); }
    if ($font !== '' && !isset(THEME_FONTS[$font])) { flash('Choose a font from the list.', 'err'); redirect('theme'); }
    if ($for === 'site' && !theme_site_write($color, $font)) { flash('The website’s look couldn’t be saved, so nothing has changed. Publish the latest update in cPanel, then try again.', 'err'); redirect('theme'); }
    set_setting('theme_' . $for . '_color', $color); set_setting('theme_' . $for . '_font', $font);
    erp_log('theme_' . $act, $for . ' ' . $color . ' ' . $font);
    $orig = $color === THEME_COLOR && $font === '';
    flash($for === 'site' ? ($orig ? 'The website is back to its original look.' : 'The website’s new look is live. Refresh the website to see it.') : ($orig ? 'The ERP is back to its original look.' : 'The ERP has its new look.'));
    redirect('theme');
}
theme_fonts_allow(true);
page_start('Theme', 'theme');
echo head_row('COLOUR AND FONT', 'Theme', '<a class="btn" href="/" target="_blank" rel="noopener">Open the website</a>');
$site = is_dir(dirname(theme_site_file()));
foreach (THEME_FOR as $for => $name):
    [$color, $font] = theme_get($for); ?>
<form method="post" class="card th-card" data-theme-for="<?= $for ?>" data-font="<?= $for === 'site' ? '' : 'Montserrat' ?>">
  <?= csrf_field() ?><input type="hidden" name="for" value="<?= $for ?>">
  <div class="th-set">
    <div><h2><?= h($name) ?></h2><p class="hint"><?= $for === 'site' ? 'Changes every page of circulrentertainment.com for all visitors, as soon as you save. Each visitor can still switch between light and dark there.' : 'Changes this ERP for everyone who uses it, and the quote sheet app. For light or dark, use the switch at the top of any page.' ?></p></div>
    <label>Font style<select name="font" data-th-font>
      <option value="" data-url=""><?= $for === 'site' ? 'Original (Archivo and Montserrat)' : 'Original (Montserrat)' ?></option>
      <?php foreach (THEME_FONTS as $f => $x): if ($for === 'erp' && $f === 'Montserrat') continue; ?><option value="<?= h($f) ?>" data-url="<?= h(theme_font_url($f)) ?>" data-stack="<?= h(theme_font_stack($f)) ?>"<?= $f === $font ? ' selected' : '' ?>><?= h($f . ' · ' . $x[1]) ?></option><?php endforeach; ?>
    </select></label>
    <div class="th-color">
      <div class="th-wheel" data-th-wheel tabindex="0" role="slider" aria-label="Colour wheel. Arrow keys change the colour" aria-valuemin="0" aria-valuemax="359" aria-valuenow="0"><i></i></div>
      <div class="th-side">
        <label><?= $for === 'site' ? 'Main website colour' : 'Main ERP colour' ?> (hex code)<span class="th-hex"><i data-th-sw></i><input name="color" value="<?= h($color) ?>" maxlength="7" spellcheck="false" autocomplete="off" autocapitalize="off" data-th-hex required></span></label>
        <p class="hint th-bad" data-th-bad role="alert" hidden>Type a code such as #ec5100: a # and 6 letters (a to f) or numbers.</p>
        <label>Brightness<input type="range" min="5" max="100" value="100" data-th-v></label>
      </div>
    </div>
    <p class="imp-warn" data-th-warn role="status" hidden></p>
    <div class="th-do"><button class="btn pri" type="submit" name="act" value="save">Save <?= h($for === 'site' ? 'website' : 'ERP') ?> theme</button><button class="btn" type="submit" name="act" value="reset" formnovalidate data-th-reset="<?= h($for === 'site' ? 'Put the website back to its original orange and fonts?' : 'Put the ERP back to its original orange and font?') ?>">Back to original</button></div>
  </div>
  <div class="th-pre" aria-hidden="true"><span class="hint">Preview</span>
    <?php if ($for === 'site'): foreach (['dark', 'light'] as $m): ?>
    <div class="th-web <?= $m ?>"><small>Artists &nbsp; Events &nbsp; <u>Sponsorships</u></small><strong>Live shows,<br><em>done right</em></strong><p>Stand-up, music and creators.</p><span class="th-b">Book now</span><div class="th-foot">Let’s talk</div></div>
    <?php endforeach; else: ?>
    <div class="th-erp"><div><span>Dashboard</span><span class="on">Invoices</span><span>Expenses</span></div><div><strong>Sales invoices</strong><p>A line of text with <a>a link</a>.</p><span class="th-b">New invoice</span></div></div>
    <?php endif; ?>
  </div>
</form>
<?php endforeach; ?>
<p class="hint">Photos and logos keep their own colours. Invoices, vouchers, quotes and artist profile PDFs keep your original brand look. The Sponsorships ERP is separate and doesn’t change.</p>
<?php
page_end('theme.js');
