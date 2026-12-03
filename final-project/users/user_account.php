<?php
/**
 * users/user_account.php
 * User Account form (loads inside the admin iframe).
 * Each account is linked to an employee; Full Name comes from the employee record.
 *  - Search (Username):        loads an account, so it can be updated or deleted
 *  - Search (Employee Number): shows the employee's photo, name, department and designation
 *  - Save:   adds a NEW account (never changes an existing one)
 *  - Update: changes the loaded account's user type, status or password
 *            (a blank password keeps the old one)
 *  - Delete: removes the loaded account after a confirmation pop-up
 * The account you are logged in with can't be deleted or set to Inactive,
 * and neither can the main admin account.
 */
require_once __DIR__ . '/../config/auth.php';   // session check
require_once __DIR__ . '/../config/db.php';     // $pdo

$userTypes = ['Admin', 'Staff', 'Cashier'];      // saved in the `role` column
$statuses  = ['Active', 'Inactive'];

// Accounts that can never be deleted or deactivated, so nobody gets locked out
const MAIN_ADMIN_USERNAME = 'admin';
$currentUserId   = (int) $_SESSION['user_id'];
$currentUsername = $_SESSION['username'] ?? '';

// Values kept on the form (passwords are never sent back to the browser)
$fields = [
    'search_username' => '',
    'employee_code'   => '',
    'username'        => '',
    'role'            => '',
    'user_status'     => 'Active',
];
$loadedUser  = false;   // the account found by Search (the one Update / Delete change)
$employee    = false;   // the linked employee shown in the read-only boxes
$errors      = [];
$fieldErrors = [];

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function findUser(PDO $pdo, $username)
{
    $stmt = $pdo->prepare(
        'SELECT id, employee_code, full_name, username, role, user_status
           FROM users WHERE username = ? LIMIT 1'
    );
    $stmt->execute([$username]);
    return $stmt->fetch();
}

function findEmployee(PDO $pdo, $code)
{
    $stmt = $pdo->prepare(
        'SELECT employee_code, first_name, middle_name, last_name, suffix, department, position, photo_path
           FROM employees WHERE employee_code = ? LIMIT 1'
    );
    $stmt->execute([$code]);
    return $stmt->fetch();
}

// Username of the account already linked to this employee, or false
function accountOfEmployee(PDO $pdo, $code)
{
    $stmt = $pdo->prepare('SELECT username FROM users WHERE employee_code = ? LIMIT 1');
    $stmt->execute([$code]);
    return $stmt->fetchColumn();
}

// "Juan P. Dela Cruz Jr." from the employee record
function employeeFullName(array $emp)
{
    $name = $emp['first_name'];
    if (!empty($emp['middle_name'])) {
        $name .= ' ' . mb_substr($emp['middle_name'], 0, 1) . '.';
    }
    $name .= ' ' . $emp['last_name'];
    if (!empty($emp['suffix'])) {
        $name .= ' ' . $emp['suffix'];
    }
    return $name;
}

// Can this account be deleted / set to Inactive? Returns the reason it can't, or ''.
function protectedReason(array $user, $currentUserId, $what)
{
    if ((int) $user['id'] === $currentUserId) {
        return "You cannot $what the account you are logged in with.";
    }
    if (strcasecmp($user['username'], MAIN_ADMIN_USERNAME) === 0) {
        return "The main admin account cannot be {$what}d.";
    }
    return '';
}

