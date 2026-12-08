<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/projects_repo.php';

// If already logged in, send to dashboard
if (current_user()) {
    redirect(BASE_URL . 'public/dashboard.php');
}

// Public stats (no login required)
$allProjects    = projects_all();
$totalProjects  = count($allProjects);
$recentProjects = array_slice($allProjects, 0, 3);

$projectCards = [];
foreach ($recentProjects as $p) {
    $fin    = project_financials((int)$p['id']);
    $raised = $fin['contributions'] + $fin['allocations'];
    $target = (float)$p['target_amount'];
    $pct    = $target > 0 ? min(100, (int)round($raised / $target * 100)) : 0;
    $projectCards[] = [
        'project' => $p,
        'raised'  => $raised,
        'target'  => $target,
        'pct'     => $pct,
    ];
}
$featuredCard = $projectCards[0] ?? null;

$pageTitle = 'Welcome';
require __DIR__ . '/../includes/header.php';
?>

<!-- ============ HERO (NOVA-INSPIRED SPLIT FINTECH LAYOUT) ============ -->
<section class="landing-hero">
  <div class="hero-bg-image" style="background-image: url('<?= e(ASSETS_URL) ?>img/hero-community.jpg');" aria-hidden="true"></div>
  <div class="hero-bg-scrim" aria-hidden="true"></div>
  <div class="hero-glow hero-glow-1" aria-hidden="true"></div>
  <div class="hero-glow hero-glow-2" aria-hidden="true"></div>

  <div class="hero-grid">
    <!-- Left Column -->
    <div class="hero-copy">
      <div class="hero-kicker">SAVE &nbsp;/&nbsp; FUND &nbsp;/&nbsp; GROW</div>

      <h1 class="hero-title">
        Smart Community<br>
        <span class="hero-highlight">Savings &amp; Micro-Loans</span>
      </h1>

      <p class="hero-subtitle">
        A transparent, community-driven platform for collective savings,
        verified project funding, and guarantor-backed micro-loans —
        built for full accountability at every step.
      </p>

      <div class="hero-actions">
        <a class="btn btn-primary btn-lg btn-pill" href="<?= e(BASE_URL) ?>public/register.php">
          Get Started
          <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>
          </svg>
        </a>
        <a class="btn btn-ghost btn-lg btn-pill" href="<?= e(BASE_URL) ?>public/login.php">
          Sign In
        </a>
        <a class="hero-text-link" href="<?= e(BASE_URL) ?>public/projects/list.php">
          Browse Projects →
        </a>
      </div>

      <!-- Minimalist Icon Stats Bar -->
      <div class="hero-stats">
        <div class="hero-stat">
          <span class="hero-stat-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
              <path d="M20 20a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.9a2 2 0 0 1-1.69-.9L9.6 3.9A2 2 0 0 0 7.93 3H4a2 2 0 0 0-2 2v13a2 2 0 0 0 2 2Z"/>
            </svg>
          </span>
          <div>
            <div class="hero-stat-num num"><?= number_format($totalProjects) ?></div>
            <div class="hero-stat-label">Community Projects</div>
          </div>
        </div>

        <div class="hero-stat">
          <span class="hero-stat-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
              <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10"/><path d="m9 12 2 2 4-4"/>
            </svg>
          </span>
          <div>
            <div class="hero-stat-num num">100%</div>
            <div class="hero-stat-label">Verified Transactions</div>
          </div>
        </div>

        <div class="hero-stat">
          <span class="hero-stat-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
              <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>
            </svg>
          </span>
          <div>
            <div class="hero-stat-num num">3</div>
            <div class="hero-stat-label">Role-Based Portals</div>
          </div>
        </div>
      </div>
    </div>

    <!-- Right Column: Live Community Finance Preview Card -->
    <div class="hero-visual">
      <div class="preview-card">
        <div class="preview-header">
          <div>
            <div class="preview-eyebrow">Live Community Snapshot</div>
            <div class="preview-title">Transparent Fund Ledger</div>
          </div>
          <span class="live-badge">
            <span class="live-dot" aria-hidden="true"></span>
            Verified
          </span>
        </div>

        <?php if ($featuredCard):
          $fp = $featuredCard['project'];
        ?>
          <div class="preview-project">
            <div class="preview-project-top">
              <span class="preview-project-name"><?= e($fp['title']) ?></span>
              <span class="badge badge-info"><?= e(ucfirst((string)$fp['status'])) ?></span>
            </div>
            <div class="project-progress">
              <div class="project-progress-bar" style="width:<?= $featuredCard['pct'] ?>%;"></div>
            </div>
            <div class="preview-project-meta">
              <span class="num" style="color:var(--success); font-weight:700;"><?= money($featuredCard['raised']) ?></span>
              <span class="num" style="color:var(--text-dim);">of <?= money($featuredCard['target']) ?> · <?= $featuredCard['pct'] ?>%</span>
            </div>
          </div>
        <?php else: ?>
          <div class="preview-project">
            <div class="preview-project-top">
              <span class="preview-project-name">Central Community Fund</span>
              <span class="badge badge-success">Active</span>
            </div>
            <p style="margin:6px 0 0; font-size:13px; color:var(--text-dim);">
              Ready to accept verified contributions, fund community initiatives, and issue micro-loans.
            </p>
          </div>
        <?php endif; ?>

        <div class="preview-pillars">
          <div class="preview-pillar">
            <span class="preview-pillar-icon pillar-green" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
            </span>
            <div>
              <div class="preview-pillar-title">Receipt Proof</div>
              <div class="preview-pillar-sub">Admin-verified entries</div>
            </div>
          </div>

          <div class="preview-pillar">
            <span class="preview-pillar-icon pillar-blue" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="20" height="14" x="2" y="5" rx="2"/><line x1="2" x2="22" y1="10" y2="10"/></svg>
            </span>
            <div>
              <div class="preview-pillar-title">Credibility Score</div>
              <div class="preview-pillar-sub">Guarantor-backed loans</div>
            </div>
          </div>
        </div>

        <div class="preview-footer">
          <span>Member · Category Admin · Super Admin</span>
          <a href="<?= e(BASE_URL) ?>public/projects/list.php">Explore →</a>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- ============ HOW IT WORKS ============ -->
