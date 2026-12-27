
<?php
session_start();

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: 0");

if (!isset($_SESSION["user_id"])) {
    header("Location: ../../login.php");
    exit;
}

require_once "../../config/database.php";

$message = "";
$messageType = "";
$showAddForm = false;
$showOpeningStockForm = false;
$showStockInForm = false;
$showStockOutForm = false;

// ======================================
// HELPER FUNCTIONS
// ======================================

function getCurrentStock($pdo, $itemId)
{
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(
            CASE
                WHEN t.transaction_type IN ('OPENING', 'STOCK_IN', 'ADJUSTMENT_IN')
                    THEN d.quantity
                WHEN t.transaction_type IN ('STOCK_OUT', 'ADJUSTMENT_OUT')
                    THEN -d.quantity
                ELSE 0
            END
        ), 0)
        FROM transaction_details d
        INNER JOIN inventory_transactions t ON d.transaction_id = t.id
        WHERE d.item_id = ?
          AND t.status = 'POSTED'
    ");

    $stmt->execute([$itemId]);
    return (float) $stmt->fetchColumn();
}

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

// ======================================
// ADD SUPPLY
// ======================================

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_supply"])) {

    $showAddForm = true;

    $itemName = trim($_POST["item_name"] ?? "");
    $categoryId = (int) ($_POST["category_id"] ?? 0);
    $unitId = (int) ($_POST["unit_id"] ?? 0);
    $size = trim($_POST["size"] ?? "");
    $color = trim($_POST["color"] ?? "");
    $specification = trim($_POST["specification"] ?? "");
    $minimumStock = $_POST["minimum_stock"] ?? "0";

    if ($itemName === "" || $categoryId <= 0 || $unitId <= 0) {
        $message = "Please complete the required fields.";
        $messageType = "error";

    } elseif (
        !is_numeric($minimumStock) ||
        !is_finite((float)$minimumStock) ||
        (float)$minimumStock < 0
    ) {
        $message = "Minimum stock must be a valid number.";
        $messageType = "error";

    } else {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO items (
                    item_name, category_id, unit_id, size,
                    color, specification, minimum_stock, is_active
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, 1)
            ");

            $stmt->execute([
                $itemName,
                $categoryId,
                $unitId,
                $size !== "" ? $size : null,
                $color !== "" ? $color : null,
                $specification !== "" ? $specification : null,
                $minimumStock
            ]);

            header("Location: index.php?success=added");
            exit;

        } catch (PDOException $e) {
            $message = "Unable to save the supply. Please check your entries.";
            $messageType = "error";
        }
    }
}

// ======================================
// DELETE SUPPLY
// ======================================

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["delete_supply"])) {

    $itemId = (int) ($_POST["item_id"] ?? 0);

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM transaction_details
        WHERE item_id = ?
    ");

    $stmt->execute([$itemId]);

    if ((int)$stmt->fetchColumn() > 0) {
        $message = "This supply cannot be deleted because it already has inventory transactions.";
        $messageType = "error";

    } else {
        $stmt = $pdo->prepare("DELETE FROM items WHERE id = ?");
        $stmt->execute([$itemId]);

        header("Location: index.php?success=deleted");
        exit;
    }
}