// Checks the password boxes. $required = false lets both stay blank (Update keeps the old one).
function checkPassword($password, $confirm, $required, array &$fieldErrors)
{
    if ($password === '' && $confirm === '' && !$required) {
        return;
    }
    if ($password === '') {
        $fieldErrors['password'] = $required ? 'Password is required.' : 'Type the new password, or leave both boxes blank.';
    } elseif (strlen($password) < 8 || strlen($password) > 72) {
        $fieldErrors['password'] = 'Password must be 8 to 72 characters.';
    }
    if ($confirm === '') {
        $fieldErrors['confirm_password'] = 'Please confirm the password.';
    } elseif ($password !== '' && $confirm !== $password) {
        $fieldErrors['confirm_password'] = 'Passwords do not match.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';
    foreach ($fields as $name => $default) {
        $fields[$name] = trim($_POST[$name] ?? '');
    }
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm_password'] ?? '';

    // An account loaded earlier: its username and employee can't be changed here
    $loadedName = trim($_POST['loaded_username'] ?? '');
    if ($loadedName !== '' && $action !== 'search') {
        $loadedUser = findUser($pdo, $loadedName);
        if ($loadedUser) {
            $fields['username']      = $loadedUser['username'];
            $fields['employee_code'] = (string) $loadedUser['employee_code'];
        } else {
            $errors[] = 'Account "' . $loadedName . '" no longer exists. Click Cancel to start over.';
        }
    }

    // ------------------------------------------------------------------
    // SEARCH ACCOUNT: load it so it can be updated or deleted
    // ------------------------------------------------------------------
    if ($action === 'search') {
        if ($fields['search_username'] === '') {
            $fieldErrors['search_username'] = 'Enter a username to search.';
        } else {
            $user = findUser($pdo, $fields['search_username']);
            if ($user) {
                $loadedUser              = $user;
                $fields['employee_code'] = (string) $user['employee_code'];
                $fields['username']      = $user['username'];
                $fields['role']          = $user['role'];
                $fields['user_status']   = $user['user_status'];
            } else {
                $fieldErrors['search_username'] = 'Username "' . $fields['search_username'] . '" was not found.';
                $fields['employee_code'] = $fields['username'] = $fields['role'] = '';
                $fields['user_status']   = 'Active';
            }
        }
    }

    // ------------------------------------------------------------------
    // SEARCH EMPLOYEE: show the employee's details (new accounts only)
    // ------------------------------------------------------------------
    if ($action === 'find_employee' && !$loadedUser && empty($errors)) {
        if ($fields['employee_code'] === '') {
            $fieldErrors['employee_code'] = 'Enter an Employee Number to search.';
        } else {
            $employee = findEmployee($pdo, $fields['employee_code']);
            if (!$employee) {
                $fieldErrors['employee_code'] = 'Employee Number "' . $fields['employee_code'] . '" does not exist.';
            } elseif ($taken = accountOfEmployee($pdo, $employee['employee_code'])) {
                $fieldErrors['employee_code'] = 'This employee already has an account (username "' . $taken . '").';
            }
        }
    }

    // ------------------------------------------------------------------
    // SAVE: add a NEW account only
    // ------------------------------------------------------------------
    if ($action === 'save' && empty($errors)) {
        if ($loadedUser) {
            $errors[] = 'This account already exists. Click Update to save your changes, or Cancel to add a new one.';
        } else {
            // Employee: required, must exist, and can have only one account
            if ($fields['employee_code'] === '') {
                $fieldErrors['employee_code'] = 'Employee Number is required. Search for the employee first.';
            } else {
                $employee = findEmployee($pdo, $fields['employee_code']);
                if (!$employee) {
                    $fieldErrors['employee_code'] = 'Employee Number "' . $fields['employee_code'] . '" does not exist.';
                } elseif ($taken = accountOfEmployee($pdo, $employee['employee_code'])) {
                    $fieldErrors['employee_code'] = 'This employee already has an account (username "' . $taken . '").';
                }
            }

            if ($fields['username'] === '') {
                $fieldErrors['username'] = 'Username is required.';
            } elseif (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $fields['username'])) {
                $fieldErrors['username'] = 'Use 3 to 50 letters, numbers, dots, dashes or underscores (no spaces).';
            } elseif (findUser($pdo, $fields['username'])) {
                // Save never overwrites an account
                $fieldErrors['username'] = 'Username "' . $fields['username'] . '" is already taken.';
            }

            checkPassword($password, $confirm, true, $fieldErrors);

            if (!in_array($fields['role'], $userTypes, true)) {
                $fieldErrors['role'] = $fields['role'] === '' ? 'User Type is required.' : 'Please choose Admin, Staff or Cashier.';
                $fields['role'] = '';
            }
            if (!in_array($fields['user_status'], $statuses, true)) {
                $fieldErrors['user_status'] = 'Please choose Active or Inactive.';
                $fields['user_status'] = 'Active';
            }

            if (empty($fieldErrors)) {
                try {
                    $stmt = $pdo->prepare(
                        'INSERT INTO users (employee_code, full_name, username, password, role, user_status)
                         VALUES (:employee_code, :full_name, :username, :password, :role, :user_status)'
                    );
                    $stmt->execute([
                        ':employee_code' => $employee['employee_code'],
                        ':full_name'     => employeeFullName($employee),   // always from the employee record
                        ':username'      => $fields['username'],
                        ':password'      => password_hash($password, PASSWORD_DEFAULT),
                        ':role'          => $fields['role'],
                        ':user_status'   => $fields['user_status'],
                    ]);

                    header('Location: user_account.php?saved=1');   // refresh can't insert twice
                    exit;

                } catch (PDOException $ex) {
                    if ($ex->getCode() === '23000') {
                        // Someone used the same username or employee at the same moment
                        $errors[] = 'That username or employee already has an account. Please check and try again.';
                    } else {
                        error_log('User insert failed: ' . $ex->getMessage());
                        $errors[] = 'Something went wrong while saving. Please try again.';
                    }
                }
            }
        }
    }

    // ------------------------------------------------------------------
    // UPDATE: change the loaded account's user type, status or password
    // ------------------------------------------------------------------
    if ($action === 'update' && empty($errors)) {
        if (!$loadedUser) {
            $errors[] = 'Search for a username first, then click Update.';
        } else {
            if (!in_array($fields['role'], $userTypes, true)) {
                $fieldErrors['role'] = 'Please choose Admin, Staff or Cashier.';
                $fields['role'] = $loadedUser['role'];
            }
            if (!in_array($fields['user_status'], $statuses, true)) {
                $fieldErrors['user_status'] = 'Please choose Active or Inactive.';
                $fields['user_status'] = $loadedUser['user_status'];
            } elseif ($fields['user_status'] === 'Inactive'
                      && ($reason = protectedReason($loadedUser, $currentUserId, 'deactivate')) !== '') {
                $fieldErrors['user_status'] = $reason;
            }

            checkPassword($password, $confirm, false, $fieldErrors);

            if (empty($fieldErrors)) {
                $sql    = 'UPDATE users SET role = :role, user_status = :user_status';
                $params = [
                    ':role'        => $fields['role'],
                    ':user_status' => $fields['user_status'],
                    ':id'          => $loadedUser['id'],
                ];
                if ($password !== '') {   // blank password = keep the old one
                    $sql .= ', password = :password';
                    $params[':password'] = password_hash($password, PASSWORD_DEFAULT);
                }
                $stmt = $pdo->prepare($sql . ' WHERE id = :id');
                $stmt->execute($params);

                // Changing your own user type takes effect right away
                if ((int) $loadedUser['id'] === $currentUserId) {
                    $_SESSION['role'] = $fields['role'];
                }

                header('Location: user_account.php?updated=1');
                exit;
            }
        }
    }

    // ------------------------------------------------------------------
    // DELETE: remove the account found by Search
    // ------------------------------------------------------------------
    if ($action === 'delete') {
        $target = trim($_POST['delete_username'] ?? '');
        $user   = $target !== '' ? findUser($pdo, $target) : false;

        if (!$user) {
            $errors[] = 'Search for an existing username before deleting.';
        } elseif (($reason = protectedReason($user, $currentUserId, 'delete')) !== '') {
            $errors[] = $reason;
        } else {
            $stmt = $pdo->prepare('DELETE FROM users WHERE id = ?');
            $stmt->execute([$user['id']]);

            header('Location: user_account.php?deleted=1');
            exit;
        }

        // Keep showing the account that failed to delete
        if ($user) {
            $loadedUser                = $user;
            $fields['search_username'] = $user['username'];
            $fields['employee_code']   = (string) $user['employee_code'];
            $fields['username']        = $user['username'];
            $fields['role']            = $user['role'];
            $fields['user_status']     = $user['user_status'];
        }
    }

    if (!empty($fieldErrors) && empty($errors)) {
        $errors[] = 'Please fix the highlighted fields below.';
    }
}

