<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Dashboard - Roomly</title>
</head>
<body>
    <h1>Welcome, <?php echo htmlspecialchars($_SESSION['first_name']); ?>!</h1>
    <p>Your Role: <strong><?php echo htmlspecialchars($_SESSION['role']); ?></strong></p>
    <a href="logout.php">Logout</a>
</body>
</html>
    