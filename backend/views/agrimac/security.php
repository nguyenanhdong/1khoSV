<?php

/* @var $this yii\web\View */
/* @var $enabled bool */
/* @var $secret string khoá mới đang chờ xác nhận */
/* @var $error string */

use yii\helpers\Html;

$this->title = 'Bảo mật tài khoản';
?>
<div class="am-card" style="max-width:560px;padding:20px">
    <h3 style="font-weight:800;margin-bottom:8px">Xác thực hai lớp</h3>
    <?php if ($enabled): ?>
        <p style="color:#059669;font-weight:700">Đang bật. Mỗi lần đăng nhập cần thêm mã 6 số.</p>
        <p style="font-size:13px;margin:8px 0">Để tắt, nhập mã 6 số hiện tại trong ứng dụng xác thực.</p>
    <?php else: ?>
        <ol style="font-size:13px;line-height:1.8;padding-left:18px">
            <li>Cài Google Authenticator hoặc Microsoft Authenticator trên điện thoại.</li>
            <li>Chọn "Nhập khoá thiết lập", tên tài khoản <b>1Kho CMS</b>, loại "Dựa trên thời gian", khoá:
                <div style="font-family:monospace;font-size:15px;background:#f1f5f9;padding:8px;border-radius:6px;word-break:break-all"><?= Html::encode(chunk_split($secret, 4, ' ')) ?></div></li>
            <li>Nhập mã 6 số ứng dụng hiển thị để bật.</li>
        </ol>
    <?php endif; ?>
    <?= Html::beginForm('', 'post', ['style' => 'display:flex;gap:8px;margin-top:12px']) ?>
        <input class="am-input" name="code" inputmode="numeric" maxlength="7" autocomplete="one-time-code" placeholder="Mã 6 số" required style="max-width:160px">
        <button class="am-btn"><?= $enabled ? 'Tắt xác thực hai lớp' : 'Bật xác thực hai lớp' ?></button>
    <?= Html::endForm() ?>
    <?php if ($error !== ''): ?><p style="color:#ef4444;font-size:13px;margin-top:8px"><?= Html::encode($error) ?></p><?php endif; ?>
</div>

<div class="am-card" style="max-width:560px;padding:20px;margin-top:14px">
    <h3 style="font-weight:800;margin-bottom:8px">Đổi mật khẩu</h3>
    <?php foreach (['pwd-ok' => '#059669', 'pwd-error' => '#ef4444'] as $k => $color): if (Yii::$app->session->hasFlash($k)): ?>
        <p style="color:<?= $color ?>;font-size:13px;margin-bottom:8px"><?= Html::encode(Yii::$app->session->getFlash($k)) ?></p>
    <?php endif; endforeach; ?>
    <?= Html::beginForm(['/agrimac/password'], 'post', ['style' => 'display:grid;gap:8px;max-width:320px']) ?>
        <input class="am-input" type="password" name="old" autocomplete="current-password" placeholder="Mật khẩu hiện tại" aria-label="Mật khẩu hiện tại" required>
        <input class="am-input" type="password" name="new" autocomplete="new-password" minlength="10" placeholder="Mật khẩu mới (từ 10 ký tự, có chữ và số)" aria-label="Mật khẩu mới" required>
        <input class="am-input" type="password" name="repeat" autocomplete="new-password" minlength="10" placeholder="Nhập lại mật khẩu mới" aria-label="Nhập lại mật khẩu mới" required>
        <button class="am-btn">Đổi mật khẩu</button>
    <?= Html::endForm() ?>
    <p style="font-size:12px;color:#6b7280;margin-top:8px">Tài khoản CEO / Quản lý phải đổi mật khẩu mỗi <?= \backend\components\AgrimacAuth::PASSWORD_DAYS ?> ngày.</p>
</div>
