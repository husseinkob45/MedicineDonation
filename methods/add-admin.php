<?php
// Enable error reporting for debugging
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Include database connection
include('../pages1/db.php');

// Check if the database is connected
if (!$conn) {
    die("Database connection failed: " . mysqli_connect_error());
}

// Admin details
$username = "hsenkob";
$email = "husseinkob45@gmail.com";
$password = "hsenkob313"; // Plaintext password
$phone = "71330535";
$role = "admin";

// Hash the password for security
$hashed_password = password_hash($password, PASSWORD_DEFAULT);

// Check if the admin already exists
$check_stmt = $conn->prepare("SELECT user_id FROM users WHERE email = ? OR username = ?");
$check_stmt->bind_param("ss", $email, $username);
$check_stmt->execute();
$check_stmt->store_result();

if ($check_stmt->num_rows > 0) {
    echo "Error: Admin with this email or username already exists!";
} else {
    // Insert the admin into the database
    $stmt = $conn->prepare("INSERT INTO users (username, email, password, phone, role) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("sssss", $username, $email, $hashed_password, $phone, $role);

    if ($stmt->execute()) {
        echo "Admin inserted successfully!";
    } else {
        echo "Error: " . $stmt->error;
    }
    $stmt->close();
}

$check_stmt->close();
$conn->close();
?>