document.addEventListener('DOMContentLoaded', function() {
    // Tabs Logic
    const tabs = document.querySelectorAll('.apex-nav-tab');
    const sections = document.querySelectorAll('.apex-section');
    
    tabs.forEach(tab => {
        tab.addEventListener('click', function(e) {
            e.preventDefault();
            
            // Remove active class from all
            tabs.forEach(t => t.classList.remove('nav-tab-active'));
            sections.forEach(s => s.classList.remove('active'));
            
            // Add active class to current
            this.classList.add('nav-tab-active');
            const targetId = this.getAttribute('href').substring(1);
            document.getElementById(targetId).classList.add('active');
        });
    });

    // Clear Cache Logic
    const purgeBtn = document.getElementById('apex-clear-cache-admin');
    if (purgeBtn) {
        purgeBtn.addEventListener('click', function() {
            var btn = this;
            var originalText = btn.textContent;
            btn.textContent = 'Clearing...';
            btn.disabled = true;

            fetch(apexOptimize.ajaxUrl, {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'action=apex_clear_cache&nonce=' + apexOptimize.nonce
            }).then(res => res.json()).then(data => {
                alert(data.success ? 'Cache Cleared!' : 'Error clearing cache.');
                btn.textContent = originalText;
                btn.disabled = false;
            }).catch(err => {
                console.error(err);
                alert('Request failed');
                btn.textContent = originalText;
                btn.disabled = false;
            });
        });
    }
});
