<?php
$page_title = 'Our Services';
require_once 'config.php';
require_once 'header.php';

$services_bg = img($services_hero['image_path'] ?? '');
?>
<section class="hero-section hero-section-sm">
    <?php if($services_bg): ?>
    <div class="hero-slide active" style="background-image: url('<?php echo $services_bg; ?>');"></div>
    <?php endif; ?>
    <div class="hero-overlay"></div>
    <div class="hero-content">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 w-full">
            <div class="max-w-3xl">
                <span class="hero-subtitle"><?php echo text($services_hero['subtitle'] ?? 'Our Services'); ?></span>
                <h1 class="hero-title"><?php echo text($services_hero['title'] ?? 'Our Services'); ?></h1>
                <?php if(!empty($services_hero['description'])): ?>
                <p class="hero-desc"><?php echo text($services_hero['description']); ?></p>
                <?php endif; ?>
                <a href="contact.php" class="btn-primary-custom pulse-glow">Get a Quote <i class="fas fa-arrow-right ml-2"></i></a>
            </div>
        </div>
    </div>
</section>

<!-- Services Intro -->
<?php if($services_intro): ?>
<section class="py-16">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-center fade-up">
        <h2 class="section-title"><?php echo text($services_intro['title'] ?? ''); ?></h2>
        <p class="text-gray-600 text-lg max-w-3xl mx-auto mt-4"><?php echo text($services_intro['description'] ?? ''); ?></p>
    </div>
</section>
<?php endif; ?>

<!-- All Services -->
<?php if(!empty($services_list)): ?>
<section class="pb-20">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-8">
            <?php foreach($services_list as $i => $svc):
                $svc_icon = $svc['icon'] ?? 'fa-cog';
            ?>
            <div class="service-card zoom-in">
                <?php
                $svc_all = [];
                if ($svc['image_path']) $svc_all[] = $svc['image_path'];
                if (!empty($svc['images'])) {
                    foreach (json_decode($svc['images'], true) ?? [] as $si) { $svc_all[] = $si; }
                }
                if (count($svc_all) > 0):
                    $is_vid = preg_match('/\.(mp4|webm|mov|avi)$/i', $svc_all[0]);
                ?>
                    <div style="position:relative;">
                        <?php if(count($svc_all) > 1): ?>
                        <div class="img-carousel">
                            <div class="img-track">
                                <?php foreach($svc_all as $sim):
                                    $pv = preg_match('/\.(mp4|webm|mov|avi)$/i', $sim);
                                ?>
                                    <?php if($pv): ?>
                                    <video src="<?php echo img($sim) ?: ''; ?>" loading="lazy" muted playsinline></video>
                                    <?php else: ?>
                                    <img src="<?php echo img($sim) ?: ''; ?>" alt="<?php echo text($svc['title'] ?? 'Service'); ?>" loading="lazy">
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php elseif($is_vid): ?>
                        <video class="service-img" src="<?php echo img($svc_all[0]) ?: ''; ?>" loading="lazy" muted playsinline style="cursor:pointer;" onclick="this.paused?this.play():this.pause()"></video>
                        <?php else: ?>
                        <img class="service-img" src="<?php echo img($svc_all[0]) ?: 'https://images.unsplash.com/photo-1504307651254-35680f356dfd?w=600'; ?>" alt="<?php echo text($svc['title'] ?? 'Service'); ?>" loading="lazy">
                        <?php endif; ?>
                        <div class="service-icon-badge">
                            <i class="fas <?php echo htmlspecialchars($svc_icon); ?>"></i>
                        </div>
                    </div>
                <?php else: ?>
                <div style="position:relative;">
                    <img class="service-img" src="https://images.unsplash.com/photo-1504307651254-35680f356dfd?w=600" alt="Service" loading="lazy">
                    <div class="service-icon-badge">
                        <i class="fas <?php echo htmlspecialchars($svc_icon); ?>"></i>
                    </div>
                </div>
                <?php endif; ?>
                <div class="p-6">
                    <div class="service-card-header">
                        <div class="service-icon-sm">
                            <i class="fas <?php echo htmlspecialchars($svc_icon); ?>"></i>
                        </div>
                        <h3 class="text-lg font-bold text-gray-900"><?php echo text($svc['title'] ?? ''); ?></h3>
                    </div>
                    <p class="text-gray-600 text-sm leading-relaxed mt-3"><?php echo text($svc['description'] ?? ''); ?></p>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- CTA -->
<?php $cta_title = $services_intro['button_text'] ?? 'Need a Construction Service?'; ?>
<?php $cta_desc = $services_intro['button_link'] ?? 'Contact us today for a free consultation and quote.'; ?>
<?php if(!empty($cta_title)): ?>
<section class="py-20" style="background: #0f172a;">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 text-center fade-up">
        <h2 class="text-3xl sm:text-4xl font-bold text-white mb-4"><?php echo text($cta_title); ?></h2>
        <p class="text-gray-400 text-lg mb-8"><?php echo text($cta_desc); ?></p>
        <a href="contact.php" class="btn-primary-custom">Get a Quote <i class="fas fa-arrow-right ml-2"></i></a>
    </div>
</section>
<?php endif; ?>

<?php require_once 'footer.php'; ?>
