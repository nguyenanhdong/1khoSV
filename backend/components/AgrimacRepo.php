<?php

namespace backend\components;

use Yii;
use yii\db\Query;
use backend\components\AgrimacData as D;

/**
 * Đọc dữ liệu AgriMac từ DB, trả về mảng đúng định dạng view/JS đang dùng.
 * Khoá hiển thị (id) là mã nghiệp vụ: SP001, LK001, NCC01, DL001, DH2025001...
 */
class AgrimacRepo
{
    private static $cache = [];

    public static function flush()
    {
        self::$cache = [];
    }

    private static function once($key, callable $fn)
    {
        if (!array_key_exists($key, self::$cache)) {
            self::$cache[$key] = $fn();
        }
        return self::$cache[$key];
    }

    public static function vnDate($value, $withTime = false)
    {
        if (empty($value)) {
            return null;
        }
        $ts = is_numeric($value) ? (int)$value : strtotime($value);
        return date($withTime ? 'd/m/Y H:i' : 'd/m/Y', $ts);
    }

    public static function code($prefix, $id, $len = 3)
    {
        return $prefix . str_pad((string)$id, $len, '0', STR_PAD_LEFT);
    }

    /* ---------------- Danh mục gốc ---------------- */

    /** Cây chuyên mục (cha → con), count = số sản phẩm của mục (mục cha gồm cả mục con). */
    /** Thương hiệu đã dùng (gợi ý khi nhập sản phẩm) */
    public static function brands()
    {
        return (new Query())->select('brand')->distinct()->from('product')->where(['is_delete' => 0])->andWhere(['not', ['brand' => null]])->orderBy('brand')->column();
    }

    public static function categories()
    {
        return self::once('categories', function () {
            $counts = (new Query())->select(['n' => 'COUNT(*)', 'category_id'])->from('product')->where(['is_delete' => 0])
                ->groupBy('category_id')->indexBy('category_id')->column();
            $rows = (new Query())->select(['id', 'name', 'parent_id'])->from('category')->where(['is_delete' => 0])
                ->orderBy(['sort_order' => SORT_ASC, 'id' => SORT_ASC])->all();
            $children = [];
            foreach ($rows as $r) {
                $children[(int)$r['parent_id']][] = $r;
            }
            $out = [];
            foreach ($children[0] ?? [] as $parent) {
                $kids = $children[$parent['id']] ?? [];
                $total = (int)($counts[$parent['id']] ?? 0);
                foreach ($kids as $k) {
                    $total += (int)($counts[$k['id']] ?? 0);
                }
                $out[] = ['id' => (string)$parent['id'], 'name' => $parent['name'], 'parent' => null, 'count' => $total];
                foreach ($kids as $k) {
                    $out[] = ['id' => (string)$k['id'], 'name' => $k['name'], 'parent' => (string)$parent['id'], 'count' => (int)($counts[$k['id']] ?? 0)];
                }
            }
            return $out;
        });
    }

    /** Nhà cung cấp + phiếu trả hàng (nhiều dòng) + công nợ phải trả (sổ, phiếu chi) */
    public static function suppliers()
    {
        return self::once('suppliers', function () {
            $items = [];
            foreach ((new Query())->select(['i.*', 'name' => 'COALESCE(p.name, pt.name)', 'code' => 'COALESCE(p.code, pt.code)', 'unit' => 'COALESCE(p.unit, pt.unit)'])
                ->from('supplier_return_item i')
                ->leftJoin('product p', "i.item_type = 'product' AND p.id = i.item_id")
                ->leftJoin('part pt', "i.item_type = 'part' AND pt.id = i.item_id")
                ->orderBy('i.id')->all() as $i) {
                $items[$i['return_id']][] = [
                    'itemType' => $i['item_type'], 'itemId' => $i['code'], 'item' => $i['name'], 'unit' => $i['unit'] ?: 'Cái',
                    'qty' => (int)$i['qty'], 'price' => (int)$i['unit_price'],
                ];
            }
            $returns = [];
            foreach ((new Query())->from('supplier_return')->orderBy(['id' => SORT_DESC])->all() as $r) {
                $lines = $items[$r['id']] ?? [];
                $first = $lines[0] ?? null;
                $returns[$r['supplier_id']][] = [
                    'id' => self::code('TH', $r['id']), 'items' => $lines,
                    'itemType' => $first['itemType'] ?? null,
                    'item' => $first ? $first['item'] . (count($lines) > 1 ? ' +' . (count($lines) - 1) . ' mặt hàng' : '') : '—',
                    'qty' => array_sum(array_column($lines, 'qty')), 'total' => (int)$r['total_amount'], 'deductDebt' => (bool)$r['deduct_debt'],
                    'reason' => $r['reason'], 'status' => $r['status'], 'date' => self::vnDate($r['created_at']),
                ];
            }
            $ledger = [];
            foreach ((new Query())->select(['l.*', 'by' => 'e.fullname', 'voucher' => 'v.code'])->from('supplier_ledger l')
                ->leftJoin('employee e', 'e.id = l.created_by')->leftJoin('stock_voucher v', 'v.id = l.voucher_id')
                ->orderBy(['l.created_at' => SORT_DESC, 'l.id' => SORT_DESC])->all() as $l) {
                $ledger[$l['supplier_id']][] = [
                    'type' => $l['type'], 'amount' => (int)$l['amount'], 'balance' => (int)$l['balance_after'], 'note' => $l['note'],
                    'voucher' => $l['voucher'], 'by' => $l['by'], 'date' => self::vnDate($l['created_at']),
                ];
            }
            $payments = [];
            foreach ((new Query())->select(['p.*', 'by' => 'e.fullname', 'voider' => 'ev.fullname', 'voucher' => 'v.code'])->from('supplier_payment p')
                ->leftJoin('employee e', 'e.id = p.created_by')->leftJoin('employee ev', 'ev.id = p.voided_by')->leftJoin('stock_voucher v', 'v.id = p.voucher_id')
                ->orderBy(['p.paid_at' => SORT_DESC, 'p.id' => SORT_DESC])->all() as $p) {
                $payments[$p['supplier_id']][] = [
                    'code' => $p['code'], 'amount' => (int)$p['amount'], 'method' => $p['method'], 'date' => self::vnDate($p['paid_at']),
                    'note' => $p['note'], 'voucher' => $p['voucher'], 'by' => $p['by'],
                    'voided' => $p['voided_at'] !== null, 'voidReason' => $p['void_reason'], 'voidedBy' => $p['voider'],
                ];
            }
            return array_map(function ($s) use ($returns, $ledger, $payments) {
                return [
                    'id' => $s['code'], 'name' => $s['name'], 'contact' => $s['phone'], 'email' => $s['email'], 'address' => $s['address'],
                    'taxCode' => $s['tax_code'], 'returns' => $returns[$s['id']] ?? [],
                    'debt' => (int)$s['current_debt'], 'debtLog' => $ledger[$s['id']] ?? [], 'payments' => $payments[$s['id']] ?? [],
                ];
            }, (new Query())->from('supplier')->where(['status' => 1])->orderBy('code')->all());
        });
    }

    private static function productQuery()
    {
        return (new Query())->select(['p.*', 'sup_code' => 's.code', 'compat_models' => "(SELECT GROUP_CONCAT(c.model ORDER BY c.model SEPARATOR ', ') FROM product_compat c WHERE c.product_id = p.id)"])->from('product p')
            ->leftJoin('supplier s', 's.id = p.supplier_id')->where(['p.is_delete' => 0]);
    }

    private static function productRow(array $p)
    {
        return [
            'id' => $p['code'], 'name' => $p['name'], 'catId' => (string)$p['category_id'], 'supId' => $p['sup_code'],
            'price' => (int)$p['price'], 'cost' => (int)$p['cost_price'], 'stock' => (int)$p['quantity_in_stock'],
            'priceDiscount' => (int)$p['price_discount'], 'dealerPrice' => (int)($p['price_dealer'] ?? 0), 'unit' => $p['unit'] ?? 'Cái',
            'retailPrice' => (int)$p['price_discount'] > 0 ? (int)$p['price_discount'] : (int)$p['price'],
            'specs' => $p['specs'], 'hp' => $p['horsepower'] !== null ? (int)$p['horsepower'] : null, 'drive' => $p['drive_type'],
            'weight' => $p['weight'] ? (int)$p['weight'] : null, 'sourceType' => $p['source_type'], 'minStock' => (int)$p['min_stock'],
            'description' => (string)$p['description'], 'images' => array_values(array_filter(explode(';', (string)$p['image']))),
            'webShow' => (int)$p['status'], 'slug' => (string)$p['slug'], 'slugLocked' => !empty($p['published_at']) && !empty($p['slug']),
            'metaTitle' => (string)$p['meta_title'], 'metaDescription' => (string)$p['meta_description'],
            'brand' => (string)$p['brand'], 'model' => (string)$p['model'], 'imageAlt' => (string)$p['image_alt'],
            'publishState' => (string)$p['publish_state'], 'publishAt' => $p['publish_at'] ? date('Y-m-d\TH:i', strtotime($p['publish_at'])) : '',
            'productType' => (string)$p['product_type'], 'ogImage' => (string)$p['og_image'], 'canonicalUrl' => (string)$p['canonical_url'], 'noindex' => (int)$p['noindex'],
            'focusKeyword' => (string)$p['focus_keyword'], 'imageAlts' => (string)$p['image_alts'], 'videos' => (string)$p['videos'], 'documents' => (string)$p['documents'],
            'relatedCodes' => (string)$p['related_codes'], 'seoApproved' => (int)$p['seo_approved'], 'compatModels' => (string)$p['compat_models'],
            'priceContact' => (int)$p['price_contact'], 'specTable' => (string)$p['spec_table'], 'faq' => (string)$p['faq'],
        ];
    }

    public static function product($code)
    {
        $row = self::productQuery()->andWhere(['p.code' => (string)$code])->one();
        return $row ? self::productRow($row) : null;
    }

