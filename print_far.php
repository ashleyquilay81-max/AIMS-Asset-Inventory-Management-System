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

$far_id = $_GET['id'] ?? '';
if (!$far_id) die("Invalid FAR ID.");

// --- DATABASE CONNECTION ---
include 'db_conn.php'; // provides $pdoAsset

// --- Fetch FAR request ---
$stmt = $pdoAsset->prepare("SELECT * FROM far_requests WHERE id = ?");
$stmt->execute([$far_id]);
$far = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$far) die("FAR not found.");

// --- Fetch FAR items ---
$stmt = $pdoAsset->prepare("SELECT * FROM far_items WHERE far_id = ? ORDER BY id ASC");
$stmt->execute([$far_id]);
$items_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ===== BUILD PARENT-CHILD RELATIONSHIP =====
$child_assets_map = [];
$parent_tags = [];
$accessory_only_items = [];

foreach ($items_data as $item) {
    $parent_tag = $item['parent_asset_tag'] ?? '';
    
    if (empty($parent_tag)) {
        // Parent asset
        $parent_tags[] = $item['asset_tag'];
    } else {
        // Check if parent exists in this FAR
        $parent_exists_in_far = false;
        foreach ($items_data as $check) {
            if ($check['asset_tag'] === $parent_tag && empty($check['parent_asset_tag'])) {
                $parent_exists_in_far = true;
                break;
            }
        }
        if ($parent_exists_in_far) {
            // Normal child
            $child_assets_map[$parent_tag][] = $item;
        } else {
            // Accessory only (external parent)
            $accessory_only_items[] = $item;
        }
    }
}

$parent_tags = array_unique($parent_tags);

// ===== GROUP ITEMS: PROCESS ONLY PARENTS =====
$grouped_items = [];
$order_keys = [];

foreach ($items_data as $row) {
    $asset_tag = $row['asset_tag'];
    $parent_tag = $row['parent_asset_tag'] ?? '';

    // Skip all children; they are nested
    if (!empty($parent_tag)) continue;

    $key = strtolower(trim($row['item_code'])) . '|' . strtolower(trim($row['description'])) . '|' . strtolower(trim($row['location'])) . '|' . strtolower(trim($row['unit_price'])) . '|' . strtolower(trim($row['currency'])) . '|' . $asset_tag;

    if (!isset($grouped_items[$key])) {
        $children = $child_assets_map[$asset_tag] ?? [];
        $total_unit_price = floatval($row['unit_price']);
        foreach ($children as $child) {
            $total_unit_price += floatval($child['unit_price']);
        }

        $grouped_items[$key] = [
            'item_code' => $row['item_code'],
            'description' => $row['description'],
            'location' => $row['location'],
            'unit_price' => floatval($row['unit_price']),
            'parent_unit_price' => floatval($row['unit_price']),
            'total_unit_price' => $total_unit_price,
            'currency' => $row['currency'],
            'quantity' => !empty($children) ? '1 Set' : '1 Unit',
            'amount' => $total_unit_price,
            'asset_tag' => $asset_tag,
            'category' => $row['asset_category'] ?? '',
            'has_children' => !empty($children),
            'children' => $children,
            'is_parent' => true
        ];
        $order_keys[] = $key;
    }
}

// ===== ADD ACCESSORY ONLY ITEMS =====
foreach ($accessory_only_items as $item) {
    $asset_tag = $item['asset_tag'];
    $parent_tag = $item['parent_asset_tag'] ?? '';

    $key = strtolower(trim($item['item_code'])) . '|' . strtolower(trim($item['description'])) . '|' . strtolower(trim($item['location'])) . '|' . strtolower(trim($item['unit_price'])) . '|' . strtolower(trim($item['currency'])) . '|' . $asset_tag;

    if (!isset($grouped_items[$key])) {
        $grouped_items[$key] = [
            'item_code' => $item['item_code'],
            'description' => $item['description'],
            'location' => $item['location'],
            'unit_price' => floatval($item['unit_price']),
            'parent_unit_price' => floatval($item['unit_price']),
            'total_unit_price' => floatval($item['unit_price']),
            'currency' => $item['currency'],
            'quantity' => '1 Unit',
            'amount' => floatval($item['unit_price']),
            'asset_tag' => $asset_tag,
            'category' => $item['asset_category'] ?? '',
            'has_children' => false,
            'children' => [],
            'is_parent' => false,
            'parent_asset_tag' => $parent_tag
        ];
        $order_keys[] = $key;
    }
}

