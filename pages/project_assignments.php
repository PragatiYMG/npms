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

// Allow admin, manager, team_leader, and executive to access
$allowed_roles = ['admin', 'manager', 'team_leader', 'executive'];
if (!in_array($user_role, $allowed_roles)) {
    header('Location: login.php');
    exit;
}

// Pagination settings
$itemsPerPage = 10;
$currentPage = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($currentPage - 1) * $itemsPerPage;

// Search functionality
$searchTerm = isset($_GET['search']) ? trim($_GET['search']) : '';

include '../includes/header.php';

// Build query to get projects with assignments and managers
$whereClause = "";
$params = [];

// Add role-based filtering
if ($user_role == 'manager') {
    // Managers see projects where their direct reports or team members of managed team leaders are assigned
    try {
        $whereClause = "WHERE EXISTS (
            SELECT 1 FROM project_assignments pa
            JOIN users u ON pa.user_id = u.id
            WHERE pa.project_id = p.id AND (u.manager_id = ? OR u.manager_id IN (
                SELECT tl.id FROM users tl WHERE tl.manager_id = ?
            ))
        )";
        $params[] = $user_id;
        $params[] = $user_id;
    } catch (PDOException $e) {
        $whereClause = "WHERE EXISTS (
            SELECT 1 FROM project_assignments pa WHERE pa.project_id = p.id
        )";
    }
} elseif ($user_role == 'team_leader') {
    // Team leaders see projects where their team members are assigned
    $whereClause = "WHERE EXISTS (
        SELECT 1 FROM project_assignments pa
        JOIN user_teams ut ON pa.user_id = ut.user_id
        JOIN teams t ON ut.team_id = t.id
        WHERE pa.project_id = p.id AND t.leader_id = ?
    )";
    $params[] = $user_id;
} elseif ($user_role == 'executive') {
    // Executives see only projects where they are directly assigned to tasks
    $whereClause = "WHERE EXISTS (
        SELECT 1 FROM tasks t
        WHERE t.project_id = p.id AND t.assigned_to = ?
    )";
    $params[] = $user_id;
}
// Admin sees all projects

if (!empty($searchTerm)) {
    $searchCondition = "(p.name LIKE ? OR p.description LIKE ? OR c.name LIKE ? OR p.status LIKE ?)";
    $searchParam = "%$searchTerm%";
    $params = array_merge($params, [$searchParam, $searchParam, $searchParam, $searchParam]);

    if (!empty($whereClause)) {
        $whereClause .= " AND $searchCondition";
    } else {
        $whereClause = "WHERE $searchCondition";
    }
}

// Get total count for pagination
$countQuery = "
    SELECT COUNT(DISTINCT p.id) as total
    FROM projects p
    LEFT JOIN clients c ON p.client_id = c.id
    LEFT JOIN project_assignments pa ON p.id = pa.project_id
    LEFT JOIN users u ON pa.user_id = u.id
    $whereClause
";
$countStmt = $pdo->prepare($countQuery);
$countStmt->execute($params);
$totalItems = $countStmt->fetch()['total'];
$totalPages = ceil($totalItems / $itemsPerPage);

// Get projects with assignments and managers, grouped by client
$projectsQuery = "
    SELECT DISTINCT p.*,
           c.name as client_name,
           c.id as client_id,
           c.manager_id as client_manager_id,
           mgr.name as manager_name,
           GROUP_CONCAT(DISTINCT CONCAT(u.first_name, ' ', u.last_name, ' (', u.role, ')') SEPARATOR ', ') as assigned_users,
           COUNT(DISTINCT pa.user_id) as total_assigned_users,
           COALESCE(SUM(pa.allocated_hours), 0) as total_allocated_hours,
           COALESCE(SUM(pa.allocated_hours * pa.hourly_rate), 0) as total_allocated_cost,
           COALESCE((
               SELECT SUM(tte.duration_minutes) / 60
               FROM task_time_entries tte
               JOIN tasks t ON tte.task_id = t.id
               WHERE t.project_id = p.id AND tte.duration_minutes > 0
           ), 0) as total_billed_hours
    FROM projects p
    LEFT JOIN clients c ON p.client_id = c.id
    LEFT JOIN users mgr ON c.manager_id = mgr.id
    LEFT JOIN project_assignments pa ON p.id = pa.project_id
    LEFT JOIN users u ON pa.user_id = u.id
    $whereClause
    GROUP BY p.id, c.id, c.name, c.manager_id, mgr.name
    ORDER BY c.name ASC, p.name ASC
    LIMIT $itemsPerPage OFFSET $offset
