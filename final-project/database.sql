-- ==========================================================================
-- database.sql
-- Database: final_project_db
-- Import with:  mysql -u root -p < database.sql
--          or:  phpMyAdmin > Import > choose this file
--
-- Peso amounts use DECIMAL (never FLOAT/DOUBLE) so centavos are exact.
--   DECIMAL(12,2) holds up to 9,999,999,999.99
--   DECIMAL(10,2) holds up to    99,999,999.99
-- ==========================================================================

CREATE DATABASE IF NOT EXISTS final_project_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE final_project_db;

-- Philippine time, so the seeded admin's date_created matches what the app
-- saves (config/db.php also sets +08:00 on every connection)
SET time_zone = '+08:00';


-- --------------------------------------------------------------------------
-- 1. employees
-- The form labels say "Employee Number" and "Designation", but the columns
-- stay employee_code and position because payroll uses them.
-- contact_number is text so leading zeros (09xx...) and "+63" are kept.
-- address holds the full address joined from the address_line1 ... zip_code
-- parts, so older pages and reports keep working.
-- zip_code is CHAR(4) text so a leading zero is kept.
-- photo_path is relative to the project folder, e.g. uploads/employees/emp_....jpg
-- The newer columns allow NULL so rows saved before they existed stay valid.
-- --------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS employees (
    id                    INT UNSIGNED   NOT NULL AUTO_INCREMENT,
    employee_code         VARCHAR(20)    NOT NULL,
    first_name            VARCHAR(50)    NOT NULL,
    middle_name           VARCHAR(50)    NULL,
    last_name             VARCHAR(50)    NOT NULL,
    suffix                VARCHAR(10)    NULL,
    gender                VARCHAR(10)    NOT NULL,
    birth_date            DATE           NOT NULL,
    nationality           VARCHAR(50)    NOT NULL DEFAULT 'Filipino',
    civil_status          VARCHAR(20)    NULL,
    contact_number        VARCHAR(20)    NOT NULL,
    email                 VARCHAR(100)   NULL,
    social_media          VARCHAR(20)    NOT NULL DEFAULT 'None',
    social_media_id       VARCHAR(100)   NULL,
    address               VARCHAR(400)   NOT NULL,
    address_line1         VARCHAR(120)   NULL,
    address_line2         VARCHAR(80)    NULL,
    city                  VARCHAR(60)    NULL,
    province              VARCHAR(60)    NULL,
    country               VARCHAR(60)    NOT NULL DEFAULT 'Philippines',
    zip_code              CHAR(4)        NULL,
    department            VARCHAR(100)   NOT NULL,
    position              VARCHAR(100)   NOT NULL,
    rate_per_hour         DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
    date_hired            DATE           NOT NULL,
    qualified_dependents  VARCHAR(10)    NULL,
    employee_status       VARCHAR(20)    NULL,
    pay_date              DATE           NULL,
    photo_path            VARCHAR(255)   NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_employees_code (employee_code),
    KEY idx_employees_name (last_name, first_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- --------------------------------------------------------------------------
-- 2. users  (login accounts)
-- Created after employees because employee_code points to an employee.
-- password stores a password_hash() value, never plain text.
-- VARCHAR(255) leaves room for future hash algorithms.
-- role is shown on the page as "User Type" (Admin, Staff, Cashier).
-- user_status: only Active accounts can log in.
-- employee_code links the account to an employee (one account per employee).
-- It can be NULL, e.g. for the built-in admin account.
-- --------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
    id            INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    employee_code VARCHAR(20)   NULL,
    full_name     VARCHAR(150)  NOT NULL,
    username      VARCHAR(50)   NOT NULL,
    password      VARCHAR(255)  NOT NULL,
    role          VARCHAR(30)   NOT NULL DEFAULT 'Staff',
    user_status   VARCHAR(10)   NOT NULL DEFAULT 'Active',
    date_created  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_username (username),
    UNIQUE KEY uq_users_employee (employee_code),
    CONSTRAINT fk_users_employee
        FOREIGN KEY (employee_code) REFERENCES employees (employee_code)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Default admin account (no employee number, Active)
--   username: admin
--   password: admin123   (stored as a bcrypt hash; check it with password_verify())
INSERT IGNORE INTO users (full_name, username, password, role)
VALUES (
    'System Administrator',
    'admin',
    '$2y$10$SmVXfreXUC8RmpYqyPjt1.XN51sId2u6PUpkS4iB5KU322yBYBcni',
    'Admin'
);


-- --------------------------------------------------------------------------
-- 3. payroll
-- One row per payroll cut-off (semi-monthly).
-- employee_name, department, position and rate_per_hour are copied in at
-- save time, so a payslip stays as it was even if the employee record changes.
-- Hours use DECIMAL(6,2) so half hours (e.g. 7.50) are allowed.
--
-- Income:     basic (rate_per_hour x hours_worked), overtime (x 1.25),
--             honorarium and other income (each rate x hours).
--             gross_pay = basic_income + overtime_pay + honorarium_income + other_income
-- Regular deductions (computed from gross): sss, philhealth, pagibig, income_tax
-- Other deductions (typed in): the six loan / savings columns
-- total_deductions = regular + other;  net_pay = gross_pay - total_deductions
-- --------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS payroll (
    id                       INT UNSIGNED   NOT NULL AUTO_INCREMENT,
    payroll_code             VARCHAR(20)    NOT NULL,
    employee_code            VARCHAR(20)    NOT NULL,
    employee_name            VARCHAR(150)   NOT NULL,
    department               VARCHAR(100)   NOT NULL,
    position                 VARCHAR(100)   NOT NULL,
    rate_per_hour            DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
    hours_worked             DECIMAL(6,2)   NOT NULL DEFAULT 0.00,
    basic_income             DECIMAL(12,2)  NOT NULL DEFAULT 0.00,
    overtime_hours           DECIMAL(6,2)   NOT NULL DEFAULT 0.00,
    overtime_pay             DECIMAL(12,2)  NOT NULL DEFAULT 0.00,
    honorarium_rate          DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
    honorarium_hours         DECIMAL(6,2)   NOT NULL DEFAULT 0.00,
    honorarium_income        DECIMAL(12,2)  NOT NULL DEFAULT 0.00,
    other_rate               DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
    other_hours              DECIMAL(6,2)   NOT NULL DEFAULT 0.00,
    other_income             DECIMAL(12,2)  NOT NULL DEFAULT 0.00,
    gross_pay                DECIMAL(12,2)  NOT NULL DEFAULT 0.00,
    sss_deduction            DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
    philhealth_deduction     DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
    pagibig_deduction        DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
    income_tax               DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
    sss_loan                 DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
    pagibig_loan             DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
    faculty_savings_deposit  DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
    faculty_savings_loan     DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
    salary_loan              DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
    other_loans              DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
    total_deductions         DECIMAL(12,2)  NOT NULL DEFAULT 0.00,
    net_pay                  DECIMAL(12,2)  NOT NULL DEFAULT 0.00,
    pay_date                 DATE           NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_payroll_code (payroll_code),
    KEY idx_payroll_employee (employee_code),
    KEY idx_payroll_pay_date (pay_date),
    CONSTRAINT fk_payroll_employee
        FOREIGN KEY (employee_code) REFERENCES employees (employee_code)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- --------------------------------------------------------------------------
-- 4. pos_sales
-- One row per item sold. transaction_id is NOT unique, so one receipt
-- can hold several items under the same transaction_id.
-- barcode is text so leading zeros are kept (e.g. 0480012345678).
-- --------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS pos_sales (
    id               INT UNSIGNED   NOT NULL AUTO_INCREMENT,
    transaction_id   VARCHAR(30)    NOT NULL,
    cashier_name     VARCHAR(150)   NOT NULL,
    category         VARCHAR(50)    NOT NULL,
    barcode          VARCHAR(50)    NOT NULL,
    product_name     VARCHAR(150)   NOT NULL,
    unit_price       DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
    quantity         INT UNSIGNED   NOT NULL DEFAULT 1,
    discount_type    VARCHAR(30)    NOT NULL DEFAULT 'None',
    discount_amount  DECIMAL(10,2)  NOT NULL DEFAULT 0.00,
    total_amount     DECIMAL(12,2)  NOT NULL DEFAULT 0.00,
    payment_type     VARCHAR(30)    NOT NULL DEFAULT 'Cash',
    amount_given     DECIMAL(12,2)  NOT NULL DEFAULT 0.00,
    change_amount    DECIMAL(12,2)  NOT NULL DEFAULT 0.00,
    sale_date        DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_pos_transaction (transaction_id),
    KEY idx_pos_category (category),
    KEY idx_pos_sale_date (sale_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
