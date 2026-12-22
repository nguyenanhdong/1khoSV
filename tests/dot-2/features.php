<?php
/** Kiểm thử đợt 2 trên DB bản sao: php tests/dot-2/features.php <url CMS> <url web>   (máy chủ thử: tests/dot-1/router.php) */
[, $cms, $web] = $argv;
$n = 0; $bad = 0;
function req($url, $as = null, $post = null, $origin = true)
{
    $c = curl_init($url);
    $h = $origin === true ? ['Origin: ' . preg_replace('~^(https?://[^/]+).*~', '$1', $url)] : ($origin ? ["Origin: $origin"] : []);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_COOKIE => $as === null ? '' : 'as=' . rawurlencode($as)]);
    $post === null || curl_setopt($c, CURLOPT_POSTFIELDS, $post);
    $raw = curl_exec($c);
    $s = curl_getinfo($c, CURLINFO_HEADER_SIZE);
    return ['code' => curl_getinfo($c, CURLINFO_RESPONSE_CODE), 'to' => curl_getinfo($c, CURLINFO_REDIRECT_URL), 'body' => substr($raw, $s), 'json' => json_decode(substr($raw, $s), true)];
}
function ok($label, $cond, $info = '')
{
    global $n, $bad;
    $n++;
    $cond || $bad++;
    echo ($cond ? 'ĐẠT  ' : 'SAI  ') . $label . ($cond ? '' : ' :: ' . mb_substr(is_string($info) ? trim(preg_replace('/\s+/', ' ', strip_tags($info))) : json_encode($info, JSON_UNESCAPED_UNICODE), 0, 300)) . "\n";
}
$pdo = new PDO('mysql:host=127.0.0.1;port=3308;dbname=' . (getenv('DB') ?: '1kho_test') . ';charset=utf8mb4', 'root', getenv('DB_PASS') ?: '');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$one = function ($sql) use ($pdo) { return $pdo->query($sql)->fetch(PDO::FETCH_ASSOC) ?: null; };
$api = function ($op, $d, $as = 'admin') use ($cms) { return req("$cms/agrimac/api", $as, http_build_query(['op' => $op, 'data' => $d])); };
$tag = 'd2' . substr((string)time(), -6);

// C7 đường dẫn
$p = $one("select id,slug,name from product where status=1 and is_delete=0 and quantity_in_stock>0 and slug is not null order by id limit 1");
$r = req("$web/product/detail?id={$p['id']}&utm_source=x"); ok('C7 URL cũ sản phẩm → 301, giữ UTM', $r['code'] === 301 && substr($r['to'], -strlen("/san-pham/{$p['slug']}?utm_source=x")) === "/san-pham/{$p['slug']}?utm_source=x", $r);
$r = req("$web/san-pham/{$p['slug']}"); ok('C7 URL mới sản phẩm 200', $r['code'] === 200, $r['body']);
ok('C7 canonical là URL mới', strpos($r['body'], "/san-pham/{$p['slug']}\" rel=\"canonical\"") !== false || preg_match('#<link[^>]+/san-pham/' . $p['slug'] . '"[^>]*canonical|canonical[^>]+/san-pham/#', $r['body']));
ok('C7 alias lạ → 404', req("$web/san-pham/khong-co-that")['code'] === 404);
$c = $one("select k.id,k.slug,k.parent_id,p.slug ps from category k join category p on p.id=k.parent_id where k.is_delete=0 and k.status=1 and p.status=1 and p.is_delete=0 limit 1");
$r = req("$web/category/index?cate_parent_id={$c['parent_id']}&cate_child_id={$c['id']}"); ok('C7 URL cũ chuyên mục con → 301', $r['code'] === 301 && strpos($r['to'], "/danh-muc/{$c['slug']}"), $r);
foreach ([$c['slug'], $c['ps']] as $s) { $r = req("$web/danh-muc/$s"); ok("C7 /danh-muc/$s 200", $r['code'] === 200, $r['body']); }
ok('C2 sitemap dùng URL mới', strpos(req("$web/sitemap-products-1.xml")['body'], '/san-pham/') !== false);
ok('C8 trang chủ có Organization + SearchAction', ($h = req("$web/")) && strpos($h['body'], '"Organization"') && strpos($h['body'], 'SearchAction'), $h['body']);

