<?php
/**
 * @filesource Gcms/ThemeImport/Content.php
 *
 * นำเข้า content.json ของแพ็กเกจลงฐานข้อมูล (spec 05 §4 / 06 §4.3–§5 ของ Theme Builder) และยกเลิกได้
 *
 * โหมด
 *   add     สร้างเฉพาะโมดูลที่ยังไม่มี (พร้อมหมวด รายการ และไฟล์) — ไม่แตะโมดูลเดิม เมนู และหน้าแรก
 *   replace เหมือน add + แทนที่เมนูทั้งหมด, กลุ่ม textlinks ที่แพ็กเกจมี, stats ชุด default และเนื้อหาหน้าแรก
 *
 * กติกา
 *   - id ใหม่ทั้งหมด: key ใน content.json (โมดูล, หมวด) map เป็น id ที่สร้าง ไม่ใช้ id จากแพ็กเกจ
 *   - เขียนเฉพาะคอลัมน์ที่ตารางมีจริง (โครงตารางของ gcms15 กับ gcms.in.th ต่างกันได้)
 *   - ชื่อไฟล์แบบเดียวกับหน้าผู้ดูแลของแต่ละโมดูล และไม่เขียนทับไฟล์ที่มีอยู่
 *   - ทุกแถว/ไฟล์ที่สร้าง และทุกค่าที่ถูกแทนที่ บันทึกใน batch log → undo() คืนได้ครบ
 *   - ฐานข้อมูลอยู่ใน transaction เดียว ล้มเหลวกลางทาง = rollback + ลบไฟล์ที่เขียนแล้ว
 *   - สินค้า (product) ยังไม่รองรับ — ข้ามและรายงาน
 *
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */

namespace Gcms\ThemeImport;

use Kotchasan\DB;

class Content
{
    /** owner ที่นำเข้าได้ในรุ่นนี้ */
    const OWNERS = ['index', 'document', 'board', 'personnel', 'gallery', 'download', 'edocument', 'event', 'video', 'portfolio'];

    /** @var DB */
    private $db;
    /** @var array ชื่อตาราง => คอลัมน์ */
    private $columns = [];
    /** @var array แถวที่สร้าง [[table, column, id], …] */
    private $created = [];
    /** @var string[] ไฟล์ที่เขียน (เทียบกับ ROOT_PATH) */
    private $files = [];
    /** @var array ค่าที่ถูกแทนที่ */
    private $backups = [];
    /** @var array รายงาน */
    private $report = ['modules' => [], 'skipped' => [], 'renamed' => [], 'items' => 0, 'files' => 0, 'menus' => 'unchanged', 'textlinks' => [], 'stats' => 'unchanged', 'home' => 'unchanged'];
    /** @var Package */
    private $pkg;
    /** @var array */
    private $content;
    /** @var string */
    private $siteName;

    /**
     * @param Package $pkg
     * @param string  $mode     add | replace
     * @param string  $siteName แทน {SITE_NAME}
     *
     * @return array ['report' => …, 'undo' => …] — undo เก็บใน batch log
     */
    public static function import(Package $pkg, $mode, $siteName)
    {
        if (!in_array($mode, ['add', 'replace'], true)) {
            throw new Problem('Unknown content mode');
        }
        if (!is_array($pkg->content)) {
            throw new Problem('The package has no content');
        }
        $self = new static();
        $self->pkg = $pkg;
        $self->siteName = (string) $siteName;
        $self->content = $self->tokens($pkg->content);
        $self->db = DB::create();
        $self->db->beginTransaction();
        try {
            $modules = $self->modules();
            if ($mode === 'replace') {
                $self->menus($modules);
                $self->home();
                $self->stats(true);
            } else {
                $self->stats(false);
            }
            $self->textlinks($mode === 'replace');
            $self->db->commit();
        } catch (\Throwable $e) {
            $self->db->rollback();
            foreach ($self->files as $file) {
                @unlink(ROOT_PATH.$file);
            }
            if (isset($self->backups['stats'])) {
                self::writeStats($self->backups['stats']);
            }
            throw $e;
        }
        $self->report['files'] = count($self->files);

        return [
            'report' => $self->report,
            'undo' => ['mode' => $mode, 'created' => $self->created, 'files' => $self->files, 'backups' => $self->backups, 'renamed' => $self->report['renamed']]
        ];
    }

