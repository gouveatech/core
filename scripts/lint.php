<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$roots = ['src', 'tests', 'examples/integration/src', 'examples/integration/bin', 'scripts'];
$files = [];
foreach ($roots as $relative) {
    $path = $root . DIRECTORY_SEPARATOR . $relative;
    if (!is_dir($path)) {
        continue;
    }
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if ($file->isFile() && $file->getExtension() === 'php') {
            $files[] = $file->getPathname();
        }
    }
}

sort($files);
$failures = [];
foreach ($files as $file) {
    exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file), $output, $status);
    if ($status !== 0) {
        $failures[] = $file;
        fwrite(STDERR, implode(PHP_EOL, $output) . PHP_EOL);
    }
}

if ($failures !== []) {
    fwrite(STDERR, count($failures) . " PHP file(s) failed lint.\n");
    exit(1);
}

fwrite(STDOUT, count($files) . " PHP file(s) passed lint.\n");
