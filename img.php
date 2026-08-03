<?php
// ============================================================
//  Flexible image loader
//  Serves JPG, PNG, WEBP, or HEIC (converts HEIC → JPEG)
//  Usage: <img src="img.php?f=photo1">
//  Priority order: jpg → jpeg → png → webp → heic
// ============================================================

$mediaDir  = __DIR__ . '/media/';
$cacheDir  = __DIR__ . '/media/cache/';
$formats   = ['jpg', 'jpeg', 'png', 'webp', 'heic', 'HEIC'];

// Sanitise — no path traversal, no extension in the param
$name = basename(preg_replace('/[^a-zA-Z0-9_\-]/', '', $_GET['f'] ?? ''));

if (!$name) {
    http_response_code(400);
    exit('Missing file name');
}

// Find whichever file exists
$found    = null;
$foundExt = null;
foreach ($formats as $ext) {
    $candidate = $mediaDir . $name . '.' . $ext;
    if (file_exists($candidate)) {
        $found    = $candidate;
        $foundExt = strtolower($ext);
        break;
    }
}

if (!$found) {
    http_response_code(404);
    exit('Image not found: ' . htmlspecialchars($name));
}

// ── Non-HEIC: serve directly ──────────────────────────────────
if ($foundExt !== 'heic') {
    $mime = match($foundExt) {
        'png'  => 'image/png',
        'webp' => 'image/webp',
        default => 'image/jpeg',
    };
    header('Content-Type: ' . $mime);
    header('Cache-Control: public, max-age=604800');
    header('Content-Length: ' . filesize($found));
    readfile($found);
    exit;
}

// ── HEIC conversion ───────────────────────────────────────────
// Ensure cache directory exists
if (!is_dir($cacheDir)) {
    mkdir($cacheDir, 0755, true);
}

$cacheFile = $cacheDir . $name . '.jpg';

// Serve cached version if it already exists
if (file_exists($cacheFile)) {
    header('Content-Type: image/jpeg');
    header('Cache-Control: public, max-age=604800');
    header('Content-Length: ' . filesize($cacheFile));
    readfile($cacheFile);
    exit;
}

// --- Method 1: Imagick ---
if (extension_loaded('imagick')) {
    try {
        $img = new Imagick($found);
        $img->setImageFormat('jpeg');
        $img->setImageCompressionQuality(88);
        $img->writeImage($cacheFile);
        $img->clear();

        header('Content-Type: image/jpeg');
        header('Cache-Control: public, max-age=604800');
        header('Content-Length: ' . filesize($cacheFile));
        readfile($cacheFile);
        exit;
    } catch (Exception $e) {
        // fall through to next method
    }
}

// --- Method 2: shell `convert` (ImageMagick CLI) ---
$convertBin = trim(shell_exec('which convert 2>/dev/null') ?? '');
if ($convertBin) {
    $src  = escapeshellarg($found);
    $dest = escapeshellarg($cacheFile);
    exec("$convertBin $src $dest 2>/dev/null", $out, $code);
    if ($code === 0 && file_exists($cacheFile)) {
        header('Content-Type: image/jpeg');
        header('Cache-Control: public, max-age=604800');
        header('Content-Length: ' . filesize($cacheFile));
        readfile($cacheFile);
        exit;
    }
}

// --- Method 3: heif-convert CLI (libheif) ---
$heifBin = trim(shell_exec('which heif-convert 2>/dev/null') ?? '');
if ($heifBin) {
    $src  = escapeshellarg($found);
    $dest = escapeshellarg($cacheFile);
    exec("$heifBin $src $dest 2>/dev/null", $out, $code);
    if ($code === 0 && file_exists($cacheFile)) {
        header('Content-Type: image/jpeg');
        header('Cache-Control: public, max-age=604800');
        header('Content-Length: ' . filesize($cacheFile));
        readfile($cacheFile);
        exit;
    }
}

// --- Nothing worked: tell the user what to do ---
http_response_code(415);
header('Content-Type: text/plain');
echo "HEIC conversion unavailable on this server.\n\n";
echo "Options:\n";
echo "1. Convert your HEIC files to JPG before uploading (easiest).\n";
echo "2. Ask your host to enable the php-imagick extension.\n";
echo "3. Install ImageMagick on your server (provides the 'convert' command).\n";
