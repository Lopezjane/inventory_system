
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

$id = (int) ($_GET["id"] ?? 0);

if ($id <= 0) {
    header("Location: index.php");
    exit;
}

// Get existing category
$stmt = $pdo->prepare("
    SELECT *
    FROM categories
    WHERE id = ?
");

$stmt->execute([$id]);

$category = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$category) {
    header("Location: index.php");
    exit;
}

$error = "";

// UPDATE CATEGORY
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $categoryName = trim($_POST["category_name"]);
    $description = trim($_POST["description"]);

    if ($categoryName === "") {

        $error = "Category name is required.";

    } else {

        try {

            $stmt = $pdo->prepare("
                UPDATE categories
                SET category_name = ?,
                    description = ?
                WHERE id = ?
            ");

            $stmt->execute([
                $categoryName,
                $description,
                $id
            ]);

            header("Location: index.php?success=updated");
            exit;

        } catch (PDOException $e) {

            if ($e->getCode() == "23000") {
                $error = "This category name already exists.";
            } else {
                $error = "Unable to update category. Please try again.";
            }

        }

    }

}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Category | Office Supplies Inventory</title>

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            background: #f4f6f9;
            margin: 0;
            padding: 30px;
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
            margin-top: 0;
        }

        label {
            display: block;
            margin-bottom: 7px;
            font-weight: bold;
            font-size: 14px;
        }

        input,
        textarea {
            width: 100%;
            padding: 12px;
            margin-bottom: 20px;
            border: 1px solid #ccc;
            border-radius: 5px;
            font-size: 14px;
            font-family: Arial, sans-serif;
        }

        textarea {
            min-height: 100px;
            resize: vertical;
        }

        button,
        a {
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

        <h1>Edit Category</h1>

        <p>Update the category information below.</p>

        <?php if ($error !== ""): ?>

            <div class="error">
                <?php echo htmlspecialchars($error); ?>
            </div>

        <?php endif; ?>

        <form method="POST">

            <label for="category_name">
                Category Name
            </label>

            <input
                type="text"
                id="category_name"
                name="category_name"
                value="<?php echo htmlspecialchars($category["category_name"]); ?>"
                maxlength="100"
                required
            >

            <label for="description">
                Description (Optional)
            </label>

            <textarea
                id="description"
                name="description"
            ><?php echo htmlspecialchars($category["description"] ?? ""); ?></textarea>

            <a href="index.php" class="back">
                Cancel
            </a>

            <button type="submit">
                Save Changes
            </button>

        </form>

    </div>

</body>

</html>
