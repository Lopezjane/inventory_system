
<?php

session_start();

require_once "config/database.php";

// If already logged in, go to dashboard
if (isset($_SESSION["user_id"])) {
    header("Location: dashboard.php");
    exit;
}

$error = "";

// Check if login form was submitted
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $username = trim($_POST["username"] ?? "");
    $password = $_POST["password"] ?? "";

    if (empty($username) || empty($password)) {

        $error = "Please enter your username and password.";

    } else {

        // Find administrator using the username
        $sql = "SELECT * FROM users WHERE username = :username LIMIT 1";

        $stmt = $pdo->prepare($sql);

        $stmt->execute([
            ":username" => $username
        ]);

        $user = $stmt->fetch();

        // Verify the entered password
        if ($user && password_verify($password, $user["password_hash"])) {

            // Create a new session ID after successful login
            session_regenerate_id(true);

            // Store administrator information in session
            $_SESSION["user_id"] = $user["id"];
            $_SESSION["full_name"] = $user["full_name"];
            $_SESSION["username"] = $user["username"];

            // Redirect to dashboard
            header("Location: dashboard.php");
            exit;

        } else {

            $error = "Invalid username or password.";

        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Admin Login | Office Supplies Inventory</title>

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            background-color: #f4f6f9;
            margin: 0;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }

        .login-container {
            width: 100%;
            max-width: 400px;
            background-color: white;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.1);
        }

        h2 {
            text-align: center;
            color: #1e3a5f;
            margin-bottom: 10px;
        }

        .subtitle {
            text-align: center;
            color: #777;
            margin-bottom: 25px;
            font-size: 14px;
        }

        label {
            display: block;
            font-weight: bold;
            margin-bottom: 7px;
        }

        input {
            width: 100%;
            padding: 12px;
            border: 1px solid #ccc;
            border-radius: 5px;
            font-size: 14px;
        }

        input:focus {
            outline: none;
            border-color: #1e3a5f;
        }

        .password-wrapper {
            display: flex;
            gap: 5px;
        }

        .password-wrapper input {
            flex: 1;
        }

        .toggle-btn {
            padding: 8px 12px;
            border: 1px solid #ccc;
            border-radius: 5px;
            background-color: #eee;
            cursor: pointer;
        }

        .login-btn {
            width: 100%;
            padding: 12px;
            background-color: #1e3a5f;
            color: white;
            border: none;
            border-radius: 5px;
            font-size: 16px;
            cursor: pointer;
            margin-top: 10px;
        }

        .login-btn:hover {
            background-color: #152c49;
        }

        .error-message {
            background-color: #f8d7da;
            color: #721c24;
            padding: 12px;
            border-radius: 5px;
            margin-bottom: 18px;
            text-align: center;
            font-size: 14px;
        }

    </style>

</head>

<body>

    <div class="login-container">

        <h2>Admin Login</h2>

        <p class="subtitle">
            Office Supplies Inventory Management System
        </p>

        <?php if (!empty($error)): ?>

            <div class="error-message">
                <?php echo htmlspecialchars($error); ?>
            </div>

        <?php endif; ?>

        <form method="POST" action="">

            <!-- Username -->
            <label for="username">Username</label>

            <input
                type="text"
                id="username"
                name="username"
                placeholder="Enter your username"
                autocomplete="username"
                required
            >

            <br><br>

            <!-- Password -->
            <label for="password">Password</label>

            <div class="password-wrapper">

                <input
                    type="password"
                    id="password"
                    name="password"
                    placeholder="Enter your password"
                    autocomplete="current-password"
                    required
                >

                <button
                    type="button"
                    class="toggle-btn"
                    onclick="togglePassword()"
                >
                    Show
                </button>

            </div>

            <br><br>

            <!-- Login Button -->
            <button type="submit" class="login-btn">
                Login
            </button>

        </form>

    </div>

    <script>

        function togglePassword() {

            const passwordInput = document.getElementById("password");
            const toggleButton = document.querySelector(".toggle-btn");

            if (passwordInput.type === "password") {

                passwordInput.type = "text";
                toggleButton.textContent = "Hide";

            } else {

                passwordInput.type = "password";
                toggleButton.textContent = "Show";

            }

        }

    </script>

</body>

</html>
