<?php
declare(strict_types=1);

if (!theme::render('head', get_defined_vars())) {
    require APPROOT . '/views/inc/head.php';
}

$escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$tab = $_GET['tab'] ?? 'overview';
if (!is_string($tab) || !in_array($tab, ['overview', 'relays', 'subscribers', 'distribution', 'database'], true)) {
    $tab = 'overview';
}
?>
<style>
.slcom-tabs { display:flex; gap:12px; flex-wrap:wrap; margin:20px 0; border-bottom:1px solid #888; }
.slcom-tabs a { padding:10px; color:inherit; }
.slcom-tabs .active { font-weight:bold; border-bottom:3px solid #9662cb; }
.slcom-panel { padding:20px; border:1px solid #888; margin-bottom:20px; overflow-x:auto; }
.slcom-table { width:100%; border-collapse:collapse; }
.slcom-table td,.slcom-table th { padding:10px; text-align:left; border-bottom:1px solid #888; vertical-align:top; }
.slcom-error { border-left:4px solid #b22222; padding:12px; }
.slcom-success { border-left:4px solid #355e3b; padding:12px; }
</style>
<h1>Second Life Communications</h1>
<p>Sparkles Entertainment | SLCOM</p>
<nav class="slcom-tabs" aria-label="SLCOM Administration">
<?php foreach (['overview'=>'Overview','relays'=>'Relays (' . $relay_count . ')','subscribers'=>'Subscribers (' . ($subscriber_count ?? 0) . ')','distribution'=>'Distribution','database'=>'Database'] as $key=>$label): ?>
    <a href="/admin/slcom?tab=<?= $escape($key) ?>" class="<?= $tab === $key ? 'active' : '' ?>"><?= $escape($label) ?></a>
<?php endforeach; ?>
</nav>
<?php if ($error !== null): ?><p class="slcom-error" role="alert"><?= $escape($error) ?></p><?php endif; ?>
<?php if ($success !== null): ?><p class="slcom-success" role="status"><?= $escape($success) ?></p><?php endif; ?>
<?php if ($tab === 'overview'): ?>
<div class="slcom-panel">
<h2>Module Status</h2>
<table class="slcom-table">
<?php foreach ([
    'Module'=>$module['name'],
    'Version'=>$module['version'],
    'Schema Version'=>$module['schema_version'],
    'Database State'=>strtoupper($database_state),
    'Transport'=>'HTTPS / JSON',
    'Authentication'=>'Shared Secret',
    'Communications Endpoint'=>'/slcom/api',
    'Public Browser Access'=>'Denied by design'
] as $label=>$value): ?>
<tr><th><?= $escape($label) ?></th><td><?= $escape($value) ?></td></tr>
<?php endforeach; ?>
</table>
</div>
<div class="slcom-panel">
<h2>Communications Relays</h2>
<?php if ($database_state === 'current'): ?>
<a href="/admin/slcom?tab=relays"><?= $escape($relay_count) ?> Registered Relays</a><br>
<a href="/admin/slcom?tab=subscribers"><?= $escape($subscriber_count ?? 0) ?> Active Subscribers</a>
<?php else: ?><a href="/admin/slcom?tab=database">Manage Database</a><?php endif; ?>
</div>
<?php elseif ($tab === 'relays'): ?>
<div class="slcom-panel">
<h2>Registered Communications Relays</h2>
<p><a href="/admin/slcom?tab=relays">Refresh Relay Status</a></p>
<?php if ($database_state !== 'current'): ?>
<p>Database schema is not current.</p>
<?php elseif (!$relays): ?><p>No communications relays registered.</p>
<?php else: ?>
<table class="slcom-table">
<thead><tr><th>ID</th><th>Object</th><th>Region</th><th>Last Seen (UTC)</th><th>Heartbeats</th><th>Transport</th><th>Test</th></tr></thead>
<tbody>
<?php foreach ($relays as $relay): ?>
<tr>
<td><?= $escape($relay['id']) ?></td>
<td><strong><?= $escape($relay['object_name']) ?></strong><br>
<small>Object: <?= $escape($relay['object_uuid']) ?><br>Owner: <?= $escape($relay['owner_uuid']) ?></small></td>
<td><?= $escape($relay['region']) ?><br><?= $escape($relay['shard']) ?></td>
<td><?= $escape($relay['last_seen']) ?></td>
<td><?= $escape($relay['heartbeat_count']) ?></td>
<td>HTTPS polling</td>
<td>
<?php /* [AI:GPT-6.2 | 2026-12-02] */ ?>
<?php if (($relay['shard'] ?? '') === 'Production'): ?>
<form method="post" action="/admin/slcom?tab=relays">
<input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
<input type="hidden" name="action" value="ping_relay">
<input type="hidden" name="relay_id" value="<?= $escape($relay['id']) ?>">
<button type="submit">Ping Relay</button>
</form>
<?php else: ?>Unavailable<?php endif; ?>
<?php /* [End AI:GPT-6.2] */ ?>
</td>
</tr>
<?php endforeach; ?>
</tbody></table>
<?php endif; ?>
</div>
<?php if ($database_state === 'current'): ?>
<div class="slcom-panel">
<h2>Command History</h2>
<p>Refresh relay status to see acknowledged PONGs. A queued command is not a confirmed response.</p>
<table class="slcom-table">
<thead><tr><th>Command ID</th><th>Relay</th><th>Action</th><th>Queued (UTC)</th><th>Status</th><th>Acknowledged (UTC)</th></tr></thead>
<tbody>
<?php foreach (($commands ?? []) as $command): ?>
<tr>
<td><?= $escape($command['command_uuid']) ?></td>
<td><?= $escape($command['object_name']) ?></td>
<td><?= $escape(strtoupper($command['command'])) ?></td>
<td><?= $escape($command['created_at']) ?></td>
<td><?= empty($command['acknowledged_at']) ? 'QUEUED' : ($command['command'] === 'ping' ? 'PONG VERIFIED' : 'IM ATTEMPTED') ?></td>
<td><?= $escape($command['acknowledged_at'] ?? '—') ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
<?php endif; ?>
<?php elseif ($tab === 'distribution'): ?>
<div class="slcom-panel">
<h2>Distribute Announcement</h2>
<?php if ($database_state !== 'current'): ?>
<p>Database schema is not current.</p>
<?php elseif (!$relays || ($subscriber_count ?? 0) === 0): ?>
<p>A registered relay and active subscribers are required.</p>
<?php else: ?>
<p><?= $escape($subscriber_count) ?> active subscribers. Only opted-in avatars are eligible.</p>
<form method="post" action="/admin/slcom?tab=distribution">
<input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
<input type="hidden" name="action" value="distribute">
<label for="distribution-relay">Relay</label>
<select id="distribution-relay" name="relay_id" required>
<?php foreach ($relays as $relay): ?>
<?php if (($relay['shard'] ?? '') === 'Production'): ?>
<option value="<?= $escape($relay['id']) ?>"><?= $escape($relay['object_name']) ?></option>
<?php endif; ?>
<?php endforeach; ?>
</select>
<p><label for="distribution-message">Announcement (600 UTF-8 bytes maximum)</label></p>
<textarea id="distribution-message" name="message" maxlength="600" rows="5" required></textarea>
<p><button type="submit">Queue Announcement</button></p>
</form>
<p>See <a href="/admin/slcom?tab=relays">Command History</a> for IM attempts. An attempt does not confirm receipt.</p>
<?php endif; ?>
</div>
<?php elseif ($tab === 'subscribers'): ?>
<div class="slcom-panel">
<h2>Subscribers</h2>
<?php if ($database_state !== 'current'): ?>
<p>Database schema is not current.</p>
<?php else: ?>
<h3>Pair HUD</h3>
<form method="post" action="/admin/slcom?tab=subscribers">
<input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
<input type="hidden" name="action" value="hud_pair">
<label for="hud-avatar">Verified avatar UUID</label>
<input id="hud-avatar" name="avatar_uuid" required maxlength="36">
<button type="submit">Generate Pairing Code</button>
</form>
<?php if (!empty($hud_token)): ?>
<p>Send this code privately to the verified avatar only:</p>
<input type="text" readonly value="<?= $escape($hud_token) ?>" size="64" autocomplete="off">
<?php endif; ?>
<p><?= $escape($subscriber_count ?? 0) ?> active subscribers. <a href="/admin/slcom?tab=subscribers">Refresh</a></p>
<table class="slcom-table">
<thead><tr><th>Avatar UUID</th><th>Status</th><th>Updated (UTC)</th></tr></thead>
<tbody>
<?php foreach (($subscribers ?? []) as $subscriber): ?>
<tr>
<td><?= $escape($subscriber['avatar_uuid']) ?></td>
<td><?= (int) $subscriber['subscribed'] === 1 ? 'Subscribed' : 'Unsubscribed' ?></td>
<td><?= $escape($subscriber['updated_at']) ?></td>
</tr>
<?php endforeach; ?>
</tbody></table>
<?php endif; ?>
</div>
<?php else: ?>
<div class="slcom-panel">
<h2>Database Status</h2>
<p>Required schema: <?= $escape($module['schema_version']) ?></p>
<p>State: <?= $escape(strtoupper($database_state)) ?></p>
<p><code>slcom_schema</code>, <code>slcom_relays</code> and <code>slcom_commands</code>, <code>slcom_subscribers</code>, <code>slcom_distribution</code></p>
<h2>Schema Management</h2>
<?php if (in_array($database_state, ['missing','update'], true)): ?>
<form method="post" action="/admin/slcom?tab=database">
<input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
<input type="hidden" name="action" value="<?= $database_state === 'missing' ? 'install_sql' : 'update_sql' ?>">
<button type="submit"><?= $database_state === 'missing' ? 'Install SQL' : 'Update SQL' ?></button>
</form>
<?php elseif ($database_state === 'current'): ?><p>Database schema is current.</p>
<?php else: ?><p>Invalid schema state. Investigation required.</p><?php endif; ?>
</div>
<?php if ($database_state === 'current'): ?>
<div class="slcom-panel">
<h2>Data Management</h2>
<p>Deleting module data permanently removes relay, command and subscriber records but preserves the schema.</p>
<form method="post" action="/admin/slcom?tab=database">
<input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
<input type="hidden" name="action" value="delete_data">
<label for="slcom-confirm">Type DELETE to confirm:</label>
<input id="slcom-confirm" name="confirm" required pattern="DELETE" autocomplete="off">
<button type="submit">Delete Module Data</button>
</form>
</div>
<?php endif; ?>
<?php endif; 
if (!theme::render('foot', get_defined_vars())) {
    require APPROOT . '/views/inc/foot.php';
}
?>
