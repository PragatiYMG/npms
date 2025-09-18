<?php
require_once 'db.php';
require_once 'functions.php';
$settings = getAppSettings($pdo);

// Set PHP timezone from database settings
if (isset($settings['timezone']) && !empty($settings['timezone'])) {
    date_default_timezone_set($settings['timezone']);
}

$appName = isset($settings['app_name']) ? $settings['app_name'] : 'NPMS';
$basePath = getBasePath($pdo);

// Get current user info if logged in
$currentUser = null;
if (isset($_SESSION['user_id'])) {
    $stmt = $pdo->prepare("SELECT first_name, last_name FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $currentUser = $stmt->fetch(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($appName); ?> - User Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="<?php echo $basePath; ?>/assets/css/style.css">
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary">
        <div class="container">
            <a class="navbar-brand" href="<?php echo $basePath; ?>/index.php"><?php echo htmlspecialchars($appName); ?></a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav me-auto">
                    <?php if (isset($_SESSION['user_id'])): ?>
                    <li class="nav-item"><a class="nav-link" href="<?php echo $basePath; ?>/index.php">Dashboard</a></li>
                    <?php endif; ?>
                    <?php if (isset($_SESSION['role']) && ($_SESSION['role'] == 'admin' || $_SESSION['role'] == 'manager')): ?>
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle" href="#" id="adminDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="fas fa-cog"></i> Admin
                            </a>
                            <ul class="dropdown-menu" aria-labelledby="adminDropdown">
                                <li><a class="dropdown-item" href="<?php echo $basePath; ?>/pages/users.php">
                                    <i class="fas fa-users"></i> Users
                                </a></li>
                                <li><a class="dropdown-item" href="<?php echo $basePath; ?>/pages/hierarchy.php">
                                    <i class="fas fa-sitemap"></i> Hierarchy
                                </a></li>
                                <li><a class="dropdown-item" href="<?php echo $basePath; ?>/pages/departments.php">
                                    <i class="fas fa-building"></i> Departments
                                </a></li>
                                <li><a class="dropdown-item" href="<?php echo $basePath; ?>/pages/designations.php">
                                    <i class="fas fa-id-badge"></i> Designations
                                </a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item" href="<?php echo $basePath; ?>/pages/clients.php">
                                    <i class="fas fa-handshake"></i> Clients
                                </a></li>
                                <li><a class="dropdown-item" href="<?php echo $basePath; ?>/pages/projects.php">
                                    <i class="fas fa-project-diagram"></i> Projects
                                </a></li>
                                <li><a class="dropdown-item" href="<?php echo $basePath; ?>/pages/project_assignments.php">
                                    <i class="fas fa-users-cog"></i> Project Assignments
                                </a></li>
                                <li><a class="dropdown-item" href="<?php echo $basePath; ?>/pages/project_status_master.php">
                                    <i class="fas fa-list-check"></i> Project Status Master
                                </a></li>
                                <li><a class="dropdown-item" href="<?php echo $basePath; ?>/pages/tasks.php">
                                    <i class="fas fa-tasks"></i> Tasks
                                </a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item" href="<?php echo $basePath; ?>/pages/backups.php">
                                    <i class="fas fa-database"></i> Backups
                                </a></li>
                                <li><a class="dropdown-item" href="<?php echo $basePath; ?>/pages/settings.php">
                                    <i class="fas fa-sliders-h"></i> Settings
                                </a></li>
                                <li><a class="dropdown-item" href="<?php echo $basePath; ?>/pages/punch_report.php">
                                    <i class="fas fa-chart-line"></i> Punch Reports
                                </a></li>
                                <li><a class="dropdown-item" href="<?php echo $basePath; ?>/pages/productivity_report.php">
                                    <i class="fas fa-chart-bar"></i> Productivity Report
                                </a></li>
                                <li><a class="dropdown-item" href="<?php echo $basePath; ?>/pages/timesheet_report.php">
                                    <i class="fas fa-calendar-check"></i> Timesheet Reports
                                </a></li>
                                <li><a class="dropdown-item" href="<?php echo $basePath; ?>/pages/leave_management.php">
                                    <i class="fas fa-user-clock"></i> Leave Management
                                </a></li>
                                <li><a class="dropdown-item" href="<?php echo $basePath; ?>/pages/ticket_management.php">
                                    <i class="fas fa-headset"></i> Support Tickets
                                </a></li>
                                <li><a class="dropdown-item" href="<?php echo $basePath; ?>/pages/test_tasks.php">
                                    <i class="fas fa-flask"></i> Test Tasks
                                </a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item" href="<?php echo $basePath; ?>/pages/test_login.php">
                                    <i class="fas fa-flask"></i> Test Login
                                </a></li>
                                <li><a class="dropdown-item" href="<?php echo $basePath; ?>/pages/test_punch.php">
                                    <i class="fas fa-clock"></i> Test Punch
                                </a></li>
                            </ul>
                        </li>
                    <?php endif; ?>
                    <?php if (isset($_SESSION['user_id'])): ?>
                    <li class="nav-item"><a class="nav-link" href="<?php echo $basePath; ?>/pages/punch.php">Punch</a></li>
                    <li class="nav-item"><a class="nav-link" href="<?php echo $basePath; ?>/pages/tasks.php">Tasks</a></li>
                    <li class="nav-item"><a class="nav-link" href="<?php echo $basePath; ?>/pages/my_projects.php">
                        <i class="fas fa-project-diagram"></i> Projects
                    </a></li>
                    <?php if (isset($_SESSION['role']) && $_SESSION['role'] == 'manager'): ?>
                    <li class="nav-item"><a class="nav-link" href="<?php echo $basePath; ?>/pages/ticket_management.php">
                        <i class="fas fa-headset"></i> Support Tickets
                    </a></li>
                    <?php endif; ?>
                    <?php endif; ?>
                </ul>
                <ul class="navbar-nav align-items-center">
                    <li class="nav-item d-flex align-items-center me-3">
                        <span class="text-light small">
                            <i class="fas fa-clock me-1"></i>
                            <span id="current-time"><?php echo date('H:i:s'); ?></span>
                        </span>
                    </li>
                    <?php if (isset($_SESSION['user_id']) && $currentUser): ?>
                        <li class="nav-item d-flex align-items-center me-3">
                            <span class="text-light small">
                                <i class="fas fa-hourglass-half me-1"></i>
                                <?php
                                $today_hours = calculateWorkHours($pdo, $_SESSION['user_id'], date('Y-m-d'));
                                echo round($today_hours, 2) . ' hrs today';
                                ?>
                            </span>
                        </li>
                    <?php endif; ?>
                    <?php if ($currentUser): ?>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle d-flex align-items-center" href="#" id="userDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <div class="user-avatar">
                                <?php
                                $firstName = $currentUser['first_name'];
                                $lastName = $currentUser['last_name'];
                                // Show first letter of first name + first letter of last name
                                echo htmlspecialchars(substr($firstName, 0, 1) . substr($lastName, 0, 1));
                                ?>
                            </div>
                            <span><?php echo htmlspecialchars($firstName); ?></span>
                        </a>
                        <ul class="dropdown-menu" aria-labelledby="userDropdown">
                            <li><h6 class="dropdown-header">
                                <?php echo htmlspecialchars($firstName . ' ' . $lastName); ?>
                            </h6></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="<?php echo $basePath; ?>/pages/profile.php">
                                <i class="fas fa-user me-2"></i>Profile
                            </a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="<?php echo $basePath; ?>/pages/leave_request.php">
                                <i class="fas fa-calendar-times me-2"></i>Leave Request
                            </a></li>
                            <li><a class="dropdown-item" href="<?php echo $basePath; ?>/pages/calendar.php">
                                <i class="fas fa-calendar-alt me-2"></i>Calendar
                            </a></li>
                            <li><a class="dropdown-item" href="<?php echo $basePath; ?>/pages/notepad.php">
                                <i class="fas fa-sticky-note me-2"></i>Notepad
                            </a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="<?php echo $basePath; ?>/pages/profile.php?tab=support">
                                <i class="fas fa-headset me-2"></i>Support Tickets
                            </a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="<?php echo $basePath; ?>/pages/logout.php">
                                <i class="fas fa-sign-out-alt me-2"></i>Logout
                            </a></li>
                        </ul>
                    </li>
                    <?php else: ?>
                    <li class="nav-item"><a class="nav-link" href="<?php echo $basePath; ?>/pages/login.php">Login</a></li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>
    <style>
    .user-avatar {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 32px;
        height: 32px;
        border-radius: 50%;
        background: rgba(255, 255, 255, 0.2);
        color: white;
        font-weight: bold;
        font-size: 14px;
        margin-right: 8px;
    }
    .navbar-nav .dropdown-toggle::after {
        margin-left: 0.5rem;
    }
    </style>
    <div class="container mt-4">