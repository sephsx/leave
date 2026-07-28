<?php
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/helpers.php';
require_login();

$employee = current_employee();
$currentYear = date('Y');
$success = '';
$error = '';

// ---- Handle new leave request submission ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'file_leave') {
    $leave_type_id = (int) $_POST['leave_type_id'];
    $other_type_detail = trim($_POST['other_type_detail'] ?? '');
    $pay_type = $_POST['pay_type'];
    $no_of_days = (float) $_POST['no_of_days'];
    $date_from = $_POST['date_from'];
    $date_to = $_POST['date_to'];
    $reason = trim($_POST['reason'] ?? '');

    if ($no_of_days <= 0 || $date_from === '' || $date_to === '' || $reason === '') {
        $error = 'Please fill out all required fields.';
    } elseif (strtotime($date_to) < strtotime($date_from)) {
        $error = '"Date/Time To" cannot be earlier than "Date/Time From".';
    } elseif (empty($employee['manager_id'])) {
        $error = 'You don\'t have a manager assigned yet. Please contact HR before filing a leave request.';
    } else {
        $stmt = $conn->prepare(
            "INSERT INTO leave_requests
                (employee_id, leave_type_id, other_type_detail, pay_type, no_of_days, date_from, date_to, reason, manager_id, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')"
        );
        // Types: employee_id(i), leave_type_id(i), other_type_detail(s), pay_type(s),
        //        no_of_days(d), date_from(s), date_to(s), reason(s), manager_id(i)
        $stmt->bind_param(
            'iissdsssi',
            $employee['id'],
            $leave_type_id,
            $other_type_detail,
            $pay_type,
            $no_of_days,
            $date_from,
            $date_to,
            $reason,
            $employee['manager_id']
        );

        if ($stmt->execute()) {
            $success = 'Leave request filed. It is now pending manager review.';
        } else {
            $error = 'Failed to file leave request: ' . $conn->error;
        }
        $stmt->close();
    }
}

// ---- Leave types for the form dropdown ----
$leaveTypes = $conn->query("SELECT id, code, label, requires_detail FROM leave_types ORDER BY id");

// ---- Leave balances for current year ----
$balanceStmt = $conn->prepare(
    "SELECT lt.label, lt.code, lb.allocated_days, lb.used_days, lb.remaining_days
     FROM leave_balances lb
     JOIN leave_types lt ON lt.id = lb.leave_type_id
     WHERE lb.employee_id = ? AND lb.year = ?
     ORDER BY lt.id"
);
$balanceStmt->bind_param('is', $employee['id'], $currentYear);
$balanceStmt->execute();
$balances = $balanceStmt->get_result();

// ---- Own leave request history ----
$historyStmt = $conn->prepare(
    "SELECT lr.*, lt.label AS leave_type_label
     FROM leave_requests lr
     JOIN leave_types lt ON lt.id = lr.leave_type_id
     WHERE lr.employee_id = ?
     ORDER BY lr.created_at DESC"
);
$historyStmt->bind_param('i', $employee['id']);
$historyStmt->execute();
$history = $historyStmt->get_result();

// ---- Role-specific pending counts, for sidebar nav badges ----
$managerPendingCount = 0;
if ($employee['role'] === 'manager') {
    $mgrCountStmt = $conn->prepare(
        "SELECT COUNT(*) AS cnt FROM leave_requests WHERE manager_id = ? AND status = 'pending'"
    );
    $mgrCountStmt->bind_param('i', $employee['id']);
    $mgrCountStmt->execute();
    $managerPendingCount = (int) $mgrCountStmt->get_result()->fetch_assoc()['cnt'];
    $mgrCountStmt->close();
}

