<?php
session_start();
include('db.php');

// Check if med_id is passed through the query string (from QR code scan)
if (isset($_GET['med_id'])) {
    $med_id = $_GET['med_id'];
    $seeker_id = $_SESSION['user_id']; // Assuming seeker is the one receiving the medicine

    // Check if the medicine exists and is not already donated
    $sql = "SELECT * FROM medicines WHERE med_id = '$med_id' AND status != 'donated' AND status != 'deleted'";
    $result = $conn->query($sql);

    if ($result->num_rows > 0) {
        $medicine = $result->fetch_assoc();

        // Prepare to insert the medicine donation into the donated_medicines table
        $pharmacy_id = $medicine['pharmacy_id'];  // Assuming the pharmacy_id is part of the medicine details
        $quantity = $medicine['quantity'];  // Quantity of the medicine to donate

        // Insert the medicine donation record into the donated_medicines table
        $sql_donate = "INSERT INTO donated_medicines (med_id, pharmacy_id, seeker_id, quantity) 
                       VALUES ('$med_id', '$pharmacy_id', '$seeker_id', '$quantity')";

        if ($conn->query($sql_donate) === TRUE) {
            // Update the medicine status to 'donated' after successful donation
            $sql_update = "UPDATE medicines SET status = 'donated' WHERE med_id = '$med_id'";

            if ($conn->query($sql_update) === TRUE) {
                echo "Medicine successfully donated and archived!";
            } else {
                echo "Error updating medicine status: " . $conn->error;
            }
        } else {
            echo "Error archiving medicine: " . $conn->error;
        }
    } else {
        echo "No valid medicine found for donation or the medicine is already donated.";
    }
} else {
    echo "No medicine QR code scanned.";
}
?>
