<?php
session_start();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$user = $pdo->prepare("
    SELECT u.*, d.name as department_name, des.name as designation_name
    FROM users u
    LEFT JOIN departments d ON u.department_id = d.id
    LEFT JOIN designations des ON u.designation_id = des.id
    WHERE u.id = ?
");
$user->execute([$user_id]);
$user = $user->fetch();

$message = '';
$message_type = '';

// Handle success messages
if (isset($_GET['success'])) {
    $message = 'Ticket submitted successfully!';
    $message_type = 'success';
}

// Handle password change
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['change_password'])) {
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];

    if (!password_verify($current_password, $user['password'])) {
        $message = 'Current password is incorrect.';
        $message_type = 'danger';
    } elseif ($new_password !== $confirm_password) {
        $message = 'New passwords do not match.';
        $message_type = 'danger';
    } elseif (strlen($new_password) < 6) {
        $message = 'New password must be at least 6 characters long.';
        $message_type = 'danger';
    } else {
        $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
        $stmt->execute([$hashed_password, $user_id]);
        $message = 'Password changed successfully!';
        $message_type = 'success';
    }
}

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_profile'])) {
    $first_name = $_POST['first_name'];
    $last_name = $_POST['last_name'];
    $phone = $_POST['phone'];
    $address = $_POST['address'];

    $stmt = $pdo->prepare("UPDATE users SET first_name = ?, last_name = ?, phone = ?, address = ? WHERE id = ?");
    $stmt->execute([$first_name, $last_name, $phone, $address, $user_id]);

    $message = 'Profile updated successfully!';
    $message_type = 'success';

    // Refresh user data
    $user = $pdo->prepare("
        SELECT u.*, d.name as department_name, des.name as designation_name
        FROM users u
        LEFT JOIN departments d ON u.department_id = d.id
        LEFT JOIN designations des ON u.designation_id = des.id
        WHERE u.id = ?
    ");
    $user->execute([$user_id]);
    $user = $user->fetch();
}

include __DIR__ . '/../includes/header.php';
?>

