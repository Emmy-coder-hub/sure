</div>

<script>
    function toggleSidebar() {
        const sidebar = document.getElementById('sidebar');
        const overlay = document.getElementById('mobileOverlay');
        sidebar.classList.toggle('open');
        overlay.classList.toggle('open');
    }
    
    function closeSidebar() {
        const sidebar = document.getElementById('sidebar');
        const overlay = document.getElementById('mobileOverlay');
        sidebar.classList.remove('open');
        overlay.classList.remove('open');
    }
    
    // Add mobile menu button
    document.addEventListener('DOMContentLoaded', function() {
        const topBar = document.querySelector('.top-bar');
        if (topBar && !document.querySelector('#mobileMenuBtn')) {
            const menuBtn = document.createElement('button');
            menuBtn.id = 'mobileMenuBtn';
            menuBtn.className = 'md:hidden text-gray-500 mr-3';
            menuBtn.innerHTML = '<i class="fas fa-bars text-lg"></i>';
            menuBtn.onclick = toggleSidebar;
            topBar.insertBefore(menuBtn, topBar.firstChild);
        }
        
        window.addEventListener('resize', function() {
            if (window.innerWidth > 768) closeSidebar();
        });
    });
    
    function showNotification(message, type = 'info') {
        const colors = { success: '#059669', error: '#dc2626', warning: '#d97706', info: '#0f2b4a' };
        const notification = document.createElement('div');
        notification.className = 'fixed top-20 right-4 bg-white border rounded-lg shadow-lg px-4 py-3 z-50 transition-all duration-300 transform translate-x-full';
        notification.style.borderLeftColor = colors[type];
        notification.style.borderLeftWidth = '4px';
        notification.innerHTML = `<div class="flex items-center space-x-3"><i class="fas fa-${type == 'success' ? 'check-circle' : type == 'error' ? 'exclamation-circle' : 'info-circle'}" style="color: ${colors[type]}"></i><span class="text-sm text-gray-700">${message}</span></div>`;
        document.body.appendChild(notification);
        setTimeout(() => { notification.classList.remove('translate-x-full'); notification.classList.add('translate-x-0'); }, 100);
        setTimeout(() => { notification.classList.remove('translate-x-0'); notification.classList.add('translate-x-full'); setTimeout(() => notification.remove(), 300); }, 3000);
    }
</script>
</body>
</html>