// ======================================
// OPENING STOCK
// ======================================

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["save_opening_stock"])) {

    $showOpeningStockForm = true;

    $transactionDate = $_POST["opening_date"] ?? "";
    $remarks = trim($_POST["opening_remarks"] ?? "");

    $itemIds = $_POST["opening_item_id"] ?? [];
    $quantities = $_POST["opening_quantity"] ?? [];

    if (!validDate($transactionDate)) {

        $message = "Please enter a valid Opening Stock date.";
        $messageType = "error";

    } elseif (
        !is_array($itemIds) ||
        !is_array($quantities) ||
        count($itemIds) === 0 ||
        count($itemIds) !== count($quantities)
    ) {

        $message = "Please add at least one supply.";
        $messageType = "error";

    } else {

        $details = [];
        $seenItems = [];
        $hasError = false;

        foreach ($itemIds as $index => $itemId) {

            $itemId = filter_var($itemId, FILTER_VALIDATE_INT);
            $quantity = $quantities[$index] ?? "";

            if (
                !$itemId ||
                !is_numeric($quantity) ||
                !is_finite((float)$quantity) ||
                (float)$quantity <= 0
            ) {
                $hasError = true;
                break;
            }

            if (isset($seenItems[$itemId])) {
                $hasError = true;
                break;
            }

            $seenItems[$itemId] = true;

            $details[] = [
                "item_id" => $itemId,
                "quantity" => (float)$quantity
            ];
        }

        if ($hasError) {

            $message = "Please select valid supplies and quantities. Each supply should only appear once.";
            $messageType = "error";

        } else {

            try {

                $pdo->beginTransaction();

                $uniqueIds = array_column($details, "item_id");
                sort($uniqueIds);

                $placeholders = implode(",", array_fill(0, count($uniqueIds), "?"));

                // Lock the selected supplies and check whether
                // they already have posted opening stock.
                $checkItems = $pdo->prepare("
                    SELECT i.id
                    FROM items i
                    WHERE i.id IN ($placeholders)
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
                    ORDER BY i.id
                    FOR UPDATE
                ");

                $checkItems->execute($uniqueIds);

                $validIds = $checkItems->fetchAll(PDO::FETCH_COLUMN);

                if (count($validIds) !== count($uniqueIds)) {
                    throw new Exception(
                        "One or more selected supplies are invalid, inactive, or already have opening stock recorded."
                    );
                }

                $transactionNumber =
                    "OPN-" .
                    date("YmdHis") .
                    "-" .
                    random_int(100, 999);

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
                    $remarks !== "" ? $remarks : null
                ]);

                $transactionId = $pdo->lastInsertId();

                $detailStmt = $pdo->prepare("
                    INSERT INTO transaction_details (
                        transaction_id,
                        item_id,
                        quantity
                    )
                    VALUES (?, ?, ?)
                ");

                foreach ($details as $detail) {

                    $detailStmt->execute([
                        $transactionId,
                        $detail["item_id"],
                        $detail["quantity"]
                    ]);
                }

                $pdo->commit();

                header("Location: index.php?success=opening");
                exit;

            } catch (PDOException $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $message = "Unable to save Opening Stock. Please check your database and try again.";
                $messageType = "error";

            } catch (Exception $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $message = $e->getMessage();
                $messageType = "error";
            }
        }
    }
}

