<?php
/**
 * @filesource Gcms/ThemeImport/Package.php
 *
 * แพ็กเกจธีมจาก GCMS Theme Builder (.gcmstheme) — เปิดและตรวจทุกข้อก่อนติดตั้ง
 * (spec 06 §3 ของ Theme Builder · ต้นแบบคือ lib/package/verify.mjs ในโปรเจ็ค web_gen)
 *
 * ไม่ไว้ใจแพ็กเกจ: ตรวจรูปแบบ, SHA-256 ของทุกไฟล์ตาม manifest และเนื้อไฟล์ของธีม (สคริปต์ on* URL CSS SVG)
 * ไม่แตกไฟล์ลงดิสก์จนกว่าจะผ่านทั้งหมด (อ่านเนื้อไฟล์จาก zip เข้าหน่วยความจำ ภายใต้เพดานขนาด)
 * ไม่มีลายเซ็นแล้ว (2026-11-20): ผู้ดูแลอัปโหลดไฟล์เข้าเว็บของตัวเอง ความปลอดภัยมาจากการตรวจเนื้อไฟล์
 * ส่วน HTML ของเนื้อหาตัวอย่างถูกทำความสะอาดตอนใส่ลงฐานข้อมูล (Clean)
 * signature.json ของแพ็กเกจรุ่นเก่ายังรับได้ แต่ไม่ถูกอ่าน
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */

namespace Gcms\ThemeImport;

class Package
{
    /** เพดาน (ตรงกับ contract.limits ของ Theme Builder) */
    const MAX_PACKAGE_BYTES = 26214400;
    const MAX_FILE_BYTES = 5242880;
    const MAX_FILES = 2000;
    /** zip bomb: ขนาดหลังแตก / ขนาดบีบ ต่อไฟล์ */
    const MAX_RATIO = 200;

    const THEME_EXT = '/\.(html|json|css|svg|webp|png|jpe?g|gif|ico|woff2|txt)$/i';
    const MEDIA_EXT = '/\.(webp|png|jpe?g|gif|svg|pdf|mp4|zip|docx?|xlsx?|pptx?|txt)$/i';

    /** widget ที่หน้าแรกจากแพ็กเกจห้ามใช้ (ของระบบ hosting / ใช้ได้เฉพาะหน้ารายละเอียด) */
    const FORBIDDEN_WIDGETS = ['CHECKDOMAIN', 'DOMAINPRICING', 'RELATED', 'SHARE', 'LANGUAGE'];
    /** macro ที่ home.html ใช้ได้ (นอกจาก {LNG_…} และ {WIDGET_…}) */
    const HOME_MACROS = ['DETAIL', 'WEBURL', 'SKIN'];

    /** @var array<string,string> ชื่อไฟล์ใน zip => เนื้อไฟล์ */
    public $files = [];
    /** @var array|null */
    public $manifest = null;
    /** @var array|null */
    public $content = null;
    /** @var string[] ข้อความภาษาอังกฤษที่ใส่ค่าแล้ว (log · ข้อความตอบกลับ) */
    public $errors = [];
    /** @var string[] */
    public $warnings = [];
    /** @var array[] ข้อผิดพลาดแบบแปลได้ ['key' => ข้อความต้นฉบับมี {ชื่อ}, 'params' => ค่า] — ตรงกับ $errors ทีละรายการ */
    public $issues = [];
    /** @var array[] คำเตือนแบบแปลได้ — ตรงกับ $warnings ทีละรายการ */
    public $notices = [];

    /**
     * ข้อความต้นฉบับ + ค่า → ข้อความที่ใส่ค่าแล้ว ({name} แบบเดียวกับ Now.translate)
     *
     * @param string $key
     * @param array  $params
     *
     * @return string
     */
    public static function text($key, array $params = [])
    {
        $map = [];
        foreach ($params as $name => $value) {
            // ค่าที่เป็นข้อความซ้อน (['key' => …, 'params' => …]) ใส่ค่าของมันก่อน
            if (is_object($value)) {
                $value = (array) $value;
            }
            $map['{'.$name.'}'] = is_array($value) ? (isset($value['key']) ? self::text((string) $value['key'], (array) ($value['params'] ?? [])) : '') : (string) $value;
        }

        return strtr($key, $map);
    }

    /**
     * ขนาดไฟล์สำหรับแสดง (1.5 MB)
     *
     * @param int $bytes
     *
     * @return string
     */
    public static function size($bytes)
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = 0;
        $value = (float) $bytes;
        while ($value >= 1024 && $i < 3) {
            $value /= 1024;
            ++$i;
        }

