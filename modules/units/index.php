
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

// ADD UNIT
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_unit"])) {

    $unitName = trim($_POST["unit_name"] ?? "");
    $abbreviation = trim($_POST["abbreviation"] ?? "");

    if ($unitName === "") {
        $message = "Please enter a unit name.";
        $messageType = "error";
    } else {

        try {
            $stmt = $pdo->prepare("
                INSERT INTO units (unit_name, abbreviation)
                VALUES (?, ?)
            ");

            $stmt->execute([
                $unitName,
                $abbreviation
            ]);

            header("Location: index.php?success=added");
            exit;

        } catch (PDOException $e) {
            $message = $e->getCode() == "23000"
                ? "This unit already exists."
                : "Unable to save the unit. Please try again.";

            $messageType = "error";
        }
    }
}

// DELETE UNIT
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["delete_unit"])) {

    $unitId = (int) ($_POST["unit_id"] ?? 0);

    // Check whether the unit is being used by an existing supply
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM items
        WHERE unit_id = ?
    ");

    $stmt->execute([$unitId]);
    $itemCount = $stmt->fetchColumn();

    if ($itemCount > 0) {

        $message = "This unit cannot be deleted because it is being used by existing supplies.";
        $messageType = "error";

    } else {

        $stmt = $pdo->prepare("
            DELETE FROM units
            WHERE id = ?
        ");

        $stmt->execute([$unitId]);

        header("Location: index.php?success=deleted");
        exit;
    }
}

// SUCCESS MESSAGES
if (isset($_GET["success"])) {

    if ($_GET["success"] === "added") {
        $message = "Unit added successfully!";
        $messageType = "success";
    }

    if ($_GET["success"] === "updated") {
        $message = "Unit updated successfully!";
        $messageType = "success";
    }

    if ($_GET["success"] === "deleted") {
        $message = "Unit deleted successfully!";
        $messageType = "success";
    }
}

// SEARCH
$search = trim($_GET["search"] ?? "");

$stmt = $pdo->prepare("
    SELECT
        u.id,
        u.unit_name,
        u.abbreviation,
        COUNT(i.id) AS supply_count
    FROM units u
    LEFT JOIN items i ON u.id = i.unit_id
    WHERE u.unit_name LIKE :search
       OR u.abbreviation LIKE :search
    GROUP BY u.id, u.unit_name, u.abbreviation
    ORDER BY u.unit_name ASC
");

$stmt->execute([
    ":search" => "%" . $search . "%"
]);

$units = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Unit Management | Office Supplies Inventory</title>

    <style>

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: Arial, sans-serif;
            background: #f4f6f9;
            color: #333;
        }

        .sidebar {
            width: 240px;
            min-height: 100vh;
            background: #1e3a5f;
            color: white;
            position: fixed;
            padding: 25px 15px;
        }

        .sidebar h2 {
            font-size: 19px;
            line-height: 1.5;
            margin-bottom: 35px;
            padding: 0 10px;
        }

        .sidebar a {
            display: block;
            padding: 13px 15px;
            margin-bottom: 8px;
            color: white;
            text-decoration: none;
            border-radius: 5px;
        }

        .sidebar a:hover,
        .sidebar a.active {
            background: #34577e;
        }

        .logout {
            margin-top: 30px;
            border-top: 1px solid #45617f;
            padding-top: 20px;
        }

        .logout a {
            background: #8b3030;
        }

        .main {
            margin-left: 240px;
            padding: 30px;
        }

        .topbar {
            margin-bottom: 25px;
        }

        .topbar h1 {
            color: #1e3a5f;
            margin-bottom: 8px;
        }

        .topbar p {
            color: #777;
            font-size: 14px;
        }

        .content {
            display: grid;
            grid-template-columns: 350px 1fr;
            gap: 20px;
            align-items: start;
        }

        .panel {
            background: white;
            padding: 22px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,.05);
        }

        .panel h2 {
            color: #1e3a5f;
            font-size: 18px;
            margin-bottom: 20px;
        }

        label {
            display: block;
            margin-bottom: 7px;
            font-weight: bold;
            font-size: 14px;
        }

        input {
            width: 100%;
            padding: 11px;
            border: 1px solid #ccc;
            border-radius: 5px;
            margin-bottom: 17px;
            font-size: 14px;
        }

        button, .button {
            display: inline-block;
            padding: 10px 15px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            text-decoration: none;
            font-size: 13px;
        }

        .primary {
            background: #1e3a5f;
            color: white;
        }

        .edit {
            background: #e6a23c;
            color: white;
        }

        .delete {
            background: #dc3545;
            color: white;
        }

        .search-form {
            display: flex;
            gap: 8px;
            margin-bottom: 18px;
        }

        .search-form input {
            margin: 0;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th, td {
            padding: 13px 10px;
            border-bottom: 1px solid #eee;
            text-align: left;
            font-size: 13px;
        }

        th {
            background: #f4f6f9;
            color: #555;
        }

        .actions {
            display: flex;
            gap: 6px;
            align-items: center;
        }

        .actions form {
            margin: 0;
        }

        .actions button {
            padding: 8px 10px;
            font-size: 12px;
        }

        .alert {
            padding: 13px;
            margin-bottom: 20px;
            border-radius: 5px;
            font-size: 14px;
        }

        .success {
            background: #d4edda;
            color: #155724;
        }

        .error {
            background: #f8d7da;
            color: #721c24;
        }

        .empty {
            text-align: center;
            color: #888;
            padding: 25px;
        }

        @media (max-width: 1000px) {
            .content {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 650px) {
            .sidebar {
                width: 100%;
                min-height: auto;
                position: relative;
            }

            .main {
                margin-left: 0;
                padding: 20px;
            }

            .panel {
                overflow-x: auto;
            }
        }

    </style>

</head>

<body>

<aside class="sidebar">

    <h2>Office Supplies<br>Inventory System</h2>

    <a href="../../dashboard.php">Dashboard</a>
    <a href="../categories/index.php">Categories</a>
    <a href="index.php" class="active">Units</a>
    <a href="../supplies/index.php">Supplies</a>
    <a href="../inventory/index.php">Stock Transactions</a>
    <a href="../staff/index.php">Staff</a>
    <a href="../reports/index.php">Reports</a>

    <div class="logout">
        <a href="../../logout.php">Logout</a>
    </div>

</aside>

<main class="main">

    <div class="topbar">
        <h1>Unit Management</h1>
        <p>Manage the measurement units used for your office supplies.</p>
    </div>

    <?php if ($message !== ""): ?>
        <div class="alert <?php echo $messageType; ?>">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <div class="content">

        <!-- ADD UNIT -->
        <section class="panel">

            <h2>Add New Unit</h2>

            <form method="POST">

                <label for="unit_name">Unit Name</label>

                <input
                    type="text"
                    id="unit_name"
                    name="unit_name"
                    placeholder="Example: Pad"
                    maxlength="50"
                    required
                >

                <label for="abbreviation">Abbreviation</label>

                <input
                    type="text"
                    id="abbreviation"
                    name="abbreviation"
                    placeholder="Example: pad"
                    maxlength="20"
                >

                <button
                    type="submit"
                    name="add_unit"
                    class="primary"
                >
                    Add Unit
                </button>

            </form>

        </section>

        <!-- UNIT LIST -->
        <section class="panel">

            <h2>Unit List</h2>

            <form method="GET" class="search-form">

                <input
                    type="text"
                    name="search"
                    placeholder="Search unit..."
                    value="<?php echo htmlspecialchars($search); ?>"
                >

                <button type="submit" class="primary">
                    Search
                </button>

            </form>

            <table>

                <thead>
                    <tr>
                        <th>Unit Name</th>
                        <th>Abbreviation</th>
                        <th>Supplies</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (count($units) > 0): ?>

                    <?php foreach ($units as $unit): ?>

                        <tr>

                            <td>
                                <strong>
                                    <?php echo htmlspecialchars($unit["unit_name"]); ?>
                                </strong>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($unit["abbreviation"] ?? ""); ?>
                            </td>

                            <td>
                                <?php echo (int) $unit["supply_count"]; ?>
                            </td>

                            <td>

                                <div class="actions">

                                    <a
                                        class="button edit"
                                        href="edit.php?id=<?php echo (int) $unit["id"]; ?>"
                                    >
                                        Edit
                                    </a>

                                    <form
                                        method="POST"
                                        onsubmit="return confirm('Are you sure you want to delete this unit?');"
                                    >

                                        <input
                                            type="hidden"
                                            name="unit_id"
                                            value="<?php echo (int) $unit["id"]; ?>"
                                        >

                                        <button
                                            type="submit"
                                            name="delete_unit"
                                            class="delete"
                                        >
                                            Delete
                                        </button>

                                    </form>

                                </div>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="4" class="empty">
                            No units found.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </section>

    </div>

</main>

</body>
</html>
