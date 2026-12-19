<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ONYXPLAY | Next-Gen Gaming Gear & Console Rentals</title>
    <link rel="icon" type="image/png" href="img/favicon.png">
    <link rel="stylesheet" href="style.css">
</head>
<body>
<!-- Top Laser Highlight Line -->
<div class="top-laser-highlight"></div>
<header>
    <div>
        <a href="index.php" class="brand-link">
            <span class="brand-text"><span class="brand-onyx">ONYX</span><span class="brand-play">PLAY</span></span>
        </a>
        <a href="catalog.php">Catalog</a>
        <a href="faq.php">FAQ</a>
    </div>
    <div>
        <?php if(isset($_SESSION['user_id'])): ?>
            <?php if($_SESSION['role'] === 'admin'): ?>
                <a href="admin_dashboard.php">Admin Dashboard</a>
                <a href="admin_gadgets.php">Manage Gadgets</a>
                <a href="admin_hardware.php">Manage Hardware</a>
                <a href="admin_users.php">View Users</a>
            <?php else: ?>
                <a href="cart.php">Cart</a>
                <a href="customer_dashboard.php">My Bookings</a>
            <?php endif; ?>
            <a href="logout.php">Logout (<?php echo htmlspecialchars($_SESSION['name'] ?? 'User'); ?>)</a>
        <?php else: ?>
            <a href="login.php">Login</a>
            <a href="register.php">Register</a>
        <?php endif; ?>
        <button class="theme-switch" onclick="toggleTheme()">🌗 Theme</button>
    </div>
</header>
<script>
    const currentTheme = localStorage.getItem('theme') || 'dark';
    document.documentElement.setAttribute('data-theme', currentTheme);
    function toggleTheme() {
        let current = document.documentElement.getAttribute('data-theme') || 'dark';
        let targetTheme = current === 'dark' ? 'light' : 'dark';
        document.documentElement.setAttribute('data-theme', targetTheme);
        localStorage.setItem('theme', targetTheme);
    }
</script>
<div class="container">
