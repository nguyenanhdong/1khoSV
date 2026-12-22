<?php

/* @var $this \yii\web\View */
/* @var $content string */

use yii\helpers\Html;
use yii\bootstrap\Nav;
use yii\bootstrap\NavBar;
use yii\widgets\Breadcrumbs;
use frontend\assets\AppAsset;
use yii\helpers\Url;
use backend\models\Category;
use backend\models\Config;

AppAsset::register($this);
\frontend\components\Seo::finish($this);

?>
<?php $this->beginPage() ?>
<!DOCTYPE html>
<html lang="vi">
    <head>  
        <meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
        <?php /* Gộp từ các file trong frontend/web/css bằng `php yii web-release/css`; sửa file gốc rồi chạy lại lệnh */ ?>
        <link rel="stylesheet" href="/css/app.min.css?v=<?= @filemtime(Yii::getAlias('@webroot/css/app.min.css')) ?>">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700&amp;display=swap" media="print" onload="this.media='all'">
        <meta http-equiv="X-UA-Compatible" content="IE=edge" />
        <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1" />
        <link rel="icon" href="/favicon.ico" sizes="32x32">
        <link rel="icon" type="image/svg+xml" href="/images/icon/k.svg">
        <meta property="og:locale" content="vi_VN" />
        
        <?php /* không defer: các script của Yii (yii.js, ActiveForm) chèn cuối body chạy ngay và cần jQuery sẵn */ ?>
        <script src="/js/jquery.min.js"></script>
        <script src="/js/bootstrap.min.js" defer></script>
        <script src="/js/sweetalert2.js" defer></script>
        <script src="/js/slick.min.js" defer></script>
        <script src="/js/toastr/toastr.min.js" defer></script>
        <script src="/js/script.js?v=<?= @filemtime(Yii::getAlias('@webroot/js/script.js')) ?>" defer></script>
        <script src="/js/lead.js?v=<?= @filemtime(Yii::getAlias('@webroot/js/lead.js')) ?>" defer></script>
        <script src="/js/search.js?v=<?= @filemtime(Yii::getAlias('@webroot/js/search.js')) ?>" defer></script>

        <script>
            (function (html) {
                html.className = html.className.replace(/\bno-js\b/, "js");
            })(document.documentElement);
        </script>

        <title><?= Html::encode($this->title) ?></title>
        <?php $this->
        head() ?>

        <!--Start of Tawk.to Script New-->
            <!-- <script type="text/javascript">
            var Tawk_API=Tawk_API||{}, Tawk_LoadStart=new Date();
            (function(){
            var s1=document.createElement("script"),s0=document.getElementsByTagName("script")[0];
            s1.async=true;
            s1.src='https://embed.tawk.to/63fa203531ebfa0fe7ef489d/1gq4grko2';
            s1.charset='UTF-8';
            s1.setAttribute('crossorigin','*');
            s0.parentNode.insertBefore(s1,s0);
            })();
            </script> -->
        <!--End of Tawk.to Script-->

        <!-- Messenger Chat Plugin Code --> 
        <!-- <div id="fb-root"></div> <div id="fb-customer-chat" class="fb-customerchat"></div> <script> var chatbox = document.getElementById('fb-customer-chat'); chatbox.setAttribute("page_id", "PAGE-ID"); chatbox.setAttribute("attribution", "biz_inbox"); </script> <script> window.fbAsyncInit = function() { FB.init({ xfbml : true, version : 'API-VERSION' }); }; (function(d, s, id) { var js, fjs = d.getElementsByTagName(s)[0]; if (d.getElementById(id)) return; js = d.createElement(s); js.id = id; js.src = 'https://connect.facebook.net/en_US/sdk/xfbml.customerchat.js'; fjs.parentNode.insertBefore(js, fjs); }(document, 'script', 'facebook-jssdk')); </script>  -->
            
        <?php /* Google Analytics chỉ tải sau khi khách đồng ý cookie (xem /js/consent.js) */ ?>
        <script src="/js/consent.js?v=<?= @filemtime(Yii::getAlias('@webroot/js/consent.js')) ?>" data-ga="G-GNSZR91JYF" defer></script>

        <!-- google console -->
        <meta name="google-site-verification" content="FVlFTqz1IswBaovc_sbB6PEvICkpGxmt35msFsDpvNw" />
        <?php $this->registerCsrfMetaTags() ?>
    </head>
    <?php $this->beginBody() ?>
        <?= $this->render('header') ?>
        <div id="main_content">
            <?= $content ?>
        </div>
        <?= $this->render('footer') ?>
        <?= $this->render('_lead') ?>
        <div id="cookie_consent" class="cookie_consent" role="dialog" aria-label="Tuỳ chọn cookie" hidden>
            <p>1Kho dùng cookie cần thiết để đăng nhập và giữ giỏ hàng. Nếu bạn đồng ý, chúng tôi dùng thêm cookie thống kê (Google Analytics) để cải thiện trang web.
                <a href="<?= Url::to(['/site/page', 'slug' => 'chinh-sach-bao-mat']) ?>">Chính sách bảo mật</a></p>
            <div>
                <button type="button" data-consent="denied">Chỉ cookie cần thiết</button>
                <button type="button" data-consent="granted" class="primary">Đồng ý</button>
            </div>
        </div>
        <?php // Khách chưa có phiên thì không mở phiên, để trang công khai lưu đệm được
        $flashes = !Yii::$app->session->hasSessionId && !Yii::$app->session->isActive ? [] : array_filter(['success' => Yii::$app->session->getFlash('success'), 'error' => Yii::$app->session->getFlash('error')]); ?>
        <?php if ($flashes): ?>
        <script>
            window.addEventListener('load', function () {
                <?php foreach ($flashes as $type => $msg): ?>
                if (window.toastr) toastr[<?= json_encode($type) ?>](<?= json_encode(is_array($msg) ? implode(' ', $msg) : (string)$msg) ?>);
                <?php endforeach; ?>
            });
        </script>
        <?php endif; ?>
    <?php $this->endBody() ?>
</html>
<?php $this->endPage() ?>
