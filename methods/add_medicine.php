<?php
// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

include(__DIR__ . '/db.php');  // Ensure correct path
require __DIR__ . '/vendor/autoload.php';  // Load QR Code library

use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;

// Handle medicine addition
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = mysqli_real_escape_string($conn, $_POST['name']);
    $brand = mysqli_real_escape_string($conn, $_POST['brand']);
    $category = mysqli_real_escape_string($conn, $_POST['category']);
    $quantity = (int)$_POST['quantity'];
    $expiration_date = $_POST['expiration_date'];
    $pharmacy_id = (int)$_POST['pharmacy_id'];

    // Insert into medicines table
    $sql = "INSERT INTO medicines (name, brand, category, quantity, expiration_date, pharmacy_id) 
            VALUES ('$name', '$brand', '$category', '$quantity', '$expiration_date', '$pharmacy_id')";
    
    if ($conn->query($sql)) {
        // Get last inserted medicine ID
        $med_id = $conn->insert_id;

        // Ensure the QR codes directory exists
        $qrCodeDir = __DIR__ . "/qr_codes/";
        if (!is_dir($qrCodeDir)) {
            mkdir($qrCodeDir, 0777, true);
        }

        // Generate QR Code
        $qrCode = QrCode::create("med_id=$med_id");
        $writer = new PngWriter();
        $qrResult = $writer->write($qrCode);

        // Save QR Code
        $fileName = $qrCodeDir . "med_$med_id.png";
        file_put_contents($fileName, $qrResult->getString());

        echo "✅ Medicine added successfully! QR Code generated: <br>";
        echo "<img src='qr_codes/med_$med_id.png' alt='QR Code'>";
    } else {
        die("❌ Error: " . $conn->error);
    }
}
?>

<!-- Medicine Add Form -->
<form method="POST">
    <label>Medicine Name:</label> <input type="text" name="name" required><br>
    <label>Brand:</label> <input type="text" name="brand"><br>
    <label>Category:</label> <input type="text" name="category"><br>
    <label>Quantity:</label> <input type="number" name="quantity" required><br>
    <label>Expiration Date:</label> <input type="date" name="expiration_date" required><br>
    <label>Pharmacy ID:</label> <input type="number" name="pharmacy_id" required><br>
    <button type="submit">Add Medicine</button>
</form>
