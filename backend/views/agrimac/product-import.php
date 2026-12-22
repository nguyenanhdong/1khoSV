<?php

/* @var $this yii\web\View */
/* @var $result array|null ['rows' => [[dòng, mã, tên, trạng thái, lỗi]], 'errors' => int, 'applied' => bool, 'token' => string] */
/* @var $message string */

use yii\helpers\Html;
use yii\helpers\Url;

$this->title = 'Nhập sản phẩm từ file';
?>
<div class="am-card" style="padding:20px">
    <h3 style="font-weight:800;margin-bottom:8px">Nhập sản phẩm từ file CSV</h3>
    <p style="font-size:13px;line-height:1.7">Tải <a href="<?= Url::to(['/agrimac/product-export', 'template' => 1]) ?>">file mẫu</a> hoặc <a href="<?= Url::to(['/agrimac/product-export']) ?>">danh sách hiện tại</a>, sửa bằng Excel rồi lưu dạng CSV UTF-8.<br>
        Có mã sản phẩm: cập nhật. Để trống mã: thêm mới, chưa hiện trên web. Ô để trống khi cập nhật thì giữ giá trị cũ. Tối đa 2.000 dòng.</p>
    <?= Html::beginForm('', 'post', ['enctype' => 'multipart/form-data', 'style' => 'display:flex;gap:8px;margin:12px 0']) ?>
        <input type="file" name="file" accept=".csv,text/csv" required>
        <button class="am-btn">Kiểm tra file</button>
    <?= Html::endForm() ?>
    <?php if ($message !== ''): ?><p style="color:#ef4444;font-weight:700"><?= Html::encode($message) ?></p><?php endif; ?>
    <?php if ($result): ?>
        <p style="font-weight:700;color:<?= $result['errors'] ? '#ef4444' : '#059669' ?>">
            <?= $result['applied'] ? 'Đã ghi ' . count($result['rows']) . ' dòng.' : ($result['errors'] ? $result['errors'] . ' dòng lỗi. Sửa file rồi tải lại, chưa ghi gì.' : 'File hợp lệ, ' . count($result['rows']) . ' dòng. Chưa ghi.') ?></p>
        <?php if (!$result['applied'] && !$result['errors'] && $result['rows']): ?>
            <?= Html::beginForm('', 'post') ?><input type="hidden" name="confirm" value="<?= Html::encode($result['token']) ?>"><button class="am-btn">Ghi <?= count($result['rows']) ?> dòng</button><?= Html::endForm() ?>
        <?php endif; ?>
        <div style="overflow-x:auto;margin-top:12px"><table class="am-table">
            <thead><tr><th>Dòng</th><th>Mã</th><th>Tên</th><th>Kết quả</th></tr></thead><tbody>
            <?php foreach ($result['rows'] as $r): ?>
                <tr><td><?= $r['line'] ?></td><td><?= Html::encode($r['code']) ?></td><td><?= Html::encode($r['name']) ?></td>
                    <td style="color:<?= $r['error'] ? '#ef4444' : '#059669' ?>"><?= Html::encode($r['error'] ?: ($r['code'] !== '' ? 'Cập nhật' : 'Thêm mới')) ?></td></tr>
            <?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
</div>
