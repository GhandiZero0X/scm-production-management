<?php

declare(strict_types=1);

namespace Tests\Support\D2;

use CodeIgniter\Database\BaseConnection;

/**
 * In-memory fake BaseConnection boilerplate shared across D2 feature tests.
 */
abstract class AbstractFakeDbConnection extends BaseConnection
{
    public function __construct()
    {
    }

    public function initialize(): bool
    {
        return true;
    }

    public function connect(bool $persistent = false)
    {
        return $this;
    }

    public function reconnect()
    {
        return true;
    }

    protected function _close(): void
    {
    }

    public function setDatabase(string $databaseName): bool
    {
        return true;
    }

    public function getVersion(): string
    {
        return '18.0';
    }

    public function _escapeString(string $str): string
    {
        return addslashes($str);
    }

    protected function execute(string $sql)
    {
        return true;
    }

    protected function prepQuery(string $sql)
    {
        return $sql;
    }

    public function affectedRows(): int
    {
        return 1;
    }

    public function error(): array
    {
        return ['code' => 0, 'message' => ''];
    }

    public function insertID()
    {
        return 0;
    }

    protected function _listTables(bool $constrainByPrefix = false, ?string $tableName = null): array
    {
        return [];
    }

    protected function _listColumns($table = ''): array
    {
        return [];
    }

    protected function _fieldData(string $table): array
    {
        return [];
    }

    protected function _indexData(string $table): array
    {
        return [];
    }

    protected function _foreignKeyData(string $table): array
    {
        return [];
    }

    protected function _transBegin(): bool
    {
        return true;
    }

    protected function _transCommit(): bool
    {
        return true;
    }

    protected function _transRollback(): bool
    {
        return true;
    }
}
