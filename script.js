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
  navMenu.querySelectorAll('a').forEach(function (a) {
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
  if (!form) return;
  var retour = document.getElementById('form-retour');
  var btn = form.querySelector('button[type=submit]');
  // Adresse du club : celle du lien mailto de la page (une seule source à modifier, dans le HTML)
  var lienMail = document.querySelector('a[href^="mailto:"]');
  var CONTACT = lienMail ? lienMail.getAttribute('href').slice(7) : 'contact@petanque-plomelin.fr';
  var champs = ['nom', 'email', 'message'].map(function (id) { return document.getElementById(id); });

  function afficher(type, texte) {
    retour.className = 'form-message ' + type;
    // vidé puis rempli un instant après : un message identique au précédent est quand même annoncé
    retour.textContent = '';
    setTimeout(function () { retour.textContent = texte; }, 50);
  }

  // Un champ corrigé n'est plus signalé en erreur
  champs.forEach(function (champ) {
    champ.addEventListener('input', function () {
      if (champ.checkValidity()) {
        champ.removeAttribute('aria-invalid');
        champ.removeAttribute('aria-describedby');
      }
    });
  });

  form.addEventListener('submit', function (e) {
    e.preventDefault();

    // Le formulaire est en "novalidate" : on vérifie ici pour afficher un message clair
    var invalides = champs.filter(function (champ) {
      var ok = champ.checkValidity() && champ.value.trim() !== '';
      if (ok) {
        champ.removeAttribute('aria-invalid');
        champ.removeAttribute('aria-describedby');
      } else {
        // le lecteur d'écran lit l'explication en arrivant sur le champ
        champ.setAttribute('aria-invalid', 'true');
        champ.setAttribute('aria-describedby', 'form-retour');
      }
      return !ok;
    });
    if (invalides.length) {
      afficher('erreur', 'Merci de remplir votre nom, un email valide et votre message.');
      invalides[0].focus();
      return;
    }

    btn.disabled = true;
    btn.textContent = 'Envoi...';

    // Accept: JSON -> mail.php répond en JSON (sans JavaScript, il renvoie une page lisible)
    fetch('mail.php', { method: 'POST', body: new FormData(form), headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (data.ok) {
          afficher('succes', 'Message envoyé ! On vous répondra bientôt.');
          form.reset();
        } else {
          // Refus expliqué par le serveur (email invalide, trop de messages…)
          var motif = data.erreur || 'erreur inconnue';
          afficher('erreur', 'Message non envoyé : ' + motif.charAt(0).toLowerCase() + motif.slice(1) + '. Vous pouvez aussi écrire à ' + CONTACT + '.');
        }
      })
      .catch(function () {
        // Pas de réponse lisible (réseau coupé, serveur indisponible)
        afficher('erreur', 'Oups, le message n\'est pas parti. Réessayez ou écrivez-nous à ' + CONTACT + '.');
      })
      .finally(function () {
        btn.disabled = false;
        btn.textContent = 'Envoyer';
      });
  });
})();
