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

$__fullWidthMain = true;
$__htmlClass     = 'landing-snap';
$pageTitle       = 'Welcome';
require __DIR__ . '/../includes/header.php';
?>

<!-- ============ FULL-PAGE FIXED ATMOSPHERIC BACKDROP (ACROSS ALL SECTIONS) ============ -->
<div class="landing-backdrop" aria-hidden="true">
  <div class="landing-backdrop-img" style="background-image: url('<?= e(ASSETS_URL) ?>img/hero-community.jpg');"></div>
  <div class="landing-backdrop-scrim"></div>
  <div class="landing-orb landing-orb-1"></div>
  <div class="landing-orb landing-orb-2"></div>
</div>

<!-- ============ FLOATING SECTION DOT NAVIGATION (DESKTOP) ============ -->
<nav class="section-dots" aria-label="Page sections">
  <a href="#hero" class="section-dot is-active" data-target="hero" aria-label="Overview">
    <span class="dot-label">Overview</span>
    <span class="dot-pip"></span>
  </a>
  <a href="#how-it-works" class="section-dot" data-target="how-it-works" aria-label="How It Works">
    <span class="dot-label">How It Works</span>
    <span class="dot-pip"></span>
  </a>
  <a href="#features" class="section-dot" data-target="features" aria-label="Features">
    <span class="dot-label">Features</span>
    <span class="dot-pip"></span>
  </a>
  <?php if (!empty($projectCards)): ?>
  <a href="#projects" class="section-dot" data-target="projects" aria-label="Projects">
    <span class="dot-label">Projects</span>
    <span class="dot-pip"></span>
  </a>
  <?php endif; ?>
  <a href="#join" class="section-dot" data-target="join" aria-label="Get Started">
    <span class="dot-label">Get Started</span>
    <span class="dot-pip"></span>
  </a>
</nav>

<!-- ============ SLIDE 1: HERO ============ -->
<section id="hero" class="snap-section hero-section">
  <div class="landing-inner">
    <div class="hero-grid">
      <!-- Left Column -->
      <div class="hero-copy">
        <div class="hero-kicker" data-reveal style="--d: 0ms;">SAVE &nbsp;/&nbsp; FUND &nbsp;/&nbsp; GROW</div>

        <h1 class="hero-title" data-reveal style="--d: 70ms;">
          Smart Community<br>
          <span class="hero-highlight">Savings &amp; Micro-Loans</span>
        </h1>

        <p class="hero-subtitle" data-reveal style="--d: 140ms;">
          A transparent, community-driven platform for collective savings,
          verified project funding, and guarantor-backed micro-loans —
          built for full accountability at every step.
        </p>

        <div class="hero-actions" data-reveal style="--d: 210ms;">
          <a class="btn btn-primary btn-lg btn-pill btn-cta-glow" href="<?= e(BASE_URL) ?>public/register.php">
            <span>Get Started</span>
            <svg class="btn-arrow" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>
            </svg>
          </a>
          <a class="btn btn-ghost btn-lg btn-pill btn-glass" href="<?= e(BASE_URL) ?>public/login.php">
            Sign In
          </a>
          <a class="hero-text-link" href="<?= e(BASE_URL) ?>public/projects/list.php">
            Browse Projects <span class="arrow-shift">→</span>
          </a>
        </div>

        <!-- Minimalist Icon Stats Bar -->
        <div class="hero-stats" data-reveal style="--d: 280ms;">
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

      <!-- Right Column: Floating Glassmorphic Snapshot Card -->
      <div class="hero-visual" data-reveal style="--d: 180ms;">
        <div class="preview-card glass-surface">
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
                <div class="project-progress-bar" data-pct="<?= $featuredCard['pct'] ?>" style="width:<?= $featuredCard['pct'] ?>%;"></div>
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
            <a href="<?= e(BASE_URL) ?>public/projects/list.php">Explore <span class="arrow-shift">→</span></a>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- NOVA-style Scroll Down Cue -->
  <a href="#how-it-works" class="scroll-cue" aria-label="Scroll to next section">
    <span class="scroll-mouse">
      <span class="scroll-wheel"></span>
    </span>
    <span class="scroll-text">Scroll Down</span>
  </a>
