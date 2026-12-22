<?php

namespace backend\components;

/**
 * Nén ảnh upload về JPEG không vượt quá $maxBytes (mặc định 2MB) để tiết kiệm dung lượng server.
 * Xoay đúng chiều theo EXIF (ảnh chụp điện thoại), thu nhỏ cạnh dài tối đa $maxSide, giảm chất lượng dần.
 */
class ImageCompressor
{
    /**
     * @return string|null nội dung JPEG đã nén, null nếu không đọc được ảnh
     */
    public static function toJpeg($path, $maxBytes = 2097152, $maxSide = 2000)
    {
        $info = @getimagesize($path);
        if ($info === false) {
            return null;
        }
        switch ($info[2]) {
            case IMAGETYPE_JPEG:
                $img = @imagecreatefromjpeg($path);
                break;
            case IMAGETYPE_PNG:
                $img = @imagecreatefrompng($path);
                break;
            case IMAGETYPE_WEBP:
                $img = function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false;
                break;
            default:
                $img = false;
        }
        if (!$img) {
            return null;
        }
        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $exif = @exif_read_data($path);
            $angle = [3 => 180, 6 => -90, 8 => 90][(int)($exif['Orientation'] ?? 1)] ?? 0;
            if ($angle) {
                $rotated = imagerotate($img, $angle, 0);
                if ($rotated) {
                    imagedestroy($img);
                    $img = $rotated;
                }
            }
        }

        $side = $maxSide;
        for ($round = 0; $round < 6; $round++) {
            $resized = self::fit($img, $side);
            foreach ([85, 75, 65, 55] as $quality) {
                ob_start();
                imagejpeg($resized, null, $quality);
                $data = ob_get_clean();
                if (strlen($data) <= $maxBytes) {
                    if ($resized !== $img) {
                        imagedestroy($resized);
                    }
                    imagedestroy($img);
                    return $data;
                }
            }
            if ($resized !== $img) {
                imagedestroy($resized);
            }
            $side = (int)round($side * 0.75);
        }
        imagedestroy($img);
        return $data;
    }

    /**
     * Lưu ảnh sản phẩm: JPEG ≤ 500KB, bản rộng 480px và WebP (khi máy chủ hỗ trợ). Tên theo dạng của common\components\Img.
     * @return string|null tên file chính
     */
    public static function saveVariants($path, $dir, $title)
    {
        $data = self::toJpeg($path, 512000, 1600);
        $img = $data === null ? false : @imagecreatefromstring($data);
        if (!$img) {
            return null;
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $webp = function_exists('imagewebp');
        $slug = substr(\backend\models\Product::makeSlug(pathinfo((string)$title, PATHINFO_FILENAME)) ?: 'anh', 0, 50);
        $stem = rtrim($slug, '-') . '-' . substr(sha1($data . microtime()), 0, 10) . '_' . $w . 'x' . $h . ($webp ? 'vw' : 'v');
        $ok = file_put_contents($dir . '/' . $stem . '.jpg', $data) !== false;
        $small = $w > \common\components\Img::SMALL ? imagescale($img, \common\components\Img::SMALL) : null;
        if ($small) {
            $ok = imagejpeg($small, $dir . '/' . $stem . '-' . \common\components\Img::SMALL . '.jpg', 78) && $ok;
        }
        if ($webp) {
            $ok = imagewebp($img, $dir . '/' . $stem . '.webp', 78) && $ok;
            if ($small) {
                $ok = imagewebp($small, $dir . '/' . $stem . '-' . \common\components\Img::SMALL . '.webp', 75) && $ok;
            }
        }
        return $ok ? $stem . '.jpg' : null;
    }

    /** Thu nhỏ để cạnh dài ≤ $side (nền trắng cho ảnh PNG trong suốt) */
    private static function fit($img, $side)
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1, $side / max($w, $h));
        $nw = max(1, (int)round($w * $scale));
        $nh = max(1, (int)round($h * $scale));
        $out = imagecreatetruecolor($nw, $nh);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        return $out;
    }
}
