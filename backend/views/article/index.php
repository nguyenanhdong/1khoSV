<?php

/* @var $rows backend\models\Article[] */

use yii\helpers\Html;
use yii\helpers\Url;

$this->title = 'Bài hướng dẫn';
$this->params['breadcrumbs'][] = $this->title;
$this->params['breadcrumbs']['description_page'] = 'Hiển thị ở /bai-viet trên web';
?>
<div class="card mb-g">
    <div class="card-body table-responsive">
        <a class="btn btn-primary mb-3" href="<?= Url::to(['update']) ?>">Thêm bài</a>
        <table class="table">
            <thead><tr><th>Tiêu đề</th><th>Trạng thái</th><th>Cập nhật</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr><td><?= Html::encode($r->title) ?><br><small class="text-muted">/bai-viet/<?= Html::encode($r->slug) ?></small></td>
                    <td><?= $r->status ? '<span class="badge badge-success">Đang đăng</span>' : '<span class="badge badge-warning">Nháp</span>' ?></td>
                    <td><?= date('d/m/Y H:i', strtotime($r->updated_at)) ?></td>
                    <td class="text-right">
                        <?php if ($r->status): ?><a class="btn btn-sm btn-default" target="_blank" rel="noopener" href="<?= Html::encode(rtrim(Yii::$app->params['frontendUrl'], '/') . '/bai-viet/' . $r->slug) ?>">Xem</a><?php endif; ?>
                        <a class="btn btn-sm btn-primary" href="<?= Url::to(['update', 'id' => $r->id]) ?>">Sửa</a></td></tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="4" class="text-center text-muted">Chưa có bài nào. Menu "Bài hướng dẫn" trên web tự hiện khi có bài đăng.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
