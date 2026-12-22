<?php

/* @var $this yii\web\View */
/* @var $rows array */
/* @var $state int */

use yii\helpers\Html;
use yii\helpers\Url;
use backend\models\Order;

$this->title = 'Duyệt đánh giá';
?>
<div class="am-card" style="padding:16px">
    <div style="display:flex;gap:8px;margin-bottom:12px">
        <?php foreach ([0 => 'Chờ duyệt', 1 => 'Đã duyệt', 2 => 'Từ chối'] as $k => $label): ?>
            <a class="am-btn <?= $k === $state ? '' : 'am-btn-ghost' ?>" style="text-decoration:none" href="<?= Url::to(['/agrimac/reviews', 'state' => $k]) ?>"><?= $label ?></a>
        <?php endforeach; ?>
    </div>
    <div style="overflow-x:auto">
    <table class="am-table">
        <thead><tr><th>Ngày</th><th>Khách</th><th>Sản phẩm</th><th>Điểm</th><th>Nội dung</th><th>Căn cứ</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr>
                <td style="white-space:nowrap"><?= date('d/m/Y', strtotime($r['create_at'])) ?></td>
                <td><?= Html::encode($r['customer']) ?></td>
                <td><?= Html::encode($r['product']) ?></td>
                <td><?= (float)$r['rating_point'] ?>/5</td>
                <td style="max-width:420px;word-break:break-word"><?= Html::encode($r['content']) ?></td>
                <td><?= $r['serial'] ? 'Serial ' . Html::encode($r['serial']) : ((int)$r['order_status'] === Order::STATUS_PURCHASED ? 'Đơn hoàn thành #' . (int)$r['order_id'] : '<b style="color:#ef4444">Đơn chưa hoàn thành, sẽ không hiện</b>') ?></td>
                <td style="white-space:nowrap">
                    <?php if ($state !== 1): ?><button class="am-btn" data-review="<?= (int)$r['id'] ?>" data-state="1">Duyệt</button><?php endif; ?>
                    <?php if ($state !== 2): ?><button class="am-btn am-btn-ghost" data-review="<?= (int)$r['id'] ?>" data-state="2">Từ chối</button><?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="7" style="text-align:center;color:#9ca3af">Không có đánh giá nào</td></tr><?php endif; ?>
        </tbody>
    </table>
    </div>
</div>
<?php $this->registerJs("$(document).on('click','[data-review]',function(){var b=$(this).prop('disabled',true);AM.api('review.approve',{id:b.data('review'),state:b.data('state')}).done(function(){b.closest('tr').remove();}).fail(function(){b.prop('disabled',false);});});"); ?>