    /**
     * ยกเลิกเนื้อหาที่นำเข้า (ข้อมูลจาก import()['undo'])
     *
     * @param array $undo
     */
    public static function undo(array $undo)
    {
        $db = DB::create();
        $db->beginTransaction();
        try {
            foreach (array_reverse($undo['created'] ?? []) as $row) {
                list($table, $column, $id) = $row;
                $db->delete($table, [$column, $id], 0);
            }
            foreach (['menus', 'textlink'] as $table) {
                foreach ($undo['backups'][$table] ?? [] as $row) {
                    $db->insert($table, $row);
                }
            }
            if (!empty($undo['backups']['home'])) {
                $row = $undo['backups']['home'];
                $db->update('index_detail', [['id', $row['id']], ['module_id', $row['module_id']]], ['detail' => $row['detail'], 'description' => $row['description']]);
            }
            foreach ($undo['backups']['tags'] ?? [] as $tag => $count) {
                $db->update('tags', [['tag', $tag]], ['count' => $count]);
            }
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollback();
            throw $e;
        }
        if (array_key_exists('stats', $undo['backups'] ?? [])) {
            self::writeStats($undo['backups']['stats']);
        }
        foreach ($undo['files'] ?? [] as $file) {
            if (strpos($file, DATA_FOLDER) === 0 && is_file(ROOT_PATH.$file)) {
                @unlink(ROOT_PATH.$file);
            }
        }
    }

    // ─── โมดูล ──────────────────────────────────────────────────────────────

    /**
     * @return array ชื่อโมดูลใน content.json => ['id' => module_id, 'index' => id ของหน้าโมดูล, 'name' => ชื่อจริง]
     */
    private function modules()
    {
        $installed = [];
        foreach ($this->db->select('modules', [], [], ['id', 'owner', 'module']) as $row) {
            $installed[$row->module] = ['id' => (int) $row->id, 'owner' => $row->owner];
        }
        $out = [];
        foreach ($this->content['modules'] as $name => $module) {
            $owner = (string) ($module['owner'] ?? '');
            if (isset($installed[$name]) && $installed[$name]['owner'] === $owner) {
                $out[$name] = ['id' => $installed[$name]['id'], 'index' => $this->modulePage($installed[$name]['id']), 'name' => $name];
                $this->report['skipped'][] = "{$name}: already on this site — kept as is";
                continue;
            }
            if (!in_array($owner, self::OWNERS, true)) {
                $this->report['skipped'][] = "{$name} ({$owner}): not imported in this version";
                continue;
            }
            if (!is_dir(ROOT_PATH.'modules/'.$owner)) {
                $this->report['skipped'][] = "{$name} ({$owner}): module type not installed";
                continue;
            }
            $real = $name;
            if (isset($installed[$name])) {
                for ($n = 2; isset($installed[$name.$n]); ++$n);
                $real = $name.$n;
                $this->report['renamed'][$name] = ['to' => $real, 'owner' => $owner];
            }
            $out[$name] = $this->createModule($real, $owner, $module);
            $installed[$real] = ['id' => $out[$name]['id'], 'owner' => $owner];
            $this->report['modules'][] = "{$real} ({$owner})";
        }

        return $out;
    }

    /**
     * id ของหน้าโมดูล (แถว index ที่ index = 1)
     */
    private function modulePage($moduleId)
    {
        $row = $this->db->first('index', [['module_id', $moduleId], ['index', 1]], ['id']);

        return $row ? (int) $row->id : 0;
    }

