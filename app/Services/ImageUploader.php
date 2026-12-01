<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Database;

/**
 * Upload ảnh an toàn cho khu quản trị.
 * - Không tin tên file, đuôi file hay Content-Type của trình duyệt: loại ảnh được xác định bằng nội dung thật (getimagesize + finfo).
 * - Chỉ nhận JPG, PNG, WEBP (không nhận SVG/GIF vì SVG có thể chứa script).
 * - Nếu có GD: giải mã rồi mã hóa lại ảnh (loại bỏ metadata/mã độc nhúng, xoay đúng chiều EXIF, thu nhỏ ảnh quá lớn).
 * - Tên file sinh ngẫu nhiên, lưu trong public/uploads/<thư mục cố định>/ (thư mục này đã tắt thực thi PHP bằng .htaccess).
 */
final class ImageUploader
{
    public const MAX_BYTES = 5 * 1024 * 1024;     // mỗi ảnh tối đa 5 MB
    public const MAX_SIDE  = 2000;                // cạnh dài tối đa sau khi xử lý (px)
    public const MIN_SIDE  = 80;                  // ảnh nhỏ hơn thì quá mờ để làm ảnh sản phẩm
    public const MAX_PIXELS = 40_000_000;         // chống "bom giải nén" (ảnh nhỏ KB nhưng hàng trăm triệu điểm ảnh)
    public const DIRS = ['products', 'categories', 'brands', 'sports', 'banners', 'templates'];

    private const TYPES = [IMAGETYPE_JPEG => ['image/jpeg', 'jpg'], IMAGETYPE_PNG => ['image/png', 'png'], IMAGETYPE_WEBP => ['image/webp', 'webp']];
    private const AVIF = 19;   // IMAGETYPE_AVIF (PHP 8.1+). AVIF không lưu nguyên bản mà được đổi sang WEBP/JPG để mọi trình duyệt đều hiển thị.

    private static function avifReady(): bool { return function_exists('imagecreatefromavif'); }

    public static function root(): string { return BASE_PATH . '/public/uploads'; }

    /** Chuẩn hóa $_FILES['x'] (một hoặc nhiều file) thành danh sách file; bỏ qua ô chưa chọn file. */
    public static function files(?array $entry): array
    {
        if (!$entry || !isset($entry['name'])) { return []; }
        $out = [];
        if (is_array($entry['name'])) {
            foreach (array_keys($entry['name']) as $i) {
                $f = ['name' => $entry['name'][$i] ?? '', 'tmp_name' => $entry['tmp_name'][$i] ?? '', 'error' => $entry['error'][$i] ?? UPLOAD_ERR_NO_FILE, 'size' => $entry['size'][$i] ?? 0];
                if ($f['error'] !== UPLOAD_ERR_NO_FILE) { $out[] = $f; }
            }
        } elseif (($entry['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $out[] = $entry;
        }
        return $out;
    }

    private static function label(array $f): string { return '"' . mb_substr(basename((string) ($f['name'] ?? 'ảnh')), 0, 40) . '"'; }

    /**
     * Kiểm tra + lưu một ảnh. @return string đường dẫn tương đối để lưu DB, ví dụ products/sz045-3f9a....jpg
     * @throws CatalogException khi ảnh không hợp lệ (message cho người dùng)
     */
    public static function store(array $file, string $dir, string $prefix, int $minWidth = 0): string
    {
        if (!in_array($dir, self::DIRS, true)) { throw new \InvalidArgumentException('Thư mục upload không hợp lệ'); }
        $label = self::label($file);
        $err = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($err !== UPLOAD_ERR_OK) {
            throw new CatalogException(match ($err) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => "Ảnh $label vượt giới hạn upload của máy chủ (PHP). Hãy đặt upload_max_filesize=10M trong php.ini rồi khởi động lại Apache.",
                UPLOAD_ERR_PARTIAL => "Ảnh $label tải lên chưa đủ dữ liệu, vui lòng thử lại.",
                UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => 'Máy chủ không ghi được file tạm. Kiểm tra thư mục tạm của PHP.',
                default => "Không tải được ảnh $label (mã lỗi $err).",
            });
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) { throw new CatalogException("Ảnh $label không phải file được tải lên hợp lệ."); }
        $size = (int) filesize($tmp);
        if ($size <= 0) { throw new CatalogException("Ảnh $label bị rỗng."); }
        if ($size > self::MAX_BYTES) { throw new CatalogException("Ảnh $label nặng " . round($size / 1048576, 1) . ' MB, tối đa ' . (self::MAX_BYTES / 1048576) . ' MB.'); }

        // Loại ảnh theo nội dung thật. Cả getimagesize và finfo (nếu có) đều phải khớp danh sách cho phép.
        $info = @getimagesize($tmp);
        $isAvif = $info && (int) $info[2] === self::AVIF;
        if ($isAvif && !self::avifReady()) { throw new CatalogException("PHP trên máy chủ chưa hỗ trợ ảnh AVIF ($label). Hãy đổi ảnh sang JPG/PNG/WEBP (ví dụ bằng squoosh.app) rồi tải lại."); }
        if (!$info || (!isset(self::TYPES[$info[2]]) && !$isAvif)) { throw new CatalogException("File $label không phải ảnh JPG, PNG, WEBP hoặc AVIF hợp lệ."); }
        [$mime, $ext] = $isAvif ? ['image/avif', function_exists('imagewebp') ? 'webp' : 'jpg'] : self::TYPES[$info[2]];
        if (class_exists(\finfo::class)) {
            $real = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
            if ($real !== $mime) { throw new CatalogException("Nội dung file $label không khớp định dạng ảnh."); }
        }
        [$w, $h] = [(int) $info[0], (int) $info[1]];
        if ($w < self::MIN_SIDE || $h < self::MIN_SIDE) { throw new CatalogException("Ảnh $label quá nhỏ ($w×$h). Cần tối thiểu " . self::MIN_SIDE . '×' . self::MIN_SIDE . ' px.'); }
        if ($minWidth > 0 && $w < $minWidth) { throw new CatalogException("Ảnh $label rộng $w px, cần tối thiểu $minWidth px để không bị vỡ nét."); }
        if ($w * $h > self::MAX_PIXELS) { throw new CatalogException("Ảnh $label có kích thước quá lớn ($w×$h px)."); }

        $folder = self::root() . '/' . $dir;
        if (!is_dir($folder) && !@mkdir($folder, 0775, true) && !is_dir($folder)) { throw new CatalogException('Không tạo được thư mục public/uploads/' . $dir . '. Hãy kiểm tra quyền ghi.'); }
        if (!is_writable($folder)) { throw new CatalogException('Thư mục public/uploads/' . $dir . ' không ghi được. Hãy kiểm tra quyền ghi.'); }
        $prefix = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($prefix)) ?? '', '-') ?: 'img';
        $name = substr($prefix, 0, 40) . '-' . bin2hex(random_bytes(8)) . '.' . $ext;
        $dest = $folder . '/' . $name;

