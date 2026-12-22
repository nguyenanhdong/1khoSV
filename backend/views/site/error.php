<?php

/* @var $this yii\web\View */
/* @var $name string */
/* @var $message string */

use yii\helpers\Html;

$this->title = $name;
?>
<div style="padding:24px;text-align:center">
    <h1 style="font-size:20px;font-weight:800;margin-bottom:8px">Không thực hiện được</h1>
    <p><?= nl2br(Html::encode($message)) ?></p>
    <p style="margin-top:14px"><a href="/">Về trang chủ CMS</a></p>
</div>
