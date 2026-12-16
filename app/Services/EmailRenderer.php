<?php

namespace App\Services;

/**
 * Renders builder JSON ({settings, blocks}) into email-client-safe HTML
 * (table layout + inline styles). Merge tags stay in place and are
 * replaced per recipient by MessageComposer.
 */
class EmailRenderer
{
    public const BLOCK_TYPES = ['heading', 'text', 'button', 'image', 'divider', 'spacer', 'columns', 'social', 'html'];

    public static function defaultSettings(): array
    {
        return [
            'background' => '#f1f5f9',
            'content_background' => '#ffffff',
            'font' => 'Arial, Helvetica, sans-serif',
            'text_color' => '#1f2937',
            'link_color' => '#1d4ed8',
            'width' => 600,
        ];
    }

    public static function defaultDesign(): array
    {
        return [
            'settings' => static::defaultSettings(),
            'blocks' => [
                ['id' => 'b1', 'type' => 'heading', 'text' => 'Hello {{first_name}} 👋', 'level' => 1, 'align' => 'left', 'color' => ''],
                ['id' => 'b2', 'type' => 'text', 'html' => '<p>Write your message here. Use the panel on the left to add images, buttons and more.</p>', 'align' => 'left'],
                ['id' => 'b3', 'type' => 'button', 'text' => 'Learn more', 'url' => 'https://example.com', 'background' => '#1d4ed8', 'color' => '#ffffff', 'align' => 'left', 'radius' => 6],
            ],
        ];
    }

    /** Normalise untrusted builder input into a clean design array. */
    public static function normalize(mixed $design): array
    {
        $design = is_array($design) ? $design : [];
        $settings = array_merge(static::defaultSettings(), array_filter(
            array_intersect_key((array) ($design['settings'] ?? []), static::defaultSettings()),
            fn ($v) => is_scalar($v)
        ));
        foreach (['background', 'content_background', 'text_color', 'link_color'] as $c) {
            $settings[$c] = static::color($settings[$c], static::defaultSettings()[$c]);
        }
        $settings['width'] = max(320, min(800, (int) $settings['width']));
        $settings['font'] = preg_replace('/[^A-Za-z0-9 ,\'\-"]/', '', (string) $settings['font']) ?: static::defaultSettings()['font'];

        $blocks = [];
        foreach ((array) ($design['blocks'] ?? []) as $block) {
            if (is_array($block) && in_array($block['type'] ?? null, self::BLOCK_TYPES, true)) {
                $blocks[] = static::normalizeBlock($block);
            }
        }

        return ['settings' => $settings, 'blocks' => $blocks];
    }

    /**
     * Keep only the fields a block type uses, each coerced to its type (colours to #hex,
     * numbers to ints in range, alignment to left/center/right, HTML sanitized). The design
     * is echoed back into the builder page, so nothing unexpected may survive here.
     */
    protected static function normalizeBlock(array $b): array
    {
        $str = fn (string $k, int $max = 2000) => is_scalar($b[$k] ?? null) ? mb_substr((string) $b[$k], 0, $max) : '';
        $int = fn (string $k, int $min, int $max, int $default) => is_numeric($b[$k] ?? null) ? max($min, min($max, (int) $b[$k])) : $default;
        $align = fn (string $default) => in_array($b['align'] ?? null, ['left', 'center', 'right'], true) ? $b['align'] : $default;
        $hex = fn (string $k, string $default) => static::color(is_scalar($b[$k] ?? null) ? (string) $b[$k] : '', $default);

        $type = $b['type'];
        $out = ['id' => preg_replace('/[^A-Za-z0-9_-]/', '', $str('id', 40)) ?: uniqid('b'), 'type' => $type];

        return $out + match ($type) {
            'heading' => ['text' => $str('text', 500), 'level' => $int('level', 1, 3, 2), 'align' => $align('left'), 'color' => $hex('color', '')],
            'text' => ['html' => HtmlSanitizer::clean($str('html', 100000)), 'align' => $align('left')],
            'button' => ['text' => $str('text', 200), 'url' => $str('url', 2000), 'background' => $hex('background', '#1d4ed8'), 'color' => $hex('color', '#ffffff'), 'align' => $align('left'), 'radius' => $int('radius', 0, 40, 6)],
            'image' => ['src' => $str('src', 2000), 'alt' => $str('alt', 300), 'url' => $str('url', 2000), 'width' => $int('width', 10, 100, 100), 'align' => $align('center'), 'radius' => $int('radius', 0, 40, 0)],
            'divider' => ['color' => $hex('color', '#e5e7eb'), 'thickness' => $int('thickness', 1, 10, 1)],
            'spacer' => ['height' => $int('height', 4, 200, 24)],
            'columns' => ['left_html' => HtmlSanitizer::clean($str('left_html', 100000)), 'right_html' => HtmlSanitizer::clean($str('right_html', 100000))],
            'social' => ['align' => $align('center'), 'links' => collect(array_keys(self::SOCIAL))
                ->mapWithKeys(fn ($k) => [$k => is_scalar($b['links'][$k] ?? null) ? mb_substr((string) $b['links'][$k], 0, 500) : ''])->all()],
            'html' => ['html' => HtmlSanitizer::stripDangerous($str('html', 200000))],
        };
    }

