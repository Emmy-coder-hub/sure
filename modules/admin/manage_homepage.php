<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../config/db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header("Location: ../../auth/login.php");
    exit();
}

$database = new Database();
$db = $database->getConnection();

$error = '';
$success = '';
$active_tab = $_GET['tab'] ?? 'home';

// Create deleted_sections table if not exists
$db->exec("CREATE TABLE IF NOT EXISTS deleted_sections (
    id INT AUTO_INCREMENT PRIMARY KEY,
    content_type VARCHAR(50) NOT NULL DEFAULT 'homepage',
    section_key VARCHAR(100) DEFAULT '',
    title VARCHAR(255) DEFAULT '',
    subtitle VARCHAR(255) DEFAULT '',
    description TEXT,
    image_path VARCHAR(500),
    button_text VARCHAR(255) DEFAULT '',
    button_link VARCHAR(500) DEFAULT '',
    additional_data TEXT,
    raw_data TEXT,
    is_active TINYINT(1) DEFAULT 1,
    sort_order INT DEFAULT 0,
    original_tab VARCHAR(50) DEFAULT 'home',
    deleted_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
try { $db->exec("ALTER TABLE deleted_sections ADD COLUMN content_type VARCHAR(50) NOT NULL DEFAULT 'homepage' AFTER id"); } catch (Exception $e) {}
try { $db->exec("ALTER TABLE deleted_sections ADD COLUMN raw_data TEXT AFTER additional_data"); } catch (Exception $e) {}
try { $db->exec("ALTER TABLE deleted_sections ADD COLUMN original_tab VARCHAR(50) DEFAULT 'home' AFTER sort_order"); } catch (Exception $e) {}
try { $db->exec("ALTER TABLE deleted_sections ADD COLUMN deleted_at DATETIME DEFAULT CURRENT_TIMESTAMP AFTER original_tab"); } catch (Exception $e) {}

if (isset($_GET['delete_section']) && $_GET['delete_section'] !== '') {
    $del_key = $_GET['delete_section'];
    $sel = $db->prepare("SELECT * FROM homepage_content WHERE section_key = ?");
    $sel->execute([$del_key]);
    $row = $sel->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        $page_map_del = [
            'hero' => 'home', 'stats' => 'home', 'home_projects_title' => 'home', 'home_about_short' => 'home', 'home_about_us' => 'home', 'home_blog' => 'home',
            'about' => 'about', 'about_hero' => 'about', 'about_mission' => 'about', 'about_vision' => 'about',
            'about_values' => 'about', 'about_team_title' => 'about', 'about_history' => 'about',
            'projects_hero' => 'projects', 'projects_intro' => 'projects',
            'contact' => 'contact', 'contact_hero' => 'contact', 'contact_info' => 'contact',
            'footer_content' => 'site', 'site_social' => 'site'
        ];
        $orig_tab = $page_map_del[$del_key] ?? 'home';
        if (strpos($del_key, 'team_member') === 0) $orig_tab = 'about';
        $ins = $db->prepare("INSERT INTO deleted_sections (content_type, section_key, title, subtitle, description, image_path, button_text, button_link, additional_data, is_active, sort_order, original_tab) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $ins->execute([
            'homepage', $row['section_key'], $row['title'], $row['subtitle'], $row['description'],
            $row['image_path'], $row['button_text'], $row['button_link'],
            $row['additional_data'], $row['is_active'], $row['sort_order'], $orig_tab
        ]);
        $db->prepare("DELETE FROM homepage_content WHERE section_key = ?")->execute([$del_key]);
    }
    header("Location: manage_homepage.php?tab=" . urlencode($active_tab) . "&deleted=1");
    exit();
}

