<?php

use yii\helpers\Url;
use frontend\controllers\HelperController;
use yii\web\View;
use backend\models\Config;
use yii\widgets\Breadcrumbs;
use backend\controllers\CommonController;

?>
<div class="container">
    <?php
    echo Breadcrumbs::widget([
        'homeLink' => ['label' => '', 'url' => '/'],
        'links' => [
            ['label' => 'Quan tâm', 'url' => ['']],
            'Yêu thích',
        ],
    ]);

    ?>

    <section class="voucher">
        <?= $this->render('/layouts/sidebar_info') ?>
        <div class="history_right favourite">
            <?php if(!empty($data)){ ?>
                <h2>Yêu thích</h2>
                <div class="list_favourite">
                    <?php 
                        
                            foreach($data as $row){
                    ?>
                        <div class="group_item_shop d-flex flex-column">
                            <div class="item_shop">
                                <div class="item_shop_left d-flex flex-column">
                                    <div class="desc_item">
                                        <div class="flex-center avatar_pro">
                                            <img src="<?= $row['image'] ?>" alt="">
                                        </div>
                                        <div class="text_desc d-flex flex-column">
                                            <p><?= $row['name'] ?></p>
                                            <div class="flex-item-center">
                                                <strong><?= HelperController::priceText($row['price']) ?></strong>
                                                <?php if ($row['percent_discount'] > 0): ?><span>-<?= (int)$row['percent_discount'] ?>%</span><?php endif; ?>
                                            </div>
                                            <div class="flex-item-center justify-content-between">
                                                <?php if ($row['quantity_sold'] > 0): ?><p>Đã bán <?= (int)$row['quantity_sold'] ?></p><?php endif; ?>
                                                <div class="rating_product flex-item-center">
                                                        <?php
                                                        for ($i = 0; $i < 5; $i++) {
                                                    ?>
                                                        <?php if ($i < $row['star']) { ?>
                                                            <img src="/images/icon/star-active.svg" alt="">
                                                        <?php } else { ?>
                                                            <img src="/images/icon/star-inactive.svg" alt="">
                                                        <?php } ?>
                                                    <?php } ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="item_shop_right d-flex flex-column">
                                    <div class="btn_item">
                                        <div class="action_viewd">
                                            <button type="button" class="btn_favourite btn_favourite_sm active" data-product="<?= (int)$row['id'] ?>" data-remove-card="1" title="Bỏ yêu thích"><img src="/images/icon/heart-active.svg" alt=""></button>
                                            <a target="_blank" href="<?= Url::to(['/product/detail', 'id' => $row['id']]) ?>" class="btn_action btn-blue flex-center">Xem chi tiết</a>
                                            <!-- <button class="btn_action btn-orange flex-center">Mua ngay</button> -->
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php } ?>
                </div>
            <?php }else{ ?>
                <div class="empty_order flex-center">
                    <img src="/images/page/empty.png" alt="">
                    <p>Chưa có sản phẩm nào</p>
                </div>
            <?php } ?>
            <?php if($checkLoadMore){ ?>
                <div class="see_more_product">
                    <button class="btn_load_more see_more_product_favourite">Xem thêm</button>
                </div>
            <?php } ?>
        </div>
    </section>
</div>