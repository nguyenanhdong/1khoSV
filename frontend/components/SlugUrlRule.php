<?php

namespace frontend\components;

use Yii;
use yii\base\BaseObject;
use yii\db\Query;
use yii\web\UrlRuleInterface;

/** /san-pham/{alias} và /danh-muc/{alias} ↔ route cũ theo id. Mục chưa có alias vẫn dùng URL ?id= cũ. */
class SlugUrlRule extends BaseObject implements UrlRuleInterface
{
    private static $maps = [];

    private static function slug($table, $id)
    {
        if (!isset(self::$maps[$table])) {
            self::$maps[$table] = (new Query())->select(['slug', 'id'])->from($table)->where(['is_delete' => 0, 'status' => 1])->andWhere(['not', ['slug' => null]])->indexBy('id')->column();
        }
        $id = (int)$id;
        if (!array_key_exists($id, self::$maps[$table])) {
            self::$maps[$table][$id] = (new Query())->select('slug')->from($table)->where(['id' => $id])->scalar() ?: null;
        }
        return self::$maps[$table][$id];
    }

    public function createUrl($manager, $route, $params)
    {
        if ($route === 'product/detail' && !empty($params['id'])) {
            $path = 'san-pham/' . ($slug = self::slug('product', $params['id']));
            unset($params['id']);
        } elseif ($route === 'category/index' && !empty($params['cate_parent_id'])) {
            $id = !empty($params['cate_child_id']) ? $params['cate_child_id'] : $params['cate_parent_id'];
            $path = 'danh-muc/' . ($slug = self::slug('category', $id));
            unset($params['cate_parent_id'], $params['cate_child_id']);
        } else {
            return false;
        }
        if (!$slug) {
            return false;
        }
        $query = http_build_query($params);
        return $path . ($query !== '' ? '?' . $query : '');
    }

    public function parseRequest($manager, $request)
    {
        if (!preg_match('#^(san-pham|danh-muc)/([a-z0-9-]+)$#', $request->pathInfo, $m)) {
            return false;
        }
        if ($m[1] === 'san-pham') {
            $id = (new Query())->select('id')->from('product')->where(['slug' => $m[2]])->scalar();
            return $id ? ['product/detail', ['id' => $id]] : false;
        }
        $cat = (new Query())->select(['id', 'parent_id'])->from('category')->where(['slug' => $m[2]])->one();
        if (!$cat) {
            return false;
        }
        $params = $cat['parent_id'] ? ['cate_parent_id' => $cat['parent_id'], 'cate_child_id' => $cat['id']] : ['cate_parent_id' => $cat['id']];
        // ApiNewController::CategoryDetail (dùng chung với app) đọc tham số từ $_REQUEST
        $_REQUEST = $params + $_REQUEST;
        return ['category/index', $params];
    }

    /** URL cũ dạng ?id= → địa chỉ mới để chuyển hướng 301; null nếu đang ở đúng địa chỉ. */
    public static function redirectTarget(array $route)
    {
        $request = Yii::$app->request;
        if (!$request->isGet || preg_match('#^(san-pham|danh-muc)/#', $request->pathInfo)) {
            return null;
        }
        $extra = array_diff_key($request->get(), ['id' => 1, 'cate_parent_id' => 1, 'cate_child_id' => 1]);
        $url = \yii\helpers\Url::to($route + $extra);
        return preg_match('#/(san-pham|danh-muc)/#', $url) ? $url : null;
    }
}
