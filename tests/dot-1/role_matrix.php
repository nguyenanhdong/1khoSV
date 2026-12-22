<?php
/**
 * B1: từng vai trò × từng trang và từng thao tác API, kèm thử thêm ?role=admin.
 * Bảng kỳ vọng viết tay theo yêu cầu, cố ý KHÔNG đọc từ AgrimacData::ROLE_ACCESS.
 *   php tests/dot-1/role_matrix.php http://127.0.0.1:9292 admin=admin sale=<user> delivery=<user> assembly=<user>
 */
$base = $argv[1];
$users = [];
foreach (array_slice($argv, 2) as $a) {
    [$role, $user] = explode('=', $a, 2);
    $users[$role] = $user;
}
$A = ['admin']; $S = ['admin', 'sale']; $D = ['admin', 'sale', 'delivery']; $L = ['admin', 'assembly']; $ALL = ['admin', 'sale', 'delivery', 'assembly'];
$pages = [
    'dashboard' => $S, 'crm' => $S, 'orders' => $D, 'assembly' => ['admin', 'sale', 'assembly'], 'warehouse' => ['admin', 'delivery'], 'carriers' => $D,
    'reports' => $A, 'products' => $S, 'inventory' => $ALL, 'dealers' => $S, 'warranty' => $S, 'suppliers' => $S, 'accounting' => $S,
    'accounting-export' => $S, 'users' => $A, 'audit' => $A, 'product-import' => $S, 'product-export' => $S, 'security' => $ALL, 'reviews' => $A, 'redirects' => $A,
];
$legacy = ['banner/index', 'category/index', 'site-content/index', 'product/index'];
$ops = [
    'product.save' => $S, 'category.save' => $S, 'bom.save' => $S, 'part.save' => $S, 'stock.import' => $S, 'stock.export' => $S, 'supplier.save' => $S,
    'supplier.return' => $S, 'supplier.returnNext' => $S, 'supplier.pay' => $S, 'supplier.payVoid' => $S, 'supplier.adjust' => $S, 'dealer.save' => $S,
    'dealer.collect' => $S, 'lead.save' => $S, 'lead.stage' => $S, 'lead.note' => $S, 'order.create' => $S, 'order.approve' => $S, 'order.export' => $D,
    'order.ship' => $D, 'order.receive' => $D, 'order.partsReceive' => $L, 'order.start' => $L, 'order.finish' => $L, 'order.stock' => $D,
    'order.assemblyNote' => $L, 'order.cancel' => $S, 'order.pay' => $S, 'order.payVoid' => $S, 'carrier.save' => $D, 'carrier.delete' => $D,
    'market.status' => $A, 'market.refund' => $A, 'warranty.activate' => $S, 'claim.save' => $S, 'commission.pay' => $S, 'user.create' => $A, 'user.permission' => $A,
    'review.approve' => $A, 'redirect.save' => $A, 'redirect.delete' => $A,
];
function call($url, $user, $post = null)
{
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_HTTPHEADER => ['Origin: ' . preg_replace('~^(https?://[^/]+).*~', '$1', curl_getinfo($c, CURLINFO_EFFECTIVE_URL))], CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIE => $user === null ? '' : 'as=' . rawurlencode($user), CURLOPT_TIMEOUT => 60]);
    if ($post !== null) {
        curl_setopt($c, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    curl_exec($c);
    return curl_getinfo($c, CURLINFO_RESPONSE_CODE);
}
$n = 0; $bad = [];
$check = function ($label, $ok, $code) use (&$n, &$bad) {
    $n++;
    $ok || $bad[] = "$label → HTTP $code";
};
foreach ($users as $role => $user) {
    foreach ($pages as $page => $allowed) {
        foreach (['', '?role=admin'] as $q) {
            $code = call("$base/agrimac/$page$q", $user);
            $check("$role /agrimac/$page$q", in_array($role, $allowed, true) ? $code === 200 : $code === 302, $code);
        }
    }
    foreach ($legacy as $page) {
        foreach (['', '?role=admin'] as $q) {
            $code = call("$base/$page$q", $user);
            $check("$role /$page$q", $role === 'admin' ? $code === 200 : $code === 302, $code);
        }
    }
    foreach ($ops as $op => $allowed) {
        $code = call("$base/agrimac/api?role=admin", $user, ['op' => $op, 'data' => ['id' => 0]]);
        $check("$role API $op", in_array($role, $allowed, true) ? !in_array($code, [302, 400, 403, 500], true) : $code === 403, $code);
    }
}
foreach (array_merge(preg_replace('/^/', 'agrimac/', array_keys($pages)), $legacy) as $page) {
    $code = call("$base/$page?role=admin", null);
    $check("khách /$page", $code === 302, $code);
}
echo "Đã kiểm $n trường hợp, sai " . count($bad) . "\n" . implode("\n", $bad) . "\n";
exit($bad ? 1 : 0);
