<?php

declare(strict_types=1);

namespace App\Core;

abstract class Model
{
    protected string $table;
    protected string $primaryKey = 'id';
    protected array $fillable = [];
    protected bool $timestamps = true;
    protected bool $softDeletes = false;

    public function find(int|string $id): ?array
    {
        $sql = 'SELECT * FROM `' . $this->table . '` WHERE `' . $this->primaryKey . '` = ?';
        if ($this->softDeletes) $sql .= ' AND deleted_at IS NULL';
        $sql .= ' LIMIT 1';
        return Database::fetch($sql, [$id]);
    }

    public function all(string $orderBy = 'id DESC'): array
    {
        $sql = 'SELECT * FROM `' . $this->table . '`';
        if ($this->softDeletes) $sql .= ' WHERE deleted_at IS NULL';
        $sql .= ' ORDER BY ' . $orderBy;
        return Database::fetchAll($sql);
    }

    public function create(array $data): int
    {
        $data = $this->filter($data);
        if ($this->timestamps) {
            $data['created_at'] = date('Y-m-d H:i:s');
            $data['updated_at'] = date('Y-m-d H:i:s');
        }
        return Database::insert($this->table, $data);
    }

    public function update(int|string $id, array $data): bool
    {
        $data = $this->filter($data);
        if ($this->timestamps) {
            $data['updated_at'] = date('Y-m-d H:i:s');
        }
        return Database::update($this->table, $data, '`' . $this->primaryKey . '` = ?', [$id]) >= 0;
    }

    public function delete(int|string $id): void
    {
        if ($this->softDeletes) {
            Database::update($this->table, ['deleted_at' => date('Y-m-d H:i:s')], '`' . $this->primaryKey . '` = ?', [$id]);
        } else {
            Database::delete($this->table, '`' . $this->primaryKey . '` = ?', [$id]);
        }
    }

    public function filter(array $data): array
    {
        if ($this->fillable === []) {
            return $data;
        }
        return array_intersect_key($data, array_flip($this->fillable));
    }

    public function query(string $sql, array $params = []): array
    {
        return Database::fetchAll($sql, $params);
    }
}
