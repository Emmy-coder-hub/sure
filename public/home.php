<?php
$page_title = 'Home';
require_once 'config.php';
require_once 'header.php';
?>

<!-- Hero Section -->
<section class="hero-section" id="heroSection">
    <?php if(count($hero_slides) > 0): ?>
    <div class="hero-slides">
        <?php foreach($hero_slides as $hi_idx => $hi): ?>
        <div class="hero-slide <?php echo $hi_idx === 0 ? 'active' : ''; ?>" data-index="<?php echo $hi_idx; ?>" style="background-image: url('<?php echo img($hi->path ?? $hi['path']); ?>');"></div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <div class="hero-overlay"></div>
    <div class="hero-content">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 w-full">
            <div class="max-w-3xl">
                <span class="hero-subtitle"><?php echo text($hero['subtitle'] ?? 'Your Vision Our Expertise'); ?></span>
                <h1 class="hero-title">
                    <?php echo text($hero['title'] ?? "We Build. We Design. We Deliver."); ?>
                </h1>
                <p class="hero-desc"><?php echo text($hero['description'] ?? 'Experience a level of our quality in both design & customization works.'); ?></p>
                <div class="flex flex-wrap gap-4">
                    <?php if(!empty($hero['button_text'])): ?>
                    <a href="<?php echo text($hero['button_link'] ?: '#services'); ?>" class="btn-primary-custom pulse-glow">
                        <?php echo text($hero['button_text']); ?> <i class="fas fa-arrow-right ml-2"></i>
                    </a>
                    <?php endif; ?>
                    <a href="contact.php" class="btn-outline-custom">Contact Us</a>
                </div>
                <div class="flex flex-wrap gap-8 mt-12">
                    <div><span class="text-white font-bold text-lg">We Build.</span> <span class="text-gray-400 text-sm">We Design.</span></div>
                    <div><span class="text-[#d4a843] font-bold text-lg">We Deliver.</span></div>
                    <div><span class="text-white font-bold text-lg">Experts Team</span> <span class="text-gray-400 text-sm">Ready for your Services</span></div>
                </div>
            </div>
        </div>
    </div>
    <?php if(count($hero_slides) > 1): ?>
    <div class="hero-dots">
        <?php foreach($hero_slides as $hi_idx => $hi): ?>
        <span class="hero-dot <?php echo $hi_idx === 0 ? 'active' : ''; ?>" data-index="<?php echo $hi_idx; ?>"></span>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</section>

<!-- Who We Are -->
<?php if($home_about_short): ?>
<section class="section-padding" style="background: #fff;">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid lg:grid-cols-2 gap-16 items-center">
            <div class="fade-in-left">
                <?php if($img_path = img($home_about_short['image_path'] ?? '')): ?>
                <img src="<?php echo $img_path; ?>" alt="About" class="rounded-2xl w-full h-[250px] md:h-[500px] object-cover shadow-xl">
                <?php else: ?>
                <div class="rounded-2xl bg-gradient-to-br from-gray-100 to-gray-50 w-full h-[250px] md:h-[500px] flex items-center justify-center">
                    <i class="fas fa-building text-gray-300 text-8xl"></i>
                </div>
                <?php endif; ?>
            </div>
            <div class="fade-in-right" data-delay="100">
                <span class="section-label"><?php echo text($about['subtitle'] ?? 'who we are'); ?></span>
                <h2 class="section-title mb-6"><?php echo text($about['title'] ?? 'Innovative Solutions'); ?></h2>
                <p class="text-gray-600 leading-relaxed text-lg mb-8"><?php echo nl(text($about['description'] ?? 'Experience a level of our quality in both design & customization works. Whether it is for you or by you, capture a good deed to get started.')); ?></p>
                <div class="grid grid-cols-2 gap-6">
                    <div class="flex items-center gap-3">
                        <div class="w-12 h-12 bg-[#d4a843]/10 rounded-xl flex items-center justify-center flex-shrink-0">
                            <i class="fas fa-hard-hat text-[#d4a843]"></i>
                        </div>
                        <span class="font-semibold text-gray-900 text-sm">We Build. We Design.<br>We Deliver.</span>
                    </div>
                    <div class="flex items-center gap-3">
                        <div class="w-12 h-12 bg-[#d4a843]/10 rounded-xl flex items-center justify-center flex-shrink-0">
                            <i class="fas fa-users text-[#d4a843]"></i>
                        </div>
                        <span class="font-semibold text-gray-900 text-sm">Experts Team<br>Member</span>
                    </div>
                    <div class="flex items-center gap-3">
                        <div class="w-12 h-12 bg-[#d4a843]/10 rounded-xl flex items-center justify-center flex-shrink-0">
                            <i class="fas fa-cogs text-[#d4a843]"></i>
                        </div>
                        <span class="font-semibold text-gray-900 text-sm">Ready for your<br>Services</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- Stats -->
