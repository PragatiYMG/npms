<?php
session_start();
require_once '../includes/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$message = '';
$message_type = '';

// Handle save note
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['save_note'])) {
    $title = $_POST['title'];
    $content = $_POST['content'];

    // Check if user already has notes
    $stmt = $pdo->prepare("SELECT id FROM user_notes WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $existing = $stmt->fetch();

    if ($existing) {
        // Update existing notes
        $stmt = $pdo->prepare("UPDATE user_notes SET title = ?, content = ? WHERE user_id = ?");
        $stmt->execute([$title, $content, $user_id]);
    } else {
        // Create new notes
        $stmt = $pdo->prepare("INSERT INTO user_notes (user_id, title, content) VALUES (?, ?, ?)");
        $stmt->execute([$user_id, $title, $content]);
    }

    $message = 'Notes saved successfully!';
    $message_type = 'success';
}

// Load user's notes
$stmt = $pdo->prepare("SELECT * FROM user_notes WHERE user_id = ?");
$stmt->execute([$user_id]);
$notes = $stmt->fetch();

include '../includes/header.php';
?>

<div class="container mt-4">
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h4 class="mb-0">
                        <i class="fas fa-sticky-note"></i> My Notepad
                    </h4>
                    <small class="text-muted">
                        <?php echo $notes ? 'Last updated: ' . formatDateTime($notes['updated_at'], $pdo, 'M d, Y H:i') : 'No notes yet'; ?>
                    </small>
                </div>
                <div class="card-body">
                    <?php if ($message): ?>
                        <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
                            <i class="fas fa-<?php echo $message_type == 'success' ? 'check-circle' : 'exclamation-circle'; ?>"></i>
                            <?php echo $message; ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <form method="post" id="notesForm">
                        <div class="mb-3">
                            <label for="title" class="form-label">
                                <i class="fas fa-heading"></i> Note Title
                            </label>
                            <input type="text" class="form-control" id="title" name="title"
                                   value="<?php echo htmlspecialchars($notes['title'] ?? 'My Notes'); ?>"
                                   placeholder="Enter a title for your notes" maxlength="255">
                        </div>

                        <div class="mb-3">
                            <label for="content" class="form-label">
                                <i class="fas fa-edit"></i> Notes Content
                            </label>
                            <textarea class="form-control" id="content" name="content" rows="15"
                                      placeholder="Write your notes here..."><?php echo htmlspecialchars($notes['content'] ?? ''); ?></textarea>
                            <div class="form-text">
                                <small class="text-muted">
                                    <i class="fas fa-info-circle"></i>
                                    Your notes are automatically saved and private to you only.
                                </small>
                            </div>
                        </div>

                        <div class="d-flex justify-content-between align-items-center">
                            <div class="d-flex gap-2">
                                <button type="submit" name="save_note" class="btn btn-primary">
                                    <i class="fas fa-save"></i> Save Notes
                                </button>
                                <button type="button" class="btn btn-outline-secondary" onclick="clearNotes()">
                                    <i class="fas fa-trash"></i> Clear All
                                </button>
                            </div>

                            <div class="text-muted small">
                                <span id="charCount">0</span> characters
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Quick Actions Card -->
            <div class="card mt-4">
                <div class="card-header">
                    <h6 class="mb-0">
                        <i class="fas fa-bolt"></i> Quick Actions
                    </h6>
                </div>
                <div class="card-body">
                    <div class="row g-2">
                        <div class="col-md-3">
                            <button class="btn btn-outline-primary btn-sm w-100" onclick="insertTemplate('todo')">
                                <i class="fas fa-list-check"></i> Todo List
                            </button>
                        </div>
                        <div class="col-md-3">
                            <button class="btn btn-outline-success btn-sm w-100" onclick="insertTemplate('meeting')">
                                <i class="fas fa-users"></i> Meeting Notes
                            </button>
                        </div>
                        <div class="col-md-3">
                            <button class="btn btn-outline-info btn-sm w-100" onclick="insertTemplate('reminder')">
                                <i class="fas fa-bell"></i> Reminder
                            </button>
                        </div>
                        <div class="col-md-3">
                            <button class="btn btn-outline-warning btn-sm w-100" onclick="insertTemplate('idea')">
                                <i class="fas fa-lightbulb"></i> Idea
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Character counter
document.getElementById('content').addEventListener('input', function() {
    document.getElementById('charCount').textContent = this.value.length;
});

// Initialize character count on page load
document.addEventListener('DOMContentLoaded', function() {
    document.getElementById('charCount').textContent = document.getElementById('content').value.length;
});

// Clear notes confirmation
function clearNotes() {
    if (confirm('Are you sure you want to clear all your notes? This action cannot be undone.')) {
        document.getElementById('title').value = 'My Notes';
        document.getElementById('content').value = '';
        document.getElementById('charCount').textContent = '0';
    }
}

// Insert templates
function insertTemplate(type) {
    const textarea = document.getElementById('content');
    const currentContent = textarea.value;
    const now = new Date();
    const timestamp = now.toLocaleString();

    let template = '';

    switch(type) {
        case 'todo':
            template = `\n\n--- TODO LIST (${timestamp}) ---\n☐ Task 1\n☐ Task 2\n☐ Task 3\n`;
            break;
        case 'meeting':
            template = `\n\n--- MEETING NOTES (${timestamp}) ---\nAttendees: \nAgenda: \nDiscussion: \nAction Items: \n`;
            break;
        case 'reminder':
            template = `\n\n--- REMINDER (${timestamp}) ---\n⚠️ Important: \nDue Date: \nPriority: High/Medium/Low\n`;
            break;
        case 'idea':
            template = `\n\n--- IDEA (${timestamp}) ---\n💡 Idea: \nDetails: \nPotential Impact: \nNext Steps: \n`;
            break;
    }

    textarea.value = currentContent + template;
    textarea.scrollTop = textarea.scrollHeight;
    document.getElementById('charCount').textContent = textarea.value.length;
}

// Auto-save functionality (optional)
let autoSaveTimer;
document.getElementById('content').addEventListener('input', function() {
    clearTimeout(autoSaveTimer);
    autoSaveTimer = setTimeout(function() {
        // Could implement auto-save here if desired
        console.log('Content changed - auto-save could be implemented here');
    }, 2000);
});
</script>

<style>
.card {
    box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
}

.form-control:focus {
    border-color: #007bff;
    box-shadow: 0 0 0 0.2rem rgba(0, 123, 255, 0.25);
}

.btn-outline-primary:hover,
.btn-outline-success:hover,
.btn-outline-info:hover,
.btn-outline-warning:hover {
    transform: translateY(-1px);
    transition: all 0.2s ease;
}

#charCount {
    font-weight: 500;
    color: #6c757d;
}
</style>

<?php
include '../includes/footer.php';
?>