<?php

/* @var $this yii\web\View */
/* @var $rows array dòng audit_log */
/* @var $q string */
/* @var $page int */
/* @var $pages int */
/* @var $total int */

use yii\helpers\Html;
use yii\helpers\Url;

$this->title = 'Nhật ký thao tác';
$show = function ($v) { return $v === null || $v === '' ? '∅' : (is_scalar($v) ? $v : json_encode($v, JSON_UNESCAPED_UNICODE)); };
?>
<div class="am-card">
    <form method="get" action="<?= Url::to(['/agrimac/audit']) ?>" style="display:flex;gap:8px;margin-bottom:12px">
        <input class="am-input" name="q" value="<?= Html::encode($q) ?>" placeholder="Tìm theo tài khoản, thao tác, mã..." style="max-width:320px">
        <button class="am-btn am-dark-gradient">Tìm</button>
        <span style="align-self:center;color:#6b7280;font-size:12px"><?= number_format($total, 0, ',', '.') ?> thao tác · chỉ xem, không sửa được</span>
    </form>
    <div style="overflow-x:auto">
    <table class="am-table">
        <thead><tr><th>Lúc</th><th>Tài khoản</th><th>Thao tác</th><th>Đối tượng</th><th>Thay đổi (trước → sau)</th><th>IP</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr>
                <td style="white-space:nowrap"><?= date('H:i:s d/m/Y', strtotime($r['created_at'])) ?></td>
                <td><?= Html::encode($r['username'] ?: 'khách') ?></td>
                <td><?= Html::encode($r['action']) ?></td>
                <td><?= Html::encode($r['target']) ?></td>
                <td style="font-size:12px;max-width:520px;word-break:break-word">
                    <?php foreach ((array)json_decode((string)$r['changes'], true) as $c): ?>
                        <?php foreach ($c['sau'] ?? [] as $col => $new): ?>
                            <div><b><?= Html::encode($c['bảng'] . '#' . $c['id'] . ' ' . $col) ?></b>: <?= Html::encode($show($c['trước'][$col] ?? null)) ?> → <?= Html::encode($show($new)) ?></div>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </td>
                <td><?= Html::encode($r['ip']) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="6" style="text-align:center;color:#9ca3af">Chưa có thao tác nào</td></tr><?php endif; ?>
        </tbody>
    </table>
    </div>
    <?php if ($pages > 1): ?>
        <div style="margin-top:12px;display:flex;gap:8px">
            <?php if ($page > 1): ?><a class="am-btn" href="<?= Url::to(['/agrimac/audit', 'q' => $q, 'page' => $page - 1]) ?>">‹ Trước</a><?php endif; ?>
            <span style="align-self:center;font-size:12px">Trang <?= $page ?>/<?= $pages ?></span>
            <?php if ($page < $pages): ?><a class="am-btn" href="<?= Url::to(['/agrimac/audit', 'q' => $q, 'page' => $page + 1]) ?>">Sau ›</a><?php endif; ?>
        </div>
    <?php endif; ?>
</div>