<?php if($stats_data): ?>
<section style="background: #0a0f1a; padding: 80px 0;">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-2 md:grid-cols-5 gap-8 text-center">
            <div class="fade-up" data-delay="100">
                <div class="stat-number"><span class="counter-value" data-target="<?php echo text($stats_data['years_experience'] ?? '13'); ?>">0</span></div>
                <div class="stat-label">years</div>
                <p class="text-gray-400 text-xs mt-2 max-w-[140px] mx-auto leading-relaxed">Leading the way in building and civil construction</p>
            </div>
            <div class="fade-up" data-delay="200">
                <div class="stat-number"><span class="counter-value" data-target="<?php echo text($stats_data['projects_done'] ?? '174'); ?>">0</span></div>
                <div class="stat-label">total projects</div>
            </div>
            <div class="fade-up" data-delay="300">
                <div class="stat-number"><span class="counter-value" data-target="<?php echo text($stats_data['workers'] ?? '270'); ?>">0</span></div>
                <div class="stat-label">qualified workers</div>
            </div>
            <div class="fade-up" data-delay="400">
                <div class="stat-number"><span class="counter-value" data-target="<?php echo text($stats_data['houses_built'] ?? '96'); ?>">0</span></div>
                <div class="stat-label">houses build</div>
            </div>
            <div class="fade-up" data-delay="500">
                <div class="stat-number"><span class="counter-value" data-target="<?php echo text($stats_data['awards'] ?? '5'); ?>">0</span></div>
                <div class="stat-label">get awards</div>
            </div>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- What We Do / Services -->
<?php if(!empty($services_list)): ?>
<section class="section-padding" style="background: #f8fafc;">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center mb-16 fade-up">
            <span class="section-label"><?php echo text($services_title['subtitle'] ?? 'what we do'); ?></span>
            <h2 class="section-title"><?php echo text($services_title['title'] ?? 'Quality services'); ?></h2>
        </div>
        <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-8">
            <?php $svc_delay = 0; foreach($services_list as $svc): 
                $icons = ['fa-hard-hat', 'fa-home', 'fa-building', 'fa-paint-roller', 'fa-city', 'fa-shield-alt'];
                $icon = $icons[array_rand($icons)];
                $svc_delay += 100;
            ?>
            <div class="service-card zoom-in" data-delay="<?php echo $svc_delay; ?>">
                <div class="service-icon">
                    <i class="fas <?php echo $icon; ?>"></i>
                </div>
                <h3 class="text-xl font-bold text-gray-900 mb-3"><?php echo text($svc['title'] ?? ''); ?></h3>
                <p class="text-gray-500 text-sm leading-relaxed"><?php echo text($svc['description'] ?? ''); ?></p>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- Projects -->
