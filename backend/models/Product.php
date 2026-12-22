<?php

namespace backend\models;

use Yii;
use yii\helpers\ArrayHelper;
use yii\db\Expression;

class Product extends \yii\db\ActiveRecord
{
    const STATUS_INACTIVE = 0;
    const STATUS_ACTIVE = 1;
    /**
     * @inheritdoc
     */
    public static function tableName()
    {
        return 'product';
    }

    /**
     * @inheritdoc
     */
    public function rules()
    {
        return [
            [['name','description','image','category_id','price','quantity_in_stock'],'required','message'=>'Nhập {attribute}'],
            [['video','description','create_at','price','price_discount','quantity_in_stock','origin','state','weight','width','height','length','fee_ship','is_highlight','view_count','quantity_sold','agent_id'], 'safe'],
        ];
    }
    
    /**
     * @inheritdoc
     */
    /** Mọi sản phẩm tạo mới (trang sàn 1kho hoặc AgriMac) đều có mã SP + id 5 chữ số. */
    public function afterSave($insert, $changedAttributes)
    {
        parent::afterSave($insert, $changedAttributes);
        if ($insert && empty($this->code)) {
            $this->updateAttributes(['code' => 'SP' . str_pad((string)$this->id, 5, '0', STR_PAD_LEFT)]);
        }
        if ($insert && empty($this->slug)) {
            $this->updateAttributes(['slug' => self::uniqueSlug($this->name, $this->id)]);
        }
    }

    const SLUG_MAX = 75;

    /** Tên → alias: không dấu, chữ thường, nối gạch ngang, tối đa 75 ký tự (cắt ở ranh giới từ). */
    public static function makeSlug($text)
    {
        $text = mb_strtolower(trim((string)$text), 'UTF-8');
        $map = [
            'a' => 'áàảãạăắằẳẵặâấầẩẫậ', 'd' => 'đ', 'e' => 'éèẻẽẹêếềểễệ', 'i' => 'íìỉĩị',
            'o' => 'óòỏõọôốồổỗộơớờởỡợ', 'u' => 'úùủũụưứừửữự', 'y' => 'ýỳỷỹỵ',
        ];
        foreach ($map as $ascii => $chars) {
            $text = preg_replace('/[' . $chars . ']/u', $ascii, $text);
        }
        $text = preg_replace('/\p{Mn}/u', '', $text); // dấu tổ hợp (Unicode dựng sẵn từ macOS)
        $slug = trim(preg_replace('/[^a-z0-9]+/', '-', $text), '-');
        if (strlen($slug) > self::SLUG_MAX) {
            $slug = substr($slug, 0, self::SLUG_MAX + 1);
            $slug = rtrim(strrpos($slug, '-') ? substr($slug, 0, strrpos($slug, '-')) : substr($slug, 0, self::SLUG_MAX), '-');
        }
        return $slug;
    }

    /** Alias chưa dùng cho sản phẩm nào khác (thêm -2, -3... khi trùng). */
    public static function uniqueSlug($name, $exceptId = null)
    {
        $base = self::makeSlug($name) ?: 'san-pham';
        $slug = $base;
        for ($i = 2; self::find()->where(['slug' => $slug])->andFilterWhere(['<>', 'id', $exceptId])->exists(); $i++) {
            $suffix = '-' . $i;
            $slug = rtrim(substr($base, 0, self::SLUG_MAX - strlen($suffix)), '-') . $suffix;
        }
        return $slug;
    }

    /** Đăng các sản phẩm đã đến giờ hẹn */
    public static function publishDue()
    {
        $now = date('Y-m-d H:i:s');
        return Yii::$app->db->createCommand()->update('product', [
            'status' => self::STATUS_ACTIVE, 'publish_state' => 'published', 'content_updated_at' => $now,
            'published_at' => new Expression('COALESCE(published_at, publish_at)'),
        ], ['and', ['publish_state' => 'scheduled', 'is_delete' => 0], ['<=', 'publish_at', $now]])->execute();
    }

    /** Model máy có phụ tùng đang bán: [alias => tên] */
    public static function compatModels()
    {
        return (new \yii\db\Query())->select(['name' => 'MIN(c.model)', 'c.model_slug'])->from(['c' => 'product_compat'])->innerJoin(['p' => 'product'], 'p.id = c.product_id')
            ->where(['p.status' => self::STATUS_ACTIVE, 'p.is_delete' => 0])->groupBy('c.model_slug')->orderBy('name')->limit(500)->indexBy('model_slug')->column();
    }

