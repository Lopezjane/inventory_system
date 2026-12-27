
<?php
session_start();

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

if (!isset($_SESSION['user_id'])) {
    header("Location: ../../login.php");
    exit;
}

require_once "../../config/database.php";

// Get filters
$search = trim($_GET['search'] ?? '');
$type = $_GET['type'] ?? '';
$status = $_GET['status'] ?? '';
$dateFrom = $_GET['date_from'] ?? '';
$dateTo = $_GET['date_to'] ?? '';

$allowedTypes = [
    'OPENING',
    'STOCK_IN',
    'STOCK_OUT',
    'ADJUSTMENT_IN',
    'ADJUSTMENT_OUT'
];

$allowedStatuses = ['POSTED', 'VOID'];

// Validate filters
if (!in_array($type, $allowedTypes, true)) {
    $type = '';
}

if (!in_array($status, $allowedStatuses, true)) {
    $status = '';
}

if (
    $dateFrom !== '' &&
    (
        !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom) ||
        !checkdate(
            (int) substr($dateFrom, 5, 2),
            (int) substr($dateFrom, 8, 2),
            (int) substr($dateFrom, 0, 4)
        )
    )
) {
    $dateFrom = '';
}

if (
    $dateTo !== '' &&
    (
        !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo) ||
        !checkdate(
            (int) substr($dateTo, 5, 2),
            (int) substr($dateTo, 8, 2),
            (int) substr($dateTo, 0, 4)
        )
    )
) {
    $dateTo = '';
}

if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
    $dateError = "The starting date cannot be later than the ending date.";
} else {
    $dateError = '';
}

// Build transaction query
$sql = "
    SELECT
        t.id,
        t.transaction_number,
        t.transaction_type,
        t.transaction_date,
        t.reference_number,
        t.remarks,
        t.status,
        s.full_name
    FROM inventory_transactions t
    LEFT JOIN staff s ON t.staff_id = s.id
    WHERE 1 = 1
";

$params = [];

if ($type !== '') {
    $sql .= " AND t.transaction_type = ?";
    $params[] = $type;
}

if ($status !== '') {
    $sql .= " AND t.status = ?";
    $params[] = $status;
}

if ($dateFrom !== '') {
    $sql .= " AND t.transaction_date >= ?";
    $params[] = $dateFrom;
}

if ($dateTo !== '') {
    $sql .= " AND t.transaction_date <= ?";
    $params[] = $dateTo;
}

// Search transaction number, staff name, or supply name
if ($search !== '') {
    $sql .= "
        AND (
            t.transaction_number LIKE ?
            OR s.full_name LIKE ?
            OR EXISTS (
                SELECT 1
                FROM transaction_details sd
                INNER JOIN items si ON sd.item_id = si.id
                WHERE sd.transaction_id = t.id
                  AND si.item_name LIKE ?
            )
        )
    ";

    $searchValue = "%" . $search . "%";

    $params[] = $searchValue;
    $params[] = $searchValue;
    $params[] = $searchValue;
}

$sql .= " ORDER BY t.transaction_date DESC, t.id DESC";

$transactions = [];

if ($dateError === '') {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $transactions = $stmt->fetchAll();
}

