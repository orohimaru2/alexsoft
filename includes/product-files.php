<?php
declare(strict_types=1);

function privateProductDirectory(): ?string
{
    $directory = (string) getenv('SOFTLINE_DOWNLOAD_DIR');
    $root = $directory !== '' && str_starts_with($directory, '/') ? realpath($directory) : false;
    $publicRoot = realpath(dirname(__DIR__));
    if (!$root || !$publicRoot || !is_dir($root) || $root === $publicRoot
        || str_starts_with($root, $publicRoot . DIRECTORY_SEPARATOR)) {
        return null;
    }
    return $root;
}

function privateProductFile(string $filename): ?string
{
    $root = privateProductDirectory();
    if ($root === null || !preg_match('/^[a-z0-9-]+\.(?:zip|png|jpg|webp)$/D', $filename)) {
        return null;
    }
    $path = realpath($root . '/' . $filename);
    return $path && dirname($path) === $root && is_file($path) && is_readable($path) ? $path : null;
}

function productFile(string $id, ?string $downloadKey = null): ?string
{
    return privateProductFile(($downloadKey ?? $id) . '.zip');
}
