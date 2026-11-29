<?php
declare(strict_types=1);
/**
 * Nạp danh sách phường/xã (đơn vị hành chính 2 cấp) vào bảng wards.
 *   php database/tools/import_locations.php duong-dan/file.csv
 * CSV UTF-8, dòng đầu là tiêu đề, các cột:  province,ward[,kind]
 *   province: tên tỉnh/thành đúng như bảng provinces (vd "Cần Thơ", "TP. Hồ Chí Minh"); ward: tên phường/xã; kind: phường|xã|đặc khu (tùy chọn)
 * Dùng nguồn dữ liệu chính thức mới nhất của bạn. Khi bảng wards còn trống, form địa chỉ cho nhập tay phường/xã nên hệ thống vẫn chạy.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__, 2) . '/app/bootstrap.php';
use App\Core\Database;

$file = $argv[1] ?? '';
if (!is_file($file)) { fwrite(STDERR, "Cú pháp: php database/tools/import_locations.php file.csv\n"); exit(1); }
$prov = [];
foreach (Database::select('SELECT id, code, name FROM provinces') as $p) { $prov[slugify($p['name'])] = $p; $prov[slugify(preg_replace('/^(tp\.?|thanh pho|tinh)\s*/iu', '', $p['name']))] = $p; }
$fh = fopen($file, 'r'); $header = fgetcsv($fh);
if ($header && str_starts_with($header[0], "\xEF\xBB\xBF")) { $header[0] = substr($header[0], 3); }
$cols = array_flip(array_map('trim', $header ?: []));
if (!isset($cols['province'], $cols['ward'])) { fwrite(STDERR, "Thiếu cột province hoặc ward\n"); exit(1); }
$added = 0; $skipped = 0; $unknown = [];
Database::transaction(function () use ($fh, $cols, $prov, &$added, &$skipped, &$unknown) {
    while (($row = fgetcsv($fh)) !== false) {
        $pn = trim($row[$cols['province']] ?? ''); $wn = trim($row[$cols['ward']] ?? '');
        if ($pn === '' || $wn === '') { continue; }
        $p = $prov[slugify($pn)] ?? null;
        if (!$p) { $unknown[$pn] = true; $skipped++; continue; }
        $code = $p['code'] . '-' . slugify($wn);
        $exists = Database::value('SELECT COUNT(*) FROM wards WHERE code = ?', [$code]);
        if ($exists) { $skipped++; continue; }
        Database::insert('wards', ['code' => mb_substr($code, 0, 60), 'province_id' => $p['id'], 'name' => $wn, 'kind' => isset($cols['kind']) ? ($row[$cols['kind']] ?? null) : null]);
        $added++;
    }
});
echo "Đã thêm $added phường/xã, bỏ qua $skipped dòng.\n";
if ($unknown) { echo "Không khớp tỉnh/thành: " . implode(', ', array_keys($unknown)) . "\n"; }
