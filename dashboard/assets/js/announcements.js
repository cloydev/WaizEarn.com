(() => {
  const config = window.DASH_ANNOUNCEMENTS;
  if (!config) return;
  const oldCanvasLink=document.querySelector('a[href*="announcementBuilder"]');
  if(oldCanvasLink){oldCanvasLink.href='?page=announcement-popup';oldCanvasLink.textContent='Open canvas';const card=oldCanvasLink.closest('article');const copy=card?.querySelector('p');if(copy)copy.textContent='Multi-app mobile and desktop canvas.';card?.querySelector('[data-ann-popup-toggle]')?.remove();}

  async function request(action, payload = new FormData()) {
    payload.set('action', action);
    payload.set('csrf_token', config.csrf);
    const response = await fetch('api/announcements.php', {
      method: 'POST',
      headers: { Accept: 'application/json' },
      body: payload,
    });
    const result = await response.json().catch(() => ({}));
    if (!response.ok || !result.success) {
      throw new Error(result.message || result.error?.message || 'The announcement action failed.');
    }
    return result;
  }

  function message(form, text, error = false) {
    const node = form?.querySelector('.form-message');
    if (!node) return;
    node.textContent = text;
    node.className = `form-message ${error ? 'error' : 'success'}`;
  }

  document.querySelectorAll('[data-ann-form]').forEach((form) => {
    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      const outcome = await WaizUX.run({
        trigger: event.submitter,
        label: 'Saving',
        done: 'Announcement saved',
        fail: 'Could not save the announcement',
        task: () => request(form.dataset.annForm, new FormData(form)),
        after: 'refresh',
      });
      if (outcome.ok) message(form, outcome.result?.message || 'Saved.');
      else if (outcome.error) message(form, outcome.error.message, true);
    });
  });

  document.querySelectorAll('[data-ann-action]').forEach((button) => {
    button.addEventListener('click', () => {
      const action = button.dataset.annAction;
      const destructive = action.includes('delete');
      const cancelling = action.includes('cancel');
      const payload = new FormData();
      if (button.dataset.id) payload.set('id', button.dataset.id);
      if (button.dataset.chatId) payload.set('chat_id', button.dataset.chatId);
      WaizUX.run({
        trigger: button,
        scope: button.closest('tr, article, .panel'),
        label: destructive ? 'Deleting' : cancelling ? 'Cancelling' : 'Updating',
        done: destructive ? 'Announcement deleted' : cancelling ? 'Announcement cancelled' : 'Updated',
        fail: 'The announcement action failed',
        confirm: destructive ? {
          tone: 'danger', icon: 'trash', kicker: 'PERMANENT DELETE',
          title: 'Delete this scheduled announcement?',
          message: 'The schedule and its queued deliveries are removed. Messages already sent stay in Telegram.',
          confirmText: 'Delete announcement',
        } : cancelling ? {
          tone: 'warn', icon: 'alert', kicker: 'STOP DELIVERY',
          title: 'Cancel this scheduled announcement?',
          message: 'Pending deliveries stop. Anything already sent cannot be recalled.',
          confirmText: 'Cancel announcement',
        } : null,
        task: () => request(action, payload),
        after: 'refresh',
      });
    });
  });

  document.querySelectorAll('[data-ann-cleanup]').forEach((input) => {
    input.addEventListener('change', async () => {
      const payload = new FormData();
      payload.set('chat_id', input.dataset.chatId);
      payload.set('enabled', input.checked ? '1' : '0');
      input.disabled = true;
      try {
        await request('destination_cleanup', payload);
        WaizUX.notify('Saved', 'success');
      } catch (error) {
        input.checked = !input.checked;
        WaizUX.fail(error, 'Could not save that switch');
      } finally {
        input.disabled = false;
      }
    });
  });

  document.querySelectorAll('[data-ann-link-guard]').forEach((input) => {
    input.addEventListener('change', async () => {
      const payload = new FormData();
      payload.set('chat_id', input.dataset.chatId);
      payload.set('enabled', input.checked ? '1' : '0');
      input.disabled = true;
      try {
        await request('destination_link_guard', payload);
        WaizUX.notify('Saved', 'success');
      } catch (error) {
        input.checked = !input.checked;
        WaizUX.fail(error, 'Could not save that switch');
      } finally {
        input.disabled = false;
      }
    });
  });

  document.querySelector('[data-ann-popup-toggle]')?.addEventListener('click', (event) => {
    const button = event.currentTarget;
    const enabling = button.dataset.annPopupToggle === '1';
    const payload = new FormData();
    payload.set('enabled', button.dataset.annPopupToggle);
    WaizUX.run({
      trigger: button,
      label: enabling ? 'Enabling' : 'Disabling',
      done: enabling ? 'Popup enabled' : 'Popup disabled',
      fail: 'Could not change the popup',
      task: () => request('popup_toggle', payload),
      after: 'refresh',
    });
  });

  const scheduleForm = document.querySelector('[data-ann-form="schedule_save"]');
  const mode = scheduleForm?.querySelector('[data-delivery-mode]');
  function paintMode() {
    if (!mode) return;
    scheduleForm.querySelector('[data-once-fields]').hidden = mode.value !== 'once';
    scheduleForm.querySelector('[data-weekly-fields]').hidden = mode.value !== 'weekly';
  }
  mode?.addEventListener('change', paintMode);
  paintMode();

  document.querySelectorAll('[data-schedule-edit]').forEach((button) => {
    button.addEventListener('click', () => {
      const row = (config.schedules || []).find((item) => Number(item.id) === Number(button.dataset.scheduleEdit));
      if (!row || !scheduleForm) return;
      scheduleForm.reset();
      scheduleForm.elements.id.value = row.id;
      scheduleForm.elements.title.value = row.title || '';
      scheduleForm.elements.description.value = row.description || '';
      /* Buttons round-trip through the button1, button2 and buttons_extra
         fields — the same names telegramAnnouncementButtonsFromInput() reads on
         save. This used to populate button_text and button_url, fields the
         server never read, so editing a post appeared to keep its buttons and
         then quietly dropped them. */
      const saved = Array.isArray(row.buttons) ? row.buttons : [];
      scheduleForm.elements.button1_text.value = saved[0]?.text || '';
      scheduleForm.elements.button1_url.value  = saved[0]?.url  || '';
      scheduleForm.elements.button2_text.value = saved[1]?.text || '';
      scheduleForm.elements.button2_url.value  = saved[1]?.url  || '';
      // Anything past the first two is edited as text, one "label | url" a line.
      scheduleForm.elements.buttons_extra.value = saved.slice(2)
        .map((b) => `${b.text || ''} | ${b.url || ''}`).join('\n');
      const type = row.schedule_type === 'weekly' ? 'weekly' : 'once';
      scheduleForm.elements.delivery_mode.value = type;
      if (row.scheduled_at) scheduleForm.elements.scheduled_at.value = String(row.scheduled_at).replace(' ', 'T').slice(0, 16);
      if (row.schedule_time) scheduleForm.elements.schedule_time.value = String(row.schedule_time).slice(0, 5);
      const targets = new Set((row.target_ids || []).map(String));
      scheduleForm.querySelectorAll('[name="target_ids[]"]').forEach((el) => { el.checked = targets.has(el.value); });
      const days = new Set((row.weekly_days || []).map(String));
      scheduleForm.querySelectorAll('[name="weekly_days[]"]').forEach((el) => { el.checked = days.has(el.value); });
      document.getElementById('scheduleModalTitle').textContent = 'Edit scheduled post';
      paintMode();
      window.openDashModal?.('scheduleModal');
    });
  });

  document.querySelector('[data-modal-open="scheduleModal"]')?.addEventListener('click', () => {
    scheduleForm?.reset();
    if (scheduleForm) scheduleForm.elements.id.value = '';
    const title = document.getElementById('scheduleModalTitle');
    if (title) title.textContent = 'New scheduled post';
    paintMode();
  });
})();
