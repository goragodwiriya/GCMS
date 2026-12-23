<?php
/**
 * @filesource modules/index/controllers/themeimport.php
 *
 * นำเข้าธีมจาก GCMS Theme Builder (.gcmstheme) — spec 06 ของ Theme Builder
 *
 *   POST api/index/themeimport/upload   multipart file → ตรวจแพ็กเกจ + dry-run (ยังไม่เขียนอะไร)
 *   POST api/index/themeimport/install  token, activate, content (none|add|replace) → ติดตั้ง (ตรวจแพ็กเกจซ้ำก่อนติดตั้ง)
 *                                       ไม่มีลายเซ็น: ตรวจรูปแบบ SHA-256 และเนื้อไฟล์ของธีม · HTML ของเนื้อหาตัวอย่างถูกทำความสะอาด
 *
 * ข้อผิดพลาดและคำเตือนส่งเป็น {key, params}: key คือข้อความภาษาอังกฤษ (คีย์ภาษา) มี {ชื่อ} ให้หน้าเว็บแปลแล้วใส่ค่า
 * ข้อผิดพลาดที่ตอบเป็น error ส่ง message = key และ params แยกในระดับเดียวกัน
 *   GET  api/index/themeimport/history  รายการที่ติดตั้งจากแพ็กเกจ
 *   POST api/index/themeimport/undo     batch → ยกเลิกการติดตั้ง
 *   GET  api/index/themeimport/profile  ข้อมูลเว็บสำหรับ Theme Builder (ไม่มีข้อมูลส่วนตัว)
 *
 * เฉพาะผู้ดูแลสูงสุด
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */

namespace Index\Themeimport;

use Gcms\Api as ApiController;
use Gcms\ThemeImport\Installer;
use Gcms\ThemeImport\Package;
use Gcms\ThemeImport\Problem;
use Kotchasan\Http\Request;

class Controller extends ApiController
{
    /** แพ็กเกจที่อัปโหลดแล้วแต่ยังไม่ติดตั้ง เก็บไว้ไม่เกิน (วินาที) */
    const UPLOAD_TTL = 7200;

    /**
     * @param Request $request
     * @param string  $method
     *
     * @return object|null login ของผู้ดูแลสูงสุด
     */
    private function admin(Request $request, $method)
    {
        ApiController::validateMethod($request, $method);
        $login = $this->authenticateRequest($request);
        if (!$login || $login->status != 1) {
            return null;
        }
        if ($method === 'POST') {
            $this->validateCsrfToken($request);
        }

        return $login;
    }

