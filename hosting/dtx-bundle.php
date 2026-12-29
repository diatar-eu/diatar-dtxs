<?php

require_once __DIR__ . '/catalog.php';

function diatar_build_dtx_bundle(array $catalog, string $file): void
{
    $commit = $catalog['commit'];
    $prefix = 'diatar-dtxs-' . $commit . '/';
    $entries = [];
    foreach ($catalog['dtx'] as $entry) {
        $entries[$prefix . $entry['path']] = $entry;
    }

    $output = fopen($file, 'wb');
    if ($output === false) {
        throw new RuntimeException('Cannot open temporary ZIP');
    }
    $request = curl_init('https://codeload.github.com/diatar-eu/diatar-dtxs/zip/' . $commit);
    try {
        curl_setopt_array($request, [
            CURLOPT_FILE => $output,
            CURLOPT_FAILONERROR => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 45,
        ]);
        if (curl_exec($request) !== true || curl_getinfo($request, CURLINFO_RESPONSE_CODE) !== 200) {
            throw new RuntimeException('Cannot fetch GitHub source ZIP: ' . curl_error($request));
        }
    } finally {
        unset($request);
        fclose($output);
    }

    $zip = new ZipArchive();
    if ($zip->open($file, ZipArchive::CHECKCONS) !== true) {
        throw new RuntimeException('Cannot read GitHub source ZIP');
    }
    try {
        for ($i = $zip->numFiles - 1; $i >= 0; --$i) {
            $item = $zip->statIndex($i);
            if ($item === false) {
                throw new RuntimeException('Cannot read ZIP entry');
            }
            $path = $item['name'];
            if (!isset($entries[$path])) {
                if (!$zip->deleteIndex($i)) {
                    throw new RuntimeException('Cannot remove non-catalog ZIP entry');
                }
                continue;
            }
            $entry = $entries[$path];
            if ($item['size'] !== $entry['size'] || !$zip->renameIndex($i, $entry['name'])) {
                throw new RuntimeException('Unexpected ZIP entry: ' . $path);
            }
            unset($entries[$path]);
        }
        if ($entries || !$zip->setArchiveComment($commit)) {
            throw new RuntimeException('Cannot produce a complete DTX ZIP');
        }
    } catch (Throwable $error) {
        $zip->unchangeAll();
        $zip->close();
        throw $error;
    }
    if (!$zip->close()) {
        throw new RuntimeException('Cannot save DTX ZIP');
    }
}

function diatar_open_dtx_bundle(array $catalog)
{
    $file = __DIR__ . '/cache/dtx-bundle.zip';
    $lock = @fopen($file . '.lock', 'c');
    if ($lock === false) {
        throw new RuntimeException('Cannot open DTX ZIP lock');
    }
    $tmp = false;
    try {
        if (!flock($lock, LOCK_EX)) {
            throw new RuntimeException('Cannot lock DTX ZIP cache');
        }
        $zip = new ZipArchive();
        $cachedCommit = false;
        if (is_file($file) && $zip->open($file) === true) {
            $cachedCommit = $zip->getArchiveComment();
            $zip->close();
        }
        if ($cachedCommit !== $catalog['commit']) {
            $tmp = tempnam(dirname($file), 'dtx-');
            if ($tmp === false) {
                throw new RuntimeException('Cannot create temporary DTX ZIP');
            }
            diatar_build_dtx_bundle($catalog, $tmp);
            if (!rename($tmp, $file)) {
                throw new RuntimeException('Cannot publish DTX ZIP cache');
            }
            $tmp = false;
        }
        $stream = fopen($file, 'rb');
        if ($stream === false) {
            throw new RuntimeException('Cannot open DTX ZIP for download');
        }
        return $stream;
    } finally {
        if ($tmp !== false) {
            unlink($tmp);
        }
        fclose($lock);
    }
}

function diatar_send_dtx_bundle(): void
{
    header('Cache-Control: no-store');
    try {
        $catalog = diatar_catalog();
        if ($catalog === null || !$catalog['dtx']) {
            throw new RuntimeException('No DTX catalog available');
        }
        $stream = diatar_open_dtx_bundle($catalog);
    } catch (Throwable $error) {
        error_log('Diatar DTX ZIP: ' . $error->getMessage());
        http_response_code(503);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'A DTX-csomag átmenetileg nem érhető el.';
        return;
    }

    try {
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="Diatar-DTX.zip"');
        header('Content-Length: ' . fstat($stream)['size']);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
            fpassthru($stream);
        }
    } finally {
        fclose($stream);
    }
}
