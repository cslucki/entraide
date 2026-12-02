<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * TASK-1930 — garde-fou : BouclePro TUTOIE ses membres.
 *
 * Aucun texte français de `lang/fr` ne doit contenir « vous / votre / vos »
 * ni un verbe en « -ez », sauf les exceptions ci-dessous, qui sont EXPLICITES :
 * écrans SuperAdmin (`/admin/*`), textes des notifications Push (TASK
 * suivante), faux positifs et deux textes qui parlent à plusieurs personnes
 * ou que le code relit.
 *
 * Le test échoue dans les deux sens : un nouveau « vous » non listé est refusé,
 * et une exception devenue inutile (texte tutoyé depuis) doit être retirée.
 */
class TASK1930TutoiementGardeFouTest extends TestCase
{
    private const VOUVOIEMENT = '/\b(vous|votre|vos)\b|\b(?!chez\b)\p{L}+ez\b/iu';

    /** Clés qui gardent légitimement un mot de la liste. */
    private const EXCEPTIONS = [
        // Faux positifs : « assez », « Rendez-vous ».
        'about.s3_text',
        'ai.quality_no_feedback_title',
        'crm.channel.meeting',
        'crm.action_type.meeting',
        'loops.not_enough_content_to_summarize',
        'member_ai_profile.contact_options.proposer_rendez_vous',
        // S'adresse aux deux membres d'une entraide.
        'entraide.conversation_d_abord',
        // Texte posé dans le document du collectif de la Boucle, relu par RootDocumentLocaleRepairService.
        'loops.root_document_intro_placeholder',
        // Écrans SuperAdmin seuls.
        'blog.slug_help',
        'loops.types_admin_error_unknown_base',
        'loops.types_admin_error_type_in_use',
        'organization_invitations.host_invalid',
        // Corps du Push de test réellement envoyé : TASK Push.
        'push.test_payload_body',
    ];

    /** Textes des notifications Push : TASK suivante. */
    private const PREFIXES = [
        'notifications.push_body',
        'notifications.push_title',
        'notifications.push_named',
    ];

