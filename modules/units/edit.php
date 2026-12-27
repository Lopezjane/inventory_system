
<?php
session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: ../../login.php");
    exit;
}

require_once "../../config/database.php";

$id = (int) ($_GET["id"] ?? 0);

$stmt = $pdo->prepare("SELECT * FROM units WHERE id = ?");
$stmt->execute([$id]);
$unit = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$unit) {
    header("Location: index.php");
    exit;
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $unitName = trim($_POST["unit_name"] ?? "");
    $abbreviation = trim($_POST["abbreviation"] ?? "");

    if ($unitName === "") {
        $error = "Please enter a unit name.";
    } else {
        try {
            $stmt = $pdo->prepare("
                UPDATE units
                SET unit_name = ?, abbreviation = ?
                WHERE id = ?
            ");

            $stmt->execute([
                $unitName,
                $abbreviation,
                $id
            ]);

            header("Location: index.php?success=updated");
            exit;

        } catch (PDOException $e) {
            $error = $e->getCode() == "23000"
                ? "This unit name already exists."
                : "Unable to update the unit. Please try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Unit | Office Supplies Inventory</title>

    <style>
        * { box-sizing: border-box; }

        body {
            font-family: Arial, sans-serif;
            background: #f4f6f9;
            margin: 0;
            padding: 30px;
            color: #333;
        }

        .container {
            max-width: 600px;
            margin: 40px auto;
            background: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,.05);
        }

        h1 { color: #1e3a5f; }

        label {
            display: block;
            font-weight: bold;
            margin-bottom: 7px;
        }

        input {
            width: 100%;
            padding: 12px;
            margin-bottom: 20px;
            border: 1px solid #ccc;
            border-radius: 5px;
            font-size: 14px;
        }

        button, a {
            display: inline-block;
            padding: 11px 17px;
            border: none;
            border-radius: 5px;
            text-decoration: none;
            cursor: pointer;
            font-size: 14px;
        }

        button {
            background: #1e3a5f;
            color: white;
        }

        .back {
            background: #ddd;
            color: #333;
            margin-right: 8px;
        }

        .error {
            background: #f8d7da;
            color: #721c24;
            padding: 12px;
            border-radius: 5px;
            margin-bottom: 20px;
        }
    </style>
</head>

<body>

<div class="container">

    <h1>Edit Unit</h1>
    <p>Update the unit information below.</p>

    <?php if ($error !== ""): ?>
        <div class="error">
            <?php echo htmlspecialchars($error); ?>
        </div>
    <?php endif; ?>

    <form method="POST">

        <label for="unit_name">Unit Name</label>
        <input
            type="text"
            id="unit_name"
            name="unit_name"
            maxlength="50"
            value="<?php echo htmlspecialchars($unit["unit_name"]); ?>"
            required
        >

        <label for="abbreviation">Abbreviation</label>
        <input
            type="text"
            id="abbreviation"
            name="abbreviation"
            maxlength="20"
            value="<?php echo htmlspecialchars($unit["abbreviation"] ?? ""); ?>"
        >

        <a href="index.php" class="back">Cancel</a>
        <button type="submit">Save Changes</button>

    </form>

</div>

</body>
</html>
