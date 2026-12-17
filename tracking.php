<?php
ob_start();
session_start();
require_once "db.php";

if (
    !isset($_SESSION["user_id"]) ||
    !in_array($_SESSION["role"] ?? "", ["student", "worker"], true)
) {
    header("Location: login.php");
    exit;
}

$userId = (int)$_SESSION["user_id"];
$userRole = $_SESSION["role"];

function pgBool($value): bool {
    return $value === true ||
           $value === 1 ||
           $value === "1" ||
           $value === "t" ||
           $value === "true";
}

function escapeOutput($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

// Check worker account status
if ($userRole === "worker") {
    $workerCheck = $pdo->prepare("
        SELECT is_approved, is_suspended
        FROM users
        WHERE id = ?
        AND role = 'worker'
        LIMIT 1
    ");

    $workerCheck->execute([$userId]);
    $workerAccount = $workerCheck->fetch();

    if (
        !$workerAccount ||
        !pgBool($workerAccount["is_approved"]) ||
        pgBool($workerAccount["is_suspended"])
    ) {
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
        header("Location: login.php?account=suspended");
        exit;
    }
}

$orderId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$orderId || $orderId < 1) {
    http_response_code(400);
    exit("Invalid order.");
}

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Check order permissions
if ($userRole === "student") {
    $orderQuery = $pdo->prepare("
        SELECT
            d.*,
            customer.full_name AS customer_name,
            worker.full_name AS worker_name
        FROM delivery_requests d
        JOIN users customer ON d.customer_id = customer.id
        LEFT JOIN users worker ON d.worker_id = worker.id
        WHERE d.id = ?
        AND d.customer_id = ?
    ");
} else {
    $orderQuery = $pdo->prepare("
        SELECT
            d.*,
            customer.full_name AS customer_name,
            worker.full_name AS worker_name
        FROM delivery_requests d
        JOIN users customer ON d.customer_id = customer.id
        LEFT JOIN users worker ON d.worker_id = worker.id
        WHERE d.id = ?
        AND d.worker_id = ?
    ");
}

$orderQuery->execute([$orderId, $userId]);
$order = $orderQuery->fetch();

if (!$order) {
    http_response_code(404);
    exit("Order not found or you do not have permission to view it.");
}

$error = "";

// Send message
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (
        empty($_SESSION["csrf_token"]) ||
        !hash_equals(
            $_SESSION["csrf_token"],
            $_POST["csrf_token"] ?? ""
        )
    ) {
        $error = "Your session expired. Please refresh the page.";

    } elseif ($order["order_status"] === "cancelled") {
        $error = "Messaging is unavailable for cancelled orders.";

    } else {
        $message = trim($_POST["message"] ?? "");

        if ($message === "") {
            $error = "Please enter a message.";

        } elseif (strlen($message) > 1000) {
            $error = "Your message must be 1,000 characters or less.";

        } else {
            $insertMessage = $pdo->prepare("
                INSERT INTO messages (order_id, sender_id, message)
                VALUES (?, ?, ?)
            ");

            $insertMessage->execute([
                $orderId,
                $userId,
                $message
            ]);

            header("Location: tracking.php?id=" . $orderId . "&sent=1");
            exit;
        }
    }
}

// Retrieve existing messages
$messageQuery = $pdo->prepare("
    SELECT
        messages.*,
        users.full_name AS sender_name
    FROM messages
    JOIN users ON messages.sender_id = users.id
    WHERE messages.order_id = ?
    ORDER BY messages.sent_at ASC, messages.id ASC
");

$messageQuery->execute([$orderId]);
$messages = $messageQuery->fetchAll();

$statusLabels = [
    "pending" => "Waiting for worker",
    "accepted" => "Worker accepted",
    "payment_collected" => "Payment collected",
    "purchasing" => "Purchasing food",
    "on_the_way" => "On the way",
    "delivered" => "Delivered",
    "cancelled" => "Cancelled"
];

$statusSteps = [
    "pending",
    "accepted",
    "payment_collected",
    "purchasing",
    "on_the_way",
    "delivered"
];

$currentStatus = $order["order_status"];
$currentStep = array_search($currentStatus, $statusSteps, true);

if ($currentStep === false) {
    $currentStep = -1;
}

$backLink = $userRole === "student"
    ? "dashboard.php"
    : "worker.php";

$successMessage = isset($_GET["sent"])
    ? "Your message has been sent!"
    : "";

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Track Order | QuickBite</title>

    <link rel="stylesheet" href="style.css">
    <script src="script.js" defer></script>
</head>

<body class="tracking-page">

<header class="tracking-header">

    <a href="<?= $backLink ?>" class="tracking-back">
        ← Back to Dashboard
    </a>

    <a href="index.php" class="logo">
        QUICK<span>BITE</span>
    </a>

    <a href="logout.php" class="tracking-logout">
        Log Out
    </a>

</header>

<main class="tracking-container">

    <div class="tracking-heading">
        <p class="section-label">QUICKBITE DELIVERY</p>
        <h1>Order Tracking</h1>
        <p>Keep up with your delivery and stay connected.</p>
    </div>

    <?php if ($successMessage): ?>
        <div class="tracking-success">
            <?= escapeOutput($successMessage) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="tracking-error">
            <?= escapeOutput($error) ?>
        </div>
    <?php endif; ?>

    <section class="tracking-card">

        <div class="tracking-card-heading">
            <div>
                <p class="section-label">ORDER NUMBER</p>
                <h2>#<?= (int)$order["id"] ?></h2>
            </div>

            <span class="order-status-badge" id="liveOrderStatus">
                <?= escapeOutput($statusLabels[$currentStatus] ?? $currentStatus) ?>
            </span>
        </div>

        <div class="tracking-progress" id="trackingProgress">

            <?php if ($currentStatus === "cancelled"): ?>

                <div class="cancelled-notice">
                    This order has been cancelled.
                </div>

            <?php else: ?>

                <?php foreach ($statusSteps as $index => $step): ?>

                    <div class="progress-step
                        <?= $index <= $currentStep ? "completed" : "" ?>
                        <?= $index === $currentStep ? "current" : "" ?>">

                        <div class="progress-circle">
                            <?= $index < $currentStep ? "✓" : ($index + 1) ?>
                        </div>

                        <p><?= escapeOutput($statusLabels[$step]) ?></p>

                    </div>

                <?php endforeach; ?>

            <?php endif; ?>

        </div>

        <div class="tracking-details">

            <div class="tracking-detail">
                <span>Customer</span>
                <strong><?= escapeOutput($order["customer_name"]) ?></strong>
            </div>

            <div class="tracking-detail">
                <span>Assigned Worker</span>
                <strong>
                    <?= escapeOutput($order["worker_name"] ?? "Not assigned") ?>
                </strong>
            </div>

            <div class="tracking-detail">
                <span>Food Requested</span>
                <strong><?= escapeOutput($order["order_description"]) ?></strong>
            </div>

            <div class="tracking-detail">
                <span>Pickup Location</span>
                <strong><?= escapeOutput($order["pickup_location"]) ?></strong>
            </div>

            <div class="tracking-detail">
                <span>Delivery Location</span>
                <strong><?= escapeOutput($order["delivery_location"]) ?></strong>
            </div>

            <div class="tracking-detail">
                <span>Special Instructions</span>
                <strong>
                    <?= escapeOutput($order["instructions"] ?: "None") ?>
                </strong>
            </div>

            <div class="tracking-detail">
                <span>Payment</span>
                <strong id="livePaymentStatus">
                    <?= $order["payment_status"] === "collected"
                        ? "Cash collected"
                        : "Awaiting cash collection" ?>
                </strong>
            </div>

        </div>

        <p class="tracking-created">
            Request submitted:
            <?= escapeOutput(date(
                "M j, Y - g:i A",
                strtotime($order["created_at"])
            )) ?>
        </p>

    </section>

    <section class="chat-card">

        <div class="chat-heading">
            <div>
                <p class="section-label">ORDER COMMUNICATION</p>
                <h2>Messages</h2>
                <p>Chat with the person handling this delivery.</p>
            </div>

            <span class="chat-icon">💬</span>
        </div>

        <div
            class="chat-messages"
            id="chatMessages"
            data-order-id="<?= (int)$orderId ?>"
            data-user-id="<?= (int)$userId ?>"
        >

            <?php if (empty($messages)): ?>

                <div class="empty-chat">
                    <span>💬</span>
                    <p>No messages yet.</p>
                    <small>Start the conversation below!</small>
                </div>

            <?php else: ?>

                <?php foreach ($messages as $msg): ?>

                    <div
                        class="chat-message
                            <?= (int)$msg["sender_id"] === $userId
                                ? "my-message"
                                : "other-message" ?>"
                        data-message-id="<?= (int)$msg["id"] ?>"
                    >

                        <div class="message-information">

                            <strong>
                                <?= (int)$msg["sender_id"] === $userId
                                    ? "You"
                                    : escapeOutput($msg["sender_name"]) ?>
                            </strong>

                            <span>
                                <?= escapeOutput(date(
                                    "M j, g:i A",
                                    strtotime($msg["sent_at"])
                                )) ?>
                            </span>

                        </div>

                        <div class="message-bubble">
                            <?= nl2br(escapeOutput($msg["message"])) ?>
                        </div>

                    </div>

                <?php endforeach; ?>

            <?php endif; ?>

        </div>

        <?php if ($currentStatus !== "cancelled"): ?>

            <form method="POST" class="chat-form">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= escapeOutput($_SESSION["csrf_token"]) ?>"
                >

                <textarea
                    name="message"
                    placeholder="Write a message..."
                    maxlength="1000"
                    required
                    rows="2"
                ></textarea>

                <button type="submit" class="send-message-button">
                    Send Message →
                </button>

            </form>

        <?php else: ?>

            <p class="chat-closed">
                Messaging is unavailable for cancelled orders.
            </p>

        <?php endif; ?>

    </section>

</main>

<script>
document.addEventListener("DOMContentLoaded", () => {

    const chatMessages = document.getElementById("chatMessages");

    if (!chatMessages) return;

    const orderId = chatMessages.dataset.orderId;
    const userId = chatMessages.dataset.userId;

    const statusLabels = {
        pending: "Waiting for worker",
        accepted: "Worker accepted",
        payment_collected: "Payment collected",
        purchasing: "Purchasing food",
        on_the_way: "On the way",
        delivered: "Delivered",
        cancelled: "Cancelled"
    };

    const statusSteps = [
        "pending",
        "accepted",
        "payment_collected",
        "purchasing",
        "on_the_way",
        "delivered"
    ];

    let refreshing = false;

    async function refreshTracking() {

        if (refreshing) return;

        refreshing = true;

        try {

            const response = await fetch(
                `get_messages.php?id=${encodeURIComponent(orderId)}`,
                {
                    cache: "no-store",
                    credentials: "same-origin"
                }
            );

            if (!response.ok) {
                throw new Error("Unable to refresh tracking.");
            }

            const data = await response.json();

            if (!Array.isArray(data.messages)) return;


            const emptyChat = chatMessages.querySelector(".empty-chat");

            if (emptyChat && data.messages.length > 0) {
                emptyChat.remove();
            }

            data.messages.forEach(msg => {

                if (
                    chatMessages.querySelector(
                        `[data-message-id="${msg.id}"]`
                    )
                ) {
                    return;
                }

                const isMine =
                    Number(msg.sender_id) === Number(userId);

                const message = document.createElement("div");

                message.className =
                    "chat-message " +
                    (isMine ? "my-message" : "other-message");

                message.dataset.messageId = msg.id;

                const information = document.createElement("div");
                information.className = "message-information";

                const sender = document.createElement("strong");
                sender.textContent = isMine
                    ? "You"
                    : msg.sender_name;

                const time = document.createElement("span");

                const parsedDate = new Date(
                    String(msg.sent_at).replace(" ", "T")
                );

                time.textContent = isNaN(parsedDate.getTime())
                    ? msg.sent_at
                    : parsedDate.toLocaleString([], {
                        month: "short",
                        day: "numeric",
                        hour: "numeric",
                        minute: "2-digit"
                    });

                information.appendChild(sender);
                information.appendChild(time);

                const bubble = document.createElement("div");
                bubble.className = "message-bubble";
                bubble.textContent = msg.message;
                bubble.style.whiteSpace = "pre-wrap";

                message.appendChild(information);
                message.appendChild(bubble);

                chatMessages.appendChild(message);

            });

           
            if (data.order_status) {

                const badge =
                    document.getElementById("liveOrderStatus");

                if (badge) {
                    badge.textContent =
                        statusLabels[data.order_status] ||
                        data.order_status;
                }

                const progress =
                    document.getElementById("trackingProgress");

                if (progress) {

                    if (data.order_status === "cancelled") {

                        progress.innerHTML = "";

                        const notice = document.createElement("div");
                        notice.className = "cancelled-notice";
                        notice.textContent =
                            "This order has been cancelled.";

                        progress.appendChild(notice);

                    } else {

                        const currentStep =
                            statusSteps.indexOf(data.order_status);

                        progress.innerHTML = "";

                        statusSteps.forEach((step, index) => {

                            const item = document.createElement("div");

                            item.className =
                                "progress-step" +
                                (index <= currentStep ? " completed" : "") +
                                (index === currentStep ? " current" : "");

                            const circle = document.createElement("div");
                            circle.className = "progress-circle";

                            circle.textContent =
                                index < currentStep ? "✓" : index + 1;

                            const label = document.createElement("p");
                            label.textContent = statusLabels[step];

                            item.appendChild(circle);
                            item.appendChild(label);
                            progress.appendChild(item);

                        });
                    }
                }

          
                const payment =
                    document.getElementById("livePaymentStatus");

                if (payment && data.payment_status) {
                    payment.textContent =
                        data.payment_status === "collected"
                            ? "Cash collected"
                            : "Awaiting cash collection";
                }

            }

         
            chatMessages.scrollTop = chatMessages.scrollHeight;

        } catch (error) {

            console.error("QuickBite refresh error:", error);

        } finally {

            refreshing = false;

        }
    }

    refreshTracking();
    setInterval(refreshTracking, 3000);

});
</script>

</body>
</html>
