<?php
require __DIR__ . '/vendor/autoload.php';

use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;

// Your asset tag
$assetTag = "FA-FFE-01-PR-2210074";

// Create QR code
$qrCode = new QrCode($assetTag);

// Create PNG writer
$writer = new PngWriter();
$result = $writer->write($qrCode);

// Output QR code directly to browser
header('Content-Type: '.$result->getMimeType());
echo $result->getString();
