<?php
session_start();
require_once '../includes/db.php';

// Check if admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header('Location: login.php');
    exit;
}

// Pagination settings
$itemsPerPageOptions = [10, 20, 30, 40];
$itemsPerPage = isset($_GET['per_page']) && in_array((int)$_GET['per_page'], $itemsPerPageOptions) ? (int)$_GET['per_page'] : 10;
$currentPage = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($currentPage - 1) * $itemsPerPage;

// Search and filter functionality
$searchTerm = isset($_GET['search']) ? trim($_GET['search']) : '';
$roleFilter = isset($_GET['role']) ? trim($_GET['role']) : '';
$departmentFilter = isset($_GET['department']) ? trim($_GET['department']) : '';
$designationFilter = isset($_GET['designation']) ? trim($_GET['designation']) : '';

include '../includes/header.php';

// Handle delete
if (isset($_GET['delete'])) {
    $id = $_GET['delete'];
    $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
    $stmt->execute([$id]);
    header('Location: users.php');
    exit;
}

// Build query with search and filters
$whereConditions = [];
$params = [];

if (!empty($searchTerm)) {
    $whereConditions[] = "(u.name LIKE ? OR u.email LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ? OR d.name LIKE ? OR desig.name LIKE ?)";
    $searchParam = "%$searchTerm%";
    $params = array_merge($params, [$searchParam, $searchParam, $searchParam, $searchParam, $searchParam, $searchParam]);
}

if (!empty($roleFilter)) {
    $whereConditions[] = "u.role = ?";
    $params[] = $roleFilter;
}

if (!empty($departmentFilter)) {
    $whereConditions[] = "u.department_id = ?";
    $params[] = $departmentFilter;
}

if (!empty($designationFilter)) {
    $whereConditions[] = "u.designation_id = ?";
    $params[] = $designationFilter;
}

$whereClause = !empty($whereConditions) ? "WHERE " . implode(" AND ", $whereConditions) : "";

// Get total count for pagination
$countQuery = "
    SELECT COUNT(*) as total
    FROM users u
    LEFT JOIN users m ON u.manager_id = m.id
    LEFT JOIN departments d ON u.department_id = d.id
    LEFT JOIN designations desig ON u.designation_id = desig.id
    $whereClause
";
$countStmt = $pdo->prepare($countQuery);
$countStmt->execute($params);
$totalItems = $countStmt->fetch()['total'];
$totalPages = ceil($totalItems / $itemsPerPage);

// Get paginated users
$usersQuery = "
    SELECT u.*, m.name as manager_name, d.name as department_name, desig.name as designation_name
    FROM users u
    LEFT JOIN users m ON u.manager_id = m.id
    LEFT JOIN departments d ON u.department_id = d.id
    LEFT JOIN designations desig ON u.designation_id = desig.id
    $whereClause
    ORDER BY u.id ASC
    LIMIT $itemsPerPage OFFSET $offset
";

$usersStmt = $pdo->prepare($usersQuery);
$usersStmt->execute($params);
$users = $usersStmt->fetchAll();