        return ($i === 0 ? (string) (int) $value : rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.')).' '.$units[$i];
    }

    /**
     * บันทึกข้อผิดพลาด
     *
     * @param string $key    ข้อความภาษาอังกฤษ (คีย์ภาษา) มี {ชื่อ} แทนค่า
     * @param array  $params
     */
    private function fail($key, array $params = [])
    {
        $this->issues[] = ['key' => $key, 'params' => (object) $params];
        $this->errors[] = self::text($key, $params);
    }

    /**
     * บันทึกคำเตือน
     *
     * @param string $key
     * @param array  $params
     */
    private function warn($key, array $params = [])
    {
        $this->notices[] = ['key' => $key, 'params' => (object) $params];
        $this->warnings[] = self::text($key, $params);
    }

    /**
     * แพลตฟอร์มของเว็บนี้ — gcms.in.th มี Designer
     *
     * @return string gcms15 | gcms.in.th
     */
    public static function platform()
    {
        return is_dir(ROOT_PATH.'modules/designer') ? 'gcms.in.th' : 'gcms15';
    }

    /**
     * widget ที่เว็บนี้มี (ชื่อตัวพิมพ์ใหญ่) ยกเว้นที่ห้ามใช้ในหน้าแรก
     *
     * @return string[]
     */
    public static function widgets()
    {
        $out = [];
        foreach (glob(ROOT_PATH.'widgets/*/controllers/index.php') ?: [] as $file) {
            $name = strtoupper(basename(dirname(dirname($file))));
            if (!in_array($name, self::FORBIDDEN_WIDGETS, true)) {
                $out[] = $name;
            }
        }

        return $out;
    }

    /**
     * เปิดและตรวจแพ็กเกจ
     *
     * @param string      $file         ไฟล์ .gcmstheme
     * @param string      $gcmsVersion  เวอร์ชันของเว็บนี้
     * @param string|null $baseThemeDir โฟลเดอร์ธีมต้นแบบบนเว็บนี้ (ใช้เทียบ <script>) — null = ไม่มี
     *
     * @return static
     */
    public static function open($file, $gcmsVersion, $baseThemeDir = null)
    {
        $pkg = new static();
        $pkg->read($file);
        if (empty($pkg->errors)) {
            $pkg->verify($gcmsVersion, $baseThemeDir);
        }

        return $pkg;
    }

    /**
     * @return bool
     */
    public function ok()
    {
        return empty($this->errors);
    }

    /**
     * อ่านทุกไฟล์ใน zip เข้าหน่วยความจำ พร้อมตรวจชื่อ ขนาด และ symlink
     *
     * @param string $file
     */
    private function read($file)
    {
        if (!class_exists('ZipArchive')) {
            $this->fail('PHP zip extension is not available');
            return;
        }
        if (!is_file($file) || filesize($file) > self::MAX_PACKAGE_BYTES) {
            $this->fail('The package file is missing or larger than {max}', ['max' => self::size(self::MAX_PACKAGE_BYTES)]);
            return;
        }
        $zip = new \ZipArchive();
        if ($zip->open($file) !== true) {
            $this->fail('The file is not a zip package');
            return;
        }
        $total = 0;
        $seen = [];
        for ($i = 0; $i < $zip->numFiles; ++$i) {
            $stat = $zip->statIndex($i, \ZipArchive::FL_UNCHANGED);
            if ($stat === false) {
                $this->fail('A file in the package cannot be read');
                break;
            }
            $name = (string) $stat['name'];
            if (substr($name, -1) === '/') {
                continue; // โฟลเดอร์
            }
            $opsys = 0;
            $attr = 0;
            if ($zip->getExternalAttributesIndex($i, $opsys, $attr) && $opsys === \ZipArchive::OPSYS_UNIX && (($attr >> 16) & 0170000) === 0120000) {
                $this->fail('{file}: symbolic links are not allowed', ['file' => $name]);
            }
            if (!self::safeName($name)) {
                $this->fail('{file}: unsafe path', ['file' => $name]);
                continue;
            }
            $lower = strtolower($name);
            if (isset($seen[$lower])) {
                $this->fail('{file}: duplicate name', ['file' => $name]);
            }
            $seen[$lower] = true;
            if (count($seen) > self::MAX_FILES + 2) {
                $this->fail('Too many files (more than {max})', ['max' => self::MAX_FILES]);
                break;
            }
            $size = (int) $stat['size'];
            if ($size > self::MAX_FILE_BYTES) {
                $this->fail('{file}: {size} is larger than {max}', ['file' => $name, 'size' => self::size($size), 'max' => self::size(self::MAX_FILE_BYTES)]);
                continue;
            }
            if ($stat['comp_size'] > 0 && $size / $stat['comp_size'] > self::MAX_RATIO) {
                $this->fail('{file}: compression ratio too high', ['file' => $name]);
                continue;
            }
            $total += $size;
            if ($total > self::MAX_PACKAGE_BYTES) {
                $this->fail('The package is larger than {max} when unpacked', ['max' => self::size(self::MAX_PACKAGE_BYTES)]);
                break;
            }
            $data = $zip->getFromIndex($i);
            if ($data === false || strlen($data) !== $size) {
                $this->fail('{file}: cannot read', ['file' => $name]);
                continue;
            }
            $this->files[$name] = $data;
        }
        $zip->close();
    }

