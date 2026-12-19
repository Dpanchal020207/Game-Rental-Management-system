</div> <!-- End #spaContainer -->

<!-- ========================================================
     Add to Cart Success / Notification Popup Modal
     ======================================================== -->
<div id="cartNotificationModal" style="position: fixed; inset: 0; background: rgba(0,0,0,0.65); backdrop-filter: blur(6px); -webkit-backdrop-filter: blur(6px); z-index: 9999; display: flex; align-items: center; justify-content: center; opacity: 0; pointer-events: none; transition: opacity 0.25s ease;">
    <div id="cartNotificationBox" style="background: var(--container-bg); border: 1px solid var(--border-color); border-radius: 18px; max-width: 440px; width: 90%; padding: 30px 24px; text-align: center; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.5); transform: scale(0.9) translateY(20px); transition: transform 0.25s cubic-bezier(0.34, 1.56, 0.64, 1); position: relative;">
        <!-- Close button -->
        <button type="button" onclick="closeCartPopup()" style="position: absolute; top: 14px; right: 16px; background: none; border: none; font-size: 1.6rem; color: var(--text-muted); cursor: pointer; line-height: 1;" aria-label="Close">&times;</button>
        
        <!-- Status Icon -->
        <div id="cartPopupIconContainer" style="width: 68px; height: 68px; border-radius: 50%; background: rgba(16, 185, 129, 0.15); border: 2px solid #10b981; display: flex; align-items: center; justify-content: center; margin: 0 auto 16px;">
            <span id="cartPopupIcon" style="font-size: 2.2rem; color: #10b981; line-height: 1;">&#10004;</span>
        </div>

        <h3 id="cartPopupTitle" style="font-family: 'Rajdhani', sans-serif; font-size: 1.7rem; margin: 0 0 8px; color: var(--text-color);">Added to Cart!</h3>
        <p id="cartPopupMessage" style="color: var(--text-muted); font-size: 0.96rem; margin: 0 0 24px; line-height: 1.5;">Item added to cart successfully.</p>

        <div style="display: flex; gap: 12px; justify-content: center;">
            <button type="button" onclick="closeCartPopup()" class="btn" style="background: var(--input-bg); color: var(--text-color); border: 1px solid var(--border-color); flex: 1; padding: 12px 14px; font-size: 0.92rem;">
                Continue Browsing
            </button>
            <a href="cart.php" onclick="closeCartPopup()" class="btn" style="flex: 1.2; padding: 12px 14px; text-decoration: none; text-align: center; font-size: 0.92rem;">
                View Cart &rarr;
            </a>
        </div>
    </div>
</div>

<script>
let cartPopupTimer = null;

function showCartSuccessPopup(message, cartCount) {
    const modal = document.getElementById('cartNotificationModal');
    const box = document.getElementById('cartNotificationBox');
    const iconContainer = document.getElementById('cartPopupIconContainer');
    const icon = document.getElementById('cartPopupIcon');
    const title = document.getElementById('cartPopupTitle');
    const msg = document.getElementById('cartPopupMessage');

    iconContainer.style.background = 'rgba(16, 185, 129, 0.15)';
    iconContainer.style.borderColor = '#10b981';
    icon.innerHTML = '&#10004;';
    icon.style.color = '#10b981';
    title.textContent = 'Added to Cart!';
    msg.textContent = message || 'Item added to cart successfully.';

    // Update nav cart badges in sidebar
    const badges = document.querySelectorAll('#navCartBadge');
    badges.forEach(b => {
        b.textContent = cartCount;
        b.style.display = cartCount > 0 ? 'inline-block' : 'none';
    });

    modal.style.opacity = '1';
    modal.style.pointerEvents = 'auto';
    box.style.transform = 'scale(1) translateY(0)';

    clearTimeout(cartPopupTimer);
    cartPopupTimer = setTimeout(closeCartPopup, 4500);
}