// D1/D7 sản phẩm mới: thông số, hỏi đáp, "Liên hệ"
$new = ['name' => "Máy kéo $tag", 'catId' => $c['id'], 'price' => '87654321', 'cost' => '1', 'unit' => 'Cái', 'webSent' => 1, 'webShow' => 1, 'brand' => 'Kubota', 'model' => "MX$tag", 'imageAlt' => 'x', 'description' => 'Mô tả riêng', 'images' => ['/uploads/images/product/a.png'], 'priceContact' => 1, 'specTable' => "Công suất | 34 HP\nHệ dẫn động | 4WD", 'faq' => 'Dùng dầu gì? | Dầu <b>diesel</b>'];
$r = $api('product.save', ['specTable' => 'sai dạng'] + $new); ok('D1 bảng thông số sai dạng bị chặn', isset($r['json']['errors']['specTable']), $r['body']);
$r = $api('product.save', $new); ok('D1 lưu sản phẩm đủ trường', $r['code'] === 200, $r['body']);
$row = $one("select * from product where name='Máy kéo $tag'"); $pdo->exec("update product set quantity_in_stock=5 where id={$row['id']}");
$r = req("$web/san-pham/{$row['slug']}"); ok('D1 hiện thông số và hỏi đáp', strpos($r['body'], '34 HP') && strpos($r['body'], 'Dùng dầu gì?') && !strpos($r['body'], '<b>diesel'), $r['body']);
ok('D7 "Liên hệ": không lộ giá, không có nút mua', !preg_match('/87.?654.?321/', $r['body']) && strpos($r['body'], '>Liên hệ</span>') && !strpos($r['body'], 'id="buy_now"') && strpos($r['body'], 'data-lead-open'));
ok('D7 không thêm được vào giỏ', trim(req("$web/cart/add-cart", '17', http_build_query(['productId' => $row['id'], 'productQty' => 1]))['body']) === '0');
foreach (["MX$tag", "may keo $tag", 'mo ta rieng'] as $q) { ok("C10 tìm \"$q\"", strpos(req("$web/tim-kiem?q=" . rawurlencode($q))['body'], $row['slug']) !== false); }

// F1 form báo giá
$sale = $one("select count(*) n from crm_lead")['n'];
$lead = ['name' => 'Khách thử', 'phone' => '0987' . substr((string)time(), -6), 'province' => $one('select province_name v from province limit 1')['v'], 'note' => 'Cần tư vấn', 'product_id' => $row['id'], 'consent' => '1', 'url' => '/san-pham/x?utm_source=fb'];
$send = function ($d) use ($web) { return req("$web/lead/create", null, http_build_query($d)); };
ok('F1 bẫy bot không tạo lead', $send(['website' => 'spam'] + $lead)['json']['status'] && $one("select count(*) n from crm_lead")['n'] === $sale);
ok('F1 thiếu đồng ý bị chặn', $send(['consent' => ''] + $lead)['json']['status'] === false);
ok('F1 số điện thoại sai bị chặn', isset($send(['phone' => '123'] + $lead)['json']['errors']['phone']));
$r = $send($lead); $l = $one("select * from crm_lead where phone='{$lead['phone']}'"); $note = $l ? $one("select content from crm_lead_note where lead_id={$l['id']}") : null;
ok('F1 tạo đúng một lead đủ trường', $r['json']['status'] && $l && $l['source'] === 'web' && $l['province'] === $lead['province'] && $l['product_id'] == $row['id'] && $l['source_url'] === $lead['url'] && $l['sale_id'] > 0 && strpos($note['content'], 'Cần tư vấn'), [$r['body'], $l]);
ok('F1 giá ẩn không ghi vào lead', $l['expected_value'] == 0);
$send($lead); ok('F1 gửi lại không tạo trùng', $one("select count(*) n from crm_lead where phone='{$lead['phone']}'")['n'] == 1);
for ($i = 0; $i < 5; $i++) { $r = $send(['phone' => '09000000' . (10 + $i)] + $lead); } ok('F1 giới hạn tần suất', $r['json']['status'] === false, $r['body']);
ok('F1 lead hiện trong CRM', strpos(req("$cms/agrimac/crm", 'admin')['body'], $lead['phone']) !== false);