    public static function render(array $design, ?string $previewText = null): string
    {
        $design = static::normalize($design);
        $s = $design['settings'];
        $width = (int) $s['width'];

        $rows = '';
        foreach ($design['blocks'] as $block) {
            $rows .= static::block($block, $s);
        }

        $preheader = $previewText
            ? '<div style="display:none;font-size:1px;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;mso-hide:all;">'.e($previewText).str_repeat('&#847;&zwnj;&nbsp;', 30).'</div>'
            : '';

        $fontCss = static::fontStack($s['font']);   // CSS-safe (only letters, digits, spaces, commas, quotes)
        $outlookFont = static::outlookFont($s['font']);
        $font = e($fontCss);
        $webFont = static::webFontLink($s['font']);
        $text = e($s['text_color']);
        $link = e($s['link_color']);
        $bg = e($s['background']);
        $cbg = e($s['content_background']);

        // Same line endings on every OS (Windows checkouts can turn the template into CRLF).
        $html = <<<HTML
<!DOCTYPE html>
<html lang="en" xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta http-equiv="X-UA-Compatible" content="IE=edge">
<title>{{subject}}</title>
{$webFont}
<style>
  body{margin:0;padding:0;background:{$bg};}
  a{color:{$link};}
  img{border:0;outline:none;text-decoration:none;max-width:100%;height:auto;}
  p{margin:0 0 12px 0;}
  @media only screen and (max-width:620px){
    .container{width:100% !important;}
    .col{display:block !important;width:100% !important;}
    .px{padding-left:20px !important;padding-right:20px !important;}
    .social td.pill{padding:5px 9px !important;}
    .social td.pill a{font-size:12px !important;}
  }
</style>
<!--[if mso]>
<style>td,th,p,h1,h2,h3,h4,li,a,span,div,strong,em,b,i{font-family:{$outlookFont} !important;}</style>
<![endif]-->
</head>
<body style="margin:0;padding:0;background:{$bg};">
{$preheader}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:{$bg};">
  <tr><td align="center" style="padding:24px 12px;">
    <table role="presentation" class="container" width="{$width}" cellpadding="0" cellspacing="0" border="0" style="width:{$width}px;max-width:100%;background:{$cbg};border-radius:8px;overflow:hidden;font-family:{$font};color:{$text};font-size:16px;line-height:1.7;">
{$rows}
    </table>
    <table role="presentation" class="container" width="{$width}" cellpadding="0" cellspacing="0" border="0" style="width:{$width}px;max-width:100%;font-family:{$font};">
      <tr><td class="px" align="center" style="padding:20px 32px;font-family:{$font};color:#6b7280;font-size:12px;line-height:1.7;">
        You are receiving this email because you subscribed to {{audience_name}}.<br>
        {{footer_address}}<br>
        <a href="{{unsubscribe_url}}" style="color:#6b7280;text-decoration:underline;">Unsubscribe</a>
        &nbsp;·&nbsp;
        <a href="{{webview_url}}" style="color:#6b7280;text-decoration:underline;">View in browser</a>
      </td></tr>
    </table>
  </td></tr>
</table>
</body>
</html>
HTML;

        return str_replace("\r\n", "\n", $html);
    }

