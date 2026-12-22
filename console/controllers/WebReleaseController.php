<?php

namespace console\controllers;

use Yii;
use yii\console\Controller;
use yii\console\ExitCode;
use yii\db\Query;
use backend\models\Product;

/**
 * Công cụ dữ liệu cho đợt mở web. Mặc định chỉ XEM TRƯỚC, thêm --apply mới ghi. Sao lưu DB trước khi --apply.
 *
 *   php yii web-release/slugs                 Tạo alias cho sản phẩm chưa có
 *   php yii web-release/encoding              Tìm và sửa chữ bị mã hoá UTF-8 hai lần (Ã¡, tÆ°...)
 *   php yii web-release/export <thư mục>      Xuất CSV sản phẩm / chuyên mục để chủ sở hữu đánh dấu giu / bo
 *   php yii web-release/hide <file.csv>       Tắt hiển thị web các sản phẩm ghi "bo" ở cột quyet_dinh
 *   php yii web-release/accounts [a,b,c]      Liệt kê tài khoản đáng ngờ; có danh sách username thì khoá các tài khoản đó
 *   php yii web-release/content               Nạp bản nháp docs/dot-1/noi-dung + bỏ tài khoản ngân hàng mẫu
 */
class WebReleaseController extends Controller
{
    /** @var bool ghi thật */
    public $apply = false;

    /** Giá trị mẫu cần thay */
    const SAMPLE_BANK = 'Nguyễn Văn A';

    public function options($actionID)
    {
        return array_merge(parent::options($actionID), ['apply']);
    }

    public function beforeAction($action)
    {
        // Dùng đúng DB của CMS (console/config/main.php trỏ DB khác)
        Yii::$app->set('db', ['charset' => 'utf8mb4'] + require Yii::getAlias('@common/config/db.php'));
        return parent::beforeAction($action);
    }

    private function done($n, $what)
    {
        $this->stdout(($this->apply ? 'ĐÃ GHI: ' : 'XEM TRƯỚC (thêm --apply để ghi): ') . "$n $what\n");
        return ExitCode::OK;
    }

    public function actionSlugs()
    {
        $used = array_fill_keys((new Query())->select('slug')->from('product')->where(['not', ['slug' => null]])->column(), true);
        $rows = (new Query())->select(['id', 'name'])->from('product')->where(['slug' => null])->orderBy('id')->all();
        $tx = Yii::$app->db->beginTransaction();
        foreach ($rows as $r) {
            $base = Product::makeSlug($r['name']) ?: 'san-pham';
            $slug = $base;
            for ($i = 2; isset($used[$slug]); $i++) {
                $slug = rtrim(substr($base, 0, Product::SLUG_MAX - strlen("-$i")), '-') . "-$i";
            }
            $used[$slug] = true;
            if ($this->apply) {
                Yii::$app->db->createCommand()->update('product', ['slug' => $slug], ['id' => $r['id']])->execute();
            }
        }
        $cats = (new Query())->select(['id', 'name'])->from('category')->where(['slug' => null])->orderBy('id')->all();
        foreach ($this->apply ? $cats : [] as $c) {
            Yii::$app->db->createCommand()->update('category', ['slug' => \backend\models\Category::uniqueSlug($c['name'], $c['id'])], ['id' => $c['id']])->execute();
        }
        $tx->commit();
        return $this->done(count($rows) + count($cats), 'alias sản phẩm và chuyên mục');
    }