    private function createModule($name, $owner, array $module)
    {
        $config = json_decode(\Index\Page\Model::defaultConfig($owner), true);
        $config = is_array($config) ? $config : [];
        foreach (is_array($module['config'] ?? null) ? $module['config'] : [] as $key => $value) {
            if (is_string($key) && preg_match('/^[a-z_]{1,40}$/', $key)) {
                $config[$key] = $value;
            }
        }
        $moduleId = $this->insert('modules', ['owner' => $owner, 'module' => $name, 'config' => empty($config) ? '{}' : json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        $topic = (string) ($module['topic'] ?? $name);
        $detail = (string) ($module['detail'] ?? '');
        $indexId = $this->insert('index', $this->indexRow($moduleId, 1, 0, 30) + ['visited' => 0, 'show_news' => '']);
        $this->insert('index_detail', [
            'id' => $indexId,
            'module_id' => $moduleId,
            'language' => '',
            'topic' => mb_substr($topic, 0, 255),
            'description' => mb_substr((string) ($module['description'] ?? self::plain($detail ?: $topic)), 0, 255),
            'detail' => $detail,
            'keywords' => mb_substr((string) ($module['keywords'] ?? $topic), 0, 255)
        ], false);
        $categories = $this->categories($moduleId, $owner, $module['categories'] ?? []);
        $method = 'items'.ucfirst($owner);
        if ($owner !== 'index' && method_exists($this, $method)) {
            foreach (is_array($module['items'] ?? null) ? $module['items'] : [] as $n => $item) {
                if (is_array($item)) {
                    $this->$method($moduleId, $item, (int) $n, $categories);
                    ++$this->report['items'];
                }
            }
        }

        return ['id' => $moduleId, 'index' => $indexId, 'name' => $name];
    }

    /**
     * @return array key ในแพ็กเกจ => category_id (ค่าเดียวกัน — category_id ไม่ซ้ำภายในโมดูลอยู่แล้ว)
     */
    private function categories($moduleId, $owner, $categories)
    {
        $out = [];
        foreach (is_array($categories) ? $categories : [] as $key => $cat) {
            $cid = (int) $key;
            if ($cid < 1 || !is_array($cat)) {
                continue;
            }
            $rowId = $this->insert('category', [
                'module_id' => $moduleId,
                'category_id' => $cid,
                'config' => '{}',
                'topic' => self::lang($cat['topic'] ?? ''),
                'detail' => self::lang($cat['detail'] ?? ''),
                'icon' => '{}',
                'published' => '1',
                'type' => $owner === 'personnel' ? 'department' : 'category',
                'language' => ''
            ]);
            if (!empty($cat['icon'])) {
                $folder = $owner === 'board' ? 'board' : 'document';
                $file = $this->media($cat['icon'], "{$folder}/cat_th_{$rowId}");
                if ($file !== null) {
                    $this->db->update('category', [['id', $rowId]], ['icon' => json_encode(['th' => DATA_FOLDER.$file], JSON_UNESCAPED_SLASHES)]);
                }
            }
            $out[(string) $key] = $cid;
        }

        return $out;
    }

    // ─── รายการของแต่ละ owner ─────────────────────────────────────────────

    private function itemsDocument($moduleId, array $a, $n, array $cats)
    {
        $days = max(1, (int) ($a['days_ago'] ?? 1));
        $topic = (string) ($a['topic'] ?? '');
        $detail = (string) ($a['detail'] ?? '');
        $indexId = $this->insert('index', $this->indexRow($moduleId, 0, $this->cat($a, $cats), $days, ($n * 5) % 9) + [
            'visited' => (int) ($a['visited'] ?? 0),
            'show_news' => '1',
            'alias' => $this->alias($topic)
        ]);
        if (!empty($a['picture'])) {
            $file = $this->media($a['picture'], "document/picture-{$moduleId}-{$indexId}");
            if ($file !== null) {
                $this->db->update('index', [['id', $indexId]], ['picture' => basename($file)]);
            }
        }
        $tags = array_values(array_filter(array_map('strval', is_array($a['tags'] ?? null) ? $a['tags'] : [])));
        $this->insert('index_detail', [
            'id' => $indexId,
            'module_id' => $moduleId,
            'language' => '',
            'topic' => mb_substr($topic, 0, 255),
            'description' => mb_substr((string) ($a['description'] ?? self::plain($detail)), 0, 255),
            'detail' => $detail,
            'keywords' => mb_substr(implode(',', $tags ?: [$topic]), 0, 149)
        ], false);
        foreach ($tags as $tag) {
            $tag = mb_substr($tag, 0, 50);
            $this->db->insert('index_tag', ['index_id' => $indexId, 'tag' => $tag]);
            $this->created[] = ['index_tag', 'index_id', $indexId];
            $this->tag($tag);
        }
    }

    private function itemsBoard($moduleId, array $t, $n, array $cats)
    {
        $days = max(1, (int) ($t['days_ago'] ?? 1));
        $this->insert('board_q', [
            'module_id' => $moduleId,
            'category_id' => $this->cat($t, $cats),
            'sender' => mb_substr((string) ($t['sender'] ?? ''), 0, 50),
            'member_id' => 0,
            'email' => '',
            'ip' => '',
            'visited' => 0,
            'comments' => 0,
            'comment_id' => 0,
            'commentator' => '',
            'commentator_id' => 0,
            'comment_date' => null,
            'picture' => null,
            'can_reply' => 1,
            'published' => 1,
            'pin' => empty($t['pin']) ? 0 : 1,
            'locked' => 0,
            'topic' => (string) ($t['topic'] ?? ''),
            'detail' => (string) ($t['detail'] ?? ''),
            'created_at' => self::ago($days, 2),
            'updated_at' => self::ago($days, 2)
        ]);
    }

    private function itemsPersonnel($moduleId, array $p, $n, array $cats)
    {
        $cid = $this->cat($p, $cats);
        $id = $this->insert('personnel', [
            'module_id' => $moduleId,
            'category_id' => $cid,
            'department' => $cid,
            'name' => (string) ($p['name'] ?? ''),
            'position' => (string) ($p['position'] ?? ''),
            'detail' => (string) ($p['detail'] ?? ''),
            'address' => null,
            'phone' => '',
            'email' => '',
            'picture' => null,
            'order' => $n + 1,
            'level' => (int) ($p['level'] ?? 1),
            'published' => 1,
            'created_at' => self::ago(30),
            'updated_at' => self::ago(30)
        ]);
        if (!empty($p['picture'])) {
            $file = $this->media($p['picture'], "personnel/{$id}");
            if ($file !== null) {
                $this->db->update('personnel', [['id', $id]], ['picture' => basename($file)]);
            }
        }
    }

    private function itemsGallery($moduleId, array $album, $n, array $cats)
    {
        $days = max(1, (int) ($album['days_ago'] ?? 1));
        $images = array_values(array_filter(is_array($album['images'] ?? null) ? $album['images'] : [], 'is_array'));
        $albumId = $this->insert('gallery_album', [
            'module_id' => $moduleId,
            'topic' => (string) ($album['topic'] ?? ''),
            'detail' => (string) ($album['detail'] ?? ''),
            'last_update' => time() - $days * 86400,
            'count' => count($images),
            'visited' => 0,
            'member_id' => 1,
            'published_date' => date('Y-m-d', time() - $days * 86400),
            'updated_at' => self::ago($days)
        ]);
        foreach ($images as $i => $image) {
            $file = $this->media($image['file'] ?? '', sprintf('gallery/%d/album%d-%02d', $albumId, $albumId, $i + 1));
            if ($file === null) {
                continue;
            }
            $this->insert('gallery_image', [
                'module_id' => $moduleId,
                'album_id' => $albumId,
                'image' => basename($file),
                'updated_at' => self::ago($days),
                'count' => $i
            ]);
        }
    }

    private function itemsDownload($moduleId, array $f, $n, array $cats)
    {
        $file = $this->media($f['file'] ?? '', 'download/'.self::stem($f['file'] ?? '', 'file-'.$n));
        if ($file === null) {
            return;
        }
        $days = max(1, (int) ($f['days_ago'] ?? 1));
        $this->insert('download', [
            'module_id' => $moduleId,
            'category_id' => $this->cat($f, $cats),
            'member_id' => 1,
            'detail' => (string) ($f['detail'] ?? ''),
            'created_at' => self::ago($days),
            'updated_at' => self::ago($days),
            'name' => (string) ($f['name'] ?? basename($file)),
            'ext' => strtolower(pathinfo($file, PATHINFO_EXTENSION)),
            'size' => (int) @filesize(ROOT_PATH.DATA_FOLDER.$file),
            'file' => $file,
            'downloads' => 0,
            'reciever' => json_encode([-1, 0, 1])
        ]);
    }

    private function itemsEdocument($moduleId, array $d, $n, array $cats)
    {
        $file = $this->media($d['file'] ?? '', 'edocument/'.self::stem($d['file'] ?? '', 'doc-'.$n));
        if ($file === null) {
            return;
        }
        $days = max(1, (int) ($d['days_ago'] ?? 1));
        $this->insert('edocument', [
            'module_id' => $moduleId,
            'sender_id' => 1,
            'reciever' => json_encode([-1, 0, 1]),
            'last_update' => time() - $days * 86400,
            'downloads' => 0,
            'document_no' => (string) ($d['document_no'] ?? ''),
            'detail' => (string) ($d['detail'] ?? ''),
            'topic' => (string) ($d['topic'] ?? ''),
            'ext' => strtolower(pathinfo($file, PATHINFO_EXTENSION)),
            'size' => (int) @filesize(ROOT_PATH.DATA_FOLDER.$file),
            'file' => basename($file),
            'ip' => ''
        ]);
    }

    private function itemsEvent($moduleId, array $e, $n, array $cats)
    {
        if (isset($e['month_offset'])) {
            $day = strtotime(date('Y-m-01').' +'.max(0, (int) $e['month_offset']).' month +'.max(0, (int) ($e['day'] ?? 0)).' day');
        } else {
            $day = strtotime(date('Y-m-d').' '.((int) ($e['days_from_now'] ?? 0) >= 0 ? '+' : '').(int) ($e['days_from_now'] ?? 0).' day');
        }
        $time = preg_match('/^\d{2}:\d{2}$/', (string) ($e['time'] ?? '')) ? $e['time'] : '08:30';
        $end = null;
        if (isset($e['end_time']) || isset($e['length'])) {
            $endTime = preg_match('/^\d{2}:\d{2}$/', (string) ($e['end_time'] ?? '')) ? $e['end_time'] : '16:30';
            $end = date('Y-m-d', $day + max(0, (int) ($e['length'] ?? 0)) * 86400).' '.$endTime.':00';
        }
        $detail = (string) ($e['detail'] ?? '');
        $topic = (string) ($e['topic'] ?? '');
        $this->insert('eventcalendar', [
            'module_id' => $moduleId,
            'topic' => $topic,
            'detail' => $detail,
            'description' => self::plain($detail ?: $topic),
            'keywords' => mb_substr($topic, 0, 149),
            'member_id' => 1,
            'begin_date' => date('Y-m-d', $day).' '.$time.':00',
            'end_date' => $end,
            'color' => preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($e['color'] ?? '')) ? $e['color'] : '#2563EB',
            'published' => 1,
            'published_date' => date('Y-m-d', time() - 86400),
            'created_at' => self::ago(7),
            'updated_at' => self::ago(7),
            'last_update' => time() - 7 * 86400
        ]);
    }

    private function itemsVideo($moduleId, array $v, $n, array $cats)
    {
        $youtube = (string) ($v['youtube'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $youtube)) {
            return;
        }
        if (!empty($v['thumbnail']) && !is_file(ROOT_PATH.DATA_FOLDER.'video/'.$youtube.'.jpg')) {
            $this->media($v['thumbnail'], 'video/'.$youtube);
        }
        $this->insert('video', [
            'module_id' => $moduleId,
            'youtube' => $youtube,
            'topic' => (string) ($v['topic'] ?? ''),
            'description' => (string) ($v['description'] ?? ''),
            'views' => 0,
            'last_update' => time() - ($n * 6 + 2) * 86400
        ]);
    }

    private function itemsPortfolio($moduleId, array $p, $n, array $cats)
    {
        $id = $this->insert('portfolio', [
            'module_id' => $moduleId,
            'title' => (string) ($p['title'] ?? ''),
            'keywords' => (string) ($p['keywords'] ?? ''),
            'detail' => (string) ($p['detail'] ?? ''),
            'created_at' => time() - ($n * 20 + 10) * 86400,
            'image' => '',
            'url' => (string) ($p['url'] ?? ''),
            'published' => '1',
            'visited' => 0
        ]);
        if (!empty($p['picture'])) {
            $file = $this->media($p['picture'], "portfolio/{$id}");
            if ($file !== null) {
                $this->db->update('portfolio', [['id', $id]], ['image' => basename($file)]);
            }
        }
    }

    // ─── เมนู, หน้าแรก, textlinks, stats (เฉพาะ replace ยกเว้น textlinks/stats แบบเพิ่ม) ──

    private function menus(array $modules)
    {
        if (empty($this->content['menus'])) {
            return;
        }
        $this->backups['menus'] = array_map(function ($r) {
            return (array) $r;
        }, $this->db->select('menus'));
        $this->db->delete('menus', [['id', '>', 0]], 0);
        $count = 0;
        foreach (['0_MAINMENU', '1_SIDEMENU', '2_BOTTOMMENU'] as $parent) {
            $order = 0;
            foreach (is_array($this->content['menus'][$parent] ?? null) ? $this->content['menus'][$parent] : [] as $item) {
                $count += $this->menu($parent, $item, 0, $order, $modules);
                foreach (is_array($item['children'] ?? null) ? $item['children'] : [] as $child) {
                    $count += $this->menu($parent, $child, 1, $order, $modules);
                }
            }
        }
        $this->report['menus'] = "replaced ({$count} items)";
    }

    private function menu($parent, $item, $level, &$order, array $modules)
    {
        if (!is_array($item) || empty($item['text'])) {
            return 0;
        }
        $indexId = 0;
        if (!empty($item['module'])) {
            $indexId = (int) ($modules[$item['module']]['index'] ?? 0);
            if ($indexId === 0) {
                $row = $this->db->first('modules', [['module', $item['module']]], ['id']);
                $indexId = $row ? $this->modulePage((int) $row->id) : 0;
            }
            if ($indexId === 0) {
                return 0; // โมดูลไม่มีในเว็บนี้
            }
        }
        $url = (string) ($item['url'] ?? '');
        if ($url !== '' && !preg_match('#^(\{WEBURL\}|https://|mailto:|tel:|\#)#', $url)) {
            $url = '';
        }
        ++$order;
        $this->insert('menus', [
            'index_id' => $indexId,
            'level' => $level,
            'language' => '',
            'menu_text' => mb_substr((string) $item['text'], 0, 100),
            'menu_tooltip' => mb_substr((string) $item['text'], 0, 100),
            'accesskey' => '',
            'menu_order' => $order,
            'menu_url' => $url,
            'menu_target' => ($item['target'] ?? '') === '_blank' ? '_blank' : '',
            'alias' => '',
            'published' => '1',
            'icon' => isset($item['icon']) && preg_match('/^icon-[a-z0-9-]{1,40}$/', $item['icon']) ? $item['icon'] : null,
            'parent' => $parent
        ]);

        return 1;
    }

    /**
     * เนื้อหาหน้าแรก (โมดูล index ตัวแรกของเมนูหลัก หรือชื่อ home)
     */
    private function home()
    {
        $detail = $this->content['modules']['home']['detail'] ?? null;
        if (!is_string($detail) || $detail === '') {
            return;
        }
        $row = $this->db->first('modules', [['module', 'home'], ['owner', 'index']], ['id']);
        if (!$row) {
            return;
        }
        $page = $this->db->first('index_detail', [['id', $this->modulePage((int) $row->id)], ['module_id', (int) $row->id]], ['id', 'module_id', 'detail', 'description']);
        if (!$page) {
            return;
        }
        $this->backups['home'] = (array) $page;
        $this->db->update('index_detail', [['id', $page->id], ['module_id', $page->module_id]], [
            'detail' => $detail,
            'description' => mb_substr((string) ($this->content['modules']['home']['description'] ?? self::plain($detail)), 0, 255)
        ]);
        $this->report['home'] = 'replaced';
    }

    private function textlinks($replace)
    {
        $byName = [];
        foreach (is_array($this->content['textlinks'] ?? null) ? $this->content['textlinks'] : [] as $link) {
            if (is_array($link) && preg_match('/^[a-z0-9_-]{1,32}$/', (string) ($link['name'] ?? ''))) {
                $byName[$link['name']][] = $link;
            }
        }
        foreach ($byName as $name => $links) {
            $existing = $this->db->select('textlink', [['name', $name]]);
            if (!empty($existing) && !$replace) {
                $this->report['textlinks'][] = "{$name}: kept (already has items)";
                continue;
            }
            if (!empty($existing)) {
                foreach ($existing as $row) {
                    $this->backups['textlink'][] = (array) $row;
                }
                $this->db->delete('textlink', [['name', $name]], 0);
            }
            foreach ($links as $i => $link) {
                $id = $this->insert('textlink', [
                    'name' => $name,
                    'type' => 'text',
                    'text' => (string) ($link['text'] ?? ''),
                    'description' => (string) ($link['description'] ?? ($link['text'] ?? '')),
                    'url' => self::url((string) ($link['url'] ?? '')),
                    'target' => ($link['target'] ?? '') === '_blank' ? '_blank' : '',
                    'logo' => null,
                    'width' => 0,
                    'height' => 0,
                    'published' => 1,
                    'link_order' => $i + 1,
                    'publish_start' => 0,
                    'publish_end' => 0,
                    'created_at' => self::ago(1)
                ]);
                if (!empty($link['image'])) {
                    $file = $this->media($link['image'], "image/textlink-{$id}");
                    if ($file !== null) {
                        $size = @getimagesize(ROOT_PATH.DATA_FOLDER.$file);
                        $this->db->update('textlink', [['id', $id]], ['type' => 'image', 'logo' => basename($file), 'width' => (int) ($size[0] ?? 0), 'height' => (int) ($size[1] ?? 0)]);
                    }
                }
            }
            $this->report['textlinks'][] = "{$name}: ".(empty($existing) ? 'added' : 'replaced').' ('.count($links).')';
        }
    }

    /**
     * stats.json ชุด default — gcms15: ROOT/datas/widgets/stats.json · gcms.in.th: DATA_FOLDER/widgets/stats.json
     */
    private function stats($replace)
    {
        $items = is_array($this->content['stats']['default'] ?? null) ? $this->content['stats']['default'] : [];
        if (empty($items)) {
            return;
        }
        $current = self::readStats();
        $hasDefault = false;
        foreach ($current['items'] ?? [] as $item) {
            $hasDefault = $hasDefault || (($item['name'] ?? 'default') === 'default');
        }
        if ($hasDefault && !$replace) {
            $this->report['stats'] = 'kept (already set)';
            return;
        }
        $this->backups['stats'] = $current;
        $keep = array_values(array_filter($current['items'] ?? [], function ($item) {
            return ($item['name'] ?? 'default') !== 'default';
        }));
        $next = max(1, (int) ($current['next_id'] ?? 1));
        foreach (array_values($items) as $i => $stat) {
            if (!is_array($stat)) {
                continue;
            }
            $keep[] = [
                'id' => $next++,
                'name' => 'default',
                'icon' => preg_match('/^icon-[a-z0-9-]{1,40}$/', (string) ($stat['icon'] ?? '')) ? $stat['icon'] : 'icon-star',
                'label' => (string) ($stat['label'] ?? ''),
                'value' => (float) ($stat['value'] ?? 0),
                'suffix' => (string) ($stat['suffix'] ?? ''),
                'prefix' => '',
                'duration' => 2000,
                'format' => 'number',
                'separator' => ',',
                'decimal' => '.',
                'decimals' => 0,
                'countMode' => 'up',
                'animation' => 'default',
                'delay' => 0,
                'easing' => 'easeOutExpo',
                'color' => '',
                'description' => '',
                'order' => $i
            ];
        }
        self::writeStats(['items' => $keep, 'next_id' => $next]);
        $this->report['stats'] = $hasDefault ? 'replaced' : 'added';
    }

    private static function statsFile()
    {
        return Package::platform() === 'gcms.in.th' ? ROOT_PATH.DATA_FOLDER.'widgets/stats.json' : ROOT_PATH.'datas/widgets/stats.json';
    }

    private static function readStats()
    {
        $file = self::statsFile();
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($data) ? $data : null;
    }

    /**
     * @param array|null $data null = ลบไฟล์ (ก่อนนำเข้ายังไม่มี)
     */
    private static function writeStats($data)
    {
        $file = self::statsFile();
        if ($data === null) {
            @unlink($file);
            return;
        }
        if (!is_dir(dirname($file))) {
            @mkdir(dirname($file), 0755, true);
        }
        file_put_contents($file, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)."\n");
    }

