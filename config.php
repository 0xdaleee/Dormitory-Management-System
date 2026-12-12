//! IMPORTANT: DONT TOUCH THIS

<?php
//connected dorm_db database
$host   = "localhost";
$user   = "root";
$pass   = "";
$dbname = "dorm_db"; 

$conn = new mysqli($host, $user, $pass, $dbname);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
?>
