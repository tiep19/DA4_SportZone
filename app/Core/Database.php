<?php
declare(strict_types=1);
namespace App\Core;

use PDO;
use PDOException;
use Throwable;

/** Bao bọc PDO: luôn dùng prepared statements, hỗ trợ transaction lồng nhau. */
final class Database
{
    private static ?PDO $pdo = null;
    private static int $depth = 0;

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $c = config('database');
            $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $c['host'], $c['port'], $c['name'], $c['charset']);
            self::$pdo = new PDO($dsn, $c['user'], $c['pass'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_STRINGIFY_FETCHES  => false,
            ]);
            self::$pdo->exec("SET time_zone = '+07:00'");
        }
        return self::$pdo;
    }

    /** Dùng cho installer: kết nối không chọn database. */
    public static function connectServer(): PDO
    {
        $c = config('database');
        return new PDO(sprintf('mysql:host=%s;port=%d;charset=%s', $c['host'], $c['port'], $c['charset']),
            $c['user'], $c['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    }

    public static function reset(): void { self::$pdo = null; self::$depth = 0; }

    public static function select(string $sql, array $params = []): array
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        return $st->fetchAll();
    }

    public static function first(string $sql, array $params = []): ?array
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        $row = $st->fetch();
        return $row === false ? null : $row;
    }

    public static function value(string $sql, array $params = []): mixed
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        $v = $st->fetchColumn();
        return $v === false ? null : $v;
    }

    public static function execute(string $sql, array $params = []): int
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        return $st->rowCount();
    }

    public static function insert(string $table, array $data): int
    {
        $cols = array_keys($data);
        $sql = sprintf('INSERT INTO `%s` (%s) VALUES (%s)', self::ident($table),
            implode(',', array_map(fn($c) => '`' . self::ident($c) . '`', $cols)),
            implode(',', array_fill(0, count($cols), '?')));
        self::execute($sql, array_values($data));
        return (int) self::pdo()->lastInsertId();
    }

    /** $where dùng placeholder dạng ? và $whereParams tương ứng. */
    public static function update(string $table, array $data, string $where, array $whereParams = []): int
    {
        $set = implode(',', array_map(fn($c) => '`' . self::ident($c) . '` = ?', array_keys($data)));
        return self::execute(sprintf('UPDATE `%s` SET %s WHERE %s', self::ident($table), $set, $where),
            array_merge(array_values($data), $whereParams));
    }

    public static function transaction(callable $fn): mixed
    {
        $pdo = self::pdo();
        $outer = self::$depth === 0;
        if ($outer) { $pdo->beginTransaction(); }
        self::$depth++;
        try {
            $result = $fn($pdo);
            self::$depth--;
            if ($outer) { $pdo->commit(); }
            return $result;
        } catch (Throwable $e) {
            self::$depth--;
            if ($outer && $pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
    }

    private static function ident(string $name): string
    {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $name)) {
            throw new PDOException('Tên bảng/cột không hợp lệ: ' . $name);
        }
        return $name;
    }
}
