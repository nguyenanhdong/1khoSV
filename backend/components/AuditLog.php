<?php

namespace backend\components;

use Yii;
use yii\base\BootstrapInterface;
use yii\base\Event;
use yii\db\BaseActiveRecord;
use yii\db\Query;

/** Nhật ký thao tác CMS: chỉ thêm, không có chức năng sửa / xoá. */
class AuditLog implements BootstrapInterface
{
    /** Trang quản trị website dùng ActiveRecord: tự ghi khi thêm / sửa / xoá */
    const MODELS = ['Banner', 'Category', 'Config', 'Voucher', 'Notify', 'Product'];

    public function bootstrap($app)
    {
        foreach (self::MODELS as $name) {
            $class = 'backend\\models\\' . $name;
            $isStaff = function () {
                return !Yii::$app->user->isGuest && !in_array(Yii::$app->controller->id ?? '', ['api', 'api-new'], true);
            };
            Event::on($class, BaseActiveRecord::EVENT_BEFORE_UPDATE, function ($e) use ($name, $isStaff) {
                $isStaff() && self::model('Sửa ' . $name, $e->sender);
            });
            foreach ([BaseActiveRecord::EVENT_AFTER_INSERT => 'Thêm ', BaseActiveRecord::EVENT_AFTER_DELETE => 'Xoá '] as $event => $label) {
                Event::on($class, $event, function ($e) use ($name, $label, $isStaff) {
                    $isStaff() && self::write($label . $name, implode('-', (array)$e->sender->primaryKey) . ' ' . ($e->sender->name ?? ''));
                });
            }
        }
    }

    /** Bảng cần ghi giá trị trước / sau khi AgrimacService cập nhật */
    const TABLES = ['product', 'category', 'part', 'dealer', 'supplier', 'dealer_order', 'employee', 'warranty', 'warranty_claim', 'crm_lead'];
    const HIDDEN = ['password', 'auth_key', 'authKey', 'access_token', 'token', 'totp_secret', 'updated_at', 'content_updated_at', 'last_login'];

    private static $changes = [];

    /** Gọi trước khi UPDATE: giữ lại các cột sẽ đổi. */
    public static function collect($table, array $row, $where)
    {
        if (!in_array($table, self::TABLES, true) || !is_array($where)) {
            return;
        }
        foreach ((new Query())->from($table)->where($where)->limit(50)->all() as $old) {
            $diff = self::diff($old, $row);
            if ($diff) {
                self::$changes[] = ['bảng' => $table, 'id' => $old['id'] ?? null] + $diff;
            }
        }
    }

    private static function diff(array $old, array $new)
    {
        $before = $after = [];
        foreach ($new as $col => $value) {
            if (in_array($col, self::HIDDEN, true) || !array_key_exists($col, $old) || is_object($value) || (string)$old[$col] === (string)$value) {
                continue;
            }
            $before[$col] = self::short($old[$col]);
            $after[$col] = self::short($value);
        }
        return $after ? ['trước' => $before, 'sau' => $after] : [];
    }

    private static function short($v)
    {
        return is_string($v) && mb_strlen($v) > 300 ? mb_substr($v, 0, 300) . '…' : $v;
    }

    /** Ghi nhật ký một thao tác kèm các thay đổi đã gom. */
    public static function write($action, $target = '', array $changes = [])
    {
        $user = Yii::$app->has('user') ? Yii::$app->user->identity : null;
        Yii::$app->db->createCommand()->insert('audit_log', [
            'user_id' => (int)($user->id ?? 0), 'username' => (string)($user->username ?? ''), 'action' => $action, 'target' => mb_substr((string)$target, 0, 120),
            'changes' => json_encode(array_merge(self::$changes, $changes), JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR),
            'ip' => Yii::$app->request->userIP, 'created_at' => date('Y-m-d H:i:s'),
        ])->execute();
        self::$changes = [];
    }

    public static function reset()
    {
        self::$changes = [];
    }

    /** Model ActiveRecord (banner, chuyên mục, nội dung...): so với giá trị cũ rồi ghi. Gọi trong EVENT_BEFORE_UPDATE. */
    public static function model($action, $model)
    {
        $diff = self::diff($model->oldAttributes, $model->attributes);
        if ($diff) {
            self::write($action, implode('-', (array)$model->primaryKey), [['bảng' => $model::tableName(), 'id' => $model->primaryKey] + $diff]);
        }
    }
}
