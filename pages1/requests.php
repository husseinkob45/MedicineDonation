<?php
session_start();
include('db.php');

// Handle modal fetch for fulfilled-by-money records
if (isset($_GET['fulfilled_by_money']) && ($_SESSION['role'] === 'pharmacist')) {
    $pharmacist_id = $_SESSION['user_id'];
    $stmt = $conn->prepare("SELECT r.medicine_name, m.amount, r.fulfilled_at, u.email FROM money_donations m
                            JOIN requests r ON m.request_id = r.request_id
                            JOIN users u ON r.patient_id = u.user_id
                            WHERE m.pharmacist_id = ?
                            ORDER BY r.fulfilled_at DESC");
    $stmt->bind_param("i", $pharmacist_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $records = $result->fetch_all(MYSQLI_ASSOC);

    header('Content-Type: application/json');
    echo json_encode($records);
    exit();
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
   // Handle donation posting
if (isset($_POST['post_donation'])) {
    $medicine_id = (int)$_POST['medicine_id'];
    $quantity = (int)$_POST['quantity'];
    $description = $_POST['description'] ?? '';
    $pharmacist_id = $_SESSION['user_id'];
    
    // Check if medicine belongs to pharmacist and has sufficient quantity
    $stmt = $conn->prepare("SELECT quantity FROM medicines WHERE medicine_id = ? AND pharmacist_id = ?");
    $stmt->bind_param("ii", $medicine_id, $pharmacist_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $medicine = $result->fetch_assoc();
        
        if ($medicine['quantity'] >= $quantity) {
            // Insert into donations table WITHOUT deducting quantity
            $insert_stmt = $conn->prepare("INSERT INTO donations (medicine_id, pharmacist_id, quantity, description) VALUES (?, ?, ?, ?)");
            $insert_stmt->bind_param("iiis", $medicine_id, $pharmacist_id, $quantity, $description);
            
            if ($insert_stmt->execute()) {
                $_SESSION['message'] = "✅ Donation posted successfully!";
            } else {
                $_SESSION['error'] = "Error posting donation: " . $conn->error;
            }
        } else {
            $_SESSION['error'] = "Not enough quantity available for donation";
        }
    } else {
        $_SESSION['error'] = "Medicine not found or doesn't belong to you";
    }
    
    header("Location: pharmacists_dsh.php?section=post_medicine");
    exit();
}
}

// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Initialize search variable
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
// Add this where you fetch other data
$patient_donations = [];
if ($_SESSION['role'] === 'user') {
    $patient_id = $_SESSION['user_id'];
    $stmt = $conn->prepare("SELECT m.amount, m.timestamp, u.username as pharmacist_name, 
                          m.donated_by_email as patient_email
                          FROM money_donations m
                          JOIN users u ON m.pharmacist_id = u.user_id
                          WHERE m.donated_by_email = (SELECT email FROM users WHERE user_id = ?)
                          ORDER BY m.timestamp DESC");
    $stmt->bind_param("i", $patient_id);
    $stmt->execute();
    $patient_donations = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}
// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // 1. Contact User
    if (isset($_POST['contact_user'])) {
        try {
            $recipient_id = (int)$_POST['recipient_id'];
            $subject = trim($_POST['subject']);
            $message = trim($_POST['message']);

            $stmt = $conn->prepare("SELECT email FROM users WHERE user_id = ?");
            if (!$stmt) throw new Exception("Prepare failed: " . $conn->error);

            $stmt->bind_param("i", $recipient_id);
            $stmt->execute();
            $result = $stmt->get_result();

            if ($result->num_rows > 0) {
                $user = $result->fetch_assoc();
                $to = $user['email'];
                $headers = "From: " . $_SESSION['email'] . "\r\n";
                $headers .= "Reply-To: " . $_SESSION['email'] . "\r\n";
                $headers .= "Content-Type: text/html; charset=UTF-8\r\n";

                if (mail($to, $subject, $message, $headers)) {
                    $_SESSION['message'] = "Email sent successfully!";
                } else {
                    throw new Exception("Failed to send email");
                }
            } else {
                throw new Exception("Recipient not found");
            }
        } catch (Exception $e) {
            $_SESSION['error'] = $e->getMessage();
        }

        header("Location: requests.php");
        exit();
    }

    // 2. Post Request (User)
    if (isset($_POST['post_request']) && $_SESSION['role'] === 'user') {
        try {
            $medicine_name = trim($_POST['medicine_name']);
            $description = trim($_POST['description']);
            $quantity = (int)$_POST['quantity'];
            $patient_id = $_SESSION['user_id'];
            $image_path = '';

            // Handle image upload
            if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
                $target_dir = "uploads/requests/";
                if (!file_exists($target_dir)) {
                    mkdir($target_dir, 0777, true);
                }
                $filename = uniqid() . '_' . basename($_FILES['image']['name']);
                $target_file = $target_dir . $filename;
                if (move_uploaded_file($_FILES['image']['tmp_name'], $target_file)) {
                    $image_path = $target_file;
                }
            }

            $stmt = $conn->prepare("INSERT INTO requests (patient_id, medicine_name, description, quantity, image_path) VALUES (?, ?, ?, ?, ?)");
            if (!$stmt) throw new Exception("Prepare failed: " . $conn->error);

            $stmt->bind_param("issis", $patient_id, $medicine_name, $description, $quantity, $image_path);
            if ($stmt->execute()) {
                $_SESSION['message'] = "Request posted successfully!";
            } else {
                throw new Exception("Execute failed: " . $stmt->error);
            }

        } catch (Exception $e) {
            $_SESSION['error'] = $e->getMessage();
        }

        header("Location: requests.php");
        exit();
    }

    // 3. Fulfill Request (Pharmacist/Admin)
    if (isset($_POST['fulfill_request']) && ($_SESSION['role'] === 'pharmacist' || $_SESSION['role'] === 'admin')) {
        try {
            $request_id = (int)$_POST['request_id'];
            $method = $_POST['fulfillment_method'];
            $pharmacist_id = $_SESSION['user_id'];

            $conn->begin_transaction();

            if ($method === 'medicine') {
                $medicine_id = (int)$_POST['medicine_id'];
                $quantity = (int)$_POST['quantity'];

                $check = $conn->prepare("SELECT quantity FROM medicines WHERE medicine_id = ? AND pharmacist_id = ?");
                $check->bind_param("ii", $medicine_id, $pharmacist_id);
                $check->execute();
                $result = $check->get_result();

                if ($result->num_rows > 0) {
                    $medicine = $result->fetch_assoc();
                    if ($medicine['quantity'] >= $quantity) {
                        $update = $conn->prepare("UPDATE medicines SET quantity = quantity - ? WHERE medicine_id = ?");
                        $update->bind_param("ii", $quantity, $medicine_id);
                        $update->execute();

                        $fulfill = $conn->prepare("UPDATE requests SET status = 'fulfilled', fulfilled_by = ?, fulfilled_at = NOW() WHERE request_id = ?");
                        $fulfill->bind_param("ii", $pharmacist_id, $request_id);
                        $fulfill->execute();

                        $conn->commit();
                        $_SESSION['message'] = "Request fulfilled with medicine successfully!";
                    } else {
                        throw new Exception("Not enough quantity available");
                    }
                } else {
                    throw new Exception("Medicine not found in your inventory");
                }

            } elseif ($method === 'money') {
                $amount = (float)$_POST['money_amount'];

                $balance_check = $conn->prepare("SELECT balance FROM pharmacist_balance WHERE pharmacist_id = ?");
                $balance_check->bind_param("i", $pharmacist_id);
                $balance_check->execute();
                $balance_result = $balance_check->get_result();

                if ($balance_result->num_rows > 0) {
                    $row = $balance_result->fetch_assoc();
                    if ($row['balance'] >= $amount) {
                        $deduct = $conn->prepare("UPDATE pharmacist_balance SET balance = balance - ? WHERE pharmacist_id = ?");
                        $deduct->bind_param("di", $amount, $pharmacist_id);
                        $deduct->execute();

                        $fulfill = $conn->prepare("UPDATE requests SET status = 'fulfilled', fulfilled_by = ?, fulfilled_at = NOW() WHERE request_id = ?");
                        $fulfill->bind_param("ii", $pharmacist_id, $request_id);
                        $fulfill->execute();

                        $log = $conn->prepare("INSERT INTO money_donations (pharmacist_id, request_id, amount) VALUES (?, ?, ?)");
                        $log->bind_param("iid", $pharmacist_id, $request_id, $amount);
                        $log->execute();

                        $conn->commit();
                        $_SESSION['message'] = "Request fulfilled with money successfully!";
                    } else {
                        throw new Exception("Not enough balance to fulfill the request");
                    }
                } else {
                    throw new Exception("Balance information not found");
                }

            } else {
                throw new Exception("Invalid fulfillment method");
            }

        } catch (Exception $e) {
            $conn->rollback();
            $_SESSION['error'] = $e->getMessage();
        }

        header("Location: requests.php");
        exit();
    }
}

// Handle modal fetch for fulfilled-by-money records
if (isset($_GET['fulfilled_by_money']) && ($_SESSION['role'] === 'pharmacist')) {
    $pharmacist_id = $_SESSION['user_id'];
    $stmt = $conn->prepare("SELECT r.medicine_name, m.amount, r.fulfilled_at, u.email FROM money_fulfillments m
                            JOIN requests r ON m.request_id = r.request_id
                            JOIN users u ON r.patient_id = u.user_id
                            WHERE m.pharmacist_id = ?
                            ORDER BY r.fulfilled_at DESC");
    $stmt->bind_param("i", $pharmacist_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $records = $result->fetch_all(MYSQLI_ASSOC);

    header('Content-Type: application/json');
    echo json_encode($records);
    exit();
}
// Handle modal fetch for fulfilled-by-money records
if (isset($_GET['fulfilled_by_money']) && ($_SESSION['role'] === 'pharmacist')) {
    $pharmacist_id = $_SESSION['user_id'];
    $stmt = $conn->prepare("SELECT r.medicine_name, m.amount, r.fulfilled_at, u.email FROM money_fulfillments m
                            JOIN requests r ON m.request_id = r.request_id
                            JOIN users u ON r.patient_id = u.user_id
                            WHERE m.pharmacist_id = ?
                            ORDER BY r.fulfilled_at DESC");
    $stmt->bind_param("i", $pharmacist_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $records = $result->fetch_all(MYSQLI_ASSOC);

    header('Content-Type: application/json');
    echo json_encode($records);
    exit();
}

// Fetch donations with error handling
$donations = [];
try {
    $donations_query = "SELECT d.*, m.name, m.brand, m.expiration_date, m.image_path as med_image, 
                       u.username as pharmacist_name
                       FROM donations d
                       JOIN medicines m ON d.medicine_id = m.medicine_id
                       JOIN users u ON d.pharmacist_id = u.user_id
                       WHERE (? = '' OR m.name LIKE ? OR m.brand LIKE ?)
                       ORDER BY d.posted_at DESC";
    
    $stmt = $conn->prepare($donations_query);
    if (!$stmt) throw new Exception("Donations query prepare failed: " . $conn->error);
    
    $search_param = "%$search%";
    $stmt->bind_param("sss", $search, $search_param, $search_param);
    if (!$stmt->execute()) throw new Exception("Donations query execute failed: " . $stmt->error);
    
    $donations_result = $stmt->get_result();
    $donations = $donations_result->fetch_all(MYSQLI_ASSOC);
} catch (Exception $e) {
    $_SESSION['error'] = "Error loading donations: " . $e->getMessage();
}

// Fetch requests with error handling
$requests = [];
try {
    $requests_query = "SELECT r.*, u.username as patient_name
                      FROM requests r
                      JOIN users u ON r.patient_id = u.user_id
                      WHERE (? = '' OR r.medicine_name LIKE ?)
                      ORDER BY r.posted_at DESC";
    
    $stmt = $conn->prepare($requests_query);
    if (!$stmt) throw new Exception("Requests query prepare failed: " . $conn->error);
    
    $search_param = "%$search%";
    $stmt->bind_param("ss", $search, $search_param);
    if (!$stmt->execute()) throw new Exception("Requests query execute failed: " . $stmt->error);
    
    $requests_result = $stmt->get_result();
    $requests = $requests_result->fetch_all(MYSQLI_ASSOC);
} catch (Exception $e) {
    $_SESSION['error'] = "Error loading requests: " . $e->getMessage();
}
// Handle delete request
if (isset($_GET['delete_request'])) {
    $request_id = (int)$_GET['delete_request'];
    $user_id = $_SESSION['user_id'];
    
    // Check if user owns the request or is admin/pharmacist
    if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'pharmacist') {
        $stmt = $conn->prepare("DELETE FROM requests WHERE request_id = ?");
    } else {
        $stmt = $conn->prepare("DELETE FROM requests WHERE request_id = ? AND patient_id = ?");
        $stmt->bind_param("ii", $request_id, $user_id);
    }
    
    if ($stmt->execute()) {
        $_SESSION['message'] = "✅ Request deleted successfully";
    } else {
        $_SESSION['error'] = "Error deleting request";
    }
    header("Location: requests.php");
    exit();
}

// Handle delete donation
if (isset($_GET['delete_donation'])) {
    if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'pharmacist') {
        $donation_id = (int)$_GET['delete_donation'];
        $stmt = $conn->prepare("DELETE FROM donations WHERE donation_id = ?");
        
        if ($stmt->execute([$donation_id])) {
            $_SESSION['message'] = "✅ Donation deleted successfully";
        } else {
            $_SESSION['error'] = "Error deleting donation";
        }
    }
    header("Location: requests.php");
    exit();
}


// Fetch pharmacist's medicines for fulfillment dropdown
$pharmacist_medicines = [];
if ($_SESSION['role'] === 'pharmacist' || $_SESSION['role'] === 'admin') {
    try {
        $med_query = "SELECT * FROM medicines WHERE pharmacist_id = ? AND status = 'available' AND quantity > 0";
        $stmt = $conn->prepare($med_query);
        if (!$stmt) throw new Exception("Medicines query prepare failed: " . $conn->error);
        
        $stmt->bind_param("i", $_SESSION['user_id']);
        if (!$stmt->execute()) throw new Exception("Medicines query execute failed: " . $stmt->error);
        
        $result = $stmt->get_result();
        $pharmacist_medicines = $result->fetch_all(MYSQLI_ASSOC);
    } catch (Exception $e) {
        $_SESSION['error'] = "Error loading medicines: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Medicine Donation Platform</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-color: #1DA1F2;
            --secondary-color: #00c853;
            --danger-color: #ff4444;
            --light-bg: #f5f7fa;
            --dark-bg: #2d3436;
            --text-color: #2d3436;
            --text-light: #636e72;
            --card-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            --transition: all 0.3s ease;
        }

        body {
            background-color: var(--light-bg);
            font-family: 'Segoe UI', Roboto, 'Helvetica Neue', sans-serif;
            color: var(--text-color);
            line-height: 1.6;
        }

        .container {
            max-width: 1200px;
        }

        .page-header {
            background: white;
            box-shadow: var(--card-shadow);
            border-radius: 12px;
            padding: 1.5rem;
            margin-bottom: 2rem;
        }

        .search-box {
            background: white;
            border-radius: 50px;
            padding: 0.5rem 1rem;
            box-shadow: var(--card-shadow);
            transition: var(--transition);
        }

        .search-box:focus-within {
            box-shadow: 0 4px 15px rgba(29, 161, 242, 0.2);
        }

        .search-box .form-control {
            border: none;
            background: transparent;
            padding-left: 0;
        }

        .search-box .btn {
            color: var(--primary-color);
        }

        .action-btn {
            border-radius: 50px;
            padding: 0.5rem 1.25rem;
            font-weight: 600;
            transition: var(--transition);
            border: none;
        }

        .btn-primary {
            background-color: var(--primary-color);
        }

        .btn-success {
            background-color: var(--secondary-color);
        }

        .btn-danger {
            background-color: var(--danger-color);
        }

        .nav-pills .nav-link {
            color: var(--text-light);
            font-weight: 600;
            border-radius: 50px;
            padding: 0.5rem 1.25rem;
            margin-right: 0.5rem;
            transition: var(--transition);
        }

        .nav-pills .nav-link.active {
            background-color: var(--primary-color);
            color: white;
            box-shadow: 0 4px 15px rgba(29, 161, 242, 0.3);
        }

        .post-card {
            background: white;
            border-radius: 12px;
            box-shadow: var(--card-shadow);
            margin-bottom: 1.5rem;
            border: none;
            overflow: hidden;
            transition: var(--transition);
        }

        .post-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
        }

        .post-header {
            display: flex;
            align-items: center;
            padding: 1.25rem;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
        }

        .post-body {
            padding: 1.25rem;
        }

        .post-footer {
            padding: 1rem 1.25rem;
            border-top: 1px solid rgba(0, 0, 0, 0.05);
            background: #f9f9f9;
        }

        .user-avatar {
            width: 48px;
            height: 48px;
            border-radius: 50%;
            object-fit: cover;
            margin-right: 12px;
            border: 3px solid white;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }

        .user-info h6 {
            font-weight: 700;
            margin-bottom: 0.25rem;
        }

        .user-info small {
            color: var(--text-light);
            font-size: 0.85rem;
        }
         .post-image {
        width: 50%;
        height: 240px;
        object-fit: cover;
        border-radius: 12px;
        margin: 1rem 0;
        box-shadow: 0 2px 15px rgba(0, 0, 0, 0.1);
        cursor: pointer;
        transition: transform 0.2s ease;
    }
    .post-image:hover {
        transform: scale(1.03);
    }
        


 
// Make image clickable to open in full size
function openImageInNewTab(src) {
    const win = window.open();
    win.document.write('<iframe src="' + src + '" frameborder="0" style="border:0; top:0; left:0; bottom:0; right:0; width:100%; height:100%; position:fixed;"></iframe>');
}

document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.post-image').forEach(function (img) {
        img.addEventListener('click', function () {
            openImageInNewTab(this.src);
        });
    });
});



        .post-title {
            font-weight: 700;
            margin-bottom: 0.75rem;
            color: var(--dark-bg);
        }

        .post-meta {
            display: flex;
            gap: 1.5rem;
            margin-bottom: 1rem;
        }

        .post-meta-item {
            display: flex;
            align-items: center;
            color: var(--text-light);
            font-size: 0.9rem;
        }

        .post-meta-item i {
            margin-right: 0.5rem;
            color: var(--primary-color);
        }

        .post-description {
            color: var(--text-color);
            margin-bottom: 1rem;
        }

        .badge {
            font-weight: 600;
            padding: 0.35rem 0.75rem;
            border-radius: 50px;
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .badge-donation {
            background-color: rgba(0, 200, 83, 0.1);
            color: var(--secondary-color);
        }

        .badge-request {
            background-color: rgba(29, 161, 242, 0.1);
            color: var(--primary-color);
        }

        .badge-fulfilled {
            background-color: rgba(108, 117, 125, 0.1);
            color: #6c757d;
        }

        .empty-state {
            text-align: center;
            padding: 3rem;
            background: white;
            border-radius: 12px;
            box-shadow: var(--card-shadow);
        }

        .empty-state i {
            font-size: 3.5rem;
            color: var(--primary-color);
            margin-bottom: 1.5rem;
            opacity: 0.7;
        }

        .empty-state h4 {
            font-weight: 700;
            margin-bottom: 0.5rem;
        }

        .empty-state p {
            color: var(--text-light);
            margin-bottom: 1.5rem;
        }

        .floating-btn {
            position: fixed;
            bottom: 2rem;
            right: 2rem;
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: var(--primary-color);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            box-shadow: 0 4px 20px rgba(29, 161, 242, 0.3);
            z-index: 1000;
            transition: var(--transition);
        }

        .floating-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 6px 25px rgba(29, 161, 242, 0.4);
        }

        .modal-content {
            border: none;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.15);
        }

        .modal-header {
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
            padding: 1.5rem;
        }

        .modal-title {
            font-weight: 700;
        }

        .modal-body {
            padding: 1.5rem;
        }

        .modal-footer {
            border-top: 1px solid rgba(0, 0, 0, 0.05);
            padding: 1.25rem 1.5rem;
        }

        .form-control, .form-select {
            border-radius: 8px;
            padding: 0.75rem 1rem;
            border: 1px solid rgba(0, 0, 0, 0.1);
            transition: var(--transition);
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 0.25rem rgba(29, 161, 242, 0.15);
        }

        textarea.form-control {
            min-height: 120px;
        }

        @media (max-width: 768px) {
            .page-header {
                padding: 1rem;
            }

            .post-header, .post-body, .post-footer {
                padding: 1rem;
            }

            .search-box {
                margin-bottom: 1rem;
            }
        }
        .sidebar {
        background: white;
        border-right: 1px solid #e1e8ed;
    }
    
    .nav-item {
        padding: 10px 15px;
        cursor: pointer;
        transition: all 0.2s;
        border-radius: 5px;
        margin-bottom: 5px;
        color: #14171a;
    }
    
    .nav-item:hover {
        background-color: #f7f9fa;
    }
    
    .nav-item.active {
        background-color: #1DA1F2;
        color: white;
    }
    
    .nav-item a {
        display: block;
        width: 100%;
        color: inherit;
    }
    
    @media (max-width: 768px) {
        .sidebar {
            width: 100%;
            height: auto;
            position: relative;
        }
    }
    </style>
