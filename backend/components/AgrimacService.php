<?php

namespace backend\components;

use Yii;
use yii\db\Expression;
use yii\db\Query;
use backend\components\AgrimacData as D;
use backend\components\AgrimacRepo as R;
use backend\components\AgrimacValidationException as Invalid;

/**
 * Ghi dữ liệu AgriMac. Mỗi thao tác (op) chạy trong một transaction, kiểm quyền theo vai trò,
 * validate phía server và trả dữ liệu mới theo định dạng AgrimacRepo.
 */
class AgrimacService
{
    /**
     * op => [method, trang cần quyền vào (một trong), vai trò được phép (null = mọi vai trò vào được trang)].
     * Kinh doanh nhập mọi số liệu (kho, công nợ đại lý & NCC); Kho vận chỉ bấm xác nhận các bước chân tay
     * (xuất kho, gửi nhà xe, khách nhận, nhập thành phẩm) — Kinh doanh / CEO được bấm thay khi kho báo miệng.
     */
    const OPS = [
        'product.save'         => ['saveProduct', ['products', 'inventory'], ['admin', 'sale']],
        'category.save'        => ['saveCategory', ['products'], ['admin', 'sale']],
        'bom.save'             => ['saveBom', ['products'], ['admin', 'sale']],
        'part.save'            => ['savePart', ['inventory'], ['admin', 'sale']],
        'stock.import'         => ['stockImport', ['inventory'], ['admin', 'sale']],
        'stock.export'         => ['stockExport', ['inventory'], ['admin', 'sale']],
        'supplier.save'        => ['saveSupplier', ['suppliers', 'inventory', 'products'], ['admin', 'sale']],
        'supplier.return'      => ['createReturn', ['suppliers'], ['admin', 'sale']],
        'supplier.returnNext'  => ['nextReturnStatus', ['suppliers'], ['admin', 'sale']],
        'supplier.pay'         => ['paySupplier', ['suppliers'], ['admin', 'sale']],
        'supplier.payVoid'     => ['voidSupplierPayment', ['suppliers'], ['admin', 'sale']],
        'supplier.adjust'      => ['adjustSupplierDebt', ['suppliers'], ['admin', 'sale']],
        'dealer.save'          => ['saveDealer', ['dealers'], ['admin', 'sale']],
        'dealer.collect'       => ['collectPayment', ['dealers'], ['admin', 'sale']],
        'lead.save'            => ['saveLead', ['crm'], ['admin', 'sale']],
        'lead.stage'           => ['setLeadStage', ['crm'], ['admin', 'sale']],
        'lead.note'            => ['addLeadNote', ['crm'], ['admin', 'sale']],
        'order.create'         => ['createOrder', ['orders'], ['admin', 'sale']],
        'order.approve'        => ['approveOrder', ['orders'], ['admin', 'sale']],
        'order.export'         => ['exportOrder', ['orders', 'assembly', 'warehouse'], ['admin', 'sale', 'delivery']],
        'order.ship'           => ['shipOrder', ['orders', 'warehouse'], ['admin', 'sale', 'delivery']],
        'order.receive'        => ['receiveOrder', ['orders', 'warehouse'], ['admin', 'sale', 'delivery']],
        'order.partsReceive'   => ['receiveParts', ['assembly'], ['admin', 'assembly']],
        'order.start'          => ['startAssembly', ['assembly'], ['admin', 'assembly']],
        'order.finish'         => ['finishAssembly', ['assembly'], ['admin', 'assembly']],
        'order.stock'          => ['stockAssembly', ['orders', 'assembly', 'warehouse'], ['admin', 'sale', 'delivery']],
        'order.assemblyNote'   => ['saveAssemblyNote', ['assembly'], ['admin', 'assembly']],
        'order.cancel'         => ['cancelOrder', ['orders'], ['admin', 'sale']],
        'order.pay'            => ['payOrder', ['orders', 'dealers'], ['admin', 'sale']],
        'order.payVoid'        => ['voidPayment', ['orders', 'dealers'], ['admin', 'sale']],
        'carrier.save'         => ['saveCarrier', ['carriers', 'orders', 'warehouse'], ['admin', 'sale', 'delivery']],
        'carrier.delete'       => ['deleteCarrier', ['carriers'], ['admin', 'sale', 'delivery']],
        'market.status'        => ['setMarketOrderStatus', ['orders'], ['admin', 'sale']],
        'market.refund'        => ['processMarketRefund', ['orders'], ['admin']],
        'warranty.activate'    => ['activateWarranty', ['warranty'], ['admin', 'sale']],
        'claim.save'           => ['saveClaim', ['warranty'], ['admin', 'sale']],
        'commission.pay'       => ['payCommission', ['accounting'], ['admin', 'sale']],
        'review.approve'       => ['approveReview', ['reviews'], ['admin']],
        'redirect.save'        => ['saveRedirect', ['redirects'], ['admin']],
        'redirect.delete'      => ['deleteRedirect', ['redirects'], ['admin']],
        'user.create'          => ['createUser', ['users'], ['admin']],
        'user.permission'      => ['setPermission', ['users'], ['admin']],
    ];

    const IMAGE_PREFIX = '/uploads/images/product/';
    /** Thư mục ảnh gửi hàng (đường dẫn web, không có / đầu) */
    const SHIP_IMAGE_DIR = 'uploads/images/shipping';

    private $userId;
    private $role;
    private $db;

    public function __construct($userId, $role)
    {
        $this->userId = (int)$userId;
        $this->role = $role;
        $this->db = Yii::$app->db;
    }

    public function can($op)
    {
        if (!isset(self::OPS[$op])) {
            return false;
        }
        [, $pages, $roles] = self::OPS[$op];
        $pageOk = array_filter($pages, function ($p) {
            return D::canAccess($this->role, $p);
        });
        return $pageOk && ($roles === null || in_array($this->role, $roles, true));
    }

    /** @return array ['message' => string, 'data' => mixed] */
    public function run($op, array $data)
    {
        AuditLog::reset();
        $tx = $this->db->beginTransaction();
        try {
            $result = $this->{self::OPS[$op][0]}($data);
            AuditLog::write($op, preg_replace('/^✓\s*/u', '', (string)$result['message']));
            $tx->commit();
        } catch (\Throwable $e) {
            $tx->rollBack();
            throw $e;
        }
        R::flush();
        return $result;
    }

    /* ======================= Tiện ích ======================= */

    private function str(array $d, $key, $max = 255)
    {
        return mb_substr(trim((string)($d[$key] ?? '')), 0, $max);
    }

    private function int(array $d, $key)
    {
        $v = trim((string)($d[$key] ?? ''));
        return $v === '' ? null : (ctype_digit(ltrim($v, '-')) ? (int)$v : false);
    }

    private function require(array &$errors, array $d, array $fields)
    {
        foreach ($fields as $field => $label) {
            if (trim((string)($d[$field] ?? '')) === '') {
                $errors[$field] = $errors[$field] ?? 'Vui lòng nhập ' . $label;
            }
        }
    }

    private function positive(array &$errors, array $d, $key, $label, $min = 1)
    {
        $v = $this->int($d, $key);
        if ($v === false || $v === null || $v < $min) {
            $errors[$key] = $errors[$key] ?? $label . ' phải là số nguyên ≥ ' . $min;
            return null;
        }
        return $v;
    }

    private function fail(array $errors)
    {
        if ($errors) {
            throw new Invalid($errors);
        }
    }

    private static function isPhone($s)
    {
        return (bool)preg_match('/^0\d{9,10}$/', preg_replace('/[.\s-]/', '', (string)$s));
    }

    private function nextCode($table, $prefix, $len = 3)
    {
        $max = (new Query())->from($table)->where(['like', 'code', $prefix . '%', false])
            ->max(new Expression('CAST(SUBSTRING(code, ' . (strlen($prefix) + 1) . ') AS UNSIGNED)'), $this->db);
        return $prefix . str_pad((string)((int)$max + 1), $len, '0', STR_PAD_LEFT);
    }

    private function idByCode($table, $code, $extra = [])
    {
        $id = (new Query())->select('id')->from($table)->where(array_merge(['code' => (string)$code], $extra))->scalar($this->db);
        return $id ? (int)$id : null;
    }

    private function insert($table, array $row)
    {
        $this->db->createCommand()->insert($table, $row)->execute();
        return (int)$this->db->getLastInsertID();
    }

    private function update($table, array $row, $where)
    {
        AuditLog::collect($table, $row, $where);
        if ($table === 'product') {
            $this->logPrices($row, $where);
        }
        return $this->db->createCommand()->update($table, $row, $where)->execute();
    }

    /** Ghi lịch sử mỗi khi giá lẻ, giá đại lý hoặc giá vốn đổi */
    private function logPrices(array $row, $where)
    {
        $fields = array_intersect(['price', 'price_dealer', 'cost_price'], array_keys($row));
        if (!$fields) {
            return;
        }
        foreach ((new Query())->select(array_merge(['id'], $fields))->from('product')->where($where)->all($this->db) as $old) {
            foreach ($fields as $f) {
                if (is_numeric($row[$f]) && (int)$old[$f] !== (int)$row[$f]) {
                    $this->insert('product_price_log', ['product_id' => $old['id'], 'field' => $f, 'old_value' => (int)$old[$f], 'new_value' => (int)$row[$f], 'created_by' => $this->userId, 'created_at' => date('Y-m-d H:i:s')]);
                }
            }
        }
    }

    private function isoDate($value, $field, array &$errors, $allowFuture = false)
    {
        $value = trim((string)$value);
        $ts = $value !== '' ? strtotime($value) : false;
        if (!$ts || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            $errors[$field] = 'Ngày không hợp lệ';
            return null;
        }
        if (!$allowFuture && $value > date('Y-m-d')) {
            $errors[$field] = 'Ngày không được ở tương lai';
        }
        return $value;
    }

    private function employeeByName($name, $role = null)
    {
        foreach (R::staff() as $u) {
            if ($u['name'] === $name && $u['active'] && ($role === null || $u['role'] === $role)) {
                return $u['dbId'];
            }
        }
        return null;
    }

    /* ======================= Sản phẩm & danh mục ======================= */

    private function saveProduct(array $d)
    {
        $code = $this->str($d, 'id', 30);
        $id = $code !== '' ? $this->idByCode('product', $code) : null;
        if ($code !== '' && !$id) {
            throw new Invalid(['name' => 'Sản phẩm không tồn tại']);
        }
        $errors = [];
        $this->require($errors, $d, ['name' => 'tên sản phẩm', 'catId' => 'danh mục', 'price' => 'giá bán']);
        $name = $this->str($d, 'name');
        if ($name !== '' && (new Query())->from('product')->where(['is_delete' => 0, 'name' => $name])->andFilterWhere(['<>', 'id', $id])->exists($this->db)) {
            $errors['name'] = 'Tên sản phẩm đã tồn tại';
        }
        $catId = (int)($d['catId'] ?? 0);
        if ($catId && !(new Query())->from('category')->where(['id' => $catId, 'is_delete' => 0])->exists($this->db)) {
            $errors['catId'] = 'Danh mục không hợp lệ';
        }
        // Nguồn hàng không bắt buộc: để trống = NULL
        $source = ($d['sourceType'] ?? '') === '' ? null : $d['sourceType'];
        if ($source !== null && !isset(D::SOURCE_TYPES[$source])) {
            $errors['sourceType'] = 'Nguồn hàng không hợp lệ';
        }
        $supplierId = !empty($d['supId']) ? $this->idByCode('supplier', $d['supId']) : null;
        if (!empty($d['supId']) && !$supplierId) {
            $errors['supId'] = 'Nhà cung cấp không hợp lệ';
        }
        if (!$id && $source === 'import' && !$supplierId) {
            $errors['supId'] = 'Hàng nhập nguyên chiếc cần chọn nhà cung cấp';
        }
        $price = $this->positive($errors, $d, 'price', 'Giá bán lẻ');
        $unit = D::unit($d['unit'] ?? '');
        if (!$unit) {
            $errors['unit'] = 'Vui lòng chọn đơn vị tính';
        }
        $nums = [];
        foreach (['cost' => 'Giá vốn', 'dealerPrice' => 'Giá đại lý', 'weight' => 'Trọng lượng', 'minStock' => 'Tồn tối thiểu'] as $k => $label) {
            $v = $this->int($d, $k);
            if ($v === false || ($v !== null && $v < 0)) {
                $errors[$k] = $label . ' phải là số nguyên không âm';
            }
            $nums[$k] = $v === false ? null : $v;
        }
        $images = array_values(array_filter((array)($d['images'] ?? []), function ($u) {
            return is_string($u) && strpos($u, self::IMAGE_PREFIX) === 0 && !preg_match('/[;\s]|\.\./', $u);
        }));
        if (count($images) > 20) {
            $errors['images'] = 'Tối đa 20 ảnh';
        }
        $old = $id ? (new Query())->from('product')->where(['id' => $id])->one($this->db) : [];
        $web = $this->readProductWeb($d, $id, $old, $name, $catId, $images, $errors);
        // Linh kiện cấu thành (BOM): chỉ với sản phẩm tự lắp; gửi kèm cờ bomSent để phân biệt "không gửi" với "xoá hết"
        $bom = null;
        if (!empty($d['bomSent'])) {
            $bom = $this->readBom($d['bom'] ?? [], 'bom');
        }
        $this->fail($errors);

        // Công suất / hệ dẫn động không còn nhập ở CMS: giữ nguyên giá trị cũ trong DB
        $specs = implode(' · ', array_filter([
            !empty($old['horsepower']) ? $old['horsepower'] . 'HP' : null, $old['drive_type'] ?? null, $nums['weight'] ? $nums['weight'] . 'kg' : null,
        ]));
        $row = [
            'name' => $name, 'category_id' => $catId, 'supplier_id' => $supplierId, 'source_type' => $source, 'price' => $price,
            'price_dealer' => (int)$nums['dealerPrice'], 'unit' => $unit,
            'cost_price' => (int)$nums['cost'], 'weight' => $nums['weight'],
            'specs' => $specs ?: ($this->str($d, 'specs') ?: null), 'min_stock' => $nums['minStock'] === null ? 3 : $nums['minStock'],
            'description' => $this->str($d, 'description', 65000), 'image' => implode(';', $images),
        ] + $web + ['content_updated_at' => date('Y-m-d H:i:s')];
        if ($id) {
            $this->update('product', $row, ['id' => $id]);
        } else {
            $newId = $this->insert('product', array_merge($row, ['quantity_in_stock' => 0, 'price_discount' => 0, 'is_delete' => 0]));
            $code = 'SP' . str_pad((string)$newId, 5, '0', STR_PAD_LEFT);
            $this->update('product', ['code' => $code], ['id' => $newId]);
        }
        $bomNote = '';
        $productId = $id ?: $newId;
        if (isset($d['compatModels'])) {
            $this->writeCompat($productId, (string)$d['compatModels']);
        }
        if ($bom !== null) {
            $bomCost = $this->writeBom($productId, $bom);
            // Chưa nhập giá vốn → lấy theo tổng linh kiện
            if ($bom && $nums['cost'] === null) {
                $this->update('product', ['cost_price' => $bomCost], ['id' => $productId]);
            }
            $bomNote = $bom ? ' · ' . count($bom) . ' linh kiện' : '';
        }
        return ['message' => ($id ? '✓ Đã cập nhật "' : '✓ Đã thêm sản phẩm "') . $name . '" (' . $code . ')' . $bomNote, 'data' => [
            'product' => R::product($code), 'categories' => R::categories(), 'boms' => (object)R::defaultBoms(),
        ]];
    }