        if (!self::reencode($tmp, (int) $info[2], $dest, $w, $h, $ext)) {
            if ($isAvif) { throw new CatalogException("Không chuyển được ảnh AVIF $label sang $ext. Hãy đổi sang JPG/PNG/WEBP rồi tải lại."); }
            // Không có GD (hoặc GD không hỗ trợ định dạng): vẫn an toàn vì đã kiểm tra nội dung thật và thư mục upload không chạy được script.
            if (!@move_uploaded_file($tmp, $dest)) { throw new CatalogException("Không lưu được ảnh $label."); }
        }
        @chmod($dest, 0644);
        return $dir . '/' . $name;
    }

    private static function reencode(string $src, int $srcType, string $dest, int $w, int $h, string $outExt): bool
    {
        if (!function_exists('imagecreatetruecolor')) { return false; }
        $img = match ($srcType) {
            IMAGETYPE_JPEG => function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($src) : false,
            IMAGETYPE_PNG  => function_exists('imagecreatefrompng') ? @imagecreatefrompng($src) : false,
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($src) : false,
            self::AVIF => self::avifReady() ? @imagecreatefromavif($src) : false,
            default => false,
        };
        if (!$img) { return false; }
        $type = match ($outExt) { 'jpg' => IMAGETYPE_JPEG, 'png' => IMAGETYPE_PNG, default => IMAGETYPE_WEBP };   // định dạng ghi ra
        if ($type === IMAGETYPE_JPEG && $outExt === 'jpg' && $srcType === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $exif = @exif_read_data($src);
            $rot = match ((int) ($exif['Orientation'] ?? 1)) { 3 => 180, 6 => -90, 8 => 90, default => 0 };
            if ($rot !== 0 && ($r = @imagerotate($img, $rot, 0))) { $img = $r; [$w, $h] = [imagesx($img), imagesy($img)]; }
        }
        $scale = min(1.0, self::MAX_SIDE / max($w, $h));
        if ($scale < 1.0) {
            $nw = max(1, (int) round($w * $scale)); $nh = max(1, (int) round($h * $scale));
            $dst = imagecreatetruecolor($nw, $nh);
            if ($type !== IMAGETYPE_JPEG) { imagealphablending($dst, false); imagesavealpha($dst, true); imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127)); }
            imagecopyresampled($dst, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
            $img = $dst;
        }
        if ($type !== IMAGETYPE_JPEG) { imagealphablending($img, false); imagesavealpha($img, true); }
        $ok = match ($type) {
            IMAGETYPE_JPEG => imagejpeg($img, $dest, 86),
            IMAGETYPE_PNG  => imagepng($img, $dest, 6),
            IMAGETYPE_WEBP => function_exists('imagewebp') && imagewebp($img, $dest, 85),
            default => false,
        };
        return (bool) $ok && is_file($dest) && filesize($dest) > 0;
    }

    /** Đường dẫn có dạng <thư mục cho phép>/<tên file an toàn> không? (chặn ../ và đường dẫn tuyệt đối) */
    public static function isSafePath(?string $path): bool
    {
        return $path !== null && (bool) preg_match('#^(' . implode('|', self::DIRS) . ')/[A-Za-z0-9._-]+$#', $path) && !str_contains($path, '..');
    }

    /** File này còn được dùng ở chỗ nào khác không (ảnh sản phẩm, logo, banner, mẫu áo, snapshot đơn hàng)? */
    public static function isReferenced(string $path): bool
    {
        foreach ([['product_images', 'path'], ['categories', 'image'], ['brands', 'logo'], ['sports', 'image'], ['banners', 'image'], ['jersey_templates', 'preview_image'], ['jersey_templates', 'back_image'], ['order_items', 'image']] as [$t, $c]) {
            if ((int) Database::value("SELECT COUNT(*) FROM `$t` WHERE `$c` = ?", [$path]) > 0) { return true; }
        }
        return false;
    }

    /**
     * Xóa file ảnh khỏi ổ đĩa khi không còn nơi nào dùng. Gọi SAU khi đã cập nhật DB.
     * Ảnh đã nằm trong đơn hàng cũ được giữ lại để lịch sử đơn vẫn hiển thị đúng.
     */
    public static function discard(?string $path): void
    {
        if (!self::isSafePath($path) || self::isReferenced((string) $path)) { return; }
        $file = self::root() . '/' . $path;
        if (is_file($file)) { @unlink($file); }
    }
}