    /** Chuỗi bị mã hoá hai lần → chuỗi đúng; null nếu không phải. */
    public static function repair($text)
    {
        if (!preg_match('/[ÃÄÆÂ][\x{0080}-\x{00BF}\x{0152}-\x{2122}]|á[º»]/u', $text)) {
            return null;
        }
        $bytes = '';
        foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) as $ch) {
            $cp = mb_ord($ch, 'UTF-8');
            if ($cp < 256) {
                $bytes .= chr($cp);
                continue;
            }
            $b = @iconv('UTF-8', 'WINDOWS-1252', $ch);
            if ($b === false || strlen($b) !== 1) {
                return null;
            }
            $bytes .= $b;
        }
        return mb_check_encoding($bytes, 'UTF-8') && $bytes !== $text ? $bytes : null;
    }

    public function actionEncoding()
    {
        $db = Yii::$app->db;
        $n = 0;
        foreach ($db->schema->getTableSchemas() as $table) {
            if (count($table->primaryKey) !== 1) {
                continue;
            }
            $pk = $table->primaryKey[0];
            foreach ($table->columns as $col) {
                if ($col->phpType !== 'string' || !preg_match('/char|text/', $col->dbType)) {
                    continue;
                }
                $rows = (new Query())->select([$pk, 'v' => $col->name])->from($table->name)
                    ->where(['or like', new \yii\db\Expression("BINARY [[{$col->name}]]"), ['Ã', 'Ä', 'Æ', 'Â', 'áº', 'á»']])->all();
                foreach ($rows as $r) {
                    $fixed = self::repair($r['v']);
                    if ($fixed === null) {
                        continue;
                    }
                    $n++;
                    $this->stdout("{$table->name}.{$col->name} #{$r[$pk]}: " . mb_substr($r['v'], 0, 60) . ' → ' . mb_substr($fixed, 0, 60) . "\n");
                    if ($this->apply) {
                        $db->createCommand()->update($table->name, [$col->name => $fixed], [$pk => $r[$pk]])->execute();
                    }
                }
            }
        }
        return $this->done($n, 'ô dữ liệu lỗi mã hoá');
    }

    /** Nơi đang tham chiếu tới sản phẩm: [product_id => 'đơn sàn, BOM...'] */
    private static function references()
    {
        $out = [];
        foreach (['order_product' => 'đơn sàn', 'dealer_order_item' => 'đơn đại lý', 'product_bom' => 'BOM', 'warranty' => 'bảo hành', 'crm_lead' => 'khách tiềm năng'] as $table => $label) {
            foreach ((new Query())->select('product_id')->distinct()->from($table)->where(['>', 'product_id', 0])->column() as $id) {
                $out[(int)$id][] = $label;
            }
        }
        return $out;
    }

    public function actionExport($dir)
    {
        $refs = self::references();
        $cats = (new Query())->select(['id', 'name', 'parent_id'])->from('category')->where(['is_delete' => 0])->indexBy('id')->all();
        $count = [];
        $fh = fopen($dir . '/san-pham-can-duyet.csv', 'w');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, ['ma', 'ten', 'chuyen_muc', 'gia', 'ton', 'dang_hien_web', 'nghi_tu_sinh', 'dang_duoc_dung_o', 'quyet_dinh']);
        $n = 0;
        foreach ((new Query())->from('product')->where(['is_delete' => 0])->orderBy('id')->each(500) as $p) {
            $count[$p['category_id']] = ($count[$p['category_id']] ?? 0) + 1;
            $generated = preg_match('/sử dụng công nghệ mới( \d+)?$/u', $p['name']) || in_array(mb_strtolower($p['name']), ['demo', 'test'], true);
            fputcsv($fh, [$p['code'], $p['name'], $cats[$p['category_id']]['name'] ?? '', $p['price'], $p['quantity_in_stock'], $p['status'] ? 'co' : 'khong',
                $generated ? 'co' : '', implode(', ', $refs[(int)$p['id']] ?? []), '']);
            $n += $generated ? 1 : 0;
        }
        fclose($fh);
        $fh = fopen($dir . '/chuyen-muc-can-duyet.csv', 'w');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, ['id', 'ten', 'chuyen_muc_cha', 'so_san_pham', 'nghi_ten_mau', 'quyet_dinh']);
        foreach ($cats as $c) {
            $parent = $cats[$c['parent_id']]['name'] ?? '';
            $sample = ($parent !== '' && preg_match('/^' . preg_quote($parent, '/') . ' \d+$/u', $c['name'])) || $c['name'] === 'test';
            fputcsv($fh, [$c['id'], $c['name'], $parent, $count[$c['id']] ?? 0, $sample ? 'co' : '', '']);
        }
        fclose($fh);
        $this->stdout("Đã xuất vào $dir. Sản phẩm nghi tự sinh: $n. Điền cột quyet_dinh: giu / bo.\n");
        return ExitCode::OK;
    }

    public function actionHide($file)
    {
        $refs = self::references();
        $fh = fopen($file, 'r');
        $head = fgetcsv($fh);
        $head[0] = preg_replace('/^\xEF\xBB\xBF/', '', $head[0]);
        $ids = [];
        $kept = 0;
        while (($row = fgetcsv($fh)) !== false) {
            $r = array_combine($head, $row);
            if (!in_array(mb_strtolower(trim($r['quyet_dinh'])), ['bo', 'bỏ'], true)) {
                continue;
            }
            $id = (int)(new Query())->select('id')->from('product')->where(['code' => $r['ma'], 'is_delete' => 0])->scalar();
            if ($id && !empty($refs[$id])) {
                $kept++;
                $this->stdout("Giữ nguyên {$r['ma']} {$r['ten']}: đang dùng ở " . implode(', ', $refs[$id]) . "\n");
            } elseif ($id) {
                $ids[] = $id;
            }
        }
        fclose($fh);
        if ($this->apply) {
            foreach (array_chunk($ids, 1000) as $chunk) {
                Yii::$app->db->createCommand()->update('product', ['status' => 0], ['id' => $chunk])->execute();
            }
        }
        $this->stdout("Còn tham chiếu nên không ẩn: $kept\n");
        return $this->done(count($ids), 'sản phẩm tắt hiển thị web (không xoá)');
    }

    public function actionAccounts($usernames = '')
    {
        if ($usernames === '') {
            foreach ((new Query())->from('employee')->orderBy('id')->all() as $e) {
                $why = array_filter([
                    preg_match('/^[A-Za-z0-9._]{3,30}$/', $e['username']) ? '' : 'username sai',
                    filter_var($e['email'], FILTER_VALIDATE_EMAIL) ? '' : 'email sai/trống',
                    preg_match('/test|^a+$|trang$/i', $e['username'] . ' ' . $e['fullname']) ? 'có vẻ tài khoản thử' : '',
                ]);
                $this->stdout(sprintf("#%d [%s]%s %s — %s\n", $e['id'], $e['username'], $e['is_admin'] ? ' SUPER ADMIN' : '', $e['is_active'] ? 'đang mở' : 'đã khoá', implode(', ', $why) ?: 'ổn'));
            }
            return ExitCode::OK;
        }
        $where = ['username' => explode(',', $usernames), 'is_active' => 1];
        $n = (int)(new Query())->from('employee')->where($where)->count();
        if (!(new Query())->from('employee')->where(['is_admin' => 1, 'is_active' => 1])->andWhere(['not in', 'username', $where['username']])->exists()) {
            $this->stderr("Dừng: phải còn ít nhất một super admin đang mở.\n");
            return ExitCode::UNSPECIFIED_ERROR;
        }
        if ($this->apply) {
            Yii::$app->db->createCommand()->update('employee', ['is_active' => 0], $where)->execute();
        }
        return $this->done($n, 'tài khoản bị khoá');
    }

    /** Tắt xác thực hai lớp khi nhân viên mất điện thoại */
    public function actionReset2fa($username)
    {
        $where = ['and', ['username' => $username], ['not', ['totp_secret' => null]]];
        $n = (int)(new Query())->from('employee')->where($where)->count();
        if ($this->apply) {
            Yii::$app->db->createCommand()->update('employee', ['totp_secret' => null], $where)->execute();
        }
        return $this->done($n, 'tài khoản được tắt xác thực hai lớp');
    }

    public function actionContent()
    {
        $db = Yii::$app->db;
        $n = 0;
        foreach (glob(Yii::getAlias('@console/../docs/dot-1/noi-dung/*.html')) as $file) {
            $key = basename($file, '.html');
            $old = (string)(new Query())->select('value')->from('config')->where(['key' => $key])->scalar();
            // Không ghi đè nội dung chủ sở hữu đã tự soạn
            $copied = preg_match('/MyClip|Viettel|Tiki|MoMo|M_Service/iu', $old) || mb_strlen(trim(strip_tags($old))) < 20;
            $this->stdout("$key: " . ($copied ? 'thay bằng bản nháp' : 'giữ nguyên (nội dung riêng)') . "\n");
            if ($copied) {
                $n++;
                if ($this->apply) {
                    $db->createCommand()->update('config', ['value' => file_get_contents($file)], ['key' => $key])->execute();
                }
            }
        }
        $bank = json_decode((string)(new Query())->select('value')->from('config')->where(['key' => 'BANK_PAYMENT'])->scalar(), true);
        if (($bank['ten_tk'] ?? '') === self::SAMPLE_BANK) {
            $this->stdout("BANK_PAYMENT: xoá tài khoản mẫu\n");
            $n++;
            if ($this->apply) {
                $db->createCommand()->update('config', ['value' => json_encode(['ten_bank' => '', 'stk' => '', 'ten_tk' => ''])], ['key' => 'BANK_PAYMENT'])->execute();
            }
        }
        return $this->done($n, 'mục nội dung');
    }

    /** Thứ tự giống thứ tự cascade của layout cũ */
    const CSS_FILES = ['css/layout.css', 'css/styles.css', 'css/main.css', 'css/sweetalert.css', 'css/slick-theme.css', 'css/slick.css', 'js/toastr/toastr.min.css', 'css/site.css', 'css/icons.css'];
    /** Class do Yii sinh ra lúc chạy, không có sẵn trong view */
    const CSS_KEEP = ['breadcrumb', 'active', 'form-group', 'has-error', 'has-success', 'help-block', 'help-block-error', 'required', 'control-label', 'form-control', 'pagination', 'prev', 'next', 'disabled', 'first', 'last'];

    /** Gộp, bỏ phần không dùng và nén CSS của web → frontend/web/css/app.min.css */
    public function actionCss()
    {
        $web = Yii::getAlias('@frontend/web');
        $text = implode(' ', self::CSS_KEEP);
        $files = array_merge(
            \yii\helpers\FileHelper::findFiles(Yii::getAlias('@frontend/views'), ['only' => ['*.php']]),
            \yii\helpers\FileHelper::findFiles(Yii::getAlias('@frontend/controllers'), ['only' => ['*.php']]),
            array_map(function ($f) use ($web) { return "$web/js/$f"; }, ['script.js', 'lead.js', 'search.js', 'consent.js', 'bootstrap.min.js', 'sweetalert2.js', 'slick.min.js', 'toastr/toastr.min.js'])
        );
        foreach ($files as $f) {
            $text .= ' ' . file_get_contents($f);
        }
        preg_match_all('/[A-Za-z0-9_-]+/', $text, $m);
        $words = array_flip($m[0]);
        $out = '';
        $before = 0;
        foreach (self::CSS_FILES as $f) {
            $css = file_get_contents("$web/$f");
            $before += strlen($css);
            // url() tương đối → tuyệt đối vì file gộp nằm ở /css
            $dir = '/' . dirname($f) . '/';
            $css = preg_replace_callback('/url\(\s*(["\']?)(?!data:|https?:|\/|#)([^"\')]+)\1\s*\)/', function ($u) use ($dir) {
                $path = $dir . $u[2];
                while (preg_match('#[^/]+/\.\./#', $path)) {
                    $path = preg_replace('#[^/]+/\.\./#', '', $path, 1);
                }
                return 'url(' . $path . ')';
            }, $css);
            $out .= $this->purge(preg_replace('#/\*.*?\*/#s', '', $css), $words, $f === 'css/icons.css');
        }
        // Font của theme cũ và Font Awesome không còn dùng; chữ của web lấy từ Google Fonts (layouts/main.php)
        $out = preg_replace_callback('/@font-face\{[^}]*\}/', function ($m) {
            return strpos($m[0], '/webfonts/slick') === false ? '' : $m[0];
        }, $out);
        file_put_contents("$web/css/app.min.css", $out);
        $this->stdout(sprintf("%d KB -> %d KB (gzip %d KB)\n", $before / 1024, strlen($out) / 1024, strlen(gzencode($out, 9)) / 1024));
        return ExitCode::OK;
    }

    /** Giữ selector khi mọi class / id của nó xuất hiện trong mã nguồn web */
    private function purge($css, array $words, $keepIcons)
    {
        $out = '';
        $len = strlen($css);
        $i = 0;
        while ($i < $len) {
            // Đọc phần đầu tới { hoặc ; (bỏ qua chuỗi và ngoặc)
            $start = $i;
            for ($q = '', $p = 0; $i < $len; $i++) {
                $c = $css[$i];
                if ($q !== '') {
                    if ($c === '\\') { $i++; } elseif ($c === $q) { $q = ''; }
                } elseif ($c === '"' || $c === "'") {
                    $q = $c;
                } elseif ($c === '(') { $p++; } elseif ($c === ')') { $p--; } elseif ($p <= 0 && ($c === '{' || $c === ';' || $c === '}')) {
                    break;
                }
            }
            if ($i >= $len) {
                break;
            }
            $head = trim(preg_replace('/\s+/', ' ', substr($css, $start, $i - $start)));
            if ($css[$i++] !== '{') {
                continue; // @import, @charset, dấu } thừa
            }
            $start = $i;
            for ($depth = 1, $q = ''; $i < $len && $depth > 0; $i++) {
                $c = $css[$i];
                if ($q !== '') {
                    if ($c === '\\') { $i++; } elseif ($c === $q) { $q = ''; }
                } elseif ($c === '"' || $c === "'") { $q = $c; } elseif ($c === '{') { $depth++; } elseif ($c === '}') { $depth--; }
            }
            $body = substr($css, $start, $i - $start - 1);
            if (preg_match('/^@(media|supports|layer)/i', $head)) {
                $inner = $this->purge($body, $words, $keepIcons);
                $out .= $inner === '' ? '' : $head . '{' . $inner . '}';
            } elseif (preg_match('/^@(-\w+-)?keyframes\s+([\w-]+)/i', $head, $k)) {
                $out .= isset($words[$k[2]]) || strpos($css, $k[2]) !== false ? $head . '{' . $this->minify($body) . '}' : '';
            } elseif ($head !== '' && $head[0] === '@') {
                $out .= $head . '{' . $this->minify($body) . '}';
            } else {
                $kept = array_filter(preg_split('/,(?![^(\[]*[)\]])/', $head), function ($s) use ($words, $keepIcons) {
                    $s = preg_replace(['/\[[^\]]*\]/', '/:not\([^)]*\)/', '/\\\\(.)/'], ['', '', '$1'], $s);
                    preg_match_all('/[.#]([A-Za-z_-][\w-]*)/', $s, $m);
                    foreach ($m[1] as $name) {
                        if (!isset($words[$name]) || (!$keepIcons && preg_match('/^fa[bdlrs]?$|^fa-/', $name) && preg_match('/^\s*\.fa[\w-]*(:+\w+)?\s*$/', $s))) {
                            return false;
                        }
                    }
                    return true;
                });
                $body = $this->minify($body);
                $out .= $kept && $body !== '' ? implode(',', array_map('trim', $kept)) . '{' . $body . '}' : '';
            }
        }
        return $out;
    }

    private function minify($body)
    {
        // Không đụng vào chuỗi (content, data:...)
        $parts = preg_split('/("(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'|url\([^)]*\))/', $body, -1, PREG_SPLIT_DELIM_CAPTURE);
        foreach ($parts as $n => $p) {
            if ($n % 2 === 0) {
                $parts[$n] = preg_replace(['/\s+/', '/\s*([;{}])\s*/', '/:\s+/', '/;+/'], [' ', '$1', ':', ';'], $p);
            }
        }
        return trim(implode('', $parts), " ;");
    }
}