// ======================================
// STOCK IN
// ======================================

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["save_stock_in"])) {

    $showStockInForm = true;

    $transactionDate = $_POST["stock_in_date"] ?? "";
    $remarks = trim($_POST["stock_in_remarks"] ?? "");

    $itemIds = $_POST["stock_in_item_id"] ?? [];
    $quantities = $_POST["stock_in_quantity"] ?? [];

    if (!validDate($transactionDate)) {

        $message = "Please enter a valid Stock In date.";
        $messageType = "error";

    } elseif (
        !is_array($itemIds) ||
        !is_array($quantities) ||
        count($itemIds) === 0 ||
        count($itemIds) !== count($quantities)
    ) {

        $message = "Please add at least one supply.";
        $messageType = "error";

    } else {

        $details = [];
        $seenItems = [];
        $hasError = false;

        foreach ($itemIds as $index => $itemId) {

            $itemId = filter_var($itemId, FILTER_VALIDATE_INT);
            $quantity = $quantities[$index] ?? "";

            if (
                !$itemId ||
                !is_numeric($quantity) ||
                !is_finite((float)$quantity) ||
                (float)$quantity <= 0
            ) {
                $hasError = true;
                break;
            }

            if (isset($seenItems[$itemId])) {
                $hasError = true;
                break;
            }

            $seenItems[$itemId] = true;

            $details[] = [
                "item_id" => $itemId,
                "quantity" => (float)$quantity
            ];
        }

        if ($hasError) {

            $message = "Please check the selected supplies and quantities. Each supply should only appear once.";
            $messageType = "error";

        } else {

            try {

                $pdo->beginTransaction();

                $uniqueIds = array_column($details, "item_id");
                sort($uniqueIds);

                $placeholders = implode(",", array_fill(0, count($uniqueIds), "?"));

                $checkItems = $pdo->prepare("
                    SELECT id
                    FROM items
                    WHERE id IN ($placeholders)
                      AND is_active = 1
                    ORDER BY id
                    FOR UPDATE
                ");

                $checkItems->execute($uniqueIds);

                $validIds = $checkItems->fetchAll(PDO::FETCH_COLUMN);

                if (count($validIds) !== count($uniqueIds)) {
                    throw new Exception("One or more selected supplies are invalid or inactive.");
                }

                $transactionNumber =
                    "SIN-" . date("YmdHis") . "-" . random_int(100, 999);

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
                    VALUES (?, 'STOCK_IN', ?, NULL, ?, NULL, NULL, ?, 'POSTED')
                ");

                $stmt->execute([
                    $transactionNumber,
                    $transactionDate,
                    $_SESSION["user_id"],
                    $remarks !== "" ? $remarks : null
                ]);

                $transactionId = $pdo->lastInsertId();

                $detailStmt = $pdo->prepare("
                    INSERT INTO transaction_details (transaction_id, item_id, quantity)
                    VALUES (?, ?, ?)
                ");

                foreach ($details as $detail) {
                    $detailStmt->execute([
                        $transactionId,
                        $detail["item_id"],
                        $detail["quantity"]
                    ]);
                }

                $pdo->commit();

                header("Location: index.php?success=stockin");
                exit;

            } catch (PDOException $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $message = "Unable to save Stock In. Please check your database and try again.";
                $messageType = "error";

            } catch (Exception $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $message = $e->getMessage();
                $messageType = "error";
            }
        }
    }
}

// ======================================
// STOCK OUT
// ======================================

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["save_stock_out"])) {

    $showStockOutForm = true;

    $transactionDate = $_POST["stock_out_date"] ?? "";
    $staffId = (int) ($_POST["stock_out_staff_id"] ?? 0);
    $remarks = trim($_POST["stock_out_remarks"] ?? "");

    $itemIds = $_POST["stock_out_item_id"] ?? [];
    $quantities = $_POST["stock_out_quantity"] ?? [];

    if (
        !validDate($transactionDate) ||
        $staffId <= 0 ||
        !is_array($itemIds) ||
        !is_array($quantities) ||
        count($itemIds) === 0 ||
        count($itemIds) !== count($quantities)
    ) {

        $message = "Please complete all required Stock Out fields.";
        $messageType = "error";

    } else {

        $staffCheck = $pdo->prepare("
            SELECT id
            FROM staff
            WHERE id = ? AND is_active = 1
        ");

        $staffCheck->execute([$staffId]);

        if (!$staffCheck->fetch()) {

            $message = "Please select a valid active staff member.";
            $messageType = "error";

        } else {

            $details = [];
            $seenItems = [];
            $hasError = false;

            foreach ($itemIds as $index => $itemId) {

                $itemId = filter_var($itemId, FILTER_VALIDATE_INT);
                $quantity = $quantities[$index] ?? "";

                if (
                    !$itemId ||
                    !is_numeric($quantity) ||
                    !is_finite((float)$quantity) ||
                    (float)$quantity <= 0
                ) {
                    $hasError = true;
                    break;
                }

                if (isset($seenItems[$itemId])) {
                    $hasError = true;
                    break;
                }

                $seenItems[$itemId] = true;

                $details[] = [
                    "item_id" => $itemId,
                    "quantity" => (float)$quantity
                ];
            }

            if ($hasError) {

                $message = "Please select valid supplies and quantities. Each supply should only appear once.";
                $messageType = "error";

            } else {

                try {

                    $pdo->beginTransaction();

                    $uniqueIds = array_column($details, "item_id");
                    sort($uniqueIds);

                    $placeholders = implode(",", array_fill(0, count($uniqueIds), "?"));

                    $lockStmt = $pdo->prepare("
                        SELECT id
                        FROM items
                        WHERE id IN ($placeholders)
                          AND is_active = 1
                        ORDER BY id
                        FOR UPDATE
                    ");

                    $lockStmt->execute($uniqueIds);

                    $lockedItems = $lockStmt->fetchAll(PDO::FETCH_COLUMN);

                    if (count($lockedItems) !== count($uniqueIds)) {
                        throw new Exception("One or more selected supplies are unavailable.");
                    }

                    foreach ($details as $detail) {

                        $currentStock = getCurrentStock($pdo, $detail["item_id"]);

                        if ($detail["quantity"] > $currentStock) {

                            $nameStmt = $pdo->prepare("
                                SELECT item_name FROM items WHERE id = ?
                            ");

                            $nameStmt->execute([$detail["item_id"]]);
                            $itemName = $nameStmt->fetchColumn();

                            throw new Exception(
                                "Insufficient stock for " . $itemName .
                                ". Available: " . $currentStock .
                                ", Requested: " . $detail["quantity"] . "."
                            );
                        }
                    }

                    $transactionNumber =
                        "SOUT-" . date("YmdHis") . "-" .
                        strtoupper(bin2hex(random_bytes(3)));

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
                        VALUES (?, 'STOCK_OUT', ?, ?, ?, NULL, NULL, ?, 'POSTED')
                    ");

                    $stmt->execute([
                        $transactionNumber,
                        $transactionDate,
                        $staffId,
                        $_SESSION["user_id"],
                        $remarks !== "" ? $remarks : null
                    ]);

                    $transactionId = $pdo->lastInsertId();

                    $detailStmt = $pdo->prepare("
                        INSERT INTO transaction_details (transaction_id, item_id, quantity)
                        VALUES (?, ?, ?)
                    ");

                    foreach ($details as $detail) {

                        $detailStmt->execute([
                            $transactionId,
                            $detail["item_id"],
                            $detail["quantity"]
                        ]);
                    }

                    $pdo->commit();

                    header("Location: index.php?success=stockout");
                    exit;

                } catch (PDOException $e) {

                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    $message = "Unable to save Stock Out. Please check your database and try again.";
                    $messageType = "error";

                } catch (Exception $e) {

                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    $message = $e->getMessage();
                    $messageType = "error";
                }
            }
        }
    }
}

// ======================================
// SUCCESS MESSAGES
// ======================================

if (isset($_GET["success"])) {

    $successMessages = [
        "added" => "Supply added successfully!",
        "updated" => "Supply updated successfully!",
        "deleted" => "Supply deleted successfully!",
        "opening" => "Opening Stock recorded successfully!",
        "stockin" => "Stock In transaction recorded successfully!",
        "stockout" => "Stock Out transaction recorded successfully!"
    ];

    if (isset($successMessages[$_GET["success"]])) {
        $message = $successMessages[$_GET["success"]];
        $messageType = "success";
    }
}

// ======================================
// GET CATEGORIES, UNITS, STAFF AND ITEMS
// ======================================

$categories = $pdo->query("
    SELECT id, category_name
    FROM categories
    ORDER BY category_name ASC
")->fetchAll();

$units = $pdo->query("
    SELECT id, unit_name, abbreviation
    FROM units
    ORDER BY unit_name ASC
")->fetchAll();

$staffList = $pdo->query("
    SELECT id, full_name
    FROM staff
    WHERE is_active = 1
    ORDER BY full_name ASC
")->fetchAll();

// Supplies available for Stock In and Stock Out
$availableItems = $pdo->query("
    SELECT i.id, i.item_name, i.size, i.color,
           u.unit_name, u.abbreviation
    FROM items i
    INNER JOIN units u ON i.unit_id = u.id
    WHERE i.is_active = 1
    ORDER BY i.item_name ASC
")->fetchAll();

// Supplies available for Opening Stock only
$openingItems = $pdo->query("
    SELECT i.id, i.item_name, i.size, i.color,
           u.unit_name, u.abbreviation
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
")->fetchAll();

// ======================================
// SEARCH AND GET SUPPLIES + CURRENT STOCK
// ======================================

$search = trim($_GET["search"] ?? "");

$stmt = $pdo->prepare("
    SELECT
        i.id,
        i.item_name,
        i.size,
        i.color,
        i.specification,
        i.minimum_stock,
        i.is_active,
        c.category_name,
        u.unit_name,
        u.abbreviation,
        COALESCE(stock.current_stock, 0) AS current_stock
    FROM items i
    INNER JOIN categories c ON i.category_id = c.id
    INNER JOIN units u ON i.unit_id = u.id
    LEFT JOIN (
        SELECT
            td.item_id,
            SUM(
                CASE
                    WHEN it.transaction_type IN ('OPENING', 'STOCK_IN', 'ADJUSTMENT_IN')
                        THEN td.quantity
                    WHEN it.transaction_type IN ('STOCK_OUT', 'ADJUSTMENT_OUT')
                        THEN -td.quantity
                    ELSE 0
                END
            ) AS current_stock
        FROM transaction_details td
        INNER JOIN inventory_transactions it ON td.transaction_id = it.id
        WHERE it.status = 'POSTED'
        GROUP BY td.item_id
    ) stock ON i.id = stock.item_id
    WHERE
        i.item_name LIKE :search1
        OR c.category_name LIKE :search2
        OR i.size LIKE :search3
        OR i.color LIKE :search4
    ORDER BY i.item_name ASC, i.size ASC
");

$searchValue = "%" . $search . "%";

$stmt->execute([
    ":search1" => $searchValue,
    ":search2" => $searchValue,
    ":search3" => $searchValue,
    ":search4" => $searchValue
]);

$supplies = $stmt->fetchAll();

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Supplies Management | Office Supplies Inventory</title>

    <link rel="stylesheet" href="../../assets/css/style.css">

</head>

<body>

<aside class="sidebar">
    <h2>Office Supplies<br>Inventory System</h2>

    <a href="../../dashboard.php">Dashboard</a>
    <a href="../categories/index.php">Categories</a>
    <a href="index.php" class="active">Supplies</a>
    <a href="../inventory/history.php">Inventory History</a>
    <a href="../staff/index.php">Staff</a>
    <a href="../reports/index.php">Reports</a>

    <div class="logout">
        <a href="../../logout.php">Logout</a>
    </div>
</aside>

<main class="main-content supplies-page">

    <div class="topbar">
        <div>
            <h1>Supplies Management</h1>
            <p>Register and manage your office supplies and monitor available stock.</p>
        </div>

        <div class="top-actions">

            <button type="button" class="add-button"
                    onclick="showPanel('addSupplyPanel')">
                + Register New Supply
            </button>

            <button type="button" class="opening-button"
                    onclick="showPanel('openingStockPanel')">
                + Opening Stock
            </button>

            <button type="button" class="stock-in-button"
                    onclick="showPanel('stockInPanel')">
                + Stock In
            </button>

            <button type="button" class="stock-out-button"
                    onclick="showPanel('stockOutPanel')">
                − Stock Out
            </button>

        </div>
    </div>

    <?php if ($message !== ""): ?>
        <div class="alert <?php echo htmlspecialchars($messageType); ?>">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <!-- ADD SUPPLY FORM -->

    <section class="panel form-panel <?php echo $showAddForm ? 'show' : ''; ?>"
             id="addSupplyPanel">

        <h2>Add New Supply</h2>

        <form method="POST">

            <div class="form-grid">

                <div class="form-group">
                    <label>Supply Name <span class="required">*</span></label>
                    <input type="text" name="item_name" maxlength="150"
                           placeholder="Example: Bond Paper" required
                           value="<?php echo htmlspecialchars($_POST["item_name"] ?? ""); ?>">
                </div>

                <div class="form-group">
                    <label>Category <span class="required">*</span></label>
                    <select name="category_id" required>
                        <option value="">Select Category</option>

                        <?php foreach ($categories as $category): ?>
                            <option value="<?php echo (int)$category["id"]; ?>"
                                <?php echo (($_POST["category_id"] ?? "") == $category["id"]) ? "selected" : ""; ?>>
                                <?php echo htmlspecialchars($category["category_name"]); ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="form-group">
                    <label>Unit <span class="required">*</span></label>
                    <select name="unit_id" required>
                        <option value="">Select Unit</option>

                        <?php foreach ($units as $unit): ?>
                            <option value="<?php echo (int)$unit["id"]; ?>"
                                <?php echo (($_POST["unit_id"] ?? "") == $unit["id"]) ? "selected" : ""; ?>>
                                <?php echo htmlspecialchars($unit["unit_name"]); ?>
                                <?php if (!empty($unit["abbreviation"])): ?>
                                    (<?php echo htmlspecialchars($unit["abbreviation"]); ?>)
                                <?php endif; ?>
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="form-group">
                    <label>Size (Optional)</label>
                    <input type="text" name="size" maxlength="100"
                           placeholder="Example: A4, Long, Small"
                           value="<?php echo htmlspecialchars($_POST["size"] ?? ""); ?>">
                </div>

                <div class="form-group">
                    <label>Color (Optional)</label>
                    <input type="text" name="color" maxlength="100"
                           placeholder="Example: Blue, Black, White"
                           value="<?php echo htmlspecialchars($_POST["color"] ?? ""); ?>">
                </div>

                <div class="form-group">
                    <label>Minimum Stock</label>
                    <input type="number" name="minimum_stock" min="0" step="0.01"
                           value="<?php echo htmlspecialchars($_POST["minimum_stock"] ?? "0"); ?>"
                           required>
                    <p class="note">Minimum quantity before the supply is marked as low stock.</p>
                </div>

            </div>

            <div class="form-group">
                <label>Specification (Optional)</label>
                <textarea name="specification"
                          placeholder="Other details about the supply"><?php echo htmlspecialchars($_POST["specification"] ?? ""); ?></textarea>
            </div>

            <div class="form-actions">
                <button type="submit" name="add_supply" class="primary">Save Supply</button>
                <button type="button" class="cancel" onclick="hidePanels()">Cancel</button>
            </div>

        </form>
    </section>

    <!-- OPENING STOCK FORM -->

    <section class="panel form-panel <?php echo $showOpeningStockForm ? 'show' : ''; ?>"
             id="openingStockPanel">

        <h2>Record Opening Stock</h2>

        <p class="note" style="margin-bottom:18px;">
            Enter the existing quantities of your supplies to establish their starting inventory.
            Each supply can only have one posted opening stock transaction.
        </p>

        <?php if (count($openingItems) > 0): ?>

            <form method="POST">

                <div class="form-grid">

                    <div class="form-group">
                        <label>Transaction Date <span class="required">*</span></label>
                        <input type="date" name="opening_date"
                               value="<?php echo htmlspecialchars($_POST["opening_date"] ?? date("Y-m-d")); ?>"
                               required>
                    </div>

                </div>

                <div class="form-group">
                    <label>Supplies and Quantities</label>

                    <div id="openingItems">

                        <div class="item-row">

                            <div class="form-group">
                                <label>Supply</label>

                                <select name="opening_item_id[]" required>
                                    <option value="">Select Supply</option>

                                    <?php foreach ($openingItems as $item): ?>
                                        <option value="<?php echo (int)$item["id"]; ?>">
                                            <?php
                                            echo htmlspecialchars(
                                                $item["item_name"] .
                                                ($item["size"] ? " - " . $item["size"] : "") .
                                                ($item["color"] ? " - " . $item["color"] : "") .
                                                " (" . $item["unit_name"] . ")"
                                            );
                                            ?>
                                        </option>
                                    <?php endforeach; ?>

                                </select>
                            </div>

                            <div class="form-group">
                                <label>Opening Quantity</label>

                                <input type="number"
                                       name="opening_quantity[]"
                                       min="0.01"
                                       step="0.01"
                                       placeholder="Enter quantity"
                                       required>
                            </div>

                            <button type="button"
                                    class="remove-row-button"
                                    onclick="removeRow(this, 'openingItems')"
                                    disabled>
                                Remove
                            </button>

                        </div>

                    </div>
                </div>

                <button type="button" class="add-row-button"
                        onclick="addRow('openingItems')">
                    + Add Another Supply
                </button>

                <div class="form-group" style="margin-top:18px;">
                    <label>Remarks (Optional)</label>
                    <textarea name="opening_remarks"
                              placeholder="Enter additional notes..."><?php echo htmlspecialchars($_POST["opening_remarks"] ?? ""); ?></textarea>
                </div>

                <div class="form-actions">
                    <button type="submit" name="save_opening_stock"
                            class="opening-button"
                            onclick="return confirm('Are you sure you want to record this Opening Stock?');">
                        Save Opening Stock
                    </button>

                    <button type="button" class="cancel" onclick="hidePanels()">
                        Cancel
                    </button>
                </div>

            </form>

        <?php else: ?>

            <p class="empty">
                All active supplies already have opening stock recorded,
                or no active supplies are available.
            </p>

        <?php endif; ?>

    </section>

    <!-- STOCK IN FORM -->

    <section class="panel form-panel <?php echo $showStockInForm ? 'show' : ''; ?>"
             id="stockInPanel">

        <h2>Record Stock In</h2>

        <?php if (count($availableItems) > 0): ?>

            <form method="POST">

                <div class="form-grid">
                    <div class="form-group">
                        <label>Transaction Date <span class="required">*</span></label>
                        <input type="date" name="stock_in_date"
                               value="<?php echo htmlspecialchars($_POST["stock_in_date"] ?? date("Y-m-d")); ?>"
                               required>
                    </div>
                </div>

                <div class="form-group">
                    <label>Supplies Received</label>

                    <div id="stockInItems">

                        <div class="item-row">

                            <div class="form-group">
                                <label>Supply</label>

                                <select name="stock_in_item_id[]" required>
                                    <option value="">Select Supply</option>

                                    <?php foreach ($availableItems as $item): ?>
                                        <option value="<?php echo (int)$item["id"]; ?>">
                                            <?php
                                            echo htmlspecialchars(
                                                $item["item_name"] .
                                                ($item["size"] ? " - " . $item["size"] : "") .
                                                ($item["color"] ? " - " . $item["color"] : "") .
                                                " (" . $item["unit_name"] . ")"
                                            );
                                            ?>
                                        </option>
                                    <?php endforeach; ?>

                                </select>
                            </div>

                            <div class="form-group">
                                <label>Quantity Received</label>
                                <input type="number" name="stock_in_quantity[]"
                                       min="0.01" step="0.01"
                                       placeholder="Enter quantity" required>
                            </div>

                            <button type="button" class="remove-row-button"
                                    onclick="removeRow(this, 'stockInItems')" disabled>
                                Remove
                            </button>

                        </div>

                    </div>
                </div>

                <button type="button" class="add-row-button"
                        onclick="addRow('stockInItems')">
                    + Add Another Supply
                </button>

                <div class="form-group" style="margin-top:18px;">
                    <label>Remarks (Optional)</label>
                    <textarea name="stock_in_remarks"
                              placeholder="Example: New delivery of office supplies..."><?php echo htmlspecialchars($_POST["stock_in_remarks"] ?? ""); ?></textarea>
                </div>

                <div class="form-actions">
                    <button type="submit" name="save_stock_in"
                            class="stock-in-button"
                            onclick="return confirm('Are you sure you want to record this Stock In transaction?');">
                        Save Stock In
                    </button>

                    <button type="button" class="cancel" onclick="hidePanels()">Cancel</button>
                </div>

            </form>

        <?php else: ?>

            <p class="empty">No active supplies are available. Please add supplies first.</p>

        <?php endif; ?>

    </section>

    <!-- STOCK OUT FORM -->

    <section class="panel form-panel <?php echo $showStockOutForm ? 'show' : ''; ?>"
             id="stockOutPanel">

        <h2>Record Stock Out</h2>

        <?php if (count($availableItems) > 0 && count($staffList) > 0): ?>

            <form method="POST">

                <div class="form-grid">

                    <div class="form-group">
                        <label>Transaction Date <span class="required">*</span></label>
                        <input type="date" name="stock_out_date"
                               value="<?php echo htmlspecialchars($_POST["stock_out_date"] ?? date("Y-m-d")); ?>"
                               required>
                    </div>

                    <div class="form-group">
                        <label>Staff Name <span class="required">*</span></label>

                        <select name="stock_out_staff_id" required>
                            <option value="">Select Staff</option>

                            <?php foreach ($staffList as $staff): ?>
                                <option value="<?php echo (int)$staff["id"]; ?>"
                                    <?php echo (($_POST["stock_out_staff_id"] ?? "") == $staff["id"]) ? "selected" : ""; ?>>
                                    <?php echo htmlspecialchars($staff["full_name"]); ?>
                                </option>
                            <?php endforeach; ?>

                        </select>
                    </div>

                </div>

                <div class="form-group">
                    <label>Supplies Released</label>

                    <div id="stockOutItems">

                        <div class="item-row">

                            <div class="form-group">
                                <label>Supply</label>

                                <select name="stock_out_item_id[]" required>
                                    <option value="">Select Supply</option>

                                    <?php foreach ($availableItems as $item): ?>
                                        <option value="<?php echo (int)$item["id"]; ?>">
                                            <?php
                                            echo htmlspecialchars(
                                                $item["item_name"] .
                                                ($item["size"] ? " - " . $item["size"] : "") .
                                                ($item["color"] ? " - " . $item["color"] : "") .
                                                " (" . $item["unit_name"] . ")"
                                            );
                                            ?>
                                        </option>
                                    <?php endforeach; ?>

                                </select>
                            </div>

                            <div class="form-group">
                                <label>Quantity</label>
                                <input type="number" name="stock_out_quantity[]"
                                       min="0.01" step="0.01"
                                       placeholder="Enter quantity" required>
                            </div>

                            <button type="button" class="remove-row-button"
                                    onclick="removeRow(this, 'stockOutItems')" disabled>
                                Remove
                            </button>

                        </div>

                    </div>
                </div>

                <button type="button" class="add-row-button"
                        onclick="addRow('stockOutItems')">
                    + Add Another Supply
                </button>

                <div class="form-group" style="margin-top:18px;">
                    <label>Remarks / Purpose (Optional)</label>
                    <textarea name="stock_out_remarks"
                              placeholder="Enter purpose or additional details..."><?php echo htmlspecialchars($_POST["stock_out_remarks"] ?? ""); ?></textarea>
                </div>

                <div class="form-actions">
                    <button type="submit" name="save_stock_out"
                            class="stock-out-button"
                            onclick="return confirm('Are you sure you want to record this Stock Out transaction?');">
                        Save Stock Out
                    </button>

                    <button type="button" class="cancel" onclick="hidePanels()">Cancel</button>
                </div>

            </form>

        <?php elseif (count($availableItems) === 0): ?>

            <p class="empty">No active supplies are available. Please add supplies first.</p>

        <?php else: ?>

            <p class="empty">No active staff members are available. Please register staff first.</p>

        <?php endif; ?>

    </section>

    <!-- SUPPLY LIST -->

    <section class="panel">

        <div class="list-header">
            <h2>Supply List</h2>
        </div>

        <form method="GET" class="search-form">

            <input type="text" name="search"
                   placeholder="Search supply, category, size, or color..."
                   value="<?php echo htmlspecialchars($search); ?>">

            <button type="submit" class="primary">Search</button>

        </form>

        <div class="table-container">

            <table>

                <thead>
                    <tr>
                        <th>Supply Name</th>
                        <th>Category</th>
                        <th>Unit</th>
                        <th>Size</th>
                        <th>Color</th>
                        <th>Available Stock</th>
                        <th>Minimum Stock</th>
                        <th>Stock Status</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (count($supplies) > 0): ?>

                        <?php foreach ($supplies as $supply): ?>

                            <?php
                            $currentStock = (float)$supply["current_stock"];
                            $minimumStock = (float)$supply["minimum_stock"];

                            if ($currentStock <= 0) {
                                $stockStatus = "Out of Stock";
                                $stockClass = "stock-out";
                            } elseif ($currentStock <= $minimumStock) {
                                $stockStatus = "Low Stock";
                                $stockClass = "stock-low";
                            } else {
                                $stockStatus = "Sufficient";
                                $stockClass = "stock-ok";
                            }
                            ?>

                            <tr>

                                <td>
                                    <strong><?php echo htmlspecialchars($supply["item_name"]); ?></strong>
                                </td>

                                <td><?php echo htmlspecialchars($supply["category_name"]); ?></td>

                                <td>
                                    <?php
                                    echo htmlspecialchars($supply["unit_name"]);

                                    if (!empty($supply["abbreviation"])) {
                                        echo " (" . htmlspecialchars($supply["abbreviation"]) . ")";
                                    }
                                    ?>
                                </td>

                                <td><?php echo htmlspecialchars($supply["size"] ?: "—"); ?></td>

                                <td><?php echo htmlspecialchars($supply["color"] ?: "—"); ?></td>

                                <td>
                                    <strong><?php echo number_format($currentStock, 2); ?></strong>
                                    <?php echo htmlspecialchars($supply["abbreviation"] ?? ""); ?>
                                </td>

                                <td><?php echo number_format($minimumStock, 2); ?></td>

                                <td>
                                    <span class="<?php echo $stockClass; ?>">
                                        <?php echo $stockStatus; ?>
                                    </span>
                                </td>

                                <td>
                                    <?php if ($supply["is_active"]): ?>
                                        <span class="status-active">Active</span>
                                    <?php else: ?>
                                        <span class="status-inactive">Inactive</span>
                                    <?php endif; ?>
                                </td>

                                <td>

                                    <div class="actions">

                                        <a class="button edit"
                                           href="edit.php?id=<?php echo (int)$supply["id"]; ?>">
                                            Edit
                                        </a>

                                        <form method="POST"
                                              onsubmit="return confirm('Are you sure you want to delete this supply?');">

                                            <input type="hidden" name="item_id"
                                                   value="<?php echo (int)$supply["id"]; ?>">

                                            <button type="submit" name="delete_supply" class="delete">
                                                Delete
                                            </button>

                                        </form>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="10" class="empty">No supplies found.</td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</main>

<script>

function hidePanels() {
    document.querySelectorAll(".form-panel").forEach(function(panel) {
        panel.classList.remove("show");
    });
}

function showPanel(panelId) {

    const selectedPanel = document.getElementById(panelId);
    const wasOpen = selectedPanel.classList.contains("show");

    hidePanels();

    if (!wasOpen) {
        selectedPanel.classList.add("show");

        selectedPanel.scrollIntoView({
            behavior: "smooth",
            block: "start"
        });
    }
}

function addRow(containerId) {

    const container = document.getElementById(containerId);
    const firstRow = container.querySelector(".item-row");
    const newRow = firstRow.cloneNode(true);

    const select = newRow.querySelector("select");
    const input = newRow.querySelector('input[type="number"]');

    select.selectedIndex = 0;
    input.value = "";

    container.appendChild(newRow);

    updateRemoveButtons(containerId);
}

function removeRow(button, containerId) {

    const container = document.getElementById(containerId);
    const rows = container.querySelectorAll(".item-row");

    if (rows.length > 1) {
        button.closest(".item-row").remove();
        updateRemoveButtons(containerId);
    } else {
        alert("At least one supply is required.");
    }
}

function updateRemoveButtons(containerId) {

    const container = document.getElementById(containerId);
    const rows = container.querySelectorAll(".item-row");

    rows.forEach(function(row) {

        const button = row.querySelector(".remove-row-button");

        button.disabled = rows.length === 1;

    });
}

</script>

</body>
</html>