// Get transaction details
$detailStmt = $pdo->prepare("
    SELECT
        d.quantity,
        i.item_name,
        i.size,
        i.color,
        u.unit_name,
        u.abbreviation
    FROM transaction_details d
    INNER JOIN items i ON d.item_id = i.id
    INNER JOIN units u ON i.unit_id = u.id
    WHERE d.transaction_id = ?
    ORDER BY i.item_name ASC
");

function displayTransactionType($type)
{
    $labels = [
        'OPENING' => 'Opening Stock',
        'STOCK_IN' => 'Stock In',
        'STOCK_OUT' => 'Stock Out',
        'ADJUSTMENT_IN' => 'Adjustment In',
        'ADJUSTMENT_OUT' => 'Adjustment Out'
    ];

    return $labels[$type] ?? $type;
}

function escape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Inventory History | Office Supplies Inventory</title>

    <link rel="stylesheet" href="../../assets/css/style.css">
    
</head>

<body>

<aside class="sidebar">

    <h2>Office Supplies<br>Inventory System</h2>

    <a href="../../dashboard.php">Dashboard</a>
    <a href="../categories/index.php">Categories</a>
    <a href="../supplies/index.php">Supplies</a>
    <a href="history.php" class="active">Inventory History</a>
    <a href="../staff/index.php">Staff</a>
    <a href="../reports/index.php">Reports</a>
    <a href="../../logout.php">Logout</a>

</aside>

<main class="main-content">

    <div class="page-header">
        <h1>Inventory History</h1>
        <p>View and track all recorded inventory transactions.</p>
    </div>

    <?php if ($dateError !== ''): ?>
        <div class="alert-error">
            <?= escape($dateError) ?>
        </div>
    <?php endif; ?>

    <section class="panel">

        <h2>Search and Filter Transactions</h2>

        <form method="GET">

            <div class="filter-grid">

                <div class="form-group">
                    <label>Search</label>
                    <input
                        type="text"
                        name="search"
                        value="<?= escape($search) ?>"
                        placeholder="Transaction, supply, or staff name"
                    >
                </div>

                <div class="form-group">
                    <label>Transaction Type</label>
                    <select name="type">
                        <option value="">All Types</option>

                        <option value="OPENING" <?= $type === 'OPENING' ? 'selected' : '' ?>>
                            Opening Stock
                        </option>

                        <option value="STOCK_IN" <?= $type === 'STOCK_IN' ? 'selected' : '' ?>>
                            Stock In
                        </option>

                        <option value="STOCK_OUT" <?= $type === 'STOCK_OUT' ? 'selected' : '' ?>>
                            Stock Out
                        </option>

                        <option value="ADJUSTMENT_IN" <?= $type === 'ADJUSTMENT_IN' ? 'selected' : '' ?>>
                            Adjustment In
                        </option>

                        <option value="ADJUSTMENT_OUT" <?= $type === 'ADJUSTMENT_OUT' ? 'selected' : '' ?>>
                            Adjustment Out
                        </option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Status</label>
                    <select name="status">
                        <option value="">All Statuses</option>
                        <option value="POSTED" <?= $status === 'POSTED' ? 'selected' : '' ?>>
                            Posted
                        </option>
                        <option value="VOID" <?= $status === 'VOID' ? 'selected' : '' ?>>
                            Void
                        </option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Date From</label>
                    <input
                        type="date"
                        name="date_from"
                        value="<?= escape($dateFrom) ?>"
                    >
                </div>

                <div class="form-group">
                    <label>Date To</label>
                    <input
                        type="date"
                        name="date_to"
                        value="<?= escape($dateTo) ?>"
                    >
                </div>

            </div>

            <div style="margin-top: 18px; display: flex; gap: 10px;">

                <button type="submit" class="btn-primary">
                    Search / Filter
                </button>

                <a href="history.php" class="btn btn-reset">
                    Reset Filters
                </a>

            </div>

        </form>

    </section>

    <section class="panel">

        <h2>Transaction Records</h2>

        <p class="record-count">
            Total records found: <?= count($transactions) ?>
        </p>

        <div class="table-container">

            <table>

                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Type</th>
                        <th>Staff</th>
                        <th>Status</th>
                        <th>Details</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (count($transactions) > 0): ?>

                    <?php foreach ($transactions as $transaction): ?>

                        <?php
                        $detailStmt->execute([$transaction['id']]);
                        $transactionDetails = $detailStmt->fetchAll();
                        ?>

                        <tr>

                            <td>
                                <?= date('M d, Y', strtotime($transaction['transaction_date'])) ?>
                            </td>

                            <td>
                                <span class="type-label">
                                    <?= escape(displayTransactionType($transaction['transaction_type'])) ?>
                                </span>
                            </td>

                            <td>
                                <?= escape($transaction['full_name'] ?? 'N/A') ?>
                            </td>

                            <td>
                                <?php if ($transaction['status'] === 'POSTED'): ?>
                                    <span class="status posted">POSTED</span>
                                <?php else: ?>
                                    <span class="status void">VOID</span>
                                <?php endif; ?>
                            </td>

                            <td>

                                <details>
                                    <summary>View Supplies</summary>

                                    <table class="detail-table">

                                        <thead>
                                            <tr>
                                                <th>Supply</th>
                                                <th>Quantity</th>
                                            </tr>
                                        </thead>

                                        <tbody>

                                            <?php foreach ($transactionDetails as $detail): ?>

                                                <tr>
                                                    <td>
                                                        <?= escape(
                                                            $detail['item_name'] .
                                                            ($detail['size'] ? ' - ' . $detail['size'] : '') .
                                                            ($detail['color'] ? ' - ' . $detail['color'] : '')
                                                        ) ?>
                                                    </td>

                                                    <td>
                                                        <?= number_format((float) $detail['quantity'], 2) ?>
                                                        <?= escape($detail['abbreviation'] ?: $detail['unit_name']) ?>
                                                    </td>
                                                </tr>

                                            <?php endforeach; ?>

                                        </tbody>

                                    </table>

                                    <?php if (!empty($transaction['remarks'])): ?>
                                        <p style="margin-top: 10px; font-size: 12px;">
                                            <strong>Remarks:</strong>
                                            <?= escape($transaction['remarks']) ?>
                                        </p>
                                    <?php endif; ?>

                                </details>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="5" class="empty-message">
                            No inventory transactions found.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</main>

</body>
</html>
