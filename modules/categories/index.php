
<?php

session_start();

// Prevent browser from caching this page
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: 0");

// Check administrator login
if (!isset($_SESSION["user_id"])) {
    header("Location: ../../login.php");
    exit;
}

// Connect to database
require_once "../../config/database.php";

$message = "";
$messageType = "";

// ADD CATEGORY
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_category"])) {

    $categoryName = trim($_POST["category_name"]);
    $description = trim($_POST["description"]);

    if ($categoryName === "") {
        $message = "Please enter a category name.";
        $messageType = "error";
    } else {

        try {

            $stmt = $pdo->prepare("
                INSERT INTO categories (category_name, description)
                VALUES (:category_name, :description)
            ");

            $stmt->execute([
                ":category_name" => $categoryName,
                ":description" => $description
            ]);

            header("Location: index.php?success=added");
            exit;

        } catch (PDOException $e) {

            if ($e->getCode() == "23000") {
                $message = "This category already exists.";
            } else {
                $message = "Unable to save the category. Please try again.";
            }

            $messageType = "error";
        }
    }
}

// DELETE CATEGORY
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["delete_category"])) {

    $categoryId = (int) $_POST["category_id"];

    // Check whether this category is already assigned to a supply
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM items
        WHERE category_id = ?
    ");

    $stmt->execute([$categoryId]);
    $itemCount = $stmt->fetchColumn();

    if ($itemCount > 0) {

        $message = "This category cannot be deleted because it is assigned to existing supplies.";
        $messageType = "error";

    } else {

        $stmt = $pdo->prepare("
            DELETE FROM categories
            WHERE id = ?
        ");

        $stmt->execute([$categoryId]);

        header("Location: index.php?success=deleted");
        exit;
    }
}

// SUCCESS MESSAGES
if (isset($_GET["success"])) {

    if ($_GET["success"] === "added") {
        $message = "Category added successfully!";
        $messageType = "success";
    }

    if ($_GET["success"] === "updated") {
        $message = "Category updated successfully!";
        $messageType = "success";
    }

    if ($_GET["success"] === "deleted") {
        $message = "Category deleted successfully!";
        $messageType = "success";
    }
}

// SEARCH
$search = trim($_GET["search"] ?? "");

$stmt = $pdo->prepare("
    SELECT
        c.id,
        c.category_name,
        c.description,
        c.created_at,
        COUNT(i.id) AS supply_count

    FROM categories c

    LEFT JOIN items i
        ON c.id = i.category_id

    WHERE c.category_name LIKE :search

    GROUP BY
        c.id,
        c.category_name,
        c.description,
        c.created_at

    ORDER BY c.category_name ASC
");

$stmt->execute([
    ":search" => "%" . $search . "%"
]);

$categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Categories | Office Supplies Inventory</title>

    <link rel="stylesheet" href="../../assets/css/style.css">

</head>

<body>

    <aside class="sidebar">

        <h2>Office Supplies<br>Inventory System</h2>

        <a href="../../dashboard.php">Dashboard</a>

        <a href="index.php" class="active">Categories</a>

        <a href="../supplies/index.php">Supplies</a>

        <a href="../inventory/history.php">Inventory History</a>

        <a href="../staff/index.php">Staff</a>

        <a href="../reports/index.php">Reports</a>

        <div class="logout">
            <a href="../../logout.php">Logout</a>
        </div>

    </aside>


<main class="main-content categories-page">

        <div class="topbar">

            <h1>Category Management</h1>

            <p>
                Organize your office supplies into categories.
            </p>

        </div>


        <?php if ($message !== ""): ?>

            <div class="alert <?php echo $messageType; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>

        <?php endif; ?>


        <div class="content">


            <!-- ADD CATEGORY FORM -->
            <section class="panel">

                <h2>Add New Category</h2>

                <form method="POST">

                    <label for="category_name">
                        Category Name
                    </label>

                    <input
                        type="text"
                        id="category_name"
                        name="category_name"
                        placeholder="Example: Paper Products"
                        maxlength="100"
                        required
                    >

                    <label for="description">
                        Description (Optional)
                    </label>

                    <textarea
                        id="description"
                        name="description"
                        placeholder="Enter a short description"
                    ></textarea>

                    <button
                        type="submit"
                        name="add_category"
                        class="primary"
                    >
                        Add Category
                    </button>

                </form>

            </section>


            <!-- CATEGORY LIST -->
            <section class="panel">

                <h2>Category List</h2>

                <form method="GET" class="search-form">

                    <input
                        type="text"
                        name="search"
                        placeholder="Search category..."
                        value="<?php echo htmlspecialchars($search); ?>"
                    >

                    <button type="submit" class="primary">
                        Search
                    </button>

                </form>


                <table>

                    <thead>

                        <tr>
                            <th>Category Name</th>
                            <th>Description</th>
                            <th>Supplies</th>
                            <th>Actions</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if (count($categories) > 0): ?>

                            <?php foreach ($categories as $category): ?>

                                <tr>

                                    <td>
                                        <strong>
                                            <?php echo htmlspecialchars($category["category_name"]); ?>
                                        </strong>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($category["description"] ?? ""); ?>
                                    </td>

                                    <td>
                                        <?php echo (int) $category["supply_count"]; ?>
                                    </td>

                                    <td>

                                        <div class="actions">

                                            <a
                                                class="button edit"
                                                href="edit.php?id=<?php echo (int) $category["id"]; ?>"
                                            >
                                                Edit
                                            </a>

                                            <form method="POST"
                                                onsubmit="return confirm('Are you sure you want to delete this category?');">

                                                <input
                                                    type="hidden"
                                                    name="category_id"
                                                    value="<?php echo (int) $category["id"]; ?>"
                                                >

                                                <button
                                                    type="submit"
                                                    name="delete_category"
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
                                    No categories found.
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
