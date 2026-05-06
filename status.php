<?php
session_start();
date_default_timezone_set('Asia/Manila');

// ---------------- SESSION CHECK ----------------
if (
    !isset($_SESSION['LoginID']) ||
    !isset($_SESSION['what_system']) ||
    $_SESSION['what_system'] !== 'TRACKSYNC'
) {
    header('Location: login.php');
    exit;
}

if (!isset($_SESSION['user_name'])) {
    $_SESSION['user_name'] = 'Unknown';
}

// ---------------- DB CONNECTION ----------------
include 'db_conn.php'; // provides $pdoAsset

// ---------------- APPROVERS ----------------
require_once 'approvers_helper.php';

$currentUser    = $_SESSION['user_name'];
$currentLoginID = $_SESSION['LoginID'] ?? '';
$userRole       = getUserApproverRole($pdoAsset, $currentLoginID);

// ---------------- PAGINATION ----------------
$limit = 10;
$page  = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$start = ($page - 1) * $limit;

// ---------------- WHERE CLAUSE ----------------
if ($userRole === 'grace') {
    $whereClause = "
        status = 'Pending'
        AND (forward_to IS NULL OR forward_to = '' OR forward_to = 'grace')
    ";
    $params = [];
} elseif ($userRole) {
    $whereClause = "status = 'Pending' AND forward_to = :forward_to";
    $params = ['forward_to' => $userRole];
} else {
    $whereClause = "status = 'Pending'";
    $params = [];
}

// ---------------- COUNT TOTAL ----------------
$countSql = "SELECT COUNT(*) FROM asset_transfers WHERE $whereClause";
$countStmt = $pdoAsset->prepare($countSql);
$countStmt->execute($params);
$totalRows  = $countStmt->fetchColumn();
$totalPages = ceil($totalRows / $limit);

// ---------------- FETCH ASSET TRANSFERS ----------------
$sql = "
    SELECT *
    FROM asset_transfers
    WHERE $whereClause
    ORDER BY transfer_date DESC
    LIMIT :start, :limit
";

$stmt = $pdoAsset->prepare($sql);

foreach ($params as $key => $val) {
    $stmt->bindValue(":$key", $val);
}

$stmt->bindValue(':start', $start, PDO::PARAM_INT);
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);

$stmt->execute();
$result = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>FAT Approval</title>
<link href="vendor/fontawesome-free/css/all.min.css" rel="stylesheet">
<link href="css/sb-admin-2.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css?family=Nunito:200,300,400,600,700,800,900" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<style>
.table td, .table th { vertical-align: middle; font-size: 0.85rem; }
.btn-approve { font-size: 0.75rem; padding: 0.25rem 0.6rem; margin-bottom:3px; }
.header { text-align:center; margin-bottom:15px; }
.alert-msg { text-align: center; color: green; font-weight: bold; }
</style>
</head>
<body id="page-top">
<div id="wrapper">
<?php include 'sidebar.php'; ?>

<div class="container-fluid">
    <div class="header"><h2>FIXED ASSET TRANSFER APPROVAL</h2></div>

    <?php if(isset($_SESSION['msg'])): ?>
        <div class="alert-msg"><?= $_SESSION['msg']; unset($_SESSION['msg']); ?></div>
    <?php endif; ?>

    <div class="card shadow-sm mb-4">
        <div class="card-body">
        <?php if(count($result) === 0): ?>
            <p class="text-center fw-bold text-muted">No FATs waiting for your approval.</p>
        <?php else: ?>
        <div class="table-responsive">
        <table class="table table-bordered table-sm">
            <thead>
                <tr>
                    <th>Preview</th>
                    <th>Transfer Date</th>
                    <th>From</th>
                    <th>To</th>
                    <th>Asset Tags</th>
                    <th>Status</th>
                    <th>Your Approval</th>
                </tr>
            </thead>
            <tbody>
<?php foreach ($result as $fat): ?>
<tr>
    <td>
        <button type="button" class="btn btn-secondary btn-approve preview-btn" 
            data-batch-id="<?= htmlspecialchars($fat['batch_id']) ?>" 
            data-bs-toggle="modal" 
            data-bs-target="#fatPreviewModal">
            <i class="fas fa-eye"></i>
        </button>
    </td>
    <td><?= htmlspecialchars($fat['transfer_date']) ?></td>
    <td><?= htmlspecialchars(strtoupper($fat['transfer_from'])) ?></td>
    <td><?= htmlspecialchars(strtoupper(trim($fat['transfer_to']))) ?></td>
    <td><?= htmlspecialchars($fat['asset_tag_transfer']) ?></td>
    <td><?= htmlspecialchars($fat['status']) ?></td>
    <td>
    <?php if($userRole): ?>
        <form method="POST" action="status_update_logic.php">
            <input type="hidden" name="id" value="<?= $fat['id'] ?>">
            <input type="hidden" name="approver" value="<?= $userRole ?>">
            <input type="hidden" name="action" value="">
            <button type="button" class="btn btn-success btn-approve approve-btn">
                <i class="fas fa-check"></i>
            </button>
            <button type="button" class="btn btn-danger btn-approve decline-btn">
                <i class="fas fa-times"></i>
            </button>
        </form>
    <?php else: ?>
        <span class="text-muted">No actions available</span>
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

