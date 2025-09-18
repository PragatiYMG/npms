<?php
session_start();
require_once '../includes/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

// Allow admin, manager, team_leader, and executive to access projects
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

// Add deleted_at column to projects table if it doesn't exist
try {
    $pdo->exec("ALTER TABLE projects ADD COLUMN deleted_at TIMESTAMP NULL DEFAULT NULL");
} catch (PDOException $e) {
    // Column might already exist, ignore error
}

// Handle delete and edit redirects BEFORE including header
if (isset($_GET['delete'])) {
    $id = $_GET['delete'];
    $stmt = $pdo->prepare("UPDATE projects SET deleted_at = NOW() WHERE id = ?");
    $stmt->execute([$id]);
    header('Location: projects.php');
    exit;
}

// Handle edit parameter - redirect to edit modal
if (isset($_GET['edit'])) {
    $edit_id = $_GET['edit'];
    // Redirect with hash to trigger edit modal
    header('Location: projects.php#edit=' . $edit_id);
    exit;
}

include '../includes/header.php';

// Build query with search and pagination
$whereClause = "";
$params = [];
$roleConditions = [];

// Add role-based filtering
if ($user_role == 'manager') {
    // Managers see projects where their direct reports or team members of managed team leaders are assigned
    try {
        $roleConditions[] = "EXISTS (
            SELECT 1 FROM project_assignments pa
            JOIN users u ON pa.user_id = u.id
            WHERE pa.project_id = p.id AND (u.manager_id = ? OR u.manager_id IN (
                SELECT tl.id FROM users tl WHERE tl.manager_id = ?
            ))
        )";
        $params[] = $user_id;
        $params[] = $user_id;
    } catch (PDOException $e) {
        // Fallback if manager_id column doesn't exist
        $roleConditions[] = "EXISTS (
            SELECT 1 FROM project_assignments pa WHERE pa.project_id = p.id
        )";
    }
} elseif ($user_role == 'team_leader') {
    // Team leaders see projects where their team members are assigned
    $roleConditions[] = "EXISTS (
        SELECT 1 FROM project_assignments pa
        JOIN user_teams ut ON pa.user_id = ut.user_id
        JOIN teams t ON ut.team_id = t.id
        WHERE pa.project_id = p.id AND t.leader_id = ?
    )";
    $params[] = $user_id;
} elseif ($user_role == 'executive') {
    // Executives see only projects where they are directly assigned to tasks
    $roleConditions[] = "EXISTS (
        SELECT 1 FROM tasks t
        WHERE t.project_id = p.id AND t.assigned_to = ?
    )";
    $params[] = $user_id;
}
// Admin sees all projects (no additional conditions)

if (!empty($searchTerm)) {
    $searchCondition = "(p.name LIKE ? OR p.description LIKE ? OR c.name LIKE ? OR p.status LIKE ?)";
    $searchParam = "%$searchTerm%";
    $params = array_merge($params, [$searchParam, $searchParam, $searchParam, $searchParam]);

    if (!empty($roleConditions)) {
        $whereClause = "WHERE p.deleted_at IS NULL AND (" . implode(" OR ", $roleConditions) . ") AND $searchCondition";
    } else {
        $whereClause = "WHERE p.deleted_at IS NULL AND $searchCondition";
    }
} elseif (!empty($roleConditions)) {
    $whereClause = "WHERE p.deleted_at IS NULL AND " . implode(" OR ", $roleConditions);
} else {
    $whereClause = "WHERE p.deleted_at IS NULL";
}

// Get total count for pagination
$countQuery = "
    SELECT COUNT(*) as total
    FROM projects p
    LEFT JOIN clients c ON p.client_id = c.id
    $whereClause
";
$countStmt = $pdo->prepare($countQuery);
$countStmt->execute($params);
$totalItems = $countStmt->fetch()['total'];
$totalPages = ceil($totalItems / $itemsPerPage);

