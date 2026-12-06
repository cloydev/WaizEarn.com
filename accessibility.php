<?php
/**
 * Waiz Earn — Accessibility statement.
 *
 * Says "we aim to conform", never "we are compliant". The known-gaps section is
 * the honest part: a statement that lists nothing outstanding is one nobody
 * tested. Rewritten 2026-11-04 for the Crystal Odyssey site.
 */
require __DIR__ . '/includes/waiz/ui.php';

$sections = ['s1' => 'Our goal', 's2' => 'What is built in', 's3' => 'Settings you can change', 's4' => 'How it was checked', 's5' => 'Known gaps', 's6' => 'Tell us about a problem'];
waizLegalOpen('accessibility.php', 'Accessibility', '4 November 2026',
    'We want Waiz Earn to be usable by everyone, including people using a screen reader, a keyboard alone, larger text, high contrast or reduced motion.',
    ['iso' => '2026-11-04']);
?>
<div class="container page-body">
  <div class="doc">
    <?php waizDocToc($sections); ?>
    <div class="doc-main">

<section class="doc-sec" id="s1"><?= waizSecHead(1, $sections['s1']) ?>
  <p>This website aims to conform to <strong>WCAG 2.2 Level AA</strong>. We say "aims to" deliberately: we have built and checked against that standard, but we hold no certification and would rather tell you what we have checked than claim one.</p>
</section>

<section class="doc-sec" id="s2"><?= waizSecHead(2, $sections['s2']) ?>
  <ul>
    <li><strong>Keyboard operation.</strong> Every control works with Tab, Shift+Tab, Enter, Space and Escape. In the app chooser, the arrow keys, Home and End change the app while focus is inside it.</li>
    <li><strong>Visible focus.</strong> A two-tone focus ring, independent of the decorative glow, is shown wherever keyboard focus is. The sticky header is kept out of the way of focused content.</li>
    <li><strong>Skip link and landmarks.</strong> The first Tab stop jumps to the main content. Pages have header, navigation, main and footer regions, one main heading and ordered subheadings.</li>
    <li><strong>A pausable chooser.</strong> The app chooser rotates only when motion is allowed and nobody is interacting. It has a visible Play/Pause control, stops when you hover, focus or choose an app, and waits for you to press Play again. Apps you choose yourself are announced; automatic changes are not.</li>
    <li><strong>Real dialogs.</strong> The menu and Preferences use the browser's dialog element: focus moves inside, Escape closes, and focus returns to the button that opened them.</li>
    <li><strong>Labelled controls and images.</strong> Icon-only buttons have names. App marks beside the app's printed name are hidden from screen readers so names are not read twice; decorative art and effects are hidden entirely.</li>
    <li><strong>Touch targets</strong> of at least 44 by 44 pixels, and zoom is never blocked.</li>
    <li><strong>Works without JavaScript.</strong> Navigation, policies and every official app link are in the page itself; scripts only add motion and conveniences.</li>
  </ul>
</section>

<section class="doc-sec" id="s3"><?= waizSecHead(3, $sections['s3']) ?>
  <p>Open <strong>Preferences</strong> from the header or the footer to adjust:</p>
  <ul>
    <li><strong>Theme</strong> — follow your system, dark or light.</li>
    <li><strong>Text size</strong> — default, large or larger. Layouts reflow rather than shrink text.</li>
    <li><strong>High contrast</strong> — solid surfaces, full-strength text and no decorative glow.</li>
    <li><strong>Reduce motion</strong> — turns off animation even if your system has no preference set.</li>
    <li><strong>Underline links</strong> — so links do not rely on colour alone.</li>
    <li><strong>Effects</strong> — full, reduced or off for the moving light, water and particles.</li>
    <li><strong>Sound</strong> — off by default; when on, a short soft tone plays only when you choose an app yourself.</li>
  </ul>
  <p>These are stored in your browser only and are listed on the <a href="cookies">Cookie and Storage Policy</a>. Your device's own reduced-motion setting always wins over the effects setting.</p>
</section>

<section class="doc-sec" id="s4"><?= waizSecHead(4, $sections['s4']) ?>
  <p>Checked on the redesigned pages in November 2026 with a desktop browser and its device emulation:</p>
  <ul>
    <li>Layouts from 320 to 2560 pixels wide, short landscape screens, 200% text size and reflow at 320 pixels — no clipped content or sideways page scrolling (data tables scroll inside their own labelled region on small screens, or become stacked blocks).</li>
    <li>Keyboard-only use of the chooser, menu, preferences, footer and forms, with focus return after dialogs.</li>
    <li>Colour contrast of text over the artwork in the dark, light and high-contrast themes.</li>
    <li>Reduced motion, effects off, and pages with JavaScript turned off.</li>
  </ul>
</section>

<section class="doc-sec" id="s5"><?= waizSecHead(5, $sections['s5']) ?>
  <ul>
    <li><strong>The apps are a separate matter.</strong> This statement covers this website. Learnify, Hearnify and Pald Earn run inside Telegram and have not had the same accessibility review.</li>
    <li><strong>Translations are partial.</strong> The navigation, the homepage and the labels on app pages are translated for the languages in the selector. App descriptions, the help answers beyond the main questions and the long policy pages are in English only.</li>
    <li><strong>Screen reader testing is partial.</strong> We checked names, roles and announcements through the browser's accessibility tree and keyboard use. Testing with a full range of screen readers and versions is not complete.</li>
    <li><strong>The Learnify mark is small.</strong> The supplied Learnify logo file is 179 pixels wide, so on high-density screens it can look slightly soft in the largest card.</li>
    <li><strong>Third-party content.</strong> Telegram, payment providers and Google sign-in (used only on Account tools) have their own accessibility.</li>
  </ul>
</section>

<section class="doc-sec" id="s6"><?= waizSecHead(6, $sections['s6']) ?>
  <p>If something here is difficult or impossible for you to use, we want to know — a specific report is far more useful than a general standard. Message the <a href="https://t.me/waizearn" target="_blank" rel="noopener">official Telegram channel</a>, email <a href="mailto:contact@waizearn.com">contact@waizearn.com</a>, or use the support link in any app. If you can, include the page, what you were trying to do, and what you use to browse. We will reply and tell you what we are going to do about it.</p>
</section>

    </div>
  </div>
</div>
<?php waizPageClose();
