<?php

namespace frontend\controllers;

use Yii;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use backend\models\Article;
use frontend\components\HtmlSafe;
use frontend\components\Seo;

/** Bài hướng dẫn: /bai-viet và /bai-viet/{alias} */
class ArticleController extends Controller
{
    const PAGE_SIZE = 12;

    public static function exists()
    {
        static $has;
        return $has ?? $has = Article::find()->where(['status' => 1])->exists();
    }

    public function actionIndex($page = 1)
    {
        $page = max(1, (int)$page);
        $query = Article::find()->where(['status' => 1]);
        $pages = max(1, (int)ceil($query->count() / self::PAGE_SIZE));
        if ($page > $pages) {
            throw new NotFoundHttpException('Trang không tồn tại');
        }
        $rows = $query->select(['slug', 'title', 'summary', 'image', 'published_at'])->orderBy(['published_at' => SORT_DESC, 'id' => SORT_DESC])
            ->limit(self::PAGE_SIZE)->offset(($page - 1) * self::PAGE_SIZE)->all();
        Seo::set($this->view, [
            'title'       => Seo::title('Hướng dẫn chọn và bảo dưỡng máy nông nghiệp', $page),
            'description' => 'Bài hướng dẫn chọn máy, bảo dưỡng và so sánh model máy nông nghiệp của 1Kho.',
            'canonical'   => ['/article/index'] + ($page > 1 ? ['page' => $page] : []),
            'noindex'     => !$rows,
        ]);
        return $this->render('index', ['rows' => $rows, 'page' => $page, 'pages' => $pages]);
    }

    public function actionView($slug)
    {
        $model = Article::findOne(['slug' => $slug, 'status' => 1]);
        if (!$model) {
            throw new NotFoundHttpException('Bài viết không tồn tại');
        }
        $image = $model->image ? Yii::$app->params['urlDomain'] . $model->image : null;
        $description = $model->meta_description ?: ($model->summary ?: Seo::describe($model->content));
        Seo::set($this->view, ['title' => Seo::title($model->meta_title ?: $model->title), 'description' => $description,
            'canonical' => ['/article/view', 'slug' => $slug], 'image' => $image, 'type' => 'article']);
        Seo::jsonLd($this->view, array_filter(['@type' => 'Article', 'headline' => $model->title, 'description' => $description, 'image' => $image,
            'datePublished' => date('c', strtotime($model->published_at)), 'dateModified' => date('c', strtotime($model->updated_at)),
            'author' => ['@type' => 'Organization', 'name' => '1Kho'], 'mainEntityOfPage' => Seo::url(['/article/view', 'slug' => $slug])]));
        Seo::breadcrumbs($this->view, ['Trang chủ' => ['/site/index'], 'Bài hướng dẫn' => ['/article/index'], $model->title => ['/article/view', 'slug' => $slug]]);
        return $this->render('view', ['model' => $model, 'image' => $image, 'content' => HtmlSafe::clean($model->content)]);
    }
}
