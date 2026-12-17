
<?php
ob_start();
session_start();
require_once "db.php";

$error = "";

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$name = "";
$email = "";
$role = "student";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $name = trim($_POST["full_name"] ?? "");
    $email = strtolower(trim($_POST["email"] ?? ""));
    $password = $_POST["password"] ?? "";
    $role = $_POST["role"] ?? "student";
    $token = $_POST["csrf_token"] ?? "";

    if (
        empty($_SESSION["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $token)
    ) {
        $error = "Invalid request. Please refresh the page and try again.";

    } elseif ($name === "" || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid name and email.";

    } elseif (strtolower(substr(strrchr($email, "@") ?: "", 1)) !== "tamcc.edu.gd") {
        $error = "Please use your official TAMCC email address.";

    } elseif (!in_array($role, ["student", "worker"], true)) {
        $error = "Invalid account type.";

    } elseif (strlen($password) < 8) {
        $error = "Password must contain at least 8 characters.";

    } else {

        try {

            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

            // PostgreSQL expects explicit boolean values.
            $isApproved = ($role === "student") ? "true" : "false";

            $sql = "INSERT INTO users
                    (full_name, email, password, role, is_approved)
                    VALUES
                    (:name, :email, :password, :role, CAST(:approved AS BOOLEAN))";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                ":name" => $name,
                ":email" => $email,
                ":password" => $hashedPassword,
                ":role" => $role,
                ":approved" => $isApproved
            ]);

            unset($_SESSION["csrf_token"]);

            if ($role === "worker") {
                header("Location: login.php?registered=worker");
            } else {
                header("Location: login.php?registered=student");
            }

            exit;

        } catch (PDOException $e) {

            if ($e->getCode() === "23505") {

                $error = "This email is already registered.";

            } else {

                error_log($e->getMessage());
                $error = "Something went wrong. Please try again.";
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

    <title>Join QuickBite</title>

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

        <span class="eyebrow">JOIN THE COMMUNITY</span>

        <h1>Create your account.</h1>

        <p class="auth-description">
            Join QuickBite and make campus life a little easier.
        </p>

        <?php if ($error): ?>
            <div class="error-message">
                <?= htmlspecialchars($error, ENT_QUOTES, "UTF-8") ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="register.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION["csrf_token"], ENT_QUOTES, "UTF-8") ?>"
            >

            <label>Full Name</label>

            <input
                type="text"
                name="full_name"
                placeholder="Enter your full name"
                maxlength="100"
                autocomplete="name"
                value="<?= htmlspecialchars($name, ENT_QUOTES, "UTF-8") ?>"
                required
            >

            <label>TAMCC Email Address</label>

            <input
                type="email"
                name="email"
                placeholder="example@tamcc.edu.gd"
                maxlength="150"
                autocomplete="email"
                value="<?= htmlspecialchars($email, ENT_QUOTES, "UTF-8") ?>"
                required
            >

            <label>Password</label>

            <input
                type="password"
                name="password"
                placeholder="Create a password"
                minlength="8"
                autocomplete="new-password"
                required
            >

            <label>I want to join as a...</label>

            <select name="role" required>

                <option value="student"
                    <?= $role === "student" ? "selected" : "" ?>>
                    Student / Customer
                </option>

                <option value="worker"
                    <?= $role === "worker" ? "selected" : "" ?>>
                    Delivery Worker
                </option>

            </select>

            <button type="submit" class="auth-submit">
                Create Account →
            </button>

        </form>

        <p class="auth-switch">
            Already have an account?
            <a href="login.php">Log in</a>
        </p>

    </div>

    <p class="auth-footer">
        © 2026 QuickBite | TAMCC Campus Delivery
    </p>

</div>

</body>
</html>
