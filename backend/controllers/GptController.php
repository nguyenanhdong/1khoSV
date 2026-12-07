<?php

namespace backend\controllers;

use Yii;
use yii\db\Connection;
use yii\web\Controller;
use yii\web\Response;
use yii\web\HttpException;
use common\models\User;
use backend\components\GptSchema as G;
use backend\components\AgrimacRepo as R;

/**
 * API CHỈ ĐỌC cho ChatGPT (Custom GPT Actions) xem báo cáo / tự viết câu SELECT.
 *
 * Bảo vệ nhiều lớp:
 *  1. Xác thực HTTP Basic bằng tài khoản + mật khẩu ADMIN của CMS (employee.is_admin = 1 hoặc vai trò admin),
 *     khoá IP 15 phút sau 10 lần sai.
 *  2. Chỉ dùng bảng / cột cho phép: bộ kiểm tra chặn tên cột ẩn, bảng ngoài danh sách, database khác, SELECT * trên bảng có cột ẩn.
 *     Tuỳ chọn thêm: user MySQL chỉ đọc riêng (common/config/db_gpt.php, `php yii gpt/grants --apply`) nếu máy chủ cho tạo user.
 *  3. Phiên DB đặt READ ONLY + giới hạn thời gian chạy câu lệnh.
 *  4. Kiểm tra câu SQL: một câu SELECT / WITH, chặn từ khoá ghi / hệ thống.
 *  5. Ghi nhật ký mọi truy vấn: runtime/logs/gpt-query.log.
 *
 * Endpoint: GET gpt/openapi (công khai — sơ đồ cho GPT), GET gpt/guide, GET gpt/columns?tables=a,b,
 *           GET gpt/reports, GET gpt/report?key=&from=&to=, POST gpt/query {"sql": "..."}, GET gpt/docs (Markdown).
 */
class GptController extends Controller
{
    public $enableCsrfValidation = false;

    const MAX_FAILS = 10;
    const LOCK_SECONDS = 900;
    const MAX_BYTES = 90000;
    const STATEMENT_SECONDS = 20;

    /** @var string username admin đã xác thực */
    private $who;

    public function beforeAction($action)
    {
        Yii::$app->user->enableSession = false;
        Yii::$app->response->format = Response::FORMAT_JSON;
        Yii::$app->response->headers->set('Cache-Control', 'no-store');
        if (!parent::beforeAction($action)) {
            return false;
        }
        if ($action->id !== 'openapi') {
            $this->authenticate();
        }
        return true;
    }

    /** Xác thực HTTP Basic: chỉ tài khoản admin đang hoạt động */
    private function authenticate()
    {
        $ip = Yii::$app->request->userIP;
        $key = 'gpt-auth-fail:' . $ip;
        $cache = Yii::$app->cache;
        if ((int)$cache->get($key) >= self::MAX_FAILS) {
            throw new HttpException(429, 'Sai tài khoản quá nhiều lần, thử lại sau 15 phút');
        }
        [$username, $password] = Yii::$app->request->getAuthCredentials();
        $user = $username !== null && $password !== null ? User::findByUsername($username) : null;
        $ok = $user && $user->validatePassword($password)
            && ((int)$user->is_admin === 1 || R::roleOfUser($user->id) === 'admin');
        if (!$ok) {
            if ($username !== null) {
                $cache->set($key, (int)$cache->get($key) + 1, self::LOCK_SECONDS);
                $this->audit('AUTH FAIL user=' . $username);
            }
            Yii::$app->response->headers->set('WWW-Authenticate', 'Basic realm="1Kho GPT"');
            throw new HttpException(401, 'Cần tài khoản và mật khẩu admin (HTTP Basic)');
        }
        $cache->delete($key);
        $this->who = $user->username;
    }

    /** @var Connection|null */
    private $db;

