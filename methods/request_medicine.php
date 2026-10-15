<?php
session_start();
include('db.php');

// Check if the user is a seeker
if ($_SESSION['role'] != 'seeker') {
    header('Location: login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $med_name = mysqli_real_escape_string($conn, $_POST['med_name']);
    $quantity = $_POST['quantity'];
    $seeker_id = $_SESSION['user_id'];

    // Insert the request into the database
    $sql = "INSERT INTO medicine_requests (seeker_id, med_name, quantity) 
            VALUES ('$seeker_id', '$med_name', '$quantity')";

    if ($conn->query($sql) === TRUE) {
        echo "Request submitted successfully!";
    } else {
        echo "Error: " . $conn->error;
    }
}
?>

<form method="POST">
    <label>Medicine Name:</label><input type="text" name="med_name" required><br>
    <label>Quantity:</label><input type="number" name="quantity" required><br>
    <button type="submit">Request Medicine</button>
</form>