    public static function productsByCodes(array $codes)
    {
        $codes = array_values(array_unique(array_filter($codes)));
        return $codes ? array_map([self::class, 'productRow'], self::productQuery()->andWhere(['p.code' => $codes])->orderBy('p.code')->all()) : [];
    }

    /** Lịch sử đổi giá của một sản phẩm, mới nhất trước */
    public static function priceLog($code)
    {
        $labels = ['price' => 'Giá bán lẻ', 'price_dealer' => 'Giá đại lý', 'cost_price' => 'Giá vốn'];
        return array_map(function ($r) use ($labels) {
            return ['field' => $labels[$r['field']] ?? $r['field'], 'price' => (int)$r['old_value'], 'newPrice' => (int)$r['new_value'], 'by' => $r['by'] ?: '—', 'date' => self::vnDate($r['created_at'], true)];
        }, (new Query())->select(['l.*', 'by' => 'e.fullname'])->from('product_price_log l')->innerJoin('product p', 'p.id = l.product_id')
            ->leftJoin('employee e', 'e.id = l.created_by')->where(['p.code' => (string)$code])->orderBy(['l.id' => SORT_DESC])->limit(50)->all());
    }

    /** Đơn nằm quá STUCK_DAYS ngày ở bước do vai trò này phụ trách (CEO thấy tất cả) */
    public static function stuckOrders($role)
    {
        $rows = (new Query())->from('dealer_order')->select(['code', 'type', 'status', 'since' => 'COALESCE(updated_at, ordered_at)'])
            ->where(['not in', 'status', ['delivered', 'cancelled']])
            ->andWhere(['<', new \yii\db\Expression('COALESCE(updated_at, ordered_at)'), date('Y-m-d H:i:s', strtotime('-' . D::STUCK_DAYS . ' days'))])->orderBy(['since' => SORT_ASC])->all();
        $out = [];
        foreach ($rows as $r) {
            $owners = $r['status'] === 'exported' ? [$r['type'] === 'assembly' ? 'assembly' : 'delivery'] : (D::STATUS_OWNER[$r['status']] ?? []);
            if ($role === 'admin' || in_array($role, $owners, true)) {
                $out[] = ['code' => $r['code'], 'status' => D::orderStatusLabel($r['type'], $r['status']), 'days' => (int)floor((time() - strtotime($r['since'])) / 86400)];
            }
        }
        return $out;
    }

    /** Danh sách có phân trang. $cat là chuyên mục cha thì gồm cả sản phẩm của mục con. */
    public static function productList($q = '', $cat = '', $page = 1, $perPage = 24, $state = '')
    {
        $query = self::productQuery();
        if (isset(D::PUBLISH_STATES[$state])) {
            $query->andWhere(['p.publish_state' => $state]);
        }
        if ($cat !== '' && $cat !== null) {
            $ids = (new Query())->select('id')->from('category')->where(['parent_id' => (int)$cat, 'is_delete' => 0])->column();
            $query->andWhere(['p.category_id' => array_merge([(int)$cat], array_map('intval', $ids))]);
        }
        $q = trim((string)$q);
        if ($q !== '') {
            $query->andWhere(['or', ['like', 'p.name', $q], ['like', 'p.code', $q], ['like', 'p.model', $q]]);
        }
        $total = (int)(clone $query)->count();
        $perPage = max(1, min(100, (int)$perPage));
        $pages = max(1, (int)ceil($total / $perPage));
        $page = max(1, min($pages, (int)$page));
        $rows = $query->orderBy(['p.id' => SORT_DESC])->offset(($page - 1) * $perPage)->limit($perPage)->all();
        return ['rows' => array_map([self::class, 'productRow'], $rows), 'total' => $total, 'page' => $page, 'pages' => $pages, 'perPage' => $perPage];
    }

    /* ---------- Đơn hàng sàn 1kho (bảng `order`, khách mua qua app/web) ---------- */

    private static function marketOrderQuery()
    {
        return (new Query())->from(['o' => 'order'])
            ->leftJoin(['u' => 'user'], 'u.id = o.user_id')
            ->leftJoin(['a' => 'agent'], 'a.id = o.agent_id AND o.agent_id > 0')
            ->leftJoin(['v' => 'voucher'], 'v.id = o.voucher_id AND o.voucher_id > 0');
    }

    /** Số đơn sàn 1kho đang chờ xử lý (trạng thái 0): huy hiệu đỏ ở menu Đơn hàng */
    public static function marketPendingCount()
    {
        return (int)(new Query())->from('order')->where(['status' => 0])->count();
    }

    public static function marketOrderCounts()
    {
        $rows = (new Query())->select(['status', 'n' => 'COUNT(*)'])->from('order')->groupBy('status')->all();
        $counts = array_fill_keys(array_keys(D::MARKET_ORDER_STATUS), 0);
        foreach ($rows as $r) {
            $counts[(int)$r['status']] = (int)$r['n'];
        }
        return $counts;
    }

    public static function marketOrderList($q = '', $status = '', $payment = '', $page = 1, $perPage = 20)
    {
        $query = self::marketOrderQuery();
        if ($status !== '' && $status !== null && isset(D::MARKET_ORDER_STATUS[(int)$status])) {
            $query->andWhere(['o.status' => (int)$status]);
        }
        if ($payment !== '' && $payment !== null && isset(D::MARKET_PAYMENT[(int)$payment])) {
            $query->andWhere(['o.type_payment' => (int)$payment]);
        }
        $q = trim((string)$q);
        if ($q !== '') {
            $idQ = ltrim(preg_replace('/^#|^DS/i', '', $q), '0');
            $productOrders = (new Query())->select('op.order_id')->from(['op' => 'order_product'])
                ->innerJoin(['p' => 'product'], 'p.id = op.product_id')
                ->where(['or', ['like', 'p.name', $q], ['like', 'p.code', $q]]);
            $query->andWhere(['or',
                ctype_digit($idQ) ? ['o.id' => (int)$idQ] : '0=1',
                ['like', 'u.fullname', $q], ['like', 'u.phone', $q], ['like', 'a.fullname', $q],
                ['o.id' => $productOrders],
            ]);
        }
        $total = (int)(clone $query)->count('o.id');
        $perPage = max(1, min(100, (int)$perPage));
        $pages = max(1, (int)ceil($total / $perPage));
        $page = max(1, min($pages, (int)$page));
        $rows = $query->select([
            'o.id', 'o.create_at', 'o.status', 'o.type_payment', 'o.price', 'o.price_voucher', 'o.price_wallet', 'o.fee_ship', 'o.total_price',
            'customer' => 'u.fullname', 'phone' => 'u.phone', 'agent' => 'a.fullname',
        ])->orderBy(['o.id' => SORT_DESC])->offset(($page - 1) * $perPage)->limit($perPage)->all();

        $items = [];
        if ($rows) {
            $lines = (new Query())->select(['op.order_id', 'op.quantity', 'p.name'])->from(['op' => 'order_product'])
                ->leftJoin(['p' => 'product'], 'p.id = op.product_id')
                ->where(['op.order_id' => array_column($rows, 'id')])->orderBy(['op.id' => SORT_ASC])->all();
            foreach ($lines as $l) {
                $items[$l['order_id']][] = $l;
            }
        }
        $out = [];
        foreach ($rows as $r) {
            $lines = $items[$r['id']] ?? [];
            $out[] = [
                'id'       => (int)$r['id'],
                'code'     => '#' . $r['id'],
                'date'     => self::vnDate($r['create_at'], true),
                'customer' => (string)$r['customer'],
                'phone'    => (string)$r['phone'],
                'agent'    => $r['agent'] ?: '1KHO',
                'product'  => $lines ? (string)$lines[0]['name'] : '',
                'lines'    => count($lines),
                'qty'      => array_sum(array_map('intval', array_column($lines, 'quantity'))),
                'total'    => (int)$r['total_price'],
                'payment'  => (int)$r['type_payment'],
                'status'   => (int)$r['status'],
            ];
        }
        return ['rows' => $out, 'total' => $total, 'page' => $page, 'pages' => $pages, 'perPage' => $perPage, 'counts' => self::marketOrderCounts()];
    }

    /** Toàn bộ thông tin một đơn sàn: khách, địa chỉ giao, sản phẩm, thanh toán, voucher, đại lý, huỷ, hoàn tiền. */
    /** Số lượng đơn web đang giữ khỏi kho, theo phiếu xuất trừ phiếu nhập lại. @return array [product_id => số lượng > 0] */
    public static function marketOrderHeld($id)
    {
        $rows = (new Query())->select(['i.item_id', 'n' => "SUM(IF(v.type = 'export', i.qty, -i.qty))"])
            ->from(['v' => 'stock_voucher'])->innerJoin(['i' => 'stock_voucher_item'], 'i.voucher_id = v.id')
            ->where(['v.market_order_id' => (int)$id, 'i.item_type' => 'product'])->groupBy('i.item_id')->all();
        return array_filter(array_map('intval', array_column($rows, 'n', 'item_id')), function ($n) { return $n > 0; });
    }

