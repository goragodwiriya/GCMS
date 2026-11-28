<?php
/**
 * @filesource Gcms/ThemeImport/Installer.php
 *
 * ติดตั้งแพ็กเกจที่ผ่าน Package::open() แล้ว (spec 06 §4–§5 ของ Theme Builder)
 *
 * dry-run, ติดตั้งธีม, นำเข้าเนื้อหา (Content), เปิดใช้, ยกเลิกการติดตั้ง — ทุกครั้งบันทึก batch log
 *
 * ที่ติดตั้งธีม
 *   gcms15     : themes/<slug>/
 *   gcms.in.th : DATA_FOLDER.themes/<slug>/ (personal theme ของเว็บนี้ — ห้ามแตะ themes/ ของระบบ)
 *                Designer ตรวจ hash ของ home.html เอง: workspace เก่าของธีมที่ถูกติดตั้งทับจะถูกตั้งเป็น stale
 *
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */

namespace Gcms\ThemeImport;

class Installer
{
    /** ชื่อธีมที่ห้ามใช้ */
    const RESERVED = ['default', 'empty', 'admin', 'install'];

    /**
     * โฟลเดอร์ส่วนตัวของ importer ใน DATA_FOLDER (ไม่ให้เว็บเสิร์ฟ)
     *
     * @param string $name cache | backups | log
     *
     * @return string ลงท้ายด้วย /
     */
    public static function workDir($name)
    {
        $dir = ROOT_PATH.DATA_FOLDER.'themeimport/'.$name.'/';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $root = ROOT_PATH.DATA_FOLDER.'themeimport/';
        if (!is_file($root.'.htaccess')) {
            @file_put_contents($root.'.htaccess', "Require all denied\nDeny from all\n");
            @file_put_contents($root.'index.php', '<?php http_response_code(404);');
        }

        return $dir;
    }

    /**
     * โฟลเดอร์ธีม <slug> ของเว็บนี้
     *
     * @param string $slug
     *
     * @return string
     */
    public static function themeDir($slug)
    {
        // gcms.in.th: personal theme ของเว็บนี้ (Gcms\Theme::personalDir มีเฉพาะ gcms.in.th)
        if (Package::platform() === 'gcms.in.th' && method_exists('\Gcms\Theme', 'personalDir')) {
            return call_user_func(['\Gcms\Theme', 'personalDir']).$slug.'/';
        }

        return ROOT_PATH.'themes/'.$slug.'/';
    }

    /**
     * โฟลเดอร์ธีมต้นแบบที่ติดตั้งอยู่บนเว็บนี้ (ใช้เทียบ <script>) — null ถ้าไม่มี
     *
     * @param string $slug
     *
     * @return string|null
     */
    public static function baseThemeDir($slug)
    {
        if (!preg_match('/^[a-z0-9-]{2,40}$/', (string) $slug)) {
            return null;
        }
        $dir = ROOT_PATH.'themes/'.$slug.'/';

        return is_file($dir.'index.html') ? $dir : null;
    }

    /**
     * ธีมที่ใช้อยู่
     *
     * @return string
     */
    public static function currentSkin()
    {
        $cfg = self::loadConfig();

        return (string) ($cfg->skin ?? 'default');
    }

    /**
     * ตรวจว่าติดตั้งชื่อ $slug ได้ไหม
     *
     * @return array [ok, state (new|update|conflict), message ('' หรือ ['key' => ข้อความต้นฉบับ, 'params' => ค่า])]
     */
    public static function slugState($slug, $designId)
    {
        if (in_array($slug, self::RESERVED, true) || (method_exists('\Gcms\Theme', 'isPreview') && \Gcms\Theme::isPreview($slug))) {
            return [false, 'conflict', ['key' => 'Reserved theme name: {slug}', 'params' => ['slug' => $slug]]];
        }
        if (Package::platform() === 'gcms.in.th' && is_dir(ROOT_PATH.'themes/'.$slug.'/')) {
            return [false, 'conflict', ['key' => 'Theme name is used by a shared theme: {slug}', 'params' => ['slug' => $slug]]];
        }
        $dir = self::themeDir($slug);
        if (!is_dir($dir)) {
            return [true, 'new', ''];
        }
        $json = is_file($dir.'theme.json') ? json_decode((string) file_get_contents($dir.'theme.json'), true) : null;
        if (is_array($json) && ($json['builder']['design_id'] ?? null) === $designId) {
            return [true, 'update', ''];
        }

        return [false, 'conflict', ['key' => 'Theme {slug} exists and was not made from this design', 'params' => ['slug' => $slug]]];
    }