</section>

<!-- ============ SLIDE 2: HOW IT WORKS ============ -->
<section id="how-it-works" class="snap-section">
  <div class="landing-inner">
    <div class="section-head" data-reveal style="--d: 0ms;">
      <div class="section-kicker">Simple &amp; Transparent Workflow</div>
      <h2 class="section-title">How Smart Community Works</h2>
      <p class="section-subtitle">
        Every rupee is tracked from contribution to project funding or micro-loan repayment.
      </p>
    </div>

    <div class="steps-grid">
      <div class="step-card glass-surface hover-card" data-reveal style="--d: 80ms;">
        <div class="step-num">01</div>
        <h3>Contribute with Proof</h3>
        <p>Members submit contributions to the Central Fund or specific community projects along with payment proof.</p>
      </div>

      <div class="step-card glass-surface hover-card" data-reveal style="--d: 170ms;">
        <div class="step-num">02</div>
        <h3>Admin Verification</h3>
        <p>Category Admins and Super Admins review submissions and expenses, creating an auditable public ledger.</p>
      </div>

      <div class="step-card glass-surface hover-card" data-reveal style="--d: 260ms;">
        <div class="step-num">03</div>
        <h3>Fund Projects &amp; Loans</h3>
        <p>Verified funds power local projects, democratic polls, and structured micro-loans backed by guarantors.</p>
      </div>
    </div>
  </div>
</section>

<!-- ============ SLIDE 3: FEATURES ============ -->
<section id="features" class="snap-section">
  <div class="landing-inner">
    <div class="section-head" data-reveal style="--d: 0ms;">
      <div class="section-kicker">Platform Capabilities</div>
      <h2 class="section-title">Everything Your Community Needs</h2>
      <p class="section-subtitle">
        Purpose-built tools to manage collective finances with confidence and accountability.
      </p>
    </div>

    <div class="feature-grid">
      <div class="feature-card glass-surface hover-card" data-reveal style="--d: 60ms;">
        <div class="feature-icon icon-green" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/></svg>
        </div>
        <h3>Fund Management</h3>
        <p>Members contribute to the general fund or targeted projects. Every transaction is verified with receipt proof.</p>
      </div>

      <div class="feature-card glass-surface hover-card" data-reveal style="--d: 130ms;">
        <div class="feature-icon icon-blue" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="20" height="14" x="2" y="5" rx="2"/><line x1="2" x2="22" y1="10" y2="10"/></svg>
        </div>
        <h3>Micro-Loans</h3>
        <p>Structured loan applications with guarantor approvals, automated credibility scoring, and repayment tracking.</p>
      </div>

      <div class="feature-card glass-surface hover-card" data-reveal style="--d: 200ms;">
        <div class="feature-icon icon-amber" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 20V10"/><path d="M12 20V4"/><path d="M6 20v-6"/></svg>
        </div>
        <h3>Community Voting</h3>
        <p>Democratic decisions on local projects and community priorities. Every member gets one verified vote per poll.</p>
      </div>

      <div class="feature-card glass-surface hover-card" data-reveal style="--d: 270ms;">
        <div class="feature-icon icon-purple" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10"/><path d="m9 12 2 2 4-4"/></svg>
        </div>
        <h3>Full Transparency</h3>
        <p>Live dashboards, verified ledgers, complete audit trails, and printable financial reports — zero hidden numbers.</p>
      </div>
    </div>
  </div>
</section>

