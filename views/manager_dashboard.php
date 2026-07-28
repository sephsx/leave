<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/helpers.php';
require_role('manager');

$employee = current_employee();
$success = '';
$error = '';

// ---- Handle approve/reject ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $request_id = (int) ($_POST['request_id'] ?? 0);
    $remarks = trim($_POST['remarks'] ?? '');
    $action = $_POST['action'];

    if ($action === 'approve') {
        $stmt = $conn->prepare(
            "UPDATE leave_requests
             SET status = 'manager_approved', manager_remarks = ?
             WHERE id = ? AND manager_id = ? AND status = 'pending'"
        );
        $stmt->bind_param('sii', $remarks, $request_id, $employee['id']);
    } elseif ($action === 'reject') {
        $stmt = $conn->prepare(
            "UPDATE leave_requests
             SET status = 'manager_rejected', manager_remarks = ?
             WHERE id = ? AND manager_id = ? AND status = 'pending'"
        );
        $stmt->bind_param('sii', $remarks, $request_id, $employee['id']);
    } else {
        $stmt = null;
    }

    if ($stmt) {
        if ($stmt->execute() && $stmt->affected_rows > 0) {
            $success = 'Request ' . ($action === 'approve' ? 'approved and sent to HR.' : 'rejected.');
        } else {
            $error = 'Could not update this request. It may have already been actioned.';
        }
        $stmt->close();
    }
}

// ---- Pending requests awaiting this manager's decision ----
$pendingStmt = $conn->prepare(
    "SELECT lr.*, lt.label AS leave_type_label, e.full_name, e.position
     FROM leave_requests lr
     JOIN leave_types lt ON lt.id = lr.leave_type_id
     JOIN employees e ON e.id = lr.employee_id
     WHERE lr.manager_id = ? AND lr.status = 'pending'
     ORDER BY lr.created_at ASC"
);
$pendingStmt->bind_param('i', $employee['id']);
$pendingStmt->execute();
$pending = $pendingStmt->get_result();

// ---- Recent decisions made by this manager ----
$historyStmt = $conn->prepare(
    "SELECT lr.*, lt.label AS leave_type_label, e.full_name
     FROM leave_requests lr
     JOIN leave_types lt ON lt.id = lr.leave_type_id
     JOIN employees e ON e.id = lr.employee_id
     WHERE lr.manager_id = ? AND lr.status != 'pending'
     ORDER BY lr.created_at DESC
     LIMIT 20"
);
$historyStmt->bind_param('i', $employee['id']);
$historyStmt->execute();
$history = $historyStmt->get_result();
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Team Approvals — LeaveSlip</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link
        href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@600;700&family=Inter:wght@400;500;600;700&family=IBM+Plex+Mono:wght@400;500&display=swap"
        rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
        }

        .font-display {
            font-family: 'Space Grotesk', sans-serif;
        }

        .font-mono-plex {
            font-family: 'IBM Plex Mono', monospace;
        }
    </style>
</head>

