<?php
session_start();
include 'db_conn.php';
date_default_timezone_set('Asia/Manila');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $disposal_date = $_POST['disposal_date'];
    $asset_tags = $_POST['asset_tag'] ?? [];
    $quantities = $_POST['quantity'] ?? [];
    $descriptions = $_POST['description'] ?? [];
    $locations = $_POST['location'] ?? [];
    $acquisition_dates = $_POST['acquisition_date'] ?? [];
    $reasons = $_POST['reason'] ?? [];
    $methods = $_POST['method'] ?? [];
    $method_texts = $_POST['method_text'] ?? [];
    $buyers = $_POST['buyer'] ?? [];
    $addresses = $_POST['address'] ?? [];
    $selling_prices = $_POST['selling_price'] ?? [];
    $original_values = $_POST['original_value'] ?? [];
    $total_values = $_POST['total_value'] ?? [];
    $net_book_values = $_POST['net_book_value'] ?? [];
    $currencies = $_POST['currency'] ?? [];
    $images = $_FILES['picture'] ?? null;
    $pdf_files = $_FILES['pdf_file'] ?? null;
    $prepared_by = $_POST['prepared_by'] ?? ($_SESSION['user_name'] ?? 'Unknown');
    $timestamp = date('Y-m-d H:i:s');
    $requested_by = $_POST['requested_by'] ?? '';
    $verified_by = $_POST['verified_by'] ?? '';

    try {
        // 1️⃣ Generate FAD number
        $yearMonth = date('Y-m');

        $stmtSeries = $pdoAsset->prepare("
            SELECT fad_no FROM disposal
            WHERE fad_no LIKE :ym_like
            ORDER BY fad_no DESC LIMIT 1
        ");
        $stmtSeries->execute([':ym_like' => $yearMonth . '-%']);
        $lastFad = $stmtSeries->fetch(PDO::FETCH_ASSOC);

        if ($lastFad && !empty($lastFad['fad_no'])) {
            $lastSeries = (int)substr($lastFad['fad_no'], -3);
            $newSeries = str_pad($lastSeries + 1, 3, '0', STR_PAD_LEFT);
        } else {
            $newSeries = '001';
        }

        $fad_no = $yearMonth . '-' . $newSeries;

        // 2️⃣ Generate batch ID
        $batch_id = 'FADRF-' . date('Y-m-d') . '-' . uniqid();

        // 3️⃣ Setup upload directories
        $uploadDir = __DIR__ . "/attached_pictures_fad/";
        $uploadDirPdf = __DIR__ . "/attached_pdf_fad/";

        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0777, true)) {
            throw new Exception("Failed to create upload directory: $uploadDir");
        }
        if (!is_dir($uploadDirPdf) && !mkdir($uploadDirPdf, 0777, true)) {
            throw new Exception("Failed to create PDF upload directory: $uploadDirPdf");
        }

        chmod($uploadDir, 0777);
        chmod($uploadDirPdf, 0777);

        if (!is_writable($uploadDir) || !is_writable($uploadDirPdf)) {
            throw new Exception("Upload directories are not writable.");
        }

        // 4️⃣ Prepare SQL statements
        $stmt = $pdoAsset->prepare("
            INSERT INTO disposal (
                disposal_batch_id,
                fad_no,
                disposal_date,
                asset_tag,
                quantity,
                description,
                location,
                acquisition_date,
                reason,
                method,
                other_method,
                buyer,
                address,
                selling_price,
                original_value,
                total_value,
                net_book_value,
                currency,
                pictures,
                pdf_file,
                prepared_by,
                requested_by,
                verified_by,
                submission_timestamp
            ) VALUES (
                :disposal_batch_id,
                :fad_no,
                :disposal_date,
                :asset_tag,
                :quantity,
                :description,
                :location,
                :acquisition_date,
                :reason,
                :method,
                :other_method,
                :buyer,
                :address,
                :selling_price,
                :original_value,
                :total_value,
                :net_book_value,
                :currency,
                :pictures,
                :pdf_file,
                :prepared_by,
                :requested_by,
                :verified_by,
                :timestamp
            )
        ");

        $updateMonitoring = $pdoAsset->prepare("
            UPDATE monitoring
            SET asset_status = 'DISPOSED'
            WHERE asset_tag_number = :asset_tag_number
        ");

        // 5️⃣ Loop through all assets
        foreach ($asset_tags as $index => $asset_tag) {

            $quantity = $quantities[$index] ?? 0;
            $description = $descriptions[$index] ?? '';
            $location = $locations[$index] ?? '';
            $acquisition_date = $acquisition_dates[$index] ?? null;
            $reason = $reasons[$index] ?? '';
            $method_main = $methods[$index] ?? '';
            $method_text = $method_texts[$index] ?? '';
            $buyer = $buyers[$index] ?? null;
            $address = $addresses[$index] ?? null;
            $selling_price = $selling_prices[$index] ?? null;
            $original_value = $original_values[$index] ?? 0;
            $total_value = $total_values[$index] ?? 0;
            $net_book_value = $net_book_values[$index] ?? 0;
            $currency = $currencies[$index] ?? 'PHP';

            $method = $method_main;
            $other_method = $method_text;

            // -------------------
            // Handle image upload
            // -------------------
            $imagePath = null;
            if ($images && isset($images['tmp_name'][$index]) && !empty($images['tmp_name'][$index])) {
                $tmpName = $images['tmp_name'][$index];
                $originalName = $images['name'][$index];
                $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
                $allowedTypes = ['jpg','jpeg','png','gif','bmp','webp'];

                if (in_array($ext, $allowedTypes) && file_exists($tmpName)) {
                    $newName = 'img_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $asset_tag) . '_' . time() . '_' . uniqid() . '.' . $ext;
                    $fullPath = $uploadDir . $newName;
                    if (move_uploaded_file($tmpName, $fullPath)) {
                        $imagePath = $newName;
                    }
                }
            }

            // -------------------
            // Handle PDF upload
            // -------------------
            $pdfPath = null;
            if ($pdf_files && isset($pdf_files['tmp_name'][$index]) && !empty($pdf_files['tmp_name'][$index])) {
                $tmpNamePdf = $pdf_files['tmp_name'][$index];
                $originalNamePdf = $pdf_files['name'][$index];
                $extPdf = strtolower(pathinfo($originalNamePdf, PATHINFO_EXTENSION));

                if ($extPdf === 'pdf' && file_exists($tmpNamePdf)) {
                    $newNamePdf = 'pdf_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $asset_tag) . '_' . time() . '_' . uniqid() . '.pdf';
                    $fullPathPdf = $uploadDirPdf . $newNamePdf;
                    if (move_uploaded_file($tmpNamePdf, $fullPathPdf)) {
                        $pdfPath = $newNamePdf;
                    }
                }
            }

            // -------------------
            // Insert into DB
            // -------------------
            $stmt->execute([
                ':disposal_batch_id' => $batch_id,
                ':fad_no' => $fad_no,
                ':disposal_date' => $disposal_date,
                ':asset_tag' => $asset_tag,
                ':quantity' => $quantity,
                ':description' => $description,
                ':location' => $location,
                ':acquisition_date' => $acquisition_date,
                ':reason' => $reason,
                ':method' => $method,
                ':other_method' => $other_method,
                ':buyer' => $buyer,
                ':address' => $address,
                ':selling_price' => $selling_price,
                ':original_value' => $original_value,
                ':total_value' => $total_value,
                ':net_book_value' => $net_book_value,
                ':currency' => $currency,
                ':pictures' => $imagePath,
                ':pdf_file' => $pdfPath,
                ':prepared_by' => $prepared_by,
                ':requested_by' => $requested_by,
                ':verified_by' => $verified_by,
                ':timestamp' => $timestamp
            ]);

            // Update monitoring table
            $updateMonitoring->execute([':asset_tag_number' => $asset_tag]);
        }

        // 6️⃣ Success
        $_SESSION['success_disposal_batch_id'] = $batch_id;
        $_SESSION['success_message'] = "Disposal request submitted successfully!";
        header("Location: disposal.php");
        exit;

    } catch (PDOException $e) {
        error_log("Database Error: " . $e->getMessage());
        echo "Database Error: " . $e->getMessage();
        exit;
    } catch (Exception $e) {
        error_log("Error: " . $e->getMessage());
        echo "Error: " . $e->getMessage();
        exit;
    }

} else {
    header("Location: disposal.php");
    exit;
}