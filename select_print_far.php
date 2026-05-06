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

// recent FARs for table
$stmt = $pdoAsset->prepare("
    SELECT fr.id, fr.far_no, fr.date, fr.supplier_name,
           GROUP_CONCAT(fi.asset_tag ORDER BY fi.asset_tag SEPARATOR ', ') AS asset_tags
    FROM far_requests fr
    LEFT JOIN far_items fi ON fi.far_id = fr.id
    WHERE fr.status = 'Approved'
    GROUP BY fr.id
    ORDER BY fr.id DESC
    LIMIT 5
");
$stmt->execute();
$recent_fars = $stmt->fetchAll(PDO::FETCH_ASSOC);

// datalist (only FAR No + Supplier, no join)
$stmt = $pdoAsset->prepare("
    SELECT id, far_no, supplier_name
    FROM far_requests
    WHERE status = 'Approved'
    ORDER BY id DESC
");
$stmt->execute();
$all_fars = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Select FAR to Print</title>

<link href="vendor/fontawesome-free/css/all.min.css" rel="stylesheet">
<link href="css/sb-admin-2.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css?family=Nunito:200,300,400,600,700,800,900" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

<style>
.table td, .table th { vertical-align: middle; }
.header { text-align:center; margin-bottom:15px; }
.asset-box {
    max-height: 140px;
    overflow-y: auto;
    border: 1px dashed #ddd;
    padding: 6px;
    border-radius: 6px;
    font-size: 13px;
}
.attachment-item {
    display: flex;
    align-items: center;
    padding: 0.5rem;
    background: #f8f9fa;
    border: 1px solid #dee2e6;
    border-radius: 6px;
    margin-bottom: 0.5rem;
}
.attachment-item:hover {
    background: #e9ecef;
}
.no-attachments {
    color: #6c757d;
    font-style: italic;
    text-align: center;
    padding: 1rem;
}
.print-options {
    background: #f8f9fa;
    padding: 1rem;
    border-radius: 6px;
    margin-top: 1rem;
}
.checkbox-label {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    cursor: pointer;
}
</style>
</head>

<body id="page-top">
<div id="wrapper">

<?php include 'sidebar.php'; ?>

<div class="container-fluid">

<div class="header">
    <h2>Select FAR to Print</h2>
</div>

<div class="card shadow-sm mb-4">
<div class="card-body">

<form id="searchForm" class="mb-3">
    <div class="input-group">
        <input list="farList" class="form-control" id="searchFar"
            placeholder="Search FAR by FAR No or Supplier...">
        <datalist id="farList">
            <?php foreach($all_fars as $farItem): ?>
                <option value="<?= htmlspecialchars($farItem['far_no']) ?>">
                    <?= htmlspecialchars($farItem['supplier_name']) ?>
                </option>
            <?php endforeach; ?>
        </datalist>
        <button class="btn btn-primary">Go</button>
    </div>
</form>

<?php if(empty($recent_fars)): ?>
    <p class="text-center fw-bold">No approved FARs available.</p>
<?php else: ?>

<div class="table-responsive">
<table class="table table-bordered table-sm">
<thead>
<tr>
    <th>FAR No</th>
    <th>Date</th>
    <th>Supplier</th>
    <th>Action</th>
</tr>
</thead>

<tbody id="farTableBody">
<?php foreach($recent_fars as $far): ?>
<tr>
<td><?= htmlspecialchars($far['far_no']) ?></td>
<td><?= htmlspecialchars($far['date']) ?></td>
<td style="text-transform:uppercase;">
    <?= htmlspecialchars($far['supplier_name']) ?>
</td>
<td>
    <button class="btn btn-info btn-sm"
        onclick="confirmPrint(
            <?= $far['id'] ?>,
            '<?= htmlspecialchars($far['far_no']) ?>',
            '<?= htmlspecialchars($far['asset_tags']) ?>'
        )">
        <i class="fas fa-print"></i> Print FAR
    </button>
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

<!-- CONFIRM PRINT MODAL -->
<div class="modal fade" id="printConfirmModal" tabindex="-1">
<div class="modal-dialog modal-lg">
<div class="modal-content">

<div class="modal-header bg-primary text-white">
<h5 class="modal-title">
    <i class="fas fa-print"></i> Confirm Print
</h5>
<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
</div>

<div class="modal-body">

<div class="text-center mb-3">
    <p class="mb-1">You are about to print:</p>
    <h6 class="text-muted">FAR No</h6>
    <h5 class="text-primary fw-bold" id="confirmFarNo"></h5>
</div>

<div class="mb-3">
    <h6 class="text-muted">Asset Tags</h6>
    <div id="confirmAssetTags" class="asset-box"></div>
</div>

<div class="mb-3">
    <h6 class="text-muted mb-2">
        <i class="fas fa-paperclip"></i> Attached Files
    </h6>
    <div id="attachmentsList" style="max-height: 200px; overflow-y: auto;">
        <div class="text-center">
            <div class="spinner-border spinner-border-sm text-primary" role="status">
                <span class="visually-hidden">Loading...</span>
            </div>
            <p class="small text-muted mt-2">Loading attachments...</p>
        </div>
    </div>
</div>

<div class="print-options">
    <h6 class="mb-3">
        <i class="fas fa-cog"></i> Print Options
    </h6>
    <div class="form-check mb-2">
        <input class="form-check-input" type="checkbox" id="printFarDocument" checked>
        <label class="form-check-label" for="printFarDocument">
            <i class="fas fa-file-alt text-primary"></i> Print FAR Document
        </label>
    </div>
    <div class="form-check">
        <input class="form-check-input" type="checkbox" id="printAttachments" checked>
        <label class="form-check-label" for="printAttachments">
            <i class="fas fa-paperclip text-success"></i> Print All Attached PDFs
        </label>
    </div>
</div>

<p class="text-muted small mt-3 text-center">
    <i class="fas fa-info-circle"></i> Please verify before proceeding.
</p>

</div>

<div class="modal-footer">
<button class="btn btn-secondary" data-bs-dismiss="modal">
    <i class="fas fa-times"></i> Cancel
</button>
<button id="confirmPrintBtn" class="btn btn-primary" onclick="executePrint()">
    <i class="fas fa-print"></i> Print Selected
</button>
</div>

</div>
</div>
</div>

<script>
let currentFarId = null;
let attachedPdfs = [];

// SEARCH FILTER
document.getElementById('searchFar').addEventListener('input', function(){
    let val = this.value.toLowerCase();
    document.querySelectorAll('#farTableBody tr').forEach(row => {
        let far = row.cells[0].innerText.toLowerCase();
        let sup = row.cells[2].innerText.toLowerCase();
        row.style.display = (far.includes(val) || sup.includes(val)) ? '' : 'none';
    });
});

// CONFIRM PRINT MODAL
function confirmPrint(id, farNo, assetTags){
    currentFarId = id;
    
    document.getElementById('confirmFarNo').innerText = farNo;
    document.getElementById('confirmAssetTags').innerText =
        assetTags ? assetTags : 'No asset tags found';

    // Reset checkboxes
    document.getElementById('printFarDocument').checked = true;
    document.getElementById('printAttachments').checked = true;

    // Load attachments
    loadAttachments(id);

    new bootstrap.Modal(
        document.getElementById('printConfirmModal')
    ).show();
}

// LOAD ATTACHMENTS
function loadAttachments(farId) {
    const attachmentsList = document.getElementById('attachmentsList');
    attachmentsList.innerHTML = `
        <div class="text-center">
            <div class="spinner-border spinner-border-sm text-primary" role="status">
                <span class="visually-hidden">Loading...</span>
            </div>
            <p class="small text-muted mt-2">Loading attachments...</p>
        </div>
    `;

    fetch(`get_far_image.php?far_id=${farId}`)
        .then(r => r.json())
        .then(data => {
            attachmentsList.innerHTML = '';
            attachedPdfs = [];

            // Handle Images
            if (data.images && data.images.length > 0) {
                const imagesHeader = document.createElement('div');
                imagesHeader.className = 'mb-2';
                imagesHeader.innerHTML = '<strong class="text-muted small"><i class="fas fa-images"></i> Images (for reference only)</strong>';
                attachmentsList.appendChild(imagesHeader);

                data.images.forEach((file, index) => {
                    const item = document.createElement('div');
                    item.className = 'attachment-item';
                    item.innerHTML = `
                        <i class="fas fa-image text-info me-2"></i>
                        <div class="flex-grow-1">
                            <small>${file}</small>
                        </div>
                        <span class="badge bg-secondary">Image</span>
                    `;
                    attachmentsList.appendChild(item);
                });
            }

            // Handle PDFs
            if (data.pdfs && data.pdfs.length > 0) {
                attachedPdfs = data.pdfs;

                const pdfsHeader = document.createElement('div');
                pdfsHeader.className = 'mb-2 mt-3';
                pdfsHeader.innerHTML = '<strong class="text-muted small"><i class="fas fa-file-pdf"></i> PDF Attachments</strong>';
                attachmentsList.appendChild(pdfsHeader);

                data.pdfs.forEach((file, index) => {
                    const item = document.createElement('div');
                    item.className = 'attachment-item';
                    item.innerHTML = `
                        <i class="fas fa-file-pdf text-danger me-2"></i>
                        <div class="flex-grow-1">
                            <small>${file}</small>
                        </div>
                        <span class="badge bg-danger">PDF</span>
                    `;
                    attachmentsList.appendChild(item);
                });
            }

            // If no attachments
            if ((!data.images || data.images.length === 0) && (!data.pdfs || data.pdfs.length === 0)) {
                attachmentsList.innerHTML = `
                    <div class="no-attachments">
                        <i class="fas fa-inbox"></i> No attachments found
                    </div>
                `;
                document.getElementById('printAttachments').disabled = true;
                document.getElementById('printAttachments').checked = false;
            } else if (!data.pdfs || data.pdfs.length === 0) {
                // Only images, no PDFs to print
                document.getElementById('printAttachments').disabled = true;
                document.getElementById('printAttachments').checked = false;
            } else {
                document.getElementById('printAttachments').disabled = false;
            }
        })
        .catch(err => {
            console.error('Error loading attachments:', err);
            attachmentsList.innerHTML = `
                <div class="alert alert-warning mb-0">
                    <i class="fas fa-exclamation-triangle"></i> Failed to load attachments
                </div>
            `;
            document.getElementById('printAttachments').disabled = true;
            document.getElementById('printAttachments').checked = false;
        });
}

// EXECUTE PRINT
function executePrint() {
    const printFar = document.getElementById('printFarDocument').checked;
    const printAttachments = document.getElementById('printAttachments').checked;

    if (!printFar && !printAttachments) {
        alert('Please select at least one option to print.');
        return;
    }

    // Print FAR document
    if (printFar) {
        window.open(`print_far.php?id=${currentFarId}`, '_blank');
    }

    // Print attached PDFs
    if (printAttachments && attachedPdfs.length > 0) {
        // Small delay between opening windows to prevent popup blocking
        let delay = printFar ? 500 : 0;
        
        attachedPdfs.forEach((pdfFile, index) => {
            setTimeout(() => {
                window.open(`attached_pictures_far/${pdfFile}`, '_blank');
            }, delay + (index * 300));
        });
    }

    // Close modal after a brief delay
    setTimeout(() => {
        bootstrap.Modal.getInstance(
            document.getElementById('printConfirmModal')
        ).hide();
    }, 500);
}
</script>

</body>
</html>