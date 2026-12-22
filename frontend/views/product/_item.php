<?php

/* @var $prod array sản phẩm từ Product::getItemApp() — star / total_rate / percent_discount = 0 khi chưa có dữ liệu thật */

use yii\helpers\Html;
use yii\helpers\Url;
use frontend\controllers\HelperController;
?>
<div class="product_item">
    <a href="<?= Url::to(['/product/detail', 'id' => $prod['id']]) ?>">
        <?php if ($prod['percent_discount'] > 0): ?>
            <span class="prod_sale"><?= (int)$prod['percent_discount'] ?>% <br> OFF</span>
        <?php endif; ?>
        <?= \common\components\Img::tag($prod['image'] ?: '/images/icon/logo.svg', $prod['name'], ['class' => 'prod_avatar', 'sizes' => '(max-width: 767px) 45vw, 220px']) ?>
        <div class="prod_price_star">
            <p class="prod_title line_2" title="<?= Html::encode($prod['name']) ?>"><?= Html::encode($prod['name']) ?></p>
            <div class="des_prod mt-2">
                <span><?= HelperController::priceText($prod['price']) ?></span>
                <?php if ($prod['total_rate'] > 0): ?>
                <div class="flex-center">
                    <img src="/images/icon/star.svg" alt="">
                    <p class="product_star"><?= Html::encode($prod['star']) ?> (<?= (int)$prod['total_rate'] ?>)</p>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </a>
</div>
