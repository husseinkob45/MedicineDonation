<?php
session_start();

// Enable error reporting for debugging
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
// Get pharmacist details at the top
$pharmacist_id = $_SESSION['user_id'];
$pharmacist_name = $_SESSION['user_name'] ?? $_SESSION['username'] ?? 'Pharmacist';

// Check if pharmacist is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Database connection
include('db.php');

// Check database connection
if (!$conn) {
    die("Database connection failed: " . mysqli_connect_error());
}

// Handle medicine actions (delete/donate)
if (isset($_POST['delete_medicine']) || isset($_POST['donate_medicine'])) {
    if (empty($_POST['medicine_id'])) {
        $_SESSION['message'] = "No medicine selected";
        header("Location: pharmacists_dsh.php");
        exit();
    }

    $medicine_id = (int)$_POST['medicine_id'];
    $quantity = isset($_POST['quantity']) ? (int)$_POST['quantity'] : 1;
    $action = isset($_POST['delete_medicine']) ? 'delete' : 'donate';
    $reason = $action == 'delete' ? 'deleted' : 'donated';
    
    // Start transaction
    $conn->begin_transaction();

    try {
        // 1. Get the medicine data
        $stmt = $conn->prepare("SELECT * FROM medicines WHERE medicine_id = ? AND pharmacist_id = ?");
        if (!$stmt) {
            throw new Exception("Prepare failed: " . $conn->error);
        }
        
        $stmt->bind_param("ii", $medicine_id, $pharmacist_id);
        
        if (!$stmt->execute()) {
            throw new Exception("Execute failed: " . $stmt->error);
        }

        $result = $stmt->get_result();
        if ($result->num_rows === 0) {
            throw new Exception("Medicine not found: ID $medicine_id");
        }

        $medicine = $result->fetch_assoc();
        $stmt->close();

        // Validate quantity
        if ($quantity <= 0 || $quantity > $medicine['quantity']) {
            throw new Exception("Invalid quantity. Must be between 1 and {$medicine['quantity']}");
        }

        // 2. Archive the medicine (full record if all is being removed, or partial if some remains)
        if ($quantity == $medicine['quantity']) {
            // Archive entire record
            $archive_sql = "INSERT INTO medicine_archive (
                medicine_id, name, brand, expiration_date, quantity,
                removed_date, reason, pharmacist_id, qr_code, image_path
            ) VALUES (?, ?, ?, ?, ?, NOW(), ?, ?, ?, ?)";
            
            $archive_stmt = $conn->prepare($archive_sql);
            if (!$archive_stmt) {
                throw new Exception("Archive prepare failed: " . $conn->error);
            }
            
            $archive_stmt->bind_param(
                "isssisiss",
                $medicine['medicine_id'],
                $medicine['name'],
                $medicine['brand'],
                $medicine['expiration_date'],
                $medicine['quantity'],
                $reason,
                $pharmacist_id,
                $medicine['qr_code'],
                $medicine['image_path']
            );

            if (!$archive_stmt->execute()) {
                throw new Exception("Failed to archive medicine: " . $archive_stmt->error);
            }
            
            $archive_stmt->close();

            // 3. Delete the medicine (entire record)
            $delete_stmt = $conn->prepare("DELETE FROM medicines WHERE medicine_id = ? AND pharmacist_id = ?");
            if (!$delete_stmt) {
                throw new Exception("Delete prepare failed: " . $conn->error);
            }
            
            $delete_stmt->bind_param("ii", $medicine_id, $pharmacist_id);
            
            if (!$delete_stmt->execute()) {
                throw new Exception("Delete execute failed: " . $delete_stmt->error);
            }
            
            $delete_stmt->close();
        } else {
            // Partial quantity - update remaining quantity
            $update_stmt = $conn->prepare("UPDATE medicines SET quantity = quantity - ? WHERE medicine_id = ? AND pharmacist_id = ?");
            if (!$update_stmt) {
                throw new Exception("Update prepare failed: " . $conn->error);
            }
            
            $update_stmt->bind_param("iii", $quantity, $medicine_id, $pharmacist_id);
            
            if (!$update_stmt->execute()) {
                throw new Exception("Update execute failed: " . $update_stmt->error);
            }
            
            $update_stmt->close();

            // Archive the partial quantity
            $archive_sql = "INSERT INTO medicine_archive (
                medicine_id, name, brand, expiration_date, quantity,
                removed_date, reason, pharmacist_id, qr_code, image_path
            ) VALUES (?, ?, ?, ?, ?, NOW(), ?, ?, ?, ?)";
            
            $archive_stmt = $conn->prepare($archive_sql);
            if (!$archive_stmt) {
                throw new Exception("Archive prepare failed: " . $conn->error);
            }
            
            $archive_stmt->bind_param(
                "isssisiss",
                $medicine['medicine_id'],
                $medicine['name'],
                $medicine['brand'],
                $medicine['expiration_date'],
                $quantity,
                $reason,
                $pharmacist_id,
                $medicine['qr_code'],
                $medicine['image_path']
            );

            if (!$archive_stmt->execute()) {
                throw new Exception("Failed to archive medicine: " . $archive_stmt->error);
            }
            
            $archive_stmt->close();
        }

        // Commit transaction
        $conn->commit();
        
        $_SESSION['message'] = "✅ Medicine " . $action . "ed successfully!";
        header("Location: pharmacists_dsh.php");
        exit();
    } catch (Exception $e) {
        // Roll back transaction on error
        $conn->rollback();
        $_SESSION['message'] = "Error: " . $e->getMessage();
        header("Location: pharmacists_dsh.php");
        exit();
    }
}

// QR Code Lookup Endpoint
if (isset($_GET['find_medicine'])) {
    $qr_code = $_GET['qr_code'];
    $pharmacist_id = $_SESSION['user_id'];
    
    $stmt = $conn->prepare("SELECT medicine_id, pharmacist_id FROM medicines WHERE qr_code = ? AND pharmacist_id = ?");
    $stmt->bind_param("si", $qr_code, $pharmacist_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $data = $result->fetch_assoc();
        header('Content-Type: application/json');
        echo json_encode($data);
    } else {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Medicine not found']);
    }
    exit();
}

