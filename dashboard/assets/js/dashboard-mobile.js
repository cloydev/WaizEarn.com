/* Waiz Company dashboard — phone tables (2026-11-06).
 *
 * At 760px and below, a data table is shown as a stack of cards (mobile.css,
 * table.m-cards). For that to read well every cell carries its column's name,
 * which this script copies from the header row into data-label. Tables the
 * pages re-render later (search, paging, polling) are labelled again as they
 * change. Nothing happens on a wider screen.
 *
 * Skipped: tables with fewer than three columns or no header row, the redeem
 * queue and "Needs attention" (they have their own phone layouts), bounded
 * scroll boxes, and any table marked data-m-keep.
 */
(function () {
  'use strict';
  if (!window.matchMedia || !window.MutationObserver) return;
  var mq = window.matchMedia('(max-width: 760px)');
  var SKIP = 'table.rc-table, table.gp-tbl, table[data-m-keep], .gm-bounded table, .gm-apps-table';

  function text(cell) {
    return String(cell.textContent || '').replace(/\s+/g, ' ').trim();
  }

  function label(table) {
    if (table.matches(SKIP)) return;
    var head = table.tHead && table.tHead.rows[0];
    if (!head || head.cells.length < 3) return;
    // A page that already lays its table out for phones (rows no longer
    // table-rows, or the table itself restyled) keeps its own design.
    if (!table.classList.contains('m-cards')) {
      var first = table.tBodies[0] && table.tBodies[0].rows[0];
      if (getComputedStyle(table).display !== 'table'
          || (first && getComputedStyle(first).display !== 'table-row')) {
        table.setAttribute('data-m-keep', 'own-layout');
        return;
      }
    }
    var names = [];
    for (var h = 0; h < head.cells.length; h++) {
      var span = head.cells[h].colSpan || 1;
      for (var k = 0; k < span; k++) names.push(text(head.cells[h]));
    }
    if (!table.classList.contains('m-cards')) table.classList.add('m-cards');
    for (var b = 0; b < table.tBodies.length; b++) {
      var rows = table.tBodies[b].rows;
      for (var r = 0; r < rows.length; r++) {
        var col = 0, cells = rows[r].cells;
        for (var c = 0; c < cells.length; c++) {
          var cell = cells[c], width = cell.colSpan || 1;
          if (width > 1) {
            if (!cell.hasAttribute('data-m-full')) cell.setAttribute('data-m-full', '1');
          } else if (!cell.hasAttribute('data-label') && names[col]) {
            cell.setAttribute('data-label', names[col]);
          }
          col += width;
        }
      }
    }
  }

  function scan() {
    var tables = document.querySelectorAll('.module table, .modal-dialog table');
    for (var i = 0; i < tables.length; i++) label(tables[i]);
  }

  var queued = false, observer = null;
  function schedule() {
    if (queued) return;
    queued = true;
    window.requestAnimationFrame(function () { queued = false; if (mq.matches) scan(); });
  }

  function apply() {
    if (mq.matches) {
      scan();
      if (!observer) {
        observer = new MutationObserver(schedule);
        observer.observe(document.body, { childList: true, subtree: true });
      }
    } else if (observer) {
      observer.disconnect();
      observer = null;
    }
  }

  if (mq.addEventListener) mq.addEventListener('change', apply); else if (mq.addListener) mq.addListener(apply);
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', apply); else apply();
})();
