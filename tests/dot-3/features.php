<?php
/** Kiểm thử phần còn lại của đợt 2 và đợt 3 trên DB bản sao: php tests/dot-3/features.php <url CMS> <url web>   (máy chủ thử: tests/dot-1/router.php) */
[, $cms, $web] = $argv;
date_default_timezone_set('Asia/Ho_Chi_Minh');
$db = getenv('DB') ?: '1kho_test';
$n = 0; $bad = 0;
function req($url, $as = null, $post = null)
{
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_HTTPHEADER => ['Origin: ' . preg_replace('~^(https?://[^/]+).*~', '$1', $url)], CURLOPT_COOKIE => $as === null ? '' : 'as=' . rawurlencode($as)]);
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
    echo ($cond ? 'ĐẠT  ' : 'SAI  ') . $label . ($cond ? '' : ' :: ' . mb_substr(is_string($info) ? trim(preg_replace('/\s+/', ' ', strip_tags($info))) : json_encode($info, JSON_UNESCAPED_UNICODE), 0, 400)) . "\n";
}
$pdo = new PDO('mysql:host=127.0.0.1;port=3308;dbname=' . $db . ';charset=utf8mb4', 'root', getenv('DB_PASS') ?: '');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$one = function ($sql) use ($pdo) { return $pdo->query($sql)->fetch(PDO::FETCH_ASSOC) ?: null; };
$api = function ($op, $d, $as = 'admin') use ($cms) { return req("$cms/agrimac/api", $as, http_build_query(['op' => $op, 'data' => $d])); };
$tag = 'd3' . substr((string)time(), -6);
$root = dirname(__DIR__, 2);
$sale = 'hai.nv';

/* ---- D1, D4, D6: sản phẩm và quy trình đăng ---- */
$cat = $one('select id from category where is_delete=0 and status=1 and parent_id=0 limit 1')['id'];
$base = ['name' => "Máy kéo $tag", 'catId' => $cat, 'price' => '87654321', 'cost' => '50000000', 'unit' => 'Cái', 'webSent' => 1, 'brand' => "Hãng $tag", 'model' => "MX$tag", 'imageAlt' => 'Ảnh chính',
    'description' => '<p>Mô tả riêng</p>', 'images' => ['/uploads/images/product/a.png', '/uploads/images/product/b_1600x1200vw.jpg']];
