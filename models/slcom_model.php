<?php
declare(strict_types=1);
/* [AI:GPT-6.2 | 2026-12-02] */

/** Relay persistence and module-owned database lifecycle. */
final class slcom_model extends model
{
    private const VERSION = '1.0.1';
    private const SCHEMA_VERSION = '1.0.0';
    private const STATE_TABLE = 'slcom_schema';
    private const RELAY_TABLE = 'slcom_relays';
    private const TABLES = [self::STATE_TABLE, self::RELAY_TABLE];

    /** Return module information. */
    public function getModuleInformation(): array
    {
        return [
            'name' => 'Second Life Communications',
            'slug' => 'slcom',
            'version' => self::VERSION,
            'schema_version' => self::SCHEMA_VERSION,
            'tables' => self::TABLES,
        ];
    }

    /** Determine schema state. */
    public function databaseState(): string
    {
        foreach (self::TABLES as $table) {
            if (!$this->tableExists($table)) {
                return 'missing';
            }
        }
        $current = $this->schemaVersion();
        if ($current === null) {
            return 'invalid';
        }
        if ($current === self::SCHEMA_VERSION) {
            return 'current';
        }
        return $this->patchFile($current, self::SCHEMA_VERSION) !== null ? 'update' : 'invalid';
    }

    /** Install missing schema without deleting relay records. */
    public function installSchema(): void
    {
        if ($this->databaseState() !== 'missing') {
            throw new RuntimeException('SLCOM schema installation is not required.');
        }
        $this->executeSqlFile(__DIR__ . '/../sql/schema.sql');
        if ($this->databaseState() !== 'current') {
            throw new RuntimeException('SLCOM schema installation could not be verified.');
        }
    }

    /** Execute an exact-version migration. */
    public function updateSchema(): void
    {
        if ($this->databaseState() !== 'update') {
            throw new RuntimeException('No SLCOM schema update is required.');
        }
        $current = $this->schemaVersion();
        $patch = $current === null ? null : $this->patchFile($current, self::SCHEMA_VERSION);
        if ($patch === null) {
            throw new RuntimeException('No valid SLCOM migration path exists.');
        }
        $this->executeSqlFile($patch);
        $this->query('UPDATE slcom_schema SET schema_version = :version WHERE id = 1',
            ['version' => self::SCHEMA_VERSION]);
        if ($this->databaseState() !== 'current') {
            throw new RuntimeException('SLCOM schema update could not be verified.');
        }
    }

    /** Delete module-owned records, retaining schema. */
    public function deleteData(): void
    {
        if ($this->databaseState() !== 'current') {
            throw new RuntimeException('SLCOM database schema must be current.');
        }
        $this->query('DELETE FROM slcom_relays');
    }

    /** Persist authenticated relay metadata with an atomic upsert. */
    public function heartbeat(array $relay): void
    {
        $this->query(
            'INSERT INTO slcom_relays (
                object_uuid, owner_uuid, object_name, region, shard, endpoint,
                first_seen, last_seen, heartbeat_count
            ) VALUES (
                :object_uuid, :owner_uuid, :object_name, :region, :shard, :endpoint,
                UTC_TIMESTAMP(), UTC_TIMESTAMP(), 1
            ) ON DUPLICATE KEY UPDATE
                owner_uuid = VALUES(owner_uuid),
                object_name = VALUES(object_name),
                region = VALUES(region),
                shard = VALUES(shard),
                endpoint = IF(:endpoint_supplied = 1, VALUES(endpoint), endpoint),
                last_seen = UTC_TIMESTAMP(),
                heartbeat_count = heartbeat_count + 1',
            [
                'object_uuid' => $relay['object_uuid'],
                'owner_uuid' => $relay['owner_uuid'],
                'object_name' => $relay['object_name'],
                'region' => $relay['region'],
                'shard' => $relay['shard'],
                'endpoint' => $relay['endpoint'] ?? null,
                'endpoint_supplied' => array_key_exists('endpoint', $relay) ? 1 : 0,
            ]
        );
    }

    /** List known relays. */
    public function get_relays(): array
    {
        return $this->fetchAll('SELECT * FROM slcom_relays ORDER BY last_seen DESC') ?: [];
    }

    /** Count known relays. */
    public function relay_count(): int
    {
        $row = $this->fetch('SELECT COUNT(*) AS total FROM slcom_relays');
        return (int) ($row['total'] ?? 0);
    }

    /** Read the installed schema version. */
    private function schemaVersion(): ?string
    {
        if (!$this->tableExists(self::STATE_TABLE)) {
            return null;
        }
        $row = $this->fetch('SELECT schema_version FROM slcom_schema WHERE id = 1 LIMIT 1');
        $version = is_array($row) ? trim((string) ($row['schema_version'] ?? '')) : '';
        return $this->validVersion($version) ? $version : null;
    }

    /** Validate a numeric schema version. */
    private function validVersion(string $version): bool
    {
        return preg_match('/^[0-9]+\.[0-9]+\.[0-9]+$/', $version) === 1;
    }

    /** Resolve an exact migration path. */
    private function patchFile(string $current, string $target): ?string
    {
        if (!$this->validVersion($current) || !$this->validVersion($target)
            || !version_compare($current, $target, '<')) {
            return null;
        }
        $file = __DIR__ . '/../sql/patches/' . $current . '-to-' . $target . '.sql';
        return is_file($file) && !is_link($file) ? $file : null;
    }

    /** Execute the module's simple semicolon-delimited SQL files. */
    private function executeSqlFile(string $file): void
    {
        if (!is_file($file) || is_link($file)) {
            throw new RuntimeException('SLCOM SQL file could not be located.');
        }
        $sql = file_get_contents($file);
        if (!is_string($sql) || trim($sql) === '') {
            throw new RuntimeException('SLCOM SQL file could not be read.');
        }
        // Ignore standalone block comments, including annotation markers.
        $sql = preg_replace('~^\s*/\*[^\n]*\*/\s*$~m', '', $sql);
        $statements = preg_split('/;\s*(?:\r?\n|$)/', $sql);
        if (!is_array($statements)) {
            throw new RuntimeException('SLCOM SQL file could not be parsed.');
        }
        foreach ($statements as $statement) {
            $statement = trim($statement);
            if ($statement !== '') {
                $this->query($statement);
            }
        }
    }

    /** Check a module-owned table. */
    private function tableExists(string $table): bool
    {
        if (!in_array($table, self::TABLES, true)) {
            return false;
        }
        return (bool) $this->fetch(
            'SELECT 1 FROM information_schema.tables
             WHERE table_schema = :schema AND table_name = :table_name LIMIT 1',
            ['schema' => DB_NAME, 'table_name' => $table]
        );
    }
}
/* [End AI:GPT-6.2] */
