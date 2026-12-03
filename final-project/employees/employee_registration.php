<?php
/**
 * employees/employee_registration.php
 * Employee Registration form (loads inside the admin iframe).
 * Save: validates the inputs (and the optional photo) and inserts a new row
 * into `employees`.
 *
 * Notes:
 *  - "Employee Number" is stored in employee_code and "Designation" in position,
 *    because the payroll pages already use those columns.
 *  - The address parts are saved in their own columns, and the joined full
 *    address is also saved in the old `address` column.
 *  - The photo is saved in uploads/employees/ with a new random name, and its
 *    path goes in photo_path.
 */
require_once __DIR__ . '/../config/auth.php';   // session check
require_once __DIR__ . '/../config/db.php';     // $pdo

// Allowed dropdown values (must match the <option> values below)
$genders          = ['Male', 'Female'];
$civilStatuses    = ['Single', 'Married', 'Widowed', 'Separated'];
$departments      = ['IT', 'Sales', 'HR', 'Finance', 'Operations'];
$dependents       = ['S/ME', 'S1/ME1', 'S2/ME2', 'S3/ME3', 'S4/ME4'];
$employeeStatuses = ['Regular', 'Probationary', 'Contractual', 'Part Time'];
$socialMediaList  = ['None', 'Facebook', 'Instagram', 'X', 'TikTok', 'LinkedIn'];

// Photo rules: checked in PHP by reading the file itself, not its name
const PHOTO_MAX_BYTES = 2 * 1024 * 1024;   // 2 MB
const PHOTO_DIR       = 'uploads/employees/';
$photoTypes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

// Field values (kept after a failed save so the user doesn't retype everything)
$fields = [
    // Personal information
    'first_name'           => '',
    'middle_name'          => '',
    'last_name'            => '',
    'suffix'               => '',
    'birth_date'           => '',
    'gender'               => '',
    'nationality'          => 'Filipino',
    'civil_status'         => '',
    // Employment details
    'employee_code'        => '',
    'department'           => '',
    'position'             => '',
    'rate_per_hour'        => '',
    'date_hired'           => '',
    'qualified_dependents' => '',
    'employee_status'      => '',
    'pay_date'             => '',
    // Contact information
    'contact_number'       => '',
    'email'                => '',
    'social_media'         => 'None',
    'social_media_id'      => '',
    // Address
    'address_line1'        => '',
    'address_line2'        => '',
    'city'                 => '',
    'province'             => '',
    'country'              => 'Philippines',
    'zip_code'             => '',
];

// Longest value each text field may hold (same as the database columns)
$maxLengths = [
    'first_name' => 50, 'middle_name' => 50, 'last_name' => 50, 'suffix' => 10,
    'nationality' => 50, 'employee_code' => 20, 'position' => 100,
    'contact_number' => 20, 'email' => 100, 'social_media_id' => 100,
    'address_line1' => 120, 'address_line2' => 80, 'city' => 60, 'province' => 60,
    'country' => 60,
];

$errors      = [];      // general list shown in the alert box
$fieldErrors = [];      // message under a specific input
$photoPicked = false;   // a valid photo was chosen but the save failed (it must be chosen again)

// Shorthand for safe output inside HTML
function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Checks a YYYY-MM-DD date from a date picker
function isValidDate($value)
{
    $d = DateTime::createFromFormat('Y-m-d', $value);
    return $d && $d->format('Y-m-d') === $value;
}

// Empty optional text becomes NULL in the database
function nullIfEmpty($value)
{
    return $value !== '' ? $value : null;
}

// A POST bigger than PHP's post_max_size arrives with $_POST and $_FILES empty
$postTooLarge = $_SERVER['REQUEST_METHOD'] === 'POST'
    && empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;