// Get paginated projects
$projectsQuery = "
    SELECT p.*, c.name as client_name
    FROM projects p
    LEFT JOIN clients c ON p.client_id = c.id
    $whereClause
    ORDER BY p.created_at DESC
    LIMIT $itemsPerPage OFFSET $offset
";

try {
    $projectsStmt = $pdo->prepare($projectsQuery);
    $projectsStmt->execute($params);
    $projects = $projectsStmt->fetchAll();
} catch (PDOException $e) {
    error_log("Database error in projects query: " . $e->getMessage());
    $projects = [];
}

// Get clients for dropdown
$clients = $pdo->query("SELECT id, name FROM clients ORDER BY name")->fetchAll();

// Get users for assignment
$users = $pdo->query("SELECT id, name FROM users ORDER BY name")->fetchAll();

// Check if required tables exist
try {
    $pdo->query("SELECT 1 FROM projects LIMIT 1");
} catch (PDOException $e) {
    die("Error: Projects table not found. Please run database setup.");
}

try {
    $pdo->query("SELECT 1 FROM clients LIMIT 1");
} catch (PDOException $e) {
    die("Error: Clients table not found. Please run database setup.");
}
?>
<div class="container mt-4">
    <!-- Page Header with Search and Add Button -->
    <div class="row mb-4">
        <div class="col-md-6">
            <h2 class="mb-0">
                <?php
                    if ($user_role == 'admin') {
                        echo 'Project Management';
                    } elseif ($user_role == 'manager') {
                        echo 'Team Projects';
                    } elseif ($user_role == 'team_leader') {
                        echo 'My Team Projects';
                    } elseif ($user_role == 'executive') {
                        echo 'My Assigned Projects';
                    }
                ?>
            </h2>
        </div>
        <div class="col-md-6 d-flex justify-content-end align-items-center gap-2">
            <!-- Search Bar -->
            <div class="input-group" style="max-width: 300px;">
                <input type="text" class="form-control" id="projectSearch" placeholder="Search projects..." aria-label="Search projects">
                <button class="btn btn-outline-secondary" type="button" id="clearProjectSearch">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <!-- Add Button (Admin and Manager only) -->
            <?php if ($user_role == 'admin' || $user_role == 'manager'): ?>
                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addProjectModal">Add New Project</button>
            <?php endif; ?>
            <a href="project_assignments.php" class="btn btn-info ms-2">
                <i class="fas fa-users"></i> View Assignments
            </a>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-striped">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Name</th>
                    <th>Client</th>
                    <th>Type</th>
                    <th>Start Date</th>
                    <th>End Date</th>
                    <th>Budget</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($projects as $project): ?>
                    <tr>
                        <td><?php echo $project['id']; ?></td>
                        <td><?php echo $project['name']; ?></td>
                        <td><?php echo $project['client_name']; ?></td>
                        <td>
                            <span class="badge bg-<?php echo $project['project_type'] == 'monthly_retainer' ? 'info' : 'secondary'; ?>">
                                <?php echo $project['project_type'] == 'monthly_retainer' ? 'Monthly Retainer' : 'One-time'; ?>
                            </span>
                        </td>
                        <td><?php echo formatDate($project['start_date'], $pdo); ?></td>
                        <td><?php echo formatDate($project['end_date'], $pdo); ?></td>
                        <td><?php echo formatCurrency($project['total_budget'], $pdo); ?></td>
                        <td>
                            <span class="badge bg-<?php
                                echo $project['status'] == 'active' ? 'success' :
                                     ($project['status'] == 'completed' ? 'primary' :
                                      ($project['status'] == 'on_hold' ? 'warning' : 'secondary'));
                            ?>">
                                <?php echo ucfirst(str_replace('_', ' ', $project['status'])); ?>
                            </span>
                        </td>
                        <td>
                            <button class="btn btn-sm btn-info" onclick="viewProject(<?php echo $project['id']; ?>)">View</button>
                            <?php if ($user_role == 'admin' || $user_role == 'manager'): ?>
                                <button class="btn btn-sm btn-warning" onclick="editProject(<?php echo $project['id']; ?>)">Edit</button>
                                <a href="?delete=<?php echo $project['id']; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Are you sure you want to delete this project? This will mark the project as deleted but preserve associated data.')">Delete</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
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
</div>

