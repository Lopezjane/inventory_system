
<?php
session_start();

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

if (!isset($_SESSION['user_id'])) {
    header("Location: ../../login.php");
    exit;
}

require_once "../../config/database.php";

$dateFrom = $_GET['date_from'] ?? date('Y-m-01');
$dateTo = $_GET['date_to'] ?? date('Y-m-d');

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

$error = '';

if (!validDate($dateFrom) || !validDate($dateTo)) {
    $error = "Please select valid dates.";
} elseif ($dateFrom > $dateTo) {
    $error = "The starting date cannot be later than the ending date.";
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

function formatQuantity($quantity)
{
    return number_format((float) $quantity, 2);
}

$openingRows = [];
$stockInRows = [];
$stockOutRows = [];
$inventoryRows = [];

$totalOpening = 0;
$totalStockIn = 0;
$totalStockOut = 0;

if ($error === '') {

    // OPENING STOCK REPORT
    $sql = "
        SELECT
            t.transaction_date,
            i.item_name,
            i.size,
            i.color,
            d.quantity,
            u.unit_name,
            u.abbreviation

        FROM inventory_transactions t

        INNER JOIN transaction_details d
            ON t.id = d.transaction_id

        INNER JOIN items i
            ON d.item_id = i.id

        INNER JOIN units u
            ON i.unit_id = u.id

        WHERE t.transaction_type = 'OPENING'
          AND t.status = 'POSTED'
          AND t.transaction_date BETWEEN ? AND ?

        ORDER BY t.transaction_date DESC, t.id DESC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$dateFrom, $dateTo]);
    $openingRows = $stmt->fetchAll();

    foreach ($openingRows as $row) {
        $totalOpening += (float) $row['quantity'];
    }

    // STOCK IN REPORT
    $sql = "
        SELECT
            t.transaction_date,
            i.item_name,
            i.size,
            i.color,
            d.quantity,
            u.unit_name,
            u.abbreviation,
            t.remarks

        FROM inventory_transactions t

        INNER JOIN transaction_details d
            ON t.id = d.transaction_id

        INNER JOIN items i
            ON d.item_id = i.id

        INNER JOIN units u
            ON i.unit_id = u.id

        WHERE t.transaction_type = 'STOCK_IN'
          AND t.status = 'POSTED'
          AND t.transaction_date BETWEEN ? AND ?

        ORDER BY t.transaction_date DESC, t.id DESC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$dateFrom, $dateTo]);
    $stockInRows = $stmt->fetchAll();

    foreach ($stockInRows as $row) {
        $totalStockIn += (float) $row['quantity'];
    }

    // STOCK OUT REPORT
    $sql = "
        SELECT
            t.transaction_date,
            s.full_name,
            i.item_name,
            i.size,
            i.color,
            d.quantity,
            u.unit_name,
            u.abbreviation,
            t.remarks

        FROM inventory_transactions t

        INNER JOIN transaction_details d
            ON t.id = d.transaction_id

        INNER JOIN items i
            ON d.item_id = i.id

        INNER JOIN units u
            ON i.unit_id = u.id

        LEFT JOIN staff s
            ON t.staff_id = s.id

        WHERE t.transaction_type = 'STOCK_OUT'
          AND t.status = 'POSTED'
          AND t.transaction_date BETWEEN ? AND ?

        ORDER BY t.transaction_date DESC, t.id DESC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$dateFrom, $dateTo]);
    $stockOutRows = $stmt->fetchAll();

    foreach ($stockOutRows as $row) {
        $totalStockOut += (float) $row['quantity'];
    }

    // CURRENT INVENTORY SUMMARY
    // This always displays the latest current stock,
    // regardless of the selected report date range.

    $sql = "
        SELECT
            i.id,
            i.item_name,
            i.size,
            i.color,
            i.minimum_stock,
            u.unit_name,
            u.abbreviation,

            COALESCE(SUM(
                CASE
                    WHEN t.transaction_type IN (
                        'OPENING',
                        'STOCK_IN',
                        'ADJUSTMENT_IN'
                    )
                        THEN d.quantity

                    WHEN t.transaction_type IN (
                        'STOCK_OUT',
                        'ADJUSTMENT_OUT'
                    )
                        THEN -d.quantity

                    ELSE 0
                END
            ), 0) AS current_stock

        FROM items i

        INNER JOIN units u
            ON i.unit_id = u.id

        LEFT JOIN transaction_details d
            ON i.id = d.item_id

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
    $inventoryRows = $stmt->fetchAll();
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Reports | Office Supplies Inventory</title>

    <link rel="stylesheet" href="../../assets/css/style.css">
