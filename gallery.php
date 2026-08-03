<?php
// Returns a JSON array of all gallery image URLs in order
header('Content-Type: application/json');
header('Cache-Control: no-cache');

$mediaDir = __DIR__ . '/media/';
$files = [];
$i = 1;
while (file_exists($mediaDir . 'gallery' . $i . '.jpg')) {
    $files[] = 'media/gallery' . $i . '.jpg';
    $i++;
}

echo json_encode($files);
