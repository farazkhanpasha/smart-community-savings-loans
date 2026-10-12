<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

$pdo = db();

$dbName    = $pdo->query('SELECT DATABASE()')->fetchColumn();
$mysqlVer  = $pdo->query('SELECT VERSION()')->fetchColumn();
$phpVer    = phpversion();

?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Environment Test — <?= e(APP_NAME) ?></title>
<style>
  body { font-family: system-ui, sans-serif; background:#0f172a; color:#e2e8f0;
         padding:40px; max-width:720px; margin:auto; }
  h1   { color:#38bdf8; }
  .ok  { color:#22c55e; font-weight:600; }
  .row { display:flex; justify-content:space-between; padding:10px 0;
         border-bottom:1px solid #1e293b; }
  .label { color:#94a3b8; }
  code { background:#1e293b; padding:2px 6px; border-radius:4px; }
</style>
</head>
<body>
  <h1>✅ Environment test passed</h1>
  <p>If you see this page, PHP, MySQL, PDO, and your project config are all working.</p>

  <div class="row"><span class="label">App name</span>       <code><?= e(APP_NAME) ?></code></div>
  <div class="row"><span class="label">App version</span>    <code><?= e(APP_VERSION) ?></code></div>
  <div class="row"><span class="label">PHP version</span>    <code><?= e($phpVer) ?></code></div>
  <div class="row"><span class="label">MySQL version</span>  <code><?= e($mysqlVer) ?></code></div>
  <div class="row"><span class="label">Connected DB</span>   <code><?= e($dbName) ?></code></div>
  <div class="row"><span class="label">BASE_URL</span>       <code><?= e(BASE_URL) ?></code></div>
  <div class="row"><span class="label">Upload path</span>    <code><?= e(UPLOAD_PATH) ?></code></div>

  <p style="margin-top:30px;" class="ok">Status: all systems nominal.</p>
</body>
</html>