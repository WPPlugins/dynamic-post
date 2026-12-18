<?php
/*
Plugin Name: Dynamic Post
Plugin URI: https://wordpress.org/plugins/dynamic-post/
Description: Auto-publish accounting content, w/ sources, internal links, SEO pages, AI writing, and peer reviews — what an SEO agency’s do.
Version: 10.15
Author: Service2Client.com
Author URI: https://dynamicontent.net/
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: dynamic-post
*/
// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) { exit; }
// === SECURITY/OBSERVABILITY HARDENING (May 2026, item #10): gate
// error_reporting(0) on WP_DEBUG so production behavior is unchanged
// (errors silenced) but developers can flip WP_DEBUG=true in wp-config.php
// to surface latent PHP notices, warnings, and deprecation messages.
// Removed unconditionally before this patch, which made every legacy
// notice invisible - including security-relevant ones. ===
if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
    error_reporting(0);
}
$pluginpath= plugin_dir_url(__FILE__);
define('PLUGIN_PATH_DP', $pluginpath );
if(!class_exists("WP_Plugin_Dynamic_Post"))
{
    class WP_Plugin_Dynamic_Post
    {
        /**
         * Construct the plugin object
        */
        public function __construct()
        {
            // register actions
            // Initialize Settings
            require_once plugin_dir_path(__FILE__)."settings.php";
            $WP_Plugin_Dynamic_Post_Settings = new WP_Plugin_Dynamic_Post_Settings();
            // Register custom post type dynamic post
            require_once(sprintf("%s/post-types/post_type_dynamic_post.php", dirname(__FILE__)));
            $Post_Type_Dynamic_Post = new Post_Type_Dynamic_Post();
            // === DP MEMORY SCAN (site-health tool; recorder runs on all requests, UI admin-only) ===
            require_once plugin_dir_path(__FILE__)."dp-memory-scan.php";
            // === DP CLIENT REPORT (Agency C1, Increment 1): own admin page so it adds nothing to the
            // settings-page memory load; reads only local readership data (API-down-safe, read-only). ===
            require_once plugin_dir_path(__FILE__)."dp-client-report.php";
            require_once plugin_dir_path(__FILE__)."dp-hub.php";
            // === NETWORK SCAN (v10.12): support tool, own admin page.
            // Read-only; never writes DP state, never imports, no scheduled work. ===
            require_once plugin_dir_path(__FILE__)."dp-network-scan.php";
            // === DP DIAGNOSTICS (temporary, remove before next public release) ===
            //require_once plugin_dir_path(__FILE__)."dp-diagnostics.php";
            $plugin = plugin_basename(__FILE__);
            add_filter("plugin_action_links_$plugin", array( $this, 'plugin_settings_link' ));

            // === DAILY CRON FIX (v8.6.4) – ensures event always registers ===
            add_action('dynamic_post_daily_cron', array($Post_Type_Dynamic_Post, 'daily_auto_post'));
        }
        // END public function __construct
        /**
         * Activate the plugin
        */
        public static function activate()
        {
            // === FIRST-RUN (July 2026): set the one-time Memory Scan redirect
            // flag on a genuine fresh install only — no prior DP settings and
            // never activated before. auto_up is read here BEFORE it is added below.
            if ( get_option( 'dp_ever_activated' ) === false ) {
                if ( get_option( 'auto_up', null ) === null ) { update_option( 'dp_first_run', 1 ); }
                add_option( 'dp_ever_activated', 1 );
            }
            // Use add_option (only sets if the row doesn't already exist)
            // instead of update_option, so plugin upgrades and reactivations
            // never reset toggles the admin has already configured. WordPress
            // core runs the activation hook on many plugin-update flows;
            // unconditional update_option here silently wiped any toggle the
            // admin had turned OFF for Auto Posting, Meta Data, Canonical,
            // Content Image, Thumbnail Image, and Featured Image. Defaults
            // on fresh install remain ON (1) for all six, matching prior
            // behavior.
            // === A1 (June 2026): feat_ured2 (Featured Image) was never
            // initialized at activation, so it defaulted OFF while the
            // comment above claimed all defaults were ON. Adding it here
            // brings activation in line with the comment. add_option only
            // writes when the row is absent, so existing sites are unchanged;
            // only fresh installs are affected.
            add_option( 'auto_up', 1 );
            add_option( 'hide_metadata', 1 );
            add_option( 'canonical_metadata', 1 );
            add_option( 'feat_ured', 1 );
            add_option( 'hide_images', 1 );
            add_option( 'feat_ured2', 1 );

            global $table_prefix, $wpdb;

            $tblname = 'api_status';
            $wp_track_table = $wpdb->prefix."$tblname";

            if($wpdb->get_var( "show tables like '$wp_track_table'" ) != $wp_track_table)
            {
                // === ISSUE #7 FIX (May 2026): modernize engine + charset ===
                // Was: ENGINE=MyISAM DEFAULT CHARSET=latin1
                // Now: ENGINE=InnoDB + WP's standard charset_collate string.
                //
                // MyISAM is deprecated and is disabled outright on some
                // managed hosts (Pantheon, WP Engine cloud-tier, etc.), so
                // the old CREATE could silently fail at activation and
                // leave the table missing. InnoDB is the WordPress 5.7+
                // default and is supported everywhere.
                //
                // $wpdb->get_charset_collate() returns the same
                // "DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci"
                // (or equivalent) that WP core uses for its own tables,
                // so this row joins/queries cleanly against wp_posts /
                // wp_postmeta if any future feature needs to cross-join.
                //
                // Note on existing installs: dbDelta() never alters an
                // existing table's ENGINE or CHARSET. Sites already
                // running with the legacy MyISAM/latin1 api_status table
                // keep it (it's effectively dead - the code that read it
                // was removed in v8.3.8). Only fresh activations get the
                // modern definition.
                $charset_collate = $wpdb->get_charset_collate();
                $sql = "CREATE TABLE `". $wp_track_table . "` ( ";
                $sql .= "  `id`  int(11)   NOT NULL auto_increment, ";
                $sql .= "  `date`  date   NOT NULL, ";
                $sql .= "  `status`  tinyint(4)  NOT NULL, ";
                $sql .= "  PRIMARY KEY `order_id` (`id`) ";
                $sql .= ") ENGINE=InnoDB AUTO_INCREMENT=1 $charset_collate ; ";
                require_once( ABSPATH . '/wp-admin/includes/upgrade.php' );
                dbDelta($sql);
            }

            // === PATCH 1: Schedule daily cron (runs only on the 2nd of the month) ===
            // Safeguard: circuit breaker + wp_cron prevents any load on every page view
            if (!wp_next_scheduled('dynamic_post_daily_cron')) {
                wp_schedule_event(time(), 'daily', 'dynamic_post_daily_cron');
            }
            // Do nothing
        }
        // END public static function activate
        /**
         * Deactivate the plugin
         *
         * === PATCH (May 2026, Issues #1 + #2): real deactivate() method ===
         * The previous version was commented out, so register_deactivation_hook()
         * at the bottom of this file pointed at a non-existent callback.
         * Deactivating the plugin therefore emitted a PHP warning
         * ("call_user_func() expects parameter 1 to be a valid callback")
         * and never cleaned up the cron events scheduled in activate() and
         * Post_Type_Dynamic_Post::__construct().
         *
         * Fix: provide a real deactivate() that clears both scheduled cron
         * events so deactivation actually stops background work.
         *
         * Intentionally preserved (NOT deleted on deactivate):
         *   - 'terms_of_use', 'api_key', 'saved_cats' options
         *   - api_status custom table
         *   - all post meta, posts, attachments
         *   - all dp_ask_grok_* counter options
         *
         * Matches the activate()-side philosophy (add_option instead of
         * update_option) so admins can deactivate and reactivate without
         * losing their configuration. The old commented-out body did
         * delete_option('terms_of_use'); that line is intentionally NOT
         * restored — forcing ToS re-acceptance on every reactivation
         * would contradict the preserve-config approach.
         *
         * Permanent cleanup (custom table, all options) is an uninstall.php
         * concern, not this method's responsibility.
        */
        public static function deactivate()
        {
            // Clear both scheduled cron events. wp_clear_scheduled_hook
            // removes every scheduled occurrence of the named hook from
            // the WP cron queue. Safe to call even if the event was
            // never scheduled (returns 0, doesn't error).
            //
            // Without this, deactivating the plugin leaves orphaned cron
            // events in wp_options (option_name = 'cron'). WordPress will
            // keep trying to fire them, find no registered callback while
            // the plugin is inactive, and log "Hook not found" notices in
            // debug mode.
            wp_clear_scheduled_hook('dynamic_post_daily_cron');
            wp_clear_scheduled_hook('dynamic_post_daily_version_check');
            wp_clear_scheduled_hook('dp_peer_daily_scan');            // v9.11: Peer Review lifecycle scan
            wp_clear_scheduled_hook('dynamic_post_pvtracker_prune');  // v9.11: was orphaned on deactivate
            wp_clear_scheduled_hook('dynamic_post_review_digest');    // v9.11: was orphaned on deactivate
        }
        // END public static function deactivate
        // Add the settings link to the plugins page
        function plugin_settings_link($links)
        {
            $dynamic_post_nonce = wp_create_nonce('dynamic_post_nonce');   // ← CORRECTLY placed here (inside PHP)

            // === DEACT-2 (May 2026): compute loss inventory counts =========
            // Used by the augmented deactivation modal to show admin exactly
            // what they have configured before they deactivate. All wrapped
            // in defensive try/empty defaults so plugin row never breaks
            // if a count fails.
            //
            // Counts gathered:
            //   - DC articles  (posts/pages with _dynamic_post_json_ld='1')
            //   - RSS feeds    (non-empty entries in dynamic_post_rss_feeds)
            //   - Linkmaster   (entries in dp_linkmaster_map)
            //   - AoS pages    (pages with _dp_aos_generated='1')
            //   - AoS cities   (enabled entries in dp_aos_cities)
            //   - Grok credits (dp_grok_trial_credits_remaining)
            //
            $deact2_dc_article_count  = 0;
            $deact2_rss_feed_count    = 0;
            $deact2_lm_keyword_count  = 0;
            $deact2_aos_page_count    = 0;
            $deact2_aos_city_count    = 0;
            $deact2_grok_credits_left = 0;
            try {
                $dq = new WP_Query(array(
                    'post_type'      => array('post', 'page'),
                    'post_status'    => array('publish', 'draft', 'pending'),
                    'posts_per_page' => 1,
                    'meta_key'       => '_dynamic_post_json_ld',
                    'meta_value'     => '1',
                    'fields'         => 'ids',
                    'no_found_rows'  => false,
                ));
                $deact2_dc_article_count = (int) $dq->found_posts;
                wp_reset_postdata();
            } catch (Exception $e) { /* leave at 0 */ }
            $deact2_rss = get_option('dynamic_post_rss_feeds', array());
            if (is_array($deact2_rss)) {
                foreach ($deact2_rss as $u) {
                    if (is_string($u) && trim($u) !== '') { $deact2_rss_feed_count++; }
                }
            }
            $deact2_lm = get_option('dp_linkmaster_map', array());
            if (is_array($deact2_lm)) { $deact2_lm_keyword_count = count($deact2_lm); }
            try {
                $aq = new WP_Query(array(
                    'post_type'      => 'page',
                    'post_status'    => array('publish', 'draft', 'pending'),
                    'posts_per_page' => 1,
                    'meta_key'       => '_dp_aos_generated',
                    'meta_value'     => '1',
                    'fields'         => 'ids',
                    'no_found_rows'  => false,
                ));
                $deact2_aos_page_count = (int) $aq->found_posts;
                wp_reset_postdata();
            } catch (Exception $e) { /* leave at 0 */ }
            $deact2_cities = get_option('dp_aos_cities', array());
            if (is_array($deact2_cities)) {
                foreach ($deact2_cities as $c) {
                    if (is_array($c) && !empty($c['enabled']) && $c['enabled'] === '1') {
                        $deact2_aos_city_count++;
                    }
                }
            }
            // === GROK-CREDIT DISPLAY FIX (June 2026): read the CANONICAL trial
            // remaining, not the orphan option. The trial budget is tracked via
            // dp_grok_trial_credits_used (total minus used = remaining), exposed by
            // Post_Type_Dynamic_Post::get_grok_trial_credits_remaining(). The old
            // dp_grok_trial_credits_remaining option is no longer written by any code
            // path (the AoS batch consumer was switched to the canonical counter in
            // the June 2026 trial-credit fix), so reading it here showed 0 or a stale
            // value. We deliberately do NOT call is_grok_trial_active() here because
            // that triggers get_api_type() -> return_result(), a live (cached) API
            // call we must never add to the plugins-list render path. Instead we gate
            // on the cached dyc_api_type option (set by check_api_type) plus the
            // pure-local is_grok_unlimited_site() check, so Full / unlimited sites
            // (which have no lifetime trial budget to forfeit) show 0 and the bullet
            // stays hidden via the > 0 guard below. No API call is made here. ===
            $deact2_dp_class        = new Post_Type_Dynamic_Post;
            $deact2_api_type_cached = get_option('dyc_api_type', '');
            $deact2_grok_credits_left = ($deact2_api_type_cached !== 'full' && !$deact2_dp_class->is_grok_unlimited_site())
                ? (int) $deact2_dp_class->get_grok_trial_credits_remaining()
                : 0;

            ?>
            <style type="text/css">
            #runDynamic_deact {display: none;
                position: fixed;text-align: center;;
                width: 100%;
                height: 100%;
                background: rgba(0,0,0,0.5);
                top: 0;
                left: 0;padding: 20px;z-index: 99999;box-sizing: border-box;overflow: scroll;
            }
            #runDynamic_deact .modal_body{max-width: 640px; /* DEACT-2: widened to fit loss inventory section */
                background-color: #fff;
                border-radius: 10px;
                margin: 0 auto;
                text-align: left;
                position: relative;
                top: 50%;
                transform: translateY(-50%);-webkit-transform: translateY(-50%);-moz-transform: translateY(-50%);
                padding:20px 30px;
                min-height: 200px;
                z-index: 9999;
                box-sizing: border-box;
                max-height: 90vh;    /* DEACT-2: scroll instead of overflow on small screens */
                overflow-y: auto;    /* DEACT-2 */
                        }
                        #runDynamic_deact.showDyna{display: block;}
                        #runDynamic_deact .modal_body .input-row {
                padding: 5px 0;
                display: block;
                clear: both;
            }
            #runDynamic_deact .modal_body h3{    color: #737373;
                font-size: 20px;
                line-height: 25px;}
            #runDynamic_deact .modal_body .input-row input.dynaRadio {
                display: inline-block;
                vertical-align: middle;
                margin-right: 10px;
            }
            #runDynamic_deact .modal_body .input-row input.dynaRadio {
                display: inline-block;
                vertical-align: middle;
                margin: 0;
                margin-right: 10px;
            }
            #runDynamic_deact .modal_body .input-row.textarea textarea {
                margin-top: 10px;
                display: block;
                width: 100%;
                height: 90px;
            }
            #runDynamic_deact .modal_body .input-row.submit-row a {
               background: #61b5ff;
                display: inline-block;
                padding: 10px;
                border: none;
                text-decoration: none;
                color: #fff;
                border-radius: 3px;
                box-shadow: none;
            }
            #runDynamic_deact .modal_body .input-row.submit-row img#dynaAjax {
                display: inline-block;
                vertical-align: middle;
                opacity: 0.5;
            }
            @media (max-width: 767px){
                #runDynamic_deact .modal_body{ top:20px; transform: none;-webkit-transform:none;-moz-transform: none;padding: 10px;}
            }
            </style>
            <div class="dynaHeadClass" id="runDynamic_deact" role="dialog">
                <div class="modal_body">
                    <!-- X-Out Close Button -->
                    <span class="close-btn" style="position:absolute; top:12px; right:18px; font-size:32px; cursor:pointer; color:#555; line-height:1; z-index:10;">&times;</span>

                    <!-- === DEACT-2 (May 2026): loss inventory section above reason form === -->
                    <div style="background:#fff8e1; border-left:4px solid #f57c00; padding:14px 16px; margin-bottom:18px; border-radius:4px;">
                        <h2 style="margin-top:0; margin-bottom:8px; color:#b71c1c; font-size:18px;"><span style="font-size:22px;">&#9888;</span> Before you deactivate Dynamic Post&hellip;</h2>
                        <p style="margin:0 0 10px 0; font-size:14px;">Here&rsquo;s what will happen to your site:</p>

                        <?php
                        // Build the customer-specific bullet list inline. Only show
                        // bullets where the count > 0; if all counts are zero,
                        // show a single italic empty-state message so the section
                        // never appears as an empty list.
                        $deact2_bullets = array();
                        if ($deact2_dc_article_count > 0) {
                            $deact2_bullets[] = '<strong>' . esc_html($deact2_dc_article_count) . '</strong> Dynamic Content article' . ($deact2_dc_article_count === 1 ? ' is' : 's are') . ' currently published from this plugin.';
                        }
                        if ($deact2_rss_feed_count > 0) {
                            $deact2_bullets[] = '<strong>' . esc_html($deact2_rss_feed_count) . '</strong> RSS feed' . ($deact2_rss_feed_count === 1 ? '' : 's') . ' configured for monthly imports.';
                        }
                        if ($deact2_lm_keyword_count > 0) {
                            $deact2_bullets[] = '<strong>' . esc_html($deact2_lm_keyword_count) . '</strong> Linkmaster keyword' . ($deact2_lm_keyword_count === 1 ? '' : 's') . ' actively linking across your site.';
                        }
                        if ($deact2_aos_page_count > 0) {
                            $deact2_bullets[] = '<strong>' . esc_html($deact2_aos_page_count) . '</strong> Areas of Service page' . ($deact2_aos_page_count === 1 ? '' : 's') . ' generated by this plugin.';
                        }
                        if ($deact2_aos_city_count > 0) {
                            $deact2_bullets[] = '<strong>' . esc_html($deact2_aos_city_count) . '</strong> AoS service location' . ($deact2_aos_city_count === 1 ? '' : 's') . ' configured.';
                        }
                        if ($deact2_grok_credits_left > 0) {
                            $deact2_bullets[] = '<strong>' . esc_html($deact2_grok_credits_left) . '</strong> Grok AI credit' . ($deact2_grok_credits_left === 1 ? '' : 's') . ' remaining (forfeit on deactivation).';
                        }
                        ?>

                        <p style="margin:0 0 6px 0; font-weight:600; font-size:14px;">Your current usage:</p>
                        <ul style="list-style:disc; margin:0 0 12px 24px; padding-left:0; font-size:14px; line-height:1.6;">
                            <?php if (empty($deact2_bullets)): ?>
                                <li><em>You haven&rsquo;t configured Dynamic Post features yet &mdash; deactivating now means you&rsquo;ll lose access to all the tools we provide.</em></li>
                            <?php else: ?>
                                <?php foreach ($deact2_bullets as $b): ?>
                                    <li><?php echo esc_html($b); ?></li>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </ul>

                        <p style="margin:0 0 6px 0; font-weight:600; font-size:14px;">What you&rsquo;ll lose:</p>
                        <ul style="list-style:disc; margin:0 0 4px 24px; padding-left:0; font-size:14px; line-height:1.6;">
                            <li>Monthly Dynamic Content articles will <strong>stop arriving</strong>.</li>
                            <li>Linkmaster will <strong>stop adding internal SEO links</strong> to your articles.</li>
                            <li>Areas of Service pages will <strong>stop refreshing</strong> &mdash; menu items, canonical tags, and auto-listing no longer update.</li>
                            <li>RSS feed imports will <strong>stop pulling</strong> new content from external sources.</li>
                            <li>Grok AI content writer becomes <strong>unavailable</strong> &mdash; unused credits this month are forfeit.</li>
                            <li>Your site will lose the <strong>&ldquo;freshness&rdquo; signal</strong> Google uses for SEO ranking.</li>
                            <li>Existing articles and AoS pages <strong>stay in your database</strong> but become orphaned (no monthly refresh, no menu integration, no canonical management).</li>
                        </ul>
                    </div>
                    <!-- === End DEACT-2 loss inventory section === -->

                    <h3>Please share why you are uninstalling/deactivating Dynamic Post. Submit a help ticket <a href="https://helpdesk.service2client.com/Main/frmTickets.aspx" target="_new">Here</a>.</h3>
                    <div class="input-row"><input class="dynaRadio" name="dynaRadio" type="radio" value="website problems"><label>Website problems.</label></div>
                    <div class="input-row"><input class="dynaRadio" name="dynaRadio" type="radio" value="formatting problems"><label>Formatting problems.</label></div>
                    <div class="input-row"><input class="dynaRadio" name="dynaRadio" type="radio" value="Content not right for your site/blog"><label>Content not right for your site/blog.</label></div>
                    <div class="input-row"><input class="dynaRadio" name="dynaRadio" type="radio" value="Full API too expensive"><label>Full API too expensive.</label></div>
                    <div class="input-row"><input class="dynaRadio" name="dynaRadio" type="radio" value="other"><label>Other.</label></div>
                    <div class="input-row textarea"><label>Please send us your thoughts about the plugin. Things you didn’t like or ways to improve it.</label><textarea id="dynaContent"></textarea></div>
                    <div class="input-row submit-row">
                        <!-- === DEACT-2 (May 2026): Cancel button keeps plugin active === -->
                        <a class="close-btn" href="javascript:void(0)" style="background:#2e7d32; display:inline-block; padding:10px; border:none; text-decoration:none; color:#fff; border-radius:3px; box-shadow:none; margin-right:10px;">Cancel &mdash; keep Dynamic Post active</a>
                        <a onclick="DynaDeactProcess()" href="javascript:void(0)">Submit and Deactivate</a>
                        <img style="display: none;" id="dynaAjax" src="<?php echo esc_url( PLUGIN_PATH_DP. 'assets/ajaxloader.gif' ); ?>">
                        <p style="color:red;" class="dynaError"></p>
                    </div>
                </div>
            </div>

            <script>
            jQuery(document).ready(function($) {
                // Show popup when Deactivate link is clicked
                jQuery('.deactDynaClick').click(function(){
                    jQuery('.dynaError').html('');
                    jQuery('#runDynamic_deact').addClass('showDyna');
                });

                // Close popup when X is clicked or gray background is clicked
                $(document).on('click', '.close-btn', function() {
                    $('#runDynamic_deact').fadeOut(200, function() {
                        $(this).removeClass('showDyna');
                    });
                });

                $('#runDynamic_deact').on('click', function(e) {
                    if ($(e.target).is('#runDynamic_deact')) {
                        $(this).fadeOut(200, function() {
                            $(this).removeClass('showDyna');
                        });
                    }
                });
            });
            </script>
           
            <script type="text/javascript">
            function DynaDeactProcess(){
                        var count = 0;
                        var DynaCon = jQuery('#dynaContent').val();
                        if (!jQuery(".dynaRadio:checked").val()) {
                           jQuery('.dynaError').html('Please select an option to proceed!');
                        }
                        else {
                            if((jQuery(".dynaRadio:checked").val() == 'other') && (DynaCon == '')){
                                jQuery('.dynaError').html('Please provide your thoughts to improve the plugin!');
                                var count = 0;
                            }
                            else{
                                jQuery('.dynaError').html('');
                                var count = 1;
                            }
                            if(count == 1){
                                jQuery.ajax({
                                    type:'POST',
                                    url:"<?php echo esc_url( home_url() ) ?>/wp-admin/admin-ajax.php",
                                    data:{
                                        action : 'dynaDeactivatefinal',
                                        reason : jQuery(".dynaRadio:checked").val(),
                                        textReason : DynaCon,
                                        nonce: '<?php echo esc_js($dynamic_post_nonce); ?>'   // ← CVE-2025-39522 fix (now fully working)
                                    },
                                    success: function(response)
                                    {
                                        var myObj = jQuery.parseJSON(response);
                                        if(myObj.success === true){
                                            location.reload();
                                        }else if(myObj.success === false){
                                            jQuery('.dynaError').html('Could not deactivate.');
                                        }
                                        else{
                                            jQuery('.dynaError').html('Some Error occurred!');
                                        }
                                        jQuery('#dynaAjax').css({display: "block"});
                                        jQuery('.dynaError').html('');
                                    }
                                });
                            }
                        }
                    }
               jQuery(document).ready(function(){
                    jQuery('.deactDynaClick').click(function(){
                        jQuery('.dynaError').html('');
                        jQuery('#runDynamic_deact').addClass('showDyna');
                    });
                });
            </script>
            <?php
            //$links['deactivate'] = '<a href="plugins.php?action=deactivate&amp;plugin=dynamic-post%2Fwp_plugin_dynamic_post.php&amp;plugin_status=all&amp;paged=1&amp;s&amp;_wpnonce=7f2b03ade0" aria-label="Deactivate Dynamic Post">Deactivate</a>';
            $links['deactivate'] = '<a class="deactDynaClick" href="javascript:void(0)" aria-label="Deactivate Dynamic Post">Deactivate</a>';
            $settings_link = '<a href="admin.php?page=dynamic_post">Settings</a>';
            array_unshift($links, $settings_link);
            return $links;
        }
    }
    // END class WP_Plugin_Dynamic_Post
}
// END if(!class_exists('WP_Plugin_Dynamic_Post'))
if(class_exists('WP_Plugin_Dynamic_Post'))
{
    // Installation and uninstallation hooks
    register_activation_hook(__FILE__, array('WP_Plugin_Dynamic_Post', 'activate'));
    register_deactivation_hook(__FILE__, array('WP_Plugin_Dynamic_Post', 'deactivate'));
    // instantiate the plugin class
    $wp_plugin_dynamic_post = new WP_Plugin_Dynamic_Post();
}
// ================== CHANGE: Prevent Bootstrap from changing WordPress admin fonts/styles ==================
add_filter('admin_body_class', 'dp_add_settings_body_class');
function dp_add_settings_body_class($classes) {
    if (isset($_GET['page']) && $_GET['page'] === 'dynamic_post') {
        $classes .= ' dynamic-post-settings-page';
    }
    return $classes;
}
// Function to include Plugin Admin CSS & JS
function include_dynamic_post_scripts_for_backend()
{
    wp_enqueue_style('dc-style', PLUGIN_PATH_DP. 'assets/css/dc-style.css');
	wp_enqueue_style('bootstrap', PLUGIN_PATH_DP . 'assets/css/bootstrap.css');
	wp_enqueue_style('font-awesome', PLUGIN_PATH_DP. 'assets/css/font-awesome.css');
	wp_enqueue_style('bootstrap-toggle.min', PLUGIN_PATH_DP. 'assets/css/bootstrap-toggle.min.css');
	wp_enqueue_script('bootstrap-toggle.min', PLUGIN_PATH_DP . 'assets/js/bootstrap-toggle.min.js');
	wp_enqueue_script('bootstrap', PLUGIN_PATH_DP . 'assets/js/bootstrap.js');
}
// === CWV: scope the front-end jQuery load (July 2026) ===
// DP used to enqueue jQuery on EVERY front-end page, even ones with no Dynamic
// Post content (a static home/contact/services page, another plugin's page).
// That put jQuery in the critical rendering path site-wide. This helper limits
// the enqueue to pages where Dynamic Post front-end scripts can actually run —
// the disclaimer "+/-" expander (#s2cdisclaimer...), the custom-template content
// frame (#s2ccontentframe), and the Free-tier category image-removal script
// (body.archive.category img.S2CDCImage) — all of which need jQuery in the head.
//
// It is deliberately conservative / fail-safe: it only SKIPS jQuery on a singular
// view that is plainly NOT Dynamic Post content, and keeps loading it on every
// blog/archive/category/search view, on DP articles, on the DP custom post types,
// and on any page holding a DP shortcode. If the theme (or a page builder such as
// Elementor) has already enqueued jQuery, DP still defers to it exactly as before.
// Read-only: no posts touched, no settings changed, no filters registered.
if ( ! function_exists( 'dp_frontend_needs_jquery' ) ) {
function dp_frontend_needs_jquery() {
    // Non-singular views (blog index, category/tag/date/author archives, search):
    // DP articles list here and the Free-tier category image-removal script runs
    // on category archives, so always load jQuery. Cheap and safe.
    if ( ! is_singular() ) {
        return true;
    }

    $qid = get_queried_object_id();
    if ( ! $qid ) {
        return true; // unknown queried object -> fail safe
    }

    // Dynamic Post custom post types (white papers / peer reviews).
    if ( is_singular( array( 'dp_white_paper', 'dp_peer_review' ) ) ) {
        return true;
    }

    $content = (string) get_post_field( 'post_content', $qid );

    // Interactive markup baked into a Dynamic Post article's stored content.
    if ( $content !== '' && strpos( $content, 's2cdisclaimer' ) !== false ) {
        return true;
    }
    if ( $content !== '' && strpos( $content, 's2ccontentframe' ) !== false ) {
        return true;
    }

    // A Dynamic Post shortcode embedded on this page/post. has_shortcode() only
    // matches REGISTERED tags, so an inactive shortcode (which renders nothing,
    // hence needs no jQuery) is correctly ignored.
    $dp_shortcodes = array(
        'dynamic-post',
        'dynamic-posts',
        'dynamic-post_videos',
        'dynamicpost_videos',
        'dc_faq',
        'grok_ai',
        'dp_white_paper',
        'dp_white_papers',
        'dp_white_paper_seal',
        'dp_peer_review',
        'dp_peer_reviews',
    );
    if ( $content !== '' ) {
        foreach ( $dp_shortcodes as $dp_sc ) {
            if ( has_shortcode( $content, $dp_sc ) ) {
                return true;
            }
        }
    }

    // Belt-and-suspenders: a Dynamic Post article whose interactive markup is not
    // in the raw content still carries the dynamicpost_id post meta (written for
    // both monthly DC articles and Grok articles). Post meta for the queried
    // object is already primed by the main query, so this is a cache hit.
    if ( (string) get_post_meta( $qid, 'dynamicpost_id', true ) !== '' ) {
        return true;
    }

    return false;
}
} // end function_exists guard for dp_frontend_needs_jquery

