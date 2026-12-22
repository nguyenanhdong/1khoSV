<?php

/* @var $serial string */
/* @var $row array|null name, status, activated_at, expires_at */
/* @var $error string */
/* @var $done string */

use yii\helpers\Html;
use yii\helpers\Url;
use yii\widgets\Breadcrumbs;

$day = function ($v) { return $v ? date('d/m/Y', strtotime($v)) : '—'; };
if ($row) {
    $expired = $row['expires_at'] && date('Y-m-d', strtotime($row['expires_at'])) < date('Y-m-d');
    $state = !$row['activated_at'] ? 'Chưa kích hoạt' : ($expired ? 'Hết hạn bảo hành' : 'Còn bảo hành');
}
?>
<div class="container">
    <?= Breadcrumbs::widget(['homeLink' => ['label' => '', 'url' => '/'], 'links' => ['Tra cứu bảo hành']]) ?>
    <section class="section_text page_content">
        <h1>Tra cứu bảo hành</h1>
        <p>Nhập số serial in trên tem QR dán ở máy.</p>
        <?= Html::beginForm(['/warranty/index'], 'post', ['class' => 'warranty_form']) ?>
            <label for="serial">Số serial</label>
            <input id="serial" name="serial" value="<?= Html::encode($serial) ?>" maxlength="40" placeholder="SP00123-AB12" autocomplete="off" required>
            <button type="submit" class="btn_action bg_blue">Tra cứu</button>
        <?= Html::endForm() ?>
        <?php if ($error !== ''): ?><p class="form_error" role="alert"><?= Html::encode($error) ?></p><?php endif; ?>
        <?php if ($row): ?>
            <table class="spec_table">
                <tr><th>Sản phẩm</th><td><?= Html::encode($row['name']) ?></td></tr>
                <tr><th>Tình trạng</th><td><strong><?= $state ?></strong></td></tr>
                <tr><th>Ngày kích hoạt</th><td><?= $day($row['activated_at']) ?></td></tr>
                <tr><th>Ngày hết hạn</th><td><?= $day($row['expires_at']) ?></td></tr>
            </table>
            <?php if ($done !== ''): ?><p role="status"><strong><?= Html::encode($done) ?></strong></p><?php endif; ?>
            <?php if ($row['activated_at'] && !$row['reviewed']): ?>
                <h2>Đánh giá máy</h2>
                <?= Html::beginForm(['/warranty/index'], 'post', ['class' => 'review_form']) ?>
                    <input type="hidden" name="serial" value="<?= Html::encode($serial) ?>">
                    <label>Số sao<select name="rating" required><option value="">Chọn</option><?php for ($i = 5; $i > 0; $i--): ?><option value="<?= $i ?>"><?= $i ?> sao</option><?php endfor; ?></select></label>
                    <label>Tên hiển thị<input name="name" maxlength="100" required></label>
                    <label>Nội dung<textarea name="content" maxlength="400" rows="3" required></textarea></label>
                    <p class="color-gray">Tên và nội dung sẽ hiện công khai ở trang sản phẩm sau khi được duyệt.</p>
                    <button type="submit" class="btn_action bg_blue">Gửi đánh giá</button>
                <?= Html::endForm() ?>
            <?php endif; ?>
            <?php if (!$row['activated_at']): ?><p>Quét mã QR trên tem để kích hoạt bảo hành.</p><?php endif; ?>
        <?php endif; ?>
        <p>Xem <a href="<?= Url::to(['/site/page', 'slug' => 'chinh-sach-bao-hanh']) ?>">Chính sách bảo hành</a> hoặc <a href="<?= Url::to(['/site/contact']) ?>">liên hệ 1Kho</a> khi cần hỗ trợ.</p>
    </section>
</div>