// ===== CALCULATE TOTAL ROWSPAN AND ASSET TAG RANGES =====
$total_rowspan = 0;
$printRanges = [];
foreach ($order_keys as $k) {
    $row = $grouped_items[$k];
    $total_rowspan += 1 + ($row['has_children'] ? count($row['children']) : 0);
    $printRanges[] = $row['asset_tag'];
}

// Store ranges in session
$_SESSION['asset_tag_ranges_' . $far_id] = $printRanges;

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Print FAR</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <?php include 'print_farcss.php'; ?>
</head>
<body>
    <div class="print-container">
<!-- Top-right asset tags (only parent tags) -->
<?php if (!empty($printRanges)): ?>
    <div class="asset-tags-corner">
        <?php
        // Get the first and last tag numbers
        $firstTag = $printRanges[0];
        $lastTag = end($printRanges);

        // Extract the prefix (everything before the numeric part)
        preg_match('/^(.*?)(\d+)$/', $firstTag, $matches);
        $prefix = $matches[1];
        $firstNumber = intval($matches[2]);

        // Extract the last number
        preg_match('/(\d+)$/', $lastTag, $matchesLast);
        $lastNumber = intval($matchesLast[1]);

        // Print range or single tag
        if ($firstNumber === $lastNumber) {
            echo htmlspecialchars($prefix . $firstNumber);
        } else {
            echo htmlspecialchars($prefix . $firstNumber . ' to ' . $lastNumber);
        }
        ?>
    </div>
<?php endif; ?>
        <!-- Header -->
        <div class="header text-center" style="margin-top:40px;">
            <img src="img/header_logo_print.png" alt="Company Logo" style="width:500px; vertical-align:middle; margin-right:10px;">
        </div>

        <!-- FAR Details -->
        <table class="table table-bordered" style="width:100%; border-collapse: collapse; margin-bottom: 0;">
            <tr>
                <th class="highlight-cell"><b>Date:</b></th>
                <td class="user-data"><?= htmlspecialchars(date("m/d/Y", strtotime($far['date']))) ?></td>
                <th class="highlight-cell"><b>Courier:</b></th>
                <td class="user-data"><?= htmlspecialchars($far['courier']) ?></td>
                <th class="highlight-cell"><b>FAR No.:</b></th>
                <td class="user-data"><?= htmlspecialchars($far['far_no']) ?></td>
            </tr>
            <tr>
                <td colspan="6" class="text-center fw-bold" style="font-size: 35px;">FIXED ASSET REQUEST</td>
            </tr>
        </table>

        <!-- Supplier/Delivery -->
        <table class="table table-bordered supplier-table" style="width:100%; border-collapse: collapse; margin-top: 0; margin-bottom: 0;">
            <tr style="height: 60px;">
                <th class="highlight-cell" rowspan="2" style="width: 10%; vertical-align: middle; padding: 4px;">Supplier Name:</th>
                <td class="user-data" rowspan="2" style="width: 40%; vertical-align: middle; padding: 4px; text-transform: uppercase;"><?= htmlspecialchars($far['supplier_name']) ?></td>
                <th class="highlight-cell" style="width: 10%; vertical-align: middle; padding: 4px;">Place of Delivery:</th>
                <td class="user-data" style="width: 40%; vertical-align: middle; padding: 4px; height: 45px;"><?= htmlspecialchars($far['place_delivery']) ?></td>
            </tr>
            <tr style="height: 30px;">
                <th class="highlight-cell" style="width: 10%; vertical-align: middle; padding: 4px;">Terms:</th>
                <td class="user-data" style="width: 40%; vertical-align: middle; padding: 4px;"><?= htmlspecialchars($far['terms']) ?></td>
            </tr>
            <tr style="height: 20px;">
                <th class="highlight-cell" style="width: 10%; vertical-align: middle; padding: 4px;">To:</th>
                <td class="user-data" style="width: 40%; vertical-align: middle; padding: 4px;"><?= htmlspecialchars($far['transfer_to']) ?></td>
                <th class="highlight-cell" style="width: 10%; vertical-align: middle; padding: 4px;">Mode:</th>
                <td class="user-data" style="width: 40%; vertical-align: middle; padding: 4px;"><?= htmlspecialchars($far['mode']) ?></td>
            </tr>
            <tr style="height: 20px;">
                <th class="highlight-cell" style="width: 10%; vertical-align: middle; padding: 4px;">Attention:</th>
                <td class="user-data" style="width: 40%; vertical-align: middle; padding: 4px;"><?= htmlspecialchars($far['attention'] ?? '') ?></td>
                <th class="highlight-cell" style="width: 10%; vertical-align: middle; padding: 4px;">Others:</th>
                <td class="user-data" style="width: 40%; vertical-align: middle; padding: 4px;">
    <?= htmlspecialchars(strtoupper($far['others'])) ?>
