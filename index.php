<?php
// Anti-enumeration security check
require_once 'security_check.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

// Define base path
define('BASE_PATH', __DIR__);

$db = getDB();
// Load officers dynamically (role=officer)
$officers = [];
try {
    $stmt = $db->prepare("SELECT mp.first_name, mp.last_name, mp.profile_picture, mp.officer_title FROM users u LEFT JOIN member_profiles mp ON u.id = mp.user_id WHERE u.role = 'officer' ORDER BY COALESCE(mp.officer_order, 999), mp.last_name, mp.first_name");
    $stmt->execute();
    $officers = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RSM Membership System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        
        body {
            background: linear-gradient(135deg, #232323 0%, #444 100%);
            color: #fff;
            min-height: 100vh;
            font-family: 'Poppins', sans-serif;
        }
        .navbar {
            background: #232323;
            border-bottom: 3px solid #FFD600;
        }
        .navbar-brand, .navbar-nav .nav-link {
            color: #FFD600 !important;
            font-weight: 600;
            letter-spacing: 1px;
        }
        .navbar-toggler {
            border-color: #FFD600;
        }
        .navbar-toggler-icon {
            background-image: url("data:image/svg+xml;charset=utf8,%3Csvg viewBox='0 0 30 30' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath stroke='rgb(245, 244, 241)' stroke-width='2' stroke-linecap='round' stroke-miterlimit='10' d='M4 7h22M4 15h22M4 23h22'/%3E%3C/svg%3E");
        }
        .btn-login {
            background: #FFD600;
            color: #232323;
            font-weight: 700;
            border-radius: 8px;
            padding: 6px 18px;
            border: none;
            transition: background 0.2s;
        }
        .btn-login:hover, .btn-login:focus {
            background: #ffe066;
            color: #232323;
        }
        .section {
            padding: 60px 0 40px 0;
        }
        .section-title {
            color: #FFD600;
            font-weight: 700;
            margin-bottom: 24px;
            letter-spacing: 1px;
        }
        .logo-img {
            width: 160px;
            height: 160px;
            object-fit: contain;
            border-radius: 50%;
            background: #fff;
            box-shadow: 0 4px 16px 0 rgba(0,0,0,0.15);
            margin-bottom: 18px;
        }
        .officer-card {
            background: #232323;
            border: 1px solid #FFD600;
            border-radius: 12px;
            margin-bottom: 18px;
            padding: 12px 14px;
            color: #FFD600;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .officer-card img { width: 52px; height: 52px; border-radius: 50%; object-fit: cover; border: 1px solid #FFD600; }
        .officer-meta { display:flex; flex-direction:column; }
        .officer-card .position {
            color: #fff;
            font-size: 0.98em;
            font-weight: 400;
        }
        .mission-vision {
            background: #181818;
            border-radius: 12px;
            padding: 18px 18px 10px 18px;
            margin-bottom: 24px;
            border-left: 5px solid #FFD600;
        }
        html {
            scroll-behavior: smooth;
        }
        @media (max-width: 600px) {
            .section {
                padding: 36px 0 24px 0;
            }
            .logo-img {
                width: 80px;
                height: 80px;
            }
            .officer-card {
                padding: 10px 10px;
            }
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg sticky-top">
        <div class="container">
            <a class="navbar-brand" href="#home">CSU-RSM</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavbar" aria-controls="mainNavbar" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="mainNavbar">
                <ul class="navbar-nav ms-auto mb-2 mb-lg-0">
                    <li class="nav-item"><a class="nav-link" href="#home">Home</a></li>
                    <li class="nav-item"><a class="nav-link" href="#about">About Us</a></li>
                    <li class="nav-item d-lg-none"><a class="nav-link" href="login.php"><i class="fas fa-sign-in-alt"></i> Login</a></li>
                </ul>
                <a href="login.php" class="btn btn-login ms-lg-3 d-none d-lg-inline"><i class="fas fa-sign-in-alt"></i> Login</a>
            </div>
        </div>
    </nav>

    <!-- Home Section -->
    <section id="home" class="section text-center">
        <div class="container">
            <img src="icon/rsmlogo.png" alt="RSM Logo" class="logo-img mb-6">
            <h1 class="section-title">Rocas Solidas de Matematicas</h1>
            <p class="lead" style="color:#fff;max-width:600px;margin:0 auto;">
                Welcome to the RSM Membership System! We are a community dedicated to fostering mathematical excellence, collaboration, and leadership among students. Join us to be part of a vibrant organization that values growth, integrity, and teamwork.
            </p>
        </div>
    </section>

    <!-- About Us Section -->
    <section id="about" class="section">
        <div class="container">
            <h2 class="section-title text-center mb-4">About Us</h2>
            <div class="row justify-content-center">
                <div class="col-md-6">
                    <div class="mission-vision mb-4">
                        <h4 class="mb-2" style="color:#FFD600;">Mission</h4>
                        <p class="mb-0" style="color:#fff;">Rocas Solidas De Matematicas endeavors to 
                            develop professional educators that facilitates 
                            flexible and suitable learning in areas of mathematics, science, literature, language, arts, and more.</p>
                    </div>
                    <div class="mission-vision">
                        <h4 class="mb-2" style="color:#FFD600;">Vision</h4>
                        <p class="mb-0" style="color:#fff;">The organization envisions to create an environment that promotes confidence, 
                            open-mindedness, and unbending passion towards mathematics and mathematics education among its members.</p>
                    </div>
                </div>
                <div class="col-md-6">
                    <h4 class="mb-3" style="color:#FFD600;">Officers</h4>
                    <?php if (empty($officers)): ?>
                        <p class="text-light">No officers to display.</p>
                    <?php else: ?>
                        <?php foreach ($officers as $officer): ?>
                            <?php 
                                $pic = $officer['profile_picture'] ?? '';
                                if ($pic && strpos($pic, 'uploads/profile_pictures/') !== 0 && strpos($pic, 'assets/img/') !== 0) {
                                    $pic = 'uploads/profile_pictures/' . $pic;
                                }
                                if (!$pic) { $pic = 'assets/img/user.png'; }
                            ?>
                            <div class="officer-card mb-2">
                                <img src="<?php echo htmlspecialchars($pic); ?>" alt="Officer">
                                <div class="officer-meta">
                                    <div><?php echo htmlspecialchars(($officer['first_name'] ?? '') . ' ' . ($officer['last_name'] ?? '')); ?></div>
                                    <div class="position"><?php echo htmlspecialchars($officer['officer_title'] ?? ''); ?></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>