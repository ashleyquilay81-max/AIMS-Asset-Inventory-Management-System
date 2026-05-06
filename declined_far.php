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
include 'db_conn.php'; // Provides $pdoAsset and $pdoUser

// --- Pagination setup ---
$limit = 10;
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$start = ($page - 1) * $limit;

// --- Count TOTAL declined ASSETS ---
$total_stmt = $pdoAsset->query("
    SELECT COUNT(*) AS total
    FROM far_items fi
    INNER JOIN far_requests fr ON fi.far_id = fr.id
    WHERE fr.status = 'Declined'
");
$total_row = $total_stmt->fetch(PDO::FETCH_ASSOC);
$total_pages = ceil($total_row['total'] / $limit);

// --- Fetch declined ASSETS (paginated) ---
$stmt = $pdoAsset->prepare("
    SELECT 
        fr.id as far_id,
        fi.id as item_id,
        fr.far_no,
        fr.date,
        fr.supplier_name,
        fr.department as far_department,
        fr.place_delivery,
        fr.courier,
        fr.transfer_to,
        fr.terms,
        fr.mode,
        fr.others,
        fr.delivery_date,
        fr.status,
        fr.remarks as far_remarks,
        fi.item_code,
        fi.description,
        fi.asset_category,
        fi.category,
        fi.location,
        fi.quantity,
        fi.unit_price,
        fi.amount,
        fi.department as item_department,
        fi.currency,
        fi.price_usd
    FROM far_items fi
    INNER JOIN far_requests fr ON fi.far_id = fr.id
    WHERE fr.status = 'Declined'
    ORDER BY fi.id DESC
    LIMIT :start, :limit
");

$stmt->bindValue(':start', $start, PDO::PARAM_INT);
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->execute();
$declinedAssets = $stmt->fetchAll(PDO::FETCH_ASSOC);

// --- Department map ---
$departmentMap = [
    "AC"  => "Accounting",
    "AL"  => "Admin & Logistics",
    "DT"  => "Design and Technology",
    "EN"  => "Engineering",
    "GA"  => "General Affairs",
    "ME"  => "Manufacturing Engineering",
    "PR"  => "Production",
    "PU"  => "Purchasing",
    "QA"  => "Quality Assurance",
    "SL"  => "Sales",
    "WH"  => "Warehouse",
    "IMS" => "Integrated Management Systems",
    "IT"  => "Information Technology"
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Declined Assets</title>
<link href="vendor/fontawesome-free/css/all.min.css" rel="stylesheet">
<link href="css/sb-admin-2.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css?family=Nunito:200,300,400,600,700,800,900" rel="stylesheet">

<style>
.table td, .table th { vertical-align: middle; font-size: 0.85rem; }
.header { text-align:center; margin-bottom:15px; }
.status-cell {
    display: flex;
    align-items: center;
    gap: 0.4rem;
    padding: 0.5rem;
    border-radius: 5px;
    font-weight: 600;
}
.status-declined {
    background: #f8d7da;
    color: #721c24;
    border: 1px solid #f5c6cb;
}
.status-icon { font-size: 1.1rem; }
.btn-edit {
    background-color: #4e73df;
    color: white;
    border: none;
    padding: 0.4rem 0.8rem;
    border-radius: 4px;
    cursor: pointer;
    font-size: 0.85rem;
}
.btn-edit:hover {
    background-color: #2e59d9;
}
.modal-header {
    background-color: #4e73df;
    color: white;
}
.form-label {
    font-weight: 600;
    margin-bottom: 0.3rem;
}
.read-only-field {
    background-color: #e9ecef;
    cursor: not-allowed;
}
.text-uppercase {
    text-transform: uppercase;
}
</style>
</head>

<body id="page-top">
<div id="wrapper">

<?php include 'sidebar.php'; ?>

<div id="content-wrapper" class="d-flex flex-column">
<div id="content">

<main class="content">
<div class="container-fluid">

<div class="header">
    <h2>Declined Assets</h2>
</div>

<?php if (isset($_SESSION['success'])): ?>
<div class="alert alert-success alert-dismissible fade show" role="alert">
    <i class="fas fa-check-circle"></i> <?= htmlspecialchars($_SESSION['success']) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php unset($_SESSION['success']); endif; ?>

<?php if (isset($_SESSION['error'])): ?>
<div class="alert alert-danger alert-dismissible fade show" role="alert">
    <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($_SESSION['error']) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php unset($_SESSION['error']); endif; ?>

<div class="card shadow-sm mb-4">
<div class="card-body">

<?php if (empty($declinedAssets)): ?>
    <p class="text-center fw-bold">No declined assets found</p>
<?php else: ?>

<div class="table-responsive">
<table class="table table-bordered table-sm">
<thead class="thead-light">
<tr>
    <th>FAR No.</th>
    <th>Date</th>
    <th>Supplier</th>
    <th>Description</th>
    <th>Quantity</th>
    <th>Unit Price</th>
    <th>Amount</th>
    <th>Department</th>
    <th>Location</th>
    <th>Status</th>
    <th>Action</th>
</tr>
</thead>
<tbody>

<?php foreach ($declinedAssets as $row): ?>
<tr>
    <td><?= strtoupper(htmlspecialchars($row['far_no'])) ?></td>
    <td><?= strtoupper(htmlspecialchars($row['date'])) ?></td>
    <td><?= strtoupper(htmlspecialchars($row['supplier_name'])) ?></td>
    <td><?= strtoupper(htmlspecialchars($row['description'])) ?></td>
    <td><?= htmlspecialchars($row['quantity']) ?></td>
    <td>
        <?php if ($row['currency'] == 'peso'): ?>
            ₱<?= number_format($row['unit_price'], 2) ?>
        <?php elseif ($row['currency'] == 'usd'): ?>
            $<?= number_format($row['unit_price'], 2) ?>
        <?php elseif ($row['currency'] == 'jpy'): ?>
            ¥<?= number_format($row['unit_price'], 2) ?>
        <?php endif; ?>
    </td>
    <td>
        <?php if ($row['currency'] == 'peso'): ?>
            ₱<?= number_format($row['amount'], 2) ?>
        <?php elseif ($row['currency'] == 'usd'): ?>
            $<?= number_format($row['amount'], 2) ?>
        <?php elseif ($row['currency'] == 'jpy'): ?>
            ¥<?= number_format($row['amount'], 2) ?>
        <?php endif; ?>
    </td>
    <td><?= strtoupper(htmlspecialchars($departmentMap[trim($row['item_department'])] ?? 'Unknown')) ?></td>
    <td><?= strtoupper(htmlspecialchars($row['location'])) ?></td>
    <td>
        <div class="status-cell status-declined">
            <span class="status-icon">✕</span> DECLINED
        </div>
    </td>
    <td>
        <button class="btn-edit" onclick="openEditModal(<?= htmlspecialchars(json_encode($row)) ?>)">
            <i class="fas fa-edit"></i> Edit
        </button>
    </td>
</tr>
<?php endforeach; ?>

</tbody>
</table>
</div>

<!-- Pagination -->
<nav>
<ul class="pagination justify-content-center">

<?php if ($page > 1): ?>
<li class="page-item">
    <a class="page-link" href="?page=<?= $page - 1 ?>">Previous</a>
</li>
<?php endif; ?>

<?php for ($i = 1; $i <= $total_pages; $i++): ?>
<li class="page-item <?= ($i == $page) ? 'active' : '' ?>">
    <a class="page-link" href="?page=<?= $i ?>"><?= $i ?></a>
</li>
<?php endfor; ?>

<?php if ($page < $total_pages): ?>
<li class="page-item">
    <a class="page-link" href="?page=<?= $page + 1 ?>">Next</a>
</li>
<?php endif; ?>

</ul>
</nav>

<?php endif; ?>

</div>
</div>

</div>
</main>
</div>

<footer class="sticky-footer bg-white py-2">
<div class="container my-auto">
<div class="text-center text-muted small">Copyright &copy; AIMS V1</div>
</div>
</footer>

</div>
</div>

<!-- Edit Modal -->
<div class="modal fade" id="editModal" tabindex="-1" aria-labelledby="editModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-xl">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="editModalLabel">Edit & Re-submit Declined Asset</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form id="editForm" method="POST" action="resubmit_far.php">
        <div class="modal-body">
          <input type="hidden" name="far_id" id="edit_far_id">
          <input type="hidden" name="item_id" id="edit_item_id">
          
          <div class="row mb-3">
            <div class="col-md-4">
              <label class="form-label">FAR No.</label>
              <input type="text" class="form-control read-only-field text-uppercase" id="edit_far_no" readonly>
            </div>
            <div class="col-md-4">
              <label class="form-label">Date</label>
              <input type="date" class="form-control" name="date" id="edit_date" required>
            </div>
            <div class="col-md-4">
              <label class="form-label">Delivery Date</label>
              <input type="date" class="form-control" name="delivery_date" id="edit_delivery_date">
            </div>
          </div>

          <div class="row mb-3">
            <div class="col-md-6">
              <label class="form-label">Supplier Name</label>
              <input type="text" class="form-control text-uppercase" name="supplier_name" id="edit_supplier_name" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">Courier</label>
              <input type="text" class="form-control text-uppercase" name="courier" id="edit_courier">
            </div>
          </div>

          <div class="row mb-3">
            <div class="col-md-4">
              <label class="form-label">Transfer To</label>
              <input type="text" class="form-control text-uppercase" name="transfer_to" id="edit_transfer_to">
            </div>
            <div class="col-md-4">
              <label class="form-label">Terms</label>
              <input type="text" class="form-control text-uppercase" name="terms" id="edit_terms">
            </div>
            <div class="col-md-4">
              <label class="form-label">Mode</label>
              <input type="text" class="form-control text-uppercase" name="mode" id="edit_mode">
            </div>
          </div>

          <div class="row mb-3">
            <div class="col-md-6">
              <label class="form-label">Place of Delivery (Read-only)</label>
              <input type="text" class="form-control read-only-field text-uppercase" name="place_delivery" id="edit_place_delivery" readonly>
            </div>
            <div class="col-md-6">
              <label class="form-label">Others</label>
              <input type="text" class="form-control text-uppercase" name="others" id="edit_others">
            </div>
          </div>

          <hr>
          <h6 class="mb-3">Item Details</h6>

          <div class="row mb-3">
            <div class="col-md-6">
              <label class="form-label">Item Code</label>
              <input type="text" class="form-control text-uppercase" name="item_code" id="edit_item_code">
            </div>
            <div class="col-md-6">
              <label class="form-label">Description</label>
              <input type="text" class="form-control text-uppercase" name="description" id="edit_description" required>
            </div>
          </div>

          <div class="row mb-3">
            <div class="col-md-6">
              <label class="form-label">Asset Category (Read-only)</label>
              <input type="text" class="form-control read-only-field text-uppercase" name="asset_category" id="edit_asset_category" readonly>
            </div>
            <div class="col-md-6">
              <label class="form-label">Category (Read-only)</label>
              <input type="text" class="form-control read-only-field text-uppercase" name="category" id="edit_category" readonly>
            </div>
          </div>

          <div class="row mb-3">
            <div class="col-md-4">
              <label class="form-label">Location (Read-only)</label>
              <input type="text" class="form-control read-only-field text-uppercase" name="location" id="edit_location" readonly>
            </div>
            <div class="col-md-4">
              <label class="form-label">Department (Read-only)</label>
              <input type="text" class="form-control read-only-field text-uppercase" id="edit_department_display" readonly>
              <input type="hidden" name="item_department" id="edit_item_department">
            </div>
            <div class="col-md-4">
              <label class="form-label">Currency</label>
              <select class="form-control" name="currency" id="edit_currency" required>
                <option value="peso">Peso (₱)</option>
                <option value="usd">USD ($)</option>
                <option value="jpy">JPY (¥)</option>
              </select>
            </div>
          </div>

          <div class="row mb-3">
            <div class="col-md-4">
              <label class="form-label">Quantity</label>
              <input type="number" class="form-control" name="quantity" id="edit_quantity" min="1" required oninput="calculateAmount()">
            </div>
            <div class="col-md-4">
              <label class="form-label">Unit Price</label>
              <input type="number" class="form-control" name="unit_price" id="edit_unit_price" step="0.01" min="0" required oninput="calculateAmount()">
            </div>
            <div class="col-md-4">
              <label class="form-label">Amount (Auto-calculated)</label>
              <input type="number" class="form-control read-only-field" name="amount" id="edit_amount" step="0.01" readonly>
            </div>
          </div>

          <div class="row mb-3">
            <div class="col-md-12">
              <label class="form-label">Price USD</label>
              <input type="text" class="form-control text-uppercase" name="price_usd" id="edit_price_usd">
            </div>
          </div>

          <div class="row mb-3">
            <div class="col-md-12">
              <label class="form-label">Remarks</label>
              <textarea class="form-control text-uppercase" name="far_remarks" id="edit_far_remarks" rows="3"></textarea>
            </div>
          </div>

        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-primary">Re-submit</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
const departmentMap = <?= json_encode($departmentMap) ?>;

function calculateAmount() {
    const quantity = parseFloat(document.getElementById('edit_quantity').value) || 0;
    const unitPrice = parseFloat(document.getElementById('edit_unit_price').value) || 0;
    const amount = quantity * unitPrice;
    document.getElementById('edit_amount').value = amount.toFixed(2);
}

function openEditModal(data) {
    document.getElementById('edit_far_id').value = data.far_id;
    document.getElementById('edit_item_id').value = data.item_id;
    document.getElementById('edit_far_no').value = data.far_no.toUpperCase();
    document.getElementById('edit_date').value = data.date;
    document.getElementById('edit_delivery_date').value = data.delivery_date || '';
    document.getElementById('edit_supplier_name').value = data.supplier_name || '';
    document.getElementById('edit_courier').value = data.courier || '';
    document.getElementById('edit_transfer_to').value = data.transfer_to || '';
    document.getElementById('edit_terms').value = data.terms || '';
    document.getElementById('edit_mode').value = data.mode || '';
    document.getElementById('edit_place_delivery').value = data.place_delivery || '';
    document.getElementById('edit_others').value = data.others || '';
    
    // Item details
    document.getElementById('edit_item_code').value = data.item_code || '';
    document.getElementById('edit_description').value = data.description || '';
    document.getElementById('edit_asset_category').value = data.asset_category || '';
    document.getElementById('edit_category').value = data.category || '';
    document.getElementById('edit_location').value = data.location || '';
    document.getElementById('edit_item_department').value = data.item_department || '';
    document.getElementById('edit_department_display').value = departmentMap[data.item_department?.trim()] || 'Unknown';
    document.getElementById('edit_currency').value = data.currency || 'peso';
    document.getElementById('edit_quantity').value = data.quantity || '';
    document.getElementById('edit_unit_price').value = data.unit_price || '';
    document.getElementById('edit_amount').value = data.amount || '';
    document.getElementById('edit_price_usd').value = data.price_usd || '';
    document.getElementById('edit_far_remarks').value = data.far_remarks || '';
    
    const modal = new bootstrap.Modal(document.getElementById('editModal'));
    modal.show();
}
</script>
</body>
</html>