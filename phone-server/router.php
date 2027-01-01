<?php

/*
 * Wi-Fi side of the phone app (port 8010). Only the two sync addresses and the app download are
 * answered here. Every other address is refused, so the billing software itself is never on the Wi-Fi.
 */
$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$storage = getenv('LARAVEL_STORAGE_PATH') ?: __DIR__ . '/../storage';

if ($method === 'POST' && in_array($_SERVER['REQUEST_URI'], ['/phone/pair', '/phone/sync'], true)) {
    // Never send error details over the Wi-Fi
    $_SERVER['APP_DEBUG'] = $_ENV['APP_DEBUG'] = 'false';
    putenv('APP_DEBUG=false');
    chdir(__DIR__ . '/../public');
    $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/index.php';
    $_SERVER['SCRIPT_FILENAME'] = realpath(__DIR__ . '/../public/index.php');
    require __DIR__ . '/../public/index.php';
    return true;
}

header('X-Content-Type-Options: nosniff');
if ($method === 'GET' && $path === '/jewelerp.apk' && is_file($storage . '/app/phone/jewelerp.apk')) {
    header('Content-Type: application/vnd.android.package-archive');
    header('Content-Disposition: attachment; filename="jewelerp.apk"');
    header('Content-Length: ' . filesize($storage . '/app/phone/jewelerp.apk'));
    readfile($storage . '/app/phone/jewelerp.apk');
    return true;
}
if ($method === 'GET' && $path === '/') {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><meta name="viewport" content="width=device-width, initial-scale=1"><title>JewelERP app</title>'
        . '<body style="font-family:sans-serif;padding:24px;max-width:480px;margin:auto"><h2>JewelERP for Android</h2>'
        . '<p><a href="/jewelerp.apk" style="display:block;background:#92400e;color:#fff;text-align:center;padding:16px;border-radius:12px;text-decoration:none;font-weight:bold">Download the app</a></p>'
        . '<p>After downloading, open the file. If Android asks, allow your browser to install apps.</p>';
    return true;
}
http_response_code(404);
return true;
