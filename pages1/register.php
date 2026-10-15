<?php
ini_set('display_errors', 1);
session_start();

// Include database connection
include('db.php');

// Check if the database is connected
if (!$conn) { 
    die("Database connection failed: " . mysqli_connect_error());
}

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Get form data & sanitize
    $username = trim($_POST['username']);
    $email = trim($_POST['email']);
    $password = trim($_POST['password']);
    $phone = trim($_POST['phone']);
    $role = trim($_POST['role']);
    $location = isset($_POST['location']) ? trim($_POST['location']) : null; // New location field

    // Validate phone number (exactly 7 digits)
    if (!preg_match('/^\d{8}$/', $phone)) {
        $error_message = "Phone number must be exactly 8 digits.";
    } 
    // Validate role
    else {
        $allowed_roles = ['user', 'pharmacist'];
        if (!in_array($role, $allowed_roles)) {
            die("Invalid role selected.");
        }

        // Hash password
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);

        // Set status based on role
        $status = ($role === 'pharmacist') ? 'pending' : 'approved';

        // Check if email or phone exists
        $check_stmt = $conn->prepare("SELECT user_id FROM users WHERE email = ? OR phone = ?");
        $check_stmt->bind_param("ss", $email, $phone);
        $check_stmt->execute();
        $check_stmt->store_result();

        if ($check_stmt->num_rows > 0) {
            $error_message = "Error: Email or phone number already registered!";
        } else {
            // Insert new user with location
            $stmt = $conn->prepare("INSERT INTO users (username, email, password, phone, role, status, location) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("sssssss", $username, $email, $hashed_password, $phone, $role, $status, $location);

            if ($stmt->execute()) {
                if ($role === 'pharmacist') {
                    $_SESSION['show_pharmacist_message'] = true;
                    header("Location: register.php?pharmacist_pending=true");
                    exit();
                } else {
                    header("Location: login.php?registered=true");
                    exit();
                }
            } else {
                $error_message = "Error: " . $stmt->error;
            }
            $stmt->close();
        }
        $check_stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register | Medicine Donation Platform</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-blue: #4da6ff;
            --secondary-blue: #3399ff;
            --light-color: #f8f9fc;
            --dark-color: #5a5c69;
        }
        
        body {
            background: url('../images/istockphoto-911633218-612x612.jpg') no-repeat center center fixed;
            background-size: cover;
            font-family: 'Nunito', sans-serif;
            margin: 0;
            padding: 0;
            color: #333;
            min-height: 100vh;
            position: relative;
        }
        
        body::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(255, 255, 255, 0.85);
            z-index: -1;
        }
        
        .navbar {
            background-color: var(--primary-blue);
            padding: 1rem 2rem;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .navbar-brand {
            font-weight: 700;
            font-size: 1.5rem;
            color: white !important;
        }
        
        .nav-link {
            color: white !important;
            font-weight: 500;
            margin-left: 1rem;
            transition: all 0.3s;
        }
        
        .nav-link:hover {
            transform: translateY(-2px);
            text-shadow: 0 2px 4px rgba(0,0,0,0.2);
        }
        
        .register-container {
            max-width: 500px;
            margin: 3rem auto;
            padding: 2.5rem;
            background-color: white;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.15);
            animation: slideUp 0.6s ease-out;
        }
        
        @keyframes slideUp {
            from { opacity: 0; transform: translateY(30px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .register-header {
            text-align: center;
            margin-bottom: 2rem;
        }
        
        .register-header i {
            font-size: 3.5rem;
            background: linear-gradient(135deg, var(--primary-blue), #2e86de);
            -webkit-background-clip: text;
            background-clip: text;
            -webkit-text-fill-color: transparent;
            margin-bottom: 1rem;
        }
        
        .register-header h2 {
            color: var(--primary-blue);
            font-weight: 700;
            font-size: 2rem;
            margin-bottom: 0.5rem;
        }
        
        .register-header p {
            color: #666;
            font-size: 0.95rem;
        }
        
        .form-control, .form-select {
            padding: 0.8rem 1.2rem;
            border-radius: 8px;
            margin-bottom: 1.2rem;
            border: 1px solid #ddd;
            transition: all 0.3s;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 0.25rem rgba(77, 166, 255, 0.25);
            transform: translateY(-2px);
        }
        
        .btn-register {
            background: linear-gradient(135deg, var(--primary-blue), var(--secondary-blue));
            border: none;
            padding: 0.9rem;
            font-weight: 600;
            width: 100%;
            border-radius: 8px;
            color: white;
            font-size: 1.1rem;
            transition: all 0.3s;
            box-shadow: 0 4px 15px rgba(77, 166, 255, 0.3);
        }
        
        .btn-register:hover {
            transform: translateY(-3px);
            box-shadow: 0 6px 20px rgba(77, 166, 255, 0.4);
        }
        
        .register-footer {
            text-align: center;
            margin-top: 1.5rem;
            padding-top: 1.5rem;
            border-top: 1px solid #eee;
            font-size: 0.95rem;
        }
        
        .register-footer a {
            color: var(--primary-blue);
            font-weight: 600;
            text-decoration: none;
            transition: all 0.3s;
        }
        
        .register-footer a:hover {
            color: var(--secondary-blue);
            text-decoration: underline;
        }
        
        .alert-danger {
            border-radius: 8px;
            padding: 1rem;
            background-color: #ffebee;
            color: #c62828;
            border: none;
            box-shadow: 0 2px 10px rgba(198, 40, 40, 0.1);
        }
        
        .input-group-text {
            background-color: var(--primary-blue);
            color: white;
            border: none;
        }
        
        @media (max-width: 768px) {
            .register-container {
                margin: 1.5rem;
                padding: 1.8rem;
            }
            
            .register-header h2 {
                font-size: 1.8rem;
            }
        }
        
        /* Modal styles */
        .modal-content {
            border-radius: 15px;
        }
        
        .modal-header {
            background: linear-gradient(135deg, var(--primary-blue), var(--secondary-blue));
            color: white;
            border-bottom: none;
            border-radius: 15px 15px 0 0;
        }
        
        .modal-body {
            padding: 2rem;
            text-align: center;
        }
        
        .modal-body i {
            font-size: 3rem;
            background: linear-gradient(135deg, var(--primary-blue), var(--secondary-blue));
            -webkit-background-clip: text;
            background-clip: text;
            -webkit-text-fill-color: transparent;
            margin-bottom: 1rem;
        }
        
        .modal-footer {
            border-top: none;
            justify-content: center;
            padding-bottom: 2rem;
        }
        
        .modal-backdrop {
            opacity: 0.5;
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container-fluid">
            <a class="navbar-brand" href="home2.php"><i class="fas fa-pills me-2"></i>MedShare</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="home2.php"><i class="fas fa-home me-1"></i> Home</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="login.php"><i class="fas fa-sign-in-alt me-1"></i> Login</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container">
        <div class="register-container">
            <div class="register-header">
                <i class="fas fa-user-plus"></i>
                <h2>Create Your Account</h2>
                <p>Join our medicine donation platform</p>
            </div>
            
            <?php if (isset($error_message)): ?>
                <div class="alert alert-danger mb-4">
                    <i class="fas fa-exclamation-circle me-2"></i> <?php echo $error_message; ?>
                </div>
            <?php endif; ?>
            
            <form method="POST">
                <div class="mb-3">
                    <label for="username" class="form-label">Username</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-user"></i></span>
                        <input type="text" class="form-control" id="username" name="username" placeholder="Enter your username" required>
                    </div>
                </div>
                
                <div class="mb-3">
                    <label for="email" class="form-label">Email Address</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-envelope"></i></span>
                        <input type="email" class="form-control" id="email" name="email" placeholder="Enter your email" required>
                    </div>
                </div>
                
                <div class="mb-3">
                    <label for="password" class="form-label">Password</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-lock"></i></span>
                        <input type="password" class="form-control" id="password" name="password" placeholder="Create a password" required>
                    </div>
                </div>
                
                <div class="mb-3">
                    <label for="phone" class="form-label">Phone Number (7 digits)</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-phone"></i></span>
                        <input type="text" class="form-control" id="phone" name="phone" placeholder="1234567" pattern="\d{8}" title="Please enter exactly 8 digits" required>
                    </div>
                    <small class="text-muted">Enter exactly 7 digits (no spaces or dashes)</small>
                </div>
                <!-- Add this new location field -->
                <div class="mb-3">
                    <label for="location" class="form-label">Location (Optional)</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-map-marker-alt"></i></span>
                        <input type="text" class="form-control" id="location" name="location" placeholder="Enter your location (city or address)">
                    </div>
                </div>
                
                <div class="mb-4">
                    <label for="role" class="form-label">Account Type</label>
                    <select class="form-select" id="role" name="role" required>
                        <option value="user">User (Donor + Seeker)</option>
                        <option value="pharmacist">Pharmacist</option>
                    </select>
                </div>
                
                <div class="d-grid mb-3">
                    <button type="submit" class="btn btn-register">
                        <i class="fas fa-user-plus me-2"></i> Register
                    </button>
                </div>
            </form>
            
            <div class="register-footer">
                <p class="mb-0">Already have an account? <a href="login.php">Login here</a></p>
            </div>
        </div>
    </div>

    <?php if (isset($_GET['pharmacist_pending']) || (isset($_SESSION['show_pharmacist_message']) && $_SESSION['show_pharmacist_message'])): ?>
    <div class="modal fade show" id="pharmacistModal" tabindex="-1" style="display: block; padding-right: 16px;" aria-modal="true" role="dialog">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-clock me-2"></i> Account Pending</h5>
                </div>
                <div class="modal-body">
                    <i class="fas fa-hourglass-half"></i>
                    <p>Your pharmacist account is pending approval. You will receive an email when your account is approved by the admin.</p>
                    <p>You won't be able to login until your account is approved.</p>
                </div>
                <div class="modal-footer">
                    <a href="login.php" class="btn btn-register">OK</a>
                </div>
            </div>
        </div>
    </div>
    <div class="modal-backdrop fade show"></div>
    <?php 
        unset($_SESSION['show_pharmacist_message']);
    endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>