    /**
     * Thông tin hiển thị web + SEO của sản phẩm. Form không gửi webSent (VD gọi từ nơi khác) → giữ nguyên, sản phẩm mới thì Tắt.
     * Bật "Hiển thị trên web" cần đủ: tên, danh mục, thương hiệu, mô tả, ảnh chính có alt.
     */
    private function readProductWeb(array $d, $id, array $old, $name, $catId, array $images, array &$errors)
    {
        $wasOn = $id && (int)$old['status'] === 1;
        if (empty($d['webSent'])) {
            return $id ? [] : ['status' => 0, 'publish_state' => 'draft', 'slug' => \backend\models\Product::uniqueSlug($name)];
        }
        // Nơi gọi cũ / CSV chỉ gửi webShow (1 = đăng, 0 = không hiện)
        $state = (string)($d['publishState'] ?? '');
        if ($state === '') {
            $oldState = $old['publish_state'] ?? 'draft';
            $state = (string)($d['webShow'] ?? '0') === '1' ? 'published' : ($oldState === 'published' ? 'hidden' : $oldState);
            if ($state === 'published' && !$wasOn && $this->role !== 'admin') {
                $state = 'pending';
            }
        }
        $row = ['publish_at' => null];
        if (!isset(D::PUBLISH_STATES[$state])) {
            $errors['publishState'] = 'Trạng thái không hợp lệ';
        } elseif ($this->role !== 'admin' && in_array($state, ['published', 'scheduled'], true) && $state !== ($old['publish_state'] ?? '')) {
            $errors['publishState'] = 'Chỉ CEO / Quản lý được đăng. Chọn "Chờ duyệt" để gửi duyệt.';
        }
        if ($state === 'scheduled') {
            $at = strtotime(str_replace('T', ' ', $this->str($d, 'publishAt', 20)) ?: '');
            if (!$at || ($at <= time() && ($old['publish_state'] ?? '') !== 'scheduled')) {
                $errors['publishAt'] = 'Chọn giờ đăng ở tương lai';
            } else {
                $row['publish_at'] = date('Y-m-d H:i:s', $at);
            }
        }
        $on = $state === 'published';
        $row += ['status' => $on ? 1 : 0, 'publish_state' => $state];
        $text = function ($k, $max) use ($d) { return $this->str($d, $k, $max) ?: null; };
        if (array_key_exists('productType', $d)) {
            $row['product_type'] = isset(D::PRODUCT_TYPES[$d['productType']]) ? $d['productType'] : null;
        }
        foreach (['ogImage' => ['og_image', 255], 'canonicalUrl' => ['canonical_url', 500], 'focusKeyword' => ['focus_keyword', 120], 'imageAlts' => ['image_alts', 3000],
            'videos' => ['videos', 3000], 'documents' => ['documents', 3000], 'relatedCodes' => ['related_codes', 255]] as $k => [$col, $max]) {
            if (array_key_exists($k, $d)) {
                $row[$col] = $text($k, $max);
            }
        }
        if (array_key_exists('noindex', $d)) {
            $row['noindex'] = (string)$d['noindex'] === '1' ? 1 : 0;
        }
        if (array_key_exists('seoApproved', $d)) {
            $row['seo_approved'] = (string)$d['seoApproved'] === '1' ? 1 : 0;
            if ($this->role !== 'admin' && $row['seo_approved'] !== (int)($old['seo_approved'] ?? 0)) {
                $errors['seoApproved'] = 'Chỉ CEO / Quản lý được đánh dấu đã duyệt SEO';
            }
        }
        if (!empty($row['og_image']) && !preg_match('#^(/uploads/|https://)[^\s;]+$#', $row['og_image'])) {
            $errors['ogImage'] = 'Dùng đường dẫn /uploads/... hoặc https://...';
        }
        if (!empty($row['canonical_url']) && !preg_match('#^https://[^\s]+$#', $row['canonical_url'])) {
            $errors['canonicalUrl'] = 'Phải là địa chỉ đầy đủ bắt đầu bằng https://';
        }
        foreach (['videos' => 'videos', 'documents' => 'documents'] as $k => $col) {
            foreach (empty($row[$col]) ? [] : (\backend\models\Product::pairs($row[$col]) ?? [['', '']]) as [$title, $url]) {
                if (!preg_match($k === 'videos' ? '#^(https://(www\.)?(youtube\.com/watch\?v=|youtu\.be/)[\w-]{11}|(https://|/uploads/)[^\s]+\.mp4$)#i' : '#^(https://|/uploads/)[^\s]+\.pdf$#i', $url)) {
                    $errors[$k] = $k === 'videos' ? 'Mỗi dòng: Tiêu đề | link YouTube hoặc file .mp4' : 'Mỗi dòng: Tiêu đề | link file .pdf';
                }
            }
        }
        if (!empty($row['related_codes'])) {
            $codes = array_values(array_unique(array_filter(array_map('trim', explode(',', $row['related_codes'])))));
            if (count(R::productsByCodes($codes)) !== count($codes)) {
                $errors['relatedCodes'] = 'Có mã sản phẩm không tồn tại';
            }
            $row['related_codes'] = implode(',', $codes);
        }
        if (isset($d['specTable'])) {
            // Bỏ các dòng mẫu chưa điền giá trị ("Công suất | ")
            $d['specTable'] = implode("\n", array_filter(preg_split('/\R/u', (string)$d['specTable']), function ($l) { return !preg_match('/^[^|]+\|\s*(HP|kg|tháng|mm|lít)?\s*$/u', $l); }));
        }
        foreach (['metaTitle' => ['meta_title', 120], 'metaDescription' => ['meta_description', 320], 'brand' => ['brand', 60], 'model' => ['model', 60], 'imageAlt' => ['image_alt', 255], 'specTable' => ['spec_table', 10000], 'faq' => ['faq', 10000]] as $k => [$col, $max]) {
            $row[$col] = $this->str($d, $k, $max) ?: null;
        }
        $row['price_contact'] = (string)($d['priceContact'] ?? '0') === '1' ? 1 : 0;
        foreach (['specTable' => 'spec_table', 'faq' => 'faq'] as $k => $col) {
            if ($row[$col] !== null && \backend\models\Product::pairs($row[$col]) === null) {
                $errors[$k] = 'Mỗi dòng cần đúng dạng: Tên | Nội dung';
            }
        }
        if ($row['meta_description'] !== null && (new Query())->from('product')->where(['is_delete' => 0, 'meta_description' => $row['meta_description']])
                ->andFilterWhere(['<>', 'id', $id])->exists($this->db)) {
            $errors['metaDescription'] = 'Mô tả SEO trùng với sản phẩm khác';
        }

        $locked = $id && !empty($old['published_at']) && !empty($old['slug']);
        $slug = \backend\models\Product::makeSlug($this->str($d, 'slug'));
        if ($locked) {
            if ($slug !== '' && $slug !== $old['slug']) {
                $errors['slug'] = 'Alias đã khoá vì sản phẩm đã từng đăng lên web';
            }
        } elseif ($slug === '') {
            $row['slug'] = \backend\models\Product::uniqueSlug($name, $id);
        } elseif ((new Query())->from('product')->where(['slug' => $slug])->andFilterWhere(['<>', 'id', $id])->exists($this->db)) {
            $errors['slug'] = 'Alias đã được dùng cho sản phẩm khác';
        } else {
            $row['slug'] = $slug;
        }

        if (in_array($state, ['published', 'scheduled', 'pending'], true) && !$wasOn) {
            $missing = array_keys(array_filter([
                'tên' => $name === '', 'danh mục' => !$catId, 'thương hiệu' => $row['brand'] === null,
                'mô tả' => trim(strip_tags($this->str($d, 'description', 65000))) === '', 'ảnh chính' => !$images, 'alt ảnh chính' => $row['image_alt'] === null,
            ]));
            if ($missing) {
                $errors['publishState'] = $errors['webShow'] = 'Chưa đăng được, còn thiếu: ' . implode(', ', $missing);
            }
        }
        if ($on && empty($old['published_at'])) {
            $row['published_at'] = date('Y-m-d H:i:s');
        }
        return $row;
    }

    /** "MX5000, L3408" → bảng tương thích */
    private function writeCompat($productId, $text)
    {
        $this->db->createCommand()->delete('product_compat', ['product_id' => $productId])->execute();
        $done = [];
        foreach (preg_split('/[,\n]+/u', $text) as $model) {
            $model = mb_substr(trim($model), 0, 60);
            $slug = \backend\models\Product::makeSlug($model);
            if ($slug !== '' && !isset($done[$slug])) {
                $done[$slug] = true;
                $this->db->createCommand()->insert('product_compat', ['product_id' => $productId, 'model' => $model, 'model_slug' => $slug])->execute();
            }
        }
    }

    /* ======================= Đánh giá & chuyển hướng ======================= */

    private function approveReview(array $d)
    {
        $id = (int)($d['id'] ?? 0);
        $state = (int)($d['state'] ?? 0);
        if (!in_array($state, [1, 2], true) || !(new Query())->from('product_review')->where(['id' => $id])->exists($this->db)) {
            throw new Invalid(['id' => 'Đánh giá không hợp lệ']);
        }
        $this->update('product_review', ['is_approved' => $state], ['id' => $id]);
        return ['message' => $state === 1 ? '✓ Đã duyệt đánh giá #' . $id : '✓ Đã từ chối đánh giá #' . $id, 'data' => []];
    }

    private function saveRedirect(array $d)
    {
        $from = '/' . trim((string)parse_url($this->str($d, 'from', 500), PHP_URL_PATH), '/');
        $to = $this->str($d, 'to', 500);
        $errors = [];
        if ($from === '/' || strlen($from) > 190) {
            $errors['from'] = 'Nhập đường dẫn cũ, ví dụ /san-pham-cu';
        }
        if (!preg_match('#^(/(?!/)|https://)[^\s]*$#', $to)) {
            $errors['to'] = 'Nhập đường dẫn mới bắt đầu bằng / hoặc https://';
        } elseif ($to === $from || (new Query())->from('url_redirect')->where(['from_path' => (string)parse_url($to, PHP_URL_PATH)])->exists($this->db)) {
            $errors['to'] = 'Địa chỉ đích lại là một đường dẫn đang chuyển hướng (tạo vòng lặp)';
        }
        $this->fail($errors);
        $this->db->createCommand()->upsert('url_redirect', ['from_path' => $from, 'to_url' => $to, 'created_at' => date('Y-m-d H:i:s')], ['to_url' => $to])->execute();
        $this->db->createCommand()->delete('not_found_log', ['path' => $from])->execute();
        return ['message' => '✓ Đã lưu chuyển hướng ' . $from . ' → ' . $to, 'data' => []];
    }

    private function deleteRedirect(array $d)
    {
        $row = (new Query())->from('url_redirect')->where(['id' => (int)($d['id'] ?? 0)])->one($this->db);
        if (!$row) {
            throw new Invalid(['id' => 'Chuyển hướng không tồn tại']);
        }
        $this->db->createCommand()->delete('url_redirect', ['id' => $row['id']])->execute();
        return ['message' => '✓ Đã xoá chuyển hướng ' . $row['from_path'], 'data' => []];
    }

    private function saveCategory(array $d)
    {
        $name = $this->str($d, 'name');
        if ($name === '') {
            throw new Invalid(['name' => 'Vui lòng nhập tên danh mục']);
        }
        $parentId = (int)($d['parentId'] ?? 0);
        if ($parentId && !(new Query())->from('category')->where(['id' => $parentId, 'parent_id' => 0, 'is_delete' => 0])->exists($this->db)) {
            throw new Invalid(['parentId' => 'Chuyên mục cha không hợp lệ']);
        }
        if ((new Query())->from('category')->where(['is_delete' => 0, 'name' => $name, 'parent_id' => $parentId])->exists($this->db)) {
            throw new Invalid(['name' => 'Danh mục đã tồn tại']);
        }
        $id = $this->insert('category', ['name' => $name, 'slug' => \backend\models\Category::uniqueSlug($name), 'status' => 1, 'parent_id' => $parentId, 'is_delete' => 0]);
        return ['message' => '✓ Đã thêm danh mục "' . $name . '"', 'data' => ['id' => (string)$id, 'categories' => R::categories()]];
    }

    /** Đọc danh sách linh kiện [{id: mã LK, qty}] → [part_id => qty]; lỗi gắn vào ô $field */
    private function readBom($rows, $field)
    {
        $items = [];
        foreach ((array)$rows as $it) {
            $partId = $this->idByCode('part', $it['id'] ?? '');
            $qty = (int)($it['qty'] ?? 0);
            if (!$partId || $qty < 1) {
                throw new Invalid([$field => 'Linh kiện hoặc số lượng không hợp lệ']);
            }
            $items[$partId] = ($items[$partId] ?? 0) + $qty;
        }
        return $items;
    }

    /** Ghi đè BOM mặc định của sản phẩm, trả về giá vốn theo BOM / 1 máy */
    private function writeBom($productId, array $items)
    {
        $this->db->createCommand()->delete('product_bom', ['product_id' => $productId])->execute();
        $cost = 0;
        $costs = $items ? (new Query())->select(['cost_price', 'id'])->from('part')->where(['id' => array_keys($items)])->indexBy('id')->column($this->db) : [];
        foreach ($items as $partId => $qty) {
            $this->insert('product_bom', ['product_id' => $productId, 'part_id' => $partId, 'qty' => $qty]);
            $cost += (int)$costs[$partId] * $qty;
        }
        return $cost;
    }

    private function saveBom(array $d)
    {
        $productId = $this->idByCode('product', $d['productId'] ?? '');
        if (!$productId) {
            throw new Invalid(['updateCost' => 'Sản phẩm không tồn tại']);
        }
        $items = $this->readBom($d['items'] ?? [], 'updateCost');
        if (!$items) {
            throw new Invalid(['updateCost' => 'BOM cần ít nhất 1 linh kiện']);
        }
        $cost = $this->writeBom($productId, $items);
        if (!empty($d['updateCost'])) {
            $this->update('product', ['cost_price' => $cost], ['id' => $productId]);
        }
        return ['message' => '✓ Đã lưu BOM (' . count($items) . ' linh kiện · ' . D::money($cost) . '/máy)', 'data' => [
            'boms' => (object)R::defaultBoms(), 'product' => R::product($d['productId']),
        ]];
    }

    /* ======================= Kho ======================= */

