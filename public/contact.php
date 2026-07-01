<?php
$page_title = 'Contact Us';
require_once 'config.php';
require_once 'header.php';

$contact_bg = img($contact_hero['image_path'] ?? '');
$ci = $contact_info['items'] ?? [];
?>
<section class="hero-section hero-section-sm">
    <?php if($contact_bg): ?>
    <div class="hero-slide active" style="background-image: url('<?php echo $contact_bg; ?>');"></div>
    <?php endif; ?>
    <div class="hero-overlay"></div>
    <div class="hero-content">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 w-full">
            <div class="max-w-3xl">
                <span class="hero-subtitle"><?php echo text($contact_hero['subtitle'] ?? 'Contact Us'); ?></span>
                <h1 class="hero-title"><?php echo text($contact_hero['title'] ?? 'Contact Us'); ?></h1>
                <?php if(!empty($contact_hero['description'])): ?>
                <p class="hero-desc"><?php echo text($contact_hero['description']); ?></p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<!-- Contact Section -->
<section class="py-20 lg:py-28">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid lg:grid-cols-2 gap-12">
            <!-- Info -->
            <div class="slide-right">
                <h2 class="section-title mb-8"><?php echo text($contact['title'] ?? 'Get In Touch'); ?></h2>
                <p class="text-gray-600 text-lg mb-10"><?php echo text($contact['description'] ?? ''); ?></p>
                <div class="space-y-6">
                    <?php foreach($ci as $item): ?>
                    <div class="flex items-start space-x-4">
                        <div class="w-12 h-12 bg-[#d4a843]/10 rounded-xl flex items-center justify-center flex-shrink-0">
                            <i class="fas <?php echo text($item['icon']); ?> text-[#d4a843]"></i>
                        </div>
                        <div>
                            <h4 class="text-gray-900 font-semibold mb-1"><?php echo text($item['title']); ?></h4>
                            <p class="text-gray-500"><?php echo text($item['value']); ?></p>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <!-- Form -->
            <div class="slide-left">
                <form class="bg-white rounded-2xl p-8 shadow-md" onsubmit="alert('Thank you for your message! We will get back to you soon.'); return false;">
                    <div class="grid sm:grid-cols-2 gap-4 mb-4">
                        <div>
                            <label class="text-sm font-medium text-gray-700 mb-1 block">Your Name *</label>
                            <input type="text" required class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-blue-500 focus:outline-none text-sm" placeholder="Enter your name">
                        </div>
                        <div>
                            <label class="text-sm font-medium text-gray-700 mb-1 block">Your Email *</label>
                            <input type="email" required class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-blue-500 focus:outline-none text-sm" placeholder="Enter your email">
                        </div>
                    </div>
                    <div class="mb-4">
                        <label class="text-sm font-medium text-gray-700 mb-1 block">Subject</label>
                        <input type="text" class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-blue-500 focus:outline-none text-sm" placeholder="Enter subject">
                    </div>
                    <div class="mb-6">
                        <label class="text-sm font-medium text-gray-700 mb-1 block">Message *</label>
                        <textarea rows="5" required class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-blue-500 focus:outline-none text-sm" placeholder="Write your message..."></textarea>
                    </div>
                    <button type="submit" class="btn-primary-custom w-full text-center">
                        Send Message <i class="fas fa-paper-plane ml-2"></i>
                    </button>
                </form>
            </div>
        </div>
    </div>
</section>

<?php require_once 'footer.php'; ?>
