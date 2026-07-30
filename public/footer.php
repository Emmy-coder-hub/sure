<footer style="background: #0a0f1a; border-top: 1px solid rgba(255,255,255,0.05);">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4">
        <div class="grid md:grid-cols-3 gap-6 mb-4">
            <!-- Logo & Useful Links -->
            <div>
                <?php $footer_logo = $footer_raw['image_path'] ?? ''; ?>
                <?php if($footer_logo): ?>
                <div class="mb-3">
                    <img src="<?php echo img($footer_logo); ?>" alt="<?php echo text($footer_data['company_name'] ?? 'Logo'); ?>" style="max-height:50px; width:auto;" class="object-contain">
                </div>
                <?php endif; ?>
                <h4 class="text-white font-semibold mb-2 text-xs"><?php echo text($footer_data['company_name'] ?? 'Quick Links'); ?></h4>
                <ul class="space-y-1">
                    <?php $links = $footer_data['useful_links'] ?? []; ?>
                    <?php if(!empty($links)): ?>
                        <?php foreach($links as $fl): ?>
                        <li><a href="<?php echo text($fl['url'] ?? '#'); ?>" class="text-gray-400 hover:text-white text-xs transition"><?php echo text($fl['title'] ?? ''); ?></a></li>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <li><a href="home.php" class="text-gray-400 hover:text-white text-xs transition">Home</a></li>
                        <li><a href="about.php" class="text-gray-400 hover:text-white text-xs transition">About us</a></li>
                        <li><a href="services.php" class="text-gray-400 hover:text-white text-xs transition">Services</a></li>
                        <li><a href="projects.php" class="text-gray-400 hover:text-white text-xs transition">Projects</a></li>
                        <li><a href="contact.php" class="text-gray-400 hover:text-white text-xs transition">Contact Us</a></li>
                    <?php endif; ?>
                </ul>
            </div>

            <!-- About Company -->
            <div>
                <h4 class="text-white font-semibold mb-2 text-xs"><?php echo text($footer_data['company_name'] ?? 'About Us'); ?></h4>
                <p class="text-gray-400 text-xs leading-relaxed mb-3">
                    <?php echo text($footer_data['description'] ?? ($footer_raw['description'] ?? 'Building excellence with quality and innovation.')); ?>
                </p>
                <?php $fstats = $footer_data['stats'] ?? []; ?>
                <?php if(!empty($fstats)): ?>
                <div class="grid grid-cols-2 gap-2 mt-3">
                    <?php if(!empty($fstats['completed_projects'])): ?>
                    <div><span class="text-[#e0b44e] font-bold text-sm"><?php echo text($fstats['completed_projects']); ?></span><span class="text-gray-500 text-xs block">Projects</span></div>
                    <?php endif; ?>
                    <?php if(!empty($fstats['years_experience'])): ?>
                    <div><span class="text-[#e0b44e] font-bold text-sm"><?php echo text($fstats['years_experience']); ?></span><span class="text-gray-500 text-xs block">Years</span></div>
                    <?php endif; ?>
                    <?php if(!empty($fstats['satisfied_clients'])): ?>
                    <div><span class="text-[#e0b44e] font-bold text-sm"><?php echo text($fstats['satisfied_clients']); ?></span><span class="text-gray-500 text-xs block">Clients</span></div>
                    <?php endif; ?>
                    <?php if(!empty($fstats['safety_incidents'])): ?>
                    <div><span class="text-[#e0b44e] font-bold text-sm"><?php echo text($fstats['safety_incidents']); ?></span><span class="text-gray-500 text-xs block">Safety</span></div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>

            <!-- Contact -->
            <div>
                <h4 class="text-white font-semibold mb-2 text-xs">Contact</h4>
                <ul class="space-y-1">
                    <?php $fcontact = $footer_data['contact'] ?? []; ?>
                    <?php if(!empty($footer_data['address'])): ?>
                    <li class="flex items-start gap-2">
                        <i class="fas fa-map-pin mt-0.5 text-[#e0b44e] text-xs"></i>
                        <span class="text-gray-400 text-xs"><?php echo text($footer_data['address']); ?></span>
                    </li>
                    <?php endif; ?>
                    <?php if(!empty($fcontact['location'])): ?>
                    <li><a href="https://www.google.com/maps/search/<?php echo urlencode(text($fcontact['location'] . ($fcontact['country'] ?? 'Kigali'))); ?>" target="_blank" class="text-gray-400 hover:text-white text-xs transition"><i class="fas fa-map-marker-alt mr-1 text-[#e0b44e]"></i> <?php echo text($fcontact['location']); ?><?php echo !empty($fcontact['country']) ? ', ' . text($fcontact['country']) : ''; ?></a></li>
                    <?php endif; ?>
                    <?php if(!empty($fcontact['instagram'])): ?>
                    <li><a href="https://instagram.com/<?php echo urlencode(text($fcontact['instagram'])); ?>" target="_blank" class="text-gray-400 hover:text-white text-xs transition"><i class="fab fa-instagram mr-1 text-[#e0b44e]"></i> <?php echo text($fcontact['instagram']); ?></a></li>
                    <?php endif; ?>
                    <?php if(!empty($fcontact['phone'])): ?>
                    <li><a href="tel:<?php echo text($fcontact['phone']); ?>" class="text-gray-400 hover:text-white text-xs transition"><i class="fas fa-phone mr-1 text-[#e0b44e]"></i> <?php echo text($fcontact['phone']); ?></a></li>
                    <?php endif; ?>
                    <?php if(!empty($fcontact['email'])): ?>
                    <li><a href="mailto:<?php echo text($fcontact['email']); ?>" class="text-gray-400 hover:text-white text-xs transition"><i class="fas fa-envelope mr-1 text-[#e0b44e]"></i> <?php echo text($fcontact['email']); ?></a></li>
                    <?php endif; ?>
                    <?php if(!empty($fcontact['website'])): ?>
                    <li><a href="<?php echo text($fcontact['website']); ?>" target="_blank" class="text-gray-400 hover:text-white text-xs transition"><i class="fas fa-globe mr-1 text-[#e0b44e]"></i> <?php echo text($fcontact['website']); ?></a></li>
                    <?php endif; ?>
                    <?php if(empty(array_filter([$fcontact['location']??'', $fcontact['phone']??'', $fcontact['email']??'', $fcontact['instagram']??'', $footer_data['address']??'']))): ?>
                    <li><a href="contact.php" class="text-gray-400 hover:text-white text-xs transition">Contact Us</a></li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>

        <!-- Copyright & Social -->
        <div class="border-t border-gray-800 pt-3 flex flex-col md:flex-row items-center justify-between gap-3">
            <p class="text-gray-500 text-sm">Copyright &copy; <?php echo date('Y'); ?> <?php echo text($footer_data['company_name'] ?? ''); ?><?php echo !empty($footer_data['copyright']) ? '. ' . text($footer_data['copyright']) : '. All Rights Reserved.'; ?></p>
            <div class="flex space-x-4">
                <?php $soc_links = $social_links['links'] ?? []; ?>
                <?php if(!empty($soc_links)): ?>
                    <?php foreach($soc_links as $sl): ?>
                    <a href="<?php echo text($sl['url'] ?? '#'); ?>" target="_blank" class="text-gray-500 hover:text-white transition text-lg" title="<?php echo text($sl['platform'] ?? ''); ?>">
                        <i class="<?php echo text($sl['icon'] ?? 'fab fa-globe'); ?>"></i>
                    </a>
                    <?php endforeach; ?>
                <?php else: ?>
                    <a href="https://facebook.com" target="_blank" class="text-gray-500 hover:text-white transition text-lg"><i class="fab fa-facebook-f"></i></a>
                    <a href="https://youtube.com" target="_blank" class="text-gray-500 hover:text-white transition text-lg"><i class="fab fa-youtube"></i></a>
                    <a href="https://x.com" target="_blank" class="text-gray-500 hover:text-white transition text-lg"><i class="fab fa-x-twitter"></i></a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</footer>

