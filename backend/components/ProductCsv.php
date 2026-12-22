<?php

namespace backend\components;

use Yii;
use yii\db\Query;
use backend\components\AgrimacRepo as R;

/** Xuất / nhập sản phẩm bằng CSV (mở được bằng Excel). Nhập đi qua đúng thao tác product.save nên cùng luật kiểm tra với form. */
class ProductCsv
{
    /** cột CSV => trường của product.save */
    const COLUMNS = [
        'ma' => 'id', 'ten' => 'name', 'ma_danh_muc' => 'catId', 'ma_ncc' => 'supId', 'gia_ban' => 'price', 'gia_dai_ly' => 'dealerPrice',
        'gia_von' => 'cost', 'don_vi' => 'unit', 'khoi_luong_kg' => 'weight', 'ton_toi_thieu' => 'minStock', 'thuong_hieu' => 'brand', 'model' => 'model',
        'mo_ta' => 'description', 'alt_anh' => 'imageAlt', 'tieu_de_seo' => 'metaTitle', 'mo_ta_seo' => 'metaDescription', 'alias' => 'slug', 'hien_web' => 'webShow',
        'loai' => 'productType', 'thong_so' => 'specTable', 'hoi_dap' => 'faq', 'tu_khoa' => 'focusKeyword', 'canonical' => 'canonicalUrl', 'noindex' => 'noindex', 'model_tuong_thich' => 'compatModels',
    ];
    const MAX_ROWS = 2000;

    public static function export($template)
    {
        $fh = fopen('php://temp', 'r+');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, array_keys(self::COLUMNS));
        if ($template) {
            fputcsv($fh, ['', 'Tên sản phẩm mới', '1', '', '1000000', '', '', 'Cái', '', '3', '', '', '', '', '', '', '', '0', 'machine', '', '', '', '', '0', '']);
        } else {
            for ($page = 1; ; $page++) {
                $list = R::productList('', '', $page, 100);
                foreach ($list['rows'] as $p) {
                    fputcsv($fh, array_map(function ($f) use ($p) {
                        $v = (string)($p[$f] ?? '');
                        // Excel không được chạy nội dung như công thức
                        return preg_match('/^[=+@\t\r]|^-(?!\d)/', $v) ? "'" . $v : $v;
                    }, array_values(self::COLUMNS)));
                }
                if ($page >= $list['pages']) {
                    break;
                }
            }
        }
        rewind($fh);
        return stream_get_contents($fh);
    }

    /** Chạy toàn bộ file trong một transaction; có lỗi hoặc !$apply thì hoàn tác hết. */
    public static function import($path, AgrimacService $service, $apply)
    {
        $text = preg_replace('/^\xEF\xBB\xBF/', '', (string)file_get_contents($path));
        if (!mb_check_encoding($text, 'UTF-8')) {
            throw new \InvalidArgumentException('File không phải UTF-8. Trong Excel chọn "CSV UTF-8 (Comma delimited)".');
        }
        $fh = fopen('php://temp', 'r+');
        fwrite($fh, $text);
        rewind($fh);
        $delimiter = substr_count(strtok($text, "\n"), ';') > substr_count(strtok($text, "\n"), ',') ? ';' : ',';
        $head = array_map('trim', (array)fgetcsv($fh, 0, $delimiter));
        if (!in_array('ten', $head, true) || !in_array('ma', $head, true) || count($head) !== count(array_unique($head))) {
            throw new \InvalidArgumentException('Dòng tiêu đề không đúng file mẫu.');
        }
        $rows = [];
        $errors = 0;
        $line = 1;
        $db = Yii::$app->db;
        $tx = $db->beginTransaction();
        try {
            while (($cells = fgetcsv($fh, 0, $delimiter)) !== false) {
                $line++;
                if (trim(implode('', $cells)) === '') {
                    continue;
                }
                if (count($rows) >= self::MAX_ROWS) {
                    throw new \InvalidArgumentException('File quá ' . self::MAX_ROWS . ' dòng, hãy tách nhỏ.');
                }
                $cells = array_pad(array_slice($cells, 0, count($head)), count($head), '');
                $row = array_combine($head, array_map(function ($v) { return preg_replace("/^'(?=[=+@-])/", '', trim((string)$v)); }, $cells));
                $error = self::save($row, $service);
                $errors += $error === '' ? 0 : 1;
                $rows[] = ['line' => $line, 'code' => $row['ma'], 'name' => $row['ten'], 'error' => $error];
            }
            if ($apply && !$errors) {
                AuditLog::write('product.import', count($rows) . ' dòng');
                $tx->commit();
            } else {
                $tx->rollBack();
            }
        } catch (\Throwable $e) {
            $tx->rollBack();
            throw $e;
        }
        return ['rows' => $rows, 'errors' => $errors, 'applied' => $apply && !$errors];
    }

    private static function save(array $row, AgrimacService $service)
    {
        $d = ['unit' => 'Cái'];
        if ($row['ma'] !== '') {
            $d = R::product($row['ma']);
            if (!$d) {
                return 'Không có mã ' . $row['ma'];
            }
        }
        foreach (self::COLUMNS as $col => $field) {
            if (($row[$col] ?? '') !== '') {
                $d[$field] = $row[$col];
            }
        }
        $d['id'] = $row['ma'];
        $d['webSent'] = 1;
        // Cột hien_web trống → giữ nguyên trạng thái đăng; có giá trị → 1 đăng, 0 ẩn
        if (($row['hien_web'] ?? '') !== '') {
            unset($d['publishState']);
        }
        $d['webShow'] = (string)(int)($d['webShow'] ?? 0);
        try {
            $service->run('product.save', $d);
            return '';
        } catch (AgrimacValidationException $e) {
            return implode('; ', $e->errors) ?: $e->getMessage();
        }
    }
}