// Ensure required columns exist
$required_columns = [
    'qr_image_url' => "ALTER TABLE medicines ADD COLUMN qr_image_url VARCHAR(255) AFTER qr_code",
    'image_path' => "ALTER TABLE medicines ADD COLUMN image_path VARCHAR(255) AFTER qr_image_url"
];

foreach ($required_columns as $column => $alter_sql) {
    $check = $conn->query("SHOW COLUMNS FROM medicines LIKE '$column'");
    if ($check->num_rows == 0) {
        if (!$conn->query($alter_sql)) {
            die("Failed to add column $column: " . $conn->error);
        }
    }
}

// Get pharmacist details
$pharmacist_id = $_SESSION['user_id'];
$pharmacist_name = $_SESSION['user_name'] ?? $_SESSION['username'] ?? 'Pharmacist';
$message = isset($_SESSION['message']) ? $_SESSION['message'] : '';
unset($_SESSION['message']);

// Handle POST requests
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Handle medicine addition
    if (isset($_POST['add_medicine'])) {
        $required_fields = ['med_name', 'expiration_date', 'quantity'];
        $valid = true;
        
        foreach ($required_fields as $field) {
            if (empty($_POST[$field])) {
                $valid = false;
                $message = "Please fill all required fields";
                break;
            }
        }
        
        if ($valid) {
            $med_name = trim($_POST['med_name']);
            $brand = trim($_POST['brand'] ?? '');
            $expiration_date = trim($_POST['expiration_date']);
            $quantity = (int)$_POST['quantity'];
            $status = 'available';
            
            // Generate QR Code
            $qr_data = "MED_" . uniqid();
            $qr_image_url = "https://api.qrserver.com/v1/create-qr-code/?size=150x150&data=" . urlencode($qr_data);
            
            // Handle image upload
            $image_path = '';
            if (isset($_FILES['med_image']) && $_FILES['med_image']['error'] == UPLOAD_ERR_OK) {
                $target_dir = "uploads/medicines/";
                if (!file_exists($target_dir)) {
                    mkdir($target_dir, 0777, true);
                }
                
                $file_ext = pathinfo($_FILES['med_image']['name'], PATHINFO_EXTENSION);
                $filename = uniqid() . '.' . $file_ext;
                $target_file = $target_dir . $filename;
                
                $check = getimagesize($_FILES['med_image']['tmp_name']);
                if ($check !== false) {
                    if (move_uploaded_file($_FILES['med_image']['tmp_name'], $target_file)) {
                        $image_path = $target_file;
                    } else {
                        $message = "Failed to upload medicine image.";
                    }
                } else {
                    $message = "File is not an image.";
                }
            }

            // Insert into database
            $sql = "INSERT INTO medicines (name, brand, expiration_date, quantity, pharmacist_id, qr_code, qr_image_url, image_path, status) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
            
            $stmt = $conn->prepare($sql);
            if ($stmt === false) {
                $message = "Error preparing statement: " . $conn->error;
            } else {
                $stmt->bind_param("sssiissss", 
                    $med_name, 
                    $brand, 
                    $expiration_date, 
                    $quantity, 
                    $pharmacist_id,
                    $qr_data, 
                    $qr_image_url, 
                    $image_path, 
                    $status
                );
                
                if ($stmt->execute()) {
                    $_SESSION['message'] = "✅ Medicine added successfully!";
                    header("Location: pharmacists_dsh.php");
                    exit();
                } else {
                    $message = "Error: " . $stmt->error;
                }
            }
            $stmt->close();
        }
    }
    
    // Handle medicine actions (delete/donate)
    if (isset($_POST['delete_medicine']) || isset($_POST['donate_medicine'])) {
        if (empty($_POST['medicine_id'])) {
            $_SESSION['message'] = "No medicine selected";
            header("Location: pharmacists_dsh.php");
            exit();
        }

        $medicine_id = (int)$_POST['medicine_id'];
        $action = isset($_POST['delete_medicine']) ? 'delete' : 'donate';
        $reason = $action == 'delete' ? 'deleted' : 'donated';
        
        // Start transaction
        $conn->begin_transaction();

        try {
            // 1. Get the medicine data
            $stmt = $conn->prepare("SELECT * FROM medicines WHERE medicine_id = ? AND pharmacist_id = ?");
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $conn->error);
            }
            
            $stmt->bind_param("ii", $medicine_id, $pharmacist_id);
            
            if (!$stmt->execute()) {
                throw new Exception("Execute failed: " . $stmt->error);
            }

            $result = $stmt->get_result();
            if ($result->num_rows === 0) {
                throw new Exception("Medicine not found: ID $medicine_id");
            }

            $medicine = $result->fetch_assoc();
            $stmt->close();

            // 2. Archive the medicine
            $archive_sql = "INSERT INTO medicine_archive (
                medicine_id, name, brand, expiration_date, quantity,
                removed_date, reason, pharmacist_id, qr_code, image_path
            ) VALUES (?, ?, ?, ?, ?, NOW(), ?, ?, ?, ?)";
            
            $archive_stmt = $conn->prepare($archive_sql);
            if (!$archive_stmt) {
                throw new Exception("Archive prepare failed: " . $conn->error);
            }
            
            $archive_stmt->bind_param(
                "isssisiss",
                $medicine['medicine_id'],
                $medicine['name'],
                $medicine['brand'],
                $medicine['expiration_date'],
                $medicine['quantity'],
                $reason,
                $pharmacist_id,
                $medicine['qr_code'],
                $medicine['image_path']
            );

            if (!$archive_stmt->execute()) {
                throw new Exception("Failed to archive medicine: " . $archive_stmt->error);
            }
            
            $archive_stmt->close();

            // 3. Delete the medicine
            $delete_stmt = $conn->prepare("DELETE FROM medicines WHERE medicine_id = ? AND pharmacist_id = ?");
            if (!$delete_stmt) {
                throw new Exception("Delete prepare failed: " . $conn->error);
            }
            
            $delete_stmt->bind_param("ii", $medicine_id, $pharmacist_id);
            
            if (!$delete_stmt->execute()) {
                throw new Exception("Delete execute failed: " . $delete_stmt->error);
            }
            
            $delete_stmt->close();

            // Commit transaction
            $conn->commit();
            
            $_SESSION['message'] = "✅ Medicine " . $action . "ed successfully!";
            header("Location: pharmacists_dsh.php");
            exit();
        } catch (Exception $e) {
            // Roll back transaction on error
            $conn->rollback();
            $_SESSION['message'] = "Error: " . $e->getMessage();
            header("Location: pharmacists_dsh.php");
            exit();
        }
    }
    
    // Handle money donation
    if (isset($_POST['add_money_donation'])) {
        $amount = floatval($_POST['amount']);
        $donated_by_email = trim($_POST['donated_by_email']);

        if ($amount > 0 && filter_var($donated_by_email, FILTER_VALIDATE_EMAIL)) {
            // Insert into money_donations
            $stmt = $conn->prepare("INSERT INTO money_donations (pharmacist_id, amount, donated_by_email) VALUES (?, ?, ?)");
            $stmt->bind_param("ids", $pharmacist_id, $amount, $donated_by_email);
            $stmt->execute();
            $stmt->close();

            // Update balance
            $check = $conn->prepare("SELECT balance FROM pharmacist_balance WHERE pharmacist_id = ?");
            $check->bind_param("i", $pharmacist_id);
            $check->execute();
            $res = $check->get_result();

            if ($res->num_rows > 0) {
                $update = $conn->prepare("UPDATE pharmacist_balance SET balance = balance + ? WHERE pharmacist_id = ?");
                $update->bind_param("di", $amount, $pharmacist_id);
                $update->execute();
                $update->close();
            } else {
                $insert = $conn->prepare("INSERT INTO pharmacist_balance (pharmacist_id, balance) VALUES (?, ?)");
                $insert->bind_param("id", $pharmacist_id, $amount);
                $insert->execute();
                $insert->close();
            }

            $_SESSION['message'] = "✅ Money donation logged successfully.";
            header("Location: pharmacists_dsh.php");
            exit();
        } else {
            $message = "Invalid input. Please enter a valid amount and email.";
        }
    }
}

