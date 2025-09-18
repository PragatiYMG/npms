<?php
session_start();
require_once 'includes/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: pages/login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

echo "<h1>Team Structure Debug</h1>";
echo "<p>Current User ID: $user_id</p>";
echo "<p>Current User Role: $user_role</p>";

// Check if user is a team leader
if ($user_role == 'team_leader') {
    echo "<h2>Team Leader Information</h2>";

    // Check teams led by this user
    $teams_led = $pdo->prepare("SELECT * FROM teams WHERE leader_id = ?");
    $teams_led->execute([$user_id]);
    $teams = $teams_led->fetchAll();

    echo "<h3>Teams Led by User:</h3>";
    if (empty($teams)) {
        echo "<p style='color: red;'>No teams found for this team leader!</p>";
        echo "<p>This means the team leader is not assigned to lead any teams in the database.</p>";
    } else {
        foreach ($teams as $team) {
            echo "<p>Team ID: {$team['id']}, Name: {$team['name']}</p>";

            // Get team members
            $team_members = $pdo->prepare("
                SELECT u.id, u.name, u.role
                FROM users u
                JOIN user_teams ut ON u.id = ut.user_id
                WHERE ut.team_id = ?
            ");
            $team_members->execute([$team['id']]);
            $members = $team_members->fetchAll();

            echo "<h4>Team Members:</h4>";
            if (empty($members)) {
                echo "<p style='color: orange;'>No team members found!</p>";
            } else {
                echo "<ul>";
                foreach ($members as $member) {
                    echo "<li>" . htmlspecialchars($member['first_name'] . ' ' . $member['last_name']) . " (ID: {$member['id']}, Role: {$member['role']})</li>";
                }
                echo "</ul>";
            }
        }
    }
}

// Show all teams and their members
echo "<h2>All Teams in System</h2>";
$all_teams = $pdo->query("SELECT t.*, u.name as leader_name FROM teams t LEFT JOIN users u ON t.leader_id = u.id");
$teams = $all_teams->fetchAll();

if (empty($teams)) {
    echo "<p style='color: red;'>No teams configured in the system!</p>";
    echo "<p>You need to create teams and assign team leaders and members.</p>";
} else {
    foreach ($teams as $team) {
        echo "<h3>Team: {$team['name']} (ID: {$team['id']})</h3>";
        echo "<p>Leader: " . ($team['leader_name'] ?: 'Not assigned') . "</p>";

        $team_members = $pdo->prepare("
            SELECT u.id, u.name, u.role
            FROM users u
            JOIN user_teams ut ON u.id = ut.user_id
            WHERE ut.team_id = ?
        ");
        $team_members->execute([$team['id']]);
        $members = $team_members->fetchAll();

        if (empty($members)) {
            echo "<p>No members assigned to this team.</p>";
        } else {
            echo "<ul>";
            foreach ($members as $member) {
                echo "<li>" . htmlspecialchars($member['first_name'] . ' ' . $member['last_name']) . " (Role: {$member['role']})</li>";
            }
            echo "</ul>";
        }
    }
}

// Show all users and their team assignments
echo "<h2>All Users and Team Assignments</h2>";
$all_users = $pdo->query("
    SELECT u.id, u.first_name, u.last_name, u.name, u.role,
           GROUP_CONCAT(t.name SEPARATOR ', ') as team_names
    FROM users u
    LEFT JOIN user_teams ut ON u.id = ut.user_id
    LEFT JOIN teams t ON ut.team_id = t.id
    GROUP BY u.id, u.first_name, u.last_name, u.name, u.role
    ORDER BY u.name
");
$users = $all_users->fetchAll();

echo "<table border='1' cellpadding='5'>";
echo "<tr><th>Name</th><th>Role</th><th>Teams</th></tr>";
foreach ($users as $user) {
    echo "<tr>";
    echo "<td>{$user['name']}</td>";
    echo "<td>{$user['role']}</td>";
    echo "<td>" . ($user['team_names'] ?: 'No teams assigned') . "</td>";
    echo "</tr>";
}
echo "</table>";
?>