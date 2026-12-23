<?php
/**
 * @filesource widgets/hours/controllers/index.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Widgets\Hours\Controllers;

use Kotchasan\Language;
use Kotchasan\Text;

/**
 * Widget: opening hours — one row per line, with "Open now" / "Closed now" and today's row marked by
 * widgets/hours/script.js in the website's time zone. Everything lives in the tag:
 *
 * {WIDGET_HOURS text=จันทร์–ศุกร์ | 09:00–18:00%0Aเสาร์ – อาทิตย์ | ปิด;note=ปิดวันหยุดนักขัตฤกษ์}
 *
 * Params (escaped like widgets/marquee: ; { } & < > and line breaks)
 *   text  rows "days | time", one per line ("ทุกวัน | 10:00–21:00", "Mon–Fri | 9:00 – 18:00", "ส. อา. | ปิด");
 *         without "|" the time starts at the first time, "24 ชั่วโมง" or "ปิด/หยุด/closed"
 *   note  optional note under the rows
 *
 * The days and the times are read like sites.in.th (PageBuilder\Build::hoursRow): Thai and English day names,
 * ranges with – - ถึง to, "ทุกวัน" / "daily", times 09:00 or 09.00 (across midnight too) and "24 ชั่วโมง".
 * A row it cannot read is shown as written and only takes no part in "open now".
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 1.0
 */
class Index extends \Kotchasan\Controller
{
    /**
     * No automatic position injection; rendered via the {WIDGET_HOURS} tag.
     *
     * @param object $obj
     * @param array  $item
     *
     * @return void
     */
    public static function widget($obj, $item)
    {
    }

    /**
     * Display Widget
     *
     * @param array $query_string text=, note=
     *
     * @return string
     */
    public function get($query_string)
    {
        $rows = [];
        foreach (preg_split('/\R/u', self::decode($query_string['text'] ?? '')) as $line) {
            $line = trim(preg_replace('/[ \t]+/u', ' ', $line));
            if ($line === '') {
                continue;
            }
            if (strpos($line, '|') !== false) {
                list($label, $time) = array_map('trim', explode('|', $line, 2));
            } elseif (preg_match('/^(.*?)\s+((?:\d{1,2}[:.]\d{2}|24\s*(?:ชั่วโมง|ชม|hours|hrs|h)\b|ปิด|หยุด|closed).*)$/iu', $line, $m)) {
                list($label, $time) = [trim($m[1]), trim($m[2])];
            } else {
                list($label, $time) = [$line, ''];
            }
            $rows[] = ['label' => $label, 'time' => $time] + self::row($label, $time);
        }
        if (empty($rows)) {
            return '';
        }
        $e = function ($s) {
            return Text::htmlspecialchars((string) $s);
        };
        // the website's time zone (minutes from UTC) — "open now" is the shop's time, not the visitor's
        $html = '<div class="widget-hours" data-widget-hours data-tz="'.(int) round(date('Z') / 60).'"'
            .' data-open-text="'.$e(Language::get('Open now')).'" data-closed-text="'.$e(Language::get('Closed now')).'">'
            .'<p class="widget-hours__now" hidden></p><ul class="widget-hours__list">';
        foreach ($rows as $r) {
            $html .= '<li class="widget-hours__row" data-days="'.$e($r['days']).'" data-open="'.$e($r['open']).'" data-close="'.$e($r['close']).'">'
                .'<span class="widget-hours__day">'.$e($r['label']).'</span><span class="widget-hours__time">'.$e($r['time']).'</span></li>';
        }
        $html .= '</ul>';
        $note = trim(self::decode($query_string['note'] ?? ''));
        if ($note !== '') {
            $html .= '<p class="widget-hours__note">'.nl2br($e($note), false).'</p>';
        }

        return $html.'</div>';
    }

    /**
     * A row → days of the week (0 = Sunday) and the opening/closing minute — the same reading as sites.in.th
     * (PageBuilder\Build::hoursRow), so a website moved from there keeps its "open now"
     *
     * @param string $label
     * @param string $time
     *
     * @return array ['days' => '1,2,3', 'open' => '540'|'', 'close' => '1080'|'']
     */
    public static function row($label, $time)
    {
        $names = [
            0 => ['อาทิตย์', 'อา.', 'sunday', 'sun'], 1 => ['จันทร์', 'จ.', 'monday', 'mon'], 2 => ['อังคาร', 'อ.', 'tuesday', 'tues', 'tue'],
            3 => ['พุธ', 'พ.', 'wednesday', 'wed'], 4 => ['พฤหัสบดี', 'พฤหัส', 'พฤ.', 'thursday', 'thurs', 'thu'],
            5 => ['ศุกร์', 'ศ.', 'friday', 'fri'], 6 => ['เสาร์', 'ส.', 'saturday', 'sat']
        ];
        $l = mb_strtolower($label);
        $days = [];
        if (preg_match('/ทุกวัน|every ?day|daily/u', $l)) {
            $days = range(0, 6);
        } else {
            // longer names first (พฤหัส before พ. · อาทิตย์ before อ.) · English words whole only
            $alt = [];
            foreach ($names as $d => $list) {
                foreach ($list as $n) {
                    $alt[$n] = $d;
                }
            }
            uksort($alt, function ($a, $b) {
                return strlen($b) - strlen($a);
            });
            $re = '/'.implode('|', array_map(function ($n) {
                return preg_match('/^[a-z]+$/', $n) ? '\b'.$n.'\b' : preg_quote($n, '/');
            }, array_keys($alt))).'/u';
            preg_match_all($re, $l, $m, PREG_OFFSET_CAPTURE);
            $found = [];
            foreach ($m[0] as $hit) {
                $found[] = ['d' => $alt[$hit[0]], 'at' => $hit[1], 'len' => strlen($hit[0])];
            }
            foreach ($found as $i => $f) {
                $days[] = $f['d'];
                $next = $found[$i + 1] ?? null;
                $between = $next ? substr($l, $f['at'] + $f['len'], $next['at'] - $f['at'] - $f['len']) : '';
                if ($next && preg_match('/^\s*(–|—|-|ถึง|to|through|thru)\s*$/u', $between)) {
                    for ($d = ($f['d'] + 1) % 7; $d !== $next['d']; $d = ($d + 1) % 7) {
                        $days[] = $d;
                    }
                }
            }
            $days = array_values(array_unique($days));
            sort($days);
        }
        $open = $close = '';
        $t = mb_strtolower($time);
        if (preg_match('/24\s*(ชั่วโมง|ชม|hours|hrs|h)/u', $t)) {
            $open = 0;
            $close = 1440;
        } elseif (!preg_match('/(?<!เ)ปิด|หยุด|closed/u', $t) && preg_match('/(\d{1,2})[:.](\d{2})\D+?(\d{1,2})[:.](\d{2})/', $t, $tm)) {
            $open = (int) $tm[1] * 60 + (int) $tm[2];
            $close = (int) $tm[3] * 60 + (int) $tm[4];
            if ($open >= 1440 || $close > 1440 || (int) $tm[2] > 59 || (int) $tm[4] > 59) {
                $open = $close = '';
            }
        }

        return ['days' => implode(',', $days), 'open' => (string) $open, 'close' => (string) $close];
    }

    /**
     * A param value of the tag (escaped like widgets/marquee)
     *
     * @param string $value
     *
     * @return string
     */
    private static function decode($value)
    {
        $value = html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_replace_callback('/%(25|3B|7B|7D|26|3C|3E|0A|0D)/i', function ($match) {
            return rawurldecode($match[0]);
        }, $value);
    }
}
