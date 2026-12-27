
<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    http_response_code(403);
    exit("Please log in to access reports.");
}

require_once "../../config/database.php";

$reportType = $_GET['report_type'] ?? '';
$format = $_GET['format'] ?? '';

$allowedReports = [
    'stock_in',
    'stock_out',
    'opening',
    'inventory'
];

if (!in_array($reportType, $allowedReports, true)) {
    exit("Invalid report type.");
}

if (!in_array($format, ['excel', 'pdf'], true)) {
    exit("Invalid file format.");
}

$dateFrom = $_GET['date_from'] ?? '';
$dateTo = $_GET['date_to'] ?? '';

function validDate($date)
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return false;
    }

    return checkdate(
        (int) substr($date, 5, 2),
        (int) substr($date, 8, 2),
        (int) substr($date, 0, 4)
    );
}

if ($reportType !== 'inventory') {
    if (
        !validDate($dateFrom) ||
        !validDate($dateTo) ||
        $dateFrom > $dateTo
    ) {
        exit("Please select a valid date range.");
    }
}

function escape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function supplyDescription($row)
{
    return $row['item_name']
        . (!empty($row['size']) ? ' - ' . $row['size'] : '')
        . (!empty($row['color']) ? ' - ' . $row['color'] : '');
}

function displayDate($date)
{
    return date('M d, Y', strtotime($date));
}

$reportTitles = [
    'stock_in' => 'Stock In Report',
    'stock_out' => 'Stock Out Report',
    'opening' => 'Opening Stock Report',
    'inventory' => 'Current Inventory Summary'
];

$title = $reportTitles[$reportType];

// Prepare report data
if ($reportType === 'inventory') {

    $sql = "
        SELECT
            i.item_name,
            i.size,
            i.color,
            i.minimum_stock,
            u.unit_name,
            u.abbreviation,

            COALESCE(SUM(
                CASE
                    WHEN t.transaction_type IN ('OPENING', 'STOCK_IN', 'ADJUSTMENT_IN')
                        THEN d.quantity
                    WHEN t.transaction_type IN ('STOCK_OUT', 'ADJUSTMENT_OUT')
                        THEN -d.quantity
                    ELSE 0
                END
            ), 0) AS current_stock

        FROM items i
        INNER JOIN units u ON i.unit_id = u.id
        LEFT JOIN transaction_details d ON i.id = d.item_id
        LEFT JOIN inventory_transactions t
            ON d.transaction_id = t.id
            AND t.status = 'POSTED'

        WHERE i.is_active = 1

        GROUP BY
            i.id,
            i.item_name,
            i.size,
            i.color,
            i.minimum_stock,
            u.unit_name,
            u.abbreviation

        ORDER BY i.item_name ASC
    ";

    $stmt = $pdo->query($sql);
    $rows = $stmt->fetchAll();

} else {

    $transactionType = [
        'stock_in' => 'STOCK_IN',
        'stock_out' => 'STOCK_OUT',
        'opening' => 'OPENING'
    ][$reportType];

    $sql = "
        SELECT
            t.transaction_date,
            t.transaction_number,
            t.remarks,
            s.full_name,
            i.item_name,
            i.size,
            i.color,
            u.unit_name,
            u.abbreviation,
            d.quantity

        FROM inventory_transactions t

        INNER JOIN transaction_details d
            ON t.id = d.transaction_id

        INNER JOIN items i
            ON d.item_id = i.id

        INNER JOIN units u
            ON i.unit_id = u.id

        LEFT JOIN staff s
            ON t.staff_id = s.id

        WHERE t.transaction_type = ?
          AND t.status = 'POSTED'
          AND t.transaction_date BETWEEN ? AND ?

        ORDER BY t.transaction_date ASC, t.id ASC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        $transactionType,
        $dateFrom,
        $dateTo
    ]);

    $rows = $stmt->fetchAll();
}

// Excel-compatible CSV download
if ($format === 'excel') {

    $filename = $reportType . "_report_" . date('Ymd_His') . ".csv";

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    // UTF-8 BOM helps Microsoft Excel display text correctly.
    echo "\xEF\xBB\xBF";

    $output = fopen('php://output', 'w');

    if ($reportType === 'inventory') {

        fputcsv($output, [
            'Supply',
            'Current Stock',
            'Minimum Stock',
            'Status'
        ]);

        foreach ($rows as $row) {

            $current = (float) $row['current_stock'];
            $minimum = (float) $row['minimum_stock'];

            $unit = $row['abbreviation'] ?: $row['unit_name'];

            fputcsv($output, [
                supplyDescription($row),
                number_format($current, 2) . ' ' . $unit,
                number_format($minimum, 2) . ' ' . $unit,
                $current <= $minimum ? 'Low Stock' : 'Available'
            ]);
        }

    } elseif ($reportType === 'stock_out') {

        fputcsv($output, [
            'Date',
            'Staff Name',
            'Supply',
            'Quantity Released',
            'Unit',
            'Remarks'
        ]);

        foreach ($rows as $row) {
            fputcsv($output, [
                displayDate($row['transaction_date']),
                $row['full_name'] ?? 'N/A',
                supplyDescription($row),
                number_format((float) $row['quantity'], 2),
                $row['abbreviation'] ?: $row['unit_name'],
                $row['remarks'] ?? ''
            ]);
        }

    } else {

        $quantityHeading = $reportType === 'stock_in'
            ? 'Quantity Received'
            : 'Opening Quantity';

        fputcsv($output, [
            'Date',
            'Supply',
            $quantityHeading,
            'Unit',
            'Remarks'
        ]);

        foreach ($rows as $row) {
            fputcsv($output, [
                displayDate($row['transaction_date']),
                supplyDescription($row),
                number_format((float) $row['quantity'], 2),
                $row['abbreviation'] ?: $row['unit_name'],
                $row['remarks'] ?? ''
            ]);
        }
    }

    fclose($output);
    exit;
}

