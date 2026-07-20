<?php
// config/auth.php
require_once __DIR__ . '/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Attempt to log in using only an Employee ID (no password).
 * Returns true and stores the employee row in session on success.
 */
function login_with_employee_id($conn, $employee_id) {
    $stmt = $conn->prepare("SELECT * FROM employees WHERE employee_id = ? AND status = 'active' LIMIT 1");
    $stmt->bind_param('s', $employee_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $employee = $result->fetch_assoc();
    $stmt->close();

    if ($employee) {
        $_SESSION['employee'] = $employee;
        return true;
    }
    return false;
}

function current_employee() {
    return $_SESSION['employee'] ?? null;
}


function require_login() {
    if (!current_employee()) {
        header('Location: login.php');
        exit;
    }
}



function require_role($roles) {
    require_login();
    $employee = current_employee();
    if (!in_array($employee['role'], (array) $roles, true)) {
        header('Location: dashboard.php');
        exit;
    }
}

function do_logout() {
    $_SESSION = [];
    session_unset();
    session_destroy();
}

