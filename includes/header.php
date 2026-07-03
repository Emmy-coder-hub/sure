<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sure Engineering Group Ltd - Construction Management</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { font-family: 'Inter', sans-serif; -webkit-font-smoothing: antialiased; -moz-osx-font-smoothing: grayscale; }
        body { background: #f0f2f5; margin: 0; }

        /* Sidebar - width controlled by CSS variable */
        :root {
            --sidebar-width: 280px;
            --sidebar-collapsed-width: 72px;
        }

        .sidebar {
            width: var(--sidebar-width);
            background: #ffffff;
            border-right: 1px solid #e8ecf0;
            position: fixed;
            top: 0;
            left: 0;
            height: 100vh;
            overflow: hidden;
            z-index: 1000;
            transition: width 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 1px 0 20px rgba(0,0,0,0.03);
        }

        .sidebar.collapsed {
            width: var(--sidebar-collapsed-width);
        }

        .sidebar-inner {
            height: 100%;
            overflow-y: auto;
            overflow-x: hidden;
            padding-bottom: 40px;
        }

        .sidebar-inner::-webkit-scrollbar { width: 4px; }
        .sidebar-inner::-webkit-scrollbar-track { background: #f1f1f1; }
        .sidebar-inner::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }

        /* Resize handle */
        .sidebar-resizer {
            position: absolute;
            top: 0;
            right: 0;
            width: 5px;
            height: 100%;
            cursor: col-resize;
            z-index: 10;
            transition: background 0.15s;
        }
        .sidebar-resizer:hover,
        .sidebar-resizer.resizing {
            background: #0f2b4a;
        }

        /* Toggle button */
        .sidebar-toggle {
            position: absolute;
            bottom: 16px;
            right: -18px;
            width: 36px;
            height: 36px;
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 50%;
            cursor: pointer;
            z-index: 11;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 2px 12px rgba(0,0,0,0.08);
            transition: all 0.25s ease;
            color: #4b5563;
            font-size: 14px;
        }
        .sidebar-toggle:hover {
            background: #f8f9fa;
            box-shadow: 0 4px 16px rgba(0,0,0,0.12);
            color: #0f2b4a;
        }

        .sidebar.collapsed .sidebar-toggle {
            right: -18px;
        }

        .sidebar.collapsed .sidebar-toggle i {
            transform: rotate(180deg);
        }

        /* Main Content */
        .main-content {
            margin-left: var(--sidebar-width);
            min-height: 100vh;
            transition: margin-left 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .sidebar.collapsed ~ .main-content,
        .main-content.sidebar-collapsed {
            margin-left: var(--sidebar-collapsed-width);
        }

        /* Hide text when collapsed */
        .sidebar.collapsed .sidebar-link span:not(.icon-only),
        .sidebar.collapsed .sidebar-section,
        .sidebar.collapsed .user-name,
        .sidebar.collapsed .user-role,
        .sidebar.collapsed .logo-text,
        .sidebar.collapsed .logo-sub {
            display: none;
        }

        .sidebar.collapsed .sidebar-link {
            justify-content: center;
            padding: 10px 0;
            margin: 4px 8px;
        }

        .sidebar.collapsed .sidebar-link i {
            margin-right: 0;
            font-size: 18px;
        }

        .sidebar.collapsed .logo-area {
            padding: 12px 0 !important;
        }

        .sidebar.collapsed .logo-area .logo-icon {
            margin: 0 auto;
        }

        .sidebar.collapsed .user-info-area {
            padding: 8px !important;
            justify-content: center;
        }

        /* Link Styles */
        .sidebar-link {
            display: flex;
            align-items: center;
            padding: 10px 16px;
            margin: 3px 12px;
            border-radius: 10px;
            color: #5b6778;
            text-decoration: none;
            transition: all 0.2s ease;
            font-size: 14px;
            font-weight: 500;
            white-space: nowrap;
            overflow: hidden;
        }
        .sidebar-link span {
            overflow: hidden;
            text-overflow: ellipsis;
            min-width: 0;
        }

        .sidebar-link i {
            width: 22px;
            margin-right: 12px;
            font-size: 16px;
            text-align: center;
            flex-shrink: 0;
        }

        .sidebar.collapsed .sidebar-link i {
            margin-right: 0;
        }

        .sidebar-link:hover {
            background: #f0f4f8;
            color: #0f2b4a;
        }

        .sidebar-link.active {
            background: #eef3f9;
            color: #0f2b4a;
            font-weight: 600;
        }

        .sidebar-link.logout {
            color: #ef4444;
        }

        .sidebar-link.logout:hover {
            background: #fef2f2;
            color: #dc2626;
        }

        .sidebar-section {
            font-size: 11px;
            font-weight: 700;
            color: #9ca3af;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            padding: 14px 16px 6px 16px;
            margin-top: 6px;
            white-space: nowrap;
            overflow: hidden;
        }

        /* Card Styles */
        .stat-card {
            background: white;
            border-radius: 16px;
            border: 1px solid #eef0f2;
            transition: all 0.3s ease;
            box-shadow: 0 1px 3px rgba(0,0,0,0.02);
        }

        .stat-card:hover {
            border-color: #dce0e5;
            box-shadow: 0 8px 25px rgba(0,0,0,0.06), 0 2px 6px rgba(0,0,0,0.02);
            transform: translateY(-1px);
        }

        .btn-primary {
            background: linear-gradient(135deg, #0f2b4a 0%, #1a3f5c 100%);
            transition: all 0.25s ease;
            box-shadow: 0 4px 12px rgba(15,43,74,0.2);
        }

        .btn-primary:hover {
            background: linear-gradient(135deg, #0a1f38 0%, #0f2b4a 100%);
            transform: translateY(-1px);
            box-shadow: 0 6px 20px rgba(15,43,74,0.3);
        }

        ::-webkit-scrollbar { width: 6px; height: 6px; }
        ::-webkit-scrollbar-track { background: #f0f0f0; border-radius: 10px; }
        ::-webkit-scrollbar-thumb { background: #c0c0c0; border-radius: 10px; }

        @media (max-width: 768px) {
            .sidebar { transform: translateX(-100%); width: 280px !important; }
            .sidebar.open { transform: translateX(0); }
            .sidebar.collapsed { width: 280px !important; transform: translateX(-100%); }
            .sidebar.collapsed.open { transform: translateX(0); }
            .sidebar.collapsed .sidebar-link span:not(.icon-only),
            .sidebar.collapsed .sidebar-section,
            .sidebar.collapsed .user-name,
            .sidebar.collapsed .user-role,
            .sidebar.collapsed .logo-text,
            .sidebar.collapsed .logo-sub { display: inline; }
            .sidebar.collapsed .sidebar-link { justify-content: flex-start; padding: 10px 16px; margin: 4px 12px; }
            .sidebar.collapsed .sidebar-link i { margin-right: 12px; font-size: 16px; }
            .sidebar.collapsed .logo-area { padding: 20px !important; }
            .sidebar.collapsed .user-info-area { padding: 12px !important; justify-content: flex-start; }
            .main-content { margin-left: 0 !important; }
            .sidebar-resizer { display: none; }
            .sidebar-toggle { display: none; }
        }
    </style>
</head>
<body>

<div class="overlay" id="mobileOverlay" onclick="closeSidebar()" style="position:fixed;inset:0;background:rgba(0,0,0,0.4);z-index:99;display:none;"></div>
