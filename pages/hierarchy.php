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

// Handle hierarchy updates
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    if ($action == 'update_manager' && isset($_POST['user_id']) && isset($_POST['manager_id'])) {
        $update_user_id = $_POST['user_id'];
        $new_manager_id = $_POST['manager_id'];

        // Validate hierarchy assignment
        $validation_errors = validateHierarchyAssignment($pdo, $update_user_id, $new_manager_id);

        if (!empty($validation_errors)) {
            $error = implode(" ", $validation_errors);
        } else {
            $stmt = $pdo->prepare("UPDATE users SET manager_id = ? WHERE id = ?");
            $stmt->execute([$new_manager_id ?: null, $update_user_id]);
            $success = "Manager assignment updated successfully.";
        }
    } elseif ($action == 'assign_department' && isset($_POST['user_id']) && isset($_POST['department_id'])) {
        $user_id = $_POST['user_id'];
        $department_id = $_POST['department_id'];
        $is_primary = isset($_POST['is_primary']) ? true : false;

        $result = assignUserToDepartment($pdo, $user_id, $department_id, $is_primary);
        if ($result === true) {
            $success = "Department assignment updated successfully.";
        } else {
            $error = $result;
        }
    } elseif ($action == 'remove_department' && isset($_POST['user_id']) && isset($_POST['department_id'])) {
        $user_id = $_POST['user_id'];
        $department_id = $_POST['department_id'];

        removeUserFromDepartment($pdo, $user_id, $department_id);
        $success = "Department assignment removed successfully.";
    } elseif ($action == 'assign_executive_to_leader' && isset($_POST['executive_id']) && isset($_POST['team_leader_id'])) {
        $executive_id = $_POST['executive_id'];
        $team_leader_id = $_POST['team_leader_id'];

        // Validate that the executive exists and is actually an executive
        $executive_check = $pdo->prepare("SELECT id, name, role FROM users WHERE id = ? AND role = 'executive'");
        $executive_check->execute([$executive_id]);
        $executive = $executive_check->fetch();

        if (!$executive) {
            $error = "Selected user is not an executive.";
        } else {
            // Validate that the team leader exists and is actually a team leader
            $leader_check = $pdo->prepare("SELECT id, name, role FROM users WHERE id = ? AND role = 'team_leader'");
            $leader_check->execute([$team_leader_id]);
            $leader = $leader_check->fetch();

            if (!$leader) {
                $error = "Selected user is not a team leader.";
            } else {
                // Update the executive's manager
                $stmt = $pdo->prepare("UPDATE users SET manager_id = ? WHERE id = ?");
                $stmt->execute([$team_leader_id, $executive_id]);
                $success = "Executive " . htmlspecialchars($executive['name']) . " has been assigned to Team Leader " . htmlspecialchars($leader['name']) . " successfully.";
            }
        }
    }
}

include '../includes/header.php';

// Function to build visual hierarchy tree
function buildHierarchyTree($users) {
    if (empty($users)) {
        return '<p class="text-muted">No users in this department.</p>';
    }

    // Group users by manager
    $user_map = [];
    $root_users = [];

    foreach ($users as $user) {
        $user_map[$user['id']] = $user;
        if (!$user['manager_id']) {
            $root_users[] = $user['id'];
        }
    }

    // Build tree structure
    $tree_html = '<div class="hierarchy-tree-container">';

    foreach ($root_users as $root_id) {
        $tree_html .= buildTreeNode($user_map, $root_id, $user_map[$root_id]['manager_id']);
    }

    $tree_html .= '</div>';

    return $tree_html;
}

