<?php
session_start();
require_once '../includes/db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

if (!isset($_GET['id'])) {
    echo json_encode(['error' => 'Ticket ID required']);
    exit;
}

$ticket_id = $_GET['id'];

try {
    // Get ticket details
    $ticket_query = "
        SELECT
            st.*,
            u.name as user_name,
            u.email as user_email
        FROM support_tickets st
        JOIN users u ON st.user_id = u.id
        WHERE st.id = ?
    ";

    // Check permissions - users can only see their own tickets, admins/managers can see all
    if ($user_role != 'admin' && $user_role != 'manager') {
        $ticket_query .= " AND st.user_id = ?";
    }

    $stmt = $pdo->prepare($ticket_query);
    if ($user_role != 'admin' && $user_role != 'manager') {
        $stmt->execute([$ticket_id, $user_id]);
    } else {
        $stmt->execute([$ticket_id]);
    }

    $ticket = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$ticket) {
        echo json_encode(['error' => 'Ticket not found or access denied']);
        exit;
    }

    // Get all replies for this ticket
    $replies_query = "
        SELECT
            sr.*,
            u.name as user_name,
            u.role as user_role
        FROM support_replies sr
        JOIN users u ON sr.user_id = u.id
        WHERE sr.ticket_id = ?
        ORDER BY sr.created_at ASC
    ";

    $replies_stmt = $pdo->prepare($replies_query);
    $replies_stmt->execute([$ticket_id]);
    $replies = $replies_stmt->fetchAll(PDO::FETCH_ASSOC);

    // Mark ticket as read if user is admin/manager
    if ($user_role == 'admin' || $user_role == 'manager') {
        // You could add a read status here if needed
    }

    echo json_encode([
        'ticket' => $ticket,
        'replies' => $replies
    ]);

} catch (Exception $e) {
    echo json_encode(['error' => 'Database error: ' . $e->getMessage()]);
}
?>