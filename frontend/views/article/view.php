<?php

/* @var $model backend\models\Article */
/* @var $image string|null */
/* @var $content string HTML đã lọc */

use yii\helpers\Html;
use yii\widgets\Breadcrumbs;
use common\components\Img;
?>
<div class="container">
    <?= Breadcrumbs::widget(['homeLink' => ['label' => '', 'url' => '/'], 'links' => [['label' => 'Bài hướng dẫn', 'url' => ['/article/index']], $model->title]]) ?>
    <article class="section_text page_content">
        <h1><?= Html::encode($model->title) ?></h1>
        <p class="color-gray">Cập nhật <?= date('d/m/Y', strtotime($model->updated_at)) ?></p>
        <?= $image ? Img::tag($image, $model->title, ['loading' => 'eager', 'sizes' => '(max-width: 1200px) 100vw, 1140px', 'class' => 'article_image']) : '' ?>
        <?= $content ?>
    </article>
</div>
