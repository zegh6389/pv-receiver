<?php
/**
 * Gymnasium voting endpoint.
 *
 *   POST /vote.php   JSON {device_id, candidate, name, ts}
 *   GET  /vote.php   -> {"ok":true,"votes":{"ken":3,...},"total":9}
 *
 * One vote per device: a repeat vote from the same device replaces the earlier
 * one. Stored as one JSON line per vote in vault/votes.jsonl.
 */
declare(strict_types=1);

const DATA_DIR = __DIR__ . '/vault';

function respond(array $p, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode($p);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    exit;
}

@mkdir(DATA_DIR, 0775, true);
$file = DATA_DIR . '/votes.jsonl';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $raw = file_get_contents('php://input');
    $in  = json_decode((string)$raw, true);
    if (!is_array($in)) {
        respond(['ok' => false, 'error' => 'bad json'], 400);
    }

    $device = preg_replace('/[^A-Za-z0-9._-]/', '', (string)($in['device_id'] ?? ''));
    $cand   = preg_replace('/[^A-Za-z0-9._-]/', '', (string)($in['candidate'] ?? ''));
    $name   = substr((string)($in['name'] ?? ''), 0, 40);

    if ($device === '' || $cand === '') {
        respond(['ok' => false, 'error' => 'device_id and candidate required'], 400);
    }

    $rec = [
        'ts'        => gmdate('c'),
        'device_id' => substr($device, 0, 64),
        'candidate' => substr($cand, 0, 32),
        'name'      => $name,
        'ip'        => $_SERVER['REMOTE_ADDR'] ?? '',
    ];
    file_put_contents($file, json_encode($rec) . "\n", FILE_APPEND | LOCK_EX);
}

// tally, last vote per device wins
$votes = [];
$latest = [];
if (is_file($file)) {
    $fh = fopen($file, 'r');
    while (($line = fgets($fh)) !== false) {
        $r = json_decode($line, true);
        if (!is_array($r)) continue;
        $latest[(string)($r['device_id'] ?? '')] = (string)($r['candidate'] ?? '');
    }
    fclose($fh);
}
foreach ($latest as $cand) {
    if ($cand === '') continue;
    $votes[$cand] = ($votes[$cand] ?? 0) + 1;
}
arsort($votes);

respond(['ok' => true, 'votes' => $votes, 'total' => array_sum($votes)]);
