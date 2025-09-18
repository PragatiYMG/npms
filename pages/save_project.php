<?php
session_start();
require_once '../includes/db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    http_response_code(403);
    exit('Unauthorized');
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = $_POST['name'];
    $client_id = $_POST['client_id'];
    $project_type = $_POST['project_type'];
    $description = $_POST['description'];
    $start_date = $_POST['start_date'];
    $end_date = $_POST['end_date'];
    $total_budget = $_POST['total_budget'];
    $status = $_POST['status'];

    // Handle file upload
    $scope_document = null;
    if (isset($_FILES['scope_document']) && $_FILES['scope_document']['error'] == 0) {
        $upload_dir = '../uploads/';
        $file_extension = pathinfo($_FILES['scope_document']['name'], PATHINFO_EXTENSION);
        $file_name = uniqid() . '.' . $file_extension;
        $file_path = $upload_dir . $file_name;

        if (move_uploaded_file($_FILES['scope_document']['tmp_name'], $file_path)) {
            $scope_document = $file_name;
        }
    }

    if (isset($_GET['id'])) {
        // Update existing project
        $id = $_GET['id'];
        $stmt = $pdo->prepare("UPDATE projects SET name=?, client_id=?, project_type=?, description=?, start_date=?, end_date=?, total_budget=?, status=? WHERE id=?");
        if ($scope_document) {
            $stmt = $pdo->prepare("UPDATE projects SET name=?, client_id=?, project_type=?, description=?, start_date=?, end_date=?, total_budget=?, scope_document=?, status=? WHERE id=?");
            $stmt->execute([$name, $client_id, $project_type, $description, $start_date, $end_date, $total_budget, $scope_document, $status, $id]);
        } else {
            $stmt->execute([$name, $client_id, $project_type, $description, $start_date, $end_date, $total_budget, $status, $id]);
        }
        $project_id = $id;
    } else {
        // Create new project
        $stmt = $pdo->prepare("INSERT INTO projects (name, client_id, project_type, description, start_date, end_date, total_budget, scope_document, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$name, $client_id, $project_type, $description, $start_date, $end_date, $total_budget, $scope_document, $status]);
        $project_id = $pdo->lastInsertId();
    }

    // Handle user assignments
    if (isset($_POST['assigned_users'])) {
        // For updates, we need to be more careful about preserving existing assignments
        if (isset($_GET['id'])) {
            // Get existing assignments
            $existing_stmt = $pdo->prepare("SELECT user_id FROM project_assignments WHERE project_id = ?");
            $existing_stmt->execute([$project_id]);
            $existing_users = $existing_stmt->fetchAll(PDO::FETCH_COLUMN, 0);

            $new_users = array_filter($_POST['assigned_users']); // Remove empty values

            // Remove assignments for users not in the new list
            $users_to_remove = array_diff($existing_users, $new_users);
            if (!empty($users_to_remove)) {
                $placeholders = str_repeat('?,', count($users_to_remove) - 1) . '?';
                $pdo->prepare("DELETE FROM project_assignments WHERE project_id = ? AND user_id IN ($placeholders)")
                    ->execute(array_merge([$project_id], $users_to_remove));
            }
        }

        // Add or update assignments
        $assigned_users = $_POST['assigned_users'];
        $allocated_hours = $_POST['allocated_hours'];
        $hourly_rates = $_POST['hourly_rates'];

        for ($i = 0; $i < count($assigned_users); $i++) {
            if (!empty($assigned_users[$i])) {
                $user_id = $assigned_users[$i];
                $hours = $allocated_hours[$i] ?? 0;
                $rate = $hourly_rates[$i] ?? null;

                // Check if assignment already exists
                $check_stmt = $pdo->prepare("SELECT id FROM project_assignments WHERE project_id = ? AND user_id = ?");
                $check_stmt->execute([$project_id, $user_id]);
                $existing = $check_stmt->fetch();

                if ($existing) {
                    // Update existing assignment
                    $stmt = $pdo->prepare("UPDATE project_assignments SET allocated_hours = ?, hourly_rate = ? WHERE id = ?");
                    $stmt->execute([$hours, $rate, $existing['id']]);
                } else {
                    // Insert new assignment
                    $stmt = $pdo->prepare("INSERT INTO project_assignments (project_id, user_id, allocated_hours, hourly_rate) VALUES (?, ?, ?, ?)");
                    $stmt->execute([$project_id, $user_id, $hours, $rate]);
                }
            }
        }
    }

    header('Location: projects.php');
    exit;
}
?>