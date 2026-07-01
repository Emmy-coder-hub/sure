<?php
$page_title = 'About Us';
require_once 'config.php';
require_once 'header.php';

$about_bg = img($about_hero['image_path'] ?? '');
?>
<section class="hero-section hero-section-sm">
    <?php if($about_bg): ?>
    <div class="hero-slide active" style="background-image: url('<?php echo $about_bg; ?>');"></div>
    <?php endif; ?>
    <div class="hero-overlay"></div>
    <div class="hero-content">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 w-full">
            <div class="max-w-3xl">
                <span class="hero-subtitle"><?php echo text($about_hero['subtitle'] ?? 'About Us'); ?></span>
                <h1 class="hero-title"><?php echo text($about_hero['title'] ?? 'About Sure Engineering'); ?></h1>
                <?php if(!empty($about_hero['description'])): ?>
                <p class="hero-desc"><?php echo text($about_hero['description']); ?></p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<!-- Main About -->
<section class="py-20 lg:py-28">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid lg:grid-cols-2 gap-12 items-center">
            <div class="slide-right">
                <?php if(!empty($about_gallery) || ($img_path = img($about['image_path'] ?? ''))): ?>
                <div class="<?php echo !empty($about_gallery) ? 'img-carousel' : ''; ?>" style="<?php echo !empty($about_gallery) ? '' : ''; ?>">
                    <div class="<?php echo !empty($about_gallery) ? 'img-track' : ''; ?>">
                        <?php if(!empty($about_gallery)): ?>
                            <?php foreach($about_gallery as $gi): ?>
                            <img src="<?php echo img($gi); ?>" alt="About" class="rounded-2xl w-full h-[250px] md:h-[450px] object-cover shadow-xl" loading="lazy">
                            <?php endforeach; ?>
                        <?php elseif($img_path = img($about['image_path'] ?? '')): ?>
                        <img src="<?php echo $img_path; ?>" alt="About" class="rounded-2xl w-full h-[250px] md:h-[450px] object-cover shadow-xl">
                        <?php endif; ?>
                    </div>
                </div>
                <?php else: ?>
                <div class="rounded-2xl bg-gradient-to-br from-gray-100 to-gray-50 w-full h-[250px] md:h-[450px] flex items-center justify-center">
                    <i class="fas fa-building text-gray-300 text-8xl"></i>
                </div>
                <?php endif; ?>
            </div>
            <div class="slide-left">
                <span class="section-label"><?php echo text($about['subtitle'] ?? 'Who We Are'); ?></span>
                <h2 class="section-title mt-3 mb-6"><?php echo text($about['title'] ?? 'About Sure Engineering'); ?></h2>
                <p class="text-gray-600 leading-relaxed text-lg"><?php echo nl(text($about['description'] ?? '')); ?></p>
            </div>
        </div>
    </div>
</section>

<!-- Mission & Vision -->
<section class="py-20" style="background: #f8fafc;">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid md:grid-cols-2 gap-8">
            <div class="bg-white rounded-2xl p-8 shadow-md zoom-in">
                <div class="w-14 h-14 bg-[#d4a843]/10 rounded-xl flex items-center justify-center mb-4">
                    <i class="fas fa-bullseye text-[#d4a843] text-xl"></i>
                </div>
                <h3 class="text-2xl font-bold text-gray-900 mb-4"><?php echo text($about_mission['title'] ?? 'Our Mission'); ?></h3>
                <p class="text-gray-600 leading-relaxed"><?php echo nl(text($about_mission['description'] ?? '')); ?></p>
            </div>
            <div class="bg-white rounded-2xl p-8 shadow-md zoom-in">
                <div class="w-14 h-14 bg-[#d4a843]/10 rounded-xl flex items-center justify-center mb-4">
                    <i class="fas fa-eye text-[#d4a843] text-xl"></i>
                </div>
                <h3 class="text-2xl font-bold text-gray-900 mb-4"><?php echo text($about_vision['title'] ?? 'Our Vision'); ?></h3>
                <p class="text-gray-600 leading-relaxed"><?php echo nl(text($about_vision['description'] ?? '')); ?></p>
            </div>
        </div>
    </div>
</section>

<!-- Values -->
<?php $vals = json_decode($about_values_raw['additional_data'] ?? '{}', true); $values_list = $vals['values'] ?? []; ?>
<?php if(!empty($values_list)): ?>
<section class="py-20">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center mb-16 fade-up">
            <h2 class="section-title"><?php echo text($about_values_raw['title'] ?? 'Our Core Values'); ?></h2>
        </div>
        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-8">
            <?php foreach($values_list as $v): ?>
            <div class="text-center p-6 bounce-in">
                <div class="w-16 h-16 bg-[#d4a843]/10 rounded-2xl flex items-center justify-center mx-auto mb-4">
                    <i class="fas <?php echo text($v['icon']); ?> text-[#d4a843] text-2xl"></i>
                </div>
                <h3 class="text-lg font-bold text-gray-900 mb-2"><?php echo text($v['title']); ?></h3>
                <p class="text-gray-600 text-sm"><?php echo text($v['desc']); ?></p>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- Team -->