    /**
     * path สำหรับข้อความถึงผู้ใช้ — ตัด ROOT_PATH ออก
     *
     * @param string $path
     *
     * @return string
     */
    private static function relative($path)
    {
        return strpos($path, ROOT_PATH) === 0 ? substr($path, strlen(ROOT_PATH)) : $path;
    }

    /**
     * รายงาน dry-run (spec 06 §4.1)
     *
     * @param Package $pkg
     *
     * @return array
     */
    public static function plan(Package $pkg)
    {
        $m = $pkg->manifest;
        $slug = (string) $m['theme']['slug'];
        list($ok, $state, $message) = self::slugState($slug, (string) ($m['design']['id'] ?? ''));
        $installed = [];
        foreach (\Kotchasan\Model::createQuery()->select('module', 'owner')->from('modules')->fetchAll() as $row) {
            $installed[$row->module] = $row->owner;
        }
        // ชื่อหน้าของโมดูลที่มีอยู่ (ภาษาปัจจุบันก่อน แล้วค่อยภาษาอื่น)
        $topics = [];
        $language = \Kotchasan\Language::name();
        $rows = \Kotchasan\Model::createQuery()
            ->select('M.module', 'D.topic', 'D.language')
            ->from('modules M')
            ->join('index I', ['I.module_id', 'M.id'])
            ->join('index_detail D', [['D.id', 'I.id'], ['D.module_id', 'I.module_id']])
            ->where(['I.index', 1])
            ->fetchAll();
        foreach ($rows as $row) {
            if ($row->topic !== '' && (!isset($topics[$row->module]) || $row->language === $language)) {
                $topics[$row->module] = $row->topic;
            }
        }
        $owners = array_map('basename', glob(ROOT_PATH.'modules/*', GLOB_ONLYDIR) ?: []);
        $modules = [];
        foreach ($m['requires']['modules'] ?? [] as $req) {
            $name = (string) ($req['module'] ?? '');
            $owner = (string) ($req['owner'] ?? '');
            if (isset($installed[$name]) && $installed[$name] === $owner) {
                $status = 'exists';
            } elseif (isset($installed[$name])) {
                $status = 'rename';
            } elseif (in_array($owner, $owners, true)) {
                $status = 'create';
            } else {
                $status = 'missing_owner';
            }
            $modules[] = ['module' => $name, 'owner' => $owner, 'status' => $status, 'topic' => (string) ($topics[$name] ?? '')];
        }
        $content = null;
        if (is_array($pkg->content)) {
            $items = 0;
            foreach ($pkg->content['modules'] as $mod) {
                $items += is_array($mod['items'] ?? null) ? count($mod['items']) : 0;
            }
            $menus = 0;
            foreach ($pkg->content['menus'] ?? [] as $list) {
                $menus += is_array($list) ? count($list) : 0;
            }
            $content = [
                'modules' => count($pkg->content['modules']),
                'items' => $items,
                'menus' => $menus,
                'textlinks' => count($pkg->content['textlinks'] ?? []),
                'media' => count(array_filter(array_keys($pkg->files), function ($n) {
                    return strpos($n, 'media/') === 0;
                })),
                'importable' => true,
                'owners' => array_values(array_unique(array_map(function ($mod) {
                    return (string) ($mod['owner'] ?? '');
                }, $pkg->content['modules']))),
                'unsupported' => array_values(array_filter(array_keys($pkg->content['modules']), function ($name) use ($pkg) {
                    return !in_array($pkg->content['modules'][$name]['owner'] ?? '', Content::OWNERS, true);
                }))
            ];
        }

        $themeFiles = array_filter($pkg->files, function ($n) {
            return strpos($n, 'theme/') === 0;
        }, ARRAY_FILTER_USE_KEY);

        return [
            'platform' => Package::platform(),
            'theme' => [
                'slug' => $slug,
                'name' => (string) ($m['theme']['name'] ?? $slug),
                'version' => (string) ($m['theme']['version'] ?? ''),
                'base' => (string) ($m['theme']['base'] ?? ''),
                'state' => $state,
                'can_install' => $ok,
                'message' => is_array($message) ? ['key' => $message['key'], 'params' => (object) $message['params']] : $message,
                'files' => count($themeFiles),
                'bytes' => array_sum(array_map('strlen', $themeFiles))
            ],
            'created_at' => (string) ($m['created_at'] ?? ''),
            'design' => $m['design'] ?? null,
            'gcms_min' => $m['target']['gcms_min'] ?? '',
            'current_skin' => self::currentSkin(),
            'modules' => $modules,
            'widgets' => $m['requires']['widgets'] ?? [],
            'textlinks' => $m['requires']['textlinks'] ?? [],
            'content' => $content,
            'warnings' => $pkg->notices
        ];
    }