<!-- ============ SLIDE 4: RECENT PROJECTS ============ -->
<?php if (!empty($projectCards)): ?>
<section id="projects" class="snap-section">
  <div class="landing-inner">
    <div class="section-head" data-reveal style="--d: 0ms;">
      <div class="section-kicker">Community Initiatives</div>
      <h2 class="section-title">Recent Community Projects</h2>
      <p class="section-subtitle">See what the community is funding right now.</p>
    </div>

    <div class="project-grid">
      <?php foreach ($projectCards as $idx => $item):
        $p      = $item['project'];
        $raised = $item['raised'];
        $target = $item['target'];
        $pct    = $item['pct'];
        $statusClass = $p['status'] === 'completed' ? 'badge-success' : ($p['status'] === 'open' ? 'badge-info' : 'badge-neutral');
      ?>
        <a class="project-card glass-surface hover-card" data-reveal style="--d: <?= 80 + ($idx * 90) ?>ms;"
           href="<?= e(BASE_URL) ?>public/projects/view.php?id=<?= (int)$p['id'] ?>">
          <div class="project-card-top">
            <h3><?= e($p['title']) ?></h3>
            <span class="badge <?= $statusClass ?>"><?= e(ucfirst((string)$p['status'])) ?></span>
          </div>
          <div class="project-progress">
            <div class="project-progress-bar" data-pct="<?= $pct ?>" style="width:<?= $pct ?>%;"></div>
          </div>
          <div class="project-meta">
            <span class="num" style="color: var(--success); font-weight:700;"><?= money($raised) ?></span>
            <span class="num" style="color: var(--text-dim);">of <?= money($target) ?> · <?= $pct ?>%</span>
          </div>
          <div class="project-card-cta">
            View project details <span class="arrow-shift">→</span>
          </div>
        </a>
      <?php endforeach; ?>
    </div>

    <div style="text-align:center; margin-top:32px;" data-reveal style="--d: 320ms;">
      <a class="btn btn-ghost btn-lg btn-pill btn-glass" href="<?= e(BASE_URL) ?>public/projects/list.php">
        View All Projects <span class="arrow-shift">→</span>
      </a>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- ============ SLIDE 5: FINAL CTA ============ -->
<section id="join" class="snap-section cta-section">
  <div class="landing-inner">
    <div class="cta-card glass-surface" data-reveal style="--d: 0ms;">
      <div class="section-kicker" style="margin-bottom:12px;">Get Started Today</div>
      <h2>Ready to join your community?</h2>
      <p>Create an account today and participate in a transparent savings, project funding, and micro-loan ecosystem.</p>
      <div class="cta-actions">
        <a class="btn btn-primary btn-lg btn-pill btn-cta-glow" href="<?= e(BASE_URL) ?>public/register.php">
          <span>Create Your Account</span>
          <svg class="btn-arrow" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>
          </svg>
        </a>
        <a class="btn btn-ghost btn-lg btn-pill btn-glass" href="<?= e(BASE_URL) ?>public/login.php">Sign In</a>
      </div>
    </div>
  </div>
</section>

<style>
/* ============ Full-Page Snap & Motion Landing Styles ============ */
html.landing-snap {
  scroll-behavior: smooth;
  scroll-padding-top: 62px;
}
@media (min-width: 960px) and (min-height: 660px) {
  html.landing-snap {
    scroll-snap-type: y mandatory;
  }
}

.main-full {
  flex: 1 0 auto;
  width: 100%;
  position: relative;
  z-index: 1;
}

.landing-snap .app-footer {
  position: relative;
  z-index: 2;
  scroll-snap-align: end;
}

/* Fixed Full-Page Atmospheric Backdrop */
.landing-backdrop {
  position: fixed;
  inset: 0;
  z-index: 0;
  pointer-events: none;
  overflow: hidden;
}
.landing-backdrop-img {
  position: absolute;
  inset: -4%;
  background-size: cover;
  background-position: center 40%;
  opacity: 0.28;
  animation: kenBurns 28s ease-in-out infinite alternate;
  will-change: transform;
  transition: opacity 0.3s ease;
}
[data-theme="light"] .landing-backdrop-img {
  opacity: 0.22;
}
@keyframes kenBurns {
  0%   { transform: scale(1.02) translate3d(0, 0, 0); }
  100% { transform: scale(1.10) translate3d(-1.5%, -1%, 0); }
}