<section class="landing-section">
  <div class="section-head">
    <div class="section-kicker">Simple &amp; Transparent Workflow</div>
    <h2 class="section-title">How Smart Community Works</h2>
    <p class="section-subtitle">
      Every rupee is tracked from contribution to project funding or micro-loan repayment.
    </p>
  </div>

  <div class="steps-grid">
    <div class="step-card">
      <div class="step-num">01</div>
      <h3>Contribute with Proof</h3>
      <p>Members submit contributions to the Central Fund or specific community projects along with payment proof.</p>
    </div>

    <div class="step-card">
      <div class="step-num">02</div>
      <h3>Admin Verification</h3>
      <p>Category Admins and Super Admins review submissions and expenses, creating an auditable public ledger.</p>
    </div>

    <div class="step-card">
      <div class="step-num">03</div>
      <h3>Fund Projects &amp; Loans</h3>
      <p>Verified funds power local projects, democratic polls, and structured micro-loans backed by guarantors.</p>
    </div>
  </div>
</section>

<!-- ============ FEATURES ============ -->
<section class="landing-section">
  <div class="section-head">
    <div class="section-kicker">Platform Capabilities</div>
    <h2 class="section-title">Everything Your Community Needs</h2>
    <p class="section-subtitle">
      Purpose-built tools to manage collective finances with confidence and accountability.
    </p>
  </div>

  <div class="feature-grid">
    <div class="feature-card">
      <div class="feature-icon icon-green" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/></svg>
      </div>
      <h3>Fund Management</h3>
      <p>Members contribute to the general fund or targeted projects. Every transaction is verified with receipt proof.</p>
    </div>

    <div class="feature-card">
      <div class="feature-icon icon-blue" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="20" height="14" x="2" y="5" rx="2"/><line x1="2" x2="22" y1="10" y2="10"/></svg>
      </div>
      <h3>Micro-Loans</h3>
      <p>Structured loan applications with guarantor approvals, automated credibility scoring, and repayment tracking.</p>
    </div>

    <div class="feature-card">
      <div class="feature-icon icon-amber" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 20V10"/><path d="M12 20V4"/><path d="M6 20v-6"/></svg>
      </div>
      <h3>Community Voting</h3>
      <p>Democratic decisions on local projects and community priorities. Every member gets one verified vote per poll.</p>
    </div>

    <div class="feature-card">
      <div class="feature-icon icon-purple" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10"/><path d="m9 12 2 2 4-4"/></svg>
      </div>
      <h3>Full Transparency</h3>
      <p>Live dashboards, verified ledgers, complete audit trails, and printable financial reports — zero hidden numbers.</p>
    </div>
  </div>
</section>