// Linked employee for the read-only boxes
if (!$employee && $fields['employee_code'] !== '' && !isset($fieldErrors['employee_code'])) {
    $employee = findEmployee($pdo, $fields['employee_code']);
}
if ($employee) {
    $fullName = employeeFullName($employee);
} elseif ($loadedUser) {
    $fullName = $loadedUser['full_name'];   // e.g. the admin account, which has no employee
} else {
    $fullName = '';
}

// Photo URL only for a saved file in uploads/employees/ that still exists
function photoUrl($path)
{
    if (!$path || !preg_match('#^uploads/employees/[A-Za-z0-9_]+\.(jpg|png|webp)$#', $path)) {
        return '';
    }
    return is_file(__DIR__ . '/../' . $path) ? '../' . $path : '';
}
$photo    = $employee ? photoUrl($employee['photo_path']) : '';
$isLoaded = (bool) $loadedUser;
$emp      = function ($column) use ($employee) {
    return $employee ? (string) $employee[$column] : '';
};

// Success pop-up after the reload
$successMessage = '';
$successTitle   = '';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if (isset($_GET['saved'])) {
        [$successTitle, $successMessage] = ['Saved', 'User account saved successfully!'];
    } elseif (isset($_GET['updated'])) {
        [$successTitle, $successMessage] = ['Updated', 'User account updated successfully!'];
    } elseif (isset($_GET['deleted'])) {
        [$successTitle, $successMessage] = ['Deleted', 'User account deleted successfully!'];
    }
}

