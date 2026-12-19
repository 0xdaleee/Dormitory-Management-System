
<?php
session_start();
require_once "config.php";

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $uname    = trim($_POST['uname'] ?? '');
    $password = $_POST['password'] ?? '';
    $stmt = $conn->prepare("SELECT user_id, first_name, role, status, password FROM account_table WHERE username = ?");
    $stmt->bind_param("s", $uname);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();

        if ($password === $user['password']) {
            // Check if Tenant account is still Pending approval
            if ($user['status'] !== 'Approved') {
                $error = "Your account is pending approval from the Dormitory Admin.";
            } else {
                $_SESSION['user_id']    = $user['user_id'];
                $_SESSION['first_name'] = $user['first_name'];
                $_SESSION['role']       = $user['role'];
                             if ($user['role'] === 'Dormitory Admin') {
                    header("Location: dashboard.php");
                } else {
                    header("Location: tenants.php");
                }
                exit;

            }
        } else {
            $error = "Incorrect password!";
        }
    } else {
        $error = "Username not found!";
    }


    $stmt->close();
}

?>

<!DOCTYPE html>
<html lang="en">
    <head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In - Roomly</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/style.css">
    </head>
    <body>
    <main>
        <section class="login-section">
        <div class="login-card">
            <div class="login-header">
                <div class="brand">
                    <div class="logo-mark" aria-hidden="true"></div>
                    <h3>Roomly</h3>
                </div>
                <div class="login-titles">
                    <h2>Sign in to your account</h2>
                    <p>Manage your rooms, tenants, and monthly bills.</p>
                </div>
            </div>
                    <?php if (isset($_GET['pending'])): ?>
    <p style="color: #b45309; background: #fef3c7; padding: 8px 12px; border-radius: 6px; margin-bottom: 10px; font-size: 0.9rem;">
        Registration submitted! Please wait for the Dormitory Admin to approve your account before logging in.
    </p>
<?php endif; ?>

            <form method="POST">
               <div>
                <label for="uname">Username</label>
                <input type="text" id="uname" name="uname" placeholder="Username" required>
               </div>
               <div>
                <label for="password">Password</label>
                <input type="password" id="password" name="password" placeholder="Password" required>
               </div>

                 <button type="submit" id="login" name="login">Login</button>
            </form>

            <div class="login-footer">
                <span>No account yet?</span>
                <a href="register.php">Create an account</a>
            </div>
        </div>
        </section>
    </main>
    </body>
</html>

