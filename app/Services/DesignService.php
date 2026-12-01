<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Database;
use App\Repositories\JerseyRepository;
use Throwable;

/**
 * Lưu / xóa thiết kế áo của khách (Bước 9). Mọi dữ liệu từ trình duyệt đều được kiểm tra lại ở đây:
 * màu, kiểu, chữ, vị trí logo theo danh sách cho phép; ảnh xem trước phải là PNG thật; logo phải là PNG/JPG/WEBP thật (không nhận SVG
 * vì SVG có thể chứa script). design_json lưu ra DB được DỰNG LẠI từ các trường đã kiểm tra, không lưu nguyên chuỗi khách gửi.
 */
final class DesignService
{
    public const STYLES = ['classic', 'stripe', 'sash', 'split'];
    public const POSITIONS = [
        'chest_left' => 'Ngực trái', 'chest_center' => 'Giữa ngực', 'back_top' => 'Sau cổ (trên tên)',
        'back_center' => 'Lưng dưới', 'sleeve_left' => 'Tay trái', 'sleeve_right' => 'Tay phải',
    ];
    public const MAX_LOGO_BYTES = 2 * 1024 * 1024;
    public const MAX_PREVIEW_BYTES = 2 * 1024 * 1024;
    private const LOGO_TYPES = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];

    private JerseyRepository $repo;
    public function __construct() { $this->repo = new JerseyRepository(); }

    private static function root(): string { return BASE_PATH . '/public/uploads/'; }
    private static function clean(mixed $v): string { return is_string($v) ? trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', '', $v)) : ''; }

    /** Giá tham khảo mỗi áo = giá mẫu + chênh lệch chất liệu + chênh lệch cổ áo (báo giá chính thức do nhân viên gửi). */
    public function estimate(array $template, ?array $material, ?array $collar): float
    {
        return (float) $template['base_price'] + (float) ($material['price_adjust'] ?? 0) + (float) ($collar['price_adjust'] ?? 0);
    }

    /**
     * @param array $in name, template_id, material_id, collar_id, primary_color, secondary_color, team_name, back_name, number, front_number, logo_position, logo_scale, remove_logo
     * @param array|null $logo mục $_FILES['logo'] (nếu có)
     * @return array{id:int}
     * @throws PrintingException
     */
    public function save(int $userId, ?int $designId, array $in, ?array $logo, ?string $preview): array
    {
        $err = [];
        $name = self::clean($in['name'] ?? '');
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) { $err['name'] = 'Tên thiết kế từ 2 đến 120 ký tự.'; }
        $tpl = $this->repo->template((int) (is_scalar($in['template_id'] ?? null) ? $in['template_id'] : 0));
        if (!$tpl) { $err['template_id'] = 'Mẫu áo không hợp lệ.'; }
        $mat = null; foreach ($this->repo->materials() as $m) { if ((string) $m['id'] === (string) ($in['material_id'] ?? '')) { $mat = $m; } }
        if (!$mat) { $err['material_id'] = 'Chất liệu không hợp lệ.'; }
        $col = null; foreach ($this->repo->collars() as $c) { if ((string) $c['id'] === (string) ($in['collar_id'] ?? '')) { $col = $c; } }
        if (!$col) { $err['collar_id'] = 'Kiểu cổ áo không hợp lệ.'; }
        $colors = [];
        foreach (['primary_color' => 'Màu chính', 'secondary_color' => 'Màu phụ'] as $k => $label) {
            $v = is_string($in[$k] ?? null) ? strtoupper(trim($in[$k])) : '';
            if (!preg_match('/^#[0-9A-F]{6}$/', $v)) { $err[$k] = $label . ' không hợp lệ.'; } else { $colors[$k] = $v; }
        }
        $team = self::clean($in['team_name'] ?? ''); $back = self::clean($in['back_name'] ?? ''); $number = self::clean($in['number'] ?? '');
        if (mb_strlen($team) > 30) { $err['team_name'] = 'Tên đội tối đa 30 ký tự.'; }
        if (mb_strlen($back) > 20) { $err['back_name'] = 'Tên in lưng tối đa 20 ký tự.'; }
        if ($number !== '' && !preg_match('/^\d{1,2}$/', $number)) { $err['number'] = 'Số áo gồm 1–2 chữ số.'; }
        $pos = is_string($in['logo_position'] ?? null) ? $in['logo_position'] : 'chest_left';
        if (!isset(self::POSITIONS[$pos])) { $err['logo_position'] = 'Vị trí logo không hợp lệ.'; }
        $scale = filter_var($in['logo_scale'] ?? 100, FILTER_VALIDATE_INT);
        $scale = $scale === false ? 100 : max(40, min(160, $scale));

        $existing = null;
        if ($designId !== null) {
            $existing = $this->repo->design($designId, $userId);
            if (!$existing) { throw new PrintingException('Không tìm thấy thiết kế.'); }
            if ((int) Database::value('SELECT COUNT(*) FROM printing_requests WHERE design_id = ?', [$designId]) > 0) {
                throw new PrintingException('Thiết kế này đã được gửi yêu cầu in nên không thể chỉnh sửa. Hãy tạo thiết kế mới.');
            }
        }
        $logoInfo = $this->checkLogo($logo, $err);
        $previewBin = $this->checkPreview($preview, $existing === null, $err);
        if ($err) { throw new PrintingException('Vui lòng kiểm tra lại thông tin thiết kế.', $err); }

        $json = ['version' => 1, 'template' => $tpl['slug'], 'style' => in_array($tpl['style'], self::STYLES, true) ? $tpl['style'] : 'classic',
            'colors' => ['primary' => $colors['primary_color'], 'secondary' => $colors['secondary_color']], 'collar' => $col['code'],
            'text' => ['team' => $team, 'back_name' => $back, 'number' => $number, 'front_number' => !empty($in['front_number']) && $in['front_number'] !== '0'],
            'logo' => ['position' => $pos, 'scale' => $scale]];

        foreach (['jerseys/designs', 'jerseys/logos'] as $dir) { if (!is_dir(self::root() . $dir)) { @mkdir(self::root() . $dir, 0775, true); } }   // thư mục có thể chưa tồn tại sau khi giải nén
        $written = []; $toDelete = [];
        try {
            $id = Database::transaction(function () use ($userId, $existing, $name, $tpl, $mat, $col, $colors, $team, $json, $logoInfo, $previewBin, $pos, $in, &$written, &$toDelete) {
                $row = ['name' => $name, 'template_id' => (int) $tpl['id'], 'sport_id' => $tpl['sport_id'], 'material_id' => (int) $mat['id'], 'collar_id' => (int) $col['id'],
                    'primary_color' => $colors['primary_color'], 'secondary_color' => $colors['secondary_color'], 'team_name' => $team !== '' ? $team : null,
                    'design_json' => json_encode($json, JSON_UNESCAPED_UNICODE), 'status' => 'saved'];
                if ($existing) { Database::update('jersey_designs', $row, 'id = ?', [(int) $existing['id']]); $id = (int) $existing['id']; }
                else { $id = Database::insert('jersey_designs', $row + ['user_id' => $userId]); }

                if ($previewBin !== null) {
                    $rel = 'jerseys/designs/design-' . $id . '-' . bin2hex(random_bytes(6)) . '.png';
                    $this->put($rel, $previewBin); $written[] = $rel;
                    if ($existing && $existing['preview_image']) { $toDelete[] = $existing['preview_image']; }
                    Database::update('jersey_designs', ['preview_image' => $rel], 'id = ?', [$id]);
                }
                $remove = !empty($in['remove_logo']) && $in['remove_logo'] !== '0';
                $old = $existing ? $this->repo->assets($id) : [];
                if ($logoInfo !== null || $remove) {
                    foreach ($old as $a) { $toDelete[] = $a['stored_path']; }
                    Database::execute('DELETE FROM jersey_design_assets WHERE design_id = ?', [$id]);
                    $old = [];
                }
                if ($logoInfo !== null) {
                    $rel = 'jerseys/logos/logo-' . $id . '-' . bin2hex(random_bytes(6)) . '.' . $logoInfo['ext'];
                    if (!move_uploaded_file($logoInfo['tmp'], self::root() . $rel)) { throw new PrintingException('Không lưu được logo, vui lòng thử lại.'); }
                    $written[] = $rel;
                    Database::insert('jersey_design_assets', ['design_id' => $id, 'position' => $pos, 'original_name' => mb_substr($logoInfo['name'], 0, 255), 'stored_path' => $rel, 'mime_type' => $logoInfo['mime'], 'size_bytes' => $logoInfo['size']]);
                } elseif ($old) {
                    Database::execute('UPDATE jersey_design_assets SET position = ? WHERE design_id = ?', [$pos, $id]);   // chỉ đổi vị trí logo đã có
                }
                return $id;
            });
        } catch (Throwable $e) {
            foreach ($written as $rel) { @unlink(self::root() . $rel); }   // lỗi thì dọn file vừa ghi, không để rác
            throw $e;
        }
        foreach ($toDelete as $rel) { @unlink(self::root() . $rel); }
        return ['id' => $id];
    }

    /** Xóa thiết kế (chỉ khi chưa từng gửi yêu cầu in). */
    public function delete(int $userId, int $designId): void
    {
        $d = $this->repo->design($designId, $userId);
        if (!$d) { throw new PrintingException('Không tìm thấy thiết kế.'); }
        if ((int) Database::value('SELECT COUNT(*) FROM printing_requests WHERE design_id = ?', [$designId]) > 0) {
            throw new PrintingException('Thiết kế đã có yêu cầu in nên không thể xóa (cần giữ lại để đối chiếu).');
        }
        $files = array_column($this->repo->assets($designId), 'stored_path');
        if ($d['preview_image']) { $files[] = $d['preview_image']; }
        Database::execute('DELETE FROM jersey_designs WHERE id = ? AND user_id = ?', [$designId, $userId]);
        foreach ($files as $rel) { if (str_starts_with($rel, 'jerseys/logos/') || str_starts_with($rel, 'jerseys/designs/')) { @unlink(self::root() . $rel); } }
    }

    private function put(string $rel, string $bytes): void
    {
        if (file_put_contents(self::root() . $rel, $bytes) === false) { throw new PrintingException('Không ghi được ảnh xem trước, vui lòng thử lại.'); }
    }

    /** @return array{tmp:string,ext:string,mime:string,size:int,name:string}|null */
    private function checkLogo(?array $f, array &$err): ?array
    {
        if (!$f || !is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) { return null; }
        if (is_array($f['error']) || is_array($f['tmp_name'])) { $err['logo'] = 'Tệp logo không hợp lệ.'; return null; }
        if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) { $err['logo'] = 'Logo quá lớn (tối đa 2 MB).'; return null; }
        if ($f['error'] !== UPLOAD_ERR_OK) { $err['logo'] = 'Tải logo lên không thành công, vui lòng thử lại.'; return null; }
        if ($f['size'] > self::MAX_LOGO_BYTES) { $err['logo'] = 'Logo quá lớn (tối đa 2 MB).'; return null; }
        if (!is_uploaded_file($f['tmp_name'])) { $err['logo'] = 'Tệp logo không hợp lệ.'; return null; }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        $dim = @getimagesize($f['tmp_name']);
        if (!isset(self::LOGO_TYPES[$mime]) || !$dim || $dim[0] < 16 || $dim[1] < 16 || $dim[0] > 4000 || $dim[1] > 4000) {
            $err['logo'] = 'Logo phải là ảnh PNG, JPG hoặc WEBP thật (16–4000 px). Không nhận SVG hoặc tệp khác.'; return null;
        }
        return ['tmp' => $f['tmp_name'], 'ext' => self::LOGO_TYPES[$mime], 'mime' => $mime, 'size' => (int) $f['size'], 'name' => basename((string) $f['name'])];
    }

    private function checkPreview(?string $data, bool $required, array &$err): ?string
    {
        if ($data === null || $data === '') {
            if ($required) { $err['preview'] = 'Thiếu ảnh xem trước thiết kế.'; }
            return null;
        }
        if (strlen($data) > self::MAX_PREVIEW_BYTES * 4 / 3 + 64 || !preg_match('#^data:image/png;base64,([A-Za-z0-9+/]+={0,2})$#', $data, $m)) { $err['preview'] = 'Ảnh xem trước không hợp lệ.'; return null; }
        $bin = base64_decode($m[1], true);
        $dim = $bin !== false && str_starts_with($bin, "\x89PNG\r\n\x1a\n") ? @getimagesizefromstring($bin) : false;
        if ($bin === false || strlen($bin) > self::MAX_PREVIEW_BYTES || !$dim || $dim[2] !== IMAGETYPE_PNG || $dim[0] < 300 || $dim[0] > 2400 || $dim[1] < 200 || $dim[1] > 1400) {
            $err['preview'] = 'Ảnh xem trước không hợp lệ (phải là PNG, kích thước hợp lý).'; return null;
        }
        return $bin;
    }
}
