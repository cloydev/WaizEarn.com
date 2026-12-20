<?php
require_once dirname(__DIR__, 2) . '/services/WaizEngagementService.php';
try { $engagement = WaizEngagementService::snapshot(); $hero = $engagement['hero']; $pageError = ''; }
catch (Throwable $e) { error_log('Object designer page: ' . $e->getMessage()); $hero = waizHeroObjectDefaults(); $pageError = 'The current object design could not be loaded.'; }
$shapeLabels = ['icosahedron'=>'Crystal','diamond'=>'Diamond','cube'=>'Cube','sphere'=>'Sphere','dodecahedron'=>'Gem','torus_knot'=>'Infinity Knot'];
?>
<div class="engagement-head"><div><span class="hero-kicker">LEARNIFY · HOME</span><h2>Object Designer</h2><p>Live appearance and homepage availability.</p></div><span class="badge safe">WAIZ ONLY</span></div>
<?php if ($pageError): ?><div class="notice danger"><?=dashEscape($pageError)?></div><?php endif; ?>
<div class="object-designer-layout">
 <section class="object-preview-panel"><header><span>LIVE PREVIEW</span><b id="objectPreviewStatus"><?=!empty($hero['enabled']) ? 'Visible' : 'Hidden'?></b></header><div class="object-preview" id="objectPreview"><div class="object-particles" aria-hidden="true"><?php for ($i=0;$i<12;$i++): ?><i></i><?php endfor; ?></div><div class="object-orbit"></div><div class="object-wire"></div><div class="object-core"><img src="../learnify/images/learnify-logo-256.png" alt="Waiz"></div></div><footer>Preview approximates the live WebGL object. Saved settings remain server-authoritative.</footer></section>
 <form class="object-control-panel" id="heroObjectForm">
  <label class="object-master"><input type="checkbox" name="enabled" value="1" <?=!empty($hero['enabled'])?'checked':''?>><span></span><b>Show on Learnify home</b></label>
  <fieldset><legend>Geometry</legend><label>Shape<select name="shape"><?php foreach ($shapeLabels as $value=>$label): ?><option value="<?=$value?>" <?=$hero['shape']===$value?'selected':''?>><?=$label?></option><?php endforeach; ?></select></label></fieldset>
  <fieldset><legend>Palette</legend><div class="object-color-grid"><label><input type="color" name="color_core" value="<?=dashEscape($hero['color_core'])?>"><span>Core</span><code><?=dashEscape($hero['color_core'])?></code></label><label><input type="color" name="color_accent" value="<?=dashEscape($hero['color_accent'])?>"><span>Wire + orbit</span><code><?=dashEscape($hero['color_accent'])?></code></label><label><input type="color" name="color_particles" value="<?=dashEscape($hero['color_particles'])?>"><span>Particles</span><code><?=dashEscape($hero['color_particles'])?></code></label></div></fieldset>
  <fieldset><legend>Effects</legend><div class="object-effect-grid"><?php foreach (['wireframe'=>'Wireframe shell','ring'=>'Orbit ring','particles'=>'Particles','logo'=>'Center logo'] as $key=>$label): ?><label><input type="checkbox" name="<?=$key?>" value="1" <?=!empty($hero[$key])?'checked':''?>><span></span><b><?=$label?></b></label><?php endforeach; ?></div></fieldset>
  <div class="form-message"></div><button class="button primary object-save">Save and publish</button>
 </form>
</div>
<script>window.WAIZ_ENGAGEMENT=<?=json_encode(['csrf' => dashCsrfToken(), 'mode' => 'object', 'hero' => $hero], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)?>;</script>
<script src="assets/js/waiz-engagement.js?v=<?=urlencode((string) @filemtime(dirname(__DIR__, 2) . '/assets/js/waiz-engagement.js'))?>"></script>