$hrPendingCount = 0;
if ($employee['role'] === 'hr') {
    $hrCountResult = $conn->query(
        "SELECT COUNT(*) AS cnt FROM leave_requests WHERE status = 'manager_approved'"
    );
    $hrPendingCount = (int) $hrCountResult->fetch_assoc()['cnt'];
}
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard — LeaveSlip</title>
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
        <!-- Sidebar: fixed height, own scroll if its content ever overflows, stays put while main content scrolls -->
        <aside class="w-60 shrink-0 bg-slate-900 text-white flex flex-col h-screen overflow-y-auto">
            <div class="px-5 py-6 border-b border-white/10">
                <div class="font-display font-bold text-lg"><span class="text-red-500">Redlink</span></div>
                <div class="text-xs text-white/50 mt-0.5">Leave Management</div>
            </div>
            <nav class="flex-1 px-3 py-4 space-y-1">
                <a href="dashboard.php"
                    class="block px-3 py-2 rounded-md text-sm font-medium bg-red-500 text-white">
                    My Leave Requests
                </a>
                <?php if ($employee['role'] === 'manager'): ?>
                    <a href="manager_dashboard.php"
                        class="block px-3 py-2 rounded-md text-sm font-medium text-white/70 hover:bg-white/5 hover:text-white">
                        Team Approvals
                        <?php if ($managerPendingCount > 0): ?>
                            <span class="ml-1 inline-flex items-center justify-center w-5 h-5 text-xs rounded-full bg-white/20"><?= e($managerPendingCount) ?></span>
                        <?php endif; ?>
                    </a>
                <?php elseif ($employee['role'] === 'hr'): ?>
                    <a href="hr_dashboard.php"
                        class="block px-3 py-2 rounded-md text-sm font-medium text-white/70 hover:bg-white/5 hover:text-white">
                        HR Approvals
                        <?php if ($hrPendingCount > 0): ?>
                            <span class="ml-1 inline-flex items-center justify-center w-5 h-5 text-xs rounded-full bg-white/20"><?= e($hrPendingCount) ?></span>
                        <?php endif; ?>
                    </a>
                <?php endif; ?>
            </nav>
            <div class="px-4 py-4 border-t border-white/10">
                <div class="text-sm font-medium truncate"><?= e($employee['full_name']) ?></div>
                <div class="text-xs text-white/50 capitalize"><?= e($employee['role']) ?> ·
                    <?= e($employee['position']) ?></div>
                <a href="logout.php" class="mt-3 inline-block text-xs font-medium text-white/60 hover:text-white">Sign
                    out →</a>
            </div>
        </aside>

        <!-- Main content: this is the only scrollable region -->
        <main class="flex-1 min-w-0 h-screen overflow-y-auto">
            <div class="max-w-5xl mx-auto px-6 py-8 space-y-8">

                <div>
                    <h1 class="font-display text-xl font-bold text-slate-900">My Leave Balance</h1>
                    <p class="text-sm text-slate-500 mt-1">Allocated days for <?= e($currentYear) ?>.</p>
                </div>

                <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                    <?php if ($balances->num_rows === 0): ?>
                        <div class="col-span-full text-sm text-slate-500 bg-white border border-slate-200 rounded-lg p-4">
                            No leave balance set up yet for this year. Contact HR to have your allocation configured.
                        </div>
                    <?php else: ?>
                        <?php while ($b = $balances->fetch_assoc()): ?>
                            <div class="bg-white border border-slate-200 rounded-lg p-4">
                                <div class="text-xs font-semibold uppercase tracking-wide text-slate-400"><?= e($b['label']) ?>
                                </div>
                                <div class="font-display text-2xl font-bold text-slate-900 mt-1">
                                    <?= e($b['remaining_days']) ?>
                                    <span class="text-sm font-normal text-slate-400">/ <?= e($b['allocated_days']) ?>
                                        days</span>
                                </div>
                                <div class="text-xs text-slate-400 mt-1"><?= e($b['used_days']) ?> used</div>
                            </div>
                        <?php endwhile; ?>
                    <?php endif; ?>
                </div>

                <div>
                    <h2 class="font-display text-lg font-bold text-slate-900 mb-3">File a Leave Request</h2>
                    <div class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
                        <form method="POST" class="p-6 space-y-5">
                            <input type="hidden" name="action" value="file_leave">

                            <?php if ($error): ?>
                                <div class="text-sm bg-red-50 text-red-700 border border-red-200 rounded-md px-3 py-2">
                                    <?= e($error) ?></div>
                            <?php endif; ?>
                            <?php if ($success): ?>
                                <div
                                    class="text-sm bg-emerald-50 text-emerald-700 border border-emerald-200 rounded-md px-3 py-2">
                                    <?= e($success) ?></div>
                            <?php endif; ?>

                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label
                                        class="block text-xs font-semibold uppercase tracking-wide text-slate-500 mb-1.5">Full
                                        Name</label>
                                    <input
                                        class="w-full rounded-md border border-slate-200 bg-slate-50 px-3 py-2 text-sm"
                                        value="<?= e($employee['full_name']) ?>" disabled>
                                </div>
                                <div>
                                    <label
                                        class="block text-xs font-semibold uppercase tracking-wide text-slate-500 mb-1.5">Position</label>
                                    <input
                                        class="w-full rounded-md border border-slate-200 bg-slate-50 px-3 py-2 text-sm"
                                        value="<?= e($employee['position']) ?>" disabled>
                                </div>
                            </div>

                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label
                                        class="block text-xs font-semibold uppercase tracking-wide text-slate-500 mb-1.5">With
                                        Pay / Without Pay</label>
                                    <select name="pay_type"
                                        class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500/40 focus:border-emerald-500">
                                        <option value="with_pay">With Pay</option>
                                        <option value="without_pay">Without Pay</option>
                                    </select>
                                </div>
                                <div>
                                    <label
                                        class="block text-xs font-semibold uppercase tracking-wide text-slate-500 mb-1.5">Leave
                                        Type</label>
                                    <select name="leave_type_id" id="leave_type_id" onchange="toggleOtherDetail(this)"
                                        class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500/40 focus:border-emerald-500">
                                        <?php while ($lt = $leaveTypes->fetch_assoc()): ?>
                                            <option value="<?= e($lt['id']) ?>"
                                                data-requires-detail="<?= e($lt['requires_detail']) ?>">
                                                <?= e($lt['label']) ?>
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                            </div>

                            <div id="other_detail_wrap" class="hidden">
                                <label
                                    class="block text-xs font-semibold uppercase tracking-wide text-slate-500 mb-1.5">Specify
                                    Leave Type</label>
                                <input type="text" name="other_type_detail"
                                    class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500/40 focus:border-emerald-500"
                                    placeholder="e.g. Bereavement, Solo Parent, etc.">
                            </div>

                            <div class="grid grid-cols-3 gap-4">
                                <div>
                                    <label
                                        class="block text-xs font-semibold uppercase tracking-wide text-slate-500 mb-1.5">From
                                        Date/Time</label>
                                    <input type="datetime-local" name="date_from" id="date_from" required
                                        onchange="calcNoOfDays()"
                                        class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500/40 focus:border-emerald-500">
                                </div>
                                <div>
                                    <label
                                        class="block text-xs font-semibold uppercase tracking-wide text-slate-500 mb-1.5">To
                                        Date/Time</label>
                                    <input type="datetime-local" name="date_to" id="date_to" required
                                        onchange="calcNoOfDays()"
                                        class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500/40 focus:border-emerald-500">
                                </div>
                                <div>
                                    <label
                                        class="block text-xs font-semibold uppercase tracking-wide text-slate-500 mb-1.5">No.
                                        of Day/s</label>
                                    <input type="number" name="no_of_days" id="no_of_days" min="0.5" step="0.5" required
                                        readonly
                                        class="w-full rounded-md border border-slate-300 bg-slate-50 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500/40 focus:border-emerald-500"
                                        placeholder="Auto-calculated">
                                </div>
                            </div>

                            <div>
                                <label
                                    class="block text-xs font-semibold uppercase tracking-wide text-slate-500 mb-1.5">Reason</label>
                                <textarea name="reason" rows="3" required
                                    class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500/40 focus:border-emerald-500"></textarea>
                            </div>

                            <button type="submit"
                                class="inline-flex items-center justify-center rounded-md bg-emerald-700 text-white text-sm font-medium px-4 py-2.5 hover:bg-emerald-800 transition-colors">
                                File Leave Request
                            </button>
                        </form>
                    </div>
                </div>

                <div>
                    <h2 class="font-display text-lg font-bold text-slate-900 mb-3">My Requests</h2>
                    <?php if ($history->num_rows === 0): ?>
                        <p class="text-sm text-slate-500">No leave requests filed yet.</p>
                    <?php else: ?>
                        <div class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
                            <table class="w-full text-sm">
                                <thead>
                                    <tr class="bg-slate-50 border-b border-slate-200 text-left">
                                        <th class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500">Leave Type</th>
                                        <th class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500">Dates</th>
                                        <th class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500">Reason</th>
                                        <th class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500">Remarks</th>
                                        <th class="px-4 py-3 text-xs font-semibold uppercase tracking-wide text-slate-500">Status</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <?php while ($r = $history->fetch_assoc()):
                                        $meta = status_meta($r['status']); ?>
                                        <tr class="align-top">
                                            <td class="px-4 py-4">
                                                <div class="font-medium text-slate-900"><?= e($r['leave_type_label']) ?></div>
                                                <div class="text-xs text-slate-400 mt-0.5"><?= e(pay_type_label($r['pay_type'])) ?></div>
                                            </td>
                                            <td class="px-4 py-4">
                                                <div class="text-xs font-mono-plex text-slate-500">
                                                    <?= e(format_dt($r['date_from'])) ?><br>→ <?= e(format_dt($r['date_to'])) ?>
                                                </div>
                                                <div class="text-xs text-slate-400 mt-1"><?= e($r['no_of_days']) ?> day(s)</div>
                                            </td>
                                            <td class="px-4 py-4 max-w-xs text-slate-600"><?= e($r['reason']) ?></td>
                                            <td class="px-4 py-4 max-w-xs">
                                                <?php if ($r['manager_remarks']): ?>
                                                    <div class="text-xs text-slate-500">Manager: <?= e($r['manager_remarks']) ?></div>
                                                <?php endif; ?>
                                                <?php if ($r['hr_remarks']): ?>
                                                    <div class="text-xs text-slate-500 mt-1">HR: <?= e($r['hr_remarks']) ?></div>
                                                <?php endif; ?>
                                                <?php if (!$r['manager_remarks'] && !$r['hr_remarks']): ?>
                                                    <span class="text-xs text-slate-400">—</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="px-4 py-4">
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

    <script>
        function toggleOtherDetail(select) {
            const opt = select.options[select.selectedIndex];
            const wrap = document.getElementById('other_detail_wrap');
            if (opt.dataset.requiresDetail === '1') {
                wrap.classList.remove('hidden');
            } else {
                wrap.classList.add('hidden');
            }
        }

        function calcNoOfDays() {
            const fromVal = document.getElementById('date_from').value;
            const toVal = document.getElementById('date_to').value;
            const daysField = document.getElementById('no_of_days');

            if (!fromVal || !toVal) {
                daysField.value = '';
                return;
            }

            const from = new Date(fromVal);
            const to = new Date(toVal);
            const diffMs = to - from;

            if (diffMs <= 0) {
                daysField.value = '';
                return;
            }

            // Convert ms -> days, round to nearest 0.5
            let days = diffMs / (1000 * 60 * 60 * 24);
            days = Math.round(days * 2) / 2;
            if (days < 0.5) days = 0.5;

            daysField.value = days;
        }

        document.addEventListener('DOMContentLoaded', function () {
            toggleOtherDetail(document.getElementById('leave_type_id'));
        });
    </script>
</body>

</html>