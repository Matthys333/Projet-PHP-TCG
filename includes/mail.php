<?php
// Envoi de mail via SMTP, écrit à la main avec fsockopen (pas de librairie).
// On parle directement au serveur SMTP avec les commandes du protocole :
// EHLO, (STARTTLS), (AUTH LOGIN), MAIL FROM, RCPT TO, DATA, QUIT.

require_once __DIR__ . '/../config.php';

// Lire la réponse du serveur SMTP (peut faire plusieurs lignes)
function smtp_lire($connexion)
{
    $reponse = '';
    while (($ligne = fgets($connexion, 515)) !== false) {
        $reponse .= $ligne;
        // La dernière ligne a un espace après le code (ex: "250 OK")
        if (isset($ligne[3]) && $ligne[3] === ' ') {
            break;
        }
    }
    return $reponse;
}

// Envoyer une commande et vérifier le code de réponse attendu
function smtp_commande($connexion, $commande, $code_attendu)
{
    fwrite($connexion, $commande . "\r\n");
    $reponse = smtp_lire($connexion);
    if (substr($reponse, 0, 3) !== (string) $code_attendu) {
        error_log('SMTP : réponse inattendue à "' . $commande . '" : ' . $reponse);
        return false;
    }
    return true;
}

// Envoyer un mail. Retourne true si le mail est parti, false sinon.
function envoyer_mail($destinataire, $sujet, $message)
{
    $connexion = @fsockopen(SMTP_HOST, SMTP_PORT, $errno, $errstr, 10);
    if (!$connexion) {
        error_log('SMTP : connexion impossible : ' . $errstr);
        return false;
    }

    // Message d'accueil du serveur (code 220)
    if (substr(smtp_lire($connexion), 0, 3) !== '220') {
        fclose($connexion);
        return false;
    }

    $ok = smtp_commande($connexion, 'EHLO tcg-l2.local', 250);

    // Chiffrement STARTTLS si demandé dans la config
    if ($ok && SMTP_TLS === 'oui') {
        $ok = smtp_commande($connexion, 'STARTTLS', 220);
        if ($ok) {
            $ok = stream_socket_enable_crypto($connexion, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
        }
        if ($ok) {
            $ok = smtp_commande($connexion, 'EHLO tcg-l2.local', 250);
        }
    }

    // Authentification si un utilisateur est configuré
    if ($ok && SMTP_USER !== '') {
        $ok = smtp_commande($connexion, 'AUTH LOGIN', 334)
            && smtp_commande($connexion, base64_encode(SMTP_USER), 334)
            && smtp_commande($connexion, base64_encode(SMTP_PASS), 235);
    }

    // On enlève les retours à la ligne pour éviter l'injection d'en-têtes
    $destinataire = str_replace(["\r", "\n"], '', $destinataire);
    $sujet = str_replace(["\r", "\n"], '', $sujet);

    $ok = $ok
        && smtp_commande($connexion, 'MAIL FROM:<' . MAIL_FROM . '>', 250)
        && smtp_commande($connexion, 'RCPT TO:<' . $destinataire . '>', 250)
        && smtp_commande($connexion, 'DATA', 354);

    if ($ok) {
        $contenu = 'From: ' . NOM_SITE . ' <' . MAIL_FROM . ">\r\n";
        $contenu .= 'To: <' . $destinataire . ">\r\n";
        $contenu .= 'Subject: =?UTF-8?B?' . base64_encode($sujet) . "?=\r\n";
        $contenu .= 'Date: ' . date('r') . "\r\n";
        $contenu .= "MIME-Version: 1.0\r\n";
        $contenu .= "Content-Type: text/plain; charset=UTF-8\r\n";
        $contenu .= "Content-Transfer-Encoding: 8bit\r\n";
        $contenu .= "\r\n";
        // Une ligne qui commence par "." doit être doublée (règle SMTP)
        $corps = str_replace("\n.", "\n..", str_replace("\r\n", "\n", $message));
        $contenu .= str_replace("\n", "\r\n", $corps) . "\r\n";
        $ok = smtp_commande($connexion, $contenu . '.', 250);
    }

    smtp_commande($connexion, 'QUIT', 221);
    fclose($connexion);
    return $ok;
}