<script>
// Search functionality - trigger on Enter key
const projectSearchInput = document.getElementById('projectSearch');
projectSearchInput.addEventListener('keydown', function(event) {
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

    // Check for edit hash in URL
    if (window.location.hash.startsWith('#edit=')) {
        const editId = window.location.hash.substring(6);
        if (editId) {
            editProject(editId);
            // Clean up the hash
            history.replaceState(null, null, window.location.pathname + window.location.search);
        }
    }
});
</script>

<!-- Add Project Modal -->
<div class="modal fade" id="addProjectModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add New Project</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" action="save_project.php" enctype="multipart/form-data">
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="name" class="form-label">Project Name *</label>
                            <input type="text" class="form-control" id="name" name="name" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="client_id" class="form-label">Client *</label>
                            <select class="form-control" id="client_id" name="client_id" required>
                                <option value="">Select Client</option>
                                <?php foreach ($clients as $client): ?>
                                    <option value="<?php echo $client['id']; ?>"><?php echo $client['name']; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="project_type" class="form-label">Project Type *</label>
                            <select class="form-control" id="project_type" name="project_type" required>
                                <option value="one_time">One-time Project</option>
                                <option value="monthly_retainer">Monthly Retainer</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                    </div>
                    <div class="mb-3">
                        <label for="description" class="form-label">Description</label>
                        <textarea class="form-control" id="description" name="description" rows="3"></textarea>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="start_date" class="form-label">Start Date</label>
                            <input type="date" class="form-control" id="start_date" name="start_date">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="end_date" class="form-label">End Date</label>
                            <input type="date" class="form-control" id="end_date" name="end_date">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="total_budget" class="form-label">Total Budget</label>
                            <input type="number" step="0.01" class="form-control" id="total_budget" name="total_budget">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="status" class="form-label">Status</label>
                            <select class="form-control" id="status" name="status">
                                <option value="planning">Planning</option>
                                <option value="active">Active</option>
                                <option value="on_hold">On Hold</option>
                                <option value="completed">Completed</option>
                                <option value="cancelled">Cancelled</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="scope_document" class="form-label">Scope Document</label>
                        <input type="file" class="form-control" id="scope_document" name="scope_document" accept=".pdf,.doc,.docx">
                    </div>

                    <!-- User Assignments Section -->
                    <div class="mb-3">
                        <label class="form-label">Assign Users</label>
                        <div id="user-assignments">
                            <div class="user-assignment mb-2">
                                <div class="row">
                                    <div class="col-md-4">
                                        <select class="form-control" name="assigned_users[]">
                                            <option value="">Select User</option>
                                            <?php foreach ($users as $user): ?>
                                                <option value="<?php echo $user['id']; ?>"><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-3">
                                        <input type="number" class="form-control" name="allocated_hours[]" placeholder="Hours">
                                    </div>
                                    <div class="col-md-3">
                                        <input type="number" step="0.01" class="form-control" name="hourly_rates[]" placeholder="Hourly Rate">
                                    </div>
                                    <div class="col-md-2">
                                        <button type="button" class="btn btn-danger btn-sm" onclick="removeAssignment(this)">Remove</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <button type="button" class="btn btn-secondary btn-sm" onclick="addAssignment()">Add User</button>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Project</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function addAssignment() {
    const template = document.querySelector('.user-assignment').cloneNode(true);
    template.querySelectorAll('input').forEach(input => input.value = '');
    template.querySelector('select').value = '';
    document.getElementById('user-assignments').appendChild(template);
}

function removeAssignment(button) {
    if (document.querySelectorAll('.user-assignment').length > 1) {
        button.closest('.user-assignment').remove();
    }
}