    public static function marketOrder($id)
    {
        $o = self::marketOrderQuery()->select([
            'o.*', 'customer' => 'u.fullname', 'customer_phone' => 'u.phone', 'customer_address' => 'u.address',
            'customer_district' => 'u.district', 'customer_province' => 'u.province', 'wallet_point' => 'u.wallet_point',
            'agent_name' => 'a.fullname', 'agent_phone' => 'a.phone', 'agent_address' => 'a.address', 'agent_province' => 'a.province',
            'voucher_name' => 'v.name', 'voucher_type_price' => 'v.type_price', 'voucher_price' => 'v.price',
        ])->where(['o.id' => (int)$id])->one();
        if (!$o) {
            return null;
        }
        $address = $o['delivery_address_id'] > 0
            ? (new Query())->from('user_delivery_address')->where(['id' => (int)$o['delivery_address_id']])->one()
            : null;
        $lines = (new Query())->select(['op.*', 'p.code', 'p.name', 'p.image', 'p.is_delete'])->from(['op' => 'order_product'])
            ->leftJoin(['p' => 'product'], 'p.id = op.product_id')->where(['op.order_id' => (int)$o['id']])->orderBy(['op.id' => SORT_ASC])->all();
        $refunds = (new Query())->from('order_refund')->where(['order_id' => (int)$o['id']])->orderBy(['id' => SORT_DESC])->all();
        $join = function (...$parts) {
            return implode(', ', array_filter(array_map('trim', array_map('strval', $parts)), 'strlen'));
        };
        return [
            'id'        => (int)$o['id'],
            'code'      => '#' . $o['id'],
            'status'    => (int)$o['status'],
            'createdAt' => self::vnDate($o['create_at'], true),
            'updatedAt' => self::vnDate($o['updated_at'], true),
            'customer'  => [
                'id' => (int)$o['user_id'], 'name' => (string)$o['customer'], 'phone' => (string)$o['customer_phone'],
                'address' => $join($o['customer_address'], $o['customer_district'], $o['customer_province']),
                'walletPoint' => (int)$o['wallet_point'],
            ],
            'shipping'  => $address ? [
                'name' => (string)$address['fullname'], 'phone' => (string)$address['phone'],
                'address' => $join($address['address'], $address['district'], $address['province']),
            ] : null,
            'deliveryAddressId' => (int)$o['delivery_address_id'],
            'agent'     => $o['agent_id'] > 0 ? [
                'id' => (int)$o['agent_id'], 'name' => (string)$o['agent_name'], 'phone' => (string)$o['agent_phone'],
                'address' => $join($o['agent_address'], $o['agent_province']),
            ] : null,
            'items'     => array_map(function ($l) {
                $images = array_values(array_filter(explode(';', (string)$l['image'])));
                return [
                    'productId' => (int)$l['product_id'], 'code' => (string)$l['code'], 'name' => (string)($l['name'] ?? 'Sản phẩm #' . $l['product_id']),
                    'image' => $images[0] ?? '', 'deleted' => (int)$l['is_delete'] === 1,
                    'priceOrigin' => (int)$l['price_origin'], 'price' => (int)$l['price'], 'qty' => (int)$l['quantity'],
                    'total' => (int)$l['total_price'], 'classificationId' => (int)$l['product_classification_id'],
                ];
            }, $lines),
            'money'     => [
                'price' => (int)$o['price'], 'voucher' => (int)$o['price_voucher'], 'wallet' => (int)$o['price_wallet'],
                'feeShip' => (int)$o['fee_ship'], 'total' => (int)$o['total_price'],
            ],
            'useWallet' => (int)$o['use_wallet_payment'] === 1,
            'voucher'   => $o['voucher_id'] > 0 ? [
                'id' => (int)$o['voucher_id'], 'name' => $o['voucher_name'] !== null ? (string)$o['voucher_name'] : 'Voucher #' . $o['voucher_id'],
                'deleted' => $o['voucher_name'] === null,
                'pointRefundable' => (float)$o['voucher_point_refundable'],
            ] : null,
            'payment'   => (int)$o['type_payment'],
            'paidAt'    => self::vnDate($o['time_payment'], true),
            'reviewed'  => (int)$o['is_review'] === 1,
            'note'      => (string)$o['reason_cancel'],
            'cancel'    => (int)$o['status'] === D::MARKET_ORDER_CANCELLED || $o['time_cancel'] ? [
                'by' => D::MARKET_CANCEL_BY[(int)$o['type_cancel']] ?? null,
                'reason' => (string)$o['reason_cancel'],
                'at' => self::vnDate($o['time_cancel'], true),
            ] : null,
            'stockHeld' => array_sum(self::marketOrderHeld($o['id'])),
            'vouchers'  => (new Query())->select('code')->from('stock_voucher')->where(['market_order_id' => (int)$o['id']])->orderBy('id')->column(),
            'refunds'   => array_map(function ($r) {
                return [
                    'id' => (int)$r['id'], 'amount' => (int)$r['price_refund'],
                    'situation' => D::MARKET_REFUND_SITUATION[(int)$r['type_situation']] ?? '',
                    'reason' => (string)$r['reason'], 'note' => (string)$r['note'],
                    'status' => (int)$r['status'], 'statusLabel' => D::MARKET_REFUND_STATUS[(int)$r['status']] ?? '',
                    'rejectReason' => (string)$r['reason_cancel'],
                    'createdAt' => self::vnDate($r['created_at'], true), 'processedAt' => self::vnDate($r['time_process'], true),
                ];
            }, $refunds),
        ];
    }

    /** Gợi ý cho ô chọn sản phẩm. */
    public static function productSearch($q, $limit = 20)
    {
        $query = self::productQuery();
        $q = trim((string)$q);
        if ($q !== '') {
            $query->andWhere(['or', ['like', 'p.name', $q], ['like', 'p.code', $q]]);
        }
        return array_map([self::class, 'productRow'], $query->orderBy(['p.id' => SORT_DESC])->limit($limit)->all());
    }

    public static function lowStockProducts($limit = 8)
    {
        return array_map([self::class, 'productRow'], self::productQuery()->andWhere('p.quantity_in_stock <= p.min_stock')
            ->orderBy(['p.quantity_in_stock' => SORT_ASC, 'p.id' => SORT_DESC])->limit($limit)->all());
    }

    public static function lowStockCount()
    {
        return (int)self::productQuery()->andWhere('p.quantity_in_stock <= p.min_stock')->count();
    }

    public static function suppliedProducts()
    {
        return array_map([self::class, 'productRow'], self::productQuery()->andWhere(['not', ['p.supplier_id' => null]])->orderBy('p.code')->all());
    }

    public static function stockValue()
    {
        return (int)(new Query())->from('product')->where(['is_delete' => 0])->sum('quantity_in_stock * cost_price');
    }

    public static function parts()
    {
        return self::once('parts', function () {
            $rows = (new Query())->select(['p.*', 'cat' => 'c.name', 'sup_code' => 's.code'])->from('part p')
                ->innerJoin('part_category c', 'c.id = p.category_id')->leftJoin('supplier s', 's.id = p.supplier_id')
                ->where(['p.status' => 1])->orderBy('p.code')->all();
            return array_map(function ($p) {
                return [
                    'id' => $p['code'], 'name' => $p['name'], 'cat' => $p['cat'], 'unit' => $p['unit'], 'cost' => (int)$p['cost_price'],
                    'stock' => (int)$p['stock'], 'minStock' => (int)$p['min_stock'], 'supId' => $p['sup_code'],
                ];
            }, $rows);
        });
    }

    public static function partCategories()
    {
        return (new Query())->select('name')->from('part_category')->where(['status' => 1])->orderBy(['sort_order' => SORT_ASC, 'id' => SORT_ASC])->column();
    }

    /** BOM mặc định theo tên sản phẩm (trang Đơn hàng dùng tên để tra). */
    /** Định mức linh kiện (BOM) / 1 máy của một sản phẩm, kèm tồn kho linh kiện */
    public static function productBom($code)
    {
        return array_map(function ($r) {
            return ['id' => $r['code'], 'name' => $r['name'], 'unit' => $r['unit'], 'qty' => (int)$r['qty'], 'stock' => (int)$r['stock'], 'cost' => (int)$r['cost_price']];
        }, (new Query())->select(['pt.code', 'pt.name', 'pt.unit', 'b.qty', 'pt.stock', 'pt.cost_price'])->from('product_bom b')
            ->innerJoin('product p', 'p.id = b.product_id')->innerJoin('part pt', 'pt.id = b.part_id')
            ->where(['p.code' => $code])->orderBy('b.id')->all());
    }

    public static function defaultBoms()
    {
        return self::once('boms', function () {
            $out = [];
            $rows = (new Query())->select(['product' => 'p.name', 'part' => 'pt.code', 'b.qty'])->from('product_bom b')
                ->innerJoin('product p', 'p.id = b.product_id')->innerJoin('part pt', 'pt.id = b.part_id')->orderBy('b.id')->all();
            foreach ($rows as $r) {
                $out[$r['product']][] = ['id' => $r['part'], 'qty' => (int)$r['qty']];
            }
            return $out;
        });
    }

