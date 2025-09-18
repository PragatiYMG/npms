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
$settings = getAppSettings($pdo);
$basePath = getBasePath($pdo);

// Get user ID from URL
$view_user_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if (!$view_user_id) {
    header('Location: users.php');
    exit;
}

// Check if current user can view this user
$can_view = false;
if ($user_role == 'admin') {
    $can_view = true;
} elseif ($user_role == 'manager') {
    // Managers can view their direct reports and team members of team leaders they manage
    try {
        $stmt = $pdo->prepare("SELECT manager_id FROM users WHERE id = ?");
        $stmt->execute([$view_user_id]);
        $target_user = $stmt->fetch();

        if ($target_user && $target_user['manager_id'] == $user_id) {
            $can_view = true;
        } else {
            // Check if user is a team member of a team leader managed by this manager
            $stmt = $pdo->prepare("
                SELECT COUNT(*) as count FROM user_teams ut
                JOIN teams t ON ut.team_id = t.id
                JOIN users tl ON t.leader_id = tl.id
                WHERE tl.manager_id = ? AND ut.user_id = ?
            ");
            $stmt->execute([$user_id, $view_user_id]);
            $can_view = $stmt->fetch()['count'] > 0;
        }
    } catch (PDOException $e) {
        // Fallback if manager_id column doesn't exist
        $can_view = false;
    }
} elseif ($user_role == 'team_leader') {
    // Team leaders can view their team members, direct reports, and executives
    try {
        $stmt = $pdo->prepare("SELECT role, manager_id FROM users WHERE id = ?");
        $stmt->execute([$view_user_id]);
        $target_user = $stmt->fetch();

        if ($target_user && ($target_user['role'] == 'executive' || $target_user['manager_id'] == $user_id)) {
            $can_view = true;
        } else {
            // Check if user is a team member
            $stmt = $pdo->prepare("
                SELECT COUNT(*) as count FROM user_teams ut
                JOIN teams t ON ut.team_id = t.id
                WHERE t.leader_id = ? AND ut.user_id = ?
            ");
            $stmt->execute([$user_id, $view_user_id]);
            $can_view = $stmt->fetch()['count'] > 0;
        }
    } catch (PDOException $e) {
        // Fallback if manager_id column doesn't exist - check only team membership and role
        $stmt = $pdo->prepare("SELECT role FROM users WHERE id = ?");
        $stmt->execute([$view_user_id]);
        $target_user = $stmt->fetch();

        if ($target_user && $target_user['role'] == 'executive') {
            $can_view = true;
        } else {
            // Check if user is a team member
            $stmt = $pdo->prepare("
                SELECT COUNT(*) as count FROM user_teams ut
                JOIN teams t ON ut.team_id = t.id
                WHERE t.leader_id = ? AND ut.user_id = ?
            ");
            $stmt->execute([$user_id, $view_user_id]);
            $can_view = $stmt->fetch()['count'] > 0;
        }
    }
}

if (!$can_view) {
    header('Location: users.php');
    exit;
}

// Get user details
try {
    $stmt = $pdo->prepare("
        SELECT u.*, d.name as department_name, desig.name as designation_name,
               m.name as manager_name, tl.name as team_leader_name
        FROM users u
        LEFT JOIN departments d ON u.department_id = d.id
        LEFT JOIN designations desig ON u.designation_id = desig.id
        LEFT JOIN users m ON u.manager_id = m.id
        LEFT JOIN (
            SELECT ut.user_id, u.name
            FROM user_teams ut
            JOIN teams t ON ut.team_id = t.id
            JOIN users u ON t.leader_id = u.id
            WHERE ut.user_id = ?
            LIMIT 1
        ) tl ON tl.user_id = u.id
        WHERE u.id = ?
    ");
    $stmt->execute([$view_user_id, $view_user_id]);
    $user_details = $stmt->fetch();
} catch (PDOException $e) {
    // Fallback query without manager_id if column doesn't exist
    $stmt = $pdo->prepare("
        SELECT u.*, d.name as department_name, desig.name as designation_name,
               tl.name as team_leader_name
        FROM users u
        LEFT JOIN departments d ON u.department_id = d.id
        LEFT JOIN designations desig ON u.designation_id = desig.id
        LEFT JOIN (
            SELECT ut.user_id, u.name
            FROM user_teams ut
            JOIN teams t ON ut.team_id = t.id
            JOIN users u ON t.leader_id = u.id
            WHERE ut.user_id = ?
            LIMIT 1
        ) tl ON tl.user_id = u.id
        WHERE u.id = ?
    ");
    $stmt->execute([$view_user_id, $view_user_id]);
    $user_details = $stmt->fetch();
    $user_details['manager_name'] = 'Not available'; // Set default value
}

if (!$user_details) {
    header('Location: users.php');
    exit;
}

include '../includes/header.php';
?>

<div class="container mt-4">
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <div class="d-flex justify-content-between align-items-center">
                        <h3><i class="fas fa-user"></i> <?php echo htmlspecialchars($user_details['first_name'] . ' ' . $user_details['last_name']); ?></h3>
                        <div>
                            <a href="users.php" class="btn btn-secondary">
                                <i class="fas fa-arrow-left"></i> Back to Users
                            </a>
                            <?php if ($user_role == 'admin'): ?>
                                <a href="edit_user.php?id=<?php echo $view_user_id; ?>" class="btn btn-primary">
                                    <i class="fas fa-edit"></i> Edit User
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="card-body">
                    <div class="row">
                        <!-- Personal Information -->
                        <div class="col-md-6">
                            <h5 class="mb-3">Personal Information</h5>
                            <table class="table table-borderless">
                                <tr>
                                    <td><strong>Name:</strong></td>
                                    <td><?php echo htmlspecialchars($user_details['first_name'] . ' ' . $user_details['last_name']); ?></td>
                                </tr>
                                <tr>
                                    <td><strong>Email:</strong></td>
                                    <td><?php echo htmlspecialchars($user_details['email']); ?></td>
                                </tr>
                                <tr>
                                    <td><strong>Phone:</strong></td>
                                    <td><?php echo htmlspecialchars($user_details['phone'] ?: 'Not provided'); ?></td>
                                </tr>
                                <tr>
                                    <td><strong>Role:</strong></td>
                                    <td><span class="badge bg-primary"><?php echo ucfirst($user_details['role']); ?></span></td>
                                </tr>
                                <tr>
                                    <td><strong>Department:</strong></td>
                                    <td><?php echo htmlspecialchars($user_details['department_name'] ?: 'Not assigned'); ?></td>
                                </tr>
                                <tr>
                                    <td><strong>Designation:</strong></td>
                                    <td><?php echo htmlspecialchars($user_details['designation_name'] ?: 'Not assigned'); ?></td>
                                </tr>
                                <tr>
                                    <td><strong>Manager:</strong></td>
                                    <td><?php echo htmlspecialchars($user_details['manager_name'] ?: 'Not assigned'); ?></td>
                                </tr>
                                <tr>
                                    <td><strong>Team Leader:</strong></td>
                                    <td><?php echo htmlspecialchars($user_details['team_leader_name'] ?: 'Not assigned'); ?></td>
                                </tr>
                            </table>
                        </div>

                        <!-- Employment Details -->
                        <div class="col-md-6">
                            <h5 class="mb-3">Employment Details</h5>
                            <table class="table table-borderless">
                                <tr>
                                    <td><strong>Date of Joining:</strong></td>
                                    <td><?php echo $user_details['date_of_joining'] ? date('M d, Y', strtotime($user_details['date_of_joining'])) : 'Not set'; ?></td>
                                </tr>
                                <tr>
                                    <td><strong>Salary:</strong></td>
                                    <td><?php echo $user_details['salary'] ? '$' . number_format($user_details['salary'], 2) : 'Not set'; ?></td>
                                </tr>
                                <tr>
                                    <td><strong>Working Hours:</strong></td>
                                    <td><?php echo $user_details['start_time'] . ' - ' . $user_details['end_time']; ?></td>
                                </tr>
                                <tr>
                                    <td><strong>Per Hour Cost:</strong></td>
                                    <td><?php echo $user_details['per_hour_cost'] ? '$' . number_format($user_details['per_hour_cost'], 2) : 'Not set'; ?></td>
                                </tr>
                                <tr>
                                    <td><strong>Paid Leaves:</strong></td>
                                    <td><?php echo $user_details['paid_leaves']; ?> per month</td>
                                </tr>
                                <tr>
                                    <td><strong>Probation Status:</strong></td>
                                    <td>
                                        <?php if ($user_details['is_on_probation']): ?>
                                            <span class="badge bg-warning">On Probation</span>
                                            <?php if ($user_details['probation_end_date']): ?>
                                                <br><small>Ends: <?php echo date('M d, Y', strtotime($user_details['probation_end_date'])); ?></small>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="badge bg-success">Confirmed</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            </table>
                        </div>
                    </div>

                    <!-- Address & Education -->
                    <div class="row mt-4">
                        <div class="col-md-6">
                            <h5 class="mb-3">Address</h5>
                            <p><?php echo nl2br(htmlspecialchars($user_details['address'] ?: 'Not provided')); ?></p>
                        </div>
                        <div class="col-md-6">
                            <h5 class="mb-3">Education</h5>
                            <p><?php echo nl2br(htmlspecialchars($user_details['education'] ?: 'Not provided')); ?></p>
                        </div>
                    </div>

                    <!-- Emergency Contact & Documents -->
                    <div class="row mt-4">
                        <div class="col-md-6">
                            <h5 class="mb-3">Emergency Contact</h5>
                            <p><?php echo htmlspecialchars($user_details['emergency_contact'] ?: 'Not provided'); ?></p>
                        </div>
                        <div class="col-md-6">
                            <h5 class="mb-3">Documents</h5>
                            <table class="table table-borderless">
                                <tr>
                                    <td><strong>PAN:</strong></td>
                                    <td><?php echo htmlspecialchars($user_details['pan'] ?: 'Not provided'); ?></td>
                                </tr>
                                <tr>
                                    <td><strong>Aadhaar:</strong></td>
                                    <td><?php echo htmlspecialchars($user_details['aadhaar'] ?: 'Not provided'); ?></td>
                                </tr>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Recent Activity -->
    <div class="row mt-4">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h5>Recent Activity</h5>
                </div>
                <div class="card-body">
                    <?php
                    // Get recent punches
                    $stmt = $pdo->prepare("
                        SELECT * FROM punches
                        WHERE user_id = ?
                        ORDER BY timestamp DESC
                        LIMIT 5
                    ");
                    $stmt->execute([$view_user_id]);
                    $recent_punches = $stmt->fetchAll();

                    if (empty($recent_punches)): ?>
                        <p class="text-muted">No recent activity found.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Time</th>
                                        <th>Activity</th>
                                        <th>Reason</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recent_punches as $punch): ?>
                                        <tr>
                                            <td><?php echo date('M d, Y', strtotime($punch['timestamp'])); ?></td>
                                            <td><?php echo date('H:i', strtotime($punch['timestamp'])); ?></td>
                                            <td><?php echo ucwords(str_replace('_', ' ', $punch['punch_type'])); ?></td>
                                            <td><?php echo htmlspecialchars($punch['reason'] ?: '-'); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
include '../includes/footer.php';
?>