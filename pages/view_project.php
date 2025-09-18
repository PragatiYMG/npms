<?php
session_start();
require_once '../includes/db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header('Location: login.php');
    exit;
}

$project_id = $_GET['id'];

// Get project details
$project = $pdo->prepare("
    SELECT p.*, c.name as client_name, u.name as manager_name
    FROM projects p
    LEFT JOIN clients c ON p.client_id = c.id
    LEFT JOIN users u ON c.manager_id = u.id
    WHERE p.id = ?
");
$project->execute([$project_id]);
$project = $project->fetch();

if (!$project) {
    header('Location: projects.php');
    exit;
}

// Get project assignments
$assignments = $pdo->prepare("
    SELECT pa.*, u.name as user_name, u.role
    FROM project_assignments pa
    LEFT JOIN users u ON pa.user_id = u.id
    WHERE pa.project_id = ?
");
$assignments->execute([$project_id]);
$assignments = $assignments->fetchAll();

// Get milestones
$milestones = $pdo->prepare("SELECT * FROM project_milestones WHERE project_id = ? ORDER BY due_date");
$milestones->execute([$project_id]);
$milestones = $milestones->fetchAll();

include '../includes/header.php';
?>

<div class="container mt-4">
    <div class="row">
        <div class="col-md-8">
            <h2><?php echo $project['name']; ?></h2>
            <p class="text-muted">
                Client: <?php echo $project['client_name']; ?> |
                Type: <span class="badge bg-<?php echo $project['project_type'] == 'monthly_retainer' ? 'info' : 'secondary'; ?>">
                    <?php echo $project['project_type'] == 'monthly_retainer' ? 'Monthly Retainer' : 'One-time Project'; ?>
                </span> |
                Manager: <?php echo $project['manager_name'] ?: 'Not Assigned'; ?>
            </p>
        </div>
        <div class="col-md-4 text-end">
            <a href="projects.php" class="btn btn-secondary">Back to Projects</a>
            <button class="btn btn-warning ms-2" onclick="editProject(<?php echo $project['id']; ?>)">Edit Project</button>
        </div>
    </div>

    <div class="row mt-4">
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    <h5>Project Details</h5>
                </div>
                <div class="card-body">
                    <p><strong>Description:</strong> <?php echo $project['description'] ?: 'No description'; ?></p>
                    <p><strong><?php echo $project['project_type'] == 'monthly_retainer' ? 'Billing Start Date' : 'Start Date'; ?>:</strong> <?php echo $project['start_date'] ? formatDate($project['start_date'], $pdo) : 'Not set'; ?></p>
                    <p><strong><?php echo $project['project_type'] == 'monthly_retainer' ? 'Billing End Date' : 'End Date'; ?>:</strong> <?php echo $project['end_date'] ? formatDate($project['end_date'], $pdo) : 'Not set'; ?></p>
                    <p><strong>Total Budget:</strong> <?php echo formatCurrency($project['total_budget'], $pdo); ?></p>
                    <p><strong>Status:</strong>
                        <span class="badge bg-<?php
                            echo $project['status'] == 'active' ? 'success' :
                                 ($project['status'] == 'completed' ? 'primary' :
                                  ($project['status'] == 'on_hold' ? 'warning' : 'secondary'));
                        ?>">
                            <?php echo ucfirst(str_replace('_', ' ', $project['status'])); ?>
                        </span>
                    </p>
                    <?php if ($project['scope_document']): ?>
                        <p><strong>Scope Document:</strong>
                            <a href="<?php echo getBasePath($pdo); ?>/uploads/<?php echo $project['scope_document']; ?>" target="_blank" class="btn btn-sm btn-info">View Document</a>
                        </p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-md-6">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5>Milestones</h5>
                    <button class="btn btn-sm btn-primary" onclick="addMilestone(<?php echo $project['id']; ?>)">Add Milestone</button>
                </div>
                <div class="card-body">
                    <?php if (empty($milestones)): ?>
                        <p class="text-muted">No milestones added yet.</p>
                    <?php else: ?>
                        <div class="list-group">
                            <?php foreach ($milestones as $milestone): ?>
                                <div class="list-group-item">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <h6 class="mb-1"><?php echo $milestone['name']; ?></h6>
                                            <p class="mb-1"><?php echo $milestone['description']; ?></p>
                                            <small class="text-muted">Due: <?php echo formatDate($milestone['due_date'], $pdo); ?></small>
                                        </div>
                                        <span class="badge bg-<?php
                                            echo $milestone['status'] == 'completed' ? 'success' :
                                                 ($milestone['status'] == 'in_progress' ? 'warning' : 'secondary');
                                        ?>">
                                            <?php echo ucfirst(str_replace('_', ' ', $milestone['status'])); ?>
                                        </span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="row mt-4">
        <div class="col-12">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5>Team Assignments</h5>
                    <button class="btn btn-sm btn-success" onclick="addAssignment(<?php echo $project['id']; ?>)">Add Team Member</button>
                </div>
                <div class="card-body">
                    <?php if (empty($assignments)): ?>
                        <p class="text-muted">No team members assigned yet.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-striped">
                                <thead>
                                    <tr>
                                        <th>Name</th>
                                        <th>Role</th>
                                        <th>Allocated Hours</th>
                                        <th>Hourly Rate</th>
                                        <th>Total Cost</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($assignments as $assignment): ?>
                                        <tr>
                                            <td><?php echo $assignment['user_name']; ?></td>
                                            <td><?php echo ucfirst($assignment['role']); ?></td>
                                            <td><?php echo $assignment['allocated_hours']; ?> hours</td>
                                            <td><?php echo formatCurrency($assignment['hourly_rate'] ?: 0, $pdo); ?></td>
                                            <td><?php echo formatCurrency(($assignment['allocated_hours'] * ($assignment['hourly_rate'] ?: 0)), $pdo); ?></td>
                                            <td>
                                                <button class="btn btn-sm btn-warning" onclick="editAssignment(<?php echo $assignment['id']; ?>)">Edit</button>
                                                <button class="btn btn-sm btn-danger" onclick="removeAssignment(<?php echo $assignment['id']; ?>)">Remove</button>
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

<!-- Add Milestone Modal -->
<div class="modal fade" id="milestoneModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add Milestone</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" action="save_milestone.php">
                <input type="hidden" name="project_id" value="<?php echo $project['id']; ?>">
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="milestone_name" class="form-label">Milestone Name *</label>
                        <input type="text" class="form-control" id="milestone_name" name="name" required>
                    </div>
                    <div class="mb-3">
                        <label for="milestone_description" class="form-label">Description</label>
                        <textarea class="form-control" id="milestone_description" name="description" rows="3"></textarea>
                    </div>
                    <div class="mb-3">
                        <label for="due_date" class="form-label">Due Date</label>
                        <input type="date" class="form-control" id="due_date" name="due_date">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Milestone</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function editProject(id) {
    window.location.href = `projects.php?edit=${id}`; // Redirect to projects page with edit parameter
}

function addMilestone(projectId) {
    new bootstrap.Modal(document.getElementById('milestoneModal')).show();
}

function addAssignment(projectId) {
    // This would open a modal to add team member
    alert('Add assignment functionality would be implemented here');
}

function editAssignment(id) {
    alert('Edit assignment functionality would be implemented here');
}

function removeAssignment(id) {
    if (confirm('Are you sure you want to remove this assignment?')) {
        // AJAX call to remove assignment
        alert('Remove assignment functionality would be implemented here');
    }
}
</script>

<?php
include '../includes/footer.php';
?>