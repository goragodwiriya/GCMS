<?php
/**
 * @filesource modules/product/models/email.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Product\Email;

use Kotchasan\Language;

/**
 * อีเมลของร้านค้า (ไฟล์เดียวกันใน gcms.in.th และ gcms15.0.0)
 *
 * แม่แบบอยู่ในฐานข้อมูล (Gcms\EmailTemplate — เนื้อหาเริ่มต้นใน Gcms\EmailLayout::system())
 * - order_received      ผู้ซื้อ เมื่อสั่งซื้อจากหน้าร้าน
 * - order_new_shop      พนักงานร้าน เมื่อมีคำสั่งซื้อใหม่ (ถึงพนักงานร้าน = อีเมล + LINE + Telegram ข้อความเดียวกัน)
 * - order_payment_shop  พนักงานร้าน เมื่อผู้ซื้อแจ้งชำระเงิน
 * - order_paid          ผู้ซื้อ เมื่อร้านยืนยันการชำระเงิน
 * - order_shipped       ผู้ซื้อ เมื่อร้านจัดส่งสินค้า
 *
 * ส่งไม่สำเร็จไม่ทำให้คำสั่งซื้อล้ม (บันทึก log อย่างเดียว)
 * พนักงานร้าน = สมาชิกที่เปิดใช้งาน และเป็นผู้ดูแล (status 1) หรือมีสิทธิ์จัดการร้าน/ตรวจการชำระเงินของโมดูลนี้
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 1.0
 */
class Model extends \Kotchasan\KBase
{
    /**
     * ผู้ซื้อ: ได้รับคำสั่งซื้อแล้ว + แจ้งพนักงานร้าน
     *
     * @param object $module โมดูลสินค้า (id, module, config)
     * @param int    $orderId
     */
    public static function orderPlaced($module, $orderId)
    {
        $order = self::order($module->id, $orderId);
        if (!$order) {
            return;
        }
        $items = self::itemsText($order->id);
        $currency = self::currency($module);
        $method = self::paymentMethodText($order->payment_method);
        if (self::validEmail($order->cust_email)) {
            self::send('order_received', $order->cust_email, [
                'NAME' => $order->cust_name,
                'ORDER_NO' => $order->order_no,
                'ITEMS' => $items,
                'SUBTOTAL' => self::money($order->subtotal),
                'SHIPPING' => self::money($order->shipping_fee),
                'DISCOUNT' => self::money($order->discount),
                'TOTAL' => self::money($order->grand_total),
                'CURRENCY' => $currency,
                'PAYMENT_METHOD' => $method,
                'PAYMENT_INFO' => self::paymentInfo($module, $order->payment_method),
                'ORDER_URL' => self::orderUrl($module, $order)
            ]);
        }
        $staff = self::staff($module);
        if (!empty($staff) || !empty(self::$cfg->telegram_chat_id)) {
            self::notify('order_new_shop', $staff, [
                'ORDER_NO' => $order->order_no,
                'NAME' => $order->cust_name,
                'PHONE' => $order->cust_phone,
                'EMAIL' => $order->cust_email,
                'ADDRESS' => trim($order->ship_address.' '.$order->ship_province.' '.$order->ship_zipcode),
                'ITEMS' => $items,
                'TOTAL' => self::money($order->grand_total),
                'CURRENCY' => $currency,
                'PAYMENT_METHOD' => $method,
                'NOTE' => $order->note,
                'ADMIN_URL' => self::adminUrl($module, $order)
            ]);
        }
    }

    /**
     * พนักงานร้าน: ผู้ซื้อแจ้งชำระเงิน
     *
     * @param object $order       แถว product_order
     * @param array  $paymentData paid, payment_method, comment
     */
    public static function paymentNotified($order, array $paymentData)
    {
        $module = \Index\Module\Model::getModuleWithConfig('product', (int) $order->module_id);
        if (!$module) {
            return;
        }
        $staff = self::staff($module);
        if (empty($staff) && empty(self::$cfg->telegram_chat_id)) {
            return;
        }
        self::notify('order_payment_shop', $staff, [
            'ORDER_NO' => $order->order_no,
            'NAME' => $order->cust_name ?? '',
            'PAID' => self::money($paymentData['paid'] ?? 0),
            'CURRENCY' => self::currency($module),
            'PAYMENT_METHOD' => self::paymentMethodText($paymentData['payment_method'] ?? ''),
            'COMMENT' => $paymentData['comment'] ?? '',
            'ADMIN_URL' => self::adminUrl($module, $order)
        ]);
    }

