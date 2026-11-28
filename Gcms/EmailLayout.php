<?php
/**
 * @filesource Gcms/EmailLayout.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Gcms;

/**
 * หน้าตาอีเมลของระบบ (ไฟล์เดียวกันทุกโปรเจ็ค GCMS — gcms.in.th, gcms15.0.0)
 *
 * - page() กรอบอีเมลทั้งฉบับ: แถบสี ชื่อเว็บ ไอคอน + หัวเรื่อง เนื้อหา ปุ่ม ท้ายอีเมล
 *   ใช้ table + inline style (Gmail/Outlook ไม่อ่าน <style>) ไม่มีเครื่องหมาย ' ในโค้ด HTML
 *   จึงใส่ใน INSERT ของ install/database.sql ได้ตรง ๆ และไม่มีขึ้นบรรทัดใหม่ (ตัวอ่าน SQL แยกคำสั่งด้วย ";\n")
 * - p() rows() note() ส่วนประกอบของเนื้อหา
 * - wrap() กรอบของแม่แบบที่ลงทะเบียนตอนทำงาน (EmailTemplate::register()) หัวเรื่อง %HEADER_TITLE%
 * - system() แม่แบบของอีเมลที่ระบบส่ง (code ของ Gcms\EmailTemplate) ทุกภาษา
 *
 * ตัวแปรเขียนแบบ %NAME% — EmailTemplate::render() แทนค่าและ escape ให้
 * %HEADER_TITLE% อยู่ในบรรทัด preview ที่ซ่อนไว้ของทุกฉบับ (แอปอีเมลแสดงต่อจากหัวเรื่อง)
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 1.0
 */
class EmailLayout
{
    /**
     * ฟอนต์ — ไม่ใส่เครื่องหมายคำพูด (ชื่อหลายคำเขียนติดกันได้ใน CSS)
     */
    const FONT = 'Sarabun,Segoe UI,Tahoma,Arial,sans-serif';

    /**
     * สีหลัก (แถบด้านบน ปุ่ม ลิงก์)
     */
    const ACCENT = '#2563eb';

    /**
     * ข้อความของกรอบอีเมล
     *
     * @var array
     */
    const TEXT = [
        'th' => [
            'fallback' => 'ถ้ากดปุ่มไม่ได้ ให้คัดลอกลิงก์นี้ไปเปิดในเบราว์เซอร์',
            'footer' => 'อีเมลฉบับนี้ส่งโดยอัตโนมัติจาก',
            'at' => 'เมื่อ'
        ],
        'en' => [
            'fallback' => 'If the button does not work, copy this link into your browser',
            'footer' => 'This e-mail was sent automatically by',
            'at' => 'on'
        ]
    ];

    /**
     * ย่อหน้า
     *
     * @param string $html
     * @param string $style CSS เพิ่ม (เช่น white-space:pre-line ให้ข้อความหลายบรรทัดขึ้นบรรทัดใหม่)
     *
     * @return string
     */
    public static function p($html, $style = '')
    {
        return '<p style="margin:0 0 16px;font-size:15px;line-height:1.7;color:#334155'.($style === '' ? '' : ';'.$style).'">'.$html.'</p>';
    }

    /**
     * กล่องรายละเอียด หัวข้อ => ค่า (เลขที่คำสั่งซื้อ ยอดเงิน ชื่อผู้ใช้ ...) ค่าหลายบรรทัดขึ้นบรรทัดใหม่ตามข้อความ
     *
     * @param array $rows
     *
     * @return string
     */
    public static function rows(array $rows)
    {
        $html = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:4px 0 24px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;border-collapse:separate">';
        $last = count($rows) - 1;
        $i = 0;
        foreach ($rows as $label => $value) {
            $border = $i < $last ? 'border-bottom:1px solid #e2e8f0;' : '';
            $html .= '<tr>'
                .'<td style="padding:12px 16px;'.$border.'font-size:14px;color:#64748b;width:40%;vertical-align:top">'.$label.'</td>'
                .'<td style="padding:12px 16px;'.$border.'font-size:14px;color:#0f172a;font-weight:600;vertical-align:top;word-break:break-word;white-space:pre-line">'.$value.'</td>'
                .'</tr>';
            ++$i;
        }

        return $html.'</table>';
    }

    /**
     * กล่องข้อความเน้น (คำเตือน คำแนะนำ)
     *
     * @param string $html
     *
     * @return string
     */
    public static function note($html)
    {
        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 24px"><tr>'
            .'<td style="padding:12px 16px;background:#fffbeb;border-left:4px solid #f59e0b;border-radius:6px;font-size:14px;line-height:1.6;color:#78350f">'.$html.'</td>'
            .'</tr></table>';
    }

