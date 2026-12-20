<?php
/*
 * Waiz Cosmos — global animated background (drop-in include for every page).
 * Pure markup; styles in assets/css/cosmos.css, motion in assets/js/cosmos.js.
 * pointer-events:none on the whole layer so it never blocks UI taps.
 *
 * Usage (once per page, right after <body>):
 *   <?php include __DIR__ . '/includes/background.php'; ?>
 * and in <head>:  <link rel="stylesheet" href="assets/css/cosmos.css">
 * and before </body>:  <script src="assets/js/cosmos.js" defer></script>
 */
?>
<div class="cosmos" aria-hidden="true">
    <div class="cosmos-grad"></div>
    <canvas class="cosmos-canvas" id="cosmosCanvas"></canvas>
    <div class="cosmos-orbs">
        <span class="cosmos-orb o1"></span>
        <span class="cosmos-orb o2"></span>
        <span class="cosmos-orb o3"></span>
    </div>
    <div class="cosmos-atmos"></div>
</div>
