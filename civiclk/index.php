<?php
declare(strict_types=1);

require __DIR__ . '/lib/requirements.php';

try {
    $requirements = portalRequirements();
} catch (JsonException | RuntimeException $error) {
    error_log('Requirements data error: ' . $error->getMessage());
    http_response_code(503);
    exit('Service information is temporarily unavailable. Please try again later.');
}
$requirementsJson = json_encode(
    $requirements,
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR
);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f4f8fd">
    <meta name="description" content="A practical guide to Sri Lankan public services, official requirements, and next steps.">
    <title>Public Service Guide | Sri Lanka</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/styles.css">
    <script>
        window.serviceRequirements = <?= $requirementsJson ?>;
    </script>
    <script src="assets/language-manager.js" defer></script>
    <script src="assets/app.js" defer></script>
    <script src="assets/chat.js" defer></script>
</head>
<body>
    <div class="page-shell">
        <header class="topbar">
            <div class="topbar-container">
                <a class="brand" href="./" aria-label="CivicLK Public Service Guide home">
                    <span class="brand-mark" aria-hidden="true">s</span>
                    <span class="brand-name">Civic<span>LK</span></span>
                </a>
                <nav class="topbar-nav">
                    <ul class="nav-list">
                        <li><a href="#" class="nav-link active" data-i18n="header.nav_home">Home</a></li>
                        <li><a href="#service-browser" class="nav-link" data-i18n="header.nav_services">Services</a></li>
                        <li><a href="#about-section" class="nav-link" data-i18n="header.nav_about">About</a></li>
                        <li><a href="#contact-section" class="nav-link" data-i18n="header.nav_contact">Contact</a></li>
                    </ul>
                </nav>
                <div class="topbar-actions">
                    <a class="topbar-link" href="#service-browser" data-i18n="header.nav_explore">Explore services <span aria-hidden="true">↘</span></a>
                </div>
            </div>
        </header>

        <main>
            <section class="hero" aria-labelledby="page-title">
                <div class="hero-media" aria-hidden="true">
                    <img class="hero-poster" src="assets/media/service-assistance.jpg" alt="">
                    <video id="hero-video" class="hero-video" data-src="assets/media/service-assistance.mp4" muted loop playsinline preload="none"></video>
                </div>
                <div class="hero-copy">
                    <p class="eyebrow hero-eyebrow"><span class="eyebrow-line"></span> <span data-i18n="hero.eyebrow">YOUR GUIDE TO PUBLIC SERVICES IN SRI LANKA</span></p>
                    <h1 id="page-title"><span data-i18n="hero.title_line1">Every journey</span><br><span data-i18n="hero.title_line2">starts with</span> <em data-i18n="hero.title_emphasis">clarity.</em></h1>
                    <p class="hero-intro" data-i18n="hero.intro">From your first licence to a new passport, find the information you need to move forward with confidence.</p>
                    <div class="hero-actions">
                        <a class="hero-cta" href="#service-browser"><span data-i18n="hero.cta_text">Explore services</span> <span aria-hidden="true">↗</span></a>
                        <span class="hero-action-note"><span data-i18n="hero.action_note_line1">A little less paperwork.</span><br><span data-i18n="hero.action_note_line2">A lot more peace of mind.</span></span>
                    </div>
                </div>
                <div class="hero-location" aria-hidden="true">
                    <span class="location-line"></span>
                    <span>YOUR ESSENTIALS,<br><strong>MADE CLEARER</strong></span>
                </div>
                <div class="hero-footer">
                    <span><strong><?= count($requirements['Services']) ?></strong> <span data-i18n="hero.essentials">essential services</span></span>
                    <span><strong><?= count($requirements['Subcategories']) ?></strong> <span data-i18n="hero.pathways">service pathways</span></span>
                    <button id="motion-toggle" class="motion-toggle" type="button" hidden data-i18n="hero.motion_toggle">Play background video <span aria-hidden="true">▶</span></button>
                </div>
            </section>

            <section class="intro-strip" aria-label="About this guide">
                <div class="intro-image" aria-hidden="true">
                    <img src="assets/media/documents.jpg" alt="" loading="lazy">
                    <span>PREPARE FOR<br><strong>WHAT'S NEXT</strong></span>
                </div>
                <div class="intro-copy">
                    <p class="eyebrow"><span class="eyebrow-line"></span> <span data-i18n="intro_strip.eyebrow">A SIMPLER WAY FORWARD</span></p>
                    <h2><span data-i18n="intro_strip.title_line1">Less uncertainty.</span><br><em data-i18n="intro_strip.title_line2">More you can do.</em></h2>
                    <p data-i18n="intro_strip.description">Life's important moments come with questions. We're here to make the details a little easier to navigate.</p>
                </div>
                <div class="intro-steps">
                    <div><span>01</span><p><strong data-i18n="intro_strip.step1_title">Choose a service</strong><span data-i18n="intro_strip.step1_desc">Find the pathway that fits your needs.</span></p></div>
                    <div><span>02</span><p><strong data-i18n="intro_strip.step2_title">Know what to prepare</strong><span data-i18n="intro_strip.step2_desc">Explore documents, rules and next steps.</span></p></div>
                    <div><span>03</span><p><strong data-i18n="intro_strip.step3_title">Go with confidence</strong><span data-i18n="intro_strip.step3_desc">Confirm the latest details with the department.</span></p></div>
                </div>
            </section>

            <section class="browser-section" id="service-browser" aria-labelledby="browser-title">
                <div class="section-heading">
                    <div>
                        <p class="eyebrow"><span class="eyebrow-line"></span> <span data-i18n="browser.eyebrow">YOUR GUIDE</span></p>
                        <h2 id="browser-title" data-i18n="browser.title">What can we help with?</h2>
                    </div>
                    <p class="section-side-note" data-i18n="browser.note">Choose a service to see its pathways, requirements and useful next steps.</p>
                </div>

                <div class="browser-layout">
                    <aside class="service-sidebar" aria-label="Choose a service">
                        <p class="sidebar-label" data-i18n="browser.sidebar_label">SERVICES</p>
                        <div id="service-list" class="service-list"></div>
                        <div class="sidebar-help">
                            <span class="help-icon" aria-hidden="true">i</span>
                            <p data-i18n="browser.help_text">Requirements can vary by applicant and may change. Always confirm details with the official department.</p>
                        </div>
                    </aside>

                    <div class="service-content">
                        <div class="service-toolbar">
                            <div id="service-heading" class="service-heading"></div>
                            <label class="search-box">
                                <span class="search-icon" aria-hidden="true">⌕</span>
                                <span class="sr-only" data-i18n="browser.search_label">Search pathways and requirements</span>
                                <input id="service-search" type="search" placeholder="Search pathways or documents" data-i18n-attr="placeholder:browser.search_placeholder" autocomplete="off">
                                <kbd>/</kbd>
                            </label>
                        </div>
                        <div id="service-body" aria-live="polite"></div>
                    </div>
                </div>
            </section>

            <section class="trust-strip" aria-label="Important information">
                <div class="trust-icon" aria-hidden="true">↗</div>
                <div>
                    <p class="trust-title" data-i18n="trust_strip.title">Official sources. Clear next steps.</p>
                    <p class="trust-copy" data-i18n="trust_strip.copy">This guide organizes information from department sources. It is not an official government service and does not determine eligibility. Check linked sources for current instructions, fees and appointment details.</p>
                </div>
            </section>

            <section id="about-section" class="browser-section" aria-labelledby="about-title">
                <div class="section-heading">
                    <div>
                        <p class="eyebrow"><span class="eyebrow-line"></span> <span data-i18n="about.eyebrow">ABOUT US</span></p>
                        <h2 id="about-title" data-i18n="about.title">About CivicLK</h2>
                    </div>
                </div>
                <div class="info-copy">
                    <p data-i18n="about.para1">CivicLK is an independent, digital-first guide designed to make navigating Sri Lankan public services simpler, clearer, and more accessible.</p>
                    <p data-i18n="about.para2">We understand that government services can feel overwhelming. Our mission is to break down complex processes, clarify requirements, and guide you through every step with confidence.</p>
                    <p data-i18n="about.para3">Whether you're applying for a driving licence, national identity card, or passport, we're here to make the journey clearer for you.</p>
                </div>
            </section>

            <section id="contact-section" class="browser-section" aria-labelledby="contact-title">
                <div class="section-heading">
                    <div>
                        <p class="eyebrow"><span class="eyebrow-line"></span> <span data-i18n="contact.eyebrow">GET IN TOUCH</span></p>
                        <h2 id="contact-title" data-i18n="contact.title">Contact Us</h2>
                    </div>
                </div>
                <div class="info-copy">
                    <p data-i18n="contact.intro">Have questions, feedback, or found an issue? We'd love to hear from you.</p>
                    <div class="contact-card">
                        <p class="contact-label" data-i18n="contact.email_label">Email us at:</p>
                        <p><a href="mailto:hello@civiclk.lk">hello@civiclk.lk</a></p>
                        <p class="contact-label" data-i18n="contact.feedback_label">Report an issue or give feedback:</p>
                        <p><a href="#" data-i18n="contact.feedback_link">Submit feedback form</a></p>
                    </div>
                </div>
            </section>
        </main>

        <footer class="footer">
            <div class="footer-container">
                <div class="footer-section footer-brand-section">
                    <a class="brand footer-brand" href="./">
                        <span class="brand-mark" aria-hidden="true">s</span>
                        <span class="brand-name">Civic<span>LK</span></span>
                    </a>
                    <p class="footer-tagline" data-i18n="footer.tagline">Your trusted guide to Sri Lankan public services. Making bureaucracy simpler, clearer, and more accessible.</p>
                </div>

                <div class="footer-section">
                    <h3 class="footer-title" data-i18n="footer.services_title">Services</h3>
                    <ul class="footer-links">
                        <li><a href="#service-browser" data-i18n="footer.driving_licence">Driving Licence</a></li>
                        <li><a href="#service-browser" data-i18n="footer.national_id">National Identity Card</a></li>
                        <li><a href="#service-browser" data-i18n="footer.passport">Sri Lankan Passport</a></li>
                        <li><a href="#service-browser" data-i18n="footer.view_all">View All Services</a></li>
                    </ul>
                </div>

                <div class="footer-section">
                    <h3 class="footer-title" data-i18n="footer.about_title">About</h3>
                    <ul class="footer-links">
                        <li><a href="#about-section" data-i18n="footer.about_link">About CivicLK</a></li>
                        <li><a href="#" data-i18n="footer.how_it_works">How It Works</a></li>
                        <li><a href="#" data-i18n="footer.disclaimer">Disclaimer</a></li>
                        <li><a href="#" data-i18n="footer.privacy_policy">Privacy Policy</a></li>
                    </ul>
                </div>

                <div class="footer-section">
                    <h3 class="footer-title" data-i18n="footer.support_title">Support</h3>
                    <ul class="footer-links">
                        <li><a href="#contact-section" data-i18n="footer.contact_us">Contact Us</a></li>
                        <li><a href="#" data-i18n="footer.faqs">FAQs</a></li>
                        <li><a href="#" data-i18n="footer.report_issue">Report Issue</a></li>
                        <li><a href="#" data-i18n="footer.feedback">Feedback</a></li>
                    </ul>
                </div>
            </div>

            <div class="footer-bottom">
                <div class="footer-credits">
                    <p data-i18n="footer.copyright" data-i18n-html="true">&copy; 2026 CivicLK. An independent guide to Sri Lankan public services.</p>
                    <p class="credits-text">Visuals by <a href="https://www.pexels.com/@kindelmedia/" target="_blank" rel="noopener noreferrer">Kindel Media</a> and <a href="https://www.pexels.com/@rdne/" target="_blank" rel="noopener noreferrer">RDNE / Pexels</a></p>
                </div>
                <div class="footer-legal">
                    <a href="#" data-i18n="footer.terms">Terms of Service</a>
                    <span class="separator">|</span>
                    <a href="#" data-i18n="footer.privacy_policy">Privacy Policy</a>
                    <span class="separator">|</span>
                    <a href="#" data-i18n="footer.cookie_policy">Cookie Policy</a>
                </div>
            </div>
        </footer>
    </div>

    <button id="assistant-toggle" class="assistant-toggle" type="button" aria-controls="assistant" aria-expanded="false" data-i18n="chat.toggle_text">Chat with us</button>
    <section class="assistant-section" id="assistant" role="dialog" aria-labelledby="assistant-title" data-enabled="true" hidden>
        <header class="assistant-heading">
            <div class="assistant-heading-icon" aria-hidden="true">✦</div>
            <div class="assistant-heading-copy">
                <p class="assistant-caption" data-i18n="chat.caption">YOUR SERVICE GUIDE</p>
                <h2 id="assistant-title" data-i18n="chat.title">CivicLK Assistant</h2>
                <p data-i18n="chat.subtitle">Guided help with public services</p>
            </div>
            <button id="assistant-close" class="assistant-close" type="button" aria-label="Close assistant">×</button>
        </header>
        <div class="assistant-scroll">
            <div id="assistant-content" class="assistant-content" aria-live="polite">
                <p>Loading the assistant…</p>
            </div>
            <p class="assistant-privacy">Do not share identity numbers or sensitive personal information. Your messages and the selected service are sent to Google Gemini. The conversation remains in this page until you end it or reload. Confirm requirements with the department.</p>
        </div>
    </section>
</body>
</html>