// F6 tra cứu bảo hành
$w = $one("select * from warranty where activated_at is not null limit 1");
$r = req("$web/tra-cuu-bao-hanh", null, http_build_query(['serial' => ' ' . strtolower($w['serial'])]));
ok('F6 tra đúng serial', strpos($r['body'], 'bảo hành</strong>') !== false && strpos($r['body'], date('d/m/Y', strtotime($w['expires_at']))) !== false, $r['body']);
ok('F6 không lộ thông tin khách', $w['customer_phone'] && strpos($r['body'], $w['customer_phone']) === false && strpos($r['body'], $w['customer_name']) === false);
for ($i = 0; $i < 11; $i++) { $r = req("$web/tra-cuu-bao-hanh", null, 'serial=SP99999-AAAA'); } ok('F6 giới hạn tần suất', strpos($r['body'], 'quá nhiều lần') !== false, $r['body']);

// B8 CSRF
foreach ([['CMS', "$cms/agrimac/api"], ['web', "$web/lead/create"]] as [$k, $u]) {
    ok("B8 $k chặn POST từ trang khác", req($u, 'admin', 'op=x', 'https://evil.example')['code'] === 400);
    ok("B8 $k chặn POST không rõ nguồn", req($u, 'admin', 'op=x', false)['code'] === 400);
}
ok('B8 API di động không bị chặn', req("$cms/api/home", null, 'a=1', false)['code'] !== 400);

// B7 nhật ký
$api('product.save', ['id' => $row['code'], 'price' => '95000000'] + $new);
$a = $one("select * from audit_log where action='product.save' order by id desc limit 1"); $ch = json_decode($a['changes'], true)[0] ?? [];
ok('B7 ghi giá cũ và mới', $a['username'] === 'admin' && ($ch['trước']['price'] ?? 0) == 87654321 && ($ch['sau']['price'] ?? 0) == 95000000, $a);
ok('B7 trang nhật ký mở được', strpos(req("$cms/agrimac/audit", 'admin')['body'], '95000000') !== false);
ok('B7 vai trò khác không vào được', req("$cms/agrimac/audit", 'kinhdoanh')['code'] !== 200);
ok('B7 không có đường sửa/xoá', req("$cms/agrimac/audit", 'admin', 'x=1')['code'] === 405);
$b = $one('select id from banner limit 1');

// B6 đăng nhập
$login = function ($u, $pw, $code = '') use ($cms) { return req("$cms/dang-nhap.html", null, http_build_query(['LoginForm' => ['username' => $u, 'password' => $pw], 'code' => $code])); };
$pw = 'Thu' . $tag; $pdo->exec("update employee set password='" . md5(md5($pw)) . "' where username in ('kinhdoanh','hai.nv')");
$r = $login('kinhdoanh', $pw); ok('B6 đăng nhập đúng', $r['code'] === 302, $r['body']);
for ($i = 0; $i < 5; $i++) { $login('kinhdoanh', 'sai'); }
$r = $login('kinhdoanh', $pw); ok('B6 khoá sau 5 lần sai', $r['code'] === 200 && strpos($r['body'], '15 phút'), $r['body']);
require __DIR__ . '/../../backend/components/Totp.php';
$T = 'backend\components\Totp';
ok('B6 TOTP đúng chuẩn RFC 6238', $T::code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 1) === '287082');
$sec = $T::newSecret(); $pdo->exec("update employee set totp_secret='$sec' where username='hai.nv'");
ok('B6 hai lớp: thiếu mã bị chặn', $login('hai.nv', $pw)['code'] === 200);
ok('B6 hai lớp: đủ mã vào được', $login('hai.nv', $pw, $T::code($sec))['code'] === 302);
ok('B6 trang bật hai lớp mở được', strpos(req("$cms/agrimac/security", 'admin')['body'], 'Bật xác thực hai lớp') !== false);

