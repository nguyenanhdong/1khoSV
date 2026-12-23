<?php

use yii\helpers\Url;
use yii\web\View;
use backend\models\Config;
use yii\widgets\Breadcrumbs;
use backend\controllers\CommonController;

?>
<?php // Trang này là menu tài khoản cho điện thoại; màn hình rộng mở thẳng Thông tin cá nhân
$this->registerJs("if (window.innerWidth >= 992) location.replace('/info/acc-info');", View::POS_HEAD); ?>
<div class="container">
    <section class="voucher profile_group">
        <?= $this->render('/layouts/sidebar_info') ?>
    </section>
</div>