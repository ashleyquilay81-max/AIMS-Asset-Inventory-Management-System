<?php
session_start();
include 'db_conn.php';

header('Content-Type: application/json');

if (!isset($_GET['batch_id']) || empty($_GET['batch_id'])) {
    echo json_encode(['images' => [], 'pdfs' => []]);
    exit;
}

$batchId = $_GET['batch_id'];

try {
    $sql = "SELECT image_file, pdf_file FROM asset_transfers WHERE batch_id = :batch_id";
    $stmt = $pdoAsset->prepare($sql);
    $stmt->bindParam(':batch_id', $batchId, PDO::PARAM_INT);
    $stmt->execute();

    $attachments = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $images = [];
    $pdfs = [];
    $imagesNotFound = [];
    $pdfsNotFound = [];

    foreach ($attachments as $attachment) {
        // Handle images
        if (!empty($attachment['image_file'])) {
            $imgFiles = array_filter(array_map('trim', explode(',', $attachment['image_file'])));
            foreach ($imgFiles as $img) {
                $fullPath = __DIR__ . '/attached_fat/' . $img;
                if (file_exists($fullPath)) {
                    $images[] = $img;
                    error_log("✓ Image found: $img");
                } else {
                    $imagesNotFound[] = $img;
                    error_log("✗ Image NOT found: $img (path: $fullPath)");
                }
            }
        }
        
        // Handle PDFs
        if (!empty($attachment['pdf_file'])) {
            $pdfFiles = array_filter(array_map('trim', explode(',', $attachment['pdf_file'])));
            foreach ($pdfFiles as $pdf) {
                $fullPath = __DIR__ . '/attached_fat/' . $pdf;
                if (file_exists($fullPath)) {
                    $pdfs[] = $pdf;
                    error_log("✓ PDF found: $pdf");
                } else {
                    $pdfsNotFound[] = $pdf;
                    error_log("✗ PDF NOT found: $pdf (path: $fullPath)");
                }
            }
        }
    }

    $images = array_unique($images);
    $pdfs = array_unique($pdfs);

    echo json_encode([
        'images' => array_values($images),
        'pdfs' => array_values($pdfs),
        'debug' => [
            'images_not_found' => $imagesNotFound,
            'pdfs_not_found' => $pdfsNotFound
        ]
    ]);

} catch (Exception $e) {
    error_log("Error in get_attachments.php: " . $e->getMessage());
    echo json_encode(['images' => [], 'pdfs' => []]);
}
?>
