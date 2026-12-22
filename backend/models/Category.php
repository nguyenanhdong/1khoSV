<?php

namespace backend\models;

use Yii;
use yii\helpers\ArrayHelper;
use yii\db\Expression;

class Category extends \yii\db\ActiveRecord
{
    const STATUS_INACTIVE = 0;
    const STATUS_ACTIVE = 1;
    /**
     * @inheritdoc
     */
    public static function tableName()
    {
        return 'category';
    }

    /**
     * @inheritdoc
     */
    public function rules()
    {
        return [
            [['name'],'required','message'=>'Nhập {attribute}'],
            [['name'], 'trim'],
            [['name', 'image'], 'string', 'max' => 255],
            [['meta_title', 'meta_description', 'intro'], 'trim'],
            [['meta_title', 'meta_description', 'intro'], 'default', 'value' => null],
            [['meta_title'], 'string', 'max' => 120],
            [['meta_description'], 'string', 'max' => 320],
            [['intro'], 'string', 'max' => 3000],
            [['sort_order', 'home_position'], 'integer', 'min' => 0, 'message' => '{attribute} phải là số'],
            [['sort_order', 'home_position'], 'default', 'value' => null],
            [['show_in_header', 'show_in_home', 'noindex'], 'in', 'range' => [0, 1, '0', '1']],
            [['parent_id'], 'default', 'value' => 0],
            [['parent_id'], 'integer'],
            [['parent_id'], 'validateParent'],
        ];
    }

    public function beforeSave($insert)
    {
        $this->updated_at = date('Y-m-d H:i:s');
        if ((string)$this->slug === '') {
            $this->slug = self::uniqueSlug($this->name, $this->id);
        }
        return parent::beforeSave($insert);
    }

    /** Alias duy nhất, không đổi sau khi tạo */
    public static function uniqueSlug($name, $exceptId = null)
    {
        $base = Product::makeSlug($name) ?: 'chuyen-muc';
        $slug = $base;
        for ($i = 2; self::find()->where(['slug' => $slug])->andFilterWhere(['<>', 'id', $exceptId])->exists(); $i++) {
            $slug = $base . '-' . $i;
        }
        return $slug;
    }

    /** Chuyên mục chỉ có 2 cấp: cha phải là chuyên mục cấp 1 còn hoạt động, và chuyên mục đang có con thì không được làm con. */
    public function validateParent($attribute)
    {
        $parentId = (int)$this->parent_id;
        if ($parentId === 0) {
            return;
        }
        if (!$this->isNewRecord && $parentId === (int)$this->id) {
            $this->addError($attribute, 'Không thể chọn chính chuyên mục này làm cha');
            return;
        }
        if (!self::find()->where(['id' => $parentId, 'parent_id' => 0, 'is_delete' => 0])->exists()) {
            $this->addError($attribute, 'Chuyên mục cha không hợp lệ');
            return;
        }
        if (!$this->isNewRecord && self::find()->where(['parent_id' => $this->id, 'is_delete' => 0])->exists()) {
            $this->addError($attribute, 'Chuyên mục này đang có chuyên mục con nên phải là cấp 1');
        }
    }
    
