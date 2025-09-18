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

include '../includes/header.php';

// Get calendar events
$events_query = "
    SELECT ce.*, u.name as created_by_name, d.name as department_name
    FROM calendar_events ce
    LEFT JOIN users u ON ce.created_by = u.id
    LEFT JOIN departments d ON ce.department_id = d.id
    WHERE ce.is_public = TRUE
";

// If not admin/manager, only show events for their department or public events
if ($user_role != 'admin' && $user_role != 'manager') {
    // Get user's department
    $user_dept = $pdo->prepare("SELECT department_id FROM users WHERE id = ?");
    $user_dept->execute([$user_id]);
    $dept = $user_dept->fetch();

    if ($dept && $dept['department_id']) {
        $events_query .= " AND (ce.department_id IS NULL OR ce.department_id = " . $dept['department_id'] . ")";
    } else {
        $events_query .= " AND ce.department_id IS NULL";
    }
}

$events_query .= " ORDER BY ce.event_date, ce.start_time";
$events_stmt = $pdo->query($events_query);
$events = $events_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get task due dates for calendar
$tasks_query = "
    SELECT t.id, t.name, t.due_date, t.status, t.priority, p.name as project_name, u.name as assigned_user_name
    FROM tasks t
    LEFT JOIN projects p ON t.project_id = p.id
    LEFT JOIN users u ON t.assigned_to = u.id
    WHERE t.due_date IS NOT NULL
";

// Filter tasks based on user role
if ($user_role != 'admin' && $user_role != 'manager') {
    $tasks_query .= " AND t.assigned_to = ?";
    $tasks_stmt = $pdo->prepare($tasks_query);
    $tasks_stmt->execute([$user_id]);
} else {
    $tasks_stmt = $pdo->query($tasks_query);
}

$tasks = $tasks_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get departments for admin event creation
$departments = [];
if ($user_role == 'admin' || $user_role == 'manager') {
    $departments = $pdo->query("SELECT id, name FROM departments ORDER BY name")->fetchAll();
}
?>

<div class="container mt-4">
    <div class="row">
        <div class="col-md-8">
            <h2><i class="fas fa-calendar-alt"></i> Organization Calendar</h2>
            <p class="text-muted">View important dates, events, and task deadlines</p>
        </div>
        <div class="col-md-4 text-end">
            <?php if ($user_role == 'admin' || $user_role == 'manager'): ?>
                <button class="btn btn-primary me-2" data-bs-toggle="modal" data-bs-target="#createEventModal">
                    <i class="fas fa-plus"></i> Add Event
                </button>
            <?php endif; ?>
            <div class="btn-group">
                <button class="btn btn-outline-secondary" onclick="changeView('month')">Month</button>
                <button class="btn btn-outline-secondary" onclick="changeView('week')">Week</button>
                <button class="btn btn-outline-secondary" onclick="changeView('day')">Day</button>
            </div>
        </div>
    </div>

    <!-- Calendar Container -->
    <div class="row mt-4">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <div id="calendar" style="height: 700px;"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Legend -->
    <div class="row mt-3">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h6>Legend</h6>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-3">
                            <h6>Event Types:</h6>
                            <div><span class="badge bg-danger">Holiday</span></div>
                            <div><span class="badge bg-primary">Meeting</span></div>
                            <div><span class="badge bg-warning">Training</span></div>
                            <div><span class="badge bg-info">Announcement</span></div>
                        </div>
                        <div class="col-md-3">
                            <h6>Task Priorities:</h6>
                            <div><span class="badge bg-secondary">Low</span></div>
                            <div><span class="badge bg-warning">Medium</span></div>
                            <div><span class="badge bg-danger">High</span></div>
                            <div><span class="badge bg-dark">Urgent</span></div>
                        </div>
                        <div class="col-md-3">
                            <h6>Task Status:</h6>
                            <div><span class="badge bg-light text-dark">Pending</span></div>
                            <div><span class="badge bg-primary">In Progress</span></div>
                            <div><span class="badge bg-success">Completed</span></div>
                            <div><span class="badge bg-warning">Reopened</span></div>
                        </div>
                        <div class="col-md-3">
                            <h6>Quick Actions:</h6>
                            <button class="btn btn-sm btn-outline-primary me-1" onclick="today()">Today</button>
                            <button class="btn btn-sm btn-outline-secondary" onclick="refreshCalendar()">Refresh</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Create Event Modal -->
