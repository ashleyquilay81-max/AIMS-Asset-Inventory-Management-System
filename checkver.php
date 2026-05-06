<?php
// Load Composer autoload
require 'vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Settings;

try {
    // Get PhpSpreadsheet version
    $version = Settings::VERSION;
    echo "PhpSpreadsheet version installed: " . htmlspecialchars($version);
} catch (\Throwable $e) {
    echo "Error: PhpSpreadsheet might not be installed.<br>";
    echo "Details: " . htmlspecialchars($e->getMessage());
}
