/* Enhance tracking without changing the existing protected POST fallback. */
(() => {
 'use strict';
 let trackingPending = false;
 const trackingForm = (form) => form.matches('.df-or-form') && form.elements.operation?.value === 'track';
 const notice = (message, kind) => {
  const element = document.getElementById('df-or-tracking-notice');
  element.className = `notice notice-${kind} inline`;
  element.setAttribute('role', kind === 'error' ? 'alert' : 'status');
  const text = document.createElement('p');
  text.textContent = message;
  element.replaceChildren(text);
  element.hidden = false;
 };
 document.addEventListener('submit', async (event) => {
  const form = event.target;
  if (!form.matches('.df-or-form')) return;
  const results = document.getElementById('df-or-options-results');
  if (trackingForm(form) && results && typeof dfOrAdmin !== 'undefined') {
   event.preventDefault();
   if (trackingPending) return;
   trackingPending = true;
   const button = event.submitter;
   const originalLabel = button?.textContent;
   const formId = form.id;
   const expandedRows = new Set([...results.querySelectorAll('tr.is-expanded button[form]')]
    .map((control) => control.getAttribute('form')));
   const controls = [...document.querySelectorAll('.df-or-form')]
    .filter(trackingForm).flatMap((entry) => [...entry.elements])
    .filter((control) => control.type === 'submit' && !control.disabled);
   controls.forEach((control) => { control.disabled = true; });
   results.setAttribute('aria-busy', 'true');
   form.setAttribute('aria-busy', 'true');
   if (button) button.textContent = dfOrAdmin.saving;
   notice(dfOrAdmin.saving, 'info');
   let saved = false;
   let savedMessage = '';
   try {
    const body = new FormData(form);
    body.set('action', 'df_or_track');
    const response = await fetch(dfOrAdmin.ajaxUrl, {method: 'POST', body, credentials: 'same-origin'});
    const result = await response.json();
    if (!response.ok || !result.success) throw new Error(result.data?.message || dfOrAdmin.error);
    saved = true;
    savedMessage = result.data.message;
    // Keep the visible state accurate even if the subsequent list refresh fails.
    if (formId !== 'df-or-track-exact') {
     form.elements.enabled.value = result.data.enabled ? '0' : '1';
     if (button) {
      button.textContent = result.data.enabled ? dfOrAdmin.stop : dfOrAdmin.track;
      const status = button.closest('tr')?.querySelector('.column-tracking');
      if (status) status.textContent = result.data.enabled ? dfOrAdmin.tracked : dfOrAdmin.untracked;
     }
    }
    // Fetch the current view, including its existing search, filter, sort and page.
    const refreshed = await fetch(window.location.href, {credentials: 'same-origin', cache: 'no-store'});
    if (!refreshed.ok) throw new Error(dfOrAdmin.refreshError);
    const page = new DOMParser().parseFromString(await refreshed.text(), 'text/html');
    const replacement = page.getElementById('df-or-options-results');
    if (!replacement) throw new Error(dfOrAdmin.refreshError);
    replacement.querySelectorAll('button[form]').forEach((control) => {
     if (expandedRows.has(control.getAttribute('form'))) control.closest('tr').classList.add('is-expanded');
    });
    // Core binds its mobile expand/collapse listener to the original tbody.
    const currentBody = results.querySelector('tbody');
    const nextBody = replacement.querySelector('tbody');
    if (currentBody && nextBody) {
     currentBody.replaceChildren(...nextBody.childNodes);
     nextBody.replaceWith(currentBody);
    }
    results.replaceWith(replacement);
    if (formId === 'df-or-track-exact') form.elements.option.value = '';
    notice(savedMessage, result.data.warning ? 'warning' : 'success');
    const nextForm = document.getElementById(formId);
    const nextButton = nextForm ? [...nextForm.elements].find((control) => control.type === 'submit') : null;
    const focus = nextButton || replacement.querySelector('.current-page, button[form], a');
    if (focus) focus.focus({preventScroll: true});
   } catch (error) {
    notice(saved ? `${savedMessage} ${dfOrAdmin.refreshError}` : (error.message || dfOrAdmin.error), saved ? 'warning' : 'error');
   } finally {
    if (!saved && button) button.textContent = originalLabel;
    if (formId === 'df-or-track-exact' && button) button.textContent = originalLabel;
    controls.forEach((control) => { control.disabled = false; });
    results.removeAttribute('aria-busy');
    form.removeAttribute('aria-busy');
    trackingPending = false;
   }
   return;
  }
  if (form.dataset.submitting === 'true') {
   event.preventDefault();
   return;
  }
  form.dataset.submitting = 'true';
  form.setAttribute('aria-busy', 'true');
 });
 window.addEventListener('pageshow', () => {
  document.querySelectorAll('.df-or-form').forEach((form) => {
   delete form.dataset.submitting;
   form.removeAttribute('aria-busy');
  });
 });
})();