function showCartErrorPopup(message) {
    const modal = document.getElementById('cartNotificationModal');
    const box = document.getElementById('cartNotificationBox');
    const iconContainer = document.getElementById('cartPopupIconContainer');
    const icon = document.getElementById('cartPopupIcon');
    const title = document.getElementById('cartPopupTitle');
    const msg = document.getElementById('cartPopupMessage');

    iconContainer.style.background = 'rgba(239, 68, 68, 0.15)';
    iconContainer.style.borderColor = '#ef4444';
    icon.innerHTML = '&#9888;';
    icon.style.color = '#ef4444';
    title.textContent = 'Cannot Add to Cart';
    msg.textContent = message || 'Please check your dates and try again.';

    modal.style.opacity = '1';
    modal.style.pointerEvents = 'auto';
    box.style.transform = 'scale(1) translateY(0)';

    clearTimeout(cartPopupTimer);
    cartPopupTimer = setTimeout(closeCartPopup, 5000);
}

function closeCartPopup() {
    const modal = document.getElementById('cartNotificationModal');
    const box = document.getElementById('cartNotificationBox');
    if (modal && box) {
        modal.style.opacity = '0';
        modal.style.pointerEvents = 'none';
        box.style.transform = 'scale(0.9) translateY(20px)';
    }
}

// Click backdrop to close
document.getElementById('cartNotificationModal')?.addEventListener('click', function(e) {
    if (e.target === this) {
        closeCartPopup();
    }
});

// Escape key to close
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeCartPopup();
        if (typeof closeSidebar === 'function') closeSidebar();
    }
});