$r = $api('product.save', ['publishState' => 'draft'] + $base, $sale); ok('D6 kinh doanh lưu nháp', $r['code'] === 200, $r['body']);
$p = $one("select * from product where name='Máy kéo $tag'"); $id = $p['id']; $code = $p['code'];
$get = function () use ($one, $id) { return $one("select * from product where id=$id"); };
ok('D6 nháp không hiện trên web', $p['publish_state'] === 'draft' && !$p['status'] && req("$web/san-pham/{$p['slug']}")['code'] === 404);
$save = function ($d, $as = 'admin') use ($api, $base, $code) { return $api('product.save', $d + ['id' => $code] + $base, $as); };
$r = $save(['publishState' => 'published'], $sale); ok('D6 kinh doanh không tự đăng được', isset($r['json']['errors']['publishState']) && !$get()['status'], $r['body']);
$r = $save(['webShow' => '1'], $sale); ok('D6 kinh doanh gửi kiểu cũ (webShow) → chờ duyệt', $get()['publish_state'] === 'pending' && !$get()['status'], $r['body']);
$r = $save(['publishState' => 'pending', 'seoApproved' => '1'], $sale); ok('D1 kinh doanh không tự duyệt SEO', isset($r['json']['errors']['seoApproved']), $r['body']);
$r = $save(['publishState' => 'scheduled', 'publishAt' => date('Y-m-d\TH:i', time() - 600)]); ok('D6 hẹn giờ quá khứ bị chặn', isset($r['json']['errors']['publishAt']), $r['body']);
$r = $save(['publishState' => 'scheduled', 'publishAt' => date('Y-m-d\TH:i', time() + 7200)]); ok('D6 hẹn giờ', $get()['publish_state'] === 'scheduled' && !$get()['status'], $r['body']);
$pdo->exec("update product set publish_at='" . date('Y-m-d H:i:s', time() - 60) . "', quantity_in_stock=5 where id=$id");
array_map('unlink', glob(sys_get_temp_dir() . '/1kho-test-cache-' . $db . '/*/*.bin') ?: []);
req("$web/lien-he"); ok('D6 đến giờ thì tự đăng', $get()['publish_state'] === 'published' && $get()['status'] == 1, $get());
$url = "$web/san-pham/{$p['slug']}";
$r = req($url); ok('D6 hiện trên web sau khi đăng', $r['code'] === 200, $r['body']);
ok('D1 chưa duyệt SEO → không vào sitemap', !strpos(req("$web/sitemap-products-1.xml")['body'], $p['slug']));
foreach (['ogImage' => 'javascript:1', 'canonicalUrl' => 'khong-phai-url', 'videos' => 'Tiêu đề | https://evil.test/x', 'documents' => 'HDSD | https://a.test/x.exe', 'relatedCodes' => 'KHONGCO'] as $k => $v) {
    $r = $save(['publishState' => 'published', $k => $v]); ok("D1 $k sai bị chặn", isset($r['json']['errors'][$k]), $r['body']);
}
$other = $one("select id,code,name from product where status=1 and is_delete=0 and id<>$id order by id limit 1");
$full = ['publishState' => 'published', 'productType' => 'machine', 'seoApproved' => '1', 'ogImage' => '/uploads/images/product/og.jpg', 'imageAlts' => 'Ảnh thứ hai <x>', 'videos' => 'Chạy thử | https://www.youtube.com/watch?v=dQw4w9WgXcQ',
    'documents' => 'Hướng dẫn | /uploads/docs/hdsd.pdf', 'relatedCodes' => $other['code'], 'focusKeyword' => 'máy kéo', 'specTable' => "Công suất | 34 HP\nSố cầu | \nTrọng lượng | kg", 'faq' => 'Dùng dầu gì? | Diesel'];
$r = $save($full); ok('D1 lưu đủ trường mới', $r['code'] === 200, $r['body']);
ok('D4 dòng mẫu chưa điền không bị lưu', trim($get()['spec_table']) === 'Công suất | 34 HP', $get()['spec_table']);
$h = req($url)['body'];
ok('F4 còn hàng, video, PDF, liên quan', strpos($h, 'Còn hàng') && strpos($h, 'youtube-nocookie.com/embed/dQw4w9WgXcQ') && strpos($h, '/uploads/docs/hdsd.pdf') && strpos($h, htmlspecialchars($other['name'])), $h);
ok('D1 og:image riêng và alt từng ảnh', strpos($h, '/uploads/images/product/og.jpg') && strpos($h, 'Ảnh thứ hai &lt;x&gt;'));
ok('C8 FAQPage khi có hỏi đáp', strpos($h, '"FAQPage"') !== false);
ok('E4 srcset + WebP + kích thước cho ảnh mới, ảnh cũ vẫn hiện', strpos($h, 'b_1600x1200vw-480.webp 480w') && strpos($h, 'width="1600" height="1200"') && strpos($h, '/a.png"') && strpos($h, 'fetchpriority="high"'));
ok('F3 dữ liệu view_item', strpos($h, 'PRODUCT_EVENT') !== false);
ok('D1 đã duyệt SEO → vào sitemap', strpos(req("$web/sitemap-products-1.xml")['body'], $p['slug']) !== false);
$save(['noindex' => '1'] + $full); ok('D1 noindex', preg_match('/content="noindex,follow"/', req($url)['body']) && !strpos(req("$web/sitemap-products-1.xml")['body'], $p['slug']));
$save(['noindex' => '0', 'canonicalUrl' => 'https://vi-du.test/may'] + $full); ok('D1 canonical riêng', strpos(req($url)['body'], 'https://vi-du.test/may') !== false);
$save(['canonicalUrl' => ''] + $full);
$pdo->exec("update product set quantity_in_stock=0 where id=$id"); $h = req($url)['body'];
ok('F4 hết hàng: báo rõ, bỏ nút mua, còn nút báo giá', strpos($h, 'Tạm hết hàng') && !strpos($h, 'id="buy_now"') && strpos($h, 'data-lead-open'));
$pdo->exec("update product set quantity_in_stock=5 where id=$id");
$r = $save($full, $sale); ok('D6 kinh doanh sửa sản phẩm đang đăng vẫn được', $r['code'] === 200 && $get()['status'] == 1, $r['body']);
$r = req("$cms/agrimac/lookup?type=products&q=$tag&state=published", 'admin'); ok('D6 lọc danh sách theo trạng thái', count($r['json']['rows'] ?? []) === 1 && !count(req("$cms/agrimac/lookup?type=products&q=$tag&state=draft", 'admin')['json']['rows'] ?? [1]), $r['body']);

