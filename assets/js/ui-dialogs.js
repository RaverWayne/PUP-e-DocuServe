/**
 * ui-dialogs.js — Shared dialog & toast helpers for PUP e-DocuServe
 * Requires Bootstrap 5.3 (Modal + Toast) already loaded on the page.
 * No external libraries.
 */
(function () {
  'use strict';

  // ── Inject containers once ─────────────────────────────────────────────────
  function ensureContainers() {
    if (!document.getElementById('ui-toast-container')) {
      const tc = document.createElement('div');
      tc.id = 'ui-toast-container';
      tc.className = 'position-fixed top-0 end-0 p-3';
      tc.style.cssText = 'z-index:1090;pointer-events:none;';
      document.body.appendChild(tc);
    }
    if (!document.getElementById('ui-modal-container')) {
      const mc = document.createElement('div');
      mc.id = 'ui-modal-container';
      document.body.appendChild(mc);
    }
  }

  // ── Color map ──────────────────────────────────────────────────────────────
  const COLOR_MAP = {
    success: { bg: '#2E7D32', text: '#fff', icon: 'fa-circle-check' },
    error:   { bg: '#B3261E', text: '#fff', icon: 'fa-circle-xmark' },
    danger:  { bg: '#B3261E', text: '#fff', icon: 'fa-triangle-exclamation' },
    warning: { bg: '#D4A017', text: '#1a1a1a', icon: 'fa-exclamation-triangle' },
    info:    { bg: '#2563EB', text: '#fff', icon: 'fa-circle-info' },
  };
  function colorFor(type) { return COLOR_MAP[type] || COLOR_MAP.info; }

  // ── Toast ──────────────────────────────────────────────────────────────────
  function toast(type, message, duration) {
    ensureContainers();
    const c = colorFor(type);
    const autoHide = duration !== 0;
    const delay = duration != null ? duration :
      (type === 'error' || type === 'danger') ? 0 :
      (type === 'warning') ? 7000 : 4000;

    const id = 'ui-toast-' + Date.now();
    const el = document.createElement('div');
    el.id = id;
    el.className = 'toast align-items-center border-0 mb-2';
    el.setAttribute('role', 'alert');
    el.setAttribute('aria-live', 'assertive');
    el.setAttribute('aria-atomic', 'true');
    el.style.cssText = 'pointer-events:all;min-width:280px;max-width:380px;';
    el.innerHTML =
      '<div class="d-flex" style="background:' + c.bg + ';color:' + c.text + ';border-radius:0.5rem;">'
      + '<div class="toast-body d-flex align-items-center gap-2">'
      + '<i class="fas ' + c.icon + '"></i>'
      + '<span>' + message + '</span>'
      + '</div>'
      + '<button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>'
      + '</div>';

    document.getElementById('ui-toast-container').appendChild(el);
    const bsToast = new bootstrap.Toast(el, { autohide: autoHide && delay > 0, delay: delay });
    bsToast.show();
    el.addEventListener('hidden.bs.toast', function () { el.remove(); });
  }

  // ── Modal builder ──────────────────────────────────────────────────────────
  function buildModal(id, titleHtml, bodyHtml, footerHtml, opts) {
    ensureContainers();
    const existing = document.getElementById(id);
    if (existing) existing.remove();

    const el = document.createElement('div');
    el.id = id;
    el.className = 'modal fade';
    el.setAttribute('tabindex', '-1');
    el.setAttribute('role', 'dialog');
    el.setAttribute('aria-labelledby', id + '-title');
    el.setAttribute('aria-modal', 'true');
    el.innerHTML =
      '<div class="modal-dialog modal-dialog-centered" role="document">'
      + '<div class="modal-content">'
      + '<div class="modal-header" style="background:' + (opts && opts.headerBg ? opts.headerBg : '#6D1A1A') + ';color:#fff;">'
      + '<h5 class="modal-title" id="' + id + '-title">' + titleHtml + '</h5>'
      + '<button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>'
      + '</div>'
      + '<div class="modal-body">' + bodyHtml + '</div>'
      + '<div class="modal-footer">' + footerHtml + '</div>'
      + '</div></div>';

    document.getElementById('ui-modal-container').appendChild(el);
    return el;
  }

  // ── Alert ──────────────────────────────────────────────────────────────────
  function alert(opts) {
    return new Promise(function (resolve) {
      const c = colorFor(opts.type || 'info');
      const id = 'ui-alert-' + Date.now();
      const el = buildModal(
        id,
        '<i class="fas ' + c.icon + ' me-2"></i>' + (opts.title || 'Notice'),
        '<p class="mb-0">' + opts.message + '</p>',
        '<button type="button" class="btn btn-pup" data-bs-dismiss="modal">OK</button>',
        { headerBg: c.bg }
      );
      const modal = new bootstrap.Modal(el, { keyboard: true });
      el.addEventListener('hidden.bs.modal', function () { el.remove(); resolve(); });
      modal.show();
      // Focus OK button
      el.addEventListener('shown.bs.modal', function () {
        const btn = el.querySelector('.btn-pup');
        if (btn) btn.focus();
      });
    });
  }

  // ── Confirm ────────────────────────────────────────────────────────────────
  function confirm(opts) {
    return new Promise(function (resolve) {
      const c = colorFor(opts.type || 'warning');
      const id = 'ui-confirm-' + Date.now();
      const confirmText = opts.confirmText || 'Confirm';
      const cancelText  = opts.cancelText  || 'Cancel';
      const footerHtml =
        '<button type="button" class="btn btn-secondary" id="' + id + '-cancel">' + cancelText + '</button>'
        + '<button type="button" class="btn" id="' + id + '-ok" style="background:' + c.bg + ';color:' + c.text + ';border:none;">' + confirmText + '</button>';
      const el = buildModal(
        id,
        '<i class="fas ' + c.icon + ' me-2"></i>' + (opts.title || 'Confirm'),
        '<p class="mb-0">' + opts.message + '</p>',
        footerHtml,
        { headerBg: c.bg }
      );
      const modal = new bootstrap.Modal(el, { keyboard: true });
      let result = false;
      el.querySelector('#' + id + '-ok').addEventListener('click', function () { result = true; modal.hide(); });
      el.querySelector('#' + id + '-cancel').addEventListener('click', function () { result = false; modal.hide(); });
      el.addEventListener('hidden.bs.modal', function () { el.remove(); resolve(result); });
      modal.show();
      el.addEventListener('shown.bs.modal', function () {
        const btn = el.querySelector('#' + id + '-cancel');
        if (btn) btn.focus();
      });
      // Enter key confirms
      el.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { result = true; modal.hide(); }
      });
    });
  }

  // ── Prompt ────────────────────────────────────────────────────────────────
  function prompt(opts) {
    return new Promise(function (resolve) {
      const id = 'ui-prompt-' + Date.now();
      const inputId = id + '-input';
      const bodyHtml =
        '<p class="mb-2">' + (opts.message || '') + '</p>'
        + '<input type="text" id="' + inputId + '" class="form-control" placeholder="' + (opts.placeholder || '') + '">';
      const footerHtml =
        '<button type="button" class="btn btn-secondary" id="' + id + '-cancel">Cancel</button>'
        + '<button type="button" class="btn btn-pup" id="' + id + '-ok">OK</button>';
      const el = buildModal(
        id,
        opts.title || 'Input',
        bodyHtml,
        footerHtml,
        {}
      );
      const modal = new bootstrap.Modal(el, { keyboard: true });
      let result = null;
      const inputEl = function () { return el.querySelector('#' + inputId); };
      el.querySelector('#' + id + '-ok').addEventListener('click', function () {
        result = inputEl() ? inputEl().value : null;
        modal.hide();
      });
      el.querySelector('#' + id + '-cancel').addEventListener('click', function () { result = null; modal.hide(); });
      el.addEventListener('hidden.bs.modal', function () { el.remove(); resolve(result); });
      modal.show();
      el.addEventListener('shown.bs.modal', function () {
        if (inputEl()) inputEl().focus();
      });
      el.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { result = inputEl() ? inputEl().value : null; modal.hide(); }
      });
    });
  }

  // ── Declarative data-confirm ───────────────────────────────────────────────
  document.addEventListener('DOMContentLoaded', function () {
    document.addEventListener('click', function (e) {
      const btn = e.target.closest('[data-confirm]');
      if (!btn) return;
      const msg = btn.getAttribute('data-confirm');
      e.preventDefault();
      e.stopImmediatePropagation();
      window.UI.confirm({ title: 'Confirm', message: msg, type: 'warning' }).then(function (ok) {
        if (!ok) return;
        // If the button is inside a form, submit the form
        const form = btn.closest('form');
        if (form) { form.submit(); return; }
        // If button has an href, navigate
        if (btn.href) { window.location.href = btn.href; }
      });
    });

    // Also handle forms with data-confirm on the form element itself
    document.addEventListener('submit', function (e) {
      const form = e.target;
      if (!form.hasAttribute('data-confirm')) return;
      const msg = form.getAttribute('data-confirm');
      e.preventDefault();
      window.UI.confirm({ title: 'Confirm', message: msg, type: 'warning' }).then(function (ok) {
        if (ok) {
          form.removeAttribute('data-confirm');
          form.submit();
        }
      });
    });
  });

  // ── Export ────────────────────────────────────────────────────────────────
  window.UI = window.UI || {};
  window.UI.toast   = toast;
  window.UI.alert   = alert;
  window.UI.confirm = confirm;
  window.UI.prompt  = prompt;

}());
