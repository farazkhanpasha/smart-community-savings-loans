<?php
/**
 * Shared left-side editorial visual panel for authentication pages.
 * Expects optional $authAsideKicker, $authAsideTitle, $authAsideText, $authBackHref, $authBackLabel.
 */
$__asideKicker = $authAsideKicker ?? 'SMART COMMUNITY FINANCE';
$__asideTitle  = $authAsideTitle  ?? 'Transparent savings and micro-loans, built on trust.';
$__asideText   = $authAsideText   ?? 'Track every contribution, fund verified community projects, and access guarantor-backed micro-loans with complete audit visibility.';
$__backHref    = $authBackHref    ?? (BASE_URL . 'public/landing.php');
$__backLabel   = $authBackLabel   ?? 'Back to home';
?>
<aside class="auth-aside">
  <div class="auth-aside-bg" style="background-image: url('<?= e(ASSETS_URL) ?>img/hero-community.jpg');" aria-hidden="true"></div>
  <div class="auth-aside-scrim" aria-hidden="true"></div>

  <div class="auth-aside-inner">
    <a class="auth-aside-back" href="<?= e($__backHref) ?>">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="m12 19-7-7 7-7"/><path d="M19 12H5"/>
      </svg>
      <?= e($__backLabel) ?>
    </a>

    <div class="auth-aside-copy">
      <div class="auth-aside-kicker"><?= e($__asideKicker) ?></div>
      <h2><?= e($__asideTitle) ?></h2>
      <p><?= e($__asideText) ?></p>
    </div>

    <div class="auth-trust-list">
      <div class="auth-trust-item">
        <span class="auth-trust-icon green" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10"/><path d="m9 12 2 2 4-4"/></svg>
        </span>
        <div>
          <div class="auth-trust-title">100% Receipt-Verified Ledger</div>
          <div class="auth-trust-sub">Every contribution and expense is reviewed with proof.</div>
        </div>
      </div>

      <div class="auth-trust-item">
        <span class="auth-trust-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="20" height="14" x="2" y="5" rx="2"/><line x1="2" x2="22" y1="10" y2="10"/></svg>
        </span>
        <div>
          <div class="auth-trust-title">Guarantor-Backed Micro-Loans</div>
          <div class="auth-trust-sub">Automated credibility scoring and transparent repayment tracking.</div>
        </div>
      </div>

      <div class="auth-trust-item">
        <span class="auth-trust-icon green" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 20V10"/><path d="M12 20V4"/><path d="M6 20v-6"/></svg>
        </span>
        <div>
          <div class="auth-trust-title">Community Governance</div>
          <div class="auth-trust-sub">Democratic voting, announcements, and printable project reports.</div>
        </div>
      </div>
    </div>
  </div>
</aside>
