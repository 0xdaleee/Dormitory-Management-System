<?php
require_once 'config.php';

$error = '';
$fname = '';
$mname_raw = '';
$lname = '';
$uname = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fname            = trim($_POST['fname'] ?? '');
    $mname_raw        = trim($_POST['mname'] ?? '');
    $mname            = $mname_raw !== '' ? $mname_raw : null;
    $lname            = trim($_POST['lname'] ?? '');
    $uname            = trim($_POST['uname'] ?? '');
    $role             = 'Tenants';
    $password         = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if ($password !== $confirm_password) {
        $error = 'Passwords do not match!';
    } else {
        $stmt = null;
        try {
            $stmt = $conn->prepare(
                'INSERT INTO account_table (first_name, middle_name, last_name, role, username, password) VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->bind_param('ssssss', $fname, $mname, $lname, $role, $uname, $password);
            $stmt->execute();
            $stmt->close();

            header('Location: login.php?registered=1');
            exit;
        } catch (mysqli_sql_exception $e) {
            if ($e->getCode() === 1062) {
                $error = 'Username already exists! Please choose another.';
            } else {
                $error = 'Registration failed. Please try again.';
            }
            $stmt?->close();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - Roomly</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <main>
        <section class="register-section" aria-labelledby="register-heading">
            <div class="register-card">
                <header class="register-header">
                    <div class="brand">
                        <div class="logo-mark" aria-hidden="true"></div>
                        <span class="brand-name">Roomly</span>
                    </div>
                    <div class="register-titles">
                        <h1 id="register-heading">Create an Account</h1>
                        <p>Create your tenant account to access the dormitory portal.</p>
                    </div>
                </header>

                <?php if ($error !== ''): ?>
                    <p class="form-error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
                <?php endif; ?>

                <form action="register.php" method="POST">
                    <div class="form-row form-row-3">
                        <div class="form-group">
                            <label for="fname">First Name</label>
                            <input
                                type="text"
                                id="fname"
                                name="fname"
                                placeholder="First Name"
                                value="<?= htmlspecialchars($fname, ENT_QUOTES, 'UTF-8') ?>"
                                maxlength="100"
                                autocomplete="given-name"
                                enterkeyhint="next"
                                required
                            >
                        </div>
                        <div class="form-group">
                            <label for="mname">Middle Name</label>
                            <input
                                type="text"
                                id="mname"
                                name="mname"
                                placeholder="Optional"
                                value="<?= htmlspecialchars($mname_raw, ENT_QUOTES, 'UTF-8') ?>"
                                maxlength="100"
                                autocomplete="additional-name"
                                enterkeyhint="next"
                            >
                        </div>
                        <div class="form-group">
                            <label for="lname">Last Name</label>
                            <input
                                type="text"
                                id="lname"
                                name="lname"
                                placeholder="Last Name"
                                value="<?= htmlspecialchars($lname, ENT_QUOTES, 'UTF-8') ?>"
                                maxlength="100"
                                autocomplete="family-name"
                                enterkeyhint="next"
                                required
                            >
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="uname">Username</label>
                        <input
                            type="text"
                            id="uname"
                            name="uname"
                            placeholder="Username"
                            value="<?= htmlspecialchars($uname, ENT_QUOTES, 'UTF-8') ?>"
                            maxlength="255"
                            autocomplete="username"
                            autocorrect="off"
                            autocapitalize="none"
                            spellcheck="false"
                            enterkeyhint="next"
                            required
                        >
                    </div>

                    <div class="form-row form-row-2">
                        <div class="form-group">
                            <label for="password">Password</label>
                            <input
                                type="password"
                                id="password"
                                name="password"
                                placeholder="Password"
                                minlength="8"
                                maxlength="255"
                                autocomplete="new-password"
                                enterkeyhint="next"
                                required
                            >
                        </div>
                        <div class="form-group">
                            <label for="confirm_password">Confirm Password</label>
                            <input
                                type="password"
                                id="confirm_password"
                                name="confirm_password"
                                placeholder="Confirm Password"
                                minlength="8"
                                maxlength="255"
                                autocomplete="new-password"
                                enterkeyhint="done"
                                required
                            >
                        </div>
                    </div>

                    <button type="submit" id="create_account" name="create_account">Create an Account</button>
                </form>

                <footer class="register-footer">
                    <span>Already have an account?</span>
                    <a href="login.php">Sign in</a>
                </footer>
            </div>
        </section>
    </main>
</body>
</html>
