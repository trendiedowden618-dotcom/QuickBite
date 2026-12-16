
<?php
ob_start();
session_start();
require_once "db.php";


if (
    !isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "admin"
) {
    header("Location: login.php");
    exit;
}

$adminId = (int)$_SESSION["user_id"];

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$success = "";
$error = "";


function pgBool($value): bool {
    return $value === true ||
           $value === 1 ||
           $value === "1" ||
           $value === "t" ||
           $value === "true";
}


function adminEscape($value): string {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        "UTF-8"
    );
}




if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";

    if (
        empty($_SESSION["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $token)
    ) {

        $error = "Invalid request. Please refresh the page.";

    } else {

        $action = $_POST["action"] ?? "";
        $userId = (int)($_POST["user_id"] ?? 0);

        if ($userId <= 0) {

            $error = "Invalid worker account.";

        } elseif ($userId === $adminId) {

            $error = "You cannot change your own admin account.";

        } else {

           
            if ($action === "approve_worker") {

                $stmt = $pdo->prepare("
                    UPDATE users
                    SET is_approved = TRUE
                    WHERE id = ?
                    AND role = 'worker'
                    AND is_suspended = FALSE
                ");

                $stmt->execute([$userId]);

                $success = $stmt->rowCount()
                    ? "Worker approved successfully."
                    : "Worker could not be approved.";

            }

          
            elseif ($action === "reject_worker") {

                $stmt = $pdo->prepare("
                    DELETE FROM users
                    WHERE id = ?
                    AND role = 'worker'
                    AND is_approved = FALSE
                ");

                $stmt->execute([$userId]);

                $success = $stmt->rowCount()
                    ? "Pending worker application removed."
                    : "Application could not be removed.";

            }

          
            elseif ($action === "toggle_availability") {

                $stmt = $pdo->prepare("
                    UPDATE users
                    SET is_available = NOT is_available
                    WHERE id = ?
                    AND role = 'worker'
                    AND is_approved = TRUE
                    AND is_suspended = FALSE
                ");

                $stmt->execute([$userId]);

                $success = $stmt->rowCount()
                    ? "Worker availability updated."
                    : "Worker availability could not be updated.";

            }

           
            elseif ($action === "suspend_worker") {

              
                $check = $pdo->prepare("
                    SELECT COUNT(*)
                    FROM delivery_requests
                    WHERE worker_id = ?
                    AND order_status NOT IN ('delivered', 'cancelled')
                ");

                $check->execute([$userId]);

                $activeAssignments = (int)$check->fetchColumn();

                if ($activeAssignments > 0) {

                    $error = "This worker has active orders. Resolve those orders before suspending the account.";

                } else {

                    $stmt = $pdo->prepare("
                        UPDATE users
                        SET is_suspended = TRUE,
                            is_available = FALSE
                        WHERE id = ?
                        AND role = 'worker'
                        AND is_approved = TRUE
                    ");

                    $stmt->execute([$userId]);

                    $success = $stmt->rowCount()
                        ? "Worker suspended successfully."
                        : "Worker could not be suspended.";
                }

            }

          
            elseif ($action === "restore_worker") {

                $stmt = $pdo->prepare("
                    UPDATE users
                    SET is_suspended = FALSE,
                        is_available = FALSE
                    WHERE id = ?
                    AND role = 'worker'
                    AND is_approved = TRUE
                ");

                $stmt->execute([$userId]);

                $success = $stmt->rowCount()
                    ? "Worker restored successfully. They can now log in and choose their availability."
                    : "Worker could not be restored.";

            }

          
            elseif ($action === "edit_worker") {

                $fullName = trim($_POST["full_name"] ?? "");
                $email = strtolower(trim($_POST["email"] ?? ""));

                if ($fullName === "" || strlen($fullName) > 100) {

                    $error = "Enter a valid worker name (maximum 100 characters).";

                } elseif (
                    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
                    strlen($email) > 150
                ) {

                    $error = "Enter a valid email address.";

                } elseif (!str_ends_with($email, "@tamcc.edu.gd")) {

                    $error = "Worker email must use a TAMCC email address.";

                } else {

                    $checkEmail = $pdo->prepare("
                        SELECT id
                        FROM users
                        WHERE email = ?
                        AND id != ?
                        LIMIT 1
                    ");

                    $checkEmail->execute([$email, $userId]);

                    if ($checkEmail->fetch()) {

                        $error = "That email address is already being used.";

                    } else {

                        $stmt = $pdo->prepare("
                            UPDATE users
                            SET full_name = ?,
                                email = ?
                            WHERE id = ?
                            AND role = 'worker'
                        ");

                        $stmt->execute([
                            $fullName,
                            $email,
                            $userId
                        ]);

                        $success = "Worker details updated successfully.";
                    }
                }

            }

            else {

                $error = "Invalid action.";
            }
        }
    }
}




$totalUsers = (int)$pdo->query("
    SELECT COUNT(*)
    FROM users
    WHERE role IN ('student', 'worker')
")->fetchColumn();

$totalStudents = (int)$pdo->query("
    SELECT COUNT(*)
    FROM users
    WHERE role = 'student'
")->fetchColumn();

$totalWorkers = (int)$pdo->query("
    SELECT COUNT(*)
    FROM users
    WHERE role = 'worker'
    AND is_approved = TRUE
    AND is_suspended = FALSE
")->fetchColumn();

$pendingWorkers = (int)$pdo->query("
    SELECT COUNT(*)
    FROM users
    WHERE role = 'worker'
    AND is_approved = FALSE
")->fetchColumn();

$suspendedWorkers = (int)$pdo->query("
    SELECT COUNT(*)
    FROM users
    WHERE role = 'worker'
    AND is_suspended = TRUE
")->fetchColumn();

$totalOrders = (int)$pdo->query("
    SELECT COUNT(*)
    FROM delivery_requests
")->fetchColumn();

$activeOrders = (int)$pdo->query("
    SELECT COUNT(*)
    FROM delivery_requests
    WHERE order_status NOT IN ('delivered', 'cancelled')
")->fetchColumn();

$completedOrders = (int)$pdo->query("
    SELECT COUNT(*)
    FROM delivery_requests
    WHERE order_status = 'delivered'
")->fetchColumn();



$showStudents = ($_GET["view"] ?? "") === "students";
$studentSearch = trim($_GET["search"] ?? "");

$students = [];

if ($showStudents) {

    $searchTerm = "%" . $studentSearch . "%";

    $studentQuery = $pdo->prepare("
        SELECT
            u.id,
            u.full_name,
            u.email,
            u.created_at,
            (
                SELECT COUNT(*)
                FROM delivery_requests d
                WHERE d.customer_id = u.id
            ) AS total_orders
        FROM users u
        WHERE u.role = 'student'
        AND (
            u.full_name ILIKE ?
            OR u.email ILIKE ?
        )
        ORDER BY u.created_at DESC
    ");

    $studentQuery->execute([
        $searchTerm,
        $searchTerm
    ]);

    $students = $studentQuery->fetchAll();
}



$pendingApplications = $pdo->query("
    SELECT id, full_name, email, created_at
    FROM users
    WHERE role = 'worker'
    AND is_approved = FALSE
    ORDER BY created_at DESC
")->fetchAll();



$workers = $pdo->query("
    SELECT
        id,
        full_name,
        email,
        is_approved,
        is_available,
        is_suspended
    FROM users
    WHERE role = 'worker'
    ORDER BY created_at DESC
")->fetchAll();



$orders = $pdo->query("
    SELECT
        d.id,
        d.order_description,
        d.pickup_location,
        d.delivery_location,
        d.order_status,
        d.created_at,
        customer.full_name AS customer_name,
        worker.full_name AS worker_name
    FROM delivery_requests d
    JOIN users customer
        ON d.customer_id = customer.id
    LEFT JOIN users worker
        ON d.worker_id = worker.id
    ORDER BY d.created_at DESC
    LIMIT 50
")->fetchAll();

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Admin Dashboard | QuickBite</title>

    <link rel="stylesheet" href="style.css">

</head>

<body>

<div class="dashboard-container">

    <header class="dashboard-header">

        <div>

            <p class="dashboard-label">
                QUICKBITE ADMINISTRATION
            </p>

            <h1>
                Welcome, <?= adminEscape($_SESSION["full_name"]) ?>!
            </h1>

            <p>Manage your campus delivery platform.</p>

        </div>

        <a href="logout.php" class="logout-button">
            Log Out
        </a>

    </header>


    <?php if ($success): ?>

        <div class="success-message">
            <?= adminEscape($success) ?>
        </div>

    <?php endif; ?>


    <?php if ($error): ?>

        <div class="error-message">
            <?= adminEscape($error) ?>
        </div>

    <?php endif; ?>



    <section class="dashboard-stats">

        <div class="stat-card">
            <h3>Total Users</h3>
            <strong><?= $totalUsers ?></strong>
        </div>

        <a
            href="admin.php?view=students#student-list"
            class="stat-card student-stat-card"
            style="text-decoration:none; color:inherit;"
        >

            <h3>Students</h3>
            <strong><?= $totalStudents ?></strong>
            <small>Click to view students →</small>

        </a>

        <div class="stat-card">
            <h3>Active Approved Workers</h3>
            <strong><?= $totalWorkers ?></strong>
        </div>

        <div class="stat-card">
            <h3>Pending Applications</h3>
            <strong><?= $pendingWorkers ?></strong>
        </div>

        <div class="stat-card">
            <h3>Suspended Workers</h3>
            <strong><?= $suspendedWorkers ?></strong>
        </div>

        <div class="stat-card">
            <h3>Total Orders</h3>
            <strong><?= $totalOrders ?></strong>
        </div>

        <div class="stat-card">
            <h3>Active Orders</h3>
            <strong><?= $activeOrders ?></strong>
        </div>

        <div class="stat-card">
            <h3>Completed Orders</h3>
            <strong><?= $completedOrders ?></strong>
        </div>

    </section>


  

    <?php if ($showStudents): ?>

        <section class="dashboard-section" id="student-list">

            <div class="section-heading">

                <div>
                    <h2>Registered Students</h2>
                    <p>View the students who have registered with QuickBite.</p>
                </div>

                <span><?= count($students) ?> found</span>

            </div>


            <form
                method="GET"
                action="admin.php"
                class="student-search-form"
            >

                <input
                    type="hidden"
                    name="view"
                    value="students"
                >

                <input
                    type="search"
                    name="search"
                    placeholder="Search by student name or email..."
                    value="<?= adminEscape($studentSearch) ?>"
                >

                <button type="submit" class="primary-button">
                    Search
                </button>

                <?php if ($studentSearch !== ""): ?>

                    <a
                        href="admin.php?view=students#student-list"
                        class="secondary-button"
                    >
                        Clear
                    </a>

                <?php endif; ?>

            </form>


            <?php if (empty($students)): ?>

                <p>No students found.</p>

            <?php else: ?>

                <?php foreach ($students as $student): ?>

                    <div class="admin-user-card">

                        <div>

                            <h3>
                                <?= adminEscape($student["full_name"]) ?>
                            </h3>

                            <p>
                                <?= adminEscape($student["email"]) ?>
                            </p>

                            <small>
                                Student ID: <?= (int)$student["id"] ?>
                            </small>

                            <br>

                            <small>
                                Registered:
                                <?= adminEscape($student["created_at"]) ?>
                            </small>

                        </div>

                        <div class="student-order-count">

                            <strong>
                                <?= (int)$student["total_orders"] ?>
                            </strong>

                            <small>
                                <?= (int)$student["total_orders"] === 1
                                    ? "Order"
                                    : "Orders" ?>
                            </small>

                        </div>

                    </div>

                <?php endforeach; ?>

            <?php endif; ?>


            <a
                href="admin.php"
                class="secondary-button student-back-button"
            >
                ← Back to Dashboard
            </a>

        </section>

    <?php endif; ?>


 
    <section class="dashboard-section">

        <div class="section-heading">

            <h2>Worker Applications</h2>

            <span><?= $pendingWorkers ?> pending</span>

        </div>


        <?php if (empty($pendingApplications)): ?>

            <p>No pending worker applications.</p>

        <?php else: ?>

            <?php foreach ($pendingApplications as $worker): ?>

                <div class="admin-user-card">

                    <div>

                        <h3>
                            <?= adminEscape($worker["full_name"]) ?>
                        </h3>

                        <p>
                            <?= adminEscape($worker["email"]) ?>
                        </p>

                        <small>
                            Applied:
                            <?= adminEscape($worker["created_at"]) ?>
                        </small>

                    </div>


                    <div class="admin-actions">

                        <form method="POST">

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= adminEscape($_SESSION["csrf_token"]) ?>"
                            >

                            <input
                                type="hidden"
                                name="action"
                                value="approve_worker"
                            >

                            <input
                                type="hidden"
                                name="user_id"
                                value="<?= (int)$worker["id"] ?>"
                            >

                            <button type="submit" class="primary-button">
                                Approve
                            </button>

                        </form>


                        <form
                            method="POST"
                            onsubmit="return confirm('Permanently remove this pending application?');"
                        >

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= adminEscape($_SESSION["csrf_token"]) ?>"
                            >

                            <input
                                type="hidden"
                                name="action"
                                value="reject_worker"
                            >

                            <input
                                type="hidden"
                                name="user_id"
                                value="<?= (int)$worker["id"] ?>"
                            >

                            <button type="submit" class="danger-button">
                                Reject
                            </button>

                        </form>

                    </div>

                </div>

            <?php endforeach; ?>

        <?php endif; ?>

    </section>



    <section class="dashboard-section">

        <h2>Manage Workers</h2>


        <?php if (empty($workers)): ?>

            <p>No registered workers yet.</p>

        <?php else: ?>

            <?php foreach ($workers as $worker): ?>

                <?php
                    $approved = pgBool($worker["is_approved"]);
                    $available = pgBool($worker["is_available"]);
                    $suspended = pgBool($worker["is_suspended"]);
                ?>

                <div class="admin-user-card">

                    <div>

                        <h3>
                            <?= adminEscape($worker["full_name"]) ?>
                        </h3>

                        <p>
                            <?= adminEscape($worker["email"]) ?>
                        </p>

                        <small>

                            <?php if (!$approved): ?>

                                Pending approval

                            <?php elseif ($suspended): ?>

                                Suspended

                            <?php else: ?>

                                Approved

                            <?php endif; ?>

                            ·

                            <?php if ($suspended): ?>

                                Not available

                            <?php else: ?>

                                <?= $available ? "Available" : "Unavailable" ?>

                            <?php endif; ?>

                        </small>

                    </div>


                    <?php if ($approved): ?>

                        <div class="admin-actions">


                           

                            <details class="admin-edit-details">

                                <summary class="secondary-button">
                                    Edit Details
                                </summary>

                                <form
                                    method="POST"
                                    class="admin-edit-form"
                                >

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= adminEscape($_SESSION["csrf_token"]) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="edit_worker"
                                    >

                                    <input
                                        type="hidden"
                                        name="user_id"
                                        value="<?= (int)$worker["id"] ?>"
                                    >

                                    <label>Full Name</label>

                                    <input
                                        type="text"
                                        name="full_name"
                                        value="<?= adminEscape($worker["full_name"]) ?>"
                                        maxlength="100"
                                        required
                                    >

                                    <label>Email Address</label>

                                    <input
                                        type="email"
                                        name="email"
                                        value="<?= adminEscape($worker["email"]) ?>"
                                        maxlength="150"
                                        required
                                    >

                                    <button
                                        type="submit"
                                        class="primary-button"
                                    >
                                        Save Changes
                                    </button>

                                </form>

                            </details>


                           

                            <?php if (!$suspended): ?>

                                <form method="POST">

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= adminEscape($_SESSION["csrf_token"]) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="toggle_availability"
                                    >

                                    <input
                                        type="hidden"
                                        name="user_id"
                                        value="<?= (int)$worker["id"] ?>"
                                    >

                                    <button
                                        type="submit"
                                        class="secondary-button"
                                    >
                                        Toggle Availability
                                    </button>

                                </form>

                            <?php endif; ?>



                            <?php if ($suspended): ?>

                                <form
                                    method="POST"
                                    onsubmit="return confirm('Restore this worker account?');"
                                >

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= adminEscape($_SESSION["csrf_token"]) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="restore_worker"
                                    >

                                    <input
                                        type="hidden"
                                        name="user_id"
                                        value="<?= (int)$worker["id"] ?>"
                                    >

                                    <button
                                        type="submit"
                                        class="primary-button"
                                    >
                                        Restore Worker
                                    </button>

                                </form>

                            <?php else: ?>

                                <form
                                    method="POST"
                                    onsubmit="return confirm('Suspend this worker? They will no longer be able to log in or accept orders.');"
                                >

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= adminEscape($_SESSION["csrf_token"]) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="suspend_worker"
                                    >

                                    <input
                                        type="hidden"
                                        name="user_id"
                                        value="<?= (int)$worker["id"] ?>"
                                    >

                                    <button
                                        type="submit"
                                        class="danger-button"
                                    >
                                        Suspend Worker
                                    </button>

                                </form>

                            <?php endif; ?>

                        </div>

                    <?php endif; ?>

                </div>

            <?php endforeach; ?>

        <?php endif; ?>

    </section>




    <section class="dashboard-section">

        <h2>All Delivery Orders</h2>


        <?php if (empty($orders)): ?>

            <p>No delivery orders yet.</p>

        <?php else: ?>

            <?php foreach ($orders as $order): ?>

                <div class="admin-order-card">

                    <div class="order-card-heading">

                        <h3>
                            Order #<?= (int)$order["id"] ?>
                        </h3>

                        <span class="order-status">
                            <?= adminEscape(
                                ucwords(
                                    str_replace(
                                        "_",
                                        " ",
                                        $order["order_status"]
                                    )
                                )
                            ) ?>
                        </span>

                    </div>


                    <p>
                        <strong>Student:</strong>
                        <?= adminEscape($order["customer_name"]) ?>
                    </p>

                    <p>
                        <strong>Worker:</strong>
                        <?= adminEscape(
                            $order["worker_name"] ?? "Not assigned"
                        ) ?>
                    </p>

                    <p>
                        <strong>Food:</strong>
                        <?= adminEscape($order["order_description"]) ?>
                    </p>

                    <p>
                        <strong>Pickup:</strong>
                        <?= adminEscape($order["pickup_location"]) ?>
                    </p>

                    <p>
                        <strong>Delivery:</strong>
                        <?= adminEscape($order["delivery_location"]) ?>
                    </p>

                    <small>
                        <?= adminEscape($order["created_at"]) ?>
                    </small>

                </div>

            <?php endforeach; ?>

        <?php endif; ?>

    </section>

</div>

</body>
</html>
