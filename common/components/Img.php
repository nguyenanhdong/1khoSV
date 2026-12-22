<?php

namespace common\components;

use Yii;
use yii\helpers\Html;

/**
 * Ảnh có nhiều kích cỡ. Tên file mang sẵn thông tin: ten-san-pham-ab12cd_1600x1200vw.jpg
 *   v = có bản ...-480.jpg; w = có thêm bản .webp cho cả hai cỡ. Tên có mã ngẫu nhiên nên đệm được vĩnh viễn.
 * Ảnh cũ không theo dạng này vẫn hiện bình thường, chỉ không có srcset.
 */
class Img
{
    const SMALL = 480;
    const PATTERN = '/_(\d+)x(\d+)(vw?)\.jpg$/';

    /** Đổi sang tên miền ảnh riêng nếu có khai báo params imageUrl (mục B9 / E6) */
    public static function url($src)
    {
        $cdn = Yii::$app->params['imageUrl'] ?? '';
        $base = Yii::$app->params['urlDomain'] ?? '';
        return $cdn !== '' && $base !== '' && strpos((string)$src, $base . '/uploads/') === 0 ? $cdn . substr($src, strlen($base)) : (string)$src;
    }

    /** @param array $o thuộc tính thẻ img; sizes: khai báo sizes cho srcset */
    public static function tag($src, $alt, array $o = [])
    {
        $src = self::url($src);
        $sizes = $o['sizes'] ?? '100vw';
        unset($o['sizes']);
        $o = ['src' => $src, 'alt' => $alt] + $o + ['loading' => 'lazy', 'decoding' => 'async'];
        if ($o['loading'] === 'eager') {
            unset($o['loading'], $o['decoding']);
        }
        if (!preg_match(self::PATTERN, $src, $m)) {
            return Html::tag('img', '', $o);
        }
        $o += ['width' => $m[1], 'height' => $m[2]];
        $stem = substr($src, 0, -4);
        $set = function ($ext) use ($stem, $m) {
            return ($m[1] > self::SMALL ? $stem . '-' . self::SMALL . $ext . ' ' . self::SMALL . 'w, ' : '') . $stem . $ext . ' ' . $m[1] . 'w';
        };
        $img = Html::tag('img', '', $o + ['srcset' => $set('.jpg'), 'sizes' => $sizes]);
        return $m[3] === 'vw' ? '<picture style="display:contents"><source type="image/webp" srcset="' . Html::encode($set('.webp')) . '" sizes="' . Html::encode($sizes) . '">' . $img . '</picture>' : $img;
    }
}
