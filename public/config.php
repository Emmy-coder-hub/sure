<?php
$pdo = new PDO('mysql:host=localhost;dbname=construction_mgt', 'root', '');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$stmt = $pdo->query("SELECT * FROM homepage_content WHERE is_active = 1 ORDER BY sort_order ASC");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
$data = [];
foreach ($rows as $r) {
    $data[$r['section_key']] = $r;
}

function section($key, $data) {
    return $data[$key] ?? [];
}

function img($path) {
    if (!$path) return null;
    if (strpos($path, 'http://') === 0 || strpos($path, 'https://') === 0) {
        return $path;
    }
    $full = $_SERVER['DOCUMENT_ROOT'] . '/construction-management-rwanda/' . $path;
    $v = is_file($full) ? filemtime($full) : time();
    return '/construction-management-rwanda/' . $path . '?v=' . $v;
}

function text($val) {
    return htmlspecialchars($val ?? '');
}

function nl($val) {
    return nl2br(htmlspecialchars($val ?? ''));
}

function section_images($section_data) {
    if (empty($section_data)) return [];
    $additional = json_decode($section_data['additional_data'] ?? '{}', true);
    return $additional['images'] ?? [];
}

$hero = section('hero', $data);
$hero_raw = $data['hero']['additional_data'] ?? '{}';
$hero_extra = json_decode($hero_raw, true);
$hero_gallery_items = $hero_extra['images'] ?? [];
$hero_slides = [];
if (!empty($hero['image_path'])) {
    $hero_slides[] = ['path' => $hero['image_path'], 'text' => $hero['subtitle'] ?? ''];
}
foreach ($hero_gallery_items as $hgi) {
    if (is_string($hgi)) {
        $hero_slides[] = ['path' => $hgi, 'text' => ''];
    } else {
        $hero_slides[] = $hgi;
    }
}
$hero_slides = array_values(array_filter($hero_slides, function($s) {
    $p = is_array($s) ? ($s['path'] ?? '') : ($s->path ?? '');
    return !empty($p);
}));
$seen = [];
$hero_slides = array_values(array_filter($hero_slides, function($s) use (&$seen) {
    $p = is_array($s) ? ($s['path'] ?? '') : ($s->path ?? '');
    if (in_array($p, $seen)) return false;
    $seen[] = $p;
    return true;
}));
$hero_slides = array_map(function($s) {
    if (is_array($s)) return (object)['path' => $s['path'], 'text' => $s['text'] ?? ''];
    return $s;
}, $hero_slides);
$about = section('about', $data);
$about_mission = section('about_mission', $data);
$about_vision = section('about_vision', $data);
$about_values_raw = section('about_values', $data);
$about_values = json_decode($about_values_raw['additional_data'] ?? '{}', true);
$about_team_title = section('about_team_title', $data);
$services_title = section('services_title', $data);
$services_intro = section('services_intro', $data);
$stats = section('stats', $data);
$stats_data = json_decode($stats['additional_data'] ?? '{}', true);
$contact = section('contact', $data);
$contact_hero = section('contact_hero', $data);
$contact_info_raw = section('contact_info', $data);
$contact_info = json_decode($contact_info_raw['additional_data'] ?? '{}', true);
$footer_raw = section('footer_content', $data);
$footer_data = json_decode($footer_raw['additional_data'] ?? '{}', true);
$social_raw = section('site_social', $data);
$social_links = json_decode($social_raw['additional_data'] ?? '{}', true);
$projects_hero = section('projects_hero', $data);
$projects_intro = section('projects_intro', $data);
$services_hero = section('services_hero', $data);
$about_hero = section('about_hero', $data);
$home_projects_title = section('home_projects_title', $data);
$home_about_short = section('home_about_short', $data);
$home_about_us = section('home_about_us', $data);
$home_blog = section('home_blog', $data);

$about_gallery = section_images($about);
$about_hero_gallery = section_images($about_hero);
$services_hero_gallery = section_images($services_hero);
$services_intro_gallery = section_images($services_intro);
$projects_hero_gallery = section_images($projects_hero);
$projects_intro_gallery = section_images($projects_intro);
$contact_hero_gallery = section_images($contact_hero);

// Collect services (from new services table, fallback to homepage_content)
$services_list = $pdo->query("SELECT * FROM services WHERE is_active = 1 ORDER BY sort_order ASC")->fetchAll(PDO::FETCH_ASSOC);
if (empty($services_list)) {
    foreach (['service_1','service_2','service_3','service_4','service_5','service_6'] as $k) {
        if (isset($data[$k]) && $data[$k]['is_active']) {
            $services_list[] = $data[$k];
        }
    }
}

// Collect team
$team_list = [];
foreach (['team_member_1','team_member_2','team_member_3','team_member_4'] as $k) {
    if (isset($data[$k]) && $data[$k]['is_active']) {
        $team_list[] = $data[$k];
    }
}

// Projects from DB (only visible ones for public)
$projects_list = $pdo->query("SELECT * FROM projects WHERE is_visible = 1 OR is_visible IS NULL ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);

// Certificates for public display
$certificates_list = $pdo->query("SELECT * FROM certificates WHERE is_active = 1 ORDER BY sort_order ASC, created_at DESC")->fetchAll(PDO::FETCH_ASSOC);

// Testimonials for public display
try {
    $testimonials_list = $pdo->query("SELECT * FROM testimonials WHERE is_active = 1 ORDER BY sort_order ASC, created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $testimonials_list = [];
}

// Settings for public display (brochure, FAB links, etc.)
try {
    $site_settings = $pdo->query("SELECT * FROM settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $site_settings = [];
}

// Latest 3 blogs from DB for homepage
try {
    $home_blogs = $pdo->query("SELECT * FROM blogs WHERE is_active = 1 ORDER BY created_at DESC LIMIT 3")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $home_blogs = [];
}
$fab_instagram = $footer_data['fab']['instagram'] ?? ($site_settings['fab_instagram'] ?? 'https://instagram.com/sure_engineering_group_ltd.37');
$fab_whatsapp = $footer_data['fab']['whatsapp'] ?? ($site_settings['fab_whatsapp'] ?? 'https://wa.me/250788564847');
$fab_phone = $footer_data['fab']['phone'] ?? ($site_settings['fab_phone'] ?? 'tel:+250788564847');
$brochure_path = $site_settings['brochure_path'] ?? '';

$site_url = 'http://localhost/construction-management-rwanda';
$current_page = basename($_SERVER['PHP_SELF']);
