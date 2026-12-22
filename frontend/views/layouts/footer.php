<?php

use yii\helpers\Html;
use yii\helpers\Url;
use frontend\components\SiteInfo;
use frontend\controllers\SiteController;

$pageLink = function ($slug, $label) {
    return SiteController::pageContent($slug) !== ''
        ? '<li><a href="' . Url::to(['/site/page', 'slug' => $slug]) . '">' . $label . '</a></li>'
        : '';
};
$email = SiteInfo::get('email');
$phone = SiteInfo::phone();
$appAndroid = SiteInfo::get('app_android');
$appIos = SiteInfo::get('app_ios');
?>
<div id="footer">
    <div class="container">
        <div class="footer_gr">
            <div class="footer_item">
                <a href="<?= Url::home() ?>">
                    <img class="logo" src="/images/icon/logo.svg" alt="1Kho">
                </a>
                <h4>Liên hệ</h4>
                <?php if ($email !== ''): ?>
                <div>
                    <img src="/images/icon/email.svg" alt="">
                    <a href="mailto:<?= Html::encode($email) ?>">Email <br> <?= Html::encode($email) ?></a>
                </div>
                <?php endif; ?>
                <?php if ($phone !== ''): ?>
                <div>
                    <img src="/images/icon/phone.svg" alt="">
                    <a href="<?= SiteInfo::tel() ?>">Tổng đài hỗ trợ <br> <?= Html::encode($phone) ?></a>
                </div>
                <?php endif; ?>
                <?php if ($appAndroid !== '' || $appIos !== ''): ?>
                    <h4>Tải ứng dụng</h4>
                    <a href="<?= Html::encode($appAndroid ?: $appIos) ?>" target="_blank" rel="noopener">
                        <img class="download_app w-100" src="/images/icon/down-app.png" alt="Tải ứng dụng 1Kho">
                    </a>
                <?php endif; ?>
            </div>
            <div class="footer_item">
                <h2>CHĂM SÓC KHÁCH HÀNG</h2>
                <ul>
                    <?= $pageLink('huong-dan-mua-hang', 'Hướng Dẫn Mua Hàng') ?>
                    <?= $pageLink('thanh-toan', 'Thanh Toán') ?>
                    <?= $pageLink('van-chuyen', 'Vận Chuyển') ?>
                    <?= $pageLink('chinh-sach-doi-tra', 'Trả Hàng &amp; Hoàn Tiền') ?>
                    <?= $pageLink('chinh-sach-bao-hanh', 'Chính Sách Bảo Hành') ?>
                    <li><a href="<?= Url::to(['/warranty/index']) ?>">Tra Cứu Bảo Hành</a></li>
                    <li><a href="<?= Url::to(['/site/dealers']) ?>">Tìm Đại Lý</a></li>
                    <?php if (\frontend\controllers\ArticleController::exists()): ?><li><a href="<?= Url::to(['/article/index']) ?>">Bài Hướng Dẫn</a></li><?php endif; ?>
                    <li><a href="<?= Url::to(['/site/contact']) ?>">Liên Hệ</a></li>
                </ul>
            </div>
            <div class="footer_item">
                <h2>VỀ 1KHO</h2>
                <ul>
                    <?= $pageLink('gioi-thieu', 'Giới Thiệu 1Kho') ?>
                    <?= $pageLink('tuyen-dung', 'Tuyển Dụng') ?>
                    <?= $pageLink('dieu-khoan', 'Điều Khoản') ?>
                    <?= $pageLink('chinh-sach-bao-mat', 'Chính Sách Bảo Mật') ?>
                </ul>
            </div>
        </div>
        <div class="footer_bottom">
            <p><?= implode(' · ', array_filter([
                Html::encode(SiteInfo::get('name', '1Kho')),
                SiteInfo::get('tax_code') !== '' ? 'MST: ' . Html::encode(SiteInfo::get('tax_code')) : '',
                Html::encode(SiteInfo::get('address')),
                SiteInfo::get('working_hours') !== '' ? 'Giờ làm việc: ' . Html::encode(SiteInfo::get('working_hours')) : '',
            ])) ?></p>
            <p>
                <?php foreach (['facebook' => 'Facebook', 'shopee' => 'Shopee', 'bct_url' => 'Đã thông báo Bộ Công Thương'] as $key => $label): ?>
                    <?php if (preg_match('#^https?://#i', SiteInfo::get($key))): ?><a href="<?= Html::encode(SiteInfo::get($key)) ?>" target="_blank" rel="noopener"><?= $label ?></a> · <?php endif; ?>
                <?php endforeach; ?>
                <a href="#" data-consent-open>Tuỳ chọn cookie</a>
            </p>
            <p>© <?= date('Y') ?> <?= Html::encode(SiteInfo::get('name', '1Kho')) ?>. All rights reserved.</p>
        </div>
    </div>
</div>
