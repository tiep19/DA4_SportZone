<?php
declare(strict_types=1);
namespace App\Core;

/**
 * Validator phía backend (không tin dữ liệu từ trình duyệt).
 * Rule dạng chuỗi 'required|email|max:150' hoặc mảng ['required', 'regex:/^...$/'].
 */
final class Validator
{
    private array $errors = [];
    private array $clean = [];

    private function __construct(private array $data, private array $rules, private array $labels) {}

    public static function make(array $data, array $rules, array $labels = []): self
    {
        $v = new self($data, $rules, $labels);
        $v->run();
        return $v;
    }

    public function fails(): bool { return $this->errors !== []; }
    public function errors(): array { return $this->errors; }
    public function validated(): array { return $this->clean; }

    private function run(): void
    {
        foreach ($this->rules as $field => $spec) {
            $rules = is_array($spec) ? $spec : explode('|', $spec);
            $value = $this->data[$field] ?? null;
            if (is_string($value)) { $value = trim($value); }
            $nullable = in_array('nullable', $rules, true);
            $empty = $value === null || $value === '';
            foreach ($rules as $rule) {
                if ($rule === 'nullable') { continue; }
                if ($empty && $rule !== 'required') { continue; }
                if ($empty && $rule === 'required') { $this->fail($field, 'required'); break; }
                [$name, $arg] = array_pad(explode(':', $rule, 2), 2, null);
                if (($msg = $this->check($name, $arg, $field, $value)) !== null) { $this->errors[$field][] = $msg; break; }
            }
            if (!isset($this->errors[$field])) { $this->clean[$field] = ($empty && $nullable) ? null : $value; }
        }
    }

    private function label(string $f): string { return $this->labels[$f] ?? $f; }
    private function fail(string $field, string $key, string $arg = ''): void
    {
        $this->errors[$field][] = match ($key) {
            'required' => $this->label($field) . ' không được để trống.',
            default    => $this->label($field) . ' không hợp lệ.',
        };
    }

    private function check(string $rule, ?string $arg, string $field, mixed $v): ?string
    {
        $l = $this->label($field);
        $len = is_string($v) ? mb_strlen($v) : 0;
        switch ($rule) {
            case 'string':   return is_string($v) ? null : "$l không hợp lệ.";
            case 'email':    return filter_var($v, FILTER_VALIDATE_EMAIL) ? null : "$l không đúng định dạng email.";
            case 'min':      return $len >= (int) $arg ? null : "$l phải có ít nhất $arg ký tự.";
            case 'max':      return $len <= (int) $arg ? null : "$l không được vượt quá $arg ký tự.";
            case 'numeric':  return is_numeric($v) ? null : "$l phải là số.";
            case 'integer':  return filter_var($v, FILTER_VALIDATE_INT) !== false ? null : "$l phải là số nguyên.";
            case 'gte':      return is_numeric($v) && (float) $v >= (float) $arg ? null : "$l phải lớn hơn hoặc bằng $arg.";
            case 'lte':      return is_numeric($v) && (float) $v <= (float) $arg ? null : "$l phải nhỏ hơn hoặc bằng $arg.";
            case 'date':     return strtotime((string) $v) !== false ? null : "$l không phải ngày hợp lệ.";
            case 'phone':    return preg_match('/^(0|\+84)[0-9]{9,10}$/', preg_replace('/[\s.\-]/', '', (string) $v) ?? '') ? null : "$l không đúng định dạng số điện thoại Việt Nam.";
            case 'confirmed': return ($this->data[$field . '_confirmation'] ?? null) === $v ? null : "$l xác nhận không khớp.";
            case 'same':     return ($this->data[$arg] ?? null) === $v ? null : "$l không khớp.";
            case 'in':       return in_array((string) $v, explode(',', (string) $arg), true) ? null : "$l không nằm trong danh sách cho phép.";
            case 'regex':    return preg_match((string) $arg, (string) $v) ? null : "$l không đúng định dạng.";
            case 'password':
                $min = (int) config('app.auth.min_password', 8);
                if ($len < $min) { return "$l phải có ít nhất $min ký tự."; }
                if (!preg_match('/[A-Za-z]/', (string) $v) || !preg_match('/\d/', (string) $v)) { return "$l phải gồm cả chữ và số."; }
                return null;
            case 'unique': // unique:table,column[,ignoreId]
                [$t, $c, $ignore] = array_pad(explode(',', (string) $arg), 3, null);
                $sql = "SELECT COUNT(*) FROM `" . preg_replace('/\W/', '', $t) . "` WHERE `" . preg_replace('/\W/', '', $c) . "` = ?";
                $p = [$v];
                if ($ignore) { $sql .= ' AND id <> ?'; $p[] = (int) $ignore; }
                return (int) Database::value($sql, $p) === 0 ? null : "$l đã tồn tại.";
            case 'exists':
                [$t, $c] = array_pad(explode(',', (string) $arg), 2, 'id');
                $sql = "SELECT COUNT(*) FROM `" . preg_replace('/\W/', '', $t) . "` WHERE `" . preg_replace('/\W/', '', $c) . "` = ?";
                return (int) Database::value($sql, [$v]) > 0 ? null : "$l không tồn tại.";
        }
        return null;
    }
}