<?php if(!empty($projects_list)): ?>
<section class="section-padding" style="background: #fff;">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex flex-col md:flex-row md:items-end justify-between mb-16 gap-4 fade-up">
            <div>
                <span class="section-label"><?php echo text($home_projects_title['subtitle'] ?? 'our projects'); ?></span>
                <h2 class="section-title"><?php echo text($home_projects_title['title'] ?? 'Featured work'); ?></h2>
                <?php if(!empty($home_projects_title['description'])): ?>
                <p class="section-subtitle"><?php echo text($home_projects_title['description']); ?></p>
                <?php endif; ?>
            </div>
            <a href="projects.php" class="btn-primary-custom flex-shrink-0">View More <i class="fas fa-arrow-right ml-2"></i></a>
        </div>
        <div class="grid md:grid-cols-2 lg:grid-cols-4 gap-6">
            <?php $proj_delay = 0; foreach(array_slice($projects_list, 0, 4) as $proj): $proj_delay += 100; ?>
            <div class="project-card zoom-in" data-delay="<?php echo $proj_delay; ?>">
                <div style="position: relative;">
                    <?php
                    $proj_img = $proj['image_path'] ?? '';
                    $proj_imgs = [];
                    if (!empty($proj['images'])) {
                        $proj_imgs = json_decode($proj['images'], true) ?? [];
                    }
                    $all_imgs = [];
                    if ($proj_img) $all_imgs[] = $proj_img;
                    foreach ($proj_imgs as $pi) { $all_imgs[] = $pi; }
                    if (count($all_imgs) > 0):
                        $is_vid = preg_match('/\.(mp4|webm|mov|avi)$/i', $all_imgs[0]);
                    ?>
                        <?php if(count($all_imgs) > 1): ?>
                        <div class="img-carousel">
                            <div class="img-track">
                                <?php foreach($all_imgs as $pim):
                                    $pv = preg_match('/\.(mp4|webm|mov|avi)$/i', $pim);
                                ?>
                                    <?php if($pv): ?>
                                    <video src="<?php echo img($pim) ?: ''; ?>" loading="lazy" muted playsinline></video>
                                    <?php else: ?>
                                    <img src="<?php echo img($pim) ?: ''; ?>" alt="<?php echo text($proj['project_name'] ?? 'Project'); ?>" loading="lazy">
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php elseif($is_vid): ?>
                        <video class="proj-img" src="<?php echo img($all_imgs[0]) ?: ''; ?>" loading="lazy" muted playsinline style="cursor:pointer;" onclick="this.paused?this.play():this.pause()"></video>
                        <?php else: ?>
                        <img class="proj-img" src="<?php echo img($all_imgs[0]) ?: ''; ?>" alt="<?php echo text($proj['project_name'] ?? 'Project'); ?>">
                        <?php endif; ?>
                    <?php else: ?>
                    <img class="proj-img" src="https://images.unsplash.com/photo-1487958449943-2429e8be8625?w=600" alt="Project">
                    <?php endif; ?>
                    <span class="project-tag"><?php echo text($proj['category'] ?? ($proj['status'] ?? 'Building')); ?></span>
                </div>
                <div class="p-4">
                    <h3 class="text-base font-bold text-gray-900"><?php echo text($proj['project_name'] ?? ''); ?></h3>
                    <p class="text-gray-500 text-xs mt-1"><i class="fas fa-map-marker-alt mr-1 text-[#d4a843]"></i> <?php echo text($proj['location'] ?? ''); ?></p>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- Testimonials -->
<section class="section-padding" style="background: #f8fafc;">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center mb-16 fade-up">
            <span class="section-label">Testimonials</span>
            <h2 class="section-title">What Our Clients Say</h2>
        </div>
        <div class="grid md:grid-cols-3 gap-8">
            <div class="testimonial-card slide-right" data-delay="100">
                <div class="flex text-[#d4a843] mb-4">
                    <i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i>
                </div>
                <p class="text-gray-600 text-sm leading-relaxed mb-6">"They delivered our project on time and with excellent quality. Truly a professional team!"</p>
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 bg-gray-200 rounded-full flex items-center justify-center">
                        <i class="fas fa-user text-gray-400"></i>
                    </div>
                    <div>
                        <p class="font-semibold text-gray-900 text-sm">Sabir Mohamed</p>
                        <p class="text-gray-400 text-xs">House</p>
                    </div>
                </div>
            </div>
            <div class="testimonial-card fade-up" data-delay="200">
                <div class="flex text-[#d4a843] mb-4">
                    <i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i>
                </div>
                <p class="text-gray-600 text-sm leading-relaxed mb-6">"From planning to finishing, everything was handled perfectly. Highly recommended!"</p>
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 bg-gray-200 rounded-full flex items-center justify-center">
                        <i class="fas fa-user text-gray-400"></i>
                    </div>
                    <div>
                        <p class="font-semibold text-gray-900 text-sm">Mohamed Altayeb</p>
                        <p class="text-gray-400 text-xs">House</p>
                    </div>
                </div>
            </div>
            <div class="testimonial-card slide-left" data-delay="300">
                <div class="flex text-[#d4a843] mb-4">
                    <i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i><i class="fas fa-star"></i>
                </div>
                <p class="text-gray-600 text-sm leading-relaxed mb-6">"Their attention to detail and commitment to safety made all the difference."</p>
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 bg-gray-200 rounded-full flex items-center justify-center">
                        <i class="fas fa-user text-gray-400"></i>
                    </div>
                    <div>
                        <p class="font-semibold text-gray-900 text-sm">Izzat Rushdi</p>
                        <p class="text-gray-400 text-xs">Villa</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Certificates Section -->
