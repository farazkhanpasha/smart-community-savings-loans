<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/projects_repo.php';

// If already logged in, send to dashboard
if (current_user()) {
    redirect(BASE_URL . 'public/dashboard.php');
}

// Public stats (no login required)
$totalProjects = count(projects_all());
$recentProjects = array_slice(projects_all(), 0, 3);

$pageTitle = 'Welcome';
require __DIR__ . '/../includes/header.php';
?>

<!-- ============ HERO ============ -->
<section class="hero">
  <div class="hero-inner">
    <div class="hero-badge">Community Finance Platform</div>
    <h1 class="hero-title">
      Smart Community<br>
      <span class="hero-highlight">Savings & Micro-Loans</span>
    </h1>
    <p class="hero-subtitle">
      A transparent, community-driven platform for managing collective savings,
      funding local projects, and providing structured micro-loans to members —
      all with verified records and full accountability.
    </p>

    <div class="hero-actions">
      <a class="btn btn-primary btn-lg" href="<?= e(BASE_URL) ?>public/login.php">
        Sign In
      </a>
      <a class="btn btn-ghost btn-lg" href="<?= e(BASE_URL) ?>public/register.php">
        Create Account
      </a>
      <a class="btn btn-ghost btn-lg" href="<?= e(BASE_URL) ?>public/projects/list.php">
        Browse Projects
      </a>
    </div>

    <div class="hero-stats">
      <div class="hero-stat">
        <div class="hero-stat-num"><?= number_format($totalProjects) ?></div>
        <div class="hero-stat-label">Community Projects</div>
      </div>
      <div class="hero-stat">
        <div class="hero-stat-num">100%</div>
        <div class="hero-stat-label">Verified Transactions</div>
      </div>
      <div class="hero-stat">
        <div class="hero-stat-num">3</div>
        <div class="hero-stat-label">Role-Based Portals</div>
      </div>
    </div>
  </div>
</section>

<!-- ============ FEATURES ============ -->
<section class="features container">
  <h2 class="section-title">What this platform does</h2>
  <p class="section-subtitle">
    Everything a community needs to manage its finances with confidence.
  </p>

  <div class="feature-grid">
    <div class="feature-card">
      <div class="feature-icon" style="background: rgba(34,197,94,.15); color: #86efac;">💰</div>
      <h3>Fund Management</h3>
      <p>Members contribute to a general fund or specific projects. Every contribution is verified with proof.</p>
    </div>

    <div class="feature-card">
      <div class="feature-icon" style="background: rgba(56,189,248,.15); color: #7dd3fc;">💳</div>
      <h3>Micro-Loans</h3>
      <p>Structured loan applications with guarantor verification, credibility checks, and repayment tracking.</p>
    </div>

    <div class="feature-card">
      <div class="feature-icon" style="background: rgba(245,158,11,.15); color: #fcd34d;">🗳</div>
      <h3>Community Voting</h3>
      <p>Democratic decisions on projects and priorities. Every member has one vote per poll.</p>
    </div>

    <div class="feature-card">
      <div class="feature-icon" style="background: rgba(168,85,247,.15); color: #d8b4fe;">📊</div>
      <h3>Full Transparency</h3>
      <p>Live dashboards, verified ledgers, audit trails, and printable financial reports — no hidden numbers.</p>
    </div>
  </div>
</section>

<!-- ============ RECENT PROJECTS ============ -->
<?php if (!empty($recentProjects)): ?>
<section class="recent container">
  <h2 class="section-title">Recent Community Projects</h2>
  <p class="section-subtitle">See what the community is funding right now.</p>

  <div class="project-grid">
    <?php foreach ($recentProjects as $p):
      $fin    = project_financials((int)$p['id']);
      $raised = $fin['contributions'] + $fin['allocations'];
      $target = (float)$p['target_amount'];
      $pct    = $target > 0 ? min(100, round($raised / $target * 100)) : 0;
    ?>
      <div class="project-card">
        <h3><?= e($p['title']) ?></h3>
        <div class="project-progress">
          <div class="project-progress-bar" style="width:<?= $pct ?>%;"></div>
        </div>
        <div class="project-meta">
          <span style="color: var(--success); font-weight:700;"><?= money($raised) ?></span>
          <span style="color: var(--text-dim);">of <?= money($target) ?> · <?= $pct ?>%</span>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <div style="text-align:center; margin-top:24px;">
    <a class="btn btn-ghost" href="<?= e(BASE_URL) ?>public/projects/list.php">
      View All Projects →
    </a>
  </div>
</section>
<?php endif; ?>

