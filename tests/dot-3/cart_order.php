<?php
/** Đặt hàng trên web với sản phẩm tạo từ CMS (agent_id = 0), rồi xử lý trong CMS. DB bản sao.  php tests/dot-3/cart_order.php <url CMS> <url web> */
[, $cms, $web] = $argv;
$db = getenv('DB') ?: '1kho_test';
$pdo = new PDO("mysql:host=127.0.0.1;port=3308;dbname=$db;charset=utf8mb4", 'root', getenv('DB_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$one = function ($q) use ($pdo) { return $pdo->query($q)->fetch(PDO::FETCH_ASSOC) ?: []; };
$jar = tempnam(sys_get_temp_dir(), 'jar');
$req = function ($url, $as, $post = null) use ($jar) {
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIE => "as=$as", CURLOPT_COOKIEFILE => $jar . $as, CURLOPT_COOKIEJAR => $jar . $as, CURLOPT_HTTPHEADER => ['Origin: ' . preg_replace('~^(https?://[^/]+).*~', '$1', $url)]]);
    $post === null || curl_setopt($c, CURLOPT_POSTFIELDS, http_build_query($post));
    $b = curl_exec($c);
    return [curl_getinfo($c, CURLINFO_RESPONSE_CODE), $b];
};
$n = $bad = 0;
$ok = function ($l, $c, $i = '') use (&$n, &$bad) { $n++; $c || $bad++; echo ($c ? 'ĐẠT  ' : 'SAI  ') . $l . ($c ? '' : ' :: ' . mb_substr(preg_replace('/\s+/', ' ', strip_tags((string)$i)), 0, 300)) . "\n"; };
$addr = $one('select a.id, a.user_id from user_delivery_address a join user u on u.id=a.user_id where a.is_save_primary_address=1 limit 1'); $u = $addr['user_id'];
$plain = 'status=1 and price_contact=0 and coalesce(is_delete,0)=0 and quantity_in_stock>5 and not exists (select 1 from product_classification_combination c where c.product_id=product.id)';
foreach (['sản phẩm từ CMS (không đại lý)' => 0, 'sản phẩm có mã đại lý không phải khách hàng' => 999999] as $label => $agent) {
    $p = $one("select * from product where $plain order by id limit 1 offset " . ($agent ? 1 : 0));
    $pdo->exec("update product set agent_id=$agent, weight=null where id={$p['id']}");
    [, $b] = $req("$web/cart/add-cart", $u, ['productId' => $p['id'], 'productQty' => 2]); $ok("$label: thêm giỏ", trim($b) === '1', $b);
    [, $b] = $req("$web/cart/order", $u, ['delivery_address_id' => $addr['id'], 'type_payment' => 2, 'voucher_id' => 0, 'arr_product_id' => [$p['id']]]);
    $o = $one('select o.*, i.product_id, i.quantity from `order` o join order_product i on i.order_id=o.id order by o.id desc limit 1');
    $ok("$label: đặt được hàng", !empty(json_decode($b, true)['status']), $b);
    $ok("$label: đơn đúng sản phẩm, số lượng, tiền", ($o['product_id'] ?? 0) == $p['id'] && $o['quantity'] == 2 && $o['price'] == 2 * ($p['price_discount'] ?: $p['price']) && $o['user_id'] == $u);
    $ok("$label: khách có thông báo", (bool)$one("select 1 from notify_user u join notify n on n.id=u.notify_id where n.obj_id={$o['id']} and u.user_id=$u and u.type_user=1"));
    $ok("$label: không tạo thông báo cho đại lý ảo", !$one("select 1 from notify where obj_id={$o['id']} and user_notify=2"));
    [$c, $b] = $req("$web/info/await-confirmed", $u); $ok("$label: hiện ở đơn chờ xác nhận", $c === 200 && strpos($b, htmlspecialchars($p['name'])) !== false, $b);
    [$c, $b] = $req("$cms/agrimac/lookup?type=market-orders", 'admin'); $ok("$label: hiện trong CMS", $c === 200 && in_array($o['id'], array_column(json_decode($b, true)['rows'] ?? json_decode($b, true)['data']['rows'] ?? [], 'id')), $b);
    foreach ([1, 2, 3] as $s) { [$c, $b] = $req("$cms/agrimac/api", 'admin', ['op' => 'market.status', 'data' => ['id' => $o['id'], 'status' => $s]]); $ok("$label: CMS chuyển bước $s", $c === 200 && $one("select status from `order` where id={$o['id']}")['status'] == $s, $b); }
}

