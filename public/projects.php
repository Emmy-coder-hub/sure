<?php
$page_title = 'Our Projects';
require_once 'config.php';
require_once 'header.php';

$projects_bg = img($projects_hero['image_path'] ?? '');
?>
<section class="hero-section hero-section-sm">
    <?php if($projects_bg): ?>
    <div class="hero-slide active" style="background-image: url('<?php echo $projects_bg; ?>');"></div>
    <?php endif; ?>
    <div class="hero-overlay"></div>
    <div class="hero-content">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 w-full">
            <div class="max-w-3xl">
                <span class="hero-subtitle"><?php echo text($projects_hero['subtitle'] ?? 'Our Projects'); ?></span>
                <h1 class="hero-title"><?php echo text($projects_hero['title'] ?? 'Our Projects'); ?></h1>
                <?php if(!empty($projects_hero['description'])): ?>
                <p class="hero-desc"><?php echo text($projects_hero['description']); ?></p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<!-- Intro -->
<?php if($projects_intro): ?>
<section class="py-16">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-center fade-up">
        <h2 class="section-title"><?php echo text($projects_intro['title'] ?? ''); ?></h2>
        <p class="text-gray-600 text-lg max-w-3xl mx-auto mt-4"><?php echo text($projects_intro['description'] ?? ''); ?></p>
    </div>
</section>
<?php endif; ?>

<!-- Projects List -->
<?php if(!empty($projects_list)): ?>
<section class="pb-20">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-8">
            <?php foreach($projects_list as $proj): ?>
            <div class="project-card zoom-in">
                <?php
                $proj_all = [];
                if ($proj['image_path']) $proj_all[] = $proj['image_path'];
                if (!empty($proj['images'])) {
                    foreach (json_decode($proj['images'], true) ?? [] as $pi) { $proj_all[] = $pi; }
                }
                if (count($proj_all) > 0):
                    $is_vid = preg_match('/\.(mp4|webm|mov|avi)$/i', $proj_all[0]);
                ?>
                    <?php if(count($proj_all) > 1): ?>
                    <div class="img-carousel">
                        <div class="img-track">
                            <?php foreach($proj_all as $pim):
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
                    <video class="project-img" src="<?php echo img($proj_all[0]) ?: ''; ?>" loading="lazy" muted playsinline style="cursor:pointer;" onclick="this.paused?this.play():this.pause()"></video>
                    <?php else: ?>
                    <img class="project-img" src="<?php echo img($proj_all[0]) ?: 'https://images.unsplash.com/photo-1487958449943-2429e8be8625?w=600'; ?>" alt="<?php echo text($proj['project_name'] ?? 'Project'); ?>" loading="lazy">
                    <?php endif; ?>
                <?php else: ?>
                <img class="project-img" src="https://images.unsplash.com/photo-1487958449943-2429e8be8625?w=600" alt="Project" loading="lazy">
                <?php endif; ?>
                <div class="p-6">
                    <div class="flex items-center gap-2 mb-3">
                        <span class="text-xs font-semibold px-2.5 py-1 rounded-full 
                            <?php echo $proj['status'] == 'completed' ? 'bg-green-100 text-green-700' : ($proj['status'] == 'ongoing' ? 'bg-blue-100 text-blue-700' : 'bg-yellow-100 text-yellow-700'); ?>">
                            <?php echo ucfirst($proj['status']); ?>
                        </span>
                        <span class="text-xs text-gray-400"><i class="far fa-calendar mr-1"></i> <?php echo date('M Y', strtotime($proj['start_date'] ?? $proj['created_at'])); ?></span>
                    </div>
                    <h3 class="text-lg font-bold text-gray-900 mb-2"><?php echo text($proj['project_name'] ?? ''); ?></h3>
                    <p class="text-gray-500 text-sm mb-3"><i class="fas fa-map-marker-alt mr-1"></i> <?php echo text($proj['location'] ?? ''); ?></p>
                    <p class="text-gray-600 text-sm leading-relaxed"><?php echo text(substr($proj['description'] ?? '', 0, 150)); ?>...</p>

                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php else: ?>
<section class="py-20">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-center">
        <i class="fas fa-building text-gray-300 text-6xl mb-4"></i>
        <h3 class="text-2xl font-bold text-gray-600">No projects yet</h3>
        <p class="text-gray-400 mt-2">Projects will appear here once added.</p>
    </div>
</section>
<?php endif; ?>

<?php require_once 'footer.php'; ?>