// Determine active section
$active_section = isset($_GET['section']) ? $_GET['section'] : 'dashboard';

// Fetch data based on active section
switch ($active_section) {
    case 'medicines':
        // Fetch pharmacist's medicines with expiry status
     $search = isset($_GET['search']) ? trim($_GET['search']) : '';
$medicines_query = "SELECT m.*, 
    CASE 
        WHEN expiration_date < CURDATE() THEN 'expired'
        WHEN expiration_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN 'expiring-soon'
        ELSE 'valid'
    END as expiry_status
    FROM medicines m
    WHERE m.pharmacist_id = $pharmacist_id";
    
if (!empty($search)) {
    $medicines_query .= " AND (m.name LIKE '%" . $conn->real_escape_string($search) . "%' 
                        OR m.brand LIKE '%" . $conn->real_escape_string($search) . "%'
                        OR m.qr_code LIKE '%" . $conn->real_escape_string($search) . "%')";
}

$medicines_query .= " ORDER BY m.status, m.expiration_date";
$medicines_result = mysqli_query($conn, $medicines_query);
        break;
        
    case 'history':
        // Fetch archived medicines for history
        $archive_query = "SELECT * FROM medicine_archive 
                         WHERE pharmacist_id = $pharmacist_id
                         ORDER BY removed_date DESC";
        $archive_result = mysqli_query($conn, $archive_query);
        
        // Fetch pharmacist's medicines with expiry status
        $medicines_query = "SELECT m.*, 
            CASE 
                WHEN expiration_date < CURDATE() THEN 'expired'
                WHEN expiration_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN 'expiring-soon'
                ELSE 'valid'
            END as expiry_status
            FROM medicines m
            WHERE m.pharmacist_id = $pharmacist_id
            ORDER BY m.status, m.expiration_date";
        $medicines_result = mysqli_query($conn, $medicines_query);
        break;
    
    case 'donations':
        // Fetch donation records for this pharmacist
        $donation_query = "SELECT amount, donated_by_email, timestamp FROM money_donations WHERE pharmacist_id = ? ORDER BY timestamp DESC";
        $donation_stmt = $conn->prepare($donation_query);
        $donation_stmt->bind_param("i", $pharmacist_id);
        $donation_stmt->execute();
        $donation_result = $donation_stmt->get_result();
        break;
        
    case 'balance':
        // Fetch balance
        $balance_query = "SELECT balance FROM pharmacist_balance WHERE pharmacist_id = ?";
        $balance_stmt = $conn->prepare($balance_query);
        $balance_stmt->bind_param("i", $pharmacist_id);
        $balance_stmt->execute();
        $balance_result = $balance_stmt->get_result();
        $balance_row = $balance_result->fetch_assoc();
        $current_balance = $balance_row['balance'] ?? 0.00;
        break;
        
    case 'post_medicine':
        // Fetch available medicines for posting
        $post_medicines_query = "SELECT * FROM medicines 
                               WHERE pharmacist_id = $pharmacist_id AND status = 'available' AND quantity > 0
                               ORDER BY name";
        $post_medicines_result = mysqli_query($conn, $post_medicines_query);
        break;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pharmacist Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-color: #1DA1F2;
            --secondary-color: #17bf63;
            --danger-color: #e0245e;
            --light-bg: #f7f9fa;
            --border-color: #e1e8ed;
            --text-color: #14171a;
            --text-light: #657786;
        }
        
        body {
            font-family: 'Segoe UI', sans-serif;
            background-color: var(--light-bg);
            color: var(--text-color);
            margin: 0;
        }
        
        .sidebar {
    background:rgb(253, 254, 255);
    color: #ecf0f1;
    border-right: none;
    height: 100vh;
    position: fixed;
    width: 250px;
    overflow-y: auto;
    box-shadow: 2px 0 5px rgba(0,0,0,0.1);
}
.sidebar a {
    color:rgb(0, 0, 0);
    text-decoration: none;
    display: block;
}
        
        .main-content {
            margin-left: 250px;
            padding: 20px;
        }
        
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px 0;
            margin-bottom: 20px;
            border-bottom: 1px solid var(--border-color);
        }
        
        .user-profile {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background-color: var(--primary-color);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
        }
        
        .card {
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 20px;
            padding: 20px;
        }
        
        .table-responsive {
            overflow-x: auto;
        }
        
        .med-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .med-table th, .med-table td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid var(--border-color);
        }
        
        .med-table th {
            background-color: var(--primary-color);
            color: white;
            position: sticky;
            top: 0;
        }
        
        .action-btn {
            padding: 5px 10px;
            border-radius: 4px;
            cursor: pointer;
            border: none;
            transition: all 0.2s;
        }
        
        .btn-primary {
            background-color: var(--primary-color);
            color: white;
        }
        
        .btn-success {
            background-color: var(--secondary-color);
            color: white;
        }
        
        .btn-danger {
            background-color: var(--danger-color);
            color: white;
        }
        
        .status-badge {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        
        .status-available {
            background-color: #e8f5e9;
            color: #2e7d32;
        }
        
        .status-expired {
            background-color: #ffebee;
            color: #c62828;
        }
        
        .nav-item {
            padding: 10px 15px;
            cursor: pointer;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            gap: 10px;
            border-left: 3px solid transparent;
        }
        
        .nav-item:hover {
            background-color: var(--light-bg);
        }
        
        .nav-item.active {
            background-color: rgba(29, 161, 242, 0.1);
            border-left: 3px solid var(--primary-color);
            color: var(--primary-color);
        }
        
        .nav-item i {
            width: 20px;
            text-align: center;
        }
        
        .admin-title {
            text-align: center;
            font-size: 28px;
            color: #000000;
            font-weight: bold;
            margin-bottom: 15px;
            padding-top: 20px;
        }
        
        .dashboard-label {
            font-size: 16px;
            background-color: #1DA1F2;
            color: white;
            padding: 12px 20px;
            margin: 0 auto 10px auto;
            font-weight: normal;
            display: flex;
            align-items: center;
            justify-content: flex-start;
            width: 90%;
            box-sizing: border-box;
            border-radius: 0;
        }
        
        .dashboard-label i {
            margin-right: 10px;
        }
        
        #scanner-container {
            margin: 25px 0;
            border: 2px solid var(--primary-color);
            border-radius: 5px;
            padding: 15px;
            background: white;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
            display: none;
        }
        
        #reader {
            width: 100%;
            margin: auto;
            position: relative;
        }
        
        #scanner-result {
            margin-top: 15px;
            text-align: center;
            font-weight: bold;
        }
        
        .scanner-controls {
            display: flex;
            justify-content: center;
            gap: 15px;
            margin-top: 15px;
        }
        
        .checkbox-cell {
            text-align: center;
        }
        
        .expired-row {
            background-color: #ffebee;
        }
        
        .expiring-soon-row {
            background-color: #fff8e1;
        }
        
        .badge {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        
        .badge-success {
            background-color: #e8f5e9;
            color: #2e7d32;
        }
        
        .badge-danger {
            background-color: #ffebee;
            color: #c62828;
        }
        
        .badge-warning {
            background-color: #fff8e1;
            color: #ff8f00;
        }
        
        .qr-code-img {
            width: 50px;
            height: 50px;
        }
        
        .action-buttons {
            display: flex;
            gap: 5px;
        }
        
        .action-buttons .btn {
            padding: 5px 10px;
            font-size: 12px;
        }
        
        .empty-state {
            text-align: center;
            padding: 40px 0;
        }
        
        .empty-state i {
            font-size: 50px;
            color: #ccc;
            margin-bottom: 15px;
        }
        
        .empty-state h5 {
            color: #555;
        }
        
        .empty-state p {
            color: #999;
        }
        
        @media (max-width: 768px) {
            .sidebar {
                width: 100%;
                height: auto;
                position: relative;
            }
            
            .main-content {
                margin-left: 0;
            }
        }
        
        /* Scanner modal styles */
        .scanner-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.8);
            z-index: 1000;
            justify-content: center;
            align-items: center;
        }
        
        .scanner-modal-content {
            background: white;
            padding: 20px;
            border-radius: 10px;
            width: 90%;
            max-width: 500px;
            text-align: center;
        }
        
        .scanner-modal.active {
            display: flex;
        }
        
        .scanner-actions {
            margin-top: 20px;
            display: flex;
            justify-content: center;
            gap: 10px;
        }
    </style>
