<footer class="app-footer">
  <div class="container">
    <span>© <?= date('Y') ?> <?= e(APP_NAME) ?> · v<?= e(APP_VERSION) ?></span>
  </div>
</footer>

<!-- Chart.js (only loaded on pages that need it) -->
<?php if (!empty($__loadChartJs)): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<?php endif; ?>

</body>
</html>