.landing-backdrop-scrim {
  position: absolute;
  inset: 0;
  background: linear-gradient(
    115deg,
    rgba(11, 17, 32, 0.90) 0%,
    rgba(11, 17, 32, 0.76) 50%,
    rgba(11, 17, 32, 0.62) 100%
  );
  transition: background 0.3s ease;
}
[data-theme="light"] .landing-backdrop-scrim {
  background: linear-gradient(
    115deg,
    rgba(244, 247, 251, 0.90) 0%,
    rgba(244, 247, 251, 0.78) 52%,
    rgba(244, 247, 251, 0.64) 100%
  );
}

.landing-orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(90px);
  opacity: 0.42;
  animation: orbDrift 18s ease-in-out infinite alternate;
}
.landing-orb-1 {
  width: 480px;
  height: 480px;
  top: -120px;
  right: -80px;
  background: radial-gradient(circle, rgba(56, 189, 248, 0.38), transparent 70%);
}
.landing-orb-2 {
  width: 440px;
  height: 440px;
  bottom: -140px;
  left: -80px;
  background: radial-gradient(circle, rgba(34, 197, 94, 0.28), transparent 70%);
  animation-delay: -7s;
}
[data-theme="light"] .landing-orb { opacity: 0.30; }
@keyframes orbDrift {
  0%   { transform: translate3d(0, 0, 0) scale(1); }
  100% { transform: translate3d(-28px, 24px, 0) scale(1.08); }
}

/* Snap Slides & Wide Container */
.snap-section {
  position: relative;
  min-height: calc(100vh - 62px);
  display: flex;
  flex-direction: column;
  justify-content: center;
  padding: 56px 0;
  scroll-snap-align: start;
  scroll-snap-stop: always;
}
.cta-section {
  min-height: calc(100vh - 122px);
}
.landing-inner {
  width: 100%;
  max-width: 1320px;
  margin: 0 auto;
  padding: 0 clamp(20px, 4.5vw, 64px);
}

/* Glass Surfaces */
.glass-surface {
  background: rgba(17, 24, 39, 0.74);
  backdrop-filter: blur(16px);
  -webkit-backdrop-filter: blur(16px);
  border: 1px solid rgba(148, 163, 184, 0.22);
  box-shadow: 0 12px 36px rgba(0, 0, 0, 0.28);
}
[data-theme="light"] .glass-surface {
  background: rgba(255, 255, 255, 0.80);
  border-color: rgba(15, 23, 42, 0.10);
  box-shadow: 0 10px 32px rgba(15, 23, 42, 0.08);
}

.btn-glass {
  background: rgba(15, 23, 42, 0.35);
  backdrop-filter: blur(10px);
}
[data-theme="light"] .btn-glass {
  background: rgba(255, 255, 255, 0.72);
}

/* Interactive Card Hovers & Shimmer Top Border */
.hover-card {
  position: relative;
  overflow: hidden;
  transition: transform 0.28s cubic-bezier(0.22, 1, 0.36, 1),
              border-color 0.25s ease,
              box-shadow 0.28s ease;
}
.hover-card::before {
  content: "";
  position: absolute;
  top: 0;
  left: 0;
  right: 0;
  height: 3px;
  background: linear-gradient(90deg, var(--primary), var(--success));
  transform: scaleX(0);
  transform-origin: left;
  transition: transform 0.32s cubic-bezier(0.22, 1, 0.36, 1);
}
.hover-card:hover {
  transform: translateY(-7px);
  border-color: var(--primary);
  box-shadow: 0 20px 44px rgba(0, 0, 0, 0.34), 0 0 0 1px rgba(56, 189, 248, 0.18);
}
[data-theme="light"] .hover-card:hover {
  box-shadow: 0 18px 40px rgba(2, 132, 199, 0.14), 0 0 0 1px rgba(2, 132, 199, 0.22);
}
.hover-card:hover::before {
  transform: scaleX(1);
}

