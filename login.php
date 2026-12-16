
<?php
ob_start();
session_start();
require_once "db.php";

$error = "";
$success = "";

if (isset($_GET["registered"])) {

    if ($_GET["registered"] === "student") {
        $success = "Your account was created successfully! You can now log in.";

    } elseif ($_GET["registered"] === "worker") {
        $success = "Your worker application was submitted! You can log in after admin approval.";
    }
}

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = strtolower(trim($_POST["email"] ?? ""));
    $password = $_POST["password"] ?? "";
    $token = $_POST["csrf_token"] ?? "";

    if (
        empty($_SESSION["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $token)
    ) {

        $error = "Invalid request. Please refresh the page.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error = "Please enter a valid email address.";

    } else {

        try {

            $stmt = $pdo->prepare("
                SELECT
                    id,
                    full_name,
                    email,
                    password,
                    role,
                    is_approved,
                    is_suspended
                FROM users
                WHERE email = :email
                LIMIT 1
            ");

            $stmt->execute([
                ":email" => $email
            ]);

            $user = $stmt->fetch();

            if ($user && password_verify($password, $user["password"])) {

                // Check whether the worker is suspended.
                if (
                    $user["role"] === "worker" &&
                    (bool)$user["is_suspended"]
                ) {

                    $error = "Your worker account has been suspended. Please contact the administrator.";

                // Check whether the worker has been approved.
                } elseif (
                    $user["role"] === "worker" &&
                    !(bool)$user["is_approved"]
                ) {

                    $error = "Your worker application is still awaiting admin approval.";

                } elseif (!in_array(
                    $user["role"],
                    ["student", "worker", "admin"],
                    true
                )) {

                    $error = "Invalid account permissions.";

                } else {

                    // Secure the login session.
                    session_regenerate_id(true);

                    $_SESSION["user_id"] = (int)$user["id"];
                    $_SESSION["full_name"] = $user["full_name"];
                    $_SESSION["email"] = $user["email"];
                    $_SESSION["role"] = $user["role"];

                    // Redirect according to account type.
                    if ($user["role"] === "admin") {

                        header("Location: admin.php");
                        exit;

                    } elseif ($user["role"] === "student") {

                        header("Location: dashboard.php");
                        exit;

                    } elseif ($user["role"] === "worker") {

                        header("Location: worker.php");
                        exit;
                    }
                }

            } else {

                $error = "Incorrect email or password. Please try again.";
            }

        } catch (PDOException $e) {

            error_log($e->getMessage());

            $error = "Something went wrong. Please try again.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login | QuickBite</title>

    <link rel="stylesheet" href="style.css">
    <script src="script.js" defer></script>
</head>

<body class="auth-body">

<div class="auth-container">

    <a href="index.php" class="back-button">
        ← Back to Home
    </a>

    <a href="index.php" class="logo">
        Quick<span>Bite.</span>
    </a>

    <div class="auth-card">

        <span class="eyebrow">WELCOME BACK</span>

        <h1>Let's get you in.</h1>

        <p class="auth-description">
            Log in to continue with QuickBite.
        </p>

        <?php if ($success): ?>

            <div class="success-message">
                <?= htmlspecialchars($success, ENT_QUOTES, "UTF-8") ?>
            </div>

        <?php endif; ?>

        <?php if ($error): ?>

            <div class="error-message">
                <?= htmlspecialchars($error, ENT_QUOTES, "UTF-8") ?>
            </div>

        <?php endif; ?>

        <form method="POST" action="login.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, "UTF-8") ?>"
            >

            <label>Email Address</label>

            <input
                type="email"
                name="email"
                placeholder="Enter your TAMCC email"
                autocomplete="username"
                maxlength="150"
                required
            >

            <label>Password</label>

            <input
                type="password"
                name="password"
                placeholder="Enter your password"
                autocomplete="current-password"
                required
            >

            <button type="submit" class="auth-submit">
                Log In →
            </button>

        </form>

        <p class="auth-switch">
            Don't have an account?
            <a href="register.php">Create one</a>
        </p>

    </div>

    <p class="auth-footer">
        © 2026 QuickBite | TAMCC Campus Delivery
    </p>

</div>

</body>
</html>
