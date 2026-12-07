<?php
$pageTitle = 'Privacy Policy';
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

    <h1 class="legal-doc-title"><span class="blue">Privacy</span> <span class="amber">Policy</span></h1>
    <p class="legal-meta">Last updated: <?php echo h($updated); ?> · LCRC eReview · Republic Act No. 10173 (Data Privacy Act of 2012)</p>

    <p class="legal-intro">
      This Privacy Policy explains how LCRC eReview (“we,” “us”) collects, uses, stores, and protects personal information
      when you use our CPA online review platform, including registration, email verification, GCash payment and proof upload,
      learning tools, and support chat. We process personal data in line with the Data Privacy Act of 2012 (RA 10173), its IRR,
      and NPC issuances, and we design controls to uphold Confidentiality, Integrity, and Availability of systems and data.
    </p>

    <section class="legal-section">
      <h2>1. Personal information we collect</h2>
      <h3>Account and enrollment</h3>
      <ul>
        <li>Full name, email address, password (stored hashed), school, reviewee type, and optional Free Access notes.</li>
        <li>Profile picture or avatar preferences.</li>
        <li>Enrollment path (package or Free Access), selected package, and access-related statuses.</li>
      </ul>
      <h3>Payments</h3>
      <ul>
        <li>Payment references, amounts, package selections, and uploaded proof-of-payment files (images/PDF).</li>
        <li>Automated or manual verification results related to receipts (for example OCR/confidence checks where enabled).</li>
      </ul>
      <h3>Usage, security, and support</h3>
      <ul>
        <li>Login and session data, device/browser signals, CSRF tokens, rate-limit counters, and related security logs.</li>
        <li>Learning activity needed to operate quizzes, progress, and LMS features.</li>
        <li>Support chat messages and ticketing metadata when you contact us.</li>
      </ul>
      <p>
        We do not ask you to send your GCash PIN or full card secrets. Do not share banking credentials in chat or uploads
        beyond what is needed as payment proof.
      </p>
    </section>

    <section class="legal-section">
      <h2>2. How we use and where we use your data</h2>
      <p>
        We use your personal data only for operating LCRC eReview as a CPA review platform and for protecting the service.
        Below is how we use it, and where that processing happens inside our systems.
      </p>

      <h3>How we use your data</h3>
      <ol>
        <li>Create and manage accounts, verify email, and authenticate users.</li>
        <li>Process enrollment, packages, Free Access requests, and admin approval workflows.</li>
        <li>Receive and review GCash payments and proof-of-payment uploads.</li>
        <li>Deliver CPA review content and Platform features you are authorized to use.</li>
        <li>Provide support chat/email assistance and improve service quality.</li>
        <li>Protect the Platform’s CIA triad: prevent fraud, abuse, spam floods, credential attacks, bots, and unauthorized access.</li>
        <li>Comply with legal obligations and respond to lawful requests from competent authorities.</li>
      </ol>

      <h3>Where we use your data</h3>
      <ul>
        <li><strong>Registration and email verification</strong> — to create your account and confirm ownership of your email.</li>
        <li><strong>Enrollment and payment checkout</strong> — to match package selection, GCash references, and proof uploads to your request.</li>
        <li><strong>Admin commerce and access tools</strong> — so authorized LCRC staff can review payments, approve Free Access, and grant LMS access.</li>
        <li><strong>Student LMS and learning features</strong> — to show your profile, progress, quizzes, and authorized review materials.</li>
        <li><strong>Support chat and tickets</strong> — to respond to enrollment or technical questions you send us.</li>
        <li><strong>Security and abuse-prevention systems</strong> — sessions, rate limits, CSRF checks, and logs used to stop spam, bots, and cyberattacks.</li>
        <li><strong>Hosting and email infrastructure</strong> — servers and mail services used to run the Platform and send verification or transactional messages (primarily for Philippine users; processing may occur on infrastructure that delivers the service).</li>
      </ul>
      <p>
        We do not use your data for selling personal information, for unrelated advertising networks, or for training third-party AI models outside LCRC’s Platform operations.
      </p>
    </section>

    <section class="legal-section">
      <h2>3. Legal bases (RA 10173)</h2>
      <p>Depending on the activity, we rely on one or more of the following:</p>
      <ol>
        <li><strong>Consent</strong> — when you register, upload optional data, or otherwise agree to processing.</li>
        <li><strong>Contract / legitimate interest in service delivery</strong> — to provide the enrollment and LMS services you request.</li>
        <li><strong>Legal obligation and legitimate interest in security</strong> — to detect cybercrime, fraud, and abuse, and to keep the service available and trustworthy.</li>
      </ol>
    </section>

    <section class="legal-section">
      <h2>4. Sharing and disclosure</h2>
      <p>We do not sell your personal information. We may share data only as needed with:</p>
      <ul>
        <li>Authorized LCRC administrators and staff handling enrollment, payments, and support.</li>
        <li>Service providers that host email delivery, infrastructure, or security tooling under appropriate controls.</li>
        <li>Payment-related processing strictly as required to validate enrollments (we do not operate as your bank).</li>
        <li>Law enforcement or regulators when required by Philippine law or to address cybercrime, fraud, or threats to system security—including attacks by external bots or threat actors.</li>
      </ul>
    </section>

    <section class="legal-section">
      <h2>5. Security measures</h2>
      <p>
        We apply administrative, technical, and physical safeguards appropriate to an online review platform. These may include:
      </p>
      <ul>
        <li>Password hashing and session controls</li>
        <li>CSRF protection and access permissions</li>
        <li>Rate limiting and upload restrictions</li>
        <li>Monitoring for abusive traffic, spam floods, bots, and unauthorized access</li>
      </ul>
      <p>
        No method of transmission or storage is 100% secure; you must also protect your credentials and devices.
        Attempts to breach Confidentiality, Integrity, or Availability—such as spam overload, scraping attacks, malware uploads,
        or unauthorized system access—may be logged, blocked, and reported under RA 10175 and related laws.
      </p>
    </section>

    <section class="legal-section">
      <h2>6. Retention</h2>
      <p>We retain personal data only as long as necessary for:</p>
      <ul>
        <li>Enrollment and academic access</li>
        <li>Payment audit and dispute resolution</li>
        <li>Security investigation and legal compliance</li>
      </ul>
      <p>
        Payment proofs and security logs may be kept longer when needed for fraud prevention or lawful requests.
        When no longer needed, data is deleted or anonymized where practicable.
      </p>
    </section>

    <section class="legal-section">
      <h2>7. Your rights</h2>
      <p>Under the Data Privacy Act, you may have rights to:</p>
      <ol>
        <li>Be informed about processing of your personal data.</li>
        <li>Access and request correction of your personal data.</li>
        <li>Object to or withdraw consent for certain processing, subject to legal and contractual limits (for example, we may still process data needed for security or completed transactions).</li>
        <li>Request erasure or blocking where allowed by law.</li>
        <li>Lodge a complaint with the National Privacy Commission (NPC).</li>
      </ol>
      <p>To exercise rights, email <a href="mailto:lcrc.mmco.elearning@gmail.com">lcrc.mmco.elearning@gmail.com</a> with a reasonable description of your request. We may need to verify your identity.</p>
    </section>

    <section class="legal-section">
      <h2>8. Cookies and similar technologies</h2>
      <p>
        We use sessions and similar technologies necessary for login, CSRF protection, rate limiting, and core Platform function.
        Disabling required cookies may prevent sign-in or enrollment from working correctly.
      </p>
    </section>

    <section class="legal-section">
      <h2>9. Children’s data</h2>
      <p>
        The Platform is intended for CPA reviewees and related adult learners. If you believe a minor’s data was submitted
        without appropriate authority, contact us so we can take appropriate action.
      </p>
    </section>

    <section class="legal-section">
      <h2>10. International access and changes</h2>
      <p>
        The Platform is operated for users in the Philippines but may be accessed from other locations. By using the Platform,
        you understand processing may occur on infrastructure used to deliver the service. We may update this Policy; the
        “Last updated” date will change when we do. Material updates may also be signaled in-product where practical.
      </p>
    </section>

    <section class="legal-section">
      <h2>11. Contact</h2>
      <p>
        Privacy and data-protection inquiries: <a href="mailto:lcrc.mmco.elearning@gmail.com">lcrc.mmco.elearning@gmail.com</a>.<br>
        Organization: Legacy CPA Resource Center — LCRC eReview.
      </p>
    </section>

    <nav class="legal-footer-nav" aria-label="Legal page links">
      <a href="terms_of_service">Terms of Service</a>
      <a href="registration">Registration</a>
      <a href="./">Home</a>
    </nav>
  </div>
</body>
</html>