<!-- ============ RECENT PROJECTS ============ -->
<?php if (!empty($projectCards)): ?>
<section class="landing-section">
  <div class="section-head">
    <div class="section-kicker">Community Initiatives</div>
    <h2 class="section-title">Recent Community Projects</h2>
    <p class="section-subtitle">See what the community is funding right now.</p>
  </div>

  <div class="project-grid">
    <?php foreach ($projectCards as $item):
      $p      = $item['project'];
      $raised = $item['raised'];
      $target = $item['target'];
      $pct    = $item['pct'];
      $statusClass = $p['status'] === 'completed' ? 'badge-success' : ($p['status'] === 'open' ? 'badge-info' : 'badge-neutral');
    ?>
      <a class="project-card" href="<?= e(BASE_URL) ?>public/projects/view.php?id=<?= (int)$p['id'] ?>">
        <div class="project-card-top">
          <h3><?= e($p['title']) ?></h3>
          <span class="badge <?= $statusClass ?>"><?= e(ucfirst((string)$p['status'])) ?></span>
        </div>
        <div class="project-progress">
          <div class="project-progress-bar" style="width:<?= $pct ?>%;"></div>
        </div>
        <div class="project-meta">
          <span class="num" style="color: var(--success); font-weight:700;"><?= money($raised) ?></span>
          <span class="num" style="color: var(--text-dim);">of <?= money($target) ?> · <?= $pct ?>%</span>
        </div>
      </a>
    <?php endforeach; ?>
  </div>

  <div style="text-align:center; margin-top:26px;">
    <a class="btn btn-ghost btn-pill" href="<?= e(BASE_URL) ?>public/projects/list.php">
      View All Projects →
    </a>
  </div>
</section>
<?php endif; ?>

<!-- ============ CTA ============ -->
<section class="landing-section">
  <div class="cta-card">
    <h2>Ready to join your community?</h2>
    <p>Create an account today and participate in a transparent savings and micro-loan ecosystem.</p>
    <div class="cta-actions">
      <a class="btn btn-primary btn-lg btn-pill" href="<?= e(BASE_URL) ?>public/register.php">Create Your Account</a>
      <a class="btn btn-ghost btn-lg btn-pill" href="<?= e(BASE_URL) ?>public/login.php">Sign In</a>
    </div>
  </div>
</section>

<style>
/* ============ Landing Page Styles (Dark & Light Theme Native) ============ */
.landing-hero {
  position: relative;
  padding: 48px 40px 42px;
  border-radius: 22px;
  border: 1px solid var(--border);
  background: var(--bg-elev);
  box-shadow: var(--shadow);
  overflow: hidden;
}

.hero-bg-image {
  position: absolute;
  inset: 0;
  background-size: cover;
  background-position: center 42%;
  opacity: 0.26;
  transform: scale(1.02);
  pointer-events: none;
  z-index: 0;
  transition: opacity 0.25s ease;
}
[data-theme="light"] .hero-bg-image {
  opacity: 0.20;
}

.hero-bg-scrim {
  position: absolute;
  inset: 0;
  pointer-events: none;
  z-index: 0;
  background: linear-gradient(
    98deg,
    rgba(11, 17, 32, 0.90) 0%,
    rgba(11, 17, 32, 0.72) 52%,
    rgba(11, 17, 32, 0.48) 100%
  );
}
[data-theme="light"] .hero-bg-scrim {
  background: linear-gradient(
    98deg,
    rgba(255, 255, 255, 0.92) 0%,
    rgba(248, 250, 252, 0.78) 54%,
    rgba(248, 250, 252, 0.52) 100%
  );
}

.hero-glow {
  position: absolute;
  border-radius: 50%;
  filter: blur(70px);
  pointer-events: none;
  z-index: 0;
  opacity: 0.40;
}
.hero-glow-1 {
  width: 340px;
  height: 340px;
  top: -60px;
  right: 8%;
  background: radial-gradient(circle, rgba(56, 189, 248, 0.35), transparent 70%);
}
.hero-glow-2 {
  width: 280px;
  height: 280px;
  bottom: -40px;
  right: 26%;
  background: radial-gradient(circle, rgba(34, 197, 94, 0.25), transparent 70%);
}
[data-theme="light"] .hero-glow { opacity: 0.35; }

.hero-grid {
  position: relative;
  z-index: 1;
  display: grid;
  grid-template-columns: minmax(0, 1.18fr) minmax(0, 0.82fr);
  gap: 44px;
  align-items: center;
}

.hero-kicker {
  font-size: 12px;
  font-weight: 700;
  letter-spacing: 0.14em;
  color: var(--primary);
  text-transform: uppercase;
  margin-bottom: 16px;
}