</td>
            </tr>
        </table>

        <!-- Asset Items Table -->
        <table class="table table-bordered asset-table" style="margin-top: 10px;">
            <thead>
                <tr>
                    <th class="highlight-cell">Delivery Date</th>
                    <th class="highlight-cell">Item Code</th>
                    <th class="highlight-cell">Item Description</th>
                    <th class="highlight-cell">Location</th>
                    <th class="highlight-cell">Quantity</th>
                    <th class="highlight-cell">Unit Price</th>
                    <th class="highlight-cell">Amount</th>
                </tr>
            </thead>
<tbody>
    <?php
    $total_peso = 0;
    $total_usd = 0;
    $total_jpy = 0;

    foreach ($order_keys as $k):
        $row = $grouped_items[$k];

        // Currency symbol and totals
        switch(strtolower($row['currency'])) {
            case 'usd':
                $currencySymbol = '$';
                $total_usd += floatval($row['amount']);
                break;
            case 'jpy':
                $currencySymbol = '¥';
                $total_jpy += floatval($row['amount']);
                break;
            default:
                $currencySymbol = '₱';
                $total_peso += floatval($row['amount']);
                break;
        }
    ?>
        <tr>
            <td style="vertical-align: top;"><?= htmlspecialchars(date("m/d/Y", strtotime($far['delivery_date']))) ?></td>
            <td style="vertical-align: top;"><?= htmlspecialchars($row['item_code']) ?></td>
<td style="padding-left:10px; vertical-align: top; ">
    <!-- Parent Asset -->
    <table style="width:100%; border-collapse: collapse; margin-top:-5px;">
        <tr>
            <td style="text-align: left; font-weight: bold;">
                <?= strtoupper(htmlspecialchars($row['description'])) ?>
                <br>
                <span style="font-size:8px; font-weight: normal;">
                    <?= htmlspecialchars($row['asset_tag']) ?>
                </span>
            </td>
            <td style="text-align: right; font-size:8px; color: #000000;">
                <?php if (!empty($row['has_children'])): ?>
                <?= number_format($row['unit_price'], 2) ?>
                <?php endif; ?>
            </td>
        </tr>
    </table>

    <!-- Child Assets (if any) -->
    <?php if ($row['has_children']): ?>
        <?php foreach ($row['children'] as $child): ?>
            <table style="width:100%; border-collapse: collapse; margin-top:-5px; border-top:1px solid #000;">
                <tr>
                    <td style="text-align: left; padding-left: 25px; font-weight: normal; ">
                        <?= strtoupper(htmlspecialchars($child['description'])) ?>
                        <br>
                        <span style="font-size:8px;">
                            <?= htmlspecialchars($child['asset_tag']) ?>
                        </span>
                    </td>
                    <td style="text-align: right; font-size:8px; color: #000000;">
                        <?= number_format($child['unit_price'], 2) ?>
                    </td>
                </tr>
            </table>
        <?php endforeach; ?>
    <?php endif; ?>