";

$projectsStmt = $pdo->prepare($projectsQuery);
$projectsStmt->execute($params);
$projects = $projectsStmt->fetchAll();
?>

<div class="container mt-4">
    <!-- Page Header with Search -->
    <div class="row mb-4">
        <div class="col-md-6">
            <h2 class="mb-0">Project Assignments Overview</h2>
            <p class="text-muted">View all projects with their assigned users and managers</p>
        </div>
        <div class="col-md-6 d-flex justify-content-end align-items-center gap-2">
            <!-- Search Bar -->
            <div class="input-group" style="max-width: 300px;">
                <input type="text" class="form-control" id="projectSearch" placeholder="Search projects..." aria-label="Search projects">
                <button class="btn btn-outline-secondary" type="button" id="clearProjectSearch">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <a href="projects.php" class="btn btn-secondary">Back to Projects</a>
        </div>
    </div>

    <div class="row">
        <?php
        // Group projects by client
        $projectsByClient = [];
        foreach ($projects as $project) {
            $clientId = $project['client_id'] ?: 'no_client';
            $clientName = $project['client_name'] ?: 'No Client Assigned';
            if (!isset($projectsByClient[$clientId])) {
                $projectsByClient[$clientId] = [
                    'name' => $clientName,
                    'manager' => $project['manager_name'],
                    'projects' => []
                ];
            }
            $projectsByClient[$clientId]['projects'][] = $project;
        }

        foreach ($projectsByClient as $clientId => $clientData):
        ?>
            <div class="col-12 mb-4">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0">
                            <i class="fas fa-building me-2"></i>
                            <?php echo htmlspecialchars($clientData['name']); ?>
                            <?php if ($clientData['manager']): ?>
                                <small class="text-light opacity-75">| Manager: <?php echo htmlspecialchars($clientData['manager']); ?></small>
                            <?php endif; ?>
                        </h5>
                    </div>
                    <div class="card-body">
                        <?php foreach ($clientData['projects'] as $project):
                            $remainingHours = $project['total_allocated_hours'] - $project['total_billed_hours'];
                            $remainingClass = $remainingHours < 0 ? 'danger' : ($remainingHours < 5 ? 'warning' : 'success');
                        ?>
                            <div class="project-item border rounded p-3 mb-3">
                                <div class="row align-items-center">
                                    <div class="col-md-3">
                                        <h6 class="mb-1"><?php echo htmlspecialchars($project['name']); ?></h6>
                                        <small class="text-muted">
                                            <span class="badge bg-<?php echo $project['project_type'] == 'monthly_retainer' ? 'info' : 'secondary'; ?>">
                                                <?php echo $project['project_type'] == 'monthly_retainer' ? 'Monthly Retainer' : 'One-time'; ?>
                                            </span>
                                            <span class="badge bg-<?php
                                                echo $project['status'] == 'active' ? 'success' :
                                                     ($project['status'] == 'completed' ? 'primary' :
                                                      ($project['status'] == 'on_hold' ? 'warning' : 'secondary'));
                                            ?>">
                                                <?php echo ucfirst(str_replace('_', ' ', $project['status'])); ?>
                                            </span>
                                        </small>
                                    </div>
                                    <div class="col-md-2">
                                        <strong>Total Allocated:</strong><br>
                                        <span class="badge bg-info"><?php echo round($project['total_allocated_hours'], 1); ?> hrs</span>
                                        <?php if ($project['total_allocated_cost'] > 0): ?>
                                            <br><small class="text-muted"><?php echo formatCurrency($project['total_allocated_cost'], $pdo); ?></small>
                                        <?php endif; ?>
                                    </div>
                                    <div class="col-md-2">
                                        <strong>Hours Consumed:</strong><br>
                                        <span class="badge bg-warning"><?php echo round($project['total_billed_hours'], 1); ?> hrs</span>
                                    </div>
                                    <div class="col-md-2">
                                        <strong>Hours Remaining:</strong><br>
                                        <span class="badge bg-<?php echo $remainingClass; ?>">
                                            <?php echo round($remainingHours, 1); ?> hrs
                                        </span>
                                    </div>
                                    <div class="col-md-2">
                                        <strong>Assigned Users:</strong><br>
                                        <span class="badge bg-success"><?php echo $project['total_assigned_users']; ?> users</span>
                                        <?php if (!empty($project['assigned_users'])): ?>
                                            <br><small class="text-muted">
                                                <?php
                                                $users = explode(', ', $project['assigned_users']);
                                                echo htmlspecialchars(implode(', ', array_slice($users, 0, 2)));
                                                if (count($users) > 2) echo '...';
                                                ?>
                                            </small>
                                        <?php endif; ?>
                                    </div>
                                    <div class="col-md-1">
                                        <button class="btn btn-sm btn-info mb-1" onclick="viewProjectDetails(<?php echo $project['id']; ?>)">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                        <?php if ($user_role == 'admin' || $user_role == 'manager'): ?>
                                            <button class="btn btn-sm btn-warning" onclick="manageAssignments(<?php echo $project['id']; ?>)">
                                                <i class="fas fa-users"></i>
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                
                                    <style>
                                    .project-item {
                                        background-color: #f8f9fa;
                                        border-left: 4px solid #007bff;
                                    }
                                
                                    .project-item:hover {
                                        background-color: #e9ecef;
                                        border-left-color: #0056b3;
                                    }
                                
                                    .card-header {
                                        border-bottom: none;
                                    }
                                
                                    .badge {
                                        font-size: 0.75em;
                                    }
                                
                                    .project-item .badge {
                                        font-size: 0.7em;
                                    }
                                    </style>
                                </div>

                                <?php if (!empty($project['assigned_users'])): ?>
                                    <div class="mt-2">
                                        <small class="text-muted"><strong>User Breakdown:</strong></small>
                                        <div class="row mt-1">
                                            <?php
                                            $users = explode(', ', $project['assigned_users']);
                                            foreach ($users as $user): ?>
                                                <div class="col-md-3 mb-1">
                                                    <span class="badge bg-light text-dark"><?php echo htmlspecialchars($user); ?></span>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
    <div class="row mt-4">
        <div class="col-12">
            <nav aria-label="Projects pagination">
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
                Showing <?php echo ($offset + 1) . ' to ' . min($offset + $itemsPerPage, $totalItems) . ' of ' . $totalItems; ?> projects
                <?php if (!empty($searchTerm)): ?>
                    (filtered by: "<?php echo htmlspecialchars($searchTerm); ?>")
                <?php endif; ?>
            </p>
        </div>
    </div>
    <?php endif; ?>

    <!-- Project Details Modal -->
    <div class="modal fade" id="projectDetailsModal" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Project Details & Assignments</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="projectDetailsContent">
                    <!-- Content will be loaded here -->
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Search functionality - trigger on Enter key
const searchInput = document.getElementById('projectSearch');
searchInput.addEventListener('keydown', function(event) {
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

// Clear search functionality
document.getElementById('clearProjectSearch').addEventListener('click', function() {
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
        document.getElementById('projectSearch').value = searchParam;
    }
});

function viewProjectDetails(projectId) {
    fetch(`get_project_details.php?id=${projectId}`)
        .then(response => {
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            if (data.error) {
                alert('Error: ' + data.error);
                return;
            }

            let totalAllocatedHours = 0;
            let totalBilledHours = 0;
            let totalAllocatedCost = 0;

            if (data.assignments && data.assignments.length > 0) {
                data.assignments.forEach(assignment => {
                    totalAllocatedHours += parseFloat(assignment.allocated_hours || 0);
                    totalAllocatedCost += (parseFloat(assignment.allocated_hours || 0) * parseFloat(assignment.hourly_rate || 0));
                });
            }

            let remainingHours = totalAllocatedHours - (data.total_billed_hours || 0);
            let remainingClass = remainingHours < 0 ? 'danger' : (remainingHours < 5 ? 'warning' : 'success');

            let content = `
                <div class="row">
                    <div class="col-md-6">
                        <h6>${data.name}</h6>
                        <p><strong>Client:</strong> ${data.client_name || 'No Client'}</p>
                        <p><strong>Project Manager:</strong> ${data.manager_name || 'Not Assigned'}</p>
                        <p><strong>Type:</strong> <span class="badge bg-${data.project_type == 'monthly_retainer' ? 'info' : 'secondary'}">${data.project_type == 'monthly_retainer' ? 'Monthly Retainer' : 'One-time'}</span></p>
                        <p><strong>Status:</strong> <span class="badge bg-${data.status == 'active' ? 'success' : (data.status == 'completed' ? 'primary' : 'secondary')}">${data.status.replace('_', ' ')}</span></p>
                        <p><strong>Description:</strong> ${data.description || 'No description'}</p>
                        <hr>
                        <h6>Project Hours Summary</h6>
                        <p><strong>Total Allocated Hours:</strong> <span class="badge bg-info">${totalAllocatedHours.toFixed(1)} hrs</span></p>
                        <p><strong>Total Billed Hours:</strong> <span class="badge bg-warning">${(data.total_billed_hours || 0).toFixed(1)} hrs</span></p>
                        <p><strong>Hours Remaining:</strong> <span class="badge bg-${remainingClass}">${remainingHours.toFixed(1)} hrs</span></p>
                        <p><strong>Total Allocated Cost:</strong> <span class="badge bg-success">$${totalAllocatedCost.toFixed(2)}</span></p>
                    </div>
                    <div class="col-md-6">
                        <h6>Assigned Users & Hours Breakdown (${data.assignments ? data.assignments.length : 0})</h6>
            `;

            if (data.assignments && data.assignments.length > 0) {
                content += '<div class="table-responsive"><table class="table table-sm"><thead><tr><th>Name</th><th>Role</th><th>Allocated Hours</th><th>Hours Billed</th><th>Hours Remaining</th><th>Hourly Rate</th><th>Total Cost</th></tr></thead><tbody>';
                data.assignments.forEach(assignment => {
                    const allocatedHours = parseFloat(assignment.allocated_hours || 0);
                    const billedHours = parseFloat(assignment.user_billed_hours || 0);
                    const remainingHours = allocatedHours - billedHours;
                    const hourlyRate = parseFloat(assignment.hourly_rate || 0);
                    const totalCost = allocatedHours * hourlyRate;
                    const remainingClass = remainingHours < 0 ? 'danger' : (remainingHours < 2 ? 'warning' : 'success');

                    content += `
                        <tr>
                            <td>${assignment.user_name}</td>
                            <td><span class="badge bg-secondary">${assignment.role}</span></td>
                            <td>${allocatedHours.toFixed(1)}h</td>
                            <td><span class="badge bg-warning">${billedHours.toFixed(1)}h</span></td>
                            <td><span class="badge bg-${remainingClass}">${remainingHours.toFixed(1)}h</span></td>
                            <td>${hourlyRate > 0 ? '$' + hourlyRate.toFixed(2) : 'N/A'}</td>
                            <td>${totalCost > 0 ? '$' + totalCost.toFixed(2) : 'N/A'}</td>
                        </tr>
                    `;
                });
                content += '</tbody></table></div>';
            } else {
                content += '<p class="text-muted">No users assigned to this project.</p>';
            }

            content += '</div></div>';

            document.getElementById('projectDetailsContent').innerHTML = content;
            new bootstrap.Modal(document.getElementById('projectDetailsModal')).show();
        })
        .catch(error => {
            console.error('Error fetching project details:', error);
            alert('Failed to load project details. Please try again.');
        });
}

function manageAssignments(projectId) {
    window.location.href = `view_project.php?id=${projectId}`;
}
</script>

<?php
include '../includes/footer.php';
?>