    // ─── helpers ────────────────────────────────────────────────────────────

    /**
     * insert เฉพาะคอลัมน์ที่ตารางมีจริง และจำแถวไว้สำหรับ undo
     *
     * @param bool $auto id มาจาก AUTO_INCREMENT (index_detail ใช้ id ของ index)
     *
     * @return int
     */
    private function insert($table, array $row, $auto = true)
    {
        if (!isset($this->columns[$table])) {
            $this->columns[$table] = array_flip($this->db->getColumns($table));
            if (empty($this->columns[$table])) {
                throw new Problem('Table {table} not found', ['table' => $table]);
            }
        }
        $row = array_intersect_key($row, $this->columns[$table]);
        // HTML ของเนื้อหาจากแพ็กเกจ: ตัดส่วนที่รันโค้ดได้ก่อนบันทึก (แพ็กเกจไม่มีลายเซ็น — Clean)
        foreach (['detail', 'topic', 'description', 'name'] as $field) {
            if (isset($row[$field]) && is_string($row[$field])) {
                $row[$field] = $field === 'detail' ? Clean::html($row[$field]) : Clean::text($row[$field]);
            }
        }
        $id = $this->db->insert($table, $row);
        if ($auto) {
            if (!$id) {
                throw new Problem('Cannot add data to {table}', ['table' => $table]);
            }
            $this->created[] = [$table, 'id', (int) $id];
            return (int) $id;
        }
        $this->created[] = [$table, 'id', (int) $row['id']];

        return (int) $row['id'];
    }

