<?php
require_once __DIR__.'/../services/PopupCanvasService.php';
require_once dirname(__DIR__,2).'/shared/app-paths.php';   // waizSiteUrlBase() for the shared renderer's files
$popupApps=PopupCanvasService::all();
/* Line icons (same set as the rest of the Announcements workspace). The ids
   and data-* attributes are what popup-canvas.js binds to. */
$pcI=static fn(string $p):string=>'<svg class="cm-i" viewBox="0 0 24 24" aria-hidden="true">'.$p.'</svg>';
$pc=[
 'text'=>$pcI('<path d="M5 6.5V5h14v1.5M12 5v14M9 19h6"/>'),
 'media'=>$pcI('<rect x="3.5" y="4.5" width="17" height="15" rx="2.5"/><circle cx="9" cy="10" r="1.8"/><path d="M20.5 16l-5-5-8.5 8.5"/>'),
 'button'=>$pcI('<rect x="3" y="7" width="18" height="10" rx="5"/><path d="M9 12h6"/>'),
 'card'=>$pcI('<rect x="3.5" y="5" width="17" height="14" rx="2.5"/><path d="M7 9.5h5M7 13h10M7 16h7"/>'),
 'mobile'=>$pcI('<rect x="7" y="2.5" width="10" height="19" rx="2.5"/><path d="M11 18.5h2"/>'),
 'desktop'=>$pcI('<rect x="2.5" y="4" width="19" height="12.5" rx="2"/><path d="M8.5 20h7M12 16.5V20"/>'),
 'eye'=>$pcI('<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>'),
 'save'=>$pcI('<path d="M5 12.5l4.5 4.5L19 7.5"/>'),
 'undo'=>$pcI('<path d="M9 14 4 9l5-5"/><path d="M4 9h10a6 6 0 0 1 0 12h-3"/>'),
 'redo'=>$pcI('<path d="m15 14 5-5-5-5"/><path d="M20 9H10a6 6 0 0 0 0 12h3"/>'),
 'copy'=>$pcI('<rect x="8.5" y="8.5" width="12" height="12" rx="2.5"/><path d="M15.5 8.5V6A2.5 2.5 0 0 0 13 3.5H6A2.5 2.5 0 0 0 3.5 6v7A2.5 2.5 0 0 0 6 15.5h2.5"/>'),
 'screens'=>$pcI('<rect x="2.5" y="5" width="12" height="9" rx="1.5"/><rect x="15.5" y="8" width="6" height="11" rx="1.5"/>'),
 'trash'=>$pcI('<path d="M4 7h16M9.5 7V4.8h5V7M6.5 7l1 13h9l1-13"/><path d="M10.5 11v5.5M13.5 11v5.5"/>'),
 'clear'=>$pcI('<path d="M14 4l6 6"/><path d="M11.5 6.5l6 6-5 5.5H6.5L4 15.5z"/>'),
 'up'=>$pcI('<path d="M6 15l6-6 6 6"/>'),'down'=>$pcI('<path d="M6 9l6 6 6-6"/>'),
 'play'=>$pcI('<path d="M8 5.5v13l10.5-6.5z"/>'),
 'sparkle'=>$pcI('<path d="M12 3.5l1.9 5.1 5.1 1.9-5.1 1.9L12 17.5l-1.9-5.1L5 10.5l5.1-1.9z"/><path d="M18.5 15.5l.8 2.2 2.2.8-2.2.8-.8 2.2-.8-2.2-2.2-.8 2.2-.8z"/>'),
];
$root=dirname(__DIR__,2);
?>
<?php require dirname(__DIR__).'/partials/announcement-tabs.php'; ?>
<link rel="stylesheet" href="<?= dashEscape(waizSiteUrlBase()) ?>/shared/popup-studio.css?v=<?= (int) @filemtime($root.'/shared/popup-studio.css') ?>">
<link rel="stylesheet" href="assets/css/popup-studio.css?v=<?= (int) filemtime(__DIR__.'/../assets/css/popup-studio.css') ?>">
<div class="popup-studio">
<div class="canvas-page-head cm-canvas-head"><div><span class="hero-kicker">POPUP STUDIO</span><h2>Popup canvas</h2><p>Design the popup each app shows after its loading screen — premium buttons with effects and 3D, entrance and exit animations, modal effects and a burst on open. Preview plays it exactly as members see it.</p></div><div class="canvas-save-state" role="status" aria-live="polite"><i></i><span id="canvasStatus">Ready</span></div></div>
<section class="canvas-commandbar">
 <div class="canvas-apps" role="tablist" aria-label="Popup application"><button class="active" role="tab" aria-selected="true" data-canvas-app="waizearn"><img src="../learnify/images/learnify-logo-256.png" alt="">Learnify</button><button role="tab" aria-selected="false" data-canvas-app="hearnify"><img src="../hearnify/images/hearnify-logo.ico" alt="">Hearnify</button><button role="tab" aria-selected="false" data-canvas-app="paldearn"><img src="../paldearn/assets/fallback/logo.svg?v=20261020" alt="">Pald Earn</button></div>
 <label class="canvas-enabled"><input id="canvasEnabled" type="checkbox"><span></span><b>Show popup</b></label>
 <input aria-label="Internal campaign title" class="canvas-title" id="canvasTitle" maxlength="160" placeholder="Internal campaign title">
 <div class="canvas-devices"><button class="active" data-canvas-device="mobile" title="Mobile · 9:16"><?=$pc['mobile']?>Mobile</button><button data-canvas-device="desktop" title="Desktop · 16:9"><?=$pc['desktop']?>Desktop</button></div>
 <div class="canvas-primary-actions"><button class="cm-btn ghost" id="canvasPreview" title="Play the popup exactly as members see it"><?=$pc['eye']?><span>Preview</span></button><button class="cm-btn primary" id="canvasSave"><?=$pc['save']?><span>Save</span></button></div>
