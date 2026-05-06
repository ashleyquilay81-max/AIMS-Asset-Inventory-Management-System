<?php
session_start();
date_default_timezone_set('Asia/Manila');

if (
    !isset($_SESSION['LoginID']) || 
    !isset($_SESSION['what_system']) || 
    $_SESSION['what_system'] !== 'TRACKSYNC'
) {
    header('Location: login.php');
    exit;
}

// Ensure a username exists in session
if (!isset($_SESSION['user_name'])) {
    $_SESSION['user_name'] = 'Unknown';
}

// --- Include approvers helper ---
require_once 'approvers_helper.php';

// --- Include database connection (PDO) ---
include 'db_conn.php'; // makes $pdoAsset available

// --- Get current user's approver role ---
$currentUser = $_SESSION['user_name'];
$currentLoginID = $_SESSION['LoginID'] ?? '';
$userRole = getUserApproverRole($pdoAsset, $currentLoginID);

// --- Get all active approvers for reference ---
$allApprovers = getAllApprovers($pdoAsset);
$approverMap = [];
foreach ($allApprovers as $app) {
    $approverMap[$app['approver_code']] = $app['full_name'];
}

// --- Pagination ---
$limit = 10;
$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
$start = ($page - 1) * $limit;

// --- Determine WHERE clause using forward_to for turn-based approvals ---
if ($userRole === 'grace') {
    // Grace sees all pending requests that are either new or forwarded to her
    $whereClause = "status='Pending' AND (forward_to IS NULL OR forward_to='' OR forward_to='grace')";
    $params = [];
} elseif ($userRole) {
    // Other approvers see only requests forwarded to them
    $whereClause = "status='Pending' AND forward_to=:userRole";
    $params = ['userRole' => $userRole];
} else {
    $whereClause = "status='Pending'";
    $params = [];
}

// --- Count pages ---
$sqlTotal = "SELECT COUNT(*) AS total FROM far_requests WHERE $whereClause";
$stmtTotal = $pdoAsset->prepare($sqlTotal);
$stmtTotal->execute($params);
$total_row = $stmtTotal->fetch(PDO::FETCH_ASSOC);
$total_pages = ceil(($total_row['total'] ?? 0) / $limit);

// --- Fetch filtered FARs ---
$sqlFars = "SELECT * FROM far_requests WHERE $whereClause ORDER BY id DESC LIMIT :start, :limit";
$stmtFars = $pdoAsset->prepare($sqlFars);

// Bind pagination parameters as integers
foreach ($params as $key => $val) {
    $stmtFars->bindValue(":$key", $val);
}
$stmtFars->bindValue(':start', $start, PDO::PARAM_INT);
$stmtFars->bindValue(':limit', $limit, PDO::PARAM_INT);

$stmtFars->execute();
$result = $stmtFars->fetchAll(PDO::FETCH_ASSOC);