<?php if ($user_role == 'admin' || $user_role == 'manager'): ?>
<div class="modal fade" id="createEventModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Create Calendar Event</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="createEventForm">
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-8 mb-3">
                            <label for="eventTitle" class="form-label">Event Title *</label>
                            <input type="text" class="form-control" id="eventTitle" name="title" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label for="eventType" class="form-label">Event Type</label>
                            <select class="form-control" id="eventType" name="event_type">
                                <option value="meeting">Meeting</option>
                                <option value="holiday">Holiday</option>
                                <option value="training">Training</option>
                                <option value="deadline">Deadline</option>
                                <option value="announcement">Announcement</option>
                                <option value="other">Other</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="eventDescription" class="form-label">Description</label>
                        <textarea class="form-control" id="eventDescription" name="description" rows="3"></textarea>
                    </div>
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label for="eventDate" class="form-label">Date *</label>
                            <input type="date" class="form-control" id="eventDate" name="event_date" required>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label for="startTime" class="form-label">Start Time</label>
                            <input type="time" class="form-control" id="startTime" name="start_time">
                        </div>
                        <div class="col-md-3 mb-3">
                            <label for="endTime" class="form-label">End Time</label>
                            <input type="time" class="form-control" id="endTime" name="end_time">
                        </div>
                        <div class="col-md-2 mb-3 d-flex align-items-end">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="isAllDay" name="is_all_day">
                                <label class="form-check-label" for="isAllDay">
                                    All Day
                                </label>
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label for="eventPriority" class="form-label">Priority</label>
                            <select class="form-control" id="eventPriority" name="priority">
                                <option value="low">Low</option>
                                <option value="medium" selected>Medium</option>
                                <option value="high">High</option>
                                <option value="urgent">Urgent</option>
                            </select>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label for="department" class="form-label">Department</label>
                            <select class="form-control" id="department" name="department_id">
                                <option value="">All Departments</option>
                                <?php foreach ($departments as $dept): ?>
                                    <option value="<?php echo $dept['id']; ?>"><?php echo $dept['name']; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4 mb-3 d-flex align-items-end">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="isPublic" name="is_public" checked>
                                <label class="form-check-label" for="isPublic">
                                    Public Event
                                </label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create Event</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Event Details Modal -->
<div class="modal fade" id="eventDetailsModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="eventModalTitle">Event Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="eventModalBody">
                <!-- Event details will be loaded here -->
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/index.global.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const calendarEl = document.getElementById('calendar');
    const calendar = new FullCalendar.Calendar(calendarEl, {
        initialView: 'dayGridMonth',
        headerToolbar: {
            left: 'prev,next today',
            center: 'title',
            right: 'dayGridMonth,timeGridWeek,timeGridDay'
        },
        events: function(fetchInfo, successCallback, failureCallback) {
            // Fetch events from server
            fetch('get_calendar_events.php')
                .then(response => response.json())
                .then(data => {
                    successCallback(data);
                })
                .catch(error => {
                    console.error('Error fetching calendar events:', error);
                    failureCallback(error);
                });
        },
        eventClick: function(info) {
            showEventDetails(info.event);
        },
        dayMaxEvents: 3,
        moreLinkClick: 'popover'
    });

    calendar.render();

    // Handle all-day checkbox
    document.getElementById('isAllDay').addEventListener('change', function() {
        const startTime = document.getElementById('startTime');
        const endTime = document.getElementById('endTime');
        if (this.checked) {
            startTime.value = '';
            endTime.value = '';
            startTime.disabled = true;
            endTime.disabled = true;
        } else {
            startTime.disabled = false;
            endTime.disabled = false;
        }
    });

    // Handle form submission
    document.getElementById('createEventForm').addEventListener('submit', function(e) {
        e.preventDefault();

        const formData = new FormData(this);
        formData.append('action', 'create_event');

        fetch('save_calendar_event.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert('Event created successfully!');
                location.reload();
            } else {
                alert('Error: ' + data.message);
            }
        })
        .catch(error => {
            alert('Error creating event');
            console.error(error);
        });
    });
});

