<?php
/** One-shot end-to-end self-test: POST a tiny file to receiver.php, record the result, then delete itself. */
declare(strict_types=1);
@unlink(__FILE__);

$src = __DIR__ . '/receiver.php';
preg_match("/const TOKEN = '([^']+)'/", (string)file_get_contents($src), $m);
$token = $m[1] ?? '';

$tmp = tempnam(sys_get_temp_dir(), 'pv');
file_put_contents($tmp, "phonevault e2e " . date('c') . "\n");

$url = 'https://asksquirrel.tech/pv-efbde297/receiver.php';
$out = ['url' => $url, 'php' => PHP_VERSION, 'curl' => function_exists('curl_init')];

if (function_exists('curl_init')) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => [
            'device_id'    => 'selftest',
            'path'         => 'image/e2e.jpg',
            'content_type' => 'image/jpeg',
            'file'         => new CURLFile($tmp, 'image/jpeg', 'e2e.jpg'),
        ],
        CURLOPT_HTTPHEADER     => ['X-Token: ' . $token],
        CURLOPT_TIMEOUT        => 30,
    ]);
    $body = curl_exec($ch);
    $out['http'] = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $out['body'] = is_string($body) ? substr($body, 0, 300) : (string)$body;
    $out['err']  = curl_error($ch);
    curl_close($ch);
} else {
    $out['note'] = 'curl missing';
}
@unlink($tmp);

@mkdir(__DIR__ . '/vault', 0775, true);
file_put_contents(__DIR__ . '/vault/_post_test.txt', json_encode($out, JSON_PRETTY_PRINT) . "\n");
