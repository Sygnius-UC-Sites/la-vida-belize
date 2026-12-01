(function () {
  'use strict';
  if (window.vidaTracking) return;
  var node = document.getElementById('vidaAnalyticsConfig');
  if (!node) return;
  var payload;
  try { payload = JSON.parse(node.textContent); } catch (_) { return; }
  var config = payload.config || {};
  if (!config.enabled) return;
  // Independent browser gate: staging sometimes deliberately uses APP_ENV=production.
  var live = config.live === true && ['lavidabelize.com', 'www.lavidabelize.com'].indexOf(window.location.hostname.toLowerCase()) !== -1;
  var layer = window.dataLayer = window.dataLayer || [];
  var seen = Object.create(null);
  function script(src) {
    var tag = document.createElement('script'); tag.async = true; tag.src = src;
    document.head.appendChild(tag);
  }
  var directGA = live && config.ga4.enabled && config.ga4.owner === 'website' && /^G-[A-Z0-9]+$/.test(config.ga4.id);
  var directMeta = live && config.meta.enabled && config.meta.owner === 'website' && /^[0-9]{5,25}$/.test(config.meta.id);
  if (directGA) {
    window.gtag = window.gtag || function () { layer.push(arguments); };
    window.gtag('js', new Date());
    window.gtag('config', config.ga4.id, {send_page_view: false, page_location:config.page_location, page_referrer:config.page_referrer || '', allow_google_signals: false, allow_ad_personalization_signals: false});
    script('https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(config.ga4.id));
  }
  if (directMeta) {
    if (!window.fbq) {
      var fbq = window.fbq = function () { fbq.callMethod ? fbq.callMethod.apply(fbq, arguments) : fbq.queue.push(arguments); };
      fbq.queue = []; fbq.loaded = true; fbq.version = '2.0'; fbq.push = fbq;
      window._fbq = window._fbq || fbq;
      script('https://connect.facebook.net/en_US/fbevents.js');
    }
    window.fbq('set', 'autoConfig', false, config.meta.id);
    window.fbq('init', config.meta.id);
  }
  if (live && config.gtm.enabled && /^GTM-[A-Z0-9]+$/.test(config.gtm.id)) {
    layer.push({'gtm.start': Date.now(), event: 'gtm.js'});
    script('https://www.googletagmanager.com/gtm.js?id=' + encodeURIComponent(config.gtm.id));
  }
  var allowed = ['page_view','view_item','search','gallery_open','gallery_navigate','booking_cta','contact_click','outbound_click','generate_lead','begin_checkout','purchase'];
  function track(input) {
    if (!config.datalayer || !input || allowed.indexOf(input.event) === -1) return;
    // Copy only the explicit schema. Never send textContent, form values, full URLs,
    // email/phone, query strings, signed links, payment IDs or arbitrary detail data.
    var event = {event: input.event};
    ['page_path','page_location','property_id','lead_type','contact_method','link_domain','gallery_action'].forEach(function (key) {
      if (typeof input[key] === 'string') event[key] = input[key].slice(0, 250);
    });
    ['image_index','image_count','nights','guests'].forEach(function (key) {
      if (Number.isFinite(Number(input[key]))) event[key] = Math.max(0, Number(input[key]));
    });
    if (input.ecommerce && typeof input.ecommerce === 'object') {
      var ec = input.ecommerce, clean = {};
      if (/^[A-Z]{3}$/.test(ec.currency || '')) clean.currency = ec.currency;
      if (Number.isFinite(Number(ec.value)) && Number(ec.value) >= 0) clean.value = Number(ec.value);
      if (/^booking-[0-9]+$/.test(ec.transaction_id || '')) clean.transaction_id = ec.transaction_id;
      if (Array.isArray(ec.items)) clean.items = ec.items.slice(0, 10).map(function (item) {
        var result = {};
        ['item_id','item_name','item_category'].forEach(function (key) { if (typeof item[key] === 'string') result[key] = item[key].slice(0, 150); });
        if (Number.isFinite(Number(item.quantity))) result.quantity = Number(item.quantity);
        return result;
      });
      event.ecommerce = clean;
    }
    var identity = JSON.stringify(event);
    if (event.event === 'purchase') {
      if (!event.ecommerce || !event.ecommerce.transaction_id) return;
      var key = 'vida-purchase-' + event.ecommerce.transaction_id;
      try { if (window.localStorage.getItem(key)) return; window.localStorage.setItem(key, '1'); } catch (_) {}
    }
    // Do not swallow legitimate repeated gallery navigation / CTA interaction.
    if (['page_view','view_item','begin_checkout','generate_lead','search','purchase'].indexOf(event.event) !== -1) {
      if (seen[identity]) return; seen[identity] = true;
    }
    if (event.ecommerce) layer.push({ecommerce: null});
    layer.push(event);
    if (directGA) {
      var ga = Object.assign({}, event, event.ecommerce || {}); delete ga.event; delete ga.ecommerce;
      ga.page_location = config.page_location; ga.page_referrer = config.page_referrer || '';
      window.gtag('event', event.event, ga);
    }
    if (directMeta) {
      var map = {page_view:'PageView', view_item:'ViewContent', search:'Search', generate_lead:'Lead', begin_checkout:'InitiateCheckout', purchase:'Purchase', contact_click:'Contact'};
      if (event.event === 'generate_lead' && event.lead_type === 'contact') map.generate_lead = 'Contact';
      var meta = {}, ecommerce = event.ecommerce || {};
      if (ecommerce.currency) meta.currency = ecommerce.currency;
      if (typeof ecommerce.value === 'number') meta.value = ecommerce.value;
      if (ecommerce.items) { meta.content_ids = ecommerce.items.map(function (i) { return i.item_id; }); meta.content_type = 'product'; }
      window.fbq(map[event.event] ? 'trackSingle' : 'trackSingleCustom', config.meta.id, map[event.event] || event.event, meta,
        ecommerce.transaction_id ? {eventID: ecommerce.transaction_id} : {});
    }
  }
  window.vidaTracking = {track: track};
  (payload.events || []).forEach(track);
  document.addEventListener('click', function (e) {
    var anchor = e.target.closest && e.target.closest('a[href]');
    if (!anchor) return;
    var target;
    try { target = new URL(anchor.href, window.location.origin); } catch (_) { return; }
    if (target.protocol === 'mailto:' || target.protocol === 'tel:') {
      track({event:'contact_click', contact_method:target.protocol === 'mailto:' ? 'email' : 'phone'});
    } else if (/^https?:$/.test(target.protocol) && target.hostname !== window.location.hostname) {
      track({event:'outbound_click', link_domain:target.hostname});
    }
    if (anchor.matches('[data-booking-cta], [data-vr-sticky-book], .nav-cta, .book-now-btn, .sticky-book-now a, .header-cta, .nav-book, .btn-book') || /^\/(booking\/checkout(?:\/|$)|stays(?:\/|$))/.test(target.pathname) || target.hash === '#booking-widget') {
      track({event:'booking_cta'});
    }
  });
  document.addEventListener('vida:gallery', function (e) {
    var d = e.detail || {};
    if (d.action !== 'open' && d.action !== 'navigate') return;
    track({event:d.action === 'open' ? 'gallery_open' : 'gallery_navigate', image_index:d.index, image_count:d.total});
  });
})();
