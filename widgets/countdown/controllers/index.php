<?php
/**
 * @filesource widgets/countdown/controllers/index.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Widgets\Countdown\Controllers;

use Kotchasan\Language;
use Kotchasan\Text;

/**
 * Widget: countdown to a date and time — days, hours, minutes and seconds left, the date in words and the place;
 * when the time has come the boxes give way to the "done" text. widgets/countdown/script.js keeps it ticking.
 *
 * {WIDGET_COUNTDOWN date=2027-01-15 09:00;place=Grand Hall;done=The event has started}
 *
 * Params (escaped like widgets/marquee)
 *   date   YYYY-MM-DD HH:MM (or YYYY-MM-DD) in the website's time zone
 *   place  optional place shown with the date
 *   done   optional text once the time has passed (default "It has started")
 *
 * The server writes the numbers of the moment the page is made, so it reads right without the script too.
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 1.0
 */
class Index extends \Kotchasan\Controller
{
    /**
     * No automatic position injection; rendered via the {WIDGET_COUNTDOWN} tag.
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
     * @param array $query_string date=, place=, done=
     *
     * @return string
     */
    public function get($query_string)
    {
        $date = trim(self::decode($query_string['date'] ?? ''));
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?$/', $date, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return '';
        }
        $end = mktime((int) ($m[4] ?? 0), (int) ($m[5] ?? 0), 0, (int) $m[2], (int) $m[3], (int) $m[1]);
        $left = max(0, $end - time());
        $e = function ($s) {
            return Text::htmlspecialchars((string) $s);
        };
        $units = [
            'd' => [(int) floor($left / 86400), Language::get('days')],
            'h' => [(int) floor($left % 86400 / 3600), Language::get('hours')],
            'm' => [(int) floor($left % 3600 / 60), Language::get('minutes')],
            's' => [$left % 60, Language::get('seconds')]
        ];
        $boxes = '';
        foreach ($units as $k => list($v, $label)) {
            $boxes .= '<span class="widget-countdown__unit"><b data-unit="'.$k.'">'.($k === 'd' ? $v : sprintf('%02d', $v)).'</b><small>'.$e($label).'</small></span>';
        }
        $when = $this->when($end, !empty($m[4]));
        $place = trim(self::decode($query_string['place'] ?? ''));
        $done = trim(self::decode($query_string['done'] ?? '')) ?: Language::get('It has started');

        return '<div class="widget-countdown" data-widget-countdown data-date="'.$e(date('c', $end)).'">'
            .'<div class="widget-countdown__boxes"'.($left === 0 ? ' hidden' : '').'>'.$boxes.'</div>'
            .'<p class="widget-countdown__done"'.($left === 0 ? '' : ' hidden').'>'.$e($done).'</p>'
            .'<p class="widget-countdown__when">'.$e($when).($place !== '' ? ' · '.$e($place) : '').'</p></div>';
    }

    /**
     * The date in words in the language of the website (Thai: Buddhist year)
     *
     * @param int  $time
     * @param bool $withTime
     *
     * @return string
     */
    private function when($time, $withTime)
    {
        $months = Language::get('MONTH_LONG');
        $month = is_array($months) ? ($months[(int) date('n', $time)] ?? date('F', $time)) : date('F', $time);
        $th = Language::name() === 'th';
        $text = (int) date('j', $time).' '.$month.' '.((int) date('Y', $time) + ($th ? 543 : 0));
        if ($withTime) {
            $text .= $th ? ' เวลา '.date('H:i', $time).' น.' : ', '.date('H:i', $time);
        }

        return $text;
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
