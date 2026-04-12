# CLAUDE.md — Pétanque Plomelin

## Objectif
Site vitrine simple, rapide et maintenable pour un club de pétanque.
Stack volontairement minimaliste : HTML, CSS, JS vanilla, PHP (mail).

---

## 1. Think Before Coding

- Ne fais PAS d’hypothèses sur des features non demandées
- Si une demande est ambiguë → pose une question avant de coder
- Si plusieurs options existent → propose les options brièvement
- Si une solution est inutilement complexe → propose plus simple

---

## 2. Simplicity First

- Code le PLUS SIMPLE possible
- Pas de framework
- Pas d’abstraction inutile
- Pas de config ou options non demandées
- Pas de JS si HTML/CSS suffit
- Si une feature peut être faite en 20 lignes → ne pas en faire 100

Test mental :
→ “Est-ce qu’un dev senior dirait que c’est trop compliqué ?”
Si oui → simplifier

---

## 3. Surgical Changes

Quand tu modifies du code existant :

- Ne touche QUE ce qui est demandé
- Ne refactor PAS le reste
- Ne change PAS le style existant
- Ne supprime PAS du code existant sauf si lié à ta modif
- Si tu vois du code mort → le SIGNALER seulement

---

## 4. Goal-Driven Execution

Toujours définir un résultat vérifiable :

Exemples :

- “Le formulaire envoie un email et affiche un message de succès”
- “Le menu burger s’ouvre et se ferme au clic”
- “Le site reste sur la page et n’ouvre plus de PDF”

Si possible :
1. Implémenter
2. Vérifier comportement attendu
3. Corriger si besoin

---

## Règles spécifiques projet

### Frontend

- HTML sémantique
- CSS simple (pas de Tailwind, pas de framework)
- Responsive mobile obligatoire
- Pas de JS complexe inutile

### UX

- Pas de redirection vers PDF → contenu affiché dans le site
- Navigation simple
- Temps de chargement rapide
- Boutons clairs (contact, email, etc.)

### Contact

- Formulaire → PHP mail existant
- UX simple :
  - loading
  - succès
  - erreur

---

## Interdictions

- ❌ Ajouter des librairies
- ❌ Créer des composants complexes
- ❌ Refactor global du site
- ❌ Ajouter des features non demandées
- ❌ Complexifier le CSS ou JS

---

## Priorités

1. Simplicité
2. Lisibilité
3. Performance
4. UX claire

---

## Philosophie

Ce projet n’est PAS une app.
C’est un site vitrine local.

→ Chaque ligne de code doit être justifiée.
→ Si ça peut être supprimé, c’est mieux.