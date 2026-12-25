<?php

declare(strict_types=1);

namespace PODStudioLicense;

use PDO;

final class Database
{
    public readonly PDO $pdo;
    public readonly bool $sqlite;

    public function __construct(Config $config)
    {
        $this->pdo = new PDO($config->dsn, $config->dbUser, $config->dbPass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 15, // SQLite: busy timeout in seconds, active before any statement runs.
        ]);
        $this->sqlite = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
        if ($this->sqlite) {
            // busy_timeout must be set before journal_mode, which itself needs a lock under concurrency.
            $this->pdo->exec('PRAGMA busy_timeout = 15000');
            $this->pdo->exec('PRAGMA journal_mode = WAL');
            $this->pdo->exec('PRAGMA foreign_keys = ON');
        }
        $this->migrate();
    }

    /**
     * Runs $fn in a transaction that serializes writers, so two concurrent activations of the same
     * licence can never both pass the activation limit check.
     *
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    public function exclusive(callable $fn): mixed
    {
        // SQLite: BEGIN IMMEDIATE takes the write lock up front. MySQL: callers lock the licence row
        // with SELECT ... FOR UPDATE (see lockClause()).
        $this->pdo->exec($this->sqlite ? 'BEGIN IMMEDIATE' : 'START TRANSACTION');
        try {
            $result = $fn();
            $this->pdo->exec('COMMIT');
            return $result;
        } catch (\Throwable $e) {
            $this->pdo->exec('ROLLBACK');
            throw $e;
        }
    }

    /**
     * Fetches one row and closes the cursor. An open SELECT cursor keeps an SQLite read transaction
     * alive; a following write would then fail immediately with SQLITE_BUSY under concurrency.
     *
     * @param array<int, mixed> $params
     * @return array<string, mixed>|null
     */
    public function one(string $sql, array $params): ?array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        $stmt->closeCursor();
        return $row ?: null;
    }

    /**
     * @param array<int, mixed> $params
     */
    public function scalar(string $sql, array $params): mixed
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $value = $stmt->fetchColumn();
        $stmt->closeCursor();
        return $value;
    }

    public function lockClause(): string
    {
        return $this->sqlite ? '' : ' FOR UPDATE';
    }

    private function migrate(): void
    {
        $id = $this->sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY';
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS licenses (
            id $id,
            public_id VARCHAR(32) NOT NULL UNIQUE,
            key_hash CHAR(64) NOT NULL UNIQUE,
            key_hint VARCHAR(8) NOT NULL,
            source VARCHAR(16) NOT NULL,
            purchase_ref VARCHAR(128) NULL,
            max_activations INT NOT NULL DEFAULT 1,
            entitlements TEXT NOT NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'active',
            note VARCHAR(255) NULL,
            created_at INT NOT NULL,
            revoked_at INT NULL
        )");
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS activations (
            id $id,
            license_id INT NOT NULL,
            install_id CHAR(36) NOT NULL UNIQUE,
            secret_hash CHAR(64) NOT NULL,
            site_url VARCHAR(255) NOT NULL,
            site_hash CHAR(64) NOT NULL,
            status VARCHAR(16) NOT NULL DEFAULT 'active',
            plugin_version VARCHAR(20) NULL,
            created_at INT NOT NULL,
            last_seen_at INT NOT NULL,
            released_at INT NULL
        )");
        $this->pdo->exec('CREATE INDEX IF NOT EXISTS act_license ON activations (license_id, status)');
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS events (
            id $id,
            license_id INT NULL,
            type VARCHAR(32) NOT NULL,
            detail VARCHAR(255) NULL,
            ip_hash CHAR(64) NOT NULL,
            created_at INT NOT NULL
        )");
        $this->pdo->exec('CREATE INDEX IF NOT EXISTS ev_ip ON events (ip_hash, created_at)');
    }
}