</head>
<body>
    
    <!-- Sidebar -->
    <div class="sidebar">
        <div class="admin-title"><i class="fas fa-pills"></i> PharmaConnect</div>
       
        
        <a href="?section=dashboard" class="nav-item <?= $active_section == 'dashboard' ? 'active' : '' ?>">
            <i class="fas fa-tachometer-alt"></i> Dashboard
        </a>
        
        <a href="?section=medicines" class="nav-item <?= $active_section == 'medicines' ? 'active' : '' ?>">
            <i class="fas fa-pills"></i> Medicines
        </a>
        
        <a href="?section=post_medicine" class="nav-item <?= $active_section == 'post_medicine' ? 'active' : '' ?>">
            <i class="fas fa-exchange-alt"></i> Post Medicine
        </a>
          
        <a href="requests.php" class="nav-item">
            <i class="fas fa-sign-out-alt"></i> Post Page
        </a>
        
        <a href="?section=add_medicine" class="nav-item <?= $active_section == 'add_medicine' ? 'active' : '' ?>">
            <i class="fas fa-plus-circle"></i> Add Medicine
        </a>
        
        <a href="?section=history" class="nav-item <?= $active_section == 'history' ? 'active' : '' ?>">
            <i class="fas fa-history"></i> History
        </a>
        
        <a href="?section=donations" class="nav-item <?= $active_section == 'donations' ? 'active' : '' ?>">
            <i class="fas fa-donate"></i> Donations
        </a>
        
        <a href="?section=balance" class="nav-item <?= $active_section == 'balance' ? 'active' : '' ?>">
            <i class="fas fa-wallet"></i> Balance
        </a>
        
        <a href="home2.php" class="nav-item">
            <i class="fas fa-sign-out-alt"></i> Logout
        </a>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Header -->
        <div class="header">
            <h4><i class="fas fa-tachometer-alt me-2"></i> Pharmacist Dashboard</h4>
            <div class="user-profile">
                <div class="user-avatar"><?= substr($pharmacist_name, 0, 1) ?></div>
                <div>
                    <div class="user-name"><?= htmlspecialchars($pharmacist_name) ?></div>
                    <div class="user-role">Pharmacist</div>
                </div>
            </div>
        </div>

        <!-- Messages -->
        <?php if (!empty($message)): ?>
            <div class="alert alert-<?= strpos($message, '✅') !== false ? 'success' : 'danger' ?> mb-4">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <!-- Dashboard Section -->
