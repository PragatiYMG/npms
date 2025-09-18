<?php
session_start();
require_once '../includes/db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header('Location: login.php');
    exit;
}

// Handle delete and restore BEFORE including header
if (isset($_GET['delete'])) {
    $id = $_GET['delete'];
    $stmt = $pdo->prepare("UPDATE clients SET deleted_at = NOW() WHERE id = ?");
    $stmt->execute([$id]);
    header('Location: clients.php');
    exit;
}

if (isset($_GET['restore'])) {
    $id = $_GET['restore'];
    $stmt = $pdo->prepare("UPDATE clients SET deleted_at = NULL WHERE id = ?");
    $stmt->execute([$id]);
    header('Location: clients.php');
    exit;
}

// Pagination settings
$itemsPerPage = 10;
$currentPage = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($currentPage - 1) * $itemsPerPage;

// Search functionality
$searchTerm = isset($_GET['search']) ? trim($_GET['search']) : '';

include '../includes/header.php';

// Add deleted_at column to clients table if it doesn't exist
try {
    $pdo->exec("ALTER TABLE clients ADD COLUMN deleted_at TIMESTAMP NULL DEFAULT NULL");
} catch (PDOException $e) {
    // Column might already exist, ignore error
}

// Build query with search and pagination
$whereClause = "";
$params = [];

