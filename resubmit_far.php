<?php
session_start();
date_default_timezone_set('Asia/Manila');

// --- SESSION CHECK ---
if (
    !isset($_SESSION['LoginID']) || 
    !isset($_SESSION['what_system']) || 
    $_SESSION['what_system'] !== 'TRACKSYNC'
) {
    header('Location: login.php');
    exit;
}

// --- DATABASE CONNECTION ---
include 'db_conn.php'; // Provides $pdoAsset

// --- CHECK IF POST REQUEST ---
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: declined_far.php');
    exit;
}

// --- GET FORM DATA ---
$far_id = isset($_POST['far_id']) ? intval($_POST['far_id']) : 0;
$item_id = isset($_POST['item_id']) ? intval($_POST['item_id']) : 0;

// FAR Request fields
$date = isset($_POST['date']) ? trim($_POST['date']) : '';
$delivery_date = isset($_POST['delivery_date']) ? trim($_POST['delivery_date']) : null;
$supplier_name = isset($_POST['supplier_name']) ? trim($_POST['supplier_name']) : '';
$courier = isset($_POST['courier']) ? trim($_POST['courier']) : null;
$transfer_to = isset($_POST['transfer_to']) ? trim($_POST['transfer_to']) : null;
$terms = isset($_POST['terms']) ? trim($_POST['terms']) : null;
$mode = isset($_POST['mode']) ? trim($_POST['mode']) : null;
$place_delivery = isset($_POST['place_delivery']) ? trim($_POST['place_delivery']) : null;
$others = isset($_POST['others']) ? trim($_POST['others']) : null;
$far_remarks = isset($_POST['far_remarks']) ? trim($_POST['far_remarks']) : null;

// FAR Item fields
$item_code = isset($_POST['item_code']) ? trim($_POST['item_code']) : null;
$description = isset($_POST['description']) ? trim($_POST['description']) : '';
$asset_category = isset($_POST['asset_category']) ? trim($_POST['asset_category']) : null;
$category = isset($_POST['category']) ? trim($_POST['category']) : null;
$location = isset($_POST['location']) ? trim($_POST['location']) : null;
$item_department = isset($_POST['item_department']) ? trim($_POST['item_department']) : '';
$currency = isset($_POST['currency']) ? trim($_POST['currency']) : 'peso';
$quantity = isset($_POST['quantity']) ? intval($_POST['quantity']) : 0;
$unit_price = isset($_POST['unit_price']) ? floatval($_POST['unit_price']) : 0;
$amount = isset($_POST['amount']) ? floatval($_POST['amount']) : 0;
$price_usd = isset($_POST['price_usd']) ? trim($_POST['price_usd']) : null;

// --- VALIDATE REQUIRED FIELDS ---
if ($far_id <= 0 || $item_id <= 0 || empty($date) || empty($supplier_name) || empty($description) || $quantity <= 0 || $unit_price < 0) {
    $_SESSION['error'] = 'All required fields must be filled out correctly.';
    header('Location: declined_far.php');
    exit;
}

// --- RECALCULATE AMOUNT ---
$amount = $quantity * $unit_price;

try {
    // Begin transaction
    $pdoAsset->beginTransaction();
    
    // --- CLEAR OLD APPROVAL RECORDS ---
    // This is critical: when re-submitting, we need to clear previous approval/decline records
    // so the approvers can review the FAR again
    $stmtClearApprovals = $pdoAsset->prepare("
        DELETE FROM approvals 
        WHERE module_type = 'FAR' AND module_id = :far_id
    ");
    $stmtClearApprovals->bindParam(':far_id', $far_id, PDO::PARAM_INT);
    $stmtClearApprovals->execute();
    
    // --- UPDATE far_requests table ---
    $stmt1 = $pdoAsset->prepare("
        UPDATE far_requests
        SET 
            date = :date,
            delivery_date = :delivery_date,
            supplier_name = :supplier_name,
            courier = :courier,
            transfer_to = :transfer_to,
            terms = :terms,
            mode = :mode,
            place_delivery = :place_delivery,
            others = :others,
            remarks = :far_remarks,
            status = 'Pending',
            forward_to = NULL,
            declined_by = NULL,
            declined_time = NULL
        WHERE id = :far_id
    ");
    
    $stmt1->bindParam(':date', $date);
    $stmt1->bindParam(':delivery_date', $delivery_date);
    $stmt1->bindParam(':supplier_name', $supplier_name);
    $stmt1->bindParam(':courier', $courier);
    $stmt1->bindParam(':transfer_to', $transfer_to);
    $stmt1->bindParam(':terms', $terms);
    $stmt1->bindParam(':mode', $mode);
    $stmt1->bindParam(':place_delivery', $place_delivery);
    $stmt1->bindParam(':others', $others);
    $stmt1->bindParam(':far_remarks', $far_remarks);
    $stmt1->bindParam(':far_id', $far_id, PDO::PARAM_INT);
    $stmt1->execute();
    
    // --- UPDATE far_items table ---
    $stmt2 = $pdoAsset->prepare("
        UPDATE far_items
        SET 
            item_code = :item_code,
            description = :description,
            asset_category = :asset_category,
            category = :category,
            location = :location,
            department = :item_department,
            currency = :currency,
            quantity = :quantity,
            unit_price = :unit_price,
            amount = :amount,
            price_usd = :price_usd
        WHERE id = :item_id AND far_id = :far_id
    ");
    
    $stmt2->bindParam(':item_code', $item_code);
    $stmt2->bindParam(':description', $description);
    $stmt2->bindParam(':asset_category', $asset_category);
    $stmt2->bindParam(':category', $category);
    $stmt2->bindParam(':location', $location);
    $stmt2->bindParam(':item_department', $item_department);
    $stmt2->bindParam(':currency', $currency);
    $stmt2->bindParam(':quantity', $quantity, PDO::PARAM_INT);
    $stmt2->bindParam(':unit_price', $unit_price);
    $stmt2->bindParam(':amount', $amount);
    $stmt2->bindParam(':price_usd', $price_usd);
    $stmt2->bindParam(':item_id', $item_id, PDO::PARAM_INT);
    $stmt2->bindParam(':far_id', $far_id, PDO::PARAM_INT);
    $stmt2->execute();
    
    // Commit transaction
    $pdoAsset->commit();
    
    $_SESSION['success'] = 'Asset has been successfully re-submitted for approval!';
    header('Location: declined_far.php');
    exit;
    
} catch (PDOException $e) {
    // Rollback transaction on error
    $pdoAsset->rollBack();
    $_SESSION['error'] = 'Error re-submitting asset: ' . $e->getMessage();
    header('Location: declined_far.php');
    exit;
}
?>