<?php

/* Nút liên hệ nổi + form "Nhận báo giá" dùng chung mọi trang */

use yii\helpers\Html;
use yii\helpers\Url;
use common\models\Province;
use frontend\components\SiteInfo;

$zalo = preg_match('#^https?://#i', SiteInfo::get('zalo')) ? SiteInfo::get('zalo')
    : (preg_match('/^0\d{9,10}$/', preg_replace('/\D/', '', SiteInfo::get('zalo'))) ? 'https://zalo.me/' . preg_replace('/\D/', '', SiteInfo::get('zalo')) : '');
?>
<div class="float_contact">
    <?php if ($zalo !== ''): ?><a href="<?= Html::encode($zalo) ?>" target="_blank" rel="noopener" aria-label="Nhắn Zalo"><img src="/images/icon/zalo.svg" alt="" width="26" height="26"></a><?php endif; ?>
    <?php if (SiteInfo::phone() !== ''): ?><a href="<?= SiteInfo::tel() ?>" aria-label="Gọi <?= Html::encode(SiteInfo::phone()) ?>"><img src="/images/icon/phone.svg" alt="" width="22" height="22"></a><?php endif; ?>
    <button type="button" data-lead-open>Nhận báo giá</button>
</div>
<div class="lead_modal" id="lead_modal" role="dialog" aria-modal="true" aria-labelledby="lead_title" hidden>
    <form class="lead_box" id="lead_form" action="<?= Url::to(['/lead/create']) ?>" novalidate>
        <button type="button" class="lead_close" data-lead-close aria-label="Đóng">×</button>
        <h2 id="lead_title">Nhận báo giá</h2>
        <p class="lead_product" hidden></p>
        <input type="hidden" name="product_id" value="">
        <input type="hidden" name="intent" value="">
        <label>Họ tên *<input name="name" maxlength="100" autocomplete="name"></label>
        <label>Số điện thoại *<input name="phone" type="tel" maxlength="20" autocomplete="tel"></label>
        <label>Tỉnh/thành<select name="province"><option value="">Chọn tỉnh/thành</option>
            <?php foreach (Province::getProvince() as $p): ?><option><?= Html::encode($p) ?></option><?php endforeach; ?></select></label>
        <label class="lead_visit" hidden>Ngày muốn xem máy *<input name="visit_date" type="date"></label>
        <label>Bạn cần tư vấn gì?<textarea name="note" maxlength="1000" rows="3"></textarea></label>
        <div class="lead_hp" aria-hidden="true"><label>Website<input name="website" tabindex="-1" autocomplete="off"></label></div>
        <label class="lead_consent"><input type="checkbox" name="consent" value="1"> <span>Tôi đồng ý để 1Kho dùng thông tin này để gọi tư vấn, theo <a href="<?= Url::to(['/site/page', 'slug' => 'chinh-sach-bao-mat']) ?>" target="_blank">Chính sách bảo mật</a>.</span></label>
        <p class="form_error" role="alert" hidden></p>
        <button type="submit" class="btn_action bg_blue">Gửi yêu cầu</button>
    </form>
</div>
