<?php
// debug_webp.php - Run this to debug the entire WebP conversion flow
require 'wp-load.php';

header('Content-Type: text/plain');

echo ">>> End-to-End WebP Debug <<<\n\n";

// 1. Find a real image
$uploads = wp_upload_dir();
$upload_path = $uploads['basedir'];
echo "1. Upload Path: $upload_path\n";

// Find first jpg file
$files = glob($upload_path . '/**/*.jpg');
if (empty($files)) {
    $files = glob($upload_path . '/*.jpg');
}

if (empty($files)) {
    echo "[FAIL] No JPG files found in uploads.\n";
    exit;
}

$test_file = $files[0];
echo "2. Test File: $test_file\n";
echo "   - Exists: " . (file_exists($test_file) ? 'YES' : 'NO') . "\n";
echo "   - Readable: " . (is_readable($test_file) ? 'YES' : 'NO') . "\n";

// 2. Check directory permissions
$dir = dirname($test_file);
echo "3. Directory: $dir\n";
echo "   - Writable: " . (is_writable($dir) ? 'YES' : 'NO') . "\n";

// 3. Convert to WebP (Force)
$webp_file = preg_replace('/\.jpg$/i', '.webp', $test_file);
echo "4. Target WebP: $webp_file\n";

if (file_exists($webp_file)) {
    echo "   - ALREADY EXISTS! Removing for test...\n";
    unlink($webp_file);
}

// 4. Do actual conversion
echo "\n>>> Attempting Conversion <<<\n";
if (!function_exists('imagecreatefromjpeg')) {
    echo "[FAIL] imagecreatefromjpeg not available.\n";
    exit;
}
if (!function_exists('imagewebp')) {
    echo "[FAIL] imagewebp not available.\n";
    exit;
}

$image = @imagecreatefromjpeg($test_file);
if (!$image) {
    echo "[FAIL] Could not create image from: $test_file\n";
    exit;
}

echo "5. Image created in memory.\n";

$result = @imagewebp($image, $webp_file, 80);
imagedestroy($image);

if ($result && file_exists($webp_file)) {
    echo "[SUCCESS] WebP created at: $webp_file\n";
    echo "   - Original Size: " . number_format(filesize($test_file)) . " bytes\n";
    echo "   - WebP Size: " . number_format(filesize($webp_file)) . " bytes\n";
    echo "   - Savings: " . round((1 - filesize($webp_file) / filesize($test_file)) * 100) . "%\n";
} else {
    echo "[FAIL] imagewebp returned false or file not created.\n";
    echo "   - Result: " . ($result ? 'true' : 'false') . "\n";
    echo "   - File exists: " . (file_exists($webp_file) ? 'YES' : 'NO') . "\n";

    // Check PHP errors
    $error = error_get_last();
    if ($error) {
        echo "   - Last Error: " . $error['message'] . "\n";
    }
}

// 5. Check URL generation
echo "\n>>> URL Check <<<\n";
$url = $uploads['baseurl'] . str_replace($uploads['basedir'], '', $test_file);
echo "6. Image URL: $url\n";
echo "7. site_url(): " . site_url() . "\n";

// Simulating what get_local_path does
$url_path = parse_url($url, PHP_URL_PATH);
echo "8. Parsed Path: $url_path\n";

if (strpos($url_path, '/wp-content/') !== false) {
    $rel_path = strstr($url_path, '/wp-content/');
    $rel_args = substr($rel_path, strlen('/wp-content/'));
    $resolved = WP_CONTENT_DIR . '/' . ltrim($rel_args, '/');
    echo "9. Resolved Path: $resolved\n";
    echo "   - Matches Original: " . ($resolved === $test_file ? 'YES' : 'NO') . "\n";
} else {
    echo "9. [FAIL] Path doesn't contain /wp-content/\n";
}

echo "\n>>> End Debug <<<\n";
