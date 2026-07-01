<footer style="background: #0a0f1a; border-top: 1px solid rgba(255,255,255,0.05);">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4">
        <div class="grid md:grid-cols-3 gap-6 mb-4">
            <!-- Home & Company Links -->
            <div>
                <h4 class="text-white font-semibold mb-2 text-xs">Home</h4>
                <ul class="space-y-1">
                    <li><a href="home.php" class="text-gray-400 hover:text-white text-xs transition">Home</a></li>
                </ul>
                <h4 class="text-white font-semibold mb-2 text-xs mt-4">Company</h4>
                <ul class="space-y-1">
                    <li><a href="about.php" class="text-gray-400 hover:text-white text-xs transition">About us</a></li>
                    <li><a href="about.php?section=history" class="text-gray-400 hover:text-white text-xs transition">Our History</a></li>
                    <li><a href="about.php?section=team" class="text-gray-400 hover:text-white text-xs transition">Our Team</a></li>
                    <li><a href="about.php?section=values" class="text-gray-400 hover:text-white text-xs transition">Core Values</a></li>
                    <li><a href="about.php?section=profile" class="text-gray-400 hover:text-white text-xs transition">Company Profile</a></li>
                    <li><a href="about.php?section=awards" class="text-gray-400 hover:text-white text-xs transition">Company Awards</a></li>
                    <li><a href="about.php?section=career" class="text-gray-400 hover:text-white text-xs transition">Career</a></li>
                </ul>
            </div>

            <!-- Our Services -->
            <div>
                <h4 class="text-white font-semibold mb-2 text-xs">Our Services</h4>
                <ul class="space-y-1">
                    <li><a href="services.php" class="text-gray-400 hover:text-white text-xs transition">All Services</a></li>
                </ul>
            </div>

            <!-- Projects & Blog -->
            <div>
                <h4 class="text-white font-semibold mb-2 text-xs">Projects</h4>
                <ul class="space-y-1 mb-3">
                    <li><a href="projects.php" class="text-gray-400 hover:text-white text-xs transition">Our Projects</a></li>
                </ul>
                <h4 class="text-white font-semibold mb-2 text-xs">Blog</h4>
                <ul class="space-y-1 mb-3">
                    <li><a href="#" class="text-gray-400 hover:text-white text-xs transition">Sure Community</a></li>
                </ul>
                <h4 class="text-white font-semibold mb-2 text-xs">Contact</h4>
                <ul class="space-y-1">
                    <li><a href="contact.php" class="text-gray-400 hover:text-white text-xs transition">Contact Us</a></li>
                    <li><a href="tel:+250795457310" class="text-gray-400 hover:text-white text-xs transition"><i class="fas fa-phone mr-1 text-[#d4a843]"></i> +250 795 457 310</a></li>
                    <li><a href="mailto:info@sureengineering.rw" class="text-gray-400 hover:text-white text-xs transition"><i class="fas fa-envelope mr-1 text-[#d4a843]"></i> info@sureengineering.rw</a></li>
                </ul>
            </div>
        </div>

        <!-- Copyright -->
        <div class="border-t border-gray-800 pt-3 flex flex-col md:flex-row items-center justify-between gap-3">
            <p class="text-gray-500 text-sm">Copyright &copy; <?php echo date('Y'); ?>. All Rights Reserved.</p>
            <div class="flex space-x-4">
                <a href="https://facebook.com" target="_blank" class="text-gray-500 hover:text-white transition text-lg">
                    <i class="fab fa-facebook-f"></i>
                </a>
                <a href="https://youtube.com" target="_blank" class="text-gray-500 hover:text-white transition text-lg">
                    <i class="fab fa-youtube"></i>
                </a>
                <a href="https://x.com" target="_blank" class="text-gray-500 hover:text-white transition text-lg">
                    <i class="fab fa-x-twitter"></i>
                </a>
            </div>
        </div>
    </div>
</footer>

