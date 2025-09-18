<?php
session_start();
require_once '../includes/db.php';
require_once '../includes/functions.php';

$settings = getAppSettings($pdo);
$basePath = getBasePath($pdo);

// Handle form submission BEFORE any output
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $first_name = $_POST['first_name'];
    $last_name = $_POST['last_name'];
    $name = $_POST['name'] ?: trim($first_name . ' ' . $last_name); // Use provided name or combine first/last
    $email = $_POST['email'];
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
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

    $stmt = $pdo->prepare("INSERT INTO users (first_name, last_name, name, email, password, role, department_id, designation_id, phone, address, education, emergency_contact, pan, aadhaar, date_of_joining, salary, start_time, end_time, per_hour_cost, paid_leaves, manager_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    if ($stmt->execute([$first_name, $last_name, $name, $email, $password, $role, $department_id, $designation_id, $phone, $address, $education, $emergency_contact, $pan, $aadhaar, $date_of_joining, $salary, $start_time, $end_time, $per_hour_cost, $paid_leaves, $manager_id])) {
        $user_id = $pdo->lastInsertId();

        // Assign team leader if specified
        if ($team_leader_id) {
            // First, find or create a team for this team leader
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
            $teamUserStmt->execute([$user_id, $team_id]);
        }

        // Assign to additional teams if specified
        foreach ($team_ids as $team_id) {
            $teamUserStmt = $pdo->prepare("INSERT IGNORE INTO user_teams (user_id, team_id) VALUES (?, ?)");
            $teamUserStmt->execute([$user_id, $team_id]);
        }

        header('Location: login.php');
        exit;
    } else {
        $error = "Registration failed";
    }
}

// Get managers for dropdown
$managers = $pdo->query("SELECT id, name FROM users WHERE role IN ('admin', 'manager') ORDER BY name")->fetchAll();

// Get team leaders for dropdown
$team_leaders = $pdo->query("SELECT id, name FROM users WHERE role = 'team_leader' ORDER BY name")->fetchAll();

// Get all teams for multi-select
$teams = $pdo->query("SELECT t.id, t.name, u.name as leader_name FROM teams t LEFT JOIN users u ON t.leader_id = u.id ORDER BY t.name")->fetchAll();

include '../includes/header.php';
?>

<div class="container mt-4">
    <div class="row justify-content-center">
        <div class="col-md-10">
            <div class="card">
                <div class="card-header">
                    <h3><i class="fas fa-user-plus"></i> Register New User</h3>
                </div>
                <div class="card-body">
                    <?php if (isset($error)) echo "<div class='alert alert-danger'>$error</div>"; ?>
                    <form method="post">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="first_name" class="form-label">First Name</label>
                                    <input type="text" class="form-control" id="first_name" name="first_name" required>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="last_name" class="form-label">Last Name</label>
                                    <input type="text" class="form-control" id="last_name" name="last_name" required>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label for="name" class="form-label">Display Name (Optional)</label>
                                <input type="text" class="form-control" id="name" name="name" placeholder="Leave blank to use First Name + Last Name">
                                <small class="form-text text-muted">This will be used as the display name throughout the system</small>
                            </div>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="email" class="form-label">Email</label>
                                    <input type="email" class="form-control" id="email" name="email" required>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="phone" class="form-label">Phone</label>
                                    <input type="text" class="form-control" id="phone" name="phone">
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="password" class="form-label">Password</label>
                                    <input type="password" class="form-control" id="password" name="password" required>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="role" class="form-label">Role</label>
                                    <select class="form-control" id="role" name="role" required>
                                        <option value="admin">Admin</option>
                                        <option value="manager">Manager</option>
                                        <option value="team_leader">Team Leader</option>
                                        <option value="executive">Executive</option>
                                    </select>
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
                                            <option value="<?php echo $dept['id']; ?>"><?php echo $dept['name']; ?></option>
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
                                            <option value="<?php echo $desig['id']; ?>"><?php echo $desig['name']; ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="phone" class="form-label">Phone</label>
                                    <input type="text" class="form-control" id="phone" name="phone">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="emergency_contact" class="form-label">Emergency Contact</label>
                                    <input type="text" class="form-control" id="emergency_contact" name="emergency_contact">
                                </div>
                            </div>
                            <div class="mb-3">
                                <label for="address" class="form-label">Address</label>
                                <textarea class="form-control" id="address" name="address" rows="3"></textarea>
                            </div>
                            <div class="mb-3">
                                <label for="education" class="form-label">Education</label>
                                <textarea class="form-control" id="education" name="education" rows="2"></textarea>
                            </div>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="pan" class="form-label">PAN Number</label>
                                    <input type="text" class="form-control" id="pan" name="pan">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="aadhaar" class="form-label">Aadhaar Number</label>
                                    <input type="text" class="form-control" id="aadhaar" name="aadhaar">
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="date_of_joining" class="form-label">Date of Joining</label>
                                    <input type="date" class="form-control" id="date_of_joining" name="date_of_joining">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="salary" class="form-label">Salary</label>
                                    <input type="number" step="0.01" class="form-control" id="salary" name="salary">
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="start_time" class="form-label">Start Time</label>
                                    <input type="time" class="form-control" id="start_time" name="start_time">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="end_time" class="form-label">End Time</label>
                                    <input type="time" class="form-control" id="end_time" name="end_time">
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="per_hour_cost" class="form-label">Per Hour Cost</label>
                                    <input type="number" step="0.01" class="form-control" id="per_hour_cost" name="per_hour_cost">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="paid_leaves" class="form-label">Paid Leaves per Month</label>
                                    <input type="number" class="form-control" id="paid_leaves" name="paid_leaves">
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="manager_id" class="form-label">Manager</label>
                                    <select class="form-control" id="manager_id" name="manager_id">
                                        <option value="">Select Manager</option>
                                        <?php foreach ($managers as $manager): ?>
                                            <option value="<?php echo $manager['id']; ?>"><?php echo $manager['name']; ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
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
                                        <option value="<?php echo $team['id']; ?>">
                                            <?php echo $team['name']; ?> (Leader: <?php echo $team['leader_name'] ?: 'None'; ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <small class="form-text text-muted">Hold Ctrl/Cmd to select multiple teams</small>
                            </div>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-user-plus"></i> Register User
                            </button>
                        </form>
                        <div class="mt-3 text-center">
                            <p class="mb-0">Already have an account? <a href="<?php echo $basePath; ?>/pages/login.php">Login here</a></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

<?php
include '../includes/footer.php';
?>