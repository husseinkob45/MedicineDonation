<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MedShare - Medicine Donation Platform</title>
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
        
        .hero-section {
            padding: 4rem 2rem;
            text-align: center;
            max-width: 900px;
            margin: 0 auto;
        }
        
        .hero-title {
            font-size: 2.8rem;
            font-weight: 700;
            margin-bottom: 1.5rem;
            color: var(--dark-color);
        }
        
        .hero-subtitle {
            font-size: 1.3rem;
            margin-bottom: 2rem;
            line-height: 1.6;
            color: #555;
        }
        
        .process-steps {
            background-color: white;
            border-radius: 10px;
            padding: 2rem;
            margin: 3rem auto;
            max-width: 900px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .step {
            margin-bottom: 2rem;
            padding: 1.5rem;
            border-left: 4px solid var(--primary-blue);
            background-color: #f8faff;
            transition: transform 0.3s;
        }
        
        .step:hover {
            transform: translateY(-5px);
        }
        
        .step-icon {
            font-size: 2rem;
            color: var(--primary-blue);
            margin-bottom: 1rem;
        }
        
        .btn-hero {
            padding: 0.75rem 2rem;
            border-radius: 50px;
            font-weight: 600;
            font-size: 1.1rem;
            margin: 0.5rem;
            transition: all 0.3s;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        
        .btn-primary {
            background-color: var(--primary-blue);
            border-color: var(--primary-blue);
        }
        
        .btn-primary:hover {
            background-color: var(--secondary-blue);
            border-color: var(--secondary-blue);
            transform: translateY(-2px);
            box-shadow: 0 6px 8px rgba(0,0,0,0.15);
        }
        
        .btn-outline-primary {
            border-color: var(--primary-blue);
            color: var(--primary-blue);
        }
        
        .btn-outline-primary:hover {
            background-color: var(--primary-blue);
            color: white;
        }
        
        .footer {
            background-color: var(--primary-blue);
            color: white;
            padding: 2rem 0;
            text-align: center;
            margin-top: 3rem;
        }
        
        .contact-info {
            margin-top: 1rem;
        }
        
        /* About Us Modal */
        .modal-content {
            border-radius: 15px;
            border: none;
            box-shadow: 0 10px 25px rgba(0,0,0,0.2);
        }
        
        .modal-header {
            background-color: var(--primary-blue);
            color: white;
            border-radius: 15px 15px 0 0 !important;
        }
        
        .close {
            color: white;
            opacity: 1;
            text-shadow: none;
        }
        
        .about-img {
            width: 100%;
            border-radius: 10px;
            margin-bottom: 1rem;
        }
        
        @media (max-width: 768px) {
            .hero-title {
                font-size: 2.2rem;
            }
            
            .hero-subtitle {
                font-size: 1.1rem;
            }
            
            .navbar-nav {
                margin-top: 1rem;
            }
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container-fluid">
            <a class="navbar-brand" href="#"><i class="fas fa-pills me-2"></i>MedShare</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="#how-it-works"><i class="fas fa-question-circle me-1"></i> How It Works</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="#" data-bs-toggle="modal" data-bs-target="#aboutModal"><i class="fas fa-info-circle me-1"></i> About Us</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="register.php"><i class="fas fa-user-plus me-1"></i> Register</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="login.php"><i class="fas fa-sign-in-alt me-1"></i> Login</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Hero Section -->
    <div class="hero-section">
        <h1 class="hero-title">Share Medicine, Save Lives</h1>
        <p class="hero-subtitle">
            A Lebanese initiative connecting medicine donors with patients in need through verified pharmacies.
            Your unused medicines can bring healing while reducing medical waste in our community.
        </p>
        <div>
            <a href="register.php" class="btn btn-hero btn-primary">
                <i class="fas fa-hand-holding-medical me-2"></i> Donate Now
            </a>
            <a href="login.php" class="btn btn-hero btn-outline-primary">
                <i class="fas fa-search me-2"></i> Find Medicine
            </a>
        </div>
    </div>

    <!-- How It Works Section -->
    <div class="container process-steps" id="how-it-works">
        <h2 class="text-center mb-4" style="color: var(--primary-blue);"><i class="fas fa-question-circle me-2"></i>How MedShare Works</h2>
        
        <div class="row">
            <!-- Donor Steps -->
            <div class="col-md-6">
                <h4 class="text-center mb-4"><i class="fas fa-hands-helping me-2"></i>For Donors</h4>
                
                <div class="step">
                    <div class="step-icon"><i class="fas fa-edit"></i></div>
                    <h5>1. Register & List Medicines</h5>
                    <p>Create an account and list medicines you wish to donate with details like expiration date and condition.</p>
                </div>
                
                <div class="step">
                    <div class="step-icon"><i class="fas fa-map-marker-alt"></i></div>
                    <h5>2. Visit Partner Pharmacy</h5>
                    <p>Bring your medicines to one of our verified pharmacies for quality inspection.</p>
                </div>
                
                <div class="step">
                    <div class="step-icon"><i class="fas fa-qrcode"></i></div>
                    <h5>3. QR Code Verification</h5>
                    <p>Pharmacists will verify and generate a unique QR code for each approved medicine.</p>
                </div>
            </div>
            
            <!-- Recipient Steps -->
            <div class="col-md-6">
                <h4 class="text-center mb-4"><i class="fas fa-user-injured me-2"></i>For Patients</h4>
                
                <div class="step">
                    <div class="step-icon"><i class="fas fa-search"></i></div>
                    <h5>1. Search for Medicines</h5>
                    <p>Browse available medicines or submit requests for what you need.</p>
                </div>
                
                <div class="step">
                    <div class="step-icon"><i class="fas fa-file-prescription"></i></div>
                    <h5>2. Submit Prescription</h5>
                    <p>Upload your prescription for verification by our pharmacy partners.</p>
                </div>
                
                <div class="step">
                    <div class="step-icon"><i class="fas fa-truck"></i></div>
                    <h5>3. Receive Medication</h5>
                    <p>Collect your medicine from the nearest partner pharmacy or arrange delivery.</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <footer class="footer">
        <div class="container">
            <h4><i class="fas fa-headset me-2"></i>Need Help? Contact Us</h4>
            <div class="contact-info">
                <p><i class="fas fa-phone me-2"></i> +961 71 330 535</p>
                <p><i class="fas fa-envelope me-2"></i> info@medshare-lb.com</p>
                <p><i class="fas fa-map-marker-alt me-2"></i> Beirut, Lebanon</p>
            </div>
            <p class="mt-3">© 2024 MedShare Lebanon. All rights reserved.</p>
        </div>
    </footer>

    <!-- About Us Modal -->
    <div class="modal fade" id="aboutModal" tabindex="-1" aria-labelledby="aboutModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="aboutModalLabel"><i class="fas fa-info-circle me-2"></i>About MedShare</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6">
                            <img src="https://images.unsplash.com/photo-1576091160550-2173dba999ef?ixlib=rb-1.2.1&auto=format&fit=crop&w=500&q=60" alt="MedShare Team" class="about-img">
                        </div>
                        <div class="col-md-6">
                            <h4>Our Mission</h4>
                            <p>MedShare was created by senior computer engineering students at the Lebanese International University to address the critical issue of medication waste and accessibility in Lebanon.</p>
                            
                            <h4 class="mt-4">The Problem We Solve</h4>
                            <p>In Lebanon's current economic crisis, 70% of the population struggles to afford essential medications while simultaneously, millions of dollars worth of unused medicines are wasted annually. This platform bridges that gap.</p>
                            
                            <h4 class="mt-4">Our Solution</h4>
                            <ul>
                                <li>Secure web platform connecting donors with patients</li>
                                <li>Pharmacy-verified medication quality control</li>
                                <li>QR code tracking for safety and transparency</li>
                                <li>Community-driven approach to healthcare access</li>
                            </ul>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Smooth scrolling for anchor links
        document.querySelectorAll('a[href^="#"]').forEach(anchor => {
            anchor.addEventListener('click', function (e) {
                e.preventDefault();
                document.querySelector(this.getAttribute('href')).scrollIntoView({
                    behavior: 'smooth'
                });
            });
        });
    </script>
</body>
</html>