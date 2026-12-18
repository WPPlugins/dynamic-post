<?php
/**
 * Dynamic Post — uninstall handler.
 *
 * Runs ONLY when the plugin is deleted from the WordPress admin (not on
 * deactivation). WordPress sets WP_UNINSTALL_PLUGIN before including this file.
 *
 * =====================================================================
 *  UNINSTALL-SAFETY RULE  (read before adding ANY deletion here)
 * =====================================================================
 *  This plugin can store regulatory-compliance EVIDENCE and reviewer
 *  identity/credential data. That information may be subject to retention
 *  obligations (e.g. FINRA recordkeeping) and is what makes the sealed
 *  compliance records verifiable. Destroying it can invalidate every
 *  examiner report on the site (lose the HMAC secret and ALL seals read as
 *  "NOT VERIFIED") and erase the audit trail.
 *
 *  Therefore this uninstaller INTENTIONALLY DELETES NOTHING by default —
 *  it preserves all data exactly as the site had it, matching the prior
 *  behavior of having no uninstall handler at all.
 *
 *  If a future version ever adds cleanup here, it MUST NOT delete any of
 *  the protected keys listed below (post meta or options). Filter them out
 *  first. Removing them is a data-loss and compliance-integrity bug, not a
 *  convenience.
 * =====================================================================
 */

// Standard guard: never run unless WordPress is performing an uninstall.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Protected post-meta keys — compliance evidence + per-article review state.
 * NEVER delete these on uninstall.
 */
$dp_protected_post_meta = array(
	'_dp_compliance_record',          // sealed attestation record (the evidence)
	'_dp_compliance_sig',             // HMAC seal over the record
	'_dp_compliance_editlog',         // tamper-evident, hash-chained edit log
	'_dp_compliance_draft_checklist', // in-progress checklist ticks
	'_dp_locked',                     // protects an article from cleanup/overwrite
	'_dp_reviewed_by',                // reviewer attribution (E-E-A-T + review schema)
	'_dp_reviewed_at',
	'_dp_reviewed_hash',              // tamper-evidence for the reviewed badge
);

/**
 * Protected option keys — the seal secret. Losing this makes EVERY existing
 * compliance record unverifiable, so it must survive uninstall.
 */
$dp_protected_options = array(
	'dp_compliance_hmac_secret',      // secret that signs/verifies all records
);

/**
 * Protected user-meta keys — reviewer identity and credential data.
 * NEVER delete these on uninstall.
 */
$dp_protected_user_meta = array(
	'dp_compliance_principal',        // registered-principal flag
	'dp_reviewer_licensing_body',
	'dp_reviewer_verify_url',
	'dp_reviewer_license_jurisdiction',
	'dp_reviewer_license_number',
	'dp_reviewer_license_expiry',
	'dp_reviewer_designation',
	'dp_reviewer_title',
);

/*
 * No deletions are performed. The arrays above are the canonical list of keys
 * that any future cleanup must preserve. They are defined here (rather than
 * only in a comment) so that a developer who later adds deletion logic has the
 * exclusion list right in front of them.
 *
 * Example of the ONLY safe pattern, if cleanup is ever added:
 *
 *   // delete only keys NOT in $dp_protected_options, e.g.
 *   // delete_option( 'some_transient_cache_key' );  // OK — not protected
 *   // (Never call delete_post_meta/delete_option on a protected key.)
 */

// Intentionally end here — preserve all data.
unset( $dp_protected_post_meta, $dp_protected_options, $dp_protected_user_meta );