    private function indexRow($moduleId, $index, $categoryId, $days, $hours = 0)
    {
        $at = self::ago($days, $hours);

        return [
            'index' => $index,
            'module_id' => $moduleId,
            'category_id' => $categoryId,
            'language' => '',
            'sender' => '',
            'member_id' => 1,
            'email' => '',
            'ip' => '',
            'visited_today' => 0,
            'comments' => 0,
            'comment_id' => 0,
            'commentator' => '',
            'commentator_id' => 0,
            'comment_date' => null,
            'picture' => null,
            'can_reply' => 0,
            'published' => 1,
            'published_date' => date('Y-m-d', strtotime($at)),
            'created_at' => $at,
            'updated_at' => $at
        ];
    }

    /**
     * คัดลอกไฟล์ media: ของแพ็กเกจไปที่ DATA_FOLDER/<base>.<ext> — ไม่เขียนทับ (ต่อท้าย -2, -3 …)
     *
     * @return string|null path เทียบกับ DATA_FOLDER เช่น document/picture-3-12.webp
     */
    private function media($ref, $base)
    {
        $ref = (string) $ref;
        if (strpos($ref, 'media:') !== 0 || !isset($this->pkg->files['media/'.substr($ref, 6)])) {
            return null;
        }
        $ext = strtolower(pathinfo($ref, PATHINFO_EXTENSION));
        if (!preg_match(Package::MEDIA_EXT, '.'.$ext)) {
            return null;
        }
        $base = preg_replace('#[^A-Za-z0-9_/.-]#', '_', $base);
        for ($n = 1; ; ++$n) {
            $rel = $base.($n > 1 ? '-'.$n : '').'.'.$ext;
            if (!file_exists(ROOT_PATH.DATA_FOLDER.$rel)) {
                break;
            }
        }
        $dir = dirname(ROOT_PATH.DATA_FOLDER.$rel);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
            throw new Problem('Cannot create {path}', ['path' => substr($dir, strlen(ROOT_PATH))]);
        }
        $data = $this->pkg->files['media/'.substr($ref, 6)];
        if (@file_put_contents(ROOT_PATH.DATA_FOLDER.$rel, $data) !== strlen($data)) {
            throw new Problem('Cannot write {path}', ['path' => DATA_FOLDER.$rel]);
        }
        $this->files[] = DATA_FOLDER.$rel;