<?php if (!empty($certificates_list)): ?>
<section class="section-padding" style="background: #fff;">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center mb-16 fade-up">
            <span class="section-label">Credentials</span>
            <h2 class="section-title">Our Certificates</h2>
            <p class="section-subtitle">Certifications and accreditations that prove our commitment to quality</p>
        </div>
        <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-8">
            <?php $cert_delay = 0; foreach($certificates_list as $cert): $cert_delay += 100;
                $cert_img = $cert['image_path'] ?? '';
                $cert_imgs = [];
                if (!empty($cert['images'])) {
                    $cert_imgs = json_decode($cert['images'], true) ?? [];
                }
                $cert_all = [];
                if ($cert_img) $cert_all[] = $cert_img;
                foreach ($cert_imgs as $ci) { $cert_all[] = $ci; }
            ?>
            <div class="bg-white rounded-2xl border border-gray-200 overflow-hidden hover:shadow-lg transition-shadow zoom-in" data-delay="<?php echo $cert_delay; ?>">
                <?php if (count($cert_all) > 0): ?>
                <div class="h-48 overflow-hidden">
                    <img src="<?php echo img($cert_all[0]) ?: ''; ?>" alt="<?php echo text($cert['title']); ?>" class="w-full h-full object-cover hover:scale-105 transition-transform duration-300">
                </div>
                <?php endif; ?>
                <div class="p-6">
                    <h3 class="text-lg font-bold text-gray-900 mb-2"><?php echo text($cert['title']); ?></h3>
                    <?php if (!empty($cert['issued_by'])): ?>
                    <p class="text-gray-500 text-sm mb-2"><i class="fas fa-building mr-1 text-[#d4a843]"></i> <?php echo text($cert['issued_by']); ?></p>
                    <?php endif; ?>
                    <?php if (!empty($cert['description'])): ?>
                    <p class="text-gray-600 text-sm leading-relaxed"><?php echo text($cert['description']); ?></p>
                    <?php endif; ?>
                    <?php if (!empty($cert['issue_date'])): ?>
                    <p class="text-gray-400 text-xs mt-3"><i class="far fa-calendar-alt mr-1"></i> Issued: <?php echo date('M d, Y', strtotime($cert['issue_date'])); ?></p>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- Brochure Download -->
<section class="section-padding" style="background: #0a0f1a;">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex flex-col md:flex-row items-center justify-between gap-8 slide-down">
            <div>
                <span class="section-label">Sure brochure 2025</span>
                <h2 class="section-title light mb-4">Download a company brochure</h2>
                <p class="text-gray-400">Get a comprehensive overview of our services and past projects.</p>
            </div>
            <a href="#" class="btn-primary-custom flex-shrink-0">Get A Copy <i class="fas fa-download ml-2"></i></a>
        </div>
    </div>
</section>

