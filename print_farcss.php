<style>
        @page {
            size: A4;
            margin: 15mm;
        }

        body {
            font-family: 'Segoe UI', sans-serif;
            background: #fff;
            color: #000;
        }

        .print-container {
            width: 100%;
            position: relative;
        }

        /* Top-right asset tags */
        .asset-tags-corner {
            position: absolute;
            top: -20px;
            right: 20px;
            text-align: right;
            font-size: 15px;
            line-height: 1.2;
            font-weight: bold;
            text-decoration: underline;
        }

        /* Header */
        .header {
            text-align: center;
            margin-bottom: 15px;
        }

        .header img {
            width: 80px;
            vertical-align: middle;
            margin-right: 10px;
        }

        .header h2, .header p {
            display: inline;
            vertical-align: middle;
        }

        /* Tables */
        .table-bordered th, .table-bordered td {
            border: 0.5px solid #000 !important;
            font-size: 12px;
        }

        .asset-table th, .asset-table td {
            font-size: 11px;
        }

        .asset-table {
            table-layout: fixed;
            width: 100%;
            border-collapse: collapse;
        }

        /* Explicit column widths */
        .asset-table th:nth-child(1), .asset-table td:nth-child(1) {
            width: 12%;
        }

        .asset-table th:nth-child(2), .asset-table td:nth-child(2) {
            width: 12%;
        }

        /* Fixed width + wrapping for item description column */
        .asset-table th:nth-child(3), .asset-table td:nth-child(3) {
            width: 28%;
            word-wrap: break-word;
            overflow-wrap: break-word;
            white-space: normal;
            vertical-align: middle;
            padding: 0 !important;
        }

        .asset-table th:nth-child(4), .asset-table td:nth-child(4) {
            width: 18%;
        }

        .asset-table th:nth-child(5), .asset-table td:nth-child(5) {
            width: 10%;
        }

        .asset-table th:nth-child(6), .asset-table td:nth-child(6) {
            width: 10%;
        }

        .asset-table th:nth-child(7), .asset-table td:nth-child(7) {
            width: 10%;
        }

        .highlight-cell {
            background-color: #ffffff !important;
        }

        .asset-table th {
            text-align: center;
            vertical-align: middle;
            font-weight: bold;
            white-space: normal;
            overflow: visible;
            text-overflow: unset;
            font-size: 10px;
            padding: 8px;
        }

        .asset-table td {
            padding: 8px;
            text-align: center;
            vertical-align: middle;
        }

        /* Nested table adjustments for wrapping */
        .asset-table td > table {
            width: 100%;
            border-collapse: collapse;
            border: none;
            margin: 0;
            table-layout: fixed;
        }

        .asset-table td > table {
            border-collapse: separate;
            border-spacing: 0;
        }

        /* Description text cell - full width, wraps text */
        .asset-table td > table td:first-child {
            width: auto !important;
            padding: 8px 10px !important;
            text-align: left;
            vertical-align: top;
            border: 0.5px solid #000 !important;
            word-wrap: break-word;
            overflow-wrap: break-word;
            white-space: normal !important;
        }

        /* Description text styling */
        .asset-table td > table td:first-child strong {
            display: block;
            word-wrap: break-word;
            overflow-wrap: break-word;
            white-space: normal;
            margin-bottom: 0;
        }

        /* Asset tag styling - always on new line below description */
        .asset-table td > table td:first-child strong:last-of-type {
            display: block;
            font-size: 8px !important;
            font-weight: normal !important;
            margin-top: 4px;
            white-space: normal;
            border-top: none;
            padding-top: 0;
        }

        /* Unit price cell - right aligned, fixed width */
        .asset-table td > table td:last-child {
            width: 80px !important;
            padding: 8px !important;
            text-align: right;
            vertical-align: top;
            border: none !important;
        }

        /* Child asset rows */
        .asset-table td > table tr:not(:first-child) td:first-child {
            padding: 6px 20px !important;
            border-top: none !important;
            border-left: 0.5px solid #000 !important;
            border-right: 0.5px solid #000 !important;
            border-bottom: 0.5px solid #000 !important;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }

        .asset-table td > table tr:not(:first-child) td:last-child {
            border-top: none !important;
            border-left: 0.5px solid #000 !important;
            border-right: 0.5px solid #000 !important;
            border-bottom: 0.5px solid #000 !important;
        }

        /* Ensure <strong> text can wrap */
        .asset-table strong {
            white-space: normal !important;
            display: inline-block;
        }

        /* Child asset rows styling */
        .child-asset-row {
            font-size: 10px;
            background-color: #f8f9fa;
        }

        .child-asset-row td {
            padding: 4px 8px;
            border-top: 1px dashed #ccc !important;
        }

        /* Nested table for children */
        .children-container {
            padding: 0;
        }

        .children-table {
            width: 100%;
            margin: 0;
            border-collapse: collapse;
        }

        .children-table td {
            font-size: 9px;
            padding: 3px;
            text-align: left;
            border: none !important;
        }

        /* Totals row */
        .asset-table tfoot th, .asset-table tfoot td, .asset-table tbody tr.totals-row th, .asset-table tbody tr.totals-row td {
            font-weight: bold;
            background-color: #ffffff !important;
        }

        /* Asset Tag table */
        .asset-tag-table {
            table-layout: fixed;
            width: 100%;
        }

        .asset-tag-table th, .asset-tag-table td {
            height: 25px !important;
            font-size: 8px;
            padding: 4px !important;
            text-align: center !important;
            vertical-align: middle !important;
        }

        .user-dataa, .user-dataa span {
            font-size: 12px !important;
            padding-top: 10px !important;
            text-transform: uppercase !important;
        }

        .no-print {
            margin-top: 20px;
        }

        @media print {
            .no-print {
                display: none !important;
            }

            /* Make item description column slightly wider for printing */
            .asset-table th:nth-child(3), .asset-table td:nth-child(3) {
                width: 32%;
                padding: 0 !important;
                word-wrap: break-word;
                overflow-wrap: break-word;
                white-space: normal;
                vertical-align: middle
            }

            .asset-table td > table td:first-child {
                word-wrap: break-word;
                overflow-wrap: break-word;
                white-space: normal !important;
                padding: 8px 10px !important;
            }

            .asset-table td > table td:first-child strong {
                white-space: normal;
                word-wrap: break-word;
                overflow-wrap: break-word;
            }
        }

        .supplier-table th {
            width: 18%;
            text-align: left;
            vertical-align: middle;
            font-size: 10px;
            padding: 6px;
        }

        .supplier-table td {
            width: 32%;
            font-size: 10px;
            padding: 6px;
        }

        .asset-table td > table td + td {
            border-left: none !important;
        }

        /* Remove vertical line in nested table */
        .asset-table td > table td {
            border-right: none !important;
            border-left: none !important;
        }

        /* Ensure only bottom border for the nested table cells */
        .asset-table td > table tr:first-child td {
            border: none !important;
        }

        .asset-table td > table tr td:last-child {
            border-right: none !important;
        }
        /* General print container */
.print-container {
    padding-bottom: 40px; /* make room for the bottom note */
}

/* Bottom note for printing */
@media print {
    .bottom-note {
        position: fixed;   /* Stick it to the bottom */
        bottom: 0;         /* 0 from bottom of the page */
        left: 0;           /* start from left */
        width: 100%;       /* full width */
        font-size: 12px;
        font-weight: bold;
        text-align: left;
        font-style: italic;
    }
        .bottom-note-right{
        position: fixed;   /* Stick it to the bottom */
        bottom: 0;         /* 0 from bottom of the page */
        right: 0;           /* start from left */
        width: 100%;       /* full width */
        font-size: 16px;
        font-weight: bold;
        text-align: right;

    }
}

    </style>