function invalid($name, $fieldErrors)
{
    return isset($fieldErrors[$name]) ? ' is-invalid' : '';
}
function fieldError($name, $fieldErrors)
{
    return isset($fieldErrors[$name])
        ? '<span class="form-error">' . e($fieldErrors[$name]) . '</span>'
        : '';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Account</title>
    <link rel="icon" type="image/svg+xml" href="../assets/img/favicon.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@500;600;700&display=swap">
    <!-- ?v= changes whenever style.css changes, so browsers never keep an old copy -->
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>">
</head>
<body>

<main class="page">

    <div class="page-header">
        <div>
            <h1>USER ACCOUNT</h1>
            <p class="subtitle">Create login accounts for employees, or look one up by username to update or delete it.</p>
        </div>
    </div>

    <form id="userForm" method="post" action="user_account.php" autocomplete="off">
        <!-- Account loaded with Search; Update changes this account -->
        <input type="hidden" id="loaded_username" name="loaded_username"
               value="<?= $isLoaded ? e($loadedUser['username']) : '' ?>">

        <div class="card">
            <div class="card-header">
                <h2>Account Information</h2>
                <span class="text-small text-muted"><span class="required">*</span> Required field</span>
            </div>

            <div class="card-body">

                <!-- Inline error message (hidden unless something failed) -->
                <div class="alert alert-error" id="formAlert" role="alert" <?= empty($errors) ? 'hidden' : '' ?>>
                    <?php foreach ($errors as $error): ?>
                        <div><?= e($error) ?></div>
                    <?php endforeach; ?>
                </div>

                <!-- Lookup -->
                <section class="form-section">
                    <h3 class="form-section-title">Find Account</h3>
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="search_username">Search by Username</label>
                            <div class="input-group">
                                <input type="search" id="search_username" name="search_username"
                                       class="<?= invalid('search_username', $fieldErrors) ?>"
                                       value="<?= e($fields['search_username']) ?>"
                                       maxlength="50" placeholder="Enter a username">
                                <!-- formnovalidate: Search works even while the details below are empty -->
                                <button type="submit" class="btn btn-search" id="btnSearchUser"
                                        name="action" value="search" formnovalidate>Search</button>
                            </div>
                            <?= fieldError('search_username', $fieldErrors) ?>
                        </div>
                    </div>
                </section>

                <!-- Linked employee (read-only details come from the employee record) -->
                <section class="form-section">
                    <h3 class="form-section-title">Employee</h3>
                    <div class="photo-layout photo-layout-sm">
                        <div class="photo-upload">
                            <div class="photo-box">
                                <img id="empPhoto" src="<?= e($photo) ?>" alt="Employee photo" <?= $photo === '' ? 'hidden' : '' ?>>
                                <svg class="photo-icon" id="empPhotoIcon" viewBox="0 0 24 24" aria-hidden="true"
                                     <?= $photo !== '' ? 'style="display:none"' : '' ?>>
                                    <circle cx="12" cy="8" r="4.2"/>
                                    <path d="M3.5 21c0-4.4 3.8-7.5 8.5-7.5s8.5 3.1 8.5 7.5z"/>
                                </svg>
                            </div>
                        </div>

                        <div class="form-grid cols-4">
                            <div class="form-group span-2">
                                <label for="employee_code">Employee Number <span class="required" id="empStar" <?= $isLoaded ? 'hidden' : '' ?>>*</span></label>
                                <div class="input-group">
                                    <input type="text" id="employee_code" name="employee_code"
                                           class="<?= invalid('employee_code', $fieldErrors) ?>"
                                           value="<?= e($fields['employee_code']) ?>"
                                           maxlength="20" placeholder="<?= $isLoaded ? 'No employee linked' : 'e.g. EMP-0001' ?>"
                                           <?= $isLoaded ? 'readonly' : 'required' ?>>
                                    <button type="submit" class="btn btn-search" id="btnFindEmployee"
                                            name="action" value="find_employee" formnovalidate <?= $isLoaded ? 'disabled' : '' ?>>Search</button>
                                </div>
                                <?= fieldError('employee_code', $fieldErrors) ?>
                            </div>
                            <div class="form-group">
                                <label for="department">Department</label>
                                <input type="text" id="department" class="emp-info" value="<?= e($emp('department')) ?>" placeholder="—" readonly>
                            </div>
                            <div class="form-group">
                                <label for="designation">Designation</label>
                                <input type="text" id="designation" class="emp-info" value="<?= e($emp('position')) ?>" placeholder="—" readonly>
                            </div>

                            <div class="form-group">
                                <label for="first_name">First Name</label>
                                <input type="text" id="first_name" class="emp-info" value="<?= e($emp('first_name')) ?>" placeholder="—" readonly>
                            </div>
                            <div class="form-group">
                                <label for="middle_name">Middle Name</label>
                                <input type="text" id="middle_name" class="emp-info" value="<?= e($emp('middle_name')) ?>" placeholder="—" readonly>
                            </div>
                            <div class="form-group">
                                <label for="last_name">Last Name</label>
                                <input type="text" id="last_name" class="emp-info" value="<?= e($emp('last_name')) ?>" placeholder="—" readonly>
                            </div>
                            <div class="form-group">
                                <label for="suffix">Suffix</label>
                                <input type="text" id="suffix" class="emp-info" value="<?= e($emp('suffix')) ?>" placeholder="—" readonly>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- Account details -->
                <section class="form-section">
                    <h3 class="form-section-title">Account Details</h3>
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="full_name">Full Name</label>
                            <!-- Filled in from the employee record; not typed -->
                            <input type="text" id="full_name" class="emp-info"
                                   value="<?= e($fullName) ?>" placeholder="Filled in from the employee" readonly>
                        </div>
                        <div class="form-group">
                            <label for="username">Username <span class="required">*</span></label>
                            <input type="text" id="username" name="username"
                                   class="<?= invalid('username', $fieldErrors) ?>"
                                   value="<?= e($fields['username']) ?>"
                                   maxlength="50" placeholder="e.g. msantos" required <?= $isLoaded ? 'readonly' : '' ?>>
                            <?= fieldError('username', $fieldErrors) ?>
                        </div>

                        <div class="form-group">
                            <label for="password">Password <span class="required pw-star" <?= $isLoaded ? 'hidden' : '' ?>>*</span></label>
                            <input type="password" id="password" name="password"
                                   class="<?= invalid('password', $fieldErrors) ?>"
                                   maxlength="72"
                                   placeholder="<?= $isLoaded ? 'Leave blank to keep the current password' : 'At least 8 characters' ?>"
                                   autocomplete="new-password" <?= $isLoaded ? '' : 'required' ?>>
                            <?= fieldError('password', $fieldErrors) ?>
                        </div>
                        <div class="form-group">
                            <label for="confirm_password">Confirm Password <span class="required pw-star" <?= $isLoaded ? 'hidden' : '' ?>>*</span></label>
                            <input type="password" id="confirm_password" name="confirm_password"
                                   class="<?= invalid('confirm_password', $fieldErrors) ?>"
                                   maxlength="72" placeholder="Type the password again"
                                   autocomplete="new-password" <?= $isLoaded ? '' : 'required' ?>>
                            <?= fieldError('confirm_password', $fieldErrors) ?>
                        </div>

                        <div class="form-group">
                            <label for="role">User Type <span class="required">*</span></label>
                            <select id="role" name="role" class="<?= invalid('role', $fieldErrors) ?>" required>
                                <option value="" disabled <?= $fields['role'] === '' ? 'selected' : '' ?>>Select user type</option>
                                <?php foreach ($userTypes as $t): ?>
                                    <option value="<?= e($t) ?>" <?= $fields['role'] === $t ? 'selected' : '' ?>><?= e($t) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?= fieldError('role', $fieldErrors) ?>
                        </div>
                        <div class="form-group">
                            <label for="user_status">User Status <span class="required">*</span></label>
                            <select id="user_status" name="user_status" class="<?= invalid('user_status', $fieldErrors) ?>" required>
                                <?php foreach ($statuses as $s): ?>
                                    <option value="<?= e($s) ?>" <?= $fields['user_status'] === $s ? 'selected' : '' ?>><?= e($s) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?= fieldError('user_status', $fieldErrors) ?>
                        </div>
                    </div>
                </section>

                <div class="form-actions">
                    <button type="button" class="btn btn-delete push-left" id="btnDelete">Delete</button>
                    <button type="button" class="btn btn-secondary" id="btnCancel">Cancel</button>
                    <button type="submit" class="btn btn-search btn-update" id="btnUpdate"
                            name="action" value="update" <?= $isLoaded ? '' : 'disabled' ?>>Update</button>
                    <button type="submit" class="btn btn-primary" id="btnSave"
                            name="action" value="save" <?= $isLoaded ? 'disabled' : '' ?>>Save</button>
                </div>

            </div>
        </div>
    </form>

    <!-- Separate small form used only by "Yes, Delete" in the confirmation pop-up -->
    <form id="deleteForm" method="post" action="user_account.php" hidden>
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="delete_username" id="delete_username"
               value="<?= $isLoaded ? e($loadedUser['username']) : '' ?>">
    </form>

</main>

<!-- Success pop-up (after Save, Update or Delete) -->
<div class="modal-overlay<?= $successMessage !== '' ? ' is-open' : '' ?>" id="successModal"
     role="dialog" aria-modal="true" aria-labelledby="successTitle">
    <div class="modal">
        <div class="modal-header">
            <h3 id="successTitle"><?= e($successTitle) ?></h3>
        </div>
        <div class="modal-body">
            <p id="successMessage"><?= e($successMessage) ?></p>
        </div>
        <div class="modal-actions">
            <button type="button" class="btn btn-primary" id="btnModalOk">OK</button>
        </div>
    </div>
</div>

<!-- Delete confirmation pop-up (deleting can't be undone, so we ask first) -->
<div class="modal-overlay" id="deleteModal" role="dialog" aria-modal="true" aria-labelledby="deleteTitle">
    <div class="modal">
        <div class="modal-header">
            <h3 id="deleteTitle">Delete User Account?</h3>
        </div>
        <div class="modal-body">
            <p>This will permanently delete the account <strong id="deleteUsername"></strong>. This cannot be undone.</p>
        </div>
        <div class="modal-actions">
            <button type="button" class="btn btn-secondary" id="btnDeleteCancel">Cancel</button>
            <button type="button" class="btn btn-delete" id="btnDeleteConfirm">Yes, Delete</button>
        </div>
    </div>
</div>

<script>
    const $ = function (id) { return document.getElementById(id); };

    const form         = $('userForm');
    const formAlert    = $('formAlert');
    const successModal = $('successModal');
    const deleteModal  = $('deleteModal');

    // Accounts that can't be deleted or deactivated (PHP checks again on the server)
    const currentUsername = <?= json_encode($currentUsername, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const mainAdmin       = <?= json_encode(MAIN_ADMIN_USERNAME) ?>;

    function clearErrors() {
        form.querySelectorAll('.is-invalid').forEach(function (el) { el.classList.remove('is-invalid'); });
        form.querySelectorAll('.form-error').forEach(function (el) { el.remove(); });
        formAlert.hidden = true;
        formAlert.innerHTML = '';
    }
    function showAlert(message) {
        formAlert.textContent = message;
        formAlert.hidden = false;
    }
    function showFieldError(id, message) {
        const input = $(id);
        input.classList.add('is-invalid');
        const span = document.createElement('span');
        span.className = 'form-error';
        span.textContent = message;
        input.insertAdjacentElement('afterend', span);
    }

    // Why the loaded account can't be deleted / deactivated, or ''
    function protectedReason(username, what) {
        if (username.toLowerCase() === currentUsername.toLowerCase()) {
            return 'You cannot ' + what + ' the account you are logged in with.';
        }
        if (username.toLowerCase() === mainAdmin.toLowerCase()) {
            return 'The main admin account cannot be ' + what + 'd.';
        }
        return '';
    }

    // ---------- Employee details ----------
    function clearEmployeeInfo() {
        form.querySelectorAll('.emp-info').forEach(function (input) { input.value = ''; });
        $('empPhoto').hidden = true;
        $('empPhoto').removeAttribute('src');
        $('empPhotoIcon').style.display = '';
    }
    // A different employee number means the details shown are out of date
    $('employee_code').addEventListener('input', function () {
        if (!this.readOnly) { clearEmployeeInfo(); }
    });
    $('empPhoto').addEventListener('error', function () {
        this.hidden = true;
        $('empPhotoIcon').style.display = '';
    });

    // Enter: search from the two lookup boxes, and never submit from anywhere else
    form.addEventListener('keydown', function (event) {
        if (event.key !== 'Enter' || event.target.tagName === 'BUTTON') { return; }
        event.preventDefault();
        if (event.target.id === 'search_username') { $('btnSearchUser').click(); }
        if (event.target.id === 'employee_code' && !$('btnFindEmployee').disabled) { $('btnFindEmployee').click(); }
    });

    // ---------- Update: quick checks before sending ----------
    $('btnUpdate').addEventListener('click', function (event) {
        clearErrors();
        const target = $('loaded_username').value;
        if ($('user_status').value === 'Inactive') {
            const reason = protectedReason(target, 'deactivate');
            if (reason) {
                event.preventDefault();
                showFieldError('user_status', reason);
                showAlert('Please fix the highlighted fields below.');
            }
        }
    });

    // ---------- Cancel: clear everything and start a new account ----------
    function clearForm() {
        form.querySelectorAll('input').forEach(function (input) { input.value = ''; });
        $('role').selectedIndex = 0;
        $('user_status').value = 'Active';
        $('delete_username').value = '';   // forget the looked-up account

        // Unlock the boxes a loaded account had locked
        $('employee_code').readOnly = false;
        $('employee_code').required = true;
        $('employee_code').placeholder = 'e.g. EMP-0001';
        $('empStar').hidden = false;
        $('btnFindEmployee').disabled = false;
        $('username').readOnly = false;
        ['password', 'confirm_password'].forEach(function (id) { $(id).required = true; });
        $('password').placeholder = 'At least 8 characters';
        form.querySelectorAll('.pw-star').forEach(function (star) { star.hidden = false; });
        $('btnSave').disabled = false;
        $('btnUpdate').disabled = true;

        clearEmployeeInfo();
        clearErrors();
        history.replaceState(null, '', 'user_account.php');
        $('search_username').focus();
    }
    $('btnCancel').addEventListener('click', clearForm);

    // ---------- Delete: confirm first ----------
    $('btnDelete').addEventListener('click', function () {
        clearErrors();
        const target = $('delete_username').value;

        if (target === '') {
            showAlert('Search for a username first, then click Delete.');
            return;
        }
        const reason = protectedReason(target, 'delete');
        if (reason) {
            showAlert(reason);
            return;
        }

        $('deleteUsername').textContent = target;
        deleteModal.classList.add('is-open');
        $('btnDeleteCancel').focus();
    });

    $('btnDeleteCancel').addEventListener('click', function () {
        deleteModal.classList.remove('is-open');
    });

    $('btnDeleteConfirm').addEventListener('click', function () {
        $('deleteForm').submit();
    });

    // ---------- Success pop-up ----------
    $('btnModalOk').addEventListener('click', function () {
        successModal.classList.remove('is-open');
        clearForm();   // also removes ?saved / ?updated / ?deleted so a refresh won't show it again
    });

    if (successModal.classList.contains('is-open')) {
        $('btnModalOk').focus();
    }
</script>

</body>
</html>
