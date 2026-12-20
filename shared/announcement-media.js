/* Inline popup video playback, shared by the editor and both supported apps. */
(() => {
  'use strict';
  if (window.WaizAnnouncementMedia) return;
  const controllers = new WeakMap();
  function styles() {
    if (document.getElementById('waiz-ann-media-style')) return;
    const style = document.createElement('style'); style.id = 'waiz-ann-media-style';
    style.textContent = '.waiz-ann-media-action{position:absolute;inset:8px 8px auto;z-index:1000;display:flex;justify-content:center;pointer-events:none}.waiz-ann-media-action button{all:initial;box-sizing:border-box;display:flex;align-items:center;justify-content:center;gap:8px;min-height:42px;max-width:100%;padding:10px 16px;border:1px solid #ffffff70;border-radius:12px;background:#101827f5;color:#fff;font:700 13px/1.4 system-ui;box-shadow:0 4px 16px #0006;cursor:pointer;pointer-events:auto;text-align:center}.waiz-ann-media-action button:focus-visible{outline:3px solid #67e8f9;outline-offset:2px}.waiz-ann-media-action button:disabled{opacity:.8}.waiz-ann-media-wrap{position:relative;width:100%;background:#000;border-radius:12px;overflow:hidden}.waiz-ann-media-wrap video{display:block;width:100%;max-height:60dvh;object-fit:contain}.waiz-ann-media-error{color:#fff;background:#101827;padding:12px;border-radius:8px;font:13px/1.5 system-ui;text-align:center}';
    document.head.append(style);
  }
  function attach(video, options = {}) {
    const source = video.getAttribute('src');
    controllers.get(video)?.dispose();
    if (source) video.setAttribute('src', source);
    styles();
    const root = options.root || video.parentElement;
    const autoplay = !!options.autoplay, sound = !options.muted;
    let disposed = false, generation = 0, action = null, button = null, wanted = '';
    video.playsInline = true; video.setAttribute('playsinline', ''); video.setAttribute('webkit-playsinline', '');
    video.preload = 'metadata'; video.loop = !!options.loop; video.controls = !!options.controls;
    // Explicit play() handles rejection; autoplay attributes can race the recovery.
    video.autoplay = false; video.defaultMuted = !!options.muted; video.muted = !!options.muted; video.volume = 1;
    function hide() { action?.remove(); action = button = null; wanted = ''; }
    function show(kind) {
      if (disposed || !root?.isConnected) return;
      wanted = kind;
      if (!action) {
        action = document.createElement('div'); action.className = 'waiz-ann-media-action';
        button = document.createElement('button'); button.type = 'button'; action.append(button); root.append(action);
        button.onclick = event => {
          event.preventDefault(); event.stopPropagation();
          const token = ++generation;
          video.muted = !sound; video.volume = 1; button.disabled = true;
          // Call directly in the trusted click to retain the browser's audio activation.
          let attempt; try { attempt = video.play(); } catch (error) { attempt = Promise.reject(error); }
          Promise.resolve(attempt).then(() => {
            if (disposed || token !== generation) return;
            if (video.paused || (sound && video.muted)) { if(button)button.disabled = false; show('play'); } else hide();
          }, () => { if (!disposed && token === generation) { if(button)button.disabled = false; show('play'); } });
        };
      }
      button.textContent = kind === 'sound' ? '🔊 Enable sound' : '▶ Play video' + (sound ? ' with sound' : '');
      button.setAttribute('aria-label', button.textContent);
    }
    async function start() {
      if (disposed || !video.isConnected) return;
      if (!autoplay) { if(!video.controls)show('play'); return; }
      const token = ++generation;
      video.muted = !sound;
      try {
        await video.play();
        if (disposed || token !== generation) return;
        if (video.paused) show('play'); else if (sound && video.muted) show('sound'); else hide();
      } catch (error) {
        if (disposed || token !== generation || error?.name === 'AbortError') return;
        if (error?.name !== 'NotAllowedError') { show('play'); return; }
        // Sound requires a gesture on some WebViews. Keep the picture moving.
        video.muted = true;
        try { await video.play(); if (!disposed && token === generation) { if(video.paused)show('play');else if(sound)show('sound');else hide(); } }
        catch (_) { if (!disposed && token === generation) show('play'); }
      }
    }
    const onPlay = () => { if (wanted === 'play' && !video.paused) { if (sound && video.muted) show('sound'); else hide(); } };
    const onVolume = () => { if (wanted === 'sound' && !video.muted && video.volume > 0) hide(); };
    const onError = () => {
      hide();
      if (!disposed && root?.isConnected && !root.querySelector('.waiz-ann-media-error')) {
        const note = document.createElement('div'); note.className = 'waiz-ann-media-error'; note.setAttribute('role', 'status');
        note.textContent = 'This video could not load. Please try again later.'; root.append(note);
      }
    };
    video.addEventListener('playing', onPlay); video.addEventListener('volumechange', onVolume); video.addEventListener('error', onError);
    if (!autoplay && !video.controls) show('play');
    const controller = {start, dispose() {
      disposed = true; generation++; hide();
      video.removeEventListener('playing', onPlay); video.removeEventListener('volumechange', onVolume); video.removeEventListener('error', onError);
      video.pause(); video.muted = true; video.removeAttribute('src'); video.load(); controllers.delete(video);
    }};
    controllers.set(video, controller); return controller;
  }
  function stop(host) { host?.querySelectorAll('video').forEach(video => {
    const controller = controllers.get(video);
    if (controller) controller.dispose(); else { video.pause(); video.muted = true; video.removeAttribute('src'); video.load(); }
  }); }
  window.WaizAnnouncementMedia = Object.freeze({attach, stop});
})();