// --- Department reference ---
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
<title>FAR Approval</title>
<link href="vendor/fontawesome-free/css/all.min.css" rel="stylesheet">
<link href="css/sb-admin-2.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css?family=Nunito:200,300,400,600,700,800,900" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<style>
.table td, .table th { vertical-align: middle; font-size: 0.85rem; }
.btn-approve { font-size: 0.75rem; padding: 0.25rem 0.6rem; margin-bottom:3px; }
.header { text-align:center; margin-bottom:15px; }
.pagination { justify-content: center; }
.alert-msg { text-align: center; color: green; font-weight: bold; }
.status-cell { display:flex; align-items:center; gap:0.5rem; padding:0.5rem; border-radius:5px; font-weight:500; }
.status-approved { background-color:#d4edda; color:#155724; border:1px solid #c3e6cb; }
.status-declined { background-color:#f8d7da; color:#721c24; border:1px solid #f5c6cb; }

/* Modal Enhancements */
.image-thumbnail {
    cursor: pointer;
    transition: transform 0.2s;
    object-fit: cover;
    border-radius: 8px;
}
.image-thumbnail:hover {
    transform: scale(1.05);
    box-shadow: 0 4px 8px rgba(0,0,0,0.2);
}
.pdf-item {
    display: flex;
    align-items: center;
    padding: 0.75rem;
    background: #f8f9fa;
    border: 1px solid #dee2e6;
    border-radius: 6px;
    transition: background 0.2s;
}
.pdf-item:hover {
    background: #e9ecef;
}
.section-divider {
    border-top: 2px solid #dee2e6;
    margin: 1.5rem 0;
}
</style>
</head>
<body id="page-top">
<div id="wrapper">
<?php include 'sidebar.php'; ?>

<div class="container-fluid">
    <div class="header"><h2>FIXED ASSET REQUEST APPROVAL</h2></div>

    <?php if(isset($_SESSION['msg'])): ?>
        <div class="alert-msg"><?= $_SESSION['msg']; unset($_SESSION['msg']); ?></div>
    <?php endif; ?>

    <div class="card shadow-sm mb-4">
        <div class="card-body">
        <?php if(empty($result)): ?>
            <p class="text-center fw-bold text-muted">No FARs waiting for your approval.</p>
        <?php else: ?>
        <div class="table-responsive">
        <table class="table table-bordered table-sm">
            <thead>
                <tr>
                    <th>Preview</th>
                    <th>Date</th>
                    <th>Supplier</th>
                    <th>Department</th>
                    <th>Location</th>
                    <th>Your Approval</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach($result as $far): ?>
            <tr>
                <!-- Preview button -->
                <td>
                    <button type="button" class="btn btn-secondary btn-approve preview-btn" 
                        data-far-id="<?= htmlspecialchars($far['id']) ?>" 
                        data-bs-toggle="modal" 
                        data-bs-target="#farPreviewModal">
                        <i class="fas fa-eye"></i>
                    </button>
                </td>

                <td><?= htmlspecialchars($far['date']) ?></td>
                <td><?= htmlspecialchars(strtoupper($far['supplier_name'])) ?></td>
                <td><?= htmlspecialchars(strtoupper($departmentMap[trim($far['department'])] ?? 'Unknown')) ?></td>
                <td><?= htmlspecialchars(strtoupper($far['place_delivery'])) ?></td>
                <td>
                <?php if($userRole): ?>
                    <form method="POST" action="approval_far_update.php">
                        <input type="hidden" name="far_id" value="<?= htmlspecialchars($far['id']) ?>">
                        <input type="hidden" name="approver" value="<?= htmlspecialchars($userRole) ?>">
                        <input type="hidden" name="action" value="">

                        <button type="button" class="btn btn-success btn-approve approve-btn"><i class="fas fa-check"></i> Approve</button>
                        <button type="button" class="btn btn-danger btn-approve decline-btn"><i class="fas fa-times"></i> Decline</button>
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

<!-- ENHANCED MODAL -->
<div class="modal fade" id="farPreviewModal" tabindex="-1">
  <div class="modal-dialog modal-xl">
    <div class="modal-content">
      <div class="modal-header bg-primary text-white">
        <h5 class="modal-title"><i class="fas fa-file-invoice"></i> FAR Preview</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body" style="max-height:85vh; overflow-y:auto; padding:0;">
        
        <!-- FAR Document Section -->
        <div style="padding:1.5rem; background:#f8f9fa; border-bottom:2px solid #dee2e6;">
          <h6 class="mb-3"><i class="fas fa-file-alt text-primary"></i> FAR Document</h6>
          <div style="background:white; border:1px solid #ddd; border-radius:8px; overflow:hidden; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
            <iframe id="farPreviewFrame" style="width:100%; height:600px; border:none; display:block;"></iframe>
          </div>
          <div class="text-center mt-2">
            <small class="text-muted"><i class="fas fa-info-circle"></i> Scroll within the document to view all pages</small>
          </div>
        </div>

        <!-- Attachments Section -->
        <div id="farAttachmentsSection" style="padding:1.5rem; display:none; background:#ffffff;">
          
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
              <i class="fas fa-info-circle"></i> No additional attachments found for this FAR.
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
        const farId = btn.dataset.farId;
        
        // Load FAR document
        document.getElementById('farPreviewFrame').src = `print_far.php?id=${farId}`;

        // Reset attachments sections
        const attachmentsSection = document.getElementById('farAttachmentsSection');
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
        fetch(`get_far_image.php?far_id=${farId}`)
            .then(r => r.json())
            .then(data => {
                let hasAttachments = false;

                // Handle Images
                if (data.images && data.images.length > 0) {
                    hasAttachments = true;
                    imagesSection.style.display = 'block';

                    data.images.forEach((file, index) => {
                        const col = document.createElement('div');
                        col.className = 'col-md-4 col-sm-6';
                        
                        const imgWrapper = document.createElement('div');
                        imgWrapper.className = 'position-relative';
                        
                        const img = document.createElement('img');
                        img.src = `attached_pictures_far/${file}`;
                        img.className = 'image-thumbnail w-100 border';
                        img.style.height = '200px';
                        img.alt = `Attachment ${index + 1}`;
                        img.onclick = () => openLightbox(`attached_pictures_far/${file}`);
                        
                        const caption = document.createElement('div');
                        caption.className = 'text-center mt-2';
                        caption.innerHTML = `<small class="text-muted"><i class="fas fa-image"></i> Image ${index + 1}</small>`;
                        
                        imgWrapper.appendChild(img);
                        col.appendChild(imgWrapper);
                        col.appendChild(caption);
                        imageGallery.appendChild(col);
                    });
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
                            <a href="attached_pictures_far/${file}" target="_blank" class="btn btn-sm btn-primary">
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

// --- Approve buttons ---
document.querySelectorAll('.approve-btn').forEach(btn => {
    btn.addEventListener('click', e => {
        const form = btn.closest('form');
        
        // Fetch next approver dynamically from a hidden dataset
        const nextApproverCode = <?= json_encode(getNextApprover($pdoAsset, $userRole, 'FAR')['approver_code'] ?? null) ?>;

        let message, showDeny;
        if(nextApproverCode){
            message = `Do you want to forward this FAR to next Top Management?`;
            showDeny = true;
        } else {
            message = 'This will approve the FAR. Proceed?';
            showDeny = false;
        }

        // First confirmation
        Swal.fire({
            title: 'Approval Confirmation',
            text: message,
            icon: 'question',
            showCancelButton: true,
            showDenyButton: showDeny,
            confirmButtonText: nextApproverCode ? 'Forward' : 'Yes, approve',
            denyButtonText: 'Approve directly',
            cancelButtonText: 'Cancel'
        }).then(result => {
            if(result.isConfirmed || result.isDenied){
                // Second confirmation step
                Swal.fire({
                    title: 'Are you really sure?',
                    text: 'Once confirmed, this action cannot be undone.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Yes, proceed',
                    cancelButtonText: 'Cancel'
                }).then(finalResult => {
                    if(finalResult.isConfirmed){
                        if(result.isConfirmed){
                            form.querySelector('input[name="action"]').value = 'approve_forward';
                        } else if(result.isDenied){
                            form.querySelector('input[name="action"]').value = 'approve_stop';
                        }
                        form.submit();
                    }
                });
            }
        });
    });
});

// --- Decline buttons ---
document.querySelectorAll('.decline-btn').forEach(btn => {
    btn.addEventListener('click', e => {
        const form = btn.closest('form');

        Swal.fire({
            title: 'Decline Confirmation',
            text: 'Are you sure you want to decline this FAR? This action cannot be undone.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Yes, decline',
            cancelButtonText: 'Cancel'
        }).then(result => {
            if(result.isConfirmed){
                // Optional: Second confirmation step
                Swal.fire({
                    title: 'Final Confirmation',
                    text: 'Once declined, all related asset statuses will be marked as DECLINED.',
                    icon: 'error',
                    showCancelButton: true,
                    confirmButtonText: 'Yes, decline FAR',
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