/* ---- D7 lịch sử giá ---- */
$save(['price' => '90000000'] + $full);
$r = req("$cms/agrimac/lookup?type=price-log&code=$code", 'admin'); ok('D7 lịch sử giá', ($r['json']['rows'][0]['newPrice'] ?? 0) === 90000000 && $r['json']['rows'][0]['price'] === 87654321, $r['body']);
$r = req("$cms/agrimac/lookup?type=price-log&code=$code", 'tuan.tm'); ok('D7 kho vận không xem được lịch sử giá', strpos($r['body'], '90000000') === false, $r['body']);

/* ---- D5 tương thích ---- */
$r = $api('product.save', ['name' => "Lọc dầu $tag", 'publishState' => 'published', 'compatModels' => "MX$tag, L$tag, mx$tag", 'productType' => 'part', 'model' => '', 'images' => ['/uploads/images/product/a.png']] + $base); ok('D5 lưu phụ tùng', $r['code'] === 200, $r['body']);
$part = $one("select id,slug from product where name='Lọc dầu $tag'"); $pdo->exec("update product set quantity_in_stock=3 where id={$part['id']}");
ok('D5 không lưu trùng model', (int)$one("select count(*) c from product_compat where product_id={$part['id']}")['c'] === 2);
$r = req("$web/phu-tung-cho/mx$tag"); ok('D5 trang phụ tùng cho model', $r['code'] === 200 && strpos($r['body'], $part['slug']), $r['body']);
ok('D5 trang máy có link phụ tùng, trang phụ tùng có model', strpos(req($url)['body'], "/phu-tung-cho/mx$tag") && strpos(req("$web/san-pham/{$part['slug']}")['body'], "/phu-tung-cho/l$tag"));
ok('D5 bộ lọc model ở trang sản phẩm; model lạ 404', strpos(req("$web/san-pham")['body'], 'id="model_filter"') && req("$web/phu-tung-cho/khong-co")['code'] === 404);
$r = req("$web/thuong-hieu/hang-$tag"); ok('C12 trang theo hãng', $r['code'] === 200 && strpos($r['body'], $part['slug']), $r['body']);

/* ---- F8 so sánh, đặt lịch ---- */
$r = req("$web/so-sanh?ids=$id,{$part['id']},abc"); ok('F8 so sánh 2 sản phẩm', $r['code'] === 200 && strpos($r['body'], '34 HP') && strpos($r['body'], "Lọc dầu $tag") && strpos($r['body'], 'noindex'), $r['body']);
$lead = ['name' => 'Khách thử', 'phone' => '09' . substr((string)time(), -8), 'consent' => '1', 'product_id' => $id, 'intent' => 'visit'];
$r = req("$web/lead/create", null, $lead); ok('F8 đặt lịch thiếu ngày bị chặn', isset($r['json']['errors']['visit_date']), $r['body']);
$r = req("$web/lead/create", null, ['visit_date' => date('Y-m-d', strtotime('+3 days'))] + $lead); ok('F8 đặt lịch vào CRM', ($r['json']['status'] ?? false) && strpos($one('select content from crm_lead_note order by id desc limit 1')['content'], 'Đặt lịch xem máy ngày ' . date('d/m/Y', strtotime('+3 days'))) === 0, $r['body']);

