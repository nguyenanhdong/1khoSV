<?php

/* @var $this yii\web\View */
/* @var $redirects array */
/* @var $missing array */

use yii\helpers\Html;

$this->title = 'Chuyển hướng & 404';
?>
<div class="am-card" style="padding:16px;margin-bottom:14px">
    <h3 style="font-weight:800;margin-bottom:8px">Chuyển hướng 301</h3>
    <form id="am-redirect-form" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:6px">
        <input class="am-input" name="from" placeholder="Đường dẫn cũ, VD: /san-pham-cu" aria-label="Đường dẫn cũ" style="max-width:300px">
        <input class="am-input" name="to" placeholder="Đường dẫn mới, VD: /san-pham/may-cay" aria-label="Đường dẫn mới" style="max-width:380px">
        <button class="am-btn">Lưu</button>
    </form>
    <div id="am-redirect-error" style="color:#ef4444;font-size:12px;margin-bottom:8px"></div>
    <table class="am-table">
        <thead><tr><th>Từ</th><th>Đến</th><th>Lượt dùng</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($redirects as $r): ?>
            <tr><td><?= Html::encode($r['from_path']) ?></td><td style="word-break:break-all"><?= Html::encode($r['to_url']) ?></td><td><?= (int)$r['hits'] ?></td>
                <td><button class="am-btn am-btn-ghost" data-redirect-del="<?= (int)$r['id'] ?>">Xoá</button></td></tr>
        <?php endforeach; ?>
        <?php if (!$redirects): ?><tr><td colspan="4" style="text-align:center;color:#9ca3af">Chưa có chuyển hướng nào</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
<div class="am-card" style="padding:16px">
    <h3 style="font-weight:800;margin-bottom:8px">Link hỏng khách đã gặp (404)</h3>
    <table class="am-table">
        <thead><tr><th>Đường dẫn</th><th>Số lần</th><th>Lần cuối</th><th>Từ trang</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($missing as $r): ?>
            <tr><td style="word-break:break-all"><?= Html::encode($r['path']) ?></td><td><?= (int)$r['hits'] ?></td><td style="white-space:nowrap"><?= date('H:i d/m/Y', strtotime($r['last_at'])) ?></td>
                <td style="word-break:break-all"><?= Html::encode($r['referer']) ?></td><td><button class="am-btn" data-redirect-from="<?= Html::encode($r['path']) ?>">Chuyển hướng</button></td></tr>
        <?php endforeach; ?>
        <?php if (!$missing): ?><tr><td colspan="5" style="text-align:center;color:#9ca3af">Chưa ghi nhận link hỏng</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
<?php $this->registerJs(<<<'JS'
var $f = $('#am-redirect-form');
$f.on('submit', function (e) {
    e.preventDefault();
    AM.api('redirect.save', { from: $f.find('[name=from]').val(), to: $f.find('[name=to]').val() }).done(function () { location.reload(); })
        .fail(function (err) { err.handled = true; $('#am-redirect-error').text($.map(err.errors || {}, function (m) { return m; }).join(' ') || err.message); });
});
$(document).on('click', '[data-redirect-from]', function () { $f.find('[name=from]').val($(this).data('redirect-from')); $f.find('[name=to]').trigger('focus'); })
    .on('click', '[data-redirect-del]', function () { if (confirm('Xoá chuyển hướng này?')) AM.api('redirect.delete', { id: $(this).data('redirect-del') }).done(function () { location.reload(); }); });
JS
); ?>
