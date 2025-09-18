<?php
session_start();
require_once '../includes/db.php';

// Check if admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header('Location: login.php');
    exit;
}

$id = $_GET['id'];
$user = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$user->execute([$id]);
$user = $user->fetch();

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $first_name = $_POST['first_name'];
    $last_name = $_POST['last_name'];
    $name = $_POST['name']; // Allow direct editing of name field
    $email = $_POST['email'];
    $role = $_POST['role'];
    $department_id = $_POST['department_id'] ?: null;
    $designation_id = $_POST['designation_id'] ?: null;
    $phone = $_POST['phone'];
    $address = $_POST['address'];
    $education = $_POST['education'];
    $emergency_contact = $_POST['emergency_contact'];
    $pan = $_POST['pan'];
    $aadhaar = $_POST['aadhaar'];
    $date_of_joining = $_POST['date_of_joining'];
    $salary = $_POST['salary'];
    $start_time = $_POST['start_time'];
    $end_time = $_POST['end_time'];
    $per_hour_cost = $_POST['per_hour_cost'];
    $paid_leaves = $_POST['paid_leaves'];
    $manager_id = $_POST['manager_id'] ?: null;
    $team_leader_id = $_POST['team_leader_id'] ?: null;
    $team_ids = isset($_POST['team_ids']) ? $_POST['team_ids'] : [];
    $is_on_probation = isset($_POST['is_on_probation']) ? 1 : 0;
    $probation_end_date = $_POST['probation_end_date'] ?: null;

    $stmt = $pdo->prepare("UPDATE users SET first_name=?, last_name=?, name=?, email=?, role=?, department_id=?, designation_id=?, phone=?, address=?, education=?, emergency_contact=?, pan=?, aadhaar=?, date_of_joining=?, salary=?, start_time=?, end_time=?, per_hour_cost=?, paid_leaves=?, manager_id=?, is_on_probation=?, probation_end_date=? WHERE id=?");
    $stmt->execute([$first_name, $last_name, $name, $email, $role, $department_id, $designation_id, $phone, $address, $education, $emergency_contact, $pan, $aadhaar, $date_of_joining, $salary, $start_time, $end_time, $per_hour_cost, $paid_leaves, $manager_id, $is_on_probation, $probation_end_date, $id]);

    // Update team assignments
    // First, remove existing team assignments
    $pdo->prepare("DELETE FROM user_teams WHERE user_id = ?")->execute([$id]);

    // Assign team leader if specified
    if ($team_leader_id) {
        // Find or create a team for this team leader
        $teamCheck = $pdo->prepare("SELECT id FROM teams WHERE leader_id = ? LIMIT 1");
        $teamCheck->execute([$team_leader_id]);
        $team = $teamCheck->fetch();

        if (!$team) {
            // Create a new team for this team leader
            $teamStmt = $pdo->prepare("INSERT INTO teams (name, leader_id) VALUES (?, ?)");
            $teamStmt->execute(["Team of User {$team_leader_id}", $team_leader_id]);
            $team_id = $pdo->lastInsertId();
        } else {
            $team_id = $team['id'];
        }

        // Add user to the team
        $teamUserStmt = $pdo->prepare("INSERT INTO user_teams (user_id, team_id) VALUES (?, ?)");
        $teamUserStmt->execute([$id, $team_id]);
    }

    // Assign to additional teams if specified
    foreach ($team_ids as $team_id) {
        $teamUserStmt = $pdo->prepare("INSERT IGNORE INTO user_teams (user_id, team_id) VALUES (?, ?)");
        $teamUserStmt->execute([$id, $team_id]);
    }

    header('Location: users.php');
    exit;
}

// Get managers
$managers = $pdo->query("SELECT id, name FROM users WHERE role IN ('admin', 'manager') AND id != $id ORDER BY name")->fetchAll();

// Get team leaders
$team_leaders = $pdo->query("SELECT id, name FROM users WHERE role = 'team_leader' AND id != $id ORDER BY name")->fetchAll();

// Get all teams
$teams = $pdo->query("SELECT t.id, t.name, u.name as leader_name FROM teams t LEFT JOIN users u ON t.leader_id = u.id ORDER BY t.name")->fetchAll();

