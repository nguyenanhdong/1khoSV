<?php
/** Luồng cũ: nhập kho → tạo đơn → duyệt → xuất kho (đơn khách lẻ). php tests/dot-1/order_flow.php <url CMS> <sale> <tên sale> <kho> <mã SP> */
[, $cms, $sale, , $wh, $code] = $argv;
$pdo = (function () { $c = require dirname(__DIR__, 2) . '/common/config/db.php'; return new PDO(preg_replace('/dbname=[^;]+/', 'dbname=' . (getenv('DB') ?: '1kho_test'), $c['dsn']), $c['username'], $c['password']); })();
$stock = function () use ($pdo, $code) { return (int)$pdo->query("select quantity_in_stock from product where code=" . $pdo->quote($code))->fetchColumn(); };
$api = function ($as, $op, $data) use ($cms) {
    $c = curl_init("$cms/agrimac/api");
    curl_setopt_array($c, [CURLOPT_HTTPHEADER => ['Origin: ' . preg_replace('~^(https?://[^/]+).*~', '$1', curl_getinfo($c, CURLINFO_EFFECTIVE_URL))], CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIE => "as=$as", CURLOPT_POSTFIELDS => http_build_query(['op' => $op, 'data' => $data])]);
    $r = curl_exec($c);
    echo curl_getinfo($c, CURLINFO_RESPONSE_CODE) . " $as $op: " . mb_substr(json_decode($r, true)['message'] ?? $r, 0, 160) . ' ' . json_encode(json_decode($r, true)['errors'] ?? [], JSON_UNESCAPED_UNICODE) . "\n";
};
$s0 = $stock();
$api($sale, 'stock.import', ['lines' => [['kind' => 'product', 'item' => $code, 'qty' => 3, 'price' => 100000]]]);
$s1 = $stock();
$api($sale, 'order.create', ['type' => 'new', 'customer' => 'retail', 'customerName' => 'Nguyễn Trường Đức', 'customerPhone' => '0901234567', 'customerAddress' => 'Ấp Bắc', 'items' => [['kind' => 'product', 'product' => $code, 'qty' => 2, 'price' => 500000]]]);
$id = $pdo->query('select code from dealer_order order by id desc limit 1')->fetchColumn();
$api($sale, 'order.approve', ['id' => $id]);
$api($wh, 'order.export', ['id' => $id]);
echo "Tồn: $s0 → nhập 3 → $s1 → xuất 2 → " . $stock() . "\n";
