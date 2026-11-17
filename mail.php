<?php
// ============================================
// mail.php — Envoi de mail de contact
// ============================================

// Un avertissement PHP affiché avant la réponse la casserait : on ne les affiche jamais ici
ini_set('display_errors', '0');

// Le script de la page demande du JSON ; sans JavaScript, le formulaire arrive ici directement
// et on répond par une petite page lisible avec un lien de retour.
define('REPONSE_JSON', strpos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false);
header(REPONSE_JSON ? 'Content-Type: application/json; charset=utf-8' : 'Content-Type: text/html; charset=utf-8');

// Adresse qui REÇOIT les messages, et adresse d'expédition (du même domaine, pour ne pas finir en spam)
define('DESTINATAIRE', 'contact@petanque-plomelin.fr');
define('EXPEDITEUR', 'noreply@petanque-plomelin.fr');

// Limites anti-abus
define('MAX_NOM', 100);
define('MAX_EMAIL', 200);
define('MAX_MESSAGE', 5000);
define('MAX_ENVOIS_PAR_HEURE', 5);   // par adresse IP (par bloc /64 en IPv6)

/** $champ : le champ en cause (nom, email, message), pour que la page le signale et y place le curseur. */
function repondre($ok, $erreur = null, $code = 200, $champ = null) {
    http_response_code($code);
    if (REPONSE_JSON) {
        echo json_encode($ok ? ['ok' => true] : array_filter(['ok' => false, 'erreur' => $erreur, 'champ' => $champ], function ($v) { return $v !== null; }));
        exit;
    }
    $titre = $ok ? 'Message envoyé' : 'Message non envoyé';
    $texte = $ok ? 'Merci, on vous répondra bientôt.'
                 : htmlspecialchars($erreur, ENT_QUOTES, 'UTF-8') . '. Vous pouvez aussi écrire à <a href="mailto:' . DESTINATAIRE . '">' . DESTINATAIRE . '</a>.';
    echo '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">'
       . '<meta name="robots" content="noindex"><title>' . $titre . ' — Pétanque Plomelin</title><link rel="stylesheet" href="style.css"></head>'
       . '<body><main id="contenu" class="article-contenu"><div class="article-corps"><h1>' . $titre . '</h1><p>' . $texte . '</p>'
       . ($ok ? '' : '<p>Pour corriger votre message sans le retaper, utilisez le bouton « Retour » de votre navigateur.</p>')
       . '<p><a href="./" class="lien-lire">← Retour au site</a></p></div></main></body></html>';
    exit;
}

// Sécurité : on n'accepte que les POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    repondre(false, 'Méthode non autorisée', 405);
}

// Piège à robots : ce champ est invisible pour un humain. S'il est rempli, c'est presque sûrement un
// robot : rien n'est envoyé. On le dit (plutôt que de faire semblant), au cas où un outil de
// remplissage automatique l'aurait rempli pour une vraie personne : elle saura écrire directement.
if (!empty($_POST['hp_contact'])) {
    repondre(false, 'Message bloqué par l\'anti-spam');
}

$brut = [
    'nom'     => (string) ($_POST['nom']     ?? ''),
    'email'   => (string) ($_POST['email']   ?? ''),
    'message' => (string) ($_POST['message'] ?? ''),
];
foreach ($brut as $valeur) {
    if (!mb_check_encoding($valeur, 'UTF-8')) {
        repondre(false, 'Caractères non reconnus dans le message');
    }
}

// Nettoyage. Le mail part en texte brut : rien n'est interprété comme du HTML, donc pas de strip_tags
// (il effaçait tout ce qui suit un « < », par exemple dans « merci <3 »).
// On retire seulement les caractères de contrôle ; les retours à la ligne du message sont gardés,
// et ramenés à « \n » pour que la longueur soit comptée comme dans le navigateur.
$nom     = trim(preg_replace('/[\x00-\x1F\x7F]/', ' ', $brut['nom']));
$email   = trim(preg_replace('/[\x00-\x1F\x7F]/', ' ', $brut['email']));
$message = str_replace(["\r\n", "\r"], "\n", $brut['message']);
$message = trim(preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/', '', $message)); // tabulations et retours à la ligne gardés

// Validation
if ($nom === '' || $email === '' || $message === '') {
    repondre(false, 'Champs manquants');
}

if (mb_strlen($nom) > MAX_NOM) repondre(false, 'Nom trop long', 200, 'nom');
if (mb_strlen($email) > MAX_EMAIL) repondre(false, 'Email trop long', 200, 'email');
if (mb_strlen($message) > MAX_MESSAGE) repondre(false, 'Message trop long', 200, 'message');

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    repondre(false, 'Email invalide', 200, 'email');
}

