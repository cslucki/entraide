<?php

// TASK-1659 — invitation directe a une Organization (creation de comptes en
// masse, SuperAdmin). Distinct de loops.php : pas de message personnalise,
// pas de formulaire d'inscription intermediaire.

return [

    // E-mail (repli Blade, quand le SystemEmailTemplate 'organization_invitation' manque)
    'mail_subject' => 'Ton accès à :organization',
    'mail_heading' => 'Tu es invité·e à rejoindre :organization',
    'mail_greeting' => 'Bonjour :name,',
    'mail_body' => ':sender t\'invite à rejoindre :organization sur BouclePro.',
    'mail_cta' => 'Rejoindre :organization',
    'mail_expires' => 'Ce lien expire le :date.',

    // Page publique d'atterrissage
    'landing_eyebrow' => 'Invitation BouclePro',
    'landing_unknown_organization' => 'Organisation',
    'landing_sent_to' => 'Invitation envoyée à',
    'landing_expires_on' => 'Expire le',
    'landing_revoked' => 'Ce lien d\'invitation a été révoqué.',
    'landing_expired' => 'Ce lien d\'invitation a expiré.',
    'landing_already_accepted' => 'Cette invitation a déjà été utilisée. Ton compte existe : connecte-toi avec ton adresse email.',
    'landing_cta_sign_in' => 'Se connecter',
    'landing_forgot_password_hint' => 'Tu n\'as pas encore choisi de mot de passe ? Utilise « Mot de passe oublié » sur la page de connexion.',
    'landing_body' => 'Clique sur le bouton ci-dessous pour créer ton accès à :organization.',
    'landing_cta_join' => 'Rejoindre :organization',
    'landing_cta_enter' => 'Accéder à mon espace',
    'landing_no_password_needed' => 'Tu choisiras ton mot de passe juste après.',

    // Deuxieme etape : definir son mot de passe
    'password_title' => 'Choisis ton mot de passe',
    'password_intro' => 'Ton accès est créé. Définis un mot de passe pour pouvoir te reconnecter ensuite.',
    'password_email_label' => 'Adresse email',
    'password_label' => 'Mot de passe',
    'password_confirm_label' => 'Confirme le mot de passe',
    'password_cta' => 'Enregistrer et continuer',
    'password_set' => 'Ton mot de passe est enregistré. Bienvenue !',

    // Redirections apres tentative d'acceptation
    'welcome' => 'Bienvenue dans :organization.',
    'flash_already_accepted' => 'Cette invitation a déjà été utilisée. Connecte-toi avec ton adresse email.',
    'flash_account_already_exists' => 'Un compte existe déjà pour cette adresse. Connecte-toi avec ton adresse email.',
    'flash_expired' => 'Ce lien d\'invitation a expiré.',
    'flash_revoked' => 'Ce lien d\'invitation a été révoqué.',
    // TASK-1787 — distinct de `flash_sandbox_forbidden` : les deux refusent,
    // mais « monde de demonstration » serait faux pour une fermeture.
    'flash_registration_closed' => 'Les inscriptions sont fermées sur cette organisation : cette invitation ne peut plus être acceptée.',
    'flash_sandbox_forbidden' => 'Cette organisation n\'accepte pas d\'invitation directe.',
    // TASK-1732 (A6) — remplace `flash_email_used_elsewhere`, qui disait
    // « cette adresse est déjà associée à un autre compte BouclePro » : une
    // information sur les autres Organizations, livrée à un visiteur non
    // authentifié. Le refus restant ne concerne plus qu'un compte sans
    // Organization, et il reste muet sur sa cause (arbitrage MASTER B).
    'flash_not_invitable' => 'Cette invitation ne peut pas être acceptée. Contacte le support.',
    'flash_invalid' => 'Ce lien d\'invitation n\'est pas valide.',

    // « Host de test » (local/testing uniquement)
    'host_label' => 'Host de test',
    'host_help' => 'Optionnel — permet de générer les liens d\'invitation vers un tunnel local de test.',
    'host_placeholder' => 'https://exemple.trycloudflare.com',
    'host_invalid' => 'Indiquez seulement une base d\'URL (https://hôte), sans chemin, paramètre, ancre ni identifiants.',
    'host_not_allowed_here' => 'Le host de test n\'est pas disponible dans cet environnement.',
    'host_badge' => 'Host test',

    // Surface SuperAdmin
    'admin_sandbox_forbidden' => 'Cette organisation est un monde de démonstration : aucune invitation réelle n\'y est envoyée.',
    'admin_resent' => 'Invitation relancée, email programmé pour renvoi.',
    'admin_resend_impossible' => 'Cette invitation ne peut plus être relancée.',
    'admin_revoked' => 'Invitation révoquée.',
    'admin_revoke_impossible' => 'Seule une invitation en attente peut être révoquée.',
    // TASK-1917 C1
    'admin_delete' => 'Supprimer',
    'admin_delete_confirm' => 'Supprimer définitivement cette invitation ? Son lien ne fonctionnera plus. Le compte éventuellement créé avec elle n’est pas supprimé.',
    'admin_deleted' => 'Invitation supprimée.',
    // TASK-1918 C1
    'admin_create_account' => 'Créer un compte',

];