    /** Sản phẩm đang hiển thị theo điều kiện (mã liên quan, thương hiệu, model tương thích) */
    public static function listBy(array $where, $limit, $offset = 0)
    {
        return self::getItemApp(self::find()->where(['status' => self::STATUS_ACTIVE, 'is_delete' => 0])->andWhere($where)
            ->orderBy(new Expression('quantity_in_stock > 0 DESC, id DESC'))->limit($limit)->offset($offset)->asArray()->all());
    }

    /**
     * Số liệu công khai có thật: đã bán = số lượng trong đơn hoàn thành, đánh giá = của khách đã mua (đơn hoàn thành),
     * on_sale = đang trong chương trình giảm giá. Không dùng các cột star / total_rate / quantity_sold (có dữ liệu mẫu).
     * @return array [id => ['star', 'total_rate', 'quantity_sold', 'on_sale']]
     */
    public static function publicStats(array $ids)
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$ids) {
            return [];
        }
        $out = array_fill_keys($ids, ['star' => 0, 'total_rate' => 0, 'quantity_sold' => 0, 'on_sale' => false]);
        $sold = (new \yii\db\Query())->select(['op.product_id', 'n' => 'SUM(op.quantity)'])->from(['op' => 'order_product'])
            ->innerJoin(['o' => 'order'], 'o.id = op.order_id')
            ->where(['op.product_id' => $ids, 'o.status' => Order::STATUS_PURCHASED])->groupBy('op.product_id')->all();
        foreach ($sold as $r) {
            $out[(int)$r['product_id']]['quantity_sold'] = (int)$r['n'];
        }
        $rated = (new \yii\db\Query())->select(['r.product_id', 'n' => 'COUNT(*)', 'avg' => 'AVG(r.rating_point)'])->from(['r' => 'product_review'])
            ->leftJoin(['o' => 'order'], 'o.id = r.order_id')
            ->where(['r.product_id' => $ids])->andWhere(ProductReview::visible('r', 'o'))->groupBy('r.product_id')->all();
        foreach ($rated as $r) {
            $out[(int)$r['product_id']]['total_rate'] = (int)$r['n'];
            $out[(int)$r['product_id']]['star'] = round((float)$r['avg'], 1);
        }
        $sale = ProductSale::find()->select('product_id')->where(['product_id' => $ids])
            ->andWhere(['<=', 'date_start', date('Y-m-d')])->andWhere(['>=', 'date_end', date('Y-m-d')])->column();
        foreach ($sale as $id) {
            $out[(int)$id]['on_sale'] = true;
        }
        return $out;
    }

    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'image' => 'Ảnh',
            'video' => 'Video',
            'name' => 'Tên',
            'description' => 'Mô tả',
            'category_id' => 'Chuyên mục',
            'create_at' => 'Ngày tạo',
            'price' => 'Giá',
            'price_discount' => 'Giá khuyến mại',
            'quantity_in_stock' => 'Số lượng hàng tồn kho',
            'origin' => 'Xuất xứ',
            'state' => 'Tình trạng sản phẩm',
            'weight' => 'Cân nặng',
            'width' => 'Chiểu rộng',
            'height' => 'Chiểu cao',
            'length' => 'Chiểu dài',
            'fee_ship' => 'Phí vận chuyển',
            'is_highlight' => 'Sản phẩm nổi bật',
            'status' => 'Trạng thái',
            'view_count' => 'Lượt xem sản phẩm',
            'quantity_sold' => 'Số lượt bán',
            'agent_id' => 'Mã đại lý',
        ];
    }

    /** "Tên | Giá trị" mỗi dòng → [[tên, giá trị], ...]; null nếu có dòng sai dạng */
    public static function pairs($text)
    {
        $out = [];
        foreach (preg_split('/\R/u', trim((string)$text)) as $line) {
            if (trim($line) === '') {
                continue;
            }
            $p = array_map('trim', explode('|', $line, 2));
            if (count($p) !== 2 || $p[0] === '' || $p[1] === '') {
                return null;
            }
            $out[] = $p;
        }
        return $out;
    }

    public static function getItemApp($listItem){
        $data   = [];
        $domain = Yii::$app->params['urlDomain'];
        $stats  = self::publicStats(array_column($listItem, 'id'));
        foreach($listItem as $item){
            $stat = $stats[(int)$item['id']];
            $price = $item['price_discount'] ? $item['price_discount'] : $item['price'];
            $price_old = $item['price'];
            $percent_discount = $stat['on_sale'] && $item['price_discount'] && $item['price_discount'] < $price_old ? round((($item['price'] - $item['price_discount'])/$item['price'])*100) : 0;
            $imageShow = "";
            if( $item['image'] != "" ){
                $image =  explode(';', $item['image']);
                $imageShow = $domain . $image[0];
            }

            // Sản phẩm "Liên hệ": không đưa giá thật ra ngoài
            if (!empty($item['price_contact'])) {
                $price = $price_old = $percent_discount = 0;
            }
            $row = [
                'id' => $item['id'],
                'price_contact' => (int)!empty($item['price_contact']),
                'name' => $item['name'],
                'price'=> $price,
                'price_old' => $price_old,
                'percent_discount' => $percent_discount,
                'image'=> $imageShow,
                'star' => $stat['star'],
                'total_rate' => $stat['total_rate'],
                'quantity_in_stock' => $item['quantity_in_stock']
            ];
            if( isset($item['date_end_sale']) ){
                $from    = new \DateTime(date('Y-m-d'));
                $end     = new \DateTime($item['date_end_sale']);
                $row['date_sale_remain'] = $end->diff($from)->format("%a");
            }


            $data[] = $row;
        }
        
        return $data;
    }

    public static function getProductByCategory($category_id = [], $type_get = 'popular', $limit = null, $offset = null){
        return self::queryProductApp($category_id, 0, $type_get, $limit, $offset);
    }

    /**
     * Sản phẩm đang bán khớp từ khoá: mọi từ phải có trong tên (hoặc trùng mã).
     * So sánh bỏ dấu: utf8mb4_unicode_ci bỏ qua dấu thanh và ê/ô/ơ/ư/ă/â, riêng đ phải đổi tay thành d
     * (vietnamese_ci của cột coi các chữ này là chữ cái khác nên "phat dien" không khớp "phát điện").
     */
    private static function searchQuery($keyword, array $filter = [])
    {
        $keyword = trim(preg_replace('/\s+/u', ' ', (string)$keyword));
        $query = self::find()->where(['status' => self::STATUS_ACTIVE, 'is_delete' => 0])->andWhere(['>', 'quantity_in_stock', 0]);
        if (!empty($filter['agent_id'])) {
            $query->andWhere(['agent_id' => (int)$filter['agent_id']]);
        }
        if (!empty($filter['category_ids'])) {
            $query->andWhere(['category_id' => array_map('intval', (array)$filter['category_ids'])]);
        }
        if ($keyword === '') {
            return $query;
        }
        $folded = new Expression("REPLACE(REPLACE(`name`, 'đ', 'd'), 'Đ', 'D') COLLATE utf8mb4_unicode_ci");
        $nameMatch = ['and'];
        foreach (array_slice(explode(' ', str_replace(['đ', 'Đ'], ['d', 'D'], $keyword)), 0, 8) as $word) {
            $nameMatch[] = ['like', $folded, $word];
        }
        // Model, thương hiệu, mô tả: khớp cả cụm từ khoá
        $phrase = str_replace(['đ', 'Đ'], ['d', 'D'], $keyword);
        $match = ['or', $nameMatch, ['code' => $keyword]];
        foreach (['model', 'brand', 'description'] as $col) {
            $match[] = ['like', new Expression("REPLACE(REPLACE(`$col`, 'đ', 'd'), 'Đ', 'D') COLLATE utf8mb4_unicode_ci"), $phrase];
        }
        return $query->andWhere($match);
    }

    /** @param array $filter agent_id (shop), category_ids */
    public static function searchProducts($keyword, $type_get = 'popular', $limit = null, $offset = null, array $filter = [])
    {
        $sorts = [
            'popular'      => ['view_count' => SORT_DESC, 'id' => SORT_DESC],
            'best-selling' => ['quantity_sold' => SORT_DESC, 'id' => SORT_DESC],
            'new'          => ['create_at' => SORT_DESC, 'id' => SORT_DESC],
            'price_asc'    => ['price_discount' => SORT_ASC, 'id' => SORT_DESC],
            'price_desc'   => ['price_discount' => SORT_DESC, 'id' => SORT_DESC],
        ];
        $query = self::searchQuery($keyword, $filter)->orderBy($sorts[$type_get] ?? $sorts['popular']);
        if (!is_null($limit)) {
            $query->limit($limit);
        }
        if (!is_null($offset)) {
            $query->offset($offset);
        }
        $result = $query->asArray()->all();
        return $result ? self::getItemApp($result) : [];
    }

    public static function countSearchProducts($keyword, array $filter = [])
    {
        return (int)self::searchQuery($keyword, $filter)->count();
    }

    /** Điểm đánh giá trung bình của shop (bình quân theo số lượt đánh giá của các sản phẩm). */
    public static function agentRating($agentId)
    {
        // Chỉ tính đánh giá thật của khách có đơn hoàn thành
        $row = (new \yii\db\Query())->select(['total' => 'COUNT(*)', 'star' => 'AVG(r.rating_point)'])->from(['r' => 'product_review'])
            ->leftJoin(['o' => 'order'], 'o.id = r.order_id')->innerJoin(['p' => 'product'], 'p.id = r.product_id')
            ->where(['p.agent_id' => (int)$agentId, 'p.status' => self::STATUS_ACTIVE, 'p.is_delete' => 0])->andWhere(ProductReview::visible('r', 'o'))->one();
        $total = (int)($row['total'] ?? 0);
        return ['total' => $total, 'star' => $total > 0 ? round((float)$row['star'], 1) : 0];
    }

    /** Số sản phẩm đang bán thuộc các chuyên mục (cùng điều kiện với getProductByCategory). */
    public static function countByCategory($category_id = [])
    {
        return (int)self::find()->where(['status' => self::STATUS_ACTIVE])->andWhere(['>', 'quantity_in_stock', 0])
            ->andFilterWhere(['in', 'category_id', $category_id])->count();
    }

    public static function getProductByAgent($category_id = [], $agent_id = 0, $type_get = 'popular', $limit = null, $offset = null){
        return self::queryProductApp($category_id, $agent_id, $type_get, $limit, $offset);
    }

    private static function queryProductApp($category_id = [], $agent_id = 0, $type_get = 'popular', $limit = null, $offset = null){
        $condition  = ['status' => self::STATUS_ACTIVE];
        
        $query      = self::find()
        ->where($condition)
        ->andWhere(['>', 'quantity_in_stock', 0]);
        
        if( !empty($category_id) ){
            $query->andWhere(['in', 'category_id', $category_id]);
        }

        if( $agent_id > 0 ){
            $query->andWhere(['agent_id' => $agent_id]);
        }
        
        $sortBy     = [];
        switch($type_get){
            case 'popular'://Phổ biến
                $sortBy = ['view_count' => SORT_DESC];
                break;
            case 'best-selling'://Bán chạy
                $sortBy = ['quantity_sold' => SORT_DESC];
                break;
            case 'new'://Hàng mới
                $sortBy = ['create_at' => SORT_DESC];
                break;
            case 'price_asc'://Giá thấp -> cao
                $sortBy = ['price_discount' => SORT_ASC];
                break;
            case 'price_desc'://Giá cao -> thấp
                $sortBy = ['price_discount' => SORT_DESC];
                break;
            case 'highlight'://Nổi bật
                $query->andWhere(['is_highlight' => 1]);
                $sortBy = ['quantity_sold' => SORT_DESC];
                break;
            default:
                break;
        }

        if( !is_null($limit) )
            $query->limit($limit);
        if( !is_null($offset) )
            $query->offset($offset);

        $query->orderBy($sortBy);

        $result = $query->asArray()->all();
        if( !empty($result) )
            return self::getItemApp($result);

        return [];
    }

    public static function getProductDetail($id, $user_id_current = 0){
        $model = self::findOne($id);
        
        if( !$model || !$model->status || $model->is_delete ){
            return null;
        }

        $domain             = Yii::$app->params['urlDomain'];

        $stat               = self::publicStats([$model->id])[$model->id];
        $price              = $model['price_discount'] ? $model['price_discount'] : $model['price'];
        $price_old          = $model['price'];
        $percent_discount   = $stat['on_sale'] && $model['price_discount'] && $model['price_discount'] < $price_old ? round((($model['price'] - $model['price_discount'])/$model['price'])*100) : 0;
        
        $images             = [];
        if( $model['image'] != "" ){
            $images         =  explode(';', $model['image']);
            $images         = preg_filter('/^/', $domain, $images);
        }
        $videos             = [];
        if( $model['video'] != "" ){
            $videos         = explode(';', $model['video']);
            $videos         = preg_filter('/^/', $domain, $videos);
        }

        $state_name         = $model['state'] == 1 ? 'Mới' : 'Đã sử dụng';

        $dataReview         = ProductReview::getReviewByProductId($model->id, 3);
        $agentInfo          = $model['agent_id'] ? Agent::getInfoAgent($model['agent_id']) : null;

        if( $agentInfo ){
            $agentInfo['is_follow']    = $user_id_current ? UserFollowAgent::checkUserFollowAgent($user_id_current, $model['agent_id']) : false;
        }


        $productSuggest     = self::getProductByCategory([$model->category_id], 'popular', 8);

        $productClassification = ProductClassificationCombination::getListCombination($model->id);
        if ($model->price_contact) {
            $price = $price_old = $percent_discount = 0;
            $productClassification = [];
        }

        $data = [
            'product_info' => [
                'id' => $model->id,
                'price_contact' => (int)$model->price_contact,
                'name' => $model->name,
                'description' => $model->description,
                'price'=> $price,
                'price_old' => $price_old,
                'percent_discount' => $percent_discount,
                'images' => $images,
                'videos' => $videos,
                'origin' => $model->origin,
                'state' => $state_name,
                'weight' => $model->weight,
                'width' => $model->width,
                'height' => $model->height,
                'length' => $model->length,
                'star' => $stat['star'],
                'total_rating' => $stat['total_rate'],
                'quantity_sold' => $stat['quantity_sold'],
                'classification_group' => $productClassification['group'] ?? '',
                'classification_data' => $productClassification['data'] ?? '',
                'is_favourites' => $user_id_current ? UserFavouriteProduct::checkStatusUserFavourites($user_id_current, $model->id) : false
            ],
            'review_info' => $dataReview,
            'agent_info'  => $agentInfo,
            'product_suggest' => $productSuggest
        ];


        return $data;
    }

    public static function getFeeShipProduct($product_combination){
        $resultCombination  = ProductClassificationCombination::resolveLines($product_combination);
        
        if( empty($resultCombination) )
            return 0;

        $config = Config::findOne(['key' => 'FEE_SHIP']);
        
        if( !$config || !$config->value )
            return 0;

        $fee_ship = 0;
        foreach($resultCombination as $rows){
            $product_id = $rows['product_id'];
            foreach($product_combination as $combination){
                if( $combination['id'] == $rows['id'] && $combination['quantity'] > 0 ){
                    $fee_ship += $rows['weight'] * $config->value;
                    break;
                }
            }
        }

        return $fee_ship;//number_format($fee_ship, 0, '.', '.');
    }

    public static function getPriceOfOrder($product_combination){
        $resultCombination  = ProductClassificationCombination::resolveLines($product_combination);
        
        if( empty($resultCombination) )
            return 0;
        
        $price = 0;
        foreach($resultCombination as $rows){
            foreach($product_combination as $combination){
                if( $combination['id'] == $rows['id'] && $combination['quantity'] > 0 ){
                    $price += $rows['price'] * $combination['quantity'];
                    break;
                }
            }
        }

        return $price;//number_format($price, 0, '.', '.');
    }

    public static function getProductByCombination($product_combination){
        $resultCombination  = ProductClassificationCombination::resolveLines($product_combination);
        
        $data = [];

        $config = Config::findOne(['key' => 'FEE_SHIP']);
        $value_config = 0;
        if( $config && $config->value ){
            $value_config = (int)$config->value;
        }

        foreach($resultCombination as $rows){
            foreach($product_combination as $combination){
                if( $combination['id'] == $rows['id'] && $combination['quantity'] > 0 ){
                    $rows['quantity']       = $combination['quantity'];
                    $rows['fee_ship']       = $value_config ? $rows['weight'] * $value_config : 0;
                    $rows['total_price']    = $rows['price'] * $combination['quantity'];
                    break;
                }
            }
            $data[] = $rows;
        }

        return $data;
    }

    public static function getAllProductByVoucher(){
        return ArrayHelper::map(self::find()->where(['status' => self::STATUS_ACTIVE])->asArray()->all(), 'id', 'name');
    }
}