<!-- Floating Action Buttons -->
<div class="fab-container" id="fabContainer">
    <a href="#" class="fab-item hidden-fab" id="hiddenFab" title="Quick Access">
        <i class="fas fa-eye-slash"></i>
    </a>
    <a href="https://instagram.com/sureengineering" target="_blank" class="fab-item instagram" title="Instagram">
        <i class="fab fa-instagram"></i>
    </a>
    <a href="https://wa.me/250795457310" target="_blank" class="fab-item whatsapp" title="WhatsApp">
        <i class="fab fa-whatsapp"></i>
    </a>
    <a href="tel:+250795457310" class="fab-item call" title="Call Us">
        <i class="fas fa-phone"></i>
    </a>
</div>

<!-- Login Button Bottom Right -->
<a href="../auth/login.php" class="fixed bottom-6 right-6 z-[999] bg-[#d4a843] hover:bg-[#c49a3a] text-[#0a0f1a] w-12 h-12 rounded-full flex items-center justify-center shadow-lg hover:shadow-xl transition-all hover:scale-110 no-underline" title="Login">
    <i class="fas fa-sign-in-alt text-lg"></i>
</a>

<script>
const navbar = document.getElementById('navbar');
window.addEventListener('scroll', () => navbar.classList.toggle('scrolled', window.scrollY > 80));

function toggleMobileMenu() {
    var menu = document.getElementById('navLinks');
    menu.classList.toggle('mobile-open');
    document.body.classList.toggle('menu-open', menu.classList.contains('mobile-open'));
    var icon = document.querySelector('.mobile-toggle i');
    if (icon) {
        icon.className = menu.classList.contains('mobile-open') ? 'fas fa-times' : 'fas fa-bars';
    }
}

function closeMobileMenu() {
    var menu = document.getElementById('navLinks');
    menu.classList.remove('mobile-open');
    document.body.classList.remove('menu-open');
    var icon = document.querySelector('.mobile-toggle i');
    if (icon) icon.className = 'fas fa-bars';
}

document.addEventListener('click', function(e) {
    var menu = document.getElementById('navLinks');
    var toggle = document.querySelector('.mobile-toggle');
    if (menu.classList.contains('mobile-open') && !menu.contains(e.target) && !toggle.contains(e.target)) {
        closeMobileMenu();
    }
});

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') closeMobileMenu();
});

document.getElementById('hiddenFab').addEventListener('click', function(e) {
    e.preventDefault();
    document.getElementById('fabContainer').classList.toggle('hide-main');
});

// Page loader - show only once per session with percentage
(function() {
    var loader = document.getElementById('pageLoader');
    if (loader) {
        if (sessionStorage.getItem('loaded')) {
            loader.style.display = 'none';
        } else {
            var pctEl = document.getElementById('loaderPercent');
            var start = null;
            var duration = 3500;
            function step(timestamp) {
                if (!start) start = timestamp;
                var progress = Math.min((timestamp - start) / duration, 1);
                var val = Math.round(progress * 100);
                if (pctEl) pctEl.textContent = val + '%';
                if (progress < 1) {
                    requestAnimationFrame(step);
                } else {
                    loader.style.opacity = '0';
                    loader.style.visibility = 'hidden';
                    setTimeout(function() { loader.style.display = 'none'; }, 500);
                    sessionStorage.setItem('loaded', '1');
                }
            }
            requestAnimationFrame(step);
        }
    }
})();

// Enhanced scroll observer with stagger support
const scrollObserver = new IntersectionObserver((entries) => {
    entries.forEach(e => {
        if (e.isIntersecting) {
            var delay = parseInt(e.target.getAttribute('data-delay')) || 0;
            setTimeout(function() {
                e.target.classList.add('visible');
            }, delay);
            scrollObserver.unobserve(e.target);
        }
    });
}, { threshold: 0.12 });
document.querySelectorAll('.fade-up, .fade-in-left, .fade-in-right, .scale-in, .zoom-in, .slide-down, .flip-in, .bounce-in, .rotate-in, .slide-right, .slide-left').forEach(function(el) {
    scrollObserver.observe(el);
});

