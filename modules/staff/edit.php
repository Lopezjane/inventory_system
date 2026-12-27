
<?php
session_start();

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

if (!isset($_SESSION["user_id"])) {
    header("Location: ../../login.php");
    exit;
}

require_once "../../config/database.php";

if (!isset($_GET["id"])) {
    header("Location: index.php");
    exit;
}

$id = (int) $_GET["id"];

// GET STAFF INFORMATION
$stmt = $pdo->prepare("SELECT * FROM staff WHERE id = ?");
$stmt->execute([$id]);

$staff = $stmt->fetch();

if (!$staff) {
    header("Location: index.php");
    exit;
}

$message = "";

// UPDATE STAFF
if (isset($_POST["update_staff"])) {

    $full_name = trim($_POST["full_name"]);
    $is_active = isset($_POST["is_active"]) ? 1 : 0;

    if ($full_name !== "") {

        try {

            $stmt = $pdo->prepare("
                UPDATE staff
                SET full_name = ?, is_active = ?
                WHERE id = ?
            ");

            $stmt->execute([
                $full_name,
                $is_active,
                $id
            ]);

            header("Location: index.php?updated=1");
            exit;

        } catch (PDOException $e) {
            $message = "Unable to update staff information. Please try again.";
        }

    } else {
        $message = "Please enter the staff name.";
    }
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Staff | Office Supplies Inventory</title>

    <link rel="stylesheet" href="../../assets/css/style.css">

</head>

<body>

<?php
$basePath = "../../";
$activePage = "staff";
require_once "../../includes/sidebar.php";
?>

<!-- MAIN CONTENT -->
<main class="main-content edit-staff-page">

    <div class="topbar">
        <h1>Edit Staff</h1>
    </div>

    <div class="panel">

        <h2>Update Staff Information</h2>

        <?php if ($message !== ""): ?>
            <div class="alert">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <form method="POST">

            <label for="full_name">Staff Name</label>

            <input
                type="text"
                id="full_name"
                name="full_name"
                value="<?php echo htmlspecialchars($staff["full_name"]); ?>"
                required
            >

            <div class="checkbox-group">

                <input
                    type="checkbox"
                    id="is_active"
                    name="is_active"
                    value="1"
                    <?php echo $staff["is_active"] ? "checked" : ""; ?>
                >

                <label for="is_active">Active</label>

            </div>

            <div class="buttons">

                <button type="submit" name="update_staff">
                    Update Staff
                </button>

                <a href="index.php" class="cancel">
                    Cancel
                </a>

            </div>

        </form>

    </div>

</main>

</body>
</html>