// Get current team assignments for this user
$current_teams = $pdo->prepare("SELECT team_id FROM user_teams WHERE user_id = ?");
$current_teams->execute([$id]);
$current_teams = $current_teams->fetchAll(PDO::FETCH_COLUMN);

include '../includes/header.php';
?>
<div class="container mt-4">
    <h2>Edit User</h2>
    <form method="post">
        <div class="row">
            <div class="col-md-6 mb-3">
                <label for="first_name" class="form-label">First Name</label>
                <input type="text" class="form-control" id="first_name" name="first_name" value="<?php echo $user['first_name']; ?>" required>
            </div>
            <div class="col-md-6 mb-3">
                <label for="last_name" class="form-label">Last Name</label>
                <input type="text" class="form-control" id="last_name" name="last_name" value="<?php echo $user['last_name']; ?>" required>
            </div>
        </div>
        <div class="mb-3">
            <label for="name" class="form-label">Full Name (Display Name)</label>
            <input type="text" class="form-control" id="name" name="name" value="<?php echo $user['name']; ?>" placeholder="This will be used as the display name">
            <small class="form-text text-muted">This field can be edited separately from first/last name</small>
        </div>
        <div class="row">
            <div class="col-md-6 mb-3">
                <label for="email" class="form-label">Email</label>
                <input type="email" class="form-control" id="email" name="email" value="<?php echo $user['email']; ?>" required>
            </div>
            <div class="col-md-6 mb-3">
                <label for="phone" class="form-label">Phone</label>
                <input type="text" class="form-control" id="phone" name="phone" value="<?php echo $user['phone']; ?>">
            </div>
        </div>
        <div class="row">
            <div class="col-md-6 mb-3">
                <label for="role" class="form-label">Role</label>
                <select class="form-control" id="role" name="role" required>
                    <option value="admin" <?php if ($user['role'] == 'admin') echo 'selected'; ?>>Admin</option>
                    <option value="manager" <?php if ($user['role'] == 'manager') echo 'selected'; ?>>Manager</option>
                    <option value="team_leader" <?php if ($user['role'] == 'team_leader') echo 'selected'; ?>>Team Leader</option>
                    <option value="executive" <?php if ($user['role'] == 'executive') echo 'selected'; ?>>Executive</option>
                </select>
            </div>
            <div class="col-md-6 mb-3">
                <label for="phone" class="form-label">Phone</label>
                <input type="text" class="form-control" id="phone" name="phone" value="<?php echo $user['phone']; ?>">
            </div>
        </div>
        <div class="row">
            <div class="col-md-6 mb-3">
                <label for="department_id" class="form-label">Department</label>
                <select class="form-control" id="department_id" name="department_id">
                    <option value="">Select Department</option>
                    <?php
                    $departments = $pdo->query("SELECT id, name FROM departments ORDER BY name")->fetchAll();
                    foreach ($departments as $dept): ?>
                        <option value="<?php echo $dept['id']; ?>" <?php if ($user['department_id'] == $dept['id']) echo 'selected'; ?>><?php echo $dept['name']; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-6 mb-3">
                <label for="designation_id" class="form-label">Designation</label>
                <select class="form-control" id="designation_id" name="designation_id">
                    <option value="">Select Designation</option>
                    <?php
                    $designations = $pdo->query("SELECT id, name FROM designations ORDER BY name")->fetchAll();
                    foreach ($designations as $desig): ?>
                        <option value="<?php echo $desig['id']; ?>" <?php if ($user['designation_id'] == $desig['id']) echo 'selected'; ?>><?php echo $desig['name']; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="mb-3">
            <label for="address" class="form-label">Address</label>
            <textarea class="form-control" id="address" name="address" rows="3"><?php echo $user['address']; ?></textarea>
        </div>
        <div class="mb-3">
            <label for="education" class="form-label">Education</label>
            <textarea class="form-control" id="education" name="education" rows="2"><?php echo $user['education']; ?></textarea>
        </div>
        <div class="row">
            <div class="col-md-6 mb-3">
                <label for="emergency_contact" class="form-label">Emergency Contact</label>
                <input type="text" class="form-control" id="emergency_contact" name="emergency_contact" value="<?php echo $user['emergency_contact']; ?>">
            </div>
            <div class="col-md-6 mb-3">
                <label for="pan" class="form-label">PAN Number</label>
                <input type="text" class="form-control" id="pan" name="pan" value="<?php echo $user['pan']; ?>">
            </div>
        </div>
        <div class="row">
            <div class="col-md-6 mb-3">
                <label for="aadhaar" class="form-label">Aadhaar Number</label>
                <input type="text" class="form-control" id="aadhaar" name="aadhaar" value="<?php echo $user['aadhaar']; ?>">
            </div>
            <div class="col-md-6 mb-3">
                <label for="date_of_joining" class="form-label">Date of Joining</label>
                <input type="date" class="form-control" id="date_of_joining" name="date_of_joining" value="<?php echo $user['date_of_joining']; ?>">
            </div>
        </div>
        <div class="row">
            <div class="col-md-6 mb-3">
                <label for="salary" class="form-label">Salary</label>
                <input type="number" step="0.01" class="form-control" id="salary" name="salary" value="<?php echo $user['salary']; ?>">
            </div>
            <div class="col-md-6 mb-3">
                <label for="start_time" class="form-label">Start Time</label>
                <input type="time" class="form-control" id="start_time" name="start_time" value="<?php echo $user['start_time']; ?>">
            </div>
        </div>
        <div class="row">
            <div class="col-md-6 mb-3">
                <label for="end_time" class="form-label">End Time</label>
                <input type="time" class="form-control" id="end_time" name="end_time" value="<?php echo $user['end_time']; ?>">
            </div>
            <div class="col-md-6 mb-3">
                <label for="per_hour_cost" class="form-label">Per Hour Cost</label>
                <input type="number" step="0.01" class="form-control" id="per_hour_cost" name="per_hour_cost" value="<?php echo $user['per_hour_cost']; ?>">
            </div>
        </div>
        <div class="row">
            <div class="col-md-6 mb-3">
                <label for="paid_leaves" class="form-label">Paid Leaves per Month</label>
                <input type="number" class="form-control" id="paid_leaves" name="paid_leaves" value="<?php echo $user['paid_leaves']; ?>">
            </div>
            <div class="col-md-6 mb-3">
                <label for="manager_id" class="form-label">Manager</label>
                <select class="form-control" id="manager_id" name="manager_id">
                    <option value="">Select Manager</option>
                    <?php foreach ($managers as $manager): ?>
                        <option value="<?php echo $manager['id']; ?>" <?php if ($user['manager_id'] == $manager['id']) echo 'selected'; ?>><?php echo $manager['name']; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="row">
            <div class="col-md-6 mb-3">
                <label for="team_leader_id" class="form-label">Team Leader</label>
                <select class="form-control" id="team_leader_id" name="team_leader_id">
                    <option value="">Select Team Leader</option>
                    <?php foreach ($team_leaders as $leader): ?>
                        <option value="<?php echo $leader['id']; ?>"><?php echo $leader['name']; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="mb-3">
            <label for="team_ids" class="form-label">Additional Teams</label>
            <select class="form-control" id="team_ids" name="team_ids[]" multiple>
                <?php foreach ($teams as $team): ?>
                    <option value="<?php echo $team['id']; ?>" <?php echo in_array($team['id'], $current_teams) ? 'selected' : ''; ?>>
                        <?php echo $team['name']; ?> (Leader: <?php echo $team['leader_name'] ?: 'None'; ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            <small class="form-text text-muted">Hold Ctrl/Cmd to select multiple teams</small>
        </div>

        <!-- Probation Information -->
        <h5 class="mt-4 mb-3">Probation Status</h5>
        <div class="row">
            <div class="col-md-6 mb-3">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="is_on_probation" name="is_on_probation" value="1" <?php echo ($user['is_on_probation'] ?? 1) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="is_on_probation">
                        Currently on Probation
                    </label>
                </div>
                <small class="form-text text-muted">Employees on probation do not earn paid leave</small>
            </div>
            <div class="col-md-6 mb-3">
                <label for="probation_end_date" class="form-label">Probation End Date</label>
                <input type="date" class="form-control" id="probation_end_date" name="probation_end_date" value="<?php echo $user['probation_end_date'] ?? ''; ?>">
                <small class="form-text text-muted">Leave this empty if probation end date is not set</small>
            </div>
        </div>
        <button type="submit" class="btn btn-primary">Update User</button>
        <a href="users.php" class="btn btn-secondary">Cancel</a>
    </form>
</div>
<?php
include '../includes/footer.php';
?>