<!-- ============ CTA ============ -->
<section class="cta-final">
  <div class="container">
    <h2>Ready to join?</h2>
    <p>Register today and become part of a transparent community finance system.</p>
    <div style="display:flex; gap:12px; justify-content:center; flex-wrap:wrap; margin-top:20px;">
      <a class="btn btn-primary btn-lg" href="<?= e(BASE_URL) ?>public/register.php">Create your account</a>
      <a class="btn btn-ghost btn-lg" href="<?= e(BASE_URL) ?>public/login.php">Sign in</a>
    </div>
  </div>
</section>

<style>
/* ============ Landing Page Styles ============ */
.hero {
  padding: 80px 20px 60px;
  background: radial-gradient(ellipse at top, rgba(56,189,248,.12), transparent 60%);
  text-align: center;
}
.hero-inner { max-width: 820px; margin: 0 auto; }

.hero-badge {
  display: inline-block;
  background: rgba(56,189,248,.12);
  color: var(--primary);
  padding: 6px 14px;
  border-radius: 999px;
  font-size: 12px;
  font-weight: 600;
  letter-spacing: .05em;
  text-transform: uppercase;
  margin-bottom: 20px;
}

.hero-title {
  font-size: clamp(32px, 5vw, 56px);
  font-weight: 800;
  line-height: 1.1;
  margin: 0 0 20px;
  letter-spacing: -0.02em;
}
.hero-highlight {
  background: linear-gradient(90deg, var(--primary), #22c55e);
  -webkit-background-clip: text;
  background-clip: text;
  -webkit-text-fill-color: transparent;
}

.hero-subtitle {
  color: var(--text-dim);
  font-size: 17px;
  max-width: 640px;
  margin: 0 auto 32px;
  line-height: 1.6;
}

.hero-actions {
  display: flex;
  gap: 12px;
  justify-content: center;
  flex-wrap: wrap;
  margin-bottom: 48px;
}

.btn-lg {
  padding: 12px 26px;
  font-size: 15px;
}

.hero-stats {
  display: flex;
  justify-content: center;
  gap: 48px;
  flex-wrap: wrap;
  padding-top: 32px;
  border-top: 1px solid var(--border);
  max-width: 620px;
  margin: 0 auto;
}
.hero-stat { text-align: center; }
.hero-stat-num {
  font-size: 30px;
  font-weight: 800;
  color: var(--primary);
  line-height: 1;
}
.hero-stat-label {
  color: var(--text-dim);
  font-size: 12px;
  text-transform: uppercase;
  letter-spacing: .05em;
  margin-top: 6px;
}

/* Sections */
.section-title {
  font-size: 28px;
  font-weight: 700;
  margin: 0 0 8px;
  text-align: center;
}
.section-subtitle {
  color: var(--text-dim);
  text-align: center;
  margin: 0 0 40px;
  font-size: 15px;
}

.features { padding: 60px 20px; }

.feature-grid {
  display: grid;
  gap: 20px;
  grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
}

.feature-card {
  background: var(--bg-elev);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 24px;
  transition: transform .15s, border-color .15s;
}
.feature-card:hover {
  transform: translateY(-3px);
  border-color: var(--primary);
}
.feature-card h3 {
  margin: 16px 0 8px;
  font-size: 17px;
}
.feature-card p {
  color: var(--text-dim);
  font-size: 14px;
  line-height: 1.6;
  margin: 0;
}
.feature-icon {
  width: 48px;
  height: 48px;
  border-radius: 10px;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 24px;
}

/* Recent projects */
.recent {
  padding: 60px 20px;
  border-top: 1px solid var(--border);
  margin-top: 40px;
}
.project-grid {
  display: grid;
  gap: 20px;
  grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
}
.project-card {
  background: var(--bg-elev);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 20px;
}
.project-card h3 {
  margin: 0 0 14px;
  font-size: 16px;
}
.project-progress {
  background: var(--bg);
  border-radius: 6px;
  height: 8px;
  overflow: hidden;
  margin-bottom: 10px;
}
.project-progress-bar {
  background: linear-gradient(90deg, var(--primary), #22c55e);
  height: 100%;
  transition: width .4s ease;
}
.project-meta {
  display: flex;
  justify-content: space-between;
  font-size: 13px;
}

/* Final CTA */
.cta-final {
  background: linear-gradient(180deg, transparent, rgba(56,189,248,.06));
  padding: 70px 20px 80px;
  text-align: center;
  margin-top: 40px;
  border-top: 1px solid var(--border);
}
.cta-final h2 { font-size: 28px; margin: 0 0 10px; }
.cta-final p  { color: var(--text-dim); margin: 0; }
</style>

<?php require __DIR__ . '/../includes/footer.php'; ?>