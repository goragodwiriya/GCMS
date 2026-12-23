<?php
/**
 * @filesource Gcms/EmailTemplate.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Gcms;

use Kotchasan\Language;

/**
 * Email Template Service
 *
 * Provides centralized email template management with:
 * - Templates from the {prefix}_emailtemplate table (code + language)
 * - Runtime templates registered by code (register())
 * - Variable substitution (%VAR_NAME%)
 * - Consistent base layout (layout())
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 1.0
 */
class EmailTemplate extends \Kotchasan\KBase
{
    /**
     * ตัวแปรที่ผู้ส่งแต่ละ code ส่งมาให้ (แสดงในหน้าแก้ไขแม่แบบของแอดมิน)
     * ทุกแม่แบบใช้ %WEBTITLE% %WEBURL% %TIME% %BUTTON_URL% %BUTTON_LABEL% %HEADER_TITLE% ได้เสมอ
     *
     * @var array
     */
    const VARIABLES = [
        'registration' => ['%NAME%', '%USERNAME%', '%PASSWORD%', '%ACTIVATE_SECTION%'],
        'activation' => ['%NAME%', '%ACTIVATE_URL%'],
        'account_approved' => ['%NAME%', '%LOGIN_URL%'],
        'password_reset' => ['%EMAIL%', '%RESET_URL%', '%EXPIRY_MINUTES%'],
        'admin_new_member' => ['%ADMIN_URL%'],
        'payment_notify' => ['%ORDER_NO%', '%PAID%', '%PAYMENT_METHOD%', '%COMMENT%'],
        'order_received' => ['%NAME%', '%ORDER_NO%', '%ITEMS%', '%SUBTOTAL%', '%SHIPPING%', '%DISCOUNT%', '%TOTAL%', '%CURRENCY%', '%PAYMENT_METHOD%', '%PAYMENT_INFO%', '%ORDER_URL%'],
        'order_new_shop' => ['%ORDER_NO%', '%NAME%', '%PHONE%', '%EMAIL%', '%ADDRESS%', '%ITEMS%', '%TOTAL%', '%CURRENCY%', '%PAYMENT_METHOD%', '%NOTE%', '%ADMIN_URL%'],
        'order_payment_shop' => ['%ORDER_NO%', '%NAME%', '%PAID%', '%CURRENCY%', '%PAYMENT_METHOD%', '%COMMENT%', '%ADMIN_URL%'],
        'order_paid' => ['%NAME%', '%ORDER_NO%', '%TOTAL%', '%CURRENCY%', '%ORDER_URL%'],
        'order_shipped' => ['%NAME%', '%ORDER_NO%', '%SHIPPING_METHOD%', '%TRACKING_NO%', '%NOTE%', '%ORDER_URL%'],
        'edocument_new' => ['%NAME%', '%DOCUMENT%', '%URL%'],
        'contact_message' => ['%NAME%', '%EMAIL%', '%PHONE%', '%SUBJECT%', '%MESSAGE%']
    ];

    /**
     * ตัวแปรที่ใช้ได้ในแม่แบบ code นี้
     *
     * @param string $code
     *
     * @return array
     */
    public static function variables(string $code): array
    {
        return array_merge(
            self::VARIABLES[$code] ?? [],
            ['%WEBTITLE%', '%WEBURL%', '%TIME%', '%BUTTON_URL%', '%BUTTON_LABEL%', '%HEADER_TITLE%']
        );
    }

    /**
     * แม่แบบที่ลงทะเบียนตอนทำงาน (ไม่ได้อยู่ในตาราง emailtemplate)
     * เช่นอีเมลแจ้งเตือนที่โมดูลเขียนเนื้อหาเอง ผ่าน Index\Email\Model::sendTemplate()
     *
     * @var array code => แถวแม่แบบ (subject, detail, from_email, copy_to)
     */
    private static $registered = [];

    /**
     * Get template by code
     *
     * @param string $code Template code
     * @param string $lang Language code
     *
     * @return array|null Template data or null if not found
     */
    public static function get(string $code, string $lang = 'th'): ?array
    {
        if (isset(self::$registered[$code])) {
            return self::$registered[$code];
        }
        // ไม่ใช้ cacheOn() — แคชคิวรีอยู่ได้ 1 ชั่วโมงและการ update ไม่ล้างแคช
        // ผู้ดูแลแก้แม่แบบแล้วอีเมลฉบับถัดไปจะยังใช้ข้อความเดิม (ส่งอีเมลไม่บ่อย ไม่ต้องแคช)
        // first(true) — first() คืน object เป็นค่าปริยาย ซึ่งชนกับชนิด ?array
        $template = \Kotchasan\Model::createQuery()
            ->select()
            ->from('emailtemplate')
            ->where([['code', $code], ['language', $lang]])
            ->first(true);

        return $template ? $template : null;
    }

