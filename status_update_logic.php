<?php
session_start();

if (
    !isset($_SESSION['LoginID']) || 
    !isset($_SESSION['what_system']) || 
    $_SESSION['what_system'] !== 'TRACKSYNC'
) {
    header('Location: login.php');
    exit;
}

date_default_timezone_set('Asia/Manila');

// --- Include helpers and DB connection ---
require_once 'approval_log_helper.php';
require_once 'approvers_helper.php';
require 'db_conn.php'; // provides $pdoAsset

// --- Validate POST ---
if (!isset($_POST['id'], $_POST['approver'], $_POST['action'])) {
    $_SESSION['msg'] = "Invalid request.";
    header('Location: status.php');
    exit;
}

$batch_id = intval($_POST['id']);
$approver = $_POST['approver'];
$action = $_POST['action'];

// ✅ Use session EmployeeName for approver display
$currentUser = $_SESSION['EmployeeName'] ?? 'Unknown';

// --- Approver sequence & next approver ---
$approver_sequence = getApproverSequence($pdoAsset, $approver);
if ($approver_sequence === 0) {
    $_SESSION['msg'] = "Invalid approver.";
    header('Location: status.php');
    exit;
}
$nextApprover = getNextApprover($pdoAsset, $approver, 'FAT');

// --- Fetch FAT record using PDO ---
$stmt = $pdoAsset->prepare("SELECT * FROM asset_transfers WHERE id = ?");
$stmt->execute([$batch_id]);
$fat = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$fat) {
    $_SESSION['msg'] = "FAT not found.";
    header('Location: status.php');
    exit;
}

$status_before = $fat['status'];
$new_status = $status_before;
$forward_to = null;

// --- Determine new status ---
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
}

