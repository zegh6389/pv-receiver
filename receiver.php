<?php
/**
 * PhoneVault receiver — PHP edition, for shared hosting (Hostinger/cPanel).
 *
 *   POST /receiver.php      multipart/form-data
 *                           fields: device_id, path, content_type, size
 *                           file:   file
 *                           header: X-Token   (or ?token= query param)
 *
 * Files land in  ./vault/<device_id>/<path>  and every accepted upload appends
 * one line to ./vault/index.jsonl with size + sha256.
 *
 * Set the token below (or via the PHONEVAULT_TOKEN environment variable) and
 * raise the PHP limits if you expect large videos:
 *   upload_max_filesize = 512M
 *   post_max_size       = 512M
 *   max_execution_time  = 300
 */

declare(strict_types=1);

const TOKEN = 'VBPqvgyxMbwGlAVA9JbYrdYPIH471LmW';                 // <-- put a long random string here
const DATA_DIR = __DIR__ . '/vault';
const MAX_BYTES = 1073741824;     // 1 GiB

function fail(int $code, string $msg): void {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'error' => $msg]);
    exit;
}

function ok(array $payload, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode(['ok' => true] + $payload);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    ok(['health' => true, 'ts' => time()]);
}

$expected = TOKEN !== '' ? TOKEN : (getenv('PHONEVAULT_TOKEN') ?: '');
if ($expected !== '') {
    $got = $_SERVER['HTTP_X_TOKEN'] ?? ($_GET['token'] ?? '');
    if (!hash_equals($expected, (string)$got)) {
        fail(401, 'bad token');
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    fail(405, 'method not allowed');
}
if (!isset($_FILES['file']) || ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    fail(400, 'missing field: file (php upload error ' . ($_FILES['file']['error'] ?? '?') . ')');
}
if (($_FILES['file']['size'] ?? 0) > MAX_BYTES) {
    fail(413, 'file too large');
}

$device = preg_replace('/[^A-Za-z0-9._-]/', '_', (string)($_POST['device_id'] ?? 'unknown-device'));
$device = substr($device !== '' ? $device : 'unknown-device', 0, 64);

$rel = (string)($_POST['path'] ?? 'unnamed.bin');
$parts = [];
foreach (explode('/', str_replace('\\', '/', $rel)) as $p) {
    if ($p === '' || $p === '.' || $p === '..') {
        continue;
    }
    $parts[] = preg_replace('/[^A-Za-z0-9._@+-]/', '_', $p);
}
if (!$parts) {
    $parts = ['unnamed.bin'];
}
$rel = implode('/', $parts);

$dir  = DATA_DIR . '/' . $device . '/' . dirname($rel);
$dest = DATA_DIR . '/' . $device . '/' . $rel;

if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
    fail(500, 'cannot create directory');
}

$size = (int)($_FILES['file']['size'] ?? 0);
if (is_file($dest) && filesize($dest) === $size) {
    ok(['dedup' => true, 'bytes' => $size]);
}

if (!move_uploaded_file($_FILES['file']['tmp_name'], $dest)) {
    fail(500, 'cannot store file');
}

$rec = [
    'ts'           => time(),
    'device_id'    => $device,
    'path'         => $rel,
    'bytes'        => $size,
    'content_type' => (string)($_POST['content_type'] ?? ''),
    'sha256'       => hash_file('sha256', $dest),
    'remote'       => $_SERVER['REMOTE_ADDR'] ?? '',
];
file_put_contents(DATA_DIR . '/index.jsonl', json_encode($rec) . "\n", FILE_APPEND | LOCK_EX);

ok(['bytes' => $size, 'sha256' => $rec['sha256']], 201);
