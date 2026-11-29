<?php
declare(strict_types=1);
namespace App\Helpers;

/**
 * Sinh ảnh minh họa SVG (sản phẩm, banner, môn thể thao, áo thi đấu) cho dữ liệu mẫu.
 * Đây chỉ là ảnh tạm: quản trị viên thay bằng ảnh thật (JPG/PNG/WEBP) ở trang Quản lý sản phẩm / Cài đặt.
 */
final class PlaceholderArt
{
    // ---------- tiện ích màu ----------
    public static function shade(string $hex, float $f): string
    {
        $hex = ltrim($hex, '#');
        [$r, $g, $b] = [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
        $mix = $f < 0 ? 0 : 255;
        $f = abs($f);
        return sprintf('#%02X%02X%02X', (int) round($r + ($mix - $r) * $f), (int) round($g + ($mix - $g) * $f), (int) round($b + ($mix - $b) * $f));
    }

    private static function isLight(string $hex): bool
    {
        $hex = ltrim($hex, '#');
        return (0.299 * hexdec(substr($hex, 0, 2)) + 0.587 * hexdec(substr($hex, 2, 2)) + 0.114 * hexdec(substr($hex, 4, 2))) > 170;
    }

    // ---------- hình sản phẩm (tâm 400,400) ----------
    public static function shape(string $art, string $c): string
    {
        $d = self::shade($c, -0.28);
        $l = self::shade($c, 0.35);
        $trim = self::isLight($c) ? '#101B35' : '#FFFFFF';
        switch ($art) {
            case 'shoe':
                return <<<SVG
<path d="M150 505 C150 548 176 568 216 568 L612 568 C656 568 682 548 688 516 L672 494 L170 494 Z" fill="#FFFFFF" stroke="#C9D1E0" stroke-width="3"/>
<path d="M158 540 C180 560 210 562 240 562 L600 562 C640 562 668 552 681 528" fill="none" stroke="$d" stroke-width="6" stroke-linecap="round"/>
<path d="M175 496 C163 452 160 410 186 372 C206 346 250 336 300 333 C330 331 346 356 380 373 C420 393 470 401 520 421 C580 446 640 461 672 496 Z" fill="$c"/>
<path d="M175 496 C163 452 160 410 186 372 C200 392 214 420 226 460 L232 496 Z" fill="$d"/>
<path d="M232 470 C330 470 430 452 522 410" fill="none" stroke="$trim" stroke-width="22" stroke-linecap="round" opacity=".92"/>
<path d="M200 346 C232 331 270 327 300 333 C286 352 240 354 200 346 Z" fill="$d"/>
<g stroke="$trim" stroke-width="9" stroke-linecap="round" opacity=".95"><path d="M330 381L366 360"/><path d="M372 399L408 378"/><path d="M414 415L450 394"/><path d="M458 429L494 408"/></g>
<path d="M590 446 C625 458 655 474 672 496 L612 496 Q605 470 590 446Z" fill="$d" opacity=".55"/>
SVG;
            case 'jersey':
                return <<<SVG
<path d="M300 190 L236 214 L146 300 L214 352 L250 320 L250 604 L550 604 L550 320 L586 352 L654 300 L564 214 L500 190 Q400 262 300 190 Z" fill="$c"/>
<path d="M146 300 L214 352 L196 372 L124 322 Z" fill="$d"/><path d="M654 300 L586 352 L604 372 L676 322 Z" fill="$d"/>
<path d="M300 190 Q400 262 500 190" fill="none" stroke="$trim" stroke-width="14" stroke-linecap="round"/>
<rect x="250" y="470" width="300" height="26" fill="$trim" opacity=".9"/>
<circle cx="470" cy="300" r="22" fill="$trim" opacity=".95"/><circle cx="470" cy="300" r="10" fill="$c"/>
<text x="400" y="440" text-anchor="middle" font-family="Arial Narrow, Arial, Helvetica, sans-serif" font-weight="800" font-size="150" fill="$trim" opacity=".18">10</text>
SVG;
            case 'jacket':
                return <<<SVG
<path d="M300 186 L226 214 L138 330 L118 566 L186 576 L214 404 L250 366 L250 618 L550 618 L550 366 L586 404 L614 576 L682 566 L662 330 L574 214 L500 186 Q400 232 300 186 Z" fill="$c"/>
<path d="M300 186 Q400 232 500 186 L500 150 Q400 188 300 150 Z" fill="$d"/>
<path d="M400 205 L400 618" stroke="$trim" stroke-width="8" opacity=".9"/>
<rect x="250" y="520" width="300" height="22" fill="$trim" opacity=".85"/>
<path d="M118 566 L186 576 L190 544 L122 534Z" fill="$d"/><path d="M682 566 L614 576 L610 544 L678 534Z" fill="$d"/>
<rect x="276" y="470" width="62" height="12" rx="6" fill="$d"/><rect x="462" y="470" width="62" height="12" rx="6" fill="$d"/>
SVG;
            case 'shorts':
                return <<<SVG
<path d="M240 230 L560 230 L586 316 L612 560 L444 560 L400 372 L356 560 L188 560 L214 316 Z" fill="$c"/>
<rect x="240" y="230" width="320" height="42" rx="8" fill="$d"/>
<path d="M400 372 L400 272" stroke="$d" stroke-width="6"/>
<path d="M226 330 L196 560" stroke="$trim" stroke-width="16" opacity=".9"/><path d="M574 330 L604 560" stroke="$trim" stroke-width="16" opacity=".9"/>
<path d="M332 244 L316 292 M468 244 L484 292" stroke="$trim" stroke-width="5" stroke-linecap="round" opacity=".8"/>
SVG;
            case 'football':
                return <<<SVG
<circle cx="400" cy="400" r="210" fill="#FFFFFF" stroke="#C9D1E0" stroke-width="4"/>
<path d="M400 318 L478 374 L448 466 L352 466 L322 374 Z" fill="$c"/>
<g fill="$c" opacity=".92"><path d="M400 318 L400 252 L452 212 L486 250 L478 374Z" opacity=".0"/>
<path d="M478 374 L546 352 L590 400 L560 470 L448 466Z" opacity=".0"/></g>
<g stroke="$c" stroke-width="7" stroke-linecap="round" fill="none"><path d="M400 318 L400 224"/><path d="M478 374 L564 338"/><path d="M448 466 L504 548"/><path d="M352 466 L296 548"/><path d="M322 374 L236 338"/></g>
<g fill="$c"><path d="M400 190 L444 206 L430 244 L370 244 L356 206 Z" transform="translate(0,-8)"/><path d="M590 330 L610 372 L584 402 L548 388 L552 340 Z"/><path d="M210 330 L190 372 L216 402 L252 388 L248 340 Z"/><path d="M500 560 L548 566 L560 606 L520 624 L490 596 Z" transform="translate(-30,-22)"/><path d="M300 560 L252 566 L240 606 L280 624 L310 596 Z" transform="translate(30,-22)"/></g>
SVG;
            case 'basketball':
                return <<<SVG
<circle cx="400" cy="400" r="210" fill="$c"/>
<g fill="none" stroke="#1B1B1F" stroke-width="9"><path d="M190 400 H610"/><path d="M400 190 V610"/><path d="M252 252 C330 330 330 470 252 548"/><path d="M548 252 C470 330 470 470 548 548"/></g>
<circle cx="400" cy="400" r="210" fill="none" stroke="$d" stroke-width="8"/>
SVG;
            case 'volleyball':
                return <<<SVG
<defs><clipPath id="vb"><circle cx="400" cy="400" r="210"/></clipPath></defs>
<circle cx="400" cy="400" r="210" fill="#FFFFFF"/>
<g clip-path="url(#vb)"><path d="M180 330 C300 250 470 250 640 360 L640 430 C470 330 300 330 180 410Z" fill="$c"/>
<path d="M270 190 C330 300 330 480 250 620 L330 640 C410 500 410 300 350 170Z" fill="#FACC15"/>
<path d="M610 230 C500 290 440 400 470 640 L560 640 C540 480 580 360 680 300Z" fill="$c" opacity=".85"/></g>
<circle cx="400" cy="400" r="210" fill="none" stroke="#C9D1E0" stroke-width="5"/>
SVG;
            case 'tennisball':
                return <<<SVG
<defs><clipPath id="tb"><circle cx="400" cy="400" r="190"/></clipPath></defs>
<circle cx="400" cy="400" r="190" fill="#D9E21F"/>
<g clip-path="url(#tb)" fill="none" stroke="#FFFFFF" stroke-width="12"><path d="M170 250 C300 330 300 470 170 550"/><path d="M630 250 C500 330 500 470 630 550"/></g>
<circle cx="400" cy="400" r="190" fill="none" stroke="#A9B215" stroke-width="6"/>
SVG;
            case 'racket':
                return <<<SVG
<g transform="rotate(-32 400 400)">
<defs><clipPath id="rk"><ellipse cx="400" cy="270" rx="108" ry="142"/></clipPath></defs>
<rect x="388" y="400" width="24" height="160" fill="#6B7280"/><rect x="380" y="540" width="40" height="120" rx="12" fill="$d"/>
<path d="M392 400 L330 380 M408 400 L470 380" stroke="$c" stroke-width="10"/>
<ellipse cx="400" cy="270" rx="108" ry="142" fill="#FFFFFF" fill-opacity=".35"/>
<g clip-path="url(#rk)" stroke="#9AA4B8" stroke-width="2.4"><path d="M300 120V420M330 120V420M360 120V420M390 120V420M420 120V420M450 120V420M480 120V420"/><path d="M280 150H520M280 180H520M280 210H520M280 240H520M280 270H520M280 300H520M280 330H520M280 360H520M280 390H520"/></g>
<ellipse cx="400" cy="270" rx="108" ry="142" fill="none" stroke="$c" stroke-width="18"/>
<path d="M330 400 L400 360 L470 400" fill="none" stroke="$c" stroke-width="14"/>
</g>
SVG;
            case 'bag':
                return <<<SVG
<path d="M300 250 C300 160 500 160 500 250" fill="none" stroke="$d" stroke-width="22" stroke-linecap="round"/>
<rect x="220" y="240" width="360" height="360" rx="64" fill="$c"/>
<path d="M220 330 H580" stroke="$d" stroke-width="8"/>
<rect x="290" y="400" width="220" height="150" rx="30" fill="$d"/>
<path d="M300 440 H500" stroke="$trim" stroke-width="7" opacity=".85"/>
<path d="M250 285 H550" stroke="$trim" stroke-width="7" stroke-dasharray="4 14" stroke-linecap="round" opacity=".9"/>
<path d="M230 520 C150 520 150 400 230 400" fill="none" stroke="$d" stroke-width="18"/>
SVG;
            case 'bottle':
                return <<<SVG
<rect x="352" y="196" width="96" height="62" rx="16" fill="$d"/>
<rect x="372" y="152" width="56" height="52" rx="10" fill="#1B1B1F"/>
<path d="M356 258 H444 C500 280 510 330 510 372 V568 C510 598 488 620 458 620 H342 C312 620 290 598 290 568 V372 C290 330 300 280 356 258Z" fill="$c"/>
<rect x="290" y="380" width="220" height="130" fill="$trim" opacity=".92"/>
<path d="M290 540 H510" stroke="$d" stroke-width="6"/>
<path d="M328 300 C316 340 316 440 322 540" fill="none" stroke="#FFFFFF" stroke-width="10" stroke-linecap="round" opacity=".35"/>
SVG;
            case 'cap':
                return <<<SVG
<path d="M236 436 C232 306 328 244 414 244 C504 244 584 312 580 436 Z" fill="$c"/>
<path d="M414 244 C380 300 372 372 380 436 M414 244 C450 300 466 372 456 436" fill="none" stroke="$d" stroke-width="5"/>
<path d="M196 440 C256 488 440 508 648 456 C604 410 300 402 196 440 Z" fill="$d"/>
<circle cx="414" cy="244" r="14" fill="$d"/>
<rect x="352" y="330" width="130" height="50" rx="10" fill="$trim" opacity=".92"/>
SVG;
            case 'gloves':
                return <<<SVG
<g fill="$c" stroke="$d" stroke-width="5">
<rect x="270" y="190" width="56" height="230" rx="28"/><rect x="336" y="150" width="58" height="260" rx="29"/><rect x="404" y="140" width="58" height="270" rx="29"/><rect x="472" y="164" width="56" height="246" rx="28"/>
<path d="M270 400 H528 V520 C528 590 480 620 400 620 C320 620 270 580 270 500Z"/>
<rect x="190" y="360" width="60" height="180" rx="30" transform="rotate(-28 220 450)"/>
</g>
<rect x="290" y="560" width="220" height="60" rx="10" fill="$d"/>
<path d="M300 470 H500" stroke="$trim" stroke-width="8" opacity=".85"/>
SVG;
            case 'dumbbell':
                return <<<SVG
<rect x="250" y="384" width="300" height="32" rx="10" fill="#8B93A5"/>
<rect x="192" y="302" width="64" height="196" rx="18" fill="$c"/><rect x="146" y="338" width="48" height="124" rx="14" fill="$d"/>
<rect x="544" y="302" width="64" height="196" rx="18" fill="$c"/><rect x="606" y="338" width="48" height="124" rx="14" fill="$d"/>
<path d="M330 380 V420 M370 380 V420 M410 380 V420 M450 380 V420 M490 380 V420" stroke="#5E667A" stroke-width="4"/>
SVG;
        }
        return '<rect x="260" y="260" width="280" height="280" rx="40" fill="' . $c . '"/>';
    }

    // ---------- khung ảnh sản phẩm ----------
    public static function product(string $art, string $color, string $view = 'main', string $accent = '#FF6B35'): string
    {
        $shape = self::shape($art, $color);
        $bg = ['main' => ['#F4F6FA', '#E6EBF4'], 'angle' => ['#E7ECF6', '#D5DDEC'], 'detail' => ['#101B35', '#1B2B52']][$view] ?? ['#F4F6FA', '#E6EBF4'];
        $extra = '';
        $transform = 'translate(0,0)';
        if ($view === 'angle') {
            $transform = 'rotate(-9 400 400) translate(-20,-10) scale(1.04)';
            $extra = '<path d="M520 0 L800 0 L800 360 Z" fill="' . $accent . '" opacity=".92"/><path d="M0 800 L0 610 L260 800 Z" fill="#101B35" opacity=".9"/>';
        } elseif ($view === 'detail') {
            $transform = 'translate(-260,-250) scale(1.65)';
            $extra = '<path d="M0 700 L800 520 L800 800 L0 800Z" fill="#FFFFFF" opacity=".05"/>';
        } else {
            $extra = '<ellipse cx="400" cy="640" rx="250" ry="26" fill="#101B35" opacity=".10"/>';
        }
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 800 800" width="800" height="800">'
            . '<defs><linearGradient id="bg" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="' . $bg[0] . '"/><stop offset="1" stop-color="' . $bg[1] . '"/></linearGradient></defs>'
            . '<rect width="800" height="800" fill="url(#bg)"/>' . $extra
            . '<g transform="' . $transform . '">' . $shape . '</g></svg>';
    }

    // ---------- ô môn thể thao ----------
    public static function sportTile(string $art, string $bg, string $color): string
    {
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 600 400" width="600" height="400">'
            . '<rect width="600" height="400" fill="' . $bg . '"/>'
            . '<path d="M330 0 L600 0 L600 400 L170 400 Z" fill="' . self::shade($bg, 0.10) . '"/>'
            . '<g transform="translate(150,-30) scale(.55)">' . self::shape($art, $color) . '</g></svg>';
    }

    // ---------- logo chữ thương hiệu ----------
    public static function brandMark(string $name, string $color = '#101B35'): string
    {
        $n = htmlspecialchars(strtoupper($name), ENT_XML1);
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 140" width="400" height="140">'
            . '<text x="200" y="88" text-anchor="middle" font-family="Arial Black, Arial, Helvetica, sans-serif" font-weight="900" font-size="64" letter-spacing="2" fill="' . $color . '">' . $n . '</text></svg>';
    }

    // ---------- banner trang chủ ----------
    public static function banner(string $art, string $accent, string $number, string $color = '#FFFFFF'): string
    {
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1600 640" width="1600" height="640">'
            . '<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#0B1430"/><stop offset="1" stop-color="#17306A"/></linearGradient></defs>'
            . '<rect width="1600" height="640" fill="url(#g)"/>'
            . '<path d="M900 0 L1600 0 L1600 640 L700 640 Z" fill="' . $accent . '"/>'
            . '<path d="M860 0 L900 0 L700 640 L660 640 Z" fill="#FFFFFF" opacity=".9"/>'
            . '<text x="1180" y="560" text-anchor="middle" font-family="Arial Narrow, Arial, Helvetica, sans-serif" font-weight="900" font-size="560" fill="none" stroke="#FFFFFF" stroke-width="5" opacity=".38">' . $number . '</text>'
            . '<g transform="translate(900,-20) scale(.95)">' . self::shape($art, $color) . '</g></svg>';
    }

    // ---------- Áo thi đấu (dùng cho mẫu in áo; 600x700) ----------
    public static function jersey(string $style, string $primary, string $secondary, string $collar = 'round', string $side = 'front', ?string $number = null, ?string $name = null, ?string $team = null): string
    {
        $body = 'M215 40 L120 80 L20 210 L110 275 L150 235 L150 640 L450 640 L450 235 L490 275 L580 210 L480 80 L385 40';
        $neck = match ($collar) {
            'vneck' => ' L300 120 L215 40 Z',
            'polo'  => ' Q300 78 215 40 Z',
            default => ' Q300 118 215 40 Z',
        };
        if ($side === 'back') { $neck = ' Q300 70 215 40 Z'; }
        $pattern = match ($style) {
            'stripe' => '<g fill="' . $secondary . '">' . implode('', array_map(fn($i) => '<rect x="' . (150 + $i * 60) . '" y="0" width="30" height="700"/>', range(0, 4))) . '</g>',
            'sash'   => '<path d="M110 120 L560 520 L560 600 L110 200 Z" fill="' . $secondary . '"/>',
            'split'  => '<rect x="300" y="0" width="300" height="700" fill="' . $secondary . '"/>',
            default  => '<rect x="150" y="470" width="300" height="34" fill="' . $secondary . '"/>',
        };
        $trim = self::isLight($primary) ? self::shade($primary, -0.45) : self::shade($primary, 0.55);
        $collarSvg = match (true) {
            $side === 'back'  => '<path d="M215 40 Q300 70 385 40" fill="none" stroke="' . $secondary . '" stroke-width="16"/>',
            $collar === 'vneck' => '<path d="M215 40 L300 120 L385 40" fill="none" stroke="' . $secondary . '" stroke-width="16" stroke-linejoin="round"/>',
            $collar === 'polo'  => '<path d="M215 40 L255 92 L300 78 L345 92 L385 40" fill="' . $secondary . '" stroke="' . $trim . '" stroke-width="4"/><path d="M300 78 L300 150" stroke="' . $trim . '" stroke-width="5"/>',
            default             => '<path d="M215 40 Q300 118 385 40" fill="none" stroke="' . $secondary . '" stroke-width="16"/>',
        };
        $text = '';
        $txtFill = self::isLight($primary) ? '#101B35' : '#FFFFFF';
        if ($side === 'back') {
            if ($name)   { $text .= '<text x="300" y="190" text-anchor="middle" font-family="Arial Narrow, Arial, sans-serif" font-weight="800" font-size="44" letter-spacing="3" fill="' . $txtFill . '">' . htmlspecialchars(mb_strtoupper($name), ENT_XML1) . '</text>'; }
            if ($number !== null) { $text .= '<text x="300" y="430" text-anchor="middle" font-family="Arial Narrow, Arial, sans-serif" font-weight="800" font-size="230" fill="' . $txtFill . '">' . htmlspecialchars($number, ENT_XML1) . '</text>'; }
        } else {
            if ($team)   { $text .= '<text x="300" y="360" text-anchor="middle" font-family="Arial Narrow, Arial, sans-serif" font-weight="800" font-size="40" letter-spacing="2" fill="' . $txtFill . '">' . htmlspecialchars(mb_strtoupper($team), ENT_XML1) . '</text>'; }
            if ($number !== null) { $text .= '<text x="300" y="560" text-anchor="middle" font-family="Arial Narrow, Arial, sans-serif" font-weight="800" font-size="120" fill="' . $txtFill . '" opacity=".92">' . htmlspecialchars($number, ENT_XML1) . '</text>'; }
        }
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 600 700" width="600" height="700">'
            . '<defs><clipPath id="jc"><path d="' . $body . $neck . '"/></clipPath></defs>'
            . '<rect width="600" height="700" fill="#F4F6FA"/>'
            . '<path d="' . $body . $neck . '" fill="' . $primary . '"/>'
            . '<g clip-path="url(#jc)">' . $pattern
            . '<path d="M20 210 L110 275 L90 300 L0 235 Z" fill="' . $secondary . '"/><path d="M580 210 L490 275 L510 300 L600 235 Z" fill="' . $secondary . '"/></g>'
            . '<path d="' . $body . $neck . '" fill="none" stroke="' . $trim . '" stroke-width="3" opacity=".6"/>'
            . $collarSvg . $text . '</svg>';
    }
}