</td>
<td style="
    border: 0.5px solid #000;
    padding: 8px;
    text-align: center;
    vertical-align: middle;
    word-break: break-word;
    white-space: normal;
">
    <?= strtoupper(htmlspecialchars($row['location'])) ?>
</td>
            <td><?= strtoupper(htmlspecialchars($row['quantity'])) ?></td>
            <td style="
    border: 0.5px solid #000;
    padding: 8px;
    text-align: center;
    vertical-align: middle;
    word-break: break-word;
    white-space: normal;
">
    <?= $currencySymbol ?><?= number_format($row['total_unit_price'], 2) ?>
</td>
            <td style="
    border: 0.5px solid #000;
    padding: 8px;
    text-align: center;
    vertical-align: middle;
    word-break: break-word;
    white-space: normal;
"><?= $currencySymbol ?><?= number_format($row['amount'], 2) ?></td>
        </tr>
    <?php endforeach; ?>

<!-- Totals row -->
<tr class="totals-row">
    <!-- "Total:" text centered -->
    <td colspan="5" style="
        border: 0.5px solid #000;
        text-align: center;
        font-weight: bold;
        padding: 12px;
        vertical-align: middle;
        height: 50px;
        width: 30%;             /* narrower width */
        box-sizing: border-box;
    ">
        Total:
    </td>
    <!-- Amount right-aligned -->
    <td colspan="2" style="
        border: 0.5px solid #000;
        padding: 12px 20px;      /* more horizontal padding for more space */
        text-align: right;
        vertical-align: middle;
        white-space: nowrap;
        line-height: 1.2;
        width: 20%;              /* wider cell */
        box-sizing: border-box;
    ">
        <?php if ($total_usd > 0 && $total_peso == 0 && $total_jpy == 0): ?>
            $<?= number_format($total_usd, 2) ?>
        <?php elseif ($total_peso > 0 && $total_usd == 0 && $total_jpy == 0): ?>
            ₱<?= number_format($total_peso, 2) ?>
        <?php elseif ($total_jpy > 0 && $total_usd == 0 && $total_peso == 0): ?>
            ¥<?= number_format($total_jpy, 2) ?>
        <?php else: ?>
            <span style="color:red;">Mixed currencies</span>
        <?php endif; ?>
    </td>
</tr>
</tbody>
        </table>

<!-- Prepared, Approved, Remarks, Received -->
<table class="table table-bordered" style="margin-top: 20px; width: 100%; border-collapse: collapse;">
    <tr>
<!-- Prepared By -->
<td style="width:50%; vertical-align:top; font-size:10px; height:10px;">
    Prepared By<br><br>
    <span class="user-dataa"><?= htmlspecialchars($far['prepared_by']) ?></span>
    <br>
    <small>
    <?= !empty($far['prepared_time']) ? date("Y-m-d h:i A", strtotime($far['prepared_time'])) : '' ?>
</small>
</td>
<!-- Approved By -->
<td style="width:50%; vertical-align:top; font-size:10px;">
    Approved By:<br>
    <div style="display:flex; justify-content:center; align-items:flex-start; gap:5px; margin-top:5px;">
<?php
// Include approvers helper
require_once 'approvers_helper.php';
include 'db_conn.php'; // makes $pdoAsset available

$module_id = $far['id']; // current FAR/FAT/FAD ID
$module_type = 'FAR'; // Change to 'FAT' or 'FAD' as needed

// Get all active approvers from database for this module
$approvers_list = getApproversByModule($pdoAsset, $module_type);

