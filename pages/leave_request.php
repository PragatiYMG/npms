<?php
session_start();
require_once '../includes/db.php';
require_once '../includes/functions.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

// Get user information
$user_stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$user_stmt->execute([$user_id]);
$user = $user_stmt->fetch();

// Calculate leave balance
function calculateLeaveBalance($pdo, $user_id) {
    $current_year = date('Y');
    $current_month = date('m');

    // Get or create leave balance for current month
    $balance_stmt = $pdo->prepare("
        SELECT * FROM leave_balances
        WHERE user_id = ? AND year = ? AND month = ?
    ");
    $balance_stmt->execute([$user_id, $current_year, $current_month]);
    $balance = $balance_stmt->fetch();

    if (!$balance) {
        // Calculate opening balance from previous month
        $prev_month = $current_month - 1;
        $prev_year = $current_year;
        if ($prev_month == 0) {
            $prev_month = 12;
            $prev_year--;
        }

        $prev_balance_stmt = $pdo->prepare("
            SELECT closing_balance FROM leave_balances
            WHERE user_id = ? AND year = ? AND month = ?
        ");
        $prev_balance_stmt->execute([$user_id, $prev_year, $prev_month]);
        $prev_balance = $prev_balance_stmt->fetch();

        $opening_balance = $prev_balance ? $prev_balance['closing_balance'] : 0;

        // Check if user is on probation
        $user_stmt = $pdo->prepare("SELECT is_on_probation, date_of_joining FROM users WHERE id = ?");
        $user_stmt->execute([$user_id]);
        $user_data = $user_stmt->fetch();

        $credited = 0;
        if (!$user_data['is_on_probation']) {
            // Credit 1 day per month if not on probation
            $credited = 1;
        }

        $closing_balance = $opening_balance + $credited;

        // Insert new balance record
        $insert_stmt = $pdo->prepare("
            INSERT INTO leave_balances (user_id, year, month, opening_balance, credited, closing_balance)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $insert_stmt->execute([$user_id, $current_year, $current_month, $opening_balance, $credited, $closing_balance]);

        return [
            'opening_balance' => $opening_balance,
            'credited' => $credited,
            'used' => 0,
            'closing_balance' => $closing_balance
        ];
    }

    return $balance;
}

// Handle leave request submission
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_leave'])) {
    $leave_type = $_POST['leave_type'];
    $start_date = $_POST['start_date'];
    $end_date = $_POST['end_date'];
    $reason = $_POST['reason'];

    // Calculate number of days
    $start = strtotime($start_date);
    $end = strtotime($end_date);
    $days_requested = ceil(($end - $start) / (60 * 60 * 24)) + 1; // Include both start and end dates

    // Check leave balance for paid leave
    $leave_balance = calculateLeaveBalance($pdo, $user_id);

    if ($leave_type == 'paid' && $days_requested > $leave_balance['closing_balance']) {
        $message = "Insufficient paid leave balance. You have " . $leave_balance['closing_balance'] . " days available.";
        $message_type = 'warning';
    } elseif ($leave_type == 'paid' && $user['is_on_probation']) {
        $message = "Paid leave is not available during probation period.";
        $message_type = 'warning';
    } else {
        // Submit leave request
        $stmt = $pdo->prepare("
            INSERT INTO leave_requests (user_id, leave_type, start_date, end_date, days_requested, reason)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$user_id, $leave_type, $start_date, $end_date, $days_requested, $reason]);

        $message = "Leave request submitted successfully!";
        $message_type = 'success';
    }
}

// Get user's leave requests
$leave_requests_stmt = $pdo->prepare("
    SELECT lr.*, u.name as approved_by_name
    FROM leave_requests lr
    LEFT JOIN users u ON lr.approved_by = u.id
    WHERE lr.user_id = ?
    ORDER BY lr.created_at DESC
");
$leave_requests_stmt->execute([$user_id]);
$leave_requests = $leave_requests_stmt->fetchAll();

// Calculate current leave balance
$leave_balance = calculateLeaveBalance($pdo, $user_id);

include '../includes/header.php';
?>

<div class="container mt-4">
    <div class="row">
        <div class="col-md-8">
            <h2><i class="fas fa-calendar-times"></i> Leave Management</h2>
        </div>
        <div class="col-md-4 text-end">
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#leaveRequestModal">
                <i class="fas fa-plus"></i> Request Leave
            </button>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-<?php echo $message_type; ?> mt-3">
            <?php echo $message; ?>
        </div>
    <?php endif; ?>

    <!-- Leave Balance Summary -->
    <div class="row mt-4">
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    <h5>Leave Balance</h5>
                </div>
                <div class="card-body">
                    <div class="row text-center">
                        <div class="col-6">
                            <h3 class="text-success"><?php echo number_format($leave_balance['closing_balance'], 1); ?></h3>
                            <small class="text-muted">Available Days</small>
                        </div>
                        <div class="col-6">
                            <h3 class="text-info"><?php echo number_format($leave_balance['credited'], 1); ?></h3>
                            <small class="text-muted">Credited This Month</small>
                        </div>
                    </div>
                    <hr>
                    <div class="row text-center">
                        <div class="col-6">
                            <span class="text-muted">Opening: <?php echo number_format($leave_balance['opening_balance'], 1); ?></span>
                        </div>
                        <div class="col-6">
                            <span class="text-muted">Used: <?php echo number_format($leave_balance['used'], 1); ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    <h5>Probation Status</h5>
                </div>
                <div class="card-body text-center">
                    <?php if ($user['is_on_probation']): ?>
                        <h3 class="text-warning"><i class="fas fa-exclamation-triangle"></i></h3>
                        <h5 class="text-warning">On Probation</h5>
                        <p class="text-muted">No paid leave available during probation period</p>
                        <?php if ($user['probation_end_date']): ?>
                            <small class="text-muted">Probation ends: <?php echo date('M d, Y', strtotime($user['probation_end_date'])); ?></small>
                        <?php endif; ?>
                    <?php else: ?>
                        <h3 class="text-success"><i class="fas fa-check-circle"></i></h3>
                        <h5 class="text-success">Active Employee</h5>
                        <p class="text-muted">Eligible for paid leave (1 day/month)</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Leave Requests History -->
    <div class="card mt-4">
        <div class="card-header">
            <h5>My Leave Requests</h5>
        </div>
        <div class="card-body">
            <?php if (empty($leave_requests)): ?>
                <p class="text-muted">No leave requests found.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>Type</th>
                                <th>Start Date</th>
                                <th>End Date</th>
                                <th>Days</th>
                                <th>Status</th>
                                <th>Approved By</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($leave_requests as $request): ?>
                                <tr>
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
                                                  ($request['status'] == 'pending' ? 'warning' : 'secondary'));
                                        ?>">
                                            <?php echo ucfirst($request['status']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo $request['approved_by_name'] ?: '-'; ?></td>
                                    <td>
                                        <?php if ($request['status'] == 'pending'): ?>
                                            <button class="btn btn-sm btn-outline-danger" onclick="cancelLeave(<?php echo $request['id']; ?>)">
                                                <i class="fas fa-times"></i> Cancel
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

<!-- Leave Request Modal -->
<div class="modal fade" id="leaveRequestModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Request Leave</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post">
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="leave_type" class="form-label">Leave Type *</label>
                            <select class="form-select" id="leave_type" name="leave_type" required>
                                <option value="paid">Paid Leave<?php if (!$user['is_on_probation'] && $leave_balance['closing_balance'] > 0): ?> (<?php echo $leave_balance['closing_balance']; ?> days available)<?php endif; ?></option>
                                <option value="unpaid">Unpaid Leave</option>
                                <option value="sick">Sick Leave</option>
                            </select>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label for="start_date" class="form-label">Start Date *</label>
                            <input type="date" class="form-control" id="start_date" name="start_date" required>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label for="end_date" class="form-label">End Date *</label>
                            <input type="date" class="form-control" id="end_date" name="end_date" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="reason" class="form-label">Reason *</label>
                        <textarea class="form-control" id="reason" name="reason" rows="3" required></textarea>
                    </div>
                    <div class="alert alert-info">
                        <strong>Note:</strong> Leave requests require approval from your manager. You will be notified once a decision is made.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="submit_leave" class="btn btn-primary">Submit Request</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Calculate days when dates change
document.getElementById('start_date').addEventListener('change', calculateDays);
document.getElementById('end_date').addEventListener('change', calculateDays);

function calculateDays() {
    const start = new Date(document.getElementById('start_date').value);
    const end = new Date(document.getElementById('end_date').value);

    if (start && end && end >= start) {
        const diffTime = Math.abs(end - start);
        const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24)) + 1;
        console.log('Days requested:', diffDays);
    }
}

function cancelLeave(requestId) {
    if (confirm('Are you sure you want to cancel this leave request?')) {
        // Create a form to submit cancellation
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="cancel_request" value="${requestId}">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}
</script>

<?php
include '../includes/footer.php';
?>