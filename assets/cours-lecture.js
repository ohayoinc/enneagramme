/* Page de lecture : suit la part vraiment regardée, reprend où l'on s'était arrêté, enregistre les notes. */
(function () {
  'use strict';
  var PARTS = 20;
  var page = document.querySelector('.watch'), cadre = document.getElementById('lecteur');
  var vues = +page.dataset.tranches, reprise = +page.dataset.position, envoyees = vues;
  var joue = [], dernier = null, position = reprise, dureeTotale = 0, envoyeA = 0;
  for (var i = 0; i < PARTS; i++) { joue.push(0); }

  function envoie(champs, suite) {
    var d = new URLSearchParams(champs);
    d.set('cours', page.dataset.cours); d.set('js', '1');
    fetch('/cours/avancee.php', { method: 'POST', body: d, keepalive: true, credentials: 'same-origin' })
      .then(function (r) { if (!r.ok) { throw 0; } return r.json(); }).then(suite).catch(function () { suite(null); });
  }

  function affiche(r) {
    if (!r) { envoyees = -1; return; }   // sera renvoyé à la prochaine occasion
    var b = page.querySelector('.suivi .barre');
    b.setAttribute('aria-valuenow', r.pourcent); b.firstElementChild.style.width = r.pourcent + '%';
    document.getElementById('etat').textContent = r.termine ? 'Terminé' : r.pourcent + '\u00a0% vu';
    page.querySelector('[name=valeur]').value = r.termine ? 0 : 1;
    page.querySelector('.suivi .petit').textContent = r.termine ? 'Marquer à revoir' : 'Marquer comme terminé';
  }

  function garde() {
    if (dernier === null) { return; }
    envoyees = vues; envoyeA = Date.now();
    envoie({ action: 'vu', tranches: vues, position: Math.floor(position) }, affiche);
  }

  function avance(t) {
    dureeTotale = t.duration || dureeTotale;
    if (!dureeTotale) { return; }
    var pas = dernier === null ? 0 : t.seconds - dernier;
    dernier = position = t.seconds;
    var n = Math.min(PARTS - 1, Math.floor(PARTS * t.seconds / dureeTotale));
    // Un saut dans la vidéo n'est pas du temps regardé ; une part compte quand on en a vu la moitié.
    if (pas > 0 && pas <= 3) { joue[n] += pas; }
    if (joue[n] >= dureeTotale / PARTS / 2) { vues |= 1 << n; }
    if (vues !== envoyees || Date.now() - envoyeA > 20000) { garde(); }
  }

  // Image de départ : la miniature du cours, retirée dès que la lecture commence.
  var depart = document.getElementById('depart');
  function ouvre() { if (depart) { depart.remove(); depart = null; } }

  cadre.src = cadre.dataset.src;
  if (window.playerjs) {
    var lecteur = new playerjs.Player(cadre), lance = false;
    if (depart) {
      depart.hidden = false;
      depart.addEventListener('click', function () {
        lecteur.play();
        setTimeout(ouvre, 2500);   // si le navigateur refuse, le bouton du lecteur prend le relais
      });
    }
    lecteur.on('ready', function () {
      lecteur.on('play', function () {
        ouvre();
        if (!lance && reprise > 10) { lecteur.setCurrentTime(reprise); }
        lance = true;
      });
      lecteur.on('timeupdate', avance);
      lecteur.on('pause', garde);
      lecteur.on('ended', function () { if (joue[PARTS - 1] > 0) { vues |= 1 << (PARTS - 1); } position = 0; garde(); });
    });
  }
  document.addEventListener('visibilitychange', function () { if (document.hidden) { garde(); } });

  page.querySelector('.suivi form').addEventListener('submit', function (ev) {
    ev.preventDefault();
    envoie({ action: 'termine', valeur: this.valeur.value }, affiche);
  });

  var notes = document.getElementById('notes'), etat = document.getElementById('note-etat'), texte = notes.texte, garde_note = texte.value, minuterie;
  function enregistre() {
    clearTimeout(minuterie);
    if (texte.value === garde_note) { return; }
    var v = texte.value;
    envoie({ action: 'note', texte: v }, function (r) {
      if (r) { garde_note = v; }
      etat.textContent = r ? 'Notes enregistrées.' : "Vos notes n'ont pas pu être enregistrées. Réessayez dans un instant.";
    });
  }
  texte.addEventListener('input', function () { etat.textContent = ''; clearTimeout(minuterie); minuterie = setTimeout(enregistre, 1500); });
  texte.addEventListener('blur', enregistre);
  notes.addEventListener('submit', function (ev) { ev.preventDefault(); if (texte.value === garde_note) { etat.textContent = 'Notes enregistrées.'; } enregistre(); });
})();