    public static function dealers()
    {
        return self::once('dealers', function () {
            // Lịch sử công nợ lấy từ sổ (dealer_ledger): debit/adjust tăng nợ, credit (thu tiền) & debit_reverse giảm nợ
            $history = [];
            $ledgerOrders = [];
            $ledger = (new Query())->select(['l.*', 'order_code' => 'o.code'])->from('dealer_ledger l')
                ->leftJoin('dealer_order o', 'o.id = l.order_id')->orderBy(['l.id' => SORT_ASC])->all();
            foreach ($ledger as $l) {
                if ($l['order_id']) {
                    $ledgerOrders[$l['order_id']] = true;
                }
                switch ($l['type']) {
                    case 'credit':
                        $label = 'Thu tiền · ' . $l['method'] . ($l['note'] ? ' · ' . $l['note'] : '');
                        break;
                    case 'debit_reverse':
                        $label = 'Giảm nợ · ' . ($l['note'] ?: $l['order_code']);
                        break;
                    case 'debit':
                        $label = $l['note'] ?: ('Ghi nợ ' . $l['order_code']);
                        break;
                    default:
                        $label = $l['note'] ?: 'Điều chỉnh công nợ';
                }
                $history[$l['dealer_id']][] = [
                    'ts' => strtotime($l['created_at']), 'order' => $label, 'val' => (int)$l['amount'],
                    'payment' => in_array($l['type'], ['credit', 'debit_reverse'], true), 'kind' => $l['type'],
                ];
            }
            // Đơn đại lý (để xem / sửa công nợ từ trang Đại lý)
            $dealerOrders = [];
            $orderRows = (new Query())->select(['o.id', 'o.dealer_id', 'o.code', 'o.status', 'o.total_amount', 'o.debt_mode', 'o.debt_amount', 'o.debt_recorded', 'o.paid_method', 'o.debt_note',
                'at' => 'COALESCE(o.delivered_at, o.ordered_at)',
                'product' => new \yii\db\Expression("(SELECT COALESCE(p.name, pt.name) FROM dealer_order_item i LEFT JOIN product p ON p.id = i.product_id LEFT JOIN part pt ON pt.id = i.part_id WHERE i.order_id = o.id ORDER BY i.id LIMIT 1)"),
                'lines' => new \yii\db\Expression('(SELECT COUNT(*) FROM dealer_order_item i WHERE i.order_id = o.id)')])
                ->from('dealer_order o')
                ->where(['o.type' => 'new'])->andWhere(['not', ['o.dealer_id' => null]])->andWhere(['<>', 'o.status', 'cancelled'])->orderBy(['o.id' => SORT_DESC])->all();
            foreach ($orderRows as $o) {
                // Đơn đã giao trước khi có sổ công nợ theo đơn (dữ liệu cũ) vẫn hiện trong lịch sử
                if ($o['status'] === 'delivered' && !isset($ledgerOrders[$o['id']]) && (int)$o['debt_recorded'] > 0) {
                    $history[$o['dealer_id']][] = ['ts' => strtotime($o['at']), 'order' => $o['code'], 'val' => (int)$o['debt_recorded'], 'payment' => false, 'kind' => 'debit'];
                }
                $dealerOrders[$o['dealer_id']][] = [
                    'id' => $o['code'], 'product' => (string)$o['product'] . ((int)$o['lines'] > 1 ? ' +' . ((int)$o['lines'] - 1) . ' SP' : ''),
                    'status' => $o['status'], 'statusLabel' => D::orderStatusLabel('new', $o['status']), 'date' => self::vnDate($o['at']),
                    'total' => (int)$o['total_amount'], 'debtMode' => $o['debt_mode'], 'debt' => (int)$o['debt_amount'], 'debtRecorded' => (int)$o['debt_recorded'],
                    'paid' => $o['debt_mode'] !== null ? (int)$o['total_amount'] - (int)$o['debt_amount'] : 0,
                    'paidMethod' => $o['paid_method'], 'debtNote' => $o['debt_note'],
                ];
            }
            $rows = (new Query())->select(['d.*', 'province' => 'pr.province_name'])->from('dealer d')
                ->leftJoin('province pr', 'pr.id = d.province_id')->where(['d.status' => 1])->orderBy('d.code')->all();
            return array_map(function ($d) use ($history, $dealerOrders) {
                $h = $history[$d['id']] ?? [];
                usort($h, function ($a, $b) {
                    return $b['ts'] - $a['ts'];
                });
                return [
                    'id' => $d['code'], 'name' => $d['name'], 'province' => $d['province'], 'contact' => $d['phone'], 'contactName' => $d['contact_name'],
                    'level' => D::DEALER_LEVEL_CODES[$d['level']], 'limit' => (int)$d['credit_limit'], 'debt' => (int)$d['current_debt'],
                    'total' => (int)$d['total_purchase'], 'taxCode' => $d['tax_code'], 'address' => $d['address'], 'showOnWeb' => (int)$d['show_on_web'],
                    'history' => array_map(function ($x) {
                        return ['date' => date('d/m', $x['ts']), 'order' => $x['order'], 'val' => $x['val'], 'payment' => $x['payment'], 'kind' => $x['kind']];
                    }, $h),
                    'orders' => $dealerOrders[$d['id']] ?? [],
                ];
            }, $rows);
        });
    }

    /* ---------------- Nhân sự ---------------- */

    /** Nhân viên có vai trò AgriMac (admin hệ thống hiển thị vai trò admin). */
    public static function staff()
    {
        return self::once('staff', function () {
            $roles = (new Query())->select(['user_id', 'item_name'])->from('auth_assignment')->where(['item_name' => array_keys(D::ROLES)])->all();
            $roleOf = [];
            foreach ($roles as $r) {
                $roleOf[$r['user_id']] = $roleOf[$r['user_id']] ?? $r['item_name'];
            }
            $rows = (new Query())->from('employee')->where(['or', ['id' => array_keys($roleOf) ?: [0]], ['is_admin' => 1]])->orderBy('id')->all();
            return array_map(function ($e) use ($roleOf) {
                return [
                    'id' => self::code('U', $e['id'], 2), 'dbId' => (int)$e['id'], 'name' => trim($e['fullname'] ?: $e['username']), 'username' => $e['username'],
                    'role' => $e['is_admin'] ? 'admin' : $roleOf[$e['id']], 'superAdmin' => (bool)$e['is_admin'], 'email' => (string)$e['email'], 'phone' => $e['phone'],
                    'active' => (bool)$e['is_active'], 'login' => $e['last_login'] ? date('d/m H:i', strtotime($e['last_login'])) : '—',
                ];
            }, $rows);
        });
    }

    public static function roleOfUser($userId)
    {
        $user = (new Query())->select(['is_admin'])->from('employee')->where(['id' => $userId])->one();
        if ($user && (int)$user['is_admin'] === 1) {
            return 'admin';
        }
        $role = (new Query())->select('item_name')->from('auth_assignment')
            ->where(['user_id' => $userId, 'item_name' => array_keys(D::ROLES)])->orderBy('id')->scalar();
        return $role ?: null;
    }

    /* ---------------- Đơn hàng ---------------- */

