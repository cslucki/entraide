<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Language Lines
    |--------------------------------------------------------------------------
    |
    | The following language lines are used during authentication for various
    | messages that we need to display to the user. You are free to modify
    | these language lines according to your application's requirements.
    |
    */

    'failed' => 'These credentials do not match our records.',
    'deactivated' => 'Your account has been deactivated. Please contact the administrator.',
    // TASK-1716 — see the French file: a message DISTINCT from `deactivated`.
    'closed_by_owner' => 'You closed this account. Contact an administrator if you would like it reopened, or to request the erasure of your personal data.',
    'password' => 'The provided password is incorrect.',
    'throttle' => 'Too many login attempts. Please try again in :seconds seconds.',

    // Registration
    'register_title' => 'Create an account',
    'register_title_org' => 'Join :name',
    'register_subtitle' => 'Join the Entraide community',
    'register_subtitle_org' => 'Create your account on :name',
    'register_button' => 'Create my account',

    // TASK-1714 volet 1 — the organization menu, after the first name.
    'organization_choice_label' => 'Your organization',
    'organization_choice_placeholder' => 'Choose your organization…',
    'organization_choice_current' => 'you are here',
    'organization_choice_hint' => 'Not sure which one? Stay on BouclePro — you can join an organization later.',
    'first_name_label' => 'Your first name',
    'first_name_placeholder' => 'John',
    'name_label' => 'Your last name',
    'name_placeholder' => 'Doe',
    'email_label' => 'Email address',
    'phone_label' => 'Phone number',
    'phone_placeholder' => '+1 (555) 123-4567',
    'country_label' => 'Country',
    'country_placeholder' => 'Select your country',
    'password_label' => 'Password',
    'password_show' => 'Show password',
    'password_hide' => 'Hide password',
    'password_placeholder' => '8 characters minimum',
    'password_confirm_label' => 'Confirm password',
    'has_account' => 'Already have an account?',
    'login_link' => 'Sign in',

    // Login
    'login_title' => 'Sign in',
    'login_subtitle_org' => 'Sign in to :name',
    'login_button' => 'Sign in',
    'remember_me' => 'Stay signed in on this device',
    // TASK-1774 — the box is checked by default, so say where NOT to leave it.
    'remember_me_shared_device' => 'Uncheck this on a shared computer.',
    'forgot_password_link' => 'Forgot your password?',
    'no_account' => 'Don\'t have an account yet?',
    'register_link' => 'Create an account',

    // Forgot password
    'forgot_password_title' => 'Forgot password',
    'forgot_password_subtitle' => 'Enter your email and we\'ll send you a reset link.',
    'forgot_password_button' => 'Send reset link',
    'back_to_login' => 'Back to sign in',
    'logout' => 'Logout',

    // TASK-1714 volet 2 — waiting for an administrator's approval.
    'approval_pending_title' => 'Your account is awaiting approval',
    'approval_pending_intro' => 'An administrator must approve your account before you can access the platform.',
    'approval_pending_intro_org' => 'An administrator of :name must approve your account before you can access it.',
    'approval_pending_email_done' => 'Your email address is confirmed: you have not missed anything, and nothing else is required from you.',
    'approval_pending_next' => 'You will receive an email as soon as your account is approved. You will then be able to sign in normally.',
    'account_pending_approval' => 'Your account is awaiting an administrator\'s approval.',

    // Reset password
    'reset_password_title' => 'New password',
    'reset_password_subtitle' => 'Choose a new password for your account.',
    'new_password_label' => 'New password',
    'reset_password_button' => 'Reset password',


    // TASK-1728 (A3) — le selecteur d'Organization du formulaire global,
    // et la sortie de secours du parcours d'Organization.
    // TASK-1749 — the choice becomes MANDATORY. See the French file.
    'login_organization_label' => "Organization",
    'login_organization_hint' => "Pick the organization your account belongs to.",
    'login_try_global' => "Is your account in another organization? Sign in here.",

    // TASK-1730 (A5a) — la bascule entre comptes d'Organizations differentes.
    //
    // `switch_failed` couvre CINQ causes d'un seul message : organisation
    // inconnue, adresse absente, ambiguite, mot de passe faux, compte
    // inutilisable. Les distinguer ferait de cet ecran un oracle
    // d'appartenance ; le motif precis part au journal.
    'switch_failed' => 'Cannot switch to that account. Check the organization you picked and that account\'s password.',
    'switch_already_here' => 'You are already signed in to this organization\'s account.',
    'switch_title' => 'Switch account',
    'switch_intro' => 'If your address has an account in another organization, pick it and enter THAT account\'s password. You will be signed out of the current one.',
    'switch_organization_label' => 'Organization of the target account',
    'switch_organization_placeholder' => 'Choose an organization',
    'switch_password_label' => 'Password of the target account',
    'switch_submit' => 'Switch to that account',

    // TASK-1731 (A5b) — la liaison explicite et revocable entre comptes.
    //
    // `link_failed` couvre plusieurs causes d'un seul message : organisation
    // inconnue, adresse absente, ambiguite, l'un ou l'autre mot de passe faux.
    // Les distinguer permettrait d'eprouver le mot de passe d'un compte qu'on
    // ne controle pas. `link_already_exists` est la seule exception : il ne dit
    // rien que la personne ne lise deja sur sa propre liste.
    'link_failed' => 'Cannot link those accounts. Check the organization, the address and both passwords.',
    'link_already_exists' => 'These two accounts are already linked.',
    'link_created' => 'The two accounts are now linked. You can move between them without re-entering the other account\'s password.',
    'link_revoked' => 'The link is revoked. Switching will require that account\'s password again.',
    'links_title' => 'Linked accounts',
    'links_intro' => 'Linking two of your accounts lets you move between them without re-entering the other account\'s password. Both organizations\' data stay separate, and you can revoke the link at any time, from either side.',
    'links_empty' => 'No linked account yet.',
    'links_add_title' => 'Link another of your accounts',
    'links_target_email' => 'Address of the account to link',
    'links_target_password' => 'That account\'s password',
    'links_own_password' => 'Your current password',
    'links_submit' => 'Link this account',
    'links_revoke' => 'Revoke',
    'links_switch' => 'Switch to this account',
    'links_confirm_password' => 'Your password (confirmation)',

    // TASK-1734 — "My organizations". One generic refusal for every motive,
    // same discipline as `switch_failed`.
    'myorg_refused' => 'This organization cannot be reached right now.',
    'myorg_refused_title' => 'Access unavailable',
    'myorg_back' => 'Back',
    'myorg_sent_title' => 'An email is on its way',
    'myorg_sent_body' => 'To confirm both accounts are yours, click the link sent to :email. You will then switch to :organization in one click.',
    'myorg_sent_once' => 'The link is valid for 15 minutes. You will only do this once for this organization.',
    'myorg_confirm_title' => 'Confirm, and continue',
    'myorg_confirm_body' => 'By confirming, you will be able to switch from your current organization to :organization in one click, without a password. Your data stays separate, and you can remove this access at any time.',
    'myorg_confirm_submit' => 'Confirm and continue',
    'myorg_confirm_not_you' => 'Wasn\'t you? Just close this page: nothing will change.',
    'myorg_invalid_title' => 'This link is no longer valid',
    'myorg_invalid_body' => 'The link expired or was already used. Go back to your avatar menu and pick the organization again: a new email will be sent.',
    'myorg_wrong_account_title' => 'Open this link from the right account',
    'myorg_wrong_account_body' => 'This link must be opened from the account that made the request. Sign back in with that account, then click the email link again.',
    'myorg_linked_flash' => 'Your accounts are linked. You can now switch between organizations in one click, and remove this access at any time from your settings.',
    'myorg_mail_confirm_subject' => 'Confirm linking your two accounts',
    'myorg_mail_confirm_line' => 'You asked to switch from :source to :target. If this was you, confirm it: you will then switch between them in one click.',
    'myorg_mail_confirm_action' => 'Confirm and continue',
    'myorg_mail_confirm_ignore' => 'Wasn\'t you? Ignore this message: nothing will be linked.',
    'myorg_mail_linked_subject' => 'Your accounts are now linked',
    'myorg_mail_linked_line' => 'Your account and your :other account are now linked. You can revoke this link at any time, from either account.',
    'myorg_mail_linked_action' => 'Manage my linked accounts',
    // TASK-1749 — the organisation selector on an organisation's own door.
    // See the French file for the reasoning.
    'login_organization_nav_label' => 'Organisation',
    'login_organization_nav_placeholder' => 'Join your organisation',
    'login_organization_nav_hint' => 'Pick the organisation your account belongs to.',
    'login_organization_nav_first' => 'Pick your organisation first — the fields below will then unlock.',

    // TASK-1787 — le refus nomme l'Organization : la personne est arrivee
    // la deliberement, le plus souvent par un lien, et un refus anonyme
    // l'empecherait de comprendre ce qui lui arrive.
    'registration_closed_for' => 'Registrations are closed on :organization.',
    'registration_closed_login_hint' => 'Already have an account here? Sign in.',
    'registration_closed_title' => 'Registrations are closed',
    'registration_closed_elsewhere' => 'You can however create an account on:',
    'registration_closed_everywhere' => 'No organization is accepting new registrations at the moment.',
    // TASK-1881 — membre non autorise a se connecter a cette Organization.
    'organization_closed' => ':organization is closed, please choose another organization.',
    // TASK-1894 — "forgot password" email on behalf of the organisation.
    'reset_mail_subject' => 'Reset your password',
    'reset_mail_hello' => 'Hello :name,',
    'reset_mail_intro' => 'You are receiving this email because a password reset was requested for your account.',
    'reset_mail_button' => 'Choose a new password',
    'reset_mail_expire' => 'This link is valid for :count minutes.',
    'reset_mail_ignore' => 'If you did not request this, ignore this message: your password stays unchanged.',
    'reset_mail_fallback' => 'If the button does not work, copy this address into your browser:',
];