.hero-title {
  font-size: clamp(34px, 4.6vw, 54px);
  font-weight: 800;
  line-height: 1.08;
  margin: 0 0 18px;
  letter-spacing: -0.03em;
}
.hero-highlight {
  background: linear-gradient(95deg, var(--primary) 0%, #22c55e 100%);
  -webkit-background-clip: text;
  background-clip: text;
  -webkit-text-fill-color: transparent;
}

.hero-subtitle {
  color: var(--text-dim);
  font-size: 16.5px;
  max-width: 540px;
  margin: 0 0 28px;
  line-height: 1.65;
}

.hero-actions {
  display: flex;
  align-items: center;
  gap: 12px;
  flex-wrap: wrap;
  margin-bottom: 40px;
}
.btn-pill {
  border-radius: 999px;
}
.hero-text-link {
  font-size: 14.5px;
  font-weight: 600;
  color: var(--text-dim);
  padding: 8px 10px;
  transition: color 0.15s ease;
}
.hero-text-link:hover {
  color: var(--primary);
  text-decoration: none;
}

/* NOVA-style bottom icon stats strip */
.hero-stats {
  display: flex;
  align-items: center;
  gap: 28px;
  flex-wrap: wrap;
  padding-top: 24px;
  border-top: 1px solid var(--border);
}
.hero-stat {
  display: flex;
  align-items: center;
  gap: 12px;
  padding-right: 28px;
  border-right: 1px solid var(--border);
}
.hero-stat:last-child {
  padding-right: 0;
  border-right: none;
}
.hero-stat-icon {
  width: 38px;
  height: 38px;
  border-radius: 10px;
  background: var(--primary-soft);
  color: var(--primary);
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}
.hero-stat-icon svg {
  width: 19px;
  height: 19px;
}
.hero-stat-num {
  font-size: 20px;
  font-weight: 800;
  color: var(--text);
  line-height: 1.1;
}
.hero-stat-label {
  color: var(--text-dim);
  font-size: 12px;
  margin-top: 2px;
}

/* Right-side Live Preview Card */
.preview-card {
  background: rgba(17, 24, 39, 0.80);
  backdrop-filter: blur(14px);
  -webkit-backdrop-filter: blur(14px);
  border: 1px solid var(--border-strong);
  border-radius: 18px;
  padding: 24px;
  box-shadow: var(--shadow);
  display: flex;
  flex-direction: column;
  gap: 18px;
}
[data-theme="light"] .preview-card {
  background: rgba(255, 255, 255, 0.86);
}
.preview-header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 12px;
}
.preview-eyebrow {
  font-size: 11.5px;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.06em;
  color: var(--text-dim);
}
.preview-title {
  font-size: 17px;
  font-weight: 700;
  color: var(--text);
  margin-top: 2px;
}
.live-badge {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 4px 10px;
  border-radius: 999px;
  background: var(--success-soft);
  color: var(--success-text);
  font-size: 12px;
  font-weight: 600;
}
.live-dot {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: var(--success);
  box-shadow: 0 0 8px var(--success);
}

.preview-project {
  background: var(--bg);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 16px;
}
.preview-project-top {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 10px;
  margin-bottom: 12px;
}
.preview-project-name {
  font-size: 14.5px;
  font-weight: 600;
  color: var(--text);
}
.preview-project-meta {
  display: flex;
  justify-content: space-between;
  font-size: 13px;
  gap: 8px;
}

.preview-pillars {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 12px;
}
.preview-pillar {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 12px;
  border-radius: var(--radius-sm);
  background: var(--bg-elev-2);
  border: 1px solid var(--border);
}
.preview-pillar-icon {
  width: 34px;
  height: 34px;
  border-radius: 8px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}
.preview-pillar-icon svg { width: 17px; height: 17px; }
.pillar-green { background: var(--success-soft); color: var(--success); }
.pillar-blue  { background: var(--info-soft);    color: var(--primary); }
.preview-pillar-title {
  font-size: 13px;
  font-weight: 600;
  color: var(--text);
  line-height: 1.25;
}
.preview-pillar-sub {
  font-size: 11.5px;
  color: var(--text-dim);
  margin-top: 2px;
}

.preview-footer {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 10px;
  padding-top: 14px;
  border-top: 1px solid var(--border);
  font-size: 12.5px;
  color: var(--text-dim);
}
.preview-footer a {
  font-weight: 600;
  white-space: nowrap;
}

