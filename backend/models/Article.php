<?php

namespace backend\models;

/** Bài hướng dẫn trên web (/bai-viet) */
class Article extends \yii\db\ActiveRecord
{
    public static function tableName()
    {
        return 'article';
    }

    public function rules()
    {
        return [
            [['title'], 'required', 'message' => 'Nhập {attribute}'],
            [['title', 'slug', 'summary', 'image', 'meta_title', 'meta_description'], 'trim'],
            [['summary', 'image', 'meta_title', 'meta_description', 'content'], 'default', 'value' => null],
            [['title'], 'string', 'max' => 200],
            [['summary'], 'string', 'max' => 500],
            [['image'], 'match', 'pattern' => '#^/uploads/[^\s;]+$#', 'message' => 'Ảnh phải là đường dẫn /uploads/...'],
            [['meta_title'], 'string', 'max' => 120],
            [['meta_description'], 'string', 'max' => 320],
            [['content'], 'string', 'max' => 200000],
            [['status'], 'in', 'range' => [0, 1, '0', '1']],
            [['slug'], 'filter', 'filter' => [Product::class, 'makeSlug']],
            [['slug'], 'unique', 'message' => 'Alias đã được dùng'],
            [['content'], 'required', 'when' => function ($m) { return (int)$m->status === 1; }, 'whenClient' => 'function(){return false;}', 'message' => 'Cần có nội dung trước khi đăng'],
        ];
    }

    public function attributeLabels()
    {
        return ['title' => 'Tiêu đề', 'slug' => 'Alias', 'summary' => 'Tóm tắt', 'content' => 'Nội dung', 'image' => 'Ảnh đại diện',
            'meta_title' => 'Tiêu đề SEO', 'meta_description' => 'Mô tả SEO', 'status' => 'Trạng thái'];
    }

    public function beforeValidate()
    {
        // Bài đã đăng thì khoá alias
        if ($this->published_at && !$this->isNewRecord) {
            $this->slug = $this->getOldAttribute('slug');
        } elseif ((string)$this->slug === '') {
            $base = Product::makeSlug($this->title) ?: 'bai-viet';
            $this->slug = $base;
            for ($i = 2; self::find()->where(['slug' => $this->slug])->andFilterWhere(['<>', 'id', $this->id])->exists(); $i++) {
                $this->slug = substr($base, 0, 70) . '-' . $i;
            }
        }
        return parent::beforeValidate();
    }

    public function beforeSave($insert)
    {
        $this->updated_at = date('Y-m-d H:i:s');
        if ((int)$this->status === 1 && !$this->published_at) {
            $this->published_at = $this->updated_at;
        }
        return parent::beforeSave($insert);
    }
}