    /**
     * หาแม่แบบที่จะใช้ส่งจริงตามลำดับภาษา
     * ภาษาที่ใช้งานอยู่ → th → ภาษาใดก็ได้ที่มี (ผู้ดูแลอาจเหลือไว้ภาษาเดียว)
     *
     * @param string $code Template code
     *
     * @return array|null
     */
    public static function find(string $code): ?array
    {
        if (isset(self::$registered[$code])) {
            return self::$registered[$code];
        }
        $templates = [];
        $query = \Kotchasan\Model::createQuery()
            ->select()
            ->from('emailtemplate')
            ->where(['code', $code])
            ->orderBy('id');
        foreach ($query->fetchAll(true) as $item) {
            if (!isset($templates[$item['language']])) {
                $templates[$item['language']] = $item;
            }
        }
        foreach ([Language::name(), 'th'] as $lang) {
            if (isset($templates[$lang])) {
                return $templates[$lang];
            }
        }

        return empty($templates) ? null : reset($templates);
    }

    /**
     * ลงทะเบียนแม่แบบชั่วคราว (ใช้ได้ภายในคำขอนี้) แล้วส่งด้วย send($code, ...)
     * เหมือนแม่แบบในฐานข้อมูล
     *
     * @param string $code     รหัสแม่แบบ
     * @param array  $template subject (ข้อความล้วน), body (HTML ที่ผู้เรียกเตรียมและ escape แล้ว
     *                         จะถูกห่อด้วย layout()) หรือ detail (HTML ทั้งฉบับ ไม่ห่อ),
     *                         button (bool แสดงปุ่ม %BUTTON_URL%), from_email, copy_to
     */
    public static function register(string $code, array $template): void
    {
        if (isset($template['detail'])) {
            $detail = (string) $template['detail'];
        } else {
            $detail = self::layout((string) ($template['body'] ?? ''), !empty($template['button']));
        }
        self::$registered[$code] = [
            'code' => $code,
            'language' => '',
            'from_email' => (string) ($template['from_email'] ?? ''),
            'copy_to' => (string) ($template['copy_to'] ?? ''),
            'subject' => (string) ($template['subject'] ?? ''),
            'detail' => $detail
        ];
    }

    /**
     * กรอบอีเมลมาตรฐาน (หน้าตาเดียวกับแม่แบบใน install/database.sql — Gcms\EmailLayout)
     * หัวเรื่อง %HEADER_TITLE% · ปุ่ม %BUTTON_URL% / %BUTTON_LABEL% · ท้ายอีเมล %WEBTITLE% %TIME%
     *
     * @param string $body   เนื้อหา HTML
     * @param bool   $button true แสดงปุ่ม
     *
     * @return string
     */
    public static function layout(string $body, bool $button = false): string
    {
        return EmailLayout::wrap($body, $button, Language::name());
    }

    /**
     * Render template with variable substitution
     *
     * @param string $template Template string
     * @param array  $variables Variables to substitute
     *
     * @return string Rendered template
     */
    public static function render(string $template, array $variables, bool $escapeHtml = true): string
    {
        // Replace %VAR_NAME% with values. By default the substituted value is
        // HTML-escaped so user-supplied variables cannot inject markup/script
        // into the email body (stored/reflected XSS). Pass $escapeHtml=false
        // only for non-HTML contexts (e.g. the subject line).
        foreach ($variables as $key => $value) {
            $value = is_scalar($value) ? (string) $value : '';
            if ($escapeHtml) {
                $value = htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
            }
            $template = str_replace('%'.$key.'%', $value, $template);
        }

        return $template;
    }

