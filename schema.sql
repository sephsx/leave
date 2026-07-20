-- ============================================================
-- LeaveSlip — Employee ID login + Leave Balances
-- Import: mysql -u root -p < schema.sql
-- or paste into phpMyAdmin > SQL tab
-- ============================================================

CREATE DATABASE IF NOT EXISTS leave_system CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE leave_system;

-- 1. EMPLOYEES (login by employee_id, no password)
CREATE TABLE IF NOT EXISTS employees (
    id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id VARCHAR(20) NOT NULL UNIQUE,
    full_name VARCHAR(150) NOT NULL,
    position VARCHAR(150) NOT NULL,
    role ENUM('employee', 'manager', 'hr') NOT NULL DEFAULT 'employee',
    manager_id INT NULL,
    department VARCHAR(100) NULL,
    date_hired DATE NULL,
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_employees_manager FOREIGN KEY (manager_id) REFERENCES employees(id) ON DELETE SET NULL,
    INDEX idx_employees_manager (manager_id)
) ENGINE=InnoDB;

-- 2. LEAVE_TYPES (lookup table)
CREATE TABLE IF NOT EXISTS leave_types (
    id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(30) NOT NULL UNIQUE,
    label VARCHAR(50) NOT NULL,
    default_annual_days DECIMAL(4,1) NOT NULL DEFAULT 0,
    requires_detail BOOLEAN NOT NULL DEFAULT 0
) ENGINE=InnoDB;

INSERT INTO leave_types (code, label, default_annual_days, requires_detail) VALUES
    ('vacation',            'Vacation',               15.0, 0),
    ('emergency',           'Emergency',               5.0, 0),
    ('sick',                'Sick',                   15.0, 0),
    ('maternity_paternity', 'Maternity / Paternity',  60.0, 0),
    ('others',              'Others',                  0.0, 1)
ON DUPLICATE KEY UPDATE label = VALUES(label);

-- 3. LEAVE_BALANCES (per employee, per type, per year)
CREATE TABLE IF NOT EXISTS leave_balances (
    id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    leave_type_id INT NOT NULL,
    year YEAR NOT NULL,
    allocated_days DECIMAL(4,1) NOT NULL DEFAULT 0,
    used_days DECIMAL(4,1) NOT NULL DEFAULT 0,
    remaining_days DECIMAL(4,1) GENERATED ALWAYS AS (allocated_days - used_days) STORED,
    CONSTRAINT fk_balances_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    CONSTRAINT fk_balances_leave_type FOREIGN KEY (leave_type_id) REFERENCES leave_types(id) ON DELETE CASCADE,
    UNIQUE KEY uq_employee_type_year (employee_id, leave_type_id, year),
    INDEX idx_balances_employee (employee_id)
) ENGINE=InnoDB;

-- 4. LEAVE_REQUESTS
CREATE TABLE IF NOT EXISTS leave_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    leave_type_id INT NOT NULL,
    other_type_detail VARCHAR(190) NULL,
    pay_type ENUM('with_pay', 'without_pay') NOT NULL,
    no_of_days DECIMAL(4,1) NOT NULL,
    date_from DATETIME NOT NULL,
    date_to DATETIME NOT NULL,
    reason TEXT NOT NULL,
    status ENUM('pending', 'manager_approved', 'manager_rejected', 'hr_approved', 'hr_rejected')
        NOT NULL DEFAULT 'pending',
    manager_id INT NULL,
    manager_remarks TEXT NULL,
    manager_action_at DATETIME NULL,
    hr_id INT NULL,
    hr_remarks TEXT NULL,
    hr_action_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_requests_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    CONSTRAINT fk_requests_leave_type FOREIGN KEY (leave_type_id) REFERENCES leave_types(id),
    CONSTRAINT fk_requests_manager FOREIGN KEY (manager_id) REFERENCES employees(id) ON DELETE SET NULL,
    CONSTRAINT fk_requests_hr FOREIGN KEY (hr_id) REFERENCES employees(id) ON DELETE SET NULL,
    INDEX idx_requests_employee (employee_id),
    INDEX idx_requests_manager (manager_id),
    INDEX idx_requests_status (status)
) ENGINE=InnoDB;

-- ------------------------------------------------------------
-- Sample data so you can log in and test right away.
-- Login uses the employee_id column below (no password).
-- ------------------------------------------------------------
INSERT INTO employees (employee_id, full_name, position, role, manager_id, status) VALUES
    ('HR-0001',  'Hazel Reyes',   'HR Officer',        'hr',       NULL, 'active'),
    ('MGR-0001', 'Marco Guiao',   'Operations Manager','manager',  NULL, 'active'),
    ('EMP-0001', 'Joseph Olorbida', 'IT Staff',        'employee', 2,    'active');

INSERT INTO leave_balances (employee_id, leave_type_id, year, allocated_days, used_days)
SELECT e.id, lt.id, YEAR(CURDATE()), lt.default_annual_days, 0
FROM employees e
JOIN leave_types lt ON lt.code != 'others'
WHERE e.role = 'employee';
