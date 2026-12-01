<?php
declare(strict_types=1);
namespace App\Services;

use App\Core\Database;

/** Sổ địa chỉ giao hàng của khách: tối đa MAX địa chỉ, có một địa chỉ mặc định. */
final class AddressService
{
    public const MAX = 10;

    public function list(int $uid): array
    {
        return Database::select(
            'SELECT a.*, p.name AS province_name FROM user_addresses a JOIN provinces p ON p.id = a.province_id
             WHERE a.user_id = ? ORDER BY a.is_default DESC, a.id', [$uid]);
    }

    public function find(int $uid, int $id): ?array
    {
        return Database::first(
            'SELECT a.*, p.name AS province_name FROM user_addresses a JOIN provinces p ON p.id = a.province_id
             WHERE a.id = ? AND a.user_id = ?', [$id, $uid]);
    }

    /** Thêm mới khi $id = null, sửa khi có $id. Trả về id của địa chỉ. */
    public function save(int $uid, ?int $id, array $in): int
    {
        $name = trim((string) ($in['receiver_name'] ?? ''));
        $phone = preg_replace('/\s+/', '', (string) ($in['phone'] ?? ''));
        $province = (int) ($in['province_id'] ?? 0);
        $ward = trim((string) ($in['ward_text'] ?? ''));
        $line = trim((string) ($in['address_line'] ?? ''));
        $default = !empty($in['is_default']);

        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) { throw new AddressException('Tên người nhận từ 2 đến 120 ký tự.'); }
        if (!preg_match('/^(0|\+84)[0-9]{9}$/', $phone)) { throw new AddressException('Số điện thoại không hợp lệ (ví dụ 0912345678).'); }
        if ($province <= 0 || !Database::value('SELECT COUNT(*) FROM provinces WHERE id = ?', [$province])) {
            throw new AddressException('Vui lòng chọn tỉnh/thành phố.');
        }
        if (mb_strlen($ward) < 1 || mb_strlen($ward) > 120) { throw new AddressException('Vui lòng nhập phường/xã.'); }
        if (mb_strlen($line) < 5 || mb_strlen($line) > 255) { throw new AddressException('Số nhà, tên đường cần từ 5 đến 255 ký tự.'); }

        $count = (int) Database::value('SELECT COUNT(*) FROM user_addresses WHERE user_id = ?', [$uid]);
        if ($id === null && $count >= self::MAX) {
            throw new AddressException('Bạn đã lưu tối đa ' . self::MAX . ' địa chỉ. Hãy xóa bớt trước khi thêm.');
        }
        if ($id !== null && !$this->find($uid, $id)) { throw new AddressException('Không tìm thấy địa chỉ.'); }

        $data = [
            'receiver_name' => mb_substr($name, 0, 120), 'phone' => $phone, 'province_id' => $province,
            'ward_text' => mb_substr($ward, 0, 120), 'address_line' => mb_substr($line, 0, 255),
        ];
        // Địa chỉ đầu tiên luôn là mặc định
        if ($count === 0) { $default = true; }

        return Database::transaction(function () use ($uid, $id, $data, $default) {
            if ($id === null) {
                $data['user_id'] = $uid;
                $data['is_default'] = $default ? 1 : 0;
                $newId = Database::insert('user_addresses', $data);
            } else {
                $newId = $id;
                Database::update('user_addresses', $data, 'id = ? AND user_id = ?', [$id, $uid]);
            }
            if ($default) { $this->makeDefault($uid, $newId); }
            ActivityLogger::log($id === null ? 'address.created' : 'address.updated', 'address', $newId, 'Sổ địa chỉ', $uid);
            return $newId;
        });
    }

    public function makeDefault(int $uid, int $id): void
    {
        if (!$this->find($uid, $id)) { throw new AddressException('Không tìm thấy địa chỉ.'); }
        Database::execute('UPDATE user_addresses SET is_default = 0 WHERE user_id = ?', [$uid]);
        Database::execute('UPDATE user_addresses SET is_default = 1 WHERE id = ? AND user_id = ?', [$id, $uid]);
    }

    public function delete(int $uid, int $id): void
    {
        $a = $this->find($uid, $id) ?? throw new AddressException('Không tìm thấy địa chỉ.');
        Database::transaction(function () use ($uid, $id, $a) {
            Database::execute('DELETE FROM user_addresses WHERE id = ? AND user_id = ?', [$id, $uid]);
            if ((int) $a['is_default'] === 1) {
                $next = Database::first('SELECT id FROM user_addresses WHERE user_id = ? ORDER BY id DESC LIMIT 1', [$uid]);
                if ($next) { $this->makeDefault($uid, (int) $next['id']); }
            }
        });
        ActivityLogger::log('address.deleted', 'address', $id, 'Xóa địa chỉ', $uid);
    }
}