function include_dynamic_post_scripts_for_frontend(){
    wp_register_style( 'dc-frontend-stlye', PLUGIN_PATH_DP. 'assets/css/dc-frontend-style.css', array(), '10.13' );
    wp_enqueue_style( 'dc-frontend-stlye' );
    if ( ! wp_script_is( 'jquery', 'enqueued' ) && dp_frontend_needs_jquery() ) {
        //Enqueue
        wp_enqueue_script( 'jquery' );

    }
}
add_action( 'wp_enqueue_scripts', 'include_dynamic_post_scripts_for_frontend' );
//Function to display Custom CSS
add_action( 'wp_head', 'display_custom_css' );
// === C3-FIX (May 2026): function_exists guards on global functions ===
// All four global functions in this file (display_custom_css,
// meta_keywords_and_desc, wpse8170_get_posts_count, display_disclaimer_summary)
// have generic names that could collide with theme or other-plugin functions.
// PHP throws a fatal "Cannot redeclare function" on collision, blocking the
// plugin from activating. function_exists guards make our definitions
// conditional: if the function already exists, ours is silently skipped.
// Trade-off: if a collision occurs, our version doesn't run on that site,
// but the plugin still activates and the rest of Dynamic Post still works.
if (!function_exists('display_custom_css')) {
function display_custom_css()
{
    $custom_css = get_option( 'content_css' );
    if ( ! empty( $custom_css ) )
    { ?>
        <style type="text/css">
            <?php
                echo '/* Custom CSS */' . "\n";
                echo wp_strip_all_tags( $custom_css ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSS sanitized via wp_strip_all_tags; HTML escapers would corrupt CSS
            ?>
        </style>
    <?php
    }
}
} // end function_exists guard for display_custom_css
//Function to Hide Images inside the post content

//Function to add Meta Data in Header
add_filter( 'get_canonical_url', function( $canonical_url, $post ){
    if(is_single()||is_page()){
        $canonical_metadata = get_option( 'canonical_metadata' );
        $apiType =  get_option( 'dyc_api_type' );
        if( $apiType == "full" ){
            if( ($canonical_metadata == 1) && (get_post_meta($post->ID,'canonical_url',true) != '') ){
                $canonical_url = get_post_meta($post->ID,'canonical_url',true);
            }
        }else{
            $canonical_url = get_post_meta($post->ID,'canonical_url',true);
        }
    }
    return $canonical_url;
}, 10, 2);

add_action( 'wp_head', 'meta_keywords_and_desc' );
// === C3-FIX (May 2026): function_exists guard — see top comment ===
if (!function_exists('meta_keywords_and_desc')) {
function meta_keywords_and_desc()
{
    global $post;
    $hide_metadata = get_option( 'hide_metadata' );
    if (is_single()||is_page())
    {
        if ( $hide_metadata == 1 )
        {
            if(get_post_meta($post->ID,'meta_keywords',true) != '')
            {
                echo '<meta name="keywords" content="'.esc_attr(get_post_meta($post->ID,'meta_keywords',true)).'">';
            }
            if(get_post_meta($post->ID,'meta_description',true) != '')
            {
                echo '<meta name="description" content="'.esc_attr(get_post_meta($post->ID,'meta_description',true)).'">';
            }
        }
    }
}
} // end function_exists guard for meta_keywords_and_desc


// === C3-FIX (May 2026): function_exists guard — see top comment ===
// Note: wpse8170 prefix (WP Stack Exchange answer #8170) makes collision
// nearly impossible, but the guard is added for defensive consistency
// with the other globals in this file.
if (!function_exists('wpse8170_get_posts_count')) {
function wpse8170_get_posts_count() {
    global $wp_query;
    return $wp_query->post_count;
}
} // end function_exists guard for wpse8170_get_posts_count



//Function to Add disclaimer text after post content
add_action( 'wp_footer', 'display_disclaimer_summary' );
// === C3-FIX (May 2026): function_exists guard — see top comment ===
if (!function_exists('display_disclaimer_summary')) {
function display_disclaimer_summary($content)
{
    global $post;
    if ( is_page() )
    {
        if( isset($post->post_content) )
        {
            if( has_shortcode( $post->post_content, 'dynamic-post') || has_shortcode( $post->post_content, 'dynamic-posts') )
            {
                $array_to = array('\'',"\\",'<script>','</script>','<p>');
                $array_with = array('"','','','','<p class="disc">');
                $get_disclaimer_summary =  str_replace($array_to, $array_with, get_option( 'disclaimer_summary' ));
                if (have_posts()) :
                    echo '<script>';
                    echo "var get_disclaimer_summary = '" . esc_js($get_disclaimer_summary) . "';";
                    echo 'jQuery( ".articles" ).';
                    echo "append(get_disclaimer_summary)";
                    echo '</script>';
                endif;
            }
        }
    }
    return $content;
}
} // end function_exists guard for display_disclaimer_summary
//Function to display disclaimer article after individual post content
add_filter('the_content', 'display_disclaimer_article_after_individual_post_content');
    function display_disclaimer_article_after_individual_post_content($content)
{
    if ( is_single() )
    {
        $post_id = get_the_ID();
        if (!$post_id) {
            return $content;
        }

        // Gate strictly on the dynamicpost_id meta written by every DC API
        // import (set at line 838 of insert_single_article). The helper at
        // line 1968 of post_type_dynamic_post.php also checks two legacy
        // misspelled aliases (dynmaicpost_id, dyanmicpost_id) so articles
        // written before the typo was fixed are still recognised.
        //
        // is_numeric() distinguishes DC API articles (dpid is '0','1','2',...)
        // from Grok articles (dpid is 'grok-<id>') so Grok content never gets
        // the DC disclaimer. Manual posts and RSS imports carry no dpid meta
        // at all, return '', and are also excluded.
        //
        // Replaces the previous category-name match, which incorrectly
        // disclaimed any manual post that happened to be placed in a DC
        // category (e.g. an editor's note dropped into "Tax and Financial
        // News"). Also removes the two API calls (return_result + 
        // return_result_full) the old code path required, so the disclaimer
        // now renders correctly even when the DC API is unreachable.
        $class = new Post_Type_Dynamic_Post;

        // === PATCH DISC-1 (May 2026): explicit Grok exclusion ===
        // Belt-and-suspenders gate. The is_numeric() check below was
        // SUPPOSED to filter Grok articles out (Grok dpid = 'grok-<id>',
        // not numeric), but a real Grok article on the live site was
        // observed receiving the DC disclaimer. Root cause was likely
        // either a legacy code path that wrote a numeric dpid for early
        // Grok content, or the meta being absent in a way that hit a
        // fallback. Either way, the _is_grok_article meta written at
        // line ~3174 of post_type_dynamic_post.php is the authoritative
        // Grok marker — check it FIRST and short-circuit before any
        // dpid logic runs. This makes the gate immune to dpid edge cases
        // for Grok articles regardless of when they were generated.
        if (get_post_meta($post_id, '_is_grok_article', true)) {
            return $content;
        }

        $dpid = $class->get_dynamicpost_id_meta($post_id);
        if ($dpid !== '' && is_numeric($dpid)) {
            // === ADA semantic landmark (Patch 16, May 2026) ===
            // Wrap the disclaimer HTML in <footer role="contentinfo">
            // so screen readers announce it as the page's content-info
            // footer landmark. Restores the ADA semantic improvement
            // that Patch 15D removed (along with the WRONG disclaimer
            // it was wrapping) — now applied to the CORRECT official
            // disclaimer.
            //
            // The <hr> visual separator stays OUTSIDE the <footer> so
            // the separator is visually before the landmark, not
            // semantically inside it. The class 'dynamic-post-disclaimer'
            // matches the class Patch 15D's wrapper used, so any CSS
            // a theme might have for that selector keeps working.
            //
            // get_option('disclaimer_article') itself returns its own
            // HTML structure (Disclaimer heading, toggle icons, paragraphs,
            // Copyscape badge) from whatever was last saved. We don't
            // touch that internal HTML — just add the outer landmark.
            return $content
                . '<hr>'
                . '<footer role="contentinfo" class="dynamic-post-disclaimer">'
                . get_option('disclaimer_article')
                . '</footer>';
        }
        return $content;
    }
    else
        return $content;
}

/**
 * === GROK AI DISCLAIMER (May 2026, item #15) ===
 *
 * Appended to the bottom of every Grok-AI-generated article on its
 * single-post view. Parallels the DC disclaimer filter above. Differs in:
 *
 *   - Gate is `!is_numeric($dpid)` so it matches the 'grok-<id>' pattern
 *     written by grok_generate_article() at line ~2070, but NOT the
 *     numeric dpid pattern written by DC API imports. Manual posts
 *     and RSS imports have no dpid meta at all and are also excluded.
 *
 *   - Disclaimer text is plugin-defined (hardcoded inside this function)
 *     rather than admin-editable via dyc_data->disclaimer_article. Per
 *     the spec's regulatory-tone language, the wording is intentional
 *     and shouldn't be admin-editable from the settings UI.
 *
 *   - Renders only on is_single() so shortcode previews and category
 *     listings stay clean. Same scope rule as the DC disclaimer.
 *
 * Existing Grok articles in the WP DB automatically get the disclaimer
 * on their next page load - this is a render-time filter, not stored
 * data, so no backfill is needed.
 */
add_filter('the_content', 'display_grok_disclaimer_after_individual_post_content');
function display_grok_disclaimer_after_individual_post_content($content)
{
    if ( ! is_single() ) {
        return $content;
    }
    $post_id = get_the_ID();
    if ( ! $post_id ) {
        return $content;
    }
    $class = new Post_Type_Dynamic_Post;
    $dpid = $class->get_dynamicpost_id_meta($post_id);
    // 'grok-<id>' is non-numeric. Empty string (no meta) is also
    // non-numeric per is_numeric() but we exclude it explicitly so
    // manual/RSS posts don't get the disclaimer.
    if ( $dpid === '' || is_numeric($dpid) ) {
        return $content;
    }
    // Substring guard - only Grok-pattern dpids get the disclaimer.
    // Future-proofs against any other plugin/process writing a
    // non-numeric dpid value we don't recognize.
    if ( strpos($dpid, 'grok-') !== 0 ) {
        return $content;
    }
    $grok_disclaimer = '<hr><div class="dp-grok-disclaimer" style="font-size:0.9em;color:#555;margin-top:1em;">'
        . '<strong>This article was generated with Grok AI</strong> (developed by xAI) to assist with content creation.<br>'
        . 'It is provided for informational and educational purposes only and does <strong>not</strong> constitute professional tax, accounting, financial, or legal advice.<br>'
        . 'Always consult with a qualified CPA, tax advisor, or licensed professional before making any financial decisions.<br>'
        . 'Information is based on general knowledge as of ' . date('F Y', strtotime($post_id ? get_the_date('Y-m-d', $post_id) : 'now')) . ' and may not reflect the latest laws, regulations, or market conditions.'
        . '</div>';
    return $content . $grok_disclaimer;
}

/**
 * === DC NEWS-ARTICLE LINK RESOLUTION (May 2026) ===
 *
 * Replaces functionality that previously required customers to install the
 * separate "MyCustomFunctions" plugin and hardcode their per-site key into
 * a hand-edited snippet. Now ships with Dynamic Post and self-configures
 * from the DC key the admin already pasted during "Install News & Tools".
 *
 * What it does:
 *  - Registers `dcarticleid` as a WordPress query var so URLs like
 *    /news-tools/news-article/?dcarticleid=2301 are parseable.
 *  - On the_content / widget_text, replaces `[DCARTICLELINK]` with the real
 *    DC article URL, including the article ID from the query var and the
 *    DC key from postmeta written at install time.
 *  - Also replaces `[DCS2CKEY]` standalone (used by the calculator JS at
 *    post_type_dynamic_post.php line 329 and other DC link templates).
 *
 * What it deliberately does NOT do:
 *  - It does not append $_GET to every permalink site-wide (the legacy
 *    snippet did this with add_filter('the_permalink', ...) which leaks
 *    query strings into RSS feeds, sitemaps, canonical URLs, and OG tags;
 *    bad for SEO and not actually needed for [DCARTICLELINK] resolution).
 *  - It does not load if the site never ran "Install News & Tools" (the
 *    DC key lookup returns empty and the filter is a no-op).
 *
 * Key resolution order (first hit wins):
 *  1. _dynamic_content_key postmeta on the current post being rendered
 *  2. _dynamic_content_key postmeta on any News & Tools page (cached as
 *     'dynamic_post_dc_key_cache' option after first lookup)
 *  3. Empty string - filter becomes a no-op
 */

add_action('init', 'dp_register_dcarticleid_query_var');
function dp_register_dcarticleid_query_var()
{
    global $wp;
    if (isset($wp) && method_exists($wp, 'add_query_var')) {
        $wp->add_query_var('dcarticleid');
    }
}

/**
 * Find the DC key the install flow captured at "Install News & Tools" time.
 * Cached site-wide via the 'dynamic_post_dc_key_cache' option so we don't
 * run a DB scan on every page render. Cache is invalidated whenever the
 * News Article page or any News & Tools child is updated (see the
 * action below).
 *
 * @return string DC key (e.g. 953BC993-2CF1-4D13-9540-A915FB863E4B)
 *                or empty string if "Install News & Tools" never ran.
 */
function dp_get_dc_key_for_links()
{
    // Per-request memoization to avoid the option lookup twice (the_content
    // and widget_text both run dp_filter_dc_link_placeholders).
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    // Site-wide cache - persists across page loads until manually cleared
    // by the dp_clear_dc_key_cache hook below.
    $opt = get_option('dynamic_post_dc_key_cache', null);
    if (is_string($opt) && $opt !== '') {
        $cached = $opt;
        return $cached;
    }

    // First check: the post being rendered (most common case - News Article
    // page itself or a News & Tools child page).
    $post_id = get_the_ID();
    if ($post_id) {
        $meta = get_post_meta($post_id, '_dynamic_content_key', true);
        if (is_string($meta) && $meta !== '') {
            update_option('dynamic_post_dc_key_cache', $meta, false);
            $cached = $meta;
            return $cached;
        }
    }

    // Fallback: scan postmeta for any page that has the key. Single
    // indexed query; result gets cached so we only do this once per site.
    global $wpdb;
    $found = $wpdb->get_var(
        "SELECT meta_value
         FROM {$wpdb->postmeta}
         WHERE meta_key = '_dynamic_content_key'
           AND meta_value != ''
         LIMIT 1"
    );
    if (is_string($found) && $found !== '') {
        update_option('dynamic_post_dc_key_cache', $found, false);
        $cached = $found;
        return $cached;
    }

    $cached = '';
    return $cached;
}

/**
 * Invalidate the DC key cache when a page that carries the key is updated
 * or deleted. Cheap; happens only on admin save actions, not on visitor
 * page loads.
 */
add_action('updated_post_meta', 'dp_maybe_clear_dc_key_cache', 10, 3);
add_action('deleted_post_meta', 'dp_maybe_clear_dc_key_cache', 10, 3);
add_action('added_post_meta',   'dp_maybe_clear_dc_key_cache', 10, 3);
function dp_maybe_clear_dc_key_cache($meta_id, $object_id, $meta_key)
{
    if ($meta_key === '_dynamic_content_key') {
        delete_option('dynamic_post_dc_key_cache');
    }
}

/**
 * Replace [DCARTICLELINK] and [DCS2CKEY] placeholders in post content
 * and widget text. Runs on every page so it short-circuits fast when
 * neither placeholder is present.
 */
add_filter('the_content', 'dp_filter_dc_link_placeholders');
add_filter('widget_text', 'dp_filter_dc_link_placeholders');
function dp_filter_dc_link_placeholders($content)
{
    if (!is_string($content) || $content === '') {
        return $content;
    }

    $has_articlelink = (strpos($content, '[DCARTICLELINK]') !== false);
    $has_dckey       = (strpos($content, '[DCS2CKEY]') !== false);

    if (!$has_articlelink && !$has_dckey) {
        return $content;
    }

    $dc_key = dp_get_dc_key_for_links();
    if ($dc_key === '') {
        // No key found - leave placeholders alone rather than producing
        // a broken URL. Admin will see literal [DCARTICLELINK] text and
        // know to (re)run "Install News & Tools" with their key.
        return $content;
    }

    if ($has_articlelink) {
        $article_id = get_query_var('dcarticleid');
        if (is_numeric($article_id) && (int) $article_id > 0) {
            $article_url = 'https://www.dynamicontent.net/dcv2/article.php?key=' . rawurlencode($dc_key)
                         . '&article=' . (int) $article_id;
            $content = str_replace('[DCARTICLELINK]', esc_url($article_url), $content);
        }
        // If dcarticleid is missing or non-numeric, leave the placeholder
        // alone. A visitor landing on /news-article/ without ?dcarticleid=
        // hasn't picked an article yet; rendering an arbitrary URL would
        // be wrong.
    }

    if ($has_dckey) {
        $content = str_replace('[DCS2CKEY]', $dc_key, $content);
    }

    return $content;
}
/* =====================================================================
 * Increment 1 (self-contained DC resizer): load the iframeResizer library.
 * The manual header/footer injection used to load this file and then run the
 * .iFrameSizer() init. add_iframe_resize_listener() (in post_type_dynamic_post.php)
 * already emits that init, but the LIBRARY it depends on was never loaded by the
 * plugin - so without the manual injection, .iFrameSizer() was undefined and the DC
 * iframes never resized. This loads the same DC-hosted file (version-matched to the
 * contentWindow companion the DC pages ship), jQuery declared as a dependency so WP
 * guarantees load order. Front-end only (wp_enqueue_scripts never fires in admin).
 * To go fully self-contained, drop that file into the plugin's /js folder and switch
 * $resizer_src to the commented line.
 * ===================================================================== */
if (!function_exists('dp_enqueue_dc_resizer_library')) {
    add_action('wp_enqueue_scripts', 'dp_enqueue_dc_resizer_library');
    function dp_enqueue_dc_resizer_library()
    {
        // Active: DC-hosted library (version-matched to the DC pages).
        $resizer_src = 'https://www.dynamicontent.net/js/jquery.iframeResizer1.min.js';
        // Bundled alternative (place file at <plugin>/js/jquery.iframeResizer1.min.js):
        // $resizer_src = plugins_url( 'js/jquery.iframeResizer1.min.js', __FILE__ );
        wp_enqueue_script('dp-iframe-resizer', $resizer_src, array('jquery'), '1.0.1', false);
    }
}
/* =====================================================================
 * Circuit breaker: detect a legacy "MyCustomFunctions" DC install and
 * surface a dismissible notice. Dynamic Post now ships the DC token
 * handling (dcarticleid query var + [DCARTICLELINK]/[DCS2CKEY] above) and
 * the resizer library (dp_enqueue_dc_resizer_library) itself, so the old
 * hand-installed snippet is redundant. Both running together is mostly
 * harmless (the substitutions are idempotent), EXCEPT the legacy snippet's
 * add_filter('the_permalink', 'filter_append_query_string'), which appends
 * $_GET to every permalink and leaks query strings into feeds/canonicals/
 * OG (bad for SEO). The snippet defines named functions, so we detect it
 * reliably and tell the admin they can remove it. We do NOT auto-remove
 * another author's code, and we do NOT suppress our own handling on this
 * signal (the snippet's presence does not prove the header/footer resizer
 * injection is also present, and the resizer init already guards against
 * double-binding regardless).
 * ===================================================================== */
if (!function_exists('dp_legacy_dc_functions_detected')) {
    function dp_legacy_dc_functions_detected()
    {
        return function_exists('filter_dcs2ckey')
            || function_exists('filter_dcarticleid')
            || function_exists('filter_append_query_string')
            || function_exists('add_dcarticleid_query_var');
    }
}

if (!function_exists('dp_legacy_dc_admin_notice')) {
    add_action('admin_notices', 'dp_legacy_dc_admin_notice');
    function dp_legacy_dc_admin_notice()
    {
        if (!current_user_can('manage_options')) { return; }
        if (!dp_legacy_dc_functions_detected()) { return; }
        if (get_user_meta(get_current_user_id(), 'dp_legacy_dc_notice_dismissed', true)) { return; }
        $dismiss = wp_nonce_url(add_query_arg('dp_dismiss_legacy_dc', '1'), 'dp_dismiss_legacy_dc');
        echo '<div class="notice notice-warning is-dismissible"><p><strong>Dynamic Post:</strong> '
           . 'a legacy Dynamic Content code snippet (the old <code>MyCustomFunctions</code> block) was '
           . 'detected on this site. Dynamic Post now handles that itself, so the snippet is redundant '
           . 'and can be removed. Note that its <code>the_permalink</code> filter appends query strings '
           . 'to every URL, which is bad for SEO. '
           . '<a href="' . esc_url($dismiss) . '">Dismiss this notice</a></p></div>';
    }
}

if (!function_exists('dp_dismiss_legacy_dc_notice')) {
    add_action('admin_init', 'dp_dismiss_legacy_dc_notice');
    function dp_dismiss_legacy_dc_notice()
    {
        if (!current_user_can('manage_options')) { return; }
        if (!isset($_GET['dp_dismiss_legacy_dc'])) { return; }
        if (!check_admin_referer('dp_dismiss_legacy_dc')) { return; }
        update_user_meta(get_current_user_id(), 'dp_legacy_dc_notice_dismissed', 1);
    }
}
/* =====================================================================
 * Elementor support: register the "Dynamic Content +" widget.
 *
 * The widget class lives in elementor-widget.php (plugin root) but was
 * never loaded or registered, so it never appeared in Elementor. This
 * wires it up the modern way:
 *   - require the file only when Elementor is actually present, so
 *     non-Elementor sites are unaffected and there is no fatal if the
 *     \Elementor\Widget_Base base class is missing;
 *   - register on 'elementor/widgets/register' (Elementor 3.5+ / 4.x);
 *   - fall back to the legacy 'widgets_registered' hook for any client
 *     still on Elementor < 3.5.
 * ===================================================================== */
function dp_register_elementor_widget($widgets_manager = null)
{
    // Only proceed if Elementor's widget base class is available.
    if (!class_exists('\Elementor\Widget_Base')) {
        return;
    }

    $widget_file = plugin_dir_path(__FILE__) . 'elementor-widget.php';
    if (!file_exists($widget_file)) {
        return;
    }
    require_once $widget_file;

    if (!class_exists('Dynamic_Content_Elementor_Widget')) {
        return;
    }

    // Elementor 3.5+ passes the widgets manager and expects register_widget_type().
    if (is_object($widgets_manager) && method_exists($widgets_manager, 'register')) {
        // 4.x: $widgets_manager->register( new Widget() )
        $widgets_manager->register(new Dynamic_Content_Elementor_Widget());
    } elseif (is_object($widgets_manager) && method_exists($widgets_manager, 'register_widget_type')) {
        // 3.5.x: $widgets_manager->register_widget_type( new Widget() )
        $widgets_manager->register_widget_type(new Dynamic_Content_Elementor_Widget());
    } elseif (class_exists('\Elementor\Plugin')
        && isset(\Elementor\Plugin::$instance)
        && isset(\Elementor\Plugin::$instance->widgets_manager)
        && method_exists(\Elementor\Plugin::$instance->widgets_manager, 'register_widget_type')) {
        // Legacy (< 3.5) 'widgets_registered' path: no manager argument is
        // passed, so reach it through the Elementor singleton.
        \Elementor\Plugin::$instance->widgets_manager->register_widget_type(new Dynamic_Content_Elementor_Widget());
    }
}
// Modern hook (Elementor 3.5+ / 4.x). Passes the widgets manager.
add_action('elementor/widgets/register', 'dp_register_elementor_widget');
// Back-compat hook (Elementor < 3.5). No argument; resolved via singleton above.
add_action('elementor/widgets/widgets_registered', 'dp_register_elementor_widget');

/* Make sure the widget's preserved [DCS2CKEY] / [DCARTICLELINK] placeholders
 * are swapped on Elementor-rendered output too. Elementor renders through its
 * own pipeline, which may not run the_content / widget_text, so the same
 * placeholder filter is attached to Elementor's frontend content. The filter
 * itself short-circuits when no placeholder is present and leaves placeholders
 * alone when no key is found (rule: never emit a broken URL). */
add_filter('elementor/frontend/the_content', 'dp_filter_dc_link_placeholders');

/*add_action( 'wp_head', 'update_if_free' );
function update_if_free()
{
    $class = new Post_Type_Dynamic_Post;
    $api_value = $class->get_api_type();
    if($api_value == 'Free API Key')
    {
    }
}*/
// Hook my above function to the pre_get_posts action
/*add_filter( 'pre_get_posts', 'my_modify_main_query' );
// My function to modify the main query object
function my_modify_main_query( $query )
{
    $current_month = date('n');
    $class = new Post_Type_Dynamic_Post;
    $json = $class->return_result();
    if ( is_home() )
    {
        if($json->message == 'Free API Key Articles')
        {
            // Run only on the homepage
            // Set up your argument array for WP_Query:
            $query->set('post_type', 'post');
            $query->set('order', 'DESC');
            $query->set('date_query', array(
                                                array(
                                                        'monthnum' => $current_month,
                                                     )
                                            )
                        );
        }
    }
    return $query;
}*/
add_action('wp_ajax_dynaDeactivatefinal', 'dynaDeactivatefinal');

function dynaDeactivatefinal() {

    // === CVE-2025-39522 SECURITY FIX (added in 5.04) ===
    // Prevents Subscriber+, Editor, etc. from accessing this action
    if ( ! check_ajax_referer('dynamic_post_nonce', 'nonce', false) || ! current_user_can('manage_options') ) {
        wp_send_json_error('Unauthorized access. You do not have permission to perform this action.');
    }
    // === END SECURITY FIX ===

    // ←←← YOUR ORIGINAL CODE STARTS HERE (unchanged) ←←←
    // === SECURITY HARDENING (May 2026, item #10): sanitize_text_field on
    // both POST values. They're concatenated into the deactivation email
    // body below; without sanitization, HTML payload from a privileged-but-
    // hostile admin (or any attacker who has compromised an admin session)
    // could inject markup into the outbound email. Nonce + capability
    // checks above already prevent unauthenticated abuse; this is
    // defense-in-depth. ===
    $reason     = isset($_POST['reason'])     ? sanitize_text_field( wp_unslash( $_POST['reason'] ) )     : '';
    $textReason = isset($_POST['textReason']) ? sanitize_text_field( wp_unslash( $_POST['textReason'] ) ) : '';
    if($reason != ''){
        $email = 'dynamicpost@service2client.com';
        $subject = 'Dynamic Content Plugin Deactivated';
        $body = '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
    <html xmlns="http://www.w3.org/1999/xhtml">     
    <head>
      <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
      <title>Dynamic Post</title>
      <style type="text/css">
      body {
       padding-top: 0 !important;
       padding-bottom: 0 !important;
       padding-top: 0 !important;
       padding-bottom: 0 !important;
       margin:0 !important;
       width: 100% !important;
       -webkit-text-size-adjust: 100% !important;
       -ms-text-size-adjust: 100% !important;
       -webkit-font-smoothing: antialiased !important;
     }
     .tableContent img {
       border: 0 !important;
       display: block !important;
       outline: none !important;
     }
     a{
      color:#382F2E;
    }
    p, h1{
      color:#382F2E;
      margin:0;
    }
    p{
      text-align:left;
      color:#999999;
      font-size:14px;
      font-weight:normal;
      line-height:19px;
    }
    a.link1{
      color:#382F2E;
    }
    a.link2{
      font-size:16px;
      text-decoration:none;
      color:#ffffff;
    }
    h2{
      text-align:left;
       color:#222222;
       font-size:19px;
      font-weight:normal;
    }
    div,p,ul,h1{
      margin:0;
    }
    .bgBody{
      background: #ffffff;
    }
    .bgItem{
      background: #ffffff;
    }

@media only screen and (max-width:480px)

{

table[class="MainContainer"], td[class="cell"]
    {
        width: 100% !important;
        height:auto !important;
    }
td[class="specbundle"]
    {
        width:100% !important;
        float:left !important;
        font-size:13px !important;
        line-height:17px !important;
        display:block !important;
        padding-bottom:15px !important;
    }

td[class="spechide"]
    {
        display:none !important;
    }
        img[class="banner"]
    {
              width: 100% !important;
              height: auto !important;
    }
        td[class="left_pad"]
    {
            padding-left:15px !important;
            padding-right:15px !important;
    }

}

@media only screen and (max-width:540px)
{

table[class="MainContainer"], td[class="cell"]
    {
        width: 100% !important;
        height:auto !important;
    }
td[class="specbundle"]
    {
        width:100% !important;
        float:left !important;
        font-size:13px !important;
        line-height:17px !important;
        display:block !important;
        padding-bottom:15px !important;
    }

td[class="spechide"]
    {
        display:none !important;
    }
        img[class="banner"]
    {
              width: 100% !important;
              height: auto !important;
    }
    .font {
        font-size:18px !important;
        line-height:22px !important;

        }
        .font1 {
        font-size:18px !important;
        line-height:22px !important;

        }
}
    </style>
<script type="colorScheme" class="swatch active">
{
    "name":"Default",
    "bgBody":"ffffff",
    "link":"382F2E",
    "color":"999999",
    "bgItem":"ffffff",
    "title":"222222"
}
</script>
  </head>
  <body paddingwidth="0" paddingheight="0"   style="padding-top: 0; padding-bottom: 0; padding-top: 0; padding-bottom: 0; background-repeat: repeat; width: 100% !important; -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; -webkit-font-smoothing: antialiased;" offset="0" toppadding="0" leftpadding="0">
    <table bgcolor="#ffffff" width="100%" border="0" cellspacing="0" cellpadding="0" class="tableContent" align="center"  style="font-family:Helvetica, Arial,serif;">
  <tbody>
    <tr>
      <td><table width="600" border="0" cellspacing="0" cellpadding="0" align="center" bgcolor="#ffffff" class="MainContainer">
  <tbody>
    <tr>
      <td><table width="100%" border="0" cellspacing="0" cellpadding="0">
  <tbody>
    <tr>
      <td valign="top" width="40">&nbsp;</td>
      <td><table width="100%" border="0" cellspacing="0" cellpadding="0">
  <tbody>
  <!-- =============================== Header ====================================== -->
    <tr>
        <td height="75" class="spechide"></td>

        <!-- =============================== Body ====================================== -->
    </tr>
    <tr>
      <td class="movableContentContainer " valign="top">
        <div class="movableContent" style="border: 0px; padding-top: 0px; position: relative;">
            <table width="100%" border="0" cellspacing="0" cellpadding="0">
  <tbody>
    <tr>
      <td height="35"></td>
    </tr>
    <tr>
      <td><table width="100%" border="0" cellspacing="0" cellpadding="0">
</table>
</td>
    </tr>
  </tbody>
</table>
        </div>
        <div class="movableContent" style="border: 0px; padding-top: 0px; position: relative;">
            <table width="100%" border="0" cellspacing="0" cellpadding="0" align="center">
                          <tr>
                            <td valign="top" align="center">
                              <div class="contentEditableContainer contentImageEditable">
                                <div class="contentEditable">
                                  <img src="images/line.png" width="251" height="43" alt="" data-default="placeholder" data-max-width="560">
                                </div>
                              </div>
                            </td>
                          </tr>
                        </table>
        </div>
        <div class="movableContent" style="border: 0px; padding-top: 0px; position: relative;">
            <table width="100%" border="0" cellspacing="0" cellpadding="0" align="center">
                          <tr><td height="55"></td></tr>
                          <tr>
                            <td align="left">
                              <div class="contentEditableContainer contentTextEditable">
                                <div class="contentEditable" align="center">
                                  <h2 >Plugin has been deactivated in a website</h2>
                                </div>
                              </div>
                            </td>
                          </tr>
                          <tr><td height="15"> </td></tr>
                          <tr>
                            <td align="left">
                              <div class="contentEditableContainer contentTextEditable">
                                <div class="contentEditable" align="center">
                                    <p>Website : '.get_site_url().'</p>
                                    <p>Date : '.date('Y-m-d').'</p>
                                    <p>Reason : '.$reason.'</p>
                                    <p>Reason Text: '.$textReason.'</p>
                                </div>
                              </div>
                            </td>
                          </tr>
                          <tr><td height="55"></td></tr>
                        </table>
        </div>
        <div class="movableContent" style="border: 0px; padding-top: 0px; position: relative;">
            <table width="100%" border="0" cellspacing="0" cellpadding="0">
  <tbody>
    <tr>
      <td height="65">
    </tr>
    <tr>
      <td  style="border-bottom:1px solid #DDDDDD;"></td>
    </tr>
    <tr><td height="25"></td></tr>
    <tr>
      <td><table width="100%" border="0" cellspacing="0" cellpadding="0">
  <tbody>
    <tr>

      <td valign="top" width="30" class="specbundle">&nbsp;</td>
      <td valign="top" class="specbundle"><table width="100%" border="0" cellspacing="0" cellpadding="0">

</table>
</td>
    </tr>
  </tbody>
</table>
</td>
    </tr>
    <tr><td height="88"></td></tr>
  </tbody>
</table>
        </div>

        <!-- =============================== footer ====================================== -->

      </td>
    </tr>
  </tbody>
</table>
</td>
      <td valign="top" width="40">&nbsp;</td>
    </tr>
  </tbody>
</table>
</td>
    </tr>
  </tbody>
</table>
</td>
    </tr>
  </tbody>
</table>
      </body>
      </html>';
        $headers = 'MIME-Version: 1.0'."\r\n";
        $headers.= 'Content-type: text/html; charset=iso-8859-1'."\r\n";
        wp_mail( $email, $subject, $body,$headers);
         if ( is_plugin_active(plugin_basename( __FILE__ )) ) {
            deactivate_plugins(plugin_basename( __FILE__ ),true);
             }
        $response = array('success'=>true,'emailsent' => true,'plugin' => 'deactivated');
    }
    else{
        $response = array('success'=>false,'email' => false,'plugin' => 'activated');
    }
    echo json_encode($response);
    wp_die();
}
/* =====================================================================
 * ADOPT DC PAGES (July 2026)
 *
 * The client report identifies "News & Tools" pages ONLY by the
 * _dynamic_content_key post meta - the recorder (dp_client_report_record_view)
 * returns early without it so nothing is ever written, and the report query
 * finds no pages so the Tools & Calculators slice reads 0. That meta is written
 * exclusively by the "Install News & Tools" flow, so sites where the Dynamic
 * Content links were pasted in by hand record no reads at all.
 *
 * The same meta drives dp_get_dc_key_for_links() ([DCARTICLELINK] / [DCS2CKEY])
 * and dp_wp_dc_install_parent_ids() (White Paper adoption exclusion).
 *
 * The scan is a content heuristic, so it WILL surface pages that are not really
 * Dynamic Content pages. Three levers, all reversible:
 *   - tick box  -> counts / stops counting (_dynamic_content_key)
 *   - Not a DC page -> also drops it from every future scan (_dp_dc_excluded)
 *   - Restore   -> undoes a dismissal
 * Each box starts at that page's CURRENT state, so nothing changes unless the
 * admin changes it and only the differences are submitted. _dp_dc_adopted marks
 * which keys this tool added, so installer-created pages are labelled apart.
 *
 * Only ever writes/deletes meta on pages the admin explicitly acts on. Never
 * creates, edits, moves or deletes a page, and never touches article content.
 * ===================================================================== */

if ( ! defined( 'DP_ADOPT_DC_MARKERS' ) ) {
    define( 'DP_ADOPT_DC_MARKERS', 's2ccontentframe|dynamicontent.net/dcv2/|[DCS2CKEY]|[DCARTICLELINK]|dchomeframe|S2Cdcframe' );
}

if ( ! function_exists( 'dp_adopt_dc_find_candidates' ) ) {
    function dp_adopt_dc_find_candidates() {
        global $wpdb;
        $markers = explode( '|', DP_ADOPT_DC_MARKERS );
        $where   = array();
        $params  = array();
        foreach ( $markers as $m ) {
            $where[]  = 'post_content LIKE %s';
            $params[] = '%' . $wpdb->esc_like( $m ) . '%';
        }
        $sql = "SELECT ID, post_title FROM {$wpdb->posts}
                WHERE post_type = 'page' AND post_status = 'publish'
                AND ( " . implode( ' OR ', $where ) . " )
                ORDER BY post_title ASC LIMIT 300";
        $rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ) );
        if ( ! is_array( $rows ) ) { return array(); }
        $out = array();
        foreach ( $rows as $r ) {
            $pid = (int) $r->ID;
            if ( get_post_meta( $pid, '_dynamic_post_json_ld', true ) === '1' ) { continue; }
            $out[] = array(
                'id'        => $pid,
                'title'     => $r->post_title !== '' ? $r->post_title : '(no title)',
                'counted'   => ( (string) get_post_meta( $pid, '_dynamic_content_key', true ) !== '' ),
                'adopted'   => ( get_post_meta( $pid, '_dp_dc_adopted', true ) === '1' ),
                'dismissed' => ( get_post_meta( $pid, '_dp_dc_excluded', true ) === '1' ),
                'url'       => get_permalink( $pid ),
            );
        }
        return $out;
    }
}

