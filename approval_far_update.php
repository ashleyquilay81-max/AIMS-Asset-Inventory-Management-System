<?php
session_start();
date_default_timezone_set('Asia/Manila');

if (
    !isset($_SESSION['LoginID']) || 
    !isset($_SESSION['what_system']) || 
    $_SESSION['what_system'] !== 'TRACKSYNC'
) {
    header("Location: login.php");
    exit;
}

// --- Include helpers ---
require_once 'approval_log_helper.php';
require_once 'approvers_helper.php';

// --- Get current user info from session ---
$currentUser = $_SESSION['EmployeeName'] ?? 'Unknown';
$currentLoginID = $_SESSION['LoginID'] ?? '';

// --- Include PDO connection ---
include 'db_conn.php'; // provides $pdoAsset

// --- Validate request ---
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $_SESSION['msg'] = "Invalid request method.";
    header("Location: approval_far.php");
    exit;
}

$far_id = $_POST['far_id'] ?? '';
$approver = $_POST['approver'] ?? '';
$action = $_POST['action'] ?? '';

if (!$far_id || !$approver || !$action) {
    $_SESSION['msg'] = "Invalid request: Missing parameters.";
    header("Location: approval_far.php");
    exit;
}

// --- Fetch FAR request ---
$stmtFar = $pdoAsset->prepare("SELECT * FROM far_requests WHERE id = ? LIMIT 1");
$stmtFar->execute([$far_id]);
$far = $stmtFar->fetch(PDO::FETCH_ASSOC);

if (!$far) {
    $_SESSION['msg'] = "FAR not found.";
    header("Location: approval_far.php");
    exit;
}

$far_no = $far['far_no'];
$status_before = $far['status'];
$forward_to_before = $far['forward_to'];
$new_status = $status_before;
$forward_to = null;

// --- Get approver sequence ---
$approver_sequence = getApproverSequence($pdoAsset, $approver);
if ($approver_sequence === 0) {
    $_SESSION['msg'] = "Invalid approver.";
    header("Location: approval_far.php");
    exit;
}

// --- Get next approver ---
$nextApprover = getNextApprover($pdoAsset, $approver, 'FAR');

// --- Determine new status and forward ---
if ($action === 'approve_stop') {
    $new_status = 'Approved';
} elseif ($action === 'approve_forward') {
    if ($nextApprover) {
        $new_status = 'Pending';
        $forward_to = $nextApprover['approver_code'];
    } else {
        $new_status = 'Approved';
    }
} elseif ($action === 'decline') {
    $new_status = 'Declined';

    // --- Step 1: Get all asset tags for this FAR ---
    $stmtAssets = $pdoAsset->prepare("
        SELECT asset_tag 
        FROM far_items 
        WHERE far_id = ?
    ");
    $stmtAssets->execute([$far_id]);
    $assets = $stmtAssets->fetchAll(PDO::FETCH_COLUMN);

    if (!empty($assets)) {
        // --- Step 2: Update monitoring table for all asset tags ---
        $placeholders = rtrim(str_repeat('?,', count($assets)), ','); // ?,?,?...
        $stmtUpdateMonitoring = $pdoAsset->prepare("
            UPDATE monitoring
            SET asset_status = 'DECLINED'
            WHERE asset_tag_number IN ($placeholders)
        ");
        $stmtUpdateMonitoring->execute($assets);

        // Optional debug log
        error_log("Updated asset_status to DECLINED for FAR ID $far_id, " . count($assets) . " assets.");
    } else {
        error_log("No assets found in far_items for FAR ID $far_id");
    }
} else {
    $_SESSION['msg'] = "Unknown action.";
    header("Location: approval_far.php");
    exit;
}

// --- Normalize action for approvals table ---
$action_to_save = in_array($action, ['approve_stop','approve_forward','approve']) ? 'approve' : 'decline';

// --- Check if this approver has already acted ---
$stmtCheck = $pdoAsset->prepare("
    SELECT COUNT(*) as count 
    FROM approvals 
    WHERE module_type='FAR' AND module_id=? AND approver_sequence=?
");
$stmtCheck->execute([$far_id, $approver_sequence]);
$check_row = $stmtCheck->fetch(PDO::FETCH_ASSOC);

if ($check_row['count'] > 0) {
    $_SESSION['msg'] = "You have already approved/declined this FAR.";
    header("Location: approval_far.php");
    exit;
}

// --- Update FAR status and forward_to ---
$stmtUpdate = $pdoAsset->prepare("
    UPDATE far_requests SET status=?, forward_to=? WHERE id=?
");
$stmtUpdate->execute([$new_status, $forward_to, $far_id]);

// --- Insert into approvals table ---
$stmtInsert = $pdoAsset->prepare("
    INSERT INTO approvals 
        (module_type, module_id, approver_sequence, approver_name, action, action_date)
    VALUES 
        ('FAR', ?, ?, ?, ?, NOW())
");
$stmtInsert->execute([$far_id, $approver_sequence, $currentUser, $action_to_save]);

// --- Log the action ---
logApprovalAction(
    $pdoAsset,
    'FAR',
    $far_no,
    $currentUser,
    $approver,
    $action_to_save,
    $status_before,
    $new_status,
    $forward_to_before,
    $forward_to
);

// --- Set session message ---
if ($new_status === 'Approved') {
    $_SESSION['msg'] = "FAR #{$far_no} approved successfully.";
} elseif ($new_status === 'Declined') {
    $_SESSION['msg'] = "FAR #{$far_no} declined.";
} elseif ($forward_to) {
    $nextApproverName = getApproverName($pdoAsset, $forward_to);
    $_SESSION['msg'] = "FAR #{$far_no} approved and forwarded to next approver.";
} else {
    $_SESSION['msg'] = "FAR #{$far_no} updated successfully.";
}

header("Location: approval_far.php");
exit;
?>
