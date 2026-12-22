<?php

namespace frontend\components;

use Yii;
use yii\base\BootstrapInterface;
use yii\base\Component;
use backend\models\Product;

/** Đăng sản phẩm đã đến giờ hẹn: kiểm tra tối đa một lần mỗi phút khi có khách vào web, không cần cron. */
class WebTasks extends Component implements BootstrapInterface
{
    public function bootstrap($app)
    {
        $app->on(\yii\base\Application::EVENT_BEFORE_REQUEST, function () use ($app) {
            if ($app->cache->add('publish-due', 1, 60)) {
                Product::publishDue();
            }
        });
    }
}
