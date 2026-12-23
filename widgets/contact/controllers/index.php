<?php
/**
 * @filesource widgets/contact/controllers/index.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */

namespace Widgets\Contact\Controllers;

use Kotchasan\Language;
use Kotchasan\Template;

/**
 * Widget: contact form. Submits to api/index/contactsend, which notifies every
 * admin (status = 1) across all their channels (e-mail, LINE, Telegram). The
 * submit is handled by widgets/contact/script.js (loaded on every frontend
 * page). Ports gcms241021 Widgets\Contact onto the current widget convention.
 *
 * {WIDGET_CONTACT}
 * {WIDGET_CONTACT extra=Table for how many}  one more field with this label (escaped like widgets/marquee) — its answer
 * comes first in the message
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 1.0
 */
class Index extends \Kotchasan\Controller
{
    /**
     * No automatic position injection; rendered via the {WIDGET_CONTACT} tag.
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
     * @param array $query_string extra= label of one more field
     *
     * @return string
     */
    public function get($query_string)
    {
        // Labels resolved in PHP (not via {LNG_} tokens) so the widget renders
        // correctly both on the frontend and in the Designer preview.
        $template = Template::createFromFile(ROOT_PATH.'widgets/contact/views/contact.html');
        $template->add([
            '/{ID}/' => uniqid('ct'),
            '/{ACTION}/' => WEB_URL.'api/index/contactsend',
            '/{L_NAME}/' => Language::get('Name'),
            '/{L_EMAIL}/' => Language::get('Email'),
            '/{L_PHONE}/' => Language::get('Phone'),
            '/{L_TOPIC}/' => Language::get('Topic'),
            '/{L_MESSAGE}/' => Language::get('Message'),
            '/{L_SEND}/' => Language::get('Send'),
            '/{EXTRA}/' => self::extra(self::decode($query_string['extra'] ?? ''))
        ]);

        return $template->render();
    }

    /**
     * The extra field ('' = none): the label goes with the answer, the message names it
     *
     * @param string $label
     *
     * @return string
     */
    private static function extra($label)
    {
        $label = mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags($label))), 0, 100);
        if ($label === '') {
            return '';
        }
        $label = strtr(\Kotchasan\Text::htmlspecialchars($label), ['{' => '&#x007B;', '}' => '&#x007D;', '$' => '&#36;', '\\' => '&#92;']);

        return '<div class="widget-contact__field"><span class="form-control icon-edit">'
            .'<input type="text" name="contact_extra" placeholder="'.$label.'" aria-label="'.$label.'" maxlength="200">'
            .'</span><input type="hidden" name="contact_extra_label" value="'.$label.'"></div>';
    }

    /**
     * A param value of the tag: entities decoded, then the characters the Designer escapes — the same as widgets/marquee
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
