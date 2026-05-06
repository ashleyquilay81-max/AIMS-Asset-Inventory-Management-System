<?php
require __DIR__ . '/vendor/autoload.php';

use Endroid\QrCode\QrCode;

// Get the 'tag' parameter from URL
$tag = isset($_GET['tag']) ? trim($_GET['tag']) : '';

if (empty($tag)) {
    http_response_code(400);
    echo "Error: 'tag' parameter is required.";
    exit;
}

try {
    $qrCode = new QrCode($tag);
    $qrCode->setSize(300);
    $qrCode->setMargin(10);

    header('Content-Type: ' . $qrCode->getContentType());
    echo $qrCode->writeString(); // <- replaces $writer->write()
} catch (\Exception $e) {
    http_response_code(500);
    echo "QR code generation failed: " . $e->getMessage();
}