if ( ! function_exists( 'dp_adopt_dc_scan' ) ) {
    add_action( 'wp_ajax_dp_adopt_dc_scan', 'dp_adopt_dc_scan' );
    function dp_adopt_dc_scan() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( 'Unauthorized', 403 ); }
        check_ajax_referer( 'dp_adopt_dc_nonce', 'nonce' );
        wp_send_json_success( array( 'pages' => dp_adopt_dc_find_candidates() ) );
    }
}

if ( ! function_exists( 'dp_adopt_dc_dismiss' ) ) {
    add_action( 'wp_ajax_dp_adopt_dc_dismiss', 'dp_adopt_dc_dismiss' );
    function dp_adopt_dc_dismiss() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( 'Unauthorized', 403 ); }
        check_ajax_referer( 'dp_adopt_dc_nonce', 'nonce' );

        $pid     = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
        $dismiss = isset( $_POST['dismiss'] ) && $_POST['dismiss'] === '1';
        if ( $pid <= 0 ) { wp_send_json_error( 'Bad page id.' ); }

        $allowed = array();
        foreach ( dp_adopt_dc_find_candidates() as $c ) { $allowed[ (int) $c['id'] ] = true; }
        if ( ! isset( $allowed[ $pid ] ) ) { wp_send_json_error( 'Page not in scan results.' ); }

        if ( $dismiss ) {
            // Flagged "not a Dynamic Content page": stop counting it and keep it
            // out of future scans. Content untouched; fully reversible via Restore.
            update_post_meta( $pid, '_dp_dc_excluded', '1' );
            delete_post_meta( $pid, '_dynamic_content_key' );
            delete_post_meta( $pid, '_dp_dc_adopted' );
        } else {
            delete_post_meta( $pid, '_dp_dc_excluded' );
        }
        delete_option( 'dynamic_post_dc_key_cache' );
        wp_send_json_success( array( 'id' => $pid, 'dismissed' => $dismiss ? 1 : 0 ) );
    }
}