// ---- Limite d'envois par adresse IP ----
// Un petit fichier par adresse dans le dossier privé « .limites » à côté de ce fichier (jamais lisible
// depuis le web, et pas le dossier temporaire du serveur, partagé avec d'autres comptes). Le nom du
// fichier est une empreinte de l'adresse mêlée à un secret propre au site : les adresses n'y sont pas
// en clair. Chaque fichier est verrouillé de la lecture à l'écriture : des envois simultanés passent
// un par un. (REMOTE_ADDR suppose que l'hébergement transmet la vraie adresse du visiteur, ce qui est
// le cas d'un hébergement mutualisé classique ; derrière un CDN, tous partageraient la même limite.)
function cle_ip() {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'inconnue';
    $bin = @inet_pton($ip);
    if ($bin === false) return $ip;
    if (strlen($bin) === 16) {
        // IPv4 écrite en IPv6 (::ffff:1.2.3.4, certains serveurs) : c'est l'adresse IPv4 qui compte
        if (substr($bin, 0, 12) === str_repeat("\0", 10) . "\xff\xff") return inet_ntop(substr($bin, 12));
        // IPv6 : un abonné dispose de tout un bloc /64, on compte donc par bloc
        return bin2hex(substr($bin, 0, 8));
    }
    return $ip;
}

function dossier_limites() {
    $dossier = __DIR__ . '/.limites';
    if (!is_dir($dossier)) @mkdir($dossier, 0700, true);
    if (!is_dir($dossier) || !is_writable($dossier)) return null;
    // jamais lisible depuis le web (Apache) ; vérifié à chaque fois
    if (!file_exists($dossier . '/.htaccess')) @file_put_contents($dossier . '/.htaccess', "Require all denied\n");
    return $dossier;
}

/** Secret propre au site, créé une seule fois. null si impossible. */
function secret_limites($dossier) {
    $fichier = $dossier . '/plomelin-contact.secret';
    for ($essai = 0; $essai < 3; $essai++) {
        $secret = @file_get_contents($fichier);
        if (is_string($secret) && strlen($secret) === 64) return $secret;
        // fichier vide ou tronqué (envoi interrompu pendant sa création) et pas en cours d'écriture :
        // on le recrée, sinon le formulaire resterait bloqué
        if (is_string($secret) && @filemtime($fichier) < time() - 10) @unlink($fichier);
        // création exclusive (« x ») : deux envois simultanés ne peuvent pas écrire deux secrets
        $f = @fopen($fichier, 'x');
        if ($f) {
            $secret = bin2hex(random_bytes(32));
            $ok = fwrite($f, $secret) === 64;
            fclose($f);
            if ($ok) return $secret;
            @unlink($fichier);
            return null;
        }
        usleep(50000); // un autre envoi est en train de le créer : on relit
    }
    return null;
}

/** Ouvre et verrouille un compteur. Vérifie qu'il n'a pas été effacé (ménage) pendant l'attente du verrou. */
function ouvrir_compteur($chemin) {
    for ($essai = 0; $essai < 3; $essai++) {
        $f = @fopen($chemin, 'c+');
        if (!$f) return null;
        if (!flock($f, LOCK_EX)) { fclose($f); return null; }
        clearstatcache(true, $chemin);
        $surDisque = @stat($chemin);
        if ($surDisque && $surDisque['ino'] === fstat($f)['ino']) return $f;
        fclose($f); // effacé entre-temps : on rouvre le nouveau
    }
    return null;
}

/** Heures d'envoi de moins d'une heure contenues dans un compteur ouvert. */
function envois_recents($f, $maintenant) {
    rewind($f);
    $lu = json_decode((string) stream_get_contents($f), true);
    return is_array($lu) ? array_values(array_filter($lu, function ($t) use ($maintenant) {
        return is_int($t) && $t > $maintenant - 3600;
    })) : [];
}

