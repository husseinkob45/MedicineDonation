<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// DB Connection
$conn = new mysqli('localhost', 'root', '', 'med_donation');
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

session_start();
$adminName = '';
if (isset($_SESSION['user_id'])) {
    $id = $_SESSION['user_id'];
    $q = $conn->query("SELECT username FROM users WHERE user_id = $id AND role = 'admin'");
    if ($q && $q->num_rows > 0) {
        $adminName = $q->fetch_assoc()['username'];
    }
}

// Handle Approve Pharmacist
if (isset($_POST['approve_btn'])) {
    $id = $_POST['approve_id'];
    $conn->query("UPDATE users SET status='approved' WHERE user_id=$id");
    $_SESSION['message'] = "✅ Pharmacist approved successfully.";
    header("Location: admin_dashboard.php");
    exit();
}

// Handle Reject Pharmacist
if (isset($_POST['reject_btn'])) {
    $id = $_POST['reject_id'];
    $conn->query("DELETE FROM users WHERE user_id=$id");
    $_SESSION['message'] = "✅ Pharmacist request rejected and deleted.";
    header("Location: admin_dashboard.php");
    exit();
}

// Add User
// Add User
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_user'])) {
    $role = $_POST['role'];
    $username = $_POST['username'];
    $email = $_POST['email'];
    $phone = $_POST['phone'];
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
    $status = ($role === 'pharmacist') ? 'pending' : 'approved';
    $location = isset($_POST['location']) ? trim($_POST['location']) : null;

    $stmt = $conn->prepare("INSERT INTO users (role, username, email, phone, password, status, location) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("sssssss", $role, $username, $email, $phone, $password, $status, $location);
    $stmt->execute();
    $stmt->close();

    $_SESSION['message'] = "✅ User added successfully.";
    header("Location: admin_dashboard.php");
    exit();
}

// Delete User
if (isset($_GET['delete_user'])) {
    $id = $_GET['delete_user'];
    $conn->query("DELETE FROM users WHERE user_id = $id");
    $_SESSION['message'] = "✅ User deleted successfully.";
    header("Location: admin_dashboard.php");
    exit();
}

// Handle Delete Posted Donation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_posted_donation_btn'])) {
    $donationId = (int)$_POST['delete_posted_donation_id'];
    $conn->query("DELETE FROM donations WHERE donation_id = $donationId");
    $_SESSION['message'] = "✅ Donation deleted successfully.";
    header("Location: admin_dashboard.php");
    exit();
}

// Fetch Users
$allUsers = [];
$result = $conn->query("SELECT * FROM users");
while ($row = $result->fetch_assoc()) {
    $allUsers[] = $row;
}

// Fetch Medicines with Pharmacist Info
$medicines = [];
$sql = "SELECT 
            m.medicine_id, 
            m.name, 
            m.brand, 
            m.expiration_date, 
            m.quantity, 
            u.username, 
            u.user_id 
        FROM medicines m
        JOIN users u ON m.pharmacist_id = u.user_id
        WHERE u.role = 'pharmacist' AND m.status = 'available'";
$result = $conn->query($sql);
while ($row = $result->fetch_assoc()) {
    $medicines[] = $row;
}

// Fetch All Requests
$requests = [];
$reqResult = $conn->query("SELECT r.*, u.username FROM requests r JOIN users u ON r.patient_id = u.user_id ORDER BY r.posted_at DESC");
while ($r = $reqResult->fetch_assoc()) {
    $requests[] = $r;
}