<!-- Floating Action Buttons -->
<?php
$fab_instagram = $fab_instagram ?? 'https://instagram.com/sure_engineering_group_ltd.37';
$fab_whatsapp = $fab_whatsapp ?? 'https://wa.me/250788564847';
$fab_phone = $fab_phone ?? 'tel:+250788564847';
?>
<div class="fab-container" id="fabContainer">
    <a href="#" class="fab-item hidden-fab" id="hiddenFab" title="Quick Access">
        <i class="fas fa-eye-slash"></i>
    </a>
    <a href="<?php echo $fab_instagram; ?>" target="_blank" class="fab-item instagram" title="Instagram">
        <i class="fab fa-instagram"></i>
    </a>
    <a href="<?php echo $fab_whatsapp; ?>" target="_blank" class="fab-item whatsapp" title="WhatsApp">
        <i class="fab fa-whatsapp"></i>
    </a>
    <a href="<?php echo $fab_phone; ?>" class="fab-item call" title="Call Us">
        <i class="fas fa-phone"></i>
    </a>
</div>

<!-- Login Button Bottom Right -->
<a href="../auth/login.php" class="fixed bottom-6 right-6 z-[999] bg-[#eab308] hover:bg-[#ca8a04] text-[#0a0f1a] w-12 h-12 rounded-full flex items-center justify-center shadow-lg hover:shadow-xl transition-all hover:scale-110 no-underline" title="Login">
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
