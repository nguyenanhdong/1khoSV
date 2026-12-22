<?php

/* Lọc phụ tùng theo model máy; ẩn khi chưa khai báo model tương thích nào */
/* @var $current string|null alias model đang xem */

use yii\helpers\Html;
use yii\helpers\Url;
use backend\models\Product;

$models = Product::compatModels();
if (!$models) {
    return;
}
?>
<div class="model_filter">
    <label for="model_filter">Phụ tùng cho model</label>
    <select id="model_filter" data-go>
        <option value="">Chọn model máy</option>
        <?php foreach ($models as $slug => $name): ?><option value="<?= Url::to(['/product/parts', 'model' => $slug]) ?>" <?= $slug === ($current ?? null) ? 'selected' : '' ?>><?= Html::encode($name) ?></option><?php endforeach; ?>
    </select>
</div>
