<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ONYXPLAY | Next-Gen Gaming Gear & Console Rentals</title>
    <link rel="icon" type="image/png" href="img/favicon.png">
    <link rel="stylesheet" href="style.css?v=<?php echo file_exists('style.css') ? filemtime('style.css') : time(); ?>">
</head>
<body>
<!-- Dual-Tone Cyber Top Laser Highlight Line -->
<div class="top-laser-highlight" id="topLaserBar"></div>

<?php
$current_page = basename($_SERVER['PHP_SELF']);
$current_cart_count = isset($_SESSION['cart']) ? count($_SESSION['cart']) : 0;
?>

<!-- Mobile Top Header (shown on tablets/phones) -->
<div class="mobile-topbar">
    <button type="button" class="sidebar-toggle-btn" onclick="toggleSidebar()" aria-label="Open Navigation Menu">
        ☰
    </button>
    <a href="index.php" class="brand-link" title="ONYXPLAY Gaming Rentals - Back to Home" style="padding: 2px 4px;">
        <img src="img/onyxplay-icon.png" alt="ONYXPLAY Logo" class="brand-logo-img" style="height: 34px;">
        <span class="brand-text" style="font-size: 1.35rem;">
            <span class="brand-onyx">ONYX</span><span class="brand-play">PLAY</span>
        </span>
    </a>
    <button type="button" class="theme-switch mobile-theme-btn" onclick="toggleTheme()" title="Toggle Light/Dark Theme">🌗</button>
</div>

<!-- Mobile Backdrop -->
<div class="sidebar-backdrop" id="sidebarBackdrop" onclick="closeSidebar()"></div>

