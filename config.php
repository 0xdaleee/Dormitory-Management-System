//! IMPORTANT: DONT TOUCH THIS
<?php

$conn = new mysqli("localhost", "root", "", "dormdb");

if($conn->connect_error){
    die("Connection failed: " . $conn->connect_error);
}

?>
