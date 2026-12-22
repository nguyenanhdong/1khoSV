<?php

/* @var $rows array [['model' => Product, 'item' => array, 'specs' => [tên => giá trị]], ...] */
/* @var $keys string[] tên thông số, gộp của các máy */

use yii\helpers\Html;
use yii\helpers\Url;
use yii\widgets\Breadcrumbs;
use common\components\Img;
use frontend\controllers\HelperController;
?>
<div class="container">
    <?= Breadcrumbs::widget(['homeLink' => ['label' => '', 'url' => '/'], 'links' => ['So sánh sản phẩm']]) ?>
    <section class="page_content">
        <h1>So sánh sản phẩm</h1>
        <?php if (count($rows) < 2): ?>
            <p>Chọn 2 đến 3 sản phẩm bằng nút "So sánh" ở trang sản phẩm. <a href="<?= Url::to(['/product/search']) ?>">Xem sản phẩm</a></p>
        <?php else: ?>
        <div class="compare_wrap">
            <table class="spec_table compare_table">
                <tr><th scope="row">Sản phẩm</th><?php foreach ($rows as $r): ?>
                    <td><a href="<?= Url::to(['/product/detail', 'id' => $r['model']->id]) ?>"><?= $r['item']['image'] ? Img::tag($r['item']['image'], $r['model']->name, ['sizes' => '200px']) : '' ?><strong><?= Html::encode($r['model']->name) ?></strong></a></td><?php endforeach; ?></tr>
                <tr><th scope="row">Giá bán</th><?php foreach ($rows as $r): ?><td><?= HelperController::priceText($r['item']['price']) ?></td><?php endforeach; ?></tr>
                <tr><th scope="row">Thương hiệu</th><?php foreach ($rows as $r): ?><td><?= Html::encode($r['model']->brand ?: '—') ?></td><?php endforeach; ?></tr>
                <tr><th scope="row">Model</th><?php foreach ($rows as $r): ?><td><?= Html::encode($r['model']->model ?: '—') ?></td><?php endforeach; ?></tr>
                <?php foreach ($keys as $k): ?>
                    <tr><th scope="row"><?= Html::encode($k) ?></th><?php foreach ($rows as $r): ?><td><?= Html::encode($r['specs'][$k] ?? '—') ?></td><?php endforeach; ?></tr>
                <?php endforeach; ?>
            </table>
        </div>
        <button type="button" class="btn_action btn-blue" data-compare-clear>Chọn lại</button>
        <?php endif; ?>
    </section>
</div>