function buildTreeNode($user_map, $user_id, $parent_id = null) {
    if (!isset($user_map[$user_id])) {
        return '';
    }

    $user = $user_map[$user_id];
    $role_colors = [
        'admin' => 'danger',
        'manager' => 'primary',
        'executive' => 'success',
        'team_leader' => 'warning',
        'executive' => 'info'
    ];

    $color = isset($role_colors[$user['role']]) ? $role_colors[$user['role']] : 'secondary';

    // Find direct reports
    $direct_reports = [];
    foreach ($user_map as $id => $u) {
        if ($u['manager_id'] == $user_id) {
            $direct_reports[] = $id;
        }
    }

    $has_children = !empty($direct_reports);
    $node_html = '
    <div class="tree-node">
        <div class="tree-card border-' . $color . '">
            <div class="card-body p-2">
                <div class="d-flex align-items-center">
                    <div class="bg-' . $color . ' text-white rounded-circle d-flex align-items-center justify-content-center me-2" style="width: 30px; height: 30px; font-size: 12px;">
                        ' . substr($user['first_name'], 0, 1) . substr($user['last_name'], 0, 1) . '
                    </div>
                    <div class="flex-grow-1">
                        <div class="fw-bold small">' . htmlspecialchars($user['first_name'] . ' ' . $user['last_name']) . '</div>
                        <div class="text-muted small">' . ucfirst($user['role']) . '</div>
                    </div>
                </div>
            </div>
        </div>';

    if ($has_children) {
        $node_html .= '<div class="tree-children">';
        foreach ($direct_reports as $child_id) {
            $node_html .= buildTreeNode($user_map, $child_id, $user_id);
        }
        $node_html .= '</div>';
    }

    $node_html .= '</div>';

    return $node_html;
}

// Use the enhanced validation function from functions.php

// Function to get organizational hierarchy
function getOrganizationalHierarchy($pdo) {
    $hierarchy = [];

    // Get all departments
    $departments = $pdo->query("SELECT * FROM departments ORDER BY name")->fetchAll();

    foreach ($departments as $dept) {
        $hierarchy[$dept['id']] = [
            'department' => $dept,
            'managers' => [],
            'executives' => [],
            'team_leaders' => [],
            'employees' => []
        ];

        // Get users in this department (using new many-to-many relationship)
        $users = getDepartmentUsers($pdo, $dept['id']);

        foreach ($users as $user) {
            switch ($user['role']) {
                case 'manager':
                    $hierarchy[$dept['id']]['managers'][] = $user;
                    break;
                case 'executive':
                    $hierarchy[$dept['id']]['executives'][] = $user;
                    break;
                case 'team_leader':
                    $hierarchy[$dept['id']]['team_leaders'][] = $user;
                    break;
                default:
                    $hierarchy[$dept['id']]['employees'][] = $user;
                    break;
            }
        }
    }

    return $hierarchy;
}

