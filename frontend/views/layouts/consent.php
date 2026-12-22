<?php

use yii\helpers\Url;

?>
<label class="data_consent">
    <input type="checkbox" name="consent" value="1" required>
    <span>Tôi đồng ý cho 1Kho xử lý họ tên, số điện thoại, địa chỉ của tôi để quản lý tài khoản và giao hàng theo
    <a href="<?= Url::to(['/site/page', 'slug' => 'chinh-sach-bao-mat']) ?>" target="_blank">Chính sách bảo mật</a>.</span>
</label>
