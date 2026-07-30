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
                    <?php
                        $link = $item['link'] ?? '';
                        $value = $item['value'] ?? '';
                        $icon = $item['icon'] ?? 'fa-info-circle';
                        $title = $item['title'] ?? '';
                        $href = '';
                        if (!empty($link)) {
                            $href = $link;
                        } elseif (stripos($icon, 'phone') !== false || preg_match('/\+?\d{3}[\s\-]?\d{3}/', $value)) {
                            $href = 'tel:' . preg_replace('/[^\d+]/', '', $value);
                        } elseif (stripos($icon, 'envelope') !== false || stripos($icon, 'mail') !== false || filter_var($value, FILTER_VALIDATE_EMAIL)) {
                            $href = 'mailto:' . $value;
                        } elseif (stripos($icon, 'map') !== false || stripos($icon, 'location') !== false) {
                            $href = 'https://www.google.com/maps/search/' . urlencode($value);
                        } elseif (stripos($icon, 'instagram') !== false) {
                            $href = 'https://instagram.com/' . ltrim($value, '@/');
                        } elseif (stripos($icon, 'whatsapp') !== false) {
                            $digits = preg_replace('/[^\d]/', '', $value);
                            $href = 'https://wa.me/' . $digits;
                        } elseif (stripos($icon, 'globe') !== false || stripos($value, 'www.') !== false || stripos($value, 'http') !== false) {
                            $href = strpos($value, 'http') === 0 ? $value : 'https://' . $value;
                        }
                    ?>
                    <div class="flex items-start space-x-4">
                        <div class="w-12 h-12 bg-[#0a0f1a]/10 rounded-xl flex items-center justify-center flex-shrink-0">
                            <i class="fas <?php echo text($icon); ?> text-[#0a0f1a]"></i>
                        </div>
                        <div>
                            <h4 class="text-gray-900 font-semibold mb-1"><?php echo text($title); ?></h4>
                            <?php if(!empty($href)): ?>
                            <a href="<?php echo text($href); ?>" <?php echo (strpos($href, 'http') === 0) ? 'target="_blank"' : ''; ?> class="text-[#0a0f1a] hover:underline"><?php echo text($value); ?></a>
                            <?php else: ?>
                            <p class="text-gray-500"><?php echo text($value); ?></p>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <!-- Form -->
            <?php
            $cf_error = '';
            $cf_success = '';
            if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['contact_submit'])) {
                $cf_name = trim($_POST['cf_name'] ?? '');
                $cf_email = trim($_POST['cf_email'] ?? '');
                $cf_subject = trim($_POST['cf_subject'] ?? '');
                $cf_message = trim($_POST['cf_message'] ?? '');
                if (empty($cf_name) || empty($cf_email) || empty($cf_message)) {
                    $cf_error = 'Please fill in all required fields.';
                } elseif (!filter_var($cf_email, FILTER_VALIDATE_EMAIL)) {
                    $cf_error = 'Please enter a valid email address.';
                } else {
                    try {
                        $pdo->prepare("INSERT INTO contact_messages (name, email, subject, message) VALUES (?,?,?,?)")->execute([$cf_name, $cf_email, $cf_subject, $cf_message]);
                        $cf_success = 'Thank you for your message! We will get back to you soon.';
                    } catch (Exception $e) {
                        $cf_error = 'Failed to send message. Please try again.';
                    }
                }
            }
            ?>
            <div class="slide-left">
                <form class="bg-white rounded-2xl p-8 shadow-md" method="POST">
                    <?php if($cf_error): ?><div style="padding:10px 14px;background:#fee2e2;color:#991b1b;border-radius:8px;margin-bottom:16px;font-size:13px;"><?php echo htmlspecialchars($cf_error); ?></div><?php endif; ?>
                    <?php if($cf_success): ?><div style="padding:10px 14px;background:#d1fae5;color:#065f46;border-radius:8px;margin-bottom:16px;font-size:13px;"><?php echo htmlspecialchars($cf_success); ?></div><?php endif; ?>
                    <div class="grid sm:grid-cols-2 gap-4 mb-4">
                        <div>
                            <label class="text-sm font-medium text-gray-700 mb-1 block">Your Name *</label>
                            <input type="text" name="cf_name" required class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-blue-500 focus:outline-none text-sm" placeholder="Enter your name">
                        </div>
                        <div>
                            <label class="text-sm font-medium text-gray-700 mb-1 block">Your Email *</label>
                            <input type="email" name="cf_email" required class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-blue-500 focus:outline-none text-sm" placeholder="Enter your email">
                        </div>
                    </div>
                    <div class="mb-4">
                        <label class="text-sm font-medium text-gray-700 mb-1 block">Subject</label>
                        <input type="text" name="cf_subject" class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-blue-500 focus:outline-none text-sm" placeholder="Enter subject">
                    </div>
                    <div class="mb-6">
                        <label class="text-sm font-medium text-gray-700 mb-1 block">Message *</label>
                        <textarea rows="5" name="cf_message" required class="w-full px-4 py-3 rounded-xl border border-gray-200 focus:border-blue-500 focus:outline-none text-sm" placeholder="Write your message..."></textarea>
                    </div>
                    <button type="submit" name="contact_submit" class="btn-primary-custom w-full text-center">
                        Send Message <i class="fas fa-paper-plane ml-2"></i>
                    </button>
                </form>
            </div>
        </div>
    </div>
</section>

<?php require_once 'footer.php'; ?>
