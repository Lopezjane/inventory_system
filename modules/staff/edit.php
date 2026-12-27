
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

        .panel {
            background: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
            max-width: 650px;
        }

        .panel h2 {
            margin-top: 0;
            margin-bottom: 25px;
            color: #1e3a5f;
            font-size: 20px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            font-weight: bold;
            font-size: 14px;
        }

        input[type="text"] {
            width: 100%;
            padding: 12px;
            border: 1px solid #ccc;
            border-radius: 5px;
            font-size: 14px;
            margin-bottom: 20px;
        }

        input[type="text"]:focus {
            outline: none;
            border-color: #1e3a5f;
        }

        .checkbox-group {
            display: flex;
            align-items: center;
            gap: 9px;
            margin-bottom: 25px;
        }

        .checkbox-group label {
            margin: 0;
            font-weight: normal;
        }

        .buttons {
            display: flex;
            gap: 10px;
            align-items: center;
        }

        button {
            background: #1e3a5f;
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: 5px;
            cursor: pointer;
            font-size: 14px;
        }

        button:hover {
            background: #34577e;
        }

        .cancel {
            background: #e5e7eb;
            color: #333;
            text-decoration: none;
            padding: 12px 20px;
            border-radius: 5px;
            font-size: 14px;
        }

        .cancel:hover {
            background: #d1d5db;
        }

        .alert {
            background: #fee2e2;
            color: #991b1b;
            padding: 13px 16px;
            border-radius: 5px;
            margin-bottom: 20px;
            font-size: 14px;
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
    <a href="../inventory/index.php">Stock Transactions</a>
    <a href="index.php" class="active">Staff</a>
    <a href="../reports/index.php">Reports</a>

    <a href="../../logout.php">Logout</a>

</div>

<!-- MAIN CONTENT -->
<div class="main">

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

</div>

</body>
</html>
