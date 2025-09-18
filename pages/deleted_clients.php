<?php
session_start();
require_once '../includes/db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header('Location: login.php');
    exit;
}

// Handle restore BEFORE including header
if (isset($_GET['restore'])) {
    $id = $_GET['restore'];
    $stmt = $pdo->prepare("UPDATE clients SET deleted_at = NULL WHERE id = ?");
    $stmt->execute([$id]);
    header('Location: deleted_clients.php');
    exit;
}

// Pagination settings
$itemsPerPage = 10;
$currentPage = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($currentPage - 1) * $itemsPerPage;

// Search functionality
$searchTerm = isset($_GET['search']) ? trim($_GET['search']) : '';

// Build query with search and pagination
$whereClause = "WHERE c.deleted_at IS NOT NULL";
$params = [];

if (!empty($searchTerm)) {
    $whereClause .= " AND (c.name LIKE ? OR c.organization_name LIKE ? OR c.email LIKE ? OR c.contact_person LIKE ? OR u.name LIKE ?)";
    $searchParam = "%$searchTerm%";
    $params = [$searchParam, $searchParam, $searchParam, $searchParam, $searchParam];
}

// Get total count for pagination
$countQuery = "
    SELECT COUNT(*) as total
    FROM clients c
    LEFT JOIN users u ON c.manager_id = u.id
    $whereClause
";
$countStmt = $pdo->prepare($countQuery);
$countStmt->execute($params);
$totalItems = $countStmt->fetch()['total'];
$totalPages = ceil($totalItems / $itemsPerPage);

// Get paginated deleted clients
$clientsQuery = "
    SELECT c.*, u.name as manager_name
    FROM clients c
    LEFT JOIN users u ON c.manager_id = u.id
    $whereClause
    ORDER BY c.deleted_at DESC
    LIMIT $itemsPerPage OFFSET $offset
";

$clientsStmt = $pdo->prepare($clientsQuery);
$clientsStmt->execute($params);
$clients = $clientsStmt->fetchAll();

include '../includes/header.php';
?>

<div class="container mt-4">
    <!-- Page Header with Search and Back Button -->
    <div class="row mb-4">
        <div class="col-md-6">
            <h2 class="mb-0">Deleted Clients</h2>
            <p class="text-muted">Manage soft-deleted clients</p>
        </div>
        <div class="col-md-6 d-flex justify-content-end align-items-center gap-2">
            <!-- Search Bar -->
            <div class="input-group" style="max-width: 300px;">
                <input type="text" class="form-control" id="clientSearch" placeholder="Search deleted clients..." aria-label="Search deleted clients">
                <button class="btn btn-outline-secondary" type="button" id="clearClientSearch">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <!-- Back Button -->
            <a href="clients.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left"></i> Back to Clients
            </a>
        </div>
    </div>

    <?php if (empty($clients)): ?>
        <div class="alert alert-info">
            <i class="fas fa-info-circle"></i> No deleted clients found.
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-striped">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Organization</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Contact Person</th>
                        <th>Manager</th>
                        <th>Deleted Date</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($clients as $client): ?>
                        <tr>
                            <td><?php echo $client['id']; ?></td>
                            <td><?php echo $client['name']; ?></td>
                            <td><?php echo $client['organization_name'] ?: '-'; ?></td>
                            <td><?php echo $client['email']; ?></td>
                            <td><?php echo $client['phone']; ?></td>
                            <td><?php echo $client['contact_person']; ?></td>
                            <td><?php echo $client['manager_name'] ?: 'Not Assigned'; ?></td>
                            <td><?php echo date('M d, Y H:i', strtotime($client['deleted_at'])); ?></td>
                            <td>
                                <a href="?restore=<?php echo $client['id']; ?>" class="btn btn-sm btn-success" onclick="return confirm('Are you sure you want to restore this client?')">
                                    <i class="fas fa-undo"></i> Restore
                                </a>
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
                <nav aria-label="Deleted clients pagination">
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
                    Showing <?php echo ($offset + 1) . ' to ' . min($offset + $itemsPerPage, $totalItems) . ' of ' . $totalItems; ?> deleted clients
                    <?php if (!empty($searchTerm)): ?>
                        (filtered by: "<?php echo htmlspecialchars($searchTerm); ?>")
                    <?php endif; ?>
                </p>
            </div>
        </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<script>
// Search functionality - trigger on Enter key
const deletedClientSearchInput = document.getElementById('clientSearch');
deletedClientSearchInput.addEventListener('keydown', function(event) {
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

document.getElementById('clearClientSearch').addEventListener('click', function() {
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
        document.getElementById('clientSearch').value = searchParam;
    }
});
</script>

<?php
include '../includes/footer.php';
?>