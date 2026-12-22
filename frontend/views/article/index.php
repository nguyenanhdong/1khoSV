<?php

/* @var $rows backend\models\Article[] */
/* @var $page int */
/* @var $pages int */

use yii\helpers\Html;
use yii\helpers\Url;
use yii\widgets\Breadcrumbs;
use common\components\Img;
?>
<div class="container">
    <?= Breadcrumbs::widget(['homeLink' => ['label' => '', 'url' => '/'], 'links' => ['Bài hướng dẫn']]) ?>
    <section class="page_content">
        <h1>Bài hướng dẫn</h1>
        <?php if (!$rows): ?><p class="color-gray">Chưa có bài viết nào.</p><?php endif; ?>
        <div class="card_grid">
            <?php foreach ($rows as $r): ?>
                <a class="info_card" href="<?= Url::to(['/article/view', 'slug' => $r->slug]) ?>">
                    <?= $r->image ? Img::tag(Yii::$app->params['urlDomain'] . $r->image, $r->title, ['sizes' => '(max-width: 767px) 100vw, 360px']) : '' ?>
                    <h2><?= Html::encode($r->title) ?></h2>
                    <p class="color-gray"><?= date('d/m/Y', strtotime($r->published_at)) ?></p>
                    <p><?= Html::encode($r->summary) ?></p>
                </a>
            <?php endforeach; ?>
        </div>
        <?php if ($pages > 1): ?><nav class="category_pages" aria-label="Phân trang">
            <?php for ($n = 1; $n <= $pages; $n++): ?><a href="<?= Url::to(['/article/index'] + ($n > 1 ? ['page' => $n] : [])) ?>" class="<?= $n === $page ? 'active' : '' ?>"><?= $n ?></a><?php endfor; ?>
        </nav><?php endif; ?>
    </section>
</div>
