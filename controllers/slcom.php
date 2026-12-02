<?php
declare(strict_types=1);
/* [AI:GPT-6.2 | 2026-12-02] */

/** Authenticated Second Life communications and module administration. */
final class slcom extends controller
{
    private const VERSION = '1.0.1';
    private const MAX_BODY_SIZE = 8192;
    private const LIFECYCLE_ACTIONS = ['install_sql', 'update_sql', 'delete_data', 'ping_relay'];

    /** Deny public module navigation. */
    public function index(array $params = []): never
    {
        $this->deny();
    }

    /** Protected module administration. */
    public function admin(array $params = []): void
    {
        $this->require_admin(7);
        $model = $this->model('slcom_model');
        $state = $model->databaseState();
        $error = null;
        $success = null;
        $ping_stage = 'administrative validation';

        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            $this->require_csrf();
            $action = $_POST['action'] ?? '';
            try {
                if (!is_string($action) || !in_array($action, self::LIFECYCLE_ACTIONS, true)) {
                    throw new InvalidArgumentException('Invalid administrative action.');
                }
                switch ($action) {
                    case 'ping_relay':
                        if ($state !== 'current') {
                            throw new RuntimeException('Current schema required.');
                        }
                        $id = filter_var($_POST['relay_id'] ?? null, FILTER_VALIDATE_INT,
                            ['options' => ['min_range' => 1]]);
                        if ($id === false || $id === null) {
                            throw new RuntimeException('Invalid relay ID.');
                        }
                        $this->ping_relay($model, $id, $ping_stage);
                        $success = 'Authenticated relay PONG verified.';
                        break;
                    case 'install_sql':
                        if ($state !== 'missing') {
                            throw new RuntimeException('Installation not required.');
                        }
                        $model->installSchema();
                        $success = 'Database schema installed.';
                        break;
                    case 'update_sql':
                        if ($state !== 'update') {
                            throw new RuntimeException('Update not required.');
                        }
                        $model->updateSchema();
                        $success = 'Database schema updated.';
                        break;
                    case 'delete_data':
                        if ($state !== 'current' || ($_POST['confirm'] ?? '') !== 'DELETE') {
                            throw new RuntimeException('Current schema and confirmation required.');
                        }
                        $model->deleteData();
                        $success = 'Module data deleted.';
                        break;
                }
            } catch (Throwable $exception) {
                error_log('[SLCOM] Administrative operation failed: ' . get_class($exception));
                $error = $action === 'ping_relay'
                    ? 'Relay ping failed: ' . $ping_stage . ' (' . get_class($exception) . ').'
                    : 'Administrative operation could not be completed.';
                if ($action === 'ping_relay') {
                    error_log('[SLCOM] ' . $error);
                }
                $success = null;
            }
            $state = $model->databaseState();
        }

