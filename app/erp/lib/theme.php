<?php
/*
 * The look of the website and of the ERP: one main colour and one font for each, chosen under Admin, Theme.
 * The website's pages are plain files, so its look is written to public_html/site/theme.css, which every page loads
 * after its own styles. The ERP's look is a few CSS variables printed in the head of each page.
 * With nothing chosen, both keep the original look.
 */

const THEME_COLOR = '#ec5100';
// The font's name => [how it is asked for from Google Fonts, what kind it is]
const THEME_FONTS = [
    'Archivo' => ['400..900', 'Modern'], 'Barlow' => ['400;500;600;700;800;900', 'Modern'], 'Bebas Neue' => ['400', 'Tall capitals'], 'Bricolage Grotesque' => ['300..800', 'Modern'],
    'Cabin' => ['400..700', 'Modern'], 'Cormorant Garamond' => ['300..700', 'Classic, with serifs'], 'DM Sans' => ['400..900', 'Modern'], 'DM Serif Display' => ['400', 'Classic, with serifs'],
    'Figtree' => ['400..900', 'Modern'], 'Fira Sans' => ['400;500;600;700;800;900', 'Modern'], 'IBM Plex Sans' => ['300..700', 'Modern'], 'Inter' => ['400..900', 'Modern'],
    'Josefin Sans' => ['300..700', 'Elegant'], 'Jost' => ['400..900', 'Elegant'], 'Karla' => ['300..800', 'Modern'], 'Lato' => ['400;700;900', 'Modern'], 'Lexend' => ['400..900', 'Modern'],
    'Libre Baskerville' => ['400;700', 'Classic, with serifs'], 'Lora' => ['400..700', 'Classic, with serifs'], 'Manrope' => ['300..800', 'Modern'], 'Merriweather' => ['400;700;900', 'Classic, with serifs'],
    'Montserrat' => ['400..900', 'Modern'], 'Mulish' => ['400..900', 'Modern'], 'Noto Sans' => ['400..900', 'Modern'], 'Nunito' => ['400..900', 'Rounded'], 'Open Sans' => ['300..800', 'Modern'],
    'Oswald' => ['300..700', 'Narrow'], 'Outfit' => ['400..900', 'Modern'], 'Playfair Display' => ['400..900', 'Classic, with serifs'], 'Plus Jakarta Sans' => ['300..800', 'Modern'],
    'Poppins' => ['400;500;600;700;800;900', 'Modern'], 'PT Serif' => ['400;700', 'Classic, with serifs'], 'Quicksand' => ['300..700', 'Rounded'], 'Raleway' => ['400..900', 'Elegant'],
    'Roboto' => ['400..900', 'Modern'], 'Roboto Condensed' => ['400..900', 'Narrow'], 'Roboto Slab' => ['400..900', 'Classic, with serifs'], 'Rubik' => ['400..900', 'Rounded'],
    'Source Sans 3' => ['400..900', 'Modern'], 'Space Grotesk' => ['300..700', 'Bold and techy'], 'Space Mono' => ['400;700', 'Typewriter'], 'Sora' => ['300..800', 'Modern'],
    'Syne' => ['400..800', 'Bold and techy'], 'Teko' => ['300..700', 'Narrow'], 'Ubuntu' => ['400;500;700', 'Rounded'], 'Unbounded' => ['400..900', 'Bold and techy'], 'Urbanist' => ['400..900', 'Modern'], 'Work Sans' => ['400..900', 'Modern'],
];
// Every orange shade in the website's drawings. They all move with the main colour.
const THEME_SHADES = '120600 1a0a02 1c0a02 2a0d00 2a1207 331104 3b1505 451a07 4a1a02 4d423b 4e1f0a 5a1e02 5a2408 5e4c43 6b2c0c 7d6a5f 8a2f00 a33c06 b03c00 c81e00 ec5100 ff7a2e ff8a45 ff9b5e ffb27d ffb98c ffd3b0 ffd9bd ffe9d8 fff1e4 fff4ea';

/** '#rrggbb' in small letters from #abc, ABC or #AABBCC, or '' when it is not a colour. */
function theme_hex(string $s): string
{
    $s = strtolower(ltrim(trim($s), '#'));
    if (preg_match('/^[0-9a-f]{3}$/D', $s)) $s = $s[0] . $s[0] . $s[1] . $s[1] . $s[2] . $s[2];
    return preg_match('/^[0-9a-f]{6}$/D', $s) ? '#' . $s : '';
}

/** @return int[] red, green, blue */
function theme_rgb(string $hex): array { return array_map('hexdec', str_split(ltrim($hex, '#'), 2)); }

/** How light a colour looks, 0 to 1 (WCAG). */
function theme_light(string $hex): float
{
    $l = 0.0;
    foreach ([0.2126, 0.7152, 0.0722] as $i => $w) { $c = theme_rgb($hex)[$i] / 255; $l += $w * ($c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4); }
    return $l;
}

/** The contrast between two colours, 1 to 21 (WCAG). */
function theme_contrast(string $a, string $b): float
{
    $x = theme_light($a); $y = theme_light($b);
    return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
}

