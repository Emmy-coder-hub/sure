<?php
$page_title = 'Blog';
require_once 'config.php';

// Load blogs from database
$db_blogs = [];
try {
    $db_blogs = $pdo->query("SELECT * FROM blogs WHERE is_active = 1 ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $db_blogs = [];
}

// Fallback: load from homepage_content if no DB blogs
$blog_additional = json_decode($home_blog['additional_data'] ?? '{}', true);
$legacy_articles = $blog_additional['articles'] ?? [];

// Use DB blogs if available, otherwise fall back to legacy
$blog_articles = !empty($db_blogs) ? $db_blogs : [];

$view_id = isset($_GET['id']) ? intval($_GET['id']) : null;
$current_article = null;
if ($view_id !== null && !empty($blog_articles)) {
    foreach ($blog_articles as $ba) {
        if (intval($ba['id']) === $view_id) {
            $current_article = $ba;
            break;
        }
    }
}

require_once 'header.php';
?>

<section class="hero-section hero-section-sm">
    <div class="hero-slide active" style="background-image: url('<?php echo img($home_blog['image_path'] ?? ''); ?>');"></div>
    <div class="hero-overlay"></div>
    <div class="hero-content">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 w-full">
            <div class="max-w-3xl">
                <span class="hero-subtitle"><?php echo text($home_blog['subtitle'] ?? 'Blog'); ?></span>
                <h1 class="hero-title"><?php echo text($home_blog['title'] ?? 'Our Blog'); ?></h1>
                <?php if(!empty($home_blog['description']) && !$current_article): ?>
                <p class="hero-desc"><?php echo text($home_blog['description']); ?></p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<?php if($current_article): ?>

<!-- Single Article View -->
<section class="py-20 lg:py-28" style="background: #fff;">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
        <a href="blog.php" class="inline-flex items-center gap-2 text-sm text-[#0a0f1a] hover:text-[#162447] mb-8 font-medium transition">
            <i class="fas fa-arrow-left"></i> Back to Blog
        </a>
        <article>
            <?php if(!empty($current_article['image_path'])): ?>
            <div class="rounded-2xl overflow-hidden mb-8 shadow-lg">
                <img src="<?php echo img($current_article['image_path']); ?>" alt="<?php echo text($current_article['title'] ?? ''); ?>" class="w-full h-[300px] md:h-[450px] object-cover">
            </div>
            <?php endif; ?>
            <?php
            $article_images = json_decode($current_article['images'] ?? '[]', true) ?: [];
            if (!empty($article_images)):
            ?>
            <div class="grid grid-cols-2 md:grid-cols-3 gap-4 mb-8">
                <?php foreach($article_images as $aimg): ?>
                <div class="rounded-xl overflow-hidden shadow-md">
                    <img src="<?php echo img($aimg); ?>" alt="<?php echo text($current_article['title'] ?? ''); ?>" class="w-full h-48 object-cover hover:scale-105 transition-transform duration-300">
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <div class="flex items-center gap-4 mb-6">
                <span class="text-gray-400 text-sm"><i class="far fa-calendar-alt mr-1"></i> <?php echo date('F d, Y', strtotime($current_article['created_at'])); ?></span>
                <?php if(!empty($current_article['author'])): ?>
                <span class="text-gray-400 text-sm"><i class="fas fa-user mr-1"></i> <?php echo text($current_article['author']); ?></span>
                <?php endif; ?>
                <?php if(!empty($current_article['category'])): ?>
                <span class="inline-block bg-[#0a0f1a]/10 text-[#0a0f1a] text-xs font-semibold px-3 py-1 rounded-full"><?php echo text($current_article['category']); ?></span>
                <?php endif; ?>
            </div>
            <h1 class="text-3xl md:text-4xl font-bold text-gray-900 mb-6 leading-tight"><?php echo text($current_article['title'] ?? ''); ?></h1>
            <?php if(!empty($current_article['excerpt'])): ?>
            <p class="text-gray-500 text-lg leading-relaxed mb-8 italic"><?php echo text($current_article['excerpt']); ?></p>
            <?php endif; ?>
            <div class="prose prose-lg max-w-none text-gray-700 leading-relaxed">
                <?php echo nl($current_article['content'] ?? ''); ?>
            </div>
        </article>

        <div class="border-t border-gray-200 mt-12 pt-8">
            <a href="blog.php" class="btn-primary-custom inline-flex">
                <i class="fas fa-arrow-left mr-2"></i> Back to All Articles
            </a>
        </div>
    </div>
</section>

<?php else: ?>

<!-- Blog Listing -->
<section class="py-20 lg:py-28" style="background: #fff;">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <?php if(!empty($blog_articles)): ?>
        <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-8">
            <?php foreach($blog_articles as $ba): ?>
            <a href="blog.php?id=<?php echo $ba['id']; ?>" class="bg-white rounded-2xl border border-gray-200 overflow-hidden hover:shadow-lg transition-all duration-300 zoom-in block" style="text-decoration:none;">
                <?php if(!empty($ba['image_path'])): ?>
                <div class="h-52 overflow-hidden">
                    <img src="<?php echo img($ba['image_path']); ?>" alt="<?php echo text($ba['title'] ?? ''); ?>" class="w-full h-full object-cover hover:scale-105 transition-transform duration-300">
                </div>
                <?php else: ?>
                <div class="h-52 bg-gradient-to-br from-gray-100 to-gray-50 flex items-center justify-center">
                    <i class="fas fa-newspaper text-gray-300 text-5xl"></i>
                </div>
                <?php endif; ?>
                <div class="p-6">
                    <div class="flex items-center gap-3 mb-3">
                        <?php if(!empty($ba['category'])): ?>
                        <span class="inline-block bg-[#0a0f1a]/10 text-[#0a0f1a] text-xs font-semibold px-3 py-1 rounded-full"><?php echo text($ba['category']); ?></span>
                        <?php endif; ?>
                        <span class="text-gray-400 text-xs"><i class="far fa-calendar-alt mr-1"></i> <?php echo date('M d, Y', strtotime($ba['created_at'])); ?></span>
                    </div>
                    <h3 class="text-lg font-bold text-gray-900 mb-2 hover:text-[#0a0f1a] transition-colors"><?php echo text($ba['title'] ?? ''); ?></h3>
                    <p class="text-gray-500 text-sm leading-relaxed line-clamp-3"><?php echo text($ba['excerpt'] ?? ''); ?></p>
                    <span class="inline-flex items-center gap-1 text-[#0a0f1a] text-sm font-semibold mt-4">Read More <i class="fas fa-arrow-right text-xs"></i></span>
                </div>
            </a>
            <?php endforeach; ?>
        </div>
        <?php else: ?>
        <div style="text-align:center;padding:80px 0;">
            <i class="fas fa-newspaper" style="font-size:64px;color:#cbd5e1;display:block;margin-bottom:20px;"></i>
            <h2 class="text-2xl font-bold text-gray-900 mb-4">No Articles Yet</h2>
            <p class="text-gray-400 text-lg">Stay tuned for upcoming news and articles.</p>
        </div>
        <?php endif; ?>
    </div>
</section>

<?php endif; ?>

<?php require_once 'footer.php'; ?>