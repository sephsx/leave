<?php
// config/helpers.php

/**
 * HTML-escape a value for safe output.
 */
function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Format a stored datetime/date string into a readable display format.
 * Adjust the output format string as needed.
 */
function format_dt($value) {
    if (!$value) {
        return '';
    }
    $ts = strtotime($value);
    if ($ts === false) {
        return $value;
    }
    return date('M d, Y g:ia', $ts);
}

/**
 * Human-readable label for the pay_type field.
 */
function pay_type_label($pay_type) {
    switch ($pay_type) {
        case 'with_pay':
            return 'With Pay';
        case 'without_pay':
            return 'Without Pay';
        default:
            return ucfirst(str_replace('_', ' ', $pay_type));
    }
}

/**
 * Badge label + Tailwind classes for a leave_requests.status value.
 */
function status_meta($status) {
    switch ($status) {
        case 'pending':
            return ['label' => 'Pending', 'classes' => 'bg-amber-50 text-amber-700 border-amber-200'];
        case 'manager_approved':
            return ['label' => 'Manager Approved', 'classes' => 'bg-blue-50 text-blue-700 border-blue-200'];
        case 'manager_rejected':
            return ['label' => 'Rejected by Manager', 'classes' => 'bg-red-50 text-red-700 border-red-200'];
        case 'hr_approved':
            return ['label' => 'Approved', 'classes' => 'bg-emerald-50 text-emerald-700 border-emerald-200'];
        case 'hr_rejected':
            return ['label' => 'Rejected by HR', 'classes' => 'bg-red-50 text-red-700 border-red-200'];
        default:
            return ['label' => ucfirst(str_replace('_', ' ', $status)), 'classes' => 'bg-slate-50 text-slate-700 border-slate-200'];
    }
}