    /** Écrans SuperAdmin du groupe `admin` (les écrans de l'admin d'organisation sont tutoyés). */
    private const ADMIN = [
        'admin.feed_replay_pick_organization',
        'admin.feed_replay_pick_a_type',
        'admin.feed_auto_events_help',
        'admin.login_as_self',
        'admin.feed_comment_delete_confirm',
        'admin.ai_model_leave_empty',
        'admin.ai_config_intro',
        'admin.ai_no_providers',
        'admin.organization_rerank_requires_ai_config',
        'admin.message_edit_visibility_notice',
        'admin.location_legacy_hint',
        'admin.org_country_section_hint',
        'admin.org_priority_countries_hint',
        'admin.org_membership_section_hint',
        'admin.org_requires_account_approval_hint',
        'admin.users_closed_use_reopen',
        'admin.users_erasure_record_hint',
        'admin.users_pending_approval_title',
        'admin.system_notification_variants.loop.mention.created',
        'admin.system_notification_customize_hint',
        'admin.system_notification_customization_created',
        'admin.system_email_create_customization_hint',
        'admin.system_email_customization_created',
        'admin.emailer_max_50_hint',
        'admin.emailer_confirm_message',
        'admin.emailer_scope_hint',
        'admin.scenario_packs_missing_provisionable',
        'admin.usage_reference_form_hint',
        'admin.root_destination_private_org',
        'admin.assign_data.preview_critical',
        'admin.scenario_manager.refus_not_valid',
        'admin.scenario_manager.refus_not_validated',
        'admin.scenario_manager.refus_not_approved',
        'admin.scenario_manager.refus_revalidation_failed',
        'admin.scenario_manager.refus_capture_invalid',
        'admin.scenario_manager.capture_intro',
        'admin.scenario_manager.capture_version_hint',
        'admin.scenario_manager.visual_intro',
        'admin.scenario_manager.visual_unparsable',
        'admin.scenario_manager.visual_loaded',
        'admin.scenario_manager.visual_loop_needs_person',
        'admin.scenario_manager.visual_membership_empty',
        'admin.scenario_manager.refus_still_referenced',
        'admin.scenario_manager.refus_no_persona',
        'admin.scenario_manager.refus_load_already_owned',
        'admin.scenario_manager.refus_foreign_content',
        'admin.scenario_manager.refus_loaded_version',
        'admin.scenario_manager.refus_unparsable_source',
        'admin.scenario_manager.approval_intro',
        'admin.scenario_manager.flash_created',
        'admin.scenario_manager.personas_intro',
        'admin.scenario_manager.personas_warning_title',
        'admin.scenario_manager.personas_warning_body',
        'admin.scenario_manager.persona_banner_body',
        'admin.scenario_manager.editor_locked',
        'admin.scenario_manager.no_result_hint',
        'admin.scenario_manager.templates_hint',
        'admin.scenario_manager.new_choose',
        'admin.scenario_manager.duplicate_not_capture',
        'admin.scenario_manager.delete_blocked_loaded',
        'admin.scenario_manager.todo_hint',
        'admin.user_delete.block.transfer_required',
        'admin.user_delete.block.orgs_as_admin',
        'admin.user_delete.block.loop_last_owner',
        'admin.user_delete.block.transfer_target_self',
        'admin.user_delete.stale',
        'admin.users_avatar_required',
        'admin.user_delete_modal_transfer_label',
        'admin.points_adjust_hint',
        'admin.password_section_hint',
        'admin.points_intro',
        'admin.users_create_prefilled_from_invitation',
        'admin.loop_events_announce_hint',
        'admin.push_test_intro',
        'admin.push_test_body',
        'admin.push_test_no_eligible_device',
        'admin.push_test_accepted_is_not_displayed',
        'admin.push_test_device_forgotten',
        'admin.push_devices_remove_this_device_warning',
        'admin.push_devices_removed',
        'admin.import_rss.erreurs.aucun_flux_charge',
        'admin.import_rss.sources.vide',
        'admin.import_rss.fiche.choisir_organization_pour_creer',
        'admin.image_optimizer.confirm_required',
        'admin.image_optimizer.already_running',
        'admin.image_optimizer.navigate_hint',
        'admin.image_optimizer.manual_hint',
        'admin.image_optimizer.manual_driving',
        'admin.image_optimizer.manual_stopped',
        'admin.image_optimizer.manual_error',
        'admin.ai_org_config.index_lead',
    ];

    /** @return array<string, string> */
    private function textes(): array
    {
        $out = [];
        foreach (File::glob(lang_path('fr/*.php')) as $fichier) {
            $groupe = basename($fichier, '.php');
            $out += $this->aplatir(require $fichier, $groupe);
        }

        return $out;
    }

    /** @return array<string, string> */
    private function aplatir(mixed $valeur, string $chemin): array
    {
        if (is_string($valeur)) {
            return [$chemin => $valeur];
        }
        $out = [];
        foreach ((array) $valeur as $cle => $v) {
            $out += $this->aplatir($v, $chemin.'.'.$cle);
        }

        return $out;
    }

    private function exception(string $cle): bool
    {
        if (in_array($cle, self::EXCEPTIONS, true) || in_array($cle, self::ADMIN, true)) {
            return true;
        }
        foreach (self::PREFIXES as $prefixe) {
            if (str_starts_with($cle, $prefixe)) {
                return true;
            }
        }

        return false;
    }

    public function test_aucun_texte_francais_ne_vouvoie_hors_exceptions(): void
    {
        $fautifs = [];
        foreach ($this->textes() as $cle => $texte) {
            if (preg_match(self::VOUVOIEMENT, strip_tags($texte)) && ! $this->exception($cle)) {
                $fautifs[] = $cle.' : '.mb_substr($texte, 0, 70);
            }
        }

        $this->assertSame([], $fautifs, "Ces textes vouvoient : BouclePro tutoie ses membres.\n".implode("\n", $fautifs));
    }

    public function test_chaque_exception_vouvoie_encore(): void
    {
        $textes = $this->textes();
        $inutiles = [];
        foreach (array_merge(self::EXCEPTIONS, self::ADMIN) as $cle) {
            if (! isset($textes[$cle]) || ! preg_match(self::VOUVOIEMENT, strip_tags($textes[$cle]))) {
                $inutiles[] = $cle;
            }
        }

        $this->assertSame([], $inutiles, 'Exceptions devenues inutiles : retire-les de la liste.');
    }
}