</head>

<body>
    <div class="container py-4">
        <!-- Messages -->
        <?php if (isset($_SESSION['message'])): ?>
            <div class="alert alert-success alert-dismissible fade show mb-4">
                <i class="fas fa-check-circle me-2"></i>
                <?= htmlspecialchars($_SESSION['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php unset($_SESSION['message']); ?>
        <?php endif; ?>
        
        <?php if (isset($_SESSION['error'])): ?>
            <div class="alert alert-danger alert-dismissible fade show mb-4">
                <i class="fas fa-exclamation-circle me-2"></i>
                <?= htmlspecialchars($_SESSION['error']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php unset($_SESSION['message']); ?>
        <?php endif; ?>
           <?php if (isset($_SESSION['error'])): ?>
            <div class="alert alert-danger alert-dismissible fade show mb-4">
                <i class="fas fa-exclamation-circle me-2"></i>
                <?= htmlspecialchars($_SESSION['error']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php unset($_SESSION['error']); ?>
        <?php endif; ?>


        <!-- Header Section -->
        <div class="page-header mb-4">
            <div class="row align-items-center">
                <div class="col-md-6">
                    <h2 class="mb-0">
                        <?php if ($_SESSION['role'] === 'pharmacist' || $_SESSION['role'] === 'admin'): ?>
                            <i class="fas fa-pills me-2"></i> Medicine Donations
                        <?php else: ?>
                            <i class="fas fa-hand-holding-medical me-2"></i> Medicine Requests
                        <?php endif; ?>
                    </h2>
                </div>
                <div class="col-md-6">
                    <div class="d-flex justify-content-end">
                        <form class="search-box me-3">
                            <div class="input-group">
                                <input type="text" class="form-control" 
                                       name="search" placeholder="Search medicines..." value="<?= htmlspecialchars($search) ?>">
                                <button class="btn" type="submit">
                                    <i class="fas fa-search"></i>
                                </button>
                            </div>
                        </form>
                        <?php if ($_SESSION['role'] === 'pharmacist' || $_SESSION['role'] === 'admin'): ?>
                           
                        <?php elseif ($_SESSION['role'] === 'user'): ?>
   

<?php endif; ?>

                    </div>
                </div>
            </div>
        </div>


        <!-- Tab Navigation -->
        <ul class="nav nav-pills mb-4" id="pills-tab" role="tablist">
    <li class="nav-item" role="presentation">
        <button class="nav-link active" id="pills-donations-tab" data-bs-toggle="pill" 
            data-bs-target="#pills-donations" type="button" role="tab">
            <i class="fas fa-pills me-1"></i> Donations
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="pills-requests-tab" data-bs-toggle="pill" 
            data-bs-target="#pills-requests" type="button" role="tab">
            <i class="fas fa-hand-holding-medical me-1"></i> Requests
        </button>
    </li>
    <?php if ($_SESSION['role'] === 'user'): ?>
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="pills-myrequests-tab" data-bs-toggle="pill" 
            data-bs-target="#pills-myrequests" type="button" role="tab">
            <i class="fas fa-user me-1"></i> My Requests
        </button>
    </li>
    <?php endif; ?>
</ul>


       <!-- Tab Content -->
        <div class="tab-content" id="pills-tabContent">
            <!-- Donations Tab -->
            <div class="tab-pane fade show active" id="pills-donations" role="tabpanel">
                <?php if (empty($donations)): ?>
                    <div class="empty-state">
                        <i class="fas fa-pills"></i>
                        <h5>No donations found</h5>
                        <p><?= empty($search) ? 'No medicines available yet' : 'No matches for your search' ?></p>
                        <?php if ($_SESSION['role'] === 'pharmacist' || $_SESSION['role'] === 'admin'): ?>
                            <a href="pharmacists_dsh.php?section=post_medicine" class="btn btn-primary">
                                <i class="fas fa-plus me-1"></i> Post a Donation
                            </a>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <?php foreach ($donations as $donation): ?>
                        <div class="post-card">
                            <div class="post-header">
                               <div class="user-avatar bg-primary text-white d-flex align-items-center justify-content-center" 
     style="width: 48px; height: 48px; border-radius: 50%; font-weight: bold; font-size: 1.2rem;">
                                    <?= strtoupper(substr($donation['pharmacist_name'], 0, 1)) ?>
                                </div>
                                <div class="user-info">
                                    <h6><?= htmlspecialchars($donation['pharmacist_name']) ?></h6>
                                    <small>
                                        <span class="badge badge-donation me-2">Donation</span>
                                        <?= date('M j, Y h:i A', strtotime($donation['posted_at'])) ?>
                                    </small>
                                </div>
                            </div>
                            
                            <div class="post-body">
                                <h5 class="post-title"><?= htmlspecialchars($donation['name']) ?></h5>
                                
                                <div class="post-meta">
                                    <?php if (!empty($donation['brand'])): ?>
                                        <div class="post-meta-item">
                                            <i class="fas fa-tag"></i>
                                            <?= htmlspecialchars($donation['brand']) ?>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <div class="post-meta-item">
                                        <i class="fas fa-cubes"></i>
                                        <?= $donation['quantity'] ?> available
                                    </div>
                                    
                                    <?php if (!empty($donation['expiration_date'])): ?>
                                        <div class="post-meta-item">
                                            <i class="fas fa-calendar-alt"></i>
                                            Expires <?= date('M j, Y', strtotime($donation['expiration_date'])) ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                
                                <?php if (!empty($donation['description'])): ?>
                                    <p class="post-description"><?= nl2br(htmlspecialchars($donation['description'])) ?></p>
                                <?php endif; ?>
                                
                                <?php if (!empty($donation['med_image'])): ?>
                                    <div class="post-image-container" data-bs-toggle="modal" data-bs-target="#imageModal" 
                                         onclick="showImageModal('<?= htmlspecialchars($donation['med_image']) ?>')">
                                        <img src="<?= htmlspecialchars($donation['med_image']) ?>" class="post-image">
                                    </div>
                                <?php endif; ?>
                            </div>
                            
                            <div class="post-footer">
                                <?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'pharmacist'): ?>
                                    <div class="action-btns">
                                        <a href="?delete_donation=<?= $donation['donation_id'] ?>" 
                                           class="btn btn-danger btn-sm"
                                           onclick="return confirm('Are you sure you want to delete this donation?')">
                                            <i class="fas fa-trash me-1"></i> Delete
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            
<!-- Requests Tab -->
            <div class="tab-pane fade" id="pills-requests" role="tabpanel">
                <?php if (empty($requests)): ?>
                    <div class="empty-state">
                        <i class="fas fa-hand-holding-medical"></i>
                        <h5>No requests found</h5>
                        <p><?= empty($search) ? 'No requests available yet' : 'No matches for your search' ?></p>
                    </div>
                <?php else: ?>
                    <?php foreach ($requests as $request): ?>
                        <div class="post-card">
                            <div class="post-header">
                                <div class="user-avatar bg-primary text-white d-flex align-items-center justify-content-center" 
     style="width: 48px; height: 48px; border-radius: 50%; font-weight: bold; font-size: 1.2rem;">
                                    <?= strtoupper(substr($request['patient_name'], 0, 1)) ?>
                                </div>
                                <div class="user-info">
                                    <h6><?= htmlspecialchars($request['patient_name']) ?></h6>
                                    <small>
                                        <span class="badge badge-request me-2">Request</span>
                                        <?= date('M j, Y h:i A', strtotime($request['posted_at'])) ?>
                                        <?php if ($request['status'] === 'fulfilled'): ?>
                                            <span class="badge badge-fulfilled ms-2">Fulfilled</span>
                                        <?php endif; ?>
                                    </small>
                                </div>
                            </div>

                            <div class="post-body">
                                <h5 class="post-title"><?= htmlspecialchars($request['medicine_name']) ?></h5>
                                <div class="post-meta">
                                    <div class="post-meta-item">
                                        <i class="fas fa-cubes"></i>
                                        <?= $request['quantity'] ?> needed
                                    </div>
                                </div>

                                <?php if (!empty($request['description'])): ?>
                                    <p class="post-description"><?= nl2br(htmlspecialchars($request['description'])) ?></p>
                                <?php endif; ?>

                                <?php if (!empty($request['image_path'])): ?>
                                    <div class="post-image-container" data-bs-toggle="modal" data-bs-target="#imageModal" 
                                         onclick="showImageModal('<?= htmlspecialchars($request['image_path']) ?>')">
                                        <img src="<?= htmlspecialchars($request['image_path']) ?>" class="post-image">
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="post-footer">
                                <div class="action-btns">
                                    <?php if (($_SESSION['role'] === 'pharmacist' || $_SESSION['role'] === 'admin') && $request['status'] !== 'fulfilled'): ?>
                                        <button class="btn btn-success btn-sm" type="button" 
                                                data-bs-toggle="modal" data-bs-target="#fulfillModal<?= $request['request_id'] ?>">
                                            <i class="fas fa-check-circle me-1"></i> Fulfill
                                        </button>
                                    <?php endif; ?>
                                    
                                    <?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'pharmacist' || 
                                             ($_SESSION['role'] === 'user' && $request['patient_id'] == $_SESSION['user_id'])): ?>
                                        <a href="?delete_request=<?= $request['request_id'] ?>" 
                                           class="btn btn-danger btn-sm"
                                           onclick="return confirm('Are you sure you want to delete this request?')">
                                            <i class="fas fa-trash me-1"></i> Delete
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

            <!-- Fulfill Modal (moved outside card for tab stability) -->
            <div class="modal fade" id="fulfillModal<?= $request['request_id'] ?>" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <form method="POST">
                            <div class="modal-header">
                                <h5 class="modal-title">Fulfill Request</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <div class="mb-3">
                                    <label class="form-label">Fulfillment Method</label>
                                    <select name="fulfillment_method" class="form-select" required
                                            onchange="toggleFulfillInputs(this, <?= $request['request_id'] ?>)">
                                        <option value="">Select...</option>
                                        <option value="medicine">By Medicine</option>
                                        <option value="money">By Money</option>
                                    </select>
                                </div>

                                <div id="medicineSection<?= $request['request_id'] ?>" style="display:none;">
                                    <div class="mb-3">
                                        <label class="form-label">Select Medicine</label>
                                        <select name="medicine_id" class="form-select">
                                            <option value="">Choose medicine...</option>
                                            <?php foreach ($pharmacist_medicines as $med): ?>
                                                <option value="<?= $med['medicine_id'] ?>">
                                                    <?= htmlspecialchars($med['name']) ?> (Qty: <?= $med['quantity'] ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label">Quantity</label>
                                        <input type="number" name="quantity" class="form-control"
                                               min="1" max="<?= $request['quantity'] ?>" value="<?= $request['quantity'] ?>">
                                    </div>
                                </div>

                                <div id="moneySection<?= $request['request_id'] ?>" style="display:none;">
                                    <div class="mb-3">
                                        <label class="form-label">Amount in USD</label>
                                        <input type="number" name="money_amount" class="form-control" step="0.01" min="1">
                                    </div>
                                </div>

                                <input type="hidden" name="request_id" value="<?= $request['request_id'] ?>">
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" name="fulfill_request" class="btn btn-primary">
                                    Confirm Fulfillment
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

 
<!-- My Requests Tab (for users) -->
            <?php if ($_SESSION['role'] === 'user'): ?>
                <div class="tab-pane fade" id="pills-myrequests" role="tabpanel">
                    <?php
                    $user_id = $_SESSION['user_id'];
                    $stmt = $conn->prepare("SELECT r.*, u.username AS patient_name FROM requests r 
                                            JOIN users u ON r.patient_id = u.user_id 
                                            WHERE r.patient_id = ? 
                                            ORDER BY r.posted_at DESC");
                    $stmt->bind_param("i", $user_id);
                    $stmt->execute();
                    $my_requests = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                    ?>
                    
                    <?php if (empty($my_requests)): ?>
                        <div class="empty-state">
                            <i class="fas fa-hand-holding-medical"></i>
                            <h5>You haven't posted any requests</h5>
                            <p>Create your first request to get started</p>
                            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#postRequestModal">
                                <i class="fas fa-plus me-1"></i> Create Request
                            </button>
                        </div>
                    <?php else: ?>
                        <?php foreach ($my_requests as $request): ?>
                            <div class="post-card">
                                <div class="post-header">
                                    <div class="user-avatar bg-primary text-white d-flex align-items-center justify-content-center" 
     style="width: 48px; height: 48px; border-radius: 50%; font-weight: bold; font-size: 1.2rem;">
                                        <?= strtoupper(substr($request['patient_name'], 0, 1)) ?>
                                    </div>
                                    <div class="user-info">
                                        <h6><?= htmlspecialchars($request['patient_name']) ?></h6>
                                        <small>
                                            <span class="badge badge-request me-2">My Request</span>
                                            <?= date('M j, Y h:i A', strtotime($request['posted_at'])) ?>
                                            <?php if ($request['status'] === 'fulfilled'): ?>
                                                <span class="badge badge-fulfilled ms-2">Fulfilled</span>
                                            <?php endif; ?>
                                        </small>
                                    </div>
                                </div>

                                <div class="post-body">
                                    <h5 class="post-title"><?= htmlspecialchars($request['medicine_name']) ?></h5>
                                    <div class="post-meta">
                                        <div class="post-meta-item">
                                            <i class="fas fa-cubes"></i>
                                            <?= $request['quantity'] ?> needed
                                        </div>
                                    </div>

                                    <?php if (!empty($request['description'])): ?>
                                        <p class="post-description"><?= nl2br(htmlspecialchars($request['description'])) ?></p>
                                    <?php endif; ?>

                                    <?php if (!empty($request['image_path'])): ?>
                                        <div class="post-image-container" data-bs-toggle="modal" data-bs-target="#imageModal" 
                                             onclick="showImageModal('<?= htmlspecialchars($request['image_path']) ?>')">
                                            <img src="<?= htmlspecialchars($request['image_path']) ?>" class="post-image">
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <div class="post-footer">
                                    <div class="action-btns">
                                        <a href="?delete_request=<?= $request['request_id'] ?>" 
                                           class="btn btn-danger btn-sm"
                                           onclick="return confirm('Are you sure you want to delete this request?')">
                                            <i class="fas fa-trash me-1"></i> Delete
                                        </a>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>


                                    
                                  

<!-- Sidebar -->
<?php
if (isset($_SESSION['role'])) {
    if ($_SESSION['role'] === 'admin') {
        // Admin Sidebar
        ?>
        <div class="sidebar" style="position: fixed; top: 0; left: 0; height: 100vh; width: 250px; background: #fff; padding: 20px 10px; box-shadow: 2px 0 10px rgba(0,0,0,0.1); z-index: 1000; overflow-y: auto;">
            <div class="p-3">
                <h4 class="text-center mb-4"><i class="fas fa-pills me-2"></i>Admin Dashboard</h4>
                <ul class="nav flex-column">
                    <li class="nav-item active">
                        <i class="fas fa-tachometer-alt me-2"></i> Dashboard
                    </li>
                    <li class="nav-item">
                        <a href="admin_dashboard.php" style="text-decoration: none; color: inherit;">
                            <i class="fas fa-user-shield me-2"></i> Admin Panel
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="home2.php" style="text-decoration: none; color: inherit;">
                            <i class="fas fa-sign-out-alt me-2"></i> Logout
                        </a>
                    </li>
                </ul>
            </div>
        </div>
        <?php
    } elseif ($_SESSION['role'] === 'pharmacist') {
    // Pharmacist Sidebar
    ?>
    <div class="sidebar" style="position: fixed; top: 0; left: 0; height: 100vh; width: 250px; background: #fff; padding: 20px 10px; box-shadow: 2px 0 10px rgba(0,0,0,0.1); z-index: 1000; overflow-y: auto;">
        <div class="p-3">
            <h4 class="text-center mb-4"><i class="fas fa-pills me-2"></i>Pharmacist Dashboard</h4>
            <ul class="nav flex-column">
                <li class="nav-item active">
                    <i class="fas fa-tachometer-alt me-2"></i> Dashboard
                </li>
                <li class="nav-item">
                    <a href="pharmacists_dsh.php" style="text-decoration: none; color: inherit;">
                        <i class="fas fa-user-md me-2"></i> Pharmacist Panel
                    </a>
                </li>
                <li class="nav-item" style="cursor:pointer;" onclick="loadFulfilledByMoney()">
                    <i class="fas fa-dollar-sign me-2"></i> Fulfilled by Money
                </li>
                <li class="nav-item">
                    <a href="home2.php" style="text-decoration: none; color: inherit;">
                        <i class="fas fa-sign-out-alt me-2"></i> Logout
                    </a>
                </li>
            </ul>
        </div>
    </div>

    <!-- Fulfilled by Money Modal -->
    <div class="modal fade" id="fulfilledByMoneyModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-dollar-sign me-2"></i> Fulfilled Requests by Money</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Medicine</th>
                                <th>Amount</th>
                                <th>Date</th>
                                <th>Patient Email</th>
                            </tr>
                        </thead>
                        <tbody id="moneyFulfilledBody">
                            <!-- Populated by JS -->
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script>
    function loadFulfilledByMoney() {
        fetch('requests.php?fulfilled_by_money=1')
            .then(res => res.json())
            .then(data => {
                const tbody = document.getElementById('moneyFulfilledBody');
                tbody.innerHTML = '';
                data.forEach(row => {
                    tbody.innerHTML += `<tr>
                        <td>${row.medicine_name}</td>
                        <td>$${row.amount.toFixed(2)}</td>
                        <td>${row.fulfilled_at}</td>
                        <td>${row.email}</td>
                    </tr>`;
                });
                const modal = new bootstrap.Modal(document.getElementById('fulfilledByMoneyModal'));
                modal.show();
            });
    }
    </script>
    <?php
} elseif ($_SESSION['role'] === 'user') {
        // User Sidebar
        ?>
        <div class="sidebar" style="position: fixed; top: 0; left: 0; height: 100vh; width: 250px; background: #fff; padding: 20px 10px; box-shadow: 2px 0 10px rgba(0,0,0,0.1); z-index: 1000; overflow-y: auto;">
            <div class="p-3">
                <h4 class="text-center mb-4"><i class="fas fa-pills me-2"></i>User Dashboard</h4>
                <ul class="nav flex-column">
                    <li class="nav-item active">
                        <i class="fas fa-tachometer-alt me-2"></i> Dashboard
                    </li>
                    <li class="nav-item" data-bs-toggle="modal" data-bs-target="#postRequestModal">
                        <i class="fas fa-plus me-2"></i> Add Request
                    </li>
                    <li class="nav-item" data-bs-toggle="modal" data-bs-target="#fulfilledRequestsModal">
                        <i class="fas fa-check-circle me-2"></i> Fulfilled Requests
                    </li>
                    <li class="nav-item" data-bs-toggle="modal" data-bs-target="#pharmacistsModal">
                        <i class="fas fa-user-md me-2"></i> Pharmacists
                    </li>
                    <li class="nav-item" data-bs-toggle="modal" data-bs-target="#myDonationsModal">
    <i class="fas fa-donate me-2"></i> My Donations
</li>
                    <li class="nav-item">
                        <a href="home2.php" style="text-decoration: none; color: inherit;">
                            <i class="fas fa-sign-out-alt me-2"></i> Logout
                        </a>
                    </li>
                </ul>
            </div>
        </div>
        <?php
    }
}
?>
<!-- My Donations Modal -->
<div class="modal fade" id="myDonationsModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-donate me-2"></i> My Money Donations</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <?php if (empty($patient_donations)): ?>
                    <div class="text-center py-4">
                        <i class="fas fa-donate fa-3x text-muted mb-3"></i>
                        <h5>No money donations yet</h5>
                        <p>Your donations will appear here once processed</p>
                    </div>
                <?php else: ?>
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Amount</th>
                                <th>Pharmacist</th>
                                <th>Your Email</th>
                                <th>Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($patient_donations as $donation): ?>
                                <tr>
                                    <td>$<?= number_format($donation['amount'], 2) ?></td>
                                    <td><?= htmlspecialchars($donation['pharmacist_name']) ?></td>
                                    <td><?= htmlspecialchars($donation['patient_email']) ?></td>
                                    <td><?= date('M j, Y h:i A', strtotime($donation['timestamp'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

   <!-- Post Request Modal -->
<div class="modal fade" id="postRequestModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-hand-holding-medical me-2"></i> Post Medicine Request</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" enctype="multipart/form-data">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Medicine Name</label>
                        <input type="text" name="medicine_name" class="form-control" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Quantity Needed</label>
                        <input type="number" name="quantity" class="form-control" min="1" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" rows="3" 
                            placeholder="Describe the medicine you need and any specific requirements"></textarea>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Upload Image (Optional)</label>
                        <input type="file" name="image" class="form-control" accept="image/*">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="post_request" class="btn btn-primary">
                        <i class="fas fa-paper-plane me-1"></i> Post Request
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>




<!-- Fulfilled Requests Modal -->
<div class="modal fade" id="fulfilledRequestsModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-check-circle me-2"></i> Your Fulfilled Requests</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <?php
                $user_id = $_SESSION['user_id'];
                $stmt = $conn->prepare("SELECT r.*, u.username AS pharmacist_name 
                                      FROM requests r 
                                      JOIN users u ON r.fulfilled_by = u.user_id 
                                      WHERE r.patient_id = ? AND r.status = 'fulfilled'
                                      ORDER BY r.fulfilled_at DESC");
                $stmt->bind_param("i", $user_id);
                $stmt->execute();
                $fulfilled_requests = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                ?>
                
                <?php if (empty($fulfilled_requests)): ?>
                    <div class="text-center py-4">
                        <i class="fas fa-check-circle fa-3x text-muted mb-3"></i>
                        <h5>No fulfilled requests yet</h5>
                        <p>Your fulfilled requests will appear here</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Medicine</th>
                                    <th>Quantity</th>
                                    <th>Fulfilled By</th>
                                    <th>Fulfilled At</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($fulfilled_requests as $request): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($request['medicine_name']) ?></td>
                                        <td><?= $request['quantity'] ?></td>
                                        <td><?= htmlspecialchars($request['pharmacist_name']) ?></td>
                                        <td><?= date('M j, Y h:i A', strtotime($request['fulfilled_at'])) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Pharmacists Modal -->
<div class="modal fade" id="pharmacistsModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-user-md me-2"></i> Available Pharmacists</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <?php
                $pharmacists = $conn->query("SELECT * FROM users WHERE role = 'pharmacist' AND status = 'approved'");
                ?>
                
                <?php if ($pharmacists->num_rows === 0): ?>
                    <div class="text-center py-4">
                        <i class="fas fa-user-md fa-3x text-muted mb-3"></i>
                        <h5>No pharmacists available</h5>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Email</th>
                                    <th>Phone</th>
                                     <th>Location</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($pharmacist = $pharmacists->fetch_assoc()): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($pharmacist['username']) ?></td>
                                        <td><?= htmlspecialchars($pharmacist['email']) ?></td>
                                        <td><?= htmlspecialchars($pharmacist['phone']) ?></td>
                                       <td><?= htmlspecialchars($pharmacist['location'] ?? 'Location not specified') ?></td>
                                        <td>
                                            <a href="mailto:<?= $pharmacist['email'] ?>?subject=Medicine%20Request&body=Is this medicine still available for donation%20<?= urlencode($pharmacist['username']) ?>"
   class="btn btn-primary btn-sm">
    <i class="fas fa-envelope me-1"></i> Contact
</a>
                                        </td>
                                    </tr>
                                    
                                    <!-- Contact Pharmacist Modal -->
                                    <div class="modal fade" id="contactPharmacistModal<?= $pharmacist['user_id'] ?>" tabindex="-1">
                                        <div class="modal-dialog">
                                            <div class="modal-content">
                                                <div class="modal-header">
                                                    <h5 class="modal-title">Contact <?= htmlspecialchars($pharmacist['username']) ?></h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                </div>
                                                <form method="POST">
                                                    <div class="modal-body">
                                                        <input type="hidden" name="recipient_id" value="<?= $pharmacist['user_id'] ?>">
                                                        <div class="mb-3">
                                                            <label class="form-label">Subject</label>
                                                            <input type="text" name="subject" class="form-control" required>
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label">Message</label>
                                                            <textarea name="message" class="form-control" rows="5" required></textarea>
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                        <button type="submit" name="contact_user" class="btn btn-primary">Send Message</button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
<!-- Image Modal - Keep this single instance -->
<div class="modal fade" id="imageModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body text-center">
                <img id="modalImage" src="" class="img-fluid" style="max-height: 80vh;">
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Toggle fulfillment method inputs
    function toggleFulfillInputs(selectEl, requestId) {
        const method = selectEl.value;
        const medicineDiv = document.getElementById("medicineSection" + requestId);
        const moneyDiv = document.getElementById("moneySection" + requestId);
        
        if (method === "medicine") {
            medicineDiv.style.display = "block";
            moneyDiv.style.display = "none";
        } else if (method === "money") {
            medicineDiv.style.display = "none";
            moneyDiv.style.display = "block";
        } else {
            medicineDiv.style.display = "none";
            moneyDiv.style.display = "none";
        }
    }

    // Show image in modal
    function showImageModal(src) {
        const modalImage = document.getElementById('modalImage');
        modalImage.src = src;
        const imageModal = new bootstrap.Modal(document.getElementById('imageModal'));
        imageModal.show();
    }

    // Load fulfilled by money records for pharmacist
    function loadFulfilledByMoney() {
        fetch('requests.php?fulfilled_by_money=1')
            .then(res => res.json())
            .then(data => {
                const tbody = document.getElementById('moneyFulfilledBody');
                tbody.innerHTML = '';
                data.forEach(row => {
                    tbody.innerHTML += `<tr>
                        <td>${row.medicine_name}</td>
                        <td>$${row.amount.toFixed(2)}</td>
                        <td>${new Date(row.fulfilled_at).toLocaleString()}</td>
                        <td>${row.email}</td>
                    </tr>`;
                });
                const modal = new bootstrap.Modal(document.getElementById('fulfilledByMoneyModal'));
                modal.show();
            });
    }

    // Initialize when DOM is loaded
    document.addEventListener('DOMContentLoaded', function() {
        // Set up image click handlers
        document.querySelectorAll('.post-image').forEach(img => {
            img.addEventListener('click', function(e) {
                e.preventDefault();
                showImageModal(this.src);
            });
        });

        // Check for new fulfilled requests (user role only)
        <?php if ($_SESSION['role'] === 'user'): ?>
            fetch('check_fulfilled.php')
                .then(response => response.json())
                .then(data => {
                    if (data.new_fulfilled.length > 0) {
                        data.new_fulfilled.forEach(request => {
                            showFulfilledNotification(request.medicine_name);
                        });
                    }
                });
        <?php endif; ?>
    });

    function showFulfilledNotification(medicineName) {
        const notification = document.createElement('div');
        notification.className = 'alert alert-success alert-dismissible fade show';
        notification.style.position = 'fixed';
        notification.style.top = '20px';
        notification.style.right = '20px';
        notification.style.zIndex = '1100';
        notification.style.maxWidth = '300px';
        notification.innerHTML = `
            <i class="fas fa-check-circle me-2"></i>
            Your request for <strong>${medicineName}</strong> has been fulfilled!
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        `;
        document.body.appendChild(notification);
        
        // Auto-dismiss after 5 seconds
        setTimeout(() => {
            notification.classList.remove('show');
            setTimeout(() => notification.remove(), 150);
        }, 5000);
    }
</script>

</body>
</html>