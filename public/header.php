<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title ?? 'Sure Engineering Group Ltd'; ?> | Sure Engineering Group Ltd</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        * { font-family: 'Inter', sans-serif; margin: 0; padding: 0; box-sizing: border-box; }
        html { scroll-behavior: smooth; }
        body { background: #fff; -webkit-font-smoothing: antialiased; overflow-x: hidden; }

        /* Top Bar */
        .top-bar {
            background: #065f46;
            color: #94a3b8;
            font-size: 13px;
            padding: 8px 0;
            border-bottom: 1px solid rgba(255,255,255,0.05);
        }
        .top-bar a { color: #94a3b8; transition: color 0.2s; }
        .top-bar a:hover { color: #fff; }

        /* Navbar */
        .navbar {
            position: fixed; top: 0; left: 0; right: 0; z-index: 100;
            transition: all 0.35s cubic-bezier(0.4, 0, 0.2, 1);
            background: rgba(5, 150, 105, 0.95);
            backdrop-filter: blur(16px);
            box-shadow: 0 4px 30px rgba(0,0,0,0.35);
            padding: 0;
        }
        .navbar.scrolled {
            background: rgba(5, 150, 105, 0.95);
            backdrop-filter: blur(16px);
            box-shadow: 0 4px 30px rgba(0,0,0,0.35);
        }
        .navbar-inner {
            display: flex; align-items: center; justify-content: space-between;
            padding: 14px 0;
        }
        .nav-links { display: flex; align-items: center; gap: 4px; }
        .nav-links > li { list-style: none; position: relative; }
        .nav-links > li > a {
            padding: 8px 14px;
            border-radius: 8px;
            color: rgba(255,255,255,0.8);
            font-size: 13px;
            font-weight: 500;
            transition: all 0.2s ease;
            display: flex;
            align-items: center;
            gap: 4px;
            text-decoration: none;
            white-space: nowrap;
            background: rgba(255,255,255,0.04);
        }
        .nav-links > li > a:hover,
        .nav-links > li > a.active {
            color: #fff;
            background: rgba(255,255,255,0.12);
        }
        .nav-links > li > a i { font-size: 10px; margin-left: 2px; }

        /* Dropdown */
        .dropdown-menu {
            position: absolute;
            top: 100%;
            left: 0;
            min-width: 220px;
            background: rgba(15, 20, 35, 0.98);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(255,255,255,0.08);
            border-radius: 12px;
            padding: 8px 0;
            opacity: 0;
            visibility: hidden;
            transform: translateY(8px);
            transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 20px 50px rgba(0,0,0,0.4);
            z-index: 200;
        }
        .nav-links > li:hover .dropdown-menu {
            opacity: 1;
            visibility: visible;
            transform: translateY(4px);
        }
        .dropdown-menu a {
            display: block;
            padding: 10px 18px;
            color: rgba(255,255,255,0.7);
            font-size: 13px;
            transition: all 0.15s ease;
            text-decoration: none;
        }
        .dropdown-menu a:hover {
            color: #fff;
            background: rgba(255,255,255,0.06);
        }
        .dropdown-menu .dropdown-section {
            padding: 6px 18px 2px;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: rgba(255,255,255,0.3);
        }

        /* Get A Quote button */
        .btn-quote {
            background: linear-gradient(135deg, #22c55e, #16a34a);
            color: #0a0f1a !important;
            padding: 10px 22px !important;
            border-radius: 50px !important;
            font-weight: 700 !important;
            font-size: 13px !important;
            transition: all 0.3s ease !important;
            box-shadow: 0 4px 15px rgba(212,168,67,0.3);
        }
        .btn-quote:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(212,168,67,0.4);
            background: linear-gradient(135deg, #e0b44e, #22c55e) !important;
        }

        /* Hero */
        .hero-section {
            min-height: 100vh;
            position: relative;
            overflow: hidden;
            background: #0a0f1a;
        }
        .hero-slide {
            position: absolute; inset: 0;
            background-size: cover; background-position: center;
            opacity: 0;
            transform: scale(1.08);
            transition: opacity 1.5s ease, transform 7s ease;
        }
        .hero-slide.active {
            opacity: 1;
            transform: scale(1);
        }
        .hero-overlay {
            position: absolute; inset: 0;
            background: linear-gradient(135deg, rgba(10,15,26,0.7) 0%, rgba(10,15,26,0.3) 50%, rgba(10,15,26,0.6) 100%);
            z-index: 1;
        }
        .hero-content {
            position: relative; z-index: 2;
            display: flex; align-items: center;
            min-height: 100vh;
            padding: 140px 0 80px;
        }
        .hero-subtitle {
            color: #22c55e;
            font-size: 14px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 3px;
            margin-bottom: 16px;
            opacity: 0;
            transform: translateY(15px);
            animation: heroReveal 0.6s ease forwards;
            animation-delay: 0.2s;
        }
        .hero-title {
            font-size: clamp(36px, 6vw, 72px);
            font-weight: 900;
            color: #fff;
            line-height: 1.08;
            letter-spacing: -0.03em;
            margin-bottom: 20px;
            opacity: 0;
            transform: translateY(20px);
            animation: heroReveal 0.7s ease forwards;
            animation-delay: 0.4s;
        }
        .hero-title span { color: #22c55e; }
        .hero-desc {
            font-size: 18px;
            color: rgba(255,255,255,0.65);
            max-width: 560px;
            line-height: 1.7;
            margin-bottom: 36px;
            opacity: 0;
            transform: translateY(15px);
            animation: heroReveal 0.6s ease forwards;
            animation-delay: 0.6s;
        }
        .hero-content .flex-wrap {
            opacity: 0;
            transform: translateY(15px);
            animation: heroReveal 0.6s ease forwards;
            animation-delay: 0.8s;
        }
        .hero-content .flex-wrap.gap-8 {
            opacity: 0;
            transform: translateY(15px);
            animation: heroReveal 0.6s ease forwards;
            animation-delay: 1.0s;
        }
        @keyframes heroReveal {
            to { opacity: 1; transform: translateY(0); }
        }
        .hero-dots {
            position: absolute; bottom: 40px; left: 50%; transform: translateX(-50%);
            display: flex; gap: 10px; z-index: 3;
        }
        .hero-dot {
            width: 10px; height: 10px; border-radius: 50%;
            background: rgba(255,255,255,0.25);
            cursor: pointer; transition: all 0.4s ease;
            border: 1px solid rgba(255,255,255,0.1);
        }
        .hero-dot.active {
            background: #22c55e;
            width: 28px; border-radius: 6px;
            border-color: #22c55e;
        }

        /* General */
        .section-padding { padding: 100px 0; }
        .section-label {
            color: #22c55e;
            font-size: 13px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 3px;
            margin-bottom: 12px;
            display: block;
        }
        .section-title {
            font-size: clamp(28px, 4vw, 44px);
            font-weight: 900;
            color: #0a0f1a;
            line-height: 1.15;
            letter-spacing: -0.02em;
        }
        .section-title.light { color: #fff; }
        .section-subtitle {
            font-size: 16px;
            color: #64748b;
            max-width: 600px;
            line-height: 1.7;
            margin-top: 14px;
        }
        .section-subtitle.light { color: rgba(255,255,255,0.6); }

        .btn-primary-custom {
            background: linear-gradient(135deg, #22c55e, #16a34a);
            color: #0a0f1a;
            padding: 14px 32px;
            border-radius: 50px;
            font-weight: 700;
            font-size: 14px;
            transition: all 0.3s ease;
            display: inline-block;
            text-decoration: none;
            box-shadow: 0 4px 15px rgba(212,168,67,0.25);
        }
        .btn-primary-custom:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 35px rgba(212,168,67,0.35);
        }
        .btn-outline-custom {
            border: 2px solid rgba(255,255,255,0.2);
            color: #fff;
            padding: 14px 32px;
            border-radius: 50px;
            font-weight: 600;
            font-size: 14px;
            transition: all 0.3s ease;
            display: inline-block;
            text-decoration: none;
        }
        .btn-outline-custom:hover {
            border-color: #22c55e;
            color: #22c55e;
            transform: translateY(-2px);
        }

        /* Service Card */
        .service-card {
            background: #fff;
            border-radius: 16px;
            padding: 36px 28px;
            border: 1px solid #eef0f2;
            transition: all 0.35s cubic-bezier(0.4, 0, 0.2, 1);
            height: 100%;
        }
        .service-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 20px 50px rgba(0,0,0,0.08);
            border-color: #22c55e;
        }
        .service-icon {
            width: 60px; height: 60px;
            background: rgba(212,168,67,0.1);
            border-radius: 14px;
            display: flex; align-items: center; justify-content: center;
            font-size: 24px;
            color: #22c55e;
            margin-bottom: 20px;
            transition: all 0.3s ease;
        }
        .service-card:hover .service-icon {
            background: #22c55e;
            color: #fff;
        }

        /* Project Card */
        /* Team Cards */
        .team-card {
            background: #fff; border-radius: 16px; text-align: center;
            border: 1px solid #22c55e; transition: all 0.35s ease;
        }
        .team-card:hover {
            transform: translateY(-6px);
            box-shadow: 0 20px 50px rgba(0,0,0,0.08);
        }
        .team-card .team-img {
            width: 120px; height: 120px; border-radius: 50%; object-fit: cover;
            margin: 0 auto; border: 4px solid #22c55e; box-shadow: 0 4px 15px rgba(34,197,94,0.25);
            transition: transform 0.5s ease;
        }
        .team-card:hover .team-img { transform: scale(1.08); }
        .team-card .team-img-placeholder {
            width: 120px; height: 120px; border-radius: 50%; object-fit: cover;
            margin: 0 auto; border: 4px solid #22c55e;
            background: #f1f5f9; display: flex; align-items: center; justify-content: center;
            transition: transform 0.5s ease;
        }
        .team-card:hover .team-img-placeholder { transform: scale(1.08); }

        .project-card {
            border-radius: 12px;
            overflow: hidden;
            background: #fff;
            border: 1px solid #eef0f2;
            transition: all 0.35s ease;
            height: 100%;
        }
        .project-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 15px 40px rgba(0,0,0,0.08);
        }
        .project-card .proj-img {
            height: 200px;
            width: 100%;
            object-fit: cover;
            transition: transform 0.5s ease;
        }
        .project-card:hover .proj-img { transform: scale(1.05); }
        .project-card .img-carousel {
            height: 200px;
        }
        .project-tag {
            position: absolute; top: 12px; left: 12px;
            background: #22c55e;
            color: #fff;
            font-size: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 4px 12px;
            border-radius: 50px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.15);
        }

        /* Stat Item */
        .stat-number {
            font-size: clamp(24px, 3vw, 36px);
            font-weight: 700;
            color: #22c55e;
            line-height: 1.1;
        }
        .stat-label {
            font-size: 11px;
            color: #000;
            text-transform: uppercase;
            letter-spacing: 1px;
            font-weight: 500;
        }

        /* Testimonial */
        .testimonial-card {
            background: #fff;
            border-radius: 16px;
            padding: 32px;
            border: 1px solid #eef0f2;
        }

        /* Page Hero */
        .page-hero {
            padding: 160px 0 80px;
            background: linear-gradient(160deg, #0a0f1a 0%, #0f1a2e 100%);
            position: relative; overflow: hidden;
        }

        /* Animations */
        .fade-up { opacity: 0; transform: translateY(30px); transition: all 0.7s cubic-bezier(0.4, 0, 0.2, 1); }
        .fade-up.visible { opacity: 1; transform: translateY(0); }
        .fade-up.visible[data-delay="100"] { transition-delay: 0.1s; }
        .fade-up.visible[data-delay="200"] { transition-delay: 0.2s; }
        .fade-up.visible[data-delay="300"] { transition-delay: 0.3s; }
        .fade-up.visible[data-delay="400"] { transition-delay: 0.4s; }
.fade-up.visible[data-delay="500"] { transition-delay: 0.5s; }
.fade-up.visible[data-delay="600"] { transition-delay: 0.6s; }
.fade-up.visible[data-delay="700"] { transition-delay: 0.7s; }
.fade-up.visible[data-delay="800"] { transition-delay: 0.8s; }
.fade-up.visible[data-delay="900"] { transition-delay: 0.9s; }

.zoom-in.visible[data-delay="100"] { transition-delay: 0.1s; }
.zoom-in.visible[data-delay="200"] { transition-delay: 0.2s; }
.zoom-in.visible[data-delay="300"] { transition-delay: 0.3s; }
.zoom-in.visible[data-delay="400"] { transition-delay: 0.4s; }
.zoom-in.visible[data-delay="500"] { transition-delay: 0.5s; }
.zoom-in.visible[data-delay="600"] { transition-delay: 0.6s; }
.zoom-in.visible[data-delay="700"] { transition-delay: 0.7s; }
.zoom-in.visible[data-delay="800"] { transition-delay: 0.8s; }
.zoom-in.visible[data-delay="900"] { transition-delay: 0.9s; }

.slide-down.visible[data-delay="100"] { transition-delay: 0.1s; }
.slide-down.visible[data-delay="200"] { transition-delay: 0.2s; }
.slide-down.visible[data-delay="300"] { transition-delay: 0.3s; }
.slide-down.visible[data-delay="400"] { transition-delay: 0.4s; }
.slide-down.visible[data-delay="500"] { transition-delay: 0.5s; }
.slide-down.visible[data-delay="600"] { transition-delay: 0.6s; }
.slide-down.visible[data-delay="700"] { transition-delay: 0.7s; }
.slide-down.visible[data-delay="800"] { transition-delay: 0.8s; }
.slide-down.visible[data-delay="900"] { transition-delay: 0.9s; }

.flip-in.visible[data-delay="100"] { transition-delay: 0.1s; }
.flip-in.visible[data-delay="200"] { transition-delay: 0.2s; }
.flip-in.visible[data-delay="300"] { transition-delay: 0.3s; }
.flip-in.visible[data-delay="400"] { transition-delay: 0.4s; }
.flip-in.visible[data-delay="500"] { transition-delay: 0.5s; }
.flip-in.visible[data-delay="600"] { transition-delay: 0.6s; }
.flip-in.visible[data-delay="700"] { transition-delay: 0.7s; }
.flip-in.visible[data-delay="800"] { transition-delay: 0.8s; }
.flip-in.visible[data-delay="900"] { transition-delay: 0.9s; }

.bounce-in.visible[data-delay="100"] { transition-delay: 0.1s; }
.bounce-in.visible[data-delay="200"] { transition-delay: 0.2s; }
.bounce-in.visible[data-delay="300"] { transition-delay: 0.3s; }
.bounce-in.visible[data-delay="400"] { transition-delay: 0.4s; }
.bounce-in.visible[data-delay="500"] { transition-delay: 0.5s; }
.bounce-in.visible[data-delay="600"] { transition-delay: 0.6s; }
.bounce-in.visible[data-delay="700"] { transition-delay: 0.7s; }
.bounce-in.visible[data-delay="800"] { transition-delay: 0.8s; }
.bounce-in.visible[data-delay="900"] { transition-delay: 0.9s; }

.rotate-in.visible[data-delay="100"] { transition-delay: 0.1s; }
.rotate-in.visible[data-delay="200"] { transition-delay: 0.2s; }
.rotate-in.visible[data-delay="300"] { transition-delay: 0.3s; }
.rotate-in.visible[data-delay="400"] { transition-delay: 0.4s; }
.rotate-in.visible[data-delay="500"] { transition-delay: 0.5s; }
.rotate-in.visible[data-delay="600"] { transition-delay: 0.6s; }
.rotate-in.visible[data-delay="700"] { transition-delay: 0.7s; }
.rotate-in.visible[data-delay="800"] { transition-delay: 0.8s; }
.rotate-in.visible[data-delay="900"] { transition-delay: 0.9s; }

.slide-right.visible[data-delay="100"] { transition-delay: 0.1s; }
.slide-right.visible[data-delay="200"] { transition-delay: 0.2s; }
.slide-right.visible[data-delay="300"] { transition-delay: 0.3s; }
.slide-right.visible[data-delay="400"] { transition-delay: 0.4s; }
.slide-right.visible[data-delay="500"] { transition-delay: 0.5s; }
.slide-right.visible[data-delay="600"] { transition-delay: 0.6s; }
.slide-right.visible[data-delay="700"] { transition-delay: 0.7s; }
.slide-right.visible[data-delay="800"] { transition-delay: 0.8s; }
.slide-right.visible[data-delay="900"] { transition-delay: 0.9s; }

.slide-left.visible[data-delay="100"] { transition-delay: 0.1s; }
.slide-left.visible[data-delay="200"] { transition-delay: 0.2s; }
.slide-left.visible[data-delay="300"] { transition-delay: 0.3s; }
.slide-left.visible[data-delay="400"] { transition-delay: 0.4s; }
.slide-left.visible[data-delay="500"] { transition-delay: 0.5s; }
.slide-left.visible[data-delay="600"] { transition-delay: 0.6s; }
.slide-left.visible[data-delay="700"] { transition-delay: 0.7s; }
.slide-left.visible[data-delay="800"] { transition-delay: 0.8s; }
.slide-left.visible[data-delay="900"] { transition-delay: 0.9s; }

.fade-in-left { opacity: 0; transform: translateX(-40px); transition: all 0.7s cubic-bezier(0.4, 0, 0.2, 1); }
        .fade-in-left.visible { opacity: 1; transform: translateX(0); }

        .fade-in-right { opacity: 0; transform: translateX(40px); transition: all 0.7s cubic-bezier(0.4, 0, 0.2, 1); }
        .fade-in-right.visible { opacity: 1; transform: translateX(0); }

        .scale-in { opacity: 0; transform: scale(0.85); transition: all 0.6s cubic-bezier(0.4, 0, 0.2, 1); }
        .scale-in.visible { opacity: 1; transform: scale(1); }

        .counter-number { display: inline-block; }
        .counter-number.counting { animation: countPulse 0.3s ease; }
        @keyframes countPulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.08); }
            100% { transform: scale(1); }
        }

        @keyframes shimmer {
            0% { background-position: -200% center; }
            100% { background-position: 200% center; }
        }

        /* New Animation Classes */
        .zoom-in { opacity: 0; transform: scale(0.6); transition: all 0.7s cubic-bezier(0.4, 0, 0.2, 1); }
        .zoom-in.visible { opacity: 1; transform: scale(1); }

        .slide-down { opacity: 0; transform: translateY(-40px); transition: all 0.7s cubic-bezier(0.4, 0, 0.2, 1); }
        .slide-down.visible { opacity: 1; transform: translateY(0); }

        .flip-in { opacity: 0; perspective: 1000px; transform: rotateY(40deg); transition: all 0.7s cubic-bezier(0.4, 0, 0.2, 1); }
        .flip-in.visible { opacity: 1; transform: rotateY(0); }

        .bounce-in { opacity: 0; transform: scale(0.3); transition: all 0.6s cubic-bezier(0.68, -0.55, 0.265, 1.55); }
        .bounce-in.visible { opacity: 1; transform: scale(1); }

        .rotate-in { opacity: 0; transform: rotate(-15deg) scale(0.8); transition: all 0.7s cubic-bezier(0.4, 0, 0.2, 1); }
        .rotate-in.visible { opacity: 1; transform: rotate(0) scale(1); }

        .slide-right { opacity: 0; transform: translateX(-60px); transition: all 0.7s cubic-bezier(0.4, 0, 0.2, 1); }
        .slide-right.visible { opacity: 1; transform: translateX(0); }

        .slide-left { opacity: 0; transform: translateX(60px); transition: all 0.7s cubic-bezier(0.4, 0, 0.2, 1); }
        .slide-left.visible { opacity: 1; transform: translateX(0); }

        .card-hover {
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .card-hover:hover {
            transform: translateY(-8px) scale(1.02);
            box-shadow: 0 20px 50px rgba(0,0,0,0.12);
        }

        .img-zoom {
            overflow: hidden;
        }
        .img-zoom img {
            transition: transform 0.6s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .img-zoom:hover img {
            transform: scale(1.12);
        }
        .shimmer-text {
            background: linear-gradient(90deg, #22c55e 0%, #f5d78e 50%, #22c55e 100%);
            background-size: 200% auto;
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            animation: shimmer 3s ease-in-out infinite;
        }

        @keyframes float {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-8px); }
        }
        .float-anim { animation: float 3s ease-in-out infinite; }

        @keyframes pulse-glow {
            0%, 100% { box-shadow: 0 0 0 0 rgba(212,168,67,0.4); }
            50% { box-shadow: 0 0 0 12px rgba(212,168,67,0); }
        }
        .pulse-glow { animation: pulse-glow 2s ease-in-out infinite; }

        @keyframes spin { to { transform: rotate(360deg); } }

        .hero-section-sm { min-height: 80vh; }
        .hero-section-sm .hero-content { min-height: 80vh; }

        .service-img, .project-img, .proj-img { height: 200px; width: 100%; object-fit: cover; transition: transform 0.5s ease; }
        .service-card:hover .service-img, .project-card:hover .project-img, .project-card:hover .proj-img { transform: scale(1.05); }

        .mobile-close {
            position: absolute; top: 12px; right: 16px; color: #fff; font-size: 24px;
            cursor: pointer; display: none; z-index: 201; background: none; border: none;
            line-height: 1;
        }
        .nav-links.mobile-open .mobile-close { display: block; }

        @media (max-width: 900px) {
            .nav-links { display: none; }
            .mobile-toggle { display: block !important; z-index: 300; position: relative; }
            .section-padding { padding: 60px 0; }
            .hero-content { padding: 120px 0 60px; min-height: 90vh; }
            .hero-section-sm .hero-content { padding: 120px 0 60px; min-height: 90vh; }
            .dropdown-menu { position: static; opacity: 1; visibility: visible; transform: none; background: transparent; border: none; padding: 0 0 0 12px; box-shadow: none; }
            .dropdown-menu a { padding: 6px 14px; font-size: 13px; background: #0f1a2e; border-radius: 6px; margin: 2px 0; }
            .dropdown-menu a:hover { background: #1a2740; }
            .nav-links.mobile-open { display: flex; flex-direction: column; position: fixed; inset: 0; background: #0a0f1a; z-index: 200; padding: 56px 16px 16px; gap: 4px; justify-content: flex-start; }
            .nav-links.mobile-open > li { flex-shrink: 0; }
            .nav-links.mobile-open > li > a { padding: 10px 16px; font-size: 14px; background: #0f1a2e; border-radius: 8px; }
            .nav-links.mobile-open > li > a:hover { background: #1a2740; }
            .nav-links.mobile-open .btn-quote { margin: 4px 0; padding: 10px 16px !important; font-size: 13px !important; text-align: center; background: linear-gradient(135deg, #22c55e, #16a34a) !important; color: #0a0f1a !important; border-radius: 8px; }
            .sub-nav { display: none; }
            body.menu-open { overflow: hidden; }
        }

        @media (max-width: 640px) {
            .hero-content { padding: 100px 0 40px; min-height: 85vh; }
            .hero-section-sm .hero-content { padding: 100px 0 40px; min-height: 85vh; }
            .section-padding { padding: 40px 0; }
            .hero-title { font-size: clamp(28px, 10vw, 36px); }
            .hero-desc { font-size: 15px; }
            .section-title { font-size: clamp(22px, 8vw, 28px); }
            .stat-number { font-size: clamp(20px, 10vw, 28px); }
            .service-card { padding: 24px 16px; }
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
            }
            .fade-up, .fade-in-left, .fade-in-right, .scale-in,
            .zoom-in, .slide-down, .flip-in, .bounce-in, .rotate-in,
            .slide-right, .slide-left { opacity: 1 !important; transform: none !important; }
            .hero-slide { opacity: 1 !important; transform: none !important; }
            .hero-subtitle, .hero-title, .hero-desc,
            .hero-content .flex-wrap { opacity: 1 !important; transform: none !important; animation: none !important; }
        }

        /* Floating Action Buttons */
        .fab-container {
            position: fixed;
            bottom: 24px;
            left: 24px;
            z-index: 999;
            display: flex;
            flex-direction: column-reverse;
            gap: 12px;
            align-items: center;
        }
        .fab-item {
            width: 48px; height: 48px; border-radius: 50%; color: #fff; border: none; cursor: pointer;
            font-size: 18px; box-shadow: 0 4px 15px rgba(0,0,0,0.2);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            display: flex; align-items: center; justify-content: center; text-decoration: none;
            position: relative;
        }
        .fab-item:hover { transform: scale(1.15); }
        .fab-item.call { background: #22c55e; }
        .fab-item.whatsapp { background: #25d366; }
        .fab-item.instagram { background: linear-gradient(135deg, #f58529, #dd2a7b, #8134af); }
        .fab-item.hidden-fab { background: #64748b; }
        .fab-container.hide-main .call,
        .fab-container.hide-main .whatsapp,
        .fab-container.hide-main .instagram { display: none; }
        .fab-tooltip {
            position: absolute; left: 56px;
            background: rgba(0,0,0,0.8); color: #fff; padding: 4px 10px;
            border-radius: 6px; font-size: 12px; white-space: nowrap;
            opacity: 0; pointer-events: none; transition: opacity 0.2s ease;
        }
        .fab-item:hover .fab-tooltip { opacity: 1; }

        /* Image Carousel */
        .img-carousel {
            position: relative; overflow: hidden; width: 100%; height: 260px;
            user-select: none;
        }
        .img-carousel .img-track {
            display: flex; height: 100%; transition: transform 0.5s cubic-bezier(0.25, 0.46, 0.45, 0.94);
            will-change: transform;
        }
        .img-carousel .img-track img {
            flex-shrink: 0; width: 100%; height: 100%; object-fit: cover;
            -webkit-user-drag: none; user-select: none;
        }
        .img-carousel .carousel-btn {
            position: absolute; top: 50%; transform: translateY(-50%);
            width: 36px; height: 36px; border-radius: 50%;
            background: rgba(255,255,255,0.85); border: none;
            cursor: pointer; display: flex; align-items: center; justify-content: center;
            opacity: 0; transition: all 0.3s ease; z-index: 5;
            box-shadow: 0 2px 8px rgba(0,0,0,0.15); color: #1e293b; font-size: 14px;
        }
        .img-carousel:hover .carousel-btn { opacity: 1; }
        .img-carousel .carousel-btn:hover { background: #fff; transform: translateY(-50%) scale(1.1); }
        .img-carousel .carousel-btn.prev { left: 10px; }
        .img-carousel .carousel-btn.next { right: 10px; }
        .img-carousel .carousel-dots {
            position: absolute; bottom: 10px; left: 50%; transform: translateX(-50%);
            display: flex; gap: 5px; z-index: 5;
        }
        .img-carousel .carousel-dots span {
            width: 8px; height: 8px; border-radius: 50%;
            background: rgba(255,255,255,0.45); cursor: pointer;
            transition: all 0.3s ease;
        }
        .img-carousel .carousel-dots span.active { background: #22c55e; width: 22px; border-radius: 4px; }
        .img-carousel .carousel-dots span:hover { background: rgba(255,255,255,0.8); }
    </style>
</head>
<body>

<!-- Page Loader -->
<div id="pageLoader" style="position:fixed; inset:0; z-index:99999; background:#0a0f1a; display:flex; flex-direction:column; align-items:center; justify-content:center; transition:opacity 0.5s, visibility 0.5s;">
    <div style="width:60px; height:60px; border:4px solid rgba(212,168,67,0.15); border-top-color:#22c55e; border-radius:50%; animation:spin 0.8s linear infinite;"></div>
    <div id="loaderPercent" style="margin-top:24px; color:#22c55e; font-size:36px; font-weight:800; font-family:Inter,sans-serif;">0%</div>
    <div style="margin-top:8px; color:#64748b; font-size:12px; letter-spacing:2px; text-transform:uppercase;">Loading</div>
</div>

<!-- Top Bar -->
<div class="top-bar">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex items-center justify-between">
        <div class="flex items-center gap-4">
            <?php $top_socials = $social_links['links'] ?? []; ?>
            <?php if(!empty($top_socials)): ?>
                <?php foreach(array_slice($top_socials, 0, 5) as $ts): ?>
                <a href="<?php echo text($ts['url'] ?? '#'); ?>" target="_blank"><i class="<?php echo text($ts['icon'] ?? 'fab fa-globe'); ?>"></i></a>
                <?php endforeach; ?>
            <?php else: ?>
            <a href="https://x.com" target="_blank"><i class="fab fa-x-twitter"></i></a>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Navbar -->
<nav class="navbar" id="navbar">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 navbar-inner">
        <a href="home.php" class="flex items-center gap-3 no-underline">
            <div class="w-10 h-10 bg-[#22c55e] rounded-lg flex items-center justify-center">
                <i class="fas fa-hard-hat text-[#0a0f1a] text-lg"></i>
            </div>
            <div>
                <span class="text-white font-bold text-lg leading-none block" style="letter-spacing: -0.5px;">SURE</span>
                <span class="text-[#22c55e] text-[10px] font-semibold uppercase tracking-widest block">Engineering</span>
            </div>
        </a>

        <ul class="nav-links" id="navLinks">
            <button class="mobile-close" onclick="closeMobileMenu()">&times;</button>
            <li><a href="home.php" class="<?php echo $current_page == 'home.php' ? 'active' : ''; ?>">Home</a></li>
            <li>
                <a href="#">About Us <i class="fas fa-chevron-down"></i></a>
                <div class="dropdown-menu">
                    <a href="about.php">About us</a>
                    <a href="about.php?section=history">Our History</a>
                    <a href="about.php?section=team">Our Team</a>
                    <a href="about.php?section=values">Core Values</a>
                    <a href="about.php?section=profile">Company Profile</a>
                    <a href="about.php?section=awards">Company Awards</a>
                    <a href="about.php?section=career">Career</a>
                </div>
            </li>
            <li><a href="services.php" class="<?php echo $current_page == 'services.php' ? 'active' : ''; ?>">Our Services</a></li>
            <li><a href="projects.php" class="<?php echo $current_page == 'projects.php' ? 'active' : ''; ?>">Projects</a></li>
            <li>
                <a href="#">Blog <i class="fas fa-chevron-down"></i></a>
                <div class="dropdown-menu">
                    <a href="#">Sure Community</a>
                </div>
            </li>
            <li><a href="contact.php" class="<?php echo $current_page == 'contact.php' ? 'active' : ''; ?>">Contact</a></li>
            <li><a href="build.php" class="btn-quote">Get A Quote <i class="fas fa-arrow-right ml-1"></i></a></li>
        </ul>

        <button class="mobile-toggle hidden text-white text-2xl" onclick="toggleMobileMenu()">
            <i class="fas fa-bars"></i>
        </button>
    </div>
</nav>

<!-- Horizontal Nav -->
<div class="sub-nav" style="background: #0a0f1a; border-bottom: 1px solid rgba(255,255,255,0.05); overflow-x: auto;">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex items-center gap-1" style="white-space: nowrap;">
        <a href="home.php" class="<?php echo $current_page == 'home.php' ? 'active' : ''; ?>" style="display:inline-block; padding:12px 20px; color:<?php echo $current_page == 'home.php' ? '#22c55e' : '#94a3b8'; ?>; font-size:13px; font-weight:500; text-decoration:none; border-bottom:2px solid <?php echo $current_page == 'home.php' ? '#22c55e' : 'transparent'; ?>; transition:all 0.3s;">Home</a>
        <a href="about.php" class="<?php echo $current_page == 'about.php' ? 'active' : ''; ?>" style="display:inline-block; padding:12px 20px; color:<?php echo $current_page == 'about.php' ? '#22c55e' : '#94a3b8'; ?>; font-size:13px; font-weight:500; text-decoration:none; border-bottom:2px solid <?php echo $current_page == 'about.php' ? '#22c55e' : 'transparent'; ?>; transition:all 0.3s;">About Us</a>
        <a href="projects.php" class="<?php echo $current_page == 'projects.php' ? 'active' : ''; ?>" style="display:inline-block; padding:12px 20px; color:<?php echo $current_page == 'projects.php' ? '#22c55e' : '#94a3b8'; ?>; font-size:13px; font-weight:500; text-decoration:none; border-bottom:2px solid <?php echo $current_page == 'projects.php' ? '#22c55e' : 'transparent'; ?>; transition:all 0.3s;">Projects</a>
        <a href="services.php" class="<?php echo $current_page == 'services.php' ? 'active' : ''; ?>" style="display:inline-block; padding:12px 20px; color:<?php echo $current_page == 'services.php' ? '#22c55e' : '#94a3b8'; ?>; font-size:13px; font-weight:500; text-decoration:none; border-bottom:2px solid <?php echo $current_page == 'services.php' ? '#22c55e' : 'transparent'; ?>; transition:all 0.3s;">Services</a>
        <a href="#" style="display:inline-block; padding:12px 20px; color:#94a3b8; font-size:13px; font-weight:500; text-decoration:none; border-bottom:2px solid transparent; transition:all 0.3s;">Blog</a>
        <a href="contact.php" class="<?php echo $current_page == 'contact.php' ? 'active' : ''; ?>" style="display:inline-block; padding:12px 20px; color:<?php echo $current_page == 'contact.php' ? '#22c55e' : '#94a3b8'; ?>; font-size:13px; font-weight:500; text-decoration:none; border-bottom:2px solid <?php echo $current_page == 'contact.php' ? '#22c55e' : 'transparent'; ?>; transition:all 0.3s;">Contact</a>
    </div>
</div>