foreach ($approvers_list as $approver):
    $seq = $approver['sequence_order'];
    $default_name = $approver['full_name'];

    // --- Fetch approval info for this sequence using PDO ---
    $stmt = $pdoAsset->prepare("
        SELECT approver_name, action_date 
        FROM approvals 
        WHERE module_type = :module_type
          AND module_id = :module_id
          AND approver_sequence = :seq
        ORDER BY id DESC
        LIMIT 1
    ");
    $stmt->execute([
        ':module_type' => $module_type,
        ':module_id' => $module_id,
        ':seq' => $seq
    ]);
    $approval = $stmt->fetch(PDO::FETCH_ASSOC);
?>
<div style="text-align:center; min-width:80px; margin-bottom:5px; text-transform:uppercase;">
    <div style="font-size:12px;">
        <?= !empty($approval['approver_name']) ? htmlspecialchars($approval['approver_name']) : htmlspecialchars($default_name) ?>
    </div>
    <?php if (!empty($approval['action_date'])): ?>
        <div style="font-size:8px; color:black;">
            <?= date("Y-m-d h:i A", strtotime($approval['action_date'])) ?>
        </div>
    <?php else: ?>
        <div style="height:10px;"></div>
    <?php endif; ?>
</div>
<?php endforeach; ?>
    </div>
</td>
    </tr>
    <tr>
        <!-- Remarks -->
        <td style="vertical-align:top; font-size:10px; text-transform:uppercase;">
            Remarks<br>
            <span class="user-data"style="font-size:12px;"><?= nl2br(htmlspecialchars($far['remarks'])) ?></span>
        </td>

        <!-- Received By -->
        <td style="vertical-align:top; font-size:10px;">
            Received By<br>
            <span class="user-data"style="font-size:12px;"><?= htmlspecialchars($far['received_by']) ?></span>
        </td>
    </tr>
</table>

<!-- Asset Tag Listing (include parent and child tags, no bold text) -->
<div class="fixed-asset-tag">
    <table class="table table-bordered asset-tag-table">
        <thead>
            <tr>
                <th class="highlight-cell text-center" colspan="3">FIXED ASSET TAG</th>
            </tr>
            <tr>
                <th class="highlight-cell">#</th>
                <th class="highlight-cell">Asset Category<br>(Machineries, FFE, Tools, Building and Improvement, Vehicles)</th>
                <th class="highlight-cell">Asset Control Number</th>
            </tr>
        </thead>
        <tbody>
            <?php
            $i = 1;
            foreach ($order_keys as $k):
                $row = $grouped_items[$k];
                $itemCode = $row['item_code'] ?? '';
                $category = $row['category'] ?? '';
                $assetTag = $row['asset_tag'] ?? '';
            ?>
                <!-- Parent Asset -->
                <tr>
                    <td><?= $i ?></td>
                    <td class="user-data">
                        <?= htmlspecialchars($itemCode . ' Fixed Assets: ' . $category) ?>
                    </td>
                    <td class="user-data">
                        <?= htmlspecialchars($assetTag) ?>
                    </td>
                </tr>

<?php if (!empty($row['children'])): ?>
    <?php foreach ($row['children'] as $child): ?>
        <tr>
            <td></td>
            <td class="user-data" style="padding-left: 25px;">
                 <?= htmlspecialchars($itemCode . ' Fixed Assets: ' . $category) ?>
            </td>
            <td class="user-data">
                <?= htmlspecialchars($child['asset_tag']) ?>
            </td>
        </tr>
    <?php endforeach; ?>
<?php endif; ?>
            <?php
                $i++;
            endforeach;
            ?>
        </tbody>
    </table>
</div>

        <div class="bottom-note">
            Note: This form is confidential. Do not use as scratch paper
        </div>
         <div class="bottom-note-right">
            AC-001-F01 REV.01
        </div>


        <?php unset($_SESSION['asset_tag_inputs_' . $far_id]); ?>

        <div class="text-center no-print">
            
        </div>
    </div>
</body>
</html>