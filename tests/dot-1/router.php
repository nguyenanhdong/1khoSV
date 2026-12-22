<?php
/**
 * Máy chủ thử cho kiểm thử tự động: đăng nhập giả bằng cookie "as". CHỈ chạy với `php -S` và DB bản sao 1kho_test.
 *   APP=backend  php -S 127.0.0.1:9292 -t backend/web  tests/dot-1/router.php    (as = username nhân viên)
 *   APP=frontend php -S 127.0.0.1:9291 -t frontend/web tests/dot-1/router.php    (as = id khách hàng)
 */
if (PHP_SAPI !== 'cli-server') {
    exit;
}
$app = getenv('APP') === 'frontend' ? 'frontend' : 'backend';
$root = dirname(__DIR__, 2);
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path !== '/' && is_file("$root/$app/web$path") && !preg_match('/\.php$/', $path)) {
    return false;
}
$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = "$root/$app/web/index.php";
define('YII_DEBUG', false);
define('YII_ENV', 'test');
require "$root/vendor/autoload.php";
require "$root/vendor/yiisoft/yii2/Yii.php";
require "$root/common/config/bootstrap.php";
require "$root/$app/config/bootstrap.php";
$config = yii\helpers\ArrayHelper::merge(require "$root/common/config/main.php", require "$root/$app/config/main.php");
$config['components']['db']['dsn'] = preg_replace('/dbname=[^;]+/', 'dbname=' . (getenv('DB') ?: '1kho_test'), $config['components']['db']['dsn']);
unset($config['components']['cache']);
$config['components']['cache'] = ['class' => 'yii\\caching\\FileCache', 'cachePath' => sys_get_temp_dir() . '/1kho-test-cache-' . (getenv('DB') ?: '1kho_test')];
$config['on beforeRequest'] = function () use ($app) {
    $as = $_COOKIE['as'] ?? '';
    if ($as !== '' && Yii::$app->user->isGuest) {
        $class = Yii::$app->user->identityClass;
        $user = $class::findOne($app === 'backend' ? ['username' => $as] : (int)$as);
        $user && Yii::$app->user->login($user);
    }
};
(new yii\web\Application($config))->run();
