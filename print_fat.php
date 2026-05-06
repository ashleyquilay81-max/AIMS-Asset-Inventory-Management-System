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

include 'db_conn.php'; // $pdoAsset and $pdoUser

// Fetch employee names for dropdown (if needed)
$stmt = $pdoUser->query("SELECT Select_Option FROM kane_select_option ORDER BY Select_Option ASC");
$employeeNames = $stmt->fetchAll(PDO::FETCH_COLUMN);

// Fetch all transfers that haven't been printed
$stmt = $pdoAsset->query("
    SELECT at.*, m.area AS parent_area
    FROM asset_transfers at
    LEFT JOIN monitoring m ON m.asset_tag_number = at.asset_tag_transfer
    WHERE at.printed = 0 AND at.status = 'Approved'
    ORDER BY at.id DESC
");
$allTransfers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle printing submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $selected_ids = $_POST['transfer_ids'] ?? [];
    if (empty($selected_ids)) {
        die('No transfers selected.');
    }

    $placeholders = implode(',', array_fill(0, count($selected_ids), '?'));

    // Fetch selected transfers
    $stmt = $pdoAsset->prepare("SELECT * FROM asset_transfers WHERE id IN ($placeholders) ORDER BY id DESC");
    $stmt->execute($selected_ids);
    $transfers = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $transferWithChildren = [];
    foreach ($transfers as &$transfer) {
        // --- Ensure parent area is set ---
        if (empty($transfer['parent_area'])) {
            $stmtArea = $pdoAsset->prepare("SELECT area FROM monitoring WHERE asset_tag_number=? LIMIT 1");
            $stmtArea->execute([$transfer['asset_tag_transfer']]);
            $areaRow = $stmtArea->fetch(PDO::FETCH_ASSOC);
            $transfer['parent_area'] = $areaRow['area'] ?? '';
        }

        $parentOriginalTag = $transfer['asset_tag_transfer'];

        // --- Fetch children ---
        $childStmt = $pdoAsset->prepare("
            SELECT 
                fi.id AS fi_id,
                fi.asset_tag AS child_asset_tag,
                fi.description AS child_description,
                fi.quantity AS child_quantity,
                COALESCE(fr.delivery_date, '') AS child_delivery_date,
                m.area AS child_area
            FROM far_items fi
            LEFT JOIN far_requests fr ON fr.id = fi.far_id
            LEFT JOIN monitoring m ON m.asset_tag_number = fi.asset_tag
            WHERE fi.parent_asset_tag = ?
            ORDER BY fi.asset_tag ASC
        ");
        $childStmt->execute([$parentOriginalTag]);
        $children = $childStmt->fetchAll(PDO::FETCH_ASSOC);

        // Attach transfer info to children
        foreach ($children as &$c) {
            $c['transfer_from'] = $transfer['transfer_from'] ?? '';
            $c['transfer_to']   = $transfer['transfer_to'] ?? '';
            $c['transfer_date'] = $transfer['transfer_date'] ?? '';
            $c['request_date']  = $transfer['request_date'] ?? '';
            $c['parent_transfer_id'] = $transfer['id'];
        }
        unset($c);

        $transfer['children'] = $children;
        $transferWithChildren[] = $transfer;
    }
    unset($transfer);

    // Mark selected transfers as printed
    $updateStmt = $pdoAsset->prepare("UPDATE asset_transfers SET printed = 1 WHERE id IN ($placeholders)");
    $updateStmt->execute($selected_ids);
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>Print Asset Transfer</title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
        <style>
        body { font-family: Arial, sans-serif; padding:20px; }
        .transfer-form { border:none; padding:10px; margin:20px auto; max-width:100%; width:100%; }
        .transfer-title { text-align:center; font-size:22px; font-weight:bold; margin:0; text-transform:uppercase; }
        table { width:100%; border-collapse:collapse; table-layout:fixed; }
        th, td { border:1px solid #000; padding:4px; font-size:10px; text-align:center; vertical-align:middle; word-wrap:break-word; overflow:hidden; }
        .request-date { width:50px; font-size:9px; }
        .asset-tag { width:120px; }
        .acquisition-date { width:80px; }
        .description { width:150px; }
        .quantity { width:40px; }
        .transfer-from, .transfer-to { width:100px; }
        .transfer-date { width:90px; }
        .reason { width:180px; }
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
    <?php foreach ($transferWithChildren as $transfer): ?>
    <div class="transfer-form">
        <table>
            <thead>
            <tr>
                <!-- LEFT: LOGO -->
                <th colspan="3" style="border:none; padding:10px; text-align:left;">
                    <img src="img/KP_LOGO.png" alt="KP Logo" style="width:200px;">
                </th>

                <!-- CENTER: TITLE -->
                <th colspan="3" style="border:none; padding:10px; text-align:center; font-size:16px; font-weight:bold;">
                    FIXED ASSET TRANSFER FORM
                </th>

                <!-- RIGHT: FAT NO -->
                <th colspan="3" style="border:none; padding:10px; text-align:right; font-size:12px; font-weight:bold;">
                    FAT No: <?= htmlspecialchars($transfer['fat_no'] ?? '') ?>
                </th>
            </tr>
                <tr>
                <tr>
                    <th>Request Date</th>
                    <th style="background-color:#0f76bb;">Asset Tag Number</th>
                    <th style="background-color:#0f76bb;">Acquisition Date</th>
                    <th style="background-color:#0f76bb;">Description</th>
                    <th style="background-color:#0f76bb;">Quantity</th>
                    <th style="background-color:#0f76bb;">Transfer From</th>
                    <th>Transfer To</th>
                    <th>Transfer Date</th>
                    <th colspan="2">Reason for Transfer</th>
                </tr>
            </thead>
            <tbody>
                    <tr>
                        <td><?= htmlspecialchars($transfer['request_date']) ?></td>
                        <td><?= htmlspecialchars(strtoupper($transfer['asset_tag'])) ?></td>
                        <td><?= htmlspecialchars($transfer['acquisition_date']) ?></td>
                        <td><?= htmlspecialchars(strtoupper($transfer['description'])) ?></td>
                        <td><?= htmlspecialchars($transfer['quantity']) ?></td>
                        <td><?= 'KP ' . htmlspecialchars(strtoupper($transfer['transfer_from'])) ?></td>
                        <td><?= 'KP ' . htmlspecialchars(strtoupper(
                            $transfer['transfer_to'] . (!empty($transfer['parent_area']) ? '/' . $transfer['parent_area'] : '')
                        )) ?></td>
                        <td><?= htmlspecialchars($transfer['transfer_date']) ?></td>
                        <td colspan="2"><?= nl2br(htmlspecialchars(strtoupper($transfer['reason']))) ?></td>
                    </tr>

                    <?php if (!empty($transfer['children'])): ?>
                        <?php foreach ($transfer['children'] as $child): ?>
                            <tr>
                                <td><?= htmlspecialchars($child['request_date']) ?></td>
                                <td><?= htmlspecialchars(strtoupper($child['child_asset_tag'])) ?></td>
                                <td><?= htmlspecialchars($child['child_delivery_date']) ?></td>
                                <td><?= htmlspecialchars(strtoupper($child['child_description'])) ?></td>
                                <td><?= htmlspecialchars($child['child_quantity']) ?></td>
                                <td><?= htmlspecialchars(strtoupper($child['transfer_from'])) ?></td>
                                <td><?= htmlspecialchars(strtoupper(
                                    $child['transfer_to'] . (!empty($child['child_area']) ? '/' . $child['child_area'] : '')
                                )) ?></td>
                                <td><?= htmlspecialchars($child['transfer_date']) ?></td>
                                <td colspan="2"><?= nl2br(htmlspecialchars(strtoupper($transfer['reason']))) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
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
                    <td colspan="2" style="text-align:center;"><?= htmlspecialchars($transfer['requested_by'] ?? '') ?><br>
                        <span style="font-size:0.7em;"><?= htmlspecialchars($transfer['position'] ?? '') ?></span>
                    </td>
                    <td colspan="2" style="text-align:center;"><?= htmlspecialchars($transfer['noted_by'] ?? '') ?></td>

                    <?php
                    require_once 'approvers_helper.php';
                    $module_id = $transfer['id'] ?? 0;
                    $module_type = 'FAT';
                    $approvers_list = getApproversByModule($pdoAsset, $module_type);

                    foreach ($approvers_list as $approver):
                        $seq = $approver['sequence_order'];
                        $display_name_default = $approver['full_name'];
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
    </div>
    <?php endforeach; ?>

    <script>
    window.onafterprint = function() { window.location.reload(); };
    window.print();
    </script>
    </body>
    </html>
    <?php exit; ?>
<?php
}
?>