    /**
     * @inheritdoc
     */
    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'image' => 'Ảnh',
            'name' => 'Tên',
            'parent_id' => 'Chuyên mục chuyên mục cha',
            'sort_order' => 'Thứ tự hiển thị chuyên mục con',
            'show_in_header' => 'Hiển thị menu header',
            'show_in_home' => 'Hiển thị trang chủ',
            'home_position' => 'Thứ tự hiển thị chuyên mục cha',
        ];
    }

    public static function getListCateApp($parent_id = 0, $limit = null, $offset = null){
        $domain     = Yii::$app->params['urlDomain'];
        $params     = [":parent_id" => $parent_id, ':status' => self::STATUS_ACTIVE];
        $condition  = "is_delete = 0 and status = :status and parent_id = :parent_id";
        $page_navi  = "";

        if( !is_null($limit) && !is_null($offset) ){
            $page_navi = "LIMIT $offset,$limit";
        }elseif( !is_null($limit)){
            $page_navi = "LIMIT $limit";
        }

        $sql = "
            SELECT id, name, concat('$domain',image) as image
            FROM category WHERE $condition ORDER BY home_position IS NULL, home_position, sort_order IS NULL, sort_order, id $page_navi
        ";
        
        return Yii::$app->db->CreateCommand($sql, $params)->queryAll();
    }

    public static function getCateProductHome($limit = 4, $offset = 0){
        $data       = [];
        $parents = self::find()->where(['parent_id' => 0, 'is_delete' => 0, 'status' => self::STATUS_ACTIVE]);
        // Có mục bật "Hiển thị trang chủ" thì chỉ lấy các mục đó
        if ((clone $parents)->andWhere(['show_in_home' => 1])->exists()) {
            $parents->andWhere(['show_in_home' => 1]);
        }
        $listCategoryParent = $parents->orderBy(new Expression('home_position IS NULL, home_position, id'))->limit($limit)->offset($offset)->asArray()->all();
        
        if( !empty($listCategoryParent) ){
            foreach($listCategoryParent as $row){
                $dataCategory   = [];
                $cate_id        = $row['id'];
                $listCategoryChild = self::getAllChildByParentId($cate_id);
                $listId = self::productCategoryIds($cate_id);
                if( !empty($listCategoryChild) || Product::countByCategory($listId) > 0 ){
                    $dataCategory = [
                        'id'      => $row['id'],
                        'name'    => $row['name'],
                        'cate_child' => $listCategoryChild,
                        'product' => []
                    ];
                    //Lấy sản phẩm nổi bật
                    $listProductHightLight = Product::getProductByCategory($listId, 'highlight', 10) ?: Product::getProductByCategory($listId, 'popular', 10);
                    if( !empty($listProductHightLight) ){
                        
                        $dataCategory['product'] = $listProductHightLight;
                    }
                    $data[] = $dataCategory;
                }
            }
        }
        
        return $data;
    }

    public static function getAllChildByParentId($parent_id){
        $domain     = Yii::$app->params['urlDomain'];
        $listCategoryChild = self::find()->select(['id', 'name', new Expression("concat('$domain',image) as image")])->where(['parent_id' => $parent_id, 'is_delete' => 0, 'status' => self::STATUS_ACTIVE])->orderBy(new Expression('sort_order IS NULL, sort_order, id'))->asArray()->all();
        return $listCategoryChild;
    }

    /** Chuyên mục chứa sản phẩm của trang chuyên mục cha: chính nó (sản phẩm gắn thẳng vào cấp 1) và các mục con. */
    public static function productCategoryIds($parent_id)
    {
        return array_merge([(int)$parent_id], array_map('intval', ArrayHelper::getColumn(self::getAllChildByParentId((int)$parent_id), 'id')));
    }

    const HEADER_MENU_LIMIT = 8;

    /** Chuyên mục cấp 1 bật "Hiển thị menu header" (sắp theo thứ tự hiển thị chuyên mục cha) cho menu web. */
    public static function getListCateHeader($limit = self::HEADER_MENU_LIMIT){
        return self::find()->select(['id', 'name'])
            ->where(['parent_id' => 0, 'is_delete' => 0, 'status' => self::STATUS_ACTIVE, 'show_in_header' => 1])
            ->orderBy(new Expression('home_position IS NULL, home_position, id'))
            ->limit($limit)->asArray()->all();
    }

    public static function getListCateAppByAgent($agent_id = 0, $limit = null, $offset = null){
        $domain     = Yii::$app->params['urlDomain'];
        $params     = [":parent_id" => 0, ':status' => self::STATUS_ACTIVE, ':agent_id' => $agent_id, ':prod_status' => Product::STATUS_ACTIVE];
        $condition  = "A.is_delete = 0 and A.status = :status and A.parent_id = :parent_id and C.agent_id = :agent_id and C.status = :prod_status and C.quantity_in_stock > 0";
        $page_navi  = "";

        if( !is_null($limit) && !is_null($offset) ){
            $page_navi = "LIMIT $offset,$limit";
        }elseif( !is_null($limit)){
            $page_navi = "LIMIT $limit";
        }

        $sql = "
            SELECT A.id, A.name, concat('$domain', A.image) as image
            FROM category A
            LEFT JOIN category B ON A.id = B.parent_id
            LEFT JOIN product C ON B.id = C.category_id
            WHERE $condition $page_navi
            GROUP BY A.id
        ";
        
        return Yii::$app->db->CreateCommand($sql, $params)->queryAll();
    }

    public static function getListCategoryParent(){
        return ArrayHelper::map(self::find()->where(['status' => 1, 'is_delete' => 0, 'parent_id' => 0])->asArray()->all(), 'id', 'name');
    }
    public static function getListCategory(){
        return ArrayHelper::map(self::find()->where(['status' => 1, 'is_delete' => 0])->asArray()->all(), 'id', 'name');
    }

}