// Function to get direct reports
function getDirectReports($pdo, $manager_id) {
    $stmt = $pdo->prepare("
        SELECT u.*, d.name as department_name, des.name as designation_name
        FROM users u
        LEFT JOIN departments d ON u.department_id = d.id
        LEFT JOIN designations des ON u.designation_id = des.id
        WHERE u.manager_id = ?
        ORDER BY u.name
    ");
    $stmt->execute([$manager_id]);
    return $stmt->fetchAll();
}

// Function to get management chain
function getManagementChain($pdo, $user_id) {
    $chain = [];
    $current_id = $user_id;

    while ($current_id) {
        $stmt = $pdo->prepare("
            SELECT u.*, d.name as department_name, des.name as designation_name
            FROM users u
            LEFT JOIN departments d ON u.department_id = d.id
            LEFT JOIN designations des ON u.designation_id = des.id
            WHERE u.id = ?
        ");
        $stmt->execute([$current_id]);
        $user = $stmt->fetch();

        if ($user) {
            $chain[] = $user;
            $current_id = $user['manager_id'];
        } else {
            break;
        }
    }

    return array_reverse($chain);
}

$hierarchy = getOrganizationalHierarchy($pdo);

// Get all users for manager assignment dropdown
$all_users = $pdo->query("SELECT id, first_name, last_name, name, role FROM users ORDER BY name")->fetchAll();
?>

<div class="container mt-4">
    <div class="row mb-4">
        <div class="col-12">
            <h2><i class="fas fa-sitemap"></i> Organizational Hierarchy</h2>
            <p class="text-muted">Manage departments, managers, and reporting relationships</p>
        </div>
    </div>

    <?php if (isset($success)): ?>
        <div class="alert alert-success"><?php echo $success; ?></div>
    <?php endif; ?>

    <?php if (isset($error)): ?>
        <div class="alert alert-danger"><?php echo $error; ?></div>
    <?php endif; ?>

    <!-- Management Chain for Current User -->
    <?php if ($user_role != 'admin'): ?>
        <div class="card mb-4">
            <div class="card-header">
                <h5><i class="fas fa-users-cog"></i> Your Management Chain</h5>
            </div>
            <div class="card-body">
                <?php
                $chain = getManagementChain($pdo, $user_id);
                if (!empty($chain)):
                ?>
                    <div class="d-flex flex-wrap align-items-center">
                        <?php foreach ($chain as $index => $person): ?>
                            <div class="text-center mx-2">
                                <div class="bg-primary text-white rounded-circle d-inline-flex align-items-center justify-content-center" style="width: 50px; height: 50px;">
                                    <i class="fas fa-user"></i>
                                </div>
                                <div class="mt-2">
                                    <strong><?php echo htmlspecialchars($person['name']); ?></strong><br>
                                    <small class="text-muted"><?php echo ucfirst($person['role']); ?></small>
                                </div>
                            </div>
                            <?php if ($index < count($chain) - 1): ?>
                                <i class="fas fa-arrow-right text-muted mx-2 mt-3"></i>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="text-muted">No management chain found.</p>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- Direct Reports (if user is a manager) -->
    <?php
    $direct_reports = getDirectReports($pdo, $user_id);
    if (!empty($direct_reports)):
    ?>
        <div class="card mb-4">
            <div class="card-header">
                <h5><i class="fas fa-users"></i> Your Direct Reports</h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <?php foreach ($direct_reports as $report): ?>
                        <div class="col-md-4 mb-3">
                            <div class="card h-100">
                                <div class="card-body text-center">
                                    <div class="bg-info text-white rounded-circle d-inline-flex align-items-center justify-content-center mb-2" style="width: 40px; height: 40px;">
                                        <i class="fas fa-user"></i>
                                    </div>
                                    <h6><?php echo htmlspecialchars($report['name']); ?></h6>
                                    <p class="text-muted small mb-1"><?php echo ucfirst($report['role']); ?></p>
                                    <p class="text-muted small"><?php echo htmlspecialchars($report['department_name'] ?: 'No Department'); ?></p>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Organizational Structure by Department -->
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h5><i class="fas fa-building"></i> Department Structure</h5>
                </div>
                <div class="card-body">
                    <?php if (empty($hierarchy)): ?>
                        <p class="text-muted">No departments found. Please create departments first.</p>
                    <?php else: ?>
                        <div class="accordion" id="hierarchyAccordion">
                            <?php foreach ($hierarchy as $dept_id => $dept_data): ?>
                                <div class="accordion-item">
                                    <h2 class="accordion-header">
                                        <button class="accordion-button <?php echo $dept_id == array_key_first($hierarchy) ? '' : 'collapsed'; ?>" type="button" data-bs-toggle="collapse" data-bs-target="#dept<?php echo $dept_id; ?>">
                                            <i class="fas fa-building me-2"></i>
                                            <?php echo htmlspecialchars($dept_data['department']['name']); ?>
                                            <span class="badge bg-secondary ms-2">
                                                <?php echo count($dept_data['managers']) + count($dept_data['executives']) + count($dept_data['team_leaders']) + count($dept_data['employees']); ?> members
                                            </span>
                                        </button>
                                    </h2>
                                    <div id="dept<?php echo $dept_id; ?>" class="accordion-collapse collapse <?php echo $dept_id == array_key_first($hierarchy) ? 'show' : ''; ?>">
                                        <div class="accordion-body">
                                            <!-- Visual Hierarchy Tree -->
                                            <div class="hierarchy-tree mb-4">
                                                <?php
                                                $dept_hierarchy = getDepartmentHierarchy($pdo, $dept_id);
                                                echo buildHierarchyTree($dept_hierarchy);
                                                ?>
                                            </div>

                                            <!-- Department Managers -->
                                            <?php if (!empty($dept_data['managers'])): ?>
                                                <h6 class="text-primary"><i class="fas fa-crown"></i> Department Managers</h6>
                                                <div class="row mb-3">
                                                    <?php foreach ($dept_data['managers'] as $manager): ?>
                                                        <div class="col-md-6 mb-3">
                                                            <div class="card border-primary">
                                                                <div class="card-body">
                                                                    <div class="d-flex align-items-center">
                                                                        <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center me-3" style="width: 40px; height: 40px;">
                                                                            <i class="fas fa-user-tie"></i>
                                                                        </div>
                                                                        <div>
                                                                            <h6 class="mb-1"><?php echo htmlspecialchars($manager['name']); ?></h6>
                                                                            <p class="text-muted small mb-0">Manager</p>
                                                                            <?php
                                                                            $direct_reports = getDirectReports($pdo, $manager['id']);
                                                                            if (!empty($direct_reports)): ?>
                                                                                <small class="text-primary"><?php echo count($direct_reports); ?> direct reports</small>
                                                                            <?php endif; ?>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php endif; ?>

                                            <!-- Executives -->
                                            <?php if (!empty($dept_data['executives'])): ?>
                                                <h6 class="text-success"><i class="fas fa-user-graduate"></i> Executives</h6>
                                                <div class="row mb-3">
                                                    <?php foreach ($dept_data['executives'] as $executive): ?>
                                                        <div class="col-md-4 mb-3">
                                                            <div class="card border-success">
                                                                <div class="card-body">
                                                                    <div class="d-flex align-items-center">
                                                                        <div class="bg-success text-white rounded-circle d-flex align-items-center justify-content-center me-3" style="width: 35px; height: 35px;">
                                                                            <i class="fas fa-user-graduate"></i>
                                                                        </div>
                                                                        <div>
                                                                            <h6 class="mb-1"><?php echo htmlspecialchars($executive['name']); ?></h6>
                                                                            <p class="text-muted small mb-0">Executive</p>
                                                                            <?php if ($executive['manager_name']): ?>
                                                                                <small class="text-info">Reports to: <?php echo htmlspecialchars($executive['manager_name']); ?></small>
                                                                            <?php endif; ?>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php endif; ?>

                                            <!-- Team Leaders -->
                                            <?php if (!empty($dept_data['team_leaders'])): ?>
                                                <h6 class="text-warning"><i class="fas fa-users-cog"></i> Team Leaders</h6>
                                                <div class="row mb-3">
                                                    <?php foreach ($dept_data['team_leaders'] as $leader): ?>
                                                        <div class="col-md-4 mb-3">
                                                            <div class="card border-warning">
                                                                <div class="card-body">
                                                                    <div class="d-flex align-items-center">
                                                                        <div class="bg-warning text-white rounded-circle d-flex align-items-center justify-content-center me-3" style="width: 35px; height: 35px;">
                                                                            <i class="fas fa-users-cog"></i>
                                                                        </div>
                                                                        <div>
                                                                            <h6 class="mb-1"><?php echo htmlspecialchars($leader['name']); ?></h6>
                                                                            <p class="text-muted small mb-0">Team Leader</p>
                                                                            <?php if ($leader['manager_name']): ?>
                                                                                <small class="text-info">Reports to: <?php echo htmlspecialchars($leader['manager_name']); ?></small>
                                                                            <?php endif; ?>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php endif; ?>

                                            <!-- Regular Employees -->
                                            <?php if (!empty($dept_data['employees'])): ?>
                                                <h6 class="text-secondary"><i class="fas fa-users"></i> Team Members</h6>
                                                <div class="row">
                                                    <?php foreach ($dept_data['employees'] as $employee): ?>
                                                        <div class="col-md-3 mb-3">
                                                            <div class="card border-secondary">
                                                                <div class="card-body">
                                                                    <div class="d-flex align-items-center">
                                                                        <div class="bg-secondary text-white rounded-circle d-flex align-items-center justify-content-center me-3" style="width: 30px; height: 30px;">
                                                                            <i class="fas fa-user"></i>
                                                                        </div>
                                                                        <div>
                                                                            <h6 class="mb-1"><?php echo htmlspecialchars($employee['name']); ?></h6>
                                                                            <p class="text-muted small mb-0"><?php echo htmlspecialchars($employee['designation_name'] ?: 'Employee'); ?></p>
                                                                            <?php if ($employee['manager_name']): ?>
                                                                                <small class="text-info">Reports to: <?php echo htmlspecialchars($employee['manager_name']); ?></small>
                                                                            <?php endif; ?>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Manager Assignment (Admin Only) -->
    <?php if ($user_role == 'admin'): ?>
        <div class="row mt-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-user-cog"></i> Manage Reporting Relationships</h5>
                    </div>
                    <div class="card-body">
                        <form method="post" class="row g-3">
                            <input type="hidden" name="action" value="update_manager">

                            <div class="col-md-5">
                                <label for="user_id" class="form-label">Employee</label>
                                <select class="form-select" id="user_id" name="user_id" required>
                                    <option value="">Select Employee</option>
                                    <?php foreach ($all_users as $user): ?>
                                        <option value="<?php echo $user['id']; ?>"><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?> (<?php echo ucfirst($user['role']); ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-5">
                                <label for="manager_id" class="form-label">Reports To</label>
                                <select class="form-select" id="manager_id" name="manager_id">
                                    <option value="">No Manager (Top Level)</option>
                                    <?php foreach ($all_users as $user): ?>
                                        <option value="<?php echo $user['id']; ?>"><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?> (<?php echo ucfirst($user['role']); ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-2 d-flex align-items-end">
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="fas fa-save"></i> Update
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Assign Executives to Team Leaders (Admin Only) -->
        <div class="row mt-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-user-plus"></i> Assign Executives to Team Leaders</h5>
                        <small class="text-muted">Quick assignment tool for executives to team leaders</small>
                    </div>
                    <div class="card-body">
                        <form method="post" class="row g-3">
                            <input type="hidden" name="action" value="assign_executive_to_leader">

                            <div class="col-md-5">
                                <label for="executive_id" class="form-label">Select Executive</label>
                                <select class="form-select" id="executive_id" name="executive_id" required>
                                    <option value="">Choose Executive</option>
                                    <?php
                                    $executives = $pdo->query("SELECT id, first_name, last_name, name FROM users WHERE role = 'executive' ORDER BY name")->fetchAll();
                                    foreach ($executives as $executive):
                                    ?>
                                        <option value="<?php echo $executive['id']; ?>">
                                            <?php echo htmlspecialchars($executive['first_name'] . ' ' . $executive['last_name']); ?>
                                            <?php
                                            // Show current team leader if assigned
                                            $current_leader = $pdo->prepare("
                                                SELECT tl.first_name, tl.last_name
                                                FROM users u
                                                JOIN users tl ON u.manager_id = tl.id
                                                WHERE u.id = ? AND tl.role = 'team_leader'
                                            ");
                                            $current_leader->execute([$executive['id']]);
                                            $leader = $current_leader->fetch();
                                            if ($leader) {
                                                echo ' (Currently: ' . htmlspecialchars($leader['first_name'] . ' ' . $leader['last_name']) . ')';
                                            }
                                            ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-5">
                                <label for="team_leader_id" class="form-label">Assign to Team Leader</label>
                                <select class="form-select" id="team_leader_id" name="team_leader_id" required>
                                    <option value="">Choose Team Leader</option>
                                    <?php
                                    $team_leaders = $pdo->query("SELECT id, first_name, last_name, name FROM users WHERE role = 'team_leader' ORDER BY name")->fetchAll();
                                    foreach ($team_leaders as $leader):
                                    ?>
                                        <option value="<?php echo $leader['id']; ?>">
                                            <?php echo htmlspecialchars($leader['first_name'] . ' ' . $leader['last_name']); ?>
                                            <?php
                                            // Show number of executives currently assigned
                                            $exec_count = $pdo->prepare("SELECT COUNT(*) as count FROM users WHERE manager_id = ? AND role = 'executive'");
                                            $exec_count->execute([$leader['id']]);
                                            $count = $exec_count->fetch()['count'];
                                            if ($count > 0) {
                                                echo ' (' . $count . ' executive' . ($count > 1 ? 's' : '') . ')';
                                            }
                                            ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-2 d-flex align-items-end">
                                <button type="submit" class="btn btn-success w-100">
                                    <i class="fas fa-user-plus"></i> Assign
                                </button>
                            </div>
                        </form>

                        <!-- Current Executive-Team Leader Assignments -->
                        <div class="mt-4">
                            <h6><i class="fas fa-list"></i> Current Executive Assignments</h6>
                            <div class="table-responsive">
                                <table class="table table-sm">
                                    <thead>
                                        <tr>
                                            <th>Executive</th>
                                            <th>Team Leader</th>
                                            <th>Department</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $exec_assignments = $pdo->query("
                                            SELECT
                                                e.id as executive_id,
                                                e.first_name as exec_first,
                                                e.last_name as exec_last,
                                                tl.id as leader_id,
                                                tl.first_name as leader_first,
                                                tl.last_name as leader_last,
                                                d.name as department_name
                                            FROM users e
                                            LEFT JOIN users tl ON e.manager_id = tl.id AND tl.role = 'team_leader'
                                            LEFT JOIN user_departments ud ON e.id = ud.user_id AND ud.is_primary = TRUE
                                            LEFT JOIN departments d ON ud.department_id = d.id
                                            WHERE e.role = 'executive'
                                            ORDER BY e.name
                                        ")->fetchAll();

                                        foreach ($exec_assignments as $assignment):
                                        ?>
                                            <tr>
                                                <td>
                                                    <strong><?php echo htmlspecialchars($assignment['exec_first'] . ' ' . $assignment['exec_last']); ?></strong>
                                                </td>
                                                <td>
                                                    <?php if ($assignment['leader_id']): ?>
                                                        <span class="badge bg-warning">
                                                            <i class="fas fa-users-cog"></i>
                                                            <?php echo htmlspecialchars($assignment['leader_first'] . ' ' . $assignment['leader_last']); ?>
                                                        </span>
                                                    <?php else: ?>
                                                        <span class="badge bg-secondary">Not Assigned</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?php echo htmlspecialchars($assignment['department_name'] ?: 'Not Assigned'); ?></td>
                                                <td>
                                                    <?php if ($assignment['leader_id']): ?>
                                                        <form method="post" class="d-inline">
                                                            <input type="hidden" name="action" value="update_manager">
                                                            <input type="hidden" name="user_id" value="<?php echo $assignment['executive_id']; ?>">
                                                            <input type="hidden" name="manager_id" value="">
                                                            <button type="submit" class="btn btn-outline-danger btn-sm"
                                                                    onclick="return confirm('Remove <?php echo htmlspecialchars($assignment['exec_first'] . ' ' . $assignment['exec_last']); ?> from Team Leader <?php echo htmlspecialchars($assignment['leader_first'] . ' ' . $assignment['leader_last']); ?>?')">
                                                                <i class="fas fa-times"></i> Remove
                                                            </button>
                                                        </form>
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
            </div>
        </div>

        <!-- Department Assignment (Admin Only) -->
        <div class="row mt-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-building"></i> Manage Department Assignments</h5>
                    </div>
                    <div class="card-body">
                        <!-- Department Assignment Form -->
                        <form method="post" class="row g-3 mb-4">
                            <input type="hidden" name="action" value="assign_department">

                            <div class="col-md-4">
                                <label for="assign_user_id" class="form-label">User</label>
                                <select class="form-select" id="assign_user_id" name="user_id" required>
                                    <option value="">Select User</option>
                                    <?php foreach ($all_users as $user): ?>
                                        <option value="<?php echo $user['id']; ?>"><?php echo htmlspecialchars($user['name']); ?> (<?php echo ucfirst($user['role']); ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-4">
                                <label for="assign_department_id" class="form-label">Department</label>
                                <select class="form-select" id="assign_department_id" name="department_id" required>
                                    <option value="">Select Department</option>
                                    <?php
                                    $departments = $pdo->query("SELECT * FROM departments ORDER BY name")->fetchAll();
                                    foreach ($departments as $dept):
                                    ?>
                                        <option value="<?php echo $dept['id']; ?>"><?php echo htmlspecialchars($dept['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-2">
                                <label class="form-label">Primary Department</label>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="is_primary" name="is_primary">
                                    <label class="form-check-label" for="is_primary">
                                        Set as Primary
                                    </label>
                                </div>
                            </div>

                            <div class="col-md-2 d-flex align-items-end">
                                <button type="submit" class="btn btn-success w-100">
                                    <i class="fas fa-plus"></i> Assign
                                </button>
                            </div>
                        </form>

                        <!-- Current Department Assignments -->
                        <h6>Current Department Assignments</h6>
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>User</th>
                                        <th>Departments</th>
                                        <th>Primary</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $user_dept_assignments = $pdo->query("
                                        SELECT u.name as user_name, u.id as user_id, d.name as dept_name, d.id as dept_id, ud.is_primary
                                        FROM user_departments ud
                                        JOIN users u ON ud.user_id = u.id
                                        JOIN departments d ON ud.department_id = d.id
                                        ORDER BY u.name, ud.is_primary DESC
                                    ")->fetchAll();

                                    $grouped_assignments = [];
                                    foreach ($user_dept_assignments as $assignment) {
                                        $user_id = $assignment['user_id'];
                                        if (!isset($grouped_assignments[$user_id])) {
                                            $grouped_assignments[$user_id] = [
                                                'user_name' => $assignment['user_name'],
                                                'departments' => []
                                            ];
                                        }
                                        $grouped_assignments[$user_id]['departments'][] = $assignment;
                                    }

                                    foreach ($grouped_assignments as $user_id => $user_data):
                                    ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($user_data['user_name']); ?></td>
                                            <td>
                                                <?php
                                                $dept_names = [];
                                                $primary_dept = '';
                                                foreach ($user_data['departments'] as $dept) {
                                                    $dept_name = htmlspecialchars($dept['dept_name']);
                                                    if ($dept['is_primary']) {
                                                        $dept_name .= ' <span class="badge bg-primary">Primary</span>';
                                                        $primary_dept = $dept['dept_id'];
                                                    }
                                                    $dept_names[] = $dept_name;
                                                }
                                                echo implode(', ', $dept_names);
                                                ?>
                                            </td>
                                            <td>
                                                <?php
                                                foreach ($user_data['departments'] as $dept) {
                                                    if ($dept['is_primary']) {
                                                        echo htmlspecialchars($dept['dept_name']);
                                                        break;
                                                    }
                                                }
                                                ?>
                                            </td>
                                            <td>
                                                <div class="btn-group btn-group-sm">
                                                    <?php foreach ($user_data['departments'] as $dept): ?>
                                                        <form method="post" class="d-inline">
                                                            <input type="hidden" name="action" value="remove_department">
                                                            <input type="hidden" name="user_id" value="<?php echo $user_id; ?>">
                                                            <input type="hidden" name="department_id" value="<?php echo $dept['dept_id']; ?>">
                                                            <button type="submit" class="btn btn-outline-danger btn-sm"
                                                                    onclick="return confirm('Remove <?php echo htmlspecialchars($user_data['user_name']); ?> from <?php echo htmlspecialchars($dept['dept_name']); ?>?')">
                                                                <i class="fas fa-times"></i>
                                                            </button>
                                                        </form>
                                                    <?php endforeach; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<style>
.accordion-button:focus {
    box-shadow: none;
}

.card {
    transition: transform 0.2s;
}

.card:hover {
    transform: translateY(-2px);
}

/* Hierarchy Tree Styles */
.hierarchy-tree-container {
    display: flex;
    flex-direction: column;
    align-items: center;
    padding: 20px;
    background: #f8f9fa;
    border-radius: 10px;
    margin: 20px 0;
}

.tree-node {
    display: flex;
    flex-direction: column;
    align-items: center;
    position: relative;
}

.tree-card {
    background: white;
    border-radius: 8px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    margin: 10px 0;
    min-width: 200px;
    transition: transform 0.2s, box-shadow 0.2s;
}

.tree-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 8px rgba(0,0,0,0.15);
}

.tree-children {
    display: flex;
    justify-content: center;
    flex-wrap: wrap;
    position: relative;
}

.tree-children::before {
    content: '';
    position: absolute;
    top: -20px;
    left: 50%;
    width: 2px;
    height: 20px;
    background: #dee2e6;
    transform: translateX(-50%);
}

.tree-node:not(:last-child)::after {
    content: '';
    position: absolute;
    top: 40px;
    left: 50%;
    width: 100px;
    height: 2px;
    background: #dee2e6;
    z-index: -1;
}

.tree-node:nth-child(even)::after {
    left: calc(50% - 100px);
}

/* Responsive adjustments */
@media (max-width: 768px) {
    .tree-children {
        flex-direction: column;
    }

    .tree-node:not(:last-child)::after {
        width: 20px;
        height: 40px;
        left: 50%;
        top: 60px;
    }

    .tree-card {
        min-width: 150px;
    }
}
</style>

<?php
include '../includes/footer.php';
?>