// PDF-ready report
$periodText = $reportType === 'inventory'
    ? 'Current inventory as of ' . date('F d, Y')
    : displayDate($dateFrom) . ' to ' . displayDate($dateTo);

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">

    <title><?= escape($title) ?></title>

    <style>
        body {
            font-family: Arial, sans-serif;
            color: #222;
            margin: 30px;
        }

        .report-header {
            text-align: center;
            margin-bottom: 25px;
        }

        .report-header h1 {
            color: #1e3a5f;
            margin-bottom: 8px;
        }

        .report-header p {
            color: #555;
            font-size: 13px;
        }

        .report-info {
            margin-bottom: 18px;
            font-size: 13px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
        }

        th, td {
            border: 1px solid #ccc;
            padding: 9px;
            text-align: left;
            font-size: 12px;
        }

        th {
            background: #eaf0f6;
            color: #1e3a5f;
        }

        .empty {
            text-align: center;
            padding: 20px;
        }

        .print-button {
            background: #1e3a5f;
            color: white;
            padding: 11px 20px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            margin-bottom: 20px;
        }

        @media print {
            body {
                margin: 10mm;
            }

            .no-print {
                display: none !important;
            }

            th {
                background: #eaf0f6 !important;
                print-color-adjust: exact;
                -webkit-print-color-adjust: exact;
            }
        }
    </style>
</head>

<body>

<div class="no-print">
    <button class="print-button" onclick="window.print()">
        Print / Save as PDF
    </button>
</div>

<div class="report-header">
    <h1>Office Supplies Inventory System</h1>
    <h2><?= escape($title) ?></h2>
    <p><?= escape($periodText) ?></p>
</div>

<div class="report-info">
    <strong>Generated Date:</strong>
    <?= date('F d, Y') ?>
</div>

<table>

    <thead>
        <tr>

            <?php if ($reportType === 'inventory'): ?>

                <th>Supply</th>
                <th>Current Stock</th>
                <th>Minimum Stock</th>
                <th>Status</th>

            <?php elseif ($reportType === 'stock_out'): ?>

                <th>Date</th>
                <th>Staff Name</th>
                <th>Supply</th>
                <th>Quantity Released</th>
                <th>Remarks</th>

            <?php else: ?>

                <th>Date</th>
                <th>Supply</th>
                <th>Quantity</th>
                <th>Remarks</th>

            <?php endif; ?>

        </tr>
    </thead>

    <tbody>

    <?php if (count($rows) > 0): ?>

        <?php foreach ($rows as $row): ?>

            <tr>

                <?php if ($reportType === 'inventory'): ?>

                    <?php
                    $current = (float) $row['current_stock'];
                    $minimum = (float) $row['minimum_stock'];
                    $unit = $row['abbreviation'] ?: $row['unit_name'];
                    ?>

                    <td><?= escape(supplyDescription($row)) ?></td>

                    <td>
                        <?= number_format($current, 2) ?>
                        <?= escape($unit) ?>
                    </td>

                    <td>
                        <?= number_format($minimum, 2) ?>
                        <?= escape($unit) ?>
                    </td>

                    <td>
                        <?= $current <= $minimum ? 'Low Stock' : 'Available' ?>
                    </td>

                <?php elseif ($reportType === 'stock_out'): ?>

                    <td><?= escape(displayDate($row['transaction_date'])) ?></td>
                    <td><?= escape($row['full_name'] ?? 'N/A') ?></td>
                    <td><?= escape(supplyDescription($row)) ?></td>
                    <td>
                        <?= number_format((float) $row['quantity'], 2) ?>
                        <?= escape($row['abbreviation'] ?: $row['unit_name']) ?>
                    </td>
                    <td><?= escape($row['remarks'] ?? '') ?></td>

                <?php else: ?>

                    <td><?= escape(displayDate($row['transaction_date'])) ?></td>
                    <td><?= escape(supplyDescription($row)) ?></td>
                    <td>
                        <?= number_format((float) $row['quantity'], 2) ?>
                        <?= escape($row['abbreviation'] ?: $row['unit_name']) ?>
                    </td>
                    <td><?= escape($row['remarks'] ?? '') ?></td>

                <?php endif; ?>

            </tr>

        <?php endforeach; ?>

    <?php else: ?>

        <tr>
            <td colspan="5" class="empty">
                No records found for this report.
            </td>
        </tr>

    <?php endif; ?>

    </tbody>

</table>

<script>
    window.addEventListener('load', function () {
        window.print();
    });
</script>

</body>
</html>
