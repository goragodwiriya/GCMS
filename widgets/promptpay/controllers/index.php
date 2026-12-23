<?php
/**
 * @filesource widgets/promptpay/controllers/index.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Widgets\Promptpay\Controllers;

use Kotchasan\Language;
use Kotchasan\Text;

/**
 * Widget: pay by PromptPay — the QR code of the website's PromptPay number, the number itself and the bank account,
 * all from the website settings (Settings → Company: PromptPay, bank, account name, account number), so the block
 * always shows the current details. The tag only carries what belongs to this block:
 *
 * {WIDGET_PROMPTPAY amount=500;text=Send the slip on LINE}
 *
 * Params
 *   amount  optional fixed amount in baht (the QR asks for it)
 *   text    optional note under the details, one or more lines (escaped like widgets/marquee)
 *
 * The QR picture comes from promptpay.io, like the payment pages of this platform (Gcms\Payment\Controller).
 * Nothing to show (no PromptPay number and no bank account) = an empty string.
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 1.0
 */
class Index extends \Kotchasan\Controller
{
    /**
     * No automatic position injection; rendered via the {WIDGET_PROMPTPAY} tag.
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
     * @param array $query_string amount=, text=
     *
     * @return string
     */
    public function get($query_string)
    {
        $company = isset(self::$cfg->company) && is_array(self::$cfg->company) ? self::$cfg->company : [];
        $id = preg_replace('/\D/', '', (string) ($company['promptpay_id'] ?? ''));
        $id = preg_match('/^(\d{10}|\d{13})$/', $id) ? $id : '';
        $bankNo = trim((string) ($company['bank_no'] ?? ''));
        if ($id === '' && $bankNo === '') {
            return '';
        }
        $amount = str_replace([',', ' ', '฿'], '', self::decode($query_string['amount'] ?? ''));
        $amount = is_numeric($amount) && (float) $amount > 0 ? round((float) $amount, 2) : 0.0;
        $e = function ($s) {
            return Text::htmlspecialchars((string) $s);
        };
        $html = '<div class="widget-promptpay">';
        if ($id !== '') {
            $qr = \Gcms\Payment\Controller::promptPayImageUrl($id, $amount);
            $number = strlen($id) === 10 ? substr($id, 0, 3).'-'.substr($id, 3, 3).'-'.substr($id, 6)
                : substr($id, 0, 1).'-'.substr($id, 1, 4).'-'.substr($id, 5, 5).'-'.substr($id, 10, 2).'-'.substr($id, 12);
            $html .= '<figure class="widget-promptpay__qr"><img src="'.$e($qr).'" alt="'.$e(Language::get('PromptPay QR code')).'" width="240" height="240" loading="lazy"></figure>';
        }
        $html .= '<div class="widget-promptpay__details">';
        if ($id !== '') {
            $html .= '<p class="widget-promptpay__label">'.$e(Language::get('PromptPay')).'</p>'
                .'<p class="widget-promptpay__number">'.$e($number).'</p>';
            if (!empty($company['name'])) {
                $html .= '<p class="widget-promptpay__name">'.$e($company['name']).'</p>';
            }
        }
        if ($amount > 0) {
            $html .= '<p class="widget-promptpay__amount">฿'.$e(number_format($amount, floor($amount) == $amount ? 0 : 2)).'</p>';
        }
        if ($bankNo !== '') {
            $html .= '<dl class="widget-promptpay__bank">'
                .(!empty($company['bank']) ? '<dt>'.$e(Language::get('Bank')).'</dt><dd>'.$e($company['bank']).'</dd>' : '')
                .'<dt>'.$e(Language::get('Account number')).'</dt><dd>'.$e($bankNo).'</dd>'
                .(!empty($company['bank_name']) ? '<dt>'.$e(Language::get('Account name')).'</dt><dd>'.$e($company['bank_name']).'</dd>' : '')
                .'</dl>';
        }
        $text = trim(self::decode($query_string['text'] ?? ''));
        if ($text !== '') {
            $html .= '<p class="widget-promptpay__note">'.nl2br($e($text), false).'</p>';
        }

        return $html.'</div></div>';
    }

    /**
     * A param value of the tag: entities decoded, then the characters the Designer escapes (; { } & < > and line
     * breaks — js/components/designer/inspector/Widget.js) — the same as widgets/marquee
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