    /**
     * อัปโหลดและตรวจแพ็กเกจ — ไม่เขียนอะไรนอกจากไฟล์ชั่วคราวใน DATA_FOLDER/themeimport/cache/
     *
     * ส่งเป็นช่วง (เว็บส่วนใหญ่ตั้ง upload_max_filesize ไว้ต่ำ เช่น 2M) แบบเดียวกับหน้านำเข้าฐานข้อมูล
     *   1. ไม่มี upload_id และไม่มีไฟล์       → เริ่ม: ตอบ upload_id, chunk_size, received = 0
     *   2. upload_id + offset + chunk          → ต่อท้าย (offset ไม่ตรง = ตอบจำนวนที่มีแล้ว ให้ส่งต่อจากตรงนั้น)
     *   3. upload_id + finish = 1              → ปิดไฟล์ แล้วตรวจ + dry-run
     * หรือส่งทั้งไฟล์ในช่อง package ครั้งเดียว (ไฟล์เล็กกว่า upload_max_filesize)
     *
     * @param Request $request
     */
    public function upload(Request $request)
    {
        try {
            if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > self::iniBytes((string) ini_get('post_max_size'))) {
                return $this->errorResponse('This request is larger than post_max_size allows', 413);
            }
            if (!$this->admin($request, 'POST')) {
                return $this->errorResponse('Unauthorized', 401);
            }
            $cache = Installer::workDir('cache');
            $id = $request->post('upload_id')->filter('0-9a-f');
            $files = $request->getUploadedFiles();
            if ($id === '' && empty($files['package'])) {
                // 1. เริ่ม
                foreach (array_merge(glob($cache.'*.gcmstheme') ?: [], glob($cache.'*.part') ?: []) as $old) {
                    if (filemtime($old) < time() - self::UPLOAD_TTL) {
                        @unlink($old);
                    }
                }
                $id = bin2hex(random_bytes(16));
                if (@file_put_contents($cache.$id.'.part', '') === false) {
                    return $this->errorResponse('Unable to store the uploaded file', 500);
                }

                return $this->successResponse(['upload_id' => $id, 'chunk_size' => self::chunkSize(), 'received' => 0], 'Ready');
            }
            if ($id !== '') {
                if (strlen($id) !== 32 || !is_file($cache.$id.'.part')) {
                    return $this->errorResponse('Upload expired — please upload the package again', 404);
                }
                if ($request->post('finish')->toInt() === 1) {
                    // 3. ปิดไฟล์ → ตรวจ
                    if (!@rename($cache.$id.'.part', $cache.$id.'.gcmstheme')) {
                        return $this->errorResponse('Unable to store the uploaded file', 500);
                    }

                    return $this->report($id);
                }
                // 2. ต่อท้าย
                return $this->successResponse(['upload_id' => $id, 'received' => $this->appendPiece($request, $cache.$id.'.part')], 'Received');
            }
            // ไฟล์เดียวทั้งแพ็กเกจ
            $file = $files['package'];
            // ไฟล์เกิน upload_max_filesize มาถึงแบบมี error และไม่มีไฟล์ — แจ้ง error จริง ไม่ใช่ "กรุณาเลือกไฟล์"
            if (is_object($file) && $file->hasError()) {
                return $this->errorResponse($file->getErrorMessage(), 422);
            }
            if (!is_object($file) || !$file->hasUploadFile()) {
                return $this->errorResponse('Please choose a .gcmstheme file', 422);
            }
            if (strtolower($file->getClientFileExt()) !== 'gcmstheme') {
                return $this->errorResponse('Only .gcmstheme packages from GCMS Theme Builder', 422);
            }
            if ($file->getSize() > Package::MAX_PACKAGE_BYTES) {
                return $this->errorResponse('Package is too large', 413);
            }
            $token = bin2hex(random_bytes(16));
            $file->moveTo($cache.$token.'.gcmstheme');

            return $this->report($token);
        } catch (\RuntimeException $e) {
            return $this->errorResponse(self::exceptionMessage($e), $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 422);
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * ต่อท้าย chunk เมื่อ offset ตรงกับขนาดที่มีอยู่ — ไม่ตรง (ส่งซ้ำหลังเน็ตหลุด) ก็แค่ตอบขนาดจริงกลับไป
     *
     * @return int จำนวนไบต์ที่ได้รับแล้ว
     */
    private function appendPiece(Request $request, $path)
    {
        $file = $request->getUploadedFiles()['chunk'] ?? null;
        if (!is_object($file) || !$file->hasUploadFile()) {
            throw new \RuntimeException(is_object($file) && $file->hasError() ? $file->getErrorMessage() : 'Please choose a .gcmstheme file', 422);
        }
        $out = fopen($path, 'ab');
        if (!$out || !flock($out, LOCK_EX)) {
            throw new \RuntimeException('Unable to store the uploaded file', 500);
        }
        try {
            clearstatcache(true, $path);
            $held = (int) filesize($path);
            if ($request->post('offset')->toInt() !== $held) {
                return $held;
            }
            if ($held + $file->getSize() > Package::MAX_PACKAGE_BYTES) {
                @unlink($path);
                throw new \RuntimeException('Package is too large', 413);
            }
            $in = fopen($file->getTempFileName(), 'rb');
            $copied = $in ? stream_copy_to_stream($in, $out) : false;
            if ($in) {
                fclose($in);
            }
            if ($copied === false || $copied !== $file->getSize()) {
                ftruncate($out, $held);
                throw new \RuntimeException('Unable to store the uploaded file', 500);
            }

            return $held + $copied;
        } finally {
            flock($out, LOCK_UN);
            fclose($out);
        }
    }

    /**
     * ขนาด chunk ที่เว็บนี้รับได้ (upload_max_filesize / post_max_size − 64KB / 8MB ตัวที่น้อยที่สุด)
     *
     * @return int
     */
    private static function chunkSize()
    {
        return max(65536, min(self::iniBytes((string) ini_get('upload_max_filesize')), self::iniBytes((string) ini_get('post_max_size')) - 65536, 8388608));
    }

    /**
     * ค่าใน php.ini เป็นไบต์ (2M, 512K …) — 0/ว่าง = ไม่จำกัด
     *
     * @return int
     */
    private static function iniBytes($value)
    {
        $value = trim((string) $value);
        $number = (int) $value;
        if ($number <= 0) {
            return PHP_INT_MAX;
        }
        $factor = ['K' => 1024, 'M' => 1048576, 'G' => 1073741824];

        return $number * ($factor[strtoupper(substr($value, -1))] ?? 1);
    }

    /**
     * ผลตรวจ + dry-run ของแพ็กเกจที่อัปโหลดไว้
     */
    private function report($token)
    {
        $pkg = $this->openCached($token);
        if ($pkg === null) {
            return $this->errorResponse('Upload expired — please upload the package again', 404);
        }

        return $this->successResponse([
            'token' => $token,
            'ok' => $pkg->ok(),
            'errors' => array_slice($pkg->issues, 0, 50),
            'error_count' => count($pkg->issues),
            'warnings' => $pkg->notices,
            'plan' => $pkg->manifest ? Installer::plan($pkg) : null
        ], $pkg->ok() ? 'Package verified' : 'Package rejected');
    }

    /**
     * @return Package|null
     */
    private function openCached($token)
    {
        if (!preg_match('/^[0-9a-f]{32}$/', (string) $token)) {
            return null;
        }
        $file = Installer::workDir('cache').$token.'.gcmstheme';
        if (!is_file($file)) {
            return null;
        }
        $manifestBase = null;
        // ธีมต้นแบบบนเว็บนี้ (ถ้ามี) — อ่านจาก manifest ก่อนตรวจ (ใช้เทียบ <script> นอกเหนือจากสคริปต์มาตรฐานของ GCMS)
        $zip = new \ZipArchive();
        if ($zip->open($file) === true) {
            $m = json_decode((string) $zip->getFromName('manifest.json'), true);
            $manifestBase = is_array($m) ? Installer::baseThemeDir((string) ($m['theme']['base'] ?? '')) : null;
            $zip->close();
        }

        return Package::open($file, (string) (self::$cfg->version ?? '0.0.0'), $manifestBase);
    }

    /**
     * ติดตั้งธีมจากแพ็กเกจที่อัปโหลดไว้ (ตรวจซ้ำทุกข้อก่อนติดตั้ง)
     *
     * @param Request $request
     */
    public function install(Request $request)
    {
        try {
            $login = $this->admin($request, 'POST');
            if (!$login) {
                return $this->errorResponse('Unauthorized', 401);
            }
            $token = $request->post('token')->filter('0-9a-f');
            $pkg = $this->openCached($token);
            if ($pkg === null) {
                return $this->errorResponse('Upload expired — please upload the package again', 404);
            }
            if (!$pkg->ok()) {
                return $this->problemResponse(new Problem('Package rejected: {reason}', ['reason' => $pkg->issues[0]]), 422);
            }
            $activate = in_array($request->post('activate')->toString(), ['1', 'true', 'on'], true);
            $content = $request->post('content')->filter('a-z');
            $log = Installer::installTheme($pkg, $activate, (int) $login->id, in_array($content, ['add', 'replace'], true) ? $content : 'none');
            @unlink(Installer::workDir('cache').$token.'.gcmstheme');
            \Index\Log\Model::add(0, 'index', 'Index', 'Theme imported: '.$log['slug'].' ('.$log['state'].', content '.($log['content']['mode'] ?? 'none').', package '.$log['package_id'].')', $login->id);

            return $this->successResponse(['log' => $log], $log['activated'] ? 'Theme installed and activated' : 'Theme installed');
        } catch (\RuntimeException $e) {
            return $this->problemResponse($e, 409);
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * @param Request $request
     */
    public function history(Request $request)
    {
        try {
            if (!$this->admin($request, 'GET')) {
                return $this->errorResponse('Unauthorized', 401);
            }
            $current = Installer::currentSkin();
            $logs = array_map(function ($log) use ($current) {
                $log['active'] = $log['slug'] === $current && empty($log['undone_at']);
                return $log;
            }, Installer::logs());

            return $this->successResponse(['history' => $logs], 'History');
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * @param Request $request
     */
    public function undo(Request $request)
    {
        try {
            $login = $this->admin($request, 'POST');
            if (!$login) {
                return $this->errorResponse('Unauthorized', 401);
            }
            $log = Installer::undo($request->post('batch')->filter('0-9a-f\-'));
            \Index\Log\Model::add(0, 'index', 'Index', 'Theme import undone: '.$log['slug'].' (batch '.$log['batch'].')', $login->id);

            return $this->successResponse(['log' => $log], 'Import undone');
        } catch (\RuntimeException $e) {
            return $this->problemResponse($e, 409);
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }

    /**
     * ตอบข้อผิดพลาดแบบแปลได้: message = ข้อความต้นฉบับ (คีย์ภาษา) + params
     * รูปแบบเดียวกับ errorResponse() และเขียน log เหมือนกัน
     *
     * @param \RuntimeException $e
     * @param int               $code
     *
     * @return \Kotchasan\Http\Response
     */
    private function problemResponse(\RuntimeException $e, $code)
    {
        $problem = Problem::describe($e);
        $response = $this->errorResponse($problem['key'], $code);
        $payload = json_decode((string) $response->getContent(), true);
        if (!is_array($payload)) {
            return $response;
        }
        $payload['params'] = $problem['params'];

        return \Kotchasan\Http\Response::create(json_encode($payload, JSON_UNESCAPED_UNICODE), $code, $this->getResponseHeaders());
    }

    /**
     * ข้อมูลเว็บสำหรับ Theme Builder (spec 01 §3 / 06 §6) — ห้ามมีข้อมูลผู้ใช้ อีเมล เบอร์โทร หรือค่าความลับ
     *
     * @param Request $request
     */
    public function profile(Request $request)
    {
        try {
            if (!$this->admin($request, 'GET')) {
                return $this->errorResponse('Unauthorized', 401);
            }
            $modules = [];
            foreach (\Kotchasan\Model::createQuery()->select('module', 'owner')->from('modules')->orderBy('id')->fetchAll() as $row) {
                $modules[] = ['module' => $row->module, 'owner' => $row->owner];
            }
            $textlinks = [];
            foreach (\Kotchasan\Model::createQuery()->select('name')->from('textlink')->groupBy('name')->fetchAll() as $row) {
                $textlinks[] = $row->name;
            }

            return $this->successResponse(['profile' => [
                'source' => 'site',
                'gcms_version' => (string) (self::$cfg->version ?? ''),
                'platform' => Package::platform(),
                'title' => (string) (self::$cfg->web_title ?? ''),
                'description' => (string) (self::$cfg->web_description ?? ''),
                'languages' => array_values((array) (self::$cfg->languages ?? ['th'])),
                'modules' => $modules,
                'textlinks' => $textlinks,
                'current_theme' => Installer::currentSkin()
            ]], 'Site profile');
        } catch (\Throwable $e) {
            return $this->handleException($e);
        }
    }
}