// Upload
$up = function ($name, $content, $folder = 'images/news') use ($cms) { $f = tempnam(sys_get_temp_dir(), 'up'); file_put_contents($f, $content); $r = req("$cms/common/upload-file", 'admin', ['folder' => $folder, 'file' => new CURLFile($f, 'image/png', $name)]); unlink($f); return $r; };
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
$r = $up('a.php', '<?php echo 1;'); ok('Upload chặn PHP', $r['json']['status'] === false, $r['body']);
$r = $up('a.png', '<?php echo 1;'); ok('Upload chặn PHP đổi đuôi', $r['json']['status'] === false, $r['body']);
$r = $up('a.png', $png, '../../x'); ok('Upload chặn thoát thư mục', $r['json']['status'] === false, $r['body']);
$r = $up('a.png', $png); ok('Upload ảnh thật được', $r['json']['status'] === true, $r['body']); if (!empty($r['json']['url'])) @unlink(__DIR__ . '/../../backend/web' . $r['json']['url']);

// D8 CSV
$csv = req("$cms/agrimac/product-export?template=1", 'admin')['body']; ok('D8 tải file mẫu', strpos($csv, 'ma,ten,ma_danh_muc') === 3, $csv);
$jar = tempnam(sys_get_temp_dir(), 'jar');
$imp = function ($post) use ($cms, $jar) { $c = curl_init("$cms/agrimac/product-import"); curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_HTTPHEADER => ["Origin: $cms", 'Cookie: as=admin'], CURLOPT_POSTFIELDS => $post]); return curl_exec($c); };
$file = function ($text) { $f = tempnam(sys_get_temp_dir(), 'csv'); file_put_contents($f, "\xEF\xBB\xBFma,ten,ma_danh_muc,gia_ban\n" . $text); return ['file' => new CURLFile($f, 'text/csv', 'a.csv')]; };
$h = $imp($file(",Nhập $tag,{$c['id']},5000\n,Nhập lỗi $tag,{$c['id']},abc\n")); ok('D8 báo lỗi đúng dòng, không ghi', strpos($h, '1 dòng lỗi') !== false && !$one("select id from product where name='Nhập $tag'"), $h);
$h = $imp($file(",Nhập $tag,{$c['id']},5000\n{$row['code']},,,96000000\n")); ok('D8 xem trước chưa ghi', strpos($h, 'File hợp lệ, 2 dòng') !== false && !$one("select id from product where name='Nhập $tag'"), $h);
preg_match('/name="confirm" value="([^"]+)"/', $h, $m); $h = $imp(['confirm' => $m[1] ?? '']);
$x = $one("select * from product where id={$row['id']}");
ok('D8 xác nhận thì ghi, giữ trường không có trong file', strpos($h, 'Đã ghi 2 dòng') !== false && $one("select id from product where name='Nhập $tag' and status=0") && $x['price'] == 96000000 && $x['faq'] && $x['price_contact'] == 1 && $x['image'], [$h, $x]);

foreach (['', 'lien-he', 'gioi-thieu', 'chinh-sach-doi-tra', 'chinh-sach-bao-hanh', 'chinh-sach-bao-mat', 'dieu-khoan', 'tra-cuu-bao-hanh', 'san-pham'] as $u) { ok("Trang /$u", req("$web/$u")['code'] === 200); }
echo "\n$n ca, $bad sai\n";