/* ---- F7 đánh giá ---- */
$serial = "SP$tag-AB12"; $serial = strtoupper($serial);
$cols = array_column($pdo->query('show columns from warranty')->fetchAll(PDO::FETCH_ASSOC), 'Field');
$src = $one('select * from warranty limit 1'); unset($src['id']);
$w = array_merge($src, ['serial' => $serial, 'product_id' => $id, 'activated_at' => date('Y-m-d H:i:s'), 'expires_at' => date('Y-m-d', strtotime('+1 year'))]);
foreach (['code', 'token', 'qr_token'] as $k) { if (in_array($k, $cols, true)) { $w[$k] = substr($tag . $k, 0, 15); } }
$pdo->prepare('insert into warranty (`' . implode('`,`', array_keys($w)) . '`) values (' . rtrim(str_repeat('?,', count($w)), ',') . ')')->execute(array_values($w));
$rv = ['serial' => $serial, 'rating' => 4, 'name' => 'Anh Ba', 'content' => 'Máy khoẻ <script>alert(1)</script>'];
$r = req("$web/warranty/index", null, ['rating' => 9] + $rv); ok('F7 số sao sai bị chặn', strpos($r['body'], 'chọn số sao') !== false, $r['body']);
$r = req("$web/warranty/index", null, $rv); ok('F7 khách có serial gửi đánh giá', strpos($r['body'], 'sau khi được duyệt') !== false, $r['body']);
$h = req($url)['body']; ok('F7 chưa duyệt thì không hiện, không có aggregateRating', !strpos($h, 'Máy khoẻ') && !strpos($h, 'aggregateRating'));
req("$web/warranty/index", null, $rv); ok('F7 mỗi serial một đánh giá', (int)$one("select count(*) c from product_review where product_id=$id")['c'] === 1);
$rid = $one("select id from product_review where product_id=$id")['id'];
ok('F7 trang duyệt trong CMS', strpos(req("$cms/agrimac/reviews", 'admin')['body'], 'Anh Ba') !== false);
ok('F7 kinh doanh không duyệt được', $api('review.approve', ['id' => $rid, 'state' => 1], $sale)['code'] >= 400);
$r = $api('review.approve', ['id' => $rid, 'state' => 1]); $h = req($url)['body'];
ok('F7 duyệt xong hiện đánh giá + aggregateRating', $r['code'] === 200 && strpos($h, 'Máy khoẻ') && strpos($h, '"aggregateRating"') && !strpos($h, '<script>alert(1)'), $r['body']);

/* ---- D10 chuyển hướng ---- */
req("$web/duong-cu-$tag?email=a@b.c"); req("$web/duong-cu-$tag"); $r = $one("select * from not_found_log where path='/duong-cu-$tag'"); ok('D10 ghi link hỏng, đếm lượt, không lưu query', $r && (int)$r['hits'] === 2, $r);
req("$web/wp-login.php"); ok('D10 bỏ qua đường dẫn bot dò', !$one("select 1 from not_found_log where path like '%wp-login%'"));
$r = $api('redirect.save', ['from' => "/duong-cu-$tag", 'to' => 'javascript:alert(1)']); ok('D10 đích sai bị chặn', isset($r['json']['errors']['to']), $r['body']);
$api('redirect.save', ['from' => "/duong-cu-$tag", 'to' => '/san-pham']); $r = req("$web/duong-cu-$tag"); ok('D10 chuyển hướng 301', $r['code'] === 301 && substr($r['to'], -9) === '/san-pham', $r);
$r = $api('redirect.save', ['from' => "/x-$tag", 'to' => "/duong-cu-$tag"]); ok('D10 chặn chuyển hướng nối nhau', isset($r['json']['errors']['to']), $r['body']);
$api('redirect.delete', ['id' => $one("select id from url_redirect where from_path='/duong-cu-$tag'")['id']]); ok('D10 xoá chuyển hướng', req("$web/duong-cu-$tag")['code'] === 404);