    /**
     * Send email using template
     *
     * @param string $code      Template code
     * @param string $to        Recipient email
     * @param array  $variables Template variables
     * @param array  $options   buttonUrl, buttonLabel, headerTitle — ใช้ในแม่แบบได้เป็น
     *                          (replyTo = ที่อยู่ตอบกลับ แทน from_email ของแม่แบบ)
     *                          %BUTTON_URL% %BUTTON_LABEL% %HEADER_TITLE%
     *
     * @return bool|string True on success, error message on failure
     */
    public static function send(string $code, string $to, array $variables, array $options = [])
    {
        $mail = self::compose($code, $variables, $options);
        if (!is_array($mail)) {
            return $mail;
        }
        list($template, $subject, $html) = $mail;

        // ผู้ส่ง (ตอบกลับ) และสำเนา ตามที่ตั้งไว้ในแม่แบบ ไม่ได้ตั้งใช้ noreply_email
        // options replyTo (เช่นฟอร์มติดต่อ = อีเมลของผู้ส่งข้อความ) มาก่อนค่าที่ตั้งในแม่แบบ
        if (!empty($options['replyTo'])) {
            $from = (string) $options['replyTo'];
        } else {
            $from = empty($template['from_email']) ? (self::$cfg->noreply_email ?? null) : $template['from_email'];
        }
        $cc = empty($template['copy_to']) ? '' : (string) $template['copy_to'];

        // Send email
        $mail = \Kotchasan\Email::send($to, $from, $subject, $html, $cc);

        if ($mail->error()) {
            return $mail->getErrorMessage();
        }

        return true;
    }

    /**
     * แม่แบบที่ render แล้ว (หัวเรื่อง + เนื้อหา HTML) ด้วยตัวแปรเริ่มต้นชุดเดียวกับอีเมลที่ส่ง
     * ใช้ร่วมกันระหว่าง send() และ text() — อีเมลกับ LINE/Telegram จึงเป็นข้อความเดียวกัน
     *
     * @param string $code
     * @param array  $variables
     * @param array  $options   buttonUrl, buttonLabel, headerTitle
     *
     * @return array|string [แถวแม่แบบ, หัวเรื่อง, HTML] หรือข้อความผิดพลาด
     */
    public static function compose(string $code, array $variables, array $options = [])
    {
        // ภาษาของผู้ใช้ก่อน ไม่มีค่อยใช้ภาษาไทย แล้วค่อยภาษาใดก็ได้ที่มี
        $template = self::find($code);

        if (!$template) {
            return 'Email template not found: '.$code;
        }

        // Add default variables
        $variables['WEBTITLE'] = $variables['WEBTITLE'] ?? (\Kotchasan\Text::plainText(self::$cfg->web_title ?? '') ?: 'Website');
        // ฐานของลิงก์ในอีเมลไม่ขึ้นกับ header ของคำขอที่สั่งส่ง — config web_url (Api::siteUrl)
        $variables['WEBURL'] = \Gcms\Api::siteUrl();
        $variables['TIME'] = date('Y-m-d H:i');
        // ลิงก์ของปุ่ม (เช่นลิงก์ยืนยันอีเมลตอนสมัครสมาชิก) ผู้เรียกส่งมาทาง $options
        // ถ้าไม่ส่งมา ปุ่มจะพากลับหน้าเว็บ แทนที่จะเหลือ %BUTTON_URL% ในอีเมล
        $variables['BUTTON_URL'] = $options['buttonUrl'] ?? $variables['WEBURL'];
        $variables['BUTTON_LABEL'] = $options['buttonLabel'] ?? $variables['WEBTITLE'];
        $variables['HEADER_TITLE'] = $options['headerTitle'] ?? $variables['WEBTITLE'];

        // Render. Subject is plain text — don't HTML-escape it, but strip CR/LF
        // to prevent mail-header injection (extra Bcc/Cc). Body is HTML-escaped.
        $subject = self::render((string) $template['subject'], $variables, false);
        $subject = str_replace(["\r", "\n"], '', $subject);
        // หน้าแก้ไขแม่แบบเก็บที่อยู่เว็บเป็น {WEBURL} (ย้ายโดเมนแล้วลิงก์/รูปยังถูก)
        $detail = str_replace('{WEBURL}', WEB_URL, (string) $template['detail']);
        $html = self::render($detail, $variables, true);

        return [$template, $subject, $html];
    }

    /**
     * ข้อความล้วนของแม่แบบ (สำหรับ LINE / Telegram) — ข้อความเดียวกับอีเมล
     *
     * @param string $code
     * @param array  $variables
     * @param array  $options
     *
     * @return string '' = ไม่พบแม่แบบ
     */
    public static function text(string $code, array $variables, array $options = []): string
    {
        $mail = self::compose($code, $variables, $options);

        return is_array($mail) ? self::toText($mail[2]) : '';
    }