    /**
     * ติดตั้งธีม (และเปิดใช้ถ้าขอ) — คืน batch log
     *
     * @param Package $pkg         ต้องผ่าน ok() แล้ว
     * @param bool    $activate
     * @param int     $userId
     * @param string  $contentMode none | add | replace (Content::import)
     *
     * @return array batch log
     */
    public static function installTheme(Package $pkg, $activate, $userId, $contentMode = 'none')
    {
        if (!in_array($contentMode, ['none', 'add', 'replace'], true)) {
            throw new Problem('Unknown content mode');
        }
        if ($contentMode !== 'none' && !is_array($pkg->content)) {
            $contentMode = 'none';
        }
        if (!$pkg->ok()) {
            throw new Problem('The package did not pass verification');
        }
        $m = $pkg->manifest;
        $slug = (string) $m['theme']['slug'];
        list($ok, $state, $message) = self::slugState($slug, (string) ($m['design']['id'] ?? ''));
        if (!$ok) {
            throw new Problem($message['key'], $message['params']);
        }
        $batch = date('Ymd-His').'-'.bin2hex(random_bytes(4));
        $dest = self::themeDir($slug);
        $parent = dirname($dest).'/';
        if (!is_dir($parent) && !@mkdir($parent, 0755, true)) {
            throw new Problem('Cannot create {path}', ['path' => self::relative($parent)]);
        }
        // 1. แตกธีมลงโฟลเดอร์ชั่วคราวข้างที่ติดตั้ง (rename ภายใน filesystem เดียวกัน)
        $tmp = $parent.'.import-'.$batch.'/';
        $backup = null;
        try {
            foreach ($pkg->files as $name => $data) {
                if (strpos($name, 'theme/') !== 0) {
                    continue;
                }
                $file = $tmp.substr($name, 6);
                if (!is_dir(dirname($file)) && !@mkdir(dirname($file), 0755, true)) {
                    throw new Problem('Cannot create {path}', ['path' => self::relative(dirname($file))]);
                }
                if (@file_put_contents($file, $data) !== strlen($data)) {
                    throw new Problem('Cannot write {path}', ['path' => self::relative($file)]);
                }
            }
            // 2. ธีมเดิม (ติดตั้งทับ) ย้ายไปเก็บใน backups
            if ($state === 'update') {
                $backup = self::workDir('backups').$batch.'/theme/';
                @mkdir(dirname($backup), 0755, true);
                if (!@rename($dest, $backup) && !self::copyDir($dest, $backup)) {
                    throw new Problem('Cannot back up the installed theme');
                }
                if (is_dir($dest)) {
                    self::removeDir($dest);
                }
            }
            // 3. ย้ายเข้าที่
            if (!@rename($tmp, $dest)) {
                if ($backup !== null) {
                    @rename($backup, $dest);
                }
                throw new Problem('Cannot move the theme into {path}', ['path' => self::relative($dest)]);
            }
        } finally {
            if (is_dir($tmp)) {
                self::removeDir($tmp);
            }
        }
        $log = [
            'batch' => $batch,
            'package_id' => (string) ($m['package_id'] ?? ''),
            'design' => $m['design'] ?? null,
            'slug' => $slug,
            'theme_dir' => substr($dest, strlen(ROOT_PATH)),
            'state' => $state,
            'backup' => $backup !== null ? substr($backup, strlen(ROOT_PATH)) : null,
            'previous_skin' => self::currentSkin(),
            'activated' => false,
            'user_id' => (int) $userId,
            'created_at' => date('c'),
            'content' => null,
            'undone_at' => null
        ];
        if ($contentMode !== 'none') {
            try {
                $cfg = self::loadConfig();
                $result = Content::import($pkg, $contentMode, (string) ($cfg->web_title ?? ''));
                $log['content'] = $result['undo'];
                $log['content_report'] = $result['report'];
                if (!empty($result['report']['renamed'])) {
                    self::renameModules($dest, $result['report']['renamed']);
                }
            } catch (\Throwable $e) {
                // เนื้อหาถูก rollback แล้ว — ถอนธีมที่เพิ่งติดตั้งด้วย ไม่ทิ้งงานครึ่งทาง
                self::saveLog($log);
                self::undo($batch);
                @unlink(self::workDir('log').$batch.'.json');
                throw new Problem('Content import failed, nothing was installed: {reason}', ['reason' => Problem::describe($e)], $e);
            }
        }
        if ($activate) {
            $log['activated'] = self::setSkin($slug);
        }
        self::saveLog($log);

        return $log;
    }