<!-- FAT Preview Modal -->
<div class="modal fade" id="fatPreviewModal" tabindex="-1">
  <div class="modal-dialog modal-xl">
    <div class="modal-content">
      <div class="modal-header bg-primary text-white">
        <h5 class="modal-title"><i class="fas fa-file-invoice"></i> FAT Preview</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body" style="max-height:85vh; overflow-y:auto; padding:0;">
        
        <!-- FAT Document Section -->
        <div style="padding:1.5rem; background:#f8f9fa; border-bottom:2px solid #dee2e6;">
          <h6 class="mb-3"><i class="fas fa-file-alt text-primary"></i> FAT Document</h6>
          <div style="background:white; border:1px solid #ddd; border-radius:8px; overflow:hidden; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
            <iframe id="fatPreviewFrame" style="width:100%; height:600px; border:none; display:block;"></iframe>
          </div>
          <div class="text-center mt-2">
            <small class="text-muted"><i class="fas fa-info-circle"></i> Scroll within the document to view all pages</small>
          </div>
        </div>

        <!-- Attachments Section -->
        <div id="fatAttachmentsSection" style="padding:1.5rem; display:none; background:#ffffff;">
          
          <!-- Images Subsection -->
          <div id="imagesSection" style="display:none; margin-bottom:2rem;">
            <h6 class="mb-3"><i class="fas fa-images text-success"></i> Attached Images</h6>
            <div id="imageGallery" class="row g-3"></div>
          </div>

          <!-- PDFs Subsection -->
          <div id="pdfsSection" style="display:none; margin-bottom:1rem;">
            <h6 class="mb-3"><i class="fas fa-file-pdf text-danger"></i> Additional PDF Files</h6>
            <div id="pdfList" class="d-flex flex-column gap-2"></div>
          </div>

          <!-- No Attachments Message -->
          <div id="noAttachments" style="display:none;">
            <div class="alert alert-info text-center">
              <i class="fas fa-info-circle"></i> No additional attachments found for this FAT.
            </div>
          </div>
        </div>

      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
          <i class="fas fa-times"></i> Close
        </button>
      </div>
    </div>
  </div>
</div>

<!-- Image Lightbox Modal -->
<div class="modal fade" id="imageLightboxModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content bg-dark">
      <div class="modal-header border-0">
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body text-center p-0">
        <img id="lightboxImage" src="" style="max-width:100%; max-height:80vh; object-fit:contain;">
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
// Preview button handler
document.querySelectorAll('.preview-btn').forEach(btn => {
    btn.addEventListener('click', () => {
        const batchId = btn.dataset.batchId;
        
        // Load FAT document
        document.getElementById('fatPreviewFrame').src = `fat_preview.php?batch_id=${batchId}`;

        // Reset attachments sections
        const attachmentsSection = document.getElementById('fatAttachmentsSection');
        const imagesSection = document.getElementById('imagesSection');
        const pdfsSection = document.getElementById('pdfsSection');
        const noAttachments = document.getElementById('noAttachments');
        const imageGallery = document.getElementById('imageGallery');
        const pdfList = document.getElementById('pdfList');

        // Hide all sections initially
        imagesSection.style.display = 'none';
        pdfsSection.style.display = 'none';
        noAttachments.style.display = 'none';
        imageGallery.innerHTML = '';
        pdfList.innerHTML = '';

        // Fetch attachments
        fetch(`get_attachments.php?batch_id=${batchId}`)
            .then(r => r.json())
            .then(data => {
                let hasAttachments = false;

            // Handle Images
            if (data.images && data.images.length > 0) {
                console.log('Images found:', data.images);
                hasAttachments = true;
                imagesSection.style.display = 'block';

                data.images.forEach((file, index) => {
                    console.log('Creating image element for:', file);
                    const col = document.createElement('div');
                    col.className = 'col-md-4 col-sm-6';
                    
                    const imgWrapper = document.createElement('div');
                    imgWrapper.className = 'position-relative';
                    
                    const img = document.createElement('img');
                    img.src = `attached_fat/${file}`;
                    img.className = 'image-thumbnail w-100 border';
                    img.style.height = '200px';
                    img.style.objectFit = 'cover';
                    img.alt = `Attachment ${index + 1}`;
                    img.onclick = () => openLightbox(`attached_fat/${file}`);
                    
                    // Debug: Log when image loads or fails
                    img.onload = function() {
                        console.log('✓ Image loaded successfully:', file);
                    };
                    
                    img.onerror = function() {
                        console.error('✗ Failed to load image:', file);
                        console.error('Full path attempted:', this.src);
                        this.style.border = '3px solid red';
                        this.alt = 'Image failed to load: ' + file;
                        // Try to show the filename
                        const errorMsg = document.createElement('div');
                        errorMsg.className = 'text-danger small mt-1';
                        errorMsg.innerHTML = `<i class="fas fa-exclamation-triangle"></i> Failed: ${file}`;
                        this.parentElement.appendChild(errorMsg);
                    };
                    
                    const caption = document.createElement('div');
                    caption.className = 'text-center mt-2';
                    caption.innerHTML = `<small class="text-muted"><i class="fas fa-image"></i> ${file}</small>`;
                    
                    imgWrapper.appendChild(img);
                    col.appendChild(imgWrapper);
                    col.appendChild(caption);
                    imageGallery.appendChild(col);
                });
            } else {
                console.log('No images found');
            }

                // Handle PDFs
                if (data.pdfs && data.pdfs.length > 0) {
                    hasAttachments = true;
                    pdfsSection.style.display = 'block';

                    data.pdfs.forEach((file, index) => {
                        const pdfItem = document.createElement('div');
                        pdfItem.className = 'pdf-item';
                        
                        pdfItem.innerHTML = `
                            <i class="fas fa-file-pdf text-danger me-3" style="font-size:1.5rem;"></i>
                            <div class="flex-grow-1">
                                <strong>PDF Document ${index + 1}</strong>
                                <br>
                                <small class="text-muted">${file}</small>
                            </div>
                            <a href="attached_fat/${file}" target="_blank" class="btn btn-sm btn-primary">
                                <i class="fas fa-external-link-alt"></i> View PDF
                            </a>
                        `;
                        
                        pdfList.appendChild(pdfItem);
                    });
                }

                // Show appropriate section
                if (hasAttachments) {
                    attachmentsSection.style.display = 'block';
                } else {
                    attachmentsSection.style.display = 'block';
                    noAttachments.style.display = 'block';
                }
            })
            .catch(err => {
                console.error('Error fetching attachments:', err);
                attachmentsSection.style.display = 'block';
                noAttachments.style.display = 'block';
                noAttachments.innerHTML = '<div class="alert alert-warning text-center"><i class="fas fa-exclamation-triangle"></i> Failed to load attachments.</div>';
            });
    });
});