    /**
     * ชื่อไฟล์ใน zip: relative, ไม่มี .. / \ / ช่องว่างแปลก
     *
     * @param string $name
     *
     * @return bool
     */
    public static function safeName($name)
    {
        if ($name === '' || $name[0] === '/' || strpos($name, '\\') !== false || preg_match('/[\x00-\x1f]/', $name)) {
            return false;
        }
        foreach (explode('/', $name) as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                return false;
            }
        }

        return true;
    }

    /**
     * ตรวจ manifest และเนื้อไฟล์ทั้งหมด
     *
     * @param string      $gcmsVersion
     * @param string|null $baseThemeDir
     */
    private function verify($gcmsVersion, $baseThemeDir)
    {
        // 1. โฟลเดอร์และนามสกุล
        foreach (array_keys($this->files) as $name) {
            if (in_array($name, ['manifest.json', 'signature.json', 'content.json'], true)) {
                continue;
            }
            $ok = strpos($name, 'theme/') === 0 ? preg_match(self::THEME_EXT, $name) : (strpos($name, 'media/') === 0 ? preg_match(self::MEDIA_EXT, $name) : false);
            if (!$ok) {
                $this->fail('{file}: file type or folder not allowed', ['file' => $name]);
            }
        }
        // 2. manifest
        if (!isset($this->files['manifest.json'])) {
            $this->fail('manifest.json is missing');
            return;
        }
        $manifest = json_decode($this->files['manifest.json'], true);
        if (!is_array($manifest) || ($manifest['kind'] ?? '') !== 'gcms-theme-package' || (int) ($manifest['schema_version'] ?? 0) !== 1) {
            $this->fail('manifest.json is not a GCMS theme package (schema_version 1)');
            return;
        }
        $this->manifest = $manifest;
        $platform = self::platform();
        if (($manifest['target']['platform'] ?? '') !== $platform) {
            $this->fail('The package is for {target}, this site is {platform}', ['target' => (string) ($manifest['target']['platform'] ?? '?'), 'platform' => $platform]);
        }
        $min = (string) ($manifest['target']['gcms_min'] ?? '');
        if (!preg_match('/^\d+\.\d+\.\d+$/', $min) || version_compare($min, $gcmsVersion, '>')) {
            $this->fail('Needs GCMS {min}, this site runs {version}', ['min' => $min, 'version' => $gcmsVersion]);
        }
        $listed = is_array($manifest['files'] ?? null) ? $manifest['files'] : [];
        foreach (array_keys($this->files) as $name) {
            if (!in_array($name, ['manifest.json', 'signature.json'], true) && !isset($listed[$name])) {
                $this->fail('{file}: not listed in manifest', ['file' => $name]);
            }
        }
        foreach ($listed as $name => $info) {
            if (!isset($this->files[$name])) {
                $this->fail('{file}: listed in manifest but missing', ['file' => $name]);
            } elseif (strlen($this->files[$name]) !== (int) ($info['bytes'] ?? -1) || !hash_equals((string) ($info['sha256'] ?? ''), hash('sha256', $this->files[$name]))) {
                $this->fail('{file}: sha256/size does not match manifest', ['file' => $name]);
            }
        }
        // 4. slug
        if (!preg_match('/^[a-z0-9-]{3,40}$/', (string) ($manifest['theme']['slug'] ?? ''))) {
            $this->fail('Invalid theme name (slug)');
        }
        // 5-7. ไฟล์ของธีม
        foreach (['theme/home.html', 'theme/index.html', 'theme/theme.json', 'theme/css/styles.css'] as $need) {
            if (!isset($this->files[$need])) {
                $this->fail('{file} is missing', ['file' => $need]);
            }
        }
        $widgets = self::widgets();
        $defaultDir = defined('ROOT_PATH') && is_dir(ROOT_PATH.'themes/default/') ? ROOT_PATH.'themes/default/' : null;
        foreach ($this->files as $name => $data) {
            if (strpos($name, 'theme/') === 0) {
                $rel = substr($name, 6);
                if (preg_match('/\.html$/i', $name)) {
                    // เทียบกับไฟล์เดียวกันของธีมต้นแบบบนเว็บนี้ — ไม่มี (GCMS 15 มีแค่ default กับ designer) ใช้ของ default
                    // template ของโมดูล (board/ document/ …) เหมือนกันทุกธีม
                    $baseFile = $baseThemeDir && is_file($baseThemeDir.$rel) ? $baseThemeDir.$rel : ($defaultDir && is_file($defaultDir.$rel) ? $defaultDir.$rel : null);
                    $base = $baseFile ? (string) file_get_contents($baseFile) : null;
                    $this->checkHtml($name, $data, $base, $widgets, $platform);
                } elseif (preg_match('/\.css$/i', $name)) {
                    $this->checkCss($name, $data);
                } elseif (preg_match('/\.svg$/i', $name)) {
                    $this->checkSvg($name, $data);
                } elseif (preg_match('/\.json$/i', $name) && !is_array(json_decode($data, true))) {
                    $this->fail('{file}: invalid JSON', ['file' => $name]);
                }
            } elseif (strpos($name, 'media/') === 0 && preg_match('/\.svg$/i', $name)) {
                $this->checkSvg($name, $data);
            }
        }
        // 8. เนื้อหา
        if (isset($this->files['content.json'])) {
            $content = json_decode($this->files['content.json'], true);
            if (!is_array($content) || (int) ($content['schema_version'] ?? 0) !== 1 || !is_array($content['modules'] ?? null)) {
                $this->fail('content.json is not valid (schema_version 1 with modules)');
            } else {
                $this->content = $content;
                array_walk_recursive($content, function ($value) {
                    if (is_string($value) && strpos($value, 'media:') === 0 && !isset($this->files['media/'.substr($value, 6)])) {
                        $this->fail('content.json: {file} is not in the package', ['file' => $value]);
                    }
                });
            }
        } elseif (!empty($manifest['content']['included'])) {
            $this->fail('manifest says content is included but content.json is missing');
        }
    }

    /**
     * <script>, on*, javascript:/data: และ macro ที่ไม่รู้จัก — เทียบกับไฟล์เดียวกันของธีมต้นแบบบนเว็บนี้
     */
    private function checkHtml($name, $html, $baseHtml, array $widgets, $platform)
    {
        $norm = function ($s) {
            return trim(preg_replace('/\s+/', ' ', $s));
        };
        preg_match_all('#<script\b[^>]*>.*?</script>#is', $html, $m);
        if (!empty($m[0])) {
            $allowed = [];
            if ($baseHtml !== null && preg_match_all('#<script\b[^>]*>.*?</script>#is', $baseHtml, $b)) {
                $allowed = array_map($norm, $b[0]);
            }
            if ($platform === 'gcms.in.th') {
                $allowed[] = '<script src="{WEBURL}js/designer.js"></script>';
            }
            foreach ($m[0] as $script) {
                if (!in_array($norm($script), $allowed, true) && !self::standardScript($norm($script))) {
                    $this->fail('{file}: <script> not in the base theme: {code}', ['file' => $name, 'code' => mb_substr($norm($script), 0, 80)]);
                }
            }
        }
        $forbidden = '/<(iframe|object|embed|applet|base|meta\s+http-equiv)\b/i';
        if (preg_match($forbidden, $html) && !($baseHtml !== null && preg_match($forbidden, $baseHtml))) {
            $this->fail('{file}: forbidden element', ['file' => $name]);
        }
        preg_match_all('/<[a-z][^>]*\s(on[a-z]+)\s*=/i', $html, $h);
        $baseHandlers = [];
        if ($baseHtml !== null && preg_match_all('/<[a-z][^>]*\s(on[a-z]+)\s*=/i', $baseHtml, $bh)) {
            $baseHandlers = array_map('strtolower', $bh[1]);
        }
        foreach (array_unique(array_map('strtolower', $h[1])) as $handler) {
            if (!in_array($handler, $baseHandlers, true)) {
                $this->fail('{file}: event handler {handler}= is not allowed', ['file' => $name, 'handler' => $handler]);
            }
        }
        if (preg_match('/(href|src|action)\s*=\s*["\']?\s*(javascript|data|vbscript):/i', $html)) {
            $this->fail('{file}: javascript:/data: url', ['file' => $name]);
        }
        if ($name === 'theme/home.html') {
            preg_match_all('/\{[A-Z][A-Z0-9_]*(?:[_\s][^{}<>]*)?\}/', $html, $macros);
            foreach ($macros[0] as $macro) {
                if (self::allowedHomeMacro($macro, $widgets)) {
                    continue;
                }
                // a widget this website does not have yet (a theme made for a newer GCMS 15, e.g. PROMPTPAY)
                if (preg_match('/^\{WIDGET_([A-Z]+)(?:[_\s]+[^}]*)?\}$/', $macro, $w) && !in_array($w[1], self::FORBIDDEN_WIDGETS, true)) {
                    $this->fail('home.html: the widget {widget} is not on this website — update GCMS to the latest version, then import the theme again', ['widget' => $w[1]]);
                } else {
                    $this->fail('home.html: macro {macro} is not allowed', ['macro' => mb_substr($macro, 0, 60)]);
                }
            }
            if (substr_count($html, '{DETAIL}') !== 1) {
                $this->fail('home.html: {DETAIL} must appear exactly once');
            }
        }
    }

    /**
     * สคริปต์มาตรฐานของธีม GCMS ที่ใช้ได้เสมอ (ไม่ต้องมีธีมฐานบนเว็บนี้ — GCMS 15 มีแค่ default กับ designer)
     *   ไฟล์ .js ของเว็บนี้เอง (src="{WEBURL}<path>.js" ไม่มีโค้ดข้างใน) · const WEB_URL = "{WEBURL}" · leaflet ของหน้าแผนที่
     *
     * @param string $script <script>…</script> ที่ตัดช่องว่างแล้ว
     *
     * @return bool
     */
    public static function standardScript($script)
    {
        return preg_match('#^<script src="\{WEBURL\}[A-Za-z0-9_./-]+\.js"></script>$#', $script) === 1 && strpos($script, '..') === false
            || preg_match('#^<script> ?const WEB_URL = "\{WEBURL\}"; ?</script>$#', $script) === 1
            || $script === '<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>';
    }

    /**
     * @param string   $macro
     * @param string[] $widgets
     *
     * @return bool
     */
    public static function allowedHomeMacro($macro, array $widgets)
    {
        if (preg_match('/^\{LNG_[^{}<>]+\}$/', $macro)) {
            return true;
        }
        if (preg_match('/^\{([A-Z][A-Z0-9_]*)\}$/', $macro, $m) && in_array($m[1], self::HOME_MACROS, true)) {
            return true;
        }

        return preg_match('/^\{WIDGET_([A-Z]+)(?:[_\s]+[^}]*)?\}$/', $macro, $w) === 1 && in_array($w[1], $widgets, true);
    }

    private function checkCss($name, $css)
    {
        $clean = preg_replace('#/\*.*?\*/#s', '', $css);
        preg_match_all('/@import\s+(?:url\()?\s*["\']?([^"\')\s;]+)/i', $clean, $imports);
        foreach ($imports[1] as $url) {
            if (!preg_match('#^https://fonts\.googleapis\.com/#', $url)) {
                $this->fail('{file}: @import {url} is not allowed', ['file' => $name, 'url' => $url]);
            }
        }
        preg_match_all('/url\(\s*["\']?([^"\')]+)["\']?\s*\)/i', $clean, $urls);
        foreach ($urls[1] as $url) {
            $url = trim($url);
            if (preg_match('#^(https?:|//|javascript:|data:(?!image/svg\+xml;|image/(png|gif|webp);base64))#i', $url) && !preg_match('#^https://fonts\.(googleapis|gstatic)\.com/#', $url)) {
                $this->fail('{file}: url({url}) is not allowed', ['file' => $name, 'url' => mb_substr($url, 0, 60)]);
            }
        }
        if (preg_match('/expression\s*\(|behavior\s*:|-moz-binding/i', $clean)) {
            $this->fail('{file}: script in CSS', ['file' => $name]);
        }
    }

    private function checkSvg($name, $svg)
    {
        if (preg_match('/<script\b|<foreignObject\b|\son[a-z]+\s*=|javascript:|<!ENTITY|xlink:href\s*=\s*["\']\s*(?!#)|\shref\s*=\s*["\']\s*(?!#)/i', $svg)) {
            $this->fail('{file}: unsafe SVG content', ['file' => $name]);
        }
    }
}
