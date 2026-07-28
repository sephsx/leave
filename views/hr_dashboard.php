<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/helpers.php';
require_role('hr');

$employee = current_employee();
$success = '';
$error = '';

// ---- Handle final approve/reject ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $request_id = (int) ($_POST['request_id'] ?? 0);
    $remarks    = trim($_POST['remarks'] ?? '');
    $action     = $_POST['action'];

    if ($action === 'reject') {
        $stmt = $conn->prepare(
            "UPDATE leave_requests
             SET status = 'hr_rejected', hr_remarks = ?
             WHERE id = ? AND status = 'manager_approved'"
        );
        $stmt->bind_param('si', $remarks, $request_id);
        if ($stmt->execute() && $stmt->affected_rows > 0) {
            $success = 'Request rejected.';
        } else {
            $error = 'Could not update this request. It may have already been actioned.';
        }
        $stmt->close();

    } elseif ($action === 'approve') {
        $conn->begin_transaction();
        try {
            // Lock and fetch the request row
            $getStmt = $conn->prepare(
                "SELECT employee_id, leave_type_id, no_of_days, date_from
                 FROM leave_requests
                 WHERE id = ? AND status = 'manager_approved'
                 FOR UPDATE"
            );
            $getStmt->bind_param('i', $request_id);
            $getStmt->execute();
            $reqRow = $getStmt->get_result()->fetch_assoc();
            $getStmt->close();

            if (!$reqRow) {
                throw new Exception('Request not found or already actioned.');
            }

            $upStmt = $conn->prepare(
                "UPDATE leave_requests SET status = 'hr_approved', hr_remarks = ? WHERE id = ?"
            );
            $upStmt->bind_param('si', $remarks, $request_id);
            $upStmt->execute();
            $upStmt->close();

            $year = date('Y', strtotime($reqRow['date_from']));

            $balStmt = $conn->prepare(
                "SELECT id FROM leave_balances WHERE employee_id = ? AND leave_type_id = ? AND year = ? FOR UPDATE"
            );
            $balStmt->bind_param('iis', $reqRow['employee_id'], $reqRow['leave_type_id'], $year);
            $balStmt->execute();
            $balRow = $balStmt->get_result()->fetch_assoc();
            $balStmt->close();

            if ($balRow) {
                $updBalStmt = $conn->prepare(
                    "UPDATE leave_balances
                     SET used_days = used_days + ?, remaining_days = remaining_days - ?
                     WHERE id = ?"
                );
                $updBalStmt->bind_param('ddi', $reqRow['no_of_days'], $reqRow['no_of_days'], $balRow['id']);
                $updBalStmt->execute();
                $updBalStmt->close();
            }
            // If no balance row exists (e.g. unallocated leave type), request is still
            // approved but there's nothing to deduct from — HR should set up an allocation.

            $conn->commit();
            $success = 'Request approved.' . (!$balRow ? ' Note: no leave balance record found for this employee/type/year, so nothing was deducted.' : '');
        } catch (Exception $e) {
            $conn->rollback();
            $error = 'Failed to approve request: ' . $e->getMessage();
        }
    }
}

// ---- Requests approved by manager, awaiting HR's final decision ----
$pendingStmt = $conn->prepare(
    "SELECT lr.*, lt.label AS leave_type_label, e.full_name, e.position, e.department
     FROM leave_requests lr
     JOIN leave_types lt ON lt.id = lr.leave_type_id
     JOIN employees e ON e.id = lr.employee_id
     WHERE lr.status = 'manager_approved'
     ORDER BY lr.created_at ASC"
);
$pendingStmt->execute();
$pending = $pendingStmt->get_result();

// ---- Recent HR decisions (company-wide) ----
$historyStmt = $conn->prepare(
    "SELECT lr.*, lt.label AS leave_type_label, e.full_name
     FROM leave_requests lr
     JOIN leave_types lt ON lt.id = lr.leave_type_id
     JOIN employees e ON e.id = lr.employee_id
     WHERE lr.status IN ('hr_approved', 'hr_rejected')
     ORDER BY lr.created_at DESC
     LIMIT 30"
);
$historyStmt->execute();
$history = $historyStmt->get_result();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR Approvals — LeaveSlip</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@600;700&family=Inter:wght@400;500;600;700&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; }
        .font-display { font-family: 'Space Grotesk', sans-serif; }
        .font-mono-plex { font-family: 'IBM Plex Mono', monospace; }
    </style>
    
