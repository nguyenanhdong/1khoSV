<?php
/** Kiểm thử chức năng Đợt 1 trên DB bản sao: php tests/dot-1/features.php <url CMS> <url web> <id khách hàng> */
[, $cms, $web, $customer] = $argv;
$n = 0; $bad = 0;
function req($url, $as = null, $post = null, $extra = [])
{
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_HTTPHEADER => preg_grep('/^Origin:/i', $extra) ? $extra : array_merge($extra, ['Origin: ' . preg_replace('~^(https?://[^/]+).*~', '$1', $url)]), CURLOPT_FOLLOWLOCATION => $post === null && strpos($url, "/product/detail") !== false, CURLOPT_COOKIE => $as === null ? '' : 'as=' . rawurlencode($as)]);
    $post === null || curl_setopt($c, CURLOPT_POSTFIELDS, http_build_query($post));
    $raw = curl_exec($c);
    $h = curl_getinfo($c, CURLINFO_HEADER_SIZE);
    return ['code' => curl_getinfo($c, CURLINFO_RESPONSE_CODE), 'head' => substr($raw, 0, $h), 'body' => substr($raw, $h), 'json' => json_decode(substr($raw, $h), true)];
}
function ok($label, $cond, $info = '')
{
    global $n, $bad;
    $n++;
    $cond || $bad++;
    echo ($cond ? 'ĐẠT  ' : 'SAI  ') . $label . ($cond ? '' : ' :: ' . (is_string($info) ? mb_substr($info, 0, 400) : json_encode($info, JSON_UNESCAPED_UNICODE))) . "\n";
}
$api = function ($op, $data, $as = 'admin') use ($cms) { return req("$cms/agrimac/api", $as, ['op' => $op, 'data' => $data]); };
$tag = 'kt' . substr((string)time(), -6);

// ---- B2 tài khoản
$u = ['name' => 'Nguyễn Trường Đức', 'phone' => '0901234567', 'role' => 'assembly', 'active' => '1'];
$r = $api('user.create', $u + ['username' => 'co cach', 'email' => 'a@b.vn', 'password' => 'matkhau123', 'password2' => 'matkhau123']); ok('B2 chặn username có khoảng trắng', $r['code'] === 422, $r['body']);
$r = $api('user.create', $u + ['username' => "u$tag", 'email' => 'sai-email', 'password' => 'matkhau123', 'password2' => 'matkhau123']); ok('B2 chặn email sai', isset($r['json']['errors']['email']), $r['body']);
$r = $api('user.create', $u + ['username' => "u$tag", 'email' => "$tag@b.vn", 'password' => '123']); ok('B2 chặn mật khẩu yếu', isset($r['json']['errors']['password']), $r['body']);
$r = $api('user.create', $u + ['username' => "u$tag", 'email' => "$tag@b.vn", 'password' => 'matkhau123', 'password2' => 'matkhau123']); ok('B2 tạo tài khoản hợp lệ', $r['code'] === 200, $r['body']);