<div class="app-layout">
    <!-- Left Sidebar Navigation -->
    <aside class="left-sidebar" id="leftSidebar">
        <div class="sidebar-header">
            <a href="index.php" class="brand-link" title="ONYXPLAY Gaming Rentals - Back to Home">
                <img src="img/onyxplay-icon.png" alt="ONYXPLAY Logo" class="brand-logo-img">
                <span class="brand-text">
                    <span class="brand-onyx">ONYX</span><span class="brand-play">PLAY</span>
                </span>
            </a>
            <button type="button" class="sidebar-close-btn" onclick="closeSidebar()" aria-label="Close Menu">&times;</button>
        </div>

        <nav class="sidebar-nav" id="leftSidebarNav">
            <div class="sidebar-section-label">Storefront</div>
            <a href="index.php" class="sidebar-link <?php echo ($current_page === 'index.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon">🏠</span>
                <span>Home</span>
            </a>
            <a href="catalog.php" class="sidebar-link <?php echo ($current_page === 'catalog.php' || $current_page === 'gadget_details.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon">🎮</span>
                <span>Catalog</span>
            </a>
            <a href="faq.php" class="sidebar-link <?php echo ($current_page === 'faq.php') ? 'active' : ''; ?>">
                <span class="sidebar-icon">❓</span>
                <span>FAQ</span>
            </a>

            <?php if(isset($_SESSION['user_id'])): ?>
                <?php if($_SESSION['role'] === 'admin'): ?>
                    <div class="sidebar-section-label">Admin Panel</div>
                    <a href="admin_dashboard.php" class="sidebar-link <?php echo ($current_page === 'admin_dashboard.php') ? 'active' : ''; ?>">
                        <span class="sidebar-icon">📊</span>
                        <span>Admin Dashboard</span>
                    </a>
                    <a href="admin_gadgets.php" class="sidebar-link <?php echo ($current_page === 'admin_gadgets.php' || $current_page === 'admin_edit_gadget.php' || $current_page === 'crop.php') ? 'active' : ''; ?>">
                        <span class="sidebar-icon">🕹️</span>
                        <span>Manage Gadgets</span>
                    </a>
                    <a href="admin_hardware.php" class="sidebar-link <?php echo ($current_page === 'admin_hardware.php') ? 'active' : ''; ?>">
                        <span class="sidebar-icon">🔧</span>
                        <span>Manage Hardware</span>
                    </a>
                    <a href="admin_users.php" class="sidebar-link <?php echo ($current_page === 'admin_users.php') ? 'active' : ''; ?>">
                        <span class="sidebar-icon">👥</span>
                        <span>View Users</span>
                    </a>
                <?php else: ?>
                    <div class="sidebar-section-label">My Account</div>
                    <a href="cart.php" id="navCartLink" class="sidebar-link nav-cart-btn <?php echo ($current_page === 'cart.php' || $current_page === 'payment.php') ? 'active' : ''; ?>">
                        <span class="sidebar-icon">🛒</span>
                        <span>Cart</span>
                        <span id="navCartBadge" class="nav-cart-badge" style="<?php echo $current_cart_count > 0 ? '' : 'display:none;'; ?>"><?php echo $current_cart_count; ?></span>
                    </a>
                    <a href="customer_dashboard.php" class="sidebar-link <?php echo ($current_page === 'customer_dashboard.php') ? 'active' : ''; ?>">
                        <span class="sidebar-icon">📦</span>
                        <span>My Bookings</span>
                    </a>
                    <a href="profile.php" class="sidebar-link <?php echo ($current_page === 'profile.php') ? 'active' : ''; ?>">
                        <span class="sidebar-icon">👤</span>
                        <span>My Profile</span>
                    </a>
                <?php endif; ?>
            <?php else: ?>
                <div class="sidebar-section-label">Account</div>
                <a href="cart.php" id="navCartLink" class="sidebar-link nav-cart-btn <?php echo ($current_page === 'cart.php') ? 'active' : ''; ?>">
                    <span class="sidebar-icon">🛒</span>
                    <span>Cart</span>
                    <span id="navCartBadge" class="nav-cart-badge" style="<?php echo $current_cart_count > 0 ? '' : 'display:none;'; ?>"><?php echo $current_cart_count; ?></span>
                </a>
                <a href="login.php" class="sidebar-link <?php echo ($current_page === 'login.php' || $current_page === 'forgot_password.php' || $current_page === 'verify_otp.php') ? 'active' : ''; ?>">
                    <span class="sidebar-icon">🔑</span>
                    <span>Login</span>
                </a>
                <a href="register.php" class="sidebar-link nav-register-btn <?php echo ($current_page === 'register.php') ? 'active' : ''; ?>">
                    <span class="sidebar-icon">✨</span>
                    <span>Register</span>
                </a>
            <?php endif; ?>
        </nav>

        <div class="sidebar-footer" id="leftSidebarFooter">
            <button type="button" class="theme-switch sidebar-theme-btn" onclick="toggleTheme()" title="Toggle Dual-Tone Light/Dark Theme">
                <span>🌗</span> <span>Switch Theme</span>
            </button>
            <?php if(isset($_SESSION['user_id'])): ?>
                <a href="logout.php" data-no-spa="true" class="sidebar-link nav-logout-btn sidebar-logout-btn">
                    <span class="sidebar-icon">🚪</span>
                    <span>Logout (<?php echo htmlspecialchars($_SESSION['name'] ?? 'User'); ?>)</span>
                </a>
            <?php endif; ?>
        </div>
    </aside>

    <script>
        // Initialize theme from local storage - default to esports gaming dark
        const currentTheme = localStorage.getItem('theme') || 'dark';
        document.documentElement.setAttribute('data-theme', currentTheme);

        function toggleTheme() {
            let current = document.documentElement.getAttribute('data-theme') || 'dark';
            let targetTheme = current === 'dark' ? 'light' : 'dark';
            document.documentElement.setAttribute('data-theme', targetTheme);
            localStorage.setItem('theme', targetTheme);
        }

        function toggleSidebar() {
            const sb = document.getElementById('leftSidebar');
            const bd = document.getElementById('sidebarBackdrop');
            if (sb) sb.classList.toggle('open');
            if (bd) bd.classList.toggle('open');
        }

        function closeSidebar() {
            const sb = document.getElementById('leftSidebar');
            const bd = document.getElementById('sidebarBackdrop');
            if (sb) sb.classList.remove('open');
            if (bd) bd.classList.remove('open');
        }

        // Ensure scripts injected during no-reload page navigation still trigger DOMContentLoaded callbacks
        (function() {
            const origAddEventListener = document.addEventListener.bind(document);
            document.addEventListener = function(type, listener, options) {
                if (type === 'DOMContentLoaded' && document.readyState !== 'loading' && typeof listener === 'function') {
                    queueMicrotask(function() {
                        try {
                            listener.call(document, new Event('DOMContentLoaded'));
                        } catch (err) {
                            console.error('SPA DOMContentLoaded handler error:', err);
                        }
                    });
                    return;
                }
                return origAddEventListener(type, listener, options);
            };
        })();

        // Smooth scroll to top if clicking Brand Logo while already on Home
        document.addEventListener('click', function(e) {
            const brandLink = e.target.closest('.brand-link');
            if (brandLink) {
                const isHome = window.location.pathname.endsWith('index.php') || window.location.pathname.endsWith('/gamerental/') || window.location.pathname.endsWith('/');
                if (isHome && !window.location.search) {
                    e.preventDefault();
                    closeSidebar();
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                }
            }
        });
    </script>

    <div class="main-content-wrap" id="spaMainWrap">
        <div class="container" id="spaContainer">
