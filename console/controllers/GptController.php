<?php

namespace console\controllers;

use Yii;
use yii\console\Controller;
use yii\console\ExitCode;
use yii\db\Connection;
use backend\components\GptSchema as G;

/**
 * Cài đặt API báo cáo chỉ đọc cho ChatGPT.
 *
 *   php yii gpt/grants                 In câu lệnh tạo user MySQL chỉ đọc + GRANT SELECT (chỉ xem, không chạy)
 *   php yii gpt/grants --apply         Chạy luôn + ghi common/config/db_gpt.php (mật khẩu ngẫu nhiên)
 *   php yii gpt/docs                   Xuất tài liệu dữ liệu ra docs/gpt/1kho-du-lieu.md (tải lên Knowledge của GPT)
 *
 * Chạy lại `gpt/grants --apply` mỗi khi sửa danh sách bảng / cột trong GptSchema hoặc thêm cột mới vào DB.
 * Cần quyền tạo user (CREATE USER, GRANT OPTION) của tài khoản trong common/config/db.php.
 */
class GptController extends Controller
{
    /** @var bool chạy câu lệnh (mặc định chỉ in ra) */
    public $apply = false;
    /** @var string host của user MySQL, nhiều host cách nhau dấu phẩy */
    public $hosts = 'localhost,127.0.0.1';
    /** @var string tên user MySQL chỉ đọc */
    public $user = G::DB_USER;

    public function options($actionID)
    {
        return array_merge(parent::options($actionID), $actionID === 'grants' ? ['apply', 'hosts', 'user'] : []);
    }

    /** Kết nối quản trị theo common/config/db.php (console mặc định trỏ DB khác) */
    private function adminDb()
    {
        $cfg = require Yii::getAlias('@common/config/db.php');
        return Yii::createObject($cfg);
    }

    public function actionGrants()
    {
        $db = $this->adminDb();
        $file = Yii::getAlias('@common/config/db_gpt.php');
        $password = null;
        if (is_file($file)) {
            $old = require $file;
            if (($old['username'] ?? '') === $this->user) {
                $password = $old['password'] ?? null;
            }
        }
        $password = $password ?: rtrim(strtr(base64_encode(random_bytes(18)), '+/', 'Xy'), '=');
        $hosts = array_filter(array_map('trim', explode(',', $this->hosts)));

        $all = [];
        foreach ($hosts as $host) {
            $all = array_merge($all, G::grantSql($db, $this->user, $host, $password));
        }
        if (!$this->apply) {
            foreach ($all as $sql) {
                $this->stdout(str_replace($db->quoteValue($password), "'***'", $sql) . "\n");
            }
            $this->stdout("\n-- Chỉ in ra. Thêm --apply để chạy và ghi {$file}\n");
            return ExitCode::OK;
        }
        foreach ($all as $sql) {
            try {
                $db->createCommand($sql)->execute();
            } catch (\Exception $e) {
                // REVOKE lần đầu (user chưa có quyền nào) có thể báo lỗi — bỏ qua
                if (stripos($sql, 'REVOKE') !== 0) {
                    $this->stderr("Lỗi: {$sql}\n" . $e->getMessage() . "\n");
                    return ExitCode::UNSPECIFIED_ERROR;
                }
            }
        }
        if (!preg_match('/dbname=([^;]+)/', $db->dsn) || !preg_match('/host=([^;]+)/', $db->dsn)) {
            $this->stderr("Không đọc được host / dbname từ DSN\n");
            return ExitCode::UNSPECIFIED_ERROR;
        }
        $content = "<?php\n// Tạo bởi `php yii gpt/grants --apply` — user MySQL CHỈ ĐỌC cho API báo cáo ChatGPT. Không commit.\nreturn " . var_export([
            'dsn' => $db->dsn,
            'username' => $this->user,
            'password' => $password,
            'charset' => 'utf8mb4',
        ], true) . ";\n";
        file_put_contents($file, $content);
        @chmod($file, 0640);
        $this->stdout('Đã cấp quyền SELECT cho ' . count(array_filter($all, function ($s) { return strpos($s, 'GRANT') === 0; })) . " lệnh, user {$this->user}@{" . implode(',', $hosts) . "}\n");
        $this->stdout("Đã ghi {$file}\n");
        return ExitCode::OK;
    }

    public function actionDocs()
    {
        $dir = Yii::getAlias('@app/../docs/gpt');
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $file = $dir . '/1kho-du-lieu.md';
        file_put_contents($file, G::markdown($this->adminDb()));
        $this->stdout("Đã ghi {$file}\n");
        return ExitCode::OK;
    }
}
