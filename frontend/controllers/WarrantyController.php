<?php

namespace frontend\controllers;

use Yii;
use yii\db\Query;
use yii\web\Controller;
use frontend\components\Seo;

/** Tra cứu bảo hành theo số serial. Không trả về thông tin cá nhân của chủ máy. */
class WarrantyController extends Controller
{
    const MAX_TRIES = 10;
    const WINDOW = 600;

    public function actionIndex()
    {
        Seo::set($this->view, [
            'title'       => 'Tra cứu bảo hành máy theo số serial | 1Kho',
            'description' => 'Nhập số serial in trên tem QR của máy để xem tình trạng kích hoạt và ngày hết hạn bảo hành tại 1Kho.',
            'canonical'   => ['/warranty/index'],
        ]);
        $done = '';
        $serial = '';
        $row = null;
        $error = '';
        if (Yii::$app->request->isPost) {
            $serial = strtoupper(preg_replace('/\s+/', '', mb_substr((string)Yii::$app->request->post('serial', ''), 0, 40)));
            $key = 'warranty-' . md5((string)Yii::$app->request->userIP);
            $tries = (int)Yii::$app->cache->get($key);
            Yii::$app->cache->set($key, $tries + 1, self::WINDOW);
            if ($tries >= self::MAX_TRIES) {
                $error = 'Bạn đã tra cứu quá nhiều lần. Vui lòng thử lại sau 10 phút.';
            } elseif (!preg_match('/^[A-Z0-9]+-[A-Z0-9]{4}$/', $serial)) {
                $error = 'Số serial chưa đúng dạng. Ví dụ: SP00123-AB12.';
            } else {
                $row = (new Query())->select(['w.id', 'w.product_id', 'p.name', 'w.status', 'w.activated_at', 'w.expires_at'])->from(['w' => 'warranty'])
                    ->innerJoin(['p' => 'product'], 'p.id = w.product_id')->where(['w.serial' => $serial])->one() ?: null;
                $error = $row ? '' : 'Không tìm thấy số serial này. Kiểm tra lại tem trên máy.';
                if ($row) {
                    $row['reviewed'] = (new Query())->from('product_review')->where(['warranty_id' => $row['id']])->exists();
                    if ($row['activated_at'] && !$row['reviewed'] && Yii::$app->request->post('rating') !== null) {
                        $error = $this->saveReview($row);
                        $row['reviewed'] = $error === '';
                        $done = $error === '' ? 'Đã gửi đánh giá. Đánh giá sẽ hiện sau khi được duyệt.' : '';
                    }
                }
            }
        }
        return $this->render('index', ['serial' => $serial, 'row' => $row, 'error' => $error, 'done' => $done]);
    }

    /** Khách có máy đã kích hoạt bảo hành: mỗi serial một đánh giá, chờ duyệt trong CMS */
    private function saveReview(array $warranty)
    {
        $text = function ($k, $max) { $v = Yii::$app->request->post($k); return mb_substr(trim(strip_tags(is_string($v) ? $v : '')), 0, $max); };
        $name = $text('name', 100);
        $content = $text('content', 400);
        $rating = (int)Yii::$app->request->post('rating');
        if ($rating < 1 || $rating > 5 || mb_strlen($name) < 2 || mb_strlen($content) < 5) {
            return 'Vui lòng chọn số sao, nhập tên hiển thị và nội dung đánh giá.';
        }
        Yii::$app->db->createCommand()->insert('product_review', ['user_id' => null, 'order_id' => null, 'product_id' => $warranty['product_id'], 'warranty_id' => $warranty['id'],
            'rating_point' => $rating, 'reviewer_name' => $name, 'content' => $content, 'video_image' => '[]', 'is_approved' => 0])->execute();
        return '';
    }
}