    /** Social networks: key => [label, brand colour]. */
    public const SOCIAL = [
        'website' => ['Website', '#032ea1'],
        'facebook' => ['Facebook', '#1877f2'],
        'instagram' => ['Instagram', '#e4405f'],
        'x' => ['X', '#000000'],
        'linkedin' => ['LinkedIn', '#0a66c2'],
        'youtube' => ['YouTube', '#ff0000'],
        'tiktok' => ['TikTok', '#000000'],
        'telegram' => ['Telegram', '#229ed9'],
    ];

    /*
     * Outlook for Windows (Word engine) does not inherit font-family/colour/size from outer
     * tables and ignores padding on <a>. So every content cell and text element gets its own
     * inline font styles, and buttons/pills put padding + background on the <td>.
     * Line-height is 1.7 (1.5 for headings) so Khmer vowels and subscripts are not clipped.
     */
    protected static function block(array $b, array $s): string
    {
        $align = in_array($b['align'] ?? 'left', ['left', 'center', 'right'], true) ? ($b['align'] ?? 'left') : 'left';
        $font = e(static::fontStack($s['font']));
        $text = e($s['text_color']);
        $type = "font-family:{$font};color:{$text};font-size:16px;line-height:1.7;";
        $cell = 'padding:12px 32px;'.$type;

        switch ($b['type']) {
            case 'heading':
                $level = (int) ($b['level'] ?? 1);
                $level = in_array($level, [1, 2, 3], true) ? $level : 1;
                $size = [1 => 30, 2 => 24, 3 => 19][$level];
                $color = e(static::color($b['color'] ?? '', $s['text_color']));

                return '<tr><td class="px" align="'.$align.'" style="'.$cell.'"><h'.$level.' style="margin:0;font-family:'.$font.';font-size:'.$size.'px;line-height:1.5;font-weight:700;color:'.$color.';text-align:'.$align.';">'
                    .nl2br(e($b['text'] ?? '')).'</h'.$level.'></td></tr>';

            case 'text':
                return '<tr><td class="px" style="'.$cell.'text-align:'.$align.';">'.static::styleRichText($b['html'] ?? '', $s).'</td></tr>';

            case 'button':
                $bg = e(static::color($b['background'] ?? '', '#1d4ed8'));
                $fg = e(static::color($b['color'] ?? '', '#ffffff'));
                $radius = max(0, min(40, (int) ($b['radius'] ?? 6)));
                $url = static::url($b['url'] ?? '#');

                // Bulletproof button: background + padding on the <td> (Outlook honours that),
                // the <a> inside it. Outlook shows square corners; other clients round them.
                return '<tr><td class="px" align="'.$align.'" style="'.$cell.'">'
                    .'<table role="presentation" align="'.$align.'" cellpadding="0" cellspacing="0" border="0" style="border-collapse:separate;"><tr>'
                    .'<td align="center" valign="middle" bgcolor="'.$bg.'" style="background:'.$bg.';border-radius:'.$radius.'px;padding:13px 26px;mso-padding-alt:13px 26px;">'
                    .'<a href="'.e($url).'" target="_blank" style="display:inline-block;font-family:'.$font.';font-size:16px;font-weight:700;line-height:1.5;color:'.$fg.';text-decoration:none;">'
                    .e($b['text'] ?? 'Click here').'</a>'
                    .'</td></tr></table></td></tr>';

            case 'image':
                if (empty($b['src'])) {
                    return '';
                }
                $width = max(10, min(100, (int) ($b['width'] ?? 100)));
                $img = '<img src="'.e(static::url($b['src'])).'" alt="'.e($b['alt'] ?? '').'" width="'.(int) round(($s['width'] - 64) * $width / 100).'" border="0" style="display:inline-block;width:'.$width.'%;max-width:100%;height:auto;border:0;border-radius:'.max(0, (int) ($b['radius'] ?? 0)).'px;">';
                if (! empty($b['url'])) {
                    $img = '<a href="'.e(static::url($b['url'])).'" target="_blank">'.$img.'</a>';
                }

                return '<tr><td class="px" align="'.$align.'" style="'.$cell.'">'.$img.'</td></tr>';

            case 'divider':
                $color = e(static::color($b['color'] ?? '', '#e5e7eb'));
                $thick = max(1, min(10, (int) ($b['thickness'] ?? 1)));

                return '<tr><td class="px" style="padding:12px 32px;"><div style="border-top:'.$thick.'px solid '.$color.';height:0;line-height:0;font-size:0;">&nbsp;</div></td></tr>';

            case 'spacer':
                $h = max(4, min(200, (int) ($b['height'] ?? 24)));

                return '<tr><td style="height:'.$h.'px;line-height:'.$h.'px;font-size:0;">&nbsp;</td></tr>';

            case 'columns':
                return '<tr><td class="px" style="'.$cell.'"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>'
                    .'<td class="col" width="50%" valign="top" style="width:50%;padding-right:12px;'.$type.'">'.static::styleRichText($b['left_html'] ?? '', $s).'</td>'
                    .'<td class="col" width="50%" valign="top" style="width:50%;padding-left:12px;'.$type.'">'.static::styleRichText($b['right_html'] ?? '', $s).'</td>'
                    .'</tr></table></td></tr>';

            case 'social':
                // One <td> "pill" per link, brand colour, white bold text (Outlook-safe).
                $cells = [];
                foreach (self::SOCIAL as $key => [$label, $brand]) {
                    $url = trim((string) data_get($b, "links.$key", ''));
                    if ($url === '' || preg_match('~^https?://$~i', $url)) {
                        continue; // empty, or the "https://" placeholder
                    }
                    $cells[] = '<td class="pill" bgcolor="'.$brand.'" style="background:'.$brand.';border-radius:999px;padding:7px 14px;mso-padding-alt:7px 14px;">'
                        .'<a href="'.e(static::url($url)).'" target="_blank" style="font-family:'.$font.';font-size:13px;font-weight:700;line-height:18px;color:#ffffff;text-decoration:none;">'.$label.'</a></td>';
                }
                if (! $cells) {
                    return '';
                }
                $gap = '<td width="8" style="width:8px;font-size:0;line-height:0;">&nbsp;</td>';

                return '<tr><td class="px" align="'.$align.'" style="'.$cell.'">'
                    .'<table role="presentation" class="social" align="'.$align.'" cellpadding="0" cellspacing="0" border="0" style="border-collapse:separate;"><tr>'
                    .implode($gap, $cells)
                    .'</tr></table></td></tr>';

            case 'html':
                return '<tr><td class="px" style="'.$cell.'">'.($b['html'] ?? '').'</td></tr>';
        }

        return '';
    }

