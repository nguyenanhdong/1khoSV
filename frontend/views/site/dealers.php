<?php

/* @var $groups array [tỉnh => dealer[]] */
/* @var $provinces string[] */
/* @var $province string */

use yii\helpers\Html;
use yii\helpers\Url;
use yii\widgets\Breadcrumbs;
?>
<div class="container">
    <?= Breadcrumbs::widget(['homeLink' => ['label' => '', 'url' => '/'], 'links' => ['Tìm đại lý']]) ?>
    <section class="page_content">
        <h1>Tìm đại lý 1Kho</h1>
        <?php if (!$provinces): ?>
            <p>Danh sách đại lý đang được cập nhật. Vui lòng <a href="<?= Url::to(['/site/contact']) ?>">liên hệ 1Kho</a> để được hướng dẫn nơi mua gần bạn.</p>
        <?php else: ?>
            <div class="model_filter"><label for="dealer_province">Tỉnh/thành</label>
                <select id="dealer_province" data-go><option value="<?= Url::to(['/site/dealers']) ?>">Tất cả</option>
                    <?php foreach ($provinces as $p): ?><option value="<?= Html::encode(Url::to(['/site/dealers', 'tinh' => $p])) ?>" <?= $p === $province ? 'selected' : '' ?>><?= Html::encode($p) ?></option><?php endforeach; ?></select></div>
            <?php foreach ($groups as $name => $dealers): ?>
                <h2><?= Html::encode($name) ?></h2>
                <div class="card_grid">
                    <?php foreach ($dealers as $d): ?>
                        <div class="info_card"><h3><?= Html::encode($d['name']) ?></h3>
                            <?php if ($d['address']): ?><p><?= Html::encode($d['address']) ?></p><?php endif; ?>
                            <?php if ($d['phone']): ?><p><a href="tel:<?= preg_replace('/[^\d+]/', '', $d['phone']) ?>"><?= Html::encode($d['phone']) ?></a></p><?php endif; ?>
                            <?php if ($d['address']): ?><p><a target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&amp;query=<?= rawurlencode($d['address'] . ', ' . $name) ?>">Xem bản đồ</a></p><?php endif; ?></div>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>
</div>
