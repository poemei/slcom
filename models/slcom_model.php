<?php
declare(strict_types=1);
/* [AI:GPT-6.2 | 2026-12-02] */

/** Relay persistence and module-owned database lifecycle. */
final class slcom_model extends model
{
    private const VERSION = '1.0.5';
    private const SCHEMA_VERSION = '1.0.3';
    private const STATE_TABLE = 'slcom_schema';
    private const RELAY_TABLE = 'slcom_relays';
    private const TABLES = [self::STATE_TABLE, self::RELAY_TABLE, 'slcom_commands', 'slcom_subscribers', 'slcom_distribution'];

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
        foreach ([self::STATE_TABLE, self::RELAY_TABLE] as $table) {
            if (!$this->tableExists($table)) {
                return 'missing';
            }
        }
        $current = $this->schemaVersion();
        if ($current === null) {
            return 'invalid';
        }
        if ($current === self::SCHEMA_VERSION) {
            return $this->tableExists('slcom_commands') && $this->tableExists('slcom_subscribers') && $this->tableExists('slcom_distribution') ? 'current' : 'invalid';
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
        $this->query('DELETE FROM slcom_subscribers');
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

    /* [AI:GPT-6.2 | 2026-12-02] */
    /** Enqueue a ping for a specific existing relay and its current owner. */
    public function queue_ping(int $id): string
    {
        $relay = $this->fetch('SELECT id, owner_uuid FROM slcom_relays WHERE id = :id AND shard = :shard',
            ['id' => $id, 'shard' => 'Production']);
        if (!$relay) {
            throw new RuntimeException('Relay not found.');
        }
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 15) | 64);
        $bytes[8] = chr((ord($bytes[8]) & 63) | 128);
        $uuid = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
        $this->query(
            "INSERT INTO slcom_commands (command_uuid, relay_id, relay_owner_uuid, command, created_at)
             VALUES (:uuid, :id, :owner, 'ping', UTC_TIMESTAMP())",
            ['uuid' => $uuid, 'id' => $id, 'owner' => $relay['owner_uuid']]
        );
        return $uuid;
    }

    /** Return one pending command; delivery is retried until acknowledged. */
    public function pending_command(array $relay, bool $distribution = false): ?array
    {
        $row = $this->fetch(
            "SELECT c.command_uuid AS id, c.command AS action, d.avatar_uuid AS avatar, d.message
             FROM slcom_commands c JOIN slcom_relays r ON r.id = c.relay_id
             LEFT JOIN slcom_distribution d ON d.command_uuid = c.command_uuid
             LEFT JOIN slcom_subscribers s ON s.avatar_uuid = d.avatar_uuid
             WHERE r.object_uuid = :object AND r.owner_uuid = :owner
               AND c.relay_owner_uuid = r.owner_uuid AND c.acknowledged_at IS NULL
               AND (c.command = 'ping' OR (:distribution = 1 AND c.command = 'distribute' AND s.subscribed = 1))
             ORDER BY c.created_at, c.command_uuid LIMIT 1",
            ['object' => $relay['object_uuid'], 'owner' => $relay['owner_uuid'], 'distribution' => $distribution ? 1 : 0]
        );
        return $row ?: null;
    }

    /** Record a PONG idempotently, scoped to authenticated relay identity. */
    public function acknowledge_ping(array $relay, string $uuid): bool
    {
        $params = ['uuid' => $uuid, 'object' => $relay['object_uuid'], 'owner' => $relay['owner_uuid']];
        $this->query(
            "UPDATE slcom_commands c JOIN slcom_relays r ON r.id = c.relay_id
             SET c.acknowledged_at = COALESCE(c.acknowledged_at, UTC_TIMESTAMP())
             WHERE c.command_uuid = :uuid AND r.object_uuid = :object
               AND r.owner_uuid = :owner AND c.relay_owner_uuid = r.owner_uuid AND c.command = 'ping'",
            $params
        );
        return (bool) $this->fetch(
            "SELECT c.command_uuid FROM slcom_commands c JOIN slcom_relays r ON r.id = c.relay_id
             WHERE c.command_uuid = :uuid AND r.object_uuid = :object
               AND r.owner_uuid = :owner AND c.relay_owner_uuid = r.owner_uuid
               AND c.command = 'ping' AND c.acknowledged_at IS NOT NULL",
            $params
        );
    }

    /* [AI:GPT-6.2 | 2026-12-02] */
    /** Queue an announcement for each currently opted-in avatar. */
    public function queue_distribution(int $id, string $message): int
    {
        $relay = $this->fetch('SELECT id, owner_uuid FROM slcom_relays WHERE id = :id AND shard = :shard',
            ['id' => $id, 'shard' => 'Production']);
        if (!$relay) {
            throw new RuntimeException('Relay not found.');
        }
        $recipients = $this->fetchAll('SELECT avatar_uuid FROM slcom_subscribers WHERE subscribed = 1') ?: [];
        $count = 0;
        foreach ($recipients as $recipient) {
            $bytes = random_bytes(16);
            $bytes[6] = chr((ord($bytes[6]) & 15) | 64);
            $bytes[8] = chr((ord($bytes[8]) & 63) | 128);
            $uuid = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
            $this->query('START TRANSACTION');
            try {
                $this->query(
                    "INSERT INTO slcom_commands (command_uuid, relay_id, relay_owner_uuid, command, created_at)
                     VALUES (:uuid, :id, :owner, 'distribute', UTC_TIMESTAMP())",
                    ['uuid' => $uuid, 'id' => $id, 'owner' => $relay['owner_uuid']]
                );
                $this->query(
                    'INSERT INTO slcom_distribution (command_uuid, avatar_uuid, message) VALUES (:uuid, :avatar, :message)',
                    ['uuid' => $uuid, 'avatar' => $recipient['avatar_uuid'], 'message' => $message]
                );
                $this->query('COMMIT');
                ++$count;
            } catch (Throwable $exception) {
                $this->query('ROLLBACK');
                throw $exception;
            }
        }
        return $count;
    }

    /** Acknowledge an IM attempt, not confirmed recipient delivery. */
    public function acknowledge_distribution(array $relay, string $uuid): bool
    {
        $params = ['uuid' => $uuid, 'object' => $relay['object_uuid'], 'owner' => $relay['owner_uuid']];
        $this->query(
            "UPDATE slcom_commands c JOIN slcom_relays r ON r.id = c.relay_id
             SET c.acknowledged_at = COALESCE(c.acknowledged_at, UTC_TIMESTAMP())
             WHERE c.command_uuid = :uuid AND r.object_uuid = :object
               AND r.owner_uuid = :owner AND c.relay_owner_uuid = r.owner_uuid AND c.command = 'distribute'",
            $params
        );
        return (bool) $this->fetch(
            "SELECT c.command_uuid FROM slcom_commands c JOIN slcom_relays r ON r.id = c.relay_id
             WHERE c.command_uuid = :uuid AND r.object_uuid = :object
               AND r.owner_uuid = :owner AND c.relay_owner_uuid = r.owner_uuid
               AND c.command = 'distribute' AND c.acknowledged_at IS NOT NULL",
            $params
        );
    }
    /* [End AI:GPT-6.2] */

    /** Recent command history for the protected administration view. */
    public function get_commands(): array
    {
        return $this->fetchAll(
            'SELECT c.command_uuid, c.command, c.created_at, c.acknowledged_at, r.object_name
             FROM slcom_commands c JOIN slcom_relays r ON r.id = c.relay_id
             ORDER BY c.created_at DESC, c.command_uuid DESC LIMIT 50'
        ) ?: [];
    }
    /* [End AI:GPT-6.2] */

    /* [AI:GPT-6.2 | 2026-12-02] */
    /** Apply explicit subscription state; retry of the same request is idempotent. */
    public function set_subscription(string $avatar, string $request, bool $subscribed): void
    {
        $this->query(
            'INSERT INTO slcom_subscribers (avatar_uuid, subscribed, last_request_uuid, created_at, updated_at)
             VALUES (:avatar, :subscribed, :request, UTC_TIMESTAMP(), UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE
                 updated_at = IF(last_request_uuid = VALUES(last_request_uuid), updated_at, UTC_TIMESTAMP()),
                 subscribed = IF(last_request_uuid = VALUES(last_request_uuid), subscribed, VALUES(subscribed)),
                 last_request_uuid = VALUES(last_request_uuid)',
            ['avatar' => $avatar, 'subscribed' => $subscribed ? 1 : 0, 'request' => $request]
        );
    }

    /** Read subscription status for a verified HUD owner. */
    public function subscription_status(string $avatar): bool
    {
        $row = $this->fetch('SELECT subscribed FROM slcom_subscribers WHERE avatar_uuid = :avatar',
            ['avatar' => $avatar]);
        return (int) ($row['subscribed'] ?? 0) === 1;
    }

    /** List current subscribers and explicit opt-outs for administration. */
    public function get_subscribers(): array
    {
        return $this->fetchAll('SELECT avatar_uuid, subscribed, created_at, updated_at
            FROM slcom_subscribers ORDER BY updated_at DESC, avatar_uuid') ?: [];
    }

    /** Count active subscriptions. */
    public function subscriber_count(): int
    {
        $row = $this->fetch('SELECT COUNT(*) AS total FROM slcom_subscribers WHERE subscribed = 1');
        return (int) ($row['total'] ?? 0);
    }
    /* [End AI:GPT-6.2] */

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