// Counter animation
var countersAnimated = false;
var counterObserver = new IntersectionObserver(function(entries) {
    entries.forEach(function(e) {
        if (e.isIntersecting && !countersAnimated) {
            countersAnimated = true;
            var counters = document.querySelectorAll('.counter-value');
            counters.forEach(function(c) {
                var target = parseInt(c.getAttribute('data-target')) || 0;
                if (target === 0) { c.textContent = '0'; return; }
                var current = 0;
                var step = Math.max(1, Math.ceil(target / 60));
                var timer = setInterval(function() {
                    current += step;
                    if (current >= target) {
                        c.textContent = target;
                        clearInterval(timer);
                    } else {
                        c.textContent = current;
                    }
                }, 25);
            });
            counterObserver.disconnect();
        }
    });
}, { threshold: 0.3 });
var counterSection = document.querySelector('.counter-value');
if (counterSection) {
    counterObserver.observe(counterSection.closest('section') || counterSection.parentElement);
}

// Image carousel with arrows and dots - slides right to left
document.querySelectorAll('.img-carousel').forEach(function(carousel) {
    var track = carousel.querySelector('.img-track');
    if (!track || track.children.length < 2) return;

    var prevBtn = document.createElement('button');
    prevBtn.className = 'carousel-btn prev';
    prevBtn.innerHTML = '<i class="fas fa-chevron-left"></i>';
    var nextBtn = document.createElement('button');
    nextBtn.className = 'carousel-btn next';
    nextBtn.innerHTML = '<i class="fas fa-chevron-right"></i>';
    carousel.appendChild(prevBtn);
    carousel.appendChild(nextBtn);

    var dotsWrap = document.createElement('div');
    dotsWrap.className = 'carousel-dots';
    var total = track.children.length;
    for (var d = 0; d < total; d++) {
        var dot = document.createElement('span');
        if (d === 0) dot.className = 'active';
        dot.dataset.index = d;
        dot.addEventListener('click', function(e) {
            e.stopPropagation();
            goTo(parseInt(this.dataset.index));
        });
        dotsWrap.appendChild(dot);
    }
    carousel.appendChild(dotsWrap);

    var current = 0;
    var autoTimer = null;

    function goTo(index) {
        if (index < 0) index = total - 1;
        if (index >= total) index = 0;
        current = index;
        var imgW = carousel.offsetWidth;
        track.style.transform = 'translateX(' + (-current * imgW) + 'px)';
        var dots = dotsWrap.querySelectorAll('span');
        dots.forEach(function(d, i) {
            d.className = i === current ? 'active' : '';
        });
    }

    prevBtn.addEventListener('click', function(e) {
        e.stopPropagation();
        goTo(current - 1);
        resetAuto();
    });
    nextBtn.addEventListener('click', function(e) {
        e.stopPropagation();
        goTo(current + 1);
        resetAuto();
    });

    function startAuto() {
        autoTimer = setInterval(function() { goTo(current + 1); }, 4000);
    }
    function resetAuto() {
        if (autoTimer) { clearInterval(autoTimer); autoTimer = null; }
        startAuto();
    }
    carousel.addEventListener('mouseenter', function() {
        if (autoTimer) { clearInterval(autoTimer); autoTimer = null; }
    });
    carousel.addEventListener('mouseleave', function() { startAuto(); });
    startAuto();

    window.addEventListener('resize', function() { goTo(current); });
});

// Hero slide auto-play
(function() {
    var slides = document.querySelectorAll('.hero-slide');
    var dots = document.querySelectorAll('.hero-dot');
    if (!slides.length || slides.length < 2) return;
    var current = 0;
    var total = slides.length;
    var interval = setInterval(nextSlide, 5000);
    function nextSlide() { goTo((current + 1) % total); }
    function goTo(idx) {
        slides[current].classList.remove('active');
        if (dots.length) dots[current].classList.remove('active');
        current = idx;
        slides[current].classList.add('active');
        if (dots.length) dots[current].classList.add('active');
    }
    dots.forEach(function(dot) {
        dot.addEventListener('click', function() {
            clearInterval(interval);
            goTo(parseInt(this.getAttribute('data-index')));
            interval = setInterval(nextSlide, 5000);
        });
    });
})();
</script>

</body>
</html>