/* CTA & Link Micro-interactions */
.btn-pill { border-radius: 999px; }
.btn-cta-glow {
  box-shadow: 0 8px 26px rgba(56, 189, 248, 0.30);
}
.btn-cta-glow:hover {
  transform: translateY(-2px);
  box-shadow: 0 12px 32px rgba(56, 189, 248, 0.45);
}
.btn-cta-glow .btn-arrow,
.arrow-shift {
  display: inline-block;
  transition: transform 0.2s cubic-bezier(0.22, 1, 0.36, 1);
}
.btn-cta-glow:hover .btn-arrow,
a:hover .arrow-shift {
  transform: translateX(4px);
}

/* Floating Right Section Dots */
.section-dots {
  position: fixed;
  right: 22px;
  top: 50%;
  transform: translateY(-50%);
  z-index: 40;
  display: flex;
  flex-direction: column;
  gap: 12px;
}
.section-dot {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 10px;
  text-decoration: none;
  padding: 2px 0;
}
.section-dot:hover { text-decoration: none; }
.dot-label {
  font-size: 12px;
  font-weight: 600;
  color: var(--text);
  background: var(--bg-elev);
  border: 1px solid var(--border);
  padding: 4px 10px;
  border-radius: 999px;
  opacity: 0;
  transform: translateX(8px);
  pointer-events: none;
  transition: opacity 0.2s ease, transform 0.2s ease;
  white-space: nowrap;
  box-shadow: var(--shadow-sm);
}
.section-dot:hover .dot-label {
  opacity: 1;
  transform: translateX(0);
}
.dot-pip {
  width: 10px;
  height: 10px;
  border-radius: 999px;
  background: var(--text-dim);
  opacity: 0.45;
  transition: all 0.25s cubic-bezier(0.22, 1, 0.36, 1);
}
.section-dot:hover .dot-pip {
  opacity: 0.9;
  transform: scale(1.2);
}
.section-dot.is-active .dot-pip {
  height: 26px;
  opacity: 1;
  background: var(--primary);
  box-shadow: 0 0 12px var(--primary);
}

/* Hero Layout */
.hero-grid {
  display: grid;
  grid-template-columns: minmax(0, 1.15fr) minmax(0, 0.85fr);
  gap: clamp(32px, 5vw, 68px);
  align-items: center;
}
.hero-kicker {
  font-size: 12.5px;
  font-weight: 700;
  letter-spacing: 0.16em;
  color: var(--primary);
  text-transform: uppercase;
  margin-bottom: 18px;
}
.hero-title {
  font-size: clamp(38px, 4.8vw, 62px);
  font-weight: 800;
  line-height: 1.06;
  margin: 0 0 20px;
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
  font-size: clamp(16px, 1.4vw, 18px);
  max-width: 580px;
  margin: 0 0 32px;
  line-height: 1.65;
}
.hero-actions {
  display: flex;
  align-items: center;
  gap: 14px;
  flex-wrap: wrap;
  margin-bottom: 44px;
}
.hero-text-link {
  font-size: 15px;
  font-weight: 600;
  color: var(--text);
  opacity: 0.85;
  padding: 8px 10px;
  transition: color 0.15s ease, opacity 0.15s ease;
}
.hero-text-link:hover {
  color: var(--primary);
  opacity: 1;
  text-decoration: none;
}

/* Hero Stats Strip */
.hero-stats {
  display: flex;
  align-items: center;
  gap: 28px;
  flex-wrap: wrap;
  padding-top: 26px;
  border-top: 1px solid var(--border-strong);
}
.hero-stat {
  display: flex;
  align-items: center;
  gap: 12px;
  padding-right: 28px;
  border-right: 1px solid var(--border-strong);
  transition: transform 0.2s ease;
}
.hero-stat:hover { transform: translateY(-3px); }
.hero-stat:last-child { padding-right: 0; border-right: none; }
.hero-stat-icon {
  width: 42px;
  height: 42px;
  border-radius: 11px;
  background: var(--primary-soft);
  color: var(--primary);
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  transition: transform 0.2s ease, background-color 0.2s ease;
}
.hero-stat:hover .hero-stat-icon { transform: scale(1.08); }
.hero-stat-icon svg { width: 20px; height: 20px; }
.hero-stat-num { font-size: 22px; font-weight: 800; color: var(--text); line-height: 1.1; }
.hero-stat-label { color: var(--text-dim); font-size: 12.5px; margin-top: 2px; }

