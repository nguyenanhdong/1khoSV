<?php

namespace frontend\controllers;

use Yii;
use yii\db\Query;
use yii\helpers\Html;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\web\Response;
use frontend\components\Seo;

/** /sitemap.xml (mục lục) → trang tĩnh, chuyên mục, sản phẩm (tách file 10.000 URL). Chỉ gồm trang đang hiển thị trên web. */
class SitemapController extends Controller
{
    const PER_FILE = 10000;

    private static function products()
    {
        return (new Query())->from('product')->where(['status' => 1, 'is_delete' => 0]);
    }

    /** Sản phẩm vào sitemap: đã duyệt SEO, cho lập chỉ mục, không trỏ canonical sang trang khác */
    private static function indexable()
    {
        return self::products()->andWhere(['seo_approved' => 1, 'noindex' => 0, 'canonical_url' => null]);
    }

    private static function date($value)
    {
        return $value ? date('c', strtotime($value)) : null;
    }

    private function xml($root, $item, array $rows)
    {
        $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n<$root xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
        foreach ($rows as [$loc, $lastmod]) {
            $out .= "<$item><loc>" . Html::encode($loc) . '</loc>' . ($lastmod ? "<lastmod>$lastmod</lastmod>" : '') . "</$item>\n";
        }
        Yii::$app->response->format = Response::FORMAT_RAW;
        Yii::$app->response->headers->set('Content-Type', 'application/xml; charset=UTF-8');
        return $out . "</$root>\n";
    }

    public function actionIndex()
    {
        $rows = [[Seo::url('/sitemap-pages.xml'), null], [Seo::url('/sitemap-categories.xml'), self::date((new Query())->from('category')->where(['status' => 1, 'is_delete' => 0])->max('updated_at'))]];
        $files = (int)ceil(self::indexable()->count() / self::PER_FILE);
        for ($i = 1; $i <= $files; $i++) {
            $rows[] = [Seo::url('/sitemap-products-' . $i . '.xml'), $files === 1 ? self::date(self::indexable()->max('content_updated_at')) : null];
        }
        return $this->xml('sitemapindex', 'sitemap', $rows);
    }

    public function actionPages()
    {
        $rows = [[Seo::url(['/site/index']), null], [Seo::url(['/product/search']), null], [Seo::url(['/site/contact']), null], [Seo::url(['/warranty/index']), null]];
        foreach (array_keys(SiteController::PAGES) as $slug) {
            if (SiteController::pageContent($slug) !== '') {
                $rows[] = [Seo::url(['/site/page', 'slug' => $slug]), null];
            }
        }
        foreach (array_keys(\backend\models\Product::compatModels()) as $slug) {
            $rows[] = [Seo::url(['/product/parts', 'model' => $slug]), null];
        }
        $brands = self::products()->select('brand')->distinct()->andWhere(['not', ['brand' => null]])->column();
        foreach (array_unique(array_filter(array_map([\backend\models\Product::class, 'makeSlug'], $brands))) as $slug) {
            $rows[] = [Seo::url(['/product/brand', 'brand' => $slug]), null];
        }
        if ((new Query())->from('dealer')->where(['status' => 1, 'show_on_web' => 1])->exists()) {
            $rows[] = [Seo::url(['/site/dealers']), null];
        }
        $articles = (new Query())->select(['slug', 'updated_at'])->from('article')->where(['status' => 1])->orderBy('id')->all();
        if ($articles) {
            $rows[] = [Seo::url(['/article/index']), null];
        }
        foreach ($articles as $a) {
            $rows[] = [Seo::url(['/article/view', 'slug' => $a['slug']]), self::date($a['updated_at'])];
        }
        return $this->xml('urlset', 'url', $rows);
    }

    /** Chuyên mục có ít nhất một sản phẩm đang hiển thị (kể cả ở mục con). */
    public function actionCategories()
    {
        $active = ['status' => 1, 'is_delete' => 0];
        $used = array_flip(self::products()->andWhere(['>', 'quantity_in_stock', 0])->select('category_id')->distinct()->column());
        $all = (new Query())->from('category')->where($active)->orderBy('id')->indexBy('id')->all();
        $rows = [];
        foreach ($all as $c) {
            if ((int)$c['noindex'] === 1) {
                continue;
            }
            if (!$c['parent_id']) {
                $has = isset($used[$c['id']]);
                foreach ($all as $k) {
                    $has = $has || ((int)$k['parent_id'] === (int)$c['id'] && isset($used[$k['id']]));
                }
                if ($has) {
                    $rows[] = [Seo::url(['/category/index', 'cate_parent_id' => $c['id']]), self::date($c['updated_at'])];
                }
            } elseif (isset($all[$c['parent_id']], $used[$c['id']])) {
                $rows[] = [Seo::url(['/category/index', 'cate_parent_id' => $c['parent_id'], 'cate_child_id' => $c['id']]), self::date($c['updated_at'])];
            }
        }
        return $this->xml('urlset', 'url', $rows);
    }

    public function actionProducts($page)
    {
        $list = self::indexable()->select(['id', 'content_updated_at'])->orderBy('id')
            ->limit(self::PER_FILE)->offset((max(1, (int)$page) - 1) * self::PER_FILE)->all();
        if (!$list) {
            throw new NotFoundHttpException('Không có sitemap này');
        }
        return $this->xml('urlset', 'url', array_map(function ($p) {
            return [Seo::url(['/product/detail', 'id' => $p['id']]), self::date($p['content_updated_at'])];
        }, $list));
    }
}