// Intercept Add to Cart form submissions across all pages (AJAX without redirect)
document.addEventListener('submit', function(e) {
    const form = e.target;
    if (form && form.getAttribute('action') && form.getAttribute('action').includes('cart_action.php')) {
        // Only intercept if it's adding to cart (has gadget_id)
        if (!form.querySelector('input[name="gadget_id"]')) return;

        e.preventDefault();

        const submitBtn = form.querySelector('button[type="submit"]') || form.querySelector('.btn');
        let originalText = '';
        if (submitBtn) {
            originalText = submitBtn.innerHTML;
            submitBtn.innerHTML = 'Adding...';
            submitBtn.disabled = true;
        }

        const formData = new FormData(form);
        formData.append('add_to_cart', '1');
        formData.append('ajax', '1');

        fetch('cart_action.php', {
            method: 'POST',
            body: formData,
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
        .then(res => res.json())
        .then(data => {
            if (submitBtn) {
                submitBtn.innerHTML = originalText;
                submitBtn.disabled = false;
            }
            if (data.status === 'success') {
                showCartSuccessPopup(data.message, data.cart_count);
            } else {
                showCartErrorPopup(data.message);
            }
        })
        .catch(err => {
            if (submitBtn) {
                submitBtn.innerHTML = originalText;
                submitBtn.disabled = false;
            }
            form.submit();
        });
    }
});

// ========================================================
// No-Reload SPA Navigation Engine (PJAX)
// ========================================================
(function() {
    let navAbortController = null;

    function isSpaEligibleLink(a) {
        if (!a || !a.getAttribute('href')) return false;
        const rawHref = a.getAttribute('href').trim();
        if (!rawHref || rawHref.startsWith('#') || rawHref.startsWith('javascript:') || rawHref.startsWith('mailto:') || rawHref.startsWith('tel:')) {
            return false;
        }
        if (a.target && a.target !== '_self') return false;
        if (a.hasAttribute('download')) return false;
        if (a.dataset.noSpa === 'true') return false;
        if (rawHref.includes('logout.php')) return false;

        try {
            const targetUrl = new URL(a.href, window.location.href);
            if (targetUrl.origin !== window.location.origin) return false;
            return true;
        } catch (err) {
            return false;
        }
    }

    async function executeContainerScripts(container) {
        const scripts = Array.from(container.querySelectorAll('script'));
        for (const oldScript of scripts) {
            const src = oldScript.getAttribute('src');
            if (src) {
                // Skip if external script is already loaded
                if (document.querySelector('script[src="' + src + '"]')) {
                    oldScript.remove();
                    continue;
                }
                await new Promise((resolve) => {
                    const s = document.createElement('script');
                    s.src = src;
                    s.onload = resolve;
                    s.onerror = resolve;
                    document.body.appendChild(s);
                });
                oldScript.remove();
            } else {
                const newScript = document.createElement('script');
                newScript.textContent = oldScript.textContent;
                oldScript.parentNode.replaceChild(newScript, oldScript);
            }
        }
    }

    window.spaNavigate = async function(url, pushState = true) {
        const container = document.getElementById('spaContainer');
        if (!container) {
            window.location.href = url;
            return;
        }

        if (navAbortController) {
            navAbortController.abort();
        }
        navAbortController = new AbortController();

        const laserBar = document.getElementById('topLaserBar');
        container.classList.add('spa-loading');
        if (laserBar) laserBar.classList.add('spa-active');

        try {
            const response = await fetch(url, {
                credentials: 'same-origin',
                signal: navAbortController.signal,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });

            if (!response.ok && response.status >= 500) {
                window.location.href = url;
                return;
            }

            const finalUrl = response.url || url;
            const html = await response.text();
            const parser = new DOMParser();
            const doc = parser.parseFromString(html, 'text/html');

            const newContainer = doc.getElementById('spaContainer');
            if (!newContainer) {
                window.location.href = finalUrl;
                return;
            }

            // Update main page content
            container.innerHTML = newContainer.innerHTML;

            // Keep left sidebar & footer links in sync without reloading
            const newSidebarNav = doc.getElementById('leftSidebarNav');
            const curSidebarNav = document.getElementById('leftSidebarNav');
            if (newSidebarNav && curSidebarNav) {
                curSidebarNav.innerHTML = newSidebarNav.innerHTML;
            }

            const newSidebarFooter = doc.getElementById('leftSidebarFooter');
            const curSidebarFooter = document.getElementById('leftSidebarFooter');
            if (newSidebarFooter && curSidebarFooter) {
                curSidebarFooter.innerHTML = newSidebarFooter.innerHTML;
            }

            const newFooterLinks = doc.getElementById('spaFooterLinks');
            const curFooterLinks = document.getElementById('spaFooterLinks');
            if (newFooterLinks && curFooterLinks) {
                curFooterLinks.innerHTML = newFooterLinks.innerHTML;
            }

            if (doc.title) {
                document.title = doc.title;
            }

            if (pushState) {
                history.pushState({ spaUrl: finalUrl }, '', finalUrl);
            }

            // Run page scripts inside newly loaded content
            await executeContainerScripts(container);

            // Handle any flash scripts from the fetched page
            const newFlash = doc.getElementById('spaFlashScripts');
            const curFlash = document.getElementById('spaFlashScripts');
            if (newFlash && curFlash) {
                curFlash.innerHTML = newFlash.innerHTML;
                await executeContainerScripts(curFlash);
            }

            // Scroll smoothly to hash or top
            const parsedFinal = new URL(finalUrl, window.location.href);
            if (parsedFinal.hash) {
                const targetEl = document.querySelector(parsedFinal.hash);
                if (targetEl) {
                    targetEl.scrollIntoView({ behavior: 'smooth' });
                } else {
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                }
            } else {
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        } catch (err) {
            if (err && err.name === 'AbortError') return;
            window.location.href = url;
        } finally {
            container.classList.remove('spa-loading');
            if (laserBar) laserBar.classList.remove('spa-active');
        }
    };

    // Intercept link clicks
    document.addEventListener('click', function(e) {
        if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) {
            return;
        }
        const a = e.target.closest('a');
        if (!isSpaEligibleLink(a)) return;

        const targetUrl = new URL(a.href, window.location.href);
        // Same-page hash link: smooth scroll only
        if (targetUrl.pathname === window.location.pathname && targetUrl.search === window.location.search && targetUrl.hash) {
            const el = document.querySelector(targetUrl.hash);
            if (el) {
                e.preventDefault();
                el.scrollIntoView({ behavior: 'smooth' });
                history.pushState({ spaUrl: targetUrl.href }, '', targetUrl.href);
            }
            return;
        }

        e.preventDefault();
        if (typeof closeSidebar === 'function') closeSidebar();
        window.spaNavigate(targetUrl.href, true);
    });

    // Intercept GET forms (search & filters) so they also update without reload
    document.addEventListener('submit', function(e) {
        const form = e.target;
        if (!form || form.dataset.noSpa === 'true') return;
        const method = (form.getAttribute('method') || 'GET').toUpperCase();
        if (method !== 'GET') return;

        e.preventDefault();
        const rawAction = form.getAttribute('action') || window.location.pathname;
        const targetUrl = new URL(rawAction, window.location.href);
        const params = new URLSearchParams(new FormData(form));
        targetUrl.search = params.toString();
        if (typeof closeSidebar === 'function') closeSidebar();
        window.spaNavigate(targetUrl.href, true);
    });

    // Handle browser Back / Forward buttons without reload
    window.addEventListener('popstate', function() {
        window.spaNavigate(window.location.href, false);
    });
})();
</script>

<div id="spaFlashScripts">
<?php if (!empty($_SESSION['flash_success'])): ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    showCartSuccessPopup("<?php echo addslashes($_SESSION['flash_success']); ?>", <?php echo count($_SESSION['cart'] ?? []); ?>);
});
</script>
<?php unset($_SESSION['flash_success']); endif; ?>

