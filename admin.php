<?php
/**
 * PhoneVault dashboard — devices, totals, recent uploads, downloads.
 * Single password, set below (or PHONEVAULT_ADMIN_HASH env as a password_hash).
 */
declare(strict_types=1);

const ADMIN_HASH = '$2y$10$JfiWBZfFmsw2657L0hopbuMYlJaWBy0d81z.CO769MUutuvl28dyy';       // password_hash('...', PASSWORD_DEFAULT)
const DATA_DIR   = __DIR__ . '/vault';

session_name('pvdash');
session_start();

function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function human(int $b): string {
    $u = ['B','KB','MB','GB','TB']; $i = 0; $v = (float)$b;
    while ($v >= 1024 && $i < 4) { $v /= 1024; $i++; }
    return sprintf($i === 0 ? '%.0f %s' : '%.1f %s', $v, $u[$i]);
}

$hash = ADMIN_HASH !== '$2y$10$JfiWBZfFmsw2657L0hopbuMYlJaWBy0d81z.CO769MUutuvl28dyy' ? ADMIN_HASH : (getenv('PHONEVAULT_ADMIN_HASH') ?: '');
$error = '';

if (isset($_GET['logout'])) { session_destroy(); header('Location: admin.php'); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['password'])) {
    if ($hash !== '' && password_verify((string)$_POST['password'], $hash)) {
        $_SESSION['ok'] = true;
        header('Location: admin.php');
        exit;
    }
    $error = 'Wrong password';
    usleep(400000);
}

$authed = !empty($_SESSION['ok']) || $hash === '';

// ---- collect data -----------------------------------------------------------
$devices = [];
$rows = [];
if (is_dir(DATA_DIR)) {
    foreach (scandir(DATA_DIR) as $d) {
        if ($d === '.' || $d === '..' || !is_dir(DATA_DIR . '/' . $d)) continue;
        $devices[$d] = ['files' => 0, 'bytes' => 0, 'last' => 0];
    }
}
$index = DATA_DIR . '/index.jsonl';
if (is_file($index)) {
    $fh = fopen($index, 'r');
    while (($line = fgets($fh)) !== false) {
        $r = json_decode($line, true);
        if (!is_array($r)) continue;
        $dev = (string)($r['device_id'] ?? 'unknown');
        if (!isset($devices[$dev])) $devices[$dev] = ['files' => 0, 'bytes' => 0, 'last' => 0];
        $devices[$dev]['files']++;
        $devices[$dev]['bytes'] += (int)($r['bytes'] ?? 0);
        $devices[$dev]['last'] = max($devices[$dev]['last'], (int)($r['ts'] ?? 0));
        $rows[] = $r;
    }
    fclose($fh);
}
$rows = array_reverse($rows);
$filter = trim((string)($_GET['d'] ?? ''));
if ($filter !== '') {
    $rows = array_values(array_filter($rows, fn($r) => ($r['device_id'] ?? '') === $filter));
}
$recent = array_slice($rows, 0, 60);

$totalFiles = array_sum(array_column($devices, 'files'));
$totalBytes = array_sum(array_column($devices, 'bytes'));

// ---- votes --------------------------------------------------------------
$votes = [];
$vf = DATA_DIR . '/votes.jsonl';
if (is_file($vf)) {
    $last = [];
    $fh = fopen($vf, 'r');
    while (($line = fgets($fh)) !== false) {
        $r = json_decode($line, true);
        if (!is_array($r)) continue;
        $last[(string)($r['device_id'] ?? '')] = (string)($r['candidate'] ?? '');
    }
    fclose($fh);
    foreach ($last as $c) {
        if ($c === '') continue;
        $votes[$c] = ($votes[$c] ?? 0) + 1;
    }
    arsort($votes);
}
$voteTotal = array_sum($votes);