    public static function orders()
    {
        return self::once('orders', function () {
            $rows = (new Query())->select([
                'o.*', 'dealer_code' => 'd.code', 'dealer_name' => 'd.name', 'dealer_phone' => 'd.phone', 'dealer_address' => 'd.address',
                'sale' => 'es.fullname', 'delivery' => 'ed.fullname', 'assembler' => 'ea.fullname', 'claim_code' => 'wc.code',
                'carrier_name' => 'c.name', 'carrier_phone' => 'c.phone', 'carrier_address' => 'c.address',
            ])->from('dealer_order o')
                ->leftJoin('dealer d', 'd.id = o.dealer_id')
                ->leftJoin('employee es', 'es.id = o.sale_id')
                ->leftJoin('employee ed', 'ed.id = o.delivery_id')
                ->leftJoin('employee ea', 'ea.id = o.assembler_id')
                ->leftJoin('warranty_claim wc', 'wc.id = o.claim_id')
                ->leftJoin('carrier c', 'c.id = o.carrier_id')
                ->orderBy(['o.ordered_at' => SORT_DESC, 'o.id' => SORT_DESC])->all();
            $ids = array_column($rows, 'id') ?: [0];

            $items = [];
            $itemProducts = [];
            $itemRows = (new Query())->select([
                'i.*', 'code' => 'COALESCE(p.code, pt.code)', 'name' => 'COALESCE(p.name, pt.name)', 'unit' => 'COALESCE(p.unit, pt.unit)',
            ])->from('dealer_order_item i')
                ->leftJoin('product p', "p.id = i.product_id AND i.item_type = 'product'")->leftJoin('part pt', "pt.id = i.part_id AND i.item_type = 'part'")->where(['i.order_id' => $ids])->orderBy('i.id')->all();
            // Định mức linh kiện (BOM) của các sản phẩm trong đơn → gợi ý "Lấy tự động" cho đơn lắp ráp
            $bomOf = [];
            foreach ((new Query())->select(['b.product_id', 'b.qty', 'code' => 'pt.code', 'name' => 'pt.name', 'unit' => 'pt.unit', 'stock' => 'pt.stock'])
                ->from('product_bom b')->innerJoin('part pt', 'pt.id = b.part_id')->where(['b.product_id' => array_unique(array_column($itemRows, 'product_id')) ?: [0]])->all() as $b) {
                $bomOf[$b['product_id']][] = $b;
            }
            foreach ($itemRows as $i) {
                $itemProducts[$i['order_id']][] = $i;
                $items[$i['order_id']][] = [
                    'kind' => $i['item_type'] ?? 'product', 'productId' => $i['code'], 'name' => $i['name'], 'unit' => $i['unit'] ?: 'Cái', 'qty' => (int)$i['qty'],
                    'price' => (int)$i['unit_price'], 'total' => (int)$i['line_total'], 'gross' => (int)$i['qty'] * (int)$i['unit_price'],
                    'discountType' => $i['discount_type'] ?? 'amount', 'discountValue' => (float)($i['discount_value'] ?? 0), 'discountAmount' => (int)($i['discount_amount'] ?? 0),
                ];
            }
            $parts = [];
            foreach ((new Query())->select(['op.*', 'code' => 'pt.code', 'name' => 'pt.name', 'unit' => 'pt.unit'])->from('dealer_order_part op')
                ->innerJoin('part pt', 'pt.id = op.part_id')->where(['op.order_id' => $ids])->orderBy('op.id')->all() as $b) {
                $parts[$b['order_id']][] = [
                    'id' => $b['code'], 'name' => $b['name'], 'unit' => $b['unit'], 'qty' => (int)$b['qty_per_unit'], 'qtyTotal' => (int)$b['qty_total'],
                    'unitCost' => (int)$b['unit_cost'], 'picked' => (bool)$b['is_picked'],
                ];
            }
            $com = [];
            foreach ((new Query())->select(['order_id', 'role', 'amount' => 'SUM(amount)'])->from('commission')->where(['order_id' => $ids])->groupBy(['order_id', 'role'])->all() as $c) {
                $com[$c['order_id']][$c['role']] = (int)$c['amount'];
            }
            $exports = (new Query())->select(['code', 'order_id'])->from('stock_voucher')
                ->where(['order_id' => $ids, 'type' => 'export'])->indexBy('order_id')->column();
            $imports = (new Query())->select(['code', 'order_id'])->from('stock_voucher')
                ->where(['order_id' => $ids, 'type' => 'import', 'reason' => 'assembly_finish'])->indexBy('order_id')->column();
            $serials = [];
            foreach ((new Query())->select(['order_id', 'serial'])->from('warranty')->where(['order_id' => $ids])->orderBy('id')->all() as $w) {
                $serials[$w['order_id']][] = $w['serial'];
            }

            // Phiếu thu theo đơn (cả phiếu đã huỷ để giữ dấu vết)
            $payments = [];
            foreach ((new Query())->select(['p.*', 'by' => 'e.fullname', 'voider' => 'ev.fullname'])->from('dealer_order_payment p')
                ->leftJoin('employee e', 'e.id = p.created_by')->leftJoin('employee ev', 'ev.id = p.voided_by')
                ->where(['p.order_id' => $ids])->orderBy(['p.paid_at' => SORT_ASC, 'p.id' => SORT_ASC])->all() as $p) {
                $payments[$p['order_id']][] = [
                    'code' => $p['code'], 'amount' => (int)$p['amount'], 'method' => $p['method'], 'date' => self::vnDate($p['paid_at']),
                    'note' => $p['note'], 'by' => $p['by'], 'createdAt' => self::vnDate($p['created_at'], true),
                    'voided' => $p['voided_at'] !== null, 'voidReason' => $p['void_reason'], 'voidedBy' => $p['voider'], 'voidedAt' => self::vnDate($p['voided_at'], true),
                ];
            }
            // Lịch sử thao tác; dòng ghi tiền (phiếu thu: trạng thái không đổi) tách riêng vào payLogs để ẩn với vai trò không xem giá
            $logs = [];
            foreach ((new Query())->select(['l.*', 'by' => 'e.fullname'])->from('dealer_order_log l')->leftJoin('employee e', 'e.id = l.employee_id')
                ->where(['l.order_id' => $ids])->orderBy(['l.id' => SORT_ASC])->all() as $l) {
                $money = $l['from_status'] !== null && $l['from_status'] === $l['to_status'];
                $logs[$l['order_id']][$money ? 'payLogs' : 'logs'][] = [
                    'at' => self::vnDate($l['created_at'], true), 'by' => $l['by'], 'note' => $l['note'],
                    'status' => $l['to_status'], 'changed' => !$money,
                ];
            }
            return array_map(function ($o) use ($items, $parts, $com, $exports, $imports, $serials, $itemProducts, $bomOf, $payments, $logs) {
                $autoParts = [];
                if ($o['type'] === 'assembly') {
                    foreach ($itemProducts[$o['id']] ?? [] as $i) {
                        foreach ($bomOf[$i['product_id']] ?? [] as $b) {
                            $k = $b['code'];
                            $autoParts[$k] = $autoParts[$k] ?? ['part' => $k, 'name' => $b['name'], 'unit' => $b['unit'], 'stock' => (int)$b['stock'], 'qty' => 0];
                            $autoParts[$k]['qty'] += (int)$b['qty'] * (int)$i['qty'];
                        }
                    }
                }
                $lines = $items[$o['id']] ?? [];
                $bom = $parts[$o['id']] ?? [];
                $first = $lines[0] ?? null;
                if ($o['type'] === 'warranty') {
                    $summary = $bom ? $bom[0]['name'] . (count($bom) > 1 ? ' +' . (count($bom) - 1) . ' LK' : '') : 'Chưa chọn linh kiện';
                    $qty = array_sum(array_column($bom, 'qtyTotal'));
                } else {
                    $summary = $first ? $first['name'] . (count($lines) > 1 ? ' +' . (count($lines) - 1) . ' dòng' : '') : '—';
                    $qty = array_sum(array_column($lines, 'qty'));
                }
                $retail = $o['customer_type'] === 'retail';
                $minutes = $o['started_at'] && $o['finished_at'] ? (int)round((strtotime($o['finished_at']) - strtotime($o['started_at'])) / 60) : null;
                return [
                    'id' => $o['code'], 'type' => $o['type'], 'status' => $o['status'], 'statusLabel' => D::orderStatusLabel($o['type'], $o['status']),
                    'customerType' => $o['type'] === 'assembly' ? null : ($retail ? 'retail' : 'dealer'),
                    'dealerId' => $o['dealer_code'],
                    'customer' => $o['type'] === 'assembly' ? 'Lắp ráp nhập kho' : ($retail ? (string)$o['customer_name'] : (string)$o['dealer_name']),
                    'customerPhone' => $retail ? $o['customer_phone'] : $o['dealer_phone'],
                    'customerAddress' => $retail ? $o['customer_address'] : $o['dealer_address'],
                    'items' => $lines, 'parts' => $bom, 'bom' => $bom, 'autoParts' => array_values($autoParts),
                    'product' => $summary, 'productId' => $first['productId'] ?? null, 'qty' => (int)$qty,
                    'total' => (int)$o['total_amount'], 'cost' => (int)$o['total_cost'],
                    'subtotal' => (int)($o['subtotal'] ?? 0) ?: (int)$o['total_amount'], 'discountType' => $o['discount_type'] ?? 'amount',
                    'discountValue' => (float)($o['discount_value'] ?? 0), 'discountAmount' => (int)($o['discount_amount'] ?? 0),
                    'sale' => $o['sale'], 'delivery' => $o['delivery'], 'assembler' => $o['assembler'],
                    'date' => self::vnDate($o['ordered_at']), 'orderedAt' => self::vnDate($o['ordered_at'], true),
                    'approvedAt' => self::vnDate($o['approved_at'], true), 'exportedAt' => self::vnDate($o['exported_at'], true),
                    'partsReceivedAt' => self::vnDate($o['parts_received_at'], true), 'startedAt' => self::vnDate($o['started_at'], true),
                    'finishedAt' => self::vnDate($o['finished_at'], true), 'stockedAt' => self::vnDate($o['stocked_at'], true),
                    'assemblyMinutes' => $minutes, 'startedTs' => $o['started_at'] ? strtotime($o['started_at']) : null,
                    'shippedAt' => self::vnDate($o['shipped_at'], true), 'deliveredAt' => self::vnDate($o['delivered_at'], true),
                    'carrierId' => $o['carrier_id'] ? (int)$o['carrier_id'] : null, 'carrier' => $o['carrier_name'],
                    'carrierPhone' => $o['carrier_phone'], 'carrierAddress' => $o['carrier_address'],
                    'shipImages' => array_values(array_filter((array)json_decode((string)$o['ship_images'], true))),
                    'comSale' => $com[$o['id']]['sale'] ?? 0, 'comDeli' => $com[$o['id']]['delivery'] ?? 0,
                    'warrantyRef' => $o['claim_code'], 'invoiceNo' => $o['invoice_no'], 'invoiceDate' => self::vnDate($o['invoice_date']),
                    'exportCode' => $exports[$o['id']] ?? null, 'importCode' => $imports[$o['id']] ?? null, 'serials' => $serials[$o['id']] ?? [],
                    'receiver' => $o['receiver_name'], 'receiverPhone' => $o['receiver_phone'],
                    'note' => $o['note'], 'deliveryNote' => $o['delivery_note'], 'assemblyNote' => $o['assembly_note'],
                    'cancelReason' => $o['cancel_reason'], 'cancelledAt' => self::vnDate($o['cancelled_at']),
                    'debtMode' => $o['debt_mode'], 'debt' => (int)$o['debt_amount'], 'debtRecorded' => (int)$o['debt_recorded'],
                    'paid' => $o['debt_mode'] !== null ? (int)$o['total_amount'] - (int)$o['debt_amount'] : 0,
                    'paidMethod' => $o['paid_method'], 'debtNote' => $o['debt_note'], 'debtUpdatedAt' => self::vnDate($o['debt_updated_at'], true),
                    'payments' => $payments[$o['id']] ?? [],
                    'logs' => $logs[$o['id']]['logs'] ?? [], 'payLogs' => $logs[$o['id']]['payLogs'] ?? [],
                ];
            }, $rows);
        });
    }

    /* ======================= Báo cáo quản trị (CEO) ======================= */

