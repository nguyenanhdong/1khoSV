<?php
// Máy lập trình: tạo file trống common/config/debug.flag để xem lỗi chi tiết. Máy chủ thật không có file này.
defined('YII_DEBUG') or define('YII_DEBUG', is_file(__DIR__ . '/../../common/config/debug.flag'));
defined('YII_ENV') or define('YII_ENV', YII_DEBUG ? 'dev' : 'prod');

require(__DIR__ . '/../../vendor/autoload.php');
require(__DIR__ . '/../../vendor/yiisoft/yii2/Yii.php');
require(__DIR__ . '/../../common/config/bootstrap.php');
require(__DIR__ . '/../config/bootstrap.php');

$config = yii\helpers\ArrayHelper::merge(
    require(__DIR__ . '/../../common/config/main.php'),
    // require(__DIR__ . '/../../common/config/main-local.php'),
    require(__DIR__ . '/../config/main.php')
    // require(__DIR__ . '/../config/main-local.php')
);


(new yii\web\Application($config))->run();
