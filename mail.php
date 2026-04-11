<?php
// ============================================
// mail.php — Envoi de mail de contact
// ============================================

header('Content-Type: application/json; charset=utf-8');

// Adresse qui REÇOIT les messages
define('DESTINATAIRE', 'contact@petanque-plomelin.fr');

// Sécurité : on n'accepte que les POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'erreur' => 'Méthode non autorisée']);
    exit;
}

// Récupération et nettoyage des champs
$nom     = trim(strip_tags($_POST['nom']     ?? ''));
$email   = trim(strip_tags($_POST['email']   ?? ''));
$message = trim(strip_tags($_POST['message'] ?? ''));

// Validation basique
if (empty($nom) || empty($email) || empty($message)) {
    echo json_encode(['ok' => false, 'erreur' => 'Champs manquants']);
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['ok' => false, 'erreur' => 'Email invalide']);
    exit;
}

// Construction du mail
$sujet = '=?UTF-8?B?' . base64_encode('[Pétanque Plomelin] Message de ' . $nom) . '?=';

$corps  = "Vous avez reçu un message depuis le site petanque-plomelin.fr\n\n";
$corps .= "Nom    : " . $nom . "\n";
$corps .= "Email  : " . $email . "\n";
$corps .= "-------------------------------------------\n\n";
$corps .= $message . "\n";

$headers  = "From: noreply@petanque-plomelin.fr\r\n";
$headers .= "Reply-To: " . $email . "\r\n";
$headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
$headers .= "X-Mailer: PHP/" . phpversion();

// Envoi
$envoye = mail(DESTINATAIRE, $sujet, $corps, $headers);

if ($envoye) {
    echo json_encode(['ok' => true]);
} else {
    echo json_encode(['ok' => false, 'erreur' => 'Échec de l\'envoi']);
}