/* Floating Hero Snapshot Card */
.preview-card {
  border-radius: 20px;
  padding: 28px;
  display: flex;
  flex-direction: column;
  gap: 20px;
  animation: floatCard 6s ease-in-out infinite;
  transition: border-color 0.25s ease, box-shadow 0.25s ease;
}
.preview-card:hover {
  animation-play-state: paused;
  border-color: var(--primary);
  box-shadow: 0 22px 50px rgba(0, 0, 0, 0.36);
}
@keyframes floatCard {
  0%, 100% { transform: translateY(0); }
  50%      { transform: translateY(-9px); }
}

.preview-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; }
.preview-eyebrow { font-size: 11.5px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.06em; color: var(--text-dim); }
.preview-title { font-size: 18px; font-weight: 700; color: var(--text); margin-top: 2px; }
.live-badge {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  padding: 5px 11px;
  border-radius: 999px;
  background: var(--success-soft);
  color: var(--success-text);
  font-size: 12px;
  font-weight: 600;
}
.live-dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: var(--success);
  position: relative;
}
.live-dot::after {
  content: "";
  position: absolute;
  inset: -4px;
  border-radius: 50%;
  border: 2px solid var(--success);
  animation: pulseRing 2s cubic-bezier(0.22, 1, 0.36, 1) infinite;
}
@keyframes pulseRing {
  0%   { transform: scale(0.7); opacity: 0.9; }
  100% { transform: scale(1.9); opacity: 0; }
}

.preview-project {
  background: rgba(15, 23, 42, 0.45);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 18px;
}
[data-theme="light"] .preview-project { background: rgba(241, 245, 249, 0.82); }
.preview-project-top { display: flex; justify-content: space-between; align-items: center; gap: 10px; margin-bottom: 12px; }
.preview-project-name { font-size: 15px; font-weight: 600; color: var(--text); }
.preview-project-meta { display: flex; justify-content: space-between; font-size: 13px; gap: 8px; }

