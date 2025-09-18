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

// Only admins and managers can access this page
if ($user_role != 'admin' && $user_role != 'manager') {
    header('Location: index.php');
    exit;
}

// Handle form submissions
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['add_status'])) {
        $status_name = trim($_POST['status_name']);
        $status_code = trim($_POST['status_code']);
        $description = trim($_POST['description']);
        $color = $_POST['color'];
        $is_active = isset($_POST['is_active']) ? 1 : 0;

        if (!empty($status_name) && !empty($status_code)) {
            // Check if status code already exists
            $check_stmt = $pdo->prepare("SELECT id FROM project_status_master WHERE status_code = ?");
            $check_stmt->execute([$status_code]);

            if (!$check_stmt->fetch()) {
                $stmt = $pdo->prepare("INSERT INTO project_status_master (status_name, status_code, description, color, is_active, created_by) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute([$status_name, $status_code, $description, $color, $is_active, $user_id]);
                $message = 'Project status added successfully!';
                $message_type = 'success';
            } else {
                $message = 'Status code already exists!';
                $message_type = 'danger';
            }
        } else {
            $message = 'Status name and code are required!';
            $message_type = 'danger';
        }
    } elseif (isset($_POST['update_status'])) {
        $status_id = $_POST['status_id'];
        $status_name = trim($_POST['status_name']);
        $status_code = trim($_POST['status_code']);
        $description = trim($_POST['description']);
        $color = $_POST['color'];
        $is_active = isset($_POST['is_active']) ? 1 : 0;

        if (!empty($status_name) && !empty($status_code)) {
            $stmt = $pdo->prepare("UPDATE project_status_master SET status_name = ?, status_code = ?, description = ?, color = ?, is_active = ? WHERE id = ?");
            $stmt->execute([$status_name, $status_code, $description, $color, $is_active, $status_id]);
            $message = 'Project status updated successfully!';
            $message_type = 'success';
        } else {
            $message = 'Status name and code are required!';
            $message_type = 'danger';
        }
    } elseif (isset($_POST['delete_status'])) {
        $status_id = $_POST['status_id'];

        // Check if status is being used
        $check_stmt = $pdo->prepare("SELECT COUNT(*) as count FROM projects WHERE status = (SELECT status_code FROM project_status_master WHERE id = ?)");
        $check_stmt->execute([$status_id]);
        $usage_count = $check_stmt->fetch()['count'];

        if ($usage_count == 0) {
            $stmt = $pdo->prepare("DELETE FROM project_status_master WHERE id = ?");
            $stmt->execute([$status_id]);
            $message = 'Project status deleted successfully!';
            $message_type = 'success';
        } else {
            $message = 'Cannot delete status that is currently assigned to projects!';
            $message_type = 'danger';
        }
    }
}

// Get all project statuses
$statuses = $pdo->query("SELECT * FROM project_status_master ORDER BY status_name")->fetchAll();

include '../includes/header.php';
?>

