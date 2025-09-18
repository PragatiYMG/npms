<?php
session_start();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];
$settings = getAppSettings($pdo);

// Create combined date-time format from settings
$dateFormat = $settings['date_format'] ?? 'Y-m-d';
$timeFormat = $settings['time_format'] ?? 'H:i';
$combinedFormat = $dateFormat . ' ' . $timeFormat;

// Pagination settings
$itemsPerPage = 10;
$currentPage = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($currentPage - 1) * $itemsPerPage;0

// Search functionality
$searchTerm = isset($_GET['search']) ? trim($_GET['search']) : '';

// Handle task actions BEFORE any output
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        $action = $_POST['action'];

        if ($action == 'start_task') {
            $task_id = $_POST['task_id'];

            // Check if user is currently on a break
            $active_break_check = $pdo->prepare("
                SELECT punch_type FROM punches
                WHERE user_id = ? AND punch_type IN ('morning_tea_start', 'lunch_start', 'evening_tea_start')
                AND DATE(timestamp) = CURDATE()
                AND NOT EXISTS (
                    SELECT 1 FROM punches p2
                    WHERE p2.user_id = punches.user_id
                    AND p2.punch_type = REPLACE(punches.punch_type, '_start', '_end')
                    AND p2.timestamp > punches.timestamp
                    AND DATE(p2.timestamp) = CURDATE()
                )
                ORDER BY timestamp DESC LIMIT 1
            ");
            $active_break_check->execute([$user_id]);
            $active_break = $active_break_check->fetch();

            if ($active_break) {
                $break_name = str_replace('_start', '', $active_break['punch_type']);
                $break_display_name = ucwords(str_replace('_', ' ', $break_name));
                $message = "You cannot start a task while you are on your {$break_display_name} break. Please end your break first.";
                $message_type = 'warning';
            } else {
                // Check if there's already a running task
                $running_check = $pdo->prepare("
                    SELECT t.id, t.name
                    FROM tasks t
                    JOIN task_time_entries tte ON t.id = tte.task_id
                    WHERE tte.user_id = ? AND tte.end_time IS NULL AND t.status = 'in_progress'
                    ORDER BY tte.start_time DESC LIMIT 1
                ");
            $running_check->execute([$user_id]);
            $running_task = $running_check->fetch();

            if ($running_task && $running_task['id'] != $task_id) {
                // There's another running task - check if user confirmed
                if (!isset($_POST['confirm_switch']) || $_POST['confirm_switch'] != 'yes') {
                    // Show confirmation message
                    $message = 'You have an active task: "' . $running_task['name'] . '". Starting this new task will pause the current one. <form method="post" style="display:inline;"><input type="hidden" name="action" value="start_task"><input type="hidden" name="task_id" value="' . $task_id . '"><input type="hidden" name="confirm_switch" value="yes"><button type="submit" class="btn btn-warning btn-sm">Proceed & Pause Current Task</button></form>';
                    $message_type = 'warning';
                } else {
                    // User confirmed - pause the current task and start the new one
                    $timezone = $settings['timezone'] ?? 'Asia/Kolkata';
                    $now = new DateTime('now', new DateTimeZone($timezone));
                    $local_now = $now->format('Y-m-d H:i:s');
                    $pause_stmt = $pdo->prepare("UPDATE task_time_entries SET end_time = ? WHERE user_id = ? AND end_time IS NULL");
                    $pause_stmt->execute([$local_now, $user_id]);

                    // Update paused task status
                    $pdo->prepare("UPDATE tasks SET status = 'paused' WHERE id = ?")->execute([$running_task['id']]);

                    // Start the new task with local time
                    $timezone = $settings['timezone'] ?? 'Asia/Kolkata';
                    $now = new DateTime('now', new DateTimeZone($timezone));
                    $local_now = $now->format('Y-m-d H:i:s');
                    $stmt = $pdo->prepare("INSERT INTO task_time_entries (task_id, user_id, start_time) VALUES (?, ?, ?)");
                    $stmt->execute([$task_id, $user_id, $local_now]);

                    // Update new task status to in_progress
                    $pdo->prepare("UPDATE tasks SET status = 'in_progress' WHERE id = ?")->execute([$task_id]);

                    // Punch task start
                    $ip_address = getUserIP();
                    $punch_stmt = $pdo->prepare("INSERT INTO punches (user_id, punch_type, timestamp, ip_address, reason) VALUES (?, ?, ?, ?, ?)");
                    $punch_stmt->execute([$user_id, 'task_start', date('Y-m-d H:i:s'), $ip_address, 'Task ID: ' . $task_id]);

                    $message = 'Previous task paused. New task started successfully!';
                    $message_type = 'success';
                }
            } else {
                // No running task or same task - start normally
                $timezone = $settings['timezone'] ?? 'Asia/Kolkata';
                $now = new DateTime('now', new DateTimeZone($timezone));
                $local_now = $now->format('Y-m-d H:i:s');
                $stmt = $pdo->prepare("INSERT INTO task_time_entries (task_id, user_id, start_time) VALUES (?, ?, ?)");
                $stmt->execute([$task_id, $user_id, $local_now]);

                // Update task status to in_progress
                $pdo->prepare("UPDATE tasks SET status = 'in_progress' WHERE id = ?")->execute([$task_id]);

                // Punch task start
                $ip_address = getUserIP();
                $punch_stmt = $pdo->prepare("INSERT INTO punches (user_id, punch_type, timestamp, ip_address, reason) VALUES (?, ?, ?, ?, ?)");
                $punch_stmt->execute([$user_id, 'task_start', date('Y-m-d H:i:s'), $ip_address, 'Task ID: ' . $task_id]);

                $message = 'Task started successfully!';
                $message_type = 'success';

                // Redirect to prevent form resubmission on refresh
                header('Location: tasks.php' . (!empty($_GET['search']) ? '?search=' . urlencode($_GET['search']) : ''));
                exit;
            }
            }
        } elseif ($action == 'stop_task') {
            $task_id = $_POST['task_id'];
            $description = $_POST['description'] ?? '';

            // Find the running time entry
            $stmt = $pdo->prepare("SELECT id, start_time FROM task_time_entries WHERE task_id = ? AND user_id = ? AND end_time IS NULL ORDER BY start_time DESC LIMIT 1");
            $stmt->execute([$task_id, $user_id]);
            $time_entry = $stmt->fetch();

            if ($time_entry) {
                // Use local timestamps for consistent calculation
                $start_time = strtotime($time_entry['start_time']);
                $end_time = time(); // Current time in local timezone
                $duration_seconds = $end_time - $start_time;
                $duration_minutes = max(0, round($duration_seconds / 60)); // Ensure non-negative


                // Update with local time
                $timezone = $settings['timezone'] ?? 'Asia/Kolkata';
                $now = new DateTime('now', new DateTimeZone($timezone));
                $local_now = $now->format('Y-m-d H:i:s');
                $update_stmt = $pdo->prepare("UPDATE task_time_entries SET end_time = ?, duration_minutes = ?, description = ? WHERE id = ?");
                $update_stmt->execute([$local_now, $duration_minutes, $description, $time_entry['id']]);

                // Update task actual hours (only for current user)
                $total_time = $pdo->prepare("SELECT SUM(duration_minutes) as total FROM task_time_entries WHERE task_id = ? AND user_id = ? AND duration_minutes > 0");
                $total_time->execute([$task_id, $user_id]);
                $total = $total_time->fetch();
                $actual_hours = $total && $total['total'] ? round($total['total'] / 60, 2) : 0;

                $pdo->prepare("UPDATE tasks SET actual_hours = ?, status = 'completed' WHERE id = ?")->execute([$actual_hours, $task_id]);

                // Punch task stop
                $ip_address = getUserIP();
                $punch_stmt = $pdo->prepare("INSERT INTO punches (user_id, punch_type, timestamp, ip_address, reason) VALUES (?, ?, ?, ?, ?)");
                $punch_stmt->execute([$user_id, 'task_end', date('Y-m-d H:i:s'), $ip_address, 'Task ID: ' . $task_id]);

                // Redirect to prevent form resubmission on refresh
                header('Location: tasks.php' . (!empty($_GET['search']) ? '?search=' . urlencode($_GET['search']) : ''));
                exit;
            }
        } elseif ($action == 'change_task_status') {
            $task_id = $_POST['task_id'];
            $new_status = $_POST['new_status'];

            // Update task status
            $pdo->prepare("UPDATE tasks SET status = ? WHERE id = ?")->execute([$new_status, $task_id]);

            $message = 'Task status updated successfully!';
            $message_type = 'success';

            // Redirect to refresh the page and show updated status
            header('Location: tasks.php' . (!empty($_GET['search']) ? '?search=' . urlencode($_GET['search']) : ''));
            exit;
        } elseif ($action == 'pause_task') {
            $task_id = $_POST['task_id'];

            // Find the running time entry and end it
            $stmt = $pdo->prepare("SELECT id FROM task_time_entries WHERE task_id = ? AND user_id = ? AND end_time IS NULL ORDER BY start_time DESC LIMIT 1");
            $stmt->execute([$task_id, $user_id]);
            $time_entry = $stmt->fetch();

            if ($time_entry) {
                // Update with local time
                $timezone = $settings['timezone'] ?? 'Asia/Kolkata';
                $now = new DateTime('now', new DateTimeZone($timezone));
                $local_now = $now->format('Y-m-d H:i:s');
                $pdo->prepare("UPDATE task_time_entries SET end_time = ? WHERE id = ?")->execute([$local_now, $time_entry['id']]);

                // Update task status to paused
                $update_stmt = $pdo->prepare("UPDATE tasks SET status = 'paused' WHERE id = ?");
                $update_result = $update_stmt->execute([$task_id]);

                if ($update_result) {
                    // Verify the update worked
                    $verify_stmt = $pdo->prepare("SELECT status FROM tasks WHERE id = ?");
                    $verify_stmt->execute([$task_id]);
                    $updated_task = $verify_stmt->fetch();

                    if ($updated_task && $updated_task['status'] == 'paused') {
                        $message = 'Task paused successfully! Status: ' . $updated_task['status'];
                        $message_type = 'success';
        
                        // Redirect to prevent form resubmission on refresh
                        header('Location: tasks.php' . (!empty($_GET['search']) ? '?search=' . urlencode($_GET['search']) : ''));
                        exit;
                    } else {
                        $message = 'Task status update verification failed. Current status: ' . ($updated_task['status'] ?? 'null');
                        $message_type = 'warning';
                    }
                } else {
                    $message = 'Failed to update task status. Database error.';
                    $message_type = 'danger';
                }
            } else {
                $message = 'No active time entry found for this task.';
                $message_type = 'warning';
            }
        
            // Redirect to refresh the page
            header('Location: tasks.php' . (!empty($_GET['search']) ? '?search=' . urlencode($_GET['search']) : ''));
            exit;
        } elseif ($action == 'reopen_task') {
            $task_id = $_POST['task_id'];
            $reason = $_POST['reason'];
            $comments = $_POST['comments'] ?? '';

            // Update task status to in_progress or reopened
            $pdo->prepare("UPDATE tasks SET status = 'reopened' WHERE id = ?")->execute([$task_id]);

            $message = 'Task reopened successfully!';
            $message_type = 'success';

            // Redirect to prevent form resubmission on refresh
            $redirect_url = 'tasks.php';
            if (!empty($_GET['search'])) {
                $redirect_url .= '?search=' . urlencode($_GET['search']);
            }
            if (!empty($_GET['page']) && $_GET['page'] > 1) {
                $redirect_url .= (!empty($_GET['search']) ? '&' : '?') . 'page=' . (int)$_GET['page'];
            }
            header('Location: ' . $redirect_url);
            exit;
        } elseif ($action == 'edit_time_entry') {
            // Only allow admins to edit time entries
            if ($user_role !== 'admin') {
                $message = 'Permission denied. Only administrators can edit time entries.';
                $message_type = 'danger';
            } else {
                $entry_id = $_POST['entry_id'];
                $start_time = $_POST['start_time'];
                $end_time = $_POST['end_time'] ?: null;

                // Update the time entry
                $update_stmt = $pdo->prepare("UPDATE task_time_entries SET start_time = ?, end_time = ? WHERE id = ?");
                $update_stmt->execute([$start_time, $end_time, $entry_id]);

                // Recalculate duration
                if ($end_time) {
                    $start = strtotime($start_time);
                    $end = strtotime($end_time);
                    $duration = round(($end - $start) / 60);
                    $pdo->prepare("UPDATE task_time_entries SET duration_minutes = ? WHERE id = ?")->execute([$duration, $entry_id]);
                } else {
                    $pdo->prepare("UPDATE task_time_entries SET duration_minutes = NULL WHERE id = ?")->execute([$entry_id]);
                }

                $message = 'Time entry updated successfully!';
                $message_type = 'success';
            }
        } elseif ($action == 'create_task') {

            $project_id = $_POST['project_id'] ?: null;
            $name = $_POST['name'];
            $description = $_POST['description'];
            $estimated_hours = $_POST['estimated_hours'];
            $due_datetime = !empty(trim($_POST['due_datetime'] ?? '')) ? date('Y-m-d H:i:s', strtotime($_POST['due_datetime'])) : null;
            $priority = $_POST['priority'];
            $status = trim($_POST['status'] ?? '');
            if (empty($status)) {
                $status = 'yet_to_start';
            }
            $assigned_to = isset($_POST['assigned_to']) && !empty($_POST['assigned_to']) ? $_POST['assigned_to'] : $user_id;


            // Validate assignment permissions
            $canAssign = false;
            if ($user_role == 'admin' || $user_role == 'manager') {
                $canAssign = true;
            } elseif ($user_role == 'team_leader') {
                if ($assigned_to == $user_id) {
                    $canAssign = true; // Can assign to themselves
                } else {
                    // Check if assigned_to is a team member or an executive
                    $userCheck = $pdo->prepare("SELECT role FROM users WHERE id = ?");
                    $userCheck->execute([$assigned_to]);
                    $targetUser = $userCheck->fetch();

                    if ($targetUser && $targetUser['role'] == 'executive') {
                        $canAssign = true; // Can assign to executives
                    } else {
                        // Check if assigned_to is a team member
                        $teamMemberCheck = $pdo->prepare("
                            SELECT COUNT(*) as count FROM user_teams ut
                            JOIN teams t ON ut.team_id = t.id
                            WHERE t.leader_id = ? AND ut.user_id = ?
                        ");
                        $teamMemberCheck->execute([$user_id, $assigned_to]);
                        $canAssign = $teamMemberCheck->fetch()['count'] > 0;
                    }
                }
            } elseif ($user_role == 'manager') {
                if ($assigned_to == $user_id) {
                    $canAssign = true; // Can assign to themselves
                } else {
                    // Check if assigned_to is a direct report or team member of a team leader they manage
                    $userCheck = $pdo->prepare("SELECT manager_id FROM users WHERE id = ?");
                    $userCheck->execute([$assigned_to]);
                    $targetUser = $userCheck->fetch();

                    if ($targetUser && $targetUser['manager_id'] == $user_id) {
                        $canAssign = true; // Can assign to direct reports
                    } else {
                        // Check if assigned_to is a team member of a team leader they manage
                        $teamMemberCheck = $pdo->prepare("
                            SELECT COUNT(*) as count FROM user_teams ut
                            JOIN teams t ON ut.team_id = t.id
                            JOIN users tl ON t.leader_id = tl.id
                            WHERE tl.manager_id = ? AND ut.user_id = ?
                        ");
                        $teamMemberCheck->execute([$user_id, $assigned_to]);
                        $canAssign = $teamMemberCheck->fetch()['count'] > 0;
                    }
                }
            } else {
                // Regular users can only assign to themselves
                $canAssign = ($assigned_to == $user_id);
            }

            if (!$canAssign) {
                $message = 'You do not have permission to assign tasks to this user.';
                $message_type = 'danger';
            } else {
                // Insert task with status
                $stmt = $pdo->prepare("INSERT INTO tasks (project_id, name, description, assigned_to, assigned_by, estimated_hours, due_date, priority, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $result = $stmt->execute([$project_id, $name, $description, $assigned_to, $user_id, $estimated_hours, $due_datetime, $priority, $status]);

                if ($result) {
                    $task_id = $pdo->lastInsertId();

                    // If task is assigned to a project, ensure the user is in project_assignments
                    if ($project_id && $assigned_to) {
                        // Check if user is already assigned to this project
                        $check_assignment = $pdo->prepare("SELECT id FROM project_assignments WHERE project_id = ? AND user_id = ?");
                        $check_assignment->execute([$project_id, $assigned_to]);
                        $existing_assignment = $check_assignment->fetch();

                        if (!$existing_assignment) {
                            // Add user to project assignments with default values
                            $add_assignment = $pdo->prepare("INSERT INTO project_assignments (project_id, user_id, allocated_hours, hourly_rate) VALUES (?, ?, 0, NULL)");
                            $add_assignment->execute([$project_id, $assigned_to]);
                        }
                    }
                }

                // Get the newly created task ID
                $task_id = $pdo->lastInsertId();

                // Punch the task creation time
                $ip_address = getUserIP();
                $punch_stmt = $pdo->prepare("INSERT INTO punches (user_id, punch_type, timestamp, ip_address, reason) VALUES (?, ?, ?, ?, ?)");
                $punch_stmt->execute([$user_id, 'task_created', date('Y-m-d H:i:s'), $ip_address, 'Task ID: ' . $task_id . ' - ' . $name]);

                $message = 'Task created successfully!';
                $message_type = 'success';

                // Redirect to prevent form resubmission on refresh
                header('Location: tasks.php' . (!empty($_GET['search']) ? '?search=' . urlencode($_GET['search']) : ''));
                exit;
            }
        }
    }

    // Only redirect if no message to display (for immediate feedback)
    if (!isset($message)) {
        header('Location: tasks.php');
        exit;
    }
}

include __DIR__ . '/../includes/header.php';

if (isset($message) && !empty($message)): ?>
    <div class="alert alert-<?php echo $message_type ?? 'info'; ?> alert-dismissible fade show" role="alert">
        <?php echo htmlspecialchars($message); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif;

// Build base query with search and pagination
$whereClause = "";
$params = [];

if ($user_role == 'admin' || $user_role == 'manager') {
    // Admins and managers can see all tasks
    // No WHERE clause needed
} elseif ($user_role == 'team_leader') {
    // Team leaders can see tasks assigned to themselves and their team members
    $whereClause = "WHERE (t.assigned_to = ? OR t.assigned_to IN (
        SELECT u.id FROM users u
        LEFT JOIN user_teams ut ON u.id = ut.user_id
        LEFT JOIN teams t2 ON ut.team_id = t2.id
        WHERE (t2.leader_id = ? OR u.role = 'executive' OR u.manager_id = ?)
    ))";
    $params[] = $user_id;
    $params[] = $user_id;
    $params[] = $user_id;
} else {
    // Regular users can only see their own tasks
    $whereClause = "WHERE t.assigned_to = ?";
    $params[] = $user_id;
}

if (!empty($searchTerm)) {
    $searchCondition = "(t.name LIKE ? OR t.description LIKE ? OR p.name LIKE ? OR u.name LIKE ?)";
    if (!empty($whereClause)) {
        $whereClause .= " AND " . $searchCondition;
    } else {
        $whereClause = "WHERE " . $searchCondition;
    }
    $searchParam = "%$searchTerm%";
    $params = array_merge($params, [$searchParam, $searchParam, $searchParam, $searchParam]);
}

// Get total count for pagination
$countQuery = "
    SELECT COUNT(*) as total
    FROM tasks t
    LEFT JOIN projects p ON t.project_id = p.id
    LEFT JOIN users u ON t.assigned_to = u.id
    LEFT JOIN users ab ON t.assigned_by = ab.id
    $whereClause
";
$countStmt = $pdo->prepare($countQuery);
$countStmt->execute($params);
$totalItems = $countStmt->fetch()['total'];
$totalPages = ceil($totalItems / $itemsPerPage);

// Get paginated tasks
$tasksQuery = "
    SELECT t.id, t.name, t.description, COALESCE(t.status, 'yet_to_start') as status, t.priority, t.estimated_hours, t.actual_hours, t.due_date, t.created_at, t.assigned_to,
           p.name as project_name, u.name as assigned_user_name, ab.name as assigned_by_name
    FROM tasks t
    LEFT JOIN projects p ON t.project_id = p.id
    LEFT JOIN users u ON t.assigned_to = u.id
    LEFT JOIN users ab ON t.assigned_by = ab.id
    $whereClause
    ORDER BY t.created_at DESC
    LIMIT $itemsPerPage OFFSET $offset
";

$tasksStmt = $pdo->prepare($tasksQuery);
$tasksStmt->execute($params);
$tasks = $tasksStmt->fetchAll();

// Get projects for task creation - All users only see projects they are assigned to
$projects = $pdo->prepare("
    SELECT DISTINCT p.id, p.name
    FROM projects p
    LEFT JOIN project_assignments pa ON p.id = pa.project_id
    LEFT JOIN tasks t ON p.id = t.project_id AND t.assigned_to = ?
    WHERE pa.user_id = ? OR t.assigned_to = ?
    ORDER BY p.name
");
$projects->execute([$user_id, $user_id, $user_id]);
$projects = $projects->fetchAll();

// Get users for assignment (admins, managers, and team leaders)
$users = [];
if ($user_role == 'admin' || $user_role == 'manager') {
    // Admins and managers can assign to all users
    $users = $pdo->query("SELECT id, name FROM users ORDER BY name")->fetchAll();
} elseif ($user_role == 'team_leader') {
    // Team leaders can assign to their team members, executives, and direct reports
    try {
        $users = $pdo->prepare("
            SELECT DISTINCT u.id, u.name, u.role
            FROM users u
            LEFT JOIN user_teams ut ON u.id = ut.user_id
            LEFT JOIN teams t ON ut.team_id = t.id
            WHERE (t.leader_id = ? OR u.role = 'executive' OR u.manager_id = ?)
            ORDER BY u.name
        ");
        $users->execute([$user_id, $user_id]);
        $users = $users->fetchAll();
    } catch (PDOException $e) {
        // Fallback if manager_id column doesn't exist
        $users = $pdo->prepare("
            SELECT DISTINCT u.id, u.name, u.role
            FROM users u
            LEFT JOIN user_teams ut ON u.id = ut.user_id
            LEFT JOIN teams t ON ut.team_id = t.id
            WHERE (t.leader_id = ? OR u.role = 'executive')
            ORDER BY u.name
        ");
        $users->execute([$user_id]);
        $users = $users->fetchAll();
    }
} elseif ($user_role == 'manager') {
    // Managers can assign to their direct reports and team members of team leaders they manage
    try {
        $users = $pdo->prepare("
            SELECT DISTINCT u.id, u.name, u.role
            FROM users u
            LEFT JOIN user_teams ut ON u.id = ut.user_id
            LEFT JOIN teams t ON ut.team_id = t.id
            LEFT JOIN users tl ON t.leader_id = tl.id
            WHERE (u.manager_id = ? OR tl.manager_id = ?)
            ORDER BY u.name
        ");
        $users->execute([$user_id, $user_id]);
        $users = $users->fetchAll();
    } catch (PDOException $e) {
        // Fallback if manager_id column doesn't exist
        $users = $pdo->prepare("
            SELECT DISTINCT u.id, u.name, u.role
            FROM users u
            LEFT JOIN user_teams ut ON u.id = ut.user_id
            LEFT JOIN teams t ON ut.team_id = t.id
            WHERE t.leader_id = ?
            ORDER BY u.name
        ");
        $users->execute([$user_id]);
        $users = $users->fetchAll();
    }
}

// Check for running tasks
$running_tasks = $pdo->prepare("
    SELECT t.id, t.name, tte.start_time
    FROM tasks t
    JOIN task_time_entries tte ON t.id = tte.task_id
    WHERE tte.user_id = ? AND tte.end_time IS NULL
");
$running_tasks->execute([$user_id]);
$running_tasks = $running_tasks->fetchAll();
?>

<div class="container mt-4">
    <!-- Page Header with Search and Add Button -->
    <div class="row mb-4">
        <div class="col-md-6">
            <h2 class="mb-0">Tasks & Time Sheet</h2>
        </div>
        <div class="col-md-6 d-flex justify-content-end align-items-center gap-2">
            <!-- Search Bar -->
            <div class="input-group" style="max-width: 300px;">
                <input type="text" class="form-control" id="taskSearch" placeholder="Search tasks..." aria-label="Search tasks">
                <button class="btn btn-outline-secondary" type="button" id="clearSearch">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <!-- Add Button -->
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createTaskModal">
                <i class="fas fa-plus"></i> Create Task
            </button>
        </div>
    </div>

    <?php if (!empty($running_tasks)): ?>
    <div class="alert alert-info mt-3">
        <h5><i class="fas fa-play-circle"></i> Active Tasks</h5>
        <?php foreach ($running_tasks as $running): ?>
            <div class="d-flex justify-content-between align-items-center mb-3 p-3 border rounded">
                <div>
                    <strong><?php echo ucfirst($running['name']); ?></strong>
                    <br><small class="text-muted">Started: <?php echo formatTime($running['start_time'], $pdo, $timeFormat); ?></small>
                </div>
                <div class="d-flex gap-2">
                    <!-- Pause Task -->
                    <form method="post" class="d-inline">
                        <input type="hidden" name="action" value="pause_task">
                        <input type="hidden" name="task_id" value="<?php echo $running['id']; ?>">
                        <button type="submit" class="btn btn-warning btn-sm">
                            <i class="fas fa-pause"></i> Pause
                        </button>
                    </form>

                    <!-- Complete Task -->
                    <form method="post" class="d-inline" onsubmit="return confirmComplete()">
                        <input type="hidden" name="action" value="stop_task">
                        <input type="hidden" name="task_id" value="<?php echo $running['id']; ?>">
                        <div class="input-group input-group-sm">
                            <input type="text" class="form-control" name="description" placeholder="Completion remark..." required>
                            <button type="submit" class="btn btn-success btn-sm">
                                <i class="fas fa-check"></i> Complete
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <script>
    function confirmComplete() {
        return confirm('Are you sure you want to mark this task as completed? This action cannot be easily undone.');
    }
    </script>
    <?php endif; ?>


    <div class="row mt-4">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h5>My Tasks</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Task</th>
                                    <th>Project</th>
                                    <th>Priority</th>
                                    <th>Status</th>
                                    <th>Assigned To</th>
                                    <th>Created By</th>
                                    <th>Estimated</th>
                                    <th>Actual</th>
                                    <th>Due Date</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($tasks as $task): ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo ucfirst($task['name']); ?></strong>
                                            <br><small class="text-muted"><?php echo ucfirst(substr($task['description'], 0, 50)); ?>...</small>
                                        </td>
                                        <td><?php echo ucfirst($task['project_name']) ?: 'Personal'; ?></td>
                                        <td>
                                            <span class="badge bg-<?php
                                                echo $task['priority'] == 'urgent' ? 'danger' :
                                                     ($task['priority'] == 'high' ? 'warning' :
                                                      ($task['priority'] == 'medium' ? 'info' : 'secondary'));
                                            ?>">
                                                <?php echo ucfirst($task['priority']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php
                                            $status_class = 'secondary'; // default
                                            $status_value = $task['status'] ?? '';
                                            $status_text = 'Unknown';


                                            if (empty($status_value) || $status_value == 'yet_to_start') {
                                                $status_class = 'light';
                                                $status_text = 'Yet To Start';
                                            } elseif ($status_value == 'not_set') {
                                                $status_class = 'secondary';
                                                $status_text = 'Not Set';
                                            } else {
                                                switch ($status_value) {
                                                    case 'completed':
                                                        $status_class = 'success';
                                                        $status_text = 'Completed';
                                                        break;
                                                    case 'in_progress':
                                                        $status_class = 'primary';
                                                        $status_text = 'In Progress';
                                                        break;
                                                    case 'on_hold':
                                                        $status_class = 'warning';
                                                        $status_text = 'On Hold';
                                                        break;
                                                    case 'paused':
                                                        $status_class = 'secondary';
                                                        $status_text = 'Paused';
                                                        break;
                                                    case 'reopened':
                                                        $status_class = 'info';
                                                        $status_text = 'Reopened';
                                                        break;
                                                    case 'yet_to_start':
                                                        $status_class = 'light';
                                                        $status_text = 'Yet To Start';
                                                        break;
                                                    case 'overdue':
                                                        $status_class = 'danger';
                                                        $status_text = 'Overdue';
                                                        break;
                                                    default:
                                                        $status_class = 'secondary';
                                                        $status_text = 'Unknown: ' . htmlspecialchars($status_value);
                                                        break;
                                                }
                                            }
                                            ?>
                                            <span class="badge bg-<?php echo $status_class; ?>">
                                                <?php echo $status_text; ?>
                                            </span>
                                        </td>
                                        <td><?php echo htmlspecialchars($task['assigned_user_name'] ?: 'Unassigned'); ?></td>
                                        <td><?php echo htmlspecialchars($task['assigned_by_name'] ?: 'Unknown'); ?></td>
                                        <td><?php echo $task['estimated_hours']; ?>h</td>
                                        <td><?php echo $task['actual_hours']; ?>h</td>
                                        <td><?php echo (!empty($task['due_date']) && $task['due_date'] != '0000-00-00 00:00:00') ? formatDateTime($task['due_date'], $pdo, $combinedFormat) : 'Not Set'; ?></td>
                                        <td>
                                            <?php
                                            $canManageTask = false;
                                            if ($user_role == 'admin' || $user_role == 'manager') {
                                                $canManageTask = true;
                                            } elseif ($user_role == 'team_leader') {
                                                // Check if the task is assigned to a team member or executive
                                                $userCheck = $pdo->prepare("SELECT role, manager_id FROM users WHERE id = ?");
                                                $userCheck->execute([$task['assigned_to']]);
                                                $targetUser = $userCheck->fetch();

                                                if ($targetUser && ($targetUser['role'] == 'executive' || $targetUser['manager_id'] == $user_id)) {
                                                    $canManageTask = true; // Can manage tasks assigned to executives
                                                } else {
                                                    // Check if the task is assigned to a team member
                                                    $teamMemberCheck = $pdo->prepare("
                                                        SELECT COUNT(*) as count FROM user_teams ut
                                                        JOIN teams t ON ut.team_id = t.id
                                                        WHERE t.leader_id = ? AND ut.user_id = ?
                                                    ");
                                                    $teamMemberCheck->execute([$user_id, $task['assigned_to']]);
                                                    $isTeamMember = $teamMemberCheck->fetch()['count'] > 0;
                                                    $canManageTask = ($task['assigned_to'] == $user_id) || $isTeamMember;
                                                }
                                            } elseif ($user_role == 'manager') {
                                                // Check if the task is assigned to a direct report or team member of a team leader they manage
                                                try {
                                                    $userCheck = $pdo->prepare("SELECT manager_id FROM users WHERE id = ?");
                                                    $userCheck->execute([$task['assigned_to']]);
                                                    $targetUser = $userCheck->fetch();

                                                    if ($targetUser && $targetUser['manager_id'] == $user_id) {
                                                        $canManageTask = true; // Can manage tasks assigned to direct reports
                                                    } else {
                                                        // Check if the task is assigned to a team member of a team leader they manage
                                                        $teamMemberCheck = $pdo->prepare("
                                                            SELECT COUNT(*) as count FROM user_teams ut
                                                            JOIN teams t ON ut.team_id = t.id
                                                            JOIN users tl ON t.leader_id = tl.id
                                                            WHERE tl.manager_id = ? AND ut.user_id = ?
                                                        ");
                                                        $teamMemberCheck->execute([$user_id, $task['assigned_to']]);
                                                        $isTeamMemberOfManagedLeader = $teamMemberCheck->fetch()['count'] > 0;
                                                        $canManageTask = ($task['assigned_to'] == $user_id) || $isTeamMemberOfManagedLeader;
                                                    }
                                                } catch (PDOException $e) {
                                                    // Fallback if manager_id column doesn't exist
                                                    $canManageTask = ($task['assigned_to'] == $user_id);
                                                }
                                            } else {
                                                $canManageTask = ($task['assigned_to'] == $user_id);
                                            }
                                            ?>

                                            <?php if ($canManageTask): ?>
                                                <?php
                                                $is_running = false;
                                                foreach ($running_tasks as $running) {
                                                    if ($running['id'] == $task['id']) {
                                                        $is_running = true;
                                                        break;
                                                    }
                                                }
                                                ?>
                                                <?php if (!$is_running && $task['status'] != 'completed' && $task['status'] != 'paused'): ?>
                                                    <form method="post" class="d-inline">
                                                        <input type="hidden" name="action" value="start_task">
                                                        <input type="hidden" name="task_id" value="<?php echo $task['id']; ?>">
                                                        <button type="submit" class="btn btn-success btn-sm">
                                                            <i class="fas fa-play"></i> Start
                                                        </button>
                                                    </form>
                                                <?php endif; ?>
                                                <?php if ($task['status'] == 'completed'): ?>
                                                    <button class="btn btn-warning btn-sm" onclick="showReopenModal(<?php echo $task['id']; ?>)">
                                                        <i class="fas fa-undo"></i> Reopen
                                                    </button>
                                                <?php endif; ?>
                                                <button class="btn btn-info btn-sm" onclick="viewTaskDetails(<?php echo $task['id']; ?>)">
                                                    <i class="fas fa-eye"></i> Details
                                                </button>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    
        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
        <div class="row mt-4">
            <div class="col-12">
                <nav aria-label="Tasks pagination">
                    <ul class="pagination justify-content-center">
                        <!-- Previous button -->
                        <li class="page-item <?php echo $currentPage <= 1 ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?page=<?php echo $currentPage - 1; ?><?php echo !empty($searchTerm) ? '&search=' . urlencode($searchTerm) : ''; ?>" aria-label="Previous">
                                <span aria-hidden="true">&laquo;</span>
                            </a>
                        </li>
    
                        <!-- Page numbers -->
                        <?php
                        $startPage = max(1, $currentPage - 2);
                        $endPage = min($totalPages, $currentPage + 2);
    
                        if ($startPage > 1) {
                            echo '<li class="page-item"><a class="page-link" href="?page=1' . (!empty($searchTerm) ? '&search=' . urlencode($searchTerm) : '') . '">1</a></li>';
                            if ($startPage > 2) {
                                echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                            }
                        }
    
                        for ($i = $startPage; $i <= $endPage; $i++) {
                            $activeClass = $i == $currentPage ? ' active' : '';
                            echo '<li class="page-item' . $activeClass . '">';
                            echo '<a class="page-link" href="?page=' . $i . (!empty($searchTerm) ? '&search=' . urlencode($searchTerm) : '') . '">' . $i . '</a>';
                            echo '</li>';
                        }
    
                        if ($endPage < $totalPages) {
                            if ($endPage < $totalPages - 1) {
                                echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                            }
                            echo '<li class="page-item"><a class="page-link" href="?page=' . $totalPages . (!empty($searchTerm) ? '&search=' . urlencode($searchTerm) : '') . '">' . $totalPages . '</a></li>';
                        }
                        ?>
    
                        <!-- Next button -->
                        <li class="page-item <?php echo $currentPage >= $totalPages ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?page=<?php echo $currentPage + 1; ?><?php echo !empty($searchTerm) ? '&search=' . urlencode($searchTerm) : ''; ?>" aria-label="Next">
                                <span aria-hidden="true">&raquo;</span>
                            </a>
                        </li>
                    </ul>
                </nav>
                <p class="text-center text-muted mt-2">
                    Showing <?php echo ($offset + 1) . ' to ' . min($offset + $itemsPerPage, $totalItems) . ' of ' . $totalItems; ?> tasks
                    <?php if (!empty($searchTerm)): ?>
                        (filtered by: "<?php echo htmlspecialchars($searchTerm); ?>")
                    <?php endif; ?>
                </p>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Create Task Modal -->
<div class="modal fade" id="createTaskModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Create New Task</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" id="createTaskForm">
                <input type="hidden" name="action" value="create_task">
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="task_name" class="form-label">Task Name *</label>
                            <input type="text" class="form-control" id="task_name" name="name" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="task_project" class="form-label">Project</label>
                            <select class="form-control" id="task_project" name="project_id">
                                <option value="">Personal Task</option>
                                <?php foreach ($projects as $project): ?>
                                    <option value="<?php echo $project['id']; ?>"><?php echo htmlspecialchars($project['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="task_description" class="form-label">Description</label>
                        <textarea class="form-control" id="task_description" name="description" rows="3"></textarea>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="task_estimated_hours" class="form-label">Estimated Hours</label>
                            <input type="number" step="0.5" class="form-control" id="task_estimated_hours" name="estimated_hours" value="0">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="task_due_datetime" class="form-label">Due Date & Time</label>
                            <input type="datetime-local" class="form-control" id="task_due_datetime" name="due_datetime">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label for="task_priority" class="form-label">Priority</label>
                            <select class="form-control" id="task_priority" name="priority">
                                <option value="low">Low</option>
                                <option value="medium" selected>Medium</option>
                                <option value="high">High</option>
                                <option value="urgent">Urgent</option>
                            </select>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label for="task_status" class="form-label">Status</label>
                            <select class="form-control" id="task_status" name="status">
                                <option value="yet_to_start" selected>Yet to Start</option>
                                <option value="in_progress">In Progress</option>
                                <option value="on_hold">On Hold</option>
                                <option value="paused">Paused</option>
                                <option value="completed">Completed</option>
                                <option value="reopened">Reopened</option>
                            </select>
                        </div>
                        <?php if (($user_role == 'admin' || $user_role == 'manager' || $user_role == 'team_leader') && !empty($users)): ?>
                        <div class="col-md-4 mb-3">
                            <label for="task_assigned_to" class="form-label">Assign To</label>
                            <select class="form-control" id="task_assigned_to" name="assigned_to">
                                <option value="<?php echo $user_id; ?>">Myself</option>
                                <?php foreach ($users as $user): ?>
                                    <option value="<?php echo $user['id']; ?>"><?php echo htmlspecialchars($user['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" onclick="resetTaskForm()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create Task</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Task Details Modal -->
<div class="modal fade" id="taskDetailsModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Task Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="taskDetailsContent">
                <!-- Content will be loaded here -->
            </div>
        </div>
    </div>
</div>

<script>
// Function to capitalize first letter of input fields
function capitalizeFirstLetter(input) {
    input.value = input.value.charAt(0).toUpperCase() + input.value.slice(1);
}

// Auto-capitalize on input for text fields
document.addEventListener('DOMContentLoaded', function() {
    // Capitalize task name and description on input
    const taskNameInput = document.getElementById('task_name');
    const taskDescInput = document.getElementById('task_description');

    if (taskNameInput) {
        taskNameInput.addEventListener('input', function() {
            capitalizeFirstLetter(this);
        });
    }

    if (taskDescInput) {
        taskDescInput.addEventListener('input', function() {
            capitalizeFirstLetter(this);
        });
    }
});

// Reset task form function
function resetTaskForm() {
    const form = document.getElementById('createTaskForm');
    if (form) {
        form.reset();
        // Reset status to default
        const statusSelect = document.getElementById('task_status');
        if (statusSelect) {
            statusSelect.value = 'yet_to_start';
        }
    }
}

function viewTaskDetails(taskId) {
    fetch(`get_task_details.php?id=${taskId}`)
        .then(response => {
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            if (data.error) {
                alert('Error: ' + data.error + (data.details ? '\n\nDetails: ' + data.details : ''));
                return;
            }

            let content = `
                <h6>${data.name.charAt(0).toUpperCase() + data.name.slice(1)}</h6>
                <p><strong>Description:</strong> ${data.description ? data.description.charAt(0).toUpperCase() + data.description.slice(1) : 'No description'}</p>
                <p><strong>Project:</strong> ${data.project_name ? data.project_name.charAt(0).toUpperCase() + data.project_name.slice(1) : 'Personal'}</p>
                <p><strong>Priority:</strong> ${data.priority}</p>
                <p><strong>Status:</strong> <span class="badge bg-${data.status === 'completed' ? 'success' : (data.status === 'reopened' ? 'warning' : 'secondary')}">${data.status.replace('_', ' ')}</span></p>
                <p><strong>Estimated Hours:</strong> ${data.estimated_hours}h</p>
                <p><strong>Actual Hours:</strong> ${data.actual_hours}h</p>
                <p><strong>Due Date:</strong> ${data.due_date_formatted || 'No due date'}</p>
                <p><strong>Assigned By:</strong> ${data.assigned_by_name}</p>
            `;

            // Add reopen button for completed tasks
            if (data.status === 'completed') {
                content += `
                    <div class="mt-3">
                        <button class="btn btn-warning btn-sm" onclick="showReopenModal(${taskId})">
                            <i class="fas fa-undo"></i> Reopen Task
                        </button>
                    </div>
                `;
            }

            if (data.time_entries && data.time_entries.length > 0) {
                content += '<h6 class="mt-3">Time Entries:</h6><ul class="list-group">';
                data.time_entries.forEach(entry => {
                    content += `
                        <li class="list-group-item">
                            ${data.user_role === 'admin' ? `
                            <form method="post" class="mb-2">
                                <input type="hidden" name="action" value="edit_time_entry">
                                <input type="hidden" name="entry_id" value="${entry.id}">
                                <div class="row g-2">
                                    <div class="col-md-5">
                                        <label class="form-label">Start Time</label>
                                        <input type="datetime-local" name="start_time" value="${entry.start_time}" class="form-control form-control-sm" required>
                                    </div>
                                    <div class="col-md-5">
                                        <label class="form-label">End Time</label>
                                        <input type="datetime-local" name="end_time" value="${entry.end_time || ''}" class="form-control form-control-sm">
                                    </div>
                                    <div class="col-md-2 d-flex align-items-end">
                                        <button type="submit" class="btn btn-primary btn-sm">Update</button>
                                    </div>
                                </div>
                            </form>
                            ` : ''}
                            <small>Duration: ${entry.duration_minutes > 0 ? entry.duration_minutes : 0} minutes</small>
                            ${entry.description ? '<br><small>' + entry.description + '</small>' : ''}
                        </li>
                    `;
                });
                content += '</ul>';
            }

            // Add task history
            if (data.task_history && data.task_history.length > 0) {
                content += '<h6 class="mt-3">Task History:</h6><ul class="list-group">';
                data.task_history.forEach(history => {
                    content += `
                        <li class="list-group-item">
                            <strong>${history.action_type.replace('_', ' ')}</strong> by ${history.changed_by_name}
                            <br><small>${history.old_status} → ${history.new_status}</small>
                            ${history.reason && history.reason !== 'other' ? `<br><small><em>${history.reason.replace('_', ' ')}</em></small>` : ''}
                            ${history.comments ? `<br><small>"${history.comments}"</small>` : ''}
                            <br><small class="text-muted">${history.created_at_formatted}</small>
                        </li>
                    `;
                });
                content += '</ul>';
            }

            document.getElementById('taskDetailsContent').innerHTML = content;
            new bootstrap.Modal(document.getElementById('taskDetailsModal')).show();
        })
        .catch(error => {
            console.error('Error fetching task details:', error);
            alert('Failed to load task details. Please try again.');
        });
}

function showReopenModal(taskId) {
    const modal = document.createElement('div');
    modal.className = 'modal fade';
    modal.id = 'reopenTaskModal';
    modal.innerHTML = `
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Reopen Task</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form id="reopenTaskForm">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="reopenSource" class="form-label">Reopen Source</label>
                            <select class="form-control" id="reopenSource" name="source" required>
                                <option value="">Select Source</option>
                                <option value="executive">Executive</option>
                                <option value="client">Client</option>
                            </select>
                        </div>
                        <div class="mb-3" id="reasonContainer" style="display: none;">
                            <label for="reopenReason" class="form-label">Reason for Reopening</label>
                            <select class="form-control" id="reopenReason" name="reason" required>
                                <option value="">Select Reason</option>
                            </select>
                        </div>
                        <div class="mb-3" id="timeContainer" style="display: none;">
                            <label for="reworkTime" class="form-label">Time Required for Rework (hours)</label>
                            <input type="number" step="0.5" min="0.5" class="form-control" id="reworkTime" name="rework_time" placeholder="Enter estimated hours for rework">
                        </div>
                        <div class="mb-3">
                            <label for="reopenComments" class="form-label">Comments</label>
                            <textarea class="form-control" id="reopenComments" name="comments" rows="3" placeholder="Please provide details about why this task needs to be reopened..."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-warning">Reopen Task</button>
                    </div>
                </form>
            </div>
        </div>
    `;

    document.body.appendChild(modal);
    const bsModal = new bootstrap.Modal(modal);
    bsModal.show();

    // Handle source selection change
    const sourceSelect = document.getElementById('reopenSource');
    const reasonContainer = document.getElementById('reasonContainer');
    const reasonSelect = document.getElementById('reopenReason');
    const timeContainer = document.getElementById('timeContainer');

    sourceSelect.addEventListener('change', function() {
        const selectedSource = this.value;
        reasonSelect.innerHTML = '<option value="">Select Reason</option>';

        if (selectedSource === 'executive') {
            reasonContainer.style.display = 'block';
            timeContainer.style.display = 'block';
            reasonSelect.innerHTML += `
                <option value="mistake_from_user_side">Mistake from User Side</option>
                <option value="rework_required">Rework Required</option>
                <option value="quality_issue">Quality Issue</option>
                <option value="scope_change">Scope Change</option>
                <option value="other">Other</option>
            `;
        } else if (selectedSource === 'client') {
            reasonContainer.style.display = 'block';
            timeContainer.style.display = 'block';
            reasonSelect.innerHTML += `
                <option value="change_update_from_client_side">Change/Update from Client Side</option>
                <option value="client_rejected">Client Rejected</option>
                <option value="scope_change">Scope Change</option>
                <option value="other">Other</option>
            `;
        } else {
            reasonContainer.style.display = 'none';
            timeContainer.style.display = 'none';
        }
    });

    // Handle form submission
    document.getElementById('reopenTaskForm').addEventListener('submit', function(e) {
        e.preventDefault();

        const formData = new FormData(this);
        formData.append('task_id', taskId);

        fetch('reopen_task.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert('Task reopened successfully!');
                bsModal.hide();
                modal.remove();
                // Refresh the page to show updated status
                location.reload();
            } else {
                alert('Error: ' + data.message);
            }
        })
        .catch(error => {
            alert('Error reopening task');
            console.error(error);
        });
    });

    // Remove modal from DOM when hidden
    modal.addEventListener('hidden.bs.modal', function() {
        modal.remove();
    });
}

// Search functionality - trigger on Enter key
const taskSearchInput = document.getElementById('taskSearch');
taskSearchInput.addEventListener('keydown', function(event) {
    if (event.key === 'Enter') {
        event.preventDefault();
        const searchTerm = this.value.trim();
        const url = new URL(window.location);

        if (searchTerm) {
            url.searchParams.set('search', searchTerm);
        } else {
            url.searchParams.delete('search');
        }

        // Reset to page 1 when searching
        url.searchParams.set('page', '1');

        window.location.href = url.toString();
    }
});

document.getElementById('clearSearch').addEventListener('click', function() {
    const url = new URL(window.location);
    url.searchParams.delete('search');
    url.searchParams.set('page', '1');
    window.location.href = url.toString();
});

// Set search input value from URL parameter
document.addEventListener('DOMContentLoaded', function() {
    const urlParams = new URLSearchParams(window.location.search);
    const searchParam = urlParams.get('search');
    if (searchParam) {
        document.getElementById('taskSearch').value = searchParam;
    }
});
</script>

<?php
include __DIR__ . '/../includes/footer.php';
?>