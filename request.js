$(document).ready(function() {
    $(document).ready(function() {
    // === Variables ===
    const assetTable = $('#assetTable');
    const totalPesoInput = $('#total');
    const totalUsdInput = $('#total_usd');

    // === DataTable Initialization ===
    $('#dataTableModal').DataTable({
        pageLength: 10,
        order: [[0, "desc"]],
        language: {
            search: "Search records:",
            lengthMenu: "Show _MENU_ entries",
            info: "Showing _START_ to _END_ of _TOTAL_ requests",
            emptyTable: "No fixed asset requests found"
        }
    });

    // === Row Calculations ===
    function recalcRow(row) {
        const qty = parseFloat(row.find('.qty').val()) || 0;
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

    assetTable.on('input', '.qty, .unit_price, .price_usd', function() {
        const row = $(this).closest('tr');
        recalcRow(row);
    });

    // === Add / Remove Row ===
    $('#addRow').on('click', function() {
        const newRow = $('#assetTable tbody tr:first').clone(true, true);
        newRow.find('input').val('');
        newRow.find('select').prop('selectedIndex', 0);
        newRow.find('.qty').val(1);
        newRow.find('.unit_price').val(0);
        newRow.find('.price_usd, .amount_peso, .amount_usd').val('');
        newRow.find('.parent-asset-tag').hide();

        assetTable.find('tbody').append(newRow);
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

    // === Parent Asset Dropdown ===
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

    function updateParentDropdownOptions() {
        const mainItemCodes = [];
        assetTable.find('tbody tr').each(function() {
            if ($(this).find('.item-type').val() === 'main') {
                const code = $(this).find('input[name="item_code[]"]').val();
                if (code) mainItemCodes.push(code);
            }
        });

        assetTable.find('.parent-asset-tag').each(function() {
            const currentValue = $(this).val();
            $(this).empty().append('<option value="">--Select Parent Item Code--</option>');
            mainItemCodes.forEach(code => $(this).append(`<option value="${code}">${code}</option>`));
            $(this).val(currentValue);
        });
    }

    assetTable.on('change', '.item-type', function() {
        const row = $(this).closest('tr');
        toggleParentDropdown(row);
    });

    assetTable.on('change', 'input[name="item_code[]"]', updateParentDropdownOptions);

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
        }
    });

    // === Form Validation and Reset ===
    $('#farForm').on('submit', function(e) {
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
            e.preventDefault();
            showNotification('Please fill in all required fields', 'error');
            return false;
        }

        $('.loading-overlay').css('display', 'flex');
    });

    $('#farForm input, #farForm select').on('input change', function() {
        $(this).removeClass('is-invalid');
    });

    $('#createFARModal').on('hidden.bs.modal', function() {
        $('#farForm')[0].reset();
        $('.loading-overlay').hide();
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
        const bgColor = {
            success: '#28a745',
            error: '#dc3545',
            warning: '#ffc107',
            info: '#17a2b8'
        };

        $('<div>')
            .css({
                position: 'fixed',
                top: '20px',
                right: '20px',
                padding: '15px 25px',
                backgroundColor: bgColor[type] || '#333',
                color: 'white',
                borderRadius: '5px',
                zIndex: 10000,
                boxShadow: '0 4px 6px rgba(0,0,0,0.1)',
                fontSize: '14px',
                fontWeight: '600'
            })
            .text(message)
            .appendTo('body')
            .hide()
            .fadeIn(300)
            .delay(3000)
            .fadeOut(300, function() { $(this).remove(); });
    }

    // === Auto-fill today's date ===
    $('input[name="date"]').val(new Date().toISOString().split('T')[0]);
});
});
