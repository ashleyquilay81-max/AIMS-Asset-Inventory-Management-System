<?php
include 'db_conn.php'; // Your PDO asset DB connection

$far_id = isset($_GET['far_id']) ? intval($_GET['far_id']) : 0;
$images = [];
$pdfs = [];

if ($far_id > 0) {
    // Prepare PDO statement to fetch both images and PDFs
    $stmt = $pdoAsset->prepare("SELECT image, pdf FROM far_requests WHERE id = :far_id");
    $stmt->execute(['far_id' => $far_id]);

    // Fetch row
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        echo json_encode(['error' => 'No FAR found with this ID.']);
        exit;
    }

    // Handle images
    if (!empty($row['image'])) {
        // Split and filter comma-separated images
        $images = array_filter(array_map('trim', explode(',', $row['image'])));
    }

    // Handle PDFs
    if (!empty($row['pdf'])) {
        // Split and filter comma-separated PDF files
        $pdfs = array_filter(array_map('trim', explode(',', $row['pdf'])));
    }
}

// Return JSON with both images and PDFs
echo json_encode([
    'images' => $images,
    'pdfs' => $pdfs
]);
