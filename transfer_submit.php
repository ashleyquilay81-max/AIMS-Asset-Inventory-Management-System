<?php
session_start();

// --- SESSION CHECK ---
if (
    !isset($_SESSION['LoginID']) ||
    !isset($_SESSION['what_system']) ||
    $_SESSION['what_system'] !== 'TRACKSYNC'
) {
    header('Location: login.php');
    exit;
}

include "db_conn.php";

// DEBUG: Let's see what we're receiving
error_log("=== TRANSFER SUBMIT DEBUG ===");
error_log("POST data: " . print_r($_POST, true));
error_log("FILES data: " . print_r($_FILES, true));

// Basic Validation
$request_date = $_POST['request_date'] ?? date('Y-m-d');
$asset_tags = $_POST['asset_tags'] ?? [];
$descriptions = $_POST['description'] ?? [];
$acquisition_dates = $_POST['acquisition_date'] ?? [];
$quantities = $_POST['quantity'] ?? [];
$transfer_from_inputs = $_POST['transfer_from'] ?? [];
$transfer_tos = $_POST['transfer_to'] ?? [];
$transfer_dates = $_POST['transfer_date'] ?? [];
$requested_bys = $_POST['requested_by'] ?? [];
$noted_bys = $_POST['noted_by'] ?? [];
$positions_post = $_POST['position'] ?? [];
$reasons = $_POST['reason'] ?? [];
$departments = $_POST['department'] ?? [];
$altered_tags = $_POST['altered_tag'] ?? [];
$transfer_areas = $_POST['transfer_area'] ?? [];
$extra_branch = trim($_POST['extra_branch'] ?? '');

// Minimal validation
if (empty($asset_tags) || !is_array($asset_tags)) {
    die("Please select at least one asset tag.");
}

// Generate a unique batch ID
$batch_id = 'BATCH-' . date('YmdHis');

