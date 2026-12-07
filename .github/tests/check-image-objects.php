<?php

// Check an image uploaded through the UI of an isolated WPStow test site.
// php .github/tests/check-image-objects.php /path/to/wordpress ID scaled|original-only
if (PHP_SAPI !== 'cli') {
    exit;
}
if ($argc !== 4 || !is_file($argv[1] . '/wp-load.php') || !in_array($argv[3], ['scaled', 'original-only'], true)) {
    fwrite(STDERR, "Usage: php check-image-objects.php WORDPRESS_PATH ATTACHMENT_ID scaled|original-only\n");
    exit(2);
}

require $argv[1] . '/wp-load.php';

$id = (int) $argv[2];
$meta = wp_get_attachment_metadata($id);
$manifest = get_post_meta($id, '_wpstow_storage_manifest', true);
if (empty($meta['file']) || empty($manifest['keys']) || !in_array($manifest['storage_type'], ['s3', 'r2'], true)) {
    throw new RuntimeException('Expected an S3/R2 attachment with a completed upload manifest.');
}

$files = array_column($meta['sizes'] ?? [], 'file');
if ($argv[3] === 'scaled') {
    if (empty($meta['original_image']) || !$files) {
        throw new RuntimeException('Use a JPEG larger than the big-image threshold with thumbnails enabled.');
    }
    $files[] = $meta['original_image'];
} elseif ($files || !empty($meta['original_image'])) {
    throw new RuntimeException('Original-only upload unexpectedly produced derivatives.');
}
$dir = dirname($meta['file']);
$keys = [$meta['file']];
foreach ($files as $file) {
    $keys[] = $dir === '.' ? $file : $dir . '/' . $file;
}
$keys = array_values(array_unique($keys));
if (array_diff($keys, $manifest['keys']) || array_diff($manifest['keys'], $keys)) {
    throw new RuntimeException('The cloud manifest and WordPress attachment metadata describe different files.');
}

$driver = \WPStow\MediaHandler::getStorageClass($manifest['storage_type']);
foreach ($keys as $key) {
    $head = $driver::headObject($key);
    if (empty($head['status'])) {
        throw new RuntimeException("Object HEAD failed: $key");
    }
}
echo 'Verified ' . count($keys) . " cloud objects for attachment $id.\n";
