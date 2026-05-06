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

$loginID = $_SESSION['LoginID'];

// Include database connection
include 'db_conn.php'; // This should provide $pdoUser and $pdoAsset

// Fetch fullname from users DB
$stmt = $pdoUser->prepare("SELECT EmployeeName FROM kane_users_login WHERE LoginID = ?");
$stmt->execute([$loginID]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);
$loggedInName = $user['EmployeeName'] ?? 'Unknown User';

// Fetch pending asset transfers (for viewing FAR modal)
$stmt = $pdoAsset->query("SELECT * FROM far_requests ORDER BY id DESC");
$requests = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch asset tags (excluding disposed assets) if requested via AJAX
if (isset($_GET['fetch_asset_tags']) && $_GET['fetch_asset_tags'] == 'true') {

    $stmt = $pdoAsset->query("
        SELECT asset_tag_number 
        FROM monitoring 
        WHERE asset_tag_number NOT LIKE '%.%' 
          AND asset_status != 'Disposed'
    ");

    $tags = $stmt->fetchAll(PDO::FETCH_COLUMN);
    echo json_encode($tags); // Return the tags as a JSON array
    exit;
}

// Fetch all users for dropdown list
$stmt = $pdoAsset->query("SELECT DISTINCT formal_name FROM employee_details");
$employeeNames = $stmt->fetchAll(PDO::FETCH_COLUMN);

// Fetch dropdowns for transfer_to and place_of_delivery
$transferTo = $pdoAsset->query("SELECT DISTINCT transfer_to FROM dropdowns WHERE transfer_to IS NOT NULL ORDER BY transfer_to")->fetchAll(PDO::FETCH_COLUMN);
$placeOfDelivery = $pdoAsset->query("SELECT DISTINCT place_of_delivery FROM dropdowns WHERE place_of_delivery IS NOT NULL ORDER BY place_of_delivery")->fetchAll(PDO::FETCH_COLUMN);
// Fetch asset lifespan list
$assetLifespan = $pdoAsset->query("SELECT lifespan_description FROM asset_lifespan ORDER BY id ASC")->fetchAll(PDO::FETCH_COLUMN);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
    <title>AIMS - Request</title>

    <!-- Fonts & Icons -->
    <link href="vendor/fontawesome-free/css/all.min.css" rel="stylesheet" type="text/css">
    <link href="https://fonts.googleapis.com/css?family=Nunito:200,300,400,600,700,800,900" rel="stylesheet">
    <link href="css/sb-admin-2.min.css" rel="stylesheet">
    <link href="vendor/datatables/dataTables.bootstrap4.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css" rel="stylesheet">
    <?php include 'requestcss.php'; ?>
</head>

<body id="page-top">
    <div id="wrapper">
        <?php include 'sidebar.php'; ?>
        <div id="content-wrapper" class="d-flex flex-column">
            <div id="content">
                <nav class="navbar navbar-expand navbar-light bg-white topbar mb-4 static-top shadow">
                    <button id="sidebarToggleTop" class="btn btn-link d-md-none rounded-circle mr-3">
                        <i class="fa fa-bars"></i>
                    </button>
                    <h5 class="mb-0 text-gray-800">Create Fixed Asset Request</h5>
                    <ul class="navbar-nav ml-auto"></ul>
                </nav>

                <!-- =========================
                     CREATE FAR FORM4
                     ========================= -->
                <div class="container-fluid">
                    <div class="card shadow mb-4">
                        <div class="card-header py-3 bg-primary text-white">
                            <h5 class="m-0"><i class="fas fa-file-invoice"></i> Fixed Asset Request Form</h5>
                        </div>
                        <div class="card-body p-3">
                            <form id="farForm" action="submit_far.php" method="POST" enctype="multipart/form-data">

<div class="form-section p-2 mb-2">
    <h5 class="mb-1"><i class="fas fa-info-circle"></i> General Info</h5>

<!-- Row 1: Branch Selection -->
<div class="row mb-1">
    <div class="col-md-12">
<div class="form-section p-2 mb-2">
    <h5><i class="fas fa-map-marker-alt"></i> Select Branch</h5>
    
    <div class="form-check form-check-inline">
        <input class="form-check-input branch-radio" type="radio" name="branch" id="branchLaguna" value="LAGUNA">
        <label class="form-check-label" for="branchLaguna" style="color: #0072BC; font-weight: bold; margin-left: 5px;">LAGUNA</label>
    </div>

    <div class="form-check form-check-inline">
        <input class="form-check-input branch-radio" type="radio" name="branch" id="branchCebu" value="CEBU">
        <label class="form-check-label" for="branchCebu" style="color: #51a949; font-weight: bold; margin-left: 5px;">CEBU</label>
    </div>

    <div class="form-check form-check-inline">
        <input class="form-check-input branch-radio" type="radio" name="branch" id="branchLima" value="LIMA">
        <label class="form-check-label" for="branchLima" style="color: #ea7c32; font-weight: bold; margin-left: 5px;">LIMA</label>
    </div>

    <div class="form-check form-check-inline">
        <input class="form-check-input branch-radio" type="radio" name="branch" id="branchFpip" value="FPIP">
        <label class="form-check-label" for="branchFpip" style="color: #A020F0; font-weight: bold; margin-left: 5px;">FPIP</label>
    </div>

</div>
    </div>
</div>

<!-- Row 2: General Info -->
<div class="row mb-1">
    <div class="col-md-3">
        <label for="date" class="form-label" style="font-weight: 600;">Date Today <span class="text-danger">*</span></label>
        <input type="date" name="date" id="date" class="form-control form-control-sm">
    </div>
    <div class="col-md-3">
        <label for="courier" class="form-label" style="font-weight: 600;">Courier</label>
        <input type="text" name="courier" id="courier" style="text-transform: uppercase;" class="form-control form-control-sm" placeholder="Courier">
    </div>
    <div class="col-md-3">
        <label for="supplier_name" class="form-label" style="font-weight: 600;">Supplier Name</label>
        <input type="text" name="supplier_name" id="supplier_name" style="text-transform: uppercase;" class="form-control form-control-sm" placeholder="Enter Supplier Name">
    </div>
    <div class="col-md-3">
        <label for="delivery_date" class="form-label" style="font-weight: 600;">Delivery Date <span class="text-danger">*</span></label>
        <input type="date" name="delivery_date" id="delivery_date" class="form-control form-control-sm" required>
    </div>
</div>

<!-- Row 2 -->
<div class="row mb-1">
    <div class="col-md-4">
        <label class="form-label" style="font-weight: 600;">Place of Delivery</label>
        <select name="place_delivery" id="place_delivery" class="form-control form-control-sm">
            <option value="" disabled selected>Place of Delivery</option>
            <?php foreach ($placeOfDelivery as $pod): ?>
                <option value="<?= htmlspecialchars($pod) ?>"><?= htmlspecialchars($pod) ?></option>
            <?php endforeach; ?>
        </select>
    </div>

    <div class="col-md-4">
        <label class="form-label" style="font-weight: 600;">Transfer To</label>
        <select name="transfer_to" id="transfer_to" class="form-control form-control-sm">
            <option value="" disabled selected>Select Transfer To</option>
            <?php foreach ($transferTo as $to): ?>
                <option value="<?= htmlspecialchars($to) ?>"><?= htmlspecialchars($to) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-4">
        <label for="terms" class="form-label" style="font-weight: 600;">Terms</label>
        <div style="display: flex; gap: 5px;">
            <select name="terms" id="terms" class="form-control form-control-sm">
                <option value="" disabled selected>Select Terms</option>
                <option value="COD">COD</option>
                <option value="7 DAYS">7 DAYS</option>
                <option value="15 DAYS">15 DAYS</option>
                <option value="30 DAYS">30 DAYS</option>
                <option value="60 DAYS">60 DAYS</option>
                <option value="90 DAYS">90 DAYS</option>
                <option value="36 MONTHS">36 MONTHS</option>
                <option value="100% ADVANCE PAYMENT">100% ADVANCE PAYMENT</option>
                <option value="30% DP/70% PRIOR TO DELIVERY">30% DP/70% PRIOR TO DELIVERY</option>
                <option value="30% DP/70% UPON COMPLETION">30% DP/70% UPON COMPLETION</option>
                <option value="30% DP/60%PB/10% UPON COMPLETION">30% DP/60%PB/10% UPON COMPLETION</option>
                <option value="30% DP/30%PB/30%PB/10% UPON COMPLETION">30% DP/30%PB/30%PB/10% UPON COMPLETION</option>
                <option value="40% DP/60% UPON DELIVERY">40% DP/60% UPON DELIVERY</option>
                <option value="50% DP/50% UPON COMPLETION">50% DP/50% UPON COMPLETION</option>
                <option value="50% DP/50% BEFORE DELIVERY">50% DP/50% BEFORE DELIVERY</option>
                <option value="50% DP/40%PB/10% UPON COMPLETION">50% DP/40%PB/10% UPON COMPLETION</option>
                <option value="60% DP/40% UPON COMPLETION">60% DP/40% UPON COMPLETION</option>
            </select>
            <button type="button" class="btn btn-sm btn-primary" onclick="addNewTerm()">+</button>
        </div>
    </div>
</div>

<!-- Row 3 -->
<div class="row mb-1">
    <div class="col-md-4">
        <label for="mode" class="form-label" style="font-weight: 600;">Mode of Payment</label>
        <div style="display: flex; gap: 5px;">
            <select name="mode" id="mode" class="form-control form-control-sm">
                <option value="" disabled selected>Mode of Payment</option>
                <option value="BANK TRANSFER">BANK TRANSFER</option>
                <option value="CASH">CASH</option>
                <option value="CHECK">CHECK</option>
                <option value="ROC CHECK">ROC CHECK</option>
                <option value="TELEGRAPHIC TRANSFER">TELEGRAPHIC TRANSFER</option>
            </select>
            <button type="button" class="btn btn-sm btn-primary" onclick="addNewMode()">+</button>
        </div>
    </div>
    <div class="col-md-4">
        <label for="others" class="form-label" style="font-weight: 600;">Others (PO#...)</label>
        <input type="text" name="others" id="others" style="text-transform: uppercase;" class="form-control form-control-sm" placeholder="Others">
    </div>
    <div class="col-md-4">
        <label for="department" class="form-label" style="font-weight: 600;">Department <span class="text-danger">*</span></label>
        <select name="department" id="department" class="form-control form-control-sm" required>
            <option value="">Department</option>
            <option value="AC">Accounting</option>
            <option value="AL">Admin & Logistics</option>
            <option value="DT">Design & Technology</option>
            <option value="EN">Engineering</option>
            <option value="GA">General Affairs</option>
            <option value="ME">Manufacturing Engineering</option>
            <option value="PR">Production</option>
            <option value="PU">Purchasing</option>
            <option value="QA">Quality Assurance</option>
            <option value="SL">Sales</option>
            <option value="WH">Warehouse</option>
            <option value="IMS">IMS</option>
            <option value="IT">IT</option>
        </select>
    </div>
</div>
                                <!-- End of General Info -->
                                <!-- Accessory Only Toggle -->
                                <div class="form-section p-2 mb-2">
                                    <h5><i class="fas fa-cogs"></i> Parent/Accessory</h5>
                                    <div class="custom-control custom-radio custom-control-inline">
                                        <input type="radio" id="normalMode" name="modeacc" class="custom-control-input" checked>
                                        <label class="custom-control-label" for="normalMode">Main Item only or Main Item with Accessory</label>
                                    </div>
                                    <div class="custom-control custom-radio custom-control-inline">
                                        <input type="radio" id="accessoryOnly" name="modeacc" class="custom-control-input" >
                                        <label class="custom-control-label" for="accessoryOnly">Accessory Item Only</label>
                                    </div>
                                </div>

                                <!-- Parent Asset Tag Dropdown -->
                                <div id="parentTagDropdown" class="form-section p-2 mb-2" style="display: none;">
                                    <h5><i class="fas fa-tags"></i> Select Parent Asset Tag</h5>
                                    <select name="parent_asset_tag" id="parent_asset_tag" class="form-control form-control-sm" >
                                        <option value="">--Select Parent Asset Tag--</option>
                                        <!-- Options will be populated by AJAX -->
                                    </select>
                                </div>
                                    <!-- Asset Lifespan Dropdown -->
                                    <div class="form-section p-2 mb-2">
                                        <h5><i class="fas fa-hourglass-half"></i> Asset Lifespan <span class="text-danger">*</span></h5>

                                        <select name="asset_lifespan" id="asset_lifespan" 
                                                class="form-control form-control-sm" required>
                                            <option value="" disabled selected>Select Asset Lifespan</option>

                                            <?php foreach ($assetLifespan as $life): ?>
                                                <option value="<?= htmlspecialchars($life) ?>">
                                                    <?= htmlspecialchars($life) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                <!-- Asset Description Table -->
                                <div class="form-section p-2 mb-2">
                                    <h5 class="mb-1 d-flex align-items-center">
                                        <i class="fas fa-boxes"></i> Asset Description<span class="text-danger">*</span>
                                        <button type="button" id="addRow" class="btn btn-success btn-sm ml-auto" title="Add Row">
                                            <i class="fas fa-plus"></i>
                                        </button>
                                    </h5> 
                                    <div class="table-responsive">
                                    <table class="table table-bordered table-hover table-sm" id="assetTable">
                                    <thead class="thead-light">
                                        <tr>
                                            <th>Code</th>
                                            <th>Description & Classification</th>
                                            <th>Location</th>
                                            <th class="qty-col">Qty</th>
                                            <th>Unit Price</th>
                                            <th class="curr-col">Currency</th>
                                            <th>USD</th>
                                            <th>₱</th>
                                            <th>$</th>
                                            <th>Relation</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr>
                                    <input type="hidden" name="row_id[]" value="<?= uniqid('row_')?>">
                                    <td><input type="number" name="item_code[]" class="form-control form-control-sm" placeholder="Code" required></td>
                                                 <!-- MERGED DESCRIPTION + CATEGORY -->
                                                 <td style="padding: 5px;">
                                                        <div style="display: flex; flex-direction: column; gap: 4px;">
                                                            <div>
                                                                <input type="text" name="description1[]" style="text-transform: uppercase; margin-bottom: 3px;" class="form-control form-control-sm" placeholder="Asset Description" required>
                                                                <input type="text" name="description2[]" style="text-transform: uppercase; margin-bottom: 3px;" class="form-control form-control-sm">
                                                                <input type="text" name="description3[]" style="text-transform: uppercase;" class="form-control form-control-sm">
                                                            </div>

                                                            <!-- NEW CATEGORY DROPDOWN -->
                                                            <div>
                                                                <select name="category[]" class="form-control form-control-sm" required>
                                                                    <option value="">--Select Category--</option>
                                                                    <option value="ASSET">ASSET</option>
                                                                    <option value="MAINTENANCE">MAINTENANCE</option>
                                                                    <option value="PARTS">PARTS</option>
                                                                    <option value="RENOVATION">RENOVATION</option>
                                                                    <option value="REPAIRS">REPAIRS</option>
                                                                </select>
                                                            </div>

                                                            <!-- EXISTING ASSET CATEGORY DROPDOWN -->
                                                            <div>
                                                                <select name="asset_category[]" class="form-control form-control-sm" required>
                                                                    <option value="">--Select Classification--</option>
                                                                    <option value="Buildings and Improvement">BAI</option>
                                                                    <option value="Furniture and Fixtures">FFE</option>
                                                                    <option value="Machineries and Equipment">MAE</option>
                                                                    <option value="Motor Vehicles">MVT</option>
                                                                    <option value="Tools">TLS</option>
                                                                </select>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <select name="location[]" class="form-control form-control-sm mb-1" required>
                                                            <option value="">--Select--</option>
                                                            <option value="LAGUNA">LAGUNA</option>
                                                            <option value="CEBU">CEBU</option>
                                                            <option value="ROSARIO">ROSARIO</option>
                                                            <option value="LIMA">LIMA</option>
                                                            <option value="FPIP">FPIP</option>
                                                            <option value="NORTH">NORTH</option>
                                                        </select>
                                                        <input type="text" name="locationaddons[]" class="form-control form-control-sm" placeholder="Dept/Section" style="text-transform: uppercase"; required>
                                                    </td>

                                                    <td class="qty-col">
                                                        <input type="number" name="quantity[]" class="form-control qty-input" min="1" value="1" required>
                                                    </td>
                                                    <td><input type="number" name="unit_price[]" class="form-control form-control-sm unit_price" step="0.01" value="0" required></td>
                                                    <td class="curr-col">
                                                        <select name="currency[]" class="form-control form-control-sm" required>
                                                            <option value="peso" selected>₱</option>
                                                            <option value="usd">$</option>
                                                            <option value="jpy">¥</option>
                                                        </select>
                                                    </td>
                                                    <td><input type="number" name="price_usd[]" class="form-control form-control-sm price_usd" step="0.01"></td>
                                                    <td><input type="number" name="amount_peso[]" class="form-control form-control-sm amount_peso" readonly></td>
                                                    <td><input type="number" name="amount_usd[]" class="form-control form-control-sm amount_usd" readonly></td>

                                                    <td>
                                                        <div style="display: flex; flex-direction: column; gap: 3px;">
                                                            <!-- Item Type -->
                                                            <select name="item_type[]" class="form-control form-control-sm item-type">
                                                                <option value="main">Main Item</option>
                                                                <option value="child">Accessory Item</option>
                                                            </select>

                                                            <!-- Parent Asset Tag (shown only if child) -->
                                                            <select name="parent_asset_tag_row_id[]" class="form-control form-control-sm parent-asset-tag" style="display:none;">
                                                                <option value="">--Select Main Item--</option>
                                                            </select>
                                                        </div>
                                                    </td>

                                                    <td class="text-center">
                                                        <button type="button" class="btn btn-danger btn-sm removeRow"><i class="fas fa-trash"></i></button>
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>

                                <!-- Totals -->
                                <div class="totals-container mt-1 p-2">
                                    <div class="row mb-1">
                                        <!-- Upload Image Section -->
                                        <div class="col-md-4">
                                        <label class="form-label mb-1">Upload Images</label>
                                        <input type="file" name="image[]" id="imageInput" class="form-control form-control-sm" multiple accept="image/*">

                                        <!-- Preview container -->
                                        <div id="imagePreview" 
                                            style="margin-top: 8px; display: flex; flex-wrap: wrap; gap: 6px; border: 1px solid #ddd; padding: 5px; border-radius: 5px;">
                                        </div>
                                        <div class="form-group mb-0">
                                            <label><i class="fas fa-file-pdf"></i> Upload PDF Document</label>
                                            <input type="file" name="pdf_file[]" class="form-control-file pdf-input" accept=".pdf">
                                        </div>
                                    </div>
                                        <div class="col-md-4">
                                            <label class="form-label mb-1">Total ₱</label>
                                            <input type="number" name="total" id="total" class="form-control form-control-sm" readonly>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label mb-1">Total $</label>
                                            <input type="number" name="total_usd" id="total_usd" class="form-control form-control-sm" readonly>
                                        </div>
                                    </div>
                                </div>

<!-- Signatures & Remarks -->
<div class="form-section p-2 mb-2 border rounded">
    <h5 class="mb-3"><i class="fas fa-pen"></i> Signatures & Remarks</h5>
    
    <div class="row mb-3">
        <!-- Prepared By -->
<div class="col-md-4">
    <div class="form-floating">
        <input type="text" name="prepared_by" class="form-control form-control-sm" 
               value="<?= strtoupper(htmlspecialchars($loggedInName)) ?>" 
               style="text-transform: uppercase;" readonly>
        <label>Prepared By</label>
        <small class="d-block mt-1">
            <?= date_default_timezone_set('Asia/Manila'); // Set PH time ?>
            <?= date('Y-m-d H:i') ?>
        </small>
    </div>
</div>
        <!-- Approved By -->
        <div class="col-md-4">
            <div class="form-floating">
                <input type="text" name="approved_by" class="form-control form-control-sm" 
                       value="GRACE B. MANACOP / EVANGELINE / ORTILLO / SEIGO YAGI" readonly>
                <label>Approved By</label>
            </div>
        </div>

            <div class="col-md-4">
                <div class="form-floating">
                    <select name="received_by" id="received_by" class="form-control form-control-sm" 
                            style="text-transform: uppercase;" required>
                        <option value="" disabled selected>Select Received By</option>
                        <?php foreach ($employeeNames as $name): ?>
                            <option value="<?= htmlspecialchars($name) ?>"><?= htmlspecialchars($name) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <label>Received By</label>
                </div>
                <!-- Button to trigger adding a new name -->
                <button type="button" class="btn btn-primary btn-sm mt-2" onclick="addNewReceivedBy()">Add New</button>
            </div>
    </div>

    <!-- Remarks -->
    <div class="row mb-1">
        <div class="col-md-12">
            <div class="form-floating">
                <textarea name="remarks" class="form-control form-control-sm" 
                          style="text-transform: uppercase;" rows="2" placeholder="Remarks" required></textarea>
                <label>Remarks</label>
            </div>
        </div>
    </div>
</div>
                                <!-- Actions -->
                                <div class="text-center mb-1">
                                    <button type="submit" class="btn btn-primary btn-sm btn-action"><i class="fas fa-paper-plane"></i> Submit</button>
                                    <button type="reset" class="btn btn-secondary btn-sm btn-action"><i class="fas fa-redo"></i> Reset</button>
                                    <button type="button" class="btn btn-info btn-sm" data-bs-toggle="modal" data-bs-target="#previewModal"><i class="fas fa-eye"></i> Preview</button>
                                </div>
                                <!-- Preview Modal -->
<div class="modal fade" id="previewModal" tabindex="-1" aria-labelledby="previewModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="previewModalLabel">Preview Form Submission</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div id="previewContent"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>
                            </form>
                        </div>
                    </div>
                </div>

            </div>
            <footer class="sticky-footer bg-white">
                <div class="container my-auto text-center">
                    <span>Copyright &copy; AIMS V1</span>
                </div>
            </footer>
        </div>
    </div>
<!-- =========================
     SCRIPTS
     ========================= -->
     <!-- Bootstrap JS and dependencies -->
<script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.6/dist/umd/popper.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.min.js"></script>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery-easing/1.4.1/jquery.easing.min.js"></script>
<script src="asset_tag_system/asset_tag_system/js/sb-admin-2.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
$(document).ready(function() {
    // === Variables ===
    const assetTable = $('#assetTable');
    const totalPesoInput = $('#total');
    const totalUsdInput = $('#total_usd');

    // === Calculate Row and Total ===
    function recalcRow(row) {
        const qty = parseFloat(row.find('.qty-input').val()) || 0;
        const unitPrice = parseFloat(row.find('.unit_price').val()) || 0;
        const convertedUsd = parseFloat(row.find('.price_usd').val()) || 0;

        const amountPeso = qty * unitPrice;
        const amountUsd = qty * convertedUsd;

        row.find('.amount_peso').val(amountPeso.toFixed(2)).css('background-color', '#e8f5e9');
        row.find('.amount_usd').val(amountUsd.toFixed(2)).css('background-color', '#e8f5e9');

        setTimeout(() => {
            row.find('.amount_peso, .amount_usd').css('background-color', '');
        }, 500);

        recalcTotal();
    }

    function recalcTotal() {
        let totalPeso = 0, totalUsd = 0;

        assetTable.find('tbody tr').each(function() {
            totalPeso += parseFloat($(this).find('.amount_peso').val()) || 0;
            totalUsd += parseFloat($(this).find('.amount_usd').val()) || 0;
        });

        totalPesoInput.val(totalPeso.toFixed(2));
        totalUsdInput.val(totalUsd.toFixed(2));
    }

    assetTable.on('input', '.qty-input, .unit_price, .price_usd', function() {
        const row = $(this).closest('tr');
        recalcRow(row);
    });

    // === Add / Remove Row ===
    $('#addRow').on('click', function() {
        const newRow = assetTable.find('tbody tr:first').clone(true, true);
        const newRowId = 'row_' + Math.random().toString(36).substr(2, 9);
        newRow.find('input[name="row_id[]"]').val(newRowId);

        newRow.find('input').not('[name="row_id[]"]').val('');
        newRow.find('select').prop('selectedIndex', 0);
        newRow.find('.qty-input').val(1);
        newRow.find('.unit_price').val(0);
        newRow.find('.price_usd, .amount_peso, .amount_usd').val('');
        newRow.find('.parent-asset-tag').hide().val('');

        assetTable.find('tbody').append(newRow);

        updateParentDropdownOptions();
        toggleParentDropdown(newRow);
        newRow.hide().fadeIn(400);
        showNotification('New row added successfully', 'success');
    });

    assetTable.on('click', '.removeRow', function() {
        if (assetTable.find('tbody tr').length > 1) {
            $(this).closest('tr').fadeOut(300, function() {
                $(this).remove();
                recalcTotal();
                showNotification('Row removed successfully', 'info');
            });
        } else {
            showNotification('Cannot remove the last row', 'warning');
        }
    });

    // === Parent/Child Logic ===
    function getParentInfoMap() {
        const map = {};
        assetTable.find('tbody tr').each(function() {
            const rowId = $(this).find('input[name="row_id[]"]').val();
            const type = $(this).find('.item-type').val();
            if (type === 'main') {
                map[rowId] = {
                    category: $(this).find('select[name="asset_category[]"]').val(),
                    location: $(this).find('select[name="location[]"]').val(),
                    currency: $(this).find('select[name="currency[]"]').val()
                };
            }
        });
        return map;
    }

    function updateParentDropdownOptions() {
        const parentMap = getParentInfoMap();
        const mainItems = [];

        for (const rowId in parentMap) {
            const row = assetTable.find(`input[value="${rowId}"]`).closest('tr');
            const code = row.find('input[name="item_code[]"]').val() || '---';
            mainItems.push({ rowId, code });
        }

        assetTable.find('.parent-asset-tag').each(function() {
            const currentValue = $(this).val();
            $(this).empty().append('<option value="">--Select Main Item--</option>');
            mainItems.forEach(item => {
                $(this).append(`<option value="${item.rowId}">${item.code}</option>`);
            });
            $(this).val(currentValue);
        });
    }

    assetTable.on('change', '.parent-asset-tag', function() {
        const selectedRowId = $(this).val();
        const row = $(this).closest('tr');
        if (!selectedRowId) return;

        const parentMap = getParentInfoMap();
        const parentInfo = parentMap[selectedRowId];

        if (parentInfo) {
            row.find('select[name="asset_category[]"]').val(parentInfo.category);
            row.find('select[name="location[]"]').val(parentInfo.location);
            row.find('select[name="currency[]"]').val(parentInfo.currency);
        }
    });

    assetTable.on('change', '.item-type', function() {
        const row = $(this).closest('tr');
        toggleParentDropdown(row);

        if ($(this).val() === 'child') {
            const parentVal = row.find('.parent-asset-tag').val();
            if (parentVal) row.find('.parent-asset-tag').trigger('change');
        }
    });

    function toggleParentDropdown(row) {
        const itemType = row.find('.item-type').val();
        const parentDropdown = row.find('.parent-asset-tag');

        if (itemType === 'child') {
            parentDropdown.show();
            updateParentDropdownOptions();
        } else {
            parentDropdown.hide().val('');
        }
    }

    assetTable.on('change', 'input[name="item_code[]"]', updateParentDropdownOptions);

    // === Max 10 Child Validation ===
    assetTable.on('change', '.parent-asset-tag', function() {
        const mainItemCounts = {};
        assetTable.find('tbody tr').each(function() {
            const type = $(this).find('.item-type').val();
            const parent = $(this).find('.parent-asset-tag').val();
            if (type === 'child' && parent) mainItemCounts[parent] = (mainItemCounts[parent] || 0) + 1;
        });

        const selected = $(this).val();
        if (mainItemCounts[selected] > 10) {
            alert("You can only associate up to 10 accessories with this main item.");
            $(this).val('');
            return;
        }
    });

    // === Form Submission with SweetAlert2 Confirmation ===
    $('#farForm').on('submit', function(e) {
        e.preventDefault(); // Stop normal submit

        // Validate required fields
        let isValid = true;
        $(this).find('[required]').each(function() {
            if (!$(this).val()) {
                isValid = false;
                $(this).addClass('is-invalid');
            } else {
                $(this).removeClass('is-invalid');
            }
        });

        if (!isValid) {
            showNotification('Please fill in all required fields', 'error');
            return false;
        }

        // Validate currencies
        const currencies = [];
        this.querySelectorAll('select[name="currency[]"]').forEach(sel => {
            if (sel.value) currencies.push(sel.value);
        });
        const uniqueCurrencies = [...new Set(currencies)];
        if (uniqueCurrencies.length > 1) {
            Swal.fire({
                icon: 'error',
                title: 'Cannot Submit',
                text: 'Please use the same currency for all items.',
                confirmButtonText: 'OK'
            });
            return false;
        }

        // Validate Accessory Only Mode
        if ($('#accessoryOnly').is(':checked')) {
            const parentTag = $('#parent_asset_tag').val();
            if (!parentTag) {
                Swal.fire({
                    icon: 'error',
                    title: 'Missing Parent Asset Tag',
                    text: 'Please select a parent asset tag before submitting.',
                    confirmButtonText: 'OK'
                });
                return false;
            }

            $('#assetTable tbody tr').each(function() {
                $(this).find('input[name="parent_asset_tag[]"]').remove();
                $(this).append('<input type="hidden" name="parent_asset_tag[]" value="' + parentTag + '">');
            });
        }

        // SweetAlert2 Confirmation
        Swal.fire({
            title: 'Are you sure?',
            text: "Do you want to submit this form?",
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Yes, submit it!',
            cancelButtonText: 'No, cancel',
            reverseButtons: true
        }).then((result) => {
            if (result.isConfirmed) {

                alert("Your Fixed Asset Request has been submitted successfully!");
                
                $('.loading-overlay').show();
                this.submit();
            }
        });
    });

    $('#farForm input, #farForm select').on('input change', function() {
        $(this).removeClass('is-invalid');
    });

    $('button[type="reset"]').on('click', function(e) {
        if (!confirm('Are you sure you want to reset the form? All data will be lost.')) {
            e.preventDefault();
        }
    });

    $('[required]').on('blur', function() {
        if (!$(this).val()) $(this).css('border-color', '#e74a3b');
        else $(this).css('border-color', '');
    });

    // === Notifications ===
    function showNotification(message, type) {
        const iconMap = { success: 'success', error: 'error', warning: 'warning', info: 'info' };
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: iconMap[type] || 'info',
            title: message,
            showConfirmButton: false,
            timer: 3000,
            timerProgressBar: true,
            background: '#333',
            color: '#fff',
            customClass: { popup: 'shadow-lg' }
        });
    }

    // === Auto-set today's date ===
    $('input[name="date"]').val(new Date().toISOString().split('T')[0]);

    // === ACCESSORY ONLY MODE LOGIC ===
    $('input[name="modeacc"]').change(function () {
        if ($('#accessoryOnly').is(':checked')) {
            $('#parentTagDropdown').show();

            $.ajax({
                url: 'request.php',
                method: 'GET',
                data: { fetch_asset_tags: true },
                dataType: 'json',
                success: function (assetTags) {
                    $('#parent_asset_tag').empty().append('<option value="">--Select Parent Asset Tag--</option>');
                    assetTags.forEach(function (tag) {
                        $('#parent_asset_tag').append('<option value="' + tag + '">' + tag + '</option>');
                    });
                },
                error: function (xhr, status, error) {
                    console.error('Error fetching asset tags:', error);
                    alert('Failed to fetch asset tags. Please try again.');
                }
            });

            $('#assetTable .item-type, #assetTable .parent-asset-tag').hide();
        } else {
            $('#parentTagDropdown').hide();
            $('#assetTable .item-type, #assetTable .parent-asset-tag').show();
        }
    });
});
// upload image preview 
document.addEventListener('DOMContentLoaded', function() {
    const imageInput = document.getElementById('imageInput');
    const imagePreview = document.getElementById('imagePreview');
    const MAX_FILES = 2;

    imageInput.addEventListener('change', function() {
        const files = Array.from(imageInput.files);

        // Check if more than 2 files are selected
        if (files.length > MAX_FILES) {
            Swal.fire({
                icon: 'warning',
                title: 'Limit exceeded',
                text: 'You can only upload up to 2 images.',
                confirmButtonText: 'OK'
            });
            imageInput.value = ''; // clear selection
            imagePreview.innerHTML = ''; // clear preview
            return;
        }

        imagePreview.innerHTML = ''; // clear previous images

        files.forEach(file => {
            if (!file.type.startsWith('image/')) return;

            const reader = new FileReader();
            reader.onload = function(e) {
                const img = document.createElement('img');
                img.src = e.target.result;
                img.style.width = '70px';
                img.style.height = '70px';
                img.style.objectFit = 'cover';
                img.style.border = '1px solid #ccc';
                img.style.borderRadius = '5px';
                img.style.boxShadow = '0 0 3px rgba(0,0,0,0.2)';
                imagePreview.appendChild(img);
            };
            reader.readAsDataURL(file);
        });
    });
});
</script>
<script>
function addNewTerm() {
    let newTerm = prompt("Enter new payment term:");
    
    if (newTerm && newTerm.trim() !== "") {
        const select = document.getElementById("terms");

        // Create a new option
        const option = document.createElement("option");
        option.value = newTerm;
        option.text = newTerm;

        // Append to dropdown
        select.appendChild(option);

        // Auto-select the newly added option
        select.value = newTerm;
    }
}
//new mode
function addNewMode() {
    let newMode = prompt("Enter new mode of payment:");

    if (newMode && newMode.trim() !== "") {
        const select = document.getElementById("mode");

        // Create a new option
        const option = document.createElement("option");
        option.value = newMode;
        option.text = newMode;

        // Append the new option
        select.appendChild(option);

        // Auto-select the new entry
        select.value = newMode;
    }
}
//new mode
function addNewReceivedBy() {
    let newReceivedBy = prompt("Enter new name:");

    if (newReceivedBy && newReceivedBy.trim() !== "") {
        const select = document.getElementById("received_by");

        // Create a new option
        const option = document.createElement("option");
        option.value = newReceivedBy;
        option.text = newReceivedBy;

        // Insert the new option at the top
        select.insertBefore(option, select.firstChild);

        // Auto-select the new entry
        select.value = newReceivedBy;
    }
}
const branchMapping = {
    "LAGUNA": {
        place_delivery: "KP LAGUNA",
        transfer_to: "KANE PACKAGE PHIL. INC. - LAGUNA",
        asset_location: "LAGUNA"
    },
    "CEBU": {
        place_delivery: "KP CEBU",
        transfer_to: "KANE PACKAGE PHIL. INC. - CEBU",
        asset_location: "CEBU"
    },
    "LIMA": {
        place_delivery: "KP LIMA",
        transfer_to: "KANE PACKAGE PHIL. INC. - LIMA",
        asset_location: "LIMA"
    },
    "FPIP": {
        place_delivery: "KP FPIP",
        transfer_to: "KANE PACKAGE PHIL. INC. - FPIP",
        asset_location: "FPIP"
    }
};