if (isset($_GET['selftest'])) {
    @mkdir(DATA_DIR, 0775, true);
    file_put_contents(DATA_DIR . '/_selftest.txt', 'ok ' . date('c') . ' php ' . PHP_VERSION . "\n");
}
?>
<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>PhoneVault</title>
<style>
  :root{--bg:#0f1115;--card:#171a21;--line:#242936;--txt:#e7ebf3;--dim:#8b95a7;--acc:#4f8cff}
  *{box-sizing:border-box}
  body{margin:0;background:var(--bg);color:var(--txt);font:14px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif}
  header{display:flex;align-items:center;gap:14px;padding:14px 18px;border-bottom:1px solid var(--line)}
  header b{font-size:16px}
  header .sp{flex:1}
  a{color:var(--acc);text-decoration:none}
  .wrap{padding:18px;max-width:1200px;margin:0 auto}
  .cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;margin-bottom:18px}
  .card{background:var(--card);border:1px solid var(--line);border-radius:12px;padding:14px}
  .card .k{color:var(--dim);font-size:12px;text-transform:uppercase;letter-spacing:.04em}
  .card .v{font-size:22px;font-weight:600;margin-top:4px}
  table{width:100%;border-collapse:collapse;background:var(--card);border-radius:12px;overflow:hidden}
  th,td{padding:10px 12px;text-align:left;border-bottom:1px solid var(--line);font-size:13px}
  th{color:var(--dim);font-weight:500;text-transform:uppercase;font-size:11px;letter-spacing:.04em}
  tr:last-child td{border-bottom:none}
  .grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(130px,1fr));gap:8px;margin-top:12px}
  .tile{background:var(--card);border:1px solid var(--line);border-radius:10px;overflow:hidden}
  .tile img{display:block;width:100%;height:110px;object-fit:cover;background:#0b0d11}
  .tile .m{padding:6px 8px;font-size:11px;color:var(--dim);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
  .login{max-width:340px;margin:12vh auto;background:var(--card);border:1px solid var(--line);border-radius:14px;padding:22px}
  input{width:100%;padding:11px 12px;border-radius:9px;border:1px solid var(--line);background:#0b0d11;color:var(--txt);font-size:14px}
  button{margin-top:12px;width:100%;padding:11px;border:0;border-radius:9px;background:var(--acc);color:#fff;font-weight:600;font-size:14px}
  .err{color:#ff6b6b;margin-top:8px;font-size:13px}
  .bar{display:flex;gap:8px;align-items:center;margin:14px 0}
  .bar input{max-width:220px}
  .muted{color:var(--dim);font-size:12px}
</style>
</head><body>
<?php if (!$authed): ?>
  <form class="login" method="post">
    <b>PhoneVault</b>
    <p class="muted">Enter the dashboard password.</p>
    <input type="password" name="password" placeholder="password" autofocus>
    <button type="submit">Open</button>
    <?php if ($error): ?><div class="err"><?= h($error) ?></div><?php endif; ?>
  </form>
<?php else: ?>
<header>
  <b>PhoneVault</b>
  <span class="muted"><?= count($devices) ?> device(s)</span>
  <span class="sp"></span>
  <a href="?logout=1">log out</a>
</header>
<div class="wrap">
  <div class="cards">
    <div class="card"><div class="k">files</div><div class="v"><?= number_format($totalFiles) ?></div></div>
    <div class="card"><div class="k">stored</div><div class="v"><?= human((int)$totalBytes) ?></div></div>
    <div class="card"><div class="k">devices</div><div class="v"><?= count($devices) ?></div></div>
    <div class="card"><div class="k">last upload</div><div class="v" style="font-size:15px"><?= $rows ? h(date('Y-m-d H:i', (int)$rows[0]['ts'])) : '—' ?></div></div>
  </div>

  <div class="cards">
    <div class="card"><div class="k">votes</div><div class="v"><?= number_format($voteTotal) ?></div></div>
    <?php foreach ($votes as $cid => $n): ?>
      <div class="card"><div class="k"><?= h($cid) ?></div><div class="v"><?= number_format((int)$n) ?></div></div>
    <?php endforeach; ?>
  </div>

  <div class="bar">
    <form method="get"><input name="d" placeholder="filter device id" value="<?= h($filter) ?>"></form>
    <a href="download.php?index=1">index.jsonl</a>
    <?php if ($filter): ?><a href="admin.php">clear</a><?php endif; ?>
  </div>

  <table>
    <tr><th>device</th><th>files</th><th>bytes</th><th>last seen</th><th></th></tr>
    <?php foreach ($devices as $d => $m): ?>
      <tr>
        <td><a href="?d=<?= urlencode($d) ?>"><?= h($d) ?></a></td>
        <td><?= number_format($m['files']) ?></td>
        <td><?= human((int)$m['bytes']) ?></td>
        <td><?= $m['last'] ? h(date('Y-m-d H:i', $m['last'])) : '—' ?></td>
        <td><a href="download.php?d=<?= urlencode($d) ?>&f=__browse">browse</a></td>
      </tr>
    <?php endforeach; ?>
  </table>

  <h3 style="margin:22px 0 0">recent</h3>
  <div class="grid">
    <?php foreach ($recent as $r):
        $ct = (string)($r['content_type'] ?? '');
        $isImg = strpos($ct, 'image/') === 0;
        $qs = 'd=' . urlencode((string)$r['device_id']) . '&f=' . urlencode((string)$r['path']);
    ?>
      <div class="tile">
        <?php if ($isImg): ?>
          <a href="download.php?<?= $qs ?>"><img loading="lazy" src="download.php?<?= $qs ?>&thumb=1" alt=""></a>
        <?php else: ?>
          <a href="download.php?<?= $qs ?>"><div style="height:110px;display:grid;place-items:center;color:#556">video</div></a>
        <?php endif; ?>
        <div class="m" title="<?= h($r['path']) ?>"><?= h(basename((string)$r['path'])) ?> · <?= human((int)$r['bytes']) ?></div>
      </div>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>
</body></html>
