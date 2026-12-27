
<?php

require_once "config/database.php";

// Check if an administrator account already exists
$stmt = $pdo->query("SELECT COUNT(*) FROM users");
$userCount = $stmt->fetchColumn();

$message = "";
$messageType = "";

if ($_SERVER["REQUEST_METHOD"] === "POST" && $userCount == 0) {

    // Get form values
    $fullName = trim($_POST["full_name"] ?? "");
    $username = trim($_POST["username"] ?? "");
    $password = $_POST["password"] ?? "";
    $confirmPassword = $_POST["confirm_password"] ?? "";

    // Validate required fields
    if (
        empty($fullName) ||
        empty($username) ||
        empty($password) ||
        empty($confirmPassword)
    ) {

        $message = "Please complete all required fields.";
        $messageType = "error";

    } elseif (strlen($password) < 8) {

        $message = "Password must be at least 8 characters.";
        $messageType = "error";

    } elseif ($password !== $confirmPassword) {

        $message = "Passwords do not match.";
        $messageType = "error";

    } else {

        // Securely hash the password
        $passwordHash = password_hash(
            $password,
            PASSWORD_DEFAULT
        );

        // Insert administrator account into database
        $sql = "INSERT INTO users
                (full_name, username, password_hash)
                VALUES
                (:full_name, :username, :password_hash)";

        $stmt = $pdo->prepare($sql);

        try {

            $stmt->execute([
                ":full_name" => $fullName,
                ":username" => $username,
                ":password_hash" => $passwordHash
            ]);

            $message = "Administrator account created successfully!";
            $messageType = "success";

            // Update account count
            $userCount = 1;

        } catch (PDOException $e) {

            if ($e->getCode() === "23000") {
                $message = "Username already exists. Please choose another username.";
            } else {
                $message = "Something went wrong while creating your account.";
            }

            $messageType = "error";
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Create Admin Account</title>

    <style>

        body {
            font-family: Arial, sans-serif;
            background-color: #f4f6f9;
            margin: 0;
            padding: 30px;
        }

        .container {
            max-width: 400px;
            margin: 50px auto;
            background-color: white;
            padding: 25px;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        h2 {
            text-align: center;
            color: #333;
            margin-bottom: 25px;
        }

        label {
            font-weight: bold;
            display: block;
            margin-bottom: 7px;
        }

        input {
            width: 100%;
            padding: 11px;
            border: 1px solid #ccc;
            border-radius: 5px;
            box-sizing: border-box;
            font-size: 14px;
        }

        .password-wrapper {
            display: flex;
            gap: 5px;
        }

        .password-wrapper input {
            flex: 1;
        }

        .toggle-btn {
            padding: 8px 10px;
            border: 1px solid #ccc;
            border-radius: 5px;
            background-color: #eee;
            cursor: pointer;
        }

        .submit-btn {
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

        .submit-btn:hover {
            background-color: #152c49;
        }

        .message {
            padding: 12px;
            border-radius: 5px;
            margin-bottom: 15px;
            text-align: center;
        }

        .success {
            background-color: #d4edda;
            color: #155724;
        }

        .error {
            background-color: #f8d7da;
            color: #721c24;
        }

        .notice {
            text-align: center;
            color: #555;
        }

    </style>

</head>

<body>

    <div class="container">

        <h2>Create Administrator Account</h2>

        <?php if (!empty($message)): ?>

            <div class="message <?php echo $messageType; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>

        <?php endif; ?>


        <?php if ($userCount > 0 && empty($message)): ?>

            <p class="notice">
                An administrator account already exists.
            </p>

        <?php elseif ($userCount == 0): ?>

            <form method="POST">

                <!-- Full Name -->
                <label for="full_name">Full Name</label>

                <input
                    type="text"
                    id="full_name"
                    name="full_name"
                    placeholder="Enter your full name"
                    required
                >

                <br><br>


                <!-- Username -->
                <label for="username">Username</label>

                <input
                    type="text"
                    id="username"
                    name="username"
                    placeholder="Enter your username"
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
                        minlength="8"
                        required
                    >

                    <button
                        type="button"
                        class="toggle-btn"
                        onclick="togglePassword('password', this)"
                    >
                        Show
                    </button>

                </div>

                <br>


                <!-- Confirm Password -->
                <label for="confirm_password">Confirm Password</label>

                <div class="password-wrapper">

                    <input
                        type="password"
                        id="confirm_password"
                        name="confirm_password"
                        placeholder="Confirm your password"
                        minlength="8"
                        required
                    >

                    <button
                        type="button"
                        class="toggle-btn"
                        onclick="togglePassword('confirm_password', this)"
                    >
                        Show
                    </button>

                </div>

                <br>


                <!-- Submit Button -->
                <button type="submit" class="submit-btn">
                    Create Account
                </button>

            </form>

        <?php endif; ?>

    </div>


    <!-- JavaScript for Show/Hide Password -->
    <script>

        function togglePassword(inputId, button) {

            const passwordInput = document.getElementById(inputId);

            if (passwordInput.type === "password") {

                passwordInput.type = "text";
                button.textContent = "Hide";

            } else {

                passwordInput.type = "password";
                button.textContent = "Show";

            }

        }

    </script>

</body>

</html>
