// ============================================
// script.js — commun à toutes les pages (menu mobile) + formulaire de contact (accueil)
// ============================================

// ---- Menu mobile ----
(function () {
  var burger = document.getElementById('burger');
  var navMenu = document.getElementById('nav-menu');
  if (!burger || !navMenu) return;

  function setMenu(open) {
    navMenu.classList.toggle('open', open);
    burger.setAttribute('aria-expanded', String(open));
    burger.setAttribute('aria-label', open ? 'Fermer le menu' : 'Ouvrir le menu');
  }
  burger.addEventListener('click', function () {
    setMenu(!navMenu.classList.contains('open'));
  });
  // Le menu se referme quand on choisit une rubrique, ou avec Échap
  Array.prototype.forEach.call(navMenu.querySelectorAll('a'), function (a) { // (NodeList.forEach absent des navigateurs de 2017)
    a.addEventListener('click', function () { setMenu(false); });
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && navMenu.classList.contains('open')) {
      setMenu(false);
      burger.focus();
    }
  });
})();

// ---- Formulaire de contact (page d'accueil seulement) ----
(function () {
  var form = document.getElementById('contact-form');
  // Navigateur trop ancien (pas de fetch) : le formulaire part normalement vers mail.php, sans script
  if (!form || !window.fetch || !window.Promise) return;
  // Le script vérifie lui-même (messages clairs) ; sans JavaScript, c'est le navigateur qui vérifie
  form.noValidate = true;
  var retour = document.getElementById('form-retour');
  var btn = form.querySelector('button[type=submit]');
  // Adresse du club : celle du lien mailto de la page (une seule source à modifier, dans le HTML)
  var lienMail = document.querySelector('a[href^="mailto:"]');
  var CONTACT = lienMail ? lienMail.getAttribute('href').slice(7) : 'contact@petanque-plomelin.fr';
  var champs = ['nom', 'email', 'message'].map(function (id) { return document.getElementById(id); });
  var rempli = function (champ) { return champ.checkValidity() && champ.value.trim() !== ''; };

  // Hébergement sans PHP (GitHub Pages, fichier ouvert en local) : mail.php ne peut pas envoyer.
  // Le message s'ouvre alors tout prêt dans la messagerie du visiteur, adressé au club.
  var SANS_PHP = /\.github\.io$/.test(location.hostname) || location.protocol === 'file:';
  function ouvrirMessagerie() {
    var piege = document.getElementById('hp-contact');
    if (piege && piege.value) return; // robot anti-spam : rien n'est envoyé
    var nom = champs[0].value.trim(), email = champs[1].value.trim(), message = champs[2].value.trim();
    var sujet = 'Message du site — ' + nom;
    var signature = '\n\n— ' + nom + ' (' + email + ')';
    // les messageries refusent les liens trop longs (environ 2 000 caractères) : message raccourci si besoin
    var lien = function (texte) { return 'mailto:' + CONTACT + '?subject=' + encodeURIComponent(sujet) + '&body=' + encodeURIComponent(texte + signature); };
    var texte = message;
    while (lien(texte).length > 1900 && texte.length > 0) texte = texte.slice(0, Math.floor(texte.length * 0.9));
    if (texte !== message) texte += ' […] (message raccourci : complétez-le avant l’envoi)';
    afficher('succes', 'Votre messagerie s’ouvre avec le message prêt : il ne reste qu’à l’envoyer. Rien ne s’ouvre ? Écrivez-nous à ' + CONTACT + '.');
    window.location.href = lien(texte);
  }

  function signaler(champ, enErreur) {
    if (enErreur) {
      // le lecteur d'écran lit l'explication (#form-retour) en arrivant sur le champ
      champ.setAttribute('aria-invalid', 'true');
      champ.setAttribute('aria-describedby', 'form-retour');
    } else {
      champ.removeAttribute('aria-invalid');
      champ.removeAttribute('aria-describedby');
    }
  }

  var focusChamp = false;

  /** Message affiché, puis curseur placé sur le champ en cause (après le message, pour qu'il soit lu). */
  function erreurSur(champ, texte) {
    afficher('erreur', texte);
    signaler(champ, true);
    focusChamp = true; // le bouton ne reprend pas le focus : il va au champ
    setTimeout(function () { champ.focus(); focusChamp = false; }, 100);
  }

  function afficher(type, texte) {
    retour.className = 'form-message ' + type;
    // vidé puis rempli un instant après : un message identique au précédent est quand même annoncé
    retour.textContent = '';
    setTimeout(function () { retour.textContent = texte; }, 50);
  }

  // Un champ corrigé n'est plus signalé en erreur
  champs.forEach(function (champ) {
    champ.addEventListener('input', function () {
      if (rempli(champ)) signaler(champ, false);
    });
  });

  form.addEventListener('submit', function (e) {
    e.preventDefault();

    // Le formulaire est en "novalidate" : on vérifie ici pour afficher un message clair
    var invalides = champs.filter(function (champ) {
      var ok = rempli(champ);
      signaler(champ, !ok);
      return !ok;
    });
    if (invalides.length) {
      erreurSur(invalides[0], 'Merci de remplir votre nom, un email valide et votre message.');
      return;
    }
    if (SANS_PHP) { ouvrirMessagerie(); return; }

    btn.disabled = true;
    btn.textContent = 'Envoi...';
    function reactiver() {
      btn.disabled = false;
      btn.textContent = 'Envoyer';
      // le bouton désactivé a perdu le focus : on le lui rend si rien d'autre ne l'a pris
      // (sinon le clavier et le lecteur d'écran repartent du haut de la page)
      if (!focusChamp && (!document.activeElement || document.activeElement === document.body)) btn.focus({ preventScroll: true });
    }

    // Accept: JSON -> mail.php répond en JSON (sans JavaScript, il renvoie une page lisible)
    fetch('mail.php', { method: 'POST', body: new FormData(form), headers: { 'Accept': 'application/json' } })
      .then(function (r) {
        if (r.status === 404 || r.status === 405 || r.status === 501) { ouvrirMessagerie(); return { ok: 'messagerie' }; }
        return r.json();
      })
      .then(function (data) {
        if (data.ok === 'messagerie') return;
        if (data.ok) {
          afficher('succes', 'Message envoyé ! On vous répondra bientôt.');
          form.reset();
        } else {
          // Refus expliqué par le serveur (email invalide, trop de messages…)
          var motif = data.erreur || 'erreur inconnue';
          var texte = 'Message non envoyé : ' + motif.charAt(0).toLowerCase() + motif.slice(1) + '. Vous pouvez aussi écrire à ' + CONTACT + '.';
          var champ = data.champ && document.getElementById(data.champ);
          if (champ) erreurSur(champ, texte);
          else afficher('erreur', texte);
        }
      })
      .catch(function () {
        // Pas de réponse lisible (réseau coupé, serveur indisponible)
        afficher('erreur', 'Oups, le message n\'est pas parti. Réessayez ou écrivez-nous à ' + CONTACT + '.');
      })
      // (pas de .finally : absent des navigateurs de 2017, le bouton resterait bloqué)
      .then(reactiver, reactiver);
  });
})();
