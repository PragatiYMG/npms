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

// Handle leave approval/rejection
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['approve_leave'])) {
        $request_id = $_POST['request_id'];
        $comments = $_POST['comments'] ?? '';

        // Update leave request
        $stmt = $pdo->prepare("
            UPDATE leave_requests
            SET status = 'approved', approved_by = ?, approved_at = NOW(), comments = ?
            WHERE id = ?
        ");
        $stmt->execute([$user_id, $comments, $request_id]);

        // Update leave balance if it's paid leave
        $request_stmt = $pdo->prepare("SELECT * FROM leave_requests WHERE id = ?");
        $request_stmt->execute([$request_id]);
        $request = $request_stmt->fetch();

        if ($request['leave_type'] == 'paid') {
            // Deduct from leave balance
            $current_year = date('Y');
            $current_month = date('m');

            $balance_stmt = $pdo->prepare("
                UPDATE leave_balances
                SET used = used + ?, closing_balance = closing_balance - ?
                WHERE user_id = ? AND year = ? AND month = ?
            ");
            $balance_stmt->execute([
                $request['days_requested'],
                $request['days_requested'],
                $request['user_id'],
                $current_year,
                $current_month
            ]);
        }

        $message = "Leave request approved successfully!";
        $message_type = 'success';

    } elseif (isset($_POST['reject_leave'])) {
        $request_id = $_POST['request_id'];
        $comments = $_POST['comments'] ?? '';

        $stmt = $pdo->prepare("
            UPDATE leave_requests
            SET status = 'rejected', approved_by = ?, approved_at = NOW(), comments = ?
            WHERE id = ?
        ");
        $stmt->execute([$user_id, $comments, $request_id]);

        $message = "Leave request rejected.";
        $message_type = 'warning';

    } elseif (isset($_POST['cancel_request'])) {
        $request_id = $_POST['cancel_request'];

        $stmt = $pdo->prepare("
            UPDATE leave_requests
            SET status = 'cancelled', updated_at = NOW()
            WHERE id = ? AND status = 'pending'
        ");
        $stmt->execute([$request_id]);

        $message = "Leave request cancelled.";
        $message_type = 'info';
    }
}

// Get filter parameters
$status_filter = $_GET['status'] ?? 'pending';
$user_filter = $_GET['user'] ?? '';

// Build query for leave requests
$query = "
    SELECT lr.*, u.name as user_name, u.department_id, d.name as department_name,
           ab.name as approved_by_name
    FROM leave_requests lr
    JOIN users u ON lr.user_id = u.id
    LEFT JOIN departments d ON u.department_id = d.id
    LEFT JOIN users ab ON lr.approved_by = ab.id
    WHERE 1=1
";

$params = [];

if ($status_filter != 'all') {
    $query .= " AND lr.status = ?";
    $params[] = $status_filter;
}

if ($user_role == 'manager') {
    // Managers can only see requests from their team
    $query .= " AND (u.manager_id = ? OR u.id = ?)";
    $params[] = $user_id;
    $params[] = $user_id;
}

if (!empty($user_filter)) {
    $query .= " AND lr.user_id = ?";
    $params[] = $user_filter;
}

$query .= " ORDER BY lr.created_at DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$leave_requests = $stmt->fetchAll();

// Get users for filter dropdown
$user_query = "SELECT id, name FROM users WHERE 1=1";
$user_params = [];

if ($user_role == 'manager') {
    $user_query .= " AND (manager_id = ? OR id = ?)";
    $user_params = [$user_id, $user_id];
}

$user_query .= " ORDER BY name";
$user_stmt = $pdo->prepare($user_query);
$user_stmt->execute($user_params);
$users = $user_stmt->fetchAll();

// Get leave statistics
$stats_query = "
    SELECT
        COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_count,
        COUNT(CASE WHEN status = 'approved' THEN 1 END) as approved_count,
        COUNT(CASE WHEN status = 'rejected' THEN 1 END) as rejected_count,
        COUNT(*) as total_count
    FROM leave_requests lr
    JOIN users u ON lr.user_id = u.id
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
            <h2><i class="fas fa-user-clock"></i> Leave Management</h2>
        </div>
        <div class="col-md-4 text-end">
            <a href="leave_request.php" class="btn btn-outline-primary">
                <i class="fas fa-plus"></i> My Leave Requests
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
            <div class="card border-left-warning">
                <div class="card-body">
                    <div class="row align-items-center">
                        <div class="col">
                            <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Pending</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['pending_count']; ?></div>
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
                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Approved</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['approved_count']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-check fa-2x text-success"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-left-danger">
                <div class="card-body">
                    <div class="row align-items-center">
                        <div class="col">
                            <div class="text-xs font-weight-bold text-danger text-uppercase mb-1">Rejected</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['rejected_count']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-times fa-2x text-danger"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-left-info">
                <div class="card-body">
                    <div class="row align-items-center">
                        <div class="col">
                            <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Total</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['total_count']; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-calendar fa-2x text-info"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="card mt-4">
        <div class="card-header">
            <h5>Filter Requests</h5>
        </div>
        <div class="card-body">
            <form method="GET" class="row g-3">
                <div class="col-md-4">
                    <label for="status" class="form-label">Status</label>
                    <select class="form-select" id="status" name="status">
                        <option value="pending" <?php echo $status_filter == 'pending' ? 'selected' : ''; ?>>Pending</option>
                        <option value="approved" <?php echo $status_filter == 'approved' ? 'selected' : ''; ?>>Approved</option>
                        <option value="rejected" <?php echo $status_filter == 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                        <option value="cancelled" <?php echo $status_filter == 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                        <option value="all" <?php echo $status_filter == 'all' ? 'selected' : ''; ?>>All</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label for="user" class="form-label">User</label>
                    <select class="form-select" id="user" name="user">
                        <option value="">All Users</option>
                        <?php foreach ($users as $user): ?>
                            <option value="<?php echo $user['id']; ?>" <?php echo $user_filter == $user['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">&nbsp;</label>
                    <button type="submit" class="btn btn-primary w-100">Filter</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Leave Requests Table -->
    <div class="card mt-4">
        <div class="card-header">
            <h5>Leave Requests</h5>
        </div>
        <div class="card-body">
            <?php if (empty($leave_requests)): ?>
                <p class="text-muted">No leave requests found.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>Employee</th>
                                <th>Department</th>
                                <th>Type</th>
                                <th>Start Date</th>
                                <th>End Date</th>
                                <th>Days</th>
                                <th>Status</th>
                                <th>Requested</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($leave_requests as $request): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($request['user_name']); ?></td>
                                    <td><?php echo htmlspecialchars($request['department_name'] ?: 'N/A'); ?></td>
                                    <td>
                                        <span class="badge bg-<?php
                                            echo $request['leave_type'] == 'paid' ? 'success' :
                                                 ($request['leave_type'] == 'unpaid' ? 'warning' :
                                                  ($request['leave_type'] == 'sick' ? 'info' : 'secondary'));
                                        ?>">
                                            <?php echo $request['leave_type'] == 'paid' ? 'Paid Leave' :
                                                      ($request['leave_type'] == 'unpaid' ? 'Unpaid Leave' :
                                                       ($request['leave_type'] == 'sick' ? 'Sick Leave' : ucfirst($request['leave_type']))); ?>
                                        </span>
                                    </td>
                                    <td><?php echo date('M d, Y', strtotime($request['start_date'])); ?></td>
                                    <td><?php echo date('M d, Y', strtotime($request['end_date'])); ?></td>
                                    <td><?php echo $request['days_requested']; ?></td>
                                    <td>
                                        <span class="badge bg-<?php
                                            echo $request['status'] == 'approved' ? 'success' :
                                                 ($request['status'] == 'rejected' ? 'danger' :
                                                  ($request['status'] == 'pending' ? 'warning' :
                                                   ($request['status'] == 'cancelled' ? 'secondary' : 'light')));
                                        ?>">
                                            <?php echo ucfirst($request['status']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo date('M d, Y', strtotime($request['created_at'])); ?></td>
                                    <td>
                                        <?php if ($request['status'] == 'pending'): ?>
                                            <div class="btn-group" role="group">
                                                <button class="btn btn-sm btn-success" onclick="approveLeave(<?php echo $request['id']; ?>, '<?php echo htmlspecialchars($request['user_name']); ?>')">
                                                    <i class="fas fa-check"></i>
                                                </button>
                                                <button class="btn btn-sm btn-danger" onclick="rejectLeave(<?php echo $request['id']; ?>, '<?php echo htmlspecialchars($request['user_name']); ?>')">
                                                    <i class="fas fa-times"></i>
                                                </button>
                                            </div>
                                        <?php else: ?>
                                            <button class="btn btn-sm btn-outline-info" onclick="viewDetails(<?php echo $request['id']; ?>)">
                                                <i class="fas fa-eye"></i> Details
                                            </button>
                                        <?php endif; ?>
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

<!-- Approval Modal -->
<div class="modal fade" id="approvalModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalTitle">Approve Leave Request</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" id="approvalForm">
                <input type="hidden" name="request_id" id="requestId">
                <div class="modal-body">
                    <div class="alert alert-info" id="requestInfo"></div>
                    <div class="mb-3">
                        <label for="comments" class="form-label">Comments (Optional)</label>
                        <textarea class="form-control" id="comments" name="comments" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="approve_leave" id="submitBtn" class="btn btn-success">Approve</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function approveLeave(requestId, userName) {
    document.getElementById('modalTitle').textContent = 'Approve Leave Request';
    document.getElementById('requestInfo').innerHTML = `<strong>${userName}</strong> - Approve this leave request?`;
    document.getElementById('requestId').value = requestId;
    document.getElementById('submitBtn').name = 'approve_leave';
    document.getElementById('submitBtn').className = 'btn btn-success';
    document.getElementById('submitBtn').textContent = 'Approve';

    new bootstrap.Modal(document.getElementById('approvalModal')).show();
}

function rejectLeave(requestId, userName) {
    document.getElementById('modalTitle').textContent = 'Reject Leave Request';
    document.getElementById('requestInfo').innerHTML = `<strong>${userName}</strong> - Reject this leave request?`;
    document.getElementById('requestId').value = requestId;
    document.getElementById('submitBtn').name = 'reject_leave';
    document.getElementById('submitBtn').className = 'btn btn-danger';
    document.getElementById('submitBtn').textContent = 'Reject';

    new bootstrap.Modal(document.getElementById('approvalModal')).show();
}

function viewDetails(requestId) {
    // This could be expanded to show detailed leave request information
    alert('View details functionality can be implemented here');
}
</script>

<style>
.border-left-warning { border-left: 0.25rem solid #f6c23e !important; }
.border-left-success { border-left: 0.25rem solid #1cc88a !important; }
.border-left-danger { border-left: 0.25rem solid #e74a3b !important; }
.border-left-info { border-left: 0.25rem solid #36b9cc !important; }
</style>

<?php
include '../includes/footer.php';
?>