    private function savePart(array $d)
    {
        $code = $this->str($d, 'id', 20);
        $id = $code !== '' ? $this->idByCode('part', $code) : null;
        $errors = [];
        $this->require($errors, $d, ['name' => 'tên linh kiện']);
        $partUnit = D::unit($d['unit'] ?? '');
        if (!$partUnit) {
            $errors['unit'] = 'Vui lòng chọn đơn vị tính';
        }
        $name = $this->str($d, 'name');
        if ($name !== '' && (new Query())->from('part')->where(['name' => $name])->andFilterWhere(['<>', 'id', $id])->exists($this->db)) {
            $errors['name'] = 'Linh kiện đã tồn tại';
        }
        $newCat = $this->str($d, 'newCat', 100);
        $cat = $this->str($d, 'cat', 100);
        if ($newCat === '' && $cat === '') {
            $errors['cat'] = 'Chọn nhóm hoặc tạo nhóm mới';
        }
        if ($newCat !== '' && (new Query())->from('part_category')->where(['name' => $newCat])->exists($this->db)) {
            $errors['newCat'] = 'Nhóm đã tồn tại, hãy chọn ở trên';
        }
        $catId = $newCat === '' && $cat !== '' ? (new Query())->select('id')->from('part_category')->where(['name' => $cat])->scalar($this->db) : null;
        if ($newCat === '' && $cat !== '' && !$catId) {
            $errors['cat'] = 'Nhóm không hợp lệ';
        }
        $cost = $this->int($d, 'cost');
        if ($cost === false || $cost === null || $cost < 0) {
            $errors['cost'] = 'Giá vốn phải là số nguyên không âm';
        }
        $min = $this->int($d, 'minStock');
        if ($min === false || ($min !== null && $min < 0)) {
            $errors['minStock'] = 'Tồn tối thiểu phải là số nguyên không âm';
        }
        $supplierId = !empty($d['supId']) ? $this->idByCode('supplier', $d['supId']) : null;
        $this->fail($errors);

        if ($newCat !== '') {
            $catId = $this->insert('part_category', ['name' => $newCat, 'sort_order' => 99]);
        }
        $row = ['name' => $name, 'unit' => $partUnit, 'category_id' => $catId, 'supplier_id' => $supplierId, 'cost_price' => $cost, 'min_stock' => (int)$min];
        if ($id) {
            $this->update('part', $row, ['id' => $id]);
        } else {
            $code = $this->nextCode('part', 'LK');
            $this->insert('part', array_merge($row, ['code' => $code, 'stock' => 0]));
        }
        return ['message' => ($id ? '✓ Đã cập nhật ' : '✓ Đã thêm linh kiện ') . $name . ' (' . $code . ')', 'data' => $this->inventoryData() + ['id' => $code]];
    }

    private function inventoryData()
    {
        return [
            'parts' => R::parts(), 'partCategories' => R::partCategories(), 'transactions' => R::stockTransactions(), 'suppliers' => R::suppliers(),
            'lowStock' => R::lowStockProducts(), 'stockValue' => R::stockValue(), 'stockChanged' => true,
        ];
    }

    private function itemRow($kind, $code)
    {
        if ($kind === 'part') {
            $row = (new Query())->from('part')->where(['code' => (string)$code])->one($this->db);
            return $row ? ['table' => 'part', 'id' => (int)$row['id'], 'name' => $row['name'], 'stock' => (int)$row['stock'], 'stockCol' => 'stock', 'cost' => (int)$row['cost_price']] : null;
        }
        $row = (new Query())->from('product')->where(['code' => (string)$code, 'is_delete' => 0])->one($this->db);
        return $row ? ['table' => 'product', 'id' => (int)$row['id'], 'name' => $row['name'], 'stock' => (int)$row['quantity_in_stock'], 'stockCol' => 'quantity_in_stock', 'cost' => (int)$row['cost_price']] : null;
    }

    /** Ghi phiếu kho và cập nhật tồn. $lines = [[kind, item row, qty, unit price], ...]; qty dương, chiều theo $direction (+1 nhập / -1 xuất). */
    private function writeVoucher($type, $reason, $direction, array $lines, array $extra = [])
    {
        $prefix = $direction > 0 ? 'NK' : 'XK';
        $code = $this->nextCode('stock_voucher', $prefix);
        $total = 0;
        foreach ($lines as [, , $qty, $price]) {
            $total += $qty * $price;
        }
        $voucherId = $this->insert('stock_voucher', array_merge([
            'code' => $code, 'type' => $type, 'reason' => $reason, 'total_amount' => $total, 'created_by' => $this->userId,
        ], $extra));
        foreach ($lines as [$kind, $item, $qty, $price]) {
            $after = $item['stock'] + $direction * $qty;
            if ($after < 0) {
                throw new Invalid(['qty' => 'Không đủ tồn kho "' . $item['name'] . '" (còn ' . $item['stock'] . ', cần ' . $qty . ')'], 'Không đủ tồn kho "' . $item['name'] . '"');
            }
            $this->update($item['table'], [$item['stockCol'] => $after], ['id' => $item['id']]);
            $this->insert('stock_voucher_item', ['voucher_id' => $voucherId, 'item_type' => $kind, 'item_id' => $item['id'], 'qty' => $qty, 'unit_price' => $price, 'stock_after' => $after]);
        }
        return ['id' => $voucherId, 'code' => $code];
    }

    /**
     * Đọc các dòng phiếu kho [{kind: product|part, item: mã, qty, price}] → [[kind, item row, qty, price], ...].
     * $withPrice: phiếu nhập bắt buộc đơn giá; phiếu xuất lấy giá vốn hiện tại. Dòng trùng hàng được cộng dồn.
     */
    private function readVoucherLines($rows, $withPrice, array &$errors)
    {
        $out = [];
        foreach ((array)$rows as $r) {
            $kind = ($r['kind'] ?? '') === 'part' ? 'part' : 'product';
            $code = trim((string)($r['item'] ?? ''));
            $qtyRaw = trim((string)($r['qty'] ?? ''));
            if ($code === '' && ($qtyRaw === '' || $qtyRaw === '1')) {
                continue;
            }
            $item = $this->itemRow($kind, $code);
            if (!$item) {
                $errors['lines'] = $code === '' ? 'Có dòng chưa chọn hàng' : 'Không tìm thấy "' . $code . '"';
                continue;
            }
            $qty = (int)$qtyRaw;
            if ($qty < 1 || (string)$qty !== $qtyRaw) {
                $errors['lines'] = 'Số lượng "' . $item['name'] . '" phải là số nguyên ≥ 1';
                continue;
            }
            $price = $withPrice ? (int)preg_replace('/\D/', '', (string)($r['price'] ?? '')) : $item['cost'];
            if ($withPrice && $price <= 0) {
                $errors['lines'] = 'Đơn giá "' . $item['name'] . '" phải lớn hơn 0';
                continue;
            }
            $key = $kind . $item['id'];
            if (isset($out[$key])) {
                $out[$key][2] += $qty;
            } else {
                $out[$key] = [$kind, $item, $qty, $price];
            }
        }
        if (!$out && empty($errors['lines'])) {
            $errors['lines'] = 'Vui lòng thêm ít nhất một dòng hàng';
        }
        return array_values($out);
    }

    private function voucherDate(array $d, array &$errors)
    {
        $date = !empty($d['date']) ? $this->isoDate($d['date'], 'date', $errors) : date('Y-m-d');
        return $date ? $date . ' ' . date('H:i:s') : null;
    }

    private function stockImport(array $d)
    {
        $errors = [];
        // Tương thích form cũ 1 dòng (kind/itemId/qty/price)
        $rows = $d['lines'] ?? [['kind' => $d['kind'] ?? '', 'item' => $d['itemId'] ?? '', 'qty' => $d['qty'] ?? '', 'price' => $d['price'] ?? '']];
        $lines = $this->readVoucherLines($rows, true, $errors);
        $supplierId = !empty($d['supplierId']) ? $this->idByCode('supplier', $d['supplierId']) : null;
        if (!empty($d['supplierId']) && !$supplierId) {
            $errors['supplierId'] = 'Nhà cung cấp không hợp lệ';
        }
        $at = $this->voucherDate($d, $errors);
        // Thanh toán NCC: ghi nợ cả phiếu / trả đủ / trả một phần (chỉ khi có NCC)
        $total = 0;
        foreach ($lines as [, , $qty, $price]) {
            $total += $qty * $price;
        }
        $payMode = in_array($d['payMode'] ?? '', ['debt', 'paid', 'partial'], true) ? $d['payMode'] : 'debt';
        $paidNow = 0;
        $method = null;
        if ($supplierId && $payMode !== 'debt') {
            $paidNow = $payMode === 'paid' ? $total : (int)preg_replace('/\D/', '', (string)($d['paidAmount'] ?? ''));
            if ($payMode === 'partial' && ($paidNow <= 0 || $paidNow >= $total)) {
                $errors['paidAmount'] = 'Số tiền trả trước phải lớn hơn 0 và nhỏ hơn tổng phiếu (' . D::money($total) . ')';
            }
            $method = in_array($d['payMethod'] ?? '', D::PAID_METHODS, true) ? $d['payMethod'] : null;
            if (!$method) {
                $errors['payMethod'] = 'Vui lòng chọn hình thức trả';
            }
        }
        $this->fail($errors);

        $v = $this->writeVoucher('import', 'purchase', 1, $lines, ['supplier_id' => $supplierId, 'note' => $this->str($d, 'note', 500) ?: null, 'created_at' => $at]);
        $debtMsg = '';
        if ($supplierId && $total > 0) {
            $this->supplierLedger($supplierId, 'import', $total, 'Nhập kho ' . $v['code'], ['voucher_id' => $v['id']], $at);
            if ($paidNow > 0) {
                $this->insertSupplierPayment($supplierId, $paidNow, $method, substr($at, 0, 10), 'Trả khi nhập ' . $v['code'], $v['id']);
            }
            $left = $total - $paidNow;
            $debtMsg = $left > 0 ? ' · ghi nợ NCC ' . D::money($left) : ' · đã trả đủ NCC';
        }
        foreach ($lines as [$kind, $item, , $price]) {
            // Giá vốn linh kiện theo phiếu nhập gần nhất
            if ($kind === 'part') {
                $this->update('part', ['cost_price' => $price], ['id' => $item['id']]);
            }
        }
        $qty = array_sum(array_column($lines, 2));
        return ['message' => '✓ Phiếu ' . $v['code'] . ': nhập ' . count($lines) . ' mặt hàng (' . $qty . ' đơn vị)' . $debtMsg, 'data' => $this->inventoryData() + ['voucher' => $v['code']]];
    }

    private function stockExport(array $d)
    {
        $reasons = ['assembly_issue', 'warranty', 'sale', 'adjust', 'other'];
        $reason = in_array($d['reason'] ?? '', $reasons, true) ? $d['reason'] : null;
        $errors = [];
        if (!$reason) {
            $errors['reason'] = 'Lý do xuất không hợp lệ';
        }
        $rows = $d['lines'] ?? [['kind' => ($d['kind'] ?? '') === 'product' ? 'product' : 'part', 'item' => $d['itemId'] ?? '', 'qty' => $d['qty'] ?? '']];
        $lines = $this->readVoucherLines($rows, false, $errors);
        foreach ($lines as [, $item, $qty]) {
            if ($qty > $item['stock']) {
                $errors['lines'] = 'Không đủ tồn kho "' . $item['name'] . '" (còn ' . $item['stock'] . ', cần ' . $qty . ')';
            }
        }
        $ref = $this->str($d, 'ref', 30);
        $orderId = $ref !== '' ? $this->idByCode('dealer_order', $ref) : null;
        if (in_array($reason, ['assembly_issue', 'sale'], true) && !$orderId) {
            $errors['ref'] = $ref === '' ? 'Cần nhập mã đơn hàng' : 'Không tìm thấy đơn ' . $ref;
        }
        $note = $this->str($d, 'note', 500);
        if (in_array($reason, ['adjust', 'other'], true) && $note === '') {
            $errors['note'] = 'Vui lòng ghi rõ lý do';
        }
        $at = $this->voucherDate($d, $errors);
        $this->fail($errors);

        $v = $this->writeVoucher($reason === 'adjust' ? 'adjust' : 'export', $reason === 'adjust' ? 'other' : $reason, -1, $lines,
            ['order_id' => $orderId, 'note' => ($reason === 'adjust' ? '[Kiểm kê] ' : '') . $note ?: null, 'created_at' => $at]);
        $qty = array_sum(array_column($lines, 2));
        return ['message' => '✓ Phiếu ' . $v['code'] . ': xuất ' . count($lines) . ' mặt hàng (' . $qty . ' đơn vị)', 'data' => $this->inventoryData() + ['voucher' => $v['code']]];
    }

    /* ======================= Nhà cung cấp ======================= */

    private function saveSupplier(array $d)
    {
        $code = $this->str($d, 'id', 20);
        $id = $code !== '' ? $this->idByCode('supplier', $code) : null;
        $errors = [];
        $this->require($errors, $d, ['name' => 'tên nhà cung cấp']);
        $name = $this->str($d, 'name');
        if ($name !== '' && (new Query())->from('supplier')->where(['name' => $name])->andFilterWhere(['<>', 'id', $id])->exists($this->db)) {
            $errors['name'] = 'Nhà cung cấp đã tồn tại';
        }
        $phone = $this->str($d, 'contact', 30);
        if ($phone !== '' && !preg_match('/^[\d.\s-]{8,15}$/', $phone)) {
            $errors['contact'] = 'Số điện thoại không hợp lệ';
        }
        $email = $this->str($d, 'email', 100);
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Email không hợp lệ';
        }
        $tax = $this->str($d, 'taxCode', 20);
        if ($tax !== '' && !preg_match('/^\d{10}(-\d{3})?$/', $tax)) {
            $errors['taxCode'] = 'Mã số thuế gồm 10 số (hoặc 10 số-3 số)';
        }
        $this->fail($errors);

