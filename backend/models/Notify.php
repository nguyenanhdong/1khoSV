<?php

namespace backend\models;

use Yii;

class Notify extends \yii\db\ActiveRecord
{
    const TYPE_CUSTOMER = 1;
    const TYPE_AGENT    = 2;
    /**
     * @inheritdoc
     */
    public static function tableName()
    {
        return 'notify';
    }

    /**
     * @inheritdoc
     */
    public function rules()
    {
        return [
            [['title'],'required','message'=>'Nhập {attribute}'],
            [['user_notify','content','description','is_show_button','type'], 'safe'],
        ];
    }
    public function beforeSave($insert){
        
        if( !isset($_POST['Notify']['is_show_button']) ){
            $this->is_show_button = 0;
        }
        return parent::beforeSave($insert);
    }
    /**
     * @inheritdoc
     */
    public function attributeLabels()
    {
        return [
            'id' => 'ID',
            'title' => 'Tiêu đề',
            'description' => 'Mô tả',
            'content' => 'Nội dung',
            'user_notify' => 'Đối tượng nhận thông báo',// 1: Khách hàng / 2: Đại lý
        ];
    }

    public static function insertNotify($user_id, $title, $desc, $content, $isShowButton, $category_id, $obj_id, $user_notify){
        // notify_user / notify_unread có khoá ngoại tới bảng user: người nhận không tồn tại (sản phẩm tạo từ CMS có agent_id = 0)
        // thì bỏ qua, nếu không cả giao dịch đặt hàng bị huỷ. Đơn vẫn hiện ở CMS > Đơn hàng.
        if (!$user_id || !(new \yii\db\Query())->from('user')->where(['id' => $user_id])->exists(self::getDb())) {
            return;
        }
        $model                  = new Notify;
        $model->title           = $title;
        $model->description     = $desc;
        $model->content         = $content;
        $model->is_show_button  = $isShowButton;
        $model->category_id     = $category_id;
        $model->obj_id          = $obj_id;
        $model->user_notify     = $user_notify;
        if($model->save(false)){
            NotifyUser::insertHistory($user_id, $model->id, $user_notify);
            NotifyUnRead::saveUnread($user_id, 1, $user_notify);
        }
    }
}