/** @return float[] hue 0-360, saturation 0-1, lightness 0-1 */
function theme_hsl(string $hex): array
{
    [$r, $g, $b] = array_map(function ($c) { return $c / 255; }, theme_rgb($hex));
    $x = max($r, $g, $b); $n = min($r, $g, $b); $d = $x - $n; $l = ($x + $n) / 2;
    if ($d < 0.00001) return [0.0, 0.0, $l];
    if ($x === $r) $h = fmod(($g - $b) / $d + 6, 6); elseif ($x === $g) $h = ($b - $r) / $d + 2; else $h = ($r - $g) / $d + 4;
    return [$h * 60, $d / (1 - abs(2 * $l - 1)), $l];
}

function theme_from_hsl(float $h, float $s, float $l): string
{
    $h = fmod($h + 720, 360); $s = max(0.0, min(1.0, $s)); $l = max(0.0, min(1.0, $l));
    $o = '#';
    foreach ([0, 8, 4] as $n) { $k = fmod($n + $h / 30, 12); $o .= sprintf('%02x', (int)round(255 * ($l - $s * min($l, 1 - $l) * max(-1, min($k - 3, 9 - $k, 1))))); }
    return $o;
}

/** What one of the original orange shades becomes when the main colour is $to: as far from it as it was from the orange. */
function theme_shade(string $hex, string $to): string
{
    [$h0, $s0, $l0] = theme_hsl(THEME_COLOR); [$h1, $s1, $l1] = theme_hsl($to); [$h, $s, $l] = theme_hsl($hex);
    $l = $l <= $l0 ? $l / $l0 * $l1 : 1 - (1 - $l) / (1 - $l0) * (1 - $l1);
    return theme_from_hsl($h1 + $h - $h0, min(1, $s / $s0) * $s1, $l);
}

/** The colour, made darker (or lighter) until it can be read on $on. */
function theme_readable(string $hex, string $on, float $want): string
{
    [$h, $s, $l] = theme_hsl($hex);
    $step = theme_light($on) > 0.4 ? -0.01 : 0.01;
    while (theme_contrast($hex, $on) < $want && $l > 0 && $l < 1) { $l += $step; $hex = theme_from_hsl($h, $s, $l); }
    return $hex;
}

/** White or black, whichever suits words on this colour. White is kept wherever it can still be read. */
function theme_on(string $hex): string { return theme_contrast('#ffffff', $hex) >= 2.6 ? '#fff' : '#000'; }

function theme_font_url(string $font): string
{
    return 'https://fonts.googleapis.com/css2?family=' . str_replace(' ', '+', $font) . ':wght@' . THEME_FONTS[$font][0] . '&display=swap';
}

function theme_font_stack(string $font): string
{
    return "'" . $font . "'," . (strpos(THEME_FONTS[$font][1], 'serif') !== false ? 'Georgia,serif' : 'system-ui,sans-serif');
}

/** What is chosen for 'site' or 'erp': [colour, font]. The font is '' for the original one. */
function theme_get(string $for): array
{
    $c = theme_hex(setting('theme_' . $for . '_color')); $f = setting('theme_' . $for . '_font');
    return [$c === '' ? THEME_COLOR : $c, isset(THEME_FONTS[$f]) ? $f : ''];
}

/** The website's extra styles. */
function theme_site_css(string $color, string $font): string
{
    $o = "/* Written by the ERP (Admin, Theme). Change it there, not here. */\n";
    if ($font !== '') $o .= '@import url("' . theme_font_url($font) . "\");\n";
    $v = '';
    if ($font !== '') {
        $s = theme_font_stack($font);
        $v .= '--display:' . $s . ';--body:' . $s . ';--mono:' . $s . ';--font:' . $s . ';';
    }
    if ($color !== THEME_COLOR) {
        $rgb = function (string $h): string { return implode(',', theme_rgb($h)); };
        $v .= '--o:' . $color . ';--o-rgb:' . $rgb($color) . ';--glow:' . $rgb(theme_shade('#ff8c3c', $color)) . ';--beam:' . $rgb(theme_shade('#ff9655', $color)) . ';--on:' . theme_on($color)
            . ';--on2:' . (theme_contrast('#000000', $color) >= 4 ? '#000' : '#fff')
            . ';--orange:' . $color . ';--orange-lift:' . theme_shade('#ff6a1f', $color) . ';--orange-ink:' . theme_readable(theme_shade('#ff8a4d', $color), '#070129', 5.5) . ';--orange-wash:rgba(' . $rgb($color) . ',.16)'
            . ';--glass-bar-bg:linear-gradient(180deg,rgba(' . $rgb(theme_shade('#ff6a1f', $color)) . ',.92),rgba(' . $rgb($color) . ',.92));';
    }
    if ($v !== '') $o .= 'html:root{' . $v . "}\n";
    if ($font !== '') $o .= "html .disp,html h2,html h3,html h4{word-spacing:.1em}\n"; // the big headings are set tight for Archivo
    if ($color !== THEME_COLOR) {
        foreach (explode(' ', THEME_SHADES) as $x) {
            $n = '#' . $x === THEME_COLOR ? $color : theme_shade('#' . $x, $color);
            foreach (['fill', 'stroke', 'stop-color'] as $a) $o .= '[' . $a . '="#' . $x . '" i]{' . $a . ':' . $n . '}';
        }
        $o .= "\n";
    }
    return $o;
}

