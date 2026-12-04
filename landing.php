<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

// The public homepage intentionally does not query MySQL. It remains viewable
// even before database setup. Authentication continues through index.php.
$isSignedIn = !empty($_SESSION['user_id']);
$primaryHref = $isSignedIn ? 'index.php?page=overview' : 'index.php?auth=register';
$primaryText = $isSignedIn ? 'Open dashboard' : 'Get started free';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#081d2a">
    <meta name="description" content="AquaFeed helps you schedule aquarium feeding, review water levels and temperature, and keep a clear record of your tank's daily care.">
    <title>AquaFeed — Smarter Aquarium Care Starts Here</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/landing.css" rel="stylesheet">
    <script src="assets/landing.js" defer></script>
</head>
<body>
    <a class="lp-skip" href="#main">Skip to content</a>
    <div class="lp-page-top" id="top">
        <nav class="lp-navbar" aria-label="Main navigation">
            <div class="lp-container lp-nav-inner">
                <a class="lp-brand" href="landing.php" aria-label="AquaFeed homepage">
                    <span class="lp-brand-icon"><svg viewBox="0 0 32 32" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path d="M4 17c4.3-4.5 8.4-4.5 12.4 0 4.1 4.3 8.1 4.3 11.6 0" stroke="currentColor" stroke-width="2.8" stroke-linecap="round"/><path d="M4 23c4.3-4.5 8.4-4.5 12.4 0 4.1 4.3 8.1 4.3 11.6 0" stroke="currentColor" stroke-width="2.8" stroke-linecap="round"/><path d="M9 9c1.3-3 2.5-4.6 3.5-5.8" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/></svg></span>
                    <span>Aqua<span class="lp-brand-accent">Feed</span></span>
                </a>
                <div class="lp-nav-menu" id="lpNavMenu">
                    <a href="#features">Features</a>
                    <a href="#how-it-works">How it works</a>
                    <a href="#why-aquafeed">Why AquaFeed</a>
                    <div class="lp-mobile-actions"><a href="index.php?auth=login">Sign in</a><a href="<?= h($primaryHref) ?>"><?= h($primaryText) ?></a></div>
                </div>
                <div class="lp-nav-actions">
                    <?php if (!$isSignedIn): ?><a class="lp-signin" href="index.php?auth=login">Sign in</a><?php endif; ?>
                    <a class="lp-btn lp-btn-nav" href="<?= h($primaryHref) ?>"><?= h($primaryText) ?> <i class="bi bi-arrow-up-right"></i></a>
                </div>
                <button type="button" class="lp-menu-toggle" id="lpMenuToggle" aria-label="Open navigation" aria-controls="lpNavMenu" aria-expanded="false"><span></span><span></span><span></span></button>
            </div>
        </nav>
        <main id="main">
            <section class="lp-hero" aria-labelledby="lpHeroTitle">
                <div class="lp-ambient lp-ambient-a" aria-hidden="true"></div>
                <div class="lp-ambient lp-ambient-b" aria-hidden="true"></div>
                <div class="lp-container lp-hero-layout">
                    <div class="lp-hero-copy">
                        <div class="lp-kicker"><span class="lp-kicker-line"></span> YOUR AQUARIUM. A LITTLE SMARTER.</div>
                        <h1 id="lpHeroTitle">Better care.<br>Less <span class="lp-title-italic">guesswork.</span><br><span class="lp-title-stroke">Happier fish.</span></h1>
                        <p>Make every feeding count. Plan your fish's routine, monitor essential water conditions, and stay in control of your aquarium — all from one simple space.</p>
                        <div class="lp-hero-actions">
                            <a class="lp-btn lp-btn-primary" href="<?= h($primaryHref) ?>"><?= h($primaryText) ?> <i class="bi bi-arrow-up-right"></i></a>
                            <a class="lp-btn lp-btn-ghost" href="#features">Explore features <i class="bi bi-arrow-down-right"></i></a>
                        </div>
                        <div class="lp-hero-proof"><div class="lp-proof-icon"><i class="bi bi-cpu"></i></div><div><strong>Designed for smart aquarium systems</strong><span>Built around ESP32-powered monitoring and feeding workflows.</span></div></div>
                    </div>
                    <div class="lp-hero-visual" aria-label="Illustration of the AquaFeed dashboard with sample aquarium information">
                        <div class="lp-orbit lp-orbit-one" aria-hidden="true"></div><div class="lp-orbit lp-orbit-two" aria-hidden="true"></div>
                        <div class="lp-visual-overline"><span class="lp-pulse"></span> A SMARTER WAY TO CARE</div>
                        <div class="lp-product-frame">
                            <div class="lp-frame-top"><span class="lp-frame-dots"><i></i><i></i><i></i></span><span>aquafeed / overview</span><i class="bi bi-three-dots"></i></div>
                            <div class="lp-frame-body">
                                <div class="lp-frame-heading"><div><span class="lp-small-label">YOUR AQUARIUM SPACE</span><h2>Tank overview<span>.</span></h2></div><span class="lp-demo-tag">UI PREVIEW</span></div>
                                <div class="lp-preview-tabs" role="tablist" aria-label="Preview tabs"><button class="lp-preview-tab is-active" type="button" id="lpTabStatus" role="tab" data-preview-tab="status" aria-selected="true" aria-controls="lpPanelStatus">Tank status</button><button class="lp-preview-tab" type="button" id="lpTabFeeding" role="tab" data-preview-tab="feeding" aria-selected="false" aria-controls="lpPanelFeeding" tabindex="-1">Feeding plan</button></div>
                                <div class="lp-preview-pane is-active" id="lpPanelStatus" role="tabpanel" aria-labelledby="lpTabStatus">
                                    <div class="lp-tank-card">
                                        <div class="lp-tank-top"><span><i class="bi bi-droplet-half"></i> AQUARIUM 01</span><span class="lp-tank-pill"><i></i> Sample view</span></div>
                                        <div class="lp-tank-scene" aria-hidden="true">
                                            <div class="lp-water-glow"></div>
                                            <svg class="lp-fish-svg lp-fish-one" viewBox="0 0 170 96" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M35 49C56 19 108 18 134 49C110 79 59 78 35 49Z" fill="#8AE4D5"/><path d="M127 49L161 23V75L127 49Z" fill="#3AC5B4"/><path d="M77 25L96 7L112 27" fill="#50D4C1"/><path d="M76 71L97 89L116 70" fill="#42BBAE"/><circle cx="61" cy="44" r="4" fill="#123B4A"/><path d="M47 61C68 72 91 73 116 59" stroke="#55BDAF" stroke-width="2" stroke-linecap="round"/></svg>
                                            <svg class="lp-fish-svg lp-fish-two" viewBox="0 0 130 75" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M22 36C43 8 83 14 103 36C85 62 44 63 22 36Z" fill="#FFC38A"/><path d="M98 36L126 14V59L98 36Z" fill="#F7A96A"/><circle cx="45" cy="32" r="3" fill="#755144"/><path d="M52 19L66 5L84 20" fill="#FFD2A4"/></svg>
                                            <div class="lp-water-line"></div><div class="lp-coral lp-coral-left"></div><div class="lp-coral lp-coral-right"></div>
                                            <span class="lp-bubble lp-bubble-1"></span><span class="lp-bubble lp-bubble-2"></span><span class="lp-bubble lp-bubble-3"></span><span class="lp-bubble lp-bubble-4"></span><span class="lp-bubble lp-bubble-5"></span>
                                            <div class="lp-tank-floor"></div>
                                        </div>
                                        <div class="lp-tank-bottom"><span><i class="bi bi-water"></i> Water condition</span><span>Track & monitor</span></div>
                                    </div>
                                    <div class="lp-metric-row"><div class="lp-metric"><div class="lp-metric-icon"><i class="bi bi-droplet"></i></div><div><span>Water level</span><strong>78<small>%</small></strong></div><span class="lp-metric-line"></span></div><div class="lp-metric"><div class="lp-metric-icon lp-metric-warm"><i class="bi bi-thermometer-half"></i></div><div><span>Temperature</span><strong>26.5<small>°C</small></strong></div><span class="lp-metric-line lp-metric-line-warm"></span></div></div>
                                </div>
                                <div class="lp-preview-pane" id="lpPanelFeeding" role="tabpanel" aria-labelledby="lpTabFeeding" hidden>
                                    <div class="lp-feed-display"><div class="lp-feed-clock"><i class="bi bi-clock-history"></i></div><div class="lp-feed-caption">YOUR NEXT PLANNED FEED</div><div class="lp-feed-time">08:30 <span>AM</span></div><div class="lp-feed-sub"><i class="bi bi-arrow-repeat"></i> Every day · Sample schedule</div></div>
                                    <div class="lp-feed-events"><div><span class="lp-feed-event-icon"><i class="bi bi-check2"></i></span><span><strong>Morning feeding</strong><small>08:30 AM · 5.00 g</small></span><span class="lp-feed-event-tag">Scheduled</span></div><div><span class="lp-feed-event-icon"><i class="bi bi-calendar2-event"></i></span><span><strong>Afternoon feeding</strong><small>04:00 PM · 5.00 g</small></span><span class="lp-feed-event-tag">Scheduled</span></div></div>
                                </div>
                            </div>
                        </div>
                        <div class="lp-floating-note lp-note-top"><span><i class="bi bi-calendar2-check"></i></span><div><strong>Plan every feeding</strong><small>Daily schedule management</small></div></div>
                        <div class="lp-floating-note lp-note-bottom"><span><i class="bi bi-activity"></i></span><div><strong>Track water changes</strong><small>Sensor readings & trends</small></div></div>
                        <div class="lp-visual-disclaimer">Illustrative preview · sample values shown</div>
                    </div>
                </div>
                <div class="lp-scroll-cue"><span>SCROLL TO EXPLORE</span><span class="lp-cue-line"></span></div>
            </section>
            <div class="lp-capability-strip" aria-label="AquaFeed capabilities"><div class="lp-container lp-strip-row"><span><i class="bi bi-circle-fill"></i> SMART FEEDING</span><span><i class="bi bi-circle-fill"></i> WATER MONITORING</span><span><i class="bi bi-circle-fill"></i> DEVICE MANAGEMENT</span><span><i class="bi bi-circle-fill"></i> FEEDING HISTORY</span></div></div>
            <section class="lp-features" id="features" aria-labelledby="featuresTitle">
                <div class="lp-container">
                    <div class="lp-section-header lp-reveal"><div><div class="lp-section-kicker"><span>01 / WHAT WE DO</span></div><h2 id="featuresTitle">Everything your aquarium needs.<br><span>Nothing it doesn't.</span></h2></div><p>All the essential tools to keep your tank's daily care organized, accessible, and easy to understand.</p></div>
                    <div class="lp-feature-grid">
                        <article class="lp-feature-card lp-feature-big lp-reveal"><div class="lp-feature-icon"><i class="bi bi-calendar-week"></i></div><div class="lp-feature-number">01 — FEEDING</div><h3>Feed on your schedule.</h3><p>Create, edit, and manage daily feeding times and portion sizes from one organized dashboard.</p><div class="lp-schedule-visual" aria-hidden="true"><div class="lp-visual-mini-label"><span>FEEDING ROUTINE</span><i class="bi bi-three-dots"></i></div><div class="lp-sched-row"><div class="lp-sched-time">08:30 <small>AM</small></div><div class="lp-sched-description"><strong>Morning feeding</strong><span>Daily · 5.00 g</span></div><div class="lp-sched-toggle"></div></div><div class="lp-sched-row"><div class="lp-sched-time">04:00 <small>PM</small></div><div class="lp-sched-description"><strong>Afternoon feeding</strong><span>Daily · 5.00 g</span></div><div class="lp-sched-toggle"></div></div></div></article>
                        <article class="lp-feature-card lp-feature-medium lp-reveal"><div class="lp-feature-icon"><i class="bi bi-droplet-half"></i></div><div class="lp-feature-number">02 — MONITORING</div><h3>Know your water.</h3><p>Follow water-level and temperature readings as your connected sensors report them.</p><div class="lp-wave-visual" aria-hidden="true"><div><span>WATER LEVEL</span><strong>78<small>%</small></strong></div><svg viewBox="0 0 350 98" preserveAspectRatio="none"><defs><linearGradient id="lpWaveFill" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#31b8ab" stop-opacity="0.28"/><stop offset="100%" stop-color="#31b8ab" stop-opacity="0"/></linearGradient></defs><path d="M0 52C42 61 43 20 89 31S142 79 182 54S240 20 274 37S325 61 350 26V98H0Z" fill="url(#lpWaveFill)"/><path d="M0 52C42 61 43 20 89 31S142 79 182 54S240 20 274 37S325 61 350 26" stroke="#31b8ab" stroke-width="3" fill="none"/></svg></div></article>
                        <article class="lp-feature-card lp-feature-small lp-reveal"><div class="lp-feature-icon"><i class="bi bi-cpu"></i></div><div class="lp-feature-number">03 — DEVICES</div><h3>Connected by design.</h3><p>Register and view your ESP32-based feeder devices in one place.</p><div class="lp-chip-icon"><i class="bi bi-router"></i><span class="lp-chip-glow"></span></div></article>
                        <article class="lp-feature-card lp-feature-small lp-reveal"><div class="lp-feature-icon"><i class="bi bi-clock-history"></i></div><div class="lp-feature-number">04 — HISTORY</div><h3>Every feed, recorded.</h3><p>Review feeding events and results so you always know what happened.</p><div class="lp-history-bars" aria-hidden="true"><span></span><span></span><span></span><span></span><span></span><span></span><span></span><span></span><span></span></div></article>
                        <article class="lp-feature-card lp-feature-small lp-reveal"><div class="lp-feature-icon"><i class="bi bi-bell"></i></div><div class="lp-feature-number">05 — ALERTS</div><h3>Stay in the loop.</h3><p>See important system notifications in your personal inbox.</p><div class="lp-alert-visual"><i class="bi bi-bell-fill"></i><span></span></div></article>
                    </div>
                </div>
            </section>
            <section class="lp-process" id="how-it-works" aria-labelledby="processTitle"><div class="lp-container lp-process-layout"><div class="lp-process-intro lp-reveal"><div class="lp-section-kicker"><span>02 / HOW IT WORKS</span></div><h2 id="processTitle">Simple setup.<br><span>Smarter routines.</span></h2><p>From your first account to a more organized aquarium, everything starts with a few simple steps.</p><a class="lp-text-link" href="<?= h($primaryHref) ?>">Start your aquarium journey <i class="bi bi-arrow-up-right"></i></a></div><div class="lp-steps"><div class="lp-step lp-reveal"><span class="lp-step-number">01</span><div><h3>Create your space</h3><p>Sign up for an AquaFeed account and register your aquarium device.</p></div><i class="bi bi-person-plus"></i></div><div class="lp-step lp-reveal"><span class="lp-step-number">02</span><div><h3>Set your feeding routine</h3><p>Choose daily feeding times and portions that suit your tank.</p></div><i class="bi bi-calendar-check"></i></div><div class="lp-step lp-reveal"><span class="lp-step-number">03</span><div><h3>Follow your aquarium</h3><p>Once hardware reporting is connected, view water readings, feeding history, and alerts in your dashboard.</p></div><i class="bi bi-graph-up-arrow"></i></div></div></div></section>
            <section class="lp-benefit" id="why-aquafeed" aria-labelledby="benefitTitle"><div class="lp-container lp-benefit-layout"><div class="lp-benefit-art lp-reveal" aria-hidden="true"><div class="lp-benefit-circle lp-bc-a"></div><div class="lp-benefit-circle lp-bc-b"></div><div class="lp-benefit-emblem"><div class="lp-emblem-ring"><i class="bi bi-water"></i></div><div class="lp-emblem-label">CARE FOR EVERY DROP</div></div><span class="lp-benefit-star lp-star-a">✳</span><span class="lp-benefit-star lp-star-b">✳</span></div><div class="lp-benefit-copy lp-reveal"><div class="lp-section-kicker lp-section-kicker-light"><span>03 / MADE FOR AQUARIUM OWNERS</span></div><h2 id="benefitTitle">More time enjoying your fish. <em>Less time worrying.</em></h2><p>Good aquarium care starts with consistency. AquaFeed puts feeding schedules, device information, water monitoring, and recorded activity where they belong — together.</p><div class="lp-benefit-points"><div><i class="bi bi-check2"></i> Clear, easy-to-use interface</div><div><i class="bi bi-check2"></i> Desktop and mobile friendly</div><div><i class="bi bi-check2"></i> Built for a real PHP + MySQL backend</div></div></div></div></section>
            <section class="lp-final-cta" aria-labelledby="ctaTitle"><div class="lp-container lp-cta-content lp-reveal"><span class="lp-cta-asterisk">✳</span><div class="lp-section-kicker"><span>YOUR AQUARIUM, SIMPLIFIED</span></div><h2 id="ctaTitle">Ready to make a <em>splash?</em></h2><p>Your aquarium deserves a smarter routine. Start with AquaFeed and bring every essential tool into one place.</p><a class="lp-btn lp-btn-primary" href="<?= h($primaryHref) ?>"><?= h($primaryText) ?> <i class="bi bi-arrow-up-right"></i></a></div></section>
        </main>
        <footer class="lp-footer"><div class="lp-container"><div class="lp-footer-main"><div><a class="lp-brand" href="landing.php"><span class="lp-brand-icon"><svg viewBox="0 0 32 32" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true"><path d="M4 17c4.3-4.5 8.4-4.5 12.4 0 4.1 4.3 8.1 4.3 11.6 0" stroke="currentColor" stroke-width="2.8" stroke-linecap="round"/><path d="M4 23c4.3-4.5 8.4-4.5 12.4 0 4.1 4.3 8.1 4.3 11.6 0" stroke="currentColor" stroke-width="2.8" stroke-linecap="round"/><path d="M9 9c1.3-3 2.5-4.6 3.5-5.8" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/></svg></span><span>Aqua<span class="lp-brand-accent">Feed</span></span></a><p>Smarter feeding. Better water insights.<br>Happier aquarium days.</p></div><div class="lp-footer-nav"><div><strong>EXPLORE</strong><a href="#features">Features</a><a href="#how-it-works">How it works</a><a href="#why-aquafeed">Why AquaFeed</a></div><div><strong>YOUR ACCOUNT</strong><a href="index.php?auth=login">Sign in</a><a href="<?= h($primaryHref) ?>"><?= h($isSignedIn ? 'Dashboard' : 'Create account') ?></a></div></div></div><div class="lp-footer-bottom"><span>© <?= date('Y') ?> AquaFeed. Made for a smarter aquarium.</span><span>SMART FISH FEEDER & AQUARIUM MONITORING SYSTEM</span><a href="#top" aria-label="Back to top">Back to top <i class="bi bi-arrow-up"></i></a></div></div></footer>
    </div>
</body>
</html>
