<?php
require_once 'session_config.php';
require_once 'auth.php';

if (isLoggedIn() && verifySession()) {
    require_once __DIR__ . '/includes/platform_access.php';
    require_once __DIR__ . '/includes/college_schema.php';
    global $conn;
    $uid = (int) getCurrentUserId();
    $userRow = ereview_user_load_platform_row($conn, $uid);
    header('Location: ' . ($userRow ? ereview_resolve_post_login_url($conn, $userRow) : dashboardUrlForRole(getCurrentUserRole())));
    exit;
}

// Legacy homepage register modal retired - send any leftover session open to canonical registration.
if (isset($_SESSION['open_modal']) && $_SESSION['open_modal'] === 'registerModal') {
    unset($_SESSION['open_modal']);
    header('Location: registration');
    exit;
}

$pageTitle = 'Home';
$loginModalCsrf = generateCSRFToken();
$landingOpenModal = isset($_SESSION['open_modal']) ? (string) $_SESSION['open_modal'] : '';

$aboutBookletChapters = [
    [
        'title' => '<span class="blue">Legacy CPA</span> <span class="gold">Resource Center</span>',
        'paragraphs' => [
            'Legacy CPA Resource Center (LCRC) is founded in June 18, 2017 by the managing partner of Manaig, Manaig & Co., CPAs., Mr. Raymund J. Manaig, CPA, MBA.',
        ],
    ],
    [
        'title' => '<span class="blue">Our</span> <span class="gold">mission</span>',
        'paragraphs' => [
            'Its corporate mission is to provide accessible, competent & comprehensive CPA review classes & integrated accounting subject courses through partnership with reputable and highly competent individual reviewers from Manila CRC Ace Review to interested BSA students, BSA graduates, & CPA Candidates who are living or working in CALABARZON.',
        ],
    ],
    [
        'title' => '<span class="blue">Our</span> <span class="gold">vision</span>',
        'paragraphs' => [
            'Mr. Raymund J. Manaig envisions helping students, who took up or are taking up Bachelor of Science in Accountancy (BSA) course within the CALABARZON area, to be at par with students coming from schools in the NCR/Manila area in terms of getting ready to take the Certified Public Accountant (CPA) Board Examinations. He believes that a student from the province should be standing on equal footing vis-a-vis other students who come from other prestigious schools in the Manila areas. When a BSA student goes to take the CPA board exam, he should take a Review Course of at least 5 - 6 months in order to be equally be equipped vis-à-vis other reviewees.',
        ],
    ],
    [
        'title' => '<span class="blue">INTEGRA</span> <span class="gold">program</span>',
        'paragraphs' => [
            'Additionally, he envisions to provide a program to conduct the Integration (INTEGRA) of review courses/subjects, which is part of the B.S. Accountancy curriculum submitted by schools to and duly approved by Commission on Higher Education (CHED). INTEGRA is an integrated review of all Certified Public Accountant (CPA) Licensure Examination subjects, to wit, Regulatory Framework for Business Transactions, Taxation, Management Advisory Services, Auditing, Financial Accounting Reporting Theory and Problems, and Advance Financial Accounting Reporting Theory and Problems. The program will focus on enhancing the skills of the students required to hurdle the CPA Licensure Examinations and be efficient as well in the work place and therefore ensure producing competitive Professional Accountants.',
        ],
    ],
    [
        'title' => '<span class="blue">Our</span> <span class="gold">programs</span>',
        'paragraphs' => [
            'Our face-to-face (F2F) and Online CPA Review Programs are geared towards boosting and equipping the students to be more ready in taking the CPA board examinations. We help to accelerate their knowledge and appreciation from concepts, principles, computations and appreciation of the 6 CPALE subjects. Not only that, an added value is to also share with them some "unwritten-in-books" (yet) experiences of the lectures in the actual practice of the accountancy profession. By telling these examples and stories, the students are able to connect with the concepts and principles and visualize the actual scenarios within the practice of the profession. Through the practical understanding of the "whats", "whys" and the "hows" of concepts to practical applications, the computation and analytics come straightforwardly.',
        ],
    ],
    [
        'title' => '<span class="blue">Live</span> <span class="gold">webinars</span>',
        'paragraphs' => [
            'Whenever, we conduct online webinars, our reviewers take the extra mile to clarify salient matters in the review subjects. Moreover, the evaluations to all the webinars, speak for itself and such evaluation results reflect the manner on how our lectures were delivered and appreciated by the students.',
            'These live webinars, we believe, make positive effects the student\'s confidence and willingness to strive harder for the furtherance of their goal to move forward to achieve their dream of becoming a Certified Public Accountant (CPA).',
            'We, at LCRC, hope and pray that aside from our enrollees, those schools who partner with us for undergraduate reviews, shall be able to produce more CPAs through these programs.',
        ],
    ],
];
$aboutBookletChaptersJson = json_encode(
    $aboutBookletChapters,
    JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
);
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth overflow-x-hidden">
<head>
    <?php require_once __DIR__ . '/includes/head_public.php'; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/landing-hero.css?v=<?php echo @filemtime(__DIR__ . '/assets/css/landing-hero.css') ?: time(); ?>">
    <link rel="stylesheet" href="assets/css/about-booklet.css?v=<?php echo @filemtime(__DIR__ . '/assets/css/about-booklet.css') ?: time(); ?>">
    <script>
    window.__LCRC_ABOUT_CHAPTERS__ = <?php echo $aboutBookletChaptersJson ?: '[]'; ?>;
    window.__LCRC_LANDING_OPEN_MODAL__ = <?php echo json_encode($landingOpenModal, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    function landingApp() {
      var aboutChapters = Array.isArray(window.__LCRC_ABOUT_CHAPTERS__) ? window.__LCRC_ABOUT_CHAPTERS__ : [];

      function escapeHtml(str) {
        return String(str || '')
          .replace(/&/g, '&amp;')
          .replace(/</g, '&lt;')
          .replace(/>/g, '&gt;')
          .replace(/"/g, '&quot;')
          .replace(/'/g, '&#039;');
      }

      function bodyHtml(paras) {
        return (paras || []).map(function (p) {
          return '<p>' + escapeHtml(p) + '</p>';
        }).join('');
      }

      function splitSentences(text) {
        var parts = String(text || '').match(/[^.!?]+[.!?]+(?:\s+|$)|[^.!?]+$/g);
        if (!parts || !parts.length) return [String(text || '')];
        return parts.map(function (p) { return p.trim(); }).filter(Boolean);
      }

      function chaptersToPages(chapters) {
        var pages = [];
        (chapters || []).forEach(function (chapter) {
          pages.push({
            title: chapter.title || '',
            body: bodyHtml(chapter.paragraphs || []),
            continued: false
          });
        });
        if (pages.length % 2 === 1) {
          pages.push({
            continued: true,
            title: '<span class="blue">To be</span> <span class="gold">continued</span>',
            body: '<p>More of our story is on the way. Check back soon for the next chapter of LCRC eReview.</p>'
          });
        }
        return pages;
      }

      return {
        openModal: window.__LCRC_LANDING_OPEN_MODAL__ || '',
        showLoginPass: false,
        mobileMenuOpen: false,
        aboutBookletOpen: false,
        aboutFlip: 0,
        aboutFlipping: false,
        aboutFlipAnim: null,
        aboutChapters: aboutChapters,
        // Seed immediately so slide 1 = pages 1+2 right away
        aboutPages: chaptersToPages(aboutChapters),
        aboutResizeTimer: null,
        aboutLeftHold: null,
        aboutRightHold: null,
        aboutLeafFront: null,
        aboutLeafBack: null,
        get aboutSpreadCount() {
          return Math.max(1, Math.ceil((this.aboutPages || []).length / 2));
        },
        get aboutSpreadIndexes() {
          var n = this.aboutSpreadCount;
          var out = [];
          for (var i = 0; i < n; i++) out.push(i);
          return out;
        },
        get aboutLeftPage() {
          if (this.aboutLeftHold) return this.aboutLeftHold.page;
          return this.aboutPages[this.aboutFlip * 2] || null;
        },
        get aboutRightPage() {
          if (this.aboutRightHold) return this.aboutRightHold.page;
          return this.aboutPages[this.aboutFlip * 2 + 1] || null;
        },
        get aboutLeftPageNum() {
          if (this.aboutLeftHold) return this.aboutLeftHold.num;
          return this.aboutFlip * 2 + 1;
        },
        get aboutRightPageNum() {
          if (this.aboutRightHold) return this.aboutRightHold.num;
          return this.aboutFlip * 2 + 2;
        },
        aboutPageLabel: function (n) {
          return 'Page ' + String(n).padStart(2, '0');
        },
        aboutPageSlot: function (index) {
          var page = this.aboutPages[index] || null;
          if (!page) return null;
          return { page: page, num: index + 1 };
        },
        aboutClearFlipHolds: function () {
          this.aboutLeftHold = null;
          this.aboutRightHold = null;
          this.aboutLeafFront = null;
          this.aboutLeafBack = null;
        },
        aboutEscapeHtml: escapeHtml,
        aboutBodyHtml: bodyHtml,
        aboutSplitSentences: splitSentences,
        aboutMeasurePageHeight: function (titleHtml, bodyHtmlVal) {
          var measure = this.$refs.aboutMeasure;
          if (!measure) return 0;
          var titleEl = measure.querySelector('.about-book-title');
          var bodyEl = measure.querySelector('.about-book-body-stack');
          if (titleEl) {
            titleEl.style.display = titleHtml ? '' : 'none';
            titleEl.innerHTML = titleHtml || '';
          }
          if (bodyEl) bodyEl.innerHTML = bodyHtmlVal || '';
          return measure.querySelector('.about-book-face-inner').scrollHeight;
        },
        aboutMaxContentHeight: function () {
          var sample = this.$refs.aboutBook
            ? this.$refs.aboutBook.querySelector('.about-book-left .about-book-face-inner')
            : null;
          if (!sample) return 0;
          return sample.clientHeight;
        },
        aboutSyncMeasureWidth: function () {
          var measure = this.$refs.aboutMeasure;
          var paper = this.$refs.aboutBook
            ? this.$refs.aboutBook.querySelector('.about-book-left .about-book-paper')
            : null;
          if (!measure || !paper) return;
          measure.style.width = paper.clientWidth + 'px';
        },
        paginateAboutPages: function () {
          var chapters = this.aboutChapters || [];
          this.aboutSyncMeasureWidth();
          var maxH = this.aboutMaxContentHeight();
          // If layout is not ready, keep the seeded chapter pages (already paired into slides of 2).
          if (!maxH || maxH < 220) {
            this.aboutPages = chaptersToPages(chapters);
            return;
          }

          var pages = [];
          var self = this;

          var flush = function (titleHtml, paras) {
            if (!paras.length && !titleHtml) return;
            pages.push({
              title: titleHtml || '',
              body: self.aboutBodyHtml(paras),
              continued: false
            });
          };

          var fits = function (titleHtml, paras) {
            return self.aboutMeasurePageHeight(titleHtml, self.aboutBodyHtml(paras)) <= (maxH + 1);
          };

          chapters.forEach(function (chapter) {
            var titleHtml = chapter.title || '';
            var queue = (chapter.paragraphs || []).slice();
            var currentParas = [];
            var titleForPage = titleHtml;

            while (queue.length) {
              var nextPara = queue.shift();
              var trial = currentParas.concat([nextPara]);
              if (fits(titleForPage, trial)) {
                currentParas = trial;
                continue;
              }

              if (currentParas.length) {
                flush(titleForPage, currentParas);
                titleForPage = '';
                currentParas = [];
                queue.unshift(nextPara);
                continue;
              }

              var sentences = self.aboutSplitSentences(nextPara);
              var chunk = [];
              sentences.forEach(function (sentence) {
                var trialChunk = chunk.concat([sentence]);
                var trialText = trialChunk.join(' ');
                if (fits(titleForPage, [trialText])) {
                  chunk = trialChunk;
                  return;
                }
                if (chunk.length) {
                  flush(titleForPage, [chunk.join(' ')]);
                  titleForPage = '';
                  chunk = [sentence];
                  if (!fits('', [sentence])) {
                    flush('', [sentence]);
                    chunk = [];
                  }
                } else {
                  flush(titleForPage, [sentence]);
                  titleForPage = '';
                }
              });
              if (chunk.length) currentParas = [chunk.join(' ')];
            }

            if (currentParas.length || titleForPage) {
              flush(titleForPage, currentParas);
            }
          });

          if (!pages.length) pages = chaptersToPages(chapters);

          if (pages.length % 2 === 1) {
            pages.push({
              continued: true,
              title: '<span class="blue">To be</span> <span class="gold">continued</span>',
              body: '<p>More of our story is on the way. Check back soon for the next chapter of LCRC eReview.</p>'
            });
          }

          this.aboutPages = pages;
          if (this.aboutFlip > this.aboutSpreadCount - 1) {
            this.aboutFlip = Math.max(0, this.aboutSpreadCount - 1);
          }
        },
        openAboutBooklet: function () {
          this.aboutBookletOpen = true;
          this.aboutFlip = 0;
          this.aboutFlipping = false;
          // Ensure slide 1 is pages 1+2 before measuring refinements
          this.aboutPages = chaptersToPages(this.aboutChapters);
          document.body.classList.add('about-booklet-open');
          var self = this;
          this.$nextTick(function () {
            if (self.$refs.aboutFlipLeaf) {
              self.$refs.aboutFlipLeaf.style.transform = 'perspective(2000px) rotateY(0deg)';
            }
            requestAnimationFrame(function () {
              self.paginateAboutPages();
            });
          });
        },
        closeAboutBooklet: function () {
          if (this.aboutFlipAnim) {
            try { this.aboutFlipAnim.cancel(); } catch (e) {}
            this.aboutFlipAnim = null;
          }
          if (this.$refs.aboutFlipLeaf) this.$refs.aboutFlipLeaf.style.transform = '';
          this.aboutClearFlipHolds();
          this.aboutBookletOpen = false;
          this.aboutFlip = 0;
          this.aboutFlipping = false;
          document.body.classList.remove('about-booklet-open');
        },
        goAboutSpread: function (n) {
          if (this.aboutFlipping || !this.aboutBookletOpen) return;
          var max = Math.max(0, this.aboutSpreadCount - 1);
          var next = Math.max(0, Math.min(max, n));
          if (next === this.aboutFlip) return;

          var cur = this.aboutFlip;
          var forward = next > cur;
          var curLeft = this.aboutPageSlot(cur * 2);
          var curRight = this.aboutPageSlot(cur * 2 + 1);
          var newLeft = this.aboutPageSlot(next * 2);
          var newRight = this.aboutPageSlot(next * 2 + 1);
          var leaf = this.$refs.aboutFlipLeaf;
          var self = this;

          if (forward) {
            // Leaf carries outgoing right page, then reveals incoming left page.
            this.aboutLeafFront = curRight;
            this.aboutLeafBack = newLeft;
            this.aboutRightHold = newRight; // already waiting under the leaf
            this.aboutLeftHold = null;
          } else {
            // Leaf starts over the left page and swings back to the right.
            this.aboutLeafFront = newRight;
            this.aboutLeafBack = curLeft;
            this.aboutLeftHold = newLeft; // already waiting under the leaf
            this.aboutRightHold = null;
          }

          this.aboutFlipping = true;

          var runAnim = function () {
            if (!(leaf && typeof leaf.animate === 'function')) {
              self.aboutFlip = next;
              self.aboutClearFlipHolds();
              self.aboutFlipping = false;
              return;
            }
            if (self.aboutFlipAnim) {
              try { self.aboutFlipAnim.cancel(); } catch (e) {}
            }
            leaf.style.transform = forward
              ? 'perspective(2000px) rotateY(0deg)'
              : 'perspective(2000px) rotateY(-180deg)';
            var toDeg = forward ? -180 : 0;
            var anim = leaf.animate(
              [
                { transform: leaf.style.transform },
                { transform: 'perspective(2000px) rotateY(' + toDeg + 'deg)' }
              ],
              {
                duration: 1100,
                easing: 'cubic-bezier(0.45, 0.05, 0.2, 1)',
                fill: 'forwards'
              }
            );
            self.aboutFlipAnim = anim;
            var mid = setTimeout(function () {
              // Swap the newly covered side once the leaf is past the spine.
              if (forward) self.aboutLeftHold = newLeft;
              else self.aboutRightHold = newRight;
            }, 520);
            var finish = function () {
              clearTimeout(mid);
              self.aboutFlip = next;
              self.aboutClearFlipHolds();
              try { anim.cancel(); } catch (e) {}
              leaf.style.transform = 'perspective(2000px) rotateY(0deg)';
              self.aboutFlipping = false;
              self.aboutFlipAnim = null;
            };
            anim.finished.then(finish).catch(finish);
          };

          // Paint leaf text first, then flip so content never blanks out.
          this.$nextTick(function () {
            requestAnimationFrame(runAnim);
          });
        },
        flipAbout: function (dir) {
          this.goAboutSpread(this.aboutFlip + dir);
        },
        init: function () {
          var self = this;
          window.addEventListener('resize', function () {
            if (!self.aboutBookletOpen) return;
            clearTimeout(self.aboutResizeTimer);
            self.aboutResizeTimer = setTimeout(function () {
              self.paginateAboutPages();
            }, 180);
          });
        }
      };
    }
    </script>
</head>
<body class="min-h-screen bg-gray-50 font-sans antialiased overflow-x-hidden"
      x-data="landingApp()"
      x-init="if (openModal === 'loginModal') { $nextTick(() => { $dispatch('open-modal', openModal); }); } openModal = ''"
      @keydown.escape.window="if (aboutBookletOpen) { closeAboutBooklet(); } else { mobileMenuOpen = false; }"
      @keydown.arrowright.window="if (aboutBookletOpen) flipAbout(1)"
      @keydown.arrowleft.window="if (aboutBookletOpen) flipAbout(-1)">
<div class="min-h-screen flex flex-col overflow-x-hidden min-w-0">
  <!-- Top Navigation Bar (glassy) -->
  <nav class="sticky top-0 z-40 border-b border-white/20 bg-white/60 backdrop-blur-xl shadow-[0_1px_0_0_rgba(255,255,255,0.5)_inset,0_4px_20px_-2px_rgba(0,0,0,0.08)]">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
      <div class="flex items-center justify-between h-16 sm:h-20 md:h-24">
        <!-- Left: Logo + Brand -->
        <a href="#home" class="flex items-center gap-1 sm:gap-1.5 shrink-0 min-w-0 group">
          <!-- Intrinsic logo files are large; inline dimensions work even when Tailwind utilities are missing from built CSS -->
          <span class="relative flex shrink-0 items-center overflow-hidden" style="height:48px;width:auto;min-width:72px;max-width:130px;">
            <img src="image%20assets/lms-logo-top.png" alt="LCRC-eLMS" class="select-none" width="130" height="48" style="height:48px;width:auto;max-width:130px;max-height:48px;object-fit:contain;object-position:left center;display:block;" loading="eager" decoding="async">
          </span>
          <span class="text-lg sm:text-xl font-extrabold tracking-tight truncate">
            <span class="text-accent-blue">LCRC</span><span class="text-gray-400">-</span><span class="text-accent-orange">eLMS</span>
          </span>
        </a>

        <!-- Center: Nav links (desktop) - alternating blue/orange hover per link -->
        <div class="hidden md:flex items-center gap-0.5">
          <a href="#home" class="group/nav relative px-4 py-3 rounded-xl text-gray-600 font-bold tracking-wide transition-colors duration-200 hover:text-accent-blue">
            <span class="relative z-10">Home</span>
            <span class="absolute inset-x-2 bottom-2 h-0.5 scale-x-0 rounded-full bg-accent-blue transition-transform duration-300 ease-out group-hover/nav:scale-x-100" style="transform-origin:center"></span>
          </a>
          <a href="#free-samples" class="group/nav relative px-4 py-3 rounded-xl text-gray-600 font-bold tracking-wide transition-colors duration-200 hover:text-accent-orange">
            <span class="relative z-10">Free Samples</span>
            <span class="absolute inset-x-2 bottom-2 h-0.5 scale-x-0 rounded-full bg-accent-orange transition-transform duration-300 ease-out group-hover/nav:scale-x-100" style="transform-origin:center"></span>
          </a>
          <a href="#packages" class="group/nav relative px-4 py-3 rounded-xl text-gray-600 font-bold tracking-wide transition-colors duration-200 hover:text-accent-blue">
            <span class="relative z-10">Packages</span>
            <span class="absolute inset-x-2 bottom-2 h-0.5 scale-x-0 rounded-full bg-accent-blue transition-transform duration-300 ease-out group-hover/nav:scale-x-100" style="transform-origin:center"></span>
          </a>
          <a href="#about" class="group/nav relative px-4 py-3 rounded-xl text-gray-600 font-bold tracking-wide transition-colors duration-200 hover:text-accent-orange">
            <span class="relative z-10">About</span>
            <span class="absolute inset-x-2 bottom-2 h-0.5 scale-x-0 rounded-full bg-accent-orange transition-transform duration-300 ease-out group-hover/nav:scale-x-100" style="transform-origin:center"></span>
          </a>
          <a href="#faqs" class="group/nav relative px-4 py-3 rounded-xl text-gray-600 font-bold tracking-wide transition-colors duration-200 hover:text-accent-blue">
            <span class="relative z-10">FAQs</span>
            <span class="absolute inset-x-2 bottom-2 h-0.5 scale-x-0 rounded-full bg-accent-blue transition-transform duration-300 ease-out group-hover/nav:scale-x-100" style="transform-origin:center"></span>
          </a>
        </div>

        <!-- Right: Login + Register -->
        <div class="hidden md:flex items-center gap-3">
          <a href="login" class="group relative inline-flex items-center justify-center px-6 rounded-xl font-semibold text-accent-blue border-2 border-accent-blue bg-transparent hover:bg-accent-blue hover:text-white hover:shadow-[0_8px_25px_-5px_rgba(31,88,195,0.25)] hover:-translate-y-0.5 active:translate-y-0 focus:outline-none focus:ring-2 focus:ring-accent-blue/40 focus:ring-offset-2 transition-all duration-300 ease-out" style="height:43px;min-height:43px;box-sizing:border-box;">
            <span class="relative z-10">Login</span>
          </a>
          <a href="registration" class="group relative inline-flex items-center justify-center px-6 rounded-xl font-semibold text-white overflow-hidden bg-gradient-to-r from-accent-orange to-accent-orange-light hover:from-accent-orange-dark hover:to-accent-orange hover:shadow-[0_10px_40px_-10px_rgba(245,158,11,0.35)] hover:-translate-y-0.5 active:translate-y-0 focus:outline-none focus:ring-2 focus:ring-accent-orange/40 focus:ring-offset-2 transition-all duration-300 ease-out shadow-lg shadow-[0_4px_14px_-3px_rgba(245,158,11,0.25)]" style="height:43px;min-height:43px;box-sizing:border-box;">
            <span class="absolute inset-0 bg-gradient-to-r from-white/0 via-white/20 to-white/0 -translate-x-full group-hover:translate-x-full transition-transform duration-500"></span>
            <span class="relative z-10">Register</span>
          </a>
        </div>

        <!-- Mobile: Hamburger -->
        <button type="button" @click="mobileMenuOpen = !mobileMenuOpen" class="md:hidden shrink-0 min-h-[44px] min-w-[44px] inline-flex items-center justify-center p-2.5 rounded-xl text-gray-600 hover:bg-gray-100 transition touch-manipulation" :aria-expanded="mobileMenuOpen" aria-label="Menu">
          <i class="bi text-2xl" :class="mobileMenuOpen ? 'bi-x-lg' : 'bi-list'"></i>
        </button>
      </div>
    </div>

    <!-- Mobile menu -->
    <div x-show="mobileMenuOpen" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 -translate-y-2" x-transition:enter-end="opacity-100 translate-y-0" x-transition:leave="transition ease-in duration-150" class="md:hidden border-t border-white/20 bg-white/80 backdrop-blur-xl">
      <div class="px-4 py-4 space-y-1">
        <a href="#home" @click="mobileMenuOpen = false" class="block px-4 py-3 rounded-xl text-gray-700 font-bold tracking-wide hover:bg-accent-blue/15 hover:text-accent-blue transition-all duration-200 active:scale-[0.98] border-l-2 border-transparent hover:border-accent-blue">Home</a>
        <a href="#free-samples" @click="mobileMenuOpen = false" class="block px-4 py-3 rounded-xl text-gray-700 font-bold tracking-wide hover:bg-accent-orange/15 hover:text-accent-orange transition-all duration-200 active:scale-[0.98] border-l-2 border-transparent hover:border-accent-orange">Free Samples</a>
        <a href="#packages" @click="mobileMenuOpen = false" class="block px-4 py-3 rounded-xl text-gray-700 font-bold tracking-wide hover:bg-accent-blue/15 hover:text-accent-blue transition-all duration-200 active:scale-[0.98] border-l-2 border-transparent hover:border-accent-blue">Packages</a>
        <a href="#about" @click="mobileMenuOpen = false" class="block px-4 py-3 rounded-xl text-gray-700 font-bold tracking-wide hover:bg-accent-orange/15 hover:text-accent-orange transition-all duration-200 active:scale-[0.98] border-l-2 border-transparent hover:border-accent-orange">About</a>
        <a href="#faqs" @click="mobileMenuOpen = false" class="block px-4 py-3 rounded-xl text-gray-700 font-bold tracking-wide hover:bg-accent-blue/15 hover:text-accent-blue transition-all duration-200 active:scale-[0.98] border-l-2 border-transparent hover:border-accent-blue">FAQs</a>
        <div class="pt-3 mt-3 border-t border-gray-200 flex gap-2">
          <a href="login" @click="mobileMenuOpen = false" class="flex-1 inline-flex items-center justify-center text-center rounded-xl font-semibold text-accent-blue border-2 border-accent-blue hover:bg-accent-blue hover:text-white transition-all duration-200 active:scale-[0.98]" style="height:43px;min-height:43px;box-sizing:border-box;">Login</a>
          <a href="registration" @click="mobileMenuOpen = false" class="group relative flex-1 inline-flex items-center justify-center rounded-xl font-semibold text-white overflow-hidden bg-gradient-to-r from-accent-orange to-accent-orange-light hover:from-accent-orange-dark hover:to-accent-orange shadow-lg shadow-accent-orange/25 hover:shadow-[0_10px_40px_-10px_rgba(245,158,11,0.35)] hover:-translate-y-0.5 active:scale-[0.98] transition-all duration-300 ease-out" style="height:43px;min-height:43px;box-sizing:border-box;">
            <span class="absolute inset-0 bg-gradient-to-r from-white/0 via-white/20 to-white/0 -translate-x-full group-hover:translate-x-full transition-transform duration-500"></span>
            <span class="relative z-10">Register</span>
          </a>
        </div>
      </div>
    </div>
  </nav>

  <!-- Hero Section: content builds up when section scrolls into view; class stays so content never vanishes -->
  <section id="home" class="scroll-reveal relative py-14 sm:py-24 md:py-32 overflow-hidden bg-gray-100" x-data="{ slideIndex: 0, init() { setInterval(() => { this.slideIndex = (this.slideIndex + 1) % 5; }, 5500); } }">
    <!-- Image backdrop slideshow -->
    <?php
    $hero_slides = [
      'https://images.unsplash.com/photo-1522202176988-66273c2fd55f?w=1920&q=80',
      'https://images.unsplash.com/photo-1481627834876-b7833e8f5570?w=1920&q=80',
      'https://images.unsplash.com/photo-1523050854058-8df90110c9f1?w=1920&q=80',
      'https://images.unsplash.com/photo-1456513080510-7bf3a84b82f8?w=1920&q=80',
      'https://images.unsplash.com/photo-1516321318423-f06f85e504b3?w=1920&q=80',
    ];
    foreach ($hero_slides as $i => $url):
    ?>
    <div class="absolute inset-0 transition-opacity duration-[1200ms] ease-in-out" :class="slideIndex === <?php echo $i; ?> ? 'opacity-100 z-0' : 'opacity-0 z-0'">
      <img src="<?php echo h($url); ?>" alt="" class="absolute inset-0 w-full h-full object-cover object-center" loading="<?php echo $i === 0 ? 'eager' : 'lazy'; ?>">
    </div>
    <?php endforeach; ?>
    <!-- Subtle overlay for readability + brand tint -->
    <div class="absolute inset-0 bg-gradient-to-r from-white/95 via-white/80 to-white/60 pointer-events-none z-[1]"></div>
    <div class="absolute inset-0 bg-[radial-gradient(900px_450px_at_100%_0%,rgba(245,158,11,0.06)_0%,transparent_50%)] pointer-events-none z-[1]"></div>
    <div class="absolute inset-0 bg-[radial-gradient(700px_350px_at_0%_60%,rgba(31,88,195,0.05)_0%,transparent_50%)] pointer-events-none z-[1]"></div>
    <div class="absolute top-14 sm:top-20 right-0 w-36 h-36 sm:w-56 sm:h-56 md:w-72 md:h-72 bg-accent-orange/5 rounded-full blur-2xl sm:blur-3xl pointer-events-none z-[1]"></div>
    <div class="absolute bottom-12 sm:bottom-20 left-0 w-44 h-44 sm:w-72 sm:h-72 md:w-96 md:h-96 bg-accent-blue/5 rounded-full blur-2xl sm:blur-3xl pointer-events-none z-[1] origin-bottom-left"></div>
    <div class="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 z-10">
      <div class="grid lg:grid-cols-2 gap-8 md:gap-14 lg:gap-20 items-center">
        <div class="reveal-content hero-glass-copy">
          <div class="hero-eyebrow flex items-center gap-3 sm:gap-4 mb-5 sm:mb-6" aria-label="CPA Review Platform">
            <span class="hero-eyebrow-line shrink-0" aria-hidden="true"></span>
            <span class="hero-eyebrow-text text-accent-blue uppercase">CPA Review Platform</span>
            <span class="hero-eyebrow-line hero-eyebrow-line--long flex-1 min-w-0" aria-hidden="true"></span>
          </div>
          <h1 class="hero-display text-3xl sm:text-5xl lg:text-6xl xl:text-7xl font-extrabold tracking-tight text-gray-900 mb-5 sm:mb-6 leading-[1.12] sm:leading-[1.1]">
            Welcome to <span class="relative inline-block"><span class="text-accent-blue relative z-10">LCRC</span></span> <span class="relative inline-block"><span class="text-accent-orange relative z-10">eReview</span></span>
          </h1>
          <p class="hero-lede text-base sm:text-xl text-gray-600 mb-8 sm:mb-10 max-w-xl leading-relaxed">
            Empowering future CPAs through flexible review programs, comprehensive review handouts, and dedicated academic support.
          </p>
          <div class="hero-cta-row">
            <a href="#packages" class="hero-cta-packages group relative inline-flex items-center justify-center gap-2.5 px-10 py-2.5 sm:px-12 sm:py-2.5 rounded-full text-sm sm:text-[0.9375rem] font-semibold text-white overflow-hidden bg-gradient-to-r from-accent-orange to-accent-orange-light hover:from-accent-orange-dark hover:to-accent-orange shadow-lg shadow-accent-orange/25 hover:shadow-xl hover:shadow-accent-orange/30 hover:-translate-y-0.5 active:translate-y-0 transition-all duration-300 ease-out touch-manipulation">
              <span class="absolute inset-0 bg-gradient-to-r from-white/0 via-white/20 to-white/0 -translate-x-full group-hover:translate-x-full transition-transform duration-500"></span>
              <span class="relative z-10">View Packages</span>
              <i class="bi bi-arrow-right text-base relative z-10 group-hover:translate-x-1 transition-transform duration-300"></i>
            </a>
            <div class="hero-socials" aria-label="LCRC social media">
              <a href="https://www.facebook.com/LCRCLegacyCPAResourceCenter" target="_blank" rel="noopener noreferrer" aria-label="Facebook" class="hero-social-circle is-fb"><i class="bi bi-facebook"></i></a>
              <a href="https://www.instagram.com/lcrc.elearning/" target="_blank" rel="noopener noreferrer" aria-label="Instagram" class="hero-social-circle is-ig"><i class="bi bi-instagram"></i></a>
              <a href="https://www.youtube.com/@LegacyCPAResourceCenter" target="_blank" rel="noopener noreferrer" aria-label="YouTube" class="hero-social-circle is-yt"><i class="bi bi-youtube"></i></a>
            </div>
          </div>
          <?php if (isset($_SESSION['message']) && !isset($_SESSION['open_modal'])): ?>
            <div class="mt-8 p-4 rounded-2xl bg-green-50/90 border border-green-200/80 flex items-center gap-3 text-green-800 backdrop-blur-sm">
              <i class="bi bi-check-circle-fill text-green-500 text-xl"></i>
              <span><?php echo h($_SESSION['message']); unset($_SESSION['message']); ?></span>
            </div>
          <?php endif; ?>
          <?php if (isset($_SESSION['error']) && !isset($_SESSION['open_modal'])): ?>
            <div class="mt-8 p-4 rounded-2xl bg-red-50/90 border border-red-200/80 flex items-center gap-3 text-red-800 backdrop-blur-sm">
              <i class="bi bi-exclamation-triangle-fill text-red-500 text-xl"></i>
              <span><?php echo h($_SESSION['error']); unset($_SESSION['error']); ?></span>
            </div>
          <?php endif; ?>
        </div>
        <div class="grid grid-cols-2 gap-3 sm:gap-5 reveal-content reveal-delay-2 mt-10 lg:mt-0">
          <?php
          $features = [
            ['icon' => 'bi-person-check', 'title' => 'Verified Enrollment', 'desc' => 'Create your account first. After email verification, you will be directed to payment where you can upload your proof of payment.', 'bg' => 'bg-accent-orange/10', 'text' => 'text-accent-orange', 'border' => 'hover:border-accent-orange/40', 'hoverText' => 'group-hover/card:text-accent-orange'],
            ['icon' => 'bi-journal-check', 'title' => 'CPA-Focused Modules', 'desc' => 'Study by subject with lessons, handouts, and progress tracking.', 'bg' => 'bg-accent-blue/10', 'text' => 'text-accent-blue', 'border' => 'hover:border-accent-blue/40', 'hoverText' => 'group-hover/card:text-accent-blue'],
            ['icon' => 'bi-clipboard2-pulse', 'title' => 'Mock Exams & Results', 'desc' => 'Take timed quizzes and monitor your readiness in real time.', 'bg' => 'bg-accent-blue/10', 'text' => 'text-accent-blue', 'border' => 'hover:border-accent-blue/40', 'hoverText' => 'group-hover/card:text-accent-blue'],
            ['icon' => 'bi-graph-up-arrow', 'title' => 'Performance Insights', 'desc' => 'Track strengths, weak areas, and next topics to improve.', 'bg' => 'bg-accent-orange/10', 'text' => 'text-accent-orange', 'border' => 'hover:border-accent-orange/40', 'hoverText' => 'group-hover/card:text-accent-orange'],
          ];
          foreach ($features as $i => $f):
          ?>
            <a href="#packages" @click="$el.blur()" class="feature-card hero-glass-card group/card block p-4 sm:p-6 rounded-2xl <?php echo $f['border']; ?>">
              <div class="w-10 h-10 sm:w-12 sm:h-12 rounded-xl <?php echo $f['bg']; ?> <?php echo $f['text']; ?> flex items-center justify-center text-lg sm:text-xl mb-2 sm:mb-3 group-hover/card:scale-110 transition-transform duration-300">
                <i class="bi <?php echo $f['icon']; ?>"></i>
              </div>
              <div class="hero-card-title font-semibold text-sm sm:text-base text-gray-900 leading-snug <?php echo $f['hoverText']; ?> transition-colors duration-300"><?php echo h($f['title']); ?></div>
              <div class="text-xs sm:text-sm text-gray-500 mt-1 leading-snug"><?php echo h($f['desc']); ?></div>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </section>

  <section
    id="free-samples"
    class="scroll-reveal py-12 md:py-24 bg-white relative overflow-hidden"
    x-data="{
      active: 0,
      count: 6,
      timer: null,
      init() {
        this.timer = setInterval(() => { this.active = (this.active + 1) % this.count; }, 4800);
      },
      role(index) {
        const d = (index - this.active + this.count) % this.count;
        if (d === 0) return 'center';
        if (d === 1) return 'right';
        if (d === this.count - 1) return 'left';
        return 'hidden';
      }
    }"
  >
    <div class="absolute top-0 right-0 w-48 h-48 sm:w-72 sm:h-72 md:w-96 md:h-96 bg-accent-orange/5 rounded-full blur-2xl sm:blur-3xl -translate-y-1/2 translate-x-1/2 pointer-events-none"></div>
    <div class="absolute bottom-0 left-0 w-44 h-44 sm:w-64 sm:h-80 md:w-80 md:h-80 bg-accent-blue/5 rounded-full blur-2xl sm:blur-3xl translate-y-1/2 -translate-x-1/2 pointer-events-none"></div>
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative">
      <div class="samples-header text-center reveal-content">
        <p class="text-accent-orange font-semibold text-sm uppercase tracking-wider mb-2">Free Samples</p>
        <h2 class="text-3xl sm:text-4xl font-extrabold text-gray-900 text-center mb-4">Free Sample Videos</h2>
        <div class="w-20 h-1 bg-gradient-to-r from-accent-orange to-accent-blue mx-auto rounded-full mb-4"></div>
        <p class="text-gray-600 text-center max-w-2xl mx-auto text-base md:text-lg px-1">Experience our quality content with these free sample lectures. No registration required!</p>
      </div>
      <div class="samples-carousel reveal-content reveal-delay-2">
        <div class="samples-stage">
        <?php
        $sample_videos = [
          [
              'code' => 'FAR',
              'title' => 'Financial Accounting & Reporting',
              'desc' => 'Discover a comprehensive Financial Accounting Reporting review program, featuring expert-led discussions, practical examples, and valuable insights to strengthen your accounting skills.',
            'instructor' => 'Expert CPA Instructor',
            'thumbnail' => 'https://images.unsplash.com/photo-1554224155-6726b3ff858f?w=600&q=80',
              'tone' => 'orange',
            ],
            [
              'code' => 'AUD',
              'title' => 'Auditing',
              'desc' => 'Master the fundamentals of auditing through clear, engaging lessons and practical explanations designed to simplify complex concepts and prepare you for the CPA board exam.',
              'instructor' => 'CPA, MBA Instructor',
              'thumbnail' => 'https://images.unsplash.com/photo-1507679799987-c73779587ccf?w=600&q=80',
              'tone' => 'blue',
            ],
            [
              'code' => 'MS',
              'title' => 'Management Services',
              'desc' => 'Strengthen your MS skills with practical discussions and board exam-focused problem-solving.',
              'instructor' => 'Expert CPA Instructor',
              'thumbnail' => 'https://images.unsplash.com/photo-1460925895917-afdab827c52f?w=600&q=80',
              'tone' => 'orange',
            ],
            [
              'code' => 'RFBT',
              'title' => 'Regulatory Framework for Business Transactions',
              'desc' => 'Strengthen your understanding of legal concepts, business transactions, and regulatory principles through simplified discussions and board exam-focused review.',
              'instructor' => 'Legal Review Specialist',
            'thumbnail' => 'https://images.unsplash.com/photo-1450101499163-c8848c66ca85?w=600&q=80',
              'tone' => 'blue',
            ],
            [
              'code' => 'AFAR',
              'title' => 'Advanced Financial Accounting & Reporting',
              'desc' => 'Conquer challenging accounting problems with comprehensive discussions, step-by-step solutions, and intensive practice on advanced financial reporting topics.',
              'instructor' => 'Expert CPA Instructor',
              'thumbnail' => 'https://images.unsplash.com/photo-1454165804606-c3d57bc86b40?w=600&q=80',
              'tone' => 'orange',
            ],
            [
              'code' => 'TAX',
              'title' => 'Taxation',
              'desc' => 'Build a strong foundation in taxation with clear discussions, practical applications, and board exam-focused problem-solving.',
              'instructor' => 'Certified Tax Specialist',
              'thumbnail' => 'https://images.unsplash.com/photo-1554224155-8d04cb21cd6c?w=600&q=80',
              'tone' => 'blue',
          ],
        ];
        foreach ($sample_videos as $i => $v):
          ?>
          <article
            class="sample-card tone-<?php echo h($v['tone']); ?> group/card"
            :class="'is-' + role(<?php echo (int) $i; ?>)"
          >
            <div class="sample-card-media">
              <img src="<?php echo h($v['thumbnail']); ?>" alt="<?php echo h($v['code'] . ' — ' . $v['title']); ?>" loading="lazy">
              <div class="sample-card-media-shade"></div>
              <a href="#packages" class="sample-card-play" aria-label="Watch <?php echo h($v['code']); ?> sample">
                <span>
                  <i class="bi bi-play-fill"></i>
              </span>
            </a>
              <span class="sample-card-instructor"><?php echo h($v['instructor']); ?></span>
              <span class="sample-card-code"><?php echo h($v['code']); ?></span>
          </div>
            <div class="sample-card-body">
              <h3><?php echo h($v['title']); ?></h3>
              <p><?php echo h($v['desc']); ?></p>
              <a href="#packages" class="sample-card-cta group/btn">
                <span class="sample-card-cta-sheen"></span>
                <i class="bi bi-play-circle"></i>
                <span>Watch For Free</span>
            </a>
          </div>
          </article>
          <?php endforeach; ?>
        </div>
        <div class="samples-dots" role="tablist" aria-label="Sample subjects">
          <?php foreach ($sample_videos as $i => $v): ?>
          <button
            type="button"
            class="samples-dot"
            :class="{ 'is-active': active === <?php echo (int) $i; ?> }"
            @click="active = <?php echo (int) $i; ?>"
            :aria-selected="active === <?php echo (int) $i; ?>"
            aria-label="<?php echo h($v['code']); ?>"
          ></button>
        <?php endforeach; ?>
      </div>
      </div>
    </div>
  </section>

  <!-- Packages Section: content builds up when section scrolls into view; class stays so content never vanishes -->
  <section id="packages" class="scroll-reveal py-12 md:py-24 bg-gray-50 relative">
    <div class="absolute top-0 left-0 w-44 h-44 sm:w-64 sm:h-64 md:w-80 md:h-80 bg-accent-orange/5 rounded-full blur-2xl sm:blur-3xl -translate-x-1/2 -translate-y-1/2 pointer-events-none"></div>
    <div class="absolute bottom-0 right-0 w-48 h-48 sm:w-72 sm:h-72 md:w-96 md:h-96 bg-accent-blue/5 rounded-full blur-2xl sm:blur-3xl translate-x-1/2 translate-y-1/2 pointer-events-none"></div>
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative">
      <div class="text-center mb-10 md:mb-12 reveal-content">
        <p class="text-accent-orange font-semibold text-sm uppercase tracking-wider mb-2">Packages</p>
        <h2 class="text-3xl sm:text-4xl font-extrabold text-gray-900 text-center mb-4">CPA Online Review Package</h2>
        <div class="w-20 h-1 bg-gradient-to-r from-accent-orange to-accent-blue mx-auto rounded-full mb-4"></div>
        <p class="text-gray-600 text-center max-w-xl mx-auto">Your CPA dream starts here!</p>
      </div>
      <div class="package-card-grid">
        <?php
        $plans = [
          ['name' => '6 MONTHS', 'price' => '₱2,000'],
          ['name' => '9 MONTHS', 'price' => '₱2,500', 'badge' => 'Best Value'],
          ['name' => '14 MONTHS', 'price' => '₱3,000'],
        ];
        $features_list = [
          '1,000+ Hours of Lecture videos',
          'Downloadable Handouts',
          '8,000+ Topical Quizzers',
          '12,000+ Test Banks',
          '5 Sets of Pre-boards',
          '2025 Pre-week <strong>LIVE</strong> Lectures',
        ];
        foreach ($plans as $i => $plan):
        ?>
          <div class="package-card-slot reveal-content reveal-delay-<?php echo $i === 0 ? '0' : ($i === 1 ? '1' : '3'); ?>">
            <div class="package-card group/card<?php echo !empty($plan['badge']) ? ' is-featured' : ''; ?>">
              <?php if (!empty($plan['badge'])): ?>
                <span class="package-card-badge"><?php echo h($plan['badge']); ?></span>
              <?php endif; ?>
              <div class="package-card-body">
                <div class="package-card-top">
                  <p class="package-card-months"><?php echo h($plan['name']); ?></p>
                  <p class="package-card-price"><?php echo h($plan['price']); ?></p>
            </div>
                <ul class="package-card-features">
                <?php foreach ($features_list as $item): ?>
                    <li>
                      <i class="bi bi-check2-circle" aria-hidden="true"></i>
                    <span><?php echo $item; ?></span>
                  </li>
                <?php endforeach; ?>
              </ul>
                <a href="registration" class="package-card-enroll">
                  <i class="bi bi-box-arrow-in-right" aria-hidden="true"></i>
                  <span>Enroll</span>
                </a>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <!-- About / Why Choose LCRC: content builds up when section scrolls into view; class stays so content never vanishes -->
  <section id="about" class="scroll-reveal py-12 md:py-24 bg-white relative overflow-hidden">
    <div class="absolute top-0 right-0 w-48 h-48 sm:w-72 sm:h-72 md:w-96 md:h-96 bg-accent-blue/5 rounded-full blur-2xl sm:blur-3xl translate-x-1/2 -translate-y-1/2 pointer-events-none"></div>
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative">
      <div class="text-center mb-10 md:mb-12 reveal-content">
        <p class="text-accent-blue font-semibold text-sm uppercase tracking-wider mb-2">About</p>
        <h2 class="text-3xl sm:text-4xl font-extrabold text-gray-900 text-center mb-4">Why Choose LCRC eReview</h2>
        <div class="w-20 h-1 bg-gradient-to-r from-accent-blue to-accent-orange mx-auto rounded-full mb-4"></div>
        <p class="text-gray-600 text-center max-w-xl mx-auto">We guide aspiring CPAs through flexible review programs, comprehensive handouts, and dedicated support every step of the way.</p>
      </div>
      <div class="grid md:grid-cols-3 gap-6 lg:gap-8">
        <div class="group/card rounded-2xl bg-white border-2 border-gray-100 overflow-hidden shadow-lg transition-all duration-400 hover:-translate-y-2 hover:shadow-[0_20px_40px_-12px_rgba(245,158,11,0.25)] hover:border-accent-orange/50 reveal-content reveal-delay-0 active:translate-y-0">
          <div class="h-44 relative overflow-hidden">
            <div class="absolute inset-0 bg-cover bg-center transition-transform duration-500 group-hover/card:scale-105" style="background-image:url('https://images.unsplash.com/photo-1556761175-4b46a572b786?q=80&w=1200')"></div>
            <div class="absolute inset-0 bg-gradient-to-t from-accent-blue/80 to-transparent group-hover/card:from-accent-blue/70 transition-colors duration-400"></div>
            <span class="absolute left-4 bottom-4 px-3 py-2 rounded-xl bg-white/95 backdrop-blur text-sm font-semibold text-gray-900 flex items-center gap-2 w-fit border border-accent-orange/30 group-hover/card:scale-105 group-hover/card:border-accent-orange/50 transition-all duration-300 shadow-sm">
              <i class="bi bi-check2-circle text-accent-orange"></i> Why Choose Us?
            </span>
          </div>
          <div class="p-5">
            <div class="font-bold text-gray-900 text-lg group-hover/card:text-accent-orange transition-colors duration-300">Comprehensive & updated materials</div>
            <p class="text-gray-600 mt-2 group-hover/card:text-gray-700 transition-colors duration-300">Get curated content and mentoring for every step.</p>
          </div>
        </div>
        <div class="group/card rounded-2xl bg-white border-2 border-gray-100 overflow-hidden shadow-lg transition-all duration-400 hover:-translate-y-2 hover:shadow-[0_20px_40px_-12px_rgba(31,88,195,0.25)] hover:border-accent-blue/50 reveal-content reveal-delay-1 active:translate-y-0">
          <div class="h-44 relative overflow-hidden">
            <div class="absolute inset-0 bg-cover bg-center transition-transform duration-500 group-hover/card:scale-105" style="background-image:url('https://images.unsplash.com/photo-1517245386807-bb43f82c33c4?q=80&w=1200')"></div>
            <div class="absolute inset-0 bg-gradient-to-t from-accent-blue/80 to-transparent group-hover/card:from-accent-blue/70 transition-colors duration-400"></div>
            <span class="absolute left-4 bottom-4 px-3 py-2 rounded-xl bg-white/95 backdrop-blur text-sm font-semibold text-gray-900 flex items-center gap-2 w-fit border border-accent-blue/30 group-hover/card:scale-105 group-hover/card:border-accent-blue/50 transition-all duration-300 shadow-sm">
              <i class="bi bi-clock-history text-accent-blue"></i> Flexible Learning
            </span>
          </div>
          <div class="p-5">
            <div class="font-bold text-gray-900 text-lg group-hover/card:text-accent-blue transition-colors duration-300">Anytime, anywhere access</div>
            <p class="text-gray-600 mt-2 group-hover/card:text-gray-700 transition-colors duration-300">Learn at your pace via recorded sessions and modules.</p>
          </div>
        </div>
        <div class="group/card rounded-2xl bg-white border-2 border-gray-100 overflow-hidden shadow-lg transition-all duration-400 hover:-translate-y-2 hover:shadow-[0_20px_40px_-12px_rgba(245,158,11,0.25)] hover:border-accent-orange/50 reveal-content reveal-delay-3 active:translate-y-0">
          <div class="h-44 relative overflow-hidden">
            <div class="absolute inset-0 bg-cover bg-center transition-transform duration-500 group-hover/card:scale-105" style="background-image:url('https://images.unsplash.com/photo-1521737604893-d14cc237f11d?q=80&w=1200')"></div>
            <div class="absolute inset-0 bg-gradient-to-t from-accent-orange/60 to-transparent group-hover/card:from-accent-orange/50 transition-colors duration-400"></div>
            <span class="absolute left-4 bottom-4 px-3 py-2 rounded-xl bg-white/95 backdrop-blur text-sm font-semibold text-gray-900 flex items-center gap-2 w-fit border border-accent-orange/30 group-hover/card:scale-105 group-hover/card:border-accent-orange/50 transition-all duration-300 shadow-sm">
              <i class="bi bi-shield-check text-accent-orange"></i> Support You Can Trust
            </span>
          </div>
          <div class="p-5">
            <div class="font-bold text-gray-900 text-lg group-hover/card:text-accent-orange transition-colors duration-300">Guidance from start to boards</div>
            <p class="text-gray-600 mt-2 group-hover/card:text-gray-700 transition-colors duration-300">Friendly team to assist you on your CPA journey.</p>
          </div>
        </div>
      </div>

      <div class="about-read-more-wrap reveal-content">
        <button type="button" class="about-read-more-btn" @click="openAboutBooklet()" aria-haspopup="dialog" :aria-expanded="aboutBookletOpen">
          <span>Read More</span>
          <i class="bi bi-book" aria-hidden="true"></i>
        </button>
      </div>
    </div>

    <!-- About flip booklet -->
    <div class="about-booklet-overlay"
         :class="aboutBookletOpen ? 'is-open' : ''"
         role="dialog"
         aria-modal="true"
         aria-labelledby="about-booklet-title"
         @click.self="closeAboutBooklet()">
      <div class="about-booklet-stage">
        <div class="about-book" x-ref="aboutBook" aria-live="polite">
          <button type="button" class="about-booklet-close" @click="closeAboutBooklet()" aria-label="Close booklet">
            <i class="bi bi-x-lg" aria-hidden="true"></i>
          </button>

          <div class="about-book-measure" x-ref="aboutMeasure" aria-hidden="true">
            <div class="about-book-paper">
              <div class="about-book-face-inner">
                <h3 class="about-book-title"></h3>
                <div class="about-book-body-stack"></div>
                <span class="about-book-page-num">Page 00</span>
              </div>
            </div>
          </div>

          <div class="about-book-shell">
            <div class="about-book-cover" aria-hidden="true"></div>

            <div class="about-book-spread">
              <div class="about-book-left">
                <div class="about-book-paper">
                  <div class="about-book-face-inner"
                       :class="aboutLeftPage && aboutLeftPage.continued ? 'about-book-face-inner--continued' : ''">
                    <template x-if="aboutLeftPage && aboutLeftPage.continued">
                      <div class="about-book-back-ornament" aria-hidden="true"><i class="bi bi-bookmark-fill"></i></div>
                    </template>
                    <h3 class="about-book-title" id="about-booklet-title"
                        x-show="aboutLeftPage && aboutLeftPage.title"
                        x-html="aboutLeftPage && aboutLeftPage.title ? aboutLeftPage.title : ''"></h3>
                    <div class="about-book-body-stack" x-html="aboutLeftPage ? aboutLeftPage.body : ''"></div>
                    <span class="about-book-page-num" x-text="aboutPageLabel(aboutLeftPageNum)"></span>
                  </div>
                </div>
              </div>

              <div class="about-book-right">
                <div class="about-book-paper">
                  <div class="about-book-face-inner"
                       :class="aboutRightPage && aboutRightPage.continued ? 'about-book-face-inner--continued' : ''">
                    <template x-if="aboutRightPage && aboutRightPage.continued">
                      <div class="about-book-back-ornament" aria-hidden="true"><i class="bi bi-bookmark-fill"></i></div>
                    </template>
                    <h3 class="about-book-title"
                        x-show="aboutRightPage && aboutRightPage.title"
                        x-html="aboutRightPage && aboutRightPage.title ? aboutRightPage.title : ''"></h3>
                    <div class="about-book-body-stack" x-html="aboutRightPage ? aboutRightPage.body : ''"></div>
                    <span class="about-book-page-num about-book-page-num--right" x-show="aboutRightPage" x-text="aboutPageLabel(aboutRightPageNum)"></span>
                  </div>
                </div>
              </div>

              <!-- Flip leaf carries real page content so text never blanks mid-turn -->
              <div class="about-book-leaf"
                   x-ref="aboutFlipLeaf"
                   :class="{ 'is-flipping': aboutFlipping }"
                   aria-hidden="true">
                <div class="about-book-face about-book-face--front">
                  <div class="about-book-face-inner"
                       :class="aboutLeafFront && aboutLeafFront.page && aboutLeafFront.page.continued ? 'about-book-face-inner--continued' : ''">
                    <template x-if="aboutLeafFront && aboutLeafFront.page && aboutLeafFront.page.continued">
                      <div class="about-book-back-ornament" aria-hidden="true"><i class="bi bi-bookmark-fill"></i></div>
                    </template>
                    <h3 class="about-book-title"
                        x-show="aboutLeafFront && aboutLeafFront.page && aboutLeafFront.page.title"
                        x-html="aboutLeafFront && aboutLeafFront.page && aboutLeafFront.page.title ? aboutLeafFront.page.title : ''"></h3>
                    <div class="about-book-body-stack" x-html="aboutLeafFront && aboutLeafFront.page ? aboutLeafFront.page.body : ''"></div>
                    <span class="about-book-page-num about-book-page-num--right"
                          x-show="aboutLeafFront"
                          x-text="aboutLeafFront ? aboutPageLabel(aboutLeafFront.num) : ''"></span>
                  </div>
                </div>
                <div class="about-book-face about-book-face--back">
                  <div class="about-book-face-inner"
                       :class="aboutLeafBack && aboutLeafBack.page && aboutLeafBack.page.continued ? 'about-book-face-inner--continued' : ''">
                    <template x-if="aboutLeafBack && aboutLeafBack.page && aboutLeafBack.page.continued">
                      <div class="about-book-back-ornament" aria-hidden="true"><i class="bi bi-bookmark-fill"></i></div>
                    </template>
                    <h3 class="about-book-title"
                        x-show="aboutLeafBack && aboutLeafBack.page && aboutLeafBack.page.title"
                        x-html="aboutLeafBack && aboutLeafBack.page && aboutLeafBack.page.title ? aboutLeafBack.page.title : ''"></h3>
                    <div class="about-book-body-stack" x-html="aboutLeafBack && aboutLeafBack.page ? aboutLeafBack.page.body : ''"></div>
                    <span class="about-book-page-num"
                          x-show="aboutLeafBack"
                          x-text="aboutLeafBack ? aboutPageLabel(aboutLeafBack.num) : ''"></span>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>

        <div class="about-booklet-controls">
          <button type="button" class="about-booklet-nav" @click="flipAbout(-1)" :disabled="aboutFlip <= 0 || aboutFlipping" aria-label="Previous page">
            <i class="bi bi-chevron-left" aria-hidden="true"></i>
          </button>
          <div class="about-booklet-dots" role="tablist" aria-label="Booklet spreads">
            <template x-for="i in aboutSpreadIndexes" :key="'spread-dot-' + i">
              <button type="button"
                      class="about-booklet-dot"
                      :class="aboutFlip === i ? 'is-active' : ''"
                      @click="goAboutSpread(i)"
                      :aria-label="'Spread ' + (i + 1)"></button>
            </template>
          </div>
          <button type="button" class="about-booklet-nav" @click="flipAbout(1)" :disabled="aboutFlip >= aboutSpreadCount - 1 || aboutFlipping" aria-label="Next page">
            <i class="bi bi-chevron-right" aria-hidden="true"></i>
          </button>
        </div>
        <p class="about-booklet-hint">Flip the page · Esc to close</p>
      </div>
    </div>
  </section>

  <!-- FAQ Section: content builds up when section scrolls into view; class stays so content never vanishes -->
  <section id="faqs" class="scroll-reveal py-12 md:py-24 bg-gray-50 relative overflow-hidden" x-data="{ open: 1 }">
    <div class="absolute bottom-0 left-1/2 -translate-x-1/2 w-48 h-48 sm:w-72 sm:h-72 md:w-96 md:h-96 bg-accent-orange/5 rounded-full blur-2xl sm:blur-3xl translate-y-1/2 pointer-events-none"></div>
    <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 relative">
      <div class="text-center mb-8 md:mb-10 reveal-content">
        <p class="text-accent-orange font-semibold text-sm uppercase tracking-wider mb-2">FAQs</p>
        <h2 class="text-3xl sm:text-4xl font-extrabold text-gray-900 text-center mb-4">Frequently Asked Questions</h2>
        <div class="w-20 h-1 bg-gradient-to-r from-accent-orange to-accent-blue mx-auto rounded-full mb-4"></div>
        <p class="text-gray-600 text-center max-w-xl mx-auto">Quick answers to common questions about registration and access.</p>
      </div>
      <div class="space-y-3 reveal-content reveal-delay-2">
        <div class="group/faq rounded-2xl border-2 border-gray-100 bg-white overflow-hidden shadow-sm transition-all duration-300 hover:border-accent-blue/50 hover:shadow-[0_8px_24px_-8px_rgba(31,88,195,0.2)]">
          <button type="button" @click="open = open === 1 ? 0 : 1" class="w-full min-h-[52px] px-5 py-4 text-left font-semibold text-gray-900 flex justify-between items-center gap-4 hover:bg-accent-blue/5 transition-colors duration-300 group-hover/faq:bg-accent-blue/5 touch-manipulation">
            <span class="text-left">How do I register?</span>
            <i class="bi text-accent-blue text-lg shrink-0 transition-transform duration-300" :class="open === 1 ? 'bi-chevron-up rotate-0' : 'bi-chevron-down'"></i>
          </button>
          <div class="faq-panel" :class="open === 1 && 'is-open'">
            <div class="faq-panel-inner">
              <div class="px-5 pb-4 text-gray-600 border-t border-gray-100 bg-gray-50/50">
            Create your account first. After email verification, you will be directed to payment where you can upload your payment proof. Free Access requests do not require payment.
              </div>
            </div>
          </div>
        </div>
        <div class="group/faq rounded-2xl border-2 border-gray-100 bg-white overflow-hidden shadow-sm transition-all duration-300 hover:border-accent-orange/50 hover:shadow-[0_8px_24px_-8px_rgba(245,158,11,0.2)]">
          <button type="button" @click="open = open === 2 ? 0 : 2" class="w-full min-h-[52px] px-5 py-4 text-left font-semibold text-gray-900 flex justify-between items-center gap-4 hover:bg-accent-orange/5 transition-colors duration-300 group-hover/faq:bg-accent-orange/5 touch-manipulation">
            <span class="text-left">Where can I see my status?</span>
            <i class="bi text-accent-orange text-lg shrink-0 transition-transform duration-300" :class="open === 2 ? 'bi-chevron-up rotate-0' : 'bi-chevron-down'"></i>
          </button>
          <div class="faq-panel" :class="open === 2 && 'is-open'">
            <div class="faq-panel-inner">
              <div class="px-5 pb-4 text-gray-600 border-t border-gray-100 bg-gray-50/50">
            After login, your status is shown in the student dashboard. You will be redirected automatically when approved.
              </div>
            </div>
          </div>
        </div>
        <div class="group/faq rounded-2xl border-2 border-gray-100 bg-white overflow-hidden shadow-sm transition-all duration-300 hover:border-accent-blue/50 hover:shadow-[0_8px_24px_-8px_rgba(31,88,195,0.2)]">
          <button type="button" @click="open = open === 3 ? 0 : 3" class="w-full min-h-[52px] px-5 py-4 text-left font-semibold text-gray-900 flex justify-between items-center gap-4 hover:bg-accent-blue/5 transition-colors duration-300 group-hover/faq:bg-accent-blue/5 touch-manipulation">
            <span class="text-left">What files are accepted for proof?</span>
            <i class="bi text-accent-blue text-lg shrink-0 transition-transform duration-300" :class="open === 3 ? 'bi-chevron-up rotate-0' : 'bi-chevron-down'"></i>
          </button>
          <div class="faq-panel" :class="open === 3 && 'is-open'">
            <div class="faq-panel-inner">
              <div class="px-5 pb-4 text-gray-600 border-t border-gray-100 bg-gray-50/50">
                After email verification, you will be directed to the payment page to complete your enrollment. Accepted proof of payment formats include JPG, PNG, WEBP, and PDF, subject to upload limits.
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <section class="cta-journey scroll-reveal py-12 md:py-20 relative overflow-hidden">
    <div class="cta-journey-base absolute inset-0 pointer-events-none" aria-hidden="true"></div>
    <div class="cta-journey-amber absolute inset-0 pointer-events-none" aria-hidden="true"></div>
    <div class="cta-journey-spot absolute inset-0 pointer-events-none" aria-hidden="true"></div>
    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 text-center relative z-10">
      <h2 class="text-3xl sm:text-4xl font-extrabold text-white mb-4 reveal-content">Ready to start your CPA journey?</h2>
      <p class="text-blue-100 mb-8 max-w-xl mx-auto reveal-content reveal-delay-1 px-1">Join LCRC eReview today and get access to comprehensive review materials and support.</p>
      <div class="cta-journey-actions reveal-content reveal-delay-3">
        <a href="registration" class="group/btn relative justify-center inline-flex items-center gap-2 px-6 sm:px-8 py-3 sm:py-3.5 rounded-xl font-semibold text-white bg-gradient-to-r from-accent-orange to-accent-orange-light border-2 border-accent-orange shadow-lg overflow-hidden transition-all duration-300 hover:from-accent-orange-dark hover:to-accent-orange hover:shadow-[0_12px_24px_-8px_rgba(245,158,11,0.5)] hover:-translate-y-1 hover:scale-[1.02] active:scale-[0.98] touch-manipulation">
          <span class="absolute inset-0 bg-gradient-to-r from-white/0 via-white/25 to-white/0 -translate-x-full group-hover/btn:translate-x-full transition-transform duration-500"></span>
          <i class="bi bi-person-plus-fill text-lg relative z-10 group-hover/btn:scale-110 transition-transform duration-300"></i>
          <span class="relative z-10">Register Now</span>
        </a>
        <a href="#packages" class="group/cta relative justify-center inline-flex items-center gap-2 px-6 sm:px-8 py-3 sm:py-3.5 rounded-xl font-semibold text-white border-2 border-white/80 overflow-hidden transition-all duration-300 hover:bg-white hover:text-accent-blue hover:shadow-[0_12px_24px_-8px_rgba(255,255,255,0.3)] hover:-translate-y-1 hover:scale-[1.02] active:scale-[0.98] touch-manipulation">
          <span class="absolute inset-0 bg-gradient-to-r from-white/0 via-white/25 to-white/0 -translate-x-full group-hover/cta:translate-x-full transition-transform duration-500"></span>
          <span class="relative z-10">View Packages</span>
          <i class="bi bi-arrow-right text-lg relative z-10 group-hover/cta:translate-x-1 transition-transform duration-300"></i>
        </a>
      </div>
    </div>
  </section>

  <!-- Footer: brand columns + logo/copyright bar (same mark as registration) -->
  <footer class="w-full" style="margin-top: 0px;">
    <div class="footer-card w-full overflow-hidden">
      <div class="footer-body">
        <div class="footer-grid">
          <div class="footer-brand-col">
            <a href="#home" class="inline-block mb-3">
              <span class="font-extrabold text-xl" style="color:#1F58C3">LCRC</span><span class="font-extrabold text-xl" style="color:#F59E0B"> eReview</span>
            </a>
            <p class="footer-contact-text mb-4">Empowering future CPAs through flexible review programs, comprehensive review handouts, and dedicated academic support.</p>
            <img src="image%20assets/lcrc-logo-reg.png?v=<?php echo @filemtime(__DIR__ . '/image assets/lcrc-logo-reg.png') ?: time(); ?>"
                 alt="LCRC Review School &amp; Training Center"
                 class="footer-brand-logo"
                 width="220"
                 height="56"
                 loading="lazy"
                 decoding="async">
          </div>
          <div class="footer-company-col">
            <h3 class="footer-heading">Company</h3>
            <div class="footer-company-links">
              <ul class="space-y-2">
                <li><a href="#home" class="footer-link">Home</a></li>
                <li><a href="#free-samples" class="footer-link">Free Samples</a></li>
                <li><a href="#packages" class="footer-link">Packages</a></li>
                <li><a href="#about" class="footer-link">About</a></li>
              </ul>
              <ul class="space-y-2">
                <li><a href="#faqs" class="footer-link">FAQs</a></li>
                <li><a href="terms_of_service" class="footer-link">Terms of Service</a></li>
                <li><a href="privacy_policy" class="footer-link">Privacy Policy</a></li>
              </ul>
            </div>
          </div>
          <div>
            <h3 class="footer-heading">Contact</h3>
            <div class="footer-contact-text space-y-2">
              <p>LCRC eReview · Philippines</p>
              <p><a href="mailto:lcrc.mmco.elearning@gmail.com" class="footer-link">lcrc.mmco.elearning@gmail.com</a></p>
              <div class="footer-socials">
                <a href="https://www.facebook.com/LCRCLegacyCPAResourceCenter" target="_blank" rel="noopener noreferrer" aria-label="Facebook" class="footer-social-circle"><i class="bi bi-facebook"></i></a>
                <a href="https://www.instagram.com/lcrc.elearning/" target="_blank" rel="noopener noreferrer" aria-label="Instagram" class="footer-social-circle is-gold"><i class="bi bi-instagram"></i></a>
                <a href="https://www.youtube.com/@LegacyCPAResourceCenter" target="_blank" rel="noopener noreferrer" aria-label="YouTube" class="footer-social-circle"><i class="bi bi-youtube"></i></a>
              </div>
              <p style="margin-top: 10px">Visit and support our platforms for CPA review programs!</p>
            </div>
          </div>
        </div>
      </div>

      <hr>

      <div class="footer-copy">
        <p>© Copyright <?php echo date('Y'); ?> <strong>LCRC eReview</strong>. All rights reserved. Built for aspiring CPAs</p>
      </div>
    </div>
  </footer>
</div>

<!-- Floating AI Chatbot (bottom right) -->
<div id="chatbot-container" class="fixed bottom-6 right-6 z-[9999] chatbot-wrapper" x-data="chatbot()" x-init="init()" @keydown.escape.window="open = false" style="position: fixed !important; bottom: 1.5rem !important; right: 1.5rem !important; z-index: 9999 !important; pointer-events: auto;">
  <!-- Chat panel -->
  <div x-show="open" 
       x-cloak
       x-ref="chatbotPanel"
       @click.outside="open = false"
        x-transition:enter="transition duration-500" 
        x-transition:enter-start="opacity-0 translate-y-6 scale-95 rotate-1" 
        x-transition:enter-end="opacity-100 translate-y-0 scale-100 rotate-0" 
        x-transition:leave="transition duration-250 ease-in" 
        x-transition:leave-start="opacity-100 translate-y-0 scale-100 rotate-0" 
        x-transition:leave-end="opacity-0 translate-y-4 scale-98 rotate-1" 
       class="chatbot-panel absolute right-0 rounded-3xl overflow-hidden border border-gray-200/80 bg-white shadow-2xl backdrop-blur-sm flex flex-col" 
       :class="open ? 'anim-chat-open' : 'anim-chat-close'"
       style="bottom: calc(100% + 1rem); height: 600px; max-height: min(600px, calc(100vh - 8rem)); min-height: 420px;">
    <!-- Enhanced Header -->
    <div class="chatbot-header relative flex items-center gap-4 px-6 py-5 border-b border-white/20 text-white overflow-hidden" style="background: linear-gradient(135deg, #1F58C3 0%, #1a3a6e 100%);">
      <div class="absolute inset-0 bg-gradient-to-r from-white/0 via-white/10 to-white/0 opacity-50"></div>
      <div class="relative w-14 h-14 rounded-2xl flex items-center justify-center shadow-lg border border-white/30 group/icon hover:scale-105 transition-all duration-300 cursor-pointer" style="background: rgba(255,255,255,0.2);">
        <i class="bi bi-chat-dots-fill text-2xl text-white drop-shadow-sm group-hover/icon:scale-110 transition-transform duration-300"></i>
      </div>
      <div class="relative flex-1 min-w-0">
        <h3 class="font-bold text-lg tracking-tight">LCRC Support</h3>
        <p class="text-sm mt-1 flex items-center gap-2" style="color: rgba(255,255,255,0.9);">
          <span class="inline-flex rounded-full h-2.5 w-2.5 shrink-0" style="background: #4ade80;" aria-hidden="true"></span>
          Online • Ask about packages, registration & more
        </p>
      </div>
    </div>

    <!-- Messages Area -->
    <div class="chatbot-messages flex-1 min-h-0 overflow-y-auto overscroll-contain p-6 space-y-4 bg-gradient-to-b from-gray-50/80 via-white to-gray-50/50" x-ref="messagesEl" style="-webkit-overflow-scrolling: touch;">
      <template x-for="(msg, i) in messages" :key="i">
        <div class="message-wrapper" 
             :class="msg.role === 'user' ? 'flex justify-end' : 'flex justify-start'">
          <div :class="msg.role === 'user' 
            ? 'group/user max-w-[92%] sm:max-w-[85%] px-5 py-3 rounded-2xl rounded-br-md text-white text-[15px] shadow-lg hover:shadow-xl hover:scale-[1.02] transition-all duration-200' 
            : 'group/bot max-w-[92%] sm:max-w-[85%] px-5 py-3 rounded-2xl rounded-bl-md bg-white border-2 border-gray-100 text-gray-800 text-[15px] shadow-md hover:shadow-lg hover:border-accent-blue/30 hover:scale-[1.01] transition-all duration-200'"
            :style="msg.role === 'user' && 'background: linear-gradient(135deg, #1F58C3 0%, #1E40AF 100%);'">
            <p class="leading-relaxed" x-text="msg.text"></p>
            <template x-if="msg.role !== 'user' && msg.next_step">
              <p class="text-sm text-gray-600 mt-2 leading-snug border-l-2 border-amber-400 pl-2" x-text="msg.next_step"></p>
            </template>
            <template x-if="msg.role !== 'user' && msg.cards && msg.cards.length">
              <div class="mt-3 grid gap-2 sm:grid-cols-1">
                <template x-for="(card, ci) in msg.cards" :key="`card-${i}-${ci}`">
                  <a :href="card.href" class="chatbot-card-link no-underline text-gray-800" @click.prevent="onAction({ type: 'link', value: card.href })">
                    <span class="font-semibold block" x-text="card.title"></span>
                    <span class="text-xs text-gray-600 block" x-text="card.subtitle"></span>
                    <span class="text-sm text-[#1F58C3] font-semibold mt-0.5 block" x-text="card.price || card.cta_label"></span>
                  </a>
                </template>
              </div>
            </template>
            <template x-if="msg.role !== 'user' && messageChips(msg).length">
              <div class="mt-3 flex flex-wrap gap-2">
                <template x-for="(chip, chipIdx) in messageChips(msg)" :key="`chip-${i}-${chipIdx}`">
                  <button type="button"
                          @click="onAction(chip)"
                          class="px-3 py-2 rounded-xl text-sm font-semibold border border-gray-200 bg-gray-50 hover:bg-gray-100 transition">
                    <span x-text="chip.label"></span>
                  </button>
                </template>
              </div>
            </template>
          </div>
        </div>
      </template>
      <!-- Typing Indicator -->
      <div x-show="typing" 
           x-transition:enter="transition ease-out duration-200"
           x-transition:enter-start="opacity-0 scale-95"
           x-transition:enter-end="opacity-100 scale-100"
           class="flex justify-start">
        <div class="group/bot max-w-[85%] px-5 py-3.5 rounded-2xl rounded-bl-md bg-white border-2 border-gray-100 text-gray-800 shadow-md">
          <div class="flex items-center gap-2">
            <span class="typing-dot w-2 h-2 bg-gray-400 rounded-full animate-bounce" style="animation-delay: 0s;"></span>
            <span class="typing-dot w-2 h-2 bg-gray-400 rounded-full animate-bounce" style="animation-delay: 0.2s;"></span>
            <span class="typing-dot w-2 h-2 bg-gray-400 rounded-full animate-bounce" style="animation-delay: 0.4s;"></span>
          </div>
        </div>
      </div>
    </div>

    <div x-show="csatPrompt && !csatDone" x-cloak class="shrink-0 px-5 py-3 border-t border-amber-100 bg-amber-50/80">
      <p class="text-sm font-semibold text-gray-800 m-0 mb-2">How helpful was this chat?</p>
      <div class="flex flex-wrap gap-2">
        <template x-for="star in [5,4,3,2,1]" :key="star">
          <button type="button" @click="submitCsat(star)" class="px-3 py-1.5 rounded-xl text-sm font-bold border border-amber-300 bg-white text-amber-900 hover:bg-amber-100 transition" x-text="star + ' ★'"></button>
        </template>
      </div>
    </div>
    
    <!-- Enhanced Input Area -->
    <div class="chatbot-input shrink-0 p-5 border-t border-gray-100/80 bg-gradient-to-r from-white via-gray-50/50 to-white">
      <form @submit.prevent="send()" class="flex items-center gap-3">
        <div class="flex-1 relative group/input min-w-0">
          <input type="text" 
                 x-model="input" 
                 placeholder="Type your question" 
                 class="w-full h-16 px-5 rounded-2xl border-2 border-gray-200 bg-white text-[15px] focus:outline-none focus:ring-2 focus:ring-accent-orange/40 focus:border-accent-orange transition-all duration-200 placeholder:text-gray-400 group-hover/input:border-gray-300 shadow-sm"
                 maxlength="500"
                 autocomplete="off">
          <div class="absolute inset-0 rounded-2xl bg-gradient-to-r from-accent-orange/0 via-accent-orange/5 to-accent-orange/0 opacity-0 group-hover/input:opacity-100 transition-opacity duration-200 pointer-events-none"></div>
        </div>
        <button type="button"
                x-show="speechSupported"
                @click="toggleMic()"
                :aria-label="listening ? 'Stop voice input' : 'Voice input'"
                :title="listening ? 'Stop voice input' : 'Voice input'"
                class="chatbot-mic relative shrink-0 h-16 w-16 rounded-2xl border-2 border-gray-200 bg-white text-gray-800 flex items-center justify-center hover:bg-gray-100 active:scale-95 transition-all duration-200 shadow-sm"
                :class="{ 'is-listening': listening }">
          <i x-show="!listening" class="bi bi-mic-fill text-xl relative z-10"></i>
          <span x-show="listening" x-cloak class="chatbot-mic-bars" role="status" aria-label="Listening">
            <span style="height: 55%; animation-delay: 0s;"></span>
            <span style="height: 100%; animation-delay: 0.15s;"></span>
            <span style="height: 70%; animation-delay: 0.3s;"></span>
            <span style="height: 100%; animation-delay: 0.45s;"></span>
            <span style="height: 55%; animation-delay: 0.6s;"></span>
          </span>
        </button>
        <button type="submit" 
                class="group/send shrink-0 h-16 w-16 rounded-2xl text-white flex items-center justify-center shadow-lg hover:shadow-xl hover:scale-105 active:scale-95 transition-all duration-300 relative overflow-hidden"
                style="background: linear-gradient(135deg, #F59E0B 0%, #D97706 100%);">
          <span class="absolute inset-0 bg-gradient-to-r from-white/0 via-white/30 to-white/0 translate-x-[-100%] group-hover/send:translate-x-[100%] transition-transform duration-700"></span>
          <i class="bi bi-send-fill text-xl relative z-10 group-hover/send:scale-110 transition-transform duration-300" style="font-size: 1.25rem;"></i>
        </button>
      </form>
    </div>
  </div>
  
  <button @click="console.log('[Chatbot] Button clicked, open before:', open); open = !open; console.log('[Chatbot] open after:', open);" 
          class="chatbot-button group relative rounded-2xl text-white flex items-center justify-center transition-all duration-300 focus:outline-none focus:ring-4 focus:ring-offset-2"
          :class="[
            !open ? 'animate-pulse-slow chatbot-btn-open is-closed' : 'chatbot-btn-close is-open'
          ]"
          aria-label="Open chat" 
          style="width: 3.85rem !important; height: 3.85rem !important; display: flex !important; align-items: center !important; justify-content: center !important; cursor: pointer !important;">
    <!-- Sheen only (clipped inside button face) -->
    <span class="chatbot-btn-sheen" aria-hidden="true">
    <span class="absolute inset-0 bg-gradient-to-r from-white/0 via-white/25 to-white/0 translate-x-[-100%] group-hover:translate-x-[100%] transition-transform duration-700"></span>
    </span>
    <!-- Icon -->
    <i class="bi icon relative z-10 transition-all duration-300" 
       style="font-size: 1.35rem;"
       :class="open ? 'bi-x-lg group-hover:rotate-90' : 'bi-chat-dots-fill group-hover:scale-110'"></i>
    <span x-show="!open" class="notify-dot absolute w-2.5 h-2.5 rounded-full border-2 border-white z-20" style="background:#1F58C3;top:1px;right:1px;"></span>
  </button>
</div>

<script>
// Ensure chatbot function is available globally before Alpine initializes
window.chatbot = function chatbot() {
  return {
    open: false,
    input: '',
    messages: [],
    typing: false,
    sessionId: '',
    plainLanguage: true,
    speechSupported: false,
    listening: false,
    recognition: null,
    csatPrompt: false,
    csatDone: false,
    init() {
      this.open = false;
      const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
      this.speechSupported = !!SR;
      if (SR) {
        this.recognition = new SR();
        this.recognition.continuous = false;
        this.recognition.interimResults = false;
        this.recognition.lang = 'en-PH';
        this.recognition.onresult = (e) => {
          const t = e.results[0] && e.results[0][0] ? e.results[0][0].transcript : '';
          if (t) this.input = (this.input ? this.input + ' ' : '') + t.trim();
          this.listening = false;
        };
        this.recognition.onerror = () => { this.listening = false; };
        this.recognition.onend = () => { this.listening = false; };
      }
      this.ensureWelcomeMessage();
      this.bootstrapChat();
      this.$watch('open', (isOpen) => {
        if (isOpen) {
          this.ensureWelcomeMessage();
          this.scrollToBottom(80);
          this.postChatEvent('panel_open');
        } else {
          this.postChatEvent('panel_close');
        }
      });
    },
    ensureWelcomeMessage() {
      if (this.messages.length > 0) return;
      this.messages = [{
        role: 'assistant',
        text: "Hi! I'm LCRC Support. Ask about packages, registration, payments, videos, or account access.",
        actions: [
          { label: 'How much are the packages?', type: 'ask', value: 'How much are the packages?' },
          { label: 'How do I register?', type: 'ask', value: 'How do I register for LCRC eReview?' },
          { label: 'Are there free sample videos?', type: 'ask', value: 'Are there free sample videos I can watch?' },
          { label: 'How does payment work?', type: 'ask', value: 'How does payment and enrollment work?' },
          { label: 'FAQs', type: 'link', value: '#faqs' },
          { label: 'Talk to Human', type: 'handoff', value: 'handoff' }
        ],
        quick_replies: []
      }];
    },
    messageChips(msg) {
      if (!msg || msg.role === 'user') return [];
      const actions = Array.isArray(msg.actions) ? msg.actions : [];
      const replies = Array.isArray(msg.quick_replies) ? msg.quick_replies : [];
      const seen = {};
      const out = [];
      actions.concat(replies).forEach((chip) => {
        if (!chip || !chip.label) return;
        const key = String(chip.label).toLowerCase().replace(/\s+/g, ' ').trim();
        // Merge near-duplicates (e.g. packages / register wording).
        const soft = key
          .replace(/view |see |compare /g, '')
          .replace(/how (much|do i) (are the )?/, '')
          .replace(/how to /, '')
          .replace(/\?$/, '')
          .trim();
        const dedupeKey = soft.includes('package') ? 'package'
          : (soft.includes('register') ? 'register' : key);
        if (seen[dedupeKey]) return;
        seen[dedupeKey] = true;
        out.push(chip);
      });
      return out;
    },
    csatStorageKey() {
      return 'ereview_csat_done_' + (this.sessionId || 'none');
    },
    refreshCsatState() {
      this.csatDone = localStorage.getItem(this.csatStorageKey()) === '1';
    },
    async postChatEvent(eventType) {
      if (!this.sessionId) return;
      try {
        const fd = new FormData();
        fd.append('session_id', this.sessionId);
        fd.append('event_type', eventType);
        await fetch('api/chat/event', { method: 'POST', body: fd, credentials: 'same-origin' });
      } catch (e) { /* non-fatal */ }
    },
    toggleMic() {
      if (!this.recognition) return;
      if (this.listening) {
        try { this.recognition.stop(); } catch (e) {}
        this.listening = false;
        return;
      }
      this.listening = true;
      try { this.recognition.start(); } catch (e) { this.listening = false; }
    },
    mergeAssistantExtras(msg, extras) {
      if (!extras || typeof extras !== 'object') return;
      if (Array.isArray(extras.cards)) msg.cards = extras.cards;
      if (Array.isArray(extras.quick_replies)) msg.quick_replies = extras.quick_replies;
      // Skip greeting prompt copy like "Tap a quick question below..."
      const step = String(extras.next_step || '');
      if (step && !/tap a quick question/i.test(step)) {
        msg.next_step = step;
      } else {
        msg.next_step = '';
      }
    },
    attachExtrasToLastAssistant(quickActions, extras) {
      let lastAssistantIdx = -1;
      for (let i = this.messages.length - 1; i >= 0; i--) {
        if (this.messages[i] && this.messages[i].role === 'assistant') {
          lastAssistantIdx = i;
          break;
        }
      }
      if (lastAssistantIdx < 0) return;
      const msg = this.messages[lastAssistantIdx];
      if (!msg) return;
      if (extras) this.mergeAssistantExtras(msg, extras);
      if (Array.isArray(quickActions) && quickActions.length) {
        msg.actions = quickActions;
        msg.quick_replies = [];
      } else if (Array.isArray(extras && extras.actions) && extras.actions.length) {
        msg.actions = extras.actions;
        msg.quick_replies = [];
      }
    },
    async bootstrapChat() {
      try {
        const savedSession = localStorage.getItem('ereview_chat_session') || '';
        const url = savedSession
          ? `api/chat/bootstrap?session_id=${encodeURIComponent(savedSession)}`
          : 'api/chat/bootstrap';
        const res = await fetch(url, { credentials: 'same-origin' });
        const data = await res.json();
        if (data && data.ok) {
          this.sessionId = data.session_id || '';
          if (this.sessionId) {
            localStorage.setItem('ereview_chat_session', this.sessionId);
          }
          this.refreshCsatState();
          const loaded = Array.isArray(data.messages) ? data.messages : [];
          this.messages = loaded.length ? loaded : [];
          if (!this.messages.length) {
            this.ensureWelcomeMessage();
          } else {
            const hasUserTurns = this.messages.some((m) => m && m.role === 'user');
            // Greeting chips only on a fresh welcome; keep resumed agent/user history intact.
            if (!hasUserTurns) {
              this.attachExtrasToLastAssistant(data.quick_actions, data.assistant_extras);
            }
          }
          this.scrollToBottom(50);
          return;
        }
        this.ensureWelcomeMessage();
      } catch (err) {
        this.ensureWelcomeMessage();
      }
    },
    async submitCsat(rating) {
      if (!this.sessionId || this.csatDone) return;
      try {
        const fd = new FormData();
        fd.append('session_id', this.sessionId);
        fd.append('rating', String(rating));
        const res = await fetch('api/chat/csat', { method: 'POST', body: fd, credentials: 'same-origin' });
        const data = await res.json();
        if (data && data.ok) {
          this.csatDone = true;
          this.csatPrompt = false;
          localStorage.setItem(this.csatStorageKey(), '1');
        }
      } catch (e) { /* ignore */ }
    },
    async send() {
      const text = (this.input || '').trim();
      if (!text || this.typing) return;

      this.messages.push({ role: 'user', text });
      this.input = '';
      this.scrollToBottom();
      this.typing = true;

      try {
        const fd = new FormData();
        fd.append('session_id', this.sessionId || '');
        fd.append('message', text);
        if (this.plainLanguage) fd.append('plain_language', '1');
        const res = await fetch('api/chat/message', {
          method: 'POST',
          body: fd,
          credentials: 'same-origin'
        });
        const data = await res.json();
        this.typing = false;
        if (data && data.ok && data.reply) {
          if (data.session_id) {
            this.sessionId = data.session_id;
            localStorage.setItem('ereview_chat_session', this.sessionId);
            this.refreshCsatState();
          }
          const reply = {
            role: data.reply.role || 'assistant',
            text: data.reply.text || 'Thanks for your message.',
            actions: Array.isArray(data.reply.actions) ? data.reply.actions : [],
            cards: Array.isArray(data.reply.cards) ? data.reply.cards : [],
            quick_replies: Array.isArray(data.reply.quick_replies) ? data.reply.quick_replies : [],
            next_step: data.reply.next_step || '',
            show_csat: !!data.reply.show_csat
          };
          this.messages.push(reply);
          if (reply.show_csat && !this.csatDone) {
            this.csatPrompt = true;
          }
        } else {
          this.messages.push({
            role: 'assistant',
            text: 'I could not process that yet. Please try again or request live support.',
            actions: [{ label: 'Talk to Human', type: 'handoff', value: 'handoff' }]
          });
        }
      } catch (err) {
        this.typing = false;
        this.messages.push({
          role: 'assistant',
          text: 'Connection issue detected. Please retry in a moment.',
          actions: [{ label: 'Email Support', type: 'link', value: 'mailto:lcrc.mmco.elearning@gmail.com' }]
        });
      }
      this.scrollToBottom(120);
    },
    async requestHandoff() {
      const name = window.prompt('Enter your name (optional):', '') || '';
      const email = window.prompt('Enter your email (optional):', '') || '';
      const subject = window.prompt('Briefly describe your concern:', 'Need help with my concern') || '';
      try {
        const fd = new FormData();
        fd.append('session_id', this.sessionId || '');
        fd.append('name', name);
        fd.append('email', email);
        fd.append('subject', subject);
        const res = await fetch('api/chat/handoff', { method: 'POST', body: fd, credentials: 'same-origin' });
        const data = await res.json();
        if (data && data.ok) {
          this.messages.push({
            role: 'assistant',
            text: `? Ticket #${data.ticket_id} created. Our support team will reach out soon.`,
            actions: [{ label: 'Email Support', type: 'link', value: 'mailto:lcrc.mmco.elearning@gmail.com' }]
          });
        } else {
          this.messages.push({ role: 'assistant', text: 'Could not create a ticket right now. Please try again in a minute.' });
        }
      } catch (e) {
        this.messages.push({ role: 'assistant', text: 'Network issue while creating a ticket. Please retry.' });
      }
      this.scrollToBottom(100);
    },
    onAction(action) {
      if (!action || !action.type) return;
      if (action.type === 'handoff') {
        this.requestHandoff();
        return;
      }
      if (action.type === 'ask' || action.type === 'message') {
        const text = String(action.value || action.label || '').trim();
        if (!text) return;
        this.input = text;
        this.send();
        return;
      }
      if (action.type === 'link' && action.value) {
        const value = String(action.value);
        if (value.startsWith('#')) {
          const target = document.querySelector(value);
          if (target) target.scrollIntoView({ behavior: 'smooth', block: 'start' });
          this.open = false;
          return;
        }
        window.location.href = value;
      }
    },
    scrollToBottom(delay = 0) {
      this.$nextTick(() => {
        setTimeout(() => {
          const el = this.$refs.messagesEl;
          if (el) {
            el.scrollTo({ top: el.scrollHeight, behavior: 'smooth' });
          }
        }, delay);
      });
    }
  };
}
</script>

<!-- Modals (Alpine) - login only; registration is canonical at registration.php -->
<div x-data="{
  activeModal: null,
  loginFormKey: 0,
  login: {
    values: { email: '', password: '' },
    touched: { email: false, password: false },
    submit: false
  },
  open(name) {
    if (name === 'registerModal') {
      window.location.href = 'registration';
      return;
    }
    this.activeModal = name;
    document.body.classList.add('overflow-hidden');
    this.resetFormUi(name);
    if (name === 'loginModal') this.loginFormKey = Date.now();
  },
  close() { this.activeModal = null; document.body.classList.remove('overflow-hidden'); this.resetFormUi(); },
  resetFormUi(scope = null) {
    if (!scope || scope === 'loginModal') {
      this.login.submit = false;
      this.login.touched = { email: false, password: false };
    }
  },
  isEmail(v) { var s=(v||'').trim(); if(!s) return false; var i=s.indexOf('@'); if(i<=0||i>=s.length-1) return false; var d=s.slice(i+1); return d.indexOf('.')>0 && d.lastIndexOf('.')<d.length-1; },
  loginError(field) {
    const email = (this.login.values.email || '').trim();
    const password = (this.login.values.password || '');
    if (field === 'email') {
      if (!email) return 'Email address is required.';
      if (!this.isEmail(email)) return 'Enter a valid email address.';
    }
    if (field === 'password') {
      if (!password) return 'Password is required.';
    }
    return '';
  },
  showLoginError(field) {
    const msg = this.loginError(field);
    return !!msg && (this.login.submit || this.login.touched[field]);
  },
  loginSubmit(e) {
    this.login.submit = true;
    const order = ['email', 'password'];
    const firstInvalid = order.find((f) => !!this.loginError(f));
    if (firstInvalid) {
      e.preventDefault();
      this.$nextTick(() => {
        const el = this.$refs[`login_${firstInvalid}`];
        if (el && typeof el.focus === 'function') el.focus();
      });
    }
  }
}"
  @open-modal.window="open($event.detail)"
  x-cloak>
  <!-- Backdrop -->
  <div x-show="activeModal"
       x-transition:enter="transition ease-out duration-200"
       x-transition:enter-start="opacity-0"
       x-transition:enter-end="opacity-100"
       x-transition:leave="transition ease-in duration-150"
       x-transition:leave-start="opacity-100"
       x-transition:leave-end="opacity-0"
       class="fixed inset-0 z-50 bg-black/50 backdrop-blur-sm"
       @click="close()"></div>

  <!-- Login Modal (modernized) -->
  <div x-show="activeModal === 'loginModal'"
       x-transition:enter="transition ease-out duration-300"
       x-transition:enter-start="opacity-0"
       x-transition:enter-end="opacity-100"
       x-transition:leave="transition ease-in duration-200"
       class="fixed inset-0 z-50 flex items-center justify-center p-4 pointer-events-none">
    <div @click.stop
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0 scale-95"
         x-transition:enter-end="opacity-100 scale-100"
         class="bg-white/90 backdrop-blur-2xl rounded-3xl shadow-modal-xl w-full max-w-md pointer-events-auto overflow-hidden border border-white/60 ring-1 ring-black/5"
         role="dialog" aria-modal="true" aria-labelledby="login-title">
      <div class="relative px-8 pt-10 pb-6 text-center">
        <button @click="close()" class="absolute right-5 top-5 p-2.5 rounded-xl text-gray-400 hover:text-gray-800 hover:bg-gray-200/80 active:scale-95 focus:outline-none focus:ring-4 focus:ring-accent-blue/15 transition-all duration-200" aria-label="Close">
          <i class="bi bi-x-lg text-lg"></i>
        </button>

        <img src="image%20assets/lms-logo.png" alt="LCRC eReview" class="select-none mx-auto" width="280" height="96" style="height:6rem;width:auto;max-height:6rem;max-width:min(280px,85vw);object-fit:contain;display:block;" loading="eager" decoding="async">

        <h2 id="login-title" class="mt-6 text-3xl font-extrabold tracking-[0.22em] text-brand-navy-dark uppercase">Login</h2>
        <p class="mt-3 text-lg font-bold text-gray-900">Welcome back</p>
        <p class="mt-1 text-sm text-gray-600">Sign in to continue to LCRC eReview</p>
      </div>

      <div class="h-px bg-gray-200/80 mx-8"></div>

      <div class="px-8 pt-6 pb-8" :key="loginFormKey">
        <?php
        $showLoginMessage = isset($_SESSION['message']) && isset($_SESSION['open_modal']) && $_SESSION['open_modal'] === 'loginModal';
        if ($showLoginMessage):
          $successMsg = $_SESSION['message'];
          unset($_SESSION['message']);
        ?>
          <div class="mb-5 p-4 rounded-xl bg-green-50 border border-green-200/80 flex items-center gap-3 text-green-800 animate-slide-up-fade">
            <i class="bi bi-check-circle-fill text-green-500 text-lg"></i>
            <span class="font-semibold"><?php echo h($successMsg); ?></span>
          </div>
        <?php endif; ?>
        <?php
        $showLoginError = isset($_SESSION['error']) && isset($_SESSION['open_modal']) && $_SESSION['open_modal'] === 'loginModal';
        if ($showLoginError):
          $errorMsg = $_SESSION['error'];
          unset($_SESSION['error']);
        ?>
          <div class="mb-5 p-4 rounded-xl bg-red-50 border border-red-200/80 flex items-center gap-3 text-red-800 animate-slide-up-fade">
            <i class="bi bi-exclamation-triangle-fill text-red-500 text-lg"></i>
            <span class="font-semibold"><?php echo h($errorMsg); ?></span>
          </div>
        <?php endif; ?>
        <form action="login_process" method="POST" class="space-y-6" novalidate @submit="loginSubmit($event)">
          <input type="hidden" name="csrf_token" value="<?php echo h($loginModalCsrf); ?>">
          <div class="animate-slide-up-fade-1">
            <label for="login-email" class="block text-sm font-semibold text-gray-700 mb-2">Email Address</label>
            <input id="login-email" x-ref="login_email" x-model.trim="login.values.email" @blur="login.touched.email = true"
                   type="email" name="email" required placeholder="you@example.com" autocomplete="email"
                   :aria-invalid="showLoginError('email') ? 'true' : 'false'"
                   aria-describedby="login-email-error"
                   :class="showLoginError('email') ? 'border-red-400 focus:border-red-500 focus:ring-red-500/15' : ''"
                   class="w-full rounded-2xl border border-gray-300 bg-white/80 px-4 py-4 text-gray-900 placeholder-gray-400 shadow-sm hover:border-gray-400 hover:bg-white hover:shadow-md focus:border-accent-blue focus:ring-4 focus:ring-accent-blue/15 outline-none transition-all duration-200">
            <p id="login-email-error" x-show="showLoginError('email')" x-transition.opacity class="mt-2 text-xs font-semibold text-red-600" x-text="loginError('email')"></p>
          </div>
          <div class="animate-slide-up-fade-2">
            <label for="login-password" class="block text-sm font-semibold text-gray-700 mb-2">Password</label>
            <div class="relative">
              <input id="login-password" x-ref="login_password" x-model="login.values.password" @blur="login.touched.password = true"
                     :type="showLoginPass ? 'text' : 'password'" name="password" required placeholder="��������"
                     autocomplete="current-password"
                     :aria-invalid="showLoginError('password') ? 'true' : 'false'"
                     aria-describedby="login-password-error"
                     :class="showLoginError('password') ? 'border-red-400 focus:border-red-500 focus:ring-red-500/15' : ''"
                     class="w-full rounded-2xl border border-gray-300 bg-white/80 px-4 py-4 pr-12 text-gray-900 placeholder-gray-400 shadow-sm hover:border-gray-400 hover:bg-white hover:shadow-md focus:border-accent-blue focus:ring-4 focus:ring-accent-blue/15 outline-none transition-all duration-200">
              <button type="button" @click="showLoginPass = !showLoginPass" class="absolute right-4 top-1/2 -translate-y-1/2 p-1.5 rounded-lg text-gray-400 hover:text-accent-blue hover:bg-accent-blue/10 active:scale-90 focus:outline-none focus:ring-4 focus:ring-accent-blue/15 transition-all duration-200" aria-label="Toggle password visibility">
                <i class="bi text-xl" :class="showLoginPass ? 'bi-eye-slash' : 'bi-eye'"></i>
              </button>
            </div>
            <p id="login-password-error" x-show="showLoginError('password')" x-transition.opacity class="mt-2 text-xs font-semibold text-red-600" x-text="loginError('password')"></p>
            <p class="mt-2 text-xs text-gray-500">Admin login supported</p>
          </div>
          <div class="animate-slide-up-fade-3">
          <label class="inline-flex items-start gap-2.5 text-sm text-gray-700 mb-3 cursor-pointer">
            <input type="checkbox" name="remember_me" value="1" class="mt-0.5 h-4 w-4 rounded border-gray-300 text-[#1F58C3] focus:ring-[#1F58C3]/40">
            <span class="leading-5">Remember me - stay signed in for 30 days (next visit skips login)</span>
          </label>
          <button type="submit" name="login" class="w-full py-4 px-5 rounded-2xl font-semibold text-white bg-gradient-to-r from-accent-orange to-accent-orange-light hover:from-accent-orange-dark hover:to-accent-orange focus:outline-none focus:ring-4 focus:ring-accent-orange/25 transition-all duration-200 shadow-[0_14px_28px_rgba(245,158,11,0.25)] hover:shadow-[0_18px_36px_rgba(245,158,11,0.35)] hover:scale-[1.01] active:scale-[0.99] active:translate-y-[2px] active:shadow-[0_8px_20px_rgba(245,158,11,0.3)]">
            Login
          </button>
          </div>
        </form>
        <p class="text-center mt-6 text-sm text-gray-600 animate-slide-up-fade-4">No account? <a href="registration" class="text-accent-blue font-semibold hover:text-accent-blue-dark hover:underline underline-offset-2 transition-all duration-200">Create one</a></p>
      </div>
    </div>
  </div>
</div>
<?php if (isset($_SESSION['open_modal'])) { unset($_SESSION['open_modal']); } ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var section = document.querySelector('.cta-journey');
  if (section) {
    var spot = section.querySelector('.cta-journey-spot');
    if (spot) {
      section.addEventListener('mousemove', function (e) {
        var r = section.getBoundingClientRect();
        spot.style.setProperty('--spot-x', ((e.clientX - r.left) / r.width) * 100 + '%');
        spot.style.setProperty('--spot-y', ((e.clientY - r.top) / r.height) * 100 + '%');
        spot.classList.add('is-active');
      });
      section.addEventListener('mouseleave', function () {
        spot.classList.remove('is-active');
      });
    }
  }

});
</script>
</body>
</html>