// ---- D1 sản phẩm
$cats = req("$cms/agrimac/products", 'admin')['body'];
preg_match('/\?(?:cat|category)=(\d+)/', $cats, $m);
$p = ['name' => "Máy cày Đặc Biệt $tag", 'catId' => getenv('CAT') ?: '3', 'price' => '1000000', 'cost' => '900000', 'qty' => '5', 'unit' => 'cái', 'webSent' => '1', 'webShow' => '0'];
$r = $api('product.save', $p); ok('D1 tạo sản phẩm mới', $r['code'] === 200, $r['body']);
$find = function ($name) { return db("select * from product where name=" . "'" . addslashes($name) . "' order by id desc limit 1"); };
$row = $find($p['name']);
ok('D1 mặc định Tắt hiển thị web', $row && (int)$row['status'] === 0, $row);
ok('D1 alias tự sinh', $row && $row['slug'] === 'may-cay-dac-biet-' . strtolower($tag), $row['slug'] ?? '');
ok('D1 sản phẩm Tắt không xem được trên web', req("$web/product/detail?id={$row['id']}")['code'] === 404);
$r = $api('product.save', ['id' => $row['code'], 'webShow' => '1'] + $p); ok('D1 chặn bật khi thiếu dữ liệu', isset($r['json']['errors']['webShow']), $r['body']);
$full = ['id' => $row['code'], 'webShow' => '1', 'brand' => 'Kubota', 'model' => 'L3408', 'imageAlt' => 'Máy cày </script><b>', 'description' => '<p>Mô tả riêng của máy</p>', 'images' => '/uploads/images/product/a.png'] + $p;
$r = $api('product.save', $full); ok('D1 bật khi đủ dữ liệu', $r['code'] === 200, $r['body']);
$row = $find($p['name']); ok('D1 đã ghi ngày đăng', !empty($row['published_at']));
$r = $api('product.save', ['slug' => 'alias-khac'] + $full); ok('D1 khoá alias sau khi đăng', isset($r['json']['errors']['slug']), $r['body']);
$r = $api('product.save', ['name' => "$tag khác", 'slug' => $row['slug']] + $p); ok('D1 chặn alias trùng', isset($r['json']['errors']['slug']), $r['body']);

// ---- C4 trang sản phẩm
$b = req("$web/product/detail?id={$row['id']}")['body'];
preg_match('/<title>([^<]*)/', $b, $t); ok('C4 title ≤60 ký tự, có | 1Kho', mb_strlen(html_entity_decode($t[1])) <= 60 && strpos($t[1], '| 1Kho'), $t[1]);
preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $b, $ld); $types = array_column(array_map(function ($j) { return json_decode($j, true); }, $ld[1]), null, '@type');
ok('C4 JSON-LD Product + BreadcrumbList', isset($types['Product'], $types['BreadcrumbList']), array_keys($types));
ok('C4 offers đúng giá, không có aggregateRating', ($types['Product']['offers']['price'] ?? 0) === 1000000 && !isset($types['Product']['aggregateRating']), $types['Product'] ?? '');
ok('A6 không có sao / đã bán giả', strpos($b, 'Đã bán') === false && strpos($b, 'product_rating') === false);
ok('C4 đúng một H1', substr_count($b, '<h1') === 1);

// ---- B5 tiếng Việt: lưu → đọc lại → xuất
ok('B5 lưu và đọc lại tên tiếng Việt', $row['name'] === $p['name']);
$name = 'Nguyễn Trường Đức, Ấp Bắc';
$r = req("$web/cart/index", $customer, ['UserDeliveryAddress' => ['fullname' => $name, 'phone' => '0901234567', 'address' => 'Ấp Bắc 🚜', 'province' => 1, 'district' => 1]]);
ok('A8 giỏ hàng: thiếu ô đồng ý thì không lưu', isset($r['json']['errors']['consent']), $r['body']);
$r = $api('user.create', ['name' => $name, 'username' => "v$tag", 'email' => "v$tag@b.vn", 'password' => 'matkhau123', 'password2' => 'matkhau123'] + $u); $e = db("select fullname from employee where username='v$tag'");
ok('B5 "Nguyễn Trường Đức, Ấp Bắc": form → DB', ($e['fullname'] ?? '') === $name, $r['body']);
$page = req("$cms/agrimac/users", 'admin')['body'];
ok('B5 hiển thị lại đúng trên trang', strpos($page, $name) !== false || strpos($page, trim(json_encode($name), '"')) !== false);
$addr = ['fullname' => $name, 'phone' => '0901234567', 'address' => 'Ấp Bắc', 'province' => 1, 'district' => 1];
$r = req("$web/cart/index", $customer, ['UserDeliveryAddress' => $addr, 'consent' => '1']);
$row2 = db('select * from user_delivery_address where user_id=' . (int)$customer . ' and is_save_primary_address=1');
ok('A8 giỏ hàng: đã đồng ý thì lưu, đúng tiếng Việt', !empty($r['json']['success']) && in_array($name, $row2, true), $r['body']);
ok('B5 file xuất kế toán là UTF-8 hợp lệ', mb_check_encoding(req("$cms/agrimac/accounting-export", 'admin')['body'], 'UTF-8'));
$sa = db("select id from employee where username='admin2222'");
$r = $api('user.permission', ['userId' => $sa['id'], 'role' => 'assembly', 'active' => '1'], 'hai.nv'); ok('B2 Kinh doanh không đổi được quyền', $r['code'] === 403, $r['body']);
$r = $api('user.permission', ['userId' => $sa['id'], 'role' => 'assembly', 'active' => '1']); $e = db('select is_admin from employee where id=' . (int)$sa['id']);
ok('B2 super admin hạ quyền được super admin khác', $r['code'] === 200 && (int)$e['is_admin'] === 0, $r['body']);
ok('B2 tài khoản bị hạ không vào được trang người dùng', req("$cms/agrimac/users?role=admin", 'admin2222')['code'] === 302);