    /**
     * ผู้ซื้อ: ร้านยืนยันการชำระเงินแล้ว
     *
     * @param object $module
     * @param int    $orderId
     */
    public static function orderPaid($module, $orderId)
    {
        $order = self::order($module->id, $orderId);
        if (!$order || !self::validEmail($order->cust_email)) {
            return;
        }
        self::send('order_paid', $order->cust_email, [
            'NAME' => $order->cust_name,
            'ORDER_NO' => $order->order_no,
            'TOTAL' => self::money($order->grand_total),
            'CURRENCY' => self::currency($module),
            'ORDER_URL' => self::orderUrl($module, $order)
        ]);
    }

    /**
     * ผู้ซื้อ: จัดส่งสินค้าแล้ว
     *
     * @param object $module
     * @param int    $orderId
     * @param int    $shippingMethodId
     * @param string $trackingNo
     * @param string $note
     */
    public static function orderShipped($module, $orderId, $shippingMethodId, $trackingNo, $note)
    {
        $order = self::order($module->id, $orderId);
        if (!$order || !self::validEmail($order->cust_email)) {
            return;
        }
        $method = '';
        foreach (\Product\Shipping\Model::options($module->id) as $option) {
            if ((int) $option['value'] === (int) $shippingMethodId) {
                $method = $option['text'];
            }
        }
        self::send('order_shipped', $order->cust_email, [
            'NAME' => $order->cust_name,
            'ORDER_NO' => $order->order_no,
            'SHIPPING_METHOD' => $method === '' ? '-' : $method,
            'TRACKING_NO' => $trackingNo === '' ? '-' : $trackingNo,
            'NOTE' => $note === '' ? '-' : $note,
            'ORDER_URL' => self::orderUrl($module, $order)
        ]);
    }

    /**
     * ถึงพนักงานร้าน: อีเมล + LINE + Telegram ข้อความเดียวกัน (Gcms\EmailTemplate::notify) ส่งไม่ได้บันทึก log
     *
     * @param string $code
     * @param array  $staff
     * @param array  $variables
     */
    private static function notify($code, array $staff, array $variables)
    {
        try {
            foreach (\Gcms\EmailTemplate::notify($code, $staff, $variables) as $channel => $result) {
                if ($result !== null && $result !== true) {
                    \Kotchasan\Logger::error('Product '.$channel.' '.$code.': '.$result);
                }
            }
        } catch (\Throwable $e) {
            \Kotchasan\Logger::error('Product notify '.$code.': '.$e->getMessage());
        }
    }

    /**
     * ส่งอีเมล ส่งไม่ได้บันทึก log
     *
     * @param string $code
     * @param string $to
     * @param array  $variables
     */
    private static function send($code, $to, array $variables)
    {
        try {
            $result = \Gcms\EmailTemplate::send($code, $to, $variables);
            if ($result !== true) {
                \Kotchasan\Logger::error('Product email '.$code.': '.$result);
            }
        } catch (\Throwable $e) {
            \Kotchasan\Logger::error('Product email '.$code.': '.$e->getMessage());
        }
    }

    /**
     * @param int $moduleId
     * @param int $orderId
     *
     * @return object|null
     */
    private static function order($moduleId, $orderId)
    {
        $order = \Kotchasan\Model::createQuery()
            ->select()
            ->from('product_order')
            ->where([['id', (int) $orderId], ['module_id', (int) $moduleId]])
            ->first();

        return $order ?: null;
    }

