<?php
ob_start();
session_start();
require_once "db.php";
header("Content-Type: application/json; charset=UTF-8");

function respond($data, $status = 200) {
    http_response_code($status);
    echo json_encode($data);
    exit;
}

if (
    !isset($_SESSION["user_id"]) ||
    !in_array($_SESSION["role"] ?? "", ["student", "worker"], true)
) {
    respond(["error" => "Unauthorized"], 401);
}

$userId = (int) $_SESSION["user_id"];
$userRole = $_SESSION["role"];

$orderId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$orderId || $orderId < 1) {
    respond(["error" => "Invalid order"], 400);
}

if ($userRole === "student") {
    $check = $pdo->prepare("
        SELECT id, order_status, payment_status
        FROM delivery_requests
        WHERE id = ? AND customer_id = ?
    ");
} else {
    $check = $pdo->prepare("
        SELECT id, order_status, payment_status
        FROM delivery_requests
        WHERE id = ? AND worker_id = ?
    ");
}

$check->execute([$orderId, $userId]);
$order = $check->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    respond(["error" => "Order not found"], 404);
}

$query = $pdo->prepare("
    SELECT
        messages.id,
        messages.sender_id,
        messages.message,
        messages.sent_at,
        users.full_name AS sender_name
    FROM messages
    JOIN users ON messages.sender_id = users.id
    WHERE messages.order_id = ?
    ORDER BY messages.sent_at ASC, messages.id ASC
");

$query->execute([$orderId]);
$messages = $query->fetchAll(PDO::FETCH_ASSOC);

respond([
    "messages" => $messages,
    "order_status" => $order["order_status"],
    "payment_status" => $order["payment_status"]
]);