// ---- B3/B4
foreach (['CMS' => "$cms/site/login", 'web' => "$web/"] as $k => $url) {
    $h = req($url)['head'];
    foreach (['X-Content-Type-Options: nosniff', 'X-Frame-Options: DENY', 'Referrer-Policy: strict-origin-when-cross-origin', 'Content-Security-Policy-Report-Only:'] as $want) {
        ok("B3 $k: $want", stripos($h, $want) !== false, $h);
    }
}
$h = req("$cms/api/home", null, ['x' => 1], ['Origin: https://evil.example'])['head']; ok('B4 nguồn lạ không được CORS', stripos($h, 'Access-Control-Allow-Origin') === false, $h);
$h = req("$cms/api/home", null, ['x' => 1], ['Origin: https://1kho.com.vn'])['head']; ok('B4 tên miền 1Kho được CORS', stripos($h, 'Access-Control-Allow-Origin: https://1kho.com.vn') !== false, $h);

// ---- E1
ok('E1 khách: trang chủ lưu đệm', stripos(req("$web/")['head'], 's-maxage') !== false);
ok('E1 đã đăng nhập: không lưu đệm', stripos(req("$web/", $customer)['head'], 'private, no-store') !== false);
ok('E1 giỏ hàng không lưu đệm', stripos(req("$web/cart/index", $customer)['head'], 'private, no-store') !== false);

// ---- các trang cũ vẫn chạy
foreach (['/', '/san-pham', '/san-pham?q=m%C3%A1y', '/category/index-sale', '/lien-he', '/product/shop?id=1'] as $u1) { $c = req($web . $u1)['code']; ok("Web $u1", in_array($c, [200, 404], true) && ($c === 200 || strpos($u1, 'shop')), "$c"); }
foreach (['acc-info', 'favourite', 'seen', 'review', 'await-confirmed', 'confirmed', 'delivering', 'purchase-history'] as $a) { $r = req("$web/info/$a", $customer); ok("Web /info/$a", $r['code'] === 200, $r['code'] . ' ' . strip_tags($r['body'])); }
foreach (['banner/index', 'banner/create', 'banner/update?id=33', 'category/index', 'site-content/index', 'product/index'] as $a) { $r = req("$cms/$a", 'admin'); ok("CMS /$a", $r['code'] === 200, $r['code'] . ' ' . strip_tags($r['body'])); }
ok('A4 banner không còn 01-01-1970', strpos(req("$cms/banner/index", 'admin')['body'], '1970') === false);
echo "\nTổng $n, sai $bad\n";

function db($sql)
{
    static $pdo;
    if (!$pdo) {
        $c = require dirname(__DIR__, 2) . '/common/config/db.php';
        $pdo = new PDO(preg_replace('/dbname=[^;]+/', 'dbname=' . (getenv('DB') ?: '1kho_test'), $c['dsn']) . ';charset=utf8mb4', $c['username'], $c['password']);
    }
    return $pdo->query($sql)->fetch(PDO::FETCH_ASSOC) ?: null;
}
exit($bad ? 1 : 0);
