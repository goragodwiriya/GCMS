<?php
/**
 * @filesource modules/index/controllers/contactsend.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */

namespace Index\Contactsend;

use Gcms\Api as ApiController;
use Kotchasan\Http\Request;
use Kotchasan\Language;
use Kotchasan\Validator;

/**
 * Public contact endpoint — POST api/index/contactsend
 *
 * Delivers a visitor's message to every admin-status user (status = 1)
 * across all channels they have configured: e-mail, LINE and Telegram.
 * Shared by the Contact widget (widgets/contact) and the Designer's
 * "Contact form" block (both post here via widgets/contact/script.js).
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 1.0
 */
class Controller extends ApiController
{
    /**
     * POST api/index/contactsend
     *
     * @param Request $request
     *
     * @return mixed
     */
    public function index(Request $request)
    {
        try {
            ApiController::validateMethod($request, 'POST');
            $this->validateCsrfToken($request);

            // Honeypot — bots fill hidden fields; drop silently as "success".
            if ($request->post('contact_hp')->toString() !== '') {
                return $this->successResponse([], Language::get('Your message was sent successfully'));
            }

            // Light per-session throttle (anti-spam): one submit / 20s.
            if (session_status() === PHP_SESSION_NONE) {
                @session_start();
            }
            $now = time();
            if (!empty($_SESSION['contact_last_sent']) && ($now - (int) $_SESSION['contact_last_sent']) < 20) {
                return $this->errorResponse(Language::get('Please wait a moment before sending again'), 429);
            }

            // Inputs (both the widget and the designer block post these names).
            $name = $request->post('contact_name')->topic(150);
            $email = $request->post('contact_email')->email();
            $phone = $request->post('contact_phone')->topic(50);
            $subject = $request->post('contact_subject')->topic(200);
            if ($subject === '') {
                $subject = $request->post('contact_detail')->topic(200);
            }
            $message = trim($request->post('contact_message')->textarea());
            // the widget's own extra field ({WIDGET_CONTACT extra=…}) with the label the visitor saw
            $extra = $request->post('contact_extra')->topic(200);
            $extraLabel = $request->post('contact_extra_label')->topic(100);

            // Validation
            $errors = [];
            if (mb_strlen($name) < 2) {
                $errors['contact_name'] = Language::get('Please fill in');
            }
            if ($email === '' || !Validator::email($email)) {
                $errors['contact_email'] = Language::get('Please enter a valid email address');
            }
            if ($message === '' && $subject === '') {
                $errors['contact_message'] = Language::get('Please fill in');
            }
            if (!empty($errors)) {
                return $this->formErrorResponse($errors, 422);
            }

            // ผู้รับ — ผู้ดูแล (status 1) ทุกคน: อีเมล + LINE + Telegram ข้อความเดียวกัน (Gcms\EmailTemplate::notify)
            // select() ทุกคอลัมน์ — ตาราง user ของบางรุ่นไม่มีคอลัมน์ email (อีเมลอยู่ที่ username)
            $admins = \Kotchasan\Model::createQuery()
                ->select()
                ->from('user')
                ->where([['status', 1], ['active', 1]])
                ->fetchAll();
            // ตอบกลับอีเมลฉบับนี้ = ตอบผู้ส่งข้อความ
            $results = \Gcms\EmailTemplate::notify('contact_message', $admins, [
                'NAME' => $name,
                'EMAIL' => $email,
                'PHONE' => $phone === '' ? '-' : $phone,
                'SUBJECT' => $subject === '' ? '-' : $subject,
                // textarea() เก็บ < > \ { } $ เป็น entity — คืนเป็นข้อความที่พิมพ์จริง render() ของแม่แบบ escape ให้เองรอบเดียว
                'MESSAGE' => ($extra === '' ? '' : ($extraLabel === '' ? '' : $extraLabel.': ').$extra."\n\n").\Kotchasan\Text::untextarea($message)
            ], [
                'replyTo' => $name.'<'.$email.'>'
            ]);
            if ($results['email'] === null && $results['line'] === null && $results['telegram'] === null) {
                return $this->errorResponse(Language::get('No admin recipients are configured'), 500);
            }
            $delivered = count(array_filter($results, fn($result) => $result === true));

            if ($delivered === 0) {
                return $this->errorResponse(Language::get('Unable to complete the transaction'), 502);
            }

            $_SESSION['contact_last_sent'] = $now;
            \Index\Log\Model::add(0, 'index', 'Index', 'Contact message from '.$name.' <'.$email.'>', 0);

            return $this->successResponse([
                'actions' => [
                    ['type' => 'notification', 'level' => 'success', 'message' => Language::get('Your message was sent successfully')]
                ]
            ], Language::get('Your message was sent successfully'));
        } catch (\Kotchasan\ApiException $e) {
            return $this->errorResponse($e->getMessage(), (int) $e->getCode() ?: 400, $e);
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }
}