// Image lightbox function
function openLightbox(imageSrc) {
    document.getElementById('lightboxImage').src = imageSrc;
    const lightboxModal = new bootstrap.Modal(document.getElementById('imageLightboxModal'));
    lightboxModal.show();
}

// APPROVE BUTTONS
document.querySelectorAll('.approve-btn').forEach(btn => {
    btn.addEventListener('click', e => {
        e.preventDefault();
        const form = btn.closest('form');
        const nextApproverCode = <?= json_encode(getNextApprover($pdoAsset, $userRole, 'FAT')['approver_code'] ?? null) ?>;

        Swal.fire({
            title: 'Approval Confirmation',
            text: nextApproverCode
                ? 'Do you want to forward this FAT to next Top Management?'
                : 'This will approve the FAT. Proceed?',
            icon: 'question',
            showCancelButton: true,
            showDenyButton: !!nextApproverCode,
            confirmButtonText: nextApproverCode ? 'Forward' : 'Yes, approve',
            denyButtonText: 'Approve directly'
        }).then(result => {
            if(result.isConfirmed || result.isDenied){
                const actionValue = result.isConfirmed ? 'approve_forward' : 'approve_stop';

                Swal.fire({
                    title: 'Are you sure?',
                    text: result.isConfirmed
                        ? 'This will forward the FAT to next Top Management.'
                        : 'This will approve the FAT directly.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Yes, proceed',
                    cancelButtonText: 'Cancel'
                }).then(secondResult => {
                    if(secondResult.isConfirmed){
                        form.querySelector('input[name="action"]').value = actionValue;
                        form.submit();
                    }
                });
            }
        });
    });
});

// DECLINE BUTTONS
document.querySelectorAll('.decline-btn').forEach(btn => {
    btn.addEventListener('click', e => {
        e.preventDefault();
        const form = btn.closest('form');

        Swal.fire({
            title: 'Decline Confirmation',
            text: 'Are you sure you want to decline this FAT? This action cannot be undone.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Yes, decline',
            cancelButtonText: 'Cancel'
        }).then(result => {
            if(result.isConfirmed){
                Swal.fire({
                    title: 'Final Confirmation',
                    text: 'Once declined, all related asset statuses will be marked as DECLINED.',
                    icon: 'error',
                    showCancelButton: true,
                    confirmButtonText: 'Yes, decline FAT',
                    cancelButtonText: 'Cancel'
                }).then(finalResult => {
                    if(finalResult.isConfirmed){
                        form.querySelector('input[name="action"]').value = 'decline';
                        form.submit();
                    }
                });
            }
        });
    });
});
</script>
</body>
</html>