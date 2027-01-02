/*
 * Mesure d'audience : enneagramme.co
 *
 * Google Analytics 4 et Metricool, chargés UNIQUEMENT après consentement explicite
 * du visiteur (Loi 25 du Québec / RGPD). Tant que le visiteur n'a pas accepté,
 * aucun de ces scripts n'est chargé et aucun témoin n'est déposé.
 *
 * Metricool n'est chargé que sur enneagramme.co (jamais sur le staging, qui fausserait
 * les chiffres) et, dans /cours/, seulement sur la page publique des cours : ni
 * panier, ni paiement, ni espace membre.
 *
 * Pour activer : renseigner GA_MEASUREMENT_ID ci-dessous (format « G-XXXXXXXXXX »,
 * visible dans GA4 > Administration > Flux de données > Web).
 * Laisser vide = mesure désactivée et bandeau masqué.
 */
(function () {
  'use strict';

  var GA_MEASUREMENT_ID = 'G-YSH1XBCB1S';
  var METRICOOL_HASH = '1ee0c2c49bf44ec3af2bc17d0426b095';
  var STORAGE_KEY = 'ennea-consent-v2';
  // v1 : accord donné pour Google Analytics seul, avant l'ajout de Metricool.
  var OLD_STORAGE_KEY = 'ennea-consent-v1';
  var CONSENT_MAX_AGE_DAYS = 395; // ~13 mois, durée maximale recommandée

  var IS_PROD = /^(www\.)?enneagramme\.co$/.test(location.hostname);

  // Staging et autres copies : demander aux moteurs de ne pas indexer
  // (robots.txt est commun aux deux sites puisqu'ils viennent du même dépôt).
  if (!IS_PROD && location.hostname !== 'localhost' && location.hostname !== '127.0.0.1') {
    var robots = document.createElement('meta');
    robots.name = 'robots';
    robots.content = 'noindex, nofollow';
    document.head.appendChild(robots);
  }

  if (!GA_MEASUREMENT_ID) return;

  function readConsent(key) {
    try {
      var raw = localStorage.getItem(key);
      if (!raw) return null;
      var data = JSON.parse(raw);
      if (!data || !data.date) return null;
      var ageDays = (Date.now() - data.date) / 86400000;
      if (ageDays > CONSENT_MAX_AGE_DAYS) return null;
      return data.value; // 'granted' | 'denied'
    } catch (e) {
      return null;
    }
  }

  function saveConsent(value) {
    try {
      localStorage.setItem(STORAGE_KEY, JSON.stringify({ value: value, date: Date.now() }));
    } catch (e) { /* stockage indisponible : le bandeau réapparaîtra */ }
  }

  var loaded = false;
  function loadAnalytics() {
    if (loaded) return;
    loaded = true;
    window.dataLayer = window.dataLayer || [];
    window.gtag = function () { window.dataLayer.push(arguments); };
    window.gtag('js', new Date());
    // Hors production (staging, local) : mode débogage, visible dans GA4 > DebugView
    // et exclu des rapports par le filtre « Trafic des développeurs ».
    var config = { anonymize_ip: true };
    if (!IS_PROD) config.debug_mode = true;
    window.gtag('config', GA_MEASUREMENT_ID, config);
    var s = document.createElement('script');
    s.async = true;
    s.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(GA_MEASUREMENT_ID);
    document.head.appendChild(s);
    trackClicks();
  }

  var metricoolLoaded = false;
  function loadMetricool() {
    if (metricoolLoaded || !METRICOOL_HASH || !IS_PROD) return;
    if (/^\/cours\/(?!(index\.php)?$)/.test(location.pathname)) return;
    metricoolLoaded = true;
    var s = document.createElement('script');
    s.async = true;
    s.src = 'https://tracker.metricool.com/resources/be.js';
    s.onload = function () {
      if (window.beTracker) window.beTracker.t({ hash: METRICOOL_HASH });
    };
    document.head.appendChild(s);
  }

  function deleteGaCookies() {
    document.cookie.split(';').forEach(function (c) {
      var name = c.split('=')[0].trim();
      if (name.indexOf('_ga') === 0) {
        var host = location.hostname.replace(/^www\./, '');
        ['', '; domain=' + host, '; domain=.' + host].forEach(function (d) {
          document.cookie = name + '=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/' + d;
        });
      }
    });
  }

  /* Événements utiles au suivi des conversions (prise de contact, inscriptions). */
  function trackClicks() {
    document.addEventListener('click', function (e) {
      var a = e.target.closest && e.target.closest('a[href]');
      if (!a || !window.gtag) return;
      var href = a.getAttribute('href') || '';
      if (href.indexOf('mailto:') === 0) {
        window.gtag('event', 'contact_email', { link_url: href });
      } else if (href.indexOf('tel:') === 0) {
        window.gtag('event', 'contact_phone', { link_url: href });
      } else if (/calendar\.app\.google|calendly|zcal|cal\.com|tidycal|acuityscheduling|eventbrite|zeffy|stripe|paypal/i.test(href)) {
        window.gtag('event', 'booking_click', { link_url: a.href, link_text: (a.textContent || '').trim().slice(0, 80) });
      } else if (a.hostname && a.hostname !== location.hostname) {
        window.gtag('event', 'outbound_click', { link_url: a.href });
      }
    }, true);
  }

  var banner;
  function hideBanner() {
    if (banner && banner.parentNode) banner.parentNode.removeChild(banner);
    banner = null;
  }

  function showBanner() {
    if (banner) return;
    banner = document.createElement('div');
    banner.setAttribute('role', 'dialog');
    banner.setAttribute('aria-live', 'polite');
    banner.setAttribute('aria-label', 'Témoins de mesure d’audience');
    // Reprend le thème du site (dist/theme.css) avec des valeurs de secours.
    banner.style.cssText = [
      'position:fixed', 'left:16px', 'right:16px', 'bottom:16px', 'z-index:9999',
      'max-width:560px', 'margin:0 auto', 'padding:20px 22px',
      'background:var(--paper,#fff)', 'color:var(--ink-soft,#2b2b2b)',
      'border:1px solid var(--line,#e6e6e6)', 'border-radius:var(--r-lg,22px)',
      'font:15px/1.5 var(--sans,"Instrument Sans","Helvetica Neue",Arial,sans-serif)',
      'box-shadow:0 12px 40px rgba(0,0,0,.12)'
    ].join(';');
    var btn = 'cursor:pointer;padding:10px 20px;border-radius:var(--r-pill,999px);font:inherit;font-weight:500;border:1px solid var(--ink,#000);';
    banner.innerHTML =
      '<p style="margin:0 0 16px">J\u2019utilise des témoins de mesure d\u2019audience (Google Analytics et Metricool) ' +
      'pour comprendre quelles pages vous sont utiles et améliorer le site. Ils ne sont déposés qu\u2019avec votre accord. ' +
      '<a href="/confidentialite.html#cookies" style="color:var(--ink,#000);text-decoration:underline">En savoir plus</a></p>' +
      '<div style="display:flex;gap:10px;flex-wrap:wrap;justify-content:flex-end">' +
      '<button type="button" data-consent="denied" style="' + btn + 'background:transparent;color:var(--ink,#000)">Refuser</button>' +
      '<button type="button" data-consent="granted" style="' + btn + 'background:var(--ink,#000);color:var(--paper,#fff)">Accepter</button>' +
      '</div>';
    banner.addEventListener('click', function (e) {
      var v = e.target.getAttribute && e.target.getAttribute('data-consent');
      if (!v) return;
      saveConsent(v);
      hideBanner();
      if (v === 'granted') {
        loadAnalytics();
        loadMetricool();
      } else {
        deleteGaCookies();
        if (loaded || metricoolLoaded) location.reload(); // décharge les scripts déjà présents
      }
    });
    document.body.appendChild(banner);
  }

  /* Lien « Gérer mes témoins » : tout élément portant l'attribut data-consent-open. */
  document.addEventListener('click', function (e) {
    var el = e.target.closest && e.target.closest('[data-consent-open]');
    if (!el) return;
    e.preventDefault();
    showBanner();
  });

  function init() {
    var consent = readConsent(STORAGE_KEY);
    if (consent === 'granted') {
      loadAnalytics();
      loadMetricool();
    } else if (consent === null) {
      // Un ancien refus reste un refus ; un ancien accord ne vaut que pour Google :
      // on redemande avant de charger Metricool.
      var old = readConsent(OLD_STORAGE_KEY);
      if (old === 'denied') return;
      if (old === 'granted') loadAnalytics();
      showBanner();
    }
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
