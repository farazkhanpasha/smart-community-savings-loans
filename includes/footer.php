      </main>

      <footer class="app-footer">
        <div class="container">
          <span>© <?= date('Y') ?> <?= e(APP_NAME) ?> · v<?= e(APP_VERSION) ?></span>
        </div>
      </footer>
<?php if (!empty($__user)): ?>
    </div><!-- /.app-main-wrap -->
  </div><!-- /.app-shell -->
<?php endif; ?>

<script>
(function() {
  var toggle = document.getElementById('themeToggle');
  if (toggle) {
    toggle.addEventListener('click', function() {
      var cur = document.documentElement.getAttribute('data-theme') === 'light' ? 'light' : 'dark';
      var next = cur === 'light' ? 'dark' : 'light';
      document.documentElement.setAttribute('data-theme', next);
      try { localStorage.setItem('sc-theme', next); } catch (e) {}
      window.dispatchEvent(new CustomEvent('themechange', { detail: { theme: next } }));
    });
  }

  // Desktop sidebar collapse toggle
  var collapseBtn = document.getElementById('sidebarCollapseToggle');
  if (collapseBtn) {
    collapseBtn.addEventListener('click', function() {
      var collapsed = document.documentElement.classList.toggle('sidebar-collapsed');
      try { localStorage.setItem('sc-sidebar', collapsed ? 'collapsed' : 'expanded'); } catch (e) {}
      setTimeout(function() { window.dispatchEvent(new Event('resize')); }, 240);
    });
  }

  // Mobile sidebar slide-in drawer
  var mobileBtn = document.getElementById('sidebarMobileToggle');
  var sidebar = document.getElementById('appSidebar');
  var backdrop = document.getElementById('sidebarBackdrop');
  function setMobileSidebar(open) {
    if (!sidebar) return;
    sidebar.classList.toggle('is-open', open);
    if (backdrop) backdrop.classList.toggle('is-open', open);
    if (mobileBtn) mobileBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
  }
  if (mobileBtn && sidebar) {
    mobileBtn.addEventListener('click', function() {
      setMobileSidebar(!sidebar.classList.contains('is-open'));
    });
  }
  if (backdrop) {
    backdrop.addEventListener('click', function() { setMobileSidebar(false); });
  }

  // Sidebar category accordion
  var sidebarNav = document.getElementById('mainNav');

  if (sidebarNav) {
    sidebarNav.querySelectorAll('.sidebar-group-label').forEach(function(group) {
      var items = [];
      var next = group.nextElementSibling;

      while (next && !next.classList.contains('sidebar-group-label')) {
        if (next.classList.contains('sidebar-nav-item')) items.push(next);
        next = next.nextElementSibling;
      }

      var open = items.some(function(item) {
        return item.classList.contains('active');
      });

      function setOpen(value) {
        open = value;
        group.setAttribute('aria-expanded', value ? 'true' : 'false');
        items.forEach(function(item) { item.hidden = !value; });
      }

      setOpen(open);
      group.addEventListener('click', function() { setOpen(!open); });
    });
  }


  // Guest mobile nav toggle
  var navToggle = document.getElementById('navToggle');
  var mainNav = document.getElementById('mainNav');
  if (navToggle && mainNav) {
    navToggle.addEventListener('click', function() {
      var open = mainNav.classList.toggle('nav-open');
      navToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  }

  // Dropdown menus (user profile menu & any remaining dropdowns)
  document.querySelectorAll('.nav-dropdown .nav-drop-btn').forEach(function(btn) {
    btn.addEventListener('click', function(e) {
      e.stopPropagation();
      var parent = btn.closest('.nav-dropdown');
      var willOpen = !parent.classList.contains('open');
      document.querySelectorAll('.nav-dropdown.open').forEach(function(d) {
        if (d !== parent) {
          d.classList.remove('open');
          var b = d.querySelector('.nav-drop-btn');
          if (b) b.setAttribute('aria-expanded', 'false');
        }
      });
      parent.classList.toggle('open', willOpen);
      btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
    });
  });

  document.addEventListener('click', function(e) {
    if (!e.target.closest('.nav-dropdown')) {
      document.querySelectorAll('.nav-dropdown.open').forEach(function(d) {
        d.classList.remove('open');
        var b = d.querySelector('.nav-drop-btn');
        if (b) b.setAttribute('aria-expanded', 'false');
      });
    }
  });

  // Password show/hide toggles
  document.querySelectorAll('.pw-toggle').forEach(function(btn) {
    btn.addEventListener('click', function() {
      var wrap = btn.closest('.input-wrap');
      var inp = wrap ? wrap.querySelector('input') : null;
      if (!inp) return;
      var show = inp.type === 'password';
      inp.type = show ? 'text' : 'password';
      btn.classList.toggle('is-shown', show);
      btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    });
  });
})();
</script>

<!-- Chart.js (only loaded on pages that need it) -->
<?php if (!empty($__loadChartJs)): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<?php endif; ?>

</body>
</html>