// Restore a deleted section
if (isset($_GET['restore_section']) && $_GET['restore_section'] !== '') {
    $rest_id = intval($_GET['restore_section']);
    $sel = $db->prepare("SELECT * FROM deleted_sections WHERE id = ?");
    $sel->execute([$rest_id]);
    $del_row = $sel->fetch(PDO::FETCH_ASSOC);
    if ($del_row) {
        $ctype = $del_row['content_type'] ?? 'homepage';
        if ($ctype === 'homepage') {
            $check = $db->prepare("SELECT id FROM homepage_content WHERE section_key = ?");
            $check->execute([$del_row['section_key']]);
            if ($check->fetch()) {
                $db->prepare("UPDATE homepage_content SET title=?, subtitle=?, description=?, image_path=?, button_text=?, button_link=?, additional_data=?, is_active=?, sort_order=? WHERE section_key=?")
                    ->execute([$del_row['title'], $del_row['subtitle'], $del_row['description'], $del_row['image_path'], $del_row['button_text'], $del_row['button_link'], $del_row['additional_data'], $del_row['is_active'], $del_row['sort_order'], $del_row['section_key']]);
            } else {
                $db->prepare("INSERT INTO homepage_content (section_key, title, subtitle, description, image_path, button_text, button_link, additional_data, is_active, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                    ->execute([$del_row['section_key'], $del_row['title'], $del_row['subtitle'], $del_row['description'], $del_row['image_path'], $del_row['button_text'], $del_row['button_link'], $del_row['additional_data'], $del_row['is_active'], $del_row['sort_order']]);
            }
        } elseif ($ctype === 'service') {
            $raw = json_decode($del_row['raw_data'] ?? '{}', true) ?: [];
            $db->prepare("INSERT INTO services (title, description, icon, image_path, images, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?, ?)")
                ->execute([$del_row['title'], $del_row['description'], $raw['icon'] ?? 'fa-cog', $del_row['image_path'], $raw['images'] ?? '', $del_row['sort_order'], $del_row['is_active']]);
        } elseif ($ctype === 'certificate') {
            $raw = json_decode($del_row['raw_data'] ?? '{}', true) ?: [];
            $db->prepare("INSERT INTO certificates (title, description, image_path, images, issued_by, issue_date, expiry_date, is_active, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$del_row['title'], $del_row['description'], $del_row['image_path'], $raw['images'] ?? '', $raw['issued_by'] ?? '', $raw['issue_date'] ?? null, $raw['expiry_date'] ?? null, $del_row['is_active'], $del_row['sort_order']]);
        } elseif ($ctype === 'testimonial') {
            $raw = json_decode($del_row['raw_data'] ?? '{}', true) ?: [];
            $db->prepare("INSERT INTO testimonials (name, position, company, content, rating, image_path, sort_order, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$raw['name'] ?? '', $raw['position'] ?? '', $raw['company'] ?? '', $del_row['description'], $raw['rating'] ?? 5, $del_row['image_path'], $del_row['sort_order'], $del_row['is_active']]);
        } elseif ($ctype === 'contact_message') {
            $raw = json_decode($del_row['raw_data'] ?? '{}', true) ?: [];
            $db->prepare("INSERT INTO contact_messages (name, email, subject, message, is_read) VALUES (?, ?, ?, ?, ?)")
                ->execute([$raw['name'] ?? '', $raw['email'] ?? '', $raw['subject'] ?? '', $del_row['description'], $raw['is_read'] ?? 0]);
        }
        $db->prepare("DELETE FROM deleted_sections WHERE id = ?")->execute([$rest_id]);
    }
    header("Location: manage_homepage.php?tab=deleted&restored=1");
    exit();
}

// Permanently delete
if (isset($_GET['permanent_delete']) && $_GET['permanent_delete'] !== '') {
    $perm_id = intval($_GET['permanent_delete']);
    $db->prepare("DELETE FROM deleted_sections WHERE id = ?")->execute([$perm_id]);
    header("Location: manage_homepage.php?tab=deleted&permdeleted=1");
    exit();
}

$upload_dir = '../../uploads/homepage/';
if (!is_dir($upload_dir)) {
    mkdir($upload_dir, 0777, true);
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $section_key = $_POST['section_key'] ?? '';

    $title = trim($_POST['title'] ?? '');
    $subtitle = trim($_POST['subtitle'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $button_text = trim($_POST['button_text'] ?? '');
    $button_link = trim($_POST['button_link'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    // Handle JSON data
    $additional_data = null;
    $existing_row = $db->prepare("SELECT additional_data FROM homepage_content WHERE section_key=?");
    $existing_row->execute([$section_key]);
    $existing_data_raw = $existing_row->fetchColumn() ?: '{}';
    $existing_data = json_decode($existing_data_raw, true) ?: [];

    if ($section_key == 'hero') {
        $hero_items = [];
        $raw = $existing_data['images'] ?? [];
        foreach ($raw as $item) {
            if (is_string($item)) {
                $hero_items[] = ['path' => $item, 'text' => ''];
            } else {
                $hero_items[] = $item;
            }
        }
        if (isset($_FILES['hero_gallery'])) {
            $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $cnt = count($_FILES['hero_gallery']['name']);
            for ($i = 0; $i < $cnt; $i++) {
                if ($_FILES['hero_gallery']['error'][$i] == 0) {
                    $ext = strtolower(pathinfo($_FILES['hero_gallery']['name'][$i], PATHINFO_EXTENSION));
                    if (in_array($ext, $allowed)) {
                        $filename = 'hero_gallery_' . time() . '_' . $i . '.' . $ext;
                        if (move_uploaded_file($_FILES['hero_gallery']['tmp_name'][$i], $upload_dir . $filename)) {
                            $hero_items[] = ['path' => 'uploads/homepage/' . $filename, 'text' => ''];
                        }
                    }
                }
            }
        }
        $img_texts = $_POST['hero_img_text'] ?? [];
        foreach ($img_texts as $idx => $txt) {
            if (isset($hero_items[$idx])) {
                $hero_items[$idx]['text'] = trim($txt);
            }
        }
        $remove_imgs = array_filter(array_map('trim', explode(',', $_POST['removed_hero_imgs'] ?? '')));
        $hero_items = array_values(array_filter($hero_items, function($v) use ($remove_imgs) {
            return !in_array($v['path'], $remove_imgs);
        }));
        $taglines = $_POST['hero_tagline'] ?? [];
        $taglines = array_values(array_filter($taglines, function($v) { return trim($v) !== ''; }));
        $additional_data = json_encode(['images' => $hero_items, 'taglines' => $taglines]);
    } elseif ($section_key == 'stats') {
        $additional_data = json_encode([
            'projects_done' => intval($_POST['stat_projects'] ?? 0),
            'years_experience' => intval($_POST['stat_years'] ?? 0),
            'workers' => intval($_POST['stat_workers'] ?? 0),
            'happy_clients' => intval($_POST['stat_clients'] ?? 0)
        ]);
    } elseif ($section_key == 'about_values') {
        $titles = $_POST['val_title'] ?? [];
        $icons = $_POST['val_icon'] ?? [];
        $descs = $_POST['val_desc'] ?? [];
        $values = [];
        foreach ($titles as $i => $t) {
            if (trim($t)) {
                $values[] = [
                    'icon' => trim($icons[$i] ?? 'fa-shield-alt'),
                    'title' => trim($t),
                    'desc' => trim($descs[$i] ?? '')
                ];
            }
        }
        $additional_data = json_encode(['values' => $values]);
    } elseif ($section_key == 'contact_info') {
        $cit = $_POST['ci_title'] ?? [];
        $cii = $_POST['ci_icon'] ?? [];
        $civ = $_POST['ci_value'] ?? [];
        $cil = $_POST['ci_link'] ?? [];
        $items = [];
        foreach ($cit as $i => $t) {
            if (trim($t)) {
                $items[] = [
                    'icon' => trim($cii[$i] ?? 'fa-info'),
                    'title' => trim($t),
                    'value' => trim($civ[$i] ?? ''),
                    'link' => trim($cil[$i] ?? '')
                ];
            }
        }
        $additional_data = json_encode(['items' => $items]);
    } elseif ($section_key == 'site_social') {
        $s_platforms = $_POST['social_platform'] ?? [];
        $s_urls = $_POST['social_url'] ?? [];
        $s_icons = $_POST['social_icon'] ?? [];
        $links = [];
        foreach ($s_platforms as $i => $p) {
            if (trim($p)) {
                $links[] = [
                    'platform' => trim($p),
                    'url' => trim($s_urls[$i] ?? '#'),
                    'icon' => trim($s_icons[$i] ?? 'fab fa-globe')
                ];
            }
        }
        $additional_data = json_encode(['links' => $links]);
    } elseif ($section_key == 'about_history') {
        $h_titles = $_POST['hist_title'] ?? [];
        $h_descs = $_POST['hist_desc'] ?? [];
        $entries = [];
        foreach ($h_titles as $i => $t) {
            if (trim($t)) {
                $entries[] = ['title' => trim($t), 'description' => trim($h_descs[$i] ?? '')];
            }
        }
        $additional_data = json_encode(['entries' => $entries]);

    } elseif ($section_key == 'home_blog') {
        $b_titles = $_POST['blog_title'] ?? [];
        $b_descs = $_POST['blog_desc'] ?? [];
        $b_dates = $_POST['blog_date'] ?? [];
        $b_img_paths = $_POST['blog_img_path'] ?? [];
        $b_authors = $_POST['blog_author'] ?? [];
        $b_categories = $_POST['blog_category'] ?? [];
        $b_contents = $_POST['blog_content'] ?? [];
        $articles = [];
        $blog_upload = '../../uploads/homepage/';
        if (!is_dir($blog_upload)) mkdir($blog_upload, 0777, true);
        foreach ($b_titles as $i => $t) {
            if (trim($t) !== '') {
                $img_path = trim($b_img_paths[$i] ?? '');
                if (isset($_FILES['blog_image']) && isset($_FILES['blog_image']['name'][$i]) && $_FILES['blog_image']['error'][$i] == 0) {
                    $ext = strtolower(pathinfo($_FILES['blog_image']['name'][$i], PATHINFO_EXTENSION));
                    if (in_array($ext, ['jpg','jpeg','png','gif','webp'])) {
                        $fn = 'blog_' . time() . '_' . $i . '.' . $ext;
                        if (move_uploaded_file($_FILES['blog_image']['tmp_name'][$i], $blog_upload . $fn)) {
                            $img_path = 'uploads/homepage/' . $fn;
                        }
                    }
                }
                $articles[] = [
                    'title' => trim($t),
                    'description' => trim($b_descs[$i] ?? ''),
                    'date' => trim($b_dates[$i] ?? ''),
                    'image' => $img_path,
                    'author' => trim($b_authors[$i] ?? ''),
                    'category' => trim($b_categories[$i] ?? ''),
                    'content' => trim($b_contents[$i] ?? '')
                ];
            }
        }
        $additional_data = json_encode(['articles' => $articles]);

    } elseif ($section_key == 'footer_content') {
        $fl_titles = $_POST['fl_title'] ?? [];
        $fl_urls = $_POST['fl_url'] ?? [];
        $useful_links = [];
        foreach ($fl_titles as $i => $t) {
            if (trim($t)) {
                $useful_links[] = ['title' => trim($t), 'url' => trim($fl_urls[$i] ?? '#')];
            }
        }
        $title = trim($_POST['footer_company'] ?? '');
        $additional_data = json_encode([
            'company_name' => trim($_POST['footer_company'] ?? ''),
            'copyright' => trim($_POST['footer_copyright'] ?? ''),
            'address' => trim($_POST['fc_address'] ?? ''),
            'stats' => [
                'completed_projects' => trim($_POST['stat_projects'] ?? '150+'),
                'safety_incidents' => trim($_POST['stat_safety'] ?? 'Zero'),
                'years_experience' => trim($_POST['stat_years'] ?? '8'),
                'satisfied_clients' => trim($_POST['stat_clients'] ?? '50+')
            ],
            'description' => trim($_POST['description'] ?? ''),
            'useful_links' => $useful_links,
            'contact' => [
                'location' => trim($_POST['fc_location'] ?? ''),
                'country' => trim($_POST['fc_country'] ?? ''),
                'phone' => trim($_POST['fc_phone'] ?? ''),
                'email' => trim($_POST['fc_email'] ?? ''),
                'instagram' => trim($_POST['fc_instagram'] ?? ''),
                'website' => trim($_POST['fc_website'] ?? '')
            ],
            'fab' => [
                'instagram' => trim($_POST['fab_instagram'] ?? ''),
                'whatsapp' => trim($_POST['fab_whatsapp'] ?? ''),
                'phone' => trim($_POST['fab_phone'] ?? '')
            ]
        ]);
    }

    // Gallery images for generic sections
    if (!in_array($section_key, ['hero', 'stats', 'about_values', 'contact_info', 'site_social', 'footer_content', 'about_history'])) {
        $gallery_items = $existing_data['images'] ?? [];
        if (isset($_FILES['section_gallery'])) {
            $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $cnt = count($_FILES['section_gallery']['name']);
            for ($i = 0; $i < $cnt; $i++) {
                if ($_FILES['section_gallery']['error'][$i] == 0) {
                    $ext = strtolower(pathinfo($_FILES['section_gallery']['name'][$i], PATHINFO_EXTENSION));
                    if (in_array($ext, $allowed)) {
                        $filename = $section_key . '_gallery_' . time() . '_' . $i . '.' . $ext;
                        if (move_uploaded_file($_FILES['section_gallery']['tmp_name'][$i], $upload_dir . $filename)) {
                            $gallery_items[] = 'uploads/homepage/' . $filename;
                        }
                    }
                }
            }
        }
        $removed = $_POST['removed_section_imgs'] ?? '';
        $remove_gal = is_array($removed) ? array_filter(array_map('trim', $removed)) : array_filter(array_map('trim', explode(',', $removed)));
        $gallery_items = array_values(array_filter($gallery_items, function($v) use ($remove_gal) {
            return !in_array($v, $remove_gal);
        }));
        $existing_data['images'] = $gallery_items;
        $additional_data = json_encode($existing_data);
    }

    // Image upload or URL
    $image_path = null;
    $image_url = trim($_POST['image_url'] ?? '');

    if (isset($_FILES['image']) && $_FILES['image']['error'] == 0) {
        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $ext = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, $allowed)) {
            $filename = $section_key . '_' . time() . '.' . $ext;
            if (move_uploaded_file($_FILES['image']['tmp_name'], $upload_dir . $filename)) {
                $image_path = 'uploads/homepage/' . $filename;
            } else {
                $error = "Failed to upload image";
            }
        } else {
            $error = "Invalid image format. Allowed: jpg, jpeg, png, gif, webp";
        }
    } elseif (!empty($image_url)) {
        $image_path = $image_url;
    }

    if (!$image_path) {
        $tmp = $db->prepare("SELECT image_path FROM homepage_content WHERE section_key=?");
        $tmp->execute([$section_key]);
        $current_row = $tmp->fetch(PDO::FETCH_ASSOC);
        $current_image = $current_row['image_path'] ?? null;
    } else {
        $current_image = $image_path;
    }

    if (empty($error)) {
        $stmt = $db->prepare("UPDATE homepage_content SET title=?, subtitle=?, description=?, image_path=?, button_text=?, button_link=?, additional_data=?, is_active=? WHERE section_key=?");
        $stmt->execute([$title, $subtitle, $description, $current_image, $button_text, $button_link, $additional_data, $is_active, $section_key]);
        $success = "Section updated successfully!";
    }
}

// Get all sections
$all_sections = $db->query("SELECT * FROM homepage_content ORDER BY sort_order ASC")->fetchAll(PDO::FETCH_ASSOC);

// Ensure home_about_us section exists
$check_aus = $db->prepare("SELECT id FROM homepage_content WHERE section_key = 'home_about_us'");
$check_aus->execute();
if (!$check_aus->fetch()) {
    $db->exec("INSERT INTO homepage_content (section_key, title, subtitle, description, button_text, button_link, is_active, sort_order) VALUES ('home_about_us', 'About Us', 'about us', '', 'Learn More', 'about.php', 1, 2)");
    $all_sections = $db->query("SELECT * FROM homepage_content ORDER BY sort_order ASC")->fetchAll(PDO::FETCH_ASSOC);
}

// Ensure home_blog section exists
$check_blog = $db->prepare("SELECT id FROM homepage_content WHERE section_key = 'home_blog'");
$check_blog->execute();
if (!$check_blog->fetch()) {
    $db->exec("INSERT INTO homepage_content (section_key, title, subtitle, is_active, sort_order) VALUES ('home_blog', 'Latest articles updated daily', 'company news', 1, 9)");
    $all_sections = $db->query("SELECT * FROM homepage_content ORDER BY sort_order ASC")->fetchAll(PDO::FETCH_ASSOC);
}

// Group by page
$sections_by_page = [
    'home' => [],
    'about' => [],
    'projects' => [],
    'contact' => [],
    'blog' => [],
    'site' => []
];

// Fetch services count & certificates count for the new tabs
$services_count = $db->query("SELECT COUNT(*) FROM services")->fetchColumn();
try {
    $certificates_count = $db->query("SELECT COUNT(*) FROM certificates")->fetchColumn();
} catch (Exception $e) {
    $certificates_count = 0;
}
$testimonials_count = $db->query("SELECT COUNT(*) FROM testimonials")->fetchColumn();
$contact_messages_count = $db->query("SELECT COUNT(*) FROM contact_messages")->fetchColumn();
try {
    $blogs_count = $db->query("SELECT COUNT(*) FROM blogs")->fetchColumn();
} catch (Exception $e) {
    $blogs_count = 0;
}

// Blog CRUD
$blog_error = '';
$blog_success = '';
$blog_upload_dir = '../../uploads/blogs/';
if (!is_dir($blog_upload_dir)) @mkdir($blog_upload_dir, 0777, true);

try {
    $db->exec("CREATE TABLE IF NOT EXISTS blogs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(255) NOT NULL,
        excerpt TEXT,
        content LONGTEXT,
        category VARCHAR(100),
        author VARCHAR(255),
        image_path VARCHAR(500),
        images TEXT,
        is_active TINYINT(1) DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
} catch (Exception $e) {}

if (isset($_GET['blog_delete']) && is_numeric($_GET['blog_delete'])) {
    $del_id = intval($_GET['blog_delete']);
    try {
        $sel = $db->prepare("SELECT image_path FROM blogs WHERE id = ?");
        $sel->execute([$del_id]);
        $row = $sel->fetch(PDO::FETCH_ASSOC);
        if ($row && $row['image_path'] && file_exists('../../' . $row['image_path'])) {
            @unlink('../../' . $row['image_path']);
        }
        $db->prepare("DELETE FROM blogs WHERE id = ?")->execute([$del_id]);
        $blog_success = "Blog deleted.";
    } catch (Exception $e) {
        $blog_error = $e->getMessage();
    }
    header("Location: manage_homepage.php?tab=blogs&msg=" . urlencode($blog_success ?: $blog_error));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['blog_save'])) {
    $bid = $_POST['blog_id'] ?? '';
    $btitle = trim($_POST['blog_title'] ?? '');
    $bexcerpt = trim($_POST['blog_excerpt'] ?? '');
    $bcontent = trim($_POST['blog_content'] ?? '');
    $bcategory = trim($_POST['blog_category'] ?? '');
    $bauthor = trim($_POST['blog_author'] ?? '');
    $bactive = isset($_POST['blog_is_active']) ? 1 : 0;

    if (empty($btitle)) {
        $blog_error = "Blog title is required.";
    } else {
        $bimage = null;
        $bimages = [];
        $allowed = ['jpg','jpeg','png','gif','webp'];

        if (isset($_FILES['blog_images']) && !empty($_FILES['blog_images']['name'][0])) {
            foreach ($_FILES['blog_images']['name'] as $i => $name) {
                if ($_FILES['blog_images']['error'][$i] == 0) {
                    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                    if (in_array($ext, $allowed)) {
                        $fn = 'blog_' . time() . '_' . mt_rand(100,999) . '_' . $i . '.' . $ext;
                        if (move_uploaded_file($_FILES['blog_images']['tmp_name'][$i], $blog_upload_dir . $fn)) {
                            $path = 'uploads/blogs/' . $fn;
                            $bimages[] = $path;
                            if ($bimage === null) $bimage = $path;
                        }
                    }
                }
            }
        }

        // Keep existing images if no new ones uploaded
        if ($bid && empty($bimages)) {
            $sel = $db->prepare("SELECT image_path, images FROM blogs WHERE id = ?");
            $sel->execute([$bid]);
            $existing = $sel->fetch(PDO::FETCH_ASSOC);
            if ($existing) {
                $bimage = $existing['image_path'];
                $bimages = json_decode($existing['images'] ?? '[]', true) ?: [];
            }
        }

        $bimages_json = !empty($bimages) ? json_encode($bimages) : null;

        try {
            if ($bid) {
                $q = "UPDATE blogs SET title=?, excerpt=?, content=?, category=?, author=?, is_active=?";
                $p = [$btitle, $bexcerpt, $bcontent, $bcategory, $bauthor, $bactive];
                if ($bimage) { $q .= ", image_path=?"; $p[] = $bimage; }
                if ($bimages_json !== null) { $q .= ", images=?"; $p[] = $bimages_json; }
                $q .= " WHERE id=?";
                $p[] = $bid;
                $db->prepare($q)->execute($p);
                $blog_success = "Blog updated.";
            } else {
                $q = "INSERT INTO blogs (title, excerpt, content, category, author, is_active";
                $v = "?,?,?,?,?,?";
                $p = [$btitle, $bexcerpt, $bcontent, $bcategory, $bauthor, $bactive];
                if ($bimage) { $q .= ", image_path"; $p[] = $bimage; $v .= ",?"; }
                if ($bimages_json) { $q .= ", images"; $p[] = $bimages_json; $v .= ",?"; }
                $q .= ") VALUES ($v)";
                $db->prepare($q)->execute($p);
                $blog_success = "Blog created.";
            }
        } catch (Exception $e) {
            $blog_error = $e->getMessage();
        }
    }
    header("Location: manage_homepage.php?tab=blogs&msg=" . urlencode($blog_success ?: $blog_error));
    exit;
}

$all_blogs = [];
try {
    $all_blogs = $db->query("SELECT * FROM blogs ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {}

if (isset($_GET['msg'])) {
    $m = $_GET['msg'];
    if (strpos($m, 'deleted') !== false || strpos($m, 'created') !== false || strpos($m, 'updated') !== false) {
        $blog_success = $m;
    } else {
        $blog_error = $m;
    }
}
$deleted_count = $db->query("SELECT COUNT(*) FROM deleted_sections")->fetchColumn();
$deleted_sections_list = $db->query("SELECT * FROM deleted_sections ORDER BY deleted_at DESC")->fetchAll(PDO::FETCH_ASSOC);

$page_map = [
    'hero' => 'home', 'stats' => 'home', 'home_projects_title' => 'home', 'home_about_short' => 'home', 'home_about_us' => 'home',
    'home_blog' => 'blog',
    'about' => 'about', 'about_hero' => 'about', 'about_mission' => 'about', 'about_vision' => 'about',
    'about_values' => 'about', 'about_team_title' => 'about', 'about_history' => 'about',
    'projects_hero' => 'projects', 'projects_intro' => 'projects',
    'contact' => 'contact', 'contact_hero' => 'contact', 'contact_info' => 'contact',
    'footer_content' => 'site', 'site_social' => 'site'
];

// Team members and services span multiple sections, put them where appropriate
foreach ($all_sections as $s) {
    $key = $s['section_key'];
    if (strpos($key, 'team_member') === 0) {
        $sections_by_page['about'][] = $s;
    } else {
        $page = $page_map[$key] ?? 'home';
        $sections_by_page[$page][] = $s;
    }
}

$page_title = 'Manage Website';
include '../../includes/header.php';
include '../../includes/sidebar.php';
?>

<style>
.manage-wrap { max-width: 960px; margin: 0 auto; }

.tabs { display: flex; gap: 4px; margin-bottom: 24px; background: #fff; border-radius: 12px; padding: 4px; box-shadow: 0 1px 3px rgba(0,0,0,0.08); overflow-x: auto; }
.tab-btn { padding: 10px 20px; border: none; background: none; cursor: pointer; font-size: 14px; font-weight: 500; color: #64748b; border-radius: 8px; transition: all 0.15s; white-space: nowrap; }
.tab-btn:hover { background: #f1f5f9; color: #1e293b; }
.tab-btn.active { background: #0f2b4a; color: #fff; }

.section-card { background: #fff; border-radius: 12px; box-shadow: 0 1px 3px rgba(0,0,0,0.08); margin-bottom: 16px; overflow: hidden; }
.section-card-header { background: #f8fafc; padding: 14px 20px; border-bottom: 1px solid #e2e8f0; display: flex; align-items: center; justify-content: space-between; cursor: pointer; }
.section-card-header h3 { font-size: 15px; font-weight: 600; color: #1e293b; margin: 0; }
.section-card-body { padding: 20px; display: none; }
.section-card-body.open { display: block; }

.form-group { margin-bottom: 16px; }
.form-group label { display: block; font-size: 13px; font-weight: 500; color: #374151; margin-bottom: 4px; }
.form-group .form-control { width: 100%; padding: 10px 12px; border: 1px solid #d1d5db; border-radius: 8px; font-size: 14px; transition: border-color 0.15s; }
.form-group .form-control:focus { border-color: #0f2b4a; outline: none; box-shadow: 0 0 0 2px rgba(26,60,94,0.1); }
.form-group textarea.form-control { resize: vertical; min-height: 80px; }

.current-image { width: 160px; height: 100px; object-fit: cover; border-radius: 8px; border: 1px solid #e2e8f0; }
.img-wrap { display: flex; align-items: flex-start; gap: 16px; flex-wrap: wrap; }

.toggle-row { display: flex; justify-content: space-between; align-items: center; padding-top: 12px; border-top: 1px solid #f1f5f9; }
.toggle-label { display: flex; align-items: center; gap: 10px; cursor: pointer; font-size: 13px; }
.toggle-label input[type="checkbox"] { width: 18px; height: 18px; accent-color: #0f2b4a; }

.btn-save { background: #0f2b4a; color: #fff; padding: 10px 24px; border: none; border-radius: 8px; font-size: 14px; font-weight: 500; cursor: pointer; transition: background 0.15s; }
.btn-save:hover { background: #0f2a44; }

.btn-add { background: #e2e8f0; color: #475569; padding: 8px 16px; border: none; border-radius: 8px; font-size: 13px; cursor: pointer; transition: all 0.15s; }
.btn-add:hover { background: #cbd5e1; }

.repeater-item { background: #f8fafc; border-radius: 8px; padding: 12px; margin-bottom: 8px; border: 1px solid #e2e8f0; }
.repeater-item .row { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-bottom: 8px; }
.repeater-item .row-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 8px; }
.repeater-item .row-4 { display: grid; grid-template-columns: 1fr 1fr 1fr 1fr; gap: 8px; }
.repeater-item input, .repeater-item textarea { width: 100%; padding: 8px 10px; border: 1px solid #d1d5db; border-radius: 6px; font-size: 13px; }
.repeater-item .remove-btn { background: #fee2e2; color: #ef4444; border: none; border-radius: 6px; padding: 4px 10px; font-size: 12px; cursor: pointer; }

.alert { padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-size: 14px; }
.alert-success { background: #d4edda; color: #155724; border-left: 4px solid #28a745; }
.alert-error { background: #f8d7da; color: #721c24; border-left: 4px solid #dc3545; }

.badge { font-size: 11px; font-weight: 600; padding: 3px 8px; border-radius: 12px; background: #e2e8f0; color: #475569; }
.badge.active { background: #d4edda; color: #155724; }

@media (max-width: 640px) {
    .repeater-item .row, .repeater-item .row-3, .repeater-item .row-4 { grid-template-columns: 1fr; }
    .tabs { flex-wrap: wrap; gap: 2px; }
    .tab-btn { flex: 1 1 auto; font-size: 12px; padding: 8px 10px; text-align: center; }
    .manage-wrap { padding: 0 8px; }
    .section-card-body { padding: 12px; }
    .section-card-body .form-group[style*="grid-template-columns: 1fr 1fr"] { grid-template-columns: 1fr !important; }
    .img-wrap > div[style*="display:flex"] { flex-direction: column !important; }
}
</style>

<div class="content">
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-gray-800"><i class="fas fa-globe"></i> Manage Website Content</h1>
        <p class="text-gray-500">Edit all content displayed on the public website pages</p>
    </div>

    <?php if($success || isset($_GET['deleted']) || isset($_GET['restored']) || isset($_GET['permdeleted'])): ?>
        <div class="alert alert-success"><i class="fas fa-check-circle mr-1"></i> <?php echo $success ?: (isset($_GET['restored']) ? 'Section restored successfully.' : (isset($_GET['permdeleted']) ? 'Section permanently deleted.' : 'Section moved to trash.')); ?></div>
    <?php endif; ?>
    <?php if($error): ?>
        <div class="alert alert-error"><i class="fas fa-exclamation-circle mr-1"></i> <?php echo $error; ?></div>
    <?php endif; ?>

    <div class="tabs">
        <?php         $tab_labels = [
            'home' => 'Home', 'about' => 'About', 'projects' => 'Projects',
            'contact' => 'Contact', 'services' => 'Services', 'blogs' => 'Blogs', 'certificates' => 'Certificates',
            'testimonials' => 'Testimonials', 'contact_messages' => 'Contact Messages', 'site' => 'Site Settings',
            'deleted' => '<i class="fas fa-trash-alt"></i> Deleted'
        ]; ?>
        <?php foreach($tab_labels as $k => $v): ?>
        <a href="?tab=<?php echo $k; ?>" class="tab-btn <?php echo $active_tab == $k ? 'active' : ''; ?>"><?php echo $v; ?></a>
        <?php endforeach; ?>
    </div>

    <div class="manage-wrap">
        <?php foreach($sections_by_page[$active_tab] ?? [] as $section):
            $sk = $section['section_key'];
            $is_stats = $sk == 'stats';
            $is_values = $sk == 'about_values';
            $is_contact_info = $sk == 'contact_info';
            $is_social = $sk == 'site_social';
            $is_history = $sk == 'about_history';
            $is_blog = $sk == 'home_blog';
            $is_team = strpos($sk, 'team_member') === 0;
            $additional = json_decode($section['additional_data'] ?? '{}', true);
        ?>
        <form method="POST" enctype="multipart/form-data" class="section-card">
            <input type="hidden" name="section_key" value="<?php echo $sk; ?>">
            <div class="section-card-header" onclick="toggleSection(event, this)">
                <div>
                    <h3><i class="fas fa-<?php echo $is_stats ? 'chart-bar' : ($is_values ? 'heart' : ($is_contact_info ? 'info-circle' : ($is_social ? 'share-alt' : ($is_blog ? 'newspaper' : ($is_team ? 'user' : 'edit'))))); ?> mr-2" style="color: #0f2b4a;"></i>
                        <?php echo htmlspecialchars($section['title'] ?: ucfirst(str_replace('_', ' ', $sk))); ?>
                    </h3>
                </div>
                <div style="display:flex; align-items:center; gap:8px;">
                    <span class="badge <?php echo $section['is_active'] ? 'active' : ''; ?>"><?php echo $section['is_active'] ? 'Active' : 'Hidden'; ?></span>
                    <button type="button" onclick="deleteSection('<?php echo htmlspecialchars($sk); ?>')" style="background:#fee2e2; color:#ef4444; border:none; border-radius:6px; padding:4px 10px; font-size:12px; cursor:pointer; transition:background 0.15s;" title="Delete section"><i class="fas fa-trash-alt"></i></button>
                    <span style="margin-left: 4px; color: #9ca3af; font-size: 12px;"><i class="fas fa-chevron-down"></i></span>
                </div>
            </div>
            <div class="section-card-body">

            <?php if($is_stats): ?>
                <div class="form-group" style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                    <div><label>Projects Completed</label><input type="number" name="stat_projects" class="form-control" value="<?php echo $additional['projects_done'] ?? 150; ?>"></div>
                    <div><label>Years Experience</label><input type="number" name="stat_years" class="form-control" value="<?php echo $additional['years_experience'] ?? 15; ?>"></div>
                    <div><label>Workers</label><input type="number" name="stat_workers" class="form-control" value="<?php echo $additional['workers'] ?? 500; ?>"></div>
                    <div><label>Happy Clients</label><input type="number" name="stat_clients" class="form-control" value="<?php echo $additional['happy_clients'] ?? 200; ?>"></div>
                </div>

            <?php elseif($is_values): ?>
                <div class="form-group">
                    <label>Section Title</label>
                    <input type="text" name="title" class="form-control" value="<?php echo htmlspecialchars($section['title'] ?? ''); ?>">
                </div>
                <label style="font-size:13px; font-weight:500; color:#374151; margin-bottom:8px; display:block;">Core Values</label>
                <div id="values_repeater">
                    <?php $vals = $additional['values'] ?? [['icon'=>'fa-shield-alt','title'=>'','desc'=>'']]; ?>
                    <?php foreach($vals as $i => $v): ?>
                    <div class="repeater-item">
                        <div class="row-3">
                            <input type="text" name="val_icon[]" placeholder="Icon (e.g. fa-shield-alt)" value="<?php echo htmlspecialchars($v['icon'] ?? 'fa-shield-alt'); ?>">
                            <input type="text" name="val_title[]" placeholder="Title" value="<?php echo htmlspecialchars($v['title'] ?? ''); ?>">
                            <input type="text" name="val_desc[]" placeholder="Description" value="<?php echo htmlspecialchars($v['desc'] ?? ''); ?>">
                        </div>
                        <button type="button" class="remove-btn" onclick="this.closest('.repeater-item').remove()">Remove</button>
                    </div>
                    <?php endforeach; ?>
                </div>
                <button type="button" class="btn-add" onclick="addValueRow()"><i class="fas fa-plus mr-1"></i> Add Value</button>

            <?php elseif($is_history): ?>
                <div class="form-group">
                    <label>Section Title</label>
                    <input type="text" name="title" class="form-control" value="<?php echo htmlspecialchars($section['title'] ?? ''); ?>">
                </div>
                <label style="font-size:13px; font-weight:500; color:#374151; margin-bottom:8px; display:block;">History Entries</label>
                <div id="history_repeater">
                    <?php $entries = $additional['entries'] ?? [['title'=>'','description'=>'']]; ?>
                    <?php foreach($entries as $i => $e): ?>
                    <div class="repeater-item">
                        <div class="row">
                            <input type="text" name="hist_title[]" placeholder="Year / Title" value="<?php echo htmlspecialchars($e['title'] ?? ''); ?>">
                            <textarea name="hist_desc[]" placeholder="Description" rows="2" style="width:100%;padding:8px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;"><?php echo htmlspecialchars($e['description'] ?? ''); ?></textarea>
                        </div>
                        <button type="button" class="remove-btn" onclick="this.closest('.repeater-item').remove()">Remove</button>
                    </div>
                    <?php endforeach; ?>
                </div>
                <button type="button" class="btn-add" onclick="addHistoryRow()"><i class="fas fa-plus mr-1"></i> Add Entry</button>

            <?php elseif($is_blog): ?>
                <div class="form-group">
                    <label>Section Label (above title)</label>
                    <input type="text" name="subtitle" class="form-control" value="<?php echo htmlspecialchars($section['subtitle'] ?? 'company news'); ?>">
                </div>
                <div class="form-group">
                    <label>Section Title</label>
                    <input type="text" name="title" class="form-control" value="<?php echo htmlspecialchars($section['title'] ?? 'Latest articles updated daily'); ?>">
                </div>
                <label style="font-size:13px; font-weight:500; color:#374151; margin-bottom:8px; display:block;">Articles</label>
                <div id="blog_repeater">
                    <?php $articles = $additional['articles'] ?? []; ?>
                    <?php if(empty($articles)) $articles = [['title'=>'','description'=>'','date'=>'','image'=>'','author'=>'','category'=>'','content'=>'']]; ?>
                    <?php foreach($articles as $i => $a): ?>
                    <div class="repeater-item">
                        <div class="row">
                            <input type="text" name="blog_title[]" placeholder="Article title" value="<?php echo htmlspecialchars($a['title'] ?? ''); ?>">
                            <input type="text" name="blog_date[]" placeholder="Date (e.g. Jan 15, 2025)" value="<?php echo htmlspecialchars($a['date'] ?? ''); ?>">
                        </div>
                        <div class="row">
                            <input type="text" name="blog_author[]" placeholder="Author name" value="<?php echo htmlspecialchars($a['author'] ?? ''); ?>">
                            <input type="text" name="blog_category[]" placeholder="Category (e.g. Construction, Tips)" value="<?php echo htmlspecialchars($a['category'] ?? ''); ?>">
                        </div>
                        <textarea name="blog_desc[]" placeholder="Short description / excerpt" rows="2" style="width:100%;padding:8px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;margin-bottom:8px;"><?php echo htmlspecialchars($a['description'] ?? ''); ?></textarea>
                        <textarea name="blog_content[]" placeholder="Full article content" rows="4" style="width:100%;padding:8px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;margin-bottom:8px;"><?php echo htmlspecialchars($a['content'] ?? ''); ?></textarea>
                        <div style="display:flex;gap:8px;align-items:center;">
                            <input type="file" name="blog_image[]" accept="image/*" style="flex:1;">
                            <?php if(!empty($a['image'])): ?>
                            <input type="hidden" name="blog_img_path[]" value="<?php echo htmlspecialchars($a['image']); ?>">
                            <img src="../../<?php echo htmlspecialchars($a['image']); ?>" style="width:60px;height:40px;object-fit:cover;border-radius:6px;">
                            <?php else: ?>
                            <input type="hidden" name="blog_img_path[]" value="">
                            <?php endif; ?>
                        </div>
                        <button type="button" class="remove-btn" onclick="this.closest('.repeater-item').remove()" style="margin-top:8px;">Remove</button>
                    </div>
                    <?php endforeach; ?>
                </div>
                <button type="button" class="btn-add" onclick="addBlogRow()"><i class="fas fa-plus mr-1"></i> Add Article</button>

            <?php elseif($sk == 'footer_content'): ?>
                <?php $fd = $additional; ?>
                <div class="form-group">
                    <label>Company Name</label>
                    <input type="text" name="footer_company" class="form-control" value="<?php echo htmlspecialchars($fd['company_name'] ?? $section['title'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label>Description</label>
                    <textarea name="description" class="form-control" rows="4"><?php echo htmlspecialchars($section['description'] ?? $fd['description'] ?? ''); ?></textarea>
                </div>
                <div class="form-group">
                    <label>Footer Logo</label>
                    <div class="img-wrap" style="flex-direction: column;">
                        <div style="display:flex; gap:8px; width:100%;">
                            <input type="file" name="image" accept="image/*" onchange="previewImg(this, 'pv_footer_logo')" style="flex:1;">
                            <input type="text" name="image_url" placeholder="Or paste image URL..." value="<?php echo (strpos($section['image_path'] ?? '', 'http') === 0) ? htmlspecialchars($section['image_path']) : ''; ?>" class="form-control" style="flex:1;">
                        </div>
                        <?php if($section['image_path']): ?>
                        <img src="<?php echo (strpos($section['image_path'], 'http') === 0) ? $section['image_path'] : ('../../' . $section['image_path']); ?>" class="current-image" id="pv_footer_logo" style="margin-top:8px;">
                        <?php else: ?>
                        <img class="current-image" id="pv_footer_logo" style="display:none; margin-top:8px;">
                        <?php endif; ?>
                    </div>
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 16px;">
                    <div class="form-group"><label>Completed Projects</label><input type="text" name="stat_projects" class="form-control" value="<?php echo htmlspecialchars($fd['stats']['completed_projects'] ?? '150+'); ?>"></div>
                    <div class="form-group"><label>Safety Incidents</label><input type="text" name="stat_safety" class="form-control" value="<?php echo htmlspecialchars($fd['stats']['safety_incidents'] ?? 'Zero'); ?>"></div>
                    <div class="form-group"><label>Years Experience</label><input type="text" name="stat_years" class="form-control" value="<?php echo htmlspecialchars($fd['stats']['years_experience'] ?? '8'); ?>"></div>
                    <div class="form-group"><label>Satisfied Clients</label><input type="text" name="stat_clients" class="form-control" value="<?php echo htmlspecialchars($fd['stats']['satisfied_clients'] ?? '50+'); ?>"></div>
                </div>
                <label style="font-size:13px; font-weight:500; color:#374151; margin-bottom:8px; display:block;">Useful Links</label>
                <div id="footer_links_repeater">
                    <?php $links = $fd['useful_links'] ?? [['title'=>'Home','url'=>'home.php'],['title'=>'About us','url'=>'about.php'],['title'=>'Projects','url'=>'build.php'],['title'=>'Contact','url'=>'contact.php']]; ?>
                    <?php foreach($links as $i => $l): ?>
                    <div class="repeater-item">
                        <div class="row"><input type="text" name="fl_title[]" placeholder="Title" value="<?php echo htmlspecialchars($l['title'] ?? ''); ?>"><input type="text" name="fl_url[]" placeholder="URL" value="<?php echo htmlspecialchars($l['url'] ?? '#'); ?>"></div>
                        <button type="button" class="remove-btn" onclick="this.closest('.repeater-item').remove()">Remove</button>
                    </div>
                    <?php endforeach; ?>
                </div>
                <button type="button" class="btn-add" onclick="addFooterLinkRow()" style="margin-bottom:16px;"><i class="fas fa-plus mr-1"></i> Add Link</button>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 16px;">
                    <div class="form-group"><label>Address</label><input type="text" name="fc_address" class="form-control" value="<?php echo htmlspecialchars($fd['address'] ?? ''); ?>"></div>
                    <div class="form-group"><label>Location</label><input type="text" name="fc_location" class="form-control" value="<?php echo htmlspecialchars($fd['contact']['location'] ?? 'Kigali'); ?>"></div>
                    <div class="form-group"><label>Country</label><input type="text" name="fc_country" class="form-control" value="<?php echo htmlspecialchars($fd['contact']['country'] ?? 'Rwanda'); ?>"></div>
                    <div class="form-group"><label>Phone</label><input type="text" name="fc_phone" class="form-control" value="<?php echo htmlspecialchars($fd['contact']['phone'] ?? '+250-788-564-847'); ?>"></div>
                    <div class="form-group"><label>Email</label><input type="text" name="fc_email" class="form-control" value="<?php echo htmlspecialchars($fd['contact']['email'] ?? 'shyaka@gmail.com'); ?>"></div>
                    <div class="form-group"><label>Instagram</label><input type="text" name="fc_instagram" class="form-control" value="<?php echo htmlspecialchars($fd['contact']['instagram'] ?? 'sure_engineering_group_ltd.37'); ?>" placeholder="sure_engineering_group_ltd.37"></div>
                    <div class="form-group"><label>Website</label><input type="text" name="fc_website" class="form-control" value="<?php echo htmlspecialchars($fd['contact']['website'] ?? ''); ?>"></div>
                </div>
                <div class="form-group">
                    <label>Copyright Text</label>
                    <input type="text" name="footer_copyright" class="form-control" value="<?php echo htmlspecialchars($fd['copyright'] ?? 'All Rights Reserved.'); ?>">
                </div>

                <div style="margin-top:20px; padding:16px; background:#f0f5fb; border-radius:10px;">
                    <h4 style="font-size:14px; font-weight:600; color:#0f2b4a; margin-bottom:12px;"><i class="fas fa-hand-pointer mr-1"></i> Floating Action Buttons (Bottom-Left)</h4>
                    <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 12px;">
                        <div class="form-group"><label>Instagram URL</label><input type="text" name="fab_instagram" class="form-control" value="<?php echo htmlspecialchars($fd['fab']['instagram'] ?? 'https://instagram.com/sure_engineering_group_ltd.37'); ?>" placeholder="https://instagram.com/username"></div>
                        <div class="form-group"><label>WhatsApp URL</label><input type="text" name="fab_whatsapp" class="form-control" value="<?php echo htmlspecialchars($fd['fab']['whatsapp'] ?? 'https://wa.me/250788564847'); ?>" placeholder="https://wa.me/250788564847"></div>
                        <div class="form-group"><label>Phone URL</label><input type="text" name="fab_phone" class="form-control" value="<?php echo htmlspecialchars($fd['fab']['phone'] ?? 'tel:+250788564847'); ?>" placeholder="tel:+250788564847"></div>
                    </div>
                </div>

            <?php elseif($is_contact_info): ?>
                <div class="form-group">
                    <label>Section Title</label>
                    <input type="text" name="title" class="form-control" value="<?php echo htmlspecialchars($section['title'] ?? ''); ?>">
                </div>
                <label style="font-size:13px; font-weight:500; color:#374151; margin-bottom:8px; display:block;">Contact Items</label>
                <div id="ci_repeater">
                    <?php $items = $additional['items'] ?? [['icon'=>'fa-map-marker-alt','title'=>'','value'=>'','link'=>'']]; ?>
                    <?php foreach($items as $i => $item): ?>
                    <div class="repeater-item">
                        <div class="row-4">
                            <input type="text" name="ci_icon[]" placeholder="Icon (e.g. fa-map-marker-alt)" value="<?php echo htmlspecialchars($item['icon'] ?? ''); ?>">
                            <input type="text" name="ci_title[]" placeholder="Title" value="<?php echo htmlspecialchars($item['title'] ?? ''); ?>">
                            <input type="text" name="ci_value[]" placeholder="Value" value="<?php echo htmlspecialchars($item['value'] ?? ''); ?>">
                            <input type="text" name="ci_link[]" placeholder="Link URL (optional, auto-detected if empty)" value="<?php echo htmlspecialchars($item['link'] ?? ''); ?>">
                        </div>
                        <button type="button" class="remove-btn" onclick="this.closest('.repeater-item').remove()">Remove</button>
                    </div>
                    <?php endforeach; ?>
                </div>
                <button type="button" class="btn-add" onclick="addCIRow()"><i class="fas fa-plus mr-1"></i> Add Item</button>

            <?php elseif($is_social): ?>
                <label style="font-size:13px; font-weight:500; color:#374151; margin-bottom:8px; display:block;">Social Media Links</label>
                <div id="social_repeater">
                    <?php $links = $additional['links'] ?? [['platform'=>'','url'=>'','icon'=>'']]; ?>
                    <?php foreach($links as $i => $l): ?>
                    <div class="repeater-item">
                        <div class="row-3">
                            <input type="text" name="social_platform[]" placeholder="Platform (e.g. Facebook)" value="<?php echo htmlspecialchars($l['platform'] ?? ''); ?>">
                            <input type="text" name="social_url[]" placeholder="URL" value="<?php echo htmlspecialchars($l['url'] ?? ''); ?>">
                            <input type="text" name="social_icon[]" placeholder="Icon (e.g. fab fa-facebook)" value="<?php echo htmlspecialchars($l['icon'] ?? ''); ?>">
                        </div>
                        <button type="button" class="remove-btn" onclick="this.closest('.repeater-item').remove()">Remove</button>
                    </div>
                    <?php endforeach; ?>
                </div>
                <button type="button" class="btn-add" onclick="addSocialRow()"><i class="fas fa-plus mr-1"></i> Add Link</button>

            <?php else: ?>
                <div class="form-group">
                    <label>Title</label>
                    <input type="text" name="title" class="form-control" value="<?php echo htmlspecialchars($section['title'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label>Subtitle / Role</label>
                    <input type="text" name="subtitle" class="form-control" value="<?php echo htmlspecialchars($section['subtitle'] ?? ''); ?>">
                </div>
                <div class="form-group">
                    <label>Description</label>
                    <textarea name="description" class="form-control" rows="4"><?php echo htmlspecialchars($section['description'] ?? ''); ?></textarea>
                </div>
                <?php if(!$is_team): ?>
                <div class="form-group" style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                    <div><label>Button Text</label><input type="text" name="button_text" class="form-control" value="<?php echo htmlspecialchars($section['button_text'] ?? ''); ?>"></div>
                    <div><label>Button Link</label><input type="text" name="button_link" class="form-control" value="<?php echo htmlspecialchars($section['button_link'] ?? ''); ?>"></div>
                </div>
                <?php endif; ?>
                <div class="form-group">
                    <label>Image</label>
                    <div class="img-wrap" style="flex-direction: column;">
                        <div style="display:flex; gap:8px; width:100%;">
                            <input type="file" name="image" accept="image/*" onchange="previewImg(this, 'pv_<?php echo $sk; ?>')" style="flex:1;">
                            <input type="text" name="image_url" placeholder="Or paste image URL..." value="<?php echo (strpos($section['image_path'] ?? '', 'http') === 0) ? htmlspecialchars($section['image_path']) : ''; ?>" class="form-control" style="flex:1;">
                        </div>
                        <?php if($section['image_path']): ?>
                        <img src="<?php echo (strpos($section['image_path'], 'http') === 0) ? $section['image_path'] : ('../../' . $section['image_path']); ?>" class="current-image" id="pv_<?php echo $sk; ?>" style="margin-top:8px;">
                        <?php else: ?>
                        <img class="current-image" id="pv_<?php echo $sk; ?>" style="display:none; margin-top:8px;">
                        <?php endif; ?>
                    </div>
                </div>

                <?php if(!in_array($sk, ['hero', 'stats', 'about_values', 'contact_info', 'site_social', 'footer_content', 'about_history'])):
                    $sec_imgs = $additional['images'] ?? [];
                ?>
                <div class="form-group">
                    <label>Gallery Images (optional)</label>
                    <div style="display:flex; flex-direction:column; gap:8px; margin-bottom:10px;" id="sectionGalleryPreview_<?php echo $sk; ?>">
                        <?php foreach($sec_imgs as $gi): ?>
                        <div class="gallery-item" style="display:flex; align-items:center; gap:10px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:8px;">
                            <img src="../../<?php echo $gi; ?>" style="width:80px; height:60px; object-fit:cover; border-radius:6px; flex-shrink:0;">
                            <span style="flex:1; font-size:12px; color:#64748b; word-break:break-all;"><?php echo basename($gi); ?></span>
                            <button type="button" class="remove-btn" onclick="removeGalleryItem(this, '<?php echo htmlspecialchars($gi); ?>', 'section')"><i class="fas fa-trash-alt"></i> Remove</button>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <input type="file" name="section_gallery[]" accept="image/*" multiple style="width:100%; padding:24px; border:2px dashed #cbd5e1; border-radius:8px; cursor:pointer; background:#f8fafc; text-align:center;">
                    <p style="font-size:12px; color:#94a3b8; margin-top:4px;">Select multiple images for this section's gallery.</p>
                    <input type="hidden" name="removed_section_imgs" id="removed_section_imgs" value="">
                </div>
                <?php endif; ?>

                <?php if($sk == 'hero'):
                    $hero_imgs = $additional['images'] ?? [];
                ?>
                <div class="form-group">
                    <label>Hero Gallery Images (for slideshow)</label>
                    <div style="display:flex; flex-direction:column; gap:8px; margin-bottom:10px;" id="heroGalleryPreview">
                        <?php $img_idx = 0; ?>
                        <?php foreach($hero_imgs as $hi):
                            $hi_path = is_string($hi) ? $hi : ($hi['path'] ?? '');
                            $hi_text = is_string($hi) ? '' : ($hi['text'] ?? '');
                        ?>
                        <div class="gallery-item" style="display:flex; align-items:center; gap:10px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:8px;">
                            <img src="../../<?php echo $hi_path; ?>" style="width:80px; height:60px; object-fit:cover; border-radius:6px; flex-shrink:0;">
                            <input type="text" name="hero_img_text[]" placeholder="Caption text for this image (optional)" value="<?php echo htmlspecialchars($hi_text); ?>" class="form-control" style="flex:1;">
                            <button type="button" class="remove-btn" onclick="removeGalleryItem(this, '<?php echo htmlspecialchars($hi_path); ?>', 'hero')"><i class="fas fa-trash-alt"></i> Remove</button>
                        </div>
                        <?php $img_idx++; endforeach; ?>
                    </div>
                    <input type="file" name="hero_gallery[]" accept="image/*" multiple style="width:100%; padding:24px; border:2px dashed #cbd5e1; border-radius:8px; cursor:pointer; background:#f8fafc; text-align:center;">
                    <p style="font-size:12px; color:#94a3b8; margin-top:4px;">Select multiple images for the hero background slideshow. Add captions above for each image.</p>
                    <input type="hidden" name="removed_hero_imgs" id="removed_hero_imgs" value="">
                </div>
                <?php endif; ?>

                <?php if($sk == 'hero'):
                    $taglines = $additional['taglines'] ?? [''];
                ?>
                <div class="form-group" style="margin-top:16px;">
                    <label>Hero Taglines (rotating text overlay)</label>
                    <div id="hero_tagline_repeater">
                        <?php foreach($taglines as $tl): ?>
                        <div class="repeater-item">
                            <div style="display:flex;gap:8px;">
                                <input type="text" name="hero_tagline[]" placeholder="Tagline text" value="<?php echo htmlspecialchars($tl); ?>" class="form-control">
                                <button type="button" class="remove-btn" onclick="this.closest('.repeater-item').remove()">Remove</button>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <button type="button" class="btn-add" onclick="addHeroTaglineRow()"><i class="fas fa-plus mr-1"></i> Add Tagline</button>
                </div>
                <?php endif; ?>
            <?php endif; ?>

                <div class="toggle-row">
                    <label class="toggle-label">
                        <input type="checkbox" name="is_active" <?php echo $section['is_active'] ? 'checked' : ''; ?>>
                        Visible on website
                    </label>
                    <button type="submit" class="btn-save"><i class="fas fa-save mr-1"></i> Save</button>
                </div>
            </div>
        </form>
        <?php endforeach; ?>

        <?php if($active_tab === 'services'): ?>
        <div class="section-card">
            <div class="section-card-header" style="cursor:default;">
                <h3><i class="fas fa-cogs mr-2" style="color:#0f2b4a;"></i> Manage Services</h3>
                <span class="badge active"><?php echo $services_count; ?> services</span>
            </div>
            <div class="section-card-body open">
                <p class="text-gray-600 mb-4">Services are shown on the public website under "Our Services". Add, edit, or remove services.</p>
                <a href="manage_services.php" class="btn-save inline-flex items-center gap-2">
                    <i class="fas fa-external-link-alt"></i> Open Services Manager
                </a>
            </div>
        </div>

        <?php elseif($active_tab === 'blogs'): ?>
        <?php if($blog_success): ?>
        <div class="alert alert-success"><i class="fas fa-check-circle mr-1"></i> <?php echo $blog_success; ?></div>
        <?php endif; ?>
        <?php if($blog_error): ?>
        <div class="alert alert-error"><i class="fas fa-exclamation-circle mr-1"></i> <?php echo $blog_error; ?></div>
        <?php endif; ?>

        <div class="section-card">
            <div class="section-card-header" style="cursor:default; justify-content: space-between;">
                <div style="display:flex;align-items:center;gap:10px;">
                    <h3><i class="fas fa-newspaper mr-2" style="color:#0f2b4a;"></i> Manage Blogs</h3>
                    <span class="badge active"><?php echo count($all_blogs); ?> blogs</span>
                </div>
                <button onclick="document.getElementById('blogFormWrap').style.display=document.getElementById('blogFormWrap').style.display==='none'?'block':'none'" class="btn-save" style="font-size:13px;"><i class="fas fa-plus mr-1"></i> Add Blog</button>
            </div>
            <div class="section-card-body open" style="padding:0;">
                <div id="blogFormWrap" style="display:none; padding:20px; border-bottom:1px solid #e2e8f0; background:#f8fafc;">
                    <form method="POST" enctype="multipart/form-data" class="space-y-3">
                        <input type="hidden" name="blog_save" value="1">
                        <input type="hidden" name="blog_id" id="blogFormId" value="">
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                            <div><label style="font-size:13px;font-weight:500;display:block;margin-bottom:3px;">Title *</label><input type="text" name="blog_title" id="blogFormTitle" required style="width:100%;padding:8px 12px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;"></div>
                            <div><label style="font-size:13px;font-weight:500;display:block;margin-bottom:3px;">Category</label><input type="text" name="blog_category" id="blogFormCategory" style="width:100%;padding:8px 12px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;" placeholder="e.g. Construction Tips"></div>
                        </div>
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
                            <div><label style="font-size:13px;font-weight:500;display:block;margin-bottom:3px;">Author</label><input type="text" name="blog_author" id="blogFormAuthor" style="width:100%;padding:8px 12px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;"></div>
                            <div><label style="font-size:13px;font-weight:500;display:block;margin-bottom:3px;">Images <span style="font-weight:normal;color:#94a3b8;">(multiple allowed)</span></label><input type="file" name="blog_images[]" accept="image/*" multiple style="width:100%;padding:7px;border:1px solid #d1d5db;border-radius:8px;font-size:13px;"></div>
                        </div>
                        <div id="blogCurrentImages" class="hidden" style="margin-bottom:8px;">
                            <label style="font-size:12px;font-weight:500;display:block;margin-bottom:4px;color:#6b7280;">Current images:</label>
                            <div id="blogCurrentImagesList" style="display:flex;gap:8px;flex-wrap:wrap;"></div>
                        </div>
                        <div><label style="font-size:13px;font-weight:500;display:block;margin-bottom:3px;">Excerpt</label><textarea name="blog_excerpt" id="blogFormExcerpt" rows="2" style="width:100%;padding:8px 12px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;resize:vertical;"></textarea></div>
                        <div><label style="font-size:13px;font-weight:500;display:block;margin-bottom:3px;">Content</label><textarea name="blog_content" id="blogFormContent" rows="6" style="width:100%;padding:8px 12px;border:1px solid #d1d5db;border-radius:8px;font-size:14px;resize:vertical;"></textarea></div>
                        <div style="display:flex;align-items:center;gap:12px;">
                            <label style="display:flex;align-items:center;gap:6px;font-size:13px;cursor:pointer;"><input type="checkbox" name="blog_is_active" id="blogFormActive" checked style="width:16px;height:16px;accent-color:#0f2b4a;"> Published</label>
                            <button type="submit" class="btn-save" style="font-size:13px;padding:8px 20px;"><i class="fas fa-save mr-1"></i> Save</button>
                            <button type="button" onclick="resetBlogForm();document.getElementById('blogFormWrap').style.display='none'" style="background:#e2e8f0;color:#475569;padding:8px 16px;border:none;border-radius:8px;font-size:13px;cursor:pointer;">Cancel</button>
                        </div>
                    </form>
                </div>

                <?php if(!empty($all_blogs)): ?>
                <div style="overflow-x:auto;">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 bg-gray-50">
                                <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs">Blog</th>
                                <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs hide-mobile">Category</th>
                                <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs hide-mobile">Author</th>
                                <th class="text-left px-5 py-3 text-gray-600 font-medium text-xs">Status</th>
                                <th class="text-center px-5 py-3 text-gray-600 font-medium text-xs">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($all_blogs as $blg): ?>
                            <tr class="border-b border-gray-100 hover:bg-gray-50">
                                <td class="px-5 py-3">
                                    <div class="flex items-center gap-3">
                                        <?php if($blg['image_path']): ?>
                                        <img src="<?php echo (strpos($blg['image_path'], 'http') === 0) ? $blg['image_path'] : ('../../' . $blg['image_path']); ?>" class="w-10 h-10 rounded object-cover">
                                        <?php else: ?>
                                        <div class="w-10 h-10 bg-gray-100 rounded flex items-center justify-center"><i class="fas fa-newspaper text-gray-400"></i></div>
                                        <?php endif; ?>
                                        <?php
                                        $blog_imgs = json_decode($blg['images'] ?? '[]', true) ?: [];
                                        if (!empty($blog_imgs)):
                                        ?>
                                        <span class="text-xs text-gray-400">+<?php echo count($blog_imgs); ?> more</span>
                                        <?php endif; ?>
                                        <div>
                                            <p class="font-medium text-gray-800"><?php echo htmlspecialchars($blg['title']); ?></p>
                                            <p class="text-gray-400 text-xs"><?php echo date('M d, Y', strtotime($blg['created_at'])); ?></p>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-5 py-3 hide-mobile">
                                    <?php if($blg['category']): ?>
                                    <span class="inline-block bg-gray-100 text-gray-600 text-xs font-medium px-2.5 py-1 rounded-full"><?php echo htmlspecialchars($blg['category']); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-5 py-3 text-gray-500 text-xs hide-mobile"><?php echo htmlspecialchars($blg['author'] ?: '-'); ?></td>
                                <td class="px-5 py-3">
                                    <span class="px-2 py-1 text-xs rounded-full <?php echo $blg['is_active'] ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500'; ?>">
                                        <?php echo $blg['is_active'] ? 'Published' : 'Draft'; ?>
                                    </span>
                                </td>
                                <td class="px-5 py-3 text-center">
                                    <div class="flex items-center justify-center space-x-2">
                                        <button onclick="editBlog(<?php echo htmlspecialchars(json_encode($blg)); ?>)" class="text-blue-600 hover:text-blue-800 transition" title="Edit"><i class="fas fa-edit"></i></button>
                                        <a href="?tab=blogs&blog_delete=<?php echo $blg['id']; ?>" onclick="return confirm('Delete this blog?')" class="text-red-500 hover:text-red-700 transition" title="Delete"><i class="fas fa-trash-alt"></i></a>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <div style="text-align:center;padding:40px;color:#94a3b8;">
                    <i class="fas fa-newspaper" style="font-size:40px;margin-bottom:10px;display:block;"></i>
                    <p>No blogs yet. Click "Add Blog" to create one.</p>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <script>
        function editBlog(blog) {
            document.getElementById('blogFormWrap').style.display = 'block';
            document.getElementById('blogFormId').value = blog.id;
            document.getElementById('blogFormTitle').value = blog.title;
            document.getElementById('blogFormExcerpt').value = blog.excerpt || '';
            document.getElementById('blogFormContent').value = blog.content || '';
            document.getElementById('blogFormCategory').value = blog.category || '';
            document.getElementById('blogFormAuthor').value = blog.author || '';
            document.getElementById('blogFormActive').checked = blog.is_active == 1;

            var imgWrap = document.getElementById('blogCurrentImages');
            var imgList = document.getElementById('blogCurrentImagesList');
            imgList.innerHTML = '';
            var allImgs = [];
            if (blog.image_path) allImgs.push(blog.image_path);
            if (blog.images) {
                try {
                    var extra = JSON.parse(blog.images);
                    extra.forEach(function(p) { if (allImgs.indexOf(p) === -1) allImgs.push(p); });
                } catch(e) {}
            }
            if (allImgs.length > 0) {
                allImgs.forEach(function(p) {
                    var img = document.createElement('img');
                    img.src = p.startsWith('http') ? p : ('../../' + p);
                    img.style.cssText = 'width:80px;height:60px;object-fit:cover;border-radius:6px;border:1px solid #e2e8f0;';
                    imgList.appendChild(img);
                });
                imgWrap.classList.remove('hidden');
            } else {
                imgWrap.classList.add('hidden');
            }

            document.getElementById('blogFormWrap').scrollIntoView({behavior:'smooth'});
        }
        function resetBlogForm() {
            document.getElementById('blogFormId').value = '';
            document.getElementById('blogFormTitle').value = '';
            document.getElementById('blogFormExcerpt').value = '';
            document.getElementById('blogFormContent').value = '';
            document.getElementById('blogFormCategory').value = '';
            document.getElementById('blogFormAuthor').value = '';
            document.getElementById('blogFormActive').checked = true;
        }
        </script>

        <?php elseif($active_tab === 'certificates'): ?>
        <div class="section-card">
            <div class="section-card-header" style="cursor:default;">
                <h3><i class="fas fa-certificate mr-2" style="color:#0f2b4a;"></i> Manage Certificates</h3>
                <span class="badge active"><?php echo $certificates_count; ?> certificates</span>
            </div>
            <div class="section-card-body open">
                <p class="text-gray-600 mb-4">Company certificates & accreditations shown on the About page. Upload images and videos.</p>
                <a href="manage_certificates.php" class="btn-save inline-flex items-center gap-2">
                    <i class="fas fa-external-link-alt"></i> Open Certificates Manager
                </a>
            </div>
        </div>

        <?php elseif($active_tab === 'testimonials'): ?>
        <div class="section-card">
            <div class="section-card-header" style="cursor:default;">
                <h3><i class="fas fa-star mr-2" style="color:#0f2b4a;"></i> Manage Testimonials</h3>
                <span class="badge active"><?php echo $testimonials_count; ?> testimonials</span>
            </div>
            <div class="section-card-body open">
                <p class="text-gray-600 mb-4">Client testimonials shown on the homepage. Add, edit, or remove testimonials.</p>
                <a href="manage_testimonials.php" class="btn-save inline-flex items-center gap-2">
                    <i class="fas fa-external-link-alt"></i> Open Testimonials Manager
                </a>
            </div>
        </div>

        <?php elseif($active_tab === 'contact_messages'): ?>
        <div class="section-card">
            <div class="section-card-header" style="cursor:default;">
                <h3><i class="fas fa-envelope-open-text mr-2" style="color:#0f2b4a;"></i> Contact Messages</h3>
                <span class="badge active"><?php echo $contact_messages_count; ?> messages</span>
            </div>
            <div class="section-card-body open">
                <p class="text-gray-600 mb-4">Messages sent from the public website contact form.</p>
                <a href="contact_messages.php" class="btn-save inline-flex items-center gap-2">
                    <i class="fas fa-external-link-alt"></i> Open Contact Messages
                </a>
            </div>
        </div>

        <?php elseif($active_tab === 'deleted'): ?>
        <?php if($deleted_count > 0): ?>
        <?php foreach($deleted_sections_list as $ds):
            $ctype = $ds['content_type'] ?? 'homepage';
            $type_icons = ['homepage'=>'edit','service'=>'cogs','certificate'=>'certificate','testimonial'=>'star','contact_message'=>'envelope'];
            $type_labels = ['homepage'=>'Homepage Section','service'=>'Service','certificate'=>'Certificate','testimonial'=>'Testimonial','contact_message'=>'Contact Message'];
            $d_icon = $type_icons[$ctype] ?? 'file';
            $d_label = $type_labels[$ctype] ?? ucfirst($ctype);
        ?>
        <div class="section-card">
            <div class="section-card-header" style="cursor:default; background:#fef2f2;">
                <div>
                    <h3><i class="fas fa-<?php echo $d_icon; ?> mr-2" style="color:#ef4444;"></i>
                        <?php echo htmlspecialchars($ds['title'] ?: ucfirst(str_replace('_', ' ', $ds['section_key'] ?? $ctype))); ?>
                    </h3>
                    <span style="font-size:12px; color:#9ca3af;">
                        <span style="background:#e2e8f0; padding:2px 8px; border-radius:10px; font-weight:600; margin-right:6px;"><?php echo $d_label; ?></span>
                        Deleted from <strong><?php echo ucfirst($ds['original_tab']); ?></strong> tab &mdash; <?php echo date('M j, Y g:i A', strtotime($ds['deleted_at'])); ?>
                    </span>
                </div>
                <div style="display:flex; align-items:center; gap:8px;">
                    <a href="?restore_section=<?php echo $ds['id']; ?>" onclick="return confirm('Restore this <?php echo strtolower($d_label); ?> back to the <?php echo $ds["original_tab"]; ?> tab?')" style="background:#dcfce7; color:#166534; border:none; border-radius:6px; padding:6px 14px; font-size:13px; cursor:pointer; text-decoration:none; font-weight:500;"><i class="fas fa-undo mr-1"></i> Restore</a>
                    <a href="?permanent_delete=<?php echo $ds['id']; ?>" onclick="return confirm('Permanently delete this <?php echo strtolower($d_label); ?>? This cannot be undone.')" style="background:#fee2e2; color:#dc2626; border:none; border-radius:6px; padding:6px 14px; font-size:13px; cursor:pointer; text-decoration:none; font-weight:500;"><i class="fas fa-trash-alt mr-1"></i> Delete Permanently</a>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
        <?php else: ?>
        <div style="text-align:center; padding:40px; color:#94a3b8;">
            <i class="fas fa-trash-alt" style="font-size:40px; margin-bottom:12px; display:block; opacity:0.3;"></i>
            <p>No deleted sections.</p>
        </div>
        <?php endif; ?>

        <?php elseif(empty($sections_by_page[$active_tab])): ?>
        <div style="text-align:center; padding:40px; color:#94a3b8;">
            <i class="fas fa-info-circle" style="font-size:40px; margin-bottom:12px; display:block;"></i>
            <p>No content sections for this page.</p>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
var activeTab = '<?php echo addslashes($active_tab); ?>';

function toggleSection(event, header) {
    if (event.target.closest('button') || event.target.tagName === 'INPUT' || event.target.tagName === 'TEXTAREA' || event.target.type === 'file') return;
    const body = header.nextElementSibling;
    body.classList.toggle('open');
    const icon = header.querySelector('.fa-chevron-down, .fa-chevron-up');
    if (icon) icon.className = body.classList.contains('open') ? 'fas fa-chevron-up' : 'fas fa-chevron-down';
}

function deleteSection(key) {
    if (!confirm('Move the "' + key + '" section to trash? You can restore it later from the Deleted tab.')) return;
    window.location.href = 'manage_homepage.php?tab=' + encodeURIComponent(activeTab) + '&delete_section=' + encodeURIComponent(key);
}

function previewImg(input, id) {
    const img = document.getElementById(id);
    if (input.files && input.files[0]) {
        const r = new FileReader();
        r.onload = function(e) { img.src = e.target.result; img.style.display = 'block'; };
        r.readAsDataURL(input.files[0]);
    }
}

function addValueRow() {
    const c = document.getElementById('values_repeater');
    const d = document.createElement('div'); d.className = 'repeater-item';
    d.innerHTML = `<div class="row-3"><input type="text" name="val_icon[]" placeholder="Icon"><input type="text" name="val_title[]" placeholder="Title"><input type="text" name="val_desc[]" placeholder="Description"></div><button type="button" class="remove-btn" onclick="this.closest('.repeater-item').remove()">Remove</button>`;
    c.appendChild(d);
}

function addCIRow() {
    const c = document.getElementById('ci_repeater');
    const d = document.createElement('div'); d.className = 'repeater-item';
    d.innerHTML = `<div class="row-4"><input type="text" name="ci_icon[]" placeholder="Icon"><input type="text" name="ci_title[]" placeholder="Title"><input type="text" name="ci_value[]" placeholder="Value"><input type="text" name="ci_link[]" placeholder="Link URL (optional)"></div><button type="button" class="remove-btn" onclick="this.closest('.repeater-item').remove()">Remove</button>`;
    c.appendChild(d);
}

function addSocialRow() {
    const c = document.getElementById('social_repeater');
    const d = document.createElement('div'); d.className = 'repeater-item';
    d.innerHTML = `<div class="row-3"><input type="text" name="social_platform[]" placeholder="Platform"><input type="text" name="social_url[]" placeholder="URL"><input type="text" name="social_icon[]" placeholder="Icon"></div><button type="button" class="remove-btn" onclick="this.closest('.repeater-item').remove()">Remove</button>`;
    c.appendChild(d);
}

function addFooterLinkRow() {
    const c = document.getElementById('footer_links_repeater');
    const d = document.createElement('div'); d.className = 'repeater-item';
    d.innerHTML = `<div class="row"><input type="text" name="fl_title[]" placeholder="Title"><input type="text" name="fl_url[]" placeholder="URL" value="#"></div><button type="button" class="remove-btn" onclick="this.closest('.repeater-item').remove()">Remove</button>`;
    c.appendChild(d);
}

function addHistoryRow() {
    const c = document.getElementById('history_repeater');
    const d = document.createElement('div'); d.className = 'repeater-item';
    d.innerHTML = `<div class="row"><input type="text" name="hist_title[]" placeholder="Year / Title"><textarea name="hist_desc[]" placeholder="Description" rows="2" style="width:100%;padding:8px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;"></textarea></div><button type="button" class="remove-btn" onclick="this.closest('.repeater-item').remove()">Remove</button>`;
    c.appendChild(d);
}

function addBlogRow() {
    const c = document.getElementById('blog_repeater');
    const d = document.createElement('div'); d.className = 'repeater-item';
    d.innerHTML = `<div class="row"><input type="text" name="blog_title[]" placeholder="Article title"><input type="text" name="blog_date[]" placeholder="Date (e.g. Jan 15, 2025)"></div><div class="row"><input type="text" name="blog_author[]" placeholder="Author name"><input type="text" name="blog_category[]" placeholder="Category (e.g. Construction, Tips)"></div><textarea name="blog_desc[]" placeholder="Short description / excerpt" rows="2" style="width:100%;padding:8px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;margin-bottom:8px;"></textarea><textarea name="blog_content[]" placeholder="Full article content" rows="4" style="width:100%;padding:8px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:13px;margin-bottom:8px;"></textarea><div style="display:flex;gap:8px;align-items:center;"><input type="file" name="blog_image[]" accept="image/*" style="flex:1;"><input type="hidden" name="blog_img_path[]" value=""></div><button type="button" class="remove-btn" onclick="this.closest('.repeater-item').remove()" style="margin-top:8px;">Remove</button>`;
    c.appendChild(d);
}

function addHeroTaglineRow() {
    const c = document.getElementById('hero_tagline_repeater');
    const d = document.createElement('div'); d.className = 'repeater-item';
    d.innerHTML = `<div style="display:flex;gap:8px;"><input type="text" name="hero_tagline[]" placeholder="Tagline text" class="form-control"><button type="button" class="remove-btn" onclick="this.closest('.repeater-item').remove()">Remove</button></div>`;
    c.appendChild(d);
}

function removeGalleryItem(btn, path, type) {
    if (!confirm('Remove this image?')) return;
    var item = btn.closest('.gallery-item');
    if (item) {
        item.style.opacity = '0.4';
        item.style.textDecoration = 'line-through';
        setTimeout(function() { item.remove(); }, 200);
    }
    var hiddenId = type === 'hero' ? 'removed_hero_imgs' : 'removed_section_imgs';
    var hidden = document.getElementById(hiddenId);
    if (hidden) {
        var existing = hidden.value ? hidden.value.split(',') : [];
        existing.push(path);
        hidden.value = existing.join(',');
    }
}

</script>

<?php include '../../includes/footer.php'; ?>
