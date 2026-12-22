<?php

/* @var $heading string */
/* @var $intro string */
/* @var $products array */
/* @var $page int */
/* @var $pages int */
/* @var $route array */
/* @var $slug string */

use yii\helpers\Html;
use yii\helpers\Url;
use yii\widgets\Breadcrumbs;
?>
<div class="container">
    <?= Breadcrumbs::widget(['homeLink' => ['label' => '', 'url' => '/'], 'links' => [$heading]]) ?>
    <section class="list_product">
        <div class="product_top_title justify-content-start"><h1 class="mr-2"><?= Html::encode($heading) ?></h1></div>
        <?php if ($intro !== ''): ?><div class="category_intro"><?= Html::encode($intro) ?></div><?php endif; ?>
        <?= $route[0] === '/product/parts' ? $this->render('_model_filter', ['current' => $slug]) : '' ?>
        <div class="product_list"><?php foreach ($products as $prod) echo $this->render('_item', ['prod' => $prod]); ?></div>
        <?php if ($pages > 1): ?><nav class="category_pages" aria-label="Phân trang">
            <?php for ($n = 1; $n <= $pages; $n++): ?><a href="<?= Url::to($route + ($n > 1 ? ['page' => $n] : [])) ?>" class="<?= $n === $page ? 'active' : '' ?>"><?= $n ?></a><?php endfor; ?>
        </nav><?php endif; ?>
    </section>
</div>