<?php if(!empty($team_list)): ?>
<section class="py-20" style="background: #f8fafc;">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center mb-16 fade-up">
            <span class="section-label"><?php echo text($about_team_title['subtitle'] ?? 'Meet The Experts'); ?></span>
            <h2 class="section-title mt-3"><?php echo text($about_team_title['title'] ?? 'Our Team'); ?></h2>
            <p class="section-subtitle"><?php echo text($about_team_title['description'] ?? ''); ?></p>
        </div>
        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-8">
            <?php foreach($team_list as $member): ?>
            <div class="team-card p-6 zoom-in">
                <?php if($m_img = img($member['image_path'] ?? '')): ?>
                <img src="<?php echo $m_img; ?>" alt="<?php echo text($member['title'] ?? ''); ?>" class="team-img">
                <?php else: ?>
                <div class="team-img-placeholder">
                    <i class="fas fa-user text-gray-400 text-3xl"></i>
                </div>
                <?php endif; ?>
                <h3 class="text-lg font-bold text-gray-900 mt-5"><?php echo text($member['title'] ?? ''); ?></h3>
                <p class="text-[#d4a843] text-sm font-semibold"><?php echo text($member['subtitle'] ?? ''); ?></p>
                <p class="text-gray-500 text-sm mt-2 leading-relaxed"><?php echo text($member['description'] ?? ''); ?></p>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- Certificates -->
<?php if(!empty($certificates_list)): ?>
<section class="py-20">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="text-center mb-16 fade-up">
            <span class="section-label">Accreditations</span>
            <h2 class="section-title mt-3">Our Certificates</h2>
            <p class="section-subtitle">Licenses and certifications that demonstrate our commitment to quality and standards</p>
        </div>
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
            <?php foreach($certificates_list as $cert):
                $cert_imgs = [];
                if (!empty($cert['images'])) {
                    $cert_imgs = json_decode($cert['images'], true) ?? [];
                }
                $all_imgs = [];
                if ($cert['image_path']) $all_imgs[] = $cert['image_path'];
                foreach ($cert_imgs as $ci) { $all_imgs[] = $ci; }
            ?>
            <div class="bg-white rounded-xl border border-gray-100 overflow-hidden shadow-sm hover:shadow-lg transition-all duration-300 fade-up group">
                <?php if(count($all_imgs) > 1): ?>
                <div class="img-carousel h-52">
                    <div class="img-track">
                        <?php foreach($all_imgs as $ci):
                            $is_v = preg_match('/\.(mp4|webm|mov|avi)$/i', $ci);
                        ?>
                            <?php if($is_v): ?>
                            <video src="<?php echo img($ci) ?: ''; ?>" loading="lazy" muted playsinline></video>
                            <?php else: ?>
                            <img src="<?php echo img($ci) ?: ''; ?>" alt="<?php echo text($cert['title']); ?>" loading="lazy">
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php elseif(count($all_imgs) == 1):
                    $is_v = preg_match('/\.(mp4|webm|mov|avi)$/i', $all_imgs[0]);
                ?>
                    <?php if($is_v): ?>
                    <div class="h-52 overflow-hidden cursor-pointer" onclick="var v=this.querySelector('video');v.paused?v.play():v.pause()">
                        <video src="<?php echo img($all_imgs[0]); ?>" loading="lazy" muted playsinline class="w-full h-full object-cover"></video>
                    </div>
                    <?php else: ?>
                    <div class="h-52 overflow-hidden cursor-pointer" onclick="var img=this.querySelector('img');openLightbox([img],0)">
                        <img src="<?php echo img($all_imgs[0]); ?>" alt="<?php echo text($cert['title']); ?>" loading="lazy" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
                    </div>
                    <?php endif; ?>
                <?php else: ?>
                <div class="h-52 bg-gray-50 flex items-center justify-center">
                    <i class="fas fa-certificate text-gray-300 text-6xl"></i>
                </div>
                <?php endif; ?>
                <div class="p-5">
                    <h3 class="text-base font-bold text-gray-900 mb-1"><?php echo text($cert['title']); ?></h3>
                    <?php if($cert['issued_by']): ?>
                    <p class="text-[#d4a843] text-xs font-medium mb-2"><i class="fas fa-building mr-1"></i> <?php echo text($cert['issued_by']); ?></p>
                    <?php endif; ?>
                    <?php if($cert['description']): ?>
                    <p class="text-gray-500 text-xs leading-relaxed"><?php echo text($cert['description']); ?></p>
                    <?php endif; ?>
                    <div class="flex items-center gap-3 mt-3 text-xs text-gray-400">
                        <?php if($cert['issue_date']): ?>
                        <span><i class="far fa-calendar-alt mr-1"></i> Issued: <?php echo date('M Y', strtotime($cert['issue_date'])); ?></span>
                        <?php endif; ?>
                        <?php if($cert['expiry_date']): ?>
                        <span><i class="far fa-clock mr-1"></i> Expires: <?php echo date('M Y', strtotime($cert['expiry_date'])); ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<?php require_once 'footer.php'; ?>
