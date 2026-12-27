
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

// SUCCESS MESSAGES
if (isset($_GET["added"])) {
    $message = "Staff added successfully!";
    $messageType = "success";
}

if (isset($_GET["updated"])) {
    $message = "Staff information updated successfully!";
    $messageType = "success";
}

if (isset($_GET["deleted"])) {
    $message = "Staff deleted successfully!";
    $messageType = "success";
}

// ADD STAFF
if (isset($_POST["add_staff"])) {

    $full_name = trim($_POST["full_name"]);

    if ($full_name !== "") {

        try {
            // Department is kept blank in the database,
            // but it is no longer part of the staff form.
            $stmt = $pdo->prepare("
                INSERT INTO staff (full_name, department, is_active)
                VALUES (?, '', 1)
            ");

            $stmt->execute([$full_name]);

            header("Location: index.php?added=1");
            exit;

        } catch (PDOException $e) {
            $message = "Unable to add staff. Please try again.";
            $messageType = "error";
        }

    } else {
        $message = "Please enter the staff name.";
        $messageType = "error";
    }
}

// DELETE STAFF
if (isset($_GET["delete"])) {

    $id = (int) $_GET["delete"];

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM inventory_transactions
        WHERE staff_id = ?
    ");

    $stmt->execute([$id]);

    if ($stmt->fetchColumn() > 0) {

        $message = "This staff member cannot be deleted because they have existing transactions.";
        $messageType = "error";

    } else {

        $stmt = $pdo->prepare("DELETE FROM staff WHERE id = ?");
        $stmt->execute([$id]);

        header("Location: index.php?deleted=1");
        exit;
    }
}

// SEARCH BY STAFF NAME ONLY
$search = trim($_GET["search"] ?? "");

$sql = "
    SELECT
        s.id,
        s.full_name,
        s.is_active,
        COUNT(t.id) AS transaction_count
    FROM staff s
    LEFT JOIN inventory_transactions t
        ON s.id = t.staff_id
";

$params = [];

if ($search !== "") {
    $sql .= " WHERE s.full_name LIKE ?";
    $params[] = "%" . $search . "%";
}

$sql .= "
    GROUP BY s.id, s.full_name, s.is_active
    ORDER BY s.full_name ASC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$staffList = $stmt->fetchAll();

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Staff Management | Office Supplies Inventory</title>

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
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
        }

        .topbar h1 {
            margin: 0;
            color: #1e3a5f;
            font-size: 27px;
        }

        .content {
            display: grid;
            grid-template-columns: 320px 1fr;
            gap: 25px;
            align-items: start;
        }

        /* PANELS */
        .panel {
            background: white;
            padding: 25px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
        }

        .panel h2 {
            margin-top: 0;
            margin-bottom: 20px;
            color: #1e3a5f;
            font-size: 20px;
        }

        /* FORM */
        label {
            display: block;
            margin-bottom: 8px;
            font-weight: bold;
            font-size: 14px;
        }

        input[type="text"] {
            width: 100%;
            padding: 11px 12px;
            border: 1px solid #ccc;
            border-radius: 5px;
            font-size: 14px;
            margin-bottom: 15px;
        }

        input[type="text"]:focus {
            outline: none;
            border-color: #1e3a5f;
        }

        button {
            border: none;
            cursor: pointer;
            border-radius: 5px;
            padding: 11px 17px;
            font-size: 14px;
            transition: 0.2s;
        }

        .primary {
            background: #1e3a5f;
            color: white;
        }

        .primary:hover {
            background: #34577e;
        }

        .search-form {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
        }

        .search-form input {
            margin-bottom: 0;
            flex: 1;
        }

        .search-btn {
            background: #1e3a5f;
            color: white;
        }

        .clear-btn {
            background: #e5e7eb;
            color: #333;
            text-decoration: none;
            padding: 11px 15px;
            border-radius: 5px;
            font-size: 14px;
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

        .status {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }

        .status.active {
            background: #d1fae5;
            color: #047857;
        }

        .status.inactive {
            background: #fee2e2;
            color: #b91c1c;
        }

        /* ACTIONS */
        .actions {
            white-space: nowrap;
        }

        .edit {
            color: #2563eb;
            text-decoration: none;
            margin-right: 10px;
        }

        .delete {
            color: #dc2626;
            text-decoration: none;
        }

        .edit:hover,
        .delete:hover {
            text-decoration: underline;
        }

        /* ALERT */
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

        /* RESPONSIVE */
        @media (max-width: 1000px) {
            .content {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 650px) {
            .sidebar {
                width: 100%;
                height: auto;
                position: relative;
            }

            .main {
                margin-left: 0;
                padding: 20px;
            }

            .topbar {
                align-items: flex-start;
            }

            .search-form {
                flex-wrap: wrap;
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
    <a href="index.php" class="active">Staff</a>
    <a href="../reports/index.php">Reports</a>

    <a href="../../logout.php">Logout</a>

</div>

<!-- MAIN CONTENT -->
<div class="main">

    <div class="topbar">
        <h1>Staff Management</h1>
    </div>

    <?php if ($message !== ""): ?>
        <div class="alert <?php echo htmlspecialchars($messageType); ?>">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <div class="content">

        <!-- ADD STAFF PANEL -->
        <div class="panel">

            <h2>Add Staff</h2>

            <form method="POST">

                <label for="full_name">Staff Name</label>

                <input
                    type="text"
                    id="full_name"
                    name="full_name"
                    placeholder="Enter full name"
                    required
                >

                <button type="submit" name="add_staff" class="primary">
                    + Add Staff
                </button>

            </form>

        </div>

        <!-- STAFF LIST PANEL -->
        <div class="panel">

            <h2>Staff List</h2>

            <!-- SEARCH -->
            <form method="GET" class="search-form">

                <input
                    type="text"
                    name="search"
                    placeholder="Search staff name..."
                    value="<?php echo htmlspecialchars($search); ?>"
                >

                <button type="submit" class="search-btn">
                    Search
                </button>

                <a href="index.php" class="clear-btn">
                    Clear
                </a>

            </form>

            <!-- TABLE -->
            <div class="table-container">

                <table>

                    <thead>
                        <tr>
                            <th>Staff Name</th>
                            <th>Total Transactions</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (count($staffList) > 0): ?>

                        <?php foreach ($staffList as $staff): ?>

                            <tr>

                                <td>
                                    <?php echo htmlspecialchars($staff["full_name"]); ?>
                                </td>

                                <td>
                                    <?php echo (int) $staff["transaction_count"]; ?>
                                </td>

                                <td>
                                    <?php if ($staff["is_active"]): ?>
                                        <span class="status active">Active</span>
                                    <?php else: ?>
                                        <span class="status inactive">Inactive</span>
                                    <?php endif; ?>
                                </td>

                                <td class="actions">

                                    <a
                                        href="edit.php?id=<?php echo (int) $staff["id"]; ?>"
                                        class="edit"
                                    >
                                        Edit
                                    </a>

                                    <a
                                        href="index.php?delete=<?php echo (int) $staff["id"]; ?>"
                                        class="delete"
                                        onclick="return confirm('Are you sure you want to delete this staff member?');"
                                    >
                                        Delete
                                    </a>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="4" class="empty">
                                No staff members found.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </div>

</div>

</body>
</html>