if ( ! function_exists( 'dp_adopt_dc_commit' ) ) {
    add_action( 'wp_ajax_dp_adopt_dc_commit', 'dp_adopt_dc_commit' );
    function dp_adopt_dc_commit() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( 'Unauthorized', 403 ); }
        check_ajax_referer( 'dp_adopt_dc_nonce', 'nonce' );

        $add_ids    = isset( $_POST['add_ids'] )    ? (array) $_POST['add_ids']    : array();
        $remove_ids = isset( $_POST['remove_ids'] ) ? (array) $_POST['remove_ids'] : array();
        if ( empty( $add_ids ) && empty( $remove_ids ) ) { wp_send_json_error( 'Nothing to change.' ); }

        $dc_key = isset( $_POST['dc_key'] ) ? sanitize_text_field( wp_unslash( $_POST['dc_key'] ) ) : '';
        if ( ! empty( $add_ids ) && $dc_key === '' ) { wp_send_json_error( 'No Dynamic Content Key provided.' ); }

        // Dismissed pages are excluded, so a stale id list can never re-stamp one.
        $allowed = array();
        foreach ( dp_adopt_dc_find_candidates() as $c ) {
            if ( empty( $c['dismissed'] ) ) { $allowed[ (int) $c['id'] ] = true; }
        }

        $added = 0; $removed = 0;
        foreach ( $add_ids as $raw ) {
            $pid = (int) $raw;
            if ( $pid <= 0 || ! isset( $allowed[ $pid ] ) ) { continue; }
            update_post_meta( $pid, '_dynamic_content_key', $dc_key );
            update_post_meta( $pid, '_dp_dc_adopted', '1' );
            $added++;
        }
        foreach ( $remove_ids as $raw ) {
            $pid = (int) $raw;
            if ( $pid <= 0 || ! isset( $allowed[ $pid ] ) ) { continue; }
            delete_post_meta( $pid, '_dynamic_content_key' );
            delete_post_meta( $pid, '_dp_dc_adopted' );
            $removed++;
        }
        delete_option( 'dynamic_post_dc_key_cache' );
        wp_send_json_success( array( 'added' => $added, 'removed' => $removed ) );
    }
}

