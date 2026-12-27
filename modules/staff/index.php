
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

</head>

<body>

<?php
$basePath = "../../";
$activePage = "staff";
require_once "../../includes/sidebar.php";
?>

<!-- MAIN CONTENT -->
<main class="main-content staff-page">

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

</main>

</body>
</html>