function getEventColor(eventType) {
    const colors = {
        'holiday': '#dc3545',
        'meeting': '#007bff',
        'training': '#ffc107',
        'deadline': '#fd7e14',
        'announcement': '#17a2b8',
        'other': '#6c757d'
    };
    return colors[eventType] || colors['other'];
}

function getTaskColor(status, priority) {
    if (status === 'completed') return '#28a745';
    if (status === 'reopened') return '#ffc107';
    if (status === 'in_progress') return '#007bff';
    if (priority === 'urgent') return '#dc3545';
    if (priority === 'high') return '#fd7e14';
    if (priority === 'medium') return '#ffc107';
    return '#6c757d';
}

function showEventDetails(event) {
    const props = event.extendedProps;
    let content = '';

    if (props.type === 'event') {
        content = `
            <h6>${event.title}</h6>
            <p><strong>Type:</strong> ${props.eventType.charAt(0).toUpperCase() + props.eventType.slice(1)}</p>
            <p><strong>Date:</strong> ${event.start.toLocaleDateString()}</p>
            ${!event.allDay ? `<p><strong>Time:</strong> ${event.start.toLocaleTimeString()} - ${event.end ? event.end.toLocaleTimeString() : 'N/A'}</p>` : ''}
            ${props.description ? `<p><strong>Description:</strong> ${props.description}</p>` : ''}
            <p><strong>Priority:</strong> ${props.priority.charAt(0).toUpperCase() + props.priority.slice(1)}</p>
            <p><strong>Department:</strong> ${props.department}</p>
            <p><strong>Created by:</strong> ${props.createdBy}</p>
        `;
    } else if (props.type === 'task') {
        content = `
            <h6>📋 ${event.title}</h6>
            <p><strong>Due Date:</strong> ${event.start.toLocaleDateString()}</p>
            <p><strong>Status:</strong> <span class="badge bg-${getTaskColor(props.status, props.priority).replace('#', '')}">${props.status.replace('_', ' ')}</span></p>
            <p><strong>Priority:</strong> ${props.priority.charAt(0).toUpperCase() + props.priority.slice(1)}</p>
            <p><strong>Project:</strong> ${props.project}</p>
            <p><strong>Assigned to:</strong> ${props.assignedTo}</p>
        `;
    }

    document.getElementById('eventModalTitle').textContent = event.title;
    document.getElementById('eventModalBody').innerHTML = content;

    new bootstrap.Modal(document.getElementById('eventDetailsModal')).show();
}

function changeView(viewType) {
    const calendar = FullCalendar.getCalendar(document.getElementById('calendar'));
    if (viewType === 'month') {
        calendar.changeView('dayGridMonth');
    } else if (viewType === 'week') {
        calendar.changeView('timeGridWeek');
    } else if (viewType === 'day') {
        calendar.changeView('timeGridDay');
    }
}

function today() {
    const calendar = FullCalendar.getCalendar(document.getElementById('calendar'));
    calendar.today();
}

function refreshCalendar() {
    location.reload();
}
</script>

<style>
.fc-event {
    cursor: pointer;
    border-radius: 4px;
    padding: 2px 4px;
    font-size: 0.85em;
}

.fc-daygrid-event {
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.badge {
    font-size: 0.75em;
}
</style>

<?php
include '../includes/footer.php';
?>