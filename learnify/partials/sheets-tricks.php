<?php
/**
 * Tricks & Boost Points — the list, and the post a card opens.
 *
 * THE BUG THIS FIXES: tapping a trick card opened nothing. The list rendered,
 * but there was no second sheet for it to open, so the whole feature dead-ended
 * on its first tap.
 *
 * The dashboard (Engagement -> Tricks & Boost Points) writes two shapes, and
 * both are handled here because a card that silently does the wrong one is the
 * same dead end wearing a different hat:
 *
 *   card_mode "post"  blocks[] rendered top to bottom, like a post. Block types
 *                     are exactly those waizSanitizeTricksBlocks() will emit:
 *                       heading  {text}                    (<=160 chars)
 *                       text     {text}                    (<=4000)
 *                       image    {src}
 *                       video    {src, autoplay, loop, controls}
 *                       button   {text, href}
 *                     Anything else is dropped server-side, so the renderer
 *                     only has to know these five.
 *
 *   card_mode "link"  no post at all — link_url opens directly on tap.
 *
 * Server contract: tricks_list -> {ok, tricks[]} where each row is
 * {id, title, short_desc, blocks[], card_mode, link_url, stamp}. `stamp` moves
 * whenever an admin edits the trick, which is what lets the client red-dot a
 * card that is new OR changed rather than only a new one.
 */
declare(strict_types=1);
?>

<section class="sheet" id="sheetTricks" role="dialog" aria-modal="true"
         aria-label="<?= nlTe('tr.title', 'Tricks & Boost Points') ?>" data-screen-load="tricks_list">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="<?= nlTe('ui.back', 'Back') ?>">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title"><?= nlTe('tr.title', 'Tricks & Boost Points') ?></span>
  </header>
  <div class="sheet-body">
    <div data-tr-list>
      <div class="card" style="text-align:center;color:var(--muted)"><?= nlTe('ui.loading', 'Loading…') ?></div>
    </div>
  </div>
</section>

<!-- The post. Stacks over the list, so Back returns to the cards. -->
<section class="sheet" id="sheetTrick" role="dialog" aria-modal="true" aria-label="Trick">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="<?= nlTe('ui.back', 'Back') ?>">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title" data-tr-title>Trick</span>
  </header>
  <div class="sheet-body" data-tr-post></div>
</section>
