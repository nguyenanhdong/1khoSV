<?php

namespace frontend\components;

use Yii;
use yii\db\Expression;
use yii\db\Query;
use yii\web\ErrorAction;
use yii\web\NotFoundHttpException;

/** Trang lỗi: đường dẫn 404 có khai báo chuyển hướng trong CMS thì chuyển 301, còn lại ghi vào not_found_log. */
class ErrorPage extends ErrorAction
{
    const MAX_ROWS = 2000;
    /** Đường dẫn bot dò quét, không phải link hỏng của khách */
    const NOISE = '#\.(php|aspx?|env|git|sql|bak|zip|ini|log|ya?ml|map|config|json)\b|/(wp-|\.|cgi-bin|vendor/|phpmyadmin)#i';

    public function run()
    {
        $request = Yii::$app->request;
        if ($this->exception instanceof NotFoundHttpException && $request->isGet && !$request->isAjax) {
            $path = '/' . trim(rawurldecode((string)parse_url($request->url, PHP_URL_PATH)), '/');
            if (strlen($path) <= 190 && mb_check_encoding($path, 'UTF-8')) {
                $row = (new Query())->from('url_redirect')->where(['from_path' => $path])->one();
                if ($row) {
                    Yii::$app->db->createCommand()->update('url_redirect', ['hits' => new Expression('hits + 1')], ['id' => $row['id']])->execute();
                    return Yii::$app->response->redirect($row['to_url'], 301);
                }
                $this->log($path, (string)$request->referrer);
            }
        }
        return parent::run();
    }

    private function log($path, $referer)
    {
        if (preg_match(self::NOISE, $path)) {
            return;
        }
        $db = Yii::$app->db;
        // Bỏ query của trang nguồn: có thể chứa thông tin cá nhân
        $row = ['last_at' => date('Y-m-d H:i:s'), 'referer' => mb_check_encoding($referer, 'UTF-8') ? mb_substr(strtok($referer, '?') ?: '', 0, 300) ?: null : null];
        if (!$db->createCommand()->update('not_found_log', $row + ['hits' => new Expression('hits + 1')], ['path' => $path])->execute()
            && (new Query())->from('not_found_log')->count() < self::MAX_ROWS) {
            $db->createCommand()->upsert('not_found_log', $row + ['path' => $path], ['hits' => new Expression('hits + 1')])->execute();
        }
    }
}