/* ---- F5 đại lý ---- */
$d = $one('select * from dealer where status=1 and province_id is not null limit 1');
ok('F5 mặc định không công khai đại lý', !strpos(req("$web/dai-ly")['body'], htmlspecialchars($d['name'])));
$prov = $one("select province_name n from province where id={$d['province_id']}")['n'];
$dd = ['id' => $d['code'], 'name' => $d['name'], 'contact' => '0912345678', 'province' => $prov, 'level' => 'Đồng', 'limit' => $d['credit_limit'], 'address' => 'Số 1 đường thử', 'taxCode' => ''];
$r = $api('dealer.save', ['showOnWeb' => '1'] + $dd); $h = req("$web/dai-ly?tinh=" . rawurlencode($prov))['body'];
ok('F5 bật thì hiện tên, địa chỉ, số; không lộ công nợ', $r['code'] === 200 && strpos($h, htmlspecialchars($d['name'])) && strpos($h, 'Số 1 đường thử') && !strpos($h, (string)$d['tax_code'] ?: 'x-khong-co'), $r['body']);

/* ---- C12 bài viết, D2 danh mục, D3 trang tĩnh ---- */
$art = ['Article' => ['title' => "Bài thử $tag", 'summary' => 'Tóm tắt', 'content' => '<p>Nội dung</p><script>alert(1)</script>', 'status' => 0]];
req("$cms/article/update", 'admin', http_build_query($art)); $a = $one("select * from article where title='Bài thử $tag'");
ok('C12 lưu nháp, chưa hiện web', $a && req("$web/bai-viet/{$a['slug']}")['code'] === 404, $a);
$art['Article']['status'] = 1; req("$cms/article/update?id={$a['id']}", 'admin', http_build_query($art)); $r = req("$web/bai-viet/{$a['slug']}");
ok('C12 đăng bài, lọc mã độc', $r['code'] === 200 && strpos($r['body'], 'Nội dung') && !strpos($r['body'], 'alert(1)') && strpos(req("$web/bai-viet")['body'], $a['slug']) && strpos(req("$web/sitemap-pages.xml")['body'], $a['slug']), $r['body']);
ok('C12 kinh doanh không vào được trang bài viết', req("$cms/article/index", $sale)['code'] !== 200);
$k = $one("select * from category where id=$cat"); $post = ['name' => $k['name'], 'parent_id' => 0, 'show_in_header' => $k['show_in_header'], 'show_in_home' => $k['show_in_home'], 'image' => $k['image']];
$r = req("$cms/category/save?id=$cat", 'admin', http_build_query(['noindex' => 1, 'meta_title' => "SEO $tag", 'intro' => 'Giới thiệu'] + $post)); $h = req("$web/danh-muc/{$k['slug']}")['body'];
ok('D2 danh mục: tiêu đề, giới thiệu, noindex', strpos($h, "SEO $tag") && strpos($h, 'Giới thiệu') && strpos($h, 'noindex,follow') && !preg_match("#/danh-muc/{$k['slug']}<#", req("$web/sitemap-categories.xml")['body']), $r['body']);
req("$cms/category/save?id=$cat", 'admin', http_build_query(['noindex' => 0, 'meta_title' => $k['meta_title'], 'intro' => $k['intro']] + $post));
req("$cms/site-content/update?key=HOME_SEO", 'admin', http_build_query(['v' => ['meta_title' => "Trang chủ $tag", 'meta_description' => 'Mô tả']])); ok('D3 SEO trang chủ', strpos(req("$web/")['body'], "<title>Trang chủ $tag</title>") !== false);
$pg = $one("select value from config where `key`='TERMS_OF_USE'"); req("$cms/site-content/update?key=TERMS_OF_USE", 'admin', http_build_query(['v' => ['meta_title' => "Điều khoản $tag", 'html' => $pg['value'] ?: '<p>x</p>']]));
ok('D3 SEO trang nội dung', strpos(req("$web/dieu-khoan")['body'], "<title>Điều khoản $tag</title>") !== false);

