<?php
session_start();
date_default_timezone_set('Asia/Manila');

// --- SESSION CHECK ---
if (
    !isset($_SESSION['LoginID']) ||
    !isset($_SESSION['what_system']) ||
    $_SESSION['what_system'] !== 'TRACKSYNC'
) {
    header("Location: login.php");
    exit;
}

// --- CURRENT USER ---
$currentUser = $_SESSION['EmployeeName'] ?? 'Unknown';
$currentLoginID = $_SESSION['LoginID'] ?? '';

// --- DATABASE CONNECTION ---
include 'db_conn.php'; // provides $pdoAsset

// --- Get batch ID ---
$batch_id = isset($_GET['batch_id']) ? trim($_GET['batch_id']) : '';
if (!$batch_id) die("Invalid FAT Batch ID.");

// --- Fetch all transfers in this batch ---
$stmt = $pdoAsset->prepare("SELECT * FROM asset_transfers WHERE batch_id = ?");
$stmt->execute([$batch_id]);
$transfers = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (empty($transfers)) die("No transfer requests found for this batch.");

// --- Include approvers helper ---
require_once 'approvers_helper.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>FAT Preview - Batch <?= htmlspecialchars($batch_id) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
body { font-family: Arial, sans-serif; padding:20px; }
.transfer-form { border:none; padding:10px; margin:20px auto; max-width:100%; width:100%; }
.transfer-title { text-align:center; font-size:22px; font-weight:bold; margin:0; text-transform:uppercase; }
table { width:100%; border-collapse:collapse; table-layout:fixed; }
th, td { border:1px solid #000; padding:4px; font-size:10px; text-align:center; vertical-align:middle; word-wrap:break-word; overflow:hidden; }
.signature-row td { border:none; padding-top:30px; text-align:center; }
@media print { 
    @page { size: landscape; margin:5mm; }
    html, body { width:100%; margin:0; padding:0; display:block; }
    .transfer-form { width:98vw !important; margin:5mm auto 0 auto; padding:5px; border:none; }
    table { width:100% !important; font-size:9pt; }
    th, td { padding:3px; font-size:9pt; }
}
</style>
</head>
<body>
<div class="transfer-form">
<table>
<thead>
<tr>
<th colspan="3" style="border:none; padding:10px; text-align:left;">
<img src="img/KP_LOGO.png" alt="KP Logo" style="width:200px; height:auto;">
</th>
<th colspan="3" style="border:none; text-align:center; font-size:16px; font-weight:bold;">
FIXED ASSET TRANSFER FORM
</th>
<th colspan="3" style="border:none;"></th>
</tr>

<tr>
<th style="width:5%; font-size:9px; padding:2px; background-color:#d9d9d9;">Request Date</th>
<th style="width:20%; font-size:12px; padding:6px; background-color:#0f76bb;">Asset Tag Number</th>
<th style="width:6%; font-size:12px; padding:6px; background-color:#0f76bb;">Acquisition Date</th>
<th style="width:16%; font-size:12px; padding:6px; background-color:#0f76bb;">Description</th>
<th style="width:2%; font-size:12px; padding:6px; background-color:#0f76bb;">Quantity</th>
<th style="width:10%; font-size:12px; padding:6px; background-color:#0f76bb;">Transfer From</th>
<th style="width:10%; font-size:12px; padding:6px; background-color:#d9d9d9;">Transfer To</th>
<th style="width:10%; font-size:12px; padding:6px; background-color:#d9d9d9;">Transfer Date</th>
<td colspan="2" style="width:30%; font-size:12px; padding:6px; background-color:#d9d9d9;">Reason for Transfer</td>
</tr>
</thead>

<tbody>
<?php foreach($transfers as $transfer): ?>
<tr>
<td><?= htmlspecialchars($transfer['request_date']) ?></td>
<td><?= htmlspecialchars($transfer['asset_tag']) ?></td>
<td><?= htmlspecialchars($transfer['acquisition_date']) ?></td>
<td><?= htmlspecialchars($transfer['description']) ?></td>
<td><?= htmlspecialchars($transfer['quantity']) ?></td>
<td><?= htmlspecialchars(strtoupper($transfer['transfer_from'])) ?></td>
<td><?= htmlspecialchars($transfer['transfer_to']) ?></td>
<td><?= htmlspecialchars($transfer['transfer_date']) ?></td>
<td colspan="2"><?= nl2br(htmlspecialchars($transfer['reason'])) ?></td>
</tr>
<?php endforeach; ?>
</tbody>

<tfoot>
<tr style="height:30px;">
<td colspan="2" style="text-align:left;">Requested By:</td>
<td colspan="2" style="text-align:left;">Noted By:</td>
<td colspan="2" style="text-align:left;">Noted By:</td>
<td colspan="2" style="text-align:left;">Approved By:</td>
<td colspan="2" style="text-align:center;">Approved By:</td>
</tr>
<tr style="height:50px;">
    <td colspan="2" style="text-align:center;">
        <?= htmlspecialchars($transfers[0]['requested_by'] ?? '') ?><br>
        <span style="font-size:0.7em;"><?= htmlspecialchars($transfers[0]['position'] ?? '') ?></span>
    </td>
    <td colspan="2" style="text-align:center;">
        <?= htmlspecialchars($transfers[0]['noted_by'] ?? '') ?>
    </td>

<?php
$module_id = $transfers[0]['id'] ?? 0; // Current FAT ID
$module_type = 'FAT';

// Get all active approvers for FAT module
$approvers_list = getApproversByModule($pdoAsset, $module_type);

$approver_titles = [
    'grace' => 'Accounting Manager',
    'evangeline' => 'Vice-President',
    'seigo' => 'Sr. Executive Vice-President'
];

foreach ($approvers_list as $approver):
    $seq = $approver['sequence_order'];
    $display_name_default = $approver['full_name'];
    $approver_key = strtolower($approver['username'] ?? $approver['full_name']);
    $display_title = $approver_titles[$approver_key] ?? '';

    // Fetch approval info for this sequence
    $stmt = $pdoAsset->prepare("
        SELECT approver_name, action_date 
        FROM approvals 
        WHERE module_type = ? 
          AND module_id = ? 
          AND approver_sequence = ? 
        ORDER BY id DESC 
        LIMIT 1
    ");
    $stmt->execute([$module_type, $module_id, $seq]);
    $approval = $stmt->fetch(PDO::FETCH_ASSOC);

    $display_name = !empty($approval['approver_name']) ? htmlspecialchars($approval['approver_name']) : htmlspecialchars($display_name_default);
    $display_time = !empty($approval['action_date']) ? date("Y-m-d h:i A", strtotime($approval['action_date'])) : '';
?>
<td colspan="2" style="text-align:center;">
    <span style="font-size:0.8em; font-weight:bold;"><?= $display_name ?></span><br>
    <span style="font-size:0.7em; font-style:italic;"><?= $display_title ?></span><br>
    <span style="font-size:0.6em;"><?= $display_time ?></span>
</td>
<?php endforeach; ?>
</tr>
<tr style="height:5px;">
<td colspan="2" style="text-align:center;">Signature over Printed Name</td>
<td colspan="2" style="text-align:center;">Signature over Printed Name</td>
<td colspan="2" style="text-align:center;">Signature over Printed Name</td>
<td colspan="2" style="text-align:center;">Signature over Printed Name</td>
<td colspan="2" style="text-align:center;">Signature over Printed Name</td>
</tr>
</tfoot>
</table>
<a href="status.php" class="btn btn-secondary mt-3">Back</a>
</div>
</body>
</html>