        $this->view('admin/index', [
            'module' => [
                'name' => 'Second Life Communications',
                'slug' => 'slcom',
                'version' => self::VERSION,
                'schema_version' => '1.0.0',
            ],
            'database_state' => $state,
            'relay_count' => $state === 'current' ? $model->relay_count() : 0,
            'relays' => $state === 'current' ? $model->get_relays() : [],
            'csrf_token' => $this->csrf_token(),
            'error' => $error,
            'success' => $success,
        ]);
    }

    /** Admit authenticated requests and dispatch explicit actions only. */
    public function api(array $params = []): never
    {
        if ($params !== []) {
            $this->deny();
        }
        $this->authenticate();
        $request = $this->read_request();
        switch ($request['action']) {
            case 'heartbeat':
                $this->heartbeat($request);
            default:
                $this->deny();
        }
    }

    /** Fail closed unless the transport and shared credential are valid. */
    private function authenticate(): void
    {
        $secret = $this->relay_secret();
        if (!in_array(strtolower($_SERVER['HTTPS'] ?? ''), ['on', '1'], true)
            || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || ($_SERVER['HTTP_X_SECONDLIFE_SHARD'] ?? '') !== 'Production'
            || !$this->valid_uuid($_SERVER['HTTP_X_SECONDLIFE_OBJECT_KEY'] ?? '')
            || !$this->valid_uuid($_SERVER['HTTP_X_SECONDLIFE_OWNER_KEY'] ?? '')
        ) {
            $this->deny();
        }
        $credential = $_SERVER['HTTP_X_SLCOM_KEY'] ?? '';
        if ($secret === '' || $secret === 'YOUR_PRIVATE_API_KEY' || !hash_equals($secret, $credential)) {
            $this->deny();
        }
        $content_type = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
        if ($content_type !== 'application/json') {
            $this->deny();
        }
    }

    /* [AI:GPT-6.2 | 2026-12-02] */
    /** Private credential shared only with the relay. */
    private function relay_secret(): string
    {
        $secret = 'YOUR_PRIVATE_API_KEY';
        return $secret;
    }

    /** Send an authenticated, destination-pinned ping to a registered relay. */
    private function ping_relay(object $model, int $id, string &$stage): void
    {
        $stage = 'private credential configuration';
        $secret = $this->relay_secret();
        if ($secret === '' || $secret === 'YOUR_PRIVATE_API_KEY') {
            throw new RuntimeException('Private key not configured.');
        }
        $stage = 'relay database lookup';
        $relay = null;
        foreach ($model->get_relays() as $record) {
            if ((int) $record['id'] === $id) {
                $relay = $record;
                break;
            }
        }
        $stage = 'registered endpoint / UUID / shard validation';
        $endpoint = $relay['endpoint'] ?? null;
        $target = $relay['object_uuid'] ?? '';
        if (!$this->valid_endpoint($endpoint) || !$this->valid_uuid($target)
            || ($relay['shard'] ?? '') !== 'Production') {
            throw new RuntimeException('Relay endpoint not registered.');
        }
        $stage = 'heartbeat freshness validation';
        $last = strtotime(($relay['last_seen'] ?? '') . ' UTC');
        if ($last === false || time() - $last > 180 || $last > time() + 30) {
            throw new RuntimeException('Relay registration is stale.');
        }

        // Resolve and pin a public IPv4 address; do not follow redirects or proxies.
        $stage = 'DNS IPv4 resolution';
        $host = parse_url($endpoint, PHP_URL_HOST);
        $addresses = gethostbynamel($host);
        if (!$addresses) {
            throw new RuntimeException('Relay DNS resolution failed.');
        }
        $stage = 'public IPv4 destination validation';
        foreach ($addresses as $address) {
            if (!filter_var($address, FILTER_VALIDATE_IP,
                FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE)) {
                throw new RuntimeException('Non-public relay destination.');
            }
        }
        $stage = 'HMAC request construction';
        $nonce = bin2hex(random_bytes(16));
        $signed = time() . '|' . $nonce . '|' . $target . '|ping';
        $body = $signed . '|' . base64_encode(hash_hmac('sha256', $signed, $secret, true));
        $reply = '';
        $stage = 'PHP cURL initialization';
        $curl = curl_init($endpoint);
        if ($curl === false) {
            throw new RuntimeException('Unable to initialize relay transport.');
        }
        $stage = 'cURL secure transport configuration';
        $configured = curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => ['Content-Type: text/plain'],
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS_STR => 'HTTPS',
            CURLOPT_PROXY => '',
            CURLOPT_RESOLVE => [$host . ':12043:' . $addresses[0]],
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$reply): int {
                if (strlen($reply) + strlen($chunk) > 512) {
                    return 0;
                }
                $reply .= $chunk;
                return strlen($chunk);
            },
        ]);
        if (!$configured) {
            throw new RuntimeException('Secure transport configuration failed.');
        }
        $stage = 'outbound HTTPS request';
        $ok = curl_exec($curl);
        $errno = curl_errno($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        unset($curl);
        if ($ok === false) {
            $stage = 'outbound HTTPS transport (cURL error ' . $errno . ')';
            throw new RuntimeException('Relay transport failed.');
        }
        if ($status !== 200) {
            $stage = 'relay HTTP response (HTTP ' . $status . ')';
            throw new RuntimeException('Relay rejected request.');
        }
        $stage = 'PONG HMAC / nonce / UUID verification';
        $expected = 'pong|' . $nonce . '|' . $target;
        $expected .= '|' . base64_encode(hash_hmac('sha256', $expected, $secret, true));
        if (!hash_equals($expected, $reply)) {
            throw new RuntimeException('Relay PONG verification failed.');
        }
    }
    /* [End AI:GPT-6.2] */

    /** Read a bounded JSON object containing an action. */
    private function read_request(): array
    {
        $body = file_get_contents('php://input', false, null, 0, self::MAX_BODY_SIZE + 1);
        if ($body === false || $body === '' || strlen($body) > self::MAX_BODY_SIZE) {
            $this->deny();
        }
        try {
            $request = json_decode($body, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            $this->deny();
        }
        if (!is_array($request) || array_is_list($request) || !isset($request['action'])
            || !is_string($request['action'])) {
            $this->deny();
        }
        return $request;
    }

    /** Validate a non-null UUID. */
    private function valid_uuid(string $uuid): bool
    {
        return $uuid !== '00000000-0000-0000-0000-000000000000'
            && preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i', $uuid) === 1;
    }

    /** Collect relay metadata after authentication. */
    private function relay_metadata(): array
    {
        return [
            'object_uuid' => strtolower($_SERVER['HTTP_X_SECONDLIFE_OBJECT_KEY']),
            'owner_uuid' => strtolower($_SERVER['HTTP_X_SECONDLIFE_OWNER_KEY']),
            'object_name' => $this->header_text($_SERVER['HTTP_X_SECONDLIFE_OBJECT_NAME'] ?? ''),
            'region' => $this->header_text($_SERVER['HTTP_X_SECONDLIFE_REGION'] ?? ''),
            'shard' => $_SERVER['HTTP_X_SECONDLIFE_SHARD'],
        ];
    }

    /** Bound descriptive UTF-8 headers to the schema length. */
    private function header_text(string $value): string
    {
        if (!preg_match('//u', $value)) {
            return '';
        }
        $characters = preg_split('//u', trim($value), -1, PREG_SPLIT_NO_EMPTY);
        return implode('', array_slice($characters ?: [], 0, 255));
    }

    /** Persist a heartbeat before acknowledging it. */
    private function heartbeat(array $request): never
    {
        /* [AI:GPT-6.2 | 2026-12-02] */
        $relay = $this->relay_metadata();
        if (array_key_exists('endpoint', $request)) {
            $endpoint = $request['endpoint'];
            if ($endpoint !== null && !$this->valid_endpoint($endpoint)) {
                $this->deny();
            }
            $relay['endpoint'] = $endpoint;
        }
        /* [End AI:GPT-6.2] */
        try {
            $this->model('slcom_model')->heartbeat($relay);
        } catch (Throwable $exception) {
            error_log('[SLCOM] Heartbeat persistence failed: ' . get_class($exception));
            $this->respond(['status' => 'error', 'service' => 'SLCOM', 'action' => 'heartbeat'], 500);
        }
        $this->respond([
            'status' => 'success',
            'service' => 'SLCOM',
            'version' => self::VERSION,
            'action' => 'heartbeat',
            'persisted' => true,
            'endpoint_registered' => isset($relay['endpoint']),
            'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
        ]);
    }

    /* [AI:GPT-6.2 | 2026-12-02] */
    /**
     * Validate the structure of a simulator-issued HTTPS capability URL.
     * Registration only: outbound requests require additional destination checks.
     */
    private function valid_endpoint(mixed $endpoint): bool
    {
        return is_string($endpoint)
            && strlen($endpoint) <= 512
            && preg_match(
                '~\Ahttps://(?:[a-z0-9-]+\.)+(?:lindenlab\.com|secondlife\.io):12043/cap/'
                . '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/?\z~i',
                $endpoint
            ) === 1;
    }
    /* [End AI:GPT-6.2] */

    /** Send JSON without caching. */
    private function respond(array $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        echo json_encode($data, JSON_UNESCAPED_SLASHES);
        exit;
    }

    /** Refuse unauthorized requests without diagnostics. */
    private function deny(): never
    {
        http_response_code(403);
        header('Cache-Control: no-store');
        header('Content-Length: 0');
        exit;
    }
}
/* [End AI:GPT-6.2] */