if ($postTooLarge) {
    $errors[] = 'The photo is too large to upload. Please choose a JPG, PNG or WEBP image up to 2 MB.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$postTooLarge) {

    // 1. Read and trim every input
    foreach ($fields as $name => $default) {
        $fields[$name] = trim($_POST[$name] ?? '');
    }
    if ($fields['social_media'] === '') {
        $fields['social_media'] = 'None';   // the ID box is disabled when nothing is picked
    }

    // 2. Validate required inputs
    $required = [
        'first_name'           => 'First Name',
        'last_name'            => 'Last Name',
        'birth_date'           => 'Date of Birth',
        'gender'               => 'Gender',
        'nationality'          => 'Nationality',
        'civil_status'         => 'Civil Status',
        'employee_code'        => 'Employee Number',
        'department'           => 'Department',
        'position'             => 'Designation',
        'rate_per_hour'        => 'Rate per Hour',
        'date_hired'           => 'Date Hired',
        'qualified_dependents' => 'Qualified Dependents Status',
        'employee_status'      => 'Employee Status',
        'pay_date'             => 'Pay Date',
        'contact_number'       => 'Contact No.',
        'address_line1'        => 'Address Line 1',
        'city'                 => 'City',
        'province'             => 'Province',
        'country'              => 'Country',
        'zip_code'             => 'Zip Code',
    ];
    foreach ($required as $name => $label) {
        if ($fields[$name] === '') {
            $fieldErrors[$name] = "$label is required.";
        }
    }

    // 3. Check lengths, formats and allowed values
    foreach ($maxLengths as $name => $max) {
        if (!isset($fieldErrors[$name]) && mb_strlen($fields[$name]) > $max) {
            $fieldErrors[$name] = "Please use $max characters or fewer.";
        }
    }

    $choices = [
        'gender'               => [$genders, 'Please choose Male or Female.'],
        'civil_status'         => [$civilStatuses, 'Please choose a civil status from the list.'],
        'department'           => [$departments, 'Please choose a department from the list.'],
        'qualified_dependents' => [$dependents, 'Please choose a status from S/ME to S4/ME4.'],
        'employee_status'      => [$employeeStatuses, 'Please choose an employee status from the list.'],
        'social_media'         => [$socialMediaList, 'Please choose a social media from the list.'],
    ];
    foreach ($choices as $name => [$allowed, $message]) {
        if (!isset($fieldErrors[$name]) && $fields[$name] !== '' && !in_array($fields[$name], $allowed, true)) {
            $fieldErrors[$name] = $message;
        }
    }

    $dates = ['birth_date' => 'date of birth', 'date_hired' => 'hire date', 'pay_date' => 'pay date'];
    foreach ($dates as $name => $label) {
        if (!isset($fieldErrors[$name]) && $fields[$name] !== '' && !isValidDate($fields[$name])) {
            $fieldErrors[$name] = "Please enter a valid $label.";
        }
    }

    if (!isset($fieldErrors['email']) && $fields['email'] !== '' && !filter_var($fields['email'], FILTER_VALIDATE_EMAIL)) {
        $fieldErrors['email'] = 'Please enter a valid email address.';
    }
    if ($fields['rate_per_hour'] !== '') {
        if (!is_numeric($fields['rate_per_hour'])
            || $fields['rate_per_hour'] < 0
            || $fields['rate_per_hour'] > 99999999.99) {
            $fieldErrors['rate_per_hour'] = 'Rate per Hour must be a number from 0 to 99,999,999.99.';
        }
    }
    if ($fields['zip_code'] !== '' && !preg_match('/^\d{4}$/', $fields['zip_code'])) {
        $fieldErrors['zip_code'] = 'Zip Code must be exactly 4 digits.';
    }

    // Social media account ID: required only when a social media is picked
    if ($fields['social_media'] === 'None') {
        $fields['social_media_id'] = '';
    } elseif ($fields['social_media_id'] === '' && !isset($fieldErrors['social_media'])) {
        $fieldErrors['social_media_id'] = 'Enter the ' . $fields['social_media'] . ' account ID.';
    }

    // 4. Photo (optional): JPG, PNG or WEBP up to 2 MB
    $photo    = $_FILES['photo'] ?? null;
    $photoExt = null;

    if ($photo && $photo['error'] !== UPLOAD_ERR_NO_FILE) {
        if (in_array($photo['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            || ($photo['error'] === UPLOAD_ERR_OK && $photo['size'] > PHOTO_MAX_BYTES)) {
            $fieldErrors['photo'] = 'The photo must be 2 MB or smaller.';
        } elseif ($photo['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($photo['tmp_name'])) {
            $fieldErrors['photo'] = 'The photo could not be uploaded. Please try again.';
        } else {
            // Read the real image type from the file's contents, so a renamed
            // file (e.g. virus.php renamed to photo.jpg) is rejected
            $info = @getimagesize($photo['tmp_name']);
            $mime = $info['mime'] ?? '';
            if ($info === false || !isset($photoTypes[$mime])) {
                $fieldErrors['photo'] = 'Only JPG, PNG or WEBP images are allowed.';
            } else {
                $photoExt = $photoTypes[$mime];
            }
        }
    }

    // 5. Employee number must not already exist
    if (!isset($fieldErrors['employee_code'])) {
        $check = $pdo->prepare('SELECT COUNT(*) FROM employees WHERE employee_code = ?');
        $check->execute([$fields['employee_code']]);
        if ($check->fetchColumn() > 0) {
            $fieldErrors['employee_code'] = 'Employee Number "' . $fields['employee_code'] . '" already exists.';
        }
    }

    // 6. Save if everything is valid
    if (empty($fieldErrors)) {

        // Full address for the old `address` column, e.g.
        // "123 Rizal St., Brgy. San Antonio, Makati City, Metro Manila 1203, Philippines"
        $fullAddress = implode(', ', array_filter([
            $fields['address_line1'],
            $fields['address_line2'],
            $fields['city'],
            $fields['province'] . ' ' . $fields['zip_code'],
            $fields['country'],
        ], 'strlen'));

        // Move the photo into uploads/employees/ under a new random name
        $photoPath = null;
        if ($photoExt !== null) {
            $folder = __DIR__ . '/../' . PHOTO_DIR;
            if (!is_dir($folder)) {
                mkdir($folder, 0755, true);
            }
            $fileName = 'emp_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $photoExt;

            if (move_uploaded_file($photo['tmp_name'], $folder . $fileName)) {
                $photoPath = PHOTO_DIR . $fileName;
            } else {
                $errors[] = 'The photo could not be saved. Please try again.';
            }
        }

        if (empty($errors)) {
            $sql = 'INSERT INTO employees
                        (employee_code, first_name, middle_name, last_name, suffix, gender, birth_date,
                         nationality, civil_status, contact_number, email, social_media, social_media_id,
                         address, address_line1, address_line2, city, province, country, zip_code,
                         department, position, rate_per_hour, date_hired,
                         qualified_dependents, employee_status, pay_date, photo_path)
                    VALUES
                        (:employee_code, :first_name, :middle_name, :last_name, :suffix, :gender, :birth_date,
                         :nationality, :civil_status, :contact_number, :email, :social_media, :social_media_id,
                         :address, :address_line1, :address_line2, :city, :province, :country, :zip_code,
                         :department, :position, :rate_per_hour, :date_hired,
                         :qualified_dependents, :employee_status, :pay_date, :photo_path)';

            try {
                $stmt = $pdo->prepare($sql);
                $stmt->execute([
                    ':employee_code'        => $fields['employee_code'],
                    ':first_name'           => $fields['first_name'],
                    ':middle_name'          => nullIfEmpty($fields['middle_name']),
                    ':last_name'            => $fields['last_name'],
                    ':suffix'               => nullIfEmpty($fields['suffix']),
                    ':gender'               => $fields['gender'],
                    ':birth_date'           => $fields['birth_date'],
                    ':nationality'          => $fields['nationality'],
                    ':civil_status'         => $fields['civil_status'],
                    ':contact_number'       => $fields['contact_number'],
                    ':email'                => nullIfEmpty($fields['email']),
                    ':social_media'         => $fields['social_media'],
                    ':social_media_id'      => nullIfEmpty($fields['social_media_id']),
                    ':address'              => $fullAddress,
                    ':address_line1'        => $fields['address_line1'],
                    ':address_line2'        => nullIfEmpty($fields['address_line2']),
                    ':city'                 => $fields['city'],
                    ':province'             => $fields['province'],
                    ':country'              => $fields['country'],
                    ':zip_code'             => $fields['zip_code'],
                    ':department'           => $fields['department'],
                    ':position'             => $fields['position'],
                    ':rate_per_hour'        => number_format((float) $fields['rate_per_hour'], 2, '.', ''),
                    ':date_hired'           => $fields['date_hired'],
                    ':qualified_dependents' => $fields['qualified_dependents'],
                    ':employee_status'      => $fields['employee_status'],
                    ':pay_date'             => $fields['pay_date'],
                    ':photo_path'           => $photoPath,
                ]);

                // Reload the page so a browser refresh can't save the same record twice
                header('Location: employee_registration.php?saved=1');
                exit;

            } catch (PDOException $ex) {
                // Nothing was saved, so don't leave the photo behind
                if ($photoPath !== null) {
                    @unlink(__DIR__ . '/../' . $photoPath);
                }
                if ($ex->getCode() === '23000') {
                    // Duplicate key (someone saved the same number at the same moment)
                    $fieldErrors['employee_code'] = 'Employee Number "' . $fields['employee_code'] . '" already exists.';
                } else {
                    error_log('Employee insert failed: ' . $ex->getMessage());
                    $errors[] = 'Something went wrong while saving. Please try again.';
                }
            }
        }
    }

    // A browser can't keep a chosen file after the page reloads, so ask for it again
    if ($photoExt !== null && (!empty($fieldErrors) || !empty($errors))) {
        $photoPicked = true;
    }

    if (!empty($fieldErrors)) {
        array_unshift($errors, 'Please fix the highlighted fields below.');
    }
}

$saved = isset($_GET['saved']) && empty($errors);

// Small helpers for the HTML below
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
// <option> list for a dropdown, with the saved value selected
function options($list, $current, $placeholder = null)
{
    $html = '';
    if ($placeholder !== null) {
        $html .= '<option value="" disabled' . ($current === '' ? ' selected' : '') . '>' . e($placeholder) . '</option>';
    }
    foreach ($list as $value) {
        $html .= '<option value="' . e($value) . '"' . ($current === $value ? ' selected' : '') . '>' . e($value) . '</option>';
    }
    return $html;
}

$socialPicked = $fields['social_media'] !== 'None';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Registration</title>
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
            <h1>EMPLOYEE REGISTRATION</h1>
            <p class="subtitle">Fill in the details below to register a new employee.</p>
        </div>
    </div>

    <form id="employeeForm" method="post" action="employee_registration.php"
          enctype="multipart/form-data" autocomplete="off">
        <div class="card">
            <div class="card-header">
                <h2>Employee Information</h2>
                <span class="text-small text-muted"><span class="required">*</span> Required field</span>
            </div>

            <div class="card-body">

                <!-- Inline error message (hidden unless the save failed) -->
                <div class="alert alert-error" id="formAlert" role="alert" <?= empty($errors) ? 'hidden' : '' ?>>
                    <?php foreach ($errors as $error): ?>
                        <div><?= e($error) ?></div>
                    <?php endforeach; ?>
                </div>

                <!-- Personal information: photo on the left, details on the right -->
                <section class="form-section">
                    <h3 class="form-section-title">Personal Information</h3>
                    <div class="photo-layout">

                        <div class="photo-upload">
                            <div class="photo-box<?= isset($fieldErrors['photo']) ? ' is-invalid' : '' ?>" id="photoBox">
                                <img id="photoPreview" alt="Selected employee photo" hidden>
                                <svg class="photo-icon" id="photoIcon" viewBox="0 0 24 24" aria-hidden="true">
                                    <circle cx="12" cy="8" r="4.2"/>
                                    <path d="M3.5 21c0-4.4 3.8-7.5 8.5-7.5s8.5 3.1 8.5 7.5z"/>
                                </svg>
                            </div>
                            <input type="file" id="photo" name="photo" class="photo-input"
                                   accept="image/jpeg,image/png,image/webp">
                            <div class="photo-buttons">
                                <button type="button" class="btn btn-secondary btn-block" id="btnChoosePhoto">Choose Photo</button>
                                <button type="button" class="btn btn-secondary btn-block" id="btnRemovePhoto" hidden>Remove</button>
                            </div>
                            <span class="form-hint" id="photoHint">JPG, PNG or WEBP, up to 2 MB (optional)</span>
                            <?= fieldError('photo', $fieldErrors) ?>
                            <?php if ($photoPicked): ?>
                                <span class="form-error" id="photoAgain">Please choose the photo again before saving.</span>
                            <?php endif; ?>
                        </div>

                        <div class="form-grid cols-4">
                            <div class="form-group">
                                <label for="first_name">First Name <span class="required">*</span></label>
                                <input type="text" id="first_name" name="first_name"
                                       class="<?= invalid('first_name', $fieldErrors) ?>"
                                       value="<?= e($fields['first_name']) ?>"
                                       maxlength="50" placeholder="First name" required>
                                <?= fieldError('first_name', $fieldErrors) ?>
                            </div>
                            <div class="form-group">
                                <label for="middle_name">Middle Name</label>
                                <input type="text" id="middle_name" name="middle_name"
                                       class="<?= invalid('middle_name', $fieldErrors) ?>"
                                       value="<?= e($fields['middle_name']) ?>"
                                       maxlength="50" placeholder="Middle name (optional)">
                                <?= fieldError('middle_name', $fieldErrors) ?>
                            </div>
                            <div class="form-group">
                                <label for="last_name">Last Name <span class="required">*</span></label>
                                <input type="text" id="last_name" name="last_name"
                                       class="<?= invalid('last_name', $fieldErrors) ?>"
                                       value="<?= e($fields['last_name']) ?>"
                                       maxlength="50" placeholder="Last name" required>
                                <?= fieldError('last_name', $fieldErrors) ?>
                            </div>
                            <div class="form-group">
                                <label for="suffix">Suffix</label>
                                <input type="text" id="suffix" name="suffix"
                                       class="<?= invalid('suffix', $fieldErrors) ?>"
                                       value="<?= e($fields['suffix']) ?>"
                                       maxlength="10" placeholder="e.g. Jr., III (optional)">
                                <?= fieldError('suffix', $fieldErrors) ?>
                            </div>

                            <div class="form-group">
                                <label for="birth_date">Date of Birth <span class="required">*</span></label>
                                <input type="date" id="birth_date" name="birth_date"
                                       class="<?= invalid('birth_date', $fieldErrors) ?>"
                                       value="<?= e($fields['birth_date']) ?>" required>
                                <?= fieldError('birth_date', $fieldErrors) ?>
                            </div>
                            <div class="form-group">
                                <label for="gender">Gender <span class="required">*</span></label>
                                <select id="gender" name="gender" class="<?= invalid('gender', $fieldErrors) ?>" required>
                                    <?= options($genders, $fields['gender'], 'Select gender') ?>
                                </select>
                                <?= fieldError('gender', $fieldErrors) ?>
                            </div>
                            <div class="form-group">
                                <label for="nationality">Nationality <span class="required">*</span></label>
                                <input type="text" id="nationality" name="nationality" data-default="Filipino"
                                       class="<?= invalid('nationality', $fieldErrors) ?>"
                                       value="<?= e($fields['nationality']) ?>"
                                       maxlength="50" placeholder="e.g. Filipino" required>
                                <?= fieldError('nationality', $fieldErrors) ?>
                            </div>
                            <div class="form-group">
                                <label for="civil_status">Civil Status <span class="required">*</span></label>
                                <select id="civil_status" name="civil_status" class="<?= invalid('civil_status', $fieldErrors) ?>" required>
                                    <?= options($civilStatuses, $fields['civil_status'], 'Select status') ?>
                                </select>
                                <?= fieldError('civil_status', $fieldErrors) ?>
                            </div>
                        </div>

                    </div>
                </section>

                <!-- Employment details -->
                <section class="form-section">
                    <h3 class="form-section-title">Employment Details</h3>
                    <div class="form-grid cols-4">
                        <div class="form-group">
                            <label for="employee_code">Employee Number <span class="required">*</span></label>
                            <input type="text" id="employee_code" name="employee_code"
                                   class="<?= invalid('employee_code', $fieldErrors) ?>"
                                   value="<?= e($fields['employee_code']) ?>"
                                   maxlength="20" placeholder="e.g. EMP-0001" required>
                            <?= fieldError('employee_code', $fieldErrors) ?>
                        </div>
                        <div class="form-group">
                            <label for="department">Department <span class="required">*</span></label>
                            <select id="department" name="department" class="<?= invalid('department', $fieldErrors) ?>" required>
                                <?= options($departments, $fields['department'], 'Select department') ?>
                            </select>
                            <?= fieldError('department', $fieldErrors) ?>
                        </div>
                        <div class="form-group">
                            <label for="position">Designation <span class="required">*</span></label>
                            <input type="text" id="position" name="position"
                                   class="<?= invalid('position', $fieldErrors) ?>"
                                   value="<?= e($fields['position']) ?>"
                                   maxlength="100" placeholder="e.g. Cashier" required>
                            <?= fieldError('position', $fieldErrors) ?>
                        </div>
                        <div class="form-group">
                            <label for="rate_per_hour">Rate per Hour (₱) <span class="required">*</span></label>
                            <input type="number" id="rate_per_hour" name="rate_per_hour"
                                   class="<?= invalid('rate_per_hour', $fieldErrors) ?>"
                                   value="<?= e($fields['rate_per_hour']) ?>"
                                   min="0" max="99999999.99" step="0.01" placeholder="0.00" required>
                            <?= fieldError('rate_per_hour', $fieldErrors) ?>
                        </div>

                        <div class="form-group">
                            <label for="date_hired">Date Hired <span class="required">*</span></label>
                            <input type="date" id="date_hired" name="date_hired"
                                   class="<?= invalid('date_hired', $fieldErrors) ?>"
                                   value="<?= e($fields['date_hired']) ?>" required>
                            <?= fieldError('date_hired', $fieldErrors) ?>
                        </div>
                        <div class="form-group">
                            <label for="qualified_dependents">Qualified Dependents Status <span class="required">*</span></label>
                            <select id="qualified_dependents" name="qualified_dependents"
                                    class="<?= invalid('qualified_dependents', $fieldErrors) ?>" required>
                                <?= options($dependents, $fields['qualified_dependents'], 'Select status') ?>
                            </select>
                            <?= fieldError('qualified_dependents', $fieldErrors) ?>
                        </div>
                        <div class="form-group">
                            <label for="employee_status">Employee Status <span class="required">*</span></label>
                            <select id="employee_status" name="employee_status"
                                    class="<?= invalid('employee_status', $fieldErrors) ?>" required>
                                <?= options($employeeStatuses, $fields['employee_status'], 'Select status') ?>
                            </select>
                            <?= fieldError('employee_status', $fieldErrors) ?>
                        </div>
                        <div class="form-group">
                            <label for="pay_date">Pay Date <span class="required">*</span></label>
                            <input type="date" id="pay_date" name="pay_date"
                                   class="<?= invalid('pay_date', $fieldErrors) ?>"
                                   value="<?= e($fields['pay_date']) ?>" required>
                            <?= fieldError('pay_date', $fieldErrors) ?>
                        </div>
                    </div>
                </section>

                <!-- Contact information -->
                <section class="form-section">
                    <h3 class="form-section-title">Contact Information</h3>
                    <div class="form-grid cols-4">
                        <div class="form-group">
                            <label for="contact_number">Contact No. <span class="required">*</span></label>
                            <input type="text" id="contact_number" name="contact_number"
                                   class="<?= invalid('contact_number', $fieldErrors) ?>"
                                   value="<?= e($fields['contact_number']) ?>"
                                   maxlength="20" placeholder="e.g. 09171234567" required>
                            <?= fieldError('contact_number', $fieldErrors) ?>
                        </div>
                        <div class="form-group">
                            <label for="email">Email</label>
                            <input type="email" id="email" name="email"
                                   class="<?= invalid('email', $fieldErrors) ?>"
                                   value="<?= e($fields['email']) ?>"
                                   maxlength="100" placeholder="name@example.com (optional)">
                            <?= fieldError('email', $fieldErrors) ?>
                        </div>
                        <div class="form-group">
                            <label for="social_media">Other Social Media</label>
                            <select id="social_media" name="social_media" class="<?= invalid('social_media', $fieldErrors) ?>">
                                <?= options($socialMediaList, $fields['social_media']) ?>
                            </select>
                            <?= fieldError('social_media', $fieldErrors) ?>
                        </div>
                        <div class="form-group">
                            <label for="social_media_id">
                                Social Media Account ID
                                <span class="required" id="socialIdStar" <?= $socialPicked ? '' : 'hidden' ?>>*</span>
                            </label>
                            <input type="text" id="social_media_id" name="social_media_id"
                                   class="<?= invalid('social_media_id', $fieldErrors) ?>"
                                   value="<?= e($fields['social_media_id']) ?>"
                                   maxlength="100"
                                   placeholder="<?= $socialPicked ? 'e.g. @username' : 'Pick a social media first' ?>"
                                   <?= $socialPicked ? 'required' : 'disabled' ?>>
                            <?= fieldError('social_media_id', $fieldErrors) ?>
                        </div>
                    </div>
                </section>

                <!-- Address -->
                <section class="form-section">
                    <h3 class="form-section-title">Address</h3>
                    <div class="form-grid cols-4">
                        <div class="form-group span-2">
                            <label for="address_line1">Address Line 1 <span class="required">*</span></label>
                            <input type="text" id="address_line1" name="address_line1"
                                   class="<?= invalid('address_line1', $fieldErrors) ?>"
                                   value="<?= e($fields['address_line1']) ?>"
                                   maxlength="120" placeholder="House no., street" required>
                            <?= fieldError('address_line1', $fieldErrors) ?>
                        </div>
                        <div class="form-group span-2">
                            <label for="address_line2">Address Line 2</label>
                            <input type="text" id="address_line2" name="address_line2"
                                   class="<?= invalid('address_line2', $fieldErrors) ?>"
                                   value="<?= e($fields['address_line2']) ?>"
                                   maxlength="80" placeholder="Barangay, subdivision (optional)">
                            <?= fieldError('address_line2', $fieldErrors) ?>
                        </div>

                        <div class="form-group">
                            <label for="city">City <span class="required">*</span></label>
                            <input type="text" id="city" name="city"
                                   class="<?= invalid('city', $fieldErrors) ?>"
                                   value="<?= e($fields['city']) ?>"
                                   maxlength="60" placeholder="e.g. Makati City" required>
                            <?= fieldError('city', $fieldErrors) ?>
                        </div>
                        <div class="form-group">
                            <label for="province">Province <span class="required">*</span></label>
                            <input type="text" id="province" name="province"
                                   class="<?= invalid('province', $fieldErrors) ?>"
                                   value="<?= e($fields['province']) ?>"
                                   maxlength="60" placeholder="e.g. Metro Manila" required>
                            <?= fieldError('province', $fieldErrors) ?>
                        </div>
                        <div class="form-group">
                            <label for="country">Country <span class="required">*</span></label>
                            <input type="text" id="country" name="country" data-default="Philippines"
                                   class="<?= invalid('country', $fieldErrors) ?>"
                                   value="<?= e($fields['country']) ?>"
                                   maxlength="60" placeholder="e.g. Philippines" required>
                            <?= fieldError('country', $fieldErrors) ?>
                        </div>
                        <div class="form-group">
                            <label for="zip_code">Zip Code <span class="required">*</span></label>
                            <input type="text" id="zip_code" name="zip_code"
                                   class="<?= invalid('zip_code', $fieldErrors) ?>"
                                   value="<?= e($fields['zip_code']) ?>"
                                   maxlength="4" inputmode="numeric" pattern="[0-9]{4}"
                                   title="Exactly 4 digits" placeholder="e.g. 1203" required>
                            <?= fieldError('zip_code', $fieldErrors) ?>
                        </div>
                    </div>
                </section>

                <div class="form-actions">
                    <button type="button" class="btn btn-secondary" id="btnCancel">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="btnSave" name="save" value="1">Save</button>
                </div>

            </div>
        </div>
    </form>

</main>

<!-- Success pop-up (opened with .is-open after a successful save) -->
<div class="modal-overlay<?= $saved ? ' is-open' : '' ?>" id="successModal"
     role="dialog" aria-modal="true" aria-labelledby="successTitle">
    <div class="modal">
        <div class="modal-header">
            <h3 id="successTitle">Saved</h3>
        </div>
        <div class="modal-body">
            <p>Employee record saved successfully!</p>
        </div>
        <div class="modal-actions">
            <button type="button" class="btn btn-primary" id="btnModalOk">OK</button>
        </div>
    </div>
</div>

<script>
    const $ = function (id) { return document.getElementById(id); };

    const form       = $('employeeForm');
    const formAlert  = $('formAlert');
    const modal      = $('successModal');
    const btnCancel  = $('btnCancel');
    const btnModalOk = $('btnModalOk');

    // ---------- Photo: choose, preview in the square box, remove ----------
    const photoInput   = $('photo');
    const photoPreview = $('photoPreview');
    const photoIcon    = $('photoIcon');
    const photoBox     = $('photoBox');
    const PHOTO_TYPES  = ['image/jpeg', 'image/png', 'image/webp'];
    const PHOTO_MAX    = 2 * 1024 * 1024;
    let previewUrl     = null;

    function clearPhotoError() {
        photoBox.classList.remove('is-invalid');
        photoBox.parentElement.querySelectorAll('.form-error').forEach(function (el) { el.remove(); });
    }

    function resetPhoto() {
        photoInput.value = '';
        if (previewUrl) { URL.revokeObjectURL(previewUrl); previewUrl = null; }
        photoPreview.removeAttribute('src');
        photoPreview.hidden = true;
        photoIcon.style.display = '';
        $('btnRemovePhoto').hidden = true;
        $('btnChoosePhoto').textContent = 'Choose Photo';
    }

    $('btnChoosePhoto').addEventListener('click', function () { photoInput.click(); });
    $('btnRemovePhoto').addEventListener('click', function () { resetPhoto(); clearPhotoError(); });

    photoInput.addEventListener('change', function () {
        clearPhotoError();
        const file = photoInput.files[0];
        if (!file) { resetPhoto(); return; }

        // Quick check here too; PHP checks the file again when saving
        let message = '';
        if (PHOTO_TYPES.indexOf(file.type) === -1) {
            message = 'Only JPG, PNG or WEBP images are allowed.';
        } else if (file.size > PHOTO_MAX) {
            message = 'The photo must be 2 MB or smaller.';
        }
        if (message) {
            resetPhoto();
            photoBox.classList.add('is-invalid');
            const span = document.createElement('span');
            span.className = 'form-error';
            span.textContent = message;
            $('photoHint').insertAdjacentElement('afterend', span);
            return;
        }

        if (previewUrl) { URL.revokeObjectURL(previewUrl); }
        previewUrl = URL.createObjectURL(file);
        photoPreview.src = previewUrl;
        photoPreview.hidden = false;
        photoIcon.style.display = 'none';
        $('btnRemovePhoto').hidden = false;
        $('btnChoosePhoto').textContent = 'Change';
    });

    // ---------- Social media: the account ID is needed only when one is picked ----------
    const socialSelect = $('social_media');
    const socialId     = $('social_media_id');

    function updateSocialId() {
        const picked = socialSelect.value !== 'None';
        socialId.disabled = !picked;
        socialId.required = picked;
        $('socialIdStar').hidden = !picked;
        socialId.placeholder = picked ? 'e.g. @username' : 'Pick a social media first';
        if (!picked) {
            socialId.value = '';
            socialId.classList.remove('is-invalid');
            const err = socialId.parentElement.querySelector('.form-error');
            if (err) { err.remove(); }
        }
    }
    socialSelect.addEventListener('change', updateSocialId);

    // Once a highlighted field is edited, take away its old error message
    function clearFieldError(event) {
        const field = event.target;
        if (!field.classList || !field.classList.contains('is-invalid')) { return; }
        field.classList.remove('is-invalid');
        const err = field.parentElement.querySelector('.form-error');
        if (err) { err.remove(); }
    }
    form.addEventListener('input', clearFieldError);
    form.addEventListener('change', clearFieldError);

    // Zip code: digits only
    $('zip_code').addEventListener('input', function () {
        this.value = this.value.replace(/\D/g, '').slice(0, 4);
    });

    // ---------- Cancel: clear the form (defaults come back) ----------
    function clearForm() {
        form.querySelectorAll('input:not([type="file"]), textarea').forEach(function (field) {
            field.value = field.dataset.default || '';   // Filipino / Philippines stay as defaults
        });
        form.querySelectorAll('select').forEach(function (select) {
            select.selectedIndex = 0;   // back to "Select ..." (Social Media back to None)
        });
        form.querySelectorAll('.is-invalid').forEach(function (field) {
            field.classList.remove('is-invalid');
        });
        form.querySelectorAll('.form-error').forEach(function (message) {
            message.remove();
        });
        resetPhoto();
        updateSocialId();
        formAlert.hidden = true;
        $('first_name').focus();
    }

    // Cancel: clear the form and stay on this page inside the iframe
    btnCancel.addEventListener('click', clearForm);

    // OK on the success pop-up: close it and leave an empty form
    btnModalOk.addEventListener('click', function () {
        modal.classList.remove('is-open');
        clearForm();
        // Remove ?saved=1 so a refresh doesn't show the pop-up again
        history.replaceState(null, '', 'employee_registration.php');
    });

    // Put the cursor on the OK button when the pop-up opens
    if (modal.classList.contains('is-open')) {
        btnModalOk.focus();
    }
</script>

</body>
</html>
