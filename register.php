<?php
//! IMPORTANT: DONT TOUCH THIS
// Updated register.php with duplicate username check

require_once "config.php";

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fname            = trim($_POST['fname'] ?? '');
    $mname            = !empty(trim($_POST['mname'] ?? '')) ? trim($_POST['mname']) : NULL;
    $lname            = trim($_POST['lname'] ?? '');
    $uname            = trim($_POST['uname'] ?? '');
    $role             = !empty(trim($_POST['role'] ?? '')) ? trim($_POST['role']) : 'Regular User';
    $password         = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if ($password !== $confirm_password) {
        $error = "Passwords do not match!";
    } else {
        $stmt = $conn->prepare(
            "INSERT INTO account_table (first_name, middle_name, last_name, role, username, password) VALUES (?, ?, ?, ?, ?, ?)"
        );
        $stmt->bind_param("ssssss", $fname, $mname, $lname, $role, $uname, $password);

        try {
            $stmt->execute();
            $stmt->close();
            header('Location: login.php?registered=1');
            exit;
        } catch (mysqli_sql_exception $e) {
            if ($e->getCode() === 1062) {
                $error = "Username already exists! Please choose another.";
            } else {
                $error = "Registration failed. Please try again.";
            }
            $stmt->close();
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
        <section class="register-section">
            <div class="register-card">
                <div class="register-header">
                    <div class="brand">
                        <div class="logo-mark" aria-hidden="true"></div>
                        <h3>Roomly</h3>
                    </div>
                    <div class="register-titles">
                        <h2>Create an Account</h2>
                        <p>Set up your dormitory management workspace.</p>
                    </div>
                </div>

                <?php if ($error): ?>
                    <p class="form-error"><?= htmlspecialchars($error) ?></p>
                <?php endif; ?>

                <form method="POST">
                    <div class="form-row form-row-3">
                        <div class="form-group">
                            <label for="fname">First Name</label>
                            <input type="text" id="fname" name="fname" placeholder="First Name" required>
                        </div>
                        <div class="form-group">
                            <label for="mname">Middle Name</label>
                            <input type="text" id="mname" name="mname" placeholder="Middle Name">
                        </div>
                        <div class="form-group">
                            <label for="lname">Last Name</label>
                            <input type="text" id="lname" name="lname" placeholder="Last Name" required>
                        </div>
                    </div>

                    <div class="form-row form-row-2">
                        <div class="form-group">
                            <label for="uname">Username</label>
                            <input type="text" id="uname" name="uname" placeholder="Username" required>
                        </div>
                        <div class="form-group">
                            <label for="role">Role</label>
                            <select id="role" name="role" required>
                                <option value="">Choose a Role</option>
                                <option value="Dormitory Admin">Dormitory Admin</option>
                                <option value="Tenants">Tenants</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-row form-row-2">
                        <div class="form-group">
                            <label for="password">Password</label>
                            <input type="password" id="password" name="password" placeholder="Password" minlength="8" required>
                        </div>
                        <div class="form-group">
                            <label for="confirm_password">Confirm Password</label>
                            <input type="password" id="confirm_password" name="confirm_password" placeholder="Confirm Password" required>
                        </div>
                    </div>

                    <button type="submit" id="create_account" name="create_account">Create an Account</button>
                </form>

                <div class="register-footer">
                    <span>Already have an account?</span>
                    <a href="login.php">Sign in</a>
                </div>
            </div>
        </section>
    </main>
</body>
</html>
