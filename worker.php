<?php
ob_start();
session_start();
require_once "db.php";

// Only logged-in workers can access this page.
if (
    !isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "worker"
) {
    header("Location: login.php");
    exit;
}

$workerId = (int)$_SESSION["user_id"];

// Function to safely end a worker session.
function endWorkerSession($message = "") {
    $_SESSION = [];

    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();

        setcookie(
            session_name(),
            "",
            time() - 42000,
            $params["path"],
            $params["domain"],
            $params["secure"],
            $params["httponly"]
        );
    }

    session_destroy();

    if ($message !== "") {
        header("Location: login.php?account=" . urlencode($message));
    } else {
        header("Location: login.php");
    }

    exit;
}

// Check current worker status directly from the database.
function getWorker($pdo, $workerId) {
    $stmt = $pdo->prepare("
        SELECT id, full_name, is_approved, is_available, is_suspended
        FROM users
        WHERE id = ?
        AND role = 'worker'
        LIMIT 1
    ");

    $stmt->execute([$workerId]);

    return $stmt->fetch();
}

$worker = getWorker($pdo, $workerId);

// Block missing, unapproved or suspended workers.
if (!$worker || (int)$worker["is_approved"] !== 1) {
    endWorkerSession("approval");
}

if ((int)$worker["is_suspended"] === 1) {
    endWorkerSession("suspended");
}

// Create CSRF token.
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$error = "";
$success = "";

// Delivery status progression.
$nextStatuses = [
    "accepted" => "payment_collected",
    "payment_collected" => "purchasing",
    "purchasing" => "on_the_way",
    "on_the_way" => "delivered"
];

$statusLabels = [
    "pending" => "Waiting for you to accept",
    "accepted" => "Request accepted",
    "payment_collected" => "Payment collected",
    "purchasing" => "Purchasing food",
    "on_the_way" => "On the way",
    "delivered" => "Delivered",
    "cancelled" => "Cancelled"
];

// Handle worker actions.
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Recheck worker status before processing any action.
    $worker = getWorker($pdo, $workerId);

    if (
        !$worker ||
        (int)$worker["is_approved"] !== 1
    ) {
        endWorkerSession("approval");
    }

    if ((int)$worker["is_suspended"] === 1) {
        endWorkerSession("suspended");
    }

    $token = $_POST["csrf_token"] ?? "";
    $action = $_POST["action"] ?? "";

    if (
        empty($_SESSION["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $token)
    ) {

        $error = "Invalid request. Please refresh the page.";

    } elseif ($action === "toggle_availability") {

        $newAvailability = (int)$worker["is_available"] === 1 ? 0 : 1;

        $stmt = $pdo->prepare("
            UPDATE users
            SET is_available = ?
            WHERE id = ?
            AND role = 'worker'
            AND is_approved = 1
            AND is_suspended = 0
        ");

        $stmt->execute([$newAvailability, $workerId]);

        if ($stmt->rowCount() === 1) {
            header("Location: worker.php?success=availability");
            exit;
        }

        $error = "Your availability could not be updated.";

    } else {

        $orderId = filter_var(
            $_POST["order_id"] ?? "",
            FILTER_VALIDATE_INT
        );

        if (!$orderId || $orderId < 1) {

            $error = "Invalid delivery request.";

        } elseif ($action === "accept") {

            $stmt = $pdo->prepare("
                UPDATE delivery_requests
                SET order_status = 'accepted'
                WHERE id = ?
                AND worker_id = ?
                AND order_status = 'pending'
            ");

            $stmt->execute([$orderId, $workerId]);

            if ($stmt->rowCount() === 1) {
                header("Location: worker.php?success=accepted");
                exit;
            }

            $error = "This request is no longer available to accept.";

        } elseif ($action === "update_status") {

            $stmt = $pdo->prepare("
                SELECT order_status
                FROM delivery_requests
                WHERE id = ?
                AND worker_id = ?
            ");

            $stmt->execute([$orderId, $workerId]);
            $order = $stmt->fetch();

            if (
                !$order ||
                !isset($nextStatuses[$order["order_status"]])
            ) {

                $error = "This delivery cannot be updated.";

            } else {

                $currentStatus = $order["order_status"];
                $newStatus = $nextStatuses[$currentStatus];

                if ($newStatus === "payment_collected") {

                    $stmt = $pdo->prepare("
                        UPDATE delivery_requests
                        SET order_status = ?,
                            payment_status = 'collected'
                        WHERE id = ?
                        AND worker_id = ?
                        AND order_status = ?
                    ");

                } else {

                    $stmt = $pdo->prepare("
                        UPDATE delivery_requests
                        SET order_status = ?
                        WHERE id = ?
                        AND worker_id = ?
                        AND order_status = ?
                    ");
                }

                $stmt->execute([
                    $newStatus,
                    $orderId,
                    $workerId,
                    $currentStatus
                ]);

                if ($stmt->rowCount() === 1) {
                    header("Location: worker.php?success=updated");
                    exit;
                }

                $error = "The delivery could not be updated. Please refresh.";
            }

        } else {

            $error = "Invalid action.";

        }
    }
}

// Refresh worker information.
$worker = getWorker($pdo, $workerId);

if (
    !$worker ||
    (int)$worker["is_approved"] !== 1
) {
    endWorkerSession("approval");
}

if ((int)$worker["is_suspended"] === 1) {
    endWorkerSession("suspended");
}

// Success messages.
if (isset($_GET["success"])) {

    if ($_GET["success"] === "accepted") {
        $success = "You accepted your assigned delivery!";

    } elseif ($_GET["success"] === "updated") {
        $success = "Delivery progress updated successfully!";

    } elseif ($_GET["success"] === "availability") {
        $success = "Your availability has been updated!";
    }
}

// Get requests assigned to this worker waiting for acceptance.
$assignedStmt = $pdo->prepare("
    SELECT d.*, u.full_name AS customer_name
    FROM delivery_requests d
    JOIN users u ON d.customer_id = u.id
    WHERE d.worker_id = ?
    AND d.order_status = 'pending'
    ORDER BY d.created_at ASC
");

$assignedStmt->execute([$workerId]);
$assignedOrders = $assignedStmt->fetchAll();

// Get accepted and completed deliveries.
$myOrdersStmt = $pdo->prepare("
    SELECT d.*, u.full_name AS customer_name
    FROM delivery_requests d
    JOIN users u ON d.customer_id = u.id
    WHERE d.worker_id = ?
    AND d.order_status != 'pending'
    ORDER BY d.created_at DESC
");

$myOrdersStmt->execute([$workerId]);
$myOrders = $myOrdersStmt->fetchAll();

// Count active deliveries.
$activeCount = 0;

foreach ($myOrders as $order) {
    if (!in_array(
        $order["order_status"],
        ["delivered", "cancelled"],
        true
    )) {
        $activeCount++;
    }
}

function escapeOutput($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Worker Dashboard | QuickBite</title>

    <link rel="stylesheet" href="style.css">
    <script src="script.js" defer></script>

</head>

<body class="worker-body">

<header class="worker-header">

    <a href="index.php" class="logo">
        Quick<span>Bite.</span>
    </a>

    <div class="worker-header-right">

        <span class="worker-welcome">
            Hello, <?= escapeOutput($worker["full_name"]) ?>!
        </span>

        <a href="logout.php" class="worker-logout">
            Log Out
        </a>

    </div>

</header>

<main class="worker-main">

    <section class="worker-hero">

        <div>

            <span class="eyebrow">WORKER DASHBOARD</span>

            <h1>Ready to deliver?</h1>

            <p>
                Manage your assigned requests and keep students updated.
            </p>

        </div>

        <div class="worker-hero-icon">🛵</div>

    </section>

    <?php if ($success): ?>
        <div class="worker-success">
            <?= escapeOutput($success) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="worker-error">
            <?= escapeOutput($error) ?>
        </div>
    <?php endif; ?>

    <!-- Availability -->
    <section class="worker-availability-card">

        <div class="availability-information">

            <span class="eyebrow">YOUR WORK STATUS</span>

            <h2>
                <?= (int)$worker["is_available"] === 1
                    ? "You're available! 🟢"
                    : "You're unavailable 🔴" ?>
            </h2>

            <p>
                <?= (int)$worker["is_available"] === 1
                    ? "Students can currently select you as their delivery worker."
                    : "Students cannot select you until you become available." ?>
            </p>

        </div>

        <form method="POST" action="worker.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= escapeOutput($_SESSION["csrf_token"]) ?>"
            >

            <input
                type="hidden"
                name="action"
                value="toggle_availability"
            >

            <button
                type="submit"
                class="availability-toggle <?= (int)$worker["is_available"] === 1 ? "available" : "unavailable" ?>"
            >
                <?= (int)$worker["is_available"] === 1
                    ? "Go Unavailable"
                    : "Go Available" ?>
            </button>

        </form>

    </section>

    <!-- Statistics -->
    <section class="worker-stats">

        <div class="worker-stat-card">
            <span>Assigned Requests</span>
            <strong><?= count($assignedOrders) ?></strong>
        </div>

        <div class="worker-stat-card">
            <span>My Active Deliveries</span>
            <strong><?= $activeCount ?></strong>
        </div>

        <div class="worker-stat-card">
            <span>Completed Deliveries</span>

            <strong>
                <?php
                $completedCount = 0;

                foreach ($myOrders as $order) {
                    if ($order["order_status"] === "delivered") {
                        $completedCount++;
                    }
                }

                echo $completedCount;
                ?>
            </strong>
        </div>

    </section>

    <!-- Assigned Requests -->
    <section class="worker-section">

        <div class="worker-section-heading">

            <div>
                <span class="eyebrow">CUSTOMERS HAVE SELECTED YOU</span>
                <h2>Assigned Requests</h2>
            </div>

            <span class="worker-count">
                <?= count($assignedOrders) ?> assigned
            </span>

        </div>

        <?php if (count($assignedOrders) > 0): ?>

            <div class="worker-order-grid">

                <?php foreach ($assignedOrders as $order): ?>

                    <article class="worker-order-card">

                        <div class="worker-order-top">

                            <span class="worker-order-number">
                                Request #<?= (int)$order["id"] ?>
                            </span>

                            <span class="worker-status pending">
                                Waiting for you
                            </span>

                        </div>

                        <h3>
                            <?= escapeOutput($order["customer_name"]) ?>
                        </h3>

                        <div class="worker-order-details">

                            <p>
                                <strong>📍 Pickup Location</strong>
                                <?= escapeOutput($order["pickup_location"]) ?>
                            </p>

                            <p>
                                <strong>🏁 Delivery Location</strong>
                                <?= escapeOutput($order["delivery_location"]) ?>
                            </p>

                            <p>
                                <strong>🍔 Food Request</strong>
                                <?= nl2br(escapeOutput($order["order_description"])) ?>
                            </p>

                            <?php if (!empty($order["instructions"])): ?>
                                <p>
                                    <strong>📝 Extra Instructions</strong>
                                    <?= nl2br(escapeOutput($order["instructions"])) ?>
                                </p>
                            <?php endif; ?>

                        </div>

                        <div class="worker-tracking-actions">

                            <a
                                href="tracking.php?id=<?= (int)$order["id"] ?>"
                                class="worker-chat-button"
                            >
                                💬 Open Tracking & Chat
                                <span>→</span>
                            </a>

                        </div>

                        <form method="POST" action="worker.php">

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= escapeOutput($_SESSION["csrf_token"]) ?>"
                            >

                            <input
                                type="hidden"
                                name="action"
                                value="accept"
                            >

                            <input
                                type="hidden"
                                name="order_id"
                                value="<?= (int)$order["id"] ?>"
                            >

                            <button
                                type="submit"
                                class="worker-accept-button"
                            >
                                Accept Delivery →
                            </button>

                        </form>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <div class="worker-empty">

                <span>🍟</span>

                <h3>No assigned requests yet!</h3>

                <p>
                    When a student chooses you, their request will appear here.
                </p>

            </div>

        <?php endif; ?>

    </section>

    <!-- My Deliveries -->
    <section class="worker-section">

        <div class="worker-section-heading">

            <div>
                <span class="eyebrow">YOUR WORK</span>
                <h2>My Deliveries</h2>
            </div>

        </div>

        <?php if (count($myOrders) > 0): ?>

            <div class="worker-order-grid">

                <?php foreach ($myOrders as $order): ?>

                    <article class="worker-order-card">

                        <div class="worker-order-top">

                            <span class="worker-order-number">
                                Request #<?= (int)$order["id"] ?>
                            </span>

                            <span class="worker-status <?= escapeOutput($order["order_status"]) ?>">
                                <?= escapeOutput(
                                    $statusLabels[$order["order_status"]] ?? $order["order_status"]
                                ) ?>
                            </span>

                        </div>

                        <h3>
                            <?= escapeOutput($order["customer_name"]) ?>
                        </h3>

                        <div class="worker-order-details">

                            <p>
                                <strong>📍 Pickup Location</strong>
                                <?= escapeOutput($order["pickup_location"]) ?>
                            </p>

                            <p>
                                <strong>🏁 Delivery Location</strong>
                                <?= escapeOutput($order["delivery_location"]) ?>
                            </p>

                            <p>
                                <strong>🍔 Food Request</strong>
                                <?= nl2br(escapeOutput($order["order_description"])) ?>
                            </p>

                            <?php if (!empty($order["instructions"])): ?>
                                <p>
                                    <strong>📝 Extra Instructions</strong>
                                    <?= nl2br(escapeOutput($order["instructions"])) ?>
                                </p>
                            <?php endif; ?>

                        </div>

                        <div class="worker-tracking-actions">

                            <a
                                href="tracking.php?id=<?= (int)$order["id"] ?>"
                                class="worker-chat-button"
                            >
                                💬 Open Tracking & Chat
                                <span>→</span>
                            </a>

                        </div>

                        <?php if (isset($nextStatuses[$order["order_status"]])): ?>

                            <?php
                            $nextStatus = $nextStatuses[$order["order_status"]];

                            $buttonLabels = [
                                "payment_collected" => "Confirm Payment Collected",
                                "purchasing" => "Start Purchasing Food",
                                "on_the_way" => "Mark Food as On the Way",
                                "delivered" => "Mark as Delivered"
                            ];
                            ?>

                            <form method="POST" action="worker.php">

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= escapeOutput($_SESSION["csrf_token"]) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="action"
                                    value="update_status"
                                >

                                <input
                                    type="hidden"
                                    name="order_id"
                                    value="<?= (int)$order["id"] ?>"
                                >

                                <button
                                    type="submit"
                                    class="worker-update-button"
                                >
                                    <?= escapeOutput($buttonLabels[$nextStatus]) ?> →
                                </button>

                            </form>

                        <?php elseif ($order["order_status"] === "delivered"): ?>

                            <div class="worker-completed">
                                <span>✓</span> Delivery Completed
                            </div>

                        <?php endif; ?>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <div class="worker-empty">

                <span>🛵</span>

                <h3>No active deliveries yet</h3>

                <p>
                    Accept an assigned request to start your first delivery!
                </p>

            </div>

        <?php endif; ?>

    </section>

</main>

<footer class="worker-footer">
    © 2026 QuickBite | Made for the TAMCC community.
</footer>

</body>
</html>