<div class="container mt-4">
    <div class="row">
        <div class="col-12">
            <h2>Project Status Master</h2>
            <p class="text-muted">Manage project status options for the system</p>

            <?php if ($message): ?>
                <div class="alert alert-<?php echo $message_type; ?>">
                    <?php echo $message; ?>
                </div>
            <?php endif; ?>

            <div class="row">
                <!-- Add New Status -->
                <div class="col-md-4">
                    <div class="card">
                        <div class="card-header">
                            <h5>Add New Status</h5>
                        </div>
                        <div class="card-body">
                            <form method="post">
                                <div class="mb-3">
                                    <label for="status_name" class="form-label">Status Name *</label>
                                    <input type="text" class="form-control" id="status_name" name="status_name" required>
                                </div>
                                <div class="mb-3">
                                    <label for="status_code" class="form-label">Status Code *</label>
                                    <input type="text" class="form-control" id="status_code" name="status_code" required>
                                    <small class="form-text text-muted">Unique code for the status</small>
                                </div>
                                <div class="mb-3">
                                    <label for="description" class="form-label">Description</label>
                                    <textarea class="form-control" id="description" name="description" rows="2"></textarea>
                                </div>
                                <div class="mb-3">
                                    <label for="color" class="form-label">Color</label>
                                    <select class="form-control" id="color" name="color">
                                        <option value="primary">Blue (Primary)</option>
                                        <option value="success">Green (Success)</option>
                                        <option value="warning">Orange (Warning)</option>
                                        <option value="danger">Red (Danger)</option>
                                        <option value="info">Light Blue (Info)</option>
                                        <option value="secondary">Grey (Secondary)</option>
                                        <option value="light">Light Grey</option>
                                        <option value="dark">Dark</option>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" id="is_active" name="is_active" checked>
                                        <label class="form-check-label" for="is_active">
                                            Active
                                        </label>
                                    </div>
                                </div>
                                <button type="submit" name="add_status" class="btn btn-primary">
                                    <i class="fas fa-plus"></i> Add Status
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Status List -->
                <div class="col-md-8">
                    <div class="card">
                        <div class="card-header">
                            <h5>Project Statuses</h5>
                        </div>
                        <div class="card-body">
                            <?php if (empty($statuses)): ?>
                                <p class="text-muted">No project statuses found. Add your first status above.</p>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-striped">
                                        <thead>
                                            <tr>
                                                <th>Status Name</th>
                                                <th>Code</th>
                                                <th>Color</th>
                                                <th>Active</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($statuses as $status): ?>
                                                <tr>
                                                    <td><?php echo htmlspecialchars($status['status_name']); ?></td>
                                                    <td><code><?php echo htmlspecialchars($status['status_code']); ?></code></td>
                                                    <td>
                                                        <span class="badge bg-<?php echo $status['color']; ?>">
                                                            <?php echo ucfirst($status['color']); ?>
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <?php if ($status['is_active']): ?>
                                                            <span class="badge bg-success">Active</span>
                                                        <?php else: ?>
                                                            <span class="badge bg-secondary">Inactive</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td>
                                                        <button class="btn btn-sm btn-outline-primary" onclick="editStatus(<?php echo $status['id']; ?>, '<?php echo addslashes($status['status_name']); ?>', '<?php echo addslashes($status['status_code']); ?>', '<?php echo addslashes($status['description']); ?>', '<?php echo $status['color']; ?>', <?php echo $status['is_active']; ?>)">
                                                            <i class="fas fa-edit"></i> Edit
                                                        </button>
                                                        <button class="btn btn-sm btn-outline-danger" onclick="deleteStatus(<?php echo $status['id']; ?>, '<?php echo addslashes($status['status_name']); ?>')">
                                                            <i class="fas fa-trash"></i> Delete
                                                        </button>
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
            </div>
        </div>
    </div>
</div>

<!-- Edit Status Modal -->
<div class="modal fade" id="editStatusModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit Project Status</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post">
                <input type="hidden" name="status_id" id="edit_status_id">
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="edit_status_name" class="form-label">Status Name *</label>
                        <input type="text" class="form-control" id="edit_status_name" name="status_name" required>
                    </div>
                    <div class="mb-3">
                        <label for="edit_status_code" class="form-label">Status Code *</label>
                        <input type="text" class="form-control" id="edit_status_code" name="status_code" required>
                    </div>
                    <div class="mb-3">
                        <label for="edit_description" class="form-label">Description</label>
                        <textarea class="form-control" id="edit_description" name="description" rows="2"></textarea>
                    </div>
                    <div class="mb-3">
                        <label for="edit_color" class="form-label">Color</label>
                        <select class="form-control" id="edit_color" name="color">
                            <option value="primary">Blue (Primary)</option>
                            <option value="success">Green (Success)</option>
                            <option value="warning">Orange (Warning)</option>
                            <option value="danger">Red (Danger)</option>
                            <option value="info">Light Blue (Info)</option>
                            <option value="secondary">Grey (Secondary)</option>
                            <option value="light">Light Grey</option>
                            <option value="dark">Dark</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="edit_is_active" name="is_active">
                            <label class="form-check-label" for="edit_is_active">
                                Active
                            </label>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="update_status" class="btn btn-primary">Update Status</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function editStatus(id, name, code, description, color, isActive) {
    document.getElementById('edit_status_id').value = id;
    document.getElementById('edit_status_name').value = name;
    document.getElementById('edit_status_code').value = code;
    document.getElementById('edit_description').value = description;
    document.getElementById('edit_color').value = color;
    document.getElementById('edit_is_active').checked = isActive == 1;

    new bootstrap.Modal(document.getElementById('editStatusModal')).show();
}

function deleteStatus(id, name) {
    if (confirm(`Are you sure you want to delete the status "${name}"?`)) {
        const form = document.createElement('form');
        form.method = 'post';
        form.innerHTML = `
            <input type="hidden" name="status_id" value="${id}">
            <input type="hidden" name="delete_status" value="1">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}
</script>

<?php
include '../includes/footer.php';
?>