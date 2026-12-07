<?php
$pageTitle = 'Terms of Service';
require_once __DIR__ . '/session_config.php';
if (!function_exists('h')) {
    function h($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
}
$legalCss = __DIR__ . '/assets/css/legal-pages.css';
$updated = '7 December 2026';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <?php require_once __DIR__ . '/includes/head_public.php'; ?>
  <link rel="stylesheet" href="assets/css/legal-pages.css?v=<?php echo @filemtime($legalCss) ?: time(); ?>">
</head>
<body class="legal-page">
  <div class="legal-wrap">
    <a href="./" class="legal-brand" aria-label="LCRC eReview home">
      <img src="image%20assets/lms-logo.png" alt="" class="legal-brand-logo" width="42" height="42" loading="eager" decoding="async">
      <span class="legal-brand-text"><span class="blue">LCRC</span> <span class="amber">eReview</span></span>
    </a>

    <h1 class="legal-doc-title"><span class="blue">Terms of</span> <span class="amber">Service</span></h1>
    <p class="legal-meta">Last updated: <?php echo h($updated); ?> · Applies to LCRC eReview (Legacy CPA Resource Center online review platform)</p>

    <p class="legal-intro">
      These Terms of Service (“Terms”) govern access to and use of the LCRC eReview website, learning management system,
      enrollment and payment tools, support chat, and related services (collectively, the “Platform”). By creating an account,
      signing in, browsing, scraping, probing, or otherwise interacting with the Platform—whether as a student, visitor,
      automated agent, or bot—you agree to these Terms. If you do not agree, do not use the Platform.
    </p>

    <section class="legal-section">
      <h2>1. About the Platform</h2>
      <p>
        LCRC eReview provides CPA board review support for aspiring Certified Public Accountants, including lecture materials,
        quizzes, test banks, pre-boards, handouts, enrollment packages, Free Access requests, and related academic tools.
        The Platform is an educational technology service. It does not replace formal schooling, PRC licensure requirements,
        or professional advice from a licensed CPA unless expressly stated otherwise.
      </p>
    </section>

    <section class="legal-section">
      <h2>2. Eligibility and accounts</h2>
      <ol>
        <li>You must provide accurate registration information (name, email, school, reviewee type, and profile details).</li>
        <li>You are responsible for safeguarding your credentials and for all activity under your account.</li>
        <li>Email verification may be required before payment or continued use.</li>
        <li>Enrollment, package access, and Free Access may remain pending until an administrator reviews and approves your request.</li>
        <li>We may suspend or terminate accounts that violate these Terms, fail verification, or present security risk.</li>
      </ol>
    </section>

    <section class="legal-section">
      <h2>3. Enrollment, packages, and payments</h2>
      <p>
        Paid packages (for example, multi-month CPA Online Review access) and Free Access requests are subject to catalog
        pricing, duration, and admin fulfillment. GCash payments, reference numbers, and proof-of-payment uploads are used
        only to process enrollment. Submitting payment does not by itself grant LMS access; access is granted after
        verification and/or administrator approval according to Platform rules.
      </p>
      <ul>
        <li>Do not submit false payment proofs, altered receipts, or reused reference numbers belonging to another person.</li>
        <li>Chargebacks or fraudulent payment claims may result in account suspension and reporting to authorities where appropriate.</li>
        <li>Package features and durations may change; the catalog and admin records control what you are entitled to receive.</li>
      </ul>
    </section>

    <section class="legal-section">
      <h2>4. Acceptable use and the CIA triad</h2>
      <p>
        You must use the Platform in a manner that preserves <strong>Confidentiality</strong>, <strong>Integrity</strong>,
        and <strong>Availability</strong> (the “CIA triad”) for LCRC eReview, its users, staff, and infrastructure.
        The following are prohibited for any person, organization, script, crawler, bot, or automated system:
      </p>
      <h3>4.1 Confidentiality</h3>
      <ul>
        <li>Unauthorized access to accounts, admin panels, databases, payment records, chat logs, or another user’s data.</li>
        <li>Credential stuffing, password spraying, phishing against users or staff, or sharing login credentials.</li>
        <li>Intercepting, exfiltrating, or disclosing private educational content, payment proofs, or personal data without authority.</li>
      </ul>
      <h3>4.2 Integrity</h3>
      <ul>
        <li>Tampering with quizzes, scores, access grants, payment status, verification tokens, or database records.</li>
        <li>Uploading malware, malicious scripts, or forged files (including fake GCash receipts).</li>
        <li>Altering, reverse-engineering, or circumventing access controls, OCR/payment checks, rate limits, or CSRF protections.</li>
      </ul>
      <h3>4.3 Availability</h3>
      <ul>
        <li>Denial-of-service (DoS/DDoS), traffic floods, request storms, or repeatedly overloading endpoints, login, registration, chat, or payment pages.</li>
        <li>Spam registrations, spam messages, bulk automated form posts, or “loophole” abuse such as rapid re-registration to exhaust email or storage.</li>
        <li>Botnets, scrapers that ignore robots rules and rate limits, or any conduct intended to degrade Platform availability for legitimate learners.</li>
      </ul>
    </section>

    <section class="legal-section">
      <h2>5. Philippine law and cybercrime compliance</h2>
      <p>
        Use of the Platform is governed by the laws of the Republic of the Philippines. Without limiting other applicable rules,
        the following are especially relevant, and violations may result in Platform enforcement and referral to authorities:
      </p>
      <ol>
        <li><strong>Republic Act No. 10175 (Cybercrime Prevention Act of 2012)</strong> — including illegal access, data interference,
          system interference, misuse of devices, computer-related forgery/fraud, and related offenses.</li>
        <li><strong>Republic Act No. 10173 (Data Privacy Act of 2012)</strong> — unlawful processing, unauthorized disclosure, or
          negligent handling of personal information.</li>
        <li><strong>Republic Act No. 8792 (Electronic Commerce Act of 2000)</strong> — misuse of electronic documents and online transactions.</li>
        <li><strong>Republic Act No. 8484 (Access Devices Regulation Act)</strong> — where access devices, credentials, or payment instruments are misused.</li>
        <li>Other applicable criminal, civil, and administrative laws (including estafa and related fraud provisions under the Revised Penal Code where facts warrant).</li>
      </ol>
      <p>
        These Terms apply not only to enrolled students but to <strong>any internet user, attacker, scanner, or bot</strong>
        that targets the Platform. “Testing,” “research,” or “I found a loophole” is not a defense for unauthorized probing,
        spam flooding, or exploitation without prior written authorization from LCRC.
      </p>
    </section>

    <section class="legal-section">
      <h2>6. Intellectual property and review materials</h2>
      <p>
        Lectures, handouts, quizzes, test banks, branding, software, and other Platform content are owned by LCRC eReview
        or its licensors. You receive a limited, non-transferable license to use materials for personal CPA review during
        your authorized access period. You may not copy, redistribute, publicly post, sell, or scrape materials for
        competing services or commercial datasets.
      </p>
    </section>

    <section class="legal-section">
      <h2>7. Support chat and communications</h2>
      <p>
        Support chat and email tools are for enrollment and Platform assistance. Do not abuse chat with spam, harassment,
        social-engineering attempts, or automated flooding. We may retain chat and ticket data for support quality and security.
      </p>
    </section>

    <section class="legal-section">
      <h2>8. Monitoring, rate limits, and enforcement</h2>
      <p>We may monitor traffic, login attempts, registrations, uploads, and API-like request patterns to protect the Platform. Enforcement may include:</p>
      <ul>
        <li>Rate limiting and CAPTCHA/reCAPTCHA</li>
        <li>IP blocking and session invalidation</li>
        <li>Content removal, enrollment denial, and account termination</li>
        <li>Preserving logs/evidence and cooperating with law enforcement regarding cybercrime, fraud, or threats to system security</li>
      </ul>
    </section>

    <section class="legal-section">
      <h2>9. Disclaimers and limitation of liability</h2>
      <p>
        The Platform is provided on an “as available” basis. While we strive for accurate materials and reliable uptime,
        we do not guarantee uninterrupted service, perfect OCR/payment automation, or specific board-exam outcomes.
        To the fullest extent permitted by Philippine law, LCRC eReview is not liable for indirect or consequential damages
        arising from use of the Platform, except where liability cannot be limited by law.
      </p>
    </section>

    <section class="legal-section">
      <h2>10. Changes and contact</h2>
      <p>
        We may update these Terms from time to time. Continued use after posting changes constitutes acceptance of the revised Terms.
        For questions: <a href="mailto:lcrc.mmco.elearning@gmail.com">lcrc.mmco.elearning@gmail.com</a>.
      </p>
    </section>

    <nav class="legal-footer-nav" aria-label="Legal page links">
      <a href="privacy_policy">Privacy Policy</a>
      <a href="registration">Registration</a>
      <a href="./">Home</a>
    </nav>
  </div>
</body>
</html>