/* ---- D9 ảnh, F4 PDF ---- */
$files = [];
$png = tempnam(sys_get_temp_dir(), 'i'); $im = imagecreatetruecolor(2400, 1800); for ($i = 0; $i < 400; $i++) { imagefilledellipse($im, random_int(0, 2400), random_int(0, 1800), 300, 300, imagecolorallocate($im, random_int(0, 255), random_int(0, 255), random_int(0, 255))); } imagepng($im, $png);
$r = req("$cms/agrimac/upload-image", 'admin', ['file' => new CURLFile($png, 'image/png', 'Máy Cày Đỏ.PNG')]); $u = $r['json']['url'] ?? '';
ok('D9 tên file không dấu, có bản thu nhỏ, dưới 500KB', preg_match('#/may-cay-do-[0-9a-f]{10}_1600x1200vw?\.jpg$#', $u) && is_file("$root/backend/web$u") && filesize("$root/backend/web$u") <= 512000 && is_file("$root/backend/web" . substr($u, 0, -4) . '-480.jpg'), $r['body']);
if ($u) { array_map('unlink', glob("$root/backend/web" . substr($u, 0, -4) . '*')); }
file_put_contents($png, '<?php echo 1;'); $r = req("$cms/agrimac/upload-image", 'admin', ['file' => new CURLFile($png, 'image/png', 'a.png')]); ok('D9 file giả ảnh bị chặn', empty($r['json']['status']), $r['body']);
$r = req("$cms/agrimac/upload-doc", 'admin', ['file' => new CURLFile($png, 'application/pdf', 'a.pdf')]); ok('F4 file giả PDF bị chặn', empty($r['json']['status']), $r['body']);
file_put_contents($png, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer<<>>\n%%EOF"); $r = req("$cms/agrimac/upload-doc", 'admin', ['file' => new CURLFile($png, 'application/pdf', 'Hướng dẫn.pdf')]); $u = $r['json']['url'] ?? '';
ok('F4 tải PDF', preg_match('#^/uploads/docs/huong-dan-[0-9a-f]{8}\.pdf$#', $u) && is_file("$root/backend/web$u"), $r['body']); $u && unlink("$root/backend/web$u"); unlink($png);

/* ---- B6 mật khẩu, G2 đơn quá hạn ---- */
$old = $one("select password, password_changed_at from employee where username='admin'"); $pw = 'MatKhau' . $tag; $new = 'MoiHon' . $tag;
$pdo->exec("update employee set password='" . md5(md5($pw)) . "', password_changed_at='" . date('Y-m-d H:i:s', strtotime('-91 days')) . "' where username='admin'");
$r = req("$cms/agrimac/dashboard", 'admin'); ok('B6 CEO quá 90 ngày bị đưa tới trang đổi mật khẩu', $r['code'] === 302 && strpos($r['to'], '/agrimac/security'), $r);
req("$cms/agrimac/password", 'admin', ['old' => 'sai', 'new' => $new, 'repeat' => $new]); ok('B6 sai mật khẩu cũ thì không đổi', $one("select password p from employee where username='admin'")['p'] === md5(md5($pw)));
req("$cms/agrimac/password", 'admin', ['old' => $pw, 'new' => $new, 'repeat' => $new]); ok('B6 đổi mật khẩu, vào lại bình thường', $one("select password p from employee where username='admin'")['p'] === md5(md5($new)) && req("$cms/agrimac/dashboard", 'admin')['code'] === 200);
$pdo->prepare("update employee set password=?, password_changed_at=? where username='admin'")->execute([$old['password'], $old['password_changed_at']]);
$o = $one("select id,code from dealer_order limit 1"); $pdo->exec("update dealer_order set status='pending', type='new' where id={$o['id']}");
{
    $pdo->exec("update dealer_order set ordered_at=now() - interval 9 day, updated_at=now() - interval 9 day where id={$o['id']}");
    $h = req("$cms/agrimac/dashboard", $sale)['body']; ok('G2 nhắc đơn quá hạn cho người phụ trách bước', strpos($h, 'đơn chờ quá 3 ngày') && strpos($h, "<b>{$o['code']}</b>"), $h);
}
echo "\n$n trường hợp, $bad sai\n";
exit($bad ? 1 : 0);
