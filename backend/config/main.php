<?php
$db     = require __DIR__ . '/../../common/config/db.php';
$db['charset'] = 'utf8mb4'; // luôn dùng utf8mb4, kể cả khi db.php trên máy chủ còn khai báo utf8
$params = array_merge(
    require __DIR__ . '/../../common/config/params.php',
    require __DIR__ . '/params.php',
    require(__DIR__ . '/menu.php')
);

return [
    'id' => 'app-backend',
    'name'=>'1Kho',
    'layout' => 'agrimac-legacy',
    'homeUrl' => '/agrimac/dashboard',
    'basePath' => dirname(__DIR__),
    'controllerNamespace' => 'backend\controllers',
    'bootstrap' => ['log', 'securityHeaders', 'sameOrigin', 'audit'],
    'modules' => [
        'admin' => [
            'class' => 'mdm\admin\Module'
        ],
        'gii' => [
            'class' => 'yii\gii\Module',
            'allowedIPs' => ['127.0.0.1', '::1'], // adjust this to your needs
            // 'password' => '123321@@'
            // 'generators' => [
            //     'mongoDbModel' => [
            //         'class' => 'yii\mongodb\gii\model\Generator'
            //     ]
            // ],
        ],
    ],
    'components' => [
        'authManager' => [
            'class' => 'yii\rbac\DbManager',
            // 'defaultRoles' => ['guest'],
        ],
        'request' => [
            'csrfParam' => '_csrf-erp',
            'cookieValidationKey' => 'xcALdDW8XEqJYHQVw5fR4cXTN4QEJV',
            'enableCsrfValidation' => false,
            'parsers' => [
                'application/json' => 'yii\web\JsonParser',
            ]
        ],
        'db' => $db,
        'audit' => ['class' => 'backend\components\AuditLog'],
        // API di động và GPT dùng token, không dùng cookie đăng nhập
        'sameOrigin' => ['class' => 'common\components\SameOriginGuard', 'except' => ['api/', 'api-new/', 'gpt/']],
        'securityHeaders' => [
            'class' => 'common\components\SecurityHeaders',
            'csp' => [
                'default-src'     => ["'self'"],
                'script-src'      => ["'self'", "'unsafe-inline'", "'unsafe-eval'", 'https://cdn.jsdelivr.net', 'https://cdnjs.cloudflare.com', 'https://code.jquery.com'],
                'style-src'       => ["'self'", "'unsafe-inline'", 'https://fonts.googleapis.com', 'https://cdn.jsdelivr.net', 'https://cdnjs.cloudflare.com'],
                'font-src'        => ["'self'", 'data:', 'https://fonts.gstatic.com', 'https://cdn.jsdelivr.net', 'https://cdnjs.cloudflare.com'],
                'img-src'         => ["'self'", 'data:', 'blob:', 'https:'],
                'connect-src'     => ["'self'", 'https://cdn.jsdelivr.net'],
                'frame-ancestors' => ["'none'"],
                'base-uri'        => ["'self'"],
                'object-src'      => ["'none'"],
            ],
        ],
        'user' => [
            'identityClass' => 'common\models\User',
            // Hết phiên sau 8 giờ không thao tác
            'enableAutoLogin' => false,
            'authTimeout' => 28800,
            'identityCookie' => ['name' => '_identity-backend', 'httpOnly' => true],
        ],
        'session' => [
            // this is the name of the session cookie used for login on the backend
            'name' => 'advanced-erp',
            'class' => 'yii\web\Session',
            'timeout' => 28800,
            'cookieParams' => ['httponly' => true, 'lifetime' => 0, 'samesite' => 'Lax'],
            'useCookies' => true,
        ],
        'log' => [
            'traceLevel' => YII_DEBUG ? 3 : 0,
            'targets' => [
                [
                    'class' => 'yii\log\FileTarget',
                    'levels' => ['error', 'warning'],
                ],
            ],
        ],
        'errorHandler' => [
            'errorAction' => 'site/error',
        ],
        'urlManager' => [
            'enablePrettyUrl' => true,
            'showScriptName' => false,
            'rules' => [
                ['pattern'=>'dang-nhap.html', 'route'=>'site/login'],
            ],
        ],
        'assetManager' => [
            'appendTimestamp' => true,
            'bundles' => [
                'yii\web\JqueryAsset' => [
                    'jsOptions' => [ 'position' => \yii\web\View::POS_HEAD ],
                ],
            ],
        ],
    ],
    'as beforeAction' => [
        'class' => 'backend\components\UAccess'
    ],
    'params' => $params,
];
