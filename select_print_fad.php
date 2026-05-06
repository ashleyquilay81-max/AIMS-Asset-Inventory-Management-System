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

// --- DB connection (PDO) ---
include 'db_conn.php'; // provides $pdoAsset

// --- Fetch last 10 approved FADs ---
$stmt = $pdoAsset->prepare("
    SELECT disposal_batch_id, fad_no, asset_tag, disposal_date, description, pdf_file
    FROM disposal 
    WHERE status = 'Approved' 
    GROUP BY disposal_batch_id
    ORDER BY id DESC 
    LIMIT 10
");
$stmt->execute();
$recent_fads = $stmt->fetchAll(PDO::FETCH_ASSOC);

// --- Fetch all approved FADs for datalist ---
$stmt = $pdoAsset->prepare("
    SELECT disposal_batch_id, fad_no, description 
    FROM disposal 
    WHERE status = 'Approved' 
    GROUP BY disposal_batch_id
    ORDER BY id DESC
");
$stmt->execute();
$all_fads = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Select FAD to Print</title>

<link href="vendor/fontawesome-free/css/all.min.css" rel="stylesheet">
<link href="css/sb-admin-2.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<link href="https://fonts.googleapis.com/css?family=Nunito:200,300,400,600,700,800,900" rel="stylesheet">

<style>
.table td, .table th { vertical-align: middle; }
.header { text-align:center; margin-bottom:15px; }

.pdf-badge {
    background:#28a745;
    color:white;
    padding:2px 8px;
    border-radius:12px;
    font-size:.75rem;
    margin-left:5px;
}
</style>
</head>

<body id="page-top">
<div id="wrapper">
<?php include 'sidebar.php'; ?>

<div class="container-fluid">

<div class="header">
    <h2>Select FAD to Print</h2>
</div>

<div class="card shadow-sm mb-4">
<div class="card-body">

<form id="searchForm" class="mb-3">
    <div class="input-group">
        <input list="fadList" class="form-control" id="searchFad"
            placeholder="Search FAD by FAD No or description...">
        <datalist id="fadList">
            <?php foreach($all_fads as $fadItem): ?>
                <option value="<?= htmlspecialchars($fadItem['fad_no']) ?>">
                    <?= htmlspecialchars($fadItem['description']) ?>
                </option>
            <?php endforeach; ?>
        </datalist>
        <button class="btn btn-primary">Go</button>
    </div>
</form>

<?php if(empty($recent_fads)): ?>
    <p class="text-center fw-bold">No approved FADs available.</p>
<?php else: ?>

<div class="table-responsive">
<table class="table table-bordered table-sm">
<thead>
<tr>
    <th>FAD No</th>
    <th>Disposal Date</th>
    <th>Description</th>
    <th>Action</th>
</tr>
</thead>

<tbody id="fadTableBody">
<?php foreach($recent_fads as $fad):

    $hasPdf = false;
    $pdfPath = '';

    if (!empty($fad['pdf_file'])) {
        $pdfPath = 'attached_pdf_fad/' . basename($fad['pdf_file']);
        $hasPdf = file_exists($pdfPath);
    }
?>

<tr>
<td>
    <?= strtoupper(htmlspecialchars($fad['fad_no'])) ?>
    <?php if($hasPdf): ?>
        <span class="pdf-badge"><i class="fas fa-file-pdf"></i> PDF</span>
    <?php endif; ?>
</td>

<td><?= strtoupper(htmlspecialchars($fad['disposal_date'])) ?></td>
<td><?= strtoupper(htmlspecialchars($fad['description'])) ?></td>

<td>
    <button class="btn btn-primary btn-sm"
        onclick="printFAD(
            '<?= urlencode($fad['disposal_batch_id']) ?>',
            '<?= strtoupper(htmlspecialchars($fad['fad_no'])) ?>',
            '<?= strtoupper(htmlspecialchars($fad['asset_tag'])) ?>'
        )">
        <i class="fas fa-print"></i> Print
    </button>

    <?php if($hasPdf): ?>
        <button class="btn btn-success btn-sm"
            onclick="previewPdf('<?= htmlspecialchars($pdfPath) ?>')">
            <i class="fas fa-eye"></i> Preview
        </button>
    <?php endif; ?>
</td>
</tr>

<?php endforeach; ?>
</tbody>
</table>
</div>

<?php endif; ?>

</div>
</div>

</div>
</div>

<!-- PDF Preview Modal -->
<div class="modal fade" id="pdfPreviewModal" tabindex="-1">
<div class="modal-dialog modal-lg">
<div class="modal-content">

<div class="modal-header">
<h5 class="modal-title">PDF Preview</h5>
<button class="btn-close" data-bs-dismiss="modal"></button>
</div>

<div class="modal-body">
<iframe id="pdfPreview" width="100%" height="500"></iframe>
</div>

<div class="modal-footer">
<button class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
<button class="btn btn-primary" id="printPdfButton">Print PDF</button>
</div>

</div>
</div>
</div>

<!-- PRINT CONFIRM MODAL -->
<div class="modal fade" id="printConfirmModal" tabindex="-1">
<div class="modal-dialog modal-dialog-centered">
<div class="modal-content">

<div class="modal-header bg-primary text-white">
<h5 class="modal-title">
<i class="fas fa-print"></i> Confirm Print
</h5>
</div>

<div class="modal-body text-center">

<p class="mb-2">You are about to print:</p>

<h6 class="text-muted mb-1">FAD No</h6>
<h5 class="text-primary fw-bold" id="confirmFadNo"></h5>

<h6 class="text-muted mt-2 mb-1">Asset Tag</h6>
<h5 class="text-primary fw-bold" id="confirmAssetTag"></h5>

<p class="text-muted small mt-3">Please verify before proceeding.</p>

</div>

<div class="modal-footer">
<button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
<a id="confirmPrintBtn" class="btn btn-primary" target="_blank">
Yes, Print
</a>
</div>

</div>
</div>
</div>

<script>
// SEARCH FILTER
document.getElementById('searchForm').addEventListener('submit', function(e){
    e.preventDefault();
    let val = document.getElementById('searchFad').value.toLowerCase();
    let rows = document.querySelectorAll('#fadTableBody tr');
    let found = false;

    rows.forEach(row=>{
        let fad = row.cells[0].innerText.toLowerCase();
        let desc = row.cells[2].innerText.toLowerCase();
        row.style.display = (fad.includes(val) || desc.includes(val)) ? '' : 'none';
        if(fad.includes(val) || desc.includes(val)) found = true;
    });

    if(!found) alert('No FAD found.');
});

// CONFIRM PRINT MODAL
function printFAD(batchId, fadNo, assetTag) {

    document.getElementById('confirmFadNo').innerText = fadNo;
    document.getElementById('confirmAssetTag').innerText = assetTag;

    document.getElementById('confirmPrintBtn').href =
        'disposal_print.php?batch_id=' + batchId;

    new bootstrap.Modal(
        document.getElementById('printConfirmModal')
    ).show();
}

// PDF PREVIEW
function previewPdf(pdfPath) {
    document.getElementById('pdfPreview').src = pdfPath;

    new bootstrap.Modal(
        document.getElementById('pdfPreviewModal')
    ).show();

    document.getElementById('printPdfButton').onclick = function() {
        let w = window.open(pdfPath, '_blank');
        if (w) {
            w.onload = () => w.print();
        }
    };
}
</script>

</body>
</html>
