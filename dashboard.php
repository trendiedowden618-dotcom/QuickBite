
<?php
ob_start();
session_start();
require_once "db.php";

// Only logged-in students can access this page.
if (
    !isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "student"
) {
    header("Location: login.php");
    exit;
}

$customerId = (int)$_SESSION["user_id"];
$fullName = $_SESSION["full_name"] ?? "Student";

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$error = "";

// Handle all POST requests.
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";

    if (
        empty($_SESSION["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $token)
    ) {

        $error = "Your session expired. Please refresh the page and try again.";

    } elseif (($_POST["action"] ?? "") === "delete_order") {

        // Delete an existing pending order.
        $orderId = filter_var(
            $_POST["order_id"] ?? "",
            FILTER_VALIDATE_INT
        );

        if (!$orderId || $orderId <= 0) {

            $error = "Invalid order selected.";

        } else {

            try {

                $pdo->beginTransaction();

                // Confirm that this order belongs to the student
                // and is still pending.
                $checkOrder = $pdo->prepare("
                    SELECT id
                    FROM delivery_requests
                    WHERE id = ?
                    AND customer_id = ?
                    AND order_status = 'pending'
                    FOR UPDATE
                ");

                $checkOrder->execute([$orderId, $customerId]);

                $orderToDelete = $checkOrder->fetch();

                if (!$orderToDelete) {

                    $pdo->rollBack();

                    $error = "This order cannot be deleted because it is no longer pending.";

                } else {

                    // Delete related chat messages first.
                    $deleteMessages = $pdo->prepare("
                        DELETE FROM messages
                        WHERE order_id = ?
                    ");

                    $deleteMessages->execute([$orderId]);

                    // Delete the student's order.
                    $deleteOrder = $pdo->prepare("
                        DELETE FROM delivery_requests
                        WHERE id = ?
                        AND customer_id = ?
                        AND order_status = 'pending'
                    ");

                    $deleteOrder->execute([
                        $orderId,
                        $customerId
                    ]);

                    if ($deleteOrder->rowCount() === 1) {

                        $pdo->commit();

                        header("Location: dashboard.php?deleted=1");
                        exit;

                    } else {

                        $pdo->rollBack();

                        $error = "The order could not be deleted.";
                    }
                }

            } catch (PDOException $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log($e->getMessage());

                $error = "Something went wrong while deleting the order.";
            }
        }

    } else {

        // Submit a new delivery request.
        $workerId = filter_input(
            INPUT_POST,
            "worker_id",
            FILTER_VALIDATE_INT
        );

        $pickupLocation = trim($_POST["pickup_location"] ?? "");
        $deliveryLocation = trim($_POST["delivery_location"] ?? "");
        $orderDescription = trim($_POST["order_description"] ?? "");
        $instructions = trim($_POST["instructions"] ?? "");

        if (!$workerId || $workerId <= 0) {

            $error = "Please choose an available delivery worker.";

        } elseif (
            $pickupLocation === "" ||
            $deliveryLocation === "" ||
            $orderDescription === ""
        ) {

            $error = "Please fill in your food request, pickup location and delivery location.";

        } elseif (
            strlen($pickupLocation) > 255 ||
            strlen($deliveryLocation) > 255
        ) {

            $error = "Please keep your locations under 255 characters.";

        } else {

            try {

                $pdo->beginTransaction();

                // Confirm the selected worker is still approved,
                // available and not suspended.
                $checkWorker = $pdo->prepare("
                    SELECT id
                    FROM users
                    WHERE id = ?
                    AND role = 'worker'
                    AND is_approved = 1
                    AND is_available = 1
                    AND is_suspended = 0
                    FOR UPDATE
                ");

                $checkWorker->execute([$workerId]);

                $selectedWorker = $checkWorker->fetch();

                if (!$selectedWorker) {

                    $pdo->rollBack();

                    $error = "That worker is no longer available. Please choose another.";

                } else {

                    $stmt = $pdo->prepare("
                        INSERT INTO delivery_requests
                        (
                            customer_id,
                            worker_id,
                            pickup_location,
                            delivery_location,
                            order_description,
                            instructions
                        )
                        VALUES (?, ?, ?, ?, ?, ?)
                    ");

                    $stmt->execute([
                        $customerId,
                        $workerId,
                        $pickupLocation,
                        $deliveryLocation,
                        $orderDescription,
                        $instructions
                    ]);

                    $pdo->commit();

                    header("Location: dashboard.php?sent=1");
                    exit;
                }

            } catch (PDOException $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log($e->getMessage());

                $error = "Something went wrong while submitting your request. Please try again.";
            }
        }
    }
}

// Get available approved workers who are NOT suspended.
$workerStmt = $pdo->query("
    SELECT id, full_name
    FROM users
    WHERE role = 'worker'
    AND is_approved = 1
    AND is_available = 1
    AND is_suspended = 0
    ORDER BY full_name ASC
");

$availableWorkers = $workerStmt->fetchAll();

// Get this student's delivery requests.
$stmt = $pdo->prepare("
    SELECT
        dr.*,
        u.full_name AS worker_name
    FROM delivery_requests dr
    LEFT JOIN users u ON dr.worker_id = u.id
    WHERE dr.customer_id = ?
    ORDER BY dr.created_at DESC
");

$stmt->execute([$customerId]);

$orders = $stmt->fetchAll();

// Count active orders.
$activeCount = 0;

foreach ($orders as $order) {

    if (!in_array(
        $order["order_status"],
        ["delivered", "cancelled"],
        true
    )) {
        $activeCount++;
    }
}

// Escape output safely.
function quickBiteEscape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

// Display friendly order statuses.
function orderStatusLabel($status) {

    $labels = [
        "pending" => "Waiting for worker",
        "accepted" => "Worker accepted",
        "payment_collected" => "Payment collected",
        "purchasing" => "Getting your food",
        "on_the_way" => "On the way",
        "delivered" => "Delivered",
        "cancelled" => "Cancelled"
    ];

    return $labels[$status] ?? ucfirst($status);
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Student Dashboard | QuickBite</title>

    <link rel="stylesheet" href="style.css">
    <script src="script.js" defer></script>
</head>

<body class="dashboard-page">

<header class="dashboard-header">

    <a href="index.php" class="dashboard-logo">
        Quick<span>Bite.</span>
    </a>

    <nav>
        <a href="#request">Request Food</a>
        <a href="#my-orders">My Orders</a>
        <a href="logout.php" class="logout-link">Log Out</a>
    </nav>

</header>

<main class="dashboard-container">

    <section class="dashboard-welcome">

        <div>

            <p class="eyebrow">MADE FOR THE TAMCC COMMUNITY</p>

            <h1>
                Hey, <?= quickBiteEscape($fullName) ?>!
                <span>🍊</span>
            </h1>

            <p>
                Hungry? Let QuickBite bring your food to you.
            </p>

        </div>

        <div class="welcome-icon">🥡</div>

    </section>

    <section class="dashboard-stats">

        <div class="stat-card">

            <span class="stat-icon">📦</span>

            <div>
                <p>My Orders</p>
                <h2><?= count($orders) ?></h2>
            </div>

        </div>

        <div class="stat-card">

            <span class="stat-icon">🚴</span>

            <div>
                <p>Active Orders</p>
                <h2><?= $activeCount ?></h2>
            </div>

        </div>

        <div class="stat-card">

            <span class="stat-icon">🧡</span>

            <div>
                <p>QuickBite</p>
                <h2>Ready!</h2>
            </div>

        </div>

    </section>

    <?php if (isset($_GET["sent"])): ?>

        <div class="dashboard-success">
            Your request has been submitted to your selected worker! 🎉
        </div>

    <?php endif; ?>

    <?php if (isset($_GET["deleted"])): ?>

        <div class="dashboard-success">
            Your order has been deleted successfully! 🗑️
        </div>

    <?php endif; ?>

    <?php if ($error !== ""): ?>

        <div class="dashboard-error">
            <?= quickBiteEscape($error) ?>
        </div>

    <?php endif; ?>

    <section class="request-section" id="request">

        <div class="section-heading">

            <div>

                <p class="eyebrow">LET'S GET YOU FED</p>

                <h2>Place a food request</h2>

                <p>
                    Tell us what you want, choose your worker and
                    let us handle the rest.
                </p>

            </div>

            <span class="section-emoji">🍔</span>

        </div>

        <form method="POST" action="dashboard.php" class="request-form">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= quickBiteEscape($_SESSION["csrf_token"]) ?>"
            >

            <div class="form-group">

                <label for="worker_id">
                    Choose your delivery worker
                </label>

                <?php if (count($availableWorkers) > 0): ?>

                    <select name="worker_id" id="worker_id" required>

                        <option value="">
                            Select an available worker
                        </option>

                        <?php foreach ($availableWorkers as $worker): ?>

                            <option value="<?= (int)$worker["id"] ?>">
                                <?= quickBiteEscape($worker["full_name"]) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                    <p class="worker-availability-note">
                        🟢 Only approved, available workers are shown.
                    </p>

                <?php else: ?>

                    <div class="no-workers-message">
                        <span>🚴</span>

                        <p>
                            No workers are available right now.
                            Please check again later.
                        </p>
                    </div>

                <?php endif; ?>

            </div>

            <div class="form-group">

                <label for="order_description">
                    What would you like?
                </label>

                <textarea
                    id="order_description"
                    name="order_description"
                    placeholder="Example: A chicken sandwich, fries and a juice..."
                    required
                ></textarea>

            </div>

            <div class="form-row">

                <div class="form-group">

                    <label for="pickup_location">
                        Where should we collect it?
                    </label>

                    <input
                        type="text"
                        id="pickup_location"
                        name="pickup_location"
                        placeholder="Example: TAMCC cafeteria"
                        maxlength="255"
                        required
                    >

                </div>

                <div class="form-group">

                    <label for="delivery_location">
                        Where should we deliver it?
                    </label>

                    <input
                        type="text"
                        id="delivery_location"
                        name="delivery_location"
                        placeholder="Example: Library entrance"
                        maxlength="255"
                        required
                    >

                </div>

            </div>

            <div class="form-group">

                <label for="instructions">

                    Extra instructions

                    <span class="optional-label">
                        (Optional)
                    </span>

                </label>

                <textarea
                    id="instructions"
                    name="instructions"
                    placeholder="Any extra details your worker should know?"
                ></textarea>

            </div>

            <div class="request-notice">

                <span>💵</span>

                <p>
                    Payment is made in cash to your delivery worker.
                    Please have your payment ready when they arrive.
                </p>

            </div>

            <button
                type="submit"
                class="submit-request-button"
                <?= count($availableWorkers) === 0 ? "disabled" : "" ?>
            >

                Submit Food Request <span>→</span>

            </button>

        </form>

    </section>

    <section class="orders-section" id="my-orders">

        <div class="section-heading">

            <div>

                <p class="eyebrow">KEEP AN EYE ON IT</p>

                <h2>My orders</h2>

                <p>
                    Follow the progress of your food requests.
                </p>

            </div>

        </div>

        <?php if (count($orders) > 0): ?>

            <div class="orders-list">

                <?php foreach ($orders as $order): ?>

                    <article class="customer-order-card">

                        <div class="order-card-top">

                            <div>

                                <p class="order-number">
                                    ORDER #<?= (int)$order["id"] ?>
                                </p>

                                <h3>
                                    <?= quickBiteEscape($order["order_description"]) ?>
                                </h3>

                            </div>

                            <span class="order-status status-<?= quickBiteEscape($order["order_status"]) ?>">

                                <?= quickBiteEscape(
                                    orderStatusLabel($order["order_status"])
                                ) ?>

                            </span>

                        </div>

                        <div class="order-locations">

                            <p>
                                <strong>📍 Pickup:</strong>
                                <?= quickBiteEscape($order["pickup_location"]) ?>
                            </p>

                            <p>
                                <strong>🏁 Delivery:</strong>
                                <?= quickBiteEscape($order["delivery_location"]) ?>
                            </p>

                        </div>

                        <?php if (!empty($order["instructions"])): ?>

                            <p class="order-instructions">

                                <strong>Instructions:</strong>

                                <?= quickBiteEscape($order["instructions"]) ?>

                            </p>

                        <?php endif; ?>

                        <div class="order-card-bottom">

                            <p>

                                <strong>Selected Worker:</strong>

                                <?php if (!empty($order["worker_name"])): ?>

                                    <?= quickBiteEscape($order["worker_name"]) ?>

                                <?php else: ?>

                                    <span>No worker assigned</span>

                                <?php endif; ?>

                            </p>

                            <p>

                                <strong>Payment:</strong>

                                <?= $order["payment_status"] === "collected"
                                    ? "Collected"
                                    : "Not yet collected" ?>

                            </p>

                        </div>

                        <div class="order-tracking-actions">

                            <a
                                href="tracking.php?id=<?= (int)$order["id"] ?>"
                                class="tracking-chat-button"
                            >
                                <span>💬</span>
                                Open Tracking & Chat
                                <span class="tracking-arrow">→</span>
                            </a>

                        </div>

                        <?php if ($order["order_status"] === "pending"): ?>

                            <form
                                method="POST"
                                action="dashboard.php"
                                onsubmit="return confirm('Are you sure you want to delete this order?');"
                            >

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= quickBiteEscape($_SESSION["csrf_token"]) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="action"
                                    value="delete_order"
                                >

                                <input
                                    type="hidden"
                                    name="order_id"
                                    value="<?= (int)$order["id"] ?>"
                                >

                                <button
                                    type="submit"
                                    class="delete-order-button"
                                >
                                    🗑️ Delete Order
                                </button>

                            </form>

                        <?php endif; ?>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php else: ?>

            <div class="empty-orders">

                <span>🥡</span>

                <h3>No orders yet!</h3>

                <p>
                    Your food requests will appear here once you submit one.
                </p>

            </div>

        <?php endif; ?>

    </section>

</main>

<footer class="dashboard-footer">

    <p>
        QuickBite © 2026 · Made for the TAMCC community.
    </p>

</footer>

</body>
</html>
