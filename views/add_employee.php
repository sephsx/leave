<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/helpers.php';
require_role('hr');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// This file has no UI of its own — the "Add New Employee" modal on
// hr_dashboard.php posts here, and we bounce back with a flash message.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: hr_dashboard.php');
    exit;
}

$employee_id = trim($_POST['employee_id'] ?? '');
$full_name = trim($_POST['full_name'] ?? '');
$position = trim($_POST['position'] ?? '');
$department = trim($_POST['department'] ?? '');
$role = trim($_POST['role'] ?? '');
$date_hired = trim($_POST['date_hired'] ?? '');
$manager_id = ($_POST['manager_id'] ?? '') !== '' ? (int) $_POST['manager_id'] : null;

$allowed_roles = ['employee', 'manager', 'hr'];

$errors = [];
if ($employee_id === '')
    $errors[] = 'Employee ID is required.';
if ($full_name === '')
    $errors[] = 'Full name is required.';
if ($position === '')
    $errors[] = 'Position is required.';
if (!in_array($role, $allowed_roles, true))
    $errors[] = 'Please choose a valid role.';
if ($date_hired === '' || !strtotime($date_hired))
    $errors[] = 'A valid date hired is required.';

// Confirm the chosen manager actually exists (guards against a stale/tampered id)
if (empty($errors) && $manager_id !== null) {
    $mgrStmt = $conn->prepare("SELECT id FROM employees WHERE id = ?");
    $mgrStmt->bind_param('i', $manager_id);
    $mgrStmt->execute();
    if (!$mgrStmt->get_result()->fetch_assoc()) {
        $errors[] = 'Selected manager no longer exists.';
    }
    $mgrStmt->close();
}

// employee_id must be unique
if (empty($errors)) {
    $dupStmt = $conn->prepare("SELECT id FROM employees WHERE employee_id = ?");
    $dupStmt->bind_param('s', $employee_id);
    $dupStmt->execute();
    if ($dupStmt->get_result()->fetch_assoc()) {
        $errors[] = "Employee ID \"$employee_id\" is already in use.";
    }
    $dupStmt->close();
}

if (!empty($errors)) {
    $_SESSION['flash_error'] = implode(' ', $errors);
    header('Location: hr_dashboard.php');
    exit;
}

$status = 'active';

$insStmt = $conn->prepare(
    "INSERT INTO employees (employee_id, full_name, position, role, manager_id, department, date_hired, status, created_at)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())"
);
$insStmt->bind_param(
    'ssssisss',
    $employee_id,
    $full_name,
    $position,
    $role,
    $manager_id,
    $department,
    $date_hired,
    $status
);

if ($insStmt->execute()) {
    $_SESSION['flash_success'] = "Employee \"$full_name\" added successfully.";
} else {
    $_SESSION['flash_error'] = 'Failed to add employee: ' . $insStmt->error;
}
$insStmt->close();

header('Location: hr_dashboard.php');
exit;