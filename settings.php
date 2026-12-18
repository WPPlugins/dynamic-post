<?php
// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) { exit; }
// === SECURITY/OBSERVABILITY HARDENING (May 2026, item #10): see header
// of wp_plugin_dynamic_post.php for rationale. ===
if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
    error_reporting(0);
}

if(!class_exists('WP_Plugin_Dynamic_Post_Settings'))
{
    class WP_Plugin_Dynamic_Post_Settings
    {
        // === NEW: Helper to get Grok key from DB (with fallback) – v8.5 ===
        public function get_grok_ai_key() {
            $key = get_option('grok_ai_api_key', false);
            if ($key !== false && !empty($key)) {
                return $key;
            }
            // fallback to current define (keeps all existing code working)
            return defined('GROK_AI_API_KEY') ? GROK_AI_API_KEY : '';
        }
		public function __construct()
		{
			add_action('admin_init', array(&$this, 'admin_init'));
			add_action('admin_menu', array(&$this, 'add_menu'));    
		} 

		public function admin_init()
        {
            register_setting('wp_plugin_dynamic_post-group', 'terms_of_use', array($this, 'sanitize_terms_of_use'));
            // === TIER-5b (May 2026): format-validate api_key on save ===
            register_setting('wp_plugin_dynamic_post-group', 'api_key', array($this, 'validate_api_key'));

            // === v8.6: Fetch Grok AI master key from Dynamic Post API and save to DB ===
            if (get_option('grok_ai_api_key', false) === false) {
                $dc_key = get_option('api_key');
                if ($dc_key) {
                    $url = 'https://www.dynamicontent.net/api/getarticles.php';
                    $response = wp_remote_post($url, array(
                        'timeout' => 15,
                        'body' => array(
                            'dckey'     => $dc_key,
                            'cat'       => '',
                            'month'     => '',
                            'year'      => '',
                            'calltype'  => '2'
                        )
                    ));
                    if (!is_wp_error($response)) {
                        $body = wp_remote_retrieve_body($response);
                        $data = json_decode($body, true);
                        if (isset($data['grok_ai_api_key']) && !empty($data['grok_ai_api_key'])) {
                            // === v9.9: encrypt at rest (enc:v1:) via the main class's static
                            // encryptor. The DC JSON is the source of truth; this option is a
                            // cache. If the encryptor isn't reachable, fall back to plaintext —
                            // get_grok_ai_key() accepts the bare xai- form, so Grok still works.
                            $grok_to_store = $data['grok_ai_api_key'];
                            if (class_exists('Post_Type_Dynamic_Post') && method_exists('Post_Type_Dynamic_Post', 'encrypt_grok_key')) {
                                $grok_to_store = Post_Type_Dynamic_Post::encrypt_grok_key($data['grok_ai_api_key']);
                            }
                            update_option('grok_ai_api_key', $grok_to_store, false);
                        }
                    }
                }
            }

            register_setting('wp_plugin_dynamic_post-group', 'hide_images', 'absint');
            register_setting('wp_plugin_dynamic_post-group', 'dp_faq_scan_all_posts', 'absint');
            register_setting('wp_plugin_dynamic_post-group', 'dp_faq_scan_pages', 'absint');
            register_setting('wp_plugin_dynamic_post-group', 'hide_metadata', 'absint');
            register_setting('wp_plugin_dynamic_post-group', 'canonical_metadata', 'absint');
            register_setting('wp_plugin_dynamic_post-group', 'feat_ured', 'absint');
            register_setting('wp_plugin_dynamic_post-group', 'feat_ured2', 'absint');
            register_setting('wp_plugin_dynamic_post-group', 'auto_up', 'absint');
            // === v10.0 ENTERPRISE: Compliance Mode master toggle (INC 1, inert) ===
            register_setting('wp_plugin_dynamic_post-group', 'dp_compliance_mode_enabled', 'absint');
            // === v10.0 ENTERPRISE: Compliance Mode regime + scope (INC 1d, inert) ===
            register_setting('wp_plugin_dynamic_post-group', 'dp_compliance_default_regime', array($this, 'sanitize_compliance_regime'));
            register_setting('wp_plugin_dynamic_post-group', 'dp_compliance_scope_mode', array($this, 'sanitize_compliance_scope_mode'));
            register_setting('wp_plugin_dynamic_post-group', 'dp_compliance_nudge_enabled', 'absint');
            register_setting('wp_plugin_dynamic_post-group', 'dp_compliance_nudge_email', 'sanitize_email');
            register_setting('wp_plugin_dynamic_post-group', 'dp_compliance_secondary_disclaimer', 'sanitize_textarea_field');
            register_setting('wp_plugin_dynamic_post-group', 'content_css', 'wp_strip_all_tags');
            // === LIKESHARE (June 2026): Like/Share button settings ===
            register_setting('wp_plugin_dynamic_post-group', 'dp_likeshare_enabled', array($this, 'sanitize_likeshare_enabled'));
            register_setting('wp_plugin_dynamic_post-group', 'dp_likeshare_scope', array($this, 'sanitize_likeshare_scope'));
            register_setting('wp_plugin_dynamic_post-group', 'dp_likeshare_heading', 'sanitize_text_field');
            // === "Powered by Dynamic Post" (June 2026): optional opt-in blog footer credit (0/1). ===
            register_setting('wp_plugin_dynamic_post-group', 'dp_powered_by', 'absint');
            // NEW v7.0: RSS Feeds (array of up to 5 URLs)
            register_setting('wp_plugin_dynamic_post-group', 'dynamic_post_rss_feeds', array($this, 'validate_rss_feeds'));
            register_setting('wp_plugin_dynamic_post-group', 'dynamic_post_rss_enabled', array($this, 'sanitize_rss_array'));
            register_setting('wp_plugin_dynamic_post-group', 'dynamic_post_rss_frequency', array($this, 'sanitize_rss_text_array'));
            register_setting('wp_plugin_dynamic_post-group', 'dynamic_post_rss_limit', array($this, 'sanitize_rss_int_array'));
            register_setting('wp_plugin_dynamic_post-group', 'dynamic_post_rss_category_map', array($this, 'sanitize_rss_text_array'));
            // === TOGGLE COHERENCE (May 2026, item #11) ===
            // When validate_rss_feeds() strips a URL (SSRF rejection,
            // malformed URL, duplicate-source rejection) the matching
            // "Enable this RSS Feed" toggle would otherwise remain ticked,
            // leaving the admin with a checked toggle next to a blank URL
            // field. Functionally harmless (process_rss_feeds skips empty
            // URLs) but visually misleading. This filter runs right before
            // dynamic_post_rss_enabled is written and masks off any slot
            // whose URL is now empty. Ordering: register_setting() lines
            // above register dynamic_post_rss_feeds BEFORE
            // dynamic_post_rss_enabled, so by the time this filter fires
            // the feeds option has already been saved with stripped URLs.
            // dynamic_post_rss_enabled, so by the time this filter fires
            // dynamic_post_rss_feeds has already been processed by validate_rss_feeds.
            add_filter('pre_update_option_dynamic_post_rss_enabled', array($this, 'mask_rss_enabled_for_blank_urls'), 10, 2);

            // === TIER 2 (May 2026): RSS Feeds trial cap for Free API ===
            // Runs at priority 20, AFTER mask_rss_enabled_for_blank_urls
            // (priority 10). So by the time we see the enabled array,
            // blank-URL slots have already been masked off, and we only
            // need to enforce: at most 1 enabled slot on Free.
            // If admin enabled multiple, keep the first one and zero
            // the rest. The corresponding rss_limit option is clamped to
            // 1 by a separate filter below (because limit and enabled
            // are independent options).
            add_filter('pre_update_option_dynamic_post_rss_enabled', array($this, 'enforce_rss_free_trial_cap'), 20, 2);
            add_filter('pre_update_option_dynamic_post_rss_limit', array($this, 'enforce_rss_free_trial_limit_cap'), 10, 2);

            register_setting('wp_plugin_dynamic_post-group', 'dynamic_post_rss_save_images_locally', array($this, 'sanitize_rss_int_array'));            
            // === NEW: Grok AI Integration (v8.2) ===
            // === LANDMINE-FIX-2 (May 2026): register_setting() REMOVED ===
            // Same data-wipe pattern as LANDMINE-FIX-1 (LM/AoS). Grok inputs
            // live OUTSIDE the main <form action="options.php"> (at template
            // lines 2736-2852, before the main form opens at line 3003), so
            // they aren't in $_POST when the main form submits. options.php
            // would null every grok_* option registered to this group.
            // Plugin line 4287 already documents the Grok-via-AJAX migration;
            // these register_setting() lines were leftovers that never got
            // cleaned up. The plugin already removed grok_verify_sources_enabled
            // in change #3 (see line 247 comment) for the same reason.
            //
            // grok_ai_enabled is doubly orphaned: no update_option, no
            // get_option, no form input — completely unused. Safe removal.
            // -- removed register_setting line for: grok_ai_enabled
            // === NEW v8.1.9: Smart Meta & ClaimReview toggles (so they save) ===
            register_setting('wp_plugin_dynamic_post-group', 'dynamic_post_enable_smart_meta', 'intval');
            register_setting('wp_plugin_dynamic_post-group', 'dynamic_post_enable_claim_review', 'intval');   
            register_setting('wp_plugin_dynamic_post-group', 'dynamic_post_enable_focus_kw', 'intval');
            // === NEW v8.2.3: GROK SEO KEYWORDS FIELD ===
            // === LANDMINE-FIX-2 (May 2026): register_setting() REMOVED ===
            // -- removed register_setting lines for:
            //    grok_seo_keywords
            //    grok_monthly_recurring_topic
            //    grok_monthly_recurring_post_status
            // These options are written by save_grok_settings() (AJAX
            // handler at line ~4318) and read via get_option() throughout
            // the codebase. Neither path requires register_setting().

            // === NEW: Include Sources Section checkbox (v8.8) ===
            // === LANDMINE-FIX-2 (May 2026): register_setting REMOVED for grok_include_sources ===

            // === NEW: Maximum acceptable link age dropdown (v8.9) ===
            // === LANDMINE-FIX-2 (May 2026): register_setting REMOVED for grok_max_link_age ===

            // === LINKMASTER PATCH 1 (May 2026): register the 5 Linkmaster options ===
            // Storage layer only. The filter engine that reads these
            // ships in Patch 2 — until then these options persist but
            // produce no front-end effect.
            //   dp_linkmaster_enabled        master on/off ('0' or '1')
            //   dp_linkmaster_max_per_post   global cap (int 0-50)
            //   dp_linkmaster_min_word_count skip-short-articles floor (int 0-5000)
            //   dp_linkmaster_open_new_tab   target="_blank" toggle ('0' or '1')
            //   dp_linkmaster_map            array of up to 25 keyword/url rows
            //
            // === LANDMINE-FIX-1 (May 2026): register_setting() REMOVED ===
            // Previously these 5 options were registered to the
            // 'wp_plugin_dynamic_post-group' WP Settings API group with a
            // comment claiming this was "for WP-side hygiene only." That
            // comment was wrong. Being in the group exposes options to
            // WP core's options.php iteration: on every submit of the
            // main settings <form action="options.php">, options.php
            // loops ALL group options and calls update_option(name, null)
            // for any option NOT present in $_POST. The LM tab inputs
            // are on a separate tab and aren't always in the DOM when
            // the main form submits — so saving the API key field
            // silently nulled every LM option. This is the same failure
            // mode that bit Grok (documented at save_grok_settings line
            // ~4287 in post_type_dynamic_post.php) and was fixed there
            // by moving Grok to an AJAX-only save endpoint. LM already
            // has its own AJAX save handler (save_linkmaster_settings,
            // wp_ajax_dp_save_linkmaster_settings) so the
            // register_setting() lines were pure landmines. They are
            // not needed for get_option() reads or AJAX writes.
            // -- removed register_setting lines for:
            //    dp_linkmaster_enabled
            //    dp_linkmaster_max_per_post
            //    dp_linkmaster_min_word_count
            //    dp_linkmaster_open_new_tab
            //    dp_linkmaster_map

            // === AREAS OF SERVICE PATCH 1 (May 2026): register the 5 AoS options ===
            // Storage layer only. The page-generation engine that reads
            // these ships in Patch AoS 2 — until then these options
            // persist but produce no front-end effect.
            //   dp_aos_enabled       master on/off ('0' or '1')
            //   dp_aos_title_pattern '{keyword} {city}' | '{keyword} in {city}'
            //   dp_aos_post_status   'draft' | 'pending' | 'publish'
            //   dp_aos_cities        array of up to 20 city rows
            //   dp_aos_keywords      array of up to 50 keyword/source-page rows
            //
            // === LANDMINE-FIX-1 (May 2026): register_setting() REMOVED ===
            // Same data-wipe landmine as LM block above. AoS has its
            // own AJAX save handler (save_aos_settings,
            // wp_ajax_dp_save_aos_settings) and is read via get_option()
            // throughout the codebase — neither needs register_setting().
            // -- removed register_setting lines for:
            //    dp_aos_enabled
            //    dp_aos_title_pattern
            //    dp_aos_post_status
            //    dp_aos_cities
            //    dp_aos_keywords
            // === AOS PATCH 2b (May 2026): SEO content templates ===
            // Three text templates that Patch 2c (page generation engine)
            // will use to produce SEO-optimized "[keyword] in [city]"
            // landing pages. Each supports {keyword}, {city}, and
            // {source_title} tokens. dp_aos_meta_desc_template also
            // supports {source_excerpt} (first 100 chars of source body).
            //
            // Sanitize callbacks omitted because the AJAX save handler
            // validates length + sanitize_textarea_field at write time.
            // === LANDMINE-FIX-1 (May 2026): register_setting() REMOVED ===
            // -- removed register_setting lines for:
            //    dp_aos_intro_template
            //    dp_aos_body_h3_template
            //    dp_aos_meta_desc_template
            // === AOS PATCH 2b-grok-toggle (May 2026): per-page Grok customization toggle ===
            // When '1', AoS 2c will call Grok once per generated page to rewrite
            // the intro paragraph using that page's specific keyword + city. When
            // '0' (default), AoS 2c uses simple token substitution on the saved
            // template (same intro across all pages, just with keyword/city
            // swapped). Default OFF — Grok per-page burns one credit per page.
            // === LANDMINE-FIX-1 (May 2026): register_setting REMOVED for dp_aos_grok_perpage ===
            // === AOS PATCH 4 (May 2026): canonical strategy mode ===
            // String. One of: 'to_source' (default) | 'self' | 'noindex'
            //   to_source = AoS page's canonical points to source page
            //               (conservative; consolidates link equity to source)
            //   self      = AoS page's canonical points to itself
            //               (aggressive; aims for AoS page to rank for {keyword} in {city})
            //   noindex   = self-canonical + noindex,follow robots meta
            //               (paid-landing-page or internal-nav use; opts out of organic search)
            // Validated server-side in save_aos_settings — invalid values default to to_source.
            // === LANDMINE-FIX-1 (May 2026): register_setting REMOVED for dp_aos_canonical_mode ===
            // === AOS PATCH 5 (May 2026): menu auto-generation ===
            // dp_aos_menu_enabled — '0' (default) | '1'
            // dp_aos_menu_id      — int (term_id of WP nav menu)
            //                       OR '__create__' (auto-create new menu on first generate)
            //                       OR 0 (none selected — same effect as enabled=0)
            // === LANDMINE-FIX-1 (May 2026): register_setting REMOVED for dp_aos_menu_enabled, dp_aos_menu_id ===
            // === AOS PATCH 5b (May 2026): menu cleanup on delete toggle ===
            // '1' (default) = remove orphan menu items when AoS pages deleted
            // '0' = leave orphan menu items in place; admin cleans manually
            // Only applies when dp_aos_menu_enabled='1'. When integration
            // is off, cleanup never runs regardless of this option.
            // === LANDMINE-FIX-1 (May 2026): register_setting REMOVED for dp_aos_menu_cleanup_on_delete ===
            // === AOS PATCH 6b (May 2026): auto-list children on AoS parent/city pages ===
            // '1' (default) = append a list of child pages on AoS parent + city pages
            // '0' = skip the list (use when theme already renders child pages)
            // === LANDMINE-FIX-1 (May 2026): register_setting REMOVED for dp_aos_autolist_children ===
            // === AOS PATCH 8d (May 2026): outbound authority link injection ===
            // '1' (default) = inject one outbound link to a rotated authority
            //                 domain in the first paragraph of each AoS leaf page.
            // '0' = no outbound link injection.
            // Companion option dp_aos_outbound_rotation_index tracks the round-robin
            // position (auto-managed, not surfaced in UI).
            // === LANDMINE-FIX-1 (May 2026): register_setting REMOVED for dp_aos_outbound_enabled ===
            // === LM-AUTOADD-2 (May 2026): AoS auto-add Linkmaster toggle ===
            // '1' = on save, add enabled AoS keyword rows to Linkmaster map.
            // '0' (default) = no auto-add.
            // === LANDMINE-FIX-1 (May 2026): register_setting REMOVED for dp_aos_autoadd_linkmaster ===

            // === PATCH 19C (May 2026): Contact Page URL for "Talk to a Professional" CTA ===
            // Stores the admin's chosen contact page (contact form, Calendly, phone page,
            // etc.) shown to readers in the "Find Similar Articles" results. Empty value
            // is fine — runtime auto-detects /contact-us/ or /contact/ on the site.
            // Sanitized with esc_url_raw on save (strips invalid URL chars but allows
            // legitimate protocols including https, mailto, tel).
            register_setting('wp_plugin_dynamic_post-group', 'dp_contact_page_url', 'esc_url_raw');

            // === Verify Sources is now transient, not DB-persisted (change #3) ===
            // The verify-sources toggle was registered as a site-level
            // setting in change #2. Final design (change #3) makes it
            // a transient per-generation flag: checkbox always renders
            // unchecked on page load, value submitted as POST with the
            // Generate button, no DB persistence. The 1/mo cap is
            // enforced by a separate verified-counter DB option
            // (grok_ai_count_verified_YYYY_MM), not by the toggle itself.
            // The register_setting line for grok_verify_sources_enabled
            // has been removed. The stale wp_options row from change
            // #2 testing is cleaned up once by a guarded delete_option()
            // inside grok_generate_article().

            add_settings_section('wp_plugin_dynamic_post-section', '', array(&$this, 'settings_section_wp_plugin_dynamic_post'), 'wp_plugin_dynamic_post');
            add_settings_field('wp_plugin_dynamic_post-api_key', 'API Key', array(&$this, 'settings_field_input_text'), 'wp_plugin_dynamic_post', 'wp_plugin_dynamic_post-section', array('field' => 'api_key'));
            add_settings_field('wp_plugin_dynamic_post-terms_of_use', 'Terms of Service', array(&$this, 'settings_field_input_checkbox2'), 'wp_plugin_dynamic_post', 'wp_plugin_dynamic_post-section', array('field' => 'terms_of_use'));
            add_settings_field('wp_plugin_dynamic_post-auto_up', 'Auto Posting Blogs every month', array(&$this, 'settings_field_input_checkbox_aut'), 'wp_plugin_dynamic_post', 'wp_plugin_dynamic_post-section', array('field' => 'auto_up'));
            add_settings_field('wp_plugin_dynamic_post-hide_metadata', 'Show/Hide Meta Data', array(&$this, 'settings_field_input_checkbox1'), 'wp_plugin_dynamic_post', 'wp_plugin_dynamic_post-section', array('field' => 'hide_metadata'));
            add_settings_field('wp_plugin_dynamic_post-canonical_metadata', 'Canonical Option', array(&$this, 'settings_field_input_canonical'), 'wp_plugin_dynamic_post', 'wp_plugin_dynamic_post-section', array('field' => 'canonical_metadata'));
            add_settings_field('wp_plugin_dynamic_post-hide_images', 'Show/Hide Thumbnail Image of Pages', array(&$this, 'settings_field_input_checkbox'), 'wp_plugin_dynamic_post', 'wp_plugin_dynamic_post-section', array('field' => 'hide_images'));
            add_settings_field('wp_plugin_dynamic_post-featured', 'Image Content — Nested Right', array(&$this, 'settings_field_input_checkbox_f'), 'wp_plugin_dynamic_post', 'wp_plugin_dynamic_post-section', array('field' => 'feat_ured'));
            add_settings_field('wp_plugin_dynamic_single-featured', 'Featured — Top Center / Thumbnail / Accent', array(&$this, 'settings_field_input_checkbox_single'), 'wp_plugin_dynamic_post', 'wp_plugin_dynamic_post-section', array('field' => 'feat_ured2'));
            add_settings_field('wp_plugin_dynamic_post-content_css', 'Custom CSS', array(&$this, 'settings_field_input_textarea'), 'wp_plugin_dynamic_post', 'wp_plugin_dynamic_post-section', array('field' => 'content_css'));
            // === v10.0 ENTERPRISE: Compliance Mode master toggle (INC 1b) ===
            add_settings_field('wp_plugin_dynamic_post-compliance_mode', 'Compliance Mode (Enterprise)', array(&$this, 'settings_field_input_compliance_mode'), 'wp_plugin_dynamic_post', 'wp_plugin_dynamic_post-section', array('field' => 'dp_compliance_mode_enabled'));
            // === v10.0 ENTERPRISE: Compliance Mode regime + scope (INC 1d, inert) ===
            add_settings_field('wp_plugin_dynamic_post-compliance_regime', 'Compliance Regime &amp; Scope', array(&$this, 'settings_field_input_compliance_regime'), 'wp_plugin_dynamic_post', 'wp_plugin_dynamic_post-section', array('field' => 'dp_compliance_default_regime'));
            add_settings_field('wp_plugin_dynamic_post-compliance_nudge', 'Compliance Email Digest', array(&$this, 'settings_field_input_compliance_nudge'), 'wp_plugin_dynamic_post', 'wp_plugin_dynamic_post-section', array('field' => 'dp_compliance_nudge_enabled'));
            add_settings_field('wp_plugin_dynamic_post-compliance_disclaimer', 'Secondary Disclaimer', array(&$this, 'settings_field_input_compliance_disclaimer'), 'wp_plugin_dynamic_post', 'wp_plugin_dynamic_post-section', array('field' => 'dp_compliance_secondary_disclaimer'));
            // === PATCH 19C (May 2026): "Talk to a Professional" Contact Page URL field ===
            add_settings_field('wp_plugin_dynamic_post-dp_contact_page_url', 'Contact Page URL', array(&$this, 'settings_field_input_contact_url'), 'wp_plugin_dynamic_post', 'wp_plugin_dynamic_post-section', array('field' => 'dp_contact_page_url'));
            // === NEW: Register the JSON-LD toggle (v8.1.2) ===
            register_setting('wp_plugin_dynamic_post-group', 'dynamic_post_enable_json_ld' , 'absint');
            register_setting('wp_plugin_dynamic_post-group', 'dp_cwv_helpers' , 'absint');
            register_setting('wp_plugin_dynamic_post-group', 'dp_indexnow_enabled' , 'absint');
            register_setting('wp_plugin_dynamic_post-group', 'dp_peer_review_enabled' , 'absint');
            register_setting('wp_plugin_dynamic_post-group', 'dp_white_papers_enabled', 'absint');
            register_setting('wp_plugin_dynamic_post-group', 'dp_peer_seal_metal', 'sanitize_text_field');  // v9.13: gold|silver lock
            register_setting('wp_plugin_dynamic_post-group', 'dp_peer_seal_accent', 'sanitize_hex_color'); // v9.13: accent color (#hex) or '' = use metal
            register_setting('wp_plugin_dynamic_post-group', 'dp_peer_seal_font', 'sanitize_text_field');   // v9.13: inherit|default
        }        

		public function settings_section_wp_plugin_dynamic_post()
		{
			echo '<kbd class="pluging-type api-key-msg">Loading...</kbd>';
		}

		public function settings_field_input_text($args)
		{
			$field = $args['field'];   
			$value = ( get_option($field) ) ? get_option($field) : '79C6DA03-9130-4649-8448-15B4AB2CC7DF';
			echo sprintf('<input type="text" class="form-control" placeholder="/* Enter Your Paid/Free API Key Here */" name="%s" id="%s" value="%s" />', esc_attr($field), esc_attr($field), esc_attr($value));
		}

		// === PATCH 19C (May 2026): Contact Page URL field renderer ===
		// Renders a URL input for the "Talk to a Professional" destination.
		// Uses esc_attr() on stored value to prevent attribute injection.
		// Empty value is fine — runtime auto-detects /contact-us/ or /contact/.
		// Type="url" gives the browser a free format hint (no enforcement on
		// server side; that's what esc_url_raw on save is for).
		public function settings_field_input_contact_url($args)
		{
			$field = $args['field'];
			$value = get_option($field, '');
			echo sprintf(
				'<input type="url" class="form-control" placeholder="https://yoursite.com/contact-us/  (leave blank to auto-detect)" name="%s" id="%s" value="%s" style="width:100%%;max-width:520px;" />'
				. '<p class="description" style="margin-top:6px;">Where readers go when they click <strong>Talk to a Professional</strong> at the bottom of an article (after using <em>Find Similar Articles</em>). '
				. 'Examples: your Contact form, a Calendly link, or a phone-number page. '
				. 'Leave blank to auto-detect <code>/contact-us/</code> or <code>/contact/</code> on your site.</p>',
				esc_attr($field),
				esc_attr($field),
				esc_attr($value)
			);
		}

		// === LIKESHARE (June 2026): sanitize callbacks ===
		public function sanitize_likeshare_enabled($value) {
			return ($value == 1 || $value === '1') ? '1' : '0';
		}
		public function sanitize_likeshare_scope($value) {
			return ($value === 'all') ? 'all' : 'dc';
		}

		// === v9.13: array-aware sanitizer for the RSS option arrays ===
		// Each RSS option is an array keyed by feed slot. WordPress passes the
		// whole array to the sanitize callback, so a scalar sanitizer would
		// collapse it. This walks the array and sanitizes each element as text
		// (sanitize_text_field is safe for the slot values: integers, 'weekly'/
		// 'monthly', category names). Non-array input becomes an empty array so
		// we never store garbage. Existing pre_update_option_* filters run after
		// this on the already-clean array and are unaffected.
		public function sanitize_rss_array($value) {
			if (!is_array($value)) { return array(); }
			$out = array();
			foreach ($value as $k => $v) {
				if (is_array($v)) {
					$out[$k] = array_map('sanitize_text_field', $v);
				} else {
					$out[$k] = sanitize_text_field($v);
				}
			}
			return $out;
		}

		// === TOS-LOCK (June 2026): one-way latch for Terms of Service ===
		// Authoritative enforcement that ToS acceptance can never be reversed.
		// Runs on every save of the terms_of_use option (via register_setting's
		// sanitize_callback). If the option is ALREADY accepted (== 1), the
		// saved value is forced to stay 1 regardless of what was submitted — so
		// unchecking the box, or a crafted POST that omits/zeros it, cannot
		// downgrade an accepted agreement. On a fresh install (option absent),
		// the submitted value passes through normally, allowing the first Yes.
		// Pure value-coercion: never deletes the option, never blocks other
		// settings, so plugin deactivate/reactivate is unaffected.
		public function sanitize_terms_of_use($value) {
			$existing = get_option('terms_of_use');
			if ($existing == 1) {
				return 1; // already accepted -> latched on, ignore any downgrade
			}
			// Not yet accepted: accept the submitted value (1 if checked, else empty).
			return ($value == 1) ? 1 : '';
		}

		public function settings_field_input_checkbox2($args){
			$field = $args['field'];   
			$checked = get_option( 'terms_of_use' ) ? 'checked="checked"' : '';
			// === TOS-LOCK (June 2026) ===
			// Terms of Service acceptance is a one-way latch: once accepted
			// (terms_of_use == 1) it can never be turned back off. Here in the
			// UI we DISABLE the checkbox so it can't be unchecked, and add a
			// hidden field carrying "1" so the accepted value still submits
			// (a disabled checkbox submits nothing). The authoritative
			// enforcement is the sanitize callback on register_setting, which
			// refuses any 1 -> 0 downgrade even if the UI is bypassed. This is
			// purely additive: it never removes the option, so deactivating /
			// reactivating the plugin is unaffected (the option persists as-is).
			$tos_locked = ( get_option('terms_of_use') == 1 );
			?>
			<label class="custom-control custom-checkbox <?php echo (get_option('terms_of_use')== 1) ? "rt-fal" : '' ?>">
				<input type="checkbox" id="terms_of_use" name="terms_of_use" class="custom-control-input" value="1" <?php checked( 1, get_option('terms_of_use'), true ); ?> <?php echo $tos_locked ? 'disabled="disabled"' : ''; ?> >
				<span class="custom-control-indicator"></span>
				I have read and accept the <a href="https://www.service2client.com/terms-and-conditions" target="_blank" rel="noopener noreferrer" onclick="event.stopPropagation();">Terms of Service</a>
			</label>
			<?php if ( $tos_locked ) : ?>
				<input type="hidden" name="terms_of_use" value="1" />
				<span style="display:block; margin-top:4px; color:#2e7d32; font-size:12px;">Accepted &mdash; the Terms of Service cannot be un-accepted.</span>
			<?php endif; ?>
			<?php 
		}

		// === v10.0 ENTERPRISE: Compliance Mode master toggle (INC 1b) ===
		// Renders the toggle in Blog Settings. Enterprise sites get a working
		// checkbox bound to dp_compliance_mode_enabled (registered in INC 1a).
		// Lower tiers see it visibly but DISABLED with an upgrade link — same
		// "show gated features, gray them out" convention as Linkmaster / Bulk
		// Import. INERT: nothing reads dp_compliance_mode_enabled yet, so this
		// changes no publishing behavior on any tier.
		public function settings_field_input_compliance_mode($args){
			$field = $args['field'];
			// Tier check via a local Post_Type_Dynamic_Post instance (same guarded
			// pattern used elsewhere in this file). cap >= 1 == allowed (Enterprise).
			$cm_class   = class_exists('Post_Type_Dynamic_Post') ? new Post_Type_Dynamic_Post() : null;
			$cm_allowed = ( $cm_class && method_exists($cm_class, 'dp_get_my_cap') )
				? ( (int) $cm_class->dp_get_my_cap('compliance_mode') >= 1 )
				: false;
			$cm_on = ( get_option('dp_compliance_mode_enabled') == 1 );
			?>
			<label class="custom-control custom-checkbox<?php echo $cm_allowed ? '' : ' dynamic-post-free-gray'; ?>">
				<input type="checkbox" id="dp_compliance_mode_enabled" name="dp_compliance_mode_enabled" class="custom-control-input" value="1" <?php checked(1, get_option('dp_compliance_mode_enabled'), true); ?> <?php echo $cm_allowed ? '' : 'disabled="disabled"'; ?> >
				<span class="custom-control-indicator"></span>
				<?php if ($cm_allowed): ?>
					<?php echo $cm_on
						? "<span class='cus-sp toggle_dp_compliance_mode'>ON — Compliance Mode is active. Articles show a per-article review checklist, and Financial Advisory articles require a registered principal's sign-off before they can publish.</span>"
						: "<span class='cus-sp toggle_dp_compliance_mode'>OFF — Compliance Mode apparatus hidden.</span>"; ?>
				<?php else: ?>
					<span class='cus-sp toggle_dp_compliance_mode'>Enterprise feature — adds a per-article compliance review workflow for regulated firms.</span>
				<?php endif; ?>
			</label>
			<?php if (!$cm_allowed): ?>
				<a href="https://shop.service2client.com/subscribe-now/all/dynamic-content/wordpress-content-seo-plugin-m.html" class="button button-warning" target="_blank" rel="noopener noreferrer" style="margin-top:10px; color:#fff !important;"><i class="fas fa-arrow-up" style="font-family:'Font Awesome 6 Free' !important; font-weight:900 !important;"></i> Upgrade to Enterprise to unlock Compliance Mode</a>
			<?php endif; ?>
			<?php
		}

		// === v10.0 ENTERPRISE: Compliance digest email (INC 5c) ===
		public function settings_field_input_compliance_nudge($args){
			$cm_class   = class_exists('Post_Type_Dynamic_Post') ? new Post_Type_Dynamic_Post() : null;
			$cm_allowed = ( $cm_class && method_exists($cm_class, 'dp_get_my_cap') )
				? ( (int) $cm_class->dp_get_my_cap('compliance_mode') >= 1 )
				: false;
			$enabled = (int) get_option('dp_compliance_nudge_enabled', 0);
			$email   = (string) get_option('dp_compliance_nudge_email', '');
			if ($email === '') { $email = get_option('admin_email'); }
			if (!$cm_allowed): ?>
				<p class="dynamic-post-free-gray">Enterprise feature &mdash; emails a daily digest of compliance items needing attention.</p>
				<a href="https://shop.service2client.com/subscribe-now/all/dynamic-content/wordpress-content-seo-plugin-m.html" class="button button-warning" target="_blank" rel="noopener noreferrer" style="margin-top:10px; color:#fff !important;"><i class="fas fa-arrow-up" style="font-family:'Font Awesome 6 Free' !important; font-weight:900 !important;"></i> Upgrade to Enterprise</a>
				<?php return;
			endif; ?>
			<label class="custom-control custom-checkbox">
				<input type="checkbox" id="dp_compliance_nudge_enabled" name="dp_compliance_nudge_enabled" class="custom-control-input" value="1" <?php checked(1, $enabled, true); ?> >
				<span class="custom-control-indicator"></span>
				<span class="cus-sp">Email a daily digest of items needing attention (awaiting principal approval, expiring credentials). Only sends when there is something to report.</span>
			</label>
			<p style="margin-top:8px;">
				<label for="dp_compliance_nudge_email"><strong>Send to</strong></label><br>
				<input type="email" id="dp_compliance_nudge_email" name="dp_compliance_nudge_email" value="<?php echo esc_attr($email); ?>" class="regular-text" placeholder="<?php echo esc_attr(get_option('admin_email')); ?>">
				<span class="description">Defaults to the site admin email if left blank.</span>
			</p>
			<?php if (isset($_GET['dp_nudge_test'])): ?>
				<p style="color:#46732e; font-weight:600;">Test digest sent to <?php echo esc_html($email); ?>.</p>
			<?php endif;
			$test_url = wp_nonce_url(admin_url('admin-post.php?action=dp_compliance_test_digest'), 'dp_compliance_test_digest'); ?>
			<p><a href="<?php echo esc_url($test_url); ?>" class="button">Send test digest now</a> <span class="description">Uses the saved address &mdash; save changes first.</span></p>
			<?php
		}
		// === v10.0 ENTERPRISE: firm secondary disclaimer ===
		public function settings_field_input_compliance_disclaimer($args){
			$cm_class   = class_exists('Post_Type_Dynamic_Post') ? new Post_Type_Dynamic_Post() : null;
			$cm_allowed = ( $cm_class && method_exists($cm_class, 'dp_get_my_cap') )
				? ( (int) $cm_class->dp_get_my_cap('compliance_mode') >= 1 )
				: false;
			$default = ( $cm_class && method_exists($cm_class, 'dp_compliance_default_secondary_disclaimer') )
				? $cm_class->dp_compliance_default_secondary_disclaimer() : '';
			$val = (string) get_option('dp_compliance_secondary_disclaimer', $default);
			if (!$cm_allowed): ?>
				<p class="dynamic-post-free-gray">Enterprise feature &mdash; a short firm disclosure shown on compliance-approved articles.</p>
				<a href="https://shop.service2client.com/subscribe-now/all/dynamic-content/wordpress-content-seo-plugin-m.html" class="button button-warning" target="_blank" rel="noopener noreferrer" style="margin-top:10px; color:#fff !important;"><i class="fas fa-arrow-up" style="font-family:'Font Awesome 6 Free' !important; font-weight:900 !important;"></i> Upgrade to Enterprise</a>
				<?php return;
			endif; ?>
			<textarea name="dp_compliance_secondary_disclaimer" rows="4" class="large-text"><?php echo esc_textarea($val); ?></textarea>
			<p class="description">Plain text. Shown above the trust marks on compliance-approved articles that do <strong>not</strong> already carry the Service2Client disclaimer. Leave blank to show none.</p>
			<?php
		}
		// === v10.0 ENTERPRISE: Compliance Mode regime + scope (INC 1d) ===
		// Whitelist sanitizers (enum), and a render method for the two config
		// selects. INERT: dp_compliance_default_regime / dp_compliance_scope_mode
		// are stored only; nothing reads them yet, so no publishing behavior
		// changes. Controls render on Enterprise only (cap >= 1).
		public function sanitize_compliance_regime($value){
			$allowed = array('general','accounting','financial','legal','medical');
			$value = is_string($value) ? strtolower(trim($value)) : '';
			return in_array($value, $allowed, true) ? $value : 'general';
		}
		public function sanitize_compliance_scope_mode($value){
			return ($value === 'mixed') ? 'mixed' : 'all';
		}
		public function settings_field_input_compliance_regime($args){
			$field = $args['field'];
			$cm_class   = class_exists('Post_Type_Dynamic_Post') ? new Post_Type_Dynamic_Post() : null;
			$cm_allowed = ( $cm_class && method_exists($cm_class, 'dp_get_my_cap') )
				? ( (int) $cm_class->dp_get_my_cap('compliance_mode') >= 1 )
				: false;
			// Enterprise-only. On lower tiers nothing renders (the field row stays
			// empty), so this never clutters non-Enterprise Blog Settings.
			if ( ! $cm_allowed ) { return; }
			$cm_on   = ( get_option('dp_compliance_mode_enabled') == 1 );
			$regime  = get_option('dp_compliance_default_regime', 'general');
			$mode    = get_option('dp_compliance_scope_mode', 'all');
			$regimes = array(
				'general'    => 'General',
				'accounting' => 'Accounting',
				'financial'  => 'Financial Advisory',
				'legal'      => 'Legal',
				// 'medical'    => 'Medical', // Medical regime hidden from Blog Settings picker (code retained; not selectable)
			);
			?>
			<?php if ( ! $cm_on ) : ?>
				<p class="description" style="margin-bottom:8px;">These settings take effect once Compliance Mode is switched on above.</p>
			<?php endif; ?>
			<p>
				<label for="dp_compliance_default_regime"><strong>Default compliance regime</strong></label><br>
				<select name="dp_compliance_default_regime" id="dp_compliance_default_regime">
					<?php foreach ( $regimes as $rk => $rlabel ) : ?>
						<option value="<?php echo esc_attr($rk); ?>" <?php selected($regime, $rk); ?>><?php echo esc_html($rlabel); ?></option>
					<?php endforeach; ?>
				</select>
				<span class="description">The regulatory framework articles are reviewed against by default.</span>
			</p>
			<div id="dp_compliance_regime_warn" style="display:none; margin:6px 0 12px; padding:8px 12px; border-left:4px solid #dc3232; background:#fff6f6; color:#a00; font-weight:600;">
				<strong>Important Legal Note:</strong> Impersonating a licensed professional (CPA, attorney, or tax advisor) is illegal in all 50 U.S. states and can result in civil and criminal penalties.
			</div>
			<script>
			(function(){
				var sel = document.getElementById('dp_compliance_default_regime');
				var warn = document.getElementById('dp_compliance_regime_warn');
				if (!sel || !warn) { return; }
				function upd(){ warn.style.display = (sel.value && sel.value !== 'general') ? 'block' : 'none'; }
				sel.addEventListener('change', upd);
				upd();
			})();
			</script>
			<p>
				<label for="dp_compliance_scope_mode"><strong>Scope</strong></label><br>
				<select name="dp_compliance_scope_mode" id="dp_compliance_scope_mode">
					<option value="all" <?php selected($mode, 'all'); ?>>One regime for all articles</option>
					<option value="mixed" <?php selected($mode, 'mixed'); ?>>Mixed &mdash; default regime, with per-article overrides</option>
				</select>
				<span class="description">&ldquo;Mixed&rdquo; lets most articles stay light while a regulated subset gets the full regime.</span>
			</p>
			<details class="dp-compliance-guide" style="margin-top:18px; border:1px solid #dcdcde; border-radius:8px; background:#fff;">
				<style>
				.dp-compliance-guide > summary{ list-style:none; cursor:pointer; padding:12px 16px; font-weight:600; font-size:14px; display:flex; align-items:center; gap:10px; color:#1d2327; }
				.dp-compliance-guide > summary::-webkit-details-marker{ display:none; }
				.dp-compliance-guide > summary::before{ content:"+"; display:inline-flex; align-items:center; justify-content:center; width:20px; height:20px; border:1px solid #c3c4c7; border-radius:4px; font-weight:700; line-height:1; flex:0 0 auto; background:#f6f7f7; }
				.dp-compliance-guide[open] > summary::before{ content:"\2212"; }
				.dp-compliance-guide > summary:hover{ background:#f6f7f7; }
				.dp-compliance-guide .dp-cg-content{ padding:0 16px 14px; }
				.dp-compliance-guide .dp-cg-intro{ padding:8px 0 4px; }
				.dp-compliance-guide .dp-cg-block{ padding:12px 0; border-top:1px solid #f0f0f1; font-size:13px; line-height:1.6; }
				.dp-compliance-guide .dp-cg-block h4{ margin:0 0 4px; font-size:13px; }
				.dp-compliance-guide .dp-cg-block p{ margin:6px 0; }
				.dp-compliance-guide .dp-cg-table{ width:100%; border-collapse:collapse; margin:6px 0 2px; }
				.dp-compliance-guide .dp-cg-table th{ text-align:left; font-size:11px; text-transform:uppercase; letter-spacing:.04em; color:#646970; border-bottom:1px solid #dcdcde; padding:6px 8px; }
				.dp-compliance-guide .dp-cg-table td{ vertical-align:top; font-size:13px; line-height:1.5; border-bottom:1px solid #f0f0f1; padding:7px 8px; }
				.dp-compliance-guide .dp-cg-table td:first-child{ width:56%; }
				.dp-compliance-guide .dp-cg-table tr:last-child td{ border-bottom:0; }
				</style>
				<summary>Compliance References</summary>
				<div class="dp-cg-content">
					<p class="description dp-cg-intro">Short summaries of the standard each regime is commonly associated with, and the Dynamic Post features that support your review workflow. These are general summaries for orientation &mdash; <strong>not legal advice</strong>, and a feature by itself does not establish compliance. Confirm the current requirements and how they apply to your firm with your compliance counsel.</p>
					<div class="dp-cg-block">
						<h4>General &mdash; FTC truth-in-advertising</h4>
						<table class="dp-cg-table"><thead><tr><th>Step on the article (your checklist)</th><th>Maps to</th></tr></thead><tbody>
							<tr><td>Content is accurate and not misleading as of the publication date.</td><td>FTC &mdash; truthful, not misleading</td></tr>
							<tr><td>Claims are supported, sourced, or appropriately qualified.</td><td>FTC &mdash; adequate substantiation (reasonable basis)</td></tr>
							<tr><td>No guarantees of specific outcomes or results.</td><td>FTC &mdash; no deceptive or unwarranted claims</td></tr>
							<tr><td>Tone is professional and appropriate for the audience.</td><td>General editorial standard</td></tr>
							<tr><td>Any required disclaimers are present.</td><td>FTC &mdash; clear &amp; conspicuous material disclosures</td></tr>
							<tr><td>I have added my sources at the bottom of the article.</td><td>Recordkeeping &mdash; sources &amp; support</td></tr>
							<tr><td>I have downloaded the compliance report for this article and understand the retention timeline.</td><td>Recordkeeping &amp; retention</td></tr>
						</tbody></table>
						<p><a href="https://www.ftc.gov" target="_blank" rel="noopener noreferrer">Federal Trade Commission &mdash; ftc.gov</a></p>
					</div>
					<div class="dp-cg-block">
						<h4>Accounting &mdash; AICPA Code of Professional Conduct</h4>
						<table class="dp-cg-table"><thead><tr><th>Step on the article (your checklist)</th><th>Maps to</th></tr></thead><tbody>
							<tr><td>Tax and accounting statements reflect current law as of the publication date.</td><td>IRS current law; AICPA &mdash; not false or misleading</td></tr>
							<tr><td>No specific tax advice is presented as applicable to every reader.</td><td>AICPA &mdash; no false or unjustified expectations</td></tr>
							<tr><td>Figures, rates, and thresholds verified against current IRS/AICPA guidance.</td><td>IRS / AICPA current guidance</td></tr>
							<tr><td>Effective dates and any sunset provisions are noted.</td><td>Accuracy &mdash; not misleading</td></tr>
							<tr><td>&ldquo;Consult your advisor&rdquo; disclaimer present where appropriate.</td><td>Qualifying disclosure</td></tr>
							<tr><td>I have added my sources at the bottom of the article.</td><td>Recordkeeping &mdash; sources &amp; support</td></tr>
							<tr><td>I have downloaded the compliance report for this article and understand the retention timeline.</td><td>Recordkeeping &amp; retention</td></tr>
						</tbody></table>
						<p><a href="https://www.aicpa.org" target="_blank" rel="noopener noreferrer">AICPA &mdash; aicpa.org</a></p>
					</div>
					<div class="dp-cg-block">
						<h4>Financial Advisory &mdash; FINRA Rule 2210</h4>
						<table class="dp-cg-table"><thead><tr><th>Step on the article (your checklist)</th><th>Maps to</th></tr></thead><tbody>
							<tr><td>Fair and balanced: benefits and risks are both presented (FINRA 2210).</td><td>FINRA Rule 2210 &mdash; fair, balanced, not misleading</td></tr>
							<tr><td>No promissory, exaggerated, or otherwise unwarranted claims.</td><td>FINRA Rule 2210 &mdash; prohibited content standards</td></tr>
							<tr><td>No performance projections/predictions unless permitted, with required disclosures.</td><td>FINRA Rule 2210(d)(1)(F) &mdash; projections/predictions</td></tr>
							<tr><td>Any testimonials or endorsements carry required disclosures (SEC 206(4)-1 Marketing Rule).</td><td>SEC Investment Adviser Marketing Rule &mdash; 17 CFR 275.206(4)-1</td></tr>
							<tr><td>Approved by a registered principal BEFORE first use; principal and date recorded.</td><td>FINRA Rule 2210(b)(1) &mdash; principal pre-approval &amp; recordkeeping</td></tr>
							<tr><td>All required disclaimers and disclosures are present.</td><td>FINRA 2210 / SEC Marketing Rule &mdash; required disclosures</td></tr>
							<tr><td>I have added my sources at the bottom of the article.</td><td>FINRA 2210 &mdash; sound basis for claims (substantiation)</td></tr>
							<tr><td>I have downloaded the compliance report for this article and understand the retention timeline.</td><td>Recordkeeping / retention &mdash; firm action</td></tr>
							<tr><td>DRAFT &mdash; VALIDATE WITH COMPLIANCE COUNSEL (FINRA 2210 / SEC Marketing Rule).</td><td>Process step &mdash; validate with your compliance counsel</td></tr>
						</tbody></table>
						<p><a href="https://www.finra.org" target="_blank" rel="noopener noreferrer">FINRA &mdash; finra.org</a></p>
					</div>
					<div class="dp-cg-block">
						<h4>Legal &mdash; ABA Model Rule 7.1</h4>
						<table class="dp-cg-table"><thead><tr><th>Step on the article (your checklist)</th><th>Maps to</th></tr></thead><tbody>
							<tr><td>No statement constitutes legal advice or creates an attorney-client relationship.</td><td>ABA Model Rule 7.1 &mdash; not misleading; disclaimer</td></tr>
							<tr><td>Jurisdiction-specific accuracy noted; &ldquo;consult an attorney&rdquo; disclaimer present.</td><td>ABA 7.1 / applicable state bar rules</td></tr>
							<tr><td>No guarantees of legal outcomes.</td><td>ABA 7.1 &mdash; no unjustified expectations</td></tr>
							<tr><td>Applicable attorney-advertising rules (state bar) considered.</td><td>State bar attorney-advertising rules</td></tr>
							<tr><td>I have added my sources at the bottom of the article.</td><td>Recordkeeping &mdash; sources &amp; support</td></tr>
							<tr><td>I have downloaded the compliance report for this article and understand the retention timeline.</td><td>Recordkeeping &amp; retention</td></tr>
						</tbody></table>
						<p><a href="https://www.americanbar.org" target="_blank" rel="noopener noreferrer">American Bar Association &mdash; americanbar.org</a></p>
					</div>
					
			</details>
			<?php
		}

		public function settings_field_input_checkbox_aut($args){
            $field = $args['field'];  
            ?>
            <label class="custom-control custom-checkbox">
                <input type="checkbox" id="auto_up" name="auto_up" class="custom-control-input" value="1" <?php checked(1, get_option('auto_up', '1'), true); ?> >
                <span class="custom-control-indicator"></span>
                <?php echo (get_option('auto_up', '1') == 1) ? "<span class='cus-sp toggle_auto_up'>Auto Posting is Turned On</span>" : "<span class='cus-sp toggle_auto_up'>Auto Posting is Turned Off</span>"; ?>
            </label>
            <?php
        }

        public function settings_field_input_checkbox($args)
        {
            $field = $args['field'];  
            ?>
            <label class="custom-control custom-checkbox">
                <input type="checkbox" id="hide_images" name="hide_images" class="custom-control-input" value="1" <?php checked(1, get_option('hide_images'), true); ?> >
                <span class="custom-control-indicator"></span>
                <?php echo (get_option( 'hide_images' ) == 1) ? "<span class='cus-sp toggle_hide_images'>ON — Shows the page's featured (thumbnail) image on WordPress Pages.</span>" : "<span class='cus-sp toggle_hide_images'>OFF — Hides the page's featured (thumbnail) image on WordPress Pages.</span>"; ?>
            </label>
            <?php
        }
        public function settings_field_input_checkbox_f($args)
        {
            $field = $args['field'];  
            ?>
            <label class="custom-control custom-checkbox">
                <input type="checkbox" id="feat_ured" name="feat_ured" class="custom-control-input" value="1" <?php checked(1, get_option('feat_ured'), true); ?> >
                <span class="custom-control-indicator"></span>
                <?php echo (get_option( 'feat_ured' ) == 1) ? "<span class='cus-sp toggle_feat_ured'>ON — Guarantees at least one image inside the article body, floated nested-right. (Recommended.)</span>" : "<span class='cus-sp toggle_feat_ured'>OFF — No image is placed in the article body.</span>"; ?>
            </label>
            <?php
        }
        public function settings_field_input_checkbox_single($args)
        {
            $field = $args['field'];  
            ?>
            <label class="custom-control custom-checkbox">
                <input type="checkbox" id="feat_ured2" name="feat_ured2" class="custom-control-input" value="1" <?php checked(1, get_option('feat_ured2'), true); ?> >
                <span class="custom-control-indicator"></span>
                <?php echo (get_option( 'feat_ured2' ) == 1) ? "<span class='cus-sp toggle_feat_ured2'>ON — Sets a real WordPress Featured Image, available to your theme for blog cards, a top-center header, or an accent image. Exact placement is controlled by your theme.</span>" : "<span class='cus-sp toggle_feat_ured2'>OFF — No Featured Image is set.</span>"; ?>
            </label>
            <?php
        }
        public function settings_field_input_checkbox1($args)
        {
            $field = $args['field'];  
            ?>
            <label class="custom-control custom-checkbox">
                <input type="checkbox" id="hide_metadata" name="hide_metadata" class="custom-control-input" value="1" <?php checked(1, get_option('hide_metadata'), true); ?> >
                <span class="custom-control-indicator"></span>
                <?php echo (get_option( 'hide_metadata' ) == 1) ? "<span class='cus-sp toggle_hide_metadata'>Preoptimized Meta keywords & Description.</span>" : "<span class='cus-sp toggle_hide_metadata'>Use this option if you are doing your own SEO on these posts.</span>"; ?>
            </label>
            <?php
        }
        public function settings_field_input_canonical($args)
        {
            $field = $args['field'];  
            ?>
            <label class="custom-control custom-checkbox">
                <input type="checkbox" id="canonical_metadata" name="canonical_metadata" class="custom-control-input" value="1" <?php checked(1, get_option('canonical_metadata'), true); ?> >
                <span class="custom-control-indicator"></span>
                <?php echo (get_option( 'canonical_metadata' ) == 1) ? "<span class='cus-sp toggle_canonical_metadata'>WordPress canonical.</span>" : "<span class='cus-sp toggle_canonical_metadata'>Dynamicontent.net canonical.</span>"; ?>
            </label>
            <?php
        }
        public function settings_field_input_textarea($args)
        {
            $field = $args['field'];
            $value = get_option($field);
            echo sprintf('<textarea class="form-control" placeholder="/* Enter Your Custom CSS Here */" rows="6" cols="120" name="%s" id="%s" />%s</textarea>', esc_attr($field), esc_attr($field), esc_textarea($value));
        }
        public function add_menu()
        {            
            // === MENU-ICON (June 2026): custom crown PNG icon ===
            // Sixth parameter is the menu icon. A custom PNG shipped in the
            // plugin (assets/crown-9fav48.png), referenced via the plugin asset
            // base constant PLUGIN_PATH_DP (the same base used for all CSS/JS
            // assets, defined at plugin load, so it's available when admin_menu
            // fires). Sizing/centering handled by dp_menu_icon_css (admin_head).
            // Previously 'dashicons-megaphone'. For a built-in icon instead, set
            // this to a Dashicon name; catalog:
            // https://developer.wordpress.org/resource/dashicons/
            add_menu_page(__('Dynamic Post', 'dynamic-post'), 'Dynamic Post', 'manage_options', 'dynamic_post', array(&$this, 'plugin_settings_page'), PLUGIN_PATH_DP . 'assets/crown-9fav48.png');
        }
        public function plugin_settings_page()
        {          
            if(!current_user_can('manage_options')) wp_die( esc_html__( 'Sorry, you are not allowed to manage options for this site.', 'default' ) );
            // === SETTINGS-PAGE CIRCUIT BREAKER (July 2026): time this render so a
            // future slow load can route to the light Memory Scan instead of hanging.
            // Records the elapsed ms at shutdown; the redirect gate reads it next load.
            $dp_settings_render_start = microtime( true );
            add_action( 'shutdown', function() use ( $dp_settings_render_start ) {
                $ms = (int) round( ( microtime( true ) - $dp_settings_render_start ) * 1000 );
                update_option( 'dp_settings_last_render_ms', $ms, false );
            }, PHP_INT_MAX );
            include(sprintf("%s/setting_template/settings.php", dirname(__FILE__)));    
        }

        // === TIER-5b (May 2026): Reject malformed API keys at save time ===
        //
        // Format validation runs INSIDE the Settings API save flow as a
        // sanitize callback. If the new value doesn't match UUID format
        // (8-4-4-4-12 hex digits), we add_settings_error and return the
        // previous value (effectively cancelling the save).
        //
        // This complements TIER-5a (grace period):
        //   - TIER-5a kicks in AFTER a bad key is saved (60-day grace)
        //   - TIER-5b prevents the bad save in the first place
        //
        // Together they protect against typos and accidental wipes while
        // still allowing TIER-5a to handle the case where the format is
        // valid but the DC API rejects it (e.g., expired subscription
        // with a real-looking UUID).
        //
        // Intentionally NOT pinging the DC API here:
        //   - Format check is fast (no network call during save)
        //   - Works even when DC API is down
        //   - Live validity is the job of TIER-5a's classifier on next
        //     return_result() call after save
        //
        // Edge cases handled:
        //   - Empty submission → revert to previous valid key or Free default
        //   - No change         → pass through normally
        //   - Invalid format    → revert + add_settings_error
        //   - Valid format      → uppercase + trim + accept
        //   - Fresh install     → revert target is Free default (never leave empty)
        //
        public function validate_api_key($new_value) {
            $new_value = strtoupper(trim((string) $new_value));
            $old_value = (string) get_option('api_key', '');
            $free_key  = '79C6DA03-9130-4649-8448-15B4AB2CC7DF';
            $uuid_regex = '/^[0-9A-F]{8}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{12}$/';

            // Compute revert target: previous key if it's a valid UUID,
            // else Free default. Defends against fresh-install state
            // where old_value is empty.
            $revert_to = preg_match($uuid_regex, $old_value) ? $old_value : $free_key;
            $revert_label = ($revert_to === $free_key && $revert_to !== $old_value)
                ? 'the Free API Key'
                : 'your previous key';

            // Empty submission → revert. Admin probably hit Save with the
            // field already cleared or accidentally selected-all-deleted.
            if ($new_value === '') {
                add_settings_error(
                    'api_key',
                    'api_key_empty',
                    'API Key cannot be empty. Reverted to ' . $revert_label . '.',
                    'error'
                );
                return $revert_to;
            }

            // Format check.
            if (!preg_match($uuid_regex, $new_value)) {
                add_settings_error(
                    'api_key',
                    'api_key_invalid_format',
                    'API Key format is invalid. Keys should look like '
                    . '79C6DA03-9130-4649-8448-15B4AB2CC7DF (8-4-4-4-12 hex digits). '
                    . 'Reverted to ' . $revert_label . '.',
                    'error'
                );
                return $revert_to;
            }

            // Format-valid. Allow through. TIER-5a (60-day grace) handles
            // the case where the format is fine but the DC API rejects it.

            // === LM-TIER-REFRESH FIX (June 2026) ===
            // When the key actually CHANGES (e.g. upgrading Free -> Full), clear
            // the cached API response + cached api-type so the tier re-resolves
            // immediately on the next page load. Without this, the old cached
            // classification persists (up to 5 min) and tier-gated UI — like the
            // Linkmaster row cap / Add Row button — stays stuck on the old tier
            // even though the new key is saved. Mirrors what check_api_type does.
            // Only fires on an actual change, so normal re-saves are untouched.
            if ($new_value !== $old_value) {
                delete_transient('dynamic_post_api_cache_' . md5($new_value));
                delete_transient('dynamic_post_api_cache_' . md5($old_value));
                delete_option('dyc_api_type_cached');
            }

            return $new_value;
        }

        // === NEW: RSS Feed Validation (v7.01) ===
        public function validate_rss_feeds($input) {
            // === DATA-SHAPE FIX (May 2026, item #11) ===
            // WordPress passes the option's value directly to a
            // register_setting() sanitize callback - not wrapped in an array
            // keyed by option name. The previous code did
            // $input['dynamic_post_rss_feeds'] which always evaluated to
            // empty, so the foreach below never iterated and no URL was
            // ever validated. This is what allowed unsafe URLs like
            // http://127.0.0.1/ to be saved without rejection.
            //
            // Defensive handling: if $input arrives as the expected flat
            // array of URLs, use it directly. If it arrives wrapped (older
            // WP versions, or if a future change wraps it), unwrap.
            if (is_array($input) && isset($input['dynamic_post_rss_feeds']) && is_array($input['dynamic_post_rss_feeds'])) {
                // Legacy/wrapped shape (the old code's assumption)
                $rss_feeds = $input['dynamic_post_rss_feeds'];
                $wrapped = true;
            } else if (is_array($input)) {
                // Direct shape (what register_setting actually passes)
                $rss_feeds = $input;
                $wrapped = false;
            } else {
                // Defensive: not an array at all; nothing to validate, but
                // also do not store garbage.
                return array();
            }

            $errors = array();
            // === SSRF VALIDATION (May 2026, item #11) ===
            // The previous version of this validator did wp_remote_get()
            // BEFORE checking the URL was safe - itself an SSRF primitive
            // fireable by every Save click. Now: validate SSRF policy first,
            // strip any URL that fails (it does not get saved), only then
            // do the reachability check on URLs that passed.
            foreach($rss_feeds as $i => $url) {
                if (empty($url)) continue;
                // 1. Basic URL format check (cheap, runs before any network).
                if (!filter_var($url, FILTER_VALIDATE_URL)) {
                    $errors[] = "RSS Feed " . ($i+1) . " is not a valid URL.";
                    $rss_feeds[$i] = ''; // strip from saved value
                    continue;
                }
                // 2. SSRF safety check (no network) - blocks loopback,
                // link-local/cloud-metadata, non-http(s) schemes, non-80/443
                // ports. RFC 1918 private ranges are intentionally allowed
                // so legitimate intranet feeds work.
                $reject_reason = '';
                if (!Post_Type_Dynamic_Post::is_safe_rss_url($url, $reject_reason)) {
                    $errors[] = "RSS Feed " . ($i+1) . " was rejected for security: " . $reject_reason;
                    $rss_feeds[$i] = ''; // strip from saved value
                    continue;
                }
                // 3. Reachability check (network) - safe to run now that
                // the URL has passed SSRF validation. wp_safe_remote_get
                // adds one more layer of WordPress-side protection against
                // loopback/private redirects.
                $response = wp_safe_remote_get($url, array('timeout' => 10));
                if (is_wp_error($response)) {
                    $errors[] = "RSS Feed " . ($i+1) . " could not be reached.";
                    // Reachability failure does NOT strip the URL from saved
                    // value (transient network issue should not nuke the
                    // admin's config). The user sees a warning and can
                    // decide whether to remove it.
                    continue;
                }
                $body = wp_remote_retrieve_body($response);
                if (stripos($body, '<rss') === false && stripos($body, '<feed') === false) {
                    $errors[] = "RSS Feed " . ($i+1) . " does not appear to be a valid RSS or Atom feed.";
                    // Also non-fatal - admin may be saving a not-yet-live feed.
                }
            }
            // === TIER-3e (May 2026): tier-cap enforcement ===
            // Strip RSS feed slots that exceed the customer's tier cap.
            //   Free:       1 feed
            //   Starter:    3 feeds
            //   Pro:        5 feeds
            //   Premium:    8 feeds
            //   Enterprise: unlimited (capped at 20 for safety)
            //
            // Cap is determined by the same DP_CAP_TABLE used by Linkmaster,
            // AoS, and Grok. Excess slots are stripped from saved data with
            // a clear admin error pointing at which slot was dropped.
            //
            // If the customer downgraded tiers, their previously-saved feed
            // URLs in slots beyond the new cap get dropped on this save.
            // This is admin-initiated data deletion (they clicked Save),
            // not silent, so it's an acceptable trade.
            //
            $tier_rss_class = class_exists('Post_Type_Dynamic_Post') ? new Post_Type_Dynamic_Post() : null;
            $tier_rss_cap_raw = ($tier_rss_class && method_exists($tier_rss_class, 'dp_get_my_cap'))
                ? (int) $tier_rss_class->dp_get_my_cap('rss_feeds')
                : 5;
            if ($tier_rss_cap_raw === -1) {
                $tier_rss_effective_cap = 20;   // hard safety ceiling
            } elseif ($tier_rss_cap_raw <= 0) {
                $tier_rss_effective_cap = 0;
            } else {
                $tier_rss_effective_cap = $tier_rss_cap_raw;
            }
            $tier_rss_active_count = 0;
            $tier_rss_stripped     = 0;
            foreach ($rss_feeds as $i => $url) {
                if (empty($url)) { continue; }
                if ($tier_rss_active_count >= $tier_rss_effective_cap) {
                    $errors[] = "RSS Feed " . ($i + 1) . " exceeds your tier cap (" . $tier_rss_effective_cap . " feed" . ($tier_rss_effective_cap === 1 ? '' : 's') . "); cleared.";
                    $rss_feeds[$i] = '';
                    $tier_rss_stripped++;
                    continue;
                }
                $tier_rss_active_count++;
            }

            // === DUPLICATE DETECTION (May 2026, item #11) ===
            // Catch admins pasting the same feed URL into multiple slots,
            // which would double-import every article. Runs AFTER the
            // per-URL validation loop so only surviving (non-stripped)
            // URLs are eligible. Normalization: lowercased host with
            // leading "www." stripped, path with trailing slash trimmed.
            // Case-sensitive on path per HTTP spec. Query strings count
            // as part of identity (different ?cat= values = real
            // different feeds). First-wins: the earliest slot keeps
            // its URL, later duplicates are cleared with a clear error
            // pointing back to the slot they collided with.
            $seen = array(); // normalized URL => slot number that owns it
            foreach ($rss_feeds as $i => $url) {
                if (empty($url)) continue; // already-stripped slot
                // Normalize for comparison only - we don't write the
                // normalized form back to the option.
                $parts = wp_parse_url($url);
                if (!is_array($parts) || empty($parts['host'])) continue;
                $host = strtolower($parts['host']);
                if (strpos($host, 'www.') === 0) {
                    $host = substr($host, 4);
                }
                $path = isset($parts['path']) ? rtrim($parts['path'], '/') : '';
                if ($path === '') $path = '/';
                $query = isset($parts['query']) ? '?' . $parts['query'] : '';
                $normalized = $host . $path . $query;
                if (isset($seen[$normalized])) {
                    $errors[] = "RSS Feed " . ($i + 1) . " is a duplicate of RSS Feed " . ($seen[$normalized] + 1) . "; cleared to prevent double-importing articles.";
                    $rss_feeds[$i] = ''; // strip later duplicate
                    continue;
                }
                $seen[$normalized] = $i;
            }
            if (!empty($errors)) {
                add_settings_error('dynamic_post_rss_feeds', 'rss_validation_error', implode('<br>', $errors), 'error');
            }
            // Return in the same shape we received - direct array or
            // wrapped - so we never accidentally change the option schema.
            if ($wrapped) {
                $input['dynamic_post_rss_feeds'] = $rss_feeds;
                return $input;
            }
            return $rss_feeds;
        }

        /**
         * Toggle-coherence helper (May 2026, item #11).
         *
         * Runs as a pre_update_option filter on dynamic_post_rss_enabled.
         * For each slot whose companion URL is empty in the just-saved
         * dynamic_post_rss_feeds option, force the enabled flag off.
         * Prevents "checkbox ticked but URL blank" admin confusion after
         * validate_rss_feeds() rejects an unsafe URL.
         *
         * Wired in __construct above; this method is intentionally tolerant
         * of unexpected shapes (returns $new untouched if anything looks
         * off) so a future schema change doesn't break the save flow.
         *
         * @param array $new Incoming enabled array about to be written.
         * @param array $old Previous saved value (unused, signature only).
         * @return array Filtered enabled array.
         */
        public function mask_rss_enabled_for_blank_urls($new, $old) {
            if (!is_array($new)) {
                return $new;
            }
            $saved_feeds = get_option('dynamic_post_rss_feeds', array());
            if (!is_array($saved_feeds)) {
                return $new;
            }
            foreach ($new as $i => $val) {
                if (empty($saved_feeds[$i])) {
                    $new[$i] = 0;
                }
            }
            return $new;
        }

        /**
         * === TIER 2 (May 2026): RSS Feeds trial cap for Free API ===
         *
         * Free sites get a 1-feed-at-a-time trial. If admin saves the
         * settings page with multiple RSS feed slots enabled, this filter
         * keeps only the FIRST enabled slot and zeroes the rest. Runs
         * at priority 20 on pre_update_option_dynamic_post_rss_enabled,
         * AFTER mask_rss_enabled_for_blank_urls (priority 10), so by the
         * time we run, blank-URL slots are already masked off.
         *
         * Source of truth check: dyc_api_type option (written by
         * post_type_dynamic_post.php at API validation time as 'free',
         * 'full', or 'invalid'). Avoids circular load dependency that
         * a direct $this->get_api_type() call would introduce here.
         *
         * Full API behavior is preserved: the filter is a no-op when
         * dyc_api_type !== 'free'.
         *
         * @param array $new Incoming enabled array about to be written.
         * @param array $old Previous saved value (unused, signature only).
         * @return array Filtered enabled array.
         */
        public function enforce_rss_free_trial_cap($new, $old) {
            if (!is_array($new)) {
                return $new;
            }
            // Only apply to Free API sites
            $api_type_cached = get_option('dyc_api_type', 'invalid');
            if ($api_type_cached !== 'free') {
                return $new;
            }
            // Keep at most ONE enabled slot. First-wins.
            $first_enabled_found = false;
            foreach ($new as $i => $val) {
                if (!empty($val)) {
                    if ($first_enabled_found) {
                        // Already kept one — zero this excess slot.
                        $new[$i] = 0;
                    } else {
                        // First enabled slot — keep it.
                        $first_enabled_found = true;
                    }
                }
            }
            return $new;
        }

        /**
         * === TIER 2 (May 2026): RSS Feeds trial limit cap for Free API ===
         *
         * Clamps every slot's "Max articles to post" value to 1 on Free.
         * The frontend already renders a disabled dropdown showing "1"
         * (Change 13B in settings_-_setting_template.php), with a hidden
         * input that submits "1" regardless of slot — but this backend
         * filter is the source of truth. Anyone editing the option via
         * WP-CLI, REST API, direct DB, or a future code path that doesn't
         * go through the admin UI still gets clamped to 1.
         *
         * Full API behavior is preserved: the filter is a no-op when
         * dyc_api_type !== 'free'. Full users keep their full 1-10 range.
         *
         * @param array $new Incoming limit array about to be written.
         * @param array $old Previous saved value (unused, signature only).
         * @return array Filtered limit array.
         */
        public function enforce_rss_free_trial_limit_cap($new, $old) {
            if (!is_array($new)) {
                return $new;
            }
            // Only apply to Free API sites
            $api_type_cached = get_option('dyc_api_type', 'invalid');
            if ($api_type_cached !== 'free') {
                return $new;
            }
            foreach ($new as $i => $val) {
                $val_int = (int) $val;
                if ($val_int > 1) {
                    $new[$i] = 1;
                } elseif ($val_int < 1) {
                    // Don't write 0 or negative — leave alone if blank
                    // (validate_rss_feeds may legitimately mark a slot
                    // unused). Otherwise enforce minimum 1.
                    if ($val_int === 0) {
                        $new[$i] = 0; // preserve blank/unused
                    } else {
                        $new[$i] = 1; // any other negative → 1
                    }
                }
                // val_int === 1 is fine, no change
            }
            return $new;
        }

    }   // ← Closes the class WP_Plugin_Dynamic_Post_Settings
}   // ← Closes the if(!class_exists('WP_Plugin_Dynamic_Post_Settings')) block
/********************* Shortcodes v6.00 (full-name display + internal alias) *********************/
// === ALIAS MAP MOVED LOCAL (May 2026) ===
// The previous $api_cat_map = array(...) at file scope was unreachable from
// the two shortcode functions below: settings.php is loaded via require_once
// from inside WP_Plugin_Dynamic_Post::__construct(), so the assignment
// executes in function scope, not global scope. Each shortcode's
// `global $api_cat_map` therefore returned NULL on the front end and
// aliases like cat="tax" silently fell through to literal strings,
// missing the actual category slug "tax-and-financial-news". Each
// function now declares its own local map to remove the global
// dependency entirely. Same shape as the dynamic-post_videos fix.
function create_dynamic_post_shortcode($atts)
{
    $alias_to_full = array(
        'tax'    => 'Tax and Financial News',
        'bus'    => 'General Business News',
        'stock'  => 'Stock Market News',
        'fin'    => 'Financial Planning',
        'tip'    => 'Tip of the Month',
        'tech'   => "What's New in Technology",
        'guest'  => 'Guest Post of the Month',
        'lib'    => 'Life Events Library',
        'cong'   => 'Congress at Work',
        'guesta' => 'Guest Article of the Month',
        'guestw' => 'Guest Writer of the Month',
        'advert' => 'Advertisement',
        'acct'   => 'Accounting News',
        'yetp'   => 'Year End Tax Planning',
    );
    $class = new Post_Type_Dynamic_Post;                              
    $json = $class->return_result();
    // === MULTI-CAT + LIMIT + RSS (May 2026) ===
    // cat= accepts a single value (cat="tax") or comma-separated list
    // (cat="fin,stock,bus"). For a single value, behavior is unchanged
    // including the per-item-#7 cache-miss fallback. For multiple values,
    // we run a UNION query (any-of), group results by month with section
    // headers, and respect a `limit` attribute that caps total output.
    // Multi-cat does NOT trigger the cache-miss fallback - cats with
    // nothing in the WP DB are silently skipped (per design decision).
    //
    // rss= attribute (item #13): sugar that translates a source name like
    // "bloomberg" into the WP category created by the RSS importer
    // (Bloomberg, etc.) and merges it into cats_full. Empty rss= reads
    // all configured RSS feeds and resolves their source names. rss= can
    // be combined with cat= in the same shortcode for mixed DC/RSS feeds.
    $get_shortcode_atts = shortcode_atts(array(
        'cat'   => '',
        'rss'   => '',
        'limit' => 10,
    ), $atts);
    $cat_input = trim($get_shortcode_atts['cat']);
    $rss_input = $get_shortcode_atts['rss'];
    $rss_supplied = isset($atts['rss']);  // distinguish "not supplied" from "supplied empty"
    $limit     = max(1, (int) $get_shortcode_atts['limit']);

    // Parse comma list, trim, drop empties, dedupe (case-insensitive).
    $cat_parts_raw = array_map('trim', explode(',', $cat_input));
    $cat_parts_raw = array_filter($cat_parts_raw, function($v){ return $v !== ''; });
    $seen = array();
    $cat_parts = array();
    foreach ($cat_parts_raw as $c) {
        $key = strtolower($c);
        if (!isset($seen[$key])) {
            $seen[$key] = true;
            $cat_parts[] = $c;
        }
    }

    // Translate each cat (alias or full name) into its full WP category
    // name. Preserve order as listed in the shortcode - this is what
    // "within a month, ordered as listed" hinges on.
    $cats_full = array();
    foreach ($cat_parts as $c) {
        $cats_full[] = isset($alias_to_full[strtolower($c)]) ? $alias_to_full[strtolower($c)] : $c;
    }

    // === rss= ATTRIBUTE (May 2026, item #13; fixed May 15) ===
    // Translate RSS source names into the actual categories the RSS
    // importer creates at process_rss_feeds() line ~1660:
    //
    //   $cat_name = ucwords(str_replace(['www.','.com','.net'], '', $host));
    //
    // For host "feeds.bloomberg.com" the importer creates category
    // "Feeds.bloomberg" with slug "feeds-bloomberg" - period preserved,
    // TLD stripped, only word-starts capitalized.
    //
    // Original Patch 2 used a different transform (preg_replace-strip
    // non-alphanumerics) that produced "Feedsbloombergcom" - which did
    // not match the actual category. This fix uses substring matching
    // on the category SLUG, so user can type the natural source name
    // and we find the category regardless of subdomain/TLD shape:
    //
    //   rss="bloomberg" → finds slug "feeds-bloomberg" via substring
    //   rss="" (empty) → derives from saved RSS URLs using real transform
    //
    // - rss attribute not supplied at all → no RSS handling.
    if ($rss_supplied) {
        $rss_category_names = array();
        if (trim($rss_input) !== '') {
            // Explicit list supplied. For each name, do a slug substring
            // match against existing categories to find what the user
            // probably meant.
            foreach (explode(',', $rss_input) as $part) {
                $needle = strtolower(trim($part));
                if ($needle === '') continue;
                // Strip leading www. just in case admin pasted a domain.
                $needle = preg_replace('/^www\./', '', $needle);
                // Substring match against category slugs.
                $matched_terms = get_terms(array(
                    'taxonomy'   => 'category',
                    'hide_empty' => false,
                    'name__like' => $needle,  // matches display name; cheap pre-filter
                ));
                if (is_array($matched_terms) && !empty($matched_terms)) {
                    foreach ($matched_terms as $term) {
                        // Confirm by slug too - name__like matches name not
                        // slug, but we trust the slug as the canonical
                        // identifier.
                        if (stripos($term->slug, $needle) !== false ||
                            stripos($term->name, $needle) !== false) {
                            $rss_category_names[] = $term->name;
                        }
                    }
                }
            }
        } else {
            // Empty rss= means "all configured RSS feeds." Derive category
            // names from the option using the REAL transform from
            // process_rss_feeds() line ~1660.
            $saved_feeds = get_option('dynamic_post_rss_feeds', array());
            if (is_array($saved_feeds)) {
                foreach ($saved_feeds as $url) {
                    if (empty($url)) continue;
                    $host = parse_url($url, PHP_URL_HOST);
                    if (!$host) continue;
                    // Same transform the importer uses.
                    $cat_name = ucwords(str_replace(array('www.', '.com', '.net'), '', $host));
                    if ($cat_name !== '') {
                        $rss_category_names[] = $cat_name;
                    }
                }
            }
        }
        // Merge into cats_full with case-insensitive dedupe.
        $existing_keys = array();
        foreach ($cats_full as $existing) {
            $existing_keys[strtolower($existing)] = true;
        }
        foreach ($rss_category_names as $src) {
            $key = strtolower($src);
            if (!isset($existing_keys[$key])) {
                $existing_keys[$key] = true;
                $cats_full[] = $src;
            }
        }
    }

    // -------------------------------------------------------------------
    // SINGLE-CAT PATH (existing behavior preserved end-to-end).
    // -------------------------------------------------------------------
    if (count($cats_full) <= 1) {
        $cat = isset($cats_full[0]) ? $cats_full[0] : '';
        // Start-date check
        $start_date = null;
        if (isset($json->articlelistnewarray)) {
            foreach ($json->articlelistnewarray as $key => $dyc) {
                if (strtolower($key) === strtolower($cat)) {
                    $start_date = $dyc[0]->catstartdate ?? null;
                    break;
                }
            }
        }
        if ($start_date) {
            try {
                $current_month = date('Y-m-01');
                $start_dt = new DateTime($start_date);
                $req_dt   = new DateTime($current_month);
                if ($req_dt < $start_dt) {
                    return '<div class="alert alert-warning">Article is before your start date; change the month and year</div>';
                }
            } catch (Exception $e) {}
        }
        $args = array(
            'post_type'      => 'post',
            'post_status'    => 'publish',
            'posts_per_page' => $limit,
            'orderby'        => 'date',
            'order'          => 'DESC'
        );
        if ($cat) $args['category_name'] = $cat;
        $posts = get_posts($args);

        // === ITEM #7 CACHE-MISS FALLBACK (single-cat only, Full API only) ===
        if (empty($posts) && $cat && method_exists($class, 'fetch_and_cache_article')) {
            $full_to_alias = array_flip($alias_to_full);
            $cat_short = isset($full_to_alias[$cat]) ? $full_to_alias[$cat] : strtolower($cat_input);
            $fetched = $class->fetch_and_cache_article(
                $cat_short,
                strtolower(date('M')),
                date('Y')
            );
            if ($fetched > 0) {
                $posts = get_posts($args);
                $json = $class->return_result();
            }
        }

        $output = '';
        if ($posts && ($json->message == 'Valid Licensed API Key; Articles found' || $json->message == 'Free API Key Articles'))
        {
            foreach ($posts as $post)
            {
                $text = wp_trim_words( strip_shortcodes( $post->post_content ), 55 );
                $read_full_article = '<p class="link-more"><a href="'.get_permalink( $post->ID ).'" class="more-link">Read Full Article</a></p>';
                $output .= '<article class="post-'.$post->ID.'">
                                <div class="entry-meta"><time class="entry-date"><a href="'.get_permalink( $post->ID ).'">'.get_the_time('F j, Y', $post->ID).'</a></time></div>
                                <h3 class="dynamic-post-title"><a href="'.get_permalink( $post->ID ).'">'.$post->post_title.'</a></h3>
                                <div class="post-thumbnail"><a href="'.get_permalink( $post->ID ).'">'.get_the_post_thumbnail( $post->ID ).'</a></div>
                                <div class="entry-content">'.$text.'<br/>'.$read_full_article.'</div><hr>
                            </article>';
            }
        }
        else
        {
            $output .= '<div class="alert alert-danger"><strong>Sorry !</strong> No articles found.</div>';
        }
        return $output;
    }

    // -------------------------------------------------------------------
    // MULTI-CAT PATH (May 2026). Union OR; group by month desc; within
    // each month order matches the shortcode's cat= sequence; total
    // output capped at `limit`. Skip empty cats silently (no cache-miss
    // fallback in multi-cat per design).
    // -------------------------------------------------------------------
    // Collect posts per category. We need them keyed so we can order
    // within-month by category-as-listed in the shortcode.
    $posts_by_cat = array();
    foreach ($cats_full as $cat) {
        $args = array(
            'post_type'      => 'post',
            'post_status'    => 'publish',
            'posts_per_page' => -1, // gather all; we'll trim after grouping
            'orderby'        => 'date',
            'order'          => 'DESC',
            'category_name'  => $cat,
        );
        $posts_by_cat[$cat] = get_posts($args);
    }

    // Bucket by Y-m. Preserve cat-listed order within each month.
    // Structure: $by_month['2026-05'][$cat][] = $post
    //
    // === DEDUPE (May 2026) ===
    // If an article is tagged with more than one of the requested cats
    // (e.g. admin manually added a second DC category, or an SEO/nav
    // reason), bucket it under the FIRST cat (in shortcode-listed
    // order) that owns it. Subsequent iterations skip it. Without this,
    // [dynamic-post cat="tax,fin"] would render a dual-tagged article
    // twice. Normal DC import assigns one cat per article so this is a
    // defensive measure for edge cases.
    $seen_post_ids = array();
    $by_month = array();
    foreach ($cats_full as $cat) {
        if (empty($posts_by_cat[$cat])) continue;
        foreach ($posts_by_cat[$cat] as $post) {
            if (isset($seen_post_ids[$post->ID])) continue;
            $seen_post_ids[$post->ID] = true;
            $ym = mysql2date('Y-m', $post->post_date);
            if (!isset($by_month[$ym])) {
                $by_month[$ym] = array();
            }
            if (!isset($by_month[$ym][$cat])) {
                $by_month[$ym][$cat] = array();
            }
            $by_month[$ym][$cat][] = $post;
        }
    }

    // Sort months newest-first.
    krsort($by_month);

    // Render with total-output limit. Walk months newest first; within a
    // month walk cats in the shortcode-listed order; emit articles until
    // we hit $limit.
    $output = '';
    $emitted = 0;
    foreach ($by_month as $ym => $cats_in_month) {
        if ($emitted >= $limit) break;
        // Build this month's article block before deciding whether to
        // print the header; this way we don't emit a header followed by
        // zero articles if the per-iteration limit logic lands awkwardly.
        $month_html = '';
        foreach ($cats_full as $cat) {
            if ($emitted >= $limit) break;
            if (empty($cats_in_month[$cat])) continue;
            foreach ($cats_in_month[$cat] as $post) {
                if ($emitted >= $limit) break;
                $text = wp_trim_words( strip_shortcodes( $post->post_content ), 55 );
                $read_full_article = '<p class="link-more"><a href="'.get_permalink( $post->ID ).'" class="more-link">Read Full Article</a></p>';
                $month_html .= '<article class="post-'.$post->ID.'">
                                    <div class="entry-meta"><time class="entry-date"><a href="'.get_permalink( $post->ID ).'">'.get_the_time('F j, Y', $post->ID).'</a></time></div>
                                    <h3 class="dynamic-post-title"><a href="'.get_permalink( $post->ID ).'">'.$post->post_title.'</a></h3>
                                    <div class="post-thumbnail"><a href="'.get_permalink( $post->ID ).'">'.get_the_post_thumbnail( $post->ID ).'</a></div>
                                    <div class="entry-content">'.$text.'<br/>'.$read_full_article.'</div><hr>
                                </article>';
                $emitted++;
            }
        }
        if ($month_html !== '') {
            // Month header: e.g. "May 2026"
            $header_label = date('F Y', strtotime($ym . '-01'));
            $output .= '<div class="dp-month-header">' . esc_html($header_label) . '</div>' . $month_html;
        }
    }

    if ($output === '') {
        $output = '<div class="alert alert-danger"><strong>Sorry !</strong> No articles found.</div>';
    }
    return $output;
}
add_shortcode('dynamic-post', 'create_dynamic_post_shortcode');
function create_dynamic_post_shortcode_archive($atts_archive)
{
    $alias_to_full = array(
        'tax'    => 'Tax and Financial News',
        'bus'    => 'General Business News',
        'stock'  => 'Stock Market News',
        'fin'    => 'Financial Planning',
        'tip'    => 'Tip of the Month',
        'tech'   => "What's New in Technology",
        'guest'  => 'Guest Post of the Month',
        'lib'    => 'Life Events Library',
        'cong'   => 'Congress at Work',
        'guesta' => 'Guest Article of the Month',
        'guestw' => 'Guest Writer of the Month',
        'advert' => 'Advertisement',
        'acct'   => 'Accounting News',
        'yetp'   => 'Year End Tax Planning',
    );
    $class = new Post_Type_Dynamic_Post;                              
    $json = $class->return_result();
    $atts = shortcode_atts(array(
        'cat'   => '',
        'month' => date('M'),
        'year'  => date('Y')
    ), $atts_archive);
    if (!is_numeric($atts['month'])) {
        $month_parse = date_parse($atts['month']);
        $atts['month'] = $month_parse['month'];
    }
    $cat_input = trim($atts['cat']);
    $cat = isset($alias_to_full[strtolower($cat_input)]) ? $alias_to_full[strtolower($cat_input)] : $cat_input;
    // Start-date check
    $start_date = null;
    if (isset($json->articlelistnewarray)) {
        foreach ($json->articlelistnewarray as $key => $dyc) {
            if (strtolower($key) === strtolower($cat)) {
                $start_date = $dyc[0]->catstartdate ?? null;
                break;
            }
        }
    }
    if ($start_date) {
        try {
            $requested = new DateTime($atts['year'] . '-' . str_pad($atts['month'], 2, '0', STR_PAD_LEFT) . '-01');
            $start_dt  = new DateTime($start_date);
            if ($requested < $start_dt) {
                return '<div class="alert alert-warning">Article is before your start date; change the month and year</div>';
            }
        } catch (Exception $e) {}
    }
    $args = array(
        'post_type'      => 'post',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'monthnum'       => $atts['month'],
        'year'           => $atts['year']
    );
    if ($cat) $args['category_name'] = $cat;
    $posts = get_posts($args);

    // === ITEM #7 CACHE-MISS FALLBACK (May 2026, Full API only) ===
    // If the WP DB has no posts in this category for the requested month
    // and year, try to fetch from the historical API and re-query. This is
    // the most common cache-miss case: a customer page like
    // [dynamic-posts cat="tax" month="jan" year="2024"] for a month that
    // was never imported via "Post From Start Date". Helper short-circuits
    // on Free API or when the circuit breaker is tripped. Trashed articles
    // are skipped per spec.
    if (empty($posts) && $cat && method_exists($class, 'fetch_and_cache_article')) {
        $full_to_alias = array_flip($alias_to_full);
        $cat_short = isset($full_to_alias[$cat]) ? $full_to_alias[$cat] : strtolower($cat_input);
        // API expects 3-letter lowercase month. $atts['month'] is numeric
        // here (the is_numeric branch up top normalises both forms to a
        // number); convert back to a 3-letter abbreviation.
        $month_num  = (int) $atts['month'];
        $month_3lt  = $month_num >= 1 && $month_num <= 12
                      ? strtolower(date('M', mktime(0, 0, 0, $month_num, 1, (int) $atts['year'])))
                      : '';
        if ($month_3lt !== '') {
            $fetched = $class->fetch_and_cache_article($cat_short, $month_3lt, (string) $atts['year']);
            if ($fetched > 0) {
                $posts = get_posts($args);
            }
        }
    }

    $output = '';
    if ($posts)
    {
        foreach ($posts as $post)
        {
            $text = wp_trim_words( strip_shortcodes( $post->post_content ), 55 );
            $read_full_article = '<p class="link-more"><a href="'.get_permalink( $post->ID ).'" class="more-link">Read Full Article</a></p>';
            $output .= '<article class="post-'.$post->ID.'">
                            <div class="entry-meta"><time class="entry-date"><a href="'.get_permalink( $post->ID ).'">'.get_the_time('F j, Y', $post->ID).'</a></time></div>
                            <h3 class="dynamic-post-title"><a href="'.get_permalink( $post->ID ).'">'.$post->post_title.'</a></h3>
                            <div class="post-thumbnail"><a href="'.get_permalink( $post->ID ).'">'.get_the_post_thumbnail( $post->ID ).'</a></div>
                            <div class="entry-content">'.$text.'<br/>'.$read_full_article.'</div><hr>
                        </article>';
        }
    }
    else
    {
        $output .= '<div class="alert alert-danger"><strong>Sorry !</strong> No articles found for this month.</div>';
    }
    return $output;
}
add_shortcode('dynamic-posts', 'create_dynamic_post_shortcode_archive');

/**
 * [grok_ai] shortcode - display Grok-AI-generated articles.
 * Item #14 (May 2026).
 *
 * Mirrors [dynamic-post]'s behavior: cat= and limit= attributes work the
 * same way, single-cat renders flat, multi-cat groups by month. The only
 * difference is a baked-in filter that restricts results to articles with
 * dynamicpost_id postmeta starting with 'grok-' (the marker
 * grok_generate_article() writes at creation time, line 2070 of
 * post_type_dynamic_post.php). Per Vision A: this is purely a display
 * shortcode for already-generated Grok articles - never triggers Grok
 * API calls or new generation.
 *
 * Examples:
 *   [grok_ai]                       → 10 most recent Grok articles, no headers
 *   [grok_ai limit="5"]             → 5 most recent
 *   [grok_ai cat="seo-tips"]        → Grok articles in that WP category
 *   [grok_ai cat="a,b" limit="20"]  → multi-cat with month headers
 */
function create_grok_ai_shortcode($atts)
{
    $get_shortcode_atts = shortcode_atts(array(
        'cat'   => '',
        'limit' => 10,
    ), $atts);
    $cat_input = trim($get_shortcode_atts['cat']);
    $limit     = max(1, (int) $get_shortcode_atts['limit']);

    // Parse comma list, trim, drop empties, dedupe (case-insensitive).
    $cat_parts_raw = array_map('trim', explode(',', $cat_input));
    $cat_parts_raw = array_filter($cat_parts_raw, function($v){ return $v !== ''; });
    $seen = array();
    $cat_parts = array();
    foreach ($cat_parts_raw as $c) {
        $key = strtolower($c);
        if (!isset($seen[$key])) {
            $seen[$key] = true;
            $cat_parts[] = $c;
        }
    }

    // Shared Grok-only meta query - dynamicpost_id starts with 'grok-'.
    // LIKE with backslash escape so a literal '%' or '_' in the meta_value
    // (extremely unlikely but defensive) doesn't break the match.
    $grok_meta_query = array(
        array(
            'key'     => 'dynamicpost_id',
            'value'   => 'grok-',
            'compare' => 'LIKE',
        ),
    );

    // -------------------------------------------------------------------
    // SINGLE-CAT / NO-CAT PATH: flat list, date-desc, no month headers.
    // -------------------------------------------------------------------
    if (count($cat_parts) <= 1) {
        $cat = isset($cat_parts[0]) ? $cat_parts[0] : '';
        $args = array(
            'post_type'      => 'post',
            'post_status'    => 'publish',
            'posts_per_page' => $limit,
            'orderby'        => 'date',
            'order'          => 'DESC',
            'meta_query'     => $grok_meta_query,
        );
        if ($cat) $args['category_name'] = $cat;
        $posts = get_posts($args);

        $output = '';
        if (!empty($posts)) {
            foreach ($posts as $post) {
                $text = wp_trim_words( strip_shortcodes( $post->post_content ), 55 );
                $read_full_article = '<p class="link-more"><a href="'.get_permalink( $post->ID ).'" class="more-link">Read Full Article</a></p>';
                $output .= '<article class="post-'.$post->ID.'">
                                <div class="entry-meta"><time class="entry-date"><a href="'.get_permalink( $post->ID ).'">'.get_the_time('F j, Y', $post->ID).'</a></time></div>
                                <h3 class="dynamic-post-title"><a href="'.get_permalink( $post->ID ).'">'.$post->post_title.'</a></h3>
                                <div class="post-thumbnail"><a href="'.get_permalink( $post->ID ).'">'.get_the_post_thumbnail( $post->ID ).'</a></div>
                                <div class="entry-content">'.$text.'<br/>'.$read_full_article.'</div><hr>
                            </article>';
            }
        } else {
            $output = '<div class="alert alert-danger"><strong>Sorry !</strong> No articles found.</div>';
        }
        return $output;
    }

    // -------------------------------------------------------------------
    // MULTI-CAT PATH: union query, month-grouped, cat-as-listed ordering,
    // total-output cap via $limit, dedupe by post ID.
    // -------------------------------------------------------------------
    $posts_by_cat = array();
    foreach ($cat_parts as $cat) {
        $args = array(
            'post_type'      => 'post',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'orderby'        => 'date',
            'order'          => 'DESC',
            'category_name'  => $cat,
            'meta_query'     => $grok_meta_query,
        );
        $posts_by_cat[$cat] = get_posts($args);
    }

    // Bucket by Y-m. Dedupe by post ID. First listed cat wins.
    $seen_post_ids = array();
    $by_month = array();
    foreach ($cat_parts as $cat) {
        if (empty($posts_by_cat[$cat])) continue;
        foreach ($posts_by_cat[$cat] as $post) {
            if (isset($seen_post_ids[$post->ID])) continue;
            $seen_post_ids[$post->ID] = true;
            $ym = mysql2date('Y-m', $post->post_date);
            if (!isset($by_month[$ym])) {
                $by_month[$ym] = array();
            }
            if (!isset($by_month[$ym][$cat])) {
                $by_month[$ym][$cat] = array();
            }
            $by_month[$ym][$cat][] = $post;
        }
    }

    krsort($by_month);

    $output = '';
    $emitted = 0;
    foreach ($by_month as $ym => $cats_in_month) {
        if ($emitted >= $limit) break;
        $month_html = '';
        foreach ($cat_parts as $cat) {
            if ($emitted >= $limit) break;
            if (empty($cats_in_month[$cat])) continue;
            foreach ($cats_in_month[$cat] as $post) {
                if ($emitted >= $limit) break;
                $text = wp_trim_words( strip_shortcodes( $post->post_content ), 55 );
                $read_full_article = '<p class="link-more"><a href="'.get_permalink( $post->ID ).'" class="more-link">Read Full Article</a></p>';
                $month_html .= '<article class="post-'.$post->ID.'">
                                    <div class="entry-meta"><time class="entry-date"><a href="'.get_permalink( $post->ID ).'">'.get_the_time('F j, Y', $post->ID).'</a></time></div>
                                    <h3 class="dynamic-post-title"><a href="'.get_permalink( $post->ID ).'">'.$post->post_title.'</a></h3>
                                    <div class="post-thumbnail"><a href="'.get_permalink( $post->ID ).'">'.get_the_post_thumbnail( $post->ID ).'</a></div>
                                    <div class="entry-content">'.$text.'<br/>'.$read_full_article.'</div><hr>
                                </article>';
                $emitted++;
            }
        }
        if ($month_html !== '') {
            $header_label = date('F Y', strtotime($ym . '-01'));
            $output .= '<div class="dp-month-header">' . esc_html($header_label) . '</div>' . $month_html;
        }
    }

    if ($output === '') {
        $output = '<div class="alert alert-danger"><strong>Sorry !</strong> No articles found.</div>';
    }
    return $output;
}
add_shortcode('grok_ai', 'create_grok_ai_shortcode');

// === C-track Step 4 (June 2026): FAQ shortcode + FAQPage JSON-LD ===
// Usage: wrap Q/A pairs in [dc_faq] ... [/dc_faq], each item as a "Q:" line
// followed by an "A:" line. Answers may span multiple lines (until the next "Q:").
// Renders an accessible <details>/<summary> accordion AND emits FAQPage schema
// inline (valid in the body), so it works on any page with no head/body timing
// issue. Schema is skipped if the JSON-LD master toggle is off; the visual FAQ
// always renders.
//
// Example:
//   [dc_faq]
//   Q: How much does tax preparation cost?
//   A: It depends on your situation - contact us for a quote.
//   Q: Do you offer virtual appointments?
//   A: Yes, we meet clients by video or in person.
//   [/dc_faq]
function create_dc_faq_shortcode($atts, $content = null) {
    if ($content === null || trim($content) === '') {
        return '';
    }

    // Content arrives wpautop'd (paragraphs/line breaks). Normalize back to lines.
    $raw = $content;
    $raw = preg_replace('/<\/?p\s*\/?>/i', "\n", $raw);
    $raw = str_replace(array('<br>', '<br/>', '<br />'), "\n", $raw);
    $raw = trim($raw);

    // Capture each Q:/A: pair. The answer runs until the next "Q:" or the end.
    $pairs = array();
    if (preg_match_all('/Q:\s*(.+?)\s*A:\s*(.+?)(?=\s*Q:|$)/is', $raw, $m, PREG_SET_ORDER)) {
        foreach ($m as $set) {
            $q = trim(wp_strip_all_tags($set[1]));
            $a = trim($set[2]);
            if ($q !== '' && $a !== '') {
                $pairs[] = array('q' => $q, 'a' => $a);
            }
        }
    }

    if (empty($pairs)) {
        return '';
    }

    // Accessible accordion - native <details>, no JS required.
    $html = '<div class="dc-faq">';
    foreach ($pairs as $p) {
        $html .= '<details class="dc-faq-item" style="margin-bottom:10px; border:1px solid #e0e0e0; border-radius:6px; padding:10px 14px;">';
        $html .= '<summary style="cursor:pointer; font-weight:600;">' . esc_html($p['q']) . '</summary>';
        $html .= '<div class="dc-faq-answer" style="margin-top:8px;">' . wp_kses_post($p['a']) . '</div>';
        $html .= '</details>';
    }
    $html .= '</div>';

    // FAQPage JSON-LD inline. Honors the JSON-LD master toggle for consistency
    // with the plugin's other schema blocks. Plain-text answers for the schema.
    if (get_option('dynamic_post_enable_json_ld', 1) == 1) {
        $entities = array();
        foreach ($pairs as $p) {
            $entities[] = array(
                '@type'          => 'Question',
                'name'           => $p['q'],
                'acceptedAnswer' => array(
                    '@type' => 'Answer',
                    'text'  => wp_strip_all_tags($p['a']),
                ),
            );
        }
        $schema = array(
            '@context'   => 'https://schema.org',
            '@type'      => 'FAQPage',
            'mainEntity' => $entities,
        );
        $html .= '<script type="application/ld+json">' . wp_json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . '</script>';
    }

    return $html;
}
add_shortcode('dc_faq', 'create_dc_faq_shortcode');
?>