    /**
     * Số liệu báo cáo cho CEO trong khoảng [from, to] (YYYY-MM-DD), so sánh với kỳ liền trước cùng độ dài.
     * Doanh thu ghi nhận khi khách đã nhận hàng (đơn bán delivered); đơn sàn 1kho khi đã mua (status 3).
     */
    public static function reports($from, $to)
    {
        $start = $from . ' 00:00:00';
        $end = $to . ' 23:59:59';
        $days = (int)round((strtotime($to) - strtotime($from)) / 86400) + 1;
        $prevTo = date('Y-m-d', strtotime($from . ' -1 day'));
        $prevFrom = date('Y-m-d', strtotime($prevTo . ' -' . ($days - 1) . ' days'));

        $sales = function ($s, $e) {
            return (new Query())->from('dealer_order o')->where(['o.type' => 'new', 'o.status' => 'delivered'])
                ->andWhere(['between', 'o.delivered_at', $s, $e]);
        };
        $sum = function ($s, $e) use ($sales) {
            $r = $sales($s, $e)->select([
                'n' => 'COUNT(*)', 'revenue' => 'COALESCE(SUM(o.total_amount),0)', 'cost' => 'COALESCE(SUM(o.total_cost),0)',
                'dealer' => "COALESCE(SUM(CASE WHEN o.customer_type = 'retail' THEN 0 ELSE o.total_amount END),0)",
                'retail' => "COALESCE(SUM(CASE WHEN o.customer_type = 'retail' THEN o.total_amount ELSE 0 END),0)",
            ])->one();
            $market = (new Query())->from('`order`')->where(['status' => 3])->andWhere(['between', 'time_payment', $s, $e])
                ->select(['n' => 'COUNT(*)', 'revenue' => 'COALESCE(SUM(total_price),0)'])->one();
            return [
                'orders' => (int)$r['n'], 'revenue' => (int)$r['revenue'], 'cost' => (int)$r['cost'], 'profit' => (int)$r['revenue'] - (int)$r['cost'],
                'dealer' => (int)$r['dealer'], 'retail' => (int)$r['retail'], 'marketOrders' => (int)$market['n'], 'market' => (int)$market['revenue'],
            ];
        };
        $cur = $sum($start, $end);
        $prev = $sum($prevFrom . ' 00:00:00', $prevTo . ' 23:59:59');
        $newOrders = (int)(new Query())->from('dealer_order')->where(['type' => 'new'])->andWhere(['<>', 'status', 'cancelled'])
            ->andWhere(['between', 'ordered_at', $start, $end])->count();
        $cancelled = (int)(new Query())->from('dealer_order')->where(['status' => 'cancelled'])->andWhere(['between', 'cancelled_at', $start, $end])->count();

        // Doanh thu theo ngày (≤ 62 ngày) hoặc theo tháng
        $byMonth = $days > 62;
        $fmt = $byMonth ? '%Y-%m' : '%Y-%m-%d';
        $trendRows = $sales($start, $end)->select(['k' => new \yii\db\Expression("DATE_FORMAT(o.delivered_at, '$fmt')"), 'revenue' => 'SUM(o.total_amount)', 'profit' => 'SUM(o.total_amount - o.total_cost)'])
            ->groupBy('k')->indexBy('k')->all();
        $trend = [];
        for ($t = strtotime($from); $t <= strtotime($to); $t = strtotime($byMonth ? '+1 month' : '+1 day', $t)) {
            $k = date($byMonth ? 'Y-m' : 'Y-m-d', $t);
            $trend[] = ['label' => date($byMonth ? 'm/Y' : 'd/m', $t), 'revenue' => (int)($trendRows[$k]['revenue'] ?? 0), 'profit' => (int)($trendRows[$k]['profit'] ?? 0)];
            if ($byMonth) {
                $t = strtotime(date('Y-m-01', $t));
            }
        }

        // Hiệu suất Sales
        $saleRows = $sales($start, $end)->select(['o.sale_id', 'n' => 'COUNT(*)', 'revenue' => 'SUM(o.total_amount)', 'profit' => 'SUM(o.total_amount - o.total_cost)'])
            ->groupBy('o.sale_id')->indexBy('sale_id')->all();
        $leadRows = (new Query())->from('crm_lead')->select(['sale_id', 'n' => 'COUNT(*)', 'won' => "SUM(stage = 'won')"])
            ->where(['between', 'created_at', $start, $end])->groupBy('sale_id')->indexBy('sale_id')->all();
        $comRows = (new Query())->from('commission c')->innerJoin('dealer_order o', 'o.id = c.order_id')
            ->select(['c.employee_id', 'amount' => 'SUM(c.amount)'])->where(['c.role' => 'sale'])->andWhere(['between', 'o.delivered_at', $start, $end])
            ->groupBy('c.employee_id')->indexBy('employee_id')->all();
        $salesPeople = [];
        foreach (self::staff() as $u) {
            if ($u['role'] !== 'sale') {
                continue;
            }
            $id = $u['dbId'];
            $leads = (int)($leadRows[$id]['n'] ?? 0);
            $salesPeople[] = [
                'name' => $u['name'], 'orders' => (int)($saleRows[$id]['n'] ?? 0), 'revenue' => (int)($saleRows[$id]['revenue'] ?? 0),
                'profit' => (int)($saleRows[$id]['profit'] ?? 0), 'leads' => $leads, 'won' => (int)($leadRows[$id]['won'] ?? 0),
                'winRate' => $leads ? round(($leadRows[$id]['won'] ?? 0) / $leads * 100) : null, 'commission' => (int)($comRows[$id]['amount'] ?? 0),
            ];
        }
        usort($salesPeople, function ($a, $b) {
            return $b['revenue'] <=> $a['revenue'];
        });

        // Top sản phẩm / đại lý
        $topProducts = (new Query())->from('dealer_order_item i')->innerJoin('dealer_order o', 'o.id = i.order_id')->innerJoin('product p', 'p.id = i.product_id')
            ->select(['code' => 'p.code', 'name' => 'p.name', 'qty' => 'SUM(i.qty)', 'revenue' => 'SUM(CASE WHEN o.subtotal > 0 THEN ROUND(i.line_total * o.total_amount / o.subtotal) ELSE i.line_total END)', 'cost' => 'SUM(i.qty * p.cost_price)'])
            ->where(['o.type' => 'new', 'o.status' => 'delivered'])->andWhere(['between', 'o.delivered_at', $start, $end])
            ->groupBy('p.id')->orderBy(['revenue' => SORT_DESC])->limit(10)->all();
        $topDealers = $sales($start, $end)->innerJoin('dealer d', 'd.id = o.dealer_id')
            ->select(['code' => 'd.code', 'name' => 'd.name', 'n' => 'COUNT(*)', 'revenue' => 'SUM(o.total_amount)', 'debt' => 'd.current_debt', 'limit' => 'd.credit_limit'])
            ->groupBy('d.id')->orderBy(['revenue' => SORT_DESC])->limit(10)->all();

        // Công nợ
        $debtNow = (new Query())->from('dealer')->where(['status' => 1])
            ->select(['total' => 'COALESCE(SUM(current_debt),0)', 'over' => 'SUM(current_debt > credit_limit)', 'debtors' => 'SUM(current_debt > 0)'])->one();
        $ledger = (new Query())->from('dealer_ledger')->where(['between', 'created_at', $start, $end])
            ->select(['debit' => "COALESCE(SUM(CASE WHEN type IN ('debit','adjust') THEN amount ELSE 0 END),0)",
                      'reverse' => "COALESCE(SUM(CASE WHEN type = 'debit_reverse' THEN amount ELSE 0 END),0)",
                      'collected' => "COALESCE(SUM(CASE WHEN type = 'credit' AND order_id IS NULL THEN amount ELSE 0 END),0)"])->one();
        // Đã thu = thu chung trên sổ đại lý + phiếu thu theo đơn (kể cả thu trước khi giao)
        $ledger['collected'] = (int)$ledger['collected'] + (int)(new Query())->from('dealer_order_payment')
            ->where(['voided_at' => null])->andWhere(['between', 'paid_at', substr($start, 0, 10), substr($end, 0, 10)])->sum('amount');
        // Công nợ phải trả nhà cung cấp
        $payable = (new Query())->from('supplier')->where(['status' => 1])
            ->select(['total' => 'COALESCE(SUM(GREATEST(current_debt, 0)),0)', 'n' => 'SUM(current_debt > 0)'])->one();
        $payableFlow = (new Query())->from('supplier_ledger')->where(['between', 'created_at', $start, $end])
            ->select(['added' => "COALESCE(SUM(CASE WHEN type IN ('import','adjust','payment_void') AND amount > 0 THEN amount ELSE 0 END),0)",
                      'paid' => "COALESCE(SUM(CASE WHEN type = 'payment' THEN -amount WHEN type = 'payment_void' THEN -amount ELSE 0 END),0)"])->one();
        $overDealers = (new Query())->from('dealer')->where(['status' => 1])->andWhere('current_debt > credit_limit')
            ->select(['code', 'name', 'debt' => 'current_debt', 'limit' => 'credit_limit'])->orderBy(['current_debt' => SORT_DESC])->all();

        // Vận hành: đơn đang ở từng bước + thời gian trung bình các bước (giờ)
        $pipeline = [];
        foreach ((new Query())->from('dealer_order')->select(['type', 'status', 'n' => 'COUNT(*)'])
                     ->where(['not in', 'status', ['delivered', 'cancelled']])->groupBy(['type', 'status'])->all() as $r) {
            $pipeline[$r['type']][$r['status']] = (int)$r['n'];
        }
        $avgHours = function ($a, $b, $type) use ($start, $end) {
            $v = (new Query())->from('dealer_order')->where(['type' => $type])->andWhere(['not', [$a => null]])->andWhere(['not', [$b => null]])
                ->andWhere(['between', $b, $start, $end])->average("TIMESTAMPDIFF(MINUTE, $a, $b)");
            return $v === null ? null : round($v / 60, 1);
        };
        $leadTimes = [
            ['Tạo đơn → Duyệt', $avgHours('ordered_at', 'approved_at', 'new')],
            ['Duyệt → Xuất kho', $avgHours('approved_at', 'exported_at', 'new')],
            ['Xuất kho → Gửi nhà xe', $avgHours('exported_at', 'shipped_at', 'new')],
            ['Gửi nhà xe → Khách nhận', $avgHours('shipped_at', 'delivered_at', 'new')],
            ['Tổng: Tạo đơn → Khách nhận', $avgHours('ordered_at', 'delivered_at', 'new')],
        ];
        // Đơn tồn quá 3 ngày ở một bước (đang xử lý)
        $stuckRows = (new Query())->from('dealer_order')->select(['code', 'type', 'status', 'since' => 'COALESCE(updated_at, ordered_at)'])
            ->where(['not in', 'status', ['delivered', 'cancelled']])->andWhere(['<', new \yii\db\Expression('COALESCE(updated_at, ordered_at)'), date('Y-m-d H:i:s', strtotime('-' . D::STUCK_DAYS . ' days'))])
            ->orderBy(['since' => SORT_ASC])->limit(15)->all();
        $stuckRows = array_map(function ($r) {
            return ['code' => $r['code'], 'type' => $r['type'], 'status' => D::orderStatusLabel($r['type'], $r['status']),
                    'days' => (int)floor((time() - strtotime($r['since'])) / 86400)];
        }, $stuckRows);

        // Lắp ráp
        $asm = (new Query())->from('dealer_order o')->where(['o.type' => 'assembly'])->andWhere(['between', 'o.finished_at', $start, $end]);
        $asmTotal = (clone $asm)->select(['n' => 'COUNT(*)', 'minutes' => 'SUM(TIMESTAMPDIFF(MINUTE, o.started_at, o.finished_at))',
            'units' => '(SELECT COALESCE(SUM(i.qty),0) FROM dealer_order_item i WHERE i.order_id IN (SELECT o2.id FROM dealer_order o2 WHERE o2.type = \'assembly\' AND o2.finished_at BETWEEN :s AND :e))'])
            ->addParams([':s' => $start, ':e' => $end])->one();
        $asmByWorker = (clone $asm)->leftJoin('employee e', 'e.id = o.assembler_id')
            ->select(['name' => 'e.fullname', 'n' => 'COUNT(*)', 'minutes' => 'SUM(TIMESTAMPDIFF(MINUTE, o.started_at, o.finished_at))',
                      'units' => 'SUM((SELECT SUM(i.qty) FROM dealer_order_item i WHERE i.order_id = o.id))'])
            ->groupBy('o.assembler_id')->orderBy(['units' => SORT_DESC])->all();
        $asmByWorker = array_map(function ($r) {
            return ['name' => $r['name'] ?: '—', 'orders' => (int)$r['n'], 'units' => (int)$r['units'], 'minutes' => (int)$r['minutes'],
                    'perUnit' => $r['units'] > 0 ? (int)round($r['minutes'] / $r['units']) : null];
        }, $asmByWorker);
        $asmStocked = (int)(new Query())->from('dealer_order o')->innerJoin('dealer_order_item i', 'i.order_id = o.id')
            ->where(['o.type' => 'assembly'])->andWhere(['between', 'o.stocked_at', $start, $end])->sum('i.qty');

        // Giao hàng theo nhà xe / nhân viên
        $byCarrier = (new Query())->from('dealer_order o')->innerJoin('carrier c', 'c.id = o.carrier_id')
            ->select(['name' => 'c.name', 'n' => 'COUNT(*)', 'hours' => 'AVG(CASE WHEN o.delivered_at IS NOT NULL THEN TIMESTAMPDIFF(MINUTE, o.shipped_at, o.delivered_at) END) / 60',
                      'open' => "SUM(o.status = 'shipping')"])
            ->where(['between', 'o.shipped_at', $start, $end])->groupBy('c.id')->orderBy(['n' => SORT_DESC])->all();
        $byDriver = (new Query())->from('dealer_order o')->innerJoin('employee e', 'e.id = o.delivery_id')
            ->select(['name' => 'e.fullname', 'n' => 'COUNT(*)', 'done' => "SUM(o.status = 'delivered')"])
            ->where(['between', 'o.shipped_at', $start, $end])->groupBy('o.delivery_id')->orderBy(['n' => SORT_DESC])->all();

        // Kho
        $stock = [
            'productValue' => (int)(new Query())->from('product')->where(['is_delete' => 0])->sum('quantity_in_stock * cost_price'),
            'partValue' => (int)(new Query())->from('part')->sum('stock * cost_price'),
            'lowProducts' => self::lowStockCount(),
            'lowParts' => (int)(new Query())->from('part')->where('stock <= min_stock')->count(),
        ];
        $topParts = (new Query())->from('stock_voucher_item vi')->innerJoin('stock_voucher v', 'v.id = vi.voucher_id')->innerJoin('part pt', 'pt.id = vi.item_id')
            ->select(['name' => 'pt.name', 'qty' => 'SUM(vi.qty)', 'value' => 'SUM(vi.qty * vi.unit_price)'])
            ->where(['vi.item_type' => 'part', 'v.type' => 'export'])->andWhere(['between', 'v.created_at', $start, $end])
            ->groupBy('pt.id')->orderBy(['qty' => SORT_DESC])->limit(8)->all();

        // Bảo hành
        $warranty = [
            'orders' => (int)(new Query())->from('dealer_order')->where(['type' => 'warranty'])->andWhere(['between', 'ordered_at', $start, $end])->count(),
            'cost' => (int)(new Query())->from('dealer_order')->where(['type' => 'warranty'])->andWhere(['between', 'exported_at', $start, $end])->sum('total_cost'),
            'claims' => (int)(new Query())->from('warranty_claim')->where(['between', 'created_at', $start, $end])->count(),
            'openClaims' => (int)(new Query())->from('warranty_claim')->where(['status' => ['pending', 'processing']])->count(),
            'activated' => (int)(new Query())->from('warranty')->where(['between', 'activated_at', $start, $end])->count(),
        ];
        $claimProducts = (new Query())->from('warranty_claim c')->innerJoin('warranty w', 'w.id = c.warranty_id')->innerJoin('product p', 'p.id = w.product_id')
            ->select(['name' => 'p.name', 'n' => 'COUNT(*)'])->where(['between', 'c.created_at', $start, $end])
            ->groupBy('p.id')->orderBy(['n' => SORT_DESC])->limit(5)->all();

        // CRM
        $crm = (new Query())->from('crm_lead')->where(['between', 'created_at', $start, $end])
            ->select(['n' => 'COUNT(*)', 'won' => "SUM(stage = 'won')", 'lost' => "SUM(stage = 'lost')", 'value' => "COALESCE(SUM(CASE WHEN stage NOT IN ('won','lost') THEN expected_value ELSE 0 END),0)"])->one();

        return [
            'from' => $from, 'to' => $to, 'prevFrom' => $prevFrom, 'prevTo' => $prevTo, 'days' => $days,
            'kpi' => [
                'current' => $cur, 'previous' => $prev, 'newOrders' => $newOrders, 'cancelled' => $cancelled,
                'avgOrder' => $cur['orders'] ? (int)round($cur['revenue'] / $cur['orders']) : 0,
                'margin' => $cur['revenue'] ? round($cur['profit'] / $cur['revenue'] * 100, 1) : null,
            ],
            'trend' => $trend, 'trendByMonth' => $byMonth,
            'salesPeople' => $salesPeople,
            'topProducts' => array_map(function ($r) {
                return ['code' => $r['code'], 'name' => $r['name'], 'qty' => (int)$r['qty'], 'revenue' => (int)$r['revenue'], 'profit' => (int)$r['revenue'] - (int)$r['cost']];
            }, $topProducts),
            'topDealers' => array_map(function ($r) {
                return ['code' => $r['code'], 'name' => $r['name'], 'orders' => (int)$r['n'], 'revenue' => (int)$r['revenue'], 'debt' => (int)$r['debt'], 'limit' => (int)$r['limit']];
            }, $topDealers),
            'debt' => [
                'total' => (int)$debtNow['total'], 'over' => (int)$debtNow['over'], 'debtors' => (int)$debtNow['debtors'],
                'added' => (int)$ledger['debit'] - (int)$ledger['reverse'], 'collected' => (int)$ledger['collected'],
                'overDealers' => array_map(function ($r) {
                    return ['code' => $r['code'], 'name' => $r['name'], 'debt' => (int)$r['debt'], 'limit' => (int)$r['limit']];
                }, $overDealers),
            ],
            'payable' => ['total' => (int)$payable['total'], 'suppliers' => (int)$payable['n'], 'added' => (int)$payableFlow['added'], 'paid' => (int)$payableFlow['paid']],
            'pipeline' => $pipeline, 'leadTimes' => $leadTimes, 'stuck' => $stuckRows,
            'assembly' => [
                'orders' => (int)$asmTotal['n'], 'units' => (int)$asmTotal['units'], 'minutes' => (int)$asmTotal['minutes'],
                'perUnit' => $asmTotal['units'] > 0 ? (int)round($asmTotal['minutes'] / $asmTotal['units']) : null,
                'stocked' => $asmStocked, 'byWorker' => $asmByWorker,
            ],
            'carriers' => array_map(function ($r) {
                return ['name' => $r['name'], 'orders' => (int)$r['n'], 'hours' => $r['hours'] !== null ? round($r['hours'], 1) : null, 'open' => (int)$r['open']];
            }, $byCarrier),
            'drivers' => array_map(function ($r) {
                return ['name' => $r['name'], 'orders' => (int)$r['n'], 'done' => (int)$r['done']];
            }, $byDriver),
            'stock' => $stock,
            'topParts' => array_map(function ($r) {
                return ['name' => $r['name'], 'qty' => (int)$r['qty'], 'value' => (int)$r['value']];
            }, $topParts),
            'warranty' => $warranty,
            'claimProducts' => array_map(function ($r) {
                return ['name' => $r['name'], 'claims' => (int)$r['n']];
            }, $claimProducts),
            'crm' => ['leads' => (int)$crm['n'], 'won' => (int)$crm['won'], 'lost' => (int)$crm['lost'], 'pipelineValue' => (int)$crm['value'],
                      'winRate' => (int)$crm['n'] ? round($crm['won'] / $crm['n'] * 100) : null],
        ];
    }

