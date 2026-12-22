<?php

namespace frontend\components;

use Yii;
use yii\base\BootstrapInterface;
use yii\base\Component;
use yii\web\Response;

/**
 * Cache-Control cho trang HTML: trang công khai của khách chưa có phiên → CDN giữ $sharedTtl giây (trình duyệt luôn hỏi lại).
 * Có cookie phiên / đăng nhập, hoặc trang khác (giỏ hàng, đăng nhập, tài khoản) → no-store.
 * CDN phải bỏ qua đệm khi request có cookie phiên (xem docs/dot-1/README.md, mục E1).
 */
class PublicCache extends Component implements BootstrapInterface
{
    /** @var int giây */
    public $sharedTtl = 300;
    public $routes = [
        'site/index', 'site/page', 'site/contact', 'warranty/index', 'product/detail', 'product/parts', 'product/brand', 'product/compare', 'site/dealers', 'article/index', 'article/view', 'product/search', 'product/shop',
        'category/index', 'category/index-sale', 'sitemap/index', 'sitemap/pages', 'sitemap/categories', 'sitemap/products',
    ];

    public function bootstrap($app)
    {
        $app->response->on(Response::EVENT_BEFORE_SEND, function ($event) use ($app) {
            $response = $event->sender;
            $session = $app->session;
            $personal = $session->isActive || $session->hasSessionId
                || $app->request->cookies->has($app->user->identityCookie['name']) || $response->cookies->count > 0;
            $public = !$personal && $app->request->isGet && $response->statusCode === 200
                && in_array($app->requestedRoute, $this->routes, true);
            header_remove('Pragma');
            header_remove('Expires');
            $response->headers->set('Cache-Control', $public
                ? 'public, max-age=0, s-maxage=' . (int)$this->sharedTtl . ', stale-while-revalidate=60'
                : 'private, no-store');
        });
    }
}