/* ---- Tồn kho theo trạng thái đơn, quyền Kinh doanh ---- */
$id = $o['id']; $pid = $p['id'];
$stock = function () use ($one, &$pid) { return (int)$one("select quantity_in_stock q from product where id=$pid")['q']; };
$set = function ($s, $as = 'hai.nv', $x = []) use ($req, $cms, &$id) { [$c, $b] = $req("$cms/agrimac/api", $as, ['op' => 'market.status', 'data' => $x + ['id' => $id, 'status' => $s, 'note' => 'kiểm thử']]); $j = json_decode($b, true); return [$c === 200 && !empty($j['status']), $b]; };
$start = (int)$p['quantity_in_stock'];
$ok('Qua 3 bước chỉ trừ kho một lần', $stock() === $start - 2, $stock() . " / $start");
$v = $one("select v.*, i.qty, i.stock_after, i.unit_price from stock_voucher v join stock_voucher_item i on i.voucher_id=v.id where v.market_order_id=$id");
$ok('Phiếu xuất đúng số lượng, tồn sau, lý do', $v && $v['type'] === 'export' && $v['reason'] === 'sale' && $v['qty'] == 2 && $v['stock_after'] == $start - 2 && !$v['order_id'], json_encode($v));
[$r, $b] = $set(4); $ok('Kinh doanh không chuyển được sang Hoàn tiền', !$r && $one("select status s from `order` where id=$id")['s'] == 3, $b);
[$r, $b] = $set(4, 'admin'); $ok('CEO hoàn tiền: chưa về hàng thì không cộng tồn', $r && $stock() === $start - 2, $b);
[$r, $b] = $set(4, 'hai.nv', ['restock' => 1]); $ok('Đã nhận lại hàng: cộng tồn', $r && $stock() === $start, $b);
[$r, $b] = $set(4, 'hai.nv', ['restock' => 1]); $ok('Bấm lại không cộng lần hai', $r && $stock() === $start, $b);
[$r, $b] = $set(1); $ok('Kinh doanh xác nhận được, trừ kho', $r && $stock() === $start - 2, $b);
[$r, $b] = $set(5); $ok('Hủy đơn: nhập lại kho', $r && $stock() === $start, $b);
[$r, $b] = $set(5); $ok('Hủy lần nữa không cộng thêm', $r && $stock() === $start, $b);
[$r, $b] = $set(2); $ok('Mở lại đơn: trừ kho lại', $r && $stock() === $start - 2, $b);
[$r, $b] = $set(0); $ok('Đưa về chờ xử lý: nhập lại kho', $r && $stock() === $start, $b);
$pdo->exec("update product set quantity_in_stock=1 where id=$pid"); $vc = $one('select count(*) n from stock_voucher')['n'];
[$r, $b] = $set(1); $ok('Thiếu tồn: báo lỗi, đơn và phiếu kho giữ nguyên', !$r && strpos(json_encode(json_decode($b), JSON_UNESCAPED_UNICODE), 'Không đủ tồn kho') !== false && $stock() === 1 && $one("select status s from `order` where id=$id")['s'] == 0 && $one('select count(*) n from stock_voucher')['n'] == $vc, $b);
$pdo->exec("update product set quantity_in_stock=$start, status=0 where id=$pid");
[$r, $b] = $set(1); $ok('Sản phẩm đã ẩn sau khi đặt vẫn xác nhận được', $r && $stock() === $start - 2, $b);
[, $b] = $req("$web/info/cancel-order", $u, ['id' => $id]); $ok('Khách không hủy được đơn đã xác nhận', $one("select status s from `order` where id=$id")['s'] == 1 && $stock() === $start - 2, $b);
$set(0); [, $b] = $req("$web/info/cancel-order", $u, ['id' => $id]); $ok('Khách hủy được đơn chờ xử lý, tồn không đổi', $one("select status s, type_cancel t from `order` where id=$id") == ['s' => 5, 't' => 1] && $stock() === $start, $b);
[$c, $b] = $req("$cms/agrimac/orders", 'hai.nv'); $ok('Kinh doanh thấy tab đơn web, không có quyền hoàn tiền', $c === 200 && strpos($b, 'data-scope="market"') && strpos($b, '"canRefund":false'), $b);
[$c, $b] = $req("$cms/agrimac/lookup?type=market-order&id=$id", 'hai.nv'); $ok('Kinh doanh xem được chi tiết đơn', $c === 200 && !empty(json_decode($b, true)['row']['vouchers']), $b);
foreach (['tuan.tm' => 'Kho vận', 'loi.nt' => 'Lắp ráp'] as $as => $l) { [$c] = $req("$cms/agrimac/lookup?type=market-order&id=$id", $as); $ok("$l không xem được đơn web", $c === 403, $c); }
[$c, $b] = $req("$cms/agrimac/inventory", 'admin'); $ok('Trang kho ghi rõ đơn web', $c === 200 && strpos($b, "web #$id") !== false && strpos($b, '"web":true') !== false, $b);
echo "\n$n trường hợp, $bad sai\n"; exit($bad ? 1 : 0);