    /**
     * Inline font styles onto rich-text elements. The sanitizer strips every attribute from
     * these tags, so the bare tags (<p>, <li>...) can be matched exactly and safely.
     */
    protected static function styleRichText(string $html, array $s): string
    {
        if ($html === '') {
            return '';
        }

        $font = e(static::fontStack($s['font']));
        $text = e($s['text_color']);
        $link = e($s['link_color']);
        $base = "font-family:{$font};color:{$text};";
        $body = $base.'font-size:16px;line-height:1.7;';

        $styles = [
            'p' => 'margin:0 0 12px 0;'.$body,
            'li' => 'margin:0 0 6px 0;'.$body,
            'ul' => 'margin:0 0 12px 24px;padding:0;'.$body,
            'ol' => 'margin:0 0 12px 24px;padding:0;'.$body,
            'blockquote' => 'margin:0 0 12px 0;padding:0 0 0 12px;border-left:3px solid #e5e7eb;'.$body,
            'div' => $body,
            'h1' => 'margin:0 0 12px 0;'.$base.'font-size:28px;line-height:1.5;font-weight:700;',
            'h2' => 'margin:0 0 12px 0;'.$base.'font-size:22px;line-height:1.5;font-weight:700;',
            'h3' => 'margin:0 0 10px 0;'.$base.'font-size:19px;line-height:1.5;font-weight:700;',
            'h4' => 'margin:0 0 8px 0;'.$base.'font-size:17px;line-height:1.5;font-weight:700;',
        ];

        $html = preg_replace_callback('~<(p|li|ul|ol|blockquote|div|h[1-4])>~i', fn ($m) => '<'.$m[1].' style="'.$styles[strtolower($m[1])].'">', $html);

        // Links keep the link colour in Outlook.
        return preg_replace('~<a\s(?![^>]*\bstyle=)~i', '<a style="color:'.$link.';font-family:'.$font.';" ', $html);
    }

