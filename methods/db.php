<?php
// Database connection parameters
$host = 'localhost';  // Database host (usually localhost)
$username = 'root';   // Your database username
$password = '';       // Your database password
$dbname = 'med donation';  // Database name

// Create the connection
$conn = new mysqli($host, $username, $password, $dbname);

// Check if the connection was successful
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
?>