// Get filter data
$departments = $pdo->query("SELECT id, name FROM departments ORDER BY name")->fetchAll();
$designations = $pdo->query("SELECT id, name FROM designations ORDER BY name")->fetchAll();
$roles = ['admin', 'manager', 'team_leader', 'executive'];
?>
<div class="container mt-4">
    <!-- Page Header -->
    <div class="row mb-4">
        <div class="col-12">
            <h2 class="mb-0">User Management</h2>
        </div>
    </div>

    <!-- Filters and Controls -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <div class="row g-3 align-items-end">
                        <!-- Search -->
                        <div class="col-md-3">
                            <label for="userSearch" class="form-label">Search</label>
                            <div class="input-group">
                                <input type="text" class="form-control" id="userSearch" placeholder="Name, email..." value="<?php echo htmlspecialchars($searchTerm); ?>">
                                <button class="btn btn-outline-secondary" type="button" id="clearUserSearch">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                        </div>

                        <!-- Role Filter -->
                        <div class="col-md-2">
                            <label for="roleFilter" class="form-label">Role</label>
                            <select class="form-select" id="roleFilter">
                                <option value="">All Roles</option>
                                <?php foreach ($roles as $role): ?>
                                    <option value="<?php echo $role; ?>" <?php echo $roleFilter === $role ? 'selected' : ''; ?>>
                                        <?php echo ucfirst(str_replace('_', ' ', $role)); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Department Filter -->
                        <div class="col-md-2">
                            <label for="departmentFilter" class="form-label">Department</label>
                            <select class="form-select" id="departmentFilter">
                                <option value="">All Departments</option>
                                <?php foreach ($departments as $dept): ?>
                                    <option value="<?php echo $dept['id']; ?>" <?php echo $departmentFilter === $dept['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($dept['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Designation Filter -->
                        <div class="col-md-2">
                            <label for="designationFilter" class="form-label">Designation</label>
                            <select class="form-select" id="designationFilter">
                                <option value="">All Designations</option>
                                <?php foreach ($designations as $desig): ?>
                                    <option value="<?php echo $desig['id']; ?>" <?php echo $designationFilter === $desig['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($desig['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Items Per Page -->
                        <div class="col-md-2">
                            <label for="perPageSelect" class="form-label">Show</label>
                            <select class="form-select" id="perPageSelect">
                                <?php foreach ($itemsPerPageOptions as $option): ?>
                                    <option value="<?php echo $option; ?>" <?php echo $itemsPerPage === $option ? 'selected' : ''; ?>>
                                        <?php echo $option; ?> per page
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Action Buttons -->
                        <div class="col-md-1">
                            <div class="d-flex gap-1">
                                <button class="btn btn-outline-secondary" id="clearFilters">
                                    <i class="fas fa-eraser"></i>
                                </button>
                                <a href="register.php" class="btn btn-primary">
                                    <i class="fas fa-plus"></i>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-striped">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Department</th>
                    <th>Designation</th>
                    <th>Role</th>
                    <th>Manager</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $user): ?>
                    <tr>
                        <td><?php echo $user['id']; ?></td>
                        <td><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></td>
                        <td><?php echo $user['email']; ?></td>
                        <td><?php echo $user['department_name'] ?: 'Not Assigned'; ?></td>
                        <td><?php echo $user['designation_name'] ?: 'Not Assigned'; ?></td>
                        <td><?php echo ucfirst($user['role']); ?></td>
                        <td><?php echo $user['manager_name'] ?: 'N/A'; ?></td>
                        <td>
                            <a href="edit_user.php?id=<?php echo $user['id']; ?>" class="btn btn-sm btn-warning">Edit</a>
                            <a href="?delete=<?php echo $user['id']; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Are you sure?')">Delete</a>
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
            <nav aria-label="Users pagination">
                <ul class="pagination justify-content-center">
                    <!-- Previous button -->
                    <li class="page-item <?php echo $currentPage <= 1 ? 'disabled' : ''; ?>">
                        <a class="page-link" href="#" onclick="window.location.href=buildFilterURL(<?php echo $currentPage - 1; ?>); return false;" aria-label="Previous">
                            <span aria-hidden="true">&laquo;</span>
                        </a>
                    </li>

                    <!-- Page numbers -->
                    <?php
                    $startPage = max(1, $currentPage - 2);
                    $endPage = min($totalPages, $currentPage + 2);

                    if ($startPage > 1) {
                        echo '<li class="page-item"><a class="page-link" href="#" onclick="window.location.href=buildFilterURL(1); return false;">1</a></li>';
                        if ($startPage > 2) {
                            echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                        }
                    }

                    for ($i = $startPage; $i <= $endPage; $i++) {
                        $activeClass = $i == $currentPage ? ' active' : '';
                        echo '<li class="page-item' . $activeClass . '">';
                        echo '<a class="page-link" href="#" onclick="window.location.href=buildFilterURL(' . $i . '); return false;">' . $i . '</a>';
                        echo '</li>';
                    }

                    if ($endPage < $totalPages) {
                        if ($endPage < $totalPages - 1) {
                            echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                        }
                        echo '<li class="page-item"><a class="page-link" href="#" onclick="window.location.href=buildFilterURL(' . $totalPages . '); return false;">' . $totalPages . '</a></li>';
                    }
                    ?>

                    <!-- Next button -->
                    <li class="page-item <?php echo $currentPage >= $totalPages ? 'disabled' : ''; ?>">
                        <a class="page-link" href="#" onclick="window.location.href=buildFilterURL(<?php echo $currentPage + 1; ?>); return false;" aria-label="Next">
                            <span aria-hidden="true">&raquo;</span>
                        </a>
                    </li>
                </ul>
            </nav>
            <p class="text-center text-muted mt-2">
                Showing <?php echo ($offset + 1) . ' to ' . min($offset + $itemsPerPage, $totalItems) . ' of ' . $totalItems; ?> users
                <?php
                $filterDescriptions = [];
                if (!empty($searchTerm)) $filterDescriptions[] = 'Search: "' . htmlspecialchars($searchTerm) . '"';
                if (!empty($roleFilter)) $filterDescriptions[] = 'Role: ' . ucfirst(str_replace('_', ' ', $roleFilter));
                if (!empty($departmentFilter)) {
                    $deptName = array_column(array_filter($departments, fn($d) => $d['id'] == $departmentFilter), 'name')[0] ?? 'Unknown';
                    $filterDescriptions[] = 'Department: ' . htmlspecialchars($deptName);
                }
                if (!empty($designationFilter)) {
                    $desigName = array_column(array_filter($designations, fn($d) => $d['id'] == $designationFilter), 'name')[0] ?? 'Unknown';
                    $filterDescriptions[] = 'Designation: ' . htmlspecialchars($desigName);
                }
                if (!empty($filterDescriptions)): ?>
                    <br><small>(<?php echo implode(' • ', $filterDescriptions); ?>)</small>
                <?php endif; ?>
            </p>
        </div>
    </div>
    <?php endif; ?>
</div>

<script>
// Function to build URL with current filters
function buildFilterURL(page = 1) {
    const url = new URL(window.location);
    const searchTerm = document.getElementById('userSearch').value.trim();
    const roleFilter = document.getElementById('roleFilter').value;
    const departmentFilter = document.getElementById('departmentFilter').value;
    const designationFilter = document.getElementById('designationFilter').value;
    const perPage = document.getElementById('perPageSelect').value;

    // Set page
    url.searchParams.set('page', page);

    // Set search
    if (searchTerm) {
        url.searchParams.set('search', searchTerm);
    } else {
        url.searchParams.delete('search');
    }

    // Set filters
    if (roleFilter) {
        url.searchParams.set('role', roleFilter);
    } else {
        url.searchParams.delete('role');
    }

    if (departmentFilter) {
        url.searchParams.set('department', departmentFilter);
    } else {
        url.searchParams.delete('department');
    }

    if (designationFilter) {
        url.searchParams.set('designation', designationFilter);
    } else {
        url.searchParams.delete('designation');
    }

    // Set items per page
    if (perPage && perPage !== '10') {
        url.searchParams.set('per_page', perPage);
    } else {
        url.searchParams.delete('per_page');
    }

    return url.toString();
}

// Search functionality - trigger on Enter key
document.getElementById('userSearch').addEventListener('keydown', function(event) {
    if (event.key === 'Enter') {
        event.preventDefault();
        window.location.href = buildFilterURL(1);
    }
});

// Filter change handlers
document.getElementById('roleFilter').addEventListener('change', function() {
    window.location.href = buildFilterURL(1);
});

document.getElementById('departmentFilter').addEventListener('change', function() {
    window.location.href = buildFilterURL(1);
});

document.getElementById('designationFilter').addEventListener('change', function() {
    window.location.href = buildFilterURL(1);
});

document.getElementById('perPageSelect').addEventListener('change', function() {
    window.location.href = buildFilterURL(1);
});

// Clear filters
document.getElementById('clearFilters').addEventListener('click', function() {
    const url = new URL(window.location);
    url.searchParams.delete('search');
    url.searchParams.delete('role');
    url.searchParams.delete('department');
    url.searchParams.delete('designation');
    url.searchParams.set('page', '1');
    url.searchParams.set('per_page', '10');
    window.location.href = url.toString();
});

// Clear search
document.getElementById('clearUserSearch').addEventListener('click', function() {
    document.getElementById('userSearch').value = '';
    const url = new URL(window.location);
    url.searchParams.delete('search');
    url.searchParams.set('page', '1');
    window.location.href = url.toString();
});

// Set form values from URL parameters
document.addEventListener('DOMContentLoaded', function() {
    const urlParams = new URLSearchParams(window.location.search);

    const searchParam = urlParams.get('search');
    if (searchParam) {
        document.getElementById('userSearch').value = searchParam;
    }

    const roleParam = urlParams.get('role');
    if (roleParam) {
        document.getElementById('roleFilter').value = roleParam;
    }

    const deptParam = urlParams.get('department');
    if (deptParam) {
        document.getElementById('departmentFilter').value = deptParam;
    }

    const desigParam = urlParams.get('designation');
    if (desigParam) {
        document.getElementById('designationFilter').value = desigParam;
    }

    const perPageParam = urlParams.get('per_page');
    if (perPageParam) {
        document.getElementById('perPageSelect').value = perPageParam;
    }
});
</script>
<?php
include '../includes/footer.php';
?>