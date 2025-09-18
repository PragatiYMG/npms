<?php
session_start();
require_once '../includes/db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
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

// Handle delete
if (isset($_GET['delete'])) {
    $id = $_GET['delete'];
    $stmt = $pdo->prepare("DELETE FROM designations WHERE id = ?");
    $stmt->execute([$id]);
    header('Location: designations.php');
    exit;
}

// Build query with search and pagination
$whereClause = "";
$params = [];

if (!empty($searchTerm)) {
    $whereClause = "WHERE (d.name LIKE ? OR d.description LIKE ? OR dept.name LIKE ?)";
    $searchParam = "%$searchTerm%";
    $params = [$searchParam, $searchParam, $searchParam];
}

// Get total count for pagination
$countQuery = "
    SELECT COUNT(*) as total
    FROM designations d
    LEFT JOIN departments dept ON d.department_id = dept.id
    $whereClause
";
$countStmt = $pdo->prepare($countQuery);
$countStmt->execute($params);
$totalItems = $countStmt->fetch()['total'];
$totalPages = ceil($totalItems / $itemsPerPage);

// Get paginated designations
$designationsQuery = "
    SELECT d.*, dept.name as department_name
    FROM designations d
    LEFT JOIN departments dept ON d.department_id = dept.id
    $whereClause
    ORDER BY d.name
    LIMIT $itemsPerPage OFFSET $offset
";

$designationsStmt = $pdo->prepare($designationsQuery);
$designationsStmt->execute($params);
$designations = $designationsStmt->fetchAll();

// Get departments for dropdown
$departments = $pdo->query("SELECT id, name FROM departments ORDER BY name")->fetchAll();
?>
<div class="container mt-4">
    <!-- Page Header with Search and Add Button -->
    <div class="row mb-4">
        <div class="col-md-6">
            <h2 class="mb-0">Designation Management</h2>
        </div>
        <div class="col-md-6 d-flex justify-content-end align-items-center gap-2">
            <!-- Search Bar -->
            <div class="input-group" style="max-width: 300px;">
                <input type="text" class="form-control" id="designationSearch" placeholder="Search designations..." aria-label="Search designations">
                <button class="btn btn-outline-secondary" type="button" id="clearDesignationSearch">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <!-- Add Button -->
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addDesignationModal">Add New Designation</button>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-striped">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Name</th>
                    <th>Department</th>
                    <th>Description</th>
                    <th>Created</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($designations as $desig): ?>
                    <tr>
                        <td><?php echo $desig['id']; ?></td>
                        <td><?php echo $desig['name']; ?></td>
                        <td><?php echo $desig['department_name'] ?: 'Not Assigned'; ?></td>
                        <td><?php echo $desig['description']; ?></td>
                        <td><?php echo formatDate($desig['created_at'], $pdo); ?></td>
                        <td>
                            <button class="btn btn-sm btn-warning" onclick="editDesignation(<?php echo $desig['id']; ?>)">Edit</button>
                            <a href="?delete=<?php echo $desig['id']; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Are you sure?')">Delete</a>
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
            <nav aria-label="Designations pagination">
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
                Showing <?php echo ($offset + 1) . ' to ' . min($offset + $itemsPerPage, $totalItems) . ' of ' . $totalItems; ?> designations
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
const designationSearchInput = document.getElementById('designationSearch');
designationSearchInput.addEventListener('keydown', function(event) {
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

document.getElementById('clearDesignationSearch').addEventListener('click', function() {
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
        document.getElementById('designationSearch').value = searchParam;
    }
});
</script>

<!-- Add Designation Modal -->
<div class="modal fade" id="addDesignationModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add New Designation</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" action="save_designation.php">
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="name" class="form-label">Designation Name *</label>
                        <input type="text" class="form-control" id="name" name="name" required>
                    </div>
                    <div class="mb-3">
                        <label for="department_id" class="form-label">Department</label>
                        <select class="form-control" id="department_id" name="department_id">
                            <option value="">Select Department</option>
                            <?php foreach ($departments as $dept): ?>
                                <option value="<?php echo $dept['id']; ?>"><?php echo $dept['name']; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="description" class="form-label">Description</label>
                        <textarea class="form-control" id="description" name="description" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Designation</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function editDesignation(id) {
    fetch(`get_designation.php?id=${id}`)
        .then(response => response.json())
        .then(data => {
            document.getElementById('name').value = data.name;
            document.getElementById('department_id').value = data.department_id;
            document.getElementById('description').value = data.description;
            document.querySelector('form').action = `save_designation.php?id=${id}`;
            new bootstrap.Modal(document.getElementById('addDesignationModal')).show();
        });
}
</script>

<?php
include '../includes/footer.php';
?>