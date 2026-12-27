
<?php

session_start();

// Prevent browser from caching the dashboard
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: 0");

// Check if administrator is logged in
if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

require_once "config/database.php";

// Get total registered supplies
$stmt = $pdo->query("
    SELECT COUNT(*)
    FROM items
    WHERE is_active = 1
");

$totalSupplies = $stmt->fetchColumn();


// Calculate current stock per item
$stockQuery = "
    SELECT
        i.id,
        i.minimum_stock,

        COALESCE(
            SUM(
                CASE
                    WHEN t.transaction_type IN
                        ('OPENING', 'STOCK_IN', 'ADJUSTMENT_IN')
                    THEN td.quantity

                    WHEN t.transaction_type IN
                        ('STOCK_OUT', 'ADJUSTMENT_OUT')
                    THEN -td.quantity

                    ELSE 0
                END
            ), 0
        ) AS current_stock

    FROM items i

    LEFT JOIN transaction_details td
        ON i.id = td.item_id

    LEFT JOIN inventory_transactions t
        ON td.transaction_id = t.id
        AND t.status = 'POSTED'

    WHERE i.is_active = 1

    GROUP BY i.id, i.minimum_stock
";

$stmt = $pdo->query($stockQuery);
$stockItems = $stmt->fetchAll();

$totalAvailableStock = 0;
$lowStock = 0;
$outOfStock = 0;

foreach ($stockItems as $item) {

    $quantity = (float) $item["current_stock"];
    $minimum = (float) $item["minimum_stock"];

    $totalAvailableStock += $quantity;

    if ($quantity <= 0) {
        $outOfStock++;
    } elseif ($quantity <= $minimum) {
        $lowStock++;
    }
}


// Get total registered staff
$stmt = $pdo->query("
    SELECT COUNT(*)
    FROM staff
    WHERE is_active = 1
");

$totalStaff = $stmt->fetchColumn();


// Get recent transactions
$stmt = $pdo->query("
    SELECT
        t.transaction_type,
        t.transaction_date,
        s.full_name AS staff_name

    FROM inventory_transactions t

    LEFT JOIN staff s
        ON t.staff_id = s.id

    WHERE t.status = 'POSTED'

    ORDER BY t.transaction_date DESC, t.id DESC

    LIMIT 5
");

$recentTransactions = $stmt->fetchAll();


// Monthly Stock In and Stock Out transaction graph
$chartLabels = [];
$chartStockIn = [];
$chartStockOut = [];

$monthlyData = [];

$startMonth = new DateTime('first day of this month');
$startMonth->modify('-5 months');

$chartStartDate = $startMonth->format('Y-m-01');

$stmt = $pdo->prepare("
    SELECT
        DATE_FORMAT(t.transaction_date, '%Y-%m') AS month_key,

        COUNT(DISTINCT CASE
            WHEN t.transaction_type = 'STOCK_IN'
            THEN t.id
        END) AS stock_in_count,

        COUNT(DISTINCT CASE
            WHEN t.transaction_type = 'STOCK_OUT'
            THEN t.id
        END) AS stock_out_count

    FROM inventory_transactions t

    WHERE t.status = 'POSTED'
      AND t.transaction_date >= ?
      AND t.transaction_date <= CURDATE()

    GROUP BY DATE_FORMAT(t.transaction_date, '%Y-%m')

    ORDER BY month_key ASC
");

$stmt->execute([$chartStartDate]);

foreach ($stmt->fetchAll() as $row) {
    $monthlyData[$row['month_key']] = $row;
}

for ($i = 0; $i < 6; $i++) {

    $month = clone $startMonth;
    $month->modify("+$i months");

    $key = $month->format('Y-m');

    $chartLabels[] = $month->format('M Y');

    $chartStockIn[] = isset($monthlyData[$key])
        ? (int) $monthlyData[$key]['stock_in_count']
        : 0;

    $chartStockOut[] = isset($monthlyData[$key])
        ? (int) $monthlyData[$key]['stock_out_count']
        : 0;
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Dashboard | Office Supplies Inventory</title>

    <link rel="stylesheet" href="assets/css/style.css">

</head>

<body>

    <!-- SIDEBAR -->
    <aside class="sidebar">

        <h2>Office Supplies<br>Inventory System</h2>

        <a href="dashboard.php" class="active">
            Dashboard
        </a>

        <a href="modules/categories/index.php">
            Categories
        </a>

        <a href="modules/supplies/index.php">
            Supplies
        </a>

        <a href="modules/inventory/history.php">
            Inventory History
        </a>

        <a href="modules/staff/index.php">
            Staff
        </a>

        <a href="modules/reports/index.php">
            Reports
        </a>

        <div class="logout">

            <a href="logout.php">
                Logout
            </a>

        </div>

    </aside>


    <!-- MAIN CONTENT -->
    <main class="main-content">

        <!-- TOPBAR -->
        <div class="topbar">

            <h1>Dashboard</h1>

            <div class="admin-info">
                Administrator:
                <strong>
                    <?php echo htmlspecialchars($_SESSION["full_name"]); ?>
                </strong>
            </div>

        </div>


        <!-- WELCOME MESSAGE -->
        <div class="welcome">

            <h2>
                Welcome back,
                <?php echo htmlspecialchars($_SESSION["full_name"]); ?>!
            </h2>

            <p>
                Here's an overview of your office supplies inventory.
            </p>

        </div>


        <!-- DASHBOARD CARDS -->
        <div class="cards">

            <!-- REGISTERED SUPPLIES -->
            <a href="modules/supplies/index.php" class="card-link">

                <div class="card">

                    <h3>Registered Supplies</h3>

                    <p>
                        <?php echo number_format($totalSupplies); ?>
                    </p>

                </div>

            </a>


            <!-- AVAILABLE STOCK -->
            <a href="modules/supplies/index.php" class="card-link">

                <div class="card">

                    <h3>Available Stock (Total Units)</h3>

                    <p>
                        <?php echo number_format($totalAvailableStock, 2); ?>
                    </p>

                </div>

            </a>


            <!-- LOW STOCK -->
            <a href="modules/supplies/index.php" class="card-link">

                <div class="card low">

                    <h3>Low Stock Items</h3>

                    <p>
                        <?php echo number_format($lowStock); ?>
                    </p>

                </div>

            </a>


            <!-- OUT OF STOCK -->
            <a href="modules/supplies/index.php" class="card-link">

                <div class="card out">

                    <h3>Out of Stock Items</h3>

                    <p>
                        <?php echo number_format($outOfStock); ?>
                    </p>

                </div>

            </a>

        </div>

        <!-- MONTHLY TRANSACTION GRAPH -->
        <div class="chart-section">

            <h2>Monthly Stock In vs. Stock Out</h2>

            <p class="chart-description">
                Comparison of Stock In and Stock Out transactions
                over the last six months.
            </p>

            <div class="chart-container">

                <canvas id="transactionChart"></canvas>

            </div>

        </div>


        <!-- RECENT TRANSACTIONS -->
        <div class="section">

            <h2>Recent Transactions</h2>

            <div class="table-wrapper">

                <table>

                    <thead>

                        <tr>
                            <th>Type</th>
                            <th>Date</th>
                            <th>Recipient / Staff</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if (count($recentTransactions) > 0): ?>

                            <?php foreach ($recentTransactions as $transaction): ?>

                                <tr>

                                    <td class="type">

                                        <?php
                                        $type = $transaction["transaction_type"];

                                        $typeClass = str_contains($type, "OUT")
                                            ? "stock-out"
                                            : "stock-in";
                                        ?>

                                        <span class="<?php echo $typeClass; ?>">
                                            <?php echo htmlspecialchars($type); ?>
                                        </span>

                                    </td>

                                    <td>

                                        <?php
                                        echo htmlspecialchars(
                                            date(
                                                "M d, Y",
                                                strtotime($transaction["transaction_date"])
                                            )
                                        );
                                        ?>

                                    </td>

                                    <td>

                                        <?php
                                        echo htmlspecialchars(
                                            $transaction["staff_name"] ?? "N/A"
                                        );
                                        ?>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>

                                <td colspan="3" class="empty">
                                    No transactions recorded yet.
                                </td>

                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </main>


    <!-- CHART.JS -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <script>

        const chartLabels = <?php echo json_encode($chartLabels); ?>;

        const stockInData = <?php echo json_encode($chartStockIn); ?>;

        const stockOutData = <?php echo json_encode($chartStockOut); ?>;

        const ctx = document.getElementById('transactionChart');

        new Chart(ctx, {

            type: 'bar',

            data: {

                labels: chartLabels,

                datasets: [

                    {
                        label: 'Stock In',
                        data: stockInData,
                        backgroundColor: '#198754',
                        borderRadius: 5
                    },

                    {
                        label: 'Stock Out',
                        data: stockOutData,
                        backgroundColor: '#dc3545',
                        borderRadius: 5
                    }

                ]

            },

            options: {

                responsive: true,

                maintainAspectRatio: false,

                plugins: {

                    legend: {
                        position: 'top'
                    }

                },

                scales: {

                    y: {

                        beginAtZero: true,

                        ticks: {
                            precision: 0
                        },

                        title: {
                            display: true,
                            text: 'Number of Transactions'
                        }

                    }

                }

            }

        });

    </script>

</body>

</html>