    /** Free Google Fonts used as fallbacks for Khmer fonts: name in the stack => css2 "family" value. */
    private const WEB_FONTS = [
        'kantumruy pro' => 'Kantumruy+Pro:wght@400;700',
        'siemreap' => 'Siemreap',
        'battambang' => 'Battambang:wght@400;700',
        'moul' => 'Moul',
    ];

    /**
     * <link> to Google Fonts for the web fonts in the stack, for clients that load them
     * (Apple Mail, iOS Mail). Gmail and Outlook ignore it and use the next font in the stack.
     */
    public static function webFontLink(string $font): string
    {
        $families = [];
        foreach (explode(',', $font) as $f) {
            $key = strtolower(trim(str_replace(['"', "'"], '', $f)));
            if (isset(self::WEB_FONTS[$key])) {
                $families[] = 'family='.self::WEB_FONTS[$key];
            }
        }

        return $families
            ? '<!--[if !mso]><!--><link href="https://fonts.googleapis.com/css2?'.implode('&amp;', array_unique($families)).'&amp;display=swap" rel="stylesheet"><!--<![endif]-->'
            : '';
    }

    /**
     * Outlook for Windows only tries the FIRST font of a stack; if it isn't installed it drops to
     * its default (DaunPenh for Khmer text). So for Outlook use the first desktop-installed font
     * of the stack (a Windows font or a Khmer OS font), never a web-only font.
     */
    public static function outlookFont(string $font): string
    {
        $windows = ['khmer ui', 'leelawadee ui', 'segoe ui', 'arial', 'verdana', 'tahoma', 'georgia', 'trebuchet ms', 'times new roman', 'courier new', 'calibri'];

        foreach (explode(',', $font) as $f) {
            $f = trim(str_replace(['"', "'"], '', $f));
            $name = strtolower($f);
            // Windows fonts, plus the Khmer OS family that most Cambodian PCs have installed
            // (chosen on purpose so Outlook matches the design; PCs without it get DaunPenh).
            // Web-only fonts (Kantumruy Pro, Siemreap, Noto Sans Khmer...) are skipped.
            if (in_array($name, $windows, true) || str_starts_with($name, 'khmer os')) {
                return static::fontStack(implode(', ', array_unique([$f, 'Khmer UI', 'Arial', 'sans-serif'])));
            }
        }

        return 'Arial, sans-serif';
    }

    /** "Khmer UI, Noto Sans Khmer, Arial" -> "'Khmer UI', 'Noto Sans Khmer', Arial" (multi-word names quoted). */
    public static function fontStack(string $font): string
    {
        $generic = ['serif', 'sans-serif', 'monospace', 'cursive', 'fantasy', 'system-ui'];

        return collect(explode(',', $font))
            ->map(fn ($f) => trim(str_replace(['"', "'"], '', $f)))
            ->filter()
            ->map(fn ($f) => str_contains($f, ' ') && ! in_array(strtolower($f), $generic, true) ? "'{$f}'" : $f)
            ->implode(', ') ?: 'Arial, sans-serif';
    }

    public static function color(?string $value, string $fallback): string
    {
        $value = trim((string) $value);

        return preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $value) ? $value : $fallback;
    }

    public static function url(?string $url): string
    {
        $url = trim((string) $url);

        return HtmlSanitizer::safeUrl($url) ? $url : '#';
    }
}
