<?php

/* @var $this \yii\web\View */
/* @var $content string */

use yii\helpers\Html;
use yii\web\View;
use backend\assets\AgrimacAsset;
use backend\components\AgrimacData as D;
use backend\components\AgrimacRepo as R;

AgrimacAsset::register($this);

$role     = $this->params['amRole'];
$page     = $this->params['amPage'];
$roleInfo = D::ROLES[$role];
$current  = D::MENU[$page] ?? D::MENU['dashboard'];

$this->registerJsVar('AM_DATA', R::clientConfig($role), View::POS_HEAD);
?>
<?php $this->beginPage() ?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>1Kho CMS — <?= Html::encode($current['label']) ?></title>
    <?php $this->head() ?>
</head>
<body class="am-body am-role-<?= Html::encode($role) ?><?= D::canSeePrice($role) ? '' : ' am-no-price' ?>">
<?php $this->beginBody() ?>
<div class="am-app">
    <?= $this->render('agrimac/_sidebar', ['role' => $role, 'page' => $page, 'legacy' => null, 'canSwitch' => !empty($this->params['amCanSwitchRole'])]) ?>

    <div class="am-nav-backdrop"></div>

    <div class="am-main">
        <header class="am-topbar">
            <button type="button" class="am-nav-toggle" data-action="nav-toggle" aria-label="Menu">☰</button>
            <div class="am-topbar-title"><?= $current['icon'] . ' ' . Html::encode($current['label']) ?></div>
            <div class="am-topbar-right">
                <span class="am-pill am-pill-month" style="background:#fef3c7;color:#b45309"><?= 'Tháng ' . date('n/Y') ?></span>
                <span class="am-pill" style="background:<?= $roleInfo['color'] ?>22;color:<?= $roleInfo['color'] ?>"><?= $roleInfo['icon'] . ' ' . Html::encode($roleInfo['label']) ?></span>
            </div>
        </header>
        <main class="am-content">
            <?php $stuck = in_array($page, ['dashboard', 'orders', 'warehouse', 'assembly'], true) ? R::stuckOrders($role) : []; ?>
            <?php if ($stuck): ?>
                <details class="am-card" style="padding:10px 14px;margin-bottom:12px;background:#fffbeb;border:1px solid #fde68a;font-size:13px">
                    <summary style="cursor:pointer;font-weight:700;color:#b45309">⏰ <?= count($stuck) ?> đơn chờ quá <?= D::STUCK_DAYS ?> ngày<?= $role === 'admin' ? '' : ' ở bước của bạn' ?></summary>
                    <?php foreach (array_slice($stuck, 0, 30) as $o): ?><div style="margin-top:4px"><b><?= Html::encode($o['code']) ?></b> · <?= Html::encode($o['status']) ?> · <?= $o['days'] ?> ngày</div><?php endforeach; ?>
                </details>
            <?php endif; ?>
            <?= $content ?>
        </main>
    </div>
</div>
<?php $this->endBody() ?>
</body>
</html>
<?php $this->endPage() ?>
