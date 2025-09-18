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

// Handle CSV export
if (isset($_GET['export']) && $_GET['export'] == 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="timesheet_report_' . date('Y-m-d') . '.csv"');

    $output = fopen('php://output', 'w');

    // CSV headers based on report type
    if ($report_type == 'user') {
        fputcsv($output, ['User', 'Date', 'Project', 'Client', 'Productive Hours', 'Hourly Rate', 'Earnings']);
    } elseif ($report_type == 'client') {
        fputcsv($output, ['Client', 'User', 'Project', 'Date', 'Productive Hours', 'Hourly Rate', 'Earnings']);
    } else {
        fputcsv($output, ['Date', 'Total Users', 'Total Productive Hours', 'Average Hours/User', 'Total Earnings']);
    }

    // Export data based on report type
    if ($report_type == 'user') {
        $target_users = [];
        if (!empty($user_filter_id)) {
            $target_users = [$user_filter_id];
        } elseif ($user_role == 'admin' || $user_role == 'manager') {
            $target_users = array_column($users, 'id');
        } else {
            $target_users = [$user_id];
        }

        foreach ($target_users as $uid) {
            $user_info = $pdo->prepare("SELECT name FROM users WHERE id = ?");
            $user_info->execute([$uid]);
            $user_data = $user_info->fetch();
            $time_entries = getUserTimeEntries($pdo, $uid, $start_date, $end_date);

            $daily_entries = [];
            foreach ($time_entries as $entry) {
                $daily_entries[$entry['work_date']][] = $entry;
            }

            foreach ($daily_entries as $date => $entries) {
                $daily_hours = getProductiveHours($pdo, $uid, $date);
                $hourly_rate = !empty($entries) ? ($entries[0]['hourly_rate'] ?? 0) : 0;
                $daily_earnings = $daily_hours * $hourly_rate;

                $project_names = array_unique(array_column(array_filter($entries, function($e) { return !empty($e['project_name']); }), 'project_name'));
                $client_names = array_unique(array_column(array_filter($entries, function($e) { return !empty($e['client_name']); }), 'client_name'));

                fputcsv($output, [
                    $user_data['name'],
                    date('M d, Y', strtotime($date)),
                    !empty($project_names) ? implode(', ', $project_names) : 'No Project',
                    !empty($client_names) ? implode(', ', $client_names) : 'No Client',
                    number_format($daily_hours, 2),
                    $hourly_rate ? number_format($hourly_rate, 2) : '',
                    $daily_earnings ? number_format($daily_earnings, 2) : ''
                ]);
            }
        }
    } elseif ($report_type == 'client') {
        $target_clients = [];
        if (!empty($client_id)) {
            $target_clients = [$client_id];
        } else {
            $target_clients = array_column($clients, 'id');
        }

        foreach ($target_clients as $cid) {
            $client_info = $pdo->prepare("SELECT name FROM clients WHERE id = ?");
            $client_info->execute([$cid]);
            $client_data = $client_info->fetch();
            $time_entries = getClientTimeEntries($pdo, $cid, $start_date, $end_date);

            $user_entries = [];
            foreach ($time_entries as $entry) {
                $user_entries[$entry['user_id']][] = $entry;
            }

            foreach ($user_entries as $uid => $entries) {
                $user_name = $entries[0]['user_name'];
                $user_daily_entries = [];

                foreach ($entries as $entry) {
                    $user_daily_entries[$entry['work_date']][] = $entry;
                }

                foreach ($user_daily_entries as $date => $day_entries) {
                    $daily_hours = getProductiveHours($pdo, $uid, $date);
                    $hourly_rate = !empty($day_entries) ? ($day_entries[0]['hourly_rate'] ?? 0) : 0;
                    $daily_earnings = $daily_hours * $hourly_rate;

                    $project_names = array_unique(array_column(array_filter($day_entries, function($e) { return !empty($e['project_name']); }), 'project_name'));

                    fputcsv($output, [
                        $client_data['name'],
                        $user_name,
                        !empty($project_names) ? implode(', ', $project_names) : 'No Project',
                        date('M d, Y', strtotime($date)),
                        number_format($daily_hours, 2),
                        $hourly_rate ? number_format($hourly_rate, 2) : '',
                        $daily_earnings ? number_format($daily_earnings, 2) : ''
                    ]);
                }
            }
        }
    } else {
        // Daily summary export
        $current_date = strtotime($start_date);
        $end_date_time = strtotime($end_date);

        while ($current_date <= $end_date_time) {
            $date_str = date('Y-m-d', $current_date);

            $daily_users = $pdo->prepare("
                SELECT DISTINCT p.user_id, u.name, pa.hourly_rate
                FROM punches p
                LEFT JOIN users u ON p.user_id = u.id
                LEFT JOIN project_time_entries pte ON p.id = pte.punch_id
                LEFT JOIN project_assignments pa ON pte.project_id = pa.project_id AND p.user_id = pa.user_id
                WHERE DATE(p.timestamp) = ?
            ");
            $daily_users->execute([$date_str]);
            $users_on_date = $daily_users->fetchAll();

            $daily_total_hours = 0;
            $daily_total_earnings = 0;

            foreach ($users_on_date as $user) {
                $user_hours = getProductiveHours($pdo, $user['user_id'], $date_str);
                $daily_total_hours += $user_hours;
                $hourly_rate = $user['hourly_rate'] ?? 0;
                $daily_total_earnings += $user_hours * $hourly_rate;
            }

            $avg_hours_per_user = count($users_on_date) > 0 ? $daily_total_hours / count($users_on_date) : 0;

            if (!empty($users_on_date)) {
                fputcsv($output, [
                    date('M d, Y', $current_date),
                    count($users_on_date),
                    number_format($daily_total_hours, 2),
                    number_format($avg_hours_per_user, 2),
                    $daily_total_earnings ? number_format($daily_total_earnings, 2) : ''
                ]);
            }

            $current_date = strtotime('+1 day', $current_date);
        }
    }

    fclose($output);
    exit;
}

// Get filter parameters
$report_type = $_GET['type'] ?? 'user'; // 'user', 'client', or 'daily'
$start_date = $_GET['start_date'] ?? date('Y-m-d', strtotime('-7 days'));
$end_date = $_GET['end_date'] ?? date('Y-m-d');
$client_id = $_GET['client_id'] ?? '';
$user_filter_id = $_GET['user_id'] ?? '';

// Get clients for filter dropdown
$clients = $pdo->query("SELECT id, name FROM clients ORDER BY name")->fetchAll();

// Get users for filter dropdown (managers and admins see all, others see themselves)
if ($user_role == 'admin' || $user_role == 'manager') {
    $users = $pdo->query("SELECT id, name FROM users ORDER BY name")->fetchAll();
} else {
    $users_stmt = $pdo->prepare("SELECT id, name FROM users WHERE id = ?");
    $users_stmt->execute([$user_id]);
    $users = $users_stmt->fetchAll();
}

include '../includes/header.php';

// Function to calculate productive hours for a user on a specific date
function getProductiveHours($pdo, $user_id, $date) {
    return calculateProductiveHours($pdo, $user_id, $date);
}

// Function to get user time entries for a date range
function getUserTimeEntries($pdo, $user_id, $start_date, $end_date) {
    $stmt = $pdo->prepare("
        SELECT
            DATE(p.timestamp) as work_date,
            p.punch_type,
            p.timestamp,
            p.reason,
            pte.project_id,
            pr.name as project_name,
            c.name as client_name,
            pa.hourly_rate,
            pa.allocated_hours
        FROM punches p
        LEFT JOIN project_time_entries pte ON p.id = pte.punch_id
        LEFT JOIN projects pr ON pte.project_id = pr.id
        LEFT JOIN clients c ON pr.client_id = c.id
        LEFT JOIN project_assignments pa ON pr.id = pa.project_id AND p.user_id = pa.user_id
        WHERE p.user_id = ? AND DATE(p.timestamp) BETWEEN ? AND ?
        ORDER BY p.timestamp ASC
    ");
    $stmt->execute([$user_id, $start_date, $end_date]);
    return $stmt->fetchAll();
}

// Function to get client time entries for a date range
function getClientTimeEntries($pdo, $client_id, $start_date, $end_date) {
    $stmt = $pdo->prepare("
        SELECT
            DATE(p.timestamp) as work_date,
            p.user_id,
            u.name as user_name,
            p.punch_type,
            p.timestamp,
            pte.project_id,
            pr.name as project_name,
            pa.hourly_rate,
            pa.allocated_hours
        FROM punches p
        LEFT JOIN project_time_entries pte ON p.id = pte.punch_id
        LEFT JOIN projects pr ON pte.project_id = pr.id
        LEFT JOIN users u ON p.user_id = u.id
        LEFT JOIN project_assignments pa ON pr.id = pa.project_id AND p.user_id = pa.user_id
        WHERE pr.client_id = ? AND DATE(p.timestamp) BETWEEN ? AND ?
        ORDER BY p.timestamp ASC
    ");
    $stmt->execute([$client_id, $start_date, $end_date]);
    return $stmt->fetchAll();
}
?>

<div class="container mt-4">
    <div class="row">
        <div class="col-md-8">
            <h2><i class="fas fa-chart-bar"></i> Timesheet Reports</h2>
        </div>
        <div class="col-md-4 text-end">
            <button class="btn btn-success" onclick="exportReport()">
                <i class="fas fa-download"></i> Export Report
            </button>
        </div>
    </div>

    <!-- Filters -->
    <div class="card mt-4">
        <div class="card-header">
            <h5>Report Filters</h5>
        </div>
        <div class="card-body">
            <form method="GET" class="row g-3">
                <div class="col-md-3">
                    <label for="type" class="form-label">Report Type</label>
                    <select class="form-select" id="type" name="type">
                        <option value="user" <?php echo $report_type == 'user' ? 'selected' : ''; ?>>User-wise</option>
                        <option value="client" <?php echo $report_type == 'client' ? 'selected' : ''; ?>>Client-wise</option>
                        <option value="daily" <?php echo $report_type == 'daily' ? 'selected' : ''; ?>>Daily Summary</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="start_date" class="form-label">Start Date</label>
                    <input type="date" class="form-control" id="start_date" name="start_date" value="<?php echo $start_date; ?>">
                </div>
                <div class="col-md-2">
                    <label for="end_date" class="form-label">End Date</label>
                    <input type="date" class="form-control" id="end_date" name="end_date" value="<?php echo $end_date; ?>">
                </div>
                <div class="col-md-3" id="client_filter" style="display: <?php echo $report_type == 'client' ? 'block' : 'none'; ?>">
                    <label for="client_id" class="form-label">Client</label>
                    <select class="form-select" id="client_id" name="client_id">
                        <option value="">All Clients</option>
                        <?php foreach ($clients as $client): ?>
                            <option value="<?php echo $client['id']; ?>" <?php echo $client_id == $client['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($client['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3" id="user_filter" style="display: <?php echo $report_type == 'user' ? 'block' : 'none'; ?>">
                    <label for="user_id" class="form-label">User</label>
                    <select class="form-select" id="user_id" name="user_id">
                        <?php if ($user_role != 'admin' && $user_role != 'manager'): ?>
                            <option value="<?php echo $user_id; ?>" selected>My Timesheet</option>
                        <?php else: ?>
                            <option value="">All Users</option>
                            <?php foreach ($users as $user): ?>
                                <option value="<?php echo $user['id']; ?>" <?php echo $user_filter_id == $user['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">&nbsp;</label>
                    <button type="submit" class="btn btn-primary w-100">Generate Report</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Report Content -->
    <div class="card mt-4">
        <div class="card-header">
            <h5>
                <?php
                if ($report_type == 'user') {
                    echo 'User-wise Timesheet Report';
                } elseif ($report_type == 'client') {
                    echo 'Client-wise Timesheet Report';
                } else {
                    echo 'Daily Timesheet Summary';
                }
                ?>
                (<?php echo date('M d, Y', strtotime($start_date)); ?> - <?php echo date('M d, Y', strtotime($end_date)); ?>)
            </h5>
        </div>
        <div class="card-body">
            <?php if ($report_type == 'user'): ?>
                <!-- User-wise Report -->
                <?php
                $target_users = [];
                if (!empty($user_filter_id)) {
                    $target_users = [$user_filter_id];
                } elseif ($user_role == 'admin' || $user_role == 'manager') {
                    $target_users = array_column($users, 'id');
                } else {
                    $target_users = [$user_id];
                }

                foreach ($target_users as $uid):
                    $user_info = $pdo->prepare("SELECT name FROM users WHERE id = ?");
                    $user_info->execute([$uid]);
                    $user_data = $user_info->fetch();
                    $time_entries = getUserTimeEntries($pdo, $uid, $start_date, $end_date);
                ?>
                <div class="mb-4">
                    <h6 class="text-primary"><?php echo htmlspecialchars($user_data['name']); ?></h6>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered">
                            <thead class="table-light">
                                <tr>
                                    <th>Date</th>
                                    <th>Project</th>
                                    <th>Client</th>
                                    <th>Productive Hours</th>
                                    <th>Hourly Rate</th>
                                    <th>Earnings</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $total_hours = 0;
                                $total_earnings = 0;
                                $current_date = null;
                                $daily_entries = [];

                                // Group entries by date
                                foreach ($time_entries as $entry) {
                                    $daily_entries[$entry['work_date']][] = $entry;
                                }

                                foreach ($daily_entries as $date => $entries):
                                    $daily_hours = getProductiveHours($pdo, $uid, $date);
                                    $hourly_rate = !empty($entries) ? ($entries[0]['hourly_rate'] ?? 0) : 0;
                                    $daily_earnings = $daily_hours * $hourly_rate;
                                    $total_hours += $daily_hours;
                                    $total_earnings += $daily_earnings;

                                    $project_names = array_unique(array_column(array_filter($entries, function($e) { return !empty($e['project_name']); }), 'project_name'));
                                    $client_names = array_unique(array_column(array_filter($entries, function($e) { return !empty($e['client_name']); }), 'client_name'));
                                ?>
                                <tr>
                                    <td><?php echo date('M d, Y', strtotime($date)); ?></td>
                                    <td><?php echo !empty($project_names) ? implode(', ', $project_names) : 'No Project'; ?></td>
                                    <td><?php echo !empty($client_names) ? implode(', ', $client_names) : 'No Client'; ?></td>
                                    <td><?php echo number_format($daily_hours, 2); ?> hrs</td>
                                    <td><?php echo $hourly_rate ? '$' . number_format($hourly_rate, 2) : '-'; ?></td>
                                    <td><?php echo $daily_earnings ? '$' . number_format($daily_earnings, 2) : '-'; ?></td>
                                </tr>
                                <?php endforeach; ?>
                                <tr class="table-primary fw-bold">
                                    <td colspan="3">TOTAL</td>
                                    <td><?php echo number_format($total_hours, 2); ?> hrs</td>
                                    <td>-</td>
                                    <td><?php echo $total_earnings ? '$' . number_format($total_earnings, 2) : '-'; ?></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php endforeach; ?>

            <?php elseif ($report_type == 'client'): ?>
                <!-- Client-wise Report -->
                <?php
                $target_clients = [];
                if (!empty($client_id)) {
                    $target_clients = [$client_id];
                } else {
                    $target_clients = array_column($clients, 'id');
                }

                foreach ($target_clients as $cid):
                    $client_info = $pdo->prepare("SELECT name FROM clients WHERE id = ?");
                    $client_info->execute([$cid]);
                    $client_data = $client_info->fetch();
                    $time_entries = getClientTimeEntries($pdo, $cid, $start_date, $end_date);
                ?>
                <div class="mb-4">
                    <h6 class="text-success"><?php echo htmlspecialchars($client_data['name']); ?></h6>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered">
                            <thead class="table-light">
                                <tr>
                                    <th>User</th>
                                    <th>Project</th>
                                    <th>Date</th>
                                    <th>Productive Hours</th>
                                    <th>Hourly Rate</th>
                                    <th>Earnings</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $total_hours = 0;
                                $total_earnings = 0;
                                $user_entries = [];

                                // Group entries by user
                                foreach ($time_entries as $entry) {
                                    $user_entries[$entry['user_id']][] = $entry;
                                }

                                foreach ($user_entries as $uid => $entries):
                                    $user_name = $entries[0]['user_name'];
                                    $user_daily_entries = [];

                                    // Group by date for this user
                                    foreach ($entries as $entry) {
                                        $user_daily_entries[$entry['work_date']][] = $entry;
                                    }

                                    foreach ($user_daily_entries as $date => $day_entries):
                                        $daily_hours = getProductiveHours($pdo, $uid, $date);
                                        $hourly_rate = !empty($day_entries) ? ($day_entries[0]['hourly_rate'] ?? 0) : 0;
                                        $daily_earnings = $daily_hours * $hourly_rate;
                                        $total_hours += $daily_hours;
                                        $total_earnings += $daily_earnings;

                                        $project_names = array_unique(array_column(array_filter($day_entries, function($e) { return !empty($e['project_name']); }), 'project_name'));
                                ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($user_name); ?></td>
                                    <td><?php echo !empty($project_names) ? implode(', ', $project_names) : 'No Project'; ?></td>
                                    <td><?php echo date('M d, Y', strtotime($date)); ?></td>
                                    <td><?php echo number_format($daily_hours, 2); ?> hrs</td>
                                    <td><?php echo $hourly_rate ? '$' . number_format($hourly_rate, 2) : '-'; ?></td>
                                    <td><?php echo $daily_earnings ? '$' . number_format($daily_earnings, 2) : '-'; ?></td>
                                </tr>
                                <?php endforeach; ?>
                                <?php endforeach; ?>
                                <tr class="table-success fw-bold">
                                    <td colspan="3">TOTAL</td>
                                    <td><?php echo number_format($total_hours, 2); ?> hrs</td>
                                    <td>-</td>
                                    <td><?php echo $total_earnings ? '$' . number_format($total_earnings, 2) : '-'; ?></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php endforeach; ?>

            <?php else: ?>
                <!-- Daily Summary Report -->
                <div class="table-responsive">
                    <table class="table table-sm table-bordered">
                        <thead class="table-light">
                            <tr>
                                <th>Date</th>
                                <th>Total Users</th>
                                <th>Total Productive Hours</th>
                                <th>Average Hours/User</th>
                                <th>Total Earnings</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $grand_total_hours = 0;
                            $grand_total_earnings = 0;
                            $total_days = 0;

                            $current_date = strtotime($start_date);
                            $end_date_time = strtotime($end_date);

                            while ($current_date <= $end_date_time):
                                $date_str = date('Y-m-d', $current_date);
                                $date_display = date('M d, Y', $current_date);

                                // Get all users who punched on this date
                                $daily_users = $pdo->prepare("
                                    SELECT DISTINCT p.user_id, u.name, pa.hourly_rate
                                    FROM punches p
                                    LEFT JOIN users u ON p.user_id = u.id
                                    LEFT JOIN project_time_entries pte ON p.id = pte.punch_id
                                    LEFT JOIN project_assignments pa ON pte.project_id = pa.project_id AND p.user_id = pa.user_id
                                    WHERE DATE(p.timestamp) = ?
                                ");
                                $daily_users->execute([$date_str]);
                                $users_on_date = $daily_users->fetchAll();

                                $daily_total_hours = 0;
                                $daily_total_earnings = 0;

                                foreach ($users_on_date as $user) {
                                    $user_hours = getProductiveHours($pdo, $user['user_id'], $date_str);
                                    $daily_total_hours += $user_hours;
                                    $hourly_rate = $user['hourly_rate'] ?? 0;
                                    $daily_total_earnings += $user_hours * $hourly_rate;
                                }

                                $avg_hours_per_user = count($users_on_date) > 0 ? $daily_total_hours / count($users_on_date) : 0;
                                $grand_total_hours += $daily_total_hours;
                                $grand_total_earnings += $daily_total_earnings;
                                $total_days++;

                                if (!empty($users_on_date)):
                            ?>
                            <tr>
                                <td><?php echo $date_display; ?></td>
                                <td><?php echo count($users_on_date); ?></td>
                                <td><?php echo number_format($daily_total_hours, 2); ?> hrs</td>
                                <td><?php echo number_format($avg_hours_per_user, 2); ?> hrs</td>
                                <td><?php echo $daily_total_earnings ? '$' . number_format($daily_total_earnings, 2) : '-'; ?></td>
                            </tr>
                            <?php endif; ?>
                            <?php
                                $current_date = strtotime('+1 day', $current_date);
                            endwhile;
                            ?>
                            <tr class="table-warning fw-bold">
                                <td>AVERAGE</td>
                                <td><?php echo $total_days > 0 ? number_format(array_sum(array_column($users_on_date ?? [], 'count')) / $total_days, 1) : '0'; ?></td>
                                <td><?php echo $total_days > 0 ? number_format($grand_total_hours / $total_days, 2) : '0'; ?> hrs</td>
                                <td>-</td>
                                <td><?php echo $total_days > 0 && $grand_total_earnings > 0 ? '$' . number_format($grand_total_earnings / $total_days, 2) : '-'; ?></td>
                            </tr>
                            <tr class="table-primary fw-bold">
                                <td>TOTAL</td>
                                <td>-</td>
                                <td><?php echo number_format($grand_total_hours, 2); ?> hrs</td>
                                <td>-</td>
                                <td><?php echo $grand_total_earnings ? '$' . number_format($grand_total_earnings, 2) : '-'; ?></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
// Toggle filter visibility based on report type
document.getElementById('type').addEventListener('change', function() {
    const reportType = this.value;
    const clientFilter = document.getElementById('client_filter');
    const userFilter = document.getElementById('user_filter');

    if (reportType === 'client') {
        clientFilter.style.display = 'block';
        userFilter.style.display = 'none';
    } else if (reportType === 'user') {
        clientFilter.style.display = 'none';
        userFilter.style.display = 'block';
    } else {
        clientFilter.style.display = 'none';
        userFilter.style.display = 'none';
    }
});

// Export functionality
function exportReport() {
    const url = new URL(window.location);
    url.searchParams.set('export', 'csv');
    window.open(url.toString(), '_blank');
}
</script>

<?php
include '../includes/footer.php';
?>