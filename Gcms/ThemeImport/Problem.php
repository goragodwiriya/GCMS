<?php
/**
 * @filesource Gcms/ThemeImport/Problem.php
 *
 * ข้อผิดพลาดของการนำเข้าธีมที่หน้าเว็บแปลได้: ข้อความต้นฉบับ (คีย์ภาษา มี {ชื่อ}) + ค่า
 * getMessage() คืนข้อความภาษาอังกฤษที่ใส่ค่าแล้ว (log)
 *
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */

namespace Gcms\ThemeImport;

class Problem extends \RuntimeException
{
    /** @var string ข้อความต้นฉบับ (คีย์ภาษา) */
    public $key;
    /** @var array ค่าที่ใส่แทน {ชื่อ} */
    public $params;

    /**
     * @param string          $key
     * @param array           $params
     * @param \Throwable|null $previous
     */
    public function __construct($key, array $params = [], $previous = null)
    {
        $this->key = $key;
        $this->params = $params;
        parent::__construct(Package::text($key, $params), 0, $previous);
    }

    /**
     * คีย์และค่าของข้อผิดพลาดใด ๆ (RuntimeException ทั่วไปใช้ข้อความเป็นคีย์)
     *
     * @param \Throwable $e
     *
     * @return array ['key' => string, 'params' => object]
     */
    public static function describe(\Throwable $e)
    {
        return $e instanceof self
            ? ['key' => $e->key, 'params' => (object) $e->params]
            : ['key' => $e->getMessage(), 'params' => (object) []];
    }
}
