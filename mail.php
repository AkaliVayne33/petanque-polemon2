<?php
// ============================================
// mail.php — Envoi de mail de contact
// ============================================

// Un avertissement PHP affiché avant le JSON casserait la réponse : on ne les affiche jamais ici
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');

// Adresse qui REÇOIT les messages, et adresse d'expédition (du même domaine, pour ne pas finir en spam)
define('DESTINATAIRE', 'contact@petanque-plomelin.fr');
define('EXPEDITEUR', 'noreply@petanque-plomelin.fr');

// Limites anti-abus
define('MAX_NOM', 100);
define('MAX_EMAIL', 200);
define('MAX_MESSAGE', 5000);
define('MAX_ENVOIS_PAR_HEURE', 5);   // par adresse IP (par bloc /64 en IPv6)

function repondre($ok, $erreur = null, $code = 200) {
    http_response_code($code);
    echo json_encode($ok ? ['ok' => true] : ['ok' => false, 'erreur' => $erreur]);
    exit;
}

// Sécurité : on n'accepte que les POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    repondre(false, 'Méthode non autorisée', 405);
}

// Piège à robots : ce champ est invisible pour un humain. S'il est rempli, c'est un robot :
// on fait comme si tout allait bien (pour ne pas le renseigner) mais on n'envoie rien.
if (!empty($_POST['hp_contact'])) {
    repondre(true);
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
$message = trim(preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/', '', $message));

// Validation
if ($nom === '' || $email === '' || $message === '') {
    repondre(false, 'Champs manquants');
}

if (mb_strlen($nom) > MAX_NOM || mb_strlen($email) > MAX_EMAIL || mb_strlen($message) > MAX_MESSAGE) {
    repondre(false, 'Message trop long');
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    repondre(false, 'Email invalide');
}

// ---- Limite d'envois par adresse IP ----
// Un petit fichier par adresse, verrouillé de la lecture à l'écriture (des envois simultanés passent un
// par un). Dossier temporaire du serveur, ou à défaut un dossier « .limites » à côté de ce fichier.
// (REMOTE_ADDR suppose que l'hébergement transmet la vraie adresse du visiteur, ce qui est le cas
// d'un hébergement mutualisé classique ; derrière un CDN, tous les visiteurs partageraient la limite.)
function cle_ip() {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'inconnue';
    // IPv6 : un abonné dispose de tout un bloc /64, on compte donc par bloc
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
        $bin = inet_pton($ip);
        if ($bin !== false) return bin2hex(substr($bin, 0, 8));
    }
    return $ip;
}

function dossier_limites() {
    foreach ([sys_get_temp_dir(), __DIR__ . '/.limites'] as $dossier) {
        if (!is_dir($dossier)) {
            @mkdir($dossier, 0700, true);
            // dossier dans le site : jamais lisible depuis le web (Apache)
            if (is_dir($dossier) && $dossier !== sys_get_temp_dir()) @file_put_contents($dossier . '/.htaccess', "Require all denied\n");
        }
        if (is_dir($dossier) && is_writable($dossier)) return $dossier;
    }
    return null;
}

$dossier = dossier_limites();
$verrou = $dossier ? @fopen($dossier . '/plomelin-contact-' . hash('sha256', cle_ip()) . '.json', 'c+') : false;
if (!$verrou || !flock($verrou, LOCK_EX)) {
    // Impossible de compter les envois : on refuse plutôt que d'ouvrir la porte au spam
    error_log('mail.php : limite d\'envois indisponible (dossier non inscriptible)');
    repondre(false, 'Envoi momentanément indisponible, écrivez directement à ' . DESTINATAIRE, 503);
}
$maintenant = time();
$lu = json_decode((string) stream_get_contents($verrou), true);
$envois = is_array($lu) ? array_values(array_filter($lu, function ($t) use ($maintenant) {
    return is_int($t) && $t > $maintenant - 3600;
})) : [];
if (count($envois) >= MAX_ENVOIS_PAR_HEURE) {
    flock($verrou, LOCK_UN);
    fclose($verrou);
    repondre(false, 'Trop de messages envoyés, réessayez dans une heure', 429);
}
// La tentative compte avant l'envoi (même si mail() échoue) : un robot ne peut pas boucler sur les échecs
$envois[] = $maintenant;
ftruncate($verrou, 0);
rewind($verrou);
fwrite($verrou, json_encode($envois));
fflush($verrou);
flock($verrou, LOCK_UN);
fclose($verrou);

// Ménage de temps en temps : les fichiers de plus d'une heure ne servent plus
if (mt_rand(1, 50) === 1) {
    foreach (glob($dossier . '/plomelin-contact-*.json') ?: [] as $ancien) {
        if (@filemtime($ancien) < $maintenant - 3600) @unlink($ancien);
    }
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

// Envoi. « -f » fixe l'expéditeur d'enveloppe sur le domaine du club (SPF/DMARC) ; certains hébergeurs
// l'interdisent, d'où le second essai sans.
$envoye = mail(DESTINATAIRE, $sujet, $corpsEncode, $headers, '-f' . EXPEDITEUR)
       || mail(DESTINATAIRE, $sujet, $corpsEncode, $headers);
if ($envoye) {
    repondre(true);
}
repondre(false, 'L\'envoi a échoué', 500);
