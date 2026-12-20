<?php
require_once dirname(__DIR__, 2) . '/services/WaizEngagementService.php';
try { $engagement = WaizEngagementService::snapshot(); $posts = $engagement['posts']; $pageError = ''; }
catch (Throwable $e) { error_log('Notification posts page: ' . $e->getMessage()); $posts = []; $pageError = 'Notification posts are temporarily unavailable.'; }
$activeCount = count(array_filter($posts, static fn(array $post): bool => !empty($post['active'])));
?>
<div class="engagement-head"><div><span class="hero-kicker">LEARNIFY · MINI APP</span><h2>Notification Posts</h2><p>Bell cards and unread-dot publishing.</p></div><button class="button primary" type="button" data-modal-open="notificationPostModal">New post</button></div>
<?php if ($pageError): ?><div class="notice danger"><?=dashEscape($pageError)?></div><?php endif; ?>
<section class="engagement-stats"><article><small>Total posts</small><strong><?=number_format(count($posts))?></strong></article><article><small>Visible in app</small><strong><?=number_format($activeCount)?></strong></article><article><small>Hidden</small><strong><?=number_format(count($posts) - $activeCount)?></strong></article></section>
<section class="notification-grid" id="notificationPostGrid">
<?php foreach ($posts as $post): ?>
 <article class="notification-admin-card <?=$post['active'] ? '' : 'is-hidden-post'?>" data-post-id="<?=$post['id']?>">
  <div class="notification-media"><img src="<?=dashEscape($post['image_url'])?>" alt="" loading="lazy"><span class="status <?=$post['active'] ? 'sent' : 'cancelled'?>"><?=$post['active'] ? 'LIVE' : 'HIDDEN'?></span></div>
  <div class="notification-copy"><small><?=dashEscape(date('M j, Y · g:i A', strtotime($post['created_at'])))?></small><h3><?=dashEscape($post['title'])?></h3><p><?=dashEscape($post['description'] ?: 'No description')?></p></div>
  <footer><button class="button ghost" data-post-edit='<?=dashEscape(json_encode($post, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))?>'>Edit</button><button class="button ghost" data-post-toggle="<?=$post['active'] ? '0' : '1'?>"><?=$post['active'] ? 'Hide' : 'Show'?></button><button class="button danger-button" data-post-delete>Delete</button></footer>
 </article>
<?php endforeach; ?>
<?php if (!$posts): ?><div class="notification-empty"><span>＋</span><h3>No notification posts</h3><p>Publish the first bell card for Learnify.</p><button class="button primary" type="button" data-modal-open="notificationPostModal">Create post</button></div><?php endif; ?>
</section>

<div class="dash-modal engagement-modal" id="notificationPostModal" aria-hidden="true"><div class="modal-backdrop" data-modal-close></div><section class="modal-dialog"><header><div><span>LEARNIFY BELL CARD</span><h3 id="notificationModalTitle">New notification post</h3></div><button class="icon-button" type="button" data-modal-close>×</button></header><form id="notificationPostForm" enctype="multipart/form-data"><input type="hidden" name="id"><label>Title<input name="title" maxlength="120" required placeholder="New payout batch sent"></label><label>Description<textarea name="description" maxlength="2000" placeholder="Short supporting message"></textarea></label><label>Responsive image <span id="notificationImageHint">Required for a new post</span><input name="image" type="file" accept="image/jpeg,image/png,image/webp,image/gif"></label><label class="engagement-check"><input name="active" type="checkbox" value="1" checked><span><b>Publish immediately</b><small>Visible inside the Learnify bell modal</small></span></label><div class="form-message"></div><footer><button class="button ghost" type="button" data-modal-close>Cancel</button><button class="button primary" type="submit">Publish post</button></footer></form></section></div>
<script>window.WAIZ_ENGAGEMENT=<?=json_encode(['csrf' => dashCsrfToken(), 'mode' => 'notifications'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)?>;</script>
<script src="assets/js/waiz-engagement.js?v=<?=urlencode((string) @filemtime(dirname(__DIR__, 2) . '/assets/js/waiz-engagement.js'))?>"></script>
