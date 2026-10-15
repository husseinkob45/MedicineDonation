<?php
// Database connection parameters
$host = 'localhost';  // Database host (usually localhost)
$username = 'root';   // Your database username
$password = '';       // Your database password
$dbname = 'med_donation';  // Database name

// Create the connection
$conn = new mysqli($host, $username, $password, $dbname);

// Check if the connection was successful
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
// Add this function to your db.php file
function sendEmail($to, $subject, $message, $from) {
    $headers = "From: " . $from . "\r\n";
    $headers .= "Reply-To: " . $from . "\r\n";
    $headers .= "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
    
    return mail($to, $subject, $message, $headers);
}
?>