    /** Kết nối chỉ đọc (user MySQL gpt_readonly) */
    private function db()
    {
        if ($this->db) {
            return $this->db;
        }
        // Có user MySQL chỉ đọc riêng (php yii gpt/grants --apply) thì dùng; không thì dùng user của CMS
        // (vẫn chỉ đọc nhờ phiên READ ONLY + kiểm tra câu lệnh + chặn bảng / cột ẩn).
        $file = Yii::getAlias('@common/config/db_gpt.php');
        $cfg = is_file($file) ? require $file : require Yii::getAlias('@common/config/db.php');
        unset($cfg['class']);
        $cfg['class'] = Connection::class;
        $cfg['emulatePrepare'] = true; // cho phép dùng lại :from / :to nhiều lần trong một câu
        $cfg['enableSchemaCache'] = false;
        $seconds = self::STATEMENT_SECONDS;
        $cfg['on afterOpen'] = function ($event) use ($seconds) {
            $event->sender->createCommand('SET SESSION TRANSACTION READ ONLY')->execute();
            // Bỏ ANSI_QUOTES để "..." luôn là chuỗi (bộ kiểm tra coi nội dung trong nháy kép là chuỗi)
            $event->sender->createCommand("SET SESSION sql_mode = REPLACE(@@SESSION.sql_mode, 'ANSI_QUOTES', '')")->execute();
            // Giới hạn thời gian chạy: MariaDB (giây) hoặc MySQL (mili giây, chỉ áp dụng SELECT)
            try {
                $event->sender->createCommand("SET SESSION max_statement_time = {$seconds}")->execute();
            } catch (\Exception $e) {
                try {
                    $event->sender->createCommand('SET SESSION max_execution_time = ' . ($seconds * 1000))->execute();
                } catch (\Exception $e2) {
                }
            }
            $event->sender->createCommand("SET SESSION time_zone = '+07:00'")->execute();
        };
        return $this->db = Yii::createObject($cfg);
    }

    /** Tổng quan hệ thống, quy tắc SQL, danh sách bảng, quan hệ, mẫu báo cáo */
    public function actionGuide()
    {
        $columns = G::columns(Yii::$app->db);
        $tables = [];
        foreach (G::TABLES as $name => $t) {
            if (isset($columns[$name])) {
                $tables[] = ['table' => $name, 'group' => $t['group'], 'desc' => $t['desc'],
                    'columns' => implode(', ', array_column($columns[$name], 'name'))];
            }
        }
        return [
            'today' => date('Y-m-d'),
            'defaultPeriod' => ['from' => date('Y-m-01'), 'to' => date('Y-m-d')],
            'overview' => G::OVERVIEW,
            'sqlRules' => G::sqlRules(),
            'tables' => $tables,
            'relations' => G::RELATIONS,
            'reports' => G::reportList(),
            'next' => 'Trước khi viết SQL cho bảng nào, gọi getColumns(tables=...) để xem kiểu và ý nghĩa từng cột.',
        ];
    }

    /** Kiểu + ý nghĩa từng cột của các bảng yêu cầu */
    public function actionColumns($tables = '')
    {
        $want = array_filter(array_map('trim', explode(',', (string)$tables)));
        $columns = G::columns(Yii::$app->db);
        $out = [];
        foreach ($want ?: array_keys($columns) as $t) {
            if (!isset($columns[$t])) {
                $out[] = ['table' => $t, 'error' => 'Bảng không tồn tại hoặc không được phép truy cập'];
                continue;
            }
            $out[] = ['table' => $t, 'desc' => G::TABLES[$t]['desc'], 'columns' => $columns[$t]];
        }
        return $this->fit(['tables' => $out]);
    }

    /** Tài liệu Markdown (tải lên Knowledge của GPT) */
    public function actionDocs()
    {
        Yii::$app->response->format = Response::FORMAT_RAW;
        Yii::$app->response->headers->set('Content-Type', 'text/markdown; charset=UTF-8');
        return G::markdown(Yii::$app->db);
    }

    public function actionReports()
    {
        return ['today' => date('Y-m-d'), 'reports' => G::reportList()];
    }

    /** Chạy mẫu báo cáo có sẵn */
    public function actionReport($key = '', $from = null, $to = null)
    {
        if (!isset(G::REPORTS[$key])) {
            throw new HttpException(404, 'Không có mẫu báo cáo "' . $key . '". Các key: ' . implode(', ', array_keys(G::REPORTS)));
        }
        $from = $this->dateParam($from, date('Y-m-01'), 'from');
        $to = $this->dateParam($to, date('Y-m-d'), 'to');
        if ($from > $to) {
            throw new HttpException(400, 'from phải ≤ to');
        }
        [$title, $desc, $sql] = G::REPORTS[$key];
        // Chỉ bind tham số có trong câu (báo cáo "hiện tại" không dùng kỳ)
        $params = array_filter([':from' => $from, ':to' => $to], function ($k) use ($sql) { return strpos($sql, $k) !== false; }, ARRAY_FILTER_USE_KEY);
        $res = $this->runSql(trim($sql), $params, 'REPORT ' . $key . " {$from}..{$to}");
        return ['report' => $key, 'title' => $title, 'desc' => $desc, 'from' => $from, 'to' => $to] + $res;
    }

