<?php

$database = dirname(__DIR__) . '/database/testing.sqlite';

if (! file_exists($database)) {
    touch($database);
}

$command = escapeshellarg(PHP_BINARY)
    . ' ' . escapeshellarg(dirname(__DIR__) . '/artisan')
    . ' migrate:fresh --force --no-interaction';

exec($command, $output, $status);

if ($status !== 0) {
    throw new RuntimeException("Gagal menyiapkan database testing:\n" . implode("\n", $output));
}