// Fetch All Donations
$donations = [];
$donationResult = $conn->query("SELECT d.*, m.name AS medicine_name, m.brand, u.username FROM donations d 
                                JOIN medicines m ON d.medicine_id = m.medicine_id 
                                JOIN users u ON d.pharmacist_id = u.user_id 
                                ORDER BY d.posted_at DESC");
while ($row = $donationResult->fetch_assoc()) {
    $donations[] = $row;
}

// Fetch Pharmacist Balances
$balances = [];
$balanceResult = $conn->query("SELECT u.user_id, u.username, COALESCE(pb.balance, 0) AS balance FROM users u LEFT JOIN pharmacist_balance pb ON u.user_id = pb.pharmacist_id WHERE u.role='pharmacist'");
while ($row = $balanceResult->fetch_assoc()) {
    $balances[] = $row;
}

// Fetch All Money Donations
$moneyDonations = [];
$moneyDonationResult = $conn->query("SELECT md.*, u.username FROM money_donations md JOIN users u ON md.pharmacist_id = u.user_id ORDER BY md.timestamp DESC");
while ($row = $moneyDonationResult->fetch_assoc()) {
    $moneyDonations[] = $row;
}

// Fetch Pending Pharmacists
$pendingPharmacists = [];
$pendingResult = $conn->query("SELECT * FROM users WHERE role='pharmacist' AND status='pending'");
while ($row = $pendingResult->fetch_assoc()) {
    $pendingPharmacists[] = $row;
}

$roles = ['admin', 'pharmacist', 'user'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | MedShare</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-blue: #4da6ff;
            --secondary-blue: #3399ff;
            --danger-color: #e0245e;
            --success-color: #28a745;
            --warning-color: #ffc107;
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
            padding: 0;
        }
        
        .sidebar {
            background: white;
            border-right: 1px solid var(--border-color);
            height: 100vh;
            position: fixed;
            width: 250px;
            box-shadow: 2px 0 10px rgba(0,0,0,0.1);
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
            background-color: var(--primary-blue);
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
        
        .nav-item {
            padding: 12px 15px;
            cursor: pointer;
            transition: all 0.2s;
            border-left: 4px solid transparent;
        }
        
        .nav-item:hover {
            background-color: rgba(77, 166, 255, 0.1);
            border-left: 4px solid var(--primary-blue);
        }
        
        .nav-item.active {
            background-color: rgba(77, 166, 255, 0.2);
            border-left: 4px solid var(--primary-blue);
        }
        
        .modal-content {
            border-radius: 15px;
            overflow: hidden;
            border: none;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
        }
        
        .modal-header {
            background: linear-gradient(135deg, var(--primary-blue), var(--secondary-blue));
            color: white;
            border-bottom: none;
            padding: 1.5rem;
        }
        
        .modal-body {
            padding: 1.5rem;
            max-height: 70vh;
            overflow-y: auto;
        }
        
        .modal-footer {
            border-top: none;
            padding: 1rem 1.5rem;
            background-color: #f8f9fa;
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
            background-color: var(--primary-blue);
            color: white;
            position: sticky;
            top: 0;
        }
        
        .btn {
            padding: 8px 16px;
            border-radius: 8px;
            font-weight: 600;
            transition: all 0.2s;
        }
        
        .btn-primary {
            background-color: var(--primary-blue);
            border-color: var(--primary-blue);
        }
        
        .btn-danger {
            background-color: var(--danger-color);
            border-color: var(--danger-color);
        }
        
        .btn-success {
            background-color: var(--success-color);
            border-color: var(--success-color);
        }
        
        .btn-warning {
            background-color: var(--warning-color);
            border-color: var(--warning-color);
        }
        
        .badge {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        
        .bg-primary {
            background-color: var(--primary-blue) !important;
        }
        
        .search-filter {
            margin-bottom: 20px;
            display: flex;
            gap: 10px;
        }
        
        .form-control, .form-select {
            padding: 10px 15px;
            border-radius: 8px;
            border: 1px solid var(--border-color);
        }
        
        .alert {
            border-radius: 8px;
            padding: 15px;
        }
        
        .action-btns {
            display: flex;
            gap: 5px;
        }
        
        .action-btn {
            padding: 5px 10px;
            min-width: 80px;
            border-radius: 5px;
            font-size: 14px;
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
            
            .search-filter {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <div class="p-3">
            <h4 class="text-center mb-4"><i class="fas fa-user-shield me-2"></i>Admin Dashboard</h4>
           <ul class="nav flex-column">
    <li class="nav-item" onclick="showSection('dashboard')">
        <i class="fas fa-tachometer-alt me-2"></i> Dashboard
    </li>
    <li class="nav-item" onclick="showSection('users')">
        <i class="fas fa-users me-2"></i> Manage Users
    </li>
    <li class="nav-item" onclick="showSection('pending')">
        <i class="fas fa-hourglass-half me-2"></i> Pending Requests
    </li>
            
                <li class="nav-item" onclick="showSection('medicines')">
                    <i class="fas fa-pills me-2"></i> Medicines
                </li>
                <li class="nav-item" onclick="showSection('donations')">
                    <i class="fas fa-hand-holding-medical me-2"></i> Donations
                </li>
                <li class="nav-item" onclick="showSection('balances')">
                    <i class="fas fa-wallet me-2"></i> Balances
                </li>
                <li class="nav-item" onclick="window.location.href='home2.php'">
                    <i class="fas fa-sign-out-alt me-2"></i> Logout
                </li>
            </ul>
        </div>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Header -->
        <div class="header">
            <h4><i class="fas fa-tachometer-alt me-2"></i> Admin Dashboard</h4>
            <div class="user-profile">
                <div class="user-avatar"><?= substr($adminName, 0, 1) ?></div>
                <div>
                    <div class="user-name"><?= htmlspecialchars($adminName) ?></div>
                    <div class="user-role">Administrator</div>
                </div>
            </div>
        </div>

        <!-- Messages -->
        <?php if (isset($_SESSION['message'])): ?>
            <div class="alert alert-<?= strpos($_SESSION['message'], '✅') !== false ? 'success' : 'danger' ?> mb-4">
                <?= htmlspecialchars($_SESSION['message']) ?>
            </div>
            <?php unset($_SESSION['message']); ?>
        <?php endif; ?>

        <!-- Dashboard Section -->
        <div id="dashboard-section" class="section">
            <div class="card">
                <h5 class="card-title"><i class="fas fa-chart-line me-2"></i>  Overview</h5>
                <div class="row mt-4">
                    <div class="col-md-4 mb-4">
                        <div class="card bg-primary text-white">
                            <div class="card-body">
                                <h6 class="card-subtitle mb-2">Total Users</h6>
                                <h3 class="card-title"><?= count($allUsers) ?></h3>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4 mb-4">
                        <div class="card bg-success text-white">
                            <div class="card-body">
                                <h6 class="card-subtitle mb-2">Available Medicines</h6>
                                <h3 class="card-title"><?= count($medicines) ?></h3>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4 mb-4">
                        <div class="card bg-warning text-white">
                            <div class="card-body">
                                <h6 class="card-subtitle mb-2">Pending Requests</h6>
                                <h3 class="card-title"><?= count($pendingPharmacists) ?></h3>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Users Section -->
        <div id="users-section" class="section" style="display: none;">
            <div class="card">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h5 class="card-title mb-0"><i class="fas fa-users me-2"></i> Manage Users</h5>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addUserModal">
                        <i class="fas fa-user-plus me-2"></i> Add User
                    </button>
                </div>
                
                <div class="search-filter">
                    <input type="text" id="userSearch" class="form-control" placeholder="Search users...">
                    <select id="userRoleFilter" class="form-select">
                        <option value="">All Roles</option>
                        <?php foreach ($roles as $role): ?>
                            <option value="<?= $role ?>"><?= ucfirst($role) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="table-responsive">
                    <table class="med-table">
                       <!-- In the users-section div, update the table header -->
<thead>
    <tr>
        <th>ID</th>
        <th>Username</th>
        <th>Email</th>
        <th>Phone</th>
        <th>Location</th> <!-- New column -->
        <th>Role</th>
        <th>Status</th>
        <th>Actions</th>
    </tr>
</thead>

<!-- Update the table body to include location -->
<tbody>
    <?php foreach ($allUsers as $user): ?>
    <tr>
        <td><?= $user['user_id'] ?></td>
        <td><?= htmlspecialchars($user['username']) ?></td>
        <td><?= htmlspecialchars($user['email']) ?></td>
        <td><?= htmlspecialchars($user['phone']) ?></td>
        <td><?= htmlspecialchars($user['location'] ?: 'N/A') ?></td> <!-- New column -->
        <td><?= ucfirst($user['role']) ?></td>
        <td>
            <span class="badge bg-<?= $user['status'] === 'approved' ? 'success' : 'warning' ?>">
                <?= ucfirst($user['status']) ?>
            </span>
        </td>
        <td>
            <div class="action-btns">
                <a href="?delete_user=<?= $user['user_id'] ?>" 
                   class="btn btn-danger btn-sm action-btn"
                   onclick="return confirm('Are you sure you want to delete this user?')">
                    <i class="fas fa-trash"></i> Delete
                </a>
            </div>
        </td>
    </tr>
    <?php endforeach; ?>
</tbody>
</table>
                </div>
            </div>
        </div>

        <!-- Pending Requests Section -->
        <div id="pending-section" class="section" style="display: none;">
            <div class="card">
                <h5 class="card-title"><i class="fas fa-hourglass-half me-2"></i> Pending Pharmacist Requests</h5>
                
                <?php if (count($pendingPharmacists) > 0): ?>
                <div class="table-responsive">
                    <table class="med-table">
                      <thead>
    <tr>
        <th>ID</th>
        <th>Username</th>
        <th>Email</th>
        <th>Phone</th>
        <th>Location</th> <!-- New column -->
        <th>Actions</th>
    </tr>
</thead>

<!-- Update the table body to include location -->
<tbody>
    <?php foreach ($pendingPharmacists as $pharmacist): ?>
    <tr>
        <td><?= $pharmacist['user_id'] ?></td>
        <td><?= htmlspecialchars($pharmacist['username']) ?></td>
        <td><?= htmlspecialchars($pharmacist['email']) ?></td>
        <td><?= htmlspecialchars($pharmacist['phone']) ?></td>
        <td><?= htmlspecialchars($pharmacist['location'] ?: 'N/A') ?></td> <!-- New column -->
        <td>
            <div class="action-btns">
                <form method="POST" style="display: inline;">
                    <input type="hidden" name="approve_id" value="<?= $pharmacist['user_id'] ?>">
                    <button type="submit" name="approve_btn" class="btn btn-success btn-sm action-btn">
                        <i class="fas fa-check"></i> Approve
                    </button>
                </form>
                <form method="POST" style="display: inline;">
                    <input type="hidden" name="reject_id" value="<?= $pharmacist['user_id'] ?>">
                    <button type="submit" name="reject_btn" class="btn btn-danger btn-sm action-btn">
                        <i class="fas fa-times"></i> Reject
                    </button>
                </form>
            </div>
        </td>
    </tr>
    <?php endforeach; ?>
</tbody>
                    </table>
                </div>
                <?php else: ?>
                <div class="alert alert-info">
                    <i class="fas fa-info-circle me-2"></i> No pending pharmacist requests.
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Medicines Section -->
        <div id="medicines-section" class="section" style="display: none;">
            <div class="card">
                <h5 class="card-title"><i class="fas fa-pills me-2"></i> Available Medicines</h5>
                
                <?php if (count($medicines) > 0): ?>
                <div class="table-responsive">
                    <table class="med-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Name</th>
                                <th>Brand</th>
                                <th>Expiry Date</th>
                                <th>Quantity</th>
                                <th>Pharmacist</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($medicines as $medicine): ?>
                            <tr>
                                <td><?= $medicine['medicine_id'] ?></td>
                                <td><?= htmlspecialchars($medicine['name']) ?></td>
                                <td><?= htmlspecialchars($medicine['brand'] ?: 'N/A') ?></td>
                                <td><?= date('M d, Y', strtotime($medicine['expiration_date'])) ?></td>
                                <td><?= $medicine['quantity'] ?></td>
                                <td><?= htmlspecialchars($medicine['username']) ?></td>
                                <td>
                                    <div class="action-btns">
                                        <a href="#" class="btn btn-danger btn-sm action-btn"
                                           onclick="confirmDelete('medicine', <?= $medicine['medicine_id'] ?>)">
                                            <i class="fas fa-trash"></i> Delete
                                        </a>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <div class="alert alert-info">
                    <i class="fas fa-info-circle me-2"></i> No medicines available in the system.
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Donations Section -->
        <div id="donations-section" class="section" style="display: none;">
            <div class="card">
                <h5 class="card-title"><i class="fas fa-hand-holding-medical me-2"></i> Posted Donations</h5>
                
                <?php if (count($donations) > 0): ?>
                <div class="table-responsive">
                    <table class="med-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Medicine</th>
                                <th>Brand</th>
                                <th>Quantity</th>
                                <th>Pharmacist</th>
                                <th>Posted At</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($donations as $donation): ?>
                            <tr>
                                <td><?= $donation['donation_id'] ?></td>
                                <td><?= htmlspecialchars($donation['medicine_name']) ?></td>
                                <td><?= htmlspecialchars($donation['brand'] ?: 'N/A') ?></td>
                                <td><?= $donation['quantity'] ?></td>
                                <td><?= htmlspecialchars($donation['username']) ?></td>
                                <td><?= date('M d, Y H:i', strtotime($donation['posted_at'])) ?></td>
                                <td>
                                    <div class="action-btns">
                                        <form method="POST" style="display: inline;">
                                            <input type="hidden" name="delete_posted_donation_id" value="<?= $donation['donation_id'] ?>">
                                            <button type="submit" name="delete_posted_donation_btn" class="btn btn-danger btn-sm action-btn">
                                                <i class="fas fa-trash"></i> Delete
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <div class="alert alert-info">
                    <i class="fas fa-info-circle me-2"></i> No donations posted yet.
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Balances Section -->
        <div id="balances-section" class="section" style="display: none;">
            <div class="card">
                <h5 class="card-title"><i class="fas fa-wallet me-2"></i> Pharmacist Balances</h5>
                
                <div class="search-filter">
                    <input type="text" id="balanceSearch" class="form-control" placeholder="Search pharmacists...">
                </div>
                
                <?php if (count($balances) > 0): ?>
                <div class="table-responsive">
                    <table class="med-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Username</th>
                                <th>Balance (USD)</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($balances as $balance): ?>
                            <tr>
                                <td><?= $balance['user_id'] ?></td>
                                <td><?= htmlspecialchars($balance['username']) ?></td>
                                <td>$<?= number_format($balance['balance'], 2) ?></td>
                                <td>
                                    <button class="btn btn-primary btn-sm action-btn" 
                                            onclick="viewDonations(<?= $balance['user_id'] ?>, '<?= htmlspecialchars($balance['username']) ?>')">
                                        <i class="fas fa-list"></i> View Donations
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <div class="alert alert-info">
                    <i class="fas fa-info-circle me-2"></i> No balance records found.
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

   <!-- Add User Modal -->
<div class="modal fade" id="addUserModal" tabindex="-1" aria-labelledby="addUserModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="addUserModalLabel"><i class="fas fa-user-plus me-2"></i> Add New User</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="role" class="form-label">Role</label>
                        <select class="form-select" id="role" name="role" required>
                            <?php foreach ($roles as $role): ?>
                                <option value="<?= $role ?>"><?= ucfirst($role) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="username" class="form-label">Username</label>
                        <input type="text" class="form-control" id="username" name="username" required>
                    </div>
                    <div class="mb-3">
                        <label for="email" class="form-label">Email</label>
                        <input type="email" class="form-control" id="email" name="email" required>
                    </div>
                    <div class="mb-3">
                        <label for="phone" class="form-label">Phone</label>
                        <input type="text" class="form-control" id="phone" name="phone" required>
                    </div>
                    <!-- Add this new location field -->
                    <div class="mb-3">
                        <label for="location" class="form-label">Location</label>
                        <input type="text" class="form-control" id="location" name="location">
                    </div>
                    <div class="mb-3">
                        <label for="password" class="form-label">Password</label>
                        <input type="password" class="form-control" id="password" name="password" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" name="add_user" class="btn btn-primary">Add User</button>
                </div>
            </form>
        </div>
    </div>
</div>

    <!-- View Donations Modal -->
    <div class="modal fade" id="viewDonationsModal" tabindex="-1" aria-labelledby="viewDonationsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="viewDonationsModalLabel"><i class="fas fa-list me-2"></i> Donations by <span id="pharmacistName"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="table-responsive">
                        <table class="med-table">
                            <thead>
                                <tr>
                                    <th>Amount (USD)</th>
                                    <th>Donated By</th>
                                    <th>Date</th>
                                </tr>
                            </thead>
                            <tbody id="donationsList">
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
      
// Show/hide sections
function showSection(section) {
    console.log(`Showing section: ${section}`); // Debugging
    
    // Hide all sections first
    document.querySelectorAll('.section').forEach(el => {
        el.style.display = 'none';
    });
    
    // Show the requested section
    const targetSection = document.getElementById(`${section}-section`);
    if (targetSection) {
        targetSection.style.display = 'block';
    } else {
        console.error(`Section not found: ${section}-section`);
    }
    
    // Update active nav item
    document.querySelectorAll('.nav-item').forEach(el => {
        el.classList.remove('active');
    });
    
    // Activate the clicked nav item
    event.currentTarget.classList.add('active');
}

// Initialize the dashboard section as active on page load
document.addEventListener('DOMContentLoaded', function() {
    // First hide all sections
    document.querySelectorAll('.section').forEach(el => {
        el.style.display = 'none';
    });
    
    // Then show only the dashboard
    const dashboardSection = document.getElementById('dashboard-section');
    if (dashboardSection) {
        dashboardSection.style.display = 'block';
    }
    
    // Set dashboard nav item as active
    const navItems = document.querySelectorAll('.nav-item');
    navItems.forEach(item => {
        if (item.getAttribute('onclick') && item.getAttribute('onclick').includes("showSection('dashboard')")) {
            item.classList.add('active');
        }
    });
});
// Initialize the dashboard section as active on page load
document.addEventListener('DOMContentLoaded', function() {
    // First hide all sections
    document.querySelectorAll('.section').forEach(el => {
        el.style.display = 'none';
    });
    
    // Then show only the dashboard
    document.getElementById('dashboard-section').style.display = 'block';
    
    // Set dashboard nav item as active
    document.querySelector('.nav-item[onclick*="dashboard"]').classList.add('active');
});
        
        // Filter users table
      document.getElementById('userSearch').addEventListener('input', function() {
    const searchTerm = this.value.toLowerCase();
    const roleFilter = document.getElementById('userRoleFilter').value.toLowerCase();
    
    document.querySelectorAll('#users-section tbody tr').forEach(row => {
        const username = row.cells[1].textContent.toLowerCase();
        const email = row.cells[2].textContent.toLowerCase();
        const location = row.cells[4].textContent.toLowerCase(); // New search field
        const role = row.cells[5].textContent.toLowerCase(); // Updated index due to new column
        
        const matchesSearch = username.includes(searchTerm) || 
                             email.includes(searchTerm) || 
                             location.includes(searchTerm);
        const matchesRole = roleFilter === '' || role === roleFilter;
        
        row.style.display = (matchesSearch && matchesRole) ? '' : 'none';
    });
});
        
        document.getElementById('userRoleFilter').addEventListener('change', function() {
            document.getElementById('userSearch').dispatchEvent(new Event('input'));
        });
        
        // Filter balances table
        document.getElementById('balanceSearch').addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase();
            
            document.querySelectorAll('#balances-section tbody tr').forEach(row => {
                const username = row.cells[1].textContent.toLowerCase();
                const id = row.cells[0].textContent.toLowerCase();
                
                row.style.display = (username.includes(searchTerm) || id.includes(searchTerm)) ? '' : 'none';
            });
        });
        
        // View donations for a pharmacist
        function viewDonations(pharmacistId, pharmacistName) {
            document.getElementById('pharmacistName').textContent = pharmacistName;
            
            // In a real application, you would fetch this data via AJAX
            // For this example, we'll use the PHP data we already have
            const donations = <?= json_encode($moneyDonations) ?>;
            const pharmacistDonations = donations.filter(d => d.pharmacist_id == pharmacistId);
            
            const donationsList = document.getElementById('donationsList');
            donationsList.innerHTML = '';
            
            if (pharmacistDonations.length > 0) {
                pharmacistDonations.forEach(donation => {
                    const row = document.createElement('tr');
                    row.innerHTML = `
                        <td>$${parseFloat(donation.amount).toFixed(2)}</td>
                        <td>${donation.donated_by_email}</td>
                        <td>${new Date(donation.timestamp).toLocaleString()}</td>
                    `;
                    donationsList.appendChild(row);
                });
            } else {
                donationsList.innerHTML = '<tr><td colspan="3" class="text-center">No donations found</td></tr>';
            }
            
            // Show the modal
            const modal = new bootstrap.Modal(document.getElementById('viewDonationsModal'));
            modal.show();
        }
        
        // Confirm delete function
        function confirmDelete(type, id) {
            if (confirm(`Are you sure you want to delete this ${type}?`)) {
                // In a real application, you would make an AJAX request or redirect
                // For this example, we'll just show an alert
                alert(`Delete functionality for ${type} ID ${id} would be implemented here`);
                // window.location.href = `?delete_${type}=${id}`;
            }
        }
        
       
      // Initialize the dashboard section as active on page load
document.addEventListener('DOMContentLoaded', function() {
    // First hide all sections
    document.querySelectorAll('.section').forEach(el => {
        el.style.display = 'none';
    });
    
    // Then show only the dashboard
    const dashboardSection = document.getElementById('dashboard-section');
    if (dashboardSection) {
        dashboardSection.style.display = 'block';
    }
    
    // Set dashboard nav item as active
    const dashboardNavItem = document.querySelector('.nav-item[onclick*="dashboard"]');
    if (dashboardNavItem) {
        dashboardNavItem.classList.add('active');
    }
});
    </script>
</body>
</html>