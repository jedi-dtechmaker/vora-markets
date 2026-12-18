<?php
declare(strict_types=1);
session_start();
$config = require __DIR__ . '/config.php';
$pdo = null; $dbError = null;
try {
    $pdo = new PDO(sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $config['db_host'], $config['db_name']), $config['db_user'], $config['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (Throwable $e) { $dbError = 'Database connection is not available.'; }
if (empty($_SESSION['vora_admin_csrf'])) $_SESSION['vora_admin_csrf'] = bin2hex(random_bytes(24));
$csrf = $_SESSION['vora_admin_csrf'];
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) $error = 'Your session expired. Please try again.';
    elseif (($_POST['action'] ?? '') === 'logout') { session_destroy(); header('Location: /admin/'); exit; }
    elseif (($_POST['action'] ?? '') === 'login') {
        $username = trim((string)($_POST['username'] ?? '')); $password = (string)($_POST['password'] ?? '');
        if (hash_equals((string)$config['admin_user'], $username) && password_verify($password, (string)$config['admin_password_hash'])) { session_regenerate_id(true); $_SESSION['vora_admin'] = true; header('Location: /admin/'); exit; }
        $error = 'Invalid username or password.';
    }
}
$loggedIn = !empty($_SESSION['vora_admin']);
function h(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function numberValue(?array $row): int { return (int)($row['value'] ?? 0); }
$stats = ['signups'=>0,'visits'=>0,'countries'=>0,'today'=>0]; $locations = []; $recent = [];
if ($loggedIn && $pdo) {
    try {
        $stats['signups'] = numberValue($pdo->query('SELECT COUNT(*) value FROM waitlist_signups')->fetch());
        $stats['visits'] = numberValue($pdo->query('SELECT COUNT(*) value FROM site_visits')->fetch());
        $stats['countries'] = numberValue($pdo->query("SELECT COUNT(DISTINCT NULLIF(country,'')) value FROM site_visits")->fetch());
        $stats['today'] = numberValue($pdo->query('SELECT COUNT(*) value FROM site_visits WHERE visited_at >= CURRENT_DATE')->fetch());
        $locations = $pdo->query("SELECT COALESCE(NULLIF(country,''),'Unknown') country, COUNT(*) visits, COUNT(DISTINCT NULLIF(ip_hash,'')) visitors FROM site_visits GROUP BY country ORDER BY visits DESC LIMIT 15")->fetchAll();
        $recent = $pdo->query('SELECT full_name,email,category,country,business_name,created_at FROM waitlist_signups ORDER BY created_at DESC LIMIT 100')->fetchAll();
    } catch (Throwable $e) { $dbError = 'The database tables are missing or could not be queried.'; }
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>VoraMarket Admin</title><style>
:root{font-family:Inter,system-ui,sans-serif;color:#111827;background:#f9faf7}*{box-sizing:border-box}body{margin:0}.shell{max-width:1180px;margin:auto;padding:30px 20px}.top{display:flex;justify-content:space-between;align-items:center;margin-bottom:30px}.brand{display:flex;align-items:center;gap:12px;color:#064e3b;font-weight:800;font-size:22px}.brand img{width:42px;height:42px;object-fit:contain}.button{border:0;border-radius:999px;padding:11px 18px;background:#064e3b;color:white;font-weight:700;cursor:pointer}.card{background:#fff;border:1px solid #dbe8e2;border-radius:18px;padding:22px;box-shadow:0 5px 20px #064e3b0d}.login{max-width:440px;margin:12vh auto}.login h1{margin-top:0;color:#064e3b}label{display:block;font-weight:700;margin:16px 0 7px}input{width:100%;padding:13px;border:1px solid #cbded4;border-radius:9px;font:inherit}.error{color:#a02929;background:#fff0f0;padding:12px;border-radius:9px;margin:14px 0}.muted{color:#65727a}.grid{display:grid;grid-template-columns:repeat(4,1fr);gap:16px;margin-bottom:24px}.metric strong{display:block;font-size:32px;color:#064e3b;margin-top:9px}.tables{display:grid;grid-template-columns:1fr 2fr;gap:20px}.table-wrap{overflow:auto}table{border-collapse:collapse;width:100%;font-size:14px}th,td{text-align:left;padding:12px 9px;border-bottom:1px solid #e4ece7;white-space:nowrap}th{color:#315649;font-size:12px;text-transform:uppercase;letter-spacing:.05em}.empty{padding:20px 0;color:#68777c}@media(max-width:800px){.grid{grid-template-columns:repeat(2,1fr)}.tables{grid-template-columns:1fr}.top{align-items:flex-start;gap:15px}.top form{margin-top:5px}}
</style></head><body><main class="shell">
<?php if (!$loggedIn): ?><section class="card login"><div class="brand"><img src="/images/voramarket-logo.png" alt="">VoraMarket</div><h1>Admin dashboard</h1><p class="muted">Monitor waitlist signups and platform traffic.</p><?php if ($error): ?><div class="error"><?=h($error)?></div><?php endif; ?><?php if ($dbError): ?><div class="error"><?=h($dbError)?></div><?php endif; ?><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="login"><label for="username">Username</label><input id="username" name="username" autocomplete="username" required><label for="password">Password</label><input id="password" type="password" name="password" autocomplete="current-password" required><p><button class="button" type="submit">Sign in</button></p></form></section>
<?php else: ?><header class="top"><div class="brand"><img src="/images/voramarket-logo.png" alt="">VoraMarket <span class="muted" style="font-size:14px;font-weight:500">Admin</span></div><form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="logout"><button class="button" type="submit">Sign out</button></form></header><?php if ($dbError): ?><div class="error"><?=h($dbError)?></div><?php endif; ?><div class="grid"><div class="card metric">Waitlist signups<strong><?=number_format($stats['signups'])?></strong></div><div class="card metric">Total page visits<strong><?=number_format($stats['visits'])?></strong></div><div class="card metric">Visits today<strong><?=number_format($stats['today'])?></strong></div><div class="card metric">Countries reached<strong><?=number_format($stats['countries'])?></strong></div></div><div class="tables"><section class="card"><h2>Top locations</h2><p class="muted">Visits grouped by detected country.</p><div class="table-wrap"><table><thead><tr><th>Location</th><th>Visits</th><th>Visitors</th></tr></thead><tbody><?php foreach ($locations as $row): ?><tr><td><?=h((string)$row['country'])?></td><td><?=number_format((int)$row['visits'])?></td><td><?=number_format((int)$row['visitors'])?></td></tr><?php endforeach; ?></tbody></table><?php if (!$locations): ?><p class="empty">No visit data yet.</p><?php endif; ?></div></section><section class="card"><h2>Recent signups</h2><p class="muted">Latest 100 waitlist entries.</p><div class="table-wrap"><table><thead><tr><th>Name</th><th>Email</th><th>Type</th><th>Country</th><th>Business</th><th>Joined</th></tr></thead><tbody><?php foreach ($recent as $row): ?><tr><td><?=h((string)$row['full_name'])?></td><td><?=h((string)$row['email'])?></td><td><?=h((string)$row['category'])?></td><td><?=h((string)$row['country'])?></td><td><?=h((string)($row['business_name'] ?: '—'))?></td><td><?=h((string)$row['created_at'])?></td></tr><?php endforeach; ?></tbody></table><?php if (!$recent): ?><p class="empty">No signups yet.</p><?php endif; ?></div></section></div><?php endif; ?></main></body></html>