.preview-pillars { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
.preview-pillar {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 12px;
  border-radius: var(--radius-sm);
  background: rgba(30, 41, 59, 0.55);
  border: 1px solid var(--border);
  transition: transform 0.2s ease, border-color 0.2s ease;
}
[data-theme="light"] .preview-pillar { background: rgba(241, 245, 249, 0.85); }
.preview-pillar:hover { transform: translateY(-2px); border-color: var(--primary); }
.preview-pillar-icon {
  width: 36px;
  height: 36px;
  border-radius: 9px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}
.preview-pillar-icon svg { width: 18px; height: 18px; }
.pillar-green { background: var(--success-soft); color: var(--success); }
.pillar-blue  { background: var(--info-soft);    color: var(--primary); }
.preview-pillar-title { font-size: 13.5px; font-weight: 600; color: var(--text); line-height: 1.25; }
.preview-pillar-sub { font-size: 12px; color: var(--text-dim); margin-top: 2px; }

.preview-footer {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 10px;
  padding-top: 14px;
  border-top: 1px solid var(--border);
  font-size: 13px;
  color: var(--text-dim);
}
.preview-footer a { font-weight: 600; white-space: nowrap; }

/* NOVA-style Scroll Down Mouse Cue */
.scroll-cue {
  position: absolute;
  bottom: 22px;
  left: 50%;
  transform: translateX(-50%);
  display: inline-flex;
  flex-direction: column;
  align-items: center;
  gap: 7px;
  color: var(--text-dim);
  font-size: 11.5px;
  font-weight: 600;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  text-decoration: none;
  opacity: 0.85;
  transition: opacity 0.2s ease, color 0.2s ease, transform 0.2s ease;
}
.scroll-cue:hover {
  color: var(--primary);
  opacity: 1;
  text-decoration: none;
  transform: translate(-50%, 2px);
}
.scroll-mouse {
  width: 22px;
  height: 34px;
  border-radius: 999px;
  border: 2px solid currentColor;
  display: flex;
  justify-content: center;
  padding-top: 6px;
}
.scroll-wheel {
  width: 3px;
  height: 7px;
  border-radius: 999px;
  background: currentColor;
  animation: wheelDrop 1.7s ease-in-out infinite;
}
@keyframes wheelDrop {
  0%   { transform: translateY(0); opacity: 1; }
  70%  { transform: translateY(9px); opacity: 0.15; }
  100% { transform: translateY(0); opacity: 0; }
}

/* Section Headers */
.section-head { text-align: center; margin-bottom: 44px; }
.section-kicker {
  font-size: 12.5px;
  font-weight: 700;
  letter-spacing: 0.12em;
  text-transform: uppercase;
  color: var(--primary);
  margin-bottom: 10px;
}
.section-title { font-size: clamp(26px, 3.4vw, 38px); font-weight: 800; margin: 0 0 12px; letter-spacing: -0.025em; }
.section-subtitle { color: var(--text-dim); margin: 0 auto; max-width: 600px; font-size: 16px; line-height: 1.6; }

/* How It Works */
.steps-grid { display: grid; gap: 24px; grid-template-columns: repeat(3, minmax(0, 1fr)); }
.step-card { border-radius: 16px; padding: 30px; }
.step-num {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 44px;
  height: 44px;
  border-radius: 12px;
  background: var(--primary-soft);
  color: var(--primary);
  font-size: 15px;
  font-weight: 800;
  margin-bottom: 18px;
  transition: transform 0.25s ease, background-color 0.25s ease, color 0.25s ease;
}
.step-card:hover .step-num {
  transform: scale(1.1) rotate(-4deg);
  background: var(--primary);
  color: var(--primary-contrast);
}
.step-card h3 { margin: 0 0 10px; font-size: 18.5px; }
.step-card p { margin: 0; color: var(--text-dim); font-size: 14.5px; line-height: 1.65; }

/* Features Grid */
.feature-grid { display: grid; gap: 22px; grid-template-columns: repeat(4, minmax(0, 1fr)); }
.feature-card { border-radius: 16px; padding: 28px; }
.feature-card h3 { margin: 18px 0 10px; font-size: 17.5px; }
.feature-card p { color: var(--text-dim); font-size: 14.5px; line-height: 1.65; margin: 0; }
.feature-icon {
  width: 52px;
  height: 52px;
  border-radius: 14px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  transition: transform 0.28s cubic-bezier(0.22, 1, 0.36, 1);
}
.feature-card:hover .feature-icon { transform: scale(1.1) rotate(-4deg); }
.feature-icon svg { width: 24px; height: 24px; }
.icon-green  { background: var(--success-soft); color: var(--success); }
.icon-blue   { background: var(--info-soft);    color: var(--primary); }
.icon-amber  { background: var(--warning-soft); color: var(--warning); }
.icon-purple { background: rgba(168, 85, 247, 0.16); color: #a855f7; }

/* Recent Projects */
.project-grid { display: grid; gap: 24px; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); }
.project-card {
  display: block;
  border-radius: 16px;
  padding: 26px;
  color: inherit;
  text-decoration: none;
}
.project-card:hover { text-decoration: none; }
.project-card-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; margin-bottom: 16px; }
.project-card h3 { margin: 0; font-size: 17.5px; color: var(--text); }
.project-progress {
  background: var(--bg-elev-2);
  border-radius: 999px;
  height: 9px;
  overflow: hidden;
  margin-bottom: 12px;
}
.project-progress-bar {
  background: linear-gradient(90deg, var(--primary), var(--success));
  height: 100%;
  border-radius: 999px;
  transition: width 1s cubic-bezier(0.22, 1, 0.36, 1);
}
.project-meta { display: flex; justify-content: space-between; font-size: 14px; gap: 8px; }
.project-card-cta {
  margin-top: 16px;
  padding-top: 14px;
  border-top: 1px solid var(--border);
  font-size: 13.5px;
  font-weight: 600;
  color: var(--primary);
}