    /**
     * อีเมลทั้งฉบับ
     *
     * @param string     $lang    th|en (ภาษาของข้อความท้ายอีเมล)
     * @param string     $preview ข้อความที่แอปอีเมลแสดงต่อจากหัวเรื่อง
     * @param string     $icon    emoji เหนือหัวเรื่อง ('' = ไม่มี)
     * @param string     $heading หัวเรื่อง
     * @param string     $body    เนื้อหา (p/rows/note)
     * @param array|null $button  [ลิงก์, ข้อความ] — ลิงก์ใช้ครั้งเดียว (ไม่ใช่ %WEBURL%) มีลิงก์สำรองให้คัดลอก
     *
     * @return string
     */
    public static function page($lang, $preview, $icon, $heading, $body, $button = null)
    {
        $t = self::TEXT[$lang] ?? self::TEXT['en'];
        $buttonHtml = '';
        if ($button) {
            list($url, $label) = $button;
            $buttonHtml = '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:8px 0 24px"><tr>'
                .'<td style="border-radius:8px;background:'.self::ACCENT.'">'
                .'<a href="'.$url.'" target="_blank" style="display:inline-block;padding:13px 28px;font-family:'.self::FONT.';font-size:15px;font-weight:600;color:#ffffff;text-decoration:none;border-radius:8px">'.$label.'</a>'
                .'</td></tr></table>';
            if ($url !== '%WEBURL%') {
                $buttonHtml .= '<p style="margin:0 0 8px;font-size:12px;line-height:1.6;color:#94a3b8">'.$t['fallback'].'</p>'
                    .'<p style="margin:0 0 8px;font-size:12px;line-height:1.6;word-break:break-all"><a href="'.$url.'" target="_blank" style="color:'.self::ACCENT.'">'.$url.'</a></p>';
            }
        }

        return '<div style="margin:0;padding:0;background:#f1f5f9">'
            .'<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent">'.$preview.' · %HEADER_TITLE%</div>'
            .'<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f1f5f9"><tr><td align="center" style="padding:32px 12px">'
            .'<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;background:#ffffff;border:1px solid #e2e8f0;border-radius:14px;border-collapse:separate;overflow:hidden;font-family:'.self::FONT.'">'
            .'<tr><td style="height:5px;line-height:5px;font-size:0;background:'.self::ACCENT.'">&nbsp;</td></tr>'
            .'<tr><td style="padding:22px 32px;border-bottom:1px solid #f1f5f9">'
            .'<a href="%WEBURL%" target="_blank" style="font-size:18px;font-weight:700;color:#0f172a;text-decoration:none">%WEBTITLE%</a>'
            .'</td></tr>'
            .'<tr><td style="padding:32px 32px 16px">'
            .($icon === '' ? '' : '<div style="font-size:36px;line-height:1;margin:0 0 16px">'.$icon.'</div>')
            .'<h1 style="margin:0 0 20px;font-size:22px;line-height:1.4;font-weight:700;color:#0f172a">'.$heading.'</h1>'
            .$body
            .$buttonHtml
            .'</td></tr>'
            .'<tr><td style="padding:20px 32px;background:#f8fafc;border-top:1px solid #e2e8f0;font-size:12px;line-height:1.6;color:#94a3b8">'
            .$t['footer'].' <a href="%WEBURL%" target="_blank" style="color:#64748b;text-decoration:none;font-weight:600">%WEBTITLE%</a> '.$t['at'].' %TIME%'
            .'</td></tr>'
            .'</table>'
            .'</td></tr></table>'
            .'</div>';
    }

    /**
     * กรอบของแม่แบบที่โมดูลเขียนเนื้อหาเอง (EmailTemplate::register())
     * หัวเรื่อง %HEADER_TITLE% ปุ่ม %BUTTON_URL% / %BUTTON_LABEL%
     *
     * @param string $body   เนื้อหา HTML ที่ผู้เรียก escape แล้ว
     * @param bool   $button true แสดงปุ่ม
     * @param string $lang
     *
     * @return string
     */
    public static function wrap($body, $button = false, $lang = 'th')
    {
        return self::page($lang, '%HEADER_TITLE%', '', '%HEADER_TITLE%', $body, $button ? ['%BUTTON_URL%', '%BUTTON_LABEL%'] : null);
    }

