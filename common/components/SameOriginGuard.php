<?php

namespace common\components;

use Yii;
use yii\base\BootstrapInterface;
use yii\base\Component;
use yii\web\Application;
use yii\web\BadRequestHttpException;

/**
 * Chống CSRF: mọi request ghi (POST/PUT/PATCH/DELETE) phải đến từ chính tên miền này (theo Origin, không có thì Referer).
 * Đi kèm cookie SameSite=Lax. Route ngoại lệ là API dùng token, không dùng cookie đăng nhập.
 */
class SameOriginGuard extends Component implements BootstrapInterface
{
    /** @var string[] tiền tố route bỏ qua, VD 'api/' */
    public $except = [];

    public function bootstrap($app)
    {
        $app->on(Application::EVENT_BEFORE_ACTION, function ($event) {
            $request = Yii::$app->request;
            if (in_array($request->method, ['GET', 'HEAD', 'OPTIONS'], true)) {
                return;
            }
            $route = $event->action->uniqueId . '/';
            // Trang lỗi chạy lại trong chính request bị chặn
            if ($route === Yii::$app->errorHandler->errorAction . '/') {
                return;
            }
            foreach ($this->except as $prefix) {
                if (strpos($route, $prefix) === 0) {
                    return;
                }
            }
            $from = $request->headers->get('Origin') ?: $request->headers->get('Referer');
            $url = parse_url((string)$from);
            $host = ($url['host'] ?? '') . (isset($url['port']) ? ':' . $url['port'] : '');
            if ($host === '' || strcasecmp($host, (string)$request->headers->get('Host')) !== 0) {
                throw new BadRequestHttpException('Yêu cầu không đến từ trang này. Vui lòng tải lại trang và thử lại.');
            }
        });
    }
}
