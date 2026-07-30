<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once '../../config/db.php';
redirectIfNotAuthorized(['manager']);

$database = new Database();
$db = $database->getConnection();

$page = $_GET['page'] ?? 'dashboard';

$allowed_pages = [
    'dashboard' => ['file' => 'dashboard.php', 'switch_role' => false],
    'projects' => ['file' => 'projects.php', 'switch_role' => false],
    'tasks' => ['file' => '../admin/manage_tasks.php', 'switch_role' => true],
    'workers' => ['file' => '../admin/manage_workers.php', 'switch_role' => true],
    'attendance' => ['file' => '../admin/manage_attendance.php', 'switch_role' => true],
    'salary' => ['file' => '../admin/salary.php', 'switch_role' => true],
    'materials' => ['file' => '../admin/manage_materials.php', 'switch_role' => true],
    'equipment' => ['file' => '../admin/equipment.php', 'switch_role' => true],
    'suppliers' => ['file' => '../admin/suppliers.php', 'switch_role' => true],
    'expenses' => ['file' => '../admin/manage_expense.php', 'switch_role' => true],
    'budget' => ['file' => '../admin/budget.php', 'switch_role' => true],
    'reports' => ['file' => '../admin/reports.php', 'switch_role' => true],
    'messages' => ['file' => '../admin/messages.php', 'switch_role' => true],
    'notifications' => ['file' => '../admin/notifications.php', 'switch_role' => true],
    'blogs' => ['file' => '../admin/manage_blogs.php', 'switch_role' => true, 'title' => 'Blogs'],
    'profile' => ['file' => '../admin/profile.php', 'switch_role' => true],
];

if (!isset($allowed_pages[$page])) {
    $page = 'dashboard';
}

include '../../includes/header.php';
include '../../includes/sidebar.php';
?>

<div class="px-4 sm:px-6 lg:px-8 py-8 w-full" id="pageContent">
<?php
if (isset($allowed_pages[$page])) {
    $page_info = $allowed_pages[$page];
    $file_path = $page_info['file'];

    if ($page_info['switch_role']) {
        $_SESSION['managed_by'] = $_SESSION['user_id'];
        $_SESSION['role'] = 'admin';
    }

    ob_start();
    include $file_path;
    $full_html = ob_get_clean();

    if ($page_info['switch_role']) {
        $_SESSION['role'] = 'manager';
        unset($_SESSION['managed_by']);
    }

    $parts = explode('id="mainContent">', $full_html);
    $content_part = end($parts);

    $content_part = preg_replace('/<\/div>\s*<script>\s*function toggleSidebar\s*\(\)\s*\{.*/s', '', $content_part);

    echo $content_part;
} else {
    echo '<div class="text-center py-12"><h2 class="text-2xl font-bold text-gray-600">Page not found</h2></div>';
}
?>
</div>

<style>
.animate-spin {
    animation: spin 1s linear infinite;
}
@keyframes spin {
    from { transform: rotate(0deg); }
    to { transform: rotate(360deg); }
}
</style>

<script>
document.querySelectorAll('.sidebar-link').forEach(function(link) {
    link.addEventListener('click', function(e) {
        var href = this.getAttribute('href');
        if (href && href.indexOf('index.php?page=') === 0) {
            e.preventDefault();
            var page = href.replace('index.php?page=', '').split('&')[0];

            history.pushState({page: page}, '', href);

            loadPage(page);
        }
    });
});

function loadPage(page) {
    var content = document.getElementById('pageContent');
    if (!content) return;
    content.innerHTML = '<div class="flex justify-center items-center py-20"><div class="text-center"><div class="animate-spin rounded-full h-12 w-12 border-b-2 border-blue-600 mx-auto"></div><p class="mt-4 text-gray-500">Loading...</p></div></div>';

    var xhr = new XMLHttpRequest();
    xhr.open('GET', 'fetch_page.php?page=' + encodeURIComponent(page), true);
    xhr.onload = function() {
        if (xhr.status === 200) {
            var res = JSON.parse(xhr.responseText);
            if (res.success) {
                content.innerHTML = res.html;
                document.title = res.title || 'Sure Engineering Group Ltd - Construction Management';
                document.querySelectorAll('.sidebar-link').forEach(function(l) {
                    l.classList.remove('active');
                    if (l.getAttribute('href') === 'index.php?page=' + page) {
                        l.classList.add('active');
                    }
                });
                content.querySelectorAll('form').forEach(function(f) {
                    var action = f.getAttribute('action');
                    if (action && action.indexOf('../admin/') !== -1) {
                        f.setAttribute('action', 'index.php?page=' + page);
                    }
                });
            } else {
            } else {
                if (res.redirect) {
                    window.location.href = res.redirect;
                } else {
                    content.innerHTML = '<div class="text-center py-12"><h2 class="text-xl font-bold text-red-600">Error</h2><p class="text-gray-500 mt-2">' + (res.error || 'Failed to load page') + '</p></div>';
                }
            }
        } else {
            content.innerHTML = '<div class="text-center py-12"><h2 class="text-xl font-bold text-red-600">Error loading page</h2></div>';
        }
    };
    xhr.onerror = function() {
        content.innerHTML = '<div class="text-center py-12"><h2 class="text-xl font-bold text-red-600">Network error</h2></div>';
    };
    xhr.send();
}

window.addEventListener('popstate', function(e) {
    if (e.state && e.state.page) {
        loadPage(e.state.page);
    }
});
</script>

<?php include '../../includes/footer.php'; ?>
