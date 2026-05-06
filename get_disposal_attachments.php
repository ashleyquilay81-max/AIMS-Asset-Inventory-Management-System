<?php
session_start();
header('Content-Type: application/json');

// Session check
if (
    !isset($_SESSION['LoginID']) || 
    !isset($_SESSION['what_system']) || 
    $_SESSION['what_system'] !== 'TRACKSYNC'
) {
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

// Get batch_id from request
$batchId = $_GET['batch_id'] ?? '';

if (empty($batchId)) {
    echo json_encode(['error' => 'No batch_id provided']);
    exit;
}

// Initialize response arrays
$images = [];
$pdfs = [];

// Database lookup from disposal table
include 'db_conn.php';

try {
    // Fetch all records for this batch_id
    $stmt = $pdoAsset->prepare("
        SELECT pictures, pdf_file 
        FROM disposal 
        WHERE disposal_batch_id = :batch_id
    ");
    $stmt->execute(['batch_id' => $batchId]);
    $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($records as $record) {
        // Process pictures column (assuming comma-separated if multiple)
        if (!empty($record['pictures'])) {
            $pictureFiles = explode(',', $record['pictures']);
            foreach ($pictureFiles as $pic) {
                $pic = trim($pic);
                if (!empty($pic) && !in_array($pic, $images)) {
                    $images[] = $pic;
                }
            }
        }
        
        // Process pdf_file column (assuming comma-separated if multiple)
        if (!empty($record['pdf_file'])) {
            $pdfFiles = explode(',', $record['pdf_file']);
            foreach ($pdfFiles as $pdf) {
                $pdf = trim($pdf);
                if (!empty($pdf) && !in_array($pdf, $pdfs)) {
                    $pdfs[] = $pdf;
                }
            }
        }
    }
    
} catch (PDOException $e) {
    error_log("Error fetching disposal attachments: " . $e->getMessage());
    echo json_encode([
        'error' => 'Database error',
        'message' => $e->getMessage()
    ]);
    exit;
}

// Return JSON response
echo json_encode([
    'images' => $images,
    'pdfs' => $pdfs,
    'batch_id' => $batchId
]);