</section>
<section class="canvas-toolbar" aria-label="Canvas tools"><div><button data-add-element="text" title="Add text"><?=$pc['text']?>Text</button><button data-add-element="media" title="Add an image or video"><?=$pc['media']?>Media</button><button data-add-element="button" title="Add a button"><?=$pc['button']?>Button</button><button data-add-element="card" title="Add a card"><?=$pc['card']?>Card</button><span></span><small>Collage</small><?php foreach([1,2,3,4] as $count):?><button class="round" data-add-collage="<?=$count?>" title="<?=$count?>-image collage"><?=$count?></button><?php endforeach?><span></span><button id="canvasPlay" class="ps-play" title="Play the layers' entrance animations on the canvas"><?=$pc['play']?>Play</button><button id="canvasPopupFx" class="ps-popfx" title="Popup look, animations and effects"><?=$pc['sparkle']?>Popup effects</button></div><nav><select id="canvasTemplate" title="Start from a layout"><option value="">Templates</option><optgroup label="Classic"><option value="spotlight">Spotlight</option><option value="update">Product update</option><option value="promo">Media promo</option></optgroup><optgroup label="Premium"><option value="neon">Neon night</option><option value="reward">3D reward</option><option value="glass">Glass launch</option></optgroup></select><button id="canvasCopyLayout" title="Copy this layout to the other screen"><?=$pc['screens']?><span class="cm-hide-sm">Copy screen</span></button><button id="canvasUndo" title="Undo (Ctrl+Z)" aria-label="Undo"><?=$pc['undo']?></button><button id="canvasRedo" title="Redo" aria-label="Redo"><?=$pc['redo']?></button><button id="canvasDuplicate" title="Duplicate selected" aria-label="Duplicate"><?=$pc['copy']?></button><button id="canvasDelete" class="danger-text" title="Delete selected" aria-label="Delete"><?=$pc['trash']?></button><button id="canvasClear" class="danger-text" title="Clear this screen" aria-label="Clear"><?=$pc['clear']?></button></nav><input id="canvasFile" type="file" accept="image/*,video/*" multiple hidden></section>
<div class="canvas-workspace">
 <section class="canvas-stage-wrap"><header class="studio-stage-head"><div><b id="canvasScreenName">Learnify · Mobile</b><small>Drag elements or use the inspector for precise placement</small></div><label class="studio-snap"><input id="canvasSnap" type="checkbox" checked>Snap guides</label></header><div class="canvas-stage-grid"><div class="popup-design-canvas mobile" id="popupDesignCanvas" tabindex="0" role="application" aria-label="Popup design canvas"></div></div><footer><span>Drag to move</span><span>Corner to resize</span><span>Shift: constrain · Alt: free move</span><b id="canvasDimensions">Mobile · 9:16</b></footer></section>
 <aside class="canvas-inspector"><div class="ps-tabs" role="tablist" aria-label="Inspector"><button role="tab" data-insp-tab="layer" aria-selected="true">Layer</button><button role="tab" data-insp-tab="popup" aria-selected="false"><?=$pc['sparkle']?>Popup</button></div><header><div><small id="inspectorKicker">INSPECTOR</small><h3 id="inspectorTitle">Nothing selected</h3></div><div><button id="canvasLayerDown" title="Send backward" aria-label="Send backward"><?=$pc['down']?></button><button id="canvasLayerUp" title="Bring forward" aria-label="Bring forward"><?=$pc['up']?></button></div></header><div class="studio-align" aria-label="Align selected element"><button data-align="left" title="Align left">Left</button><button data-align="center" title="Center horizontally">Center</button><button data-align="right" title="Align right">Right</button><button data-align="top" title="Align top">Top</button><button data-align="middle" title="Center vertically">Middle</button><button data-align="bottom" title="Align bottom">Bottom</button></div><div id="canvasProperties" class="canvas-properties"><div class="canvas-empty-inspector"><span>＋</span><p>Add an element or select one on the canvas.</p></div></div><section class="canvas-layers"><div><small>LAYERS</small><b id="canvasLayerCount">0</b></div><div id="canvasLayerList"></div></section></aside>
</div>
<script src="<?= dashEscape(waizSiteUrlBase()) ?>/shared/announcement-media.js?v=<?= (int) filemtime($root.'/shared/announcement-media.js') ?>"></script>
<script src="<?= dashEscape(waizSiteUrlBase()) ?>/shared/popup-studio.js?v=<?= (int) @filemtime($root.'/shared/popup-studio.js') ?>"></script>
<script>window.POPUP_CANVAS=<?=json_encode(['csrf'=>dashCsrfToken(),'apps'=>$popupApps,'base'=>waizSiteUrlBase()],JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_HEX_TAG)?>;</script><script src="assets/js/popup-canvas.js?v=<?=urlencode((string)@filemtime(__DIR__.'/../assets/js/popup-canvas.js'))?>"></script>

</div>
