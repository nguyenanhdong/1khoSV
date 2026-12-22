<?php

namespace common\components;

use Yii;
use yii\base\BootstrapInterface;
use yii\base\Component;
use yii\web\Response;

/**
 * Header bảo mật cho mọi phản hồi PHP của CMS / web (file tĩnh: xem web/.htaccess).
 * CSP chạy ở chế độ Report-Only: chỉ ghi cảnh báo ở console, chưa chặn gì.
 */
class SecurityHeaders extends Component implements BootstrapInterface
{
    /** @var array chỉ thị CSP => danh sách nguồn */
    public $csp = [];
    /** @var int HSTS (giây), 0 = tắt. Chỉ gửi khi HTTPS và chỉ cho đúng tên miền này (không includeSubDomains). */
    public $hstsMaxAge = 86400;

    public function bootstrap($app)
    {
        $app->response->on(Response::EVENT_BEFORE_SEND, function ($event) {
            $headers = $event->sender->headers;
            $headers->setDefault('X-Content-Type-Options', 'nosniff');
            $headers->setDefault('X-Frame-Options', 'DENY');
            $headers->setDefault('Referrer-Policy', 'strict-origin-when-cross-origin');
            if ($this->csp) {
                $policy = [];
                foreach ($this->csp as $directive => $sources) {
                    $policy[] = $directive . ' ' . implode(' ', $sources);
                }
                $headers->setDefault('Content-Security-Policy-Report-Only', implode('; ', $policy));
            }
            if ($this->hstsMaxAge > 0 && Yii::$app->request->isSecureConnection) {
                $headers->setDefault('Strict-Transport-Security', 'max-age=' . (int)$this->hstsMaxAge);
            }
            header_remove('X-Powered-By');
        });
    }
}
