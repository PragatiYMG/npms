<?php
function getSettings($pdo) {
    $stmt = $pdo->query("SELECT * FROM settings LIMIT 1");
    return $stmt->fetch();
}

function getCurrentPunchStatus($pdo, $user_id) {
    $settings = getAppSettings($pdo);
    $timezone = $settings['timezone'] ?? 'Asia/Calcutta';

    // Get today's date in user's timezone
    $today = new DateTime('now', new DateTimeZone($timezone));
    $today_start = $today->format('Y-m-d') . ' 00:00:00';
    $today_end = $today->format('Y-m-d') . ' 23:59:59';

    // Use local timezone for database query
    $stmt = $pdo->prepare("SELECT * FROM punches WHERE user_id = ? AND timestamp BETWEEN ? AND ? ORDER BY timestamp DESC LIMIT 1");
    $stmt->execute([$user_id, $today_start, $today_end]);
    return $stmt->fetch();
}

function calculateWorkHours($pdo, $user_id, $date) {
    // Simple calculation - in real app, more complex
    $settings = getAppSettings($pdo);
    $timezone = $settings['timezone'] ?? 'Asia/Calcutta';

    // Use local timezone for filtering
    $start_datetime = new DateTime($date . ' 00:00:00', new DateTimeZone($timezone));
    $end_datetime = new DateTime($date . ' 23:59:59', new DateTimeZone($timezone));

    $stmt = $pdo->prepare("SELECT * FROM punches WHERE user_id = ? AND timestamp BETWEEN ? AND ? ORDER BY timestamp");
    $stmt->execute([$user_id, $start_datetime->format('Y-m-d H:i:s'), $end_datetime->format('Y-m-d H:i:s')]);
    $punches = $stmt->fetchAll();

    $total_seconds = 0;
    $in_time = null;
    $base_timezone = new DateTimeZone($timezone);

    foreach ($punches as $punch) {
        if ($punch['punch_type'] == 'in') {
            // Timestamps are stored in local timezone
            $datetime = new DateTime($punch['timestamp'], $base_timezone);
            $in_time = $datetime->getTimestamp();
        } elseif ($punch['punch_type'] == 'out' && $in_time) {
            // Timestamps are stored in local timezone
            $datetime = new DateTime($punch['timestamp'], $base_timezone);
            $out_time = $datetime->getTimestamp();
            $total_seconds += $out_time - $in_time;
            $in_time = null;
        }
    }
    return $total_seconds / 3600; // hours
}

function getAppSettings($pdo) {
    static $settings = null;
    if ($settings === null) {
        $stmt = $pdo->query("SELECT * FROM settings LIMIT 1");
        $settings = $stmt->fetch();
    }
    return $settings;
}

function getLocalTime($pdo, $timestamp = null) {
    $settings = getAppSettings($pdo);
    $timezone = $settings['timezone'] ?? 'Asia/Calcutta';

    try {
        $datetime = $timestamp ? new DateTime($timestamp) : new DateTime('now');
        $datetime->setTimezone(new DateTimeZone($timezone));
        return $datetime;
    } catch (Exception $e) {
        // Fallback to current time in UTC
        return new DateTime('now', new DateTimeZone('UTC'));
    }
}

function getLocalTimestamp($pdo, $timestamp = null) {
    $local_time = getLocalTime($pdo, $timestamp);
    return $local_time->getTimestamp();
}

function getBasePath($pdo) {
    $settings = getAppSettings($pdo);

    // Check if base_path column exists
    if (isset($settings['base_path'])) {
        return $settings['base_path'];
    }

    // Fallback to default if column doesn't exist
    return '/npms';
}

function formatCurrency($amount, $pdo) {
    $settings = getAppSettings($pdo);
    return $settings['currency'] . number_format($amount, 2);
}