</head>
<body class="bg-slate-100 min-h-screen">
    <div class="flex min-h-screen">
        <!-- Sidebar -->
        <aside class="w-60 shrink-0 bg-slate-900 text-white flex flex-col">
            <div class="px-5 py-6 border-b border-white/10">
                <div class="font-display font-bold text-lg"><span class="text-red-500">Redlink</span></div>
                <div class="text-xs text-white/50 mt-0.5">Leave Management</div>
            </div>
            <nav class="flex-1 px-3 py-4 space-y-1">
                <a href="dashboard.php" class="block px-3 py-2 rounded-md text-sm font-medium text-white/70 hover:bg-white/5 hover:text-white">
                    My Leave Requests
                </a>
                <a href="hr_dashboard.php" class="block px-3 py-2 rounded-md text-sm font-medium bg-red-500 text-white">
                    HR Approvals
                    <?php if ($pending->num_rows > 0): ?>
                        <span class="ml-1 inline-flex items-center justify-center w-5 h-5 text-xs rounded-full bg-white/20"><?= e($pending->num_rows) ?></span>
                    <?php endif; ?>
                </a>
            </nav>
            <div class="px-4 py-4 border-t border-white/10">
                <div class="text-sm font-medium truncate"><?= e($employee['full_name']) ?></div>
                <div class="text-xs text-white/50 capitalize"><?= e($employee['role']) ?> · <?= e($employee['position']) ?></div>
                <a href="logout.php" class="mt-3 inline-block text-xs font-medium text-white/60 hover:text-white">Sign out →</a>
            </div>
        </aside>

        <!-- Main content -->
        <main class="flex-1 min-w-0">
            <div class="max-w-5xl mx-auto px-6 py-8 space-y-8">

                <div>
                    <h1 class="font-display text-xl font-bold text-slate-900">HR Approvals</h1>
                    <p class="text-sm text-slate-500 mt-1">Manager-approved leave requests awaiting final HR decision.</p>
                </div>

                <?php if ($error): ?>
                    <div class="text-sm bg-red-50 text-red-700 border border-red-200 rounded-md px-3 py-2"><?= e($error) ?></div>
                <?php endif; ?>
                <?php if ($success): ?>
                    <div class="text-sm bg-emerald-50 text-emerald-700 border border-emerald-200 rounded-md px-3 py-2"><?= e($success) ?></div>
                <?php endif; ?>

                <div>
                    <?php if ($pending->num_rows === 0): ?>
                        <p class="text-sm text-slate-500 bg-white border border-slate-200 rounded-lg p-4">No requests awaiting HR approval.</p>
                    <?php else: ?>
                        <div class="space-y-4">
                            <?php while ($r = $pending->fetch_assoc()): ?>
                                <div class="bg-white border border-slate-200 rounded-xl shadow-sm p-5">
                                    <div class="flex items-start justify-between gap-4">
                                        <div>
                                            <div class="font-medium text-sm text-slate-900"><?= e($r['full_name']) ?>
                                                <span class="text-slate-400 font-normal">· <?= e($r['position']) ?><?= $r['department'] ? ' · ' . e($r['department']) : '' ?></span>
                                            </div>
                                            <div class="text-sm text-slate-700 mt-1">
                                                <?= e($r['leave_type_label']) ?>
                                                <span class="text-slate-400">· <?= e(pay_type_label($r['pay_type'])) ?></span>
                                            </div>
                                            <div class="text-xs text-slate-500 mt-1 font-mono-plex">
                                                <?= e(format_dt($r['date_from'])) ?> → <?= e(format_dt($r['date_to'])) ?> · <?= e($r['no_of_days']) ?> day(s)
                                            </div>
                                            <div class="text-sm text-slate-600 mt-2"><?= e($r['reason']) ?></div>
                                            <?php if ($r['manager_remarks']): ?>
                                                <div class="text-xs text-slate-500 mt-2">Manager remarks: <?= e($r['manager_remarks']) ?></div>
                                            <?php endif; ?>
                                        </div>
                                        <span class="shrink-0 inline-flex px-3 py-1 rounded-full border text-xs font-semibold bg-blue-50 text-blue-700 border-blue-200">
                                            Manager Approved
                                        </span>
                                    </div>

                                    <form method="POST" class="mt-4 flex items-end gap-3">
                                        <input type="hidden" name="request_id" value="<?= e($r['id']) ?>">
                                        <div class="flex-1">
                                            <label class="block text-xs font-semibold uppercase tracking-wide text-slate-500 mb-1.5">Remarks (optional)</label>
                                            <input type="text" name="remarks" class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500/40 focus:border-emerald-500" placeholder="Add a note...">
                                        </div>
                                        <button type="submit" name="action" value="approve" class="shrink-0 inline-flex items-center justify-center rounded-md bg-emerald-700 text-white text-sm font-medium px-4 py-2.5 hover:bg-emerald-800 transition-colors">
                                            Approve
                                        </button>
                                        <button type="submit" name="action" value="reject" class="shrink-0 inline-flex items-center justify-center rounded-md bg-red-600 text-white text-sm font-medium px-4 py-2.5 hover:bg-red-700 transition-colors">
                                            Reject
                                        </button>
                                    </form>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div>
                    <h2 class="font-display text-lg font-bold text-slate-900 mb-3">Recent HR Decisions</h2>
                    <?php if ($history->num_rows === 0): ?>
                        <p class="text-sm text-slate-500">No decisions made yet.</p>
                    <?php else: ?>
                        <div class="space-y-3">
                            <?php while ($r = $history->fetch_assoc()): $meta = status_meta($r['status']); ?>
                                <div class="bg-white border border-slate-200 rounded-lg p-4 flex items-start justify-between gap-4">
                                    <div>
                                        <div class="font-medium text-sm text-slate-900"><?= e($r['full_name']) ?>
                                            <span class="text-slate-400 font-normal">· <?= e($r['leave_type_label']) ?></span>
                                        </div>
                                        <div class="text-xs text-slate-500 mt-1 font-mono-plex">
                                            <?= e(format_dt($r['date_from'])) ?> → <?= e(format_dt($r['date_to'])) ?> · <?= e($r['no_of_days']) ?> day(s)
                                        </div>
                                        <?php if ($r['hr_remarks']): ?>
                                            <div class="text-xs text-slate-500 mt-2">Your remarks: <?= e($r['hr_remarks']) ?></div>
                                        <?php endif; ?>
                                    </div>
                                    <span class="shrink-0 inline-flex px-3 py-1 rounded-full border text-xs font-semibold <?= $meta['classes'] ?>">
                                        <?= e($meta['label']) ?>
                                    </span>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    <?php endif; ?>
                </div>

            </div>
        </main>
    </div>
</body>
</html> 