<body class="bg-slate-100 h-screen overflow-hidden">
    <div class="flex h-screen">
        <!-- Sidebar: fixed height, stays put while main content scrolls -->
        <aside class="w-60 shrink-0 bg-slate-900 text-white flex flex-col h-screen overflow-y-auto">
            <div class="px-5 py-6 border-b border-white/10">
                <div class="font-display font-bold text-lg"><span class="text-red-500">Redlink</span></div>
                <div class="text-xs text-white/50 mt-0.5">Leave Management</div>
            </div>
            <nav class="flex-1 px-3 py-4 space-y-1">
                <a href="dashboard.php"
                    class="block px-3 py-2 rounded-md text-sm font-medium text-white/70 hover:bg-white/5 hover:text-white">
                    My Leave Requests
                </a>
                <a href="manager_dashboard.php"
                    class="block px-3 py-2 rounded-md text-sm font-medium bg-red-500 text-white">
                    Team Approvals
                    <?php if ($pending->num_rows > 0): ?>
                        <span
                            class="ml-1 inline-flex items-center justify-center w-5 h-5 text-xs rounded-full bg-white/20"><?= e($pending->num_rows) ?></span>
                    <?php endif; ?>
                </a>
            </nav>
            <div class="px-4 py-4 border-t border-white/10">
                <div class="text-sm font-medium truncate"><?= e($employee['full_name']) ?></div>
                <div class="text-xs text-white/50 capitalize"><?= e($employee['role']) ?> ·
                    <?= e($employee['position']) ?></div>
                <a href="logout.php" class="mt-3 inline-block text-xs font-medium text-white/60 hover:text-white">Sign
                    out →</a>
            </div>
        </aside>

        <!-- Main content: only this area scrolls -->
        <main class="flex-1 min-w-0 h-screen overflow-y-auto">
            <div class="max-w-6xl mx-auto px-6 py-8 space-y-8">

                <div>
                    <h1 class="font-display text-xl font-bold text-slate-900">Team Approvals</h1>
                    <p class="text-sm text-slate-500 mt-1">Leave requests from your direct reports awaiting your
                        decision.</p>
                </div>

                <?php if ($error): ?>
                    <div class="text-sm bg-red-50 text-red-700 border border-red-200 rounded-md px-3 py-2"><?= e($error) ?>
                    </div>
                <?php endif; ?>
                <?php if ($success): ?>
                    <div class="text-sm bg-emerald-50 text-emerald-700 border border-emerald-200 rounded-md px-3 py-2">
                        <?= e($success) ?></div>
                <?php endif; ?>

                <div>
                    <?php if ($pending->num_rows === 0): ?>
                        <p class="text-sm text-slate-500 bg-white border border-slate-200 rounded-lg p-4">No pending
                            requests right now.</p>
                    <?php else: ?>
                        <div class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
                            <table class="w-full text-sm">
                                <thead>
                                    <tr class="bg-slate-50 border-b border-slate-200 text-left">
                                        <th class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500">
                                            Employee</th>
                                        <th class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500">
                                            Leave Type</th>
                                        <th class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500">
                                            Dates</th>
                                        <th class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500">
                                            Reason</th>
                                        <th class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500">
                                            Status</th>
                                        <th class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500">
                                            Action</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <?php while ($r = $pending->fetch_assoc()): ?>
                                        <tr class="align-top">
                                            <td class="px-4 py-4">
                                                <div class="font-medium text-slate-900"><?= e($r['full_name']) ?></div>
                                                <div class="text-xs text-slate-400 mt-0.5"><?= e($r['position']) ?></div>
                                            </td>
                                            <td class="px-4 py-4">
                                                <div class="text-slate-700"><?= e($r['leave_type_label']) ?></div>
                                                <div class="text-xs text-slate-400 mt-0.5">
                                                    <?= e(pay_type_label($r['pay_type'])) ?></div>
                                            </td>
                                            <td class="px-4 py-4">
                                                <div class="text-xs font-mono-plex text-slate-500">
                                                    <?= e(format_dt($r['date_from'])) ?><br>→ <?= e(format_dt($r['date_to'])) ?>
                                                </div>
                                                <div class="text-xs text-slate-400 mt-1"><?= e($r['no_of_days']) ?> day(s)</div>
                                            </td>
                                            <td class="px-4 py-4 max-w-xs text-slate-600"><?= e($r['reason']) ?></td>
                                            <td class="px-4 py-4">
                                                <span
                                                    class="inline-flex px-3 py-1 rounded-full border text-xs font-semibold bg-amber-50 text-amber-700 border-amber-200 whitespace-nowrap">
                                                    Pending
                                                </span>
                                            </td>
                                            <td class="px-4 py-4">
                                                <form method="POST" class="space-y-2 min-w-[180px]">
                                                    <input type="hidden" name="request_id" value="<?= e($r['id']) ?>">
                                                    <input type="text" name="remarks"
                                                        class="w-full rounded-md border border-slate-300 px-2.5 py-1.5 text-xs focus:outline-none focus:ring-2 focus:ring-emerald-500/40 focus:border-emerald-500"
                                                        placeholder="Remarks (optional)">
                                                    <div class="flex gap-2">
                                                        <button type="submit" name="action" value="approve"
                                                            class="flex-1 inline-flex items-center justify-center rounded-md bg-emerald-700 text-white text-xs font-medium px-3 py-1.5 hover:bg-emerald-800 transition-colors">
                                                            Approve
                                                        </button>
                                                        <button type="submit" name="action" value="reject"
                                                            class="flex-1 inline-flex items-center justify-center rounded-md bg-red-600 text-white text-xs font-medium px-3 py-1.5 hover:bg-red-700 transition-colors">
                                                            Reject
                                                        </button>
                                                    </div>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <div>
                    <h2 class="font-display text-lg font-bold text-slate-900 mb-3">Recent Decisions</h2>
                    <?php if ($history->num_rows === 0): ?>
                        <p class="text-sm text-slate-500">No decisions made yet.</p>
                    <?php else: ?>
                        <div class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
                            <table class="w-full text-sm">
                                <thead>
                                    <tr class="bg-slate-50 border-b border-slate-200 text-left">
                                        <th class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500">
                                            Employee</th>
                                        <th class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500">
                                            Leave Type</th>
                                        <th class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500">
                                            Dates</th>
                                        <th class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500">
                                            Your Remarks</th>
                                        <th class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500">
                                            Status</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <?php while ($r = $history->fetch_assoc()):
                                        $meta = status_meta($r['status']); ?>
                                        <tr>
                                            <td class="px-4 py-3 font-medium text-slate-900"><?= e($r['full_name']) ?></td>
                                            <td class="px-4 py-3 text-slate-700"><?= e($r['leave_type_label']) ?></td>
                                            <td class="px-4 py-3">
                                                <div class="text-xs font-mono-plex text-slate-500">
                                                    <?= e(format_dt($r['date_from'])) ?> → <?= e(format_dt($r['date_to'])) ?>
                                                </div>
                                                <div class="text-xs text    -slate-400 mt-1"><?= e($r['no_of_days']) ?> day(s)</div>
                                            </td>
                                            <td class="px-4 py-3 text-slate-500"><?= e($r['manager_remarks'] ?: '—') ?></td>
                                            <td class="px-4 py-3">
                                                <span
                                                    class="inline-flex px-3 py-1 rounded-full border text-xs font-semibold whitespace-nowrap <?= $meta['classes'] ?>">
                                                    <?= e($meta['label']) ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

            </div>
        </main>
    </div>
</body>

</html>