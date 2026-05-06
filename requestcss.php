<style>
.modal-lg.modal-xl {
    max-width: 1200px;
}
.table-light thead th {
    vertical-align: middle;
}

/* Enhanced form styling */
.form-section {
    background: #f8f9fc;
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 20px;
    border-left: 4px solid #4e73df;
}

.form-section h5 {
    color: #4e73df;
    font-size: 1rem;
    font-weight: 700;
    margin-bottom: 15px;
    display: flex;
    align-items: center;
}

.form-section h5 i {
    margin-right: 8px;
}

.form-label {
    font-weight: 600;
    color: #5a5c69;
    margin-bottom: 5px;
    font-size: 0.85rem;
}

.form-control:focus {
    border-color: #4e73df;
    box-shadow: 0 0 0 0.2rem rgba(78, 115, 223, 0.25);
}

.required-field::after {
    content: " *";
    color: #e74a3b;
}

/* Better button styling */
.btn-action {
    padding: 8px 20px;
    font-size: 0.9rem;
    font-weight: 600;
    border-radius: 6px;
    transition: all 0.3s ease;
}

.btn-action:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 8px rgba(0,0,0,0.15);
}

/* Table improvements */
#assetTable {
    font-size: 0.8rem;
}

#assetTable thead th {
    background: #4e73df;
    color: white;
    font-weight: 600;
    text-align: center;
    padding: 10px 5px;
    white-space: nowrap;
}

#assetTable tbody td {
    padding: 8px 5px;
    vertical-align: middle;
}

#assetTable input, #assetTable select {
    height: 32px;
    font-size: 0.8rem;
    border-radius: 4px;
}

.add-row-btn, .remove-row-btn {
    width: 32px;
    height: 32px;
    padding: 0;
    font-size: 18px;
    font-weight: bold;
    border-radius: 50%;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    transition: all 0.2s;
}

.add-row-btn:hover {
    transform: scale(1.1);
}

.remove-row-btn:hover {
    transform: scale(1.1);
}

/* Totals styling */
.totals-container {
    background: #e3f2fd;
    padding: 15px;
    border-radius: 8px;
    border: 2px solid #2196f3;
}

.total-label {
    font-weight: 700;
    color: #1976d2;
    font-size: 0.95rem;
}

.total-input {
    font-weight: 700;
    font-size: 1.1rem;
    background: white;
    border: 2px solid #2196f3;
}

/* View table improvements */
#dataTableModal {
    font-size: 0.85rem;
}

#dataTableModal thead th {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    font-weight: 600;
    text-align: center;
    padding: 12px 8px;
    border: none;
}

#dataTableModal tbody tr:hover {
    background-color: #f1f5f9;
    cursor: pointer;
}

/* Responsive adjustments */
@media (max-width: 768px) {
    .modal-xl {
        max-width: 95%;
    }
    .form-section {
        padding: 10px;
    }
}

/* Loading indicator */
.loading-overlay {
    display: none;
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(255, 255, 255, 0.9);
    z-index: 9999;
    align-items: center;
    justify-content: center;
}

.spinner {
    border: 4px solid #f3f3f3;
    border-top: 4px solid #4e73df;
    border-radius: 50%;
    width: 40px;
    height: 40px;
    animation: spin 1s linear infinite;
}

@keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}

/* Tooltip styling */
.info-tooltip {
    cursor: help;
    color: #858796;
    margin-left: 5px;
}

/* ✅ Smaller fonts inside modal */
.modal-content {
    font-size: 0.75rem !important;
}

.modal-body {
    font-size: 0.72rem !important;
}

.modal-content .form-label {
    font-size: 0.72rem !important;
}

.modal-content input,
.modal-content select,
.modal-content textarea {
    font-size: 0.75rem !important;
    height: 28px !important;
}

.modal-content table {
    font-size: 0.72rem !important;
}

.modal-content th,
.modal-content td {
    padding: 5px !important;
}

.modal-content h5 {
    font-size: 0.85rem !important;
}

.modal-content .btn-action {
    font-size: 0.75rem !important;
    padding: 6px 14px !important;
}
#assetTable th.qty-col,
#assetTable td.qty-col {
    width: 60px !important;        /* make column narrow */
    min-width: 50px !important;
    max-width: 70px !important;
    text-align: center;
    white-space: nowrap;           /* prevent expanding */
    font-size: 0.75rem;            /* smaller text */
    padding: 4px 2px !important;
}
#assetTable th.curr-col,
#assetTable td.curr-col {
    width: 90px !important;     /* adjust width */
    min-width: 80px !important;
    max-width: 110px !important;
    text-align: center;
    white-space: nowrap;
    font-size: 0.78rem;
    padding: 4px 4px !important;
}
</style>