function ecrire_envois($f, $envois) {
    ftruncate($f, 0);
    rewind($f);
    fwrite($f, json_encode($envois));
    fflush($f);
}

// Impossible de compter les envois : on refuse plutôt que d'ouvrir la porte au spam.
// Chaque cause a son message dans le journal d'erreurs PHP, pour savoir quoi réparer.
function indisponible($cause) {
    error_log('mail.php : formulaire bloqué, ' . $cause);
    repondre(false, 'Envoi momentanément indisponible', 503);
}
$dossier = dossier_limites();
if (!$dossier) indisponible('le dossier .limites ne peut pas être créé ou n\'est pas inscriptible par PHP');
$secret = secret_limites($dossier);
if (!$secret) indisponible('.limites/plomelin-contact.secret illisible ou impossible à créer (le supprimer)');
$compteur = $dossier . '/plomelin-contact-' . hash_hmac('sha256', cle_ip(), $secret) . '.json';
$verrou = ouvrir_compteur($compteur);
if (!$verrou) indisponible('impossible d\'ouvrir ou de verrouiller le compteur ' . basename($compteur));
$maintenant = time();
$envois = envois_recents($verrou, $maintenant);
if (count($envois) >= MAX_ENVOIS_PAR_HEURE) {
    flock($verrou, LOCK_UN);
    fclose($verrou);
    repondre(false, 'Trop de messages envoyés, réessayez dans une heure', 429);
}
// La tentative compte avant l'envoi (même si mail() échoue) : un robot ne peut pas boucler sur les échecs
$envois[] = $maintenant;
ecrire_envois($verrou, $envois);
flock($verrou, LOCK_UN);
fclose($verrou);

// Ménage à chaque envoi compté : dans tous les compteurs, les heures de plus d'une heure sont effacées,
// et un compteur vide est supprimé (durée annoncée dans les mentions légales). Un compteur en cours
// d'utilisation par un autre envoi est laissé tel quel (il sera nettoyé au prochain passage).
foreach (glob($dossier . '/plomelin-contact-*.json') ?: [] as $fichier) {
    if ($fichier === $compteur) continue;
    $f = @fopen($fichier, 'r+');
    if (!$f) continue;
    if (flock($f, LOCK_EX | LOCK_NB)) {
        $restants = envois_recents($f, $maintenant);
        if ($restants) ecrire_envois($f, $restants);
        else @unlink($fichier); // sous verrou : un envoi qui attendait ce fichier en rouvrira un neuf
        flock($f, LOCK_UN);
    }
    fclose($f);
}

// ---- Construction du mail ----
// Sujet encodé (RFC 2047), nom tronqué pour rester d'une longueur raisonnable
$sujet = mb_encode_mimeheader('[Pétanque Plomelin] Message de ' . mb_substr($nom, 0, 60), 'UTF-8', 'B', "\r\n");

$corps  = "Vous avez reçu un message depuis le site petanque-plomelin.fr\n\n";
$corps .= "Nom    : " . $nom . "\n";
$corps .= "Email  : " . $email . "\n";
$corps .= "-------------------------------------------\n\n";
$corps .= $message . "\n";

// Corps encodé en base64 : accents intacts et lignes courtes, quelle que soit la longueur du message
$headers  = "From: " . mb_encode_mimeheader('Site Pétanque Plomelin', 'UTF-8', 'B') . " <" . EXPEDITEUR . ">\r\n";
$headers .= "Reply-To: " . $email . "\r\n";
$headers .= "MIME-Version: 1.0\r\n";
$headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
$headers .= "Content-Transfer-Encoding: base64";
$corpsEncode = chunk_split(base64_encode($corps));

// Envoi, en un seul appel (un second essai pourrait envoyer le message deux fois).
// « -f » fixe l'expéditeur d'enveloppe sur le domaine du club (SPF/DMARC, moins de spam).
// Si l'hébergeur refuse « -f », l'envoi échoue et la page le dit : retirer alors le 5e paramètre.
if (mail(DESTINATAIRE, $sujet, $corpsEncode, $headers, '-f' . EXPEDITEUR)) {
    if (!REPONSE_JSON) {
        // Sans JavaScript : redirection vers une page de confirmation (un F5 ne renvoie pas le message)
        header('Location: merci.html', true, 303);
        exit;
    }
    repondre(true);
}
repondre(false, 'L\'envoi a échoué', 500);
