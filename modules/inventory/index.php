
<?php
session_start();

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

if (!isset($_SESSION["user_id"])) {
    header("Location: ../../login.php");
    exit;
}

require_once "../../config/database.php";

$message = "";
$messageType = "";

// ======================================
// RECORD OPENING STOCK
// ======================================

if (isset($_POST["save_opening_stock"])) {

    $transactionDate = $_POST["transaction_date"] ?? "";
    $remarks = trim($_POST["remarks"] ?? "");

    $itemIds = $_POST["item_id"] ?? [];
    $quantities = $_POST["quantity"] ?? [];

    if (
        empty($itemIds) ||
        empty($quantities) ||
        count($itemIds) !== count($quantities)
    ) {
        $message = "Please add at least one supply.";
        $messageType = "error";

    } elseif (
        !DateTime::createFromFormat("Y-m-d", $transactionDate) ||
        DateTime::createFromFormat("Y-m-d", $transactionDate)->format("Y-m-d") !== $transactionDate
    ) {
        $message = "Please enter a valid transaction date.";
        $messageType = "error";

    } else {

        $validItems = [];
        $seenItems = [];
        $hasError = false;

        foreach ($itemIds as $index => $itemId) {

            $itemId = (int) $itemId;
            $quantity = $quantities[$index] ?? "";

            if (
                $itemId <= 0 ||
                !is_numeric($quantity) ||
                (float) $quantity <= 0
            ) {
                $hasError = true;
                break;
            }

            // Prevent duplicate supply entries in one form.
            if (isset($seenItems[$itemId])) {
                $hasError = true;
                break;
            }

            $seenItems[$itemId] = true;

            $validItems[] = [
                "item_id" => $itemId,
                "quantity" => (float) $quantity
            ];
        }

        if ($hasError) {

            $message = "Please check your selected supplies and quantities. Each supply should only appear once.";
            $messageType = "error";

        } else {

            try {

                $pdo->beginTransaction();

                // Check that every supply exists, is active,
                // and does not already have posted opening stock.
                $checkItem = $pdo->prepare("
                    SELECT i.id
                    FROM items i
                    WHERE i.id = ?
                      AND i.is_active = 1
                      AND NOT EXISTS (
                          SELECT 1
                          FROM transaction_details td
                          INNER JOIN inventory_transactions it
                              ON td.transaction_id = it.id
                          WHERE td.item_id = i.id
                            AND it.transaction_type = 'OPENING'
                            AND it.status = 'POSTED'
                      )
                ");

                foreach ($validItems as $item) {

                    $checkItem->execute([$item["item_id"]]);

                    if (!$checkItem->fetch()) {
                        throw new Exception(
                            "One or more selected supplies are invalid or already have opening stock recorded."
                        );
                    }
                }

                // Generate a unique transaction number.
                $transactionNumber =
                    "OPN-" .
                    date("YmdHis") .
                    "-" .
                    random_int(100, 999);

                // Create the opening stock transaction.
                $stmt = $pdo->prepare("
                    INSERT INTO inventory_transactions (
                        transaction_number,
                        transaction_type,
                        transaction_date,
                        staff_id,
                        user_id,
                        academic_period_id,
                        reference_number,
                        remarks,
                        status
                    )
                    VALUES (?, 'OPENING', ?, NULL, ?, NULL, NULL, ?, 'POSTED')
                ");

                $stmt->execute([
                    $transactionNumber,
                    $transactionDate,
                    $_SESSION["user_id"],
                    $remarks
                ]);

                $transactionId = $pdo->lastInsertId();

                // Save each supply and its quantity.
                $detailStmt = $pdo->prepare("
                    INSERT INTO transaction_details (
                        transaction_id,
                        item_id,
                        quantity
                    )
                    VALUES (?, ?, ?)
                ");

                foreach ($validItems as $item) {

                    $detailStmt->execute([
                        $transactionId,
                        $item["item_id"],
                        $item["quantity"]
                    ]);
                }

                $pdo->commit();

                header("Location: index.php?success=1");
                exit;

            } catch (Exception $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $message = $e instanceof PDOException
                    ? "Unable to save opening stock. Please check your entries and try again."
                    : $e->getMessage();

                $messageType = "error";
            }
        }
    }
}

// ======================================
// SUCCESS MESSAGE
// ======================================

if (isset($_GET["success"])) {
    $message = "Opening stock recorded successfully!";
    $messageType = "success";
}

// ======================================
// GET AVAILABLE SUPPLIES FOR OPENING STOCK
// ======================================

$stmt = $pdo->query("
    SELECT
        i.id,
        i.item_name,
        i.size,
        i.color,
        u.unit_name,
        u.abbreviation
    FROM items i
    INNER JOIN units u ON i.unit_id = u.id
    WHERE i.is_active = 1
      AND NOT EXISTS (
          SELECT 1
          FROM transaction_details td
          INNER JOIN inventory_transactions it
              ON td.transaction_id = it.id
          WHERE td.item_id = i.id
            AND it.transaction_type = 'OPENING'
            AND it.status = 'POSTED'
      )
    ORDER BY i.item_name ASC
");

$availableItems = $stmt->fetchAll();

// ======================================
// GET CURRENT INVENTORY
// ======================================

$stmt = $pdo->query("
    SELECT
        i.id,
        i.item_name,
        i.size,
        i.color,
        i.minimum_stock,
        u.unit_name,
        u.abbreviation,

        COALESCE(
            SUM(
                CASE
                    WHEN it.transaction_type IN (
                        'OPENING',
                        'STOCK_IN',
                        'ADJUSTMENT_IN'
                    )
                    THEN td.quantity

                    WHEN it.transaction_type IN (
                        'STOCK_OUT',
                        'ADJUSTMENT_OUT'
                    )
                    THEN -td.quantity

                    ELSE 0
                END
            ),
            0
        ) AS current_stock

    FROM items i

    INNER JOIN units u ON i.unit_id = u.id

    LEFT JOIN transaction_details td
        ON i.id = td.item_id

    LEFT JOIN inventory_transactions it
        ON td.transaction_id = it.id
        AND it.status = 'POSTED'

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
");

$inventoryList = $stmt->fetchAll();

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Inventory Management | Office Supplies Inventory</title>

    <link rel="stylesheet" href="../../assets/css/style.css">

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f4f6f9;
            color: #333;
        }

        /* SIDEBAR */

        .sidebar {
            width: 240px;
            height: 100vh;
            background: #1e3a5f;
            position: fixed;
            top: 0;
            left: 0;
            padding: 25px 15px;
            color: white;
        }

        .sidebar h2 {
            text-align: center;
            margin-bottom: 35px;
            font-size: 21px;
        }

        .sidebar a {
            display: block;
            padding: 13px 15px;
            color: white;
            text-decoration: none;
            border-radius: 6px;
            margin-bottom: 7px;
            transition: 0.2s;
        }

        .sidebar a:hover,
        .sidebar a.active {
            background: #34577e;
        }

        /* MAIN CONTENT */

        .main {
            margin-left: 240px;
            padding: 30px;
        }

        .topbar {
            margin-bottom: 25px;
        }

        .topbar h1 {
            margin: 0;
            color: #1e3a5f;
            font-size: 27px;
        }

        .subtitle {
            color: #777;
            font-size: 14px;
            margin-top: 8px;
        }

        /* PANELS */

        .panel {
            background: white;
            padding: 25px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
            margin-bottom: 25px;
        }

        .panel h2 {
            color: #1e3a5f;
            font-size: 20px;
            margin-top: 0;
            margin-bottom: 20px;
        }

        /* FORM */

        label {
            display: block;
            margin-bottom: 8px;
            font-weight: bold;
            font-size: 14px;
        }

        input[type="text"],
        input[type="date"],
        input[type="number"],
        select,
        textarea {
            width: 100%;
            padding: 11px 12px;
            border: 1px solid #ccc;
            border-radius: 5px;
            font-size: 14px;
            font-family: Arial, sans-serif;
        }

        input:focus,
        select:focus,
        textarea:focus {
            outline: none;
            border-color: #1e3a5f;
        }

        .form-group {
            margin-bottom: 18px;
        }

        .date-field {
            max-width: 300px;
        }

        textarea {
            resize: vertical;
            min-height: 80px;
        }

        /* ITEM ROWS */

        .item-row {
            display: grid;
            grid-template-columns: 2fr 1fr auto;
            gap: 12px;
            align-items: end;
            margin-bottom: 15px;
            padding: 15px;
            background: #f8fafc;
            border: 1px solid #e5e7eb;
            border-radius: 6px;
        }

        .item-row .form-group {
            margin-bottom: 0;
        }

        .remove-btn {
            background: #fee2e2;
            color: #b91c1c;
            padding: 11px 14px;
            margin-bottom: 0;
        }

        .remove-btn:hover {
            background: #fecaca;
        }

        /* BUTTONS */

        button {
            border: none;
            cursor: pointer;
            border-radius: 5px;
            padding: 11px 17px;
            font-size: 14px;
            transition: 0.2s;
        }

        .primary-btn {
            background: #1e3a5f;
            color: white;
        }

        .primary-btn:hover {
            background: #34577e;
        }

        .add-btn {
            background: #e0edff;
            color: #1e3a5f;
            margin-bottom: 20px;
        }

        .add-btn:hover {
            background: #c9ddfa;
        }

        /* TABLE */

        .table-container {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
        }

        th {
            background: #1e3a5f;
            color: white;
            text-align: left;
            padding: 13px;
            white-space: nowrap;
        }

        td {
            padding: 13px;
            border-bottom: 1px solid #e5e7eb;
        }

        tr:hover td {
            background: #f8fafc;
        }

        .stock-low {
            color: #dc2626;
            font-weight: bold;
        }

        .stock-ok {
            color: #047857;
            font-weight: bold;
        }

        /* ALERTS */

        .alert {
            padding: 13px 16px;
            border-radius: 5px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .alert.success {
            background: #d1fae5;
            color: #065f46;
        }

        .alert.error {
            background: #fee2e2;
            color: #991b1b;
        }

        .empty {
            text-align: center;
            color: #777;
            padding: 25px;
        }

        .help-text {
            font-size: 13px;
            color: #777;
            margin-top: 6px;
        }

        @media (max-width: 700px) {

            .sidebar {
                width: 100%;
                height: auto;
                position: relative;
            }

            .main {
                margin-left: 0;
                padding: 20px;
            }

            .item-row {
                grid-template-columns: 1fr;
            }

            .date-field {
                max-width: 100%;
            }
        }

    </style>

</head>

<body>

<!-- SIDEBAR -->

<div class="sidebar">

    <h2>Office Supplies</h2>

    <a href="../../dashboard.php">Dashboard</a>

    <a href="../categories/index.php">Categories</a>

    <a href="../supplies/index.php">Supplies</a>

    <a href="../inventory/history.php">Inventory History</a>

    <a href="../staff/index.php">Staff</a>

    <a href="../reports/index.php">Reports</a>

    <a href="../../logout.php">Logout</a>

</div>

<!-- MAIN CONTENT -->

<div class="main">

    <div class="topbar">

        <h1>Inventory Management</h1>

        <p class="subtitle">
            Manage your office supplies inventory and stock quantities.
        </p>

    </div>

    <?php if ($message !== ""): ?>

        <div class="alert <?php echo htmlspecialchars($messageType); ?>">

            <?php echo htmlspecialchars($message); ?>

        </div>

    <?php endif; ?>


    <!-- OPENING STOCK FORM -->

    <div class="panel">

        <h2>Record Opening Stock</h2>

        <p class="subtitle">
            Enter the existing quantities of your office supplies to establish your starting inventory.
        </p>

        <?php if (count($availableItems) > 0): ?>

            <form method="POST">

                <div class="form-group date-field">

                    <label for="transaction_date">
                        Transaction Date
                    </label>

                    <input
                        type="date"
                        id="transaction_date"
                        name="transaction_date"
                        value="<?php echo date("Y-m-d"); ?>"
                        required
                    >

                </div>

                <div class="form-group">

                    <label>Supplies and Quantities</label>

                    <div id="item-container">

                        <div class="item-row">

                            <div class="form-group">

                                <label>Supply</label>

                                <select name="item_id[]" required>

                                    <option value="">
                                        Select Supply
                                    </option>

                                    <?php foreach ($availableItems as $item): ?>

                                        <option value="<?php echo (int) $item["id"]; ?>">

                                            <?php
                                            echo htmlspecialchars($item["item_name"]);

                                            if (!empty($item["size"])) {
                                                echo " - " . htmlspecialchars($item["size"]);
                                            }

                                            if (!empty($item["color"])) {
                                                echo " - " . htmlspecialchars($item["color"]);
                                            }

                                            echo " (" . htmlspecialchars($item["unit_name"]) . ")";
                                            ?>

                                        </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>

                            <div class="form-group">

                                <label>Quantity</label>

                                <input
                                    type="number"
                                    name="quantity[]"
                                    min="0.01"
                                    step="0.01"
                                    placeholder="Enter quantity"
                                    required
                                >

                            </div>

                            <button
                                type="button"
                                class="remove-btn"
                                onclick="removeRow(this)"
                                disabled
                            >
                                Remove
                            </button>

                        </div>

                    </div>

                </div>

                <button
                    type="button"
                    class="add-btn"
                    onclick="addRow()"
                >
                    + Add Another Supply
                </button>

                <div class="form-group">

                    <label for="remarks">
                        Remarks (Optional)
                    </label>

                    <textarea
                        id="remarks"
                        name="remarks"
                        placeholder="Enter additional notes..."
                    ></textarea>

                </div>

                <button
                    type="submit"
                    name="save_opening_stock"
                    class="primary-btn"
                    onclick="return confirm('Are you sure you want to record this opening stock?');"
                >
                    Save Opening Stock
                </button>

            </form>

        <?php else: ?>

            <p class="empty">
                All active supplies already have opening stock recorded,
                or no active supplies are available.
            </p>

        <?php endif; ?>

    </div>


    <!-- CURRENT INVENTORY -->

    <div class="panel">

        <h2>Current Inventory</h2>

        <p class="subtitle">
            Current stock quantities based on all posted inventory transactions.
        </p>

        <div class="table-container">

            <table>

                <thead>

                    <tr>
                        <th>Supply Name</th>
                        <th>Size</th>
                        <th>Color</th>
                        <th>Unit</th>
                        <th>Available Stock</th>
                        <th>Minimum Stock</th>
                        <th>Status</th>
                    </tr>

                </thead>

                <tbody>

                    <?php if (count($inventoryList) > 0): ?>

                        <?php foreach ($inventoryList as $item): ?>

                            <?php
                            $currentStock = (float) $item["current_stock"];
                            $minimumStock = (float) $item["minimum_stock"];

                            $isLow = $currentStock <= $minimumStock;
                            ?>

                            <tr>

                                <td>
                                    <?php echo htmlspecialchars($item["item_name"]); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($item["size"] ?? "-") ?: "-"; ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($item["color"] ?? "-") ?: "-"; ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($item["unit_name"]); ?>
                                </td>

                                <td>
                                    <?php echo number_format($currentStock, 2); ?>
                                    <?php echo htmlspecialchars($item["abbreviation"] ?? ""); ?>
                                </td>

                                <td>
                                    <?php echo number_format($minimumStock, 2); ?>
                                </td>

                                <td>

                                    <?php if ($isLow): ?>

                                        <span class="stock-low">
                                            Low Stock
                                        </span>

                                    <?php else: ?>

                                        <span class="stock-ok">
                                            Sufficient
                                        </span>

                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>

                            <td colspan="7" class="empty">
                                No supplies available.
                            </td>

                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>


<!-- ITEM ROW JAVASCRIPT -->

<template id="item-options">

    <option value="">Select Supply</option>

    <?php foreach ($availableItems as $item): ?>

        <option value="<?php echo (int) $item["id"]; ?>">

            <?php
            echo htmlspecialchars($item["item_name"]);

            if (!empty($item["size"])) {
                echo " - " . htmlspecialchars($item["size"]);
            }

            if (!empty($item["color"])) {
                echo " - " . htmlspecialchars($item["color"]);
            }

            echo " (" . htmlspecialchars($item["unit_name"]) . ")";
            ?>

        </option>

    <?php endforeach; ?>

</template>

<script>

function addRow() {

    const container = document.getElementById("item-container");

    const row = document.createElement("div");

    row.className = "item-row";

    const options = document.getElementById("item-options").innerHTML;

    row.innerHTML = `
        <div class="form-group">

            <label>Supply</label>

            <select name="item_id[]" required>
                ${options}
            </select>

        </div>

        <div class="form-group">

            <label>Quantity</label>

            <input
                type="number"
                name="quantity[]"
                min="0.01"
                step="0.01"
                placeholder="Enter quantity"
                required
            >

        </div>

        <button
            type="button"
            class="remove-btn"
            onclick="removeRow(this)"
        >
            Remove
        </button>
    `;

    container.appendChild(row);

    updateRemoveButtons();
}


function removeRow(button) {

    button.closest(".item-row").remove();

    updateRemoveButtons();
}


function updateRemoveButtons() {

    const rows = document.querySelectorAll(".item-row");

    rows.forEach(function(row) {

        const button = row.querySelector(".remove-btn");

        button.disabled = rows.length === 1;

    });

}

</script>

</body>
</html>
