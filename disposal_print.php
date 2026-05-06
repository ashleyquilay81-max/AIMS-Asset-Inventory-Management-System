<?php
include 'db_conn.php';

$db = $pdoAsset ?? $pdo ?? null;
if (!$db) die("Database connection not found.");

$batch_id = $_GET['batch_id'] ?? null;
if (!$batch_id) die("Missing batch ID.");

$stmt = $db->prepare("SELECT * FROM disposal WHERE disposal_batch_id = ? ORDER BY id ASC");
$stmt->execute([$batch_id]);
$disposals = $stmt->fetchAll(PDO::FETCH_ASSOC);
if (!$disposals) die("No disposal records found for this batch.");

// Get the numeric disposal ID from the first record
$disposal_id = intval($disposals[0]['id']);

// Get batch-level info from first record
$control_number = $disposals[0]['fad_no'] ?? $batch_id;
$preparedBy = htmlspecialchars($disposals[0]['prepared_by'] ?? '');
$requestedBy = htmlspecialchars($disposals[0]['requested_by'] ?? '');
$verifiedBy = htmlspecialchars($disposals[0]['verified_by'] ?? '');

date_default_timezone_set('Asia/Manila');
$time_now = date('Y-m-d h:i A');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8" />
<title>Fixed Asset Disposal Form</title>
<meta name="viewport" content="width=device-width,initial-scale=1">