/* Final CTA Card */
.cta-card {
  border-radius: 22px;
  padding: clamp(40px, 6vw, 68px) clamp(24px, 4vw, 48px);
  text-align: center;
  max-width: 960px;
  margin: 0 auto;
}
.cta-card h2 { font-size: clamp(26px, 3.6vw, 40px); margin: 0 0 12px; letter-spacing: -0.025em; }
.cta-card p { color: var(--text-dim); margin: 0 auto; max-width: 560px; font-size: 16px; line-height: 1.65; }
.cta-actions { display: flex; gap: 14px; justify-content: center; flex-wrap: wrap; margin-top: 28px; }

/* Scroll-Reveal Motion */
[data-reveal] {
  opacity: 0;
  transform: translateY(26px);
  transition: opacity 0.65s cubic-bezier(0.22, 1, 0.36, 1),
              transform 0.65s cubic-bezier(0.22, 1, 0.36, 1);
  transition-delay: var(--d, 0ms);
}
[data-reveal].is-visible {
  opacity: 1;
  transform: translateY(0);
}

/* Responsive Breakpoints */
@media (max-width: 1120px) {
  .feature-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 959px) {
  .section-dots,
  .scroll-cue { display: none; }
  .snap-section { min-height: auto; padding: 52px 0; }
  .hero-section { padding-top: 32px; }
  .hero-grid { grid-template-columns: 1fr; gap: 36px; }
  .steps-grid { grid-template-columns: 1fr; }
  .feature-grid { grid-template-columns: 1fr; }
  .hero-stat { border-right: none; padding-right: 0; }
  .preview-pillars { grid-template-columns: 1fr; }
  .preview-card { animation: none; }
}

/* Respect Reduced Motion Accessibility Setting */
@media (prefers-reduced-motion: reduce) {
  html.landing-snap { scroll-behavior: auto; scroll-snap-type: none; }
  .landing-backdrop-img,
  .landing-orb,
  .preview-card,
  .live-dot::after,
  .scroll-wheel { animation: none !important; }
  [data-reveal] { opacity: 1 !important; transform: none !important; transition: none !important; }
}
</style>

<script>
(function() {
  // 1. Scroll-triggered staggered reveals + progress bar fill
  var reveals = document.querySelectorAll('[data-reveal]');
  var progressBars = document.querySelectorAll('.project-progress-bar[data-pct]');

  // Reset progress bars briefly so they animate smoothly on view
  progressBars.forEach(function(bar) {
    bar.style.width = '0%';
  });

  if ('IntersectionObserver' in window) {
    var revealObs = new IntersectionObserver(function(entries) {
      entries.forEach(function(entry) {
        if (entry.isIntersecting) {
          entry.target.classList.add('is-visible');
          entry.target.querySelectorAll('.project-progress-bar[data-pct]').forEach(function(bar) {
            bar.style.width = bar.getAttribute('data-pct') + '%';
          });
          revealObs.unobserve(entry.target);
        }
      });
    }, { threshold: 0.14 });

    reveals.forEach(function(el) { revealObs.observe(el); });

    // 2. Highlight active floating section dot
    var sections = document.querySelectorAll('.snap-section[id]');
    var dots = document.querySelectorAll('.section-dot[data-target]');
    var sectionObs = new IntersectionObserver(function(entries) {
      entries.forEach(function(entry) {
        if (entry.isIntersecting) {
          var id = entry.target.getAttribute('id');
          dots.forEach(function(d) {
            d.classList.toggle('is-active', d.getAttribute('data-target') === id);
          });
        }
      });
    }, { threshold: 0.55 });

    sections.forEach(function(sec) { sectionObs.observe(sec); });
  } else {
    reveals.forEach(function(el) { el.classList.add('is-visible'); });
    progressBars.forEach(function(bar) { bar.style.width = bar.getAttribute('data-pct') + '%'; });
  }
})();
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
