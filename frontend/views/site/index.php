<?php

use yii\helpers\Url;
use yii\helpers\Html;
use yii\web\View;
use backend\models\Config;
use common\components\Img;
use backend\controllers\CommonController;
use frontend\controllers\HelperController;

?>

<div class="container">
    <h1 class="home_title"><?= Html::encode($heading) ?></h1>
    <section class="banner">
        <div class="banner_index">
            <?php 
                if(!empty($dataHome['banner'])){
                    foreach(array_values($dataHome['banner']) as $n => $row){
            ?>
            <div class="banner_item">
                <a href="<?= Html::encode($row['link'] ?: (!empty($row['category_id']) ? Url::to(['category/index', 'cate_parent_id' => $row['category_id']]) : Url::to(['/product/search']))) ?>">
                    <?= Img::tag($row['image'], $row['alt'] ?: $row['name'], ['sizes' => '(max-width: 1200px) 100vw, 1140px'] + ($n === 0 ? ['loading' => 'eager', 'fetchpriority' => 'high'] : [])) ?>
                </a>
            </div>
            <?php }} ?>
        </div>
    </section>
    <section class="cat_list_index">
        <div class="cat_list_index_title d-flex d-lg-none">
            <p>Danh mục sản phẩm</p>
            <a href="<?= Url::to(['/product/search']) ?>">Tất cả <i class="fal fa-long-arrow-right"></i></a>
        </div>
        <div class="cat_list_group">
            <?php 
                if(!empty($dataHome['category'])){
                 foreach($dataHome['category'] as $row){
            ?>
                <a href="<?= Url::to(['/category/index', 'cate_parent_id' => $row['id']]) ?>" class="cat_list_item">
                    <div class="flex-center">
                        <?= Img::tag($row['image'], $row['name'], ['sizes' => '120px']) ?>
                    </div>
                    <p><?= Html::encode($row['name']) ?></p>
                </a>
            <?php }} ?>
        </div>
    </section>

    <?php if (!empty($dataHome['productSale'])): ?>
    <section class="sale_index">
        <h2>Săn sale cùng 1KHO</h2>
        <div class="sale_list slide_sale slick_global">
            <?php 
                if(!empty($dataHome['productSale'])){
                    foreach($dataHome['productSale'] as $row){
            ?>
                <div class="sale_list_item">
                    <a href="<?= Url::to(['/product/detail', 'id' => $row['id']]) ?>">
                        <span class="num_sale">-<?= $row['percent_discount'] ?>%</span>
                        <div class="flex-center flex-column">
                            <?= Img::tag($row['image'], $row['name'], ['class' => 'sale_prod_avatar', 'sizes' => '220px']) ?>
                            <p class="title_prod line_2" title="<?= $row['name'] ?>"><?= $row['name'] ?></p>
                        </div>
                        <div class="sale_text">
                            <div>
                                <p><?= HelperController::priceText($row['price']) ?></p>
                                <span><?= $row['price_old'] ? HelperController::formatPrice($row['price_old']) : '' ?></span>
                            </div>
                            <p>Kết thúc sau <strong><?= $row['date_sale_remain'] ?> ngày</strong></p>
                            <p>Chỉ còn <strong><?= $row['quantity_in_stock'] ?> sản phẩm</strong></p>
                        </div>
                    </a>
                </div>
            <?php }} ?>
        </div>
        <div class="sale_see_more flex-center">
            <a target="_blank" href="<?= Url::to(['/category/index-sale']) ?>">Xem tất cả</a>
        </div>
    </section>
    <?php endif; ?>

    <?php 
        if(!empty($dataHome['categoryProduct'])){
            foreach($dataHome['categoryProduct'] as $row){
    ?>
        <section class="list_product">
            <div class="product_top_title">
                <h2><?= $row['name'] ?></h2>
                <a href="<?= Url::to(['category/index', 'cate_parent_id' => $row['id']]) ?>">Tất cả <i class="far fa-angle-right"></i></a>
            </div>
            <div class="list_product_cat">
                <?php 
                    if($row['cate_child']){ 
                        $i = 0;
                        foreach($row['cate_child'] as $catChild){
                            $i++;
                            if($i <= 6){
                ?>
                    <a class="category_child" cat-id="<?= $catChild['id'] ?>" href="javascript:;">
                        <?= Img::tag($catChild['image'], $catChild['name'], ['sizes' => '120px']) ?>
                        <p class="line_2 text-center"><?= $catChild['name'] ?></p>
                    </a>
                <?php }}} ?>
            </div>
            <div class="product_list product_slide slick_global">
                <?php 
                    if(!empty($row['product'])){
                        foreach($row['product'] as $prod){
                ?> 
                    <?= $this->render('/product/_item', ['prod' => $prod]) ?>
                <?php }} ?>
            </div>
        </section>
    <?php }} ?>
</div>