<?php if ($active_section == 'dashboard'): ?>
    <div class="card">
        <h5 class="card-title"><i class="fas fa-chart-line me-2"></i> Overview</h5>
        <div class="row">
            <!-- Total Users Card -->
            <div class="col-md-4">
                <div class="card bg-primary text-white">
                    <div class="card-body text-center">
                        <h6><i class="fas fa-users me-2"></i> Total Users</h6>
                        <?php
                        $user_count = $conn->query("SELECT COUNT(*) as count FROM users WHERE role = 'user'")->fetch_assoc()['count'];
                        ?>
                        <h3><?= $user_count ?></h3>
                    </div>
                </div>
            </div>
            
            <!-- Available Medicines Card -->
            <div class="col-md-4">
                <div class="card bg-success text-white">
                    <div class="card-body text-center">
                        <h6><i class="fas fa-pills me-2"></i> Available Medicines</h6>
                        <?php
                        $med_count = $conn->query("SELECT COUNT(*) as count FROM medicines WHERE pharmacist_id = $pharmacist_id AND status = 'available'")->fetch_assoc()['count'];
                        ?>
                        <h3><?= $med_count ?></h3>
                    </div>
                </div>
            </div>
            
            <!-- Balance Card -->
            <div class="col-md-4">
                <div class="card bg-info text-white">
                    <div class="card-body text-center">
                        <h6><i class="fas fa-wallet me-2"></i> Current Balance</h6>
                        <?php
                        $balance = $conn->query("SELECT balance FROM pharmacist_balance WHERE pharmacist_id = $pharmacist_id")->fetch_assoc();
                        $balance_amount = $balance ? $balance['balance'] : 0;
                        ?>
                        <h3>$<?= number_format($balance_amount, 2) ?></h3>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Recent Medicines Section -->
    <div class="card">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="card-title mb-0"><i class="fas fa-pills me-2"></i> Recent Medicines</h5>
            <button class="btn btn-primary btn-sm" onclick="window.location.href='?section=medicines'">
                View All
            </button>
        </div>
        
        <?php
        $recent_meds = $conn->query("SELECT * FROM medicines WHERE pharmacist_id = $pharmacist_id ORDER BY medicine_id DESC LIMIT 5");
        if ($recent_meds->num_rows > 0): ?>
            <div class="table-responsive">
                <table class="med-table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Brand</th>
                            <th>Expiry Date</th>
                            <th>Quantity</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($row = $recent_meds->fetch_assoc()): ?>
                            <tr>
                                <td><?= htmlspecialchars($row['name']) ?></td>
                                <td><?= htmlspecialchars($row['brand'] ?: 'N/A') ?></td>
                                <td><?= date('M d, Y', strtotime($row['expiration_date'])) ?></td>
                                <td><?= $row['quantity'] ?></td>
                                <td>
                                    <span class="badge badge-<?= $row['status'] == 'available' ? 'success' : 'danger' ?>">
                                        <?= ucfirst($row['status']) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-pills"></i>
                <h5>No medicines found</h5>
                <p>Add your first medicine to get started</p>
                <button class="btn btn-primary" onclick="window.location.href='?section=add_medicine'">
                    <i class="fas fa-plus-circle me-2"></i> Add Medicine
                </button>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>
       

        <!-- Medicines Section -->
        <?php if ($active_section == 'medicines'): ?>
          <div class="card mb-4">
    <div class="card-body">
        <form method="GET" class="row g-3" id="searchForm">
            <input type="hidden" name="section" value="medicines">
            <div class="col-md-8">
                <input type="text" class="form-control" name="search" id="searchInput" 
                       placeholder="Search medicines by name, brand or QR code..." 
                       value="<?= isset($_GET['search']) ? htmlspecialchars($_GET['search']) : '' ?>">
            </div>
            <div class="col-md-4">
                <button type="submit" class="btn btn-primary w-100">
                    <i class="fas fa-search me-2"></i> Search
                </button>
                <?php if (isset($_GET['search'])): ?>
                    <a href="?section=medicines" class="btn btn-outline-secondary w-100 mt-2">
                        <i class="fas fa-times me-2"></i> Clear
                    </a>
                <?php endif; ?>
            </div>
        </form>
        <div class="mt-3">
            <button id="start-scanner" class="btn btn-info">
                <i class="fas fa-camera me-2"></i> Start Scanner
            </button>
        </div>
    </div>
