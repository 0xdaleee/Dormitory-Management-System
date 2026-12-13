


//! IMPORTANT: DONT TOUCH THIS

//!TODO: Add design 




<?php
require_once "config.php";

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fname            = trim($_POST['fname'] ?? '');
    $mname            = trim($_POST['mname'] ?? '');
    $lname            = trim($_POST['lname'] ?? '');
    $uname            = trim($_POST['uname'] ?? '');
    $role             = trim($_POST['role'] ?? ''); 
    $password         = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if ($password !== $confirm_password) {
        $error = "Passwords do not match!";
    } else {
        

        $stmt = $conn->prepare(
            "INSERT INTO account_table (first_name, middle_name, last_name, role, username, password) VALUES (?, ?, ?, ?, ?, ?)"
        );

        $stmt->bind_param("ssssss", $fname, $mname, $lname, $role, $uname, $password);
        $stmt->execute();
        $stmt->close();

        header('Location: login.php?registered=1');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Register - Roomly</title>
</head>
<body>
    <main>
        <section class="register-section">
            <div>
                <div>
                    <h3>Roomly</h3>
                    <h2>Create an Account</h2>
                    <p>mamaya na to hahaha</p>
                </div>

                <?php if ($error): ?>
                    <p style="color: red;"><?= htmlspecialchars($error) ?></p>
                <?php endif; ?>

                <form method="POST">
                    <div>
                        <label for="fname">First Name</label>
                        <input type="text" id="fname" name="fname" placeholder="First Name" required>
                    </div>
                    <div>
                        <label for="mname">Middle Name</label>
                        <input type="text" id="mname" name="mname" placeholder="Middle Name">
                    </div>
                    <div>
                        <label for="lname">Last Name</label>
                        <input type="text" id="lname" name="lname" placeholder="Last Name" required>
                    </div>
                    <div>
                        <label for="uname">Username</label>
                        <input type="text" id="uname" name="uname" placeholder="Username" required>
                    </div>
                    <div>
                        <label for="role">Role</label>
                        <select id="role" name="role" required>
                            <option value="">Choose a Role</option>
                            <option value="Dormitory Admin">Dormitory Admin</option>
                            <option value="Tenants">Tenants</option>
                        </select>
                    </div>
                    <div>
                        <label for="password">Password</label>
                        <input type="password" id="password" name="password" placeholder="Password" minlength="8" required>
                    </div>
                    <div>
                        <label for="confirm_password">Confirm Password</label>
                        <input type="password" id="confirm_password" name="confirm_password" placeholder="Confirm Password" required>
                    </div>

                    <button type="submit" id="create_account" name="create_account">Create an Account</button>
                </form>
            </div>
        </section>
    </main>
</body>
</html>