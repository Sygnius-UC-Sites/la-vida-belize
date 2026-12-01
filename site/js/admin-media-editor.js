(() => {
  'use strict';
  const params = new URLSearchParams(location.search);
  const field = params.get('media_field');
  if (!field && params.get('tab') !== 'branding') return;
  if (field && (field.length > 180 || !/^[a-zA-Z0-9_.:[\]-]+$/.test(field))) return;
  function tabLink(id) {
    return [...document.querySelectorAll('a[href]')].find(link => link.getAttribute('href') === '#' + id && (link.dataset.toggle || link.hasAttribute('data-pe-nav')));
  }
  function reveal() {
    const target = field && (document.getElementById(field) || [...document.querySelectorAll('input[name],textarea[name],select[name]')].find(el => el.name === field));
    if (!target && params.get('tab') !== 'branding') return;
    if (params.get('tab') === 'branding') {
      const link = tabLink('custom-tabs-three-developer');
      if (link && window.jQuery) window.jQuery(link).tab('show');
    }
    if (!target) return;
    let parent = target;
    while (parent && parent !== document.body) {
      if (parent.tagName === 'DETAILS') parent.open = true;
      if (parent.id) {
        const link = tabLink(parent.id);
        if (link) {
          if (link.dataset.toggle && window.jQuery) window.jQuery(link).tab('show');
          else link.click();
        }
      }
      parent = parent.parentElement;
    }
    const frame = target.closest('.form-group') || target;
    frame.classList.add('media-edit-target');
    requestAnimationFrame(() => {
      frame.scrollIntoView({block:'center',behavior:'instant'});
      if (target.matches('input:not([type=hidden]),textarea,select')) target.focus({preventScroll:true});
    });
  }
  // Settings restore their last tab on DOM ready. Apply the explicit media
  // destination after those handlers, including property editor initialization.
  if (window.jQuery) window.jQuery(() => setTimeout(reveal, 0));
  else if (document.readyState !== 'loading') reveal();
  else document.addEventListener('DOMContentLoaded', reveal, {once:true});
})();
