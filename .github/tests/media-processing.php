<?php

// Run on a single-site WordPress 7.2 test installation with WPStow active:
// php .github/tests/media-processing.php /path/to/wordpress
if (PHP_SAPI !== 'cli') {
    exit;
}
if ($argc !== 2 || !is_file($argv[1] . '/wp-load.php')) {
    fwrite(STDERR, "Pass the directory containing the test site's wp-load.php.\n");
    exit(2);
}

$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['REQUEST_METHOD'] = 'GET';
define('REST_REQUEST', true);
require $argv[1] . '/wp-load.php';

use WPStow\DirectUpload;
use WPStow\MediaHandler;

if (!function_exists('wp_enqueue_media_new_upload') || !class_exists(MediaHandler::class) || is_multisite()) {
    throw new RuntimeException('Requires a WordPress 7.2+ single-site installation with WPStow active.');
}

// Apply each configuration in memory; the test does not persist site options.
$local = ['switch' => 'enable', 'image_storage_type' => 'local'];
$r2 = ['switch' => 'enable', 'image_storage_type' => 'r2'];
$cases = [
    // Configuration, expected Core client-side processing, expected WPStow direct uploader.
    'automatic offload disabled' => [['switch' => 'disable', 'image_storage_type' => 'r2'], true, false],
    'only non-images offloaded' => [$local + ['audio_storage_type' => 'r2'], true, false],
    'R2 with local copies and thumbnails' => [$r2 + ['keep_local' => 'yes'], false, false],
    'R2 original only, direct uploader available' => [$r2 + ['keep_local' => 'no', 'disable_image_subsizes' => 'yes'], false, true],
    'legacy image route inherited from WebDAV' => [['switch' => 'enable', 'storage_type' => 'webdav'], false, false],
    'local images converted to WebP' => [$local + ['image_format_conversion' => 'yes'], false, false],
    'local images watermarked' => [$local + ['image_watermark' => 'yes'], false, false],
    'inactive watermark setting' => [['switch' => 'disable', 'image_watermark' => 'yes'], true, false],
    'original only with automatic offload disabled' => [['switch' => 'disable', 'disable_image_subsizes' => 'yes'], false, false],
];

foreach ($cases as $label => [$settings, $coreEnabled, $directEnabled]) {
    MediaHandler::withRuntimeConfig($settings, function () use ($label, $coreEnabled, $directEnabled) {
        if (wp_is_client_side_media_processing_enabled() !== $coreEnabled) {
            throw new RuntimeException("Unexpected Core client-side processing setting: $label");
        }
        if (DirectUpload::getClientConfig()['enabled'] !== $directEnabled) {
            throw new RuntimeException("Unexpected WPStow direct uploader setting: $label");
        }
    });
}

add_filter('wp_client_side_media_processing_enabled', '__return_false', 1);
MediaHandler::withRuntimeConfig($local, function () {
    if (wp_is_client_side_media_processing_enabled()) {
        throw new RuntimeException('WPStow re-enabled processing disabled by an earlier filter.');
    }
});

echo "Passed media processing compatibility checks on WordPress " . get_bloginfo('version') . ".\n";
