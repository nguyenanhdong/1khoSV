<?php

namespace frontend\components;

use Yii;
use yii\helpers\Url;
use yii\web\View;

/** Thẻ SEO của web: title, description, canonical, og, robots, JSON-LD. Trang nào không gọi set() thì mặc định noindex. */
class Seo
{
    const TITLE_MAX = 60;
    const DESC_MAX = 160;
    const OG_IMAGE = '/images/og-default.png'; // 1200×630

    /** URL tuyệt đối theo tên miền chính (params siteUrl), không phụ thuộc Host của request. */
    public static function url($route)
    {
        $path = is_array($route) ? Url::to($route) : $route;
        return preg_match('#^https?://#i', $path) ? $path : rtrim(Yii::$app->params['siteUrl'], '/') . $path;
    }

    /** @param array $o title, description, canonical (route), image, noindex, type */
    public static function set(View $view, array $o)
    {
        $view->title = $o['title'];
        $canonical = self::url($o['canonical']);
        $image = !empty($o['image']) ? $o['image'] : self::url(self::OG_IMAGE);
        $view->registerMetaTag(['name' => 'description', 'content' => $o['description']], 'description');
        $view->registerMetaTag(['name' => 'robots', 'content' => !empty($o['noindex']) ? 'noindex,follow' : 'index,follow'], 'robots');
        $view->registerLinkTag(['rel' => 'canonical', 'href' => $canonical], 'canonical');
        $og = ['og:type' => $o['type'] ?? 'website', 'og:site_name' => '1Kho', 'og:title' => $o['title'], 'og:description' => $o['description'], 'og:url' => $canonical, 'og:image' => $image];
        if (empty($o['image'])) {
            $og += ['og:image:width' => '1200', 'og:image:height' => '630'];
        }
        foreach ($og as $property => $content) {
            $view->registerMetaTag(['property' => $property, 'content' => $content], $property);
        }
        $view->registerMetaTag(['name' => 'twitter:card', 'content' => 'summary_large_image'], 'twitter:card');
    }

    /** Gọi ở layout: trang không khai báo SEO (giỏ hàng, đăng nhập, tài khoản, lỗi...) thì không cho lập chỉ mục. */
    public static function finish(View $view)
    {
        if (!isset($view->metaTags['robots'])) {
            $view->registerMetaTag(['name' => 'robots', 'content' => 'noindex,follow'], 'robots');
        }
        if ((string)$view->title === '') {
            $view->title = '1Kho';
        }
    }

    /** Ghép " - Trang n" và " | 1Kho", tối đa 60 ký tự (rút phần đầu ở ranh giới từ). */
    public static function title($text, $page = 1)
    {
        $suffix = ($page > 1 ? ' - Trang ' . $page : '') . (mb_stripos($text, '1kho') === false ? ' | 1Kho' : '');
        return self::cut($text, self::TITLE_MAX - mb_strlen($suffix)) . $suffix;
    }

