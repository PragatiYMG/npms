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

// Get user's assigned projects
$query = "
    SELECT
        p.*,
        c.name as client_name,
        c.organization_name,
        pa.allocated_hours,
        pa.hourly_rate,
        pa.role_in_project,
        pa.assigned_at,
        -- Calculate total hours worked on this project by this user
        COALESCE(SUM(CASE WHEN pte.hours_logged IS NOT NULL THEN pte.hours_logged ELSE 0 END), 0) as total_hours_logged,
        -- Count total tasks for this project
        (SELECT COUNT(*) FROM tasks t WHERE t.project_id = p.id) as total_tasks,
        -- Count completed tasks
        (SELECT COUNT(*) FROM tasks t WHERE t.project_id = p.id AND t.status = 'completed') as completed_tasks
    FROM projects p
    JOIN project_assignments pa ON p.id = pa.project_id
    LEFT JOIN clients c ON p.client_id = c.id
    LEFT JOIN project_time_entries pte ON p.id = pte.project_id
    LEFT JOIN punches pu ON pte.punch_id = pu.id AND pa.user_id = pu.user_id
    WHERE pa.user_id = ?
";

if ($user_role != 'admin' && $user_role != 'manager') {
    $query .= " AND p.status IN ('active', 'planning')";
}

$query .= " GROUP BY p.id, pa.user_id ORDER BY p.created_at DESC";

$stmt = $pdo->prepare($query);
$stmt->execute([$user_id]);
$projects = $stmt->fetchAll();

// Get project statistics
$stats_query = "
    SELECT
        COUNT(DISTINCT CASE WHEN p.status = 'active' THEN p.id END) as active_projects,
        COUNT(DISTINCT CASE WHEN p.status = 'completed' THEN p.id END) as completed_projects,
        COUNT(DISTINCT CASE WHEN p.status = 'planning' THEN p.id END) as planning_projects,
        SUM(pa.allocated_hours) as total_allocated_hours,
        COALESCE(SUM(pte.hours_logged), 0) as total_hours_logged
    FROM projects p
    JOIN project_assignments pa ON p.id = pa.project_id
    LEFT JOIN project_time_entries pte ON p.id = pte.project_id
    LEFT JOIN punches pu ON pte.punch_id = pu.id AND pa.user_id = pu.user_id
    WHERE pa.user_id = ?
";

$stats_stmt = $pdo->prepare($stats_query);
$stats_stmt->execute([$user_id]);
$stats = $stats_stmt->fetch();

include __DIR__ . '/../includes/header.php';
?>

<div class="container mt-4">
    <div class="row">
        <div class="col-md-8">
            <h2><i class="fas fa-project-diagram"></i> My Projects</h2>
        </div>
        <div class="col-md-4 text-end">
            <div class="btn-group" role="group">
                <button class="btn btn-outline-primary btn-sm" onclick="refreshProjects()">
                    <i class="fas fa-sync-alt"></i> Refresh
                </button>
            </div>
        </div>
    </div>

    <!-- Project Statistics -->
    <div class="row mt-4">
        <div class="col-md-3">
            <div class="card border-left-primary">
                <div class="card-body">
                    <div class="row align-items-center">
                        <div class="col">
                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Total Projects</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo ($stats['active_projects'] ?? 0) + ($stats['completed_projects'] ?? 0) + ($stats['planning_projects'] ?? 0); ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-project-diagram fa-2x text-primary"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-left-success">
                <div class="card-body">
                    <div class="row align-items-center">
                        <div class="col">
                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Active</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['active_projects'] ?? 0; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-play-circle fa-2x text-success"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-left-info">
                <div class="card-body">
                    <div class="row align-items-center">
                        <div class="col">
                            <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Completed</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo $stats['completed_projects'] ?? 0; ?></div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-check-circle fa-2x text-info"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card border-left-warning">
                <div class="card-body">
                    <div class="row align-items-center">
                        <div class="col">
                            <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Hours Logged</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?php echo number_format($stats['total_hours_logged'] ?? 0, 1); ?>h</div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-clock fa-2x text-warning"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Projects List -->
    <div class="card mt-4">
        <div class="card-header">
            <h5>Assigned Projects</h5>
        </div>
        <div class="card-body">
            <?php if (empty($projects)): ?>
                <div class="text-center py-5">
                    <i class="fas fa-project-diagram fa-3x text-muted mb-3"></i>
                    <h5 class="text-muted">No Projects Assigned</h5>
                    <p class="text-muted">You haven't been assigned to any projects yet.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-striped table-hover">
                        <thead class="table-dark">
                            <tr>
                                <th>Project Name</th>
                                <th>Client</th>
                                <th>Status</th>
                                <th>Tasks</th>
                                <th>Hours Logged</th>
                                <th>Allocated Hours</th>
                                <th>Start Date</th>
                                <th>End Date</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($projects as $project): ?>
                                <tr>
                                    <td>
                                        <strong><?php echo htmlspecialchars($project['name']); ?></strong>
                                        <?php if ($project['role_in_project']): ?>
                                            <br><small class="text-muted"><?php echo htmlspecialchars($project['role_in_project']); ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($project['client_name']); ?></td>
                                    <td>
                                        <span class="badge bg-<?php
                                            echo $project['status'] == 'active' ? 'success' :
                                                 ($project['status'] == 'completed' ? 'primary' :
                                                  ($project['status'] == 'planning' ? 'warning' :
                                                   ($project['status'] == 'on_hold' ? 'secondary' : 'light')));
                                        ?>">
                                            <?php echo ucfirst(str_replace('_', ' ', $project['status'])); ?>
                                        </span>
                                    </td>
                                    <td><?php echo $project['completed_tasks']; ?>/<?php echo $project['total_tasks']; ?></td>
                                    <td><?php echo number_format($project['total_hours_logged'], 1); ?>h</td>
                                    <td><?php echo $project['allocated_hours']; ?>h</td>
                                    <td><?php echo $project['start_date'] ? date('M d, Y', strtotime($project['start_date'])) : '-'; ?></td>
                                    <td><?php echo $project['end_date'] ? date('M d, Y', strtotime($project['end_date'])) : '-'; ?></td>
                                    <td>
                                        <div class="btn-group" role="group">
                                            <a href="view_project.php?id=<?php echo $project['id']; ?>" class="btn btn-sm btn-outline-primary" title="View Project">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            <a href="tasks.php?project_id=<?php echo $project['id']; ?>" class="btn btn-sm btn-outline-success" title="View Tasks">
                                                <i class="fas fa-tasks"></i>
                                            </a>
                                        </div>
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

<style>
.border-left-primary { border-left: 0.25rem solid #4e73df !important; }
.border-left-success { border-left: 0.25rem solid #1cc88a !important; }
.border-left-info { border-left: 0.25rem solid #36b9cc !important; }
.border-left-warning { border-left: 0.25rem solid #f6c23e !important; }

.table-hover tbody tr:hover {
    background-color: rgba(0, 0, 0, 0.075);
}
</style>

<script>
function refreshProjects() {
    location.reload();
}
</script>

<?php
include __DIR__ . '/../includes/footer.php';
?>