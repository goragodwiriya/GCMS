<?php
/**
 * install/cli-emailtemplates.php — แม่แบบอีเมลของระบบจาก Gcms\EmailLayout::system()
 *
 * เนื้อหาแม่แบบเขียนไว้ที่ Gcms/EmailLayout.php ที่เดียว (ไฟล์เดียวกับ gcms.in.th)
 * สคริปต์นี้นำไปลงสองที่:
 *
 * ใช้:  php install/cli-emailtemplates.php [--sql] [--update] [--dry-run]
 *
 *   --sql      เขียน INSERT ของ {prefix}_emailtemplate ใน install/database.sql ใหม่
 *              (ติดตั้งใหม่ และตัวปรับรุ่น gcmsSeedRows() เพิ่ม code + language ที่ยังไม่มี)
 *   --update   ฐานข้อมูลของเว็บนี้ (settings/database.php): เขียน name/subject/detail ของแม่แบบระบบ
 *              ทับแถวที่มี (เก็บ from_email/copy_to ไว้) และเพิ่มแถวที่ยังไม่มี
 *              — ทับข้อความที่ผู้ดูแลแก้ไว้ด้วย ใช้เมื่อตั้งใจเปลี่ยนหน้าตาอีเมลทั้งชุด
 *   --dry-run  แสดงอย่างเดียว ไม่เขียน
 *
 * ต้องรันจาก root ของโปรเจ็ค
 */
if (PHP_SAPI !== 'cli') {
    exit('CLI only');
}

$root = dirname(__DIR__);
$dryRun = in_array('--dry-run', $argv, true);
$writeSql = in_array('--sql', $argv, true);
$update = in_array('--update', $argv, true);
if (!$writeSql && !$update) {
    fwrite(STDERR, "ใช้: php install/cli-emailtemplates.php [--sql] [--update] [--dry-run]\n");
    exit(1);
}

require_once $root.'/Gcms/EmailLayout.php';

// code ที่ระบบนี้ส่ง → module/email_id (แสดงในหน้ารายการแม่แบบ — ระบบเลือกแม่แบบด้วย code + language)
// EmailLayout::system() มี code ของ gcms.in.th ด้วย (domain_order, site_*) — ไม่อยู่ในรายการนี้ ไม่ถูกเขียน
$codes = [
    'registration' => ['member', 11],
    'activation' => ['member', 12],
    'account_approved' => ['member', 13],
    'password_reset' => ['member', 14],
    'admin_new_member' => ['member', 15],
    'payment_notify' => ['payment', 11],
    'order_received' => ['product', 1],
    'order_payment_shop' => ['product', 3],
    'order_paid' => ['product', 4],
    'order_shipped' => ['product', 5],
    'order_new_shop' => ['product', 6],
    'edocument_new' => ['edocument', 1],
    'contact_message' => ['contact', 1]
];
$rows = [];
foreach (\Gcms\EmailLayout::system() as $code => $languages) {
    if (!isset($codes[$code])) {
        continue;
    }
    foreach ($languages as $lang => $row) {
        $rows[] = [
            'module' => $codes[$code][0],
            'email_id' => $codes[$code][1],
            'code' => $code,
            'language' => $lang,
            'name' => $row[0],
            'subject' => $row[1],
            'detail' => $row[2]
        ];
    }
}

if ($writeSql) {
    $file = $root.'/install/database.sql';
    $lines = explode("\n", (string) file_get_contents($file));
    $insert = 'INSERT INTO `{prefix}_emailtemplate`';
    $first = null;
    $kept = [];
    foreach ($lines as $i => $line) {
        if (strpos($line, $insert) === 0) {
            $first = $first ?? count($kept);
            continue;
        }
        $kept[] = $line;
    }
    if ($first === null) {
        fwrite(STDERR, "✗ ไม่พบ INSERT ของ {prefix}_emailtemplate ใน install/database.sql\n");
        exit(1);
    }
    $sql = [];
    foreach ($rows as $row) {
        foreach (['name', 'subject', 'detail'] as $key) {
            // sqlCommands() แยกคำสั่งด้วย ";\n" และแทน {prefix} — เนื้อหาต้องไม่มีสองอย่างนี้
            if (strpos($row[$key], "\n") !== false || strpos($row[$key], '{prefix}') !== false) {
                fwrite(STDERR, "✗ {$row['code']}/{$row['language']} $key มีขึ้นบรรทัดใหม่หรือ {prefix}\n");
                exit(1);
            }
        }
        $q = function ($value) {
            return "'".str_replace(['\\', "'"], ['\\\\', "''"], $value)."'";
        };
        $sql[] = $insert.' (`module`, `email_id`, `code`, `language`, `from_email`, `copy_to`, `name`, `subject`, `detail`) VALUES ('
            .$q($row['module']).', '.(int) $row['email_id'].', '.$q($row['code']).', '.$q($row['language']).", '', '', "
            .$q($row['name']).', '.$q($row['subject']).', '.$q($row['detail']).');';
    }
    array_splice($kept, $first, 0, $sql);
    if (!$dryRun) {
        file_put_contents($file, implode("\n", $kept));
    }
    echo '✓ install/database.sql: '.count($sql).' INSERT'.($dryRun ? ' (dry run)' : '')."\n";
}

if ($update) {
    $config = include $root.'/settings/database.php';
    $db = $config['mysql'];
    $pdo = new PDO('mysql:host='.$db['hostname'].';dbname='.$db['dbname'].';charset=utf8mb4', $db['username'], $db['password']);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $table = $db['prefix'].'_emailtemplate';
    $find = $pdo->prepare("SELECT `id` FROM `$table` WHERE `code` = ? AND `language` = ? ORDER BY `id`");
    foreach ($rows as $row) {
        $find->execute([$row['code'], $row['language']]);
        $ids = $find->fetchAll(PDO::FETCH_COLUMN);
        $label = $row['code'].'/'.$row['language'];
        if (empty($ids)) {
            if (!$dryRun) {
                $pdo->prepare("INSERT INTO `$table` (`module`, `email_id`, `code`, `language`, `from_email`, `copy_to`, `name`, `subject`, `detail`, `updated_at`) VALUES (?, ?, ?, ?, '', '', ?, ?, ?, NOW())")
                    ->execute([$row['module'], $row['email_id'], $row['code'], $row['language'], $row['name'], $row['subject'], $row['detail']]);
            }
            echo "  + $label".($dryRun ? ' (dry run)' : '')."\n";
            continue;
        }
        foreach ($ids as $id) {
            if (!$dryRun) {
                $pdo->prepare("UPDATE `$table` SET `name` = ?, `subject` = ?, `detail` = ?, `updated_at` = NOW() WHERE `id` = ?")
                    ->execute([$row['name'], $row['subject'], $row['detail'], (int) $id]);
            }
            echo "  ~ $label #$id".($dryRun ? ' (dry run)' : '')."\n";
        }
    }
    echo "✓ $table\n";
}
