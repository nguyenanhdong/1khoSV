<?php

namespace frontend\controllers;

use Yii;
use yii\db\Query;
use yii\web\Controller;
use yii\web\Response;
use common\models\Province;

/** Form "Nhận báo giá" trên web → lead trong CRM. */
class LeadController extends Controller
{
    const MAX_PER_HOUR = 5;

    public function actionCreate()
    {
        Yii::$app->response->format = Response::FORMAT_JSON;
        $post = Yii::$app->request->post();
        if (!Yii::$app->request->isPost) {
            return ['status' => false, 'message' => 'Yêu cầu không hợp lệ'];
        }
        $text = function ($key, $max) use ($post) {
            return mb_substr(trim(strip_tags(is_string($post[$key] ?? null) ? $post[$key] : '')), 0, $max);
        };
        $ok = ['status' => true, 'message' => 'Đã gửi yêu cầu. Nhân viên 1Kho sẽ gọi lại cho bạn.'];
        // Ô ẩn "website": người thật không thấy, bot thường điền
        if ($text('website', 50) !== '') {
            return $ok;
        }
        $errors = [];
        $name = $text('name', 100);
        $phone = preg_replace('/[.\s-]/', '', $text('phone', 20));
        if (mb_strlen($name) < 2) {
            $errors['name'] = 'Vui lòng nhập họ tên';
        }
        if (!preg_match('/^0\d{9,10}$/', $phone)) {
            $errors['phone'] = 'Số điện thoại không hợp lệ';
        }
        $province = $text('province', 100);
        if ($province !== '' && !in_array($province, Province::getProvince(), true) && !isset(Province::getProvince()[$province])) {
            $errors['province'] = 'Tỉnh thành không hợp lệ';
        }
        $visit = $text('intent', 10) === 'visit';
        $date = \DateTime::createFromFormat('!Y-m-d', $text('visit_date', 10));
        if ($visit && (!$date || $date < new \DateTime('today') || $date > new \DateTime('+90 days'))) {
            $errors['visit_date'] = 'Chọn ngày xem máy trong 90 ngày tới';
        }
        if (($post['consent'] ?? '') !== '1') {
            $errors['consent'] = 'Vui lòng đồng ý xử lý dữ liệu cá nhân';
        }
        if ($errors) {
            return ['status' => false, 'message' => reset($errors), 'errors' => $errors];
        }
        $cache = Yii::$app->cache;
        $key = 'lead-' . md5((string)Yii::$app->request->userIP);
        $count = (int)$cache->get($key);
        if ($count >= self::MAX_PER_HOUR) {
            return ['status' => false, 'message' => 'Bạn đã gửi nhiều yêu cầu. Vui lòng gọi hotline để được hỗ trợ ngay.'];
        }
        $cache->set($key, $count + 1, 3600);

        $product = (new Query())->select(['id', 'name', 'price', 'price_contact'])->from('product')
            ->where(['id' => (int)($post['product_id'] ?? 0), 'status' => 1, 'is_delete' => 0])->one() ?: null;
        $note = implode("\n", array_filter([
            ($visit ? 'Đặt lịch xem máy ngày ' . $date->format('d/m/Y') . ' (website)' : 'Yêu cầu báo giá từ website') . ($product ? ': ' . $product['name'] : ''),
            $province !== '' ? 'Tỉnh thành: ' . $province : '', $text('note', 1000),
        ]));
        $url = $text('url', 500);
        $db = Yii::$app->db;
        $tx = $db->beginTransaction();
        // Số đã có lead đang mở: ghi thêm vào lead đó, không tạo trùng
        $leadId = (new Query())->select('id')->from('crm_lead')
            ->where(['phone' => $phone])->andWhere(['not in', 'stage', ['won', 'lost']])->orderBy(['id' => SORT_DESC])->scalar();
        if (!$leadId) {
            $db->createCommand()->insert('crm_lead', [
                'name' => $name, 'phone' => $phone, 'sale_id' => self::nextSale(), 'product_id' => $product['id'] ?? null,
                'expected_value' => $product && !$product['price_contact'] ? (int)$product['price'] : 0, 'stage' => 'approach',
                'source' => 'web', 'province' => $province ?: null, 'source_url' => $url ?: null,
            ])->execute();
            $leadId = $db->getLastInsertID();
        }
        $db->createCommand()->insert('crm_lead_note', ['lead_id' => $leadId, 'content' => $note, 'created_by' => 0])->execute();
        $tx->commit();
        return $ok;
    }

    /** Chia đều: Sale đang mở có ít lead từ web nhất; chưa có Sale thì giao super admin. */
    private static function nextSale()
    {
        $id = (new Query())->select('e.id')->from(['e' => 'employee'])
            ->innerJoin(['a' => 'auth_assignment'], "a.user_id = e.id AND a.item_name = 'sale'")
            ->leftJoin(['l' => 'crm_lead'], "l.sale_id = e.id AND l.source = 'web'")
            ->where(['e.is_active' => 1])->groupBy('e.id')->orderBy(['COUNT(l.id)' => SORT_ASC, 'e.id' => SORT_ASC])->scalar();
        return (int)($id ?: (new Query())->select('id')->from('employee')->where(['is_admin' => 1, 'is_active' => 1])->orderBy('id')->scalar());
    }
}
