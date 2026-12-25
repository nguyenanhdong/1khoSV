<?php

use yii\helpers\Url;
use yii\web\View;
use backend\models\Config;
use frontend\controllers\HelperController;
use yii\widgets\Breadcrumbs;
use yii\helpers\Html;
use frontend\components\Seo;
use frontend\components\SiteInfo;
use common\components\Img;

/* @var $categories array [['name', 'url'], ...] chuyên mục cha → con của sản phẩm */
/* @var $imageAlts string[] alt theo thứ tự ảnh */
/* @var $inStock bool */
/* @var $videos array [[tiêu đề, link]] */
/* @var $documents array [[tiêu đề, link PDF]] */
/* @var $compat array model máy dùng được phụ tùng này */
/* @var $partsSlug string alias model nếu máy này có trang phụ tùng */
/* @var $specs array [[tên, giá trị]] */
/* @var $faq array [[câu hỏi, trả lời]] */
$info = $product['product_info'];
$agent = $product['agent_info'];
$shareUrl = Seo::url(['/product/detail', 'id' => $info['id']]);
$crumbs = [];
if ($agent) {
    $crumbs[] = ['label' => $agent['name'], 'url' => ['/product/shop', 'id' => $agent['id']]];
} elseif ($categories) {
    $crumbs[] = ['label' => $categories[0]['name'], 'url' => $categories[0]['url']];
}
$crumbs[] = $info['name'];
$altOf = function ($i) use ($imageAlts, $info) {
    return trim($imageAlts[$i] ?? '') ?: $info['name'] . ' - ảnh ' . ($i + 1);
};
$fileUrl = function ($url) { return strpos($url, '/') === 0 ? Yii::$app->params['urlDomain'] . $url : $url; };
?>
<div class="container">
    <?php
    echo Breadcrumbs::widget([
        'homeLink' => ['label' => '', 'url' => '/'],
        'links' => $crumbs,
    ]);

    ?>
    <section class="product_info" data-lead-product="<?= (int)$info['id'] ?>" data-lead-name="<?= Html::encode($info['name']) ?>">
        <div class="product_info_group">
            <div class="product_list_img">
                <div class="card-wrapper">
                    <div class="card">
                        <div class="product-imgs">
                            <div class="img-display">
                                <div class="img-showcase">
                                    <?php
                                        if(!empty($product['product_info']['images'])){
                                            foreach(array_values($product['product_info']['images']) as $n => $img){
                                    ?>
                                    <?= Img::tag($img, $altOf($n), ['sizes' => '(max-width: 767px) 100vw, 480px'] + ($n === 0 ? ['loading' => 'eager', 'fetchpriority' => 'high'] : [])) ?>
                                    <?php }} ?>
                                </div>
                            </div>
                            <div class="img-select">
                                    <?php
                                    $i = 0;
                                    if(!empty($product['product_info']['images'])){
                                        foreach($product['product_info']['images'] as $img){
                                            $i++;
                                ?>
                                    <div class="img-item">
                                        <a href="javascript:;" data-id="<?= $i ?>">
                                            <?= Img::tag($img, $altOf($i - 1), ['sizes' => '90px']) ?>
                                        </a>
                                    </div>
                                <?php }} ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="product_info_right">
                <div class="product_description">
                    <div class="d-flex justify-content-between align-items-start" style="gap:12px">
                        <h1><?= Html::encode($info['name']) ?></h1>
                        <button type="button" class="btn_favourite <?= !empty($info['is_favourites']) ? 'active' : '' ?>" data-product="<?= (int)$info['id'] ?>"
                                title="<?= !empty($info['is_favourites']) ? 'Bỏ yêu thích' : 'Thêm vào yêu thích' ?>" aria-pressed="<?= !empty($info['is_favourites']) ? 'true' : 'false' ?>">
                            <img src="/images/icon/<?= !empty($info['is_favourites']) ? 'heart-active' : 'heart-inactive' ?>.svg" alt="Yêu thích">
                        </button>
                    </div>
                    <?php if ($info['total_rating'] > 0 || $info['quantity_sold'] > 0): ?>
                    <div class="product_rating flex-item-center">
                        <div class="rating_list flex-item-center">
                            <?php 
                                if($product['product_info']['star'] > 0) 
                                    for($i = 0; $i < round($product['product_info']['star']);$i++){
                            ?>
                            <img src="/images/icon/star-product.svg" alt="star">
                            <?php } ?>
                        </div>
                        <div class="rating_num flex-center">
                            <?php if ($info['total_rating'] > 0): ?><p><?= $info['star'] ?> (<?= (int)$info['total_rating'] ?>)</p><?php endif; ?>
                            <?php if ($info['total_rating'] > 0 && $info['quantity_sold'] > 0): ?><p>•</p><?php endif; ?>
                            <?php if ($info['quantity_sold'] > 0): ?><p><?= (int)$info['quantity_sold'] ?> Đã bán</p><?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    <div class="product_price flex-item-center">
                        <span class="price_product"><?= HelperController::priceText($info['price']) ?></span>
                        <?php if ($info['percent_discount'] > 0): ?><p>-<?= (int)$info['percent_discount'] ?>%</p><?php endif; ?>
                    </div>
                    <p class="stock_status <?= $inStock ? 'in_stock' : '' ?>"><?= $inStock ? 'Còn hàng' : 'Tạm hết hàng' ?></p>
                </div>
                <?php if(!empty($product['product_info']['classification_group'])){ ?>
                    <div class="product_classification">
                        <?php foreach($product['product_info']['classification_group'] as $row){ ?>
                            <div class="product_choose">
                                <span><?= $row['name'] ?></span>
                                <div class="list_code_product">
                                    <?php foreach($row['childs'] as $child){ ?>
                                        <button dt-class="option_<?= $row['id'] ?>" dt-id="<?= $child['id'] ?>" class="option_product option_<?= $row['id'] ?>"><?= $child['name'] ?></button>
                                    <?php } ?>
                                </div>
                            </div>
                        <?php } ?>
                    </div>
                <?php } ?>
                <div class="product_add_cart">
                    <?php if (!$info['price_contact'] && $inStock): ?>
                    <div class="buy_now">
                        <div class="choose_number flex-center">
                            <button class="update_qty" dt-type="decrease">-</button>
                            <input type="text" class="quantity_product" value="1">
                            <button class="update_qty" dt-type="increase">+</button>
                        </div>
                        <button id="buy_now" dt-type="buynow" class="btn_action flex-center btn_buy_now"><img src="/images/icon/cart-icon.svg" alt="">Mua ngay</button>
                    </div>
                    <div class="add_cart">
                        <button id="add_cart" dt-type="add-cart" class="btn_action bg_blue flex-center"><img src="/images/icon/cart.svg" alt="">Thêm vào giỏ</button>
                    <?php else: ?>
                    <div class="add_cart">
                    <?php endif; ?>
                        <button type="button" class="btn_action bg_blue flex-center" data-lead-open>Nhận báo giá</button>
                    </div>
                    <div class="more_actions">
                        <button type="button" data-lead-open="visit">Đặt lịch xem máy</button>
                        <button type="button" data-compare-add="<?= (int)$info['id'] ?>">+ So sánh</button>
                        <?php if ($partsSlug !== ''): ?><a href="<?= Url::to(['/product/parts', 'model' => $partsSlug]) ?>">Phụ tùng cho máy này</a><?php endif; ?>
                    </div>
                </div>
                <?php if ($categories): ?>
                <div class="category_tag_product">
                    <div class="group_cat_tag">
                        <span>Chuyên mục: </span>
                        <div>
                            <?php foreach ($categories as $cat): ?>
                                <a href="<?= Url::to($cat['url']) ?>"><?= Html::encode($cat['name']) ?></a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <div class="product_share">
            <span>Chia sẻ</span>
            <div>
                <a target="_blank" rel="noopener" title="Chia sẻ Facebook" href="https://www.facebook.com/sharer/sharer.php?u=<?= rawurlencode($shareUrl) ?>"><img src="/images/icon/fb.svg" alt="Facebook"></a>
                <a target="_blank" rel="noopener" title="Chia sẻ Zalo" href="https://sp.zalo.me/share_inline?url=<?= rawurlencode($shareUrl) ?>"><img src="/images/icon/zalo.svg" alt="Zalo"></a>
                <a href="javascript:;" class="js_share" title="Chia sẻ / sao chép liên kết" data-url="<?= Html::encode($shareUrl) ?>" data-title="<?= Html::encode($info['name']) ?>"><img src="/images/icon/social.svg" alt="Chia sẻ"></a>
            </div>
        </div>
    </section>


    <section class="product_description">
        <h2>Mô tả sản phẩm</h2>
        <div class="product_desc_content">
            <?php
            // Mô tả nhập ở CMS là văn bản thuần (textarea): giữ nguyên xuống dòng như lúc nhập.
            // Mô tả cũ soạn bằng trình soạn thảo HTML thì lọc rồi hiển thị như cũ.
            $desc = (string)$product['product_info']['description'];
            echo preg_match('/<[a-z\/][^>]*>/i', $desc)
                ? \frontend\components\HtmlSafe::clean($desc)
                : nl2br(Html::encode(trim($desc)));
            ?>
        </div>
    </section>
    <?php if ($specs): ?>
    <section class="product_description">
        <h2>Thông số kỹ thuật</h2>
        <table class="spec_table"><?php foreach ($specs as [$k, $v]): ?><tr><th><?= Html::encode($k) ?></th><td><?= Html::encode($v) ?></td></tr><?php endforeach; ?></table>
    </section>
    <?php endif; ?>
    <?php if ($compat): ?>
    <section class="product_description">
        <h2>Dùng cho model máy</h2>
        <p class="tag_links"><?php foreach ($compat as $c): ?><a href="<?= Url::to(['/product/parts', 'model' => $c['model_slug']]) ?>"><?= Html::encode($c['model']) ?></a><?php endforeach; ?></p>
    </section>
    <?php endif; ?>
    <?php if ($videos): ?>
    <section class="product_description">
        <h2>Video</h2>
        <div class="card_grid"><?php foreach ($videos as [$title, $url]): ?><figure class="product_video">
            <?php if (preg_match('#(?:watch\?v=|youtu\.be/)([\w-]{11})#', $url, $m)): ?><iframe src="https://www.youtube-nocookie.com/embed/<?= $m[1] ?>" title="<?= Html::encode($title) ?>" loading="lazy" allowfullscreen></iframe>
            <?php else: ?><video controls preload="none" src="<?= Html::encode($fileUrl($url)) ?>"></video><?php endif; ?>
            <figcaption><?= Html::encode($title) ?></figcaption></figure><?php endforeach; ?></div>
    </section>
    <?php endif; ?>
    <?php if ($documents): ?>
    <section class="product_description">
        <h2>Tài liệu</h2>
        <ul><?php foreach ($documents as [$title, $url]): ?><li><a href="<?= Html::encode($fileUrl($url)) ?>" target="_blank" rel="noopener"><?= Html::encode($title) ?> (PDF)</a></li><?php endforeach; ?></ul>
    </section>
    <?php endif; ?>
    <?php if ($faq): ?>
    <section class="product_description product_faq">
        <h2>Câu hỏi thường gặp</h2>
        <?php foreach ($faq as [$q, $a]): ?><details><summary><?= Html::encode($q) ?></summary><p><?= Html::encode($a) ?></p></details><?php endforeach; ?>
    </section>
    <?php endif; ?>
    <?= $this->render('/product/template-comment', ['product' => $product]) ?>
    <?php $suggest = array_filter((array)$product['product_suggest'], function ($row) use ($info) { return (int)$row['id'] !== (int)$info['id']; }); ?>
    <?php if ($suggest) { ?>
        <section class="product_relate">
            <h2>Sản phẩm gợi ý</h2>
            <div class="product_list">
                <?php foreach ($suggest as $row) { echo $this->render('_item', ['prod' => $row]); } ?>
            </div>
        </section>
    <?php } ?>
</div>
<input type="hidden" id="total_classification" value="<?= !empty($product['product_info']['classification_group']) ? count($product['product_info']['classification_group']) : 0 ?>"> 
<input type="hidden" id="product_id" value="<?= $product['product_info']['id'] ?>">  
<input type="hidden" id="classification_id" value="">
<?php $this->registerJsVar('PRODUCT_EVENT', ['currency' => 'VND', 'value' => (int)$info['price'], 'items' => [['item_id' => (string)$info['id'], 'item_name' => $info['name'], 'price' => (int)$info['price'], 'quantity' => 1]]]); ?>
