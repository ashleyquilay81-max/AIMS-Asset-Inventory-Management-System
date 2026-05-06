<?php
session_start();
$currentPage = basename($_SERVER['PHP_SELF']);
include "db_conn.php";

// Department dropdown options
$departments = [
    "AC"=>"Accounting","AL"=>"Admin & Logistics","DT"=>"Design and Technology","EN"=>"Engineering",
    "GA"=>"General Affairs","ME"=>"Manufacturing Engineering","PR"=>"Production","PU"=>"Purchasing",
    "QA"=>"Quality Assurance","SL"=>"Sales","WH"=>"Warehouse","IMS"=>"Integrated Management System","IT"=>"Information Technology"
];

// Fetch all asset tags
$stmt = $pdoAsset->prepare("
    SELECT 
        m.asset_tag_number,
        m.asset_description,
        m.acquisition_date,
        m.branch,
        m.department,
        m.area
    FROM monitoring m
    WHERE 
        (m.asset_status != 'disposed' OR m.asset_status IS NULL)
        AND m.asset_tag_number NOT IN (
            SELECT fi.asset_tag
            FROM far_items fi
            INNER JOIN far_requests fr ON fr.id = fi.far_id
            WHERE fr.status IN ('Pending', 'Declined')
        )
    ORDER BY m.asset_tag_number DESC
");

$stmt->execute();
$assetTags = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Branch codes
$branch_codes = [
    "LAGUNA"  => "01",
    "CEBU"    => "02",
    "ROSARIO" => "03",
    "LIMA"    => "04",
    "FPIP"    => "05",
    "NORTH"   => "06"
];
// Fetch distinct employee names for Requested By
$stmt = $pdoAsset->query("SELECT DISTINCT formal_name FROM employee_details");
$employees = $stmt->fetchAll(PDO::FETCH_COLUMN);

// Fetch positions for Noted By
$stmtPos = $pdoAsset->prepare("SELECT DISTINCT position FROM employee_details WHERE position IS NOT NULL");
$stmtPos->execute();
$positions = $stmtPos->fetchAll(PDO::FETCH_COLUMN);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>AIMS - Fixed Asset Transfer</title>
<link href="vendor/fontawesome-free/css/all.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css?family=Nunito:200,300,400,600,700,800,900" rel="stylesheet">
<link href="css/sb-admin-2.min.css" rel="stylesheet">
<style>
.form-section { background: #f8f9fc; padding: 12px; border-radius: 6px; margin-bottom: 15px; border-left: 4px solid #4e73df; }
.form-section h5 { color: #4e73df; font-weight: 700; font-size: 1rem; display: flex; align-items: center; }
.form-section h5 i { margin-right: 8px; }
.form-label { font-weight: 600; color: #5a5c69; font-size: 0.85rem; }
.form-control:focus { border-color: #4e73df; box-shadow: 0 0 0 0.2rem rgba(78,115,223,.25); }
.btn-action { padding: 6px 14px; font-size: 0.85rem; font-weight: 600; border-radius: 6px; transition: all 0.3s; }
.btn-action:hover { transform: translateY(-1px); box-shadow: 0 4px 8px rgba(0,0,0,0.15); }
.asset-card { border: 1px solid #ddd; padding: 10px; border-radius: 6px; margin-bottom: 15px; background: #fff; }
</style>
</head>
<body id="page-top">
<div id="wrapper">
    <?php include 'sidebar.php'; ?>
    <div id="content-wrapper" class="d-flex flex-column">
        <div id="content">
            <nav class="navbar navbar-expand navbar-light bg-white topbar mb-4 shadow">
                <button id="sidebarToggleTop" class="btn btn-link d-md-none rounded-circle mr-3">
                    <i class="fa fa-bars"></i>
                </button>
                <h5 class="mb-0 text-gray-800">Fixed Asset Transfer</h5>
            </nav>

            <div class="container-fluid">
                <form method="POST" action="transfer_submit.php" id="fatForm" enctype="multipart/form-data">

                    <!-- Asset Search -->
                    <div class="form-section">
                        <h5><i class="fas fa-plus-circle"></i> Select Asset</h5>
                        <div class="form-row mb-2">
                            <div class="col-md-12 mb-1">
                                <label>Search Asset Tag</label>
                                <input list="assetTagList" id="assetTagSearch" class="form-control form-control-sm">
                                <datalist id="assetTagList">
                                    <?php foreach ($assetTags as $row): ?>
                                    <option value="<?= htmlspecialchars($row['asset_tag_number']) ?>"
                                        data-description="<?= htmlspecialchars($row['asset_description']) ?>"
                                        data-acquisition="<?= htmlspecialchars($row['acquisition_date']) ?>"
                                        data-branch="<?= htmlspecialchars($row['branch'] ?? '') ?>"
                                        data-department="<?= htmlspecialchars($row['department'] ?? '') ?>"
                                        data-area="<?= htmlspecialchars($row['area'] ?? '') ?>">
                                    </option>
                                    <?php endforeach; ?>
                                </datalist>
                                <small class="text-muted">Type and select assets one by one.</small>
                            </div>
                        </div>
                        <button type="button" class="btn btn-primary btn-action mb-2" id="addAssetBtn"><i class="fas fa-plus"></i> Add Asset</button>
                    </div>

                    <!-- Request Date -->
                    <div class="form-section">
                        <h5><i class="fas fa-info-circle"></i> General Info</h5>
                        <div class="form-row mb-2">
                            <div class="col-md-4 mb-1">
                                <label>Request Date</label>
                                <input type="date" name="request_date" class="form-control form-control-sm" required>
                            </div>
                        </div>
                    </div>

                    <!-- Container for transfer sections -->
                    <div id="assetTransferContainer"></div>

                    <button type="submit" class="btn btn-primary btn-block btn-action mt-2">Submit Transfer</button>
                </form>
            </div>
        </div>

        <footer class="sticky-footer bg-white">
            <div class="container my-auto text-center">
                <span>Copyright &copy; TRACKSYNC V1</span>
            </div>
        </footer>
    </div>
</div>

<script src="vendor/jquery/jquery.min.js"></script>
<script src="vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="vendor/jquery-easing/jquery.easing.min.js"></script>
<script src="js/sb-admin-2.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const branchCodes = <?= json_encode($branch_codes); ?>;
    const departments = <?= json_encode($departments); ?>;
    const employees = <?= json_encode($employees ?? []) ?>;
    const positions = <?= json_encode($positions ?? []) ?>;
    
    const assetTagSearch = document.getElementById('assetTagSearch');
    const addBtn = document.getElementById('addAssetBtn');
    const container = document.getElementById('assetTransferContainer');
    let addedAssets = {};

function createAssetSection(assetTag, description, acquisition) {
    if (addedAssets[assetTag]) return;
    addedAssets[assetTag] = true;

    const div = document.createElement('div');
    div.classList.add('asset-card');
    div.dataset.assetTag = assetTag;

    const opt = Array.from(document.querySelectorAll(`#assetTagList option`)).find(o => o.value === assetTag);
    const branch = opt?.dataset.branch || '';
    const department = opt?.dataset.department || '';
    const area = opt?.dataset.area || '';

    const transferFromValue = `${branch} / ${department} / ${area}`.toUpperCase();

    const safeEmployees = Array.isArray(employees) ? employees : [];
    const safePositions = Array.isArray(positions) ? positions : [];

    div.innerHTML = `
<h5><i class="fas fa-exchange-alt"></i> Asset: ${assetTag} 
    <button type="button" class="close removeAsset">&times;</button>
</h5>

<input type="hidden" name="asset_tags[]" value="${assetTag}">

<div class="form-row mb-2">
<div class="col-md-4 mb-1">
    <label>Description</label>
    <textarea name="description[${assetTag}]" class="form-control form-control-sm text-uppercase" rows="2" readonly>${description}</textarea>
</div>
    <div class="col-md-2 mb-1">
        <label>Quantity</label>
        <input type="number" name="quantity[${assetTag}]" class="form-control form-control-sm" value="1" required>
    </div>
    <div class="col-md-2 mb-1">
        <label>Acquisition Date</label>
        <input type="date" name="acquisition_date[${assetTag}]" class="form-control form-control-sm" value="${acquisition}" readonly>
    </div>
    <div class="col-md-2 mb-1">
        <label>Transfer To</label>
        <select name="transfer_to[${assetTag}]" class="form-control form-control-sm" required>
            <option value="">SELECT BRANCH</option>
            ${Object.keys(branchCodes).map(b => `<option value="${b}">${b}</option>`).join('')}
        </select>
    </div>
    <div class="col-md-2 mb-1">
        <label>Area</label>
        <input type="text" name="transfer_area[${assetTag}]" class="form-control form-control-sm" style="text-transform: uppercase;" required value="${area}">
    </div>
</div>

<div class="form-row mb-2">
    <div class="col-md-2 mb-1">
        <label>Department</label>
        <select name="department[${assetTag}]" class="form-control form-control-sm" required>
            <option value="">Select Department</option>
            ${Object.entries(departments).map(([code,name]) => `<option value="${code}" ${code===department?'selected':''}>${name}</option>`).join('')}
        </select>
    </div>
    <div class="col-md-4 mb-1">
        <label>Transfer From</label>
        <input type="text" name="transfer_from[${assetTag}]" class="form-control form-control-sm" value="${transferFromValue}" readonly>
    </div>
    <div class="col-md-2 mb-1">
        <label>Transfer Date</label>
        <input type="date" name="transfer_date[${assetTag}]" class="form-control form-control-sm" required>
    </div>
</div>

<div class="form-row mb-2">
    <div class="col-md-4 mb-1">
        <label>Requested By</label>
        <select name="requested_by[${assetTag}]" class="form-control form-control-sm" required>
            <option value="">Select Employee</option>
            ${safeEmployees.map(emp => `<option value="${emp}">${emp}</option>`).join('')}
        </select>
         <button type="button" class="btn btn-primary btn-sm mt-2" onclick="addNewRequestedBy(this)">Add New</button>
    </div>
    <div class="col-md-4 mb-1">
        <label>Position</label>
        <select name="position[${assetTag}]" class="form-control form-control-sm" required>
            <option value="">Select Position</option>
            ${safePositions.map(pos => `<option value="${pos}">${pos}</option>`).join('')}
        </select>
    </div>
    <div class="col-md-4 mb-1">
        <label>Noted By</label>
        <select name="noted_by[${assetTag}]" class="form-control form-control-sm" required>
            <option value="">Select Employee</option>
            ${safeEmployees.map(emp => `<option value="${emp}">${emp}</option>`).join('')}
        </select>
        <button type="button" class="btn btn-primary btn-sm mt-2" onclick="addNewNotedBy(this)">Add New</button>
    </div>
</div>

<div class="form-group mb-1">
    <label>Reason for Transfer</label>
    <textarea name="reason[${assetTag}]" class="form-control form-control-sm" style="text-transform: uppercase;" rows="2"></textarea>
</div>
<!-- FILE UPLOADS -->
<div class="form-row mb-2">
    <div class="col-md-6 mb-1">
        <label>Upload PDF (Optional)</label>
        <input type="file" name="pdf_file[${assetTag}]" accept="application/pdf" class="form-control form-control-sm">
    </div>
    <div class="col-md-6 mb-1">
        <label>Upload Image (Optional)</label>
        <input type="file" name="image_file[${assetTag}]" accept="image/*" class="form-control form-control-sm">
    </div>
</div>
`;
    container.appendChild(div);
    div.querySelector('.removeAsset').addEventListener('click', () => {
        delete addedAssets[assetTag];
        div.remove();
    });
}

addBtn.addEventListener('click', () => {
    const val = assetTagSearch.value.trim();
    if (!val) return;

    const opt = Array.from(document.querySelectorAll('#assetTagList option')).find(o => o.value === val);
    if (opt) {
        createAssetSection(opt.value, opt.dataset.description, opt.dataset.acquisition);
        assetTagSearch.value = '';
    }
});

    const form = document.getElementById('fatForm');
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        Swal.fire({
            title: 'Are you sure?',
            text: "Do you want to submit the fixed asset transfer request?",
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Yes, submit it!',
            cancelButtonText: 'No, cancel',
            reverseButtons: true
        }).then((result) => {
            if (result.isConfirmed) {
                Swal.fire({
                    icon: 'success',
                    title: 'Submitted Successfully!',
                    text: 'Your fixed asset transfer request has been submitted.',
                    confirmButtonText: 'OK'
                }).then(() => {
                    form.submit();
                });
            }
        });
    });
});
function addNewRequestedBy(button) {
    let newRequestedBy = prompt("Enter new name:");
    if (newRequestedBy && newRequestedBy.trim() !== "") {
        // Find the select element in the same asset section
        const select = button.closest('.asset-card').querySelector('select[name^="requested_by"]');

        if (select) {
            // Create a new option
            const option = document.createElement("option");
            option.value = newRequestedBy.trim();
            option.text = newRequestedBy.trim();

            // Insert the new option at the top
            select.insertBefore(option, select.firstChild);

            // Auto-select the new entry
            select.value = newRequestedBy.trim();
        }
    }
}
function addNewNotedBy(button) {
    let newNotedBy = prompt("Enter new name:");
    if (newNotedBy && newNotedBy.trim() !== "") {
        // Find the select element in the same asset section
        const select = button.closest('.asset-card').querySelector('select[name^="noted_by"]');

        if (select) {
            // Create a new option
            const option = document.createElement("option");
            option.value = newNotedBy.trim();
            option.text = newNotedBy.trim();

            // Insert the new option at the top
            select.insertBefore(option, select.firstChild);

            // Auto-select the new entry
            select.value = newNotedBy.trim();
        }
    }
}
</script>
</body>
</html>