if ( ! function_exists( 'dp_adopt_dc_ui' ) ) {
    add_action( 'admin_footer', 'dp_adopt_dc_ui' );
    function dp_adopt_dc_ui() {
        if ( ! current_user_can( 'manage_options' ) ) { return; }
        if ( ! isset( $_GET['page'] ) || $_GET['page'] !== 'dynamic_post' ) { return; }
        $nonce = wp_create_nonce( 'dp_adopt_dc_nonce' );
        ?>
        <script type="text/javascript">
        jQuery(function($){
            if (!$('#installDynamicContentBtn').length) { return; }
            var DPNONCE = '<?php echo esc_js( $nonce ); ?>';
            var dpPages = [], dpShowDismissed = false;

            $('#install-status').after(''
              // The plugin admin CSS hides ALL bare checkboxes (dc-style.css:
              // input[type=checkbox]{display:none !important;}) because its own
              // settings toggles use custom-control markup with an indicator span.
              // This table uses BARE checkboxes, so that global rule made the Count
              // boxes invisible (present + functional, just not drawn). Re-show ONLY
              // these boxes with a scoped, higher-specificity !important override.
              + '<style>#dpAdoptDCWrap input[type=checkbox].dpAdoptChk{display:inline-block !important;vertical-align:middle;margin:0;width:auto;height:auto;}</style>'
              + '<div id="dpAdoptDCWrap" style="margin-top:18px;padding:14px;border:1px solid #ccd0d4;border-radius:4px;background:#fff;">'
              + '<strong>Already set up Dynamic Content by hand?</strong>'
              + '<p class="description" style="margin:6px 0 10px 0;">Pages built manually are missing the marker the Client Report counts. This search looks for Dynamic Content code in the page, so it can turn up pages that are not really Dynamic Content pages &mdash; use <em>Not a DC page</em> to drop those from the list for good. Tick boxes control counting only; page content is never changed and every action here can be undone.</p>'
              + '<button type="button" id="dpAdoptDCScan" class="button">Find Dynamic Content pages</button> '
              + '<span id="dpAdoptDCStatus" style="margin-left:10px;font-weight:bold;"></span>'
              + '<div id="dpAdoptDCList" style="margin-top:12px;"></div>'
              + '</div>');

            function esc(t){ return $('<div>').text(t).html(); }
            // Status is echoed to the span by the Scan button AND the one beside
            // Apply changes - with a long list the top one scrolls out of view,
            // which made Apply look like it did nothing.
            // The bottom status span lives INSIDE #dpAdoptDCList, which render()
            // rebuilds after every save - that wiped the confirmation the instant
            // it appeared. Remember the last message so render() can re-apply it.
            var dpLastMsg = '';
            function say(msg){ dpLastMsg = msg; $('#dpAdoptDCStatus, #dpAdoptDCStatus2').html(msg); }
            // Live count on the button so it is obvious whether anything will happen.
            function dpDiff(){
                var add = [], rem = [];
                $('.dpAdoptChk').each(function(){
                    var was = $(this).data('was') == 1, now = this.checked;
                    if (now && !was) { add.push(this.value); }
                    if (!now && was) { rem.push(this.value); }
                });
                return { add: add, rem: rem };
            }
            function dpRefreshBtn(){
                var d = dpDiff(), n = d.add.length + d.rem.length;
                $('#dpAdoptDCGo').text(n ? 'Apply changes (' + n + ')' : 'Apply changes')
                                 .toggleClass('button-primary', n > 0);
            }
            $(document).on('change', '.dpAdoptChk', dpRefreshBtn);

            function render(){
                var shown = [], hidden = 0, i;
                for (i=0;i<dpPages.length;i++){
                    if (dpPages[i].dismissed && !dpShowDismissed) { hidden++; continue; }
                    shown.push(dpPages[i]);
                }
                if (!dpPages.length){ $('#dpAdoptDCList').html('<p style="color:#666;">No Dynamic Content pages found.</p>'); return; }
                var h = '<p style="margin:0 0 6px 0;"><a href="#" id="dpAdoptAll">Tick all</a> &nbsp;|&nbsp; <a href="#" id="dpAdoptNone">Untick all</a>';
                if (hidden || dpShowDismissed){
                    h += ' &nbsp;|&nbsp; <a href="#" id="dpAdoptToggleDismissed">'
                       + (dpShowDismissed ? 'Hide dismissed' : 'Show dismissed (' + hidden + ')') + '</a>';
                }
                h += '</p><table class="widefat striped" style="max-width:900px;"><thead><tr>'
                   + '<th style="width:28px;">Count</th><th>Page</th><th style="width:200px;">Current status</th><th style="width:130px;"></th>'
                   + '</tr></thead><tbody>';
                for (i=0;i<shown.length;i++){
                    var p = shown[i], st, act;
                    if (p.dismissed) {
                        st  = '<span style="color:#999;">Dismissed &mdash; not a DC page</span>';
                        act = '<button type="button" class="button button-small dpAdoptRestore" data-id="'+p.id+'">Restore</button>';
                    } else {
                        if (p.counted && p.adopted) { st = '<span style="color:#28a745;">Counted</span> <em style="color:#777;">(added here)</em>'; }
                        else if (p.counted)         { st = '<span style="color:#28a745;">Counted</span> <em style="color:#777;">(from DP install)</em>'; }
                        else                        { st = '<span style="color:#777;">Not counted</span>'; }
                        act = '<button type="button" class="button button-small dpAdoptDismiss" data-id="'+p.id+'">Not a DC page</button>';
                    }
                    h += '<tr'+(p.dismissed?' style="opacity:.6;"':'')+'>'
                       + '<td>'+(p.dismissed ? '' : '<input type="checkbox" class="dpAdoptChk" value="'+p.id+'" data-was="'+(p.counted?'1':'0')+'"'+(p.counted?' checked':'')+'>')+'</td>'
                       + '<td><a href="'+p.url+'" target="_blank" rel="noopener">'+esc(p.title)+'</a></td>'
                       + '<td>'+st+'</td><td>'+act+'</td></tr>';
                }
                h += '</tbody></table><p style="margin-top:10px;">'
                   + '<button type="button" id="dpAdoptDCGo" class="button button-primary">Apply changes</button> '
                   + '<span id="dpAdoptDCStatus2" style="margin-left:10px;font-weight:bold;"></span>'
                   + '<br><span class="description">Tick a page to start counting it, untick one to stop, then click Apply changes. Only the boxes you change are submitted.</span></p>';
                $('#dpAdoptDCList').html(h);
                dpRefreshBtn();
                if (dpLastMsg) {
                    $('#dpAdoptDCStatus2').html(dpLastMsg)
                        .css('background','#fff8c4').delay(1800).queue(function(n){ $(this).css('background',''); n(); });
                }
            }

            function scan(cb){
                $.post(ajaxurl, { action:'dp_adopt_dc_scan', nonce:DPNONCE })
                 .done(function(r){
                    if (!r || !r.success) { $('#dpAdoptDCStatus').html('<span style="color:red;">Scan failed.</span>'); return; }
                    dpPages = r.data.pages || [];
                    render();
                    if (cb) { cb(); }
                 })
                 .fail(function(){ $('#dpAdoptDCStatus').html('<span style="color:red;">Error contacting server</span>'); });
            }

            $('#dpAdoptDCScan').on('click', function(){
                var $b = $(this).prop('disabled', true).text('Scanning...');
                $('#dpAdoptDCStatus').html(''); $('#dpAdoptDCList').html('');
                scan(function(){ $b.prop('disabled', false).text('Find Dynamic Content pages'); });
                setTimeout(function(){ $b.prop('disabled', false).text('Find Dynamic Content pages'); }, 8000);
            });

            $(document).on('click', '#dpAdoptAll',  function(e){ e.preventDefault(); $('.dpAdoptChk').prop('checked', true); dpRefreshBtn(); });
            $(document).on('click', '#dpAdoptNone', function(e){ e.preventDefault(); $('.dpAdoptChk').prop('checked', false); dpRefreshBtn(); });
            $(document).on('click', '#dpAdoptToggleDismissed', function(e){ e.preventDefault(); dpShowDismissed = !dpShowDismissed; render(); });

            function setDismiss(id, flag, $btn){
                $btn.prop('disabled', true);
                $.post(ajaxurl, { action:'dp_adopt_dc_dismiss', nonce:DPNONCE, id:id, dismiss: flag ? '1' : '0' })
                 .done(function(r){
                    if (r && r.success) {
                        say('<span style="color:green;">'+(flag ? 'Dismissed &mdash; it will stay out of the list.' : 'Restored to the list.')+'</span>');
                        scan();
                    } else {
                        $btn.prop('disabled', false);
                        say('<span style="color:red;">'+((r&&r.data)?r.data:'Failed.')+'</span>');
                    }
                 })
                 .fail(function(){ $btn.prop('disabled', false); say('<span style="color:red;">Error contacting server</span>'); });
            }

            $(document).on('click', '.dpAdoptDismiss', function(){
                setDismiss($(this).data('id'), true, $(this));
            });
            $(document).on('click', '.dpAdoptRestore', function(){
                setDismiss($(this).data('id'), false, $(this));
            });

            $(document).on('click', '#dpAdoptDCGo', function(){
                var d = dpDiff(), add = d.add, rem = d.rem;
                if (!add.length && !rem.length) { say('<span style="color:#777;">Nothing ticked or unticked yet &mdash; tick a page first, then Apply.</span>'); return; }
                var key = $('#dynamic_content_key').val() ? $('#dynamic_content_key').val().trim() : '';
                if (add.length && !key) { say('<span style="color:red;">Enter your Dynamic Content Key in the field above first.</span>'); return; }
                if (rem.length && !window.confirm('Stop counting ' + rem.length + ' page(s)? This only removes the report marker - page content is not changed.')) { return; }
                var $g = $(this).prop('disabled', true).text('Working...');
                $.post(ajaxurl, { action:'dp_adopt_dc_commit', nonce:DPNONCE, dc_key:key, add_ids:add, remove_ids:rem })
                 .done(function(r){
                    $g.prop('disabled', false).text('Apply changes');
                    if (r && r.success) {
                        say('<span style="color:green;">Done &mdash; '+r.data.added+' added, '+r.data.removed+' removed.</span>');
                        scan();
                    } else {
                        say('<span style="color:red;">'+((r&&r.data)?r.data:'Failed.')+'</span>');
                    }
                 })
                 .fail(function(){
                    $g.prop('disabled', false).text('Apply changes');
                    say('<span style="color:red;">Error contacting server</span>');
                 });
            });
        });
        </script>
        <?php
    }
}