// --- Check if approver already acted ---
$stmt = $pdoAsset->prepare("
    SELECT COUNT(*) FROM approvals 
    WHERE module_type = 'FAT' AND module_id = ? AND approver_sequence = ?
");
$stmt->execute([$batch_id, $approver_sequence]);
if ($stmt->fetchColumn() > 0) {
    $_SESSION['msg'] = "You have already approved/declined this FAT.";
    header('Location: status.php');
    exit;
}

// --- Save approval ---
$action_to_save = in_array($action, ['approve_stop','approve_forward','approve']) ? 'approve' : $action;
$stmt = $pdoAsset->prepare("
    INSERT INTO approvals (module_type, module_id, approver_sequence, approver_name, action, action_date)
    VALUES ('FAT', ?, ?, ?, ?, NOW())
");
$stmt->execute([$batch_id, $approver_sequence, $currentUser, $action_to_save]);

// --- Log action ---
logApprovalAction($pdoAsset, 'FAT', $fat['id'], $currentUser, $approver, $action_to_save, $status_before, $new_status);

// --- Handle Decline ---
if ($new_status === 'Declined') {
    $stmt = $pdoAsset->prepare("UPDATE asset_transfers SET status = 'Declined', forward_to = NULL WHERE id = ?");
    $stmt->execute([$batch_id]);

    $_SESSION['msg'] = "FAT #{$fat['id']} has been declined by {$currentUser}.";
    header('Location: status.php');
    exit;
}

// --- Update FAT status and forward_to ---
$stmt = $pdoAsset->prepare("UPDATE asset_transfers SET status = ?, forward_to = ? WHERE id = ?");
$stmt->execute([$new_status, $forward_to, $batch_id]);

// --- If Approved, process asset tags ---
if ($new_status === 'Approved') {
    try {
        $pdoAsset->beginTransaction();

        $stmt = $pdoAsset->prepare("SELECT * FROM asset_transfers WHERE id = ?");
        $stmt->execute([$batch_id]);
        $assets = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $branch_codes = ["LAGUNA"=>"01","CEBU"=>"02","ROSARIO"=>"03","LIMA"=>"04","FPIP"=>"05","NORTH"=>"06"];

        foreach ($assets as $asset) {
            $old_tag = trim($asset['asset_tag']);
            $transferToBranch = strtoupper(trim($asset['transfer_to']));
            $transferToArea   = strtoupper(trim($asset['area_to'] ?? ''));
            $department_to    = strtoupper(trim($asset['department_to'] ?? ''));
            $transfer_date    = $asset['transfer_date'];

            if (!isset($branch_codes[$transferToBranch])) {
                throw new Exception("Invalid branch: " . $transferToBranch);
            }
            $new_branch_code = $branch_codes[$transferToBranch];

            $stmtMon = $pdoAsset->prepare("SELECT * FROM monitoring WHERE asset_tag_number = ? LIMIT 1");
            $stmtMon->execute([$old_tag]);
            $mon = $stmtMon->fetch(PDO::FETCH_ASSOC);
            if (!$mon) throw new Exception("Monitoring record missing for tag: " . $old_tag);

            $current_tag = $mon['asset_tag_number'];
            $parts = explode('-', explode('.', $current_tag)[0]);
            $catCode = $parts[1] ?? 'XXX';
            $yyMMSeq = $parts[4] ?? '2511001';
            $yyMM = substr($yyMMSeq,0,4);
            $new_dept = $department_to ?: ($mon['department'] ?? 'UNK');

            $pattern = "FA-{$catCode}-{$new_branch_code}-{$new_dept}-{$yyMM}%";

            $stmt1 = $pdoAsset->prepare("SELECT MAX(CAST(RIGHT(asset_tag_number,3) AS UNSIGNED)) FROM monitoring WHERE asset_tag_number LIKE ?");
            $stmt1->execute([$pattern]);
            $max1 = intval($stmt1->fetchColumn() ?? 0);

            $stmt2 = $pdoAsset->prepare("SELECT MAX(CAST(RIGHT(asset_tag,3) AS UNSIGNED)) FROM far_items WHERE asset_tag LIKE ?");
            $stmt2->execute([$pattern]);
            $max2 = intval($stmt2->fetchColumn() ?? 0);

            $nextSeq = max($max1,$max2)+1;
            $newSeq = str_pad($nextSeq,3,"0",STR_PAD_LEFT);
            $new_tag = "FA-{$catCode}-{$new_branch_code}-{$new_dept}-{$yyMM}{$newSeq}";

            // Update monitoring
            $updateMon = $pdoAsset->prepare("
                UPDATE monitoring 
                SET asset_tag_number = ?, branch = ?, department = ?, asset_condition = 'GOOD', transfer_date = ?, series_number = ? 
                WHERE asset_tag_number = ?
            ");
            $updateMon->execute([$new_tag, $transferToBranch, $new_dept, $transfer_date, $nextSeq, $current_tag]);

            // Update far_items if exists
            $checkFar = $pdoAsset->prepare("SELECT COUNT(*) FROM far_items WHERE asset_tag = ? OR asset_tag_transfer = ?");
            $checkFar->execute([$current_tag, $current_tag]);
            $farExists = intval($checkFar->fetchColumn());

            if ($farExists > 0) {
                $updateFar = $pdoAsset->prepare("
                    UPDATE far_items 
                    SET asset_tag_transfer = ?, department = ?, location = ? 
                    WHERE asset_tag = ? OR asset_tag_transfer = ?
                ");
                $updateFar->execute([$new_tag, $new_dept, $transferToArea, $current_tag, $current_tag]);
            }

            // Update asset_transfers
            $stmt = $pdoAsset->prepare("
                UPDATE asset_transfers
                SET asset_tag_transfer = ?, department_to = 'Approved', status = 'Approved', forward_to = NULL
                WHERE id = ?
            ");
            $stmt->execute([$new_tag, $asset['id']]);
        }

        $pdoAsset->commit();
        $_SESSION['msg'] = "FAT #{$fat['id']} fully approved. Asset tags updated.";

    } catch(Exception $e) {
        $pdoAsset->rollBack();
        $_SESSION['msg'] = "Error processing approval: ".$e->getMessage();
    }
} elseif ($forward_to) {
    $nextApproverName = getApproverName($pdoAsset, $forward_to);
    $_SESSION['msg'] = "FAT #{$fat['id']} approved and forwarded to next approver.";
} else {
    $_SESSION['msg'] = "FAT #{$fat['id']} updated successfully.";
}

header('Location: status.php');
exit;
?>