<!-- Company News / Blog -->
<section class="section-padding" style="background: #fff;">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center mb-16 fade-up">
            <span class="section-label">company news</span>
            <h2 class="section-title">Latest articles updated daily</h2>
        </div>
        <div class="grid md:grid-cols-2 lg:grid-cols-4 gap-8">
            <div class="bg-white rounded-2xl border border-gray-100 overflow-hidden hover:shadow-lg transition-all flip-in group" data-delay="100">
                <div class="h-48 overflow-hidden">
                    <img src="https://images.unsplash.com/photo-1581091226825-a6a2a5aee158?w=400" alt="3D Printing" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
                </div>
                <div class="p-5">
                    <p class="text-gray-400 text-xs mb-2">May 28, 2019</p>
                    <h3 class="font-bold text-gray-900 text-sm">What is 3D printing and how does it work?</h3>
                </div>
            </div>
            <div class="bg-white rounded-2xl border border-gray-100 overflow-hidden hover:shadow-lg transition-all flip-in group" data-delay="200">
                <div class="h-48 overflow-hidden">
                    <img src="https://images.unsplash.com/photo-1586528116311-ad8dd3c8310d?w=400" alt="Material Handling" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
                </div>
                <div class="p-5">
                    <p class="text-gray-400 text-xs mb-2">May 28, 2019</p>
                    <h3 class="font-bold text-gray-900 text-sm">6 Tips for Choosing Material Handling Equipment</h3>
                </div>
            </div>
            <div class="bg-white rounded-2xl border border-gray-100 overflow-hidden hover:shadow-lg transition-all flip-in group" data-delay="300">
                <div class="h-48 overflow-hidden">
                    <img src="https://images.unsplash.com/photo-1486406146926-c627a92ad1ab?w=400" alt="Detroit News" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
                </div>
                <div class="p-5">
                    <p class="text-gray-400 text-xs mb-2">May 28, 2019</p>
                    <h3 class="font-bold text-gray-900 text-sm">Renovated Detroit News building boasts snappy design</h3>
                </div>
            </div>
            <div class="bg-white rounded-2xl border border-gray-100 overflow-hidden hover:shadow-lg transition-all flip-in group" data-delay="400">
                <div class="h-48 overflow-hidden">
                    <img src="https://images.unsplash.com/photo-1454165804606-c3d57bc86b40?w=400" alt="Transocean" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
                </div>
                <div class="p-5">
                    <p class="text-gray-400 text-xs mb-2">May 28, 2019</p>
                    <h3 class="font-bold text-gray-900 text-sm">Transocean posts a loss amid string of impairments</h3>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Contact Section -->
<section class="section-padding" style="background: #f8fafc;">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid lg:grid-cols-2 gap-16">
            <div class="slide-right">
                <span class="section-label">Contact us</span>
                <h2 class="section-title mb-8">Get in touch</h2>
                <div class="space-y-6">
                    <div class="flex items-start gap-4">
                        <div class="w-12 h-12 bg-[#d4a843]/10 rounded-xl flex items-center justify-center flex-shrink-0">
                            <i class="fas fa-envelope text-[#d4a843]"></i>
                        </div>
                        <div>
                            <p class="font-semibold text-gray-800 text-sm">Email:</p>
                            <p class="text-gray-500 text-sm">info@sureengineering.rw</p>
                        </div>
                    </div>
                    <div class="flex items-start gap-4">
                        <div class="w-12 h-12 bg-[#d4a843]/10 rounded-xl flex items-center justify-center flex-shrink-0">
                            <i class="fas fa-phone text-[#d4a843]"></i>
                        </div>
                        <div>
                            <p class="font-semibold text-gray-800 text-sm">Phone:</p>
                            <p class="text-gray-500 text-sm">+250 795 457 310</p>
                        </div>
                    </div>
                    <div class="p-6 bg-white rounded-2xl border border-gray-100 mt-8">
                        <p class="text-gray-600 text-sm leading-relaxed">We are a leading construction and engineering company dedicated to delivering innovative, sustainable, and high-quality building solutions. With a strong commitment to excellence, we bring together expertise, technology, and craftsmanship to create projects that stand the test of time.</p>
                    </div>
                </div>
            </div>
            <div class="slide-left">
                <form class="bg-white rounded-2xl p-8 shadow-md border border-gray-100" onsubmit="alert('Thank you for your message! We will get back to you soon.'); return false;">
                    <div class="mb-4">
                        <input type="text" placeholder="Your name" class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-[#d4a843] focus:outline-none text-sm">
                    </div>
                    <div class="mb-4">
                        <input type="email" placeholder="Your email" class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-[#d4a843] focus:outline-none text-sm">
                    </div>
                    <div class="mb-4">
                        <input type="text" placeholder="Subject" class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-[#d4a843] focus:outline-none text-sm">
                    </div>
                    <div class="mb-6">
                        <textarea rows="4" placeholder="Your message (optional)" class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-[#d4a843] focus:outline-none text-sm"></textarea>
                    </div>
                    <button type="submit" class="btn-primary-custom w-full text-center">Leave A Message <i class="fas fa-paper-plane ml-2"></i></button>
                </form>
            </div>
        </div>
    </div>
</section>

<script>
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

<?php require_once 'footer.php'; ?>