        $row = ['name' => $name, 'phone' => $phone ?: null, 'email' => $email ?: null, 'address' => $this->str($d, 'address', 300) ?: null, 'tax_code' => $tax ?: null];
        if ($id) {
            $this->update('supplier', $row, ['id' => $id]);
        } else {
            $code = $this->nextCode('supplier', 'NCC', 2);
            $this->insert('supplier', array_merge($row, ['code' => $code]));
        }
        return ['message' => ($id ? '✓ Đã cập nhật ' : '✓ Đã thêm nhà cung cấp ') . $name, 'data' => ['id' => $code, 'suppliers' => R::suppliers()]];
    }

    /** Phiếu trả hàng NCC: nhiều dòng (máy + linh kiện), giá trị theo giá vốn hiện tại; chọn có trừ công nợ NCC hay không */
    private function createReturn(array $d)
    {
        $supplierId = $this->idByCode('supplier', $d['supplierId'] ?? '');
        $errors = [];
        if (!$supplierId) {
            $errors['lines'] = 'Nhà cung cấp không hợp lệ';
        }
        $lines = $this->readVoucherLines($d['lines'] ?? [], false, $errors);
        foreach ($lines as [, $item, $qty]) {
            if ($qty > $item['stock']) {
                $errors['lines'] = 'Không đủ tồn kho "' . $item['name'] . '" (còn ' . $item['stock'] . ', trả ' . $qty . ')';
            }
        }
        $this->require($errors, $d, ['reason' => 'lý do trả hàng']);
        $this->fail($errors);

        $total = 0;
        foreach ($lines as [, , $qty, $price]) {
            $total += $qty * $price;
        }
        $id = $this->insert('supplier_return', [
            'supplier_id' => $supplierId, 'reason' => $this->str($d, 'reason', 300), 'total_amount' => $total,
            'deduct_debt' => !empty($d['deductDebt']) && $d['deductDebt'] !== '0' ? 1 : 0, 'status' => 'pending', 'created_by' => $this->userId,
        ]);
        foreach ($lines as [$kind, $item, $qty, $price]) {
            $this->insert('supplier_return_item', ['return_id' => $id, 'item_type' => $kind, 'item_id' => $item['id'], 'qty' => $qty, 'unit_price' => $price]);
        }
        $qty = array_sum(array_column($lines, 2));
        return ['message' => '✓ ' . R::code('TH', $id) . ': yêu cầu trả ' . count($lines) . ' mặt hàng (' . $qty . ' đơn vị)', 'data' => ['suppliers' => R::suppliers()]];
    }

    /** Chờ gửi → Đã gửi (xuất kho trả hàng) → NCC đã nhận (trừ công nợ nếu đã chọn) */
    private function nextReturnStatus(array $d)
    {
        $id = (int)preg_replace('/\D/', '', (string)($d['id'] ?? ''));
        $r = (new Query())->from('supplier_return')->where(['id' => $id])->one($this->db);
        $next = ['pending' => 'sent', 'sent' => 'done'];
        if (!$r || !isset($next[$r['status']])) {
            throw new Invalid([], 'Yêu cầu trả hàng không thể chuyển trạng thái');
        }
        $row = ['status' => $next[$r['status']]];
        $msg = '';
        if ($r['status'] === 'pending') {
            $lines = [];
            foreach ((new Query())->from('supplier_return_item')->where(['return_id' => $id])->orderBy('id')->all($this->db) as $it) {
                $code = (new Query())->select('code')->from($it['item_type'] === 'part' ? 'part' : 'product')->where(['id' => $it['item_id']])->scalar($this->db);
                $item = $this->itemRow($it['item_type'], $code);
                if (!$item) {
                    throw new Invalid([], 'Hàng trong phiếu trả không còn tồn tại');
                }
                $lines[] = [$it['item_type'], $item, (int)$it['qty'], (int)$it['unit_price']];
            }
            $v = $this->writeVoucher('return', 'other', -1, $lines, ['supplier_id' => $r['supplier_id'], 'note' => 'Trả NCC ' . R::code('TH', $id) . ': ' . $r['reason']]);
            $row['voucher_id'] = $v['id'];
            $msg = ' · phiếu ' . $v['code'];
        } elseif ((int)$r['deduct_debt'] === 1 && (int)$r['total_amount'] > 0) {
            $this->supplierLedger($r['supplier_id'], 'return', -(int)$r['total_amount'], 'Trả hàng ' . R::code('TH', $id) . ' trừ nợ', ['return_id' => $id]);
            $msg = ' · trừ nợ NCC ' . D::money($r['total_amount']);
        }
        $this->update('supplier_return', $row, ['id' => $id]);
        $labels = ['sent' => 'Đã gửi NCC (xuất kho trả hàng)', 'done' => 'NCC đã nhận'];
        return ['message' => '✓ ' . R::code('TH', $id) . ': ' . $labels[$row['status']] . $msg, 'data' => ['suppliers' => R::suppliers()]];
    }

    /* ======================= Công nợ nhà cung cấp ======================= */

    /** Ghi sổ công nợ NCC. $amount có dấu: dương = tăng nợ phải trả, âm = giảm. Trả id dòng sổ. */
    private function supplierLedger($supplierId, $type, $amount, $note, array $refs = [], $at = null)
    {
        $current = (int)(new Query())->select('current_debt')->from('supplier')->where(['id' => $supplierId])->scalar($this->db);
        $after = $current + (int)$amount;
        $row = array_merge([
            'supplier_id' => $supplierId, 'type' => $type, 'amount' => (int)$amount, 'balance_after' => $after,
            'note' => $note, 'created_by' => $this->userId,
        ], $refs);
        if ($at) {
            $row['created_at'] = $at;
        }
        $id = $this->insert('supplier_ledger', $row);
        $this->update('supplier', ['current_debt' => $after], ['id' => $supplierId]);
        return $id;
    }

    private function insertSupplierPayment($supplierId, $amount, $method, $date, $note, $voucherId = null)
    {
        $code = $this->nextCode('supplier_payment', 'PC' . date('Y'), 4);
        $id = $this->insert('supplier_payment', [
            'code' => $code, 'supplier_id' => $supplierId, 'voucher_id' => $voucherId, 'amount' => $amount, 'method' => $method,
            'paid_at' => $date, 'note' => $note, 'created_by' => $this->userId,
        ]);
        $this->supplierLedger($supplierId, 'payment', -$amount, 'Phiếu chi ' . $code . ' · ' . $method . ($note ? ' · ' . $note : ''), ['payment_id' => $id], $date . ' ' . date('H:i:s'));
        return $code;
    }

    private function supplierRow($code)
    {
        $s = (new Query())->from('supplier')->where(['code' => (string)$code, 'status' => 1])->one($this->db);
        if (!$s) {
            throw new Invalid([], 'Nhà cung cấp không tồn tại');
        }
        return $s;
    }

    /** Chi trả NCC (phiếu chi), không vượt số đang nợ */
    private function paySupplier(array $d)
    {
        $s = $this->supplierRow($d['supplierId'] ?? '');
        $debt = (int)$s['current_debt'];
        $errors = [];
        $amount = $this->positive($errors, $d, 'amount', 'Số tiền trả');
        if ($amount && $amount > $debt) {
            $errors['amount'] = $debt > 0 ? 'Vượt số đang nợ NCC (' . D::money($debt) . ')' : 'Không còn nợ nhà cung cấp này';
        }
        $method = in_array($d['method'] ?? '', D::PAID_METHODS, true) ? $d['method'] : null;
        if (!$method) {
            $errors['method'] = 'Vui lòng chọn hình thức trả';
        }
        $date = $this->isoDate($d['date'] ?? '', 'date', $errors);
        $this->fail($errors);

        $code = $this->insertSupplierPayment($s['id'], $amount, $method, $date, $this->str($d, 'note', 300) ?: null);
        return ['message' => '✓ ' . $code . ': đã trả ' . $s['name'] . ' ' . D::money($amount) . ' · còn nợ ' . D::money($debt - $amount), 'data' => ['suppliers' => R::suppliers()]];
    }

    /** Huỷ phiếu chi (có lý do, không xoá): ghi nợ lại */
    private function voidSupplierPayment(array $d)
    {
        $pay = (new Query())->from('supplier_payment')->where(['code' => (string)($d['code'] ?? '')])->one($this->db);
        if (!$pay || $pay['voided_at']) {
            throw new Invalid([], $pay ? 'Phiếu chi đã bị huỷ trước đó' : 'Phiếu chi không tồn tại');
        }
        $reason = $this->str($d, 'reason', 300);
        if ($reason === '') {
            throw new Invalid(['reason' => 'Vui lòng ghi lý do huỷ phiếu chi']);
        }
        $this->update('supplier_payment', ['voided_at' => date('Y-m-d H:i:s'), 'voided_by' => $this->userId, 'void_reason' => $reason], ['id' => $pay['id']]);
        $this->supplierLedger($pay['supplier_id'], 'payment_void', (int)$pay['amount'], 'Huỷ phiếu chi ' . $pay['code'] . ' · ' . $reason, ['payment_id' => $pay['id']]);
        return ['message' => 'Đã huỷ phiếu chi ' . $pay['code'] . ' (' . D::money($pay['amount']) . ')', 'data' => ['suppliers' => R::suppliers()]];
    }

    /** Điều chỉnh công nợ NCC: số dư đầu kỳ, chiết khấu, đối chiếu... (bắt buộc ghi lý do) */
    private function adjustSupplierDebt(array $d)
    {
        $s = $this->supplierRow($d['supplierId'] ?? '');
        $errors = [];
        $amount = $this->positive($errors, $d, 'amount', 'Số tiền');
        $up = ($d['direction'] ?? '') !== 'down';
        if ($amount && !$up && $amount > (int)$s['current_debt']) {
            $errors['amount'] = 'Giảm vượt số đang nợ (' . D::money($s['current_debt']) . ')';
        }
        $note = $this->str($d, 'note', 250);
        if ($note === '') {
            $errors['note'] = 'Vui lòng ghi lý do điều chỉnh';
        }
        $date = $this->isoDate($d['date'] ?? '', 'date', $errors);
        $this->fail($errors);

        $this->supplierLedger($s['id'], 'adjust', $up ? $amount : -$amount, 'Điều chỉnh: ' . $note, [], $date . ' ' . date('H:i:s'));
        $after = (int)$s['current_debt'] + ($up ? $amount : -$amount);
        return ['message' => '✓ Đã ' . ($up ? 'tăng' : 'giảm') . ' nợ ' . $s['name'] . ' ' . D::money($amount) . ' · còn nợ ' . D::money($after), 'data' => ['suppliers' => R::suppliers()]];
    }

    /* ======================= Đại lý & công nợ ======================= */

    private function saveDealer(array $d)
    {
        $code = $this->str($d, 'id', 20);
        $id = $code !== '' ? $this->idByCode('dealer', $code) : null;
        $errors = [];
        $this->require($errors, $d, ['name' => 'tên đại lý', 'contact' => 'số điện thoại', 'province' => 'tỉnh / thành phố', 'limit' => 'hạn mức công nợ']);
        $name = $this->str($d, 'name');
        if ($name !== '' && (new Query())->from('dealer')->where(['name' => $name])->andFilterWhere(['<>', 'id', $id])->exists($this->db)) {
            $errors['name'] = 'Tên đại lý đã tồn tại';
        }
        if (!empty($d['contact']) && !self::isPhone($d['contact'])) {
            $errors['contact'] = 'Số điện thoại không hợp lệ';
        }
        $provinceId = (new Query())->select('id')->from('province')->where(['province_name' => (string)($d['province'] ?? '')])->scalar($this->db);
        if (!empty($d['province']) && !$provinceId) {
            $errors['province'] = 'Tỉnh / thành phố không hợp lệ';
        }
        $level = array_search($d['level'] ?? '', D::DEALER_LEVEL_CODES, true);
        if ($level === false) {
            $errors['level'] = 'Cấp đại lý không hợp lệ';
        }
        $tax = $this->str($d, 'taxCode', 20);
        if ($tax !== '' && !preg_match('/^\d{10}(-\d{3})?$/', $tax)) {
            $errors['taxCode'] = 'Mã số thuế gồm 10 số (hoặc 10 số-3 số)';
        }
        $limit = $this->int($d, 'limit');
        if ($limit === false || ($limit !== null && $limit < 0)) {
            $errors['limit'] = 'Hạn mức không hợp lệ';
        }
        $this->fail($errors);

        $row = [
            'name' => $name, 'contact_name' => $this->str($d, 'contactName') ?: null, 'phone' => $this->str($d, 'contact', 30),
            'province_id' => $provinceId, 'address' => $this->str($d, 'address', 300) ?: null, 'tax_code' => $tax ?: null,
            'level' => $level, 'credit_limit' => $limit,
        ] + (isset($d['showOnWeb']) ? ['show_on_web' => (string)$d['showOnWeb'] === '1' ? 1 : 0] : []);
        if ($id) {
            $this->update('dealer', $row, ['id' => $id]);
        } else {
            $code = $this->nextCode('dealer', 'DL');
            $this->insert('dealer', array_merge($row, ['code' => $code, 'sale_id' => $this->role === 'sale' ? $this->userId : null]));
        }
        return ['message' => ($id ? '✓ Đã cập nhật ' : '✓ Đã thêm ') . $name . ' (' . $code . ')', 'data' => ['dealer' => R::dealer($code)]];
    }

    private function collectPayment(array $d)
    {
        $dealer = (new Query())->from('dealer')->where(['code' => (string)($d['dealerId'] ?? '')])->one($this->db);
        if (!$dealer) {
            throw new Invalid(['amount' => 'Đại lý không tồn tại']);
        }
        $debt = (int)$dealer['current_debt'];
        $errors = [];
        $amount = $this->positive($errors, $d, 'amount', 'Số tiền');
        if ($amount && $amount > $debt) {
            $errors['amount'] = 'Không được thu vượt dư nợ (' . D::money($debt) . ')';
        }
        $method = in_array($d['method'] ?? '', ['Tiền mặt', 'Chuyển khoản'], true) ? $d['method'] : null;
        if (!$method) {
            $errors['method'] = 'Hình thức không hợp lệ';
        }
        $date = $this->isoDate($d['date'] ?? '', 'date', $errors);
        $this->fail($errors);

        $after = $debt - $amount;
        $this->insert('dealer_ledger', [
            'dealer_id' => $dealer['id'], 'type' => 'credit', 'amount' => $amount, 'balance_after' => $after, 'method' => $method,
            'note' => $this->str($d, 'note', 300) ?: null, 'created_by' => $this->userId, 'created_at' => $date . ' ' . date('H:i:s'),
        ]);
        $this->update('dealer', ['current_debt' => $after], ['id' => $dealer['id']]);
        return ['message' => '✓ Đã thu ' . D::money($amount) . ' — dư nợ còn ' . D::money($after), 'data' => ['dealer' => R::dealer($dealer['code'])]];
    }

    /* ======================= CRM ======================= */

    private function leadId($code)
    {
        $id = (int)preg_replace('/\D/', '', (string)$code);
        $query = (new Query())->from('crm_lead')->where(['id' => $id])->andFilterWhere(['sale_id' => AgrimacAuth::leadSaleScope()]);
        if (!$id || !$query->exists($this->db)) {
            throw new Invalid([], 'Khách tiềm năng không tồn tại hoặc không do bạn phụ trách');
        }
        return $id;
    }

    private function leadData($id)
    {
        return $this->find(R::leads(), R::code('L', $id));
    }

    private function saveLead(array $d)
    {
        $errors = [];
        $this->require($errors, $d, ['name' => 'tên khách / tổ chức', 'phone' => 'số điện thoại', 'product' => 'sản phẩm quan tâm', 'value' => 'giá trị dự kiến', 'sale' => 'Sale phụ trách']);
        $phone = $this->str($d, 'phone', 30);
        if ($phone !== '' && !self::isPhone($phone)) {
            $errors['phone'] = 'Số điện thoại không hợp lệ (10–11 số, bắt đầu bằng 0)';
        } elseif ($phone !== '') {
            $digits = preg_replace('/\D/', '', $phone);
            $exists = (new Query())->from('crm_lead')->where(new Expression("REPLACE(REPLACE(REPLACE(phone,'.',''),' ',''),'-','') = :p", [':p' => $digits]))->exists($this->db);
            if ($exists) {
                $errors['phone'] = 'Số điện thoại đã có trong pipeline';
            }
        }
        $productId = (new Query())->select('id')->from('product')->where(['is_delete' => 0])
            ->andWhere(['or', ['code' => (string)($d['product'] ?? '')], ['name' => (string)($d['product'] ?? '')]])->orderBy('id')->scalar($this->db);
        if (!empty($d['product']) && !$productId) {
            $errors['product'] = 'Sản phẩm không hợp lệ';
        }
        $dealerId = !empty($d['dealer']) ? $this->idByCode('dealer', $d['dealer']) : null;
        $saleId = AgrimacAuth::leadSaleScope() ?? $this->employeeByName($d['sale'] ?? '', 'sale');
        if (!empty($d['sale']) && !$saleId) {
            $errors['sale'] = 'Sale không hợp lệ';
        }
        $stage = array_search($d['stage'] ?? '', D::LEAD_STAGE_CODES, true);
        $value = $this->int($d, 'value');
        if ($value === false || ($value !== null && $value < 0)) {
            $errors['value'] = 'Giá trị không hợp lệ';
        }
        $this->fail($errors);

        $id = $this->insert('crm_lead', [
            'name' => $this->str($d, 'name'), 'phone' => $phone, 'dealer_id' => $dealerId, 'sale_id' => $saleId, 'product_id' => $productId,
            'expected_value' => (int)$value, 'stage' => $stage ?: 'approach',
        ]);
        $note = $this->str($d, 'note', 2000);
        if ($note !== '') {
            $this->insert('crm_lead_note', ['lead_id' => $id, 'content' => $note, 'created_by' => $this->userId]);
        }
        return ['message' => '✓ Đã thêm "' . $this->str($d, 'name') . '" vào giai đoạn ' . D::LEAD_STAGE_CODES[$stage ?: 'approach'], 'data' => ['lead' => $this->leadData($id)]];
    }

    private function setLeadStage(array $d)
    {
        $id = $this->leadId($d['id'] ?? '');
        $stage = array_search($d['stage'] ?? '', D::LEAD_STAGE_CODES, true);
        if ($stage === false) {
            throw new Invalid([], 'Giai đoạn không hợp lệ');
        }
        $this->update('crm_lead', ['stage' => $stage, 'updated_at' => date('Y-m-d H:i:s')], ['id' => $id]);
        return ['message' => '✓ Chuyển sang ' . D::LEAD_STAGE_CODES[$stage], 'data' => ['lead' => $this->leadData($id)]];
    }

    private function addLeadNote(array $d)
    {
        $id = $this->leadId($d['id'] ?? '');
        $text = $this->str($d, 'text', 2000);
        if ($text === '') {
            throw new Invalid([], 'Nội dung ghi chú trống');
        }
        $this->insert('crm_lead_note', ['lead_id' => $id, 'content' => $text, 'created_by' => $this->userId]);
        $this->update('crm_lead', ['updated_at' => date('Y-m-d H:i:s')], ['id' => $id]);
        return ['message' => '✓ Đã lưu ghi chú', 'data' => ['lead' => $this->leadData($id)]];
    }

    /* ======================= Đơn hàng ======================= */

    /* ---------------- Đơn hàng: dùng chung ---------------- */

    private function loadOrder($code, array $statuses, array $types = null)
    {
        $o = (new Query())->from('dealer_order')->where(['code' => (string)$code])->one($this->db);
        if (!$o) {
            throw new Invalid([], 'Đơn hàng không tồn tại');
        }
        if ($types !== null && !in_array($o['type'], $types, true)) {
            throw new Invalid([], 'Thao tác không áp dụng cho ' . mb_strtolower(D::ORDER_TYPES[$o['type']]['label']));
        }
        if (!in_array($o['status'], $statuses, true)) {
            throw new Invalid([], 'Đơn ' . $o['code'] . ' đang ở trạng thái "' . D::orderStatusLabel($o['type'], $o['status']) . '", không thực hiện được thao tác này');
        }
        $o['items'] = (new Query())->select([
            'i.*', 'code' => 'COALESCE(p.code, pt.code)', 'name' => 'COALESCE(p.name, pt.name)',
            'stock' => "IF(i.item_type = 'part', pt.stock, p.quantity_in_stock)", 'cost' => "IF(i.item_type = 'part', pt.cost_price, p.cost_price)",
        ])->from('dealer_order_item i')->leftJoin('product p', "p.id = i.product_id AND i.item_type = 'product'")
            ->leftJoin('part pt', "pt.id = i.part_id AND i.item_type = 'part'")->where(['i.order_id' => $o['id']])->orderBy('i.id')->all($this->db);
        return $o;
    }

    private function setOrderStatus(array $o, $to, array $row = [], $note = null)
    {
        $this->update('dealer_order', array_merge($row, ['status' => $to, 'updated_at' => date('Y-m-d H:i:s')]), ['id' => $o['id']]);
        $this->insert('dealer_order_log', ['order_id' => $o['id'], 'from_status' => $o['status'], 'to_status' => $to, 'employee_id' => $this->userId, 'note' => $note]);
    }

    /**
     * Bước chân tay của Kho vận do Kinh doanh / CEO bấm thay (kho báo miệng): ghi rõ vào lịch sử đơn.
     */
    private function onBehalf($note = null)
    {
        if ($this->role === 'delivery') {
            return $note;
        }
        $who = $this->role === 'admin' ? 'CEO' : 'Kinh doanh';
        return ($note ? $note . ' · ' : '') . $who . ' xác nhận thay kho (theo báo của kho)';
    }

    private function orderResult($message, $code)
    {
        $order = R::order($code);
        return ['message' => $message, 'data' => [
            'order' => $order, 'dealer' => $order['dealerId'] ? R::dealer($order['dealerId']) : null, 'parts' => R::parts(),
        ]];
    }

    private function productByKey($key)
    {
        $key = trim((string)$key);
        if ($key === '') {
            return null;
        }
        return (new Query())->from('product')->where(['is_delete' => 0])->andWhere(['or', ['code' => $key], ['name' => $key]])->orderBy('id')->one($this->db);
    }

    private function orderParts(array $o)
    {
        return (new Query())->select(['op.*', 'pt.code', 'pt.name', 'pt.stock', 'pt.cost_price'])->from('dealer_order_part op')
            ->innerJoin('part pt', 'pt.id = op.part_id')->where(['op.order_id' => $o['id']])->all($this->db);
    }

    /** Dòng phiếu kho cho linh kiện của đơn */
    private function partLines(array $parts)
    {
        return array_map(function ($p) {
            return ['part', ['table' => 'part', 'id' => (int)$p['part_id'], 'name' => $p['name'], 'stock' => (int)$p['stock'], 'stockCol' => 'stock'], (int)$p['qty_total'], (int)$p['unit_cost']];
        }, $parts);
    }

    /**
     * Đọc danh sách linh kiện [{part, qty}] từ form → [part_id => [row, qty]]; lỗi ghi vào $errors[$field].
     */
    private function readParts($rows, array &$errors, $field = 'parts')
    {
        $out = [];
        foreach ((array)$rows as $r) {
            $code = trim((string)($r['part'] ?? ''));
            $qty = (int)($r['qty'] ?? 0);
            if ($code === '' && $qty === 0) {
                continue;
            }
            $part = (new Query())->from('part')->where(['code' => $code])->one($this->db);
            if (!$part) {
                $errors[$field] = 'Linh kiện "' . $code . '" không tồn tại';
                continue;
            }
            if ($qty < 1) {
                $errors[$field] = 'Số lượng linh kiện "' . $part['name'] . '" phải ≥ 1';
                continue;
            }
            if (isset($out[$part['id']])) {
                $out[$part['id']][1] += $qty;
            } else {
                $out[$part['id']] = [$part, $qty];
            }
        }
        if (!$out && empty($errors[$field])) {
            $errors[$field] = 'Vui lòng chọn ít nhất một linh kiện';
        }
        return $out;
    }

    /** Ghi lại toàn bộ linh kiện của đơn; trả về tổng giá vốn (chốt giá linh kiện hiện tại). */
    private function writeOrderParts(array $o, array $parts, $perUnitDivisor = 1)
    {
        $this->db->createCommand()->delete('dealer_order_part', ['order_id' => $o['id']])->execute();
        $cost = 0;
        foreach ($parts as $partId => [$part, $qty]) {
            $this->insert('dealer_order_part', [
                'order_id' => $o['id'], 'order_item_id' => null, 'part_id' => $partId,
                'qty_per_unit' => max(1, (int)round($qty / max(1, $perUnitDivisor))), 'qty_total' => $qty, 'unit_cost' => (int)$part['cost_price'],
            ]);
            $cost += $qty * (int)$part['cost_price'];
        }
        return $cost;
    }

    /* ---------------- Tạo đơn ---------------- */

    /**
     * Chiết khấu: $type percent|amount, $value nhập (% cho phép số lẻ, hoặc số tiền) áp trên $base.
     * Trả [type, value, số tiền chiết khấu]; lỗi ghi vào $errors[$field].
     */
    private function discount($type, $value, $base, $field, array &$errors, $label = '')
    {
        $type = $type === 'percent' ? 'percent' : 'amount';
        $raw = trim(str_replace(',', '.', (string)$value));
        if ($type === 'amount') {
            $raw = preg_replace('/\D/', '', $raw);
        }
        $prefix = $label !== '' ? 'Chiết khấu "' . $label . '"' : 'Chiết khấu cuối đơn';
        if ($raw === '') {
            return [$type, 0, 0];
        }
        if (!is_numeric($raw) || (float)$raw < 0) {
            $errors[$field] = $prefix . ' không hợp lệ';
            return [$type, 0, 0];
        }
        $v = (float)$raw;
        if ($v == 0) {
            return [$type, 0, 0];
        }
        if ($type === 'percent') {
            if ($v > 100) {
                $errors[$field] = $prefix . ' tối đa 100%';
                return [$type, 0, 0];
            }
            return [$type, round($v, 2), (int)round($base * $v / 100)];
        }
        if ($v > $base) {
            $errors[$field] = $prefix . ' lớn hơn giá trị ' . ($label !== '' ? 'dòng' : 'đơn');
            return [$type, 0, 0];
        }
        return [$type, (int)$v, (int)$v];
    }

    private function createOrder(array $d)
    {
        $errors = [];
        $type = isset(D::ORDER_TYPES[$d['type'] ?? '']) ? $d['type'] : null;
        if (!$type) {
            $errors['type'] = 'Vui lòng chọn loại đơn';
        }

        // Sale phụ trách: Sale tạo đơn → chính họ (không đổi được); CEO tạo → chọn Sale
        if ($this->role === 'sale') {
            $saleId = $this->userId;
        } else {
            $saleId = $this->employeeByName($d['sale'] ?? '', 'sale');
            if (!$saleId && $type !== 'assembly') {
                $errors['sale'] = 'Vui lòng chọn Sale phụ trách';
            }
            $saleId = $saleId ?: $this->userId;
        }

        // Khách: đại lý hoặc khách lẻ (đơn lắp ráp không có khách)
        $dealerId = null;
        $customerType = null;
        $retail = ['customer_name' => null, 'customer_phone' => null, 'customer_address' => null];
        if ($type && $type !== 'assembly') {
            $customer = (string)($d['customer'] ?? '');
            if ($customer === 'retail') {
                $customerType = 'retail';
                $retail = [
                    'customer_name' => $this->str($d, 'customerName', 255),
                    'customer_phone' => $this->str($d, 'customerPhone', 30),
                    'customer_address' => $this->str($d, 'customerAddress', 300),
                ];
                $this->require($errors, $d, ['customerName' => 'tên khách hàng', 'customerPhone' => 'số điện thoại khách', 'customerAddress' => 'địa chỉ khách']);
                if ($retail['customer_phone'] !== '' && !self::isPhone($retail['customer_phone'])) {
                    $errors['customerPhone'] = 'Số điện thoại không hợp lệ (10–11 số, bắt đầu bằng 0)';
                }
            } else {
                $customerType = 'dealer';
                $dealerId = $this->idByCode('dealer', $customer, ['status' => 1]);
                if (!$dealerId) {
                    $errors['customer'] = $customer === '' ? 'Vui lòng chọn đại lý hoặc khách lẻ' : 'Đại lý không hợp lệ';
                }
            }
        }

        // Sản phẩm (đơn bán / lắp ráp) hoặc linh kiện (đơn bảo hành)
        $lines = [];
        $parts = [];
        if ($type === 'warranty') {
            $parts = $this->readParts($d['parts'] ?? [], $errors);
        } elseif ($type) {
            $seen = [];
            foreach ((array)($d['items'] ?? []) as $row) {
                // Đơn bán: dòng máy hoặc linh kiện lẻ; đơn lắp ráp: chỉ máy
                $kind = $type === 'new' && ($row['kind'] ?? '') === 'part' ? 'part' : 'product';
                $key = trim((string)($row[$kind === 'part' ? 'part' : 'product'] ?? ($row['product'] ?? '')));
                if ($key === '' && trim((string)($row['qty'] ?? '')) === '') {
                    continue;
                }
                $product = $kind === 'part'
                    ? (new Query())->from('part')->where(['code' => $key])->one($this->db)
                    : $this->productByKey($key);
                if (!$product) {
                    $errors['items'] = ($kind === 'part' ? 'Linh kiện "' : 'Sản phẩm "') . $key . '" không tồn tại';
                    continue;
                }
                $product['_kind'] = $kind;
                if (isset($seen[$kind . $product['id']])) {
                    $errors['items'] = '"' . $product['name'] . '" bị chọn trùng — gộp vào một dòng';
                    continue;
                }
                $seen[$kind . $product['id']] = true;
                $qty = (int)($row['qty'] ?? 0);
                $price = $type === 'assembly' ? 0 : (int)preg_replace('/\D/', '', (string)($row['price'] ?? ''));
                if ($qty < 1) {
                    $errors['items'] = 'Số lượng "' . $product['name'] . '" phải ≥ 1';
                } elseif ($type === 'new' && $price <= 0) {
                    $errors['items'] = 'Đơn giá "' . $product['name'] . '" phải lớn hơn 0';
                }
                $disc = $type === 'new' ? $this->discount($row['discountType'] ?? '', $row['discount'] ?? '', max(0, $qty) * $price, 'items', $errors, $product['name']) : ['amount', 0, 0];
                $lines[] = [$product, $qty, $price, $disc];
            }
            if (!$lines && empty($errors['items'])) {
                $errors['items'] = 'Vui lòng thêm ít nhất một sản phẩm';
            }
            // Đơn lắp ráp: linh kiện dự kiến (theo định mức, đã chỉnh) — kế toán xuất kho theo danh sách này
            if ($type === 'assembly' && !empty($d['parts'])) {
                $parts = $this->readParts($d['parts'], $errors);
            }
        }

        $claimId = null;
        if ($type === 'warranty' && !empty($d['warrantyRef'])) {
            $claimId = $this->idByCode('warranty_claim', $d['warrantyRef']);
            if (!$claimId) {
                $errors['warrantyRef'] = 'Không tìm thấy phiếu khiếu nại ' . $d['warrantyRef'];
            }
        }
        $this->fail($errors);

        $code = $this->nextCode('dealer_order', 'DH' . date('Y'));
        $subtotal = 0;
        foreach ($lines as [, $qty, $price, $disc]) {
            $subtotal += $qty * $price - $disc[2];
        }
        // Chiết khấu cuối đơn (chỉ đơn bán)
        $orderDisc = $type === 'new' ? $this->discount($d['discountType'] ?? '', $d['discount'] ?? '', $subtotal, 'discount', $errors) : ['amount', 0, 0];
        $this->fail($errors);
        $total = $subtotal - $orderDisc[2];
        $leadId = $type === 'new' && !empty($d['lead']) ? $this->leadId($d['lead']) : null;
        $id = $this->insert('dealer_order', array_merge([
            'code' => $code, 'type' => $type, 'dealer_id' => $dealerId, 'customer_type' => $customerType,
            'lead_id' => $leadId ?: null, 'claim_id' => $claimId, 'status' => 'pending', 'total_amount' => $total,
            'subtotal' => $subtotal, 'discount_type' => $orderDisc[0], 'discount_value' => $orderDisc[1], 'discount_amount' => $orderDisc[2],
            'sale_id' => $saleId, 'created_by' => $this->userId, 'note' => $this->str($d, 'note', 500) ?: null, 'ordered_at' => date('Y-m-d H:i:s'),
        ], $retail));
        foreach ($lines as [$product, $qty, $price, $disc]) {
            $isPart = $product['_kind'] === 'part';
            $this->insert('dealer_order_item', [
                'order_id' => $id, 'item_type' => $product['_kind'], 'product_id' => $isPart ? null : $product['id'], 'part_id' => $isPart ? $product['id'] : null,
                'qty' => $qty, 'unit_price' => $price,
                'discount_type' => $disc[0], 'discount_value' => $disc[1], 'discount_amount' => $disc[2], 'line_total' => $qty * $price - $disc[2],
            ]);
        }
        if ($parts) {
            $units = $type === 'assembly' ? array_sum(array_column($lines, 1)) : 1;
            $cost = $this->writeOrderParts(['id' => $id], $parts, $units);
            $this->update('dealer_order', ['total_cost' => $cost], ['id' => $id]);
        }
        $this->insert('dealer_order_log', ['order_id' => $id, 'to_status' => 'pending', 'employee_id' => $this->userId, 'note' => 'Tạo ' . mb_strtolower(D::ORDER_TYPES[$type]['label'])]);
        if ($leadId) {
            $this->update('crm_lead', ['order_id' => $id, 'stage' => 'won', 'updated_at' => date('Y-m-d H:i:s')], ['id' => $leadId]);
        }
        if ($claimId) {
            $this->update('warranty_claim', ['order_id' => $id], ['id' => $claimId]);
        }
        return $this->orderResult('✓ Đã tạo ' . mb_strtolower(D::ORDER_TYPES[$type]['label']) . ' ' . $code . ' — chờ duyệt', $code);
    }

    /* ---------------- Duyệt ---------------- */

    /** Số hoá đơn nội bộ tự sinh: HD + năm + 5 số (VD HD202600012) */
    private function nextInvoiceNo()
    {
        $prefix = 'HD' . date('Y');
        $max = (new Query())->from('dealer_order')->where(['like', 'invoice_no', $prefix . '%', false])
            ->max(new Expression('CAST(SUBSTRING(invoice_no, ' . (strlen($prefix) + 1) . ') AS UNSIGNED)'), $this->db);
        return $prefix . str_pad((string)((int)$max + 1), 5, '0', STR_PAD_LEFT);
    }

    private function approveOrder(array $d)
    {
        $o = $this->loadOrder($d['id'] ?? '', ['pending']);
        $errors = [];
        $invoice = null;
        $invoiceDate = null;
        if ($o['type'] === 'new') {
            $invoice = $this->str($d, 'invoiceNo', 20) ?: $this->nextInvoiceNo();
            if (!preg_match('/^[A-Za-z0-9\/-]{3,20}$/', $invoice)) {
                $errors['invoiceNo'] = 'Số hoá đơn 3–20 ký tự, chỉ gồm chữ, số, / -';
            } elseif ((new Query())->from('dealer_order')->where(['invoice_no' => $invoice])->andWhere(['<>', 'id', $o['id']])->exists($this->db)) {
                $errors['invoiceNo'] = 'Số hoá đơn đã dùng cho đơn khác';
            }
            $invoiceDate = !empty($d['invoiceDate']) ? $this->isoDate($d['invoiceDate'], 'invoiceDate', $errors) : date('Y-m-d');
        }
        $this->fail($errors);

        $over = false;
        if ($o['type'] === 'new' && $o['dealer_id']) {
            $dealer = (new Query())->from('dealer')->where(['id' => $o['dealer_id']])->one($this->db);
            $plannedDebt = $o['debt_mode'] !== null ? (int)$o['debt_amount'] : (int)$o['total_amount'];
            $over = $dealer['current_debt'] + $plannedDebt > $dealer['credit_limit'];
        }
        $note = $this->str($d, 'note', 500);
        $this->setOrderStatus($o, 'confirmed', [
            'invoice_no' => $invoice, 'invoice_date' => $invoiceDate, 'approved_by' => $this->userId, 'approved_at' => date('Y-m-d H:i:s'),
            'note' => $note !== '' ? $note : $o['note'],
        ], $over ? 'Duyệt khi đại lý vượt hạn mức công nợ' : null);
        $next = $o['type'] === 'assembly' ? 'chờ kho xuất linh kiện' : 'chuyển xuống kho';
        return $this->orderResult('✓ Đã duyệt ' . $o['code'] . ($invoice ? ' · HĐ ' . $invoice : '') . ' — ' . $next, $o['code']);
    }

    /* ---------------- Kho: xuất kho (máy / linh kiện) ---------------- */

    private function exportOrder(array $d)
    {
        $o = $this->loadOrder($d['id'] ?? '', ['confirmed']);
        $errors = [];
        $date = !empty($d['exportDate']) ? $this->isoDate($d['exportDate'], 'exportDate', $errors) : date('Y-m-d');
        $note = $this->str($d, 'note', 500) ?: null;
        $parts = [];
        if ($o['type'] === 'assembly') {
            $parts = $this->readParts($d['parts'] ?? [], $errors);
        }
        $this->fail($errors);

        $extra = ['order_id' => $o['id'], 'note' => $note, 'created_at' => $date . ' ' . date('H:i:s')];
        $label = '';
        if ($o['type'] === 'new') {
            $lines = [];
            foreach ($o['items'] as $it) {
                $kind = $it['item_type'] === 'part' ? 'part' : 'product';
                $lines[] = [$kind, $this->itemRow($kind, $it['code']), (int)$it['qty'], (int)$it['unit_price']];
            }
            $v = $this->writeVoucher('export', 'sale', -1, $lines, $extra);
            // Serial bảo hành chỉ sinh cho máy, không cho linh kiện lẻ
            $machines = array_filter($o['items'], function ($it) { return $it['item_type'] !== 'part'; });
            foreach ($machines as $it) {
                for ($i = 0; $i < (int)$it['qty']; $i++) {
                    $this->insert('warranty', [
                        'serial' => $this->newSerial($it['code']), 'qr_token' => Yii::$app->security->generateRandomString(12),
                        'product_id' => $it['product_id'], 'order_id' => $o['id'], 'dealer_id' => $o['dealer_id'], 'status' => 'unactivated',
                        'customer_name' => $o['customer_type'] === 'retail' ? $o['customer_name'] : null,
                        'customer_phone' => $o['customer_type'] === 'retail' ? $o['customer_phone'] : null,
                        'customer_address' => $o['customer_type'] === 'retail' ? $o['customer_address'] : null,
                    ]);
                }
            }
            $cost = 0;
            foreach ($o['items'] as $it) {
                $cost += (int)$it['qty'] * (int)$it['cost'];
            }
            $this->update('dealer_order', ['total_cost' => $cost], ['id' => $o['id']]);
            $partQty = array_sum(array_column(array_filter($o['items'], function ($it) { return $it['item_type'] === 'part'; }), 'qty'));
            $label = 'xuất ' . array_sum(array_column($machines, 'qty')) . ' máy' . ($partQty ? ' + ' . $partQty . ' linh kiện' : '') . ', sinh serial bảo hành — chờ kho gửi nhà xe';
        } elseif ($o['type'] === 'warranty') {
            $current = $this->orderParts($o);
            if (!$current) {
                throw new Invalid([], 'Đơn bảo hành chưa có linh kiện');
            }
            $v = $this->writeVoucher('export', 'warranty', -1, $this->partLines($current), $extra);
            $label = 'xuất linh kiện bảo hành — chờ kho gửi nhà xe';
        } else {
            $totalUnits = array_sum(array_column($o['items'], 'qty'));
            $cost = $this->writeOrderParts($o, $parts, $totalUnits);
            $this->update('dealer_order', ['total_cost' => $cost], ['id' => $o['id']]);
            $v = $this->writeVoucher('export', 'assembly_issue', -1, $this->partLines($this->orderParts($o)), $extra);
            $label = 'xuất ' . count($parts) . ' loại linh kiện — chờ bộ phận lắp ráp nhận';
        }
        $this->setOrderStatus($o, 'exported', ['exporter_id' => $this->userId, 'exported_at' => $date . ' ' . date('H:i:s')], $this->onBehalf('Phiếu ' . $v['code']));
        return $this->orderResult('✓ Phiếu ' . $v['code'] . ': ' . $label, $o['code']);
    }

    /** Định mức linh kiện mặc định của đơn lắp ráp = BOM từng sản phẩm × số lượng (nút "Lấy tự động") */
    public static function assemblyBom(array $items)
    {
        $need = [];
        foreach ($items as $it) {
            $bom = (new Query())->select(['b.qty', 'pt.code'])->from('product_bom b')->innerJoin('part pt', 'pt.id = b.part_id')
                ->where(['b.product_id' => $it['product_id']])->all();
            foreach ($bom as $b) {
                $need[$b['code']] = ($need[$b['code']] ?? 0) + (int)$b['qty'] * (int)$it['qty'];
            }
        }
        return $need;
    }

    private function newSerial($productCode)
    {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $s = $productCode . '-';
            for ($i = 0; $i < 4; $i++) {
                $s .= $chars[random_int(0, strlen($chars) - 1)];
            }
        } while ((new Query())->from('warranty')->where(['serial' => $s])->exists($this->db));
        return $s;
    }

    /**
     * Đưa số nợ đã ghi sổ của đơn về $newDebt: chỉ ghi phần chênh lệch vào sổ công nợ
     * (debit = tăng, debit_reverse = giảm) và cập nhật dư nợ đại lý. Trả về chênh lệch đã ghi.
     */
    private function applyOrderDebt(array $o, $newDebt, $note)
    {
        $delta = (int)$newDebt - (int)$o['debt_recorded'];
        if ($delta !== 0) {
            $dealer = (new Query())->from('dealer')->where(['id' => $o['dealer_id']])->one($this->db);
            $after = (int)$dealer['current_debt'] + $delta;
            $this->insert('dealer_ledger', [
                'dealer_id' => $dealer['id'], 'type' => $delta > 0 ? 'debit' : 'debit_reverse', 'amount' => abs($delta),
                'balance_after' => $after, 'order_id' => $o['id'], 'note' => $note, 'created_by' => $this->userId,
            ]);
            $this->update('dealer', ['current_debt' => $after], ['id' => $dealer['id']]);
        }
        $this->update('dealer_order', ['debt_recorded' => (int)$newDebt], ['id' => $o['id']]);
        return $delta;
    }

    /** Chọn / sửa thanh toán – công nợ của đơn đại lý (mọi trạng thái trừ đã huỷ). */
    /* ---------------- Phiếu thu theo đơn (trả nhiều lần) ---------------- */

    private function orderPaid($orderId)
    {
        return (int)(new Query())->from('dealer_order_payment')->where(['order_id' => $orderId, 'voided_at' => null])->sum('amount', $this->db);
    }

    /** Cập nhật tình trạng thanh toán của đơn theo các phiếu thu còn hiệu lực */
    private function syncOrderPaid(array $o)
    {
        $paid = $this->orderPaid($o['id']);
        $debt = max(0, (int)$o['total_amount'] - $paid);
        $last = (new Query())->select('method')->from('dealer_order_payment')->where(['order_id' => $o['id'], 'voided_at' => null])->orderBy(['id' => SORT_DESC])->scalar($this->db);
        $this->update('dealer_order', [
            'debt_mode' => $paid <= 0 ? 'full' : ($debt <= 0 ? 'paid' : 'partial'), 'debt_amount' => $debt, 'paid_method' => $last ?: null,
            'debt_updated_at' => date('Y-m-d H:i:s'), 'debt_updated_by' => $this->userId,
        ], ['id' => $o['id']]);
        return [$paid, $debt];
    }

    /** Ghi sổ công nợ đại lý: $type credit (thu) / debit (huỷ phiếu thu) */
    private function ledgerEntry(array $o, $type, $amount, $method, $note, $at = null)
    {
        $dealer = (new Query())->from('dealer')->where(['id' => $o['dealer_id']])->one($this->db);
        $after = (int)$dealer['current_debt'] + ($type === 'credit' ? -$amount : $amount);
        $id = $this->insert('dealer_ledger', array_filter([
            'dealer_id' => $dealer['id'], 'type' => $type, 'amount' => $amount, 'balance_after' => $after, 'order_id' => $o['id'],
            'method' => $method, 'note' => $note, 'created_by' => $this->userId, 'created_at' => $at,
        ], function ($v) { return $v !== null; }));
        $this->update('dealer', ['current_debt' => $after], ['id' => $dealer['id']]);
        $this->update('dealer_order', ['debt_recorded' => new Expression('debt_recorded ' . ($type === 'credit' ? '- ' : '+ ') . (int)$amount)], ['id' => $o['id']]);
        return $id;
    }

    private function payOrder(array $d)
    {
        $o = $this->loadOrder($d['id'] ?? '', ['pending', 'confirmed', 'exported', 'shipping', 'delivered']);
        if ($o['type'] !== 'new' || !$o['dealer_id']) {
            throw new Invalid([], 'Chỉ đơn bán cho đại lý mới ghi nhận thanh toán / công nợ');
        }
        $debt = (int)$o['total_amount'] - $this->orderPaid($o['id']);
        $errors = [];
        $amount = $this->positive($errors, $d, 'amount', 'Số tiền trả');
        if ($amount && $amount > $debt) {
            $errors['amount'] = $debt > 0 ? 'Vượt số còn nợ của đơn (' . D::money($debt) . ')' : 'Đơn đã thanh toán đủ';
        }
        $method = in_array($d['method'] ?? '', D::PAID_METHODS, true) ? $d['method'] : null;
        if (!$method) {
            $errors['method'] = 'Vui lòng chọn hình thức trả';
        }
        $date = $this->isoDate($d['date'] ?? '', 'date', $errors);
        $note = $this->str($d, 'note', 300) ?: null;
        $this->fail($errors);

        $code = $this->nextCode('dealer_order_payment', 'PT' . date('Y'), 4);
        // Đơn đã giao (nợ đã vào sổ): ghi thu vào sổ công nợ đại lý ngay; chưa giao: khi giao chỉ ghi nợ phần còn lại
        $ledgerId = $o['status'] === 'delivered'
            ? $this->ledgerEntry($o, 'credit', $amount, $method, 'Thu đơn ' . $o['code'] . ' · ' . $code . ($note ? ' · ' . $note : ''), $date . ' ' . date('H:i:s'))
            : null;
        $this->insert('dealer_order_payment', [
            'code' => $code, 'order_id' => $o['id'], 'dealer_id' => $o['dealer_id'], 'amount' => $amount, 'method' => $method,
            'paid_at' => $date, 'note' => $note, 'ledger_id' => $ledgerId, 'created_by' => $this->userId,
        ]);
        [$paid, $left] = $this->syncOrderPaid($o);
        $this->insert('dealer_order_log', [
            'order_id' => $o['id'], 'from_status' => $o['status'], 'to_status' => $o['status'], 'employee_id' => $this->userId,
            'note' => 'Phiếu thu ' . $code . ': ' . D::money($amount) . ' (' . $method . ', ngày ' . date('d/m/Y', strtotime($date)) . ') · còn nợ ' . D::money($left),
        ]);
        return $this->orderResult('✓ ' . $code . ': đã thu ' . D::money($amount) . ' · ' . ($left > 0 ? 'đơn còn nợ ' . D::money($left) : 'đơn đã thanh toán đủ'), $o['code']);
    }

    private function voidPayment(array $d)
    {
        $pay = (new Query())->from('dealer_order_payment')->where(['code' => (string)($d['code'] ?? '')])->one($this->db);
        if (!$pay || $pay['voided_at']) {
            throw new Invalid([], $pay ? 'Phiếu thu đã bị huỷ trước đó' : 'Phiếu thu không tồn tại');
        }
        $code = (new Query())->select('code')->from('dealer_order')->where(['id' => $pay['order_id']])->scalar($this->db);
        $o = $this->loadOrder($code, ['pending', 'confirmed', 'exported', 'shipping', 'delivered']);
        $reason = $this->str($d, 'reason', 300);
        if ($reason === '') {
            throw new Invalid(['reason' => 'Vui lòng ghi lý do huỷ phiếu thu']);
        }
        // Đơn đã giao: số đã thu (dù thu trước hay sau khi giao) đang làm giảm nợ trong sổ → ghi nợ lại
        if ($o['status'] === 'delivered') {
            $this->ledgerEntry($o, 'debit', (int)$pay['amount'], null, 'Huỷ phiếu thu ' . $pay['code'] . ' đơn ' . $o['code'] . ' · ' . $reason);
        }
        $this->update('dealer_order_payment', ['voided_at' => date('Y-m-d H:i:s'), 'voided_by' => $this->userId, 'void_reason' => $reason], ['id' => $pay['id']]);
        [, $left] = $this->syncOrderPaid($o);
        $this->insert('dealer_order_log', [
            'order_id' => $o['id'], 'from_status' => $o['status'], 'to_status' => $o['status'], 'employee_id' => $this->userId,
            'note' => 'Huỷ phiếu thu ' . $pay['code'] . ' (' . D::money($pay['amount']) . '): ' . $reason . ' · còn nợ ' . D::money($left),
        ]);
        return $this->orderResult('Đã huỷ phiếu thu ' . $pay['code'] . ' · đơn còn nợ ' . D::money($left), $o['code']);
    }

    /* ---------------- Giao hàng: gửi nhà xe → khách xác nhận nhận ---------------- */

    private function shipOrder(array $d)
    {
        $o = $this->loadOrder($d['id'] ?? '', ['exported'], ['new', 'warranty']);
        $errors = [];
        $carrierId = (int)($d['carrierId'] ?? 0);
        if (!$carrierId || !(new Query())->from('carrier')->where(['id' => $carrierId, 'is_delete' => 0])->exists($this->db)) {
            $errors['carrierId'] = 'Vui lòng chọn nhà xe';
        }
        if ($this->role === 'delivery') {
            $deliveryId = $this->userId;
        } else {
            // Kinh doanh / CEO bấm thay: chọn nhân viên kho đã đi gửi (tính hoa hồng giao hàng)
            $deliveryId = $this->employeeByName($d['delivery'] ?? '', 'delivery');
            if (!$deliveryId) {
                $errors['delivery'] = 'Vui lòng chọn nhân viên kho đã gửi hàng';
            }
        }
        $date = !empty($d['shipDate']) ? $this->isoDate($d['shipDate'], 'shipDate', $errors) : date('Y-m-d');
        $images = [];
        foreach ((array)($d['images'] ?? []) as $url) {
            $url = trim((string)$url);
            if ($url === '') {
                continue;
            }
            if (strpos($url, '/' . self::SHIP_IMAGE_DIR . '/') !== 0 || strpos($url, '..') !== false) {
                $errors['images'] = 'Ảnh không hợp lệ, vui lòng tải lại';
            }
            $images[] = $url;
        }
        if (count($images) > D::SHIP_IMAGE_MAX) {
            $errors['images'] = 'Tối đa ' . D::SHIP_IMAGE_MAX . ' ảnh';
        }
        $this->fail($errors);

        $this->setOrderStatus($o, 'shipping', [
            'carrier_id' => $carrierId, 'delivery_id' => $deliveryId, 'shipped_at' => $date . ' ' . date('H:i:s'),
            'ship_images' => $images ? json_encode(array_values($images)) : null, 'delivery_note' => $this->str($d, 'note', 500) ?: null,
        ], $this->onBehalf());
        $carrier = (new Query())->select('name')->from('carrier')->where(['id' => $carrierId])->scalar($this->db);
        return $this->orderResult('✓ Đã gửi ' . $o['code'] . ' qua nhà xe ' . $carrier . ($images ? ' · ' . count($images) . ' ảnh' : ''), $o['code']);
    }

    /** Khách đã nhận hàng → hoàn thành: ghi công nợ đại lý (đơn bán), tính hoa hồng Sale + giao hàng */
    private function receiveOrder(array $d)
    {
        $o = $this->loadOrder($d['id'] ?? '', ['shipping'], ['new', 'warranty']);
        $errors = [];
        if (!empty($d['receiverPhone']) && !self::isPhone($d['receiverPhone'])) {
            $errors['receiverPhone'] = 'Số điện thoại không hợp lệ';
        }
        $date = !empty($d['receivedDate']) ? $this->isoDate($d['receivedDate'], 'receivedDate', $errors) : date('Y-m-d');
        $this->fail($errors);

        $debt = 0;
        if ($o['type'] === 'new') {
            $total = (int)$o['total_amount'];
            if ($o['dealer_id']) {
                // Ghi nợ phần chưa trả (giá trị đơn − các phiếu thu trước khi giao)
                [$paid, $debt] = $this->syncOrderPaid($o);
                $this->applyOrderDebt($o, $debt, 'Giao đơn ' . $o['code'] . ($paid ? ' · đã thu trước ' . D::money($paid) : ''));
                $this->update('dealer', ['total_purchase' => new Expression('total_purchase + ' . $total)], ['id' => $o['dealer_id']]);
            }
            foreach (['sale' => $o['sale_id'], 'delivery' => $o['delivery_id']] as $role => $empId) {
                if (!$empId || (new Query())->from('commission')->where(['order_id' => $o['id'], 'employee_id' => $empId, 'role' => $role])->exists($this->db)) {
                    continue;
                }
                $rate = D::COMMISSION_RATES[$role];
                $this->insert('commission', [
                    'order_id' => $o['id'], 'employee_id' => $empId, 'role' => $role, 'base_amount' => $total, 'rate' => $rate,
                    'amount' => (int)round($total * $rate / 100), 'period' => substr($date, 0, 7),
                ]);
            }
        }
        $receiver = $this->str($d, 'receiver');
        $this->setOrderStatus($o, 'delivered', [
            'receiver_name' => $receiver !== '' ? $receiver : ($o['customer_name'] ?: null), 'receiver_phone' => $this->str($d, 'receiverPhone', 30) ?: null,
            'received_by' => $this->userId, 'delivered_at' => $date . ' ' . date('H:i:s'),
        ], $this->str($d, 'note', 300) ?: null);
        $msg = '✓ ' . $o['code'] . ': khách đã nhận hàng';
        // Số tiền chỉ báo cho vai trò được xem giá (Kho vận bấm cũng không thấy)
        if ($o['type'] === 'new' && $o['dealer_id'] && D::canSeePrice($this->role)) {
            $msg .= $debt > 0 ? ' · ghi nợ ' . D::money($debt) : ' · đã thanh toán đủ';
        }
        return $this->orderResult($msg, $o['code']);
    }

    /* ---------------- Lắp ráp: nhận linh kiện → bắt đầu → xong → kho nhập máy ---------------- */

    private function receiveParts(array $d)
    {
        $o = $this->loadOrder($d['id'] ?? '', ['exported'], ['assembly']);
        $now = date('Y-m-d H:i:s');
        $this->update('dealer_order_part', ['is_picked' => 1, 'picked_by' => $this->userId, 'picked_at' => $now], ['order_id' => $o['id']]);
        $this->setOrderStatus($o, 'received', ['parts_received_at' => $now, 'assembler_id' => $this->userId]);
        return $this->orderResult('✓ Đã nhận linh kiện đơn ' . $o['code'] . ' — bấm "Bắt đầu" khi bắt tay vào lắp', $o['code']);
    }

    private function startAssembly(array $d)
    {
        $o = $this->loadOrder($d['id'] ?? '', ['received'], ['assembly']);
        $this->setOrderStatus($o, 'assembling', ['started_at' => date('Y-m-d H:i:s'), 'assembler_id' => $this->userId]);
        return $this->orderResult('▶ Bắt đầu lắp ráp ' . $o['code'] . ' lúc ' . date('H:i'), $o['code']);
    }

    private function finishAssembly(array $d)
    {
        $o = $this->loadOrder($d['id'] ?? '', ['assembling'], ['assembly']);
        $now = date('Y-m-d H:i:s');
        $minutes = (int)round((strtotime($now) - strtotime($o['started_at'])) / 60);
        $this->setOrderStatus($o, 'assembled', ['finished_at' => $now], 'Thời gian lắp: ' . self::duration($minutes));
        return $this->orderResult('✓ ' . $o['code'] . ' lắp xong sau ' . self::duration($minutes) . ' — chờ kho nhập kho', $o['code']);
    }

    public static function duration($minutes)
    {
        $minutes = max(0, (int)$minutes);
        if ($minutes < 60) {
            return $minutes . ' phút';
        }
        $h = intdiv($minutes, 60);
        return ($h >= 24 ? intdiv($h, 24) . ' ngày ' . ($h % 24) . ' giờ' : $h . ' giờ ' . ($minutes % 60) . ' phút');
    }

    /** Nhập máy lắp xong vào kho (giá vốn = chi phí linh kiện chia đều cho số máy) */
    private function stockAssembly(array $d)
    {
        $o = $this->loadOrder($d['id'] ?? '', ['assembled'], ['assembly']);
        $units = max(1, array_sum(array_column($o['items'], 'qty')));
        $perUnit = (int)round((int)$o['total_cost'] / $units);
        $lines = [];
        foreach ($o['items'] as $it) {
            $lines[] = ['product', $this->itemRow('product', $it['code']), (int)$it['qty'], $perUnit];
        }
        $now = date('Y-m-d H:i:s');
        $v = $this->writeVoucher('import', 'assembly_finish', 1, $lines, ['order_id' => $o['id'], 'note' => 'Nhập máy lắp xong ' . $o['code']]);
        $this->setOrderStatus($o, 'delivered', ['stocked_at' => $now, 'stocked_by' => $this->userId], $this->onBehalf('Phiếu ' . $v['code']));
        return $this->orderResult('✓ Phiếu ' . $v['code'] . ': nhập ' . $units . ' máy thành phẩm vào kho', $o['code']);
    }

    private function saveAssemblyNote(array $d)
    {
        $o = $this->loadOrder($d['id'] ?? '', ['exported', 'received', 'assembling', 'assembled'], ['assembly']);
        $this->update('dealer_order', ['assembly_note' => $this->str($d, 'note', 5000) ?: null], ['id' => $o['id']]);
        return ['message' => null, 'data' => []];
    }

    /* ---------------- Huỷ ---------------- */

    private function cancelOrder(array $d)
    {
        $o = $this->loadOrder($d['id'] ?? '', ['pending', 'confirmed']);
        $reason = $this->str($d, 'reason', 100);
        $detail = $this->str($d, 'detail', 200);
        $errors = [];
        if ($reason === '') {
            $errors['reason'] = 'Vui lòng chọn lý do huỷ';
        }
        if ($reason === 'Khác' && $detail === '') {
            $errors['detail'] = 'Vui lòng ghi rõ lý do';
        }
        $this->fail($errors);
        $paidBefore = $this->orderPaid($o['id']);
        if ($paidBefore > 0) {
            throw new Invalid([], 'Đơn đã có phiếu thu ' . D::money($paidBefore) . ' — huỷ các phiếu thu (hoàn tiền) trước khi huỷ đơn');
        }
        $text = $reason . ($detail ? ': ' . $detail : '');
        $this->setOrderStatus($o, 'cancelled', ['cancel_reason' => $text, 'cancelled_at' => date('Y-m-d H:i:s')], $text);
        return $this->orderResult('Đã huỷ đơn ' . $o['code'], $o['code']);
    }

    /* ======================= Nhà xe ======================= */

    private function saveCarrier(array $d)
    {
        $id = (int)($d['id'] ?? 0);
        $errors = [];
        $this->require($errors, $d, ['name' => 'tên nhà xe']);
        $phone = $this->str($d, 'phone', 30);
        if ($phone !== '' && !self::isPhone($phone)) {
            $errors['phone'] = 'Số điện thoại không hợp lệ';
        }
        $name = $this->str($d, 'name');
        if ($name !== '' && (new Query())->from('carrier')->where(['name' => $name, 'is_delete' => 0])->andWhere(['<>', 'id', $id])->exists($this->db)) {
            $errors['name'] = 'Đã có nhà xe tên này';
        }
        if ($id && !(new Query())->from('carrier')->where(['id' => $id, 'is_delete' => 0])->exists($this->db)) {
            throw new Invalid([], 'Nhà xe không tồn tại');
        }
        $this->fail($errors);
        $row = ['name' => $name, 'phone' => $phone ?: null, 'address' => $this->str($d, 'address', 300) ?: null, 'note' => $this->str($d, 'note', 500) ?: null];
        if ($id) {
            $this->update('carrier', $row + ['updated_at' => date('Y-m-d H:i:s')], ['id' => $id]);
        } else {
            $this->insert('carrier', $row + ['created_by' => $this->userId]);
        }
        return ['message' => '✓ Đã lưu nhà xe "' . $name . '"', 'data' => ['carriers' => R::carriers()]];
    }

    private function deleteCarrier(array $d)
    {
        $id = (int)($d['id'] ?? 0);
        $name = (new Query())->select('name')->from('carrier')->where(['id' => $id, 'is_delete' => 0])->scalar($this->db);
        if (!$name) {
            throw new Invalid([], 'Nhà xe không tồn tại');
        }
        // Xoá mềm: các đơn đã gửi vẫn giữ tên nhà xe
        $this->update('carrier', ['is_delete' => 1, 'updated_at' => date('Y-m-d H:i:s')], ['id' => $id]);
        return ['message' => 'Đã xoá nhà xe "' . $name . '"', 'data' => ['carriers' => R::carriers()]];
    }

    /* ======================= Đơn hàng sàn 1kho ======================= */

    /** Cập nhật trạng thái đơn sàn như trang quản trị sàn cũ, kèm các mốc thời gian mà app khách hàng dựa vào. */
    private function setMarketOrderStatus(array $d)
    {
        $id = (int)preg_replace('/\D/', '', (string)($d['id'] ?? ''));
        $o = $this->lockMarketOrder($id);
        if (!$o) {
            throw new Invalid(['id' => 'Đơn hàng không tồn tại']);
        }
        $status = isset($d['status']) && $d['status'] !== '' ? (int)$d['status'] : null;
        $note = $this->str($d, 'note', 255);
        $errors = [];
        if ($status === null || !isset(D::MARKET_ORDER_STATUS[$status])) {
            $errors['status'] = 'Vui lòng chọn trạng thái';
        }
        if ($status === D::MARKET_ORDER_CANCELLED && $note === '') {
            $errors['note'] = 'Vui lòng nhập lý do hủy';
        }
        if ($status === D::MARKET_ORDER_REFUND && (int)$o['status'] !== $status && !D::canMarketRefund($this->role)) {
            $errors['status'] = 'Chỉ CEO được chuyển đơn sang Hoàn tiền';
        }
        $this->fail($errors);

        $now = date('Y-m-d H:i:s');
        $set = ['status' => $status, 'reason_cancel' => $note !== '' ? $note : null];
        if ($status === D::MARKET_ORDER_PURCHASED && empty($o['time_payment'])) {
            $set['time_payment'] = $now;
        }
        if ($status === D::MARKET_ORDER_CANCELLED && (int)$o['status'] !== D::MARKET_ORDER_CANCELLED) {
            $set['type_cancel'] = 3;
            $set['time_cancel'] = $now;
        }
        $this->db->createCommand()->update('order', $set, ['id' => $id])->execute();
        // Hoàn tiền: máy có thể hỏng hoặc chưa về, chỉ nhập lại kho khi người xử lý xác nhận đã nhận hàng
        $stock = '';
        if (in_array($status, D::MARKET_ORDER_HOLD, true)) {
            $stock = $this->holdMarketStock($id);
        } elseif ($status !== D::MARKET_ORDER_REFUND || !empty($d['restock'])) {
            $stock = $this->releaseMarketStock($id);
        }
        $label = D::MARKET_ORDER_STATUS[$status]['label'];
        return ['message' => '✓ Đơn #' . $id . ' → ' . $label . $stock, 'data' => ['marketOrder' => R::marketOrder($id), 'counts' => R::marketOrderCounts()]];
    }

    /** Duyệt / từ chối yêu cầu trả hàng - hoàn tiền của khách (order_refund). Duyệt thì đơn chuyển sang "Hoàn tiền". */
    private function lockMarketOrder($id)
    {
        return $this->db->createCommand('SELECT * FROM `order` WHERE id = :id FOR UPDATE', [':id' => (int)$id])->queryOne();
    }

    /** Dòng phiếu kho cho đơn web. Lấy theo id vì sản phẩm có thể đã ẩn sau khi khách đặt. $qtys: [product_id => số lượng] */
    private function marketLines(array $qtys, array $prices)
    {
        ksort($qtys);
        $lines = [];
        foreach ($qtys as $productId => $qty) {
            $p = $this->db->createCommand('SELECT id, name, quantity_in_stock, cost_price FROM product WHERE id = :id FOR UPDATE', [':id' => (int)$productId])->queryOne();
            if (!$p) {
                throw new Invalid([], 'Sản phẩm #' . $productId . ' của đơn không còn trong hệ thống');
            }
            $lines[] = ['product', ['table' => 'product', 'id' => (int)$p['id'], 'name' => $p['name'], 'stock' => (int)$p['quantity_in_stock'], 'stockCol' => 'quantity_in_stock', 'cost' => (int)$p['cost_price']], $qty, (int)($prices[$productId] ?? 0)];
        }
        return $lines;
    }

    private function marketPrices($orderId)
    {
        return array_column((new Query())->select(['product_id', 'price'])->from('order_product')->where(['order_id' => $orderId])->all($this->db), 'price', 'product_id');
    }

    /** Trừ kho một lần khi đơn web được xác nhận; đơn đã trừ rồi thì bỏ qua. */
    private function holdMarketStock($orderId)
    {
        if (R::marketOrderHeld($orderId)) {
            return '';
        }
        $rows = (new Query())->select(['product_id', 'n' => 'SUM(quantity)'])->from('order_product')->where(['order_id' => $orderId])->groupBy('product_id')->all($this->db);
        $qtys = array_filter(array_map('intval', array_column($rows, 'n', 'product_id')), function ($n) { return $n > 0; });
        if (!$qtys) {
            return '';
        }
        $v = $this->writeVoucher('export', 'sale', -1, $this->marketLines($qtys, $this->marketPrices($orderId)), ['market_order_id' => $orderId, 'note' => 'Đơn web #' . $orderId]);
        return ' · đã trừ kho (' . $v['code'] . ')';
    }

    /** Nhập lại đúng số lượng đơn web đang giữ. */
    private function releaseMarketStock($orderId)
    {
        $held = R::marketOrderHeld($orderId);
        if (!$held) {
            return '';
        }
        $v = $this->writeVoucher('import', 'other', 1, $this->marketLines($held, $this->marketPrices($orderId)), ['market_order_id' => $orderId, 'note' => 'Nhập lại từ đơn web #' . $orderId]);
        return ' · đã nhập lại kho (' . $v['code'] . ')';
    }

    private function processMarketRefund(array $d)
    {
        $refund = (new Query())->from('order_refund')->where(['id' => (int)($d['refundId'] ?? 0)])->one($this->db);
        if (!$refund) {
            throw new Invalid([], 'Yêu cầu hoàn tiền không tồn tại');
        }
        if ((int)$refund['status'] !== 0) {
            throw new Invalid([], 'Yêu cầu này đã được xử lý');
        }
        $approve = ($d['decision'] ?? '') === 'approve';
        $note = $this->str($d, 'note', 400);
        if (!$approve && $note === '') {
            throw new Invalid(['note' => 'Vui lòng nhập lý do từ chối']);
        }
        $now = date('Y-m-d H:i:s');
        $this->db->createCommand()->update('order_refund', [
            'status' => $approve ? 1 : 2, 'reason_cancel' => $approve ? null : $note, 'time_process' => $now,
        ], ['id' => $refund['id']])->execute();
        if ($approve) {
            $this->db->createCommand()->update('order', ['status' => 4], ['id' => (int)$refund['order_id']])->execute();
        }
        return [
            'message' => ($approve ? '✓ Đã đồng ý hoàn tiền' : 'Đã từ chối yêu cầu') . ' · đơn #' . (int)$refund['order_id'],
            'data' => ['marketOrder' => R::marketOrder((int)$refund['order_id']), 'counts' => R::marketOrderCounts()],
        ];
    }

    /* ======================= Bảo hành ======================= */

    private function warrantyId($code)
    {
        return (int)preg_replace('/\D/', '', (string)$code);
    }

    private function warrantyData()
    {
        return ['warranties' => R::warranties(), 'claims' => R::claims()];
    }

    /** Kích hoạt bảo hành: nội bộ (hotline) hoặc khách tự kích hoạt qua QR. */
    public function activate(array $w, $name, $phone, $date, $address = null)
    {
        $errors = [];
        if (mb_strlen(trim((string)$name)) < 2) {
            $errors['custName'] = 'Vui lòng nhập họ tên';
        }
        if (!self::isPhone($phone)) {
            $errors['phone'] = 'Số điện thoại không hợp lệ (10–11 số, bắt đầu bằng 0)';
        }
        $date = $this->isoDate($date, 'date', $errors);
        if ($w['status'] !== 'unactivated') {
            $errors['custName'] = 'Máy đã được kích hoạt trước đó';
        }
        $this->fail($errors);
        $this->update('warranty', [
            'customer_name' => trim($name), 'customer_phone' => trim($phone), 'customer_address' => $address ? mb_substr(trim($address), 0, 300) : null,
            'activated_at' => $date . ' ' . date('H:i:s'), 'expires_at' => date('Y-m-d', strtotime($date . ' +' . D::WARRANTY_MONTHS . ' months')), 'status' => 'active',
        ], ['id' => $w['id']]);
        R::flush();
    }

    private function activateWarranty(array $d)
    {
        $w = (new Query())->from('warranty')->where(['id' => $this->warrantyId($d['id'] ?? '')])->one($this->db);
        if (!$w) {
            throw new Invalid([], 'Không tìm thấy máy');
        }
        $this->activate($w, $d['custName'] ?? '', $d['phone'] ?? '', $d['date'] ?? '');
        return ['message' => '✓ Đã kích hoạt bảo hành ' . $w['serial'], 'data' => $this->warrantyData()];
    }

    private function saveClaim(array $d)
    {
        $statuses = ['pending', 'processing', 'resolved', 'rejected'];
        $status = in_array($d['status'] ?? '', $statuses, true) ? $d['status'] : null;
        $assigneeId = !empty($d['assignee']) ? $this->employeeByName($d['assignee']) : null;
        $note = $this->str($d, 'note', 500);
        $errors = [];
        if (!$status) {
            $errors['status'] = 'Trạng thái không hợp lệ';
        }
        if (!empty($d['assignee']) && !$assigneeId) {
            $errors['assignee'] = 'Kỹ thuật viên không hợp lệ';
        }
        if ($status === 'processing' && !$assigneeId) {
            $errors['assignee'] = 'Cần phân công kỹ thuật viên khi đang xử lý';
        }
        if (in_array($status, ['resolved', 'rejected'], true) && $note === '') {
            $errors['note'] = 'Vui lòng ghi kết quả xử lý / lý do từ chối';
        }

        $code = $this->str($d, 'id', 20);
        if ($code !== '') {
            $claim = (new Query())->from('warranty_claim')->where(['code' => $code])->one($this->db);
            if (!$claim) {
                throw new Invalid([], 'Phiếu khiếu nại không tồn tại');
            }
            $this->fail($errors);
            $done = in_array($status, ['resolved', 'rejected'], true);
            $this->update('warranty_claim', [
                'status' => $status, 'assignee_id' => $assigneeId, 'note' => $note ?: null,
                'resolved_at' => $done ? ($claim['resolved_at'] ?: date('Y-m-d H:i:s')) : null,
            ], ['id' => $claim['id']]);
            return ['message' => '✓ Đã cập nhật ' . $code, 'data' => $this->warrantyData()];
        }

        $w = (new Query())->from('warranty')->where(['id' => $this->warrantyId($d['wId'] ?? '')])->one($this->db);
        if (!$w || $w['status'] !== 'active') {
            $errors['wId'] = 'Chỉ tạo khiếu nại cho máy đang bảo hành';
        } elseif ($w['expires_at'] && $w['expires_at'] < date('Y-m-d')) {
            $errors['wId'] = 'Máy đã hết hạn bảo hành (' . R::vnDate($w['expires_at']) . ')';
        }
        $issue = $this->str($d, 'issue', 500);
        if (mb_strlen($issue) < 10) {
            $errors['issue'] = 'Mô tả sự cố tối thiểu 10 ký tự';
        }
        if (!in_array($status, ['pending', 'processing'], true)) {
            $errors['status'] = 'Phiếu mới chỉ ở trạng thái Chờ / Đang xử lý';
        }
        $this->fail($errors);
        $code = $this->nextCode('warranty_claim', 'KC');
        $this->insert('warranty_claim', ['code' => $code, 'warranty_id' => $w['id'], 'issue' => $issue, 'status' => $status, 'assignee_id' => $assigneeId, 'note' => $note ?: null]);
        $this->update('warranty', ['claim_count' => new Expression('claim_count + 1')], ['id' => $w['id']]);
        return ['message' => '✓ Đã tạo phiếu ' . $code, 'data' => $this->warrantyData()];
    }

    /* ======================= Kế toán ======================= */

    private function payCommission(array $d)
    {
        $empId = (int)($d['employeeId'] ?? 0);
        $role = in_array($d['role'] ?? '', ['sale', 'delivery'], true) ? $d['role'] : null;
        $row = null;
        foreach (R::commissions() as $c) {
            if ($c['employeeId'] === $empId && $c['role'] === $role) {
                $row = $c;
            }
        }
        if (!$row) {
            throw new Invalid(['amount' => 'Không có hoa hồng để chi']);
        }
        $left = $row['amount'] - $row['paid'];
        $errors = [];
        $amount = $this->positive($errors, $d, 'amount', 'Số tiền');
        if ($amount && $amount > $left) {
            $errors['amount'] = 'Không được chi vượt số còn phải trả (' . D::money($left) . ')';
        }
        $method = in_array($d['method'] ?? '', ['Chuyển khoản', 'Tiền mặt', 'Cộng vào lương'], true) ? $d['method'] : null;
        if (!$method) {
            $errors['method'] = 'Hình thức không hợp lệ';
        }
        $date = $this->isoDate($d['date'] ?? '', 'date', $errors);
        $this->fail($errors);
        $this->insert('commission_payout', [
            'employee_id' => $empId, 'role' => $role, 'amount' => $amount, 'method' => $method, 'note' => $this->str($d, 'note', 300) ?: null,
            'paid_at' => $date, 'created_by' => $this->userId,
        ]);
        return ['message' => '✓ Đã chi ' . D::money($amount) . ' hoa hồng cho ' . $row['name'], 'data' => ['commissions' => R::commissions()]];
    }

    /* ======================= Tài khoản ======================= */

    private function assignRole($userId, $role)
    {
        $auth = Yii::$app->authManager;
        foreach (array_keys(D::ROLES) as $r) {
            if ($auth->getAssignment($r, $userId)) {
                $auth->revoke($auth->getRole($r), $userId);
            }
        }
        $auth->assign($auth->getRole($role), $userId);
    }

    private function createUser(array $d)
    {
        $errors = [];
        $this->require($errors, $d, ['role' => 'vai trò', 'name' => 'họ và tên', 'username' => 'tên đăng nhập', 'email' => 'email', 'password' => 'mật khẩu', 'password2' => 'xác nhận mật khẩu']);
        $role = $d['role'] ?? '';
        if ($role !== '' && !isset(D::ROLES[$role])) {
            $errors['role'] = 'Vai trò không hợp lệ';
        }
        $username = $this->str($d, 'username', 30);
        if ($username !== '' && !preg_match('/^[a-z0-9._]{3,30}$/', $username)) {
            $errors['username'] = 'Chỉ gồm chữ thường, số, . _ (3–30 ký tự)';
        } elseif ($username !== '' && (new Query())->from('employee')->where(['username' => $username])->exists($this->db)) {
            $errors['username'] = 'Tên đăng nhập đã tồn tại';
        }
        $email = $this->str($d, 'email', 100);
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Email không hợp lệ';
        } elseif ($email !== '' && (new Query())->from('employee')->where(['email' => $email])->exists($this->db)) {
            $errors['email'] = 'Email đã được dùng';
        }
        if (!empty($d['phone']) && !self::isPhone($d['phone'])) {
            $errors['phone'] = 'Số điện thoại không hợp lệ';
        }
        $password = (string)($d['password'] ?? '');
        if ($password !== '' && !(strlen($password) >= 8 && preg_match('/[a-zA-Z]/', $password) && preg_match('/\d/', $password))) {
            $errors['password'] = 'Tối thiểu 8 ký tự, gồm cả chữ và số';
        }
        if (($d['password2'] ?? '') !== '' && $d['password2'] !== $password) {
            $errors['password2'] = 'Mật khẩu nhập lại không khớp';
        }
        $this->fail($errors);

        $user = new \common\models\User();
        $user->setPassword($password);
        $id = $this->insert('employee', [
            'fullname' => $this->str($d, 'name', 100), 'username' => $username, 'email' => $email, 'phone' => $this->str($d, 'phone', 20) ?: null,
            'password' => $user->password, 'password_changed_at' => date('Y-m-d H:i:s'), 'auth_key' => Yii::$app->security->generateRandomString(32), 'is_active' => ($d['active'] ?? '1') === '1' ? 1 : 0,
            'is_admin' => 0, 'can_use_app' => in_array($role, ['sale', 'delivery'], true) ? 1 : 0, 'create_date' => time(),
        ]);
        $this->assignRole($id, $role);
        return ['message' => '✓ Đã tạo tài khoản ' . $username . ' (' . D::ROLES[$role]['label'] . ')', 'data' => ['staff' => R::staff()]];
    }

    private function setPermission(array $d)
    {
        $id = (int)($d['userId'] ?? 0);
        $e = (new Query())->from('employee')->where(['id' => $id])->one($this->db);
        if (!$e) {
            throw new Invalid([], 'Tài khoản không tồn tại');
        }
        $role = $d['role'] ?? '';
        if (!isset(D::ROLES[$role])) {
            throw new Invalid(['role' => 'Vai trò không hợp lệ']);
        }
        $active = ($d['active'] ?? '1') === '1';
        if ($id === $this->userId && (!$active || $role !== 'admin')) {
            throw new Invalid(['active' => 'Không thể tự khoá hoặc tự hạ quyền tài khoản đang đăng nhập']);
        }
        // Hạ quyền super admin: chỉ super admin khác làm được (người thao tác luôn còn lại nên hệ thống không mất quản trị)
        $demote = (int)$e['is_admin'] === 1 && $role !== 'admin';
        if ($demote && !(new Query())->from('employee')->where(['id' => $this->userId, 'is_admin' => 1, 'is_active' => 1])->exists($this->db)) {
            throw new Invalid(['role' => 'Chỉ super admin mới hạ quyền được super admin khác']);
        }
        $this->update('employee', ['is_active' => $active ? 1 : 0, 'can_use_app' => in_array($role, ['sale', 'delivery'], true) ? 1 : 0, 'is_admin' => $demote ? 0 : (int)$e['is_admin']], ['id' => $id]);
        if ((int)$e['is_admin'] !== 1 || $demote) {
            $this->assignRole($id, $role);
        }
        return ['message' => '✓ ' . (trim((string)$e['fullname']) ?: $e['username']) . ': ' . D::ROLES[$role]['label'] . ' · ' . ($active ? 'Đang hoạt động' : 'Đã khóa'), 'data' => ['staff' => R::staff()]];
    }

    private function find(array $rows, $id)
    {
        foreach ($rows as $r) {
            if ($r['id'] === $id) {
                return $r;
            }
        }
        return null;
    }
}
