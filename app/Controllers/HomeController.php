<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\Database;
use App\Core\Request;
use App\Repositories\ProductRepository;
use App\Repositories\SettingRepository;

final class HomeController
{
    public function index(Request $r): string
    {
        $p = new ProductRepository();
        $now = now();
        return view('home/index', [
            'title'    => 'SPORTZONE – Dụng cụ thể thao và áo thi đấu theo thiết kế riêng',
            'banners'  => Database::select("SELECT * FROM banners WHERE position = 'home_hero' AND is_active = 1 AND (starts_at IS NULL OR starts_at <= ?) AND (ends_at IS NULL OR ends_at >= ?) ORDER BY sort_order", [$now, $now]),
            'sports'   => Database::select('SELECT s.*, (SELECT COUNT(*) FROM products p WHERE p.sport_id = s.id AND p.status = \'active\' AND p.deleted_at IS NULL) AS product_count FROM sports s WHERE s.is_active = 1 ORDER BY s.sort_order'),
            'featured' => $p->featured(8),
            'best'     => $p->bestSellers(8),
            'new'      => $p->newest(8),
            'sale'     => $p->onSale(8),
            'brands'   => Database::select('SELECT * FROM brands WHERE is_active = 1 AND is_featured = 1 ORDER BY id'),
            'templates' => Database::select('SELECT * FROM jersey_templates WHERE is_active = 1 ORDER BY sort_order LIMIT 3'),
            'reviews'  => Database::select("SELECT r.rating, r.title, r.content, u.full_name, p.name AS product_name FROM product_reviews r
                                            JOIN users u ON u.id = r.user_id JOIN products p ON p.id = r.product_id
                                            WHERE r.status = 'approved' AND r.rating >= 4 AND r.content IS NOT NULL ORDER BY r.created_at DESC LIMIT 3"),
            'store'    => SettingRepository::all(),
        ]);
    }
}