    /**
     * HTML ของอีเมล → ข้อความล้วนสำหรับ LINE / Telegram (รับได้แต่ข้อความ)
     * ขึ้นบรรทัดตามแท็ก block แล้ว strip_tags · ลิงก์ = "ข้อความ: URL" (ไม่งั้นลิงก์ของปุ่มหาย)
     * ช่องในแถวเดียวกันของตารางคั่นด้วย ": " · ส่วนที่ซ่อน (display:none) ไม่เอา
     * ตัดช่องว่างหัวท้ายบรรทัด และบรรทัดว่างติดกันเหลือไม่เกินหนึ่งบรรทัด
     *
     * @param string $html
     *
     * @return string
     */
    public static function toText(string $html): string
    {
        $html = preg_replace('#<(div|p|span)\b[^>]*display:\s*none[^>]*>.*?</\1>#isu', '', $html);
        $html = preg_replace_callback('#<a\b[^>]*href="(https?://[^"]+)"[^>]*>(.*?)</a>#isu', function ($match) {
            $url = html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $label = trim(html_entity_decode(strip_tags($match[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            return $label === '' || $label === $url ? $url : $label.': '.$url;
        }, $html);
        $html = preg_replace('#</t[dh]>\s*<t[dh]\b[^>]*>#iu', ': ', $html);
        $html = preg_replace('#</(p|h[1-6]|table|ul|ol)>#iu', "\n\n", $html);
        $html = preg_replace('#<br\s*/?>|</(tr|div|li)>#iu', "\n", $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $lines = [];
        foreach (preg_split('/\R/u', str_replace("\u{00A0}", ' ', $text)) as $line) {
            $lines[] = trim(preg_replace('/[ \t]+/u', ' ', $line));
        }

        return trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)));
    }

    /**
     * ส่งถึงผู้ดูแล/พนักงาน: อีเมล + LINE + Telegram ด้วยข้อความเดียวกัน
     * (LINE/Telegram ได้ text() ของแม่แบบ) · Telegram ของเว็บ (config telegram_chat_id) ได้ด้วยเสมอ
     *
     * @param string $code
     * @param array  $users     แถว user (username, email ถ้ามี, line_uid, telegram_id)
     * @param array  $variables
     * @param array  $options   ของ send() (replyTo, buttonUrl ...)
     *
     * @return array ['email' => true|ข้อความผิดพลาด|null, 'line' => ..., 'telegram' => ...] null = ไม่มีผู้รับช่องทางนั้น
     */
    public static function notify(string $code, array $users, array $variables, array $options = []): array
    {
        $emails = [];
        $lineUids = [];
        $telegramIds = [];
        if (!empty(self::$cfg->telegram_chat_id)) {
            $telegramIds[(string) self::$cfg->telegram_chat_id] = (string) self::$cfg->telegram_chat_id;
        }
        foreach ($users as $user) {
            $user = (object) $user;
            $email = !empty($user->email) && \Kotchasan\Validator::email($user->email) ? $user->email : (string) ($user->username ?? '');
            if (\Kotchasan\Validator::email($email)) {
                $emails[strtolower($email)] = $email;
            }
            if (!empty($user->line_uid)) {
                $lineUids[(string) $user->line_uid] = (string) $user->line_uid;
            }
            if (!empty($user->telegram_id)) {
                $telegramIds[(string) $user->telegram_id] = (string) $user->telegram_id;
            }
        }
        $result = ['email' => null, 'line' => null, 'telegram' => null];
        if (!empty($emails)) {
            $result['email'] = self::send($code, implode(',', $emails), $variables, $options);
        }
        if (!empty($lineUids) || !empty($telegramIds)) {
            // Telegram รับได้ 4096 ตัวอักษร LINE 5000 ต่อข้อความ
            $text = mb_substr(self::text($code, $variables, $options), 0, 4000);
            if ($text !== '') {
                if (!empty($lineUids)) {
                    $error = \Gcms\Line::sendTo(array_values($lineUids), $text);
                    $result['line'] = $error === '' ? true : $error;
                }
                if (!empty($telegramIds)) {
                    $error = \Gcms\Telegram::sendTo(array_values($telegramIds), $text);
                    $result['telegram'] = $error === '' ? true : $error;
                }
            }
        }

        return $result;
    }
}
