(() => {
  const config = window.WAIZ_ENGAGEMENT;
  if (!config) return;
  const api = 'api/waiz-engagement.php';

  async function request(action, payload = new FormData()) {
    payload.set('action', action);
    payload.set('csrf_token', config.csrf);
    const response = await fetch(api, { method: 'POST', headers: { Accept: 'application/json' }, body: payload });
    const result = await response.json().catch(() => ({}));
    if (!response.ok || !result.success) throw new Error(result.message || 'The action failed.');
    return result;
  }
  function formMessage(form, text, error = false) {
    const node = form.querySelector('.form-message');
    node.textContent = text;
    node.className = `form-message ${error ? 'error' : 'success'}`;
  }
  function openModal(modal) { modal.classList.add('open'); modal.setAttribute('aria-hidden', 'false'); document.body.classList.add('modal-open'); }
  function closeModal(modal) { modal.classList.remove('open'); modal.setAttribute('aria-hidden', 'true'); document.body.classList.remove('modal-open'); }
  document.querySelectorAll('[data-modal-open]').forEach((button) => button.addEventListener('click', () => {
    const modal = document.getElementById(button.dataset.modalOpen);
    const form = modal?.querySelector('form');
    if (form) { form.reset(); form.elements.id && (form.elements.id.value = ''); formMessage(form, ''); }
    if (button.dataset.modalOpen === 'notificationPostModal') {
      document.getElementById('notificationModalTitle').textContent = 'New notification post';
      document.getElementById('notificationImageHint').textContent = 'Required for a new post';
      form.querySelector('[type=submit]').textContent = 'Publish post';
    }
    if (modal) openModal(modal);
  }));
  document.querySelectorAll('[data-modal-close]').forEach((button) => button.addEventListener('click', () => closeModal(button.closest('.dash-modal'))));

  if (config.mode === 'notifications') {
    const modal = document.getElementById('notificationPostModal');
    const form = document.getElementById('notificationPostForm');
    document.querySelectorAll('[data-post-edit]').forEach((button) => button.addEventListener('click', () => {
      const post = JSON.parse(button.dataset.postEdit || '{}');
      form.elements.id.value = post.id || '';
      form.elements.title.value = post.title || '';
      form.elements.description.value = post.description || '';
      form.elements.active.checked = !!post.active;
      document.getElementById('notificationModalTitle').textContent = 'Edit notification post';
      document.getElementById('notificationImageHint').textContent = 'Optional · leave blank to keep the current image';
      form.querySelector('[type=submit]').textContent = 'Save changes';
      openModal(modal);
    }));
    form?.addEventListener('submit', async (event) => {
      event.preventDefault();
      const editing = !!form.elements.id.value;
      const outcome = await WaizUX.run({
        trigger: event.submitter,
        label: editing ? 'Saving' : 'Publishing',
        done: editing ? 'Post saved' : 'Post published',
        fail: 'Could not publish the post',
        task: () => request('notification_save', new FormData(form)),
        after: 'refresh',
      });
      if (outcome.ok) formMessage(form, outcome.result?.message || 'Saved.');
      else if (outcome.error) formMessage(form, outcome.error.message, true);
    });
    document.querySelectorAll('[data-post-toggle]').forEach((button) => button.addEventListener('click', () => {
      const enabling = button.dataset.postToggle === '1';
      const body = new FormData();
      body.set('id', button.closest('[data-post-id]').dataset.postId);
      body.set('active', button.dataset.postToggle);
      WaizUX.run({
        trigger: button,
        scope: button.closest('[data-post-id]'),
        label: enabling ? 'Publishing' : 'Hiding',
        done: enabling ? 'Post is live' : 'Post hidden',
        fail: 'Could not change the post',
        task: () => request('notification_toggle', body),
        after: 'refresh',
      });
    }));
    document.querySelectorAll('[data-post-delete]').forEach((button) => button.addEventListener('click', () => {
      const card = button.closest('[data-post-id]');
      const body = new FormData();
      body.set('id', card.dataset.postId);
      WaizUX.run({
        trigger: button,
        scope: card,
        label: 'Deleting',
        done: 'Post deleted',
        fail: 'Could not delete the post',
        confirm: {
          tone: 'danger', icon: 'trash', kicker: 'PERMANENT DELETE',
          title: 'Delete this notification post?',
          message: 'The post and its managed image are removed from the app and from disk.',
          confirmText: 'Delete post',
          note: 'This cannot be undone.',
        },
        task: () => request('notification_delete', body),
        after: async () => { await WaizUX.exitElement(card); await WaizUX.refresh(); },
      });
    }));
  }

  if (config.mode === 'object') {
    const form = document.getElementById('heroObjectForm');
    const preview = document.getElementById('objectPreview');
    const status = document.getElementById('objectPreviewStatus');
    function paint() {
      const data = new FormData(form);
      const shape = data.get('shape') || 'icosahedron';
      const core = data.get('color_core') || '#A78BFA';
      const accent = data.get('color_accent') || '#818CF8';
      const particles = data.get('color_particles') || '#A855F7';
      preview.dataset.shape = shape;
      preview.style.setProperty('--object-core', core);
      preview.style.setProperty('--object-accent', accent);
      preview.style.setProperty('--object-particles', particles);
      preview.classList.toggle('without-wire', !form.elements.wireframe.checked);
      preview.classList.toggle('without-ring', !form.elements.ring.checked);
      preview.classList.toggle('without-particles', !form.elements.particles.checked);
      preview.classList.toggle('without-logo', !form.elements.logo.checked);
      preview.classList.toggle('object-disabled', !form.elements.enabled.checked);
      status.textContent = form.elements.enabled.checked ? 'Visible' : 'Hidden';
      form.querySelectorAll('input[type=color]').forEach((input) => { const code = input.parentElement.querySelector('code'); if (code) code.textContent = input.value.toUpperCase(); });
    }
    form?.addEventListener('input', paint);
    form?.addEventListener('change', paint);
    form?.addEventListener('submit', async (event) => {
      event.preventDefault();
      const outcome = await WaizUX.run({
        trigger: event.submitter,
        label: 'Saving',
        done: form.elements.enabled.checked ? 'Hero object published' : 'Hero object hidden',
        fail: 'Could not save the hero object',
        task: () => request('hero_save', new FormData(form)),
      });
      if (outcome.ok) { formMessage(form, outcome.result?.message || 'Saved.'); status.textContent = form.elements.enabled.checked ? 'Published' : 'Hidden'; }
      else if (outcome.error) formMessage(form, outcome.error.message, true);
    });
    paint();
  }
})();