    /**
     * โมดูลของแพ็กเกจที่ต้องเปลี่ยนชื่อ (ชื่อชนกับโมดูลชนิดอื่นของเว็บ) — แก้การอ้างถึงใน home.html (spec 06 §4.3)
     * แก้เฉพาะ widget ที่ชนิดตรงกับโมดูลของแพ็กเกจ ({WIDGET_GALLERY module=gallery} ของเว็บเดิมไม่ถูกแตะ)
     * และลิงก์ index.php?module= ที่อยู่ใน <section> เดียวกับ widget นั้น
     *
     * @param string $dir
     * @param array  $renamed ชื่อเดิม => ['to' => ชื่อใหม่, 'owner' => ชนิด]
     */
    private static function renameModules($dir, array $renamed)
    {
        $widgetOwner = [];
        foreach (\Index\Aithemelayout\Model::MODULE_WIDGETS as $owner => $info) {
            $widgetOwner[$info['widget']] = $owner;
        }
        $widgetOwner += ['SEARCH' => 'document', 'TAGS' => 'document'];
        $file = $dir.'home.html';
        $html = (string) @file_get_contents($file);
        foreach ($renamed as $old => $info) {
            $q = preg_quote($old, '/');
            $to = $info['to'];
            $owner = $info['owner'];
            $parts = preg_split('/(?=<section\b)/i', $html);
            foreach ($parts as $i => $part) {
                $hit = false;
                $part = preg_replace_callback('/\{WIDGET_([A-Z]+)([_\s][^}]*)\}/', function ($m) use ($q, $to, $owner, $widgetOwner, &$hit) {
                    if (($widgetOwner[$m[1]] ?? '') !== $owner) {
                        return $m[0];
                    }
                    $params = preg_replace('/(^|[;\s])(module=)'.$q.'(?=[;\s]|$)/', '${1}${2}'.$to, $m[2], -1, $n);
                    $hit = $hit || $n > 0;
                    return '{WIDGET_'.$m[1].$params.'}';
                }, $part);
                if ($hit) {
                    $part = preg_replace(['/(data-widget-params="(?:[^"]*;)?module=)'.$q.'(?=[;"])/', '/(index\.php\?module=)'.$q.'(?=["&])/'], '${1}'.$to, $part);
                }
                $parts[$i] = $part;
            }
            $html = implode('', $parts);
        }
        file_put_contents($file, $html);
    }