    /** Câu SELECT do GPT tự viết */
    public function actionQuery()
    {
        $req = Yii::$app->request;
        if (!$req->isPost) {
            throw new HttpException(405, 'Dùng POST với JSON {"sql": "SELECT ..."}');
        }
        $sql = trim((string)$req->post('sql', ''));
        if ($err = G::validateSql($sql, G::guard(Yii::$app->db))) {
            $this->audit("REJECT {$err} | " . $this->oneLine($sql));
            throw new HttpException(400, $err);
        }
        return $this->runSql(rtrim($sql, "; \t\n\r"), [], 'QUERY');
    }

    /** Sơ đồ OpenAPI 3.1 để dán / import vào phần Actions của Custom GPT (công khai, không chứa dữ liệu) */
    public function actionOpenapi()
    {
        $base = rtrim(Yii::$app->request->hostInfo . Yii::$app->request->baseUrl, '/');
        // Server thật chạy sau proxy / SSL có thể thấy http:// — ChatGPT chỉ chấp nhận https
        if (!preg_match('#^https?://(localhost|127\.0\.0\.1)(:\d+)?#', $base)) {
            $base = preg_replace('#^http://#', 'https://', $base);
        }
        $err = ['$ref' => '#/components/responses/Error'];
        $period = [
            ['name' => 'from', 'in' => 'query', 'required' => false, 'schema' => ['type' => 'string', 'format' => 'date'], 'description' => 'Ngày bắt đầu YYYY-MM-DD (mặc định ngày 1 tháng này)'],
            ['name' => 'to', 'in' => 'query', 'required' => false, 'schema' => ['type' => 'string', 'format' => 'date'], 'description' => 'Ngày kết thúc YYYY-MM-DD, tính cả ngày này (mặc định hôm nay)'],
        ];
        $table = ['type' => 'object', 'additionalProperties' => true, 'description' => 'columns = tên cột, rows = mảng các dòng (mỗi dòng là mảng giá trị theo thứ tự columns)',
            'properties' => [
                'columns' => ['type' => 'array', 'items' => ['type' => 'string']],
                'rows' => ['type' => 'array', 'items' => ['type' => 'array', 'items' => (object)[]]],
                'rowCount' => ['type' => 'integer'], 'truncated' => ['type' => 'boolean'], 'elapsedMs' => ['type' => 'integer'],
            ]];
        $obj = ['type' => 'object', 'additionalProperties' => true];
        $ok = function ($schema, $desc = 'OK') {
            return ['description' => $desc, 'content' => ['application/json' => ['schema' => $schema]]];
        };
        return [
            'openapi' => '3.1.0',
            'info' => ['title' => '1Kho – API báo cáo chỉ đọc', 'version' => '1.0.0',
                'description' => 'Xem số liệu kinh doanh của 1Kho. Chỉ đọc: chỉ chạy câu SELECT, mọi lệnh ghi bị từ chối. Xác thực HTTP Basic bằng tài khoản admin.'],
            'servers' => [['url' => $base]],
            'paths' => [
                '/gpt/guide' => ['get' => ['operationId' => 'getGuide', 'summary' => 'Tài liệu hệ thống: bối cảnh, quy tắc SQL, danh sách bảng, quan hệ, mẫu báo cáo. Gọi đầu tiên trong mỗi cuộc trò chuyện.',
                    'responses' => ['200' => $ok($obj), '401' => $err]]],
                '/gpt/columns' => ['get' => ['operationId' => 'getColumns', 'summary' => 'Kiểu dữ liệu và ý nghĩa từng cột của các bảng (gọi trước khi tự viết SQL).',
                    'parameters' => [['name' => 'tables', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'string'], 'description' => 'Tên bảng, cách nhau dấu phẩy. VD: dealer_order,dealer']],
                    'responses' => ['200' => $ok($obj), '401' => $err]]],
                '/gpt/reports' => ['get' => ['operationId' => 'listReports', 'summary' => 'Danh sách mẫu báo cáo có sẵn.',
                    'responses' => ['200' => $ok($obj), '401' => $err]]],
                '/gpt/report' => ['get' => ['operationId' => 'runReport', 'summary' => 'Chạy một mẫu báo cáo có sẵn theo kỳ.',
                    'parameters' => array_merge([['name' => 'key', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'string', 'enum' => array_keys(G::REPORTS)], 'description' => 'Mã mẫu báo cáo']], $period),
                    'responses' => ['200' => $ok($table), '400' => $err, '401' => $err, '404' => $err]]],
                '/gpt/query' => ['post' => ['operationId' => 'runQuery', 'summary' => 'Chạy một câu SELECT tự viết (MariaDB). Chỉ SELECT / WITH, tối đa ' . G::MAX_ROWS . ' dòng.',
                    'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => ['type' => 'object', 'required' => ['sql'],
                        'properties' => ['sql' => ['type' => 'string', 'description' => 'Một câu SELECT, không comment, không dấu ; giữa câu']]]]]],
                    'responses' => ['200' => $ok($table), '400' => $err, '401' => $err]]],
            ],
            'components' => [
                'securitySchemes' => ['basicAuth' => ['type' => 'http', 'scheme' => 'basic']],
                'responses' => ['Error' => ['description' => 'Lỗi (message cho biết lý do — sửa câu SQL rồi thử lại)',
                    'content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['message' => ['type' => 'string']]]]]]],
                'schemas' => (object)[],
            ],
            'security' => [['basicAuth' => []]],
        ];
    }

    // ------------------------------------------------------------------

    /** Chạy câu SELECT trên kết nối chỉ đọc, giới hạn số dòng / dung lượng, ghi nhật ký */
    private function runSql($sql, array $params, $tag)
    {
        $t = microtime(true);
        $columns = [];
        $rows = [];
        $truncated = false;
        try {
            $reader = $this->db()->createCommand($sql, $params)->query();
            foreach ($reader as $row) {
                if (count($rows) >= G::MAX_ROWS) {
                    $truncated = true;
                    break;
                }
                if (!$columns) {
                    $columns = array_keys($row);
                }
                $rows[] = array_map([$this, 'cast'], array_values($row));
            }
            $reader->close();
        } catch (\yii\db\Exception $e) {
            $msg = $e->errorInfo[2] ?? $e->getMessage();
            $this->audit("ERROR {$tag} | {$msg} | " . $this->oneLine($sql));
            throw new HttpException(400, 'Lỗi SQL: ' . $msg);
        }
        $res = ['columns' => $columns, 'rows' => $rows, 'rowCount' => count($rows), 'truncated' => $truncated];
        $res = $this->fit($res);
        $res['elapsedMs'] = (int)round((microtime(true) - $t) * 1000);
        if ($res['truncated']) {
            $res['note'] = 'Kết quả bị cắt bớt — hãy GROUP BY / SUM / LIMIT để thu gọn.';
        }
        $this->audit("OK {$tag} rows={$res['rowCount']}" . ($res['truncated'] ? ' (cắt)' : '') . " {$res['elapsedMs']}ms | " . $this->oneLine($sql));
        return $res;
    }

    /** Cắt bớt dòng để phản hồi không vượt giới hạn dung lượng của GPT Actions */
    private function fit(array $res)
    {
        $list = isset($res['rows']) ? 'rows' : (isset($res['tables']) ? 'tables' : null);
        while ($list && count($res[$list]) > 1 && strlen(json_encode($res, JSON_UNESCAPED_UNICODE)) > self::MAX_BYTES) {
            $res[$list] = array_slice($res[$list], 0, (int)floor(count($res[$list]) * 0.8));
            $res['truncated'] = true;
            if ($list === 'rows') {
                $res['rowCount'] = count($res['rows']);
            }
        }
        return $res;
    }

    /** Chuỗi số từ PDO → số (giữ nguyên mã có số 0 đầu như SĐT) */
    private function cast($v)
    {
        if (is_string($v) && preg_match('/^-?(0|[1-9]\d{0,15})(\.\d+)?$/', $v)) {
            return strpos($v, '.') === false ? (int)$v : (float)$v;
        }
        return $v;
    }

    private function dateParam($v, $default, $name)
    {
        if ($v === null || $v === '') {
            return $default;
        }
        $d = \DateTime::createFromFormat('!Y-m-d', $v);
        if (!$d || $d->format('Y-m-d') !== $v) {
            throw new HttpException(400, "Tham số {$name} phải dạng YYYY-MM-DD");
        }
        return $v;
    }

    private function oneLine($s)
    {
        return mb_substr(preg_replace('/\s+/', ' ', $s), 0, 4000);
    }

    private function audit($msg)
    {
        $line = date('Y-m-d H:i:s') . ' ' . Yii::$app->request->userIP . ' ' . ($this->who ?: '-') . ' ' . $msg . "\n";
        @file_put_contents(Yii::getAlias('@runtime/logs/gpt-query.log'), $line, FILE_APPEND | LOCK_EX);
    }
}
