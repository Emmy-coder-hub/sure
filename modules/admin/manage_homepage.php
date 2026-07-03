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
        $remove_imgs = $_POST['remove_hero_img'] ?? [];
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
        $items = [];
        foreach ($cit as $i => $t) {
            if (trim($t)) {
                $items[] = [
                    'icon' => trim($cii[$i] ?? 'fa-info'),
                    'title' => trim($t),
                    'value' => trim($civ[$i] ?? '')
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
                'website' => trim($_POST['fc_website'] ?? '')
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
        $remove_gal = $_POST['remove_section_img'] ?? [];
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

// Group by page
$sections_by_page = [
    'home' => [],
    'about' => [],
    'projects' => [],
    'contact' => [],
    'site' => []
];

// Fetch services count & certificates count for the new tabs
$services_count = $db->query("SELECT COUNT(*) FROM services")->fetchColumn();
try {
    $certificates_count = $db->query("SELECT COUNT(*) FROM certificates")->fetchColumn();
} catch (Exception $e) {
    $certificates_count = 0;
}

$page_map = [
    'hero' => 'home', 'stats' => 'home', 'home_projects_title' => 'home', 'home_about_short' => 'home',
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
.repeater-item input, .repeater-item textarea { width: 100%; padding: 8px 10px; border: 1px solid #d1d5db; border-radius: 6px; font-size: 13px; }
.repeater-item .remove-btn { background: #fee2e2; color: #ef4444; border: none; border-radius: 6px; padding: 4px 10px; font-size: 12px; cursor: pointer; }

.alert { padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-size: 14px; }
.alert-success { background: #d4edda; color: #155724; border-left: 4px solid #28a745; }
.alert-error { background: #f8d7da; color: #721c24; border-left: 4px solid #dc3545; }

.badge { font-size: 11px; font-weight: 600; padding: 3px 8px; border-radius: 12px; background: #e2e8f0; color: #475569; }
.badge.active { background: #d4edda; color: #155724; }

@media (max-width: 640px) {
    .repeater-item .row, .repeater-item .row-3 { grid-template-columns: 1fr; }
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

    <?php if($success): ?>
        <div class="alert alert-success"><i class="fas fa-check-circle mr-1"></i> <?php echo $success; ?></div>
    <?php endif; ?>
    <?php if($error): ?>
        <div class="alert alert-error"><i class="fas fa-exclamation-circle mr-1"></i> <?php echo $error; ?></div>
    <?php endif; ?>

    <div class="tabs">
        <?php $tab_labels = [
            'home' => 'Home', 'about' => 'About', 'projects' => 'Projects',
            'contact' => 'Contact', 'services' => 'Services', 'certificates' => 'Certificates', 'site' => 'Site Settings'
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
            $is_team = strpos($sk, 'team_member') === 0;
            $additional = json_decode($section['additional_data'] ?? '{}', true);
        ?>
        <form method="POST" enctype="multipart/form-data" class="section-card">
            <input type="hidden" name="section_key" value="<?php echo $sk; ?>">
            <div class="section-card-header" onclick="toggleSection(event, this)">
                <div>
                    <h3><i class="fas fa-<?php echo $is_stats ? 'chart-bar' : ($is_values ? 'heart' : ($is_contact_info ? 'info-circle' : ($is_social ? 'share-alt' : ($is_team ? 'user' : 'edit')))); ?> mr-2" style="color: #0f2b4a;"></i>
                        <?php echo htmlspecialchars($section['title'] ?: ucfirst(str_replace('_', ' ', $sk))); ?>
                    </h3>
                </div>
                <div>
                    <span class="badge <?php echo $section['is_active'] ? 'active' : ''; ?>"><?php echo $section['is_active'] ? 'Active' : 'Hidden'; ?></span>
                    <span style="margin-left: 8px; color: #9ca3af; font-size: 12px;"><i class="fas fa-chevron-down"></i></span>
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
                    <?php $links = $fd['useful_links'] ?? [['title'=>'Home','url'=>'home.php'],['title'=>'About us','url'=>'about.php'],['title'=>'Terms of service','url'=>'#'],['title'=>'Privacy policy','url'=>'#']]; ?>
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
                    <div class="form-group"><label>Phone</label><input type="text" name="fc_phone" class="form-control" value="<?php echo htmlspecialchars($fd['contact']['phone'] ?? '+250-788-316-664'); ?>"></div>
                    <div class="form-group"><label>Email</label><input type="text" name="fc_email" class="form-control" value="<?php echo htmlspecialchars($fd['contact']['email'] ?? 'cyusa@cyusaconstruction.com'); ?>"></div>
                    <div class="form-group"><label>Website</label><input type="text" name="fc_website" class="form-control" value="<?php echo htmlspecialchars($fd['contact']['website'] ?? 'www.cyusaconstruction.com'); ?>"></div>
                </div>
                <div class="form-group">
                    <label>Copyright Text</label>
                    <input type="text" name="footer_copyright" class="form-control" value="<?php echo htmlspecialchars($fd['copyright'] ?? 'All Rights Reserved.'); ?>">
                </div>

            <?php elseif($is_contact_info): ?>
                <div class="form-group">
                    <label>Section Title</label>
                    <input type="text" name="title" class="form-control" value="<?php echo htmlspecialchars($section['title'] ?? ''); ?>">
                </div>
                <label style="font-size:13px; font-weight:500; color:#374151; margin-bottom:8px; display:block;">Contact Items</label>
                <div id="ci_repeater">
                    <?php $items = $additional['items'] ?? [['icon'=>'fa-map-marker-alt','title'=>'','value'=>'']]; ?>
                    <?php foreach($items as $i => $item): ?>
                    <div class="repeater-item">
                        <div class="row-3">
                            <input type="text" name="ci_icon[]" placeholder="Icon (e.g. fa-map-marker-alt)" value="<?php echo htmlspecialchars($item['icon'] ?? ''); ?>">
                            <input type="text" name="ci_title[]" placeholder="Title" value="<?php echo htmlspecialchars($item['title'] ?? ''); ?>">
                            <input type="text" name="ci_value[]" placeholder="Value" value="<?php echo htmlspecialchars($item['value'] ?? ''); ?>">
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
                        <div style="display:flex; align-items:center; gap:10px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:8px;">
                            <img src="../../<?php echo $gi; ?>" style="width:80px; height:60px; object-fit:cover; border-radius:6px; flex-shrink:0;">
                            <span style="flex:1; font-size:12px; color:#64748b; word-break:break-all;"><?php echo basename($gi); ?></span>
                            <label style="background:#fee2e2; color:#ef4444; border:none; border-radius:6px; padding:6px 10px; font-size:12px; cursor:pointer; flex-shrink:0; display:flex; align-items:center; gap:4px;">
                                <input type="checkbox" name="remove_section_img[]" value="<?php echo $gi; ?>" style="display:none;">
                                <i class="fas fa-trash-alt"></i> Remove
                            </label>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <input type="file" name="section_gallery[]" accept="image/*" multiple style="width:100%; padding:24px; border:2px dashed #cbd5e1; border-radius:8px; cursor:pointer; background:#f8fafc; text-align:center;">
                    <p style="font-size:12px; color:#94a3b8; margin-top:4px;">Select multiple images for this section's gallery.</p>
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
                        <div style="display:flex; align-items:center; gap:10px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:8px;">
                            <img src="../../<?php echo $hi_path; ?>" style="width:80px; height:60px; object-fit:cover; border-radius:6px; flex-shrink:0;">
                            <input type="text" name="hero_img_text[]" placeholder="Caption text for this image (optional)" value="<?php echo htmlspecialchars($hi_text); ?>" class="form-control" style="flex:1;">
                            <label style="background:#fee2e2; color:#ef4444; border:none; border-radius:6px; padding:6px 10px; font-size:12px; cursor:pointer; flex-shrink:0; display:flex; align-items:center; gap:4px;">
                                <input type="checkbox" name="remove_hero_img[]" value="<?php echo $hi_path; ?>" style="display:none;">
                                <i class="fas fa-trash-alt"></i> Remove
                            </label>
                        </div>
                        <?php $img_idx++; endforeach; ?>
                    </div>
                    <input type="file" name="hero_gallery[]" accept="image/*" multiple style="width:100%; padding:24px; border:2px dashed #cbd5e1; border-radius:8px; cursor:pointer; background:#f8fafc; text-align:center;">
                    <p style="font-size:12px; color:#94a3b8; margin-top:4px;">Select multiple images for the hero background slideshow. Add captions above for each image.</p>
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

        <?php elseif(empty($sections_by_page[$active_tab])): ?>
        <div style="text-align:center; padding:40px; color:#94a3b8;">
            <i class="fas fa-info-circle" style="font-size:40px; margin-bottom:12px; display:block;"></i>
            <p>No content sections for this page.</p>
        </div>
        <?php endif; ?>
    </div>
</div>

<script>
function toggleSection(event, header) {
    if (event.target.tagName === 'INPUT' || event.target.tagName === 'TEXTAREA' || event.target.tagName === 'BUTTON' || event.target.type === 'file') return;
    const body = header.nextElementSibling;
    body.classList.toggle('open');
    const icon = header.querySelector('.fa-chevron-down, .fa-chevron-up');
    if (icon) icon.className = body.classList.contains('open') ? 'fas fa-chevron-up' : 'fas fa-chevron-down';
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
    d.innerHTML = `<div class="row-3"><input type="text" name="ci_icon[]" placeholder="Icon"><input type="text" name="ci_title[]" placeholder="Title"><input type="text" name="ci_value[]" placeholder="Value"></div><button type="button" class="remove-btn" onclick="this.closest('.repeater-item').remove()">Remove</button>`;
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

function addHeroTaglineRow() {
    const c = document.getElementById('hero_tagline_repeater');
    const d = document.createElement('div'); d.className = 'repeater-item';
    d.innerHTML = `<div style="display:flex;gap:8px;"><input type="text" name="hero_tagline[]" placeholder="Tagline text" class="form-control"><button type="button" class="remove-btn" onclick="this.closest('.repeater-item').remove()">Remove</button></div>`;
    c.appendChild(d);
}

</script>

<?php include '../../includes/footer.php'; ?>