// Listen for branch selection
document.querySelectorAll('.branch-radio').forEach(radio => {
    radio.addEventListener('change', function() {
        const branch = this.value;
        const mapping = branchMapping[branch];

        // Update Place of Delivery dropdown
        const placeDelivery = document.getElementById('place_delivery');
        if (placeDelivery) placeDelivery.value = mapping.place_delivery;

        // Update Transfer To dropdown
        const transferTo = document.getElementById('transfer_to');
        if (transferTo) transferTo.value = mapping.transfer_to;

        // Update all existing rows in asset table
        document.querySelectorAll('#assetTable tbody tr').forEach(row => {
            const locationDropdown = row.querySelector('select[name="location[]"]');
            if (locationDropdown) {
                locationDropdown.value = mapping.asset_location;
            }
        });
    });
});

// Ensure newly added rows also inherit the branch selection
function updateNewRowBranch(row) {
    const selectedBranch = document.querySelector('.branch-radio:checked');
    if (!selectedBranch) return;

    const branch = selectedBranch.value;
    const mapping = branchMapping[branch];

    const locationDropdown = row.querySelector('select[name="location[]"]');
    if (locationDropdown) locationDropdown.value = mapping.asset_location;
}

// Example integration with your "Add Row" button
document.getElementById('addRow').addEventListener('click', function() {
    const tableBody = document.querySelector('#assetTable tbody');
    const lastRow = tableBody.querySelector('tr:last-child');
    const newRow = lastRow.cloneNode(true);

    // Reset values for new row
    newRow.querySelectorAll('input, select').forEach(el => {
        if (el.type === 'number' || el.type === 'text') el.value = '';
        if (el.tagName === 'SELECT') el.selectedIndex = 0;
    });

    tableBody.appendChild(newRow);

    // Apply branch selection to new row
    updateNewRowBranch(newRow);
});
document.querySelector('.btn-info').addEventListener('click', function() {
    var previewContent = document.getElementById('previewContent');
    previewContent.innerHTML = ''; // Clear previous content

    // General Info Section
    previewContent.innerHTML += `
        <h5><b>GENERAL INFO:</b></h5>
        <p><strong>DATE TODAY:</strong> ${document.getElementById('date').value.toUpperCase()}</p>
        <p><strong>COURIER:</strong> ${document.getElementById('courier').value.toUpperCase()}</p>
        <p><strong>SUPPLIER NAME:</strong> ${document.getElementById('supplier_name').value.toUpperCase()}</p>
        <p><strong>DELIVERY DATE:</strong> ${document.getElementById('delivery_date').value.toUpperCase()}</p>
        <p><strong>PLACE OF DELIVERY:</strong> ${document.getElementById('place_delivery').value.toUpperCase()}</p>
        <p><strong>TRANSFER TO:</strong> ${document.getElementById('transfer_to').value.toUpperCase()}</p>
        <p><strong>TERMS:</strong> ${document.getElementById('terms').value.toUpperCase()}</p>
        <p><strong>MODE OF PAYMENT:</strong> ${document.getElementById('mode').value.toUpperCase()}</p>
        <p><strong>OTHERS:</strong> ${document.getElementById('others').value.toUpperCase()}</p>
        <p><strong>DEPARTMENT:</strong> ${document.getElementById('department').value.toUpperCase()}</p>
    `;

    // Asset Description Section
    var assetTable = document.getElementById('assetTable');
    var rows = assetTable.getElementsByTagName('tr');
    var assetContent = '<h5><b>ASSET DESCRIPTION:</b></h5><ul>';
    
    for (var i = 1; i < rows.length; i++) { // Skip the header row
        var cells = rows[i].getElementsByTagName('td');
        assetContent += `
            <li><strong>CODE:</strong> ${cells[0].getElementsByTagName('input')[0].value.toUpperCase()}
            <br><strong>DESCRIPTION:</strong> ${cells[1].getElementsByTagName('input')[0].value.toUpperCase()}
            <br><strong>CATEGORY:</strong> ${cells[1].getElementsByTagName('select')[0].value.toUpperCase()}
            <br><strong>LOCATION:</strong> ${cells[2].getElementsByTagName('select')[0].value.toUpperCase()}
            <br><strong>QTY:</strong> ${cells[3].getElementsByTagName('input')[0].value.toUpperCase()}
            <br><strong>UNIT PRICE:</strong> ${cells[4].getElementsByTagName('input')[0].value.toUpperCase()}
            <br><strong>CURRENCY:</strong> ${cells[5].getElementsByTagName('select')[0].value.toUpperCase()}</li><br>`;
    }
    assetContent += '</ul>';
    previewContent.innerHTML += assetContent;

    // Signature Section
    previewContent.innerHTML += `
        <h5><b>SIGNATURES:</b></h5>
        <p><strong>PREPARED BY:</strong> ${document.getElementsByName('prepared_by')[0].value.toUpperCase()}</p>
        <p><strong>APPROVED BY:</strong> ${document.getElementsByName('approved_by')[0].value.toUpperCase()}</p>
        <p><strong>RECEIVED BY:</strong> ${document.getElementById('received_by').value.toUpperCase()}</p>
        <p><strong>REMARKS:</strong> ${document.getElementsByName('remarks')[0].value.toUpperCase()}</p>
    `;
});
</script>
</body> 

</html>