    /**
     * รายการสินค้า บรรทัดละรายการ "ชื่อ (ตัวเลือก) × จำนวน"
     *
     * @param int $orderId
     *
     * @return string
     */
    private static function itemsText($orderId)
    {
        $lines = [];
        $query = \Kotchasan\Model::createQuery()
            ->select('product_name', 'variant_label', 'qty', 'line_total')
            ->from('product_order_item')
            ->where(['order_id', (int) $orderId])
            ->orderBy('id');
        foreach ($query->fetchAll() as $item) {
            $name = trim($item->product_name.($item->variant_label === '' || $item->variant_label === null ? '' : ' ('.$item->variant_label.')'));
            $lines[] = $name.' × '.(int) $item->qty.' = '.self::money($item->line_total);
        }

        return implode("\n", $lines);
    }

    /**
     * @param object $module
     *
     * @return string
     */
    private static function currency($module)
    {
        $config = $module->config ?? null;

        return (string) ($config->currency ?? $config->currency_unit ?? 'THB') ?: 'THB';
    }

    /**
     * @param mixed $value
     *
     * @return string
     */
    private static function money($value)
    {
        return number_format((float) $value, 2);
    }

    /**
     * @param string $method bank_transfer|cod|pos
     *
     * @return string
     */
    private static function paymentMethodText($method)
    {
        $texts = [
            'bank_transfer' => 'Bank transfer',
            'cod' => 'Cash on delivery',
            'pos' => 'POS'
        ];

        return isset($texts[$method]) ? Language::get($texts[$method]) : (string) $method;
    }

    /**
     * วิธีชำระเงินของร้าน (บัญชีธนาคาร, พร้อมเพย์) สำหรับคำสั่งซื้อที่โอนเงิน
     *
     * @param object $module
     * @param string $method
     *
     * @return string
     */
    private static function paymentInfo($module, $method)
    {
        if ($method !== 'bank_transfer') {
            return '';
        }
        $config = $module->config ?? null;
        $lines = [];
        $bank = trim(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", (string) ($config->bank_info ?? ''))));
        if ($bank !== '') {
            $lines[] = $bank;
        }
        if (!empty($config->promptpay_id)) {
            $lines[] = Language::get('PromptPay').': '.$config->promptpay_id;
        }

        return implode("\n", $lines);
    }

    /**
     * หน้าคำสั่งซื้อของผู้ซื้อ (หน้ารับชำระของโมดูล — เปิดได้โดยไม่ต้องเข้าระบบ)
     *
     * @param object $module
     * @param object $order
     *
     * @return string
     */
    private static function orderUrl($module, $order)
    {
        return \Product\Index\Controller::url($module->module, '', 0, false, 'order_no='.rawurlencode($order->order_no).'&amount='.(float) $order->grand_total);
    }

    /**
     * หน้าคำสั่งซื้อในหน้าผู้ดูแล
     *
     * @param object $module
     * @param object $order
     *
     * @return string
     */
    private static function adminUrl($module, $order)
    {
        return \Gcms\Api::siteUrl().'admin/product-order?id='.(int) $order->id.'&module_id='.(int) $module->id;
    }

    /**
     * พนักงานร้าน (แถว user — อีเมล LINE Telegram)
     *
     * @param object $module
     *
     * @return array
     */
    private static function staff($module)
    {
        $config = $module->config ?? null;
        $statuses = [1];
        foreach (['can_manage', 'can_verify_payment'] as $key) {
            if (isset($config->{$key}) && is_array($config->{$key})) {
                $statuses = array_merge($statuses, array_map('intval', $config->{$key}));
            }
        }
        $query = \Kotchasan\Model::createQuery()
            // select() ทุกคอลัมน์ — ตาราง user ของบางรุ่นไม่มีคอลัมน์ email (gcms15 ใช้ username)
            ->select()
            ->from('user')
            ->where(['active', 1]);
        $staff = [];
        foreach ($query->fetchAll() as $user) {
            $permission = ','.str_replace(' ', '', (string) $user->permission).',';
            if (in_array((int) $user->status, $statuses, true)
                || strpos($permission, ',can_manage_product,') !== false
                || strpos($permission, ',can_verify_payment,') !== false
            ) {
                $staff[] = $user;
            }
        }

        return $staff;
    }

    /**
     * @param string $email
     *
     * @return bool
     */
    private static function validEmail($email)
    {
        return is_string($email) && $email !== '' && \Kotchasan\Validator::email($email);
    }
}