function theme_site_file(): string { return dirname(CIRCULR_APP) . '/public_html/site/theme.css'; }

/** Puts the website's look live. False when the file could not be written. */
function theme_site_write(string $color, string $font): bool
{
    $f = theme_site_file(); $t = $f . '.' . bin2hex(random_bytes(4)) . '.tmp';
    $css = theme_site_css($color, $font);
    if (@file_put_contents($t, $css) !== strlen($css)) { if (is_file($t)) @unlink($t); return false; }
    @chmod($t, 0644);
    if (@rename($t, $f)) return true;
    @unlink($t);
    return false;
}

/** The ERP's look, for the head of each of its pages. Nothing when it is the original. */
function theme_erp_head(): string
{
    if (!db()) return '';
    [$c, $f] = theme_get('erp');
    $v = ''; $o = ''; $k = '';
    if ($f !== '' && $f !== 'Montserrat') {
        $o .= '<link rel="stylesheet" href="' . h(theme_font_url($f)) . '">';
        $v .= '--font:' . theme_font_stack($f) . ';';
    }
    if ($c !== THEME_COLOR) {
        $dark = theme_readable($c, '#f4f1ec', 5.0);
        $v .= '--o:' . $c . ';--o-rgb:' . implode(',', theme_rgb($c)) . ';--on:' . theme_on($c) . ';--od:' . $dark . ';--odd:' . theme_readable($c, '#ffffff', 9.0) . ';--oh:' . theme_shade('#d44800', $c)
            . ';--os:' . (theme_on($c) === '#fff' ? theme_shade('#d04800', $c) : $c) . ';--ot:' . theme_readable($c, '#ffffff', 3.2) . ';--ol:' . theme_readable($c, '#0c0c0c', 6.0) . ';--ol2:' . theme_readable($c, '#0c0c0c', 7.5) . ';--o4:' . theme_shade('#e9a27f', $c);
        foreach (['t0' => 0.965, 't1' => 0.98, 't2' => 0.955, 't3' => 0.93] as $k => $l) { [$h, $s] = theme_hsl($c); $v .= ';--' . $k . ':' . theme_from_hsl($h, min(0.85, $s) * ($k === 't0' ? 0.35 : 1), $l); }
        $v .= ';';
        $k = '--od:' . theme_readable($c, '#221f1c', 6.0) . ';--odd:' . theme_readable($c, '#221f1c', 8.5) . ';--ot:' . theme_readable($c, '#221f1c', 5.0) . ';--o4:' . theme_shade('#8a4a28', $c);
        foreach (['t0' => 0.145, 't1' => 0.14, 't2' => 0.16, 't3' => 0.2] as $n => $l) { [$h, $s] = theme_hsl($c); $k .= ';--' . $n . ':' . theme_from_hsl($h, min(0.4, $s) * ($n === 't0' ? 0.3 : 1), $l); }
    }
    return $o . ($v === '' ? '' : '<style>:root{' . $v . '}' . ($k === '' ? '' : '@media screen{html[data-look=dark]{' . $k . '}}') . '</style>');
}

/** The look this browser was switched to, 'dark' or 'light'. */
function look(): string { return ($_COOKIE['circulr_look'] ?? '') === 'dark' ? 'dark' : 'light'; }

function look_attr(): string { return look() === 'dark' ? ' data-look="dark"' : ''; }

/** Remembers the choice for another year on each visit. A browser may drop one that only a script has saved after a week. */
function look_keep(): void
{
    if (!in_array($_COOKIE['circulr_look'] ?? '', ['dark', 'light'], true)) return;
    setcookie('circulr_look', look(), ['expires' => time() + 31536000, 'path' => '/', 'secure' => erp_is_https(), 'samesite' => 'Lax']);
}

/** The moon and sun switch at the top of every page. app.js works it. */
function look_switch(): string
{
    $dark = look() === 'dark';
    return '<button type="button" class="look" data-look-switch role="switch" aria-checked="' . ($dark ? 'true' : 'false') . '" aria-label="Dark theme" title="Light or dark theme"><svg class="moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 14.5A8.5 8.5 0 0 1 9.5 4 8.5 8.5 0 1 0 20 14.5z"/></svg>'
        . '<svg class="sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg></button>';
}

/** Lets the page load fonts from Google Fonts. Used only where one is needed. */
function theme_fonts_allow(bool $always = false): void
{
    if (!$always && in_array(theme_get('erp')[1], ['', 'Montserrat'], true)) return;
    foreach (headers_list() as $x) {
        if (stripos($x, 'Content-Security-Policy:') !== 0) continue;
        if (strpos($x, 'fonts.gstatic.com') !== false) return;
        header(str_replace("style-src 'self' 'unsafe-inline'", "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com", $x));
        return;
    }
}