    /** HTML / văn bản dài → mô tả tối đa 160 ký tự. */
    public static function describe($html)
    {
        $text = html_entity_decode(strip_tags(preg_replace('/<(br|\/p|\/h\d|\/li|\/div)\b[^>]*>/i', ' ', (string)$html)), ENT_QUOTES, 'UTF-8');
        return self::cut(trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $text)), self::DESC_MAX);
    }

    private static function cut($text, $max)
    {
        if (mb_strlen($text) <= $max) {
            return $text;
        }
        $short = mb_substr($text, 0, $max);
        $space = mb_strrpos($short, ' ');
        return rtrim($space > $max * 0.6 ? mb_substr($short, 0, $space) : $short, " ,.;:-–|");
    }

    public static function jsonLd(View $view, array $data)
    {
        $view->on(View::EVENT_END_BODY, function () use ($data) {
            // JSON_HEX_TAG: dữ liệu CMS không đóng được thẻ script
            echo '<script type="application/ld+json">' . json_encode(['@context' => 'https://schema.org'] + $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . "</script>\n";
        });
    }

    /** Trang chủ: đơn vị + ô tìm kiếm. Chỉ khai thông tin đã nhập ở CMS → Liên hệ. */
    public static function organization(View $view)
    {
        $c = SiteInfo::contact();
        $same = array_values(array_filter([$c['facebook'] ?? '', $c['shopee'] ?? ''], function ($u) { return preg_match('#^https?://#i', $u); }));
        self::jsonLd($view, array_filter([
            '@type' => 'Organization', 'name' => $c['name'] ?: '1Kho', 'url' => self::url('/'), 'logo' => self::url(self::OG_IMAGE),
            'telephone' => $c['phone'], 'email' => $c['email'], 'taxID' => $c['tax_code'],
            'address' => $c['address'] !== '' ? ['@type' => 'PostalAddress', 'streetAddress' => $c['address'], 'addressCountry' => 'VN'] : null, 'sameAs' => $same,
        ]));
        self::jsonLd($view, ['@type' => 'WebSite', 'name' => '1Kho', 'url' => self::url('/'), 'potentialAction' => [
            '@type' => 'SearchAction', 'target' => self::url('/tim-kiem') . '?q={search_term_string}', 'query-input' => 'required name=search_term_string',
        ]]);
    }

    /** @param array $items [tên => route] */
    public static function breadcrumbs(View $view, array $items)
    {
        $list = [];
        foreach ($items as $name => $route) {
            $list[] = ['@type' => 'ListItem', 'position' => count($list) + 1, 'name' => (string)$name, 'item' => self::url($route)];
        }
        self::jsonLd($view, ['@type' => 'BreadcrumbList', 'itemListElement' => $list]);
    }

    /** @param \backend\models\Product $model */
    public static function product(View $view, $model, array $info, array $categories)
    {
        // Thương hiệu / model chỉ thêm khi tên chưa có sẵn
        $extra = implode(' ', array_filter([$model->brand, $model->model], function ($v) use ($model) {
            return (string)$v !== '' && mb_stripos($model->name, $v) === false;
        }));
        $title = $model->name . ($extra !== '' ? ' - ' . $extra : '');
        if (mb_strlen($title) > self::TITLE_MAX - 7) {
            $title = $model->name;
        }
        $description = $model->meta_description ?: self::describe($model->description);
        if ($description === '') {
            $description = self::describe($title . ' tại 1Kho. Xem hình ảnh, giá bán, thông tin sản phẩm và liên hệ để được tư vấn.');
        }
        $route = ['/product/detail', 'id' => $model->id];
        self::set($view, [
            'title' => self::title($model->meta_title ?: $title), 'description' => $description, 'canonical' => $model->canonical_url ?: $route,
            'image' => $model->og_image ? (strpos($model->og_image, '/') === 0 ? Yii::$app->params['urlDomain'] : '') . $model->og_image : ($info['images'][0] ?? null),
            'type' => 'product', 'noindex' => (int)$model->noindex === 1,
        ]);

        $data = ['@type' => 'Product', 'name' => $model->name, 'description' => $description, 'sku' => $model->code, 'url' => self::url($route)];
        if (!empty($info['images'])) {
            $data['image'] = array_values($info['images']);
        }
        if ((string)$model->brand !== '') {
            $data['brand'] = ['@type' => 'Brand', 'name' => $model->brand];
        }
        if ((string)$model->model !== '') {
            $data['model'] = $model->model;
        }
        if ((int)$info['price'] > 0) {
            $data['offers'] = [
                '@type' => 'Offer', 'url' => self::url($route), 'price' => (int)$info['price'], 'priceCurrency' => 'VND',
                'availability' => 'https://schema.org/' . ((int)$model->quantity_in_stock > 0 ? 'InStock' : 'OutOfStock'),
            ];
        }
        // Chỉ khi có đánh giá đã duyệt đang hiện trên trang
        if ((int)$info['total_rating'] > 0) {
            $data['aggregateRating'] = ['@type' => 'AggregateRating', 'ratingValue' => $info['star'], 'reviewCount' => (int)$info['total_rating'], 'bestRating' => 5];
        }
        self::jsonLd($view, $data);
        $faq = \backend\models\Product::pairs($model->faq) ?: [];
        if ($faq) {
            self::jsonLd($view, ['@type' => 'FAQPage', 'mainEntity' => array_map(function ($p) {
                return ['@type' => 'Question', 'name' => $p[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $p[1]]];
            }, $faq)]);
        }

        $crumbs = ['Trang chủ' => ['/site/index']];
        foreach ($categories as $c) {
            $crumbs[$c['name']] = $c['url'];
        }
        self::breadcrumbs($view, $crumbs + [$model->name => $route]);
    }
}
