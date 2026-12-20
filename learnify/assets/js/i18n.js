/* The shared translator handles complete phrases and dynamic app UI. */
(() => {
  'use strict';
  const boot = window.NL_BOOT || {};
  const ui = window.WaizI18n?.create({dictionary:boot.ui || {}, skip:'#pfName,.pf-name,.user-name,.friend-name,.rv-question,[data-nl-lang] b,#learnify-richads-banner',
    locale:{code:boot.language_code || document.documentElement.lang,rtl:false}});
  window.nlTx = ui ? ui.tx : s => s;
  window.nlI18nApply = ui ? ui.apply : s => s;
  // Help language (2026-11-12): with an English interface, instructions and "How it works" read in the language of
  // the player's country (boot.help, shared/help-language.php). Only these blocks are translated; the rest stays English.
  const help = boot.help && boot.help.ui;
  if (help && window.WaizI18n) {
    window.nlHelp = window.WaizI18n.create({dictionary: help, skip: '#pfName,.pf-name,.user-name,.friend-name',
      scope: '[data-help],.lgt-card header b,.lgt-t,.lgt-s,.wc2-p,.wc2-note,.wc2-row small'});
    document.documentElement.dataset.helpLang = boot.help.code || '';
    // The local flag at the start of each instruction card's title (2026-11-26).
    if (boot.help.flag) { document.documentElement.dataset.helpFlag = boot.help.flag; document.documentElement.style.setProperty('--help-flag', JSON.stringify(boot.help.flag)); }
  }
  const confirm = window.confirm.bind(window), alert = window.alert.bind(window);
  window.confirm = message => confirm(window.nlTx(String(message)));
  window.alert = message => alert(window.nlTx(String(message)));
})();
