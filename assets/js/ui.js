/* Shared UI helpers: tooltips, unified media/PDF preview modal, and upload progress */

document.addEventListener('DOMContentLoaded', function () {
  if (window.bootstrap && bootstrap.Tooltip) {
    document.querySelectorAll('[data-bs-toggle="tooltip"], [title]').forEach(function (el) {
      if (el.getAttribute('title') && !el.dataset.noTooltip) {
        new bootstrap.Tooltip(el, { trigger: 'hover' });
      }
    });
  }
});

/**
 * Opens an image or PDF inside a single unified Bootstrap modal (#unifiedPreviewModal)
 * instead of spawning multiple browser tabs.
 */
window.openUnifiedPreview = function (url, title) {
  const modalEl = document.getElementById('unifiedPreviewModal');
  if (!modalEl) {
    window.open(url, 'edocu_preview', 'noopener');
    return;
  }
  const titleEl = modalEl.querySelector('.preview-modal-title');
  const bodyEl = modalEl.querySelector('.preview-modal-body');
  const dlEl = modalEl.querySelector('.preview-modal-download');
  if (titleEl) titleEl.textContent = title || 'Document Preview';
  if (dlEl) dlEl.href = url;

  const isPdf = /\.pdf(\?|$)/i.test(url) || url.indexOf('application/pdf') !== -1;
  if (isPdf) {
    bodyEl.innerHTML = '<iframe src="' + url.replace(/"/g, '&quot;') + '" style="width:100%;height:70vh;border:0;border-radius:0.375rem;"></iframe>';
  } else {
    bodyEl.innerHTML = '<img src="' + url.replace(/"/g, '&quot;') + '" alt="Preview" class="img-fluid rounded" style="max-height:70vh;object-fit:contain;">';
  }
  bootstrap.Modal.getOrCreateInstance(modalEl).show();
};

/**
 * Submits a FormData form via XMLHttpRequest with live upload progress bar
 * and button lock to prevent double-submits.
 */
window.submitFormWithProgress = function (form, progressWrapId, progressBarId, progressTextId, submitBtn) {
  const wrap = document.getElementById(progressWrapId);
  const bar = document.getElementById(progressBarId);
  const txt = document.getElementById(progressTextId);

  if (submitBtn) {
    submitBtn.disabled = true;
    submitBtn.dataset.origHtml = submitBtn.innerHTML;
    submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Uploading...';
  }
  if (wrap) wrap.classList.add('active');

  const xhr = new XMLHttpRequest();
  xhr.open(form.method || 'POST', form.action || window.location.href, true);

  xhr.upload.addEventListener('progress', function (e) {
    if (e.lengthComputable && bar) {
      const pct = Math.round((e.loaded / e.total) * 100);
      bar.style.width = pct + '%';
      bar.setAttribute('aria-valuenow', pct);
      if (txt) txt.textContent = pct + '%';
    }
  });

  xhr.onload = function () {
    if (xhr.status >= 200 && xhr.status < 400) {
      document.open();
      document.write(xhr.responseText);
      document.close();
    } else {
      if (submitBtn) {
        submitBtn.disabled = false;
        submitBtn.innerHTML = submitBtn.dataset.origHtml || 'Submit';
      }
      window.UI ? UI.alert({ title: 'Upload Error', message: 'Upload failed (HTTP ' + xhr.status + '). Please try again.', type: 'error' }) : window.alert('Upload failed (HTTP ' + xhr.status + '). Please try again.');
    }
  };

  xhr.onerror = function () {
    if (submitBtn) {
      submitBtn.disabled = false;
      submitBtn.innerHTML = submitBtn.dataset.origHtml || 'Submit';
    }
    window.UI ? UI.alert({ title: 'Upload Error', message: 'Network error while uploading. Please try again.', type: 'error' }) : window.alert('Network error while uploading. Please try again.');
  };

  xhr.send(new FormData(form));
};

/**
 * Shared badge renderers (JS mirror of includes/status_badges.php).
 * Used by client-side modal builders (e.g. student request details).
 */
window.badgeEsc = function (s) {
  return String(s ?? '').replace(/[&<>"']/g, function (c) {
    return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
  });
};

window.paymentBadgeHtml = function (status) {
  const map = {
    'Awaiting Payment':  ['badge-status-danger',  'fa-circle-exclamation'],
    'Payment Submitted': ['badge-status-neutral', 'fa-clock'],
    'Payment Verified':  ['badge-status-success', 'fa-check']
  };
  const m = map[status] || ['badge-status-neutral', 'fa-circle-question'];
  return '<span class="badge badge-status ' + m[0] + '"><i class="fas ' + m[1] + ' me-1" aria-hidden="true"></i>' + window.badgeEsc(status) + '</span>';
};

window.requestStatusBadgeHtml = function (status) {
  const map = {
    'Submitted':        ['badge-status-neutral',  'fa-inbox'],
    'Being Processed':  ['badge-status-maroon',   'fa-spinner'],
    'Ready for Pickup': ['badge-status-gold',     'fa-box-open'],
    'Claimed':          ['badge-status-success',  'fa-check-circle'],
    'Cancelled':        ['badge-status-danger',   'fa-ban']
  };
  const m = map[status] || ['badge-status-neutral', 'fa-circle-question'];
  return '<span class="badge badge-status ' + m[0] + '"><i class="fas ' + m[1] + ' me-1" aria-hidden="true"></i>' + window.badgeEsc(status) + '</span>';
};