function formatDate($date, $pdo) {
    if (empty($date)) return '';
    $settings = getAppSettings($pdo);
    $dateFormat = $settings['date_format'] ?? 'Y-m-d';
    return date($dateFormat, strtotime($date));
}

function formatTime($timestamp, $pdo, $format = 'H:i') {
    if (empty($timestamp)) return '';
    $settings = getAppSettings($pdo);
    $timezone = $settings['timezone'] ?? 'Asia/Calcutta';

    try {
        // Timestamps are stored in local timezone, so no conversion needed
        $datetime = new DateTime($timestamp, new DateTimeZone($timezone));
        return $datetime->format($format);
    } catch (Exception $e) {
        // Fallback to original format if timezone conversion fails
        return date($format, strtotime($timestamp));
    }
}

function formatDateTime($timestamp, $pdo, $format = 'Y-m-d H:i') {
    if (empty($timestamp)) return '';
    $settings = getAppSettings($pdo);
    $timezone = $settings['timezone'] ?? 'Asia/Calcutta';

    try {
        // Timestamps are stored in local timezone, so no conversion needed
        $datetime = new DateTime($timestamp, new DateTimeZone($timezone));
        return $datetime->format($format);
    } catch (Exception $e) {
        // Fallback to original format if timezone conversion fails
        return date($format, strtotime($timestamp));
    }
}

function getUserIP() {
    // Check for shared internet/ISP IP
    if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
        $ip = $_SERVER['HTTP_CLIENT_IP'];
    }
    // Check for IPs passing through proxies
    elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ip = $_SERVER['HTTP_X_FORWARDED_FOR'];
    }
    // Check for standard remote address
    else {
        $ip = $_SERVER['REMOTE_ADDR'];
    }

    // Handle IPv4-mapped IPv6 addresses
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
        $ip = inet_ntop(inet_pton($ip));
    }

    return $ip;
}

// Hierarchy Functions
function getAllSubordinates($pdo, $manager_id, $include_self = false) {
    $subordinates = $include_self ? [$manager_id] : [];
    $to_process = [$manager_id];

    while (!empty($to_process)) {
        $current_id = array_shift($to_process);
        $stmt = $pdo->prepare("SELECT id FROM users WHERE manager_id = ?");
        $stmt->execute([$current_id]);

        while ($row = $stmt->fetch()) {
            if (!in_array($row['id'], $subordinates)) {
                $subordinates[] = $row['id'];
                $to_process[] = $row['id'];
            }
        }
    }

    return $subordinates;
}

function getHierarchyLevel($pdo, $user_id) {
    $level = 0;
    $current_id = $user_id;

    while ($current_id) {
        $stmt = $pdo->prepare("SELECT manager_id FROM users WHERE id = ?");
        $stmt->execute([$current_id]);
        $result = $stmt->fetch();

        if ($result && $result['manager_id']) {
            $level++;
            $current_id = $result['manager_id'];
        } else {
            break;
        }
    }

    return $level;
}

