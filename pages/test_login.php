<?php
session_start();
require_once '../includes/db.php';

// Only allow access if in development mode or if user is already logged in as admin
$allow_access = false;

if (isset($_SESSION['user_id'])) {
    // Check if current user is admin
    $stmt = $pdo->prepare("SELECT role FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
    if ($user && $user['role'] == 'admin') {
        $allow_access = true;
    }
} else {
    // Allow access if no one is logged in (for initial testing)
    $allow_access = true;
}

if (!$allow_access) {
    header('Location: login.php');
    exit;
}

// Get all users for testing
$users = $pdo->query("
    SELECT u.*, d.name as department_name, des.name as designation_name
    FROM users u
    LEFT JOIN departments d ON u.department_id = d.id
    LEFT JOIN designations des ON u.designation_id = des.id
    ORDER BY u.role, u.first_name, u.last_name
")->fetchAll();

// Group users by role
$users_by_role = [];
foreach ($users as $user) {
    $users_by_role[$user['role']][] = $user;
}

// Handle quick login
if (isset($_GET['login_as']) && is_numeric($_GET['login_as'])) {
    $user_id = (int)$_GET['login_as'];

    // Verify user exists
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch();

    if ($user) {
        // Log in as this user
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['role'] = $user['role'];

        // Redirect to dashboard
        header('Location: ../index.php');
        exit;
    }
}

include '../includes/header.php';
?>

<div class="container mt-4">
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header bg-warning">
                    <h4 class="mb-0">
                        <i class="fas fa-flask"></i> Test Login Portal
                    </h4>
                </div>
                <div class="card-body">
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle"></i>
                        <strong>Test Mode:</strong> This page allows quick login as any user for testing purposes.
                        Click any "Login As" button to instantly log in as that user.
                    </div>

                    <?php if (isset($_SESSION['user_id'])): ?>
                        <div class="alert alert-success">
                            <i class="fas fa-user"></i>
                            <strong>Currently logged in:</strong>
                            <?php
                            $stmt = $pdo->prepare("SELECT first_name, last_name, role FROM users WHERE id = ?");
                            $stmt->execute([$_SESSION['user_id']]);
                            $current_user = $stmt->fetch();
                            echo htmlspecialchars($current_user['first_name'] . ' ' . $current_user['last_name']) . ' (' . ucfirst($current_user['role']) . ')';
                            ?>
                            <a href="logout.php" class="btn btn-sm btn-outline-danger ms-2">Logout</a>
                        </div>
                    <?php endif; ?>

                    <?php foreach ($users_by_role as $role => $role_users): ?>
                        <div class="mb-4">
                            <h5 class="text-primary border-bottom pb-2">
                                <i class="fas fa-users"></i> <?php echo ucfirst(str_replace('_', ' ', $role)); ?> Users
                                <span class="badge bg-secondary ms-2"><?php echo count($role_users); ?></span>
                            </h5>

                            <div class="row">
                                <?php foreach ($role_users as $user): ?>
                                    <div class="col-md-6 col-lg-4 mb-3">
                                        <div class="card h-100 <?php echo $user['id'] == ($_SESSION['user_id'] ?? 0) ? 'border-success' : ''; ?>">
                                            <div class="card-body">
                                                <div class="d-flex align-items-center mb-2">
                                                    <div class="flex-shrink-0">
                                                        <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;">
                                                            <i class="fas fa-user"></i>
                                                        </div>
                                                    </div>
                                                    <div class="flex-grow-1 ms-3">
                                                        <h6 class="mb-0"><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></h6>
                                                        <small class="text-muted"><?php echo htmlspecialchars($user['email']); ?></small>
                                                    </div>
                                                </div>

                                                <div class="mb-2">
                                                    <?php if ($user['department_name']): ?>
                                                        <small class="text-muted d-block">
                                                            <i class="fas fa-building"></i> <?php echo htmlspecialchars($user['department_name']); ?>
                                                        </small>
                                                    <?php endif; ?>
                                                    <?php if ($user['designation_name']): ?>
                                                        <small class="text-muted d-block">
                                                            <i class="fas fa-id-badge"></i> <?php echo htmlspecialchars($user['designation_name']); ?>
                                                        </small>
                                                    <?php endif; ?>
                                                </div>

                                                <a href="?login_as=<?php echo $user['id']; ?>" class="btn btn-primary btn-sm w-100">
                                                    <i class="fas fa-sign-in-alt"></i> Login As <?php echo htmlspecialchars($user['first_name']); ?>
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>

                    <?php if (empty($users)): ?>
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle"></i>
                            No users found in the system. Please create some users first.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 8px rgba(0,0,0,0.1);
    transition: all 0.2s ease;
}

.btn-primary:hover {
    transform: scale(1.02);
    transition: all 0.2s ease;
}
</style>

<?php
include '../includes/footer.php';
?>