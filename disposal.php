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
include "db_conn.php";

// Check for success message
$successMessage = '';
if (isset($_SESSION['success_message'])) {
    $successMessage = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}

// Fetch all asset tags from monitoring table only (excluding disposed assets)
$stmt = $pdoAsset->prepare("
    SELECT 
        asset_tag_number,
        asset_description,
        acquisition_date,
        branch,
        department,
        area
    FROM monitoring
    WHERE asset_status != 'disposed' OR asset_status IS NULL
    ORDER BY asset_tag_number DESC
");

$stmt->execute();
$assetTags = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Separate recent 5 FA tags for quick selection
$recentTags = array_slice($assetTags, 0, 5);
$allOtherTags = array_slice($assetTags, 5);

// Fetch all employees for dropdown
$stmt = $pdoAsset->query("SELECT DISTINCT formal_name FROM employee_details");
$employeeNames = $stmt->fetchAll(PDO::FETCH_COLUMN);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
<title>AIMS - Fixed Asset Disposal</title>

<link href="vendor/fontawesome-free/css/all.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css?family=Nunito:200,300,400,600,700,800,900" rel="stylesheet">
<link href="css/sb-admin-2.min.css" rel="stylesheet">
<link href="vendor/datatables/dataTables.bootstrap4.min.css" rel="stylesheet">

<style>
.form-section { background: #f8f9fc; padding: 12px; border-radius: 6px; margin-bottom: 15px; border-left: 4px solid #4e73df; }
.form-section h5 { color: #4e73df; font-weight: 700; font-size: 1rem; display: flex; align-items: center; }
.form-label { font-weight: 600; color: #5a5c69; font-size: 0.85rem; }
.form-control:focus { border-color: #4e73df; box-shadow: 0 0 0 0.2rem rgba(78,115,223,.25); }
.required-field::after { content: " *"; color: #e74a3b; }
.btn-action { padding: 6px 14px; font-size: 0.85rem; font-weight: 600; border-radius: 6px; transition: all 0.3s; }
.btn-action:hover { transform: translateY(-1px); box-shadow: 0 4px 8px rgba(0,0,0,0.15); }

#selectedTagsContainer .tag-bubble { background-color: #4e73df; color: #fff; display: inline-block; padding: 5px 10px; border-radius: 15px; margin: 3px; font-size: 0.85rem; position: relative; }
#selectedTagsContainer .tag-bubble .remove-tag { margin-left: 6px; cursor: pointer; font-weight: bold; color: #fff; }
.fa-tag-item { display: inline-block; padding: 6px 12px; margin: 3px; border: 1px solid #4e73df; border-radius: 20px; cursor: pointer; color: #4e73df; background: #f8f9fa; transition: 0.2s; }
.fa-tag-item:hover { background: #e2e6ea; }
.fa-tag-item.selected { background-color: #4e73df; color: #fff; }
#recentFaTags, #faTagCollapse { max-height: 200px; overflow-y: auto; }
.loading-overlay { display: none; position: absolute; top:0; left:0; width:100%; height:100%; background: rgba(255,255,255,0.9); z-index: 9999; align-items:center; justify-content:center; }
.spinner { border: 4px solid #f3f3; border-top: 4px solid #4e73df; border-radius: 50%; width: 40px; height: 40px; animation: spin 1s linear infinite; }
@keyframes spin { 0%{transform:rotate(0deg);}100%{transform:rotate(360deg);} }
.file-upload-section { background: #fff3cd; padding: 10px; border-radius: 4px; border: 1px solid #ffc107; margin-top: 10px; }
.file-info { font-size: 0.75rem; color: #856404; margin-top: 5px; }
</style>
</head>
<body id="page-top">

<!-- Success Message Toast -->
<?php if ($successMessage): ?>
<div id="successToast" style="position: fixed; top: 20px; right: 20px; z-index: 9999; background: #28a745; color: white; padding: 15px 20px; border-radius: 5px; box-shadow: 0 4px 8px rgba(0,0,0,0.2); display: flex; align-items: center; gap: 10px;">
    <i class="fas fa-check-circle"></i>
    <span><?= htmlspecialchars($successMessage) ?></span>
</div>
<script>
    setTimeout(function() {
        var toast = document.getElementById('successToast');
        if (toast) {
            toast.style.opacity = '0';
            toast.style.transition = 'opacity 0.5s';
            setTimeout(function() { toast.remove(); }, 500);
        }
    }, 3000);
</script>
<?php endif; ?>

<div id="wrapper">
<?php include 'sidebar.php'; ?>

<div id="content-wrapper" class="d-flex flex-column">
<div id="content">

<nav class="navbar navbar-expand navbar-light bg-white topbar mb-4 shadow">
    <h5 class="mb-0 text-gray-800">Fixed Asset Disposal</h5>
</nav>

<div class="container-fluid">
<div class="card shadow mb-4">
    <div class="card-header bg-primary text-white">
        <h5 class="m-0"><i class="fas fa-trash-alt"></i> Fixed Asset Disposal Form</h5>
    </div>
    <div class="card-body">
        <form method="POST" action="disposal_submit.php" id="disposalForm" enctype="multipart/form-data">

            <!-- General Info -->
            <div class="form-section">
                <h5><i class="fas fa-info-circle"></i> General Info</h5>
                <div class="form-row mb-2">
                    <div class="col-md-4 mb-1">
                        <label>Prepared By</label>
                        <input type="text" name="prepared_by" class="form-control form-control-sm" value="<?= htmlspecialchars($_SESSION['EmployeeName'] ?? 'Unknown') ?>" readonly>
                    </div>
                    <div class="col-md-4 mb-1">
                        <label>Requested By</label>
                        <select name="requested_by" class="form-control form-control-sm" required style="text-transform:uppercase;">
                            <option value="" disabled selected>Select Requested By</option>
                            <?php foreach ($employeeNames as $name): ?>
                                <option value="<?= htmlspecialchars($name) ?>"><?= htmlspecialchars($name) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <!-- Requested By -->
                        <button type="button" class="btn btn-primary btn-sm mt-2" onclick="addNewEmployee('requested_by')">Add New</button>
                    </div>
                    <div class="col-md-4 mb-1">
                        <label>Verified By</label>
                        <select name="verified_by" class="form-control form-control-sm" required style="text-transform:uppercase;">
                            <option value="" disabled selected>Select Verified By</option>
                            <?php foreach ($employeeNames as $name): ?>
                                <option value="<?= htmlspecialchars($name) ?>"><?= htmlspecialchars($name) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <!-- Verified By -->
                        <button type="button" class="btn btn-primary btn-sm mt-2" onclick="addNewEmployee('verified_by')">Add New</button>
                    </div>
                </div>
                <div class="form-row mb-2">
                    <div class="col-md-4 mb-1">
                        <label>Disposal Date</label>
                        <input type="date" name="disposal_date" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-8 mb-1">
                        <label>Search FA Tag</label>
                        <input list="faTagList" id="faTagSearch" class="form-control form-control-sm" placeholder="Search FA Tags...">
                        <datalist id="faTagList">
                            <?php foreach($assetTags as $tag): ?>
                                <option value="<?= htmlspecialchars($tag['asset_tag_number']) ?>"></option>
                            <?php endforeach; ?>
                        </datalist>
                    </div>
                </div>
            </div>

            <!-- FA Tag Selection -->
            <div class="form-section">
                <h5><i class="fas fa-tags"></i> Select FA Tag</h5>
                <label>Recent FA Tags - Click to Select</label>
                <div id="recentFaTags" style="display:flex; flex-wrap:wrap; gap:5px;">
                    <?php foreach($recentTags as $row): ?>
                        <div class="fa-tag-item"
                             data-tag="<?= htmlspecialchars($row['asset_tag_number']) ?>"
                             data-description="<?= htmlspecialchars($row['asset_description']) ?>"
                             data-branch="<?= htmlspecialchars($row['branch'] ?? '') ?>"
                             data-department="<?= htmlspecialchars($row['department'] ?? '') ?>"
                             data-area="<?= htmlspecialchars($row['area'] ?? '') ?>"
                             data-acquisition="<?= htmlspecialchars($row['acquisition_date']) ?>">
                             <?= htmlspecialchars($row['asset_tag_number']) ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="collapse" id="faTagCollapse">
                    <div class="border rounded p-2" style="max-height:300px; overflow-y:auto; font-size:0.8rem;">
                        <?php foreach($allOtherTags as $row): ?>
                            <div class="fa-tag-item"
                                 data-tag="<?= htmlspecialchars($row['asset_tag_number']) ?>"
                                 data-description="<?= htmlspecialchars($row['asset_description']) ?>"
                                 data-branch="<?= htmlspecialchars($row['branch'] ?? '') ?>"
                                 data-department="<?= htmlspecialchars($row['department'] ?? '') ?>"
                                 data-area="<?= htmlspecialchars($row['area'] ?? '') ?>"
                                 data-acquisition="<?= htmlspecialchars($row['acquisition_date']) ?>">
                                 <?= htmlspecialchars($row['asset_tag_number']) ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div id="selectedTagsContainer" class="mt-2"></div>
            <div id="selectedAssetsContainer" class="mt-2"></div>

            <button type="submit" class="btn btn-primary btn-block btn-action mt-2">Submit Disposal</button>
        </form>
    </div>
</div>
</div>

<footer class="sticky-footer bg-white text-center">
    <span>Copyright © TRACKSYSNC V1</span>
</footer>
</div>
</div>

<script src="vendor/jquery/jquery.min.js"></script>
<script src="vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="vendor/jquery-easing/jquery.easing.min.js"></script>
<script src="js/sb-admin-2.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
// Handle FA tag selection
function handleTagSelection(item) {
    if(item.classList.contains('selected')) return;
    item.classList.add('selected');

    const tag = item.dataset.tag,
          description = item.dataset.description,
          branch = item.dataset.branch,
          department = item.dataset.department,
          area = item.dataset.area,
          acquisition = item.dataset.acquisition;

    // Merge branch / department / area into location (like transfer.php)
    const location = `${branch} / ${department} / ${area}`.toUpperCase();

    const bubble = document.createElement('div');
    bubble.className = 'tag-bubble';
    bubble.innerHTML = `${tag} <span class="remove-tag">&times;</span>`;
    document.getElementById('selectedTagsContainer').appendChild(bubble);

    const row = document.createElement('div');
    row.className = 'asset-row';
    row.innerHTML = `
        <h6>FA Tag: ${tag} <span class="remove-row float-right" style="cursor:pointer; color:#e74a3b;">Remove</span></h6>
        <div class="form-row">
            <div class="form-group col-md-3"><label>Quantity</label><input type="number" name="quantity[]" class="form-control" value="1" required></div>
            <div class="form-group col-md-3"><label>Acquisition Date</label><input type="date" name="acquisition_date[]" class="form-control" value="${acquisition}" readonly></div>
            <div class="form-group col-md-3"><label>Location</label><input type="text" name="location[]" class="form-control" value="${location}" readonly></div>
            <div class="form-group col-md-3"><label>FA Tag</label><input type="text" name="asset_tag[]" class="form-control" value="${tag}" readonly></div>
        </div>
        <div class="form-group">
    <label>Description</label>
    <textarea name="description[]" class="form-control text-uppercase" readonly>${description}</textarea>
</div>

        <div class="form-row">
            <div class="form-group col-md-6">
                <label>Reason for Disposal</label>
                <textarea name="reason[]" class="form-control" rows="2" required style="text-transform: uppercase;"></textarea>
            </div>
            <div class="form-group col-md-6">
                <label>Method of Disposal</label>
                <input type="text" name="method_text[]" class="form-control mb-1" placeholder="Specify if needed" style="text-transform: uppercase;">
                <select name="method[]" class="form-control method-select">
                    <option value="">Select Method</option>
                    <option value="SCRAPPED">SCRAPPED</option>
                    <option value="SOLD">SOLD</option>
                    <option value="TRANSFER">TRANSFER</option>
                    <option value="OTHER">OTHER</option>
                </select>
            </div>
        </div>

        <div class="form-row">
            <div class="form-group col-md-3"><label>Original Value</label><input type="number" step="0.01" name="original_value[]" class="form-control" required></div>
            <div class="form-group col-md-3"><label>Total Value</label><input type="number" step="0.01" name="total_value[]" class="form-control" required></div>
            <div class="form-group col-md-3"><label>Net Book Value</label><input type="number" step="0.01" name="net_book_value[]" class="form-control" required></div>
            <div class="form-group col-md-3">
                <label>Currency</label>
                <select name="currency[]" class="form-control" required>
                    <option value="">Select Currency</option>
                    <option value="PHP">PHP</option>
                    <option value="USD">USD</option>
                    <option value="JPY">JPY</option>
                </select>
            </div>
        </div>

        <div class="file-upload-section">
            <div class="form-group mb-2">
                <label><i class="fas fa-image"></i> Upload Picture (Optional)</label>
                <input type="file" name="picture[]" class="form-control-file picture-input" accept="image/*">
                <div class="file-info">Accepted formats: JPG, PNG, GIF, BMP, WEBP</div>
            </div>
            <div class="form-group mb-0">
                <label><i class="fas fa-file-pdf"></i> Upload PDF Document (Optional)</label>
                <input type="file" name="pdf_file[]" class="form-control-file pdf-input" accept=".pdf">
                <div class="file-info">This PDF will be included in the printable disposal form</div>
            </div>
        </div>

        <div class="sold-info mt-2" style="display:none;">
            <div class="form-row">
                <div class="form-group col-md-6"><label>Buyer Name</label><input type="text" name="buyer[]" class="form-control" style="text-transform: uppercase;"></div>
                <div class="form-group col-md-6"><label>Buyer Address</label><input type="text" name="address[]" class="form-control" style="text-transform: uppercase;"></div>
                <div class="form-group col-md-6 mt-2"><label>Selling Price</label><input type="number" step="0.01" name="selling_price[]" class="form-control"></div>
            </div>
        </div>
    `;
    document.getElementById('selectedAssetsContainer').appendChild(row);

    // Remove handlers
    bubble.querySelector('.remove-tag').addEventListener('click', ()=>{bubble.remove(); row.remove(); item.classList.remove('selected');});
    row.querySelector('.remove-row').addEventListener('click', ()=>{bubble.remove(); row.remove(); item.classList.remove('selected');});
}

// Event listeners for clicking on FA tag items
document.querySelectorAll('.fa-tag-item').forEach(item=>item.addEventListener('click', ()=>handleTagSelection(item)));

// Search functionality - filter visible tags as user types
document.getElementById('faTagSearch').addEventListener('input', function() {
    const filter = this.value.toLowerCase();
    document.querySelectorAll('#recentFaTags .fa-tag-item, #faTagCollapse .fa-tag-item').forEach(tag=>{
        tag.style.display = tag.dataset.tag.toLowerCase().includes(filter) ? 'inline-block' : 'none';
    });
});

// Handle selection when user picks from datalist dropdown
document.getElementById('faTagSearch').addEventListener('change', function() {
    const selectedTag = this.value.trim();
    if (!selectedTag) return;
    
    // Find the matching tag element
    const matchingTag = Array.from(document.querySelectorAll('.fa-tag-item')).find(
        tag => tag.dataset.tag === selectedTag
    );
    
    if (matchingTag) {
        handleTagSelection(matchingTag);
        this.value = ''; // Clear search after selection
        
        // Reset filter to show all tags again
        document.querySelectorAll('#recentFaTags .fa-tag-item, #faTagCollapse .fa-tag-item').forEach(tag=>{
            tag.style.display = 'inline-block';
        });
    }
});

// SOLD method toggle
document.addEventListener('change', function(e){
    if(e.target.classList.contains('method-select')){
        const row = e.target.closest('.asset-row');
        const soldInfo = row.querySelector('.sold-info');
        if(e.target.value === 'SOLD') soldInfo.style.display='block';
        else {soldInfo.style.display='none'; soldInfo.querySelectorAll('input').forEach(i=>i.value='');}
    }
});

// Form submission with confirmation and file validation
document.getElementById('disposalForm').addEventListener('submit', function(e){
    e.preventDefault();

    // Check if all selected assets have a picture uploaded
    const assetRows = document.querySelectorAll('.asset-row');
    
    if (assetRows.length === 0) {
        Swal.fire({
            title: 'No Assets Selected',
            text: 'Please select at least one asset for disposal.',
            icon: 'warning',
            confirmButtonColor: '#4e73df',
            confirmButtonText: 'OK'
        });
        return;
    }
    
    let missingPicture = false;
    let invalidPdfFile = false;

    assetRows.forEach(row => {
        const pictureInput = row.querySelector('.picture-input');
        const pdfInput = row.querySelector('.pdf-input');
        
        // Check if picture is uploaded
        if(pictureInput && !pictureInput.value) {
            missingPicture = true;
        }
        
        // Check if PDF file is valid (if uploaded)
        if(pdfInput && pdfInput.value) {
            const fileName = pdfInput.value.toLowerCase();
            if(!fileName.endsWith('.pdf')) {
                invalidPdfFile = true;
            }
        }
    });

    if(missingPicture){
        Swal.fire({
            title: 'Picture Upload Required',
            text: 'Please upload a picture for all selected assets before submitting.',
            icon: 'warning',
            confirmButtonColor: '#4e73df',
            confirmButtonText: 'OK'
        });
        return;
    }

    if(invalidPdfFile){
        Swal.fire({
            title: 'Invalid PDF File',
            text: 'Please upload only PDF files in the PDF document field.',
            icon: 'warning',
            confirmButtonColor: '#4e73df',
            confirmButtonText: 'OK'
        });
        return;
    }

    // If all validations pass, show confirmation
    Swal.fire({
        title:'Confirm Disposal Submission',
        text:"Are you sure you want to submit this disposal request?",
        icon:'warning',
        showCancelButton:true,
        confirmButtonColor:'#4e73df',
        cancelButtonColor:'#d33',
        confirmButtonText:'Yes, submit it!',
        cancelButtonText:'Cancel'
    }).then((result)=>{
        if(result.isConfirmed){
            // Show loading
            Swal.fire({
                title: 'Submitting...',
                text: 'Please wait while we process your disposal request.',
                allowOutsideClick: false,
                allowEscapeKey: false,
                showConfirmButton: false,
                willOpen: () => {
                    Swal.showLoading();
                }
            });
            // Submit the form
            this.submit();
        }
    });
}); 
// Function to add a new employee to a select field
function addNewEmployee(selectId) {
    let newName = prompt("Enter new name:");
    if (newName && newName.trim() !== "") {
        const select = document.getElementsByName(selectId)[0]; // get by name
        // Check if the name already exists
        const exists = Array.from(select.options).some(option => option.value.toUpperCase() === newName.toUpperCase());
        if (exists) {
            alert("This name already exists in the list.");
            return;
        }
        const option = document.createElement("option");
        option.value = newName.toUpperCase();
        option.text = newName.toUpperCase();
        // Add the new option to the top
        select.insertBefore(option, select.firstChild);
        // Auto-select it
        select.value = newName.toUpperCase();
    }
}
</script>
</body>
</html>