<?php if (!empty($_SESSION['flash_error'])): ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    showCartErrorPopup("<?php echo addslashes($_SESSION['flash_error']); ?>");
});
</script>
<?php unset($_SESSION['flash_error']); endif; ?>
</div>

<footer class="site-footer">
    <!-- Top Glowing Dual-Tone Highlight Bar -->
    <div class="footer-highlight-bar"></div>
    
    <div class="footer-inner">
        <div class="footer-brand-wrap">
            <a href="index.php" class="brand-link" style="padding: 0; justify-content: center; margin-bottom: 8px;">
                <img src="img/onyxplay-icon.png" alt="ONYXPLAY" class="brand-logo-img" style="height: 42px;">
                <span class="brand-text" style="font-size: 1.6rem;">
                    <span class="brand-onyx">ONYX</span><span class="brand-play">PLAY</span>
                </span>
            </a>
            <p class="footer-tagline">Next-Generation Gaming Consoles, VR & High-Performance Gear Rentals</p>
            <div class="footer-badges">
                <span class="footer-pill">⚡ Doorstep Delivery</span>
                <span class="footer-pill">🛡️ Sanitized & Certified Gear</span>
                <span class="footer-pill">🎮 Latest Consoles & Triple-A Titles</span>
            </div>
        </div>

        <div class="footer-links-row" id="spaFooterLinks">
            <a href="index.php">Home</a>
            <a href="catalog.php">Gear Catalog</a>
            <a href="faq.php">Rental FAQ</a>
            <a href="cart.php">Shopping Cart</a>
            <?php if(isset($_SESSION['user_id'])): ?>
                <?php if($_SESSION['role'] === 'admin'): ?>
                    <a href="admin_dashboard.php">Admin Analytics</a>
                    <a href="admin_gadgets.php">Manage Gadgets</a>
                <?php else: ?>
                    <a href="customer_dashboard.php">My Bookings</a>
                    <a href="profile.php">My Profile</a>
                <?php endif; ?>
            <?php else: ?>
                <a href="login.php">Customer Login</a>
                <a href="register.php">Create Account</a>
            <?php endif; ?>
        </div>

        <div class="footer-copy">
            &copy; <?php echo date('Y'); ?> <strong>ONYXPLAY</strong>. All rights reserved. Built for gamers, by gamers.
        </div>
    </div>
</footer>

    </div> <!-- End .main-content-wrap -->
</div> <!-- End .app-layout -->

</body>
</html>