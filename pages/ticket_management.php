<?php
session_start();
require_once '../includes/db.php';
require_once '../includes/functions.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] != 'admin' && $_SESSION['role'] != 'manager')) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

// Handle ticket actions
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['reply_ticket'])) {
        $ticket_id = $_POST['ticket_id'];
        $reply_message = $_POST['reply_message'];

        // Add reply to ticket
        $stmt = $pdo->prepare("
            INSERT INTO support_replies (ticket_id, user_id, message, is_admin_reply)
            VALUES (?, ?, ?, 1)
        ");
        $stmt->execute([$ticket_id, $user_id, $reply_message]);

        // Update ticket status to in_progress if it was open
        $pdo->prepare("
            UPDATE support_tickets
            SET status = 'in_progress', updated_at = NOW()
            WHERE id = ? AND status = 'open'
        ")->execute([$ticket_id]);

        $message = "Reply sent successfully!";
        $message_type = 'success';

    } elseif (isset($_POST['update_status'])) {
        $ticket_id = $_POST['ticket_id'];
        $new_status = $_POST['status'];

        $stmt = $pdo->prepare("
            UPDATE support_tickets
            SET status = ?, updated_at = NOW()
            WHERE id = ?
        ");
        $stmt->execute([$new_status, $ticket_id]);

        $message = "Ticket status updated to " . ucfirst(str_replace('_', ' ', $new_status));
        $message_type = 'success';

    } elseif (isset($_POST['assign_ticket'])) {
        $ticket_id = $_POST['ticket_id'];
        $assigned_to = $_POST['assigned_to'];

        $stmt = $pdo->prepare("
            UPDATE support_tickets
            SET assigned_to = ?, updated_at = NOW()
            WHERE id = ?
        ");
        $stmt->execute([$assigned_to, $ticket_id]);

        $message = "Ticket assigned successfully!";
        $message_type = 'success';
    }
}

// Get filter parameters
$status_filter = $_GET['status'] ?? 'all';
$category_filter = $_GET['category'] ?? 'all';
$user_filter = $_GET['user'] ?? 'all';

// Build query for tickets
$query = "
    SELECT
        st.*,
        u.name as user_name,
        u.email as user_email,
        COALESCE(asu.name, 'Unassigned') as assigned_to_name,
        (SELECT COUNT(*) FROM support_replies sr WHERE sr.ticket_id = st.id) as reply_count,
        (SELECT sr.created_at FROM support_replies sr WHERE sr.ticket_id = st.id ORDER BY sr.created_at DESC LIMIT 1) as last_reply_date
    FROM support_tickets st
    JOIN users u ON st.user_id = u.id
    LEFT JOIN users asu ON st.assigned_to = asu.id
    WHERE 1=1
";

$params = [];

if ($status_filter != 'all') {
    $query .= " AND st.status = ?";
    $params[] = $status_filter;
}

if ($category_filter != 'all') {
    $query .= " AND st.category = ?";
    $params[] = $category_filter;
}

if ($user_filter != 'all') {
    $query .= " AND st.user_id = ?";
    $params[] = $user_filter;
}

if ($user_role == 'manager') {
    // Managers can only see tickets from their team
    $query .= " AND (u.manager_id = ? OR u.id = ?)";
    $params[] = $user_id;
    $params[] = $user_id;
}

$query .= " ORDER BY
    CASE
        WHEN st.status = 'open' THEN 1
        WHEN st.status = 'in_progress' THEN 2
        WHEN st.status = 'resolved' THEN 3
        WHEN st.status = 'closed' THEN 4
    END,
    st.updated_at DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$tickets = $stmt->fetchAll();

// Get users for assignment dropdown
$user_query = "SELECT id, name FROM users WHERE role IN ('admin', 'manager') ORDER BY name";
$user_stmt = $pdo->prepare($user_query);
$user_stmt->execute();
$admins = $user_stmt->fetchAll();

// Get ticket statistics
$stats_query = "
    SELECT
        COUNT(CASE WHEN status = 'open' THEN 1 END) as open_count,
        COUNT(CASE WHEN status = 'in_progress' THEN 1 END) as in_progress_count,
        COUNT(CASE WHEN status = 'resolved' THEN 1 END) as resolved_count,
        COUNT(CASE WHEN status = 'closed' THEN 1 END) as closed_count,
        COUNT(*) as total_count
    FROM support_tickets st
    JOIN users u ON st.user_id = u.id
    WHERE 1=1
";

$stats_params = [];
if ($user_role == 'manager') {
    $stats_query .= " AND (u.manager_id = ? OR u.id = ?)";
    $stats_params = [$user_id, $user_id];
}

$stats_stmt = $pdo->prepare($stats_query);
$stats_stmt->execute($stats_params);
$stats = $stats_stmt->fetch();

include '../includes/header.php';
?>

<div class="container mt-4">
    <div class="row">
        <div class="col-md-8">
            <h2><i class="fas fa-headset"></i> Support Ticket Management</h2>
        </div>
        <div class="col-md-4 text-end">
            <a href="profile.php?tab=support" class="btn btn-outline-primary">
                <i class="fas fa-plus"></i> Create Ticket
            </a>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-<?php echo $message_type; ?> mt-3">
            <?php echo $message; ?>
        </div>
    <?php endif; ?>

    <!-- Statistics Cards -->
    <div class="row mt-4">
        <div class="col-md-3">
            <div class="card border-left-danger">
                <div class="card-body">
                    <div class="row align-items-center">
                        <div class="col">
                            <div class="text-xs font-weight-bold text-danger text-uppercase mb-1">Open</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['open_count']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-exclamation-circle fa-2x text-danger"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-left-warning">
                <div class="card-body">
                    <div class="row align-items-center">
                        <div class="col">
                            <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">In Progress</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['in_progress_count']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-clock fa-2x text-warning"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-left-success">
                <div class="card-body">
                    <div class="row align-items-center">
                        <div class="col">
                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Resolved</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['resolved_count']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-check-circle fa-2x text-success"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-left-secondary">
                <div class="card-body">
                    <div class="row align-items-center">
                        <div class="col">
                            <div class="text-xs font-weight-bold text-secondary text-uppercase mb-1">Total</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['total_count']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-ticket-alt fa-2x text-secondary"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="card mt-4">
        <div class="card-header">
            <h5>Filter Tickets</h5>
        </div>
        <div class="card-body">
            <form method="GET" class="row g-3">
                <div class="col-md-3">
                    <label for="status" class="form-label">Status</label>
                    <select class="form-select" id="status" name="status">
                        <option value="all" <?php echo $status_filter == 'all' ? 'selected' : ''; ?>>All Status</option>
                        <option value="open" <?php echo $status_filter == 'open' ? 'selected' : ''; ?>>Open</option>
                        <option value="in_progress" <?php echo $status_filter == 'in_progress' ? 'selected' : ''; ?>>In Progress</option>
                        <option value="resolved" <?php echo $status_filter == 'resolved' ? 'selected' : ''; ?>>Resolved</option>
                        <option value="closed" <?php echo $status_filter == 'closed' ? 'selected' : ''; ?>>Closed</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="category" class="form-label">Category</label>
                    <select class="form-select" id="category" name="category">
                        <option value="all" <?php echo $category_filter == 'all' ? 'selected' : ''; ?>>All Categories</option>
                        <option value="technical" <?php echo $category_filter == 'technical' ? 'selected' : ''; ?>>Technical</option>
                        <option value="account" <?php echo $category_filter == 'account' ? 'selected' : ''; ?>>Account</option>
                        <option value="punch" <?php echo $category_filter == 'punch' ? 'selected' : ''; ?>>Punch System</option>
                        <option value="project" <?php echo $category_filter == 'project' ? 'selected' : ''; ?>>Project</option>
                        <option value="other" <?php echo $category_filter == 'other' ? 'selected' : ''; ?>>Other</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label for="user" class="form-label">Assigned To</label>
                    <select class="form-select" id="user" name="user">
                        <option value="all" <?php echo $user_filter == 'all' ? 'selected' : ''; ?>>All Users</option>
                        <?php foreach ($admins as $admin): ?>
                            <option value="<?php echo $admin['id']; ?>" <?php echo $user_filter == $admin['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($admin['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">&nbsp;</label>
                    <button type="submit" class="btn btn-primary w-100">Filter</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Tickets Table -->
    <div class="card mt-4">
        <div class="card-header">
            <h5>Support Tickets</h5>
        </div>
        <div class="card-body">
            <?php if (empty($tickets)): ?>
                <div class="text-center py-5">
                    <i class="fas fa-ticket-alt fa-3x text-muted mb-3"></i>
                    <h5 class="text-muted">No Tickets Found</h5>
                    <p class="text-muted">No tickets match your current filters.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-striped table-hover">
                        <thead class="table-dark">
                            <tr>
                                <th>ID</th>
                                <th>User</th>
                                <th>Subject</th>
                                <th>Category</th>
                                <th>Status</th>
                                <th>Priority</th>
                                <th>Assigned To</th>
                                <th>Replies</th>
                                <th>Last Update</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tickets as $ticket): ?>
                                <tr>
                                    <td><?php echo $ticket['id']; ?></td>
                                    <td>
                                        <strong><?php echo htmlspecialchars($ticket['user_name']); ?></strong>
                                        <br><small class="text-muted"><?php echo htmlspecialchars($ticket['user_email']); ?></small>
                                    </td>
                                    <td><?php echo htmlspecialchars($ticket['subject']); ?></td>
                                    <td><?php echo ucfirst($ticket['category']); ?></td>
                                    <td>
                                        <span class="badge bg-<?php
                                            echo $ticket['status'] == 'open' ? 'danger' :
                                                 ($ticket['status'] == 'in_progress' ? 'warning' :
                                                  ($ticket['status'] == 'resolved' ? 'success' :
                                                   ($ticket['status'] == 'closed' ? 'secondary' : 'light')));
                                        ?>">
                                            <?php echo ucfirst(str_replace('_', ' ', $ticket['status'])); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge bg-<?php
                                            echo $ticket['priority'] == 'urgent' ? 'danger' :
                                                 ($ticket['priority'] == 'high' ? 'warning' :
                                                  ($ticket['priority'] == 'medium' ? 'info' : 'secondary'));
                                        ?>">
                                            <?php echo ucfirst($ticket['priority']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo htmlspecialchars($ticket['assigned_to_name']); ?></td>
                                    <td><?php echo $ticket['reply_count']; ?></td>
                                    <td><?php echo formatDateTime($ticket['last_reply_date'] ?: $ticket['updated_at'], $pdo); ?></td>
                                    <td>
                                        <div class="btn-group" role="group">
                                            <button class="btn btn-sm btn-outline-primary" onclick="viewTicket(<?php echo $ticket['id']; ?>)">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <button class="btn btn-sm btn-outline-success" onclick="replyTicket(<?php echo $ticket['id']; ?>, '<?php echo htmlspecialchars($ticket['subject']); ?>')">
                                                <i class="fas fa-reply"></i>
                                            </button>
                                            <div class="dropdown">
                                                <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                                    <i class="fas fa-cog"></i>
                                                </button>
                                                <ul class="dropdown-menu">
                                                    <li><a class="dropdown-item" href="#" onclick="updateStatus(<?php echo $ticket['id']; ?>, 'in_progress')">Mark In Progress</a></li>
                                                    <li><a class="dropdown-item" href="#" onclick="updateStatus(<?php echo $ticket['id']; ?>, 'resolved')">Mark Resolved</a></li>
                                                    <li><a class="dropdown-item" href="#" onclick="updateStatus(<?php echo $ticket['id']; ?>, 'closed')">Close Ticket</a></li>
                                                    <li><hr class="dropdown-divider"></li>
                                                    <li><a class="dropdown-item" href="#" onclick="assignTicket(<?php echo $ticket['id']; ?>)">Assign Ticket</a></li>
                                                </ul>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Ticket Detail Modal -->
<div class="modal fade" id="ticketModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="ticketModalTitle">Ticket Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="ticketModalBody">
                <!-- Content will be loaded here -->
            </div>
        </div>
    </div>
</div>

<!-- Reply Modal -->
<div class="modal fade" id="replyModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="replyModalTitle">Reply to Ticket</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" id="replyForm">
                <input type="hidden" name="ticket_id" id="replyTicketId">
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="reply_message" class="form-label">Your Reply</label>
                        <textarea class="form-control" id="reply_message" name="reply_message" rows="5" required></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="reply_ticket" class="btn btn-primary">Send Reply</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Assign Modal -->
<div class="modal fade" id="assignModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Assign Ticket</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" id="assignForm">
                <input type="hidden" name="ticket_id" id="assignTicketId">
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="assigned_to" class="form-label">Assign To</label>
                        <select class="form-select" id="assigned_to" name="assigned_to" required>
                            <option value="">Select Admin/Manager</option>
                            <?php foreach ($admins as $admin): ?>
                                <option value="<?php echo $admin['id']; ?>"><?php echo htmlspecialchars($admin['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="assign_ticket" class="btn btn-primary">Assign</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function viewTicket(ticketId) {
    // Load ticket details via AJAX
    fetch(`get_ticket_details.php?id=${ticketId}`)
        .then(response => response.json())
        .then(data => {
            if (data.error) {
                alert('Error: ' + data.error);
                return;
            }

            let content = `
                <div class="row">
                    <div class="col-md-8">
                        <h6>Ticket #${data.ticket.id} - ${data.ticket.subject}</h6>
                        <div class="mb-3">
                            <strong>From:</strong> ${data.ticket.user_name} (${data.ticket.user_email})<br>
                            <strong>Category:</strong> ${data.ticket.category}<br>
                            <strong>Status:</strong> <span class="badge bg-${data.ticket.status == 'open' ? 'danger' : (data.ticket.status == 'in_progress' ? 'warning' : 'success')}">${data.ticket.status.replace('_', ' ')}</span><br>
                            <strong>Created:</strong> ${new Date(data.ticket.created_at).toLocaleString()}
                        </div>
                        <div class="card mb-3">
                            <div class="card-header">Original Message</div>
                            <div class="card-body">
                                <p>${data.ticket.message.replace(/\n/g, '<br>')}</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card">
                            <div class="card-header">Quick Actions</div>
                            <div class="card-body">
                                <button class="btn btn-success btn-sm mb-2 w-100" onclick="updateStatus(${data.ticket.id}, 'resolved')">Mark Resolved</button>
                                <button class="btn btn-warning btn-sm mb-2 w-100" onclick="updateStatus(${data.ticket.id}, 'in_progress')">Mark In Progress</button>
                                <button class="btn btn-danger btn-sm mb-2 w-100" onclick="updateStatus(${data.ticket.id}, 'closed')">Close Ticket</button>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="conversation-thread">
                    <h6>Conversation</h6>
                    ${data.replies.map(reply => `
                        <div class="card mb-2 ${reply.is_admin_reply ? 'border-primary' : 'border-secondary'}">
                            <div class="card-body">
                                <div class="d-flex justify-content-between">
                                    <strong>${reply.user_name}</strong>
                                    <small class="text-muted">${new Date(reply.created_at).toLocaleString()}</small>
                                </div>
                                <div class="mt-2">${reply.message.replace(/\n/g, '<br>')}</div>
                                ${reply.is_admin_reply ? '<small class="text-primary"><i class="fas fa-user-shield"></i> Admin Reply</small>' : ''}
                            </div>
                        </div>
                    `).join('')}
                </div>
            `;

            document.getElementById('ticketModalTitle').textContent = `Ticket #${data.ticket.id} - ${data.ticket.subject}`;
            document.getElementById('ticketModalBody').innerHTML = content;
            new bootstrap.Modal(document.getElementById('ticketModal')).show();
        })
        .catch(error => {
            console.error('Error loading ticket:', error);
            alert('Failed to load ticket details');
        });
}

function replyTicket(ticketId, subject) {
    document.getElementById('replyModalTitle').textContent = `Reply to: ${subject}`;
    document.getElementById('replyTicketId').value = ticketId;
    document.getElementById('reply_message').value = '';
    new bootstrap.Modal(document.getElementById('replyModal')).show();
}

function updateStatus(ticketId, status) {
    if (confirm(`Are you sure you want to mark this ticket as ${status.replace('_', ' ')}?`)) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="ticket_id" value="${ticketId}">
            <input type="hidden" name="status" value="${status}">
            <input type="hidden" name="update_status" value="1">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}

function assignTicket(ticketId) {
    document.getElementById('assignTicketId').value = ticketId;
    new bootstrap.Modal(document.getElementById('assignModal')).show();
}
</script>

<style>
.border-left-danger { border-left: 0.25rem solid #e74a3b !important; }
.border-left-warning { border-left: 0.25rem solid #f6c23e !important; }
.border-left-success { border-left: 0.25rem solid #1cc88a !important; }
.border-left-secondary { border-left: 0.25rem solid #858796 !important; }

.table-hover tbody tr:hover {
    background-color: rgba(0, 0, 0, 0.075);
}

.conversation-thread .card {
    margin-bottom: 1rem;
}

/* Fix dropdown menu positioning */
.dropdown-menu {
    z-index: 1050;
    min-width: 160px;
    box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
}

.table-responsive .dropdown-menu {
    position: absolute;
    transform: translate3d(0, 0, 0);
}

/* Ensure dropdown doesn't cause page scroll */
.table-responsive {
    position: relative;
}

.table-responsive .dropdown {
    position: static;
}

/* Fix for mobile responsiveness */
@media (max-width: 768px) {
    .table-responsive .dropdown-menu {
        position: fixed !important;
        left: 50% !important;
        top: 50% !important;
        transform: translate(-50%, -50%) !important;
        z-index: 1060;
    }
}
</style>

<?php
include '../includes/footer.php';
?>