        return $rel;
    }

    private function tag($tag)
    {
        $row = $this->db->first('tags', [['tag', $tag]], ['id', 'count']);
        if ($row) {
            if (!isset($this->backups['tags'][$tag])) {
                $this->backups['tags'][$tag] = (int) $row->count;
            }
            $this->db->update('tags', [['id', $row->id]], ['count' => (int) $row->count + 1]);
        } else {
            $this->insert('tags', ['tag' => $tag, 'count' => 1]);
        }
    }

    private function cat(array $item, array $cats)
    {
        $key = (string) ($item['category'] ?? '');

        return isset($cats[$key]) ? $cats[$key] : 0;
    }

    private function alias($text)
    {
        $alias = preg_replace(['/[\{\}\[\]\(\)]{1,}/isu', '/[_\:\$\@~,;\%\-\+\#\r\n\s\"\'<>\.\/\\\?&]{1,}/isu', '/^(_)?(.*?)(_)?$/'], ['', '_', '\\2'], mb_strtolower(trim(strip_tags($text))));
        $alias = mb_substr($alias, 0, 64);
        for ($n = 1, $try = $alias; $this->db->first('index', [['alias', $try]], ['id']); ++$n) {
            $try = mb_substr($alias, 0, 60).'_'.$n;
        }

        return $try;
    }

    /** ช่องที่เป็น HTML (กรองแบบหน้าเขียนบทความ) */
    const HTML_KEYS = ['detail'];
    /** ช่องข้อความ (ตัดแท็ก) — ช่องอื่น (file, url, youtube, color …) เป็นค่าอ้างอิงที่ตรวจรูปแบบเองตอนใช้ */
    const TEXT_KEYS = ['topic', 'description', 'text', 'label', 'button', 'sender', 'keywords', 'title', 'caption', 'position', 'document_no', 'name', 'tags'];

    /**
     * เตรียมข้อความก่อนเขียนลงฐานข้อมูล
     *   - {SITE_NAME} {SITE_EMAIL} แทนค่า
     *   - detail: Text::cleanHtml (สิ่งที่รันโค้ดได้ออก) แล้วเข้ารหัส { } แบบ Text::detail — macro ในเนื้อหาจึงไม่ทำงาน
     *     ยกเว้น {WEBURL} ซึ่งเป็น macro เดียวที่เนื้อหาใช้ได้ (ลิงก์ภายในเว็บ)
     *   - ช่องข้อความ: Text::topic + เข้ารหัส { }
     */
    private function tokens(array $content)
    {
        $email = (string) (\Kotchasan\KBase::$cfg->noreply_email ?? '');
        $walk = function ($value, $key) use (&$walk, $email) {
            if (is_array($value)) {
                $out = [];
                foreach ($value as $k => $v) {
                    // ลูกของช่องข้อความ/HTML (เช่น topic: {th, en}) ใช้กติกาเดียวกับแม่
                    $out[$k] = $walk($v, is_int($k) || preg_match('/^[a-z]{2}$/', (string) $k) ? $key : $k);
                }
                return $out;
            }
            if (!is_string($value)) {
                return $value;
            }
            $value = str_replace(['{SITE_NAME}', '{SITE_EMAIL}'], [$this->siteName, $email], $value);
            if (in_array($key, self::HTML_KEYS, true)) {
                return str_replace('&#x007B;WEBURL&#x007D;', '{WEBURL}', \Kotchasan\Text::detail(\Kotchasan\Text::cleanHtml($value)));
            }
            if (in_array($key, self::TEXT_KEYS, true)) {
                return str_replace(['{', '}'], ['&#x007B;', '&#x007D;'], \Kotchasan\Text::topic($value));
            }

            return $value;
        };

        return $walk($content, '');
    }

    private static function stem($ref, $fallback)
    {
        $name = pathinfo((string) $ref, PATHINFO_FILENAME);
        $name = preg_replace('/[^A-Za-z0-9_-]/', '_', $name);

        return $name !== '' ? mb_substr($name, 0, 40) : $fallback;
    }

    private static function url($url)
    {
        return preg_match('#^(\{WEBURL\}[^\s"\'<>]*|https://[^\s"\'<>]+|mailto:[^\s"\'<>]+|tel:[0-9+\- ]+|\#[A-Za-z0-9_-]*)$#', $url) ? $url : '';
    }

    private static function lang($value)
    {
        if (is_string($value)) {
            $value = $value === '' ? [] : ['th' => $value];
        }
        $value = is_array($value) ? array_filter($value, 'is_string') : [];

        return empty($value) ? '{}' : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private static function plain($html, $len = 149)
    {
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', (string) $html)), ENT_QUOTES, 'UTF-8')));

        return mb_substr($text, 0, $len);
    }

    private static function ago($days, $hours = 0)
    {
        return date('Y-m-d H:i:s', time() - (int) $days * 86400 - (int) $hours * 3600);
    }
}