</head>

<body>

<aside class="sidebar">

    <h2>Office Supplies<br>Inventory System</h2>

    <a href="../../dashboard.php">Dashboard</a>
    <a href="../categories/index.php">Categories</a>
    <a href="../supplies/index.php">Supplies</a>
    <a href="../inventory/history.php">Inventory History</a>
    <a href="../staff/index.php">Staff</a>
    <a href="index.php" class="active">Reports</a>
    <a href="../../logout.php">Logout</a>

</aside>

<main class="main-content reports-page">

    <div class="page-header">
        <h1>Reports</h1>
        <p>View inventory reports and export individual reports.</p>
    </div>

    <?php if ($error !== ''): ?>

        <div class="alert-error">
            <?= escape($error) ?>
        </div>

    <?php else: ?>

        <!-- DATE FILTER -->
        <section class="panel filter-panel">

            <h2>Filter Reports by Date</h2>

            <form method="GET" action="index.php">

                <div class="filter-grid">

                    <div class="form-group">
                        <label for="date_from">Start Date</label>
                        <input
                            type="date"
                            name="date_from"
                            id="date_from"
                            value="<?= escape($dateFrom) ?>"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="date_to">End Date</label>
                        <input
                            type="date"
                            name="date_to"
                            id="date_to"
                            value="<?= escape($dateTo) ?>"
                            required
                        >
                    </div>

                    <button type="submit" class="btn btn-primary">
                        Apply Filter
                    </button>

                </div>

            </form>

        </section>

        <!-- SUMMARY CARDS -->
        <div class="summary-grid">

            <div class="summary-card">
                <p>Total Opening Stock</p>
                <h3><?= formatQuantity($totalOpening) ?></h3>
            </div>

            <div class="summary-card">
                <p>Total Stock In</p>
                <h3><?= formatQuantity($totalStockIn) ?></h3>
            </div>

            <div class="summary-card">
                <p>Total Stock Out</p>
                <h3><?= formatQuantity($totalStockOut) ?></h3>
            </div>

        </div>

        <p class="report-period">
            Transaction reports covering
            <strong><?= escape(date('M d, Y', strtotime($dateFrom))) ?></strong>
            to
            <strong><?= escape(date('M d, Y', strtotime($dateTo))) ?></strong>.
            Current inventory reflects the latest posted transactions.
        </p>

        <!-- OPENING STOCK REPORT -->
        <section class="panel">

            <h2>1. Opening Stock Report</h2>

            <div class="table-wrapper">

                <table>
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Supply</th>
                            <th>Quantity</th>
                            <th>Unit</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (count($openingRows) > 0): ?>

                        <?php foreach ($openingRows as $row): ?>
                            <tr>
                                <td><?= escape(date('M d, Y', strtotime($row['transaction_date']))) ?></td>

                                <td><?= escape(supplyDescription($row)) ?></td>

                                <td><?= formatQuantity($row['quantity']) ?></td>

                                <td><?= escape($row['abbreviation'] ?: $row['unit_name']) ?></td>
                            </tr>
                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="4" class="empty">
                                No opening stock records found.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>
                </table>

            </div>

        </section>

        <!-- STOCK IN REPORT -->
        <section class="panel">

            <h2>2. Stock In Report</h2>

            <div class="table-wrapper">

                <table>
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Supply</th>
                            <th>Quantity Received</th>
                            <th>Unit</th>
                            <th>Remarks</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (count($stockInRows) > 0): ?>

                        <?php foreach ($stockInRows as $row): ?>
                            <tr>
                                <td><?= escape(date('M d, Y', strtotime($row['transaction_date']))) ?></td>

                                <td><?= escape(supplyDescription($row)) ?></td>

                                <td><?= formatQuantity($row['quantity']) ?></td>

                                <td><?= escape($row['abbreviation'] ?: $row['unit_name']) ?></td>

                                <td><?= escape($row['remarks'] ?? '') ?></td>
                            </tr>
                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="5" class="empty">
                                No stock in records found.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>
                </table>

            </div>

        </section>

        <!-- STOCK OUT REPORT -->
        <section class="panel">

            <h2>3. Stock Out Report</h2>

            <div class="table-wrapper">

                <table>
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Staff Name</th>
                            <th>Supply</th>
                            <th>Quantity Released</th>
                            <th>Unit</th>
                            <th>Remarks / Purpose</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (count($stockOutRows) > 0): ?>

                        <?php foreach ($stockOutRows as $row): ?>
                            <tr>
                                <td><?= escape(date('M d, Y', strtotime($row['transaction_date']))) ?></td>

                                <td><?= escape($row['full_name'] ?? 'N/A') ?></td>

                                <td><?= escape(supplyDescription($row)) ?></td>

                                <td><?= formatQuantity($row['quantity']) ?></td>

                                <td><?= escape($row['abbreviation'] ?: $row['unit_name']) ?></td>

                                <td><?= escape($row['remarks'] ?? '') ?></td>
                            </tr>
                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="6" class="empty">
                                No stock out records found.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>
                </table>

            </div>

        </section>

        <!-- CURRENT INVENTORY SUMMARY -->
        <section class="panel">

            <h2>4. Current Inventory Summary</h2>

            <p class="report-period">
                Latest available stock based on all posted inventory transactions.
            </p>

            <div class="table-wrapper">

                <table>
                    <thead>
                        <tr>
                            <th>Supply</th>
                            <th>Current Stock</th>
                            <th>Minimum Stock</th>
                            <th>Status</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (count($inventoryRows) > 0): ?>

                        <?php foreach ($inventoryRows as $row): ?>

                            <?php
                            $currentStock = (float) $row['current_stock'];
                            $minimumStock = (float) $row['minimum_stock'];

                            $unit = $row['abbreviation'] ?: $row['unit_name'];

                            $isLowStock = $currentStock <= $minimumStock;
                            ?>

                            <tr>

                                <td><?= escape(supplyDescription($row)) ?></td>

                                <td>
                                    <?= formatQuantity($currentStock) ?>
                                    <?= escape($unit) ?>
                                </td>

                                <td>
                                    <?= formatQuantity($minimumStock) ?>
                                    <?= escape($unit) ?>
                                </td>

                                <td>
                                    <?php if ($isLowStock): ?>
                                        <span class="status low-stock">Low Stock</span>
                                    <?php else: ?>
                                        <span class="status available">Available</span>
                                    <?php endif; ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="4" class="empty">
                                No active supplies found.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>
                </table>

            </div>

        </section>

    <?php endif; ?>

    <!-- EXPORT REPORT SECTION -->
    <section class="panel export-panel">

        <h2>5. Export Report</h2>

        <p class="report-period">
            Select one report to download. You do not need to export all reports together.
        </p>

        <form action="export.php" method="GET" target="_blank">

            <div class="export-grid">

                <div class="form-group">

                    <label for="export_report_type">
                        Select Report to Export
                    </label>

                    <select
                        name="report_type"
                        id="export_report_type"
                        required
                    >
                        <option value="">-- Choose Report --</option>
                        <option value="opening">Opening Stock Report</option>
                        <option value="stock_in">Stock In Report</option>
                        <option value="stock_out">Stock Out Report</option>
                        <option value="inventory">Current Inventory Summary</option>
                    </select>

                </div>

                <div class="form-group">

                    <label for="format">File Format</label>

                    <select name="format" id="format" required>
                        <option value="excel">Excel (CSV)</option>
                        <option value="pdf">PDF</option>
                    </select>

                </div>

            </div>

            <input
                type="hidden"
                name="date_from"
                value="<?= escape($dateFrom) ?>"
            >

            <input
                type="hidden"
                name="date_to"
                value="<?= escape($dateTo) ?>"
            >

            <button type="submit" class="btn btn-primary">
                Export Selected Report
            </button>

        </form>

        <p class="export-note">
            Excel downloads are CSV files compatible with Microsoft Excel.
            PDF reports open in your browser's print window, where you can
            choose Save as PDF.
        </p>

    </section>

</main>

</body>
</html>
