<?php

/* @var $this yii\web\View */
/* @var $orders array đơn cần kho xử lý (+ đơn xong 3 ngày gần nhất) */
/* @var $carriers array nhà xe */

use yii\web\View;
use backend\assets\AgrimacAsset;

$this->registerJsVar('AM_WH', ['orders' => $orders, 'carriers' => $carriers], View::POS_HEAD);
$this->registerJsFile('@web/agrimac/js/am-warehouse.js', ['depends' => AgrimacAsset::class]);
?>
<div class="am-wh">
    <div class="am-wh-head">
        <div id="am-wh-tabs" class="am-wh-tabs"></div>
        <button type="button" class="am-wh-refresh" data-action="wh-refresh" title="Tải lại">🔄</button>
    </div>
    <div id="am-wh-hint" class="am-wh-hint"></div>
    <div id="am-wh-list" class="am-wh-list"></div>
</div>
