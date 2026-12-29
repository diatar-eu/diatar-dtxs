<?php

const DIATAR_DATA_RAW = 'https://raw.githubusercontent.com/diatar-eu/diatar-dtxs/';
const DIATAR_CATALOG_TTL = 60;

function diatar_decode_catalog($body): ?array
{
    $catalog = is_string($body) ? json_decode($body, true) : null;
    if (!is_array($catalog) || !is_string($catalog['commit'] ?? null)
        || !preg_match('/\A[0-9a-f]{40}\z/', $catalog['commit'])
        || !is_array($catalog['dtx'] ?? null) || !is_array($catalog['dtz'] ?? null)) {
        return null;
    }
    return $catalog;
}

function diatar_catalog(): ?array
{
    $file = __DIR__ . '/cache/catalog.json';
    $age = is_file($file) ? time() - filemtime($file) : PHP_INT_MAX;
    $cached = diatar_decode_catalog(is_file($file) ? @file_get_contents($file) : null);
    if ($cached !== null && $age < DIATAR_CATALOG_TTL) {
        return $cached;
    }

    $url = DIATAR_DATA_RAW . 'catalog/catalog.json?v=' . intdiv(time(), DIATAR_CATALOG_TTL);
    $request = curl_init($url);
    curl_setopt_array($request, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT => 5,
    ]);
    $body = curl_exec($request);
    $status = curl_getinfo($request, CURLINFO_RESPONSE_CODE);
    unset($request);
    $catalog = $status === 200 ? diatar_decode_catalog($body) : null;
    if ($catalog === null) {
        return $cached;
    }

    $tmp = is_dir(dirname($file)) ? @tempnam(dirname($file), 'catalog-') : false;
    if ($tmp !== false) {
        if (@file_put_contents($tmp, $body) !== strlen($body) || !@rename($tmp, $file)) {
            @unlink($tmp);
        }
    }
    return $catalog;
}

function diatar_csv_text(string $field): string
{
    return '"' . str_replace('"', '""', $field) . '"';
}

function diatar_download_request(string $kind): void
{
    header('Access-Control-Allow-Origin: *');
    header('Cache-Control: no-store');
    header('Content-Type: text/plain; charset=UTF-8');

    $path = explode('?', $_SERVER['REQUEST_URI'] ?? '', 2)[0];
    $name = rawurldecode(basename($path));
    $catalog = diatar_catalog();
    if ($catalog === null) {
        http_response_code(503);
        return;
    }

    if ($name === '_list.php') {
        foreach ($catalog[$kind] as $entry) {
            $fields = [$entry['name'], $entry['size'], $entry['timestamp']];
            if ($kind === 'dtx') {
                array_push($fields, diatar_csv_text($entry['group']), $entry['order'],
                    diatar_csv_text($entry['long_title']), diatar_csv_text($entry['short_title']));
            }
            echo implode(',', $fields), "\n";
        }
        return;
    }

    foreach ($catalog[$kind] as $entry) {
        if ($entry['name'] === $name) {
            $source = implode('/', array_map('rawurlencode', explode('/', $entry['path'])));
            header('Location: ' . DIATAR_DATA_RAW . $catalog['commit'] . '/' . $source, true, 302);
            return;
        }
    }
    http_response_code(404);
}
