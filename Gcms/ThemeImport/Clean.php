<?php
/**
 * @filesource Gcms/ThemeImport/Clean.php
 *
 * ทำความสะอาด HTML ของเนื้อหาตัวอย่างจากแพ็กเกจธีม (content.json → ฐานข้อมูล) ก่อนบันทึก
 *
 * แพ็กเกจไม่มีลายเซ็นแล้ว ไฟล์ของธีมถูกตรวจและปฏิเสธทั้งแพ็กเกจถ้าไม่ปลอดภัย (Package::checkHtml/checkCss/checkSvg)
 * ส่วนเนื้อหา (บทความ หน้าเกี่ยวกับเรา …) เป็นข้อความที่ผู้ดูแลแก้ต่อได้ จึงตัดเฉพาะส่วนที่รันโค้ดได้ทิ้ง:
 *   ตัด    script style iframe(นอกจาก YouTube) object embed applet base meta link form และช่องกรอก
 *   ตัด    attribute on* · srcdoc · formaction · style ที่มี expression( javascript: url( · URL javascript:/vbscript:/data:
 *          (ยกเว้นรูป data:image/png|jpeg|gif|webp)
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */

namespace Gcms\ThemeImport;

class Clean
{
    /** element ที่ตัดทิ้งทั้งก้อน */
    const DROP = ['script', 'style', 'object', 'embed', 'applet', 'base', 'meta', 'link', 'form', 'input', 'button', 'textarea', 'select', 'frame', 'frameset'];

    /** attribute ที่มี URL */
    const URL_ATTRS = ['href', 'src', 'action', 'xlink:href', 'poster', 'background', 'cite', 'data'];

    /**
     * @param string $html
     *
     * @return string HTML ที่ปลอดภัย (ข้อความธรรมดาคืนตามเดิม)
     */
    public static function html($html)
    {
        $html = (string) $html;
        if ($html === '' || strpos($html, '<') === false && stripos($html, 'javascript:') === false) {
            return $html;
        }
        $doc = new \DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="gtb-clean-root">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $root = $doc->getElementById('gtb-clean-root');
        if (!$root) {
            return htmlspecialchars(strip_tags($html), ENT_QUOTES, 'UTF-8');
        }
        self::walk($root);
        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return $out;
    }

    /**
     * ช่องที่เป็นข้อความธรรมดา (ชื่อเรื่อง คำอธิบาย ชื่อ) — ไม่มีแท็กเหลือ
     *
     * @param string $text
     *
     * @return string
     */
    public static function text($text)
    {
        return trim(strip_tags((string) $text));
    }

    private static function walk(\DOMNode $node)
    {
        for ($i = $node->childNodes->length - 1; $i >= 0; $i--) {
            $child = $node->childNodes->item($i);
            if ($child instanceof \DOMComment) {
                $node->removeChild($child);
                continue;
            }
            if (!$child instanceof \DOMElement) {
                continue;
            }
            $tag = strtolower($child->tagName);
            if (in_array($tag, self::DROP, true) || ($tag === 'iframe' && !self::youtube($child->getAttribute('src')))) {
                $node->removeChild($child);
                continue;
            }
            for ($j = $child->attributes->length - 1; $j >= 0; $j--) {
                $attr = $child->attributes->item($j);
                $name = strtolower($attr->nodeName);
                $value = trim(preg_replace('/[\x00-\x20]+/', '', html_entity_decode($attr->nodeValue, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
                if (strpos($name, 'on') === 0 || in_array($name, ['srcdoc', 'formaction'], true)
                    || ($name === 'style' && preg_match('/expression\s*\(|javascript:|url\s*\(|behavior\s*:|-moz-binding/i', $attr->nodeValue))
                    || (in_array($name, self::URL_ATTRS, true) && self::unsafeUrl($value))) {
                    $child->removeAttribute($attr->nodeName);
                }
            }
            self::walk($child);
        }
    }

    private static function unsafeUrl($url)
    {
        return preg_match('/^(javascript|vbscript|data):/i', $url) === 1 && preg_match('#^data:image/(png|jpe?g|gif|webp);base64,#i', $url) !== 1;
    }

    private static function youtube($src)
    {
        return preg_match('#^https://(www\.)?(youtube\.com|youtube-nocookie\.com)/embed/[A-Za-z0-9_-]+#', (string) $src) === 1;
    }
}