    /**
     * ยกเลิกการติดตั้ง batch นี้: ลบธีมที่ติดตั้ง คืนธีมเดิม (ถ้าติดตั้งทับ) และคืน skin เดิม
     *
     * @param string $batch
     *
     * @return array batch log ที่อัปเดตแล้ว
     */
    public static function undo($batch)
    {
        $log = self::loadLog($batch);
        if ($log === null) {
            throw new Problem('This import was not found');
        }
        if (!empty($log['undone_at'])) {
            throw new Problem('This import has already been undone');
        }
        // batch ที่ใหม่กว่าของธีมเดียวกันต้องยกเลิกก่อน
        foreach (self::logs() as $other) {
            if ($other['slug'] === $log['slug'] && empty($other['undone_at']) && strcmp($other['batch'], $log['batch']) > 0) {
                throw new Problem('Undo the newer install of this theme first ({date})', ['date' => isset($other['created_at']) ? date('Y-m-d H:i', strtotime($other['created_at'])) : $other['batch']]);
            }
        }
        $dest = self::themeDir($log['slug']);
        $json = is_file($dest.'theme.json') ? json_decode((string) file_get_contents($dest.'theme.json'), true) : null;
        if (is_dir($dest) && (($json['builder']['design_id'] ?? null) !== ($log['design']['id'] ?? null))) {
            throw new Problem('The theme folder was replaced by something else — not removed');
        }
        // เนื้อหาก่อน (แถว ไฟล์ และค่าที่ถูกแทนที่)
        if (!empty($log['content'])) {
            Content::undo($log['content']);
        }
        // คืน skin ก่อนลบ (ธีมที่ใช้อยู่ห้ามหายจากใต้เว็บ) — ยกเว้นติดตั้งทับธีมที่ใช้อยู่แล้ว:
        // ธีมเดิมชื่อเดียวกันจะถูกคืนจาก backup จึงคง skin ไว้
        $restoresSameSlug = !empty($log['backup']) && $log['previous_skin'] === $log['slug'];
        if (self::currentSkin() === $log['slug'] && !$restoresSameSlug) {
            $previous = (string) $log['previous_skin'];
            self::setSkin($previous !== $log['slug'] && \Gcms\Theme::exists($previous) ? $previous : 'default');
        }
        if (is_dir($dest)) {
            self::removeDir($dest);
        }
        if (!empty($log['backup']) && is_dir(ROOT_PATH.$log['backup'])) {
            if (!@rename(ROOT_PATH.$log['backup'], $dest)) {
                self::copyDir(ROOT_PATH.$log['backup'], $dest);
            }
        }
        $log['undone_at'] = date('c');
        self::saveLog($log);

        return $log;
    }

    /**
     * batch log ทั้งหมด ใหม่ก่อน
     *
     * @return array[]
     */
    public static function logs()
    {
        $out = [];
        foreach (glob(self::workDir('log').'*.json') ?: [] as $file) {
            $log = json_decode((string) file_get_contents($file), true);
            if (is_array($log) && isset($log['batch'])) {
                $out[] = $log;
            }
        }
        usort($out, function ($a, $b) {
            return strcmp($b['batch'], $a['batch']);
        });

        return $out;
    }

    /**
     * @param string $batch
     *
     * @return array|null
     */
    public static function loadLog($batch)
    {
        if (!preg_match('/^\d{8}-\d{6}-[0-9a-f]{8}$/', (string) $batch)) {
            return null;
        }
        $file = self::workDir('log').$batch.'.json';
        $log = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($log) ? $log : null;
    }

    private static function saveLog(array $log)
    {
        file_put_contents(self::workDir('log').$log['batch'].'.json', json_encode($log, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    }

    /**
     * ตั้งธีมที่ใช้ (gcms15: settings/config.php · gcms.in.th: config ของเว็บนี้)
     *
     * @param string $slug
     *
     * @return bool
     */
    public static function setSkin($slug)
    {
        if (!\Gcms\Theme::exists($slug)) {
            return false;
        }
        $config = self::loadConfig();
        $config->skin = $slug;
        // gcms.in.th: config ของเว็บนี้ (saveSiteConfig มีเฉพาะ gcms.in.th)
        if (method_exists('\Gcms\Config', 'saveSiteConfig')) {
            return (bool) call_user_func(['\Gcms\Config', 'saveSiteConfig'], $config);
        }

        return (bool) \Gcms\Config::save($config, ROOT_PATH.'settings/config.php');
    }

    /**
     * @return object
     */
    private static function loadConfig()
    {
        if (method_exists('\Gcms\Config', 'loadSiteConfig')) {
            return call_user_func(['\Gcms\Config', 'loadSiteConfig']);
        }

        return \Gcms\Config::load(ROOT_PATH.'settings/config.php');
    }

    /**
     * @return bool
     */
    private static function copyDir($src, $dest)
    {
        if (!is_dir($dest) && !@mkdir($dest, 0755, true)) {
            return false;
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST) as $item) {
            $target = $dest.substr($item->getPathname(), strlen($src));
            if ($item->isDir()) {
                if (!is_dir($target) && !@mkdir($target, 0755, true)) {
                    return false;
                }
            } elseif (!@copy($item->getPathname(), $target)) {
                return false;
            }
        }

        return true;
    }

    public static function removeDir($dir)
    {
        if (!is_dir($dir) || is_link($dir)) {
            return;
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $item) {
            $item->isDir() && !$item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }
}
