<?php
session_start();
if (
    !isset($_SESSION['LoginID']) || 
    !isset($_SESSION['what_system']) || 
    $_SESSION['what_system'] !== 'TRACKSYNC'
) {
    header("Location: login.php");
    exit;
}

require_once 'approval_log_helper.php';
require_once 'approvers_helper.php';

$currentUser = $_SESSION['EmployeeName'] ?? 'Unknown';
$currentLoginID = $_SESSION['LoginID'] ?? '';
date_default_timezone_set('Asia/Manila');
$time_now = date('Y-m-d H:i:s');

// --- DATABASE CONNECTION (PDO) ---
include 'db_conn.php'; // provides $pdoAsset

// --- VALIDATE REQUEST METHOD ---
if($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: disposal_approval.php");
    exit;
}

// --- VALIDATE INPUT PARAMETERS ---
$batch_id = $_POST['batch_id'] ?? '';
$approver = $_POST['approver'] ?? '';
$action = $_POST['action_type'] ?? '';

if(!$batch_id || !$approver || !$action) {
    $_SESSION['msg'] = "Invalid request: Missing parameters.";
    header("Location: disposal_approval.php");
    exit;
}

// --- Get user's approver role ---
$userRole = getUserApproverRole($pdoAsset, $currentLoginID);
if(!$userRole) {
    $_SESSION['msg'] = "Access denied: You are not an authorized approver.";
    header("Location: disposal_approval.php");
    exit;
}

// --- Verify posted approver matches user's role ---
if($approver !== $userRole) {
    $_SESSION['msg'] = "Invalid request: Approver role mismatch.";
    header("Location: disposal_approval.php");
    exit;
}

// --- Fetch disposal batch using PDO ---
$stmt = $pdoAsset->prepare("SELECT * FROM disposal WHERE disposal_batch_id=? LIMIT 1");
$stmt->execute([$batch_id]);
$disposal = $stmt->fetch(PDO::FETCH_ASSOC);

if(!$disposal) {
    $_SESSION['msg'] = "Disposal batch not found.";
    header("Location: disposal_approval.php");
    exit;
}

$disposal_id = intval($disposal['id']);
$status_before = $disposal['status'];
$forward_to_before = $disposal['forward_to'];
$new_status = $status_before;
$forward_to = null;

// --- Get approver sequence ---
$approver_sequence = getApproverSequence($pdoAsset, $approver);
if($approver_sequence === 0){
    $_SESSION['msg'] = "Invalid approver.";
    header("Location: disposal_approval.php");
    exit;
}

// --- Get next approver in sequence for FAD module ---
$nextApprover = getNextApprover($pdoAsset, $approver, 'FAD');

// --- Determine new status and forward ---
if($action === 'approve_stop'){
    $new_status = 'Approved';
} elseif($action === 'approve_forward'){
    if($nextApprover){
        $new_status = 'Pending';
        $forward_to = $nextApprover['approver_code'];
    } else {
        $new_status = 'Approved';
    }
} elseif($action === 'decline'){
    $new_status = 'Declined';
}

// --- Normalize action for approvals table ---
$action_to_save = in_array($action, ['approve_stop', 'approve_forward', 'approve']) ? 'approve' : 'decline';

// --- Check if this approver has already approved/declined ---
$check_stmt = $pdoAsset->prepare("
    SELECT COUNT(*) as count FROM approvals 
    WHERE module_type='FAD' AND module_id=? AND approver_sequence=?
");
$check_stmt->execute([$disposal_id, $approver_sequence]);
$check_row = $check_stmt->fetch(PDO::FETCH_ASSOC);

if($check_row['count'] > 0){
    $_SESSION['msg'] = "You have already approved/declined this disposal batch.";
    header("Location: disposal_approval.php");
    exit;
}

// --- Update disposal batch status and forward_to ---
$update_stmt = $pdoAsset->prepare("UPDATE disposal SET status=?, forward_to=? WHERE disposal_batch_id=?");
$update_stmt->execute([$new_status, $forward_to, $batch_id]);

// --- IF FINAL APPROVAL, mark assets as DISPOSED ---
if($new_status === 'Approved') {
    // Fetch all asset tags in this batch
    $assetStmt = $pdoAsset->prepare("SELECT asset_tag FROM disposal WHERE disposal_batch_id=?");
    $assetStmt->execute([$batch_id]);
    $assets = $assetStmt->fetchAll(PDO::FETCH_COLUMN);

    // Update monitoring table
    if(!empty($assets)){
        $inQuery = implode(',', array_fill(0, count($assets), '?'));
        $updateMonitoring = $pdoAsset->prepare("UPDATE monitoring SET asset_status='DISPOSED' WHERE asset_tag_number IN ($inQuery)");
        $updateMonitoring->execute($assets);
    }
}

// --- Insert into approvals table ---
$insert_stmt = $pdoAsset->prepare("
    INSERT INTO approvals (module_type, module_id, approver_sequence, approver_name, action, action_date)
    VALUES ('FAD', ?, ?, ?, ?, NOW())
");
$insert_stmt->execute([$disposal_id, $approver_sequence, $currentUser, $action_to_save]);

// --- Log the action ---
logApprovalAction(
    $pdoAsset, 
    'FAD', 
    $batch_id, 
    $currentUser, 
    $approver, 
    $action_to_save, 
    $status_before, 
    $new_status,
    $forward_to_before,
    $forward_to
);

// --- Set session message ---
if($new_status === 'Approved'){
    $_SESSION['msg'] = "Disposal batch {$batch_id} approved successfully. Assets are now marked as DISPOSED.";
} elseif($new_status === 'Declined'){
    $_SESSION['msg'] = "Disposal batch {$batch_id} declined.";
} elseif($forward_to){
    $nextApproverName = getApproverName($pdoAsset, $forward_to);
    $_SESSION['msg'] = "Disposal batch {$batch_id} approved and forwarded to next approver.";
} else {
    $_SESSION['msg'] = "Disposal batch {$batch_id} updated successfully.";
}

header("Location: disposal_approval.php");
exit;
?>
