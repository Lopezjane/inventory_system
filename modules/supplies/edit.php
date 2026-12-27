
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

$itemId = (int) ($_GET["id"] ?? $_POST["item_id"] ?? 0);

if ($itemId <= 0) {
    header("Location: index.php");
    exit;
}


// GET SUPPLY DETAILS
$stmt = $pdo->prepare("
    SELECT *
    FROM items
    WHERE id = ?
");

$stmt->execute([$itemId]);
$supply = $stmt->fetch();

if (!$supply) {
    header("Location: index.php");
    exit;
}


// GET CATEGORIES
$stmt = $pdo->query("
    SELECT id, category_name
    FROM categories
    ORDER BY category_name ASC
");

$categories = $stmt->fetchAll();


// GET UNITS
$stmt = $pdo->query("
    SELECT id, unit_name, abbreviation
    FROM units
    ORDER BY unit_name ASC
");

$units = $stmt->fetchAll();


// UPDATE SUPPLY
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["update_supply"])) {

    $itemName = trim($_POST["item_name"] ?? "");
    $categoryId = (int) ($_POST["category_id"] ?? 0);
    $unitId = (int) ($_POST["unit_id"] ?? 0);
    $size = trim($_POST["size"] ?? "");
    $color = trim($_POST["color"] ?? "");
    $specification = trim($_POST["specification"] ?? "");
    $minimumStock = $_POST["minimum_stock"] ?? "0";
    $isActive = isset($_POST["is_active"]) ? 1 : 0;

    if ($itemName === "" || $categoryId <= 0 || $unitId <= 0) {

        $message = "Please complete the required fields.";
        $messageType = "error";

    } elseif (!is_numeric($minimumStock) || $minimumStock < 0) {

        $message = "Minimum stock must be a valid number.";
        $messageType = "error";

    } else {

        try {

            $stmt = $pdo->prepare("
                UPDATE items

                SET
                    item_name = :item_name,
                    category_id = :category_id,
                    unit_id = :unit_id,
                    size = :size,
                    color = :color,
                    specification = :specification,
                    minimum_stock = :minimum_stock,
                    is_active = :is_active

                WHERE id = :id
            ");

            $stmt->execute([
                ":item_name" => $itemName,
                ":category_id" => $categoryId,
                ":unit_id" => $unitId,
                ":size" => $size !== "" ? $size : null,
                ":color" => $color !== "" ? $color : null,
                ":specification" => $specification !== "" ? $specification : null,
                ":minimum_stock" => $minimumStock,
                ":is_active" => $isActive,
                ":id" => $itemId
            ]);

            header("Location: index.php?success=updated");
            exit;

        } catch (PDOException $e) {

            $message = "Unable to update the supply. Please try again.";
            $messageType = "error";
        }
    }

    // Keep submitted values in the form if validation fails
    $supply["item_name"] = $itemName;
    $supply["category_id"] = $categoryId;
    $supply["unit_id"] = $unitId;
    $supply["size"] = $size;
    $supply["color"] = $color;
    $supply["specification"] = $specification;
    $supply["minimum_stock"] = $minimumStock;
    $supply["is_active"] = $isActive;
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Supply | Office Supplies Inventory</title>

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

        .container {
            max-width: 650px;
            margin: 40px auto;
            background: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        }

        h1 {
            color: #1e3a5f;
            margin-bottom: 10px;
        }

        .description {
            color: #777;
            margin-bottom: 25px;
            font-size: 14px;
        }

        label {
            display: block;
            margin-bottom: 7px;
            font-weight: bold;
            font-size: 14px;
        }

        input,
        select,
        textarea {
            width: 100%;
            padding: 11px;
            border: 1px solid #ccc;
            border-radius: 5px;
            margin-bottom: 17px;
            font-family: Arial, sans-serif;
            font-size: 14px;
        }

        textarea {
            min-height: 80px;
            resize: vertical;
        }

        .checkbox {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 20px;
        }

        .checkbox input {
            width: auto;
            margin: 0;
        }

        button,
        a {
            display: inline-block;
            padding: 11px 16px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            text-decoration: none;
            font-size: 14px;
        }

        .primary {
            background: #1e3a5f;
            color: white;
        }

        .back {
            background: #ddd;
            color: #333;
            margin-left: 5px;
        }

        .alert {
            padding: 13px;
            margin-bottom: 20px;
            border-radius: 5px;
        }

        .error {
            background: #f8d7da;
            color: #721c24;
        }

    </style>

</head>

<body>

    <div class="container">

        <h1>Edit Supply</h1>

        <p class="description">
            Update the details of this office supply.
        </p>


        <?php if ($message !== ""): ?>

            <div class="alert <?php echo $messageType; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>

        <?php endif; ?>


        <form method="POST">

            <input
                type="hidden"
                name="item_id"
                value="<?php echo (int) $supply["id"]; ?>"
            >


            <label for="item_name">Supply Name</label>

            <input
                type="text"
                id="item_name"
                name="item_name"
                maxlength="150"
                value="<?php echo htmlspecialchars($supply["item_name"]); ?>"
                required
            >


            <label for="category_id">Category</label>

            <select id="category_id" name="category_id" required>

                <option value="">Select Category</option>

                <?php foreach ($categories as $category): ?>

                    <option
                        value="<?php echo (int) $category["id"]; ?>"
                        <?php echo ($supply["category_id"] == $category["id"]) ? "selected" : ""; ?>
                    >
                        <?php echo htmlspecialchars($category["category_name"]); ?>
                    </option>

                <?php endforeach; ?>

            </select>


            <label for="unit_id">Unit</label>

            <select id="unit_id" name="unit_id" required>

                <option value="">Select Unit</option>

                <?php foreach ($units as $unit): ?>

                    <option
                        value="<?php echo (int) $unit["id"]; ?>"
                        <?php echo ($supply["unit_id"] == $unit["id"]) ? "selected" : ""; ?>
                    >

                        <?php echo htmlspecialchars($unit["unit_name"]); ?>

                        <?php if (!empty($unit["abbreviation"])): ?>
                            (<?php echo htmlspecialchars($unit["abbreviation"]); ?>)
                        <?php endif; ?>

                    </option>

                <?php endforeach; ?>

            </select>


            <label for="size">Size (Optional)</label>

            <input
                type="text"
                id="size"
                name="size"
                maxlength="100"
                value="<?php echo htmlspecialchars($supply["size"] ?? ""); ?>"
            >


            <label for="color">Color (Optional)</label>

            <input
                type="text"
                id="color"
                name="color"
                maxlength="100"
                value="<?php echo htmlspecialchars($supply["color"] ?? ""); ?>"
            >


            <label for="specification">Specification (Optional)</label>

            <textarea
                id="specification"
                name="specification"
            ><?php echo htmlspecialchars($supply["specification"] ?? ""); ?></textarea>


            <label for="minimum_stock">Minimum Stock</label>

            <input
                type="number"
                id="minimum_stock"
                name="minimum_stock"
                min="0"
                step="0.01"
                value="<?php echo htmlspecialchars((string) $supply["minimum_stock"]); ?>"
                required
            >


            <div class="checkbox">

                <input
                    type="checkbox"
                    id="is_active"
                    name="is_active"
                    value="1"
                    <?php echo $supply["is_active"] ? "checked" : ""; ?>
                >

                <label for="is_active">
                    Active Supply
                </label>

            </div>


            <button
                type="submit"
                name="update_supply"
                class="primary"
            >
                Save Changes
            </button>

            <a href="index.php" class="back">
                Cancel
            </a>

        </form>

    </div>

</body>

</html>