    /** Nhà xe đang dùng (chưa xoá) */
    public static function carriers()
    {
        $used = (new Query())->select(['carrier_id', 'n' => 'COUNT(*)', 'last' => 'MAX(shipped_at)'])->from('dealer_order')
            ->where(['not', ['carrier_id' => null]])->groupBy('carrier_id')->indexBy('carrier_id')->all();
        return array_map(function ($c) use ($used) {
            return [
                'id' => (int)$c['id'], 'name' => $c['name'], 'phone' => (string)$c['phone'], 'address' => (string)$c['address'], 'note' => (string)$c['note'],
                'orders' => (int)($used[$c['id']]['n'] ?? 0), 'lastShipped' => self::vnDate($used[$c['id']]['last'] ?? null),
            ];
        }, (new Query())->from('carrier')->where(['is_delete' => 0])->orderBy(['name' => SORT_ASC])->all());
    }

    public static function order($code)
    {
        foreach (self::orders() as $o) {
            if ($o['id'] === $code) {
                return $o;
            }
        }
        return null;
    }

    public static function dealer($code)
    {
        foreach (self::dealers() as $d) {
            if ($d['id'] === $code) {
                return $d;
            }
        }
        return null;
    }

    /* ---------------- CRM ---------------- */

    /** @param int|null $saleId chỉ lấy lead của Sale này (null = tất cả) */
    public static function leads($saleId = null)
    {
        $notes = [];
        $noteQuery = (new Query())->select('n.*')->from('crm_lead_note n')->orderBy('n.created_at');
        if ($saleId !== null) {
            $noteQuery->innerJoin('crm_lead l', 'l.id = n.lead_id')->where(['l.sale_id' => (int)$saleId]);
        }
        foreach ($noteQuery->all() as $n) {
            $notes[$n['lead_id']][] = ['d' => date('d/m', strtotime($n['created_at'])), 't' => $n['content']];
        }
        $rows = (new Query())->select(['l.*', 'dealer' => 'd.code', 'product' => 'p.name', 'sale' => 'e.fullname'])->from('crm_lead l')
            ->leftJoin('dealer d', 'd.id = l.dealer_id')->leftJoin('product p', 'p.id = l.product_id')->leftJoin('employee e', 'e.id = l.sale_id')
            ->where(['<>', 'l.stage', 'lost'])->andFilterWhere(['l.sale_id' => $saleId])->orderBy('l.id')->all();
        return array_map(function ($l) use ($notes) {
            return [
                'id' => self::code('L', $l['id']), 'name' => $l['name'], 'phone' => $l['phone'], 'dealer' => $l['dealer'],
                'stage' => D::LEAD_STAGE_CODES[$l['stage']], 'sale' => $l['sale'], 'product' => $l['product'],
                'web' => $l['source'] === 'web', 'province' => (string)$l['province'], 'sourceUrl' => (string)$l['source_url'],
                'value' => (int)$l['expected_value'], 'notes' => $notes[$l['id']] ?? [],
            ];
        }, $rows);
    }