/* Shared Sections */
.landing-section {
  padding: 52px 0 8px;
  border-top: 1px solid var(--border);
  margin-top: 44px;
}
.section-head {
  text-align: center;
  margin-bottom: 36px;
}
.section-kicker {
  font-size: 12px;
  font-weight: 700;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: var(--primary);
  margin-bottom: 8px;
}
.section-title {
  font-size: clamp(22px, 3vw, 28px);
  font-weight: 700;
  margin: 0 0 8px;
}
.section-subtitle {
  color: var(--text-dim);
  margin: 0 auto;
  max-width: 560px;
  font-size: 15px;
}

/* How It Works Steps */
.steps-grid {
  display: grid;
  gap: 20px;
  grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
}
.step-card {
  background: var(--bg-elev);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 24px;
  box-shadow: var(--shadow-sm);
}
.step-num {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 36px;
  height: 36px;
  border-radius: 999px;
  background: var(--primary-soft);
  color: var(--primary);
  font-size: 13px;
  font-weight: 800;
  margin-bottom: 14px;
}
.step-card h3 {
  margin: 0 0 8px;
  font-size: 16.5px;
}
.step-card p {
  margin: 0;
  color: var(--text-dim);
  font-size: 14px;
  line-height: 1.6;
}

/* Features Grid */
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
  box-shadow: var(--shadow-sm);
  transition: transform 0.15s ease, border-color 0.15s ease, box-shadow 0.15s ease;
}
.feature-card:hover {
  transform: translateY(-3px);
  border-color: var(--primary);
  box-shadow: var(--shadow);
}
.feature-card h3 {
  margin: 16px 0 8px;
  font-size: 16.5px;
}
.feature-card p {
  color: var(--text-dim);
  font-size: 14px;
  line-height: 1.6;
  margin: 0;
}
.feature-icon {
  width: 46px;
  height: 46px;
  border-radius: 12px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
}
.feature-icon svg { width: 22px; height: 22px; }
.icon-green  { background: var(--success-soft); color: var(--success); }
.icon-blue   { background: var(--info-soft);    color: var(--primary); }
.icon-amber  { background: var(--warning-soft); color: var(--warning); }
.icon-purple { background: rgba(168, 85, 247, 0.14); color: #a855f7; }

/* Recent Projects */
.project-grid {
  display: grid;
  gap: 20px;
  grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
}
.project-card {
  display: block;
  background: var(--bg-elev);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 20px 22px;
  box-shadow: var(--shadow-sm);
  color: inherit;
  text-decoration: none;
  transition: transform 0.15s ease, border-color 0.15s ease, box-shadow 0.15s ease;
}
.project-card:hover {
  text-decoration: none;
  transform: translateY(-3px);
  border-color: var(--primary);
  box-shadow: var(--shadow);
}
.project-card-top {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 10px;
  margin-bottom: 14px;
}
.project-card h3 {
  margin: 0;
  font-size: 16px;
  color: var(--text);
}
.project-progress {
  background: var(--bg-elev-2);
  border-radius: 999px;
  height: 8px;
  overflow: hidden;
  margin-bottom: 10px;
}
.project-progress-bar {
  background: linear-gradient(90deg, var(--primary), var(--success));
  height: 100%;
  border-radius: 999px;
  transition: width 0.4s ease;
}
.project-meta {
  display: flex;
  justify-content: space-between;
  font-size: 13px;
  gap: 8px;
}

/* Final CTA Card */
.cta-card {
  background: linear-gradient(135deg, var(--primary-soft), var(--bg-elev) 55%, var(--success-soft));
  border: 1px solid var(--border-strong);
  border-radius: 18px;
  padding: 46px 28px;
  text-align: center;
  box-shadow: var(--shadow);
}
.cta-card h2 {
  font-size: clamp(22px, 3vw, 30px);
  margin: 0 0 10px;
}
.cta-card p {
  color: var(--text-dim);
  margin: 0 auto;
  max-width: 520px;
  font-size: 15px;
}
.cta-actions {
  display: flex;
  gap: 12px;
  justify-content: center;
  flex-wrap: wrap;
  margin-top: 24px;
}

@media (max-width: 900px) {
  .landing-hero { padding: 28px 20px 24px; border-radius: 16px; }
  .hero-grid { grid-template-columns: 1fr; gap: 28px; }
  .hero-stat { border-right: none; padding-right: 0; }
  .preview-pillars { grid-template-columns: 1fr; }
}
</style>

<?php require __DIR__ . '/../includes/footer.php'; ?>
