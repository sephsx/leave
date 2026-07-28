<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/helpers.php';

// Already logged in? Send to the right dashboard.
if (current_employee()) {
    $employee = current_employee();
    switch ($employee['role']) {
        case 'hr':
            header('Location: hr_dashboard.php');
            break;
        case 'manager':
            header('Location: manager_dashboard.php');
            break;
        default:
            header('Location: dashboard.php');
    }
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $employee_id = trim($_POST['employee_id'] ?? '');

    if ($employee_id === '') {
        $error = 'Please enter your Employee ID.';
    } elseif (login_with_employee_id($conn, $employee_id)) {
        $employee = current_employee();
        switch ($employee['role']) {
            case 'hr':
                header('Location: hr_dashboard.php');
                break;
            case 'manager':
                header('Location: manager_dashboard.php');
                break;
            default:
                header('Location: dashboard.php');
        }
        exit;
    } else {
        $error = 'Employee ID not found or inactive. Please check and try again.';
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In — LeaveSlip</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@600;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; }
        .font-display { font-family: 'Space Grotesk', sans-serif; }
    </style>
</head>
<body class="bg-slate-100 min-h-screen flex items-center justify-center px-4">
    <div class="w-full max-w-sm">
        <div class="text-center mb-8">
            <div class="font-display font-bold text-2xl text-slate-900"><span class="text-red-500">Redlink</span></div>
            <div class="text-sm text-black mt-1">Leave Management System</div>
        </div>

        <div class="bg-white border border-slate-200 rounded-xl shadow-sm p-6">
            <h1 class="font-display text-lg font-bold text-slate-900 mb-4">Sign In</h1>

            <?php if ($error): ?>
                <div class="text-sm bg-red-50 text-red-700 border border-red-200 rounded-md px-3 py-2 mb-4"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="POST" class="space-y-4">
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500 mb-1.5">Employee ID</label>
                    <input type="text" name="employee_id" required autofocus
                           class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-red-500/40 focus:border-red-500"
                           placeholder="e.g. EMP-0001">
                </div>
                <button type="submit" class="w-full inline-flex items-center justify-center rounded-md bg-red-700 text-white text-sm font-medium px-4 py-2.5 hover:bg-red-800 transition-colors">
                    Continue
                </button>
            </form>
        </div>
    </div>
</body>
</html>