function editProject(id) {
    // Load project data and populate modal for editing
    fetch(`get_project.php?id=${id}`)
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

            // Safely populate form fields
            const fields = ['name', 'client_id', 'project_type', 'description', 'start_date', 'end_date', 'total_budget', 'status'];
            fields.forEach(field => {
                const element = document.getElementById(field);
                if (element && data[field] !== undefined) {
                    element.value = data[field];
                }
            });

            // Populate user assignments
            if (data.assignments && data.assignments.length > 0) {
                const assignmentsContainer = document.getElementById('user-assignments');
                assignmentsContainer.innerHTML = ''; // Clear existing

                data.assignments.forEach(assignment => {
                    const assignmentDiv = document.createElement('div');
                    assignmentDiv.className = 'user-assignment mb-2';
                    assignmentDiv.innerHTML = `
                        <div class="row">
                            <div class="col-md-4">
                                <select class="form-control" name="assigned_users[]">
                                    <option value="">Select User</option>
                                    ${users.map(user => `<option value="${user.id}" ${user.id == assignment.user_id ? 'selected' : ''}>${user.name}</option>`).join('')}
                                </select>
                            </div>
                            <div class="col-md-3">
                                <input type="number" class="form-control" name="allocated_hours[]" placeholder="Hours" value="${assignment.allocated_hours || ''}">
                            </div>
                            <div class="col-md-3">
                                <input type="number" step="0.01" class="form-control" name="hourly_rates[]" placeholder="Hourly Rate" value="${assignment.hourly_rate || ''}">
                            </div>
                            <div class="col-md-2">
                                <button type="button" class="btn btn-danger btn-sm" onclick="removeAssignment(this)">Remove</button>
                            </div>
                        </div>
                    `;
                    assignmentsContainer.appendChild(assignmentDiv);
                });
            }

            // Update form action for editing
            const form = document.querySelector('#addProjectModal form');
            if (form) {
                form.action = `save_project.php?id=${id}`;
            }

            // Update modal title
            const modalTitle = document.querySelector('#addProjectModal .modal-title');
            if (modalTitle) {
                modalTitle.textContent = 'Edit Project';
            }

            new bootstrap.Modal(document.getElementById('addProjectModal')).show();
        })
        .catch(error => {
            console.error('Error loading project:', error);
            alert('Failed to load project data. Please try again.');
        });
}

function viewProject(id) {
    window.location.href = `view_project.php?id=${id}`;
}

// Make users data available to JavaScript
const users = <?php echo json_encode($users); ?>;

// Reset modal when closed
document.getElementById('addProjectModal').addEventListener('hidden.bs.modal', function() {
    const form = document.querySelector('#addProjectModal form');
    const modalTitle = document.querySelector('#addProjectModal .modal-title');
    const assignmentsContainer = document.getElementById('user-assignments');

    if (form) {
        form.action = 'save_project.php';
        form.reset();
    }

    if (modalTitle) {
        modalTitle.textContent = 'Add New Project';
    }

    // Reset assignments to default single empty assignment
    if (assignmentsContainer) {
        assignmentsContainer.innerHTML = `
            <div class="user-assignment mb-2">
                <div class="row">
                    <div class="col-md-4">
                        <select class="form-control" name="assigned_users[]">
                            <option value="">Select User</option>
                            ${users.map(user => `<option value="${user.id}">${user.name}</option>`).join('')}
                        </select>
                    </div>
                    <div class="col-md-3">
                        <input type="number" class="form-control" name="allocated_hours[]" placeholder="Hours">
                    </div>
                    <div class="col-md-3">
                        <input type="number" step="0.01" class="form-control" name="hourly_rates[]" placeholder="Hourly Rate">
                    </div>
                    <div class="col-md-2">
                        <button type="button" class="btn btn-danger btn-sm" onclick="removeAssignment(this)">Remove</button>
                    </div>
                </div>
            </div>
        `;
    }
});
</script>

<?php
include '../includes/footer.php';
?>