<div class="container mt-4">
    <div class="row">
        <div class="col-md-4">
            <div class="card">
                <div class="card-header">
                    <h5>Profile Information</h5>
                </div>
                <div class="card-body text-center">
                    <div class="mb-3">
                        <i class="fas fa-user-circle fa-4x text-primary"></i>
                    </div>
                    <h5><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></h5>
                    <p class="text-muted"><?php echo htmlspecialchars($user['email']); ?></p>
                    <p class="badge bg-primary"><?php echo ucfirst($user['role']); ?></p>
                    <?php if ($user['department_name']): ?>
                        <p class="mt-2"><strong>Department:</strong> <?php echo htmlspecialchars($user['department_name']); ?></p>
                    <?php endif; ?>
                    <?php if ($user['designation_name']): ?>
                        <p><strong>Designation:</strong> <?php echo htmlspecialchars($user['designation_name']); ?></p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-md-8">
            <?php if ($message): ?>
                <div class="alert alert-<?php echo $message_type; ?>"><?php echo $message; ?></div>
            <?php endif; ?>

            <!-- Profile Update Tab -->
            <div class="card mb-4">
                <div class="card-header">
                    <ul class="nav nav-tabs card-header-tabs" id="profileTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active" id="profile-tab" data-bs-toggle="tab" data-bs-target="#profile" type="button" role="tab">Profile</button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="password-tab" data-bs-toggle="tab" data-bs-target="#password" type="button" role="tab">Change Password</button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="support-tab" data-bs-toggle="tab" data-bs-target="#support" type="button" role="tab">Support</button>
                        </li>
                    </ul>
                </div>
                <div class="card-body">
                    <div class="tab-content" id="profileTabsContent">
                        <!-- Profile Update Tab -->
                        <div class="tab-pane fade show active" id="profile" role="tabpanel">
                            <h6>Update Profile Information</h6>
                            <form method="post">
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="first_name" class="form-label">First Name</label>
                                        <input type="text" class="form-control" id="first_name" name="first_name" value="<?php echo htmlspecialchars($user['first_name']); ?>" required>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="last_name" class="form-label">Last Name</label>
                                        <input type="text" class="form-control" id="last_name" name="last_name" value="<?php echo htmlspecialchars($user['last_name']); ?>" required>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label for="phone" class="form-label">Phone</label>
                                    <input type="text" class="form-control" id="phone" name="phone" value="<?php echo htmlspecialchars($user['phone']); ?>">
                                </div>
                                <div class="mb-3">
                                    <label for="address" class="form-label">Address</label>
                                    <textarea class="form-control" id="address" name="address" rows="3"><?php echo htmlspecialchars($user['address']); ?></textarea>
                                </div>
                                <button type="submit" name="update_profile" class="btn btn-primary">Update Profile</button>
                            </form>
                        </div>

                        <!-- Password Change Tab -->
                        <div class="tab-pane fade" id="password" role="tabpanel">
                            <h6>Change Password</h6>
                            <form method="post">
                                <div class="mb-3">
                                    <label for="current_password" class="form-label">Current Password</label>
                                    <input type="password" class="form-control" id="current_password" name="current_password" required>
                                </div>
                                <div class="mb-3">
                                    <label for="new_password" class="form-label">New Password</label>
                                    <input type="password" class="form-control" id="new_password" name="new_password" required minlength="6">
                                    <div class="form-text">Password must be at least 6 characters long.</div>
                                </div>
                                <div class="mb-3">
                                    <label for="confirm_password" class="form-label">Confirm New Password</label>
                                    <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                                </div>
                                <button type="submit" name="change_password" class="btn btn-primary">Change Password</button>
                            </form>
                        </div>

                        <!-- Support Tab -->
                        <div class="tab-pane fade" id="support" role="tabpanel">
                            <h6>Raise a Support Ticket</h6>
                            <form method="post" action="submit_ticket.php">
                                <div class="mb-3">
                                    <label for="ticket_subject" class="form-label">Subject</label>
                                    <input type="text" class="form-control" id="ticket_subject" name="subject" required>
                                </div>
                                <div class="mb-3">
                                    <label for="ticket_category" class="form-label">Category</label>
                                    <select class="form-control" id="ticket_category" name="category" required>
                                        <option value="">Select Category</option>
                                        <option value="technical">Technical Issue</option>
                                        <option value="account">Account Issue</option>
                                        <option value="punch">Punch System</option>
                                        <option value="project">Project Related</option>
                                        <option value="other">Other</option>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label for="ticket_message" class="form-label">Message</label>
                                    <textarea class="form-control" id="ticket_message" name="message" rows="5" required placeholder="Describe your concern or issue..."></textarea>
                                </div>
                                <button type="submit" class="btn btn-primary">Submit Ticket</button>
                            </form>

                            <hr>
                            <h6>My Support Tickets</h6>
                            <div class="table-responsive">
                                <table class="table table-sm table-hover">
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th>Subject</th>
                                            <th>Category</th>
                                            <th>Status</th>
                                            <th>Replies</th>
                                            <th>Last Update</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $tickets = $pdo->prepare("
                                            SELECT st.*,
                                                   (SELECT COUNT(*) FROM support_replies sr WHERE sr.ticket_id = st.id) as reply_count,
                                                   (SELECT sr.created_at FROM support_replies sr WHERE sr.ticket_id = st.id ORDER BY sr.created_at DESC LIMIT 1) as last_reply_date
                                            FROM support_tickets st
                                            WHERE st.user_id = ?
                                            ORDER BY st.updated_at DESC LIMIT 10
                                        ");
                                        $tickets->execute([$user_id]);
                                        while ($ticket = $tickets->fetch()):
                                        ?>
                                            <tr>
                                                <td><?php echo $ticket['id']; ?></td>
                                                <td><?php echo htmlspecialchars($ticket['subject']); ?></td>
                                                <td><?php echo ucfirst($ticket['category']); ?></td>
                                                <td>
                                                    <span class="badge bg-<?php
                                                        echo $ticket['status'] == 'open' ? 'danger' :
                                                             ($ticket['status'] == 'in_progress' ? 'warning' :
                                                              ($ticket['status'] == 'resolved' ? 'success' : 'secondary'));
                                                    ?>">
                                                        <?php echo ucfirst(str_replace('_', ' ', $ticket['status'])); ?>
                                                    </span>
                                                </td>
                                                <td><?php echo $ticket['reply_count']; ?></td>
                                                <td><?php echo formatDateTime($ticket['last_reply_date'] ?: $ticket['updated_at'], $pdo); ?></td>
                                                <td>
                                                    <button class="btn btn-sm btn-outline-primary" onclick="viewTicketConversation(<?php echo $ticket['id']; ?>)">
                                                        <i class="fas fa-eye"></i> View
                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Ticket Conversation Modal -->
<div class="modal fade" id="ticketConversationModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="ticketConversationTitle">Ticket Conversation</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="ticketConversationBody">
                <!-- Content will be loaded here -->
            </div>
        </div>
    </div>
</div>

<script>
// Handle tab switching based on URL parameters
document.addEventListener('DOMContentLoaded', function() {
    const urlParams = new URLSearchParams(window.location.search);
    const tab = urlParams.get('tab');

    if (tab) {
        // Remove active class from all tabs
        document.querySelectorAll('.nav-link').forEach(link => link.classList.remove('active'));
        document.querySelectorAll('.tab-pane').forEach(pane => pane.classList.remove('show', 'active'));

        // Add active class to the specified tab
        const tabLink = document.getElementById(tab + '-tab');
        const tabPane = document.getElementById(tab);

        if (tabLink && tabPane) {
            tabLink.classList.add('active');
            tabPane.classList.add('show', 'active');
        }
    }
});

function viewTicketConversation(ticketId) {
    // Load ticket conversation via AJAX
    fetch(`get_ticket_details.php?id=${ticketId}`)
        .then(response => response.json())
        .then(data => {
            if (data.error) {
                alert('Error: ' + data.error);
                return;
            }

            let content = `
                <div class="mb-3">
                    <h6>Ticket #${data.ticket.id} - ${data.ticket.subject}</h6>
                    <div class="row">
                        <div class="col-md-6">
                            <strong>Category:</strong> ${data.ticket.category}<br>
                            <strong>Status:</strong> <span class="badge bg-${data.ticket.status == 'open' ? 'danger' : (data.ticket.status == 'in_progress' ? 'warning' : 'success')}">${data.ticket.status.replace('_', ' ')}</span><br>
                            <strong>Created:</strong> ${new Date(data.ticket.created_at).toLocaleString()}
                        </div>
                        <div class="col-md-6">
                            <strong>Priority:</strong> ${data.ticket.priority}<br>
                            <strong>Last Updated:</strong> ${new Date(data.ticket.updated_at).toLocaleString()}
                        </div>
                    </div>
                </div>

                <div class="card mb-3">
                    <div class="card-header">
                        <strong>Your Original Message</strong>
                    </div>
                    <div class="card-body">
                        <p class="mb-0">${data.ticket.message.replace(/\n/g, '<br>')}</p>
                    </div>
                </div>

                <h6>Conversation</h6>
                <div class="conversation-thread">
            `;

            if (data.replies.length === 0) {
                content += '<p class="text-muted">No replies yet. Our support team will respond soon.</p>';
            } else {
                data.replies.forEach(reply => {
                    content += `
                        <div class="card mb-2 ${reply.is_admin_reply ? 'border-primary' : 'border-secondary'}">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-start">
                                    <div>
                                        <strong>${reply.user_name}</strong>
                                        ${reply.is_admin_reply ? '<span class="badge bg-primary ms-2">Support Team</span>' : ''}
                                    </div>
                                    <small class="text-muted">${new Date(reply.created_at).toLocaleString()}</small>
                                </div>
                                <div class="mt-2">${reply.message.replace(/\n/g, '<br>')}</div>
                            </div>
                        </div>
                    `;
                });
            }

            content += `
                </div>

                <div class="mt-3">
                    <button type="button" class="btn btn-primary" onclick="replyToTicket(${data.ticket.id}, '${data.ticket.subject.replace(/'/g, "\\'")}')">
                        <i class="fas fa-reply"></i> Reply to this ticket
                    </button>
                </div>
            `;

            document.getElementById('ticketConversationTitle').textContent = `Ticket #${data.ticket.id} - ${data.ticket.subject}`;
            document.getElementById('ticketConversationBody').innerHTML = content;
            new bootstrap.Modal(document.getElementById('ticketConversationModal')).show();
        })
        .catch(error => {
            console.error('Error loading ticket conversation:', error);
            alert('Failed to load ticket conversation');
        });
}

function replyToTicket(ticketId, subject) {
    // Switch to support tab and scroll to form
    document.querySelectorAll('.nav-link').forEach(link => link.classList.remove('active'));
    document.querySelectorAll('.tab-pane').forEach(pane => pane.classList.remove('show', 'active'));

    const supportTab = document.getElementById('support-tab');
    const supportPane = document.getElementById('support');

    if (supportTab && supportPane) {
        supportTab.classList.add('active');
        supportPane.classList.add('show', 'active');

        // Pre-fill the subject
        document.getElementById('ticket_subject').value = `Re: ${subject}`;
        document.getElementById('ticket_message').focus();

        // Close the modal
        bootstrap.Modal.getInstance(document.getElementById('ticketConversationModal')).hide();
    }
}
</script>

<?php
include __DIR__ . '/../includes/footer.php';
?>