</div>
            <div class="card">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="card-title mb-0"><i class="fas fa-pills me-2"></i> Your Medicines</h5>
                    <div class="d-flex gap-2">
                        <button class="btn btn-primary btn-sm" onclick="window.location.href='?section=add_medicine'">
                            <i class="fas fa-plus me-1"></i> Add Medicine
                        </button>
                        <button id="start-scanner" class="btn btn-info btn-sm">
                            <i class="fas fa-camera me-1"></i> Scan QR
                        </button>
                    </div>
                </div>
                
                <?php if (isset($medicines_result) && mysqli_num_rows($medicines_result) > 0): ?>
                    <div class="table-responsive">
                        <table class="med-table">
                            <thead>
                                <tr>
                                    <th class="checkbox-cell"><input type="checkbox" id="select-all"></th>
                                    <th>Name</th>
                                    <th>Brand</th>
                                    <th>Expiry Date</th>
                                    <th>Quantity</th>
                                    <th>Status</th>
                                    <th>QR Code</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($row = mysqli_fetch_assoc($medicines_result)): ?>
                                    <tr class="<?= $row['expiry_status'] == 'expired' ? 'expired-row' : ($row['expiry_status'] == 'expiring-soon' ? 'expiring-soon-row' : '') ?>">
                                        <td class="checkbox-cell"><input type="checkbox" name="selected_medicines[]" value="<?= $row['medicine_id'] ?>"></td>
                                        <td><?= htmlspecialchars($row['name']) ?></td>
                                        <td><?= htmlspecialchars($row['brand'] ?: 'N/A') ?></td>
                                        <td>
                                            <?= date('M d, Y', strtotime($row['expiration_date'])) ?>
                                            <?php if ($row['expiry_status'] == 'expired'): ?>
                                                <span class="badge bg-danger">Expired</span>
                                            <?php elseif ($row['expiry_status'] == 'expiring-soon'): ?>
                                                <span class="badge bg-warning">Expiring Soon</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= $row['quantity'] ?></td>
                                        <td>
                                            <span class="badge bg-<?= $row['status'] == 'available' ? 'success' : 'danger' ?>">
                                                <?= ucfirst($row['status']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if (!empty($row['qr_image_url'])): ?>
                                                <img src="<?= $row['qr_image_url'] ?>" alt="QR Code" class="qr-code-img">
                                            <?php endif; ?>
                                        </td>
                                       <!-- In the medicines table row -->
<td>
    <div class="action-buttons">
        <button type="button" onclick="printQR('<?= $row['qr_image_url'] ?>')" 
                class="btn btn-sm btn-info">
            <i class="fas fa-print"></i>
        </button>
        <form method="POST" style="display: inline;">
            <input type="hidden" name="medicine_id" value="<?= $row['medicine_id'] ?>">
            <input type="number" name="quantity" min="1" max="<?= $row['quantity'] ?>" 
                   value="1" style="width: 60px; display: inline-block;" class="form-control form-control-sm">
            <button type="submit" name="delete_medicine" class="btn btn-sm btn-danger">
                <i class="fas fa-trash"></i>
            </button>
        </form>
        <form method="POST" style="display: inline;">
            <input type="hidden" name="medicine_id" value="<?= $row['medicine_id'] ?>">
            <input type="number" name="quantity" min="1" max="<?= $row['quantity'] ?>" 
                   value="1" style="width: 60px; display: inline-block;" class="form-control form-control-sm">
            <button type="submit" name="donate_medicine" class="btn btn-sm btn-success">
                <i class="fas fa-hand-holding-heart"></i>
            </button>
        </form>
    </div>
</td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-pills"></i>
                        <h5>No medicines found</h5>
                        <p>Add your first medicine to get started</p>
                        <button class="btn btn-primary" onclick="window.location.href='?section=add_medicine'">
                            <i class="fas fa-plus-circle me-2"></i> Add Medicine
                        </button>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
   <?php if ($active_section == 'post_medicine'): ?>
    <div class="card">
        <h5 class="card-title"><i class="fas fa-exchange-alt me-2"></i> Post Medicine for Donation</h5>
        
        <?php if (isset($post_medicines_result) && mysqli_num_rows($post_medicines_result) > 0): ?>
            <form method="POST" action="requests.php">
                <div class="mb-3">
                    <label class="form-label">Select Medicine to Donate</label>
                    <select name="medicine_id" class="form-select" required>
                        <option value="">Choose medicine...</option>
                        <?php while ($medicine = mysqli_fetch_assoc($post_medicines_result)): ?>
                            <option value="<?= $medicine['medicine_id'] ?>">
                                <?= htmlspecialchars($medicine['name']) ?> 
                                (Exp: <?= date('M Y', strtotime($medicine['expiration_date'])) ?>)
                                Qty: <?= $medicine['quantity'] ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                
                <div class="mb-3">
                    <label class="form-label">Quantity Available for Donation</label>
                    <input type="number" name="quantity" class="form-control" min="1" required>
                </div>
                
                <div class="mb-3">
                    <label class="form-label">Description (Optional)</label>
                    <textarea name="description" class="form-control" rows="3" 
                        placeholder="Add any additional information about this donation"></textarea>
                </div>
                
                <button type="submit" name="post_donation" class="btn btn-primary">
                    <i class="fas fa-paper-plane me-1"></i> Post Donation
                </button>
            </form>
        <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-exclamation-triangle"></i>
                <h5>No available medicines to post</h5>
                <p>Please add medicines to your inventory first</p>
                <button class="btn btn-primary" onclick="window.location.href='?section=add_medicine'">
                    <i class="fas fa-plus-circle me-2"></i> Add Medicine
                </button>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

     <!-- Add Medicine Section -->
<?php if ($active_section == 'add_medicine'): ?>
    <div class="card">
        <h5 class="card-title"><i class="fas fa-plus-circle me-2"></i> Add New Medicine</h5>
        <form method="POST" enctype="multipart/form-data">
            <div class="mb-3">
                <label for="med_name" class="form-label">Medicine Name *</label>
                <input type="text" class="form-control" id="med_name" name="med_name" required>
            </div>
            <div class="mb-3">
                <label for="brand" class="form-label">Brand</label>
                <input type="text" class="form-control" id="brand" name="brand">
            </div>
            <div class="mb-3">
                <label for="expiration_date" class="form-label">Expiration Date *</label>
                <input type="date" class="form-control" id="expiration_date" name="expiration_date" required>
            </div>
            <div class="mb-3">
                <label for="quantity" class="form-label">Quantity *</label>
                <input type="number" class="form-control" id="quantity" name="quantity" min="1" required>
            </div>
            <div class="mb-3">
                <label for="med_image" class="form-label">Medicine Image</label>
                <input type="file" class="form-control" id="med_image" name="med_image" accept="image/*">
            </div>
            <div class="d-flex justify-content-end">
                <button type="button" class="btn btn-secondary me-2" onclick="window.location.href='?section=medicines'">Cancel</button>
                <button type="submit" name="add_medicine" class="btn btn-primary">Add Medicine</button>
            </div>
        </form>
    </div>
<?php endif; ?>


<!-- History Section -->
<?php if ($active_section == 'history'): ?>
    <div class="card">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="card-title mb-0"><i class="fas fa-history me-2"></i> Archived Medicines History</h5>
            <button class="btn btn-primary btn-sm" onclick="window.print()">
                <i class="fas fa-print me-1"></i> Print
            </button>
        </div>
        
        <?php if (isset($archive_result) && mysqli_num_rows($archive_result) > 0): ?>
            <div class="table-responsive">
                <table class="med-table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Brand</th>
                            <th>Expiry Date</th>
                            <th>Quantity</th>
                            <th>Removed Date</th>
                            <th>Reason</th>
                            <th>QR Code</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($archive = mysqli_fetch_assoc($archive_result)): ?>
                            <tr>
                                <td><?= htmlspecialchars($archive['name']) ?></td>
                                <td><?= htmlspecialchars($archive['brand'] ?: 'N/A') ?></td>
                                <td><?= date('M d, Y', strtotime($archive['expiration_date'])) ?></td>
                                <td><?= $archive['quantity'] ?></td>
                                <td><?= date('M d, Y H:i', strtotime($archive['removed_date'])) ?></td>
                                <td>
                                    <span class="badge bg-<?= $archive['reason'] == 'donated' ? 'success' : 'danger' ?>">
                                        <?= ucfirst($archive['reason']) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if (!empty($archive['qr_code'])): ?>
                                        <img src="https://api.qrserver.com/v1/create-qr-code/?size=50x50&data=<?= urlencode($archive['qr_code']) ?>" alt="QR Code">
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-archive"></i>
                <h5>No archived medicines found</h5>
                <p>Your history will appear here when you delete or donate medicines</p>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<!-- Donations Section -->
<?php if ($active_section == 'donations'): ?>
    <div class="card">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="card-title mb-0"><i class="fas fa-donate me-2"></i> Money Donations</h5>
            <button class="btn btn-primary btn-sm" onclick="window.location.href='?section=add_donation'">
                <i class="fas fa-plus me-1"></i> Add Donation
            </button>
        </div>
        
        <?php if (isset($donation_result) && $donation_result->num_rows > 0): ?>
            <div class="table-responsive">
                <table class="med-table">
                    <thead>
                        <tr>
                            <th>Amount (USD)</th>
                            <th>Donated By</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($donation = $donation_result->fetch_assoc()): ?>
                            <tr>
                                <td>$<?= number_format($donation['amount'], 2) ?></td>
                                <td><?= htmlspecialchars($donation['donated_by_email']) ?></td>
                                <td><?= date('M d, Y H:i', strtotime($donation['timestamp'])) ?></td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-donate"></i>
                <h5>No money donations logged yet</h5>
                <p>Your donation records will appear here</p>
                <button class="btn btn-primary" onclick="window.location.href='?section=add_donation'">
                    <i class="fas fa-plus-circle me-2"></i> Add Donation
                </button>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<!-- Balance Section -->
<?php if ($active_section == 'balance'): ?>
    <div class="card">
        <div class="card-body text-center">
            <i class="fas fa-wallet fa-3x text-primary mb-3"></i>
            <h3>Your Current Balance</h3>
            <h1 class="text-success mb-4">$<?= number_format($current_balance, 2) ?></h1>
            <p class="text-muted">This is your current money donation balance.</p>
            <div class="d-flex justify-content-center gap-3 mt-4">
                <button class="btn btn-primary" onclick="window.location.href='?section=donations'">
                    <i class="fas fa-list me-2"></i> View Donations
                </button>
                <button class="btn btn-success" onclick="window.location.href='?section=add_donation'">
                    <i class="fas fa-plus me-2"></i> Add Donation
                </button>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- Add Donation Section -->
<?php if ($active_section == 'add_donation'): ?>
    <div class="card">
        <h5 class="card-title"><i class="fas fa-plus-circle me-2"></i> Add Money Donation</h5>
        <form method="POST">
            <div class="mb-3">
                <label for="amount" class="form-label">Amount (USD)</label>
                <input type="number" name="amount" id="amount" class="form-control" min="0.01" step="0.01" required>
            </div>
            <div class="mb-3">
                <label for="donated_by_email" class="form-label">Donated By (Email)</label>
                <input type="email" name="donated_by_email" id="donated_by_email" class="form-control" required>
            </div>
            <div class="d-flex justify-content-end">
                <button type="button" class="btn btn-secondary me-2" onclick="window.location.href='?section=donations'">Cancel</button>
                <button type="submit" name="add_money_donation" class="btn btn-primary">Submit Donation</button>
            </div>
        </form>
    </div>
<?php endif; ?>

<!-- Scanner Modal -->
<div class="scanner-modal" id="scannerModal">
    <div class="scanner-modal-content">
        <h4><i class="fas fa-qrcode me-2"></i> QR Code Scanner</h4>
        <div id="reader" style="width: 100%;"></div>
        <div id="scanner-result" class="mt-3">Scan a QR code...</div>
        <div class="scanner-actions">
            <button id="stop-scanner" class="btn btn-danger">
                <i class="fas fa-stop me-2"></i> Stop Scanner
            </button>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://unpkg.com/html5-qrcode"></script>
    
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://unpkg.com/html5-qrcode"></script>
    
<script>
// Scanner variables
let html5QrCode = null;
let scannerActive = false;

// Check if library is loaded
if (typeof Html5Qrcode === 'undefined') {
    console.error('HTML5 QR Code library not loaded!');
    alert('QR Scanner library failed to load. Please refresh the page.');
} else {
    console.log('HTML5 QR Code library loaded successfully');
}

// Initialize the scanner
function initScanner() {
    if (typeof Html5Qrcode === 'undefined') {
        alert('QR Scanner library not loaded. Please refresh the page.');
        return;
    }

    const scannerModal = document.getElementById('scannerModal');
    const resultElement = document.getElementById('scanner-result');
    
    scannerModal.classList.add('active');
    resultElement.innerText = "Initializing scanner...";
    
    html5QrCode = new Html5Qrcode("reader");
    
    Html5Qrcode.getCameras().then(cameras => {
        if (cameras && cameras.length) {
            const cameraId = cameras[0].id;
            
            html5QrCode.start(
                cameraId,
                {
                    fps: 10,
                    qrbox: { width: 250, height: 250 }
                },
                (decodedText) => {
                    handleDetectedCode(decodedText);
                },
                (errorMessage) => {
                    if (!errorMessage.includes("QR code parse error")) {
                        resultElement.innerText = `Error: ${errorMessage}`;
                    }
                }
            ).then(() => {
                scannerActive = true;
                resultElement.innerText = "Scanner ready. Point camera at QR/barcode.";
            }).catch(err => {
                resultElement.innerText = `Error starting scanner: ${err}`;
                scannerModal.classList.remove('active');
            });
        } else {
            resultElement.innerText = "No camera found.";
            scannerModal.classList.remove('active');
        }
    }).catch(err => {
        resultElement.innerText = `Camera error: ${err}`;
        scannerModal.classList.remove('active');
    });
}

// Handle detected code
function handleDetectedCode(code) {
    console.log("Detected code:", code);
    const resultElement = document.getElementById('scanner-result');
    
    if (code.includes("MED_")) {
        resultElement.innerHTML = `
            <div class="alert alert-success">
                <i class="fas fa-check-circle me-2"></i> 
                Detected medicine QR code: ${code}
            </div>
            <div class="d-flex justify-content-center gap-3 mt-3">
                <button class="btn btn-primary" onclick="viewMedicineDetails('${code}')">
                    <i class="fas fa-search me-2"></i> View Details
                </button>
                <button class="btn btn-success" onclick="donateMedicine('${code}')">
                    <i class="fas fa-hand-holding-heart me-2"></i> Donate
                </button>
                <button class="btn btn-danger" onclick="deleteMedicine('${code}')">
                    <i class="fas fa-trash me-2"></i> Delete
                </button>
            </div>
        `;
    } else {
        resultElement.innerHTML = `
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle me-2"></i> 
                Invalid code. Expected MED_ prefix.
            </div>
        `;
    }
}

// View medicine details
function viewMedicineDetails(qrCode) {
    stopScanner();
    document.getElementById('searchInput').value = qrCode;
    document.getElementById('searchForm').submit();
}

// Donate medicine
function donateMedicine(qrCode) {
    const quantity = prompt("Enter quantity to donate:", "1");
    if (quantity && !isNaN(quantity) && quantity > 0) {
        if (confirm(`Are you sure you want to donate ${quantity} units of this medicine?`)) {
            fetch('pharmacists_dsh.php?find_medicine=1&qr_code=' + encodeURIComponent(qrCode))
                .then(response => response.json())
                .then(data => {
                    if (data.medicine_id) {
                        const form = document.createElement('form');
                        form.method = 'POST';
                        form.action = 'pharmacists_dsh.php';
                        
                        const medicineId = document.createElement('input');
                        medicineId.type = 'hidden';
                        medicineId.name = 'medicine_id';
                        medicineId.value = data.medicine_id;
                        
                        const quantityInput = document.createElement('input');
                        quantityInput.type = 'hidden';
                        quantityInput.name = 'quantity';
                        quantityInput.value = quantity;
                        
                        const donateBtn = document.createElement('input');
                        donateBtn.type = 'hidden';
                        donateBtn.name = 'donate_medicine';
                        donateBtn.value = '1';
                        
                        form.appendChild(medicineId);
                        form.appendChild(quantityInput);
                        form.appendChild(donateBtn);
                        document.body.appendChild(form);
                        form.submit();
                    } else {
                        alert(data.error || "Medicine not found in your inventory.");
                    }
                })
                .catch(error => {
                    console.error("Error:", error);
                    alert("An error occurred while processing your request.");
                });
        }
    }
}

// Delete medicine
function deleteMedicine(qrCode) {
    const quantity = prompt("Enter quantity to delete:", "1");
    if (quantity && !isNaN(quantity) && quantity > 0) {
        if (confirm(`Are you sure you want to delete ${quantity} units of this medicine?`)) {
            fetch('pharmacists_dsh.php?find_medicine=1&qr_code=' + encodeURIComponent(qrCode))
                .then(response => response.json())
                .then(data => {
                    if (data.medicine_id) {
                        const form = document.createElement('form');
                        form.method = 'POST';
                        form.action = 'pharmacists_dsh.php';
                        
                        const medicineId = document.createElement('input');
                        medicineId.type = 'hidden';
                        medicineId.name = 'medicine_id';
                        medicineId.value = data.medicine_id;
                        
                        const quantityInput = document.createElement('input');
                        quantityInput.type = 'hidden';
                        quantityInput.name = 'quantity';
                        quantityInput.value = quantity;
                        
                        const deleteBtn = document.createElement('input');
                        deleteBtn.type = 'hidden';
                        deleteBtn.name = 'delete_medicine';
                        deleteBtn.value = '1';
                        
                        form.appendChild(medicineId);
                        form.appendChild(quantityInput);
                        form.appendChild(deleteBtn);
                        document.body.appendChild(form);
                        form.submit();
                    } else {
                        alert(data.error || "Medicine not found in your inventory.");
                    }
                })
                .catch(error => {
                    console.error("Error:", error);
                    alert("An error occurred while processing your request.");
                });
        }
    }
}

      // Start scanner button
    document.getElementById('start-scanner').addEventListener('click', initScanner);
    

// Stop scanner function
function stopScanner() {
    const scannerModal = document.getElementById('scannerModal');
    const resultElement = document.getElementById('scanner-result');
    
    if (html5QrCode && scannerActive) {
        html5QrCode.stop().then(() => {
            scannerActive = false;
            html5QrCode = null;
            scannerModal.classList.remove('active');
            resultElement.innerText = "Scan a QR code...";
        }).catch(err => {
            console.error("Error stopping scanner:", err);
        });
    }
}

// Event listeners
document.addEventListener('DOMContentLoaded', function() {
    // Add listeners to both scanner buttons
    const startScannerMain = document.getElementById('start-scanner-main');
    const startScannerTable = document.getElementById('start-scanner-table');
    
    if (startScannerMain) {
        startScannerMain.addEventListener('click', initScanner);
    }
    
    if (startScannerTable) {
        startScannerTable.addEventListener('click', initScanner);
    }
    
    const stopScannerBtn = document.getElementById('stop-scanner');
    if (stopScannerBtn) {
        stopScannerBtn.addEventListener('click', stopScanner);
    }

    const scannerModal = document.getElementById('scannerModal');
    if (scannerModal) {
        scannerModal.addEventListener('click', function(e) {
            if (e.target === this) {
                stopScanner();
            }
        });
    }
});

// Clean up scanner when page is unloaded
window.addEventListener('beforeunload', stopScanner);

// Function to print QR code
function printQR(qrUrl) {
    const printWindow = window.open('', '_blank');
    const htmlContent = `<!DOCTYPE html>
        <html>
        <head>
            <title>Print QR Code</title>
            <style>
                body { text-align: center; padding: 20px; }
                img { max-width: 100%; height: auto; }
                .label { margin-top: 10px; font-size: 16px; }
            </style>
        </head>
        <body>
            <img src="${qrUrl}" alt="QR Code">
            <div class="label">Medicine QR Code</div>
            <script>
                window.onload = function() {
                    setTimeout(function() {
                        window.print();
                        window.close();
                    }, 200);
                }
            <\/script>
        </body>
        </html>`;
    
    printWindow.document.write(htmlContent);
    printWindow.document.close();
}
</script>
</body>
</html>