<?php

declare(strict_types=1);

namespace App\Core;

final class Validator
{
    /** @var array<string,string> */
    private array $errors = [];
    private array $clean = [];

    public function __construct(private array $data)
    {
    }

    public static function make(array $data): self
    {
        return new self($data);
    }

    public function validate(array $rules): self
    {
        foreach ($rules as $field => $ruleString) {
            $rulesList = is_array($ruleString) ? $ruleString : explode('|', (string) $ruleString);
            $value = $this->data[$field] ?? null;
            if (is_string($value)) {
                $value = trim($value);
            }
            $nullable = in_array('nullable', $rulesList, true);
            $required = in_array('required', $rulesList, true);
            if ($nullable && ($value === null || $value === '')) {
                $this->clean[$field] = null;
                continue;
            }
            if ($required && ($value === null || $value === '' || (is_array($value) && $value === []))) {
                $this->addError($field, $this->label($field) . ' wajib diisi.');
                continue;
            }
            if ($value === null || $value === '') {
                $this->clean[$field] = $value;
                continue;
            }
            foreach ($rulesList as $rule) {
                if (in_array($rule, ['required', 'nullable'], true)) {
                    continue;
                }
                [$name, $param] = array_pad(explode(':', $rule, 2), 2, null);
                $this->applyRule($field, $value, $name, $param);
            }
            $this->clean[$field] = $value;
        }
        return $this;
    }

    private function applyRule(string $field, mixed $value, string $rule, ?string $param): void
    {
        switch ($rule) {
            case 'string':
                if (!is_string($value)) $this->addError($field, $this->label($field) . ' harus berupa teks.');
                break;
            case 'email':
                if (!filter_var((string) $value, FILTER_VALIDATE_EMAIL)) $this->addError($field, 'Format email tidak valid.');
                break;
            case 'numeric':
                if (!is_numeric($value)) $this->addError($field, $this->label($field) . ' harus berupa angka.');
                break;
            case 'integer':
                if (filter_var($value, FILTER_VALIDATE_INT) === false) $this->addError($field, $this->label($field) . ' harus berupa bilangan bulat.');
                break;
            case 'min':
                if (mb_strlen((string) $value) < (int) $param) $this->addError($field, $this->label($field) . ' minimal ' . (int) $param . ' karakter.');
                break;
            case 'max':
                if (mb_strlen((string) $value) > (int) $param) $this->addError($field, $this->label($field) . ' maksimal ' . (int) $param . ' karakter.');
                break;
            case 'date':
                $ts = strtotime((string) $value);
                if ($ts === false) $this->addError($field, 'Tanggal tidak valid.');
                break;
            case 'in':
                $allowed = explode(',', (string) $param);
                if (!in_array((string) $value, $allowed, true)) $this->addError($field, $this->label($field) . ' tidak valid.');
                break;
            case 'boolean':
                if (!in_array($value, ['0', '1', 0, 1, true, false], true)) $this->addError($field, $this->label($field) . ' harus ya atau tidak.');
                break;
            case 'confirmed':
                if ((string) $value !== (string) ($this->data[$field . '_confirmation'] ?? '')) $this->addError($field, 'Konfirmasi ' . strtolower($this->label($field)) . ' tidak cocok.');
                break;
            case 'unique':
                [$table, $column, $ignore] = array_pad(explode(',', (string) $param), 3, null);
                if (!$table || !$column) break;
                $sql = 'SELECT id FROM `' . str_replace('`', '', $table) . '` WHERE `' . str_replace('`', '', $column) . '` = ?';
                $params = [$value];
                if ($ignore !== null && $ignore !== '') {
                    $sql .= ' AND id <> ?';
                    $params[] = $ignore;
                }
                $sql .= ' LIMIT 1';
                if (Database::fetch($sql, $params)) {
                    $this->addError($field, $this->label($field) . ' sudah digunakan.');
                }
                break;
            case 'exists':
                [$table, $column] = array_pad(explode(',', (string) $param), 2, null);
                if (!$table || !$column) break;
                if (!Database::fetch('SELECT 1 FROM `' . str_replace('`', '', $table) . '` WHERE `' . str_replace('`', '', $column) . '` = ? LIMIT 1', [$value])) {
                    $this->addError($field, $this->label($field) . ' tidak ditemukan.');
                }
                break;
            case 'digits':
                if (!preg_match('/^\d+' . ($param ? '{' . (int) $param . '}' : '+') . '$/', (string) $value)) {
                    $this->addError($field, $this->label($field) . ' harus berupa angka.');
                }
                break;
            case 'regex':
                if ($param && @preg_match($param, (string) $value) !== 1) $this->addError($field, $this->label($field) . ' formatnya tidak valid.');
                break;
        }
    }

    private function addError(string $field, string $message): void
    {
        $this->errors[$field] = $message;
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    public function errors(): array
    {
        return $this->errors;
    }

    public function firstError(): ?string
    {
        return $this->errors ? reset($this->errors) : null;
    }

    public function clean(): array
    {
        return $this->clean;
    }

    public function value(string $key, mixed $default = null): mixed
    {
        return $this->clean[$key] ?? $default;
    }

    private function label(string $field): string
    {
        return ucwords(str_replace(['_', '.'], ' ', $field));
    }
}
