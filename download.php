<?php
/** PhoneVault file server — auth-gated read of vault/ (which is .htaccess-denied). */
declare(strict_types=1);

const ADMIN_HASH = '$2y$10$JfiWBZfFmsw2657L0hopbuMYlJaWBy0d81z.CO769MUutuvl28dyy';
const DATA_DIR   = __DIR__ . '/vault';

session_name('pvdash');
session_start();

$hash = ADMIN_HASH !== '$2y$10$JfiWBZfFmsw2657L0hopbuMYlJaWBy0d81z.CO769MUutuvl28dyy' ? ADMIN_HASH : (getenv('PHONEVAULT_ADMIN_HASH') ?: '');
if ($hash !== '' && empty($_SESSION['ok'])) {
    http_response_code(403);
    exit('forbidden');
}

function safe(string $rel): ?string {
    $rel = str_replace('\\', '/', $rel);
    $parts = [];
    foreach (explode('/', $rel) as $p) {
        if ($p === '' || $p === '.' || $p === '..') continue;
        $parts[] = $p;
    }
    return $parts ? implode('/', $parts) : null;
}

if (isset($_GET['index'])) {
    $f = DATA_DIR . '/index.jsonl';
    if (!is_file($f)) { http_response_code(404); exit('no index yet'); }
    header('Content-Type: text/plain; charset=utf-8');
    header('Content-Disposition: attachment; filename="index.jsonl"');
    readfile($f);
    exit;
}

$dev = safe((string)($_GET['d'] ?? ''));
$rel = (string)($_GET['f'] ?? '');

if ($rel === '__browse') {
    $dir = DATA_DIR . '/' . $dev;
    header('Content-Type: text/html; charset=utf-8');
    echo '<body style="background:#0f1115;color:#e7ebf3;font:13px monospace;padding:16px">';
    echo '<h3>' . htmlspecialchars($dev) . '</h3>';
    if (!is_dir($dir)) { echo 'no such device'; exit; }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    $n = 0;
    foreach ($it as $file) {
        if (!$file->isFile()) continue;
        $p = substr($file->getPathname(), strlen(DATA_DIR . '/' . $dev . '/'));
        $q = 'download.php?d=' . urlencode($dev) . '&f=' . urlencode($p);
        echo '<div><a style="color:#4f8cff" href="' . $q . '">' . htmlspecialchars($p) . '</a> · '
           . round($file->getSize() / 1024) . ' KB</div>';
        if (++$n > 3000) { echo '<div>…truncated</div>'; break; }
    }
    if ($n === 0) echo 'empty';
    exit;
}

$rel = safe($rel);
if (!$dev || !$rel) { http_response_code(400); exit('bad request'); }

$path = realpath(DATA_DIR . '/' . $dev . '/' . $rel);
$base = realpath(DATA_DIR);
if ($path === false || $base === false || strpos($path, $base . DIRECTORY_SEPARATOR) !== 0 || !is_file($path)) {
    http_response_code(404);
    exit('not found');
}

$ext  = strtolower(pathinfo($path, PATHINFO_EXTENSION));
$mime = [
    'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
    'webp' => 'image/webp', 'heic' => 'image/heic', 'gif' => 'image/gif',
    'mp4' => 'video/mp4', 'mov' => 'video/quicktime', '3gp' => 'video/3gpp',
][$ext] ?? 'application/octet-stream';

if (isset($_GET['thumb']) && strpos($mime, 'image/') === 0 && $ext !== 'heic' && function_exists('imagecreatefromstring')) {
    $data = @file_get_contents($path);
    $im = $data !== false ? @imagecreatefromstring($data) : false;
    if ($im !== false) {
        $w = imagesx($im); $h = imagesy($im); $tw = 320;
        $th = max(1, (int)round($h * ($tw / max(1, $w))));
        $out = imagescale($im, $tw, $th);
        header('Content-Type: image/jpeg');
        header('Cache-Control: private, max-age=86400');
        imagejpeg($out, null, 78);
        exit;
    }
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline; filename="' . basename($path) . '"');
readfile($path);