<style>
@page { size: A4 landscape; margin: 10mm; }
body { font-family: Arial, sans-serif; margin: 0; padding: 12px; font-size: 11px; color: #000; }
.print-btn { padding: 8px 14px; background: #007bff; color: #fff; border: none; border-radius: 4px; cursor: pointer; margin-bottom: 10px; margin-right: 10px; }
.print-btn:hover { background: #0056b3; }

.page-break { page-break-after: always; }

.header-section { display: flex; align-items: center; margin-bottom: 10px; }
.header-section img { height: 17px; width: auto; margin-right: 15px; }
.header-text { flex:1; text-align:left; padding-left:20px; }
.header-text h2 { margin:0; font-size:18px; font-weight:700; letter-spacing:0.5px; }
.control-number { text-align:right; font-size:11px; margin-top:-30px; margin-bottom:10px; }
.control-number strong { color:#000; }

table.main { width:100%; border-collapse:collapse; margin-bottom:8px; font-size:10px; }
table.main th, table.main td { border:1px solid #000; padding:4px 6px; text-align:center; vertical-align:top; word-wrap:break-word; white-space:normal; max-width:120px; }
table.main th { font-weight:700; font-size:9px; line-height:1.2; }

tr.totals td { font-weight:700; text-align:center; vertical-align:middle; }

.if-sold-box { border:1px solid #000; padding:6px; font-size:10px; background:#fff; margin-bottom:12px; }

.images-container {display: grid; grid-template-columns: repeat(2, 1fr); grid-gap:6px;min-height:120px; /* ensures space even if no images */}
.images-container img { width:100%; height:110px; padding:2px; background:#fafafa; }

.sign-wrapper { display:grid; grid-template-columns: 1fr 1fr 1fr; grid-template-rows:auto auto; gap:10px 20px; font-size:10px; width:100%; margin-top:20px; }
.sign-column { display:flex; flex-direction:column; gap:4px; }
.sign-item { margin-bottom:60px; }
.sign-item .label { font-weight:700; margin-bottom:60px; display:block; }
.sign-item .line { width:200px; border-bottom:1px solid #000; min-height:14px; margin:0; display:block; }
.sign-item .sublabel { font-size:10px; line-height:1; margin:1px 0; }
.sign-item .sublabel strong { display:block; margin-bottom:-15px; }

@media print {
    .print-btn { display: none !important; }
    body { margin: 0; padding: 8mm; }
}
</style>
</head>
<?php $preview = isset($_GET['preview']) && $_GET['preview'] == 1; ?>
<body>
<?php if (!$preview): ?>
    <button class="print-btn" onclick="window.print()">Print</button>
<?php endif; ?>

<!-- LOOP: ONE PAGE PER ASSET -->
<?php foreach($disposals as $index => $d): 

    // Get image for this specific asset
    $allImages = [];
    $fa_tag = $d['asset_tag'] ?? '';
    
    if ($fa_tag) {
        $stmtPic = $db->prepare("
            SELECT fr.image
            FROM far_items fi
            INNER JOIN far_requests fr ON fi.far_id = fr.id
            WHERE fi.asset_tag = ? OR fi.asset_tag_transfer = ?
            LIMIT 1
        ");
        $stmtPic->execute([$fa_tag, $fa_tag]);
        $rowPic = $stmtPic->fetch(PDO::FETCH_ASSOC);

        if (!empty($rowPic['image'])) {
            $imagesArray = explode(',', $rowPic['image']);
            foreach ($imagesArray as $imgFile) {
                $imgFile = trim($imgFile);
                if ($imgFile !== '') {
                    $imgPath = 'attached_pictures_far/' . $imgFile;
                    if (file_exists($imgPath)) $allImages[] = $imgPath;
                }
            }
        }
    }

    // Disposal image
    if (!empty($d['pictures'])) {
        $disposalPicPath = 'attached_pictures_fad/' . basename($d['pictures']);
        if (file_exists($disposalPicPath)) $allImages[] = $disposalPicPath;
    }

    $allImages = array_slice($allImages, 0, 4);

    $currency = htmlspecialchars($d['currency'] ?? 'PHP');
    $original_value = (float)($d['original_value'] ?? 0);
    $net_book_value = (float)($d['net_book_value'] ?? 0);
    $displayMethod = htmlspecialchars($d['method'] ?? '');
    if(!empty($d['other_method'])) $displayMethod .= ' ('.htmlspecialchars($d['other_method']).')';
?>

<div class="header-section">
  <img src="img/KP_LOGO.png" alt="Company Logo">
  <div class="header-text"><h2>FIXED ASSET DISPOSAL FORM</h2></div>
</div>

<div class="control-number">
  <strong>Control No#:</strong> 
  <span style="text-decoration: underline; font-weight: bold;">
    <?= htmlspecialchars($control_number) ?>
  </span>
</div>

<!-- TABLE: SINGLE ASSET -->
<table class="main">
<thead>
<tr>
<th>#</th>
<th>DATE</th>
<th>FA TAG NUMBER</th>
<th>QUANTITY</th>
<th>DESCRIPTION</th>
<th>LOCATION</th>
<th>ACQUISITION DATE</th>
<th>REASON FOR DISPOSAL</th>
<th>METHOD</th>
<th>ORIGINAL VALUE</th>
<th>NET BOOK VALUE</th>
</tr>
</thead>
<tbody>
<tr>
<td>1</td>
<td><?= htmlspecialchars($d['disposal_date']) ?></td>
<td><?= htmlspecialchars($d['asset_tag']) ?></td>
<td><?= htmlspecialchars($d['quantity']) ?></td>
<td><?= htmlspecialchars($d['description']) ?></td>
<td><?= htmlspecialchars($d['location']) ?></td>
<td><?= htmlspecialchars($d['acquisition_date']) ?></td>
<td style="text-transform: uppercase;"><?= htmlspecialchars($d['reason']) ?></td>
<td><?= $displayMethod ?></td>
<td><?= number_format($original_value,2) ?></td>
<td><?= number_format($net_book_value,2) ?></td>
</tr>
<tr class="totals">
<td colspan="9" style="text-align:right;">TOTAL</td>
<td><?= $currency ?><br><?= number_format($original_value,2) ?></td>
<td><?= number_format($net_book_value,2) ?></td>
</tr>
</tbody>
</table>

<!-- SOLD SECTION & IMAGES -->
<div style="display:flex; justify-content:space-between; align-items:flex-start; gap:12px;">

<!-- LEFT: IF SOLD SECTION -->
<div class="if-sold-box" style="flex:0 0 55%;">
  <strong>If SOLD, please provide further details:</strong>
  <div style="margin-top:6px;">
    <label style="font-weight:700; display:inline-block; width:150px; margin-left:45px">BUYER:</label>
    <span contenteditable="false" style="display:inline-block; width:200px; margin-left:-20px; border-bottom:1px solid #000;">
        <?= stripos($d['method'] ?? '', 'SOLD') !== false ? htmlspecialchars($d['buyer'] ?? '') : '' ?>
    </span>
  </div>
  <div style="margin-bottom:-1px;">
    <label style="font-weight:700; display:inline-block; width:150px; margin-left:45px">ADDRESS:</label>
    <span contenteditable="false" style="display:inline-block; width:200px; margin-left:-20px; border-bottom:1px solid #000;">
        <?= stripos($d['method'] ?? '', 'SOLD') !== false ? htmlspecialchars($d['address'] ?? '') : '' ?>
    </span>
  </div>
  <div style="margin-bottom:-1px;">
    <label style="font-weight:700; display:inline-block; width:150px; margin-left:45px">SELLING PRICE:</label>
    <span contenteditable="false" style="display:inline-block; width:200px; margin-left:-20px; border-bottom:1px solid #000;">
        <?= stripos($d['method'],'SOLD') !== false && isset($d['selling_price']) ? number_format($d['selling_price'],2) : '' ?>
    </span>
  </div>
</div>

<!-- RIGHT: IMAGES (2x2 grid) -->
<div class="images-container" style="flex:0 0 40%; min-height:120px;">
  <?php
  $shown = 0;
  foreach($allImages as $pic){
    if($shown>=4) break;
    if($pic && file_exists($pic)){
      echo '<img src="'.htmlspecialchars($pic).'" alt="Asset Image">';
      $shown++;
    }
  }
  ?>
</div>

</div>

<!-- SIGNATURES -->
<div class="sign-wrapper">
  <!-- Requested by -->
  <div class="sign-column" style="grid-column:1;grid-row:1;margin-right:100px;">
    <div class="sign-item">
      <div class="label" style="margin-top:-50px; ">Requested by:</div>
      <div class="line"><?= $requestedBy ?></div>
      <div class="sublabel">Signature Over Printed Name</div>
    </div>
  </div>

  <!-- Verified by -->
  <div class="sign-column" style="grid-column:2 / 4;grid-row:1;">
    <div class="sign-item">
      <div class="label" style="margin-top:-50px;">Verified by:</div>
      <div class="line"><?= $verifiedBy ?></div>
      <div class="sublabel">Signature Over Printed Name</div>
    </div>
  </div>

<!-- Prepared by -->
<div class="sign-column" style="grid-column:1;grid-row:2;">
    <div class="sign-item">
        <div class="label" style="margin-top:57px;">Prepared by:</div>
<?php 
// Convert DB timestamp to Manila time
$preparedTime = '';
if (!empty($disposals[0]['submission_timestamp'])) {
    date_default_timezone_set('Asia/Manila');
    $preparedTime = date("Y-m-d h:i A", strtotime($disposals[0]['submission_timestamp']));
}
?>
<div class="line">
    <?= strtoupper(htmlspecialchars($preparedBy)) ?><br>
    <span style="font-size:8px; font-weight:bold;">
        <?= $preparedTime ?>
    </span>            
</div>
        <div class="sublabel">Accounting Department</div>
    </div>
</div>
<!-- Approval Signatures Grid -->
<?php
// Include approvers helper
require_once 'approvers_helper.php';
// $db should be your PDO connection

$module_type = 'FAD';

// Get all active approvers from database for FAD module
$approvers_list = getApproversByModule($db, $module_type);

// Group approvers by column (2 per column)
$left_column = [];
$right_column = [];

foreach ($approvers_list as $approver) {
    $seq = $approver['sequence_order'];
    if ($seq <= 2) {
        $left_column[] = $approver;
    } else {
        $right_column[] = $approver;
    }
}
?>

<div class="sign-wrapper">
  <!-- Noted by / Checked by (Column 2) -->
  <div class="sign-column" style="grid-column:2;grid-row:2; margin-left: -15px;">
    <div class="sign-item">
      <div class="label" style="margin-top:25px;">Noted by:</div>
      
      <?php 
      // Map approver roles to their titles
      $approver_titles = [
          'grace' => 'Accounting Manager',
          'jeniffer' => 'Asst. Vice-President',
          'evangeline' => 'Vice-President',
          'seigo' => 'Sr. Executive Vice-President'
      ];
      
      foreach ($left_column as $index => $approver): 
          $seq = $approver['sequence_order'];
          $display_name_default = $approver['full_name'];
          
          // Fetch approval info for this sequence
          $stmtApproval = $db->prepare("
              SELECT approver_name, action_date 
              FROM approvals 
              WHERE module_type = ? 
                AND module_id = ? 
                AND approver_sequence = ?
              ORDER BY id DESC
              LIMIT 1
          ");
          $stmtApproval->execute([$module_type, $disposal_id, $seq]);
          $approval = $stmtApproval->fetch(PDO::FETCH_ASSOC);

          $display_name = !empty($approval['approver_name']) ? htmlspecialchars($approval['approver_name']) : htmlspecialchars($display_name_default);
          $display_time = !empty($approval['action_date']) 
              ? date("Y-m-d h:i A", strtotime($approval['action_date'])) 
              : '';
      ?>
      
      <div class="sublabel" style="margin-top:<?= $index === 0 ? '0px' : '25px' ?>;"><strong><?= $display_name ?></strong></div>
      <div style="font-size:7px; color:black; margin-top: 15px;">
          <?= $display_time ?>
      </div>
      <div class="line" style="margin-top: -12px;"></div>
      <div class="sublabel"><?= htmlspecialchars($approver_titles[$approver['approver_code']] ?? '') ?></div>
      
      <?php endforeach; ?>
    </div>
  </div>

  <!-- Approved by (Column 3) -->
  <div class="sign-column" style="grid-column:3;grid-row:2; margin-left: 200px;">
    <div class="sign-item">
      <div class="label" style="margin-top:25px;">Approved by:</div>
      
      <?php foreach ($right_column as $index => $approver): 
          $seq = $approver['sequence_order'];
          $display_name_default = $approver['full_name'];
          
          // Fetch approval info for this sequence
          $stmtApproval = $db->prepare("
              SELECT approver_name, action_date 
              FROM approvals 
              WHERE module_type = ? 
                AND module_id = ? 
                AND approver_sequence = ?
              ORDER BY id DESC
              LIMIT 1
          ");
          $stmtApproval->execute([$module_type, $disposal_id, $seq]);
          $approval = $stmtApproval->fetch(PDO::FETCH_ASSOC);

          $display_name = !empty($approval['approver_name']) ? htmlspecialchars($approval['approver_name']) : htmlspecialchars($display_name_default);
          $display_time = !empty($approval['action_date']) 
              ? date("Y-m-d h:i A", strtotime($approval['action_date'])) 
              : '';
      ?>
      
      <div class="sublabel" style="margin-top:<?= $index === 0 ? '0px' : '25px' ?>;"><strong><?= $display_name ?></strong></div>
      <div style="font-size:7px; color:black; margin-top: 15px;">
          <?= $display_time ?>
      </div>
      <div class="line" style="margin-top: -12px;"></div>
      <div class="sublabel"><?= htmlspecialchars($approver_titles[$approver['approver_code']] ?? '') ?></div>
      
      <?php endforeach; ?>
    </div>
  </div>
</div>
</div>

<!-- PAGE BREAK between assets (except last) -->
<?php if($index < count($disposals) - 1): ?>
    <div class="page-break"></div>
<?php endif; ?>

<?php endforeach; ?>

</body>
</html>