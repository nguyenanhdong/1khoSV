<?php
/**
 * G4: bộ dữ liệu giả cho báo cáo, chạy trên DB bản sao. Tạo 40 đơn qua đúng luồng nghiệp vụ (nhập → tạo → duyệt → xuất → gửi → nhận → thu tiền),
 * rải trong 3 tháng, rồi đối chiếu trang Báo cáo với số tính độc lập.  php tests/dot-3/report_data.php <url CMS>
 */
[, $cms] = $argv;
date_default_timezone_set('Asia/Ho_Chi_Minh');
$db = getenv('DB') ?: '1kho_test';
if (strpos($db, '1kho_t') !== 0) { exit("Chỉ chạy trên DB bản sao 1kho_t*\n"); }
$pdo = new PDO("mysql:host=127.0.0.1;port=3308;dbname=$db;charset=utf8mb4", 'root', getenv('DB_PASS') ?: '');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$val = function ($sql) use ($pdo) { return $pdo->query($sql)->fetchColumn(); };
$get = function ($url, $post = null) use ($cms) {
    $c = curl_init($cms . $url);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIE => 'as=admin', CURLOPT_HTTPHEADER => ["Origin: $cms"]]);
    $post === null || curl_setopt($c, CURLOPT_POSTFIELDS, http_build_query($post));
    return curl_exec($c);
};
$n = $bad = 0;
$ok = function ($label, $cond, $info = '') use (&$n, &$bad) { $n++; $cond || $bad++; echo ($cond ? 'ĐẠT  ' : 'SAI  ') . $label . ($cond ? '' : ' :: ' . mb_substr($info, 0, 400)) . "\n"; };
$api = function ($op, $d) use ($get, $ok) {
    $r = json_decode($raw = $get('/agrimac/api', ['op' => $op, 'data' => $d]), true);
    if (empty($r['status'])) { $ok("$op", false, $raw); }
    return $r;
};
mt_srand(7);
$dealers = $pdo->query("select code from dealer where status=1 limit 6")->fetchAll(PDO::FETCH_COLUMN);
$products = $pdo->query("select code from product where status=1 and is_delete=0 and price>1000000 and source_type is not null limit 6")->fetchAll(PDO::FETCH_COLUMN) ?: $pdo->query("select code from product where status=1 limit 6")->fetchAll(PDO::FETCH_COLUMN);
$sales = $pdo->query("select trim(coalesce(nullif(e.fullname,''),e.username)) from employee e join auth_assignment a on a.user_id=e.id and a.item_name='sale' where e.is_active=1")->fetchAll(PDO::FETCH_COLUMN);
$wh = $val("select trim(coalesce(nullif(e.fullname,''),e.username)) from employee e join auth_assignment a on a.user_id=e.id and a.item_name='delivery' where e.is_active=1 limit 1");
$carrier = $val("select id from carrier limit 1");
$pdo->exec("update dealer set credit_limit=90000000000");
$last = (int)$val('select max(id) from dealer_order');
$api('stock.import', ['lines' => array_map(function ($p) { return ['kind' => 'product', 'item' => $p, 'qty' => 60, 'price' => 80000000]; }, $products)]);
for ($i = 0; $i < 40; $i++) {
    $retail = $i % 5 === 4;
    $api('order.create', ['type' => 'new', 'sale' => $sales[$i % count($sales)], 'customer' => $retail ? 'retail' : $dealers[$i % count($dealers)], 'customerName' => 'Khách lẻ ' . $i, 'customerPhone' => '0901' . sprintf('%06d', $i), 'customerAddress' => 'Địa chỉ thử',
        'items' => [['kind' => 'product', 'product' => $products[$i % count($products)], 'qty' => mt_rand(1, 3), 'price' => mt_rand(90, 150) * 1000000]]]);
    $o = $pdo->query('select id, code from dealer_order order by id desc limit 1')->fetch(PDO::FETCH_ASSOC);
    $to = $i < 28 ? 4 : $i % 4; // 28 đơn giao xong, còn lại dừng ở các bước
    $to > 0 && $api('order.approve', ['id' => $o['code']]);
    $to > 1 && $api('order.export', ['id' => $o['code']]);
    $to > 2 && $api('order.ship', ['id' => $o['code'], 'carrierId' => $carrier, 'delivery' => $wh]);
    $to > 3 && $api('order.receive', ['id' => $o['code'], 'receiver' => 'Người nhận', 'receiverPhone' => '0901234567']);
    $day = date('Y-m-d H:i:s', strtotime('-' . ($i * 2) . ' days 09:00'));
    $pdo->exec("update dealer_order set ordered_at='$day', delivered_at=if(delivered_at is null,null,'$day'), updated_at='$day' where id={$o['id']}");
}
$ok('tạo đủ 40 đơn', (int)$val("select count(*) from dealer_order where id>$last") === 40);
$states = (int)$val("select count(distinct status) from dealer_order where id>$last"); $ok('có nhiều trạng thái đơn', $states >= 4, "$states trạng thái");
// Trang hiện số rút gọn (2.40tỷ, 239tr). Đơn giá thử đều tròn triệu nên so từng ngày (< 1 tỷ) là so chính xác.
$fmt = function ($v) { return $v >= 1e9 ? number_format($v / 1e9, 2, '.', '') . 'tỷ' : ($v >= 1e6 ? round($v / 1e6) . 'tr' : number_format($v, 0, ',', '.') . 'đ'); };
$check = function ($from, $to) use ($val, $get, $fmt, $last) {
    $cond = "o.type='new' and o.status='delivered' and o.delivered_at between '$from 00:00:00' and '$to 23:59:59'";
    // Đơn mới tính lại từ từng dòng hàng, không dùng cột tổng của đơn
    $rev = (int)$val("select coalesce(sum(i.qty*i.unit_price),0) from dealer_order_item i join dealer_order o on o.id=i.order_id where $cond and o.id>$last") + (int)$val("select coalesce(sum(o.total_amount),0) from dealer_order o where $cond and o.id<=$last");
    $shown = preg_match('~Doanh thu đơn bán</div><div class="v">([^<]*)<~u', $get("/agrimac/reports?from=$from&to=$to"), $m) ? $m[1] : '(không thấy)';
    return [$shown === $fmt($rev), "{$from}→{$to} trang: $shown, tính lại: " . $fmt($rev), $rev];
};
foreach ([date('Y-m-01'), date('Y-m-d', strtotime('-90 days'))] as $from) {
    [$same, $info, $rev] = $check($from, date('Y-m-d'));
    $ok("Báo cáo $info", $same && $rev > 0, $info);
}
$wrong = []; $days = 0;
for ($i = 0; $i < 28; $i++) {
    $d = date('Y-m-d', strtotime('-' . ($i * 2) . ' days'));
    [$same, $info] = $check($d, $d);
    $days++; $same || $wrong[] = $info;
}
$ok("Báo cáo từng ngày khớp ($days ngày)", !$wrong, implode('; ', $wrong));
$ok('công nợ đại lý = tổng sổ', !(int)$val("select count(*) from (select d.id, d.current_debt c, coalesce(sum(case when l.type in ('debit','adjust') then l.amount when l.type='debit_reverse' or l.type='credit' then -l.amount end),0) s from dealer d left join dealer_ledger l on l.dealer_id=d.id where d.id in (select dealer_id from dealer_order where id>$last) group by d.id having c<>s) x"));
$ok('mỗi đơn đã giao có hoa hồng Sale', (int)$val("select count(*) from dealer_order o where o.id>$last and o.status='delivered' and not exists (select 1 from commission c where c.order_id=o.id and c.role='sale')") === 0);
foreach (['dashboard', 'accounting', 'orders', 'dealers', 'suppliers', 'inventory'] as $p) { $c = $get("/agrimac/$p"); $ok("trang $p mở được", strpos($c, 'am-content') !== false && !strpos($c, 'Có lỗi'), strip_tags($c)); }
echo "\n$n trường hợp, $bad sai\n";
exit($bad ? 1 : 0);