try {

    // ------------------------------------
    // GENERATE FAT NUMBER (YY-MM-XXX)
    // ------------------------------------
    $yy = date('y');
    $mm = date('m');
    $prefix = "$yy-$mm";

    $stmtFat = $pdoAsset->prepare("
        SELECT MAX(CAST(RIGHT(fat_no, 3) AS UNSIGNED)) AS max_seq
        FROM asset_transfers
        WHERE LEFT(fat_no, 5) = ?
    ");
    $stmtFat->execute([$prefix]);
    $rowFat = $stmtFat->fetch(PDO::FETCH_ASSOC);

    $nextSeq = $rowFat['max_seq'] ? $rowFat['max_seq'] + 1 : 1;
    $seq = str_pad($nextSeq, 3, "0", STR_PAD_LEFT);
    $fat_no = "$yy-$mm-$seq";

    error_log("Generated FAT No: $fat_no");

    // ------------------------------------
    // PREPARE INSERT STATEMENT
    // ------------------------------------
    $stmt = $pdoAsset->prepare("
        INSERT INTO asset_transfers
        (
            request_date,
            fat_no,
            asset_tag,
            asset_tag_transfer,
            acquisition_date,
            description,
            quantity,
            transfer_from,
            transfer_to,
            transfer_date,
            reason,
            department_from,
            department_to,
            requested_by,
            noted_by,
            position,
            status,
            batch_id,
            pdf_file,
            image_file
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, ?, ?)
    ");

    foreach ($asset_tags as $idx => $asset_tag) {

        $asset_tag = trim($asset_tag);
        if (!$asset_tag) continue;

        error_log("Processing asset: $asset_tag");

        $description = $descriptions[$asset_tag] ?? '';
        $quantity = intval($quantities[$asset_tag] ?? 0);
        $acquisition_date = $acquisition_dates[$asset_tag] ?? '';
        $transfer_from_value = $transfer_from_inputs[$asset_tag] ?? '';
        $transfer_to_value = $transfer_tos[$asset_tag] ?? '';
        $transfer_date = $transfer_dates[$asset_tag] ?? '';
        $department_to = strtoupper(trim($departments[$asset_tag] ?? ''));
        $altered_tag = trim($altered_tags[$asset_tag] ?? $asset_tag);
        $requested_by = $requested_bys[$asset_tag] ?? '';
        $noted_by = $noted_bys[$asset_tag] ?? '';
        $position = $positions_post[$asset_tag] ?? '';
        $reason = $reasons[$asset_tag] ?? '';
        $transfer_area = strtoupper(trim($transfer_areas[$asset_tag] ?? ''));

        // Format transfer_from
        $transfer_from_final = $transfer_from_value . ($extra_branch ? " - $extra_branch" : '');
        $transfer_to_final = $transfer_to_value;

        // Fetch original asset department
        $stmt_fetch = $pdoAsset->prepare("
            SELECT m.asset_tag_number
            FROM monitoring m
            WHERE m.asset_tag_number = ? 
               OR m.asset_tag_number = (
                   SELECT fi.asset_tag FROM far_items fi WHERE fi.asset_tag = ?
               )
            LIMIT 1
        ");
        $stmt_fetch->execute([$asset_tag, $asset_tag]);
        $asset_record = $stmt_fetch->fetch(PDO::FETCH_ASSOC);

        $current_department = 'UNK';
        if ($asset_record) {
            $original_tag = $asset_record['asset_tag_number'];
            $parts = explode('-', $original_tag);
            $current_department = $parts[3] ?? 'UNK';
        }

        // Required fields check
        if (empty($department_to) || empty($transfer_to_value) || empty($transfer_date)) {
            error_log("Skipping asset $asset_tag - missing required fields");
            continue;
        }

// -------------------
// Handle file uploads - DEBUGGING VERSION
// -------------------
$pdf_filename = null;
$image_filename = null;

// Check the structure of FILES array
error_log("Checking files for asset: $asset_tag");
if (isset($_FILES['pdf_file'])) {
    error_log("pdf_file structure: " . print_r($_FILES['pdf_file'], true));
}
if (isset($_FILES['image_file'])) {
    error_log("image_file structure: " . print_r($_FILES['image_file'], true));
}

// -------------------
// PDF Upload
// -------------------
$pdf_uploaded = false;

// Pattern 1: pdf_file_{asset_tag}
if (isset($_FILES["pdf_file_$asset_tag"]) && $_FILES["pdf_file_$asset_tag"]['error'] === UPLOAD_ERR_OK) {
    $pdf_uploaded = true;
    $pdf_tmp = $_FILES["pdf_file_$asset_tag"]['tmp_name'];
    $pdf_original_name = $_FILES["pdf_file_$asset_tag"]['name'];
    error_log("PDF Pattern 1 matched for $asset_tag");
}
// Pattern 2: pdf_file array with asset_tag key
elseif (isset($_FILES['pdf_file']['name'][$asset_tag]) &&
        !empty($_FILES['pdf_file']['name'][$asset_tag]) &&
        $_FILES['pdf_file']['error'][$asset_tag] === UPLOAD_ERR_OK) {
    $pdf_uploaded = true;
    $pdf_tmp = $_FILES['pdf_file']['tmp_name'][$asset_tag];
    $pdf_original_name = $_FILES['pdf_file']['name'][$asset_tag];
    error_log("PDF Pattern 2 matched for $asset_tag");
}

if ($pdf_uploaded) {
    $pdf_ext = strtolower(pathinfo($pdf_original_name, PATHINFO_EXTENSION));
    if ($pdf_ext !== 'pdf') {
        error_log("Invalid PDF file type for asset: $asset_tag");
        $pdf_filename = null;
    } else {
        $safe_asset_tag = preg_replace('/[^a-zA-Z0-9_-]/', '_', $asset_tag);
        $pdf_dir = __DIR__ . '/attached_fat/';
        if (!is_dir($pdf_dir)) mkdir($pdf_dir, 0777, true);

        $pdf_filename = 'pdf_' . $safe_asset_tag . '_' . time() . '_' . uniqid() . '.' . $pdf_ext;

        if (move_uploaded_file($pdf_tmp, $pdf_dir . $pdf_filename)) {
            error_log("PDF uploaded successfully: $pdf_dir$pdf_filename");
        } else {
            error_log("Failed to move PDF file for asset: $asset_tag");
            $pdf_filename = null;
        }
    }
} else {
    error_log("No PDF file uploaded for asset: $asset_tag");
}

// -------------------
// Image Upload
// -------------------
$image_uploaded = false;

// Pattern 1: image_file_{asset_tag}
if (isset($_FILES["image_file_$asset_tag"]) && $_FILES["image_file_$asset_tag"]['error'] === UPLOAD_ERR_OK) {
    $image_uploaded = true;
    $img_tmp = $_FILES["image_file_$asset_tag"]['tmp_name'];
    $img_original_name = $_FILES["image_file_$asset_tag"]['name'];
    error_log("Image Pattern 1 matched for $asset_tag");
}
// Pattern 2: image_file array with asset_tag key
elseif (isset($_FILES['image_file']['name'][$asset_tag]) &&
        !empty($_FILES['image_file']['name'][$asset_tag]) &&
        $_FILES['image_file']['error'][$asset_tag] === UPLOAD_ERR_OK) {
    $image_uploaded = true;
    $img_tmp = $_FILES['image_file']['tmp_name'][$asset_tag];
    $img_original_name = $_FILES['image_file']['name'][$asset_tag];
    error_log("Image Pattern 2 matched for $asset_tag");
}

if ($image_uploaded) {
    $img_ext = strtolower(pathinfo($img_original_name, PATHINFO_EXTENSION));
    if (!in_array($img_ext, ['jpg','jpeg','png','gif','webp'])) {
        error_log("Invalid image file type for asset: $asset_tag");
        $image_filename = null;
    } else {
        $safe_asset_tag = preg_replace('/[^a-zA-Z0-9_-]/', '_', $asset_tag);
        $img_dir = __DIR__ . '/attached_fat/';
        if (!is_dir($img_dir)) mkdir($img_dir, 0777, true);

        $image_filename = 'img_' . $safe_asset_tag . '_' . time() . '_' . uniqid() . '.' . $img_ext;

        if (move_uploaded_file($img_tmp, $img_dir . $image_filename)) {
            error_log("Image uploaded successfully: $img_dir$image_filename");
        } else {
            error_log("Failed to move image file for asset: $asset_tag");
            $image_filename = null;
        }
    }
} else {
    error_log("No image file uploaded for asset: $asset_tag");
}

// -------------------
// Ready for DB Insert
// -------------------
error_log("Inserting into DB - PDF: $pdf_filename, Image: $image_filename");
        
        $stmt->execute([
            $request_date,
            $fat_no,
            $asset_tag,
            $altered_tag,
            $acquisition_date,
            $description,
            $quantity,
            $transfer_from_final,
            $transfer_to_final,
            $transfer_date,
            $reason,
            $current_department,
            $department_to,
            $requested_by,
            $noted_by,
            $position,
            $batch_id,
            $pdf_filename,
            $image_filename
        ]);

        error_log("Record inserted successfully for asset: $asset_tag");

        // ------------------------------------
        // UPDATE monitoring AREA
        // ------------------------------------
        if (!empty($transfer_area)) {
            $stmt_area = $pdoAsset->prepare("
                UPDATE monitoring
                SET area = ?
                WHERE asset_tag_number = ?
            ");
            $stmt_area->execute([$transfer_area, $asset_tag]);
            error_log("Updated area for asset: $asset_tag");
        }
    }

    error_log("=== TRANSFER COMPLETE ===");
    
    echo "<script>
        alert('Transfer requests submitted successfully. FAT No: $fat_no');
        window.location.href='transfer.php';
    </script>";
    exit;

} catch (Exception $e) {
    error_log('Transfer submission error: ' . $e->getMessage());
    error_log('Stack trace: ' . $e->getTraceAsString());
    die('Error submitting request: ' . htmlspecialchars($e->getMessage()));
}