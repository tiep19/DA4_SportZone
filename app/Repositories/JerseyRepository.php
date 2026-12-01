<?php
declare(strict_types=1);
namespace App\Repositories;

use App\Core\Database;

/** Truy vấn cho dịch vụ in áo (Bước 9): mẫu áo, tùy chọn, thiết kế của khách, yêu cầu in. */
final class JerseyRepository
{
    public const PER_PAGE = 20;

    public function templates(): array
    {
        return Database::select('SELECT t.*, s.name AS sport_name FROM jersey_templates t LEFT JOIN sports s ON s.id = t.sport_id WHERE t.is_active = 1 ORDER BY t.sort_order, t.id');
    }
    public function templateBySlug(string $slug): ?array { return Database::first('SELECT * FROM jersey_templates WHERE slug = ? AND is_active = 1', [$slug]); }
    public function template(int $id): ?array { return Database::first('SELECT * FROM jersey_templates WHERE id = ? AND is_active = 1', [$id]); }
    public function materials(): array { return Database::select('SELECT * FROM jersey_materials WHERE is_active = 1 ORDER BY id'); }
    public function collars(): array { return Database::select('SELECT * FROM jersey_collar_styles WHERE is_active = 1 ORDER BY id'); }
    public function apparelSizes(): array { return Database::select("SELECT id, name FROM sizes WHERE size_type = 'apparel' ORDER BY sort_order"); }

    // ---- thiết kế của khách ----
    public function designsOf(int $userId): array
    {
        return Database::select(
            "SELECT d.*, t.name AS template_name,
                    (SELECT r.status FROM printing_requests r WHERE r.design_id = d.id ORDER BY r.id DESC LIMIT 1) AS last_request_status,
                    (SELECT r.id FROM printing_requests r WHERE r.design_id = d.id ORDER BY r.id DESC LIMIT 1) AS last_request_id,
                    (SELECT COUNT(*) FROM printing_requests r WHERE r.design_id = d.id) AS request_count
             FROM jersey_designs d LEFT JOIN jersey_templates t ON t.id = d.template_id WHERE d.user_id = ? ORDER BY d.updated_at DESC, d.id DESC", [$userId]);
    }
    public function design(int $id, int $userId): ?array
    {
        return Database::first('SELECT d.*, t.name AS template_name, t.slug AS template_slug, t.base_price, t.min_quantity FROM jersey_designs d LEFT JOIN jersey_templates t ON t.id = d.template_id WHERE d.id = ? AND d.user_id = ?', [$id, $userId]);
    }
    public function designAny(int $id): ?array { return Database::first('SELECT d.*, t.name AS template_name, t.base_price, t.min_quantity, m.name AS material_name, c.name AS collar_name, sp.name AS sport_name FROM jersey_designs d LEFT JOIN jersey_templates t ON t.id = d.template_id LEFT JOIN jersey_materials m ON m.id = d.material_id LEFT JOIN jersey_collar_styles c ON c.id = d.collar_id LEFT JOIN sports sp ON sp.id = d.sport_id WHERE d.id = ?', [$id]); }
    public function assets(int $designId): array { return Database::select('SELECT * FROM jersey_design_assets WHERE design_id = ? ORDER BY id', [$designId]); }

    // ---- yêu cầu in ----
    public function openRequestForDesign(int $designId): ?array
    {
        return Database::first("SELECT id, request_code, status FROM printing_requests WHERE design_id = ? AND status NOT IN ('completed','rejected','cancelled') LIMIT 1", [$designId]);
    }
    public function requestsOf(int $userId): array
    {
        return Database::select('SELECT r.*, d.name AS design_name, d.preview_image FROM printing_requests r JOIN jersey_designs d ON d.id = r.design_id WHERE r.user_id = ? ORDER BY r.id DESC', [$userId]);
    }
    public function request(int $id): ?array
    {
        return Database::first(
            'SELECT r.*, d.name AS design_name, d.preview_image, d.team_name, d.primary_color, d.secondary_color, d.design_json, d.template_id, d.id AS design_pk,
                    t.name AS template_name, m.name AS material_name, c.name AS collar_name, sp.name AS sport_name, u.full_name AS handler_name
             FROM printing_requests r JOIN jersey_designs d ON d.id = r.design_id LEFT JOIN jersey_templates t ON t.id = d.template_id
             LEFT JOIN jersey_materials m ON m.id = d.material_id LEFT JOIN jersey_collar_styles c ON c.id = d.collar_id LEFT JOIN sports sp ON sp.id = d.sport_id
             LEFT JOIN users u ON u.id = r.handled_by WHERE r.id = ?', [$id]);
    }
    public function requestItems(int $id): array
    {
        return Database::select('SELECT i.*, s.name AS size_name FROM printing_request_items i JOIN sizes s ON s.id = i.size_id WHERE i.request_id = ? ORDER BY i.id', [$id]);
    }
    public function requestHistory(int $id): array
    {
        return Database::select('SELECT h.*, u.full_name FROM print_status_history h LEFT JOIN users u ON u.id = h.changed_by WHERE h.request_id = ? ORDER BY h.id', [$id]);
    }

    private static function like(string $q): string { return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%'; }

    /** Danh sách cho admin. $f: status, q. */
    public function search(array $f, int $page): array
    {
        $w = ['1=1']; $p = [];
        if ($f['status'] !== '') { $w[] = 'r.status = ?'; $p[] = $f['status']; }
        if ($f['q'] !== '') { $l = self::like($f['q']); $w[] = '(r.request_code LIKE ? OR r.contact_name LIKE ? OR r.contact_phone LIKE ? OR d.name LIKE ? OR d.team_name LIKE ?)'; array_push($p, $l, $l, $l, $l, $l); }
        $where = implode(' AND ', $w);
        $total = (int) Database::value("SELECT COUNT(*) FROM printing_requests r JOIN jersey_designs d ON d.id = r.design_id WHERE $where", $p);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $page), $pages);
        $items = Database::select("SELECT r.*, d.name AS design_name, d.team_name, d.preview_image FROM printing_requests r JOIN jersey_designs d ON d.id = r.design_id WHERE $where ORDER BY r.id DESC LIMIT " . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE), $p);
        return ['items' => $items, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }
    public function statusCounts(): array { return array_column(Database::select('SELECT status, COUNT(*) AS n FROM printing_requests GROUP BY status'), 'n', 'status'); }
}