    /* ---------------- Bảo hành ---------------- */

    private static function warrantyRow(array $w)
    {
        return [
            'id' => self::code('BH', $w['id']), 'qr' => $w['qr_token'], 'serial' => $w['serial'], 'prodName' => $w['product'], 'dealer' => $w['dealer'],
            'custName' => $w['customer_name'], 'phone' => $w['customer_phone'], 'activatedAt' => self::vnDate($w['activated_at'], true),
            'expires' => self::vnDate($w['expires_at']), 'status' => $w['status'], 'claims' => (int)$w['claim_count'],
        ];
    }

    private static function warrantyQuery()
    {
        return (new Query())->select(['w.*', 'product' => 'p.name', 'dealer' => 'd.code'])->from('warranty w')
            ->innerJoin('product p', 'p.id = w.product_id')->leftJoin('dealer d', 'd.id = w.dealer_id');
    }

    public static function warranties()
    {
        return array_map([self::class, 'warrantyRow'], self::warrantyQuery()->orderBy('w.id')->all());
    }

    public static function warrantyByQr($token)
    {
        $row = self::warrantyQuery()->where(['w.qr_token' => (string)$token])->one();
        return $row ? self::warrantyRow($row) : null;
    }

    public static function claims()
    {
        $rows = (new Query())->select(['c.*', 'w.serial', 'cust' => 'w.customer_name', 'prod' => 'p.name', 'assignee' => 'e.fullname', 'order_code' => 'o.code'])
            ->from('warranty_claim c')->innerJoin('warranty w', 'w.id = c.warranty_id')->innerJoin('product p', 'p.id = w.product_id')
            ->leftJoin('employee e', 'e.id = c.assignee_id')->leftJoin('dealer_order o', 'o.id = c.order_id')
            ->orderBy(['c.id' => SORT_DESC])->all();
        return array_map(function ($c) {
            return [
                'id' => $c['code'], 'wId' => self::code('BH', $c['warranty_id']), 'cust' => $c['cust'], 'serial' => $c['serial'], 'prod' => $c['prod'],
                'issue' => $c['issue'], 'created' => self::vnDate($c['created_at']), 'status' => $c['status'], 'assignee' => $c['assignee'],
                'note' => $c['note'], 'resolved' => self::vnDate($c['resolved_at']), 'orderId' => $c['order_code'],
            ];
        }, $rows);
    }

    /* ---------------- Kho ---------------- */

    public static function stockTransactions()
    {
        $rows = (new Query())->select([
            'v.code', 'v.type', 'v.reason', 'v.note', 'v.created_at', 'i.item_type', 'i.qty', 'i.unit_price',
            'item' => 'COALESCE(p.name, pt.name)', 'supplier' => 's.name', 'order_code' => 'o.code', 'v.market_order_id',
        ])->from('stock_voucher v')->innerJoin('stock_voucher_item i', 'i.voucher_id = v.id')
            ->leftJoin('product p', "i.item_type = 'product' AND p.id = i.item_id")
            ->leftJoin('part pt', "i.item_type = 'part' AND pt.id = i.item_id")
            ->leftJoin('supplier s', 's.id = v.supplier_id')->leftJoin('dealer_order o', 'o.id = v.order_id')
            ->orderBy(['v.created_at' => SORT_DESC, 'v.id' => SORT_DESC, 'i.id' => SORT_ASC])->limit(300)->all();
        return array_map(function ($r) {
            return [
                'id' => $r['code'], 'type' => $r['type'] === 'import' ? 'import' : 'export', 'itemType' => $r['item_type'], 'prod' => $r['item'],
                'qty' => (int)$r['qty'], 'ref' => $r['supplier'] ?: ($r['order_code'] ?: ($r['market_order_id'] ? 'Đơn web #' . $r['market_order_id'] : '—')), 'date' => self::vnDate($r['created_at']),
                'price' => (int)$r['unit_price'], 'reason' => $r['reason'] === 'purchase' ? null : $r['reason'], 'note' => $r['note'], 'web' => (bool)$r['market_order_id'],
            ];
        }, $rows);
    }

    /* ---------------- Kế toán ---------------- */

    public static function commissions()
    {
        $rows = (new Query())->select(['c.employee_id', 'c.role', 'name' => 'e.fullname', 'base' => 'SUM(c.base_amount)', 'amount' => 'SUM(c.amount)',
            'orders' => "GROUP_CONCAT(o.code ORDER BY o.code SEPARATOR ',')"])
            ->from('commission c')->innerJoin('employee e', 'e.id = c.employee_id')->innerJoin('dealer_order o', 'o.id = c.order_id')
            ->groupBy(['c.employee_id', 'c.role'])->orderBy(['c.role' => SORT_DESC, 'e.fullname' => SORT_ASC])->all();
        $payouts = [];
        foreach ((new Query())->from('commission_payout')->orderBy('paid_at')->all() as $p) {
            $payouts[$p['employee_id'] . '|' . $p['role']][] = ['date' => self::vnDate($p['paid_at']), 'amount' => (int)$p['amount'], 'method' => $p['method'], 'note' => $p['note']];
        }
        return array_map(function ($r) use ($payouts) {
            $list = $payouts[$r['employee_id'] . '|' . $r['role']] ?? [];
            return [
                'employeeId' => (int)$r['employee_id'], 'name' => $r['name'], 'role' => $r['role'], 'orders' => explode(',', $r['orders']),
                'base' => (int)$r['base'], 'amount' => (int)$r['amount'], 'paid' => array_sum(array_column($list, 'amount')), 'payouts' => $list,
            ];
        }, $rows);
    }

    /* ---------------- Ẩn giá với Kho vận / Lắp ráp ---------------- */

    /** Khoá chứa tiền: giá bán/vốn, giá trị đơn, chiết khấu, công nợ, thanh toán, hoa hồng */
    const PRICE_KEYS = [
        'price', 'cost', 'total', 'subtotal', 'gross', 'discountType', 'discountValue', 'discountAmount',
        'debt', 'debtMode', 'debtRecorded', 'paid', 'paidMethod', 'debtNote', 'debtUpdatedAt', 'payments',
        'comSale', 'comDeli', 'retailPrice', 'dealerPrice', 'priceDiscount', 'unitCost', 'limit', 'stockValue',
        'history', 'val', 'amount', 'balance', 'payLogs', 'debtLog',
    ];

    /** Bỏ mọi khoá tiền (đệ quy). Dùng cho dữ liệu gửi xuống trình duyệt của vai trò không được xem giá. */
    public static function hidePrices($data)
    {
        if (!is_array($data)) {
            return $data;
        }
        $out = [];
        foreach ($data as $k => $v) {
            if (is_string($k) && in_array($k, self::PRICE_KEYS, true)) {
                continue;
            }
            $out[$k] = is_array($v) ? self::hidePrices($v) : $v;
        }
        return $out;
    }

    /** Đại lý rút gọn (không công nợ / lịch sử / đơn) cho vai trò không xem giá */
    private static function dealersBasic()
    {
        return array_map(function ($d) {
            return array_intersect_key($d, array_flip(['id', 'name', 'province', 'contact', 'contactName', 'address']));
        }, self::dealers());
    }

    /* ---------------- Dữ liệu chung cho JS ---------------- */

    public static function clientConfig($role)
    {
        $price = D::canSeePrice($role);
        $config = [
            'canSeePrice' => $price,
            'role'        => $role,
            'pages'       => array_keys(D::menuFor($role)),
            'staff'       => self::staff(),
            'orderStatus' => D::ORDER_STATUS,
            'orderTypes'  => D::ORDER_TYPES,
            'orderFlows'  => D::ORDER_FLOWS,
            'productUnits' => D::PRODUCT_UNITS,
            'debtModes'   => D::DEBT_MODES,
            'paidMethods' => D::PAID_METHODS,
            'leadSale'    => AgrimacAuth::leadSaleScope() !== null ? trim((string)(Yii::$app->user->identity->fullname ?? '')) : null,
            'commission'  => D::COMMISSION_RATES,
            'leadStages'  => D::LEAD_STAGES,
            'dealers'     => D::indexBy($price ? self::dealers() : self::dealersBasic()),
            'parts'       => self::parts(),
            'defaultBoms' => (object)self::defaultBoms(),
            'apiUrl'      => \yii\helpers\Url::to(['agrimac/api']),
            'lookupUrl'   => \yii\helpers\Url::to(['agrimac/lookup']),
            'shipUploadUrl' => \yii\helpers\Url::to(['agrimac/upload-ship-image']),
            'shipImageMax'  => D::SHIP_IMAGE_MAX,
            'me'          => ['id' => (int)Yii::$app->user->id, 'name' => trim((string)(Yii::$app->user->identity->fullname ?? '') ?: (string)(Yii::$app->user->identity->username ?? ''))],
        ];
        return $price ? $config : self::hidePrices($config);
    }
}