if (!empty($searchTerm)) {
    $whereClause = "WHERE c.deleted_at IS NULL AND (c.name LIKE ? OR c.organization_name LIKE ? OR c.email LIKE ? OR c.contact_person LIKE ? OR u.name LIKE ?)";
    $searchParam = "%$searchTerm%";
    $params = [$searchParam, $searchParam, $searchParam, $searchParam, $searchParam];
} else {
    $whereClause = "WHERE c.deleted_at IS NULL";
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

// Get paginated clients
$clientsQuery = "
    SELECT c.*, u.name as manager_name
    FROM clients c
    LEFT JOIN users u ON c.manager_id = u.id
    $whereClause
    ORDER BY c.created_at DESC
    LIMIT $itemsPerPage OFFSET $offset
";

$clientsStmt = $pdo->prepare($clientsQuery);
$clientsStmt->execute($params);
$clients = $clientsStmt->fetchAll();

// Get managers for dropdown
$managers = $pdo->query("SELECT id, name FROM users WHERE role IN ('admin', 'manager')")->fetchAll();
?>
<div class="container mt-4">
    <!-- Page Header with Search and Add Button -->
    <div class="row mb-4">
        <div class="col-md-6">
            <h2 class="mb-0">Client Management</h2>
        </div>
        <div class="col-md-6 d-flex justify-content-end align-items-center gap-2">
            <!-- Search Bar -->
            <div class="input-group" style="max-width: 300px;">
                <input type="text" class="form-control" id="clientSearch" placeholder="Search clients..." aria-label="Search clients">
                <button class="btn btn-outline-secondary" type="button" id="clearClientSearch">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <!-- Add Button -->
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addClientModal">Add New Client</button>
            <!-- Deleted Clients Button -->
            <a href="deleted_clients.php" class="btn btn-outline-secondary">
                <i class="fas fa-trash-restore"></i> Deleted Clients
            </a>
        </div>
    </div>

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
                        <td>
                            <button class="btn btn-sm btn-info" onclick="viewClient(<?php echo $client['id']; ?>)">
                                <i class="fas fa-eye"></i> View
                            </button>
                            <button class="btn btn-sm btn-warning" onclick="editClient(<?php echo $client['id']; ?>)">
                                <i class="fas fa-edit"></i> Edit
                            </button>
                            <a href="?delete=<?php echo $client['id']; ?>" class="btn btn-sm btn-danger" onclick="return confirm('Are you sure you want to delete this client? This will mark the client as deleted but preserve associated data.')">
                                <i class="fas fa-trash"></i> Delete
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
            <nav aria-label="Clients pagination">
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
                Showing <?php echo ($offset + 1) . ' to ' . min($offset + $itemsPerPage, $totalItems) . ' of ' . $totalItems; ?> clients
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
const clientSearchInput = document.getElementById('clientSearch');
clientSearchInput.addEventListener('keydown', function(event) {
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

<!-- Add Client Modal -->
<div class="modal fade" id="addClientModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add New Client</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" action="save_client.php">
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="name" class="form-label">Client Name *</label>
                            <input type="text" class="form-control" id="name" name="name" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="organization_name" class="form-label">Organization Name</label>
                            <input type="text" class="form-control" id="organization_name" name="organization_name">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="email" class="form-label">Email</label>
                            <input type="email" class="form-control" id="email" name="email">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="phone" class="form-label">Phone</label>
                            <input type="text" class="form-control" id="phone" name="phone">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="contact_person" class="form-label">Contact Person</label>
                            <input type="text" class="form-control" id="contact_person" name="contact_person">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="manager_id" class="form-label">Client Manager</label>
                            <select class="form-control" id="manager_id" name="manager_id">
                                <option value="">Select Manager</option>
                                <?php foreach ($managers as $manager): ?>
                                    <option value="<?php echo $manager['id']; ?>"><?php echo $manager['name']; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="address" class="form-label">Address</label>
                        <textarea class="form-control" id="address" name="address" rows="3"></textarea>
                    </div>

                    <h6 class="mt-4 mb-3">Social Media Links</h6>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="facebook" class="form-label">
                                <i class="fab fa-facebook text-primary"></i> Facebook
                            </label>
                            <input type="url" class="form-control" id="facebook" name="facebook" placeholder="https://facebook.com/...">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="instagram" class="form-label">
                                <i class="fab fa-instagram text-danger"></i> Instagram
                            </label>
                            <input type="url" class="form-control" id="instagram" name="instagram" placeholder="https://instagram.com/...">
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="linkedin" class="form-label">
                                <i class="fab fa-linkedin text-primary"></i> LinkedIn
                            </label>
                            <input type="url" class="form-control" id="linkedin" name="linkedin" placeholder="https://linkedin.com/...">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="website" class="form-label">
                                <i class="fas fa-globe text-success"></i> Website
                            </label>
                            <input type="url" class="form-control" id="website" name="website" placeholder="https://...">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="youtube" class="form-label">
                            <i class="fab fa-youtube text-danger"></i> YouTube
                        </label>
                        <input type="url" class="form-control" id="youtube" name="youtube" placeholder="https://youtube.com/...">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Client</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function viewClient(id) {
    // Load client data and display in view modal
    fetch(`get_client.php?id=${id}`)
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

            const modalContent = `
                <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title">Client Details</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <div class="row">
                                <div class="col-md-6">
                                    <h6>Basic Information</h6>
                                    <p><strong>Name:</strong> ${data.name}</p>
                                    <p><strong>Organization:</strong> ${data.organization_name || 'N/A'}</p>
                                    <p><strong>Email:</strong> ${data.email || 'N/A'}</p>
                                    <p><strong>Phone:</strong> ${data.phone || 'N/A'}</p>
                                    <p><strong>Contact Person:</strong> ${data.contact_person || 'N/A'}</p>
                                    <p><strong>Manager:</strong> ${data.manager_name || 'Not Assigned'}</p>
                                </div>
                                <div class="col-md-6">
                                    <h6>Additional Information</h6>
                                    <p><strong>Address:</strong> ${data.address || 'N/A'}</p>
                                    <p><strong>Created:</strong> ${new Date(data.created_at).toLocaleDateString()}</p>
                                </div>
                            </div>

                            <h6 class="mt-4">Social Media Links</h6>
                            <div class="row">
                                <div class="col-md-6">
                                    ${data.facebook ? `<p><i class="fab fa-facebook text-primary"></i> <a href="${data.facebook}" target="_blank">Facebook</a></p>` : ''}
                                    ${data.instagram ? `<p><i class="fab fa-instagram text-danger"></i> <a href="${data.instagram}" target="_blank">Instagram</a></p>` : ''}
                                    ${data.linkedin ? `<p><i class="fab fa-linkedin text-primary"></i> <a href="${data.linkedin}" target="_blank">LinkedIn</a></p>` : ''}
                                </div>
                                <div class="col-md-6">
                                    ${data.website ? `<p><i class="fas fa-globe text-success"></i> <a href="${data.website}" target="_blank">Website</a></p>` : ''}
                                    ${data.youtube ? `<p><i class="fab fa-youtube text-danger"></i> <a href="${data.youtube}" target="_blank">YouTube</a></p>` : ''}
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                            <button type="button" class="btn btn-warning" onclick="editClient(${id})" data-bs-dismiss="modal">Edit Client</button>
                        </div>
                    </div>
                </div>
            `;

            // Create or update the view modal
            let viewModal = document.getElementById('viewClientModal');
            if (!viewModal) {
                viewModal = document.createElement('div');
                viewModal.className = 'modal fade';
                viewModal.id = 'viewClientModal';
                viewModal.setAttribute('tabindex', '-1');
                document.body.appendChild(viewModal);
            }
            viewModal.innerHTML = modalContent;

            // Initialize and show the modal
            const modal = new bootstrap.Modal(viewModal);
            modal.show();
        })
        .catch(error => {
            console.error('Error loading client details:', error);
            alert('Error loading client details: ' + error.message);
        });
}

function editClient(id) {
    // Load client data and populate modal for editing
    fetch(`get_client.php?id=${id}`)
        .then(response => response.json())
        .then(data => {
            document.getElementById('name').value = data.name;
            document.getElementById('organization_name').value = data.organization_name || '';
            document.getElementById('email').value = data.email;
            document.getElementById('phone').value = data.phone;
            document.getElementById('contact_person').value = data.contact_person;
            document.getElementById('address').value = data.address;
            document.getElementById('facebook').value = data.facebook || '';
            document.getElementById('instagram').value = data.instagram || '';
            document.getElementById('linkedin').value = data.linkedin || '';
            document.getElementById('website').value = data.website || '';
            document.getElementById('youtube').value = data.youtube || '';
            document.getElementById('manager_id').value = data.manager_id;
            document.querySelector('form').action = `save_client.php?id=${id}`;
            new bootstrap.Modal(document.getElementById('addClientModal')).show();
        });
}
</script>

<?php
include '../includes/footer.php';
?>