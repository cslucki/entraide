<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class UserDataLifecycleRegistry
{
    public const POLICY_TRANSFER = 'transfer';

    public const POLICY_DETACH = 'detach';

    public const POLICY_DELETE = 'delete';

    public const POLICY_ANONYMIZE = 'anonymize';

    public const POLICY_RETAIN = 'retain';

    public const POLICY_BLOCK = 'block';

    /**
     * Central declarative registry. It classifies data only; it never deletes,
     * transfers, detaches or anonymizes records.
     */
    public static function entries(): array
    {
        return [
            ['key' => 'admin_ai_interactions_reviewed_by', 'type' => 'sql', 'table' => 'admin_ai_interactions', 'column' => 'reviewed_by', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'none', 'justification' => 'Admin AI review audit trail is retained.'],
            ['key' => 'admin_ai_interactions_user_id', 'type' => 'sql', 'table' => 'admin_ai_interactions', 'column' => 'user_id', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'none', 'justification' => 'Admin AI activity is platform audit data.'],
            // TASK-1254 (G13) : la FK reelle est NOT NULL + ON DELETE CASCADE
            // (migration 2026_06_17_225905) ; la ligne porte le prompt et la
            // reponse complets. Le registre dit ce que le schema fait : DELETE
            // — pas l'ANONYMIZE qu'il declarait et que rien n'executait. La
            // durabilite economique n'est pas le role de cette table mais celui
            // du ledger `ai_provider_invocations` (sans contenu, sans FK).
            ['key' => 'ai_interactions', 'type' => 'sql', 'table' => 'ai_interactions', 'column' => 'user_id', 'policy' => self::POLICY_DELETE, 'org_scope' => 'direct', 'justification' => 'User AI interactions carry the full personal prompt and response; the FK cascades (NOT NULL, ON DELETE CASCADE) and the registry says so. The economic fact of each call lives in the content-free ledger ai_provider_invocations, which survives (TASK-1254).'],
            // TASK-1731 (A5b) — un lien entre deux comptes, UNE entree par
            // colonne parce que la table porte DEUX cles etrangeres vers
            // `users`. `org_scope` vaut `none` et ce n'est pas un oubli : la
            // table est INTER-TENANT par construction, elle relie deux comptes
            // d'Organizations differentes et ne peut donc porter aucun
            // `organization_id`.
            ['key' => 'account_links_user_a', 'type' => 'sql', 'table' => 'account_links', 'column' => 'user_a_id', 'policy' => self::POLICY_DELETE, 'org_scope' => 'none', 'justification' => 'An account link is a personal authorisation to switch to another account. It belongs to both accounts and must not outlive either of them (FK ON DELETE CASCADE, and the registry says so). It carries no content and no audit value (TASK-1731).'],
            ['key' => 'account_links_user_b', 'type' => 'sql', 'table' => 'account_links', 'column' => 'user_b_id', 'policy' => self::POLICY_DELETE, 'org_scope' => 'none', 'justification' => 'The other side of the same link. Declared separately because the completeness guard reasons per COLUMN: a table with two FKs to users that declared only one would leave half the relation unaccounted for (TASK-1731).'],
            ['key' => 'account_links_created_by', 'type' => 'sql', 'table' => 'account_links', 'column' => 'created_by_user_id', 'policy' => self::POLICY_DETACH, 'org_scope' => 'none', 'justification' => 'Trace of who created the link, nullable and ON DELETE SET NULL. Detached rather than deleted: the link itself belongs to both accounts and must survive the departure of whoever happened to create it (TASK-1731).'],
            ['key' => 'rollback_conservation', 'type' => 'sql', 'table' => 'rollback_conservation', 'column' => 'user_id', 'policy' => self::POLICY_DELETE, 'org_scope' => 'none', 'justification' => 'A rollback of release 1.709 stores public slugs derived from names, so personal data. The archive has no organization_id, hence org_scope none; deleting the account must delete its rows here too (TASK-1711).'],
            // TASK-1315 : le fil du Shell « BouclePro IA ». Meme raison, meme
            // regime que `ai_interactions` juste au-dessus — la ligne porte la
            // question et la reponse PERSONNELLES d'une conversation de travail
            // individuelle : ni publication collective, ni historique editorial
            // partage, ni audit devant survivre au membre. La FK est NOT NULL
            // ON DELETE CASCADE, et le registre dit ce que le schema fait. Le
            // fait economique de chaque tour, lui, survit sans contenu dans
            // `ai_provider_invocations` (RETAIN, plus bas).
            ['key' => 'ai_shell_messages', 'type' => 'sql', 'table' => 'ai_shell_messages', 'column' => 'user_id', 'policy' => self::POLICY_DELETE, 'org_scope' => 'direct', 'justification' => 'The AI Shell thread (TASK-1315) is a personal working conversation: each row carries the member own question or the answer addressed to them. It is neither collective publication nor shared editorial history, and no audit depends on it, so it follows the person (FK NOT NULL, ON DELETE CASCADE). The content-free economic fact of every turn survives in ai_provider_invocations (TASK-1220).'],
            ['key' => 'ai_interaction_feedbacks', 'type' => 'sql', 'table' => 'ai_interaction_feedbacks', 'column' => 'user_id', 'policy' => self::POLICY_DELETE, 'org_scope' => 'direct', 'justification' => 'A human verdict on one AI response (TASK-1256) is the personal opinion of its author and is anchored by FK CASCADE on the interaction it judges: it follows the person (and the interaction) and never outlives either. No export, training or consent flag exists on this table by construction.'],
            ['key' => 'ai_credit_setting_changes_changed_by', 'type' => 'sql', 'table' => 'ai_credit_setting_changes', 'column' => 'changed_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'direct', 'justification' => 'A change of the AI credit setting (platform or Organization) is administration audit, not personal data: it must outlive its author, who is simply detached (TASK-1229).'],
            ['key' => 'custom_loop_types_created_by', 'type' => 'sql', 'table' => 'custom_loop_types', 'column' => 'created_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'direct', 'justification' => 'A created Loop type is organization configuration, not personal data: it must outlive whoever created it, with the author simply detached.'],
            ['key' => 'organization_loop_plugins_updated_by', 'type' => 'sql', 'table' => 'organization_loop_plugins', 'column' => 'updated_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'direct', 'justification' => 'Whether a Loop plugin is allowed in an Organization is a super-admin administration decision, not personal data: it must outlive its author, who is simply detached. The FK is nullOnDelete, so the decision survives anonymously (TASK-1614).'],
            ['key' => 'loop_plugins_updated_by', 'type' => 'sql', 'table' => 'loop_plugins', 'column' => 'updated_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'direct', 'justification' => 'Whether a plugin is enabled in a Loop is Loop configuration, not personal data: it must outlive whoever switched it on, who is simply detached. The FK is nullOnDelete (TASK-1616).'],
            ['key' => 'loop_ai_assistants_updated_by', 'type' => 'sql', 'table' => 'loop_ai_assistants', 'column' => 'updated_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'direct', 'justification' => 'An assistant posture is Loop configuration written for the group, not personal data: it must outlive its author, who is simply detached. The FK is nullOnDelete (TASK-1616).'],
            ['key' => 'loop_plugin_ai_models_updated_by', 'type' => 'sql', 'table' => 'loop_plugin_ai_models', 'column' => 'updated_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'none', 'justification' => 'Which OpenRouter model serves an assistant is PLATFORM infrastructure, not personal data and not tenant data: the table carries no organization_id. It must outlive whoever picked the model, who is simply detached. The FK is nullOnDelete (TASK-1617).'],
            ['key' => 'loop_plugin_ai_models_approved_by', 'type' => 'sql', 'table' => 'loop_plugin_ai_models', 'column' => 'approved_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'none', 'justification' => 'The approval of a PAID model for an assistant is a super-admin platform decision, not personal data: it must outlive its author, who is simply detached. The FK is nullOnDelete (TASK-1622).'],
            // TASK-1646 : une version de scenario est une definition administrative
            // de PLATEFORME (la table ne porte pas d'organization_id), pas une
            // donnee personnelle. Elle doit survivre a son auteur comme a son
            // approbateur : les deux FK sont nullOnDelete, la version reste
            // complete et rejouable sans eux.
            ['key' => 'scenario_manifest_versions_created_by', 'type' => 'sql', 'table' => 'scenario_manifest_versions', 'column' => 'created_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'none', 'justification' => 'A scenario version is a PLATFORM administrative definition, not personal data and not tenant data: the table carries no organization_id. The definition must outlive whoever drafted it, who is simply detached. The FK is nullOnDelete (TASK-1646).'],
            ['key' => 'scenario_manifest_versions_approved_by', 'type' => 'sql', 'table' => 'scenario_manifest_versions', 'column' => 'approved_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'none', 'justification' => 'The human approval of a scenario digest is a super-admin platform decision, not personal data: the approved digest keeps its meaning without the approver, who is simply detached. The FK is nullOnDelete (TASK-1646).'],
            // TASK-1227 : la doctrine IA est une configuration editoriale de l'Organization ; l'auteur d'une version est un audit detachable (FK nullOnDelete).
            ['key' => 'organization_ai_doctrines_created_by', 'type' => 'sql', 'table' => 'organization_ai_doctrines', 'column' => 'created_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'direct', 'justification' => 'An AI doctrine version is organization configuration, not personal data: it must outlive its author, who is simply detached.'],
            // TASK-1348 : memes natures, meme politique que la doctrine juste
            // au-dessus. Une version de Constitution est de la CONFIGURATION —
            // editoriale pour l'Organization, de plateforme pour l'autre — et
            // non une donnee personnelle : elle doit survivre a son auteur, qui
            // est simplement detache (FK nullOnDelete). La table plateforme n'a
            // pas de colonne `organization_id` : son scope est `none`, comme
            // les autres tables de portee plateforme du registre.
            ['key' => 'organization_ai_constitutions_created_by', 'type' => 'sql', 'table' => 'organization_ai_constitutions', 'column' => 'created_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'direct', 'justification' => 'An Organization AI constitution version is organization configuration, not personal data: it must outlive its author, who is simply detached.'],
            ['key' => 'platform_ai_constitutions_created_by', 'type' => 'sql', 'table' => 'platform_ai_constitutions', 'column' => 'created_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'none', 'justification' => 'A platform AI constitution version is platform configuration, not personal data: it must outlive its author, who is simply detached. The table is global and carries no organization_id.'],
            ['key' => 'article_series_created_by', 'type' => 'sql', 'table' => 'article_series', 'column' => 'created_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'direct', 'justification' => 'Series can survive with creator detached.'],
            ['key' => 'article_series_items_added_by', 'type' => 'sql', 'table' => 'article_series_items', 'column' => 'added_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'through_article_series', 'justification' => 'Series item audit can be detached.'],
            ['key' => 'badge_user', 'type' => 'sql', 'table' => 'badge_user', 'column' => 'user_id', 'policy' => self::POLICY_DELETE, 'org_scope' => 'user_organization', 'justification' => 'Badge assignment is user-specific derived data.'],
            ['key' => 'blog_analysis_notes', 'type' => 'sql', 'table' => 'blog_analysis_notes', 'column' => 'user_id', 'policy' => self::POLICY_DELETE, 'org_scope' => 'through_blog_post', 'justification' => 'Analysis notes are tied to the user/blog lifecycle.'],
            ['key' => 'blog_annotation_replies', 'type' => 'sql', 'table' => 'blog_annotation_replies', 'column' => 'user_id', 'policy' => self::POLICY_ANONYMIZE, 'org_scope' => 'through_blog_annotation', 'justification' => 'Reply actor needs anonymization.'],
            ['key' => 'blog_comments', 'type' => 'sql', 'table' => 'blog_comments', 'column' => 'user_id', 'policy' => self::POLICY_ANONYMIZE, 'org_scope' => 'direct', 'justification' => 'Comment authorship is never transferred; retained content needs anonymized attribution.'],
            ['key' => 'blog_post_annotations_resolved_by', 'type' => 'sql', 'table' => 'blog_post_annotations', 'column' => 'resolved_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'through_blog_post', 'justification' => 'Resolver audit can be detached.'],
            ['key' => 'blog_post_annotations_user_id', 'type' => 'sql', 'table' => 'blog_post_annotations', 'column' => 'user_id', 'policy' => self::POLICY_ANONYMIZE, 'org_scope' => 'through_blog_post', 'justification' => 'Annotation actor needs anonymization.'],
            ['key' => 'blog_post_invitations_accepted_by_user_id', 'type' => 'sql', 'table' => 'blog_post_invitations', 'column' => 'accepted_by_user_id', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'through_blog_post', 'justification' => 'Invitation acceptance is audit/history.'],
            ['key' => 'blog_post_invitations_sender_id', 'type' => 'sql', 'table' => 'blog_post_invitations', 'column' => 'sender_id', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'through_blog_post', 'justification' => 'Invitation sender is audit/history.'],
            ['key' => 'blog_post_user_added_by', 'type' => 'sql', 'table' => 'blog_post_user', 'column' => 'added_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'through_blog_post', 'justification' => 'Co-author grant audit can be detached.'],
            ['key' => 'blog_post_user', 'type' => 'sql', 'table' => 'blog_post_user', 'column' => 'user_id', 'policy' => self::POLICY_DELETE, 'org_scope' => 'through_blog_post', 'justification' => 'Co-author membership is user-specific participation.'],
            ['key' => 'blog_post_files_user_id', 'type' => 'sql', 'table' => 'blog_post_files', 'column' => 'user_id', 'policy' => self::POLICY_DETACH, 'org_scope' => 'direct', 'justification' => 'TASK-1907 — the uploader of a private article file (PDF, audio) detaches; the file follows its article (nullOnDelete).'],
            ['key' => 'blog_posts', 'type' => 'sql', 'table' => 'blog_posts', 'column' => 'user_id', 'policy' => self::POLICY_TRANSFER, 'org_scope' => 'direct', 'justification' => 'Existing dry-run considered blog posts transferable.'],
            ['key' => 'blog_snapshots_created_by', 'type' => 'sql', 'table' => 'blog_snapshots', 'column' => 'created_by', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'through_blog_post', 'justification' => 'Snapshot creator is editorial audit.'],
            ['key' => 'blog_snapshots_updated_by', 'type' => 'sql', 'table' => 'blog_snapshots', 'column' => 'updated_by', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'through_blog_post', 'justification' => 'Snapshot updater is editorial audit.'],
            ['key' => 'blog_todo_threads', 'type' => 'sql', 'table' => 'blog_todo_threads', 'column' => 'user_id', 'policy' => self::POLICY_ANONYMIZE, 'org_scope' => 'through_blog_post', 'justification' => 'Todo thread actor needs anonymization.'],
            ['key' => 'blog_todos_assigned_to', 'type' => 'sql', 'table' => 'blog_todos', 'column' => 'assigned_to', 'policy' => self::POLICY_DETACH, 'org_scope' => 'through_blog_post', 'justification' => 'Assignment can be detached.'],
            ['key' => 'blog_todos_user_id', 'type' => 'sql', 'table' => 'blog_todos', 'column' => 'user_id', 'policy' => self::POLICY_ANONYMIZE, 'org_scope' => 'through_blog_post', 'justification' => 'Todo author identity needs anonymization.'],
            ['key' => 'bug_reports', 'type' => 'sql', 'table' => 'bug_reports', 'column' => 'reporter_id', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'none', 'justification' => 'Reports (bugs and moderation, TASK-1904) are platform support and moderation audit records.'],
            ['key' => 'bug_report_actions_actor_id', 'type' => 'sql', 'table' => 'bug_report_actions', 'column' => 'actor_id', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'none', 'justification' => 'TASK-1905 — the report handling history (who handled a report, when, internal note) is moderation audit data and must remain answerable; the FK is nullOnDelete.'],
            // TASK-1803 — `bulk_email_sends.organization_id` ne designe PAS
            // l'Organization du createur mais la CIBLE de l'envoi (NULL = toutes
            // les Organizations) : un `org_scope` 'direct' serait donc un
            // mensonge, pas une approximation. L'outil est reserve au
            // SuperAdmin (platform, sans Organization), d'ou 'none'.
            ['key' => 'bulk_email_sends_created_by', 'type' => 'sql', 'table' => 'bulk_email_sends', 'column' => 'created_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'none', 'justification' => 'Trace of which admin triggered a bulk send, nullable and ON DELETE SET NULL. The send record (recipients, content, counters) is platform audit history and must outlive whoever happened to create it (TASK-1803).'],
            // TASK-1803 — table sans `organization_id` propre (voir
            // `BulkEmailSendService::sendNextBatch()` : « le membre a ete
            // supprime pendant l'envoi, la ligne reste comme trace »).
            ['key' => 'bulk_email_send_recipients_user_id', 'type' => 'sql', 'table' => 'bulk_email_send_recipients', 'column' => 'user_id', 'policy' => self::POLICY_DETACH, 'org_scope' => 'none', 'justification' => 'A recipient row is operational audit of one send attempt, nullable and ON DELETE SET NULL. It stays as a trace (recipient status, which email_log it produced) if the member is deleted mid-send; the campaign history must not depend on the recipient still existing (TASK-1803).'],
            ['key' => 'community_requests', 'type' => 'sql', 'table' => 'community_requests', 'column' => 'user_id', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'legacy', 'justification' => 'Legacy table only; do not add Community code.'],
            ['key' => 'dossier_blog_posts_added_by', 'type' => 'sql', 'table' => 'dossier_blog_posts', 'column' => 'added_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'through_dossier', 'justification' => 'Dossier article audit can be detached.'],
            // TASK-1695 — le partage d'un fichier, par ses DEUX axes.
            //
            // Les deux politiques ne sont pas choisies : elles RECOPIENT ce que
            // le schema fait deja (`cascadeOnDelete` / `nullOnDelete`). Si elles
            // divergeaient, l'ecran de suppression annoncerait une chose et la
            // base en ferait une autre.
            //
            // `user_id` DELETE — une autorisation est nominative. La garder
            // apres le compte laisserait une ligne qui ouvre un fichier a
            // personne, et qu'un futur compte reprenant l'uuid heriterait.
            //
            // `shared_by` DETACH — la trace de QUI a partage survit au depart de
            // celui qui a partage ; le partage, lui, reste valide. Meme
            // arbitrage que `dossier_members_added_by`.
            //
            // `org_scope` est 'direct' et non 'through_dossier' : la table PORTE
            // `organization_id`, pose d'apres le fichier (geste D). On lit le
            // tenant la ou il fait autorite, pas par une jointure.
            ['key' => 'dossier_file_shares', 'type' => 'sql', 'table' => 'dossier_file_shares', 'column' => 'user_id', 'policy' => self::POLICY_DELETE, 'org_scope' => 'direct', 'justification' => 'A file share is nominative access granted to one person; it cannot outlive the account.'],
            ['key' => 'dossier_file_shares_shared_by', 'type' => 'sql', 'table' => 'dossier_file_shares', 'column' => 'shared_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'direct', 'justification' => 'Share grant audit can be detached; the share itself stays valid.'],
            // TASK-1695 (5a) — le partage vers une Boucle n'a qu'UNE colonne
            // vers `users` : `shared_by` (le destinataire est la Boucle). Meme
            // politique que son jumeau nominatif, et declare DANS LE MEME
            // COMMIT que la table — la CI a deja rejete cette TASK une fois
            // pour deux FK non declarees.
            ['key' => 'dossier_file_loop_shares_shared_by', 'type' => 'sql', 'table' => 'dossier_file_loop_shares', 'column' => 'shared_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'direct', 'justification' => 'Loop share grant audit can be detached; the share itself stays valid.'],
            ['key' => 'dossier_files_uploaded_by', 'type' => 'sql', 'table' => 'dossier_files', 'column' => 'uploaded_by', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'through_dossier', 'justification' => 'Dossier file metadata is retained until file lifecycle policy exists.'],
            ['key' => 'dossier_members_added_by', 'type' => 'sql', 'table' => 'dossier_members', 'column' => 'added_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'through_dossier', 'justification' => 'Membership grant audit can be detached.'],
            ['key' => 'dossier_members', 'type' => 'sql', 'table' => 'dossier_members', 'column' => 'user_id', 'policy' => self::POLICY_DELETE, 'org_scope' => 'through_dossier', 'justification' => 'Dossier membership is user-specific participation.'],
            ['key' => 'dossiers', 'type' => 'sql', 'table' => 'dossiers', 'column' => 'owner_id', 'policy' => self::POLICY_BLOCK, 'org_scope' => 'direct', 'justification' => 'Owned dossiers require explicit transfer/ownership decision before deletion.'],
            // TASK-1786 — les deux FK de `entraide_comments` vers `users`.
            //
            // L'AUTEUR du commentaire suit exactement la politique de ses deux
            // jumeaux (`blog_comments`, `feed_post_comments`) : ANONYMIZE, parce
            // que la paternite d'un commentaire ne se transfere jamais et que le
            // contenu conserve a besoin d'une attribution anonymisee. La vue rend
            // deja `profile.deactivated_user` sur un auteur nul.
            ['key' => 'entraide_comments', 'type' => 'sql', 'table' => 'entraide_comments', 'column' => 'user_id', 'policy' => self::POLICY_ANONYMIZE, 'org_scope' => 'direct', 'justification' => 'Comment authorship is never transferred; retained mutual aid suggestions need anonymized attribution.'],
            // Le MODERATEUR est une trace d'audit : meme politique que
            // `blog_post_annotations.resolved_by`, l'acteur se detache et le
            // geste reste.
            ['key' => 'entraide_comments_moderated_by', 'type' => 'sql', 'table' => 'entraide_comments', 'column' => 'moderated_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'direct', 'justification' => 'Moderation audit can be detached: the act is retained, the moderator identity is not.'],
            ['key' => 'email_logs', 'type' => 'sql', 'table' => 'email_logs', 'column' => 'user_id', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'direct', 'justification' => 'Email logs are operational audit.'],
            ['key' => 'favorites', 'type' => 'sql', 'table' => 'favorites', 'column' => 'user_id', 'policy' => self::POLICY_DELETE, 'org_scope' => 'user_organization', 'justification' => 'Favorites are personal user preferences and are not transferable.'],
            // TASK-1727 — a password reset token became account-scoped, so it is
            // now a real FK to users.id and the bidirectional guard in
            // UserDataLifecycleRegistryTest requires it to be classified here.
            //
            // DELETE, and not even a question: a reset token is a live credential
            // with a 60-minute life. Before TASK-1727 the table was keyed by
            // email with no FK, so deleting an account LEFT ITS TOKEN BEHIND —
            // and the next account registering that same address could have been
            // opened by it. The FK is cascadeOnDelete; this entry is what makes
            // the deletion preview SAY so.
            ['key' => 'password_reset_tokens', 'type' => 'sql', 'table' => 'password_reset_tokens', 'column' => 'user_id', 'policy' => self::POLICY_DELETE, 'org_scope' => 'user_organization', 'justification' => 'A password reset token is a live credential tied to one account (TASK-1727): it must die with the account, never outlive it under an email key.'],
            ['key' => 'feed_post_comments', 'type' => 'sql', 'table' => 'feed_post_comments', 'column' => 'user_id', 'policy' => self::POLICY_ANONYMIZE, 'org_scope' => 'direct', 'justification' => 'Comment authorship is never transferred; retained feed discussion needs anonymized attribution.'],
            ['key' => 'feed_posts_pinned_by_id', 'type' => 'sql', 'table' => 'feed_posts', 'column' => 'pinned_by_id', 'policy' => self::POLICY_DETACH, 'org_scope' => 'direct', 'justification' => 'Pin attribution can be detached.'],
            // TASK-1752 — DEUX politiques, parce qu'il y a desormais deux
            // sortes de lignes dans cette table.
            //
            // Une ANNONCE ecrite a la main reste transferable : c'est un texte
            // qui garde son sens sans son auteur.
            //
            // Un EVENEMENT AUTOMATIQUE, non. Transferer « Jean a fini sa
            // presentation » a quelqu'un d'autre produit une phrase FAUSSE :
            // la nouvelle personne n'a jamais termine cette presentation. Et
            // comme le libelle est rendu depuis `$post->user`, l'ecran
            // afficherait le nom du repreneur. Un fait dont l'acteur disparait
            // n'a plus de sujet : il se supprime.
            ['key' => 'feed_posts', 'type' => 'sql', 'table' => 'feed_posts', 'column' => 'user_id', 'policy' => self::POLICY_TRANSFER, 'org_scope' => 'direct', 'justification' => 'Hand-written announcements keep their meaning without their author.'],
            ['key' => 'likes', 'type' => 'sql', 'table' => 'likes', 'column' => 'user_id', 'policy' => self::POLICY_DELETE, 'org_scope' => 'user_organization', 'justification' => 'Likes are user-specific signals.'],
            ['key' => 'login_logs', 'type' => 'sql', 'table' => 'login_logs', 'column' => 'user_id', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'direct', 'justification' => 'Login history is security audit data.'],
            // TASK-1635 : DETACH -> DELETE. « Detacher » une adhesion voudrait dire
            // garder une ligne `loop_members` sans membre : une Boucle compterait un
            // participant que personne n'incarne. Le schema le disait deja —
            // `user_id` NOT NULL + ON DELETE CASCADE + unique(loop_id, user_id) — et
            // il reste inchange : c'est le registre qui avait tort.
            // Le cas « dernier owner/facilitator d'une Boucle » est une precondition
            // APPLICATIVE de TASK-1636, pas une contrainte de base : aucun trigger.
            ['key' => 'loop_memberships', 'type' => 'sql', 'table' => 'loop_members', 'column' => 'user_id', 'policy' => self::POLICY_DELETE, 'org_scope' => 'through_loop', 'justification' => 'A membership without a member is meaningless: the row goes with the user.'],
            ['key' => 'loop_messages_pinned_by_id', 'type' => 'sql', 'table' => 'loop_messages', 'column' => 'pinned_by_id', 'policy' => self::POLICY_DETACH, 'org_scope' => 'through_loop', 'justification' => 'Pin attribution can be detached.'],
            ['key' => 'loop_messages_sent', 'type' => 'sql', 'table' => 'loop_messages', 'column' => 'sender_id', 'policy' => self::POLICY_ANONYMIZE, 'org_scope' => 'through_loop', 'justification' => 'Conversation sender can be anonymized.'],
            ['key' => 'loops_created', 'type' => 'sql', 'table' => 'loops', 'column' => 'created_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'direct', 'justification' => 'Loop creator attribution can be detached.'],
            ['key' => 'member_ai_profile_interactions_owner', 'type' => 'sql', 'table' => 'member_ai_profile_interactions', 'column' => 'profile_owner_user_id', 'policy' => self::POLICY_ANONYMIZE, 'org_scope' => 'direct', 'justification' => 'AI profile interaction content may include personal data.'],
            ['key' => 'member_ai_profile_interactions_visitor', 'type' => 'sql', 'table' => 'member_ai_profile_interactions', 'column' => 'visitor_user_id', 'policy' => self::POLICY_ANONYMIZE, 'org_scope' => 'direct', 'justification' => 'Visitor AI profile interaction content may include personal data.'],
            // TASK-1635 : BLOCK -> DELETE (decision MASTER du 24/09).
            // L'ancienne justification disait « needs explicit product decision » :
            // c'etait un BLOCK d'ATTENTE, pas un BLOCK de principe. La decision est
            // desormais prise — un profil IA structure est une donnee PERSONNELLE
            // propre au membre, qui n'a aucun sens sans lui et que personne d'autre
            // ne peut reprendre : elle part avec lui.
            // Sa FK reste volontairement `ON DELETE CASCADE` — filet coherent avec
            // DELETE — et n'est PAS convertie en RESTRICT par la migration M2.
            // TASK-1636 la supprimera explicitement, pour pouvoir la compter.
            ['key' => 'member_ai_profile', 'type' => 'sql', 'table' => 'member_ai_profiles', 'column' => 'user_id', 'policy' => self::POLICY_DELETE, 'org_scope' => 'direct', 'justification' => 'A structured AI profile is personal data belonging to the member: nobody else can take it over, so it goes with them.'],
            // TASK-1372 — les deux FK de `member_notifications`. Le registre dit
            // ce que le schema FAIT, et les deux colonnes ne font pas la meme
            // chose :
            //
            // `recipient_id` designe la personne PREVENUE. La notification n'a
            // aucun sens sans elle — c'est une adresse, pas une trace. La FK est
            // NOT NULL ON DELETE CASCADE, et le registre dit DELETE.
            //
            // `actor_id` designe qui a declenche. C'est une attribution, pas la
            // raison d'etre de la ligne : la notification du destinataire ne doit
            // pas disparaitre parce que l'auteur du geste s'en va. FK nullOnDelete,
            // donc DETACH — meme regime que les autres attributions du registre.
            //
            // La ligne ne porte aucun contenu (references seules), donc aucune
            // question d'anonymisation ne se pose : il n'y a rien a anonymiser.
            // TASK-1375 — un reglage de notification est un ECART exprime par une
            // personne sur ses propres envois. Il n'a aucun sens sans elle, ne
            // sert a personne d'autre, et ne constitue aucune trace d'audit :
            // il suit son auteur. FK NOT NULL ON DELETE CASCADE.
            ['key' => 'member_notification_preferences_user_id', 'type' => 'sql', 'table' => 'member_notification_preferences', 'column' => 'user_id', 'policy' => self::POLICY_DELETE, 'org_scope' => 'user_organization', 'justification' => 'A notification preference is a personal choice about what a person receives: it has no meaning without them and serves no one else. The FK is NOT NULL ON DELETE CASCADE and the registry says so.'],
            // TASK-1775 — a per-Loop collective notification preference is
            // the same kind of fact as its neighbour above (a personal
            // choice about what a person receives), scoped to ONE Loop
            // instead of globally. It has no meaning without the person, and
            // the table carries its own `organization_id` (unlike its
            // neighbour): `org_scope` is therefore 'direct', not
            // 'user_organization'. The FK is NOT NULL ON DELETE CASCADE.
            ['key' => 'member_loop_notification_preferences_user_id', 'type' => 'sql', 'table' => 'member_loop_notification_preferences', 'column' => 'user_id', 'policy' => self::POLICY_DELETE, 'org_scope' => 'direct', 'justification' => 'A per-Loop notification preference is a personal choice about what a person receives for one specific Loop: it has no meaning without them and serves no one else. The FK is NOT NULL ON DELETE CASCADE and the registry says so.'],
            ['key' => 'member_notifications_recipient_id', 'type' => 'sql', 'table' => 'member_notifications', 'column' => 'recipient_id', 'policy' => self::POLICY_DELETE, 'org_scope' => 'direct', 'justification' => 'An in-app notification is addressed TO a person: it is an address, not a trace, and it carries no content of its own (references only). The FK is NOT NULL ON DELETE CASCADE and the registry says so.'],
            // TASK-1739 — un abonnement Web Push est un DESTINATAIRE TECHNIQUE :
            // le trio (endpoint, p256dh, auth) qu'un navigateur remet apres un
            // consentement. Il ne designe que le couple « cette personne, cet
            // appareil » et ne vaut rien sans elle : aucune autre personne ne
            // peut l'employer, et le conserver apres la suppression du compte
            // n'autoriserait qu'une chose, envoyer un Push a un compte qui
            // n'existe plus. FK NOT NULL ON DELETE CASCADE, et la politique
            // RECOPIE ce que la FK fait, conformement a la doctrine du registre.
            ['key' => 'push_subscriptions_user_id', 'type' => 'sql', 'table' => 'push_subscriptions', 'column' => 'user_id', 'policy' => self::POLICY_DELETE, 'org_scope' => 'user_organization', 'justification' => 'A Web Push subscription is a technical recipient for one person on one device: it is useless to anyone else and keeping it after the account is gone would only allow pushing to an account that no longer exists. The FK is NOT NULL ON DELETE CASCADE and the registry says so.'],
            // TASK-1950 C11 — un appareil qui utilise BouclePro en appli : meme nature
            // que `push_subscriptions` (un appareil d'une personne), FK NOT NULL
            // ON DELETE CASCADE.
            ['key' => 'app_devices_user_id', 'type' => 'sql', 'table' => 'app_devices', 'column' => 'user_id', 'policy' => self::POLICY_DELETE, 'org_scope' => 'user_organization', 'justification' => 'An app device row records that one person uses BouclePro as an app on one device (first and last use, model): it is meaningless once the account is gone. The FK is NOT NULL ON DELETE CASCADE and the registry says so.'],
            ['key' => 'member_notifications_actor_id', 'type' => 'sql', 'table' => 'member_notifications', 'column' => 'actor_id', 'policy' => self::POLICY_DETACH, 'org_scope' => 'direct', 'justification' => 'The actor is an attribution, not the reason the row exists: the recipient notification must outlive whoever triggered it, so the author is simply detached (FK nullOnDelete).'],
            ['key' => 'messages_pinned_by_id', 'type' => 'sql', 'table' => 'messages', 'column' => 'pinned_by_id', 'policy' => self::POLICY_DETACH, 'org_scope' => 'through_transaction', 'justification' => 'Pin attribution can be detached.'],
            ['key' => 'messages_sent', 'type' => 'sql', 'table' => 'messages', 'column' => 'sender_id', 'policy' => self::POLICY_ANONYMIZE, 'org_scope' => 'through_transaction', 'justification' => 'Conversation sender can be anonymized.'],
            ['key' => 'organization_requests', 'type' => 'sql', 'table' => 'organization_requests', 'column' => 'user_id', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'none', 'justification' => 'Organization request history is retained.'],
            ['key' => 'orgs_as_admin', 'type' => 'sql', 'table' => 'organizations', 'column' => 'admin_id', 'policy' => self::POLICY_BLOCK, 'org_scope' => 'self', 'justification' => 'Organization admin ownership must be reassigned before deletion.'],
            /**
             * TASK-1638 — le ledger reste BLOCK, mais UN sous-cas se resout.
             *
             * `point_ledger` est un historique comptable, et TASK-1254 avait
             * deja tranche que sa durabilite ne se sacrifie pas : la policy
             * NE CHANGE PAS. Ce qui change, c'est qu'on nomme le seul type de
             * ligne qui ne documente AUCUN echange entre deux membres.
             *
             * Le bonus de bienvenue est ecrit par la plateforme a l'inscription,
             * sans `transaction_id`. Mesure du 25/09/2026 sur un jumeau de la
             * PROD reelle : 46 lignes `point_ledger` pour 46 comptes, **toutes**
             * `welcome_bonus`, chacune posee dans les 5 s de la creation du
             * compte. Consequence : sous 1.636, un compte devenait non
             * supprimable des la seconde de son inscription, avant toute action
             * de son proprietaire.
             *
             * `resolvable_rows` declare ce sous-cas **une seule fois**. Le
             * comptage (`countEntry()`) l'exclut, et `UserDeletionExecutor` le
             * purge dans la transaction de suppression en lisant CETTE
             * declaration — jamais une seconde copie de la regle. Toute autre
             * raison (`adjustment`, `referral_reward`, `exchange_earned`,
             * `exchange_spent`) continue de bloquer franchement.
             */
            ['key' => 'point_ledger', 'type' => 'sql', 'table' => 'point_ledger', 'column' => 'user_id', 'policy' => self::POLICY_BLOCK, 'org_scope' => 'direct', 'resolvable_rows' => ['column' => 'reason', 'value' => 'welcome_bonus'], 'justification' => 'Point ledger is historical accounting data and keeps blocking deletion. The single exception is the platform-written signup bonus (reason welcome_bonus, no transaction_id): it documents no exchange between two members, so it is purged with the account instead of blocking it (TASK-1638).'],
            ['key' => 'profile_agent_conversations_owner', 'type' => 'sql', 'table' => 'profile_agent_conversations', 'column' => 'profile_owner_user_id', 'policy' => self::POLICY_ANONYMIZE, 'org_scope' => 'direct', 'justification' => 'Profile agent conversation content may include personal data.'],
            ['key' => 'profile_agent_conversations_visitor', 'type' => 'sql', 'table' => 'profile_agent_conversations', 'column' => 'visitor_user_id', 'policy' => self::POLICY_ANONYMIZE, 'org_scope' => 'direct', 'justification' => 'Visitor profile agent content may include personal data.'],
            // TASK-1433 — SW-3 : le visiteur pseudonyme du Shell Welcome ; la liaison au compte (SW-11) se detache, la ligne suit sa propre retention.
            ['key' => 'guest_visitors_claimed', 'type' => 'sql', 'table' => 'guest_visitors', 'column' => 'claimed_user_id', 'policy' => self::POLICY_DETACH, 'org_scope' => 'direct', 'justification' => 'Guest visitor claim link is detached; the pseudonymous visitor record keeps its own retention.'],
            ['key' => 'guest_conversations_claimed', 'type' => 'sql', 'table' => 'guest_conversations', 'column' => 'claimed_user_id', 'policy' => self::POLICY_DETACH, 'org_scope' => 'direct', 'justification' => 'Guest conversation claim link is detached; the conversation follows its visitor retention.'],
            // TASK-1439 — UsageReference V1 : texte editorial PLATEFORME (aucune Organization) ; l'attribution auteur/publieur est un audit retenu, la FK passe a NULL si le compte disparait.
            ['key' => 'usage_references_created_by', 'type' => 'sql', 'table' => 'usage_references', 'column' => 'created_by', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'none', 'justification' => 'Platform usage reference editorial audit is retained; the author FK nulls on user deletion.'],
            ['key' => 'usage_references_published_by', 'type' => 'sql', 'table' => 'usage_references', 'column' => 'published_by', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'none', 'justification' => 'Platform usage reference publication audit is retained; the publisher FK nulls on user deletion.'],
            // TASK-1446 — AcquisitionJourney : definition tenantee d'un parcours ; l'attribution auteur/publieur est un audit retenu, FK nullOnDelete.
            ['key' => 'acquisition_journeys_created_by', 'type' => 'sql', 'table' => 'acquisition_journeys', 'column' => 'created_by', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'direct', 'justification' => 'Acquisition journey editorial audit is retained; the author FK nulls on user deletion.'],
            ['key' => 'acquisition_journeys_published_by', 'type' => 'sql', 'table' => 'acquisition_journeys', 'column' => 'published_by', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'direct', 'justification' => 'Acquisition journey publication audit is retained; the publisher FK nulls on user deletion.'],
            // TASK-1447 — OrganizationShortcut : audit de creation plateforme, FK nullOnDelete.
            ['key' => 'organization_shortcuts_created_by', 'type' => 'sql', 'table' => 'organization_shortcuts', 'column' => 'created_by', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'direct', 'justification' => 'Shortcut creation audit is retained; the author FK nulls on user deletion.'],
            // TASK-1449 : journal d'acquisition append-only (faits de parcours, aucune donnee personnelle) — le fait survit au compte, la FK devient nulle.
            ['key' => 'acquisition_events_user_id', 'type' => 'sql', 'table' => 'acquisition_events', 'column' => 'user_id', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'direct', 'justification' => 'Acquisition funnel facts are retained as pseudonymous tenant analytics; the user FK nulls on user deletion.'],
            // TASK-1450 : ateliers (Workshop domain foundation) — audit editorial retenu, FK auteur/publication nulles a la suppression.
            ['key' => 'workshops_created_by', 'type' => 'sql', 'table' => 'workshops', 'column' => 'created_by', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'direct', 'justification' => 'Workshop editorial audit is retained; the author FK nulls on user deletion.'],
            ['key' => 'workshops_published_by', 'type' => 'sql', 'table' => 'workshops', 'column' => 'published_by', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'direct', 'justification' => 'Workshop publication audit is retained; the publisher FK nulls on user deletion.'],
            // TASK-1451 (B4-A) : sessions d'atelier — audit editorial retenu, FK auteur nulle a la suppression.
            ['key' => 'workshop_sessions_created_by', 'type' => 'sql', 'table' => 'workshop_sessions', 'column' => 'created_by', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'direct', 'justification' => 'Workshop session editorial audit is retained; the author FK nulls on user deletion.'],
            // TASK-1453 : inscriptions aux sessions — la participation d'un compte supprime disparait avec lui (cascade).
            ['key' => 'workshop_registrations_user_id', 'type' => 'sql', 'table' => 'workshop_registrations', 'column' => 'user_id', 'policy' => self::POLICY_DELETE, 'org_scope' => 'direct', 'justification' => 'A workshop registration is personal participation data; it is deleted with the user (FK cascade).'],
            ['key' => 'reactions', 'type' => 'sql', 'table' => 'reactions', 'column' => 'user_id', 'policy' => self::POLICY_DELETE, 'org_scope' => 'user_organization', 'justification' => 'Reactions are user-specific signals.'],
            ['key' => 'referral_rewards_source', 'type' => 'sql', 'table' => 'referral_rewards', 'column' => 'source_user_id', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'user_organization', 'justification' => 'Reward source is referral audit.'],
            ['key' => 'referral_rewards', 'type' => 'sql', 'table' => 'referral_rewards', 'column' => 'user_id', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'user_organization', 'justification' => 'Reward records are accounting/audit data.'],
            ['key' => 'referrals_received', 'type' => 'sql', 'table' => 'referrals', 'column' => 'referred_user_id', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'user_organization', 'justification' => 'Referral history is retained.'],
            ['key' => 'referrals_made', 'type' => 'sql', 'table' => 'referrals', 'column' => 'referrer_user_id', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'user_organization', 'justification' => 'Referral history is retained.'],
            ['key' => 'reports_filed', 'type' => 'sql', 'table' => 'reports', 'column' => 'reporter_id', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'none', 'justification' => 'Reports are moderation audit data.'],
            ['key' => 'reviews_received', 'type' => 'sql', 'table' => 'reviews', 'column' => 'reviewed_id', 'policy' => self::POLICY_ANONYMIZE, 'org_scope' => 'user_organization', 'justification' => 'Reviews may need retained content with anonymized user.'],
            ['key' => 'reviews_given', 'type' => 'sql', 'table' => 'reviews', 'column' => 'reviewer_id', 'policy' => self::POLICY_ANONYMIZE, 'org_scope' => 'user_organization', 'justification' => 'Reviews may need retained content with anonymized author.'],
            ['key' => 'reviews_moderated_by', 'type' => 'sql', 'table' => 'reviews', 'column' => 'moderated_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'user_organization', 'justification' => 'TASK-1808 — who last moderated a review is an administration decision, not personal data: it must outlive its author, who is simply detached. The FK is nullOnDelete; the full detail of every intervention lives in review_moderation_logs, not here.'],
            ['key' => 'review_moderation_logs_actor_id', 'type' => 'sql', 'table' => 'review_moderation_logs', 'column' => 'actor_id', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'direct', 'justification' => 'TASK-1808 — the review moderation audit trail must remain answerable: who moderated what must stay readable even after the actor leaves. The FK is nullOnDelete (same convention as messages.edited_by).'],
            // TASK-1789 — le catalogue des flux RSS connus est une donnee de
            // PLATEFORME (la table ne porte pas d'organization_id), au meme
            // titre que `scenario_manifest_versions`/`custom_loop_types`
            // au-dessus. Le createur n'est qu'une attribution d'audit : le
            // catalogue n'a aucun sens sans l'URL qu'il memorise, mais il n'a
            // pas besoin de son createur pour continuer d'exister. La FK est
            // nullable + nullOnDelete, et la politique RECOPIE ce que le
            // schema fait deja.
            ['key' => 'rss_sources_created_by', 'type' => 'sql', 'table' => 'rss_sources', 'column' => 'created_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'none', 'justification' => 'A known RSS source is PLATFORM tooling catalog data, not personal data and not tenant data: the table carries no organization_id. The catalog entry survives whoever first loaded it, who is simply detached. The FK is nullable with nullOnDelete, so the data is retained after the creator is removed (TASK-1789).'],
            ['key' => 'service_requests', 'type' => 'sql', 'table' => 'service_requests', 'column' => 'user_id', 'policy' => self::POLICY_TRANSFER, 'org_scope' => 'direct', 'justification' => 'Existing dry-run considered service requests transferable.'],
            ['key' => 'services', 'type' => 'sql', 'table' => 'services', 'column' => 'user_id', 'policy' => self::POLICY_TRANSFER, 'org_scope' => 'direct', 'justification' => 'Existing dry-run considered services transferable.'],
            // TASK-1635 : TRANSFER -> BLOCK, sur les deux cotes.
            // Une transaction n'est pas un bien que l'on possede : c'est l'archive
            // d'un echange BILATERAL entre deux personnes nommees. Reattribuer
            // `buyer_id` ou `seller_id` a un autre User ne transfere rien — cela
            // reecrit qui a achete a qui, et falsifie l'historique economique des
            // DEUX parties, dont celle qui n'a rien demande.
            // L'ancienne justification (« l'ancien dry-run les groupait comme des
            // donnees possedees ») etait circulaire : elle decrivait un comportement
            // existant au lieu de le fonder. Le schema porte desormais RESTRICT
            // (migration M2) : la base refuse la suppression au lieu de la subir.
            ['key' => 'transactions_as_buyer', 'type' => 'sql', 'table' => 'transactions', 'column' => 'buyer_id', 'policy' => self::POLICY_BLOCK, 'org_scope' => 'direct', 'justification' => 'A transaction is a bilateral economic record; reattributing a side would rewrite both parties history.'],
            ['key' => 'transactions_as_seller', 'type' => 'sql', 'table' => 'transactions', 'column' => 'seller_id', 'policy' => self::POLICY_BLOCK, 'org_scope' => 'direct', 'justification' => 'A transaction is a bilateral economic record; reattributing a side would rewrite both parties history.'],
            ['key' => 'translation_overrides_created_by', 'type' => 'sql', 'table' => 'translation_overrides', 'column' => 'created_by', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'direct', 'justification' => 'Translation admin audit is retained.'],
            ['key' => 'translation_overrides_updated_by', 'type' => 'sql', 'table' => 'translation_overrides', 'column' => 'updated_by', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'direct', 'justification' => 'Translation admin audit is retained.'],
            ['key' => 'sessions', 'type' => 'non_sql', 'surface' => 'sessions.user_id', 'policy' => self::POLICY_DELETE, 'org_scope' => 'user_organization', 'count' => ['table' => 'sessions', 'column' => 'user_id'], 'justification' => 'Sessions are active user runtime state and have no FK.'],
            ['key' => 'user_avatar_file', 'type' => 'non_sql', 'surface' => 'users.avatar', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'user_organization', 'count' => ['table' => 'users', 'column' => 'id'], 'justification' => 'Avatar files are classified only; file deletion is out of scope.'],
            ['key' => 'blog_files', 'type' => 'non_sql', 'surface' => 'blog_posts.image and embedded blog uploads', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'direct', 'count' => ['table' => 'blog_posts', 'column' => 'user_id'], 'justification' => 'Blog files are classified only; file deletion is out of scope.'],
            ['key' => 'message_files', 'type' => 'non_sql', 'surface' => 'messages.image_path', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'through_transaction', 'count' => ['table' => 'messages', 'column' => 'sender_id'], 'justification' => 'Message files are classified only; file deletion is out of scope.'],
            ['key' => 'service_files', 'type' => 'non_sql', 'surface' => 'service_images.path and request_attachments.path', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'direct', 'count' => ['table' => 'services', 'column' => 'user_id'], 'justification' => 'Service/request files are classified only; file deletion is out of scope.'],
            ['key' => 'dossier_files_storage', 'type' => 'non_sql', 'surface' => 'dossier_files.disk/path', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'through_dossier', 'count' => ['table' => 'dossier_files', 'column' => 'uploaded_by'], 'justification' => 'Dossier file storage is classified only; file deletion is out of scope.'],
            ['key' => 'jobs_payloads', 'type' => 'non_sql', 'surface' => 'jobs.payload failed_jobs.payload/exception job_batches.options', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'none', 'justification' => 'Deferred jobs may contain serialized user/model identifiers.'],
            ['key' => 'dossier_chunks', 'type' => 'non_sql', 'surface' => 'dossier_chunks.content/embedding', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'direct', 'count' => ['table' => 'dossier_chunks', 'column' => 'organization_id', 'matches_organization' => true], 'justification' => 'Embeddings require a dedicated lifecycle policy.'],
            // TASK-1254 (G13) : ledger economique canonique (TASK-1220). Declare
            // en `non_sql` parce qu'il n'a, PAR CONCEPTION, aucune FK : ni vers
            // `users` (T1220, « la ligne economique survit a la suppression du
            // compte ») ni vers `organizations` (T1254, la ligne survit a la
            // suppression du tenant de record). Une ligne = un appel provider
            // reellement tente : provider, modele, tokens, cout, credential
            // source — sans prompt, sans reponse, sans secret. RETAIN sur les
            // deux axes : un ledger durable ne depend ni du compte ni du tenant.
            ['key' => 'ai_provider_invocations', 'type' => 'non_sql', 'surface' => 'ai_provider_invocations.user_id/organization_id', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'direct', 'count' => ['table' => 'ai_provider_invocations', 'column' => 'user_id'], 'justification' => 'Canonical economic ledger of provider calls (TASK-1220): no content, no secret. The line survives the deletion of the actor (no FK to users) and of the tenant of record (no FK to organizations since TASK-1254): a durable economic ledger cannot depend on the life of the account or of the tenant; the actor uuid stays as an orphan identifier, never re-attributed.'],
            ['key' => 'profile_agent_messages', 'type' => 'non_sql', 'surface' => 'profile_agent_messages.content/metadata', 'policy' => self::POLICY_ANONYMIZE, 'org_scope' => 'through_profile_agent_conversation', 'justification' => 'Profile agent messages are indirectly linked through conversations.'],
            ['key' => 'cache_keys', 'type' => 'non_sql', 'surface' => 'cache/cache_locks organization and indexing keys', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'none', 'justification' => 'Cache keys are runtime/organization-scoped.'],

            /*
             * ── Boucles : Cards metier ──────────────────────────────────────
             *
             * Classees par analogie avec les entrees existantes, qui posent
             * trois lignes claires :
             *
             *   - **qui a fait un geste** (epingler, resoudre, cloturer) se
             *     detache : le contenu survit sans l'acteur ;
             *   - **ce que quelqu'un a ecrit** s'anonymise : le texte reste,
             *     l'attribution devient neutre — c'est deja la regle des
             *     messages du ChatLoop et des commentaires de blog ;
             *   - **une participation personnelle** (adhesion, reponse) se
             *     supprime.
             *
             * Trois entrees sortent de ces lignes et portent `BLOCK` : elles
             * demandent une decision produit que je ne prends pas seul, et le
             * registre est fait pour la reclamer.
             */
            ['key' => 'loops_archived_by', 'type' => 'sql', 'table' => 'loops', 'column' => 'archived_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'direct', 'justification' => 'Archival audit can be detached; the Loop survives.'],
            ['key' => 'loop_decisions_author_id', 'type' => 'sql', 'table' => 'loop_decisions', 'column' => 'author_id', 'policy' => self::POLICY_ANONYMIZE, 'org_scope' => 'through_loop', 'justification' => 'A Decision is collective memory that must survive; only its attribution is anonymized.'],
            ['key' => 'loop_journal_entries_author_id', 'type' => 'sql', 'table' => 'loop_journal_entries', 'column' => 'author_id', 'policy' => self::POLICY_ANONYMIZE, 'org_scope' => 'through_loop', 'justification' => 'Journal entries are the Loop memory; authorship is anonymized, never erased.'],
            ['key' => 'loop_marketplace_links_added_by', 'type' => 'sql', 'table' => 'loop_marketplace_links', 'column' => 'added_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'through_loop', 'justification' => 'Who highlighted an offer is audit; the link survives.'],
            ['key' => 'loop_manifesto_sources_added_by', 'type' => 'sql', 'table' => 'loop_manifesto_sources', 'column' => 'added_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'through_loop', 'justification' => 'Source attribution audit can be detached.'],
            ['key' => 'loop_messages_deleted_by', 'type' => 'sql', 'table' => 'loop_messages', 'column' => 'deleted_by', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'through_loop', 'justification' => 'Moderation audit: who removed a message must remain answerable.'],
            // TASK-1693 bug Q — l'administration peut corriger le CORPS d'un
            // message. Meme nature que `deleted_by` juste au-dessus : qui a
            // reecrit les mots de quelqu'un d'autre doit rester imputable,
            // sinon la trace ne protege personne. RETAIN, donc — la colonne
            // elle-meme est `nullOnDelete` au niveau de la base.
            ['key' => 'loop_messages_edited_by', 'type' => 'sql', 'table' => 'loop_messages', 'column' => 'edited_by', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'through_loop', 'justification' => 'Moderation audit: who edited a message must remain answerable.'],
            // TASK-1693 bug Z — le registre des adresses publiques d'un membre.
            //
            // CASCADE, et c'est le seul choix juste : ces lignes n'existent que
            // pour reserver des adresses A CETTE PERSONNE. Le compte parti,
            // elles ne reservent plus rien — les RETENIR bloquerait
            // indefiniment des adresses au nom de quelqu'un qui n'est plus la.
            // La contrainte de base porte deja `cascadeOnDelete`.
            ['key' => 'user_slugs', 'type' => 'sql', 'table' => 'user_slugs', 'column' => 'user_id', 'policy' => self::POLICY_DELETE, 'org_scope' => 'direct', 'justification' => 'Public address reservations only make sense while the account exists.'],
            ['key' => 'messages_edited_by', 'type' => 'sql', 'table' => 'messages', 'column' => 'edited_by', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'through_transaction', 'justification' => 'Moderation audit: who edited a message must remain answerable.'],

            ['key' => 'loop_events_created_by', 'type' => 'sql', 'table' => 'loop_events', 'column' => 'created_by', 'policy' => self::POLICY_ANONYMIZE, 'org_scope' => 'through_loop', 'justification' => 'The event survives; its author is anonymized.'],
            ['key' => 'loop_events_cancelled_by', 'type' => 'sql', 'table' => 'loop_events', 'column' => 'cancelled_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'through_loop', 'justification' => 'Cancellation audit can be detached.'],
            ['key' => 'loop_event_responses_user_id', 'type' => 'sql', 'table' => 'loop_event_responses', 'column' => 'user_id', 'policy' => self::POLICY_DELETE, 'org_scope' => 'through_loop', 'justification' => 'An RSVP is user-specific participation.'],

            // TASK-1879 — la Veille : la publication survit, son auteur est anonymise
            // comme celui d'un Sondage ; les traces de gestion se detachent.
            ['key' => 'loop_watch_categories_created_by', 'type' => 'sql', 'table' => 'loop_watch_categories', 'column' => 'created_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'through_loop', 'justification' => 'A watch category belongs to the Loop; its creator can be detached.'],
            ['key' => 'loop_watch_items_created_by', 'type' => 'sql', 'table' => 'loop_watch_items', 'column' => 'created_by', 'policy' => self::POLICY_ANONYMIZE, 'org_scope' => 'through_loop', 'justification' => 'The watch item survives; its author is anonymized.'],
            ['key' => 'loop_watch_items_updated_by', 'type' => 'sql', 'table' => 'loop_watch_items', 'column' => 'updated_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'through_loop', 'justification' => 'Edit audit can be detached.'],

            ['key' => 'loop_polls_created_by', 'type' => 'sql', 'table' => 'loop_polls', 'column' => 'created_by', 'policy' => self::POLICY_ANONYMIZE, 'org_scope' => 'through_loop', 'justification' => 'The poll survives; its author is anonymized.'],
            ['key' => 'loop_polls_closed_by', 'type' => 'sql', 'table' => 'loop_polls', 'column' => 'closed_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'through_loop', 'justification' => 'Closure audit can be detached.'],
            /*
             * **BLOCK, et non DELETE.** Supprimer les votes changerait
             * retroactivement un resultat que le collectif a lu et sur lequel
             * il a peut-etre agi. Les anonymiser romprait l'unicite un-vote-par
             * -personne. Aucune des deux n'est evidente : c'est une decision
             * produit, et le registre existe pour la reclamer.
             */
            ['key' => 'loop_poll_votes_user_id', 'type' => 'sql', 'table' => 'loop_poll_votes', 'column' => 'user_id', 'policy' => self::POLICY_BLOCK, 'org_scope' => 'through_loop', 'justification' => 'Deleting votes would retroactively change a result the group acted on; anonymizing would break one-vote-per-person. Needs a product decision.'],

            ['key' => 'loop_join_requests_user_id', 'type' => 'sql', 'table' => 'loop_join_requests', 'column' => 'user_id', 'policy' => self::POLICY_DELETE, 'org_scope' => 'through_loop', 'justification' => 'A join request is user-specific participation.'],
            ['key' => 'loop_join_requests_decided_by', 'type' => 'sql', 'table' => 'loop_join_requests', 'column' => 'decided_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'through_loop', 'justification' => 'Decision audit can be detached.'],
            ['key' => 'loop_help_request_relays_requested_by', 'type' => 'sql', 'table' => 'loop_help_request_relays', 'column' => 'requested_by', 'policy' => self::POLICY_DELETE, 'org_scope' => 'direct', 'justification' => 'TASK-1916 C4 — a request to send a help request into a Loop is the requester own participation, like a join request: it goes with the account (FK NOT NULL, ON DELETE CASCADE). The help request itself follows its own lifecycle.'],
            ['key' => 'loop_help_request_relays_decided_by', 'type' => 'sql', 'table' => 'loop_help_request_relays', 'column' => 'decided_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'direct', 'justification' => 'TASK-1916 C4 — who approved or rejected the send is decision audit: the decision survives its author, who is simply detached (FK nullOnDelete).'],
            ['key' => 'loop_invitations_sender_id', 'type' => 'sql', 'table' => 'loop_invitations', 'column' => 'sender_id', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'through_loop', 'justification' => 'Invitation sender is audit/history, as for blog invitations.'],
            ['key' => 'loop_invitations_accepted_by_user_id', 'type' => 'sql', 'table' => 'loop_invitations', 'column' => 'accepted_by_user_id', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'through_loop', 'justification' => 'Invitation acceptance is audit/history.'],
            // TASK-1659 : l'invitation DIRECTE a une Organization. Meme
            // classement que ses deux soeurs ci-dessus — une invitation est
            // un fait d'HISTOIRE de l'Organization : qui a ouvert l'acces, et
            // qui l'a utilise. Elle doit survivre au depart de l'un comme de
            // l'autre, sinon on perd la trace de la facon dont un compte est
            // entre. Les deux FK sont `nullOnDelete` : la ligne reste, la
            // personne est detachee.
            ['key' => 'organization_invitations_created_by_user_id', 'type' => 'sql', 'table' => 'organization_invitations', 'column' => 'created_by_user_id', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'direct', 'justification' => 'Who opened an access is Organization audit/history, as for loop and blog invitations.'],
            ['key' => 'organization_invitations_accepted_by_user_id', 'type' => 'sql', 'table' => 'organization_invitations', 'column' => 'accepted_by_user_id', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'direct', 'justification' => 'Invitation acceptance is audit/history: it records how an account came to exist.'],
            // TASK-1413 (CRM-1) : le Contact CRM est la fiche de RELATION de
            // l'Organization, pas le magasin personnel du membre. Il existe
            // AVANT tout compte et doit survivre au depart du membre : la FK
            // est nullOnDelete, le membre est simplement DETACHE et
            // l'historique commercial reste a l'Organization. L'auteur de la
            // fiche est un audit detachable, comme partout ailleurs.
            ['key' => 'crm_contacts_user_id', 'type' => 'sql', 'table' => 'crm_contacts', 'column' => 'user_id', 'policy' => self::POLICY_DETACH, 'org_scope' => 'direct', 'justification' => 'A CRM contact is the Organization relationship record (TASK-1413): it exists before any account and must outlive the member, who is simply detached (FK nullOnDelete). The commercial history stays with the Organization.'],
            ['key' => 'crm_contacts_created_by_user_id', 'type' => 'sql', 'table' => 'crm_contacts', 'column' => 'created_by_user_id', 'policy' => self::POLICY_DETACH, 'org_scope' => 'direct', 'justification' => 'Who created a CRM contact is Organization audit, not personal data: the author is detached (TASK-1413).'],
            // TASK-1414 (CRM-2) : la timeline d'un Contact est la memoire de
            // l'Organization (append-only). L'auteur d'un fait est detache,
            // le fait reste.
            ['key' => 'crm_contact_events_author_user_id', 'type' => 'sql', 'table' => 'crm_contact_events', 'column' => 'author_user_id', 'policy' => self::POLICY_DETACH, 'org_scope' => 'direct', 'justification' => 'A CRM timeline event belongs to the Organization relationship history (TASK-1414): it must outlive its author, who is simply detached (FK nullOnDelete).'],

            ['key' => 'loop_roadmap_items_created_by', 'type' => 'sql', 'table' => 'loop_roadmap_items', 'column' => 'created_by', 'policy' => self::POLICY_ANONYMIZE, 'org_scope' => 'through_loop', 'justification' => 'The action survives; its author is anonymized.'],
            ['key' => 'loop_roadmap_item_messages_user_id', 'type' => 'sql', 'table' => 'loop_roadmap_item_messages', 'column' => 'user_id', 'policy' => self::POLICY_ANONYMIZE, 'org_scope' => 'through_loop', 'justification' => 'Thread author is anonymized, as for ChatLoop messages.'],
            ['key' => 'loop_roadmap_item_user', 'type' => 'sql', 'table' => 'loop_roadmap_item_user', 'column' => 'user_id', 'policy' => self::POLICY_DELETE, 'org_scope' => 'through_loop', 'justification' => 'Assignment is user-specific participation.'],
            ['key' => 'loop_roadmap_labels_created_by', 'type' => 'sql', 'table' => 'loop_roadmap_labels', 'column' => 'created_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'through_loop', 'justification' => 'Label creation audit can be detached.'],

            /*
             * ── Formation ───────────────────────────────────────────────────
             *
             * Le support de cours survit au depart de qui l'a monte : ces
             * colonnes sont un audit, pas une signature. La progression et les
             * copies, elles, sont personnelles.
             */
            ['key' => 'course_modules_created_by', 'type' => 'sql', 'table' => 'course_modules', 'column' => 'created_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'through_loop', 'justification' => 'Course material survives its author; the audit column can be detached.'],
            ['key' => 'course_sequences_created_by', 'type' => 'sql', 'table' => 'course_sequences', 'column' => 'created_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'through_loop', 'justification' => 'Course material survives its author.'],
            ['key' => 'course_quizzes_created_by', 'type' => 'sql', 'table' => 'course_quizzes', 'column' => 'created_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'through_loop', 'justification' => 'Course material survives its author.'],
            ['key' => 'course_assignments_created_by', 'type' => 'sql', 'table' => 'course_assignments', 'column' => 'created_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'through_loop', 'justification' => 'Course material survives its author.'],

            ['key' => 'course_sequence_progress_user_id', 'type' => 'sql', 'table' => 'course_sequence_progress', 'column' => 'user_id', 'policy' => self::POLICY_DELETE, 'org_scope' => 'through_loop', 'justification' => 'Personal progress is user-specific data.'],
            ['key' => 'course_sequence_progress_unlocked_by', 'type' => 'sql', 'table' => 'course_sequence_progress', 'column' => 'unlocked_by', 'policy' => self::POLICY_DETACH, 'org_scope' => 'through_loop', 'justification' => 'Unlocking audit can be detached.'],
            ['key' => 'course_sequence_progress_validated_by', 'type' => 'sql', 'table' => 'course_sequence_progress', 'column' => 'validated_by', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'through_loop', 'justification' => 'Human validation is the record that a person vouched for an acquisition; it stays answerable.'],

            /*
             * **BLOCK, et non DELETE.** Une copie rendue n'appartient pas
             * qu'a son auteur : le formateur l'a lue, corrigee, et peut-etre
             * validee. La supprimer effacerait le travail d'evaluation d'un
             * tiers, et la retenir garde une donnee personnelle. Decision
             * produit.
             */
            ['key' => 'course_submissions_user_id', 'type' => 'sql', 'table' => 'course_submissions', 'column' => 'user_id', 'policy' => self::POLICY_BLOCK, 'org_scope' => 'through_loop', 'justification' => 'A submission carries both personal work and a trainer’s evaluation; deleting or retaining both have costs. Needs a product decision.'],
            ['key' => 'course_submissions_reviewed_by', 'type' => 'sql', 'table' => 'course_submissions', 'column' => 'reviewed_by', 'policy' => self::POLICY_RETAIN, 'org_scope' => 'through_loop', 'justification' => 'Who validated a submission stays answerable.'],
            /*
             * **BLOCK, et non DELETE.** Une tentative de QCM est personnelle,
             * mais elle est aussi ce qui debloque une Sequence : l'effacer
             * pourrait rouvrir un parcours deja franchi. Decision produit.
             */
            ['key' => 'course_quiz_attempts_user_id', 'type' => 'sql', 'table' => 'course_quiz_attempts', 'column' => 'user_id', 'policy' => self::POLICY_BLOCK, 'org_scope' => 'through_loop', 'justification' => 'A quiz attempt is personal but also unlocks a Sequence; erasing it could reopen a completed path. Needs a product decision.'],
        ];
    }

    public static function sqlRegistryPairs(): array
    {
        return collect(self::entries())
            ->where('type', 'sql')
            ->map(fn (array $entry) => $entry['table'].'.'.$entry['column'])
            ->values()
            ->all();
    }

    public static function nonSqlEntries(): array
    {
        return collect(self::entries())
            ->where('type', 'non_sql')
            ->values()
            ->all();
    }

    /**
     * TASK-1638 — les lignes d'une entree BLOCK que la suppression sait RESOUDRE.
     *
     * Declarees UNE SEULE FOIS, au registre. `countEntry()` les retire du
     * comptage et `UserDeletionExecutor` les purge : les deux lisent CETTE
     * methode, aucun service ne reecrit la valeur.
     *
     * @return array{column: string, value: string}|null
     */
    public static function resolvableRows(string $key): ?array
    {
        foreach (self::entries() as $entry) {
            if ($entry['key'] === $key) {
                return $entry['resolvable_rows'] ?? null;
            }
        }

        return null;
    }

    /**
     * Retire du comptage les lignes resolvables d'une entree.
     *
     * La regle est un TOUT OU RIEN par compte : ce qui reste apres exclusion
     * est le nombre de lignes qui bloquent VRAIMENT. Zero => plus de blocage ;
     * une seule ligne d'une autre raison => l'entree bloque, avec ce compte.
     */
    public static function excludeResolvableRows(Builder $query, array $entry, ?string $table = null): void
    {
        $resolvable = $entry['resolvable_rows'] ?? null;

        if ($resolvable === null) {
            return;
        }

        $table ??= $entry['table'] ?? null;

        // Colonne declaree mais absente du schema : on n'exclut RIEN, donc
        // l'entree continue de bloquer. Le defaut se voit (garde de coherence),
        // il ne se traduit jamais par une suppression qu'on n'avait pas voulue.
        if ($table === null || ! Schema::hasColumn($table, $resolvable['column'])) {
            return;
        }

        // `point_ledger.reason` est NOT NULL : `!=` couvre donc toutes les
        // lignes qui ne sont pas exactement la raison declaree.
        $query->where($table.'.'.$resolvable['column'], '!=', $resolvable['value']);
    }

    public function preview(User $user, ?Organization $organization = null): array
    {
        $counts = [
            'own' => [],
            'part' => [],
            'audit' => [],
            'delete' => [],
            'retain' => [],
            'block' => [],
            'unclassified' => [],
            'policies' => [],
        ];

        foreach (self::entries() as $entry) {
            $policy = $entry['policy'] ?? 'unclassified';
            $bucket = $this->bucketForPolicy($policy);
            $count = $this->countEntry($entry, $user, $organization);

            $counts[$bucket][$entry['key']] = $count;
            $counts['policies'][$policy][$entry['key']] = $count;
        }

        return $counts;
    }

    public function transferEstimate(User $user, string $transferToId, ?Organization $organization = null): array
    {
        $transferTo = User::assignable()->find($transferToId);
        $organizationId = $organization?->id ?? $user->organization_id;

        if (! $transferTo || $transferTo->organization_id !== $organizationId) {
            return [];
        }

        $counts = [];

        foreach (self::entries() as $entry) {
            if (($entry['policy'] ?? null) === self::POLICY_TRANSFER) {
                $counts[$entry['key']] = $this->countEntry($entry, $user, $organization);
            }
        }

        return $counts;
    }

    private function bucketForPolicy(string $policy): string
    {
        return match ($policy) {
            self::POLICY_TRANSFER => 'own',
            self::POLICY_DETACH => 'part',
            self::POLICY_ANONYMIZE => 'audit',
            self::POLICY_DELETE => 'delete',
            self::POLICY_RETAIN => 'retain',
            self::POLICY_BLOCK => 'block',
            default => 'unclassified',
        };
    }

    private function countEntry(array $entry, User $user, ?Organization $organization): int
    {
        $count = $entry['count'] ?? null;
        $table = $count['table'] ?? $entry['table'] ?? null;
        $column = $count['column'] ?? $entry['column'] ?? null;

        if (! $table || ! $column || ! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
            return 0;
        }

        $query = DB::table($table);

        if (($count['matches_organization'] ?? false) === true) {
            if (! $organization) {
                return 0;
            }

            $query->where($table.'.'.$column, $organization->id);
        } else {
            $query->where($table.'.'.$column, $user->id);
        }

        $this->applyOrganizationScope($query, $table, $entry['org_scope'] ?? 'none', $organization);

        // TASK-1638 — ce que la suppression sait resoudre ne compte pas comme un
        // blocage. `preview()` (SuperAdmin ET OrgAdmin) et le precheck de
        // l'executor passent tous les deux par ici : la regle ne peut pas
        // diverger entre l'ecran et l'execution.
        self::excludeResolvableRows($query, $entry, $table);

        return $query->count();
    }

    private function applyOrganizationScope(Builder $query, string $table, string $scope, ?Organization $organization): void
    {
        if (! $organization) {
            return;
        }

        match ($scope) {
            'direct' => $this->whereColumnIfExists($query, $table, 'organization_id', $organization->id),
            'user_organization' => $this->whereColumnIfExists($query, $table, 'organization_id', $organization->id),
            'self' => $query->where($table.'.id', $organization->id),
            'through_loop' => $this->joinScoped($query, $table, 'loops', 'loop_id', 'id', $organization->id),
            'through_transaction' => $this->joinScoped($query, $table, 'transactions', 'transaction_id', 'id', $organization->id),
            'through_blog_post' => $this->joinScoped($query, $table, 'blog_posts', 'blog_post_id', 'id', $organization->id),
            'through_blog_annotation' => $this->joinTwoHopScoped($query, $table, 'blog_post_annotations', 'annotation_id', 'id', 'blog_posts', 'blog_post_id', 'id', $organization->id),
            'through_dossier' => $this->joinScoped($query, $table, 'dossiers', 'dossier_id', 'id', $organization->id),
            'through_article_series' => $this->joinScoped($query, $table, 'article_series', 'article_series_id', 'id', $organization->id),
            'through_profile_agent_conversation' => $this->joinScoped($query, $table, 'profile_agent_conversations', 'conversation_id', 'id', $organization->id),
            default => null,
        };
    }

    private function whereColumnIfExists(Builder $query, string $table, string $column, string $value): void
    {
        if (Schema::hasColumn($table, $column)) {
            $query->where($table.'.'.$column, $value);
        }
    }

    private function joinScoped(Builder $query, string $table, string $joinTable, string $localColumn, string $joinColumn, string $organizationId): void
    {
        if (! Schema::hasTable($joinTable) || ! Schema::hasColumn($table, $localColumn) || ! Schema::hasColumn($joinTable, 'organization_id')) {
            return;
        }

        $query->join($joinTable, $table.'.'.$localColumn, '=', $joinTable.'.'.$joinColumn)
            ->where($joinTable.'.organization_id', $organizationId);
    }

    private function joinTwoHopScoped(Builder $query, string $table, string $firstJoinTable, string $localColumn, string $firstJoinColumn, string $secondJoinTable, string $firstJoinLocalColumn, string $secondJoinColumn, string $organizationId): void
    {
        if (! Schema::hasTable($firstJoinTable) || ! Schema::hasTable($secondJoinTable) || ! Schema::hasColumn($table, $localColumn) || ! Schema::hasColumn($firstJoinTable, $firstJoinLocalColumn) || ! Schema::hasColumn($secondJoinTable, 'organization_id')) {
            return;
        }

        $query->join($firstJoinTable, $table.'.'.$localColumn, '=', $firstJoinTable.'.'.$firstJoinColumn)
            ->join($secondJoinTable, $firstJoinTable.'.'.$firstJoinLocalColumn, '=', $secondJoinTable.'.'.$secondJoinColumn)
            ->where($secondJoinTable.'.organization_id', $organizationId);
    }
}
