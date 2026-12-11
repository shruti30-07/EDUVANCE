/**
 * EDUVANCE – Global jQuery, AJAX, CSRF, Search & Toast Utilities
 */
(function ($) {
  'use strict';

  const csrfToken = $('meta[name="csrf-token"]').attr('content') || '';
  const baseUrl = ($('meta[name="base-url"]').attr('content') || '').replace(/\/$/, '');

  // Attach CSRF header to every jQuery AJAX request automatically
  $.ajaxSetup({
    headers: {
      'X-CSRF-Token': csrfToken,
      'X-Requested-With': 'XMLHttpRequest',
    },
  });

  window.Eduvance = {
    url(path) {
      const clean = String(path || '').replace(/^\/+/, '');
      return (baseUrl ? baseUrl + '/' : '') + clean;
    },

    escapeHtml(str) {
      return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
    },

    toast(message, type = 'success') {
      const bgMap = {
        success: 'text-bg-success',
        danger: 'text-bg-danger',
        error: 'text-bg-danger',
        warning: 'text-bg-warning',
        info: 'text-bg-primary',
      };
      const iconMap = {
        success: 'bi-check-circle-fill',
        danger: 'bi-exclamation-octagon-fill',
        error: 'bi-exclamation-octagon-fill',
        warning: 'bi-exclamation-triangle-fill',
        info: 'bi-info-circle-fill',
      };
      const cls = bgMap[type] || 'text-bg-primary';
      const icon = iconMap[type] || 'bi-info-circle-fill';

      const $toast = $(`
        <div class="toast align-items-center ${cls} border-0 shadow" role="status" aria-live="polite" aria-atomic="true">
          <div class="d-flex">
            <div class="toast-body d-flex align-items-center gap-2">
              <i class="bi ${icon}"></i>
              <span>${this.escapeHtml(message)}</span>
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close notification"></button>
          </div>
        </div>
      `);

      $('#toastContainer').append($toast);
      const bsToast = new bootstrap.Toast($toast[0], { delay: 4200 });
      $toast.on('hidden.bs.toast', function () {
        $(this).remove();
      });
      bsToast.show();
    },

    setBtnLoading($btn, loading, loadingText = 'Processing...') {
      if (loading) {
        $btn.data('orig-html', $btn.html());
        $btn.prop('disabled', true).html(
          `<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>${this.escapeHtml(loadingText)}`
        );
      } else {
        const orig = $btn.data('orig-html');
        if (orig) $btn.html(orig);
        $btn.prop('disabled', false);
      }
    },

    apiPost(endpoint, payload) {
      const isFormData = payload instanceof FormData;
      if (isFormData && !payload.has('csrf_token')) {
        payload.append('csrf_token', csrfToken);
      } else if (!isFormData && typeof payload === 'object' && payload !== null && !payload.csrf_token) {
        payload.csrf_token = csrfToken;
      }

      return $.ajax({
        url: this.url(endpoint),
        method: 'POST',
        data: payload,
        dataType: 'json',
        processData: !isFormData,
        contentType: isFormData ? false : 'application/x-www-form-urlencoded; charset=UTF-8',
      });
    },

    apiGet(endpoint, params = {}) {
      return $.ajax({
        url: this.url(endpoint),
        method: 'GET',
        data: params,
        dataType: 'json',
      });
    },
  };

  $(function () {
    // Mobile Sidebar Drawer Toggle
    const $sidebar = $('#appSidebar');
    const $backdrop = $('#sidebarBackdrop');
    const $openBtn = $('#openSidebarBtn');

    function openSidebar() {
      $sidebar.addClass('open');
      $backdrop.addClass('show');
      $openBtn.attr('aria-expanded', 'true');
    }
    function closeSidebar() {
      $sidebar.removeClass('open');
      $backdrop.removeClass('show');
      $openBtn.attr('aria-expanded', 'false');
    }

    $openBtn.on('click', openSidebar);
    $('#closeSidebarBtn, #sidebarBackdrop').on('click', closeSidebar);
    $(document).on('keydown', function (e) {
      if (e.key === 'Escape' && $sidebar.hasClass('open')) {
        closeSidebar();
      }
    });

    // Global Live AJAX Search in Topbar
    let searchTimer = null;
    const $searchInput = $('#globalSearchInput');
    const $searchResults = $('#globalSearchResults');

    $searchInput.on('input', function () {
      const q = $(this).val().trim();
      clearTimeout(searchTimer);
      if (q.length < 2) {
        $searchResults.addClass('d-none').empty();
        return;
      }
      searchTimer = setTimeout(function () {
        Eduvance.apiGet('ajax/global_search.php', { q })
          .done(function (res) {
            if (!res.success || !res.items.length) {
              $searchResults
                .html('<div class="p-3 small text-muted text-center">No matching records found.</div>')
                .removeClass('d-none');
              return;
            }
            const html = res.items
              .map(
                (item) => `
              <a href="${Eduvance.url(item.url)}" class="d-flex align-items-center justify-content-between px-3 py-2 text-decoration-none border-bottom text-body">
                <div>
                  <div class="small fw-semibold text-navy">${Eduvance.escapeHtml(item.title)}</div>
                  <div class="text-muted" style="font-size:0.75rem;">${Eduvance.escapeHtml(item.subtitle)}</div>
                </div>
                <span class="badge bg-light text-primary border">${Eduvance.escapeHtml(item.type)}</span>
              </a>`
              )
              .join('');
            $searchResults.html(html).removeClass('d-none');
          })
          .fail(function () {
            $searchResults.addClass('d-none');
          });
      }, 260);
    });

    $(document).on('click', function (e) {
      if (!$(e.target).closest('.topbar-search').length) {
        $searchResults.addClass('d-none');
      }
    });

    // Mark All Notifications Read via AJAX
    $('#markAllReadBtn').on('click', function () {
      Eduvance.apiPost('ajax/announcements_api.php', { action: 'mark_all_read' })
        .done(function (res) {
          if (res.success) {
            $('#notifBadgeCount').remove();
            $('.notif-item').removeClass('unread').find('.badge').remove();
            Eduvance.toast('All notifications marked as read.', 'info');
          }
        });
    });
  });
})(jQuery);
