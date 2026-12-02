<?php
declare(strict_types=1);
/* [AI:GPT-6.2 | 2026-12-02] */

/** Authenticated Second Life communications and module administration. */
final class slcom extends controller
{
    private const VERSION = '1.0.5';
    private const MAX_BODY_SIZE = 8192;
    private const LIFECYCLE_ACTIONS = ['install_sql', 'update_sql', 'delete_data', 'ping_relay', 'distribute', 'hud_pair'];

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
        $hud_token = null;
        $ping_stage = 'administrative validation';

        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            $this->require_csrf();
            $action = $_POST['action'] ?? '';
            try {
                if (!is_string($action) || !in_array($action, self::LIFECYCLE_ACTIONS, true)) {
                    throw new InvalidArgumentException('Invalid administrative action.');
                }
                switch ($action) {
                    case 'hud_pair':
                        $avatar = $_POST['avatar_uuid'] ?? '';
                        if (!is_string($avatar) || !$this->valid_uuid($avatar)) {
                            throw new RuntimeException('Invalid avatar UUID.');
                        }
                        $hud_token = $this->hud_token(strtolower($avatar));
                        $success = 'HUD pairing code generated. Send it privately to the verified avatar.';
                        break;
                    case 'distribute':
                        if ($state !== 'current') {
                            throw new RuntimeException('Current schema required.');
                        }
                        $id = filter_var($_POST['relay_id'] ?? null, FILTER_VALIDATE_INT,
                            ['options' => ['min_range' => 1]]);
                        $message = $_POST['message'] ?? '';
                        if ($id === false || $id === null || !is_string($message)
                            || trim($message) === '' || strlen($message) > 600
                            || !preg_match('//u', $message)) {
                            throw new RuntimeException('Invalid announcement.');
                        }
                        $count = $model->queue_distribution($id, trim($message));
                        $success = $count . ' announcement deliveries queued.';
                        break;
                    case 'ping_relay':
                        if ($state !== 'current') {
                            throw new RuntimeException('Current schema required.');
                        }
                        $id = filter_var($_POST['relay_id'] ?? null, FILTER_VALIDATE_INT,
                            ['options' => ['min_range' => 1]]);
                        if ($id === false || $id === null) {
                            throw new RuntimeException('Invalid relay ID.');
                        }
                        $ping_stage = 'queue persistence';
                        $command = $model->queue_ping($id);
                        $success = 'PING queued: ' . $command . '. Awaiting relay PONG.';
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
                'schema_version' => '1.0.3',
            ],
            'database_state' => $state,
            'relay_count' => $state === 'current' ? $model->relay_count() : 0,
            'relays' => $state === 'current' ? $model->get_relays() : [],
            'commands' => $state === 'current' ? $model->get_commands() : [],
            'subscribers' => $state === 'current' ? $model->get_subscribers() : [],
            'subscriber_count' => $state === 'current' ? $model->subscriber_count() : 0,
            'hud_token' => $hud_token,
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

    /* [AI:GPT-6.2 | 2026-12-02] */
    /** Avatar-scoped HUD credential, separate from relay authentication. */
    private function hud_token(string $avatar): string
    {
        $secret = $this->relay_secret();
        if ($secret === '' || $secret === 'YOUR_PRIVATE_API_KEY') {
            throw new RuntimeException('Private key not configured.');
        }
        return hash_hmac('sha256', 'slcom:hud:v1:' . $avatar, $secret);
    }

    /** Public HUD endpoint; only avatar-scoped operations are permitted. */
    public function hud(array $params = []): never
    {
        if ($params !== []
            || !in_array(strtolower($_SERVER['HTTPS'] ?? ''), ['on', '1'], true)
            || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || ($_SERVER['HTTP_X_SECONDLIFE_SHARD'] ?? '') !== 'Production'
            || !$this->valid_uuid($_SERVER['HTTP_X_SECONDLIFE_OBJECT_KEY'] ?? '')
            || !$this->valid_uuid($_SERVER['HTTP_X_SECONDLIFE_OWNER_KEY'] ?? '')
            || strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') {
            $this->deny();
        }
        $avatar = strtolower($_SERVER['HTTP_X_SECONDLIFE_OWNER_KEY']);
        $request = $this->read_request();
        $action = $request['action'];
        $token = $_SERVER['HTTP_X_SLCOM_HUD'] ?? '';
        try {
            if (!hash_equals($this->hud_token($avatar), $token)) {
                $this->deny();
            }
            $model = $this->model('slcom_model');
            if ($model->databaseState() !== 'current') {
                $this->respond(['status' => 'error', 'service' => 'SLCOM-HUD'], 503);
            }
            if (in_array($action, ['subscribe', 'unsubscribe'], true)) {
                $id = $request['id'] ?? null;
                if (!is_string($id) || !$this->valid_uuid($id)) {
                    $this->deny();
                }
                $model->set_subscription($avatar, strtolower($id), $action === 'subscribe');
            } elseif ($action !== 'menu' && $action !== 'status') {
                $this->deny();
            }
            $subscribed = $model->subscription_status($avatar);
            $this->respond([
                'status' => 'success',
                'service' => 'SLCOM-HUD',
                'action' => $action,
                'subscribed' => $subscribed,
                'menu' => [
                    ['label' => $subscribed ? 'Unsubscribe' : 'Subscribe',
                     'action' => $subscribed ? 'unsubscribe' : 'subscribe'],
                    ['label' => 'Status', 'action' => 'status'],
                ],
            ]);
        } catch (Throwable $exception) {
            error_log('[SLCOM] HUD request failed: ' . get_class($exception));
            $this->respond(['status' => 'error', 'service' => 'SLCOM-HUD'], 500);
        }
    }
    /* [End AI:GPT-6.2] */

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
            $model = $this->model('slcom_model');
            $model->heartbeat($relay);
            $command = null;
            $acknowledged = null;
            $subscriber_ack = null;
            $distribution_ack = null;
            // Legacy scripts still receive an ordinary heartbeat response.
            if (($request['queue_protocol'] ?? null) === '1') {
                if ($model->databaseState() === 'current') {
                    if (array_key_exists('pong', $request)) {
                        $pong = $request['pong'];
                        if (!is_string($pong) || !$this->valid_uuid($pong)) {
                            $this->deny();
                        }
                        if ($model->acknowledge_ping($relay, $pong)) {
                            $acknowledged = $pong;
                        }
                    }
                    /* [AI:GPT-6.2 | 2026-12-02] */
                    if (array_key_exists('subscriber', $request)) {
                        $subscription = $request['subscriber'];
                        if (!is_array($subscription)
                            || !is_string($subscription['id'] ?? null)
                            || !is_string($subscription['avatar'] ?? null)
                            || !$this->valid_uuid($subscription['id'])
                            || !$this->valid_uuid($subscription['avatar'])
                            || !in_array($subscription['action'] ?? null, ['subscribe', 'unsubscribe'], true)) {
                            $this->deny();
                        }
                        $model->set_subscription(strtolower($subscription['avatar']),
                            strtolower($subscription['id']), $subscription['action'] === 'subscribe');
                        $subscriber_ack = $subscription['id'];
                    }
                    /* [End AI:GPT-6.2] */
                    $distribution = ($request['distribution_protocol'] ?? null) === '1';
                    if ($distribution && array_key_exists('distribution_ack', $request)) {
                        $attempt = $request['distribution_ack'];
                        if (!is_string($attempt) || !$this->valid_uuid($attempt)) {
                            $this->deny();
                        }
                        if ($model->acknowledge_distribution($relay, $attempt)) {
                            $distribution_ack = $attempt;
                        }
                    }
                    $command = $model->pending_command($relay, $distribution);
                }
            }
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
            'queue_ready' => ($request['queue_protocol'] ?? null) === '1' && $model->databaseState() === 'current',
            'command' => $command,
            'acknowledged' => $acknowledged,
            'subscriber_ack' => $subscriber_ack,
            'distribution_ack' => $distribution_ack,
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