    /**
     * แม่แบบของอีเมลที่ระบบส่ง code => ภาษา => [name, subject, detail]
     * ตัวแปรของแต่ละ code ตรงกับที่ผู้ส่งส่งมา (Index\Email\Model, Gcms\Payment\Controller ...)
     *
     * @return array
     */
    public static function system()
    {
        return [
            // NAME USERNAME PASSWORD ACTIVATE_SECTION · ปุ่ม = ลิงก์ยืนยันอีเมล (ไม่ต้องยืนยัน = หน้าเว็บ)
            'registration' => [
                'th' => ['ตอบรับการสมัครสมาชิก', 'ยินดีต้อนรับสู่ %WEBTITLE%', self::page('th',
                    'บัญชีของคุณพร้อมใช้งานแล้ว', '🎉', 'ยินดีต้อนรับสู่ %WEBTITLE%',
                    self::p('สวัสดีคุณ <strong>%NAME%</strong>')
                    .self::p('ขอบคุณที่สมัครสมาชิกกับเรา บัญชีของคุณถูกสร้างเรียบร้อยแล้ว ข้อมูลสำหรับเข้าสู่ระบบมีดังนี้')
                    .self::rows(['ชื่อผู้ใช้' => '%USERNAME%', 'รหัสผ่าน' => '%PASSWORD%'])
                    .self::p('%ACTIVATE_SECTION%')
                    .self::note('เก็บอีเมลฉบับนี้ไว้เป็นความลับ และแนะนำให้เปลี่ยนรหัสผ่านหลังเข้าสู่ระบบครั้งแรก'),
                    ['%BUTTON_URL%', '%BUTTON_LABEL%'])],
                'en' => ['Welcome new member', 'Welcome to %WEBTITLE%', self::page('en',
                    'Your account is ready', '🎉', 'Welcome to %WEBTITLE%',
                    self::p('Hello <strong>%NAME%</strong>,')
                    .self::p('Thank you for signing up. Your account has been created — here are your sign-in details.')
                    .self::rows(['Username' => '%USERNAME%', 'Password' => '%PASSWORD%'])
                    .self::p('%ACTIVATE_SECTION%')
                    .self::note('Keep this e-mail private, and change your password after you sign in for the first time.'),
                    ['%BUTTON_URL%', '%BUTTON_LABEL%'])]
            ],
            // NAME ACTIVATE_URL
            'activation' => [
                'th' => ['ยืนยันที่อยู่อีเมล', 'ยืนยันอีเมลของคุณที่ %WEBTITLE%', self::page('th',
                    'กดปุ่มเพื่อยืนยันอีเมลของคุณ', '✉️', 'ยืนยันที่อยู่อีเมลของคุณ',
                    self::p('สวัสดีคุณ <strong>%NAME%</strong>')
                    .self::p('กรุณากดปุ่มด้านล่างเพื่อยืนยันว่าอีเมลนี้เป็นของคุณ หลังยืนยันแล้วจึงจะใช้งานบัญชีได้เต็มที่')
                    .self::note('ถ้าคุณไม่ได้สมัครสมาชิกที่ %WEBTITLE% ไม่ต้องทำอะไร บัญชีจะไม่ถูกเปิดใช้งาน'),
                    ['%ACTIVATE_URL%', 'ยืนยันอีเมล'])],
                'en' => ['Verify email address', 'Verify your email at %WEBTITLE%', self::page('en',
                    'Confirm your e-mail address', '✉️', 'Verify your e-mail address',
                    self::p('Hello <strong>%NAME%</strong>,')
                    .self::p('Please press the button below to confirm that this e-mail address belongs to you. Your account is fully active once it is verified.')
                    .self::note('If you did not sign up at %WEBTITLE%, you can ignore this e-mail — the account will not be activated.'),
                    ['%ACTIVATE_URL%', 'Verify e-mail'])]
            ],
            // EMAIL RESET_URL EXPIRY_MINUTES
            'password_reset' => [
                'th' => ['ขอรหัสผ่านใหม่', '[%WEBTITLE%] ตั้งรหัสผ่านใหม่', self::page('th',
                    'ลิงก์สำหรับตั้งรหัสผ่านใหม่ของคุณ', '🔑', 'ตั้งรหัสผ่านใหม่',
                    self::p('เราได้รับคำขอตั้งรหัสผ่านใหม่สำหรับบัญชี <strong>%EMAIL%</strong>')
                    .self::p('กดปุ่มด้านล่างเพื่อตั้งรหัสผ่านใหม่ ลิงก์นี้ใช้ได้ภายใน <strong>%EXPIRY_MINUTES% นาที</strong> และใช้ได้ครั้งเดียว')
                    .self::note('ถ้าคุณไม่ได้ขอตั้งรหัสผ่านใหม่ ไม่ต้องทำอะไร รหัสผ่านเดิมยังใช้ได้ตามปกติ'),
                    ['%RESET_URL%', 'ตั้งรหัสผ่านใหม่'])],
                'en' => ['Password reset request', '[%WEBTITLE%] Reset your password', self::page('en',
                    'Your password reset link', '🔑', 'Reset your password',
                    self::p('We received a request to reset the password of <strong>%EMAIL%</strong>.')
                    .self::p('Press the button below to choose a new password. The link works for <strong>%EXPIRY_MINUTES% minutes</strong> and only once.')
                    .self::note('If you did not ask for this, you can ignore this e-mail — your current password still works.'),
                    ['%RESET_URL%', 'Reset password'])]
            ],
            // NAME LOGIN_URL
            'account_approved' => [
                'th' => ['บัญชีได้รับการอนุมัติ', 'บัญชีของคุณที่ %WEBTITLE% ได้รับการอนุมัติแล้ว', self::page('th',
                    'เข้าสู่ระบบได้แล้ว', '✅', 'บัญชีของคุณได้รับการอนุมัติแล้ว',
                    self::p('สวัสดีคุณ <strong>%NAME%</strong>')
                    .self::p('ผู้ดูแลระบบได้อนุมัติบัญชีของคุณที่ %WEBTITLE% เรียบร้อยแล้ว คุณสามารถเข้าสู่ระบบและเริ่มใช้งานได้ทันที'),
                    ['%LOGIN_URL%', 'เข้าสู่ระบบ'])],
                'en' => ['Account approved', 'Your account at %WEBTITLE% has been approved', self::page('en',
                    'You can sign in now', '✅', 'Your account has been approved',
                    self::p('Hello <strong>%NAME%</strong>,')
                    .self::p('An administrator has approved your account at %WEBTITLE%. You can sign in and start using it right away.'),
                    ['%LOGIN_URL%', 'Sign in'])]
            ],
            // ADMIN_URL
            'admin_new_member' => [
                'th' => ['แจ้งผู้ดูแลเมื่อมีสมาชิกใหม่', '[%WEBTITLE%] มีสมาชิกใหม่รอการอนุมัติ', self::page('th',
                    'มีสมาชิกใหม่รอการตรวจสอบ', '👤', 'มีสมาชิกใหม่รอการอนุมัติ',
                    self::p('มีผู้สมัครสมาชิกใหม่ที่ %WEBTITLE% และกำลังรอการอนุมัติจากผู้ดูแล')
                    .self::p('กดปุ่มด้านล่างเพื่อเปิดหน้าสมาชิก ตรวจสอบข้อมูล และอนุมัติบัญชี'),
                    ['%ADMIN_URL%', 'ตรวจสอบสมาชิก'])],
                'en' => ['New member notification (admin)', '[%WEBTITLE%] New member awaiting approval', self::page('en',
                    'A new member is waiting for review', '👤', 'A new member is awaiting approval',
                    self::p('Someone has signed up at %WEBTITLE% and is waiting for an administrator to approve the account.')
                    .self::p('Press the button below to open the members page, review the details and approve the account.'),
                    ['%ADMIN_URL%', 'Review members'])]
            ],
            // ORDER_NO PAID PAYMENT_METHOD COMMENT
            'payment_notify' => [
                'th' => ['ตอบรับการแจ้งชำระเงิน', '[%WEBTITLE%] ได้รับแจ้งการชำระเงิน คำสั่งซื้อ %ORDER_NO%', self::page('th',
                    'เราได้รับแจ้งการชำระเงินของคุณแล้ว', '💳', 'ได้รับแจ้งการชำระเงินแล้ว',
                    self::p('ขอบคุณสำหรับการชำระเงิน เราได้รับแจ้งการชำระเงินของคุณเรียบร้อยแล้ว รายละเอียดมีดังนี้')
                    .self::rows(['เลขที่คำสั่งซื้อ' => '%ORDER_NO%', 'ยอดชำระ' => '%PAID% บาท', 'ช่องทางการชำระ' => '%PAYMENT_METHOD%', 'หมายเหตุ' => '%COMMENT%'])
                    .self::p('เจ้าหน้าที่จะตรวจสอบและดำเนินการต่อโดยเร็วที่สุด หากมีข้อสงสัยสามารถตอบกลับอีเมลฉบับนี้ได้'),
                    ['%WEBURL%', 'ไปที่เว็บไซต์'])],
                'en' => ['Payment notification received', '[%WEBTITLE%] Payment notification received for order %ORDER_NO%', self::page('en',
                    'We have received your payment notification', '💳', 'Payment notification received',
                    self::p('Thank you for your payment. We have received your payment notification — here are the details.')
                    .self::rows(['Order number' => '%ORDER_NO%', 'Amount paid' => '%PAID% THB', 'Payment method' => '%PAYMENT_METHOD%', 'Note' => '%COMMENT%'])
                    .self::p('Our staff will check it and continue as soon as possible. If you have any question, just reply to this e-mail.'),
                    ['%WEBURL%', 'Visit website'])]
            ],
            // ---- ร้านค้า (modules/product — Product\Email\Model)
            // ผู้ซื้อ: NAME ORDER_NO ITEMS SUBTOTAL SHIPPING DISCOUNT TOTAL CURRENCY PAYMENT_METHOD PAYMENT_INFO ORDER_URL
            'order_received' => [
                'th' => ['ยืนยันคำสั่งซื้อ', '[%WEBTITLE%] ได้รับคำสั่งซื้อ %ORDER_NO% แล้ว', self::page('th',
                    'ขอบคุณสำหรับคำสั่งซื้อ', '🛒', 'ขอบคุณสำหรับคำสั่งซื้อ',
                    self::p('สวัสดีคุณ <strong>%NAME%</strong>')
                    .self::p('เราได้รับคำสั่งซื้อของคุณเรียบร้อยแล้ว รายละเอียดมีดังนี้')
                    .self::rows(['เลขที่คำสั่งซื้อ' => '%ORDER_NO%', 'สินค้า' => '%ITEMS%', 'ราคาสินค้า' => '%SUBTOTAL% %CURRENCY%', 'ค่าจัดส่ง' => '%SHIPPING% %CURRENCY%', 'ส่วนลด' => '%DISCOUNT% %CURRENCY%', 'ยอดรวมทั้งสิ้น' => '%TOTAL% %CURRENCY%', 'วิธีชำระเงิน' => '%PAYMENT_METHOD%'])
                    .self::p('%PAYMENT_INFO%', 'white-space:pre-line')
                    .self::note('ถ้าชำระเงินด้วยการโอน กรุณาแจ้งชำระเงินพร้อมแนบหลักฐานผ่านปุ่มด้านล่าง เราจะจัดส่งสินค้าหลังตรวจสอบการชำระเงินแล้ว'),
                    ['%ORDER_URL%', 'ดูคำสั่งซื้อ / แจ้งชำระเงิน'])],
                'en' => ['Order confirmation', '[%WEBTITLE%] Order %ORDER_NO% received', self::page('en',
                    'Thank you for your order', '🛒', 'Thank you for your order',
                    self::p('Hello <strong>%NAME%</strong>,')
                    .self::p('We have received your order. Here are the details.')
                    .self::rows(['Order number' => '%ORDER_NO%', 'Items' => '%ITEMS%', 'Subtotal' => '%SUBTOTAL% %CURRENCY%', 'Shipping' => '%SHIPPING% %CURRENCY%', 'Discount' => '%DISCOUNT% %CURRENCY%', 'Total' => '%TOTAL% %CURRENCY%', 'Payment method' => '%PAYMENT_METHOD%'])
                    .self::p('%PAYMENT_INFO%', 'white-space:pre-line')
                    .self::note('If you pay by bank transfer, please notify the payment with the proof using the button below. We ship once the payment is verified.'),
                    ['%ORDER_URL%', 'View order / notify payment'])]
            ],
            // ร้าน: ORDER_NO NAME PHONE EMAIL ADDRESS ITEMS TOTAL CURRENCY PAYMENT_METHOD NOTE ADMIN_URL
            'order_new_shop' => [
                'th' => ['แจ้งร้านเมื่อมีคำสั่งซื้อใหม่', '[%WEBTITLE%] คำสั่งซื้อใหม่ %ORDER_NO%', self::page('th',
                    'มีคำสั่งซื้อใหม่เข้ามา', '🛍️', 'มีคำสั่งซื้อใหม่',
                    self::p('มีลูกค้าสั่งซื้อสินค้าที่ %WEBTITLE% รายละเอียดมีดังนี้')
                    .self::rows(['เลขที่คำสั่งซื้อ' => '%ORDER_NO%', 'ลูกค้า' => '%NAME%', 'โทรศัพท์' => '%PHONE%', 'อีเมล' => '%EMAIL%', 'ที่อยู่จัดส่ง' => '%ADDRESS%', 'สินค้า' => '%ITEMS%', 'ยอดรวมทั้งสิ้น' => '%TOTAL% %CURRENCY%', 'วิธีชำระเงิน' => '%PAYMENT_METHOD%', 'หมายเหตุ' => '%NOTE%']),
                    ['%ADMIN_URL%', 'เปิดคำสั่งซื้อ'])],
                'en' => ['New order notification (shop)', '[%WEBTITLE%] New order %ORDER_NO%', self::page('en',
                    'A new order has arrived', '🛍️', 'New order',
                    self::p('A customer has placed an order at %WEBTITLE%. Here are the details.')
                    .self::rows(['Order number' => '%ORDER_NO%', 'Customer' => '%NAME%', 'Phone' => '%PHONE%', 'E-mail' => '%EMAIL%', 'Shipping address' => '%ADDRESS%', 'Items' => '%ITEMS%', 'Total' => '%TOTAL% %CURRENCY%', 'Payment method' => '%PAYMENT_METHOD%', 'Note' => '%NOTE%']),
                    ['%ADMIN_URL%', 'Open order'])]
            ],
            // ร้าน: ORDER_NO NAME PAID CURRENCY PAYMENT_METHOD COMMENT ADMIN_URL
            'order_payment_shop' => [
                'th' => ['แจ้งร้านเมื่อลูกค้าแจ้งชำระเงิน', '[%WEBTITLE%] ลูกค้าแจ้งชำระเงิน คำสั่งซื้อ %ORDER_NO%', self::page('th',
                    'มีการแจ้งชำระเงินรอตรวจสอบ', '💰', 'ลูกค้าแจ้งชำระเงินแล้ว',
                    self::p('มีลูกค้าแจ้งการชำระเงินสำหรับคำสั่งซื้อต่อไปนี้ กรุณาตรวจสอบยอดเงินและยืนยันการชำระ')
                    .self::rows(['เลขที่คำสั่งซื้อ' => '%ORDER_NO%', 'ลูกค้า' => '%NAME%', 'ยอดที่แจ้ง' => '%PAID% %CURRENCY%', 'ช่องทางการชำระ' => '%PAYMENT_METHOD%', 'หมายเหตุ' => '%COMMENT%']),
                    ['%ADMIN_URL%', 'ตรวจสอบการชำระเงิน'])],
                'en' => ['Payment notification (shop)', '[%WEBTITLE%] Payment notified for order %ORDER_NO%', self::page('en',
                    'A payment is waiting for verification', '💰', 'A customer has notified a payment',
                    self::p('A customer has notified a payment for the order below. Please check the amount and confirm the payment.')
                    .self::rows(['Order number' => '%ORDER_NO%', 'Customer' => '%NAME%', 'Amount' => '%PAID% %CURRENCY%', 'Payment method' => '%PAYMENT_METHOD%', 'Note' => '%COMMENT%']),
                    ['%ADMIN_URL%', 'Verify payment'])]
            ],
            // ผู้ซื้อ: NAME ORDER_NO TOTAL CURRENCY ORDER_URL
            'order_paid' => [
                'th' => ['ยืนยันการชำระเงิน', '[%WEBTITLE%] ยืนยันการชำระเงิน คำสั่งซื้อ %ORDER_NO%', self::page('th',
                    'ตรวจสอบการชำระเงินเรียบร้อย', '✅', 'ยืนยันการชำระเงินเรียบร้อย',
                    self::p('สวัสดีคุณ <strong>%NAME%</strong>')
                    .self::p('เราได้ตรวจสอบการชำระเงินของคุณเรียบร้อยแล้ว และกำลังเตรียมจัดส่งสินค้า')
                    .self::rows(['เลขที่คำสั่งซื้อ' => '%ORDER_NO%', 'ยอดรวม' => '%TOTAL% %CURRENCY%']),
                    ['%ORDER_URL%', 'ดูคำสั่งซื้อ'])],
                'en' => ['Payment confirmed', '[%WEBTITLE%] Payment confirmed for order %ORDER_NO%', self::page('en',
                    'Your payment has been verified', '✅', 'Payment confirmed',
                    self::p('Hello <strong>%NAME%</strong>,')
                    .self::p('We have verified your payment and are preparing your order for shipping.')
                    .self::rows(['Order number' => '%ORDER_NO%', 'Total' => '%TOTAL% %CURRENCY%']),
                    ['%ORDER_URL%', 'View order'])]
            ],
            // ผู้ซื้อ: NAME ORDER_NO SHIPPING_METHOD TRACKING_NO NOTE ORDER_URL
            'order_shipped' => [
                'th' => ['แจ้งการจัดส่งสินค้า', '[%WEBTITLE%] จัดส่งสินค้าแล้ว คำสั่งซื้อ %ORDER_NO%', self::page('th',
                    'สินค้าของคุณถูกจัดส่งแล้ว', '📦', 'สินค้าของคุณถูกจัดส่งแล้ว',
                    self::p('สวัสดีคุณ <strong>%NAME%</strong>')
                    .self::p('เราได้จัดส่งสินค้าของคุณเรียบร้อยแล้ว ใช้เลขพัสดุด้านล่างติดตามสถานะการจัดส่งได้')
                    .self::rows(['เลขที่คำสั่งซื้อ' => '%ORDER_NO%', 'ขนส่งโดย' => '%SHIPPING_METHOD%', 'เลขพัสดุ' => '%TRACKING_NO%', 'หมายเหตุ' => '%NOTE%']),
                    ['%ORDER_URL%', 'ดูคำสั่งซื้อ'])],
                'en' => ['Shipping notification', '[%WEBTITLE%] Your order %ORDER_NO% has shipped', self::page('en',
                    'Your order is on its way', '📦', 'Your order has shipped',
                    self::p('Hello <strong>%NAME%</strong>,')
                    .self::p('Your order has been shipped. Use the tracking number below to follow the delivery.')
                    .self::rows(['Order number' => '%ORDER_NO%', 'Carrier' => '%SHIPPING_METHOD%', 'Tracking number' => '%TRACKING_NO%', 'Note' => '%NOTE%']),
                    ['%ORDER_URL%', 'View order'])]
            ],
            // ---- เอกสารใหม่ (modules/edocument): NAME DOCUMENT URL
            'edocument_new' => [
                'th' => ['แจ้งการส่งเอกสาร', '[%WEBTITLE%] มีเอกสารใหม่ส่งถึงคุณ', self::page('th',
                    'มีเอกสารใหม่ส่งถึงคุณ', '📄', 'มีเอกสารใหม่ส่งถึงคุณ',
                    self::p('สวัสดีคุณ <strong>%NAME%</strong>')
                    .self::p('มีเอกสารใหม่ส่งถึงคุณใน %WEBTITLE%')
                    .self::rows(['เอกสาร' => '%DOCUMENT%']),
                    ['%URL%', 'เปิดเอกสาร'])],
                'en' => ['New documents', '[%WEBTITLE%] A new document for you', self::page('en',
                    'A new document has been sent to you', '📄', 'A new document for you',
                    self::p('Hello <strong>%NAME%</strong>,')
                    .self::p('A new document has been sent to you at %WEBTITLE%.')
                    .self::rows(['Document' => '%DOCUMENT%']),
                    ['%URL%', 'Open document'])]
            ],
            // ---- ฟอร์มติดต่อ (index/contactsend) ถึงผู้ดูแล ตอบกลับ = ผู้ส่ง: NAME EMAIL PHONE SUBJECT MESSAGE
            'contact_message' => [
                'th' => ['ข้อความจากฟอร์มติดต่อ', '[%WEBTITLE%] ข้อความติดต่อใหม่: %SUBJECT%', self::page('th',
                    'มีข้อความใหม่จากฟอร์มติดต่อ', '💬', 'มีข้อความติดต่อใหม่',
                    self::p('มีผู้ส่งข้อความถึงคุณผ่านฟอร์มติดต่อของ %WEBTITLE% ตอบกลับอีเมลฉบับนี้เพื่อตอบผู้ส่งได้ทันที')
                    .self::rows(['ชื่อ' => '%NAME%', 'อีเมล' => '%EMAIL%', 'โทรศัพท์' => '%PHONE%', 'เรื่อง' => '%SUBJECT%'])
                    .self::p('%MESSAGE%', 'white-space:pre-line;padding:16px;background:#f8fafc;border-radius:10px;border:1px solid #e2e8f0'))],
                'en' => ['Contact form message', '[%WEBTITLE%] New contact message: %SUBJECT%', self::page('en',
                    'A new message from the contact form', '💬', 'New contact message',
                    self::p('Someone sent you a message through the contact form of %WEBTITLE%. Reply to this e-mail to answer them directly.')
                    .self::rows(['Name' => '%NAME%', 'E-mail' => '%EMAIL%', 'Phone' => '%PHONE%', 'Subject' => '%SUBJECT%'])
                    .self::p('%MESSAGE%', 'white-space:pre-line;padding:16px;background:#f8fafc;border-radius:10px;border:1px solid #e2e8f0'))]
            ],
            // ---- โดเมน (gcms.in.th modules/domain): NAME ORDER_NO ITEMS TOTAL CURRENCY PAYMENT_URL
            'domain_order' => [
                'th' => ['แจ้งรายละเอียดการสั่งซื้อโดเมน', '[%WEBTITLE%] คำสั่งซื้อ %ORDER_NO% — จดโดเมน ต่ออายุ และ Hosting', self::page('th',
                    'รายละเอียดคำสั่งซื้อและการชำระเงิน', '🌐', 'รายละเอียดการสั่งซื้อ',
                    self::p('สวัสดีคุณ <strong>%NAME%</strong>')
                    .self::p('ขอบคุณที่ใช้บริการจดโดเมนและ Hosting กับเรา รายละเอียดคำสั่งซื้อของคุณมีดังนี้')
                    .self::rows(['เลขที่คำสั่งซื้อ' => '%ORDER_NO%', 'รายการ' => '%ITEMS%', 'ยอดที่ต้องชำระ' => '%TOTAL% %CURRENCY%'])
                    .self::note('กรุณาชำระเงินและแจ้งการชำระผ่านปุ่มด้านล่าง บริการจะเริ่มทำงานหลังตรวจสอบการชำระเงินแล้ว'),
                    ['%PAYMENT_URL%', 'ชำระเงิน / แจ้งชำระ'])],
                'en' => ['Domain order details', '[%WEBTITLE%] Order %ORDER_NO% — Domain, renewal and hosting', self::page('en',
                    'Your order and payment details', '🌐', 'Order details',
                    self::p('Hello <strong>%NAME%</strong>,')
                    .self::p('Thank you for choosing our domain and hosting services. Here are the details of your order.')
                    .self::rows(['Order number' => '%ORDER_NO%', 'Items' => '%ITEMS%', 'Amount due' => '%TOTAL% %CURRENCY%'])
                    .self::note('Please pay and tell us about the payment using the button below. The service starts once the payment is verified.'),
                    ['%PAYMENT_URL%', 'Pay / notify payment'])]
            ],
            // ---- เว็บไซต์ของลูกค้า (gcms.in.th sys-admin)
            // เปิดเว็บใหม่: NAME DOMAIN SITE_URL LOGIN_URL USERNAME PASSWORD
            'site_created' => [
                'th' => ['แจ้งเปิดเว็บไซต์ใหม่', '[%WEBTITLE%] เว็บไซต์ %DOMAIN% ของคุณพร้อมใช้งานแล้ว', self::page('th',
                    'ข้อมูลสำหรับเข้าระบบเว็บไซต์ใหม่ของคุณ', '🌟', 'เว็บไซต์ใหม่ของคุณพร้อมแล้ว',
                    self::p('สวัสดีคุณ <strong>%NAME%</strong>')
                    .self::p('เราได้สร้างเว็บไซต์ของคุณเรียบร้อยแล้ว ข้อมูลสำหรับเข้าสู่ระบบผู้ดูแลมีดังนี้')
                    .self::rows(['เว็บไซต์' => '%SITE_URL%', 'หน้าผู้ดูแล' => '%LOGIN_URL%', 'ชื่อผู้ใช้' => '%USERNAME%', 'รหัสผ่าน' => '%PASSWORD%'])
                    .self::note('เก็บอีเมลฉบับนี้ไว้เป็นความลับ และเปลี่ยนรหัสผ่านหลังเข้าสู่ระบบครั้งแรก'),
                    ['%LOGIN_URL%', 'เข้าสู่ระบบผู้ดูแล'])],
                'en' => ['New website created', '[%WEBTITLE%] Your website %DOMAIN% is ready', self::page('en',
                    'Sign-in details of your new website', '🌟', 'Your new website is ready',
                    self::p('Hello <strong>%NAME%</strong>,')
                    .self::p('We have created your website. Here are the administrator sign-in details.')
                    .self::rows(['Website' => '%SITE_URL%', 'Admin page' => '%LOGIN_URL%', 'Username' => '%USERNAME%', 'Password' => '%PASSWORD%'])
                    .self::note('Keep this e-mail private, and change your password after you sign in for the first time.'),
                    ['%LOGIN_URL%', 'Sign in as administrator'])]
            ],
            // คำสั่งซื้อเปลี่ยนเป็นชำระแล้ว: ORDER_NO DOMAIN PACKAGE TOTAL PAID
            'site_paid' => [
                'th' => ['ยืนยันการชำระเงินค่าบริการเว็บไซต์', '[%WEBTITLE%] ได้รับชำระเงิน คำสั่งซื้อ %ORDER_NO%', self::page('th',
                    'ได้รับการชำระเงินแล้ว', '💳', 'ได้รับการชำระเงินแล้ว',
                    self::p('ขอบคุณสำหรับการชำระเงิน เราได้รับยอดชำระของคุณเรียบร้อยแล้ว')
                    .self::rows(['เลขที่คำสั่งซื้อ' => '%ORDER_NO%', 'เว็บไซต์' => '%DOMAIN%', 'แพ็คเกจ' => '%PACKAGE%', 'ยอดรวม' => '%TOTAL% บาท', 'ชำระแล้ว' => '%PAID% บาท'])
                    .self::p('เราจะเปิดใช้งานบริการให้โดยเร็วที่สุด และแจ้งให้ทราบอีกครั้งทางอีเมล'),
                    ['%WEBURL%', 'ไปที่เว็บไซต์'])],
                'en' => ['Website service payment confirmed', '[%WEBTITLE%] Payment received for order %ORDER_NO%', self::page('en',
                    'Payment received', '💳', 'Payment received',
                    self::p('Thank you for your payment. We have received it.')
                    .self::rows(['Order number' => '%ORDER_NO%', 'Website' => '%DOMAIN%', 'Package' => '%PACKAGE%', 'Total' => '%TOTAL% THB', 'Paid' => '%PAID% THB'])
                    .self::p('We will activate the service as soon as possible and let you know by e-mail.'),
                    ['%WEBURL%', 'Visit website'])]
            ],
            // คำสั่งซื้อเปลี่ยนเป็นเปิดใช้งาน: ORDER_NO DOMAIN SITE_URL PACKAGE EXPIRE
            'site_active' => [
                'th' => ['แจ้งเปิดใช้งานบริการเว็บไซต์', '[%WEBTITLE%] เว็บไซต์ %DOMAIN% เปิดใช้งานแล้ว', self::page('th',
                    'บริการของคุณเปิดใช้งานแล้ว', '🚀', 'เว็บไซต์ของคุณเปิดใช้งานแล้ว',
                    self::p('เราได้เปิดใช้งานบริการของคุณเรียบร้อยแล้ว')
                    .self::rows(['เลขที่คำสั่งซื้อ' => '%ORDER_NO%', 'เว็บไซต์' => '%DOMAIN%', 'แพ็คเกจ' => '%PACKAGE%', 'ใช้งานได้ถึง' => '%EXPIRE%'])
                    .self::p('ขอบคุณที่ไว้วางใจใช้บริการ หากต้องการความช่วยเหลือสามารถตอบกลับอีเมลฉบับนี้ได้'),
                    ['%SITE_URL%', 'เปิดเว็บไซต์'])],
                'en' => ['Website service activated', '[%WEBTITLE%] Your website %DOMAIN% is active', self::page('en',
                    'Your service is active', '🚀', 'Your website is active',
                    self::p('Your service is now active.')
                    .self::rows(['Order number' => '%ORDER_NO%', 'Website' => '%DOMAIN%', 'Package' => '%PACKAGE%', 'Active until' => '%EXPIRE%'])
                    .self::p('Thank you for your trust. If you need any help, just reply to this e-mail.'),
                    ['%SITE_URL%', 'Open website'])]
            ],
            // เตือนหมดอายุ (sys-admin → ลูกค้า): NAME DOMAIN EXPIRE STATUS
            'site_expiry' => [
                'th' => ['แจ้งเตือนการต่ออายุเว็บไซต์', '[%WEBTITLE%] แจ้งเตือนการต่ออายุเว็บไซต์ %DOMAIN%', self::page('th',
                    'เว็บไซต์ของคุณใกล้หมดอายุ', '⏰', 'แจ้งเตือนการต่ออายุเว็บไซต์',
                    self::p('สวัสดีคุณ <strong>%NAME%</strong>')
                    .self::p('เว็บไซต์ <strong>%DOMAIN%</strong> : %STATUS% กรุณาติดต่อเราเพื่อต่ออายุบริการ เว็บไซต์จะได้ไม่หยุดทำงาน')
                    .self::rows(['เว็บไซต์' => '%DOMAIN%', 'วันหมดอายุ' => '%EXPIRE%'])
                    .self::note('ถ้าต่ออายุเรียบร้อยแล้ว ขออภัยหากอีเมลฉบับนี้ส่งถึงคุณซ้ำ'),
                    ['%WEBURL%', 'ติดต่อต่ออายุ'])],
                'en' => ['Website renewal reminder', '[%WEBTITLE%] Renewal reminder for %DOMAIN%', self::page('en',
                    'Your website is about to expire', '⏰', 'Website renewal reminder',
                    self::p('Hello <strong>%NAME%</strong>,')
                    .self::p('Your website <strong>%DOMAIN%</strong>: %STATUS%. Please contact us to renew the service so that it keeps running.')
                    .self::rows(['Website' => '%DOMAIN%', 'Expiry date' => '%EXPIRE%'])
                    .self::note('If you have already renewed, please ignore this e-mail.'),
                    ['%WEBURL%', 'Contact us to renew'])]
            ]
        ];
    }
}