function getDepartmentHierarchy($pdo, $department_id) {
    $stmt = $pdo->prepare("
        SELECT u.*,
               d.name as designation_name,
               m.name as manager_name,
               m.role as manager_role
        FROM users u
        LEFT JOIN designations d ON u.designation_id = d.id
        LEFT JOIN users m ON u.manager_id = m.id
        WHERE u.department_id = ?
        ORDER BY
            CASE u.role
                WHEN 'admin' THEN 1
                WHEN 'manager' THEN 2
                WHEN 'executive' THEN 3
                WHEN 'team_leader' THEN 4
                ELSE 5
            END,
            u.name
    ");
    $stmt->execute([$department_id]);
    return $stmt->fetchAll();
}

function getUserHierarchyInfo($pdo, $user_id) {
    $stmt = $pdo->prepare("
        SELECT u.*,
               d.name as department_name,
               des.name as designation_name,
               m.name as manager_name,
               m.role as manager_role,
               COUNT(sub.id) as direct_reports
        FROM users u
        LEFT JOIN departments d ON u.department_id = d.id
        LEFT JOIN designations des ON u.designation_id = des.id
        LEFT JOIN users m ON u.manager_id = m.id
        LEFT JOIN users sub ON sub.manager_id = u.id
        WHERE u.id = ?
        GROUP BY u.id
    ");
    $stmt->execute([$user_id]);
    return $stmt->fetch();
}

function validateHierarchyAssignment($pdo, $user_id, $new_manager_id) {
    $errors = [];

    // Check if user exists
    $stmt = $pdo->prepare("SELECT id FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    if (!$stmt->fetch()) {
        $errors[] = "User does not exist.";
    }

    // Check if manager exists (if provided)
    if ($new_manager_id) {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE id = ?");
        $stmt->execute([$new_manager_id]);
        if (!$stmt->fetch()) {
            $errors[] = "Manager does not exist.";
        }
    }

    // Check for circular reference
    if ($new_manager_id && $user_id == $new_manager_id) {
        $errors[] = "A user cannot be their own manager.";
    } elseif ($new_manager_id) {
        $current_id = $new_manager_id;
        while ($current_id) {
            if ($current_id == $user_id) {
                $errors[] = "This assignment would create a circular reporting relationship.";
                break;
            }
            $stmt = $pdo->prepare("SELECT manager_id FROM users WHERE id = ?");
            $stmt->execute([$current_id]);
            $result = $stmt->fetch();
            $current_id = $result ? $result['manager_id'] : null;
        }
    }

    return $errors;
}

// Multi-Department Functions
function getUserDepartments($pdo, $user_id) {
    $stmt = $pdo->prepare("
        SELECT d.*, ud.is_primary
        FROM departments d
        JOIN user_departments ud ON d.id = ud.department_id
        WHERE ud.user_id = ?
        ORDER BY ud.is_primary DESC, d.name
    ");
    $stmt->execute([$user_id]);
    return $stmt->fetchAll();
}

function assignUserToDepartment($pdo, $user_id, $department_id, $is_primary = false) {
    // Check if assignment already exists
    $stmt = $pdo->prepare("SELECT id FROM user_departments WHERE user_id = ? AND department_id = ?");
    $stmt->execute([$user_id, $department_id]);

    if ($stmt->fetch()) {
        return "User is already assigned to this department.";
    }

    // If setting as primary, remove primary flag from other departments
    if ($is_primary) {
        $pdo->prepare("UPDATE user_departments SET is_primary = FALSE WHERE user_id = ?")->execute([$user_id]);
    }

    // Create assignment
    $stmt = $pdo->prepare("INSERT INTO user_departments (user_id, department_id, is_primary) VALUES (?, ?, ?)");
    $stmt->execute([$user_id, $department_id, $is_primary]);

    return true;
}

function removeUserFromDepartment($pdo, $user_id, $department_id) {
    $stmt = $pdo->prepare("DELETE FROM user_departments WHERE user_id = ? AND department_id = ?");
    $stmt->execute([$user_id, $department_id]);

    // If this was the primary department, set another one as primary
    $stmt = $pdo->prepare("SELECT id FROM user_departments WHERE user_id = ? AND is_primary = TRUE");
    $stmt->execute([$user_id]);
    if (!$stmt->fetch()) {
        // No primary department, set the first one as primary
        $stmt = $pdo->prepare("UPDATE user_departments SET is_primary = TRUE WHERE user_id = ? LIMIT 1");
        $stmt->execute([$user_id]);
    }

    return true;
}

function getDepartmentUsers($pdo, $department_id) {
    $stmt = $pdo->prepare("
        SELECT u.*, ud.is_primary, d.name as designation_name, m.name as manager_name
        FROM users u
        LEFT JOIN user_departments ud ON u.id = ud.user_id AND ud.department_id = ?
        LEFT JOIN designations d ON u.designation_id = d.id
        LEFT JOIN users m ON u.manager_id = m.id
        WHERE ud.user_id IS NOT NULL
        ORDER BY u.role DESC, u.name
    ");
    $stmt->execute([$department_id]);
    return $stmt->fetchAll();
}

function getUserPrimaryDepartment($pdo, $user_id) {
    $stmt = $pdo->prepare("
        SELECT d.*
        FROM departments d
        JOIN user_departments ud ON d.id = ud.department_id
        WHERE ud.user_id = ? AND ud.is_primary = TRUE
        LIMIT 1
    ");
    $stmt->execute([$user_id]);
    return $stmt->fetch();
}

function getManagerDepartments($pdo, $manager_id) {
    // Get all departments where this manager has direct or indirect reports
    $subordinates = getAllSubordinates($pdo, $manager_id);

    if (empty($subordinates)) {
        return [];
    }

    $placeholders = str_repeat('?,', count($subordinates) - 1) . '?';
    $stmt = $pdo->prepare("
        SELECT DISTINCT d.*
        FROM departments d
        JOIN user_departments ud ON d.id = ud.department_id
        WHERE ud.user_id IN ($placeholders)
        ORDER BY d.name
    ");
    $stmt->execute($subordinates);
    return $stmt->fetchAll();
}

function calculateProductiveHours($pdo, $user_id, $date) {
    // Get all punches for the day
    $settings = getAppSettings($pdo);
    $timezone = $settings['timezone'] ?? 'Asia/Calcutta';

    // Use local timezone for filtering
    $start_datetime = new DateTime($date . ' 00:00:00', new DateTimeZone($timezone));
    $end_datetime = new DateTime($date . ' 23:59:59', new DateTimeZone($timezone));

    $stmt = $pdo->prepare("SELECT * FROM punches WHERE user_id = ? AND timestamp BETWEEN ? AND ? ORDER BY timestamp ASC");
    $stmt->execute([$user_id, $start_datetime->format('Y-m-d H:i:s'), $end_datetime->format('Y-m-d H:i:s')]);
    $punches = $stmt->fetchAll();

    if (empty($punches)) return 0;

    $total_work_seconds = 0;
    $punch_in_time = null;
    $break_start_times = [];
    $base_timezone = new DateTimeZone($timezone);

    foreach ($punches as $punch) {
        // Timestamps are stored in local timezone
        $datetime = new DateTime($punch['timestamp'], $base_timezone);
        $punch_time = $datetime->getTimestamp();

        if ($punch['punch_type'] == 'in') {
            $punch_in_time = $punch_time;
        } elseif ($punch['punch_type'] == 'out' && $punch_in_time) {
            // Calculate work time from punch in to punch out
            $work_seconds = $punch_time - $punch_in_time;

            // Subtract break times
            foreach ($break_start_times as $break_type => $break_data) {
                if (isset($break_data['end']) && $break_data['end'] > $punch_in_time && $break_data['start'] < $punch_time) {
                    // Break overlaps with work period
                    $break_overlap = min($punch_time, $break_data['end']) - max($punch_in_time, $break_data['start']);
                    $work_seconds -= max(0, $break_overlap);
                }
            }

            $total_work_seconds += $work_seconds;
            $punch_in_time = null;
            $break_start_times = []; // Reset breaks for next work session
        } elseif (str_ends_with($punch['punch_type'], '_start')) {
            // Start of break
            $break_type = str_replace('_start', '', $punch['punch_type']);
            $break_start_times[$break_type] = ['start' => $punch_time];
        } elseif (str_ends_with($punch['punch_type'], '_end')) {
            // End of break
            $break_type = str_replace('_end', '', $punch['punch_type']);
            if (isset($break_start_times[$break_type])) {
                $break_start_times[$break_type]['end'] = $punch_time;
            }
        }
    }

    return $total_work_seconds / 3600; // Convert to hours
}
?>