<?php
// Prevent direct file access — this template is only loaded from within the admin page.
if ( ! defined( 'ABSPATH' ) ) { exit; }
// === SECURITY/OBSERVABILITY HARDENING (May 2026, item #10): see header
// of wp_plugin_dynamic_post.php for rationale. ===
if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
    error_reporting(0);
}
include_dynamic_post_scripts_for_backend();
/*start from*/
$class = new Post_Type_Dynamic_Post;
// === RESTORED: Yesterday's working logic for ALL categories (current + past months) ===
$api_type = $class->get_api_type();
if ($api_type === 'Full API Key') {
    $json_full = $class->return_result_full(); // ALL categories
    $json = $class->return_result(); // CURRENT month only for article titles
} else {
    $json_full = $class->return_result();
    $json = $class->return_result();
}

// === MINIMAL SAFETY GUARD (moved earlier - fixes Free API critical error on PHP 8.3) ===
if (!is_object($json_full) || empty($json_full) || !isset($json_full->articlelistnewarray)) {
    $json_full = (object) ['articlelistnewarray' => [], 'shortcodelist' => []];
}
if (!is_object($json) || empty($json) || !isset($json->message)) {
    $json = (object) [
        'message' => '',
        'articlelistnewarray' => [],
        'articlelist' => [],
        'shortcodelist' => [],
        'timeout_message' => ''
    ];
}
// === TEMPLATE-SAFETY-FIX-1 (May 2026): additive stubbing for preserved error objects ===
// The guards above replace $json / $json_full wholesale only when their
// primary property is missing (->articlelistnewarray and ->message respectively).
// After DASHBOARD-FIX-1 (May 2026), return_result() preserves API error
// responses — those DO have ->message but typically LACK ->articlelistnewarray
// and ->shortcodelist. The wholesale-replace check on ->message doesn't fire,
// so the error object passes through. Downstream foreach($json->articlelistnewarray)
// would then fatal on PHP 8+ with "foreach() argument must be of type array|object".
//
// Additive stubbing fills in the missing array properties WITHOUT disturbing
// ->message (which the grace banner and Status Dashboard read for context).
if (is_object($json_full)) {
    if (!isset($json_full->articlelistnewarray)) { $json_full->articlelistnewarray = []; }
    if (!isset($json_full->shortcodelist))       { $json_full->shortcodelist = []; }
}
if (is_object($json)) {
    if (!isset($json->articlelistnewarray)) { $json->articlelistnewarray = []; }
    if (!isset($json->articlelist))         { $json->articlelist = []; }
    if (!isset($json->shortcodelist))       { $json->shortcodelist = []; }
    if (!isset($json->timeout_message))     { $json->timeout_message = ''; }
}

// === v8.3.2: ROBUST Grok xAI key extraction (now safe for Free API) ===
$grok_key = '';
if (isset($json_full->grok_ai_api_key) && !empty($json_full->grok_ai_api_key)) {
    $grok_key = trim($json_full->grok_ai_api_key);
} elseif (isset($json->grok_ai_api_key) && !empty($json->grok_ai_api_key)) {
    $grok_key = trim($json->grok_ai_api_key);
}

if ($grok_key && strpos($grok_key, 'xai-') === 0) {
    $class->save_grok_ai_key($grok_key);
}
// Make status visible on Grok tab
$grok_key_status = $grok_key ? '✅ Grok xAI key detected and saved securely (' . strlen($grok_key) . ' chars)' : '⚠️ No Grok key found in API JSON';
/*start from*/
// === MINIMAL SAFETY GUARD (required for Free API stability) ===
if (!is_object($json_full) || empty($json_full) || !isset($json_full->articlelistnewarray)) {
    $json_full = (object) ['articlelistnewarray' => [], 'shortcodelist' => []];
}
if (!is_object($json) || empty($json) || !isset($json->message)) {
    $json = (object) [
        'message' => '',
        'articlelistnewarray' => [],
        'articlelist' => [],
        'shortcodelist' => [],
        'timeout_message' => ''
    ];
}
// === TEMPLATE-SAFETY-FIX-1 (May 2026): additive stubbing — see top of file ===
if (is_object($json_full)) {
    if (!isset($json_full->articlelistnewarray)) { $json_full->articlelistnewarray = []; }
    if (!isset($json_full->shortcodelist))       { $json_full->shortcodelist = []; }
}
if (is_object($json)) {
    if (!isset($json->articlelistnewarray)) { $json->articlelistnewarray = []; }
    if (!isset($json->articlelist))         { $json->articlelist = []; }
    if (!isset($json->shortcodelist))       { $json->shortcodelist = []; }
    if (!isset($json->timeout_message))     { $json->timeout_message = ''; }
}
$api_timeout = false;
$timeout_msg = '';
if (isset($json->timeout_message) && $json->timeout_message) {
    $api_timeout = true;
    $timeout_msg = $json->timeout_message;
}
$date = date("d");
$time = new DateTime('now', new DateTimeZone('Asia/Kolkata'));
$time_format = $time->format('h:i:s a m/d/Y');
$get_12_hour_time = date('h:i A', strtotime($time_format));
// v5.21 Helper – get local post version from WP DB
function dp_get_local_post_version($dp_id) {
    global $wpdb;
    if (empty($dp_id)) return false;
    $post_id = $wpdb->get_var($wpdb->prepare(
        "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = 'dynamicpost_id' AND meta_value = %s LIMIT 1",
        $dp_id
    ));
    if ($post_id) {
        return get_post_meta($post_id, 'post_version', true);
    }
    return false;
}
// === RESTORED: Previous working SAVED_CATS logic that fixed "What's New in Technology" ===
$saved_cats = get_option('saved_cats');
if (is_string($saved_cats)) {
    $saved_cats = array($saved_cats);
} elseif (!is_array($saved_cats)) {
    $saved_cats = array();
} elseif (isset($saved_cats[0]) && is_array($saved_cats[0])) {
    $saved_cats = $saved_cats[0];
}
// Extra normalization (this was part of the version that worked)
$saved_cats = array_map('trim', array_filter(array_map('strval', $saved_cats)));
// Ensure all items are strings, trimmed, and clean
$saved_cats = array_map('trim', array_filter(array_map('strval', $saved_cats)));
// NEW: Load category counts (API + Blog) – updated only on manual actions or monthly auto
$category_counts = get_option('dynamic_post_category_counts', array());
// === NEW COLOR LOGIC (Post Articles button + API numbers) ===
$all_api_one_or_zero = true;
if ($api_type === 'Full API Key' && !empty($category_counts)) {
    foreach ($category_counts as $c) {
        $api_val = (int)($c['api'] ?? 0);
        if ($api_val > 1) {
            $all_api_one_or_zero = false;
            break;
        }
    }
}
$button_color_class = $all_api_one_or_zero ? 'button-green' : 'button-blue';
?>
<style>
.button-green {
    background-color: #28a745 !important;
    color: #ffffff !important;
    border-color: #28a745 !important;
}
/* === POST-ARTICLES BUTTON FIX (June 2026): force the "Post <Month>" button
   (#refreshButton) green with white text in ALL states, on BOTH Free and Full
   API. Previously Full API assigned the class "button-blue", which has no CSS
   definition, so the button fell back to an orange base style; and the
   click / processing (disabled / loading) state rendered an orange background
   with hard-to-read gray text on both tiers. Targeting the element ID with
   !important covers every interactive state regardless of the
   button-green / button-blue class the PHP assigns, so no PHP change is needed.
   White text on green stays legible during the "Processing articles..."
   loading state too. === */
#refreshButton,
#refreshButton:link,
#refreshButton:visited,
#refreshButton:active,
#refreshButton:focus:active,
#refreshButton:disabled,
#refreshButton[disabled],
#refreshButton.disabled {
    background-color: #28a745 !important;
    background-image: none !important;
    border-color: #1e7e34 !important;
    color: #ffffff !important;
    text-shadow: none !important;
    box-shadow: none !important;
    opacity: 1 !important;
}
#refreshButton:hover,
#refreshButton:focus {
    background-color: #218838 !important;
    background-image: none !important;
    border-color: #1e7e34 !important;
    color: #ffffff !important;
    text-shadow: none !important;
    box-shadow: none !important;
    opacity: 1 !important;
}
/* === v7.03: Gray out ONLY the 5 Full-only settings === */
.dynamic-post-free-gray .custom-control.custom-checkbox,
.dynamic-post-free-gray input[type="checkbox"] {
    opacity: 0.6;
    pointer-events: none;
}
.dynamic-post-free-gray label {
    color: #666;
}
/* === v7.03: Strong override for Terms of Service and Auto Posting toggles === */
.dynamic-post-free-gray .dp-ungray-row input[type="checkbox"],
.dynamic-post-free-gray .dp-ungray-row label {
    opacity: 1 !important;
    pointer-events: auto !important;
    color: inherit !important;
}
.pluging-type.api-key-msg {
    padding: 8px 12px !important;
    min-height: 30px !important;
    line-height: 1.4 !important;
    display: inline-block !important;
}
/* === FINAL FIX: Remove WordPress footer from Dynamic Post settings page only === */
#wpfooter { display: none !important; }
</style>
<div class="main-plugin-container dynamic-post-admin">     
    <?php
    // === Low-memory notice REMOVED (July 2026): superseded by the Memory Scan
    // (Dynamic Post → Memory Scan) — three-metric verdict, escalating banner,
    // WP_MEMORY_LIMIT check, and proactive admin notice. ===
    // === NEW: CLEAR NOTICE FOR SITES WITH DISABLE_WP_CRON (v8.6.4) ===
    if (defined('DISABLE_WP_CRON') && DISABLE_WP_CRON) {
        echo '<div class="notice notice-error"><p><strong>⚠️ WP-CRON is disabled on this site.</strong><br>
        Dynamic Post monthly auto-retrieval will not run automatically.<br>
        Please add this line to your server cron (once per day):<br>
        <code>wget -q -O - ' . esc_url(home_url('/wp-cron.php')) . ' >/dev/null 2>&1</code><br>
        Or contact your host to set up a real cron job that calls wp-cron.php daily.</p></div>';
    }
    ?>
        <div class="wrap">
            <div class="dp-section">
                <div class="row">
                    <div class="col-md-12">
                        <div class="dp-logo">
                            <img src="<?php echo esc_url( plugins_url( 'assets/dp-logo.png', dirname(__FILE__) ) );?> ">
                        </div>
                    </div>
                </div>
                <?php if(isset($json->timeout_message) && $json->timeout_message) { ?>
                <div class="row">
                    <div class="alert-message alert-message-info">
                        <h5>Important</h5>
                    <div><strong><?php echo esc_html($json->timeout_message);?></strong></div>
                    </div>
                </div>
            <?php } ?>
                <div class="row">
                    <div class="col-md-12">
                        <div class="clearfix"></div>
                        <style>
                          /* Sticky tab nav (dashboard polish, v9.11.x): keeps the 7-tab bar pinned
                             while scrolling the long settings page. CSS-only — does not touch the
                             form, Settings API, or any option. Offset clears the WP admin toolbar. */
                          .dynamic-post-admin .nav-tabs.tabtop {
                            position: -webkit-sticky;
                            position: sticky;
                            top: 32px;            /* height of the WP admin bar on desktop */
                            z-index: 100;
                            background: #fff;      /* opaque so scrolled content doesn't show through */
                            margin-bottom: 0;
                            box-shadow: 0 2px 4px rgba(0,0,0,0.06);
                          }
                          @media screen and (max-width: 782px) {
                            .dynamic-post-admin .nav-tabs.tabtop { top: 46px; } /* taller admin bar on mobile */
                          }
                          /* Safety: if a parent ever has overflow set, sticky silently fails — this
                             keeps the bar usable (non-sticky) rather than broken in that case. */
                        </style>
                        <ul class="nav nav-tabs tabtop">
                            <li class="active"> <a href="#common-settings" data-toggle="tab"> Blog Settings </a> </li>
                            <li> <a href="#article-settings" data-toggle="tab"> Category Posting Settings</a> </li>
                            <li> <a href="#linkmaster" data-toggle="tab"> Linkmaster (SEO)</a> </li>
                            <li> <a href="#areas-of-service" data-toggle="tab"> Areas of Service (SEO)</a> </li>
                            <li> <a href="#white-papers" data-toggle="tab"> White Papers</a> </li>
                            <li> <a href="#how-to-use-shortcode" data-toggle="tab"> How to use shortcode</a> </li>
                            <li> <a href="#grok-ai-writer" data-toggle="tab"> AI Content Writer (SEO)</a> </li>
                            <li> <a href="#system-health" data-toggle="tab"> DP Health | FAQ Magic</a> </li>
                        </ul>

                        <div class="tab-content margin-tops margin-bottoms">
                            <div class="tab-pane active fade in" id="common-settings">
                                <div class="col-md-12">
                                    <!-- === Three-tab docs refresh (May 2026, v8.9) === -->
                                    <!-- Rewritten for conciseness. Reflects features added in
                                         changes #14-19: reading-time badge, single disclaimer
                                         enforcement, ADA wrapper, print button, lazy-loading,
                                         Find Similar Articles, Talk to a Professional CTA,
                                         Ask Grok One Question. Old copy preserved in git history
                                         if needed. -->
                                    <h4>Blog Settings</h4>
                                    <p><strong>Setup:</strong> Enter your Dynamic Content API Key (Free or Full) and click <kbd>Save Changes</kbd>. On Full API, your xAI Grok key arrives automatically in the API JSON response.</p>

                                    <h4>Automatic Article Retrieval</h4>
                                    <p>Each month on the 2nd at ~11:55 PM server time, the plugin pulls that month's articles from Dynamic Content for every category you've selected on the <strong>Category Posting Settings</strong> tab. Your category selections persist between months.</p>

                                    <h4>Reader Features (auto-enabled on every Dynamic Content article)</h4>
                                    <ul>
                                        <li><strong>Reading-time badge</strong> — small "⏱ X min read" indicator at the top of each article.</li>
                                        <li><strong>Print button</strong> — formats a clean printer-friendly version with logo, title, date, and disclaimer.</li>
                                        <li><strong>Find Similar Articles</strong> — readers click a button at the bottom of each article, type a keyword, and see up to 3 matching articles from your blog.</li>
                                        <li><strong>Talk to a Professional</strong> — conversion CTA shown after Find Similar results. Links to the URL configured below (or auto-detects <kbd>/contact-us/</kbd> or <kbd>/contact/</kbd>).</li>
                                        <li><strong>Ask Grok One Question</strong> (Full API only) — readers can ask one question about the article topic; Grok returns a brief paragraph plus AI disclaimer. Rate-limited 3 per IP per day, 50 per site per month.</li>
                                        <li><strong>Lazy-loading images</strong> + <strong>ADA-friendly markup</strong> applied automatically.</li>
                                    </ul>

                                    <h4>Admin Controls (Status Dashboard)</h4>
                                    <ul>
                                        <li><strong>Refresh RSS Now</strong> — re-runs RSS imports without waiting for cron.</li>
                                        <li><strong>Ask Grok Status</strong> (Full API) — live monthly usage count and circuit-breaker state.</li>
                                        <li><strong>Reset Ask Grok Limits $5</strong> — wipes per-IP and monthly counters. The "$5" suffix is a billing reminder.</li>
                                    </ul>

                                    <h4>RSS Feeds</h4>
                                    <p>Add up to 5 external RSS URLs. Plugin pulls current-month articles only with per-feed Weekly/Monthly frequency + 1-10 article limit. Images hot-link by default (or save locally per-feed). RSS feeds can be mapped only to your own categories — Dynamic Content categories are excluded to prevent duplicates.</p>

                                    <h4>Need Help?</h4>
                                    <p><a href="https://helpdesk.service2client.com/kb/a67/dynamic-post-plugin.aspx" target="_blank"><strong>Submit a support ticket</strong></a></p>
                                    <p><a href="https://helpdesk.service2client.com/kb/a67/dynamic-post-plugin.aspx" target="_blank"><strong>Help File</strong></a></p>

                                    <div class="notice notice-info">
                                        <p><strong>ADA Compliance:</strong> The plugin automatically adds image alt text and semantic markup. For older archives, delete those articles and re-run <strong>Post From Start Date</strong> (Full API) to apply the current ADA-friendly formatting.</p>
                                    </div>
                                </div>
                            </div>
                            <div class="tab-pane fade" id="article-settings">
                                <div class="col-md-12">
                                    <!-- === Three-tab docs refresh (May 2026, v8.9) === -->
                                    <h4>Category Posting Settings</h4>
                                    <p>Select the categories you want active. Selections persist for the monthly auto-run and across page reloads.</p>

                                    <h4>Manual Actions</h4>
                                    <ul>
                                        <li><kbd>Post Articles</kbd> — pulls the current month for selected categories. Works on Free and Full API.</li>
                                        <li><kbd>Post From Start Date</kbd> — Full API only. Pulls every month from your subscription start date forward. Skips articles you've moved to trash. Replaces older versions when a newer version exists. Can take 1-2 minutes for large archives.</li>
                                    </ul>

                                    <h4>Table Columns</h4>
                                    <ul>
                                        <li><strong>Articles</strong> — current month's article titles (or "No article this month")</li>
                                        <li><strong>Start Date</strong> — when this category first became available on your subscription</li>
                                        <li><strong>API</strong> — articles available from the Dynamic Content API</li>
                                        <li><strong>Blog</strong> — articles currently in your WordPress database</li>
                                        <li><strong>Reads Now</strong> — page views this month (search bots + humans). Resets on the 1st of each month.</li>
                                        <li><strong>Reads All</strong> — lifetime views since the category start date (search bots + humans)</li>
                                        <li><strong>Post Version</strong> — current API version number, or <strong style="color:#d9534f;">Available</strong> in red if a newer version exists in the API for the current month (cue to re-run Post Articles)</li>
                                        <li><strong>Shortcodes</strong> — copy-paste this shortcode to display the category in a page or post</li>
                                    </ul>
                                    <p><small>Values update only when you click Post Articles, Post From Start Date, or when the monthly auto-run completes — not on every page load.</small></p>

                                    <h4>Trash Behavior</h4>
                                    <p>Articles you move to the WordPress trash are <strong>not re-pulled</strong> by Post Articles or Post From Start Date. To bring an article back, permanently delete it from trash first, then re-run Post Articles. Manual posts and articles from categories outside Dynamic Content are never touched by the plugin.</p>

                                    <h4>Disclaimer</h4>
                                    <p>The official disclaimer is appended automatically to every Dynamic Content article and is not added to manual posts, Grok-generated articles, or RSS-imported posts.</p>

                                    <div class="notice notice-info">
                                        <p><strong>ADA Recommendation:</strong> For large existing archives, delete the old articles and re-run <strong>Post From Start Date</strong> (Full API) so every article gets the current ADA-friendly markup (alt text, semantic wrappers, reading-time badge, print button).</p>
                                    </div>
                                    <div id="category-posting-table-container"></div>
                                </div>
                            </div>
                            <!-- === LINKMASTER (May 2026): storage + admin UI ===
                                 Saves a keyword->URL map and 4 global toggles via AJAX. The
                                 render-time filter engine that USES this data is live (it
                                 applies the map to front-end content via linkmaster_apply_via_dom).
                                 Tier gating mirrors the
                                 Grok tab pattern: Free API sites get the tab visible but every
                                 input is disabled + an upgrade banner shows. Full API sites get
                                 the full UI. -->
                            <?php
                            // === TIER-3b-ungray (May 2026): tier-cap gate on gray-out class ===
                            // Was: 'dynamic-post-free-gray' added on any Free API Key site,
                            // which applies CSS pointer-events:none to all checkboxes/toggles
                            // inside the tab pane — making the entire UI dead.
                            // Now: gray-out only when tier cap === 0 (truly disabled).
                            // Free's Linkmaster cap is 2 → tab pane NOT grayed → toggles work.
                            $lm_pane_gray_class = ((isset($class) && is_object($class) && (int) $class->dp_get_my_cap('linkmaster_keywords') === 0)) ? 'dynamic-post-free-gray' : '';
                            ?>
                            <div class="tab-pane fade <?php echo esc_attr($lm_pane_gray_class); ?>" id="linkmaster">
                                <div class="col-md-12">
                                    <style>
                                    /* === LINKMASTER PATCH 3 / A4: autocomplete dropdown === */
                                    .ui-autocomplete {
                                        background: #fff;
                                        border: 1px solid #ccc;
                                        list-style: none;
                                        margin: 0;
                                        padding: 0;
                                        box-shadow: 0 2px 8px rgba(0,0,0,0.15);
                                        z-index: 999999;
                                        max-height: 320px;
                                        overflow-y: auto;
                                        overflow-x: hidden;
                                        font-size: 13px;
                                    }
                                    .ui-autocomplete .ui-menu-item {
                                        padding: 6px 12px;
                                        cursor: pointer;
                                        border-bottom: 1px solid #f0f0f0;
                                    }
                                    .ui-autocomplete .ui-menu-item:last-child {
                                        border-bottom: 0;
                                    }
                                    .ui-autocomplete .ui-menu-item.ui-state-focus,
                                    .ui-autocomplete .ui-menu-item-wrapper.ui-state-active,
                                    .ui-autocomplete .ui-menu-item:hover {
                                        background: #2271b1;
                                        color: #fff;
                                    }
                                    .ui-autocomplete .ui-menu-item.ui-state-focus span,
                                    .ui-autocomplete .ui-menu-item:hover span,
                                    .ui-autocomplete .ui-menu-item-wrapper.ui-state-active span {
                                        color: #fff !important;
                                    }
                                    .ui-helper-hidden-accessible {
                                        border: 0;
                                        clip: rect(0 0 0 0);
                                        height: 1px;
                                        margin: -1px;
                                        overflow: hidden;
                                        padding: 0;
                                        position: absolute;
                                        width: 1px;
                                    }
                                    </style>
                                    <?php
                                    // === LINKMASTER PATCH 1: tier flag ===
                                    // Computed once at top of tab; every input below uses
                                    // it to decide the disabled attribute. Same expression
                                    // as $is_free_grok elsewhere in this template.
                                    // === TIER-3b (May 2026): tier-cap gate ===
                                    // Was: $is_free_linkmaster = true on any Free API Key site,
                                    // grayed out the entire tab.
                                    // Now: only set true when tier cap === 0 (truly disabled).
                                    // Free's cap is 2 → admin sees the tab fully enabled but
                                    // capped at 2 entries via TIER-1 row limit.
                                    $tier_lm_cap_ui = (isset($class) && is_object($class))
                                        ? (int) $class->dp_get_my_cap('linkmaster_keywords')
                                        : 0;
                                    $is_free_linkmaster = ($tier_lm_cap_ui === 0);
                                    // === LM-BULK-TIER (June 2026): bulk CSV import is Premium+ only ===
                                    // Single-row Linkmaster is available from Starter up; the
                                    // bulk-paste convenience is gated to Premium/Enterprise.
                                    // Lower tiers see the box collapsed + grayed with an upgrade link.
                                    $lm_bulk_tier = (isset($class) && is_object($class))
                                        ? $class->dp_get_my_tier()
                                        : 'free';
                                    $is_bulk_allowed = in_array($lm_bulk_tier, array('premium', 'enterprise'), true);
                                    ?>

                                    <h4>Linkmaster &mdash; Internal Linking</h4>
                                    <p>Define your keyword &rarr; URL pairs once, and Linkmaster automatically turns those keywords into internal links across every blog post and page &mdash; instantly, and retroactively across content you have already published. It works at display time through a content filter, so it <strong>never changes the actual post or page text in your database</strong>; remove a pair and the links simply disappear, with your content untouched.</p>
                                    <p><strong>The time it saves:</strong> internal linking is one of the most valuable &mdash; and most tedious &mdash; SEO chores. By hand you would open every post, hunt for each phrase, insert the link, and then repeat the whole exercise every time a target URL changes. Linkmaster collapses that into a single entry: define a keyword once and it applies everywhere, and when a destination changes you update one line instead of editing dozens of posts. Work that would take hours across a content library becomes seconds of setup.</p>
                                    <p>It also links carefully: a per-page cap prevents over-linking, it skips headings and text that is already a link so it never double-links or breaks your markup, you can <strong>preview</strong> exactly what a keyword will do before you save, and links can optionally open in a new tab. Done well, internal linking helps search engines discover and understand how your pages relate and guides readers to your most important pages &mdash; here, with no manual effort and nothing written to your database.</p>

                                    <?php
                                    // === TIER-3b (May 2026): tier-aware upgrade banner ===
                                    // Show ONLY when tier cap === 0 (feature truly unavailable).
                                    // Free tier has cap=2 so banner does NOT show — they see
                                    // the Linkmaster tab fully enabled. They hit the cap at
                                    // 2 entries naturally via TIER-1 row enforcement.
                                    if ($is_free_linkmaster) :
                                    ?>
                                        <!-- === Tier-locked upgrade banner === -->
                                        <div class="alert alert-warning" style="margin-bottom:20px;">
                                            <strong><i class="fas fa-lock" style="font-family:'Font Awesome 6 Free' !important; font-weight:900 !important;"></i> Linkmaster is not available on your tier.</strong><br>
                                            Build a keyword &rarr; URL map and have it auto-applied across every blog post and page on your site, with no risk of corrupting your content.
                                            <br>
                                            <a href="https://shop.service2client.com/subscribe-now/all/dynamic-content/wordpress-content-seo-plugin-m.html" class="button button-warning" target="_blank" style="margin-top:10px; color:#fff !important;">Upgrade to unlock Linkmaster</a>
                                        </div>
                                    <?php endif; ?>

                                    <!-- === Global Settings card === -->
                                    <div style="background:#f8f9fa; padding:20px; border-radius:6px; border:2px solid #337ab7; margin-bottom:20px;">
                                        <h4 style="margin-top:0;">Global Settings</h4>

                                        <div class="form-group">
                                            <label class="custom-control custom-checkbox">
                                                <input type="checkbox" id="dp_linkmaster_enabled" name="dp_linkmaster_enabled" class="custom-control-input" value="1" <?php checked(1, get_option('dp_linkmaster_enabled', 0)); ?> <?php echo $is_free_linkmaster ? 'disabled' : ''; ?>>
                                                <span class="custom-control-indicator"></span>
                                                <strong>Enable Linkmaster</strong> (master on/off &mdash; also requires Patch 2 to be installed to have any effect)
                                            </label>
                                        </div>

                                        <div class="form-group">
                                            <label><strong>Max links per article (global cap)</strong></label>
                                            <input type="number" id="dp_linkmaster_max_per_post" name="dp_linkmaster_max_per_post" class="form-control" value="<?php echo (int) get_option('dp_linkmaster_max_per_post', 5); ?>" min="0" max="50" style="max-width:120px;" <?php echo $is_free_linkmaster ? 'disabled' : ''; ?>>
                                            <small class="text-muted">No more than this many internal links will be added to any single article or page. Default: 5. Set to 0 to disable globally without losing other settings.</small>
                                        </div>

                                        <div class="form-group">
                                            <label><strong>Skip articles shorter than (words)</strong></label>
                                            <input type="number" id="dp_linkmaster_min_word_count" name="dp_linkmaster_min_word_count" class="form-control" value="<?php echo (int) get_option('dp_linkmaster_min_word_count', 100); ?>" min="0" max="5000" style="max-width:120px;" <?php echo $is_free_linkmaster ? 'disabled' : ''; ?>>
                                            <small class="text-muted">Posts and pages shorter than this word count are skipped entirely. Default: 100.</small>
                                        </div>

                                        <div class="form-group" style="margin-bottom:0;">
                                            <label class="custom-control custom-checkbox">
                                                <input type="checkbox" id="dp_linkmaster_open_new_tab" name="dp_linkmaster_open_new_tab" class="custom-control-input" value="1" <?php checked(1, get_option('dp_linkmaster_open_new_tab', 0)); ?> <?php echo $is_free_linkmaster ? 'disabled' : ''; ?>>
                                                <span class="custom-control-indicator"></span>
                                                Open internal links in a new tab
                                            </label>
                                            <small class="text-muted" style="display:block; margin-top:4px;">Off by default. Internal links normally stay in the same tab.</small>
                                        </div>
                                    </div>

                                    <!-- === Keyword/URL map card === -->
                                    <div style="background:#f8f9fa; padding:20px; border-radius:6px; border:2px solid #337ab7;">
                                        <?php
                                        // === LM-CAP-HEADER FIX (June 2026): the cap text was a
                                        // hardcoded "25" that never matched the actual tier (showed
                                        // 25 even on Free/2, and stayed wrong after an upgrade).
                                        // Compute the real cap here so the header agrees with the
                                        // bottom counter + Add Row gate (all now share dp_get_my_cap).
                                        $dp_lm_hdr_cap_raw = (isset($class) && is_object($class))
                                            ? (int) $class->dp_get_my_cap('linkmaster_keywords')
                                            : 25;
                                        if ($dp_lm_hdr_cap_raw === -1)      { $dp_lm_hdr_cap = 200; }
                                        elseif ($dp_lm_hdr_cap_raw <= 0)    { $dp_lm_hdr_cap = 0; }
                                        else                                { $dp_lm_hdr_cap = $dp_lm_hdr_cap_raw; }
                                        ?>
                                        <h4 style="margin-top:0;">Keyword &rarr; URL Map <small style="color:#666; font-weight:normal;">(up to <?php echo (int) $dp_lm_hdr_cap; ?> entries)</small></h4>
                                        <p style="margin-bottom:15px;"><small class="text-muted">Each row defines one keyword that becomes a link to the destination URL. Keywords are matched against the visible text of blog posts and pages only &mdash; never inside headings, existing links, code blocks, or shortcodes.</small></p>

                                        <div class="table-responsive">
                                            <table class="table table-striped" id="dp_linkmaster_table" style="margin-bottom:0;">
                                                <thead>
                                                    <tr class="info">
                                                        <th style="width:40px;">#</th>
                                                        <th style="width:120px;">Links in article</th>
                                                        <th>Keyword <small>(min 3 chars)</small></th>
                                                        <th>Destination URL</th>
                                                        <th style="width:80px; text-align:center;">Match case</th>
                                                        <th style="width:70px; text-align:center;">Enabled</th>
                                                        <!-- === TIER-3b-urlguard (May 2026): allow-external opt-in column === -->
                                                        <th style="width:90px; text-align:center;" title="Tick to allow off-domain authority links (e.g. irs.gov). Without this, only same-domain URLs save and render.">Allow External</th>
                                                        <th>Note <small>(internal)</small></th>
                                                        <th style="width:90px;">Look</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php
                                                    // Render saved rows; always show at least
                                                    // 1 row so admin has a starting point.
                                                    $dp_lm_map = get_option('dp_linkmaster_map', array());
                                                    if (!is_array($dp_lm_map)) { $dp_lm_map = array(); }
                                                    $dp_lm_rows = !empty($dp_lm_map) ? $dp_lm_map : array(array());
                                                    $dp_lm_row_index = 0;
                                                    foreach ($dp_lm_rows as $dp_lm_row) {
                                                        $dp_lm_kw   = isset($dp_lm_row['keyword'])         ? esc_attr($dp_lm_row['keyword']) : '';
                                                        $dp_lm_url  = isset($dp_lm_row['url'])             ? esc_attr($dp_lm_row['url'])     : '';
                                                        $dp_lm_mc   = (isset($dp_lm_row['match_case'])      && $dp_lm_row['match_case'] === '1');
                                                        $dp_lm_max  = isset($dp_lm_row['max_per_article']) ? (int) $dp_lm_row['max_per_article'] : 1;
                                                       $dp_lm_en   = (isset($dp_lm_row['enabled'])         && $dp_lm_row['enabled']    === '1');
                                                        $dp_lm_ext  = (isset($dp_lm_row['allow_external']) && $dp_lm_row['allow_external'] === '1');  // TIER-3b-urlguard
                                                        $dp_lm_note = isset($dp_lm_row['note'])            ? esc_attr($dp_lm_row['note'])    : '';
                                                        ?>
                                                         <tr class="dp-linkmaster-row">
                                                            <td class="dp-row-number"><?php echo esc_html($dp_lm_row_index + 1); ?></td>
                                                            <td><input type="number" name="max_per_article" value="<?php echo esc_attr($dp_lm_max); ?>" min="1" max="10" class="form-control" style="max-width:80px;" <?php echo $is_free_linkmaster ? 'disabled' : ''; ?>></td>
                                                            <td><input type="text" name="keyword" value="<?php echo esc_attr($dp_lm_kw); ?>" class="form-control" placeholder="e.g. tax preparation" <?php echo $is_free_linkmaster ? 'disabled' : ''; ?>></td>
                                                            <td><input type="url" name="url" value="<?php echo esc_url($dp_lm_url); ?>" class="form-control" placeholder="https://example.com/services/tax/" <?php echo $is_free_linkmaster ? 'disabled' : ''; ?>></td>
                                                            <td style="text-align:center;"><label class="custom-control custom-checkbox" style="display:inline-block; padding-left:1.5rem; min-height:0; margin-bottom:0;"><input type="checkbox" name="match_case" class="custom-control-input" value="1" <?php checked(true, $dp_lm_mc); ?> <?php echo $is_free_linkmaster ? 'disabled' : ''; ?>><span class="custom-control-indicator"></span></label></td>
                                                            <td style="text-align:center;"><label class="custom-control custom-checkbox" style="display:inline-block; padding-left:1.5rem; min-height:0; margin-bottom:0;"><input type="checkbox" name="enabled" class="custom-control-input" value="1" <?php checked(true, $dp_lm_en); ?> <?php echo $is_free_linkmaster ? 'disabled' : ''; ?>><span class="custom-control-indicator"></span></label></td>
                                                            <!-- === TIER-3b-urlguard (May 2026): per-row Allow External checkbox === -->
                                                            <td style="text-align:center;"><label class="custom-control custom-checkbox" style="display:inline-block; padding-left:1.5rem; min-height:0; margin-bottom:0;"><input type="checkbox" name="allow_external" class="custom-control-input" value="1" <?php checked(true, $dp_lm_ext); ?> <?php echo $is_free_linkmaster ? 'disabled' : ''; ?>><span class="custom-control-indicator"></span></label></td>
                                                            <td><input type="text" name="note" value="<?php echo esc_attr($dp_lm_note); ?>" class="form-control" placeholder="optional" <?php echo $is_free_linkmaster ? 'disabled' : ''; ?>></td>
                                                            <td style="white-space:nowrap;"><button type="button" class="button dp-linkmaster-preview-row" title="Preview matching posts/pages" <?php echo $is_free_linkmaster ? 'disabled' : ''; ?>><i class="fas fa-search"></i></button> <button type="button" class="button dp-linkmaster-remove-row" title="Remove this row" <?php echo $is_free_linkmaster ? 'disabled' : ''; ?>><i class="fas fa-trash"></i></button></td>
                                                        </tr>
                                                        <?php
                                                        $dp_lm_row_index++;
                                                    }
                                                    ?>
                                                </tbody>
                                            </table>
                                        </div>

                                         <div style="margin-top:15px;">
                                            <button type="button" id="dp_linkmaster_add_row" class="button" <?php echo $is_free_linkmaster ? 'disabled' : ''; ?>>
                                                <i class="fas fa-plus"></i> Add Row
                                            </button>
                                            <?php
                                                // === TIER-1 (May 2026): tier-aware UI row cap ===
                                                // === TIER-1-status-fix (May 2026): use $class, not $instance ===
                                                // Compute the row cap once for use in both the display
                                                // and the ROW_CAP JS constant below. Handles:
                                                //   -1 (unlimited, Enterprise) → 200 hard ceiling
                                                //    0 (Free / disabled) → 0 (UI prevents add)
                                                //   positive int → use as cap
                                                //
                                                $dp_lm_ui_cap_raw = (isset($class) && is_object($class))
                                                    ? (int) $class->dp_get_my_cap('linkmaster_keywords')
                                                    : 25;
                                                if ($dp_lm_ui_cap_raw === -1)      { $dp_lm_ui_cap = 200; }
                                                elseif ($dp_lm_ui_cap_raw <= 0)    { $dp_lm_ui_cap = 0; }
                                                else                                { $dp_lm_ui_cap = $dp_lm_ui_cap_raw; }
                                                $dp_lm_ui_tier = (isset($class) && is_object($class))
                                                    ? $class->dp_get_my_tier()
                                                    : 'free';
                                            ?>
                                            <span id="dp_linkmaster_row_count" style="margin-left:10px; color:#666;">
                                                <?php echo count($dp_lm_rows); ?> of <?php echo (int) $dp_lm_ui_cap; ?> rows
                                            </span>
                                            <button type="button" id="dp_linkmaster_refresh_suggestions" class="button" style="margin-left:20px;" title="Force a fresh scan of body content + meta keywords. Use after importing new articles or if suggestions look stale." <?php echo $is_free_linkmaster ? 'disabled' : ''; ?>>
                                                <i class="fas fa-sync"></i> Refresh suggestions
                                            </button>
                                            <span id="dp_linkmaster_refresh_suggestions_status" style="margin-left:10px; font-weight:600;"></span>
                                        </div>

                                        <div style="margin-top:20px; padding-top:20px; border-top:1px solid #ddd;">
                                            <button type="button" id="dp_linkmaster_save_btn" class="btn btn-primary" <?php echo $is_free_linkmaster ? 'disabled' : ''; ?>>
                                                <i class="fas fa-save"></i> Save Linkmaster Settings
                                            </button>
                                            <span id="dp_linkmaster_save_msg" style="margin-left:12px; font-weight:600; display:none;"></span>
                                        </div>

                                        <!-- === LM-BULK (June 2026): bulk-add keyword/URL pairs via CSV paste ===
                                             Premium+ only. Lower tiers see it collapsed + grayed
                                             with an upgrade link (per the "show gated features,
                                             don't hide them" pattern). The collapsible header lets
                                             lower tiers keep the page tidy while still advertising it. -->
                                        <?php $lm_bulk_disabled = ( ! $is_bulk_allowed ); ?>
                                        <div style="margin-top:25px; border:1px solid #d0d7de; border-radius:6px; background:#f8f9fa;">
                                            <div id="dp_lm_bulk_header" style="padding:14px 18px; cursor:pointer; user-select:none; display:flex; align-items:center; justify-content:space-between;" onclick="dpLmBulkToggle()">
                                                <span style="font-weight:600;">
                                                    <i class="fas fa-upload" style="margin-right:6px;"></i> Bulk Add Keywords
                                                    <?php if ($lm_bulk_disabled) : ?>
                                                        <span style="font-size:0.8em; font-weight:700; color:#fff; background:#f0ad4e; padding:1px 8px; border-radius:8px; margin-left:8px; vertical-align:middle;">Premium</span>
                                                    <?php endif; ?>
                                                </span>
                                                <span id="dp_lm_bulk_caret" style="color:#888;"><i class="fas fa-chevron-<?php echo $lm_bulk_disabled ? 'down' : 'up'; ?>"></i></span>
                                            </div>
                                            <div id="dp_lm_bulk_body" style="padding:0 18px 18px 18px; <?php echo $lm_bulk_disabled ? 'display:none;' : ''; ?>">
                                                <?php if ($lm_bulk_disabled) : ?>
                                                    <div style="padding:14px; background:#fff8e1; border:1px solid #ffe082; border-radius:4px; margin-bottom:12px;">
                                                        <strong>Bulk keyword import is available on Premium and Enterprise plans.</strong><br>
                                                        On your current plan you can still add keywords individually in the table above.
                                                        <br>
                                                        <a href="https://shop.service2client.com/subscribe-now/all/dynamic-content/wordpress-content-seo-plugin-m.html" class="button button-warning" target="_blank" style="margin-top:10px; color:#fff !important;">
                                                            <i class="fas fa-arrow-up"></i> Upgrade to unlock Bulk Import
                                                        </a>
                                                    </div>
                                                <?php endif; ?>
                                                <p style="margin:0 0 8px 0; color:#555;">
                                                    Paste one <strong>keyword, url</strong> pair per line. Optional 3rd and 4th columns: <em>max links per article</em> (1&ndash;10) and <em>allow external</em> (0 or 1). Lines starting with <code>#</code> are ignored.
                                                    These are <strong>added to</strong> your existing keywords (never replacing them); duplicates and invalid rows are skipped and reported.
                                                </p>
                                                <p style="margin:0 0 8px 0; color:#777; font-size:12px;">
                                                    Example:<br>
                                                    <code>tax planning, /services/tax-services/</code><br>
                                                    <code>bookkeeping, /services/bookkeeping/, 2</code><br>
                                                    <code>IRS audit help, https://example.com/audit/, 1, 1</code>
                                                </p>
                                                <textarea id="dp_lm_bulk_csv" rows="6" style="width:100%; font-family:monospace; font-size:13px; <?php echo $lm_bulk_disabled ? 'background:#eee; color:#999;' : ''; ?>" placeholder="keyword, url" <?php echo $lm_bulk_disabled ? 'disabled' : ''; ?>></textarea>
                                                <div style="margin-top:10px;">
                                                    <button type="button" id="dp_lm_bulk_add_btn" class="btn btn-secondary" <?php echo $lm_bulk_disabled ? 'disabled' : ''; ?>>
                                                        <i class="fas fa-plus"></i> Import Pasted Keywords
                                                    </button>
                                                    <span id="dp_lm_bulk_msg" style="margin-left:12px; font-weight:600; display:none;"></span>
                                                </div>
                                            </div>
                                        </div>
                                        <script>
                                        function dpLmBulkToggle(){
                                            var b = document.getElementById('dp_lm_bulk_body');
                                            var c = document.getElementById('dp_lm_bulk_caret');
                                            if (!b) return;
                                            if (b.style.display === 'none') {
                                                b.style.display = '';
                                                if (c) c.innerHTML = '<i class="fas fa-chevron-up"></i>';
                                            } else {
                                                b.style.display = 'none';
                                                if (c) c.innerHTML = '<i class="fas fa-chevron-down"></i>';
                                            }
                                        }
                                        </script>
                                    </div>

                                    <!-- === LINKMASTER PATCH 3 / A3 (May 2026): Recent activity panel ===
                                         Read-only diagnostic. Scans the 100 most recent published
                                         posts/pages on demand and shows up to 30 with active
                                         Linkmaster links. Skips opted-out posts (A2). Same engine
                                         that runs at render time (Patch 2) — what you see here is
                                         exactly what your readers see. -->
                                    <div style="background:#f8f9fa; padding:20px; border-radius:6px; border:2px solid #337ab7; margin-top:20px;">
                                        <h4 style="margin-top:0;">Recent activity</h4>
                                        <p style="margin-bottom:15px;">See where Linkmaster has been adding links across your site. Scans the 100 most recent published posts/pages and shows up to 30 with at least 1 active Linkmaster link. Computed on demand &mdash; no per-pageview tracking overhead.</p>

                                        <button type="button" id="dp_linkmaster_refresh_activity" class="button" <?php echo $is_free_linkmaster ? 'disabled' : ''; ?>>
                                            <i class="fas fa-sync"></i> Refresh activity
                                        </button>
                                        <span id="dp_linkmaster_activity_status" style="margin-left:10px; color:#666;">Click Refresh activity to scan.</span>

                                        <div id="dp_linkmaster_activity_results" style="margin-top:15px;">
                                            <!-- populated by AJAX activity handler -->
                                        </div>
                                    </div>
                                </div>
                                <!-- === LINKMASTER PATCH 1: self-contained JS for the tab ===
                                     Add Row / Remove Row / Save All. Save button POSTs the
                                     full map (every row currently in the table) plus the 4
                                     global toggles to the dp_save_linkmaster_settings AJAX
                                     action registered in post_type_dynamic_post.php. No
                                     form, no options.php — matches the Grok tab pattern that
                                     avoids the change #4 wipe regression. -->
                                <script>
                                jQuery(document).ready(function($) {
                                    var $tableBody = $('#dp_linkmaster_table tbody');
                                    // === TIER-1 (May 2026): tier-aware ROW_CAP ===
                                    // Rendered server-side from the same helper that backend uses,
                                    // so JS UI cap and AJAX backend cap stay in sync.
                                    var ROW_CAP = <?php echo (int) $dp_lm_ui_cap; ?>;
                                    var DP_TIER = <?php echo json_encode($dp_lm_ui_tier); ?>;

                                    function dpLmUpdateRowCount() {
                                        var n = $tableBody.children('tr').length;
                                        $('#dp_linkmaster_row_count').text(n + ' of ' + ROW_CAP + ' rows');
                                    }

                                    function dpLmRenumber() {
                                        $tableBody.children('tr').each(function(i) {
                                            $(this).find('.dp-row-number').text(i + 1);
                                        });
                                    }

                                    function dpLmBuildNewRow(rowNumber) {
                                        return '<tr class="dp-linkmaster-row">' +
                                            '<td class="dp-row-number">' + rowNumber + '</td>' +
                                            '<td><input type="number" name="max_per_article" value="1" min="1" max="10" class="form-control" style="max-width:80px;"></td>' +
                                            '<td><input type="text" name="keyword" value="" class="form-control" placeholder="e.g. tax preparation"></td>' +
                                            '<td><input type="url" name="url" value="" class="form-control" placeholder="https://example.com/services/tax/"></td>' +
                                            '<td style="text-align:center;"><label class="custom-control custom-checkbox" style="display:inline-block; padding-left:1.5rem; min-height:0; margin-bottom:0;"><input type="checkbox" name="match_case" class="custom-control-input" value="1"><span class="custom-control-indicator"></span></label></td>' +
                                            '<td style="text-align:center;"><label class="custom-control custom-checkbox" style="display:inline-block; padding-left:1.5rem; min-height:0; margin-bottom:0;"><input type="checkbox" name="enabled" class="custom-control-input" value="1" checked><span class="custom-control-indicator"></span></label></td>' +
                                            // === TIER-3b-urlguard (May 2026): new rows default Allow External=OFF ===
                                            '<td style="text-align:center;"><label class="custom-control custom-checkbox" style="display:inline-block; padding-left:1.5rem; min-height:0; margin-bottom:0;"><input type="checkbox" name="allow_external" class="custom-control-input" value="1"><span class="custom-control-indicator"></span></label></td>' +
                                            '<td><input type="text" name="note" value="" class="form-control" placeholder="optional"></td>' +
                                            '<td style="white-space:nowrap;"><button type="button" class="button dp-linkmaster-preview-row" title="Preview matching posts/pages"><i class="fas fa-search"></i></button> <button type="button" class="button dp-linkmaster-remove-row" title="Remove this row"><i class="fas fa-trash"></i></button></td>' +
                                            '</tr>';
                                    }

                                    // Add Row handler
                                    $('#dp_linkmaster_add_row').on('click', function() {
                                        var current = $tableBody.children('tr').length;
                                        if (current >= ROW_CAP) {
                                            // === TIER-1 (May 2026): tier-aware alert message ===
                                            if (ROW_CAP === 0) {
                                                alert('Linkmaster keywords are not available on the ' + DP_TIER.charAt(0).toUpperCase() + DP_TIER.slice(1) + ' tier. Upgrade to unlock Linkmaster.');
                                            } else {
                                                alert('Maximum ' + ROW_CAP + ' Linkmaster keywords reached for your ' + DP_TIER.charAt(0).toUpperCase() + DP_TIER.slice(1) + ' tier. Upgrade for a higher cap.');
                                            }
                                            return;
                                        }
                                        $tableBody.append(dpLmBuildNewRow(current + 1));
                                        dpLmUpdateRowCount();
                                    });

                                    // Remove Row handler (event delegation since rows are
                                    // added dynamically). Last row is cleared, not removed,
                                    // so the admin always has at least one starting row.
                                    $(document).on('click', '.dp-linkmaster-remove-row', function() {
                                        var $row = $(this).closest('tr');
                                        if ($tableBody.children('tr').length <= 1) {
                                            $row.find('input[type="text"], input[type="url"]').val('');
                                            $row.find('input[type="checkbox"]').prop('checked', false);
                                            $row.find('input[name="max_per_article"]').val(1);
                                        } else {
                                            $row.remove();
                                        }
                                        dpLmRenumber();
                                        dpLmUpdateRowCount();
                                    });

                                    // === LINKMASTER PATCH 3 / A1: Preview button click handler ===
                                    // Reads the keyword from the row, POSTs to the
                                    // dp_linkmaster_preview AJAX endpoint, renders
                                    // up to 5 matching posts/pages in the modal.
                                    // Event-delegated so dynamically-added rows
                                    // (via Add Row) also trigger.
                                    $(document).on('click', '.dp-linkmaster-preview-row', function() {
                                        var $row = $(this).closest('tr');
                                        var keyword = ($row.find('input[name="keyword"]').val() || '').trim();

                                        if (keyword.length === 0) {
                                            alert('Enter a keyword in this row before previewing.');
                                            return;
                                        }
                                        if (keyword.length < 3) {
                                            alert('Keyword must be at least 3 characters.');
                                            return;
                                        }

                                        var $modal = $('#dp_linkmaster_preview_modal');
                                        var $body  = $('#dp_linkmaster_preview_body');
                                        var $title = $('#dp_linkmaster_preview_title');

                                        $title.text('Preview for "' + keyword + '"');
                                        $body.html('<p style="text-align:center; padding:20px;"><i class="fas fa-spinner fa-spin"></i> Searching\u2026</p>');
                                        $modal.modal('show');

                                        $.ajax({
                                            url: ajaxurl,
                                            type: 'POST',
                                            timeout: 30000,
                                            data: {
                                                action:  'dp_linkmaster_preview',
                                                nonce:   '<?php echo esc_js(wp_create_nonce("dynamic_post_nonce")); ?>',
                                                keyword: keyword
                                            },
                                            success: function(response) {
                                                if (response && response.success) {
                                                    var data = response.data || {};
                                                    if (!data.count || data.count === 0) {
                                                        var msg = data.message || 'No matches found.';
                                                        $body.html('<div class="alert alert-warning" style="margin:0;">' + dpLmEscapeHtml(msg) + '</div>');
                                                        return;
                                                    }
                                                    var html = '<p style="margin-bottom:12px;">Found <strong>' + data.count + '</strong> match' + (data.count === 1 ? '' : 'es') + ' for this keyword. The filter would link these on the front-end (subject to per-row + global caps):</p>';
                                                    html += '<ul style="list-style:none; padding:0; margin:0;">';
                                                    data.results.forEach(function(r) {
                                                        html += '<li style="border:1px solid #ddd; padding:12px; margin-bottom:8px; border-radius:4px; background:#fff;">';
                                                        html += '<a href="' + dpLmEscapeHtml(r.permalink) + '" target="_blank" style="font-weight:600; font-size:1.05em;">' + dpLmEscapeHtml(r.title) + '</a>';
                                                        html += ' <span style="color:#888; font-size:0.85em;">(' + dpLmEscapeHtml(r.type) + ' #' + r.id + ')</span>';
                                                        // r.snippet is server-side escaped + has <strong> highlight, so it ships as raw HTML on purpose.
                                                        html += '<div style="margin-top:6px; font-size:0.9em; color:#555; line-height:1.4;">' + r.snippet + '</div>';
                                                        html += '</li>';
                                                    });
                                                    html += '</ul>';
                                                    $body.html(html);
                                                } else {
                                                    var err = (response && response.data) ? response.data : 'Preview failed.';
                                                    $body.html('<div class="alert alert-danger" style="margin:0;">' + dpLmEscapeHtml(err) + '</div>');
                                                }
                                            },
                                            error: function(xhr, status) {
                                                var msg = 'AJAX error \u2014 please try again.';
                                                if (status === 'timeout') { msg = 'Preview timed out. Try a more specific keyword.'; }
                                                $body.html('<div class="alert alert-danger" style="margin:0;">' + dpLmEscapeHtml(msg) + '</div>');
                                            }
                                        });
                                    });

                                    // Small helper used by the preview handler to
                                    // safely render user-controlled strings into
                                    // the modal body.
                                    function dpLmEscapeHtml(s) {
                                        return String(s == null ? '' : s).replace(/[&<>"']/g, function(c) {
                                            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
                                        });
                                    }

                                    // === LINKMASTER PATCH 3 / A3: Recent activity refresh handler ===
                                    // POSTs to dp_linkmaster_activity, renders the result table
                                    // in #dp_linkmaster_activity_results. 60s timeout — scanning
                                    // 100 posts could take a moment on a slow site.
                                    $('#dp_linkmaster_refresh_activity').on('click', function() {
                                        var $btn     = $(this);
                                        var $results = $('#dp_linkmaster_activity_results');
                                        var $status  = $('#dp_linkmaster_activity_status');
                                        var originalHtml = $btn.data('original-html') || $btn.html();
                                        $btn.data('original-html', originalHtml);
                                        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Scanning\u2026');
                                        $status.text('Scanning the 100 most recent posts and pages\u2026');
                                        $results.html('');

                                        $.ajax({
                                            url: ajaxurl,
                                            type: 'POST',
                                            timeout: 60000,
                                            data: {
                                                action: 'dp_linkmaster_activity',
                                                nonce:  '<?php echo esc_js(wp_create_nonce("dynamic_post_nonce")); ?>'
                                            },
                                            success: function(response) {
                                                $btn.prop('disabled', false).html(originalHtml);
                                                if (response && response.success) {
                                                    var data = response.data || {};
                                                    if (!data.count || data.count === 0) {
                                                        var msg = data.message || 'No posts or pages currently have Linkmaster links.';
                                                        $status.text('Scanned ' + (data.scanned || 0) + ' items.');
                                                        $results.html('<div class="alert alert-info" style="margin:0;">' + dpLmEscapeHtml(msg) + '</div>');
                                                        return;
                                                    }
                                                    $status.text('Scanned ' + data.scanned + ' items; ' + data.count + ' have active links.');
                                                    var html = '<div class="table-responsive">';
                                                    html += '<table class="table table-striped" style="margin-bottom:0;">';
                                                    html += '<thead><tr class="info">';
                                                    html += '<th>Title</th>';
                                                    html += '<th style="width:80px; text-align:center;">Type</th>';
                                                    html += '<th style="width:160px;">Modified</th>';
                                                    html += '<th style="width:80px; text-align:center;">Links</th>';
                                                    html += '</tr></thead><tbody>';
                                                    data.results.forEach(function(r) {
                                                        html += '<tr>';
                                                        html += '<td><a href="' + dpLmEscapeHtml(r.permalink) + '" target="_blank">' + dpLmEscapeHtml(r.title) + '</a> <small style="color:#888;">#' + r.id + '</small></td>';
                                                        html += '<td style="text-align:center;">' + dpLmEscapeHtml(r.type) + '</td>';
                                                        html += '<td>' + dpLmEscapeHtml(r.modified) + '</td>';
                                                        html += '<td style="text-align:center; font-weight:bold;">' + r.links + '</td>';
                                                        html += '</tr>';
                                                    });
                                                    html += '</tbody></table></div>';
                                                    $results.html(html);
                                                } else {
                                                    var err = (response && response.data) ? response.data : 'Activity scan failed.';
                                                    $status.text('');
                                                    $results.html('<div class="alert alert-danger" style="margin:0;">' + dpLmEscapeHtml(err) + '</div>');
                                                }
                                            },
                                            error: function(xhr, status) {
                                                $btn.prop('disabled', false).html(originalHtml);
                                                var msg = 'AJAX error \u2014 please try again.';
                                                if (status === 'timeout') { msg = 'Scan timed out (60s). Site has too many large posts to scan in one pass.'; }
                                                $status.text('');
                                                $results.html('<div class="alert alert-danger" style="margin:0;">' + dpLmEscapeHtml(msg) + '</div>');
                                            }
                                        });
                                    });

                                    // === LINKMASTER PATCH 3 / A4: Keyword autocomplete ===
                                    // jQuery UI Autocomplete on every keyword input. Suggestions
                                    // fetched lazily on first focus (one AJAX call per session),
                                    // cached in dpLmSuggestionsCache. Renders keyword + count
                                    // + source tags. Fails silently if jQuery UI isn't loaded.
                                    var dpLmSuggestionsCache = null;
                                    var dpLmSuggestionsLoading = false;
                                    var dpLmSuggestionsCallbacks = [];
                                    var dpLmFocusTargets = []; // #4b: page-tagged focus-keyword targets

                                    function dpLmLoadSuggestions(cb) {
                                        if (dpLmSuggestionsCache !== null) {
                                            cb(dpLmSuggestionsCache);
                                            return;
                                        }
                                        dpLmSuggestionsCallbacks.push(cb);
                                        if (dpLmSuggestionsLoading) { return; }
                                        dpLmSuggestionsLoading = true;

                                        $.ajax({
                                            url: ajaxurl,
                                            type: 'POST',
                                            timeout: 30000,
                                            data: {
                                                action: 'dp_linkmaster_keyword_suggestions',
                                                nonce:  '<?php echo esc_js(wp_create_nonce("dynamic_post_nonce")); ?>'
                                            },
                                            success: function(response) {
                                                dpLmSuggestionsLoading = false;
                                                var suggestions = [];
                                                if (response && response.success && response.data && response.data.suggestions) {
                                                    suggestions = response.data.suggestions;
                                                }
                                                // === #4b: page-tagged focus-keyword targets (additive) ===
                                                dpLmFocusTargets = (response && response.success && response.data && response.data.focuskw_targets)
                                                    ? response.data.focuskw_targets : [];
                                                dpLmSuggestionsCache = suggestions;
                                                while (dpLmSuggestionsCallbacks.length) {
                                                    dpLmSuggestionsCallbacks.shift()(suggestions);
                                                }
                                            },
                                            error: function() {
                                                dpLmSuggestionsLoading = false;
                                                dpLmSuggestionsCache = [];
                                                dpLmFocusTargets = [];
                                                while (dpLmSuggestionsCallbacks.length) {
                                                    dpLmSuggestionsCallbacks.shift()([]);
                                                }
                                            }
                                        });
                                    }

                                    function dpLmAttachAutocomplete($input) {
                                        if ($input.data('dp-lm-autocomplete-attached')) { return; }
                                        if (typeof $.fn.autocomplete !== 'function')   { return; } // jQuery UI not loaded
                                        $input.data('dp-lm-autocomplete-attached', true);

                                        $input.autocomplete({
                                            minLength: 1,
                                            delay: 100,
                                            source: function(request, response) {
                                                dpLmLoadSuggestions(function(suggestions) {
                                                    var term = (request.term || '').toLowerCase();
                                                    var matches = [];
                                                    // === #4b: page-tagged focus-keyword targets FIRST, and
                                                    // record their keywords so we can dedup the plain
                                                    // frequency suggestion of the same keyword (display-dedup,
                                                    // Option 2). The richer page-tagged item wins. ===
                                                    var focusSeen = {};
                                                    for (var f = 0; f < dpLmFocusTargets.length; f++) {
                                                        var ft = dpLmFocusTargets[f];
                                                        if (!ft || !ft.keyword) { continue; }
                                                        if (term !== '' && ft.keyword.toLowerCase().indexOf(term) === -1) { continue; }
                                                        focusSeen[ft.keyword.toLowerCase()] = true;
                                                        matches.push({
                                                            label:    ft.keyword,
                                                            value:    ft.keyword,
                                                            isFocus:  true,
                                                            url:      ft.url || '',
                                                            ttype:    (ft.type === 'page') ? 'page' : 'post',
                                                            ptitle:   ft.title || '',
                                                            source:   ft.source || ''
                                                        });
                                                        if (matches.length >= 20) { break; }
                                                    }
                                                    // Frequency suggestions, skipping any keyword already shown
                                                    // as a page-tagged target.
                                                    for (var i = 0; i < suggestions.length; i++) {
                                                        var s = suggestions[i];
                                                        if (focusSeen[s.keyword.toLowerCase()]) { continue; }
                                                        if (term === '' || s.keyword.toLowerCase().indexOf(term) !== -1) {
                                                            matches.push({
                                                                label:   s.keyword + ' (' + s.count + ')',
                                                                value:   s.keyword,
                                                                isFocus: false,
                                                                count:   s.count,
                                                                sources: s.sources || []
                                                            });
                                                            if (matches.length >= 20) { break; }
                                                        }
                                                    }
                                                    response(matches);
                                                });
                                            },
                                            select: function(event, ui) {
                                                // === #4b: when a page-tagged focus-keyword target is chosen,
                                                // pre-fill THIS row's URL field with the target page URL. The
                                                // admin can still edit it before saving. Frequency picks fill
                                                // only the keyword (no single target), as before. ===
                                                if (ui.item && ui.item.isFocus && ui.item.url) {
                                                    var $urlField = $(this).closest('tr').find('input[name="url"]');
                                                    if ($urlField.length) {
                                                        $urlField.val(ui.item.url);
                                                    }
                                                }
                                            }
                                        });

                                        // Custom render: page-tagged targets get a colored left-border,
                                        // pale background, and a Page/Post badge; frequency items keep
                                        // the count + source-badge style.
                                        var instance = $input.autocomplete('instance');
                                        if (instance) {
                                            instance._renderItem = function(ul, item) {
                                                if (item.isFocus) {
                                                    var isPage = (item.ttype === 'page');
                                                    var barColor = isPage ? '#2e7d32' : '#d32f2f';
                                                    var bgColor  = isPage ? '#e8f5e9' : '#fff5f5';
                                                    var badgeTxt = isPage ? 'Page' : 'Post';
                                                    var titleHtml = item.ptitle
                                                        ? ' <span style="color:#777; font-size:0.85em;">&rarr; ' + dpLmEscapeHtml(item.ptitle) + '</span>'
                                                        : '';
                                                    var srcHtml = item.source
                                                        ? ' <span style="font-size:0.75em; color:#999;">[' + dpLmEscapeHtml(item.source) + ']</span>'
                                                        : '';
                                                    var badge = '<span style="display:inline-block; font-size:0.7em; font-weight:700; color:#fff; background:' + barColor + '; padding:1px 6px; border-radius:8px; margin-right:6px; vertical-align:middle;">' + badgeTxt + '</span>';
                                                    return $('<li>')
                                                        .append($('<div></div>')
                                                            .css({
                                                                'border-left': '4px solid ' + barColor,
                                                                'background': bgColor,
                                                                'padding': '4px 8px'
                                                            })
                                                            .html(badge + dpLmEscapeHtml(item.value) + titleHtml + srcHtml)
                                                        )
                                                        .appendTo(ul);
                                                }
                                                var sourcesHtml = '';
                                                if (item.sources && item.sources.length) {
                                                    sourcesHtml = ' <span style="font-size:0.8em; color:#888;">[' + dpLmEscapeHtml(item.sources.join(', ')) + ']</span>';
                                                }
                                                return $('<li>')
                                                    .append($('<div></div>').html(
                                                        dpLmEscapeHtml(item.value) +
                                                        ' <span style="color:#666;">(' + item.count + ')</span>' +
                                                        sourcesHtml
                                                    ))
                                                    .appendTo(ul);
                                            };
                                        }
                                    }

                                    // Attach to existing keyword inputs on page load.
                                    $('input[name="keyword"]').each(function() {
                                        dpLmAttachAutocomplete($(this));
                                    });

                                    // Attach to dynamically-added inputs (after Add Row) via
                                    // focus delegation. First focus binds autocomplete.
                                    $(document).on('focus', 'input[name="keyword"]', function() {
                                        dpLmAttachAutocomplete($(this));
                                    });

                                    // === LINKMASTER PATCH 3 / A6: Refresh suggestions handler ===
                                    // Sends a single AJAX call to clear the 24h transient,
                                    // then resets the JS-side cache so the next keyword field
                                    // focus refetches from the server. Status message
                                    // auto-fades after 5s.
                                    $('#dp_linkmaster_refresh_suggestions').on('click', function() {
                                        var $btn    = $(this);
                                        var $status = $('#dp_linkmaster_refresh_suggestions_status');
                                        var originalHtml = $btn.data('original-html') || $btn.html();
                                        $btn.data('original-html', originalHtml);
                                        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Clearing\u2026');
                                        $status.text('').css('color', '');

                                        $.ajax({
                                            url: ajaxurl,
                                            type: 'POST',
                                            timeout: 30000,
                                            data: {
                                                action: 'dp_linkmaster_clear_keyword_cache',
                                                nonce:  '<?php echo esc_js(wp_create_nonce("dynamic_post_nonce")); ?>'
                                            },
                                            success: function(response) {
                                                $btn.prop('disabled', false).html(originalHtml);
                                                if (response && response.success) {
                                                    // Reset JS-side cache so next focus refetches.
                                                    dpLmSuggestionsCache    = null;
                                                    dpLmSuggestionsLoading  = false;
                                                    dpLmSuggestionsCallbacks = [];
                                                    var msg = (response.data && response.data.message) ? response.data.message : 'Cache cleared.';
                                                    $status.text('\u2713 ' + msg).css('color', '#2e7d32');
                                                    setTimeout(function() { $status.fadeOut(400, function() { $status.text('').css('color','').show(); }); }, 5000);
                                                } else {
                                                    var err = (response && response.data) ? response.data : 'Refresh failed.';
                                                    $status.text('\u2716 ' + err).css('color', '#c62828');
                                                }
                                            },
                                            error: function(xhr, status) {
                                                $btn.prop('disabled', false).html(originalHtml);
                                                var msg = 'AJAX error \u2014 please try again.';
                                                if (status === 'timeout') { msg = 'Refresh timed out.'; }
                                                $status.text('\u2716 ' + msg).css('color', '#c62828');
                                            }
                                        });
                                    });

                                    // Save button handler
                                    $('#dp_linkmaster_save_btn').on('click', function() {
                                        var $btn = $(this);
                                        var $msg = $('#dp_linkmaster_save_msg');
                                        var originalHtml = $btn.data('original-html') || $btn.html();
                                        $btn.data('original-html', originalHtml);
                                        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Saving...');
                                        $msg.hide();

                                        // Collect every map row from the table. Empty rows
                                        // are passed through to the backend, which silently
                                        // drops them per the save handler's validation.
                                        var mapRows = [];
                                        $tableBody.children('tr').each(function() {
                                            var $r = $(this);
                                            mapRows.push({
                                                keyword:         $r.find('input[name="keyword"]').val(),
                                                url:             $r.find('input[name="url"]').val(),
                                                match_case:      $r.find('input[name="match_case"]').is(':checked') ? '1' : '0',
                                                max_per_article: $r.find('input[name="max_per_article"]').val(),
                                                enabled:         $r.find('input[name="enabled"]').is(':checked') ? '1' : '0',
                                                // === TIER-3b-urlguard (May 2026): send allow_external opt-in ===
                                                allow_external:  $r.find('input[name="allow_external"]').is(':checked') ? '1' : '0',
                                                note:            $r.find('input[name="note"]').val()
                                            });
                                        });

                                        $.ajax({
                                            url: ajaxurl,
                                            type: 'POST',
                                            timeout: 30000,
                                            data: {
                                                action: 'dp_save_linkmaster_settings',
                                                nonce: '<?php echo esc_js(wp_create_nonce("dynamic_post_nonce")); ?>',
                                                dp_linkmaster_enabled:        $('#dp_linkmaster_enabled').is(':checked')       ? '1' : '0',
                                                dp_linkmaster_max_per_post:   $('#dp_linkmaster_max_per_post').val(),
                                                dp_linkmaster_min_word_count: $('#dp_linkmaster_min_word_count').val(),
                                                dp_linkmaster_open_new_tab:   $('#dp_linkmaster_open_new_tab').is(':checked')   ? '1' : '0',
                                                dp_linkmaster_map: mapRows
                                            },
                                            success: function(response) {
                                                $btn.prop('disabled', false).html(originalHtml);
                                                if (response && response.success) {
                                                    var msgText = (response.data && response.data.message) ? response.data.message : 'Saved.';
                                                    $msg.text('\u2713 ' + msgText).css('color', '#2e7d32').show();
                                                    setTimeout(function() { $msg.fadeOut(400); }, 4000);
                                                } else {
                                                    var errText = (response && response.data) ? response.data : 'Save failed.';
                                                    $msg.text('\u2716 ' + errText).css('color', '#c62828').show();
                                                }
                                            },
                                            error: function(xhr, status) {
                                                $btn.prop('disabled', false).html(originalHtml);
                                                var msgText = 'AJAX error - please try again.';
                                                if (status === 'timeout') {
                                                    msgText = 'Save timed out. WordPress may be slow right now - try again.';
                                                } else if (xhr && xhr.statusText) {
                                                    msgText = 'Save failed: ' + xhr.statusText;
                                                }
                                                $msg.text('\u2716 ' + msgText).css('color', '#c62828').show();
                                            }
                                        });
                                    });

                                    // === LM-BULK (June 2026): bulk-add via CSV paste ===
                                    // Sends the pasted CSV to the dp_linkmaster_bulk_add
                                    // handler, which APPENDS valid rows to the existing
                                    // map (never replaces), skips duplicates/invalid/over-cap,
                                    // and returns a report. On success we reload so the new
                                    // rows appear in the table above (the merged map is the
                                    // source of truth, re-rendered server-side on reload).
                                    $('#dp_lm_bulk_add_btn').on('click', function() {
                                        var $btn = $(this);
                                        var $msg = $('#dp_lm_bulk_msg');
                                        var csv = $('#dp_lm_bulk_csv').val();
                                        if (!csv || $.trim(csv) === '') {
                                            $msg.text('\u2716 Paste at least one "keyword, url" line first.').css('color', '#c62828').show();
                                            return;
                                        }
                                        var originalHtml = $btn.data('original-html') || $btn.html();
                                        $btn.data('original-html', originalHtml);
                                        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Importing...');
                                        $msg.hide();

                                        $.ajax({
                                            url: ajaxurl,
                                            type: 'POST',
                                            timeout: 30000,
                                            data: {
                                                action: 'dp_linkmaster_bulk_add',
                                                nonce: '<?php echo esc_js(wp_create_nonce("dynamic_post_nonce")); ?>',
                                                dp_lm_bulk_csv: csv
                                            },
                                            success: function(response) {
                                                $btn.prop('disabled', false).html(originalHtml);
                                                if (response && response.success) {
                                                    var d = response.data || {};
                                                    var msgText = d.message || 'Import complete.';
                                                    $msg.text('\u2713 ' + msgText).css('color', '#2e7d32').show();
                                                    // Reload to show the merged map in the table,
                                                    // but only if something was actually added.
                                                    if (d.added && d.added > 0) {
                                                        setTimeout(function() { window.location.reload(); }, 1800);
                                                    }
                                                } else {
                                                    var errText = (response && response.data) ? response.data : 'Import failed.';
                                                    $msg.text('\u2716 ' + errText).css('color', '#c62828').show();
                                                }
                                            },
                                            error: function(xhr, status) {
                                                $btn.prop('disabled', false).html(originalHtml);
                                                var msgText = 'AJAX error - please try again.';
                                                if (status === 'timeout') {
                                                    msgText = 'Import timed out. WordPress may be slow right now - try again.';
                                                } else if (xhr && xhr.statusText) {
                                                    msgText = 'Import failed: ' + xhr.statusText;
                                                }
                                                $msg.text('\u2716 ' + msgText).css('color', '#c62828').show();
                                            }
                                        });
                                    });
                                });
                                </script>

                                <!-- === LINKMASTER PATCH 3 / A1: Preview modal ===
                                     Bootstrap 3 modal markup matching the existing
                                     #terms_of_service_modal pattern used elsewhere
                                     in this template. Populated by the AJAX preview
                                     click handler above. -->
                                <div class="modal fade" id="dp_linkmaster_preview_modal" tabindex="-1" role="dialog" aria-labelledby="dp_linkmaster_preview_title">
                                    <div class="modal-dialog modal-lg" role="document">
                                        <div class="modal-content">
                                            <div class="modal-header">
                                                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                                                <h4 class="modal-title" id="dp_linkmaster_preview_title">Preview</h4>
                                            </div>
                                            <div class="modal-body" id="dp_linkmaster_preview_body" style="max-height:60vh; overflow-y:auto;">
                                                <!-- populated by AJAX preview handler -->
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <!-- === AREAS OF SERVICE (May 2026): storage + admin UI ===
                                 Saves the cities list + master keyword list + 3 global
                                 settings via AJAX. The page-generation engine that
                                 USES this data is live (it creates the local landing
                                 pages from this map). Tier
                                 gating matches Linkmaster: Free API sites get the tab
                                 visible but every input is disabled + upgrade banner. -->
                            <?php
                            // === TIER-3b-ungray (May 2026): tier-cap gate on gray-out class ===
                            // Same pattern as Linkmaster. Free's aos_cities cap is 1 → not
                            // grayed. Tier with cap=0 → grayed (none currently, future-proof).
                            $aos_pane_gray_class = ((isset($class) && is_object($class) && (int) $class->dp_get_my_cap('aos_cities') === 0)) ? 'dynamic-post-free-gray' : '';
                            ?>
                            <div class="tab-pane fade <?php echo esc_attr($aos_pane_gray_class); ?>" id="areas-of-service">
                                <div class="col-md-12">
                                    <?php
                                    // === AOS PATCH 1: tier flag ===
                                    // === TIER-3b-aos-ungray (May 2026): tier-cap-based gate ===
                                    // Was: $is_free_aos = true on any Free-key site, rendering
                                    // every input's "disabled" attribute → entire AoS UI dead.
                                    // Now: only true when tier cap === 0 (truly disabled).
                                    // Free's aos_cities cap is 1 → admin sees AoS fully enabled
                                    // but capped at 1 city + 2 keywords via TIER-2 row limits.
                                    $tier_aos_cap_ui = (isset($class) && is_object($class))
                                        ? (int) $class->dp_get_my_cap('aos_cities')
                                        : 0;
                                    $is_free_aos = ($tier_aos_cap_ui === 0);

                                    // Pre-fetch all published pages once for the
                                    // source-page dropdowns. get_pages() returns a
                                    // sorted list; we render the same <option> set
                                    // inside every keyword row's <select>.
                                    $dp_aos_all_pages = get_pages(array(
                                        'post_status' => 'publish',
                                        'sort_column' => 'menu_order,post_title',
                                    ));
                                    if (!is_array($dp_aos_all_pages)) { $dp_aos_all_pages = array(); }
                                    ?>

                                    <h4>Areas of Service &mdash; Local SEO Landing Page Generator</h4>

                                    <!-- === AOS-ADOPT (June 2026) Piece 1: READ-ONLY scan panel === -->
                                    <div class="panel panel-default" id="dp_aos_adopt_panel" style="margin-top:15px; margin-bottom:20px; border-color:#5bc0de;">
                                        <div class="panel-heading" style="background:#d9edf7; color:#31708f;">
                                            <strong><i class="fas fa-search"></i> Adopt existing pages (alternate parent) &mdash; Step 1: Scan (read-only)</strong>
                                        </div>
                                        <div class="panel-body">
                                            <p style="margin-top:0;">If you built Areas-of-Service pages manually under a different top-level page (for example <code>/legacy/</code>), enter that page's slug and click <strong>Scan</strong>. Scanning only <em>reads</em> and lists the direct child pages &mdash; it writes nothing and changes nothing.</p>
                                            <p><strong>What adopting does:</strong> it tags the listed pages so Dynamic Post recognizes and manages them alongside your generated Areas-of-Service pages &mdash; they show up in the AoS list, are counted, and are <strong>protected from the AoS &ldquo;Delete all&rdquo; tool</strong> so they can&rsquo;t be bulk-removed by accident. Adopting is <strong>non-destructive and reversible</strong>: the pages are never moved, retitled, re-published, given a new address, or deleted &mdash; they keep their current content and URLs and simply become managed. Adopted pages are treated as final landing pages, so the plugin will not insert an automatic city list into them (usually what you want for hand-built pages). You can un-adopt at any time.</p>
                                            <p style="color:#8a6d3b;"><strong>Two things to keep in mind:</strong> adopting is a tag, not a move &mdash; the pages stay in their current location with their current web addresses (they are not moved under <code>/areas-of-service/</code>). And adopt only <em>genuine</em> Areas-of-Service pages, since adopting unrelated pages would pull them into AoS tracking.</p>
                                            <div style="margin-bottom:10px;">
                                                <label for="dp_aos_parent_slug_scan" style="font-weight:600; margin-right:8px;">Parent page slug:</label>
                                                <input type="text" id="dp_aos_parent_slug_scan" value="<?php echo esc_attr(get_option('dp_aos_parent_slug', 'areas-of-service')); ?>" placeholder="legacy" style="width:220px;" <?php echo $is_free_aos ? 'disabled' : ''; ?>>
                                                <button type="button" id="dp_aos_adopt_scan_btn" class="button button-primary" style="margin-left:8px;" <?php echo $is_free_aos ? 'disabled' : ''; ?>>
                                                    <i class="fas fa-search"></i> Scan
                                                </button>
                                                <span id="dp_aos_adopt_scan_status" style="margin-left:10px; color:#666;"></span>
                                            </div>
                                            <div style="margin-bottom:10px;">
                                                <label class="custom-control custom-checkbox" style="font-weight:normal;">
                                                    <input type="checkbox" id="dp_aos_adopt_include_subpages" class="custom-control-input" value="1" />
                                                    <span class="custom-control-indicator"></span>
                                                    Include sub-pages (also list and adopt pages nested one level deeper, e.g. <code>/areas-of-service/city/leaf/</code>)
                                                </label>
                                            </div>
                                            <div id="dp_aos_adopt_scan_results" style="margin-top:10px;"></div>
                                            <div id="dp_aos_adopt_commit_wrap" style="display:none; margin-top:14px; padding-top:14px; border-top:1px solid #ddd;">
                                                <button type="button" id="dp_aos_adopt_commit_btn" class="button button-primary" style="background:#5cb85c; border-color:#4cae4c;">
                                                    <i class="fas fa-check"></i> Adopt these pages into Dynamic Post
                                                </button>
                                                <span id="dp_aos_adopt_commit_status" style="margin-left:10px; color:#666;"></span>
                                                <p style="margin-top:8px; color:#8a6d3b;"><small><strong>What this does:</strong> tags the listed pages so Dynamic Post recognizes and manages them. It does not move, edit, publish, or delete any page, and adopted pages are protected from the AoS "Delete all" tool. You can reverse this later.</small></p>
                                            </div>
                                        </div>
                                    </div>
                                    <script>
                                    (function($){
                                        $(function(){
                                            $('#dp_aos_adopt_scan_btn').on('click', function(){
                                                var slug = ($('#dp_aos_parent_slug_scan').val() || '').trim();
                                                var $status = $('#dp_aos_adopt_scan_status');
                                                var $out = $('#dp_aos_adopt_scan_results');
                                                if (!slug) { $status.css('color','#b71c1c').text('Enter a parent page slug first.'); return; }
                                                $status.css('color','#666').text('Scanning…');
                                                $out.html('');
                                                $('#dp_aos_adopt_commit_wrap').hide();
                                                $.post(ajaxurl, {
                                                    action: 'dp_aos_adopt_scan',
                                                    nonce: '<?php echo esc_js(wp_create_nonce("dynamic_post_nonce")); ?>',
                                                    parent_slug: slug,
                                                    include_subpages: $('#dp_aos_adopt_include_subpages').is(':checked') ? '1' : '0'
                                                }).done(function(resp){
                                                    if (!resp || !resp.success) {
                                                        $status.css('color','#b71c1c').text((resp && resp.data) ? resp.data : 'Scan failed.');
                                                        return;
                                                    }
                                                    var d = resp.data;
                                                    $status.css('color','#3c763d').text('Found ' + d.count + ' child page(s) under /' + slug + '/.');
                                                    var html = '<p>Parent: <strong>' + $('<div>').text(d.parent_title).html() + '</strong> ';
                                                    html += '(<a href="' + d.parent_url + '" target="_blank">' + d.parent_url + '</a>)';
                                                    html += d.parent_marked ? ' <span style="color:#3c763d;">[already AoS-managed]</span>' : '';
                                                    html += '</p>';
                                                    if (d.count === 0) {
                                                        html += '<div class="alert alert-warning">No direct child pages found under this parent.</div>';
                                                    } else {
                                                        html += '<table class="table table-striped"><thead><tr><th>Title</th><th>URL</th><th>Status</th><th>Currently managed?</th><th>Has sub-pages?</th></tr></thead><tbody>';
                                                        $.each(d.pages, function(i, p){
                                                            var managed = p.already_marked ? (p.adopted ? 'Adopted' : 'Generated') : 'No';
                                                            var isSub = (p.depth && p.depth >= 2);
                                                            html += '<tr>';
                                                            if (isSub) {
                                                                html += '<td style="padding-left:28px; color:#555;">&#8627; ' + $('<div>').text(p.title).html() + '</td>';
                                                            } else {
                                                                html += '<td>' + $('<div>').text(p.title).html() + '</td>';
                                                            }
                                                            html += '<td><a href="' + p.url + '" target="_blank">' + p.url + '</a></td>';
                                                            html += '<td>' + p.status + '</td>';
                                                            html += '<td>' + managed + '</td>';
                                                            html += '<td>' + (p.has_children ? 'Yes' : 'No') + '</td>';
                                                            html += '</tr>';
                                                        });
                                                        html += '</tbody></table>';
                                                        html += '<p style="color:#666;"><em>Read-only preview. Nothing has been adopted or changed yet. Review the list, then click <strong>Adopt these pages</strong> below.</em></p>';
                                                    }
                                                    $out.html(html);
                                                    // === Piece 3: reveal Adopt button after a successful scan with results ===
                                                    if (d.count > 0) {
                                                        $('#dp_aos_adopt_commit_wrap').show();
                                                        $('#dp_aos_adopt_commit_status').css('color','#666').text('');
                                                    } else {
                                                        $('#dp_aos_adopt_commit_wrap').hide();
                                                    }
                                                }).fail(function(){
                                                    $status.css('color','#b71c1c').text('Request failed (network or server error).');
                                                });
                                            });

                                            // === Piece 3: Adopt button handler (WRITE, with confirm) ===
                                            $('#dp_aos_adopt_commit_btn').on('click', function(){
                                                var slug = ($('#dp_aos_parent_slug_scan').val() || '').trim();
                                                var $cstatus = $('#dp_aos_adopt_commit_status');
                                                if (!slug) { $cstatus.css('color','#b71c1c').text('Run a Scan first.'); return; }
                                                if (!window.confirm('Adopt the listed child pages of /' + slug + '/ into Dynamic Post?\n\nThis tags them so the plugin can manage them. It does NOT move, edit, publish, or delete any page, and adopted pages are protected from the AoS "Delete all" tool. You can reverse this later.')) { return; }
                                                $cstatus.css('color','#666').text('Adopting…');
                                                $.post(ajaxurl, {
                                                    action: 'dp_aos_adopt_commit',
                                                    nonce: '<?php echo esc_js(wp_create_nonce("dynamic_post_nonce")); ?>',
                                                    parent_slug: slug,
                                                    include_subpages: $('#dp_aos_adopt_include_subpages').is(':checked') ? '1' : '0'
                                                }).done(function(resp){
                                                    if (!resp || !resp.success) {
                                                        $cstatus.css('color','#b71c1c').text((resp && resp.data) ? resp.data : 'Adopt failed.');
                                                        return;
                                                    }
                                                    var d = resp.data;
                                                    $cstatus.css('color','#3c763d').text('Done. ' + d.newly_adopted + ' newly adopted, ' + d.already + ' already adopted (' + d.total + ' total). Re-run Scan to see the "Currently managed?" column update.');
                                                }).fail(function(){
                                                    $cstatus.css('color','#b71c1c').text('Request failed (network or server error).');
                                                });
                                            });
                                        });
                                    })(jQuery);
                                    </script>
                                    <p>Generate <strong>"[keyword] in [city]"</strong> landing pages to capture long-tail local search traffic. The plugin will (in Patch AoS 2) create a 3-level page hierarchy: <code>/areas-of-service/{city}/{keyword-city}/</code>, each leaf page duplicating content from a chosen source page with canonical pointing back to the original.</p>

                                    <?php if ($is_free_aos) : ?>
                                        <div class="alert alert-warning" style="margin-bottom:20px;">
                                            <strong><i class="fas fa-lock" style="font-family:'Font Awesome 6 Free' !important; font-weight:900 !important;"></i> Areas of Service requires a Full API key.</strong><br>
                                            Bulk-generate local-SEO landing pages for every city you serve, with canonical links pointing back to your original service pages.
                                            <br>
                                            <a href="https://shop.service2client.com/subscribe-now/all/dynamic-content/wordpress-content-seo-plugin-m.html" class="button button-warning" target="_blank" style="margin-top:10px; color:#fff !important;">Upgrade to Full API Now $9.85</a>
                                        </div>
                                    <?php endif; ?>

                                    <div class="notice notice-warning inline" style="margin:0 0 20px 0; padding:12px; background:#fff8e1; border-left:4px solid #ffb300;">
                                        <p style="margin:0 0 6px 0;"><strong>SEO note about local landing pages:</strong></p>
                                        <p style="margin:0; font-size:13px;">Google has tightened its stance on near-duplicate "doorway pages" targeting many cities. Canonical tags help, and this is a widely-used technique, but best practice is to add at least one paragraph of city-unique content per page (local landmarks, office address, testimonial) so Google sees genuine value rather than pure templating. The plugin handles canonicals and structure; the city-specific content is your responsibility after generation.</p>
                                    </div>

                                    <!-- === AOS PATCH 9 (May 2026): SEO Scoring Expectations chart (collapsible) === -->
                                    <div style="margin:0 0 20px 0; border:1px solid #d0d7de; border-radius:6px; background:#f8f9fa;">
                                        <div id="dp_aos_seoChartHeader" style="padding:12px 16px; cursor:pointer; user-select:none; display:flex; align-items:center; justify-content:space-between;" onclick="dpAosToggleSeoChart()">
                                            <span style="font-weight:600; color:#1e5a8a;">
                                                <i class="fas fa-chart-bar" style="margin-right:8px;"></i>
                                                About SEO Scoring &mdash; what to expect from Rank Math, AIOSEO, and Yoast
                                            </span>
                                            <i id="dp_aos_seoChartCaret" class="fas fa-chevron-down" style="color:#666; transition:transform 0.2s ease;<?php echo get_option('dp_aos_enabled', 0) ? '' : ' transform:rotate(180deg);'; ?>"></i>
                                        </div>
                                        <div id="dp_aos_seoChartBody" style="display:<?php echo get_option('dp_aos_enabled', 0) ? 'none' : 'block'; ?>; padding:0 16px 16px 16px; border-top:1px solid #d0d7de;">
                                            <p style="margin:14px 0 8px 0; font-size:13px;">
                                                Generated AoS pages are SEO-optimized for the three major SEO plugins. Here's the score range you can expect out-of-the-box, before any manual editing.
                                            </p>
                                            <p style="margin:0 0 12px 0; font-size:12px; color:#666; font-style:italic;">
                                                Rows below are ordered from <strong>most complex / strict</strong> (Rank Math) to <strong>simplest / most guided</strong> (Yoast). Stricter checklists naturally produce lower out-of-the-box percentages &mdash; this is a property of the SEO plugin's grading curve, not a content quality issue.
                                            </p>
                                            <table style="width:100%; border-collapse:collapse; font-size:13px;" cellspacing="0" cellpadding="0">
                                                <thead>
                                                    <tr style="background:#1e5a8a; color:#fff;">
                                                        <th style="padding:10px; text-align:left; border:1px solid #ccc;">SEO Plugin</th>
                                                        <th style="padding:10px; text-align:left; border:1px solid #ccc;">What AoS Pages Achieve</th>
                                                        <th style="padding:10px; text-align:left; border:1px solid #ccc;">Notes</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <tr style="background:#fff;">
                                                        <td style="padding:10px; border:1px solid #ccc;"><strong>Rank Math</strong><br><small style="color:#666;">most features, strictest checklist</small></td>
                                                        <td style="padding:10px; border:1px solid #ccc; color:#1976d2; font-weight:600;">71&ndash;75%</td>
                                                        <td style="padding:10px; border:1px solid #ccc;">At the typical ceiling for content not yet optimized with Rank Math's paid <em>Content AI</em> service. Most Rank Math users see similar scores on their own hand-written content in the free version.</td>
                                                    </tr>
                                                    <tr style="background:#f8f9fa;">
                                                        <td style="padding:10px; border:1px solid #ccc;"><strong>All in One SEO (AIOSEO)</strong><br><small style="color:#666;">middle complexity</small></td>
                                                        <td style="padding:10px; border:1px solid #ccc; color:#2e7d32; font-weight:600;">85%+</td>
                                                        <td style="padding:10px; border:1px solid #ccc;">Excellent &mdash; within 5% of the theoretical maximum for a templated page.</td>
                                                    </tr>
                                                    <tr style="background:#fff;">
                                                        <td style="padding:10px; border:1px solid #ccc;"><strong>Yoast SEO</strong><br><small style="color:#666;">simplest, most guided</small></td>
                                                        <td style="padding:10px; border:1px solid #ccc; color:#2e7d32; font-weight:600;">&#10003; Green on SEO &amp; Readability</td>
                                                        <td style="padding:10px; border:1px solid #ccc;">Topped out &mdash; no further gain possible without manual editing of each page.</td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                            <p style="margin:14px 0 0 0; font-size:12px; color:#666; font-style:italic;">
                                                Scores reflect real test results on the development site after applying all built-in AoS optimization passes (title length enforcement, meta description padding, focus-keyword matching, image alt rewriting, outbound authority link injection). Individual page scores will vary based on source page content length and quality.
                                            </p>
                                        </div>
                                    </div>
                                    <script>
                                    function dpAosToggleSeoChart() {
                                        var body = document.getElementById('dp_aos_seoChartBody');
                                        var caret = document.getElementById('dp_aos_seoChartCaret');
                                        if (!body || !caret) { return; }
                                        if (body.style.display === 'none' || body.style.display === '') {
                                            body.style.display = 'block';
                                            caret.style.transform = 'rotate(180deg)';
                                        } else {
                                            body.style.display = 'none';
                                            caret.style.transform = 'rotate(0deg)';
                                        }
                                    }
                                    </script>
                                    <!-- === End AoS 9 SEO Scoring Expectations chart === -->

                                    <!-- === Global Settings card === -->
                                    <div style="background:#f8f9fa; padding:20px; border-radius:6px; border:2px solid #337ab7; margin-bottom:20px;">
                                        <h4 style="margin-top:0;">Global Settings</h4>

                                        <div class="form-group">
                                            <label class="custom-control custom-checkbox">
                                                <input type="checkbox" id="dp_aos_enabled" name="dp_aos_enabled" class="custom-control-input" value="1" <?php checked(1, get_option('dp_aos_enabled', 0)); ?> <?php echo $is_free_aos ? 'disabled' : ''; ?>>
                                                <span class="custom-control-indicator"></span>
                                                <strong>Enable Areas of Service</strong> (master on/off &mdash; also requires Patch AoS 2 to be installed to actually generate pages)
                                            </label>
                                        </div>

                                        <div class="form-group" id="dp_aos_title_pattern_group">
                                            <label><strong>Title pattern</strong></label>
                                            <?php $aos_title_pat = get_option('dp_aos_title_pattern', '{keyword} in {city}'); ?>
                                            <select id="dp_aos_title_pattern" name="dp_aos_title_pattern" class="form-control" style="max-width:300px;" <?php echo $is_free_aos ? 'disabled' : ''; ?>>
                                                <option value="{keyword} in {city}" <?php selected($aos_title_pat, '{keyword} in {city}'); ?>>Keyword in City (e.g. "Tax Preparation in Los Angeles")</option>
                                                <option value="{keyword} {city}" <?php selected($aos_title_pat, '{keyword} {city}'); ?>>Keyword City (e.g. "Tax Preparation Los Angeles")</option>
                                                <!-- === AOS PATCH 7 (May 2026): keyword-only option for area-keyword usage === -->
                                                <option value="{keyword}" <?php selected($aos_title_pat, '{keyword}'); ?>>Keyword only (e.g. "Tax Preparer Hollywood" &mdash; for when the keyword already contains a location)</option>
                                            </select>
                                            <small class="text-muted">Used for both the page title and H1. Slug is auto-generated from this pattern.</small>
                                        </div>

                                        <div class="form-group" style="margin-bottom:0;">
                                            <label><strong>Default post status for generated pages</strong></label>
                                            <?php $aos_post_status = get_option('dp_aos_post_status', 'draft'); ?>
                                            <select id="dp_aos_post_status" name="dp_aos_post_status" class="form-control" style="max-width:300px;" <?php echo $is_free_aos ? 'disabled' : ''; ?>>
                                                <option value="draft"   <?php selected($aos_post_status, 'draft');   ?>>Draft (review before publish &mdash; recommended)</option>
                                                <option value="pending" <?php selected($aos_post_status, 'pending'); ?>>Pending Review</option>
                                                <option value="publish" <?php selected($aos_post_status, 'publish'); ?>>Publish Immediately</option>
                                            </select>
                                            <small class="text-muted">Generating ~125 pages straight to "publish" is risky. Draft lets you review.</small>
                                        </div>

                                        <!-- === AOS-ADOPT (June 2026) Piece 2: parent slug + structure mode === -->
                                        <hr style="margin:20px 0;">
                                        <h5 style="margin-top:0;">Page Location &amp; Structure</h5>
                                        <div class="form-group">
                                            <label for="dp_aos_parent_slug"><strong>Parent page slug</strong></label>
                                            <input type="text" id="dp_aos_parent_slug" name="dp_aos_parent_slug" class="form-control" style="max-width:300px;" value="<?php echo esc_attr(get_option('dp_aos_parent_slug', 'areas-of-service')); ?>" placeholder="areas-of-service" <?php echo $is_free_aos ? 'disabled' : ''; ?>>
                                            <small class="text-muted">Top-level page the AoS pages live under. Default <code>areas-of-service</code>. Set to an existing page's slug (e.g. <code>legacy</code>) to use a hand-built section. <em>Takes effect for generation in a later step.</em></small>
                                        </div>
                                        <div class="form-group" style="margin-bottom:0;">
                                            <label><strong>Page structure</strong></label>
                                            <?php $aos_structure_val = get_option('dp_aos_structure', 'nested'); ?>
                                            <select id="dp_aos_structure" name="dp_aos_structure" class="form-control" style="max-width:300px;" <?php echo $is_free_aos ? 'disabled' : ''; ?>>
                                                <option value="nested" <?php selected($aos_structure_val, 'nested'); ?>>Nested &mdash; /{parent}/{city}/{leaf}/ (classic)</option>
                                                <option value="flat"   <?php selected($aos_structure_val, 'flat');   ?>>Flat &mdash; /{parent}/{leaf}/ (no city tier)</option>
                                            </select>
                                            <small class="text-muted">Choose <strong>Flat</strong> for sections like <code>/legacy/</code> that have no city level. <em>Generation honors this in a later step; saving it now only stores your choice.</em></small>
                                        </div>

                                        <!-- === AOS PATCH 2b: SEO templates section === -->
                                        <hr style="margin:20px 0;">
                                        <h5 style="margin-top:0;">SEO Content Templates</h5>
                                        <p style="margin-bottom:15px;"><small class="text-muted">Used by Patch AoS 2c when generating pages. Available tokens: <code>{keyword}</code>, <code>{city}</code>, <code>{source_title}</code>. Leave blank to use built-in defaults.</small></p>

                                        <div class="form-group">
                                            <label><strong>Intro paragraph template</strong></label>
                                            <textarea id="dp_aos_intro_template" name="dp_aos_intro_template" class="form-control" rows="3" maxlength="2000" placeholder="Looking for a trusted {keyword} in {city}? Our team has been serving clients in {city} and the surrounding area..." <?php echo $is_free_aos ? 'disabled' : ''; ?>><?php echo esc_textarea(get_option('dp_aos_intro_template', '')); ?></textarea>
                                            <small class="text-muted">Prepended below the H2 on every generated page (max 2000 chars).</small>
                                            <!-- === AOS PATCH 2b-grok: Get Help from Grok button === -->
                                            <div style="margin-top:8px;">
                                                <button type="button" id="dp_aos_grok_intro_btn" class="button" <?php echo $is_free_aos ? 'disabled' : ''; ?>>
                                                    <i class="fas fa-robot"></i> Get Help from Grok
                                                </button>
                                                <span id="dp_aos_grok_intro_msg" style="margin-left:10px; font-size:13px; color:#666;">Click to have Grok write an SEO-friendly intro template using {keyword} and {city} tokens.</span>
                                            </div>
                                        </div>

                                        <div class="form-group">
                                            <label><strong>Body H3 subheading template</strong></label>
                                            <input type="text" id="dp_aos_body_h3_template" name="dp_aos_body_h3_template" class="form-control" maxlength="200" placeholder="{keyword} Services in {city}" value="<?php echo esc_attr(get_option('dp_aos_body_h3_template', '')); ?>" <?php echo $is_free_aos ? 'disabled' : ''; ?>>
                                            <small class="text-muted">Inserted as an H3 before the 3rd paragraph of source content (max 200 chars).</small>
                                        </div>

                                        <div class="form-group">
                                            <label><strong>Meta description template</strong></label>
                                            <textarea id="dp_aos_meta_desc_template" name="dp_aos_meta_desc_template" class="form-control" rows="2" maxlength="500" placeholder="Looking for a {keyword} in {city}? {source_excerpt}" <?php echo $is_free_aos ? 'disabled' : ''; ?>><?php echo esc_textarea(get_option('dp_aos_meta_desc_template', '')); ?></textarea>
                                            <small class="text-muted">Additional token: <code>{source_excerpt}</code> (first 100 chars of source body). Final output capped at 160 chars. Written to Yoast's <code>_yoast_wpseo_metadesc</code> postmeta on each generated page.</small>
                                        </div>

                                        <!-- === AOS PATCH 2b-grok-toggle (May 2026): per-page Grok customization === -->
                                        <hr style="margin:20px 0;">
                                        <div class="form-group" style="margin-bottom:0;">
                                            <label class="custom-control custom-checkbox">
                                                <input type="checkbox" id="dp_aos_grok_perpage" name="dp_aos_grok_perpage" class="custom-control-input" value="1" <?php checked(1, get_option('dp_aos_grok_perpage', 0)); ?> <?php echo $is_free_aos ? 'disabled' : ''; ?>>
                                                <span class="custom-control-indicator"></span>
                                                <strong>Have Grok customize the intro paragraph per page</strong>
                                            </label>
                                            <small class="text-muted" style="display:block; margin-top:6px; padding-left:24px;">
                                                When OFF (default): same intro template used for all generated pages with simple <code>{keyword}</code> / <code>{city}</code> substitution.<br>
                                                When ON: Grok rewrites the intro fresh for each page using that page's specific keyword and city. <strong>Costs 1 Grok credit per generated page.</strong> Strongest defense against duplicate-content SEO penalties.<br>
                                                <em>If Grok fails mid-batch, the entire generation run aborts. Run dry-run preview to see credit cost before generating.</em>
                                            </small>
                                        </div>

                                        <!-- === v9.10: AoS Content Refresh minimum page age === -->
                                        <hr style="margin:20px 0;">
                                        <div class="form-group" style="margin-bottom:0;">
                                            <label><strong>AoS Content Refresh &mdash; minimum page age</strong></label>
                                            <div style="padding-left:4px; margin-top:6px;">
                                                <input type="number" id="dp_aosr_min_age_days" name="dp_aosr_min_age_days"
                                                    min="90" max="180" step="1"
                                                    value="<?php echo esc_attr((int) get_option('dp_aosr_min_age_days', 120)); ?>"
                                                    style="width:90px;" <?php echo $is_free_aos ? 'disabled' : ''; ?>>
                                                <span style="margin-left:6px; color:#50575e;">days</span>
                                            </div>
                                            <small class="text-muted" style="display:block; margin-top:6px;">
                                                How old an AoS page must be before the Content Refresh tool will consider it. A page younger than this hasn't had a fair chance to accumulate views, so refreshing it early just burns credits. <strong>Range 90&ndash;180 days (default 120); values outside the range are clamped.</strong>
                                            </small>
                                        </div>

                                        <!-- === AOS PATCH 4 (May 2026): canonical strategy === -->
                                        <hr style="margin:20px 0;">
                                        <div class="form-group" style="margin-bottom:0;">
                                            <label><strong>Canonical link strategy for generated pages</strong></label>
                                            <?php $aos_canonical_mode = get_option('dp_aos_canonical_mode', 'to_source'); ?>
                                            <?php if (!in_array($aos_canonical_mode, array('to_source','self','noindex'), true)) { $aos_canonical_mode = 'to_source'; } ?>
                                            <div style="padding-left:4px;">
                                                <label class="custom-control custom-radio" style="display:block; margin-bottom:8px;">
                                                    <input type="radio" name="dp_aos_canonical_mode" value="to_source" class="custom-control-input" <?php checked($aos_canonical_mode, 'to_source'); ?> <?php echo $is_free_aos ? 'disabled' : ''; ?>>
                                                    <span class="custom-control-indicator"></span>
                                                    <strong>Canonical to source</strong> (default, conservative)
                                                    <span style="display:block; padding-left:24px; color:#666; font-size:12px;">AoS page's <code>&lt;link rel="canonical"&gt;</code> points to the source page it was built from. Consolidates link equity to the source. AoS pages won't compete with source for rankings.</span>
                                                </label>
                                                <label class="custom-control custom-radio" style="display:block; margin-bottom:8px;">
                                                    <input type="radio" name="dp_aos_canonical_mode" value="self" class="custom-control-input" <?php checked($aos_canonical_mode, 'self'); ?> <?php echo $is_free_aos ? 'disabled' : ''; ?>>
                                                    <span class="custom-control-indicator"></span>
                                                    <strong>Self-canonical</strong> (aggressive)
                                                    <span style="display:block; padding-left:24px; color:#666; font-size:12px;">Each AoS page declares itself authoritative. Aims for each page to rank for <code>{keyword} in {city}</code> long-tail terms. <strong>Use Grok per-page customization (above)</strong> to make each page sufficiently different from the source — otherwise Google may flag as duplicate.</span>
                                                </label>
                                                <label class="custom-control custom-radio" style="display:block; margin-bottom:0;">
                                                    <input type="radio" name="dp_aos_canonical_mode" value="noindex" class="custom-control-input" <?php checked($aos_canonical_mode, 'noindex'); ?> <?php echo $is_free_aos ? 'disabled' : ''; ?>>
                                                    <span class="custom-control-indicator"></span>
                                                    <strong>No-index (paid landing / internal nav only)</strong>
                                                    <span style="display:block; padding-left:24px; color:#666; font-size:12px;">Self-canonical + <code>&lt;meta name="robots" content="noindex,follow"&gt;</code>. AoS pages won't appear in organic search at all. Use when AoS pages are for AdWords landing pages or internal navigation only.</span>
                                                </label>
                                            </div>
                                            <small class="text-muted" style="display:block; margin-top:8px;">Applied via Yoast/Rank Math/AIOSEO filters when active, or via direct <code>&lt;head&gt;</code> emission when no SEO plugin is detected.</small>
                                        </div>
                                         <!-- === AoS AUTO-REFRESH toggle (NEW): Enterprise/Agency only (ai_rewrite_aos>=2) === -->
                                        <hr style="margin:20px 0;">
                                        <div class="form-group" style="margin-bottom:0;">
                                            <label><strong>Automatic AoS optimization</strong></label>
                                            <div style="padding-left:4px; margin-top:6px;">
                                                <?php
                                                $aosr_auto_cap = (isset($class) && is_object($class)) ? (int) $class->dp_get_my_cap('ai_rewrite_aos') : 0;
                                                $aosr_auto_ok  = ($aosr_auto_cap >= 2);
                                                $aosr_auto_on  = (get_option('dp_aosr_auto_enabled', '') === '1');
                                                if ($aosr_auto_ok) :
                                                ?>
                                                <label class="custom-control custom-checkbox">
                                                    <input type="checkbox" id="dp_aosr_auto_enabled" class="custom-control-input" value="1" <?php checked($aosr_auto_on); ?>>
                                                    <span class="custom-control-indicator"></span>
                                                    <strong>Have Grok optimize the bottom 25% of AoS pages automatically, every 30 days</strong>
                                                </label>
                                                <span id="dp_aosr_auto_status" style="margin-left:10px; color:#50575e;"></span>
                                                <script>
                                                (function($){
                                                    var $t = $('#dp_aosr_auto_enabled');
                                                    if (!$t.length) { return; }
                                                    $t.on('change', function(){
                                                        var on = $t.is(':checked') ? '1' : '0';
                                                        var $s = $('#dp_aosr_auto_status');
                                                        $s.css('color', '#50575e').text('Saving\u2026');
                                                        $.post(ajaxurl, {
                                                            action: 'dp_aosr_auto_save',
                                                            nonce: '<?php echo esc_js(wp_create_nonce('dynamic_post_nonce')); ?>',
                                                            enabled: on
                                                        }).done(function(r){
                                                            if (r && r.success) { $s.css('color', '#2e7d32').text((r.data && r.data.message) ? r.data.message : 'Saved.'); }
                                                            else { $s.css('color', '#b32d2e').text((r && r.data) ? r.data : 'Save failed.'); $t.prop('checked', !$t.is(':checked')); }
                                                        }).fail(function(){ $s.css('color', '#b32d2e').text('Request failed.'); $t.prop('checked', !$t.is(':checked')); });
                                                    });
                                                })(jQuery);
                                                </script>
                                                <?php else : ?>
                                                <label class="custom-control custom-checkbox" style="opacity:0.6;">
                                                    <input type="checkbox" class="custom-control-input" value="1" disabled>
                                                    <span class="custom-control-indicator"></span>
                                                    Have Grok optimize the bottom 25% of AoS pages automatically, every 30 days
                                                </label>
                                                <div style="margin-top:8px;">
                                                    <a href="https://shop.service2client.com/subscribe-now/all/dynamic-content/wordpress-content-seo-plugin-m.html" class="button button-warning" target="_blank" style="color:#fff !important;">Upgrade to Enterprise for automatic optimization</a>
                                                </div>
                                                <?php endif; ?>
                                            </div>
                                            <small class="text-muted" style="display:block; margin-top:6px;">
                                                When on, Grok rewrites the intro and body of your lowest-performing AoS pages on a rolling 30-day cycle (starting the day you turn this on), skipping any locked or reviewed page, and stopping when Grok credits run out. Every change is saved as a WordPress revision you can revert. Off by default.
                                            </small>
                                        </div>   
                                        <!-- === AOS PATCH 5 (May 2026): Menu integration === -->
                                        <hr style="margin:20px 0;">
                                        <div class="form-group" style="margin-bottom:0;">
                                            <label class="custom-control custom-checkbox">
                                                <input type="checkbox" id="dp_aos_menu_enabled" name="dp_aos_menu_enabled" class="custom-control-input" value="1" <?php checked(1, get_option('dp_aos_menu_enabled', 0)); ?> <?php echo $is_free_aos ? 'disabled' : ''; ?>>
                                                <span class="custom-control-indicator"></span>
                                                <strong>Add AoS pages to a navigation menu</strong>
                                            </label>
                                            <small class="text-muted" style="display:block; margin-top:6px; padding-left:24px;">
                                                When ON: AoS parent + city pages are added as menu items in your chosen navigation menu. Leaf pages are NOT added (they're discoverable via city pages). Adds are <strong>additive only</strong> &mdash; never modifies or removes admin-added menu items.<br>
                                                When OFF (default): AoS does not touch any menus. REFRESH page to see Linkmaster updates. 
                                            </small>

                                            <div style="padding-left:24px; margin-top:12px;">
                                                <label><strong>Target menu</strong></label>
                                                <?php
                                                $aos_menu_id      = (string) get_option('dp_aos_menu_id', '0');
                                                $available_menus  = wp_get_nav_menus();
                                                ?>
                                                <select id="dp_aos_menu_id" name="dp_aos_menu_id" class="form-control" style="max-width:400px;" <?php echo $is_free_aos ? 'disabled' : ''; ?>>
                                                    <option value="0" <?php selected($aos_menu_id, '0'); ?>>&mdash; Pick a menu &mdash;</option>
                                                    <option value="__create__" <?php selected($aos_menu_id, '__create__'); ?>>Auto-create new menu "Areas of Service"</option>
                                                    <?php if (!empty($available_menus) && !is_wp_error($available_menus)): ?>
                                                        <optgroup label="Existing menus">
                                                            <?php foreach ($available_menus as $menu_obj): ?>
                                                                <option value="<?php echo (int) $menu_obj->term_id; ?>" <?php selected($aos_menu_id, (string) $menu_obj->term_id); ?>>
                                                                    <?php echo esc_html($menu_obj->name); ?>
                                                                </option>
                                                            <?php endforeach; ?>
                                                        </optgroup>
                                                    <?php endif; ?>
                                                </select>
                                                <small class="text-muted" style="display:block; margin-top:6px;">
                                                    "Auto-create new menu" creates a fresh menu called "Areas of Service" on first page generation. <strong>It does NOT auto-assign the menu to any theme location</strong> &mdash; you'll need to assign it via Appearance &rarr; Menus &rarr; Manage Locations after first generation.
                                                </small>
                                                <!-- === AOS PATCH 5c (May 2026): explanatory note about menu hierarchy === -->
                                                <small class="text-muted" style="display:block; margin-top:6px; padding:8px 10px; background:#fffbea; border-left:3px solid #f57c00; border-radius:3px;">
                                                    <strong>Note:</strong> AoS adds a two-level menu &mdash; the <em>Areas of Service</em> parent page plus each <em>city</em> page. Individual service (leaf) pages such as <em>"Tax Preparer in Dallas"</em> are <strong>not</strong> added to the navigation menu; they're discoverable via the city page's auto-list (or your theme's child-page rendering).
                                                </small>

                                                <!-- === AOS PATCH 5b (May 2026): menu cleanup toggle === -->
                                                <div style="margin-top:14px;">
                                                    <label class="custom-control custom-checkbox">
                                                        <input type="checkbox" id="dp_aos_menu_cleanup_on_delete" name="dp_aos_menu_cleanup_on_delete" class="custom-control-input" value="1" <?php checked(1, get_option('dp_aos_menu_cleanup_on_delete', 1)); ?> <?php echo $is_free_aos ? 'disabled' : ''; ?>>
                                                        <span class="custom-control-indicator"></span>
                                                        <strong>Remove menu items when AoS pages are deleted</strong>
                                                    </label>
                                                    <small class="text-muted" style="display:block; margin-top:4px; padding-left:24px;">
                                                        When ON (default): if you delete AoS pages via the Delete buttons below, their matching menu items are also removed (prevents broken menu links).<br>
                                                        When OFF: deleted AoS pages leave their menu items behind as orphans. You'll need to clean them up via Appearance &rarr; Menus.<br>
                                                        <em>Only applies when menu integration above is ON.</em>
                                                    </small>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- === CORNERSTONE (June 2026): Yoast cornerstone toggle === -->
                                        <hr style="margin:20px 0;">
                                        <div class="form-group" style="margin-bottom:0;">
                                            <label class="custom-control custom-checkbox">
                                                <input type="checkbox" id="dp_aos_cornerstone" name="dp_aos_cornerstone" class="custom-control-input" value="1" <?php checked(1, get_option('dp_aos_cornerstone', 0)); ?> <?php echo $is_free_aos ? 'disabled' : ''; ?>>
                                                <span class="custom-control-indicator"></span>
                                                <strong>Flag AoS parent &amp; city pages as Yoast cornerstone content</strong>
                                            </label>
                                            <small class="text-muted" style="display:block; margin-top:6px; padding-left:24px;">
                                                When ON: newly generated AoS parent and city pages are marked as Yoast "cornerstone content" (a priority-SEO signal). Leaf pages are not flagged, to keep the cornerstone set focused. Only affects sites using Yoast SEO; harmless on others.<br>
                                                When OFF (default): AoS does not touch your cornerstone settings. Turning this off never removes a cornerstone flag you set yourself &mdash; it only stops AoS from adding new ones.
                                            </small>
                                        </div>

                                        <!-- === AOS PATCH 6b (May 2026): auto-list child pages toggle === -->
                                        <hr style="margin:20px 0;">
                                        <div class="form-group" style="margin-bottom:0;">
                                            <label class="custom-control custom-checkbox">
                                                <input type="checkbox" id="dp_aos_autolist_children" name="dp_aos_autolist_children" class="custom-control-input" value="1" <?php checked(1, get_option('dp_aos_autolist_children', 1)); ?> <?php echo $is_free_aos ? 'disabled' : ''; ?>>
                                                <span class="custom-control-indicator"></span>
                                                <strong>Auto-list child pages on AoS parent &amp; city pages</strong>
                                            </label>
                                            <small class="text-muted" style="display:block; margin-top:6px; padding-left:24px;">
                                                When ON (default): the AoS parent page (<code>/areas-of-service/</code>) automatically displays a bulleted list of city pages, and each city page displays a list of its service pages. Each entry includes a brief excerpt. Some themes will duplicate the listings, there is nothing that can be done about this.<br>
                                                When OFF: turn off if your theme already renders a list of child pages on parent pages, so you don't get a duplicate list.
                                            </small>
                                        </div>

                                        <!-- === AOS PATCH 8d (May 2026): outbound authority link toggle === -->
                                        <hr style="margin:20px 0;">
                                        <div class="form-group" style="margin-bottom:0;">
                                            <label class="custom-control custom-checkbox">
                                                <input type="checkbox" id="dp_aos_outbound_enabled" name="dp_aos_outbound_enabled" class="custom-control-input" value="1" <?php checked(1, get_option('dp_aos_outbound_enabled', 1)); ?> <?php echo $is_free_aos ? 'disabled' : ''; ?>>
                                                <span class="custom-control-indicator"></span>
                                                <strong>Inject outbound authority link in AoS pages</strong>
                                            </label>
                                            <small class="text-muted" style="display:block; margin-top:6px; padding-left:24px;">
                                                When ON (default): each generated AoS page gets one outbound link in the intro paragraph, rotated through a pool of authority domains (IRS, SBA, SEC, ConsumerFinance, GAO, AICPA, NIST, Congress, Service2Client). Helps Rank Math &amp; AIOSEO SEO scores by satisfying the "outbound links" check.<br>
                                                When OFF: no outbound link is injected. You may need to add your own outbound links manually.
                                            </small>
                                        </div>
                                    </div>

                                    <!-- === C-track 3a-i (June 2026): HQ Business Info (NAP) card === -->
                                    <?php
                                    $dp_biz_name    = get_option('dp_aos_biz_name', get_bloginfo('name'));
                                    $dp_biz_street  = get_option('dp_aos_biz_street', '');
                                    $dp_biz_city    = get_option('dp_aos_biz_city', '');
                                    $dp_biz_region  = get_option('dp_aos_biz_region', '');
                                    $dp_biz_postal  = get_option('dp_aos_biz_postal', '');
                                    $dp_biz_country = get_option('dp_aos_biz_country', '');
                                    $dp_biz_phone   = get_option('dp_aos_biz_phone', '');
                                    $dp_biz_type    = get_option('dp_aos_biz_type', 'ProfessionalService');
                                    $dp_biz_types   = array(
                                        'ProfessionalService' => 'Professional Service (generic)',
                                        'AccountingService'   => 'Accounting Service',
                                        'FinancialService'    => 'Financial Service',
                                        'Attorney'            => 'Attorney / Legal',
                                        'LocalBusiness'       => 'Local Business (generic)',
                                    );
                                    // === C-track 3a-i gating (June 2026): NAP card is a Full+ feature ===
                                    // Per the tier decision, business info / LocalBusiness schema is
                                    // available on Full API and up; it grays out on the Free tier.
                                    // dp_get_my_tier() returns 'free' only for Free-API sites. (We use
                                    // a dedicated flag instead of $is_free_aos, because base AoS stays
                                    // enabled-but-capped on Free while this card is intentionally Full+.)
                                    $dp_aos_biz_locked = (isset($class) && is_object($class) && $class->dp_get_my_tier() === 'free');
                                    // === C-track 3a-ii-B (June 2026): Google CID is a Premium/Enterprise feature ===
                                    $dp_aos_cid_allowed = (isset($class) && is_object($class) && in_array($class->dp_get_my_tier(), array('premium', 'enterprise'), true));
                                    // Detect an active SEO plugin so we can point the admin to where
                                    // their existing NAP lives. We link to it; we do not scrape it.
                                    $dp_seo_active_name = '';
                                    $dp_seo_active_link = '';
                                    if (class_exists('RankMath')) {
                                        $dp_seo_active_name = 'Rank Math';
                                        $dp_seo_active_link = admin_url('admin.php?page=rank-math-options-titles');
                                    } elseif (class_exists('WPSEO_Options')) {
                                        $dp_seo_active_name = 'Yoast SEO';
                                        $dp_seo_active_link = admin_url('admin.php?page=wpseo_page_settings');
                                    } elseif (class_exists('AIOSEO')) {
                                        $dp_seo_active_name = 'All in One SEO';
                                        $dp_seo_active_link = admin_url('admin.php?page=aioseo-local-seo');
                                    }
                                    ?>
                                    <div id="dp_aos_biz_card" style="background:#f8f9fa; padding:20px; border-radius:6px; border:2px solid #337ab7; margin-bottom:20px;">
                                        <h4 style="margin-top:0;">Business Info for Local Schema <small style="color:#666; font-weight:normal;">(Name, Address, Phone)</small></h4>
                                        <p style="color:#555; margin-bottom:12px;">These details power the LocalBusiness schema on your Areas of Service pages, which helps you show up in local "near me" searches. <strong>Keep them consistent with the business info already on your site</strong> &mdash; mismatched Name/Address/Phone can hurt local rankings.</p>

                                        <?php if ($dp_aos_biz_locked) : ?>
                                        <div class="alert alert-warning" style="margin-bottom:15px;">
                                            <i class="fas fa-lock"></i>
                                            Business info &amp; LocalBusiness schema is a <strong>Full plan</strong> feature.
                                            <a href="https://shop.service2client.com/subscribe-now/all/dynamic-content/wordpress-content-seo-plugin-m.html" target="_blank" rel="noopener">Upgrade to unlock &rarr;</a>
                                        </div>
                                        <?php endif; ?>

                                        <div class="alert alert-info" style="margin-bottom:15px;">
                                            <i class="fas fa-info-circle"></i>
                                            Your WordPress site title is <strong><?php echo esc_html(get_bloginfo('name')); ?></strong> (edit at <a href="<?php echo esc_url(admin_url('options-general.php')); ?>">Settings &rarr; General</a>).
                                            <?php if ($dp_seo_active_name !== '') : ?>
                                                Your site also runs <strong><?php echo esc_html($dp_seo_active_name); ?></strong>, which may publish a business address/phone &mdash; review it under <a href="<?php echo esc_url($dp_seo_active_link); ?>"><?php echo esc_html($dp_seo_active_name); ?> &rarr; Local SEO</a> and make sure it matches the fields below.
                                            <?php endif; ?>
                                        </div>

                                        <div class="form-group">
                                            <label><strong>Business name</strong></label>
                                            <input type="text" id="dp_aos_biz_name" class="form-control" value="<?php echo esc_attr($dp_biz_name); ?>" <?php echo $dp_aos_biz_locked ? 'disabled' : ''; ?>>
                                        </div>
                                        <div class="form-group">
                                            <label><strong>Street address</strong></label>
                                            <input type="text" id="dp_aos_biz_street" class="form-control" value="<?php echo esc_attr($dp_biz_street); ?>" placeholder="123 Main St" <?php echo $dp_aos_biz_locked ? 'disabled' : ''; ?>>
                                        </div>
                                        <div class="row">
                                            <div class="col-md-5">
                                                <div class="form-group">
                                                    <label><strong>City</strong></label>
                                                    <input type="text" id="dp_aos_biz_city" class="form-control" value="<?php echo esc_attr($dp_biz_city); ?>" <?php echo $dp_aos_biz_locked ? 'disabled' : ''; ?>>
                                                </div>
                                            </div>
                                            <div class="col-md-3">
                                                <div class="form-group">
                                                    <label><strong>State / Region</strong></label>
                                                    <input type="text" id="dp_aos_biz_region" class="form-control" value="<?php echo esc_attr($dp_biz_region); ?>" <?php echo $dp_aos_biz_locked ? 'disabled' : ''; ?>>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-group">
                                                    <label><strong>Postal code</strong></label>
                                                    <input type="text" id="dp_aos_biz_postal" class="form-control" value="<?php echo esc_attr($dp_biz_postal); ?>" <?php echo $dp_aos_biz_locked ? 'disabled' : ''; ?>>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="row">
                                            <div class="col-md-4">
                                                <div class="form-group">
                                                    <label><strong>Country</strong></label>
                                                    <input type="text" id="dp_aos_biz_country" class="form-control" value="<?php echo esc_attr($dp_biz_country); ?>" placeholder="US" <?php echo $dp_aos_biz_locked ? 'disabled' : ''; ?>>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-group">
                                                    <label><strong>Phone</strong></label>
                                                    <input type="text" id="dp_aos_biz_phone" class="form-control" value="<?php echo esc_attr($dp_biz_phone); ?>" placeholder="(555) 555-0100" <?php echo $dp_aos_biz_locked ? 'disabled' : ''; ?>>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-group">
                                                    <label><strong>Business type</strong></label>
                                                    <select id="dp_aos_biz_type" class="form-control" <?php echo $dp_aos_biz_locked ? 'disabled' : ''; ?>>
                                                        <?php foreach ($dp_biz_types as $bt_val => $bt_label) : ?>
                                                            <option value="<?php echo esc_attr($bt_val); ?>" <?php selected($dp_biz_type, $bt_val); ?>><?php echo esc_html($bt_label); ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>
                                            </div>
                                        </div>
                                        <?php
                                        // === v10.10 (Aug 2026): optional org-schema enrichment fields ===
                                        $dp_biz_logo    = get_option('dp_aos_biz_logo', '');
                                        $dp_biz_desc    = get_option('dp_aos_biz_desc', '');
                                        $dp_biz_founded = get_option('dp_aos_biz_founded', '');
                                        $dp_biz_emp     = get_option('dp_aos_biz_employees', '');
                                        $dp_biz_hours   = get_option('dp_aos_biz_hours', '');
                                        $dp_biz_social  = get_option('dp_aos_biz_social', '');
                                        ?>
                                        <div class="form-group">
                                            <label><strong>Logo URL</strong> <small style="color:#888; font-weight:normal;">(optional &mdash; absolute URL to your firm&rsquo;s logo)</small></label>
                                            <input type="text" id="dp_aos_biz_logo" class="form-control" value="<?php echo esc_attr($dp_biz_logo); ?>" placeholder="https://example.com/logo.png" <?php echo $dp_aos_biz_locked ? 'disabled' : ''; ?>>
                                        </div>
                                        <div class="form-group">
                                            <label><strong>Business description</strong> <small style="color:#888; font-weight:normal;">(optional &mdash; one or two sentences)</small></label>
                                            <textarea id="dp_aos_biz_desc" class="form-control" rows="2" <?php echo $dp_aos_biz_locked ? 'disabled' : ''; ?>><?php echo esc_textarea($dp_biz_desc); ?></textarea>
                                        </div>
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label><strong>Founded</strong> <small style="color:#888; font-weight:normal;">(year, e.g. 1998)</small></label>
                                                    <input type="text" id="dp_aos_biz_founded" class="form-control" value="<?php echo esc_attr($dp_biz_founded); ?>" placeholder="1998" <?php echo $dp_aos_biz_locked ? 'disabled' : ''; ?>>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="form-group">
                                                    <label><strong>Number of employees</strong> <small style="color:#888; font-weight:normal;">(a number, or a range like 201-500)</small></label>
                                                    <input type="text" id="dp_aos_biz_employees" class="form-control" value="<?php echo esc_attr($dp_biz_emp); ?>" placeholder="e.g. 25 or 201-500" <?php echo $dp_aos_biz_locked ? 'disabled' : ''; ?>>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label><strong>Opening hours</strong> <small style="color:#888; font-weight:normal;">(optional &mdash; one per line, schema format, e.g. <code>Mo-Fr 08:00-17:00</code>)</small></label>
                                            <textarea id="dp_aos_biz_hours" class="form-control" rows="2" placeholder="Mo-Fr 08:00-17:00" <?php echo $dp_aos_biz_locked ? 'disabled' : ''; ?>><?php echo esc_textarea($dp_biz_hours); ?></textarea>
                                        </div>
                                        <div class="form-group">
                                            <label><strong>Social / profile links</strong> <small style="color:#888; font-weight:normal;">(optional &mdash; one URL per line: LinkedIn, Facebook, etc. &mdash; feeds <code>sameAs</code>)</small></label>
                                            <textarea id="dp_aos_biz_social" class="form-control" rows="3" placeholder="https://www.linkedin.com/company/yourfirm" <?php echo $dp_aos_biz_locked ? 'disabled' : ''; ?>><?php echo esc_textarea($dp_biz_social); ?></textarea>
                                        </div>
                                        <?php $dp_biz_cid = get_option('dp_aos_biz_cid', ''); ?>
                                        <div class="form-group">
                                            <label><strong>Google CID</strong> <small style="color:#888; font-weight:normal;">(your Google Business Profile location ID &mdash; the number after <code>cid=</code> in your Google Maps URL)<?php echo $dp_aos_cid_allowed ? '' : ' &mdash; Premium/Enterprise feature'; ?></small></label>
                                            <input type="text" id="dp_aos_biz_cid" class="form-control" value="<?php echo esc_attr($dp_biz_cid); ?>" placeholder="e.g. 1234567890123456789" <?php echo (!$dp_aos_cid_allowed || $dp_aos_biz_locked) ? 'disabled' : ''; ?>>
                                            <small style="color:#777;">Tip: the Street/City you enter should match the address on this Google profile &mdash; a mismatch can hurt rather than help.</small>
                                        </div>
                                    </div>

                                    <!-- === Cities card === -->
                                    <div id="dp_aos_cities_card" style="background:#f8f9fa; padding:20px; border-radius:6px; border:2px solid #337ab7; margin-bottom:20px;">
                                       <style>
                                         #dp_aos_cities_table td, #dp_aos_cities_table th { vertical-align: top; }
                                         #dp_aos_cities_table .dp-aos-office-toggle { white-space: nowrap; }
                                         #dp_aos_cities_table .dp-aos-city-remove-row { white-space: nowrap; }
                                         #dp_aos_cities_table td:last-child, #dp_aos_cities_table th:last-child { text-align: center; padding-left: 4px; padding-right: 4px; }
                                       </style>
                                       <h4 style="margin-top:0;">Cities / Areas <small style="color:#666; font-weight:normal;">(up to 5 entries)</small></h4>
                                        <p style="margin-bottom:15px;"><small class="text-muted">Each enabled city becomes a child page under <code>/areas-of-service/</code>. The slug is auto-derived from the name on blur — override if you want a custom URL.</small></p>

                                        <div class="table-responsive">
                                            <table class="table table-striped" id="dp_aos_cities_table" style="margin-bottom:0; width:100%; table-layout:fixed;">
                                                <thead>
                                                    <tr class="info">
                                                        <th style="width:40px;">#</th>
                                                        <th>City / Area Name</th>
                                                        <th>URL Slug</th>
                                                        <th style="width:70px; text-align:center;">Enabled</th>
                                                        <th>Office <small style="color:#888; font-weight:normal;">(optional)</small></th>
                                                        <th style="width:50px;"></th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php
                                                    $dp_aos_cities = get_option('dp_aos_cities', array());
                                                    if (!is_array($dp_aos_cities)) { $dp_aos_cities = array(); }
                                                    $dp_aos_city_rows = !empty($dp_aos_cities) ? $dp_aos_cities : array(array());
                                                    $dp_aos_city_idx = 0;
                                                    foreach ($dp_aos_city_rows as $dp_aos_city_row) {
                                                        $c_name = isset($dp_aos_city_row['name'])    ? esc_attr($dp_aos_city_row['name']) : '';
                                                        $c_slug = isset($dp_aos_city_row['slug'])    ? esc_attr($dp_aos_city_row['slug']) : '';
                                                        $c_en   = (isset($dp_aos_city_row['enabled']) && $dp_aos_city_row['enabled'] === '1');
                                                        // === C-track 3a-ii-A (June 2026): per-city office (Street + Phone) ===
                                                        $c_street = isset($dp_aos_city_row['street']) ? esc_attr($dp_aos_city_row['street']) : '';
                                                        $c_phone  = isset($dp_aos_city_row['phone'])  ? esc_attr($dp_aos_city_row['phone'])  : '';
                                                        // === C-track 3a-ii-B (June 2026): per-office Google CID (Premium/Enterprise) ===
                                                        $c_cid    = isset($dp_aos_city_row['cid'])    ? esc_attr($dp_aos_city_row['cid'])    : '';
                                                        $c_has_office = ($c_street !== '' || $c_phone !== '' || $c_cid !== '');
                                                        ?>
                                                        <tr class="dp-aos-city-row">
                                                            <td class="dp-aos-city-number"><?php echo esc_html($dp_aos_city_idx + 1); ?></td>
                                                            <td><input type="text" name="aos_city_name" value="<?php echo esc_attr($c_name); ?>" class="form-control dp-aos-city-name-input" placeholder="e.g. Los Angeles" <?php echo $is_free_aos ? 'disabled' : ''; ?>></td>
                                                            <td><input type="text" name="aos_city_slug" value="<?php echo esc_attr($c_slug); ?>" class="form-control dp-aos-city-slug-input" placeholder="auto" <?php echo $is_free_aos ? 'disabled' : ''; ?>></td>
                                                            <td style="text-align:center;"><label class="custom-control custom-checkbox" style="display:inline-block; padding-left:1.5rem; min-height:0; margin-bottom:0;"><input type="checkbox" name="aos_city_enabled" class="custom-control-input" value="1" <?php checked(true, $c_en); ?> <?php echo $is_free_aos ? 'disabled' : ''; ?>><span class="custom-control-indicator"></span></label></td>
                                                            <td>
                                                                <button type="button" class="button dp-aos-office-toggle" title="Add a distinct office address/phone for this city" <?php echo $is_free_aos ? 'disabled' : ''; ?>><i class="fas fa-<?php echo $c_has_office ? 'minus' : 'plus'; ?>"></i> Office details</button>
                                                                <div class="dp-aos-office-details" style="margin-top:6px; <?php echo $c_has_office ? '' : 'display:none;'; ?>">
                                                                    <input type="text" name="aos_city_street" value="<?php echo esc_attr($c_street); ?>" class="form-control" placeholder="Street address (blank = service area only)" style="margin-bottom:5px;" <?php echo $is_free_aos ? 'disabled' : ''; ?>>
                                                                    <input type="text" name="aos_city_phone" value="<?php echo esc_attr($c_phone); ?>" class="form-control" placeholder="Phone for this office" style="margin-bottom:5px;" <?php echo $is_free_aos ? 'disabled' : ''; ?>>
                                                                    <input type="text" name="aos_city_cid" value="<?php echo esc_attr($c_cid); ?>" class="form-control" placeholder="<?php echo $dp_aos_cid_allowed ? 'Google CID for this office' : 'Google CID (Premium/Enterprise)'; ?>" <?php echo (!$dp_aos_cid_allowed || $is_free_aos) ? 'disabled' : ''; ?>>
                                                                 </div>
                                                            </td>
                                                            <td><button type="button" class="button dp-aos-city-remove-row" title="Remove this city" <?php echo $is_free_aos ? 'disabled' : ''; ?>><i class="fas fa-trash"></i></button></td>
                                                        </tr>
                                                        <?php
                                                        $dp_aos_city_idx++;
                                                    }
                                                    ?>
                                                </tbody>
                                            </table>
                                        </div>

                                        <div style="margin-top:15px;">
                                            <button type="button" id="dp_aos_add_city" class="button" <?php echo $is_free_aos ? 'disabled' : ''; ?>>
                                                <i class="fas fa-plus"></i> Add City
                                            </button>
                                            <span id="dp_aos_city_count" style="margin-left:10px; color:#666;">
                                                <?php
                                                    // === TIER-2 (May 2026): tier-aware UI city cap ===
                                                    $dp_aos_city_cap_raw = (isset($class) && is_object($class))
                                                        ? (int) $class->dp_get_my_cap('aos_cities')
                                                        : 5;
                                                    if ($dp_aos_city_cap_raw === -1)      { $dp_aos_city_cap = 50; }
                                                    elseif ($dp_aos_city_cap_raw <= 0)    { $dp_aos_city_cap = 0; }
                                                    else                                   { $dp_aos_city_cap = $dp_aos_city_cap_raw; }
                                                ?>
                                                <?php echo count($dp_aos_city_rows); ?> of <?php echo (int) $dp_aos_city_cap; ?> cities
                                            </span>
                                        </div>
                                    </div>

                                    <!-- === AOS-ADOPT (June 2026) Piece 4b-ui: gray out settings inert in Flat mode === -->
                                    <style>
                                        .dp-aos-flat-off { opacity:0.45; pointer-events:none; }
                                    </style>
                                    <script>
                                    (function($){
                                        function dpAosFlatNote(id, beforeSel, show, text){
                                            $('#' + id).remove();
                                            if (show) {
                                                $(beforeSel).before('<div id="' + id + '" class="alert alert-info" style="margin-bottom:8px;"><i class="fas fa-info-circle"></i> ' + text + '</div>');
                                            }
                                        }
                                        function dpAosApplyFlat(){
                                            var flat = ($('#dp_aos_structure').val() === 'flat');
                                            $('#dp_aos_title_pattern_group').toggleClass('dp-aos-flat-off', flat);
                                            dpAosFlatNote('dp_aos_note_title', '#dp_aos_title_pattern_group', flat,
                                                'Not used in Flat structure — flat pages are titled by the keyword only.');
                                            $('#dp_aos_cities_card').toggleClass('dp-aos-flat-off', flat);
                                            dpAosFlatNote('dp_aos_note_cities', '#dp_aos_cities_card', flat,
                                                'Not used in Flat structure — flat pages have no city tier, so Cities / Areas are ignored.');
                                        }
                                        $(function(){
                                            dpAosApplyFlat();
                                            $('#dp_aos_structure').on('change', dpAosApplyFlat);
                                        });
                                    })(jQuery);
                                    </script>

                                    <!-- === Keywords card === -->
                                    <div style="background:#f8f9fa; padding:20px; border-radius:6px; border:2px solid #337ab7; margin-bottom:20px;">
                                        <h4 style="margin-top:0;">Keyword Variants <small style="color:#666; font-weight:normal;">(up to 10 entries)</small></h4>
                                        <p style="margin-bottom:15px;"><small class="text-muted">Each enabled keyword × each enabled city = one generated leaf page. With 25 keywords × 5 cities you'd get 125 pages. Source Page is where the body content gets copied from. Pick the original service page; that page's URL becomes the canonical for every generated page using it.</small></p>
                                        <p style="margin-bottom:15px;"><small class="text-muted">The optimized page will not create from a page created using an editor like Elementor or WPBaker. Duplicate your page, then edit is in WordPress and save, then you can use it.</small></p>
                                        <!-- === LM-AUTOADD-2 (May 2026): AoS auto-add Linkmaster toggle === -->
                                        <div style="background:#f0f7ff; border-left:3px solid #2196f3; padding:10px 14px; margin-bottom:15px; border-radius:3px;">
                                            <label class="custom-control custom-checkbox" style="margin-bottom:6px;">
                                                <input type="checkbox" id="dp_aos_autoadd_linkmaster" name="dp_aos_autoadd_linkmaster" class="custom-control-input" value="1" <?php checked(1, get_option('dp_aos_autoadd_linkmaster', 0)); ?> <?php echo $is_free_aos ? 'disabled' : ''; ?>>
                                                <span class="custom-control-indicator"></span>
                                                <strong>Auto add enabled keywords to Linkmaster on Save</strong>
                                            </label>
                                            <small class="text-muted" style="display:block; padding-left:24px;">
                                                When ON: every time you save these AoS settings, each ENABLED keyword row below is added to Linkmaster, with the Source Page's URL as the link destination. Existing Linkmaster keywords are preserved (no overwrites). If Linkmaster is at its 25-entry cap, additional keywords are skipped.
                                            </small>
                                        </div>
                                        <!-- === AOS PATCH 7 (May 2026): area-keyword usage tip === -->
                                        <div style="background:#e8f5e9; border-left:4px solid #2e7d32; padding:10px 14px; margin-bottom:15px; border-radius:3px;">
                                            <p style="margin:0; font-size:13px; line-height:1.5;">
                                                <strong>&#128161; Pro tip &mdash; target neighborhoods, ZIPs, or sub-areas:</strong>
                                                The Keyword field accepts any descriptor. Beyond your service name, you can target hyperlocal searches by including the neighborhood, ZIP code, or area inside the keyword itself. Examples:
                                            </p>
                                            <ul style="margin:8px 0 8px 24px; padding-left:0; font-size:13px; line-height:1.5;">
                                                <li><code>Tax Preparer Hollywood</code> &mdash; targets the Hollywood neighborhood within your City.</li>
                                                <li><code>CPA 90210</code> &mdash; targets a specific ZIP code.</li>
                                                <li><code>Bookkeeping near Santa Monica Pier</code> &mdash; targets landmark-based searches.</li>
                                            </ul>
                                            <p style="margin:0; font-size:13px; line-height:1.5;">
                                                If your keyword already contains a location, change the <strong>Title Pattern</strong> setting above to <strong>"Keyword only"</strong> so titles don&rsquo;t end up doubled like <em>"Tax Preparer Hollywood in Los Angeles"</em>.
                                            </p>
                                        </div>
                                        <div class="table-responsive">
                                            <table class="table table-striped" id="dp_aos_keywords_table" style="margin-bottom:0;">
                                                <thead>
                                                    <tr class="info">
                                                        <th style="width:40px;">#</th>
                                                        <th>Keyword</th>
                                                        <th>Source Page <small>(has to have content + will be canonical origin)</small></th>
                                                        <th style="width:70px; text-align:center;">Enabled</th>
                                                        <th style="width:50px;"></th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php
                                                    $dp_aos_keywords = get_option('dp_aos_keywords', array());
                                                    if (!is_array($dp_aos_keywords)) { $dp_aos_keywords = array(); }
                                                    $dp_aos_kw_rows = !empty($dp_aos_keywords) ? $dp_aos_keywords : array(array());
                                                    $dp_aos_kw_idx = 0;
                                                    foreach ($dp_aos_kw_rows as $dp_aos_kw_row) {
                                                        $kw_text = isset($dp_aos_kw_row['keyword'])        ? esc_attr($dp_aos_kw_row['keyword']) : '';
                                                        $kw_src  = isset($dp_aos_kw_row['source_page_id']) ? (int) $dp_aos_kw_row['source_page_id'] : 0;
                                                        $kw_en   = (isset($dp_aos_kw_row['enabled']) && $dp_aos_kw_row['enabled'] === '1');
                                                        ?>
                                                        <tr class="dp-aos-kw-row">
                                                            <td class="dp-aos-kw-number"><?php echo esc_html($dp_aos_kw_idx + 1); ?></td>
                                                            <td><input type="text" name="aos_kw_keyword" value="<?php echo esc_attr($kw_text); ?>" class="form-control" placeholder="e.g. Tax Preparation" <?php echo $is_free_aos ? 'disabled' : ''; ?>></td>
                                                            <td>
                                                                <select name="aos_kw_source_page_id" class="form-control" <?php echo $is_free_aos ? 'disabled' : ''; ?>>
                                                                    <option value="0">&mdash; Select source page &mdash;</option>
                                                                    <?php foreach ($dp_aos_all_pages as $dp_aos_p) : ?>
                                                                        <option value="<?php echo (int) $dp_aos_p->ID; ?>" <?php selected($kw_src, (int) $dp_aos_p->ID); ?>><?php echo esc_html($dp_aos_p->post_title); ?> (#<?php echo (int) $dp_aos_p->ID; ?>)</option>
                                                                    <?php endforeach; ?>
                                                                </select>
                                                            </td>
                                                            <td style="text-align:center;"><label class="custom-control custom-checkbox" style="display:inline-block; padding-left:1.5rem; min-height:0; margin-bottom:0;"><input type="checkbox" name="aos_kw_enabled" class="custom-control-input" value="1" <?php checked(true, $kw_en); ?> <?php echo $is_free_aos ? 'disabled' : ''; ?>><span class="custom-control-indicator"></span></label></td>
                                                            <td><button type="button" class="button dp-aos-kw-remove-row" title="Remove this keyword" <?php echo $is_free_aos ? 'disabled' : ''; ?>><i class="fas fa-trash"></i></button></td>
                                                        </tr>
                                                        <?php
                                                        $dp_aos_kw_idx++;
                                                    }
                                                    ?>
                                                </tbody>
                                            </table>
                                        </div>

                                        <div style="margin-top:15px;">
                                            <button type="button" id="dp_aos_add_kw" class="button" <?php echo $is_free_aos ? 'disabled' : ''; ?>>
                                                <i class="fas fa-plus"></i> Add Keyword
                                            </button>
                                            <span id="dp_aos_kw_count" style="margin-left:10px; color:#666;">
                                                <?php
                                                    // === TIER-2 (May 2026): tier-aware UI keyword cap ===
                                                    $dp_aos_kw_cap_raw = (isset($class) && is_object($class))
                                                        ? (int) $class->dp_get_my_cap('aos_keywords_per_city')
                                                        : 10;
                                                    if ($dp_aos_kw_cap_raw === -1)      { $dp_aos_kw_cap = 100; }
                                                    elseif ($dp_aos_kw_cap_raw <= 0)    { $dp_aos_kw_cap = 0; }
                                                    else                                 { $dp_aos_kw_cap = $dp_aos_kw_cap_raw; }
                                                ?>
                                                <?php echo count($dp_aos_kw_rows); ?> of <?php echo (int) $dp_aos_kw_cap; ?> keywords
                                            </span>
                                        </div>
                                    </div>

                                    <!-- === Save button === -->
                                    <div style="margin-top:20px; padding-top:20px; border-top:1px solid #ddd;">
                                        <button type="button" id="dp_aos_save_btn" class="btn btn-primary" <?php echo $is_free_aos ? 'disabled' : ''; ?>>
                                            <i class="fas fa-save"></i> Save Areas of Service Settings
                                        </button>
                                        <span id="dp_aos_save_msg" style="margin-left:12px; font-weight:600; display:none;"></span>
                                    </div>

                                    <!-- === AOS PATCH 2a: dry-run preview === -->
                                    <div style="background:#f8f9fa; padding:20px; border-radius:6px; border:2px solid #337ab7; margin-top:20px;">
                                        <h4 style="margin-top:0;">Step 2 &mdash; Preview generation plan</h4>
                                        <p style="margin-bottom:15px;">Click <strong>Preview generation plan</strong> to see exactly which pages would be created based on your enabled cities + keywords. <strong>No pages are created yet</strong> &mdash; this is a read-only safety check before Patch AoS 2b ships the actual generator.</p>

                                        <button type="button" id="dp_aos_dry_run_btn" class="button button-primary" <?php echo $is_free_aos ? 'disabled' : ''; ?>>
                                            <i class="fas fa-search"></i> Preview generation plan
                                        </button>
                                        <span id="dp_aos_dry_run_status" style="margin-left:10px; color:#666;">Save your settings above first, then click to preview.</span>

                                        <div id="dp_aos_dry_run_summary" style="margin-top:15px;"></div>
                                        <div id="dp_aos_dry_run_table" style="margin-top:10px;"></div>
                                    </div>

                                    <!-- === AOS PATCH 2c (May 2026): Generate Pages section === -->
                                    <div style="background:#fff5f5; padding:20px; border-radius:6px; border:2px solid #d32f2f; margin-top:20px;">
                                        <h4 style="margin-top:0; color:#d32f2f;">Step 3 &mdash; Generate Pages <small style="color:#666;">(creates real WordPress pages)</small></h4>
                                        <p style="margin-bottom:15px;">Clicking <strong>Generate Pages</strong> will create real WordPress pages based on the plan shown above. <strong>Always run Preview first.</strong> Default post status is <em>Draft</em> so you can review before publishing &mdash; change it in Global Settings if needed.</p>

                                        <button type="button" id="dp_aos_generate_btn" class="button button-primary" style="background:#d32f2f; border-color:#d32f2f;" <?php echo $is_free_aos ? 'disabled' : ''; ?>>
                                            <i class="fas fa-rocket"></i> Generate Pages
                                        </button>
                                        <button type="button" id="dp_aos_generate_cancel_btn" class="button" style="display:none; margin-left:8px;">
                                            <i class="fas fa-stop"></i> Cancel Run
                                        </button>
                                        <span id="dp_aos_generate_status" style="margin-left:10px; color:#666;">Run Preview above first to see the plan, then click Generate.</span>

                                        <div id="dp_aos_generate_progress_wrap" style="display:none; margin-top:15px;">
                                            <div style="background:#eee; border-radius:4px; overflow:hidden; height:20px;">
                                                <div id="dp_aos_generate_progress_bar" style="width:0%; height:100%; background:#2e7d32; transition:width 0.3s;"></div>
                                            </div>
                                            <div id="dp_aos_generate_progress_text" style="margin-top:6px; font-size:13px; color:#666;">Preparing…</div>
                                        </div>

                                        <div id="dp_aos_generate_summary" style="margin-top:15px;"></div>
                                        <div id="dp_aos_generate_errors" style="margin-top:10px;"></div>
                                    </div>

                                    <!-- === AOS PATCH 3 (May 2026): Safe Bulk Delete section === -->
                                    <div style="background:#fff5f5; padding:20px; border-radius:6px; border:2px solid #b71c1c; margin-top:20px;">
                                        <h4 style="margin-top:0; color:#b71c1c;"><i class="fas fa-exclamation-triangle"></i> Step 4 &mdash; Delete AoS Pages <small style="color:#666;">(removes pages this plugin created)</small></h4>
                                        <p style="margin-bottom:15px;">
                                            <strong>Safety guarantee:</strong> these delete buttons can ONLY remove pages that AoS itself created (pages carrying the <code>_dp_aos_generated</code> marker). Manual pages, DC articles, and anything outside <code>/areas-of-service/</code> are protected by two independent filters and CANNOT be deleted by this code.
                                        </p>

                                        <!-- === AOS PATCH 3a (May 2026): Preview + Delete rows === -->
                                        <!-- Row 1: Leafs Only -->
                                        <div style="margin-bottom:8px;">
                                            <button type="button" id="dp_aos_preview_leaf_btn" class="button" style="margin-right:8px;" <?php echo $is_free_aos ? 'disabled' : ''; ?>>
                                                <i class="fas fa-eye"></i> Preview Leafs
                                            </button>
                                            <button type="button" id="dp_aos_delete_leaf_btn" class="button" style="margin-right:8px;" <?php echo $is_free_aos ? 'disabled' : ''; ?>>
                                                <i class="fas fa-trash-alt"></i> Delete Leafs Only <span id="dp_aos_count_leaf" style="color:#666;">(...)</span>
                                            </button>
                                        </div>
                                        <div id="dp_aos_preview_leaf_table" style="display:none; margin-bottom:15px;"></div>

                                        <!-- Row 2: Leafs + Cities -->
                                        <div style="margin-bottom:8px;">
                                            <button type="button" id="dp_aos_preview_leaf_city_btn" class="button" style="margin-right:8px;" <?php echo $is_free_aos ? 'disabled' : ''; ?>>
                                                <i class="fas fa-eye"></i> Preview Leafs + Cities
                                            </button>
                                            <button type="button" id="dp_aos_delete_leaf_city_btn" class="button" style="margin-right:8px;" <?php echo $is_free_aos ? 'disabled' : ''; ?>>
                                                <i class="fas fa-trash-alt"></i> Delete Leafs + Cities <span id="dp_aos_count_leaf_city" style="color:#666;">(...)</span>
                                            </button>
                                        </div>
                                        <div id="dp_aos_preview_leaf_city_table" style="display:none; margin-bottom:15px;"></div>

                                        <!-- Row 3: Everything -->
                                        <div style="margin-bottom:8px;">
                                            <button type="button" id="dp_aos_preview_all_btn" class="button" style="margin-right:8px;" <?php echo $is_free_aos ? 'disabled' : ''; ?>>
                                                <i class="fas fa-eye"></i> Preview Everything
                                            </button>
                                            <button type="button" id="dp_aos_delete_all_btn" class="button button-primary" style="background:#b71c1c; border-color:#b71c1c;" <?php echo $is_free_aos ? 'disabled' : ''; ?>>
                                                <i class="fas fa-trash-alt"></i> Delete Everything <span id="dp_aos_count_all" style="color:#666;">(...)</span>
                                            </button>
                                            <button type="button" id="dp_aos_delete_refresh_btn" class="button" style="margin-left:8px;" title="Refresh counts" <?php echo $is_free_aos ? 'disabled' : ''; ?>>
                                                <i class="fas fa-sync"></i>
                                            </button>
                                        </div>
                                        <div id="dp_aos_preview_all_table" style="display:none; margin-bottom:15px;"></div>

                                        <div id="dp_aos_delete_progress_wrap" style="display:none; margin-top:15px;">
                                            <div style="background:#eee; border-radius:4px; overflow:hidden; height:20px;">
                                                <div id="dp_aos_delete_progress_bar" style="width:0%; height:100%; background:#b71c1c; transition:width 0.3s;"></div>
                                            </div>
                                            <div id="dp_aos_delete_progress_text" style="margin-top:6px; font-size:13px; color:#666;">Preparing…</div>
                                        </div>

                                        <div id="dp_aos_delete_summary" style="margin-top:15px;"></div>
                                        <div id="dp_aos_delete_errors" style="margin-top:10px;"></div>
                                    </div>
                                </div>
                                <!-- === AOS PATCH 1: self-contained JS for the tab === -->
                                <script>
                                jQuery(document).ready(function($) {
                                    var $cityBody = $('#dp_aos_cities_table tbody');
                                    var $kwBody   = $('#dp_aos_keywords_table tbody');
                                    // === TIER-2 (May 2026): tier-aware AoS UI caps ===
                                    // Rendered server-side so JS and backend stay in sync.
                                    var CITY_CAP = <?php echo (int) $dp_aos_city_cap; ?>;
                                    var KW_CAP   = <?php echo (int) $dp_aos_kw_cap; ?>;
                                    var DP_AOS_TIER = <?php echo json_encode(isset($class) && is_object($class) ? $class->dp_get_my_tier() : 'free'); ?>;
                                    // === C-track 3a-ii-B (June 2026): CID is Premium/Enterprise only ===
                                    var DP_AOS_CID_ALLOWED = (DP_AOS_TIER === 'premium' || DP_AOS_TIER === 'enterprise');

                                    // Snapshot the source-page <option> markup once on
                                    // page load so dynamically-added keyword rows
                                    // include the same dropdown options.
                                    var dpAosSourcePageOptions = '';
                                    var $firstSrcSelect = $kwBody.find('select[name="aos_kw_source_page_id"]').first();
                                    if ($firstSrcSelect.length) {
                                        dpAosSourcePageOptions = $firstSrcSelect.html();
                                    }

                                    function dpAosSlugify(s) {
                                        return String(s || '').toLowerCase()
                                            .replace(/[^a-z0-9\s-]/g, '')
                                            .replace(/\s+/g, '-')
                                            .replace(/-+/g, '-')
                                            .replace(/^-|-$/g, '');
                                    }

                                    function dpAosUpdateCityCount() {
                                        $('#dp_aos_city_count').text($cityBody.children('tr').length + ' of ' + CITY_CAP + ' cities');
                                    }
                                    function dpAosUpdateKwCount() {
                                        $('#dp_aos_kw_count').text($kwBody.children('tr').length + ' of ' + KW_CAP + ' keywords');
                                    }
                                    function dpAosRenumberCity() {
                                        $cityBody.children('tr').each(function(i) {
                                            $(this).find('.dp-aos-city-number').text(i + 1);
                                        });
                                    }
                                    function dpAosRenumberKw() {
                                        $kwBody.children('tr').each(function(i) {
                                            $(this).find('.dp-aos-kw-number').text(i + 1);
                                        });
                                    }

                                    function dpAosBuildCityRow(n) {
                                        return '<tr class="dp-aos-city-row">' +
                                            '<td class="dp-aos-city-number">' + n + '</td>' +
                                            '<td><input type="text" name="aos_city_name" value="" class="form-control dp-aos-city-name-input" placeholder="e.g. Los Angeles"></td>' +
                                            '<td><input type="text" name="aos_city_slug" value="" class="form-control dp-aos-city-slug-input" placeholder="auto"></td>' +
                                            '<td style="text-align:center;"><label class="custom-control custom-checkbox" style="display:inline-block; padding-left:1.5rem; min-height:0; margin-bottom:0;"><input type="checkbox" name="aos_city_enabled" class="custom-control-input" value="1" checked><span class="custom-control-indicator"></span></label></td>' +
                                            '<td>' +
                                                '<button type="button" class="button dp-aos-office-toggle" title="Add a distinct office address/phone for this city"><i class="fas fa-plus"></i> Office details</button>' +
                                                '<div class="dp-aos-office-details" style="margin-top:6px; display:none;">' +
                                                    '<input type="text" name="aos_city_street" value="" class="form-control" placeholder="Street address (blank = service area only)" style="margin-bottom:5px;">' +
                                                    '<input type="text" name="aos_city_phone" value="" class="form-control" placeholder="Phone for this office" style="margin-bottom:5px;">' +
                                                    '<input type="text" name="aos_city_cid" value="" class="form-control" placeholder="' + (DP_AOS_CID_ALLOWED ? 'Google CID for this office' : 'Google CID (Premium/Enterprise)') + '"' + (DP_AOS_CID_ALLOWED ? '' : ' disabled') + '>' +
                                                '</div>' +
                                            '</td>' +
                                            '<td><button type="button" class="button dp-aos-city-remove-row" title="Remove this city"><i class="fas fa-trash"></i></button></td>' +
                                            '</tr>';
                                    }
                                    function dpAosBuildKwRow(n) {
                                        return '<tr class="dp-aos-kw-row">' +
                                            '<td class="dp-aos-kw-number">' + n + '</td>' +
                                            '<td><input type="text" name="aos_kw_keyword" value="" class="form-control" placeholder="e.g. Tax Preparation"></td>' +
                                            '<td><select name="aos_kw_source_page_id" class="form-control">' + dpAosSourcePageOptions + '</select></td>' +
                                            '<td style="text-align:center;"><label class="custom-control custom-checkbox" style="display:inline-block; padding-left:1.5rem; min-height:0; margin-bottom:0;"><input type="checkbox" name="aos_kw_enabled" class="custom-control-input" value="1" checked><span class="custom-control-indicator"></span></label></td>' +
                                            '<td><button type="button" class="button dp-aos-kw-remove-row" title="Remove this keyword"><i class="fas fa-trash"></i></button></td>' +
                                            '</tr>';
                                    }

                                    // === C-track 3a-ii-A (June 2026): toggle per-city office details ===
                                    $cityBody.on('click', '.dp-aos-office-toggle', function() {
                                        var $details = $(this).siblings('.dp-aos-office-details');
                                        $details.toggle();
                                        var open = $details.is(':visible');
                                        $(this).find('i').toggleClass('fa-plus', !open).toggleClass('fa-minus', open);
                                    });

                                    // Add Row handlers
                                    $('#dp_aos_add_city').on('click', function() {
                                        if ($cityBody.children('tr').length >= CITY_CAP) {
                                            // === TIER-2 (May 2026): tier-aware alert ===
                                            if (CITY_CAP === 0) {
                                                alert('Areas of Service cities are not available on the ' + DP_AOS_TIER.charAt(0).toUpperCase() + DP_AOS_TIER.slice(1) + ' tier. Upgrade to unlock.');
                                            } else {
                                                alert('Maximum ' + CITY_CAP + ' cities reached for your ' + DP_AOS_TIER.charAt(0).toUpperCase() + DP_AOS_TIER.slice(1) + ' tier. Upgrade for more.');
                                            }
                                            return;
                                        }
                                        $cityBody.append(dpAosBuildCityRow($cityBody.children('tr').length + 1));
                                        dpAosUpdateCityCount();
                                    });
                                    $('#dp_aos_add_kw').on('click', function() {
                                        if ($kwBody.children('tr').length >= KW_CAP) {
                                            // === TIER-2 (May 2026): tier-aware alert ===
                                            if (KW_CAP === 0) {
                                                alert('Areas of Service keywords are not available on the ' + DP_AOS_TIER.charAt(0).toUpperCase() + DP_AOS_TIER.slice(1) + ' tier. Upgrade to unlock.');
                                            } else {
                                                alert('Maximum ' + KW_CAP + ' keywords reached for your ' + DP_AOS_TIER.charAt(0).toUpperCase() + DP_AOS_TIER.slice(1) + ' tier. Upgrade for more.');
                                            }
                                            return;
                                        }
                                        $kwBody.append(dpAosBuildKwRow($kwBody.children('tr').length + 1));
                                        dpAosUpdateKwCount();
                                    });

                                    // Remove Row handlers (event delegation)
                                    $(document).on('click', '.dp-aos-city-remove-row', function() {
                                        var $row = $(this).closest('tr');
                                        if ($cityBody.children('tr').length <= 1) {
                                            $row.find('input[type="text"]').val('');
                                            $row.find('input[type="checkbox"]').prop('checked', false);
                                        } else {
                                            $row.remove();
                                        }
                                        dpAosRenumberCity();
                                        dpAosUpdateCityCount();
                                    });
                                    $(document).on('click', '.dp-aos-kw-remove-row', function() {
                                        var $row = $(this).closest('tr');
                                        if ($kwBody.children('tr').length <= 1) {
                                            $row.find('input[type="text"]').val('');
                                            $row.find('select').val('0');
                                            $row.find('input[type="checkbox"]').prop('checked', false);
                                        } else {
                                            $row.remove();
                                        }
                                        dpAosRenumberKw();
                                        dpAosUpdateKwCount();
                                    });

                                    // Auto-slug city name on blur (only if slug is empty)
                                    $(document).on('blur', '.dp-aos-city-name-input', function() {
                                        var $row = $(this).closest('tr');
                                        var $slug = $row.find('.dp-aos-city-slug-input');
                                        if ($slug.val().trim() === '') {
                                            $slug.val(dpAosSlugify($(this).val()));
                                        }
                                    });

                                    // Save button handler
                                    $('#dp_aos_save_btn').on('click', function() {
                                        // === C-track 3b-2 (June 2026): warn on Google CID without a matching address ===
                                        // A CID only helps when the address on the row matches the address on that
                                        // Google Business Profile. Rows with a CID but no street address won't emit
                                        // the CID at all (it is held in 3b), so warn the admin before saving.
                                        var dpCidNoAddr = [];
                                        var dpHqCid    = ($('#dp_aos_biz_cid').val()    || '').trim();
                                        var dpHqStreet = ($('#dp_aos_biz_street').val() || '').trim();
                                        if (dpHqCid !== '' && dpHqStreet === '') {
                                            dpCidNoAddr.push('Business Info (main location)');
                                        }
                                        $cityBody.children('tr').each(function() {
                                            var $cr     = $(this);
                                            var cCid    = ($cr.find('input[name="aos_city_cid"]').val()    || '').trim();
                                            var cStreet = ($cr.find('input[name="aos_city_street"]').val() || '').trim();
                                            var cName   = ($cr.find('input[name="aos_city_name"]').val()   || '').trim() || 'a city';
                                            if (cCid !== '' && cStreet === '') {
                                                dpCidNoAddr.push(cName);
                                            }
                                        });
                                        if (dpCidNoAddr.length > 0) {
                                            if (!window.confirm(
                                                'Heads up about Google CID:\n\n' +
                                                'A Google CID only works when the street address you enter matches the address on that Google Business Profile. ' +
                                                'If they do not match, the CID will not work for you.\n\n' +
                                                'These have a CID but no street address, so the CID will NOT be used until you add a matching address:\n' +
                                                '  \u2022 ' + dpCidNoAddr.join('\n  \u2022 ') + '\n\n' +
                                                'Save anyway?'
                                            )) {
                                                return;
                                            }
                                        }

                                        var $btn = $(this);
                                        var $msg = $('#dp_aos_save_msg');
                                        var originalHtml = $btn.data('original-html') || $btn.html();
                                        $btn.data('original-html', originalHtml);
                                        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Saving...');
                                        $msg.hide();

                                        // Collect cities
                                        var cities = [];
                                        $cityBody.children('tr').each(function() {
                                            var $r = $(this);
                                            cities.push({
                                                name:    $r.find('input[name="aos_city_name"]').val(),
                                                slug:    $r.find('input[name="aos_city_slug"]').val(),
                                                enabled: $r.find('input[name="aos_city_enabled"]').is(':checked') ? '1' : '0',
                                                street:  $r.find('input[name="aos_city_street"]').val(),
                                                phone:   $r.find('input[name="aos_city_phone"]').val(),
                                                cid:     $r.find('input[name="aos_city_cid"]').val()
                                            });
                                        });

                                        // Collect keywords
                                        var keywords = [];
                                        $kwBody.children('tr').each(function() {
                                            var $r = $(this);
                                            keywords.push({
                                                keyword:        $r.find('input[name="aos_kw_keyword"]').val(),
                                                source_page_id: $r.find('select[name="aos_kw_source_page_id"]').val(),
                                                enabled:        $r.find('input[name="aos_kw_enabled"]').is(':checked') ? '1' : '0'
                                            });
                                        });

                                        $.ajax({
                                            url: ajaxurl,
                                            type: 'POST',
                                            timeout: 30000,
                                            data: {
                                                action: 'dp_save_aos_settings',
                                                nonce:  '<?php echo esc_js(wp_create_nonce("dynamic_post_nonce")); ?>',
                                                dp_aos_enabled:           $('#dp_aos_enabled').is(':checked')        ? '1' : '0',
                                                dp_aos_title_pattern:     $('#dp_aos_title_pattern').val(),
                                                dp_aos_post_status:       $('#dp_aos_post_status').val(),
                                                // === AOS-ADOPT (June 2026) Piece 2: parent slug + structure mode ===
                                                dp_aos_parent_slug:       $('#dp_aos_parent_slug').val(),
                                                dp_aos_structure:         $('#dp_aos_structure').val(),
                                                // === AOS PATCH 2b: include 3 new template fields ===
                                                dp_aos_intro_template:    $('#dp_aos_intro_template').val(),
                                                dp_aos_body_h3_template:  $('#dp_aos_body_h3_template').val(),
                                                dp_aos_meta_desc_template:$('#dp_aos_meta_desc_template').val(),
                                                // === AOS PATCH 2b-grok-toggle (May 2026): include toggle ===
                                                dp_aos_grok_perpage:      $('#dp_aos_grok_perpage').is(':checked') ? '1' : '0',
                                                dp_aosr_min_age_days:     $('#dp_aosr_min_age_days').val(),
                                                // === AOS PATCH 4 (May 2026): canonical strategy ===
                                                dp_aos_canonical_mode:    $('input[name="dp_aos_canonical_mode"]:checked').val(),
                                                // === AOS PATCH 5 (May 2026): menu integration ===
                                                dp_aos_menu_enabled:      $('#dp_aos_menu_enabled').is(':checked') ? '1' : '0',
                                                dp_aos_menu_id:           $('#dp_aos_menu_id').val(),
                                                // === AOS PATCH 5b (May 2026): menu cleanup toggle ===
                                                dp_aos_menu_cleanup_on_delete: $('#dp_aos_menu_cleanup_on_delete').is(':checked') ? '1' : '0',
                                                // === AOS PATCH 6b (May 2026): auto-list children toggle ===
                                                dp_aos_autolist_children:      $('#dp_aos_autolist_children').is(':checked') ? '1' : '0',
                                                // === AOS PATCH 8d (May 2026): outbound link toggle ===
                                                dp_aos_outbound_enabled:       $('#dp_aos_outbound_enabled').is(':checked') ? '1' : '0',
                                                dp_aos_biz_name:               $('#dp_aos_biz_name').val(),
                                                dp_aos_biz_street:             $('#dp_aos_biz_street').val(),
                                                dp_aos_biz_city:               $('#dp_aos_biz_city').val(),
                                                dp_aos_biz_region:             $('#dp_aos_biz_region').val(),
                                                dp_aos_biz_postal:             $('#dp_aos_biz_postal').val(),
                                                dp_aos_biz_country:            $('#dp_aos_biz_country').val(),
                                                dp_aos_biz_phone:              $('#dp_aos_biz_phone').val(),
                                                dp_aos_biz_type:               $('#dp_aos_biz_type').val(),
                                                dp_aos_biz_cid:                $('#dp_aos_biz_cid').val(),
                                                // === v10.10 (Aug 2026): org-schema enrichment fields ===
                                                dp_aos_biz_logo:               $('#dp_aos_biz_logo').val(),
                                                dp_aos_biz_desc:               $('#dp_aos_biz_desc').val(),
                                                dp_aos_biz_founded:            $('#dp_aos_biz_founded').val(),
                                                dp_aos_biz_employees:          $('#dp_aos_biz_employees').val(),
                                                dp_aos_biz_hours:              $('#dp_aos_biz_hours').val(),
                                                dp_aos_biz_social:             $('#dp_aos_biz_social').val(),
                                                // === LM-AUTOADD-2 (May 2026): AoS auto-add Linkmaster toggle ===
                                                dp_aos_autoadd_linkmaster:     $('#dp_aos_autoadd_linkmaster').is(':checked') ? '1' : '0',
                                                dp_aos_cities:            cities,
                                                dp_aos_keywords:          keywords
                                            },
                                            success: function(response) {
                                                $btn.prop('disabled', false).html(originalHtml);
                                                if (response && response.success) {
                                                    var msgText = (response.data && response.data.message) ? response.data.message : 'Saved.';
                                                    $msg.text('\u2713 ' + msgText).css('color', '#2e7d32').show();
                                                    setTimeout(function() { $msg.fadeOut(400); }, 4000);
                                                } else {
                                                    var errText = (response && response.data) ? response.data : 'Save failed.';
                                                    $msg.text('\u2716 ' + errText).css('color', '#c62828').show();
                                                }
                                            },
                                            error: function(xhr, status) {
                                                $btn.prop('disabled', false).html(originalHtml);
                                                var msgText = 'AJAX error - please try again.';
                                                if (status === 'timeout') { msgText = 'Save timed out. Try again.'; }
                                                $msg.text('\u2716 ' + msgText).css('color', '#c62828').show();
                                            }
                                        });
                                    });

                                    // === AOS PATCH 2a: Dry-run preview button handler ===
                                    function dpAosEscapeHtml(s) {
                                        return String(s == null ? '' : s).replace(/[&<>"']/g, function(c) {
                                            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
                                        });
                                    }

                                    $('#dp_aos_dry_run_btn').on('click', function() {
                                        var $btn = $(this);
                                        var $status = $('#dp_aos_dry_run_status');
                                        var $summary = $('#dp_aos_dry_run_summary');
                                        var $tableArea = $('#dp_aos_dry_run_table');
                                        var originalHtml = $btn.data('original-html') || $btn.html();
                                        $btn.data('original-html', originalHtml);
                                        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Planning\u2026');
                                        $status.text('Computing plan\u2026').css('color', '#666');
                                        $summary.html('');
                                        $tableArea.html('');

                                        $.ajax({
                                            url: ajaxurl,
                                            type: 'POST',
                                            timeout: 60000,
                                            data: {
                                                action: 'dp_aos_dry_run',
                                                nonce:  '<?php echo esc_js(wp_create_nonce("dynamic_post_nonce")); ?>'
                                            },
                                            success: function(response) {
                                                $btn.prop('disabled', false).html(originalHtml);
                                                if (!response || !response.success) {
                                                    var err = (response && response.data) ? response.data : 'Preview failed.';
                                                    $status.text('');
                                                    $summary.html('<div class="alert alert-danger" style="margin:0;">' + dpAosEscapeHtml(err) + '</div>');
                                                    return;
                                                }
                                                var data = response.data || {};
                                                $status.text('Plan ready.');

                                                if (data.count === 0) {
                                                    $summary.html('<div class="alert alert-warning" style="margin:0;">' + dpAosEscapeHtml(data.message || 'Nothing to plan.') + '</div>');
                                                    return;
                                                }

                                                // Summary card
                                                var summaryHtml = '<div style="background:#fff; padding:15px; border:1px solid #ddd; border-radius:4px;">';
                                                summaryHtml += '<strong>Plan summary:</strong> ';
                                                summaryHtml += '<span style="color:#2e7d32; font-weight:bold;">' + data.would_create + '</span> would create &middot; ';
                                                summaryHtml += '<span style="color:#1976d2; font-weight:bold;">' + data.regenerate_rows + '</span> would regenerate &middot; ';
                                                summaryHtml += '<span style="color:#d32f2f; font-weight:bold;">' + data.collisions + '</span> collisions &middot; ';
                                                summaryHtml += '<span style="color:#f57c00; font-weight:bold;">' + data.invalid_rows + '</span> invalid (no source) ';
                                                summaryHtml += '<br><small style="color:#666;">Parent: ' + dpAosEscapeHtml(data.parent_url) + ' (' + (data.parent_status === 'exists' ? 'already exists' : 'will be created on first generate') + ')</small>';

                                                // === AOS PATCH 2a-status (May 2026): post status preview line ===
                                                // Conditional color: publish=green (visible immediately),
                                                // draft/pending=amber (manual publish required).
                                                if (data.post_status) {
                                                    var statusLabel = '';
                                                    var statusColor = '';
                                                    var statusNote  = '';
                                                    if (data.post_status === 'publish') {
                                                        statusLabel = 'Publish Immediately';
                                                        statusColor = '#2e7d32';
                                                        statusNote  = ' (generated pages will be live immediately)';
                                                    } else if (data.post_status === 'pending') {
                                                        statusLabel = 'Pending Review';
                                                        statusColor = '#f57c00';
                                                        statusNote  = ' (pages need approval to go live)';
                                                    } else { // draft (default)
                                                        statusLabel = 'Draft';
                                                        statusColor = '#f57c00';
                                                        statusNote  = ' (pages will require manual publish to be visible to visitors)';
                                                    }
                                                    summaryHtml += '<br><small style="color:' + statusColor + '; font-weight:600;">Post status: ' + statusLabel + '</small><small style="color:#666;">' + statusNote + '</small>';
                                                }

                                                // === AOS PATCH 2b-grok-toggle: cost preview line ===
                                                if (data.grok_perpage_enabled) {
                                                    var costColor = data.grok_will_abort ? '#c62828' : '#2e7d32';
                                                    var costIcon  = data.grok_will_abort ? '\u26a0\ufe0f' : '\u2713';
                                                    var haveText  = (data.grok_credits_have === -1) ? 'unlimited' : data.grok_credits_have;
                                                    summaryHtml += '<br><small style="color:' + costColor + '; font-weight:600;">' + costIcon + ' Grok per-page customization: ON \u2014 needs ' + data.grok_credits_needed + ' credit' + (data.grok_credits_needed === 1 ? '' : 's') + ', you have ' + haveText + '.';
                                                    if (data.grok_will_abort) {
                                                        summaryHtml += ' <strong>Generation will be refused at run start (not enough credits).</strong>';
                                                    }
                                                    summaryHtml += '</small>';
                                                } else {
                                                    summaryHtml += '<br><small style="color:#666;">Grok per-page customization: OFF (template substitution only, no Grok credits used).</small>';
                                                }

                                                summaryHtml += '</div>';
                                                $summary.html(summaryHtml);

                                                // Detail table
                                                var html = '<div class="table-responsive" style="margin-top:10px; max-height:500px; overflow-y:auto;">';
                                                html += '<table class="table table-striped" style="margin-bottom:0;">';
                                                html += '<thead><tr class="info">';
                                                html += '<th style="width:40px;">#</th>';
                                                html += '<th>City</th>';
                                                html += '<th>Keyword</th>';
                                                html += '<th>Generated Title</th>';
                                                html += '<th>Would-be URL</th>';
                                                html += '<th style="width:140px;">Status</th>';
                                                html += '</tr></thead><tbody>';
                                                data.plan.forEach(function(p) {
                                                    var statusLabel = '';
                                                    var rowStyle = '';
                                                    switch (p.status) {
                                                        case 'would_create':
                                                            statusLabel = '<span style="color:#2e7d32; font-weight:bold;"><i class="fas fa-plus-circle"></i> Would create</span>';
                                                            break;
                                                        case 'regenerate':
                                                            statusLabel = '<span style="color:#1976d2; font-weight:bold;"><i class="fas fa-sync"></i> Regenerate</span>';
                                                            rowStyle = 'background:#e3f2fd;';
                                                            break;
                                                        case 'collision':
                                                            statusLabel = '<span style="color:#d32f2f; font-weight:bold;"><i class="fas fa-exclamation-triangle"></i> Collision (skip)</span>';
                                                            rowStyle = 'background:#ffebee;';
                                                            break;
                                                        case 'invalid_source':
                                                        case 'source_missing':
                                                            statusLabel = '<span style="color:#f57c00; font-weight:bold;"><i class="fas fa-ban"></i> Invalid (skip)</span>';
                                                            rowStyle = 'background:#fff8e1;';
                                                            break;
                                                        default:
                                                            statusLabel = dpAosEscapeHtml(p.status);
                                                    }
                                                    html += '<tr style="' + rowStyle + '" title="' + dpAosEscapeHtml(p.detail) + '">';
                                                    html += '<td>' + p.index + '</td>';
                                                    html += '<td>' + dpAosEscapeHtml(p.city) + '</td>';
                                                    html += '<td>' + dpAosEscapeHtml(p.keyword) + '</td>';
                                                    html += '<td>' + dpAosEscapeHtml(p.title) + '</td>';
                                                    html += '<td><code style="font-size:11px;">' + dpAosEscapeHtml(p.url) + '</code></td>';
                                                    html += '<td>' + statusLabel + '</td>';
                                                    html += '</tr>';

                                                    // === AOS PATCH 2b: preview row for would_create entries ===
                                                    // Renders a secondary row beneath each would_create entry
                                                    // showing the SEO modifications that Patch 2c will perform.
                                                    // Folded inside <details> so the table stays compact.
                                                    if (p.status === 'would_create' && p.preview_modifications) {
                                                        var modList = '';
                                                        for (var i = 0; i < p.preview_modifications.length; i++) {
                                                            modList += '<li>' + dpAosEscapeHtml(p.preview_modifications[i]) + '</li>';
                                                        }
                                                        html += '<tr style="background:#f9fdf9;"><td></td><td colspan="5" style="padding:8px 12px;">';
                                                        html += '<details><summary style="cursor:pointer; color:#1976d2; font-weight:600;">Preview SEO modifications &amp; meta description</summary>';
                                                        html += '<div style="margin-top:8px;">';
                                                        html += '<strong>Modifications planned:</strong><ul style="margin:4px 0 8px 18px;">' + modList + '</ul>';
                                                        if (p.preview_meta_desc) {
                                                            html += '<strong>Meta description:</strong> <span style="color:#888; font-weight:normal; font-size:11px;">(edit above and rerun preview)</span><br>';
                                                            html += '<code style="display:block; padding:6px 8px; background:#fff; border:1px solid #ddd; border-radius:3px; margin:4px 0 8px 0; font-size:11px; white-space:pre-wrap;">' + dpAosEscapeHtml(p.preview_meta_desc) + '</code>';
                                                        }
                                                        if (p.preview_content_excerpt) {
                                                            html += '<strong>Content preview (first 300 chars, tags stripped):</strong> <span style="color:#888; font-weight:normal; font-size:11px;">(edit the source page and rerun preview)</span><br>';
                                                            html += '<code style="display:block; padding:6px 8px; background:#fff; border:1px solid #ddd; border-radius:3px; margin:4px 0 0 0; font-size:11px; white-space:pre-wrap;">' + dpAosEscapeHtml(p.preview_content_excerpt) + '\u2026</code>';
                                                        }
                                                        html += '</div></details>';
                                                        html += '</td></tr>';
                                                    }
                                                });
                                                html += '</tbody></table></div>';
                                                $tableArea.html(html);
                                            },
                                            error: function(xhr, status) {
                                                $btn.prop('disabled', false).html(originalHtml);
                                                var msg = 'AJAX error \u2014 please try again.';
                                                if (status === 'timeout') { msg = 'Plan timed out. Reduce city or keyword count.'; }
                                                $status.text('');
                                                $summary.html('<div class="alert alert-danger" style="margin:0;">' + dpAosEscapeHtml(msg) + '</div>');
                                            }
                                        });
                                    });

                                    // === AOS PATCH 2c (May 2026): Generate Pages handler ============
                                    // Plan-then-execute pattern. Sequence:
                                    //   1. Confirm dialog
                                    //   2. POST dp_aos_generate_start → returns run_id + total
                                    //   3. Loop: POST dp_aos_generate_batch with run_id + batch_start
                                    //   4. Update progress bar after each batch
                                    //   5. Stop when done=true or cancelled=true
                                    var dpAosCurrentRunId = null;
                                    var dpAosCancelRequested = false;
                                    // === AOS PATCH 8b (May 2026): animation state for between-batch dead time ===
                                    var dpAosAnimInterval = null;
                                    var dpAosAnimDots = 0;
                                    // Starts a periodic ellipsis animation on the progress text. Cleared
                                    // whenever progress text is updated by a returning batch, so the
                                    // animation never overwrites real progress data.
                                    function dpAosStartProgressAnimation($progressText, baseText) {
                                        dpAosStopProgressAnimation();
                                        dpAosAnimDots = 0;
                                        $progressText.html('<i class="fas fa-spinner fa-spin" style="margin-right:8px;"></i>' + baseText);
                                        dpAosAnimInterval = setInterval(function() {
                                            dpAosAnimDots = (dpAosAnimDots + 1) % 4;
                                            var dots = ['', '.', '..', '...'][dpAosAnimDots];
                                            $progressText.html('<i class="fas fa-spinner fa-spin" style="margin-right:8px;"></i>' + baseText + dots);
                                        }, 500);
                                    }
                                    function dpAosStopProgressAnimation() {
                                        if (dpAosAnimInterval) {
                                            clearInterval(dpAosAnimInterval);
                                            dpAosAnimInterval = null;
                                        }
                                    }

                                    $('#dp_aos_generate_btn').on('click', function() {
                                        var $btn = $(this);
                                        var $cancelBtn = $('#dp_aos_generate_cancel_btn');
                                        var $status = $('#dp_aos_generate_status');
                                        var $summary = $('#dp_aos_generate_summary');
                                        var $errors = $('#dp_aos_generate_errors');
                                        var $progressWrap = $('#dp_aos_generate_progress_wrap');
                                        var $progressBar = $('#dp_aos_generate_progress_bar');
                                        var $progressText = $('#dp_aos_generate_progress_text');

                                        if (!confirm('This will create real WordPress pages in your site. Continue?\n\nMake sure you reviewed the Preview generation plan above.')) {
                                            return;
                                        }

                                        $btn.prop('disabled', true);
                                        $cancelBtn.show();
                                        $status.text('Starting…').css('color', '#666');
                                        $summary.html('');
                                        $errors.html('');
                                        $progressWrap.show();
                                        $progressBar.css('width', '0%');
                                        // === AOS PATCH 8b (May 2026): spinner + animated dots ===
                                        dpAosStartProgressAnimation($progressText, 'Building plan');
                                        dpAosCancelRequested = false;

                                        // === Phase 1: start the run ===
                                        $.ajax({
                                            url: ajaxurl,
                                            type: 'POST',
                                            timeout: 60000,
                                            data: {
                                                action: 'dp_aos_generate_start',
                                                nonce:  '<?php echo esc_js(wp_create_nonce("dynamic_post_nonce")); ?>'
                                            },
                                            success: function(response) {
                                                if (!response || !response.success) {
                                                    var err = (response && response.data) ? response.data : 'Start failed.';
                                                    dpAosGenerateFinish($btn, $cancelBtn, $status, $progressWrap, $summary, err, true);
                                                    return;
                                                }
                                                dpAosCurrentRunId = response.data.run_id;
                                                // === AOS PATCH 8b (May 2026): clearer 'page 1 of N' + spinner/dots ===
                                                dpAosStartProgressAnimation($progressText, 'Generating page 1 of ' + response.data.total_rows);
                                                // Kick off the first batch.
                                                dpAosRunNextBatch(0, response.data.total_rows);
                                            },
                                            error: function(xhr, status) {
                                                var msg = (status === 'timeout') ? 'Start timed out.' : 'AJAX error on start.';
                                                dpAosGenerateFinish($btn, $cancelBtn, $status, $progressWrap, $summary, msg, true);
                                            }
                                        });

                                        function dpAosRunNextBatch(batchStart, totalRows) {
                                            if (dpAosCancelRequested) {
                                                // Wait for the in-flight batch (if any) to ack the cancel.
                                                // For now, request cancellation server-side.
                                                $.ajax({
                                                    url: ajaxurl,
                                                    type: 'POST',
                                                    data: {
                                                        action: 'dp_aos_generate_cancel',
                                                        nonce:  '<?php echo esc_js(wp_create_nonce("dynamic_post_nonce")); ?>',
                                                        run_id: dpAosCurrentRunId
                                                    }
                                                });
                                            }
                                            $.ajax({
                                                url: ajaxurl,
                                                type: 'POST',
                                                timeout: 120000,
                                                data: {
                                                    action: 'dp_aos_generate_batch',
                                                    nonce:  '<?php echo esc_js(wp_create_nonce("dynamic_post_nonce")); ?>',
                                                    run_id: dpAosCurrentRunId,
                                                    batch_start: batchStart
                                                },
                                                success: function(response) {
                                                    if (!response || !response.success) {
                                                        var err = (response && response.data) ? response.data : 'Batch failed.';
                                                        dpAosGenerateFinish($btn, $cancelBtn, $status, $progressWrap, $summary, err, true);
                                                        return;
                                                    }
                                                    var d = response.data;
                                                    $progressBar.css('width', d.progress_pct + '%');
                                                    // === AOS PATCH 8b (May 2026): stop animation, show real progress ===
                                                    // Batch returned with hard counts — replace the animated
                                                    // ellipsis text with concrete numbers. If still in progress
                                                    // (not done/cancelled), restart the animation for the next
                                                    // dead zone.
                                                    dpAosStopProgressAnimation();
                                                    // === AOS PATCH 8b-fix (May 2026): no spinner when run is complete ===
                                                    // Previously: line below unconditionally inserted a static
                                                    // <i class="fa-spinner fa-spin"> icon into the progress text
                                                    // HTML. That static icon survives dpAosStopProgressAnimation()
                                                    // (which only clears the JS interval, not the inline DOM icon),
                                                    // so it kept spinning AFTER the success summary rendered.
                                                    //
                                                    // Now: include the spinner ONLY when there's still work to do
                                                    // (next batch coming). On done/cancelled, write plain text so
                                                    // the user sees "100% complete" without a spinning icon
                                                    // contradicting the success message.
                                                    var spinnerHtml = (d.done || d.cancelled) ? '' : '<i class="fas fa-spinner fa-spin" style="margin-right:8px;"></i>';
                                                    $progressText.html(spinnerHtml + 'Created ' + d.total_created + ' · Skipped ' + d.total_skipped + ' · Errors ' + d.total_errors + ' · ' + d.progress_pct + '%');

                                                    if (d.done || d.cancelled) {
                                                        // Render final summary + error list.
                                                        var finalMsg = '';
                                                        // === AOS PATCH 5d (May 2026): menu activity suffix ===
                                                        // Only show the menu line when there was menu activity
                                                        // (added > 0 or existing > 0). If menu integration was
                                                        // off, neither will be set in the response, and the
                                                        // suffix stays empty.
                                                        var menuSuffix = '';
                                                        var menuAdded    = (typeof d.total_menu_added    === 'number') ? d.total_menu_added    : 0;
                                                        var menuExisting = (typeof d.total_menu_existing === 'number') ? d.total_menu_existing : 0;
                                                        if (menuAdded > 0 || menuExisting > 0) {
                                                            menuSuffix = ' ' + menuAdded + ' menu item' + (menuAdded === 1 ? '' : 's') + ' added, ' + menuExisting + ' already present.';
                                                        }

                                                        if (d.cancelled) {
                                                            finalMsg = '<div class="alert alert-warning" style="margin:0;"><strong>Run cancelled.</strong> ' + d.total_created + ' pages created before stop. ' + d.total_skipped + ' skipped, ' + d.total_errors + ' errors.' + menuSuffix + '</div>';
                                                        } else {
                                                            finalMsg = '<div class="alert alert-success" style="margin:0;"><strong>Generation complete.</strong> ' + d.total_created + ' pages created, ' + d.total_skipped + ' skipped, ' + d.total_errors + ' errors.' + menuSuffix + '</div>';
                                                        }
                                                        $summary.html(finalMsg);

                                                        if (d.error_messages && d.error_messages.length > 0) {
                                                            var errHtml = '<details style="margin-top:10px;"><summary style="cursor:pointer; color:#1976d2; font-weight:600;">Show ' + d.error_messages.length + ' error/skip message(s)</summary>';
                                                            errHtml += '<ul style="margin:8px 0 0 20px; font-size:13px;">';
                                                            for (var i = 0; i < d.error_messages.length; i++) {
                                                                errHtml += '<li>' + dpAosEscapeHtml(d.error_messages[i]) + '</li>';
                                                            }
                                                            errHtml += '</ul></details>';
                                                            $errors.html(errHtml);
                                                        }
                                                        dpAosGenerateFinish($btn, $cancelBtn, $status, $progressWrap, null, null, false);
                                                        return;
                                                    }

                                                    // Continue to next batch.
                                                    setTimeout(function() {
                                                        dpAosRunNextBatch(d.next_batch_start, totalRows);
                                                    }, 250); // small breather to let the server settle
                                                },
                                                error: function(xhr, status) {
                                                    var msg = (status === 'timeout') ? 'Batch timed out. Some pages may have been created — check the Pages list.' : 'AJAX error on batch ' + batchStart + '.';
                                                    dpAosGenerateFinish($btn, $cancelBtn, $status, $progressWrap, $summary, msg, true);
                                                }
                                            });
                                        }
                                    });

                                    $('#dp_aos_generate_cancel_btn').on('click', function() {
                                        if (!confirm('Cancel the run? Pages already created will stay (they have the _dp_aos_generated marker for safe bulk delete later).')) {
                                            return;
                                        }
                                        dpAosCancelRequested = true;
                                        $(this).prop('disabled', true).text('Cancelling…');
                                    });

                                    function dpAosGenerateFinish($btn, $cancelBtn, $status, $progressWrap, $summary, errMsg, isError) {
                                        // === AOS PATCH 8b (May 2026): stop animation on run end ===
                                        dpAosStopProgressAnimation();
                                        $btn.prop('disabled', false);
                                        $cancelBtn.hide().prop('disabled', false).html('<i class="fas fa-stop"></i> Cancel Run');
                                        if (isError && errMsg) {
                                            if ($summary) {
                                                $summary.html('<div class="alert alert-danger" style="margin:0;">' + dpAosEscapeHtml(errMsg) + '</div>');
                                            }
                                            $status.text('');
                                        } else {
                                            $status.text('Done.');
                                        }
                                    }

                                    // === AOS PATCH 2b-grok: Get Help from Grok button handler ===
                                    $('#dp_aos_grok_intro_btn').on('click', function() {
                                        var $btn = $(this);
                                        var $msg = $('#dp_aos_grok_intro_msg');
                                        var $textarea = $('#dp_aos_intro_template');
                                        var originalHtml = $btn.data('original-html') || $btn.html();
                                        $btn.data('original-html', originalHtml);

                                        // === Warn before overwriting existing text ===
                                        var currentText = ($textarea.val() || '').trim();
                                        if (currentText.length > 0) {
                                            if (!confirm('This will REPLACE the current intro template text. Continue?')) {
                                                return;
                                            }
                                        }

                                        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Asking Grok\u2026');
                                        $msg.text('Grok is writing\u2026 (this takes 5-30 seconds)').css('color', '#666');

                                        $.ajax({
                                            url: ajaxurl,
                                            type: 'POST',
                                            timeout: 60000,
                                            data: {
                                                action: 'dp_aos_grok_write_intro',
                                                nonce:  '<?php echo esc_js(wp_create_nonce("dynamic_post_nonce")); ?>'
                                            },
                                            success: function(response) {
                                                $btn.prop('disabled', false).html(originalHtml);
                                                if (response && response.success && response.data && response.data.text) {
                                                    $textarea.val(response.data.text);
                                                    $msg.text('\u2713 ' + (response.data.message || 'Grok wrote a new intro template.')).css('color', '#2e7d32');
                                                    setTimeout(function() {
                                                        $msg.text('Click to have Grok write an SEO-friendly intro template using {keyword} and {city} tokens.').css('color', '#666');
                                                    }, 6000);
                                                } else {
                                                    var err = (response && response.data) ? response.data : 'Request failed.';
                                                    $msg.text('\u2716 ' + err).css('color', '#c62828');
                                                }
                                            },
                                            error: function(xhr, status) {
                                                $btn.prop('disabled', false).html(originalHtml);
                                                var msg = 'AJAX error \u2014 please try again.';
                                                if (status === 'timeout') { msg = 'Grok timed out. Please try again.'; }
                                                $msg.text('\u2716 ' + msg).css('color', '#c62828');
                                            }
                                        });
                                    });

                                    // === AOS PATCH 3 (May 2026): Safe Bulk Delete handlers ============
                                    // Two AJAX actions:
                                    //   dp_aos_delete_count → refresh button counts
                                    //   dp_aos_delete_batch → chained batch deletion
                                    var dpAosDeleteMode = 'force'; // set in confirm dialog per click

                                    function dpAosDeleteRefreshCounts() {
                                        $.ajax({
                                            url: ajaxurl,
                                            type: 'POST',
                                            timeout: 30000,
                                            data: {
                                                action: 'dp_aos_delete_count',
                                                nonce:  '<?php echo esc_js(wp_create_nonce("dynamic_post_nonce")); ?>'
                                            },
                                            success: function(response) {
                                                if (response && response.success) {
                                                    var d = response.data;
                                                    $('#dp_aos_count_leaf').text('(' + d.leaf_count + ')');
                                                    $('#dp_aos_count_leaf_city').text('(' + (d.leaf_count + d.city_count) + ')');
                                                    $('#dp_aos_count_all').text('(' + d.total + ')');
                                                } else {
                                                    $('#dp_aos_count_leaf').text('(?)');
                                                    $('#dp_aos_count_leaf_city').text('(?)');
                                                    $('#dp_aos_count_all').text('(?)');
                                                }
                                            },
                                            error: function() {
                                                $('#dp_aos_count_leaf').text('(?)');
                                                $('#dp_aos_count_leaf_city').text('(?)');
                                                $('#dp_aos_count_all').text('(?)');
                                            }
                                        });
                                    }

                                    // Auto-load counts on tab open.
                                    dpAosDeleteRefreshCounts();

                                    $('#dp_aos_delete_refresh_btn').on('click', function() {
                                        dpAosDeleteRefreshCounts();
                                    });

                                    function dpAosDeleteAskMode() {
                                        // Returns 'force' | 'trash' | null (cancelled).
                                        var ans = prompt('Delete mode?\n\n  force = permanent delete (frees the URL slug for reuse)\n  trash = move to trash (reversible for 30 days, but slug stays held)\n\nType "force" or "trash":', 'force');
                                        if (ans === null) { return null; }
                                        ans = (ans + '').toLowerCase().trim();
                                        if (ans !== 'force' && ans !== 'trash') {
                                            alert('Invalid mode. Aborted.');
                                            return null;
                                        }
                                        return ans;
                                    }

                                    function dpAosDeleteStart(scope, scopeLabel, requireTypedConfirm) {
                                        if (!confirm('About to delete: ' + scopeLabel + '.\n\nClick OK to choose mode and proceed, Cancel to abort.')) {
                                            return;
                                        }
                                        var mode = dpAosDeleteAskMode();
                                        if (mode === null) { return; }

                                        var confirmStr = '';
                                        if (requireTypedConfirm) {
                                            confirmStr = prompt('FINAL STEP: type DELETE (uppercase) to confirm "' + scopeLabel + '" (' + mode + ' mode).', '');
                                            if (confirmStr === null) { return; }
                                            if (confirmStr !== 'DELETE') {
                                                alert('Confirmation did not match. Aborted.');
                                                return;
                                            }
                                        }

                                        dpAosDeleteMode = mode;
                                        var $progressWrap = $('#dp_aos_delete_progress_wrap');
                                        var $progressBar  = $('#dp_aos_delete_progress_bar');
                                        var $progressText = $('#dp_aos_delete_progress_text');
                                        var $summary      = $('#dp_aos_delete_summary');
                                        var $errors       = $('#dp_aos_delete_errors');
                                        $progressWrap.show();
                                        $progressBar.css('width', '0%');
                                        $progressText.text('Deleting (' + mode + ')…');
                                        $summary.html('');
                                        $errors.html('');

                                        // Disable buttons during run.
                                        $('#dp_aos_delete_leaf_btn, #dp_aos_delete_leaf_city_btn, #dp_aos_delete_all_btn, #dp_aos_delete_refresh_btn').prop('disabled', true);

                                        dpAosDeleteRunBatch(scope, mode, confirmStr, scopeLabel, 0);
                                    }

                                    function dpAosDeleteRunBatch(scope, mode, confirmStr, scopeLabel, startingTotal) {
                                        $.ajax({
                                            url: ajaxurl,
                                            type: 'POST',
                                            timeout: 120000,
                                            data: {
                                                action:  'dp_aos_delete_batch',
                                                nonce:   '<?php echo esc_js(wp_create_nonce("dynamic_post_nonce")); ?>',
                                                scope:   scope,
                                                mode:    mode,
                                                confirm: confirmStr
                                            },
                                            success: function(response) {
                                                if (!response || !response.success) {
                                                    var err = (response && response.data) ? response.data : 'Batch failed.';
                                                    dpAosDeleteFinish(err, true);
                                                    return;
                                                }
                                                var d = response.data;
                                                var total = d.total_deleted + d.remaining;
                                                var pct = (total > 0) ? Math.round((d.total_deleted / total) * 100) : 100;
                                                $('#dp_aos_delete_progress_bar').css('width', pct + '%');
                                                $('#dp_aos_delete_progress_text').text('Deleted ' + d.total_deleted + ' · Remaining ' + d.remaining + ' · ' + pct + '%' + (d.skipped_adopted > 0 ? ' · Adopted protected: ' + d.skipped_adopted : '') + (d.skipped_anomalies > 0 ? ' · Anomalies skipped: ' + d.skipped_anomalies : ''));

                                                if (d.done || d.deleted_this_batch === 0) {
                                                    // Done — final summary
                                                    var msg = '<div class="alert alert-success" style="margin:0;"><strong>Delete complete (' + scopeLabel + ', ' + mode + ' mode).</strong> ' + d.total_deleted + ' pages removed.';
                                                    if (d.skipped_adopted > 0) {
                                                        msg += ' ' + d.skipped_adopted + ' adopted (hand-built) page' + (d.skipped_adopted === 1 ? '' : 's') + ' protected — not deleted.';
                                                    }
                                                    if (d.skipped_anomalies > 0) {
                                                        msg += ' ' + d.skipped_anomalies + ' anomaly skip' + (d.skipped_anomalies === 1 ? '' : 's') + ' (see details below).';
                                                    }
                                                    msg += '</div>';
                                                    $('#dp_aos_delete_summary').html(msg);

                                                    if (d.errors && d.errors.length > 0) {
                                                        var errHtml = '<details style="margin-top:10px;"><summary style="cursor:pointer; color:#1976d2; font-weight:600;">Show ' + d.errors.length + ' error/skip message(s)</summary><ul style="margin:8px 0 0 20px; font-size:13px;">';
                                                        for (var i = 0; i < d.errors.length; i++) {
                                                            errHtml += '<li>' + dpAosEscapeHtml(d.errors[i]) + '</li>';
                                                        }
                                                        errHtml += '</ul></details>';
                                                        $('#dp_aos_delete_errors').html(errHtml);
                                                    }
                                                    dpAosDeleteFinish(null, false);
                                                    dpAosDeleteRefreshCounts();
                                                    return;
                                                }

                                                setTimeout(function() {
                                                    dpAosDeleteRunBatch(scope, mode, confirmStr, scopeLabel, startingTotal);
                                                }, 250);
                                            },
                                            error: function(xhr, status) {
                                                var msg = (status === 'timeout') ? 'Batch timed out. Some pages may have been deleted — refresh counts to check.' : 'AJAX error during batch.';
                                                dpAosDeleteFinish(msg, true);
                                            }
                                        });
                                    }

                                    function dpAosDeleteFinish(errMsg, isError) {
                                        $('#dp_aos_delete_leaf_btn, #dp_aos_delete_leaf_city_btn, #dp_aos_delete_all_btn, #dp_aos_delete_refresh_btn').prop('disabled', false);
                                        if (isError && errMsg) {
                                            $('#dp_aos_delete_summary').html('<div class="alert alert-danger" style="margin:0;">' + dpAosEscapeHtml(errMsg) + '</div>');
                                            dpAosDeleteRefreshCounts();
                                        }
                                    }

                                    $('#dp_aos_delete_leaf_btn').on('click', function() {
                                        dpAosDeleteStart('leaf', 'Leafs only', false);
                                    });
                                    $('#dp_aos_delete_leaf_city_btn').on('click', function() {
                                        dpAosDeleteStart('leaf_city', 'Leafs + Cities', false);
                                    });
                                    $('#dp_aos_delete_all_btn').on('click', function() {
                                        dpAosDeleteStart('all', 'Everything (Leafs + Cities + Parent)', true);
                                    });

                                    // === AOS PATCH 3a (May 2026): Preview list handlers ===========
                                    // Three Preview buttons. Each toggles a table below its row,
                                    // populated from dp_aos_delete_preview AJAX. Read-only display.
                                    //
                                    // Toggle behavior: first click loads + shows; subsequent
                                    // clicks toggle visibility without re-fetching (avoid wasted
                                    // server hits). To force re-fetch, admin uses the Refresh
                                    // icon (which clears counts only — preview tables are not
                                    // auto-refreshed by Refresh, by design lock-in).
                                    function dpAosPreviewToggle(scope, $btn, $tableArea) {
                                        // If table already populated and visible, just hide it.
                                        if ($tableArea.is(':visible') && $tableArea.data('loaded') === true) {
                                            $tableArea.hide();
                                            return;
                                        }
                                        // If populated but hidden, just show it.
                                        if ($tableArea.data('loaded') === true) {
                                            $tableArea.show();
                                            return;
                                        }
                                        // First-time load.
                                        var originalHtml = $btn.html();
                                        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Loading…');
                                        $tableArea.html('').show();

                                        $.ajax({
                                            url: ajaxurl,
                                            type: 'POST',
                                            timeout: 60000,
                                            data: {
                                                action: 'dp_aos_delete_preview',
                                                nonce:  '<?php echo esc_js(wp_create_nonce("dynamic_post_nonce")); ?>',
                                                scope:  scope
                                            },
                                            success: function(response) {
                                                $btn.prop('disabled', false).html(originalHtml);
                                                if (!response || !response.success) {
                                                    var err = (response && response.data) ? response.data : 'Preview failed.';
                                                    $tableArea.html('<div class="alert alert-danger" style="margin:0;">' + dpAosEscapeHtml(err) + '</div>');
                                                    return;
                                                }
                                                var d = response.data;
                                                if (!d.pages || d.pages.length === 0) {
                                                    $tableArea.html('<div class="alert alert-info" style="margin:0;">No pages match this scope. Nothing would be deleted.</div>');
                                                    $tableArea.data('loaded', true);
                                                    return;
                                                }
                                                var html = '<div style="background:#fff; padding:10px; border:1px solid #ddd; border-radius:4px; max-height:400px; overflow-y:auto;">';
                                                html += '<div style="margin-bottom:8px;"><strong>' + d.count + ' page' + (d.count === 1 ? '' : 's') + ' would be deleted</strong> by the corresponding Delete button:</div>';
                                                html += '<table class="table table-condensed table-striped" style="margin-bottom:0;"><thead><tr>';
                                                html += '<th style="width:40px;">#</th>';
                                                html += '<th>Title</th>';
                                                html += '<th>URL</th>';
                                                html += '<th style="width:70px;">Tier</th>';
                                                html += '<th style="width:80px;">Status</th>';
                                                html += '</tr></thead><tbody>';
                                                for (var i = 0; i < d.pages.length; i++) {
                                                    var p = d.pages[i];
                                                    var tierBadge = p.tier;
                                                    var tierColor = '#666';
                                                    if (p.tier === 'leaf')   { tierColor = '#2e7d32'; }
                                                    if (p.tier === 'city')   { tierColor = '#1976d2'; }
                                                    if (p.tier === 'parent') { tierColor = '#b71c1c'; }
                                                    html += '<tr>';
                                                    html += '<td>' + (i + 1) + '</td>';
                                                    html += '<td>' + dpAosEscapeHtml(p.title) + '</td>';
                                                    html += '<td><code style="font-size:11px;">' + dpAosEscapeHtml(p.url) + '</code></td>';
                                                    html += '<td><span style="color:' + tierColor + '; font-weight:600;">' + dpAosEscapeHtml(tierBadge) + '</span></td>';
                                                    html += '<td>' + dpAosEscapeHtml(p.status) + '</td>';
                                                    html += '</tr>';
                                                }
                                                html += '</tbody></table></div>';
                                                $tableArea.html(html);
                                                $tableArea.data('loaded', true);
                                            },
                                            error: function(xhr, status) {
                                                $btn.prop('disabled', false).html(originalHtml);
                                                var msg = (status === 'timeout') ? 'Preview timed out.' : 'AJAX error \u2014 please try again.';
                                                $tableArea.html('<div class="alert alert-danger" style="margin:0;">' + dpAosEscapeHtml(msg) + '</div>');
                                            }
                                        });
                                    }

                                    $('#dp_aos_preview_leaf_btn').on('click', function() {
                                        dpAosPreviewToggle('leaf', $(this), $('#dp_aos_preview_leaf_table'));
                                    });
                                    $('#dp_aos_preview_leaf_city_btn').on('click', function() {
                                        dpAosPreviewToggle('leaf_city', $(this), $('#dp_aos_preview_leaf_city_table'));
                                    });
                                    $('#dp_aos_preview_all_btn').on('click', function() {
                                        dpAosPreviewToggle('all', $(this), $('#dp_aos_preview_all_table'));
                                    });
                                });
                                </script>

                <?php
                                // === R2-2a (May 2026): AoS Content Refresh — inline, collapsible, READ-ONLY ==
                                // Replaces the AOSR-3 modal (Option A: inline panel; modal retired).
                                // This patch renders the bottom-25% target list / verdict message
                                // INLINE at page load by calling the patch-2 verdict directly. The
                                // commit ("Refresh Now") is NOT wired yet — it is a disabled
                                // placeholder so the layout is final; R2-2b wires the two-click
                                // confirm + commit.
                                //
                                // Tier/grace gating is unchanged from AOSR-3 (still resolved
                                // server-side off $class via PUBLIC methods only; is_callable()
                                // respects visibility from this WP_Plugin_Dynamic_Post_Settings
                                // scope). Collapsible has its OWN toggle (dpAosrTogglePanel),
                                // default-closed, independent of the PVTRACKER summary toggle.
                                $aosr_tier = (isset($class) && is_object($class) && is_callable(array($class, 'dp_get_my_tier')))
                                    ? $class->dp_get_my_tier()
                                    : 'free';
                                $aosr_premium = in_array($aosr_tier, array('premium', 'enterprise'), true);
                                // Grace mirror (BOTH lkg-in-grace AND a currently-unhealthy API),
                                // matching the authoritative private tier5_grace_should_override().
                                $aosr_lkg_in_grace = (isset($class) && is_object($class) && is_callable(array($class, 'dp_lkg_in_grace')))
                                    ? (bool) $class->dp_lkg_in_grace()
                                    : false;
                                $aosr_api_type_now = (isset($class) && is_object($class) && is_callable(array($class, 'get_api_type')))
                                    ? (string) $class->get_api_type()
                                    : 'Free API Key';
                                $aosr_api_healthy = in_array($aosr_api_type_now, array('Full API Key', 'Free API Key'), true);
                                $aosr_in_grace = ($aosr_lkg_in_grace && !$aosr_api_healthy);
                                $aosr_upgrade_url = 'https://shop.service2client.com/subscribe-now/all/dynamic-content/wordpress-content-seo-plugin-m.html';

                                // Compute the verdict server-side (only when premium + not in
                                // grace, to avoid unnecessary work in the gated states). Cheap:
                                // one get_posts + N postmeta reads, same cost class as the
                                // PVTRACKER summary already on this tab.
                                $aosr_verdict = null;
                                if ($aosr_premium && !$aosr_in_grace
                                    && isset($class) && is_object($class)
                                    && is_callable(array($class, 'aosr_evaluate_refresh'))) {
                                    $aosr_verdict = $class->aosr_evaluate_refresh();
                                }
                                // Unlimited / remaining credits for the cost line.
                                // === v9.9 Build 7: show the REAL remaining the refresh gate enforces ===
                                // (was the Free lifetime trial counter, which never matched what Build 2/6
                                // actually check). Remaining = monthly cap - used; -1 = unlimited.
                                if (isset($class) && is_object($class) && is_callable(array($class, 'is_grok_unlimited_site')) && $class->is_grok_unlimited_site()) {
                                    $aosr_credits = -1;
                                } elseif (isset($class) && is_object($class) && is_callable(array($class, 'dp_get_my_cap')) && is_callable(array($class, 'get_grok_monthly_count'))) {
                                    $aosr_cap_n   = (int) $class->dp_get_my_cap('grok_credits_per_month');
                                    $aosr_credits = ($aosr_cap_n === -1) ? -1 : max(0, $aosr_cap_n - (int) $class->get_grok_monthly_count());
                                } else {
                                    $aosr_credits = 0;
                                }
                                $aosr_credit_txt = ($aosr_credits === -1) ? 'unlimited (whitelisted site)' : ($aosr_credits . ' remaining this month');
                                ?>
                                <div class="row" style="margin-top:30px;">
                                    <div class="col-md-12">
                                        <?php
                                        // === v9.9 Build 7: Refresh Grok Credits ($5, once/month) ===
                                        $dp_gc_cap        = (isset($class) && is_object($class) && is_callable(array($class, 'dp_get_my_cap'))) ? (int) $class->dp_get_my_cap('grok_credits_per_month') : 0;
                                        $dp_gc_unl        = (isset($class) && is_object($class) && is_callable(array($class, 'is_grok_unlimited_site'))) ? $class->is_grok_unlimited_site() : false;
                                        $dp_gc_used_reset = (int) get_option('dp_grok_credits_reset_' . date('Y_m'), 0);
                                        if ($dp_gc_cap !== 0 && !$dp_gc_unl) :
                                        ?>
                                        <div class="dp-grok-credits-refresh" style="margin:0 0 16px; padding:10px 12px; background:#f8f9fa; border:1px solid #ddd; border-radius:4px;">
                                            <button type="button" class="button dp-refresh-grok-credits"
                                                data-nonce="<?php echo esc_attr(wp_create_nonce('dynamic_post_nonce')); ?>"
                                                <?php disabled($dp_gc_used_reset >= 1); ?>>
                                                <?php echo ($dp_gc_used_reset >= 1) ? 'Grok credits refreshed this month' : 'Refresh Grok Credits ($5)'; ?>
                                            </button>
                                            <span class="dp-refresh-grok-status" style="margin-left:8px; color:#50575e;"></span>
                                            <p style="margin:4px 0 0; font-size:12px; color:#777;">Resets this month's shared Grok pool (AI writer + FAQ-Grok + AoS refresh). Once per calendar month; billed ~$5.</p>
                                        </div>
                                        <script>
                                        (function($){
                                            if (window.dpGrokCreditsBound) { return; }   // delegated handler binds once for all three buttons
                                            window.dpGrokCreditsBound = true;
                                            $(document).on('click', '.dp-refresh-grok-credits', function(){
                                                var $b = $(this);
                                                if ($b.prop('disabled')) { return; }
                                                var $st = $b.siblings('.dp-refresh-grok-status');
                                                if (!window.confirm('Refresh this month\u2019s Grok credits? This is a paid (~$5) action and can only be done once per month.')) { return; }
                                                $b.prop('disabled', true);
                                                $st.css('color', '#50575e').text('Refreshing\u2026');
                                                $.post(ajaxurl, { action: 'dp_refresh_grok_credits', nonce: $b.data('nonce') })
                                                 .done(function(r){
                                                     if (r && r.success){
                                                         $('.dp-refresh-grok-credits').prop('disabled', true).text('Grok credits refreshed this month');
                                                         $('.dp-refresh-grok-status').css('color', '#2e7d32').text((r.data && r.data.message) ? r.data.message : 'Refreshed.');
                                                     } else {
                                                         $b.prop('disabled', false);
                                                         $st.css('color', '#b32d2e').text((r && r.data) ? r.data : 'Refresh failed.');
                                                     }
                                                 })
                                                 .fail(function(x){
                                                     $b.prop('disabled', false);
                                                     $st.css('color', '#b32d2e').text('Request failed (HTTP ' + (x && x.status ? x.status : '?') + ').');
                                                 });
                                            });
                                        })(jQuery);
                                        </script>
                                        <?php endif; ?>
                                        <div id="dp_aosr_section" style="margin-top:20px; border:1px solid #d0d7de; border-radius:6px; background:#f8f9fa;">
                                            <div id="dp_aosr_panelHeader" style="padding:12px 16px; cursor:pointer; user-select:none; display:flex; align-items:center; justify-content:space-between;" onclick="dpAosrTogglePanel()">
                                                <span style="font-weight:600; color:#1e5a8a;">
                                                    <i class="fas fa-sync" style="color:#5cb85c; margin-right:8px;"></i>
                                                    AoS Content Refresh
                                                    <?php if ($aosr_premium) : ?>
                                                        <span style="display:inline-block;margin-left:6px;padding:1px 8px;font-size:11px;font-weight:600;color:#fff;background:#2271b1;border-radius:10px;vertical-align:middle;">PREMIUM</span>
                                                    <?php endif; ?>
                                                </span>
                                                <i id="dp_aosr_panelCaret" class="fas fa-chevron-down" style="color:#666; transition:transform 0.2s ease;"></i>
                                            </div>
                                            <div id="dp_aosr_panelBody" style="display:none; padding:0 16px 16px 16px; border-top:1px solid #d0d7de;">

                                                <?php if (!$aosr_premium) : ?>
                                                    <p style="margin:14px 0 6px 0; color:#50575e;">
                                                        AoS Refresh re-writes the intro paragraph of your lowest-performing Areas-of-Service pages to keep them fresh for search. It is available on the Premium and Enterprise plans.
                                                        <a href="<?php echo esc_url($aosr_upgrade_url); ?>" target="_blank" rel="noopener">Upgrade your subscription</a> to unlock it.
                                                    </p>
                                                <?php elseif ($aosr_in_grace) : ?>
                                                    <p style="margin:14px 0 6px 0; color:#8a6d3b; background:#fcf8e3; border:1px solid #faebcc; padding:8px 10px; border-radius:3px;">
                                                        Refresh paused while your Dynamic Post API key is being validated. Re-enter your API key in Common Settings to restore refresh access.
                                                    </p>
                                                <?php else : ?>
                                                    <p style="margin:14px 0 12px 0; color:#50575e;">
                                                        Re-writes the intro paragraph of your bottom 25% Areas-of-Service pages by 90-day views, targeting only pages at least 120 days old. The previous content is preserved as a WordPress revision, so any refresh can be rolled back.
                                                    </p>
                                                    <?php
                                                    $aosr_status = is_array($aosr_verdict) && isset($aosr_verdict['status']) ? $aosr_verdict['status'] : 'not_eligible';
                                                    $aosr_reason = is_array($aosr_verdict) && isset($aosr_verdict['reason']) ? $aosr_verdict['reason'] : '';
                                                    $aosr_pages  = (is_array($aosr_verdict) && isset($aosr_verdict['page_ids']) && is_array($aosr_verdict['page_ids'])) ? $aosr_verdict['page_ids'] : array();
                                                    if ($aosr_status !== 'refresh') :
                                                        // Non-actionable verdict: show the plain-language reason.
                                                        ?>
                                                        <div class="alert alert-info" style="margin:0;">
                                                            <?php echo esc_html($aosr_reason !== '' ? $aosr_reason : 'No refresh is recommended right now.'); ?>
                                                        </div>
                                                    <?php else :
                                                        // Actionable: list the bottom-25% target pages inline.
                                                        $aosr_count = count($aosr_pages);
                                                        ?>
                                                        <div style="margin:0 0 12px 0; padding:10px 15px; background:#fff; border:1px solid #ddd; border-radius:4px;">
                                                            This will refresh the intro on <strong><?php echo (int) $aosr_count; ?></strong> AoS page<?php echo $aosr_count === 1 ? '' : 's'; ?> &mdash; your bottom 25% by 90-day views.
                                                            Estimated cost: <strong><?php echo (int) $aosr_count; ?></strong> Grok credit<?php echo $aosr_count === 1 ? '' : 's'; ?>. You have <strong><?php echo esc_html($aosr_credit_txt); ?></strong>.
                                                        </div>
                                                        <table class="table table-striped" style="margin-bottom:12px;">
                                                            <thead style="background:#f5f5f5;">
                                                                <tr>
                                                                    <th style="width:70%;">Page Title</th>
                                                                    <th style="width:30%; text-align:right;">90-day views</th>
                                                                </tr>
                                                            </thead>
                                                            <tbody>
                                                                <?php foreach ($aosr_pages as $aosr_pid) :
                                                                    $aosr_views = (isset($class) && is_object($class) && is_callable(array($class, 'pvtracker_get_total_views')))
                                                                        ? (int) $class->pvtracker_get_total_views($aosr_pid)
                                                                        : 0;
                                                                    ?>
                                                                    <tr>
                                                                        <td>
                                                                            <a href="<?php echo esc_url(get_permalink($aosr_pid)); ?>" target="_blank" title="View on front-end">
                                                                                <?php echo esc_html(get_the_title($aosr_pid)); ?>
                                                                            </a>
                                                                        </td>
                                                                        <td style="text-align:right; font-variant-numeric:tabular-nums; font-weight:600;">
                                                                            <?php echo number_format($aosr_views); ?>
                                                                        </td>
                                                                    </tr>
                                                                <?php endforeach; ?>
                                                            </tbody>
                                                        </table>
                                                        <?php
                                                        // === R2-2b (May 2026): live commit button ===
                                                        // data-* attributes carry the values the commit JS needs,
                                                        // each escaped once via esc_attr. The nonce matches the
                                                        // dp_aosr_commit handler's check_ajax_referer('dp_aosr_nonce').
                                                        // data-unlimited drives the confirm-text wording (credits vs
                                                        // pages). The backend re-runs aosr_evaluate_refresh() on
                                                        // commit, so a stale count here can never force a refresh
                                                        // the guard would not allow.
                                                        $aosr_is_unlimited = ($aosr_credits === -1) ? '1' : '0';
                                                        ?>
                                                        <div id="dp_aosr_review_choice" style="margin:8px 0 12px;">
                                                            <label style="display:block; font-size:13px; margin-bottom:4px; font-weight:600;">After refresh, set these pages to:</label>
                                                            <label style="display:inline-block; margin-right:14px; font-size:13px;">
                                                                <input type="radio" name="dp_aosr_review" value="0" checked> Keep Published &mdash; refreshed intro goes live immediately
                                                            </label>
                                                            <label style="display:inline-block; font-size:13px;">
                                                                <input type="radio" name="dp_aosr_review" value="1"> Under Review (Draft) &mdash; <strong>unpublishes</strong> each page until you republish it
                                                            </label>
                                                        </div>
                                                        <div id="dp_aosr_batch_choice" style="margin:0 0 12px;">
                                                            <label style="display:block; font-size:13px; margin-bottom:4px; font-weight:600;">Pages per batch (smaller = safer on slow servers):</label>
                                                            <label style="display:inline-block; margin-right:14px; font-size:13px;"><input type="radio" name="dp_aosr_batch" value="2"> 2</label>
                                                            <label style="display:inline-block; margin-right:14px; font-size:13px;"><input type="radio" name="dp_aosr_batch" value="3" checked> 3</label>
                                                            <label style="display:inline-block; font-size:13px;"><input type="radio" name="dp_aosr_batch" value="4"> 4</label>
                                                        </div>
                                                        <button type="button" class="button button-primary" id="dp_aosr_refresh_btn"
                                                            data-nonce="<?php echo esc_attr(wp_create_nonce('dp_aosr_nonce')); ?>"
                                                            data-count="<?php echo esc_attr($aosr_count); ?>"
                                                            data-unlimited="<?php echo esc_attr($aosr_is_unlimited); ?>">
                                                            Refresh Now
                                                        </button>
                                                        <span id="dp_aosr_commit_status" style="margin-left:10px; color:#50575e;"></span>
                                                        <div id="dp_aosr_commit_results" style="display:none; margin-top:12px;"></div>
                                                    <?php endif; ?>
                                                <?php endif; ?>

                                            </div><!-- #dp_aosr_panelBody -->
                                        </div><!-- collapsible card -->
                                    </div>
                                </div>
                                <script>
                                // === R2-2a (May 2026): AoS Content Refresh panel toggle ===
                                // Own caret/body, default-closed, independent of other toggles.
                                function dpAosrTogglePanel() {
                                    var body = document.getElementById('dp_aosr_panelBody');
                                    var caret = document.getElementById('dp_aosr_panelCaret');
                                    if (!body || !caret) { return; }
                                    if (body.style.display === 'none' || body.style.display === '') {
                                        body.style.display = 'block';
                                        caret.style.transform = 'rotate(180deg)';
                                    } else {
                                        body.style.display = 'none';
                                        caret.style.transform = 'rotate(0deg)';
                                    }
                                }

                                // === R2-2b (May 2026): two-click confirm + commit ===
                                // First click arms the button ("Click again to confirm…").
                                // Second click within 8s fires dp_aosr_commit. If the confirm
                                // window lapses, the button reverts to "Refresh Now" so a stray
                                // later click cannot spend credits. The backend re-validates the
                                // verdict on commit, so this is a UX guard, not the security gate.
                                (function($){
                                    var $btn = $('#dp_aosr_refresh_btn');
                                    if (!$btn.length) { return; }   // only present in the 'refresh' state
                                    var $status  = $('#dp_aosr_commit_status');
                                    var $results = $('#dp_aosr_commit_results');
                                    var NONCE      = $btn.data('nonce');
                                    var COUNT      = parseInt($btn.data('count'), 10) || 0;
                                    var UNLIMITED  = String($btn.data('unlimited')) === '1';
                                    var armed = false;
                                    var armTimer = null;

                                    // === AOSR CHUNKING (Increment B): one "run" is many AJAX batches.
                                    // We accumulate results here and drive the loop client-side until
                                    // the server reports done === true. Each batch is a short request,
                                    // so the run can never hit the proxy timeout that caused the 504.
                                    var acc = null;

                                    function disarm(){
                                        armed = false;
                                        if (armTimer){ clearTimeout(armTimer); armTimer = null; }
                                        $btn.text('Refresh Now').removeClass('button-hero');
                                    }
                                    function confirmLabel(){
                                        return UNLIMITED
                                            ? ('Click again to confirm \u2014 refreshes ' + COUNT + ' page' + (COUNT === 1 ? '' : 's'))
                                            : ('Click again to confirm \u2014 spends ' + COUNT + ' credit' + (COUNT === 1 ? '' : 's'));
                                    }
                                    function renderList(headline){
                                        $results.empty();
                                        $results.append($('<p>').css({margin:'0 0 8px', fontWeight:'600'}).text(headline));
                                        if (acc.stopped) {
                                            $results.append($('<p>').css({margin:'0 0 8px', color:'#b32d2e'})
                                                .text('Stopped early \u2014 out of Grok credits this month. Refresh your credits and run again to continue.'));
                                        }
                                        if (acc.review) {
                                            $results.append($('<p>').css({margin:'0 0 8px', color:'#b26a00'})
                                                .text('Refreshed pages were set to Draft (Under Review) and are not public until you republish them.'));
                                        }
                                        var $ul = $('<ul>').css({margin:'0', paddingLeft:'18px'});
                                        for (var i = 0; i < acc.pages.length; i++){
                                            var line = (acc.pages[i].title || ('#' + acc.pages[i].id)) + ' \u2014 ' + (acc.pages[i].status || '');
                                            if (acc.pages[i].error){ line += ' (' + acc.pages[i].error + ')'; }
                                            $ul.append($('<li>').text(line));
                                        }
                                        $results.append($ul).show();
                                    }
                                    function renderFinal(){
                                        renderList('Done: ' + acc.refreshed + ' refreshed, ' + acc.skipped + ' skipped, ' + acc.failed + ' failed, of ' + acc.total + ' total.');
                                        $status.css('color', '#2e7d32').text('Finished \u2014 ' + acc.refreshed + ' page(s) refreshed.');
                                        var $rl = $('<button type="button" class="button" style="margin-top:10px;">Reload list</button>');
                                        $rl.on('click', function(){ window.location.reload(); });
                                        $results.append($rl);
                                        $btn.hide();
                                    }
                                    function onBatchError(msg, batchSize, reviewMode){
                                        renderList(msg + ' \u2014 ' + acc.refreshed + ' refreshed of ' + acc.total + ' so far.');
                                        $status.css('color', '#b32d2e').text(msg);
                                        var $resume = $('<button type="button" class="button button-primary" style="margin-top:10px;">Resume</button>');
                                        $resume.on('click', function(){
                                            $resume.prop('disabled', true);
                                            $status.css('color', '#50575e').text('Resuming\u2026');
                                            runBatch(acc.processed, acc.runToken, batchSize, reviewMode);
                                        });
                                        $results.append($resume).show();
                                        $btn.prop('disabled', false);
                                    }
                                    function runBatch(offset, runToken, batchSize, reviewMode){
                                        $.ajax({
                                            url: ajaxurl, method: 'POST', dataType: 'json', timeout: 90000,
                                            data: {
                                                action: 'dp_aosr_commit', nonce: NONCE,
                                                review_mode: reviewMode, batch_size: batchSize,
                                                offset: offset, run_token: runToken || ''
                                            }
                                        })
                                        .done(function(r){
                                            if (!r || !r.success){
                                                var m = (r && r.data && r.data.message) ? r.data.message : 'Refresh failed.';
                                                onBatchError(m, batchSize, reviewMode);
                                                return;
                                            }
                                            var d = r.data || {};
                                            acc.refreshed += parseInt(d.refreshed, 10) || 0;
                                            acc.failed    += parseInt(d.failed, 10) || 0;
                                            acc.total      = parseInt(d.total, 10) || acc.total;
                                            acc.runToken   = d.run_token || acc.runToken;
                                            var rp = d.pages || [];
                                            for (var i = 0; i < rp.length; i++){
                                                acc.pages.push(rp[i]);
                                                if (String(rp[i].status || '').indexOf('skip') === 0){ acc.skipped++; }
                                            }
                                            acc.processed = parseInt(d.processed_through, 10);
                                            if (isNaN(acc.processed)){ acc.processed = offset + rp.length; }
                                            if (d.stopped_out_of_credits){ acc.stopped = true; }
                                            if (parseInt(d.review_mode, 10) === 1){ acc.review = true; }
                                            $status.css('color', '#50575e').text('Working\u2026 ' + acc.processed + ' of ' + acc.total + ' processed (' + acc.refreshed + ' refreshed, ' + acc.skipped + ' skipped).');
                                            if (d.done){ renderFinal(); }
                                            else { runBatch(acc.processed, acc.runToken, batchSize, reviewMode); }
                                        })
                                        .fail(function(x){
                                            onBatchError('Refresh request failed (HTTP ' + (x && x.status ? x.status : '?') + ').', batchSize, reviewMode);
                                        });
                                    }

                                    $btn.on('click', function(e){
                                        if (e && e.preventDefault){ e.preventDefault(); }
                                        if ($btn.prop('disabled')) { return; }
                                        if (!armed) {
                                            armed = true;
                                            $btn.text(confirmLabel());
                                            $status.text('');
                                            armTimer = setTimeout(disarm, 8000);   // 8s confirm window
                                            return;
                                        }
                                        // Second click: start the batched run.
                                        if (armTimer){ clearTimeout(armTimer); armTimer = null; }
                                        armed = false;
                                        $btn.prop('disabled', true).text('Refreshing\u2026');
                                        $status.text('');
                                        $results.hide().empty();

                                        var batchSize = parseInt($('input[name="dp_aosr_batch"]:checked').val(), 10) || 3;
                                        if (batchSize < 2){ batchSize = 2; }
                                        if (batchSize > 4){ batchSize = 4; }
                                        var reviewMode = ($('input[name="dp_aosr_review"]:checked').val() === '1' ? '1' : '0');

                                        acc = { refreshed:0, failed:0, skipped:0, total: COUNT, processed:0, pages:[], stopped:false, review:false, runToken:'' };
                                        runBatch(0, '', batchSize, reviewMode);
                                    });
                                })(jQuery);
                                </script>
                                <!-- === END R2-2a === -->

                                <?php
                                // === PVTRACKER-3 (May 2026): AoS Page-View Summary Table ===
                                // Renders a sortable table of all AoS leaf pages with their
                                // 90-day total view counts. Provides admin visibility into
                                // which pages are performing vs underperforming — useful as
                                // standalone analytics and as the preview UI for AoS Refresh
                                // bottom-quartile targeting in v9.3.
                                //
                                // Performance: queries only AoS leaves (filtered by
                                // _dp_aos_generated postmeta). One get_posts + N postmeta reads.
                                // On sites with 100s of AoS pages this stays under 1 second.
                                //
                                // Available on all tiers (mirrors PVTRACKER-1's design choice).
                                // Lets Free customers see the value of view tracking even
                                // before they upgrade to AoS Refresh in v9.3.
                                $pvt_aos_pages = get_posts(array(
                                    'post_type'      => 'page',
                                    'post_status'    => array('publish', 'draft', 'pending'),
                                    'posts_per_page' => -1,
                                    'fields'         => 'ids',
                                    'meta_query'     => array(
                                        array(
                                            'key'     => '_dp_aos_generated',
                                            'value'   => '1',
                                            'compare' => '=',
                                        ),
                                    ),
                                    'no_found_rows' => true,
                                ));
                                $pvt_rows = array();
                                $pvt_total_views = 0;
                                foreach ($pvt_aos_pages as $pvt_pid) {
                                    $pvt_views = $class->pvtracker_get_total_views($pvt_pid);
                                    $pvt_total_views += $pvt_views;
                                    $pvt_rows[] = array(
                                        'id'     => $pvt_pid,
                                        'title'  => get_the_title($pvt_pid),
                                        'url'    => get_permalink($pvt_pid),
                                        'edit'   => get_edit_post_link($pvt_pid),
                                        'views'  => $pvt_views,
                                        'status' => get_post_status($pvt_pid),
                                    );
                                }
                                // Sort descending by views — most-viewed first.
                                usort($pvt_rows, function($a, $b) {
                                    return $b['views'] - $a['views'];
                                });
                                $pvt_count = count($pvt_rows);
                                ?>
                                <!-- === R2-1 (May 2026): PVTRACKER summary made independently retractable ===
                                     Default-closed collapsible with its OWN toggle
                                     (dpPvtToggleSummary) and caret, mirroring the SEO-scoring
                                     chart pattern in this tab. Purely a visual wrapper — the
                                     query, rows, counts, and labels are unchanged. The "90 days"
                                     wording stays because that is the real PVTRACKER retention
                                     window (the view data genuinely only spans 90 days). -->
                                <div class="row" style="margin-top:30px;">
                                    <div class="col-md-12">
                                        <div style="border:1px solid #d0d7de; border-radius:6px; background:#f8f9fa;">
                                            <div id="dp_pvt_summaryHeader" style="padding:12px 16px; cursor:pointer; user-select:none; display:flex; align-items:center; justify-content:space-between;" onclick="dpPvtToggleSummary()">
                                                <span style="font-weight:600; color:#1e5a8a;">
                                                    <i class="fas fa-chart-bar" style="color:#5cb85c; margin-right:8px;"></i>
                                                    AoS Page-View Summary (Last 90 Days)
                                                </span>
                                                <i id="dp_pvt_summaryCaret" class="fas fa-chevron-down" style="color:#666; transition:transform 0.2s ease;"></i>
                                            </div>
                                            <div id="dp_pvt_summaryBody" style="display:none; padding:0 16px 16px 16px; border-top:1px solid #d0d7de;">
                                        <p class="text-muted" style="margin:14px 0 15px 0;">
                                            Server-side view counts for all your AoS pages. Logged-in editors and known bot user-agents are excluded.
                                            Pages cached by WP Rocket/W3 Total Cache/LiteSpeed Cache won't show views from cached visits — counts represent direct PHP-served traffic only.
                                            Use this data to spot under-performing pages before AoS Refresh (coming v9.3) automates refresh targeting.
                                        </p>
                                        <?php if ($pvt_count === 0): ?>
                                            <div class="alert alert-info" style="margin-bottom:0;">
                                                <strong>No AoS pages found yet.</strong>
                                                Once you generate AoS pages from the table above, they'll appear here with view counts after their first visits.
                                            </div>
                                        <?php else: ?>
                                            <div style="margin-bottom:10px; padding:10px 15px; background:#f5f5f5; border-radius:4px; display:inline-block;">
                                                <strong><?php echo (int) $pvt_count; ?></strong> AoS page<?php echo $pvt_count === 1 ? '' : 's'; ?>
                                                &nbsp;|&nbsp;
                                                <strong><?php echo number_format($pvt_total_views); ?></strong> total view<?php echo $pvt_total_views === 1 ? '' : 's'; ?> in last 90 days
                                            </div>
                                            <table class="table table-striped table-hover" style="margin-bottom:0;">
                                                <thead style="background:#f5f5f5;">
                                                    <tr>
                                                        <th style="width:50%;">Page Title</th>
                                                        <th style="width:15%; text-align:right;">Views (90d)</th>
                                                        <th style="width:15%; text-align:center;">Status</th>
                                                        <th style="width:20%; text-align:right;">Actions</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($pvt_rows as $pvt_row): ?>
                                                        <?php
                                                        // Color-code views: green for top, yellow for middle, gray for zero
                                                        if ($pvt_row['views'] === 0) {
                                                            $pvt_view_color = '#999';
                                                        } elseif ($pvt_row['views'] >= 50) {
                                                            $pvt_view_color = '#5cb85c';
                                                        } else {
                                                            $pvt_view_color = '#f0ad4e';
                                                        }
                                                        $pvt_status_label = ucfirst($pvt_row['status']);
                                                        $pvt_status_color = ($pvt_row['status'] === 'publish') ? '#5cb85c' : '#999';
                                                        ?>
                                                        <tr>
                                                            <td>
                                                                <a href="<?php echo esc_url($pvt_row['url']); ?>" target="_blank" title="View on front-end">
                                                                    <?php echo esc_html($pvt_row['title']); ?>
                                                                </a>
                                                            </td>
                                                            <td style="text-align:right; font-variant-numeric:tabular-nums; font-weight:600; color:<?php echo esc_attr($pvt_view_color); ?>;">
                                                                <?php echo number_format($pvt_row['views']); ?>
                                                            </td>
                                                            <td style="text-align:center;">
                                                                <span style="color:<?php echo esc_attr($pvt_status_color); ?>; font-size:12px;">
                                                                    <?php echo esc_html($pvt_status_label); ?>
                                                                </span>
                                                            </td>
                                                            <td style="text-align:right;">
                                                                <a href="<?php echo esc_url($pvt_row['edit']); ?>" class="button button-small">Edit</a>
                                                            </td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        <?php endif; ?>
                                            </div><!-- #dp_pvt_summaryBody -->
                                        </div><!-- collapsible card -->
                                    </div>
                                </div>
                                <script>
                                // === R2-1 (May 2026): PVTRACKER summary toggle (own caret/body) ===
                                function dpPvtToggleSummary() {
                                    var body = document.getElementById('dp_pvt_summaryBody');
                                    var caret = document.getElementById('dp_pvt_summaryCaret');
                                    if (!body || !caret) { return; }
                                    if (body.style.display === 'none' || body.style.display === '') {
                                        body.style.display = 'block';
                                        caret.style.transform = 'rotate(180deg)';
                                    } else {
                                        body.style.display = 'none';
                                        caret.style.transform = 'rotate(0deg)';
                                    }
                                }
                                </script>
                            </div>
                            <div class="tab-pane fade" id="white-papers">
                                <div class="col-md-12">
                                    <div class="panel panel-primary" style="margin-top:15px;">
                                        <div class="panel-heading"><h3 class="panel-title" style="margin:0;">White Papers</h3></div>
                                        <div class="panel-body">
                                            <?php
                                            $dp_wp_tab_avail = (is_object($class) && is_callable(array($class, 'dp_wp_available')) && $class->dp_wp_available());
                                            $dp_wp_tab_ent   = (is_object($class) && is_callable(array($class, 'dp_get_my_tier')) && $class->dp_get_my_tier() === 'enterprise');
                                            ?>
                                            <?php if ($dp_wp_tab_avail) : ?>
                                                                <!-- === WHITE PAPERS — TRUST-MARK TOGGLES (v10.2): admin chooses which trust marks apply to white papers (native + adopted). Saved via AJAX (same safety model as the Grok tab); never touches the Blog Settings option group. === -->
                                                                <div class="panel panel-default" id="dp_wp_flags_panel" style="margin-top:6px; margin-bottom:14px; border-color:#5bc0de;">
                                                                    <div class="panel-heading" style="background:#d9edf7; color:#31708f;">
                                                                        <strong><i class="fas fa-shield-alt" style="font-family:'Font Awesome 6 Free' !important; font-weight:900 !important;"></i> Trust marks for white papers</strong>
                                                                    </div>
                                                                    <div class="panel-body">
                                                                        <p style="margin-top:0;">Choose which trust marks are available on your white papers &mdash; both the ones you create under the White Papers menu and any you adopt above. These switches affect white papers only; your regular Posts are unaffected.</p>
                                                                        <div style="margin-bottom:12px;">
                                                                            <label class="custom-control custom-checkbox" style="font-weight:normal;">
                                                                                <input type="checkbox" id="dp_wp_reviewed_enabled" class="custom-control-input" value="1" <?php checked(1, (int) get_option('dp_wp_reviewed_enabled', 1)); ?>>
                                                                                <span class="custom-control-indicator"></span>
                                                                                <strong>Turn on &ldquo;Reviewed &amp; Approved&rdquo;</strong> &mdash; lets an editor mark a white paper as reviewed, which shows the Reviewed &amp; Approved emblem on the page. <em>On by default.</em>
                                                                            </label>
                                                                        </div>
                                                                        <div style="margin-bottom:12px;">
                                                                            <label class="custom-control custom-checkbox" style="font-weight:normal;">
                                                                                <input type="checkbox" id="dp_wp_compliance_enabled" class="custom-control-input" value="1" <?php checked(1, (int) get_option('dp_wp_compliance_enabled', 0)); ?>>
                                                                                <span class="custom-control-indicator"></span>
                                                                                <strong>Turn on Compliance mode</strong> &mdash; adds the Compliance review box and shield to white papers, for firms that attest content against FINRA / SEC / AICPA standards. <em>Off by default.</em>
                                                                            </label>
                                                                        </div>
                                                                        <button type="button" id="dp_wp_flags_save_btn" class="button button-primary">Save trust-mark settings</button>
                                                                        <span id="dp_wp_flags_status" style="margin-left:10px; color:#666;"></span>
                                                                        <p class="description" style="margin-top:10px;">Compliance mode also requires the Enterprise / Compliance capability. Turning a switch off does not delete anything already marked &mdash; it simply hides that box from the white-paper editor.</p>
                                                                    </div>
                                                                </div>
                                                                <script>
                                                                (function($){
                                                                    $(function(){
                                                                        $('#dp_wp_flags_save_btn').on('click', function(){
                                                                            var $btn = $(this), $status = $('#dp_wp_flags_status');
                                                                            $btn.prop('disabled', true);
                                                                            $status.css('color','#666').text('Saving\u2026');
                                                                            $.post(ajaxurl, {
                                                                                action: 'dp_wp_flags_save',
                                                                                nonce: '<?php echo esc_js(wp_create_nonce("dynamic_post_nonce")); ?>',
                                                                                dp_wp_reviewed_enabled:   $('#dp_wp_reviewed_enabled').is(':checked') ? '1' : '0',
                                                                                dp_wp_compliance_enabled: $('#dp_wp_compliance_enabled').is(':checked') ? '1' : '0'
                                                                            }).done(function(resp){
                                                                                if (resp && resp.success) {
                                                                                    $status.css('color','#3c763d').text('Saved.');
                                                                                } else {
                                                                                    $status.css('color','#b71c1c').text((resp && resp.data) ? resp.data : 'Save failed.');
                                                                                }
                                                                            }).fail(function(){
                                                                                $status.css('color','#b71c1c').text('Save failed (network).');
                                                                            }).always(function(){
                                                                                $btn.prop('disabled', false);
                                                                            });
                                                                        });
                                                                    });
                                                                })(jQuery);
                                                                </script>
                                                                <!-- === WHITE PAPERS — ADOPT (v10.2) Increment 2: READ-ONLY scan panel === -->
                                                                <div class="panel panel-default" id="dp_wp_adopt_panel" style="margin-top:6px; margin-bottom:6px; border-color:#5bc0de;">
                                                                    <div class="panel-heading" style="background:#d9edf7; color:#31708f;">
                                                                        <strong><i class="fas fa-search" style="font-family:'Font Awesome 6 Free' !important; font-weight:900 !important;"></i> Adopt existing white papers &mdash; Step 1: Scan (read-only)</strong>
                                                                    </div>
                                                                    <div class="panel-body">
                                                                        <p style="margin-top:0;">Already have white papers on this site as a different content type (their own post type, or regular pages/posts)? Pick that content type and click <strong>Scan</strong>. Scanning only <em>reads</em> and lists the items &mdash; it writes nothing and changes nothing. Items already managed by the plugin (Dynamic Post / Dynamic Content articles, Grok articles, Areas of Service, News &amp; Tools, Peer Reviews, and RSS posts) are never listed.</p>
                                                                        <p><strong>What adopting does:</strong> it tags the items you select so Dynamic Post manages them as white papers. The upside: each one gains the <strong>Reviewed &amp; Approved</strong> trust emblem and, when you attest it, the <strong>Compliance Attested</strong> seal &mdash; which is captured in the one-click <strong>Save&nbsp;as&nbsp;PDF</strong> just like a created white paper. They also gain white-paper (Article) structured data that can earn you richer search listings, and can be placed anywhere on the site with the <code>[dp_white_paper]</code> and <code>[dp_white_papers]</code> shortcodes. To place the seal itself on a specific spot &mdash; needed mainly when the item is built with a page builder such as Elementor &mdash; use the <code>[dp_white_paper_seal]</code> shortcode (see the <em>How to use shortcode</em> tab). Adopting is <strong>non-destructive and reversible</strong>: the original page or post is never moved, retitled, re-published, given a new address, or deleted &mdash; it keeps its current content and URL and simply gains the white-paper layer, and adopted items are protected from the monthly Dynamic Content cleanup. You can un-adopt at any time.</p>
                                                                        <p style="color:#8a6d3b;"><strong>Two things to keep in mind:</strong> adopting is a tag, not a move &mdash; the item stays in its current location with its current web address (it does not move into the White Papers menu). And adopt only <em>genuine</em> white papers: adopting an ordinary blog post would badge it and mark it up as a white paper, which you usually don&rsquo;t want.</p>
                                                                        <div style="margin-bottom:10px;">
                                                                            <label for="dp_wp_adopt_source_type" style="font-weight:600; margin-right:8px;">Content type:</label>
                                                                            <select id="dp_wp_adopt_source_type" style="min-width:220px;">
                                                                                <?php
                                                                                $dp_wp_types = get_post_types(array('public' => true), 'objects');
                                                                                if (is_array($dp_wp_types)) {
                                                                                    foreach ($dp_wp_types as $dp_wp_pt) {
                                                                                        if (!is_object($dp_wp_pt)) { continue; }
                                                                                        if (in_array($dp_wp_pt->name, array('dp_white_paper', 'attachment', 'dp_peer_review'), true)) { continue; }
                                                                                        $dp_wp_lbl = isset($dp_wp_pt->labels->name) ? $dp_wp_pt->labels->name : $dp_wp_pt->name;
                                                                                        echo '<option value="' . esc_attr($dp_wp_pt->name) . '">' . esc_html($dp_wp_lbl) . ' (' . esc_html($dp_wp_pt->name) . ')</option>';
                                                                                    }
                                                                                }
                                                                                ?>
                                                                            </select>
                                                                            <button type="button" id="dp_wp_adopt_scan_btn" class="button button-primary" style="margin-left:8px;">
                                                                                <i class="fas fa-search" style="font-family:'Font Awesome 6 Free' !important; font-weight:900 !important;"></i> Scan
                                                                            </button>
                                                                            <span id="dp_wp_adopt_scan_status" style="margin-left:10px; color:#666;"></span>
                                                                        </div>
                                                                        <div id="dp_wp_adopt_scan_results" style="margin-top:10px;"></div>
                                                                        <div id="dp_wp_adopt_actions" style="display:none; margin-top:12px; padding-top:12px; border-top:1px solid #ddd;">
                                                                            <button type="button" id="dp_wp_adopt_commit_btn" class="button button-primary" style="background:#5cb85c; border-color:#4cae4c;"><i class="fas fa-check" style="font-family:'Font Awesome 6 Free' !important; font-weight:900 !important;"></i> Adopt selected</button>
                                                                            <button type="button" id="dp_wp_adopt_remove_btn" class="button" style="margin-left:6px;">Un-adopt selected</button>
                                                                            <span id="dp_wp_adopt_action_status" style="margin-left:10px; color:#666;"></span>
                                                                            <p style="margin-top:8px; color:#8a6d3b;"><small><strong>What this does:</strong> tags the selected items so Dynamic Post manages them as white papers. It does NOT move, edit, publish, or delete anything, and adopted items are never touched by the Dynamic Content cleanup. You can un-adopt at any time.</small></p>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                                                                                                <script>
                                                                (function($){
                                                                    $(function(){
                                                                        function dpWpPicked() {
                                                                            var ids = [];
                                                                            $('.dp-wp-pick:checked').each(function(){ ids.push($(this).val()); });
                                                                            return ids;
                                                                        }
                                                                        $('#dp_wp_adopt_scan_results').on('change', '#dp_wp_pick_all', function(){
                                                                            $('.dp-wp-pick').prop('checked', $(this).is(':checked'));
                                                                        });
                                                                        $('#dp_wp_adopt_scan_btn').on('click', function(){
                                                                            var ptype = ($('#dp_wp_adopt_source_type').val() || '').trim();
                                                                            var $status = $('#dp_wp_adopt_scan_status');
                                                                            var $out = $('#dp_wp_adopt_scan_results');
                                                                            if (!ptype) { $status.css('color','#b71c1c').text('Choose a content type first.'); return; }
                                                                            $status.css('color','#666').text('Scanning\u2026');
                                                                            $out.html('');
                                                                            $('#dp_wp_adopt_actions').hide();
                                                                            $.post(ajaxurl, {
                                                                                action: 'dp_wp_adopt_scan',
                                                                                nonce: '<?php echo esc_js(wp_create_nonce("dynamic_post_nonce")); ?>',
                                                                                source_type: ptype
                                                                            }).done(function(resp){
                                                                                if (!resp || !resp.success) {
                                                                                    $status.css('color','#b71c1c').text((resp && resp.data) ? resp.data : 'Scan failed.');
                                                                                    return;
                                                                                }
                                                                                var d = resp.data;
                                                                                var msg = 'Found ' + d.count + ' item(s) in ' + d.label + '.';
                                                                                if (d.skipped > 0) { msg += ' (' + d.skipped + ' plugin-managed item(s) skipped.)'; }
                                                                                if (d.capped) { msg += ' Showing the first ' + d.cap + '.'; }
                                                                                $status.css('color','#3c763d').text(msg);
                                                                                var html = '';
                                                                                if (d.count === 0) {
                                                                                    html = '<div class="alert alert-warning">No adoptable items found in this content type.</div>';
                                                                                } else {
                                                                                    html = '<table class="table table-striped"><thead><tr><th style="width:34px;"><input type="checkbox" id="dp_wp_pick_all" style="display:inline-block !important;"></th><th>Title</th><th>URL</th><th>Status</th><th>White paper?</th></tr></thead><tbody>';
                                                                                    $.each(d.items, function(i, p){
                                                                                        html += '<tr>';
                                                                                        html += '<td><input type="checkbox" class="dp-wp-pick" value="' + p.id + '" style="display:inline-block !important;"></td>';
                                                                                        html += '<td>' + $('<div>').text(p.title).html() + '</td>';
                                                                                        html += '<td><a href="' + p.url + '" target="_blank">' + p.url + '</a></td>';
                                                                                        html += '<td>' + p.status + '</td>';
                                                                                        html += '<td>' + (p.adopted ? '<span style="color:#3c763d;">Adopted</span>' : 'No') + '</td>';
                                                                                        html += '</tr>';
                                                                                    });
                                                                                    html += '</tbody></table>';
                                                                                    html += '<p style="color:#666;"><em>Select items, then use the buttons below. Adopting tags an item as a white paper; it does not move, edit, publish, or delete anything.</em></p>';
                                                                                }
                                                                                $out.html(html);
                                                                                if (d.count > 0) { $('#dp_wp_adopt_actions').show(); } else { $('#dp_wp_adopt_actions').hide(); }
                                                                                $('#dp_wp_adopt_action_status').text('');
                                                                            }).fail(function(){
                                                                                $status.css('color','#b71c1c').text('Request failed (network or server error).');
                                                                            });
                                                                        });
                                                                        $('#dp_wp_adopt_commit_btn').on('click', function(){
                                                                            var ids = dpWpPicked();
                                                                            var $s = $('#dp_wp_adopt_action_status');
                                                                            if (!ids.length) { $s.css('color','#b71c1c').text('Select at least one item first.'); return; }
                                                                            if (!window.confirm('Adopt ' + ids.length + ' selected item(s) as white papers?\n\nThis tags them so Dynamic Post manages them. It does NOT move, edit, publish, or delete anything, and you can un-adopt later.')) { return; }
                                                                            $s.css('color','#666').text('Adopting\u2026');
                                                                            $.post(ajaxurl, { action: 'dp_wp_adopt_commit', nonce: '<?php echo esc_js(wp_create_nonce("dynamic_post_nonce")); ?>', ids: ids })
                                                                             .done(function(resp){
                                                                                if (!resp || !resp.success) { $s.css('color','#b71c1c').text((resp && resp.data) ? resp.data : 'Adopt failed.'); return; }
                                                                                var d = resp.data;
                                                                                $s.css('color','#3c763d').text('Done. ' + d.adopted + ' newly adopted, ' + d.already + ' already, ' + d.skipped + ' skipped. Re-scanning\u2026');
                                                                                $('#dp_wp_adopt_scan_btn').trigger('click');
                                                                             }).fail(function(){ $s.css('color','#b71c1c').text('Request failed (network or server error).'); });
                                                                        });
                                                                        $('#dp_wp_adopt_remove_btn').on('click', function(){
                                                                            var ids = dpWpPicked();
                                                                            var $s = $('#dp_wp_adopt_action_status');
                                                                            if (!ids.length) { $s.css('color','#b71c1c').text('Select at least one item first.'); return; }
                                                                            if (!window.confirm('Un-adopt ' + ids.length + ' selected item(s)?\n\nThis only removes the white-paper tag. The page/post itself is not changed or deleted.')) { return; }
                                                                            $s.css('color','#666').text('Un-adopting\u2026');
                                                                            $.post(ajaxurl, { action: 'dp_wp_adopt_remove', nonce: '<?php echo esc_js(wp_create_nonce("dynamic_post_nonce")); ?>', ids: ids })
                                                                             .done(function(resp){
                                                                                if (!resp || !resp.success) { $s.css('color','#b71c1c').text((resp && resp.data) ? resp.data : 'Un-adopt failed.'); return; }
                                                                                var d = resp.data;
                                                                                $s.css('color','#3c763d').text('Done. ' + d.removed + ' un-adopted. Re-scanning\u2026');
                                                                                $('#dp_wp_adopt_scan_btn').trigger('click');
                                                                             }).fail(function(){ $s.css('color','#b71c1c').text('Request failed (network or server error).'); });
                                                                        });
                                                                    });
                                                                })(jQuery);
                                                                </script>
                                                                
                                            <?php elseif ($dp_wp_tab_ent) : ?>
                                            <div class="alert alert-info">White Papers is turned off. Enable it on the <strong>Blog Settings</strong> tab to manage white papers here.</div>
                                            <?php else : ?>
                                            <div class="alert alert-warning">
                                                <strong>White Papers is an Enterprise feature.</strong> Adopt your existing white papers (and, soon, bulk-import PDF white papers) here.<br>
                                                <a href="https://shop.service2client.com/subscribe-now/all/dynamic-content/wordpress-content-seo-plugin-m.html" class="button button-warning" target="_blank" style="margin-top:10px; color:#fff !important;">Upgrade to Enterprise to use White Papers &rarr;</a>
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                           <div class="tab-pane fade" id="how-to-use-shortcode">
                                <div class="col-md-12">
                                    <!-- === Three-tab docs refresh (May 2026, v8.9) === -->
                                    <h4>Shortcodes</h4>
                                   <p>Nine shortcodes available. Paste any of them in a page or post. The first three display imported articles inline and pull from WordPress posts already imported by the plugin — they do not call the API at render time. The fourth, <kbd>[dc_faq]</kbd>, builds an FAQ section from your own questions and answers. The next three, <kbd>[dp_white_paper]</kbd>, <kbd>[dp_white_papers]</kbd>, and <kbd>[dp_white_paper_seal]</kbd>, place white papers and their trust seals (see the White Papers section below). The last two, <kbd>[dp_peer_review]</kbd> and <kbd>[dp_peer_reviews]</kbd>, display official peer endorsements from other firms (Premium and above &mdash; see the Peer Review section below).</p>

                                    <h4>1. Current Month — <kbd>[dynamic-post]</kbd></h4>
                                    <p>Show this month's articles in one category:</p>
                                    <p><kbd>[dynamic-post cat="tax"]</kbd> &nbsp;or&nbsp; <kbd>[dynamic-post cat="Tax and Financial News"]</kbd></p>
                                    <p><strong>cat</strong> accepts either the short alias or the full display name.</p>

                                    <h4>2. Archive (Specific Month + Year) — <kbd>[dynamic-posts]</kbd></h4>
                                    <p>Note the plural form. Show articles from a chosen month:</p>
                                    <p><kbd>[dynamic-posts cat="tax" month="jan" year="2024"]</kbd></p>
                                    <p><strong>month</strong> accepts a 3-letter abbreviation (<kbd>jan</kbd>, <kbd>feb</kbd>, …) or a number 1-12. Asking for a month before your subscription start date displays "change the month and year" instead of empty output.</p>

                                    <h4>3. Video Listing — <kbd>[dynamic-post_videos]</kbd></h4>
                                    <p>Show every article in a category that contains an embedded Vimeo video, including clickable title, date, and the embedded player:</p>
                                    <p><kbd>[dynamic-post_videos cat="tax" limit="20"]</kbd></p>
                                    <p><strong>limit</strong> defaults to 20 if omitted.</p>

                                    <h4>4. FAQ Builder — <kbd>[dc_faq]</kbd></h4>
                                    <p>Turn a list of questions and answers into an accessible expand/collapse FAQ <em>and</em> matching FAQ structured data (FAQPage schema) that can earn expandable FAQ results in Google. Wrap your pairs in the shortcode — one <strong>Q:</strong> line followed by one <strong>A:</strong> line per question (answers may span multiple lines):</p>
                                    <p style="white-space:pre-line; background:#f5f5f5; padding:10px; border-radius:4px;"><kbd>[dc_faq]
                                        Q: How much does tax preparation cost?
                                        A: It depends on your situation — contact us for a quote.
                                        Q: Do you offer virtual appointments?
                                        A: Yes, we meet clients by video or in person.
                                        [/dc_faq]</kbd></p>
                                    <p>Works on any page or post — it uses your own content, not the article API. If the JSON-LD toggle in Blog Settings is off, the FAQ still displays but the schema is not emitted.</p>
                                    <p><strong>Manual vs. automatic:</strong> writing <kbd>[dc_faq]</kbd> by hand like this is unlimited on every plan. If you'd rather have the plugin build an FAQ <em>for</em> you from an existing article's sections, use <strong>FAQ Magic</strong> on the <em>DP Health | FAQ Magic</em> tab — that one-click automation is tiered by plan (Free 1, Starter 5, Pro 10, Premium 20, Enterprise unlimited).</p>

                                    <hr>
                                    <h4>White Papers &mdash; place a paper or its trust seal <span style="font-weight:400; color:#666;">(Enterprise / Compliance)</span></h4>
                                    <p>White papers are long-form, authoritative documents you create under the <em>White Papers</em> menu, or existing content you <strong>adopt</strong> on the White Papers tab. They render in a clean document frame with a one-click <strong>Save&nbsp;as&nbsp;PDF</strong>, and &mdash; when earned &mdash; carry a <strong>Compliance Attested</strong> seal and/or a <strong>Reviewed &amp; Approved</strong> emblem. These three shortcodes let you surface them anywhere on the site.</p>

                                    <h4>5. One white paper (teaser card) &mdash; <kbd>[dp_white_paper id="…"]</kbd></h4>
                                    <p>Shows a compact card for a single white paper &mdash; its title (linked to the full paper), byline, and abstract when present. Works for papers you created and for adopted items.</p>
                                    <p><kbd>[dp_white_paper id="123"]</kbd></p>

                                    <h4>6. All white papers &mdash; <kbd>[dp_white_papers]</kbd></h4>
                                    <p>Lists your published white papers as a stack of cards, newest first, mixing papers you created and adopted items in date order. Optional attributes: <kbd>limit</kbd> (how many, default 20) and <kbd>order</kbd> (<kbd>DESC</kbd> newest-first, the default, or <kbd>ASC</kbd>).</p>
                                    <p><kbd>[dp_white_papers]</kbd> &nbsp;or&nbsp; <kbd>[dp_white_papers limit="5" order="ASC"]</kbd></p>

                                    <h4>7. Place a trust seal &mdash; <kbd>[dp_white_paper_seal]</kbd></h4>
                                    <p>Drops the white paper&rsquo;s trust mark exactly where you want it on the paper itself. Most papers show their seal automatically; you mainly need this when a paper is <strong>built with a page builder such as Elementor</strong>, where the automatic seal may not appear &mdash; put this shortcode in a Shortcode or Text widget where the seal should sit. Attributes:</p>
                                    <ul>
                                        <li><kbd>show="seal"</kbd> <em>(default)</em> &mdash; the embossed <strong>Compliance Attested</strong> seal.</li>
                                        <li><kbd>show="emblem"</kbd> &mdash; the <strong>Reviewed &amp; Approved</strong> emblem.</li>
                                        <li><kbd>show="both"</kbd> &mdash; seal and emblem together.</li>
                                        <li><kbd>id="…"</kbd> <em>(optional)</em> &mdash; target a specific paper; defaults to the paper the shortcode is placed on.</li>
                                    </ul>
                                    <p><kbd>[dp_white_paper_seal]</kbd> &nbsp;or&nbsp; <kbd>[dp_white_paper_seal show="both"]</kbd></p>
                                    <p style="color:#50575e;"><strong>Earned only:</strong> the seal appears only when the paper has actually been attested under dual control, and the emblem only when it has been reviewed and the content hasn&rsquo;t changed since. If a mark hasn&rsquo;t been earned, that part simply shows nothing &mdash; the shortcode never displays an unearned seal. When a paper is Elementor-built and a mark is earned but not yet placed, the white-paper editor shows a reminder with the exact shortcode to paste.</p>


                                    <p>Peer Review lets a colleague at another firm write an official, displayed endorsement of <em>your</em> firm &mdash; the professional equivalent of a signed reference. It is available on <strong>Premium</strong> and <strong>Enterprise</strong> plans; on lower plans the feature shows in Blog Settings with an upgrade link.</p>

                                    <h4>8. One endorsement — <kbd>[dp_peer_review id="…"]</kbd></h4>
                                    <p>Displays a single submitted peer review as an official gold seal (logo or firm name, the reviewer's name and credential, a verification link, the sealed date, and &mdash; when it can be verified &mdash; the firm's domain age). Copy the ready-made shortcode from the <strong>Shortcode</strong> column on the <em>Peer Reviews</em> screen; each submitted review has its own id.</p>
                                    <p><kbd>[dp_peer_review id="123"]</kbd></p>

                                    <h4>9. All endorsements — <kbd>[dp_peer_reviews]</kbd></h4>
                                    <p>Displays all submitted peer reviews as a stacked column of seals, newest first. Optional attributes: <kbd>limit</kbd> (how many, default 20) and <kbd>order</kbd> (<kbd>DESC</kbd> newest-first, default, or <kbd>ASC</kbd>).</p>
                                    <p><kbd>[dp_peer_reviews]</kbd> &nbsp;or&nbsp; <kbd>[dp_peer_reviews limit="5" order="ASC"]</kbd></p>

                                    <h4>How it works</h4>
                                    <ul>
                                        <li><strong>Enable it</strong> on the <em>Blog Settings</em> tab (creates a private <em>Peer Reviews</em> menu). Then open <em>Peer Reviews</em> and use <strong>Invite a peer reviewer</strong> to email a colleague a private, single-use link (one invite per day per site).</li>
                                        <li><strong>The reviewer</strong> has 24 hours to open the link and one week to finish. They write the review, add their firm, name, credential, and a working firm website, optionally upload a PNG/JPG logo, and choose how long you may display it (1 / 3 / 5 years or no expiration). They can Save for Later and return with the same link.</li>
                                        <li><strong>On submit</strong> the review is sealed: it cannot be edited (by you or anyone) without breaking the seal, at which point it automatically stops displaying. The reviewer gets an emailed copy with a verification fingerprint.</li>
                                        <li><strong>You publish it</strong> by placing its shortcode &mdash; nothing appears on your site until you do. You can decline a review by deleting it, but you cannot reword it.</li>
                                        <li><strong>Authorized term:</strong> when the reviewer's chosen display period ends, the endorsement stops showing automatically. Both you and the reviewer get a 30-day heads-up and an end-date notice; invite them again to renew.</li>
                                    </ul>
                                    <p style="color:#50575e;"><strong>What the seal does and doesn't promise:</strong> the seal guarantees the endorsement hasn't been altered since the reviewer submitted it &mdash; it is not a third-party certification of the reviewing firm. Treat it as a vouched professional reference.</p>

                                    <h4>Category Aliases</h4>
                                    <p>Either the short alias or the full display name works in any <kbd>cat=""</kbd> parameter:</p>
                                    <table class="table table-condensed table-striped" style="max-width:600px;">
                                        <thead>
                                            <tr><th>Alias</th><th>Full Name</th></tr>
                                        </thead>
                                        <tbody>
                                            <tr><td><kbd>tax</kbd></td><td>Tax and Financial News</td></tr>
                                            <tr><td><kbd>bus</kbd></td><td>General Business News</td></tr>
                                            <tr><td><kbd>stock</kbd></td><td>Stock Market News</td></tr>
                                            <tr><td><kbd>fin</kbd></td><td>Financial Planning</td></tr>
                                            <tr><td><kbd>tip</kbd></td><td>Tip of the Month</td></tr>
                                            <tr><td><kbd>tech</kbd></td><td>What's New in Technology</td></tr>
                                            <tr><td><kbd>guest</kbd></td><td>Guest Post of the Month</td></tr>
                                            <tr><td><kbd>guesta</kbd></td><td>Guest Article of the Month</td></tr>
                                            <tr><td><kbd>guestw</kbd></td><td>Guest Writer of the Month</td></tr>
                                            <tr><td><kbd>lib</kbd></td><td>Life Events Library</td></tr>
                                            <tr><td><kbd>cong</kbd></td><td>Congress at Work</td></tr>
                                            <tr><td><kbd>advert</kbd></td><td>Advertisement</td></tr>
                                            <tr><td><kbd>acct</kbd></td><td>Accounting News</td></tr>
                                            <tr><td><kbd>yetp</kbd></td><td>Year End Tax Planning</td></tr>
                                        </tbody>
                                    </table>

                                    <div class="alert-message alert-message-info">
                                        <h5>Notes</h5>
                                        <p><strong>Empty results?</strong> If a category shows nothing, go to the Category Posting Settings tab and click <strong>Post Articles</strong> first — that imports the current month into your WordPress posts so the shortcode has something to show.</p>
                                        <p><strong>Disclaimer placement:</strong> Every Dynamic Content article includes the official disclaimer automatically. Manual posts, Grok-generated articles, and RSS-imported posts do not receive the Dynamic Content disclaimer.</p>
                                    </div>
                                </div>
                            </div>

                            <!-- Grok AI Content Writer Tab (restored April 22 full layout – v8.2.9) -->
                            <?php
                            // === TIER-3b-ungray (May 2026): tier-cap gate on gray-out class ===
                            // Grok caps: Free has grok_credits_lifetime=8 (taste test).
                            // Gate on the lifetime cap — admin sees Grok tab enabled, can
                            // use their 8-lifetime credits, then hits a cap-reached state.
                            $grok_pane_gray_class = ((isset($class) && is_object($class) && (int) $class->dp_get_my_cap('grok_credits_lifetime') === 0)) ? 'dynamic-post-free-gray' : '';
                            ?>
                            <div class="tab-pane fade <?php echo esc_attr($grok_pane_gray_class); ?>" id="grok-ai-writer">
                                <!-- === Patch 4A reverted by Patch 5A (change #5, May 2026) ===
                                     The scoped <form method="post" action="options.php">
                                     introduced in change #4 caused a critical data-wipe
                                     regression: WordPress core's options.php loops every
                                     option registered to wp_plugin_dynamic_post-group and
                                     calls update_option($name, null) for any option NOT
                                     present in $_POST. Because the Grok form only submitted
                                     Grok-tab fields, api_key + every other Blog Settings
                                     option was wiped on every Save Changes click. The WP
                                     Settings API cannot safely have two forms posting to
                                     the same option group. This revert removes the form;
                                     Save Changes at top of Grok tab becomes a non-functional
                                     button (harmless — same state as before change #4).
                                     Persistent save for Grok form-backed fields will be
                                     reintroduced via AJAX in change #6 (Option C). -->
                                <div class="col-md-12">
                                    <!-- === Three-tab docs refresh (May 2026, v8.9): Grok tab intro === -->
                                   <h4>AI Article Generator</h4>
                                    <p><strong>Full API only.</strong> Generate SEO-optimized articles in one click using Grok xAI. Two ways to use it:</p>
                                    <ul style="margin-bottom:15px;">
                                        <li><strong>One-off article</strong> — enter a topic in <em>Individual Article Topic</em> below, set length and post status, click Generate.</li>
                                        <li><strong>Monthly recurring</strong> — enter a topic in <em>Monthly Recurring Topic</em>; the plugin auto-generates an article on the 2nd of each month for up to 6 months.</li>
                                    </ul>
                                    <!-- === TIER-3d-ui-text (May 2026): cap-agnostic quota copy === -->
                                    <!-- Was: hardcoded "5 standard + 1 verified per month" which is
                                         outdated under the tier system (each tier has different caps).
                                         Now: points admin to the Subscription Level cell on the
                                         Status Dashboard for the source of truth.
                                    -->
                                    <p><strong>Cost &amp; quota:</strong> Standard articles cost 1 credit each; verified-sources articles cost 2. Per-tier caps apply &mdash; see Subscription Level on the Status Dashboard.</p>
                                    <!-- === Top-of-tab Save Changes button removed by Patch 5E (change #5, May 2026) ===
                                         The button was originally added in Patch 3B-1 (change #3) on the
                                         assumption that the Grok tab was inside a settings form. It is not
                                         (and never was). Change #4 attempted to wrap the tab in a scoped
                                         form to make this button work, but that caused a data-wipe
                                         regression because two forms can't safely post to the same
                                         WP option_page (see Patch 5A comment). Without a wrapping form,
                                         this submit button just hangs the page on click. Removed so
                                         admins don't get confused. A working AJAX save button will be
                                         reintroduced as part of change #6 (Option C). -->
                                    <!-- === AJAX Save Grok Settings button (Patch 9B, change #9, May 2026) ===
                                         Replaces the dead-on-arrival Save button that change #5
                                         removed. This button does NOT submit any form, does NOT
                                         interact with options.php, and does NOT touch any option
                                         other than the 5 Grok form-backed fields. It POSTs
                                         5 named field values via AJAX to the
                                         wp_ajax_dp_save_grok_settings endpoint registered in
                                         Patch 9A, which calls update_option() for exactly those
                                         5 fields. api_key, RSS settings, and Blog Settings
                                         toggles cannot be touched by this code path.
                                         Free API sites: button is disabled by the $is_free_grok
                                         check (UI signal). Backend in Patch 9A also gates
                                         with $this->get_api_type() !== 'Full API Key' to close
                                         the AJAX bypass. -->
                                    <?php
                                    // === Patch 14b (May 2026): pre-compute $is_free_grok before first use ===
                                    // The Save button below references $is_free_grok, but the
                                    // existing definition site is ~60 lines further down (line ~362
                                    // in the Grok generator card). That late definition meant the
                                    // button render here triggered a PHP notice on every page load:
                                    //   "Undefined variable: is_free_grok in settings.php on line 299"
                                    // Compute it here so it's defined before its first reference.
                                    // The later definition further down is harmless redundancy
                                    // (same expression, same value) — left in place to keep that
                                    // code block self-contained for readability.
                                    // === TIER 2 (May 2026): Save Grok Settings enabled during active trial ===
                                    // Was: $is_free_grok disabled the button unconditionally on Free.
                                    // Now Free sites with trial credits remaining can save settings
                                    // (SEO keywords, etc.) for their trial generations. Once the trial
                                    // is exhausted the button greys out again - no point letting users
                                    // configure settings for a feature they can't use.
                                    // === TIER-3d (May 2026): tier-cap-based gate ===
                                    // "Free Grok" means: tier with lifetime credits but no
                                    // monthly quota = customer using the trial. Currently
                                    // only the Free tier matches.
                                    $tier_grok_lifetime_ui = (isset($class) && is_object($class))
                                        ? (int) $class->dp_get_my_cap('grok_credits_lifetime')
                                        : 0;
                                    $tier_grok_monthly_ui = (isset($class) && is_object($class))
                                        ? (int) $class->dp_get_my_cap('grok_credits_per_month')
                                        : 0;
                                    // Trial-mode tier: positive lifetime, zero monthly (Free).
                                    // Unlimited tier: -1 lifetime or -1 monthly.
                                    // Paid recurring tier: positive monthly.
                                    $is_free_grok = ($tier_grok_lifetime_ui > 0 && $tier_grok_monthly_ui === 0);
                                    $is_free_grok_trial_active = $is_free_grok && (method_exists($class, 'get_grok_trial_credits_remaining') ? $class->get_grok_trial_credits_remaining() : 0) > 0;
                                    $grok_save_disabled = $is_free_grok && !$is_free_grok_trial_active;
                                    ?>
                                    <?php // === "Save & Schedule Monthly" button relocated below the Generate Article button (3d UI, 2026-06-22) === ?>
                                    <?php
                                    // === v9.9 Build 7: Refresh Grok Credits ($5, once/month) ===
                                    $dp_gc_cap        = (isset($class) && is_object($class) && is_callable(array($class, 'dp_get_my_cap'))) ? (int) $class->dp_get_my_cap('grok_credits_per_month') : 0;
                                    $dp_gc_unl        = (isset($class) && is_object($class) && is_callable(array($class, 'is_grok_unlimited_site'))) ? $class->is_grok_unlimited_site() : false;
                                    $dp_gc_used_reset = (int) get_option('dp_grok_credits_reset_' . date('Y_m'), 0);
                                    if ($dp_gc_cap !== 0 && !$dp_gc_unl) :
                                    ?>
                                    <div class="dp-grok-credits-refresh" style="margin:12px 0; padding:10px 12px; background:#f8f9fa; border:1px solid #ddd; border-radius:4px;">
                                        <button type="button" class="button dp-refresh-grok-credits"
                                            data-nonce="<?php echo esc_attr(wp_create_nonce('dynamic_post_nonce')); ?>"
                                            <?php disabled($dp_gc_used_reset >= 1); ?>>
                                            <?php echo ($dp_gc_used_reset >= 1) ? 'Grok credits refreshed this month' : 'Refresh Grok Credits ($5)'; ?>
                                        </button>
                                        <span class="dp-refresh-grok-status" style="margin-left:8px; color:#50575e;"></span>
                                        <p style="margin:4px 0 0; font-size:12px; color:#777;">Resets this month's shared Grok pool (AI writer + FAQ-Grok + AoS refresh). Once per calendar month; billed ~$5.</p>
                                    </div>
                                    <?php endif; ?>
                                    <!-- === Grok AI Quota Usage Display - two counters (change #3) === -->
                                    <?php
                                    $grok_is_free       = ($api_type === 'Free API Key' || get_option('api_key') === '79C6DA03-9130-4649-8448-15B4AB2CC7DF');
                                    $grok_is_unlimited  = method_exists($class, 'is_grok_unlimited_site') ? $class->is_grok_unlimited_site() : false;
                                    $grok_used_std      = method_exists($class, 'get_grok_monthly_count') ? $class->get_grok_monthly_count() : 0;
                                    $grok_used_ver      = method_exists($class, 'get_grok_monthly_count_verified') ? $class->get_grok_monthly_count_verified() : 0;
                                    $grok_limit_std     = method_exists($class, 'get_grok_monthly_limit_standard') ? $class->get_grok_monthly_limit_standard() : 5;
                                    $grok_limit_ver     = method_exists($class, 'get_grok_monthly_limit_verified') ? $class->get_grok_monthly_limit_verified() : 0;
                                    // === INC 1: shared credit-pool figures for the paid-tier display ===
                                    $grok_pool_total    = method_exists($class, 'get_grok_credits_pool')      ? $class->get_grok_credits_pool()      : 0;
                                    $grok_pool_consumed = method_exists($class, 'get_grok_credits_consumed')  ? $class->get_grok_credits_consumed()  : 0;
                                    $grok_pool_left     = method_exists($class, 'get_grok_credits_remaining') ? $class->get_grok_credits_remaining() : 0;
                                    // === TIER 2 (May 2026): Free trial counters ===
                                    $grok_trial_used    = method_exists($class, 'get_grok_trial_credits_used') ? $class->get_grok_trial_credits_used() : 0;
                                    $grok_trial_total   = method_exists($class, 'get_grok_trial_credits_total') ? $class->get_grok_trial_credits_total() : 4;
                                    $grok_trial_left    = method_exists($class, 'get_grok_trial_credits_remaining') ? $class->get_grok_trial_credits_remaining() : 0;
                                    if ($grok_is_free && $grok_trial_left > 0) {
                                        // === TIER 2 (May 2026): trial active ===
                                        $quota_label  = '<strong>Grok AI Free Trial:</strong> '
                                                      . (int)$grok_trial_used . ' of ' . (int)$grok_trial_total . ' lifetime credits used. '
                                                      . '<strong>' . (int)$grok_trial_left . ' remaining.</strong> '
                                                      . '<em>(Standard = 2 credits, Verified Sources = 4 credits.)</em>';
                                        $quota_bg     = '#e3f2fd';
                                        $quota_border = '#90caf9';
                                    } elseif ($grok_is_free) {
                                        // === TIER 2 (May 2026): trial exhausted ===
                                        $quota_label  = '<strong>Grok AI Free Trial:</strong> '
                                                      . (int)$grok_trial_used . ' of ' . (int)$grok_trial_total . ' lifetime credits used. '
                                                      . '<strong>Trial exhausted &mdash; upgrade for unlimited use.</strong>';
                                        $quota_bg     = '#ffebee';
                                        $quota_border = '#ef9a9a';
                                    } elseif ($grok_is_unlimited) {
                                        $quota_label  = '<strong>AI articles this month:</strong> ' . (int)$grok_used_std . ' standard + ' . (int)$grok_used_ver . ' verified generated &mdash; Unlimited (test / internal site)';
                                        $quota_bg     = '#e3f2fd';
                                        $quota_border = '#90caf9';
                                    } else {
                                        // === INC 1: ONE shared monthly credit pool (standard = 2 credits,
                                        // verified = 4 credits). Show credits used/remaining, not phantom
                                        // per-type buckets, since both draw from the same pool. ===
                                        $std_can = ($grok_pool_left === -1) ? '&#8734;' : (string) (int) floor($grok_pool_left / 2);
                                        $ver_can = ($grok_pool_left === -1) ? '&#8734;' : (string) (int) floor($grok_pool_left / 4);
                                        if ($grok_pool_total === -1) {
                                            $quota_label = '<strong>AI article credits this month:</strong> Unlimited.';
                                        } else {
                                            $quota_label = '<strong>AI article credits this month:</strong> '
                                                         . (int)$grok_pool_consumed . ' of ' . (int)$grok_pool_total . ' used &mdash; '
                                                         . (int)$grok_pool_left . ' remaining '
                                                         . '(enough for ' . $std_can . ' standard or ' . $ver_can . ' verified articles). '
                                                         . '<em>Standard = 2 credits, Verified Sources = 4 credits.</em>';
                                        }
                                        // Red only when the pool can't afford even a standard article (< 2 credits).
                                        if ($grok_pool_total !== -1 && $grok_pool_left < 2) {
                                            $quota_bg     = '#ffebee';
                                            $quota_border = '#ef9a9a';
                                        } else {
                                            $quota_bg     = '#e8f5e9';
                                            $quota_border = '#4caf50';
                                        }
                                    }
                                    ?>
                                    <div style="background:<?php echo esc_attr($quota_bg); ?>; padding:12px; border-radius:4px; border:1px solid <?php echo esc_attr($quota_border); ?>; margin-bottom:15px;">
                                        <?php echo wp_kses_post($quota_label); ?>
                                        <br><small>
                                            <?php if ($grok_is_free) : ?>
                                                Free trial credits are lifetime (no monthly reset). Counters do not increment on failed generations.
                                            <?php else : ?>
                                                Both quotas reset automatically on the 1st of each calendar month. Counters do not increment on failed generations. Monthly auto-run always uses the Standard bucket.
                                            <?php endif; ?>
                                        </small>
                                    </div>

                                    <p><strong>Recurring Monthly Topic</strong> is configured in this tab and runs automatically on the 2nd of each month (when xAI key is active via DC JSON).</p>
                                        <!-- === AI CONTENT LIMITATIONS NOTICE (May 2026, item #19) ===
                                         Honest expectation-setting for admins about what LLM-generated
                                         content can and cannot do. Sets the right mental model before
                                         the admin clicks Generate, reducing surprise and support load
                                         when generated articles contain plausible-but-incorrect details. -->
                                    <div class="notice notice-warning inline" style="margin:15px 0; padding:12px; background:#fff8e1; border-left:4px solid #ffb300;">
                                        <p style="margin:0 0 8px 0;"><strong>About AI-generated content:</strong></p>
                                        <p style="margin:0 0 4px 0;"><strong>Excellent for:</strong> article structure, professional tone, well-established topics, and drafting text.</p>
                                        <p style="margin:0 0 4px 0;"><strong>Less reliable for:</strong> time-sensitive details &mdash; current dates, specific figures, the latest laws, source URLs, and fact verification &mdash; because these require real-world checking a large language model LLM (that is all 2026 LLM AI's) can't fully do on its own.</p>
                                        <p style="margin:0 0 4px 0;"><strong>"Verify Sources"</strong> strengthens this considerably by grounding your AI articles in real references, but it works best alongside a quick human review: read the text and confirm the source links and citations before publishing.</p>
                                        <p style="margin:0;"><strong>Always review AI-generated content meant for humans before publishing.</strong> If your AI content is for SEO only you can be less diligent.</p>
                                    </div>
                                    <div style="background:#f8f9fa; padding:25px; border-radius:6px; border:2px solid #337ab7;">
                                        <?php
                                        // === TIER 2 (May 2026): Free trial banner replaces hard "Full API Required" lockout ===
                                        // Was: a yellow "Full API Required" alert with upgrade button,
                                        // and the entire Grok form was disabled-attribute on every field.
                                        // After Tier 2 Free sites get a 4-credit lifetime trial; the form
                                        // is fully enabled until credits exhaust. After exhaustion the
                                        // banner switches to a "trial used" message + upgrade link, AND
                                        // the disabled attribute is re-applied to every field by setting
                                        // $is_free_grok = true in the exhausted-trial branch below.
                                        // === TIER-3d (May 2026): tier-cap-based gate ===
                                        // Same pattern as the earlier $is_free_grok definition.
                                        $tg_lifetime = (isset($class) && is_object($class))
                                            ? (int) $class->dp_get_my_cap('grok_credits_lifetime')
                                            : 0;
                                        $tg_monthly = (isset($class) && is_object($class))
                                            ? (int) $class->dp_get_my_cap('grok_credits_per_month')
                                            : 0;
                                        $is_free_grok = ($tg_lifetime > 0 && $tg_monthly === 0);
                                        $trial_remaining = method_exists($class, 'get_grok_trial_credits_remaining') ? $class->get_grok_trial_credits_remaining() : 0;
                                        $trial_used = method_exists($class, 'get_grok_trial_credits_used') ? $class->get_grok_trial_credits_used() : 0;
                                        $trial_total = method_exists($class, 'get_grok_trial_credits_total') ? $class->get_grok_trial_credits_total() : 8;
                                        if ($is_free_grok && $trial_remaining <= 0) :
                                            // Trial exhausted - lock the form again. ?>
                                            <div class="alert alert-warning">
                                                <strong>Free trial used (<?php echo (int)$trial_used; ?> of <?php echo (int)$trial_total; ?> credits consumed)</strong><br>
                                                Upgrade to Full API for unlimited Grok AI generations.
                                                <a href="https://shop.service2client.com/subscribe-now/all/dynamic-content/wordpress-content-seo-plugin-m.html" class="button button-warning" target="_blank" style="margin-top:10px; color:#fff !important;">Upgrade to Full API Now $9.85</a>
                                            </div>
                                        <?php elseif ($is_free_grok) :
                                            // Trial active - friendly status banner, form stays enabled.
                                            $is_free_grok = false; // Override so all the disabled attributes below evaluate to '' ?>
                                            <div class="alert alert-info" style="background:#e3f2fd; border-color:#90caf9; color:#0d47a1;">
                                                <strong>Free Grok AI Trial Active</strong> &mdash;
                                                You have <strong><?php echo (int)$trial_remaining; ?> of <?php echo (int)$trial_total; ?> credits</strong> remaining.
                                                Standard articles cost 1 credit each; Verified Sources articles cost 2 credits each.
                                                Mix and match freely.
                                                <a href="https://shop.service2client.com/subscribe-now/all/dynamic-content/wordpress-content-seo-plugin-m.html" class="button button-info" target="_blank" style="margin-top:10px; margin-left:8px;">Upgrade for Unlimited</a>
                                            </div>
                                        <?php endif; ?>

                                        <!-- === GROK SEO KEYWORDS FIELD - NOW FULLY FUNCTIONAL === -->
                                        <!-- === Pre-fill from DB added in Patch 9B (change #9, May 2026) ===
                                             Before this patch the input had no value="..." attribute,
                                             so saved keywords never displayed after page reload even
                                             though the AJAX save persisted them. esc_attr() prevents
                                             quote-injection in case the saved string contains a stray
                                             double quote. Default is '' (empty) when option is unset. -->
                                        <div class="form-group">
                                            <label><strong>SEO Keywords (optional)</strong></label>
                                            <input type="text" id="grok_seo_keywords" name="grok_seo_keywords" class="form-control" value="<?php echo esc_attr(get_option('grok_seo_keywords', '')); ?>" placeholder="CPA Dallas TX, year-end tax strategies, small business tax tips" <?php echo $is_free_grok ? 'disabled' : ''; ?>>
                                            <small class="text-muted">AI will naturally include these keywords in the article for better SEO.</small>
                                        </div>
                                        <!-- === LM-AUTOADD-1 (May 2026): auto-add Linkmaster keyword === -->
                                        <div class="form-group" style="background:#f0f7ff; border-left:3px solid #2196f3; padding:10px 14px; border-radius:3px;">
                                            <label class="custom-control custom-checkbox" style="margin-bottom:6px;">
                                                <input type="checkbox" id="grok_autoadd_linkmaster" class="custom-control-input" value="1" <?php echo $is_free_grok ? 'disabled' : ''; ?>>
                                                <span class="custom-control-indicator"></span>
                                                <strong>Auto add Linkmaster keyword</strong>
                                            </label>
                                            <small class="text-muted" style="display:block; margin-bottom:8px;">
                                                When checked, after Grok creates this article a new Linkmaster entry is added using the FIRST SEO keyword above (comma-separated entries: first one is used). If the keyword already exists in Linkmaster, the existing entry is preserved and no change is made.
                                            </small>
                                            <div id="grok_linkmaster_url_wrap" style="display:none;">
                                                <label><strong>Destination URL</strong></label>
                                                <input type="url" id="grok_linkmaster_url" class="form-control" placeholder="https://example.com/contact/" <?php echo $is_free_grok ? 'disabled' : ''; ?>>
                                                <small class="text-muted">The page Linkmaster will link the keyword to throughout your site.</small>
                                            </div>
                                        </div>
                                        <script>
                                        jQuery(function($){
                                            // === LM-AUTOADD-1: show/hide Destination URL based on checkbox ===
                                            $('#grok_autoadd_linkmaster').on('change', function(){
                                                if ($(this).is(':checked')) {
                                                    $('#grok_linkmaster_url_wrap').slideDown(150);
                                                } else {
                                                    $('#grok_linkmaster_url_wrap').slideUp(150);
                                                }
                                            });
                                        });
                                        </script>
                                        <!-- === 3d (2026-06-22): consolidated Topics field — ONE box, two buttons. ===
                                             ONE list (one topic per line). "Generate Article with Grok AI" = first line,
                                             immediate (one-time). "Save & Schedule Monthly" = persist the whole list as
                                             the monthly queue (cron publishes one line per month). Prefilled from the
                                             saved schedule (grok_monthly_recurring_topic) so the box always shows what's
                                             scheduled. Post Status + every setting below apply to BOTH paths. -->
                                        <?php
                                        // Monthly auto-article ON/OFF (3a). MIGRATION: if the flag was never saved,
                                        // derive "on" from a non-empty topic so existing sites keep generating.
                                        $grok_recur_enabled_opt = get_option('grok_monthly_recurring_enabled', '');
                                        $grok_recur_enabled_on  = ($grok_recur_enabled_opt === '1')
                                            || ($grok_recur_enabled_opt === '' && trim((string) get_option('grok_monthly_recurring_topic', '')) !== '');
                                        $grok_recur_status = get_option('grok_monthly_recurring_post_status', 'draft');
                                        ?>
                                        <div class="form-group">
                                            <label><strong>Article Topics</strong> <span style="color:#777;">(one topic per line)</span></label>
                                            <textarea id="grok_prompt" name="grok_prompt" class="form-control" rows="6" placeholder="Example: Write a 600-word article about year-end tax planning for small business owners in 2026" <?php echo $is_free_grok ? 'disabled' : ''; ?>><?php echo esc_textarea(get_option('grok_monthly_recurring_topic', '')); ?></textarea>
                                            <small class="text-muted">
                                                <strong>One topic per line.</strong> <strong>&ldquo;Generate Article&rdquo;</strong> (below) creates ONE article now from the <em>first</em> line. <strong>&ldquo;Save&rdquo;</strong> stores the whole list as your monthly queue &mdash; the plugin then publishes the next line automatically on the 2nd of each month (Full API only), in order, one per month, and stops when the list is used up. The Post Status and every setting below apply to both.
                                            </small>
                                            <?php
                                            // Monthly schedule accordion (2026-06-22): collapsible, read-only view of the SAVED
                                            // queue — how many topics are scheduled and each title, with per-item status.
                                            $grok_q_lines = preg_split('/\r\n|\r|\n/', (string) get_option('grok_monthly_recurring_topic', ''));
                                            $grok_q_lines = array_values(array_filter(array_map('trim', $grok_q_lines), 'strlen'));
                                            $grok_q_total = count($grok_q_lines);
                                            $grok_q_index = (int) get_option('grok_monthly_recurring_index', 0);
                                            if ($grok_q_total >= 1) :
                                                $grok_q_done     = max(0, min($grok_q_index, $grok_q_total));
                                                $grok_q_finished = ($grok_q_index >= $grok_q_total);
                                                ?>
                                                <details style="margin-top:8px; border:1px solid #d6d6d6; border-radius:4px; background:#fafafa;">
                                                    <summary style="cursor:pointer; padding:8px 10px; font-weight:600;">
                                                        &#128197; Monthly schedule &mdash; <?php echo (int) $grok_q_total; ?> topic<?php echo $grok_q_total === 1 ? '' : 's'; ?>
                                                        <span style="font-weight:400; color:#555;">
                                                            (<?php echo (int) $grok_q_done; ?> published<?php echo $grok_q_finished ? ' &middot; queue finished' : (' &middot; next up #' . (int) ($grok_q_index + 1)); ?>)<?php if (!$grok_recur_enabled_on) { echo '<span style="color:#b32d2e;"> &mdash; auto-posting OFF</span>'; } ?>
                                                        </span>
                                                    </summary>
                                                    <ol style="margin:0; padding:8px 10px 10px 28px;">
                                                        <?php foreach ($grok_q_lines as $gi => $gline) :
                                                            if ($gi < $grok_q_index) { $grok_st = '<span style="color:#2e7d32;">&#10004; published</span>'; }
                                                            elseif ($gi === $grok_q_index) { $grok_st = '<span style="color:#337ab7; font-weight:600;">&#9654; next</span>'; }
                                                            else { $grok_st = '<span style="color:#777;">queued</span>'; }
                                                            ?>
                                                            <li style="margin:2px 0;">
                                                                <a href="#" class="grok-del-topic" data-grok-topic="<?php echo esc_attr($gline); ?>" title="Remove this topic from the list" style="color:#b32d2e; text-decoration:none; font-weight:700; margin-right:6px;">&times;</a>
                                                                <?php echo esc_html($gline); ?> &mdash; <?php echo wp_kses_post($grok_st); // fixed strings, not user input ?>
                                                            </li>
                                                        <?php endforeach; ?>
                                                    </ol>
                                                    <p id="grok_sched_hint" style="display:none; margin:0; padding:6px 10px 8px 10px; color:#b32d2e; font-size:13px;">Removed from the list &mdash; click <strong>Save</strong> to apply (reload to undo).</p>
                                                </details>
                                            <?php endif; ?>
                                        </div>

                                        <div class="form-group">
                                            <label class="custom-control custom-checkbox">
                                                <input type="checkbox" id="grok_monthly_recurring_enabled" name="grok_monthly_recurring_enabled" class="custom-control-input" value="1" <?php checked($grok_recur_enabled_on); ?> <?php echo $is_free_grok ? 'disabled' : ''; ?>>
                                                <span class="custom-control-indicator"></span>
                                                <span class="custom-control-description"><strong>Enable monthly auto-article</strong> &mdash; when ON and you have 2+ topics scheduled, the plugin publishes one per month on the 2nd (Full API only). Turn OFF to pause the schedule without losing your list.</span>
                                            </label>
                                        </div>

                                        <div class="form-group">
                                            <label><strong>Post Status</strong></label>
                                            <select id="grok_post_status" class="form-control" <?php echo $is_free_grok ? 'disabled' : ''; ?>>
                                                <option value="draft" <?php selected($grok_recur_status, 'draft'); ?>>Draft</option>
                                                <option value="pending" <?php selected($grok_recur_status, 'pending'); ?>>Pending Review</option>
                                                <option value="publish" <?php selected($grok_recur_status, 'publish'); ?>>Publish Immediately</option>
                                            </select>
                                            <small class="text-muted">Applies to both the one-time article and the monthly queue.</small>
                                        </div>

                                        <div class="form-group">
                                            <label class="custom-control custom-checkbox">
                                                <input type="checkbox" id="grok_monthly_recurring_verify" name="grok_monthly_recurring_verify" class="custom-control-input" value="1" <?php checked(get_option('grok_monthly_recurring_verify', '0'), '1'); ?> <?php echo $is_free_grok ? 'disabled' : ''; ?>>
                                                <span class="custom-control-indicator"></span>
                                                <span class="custom-control-description"><strong>Verify sources on monthly articles</strong> &mdash; use live web search to find real, current sources/citations for each monthly article. Costs 4 credits per article instead of 2. Safe because monthly articles are always Draft/Pending and your reviewer (below) is notified to check them.</span>
                                            </label>
                                        </div>

                                        <?php
                                        // 3c-1 (2026-06-22): monthly reviewer notify (Option A). Designated reviewers = users
                                        // flagged dp_is_reviewer (Users -> Profile). 1 -> auto; 2+ -> dropdown; 0 -> admin fallback.
                                        $dp_grok_reviewers = get_users(array('meta_key' => 'dp_is_reviewer', 'meta_value' => '1', 'fields' => array('ID', 'display_name')));
                                        $dp_grok_rev_saved = (int) get_option('grok_monthly_recurring_reviewer_uid', 0);
                                        ?>
                                        <div class="form-group">
                                            <label><strong>Notify reviewer when a monthly article is ready</strong></label>
                                            <?php if (count($dp_grok_reviewers) === 0) : ?>
                                                <p class="description">No reviewer is designated yet, so the notice goes to the site admin (<?php echo esc_html(get_option('admin_email')); ?>). To route it to a specific person, mark a user as a Dynamic Post reviewer under <em>Users &rarr; Profile</em>.</p>
                                            <?php elseif (count($dp_grok_reviewers) === 1) : ?>
                                                <p class="description">Notifications go to your reviewer: <strong><?php echo esc_html($dp_grok_reviewers[0]->display_name); ?></strong> (auto-selected &mdash; only one reviewer is designated).</p>
                                            <?php else : ?>
                                                <select id="grok_monthly_recurring_reviewer_uid" class="form-control" <?php echo $is_free_grok ? 'disabled' : ''; ?>>
                                                    <option value="0" <?php selected($dp_grok_rev_saved, 0); ?>>&mdash; Site admin (default) &mdash;</option>
                                                    <?php foreach ($dp_grok_reviewers as $dp_rv) : ?>
                                                        <option value="<?php echo (int) $dp_rv->ID; ?>" <?php selected($dp_grok_rev_saved, (int) $dp_rv->ID); ?>><?php echo esc_html($dp_rv->display_name); ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <small class="text-muted">Emailed an edit link after each monthly Draft/Pending article is generated.</small>
                                            <?php endif; ?>
                                        </div>

                                        <!-- === NEW: Include Sources Section checkbox (v8.8) === -->
                                        <div class="form-group">
                                            <label class="custom-control custom-checkbox">
                                                <input type="checkbox" id="grok_include_sources" name="grok_include_sources" class="custom-control-input" value="1" <?php checked(1, get_option('grok_include_sources', '1')); ?> <?php echo $is_free_grok ? 'disabled' : ''; ?>>
                                                <span class="custom-control-indicator"></span>
                                                Include Sources Section
                                            </label>
                                            <small class="text-muted">When checked, Grok will automatically add a “Sources” section at the bottom with references. Sources are general and not specific.</small>
                                        </div>
                                        <!-- === Verify Sources toggle (change #3, May 2026) === -->
                                        <!-- TRANSIENT, default OFF on every page load. Not part
                                             of any registered settings group. Submitted as POST
                                             with the Generate button only. There is no
                                             checked() call here and no read from any DB option,
                                             by design. Saving form settings (Save Changes button
                                             at top of tab) does not persist this toggle.
                                             The 1/month cap is enforced by the separate
                                             grok_ai_count_verified_YYYY_MM counter at the
                                             backend, not by the checkbox state. -->
                                        <div class="form-group" style="margin-top:10px; padding:10px; background:#f0f7ff; border-left:4px solid #337ab7; border-radius:4px;">
                                            <label class="custom-control custom-checkbox">
                                                <input type="checkbox" id="grok_verify_sources_enabled" name="grok_verify_sources_enabled" class="custom-control-input" value="1" <?php echo $is_free_grok ? 'disabled' : ''; ?>>
                                                <span class="custom-control-indicator"></span>
                                                <strong>Verify sources with live web search (Beta)</strong>
                                            </label>
                                            <small class="text-muted" style="display:block; margin-top:6px;">
                                                <strong>Transient setting</strong> &mdash; resets to OFF every time you reload the page. Apply per-generation only.<br>
                                                When ON: AI uses xAI's live web_search tool to find real, current sources and includes verifiable URLs in the article.<br>
                                                When OFF: AI generates plain-text source names from memory (Path A &mdash; no URLs, no dates).<br>
                                                <!-- === TIER-3d-ui-text (May 2026): cap-agnostic quota copy === -->
                                                <strong>Cost &amp; quota:</strong> Standard articles cost 1 credit each; verified-sources articles cost 2. Per-tier caps apply &mdash; see Subscription Level on the Status Dashboard. Monthly auto-run always uses standard mode, never verified.
                                            </small>
                                        </div>
                                        <!-- === NEW: Maximum acceptable link age dropdown (v8.9) === -->
                                        <div class="form-group">
                                            <label><strong>Maximum acceptable source age -  (Beta not working yet)</strong></label>
                                            <select id="grok_max_link_age" name="grok_max_link_age" class="form-control" <?php echo $is_free_grok ? 'disabled' : ''; ?>>
                                                <option value="1 month" <?php selected(get_option('grok_max_link_age', '6 months'), '1 month'); ?>>1 month</option>
                                                <option value="3 months" <?php selected(get_option('grok_max_link_age', '6 months'), '3 months'); ?>>3 months</option>
                                                <option value="6 months" <?php selected(get_option('grok_max_link_age', '6 months'), '6 months'); ?> selected>6 months</option>
                                                <option value="1 year" <?php selected(get_option('grok_max_link_age', '6 months'), '1 year'); ?>>1 year</option>
                                                <option value="2 years" <?php selected(get_option('grok_max_link_age', '6 months'), '2 years'); ?>>2 years</option>
                                                <option value="5 years" <?php selected(get_option('grok_max_link_age', '6 months'), '5 years'); ?>>5 years</option>
                                                <option value="10 years" <?php selected(get_option('grok_max_link_age', '6 months'), '10 years'); ?>>10 years</option>
                                                <option value="no limit" <?php selected(get_option('grok_max_link_age', '6 months'), 'no limit'); ?>>No age limit</option>
                                            </select>
                                            <small class="text-muted">Grok will only use sources no older than this age and will show the scan date for each link.</small>
                                        </div>

                                        <?php
                                        // Seeded default for the Preferred list. Single source of
                                        // truth lives in post_type_dynamic_post.php so the prompt
                                        // builder and this UI can never drift apart. method_exists
                                        // guard means that if the PHP-side patch is missing this
                                        // template still renders (empty default) instead of fatal.
                                        $dp_grok_pref_default = (isset($class) && is_object($class) && method_exists($class, 'dp_grok_default_preferred_sources'))
                                            ? $class->dp_grok_default_preferred_sources()
                                            : '';
                                        ?>
                                        <!-- === NEW (July 2026): Source domain control - Preferred + Banned ===
                                             Two lists, deliberately different enforcement strength:
                                               Preferred = SOFT. Injected into the Path B prompt as a
                                                 steer. xAI's web_search tool has no domain parameter,
                                                 so this cannot be enforced - Grok honors it most of
                                                 the time and ignores it sometimes. Ships seeded.
                                               Banned = HARD. Enforced in PHP in the annotation parser
                                                 before any link is rendered. Ships empty; populated by
                                                 the admin or by the "Ban Domain" button in the source
                                                 review step.
                                             Both apply to Verify Sources ON only. Path A emits
                                             plain-text organization names with no URLs, so there is no
                                             host to match against. -->
                                        <div class="form-group">
                                            <label><strong>Preferred source domains</strong></label>
                                            <textarea id="grok_preferred_source_domains" name="grok_preferred_source_domains" class="form-control" rows="8" <?php echo $is_free_grok ? 'disabled' : ''; ?>><?php echo esc_textarea( (string) get_option('grok_preferred_source_domains', $dp_grok_pref_default) ); ?></textarea>
                                            <small class="text-muted">One domain per line. Grok searches the open web and is told to prefer authoritative, reputable sources. Domains on this list are cited with normal <strong>followed</strong> links (they pass SEO value), because you vouch for them. Sources on neither list are still cited, but with <strong>nofollow</strong> links. Edit freely &mdash; add your state agencies (for example <code>comptroller.texas.gov</code>) or remove any you do not want. Approving a domain affects <strong>future</strong> articles; regenerate an existing article to apply it there.</small>
                                        </div>

                                        <div class="form-group">
                                            <label><strong>Banned source domains</strong></label>
                                            <textarea id="grok_banned_source_domains" name="grok_banned_source_domains" class="form-control" rows="6" placeholder="List your competitors here - one domain per line, like smithjonescpa.com" <?php echo $is_free_grok ? 'disabled' : ''; ?>><?php echo esc_textarea( (string) get_option('grok_banned_source_domains', '') ); ?></textarea>
                                            <small class="text-muted"><strong>Removed everywhere &mdash; never cited, linked, or named.</strong> Banning takes effect <strong>immediately across the whole site</strong>, including already-published articles (they are hidden on the next page view; regenerate to scrub them from storage too). Enter domains, not firm names &mdash; <code>smithjonescpa.com</code> works, &ldquo;Smith &amp; Jones CPA&rdquo; does not. Subdomains are covered automatically, so <code>smithjonescpa.com</code> also blocks <code>blog.smithjonescpa.com</code>. Full URLs are cleaned up for you on save.</small>
                                        </div>

                                        <div class="row">
                                            <div class="col-md-4">
                                                <div class="form-group">
                                                    <label><strong>Article Length (words)</strong></label>
                                                    <select id="grok_length" class="form-control" <?php echo $is_free_grok ? 'disabled' : ''; ?>>
                                                        <option value="250">250 words</option>
                                                        <option value="500" selected>500 words</option>
                                                        <option value="750">750 words</option>
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-group">
                                                    <label><strong>Category</strong></label>
                                                    <select id="grok_category" class="form-control" <?php echo $is_free_grok ? 'disabled' : ''; ?>>
                                                        <option value="">Select existing category</option>
                                                        <?php
                                                        // Populate only non-dynamicontent.net categories
                                                        $all_wp_cats = get_categories(array('hide_empty' => false));
                                                        $dc_categories = array();
                                                        if (isset($json_full->shortcodelist) && is_array($json_full->shortcodelist)) {
                                                            foreach ($json_full->shortcodelist as $sc) {
                                                                if (isset($sc->category)) {
                                                                    $dc_categories[] = trim($sc->category);
                                                                }
                                                            }
                                                        }
                                                        foreach ($all_wp_cats as $cat) {
                                                            if (!in_array($cat->name, $dc_categories)) {
                                                                echo '<option value="' . esc_attr($cat->slug) . '">' . esc_html($cat->name) . '</option>';
                                                            }
                                                        }
                                                        ?>
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="form-group">
                                                    <label><strong>Or create new category</strong></label>
                                                    <input type="text" id="grok_new_category" class="form-control" placeholder="New category name" <?php echo $is_free_grok ? 'disabled' : ''; ?>>
                                                </div>
                                            </div>
                                        </div>                                        

                                         <div class="row">
                                            <div class="col-md-4">
                                                <div class="form-group">
                                                    <label><strong>Audience Net Worth</strong></label>
                                                    <select id="grok_audience_networth" class="form-control" <?php echo $is_free_grok ? 'disabled' : ''; ?>>
                                                        <option value="universal" <?php selected(get_option('grok_audience_networth', 'universal'), 'universal'); ?>>Universal (all readers)</option>
                                                        <option value="150k" <?php selected(get_option('grok_audience_networth', 'universal'), '150k'); ?>>$150K</option>
                                                        <option value="250k" <?php selected(get_option('grok_audience_networth', 'universal'), '250k'); ?>>$250K</option>
                                                        <option value="500k" <?php selected(get_option('grok_audience_networth', 'universal'), '500k'); ?>>$500K</option>
                                                        <option value="1m" <?php selected(get_option('grok_audience_networth', 'universal'), '1m'); ?>>$1M+</option>
                                                    </select>
                                                    <small class="text-muted">Tunes the article's financial sophistication, examples, and strategies to this wealth level. "Universal" targets no specific bracket (current behavior).</small>
                                                </div>
                                            </div>
                                        </div>

                                         <button id="grok_generate_btn" class="btn btn-primary btn-lg" style="margin-top:15px;" <?php echo $is_free_grok ? 'disabled' : ''; ?>>
                                            <i class="fas fa-magic"></i> Generate Article with Grok AI
                                        </button>

                                        <div id="grok_result" class="mt-4 alert alert-success" style="display:none;"></div>
                                        <a id="grok_edit_link" href="#" target="_blank" class="btn btn-success mt-2" style="display:none;">Edit this article →</a>
                                        <div id="grok_error" class="mt-4 alert alert-danger" style="display:none;"></div>

                                        <div style="margin-top:20px; padding:12px; background:#e8f5e9; border:1px solid #4caf50; border-radius:4px;">
                                            <button type="button" id="grok_save_settings_btn" class="btn btn-primary" <?php echo $grok_save_disabled ? 'disabled' : ''; ?>>
                                                <i class="fas fa-save"></i> Save
                                            </button>
                                            <span id="grok_save_settings_msg" style="margin-left:12px; font-weight:600; display:none;"></span>
                                            <p style="margin:8px 0 0 0; color:#2e7d32; font-size:13px;">
                                                Saves everything on this tab &mdash; Article Topics, Post Status, Include Sources, Max Link Age, SEO Keywords, Linkmaster, length, category, and your preferred and banned source domains &mdash; <strong>and arms the monthly schedule</strong>. The <strong>Generate</strong> button above creates one article now from the first line; saving stores the whole list to run monthly. (Verify Sources is transient by design &mdash; it is NOT saved.)
                                            </p>
                                        </div>
                                    </div>
                                </div>
                                <!-- === Patch 4B reverted by Patch 5B (change #5, May 2026) ===
                                     Original closing </form> removed because Patch 5A
                                     removed its matching opening <form>. -->
                            </div>

                            <!-- === SH-1 (May 2026): System Health aka DP Health tab (Phase 1, read-only) ===
                                 Read-only diagnostics aggregator. Reads existing options,
                                 public class methods, and standard DB queries — no writes,
                                 no behavior change. Two rows (Vimeo embed health, per-feed
                                 RSS pull/error) require instrumentation that does not exist
                                 yet (Phases 2-3) and are shown as honest "not yet tracked"
                                 placeholders. All $class calls use is_callable() so a missing
                                 method degrades to a dash rather than fataling. -->
                            <div class="tab-pane fade" id="system-health">
                                <div class="col-md-12">
                                    <?php
                                    // ---- Gather metrics (all read-only) ----
                                    global $wpdb;

                                    // 1. API last-pulled date
                                    $sh_last_import = get_option('dynamic_post_last_import', '');
                                    $sh_lkg_ts = (isset($class) && is_object($class) && is_callable(array($class, 'dp_get_lkg_timestamp')))
                                        ? (int) $class->dp_get_lkg_timestamp() : 0;
                                    if ($sh_last_import !== '') {
                                        $sh_last_pull_display = esc_html($sh_last_import);
                                    } elseif ($sh_lkg_ts > 0) {
                                        $sh_last_pull_display = esc_html(date('M j, Y g:i A', $sh_lkg_ts));
                                    } else {
                                        $sh_last_pull_display = 'No successful pull recorded yet';
                                    }

                                    // 2/3/4. DC article counts via the dynamicpost_id marker.
                                    // NOTE: includes the two legacy typo aliases
                                    // (dynmaicpost_id, dyanmicpost_id) that older imports
                                    // wrote, mirroring get_dynamicpost_id_meta(). Without
                                    // them, sites with legacy-imported articles undercount
                                    // badly (e.g. Jacksonville showed 1 instead of 500+).
                                    // Do NOT reduce these to the single current key.
                                    // Total published DC articles:
                                    $sh_total_dc = (int) $wpdb->get_var(
                                        "SELECT COUNT(DISTINCT pm.post_id)
                                         FROM {$wpdb->postmeta} pm
                                         INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                                         WHERE pm.meta_key IN ('dynamicpost_id','dynmaicpost_id','dyanmicpost_id')
                                           AND p.post_status = 'publish'"
                                    );
                                    // DC articles older than 3 months still in DB (published):
                                    $sh_cut_3mo = gmdate('Y-m-d H:i:s', time() - (90 * DAY_IN_SECONDS));
                                    $sh_old_dc = (int) $wpdb->get_var($wpdb->prepare(
                                        "SELECT COUNT(DISTINCT pm.post_id)
                                         FROM {$wpdb->postmeta} pm
                                         INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                                         WHERE pm.meta_key IN ('dynamicpost_id','dynmaicpost_id','dyanmicpost_id')
                                           AND p.post_status = 'publish'
                                           AND p.post_date_gmt < %s",
                                        $sh_cut_3mo
                                    ));
                                    // DC articles in Trash (won't be re-imported):
                                    $sh_trash_dc = (int) $wpdb->get_var(
                                        "SELECT COUNT(DISTINCT pm.post_id)
                                         FROM {$wpdb->postmeta} pm
                                         INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                                         WHERE pm.meta_key IN ('dynamicpost_id','dynmaicpost_id','dyanmicpost_id')
                                           AND p.post_status = 'trash'"
                                    );

                                    // 9. Cron next-run timestamps.
                                    $sh_ver_next   = wp_next_scheduled('dynamic_post_daily_version_check');
                                    $sh_prune_next = wp_next_scheduled('dynamic_post_pvtracker_prune');
                                    $sh_fmt_cron = function($ts) {
                                        if (!$ts) { return 'Not scheduled'; }
                                        return date('M j, Y g:i A', $ts);
                                    };
                                    // Next monthly article pull = next 2nd-of-month 11:55 PM.
                                    // The auto-post rides the daily cron and only acts on the 2nd,
                                    // so compute the next calendar 2nd directly.
                                    $sh_now = current_time('timestamp');
                                    $sh_year = (int) date('Y', $sh_now);
                                    $sh_mon  = (int) date('n', $sh_now);
                                    $sh_day  = (int) date('j', $sh_now);
                                    if ($sh_day < 2) {
                                        $sh_next_pull_ts = mktime(23, 55, 0, $sh_mon, 2, $sh_year);
                                    } else {
                                        $sh_nm = $sh_mon + 1; $sh_ny = $sh_year;
                                        if ($sh_nm > 12) { $sh_nm = 1; $sh_ny++; }
                                        $sh_next_pull_ts = mktime(23, 55, 0, $sh_nm, 2, $sh_ny);
                                    }

                                    // 10. xAI / Grok quota this month.
                                    $sh_grok_unlimited = (isset($class) && is_object($class) && is_callable(array($class, 'is_grok_unlimited_site')))
                                        ? (bool) $class->is_grok_unlimited_site() : false;
                                    $sh_grok_std = (isset($class) && is_object($class) && is_callable(array($class, 'get_grok_monthly_count')))
                                        ? (int) $class->get_grok_monthly_count() : 0;
                                    $sh_grok_ver = (isset($class) && is_object($class) && is_callable(array($class, 'get_grok_monthly_count_verified')))
                                        ? (int) $class->get_grok_monthly_count_verified() : 0;
                                    $sh_grok_lim_std = (isset($class) && is_object($class) && is_callable(array($class, 'get_grok_monthly_limit_standard')))
                                        ? (int) $class->get_grok_monthly_limit_standard() : 0;

                                    // API type (for context on a couple of rows).
                                    $sh_api_type = (isset($class) && is_object($class) && is_callable(array($class, 'get_api_type')))
                                        ? (string) $class->get_api_type() : 'Unknown';
                                    $sh_is_full = ($sh_api_type === 'Full API Key');
                                    ?>

                                    <h4 style="margin-top:10px;">Dynamic Post Health</h4>
                                    <p class="text-muted" style="margin-bottom:18px;">
                                        A read-only snapshot of your Dynamic Post installation. Counts reflect the current database and update when you reload this tab.
                                    </p>

                                    <table class="table table-striped" style="max-width:760px;">
                                        <tbody>
                                            <tr>
                                                <th style="width:55%;">API last-pulled</th>
                                                <td><?php echo esc_html($sh_last_pull_display); ?></td>
                                            </tr>
                                            <tr>
                                                <th>Total Dynamic Content articles in WP (published)</th>
                                                <td><?php echo number_format($sh_total_dc); ?></td>
                                            </tr>
                                            <tr>
                                                <th>DC articles older than 3 months still in WP<?php echo $sh_is_full ? '' : ' <small class="text-muted">(Full API rolling window)</small>'; ?></th>
                                                <td><?php echo number_format($sh_old_dc); ?></td>
                                            </tr>
                                            <tr>
                                                <th>DC articles in Trash <small class="text-muted">(will not be re-imported)</small></th>
                                                <td><?php echo number_format($sh_trash_dc); ?></td>
                                            </tr>
                                            <tr>
                                                <th>Next monthly article pull</th>
                                                <td><?php echo esc_html(date('M j, Y', $sh_next_pull_ts)); ?> at 11:55 PM</td>
                                            </tr>
                                            <tr>
                                                <th>Daily version-check cron — next run</th>
                                                <td><?php echo esc_html($sh_fmt_cron($sh_ver_next)); ?></td>
                                            </tr>
                                            <tr>
                                                <th>Page-view prune cron — next run</th>
                                                <td><?php echo esc_html($sh_fmt_cron($sh_prune_next)); ?></td>
                                            </tr>
                                            <tr>
                                                <th>Grok (xAI) usage this month</th>
                                                <td>
                                                    <?php if ($sh_grok_unlimited) : ?>
                                                        <?php echo (int) $sh_grok_std; ?> standard + <?php echo (int) $sh_grok_ver; ?> verified &mdash; Unlimited (test / internal site)
                                                    <?php elseif ($sh_is_full) : ?>
                                                        Standard: <?php echo (int) $sh_grok_std; ?> of <?php echo (int) $sh_grok_lim_std; ?> used &middot; Verified: <?php echo (int) $sh_grok_ver; ?>
                                                    <?php else : ?>
                                                        <span class="text-muted">Grok is a Full API feature</span>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>

                                    <h4 style="margin-top:24px;">Article Quality</h4>
                                    <p class="text-muted" style="margin-bottom:10px;">
                                        Alt text, featured image, and meta-description coverage are scanned on demand to keep this page fast on large libraries. Click below to scan all published Dynamic Content articles.
                                    </p>
                                    <!-- === SH-3b (May 2026): on-demand article-quality scan UI ===
                                         Calls the dp_health_article_quality_scan handler with a
                                         valid nonce, shows counts + three expandable lists of
                                         failing articles with edit links. Read-only; spends no
                                         credits, changes no content. -->
                                    <button type="button" class="button button-primary" id="dp_health_scan_btn"
                                        data-nonce="<?php echo esc_attr(wp_create_nonce('dynamic_post_nonce')); ?>">
                                        <i class="fas fa-stethoscope"></i> Scan DP SEO Quality
                                    </button>
                                    <span id="dp_health_scan_status" style="margin-left:10px; color:#50575e;"></span>
                                    <div id="dp_health_scan_results" style="display:none; margin-top:14px; max-width:760px;"></div>
                                    <script>
                                    (function($){
                                        var $btn = $('#dp_health_scan_btn');
                                        if (!$btn.length) { return; }
                                        var $status  = $('#dp_health_scan_status');
                                        var $results = $('#dp_health_scan_results');
                                        var NONCE = $btn.data('nonce');

                                        function esc(s){
                                            return String(s == null ? '' : s).replace(/[&<>"']/g, function(c){
                                                return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
                                            });
                                        }

                                        // Build one expandable section: heading with count + a
                                        // collapsed <details> listing failing articles with edit links.
                                        function section(title, count, list, isAlt){
                                            var color = (count === 0) ? '#2e7d32' : '#b32d2e';
                                            var html = '<div style="margin-bottom:10px; padding:10px 12px; background:#fff; border:1px solid #ddd; border-radius:4px;">';
                                            html += '<strong>' + esc(title) + ':</strong> <span style="color:' + color + '; font-weight:700;">' + count + '</span>';
                                            if (count > 0 && list && list.length) {
                                                html += '<details style="margin-top:6px;"><summary style="cursor:pointer; color:#1976d2;">Show ' + list.length + (list.length === count ? '' : ' of ' + count) + '</summary>';
                                                html += '<ul style="margin:8px 0 0 18px;">';
                                                for (var i=0; i<list.length; i++){
                                                    var t = esc(list[i].title || ('#' + list[i].id));
                                                    var row = list[i].edit
                                                        ? '<a href="' + esc(list[i].edit) + '" target="_blank">' + t + '</a>'
                                                        : t;
                                                    // === SH-3c: per-row alt-fix buttons (alt section only) ===
                                                    if (isAlt) {
                                                        var pid = parseInt(list[i].id, 10) || 0;
                                                        row += ' <button type="button" class="button button-small dp-set-alt" data-pid="' + pid + '" data-mode="title">Set alt to title</button>';
                                                        if (list[i].has_focuskw) {
                                                            row += ' <button type="button" class="button button-small dp-set-alt" data-pid="' + pid + '" data-mode="focuskw">Set alt to focus keyword</button>';
                                                        }
                                                        row += ' <span class="dp-set-alt-status" data-pid="' + pid + '" style="margin-left:6px; font-size:12px;"></span>';
                                                    }
                                                    html += '<li style="margin-bottom:5px;">' + row + '</li>';
                                                }
                                                html += '</ul></details>';
                                            }
                                            html += '</div>';
                                            return html;
                                        }

                                        // === SH-3c: apply handler for the alt-fix buttons ===
                                        // Delegated click: posts to dp_health_set_alt, shows inline
                                        // status, and on success disables the row's buttons (the
                                        // alt is now set; re-clicking would no-op since the handler
                                        // refuses non-empty alts).
                                        $(document).on('click', '.dp-set-alt', function(){
                                            var $b = $(this);
                                            var pid = $b.data('pid');
                                            var mode = $b.data('mode');
                                            var $st = $('.dp-set-alt-status[data-pid="' + pid + '"]');
                                            var $rowBtns = $('.dp-set-alt[data-pid="' + pid + '"]');
                                            $rowBtns.prop('disabled', true);
                                            $st.css('color', '#50575e').text('Setting\u2026');
                                            $.post(ajaxurl, { action: 'dp_health_set_alt', nonce: NONCE, post_id: pid, mode: mode })
                                             .done(function(r){
                                                 if (r && r.success){
                                                     var altTxt = (r.data && r.data.alt) ? r.data.alt : '';
                                                     $st.css('color', '#2e7d32').text('\u2713 alt set to: ' + altTxt);
                                                     // leave buttons disabled — alt is now filled
                                                 } else {
                                                     var msg = (r && r.data) ? r.data : 'Failed.';
                                                     $st.css('color', '#b32d2e').text('\u2716 ' + msg);
                                                     $rowBtns.prop('disabled', false);
                                                 }
                                             })
                                             .fail(function(x){
                                                 $st.css('color', '#b32d2e').text('\u2716 request failed (HTTP ' + (x && x.status ? x.status : '?') + ')');
                                                 $rowBtns.prop('disabled', false);
                                             });
                                        });

                                        $btn.on('click', function(){
                                            $btn.prop('disabled', true);
                                            $status.css('color', '#50575e').text('Scanning all published Dynamic Content articles\u2026');
                                            $results.hide().empty();

                                            $.post(ajaxurl, { action: 'dp_health_article_quality_scan', nonce: NONCE })
                                             .done(function(r){
                                                 $btn.prop('disabled', false);
                                                 if (!r || !r.success){
                                                     var msg = (r && r.data) ? r.data : 'Scan failed.';
                                                     $status.css('color', '#b32d2e').text(msg);
                                                     return;
                                                 }
                                                 var d = r.data || {};
                                                 var lists = d.lists || {};
                                                 $status.css('color', '#2e7d32').text('Scanned ' + (d.scanned || 0) + ' article(s).');
                                                 var html = '';
                                                 html += section('Missing featured image', parseInt(d.missing_featured,10)||0, lists.featured, false);
                                                 html += section('Missing meta description', parseInt(d.missing_meta,10)||0, lists.meta, false);
                                                 html += section('Missing alt text on content image', parseInt(d.missing_alt,10)||0, lists.alt, true);
                                                 $results.html(html).show();
                                             })
                                             .fail(function(x){
                                                 $btn.prop('disabled', false);
                                                 $status.css('color', '#b32d2e').text('Scan request failed (HTTP ' + (x && x.status ? x.status : '?') + ').');
                                             });
                                        });
                                    })(jQuery);
                                    </script>

                                    <!-- === FAQ auto-suggest Step 1 (June 2026): read-only FAQ-opportunity scan ===
                                         Calls dp_faq_scan with a valid nonce; lists DC articles that look
                                         FAQ-worthy (an FAQ heading, or 2+ question-shaped headings) with
                                         edit/view links. Read-only; writes nothing, spends no credits. -->
                                    <h4 style="margin-top:24px;"><i class="fas fa-question-circle"></i> FAQ Opportunities</h4>
                                    <p style="max-width:760px; color:#50575e;"><strong>Search-result features like SERP are some of the highest-leverage SEO you can earn</strong> &mdash; they expand your listing beyond a plain blue link, answer the searcher right on the results page, and lift click-through. A well-structured FAQ is one of the best: it feeds Google&rsquo;s FAQ rich results, &ldquo;People Also Ask&rdquo; boxes, and the answer-style results that voice and AI search increasingly pull from. FAQ Magic finds articles that would benefit from an FAQ and builds one for you. <strong>Scan for FAQ Opportunities</strong> (free on every plan) lists your published Dynamic Content articles that read like an FAQ &mdash; a definitional title, an &ldquo;FAQ&rdquo; heading, or question-style sections &mdash; and changes nothing. For each result, <strong>Preview FAQ</strong> auto-builds a ready-to-edit <kbd>[dc_faq]</kbd> block from the article's own headings and intro, and <strong>Insert into article</strong> appends it in one click. The one-click automation is tiered &mdash; <strong>Free 1, Starter 5, Pro 10, Premium 20, Enterprise unlimited</strong> &mdash; so once you reach your plan's limit the remaining Preview buttons gray out with an Upgrade link (the detected plan and how many you have left are shown at the top of the scan results). Building FAQs by hand with the <kbd>[dc_faq]</kbd> shortcode is always unlimited on every plan &mdash; see the <em>How to use shortcode</em> tab.</p>
                                    <style>
                                      .dp-faq-spinner {
                                        display:inline-block; width:14px; height:14px; vertical-align:-2px;
                                        border:2px solid #c3c4c7; border-top-color:#2271b1; border-radius:50%;
                                        animation: dpFaqSpin 0.7s linear infinite;
                                      }
                                      @keyframes dpFaqSpin { to { transform: rotate(360deg); } }
                                    </style>
                                    <div id="dp_faq_scope_toggles" style="margin:0 0 12px 0; max-width:760px;">
                                        <label class="custom-control custom-checkbox" style="display:block; padding-left:1.8rem; min-height:0; margin-bottom:8px; cursor:pointer;">
                                            <input type="checkbox" id="dp_faq_scan_all_posts" class="custom-control-input" value="1"<?php echo (get_option('dp_faq_scan_all_posts', '0') === '1') ? ' checked' : ''; ?>>
                                            <span class="custom-control-indicator"></span>
                                            <span class="custom-control-description"><strong>Scan all posts</strong> &mdash; off scans only Dynamic Content articles; on scans every published post.</span>
                                        </label>
                                        <label class="custom-control custom-checkbox" style="display:block; padding-left:1.8rem; min-height:0; margin-bottom:4px; cursor:pointer;">
                                            <input type="checkbox" id="dp_faq_scan_pages" class="custom-control-input" value="1"<?php echo (get_option('dp_faq_scan_pages', '0') === '1') ? ' checked' : ''; ?>>
                                            <span class="custom-control-indicator"></span>
                                            <span class="custom-control-description"><strong>Scan pages</strong> &mdash; includes published Pages in the results as <em>copy &amp; paste only</em> (FAQ Magic never edits a page).</span>
                                        </label>
                                        <span id="dp_faq_scope_status" style="display:block; font-size:12px; color:#50575e; margin-top:4px;"></span>
                                    </div>
                                    <button type="button" class="button button-primary" id="dp_faq_scan_btn"
                                        data-nonce="<?php echo esc_attr(wp_create_nonce('dynamic_post_nonce')); ?>">
                                        <i class="fas fa-question-circle"></i> Scan for FAQ Opportunities
                                    </button>
                                    <span id="dp_faq_scan_status" style="margin-left:10px; color:#50575e;"></span>
                                    <div id="dp_faq_scan_results" style="display:none; margin-top:14px; max-width:760px;"></div>
                                    <?php
                                    // === v9.9 Build 7: Refresh Grok Credits ($5, once/month) ===
                                    $dp_gc_cap        = (isset($class) && is_object($class) && is_callable(array($class, 'dp_get_my_cap'))) ? (int) $class->dp_get_my_cap('grok_credits_per_month') : 0;
                                    $dp_gc_unl        = (isset($class) && is_object($class) && is_callable(array($class, 'is_grok_unlimited_site'))) ? $class->is_grok_unlimited_site() : false;
                                    $dp_gc_used_reset = (int) get_option('dp_grok_credits_reset_' . date('Y_m'), 0);
                                    if ($dp_gc_cap !== 0 && !$dp_gc_unl) :
                                    ?>
                                    <div class="dp-grok-credits-refresh" style="margin:14px 0 0; padding:10px 12px; background:#f8f9fa; border:1px solid #ddd; border-radius:4px;">
                                        <button type="button" class="button dp-refresh-grok-credits"
                                            data-nonce="<?php echo esc_attr(wp_create_nonce('dynamic_post_nonce')); ?>"
                                            <?php disabled($dp_gc_used_reset >= 1); ?>>
                                            <?php echo ($dp_gc_used_reset >= 1) ? 'Grok credits refreshed this month' : 'Refresh Grok Credits ($5)'; ?>
                                        </button>
                                        <span class="dp-refresh-grok-status" style="margin-left:8px; color:#50575e;"></span>
                                        <p style="margin:4px 0 0; font-size:12px; color:#777;">Resets this month's shared Grok pool (AI writer + FAQ-Grok + AoS refresh). Once per calendar month; billed ~$5.</p>
                                    </div>
                                    <?php endif; ?>
                                    <script>
                                    (function($){
                                        var $btn = $('#dp_faq_scan_btn');
                                        if (!$btn.length) { return; }
                                        var $status  = $('#dp_faq_scan_status');
                                        var $results = $('#dp_faq_scan_results');
                                        var NONCE = $btn.data('nonce');

                                        // v9.13: persist scan-scope toggles on change. MUST be after NONCE is
                                        // assigned above, or the nonce sends as undefined ("Could not save").
                                        $('#dp_faq_scan_all_posts, #dp_faq_scan_pages').on('change', function(){
                                            var $st = $('#dp_faq_scope_status');
                                            $st.text('Saving…');
                                            $.post(ajaxurl, {
                                                action: 'dp_faq_save_scope',
                                                nonce: NONCE,
                                                all_posts: $('#dp_faq_scan_all_posts').is(':checked') ? '1' : '0',
                                                pages:     $('#dp_faq_scan_pages').is(':checked') ? '1' : '0'
                                            }).done(function(r){
                                                $st.text((r && r.success) ? 'Saved.' : 'Could not save.');
                                                setTimeout(function(){ $st.text(''); }, 2000);
                                            }).fail(function(){ $st.text('Could not save.'); });
                                        });

                                        function esc(s){
                                            return String(s == null ? '' : s).replace(/[&<>"']/g, function(c){
                                                return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
                                            });
                                        }

                                        // === Step 2a: per-candidate extraction preview (read-only) ===
                                        $(document).on('click', '.dp-faq-preview', function(){
                                            var $b = $(this);
                                            var pid = $b.data('pid');
                                            var rowType = $b.data('type') || 'post';
                                            var isPage = (rowType === 'page');
                                            var $panelRow = $('.dp-faq-panel-row[data-pid="' + pid + '"]');
                                            var $panel = $panelRow.find('.dp-faq-panel');
                                            if ($panelRow.is(':visible')) { $panelRow.hide(); return; }
                                            $b.prop('disabled', true).text('Loading\u2026');
                                            $.post(ajaxurl, { action: 'dp_faq_extract', nonce: NONCE, post_id: pid })
                                             .done(function(r){
                                                 $b.prop('disabled', false).text('Preview FAQ');
                                                 if (!r || !r.success){
                                                     var msg = (r && r.data) ? r.data : 'Could not build a preview.';
                                                     $panel.html('<div style="color:#b32d2e; padding:8px 0;">' + esc(msg) + '</div>');
                                                     $panelRow.show();
                                                     return;
                                                 }
                                                 var d = r.data || {};
                                                 var introTxt = isPage
                                                     ? 'Draft FAQ extracted from this page. FAQ Magic never edits Pages &mdash; <strong>review, edit, and copy</strong> the block below, then paste it into your page where you want the FAQ to appear.'
                                                     : 'Draft FAQ extracted from this article. <strong>Review and edit</strong> the questions and answers below, then insert it into the article. Phrase each <kbd>Q:</kbd> as a real question.';
                                                 var html = '<div style="padding:10px 0;">'
                                                     + '<p style="margin:0 0 6px; color:#50575e;">' + introTxt + '</p>'
                                                     + '<textarea class="dp-faq-block large-text code" rows="12" style="width:100%; font-family:monospace;">' + esc(d.block || '') + '</textarea>'
                                                     + '<div style="margin-top:6px;">';
                                                 if (!isPage) {
                                                     html += '<button type="button" class="button button-primary dp-faq-insert" data-pid="' + pid + '">Insert into article</button> ';
                                                 }
                                                 html += '<button type="button" class="button dp-faq-copy">Copy block</button> ';
                                                 if (!isPage) {
                                                     html += '<button type="button" class="button dp-faq-grok">Rewrite with Grok</button>'
                                                         + '<span class="dp-faq-grok-status" style="margin-left:8px; font-size:12px; color:#50575e;"></span>';
                                                 }
                                                 html += '<span class="dp-faq-copy-status" style="margin-left:8px; font-size:12px; color:#2e7d32;"></span>'
                                                     + '</div>';
                                                 if (!isPage) {
                                                     html += '<label style="display:block; margin-top:8px; font-size:13px;"><input type="checkbox" class="dp-faq-lock" checked> Lock the article so the next monthly update can\'t erase this FAQ (recommended).</label>'
                                                         + '<label style="display:block; margin-top:4px; font-size:13px;"><input type="checkbox" class="dp-faq-review"> Mark <strong>reviewed &amp; approved by me</strong> &mdash; shows a public emblem + schema in your name. Only if you stand behind this content.</label>';
                                                 }
                                                 html += '<div class="dp-faq-insert-status" style="margin-top:6px; font-size:13px;"></div>'
                                                     + '</div>';
                                                 $panel.html(html);
                                                 $panelRow.show();
                                             })
                                             .fail(function(x){
                                                 $b.prop('disabled', false).text('Preview FAQ');
                                                 $panel.html('<div style="color:#b32d2e; padding:8px 0;">Request failed (HTTP ' + (x && x.status ? x.status : '?') + ').</div>');
                                                 $panelRow.show();
                                             });
                                        });
                                        $(document).on('click', '.dp-faq-copy', function(){
                                            var $ta = $(this).closest('.dp-faq-panel').find('.dp-faq-block');
                                            var $st = $(this).siblings('.dp-faq-copy-status');
                                            $ta.select();
                                            var ok = false;
                                            try { ok = document.execCommand('copy'); } catch(e) { ok = false; }
                                            $st.text(ok ? '\u2713 Copied' : 'Press Ctrl/Cmd+C to copy');
                                        });

                                        // === FAQ-Grok 2c: refine the draft with Grok (server gates tier + credits) ===
                                        $(document).on('click', '.dp-faq-grok', function(){
                                            var $b = $(this);
                                            var $panel = $b.closest('.dp-faq-panel');
                                            var $ta = $panel.find('.dp-faq-block');
                                            var $st = $panel.find('.dp-faq-grok-status');
                                            var block = $ta.val();
                                            if (!block || block.indexOf('[dc_faq') === -1) {
                                                $st.css('color', '#b32d2e').text('Open a preview first.');
                                                return;
                                            }
                                            $b.prop('disabled', true).text('Rewriting\u2026');
                                            $st.css('color', '#50575e').text('Asking Grok to refine\u2026');
                                            $.post(ajaxurl, { action: 'dp_faq_grok_rewrite', nonce: NONCE, block: block })
                                             .done(function(r){
                                                 $b.prop('disabled', false).text('Rewrite with Grok');
                                                 if (r && r.success && r.data && r.data.block){
                                                     $ta.val(r.data.block);
                                                     $st.css('color', '#2e7d32').text('\u2713 Refined by Grok \u2014 review before inserting.');
                                                 } else {
                                                     $st.css('color', '#b32d2e').text((r && r.data) ? r.data : 'Rewrite failed.');
                                                 }
                                             })
                                             .fail(function(x){
                                                 $b.prop('disabled', false).text('Rewrite with Grok');
                                                 $st.css('color', '#b32d2e').text('Request failed (HTTP ' + (x && x.status ? x.status : '?') + ').');
                                             });
                                        });

                                        // === Step 2b: one-click insert (writes to the post) ===
                                        $(document).on('click', '.dp-faq-insert', function(){
                                            var $b = $(this);
                                            var pid = $b.data('pid');
                                            var $panel = $b.closest('.dp-faq-panel');
                                            var block = $panel.find('.dp-faq-block').val();
                                            var lock = $panel.find('.dp-faq-lock').is(':checked') ? '1' : '0';
                                            var review = $panel.find('.dp-faq-review').is(':checked') ? '1' : '0';
                                            var $st = $panel.find('.dp-faq-insert-status');
                                            if (!block || block.indexOf('[dc_faq') === -1) {
                                                $st.css('color', '#b32d2e').text('The block must contain [dc_faq] \u2026 [/dc_faq].');
                                                return;
                                            }
                                            var actions = [];
                                            if (lock === '1') { actions.push('lock the article'); }
                                            if (review === '1') { actions.push('mark it reviewed & approved by you'); }
                                            var actionTxt = actions.length ? ' and ' + actions.join(' and ') : '';
                                            if (!window.confirm('Insert this FAQ into the article' + actionTxt + '?\n\nThis edits the published article.' + (lock === '0' ? '\n\nWithout locking, the next monthly update may erase this FAQ.' : ''))) {
                                                return;
                                            }
                                            $b.prop('disabled', true).text('Inserting\u2026');
                                            $st.css('color', '#50575e').text('');
                                            $.post(ajaxurl, { action: 'dp_faq_insert', nonce: NONCE, post_id: pid, block: block, lock: lock, review: review })
                                             .done(function(r){
                                                 if (r && r.success){
                                                     var d = r.data || {};
                                                     var did = [];
                                                     if (d.locked) { did.push('locked'); }
                                                     if (d.reviewed) { did.push('marked reviewed & approved'); }
                                                     var msg = '\u2713 Inserted' + (did.length ? ' and ' + did.join(' and ') : '') + '.';
                                                     if (d.edit) { msg += ' <a href="' + esc(d.edit) + '" target="_blank">Edit</a>'; }
                                                     if (d.view) { msg += ' \u00b7 <a href="' + esc(d.view) + '" target="_blank">View</a>'; }
                                                     $st.css('color', '#2e7d32').html(msg);
                                                     $b.text('Inserted').prop('disabled', true);
                                                     $panel.find('.dp-faq-block, .dp-faq-lock, .dp-faq-review').prop('disabled', true);
                                                 } else {
                                                     var em = (r && r.data) ? r.data : 'Insert failed.';
                                                     $st.css('color', '#b32d2e').text('\u2716 ' + em);
                                                     $b.prop('disabled', false).text('Insert into article');
                                                 }
                                             })
                                             .fail(function(x){
                                                 $st.css('color', '#b32d2e').text('\u2716 Request failed (HTTP ' + (x && x.status ? x.status : '?') + ').');
                                                 $b.prop('disabled', false).text('Insert into article');
                                             });
                                        });

                                        $btn.on('click', function(){
                                            $btn.prop('disabled', true);
                                            $status.css('color', '#50575e').html('<span class="dp-faq-spinner" aria-hidden="true"></span> Scanning published content\u2026');
                                            $results.hide().empty();

                                            $.post(ajaxurl, { action: 'dp_faq_scan', nonce: NONCE })
                                             .done(function(r){
                                                 $btn.prop('disabled', false);
                                                 if (!r || !r.success){
                                                     var msg = (r && r.data) ? r.data : 'Scan failed.';
                                                     $status.css('color', '#b32d2e').text(msg);
                                                     return;
                                                 }
                                                 var d = r.data || {};
                                                 var list = d.list || [];
                                                 var faqCap   = (typeof d.cap === 'number') ? d.cap : 0;
                                                 var faqUsed  = (typeof d.used === 'number') ? d.used : 0;
                                                 var faqTier  = d.tier || '';
                                                 var faqUpg   = d.upgrade || '#';
                                                 var faqUnlim = (faqCap === -1);
                                                 var faqLeft  = faqUnlim ? 999999 : Math.max(0, faqCap - faqUsed);
                                                 $status.css('color', '#2e7d32').text('Scanned ' + (d.scanned || 0) + ' article(s) \u2014 ' + (d.candidates || 0) + ' FAQ candidate(s).');
                                                 var html = '<div style="margin-bottom:10px; padding:10px 12px; background:#fff; border:1px solid #ddd; border-radius:4px;">';
                                                 html += '<strong>FAQ candidates:</strong> <span style="color:' + ((d.candidates||0) === 0 ? '#2e7d32' : '#1976d2') + '; font-weight:700;">' + (d.candidates||0) + '</span>';
                                                 var faqMsg;
                                                 if (faqUnlim) { faqMsg = faqTier + ' plan \u2014 unlimited FAQ automation.'; }
                                                 else if (faqCap === 0) { faqMsg = faqTier + ' plan \u2014 one-click FAQ automation is not included. Scanning is free; Preview &amp; Insert require an upgrade.'; }
                                                 else { faqMsg = faqTier + ' plan \u2014 ' + faqCap + ' FAQ automation' + (faqCap === 1 ? '' : 's') + ': ' + faqUsed + ' used, ' + faqLeft + ' left.'; }
                                                 html += '<div style="margin-top:6px; font-size:13px; color:#50575e;">' + faqMsg;
                                                 if (!faqUnlim) { html += ' <a href="' + esc(faqUpg) + '" target="_blank" class="button button-small button-primary" style="margin-left:8px;">Upgrade</a>'; }
                                                 html += '</div>';
                                                 if (list.length){
                                                     html += '<details style="margin-top:6px;" open><summary style="cursor:pointer; color:#1976d2;">Show ' + list.length + (list.length === (d.candidates||0) ? '' : ' of ' + (d.candidates||0)) + '</summary>';
                                                     html += '<table class="table table-striped" style="margin-top:8px;"><thead><tr><th>Article</th><th>Type</th><th>Why</th><th></th></tr></thead><tbody>';
                                                     for (var i=0; i<list.length; i++){
                                                         var t = esc(list[i].title || ('#' + list[i].id));
                                                         var titleCell = list[i].edit
                                                             ? '<a href="' + esc(list[i].edit) + '" target="_blank">' + t + '</a>'
                                                             : t;
                                                         if (list[i].view){
                                                             titleCell += ' <a href="' + esc(list[i].view) + '" target="_blank" style="font-size:12px;">(view)</a>';
                                                         }
                                                         var pid = parseInt(list[i].id, 10) || 0;
                                                         var faqLocked = (!faqUnlim && i >= faqLeft);
                                                         var actCell = faqLocked
                                                             ? '<button type="button" class="button button-small" disabled style="opacity:.5; cursor:not-allowed;">Preview FAQ</button> <a href="' + esc(faqUpg) + '" target="_blank" class="button button-small button-primary">Upgrade</a>'
                                                             : '<button type="button" class="button button-small dp-faq-preview" data-pid="' + pid + '" data-type="' + esc(list[i].type || 'post') + '">Preview FAQ</button>';
                                                         var typeLbl = esc(list[i].type_label || 'Post');
                                                         var typeBadge = (list[i].type === 'page')
                                                             ? '<span style="display:inline-block; font-size:11px; padding:1px 7px; border-radius:9px; background:#fef3c7; color:#92400e;">' + typeLbl + ' &middot; copy/paste</span>'
                                                             : '<span style="display:inline-block; font-size:11px; padding:1px 7px; border-radius:9px; background:#e0e7ff; color:#3730a3;">' + typeLbl + '</span>';
                                                         html += '<tr><td>' + titleCell + '</td><td>' + typeBadge + '</td><td style="font-size:13px; color:#50575e;">' + esc(list[i].reason || '') + '</td>'
                                                              + '<td>' + actCell + '</td></tr>'
                                                              + '<tr class="dp-faq-panel-row" data-pid="' + pid + '" style="display:none;"><td colspan="4"><div class="dp-faq-panel"></div></td></tr>';
                                                     }
                                                     html += '</tbody></table></details>';
                                                 } else {
                                                     html += '<p style="margin:8px 0 0; color:#50575e;">No FAQ-style articles found. You can still add FAQs manually with the <kbd>[dc_faq]</kbd> shortcode.</p>';
                                                 }
                                                 html += '</div>';
                                                 $results.html(html).show();
                                             })
                                             .fail(function(x){
                                                 $btn.prop('disabled', false);
                                                 $status.css('color', '#b32d2e').text('Scan request failed (HTTP ' + (x && x.status ? x.status : '?') + ').');
                                             });
                                        });
                                    })(jQuery);
                                    </script>

                                    <h4 style="margin-top:24px;">Not Yet Tracked</h4>
                                    <table class="table table-striped" style="max-width:760px;">
                                        <tbody>
                                            <tr>
                                                <th style="width:55%;">Broken Vimeo embeds detected</th>
                                                <td><span class="text-muted">Not yet tracked &mdash; coming soon</span></td>
                                            </tr>
                                            <tr>
                                                <th>RSS feeds: last successful pull &amp; error count (per feed)</th>
                                                <td><span class="text-muted">Not yet tracked &mdash; coming soon</span></td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                            <!-- === END SH-1 === -->

                        </div>
                    </div>
                </div>
                <hr>
                <!-- === STRONG SCROLL POSITION FIX (v8.1.9) - survives full page reload === -->
                <input type="hidden" name="dp_scroll_position" id="dp_scroll_position" value="0">

                <script>
                jQuery(document).ready(function($) {
                    // Capture scroll position before save
                    $('form').on('submit', function() {
                        $('#dp_scroll_position').val($(window).scrollTop());
                    });

                    // Restore scroll position after WordPress reloads the page
                    if (window.location.search.indexOf('settings-updated=true') !== -1) {
                        var savedScroll = $('#dp_scroll_position').val();
                        if (savedScroll && parseInt(savedScroll) > 50) {
                            setTimeout(function() {
                                $(window).scrollTop(parseInt(savedScroll));
                                // Clean the URL so it doesn't show "settings-updated=true"
                                history.replaceState(null, null, window.location.pathname + window.location.search.replace('settings-updated=true', '').replace('&&', '&').replace('?&', '?'));
                            }, 250);
                        }
                    }
                });
                </script>
            <!-- === FORM-ORPHAN-FIX (May 2026): orphaned </form> removed ===
                 [comment explaining the fix] -->
        </div> <!-- closes dp-section -->
    </div> <!-- closes wrap -->
</div> <!-- closes main-plugin-container -->

                <div class="row">
                    <?php
                        $get_full_api_key_from_database = get_option('api_key');
                        if( $json->message == 'Valid Licensed API Key; Articles found' )
                        { ?>
                            <div class="col-md-6">
                                <div class="alert alert-info">
                                        <i class="fas fa-info-circle"></i> <strong>Full API Key</strong>
                                    <button type="button" class="close" data-dismiss="alert" aria-hidden="true">×</button>
                                    <hr class="message-inner-separator">
                                    <p><?php echo esc_html($get_full_api_key_from_database); ?></p>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="alert alert-info">
                                        <i class="fas fa-info-circle"></i> <strong>Free API Key</strong>
                                    <button type="button" class="close" data-dismiss="alert" aria-hidden="true">×</button>
                                    <hr class="message-inner-separator">
                                    <p>79C6DA03-9130-4649-8448-15B4AB2CC7DF</p>
                                </div>
                            </div>
                        <?php
                        }
                        else if( $json->message == 'Free API Key Articles' )
                        { ?>
                            <div class="col-md-12">
                                <div class="alert alert-info">
                                    <i class="fas fa-info-circle"></i> <strong>Free API Key</strong>
                                    <button type="button" class="close" data-dismiss="alert" aria-hidden="true">×</button>
                                    <hr class="message-inner-separator">
                                    <p>79C6DA03-9130-4649-8448-15B4AB2CC7DF</p>
                                </div>
                            </div>
                        <?php
                        }
                        else
                        { ?>
                            <div class="col-md-12">
                                <div class="alert alert-info">
                                    <i class="fas fa-info-circle"></i> <strong>Free API Key</strong>
                                    <button type="button" class="close" data-dismiss="alert" aria-hidden="true">×</button>
                                    <hr class="message-inner-separator">
                                    <p>79C6DA03-9130-4649-8448-15B4AB2CC7DF</p>
                                </div>
                            </div>
                        <?php
                        }
                    ?>
                </div>
                <form method="post" action="options.php" >
                <?php wp_nonce_field('dynamic_post_nonce', 'nonce'); ?>
                    <div class="panel panel-primary">
                        <h3 class="panel-heading">Blog Settings</h3>
                        <div class="panel-body">
                            <!-- === Clean blue-framed content area (same style as Status Dashboard) === -->
                            <div style="background:#f8f9fa; padding:25px; border-radius:6px; border:2px solid #337ab7; margin-bottom:25px;">
                                <div class="settings_options_table">
                                    <?php @settings_fields('wp_plugin_dynamic_post-group'); ?>
                                    <?php
                                    // === TIER 1A (May 2026): ungate Blog Settings on Free API ===
                                    // Was: wrapping do_settings_sections() in .dynamic-post-free-gray
                                    // grayed out 5 settings (Show/Hide Meta Data, Canonical Option,
                                    // Show/Hide Content Image on Post Page, Show/Hide Thumbnail
                                    // Image of Pages, Show/Hide Featured Image of Post) on Free.
                                    // All 5 are pure WP-side toggles - no API calls, no S2C cost per
                                    // use. They were gated as sales differentiators only. Per the
                                    // Tier 1 design (May 2026), Free users get full access to
                                    // zero-cost features so the upgrade pitch is sharper: what's
                                    // STILL grayed elsewhere (Grok, RSS, Post From Start Date) is
                                    // genuinely Full-API-exclusive.
                                    //
                                    // $is_free is still computed because Tier 1A-B (below) uses it
                                    // to soften the misleading "These settings are only available
                                    // with the Full API Key" banner, AND the RSS Feeds panel at the
                                    // bottom of this file still uses it for the legitimate Full-only
                                    // gating of RSS Feed inputs.
                                    $is_free = ($api_type === 'Free API Key' || get_option('api_key') === '79C6DA03-9130-4649-8448-15B4AB2CC7DF');
                                    ?>
                                    <div>
                                        <?php do_settings_sections('wp_plugin_dynamic_post'); ?>
                                    </div>

                                <!-- === "Powered by Dynamic Post" (June 2026): optional blog footer credit === -->
                                <div style="margin:20px 0; padding:15px; border:1px solid #d0d7de; border-radius:6px; background:#f8f9fa;">
                                    <h4 style="margin-top:0;"><i class="fas fa-heart"></i> Give Dynamic Post Some Love</h4>
                                    <p style="margin:0 0 12px 0; color:#555;">
                                        Adds a small, unobtrusive &ldquo;Powered by Dynamic Post&rdquo; line at the very bottom of your single blog posts. Entirely optional &mdash; off by default. The link is <code>nofollow</code>, so it won&rsquo;t affect your SEO either way. Thank you for the support!
                                    </p>
                                    <label class="custom-control custom-checkbox" style="display:block;">
                                        <input type="checkbox" id="dp_powered_by" name="dp_powered_by" class="custom-control-input" value="1" <?php checked(1, get_option('dp_powered_by', '0'), true); ?>>
                                        <span class="custom-control-indicator"></span>
                                        <strong>Show &ldquo;Powered by Dynamic Post&rdquo; at the bottom of blog posts</strong>
                                    </label>
                                </div>

                                <?php if ($is_free) : ?>
                                        <!-- === TIER 1B (May 2026): explanatory note for Free API image toggles ===
                                             After Tier 1A ungated the image-display toggles on Free, admins
                                             can interact with them but the standard Dynamic Content Free API
                                             flow doesn't include images in articles. This note clarifies
                                             exactly when these toggles DO affect rendering on Free sites:
                                             featured images set manually via Edit Post, page thumbnails on
                                             regular Pages (Elementor/Divi/etc.), images pasted into article
                                             body content, and (when applicable) Grok AI generated articles
                                             and RSS Feed articles. Renders only when $is_free is true; Full
                                             API sites never see this note. -->
                                        <div style="margin:15px 0 5px 0; padding:12px 15px; background:#f0f7ff; border-left:3px solid #337ab7; border-radius:3px; font-size:14px;">
                                            <p style="margin:0 0 6px 0;">
                                                <i class="fas fa-info-circle" style="color:#337ab7; font-family:'Font Awesome 6 Free' !important; font-weight:900 !important;"></i>
                                                <strong>Note for Free API sites:</strong>
                                                Free API articles arrive <strong>without images</strong>, so the three image toggles above
                                                usually have nothing to act on &mdash; you can leave them as they are.
                                            </p>
                                            <p style="margin:0; color:#50575e;">
                                                They <em>do</em> still work for any images you add yourself: a featured image set manually
                                                on a post, page thumbnails on regular Pages (Elementor, Divi, etc.), and images pasted
                                                into article content. (On the Full API, they also apply to article, Grok, and RSS images.)
                                            </p>
                                        </div>
                                    <?php endif; ?>

                                    <!-- === Three toggles below Custom CSS === -->
                                                    <table class="form-table" style="margin-top:20px;">
                                                        <tr>
                                                            <th scope="row">Enable Automatic JSON-LD Article Schema</th>
                                                            <td>
                                                                <label class="custom-control custom-checkbox">
                                                                    <input type="checkbox" name="dynamic_post_enable_json_ld" id="dynamic_post_enable_json_ld"
                                                                           class="custom-control-input" value="1" <?php checked(1, get_option('dynamic_post_enable_json_ld', 1)); ?>>
                                                                    <span class="custom-control-indicator"></span>
                                                                    <span style="font-weight: <?php echo get_option('dynamic_post_enable_json_ld', 1) == 1 ? 'bold' : 'normal'; ?>;">
                                                                        Adds complete Article schema (title, date, image, publisher, canonical) to every Dynamic Post article.
                                                                    </span>
                                                                </label>
                                                            </td>
                                                        </tr>
                                                        <tr>
                                                            <th scope="row">Enable Core Web Vitals Helpers</th>
                                                            <td>
                                                                <label class="custom-control custom-checkbox">
                                                                    <input type="checkbox" name="dp_cwv_helpers" id="dp_cwv_helpers"
                                                                           class="custom-control-input" value="1" <?php checked(1, get_option('dp_cwv_helpers', 1)); ?>>
                                                                    <span class="custom-control-indicator"></span>
                                                                    <span style="font-weight: <?php echo get_option('dp_cwv_helpers', 1) == 1 ? 'bold' : 'normal'; ?>;">
                                                                        Improves your Google Core Web Vitals on article pages: preloads the lead image and gives it high fetch priority (faster LCP), and adds width/height to Media Library images to reduce layout shift (better CLS). On by default; no change to how your pages look.
                                                                    </span>
                                                                </label>
                                                            </td>
                                                        </tr>
                                                        <tr>
                                                            <th scope="row">Enable IndexNow Fast Indexing</th>
                                                            <td>
                                                                <label class="custom-control custom-checkbox">
                                                                    <input type="checkbox" name="dp_indexnow_enabled" id="dp_indexnow_enabled"
                                                                           class="custom-control-input" value="1" <?php checked(1, get_option('dp_indexnow_enabled', 0)); ?>>
                                                                    <span class="custom-control-indicator"></span>
                                                                    <span style="font-weight: <?php echo get_option('dp_indexnow_enabled', 0) == 1 ? 'bold' : 'normal'; ?>;">
                                                                        Instantly notifies search engines (Bing, Yandex, Seznam) when you publish new posts, so they get crawled sooner. Off by default &mdash; leave it off if another SEO plugin already handles IndexNow.
                                                                    </span>
                                                                </label>
                                                                <?php
                                                                $dp_inow_other = '';
                                                                if (isset($class) && is_object($class) && is_callable(array($class, 'dp_indexnow_other_provider'))) {
                                                                    $dp_inow_other = $class->dp_indexnow_other_provider();
                                                                }
                                                                if ($dp_inow_other !== '') : ?>
                                                                <p class="description" style="margin-top:6px; color:#b32d2e;">
                                                                    <strong>Heads-up:</strong> <?php echo esc_html($dp_inow_other); ?> is active and may already submit your URLs via IndexNow. Running two IndexNow submitters is redundant &mdash; it&rsquo;s usually best to leave this off and let one tool handle it.
                                                                </p>
                                                                <?php endif; ?>
                                                                <?php $dp_inow_key = get_option('dp_indexnow_key', ''); if (get_option('dp_indexnow_enabled', 0) == 1 && $dp_inow_key !== '') : ?>
                                                                <p class="description" style="margin-top:6px;">Verification key file: <a href="<?php echo esc_url(home_url('/' . $dp_inow_key . '.txt')); ?>" target="_blank" rel="noopener"><?php echo esc_html(home_url('/' . $dp_inow_key . '.txt')); ?></a></p>
                                                                <?php endif; ?>
                                                            </td>
                                                        </tr>
                                                        <tr>
                                                            <th scope="row">Enable White Papers</th>
                                                            <td>
                                                                <?php
                                                                $dp_wp_eligible = (isset($class) && is_object($class) && is_callable(array($class, 'dp_get_my_tier')) && $class->dp_get_my_tier() === 'enterprise');
                                                                ?>
                                                                <div class="<?php echo $dp_wp_eligible ? '' : 'dynamic-post-free-gray'; ?>">
                                                                    <label class="custom-control custom-checkbox">
                                                                        <input type="checkbox" name="dp_white_papers_enabled" id="dp_white_papers_enabled"
                                                                               class="custom-control-input" value="1" <?php checked(1, get_option('dp_white_papers_enabled', 0)); ?> <?php echo $dp_wp_eligible ? '' : 'disabled'; ?>>
                                                                        <span class="custom-control-indicator"></span>
                                                                        <span style="font-weight: <?php echo get_option('dp_white_papers_enabled', 0) == 1 ? 'bold' : 'normal'; ?>;">
                                                                            Adds long-form, reviewable White Papers as their own content type, with an indexable landing page, Reviewed &amp; Approved emblem, Article schema, and Save-as-PDF. Off by default.
                                                                        </span>
                                                                    </label>
                                                                    <p class="description" style="margin-top:6px; color:#8a1f1f;"><strong>Note:</strong> Turning this on creates a new content type called &ldquo;White Papers&rdquo; (its own menu in the admin sidebar). Turning it off hides that content type and its menu &mdash; existing white papers are kept, not deleted, and reappear if you re-enable it.</p>
                                                                    <p class="description" style="margin-top:4px;">Once enabled, create papers under the <strong>White Papers</strong> menu and place them anywhere with <kbd style="color:#fff !important; -webkit-text-fill-color:#fff !important;">[dp_white_paper id=&quot;N&quot;]</kbd> or <kbd style="color:#fff !important; -webkit-text-fill-color:#fff !important;">[dp_white_papers]</kbd>.</p>
                                                                </div>
                                                                <?php if (!$dp_wp_eligible) : ?>
                                                                <p class="description" style="margin-top:8px;"><strong>White Papers is an Enterprise feature.</strong> <a href="https://shop.service2client.com/subscribe-now/all/dynamic-content/wordpress-content-seo-plugin-m.html" target="_blank" rel="noopener">Upgrade to Enterprise to use White Papers &rarr;</a></p>
                                                                <?php endif; ?>
                                                            </td>
                                                        </tr>
                                                        <tr>
                                                            <th scope="row">Enable Peer Review</th>
                                                            <td>
                                                                <?php
                                                                $dp_peer_eligible = (isset($class) && is_object($class) && (
                                                                    (is_callable(array($class, 'is_grok_unlimited_site')) && $class->is_grok_unlimited_site())
                                                                    || (is_callable(array($class, 'dp_get_my_tier')) && in_array($class->dp_get_my_tier(), array('pro', 'premium', 'enterprise'), true))
                                                                ));
                                                                ?>
                                                                <div class="<?php echo $dp_peer_eligible ? '' : 'dynamic-post-free-gray'; ?>">
                                                                    <label class="custom-control custom-checkbox">
                                                                        <input type="checkbox" name="dp_peer_review_enabled" id="dp_peer_review_enabled"
                                                                               class="custom-control-input" value="1" <?php checked(1, get_option('dp_peer_review_enabled', 0)); ?> <?php echo $dp_peer_eligible ? '' : 'disabled'; ?>>
                                                                        <span class="custom-control-indicator"></span>
                                                                        <span style="font-weight: <?php echo get_option('dp_peer_review_enabled', 0) == 1 ? 'bold' : 'normal'; ?>;">
                                                                            Lets you invite colleagues from other firms to write an official, displayed endorsement of your firm. Off by default.
                                                                        </span>
                                                                    </label>
                                                                    <p class="description" style="margin-top:6px; color:#8a1f1f;"><strong>Note:</strong> Turning this on creates a new content type called &ldquo;Peer Review&rdquo; (its own menu in the admin sidebar). Turning it off hides that content type and its menu &mdash; existing peer reviews are kept, not deleted, and reappear if you re-enable it.</p>
                                                                <p class="description" style="margin-top:4px;">Once enabled, invite reviewers and copy each endorsement&rsquo;s shortcode from the <strong>Peer Reviews</strong> menu. Full instructions are on the <em>How to use shortcode</em> tab.</p>
                                                                </div>
                                                                <?php if (!$dp_peer_eligible) : ?>
                                                                <p class="description" style="margin-top:8px;"><strong>Peer Review is a Pro feature.</strong> <a href="https://shop.service2client.com/subscribe-now/all/dynamic-content/wordpress-content-seo-plugin-m.html" target="_blank" rel="noopener">Upgrade to Pro to use Peer Review &rarr;</a></p>
                                                                <?php endif; ?>
                                                            </td>
                                                        </tr>
                                                        <tr>
                                                            <th scope="row">Trust mark appearance</th>
                                                            <td>
                                                                <?php
                                                                $dp_seal_metal  = get_option('dp_peer_seal_metal', 'gold');
                                                                $dp_seal_accent = (string) get_option('dp_peer_seal_accent', '');
                                                                $dp_seal_font   = get_option('dp_peer_seal_font', 'inherit');
                                                                ?>
                                                                <p style="margin:0 0 6px;">
                                                                    <label style="display:inline-block; min-width:120px;">Lock metal</label>
                                                                    <select name="dp_peer_seal_metal">
                                                                        <option value="gold"<?php selected($dp_seal_metal, 'gold'); ?>>Gold (default)</option>
                                                                        <option value="silver"<?php selected($dp_seal_metal, 'silver'); ?>>Silver</option>
                                                                    </select>
                                                                </p>
                                                                <p style="margin:0 0 6px;">
                                                                    <label style="display:inline-block; min-width:120px;">Accent color</label>
                                                                    <input type="text" name="dp_peer_seal_accent" id="dp_peer_seal_accent" class="dp-peer-color-field" value="<?php echo esc_attr($dp_seal_accent); ?>" data-default-color="" style="width:120px;">
                                                                    <span class="description" style="display:block; margin-top:2px;">Optional. Click to pick your brand color for the seal&rsquo;s frame/border. Clear it to match the lock metal.</span>
                                                                </p>
                                                                <p style="margin:0;">
                                                                    <label style="display:inline-block; min-width:120px;">Font</label>
                                                                    <select name="dp_peer_seal_font">
                                                                        <option value="inherit"<?php selected($dp_seal_font, 'inherit'); ?>>Inherit from site (matches your theme)</option>
                                                                        <option value="default"<?php selected($dp_seal_font, 'default'); ?>>Plugin default</option>
                                                                    </select>
                                                                </p>
                                                                <p class="description" style="margin-top:8px;">Applies to both the <strong>Peer Review</strong> seal and the <strong>Reviewed &amp; Approved</strong> emblem, so your trust marks match your site. Each mark keeps its own wording and meaning &mdash; these controls only adjust the lock metal, accent color, and font.</p>
                                                                <script>
                                                                jQuery(function($){
                                                                    if ($.fn.wpColorPicker) { $('.dp-peer-color-field').wpColorPicker(); }
                                                                });
                                                                </script>
                                                            </td>
                                                        </tr>
                                                        <tr>
                                                            <th scope="row">Enable Smart Dynamic Meta Title &amp; Description</th>
                                                            <td>
                                                                <label class="custom-control custom-checkbox">
                                                                    <input type="checkbox" name="dynamic_post_enable_smart_meta" id="dynamic_post_enable_smart_meta"
                                                                           class="custom-control-input" value="1" <?php checked(1, get_option('dynamic_post_enable_smart_meta', 1)); ?>>
                                                                    <span class="custom-control-indicator"></span>
                                                                    <span style="font-weight: <?php echo get_option('dynamic_post_enable_smart_meta', 1) == 1 ? 'bold' : 'normal'; ?>;">
                                                                        Generates meta title and description for Dynamic Content articles when SEO fields are empty.
                                                                    </span>
                                                                </label>
                                                            </td>
                                                        </tr>
                                                        <tr>
                                                            <th scope="row">Enable Automatic ClaimReview / Fact SERPs Schema</th>
                                                            <td>
                                                                <label class="custom-control custom-checkbox">
                                                                    <input type="checkbox" name="dynamic_post_enable_claim_review" id="dynamic_post_enable_claim_review"
                                                                           class="custom-control-input" value="1" <?php checked(1, get_option('dynamic_post_enable_claim_review', 1)); ?>>
                                                                    <span class="custom-control-indicator"></span>
                                                                    <span style="font-weight: <?php echo get_option('dynamic_post_enable_claim_review', 1) == 1 ? 'bold' : 'normal'; ?>;">
                                                                        Adds ClaimReview schema for Google Fact SERPs on Dynamic Content articles.
                                                                    </span>
                                                                </label>
                                                            </td>
                                                        </tr>
                                                    </table>
                                    <!-- === SECURE xAI GROK KEY - READ-ONLY (v8.3) === -->
                                    <div class="form-group" style="margin-top:25px; padding:15px; background:#e8f5e9; border:1px solid #4caf50; border-radius:4px;">
                                        <label><strong>Grok xAI Integration</strong></label>
                                        <p style="margin:0; color:#2e7d32;">
                                            <i class="fas fa-lock" style="font-family:'Font Awesome 6 Free' !important; font-weight:900 !important;"></i>
                                            Configured securely with built-in master key<br>
                                            <small>End users cannot view or change this key</small>
                                        </p>
                                    </div>
                                </div>

                                <!-- === LIKESHARE (June 2026): Like/Share button settings === -->
                                <div style="margin:20px 0; padding:15px; border:1px solid #d0d7de; border-radius:6px; background:#f8f9fa;">
                                    <h4 style="margin-top:0;"><i class="fas fa-heart"></i> Like &amp; Share Button</h4>
                                    <p style="margin:0 0 12px 0; color:#555;">
                                        Adds a self-hosted &ldquo;Like &amp; Share&rdquo; button to the end of articles. It can&rsquo;t be blocked by ad blockers (no external scripts), and gives readers ready-to-paste link code &mdash; pre-filled with the article&rsquo;s focus keyword as the link text, which they can edit. A simple, safe way to encourage inbound links.
                                    </p>
                                    <label class="custom-control custom-checkbox" style="display:block; margin-bottom:10px;">
                                        <input type="checkbox" id="dp_likeshare_enabled" name="dp_likeshare_enabled" class="custom-control-input" value="1" <?php checked(1, get_option('dp_likeshare_enabled', '0'), true); ?>>
                                        <span class="custom-control-indicator"></span>
                                        <strong>Enable the Like &amp; Share button</strong>
                                    </label>

                                    <div style="margin:0 0 10px 20px;">
                                        <label style="display:block; font-size:13px; color:#555; margin-bottom:4px;">Show on:</label>
                                        <label style="margin-right:18px;">
                                            <input type="radio" name="dp_likeshare_scope" value="dc" <?php checked('dc', get_option('dp_likeshare_scope', 'dc'), true); ?>>
                                            Dynamic Content articles only
                                        </label>
                                        <label>
                                            <input type="radio" name="dp_likeshare_scope" value="all" <?php checked('all', get_option('dp_likeshare_scope', 'dc'), true); ?>>
                                            All posts
                                        </label>
                                    </div>

                                    <div style="margin:0 0 0 20px;">
                                        <label style="display:block; font-size:13px; color:#555; margin-bottom:4px;">Panel heading text:</label>
                                        <input type="text" name="dp_likeshare_heading" value="<?php echo esc_attr(get_option('dp_likeshare_heading', 'Successful people share useful content.')); ?>" class="form-control" style="max-width:420px;" placeholder="Successful people share useful content.">
                                    </div>
                                </div>

                                <?php if ($is_free) : ?>
                                    <!-- === TIER 1A (May 2026): banner softened from "only available with Full API" to honest pitch === -->
                                    <!-- The old banner claimed the panel's settings were Full-only,
                                         which was misleading: Custom CSS, Contact Page URL, JSON-LD,
                                         Smart Meta, ClaimReview, Terms of Service, Auto Posting, and
                                         the API Key field have always worked on Free. After Tier 1A
                                         the 5 image/meta/canonical toggles also work on Free (UI
                                         AND front-end rendering). There are no Full-only settings
                                         left in this panel - the genuine Full-only features (RSS
                                         Feeds, Post From Start Date, Grok AI Content Writer) live
                                         in their own panels and have their own banners. -->
                                    <div style="margin:20px 0; padding:15px; background:#e3f2fd; border:1px solid #90caf9; border-radius:4px;">
                                        <p style="margin:0 0 10px 0;"><strong><i class="fas fa-info-circle" style="font-family:'Font Awesome 6 Free' !important; font-weight:900 !important;"></i> You're on the Free API.</strong> All Blog Settings above are fully active on Free. Upgrade to unlock auto-posting from start date, full historical archive, unlimited Grok AI generations, RSS feeds, and more.</p>
                                        <a href="https://shop.service2client.com/subscribe-now/all/dynamic-content/wordpress-content-seo-plugin-m.html"
                                           class="button button-warning" target="_blank">
                                            <i class="fas fa-arrow-up" style="font-family:'Font Awesome 6 Free' !important; font-weight:900 !important;"></i> See What Full API Adds
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </div>
                        
                            <!-- === Four buttons remain outside the frame for easy access === -->
                           <div class="plugin-buttons">
                                <?php @submit_button(); ?>
                                
                                <a href="https://shop.service2client.com/subscribe-now/all/dynamic-content/wordpress-content-seo-plugin-m.html" 
                                   class="button button-warning" target="_blank">
                                    <i class="fas fa-arrow-up" style="font-family:'Font Awesome 6 Free' !important; font-weight:900 !important;"></i> 
                                    Upgrade to Full Version
                                </a>
                                
                                <a href="https://dynamicontent.net/" 
                                   class="button button-warning" target="_blank">
                                    <i class="fas fa-magnifying-glass" style="font-family:'Font Awesome 6 Free' !important; font-weight:900 !important;"></i> 
                                    Search Articles
                                </a>
                                
                                <a href="https://shop.service2client.com/subscribe-now/all/dynamic-content/dc-trust-writer.html" 
                                   class="button button-warning" target="_blank">
                                    <i class="fas fa-cart-shopping" style="font-family:'Font Awesome 6 Free' !important; font-weight:900 !important;"></i> 
                                    Order Custom Content
                                </a>
                            </div>
                        </div>
                    </div>
                
                    <!-- === PATCH 3: Status Dashboard Widget (v7.1) === -->
                    <!-- NEW: Enhanced visibility for Next auto-pull, Last RSS import, and API Health (v7.08) -->
                    <div class="panel panel-primary">
                        <div class="panel-heading">Status Dashboard</div>
                        <div class="panel-body">
                            <div style="display:flex; flex-wrap:wrap; gap:20px; align-items:center; background:#f8f9fa; padding:20px; border-radius:6px; border:2px solid #337ab7;">
                            
                                <!-- Next auto-pull - most prominent -->
                                <div style="flex:1; min-width:280px;">
                                    <strong style="font-size:1.1em; color:#337ab7;">
                                        <i class="fas fa-clock" style="margin-right:8px;"></i>
                                        Next auto-pull:
                                    </strong>
                                    <span style="font-size:1.25em; font-weight:700; color:#286090; display:block; margin-top:4px;">
                                        2nd of next month at 11:55 PM Central
                                    </span>
                                </div>
                                <!-- Last RSS import -->
                                <div style="flex:1; min-width:280px;">
                                    <strong style="font-size:1.1em; color:#337ab7;">
                                        <i class="fas fa-history" style="margin-right:8px;"></i>
                                        Last RSS import:
                                    </strong>
                                    <span style="font-size:1.1em; font-weight:600; color:#333; display:block; margin-top:4px;">
                                        <?php
                                        $last_import = get_option('dynamic_post_last_import', 'Never');
                                        echo esc_html($last_import);
                                        ?>
                                    </span>
                                </div>
                                <!-- API Health -->
                                <div style="flex:1; min-width:220px;">
                                    <strong style="font-size:1.1em; color:#337ab7;">
                                        <i class="fas fa-shield" style="margin-right:8px;"></i>
                                        API Health:
                                    </strong>
                                    <?php
                                    // === DASHBOARD-FIX-1 (May 2026): precise API Health ===
                                    // Previously read only the circuit breaker transient,
                                    // which fires for BOTH actual API outages AND invalid-key
                                    // responses (return_result's malformed-check used to trip
                                    // on either). That gave the misleading "API temporarily
                                    // unavailable" message when the admin had just entered a
                                    // bad key. Now we use the classifier which (with the
                                    // return_result error-preservation patch) distinguishes:
                                    //   'full'/'free'   → OK
                                    //   'invalid_key'   → Invalid API Key
                                    //   'unauthorized'  → Key not authorized for this domain
                                    //   'api_down'      → API temporarily unavailable
                                    //   'unknown'       → Generic warning (rare)
                                    $health_state = $class->get_api_state();
                                    $health_message = '';
                                    $health_color   = '#5cb85c';
                                    $health_icon    = 'fa-check-circle';
                                    switch ($health_state) {
                                        case 'full':
                                        case 'free':
                                            $health_message = 'OK';
                                            $health_color   = '#5cb85c';
                                            $health_icon    = 'fa-check-circle';
                                            break;
                                        case 'invalid_key':
                                            $health_message = 'Invalid API Key';
                                            $health_color   = '#d9534f';
                                            $health_icon    = 'fa-exclamation-triangle';
                                            break;
                                        case 'unauthorized':
                                            $health_message = 'Key not authorized for this domain';
                                            $health_color   = '#d9534f';
                                            $health_icon    = 'fa-exclamation-triangle';
                                            break;
                                        case 'api_down':
                                            $health_message = 'Warning – API temporarily unavailable';
                                            $health_color   = '#d9534f';
                                            $health_icon    = 'fa-exclamation-triangle';
                                            break;
                                        default:
                                            $health_message = 'API not responding as expected';
                                            $health_color   = '#f0ad4e';
                                            $health_icon    = 'fa-exclamation-triangle';
                                            break;
                                    }
                                    echo '<span style="font-size:1.1em; font-weight:700; color:' . esc_attr($health_color) . '; display:block; margin-top:4px;">
                                            <i class="fas ' . esc_attr($health_icon) . '"></i> ' . esc_html($health_message) . '
                                          </span>';
                                    // === API server time (June 2026): the DC API's own CST clock.
                                    // "API time (CST)" is the live value dp_api_now() returns (captured
                                    // stamp + real seconds elapsed) — what the monthly trigger judges
                                    // against; "as of last call" is the raw captured stamp. Hidden until
                                    // a stamp has been captured at least once, and guarded so a partial
                                    // apply (helper not present) can never fatal the dashboard. ===
                                    $dp_api_stamp = (string) get_option('dp_api_server_time', '');
                                    if ($dp_api_stamp !== '' && method_exists($class, 'dp_api_now')) {
                                        echo '<span style="font-size:0.9em; color:#50575e; display:block; margin-top:8px;">'
                                           . '<i class="fas fa-clock"></i> API time (Central): <strong>' . esc_html($class->dp_api_now()) . '</strong>'
                                           . '<br /><span style="color:#888;">as of last call: ' . esc_html($dp_api_stamp) . '</span>'
                                           . '</span>';
                                    }
                                    ?>
                                </div>
                                <!-- === TIER-1-status (May 2026): Subscription Level cell === -->
                                <!-- Shows the current tier resolved by dp_get_my_tier(), the
                                     billable unit count, and the raw saved_cats count when
                                     they differ. Inline diagnostic format helps both admin
                                     transparency and bug diagnosis without separate debug UI.
                                -->
                                <div style="flex:1; min-width:280px;">
                                    <strong style="font-size:1.1em; color:#337ab7;">
                                        <i class="fas fa-tachometer" style="margin-right:8px;"></i>
                                        Subscription Level:
                                    </strong>
                                    <?php
                                    // === TIER-1-status-fix (May 2026): variable is $class, not $instance ===
                                    // Template top instantiates $class = new Post_Type_Dynamic_Post.
                                    // Earlier patches referenced $instance (which doesn't exist here)
                                    // causing silent fall-through to the "Not available" branch.
                                    if (isset($class) && is_object($class)) {
                                        $sub_tier        = $class->dp_get_my_tier();
                                        $sub_units       = $class->dp_get_my_units();
                                        $sub_api_type    = $class->get_api_type();
                                        $sub_saved_cats  = get_option('saved_cats', array());
                                        $sub_raw_count   = (is_array($sub_saved_cats) && isset($sub_saved_cats[0]) && is_array($sub_saved_cats[0]))
                                                           ? count($sub_saved_cats[0])
                                                           : 0;
                                        // Color by tier importance.
                                        $tier_colors = array(
                                            'free'       => '#666666',
                                            'starter'    => '#5bc0de',
                                            'pro'        => '#5cb85c',
                                            'premium'    => '#f0ad4e',
                                            'enterprise' => '#286090',
                                        );
                                        $tier_color = isset($tier_colors[$sub_tier]) ? $tier_colors[$sub_tier] : '#666666';
                                        $tier_label = ucfirst($sub_tier);

                                        // Compose detail text. Format intentionally
                                        // exposes both billable and raw counts when
                                        // they differ — that's the diagnostic signal.
                                        if ($sub_tier === 'free') {
                                            $detail = '(' . esc_html($sub_api_type) . ')';
                                        } elseif ($sub_units === $sub_raw_count) {
                                            $detail = '(' . (int)$sub_units . ' billable ' . ($sub_units === 1 ? 'unit' : 'units') . ')';
                                        } else {
                                            // Discrepancy: show both — diagnostic signal.
                                            $detail = '(' . (int)$sub_units . ' billable units of ' . (int)$sub_raw_count . ' categories)';
                                        }
                                        // === API-HOLD-MODE (June 2026) ===
                                        // Detect the transient mismatch where the key is
                                        // recognized as Full but the tier resolved to 'free'
                                        // because units are 0 (saved_cats not yet populated —
                                        // typically on the 2nd of the month before the 11:55 PM
                                        // auto-run, or right after an upgrade before any post).
                                        // This is NOT a real Free subscription, so instead of
                                        // the confusing "Free (Full API Key)" we show a clear
                                        // hold-mode notice. Display-only; no tier logic changed.
                                        $dp_api_hold_mode = ( $sub_api_type === 'Full API Key' && $sub_tier === 'free' );
                                        ?>
                                        <?php if ( $dp_api_hold_mode ) : ?>
                                        <span style="font-size:1.0em; font-weight:700; color:#f0ad4e; display:block; margin-top:4px;">
                                            <i class="fas fa-clock"></i> API is in Hold Mode
                                        </span>
                                        <span style="font-size:0.9em; font-weight:400; color:#666; display:block; margin-top:2px;">
                                            Come back on the 3rd of the month when articles and settings update.
                                        </span>
                                        <?php else : ?>
                                        <span style="font-size:1.1em; font-weight:700; color:<?php echo esc_attr($tier_color); ?>; display:block; margin-top:4px;">
                                            <i class="fas fa-star"></i> <?php echo esc_html($tier_label); ?>
                                            <span style="font-size:0.9em; font-weight:400; color:#666;"><?php echo esc_html($detail); ?></span>
                                        </span>
                                        <?php if ($sub_tier !== 'enterprise') : ?>
                                            <!-- === TIER-4 (May 2026): make upgrade more visible === -->
                                            <a href="https://shop.service2client.com/subscribe-now/all/dynamic-content/wordpress-content-seo-plugin-m.html"
                                               target="_blank"
                                               class="button button-primary"
                                               style="margin-top:8px; padding:6px 14px; font-weight:600; background:#f0ad4e; border-color:#eea236; color:#fff !important; display:inline-block;">
                                                <i class="fas fa-arrow-up"></i> Upgrade Tier
                                            </a>
                                        <?php endif; ?>
                                        <?php endif;
                                    } else {
                                        ?>
                                        <span style="font-size:1.1em; font-weight:700; color:#999; display:block; margin-top:4px;">
                                            Not available
                                        </span>
                                        <?php
                                    }
                                    ?>
                                </div>
                            </div>
                            <button type="button" id="refreshCountsNow" class="button button-primary" style="margin-top:15px;">
                                <i class="fas fa-refresh"></i> Refresh RSS Now
                            </button>
                            <div id="status-message" class="alert alert-success" style="display:none; margin-top:10px;"></div>
                            <?php
                            // === Phase 19D-fix-β-move (May 2026): Ask Grok Status + Reset Limits ===
                            // Lives inside the Status Dashboard panel because it's operational
                            // monitoring + control surface (matches Refresh RSS Now button above
                            // and API Health indicator earlier in the panel).
                            //
                            // Renders ONLY for Full API sites. Free API admins don't have Ask
                            // Grok available, so showing them counters/reset would be confusing.
                            //
                            // Live values:
                            //   $ask_grok_used      → site monthly counter (current month)
                            //   $ask_grok_limit     → hardcoded limit from class method
                            //   $ask_grok_breaker   → 'tripped' or 'OK' based on transient
                            //
                            // Both values read once at page render. Click Reset Button to
                            // refresh — same value reads happen again after the AJAX call.
                            if ($api_type === 'Full API Key') {
                                // Pull live counter values via existing public methods on the
                                // class. The template's canonical instance is $class (created at
                                // the top of this file); $instance never existed here, so the old
                                // isset($instance) check always failed and built a redundant second
                                // object on every Full-API page load. Use $class directly, with a
                                // defensive fallback only if it is somehow unavailable.
                                $ask_grok_class_instance = (isset($class) && is_object($class))
                                    ? $class
                                    : new Post_Type_Dynamic_Post();
                                $ask_grok_used    = (int) $ask_grok_class_instance->get_ask_grok_monthly_count();
                                $ask_grok_limit   = (int) $ask_grok_class_instance->get_ask_grok_monthly_limit();
                                $ask_grok_breaker = (get_transient('dp_ask_grok_circuit_open') === 'true');
                                // === ONCE-PER-MONTH RESET CAP (May 2026) ===
                                // Read the dated reset counter to decide whether to render
                                // the Reset button as active or as a disabled button with
                                // explanation text. Cap is enforced server-side in
                                // ajax_reset_ask_grok_limits(); this is the UI mirror so
                                // the admin sees their state before clicking. Option
                                // auto-rolls every calendar month — no cron needed.
                                $ask_grok_reset_count_key = 'dp_ask_grok_reset_count_' . date('Y_m');
                                $ask_grok_resets_used     = (int) get_option($ask_grok_reset_count_key, 0);
                                $ask_grok_reset_available = ($ask_grok_resets_used < 1);
                                ?>
                                <div style="margin-top:20px; padding:15px; background:#f8f9fa; border:1px solid #d4dde8; border-radius:6px;">
                                    <strong style="font-size:1.05em; color:#337ab7; display:block; margin-bottom:10px;">
                                        <i class="fas fa-robot" style="margin-right:6px;"></i>
                                        Ask Grok Status
                                    </strong>
                                    <div style="display:flex; flex-wrap:wrap; gap:20px; align-items:center; margin-bottom:12px;">
                                        <!-- Monthly usage counter -->
                                        <div style="flex:1; min-width:240px;">
                                            <strong style="color:#1d2327;">Questions this month:</strong>
                                            <span id="dpAskGrokUsageDisplay" style="font-weight:700; color:<?php echo ($ask_grok_used >= $ask_grok_limit) ? '#d9534f' : '#286090'; ?>; margin-left:6px;">
                                                <?php echo (int) $ask_grok_used; ?> / <?php echo (int) $ask_grok_limit; ?>
                                            </span>
                                        </div>
                                        <!-- Circuit breaker state -->
                                        <div style="flex:1; min-width:200px;">
                                            <strong style="color:#1d2327;">Circuit breaker:</strong>
                                            <span id="dpAskGrokBreakerDisplay" style="font-weight:700; margin-left:6px; color:<?php echo $ask_grok_breaker ? '#d9534f' : '#5cb85c'; ?>;">
                                                <?php if ($ask_grok_breaker) { ?>
                                                    <i class="fas fa-exclamation-triangle"></i> Tripped
                                                <?php } else { ?>
                                                    <i class="fas fa-check-circle"></i> OK
                                                <?php } ?>
                                            </span>
                                        </div>
                                    </div>
                                    <button type="button" id="dpResetAskGrokButton" class="button"
                                        style="background:#f6f7f7; border-color:#cdcfd2; color:#1d2327;"
                                        title="Clear per-IP daily counters and the month-to-date site counter for the Ask Grok button. Use this between test runs or after a stuck circuit breaker.">
                                        <i class="fas fa-redo"></i> Reset Ask Grok Limits $5
                                    </button>
                                    <span id="dpResetAskGrokStatus" style="margin-left:8px; font-size:0.9em; color:#1d2327;"></span>
                                </div>
                                <script>
                                // === Phase 19D-fix-β-move (May 2026): Reset handler + live status refresh ===
                                // Two responsibilities:
                                //   (1) POST to dp_reset_ask_grok_limits AJAX action (unchanged from
                                //       original Phase 19D-fix-β, just relocated)
                                //   (2) Update the live status display (monthly count, breaker state)
                                //       on success so admin sees the reset effect immediately without
                                //       needing to refresh the whole settings page
                                //
                                // Nonce inlined via wp_create_nonce per the existing template
                                // pattern (lessons-learned from Phase 19D-fix-β-fix).
                                (function(){
                                    var btn = document.getElementById('dpResetAskGrokButton');
                                    if (!btn) { return; }
                                    var status         = document.getElementById('dpResetAskGrokStatus');
                                    var usageDisplay   = document.getElementById('dpAskGrokUsageDisplay');
                                    var breakerDisplay = document.getElementById('dpAskGrokBreakerDisplay');
                                    var nonce          = '<?php echo esc_js(wp_create_nonce("dynamic_post_nonce")); ?>';
                                    var ajaxUrl        = (typeof ajaxurl !== 'undefined') ? ajaxurl : '/wp-admin/admin-ajax.php';
                                    var monthlyLimit   = <?php echo (int) $ask_grok_limit; ?>;

                                    btn.addEventListener('click', function() {
                                        if (!confirm('Reset all Ask Grok daily and monthly counters?\n\nThis will:\n- Reset every reader\u2019s daily question counter to 0\n- Reset this month\u2019s site-wide question count to 0\n- Clear the circuit breaker if it tripped\n\nUse this for testing or after a temporary outage.')) {
                                            return;
                                        }
                                        btn.disabled = true;
                                        status.textContent = 'Resetting\u2026';
                                        status.style.color = '#1d2327';

                                        var formData = new FormData();
                                        formData.append('action', 'dp_reset_ask_grok_limits');
                                        formData.append('nonce', nonce);

                                        fetch(ajaxUrl, {
                                            method: 'POST',
                                            credentials: 'same-origin',
                                            body: formData
                                        })
                                        .then(function(r){ return r.json().then(function(d){ return { status: r.status, data: d }; }); })
                                        .then(function(resp){
                                            btn.disabled = false;
                                            if (resp.status === 200 && resp.data && resp.data.success) {
                                                status.textContent = '\u2714 ' + (resp.data.data && resp.data.data.message
                                                    ? resp.data.data.message
                                                    : 'Reset complete.');
                                                status.style.color = '#155724';
                                                // === Live update of status display ===
                                                // Reset puts monthly counter to 0 and clears
                                                // breaker. Update both visual indicators
                                                // immediately so the admin sees the reset
                                                // effect without needing a page reload.
                                                if (usageDisplay) {
                                                    usageDisplay.textContent = '0 / ' + monthlyLimit;
                                                    usageDisplay.style.color = '#286090';
                                                }
                                                if (breakerDisplay) {
                                                    breakerDisplay.innerHTML = '<i class="fas fa-check-circle"></i> OK';
                                                    breakerDisplay.style.color = '#5cb85c';
                                                }
                                            } else if (resp.status === 403) {
                                                status.textContent = 'Permission denied. Refresh the page and try again.';
                                                status.style.color = '#b32d2e';
                                            } else {
                                                var msg = (resp.data && resp.data.data)
                                                    ? resp.data.data
                                                    : 'Reset failed.';
                                                status.textContent = '\u2716 ' + msg;
                                                status.style.color = '#b32d2e';
                                            }
                                        })
                                        .catch(function(){
                                            btn.disabled = false;
                                            status.textContent = 'Could not reach the server. Please try again.';
                                            status.style.color = '#b32d2e';
                                        });
                                    });
                                })();
                                </script>
                            <?php } ?>
                        </div>
                    </div>
                    <!-- === Dynamic Content Install Panel with FULL dynamic dropdown (v8.1.1/v8.1.2 style) === -->
                    <div class="panel panel-primary">
                        <div class="panel-heading">Dynamic Content Install</div>
                        <div class="panel-body">
                            <p>Enter your Dynamic Content Key below to automatically install the complete News &amp; Tools section (pages, calculators, menu, etc.).</p>
                           
                            <div style="margin:20px 0; padding:15px; background:#f8f9fa; border:1px solid #337ab7; border-radius:4px;">
                                <div class="form-group">
                                    <label><strong>Dynamic Content Key</strong></label>
                                    <input type="text" name="dynamic_content_key" id="dynamic_content_key"
                                           value="<?php echo esc_attr(get_option('dynamic_content_key', '')); ?>"
                                           class="form-control" placeholder="Enter your DC Key here (e.g. 7F6E0B6D-860B-4F5A-93C5-6B56493ACA41)" />
                                </div>

                                <!-- === Menu Toggle === -->
                                <div class="form-group" style="margin:15px 0;">
                                    <label class="custom-control custom-checkbox">
                                        <input type="checkbox" name="dynamic_post_auto_create_menu" id="dynamic_post_auto_create_menu"
                                               class="custom-control-input" value="1" <?php checked(1, get_option('dynamic_post_auto_create_menu', 1)); ?>>
                                        <span class="custom-control-indicator"></span>
                                        <strong>Automatically create "News & Tools" menu</strong>
                                    </label>
                                </div>

                                <!-- === FULL DYNAMIC MENU DROPDOWN (lists every menu location in WordPress) === -->
                                <div class="form-group" style="margin:15px 0;">
                                    <label><strong>Where should the "News & Tools" menu be placed?</strong></label>
                                    <select name="dynamic_post_menu_placement" id="dynamic_post_menu_placement" class="form-control">
                                        <option value="new" selected>Create as new "News & Tools" menu only</option>
                                        <?php
                                        $registered_menus = get_registered_nav_menus();
                                        foreach ($registered_menus as $location => $name) {
                                            echo '<option value="' . esc_attr($location) . '">' 
                                                 . esc_html($name) . ' (append to this location)</option>';
                                        }
                                        ?>
                                    </select>
                                </div>

                                <button type="button" id="installDynamicContentBtn" class="button button-primary">
                                    <i class="fas fa-magic"></i> Install News &amp; Tools
                                </button>
                                <span id="install-status" style="margin-left:15px; font-weight:bold; color:#28a745;"></span>

                                <p class="description" style="margin-top:15px;">
                                    <strong>Tip for end users:</strong> After installing, open any post or page in the WordPress editor and look for the <strong>“Dynamic Content +”</strong> button in the toolbar. Click it to insert calculators, articles, or other Dynamic Content options anywhere on your site.
                                </p>
                            </div>
                        </div>
                    </div>
                    <div class="panel panel-primary">
                        <h3 class="panel-heading">Category Posting Settings</h3>
                        <div class="panel-body">
                            <p>Select the categories you want to display in your Blog, then click on <kbd>Post Articles</kbd> button below. If you want to display articles on a <strong>page/post</strong>, you can copy and paste the shortcode into that page. The category shortcodes will work for Free &amp; Full versions.</p>
                            <p>To display all of the selected articles on one page/post, place the shortcode <kbd>[dynamic-post]</kbd> anywhere on your site.</p>
                            <p>If you want to display articles in a post/page, copy the category shortcode ( eg. [dynamic-post cat="your_category_name"] ) and paste it in a post/page and Publish</p>
                            <p><strong>New:</strong> To show a list of videos from a category use <kbd>[dynamic-post_videos cat="tax" limit="20"]</kbd> — it displays Video Title (clickable), Date, and the embedded video.</p>
                            
                
                    <div class="table-responsive">
                        <table class="table table-striped second_options">
                        <?php
                            $category_counts = get_option('dynamic_post_category_counts', array());
                        
                            // === MIDMONTH-CATEGORY-FIX (June 2026): choose the category source.
                            // Normally we render the all-months archive
                            // (return_result_full => $json_full->shortcodelist). But a brand-new Full
                            // key created mid-month can have an EMPTY archive shortcodelist (no
                            // historical articles yet) even though the key is fully entitled. In that
                            // case the CURRENT-month call (return_result) still returns the entitled
                            // categories — the same source dp_get_entitled_units() uses to resolve the
                            // tier (e.g. "7 billable units"). When the archive is empty we fall back to
                            // the current-month shortcodelist so the paying customer sees and can select
                            // their categories immediately, instead of a misleading "API is in Hold Mode
                            // / come back on the 3rd". return_result() is 300s-cached (no extra API call)
                            // and is read directly rather than via the template's $json so it is not
                            // affected by the earlier defensive $json stubbing. Display-only: no API,
                            // tier, count, or posting logic is changed — this only decides which category
                            // rows to render. ===
                            $cps_shortcodelist = array();
                            if (isset($json_full->shortcodelist) && is_array($json_full->shortcodelist) && count($json_full->shortcodelist) > 0) {
                                $cps_shortcodelist = $json_full->shortcodelist;
                            } else {
                                $cps_current = $class->return_result();
                                if (is_object($cps_current) && isset($cps_current->shortcodelist) && is_array($cps_current->shortcodelist) && count($cps_current->shortcodelist) > 0) {
                                    $cps_shortcodelist = $cps_current->shortcodelist;
                                }
                            }

                            // Unified table: render the chosen category source (archive, or current-month fallback).
                            if (count($cps_shortcodelist) > 0) {
                                // === E-E-A-T Step 3a (June 2026): per-category reviewer dropdown data ===
                                // Eligible reviewers = WP users flagged dp_is_reviewer, plus administrators
                                // as a never-empty fallback. Current assignments live in option
                                // dp_category_reviewers (category-name => WP user-ID). UI + storage only;
                                // no email is sent here (that is Step 3b).
                                $dp_reviewer_pool = array();
                                foreach (get_users(array('meta_key' => 'dp_is_reviewer', 'meta_value' => '1', 'fields' => array('ID', 'display_name'))) as $dp_ru) {
                                    $dp_reviewer_pool[(int) $dp_ru->ID] = $dp_ru->display_name;
                                }
                                foreach (get_users(array('role' => 'administrator', 'fields' => array('ID', 'display_name'))) as $dp_ru) {
                                    if (!isset($dp_reviewer_pool[(int) $dp_ru->ID])) { $dp_reviewer_pool[(int) $dp_ru->ID] = $dp_ru->display_name; }
                                }
                                $dp_category_reviewers = get_option('dp_category_reviewers', array());
                                if (!is_array($dp_category_reviewers)) { $dp_category_reviewers = array(); }
                                echo '<thead>
                                    <tr class="info">
                                        <th>
                                            <label class="custom-control custom-checkbox">
                                                <input type="checkbox" checked id="parent" name="check-all" class="custom-control-input" value="1">
                                                <span class="custom-control-indicator"></span>Categories
                                            </label>
                                        </th>
                                        <th>Articles</th>
                                        <th>Start Date</th>
                                        <th>API</th>
                                        <th>Blog</th>
                                        <th>Reads Now</th>
                                        <th>Reads All</th>
                                        <th>Post Version</th>
                                        <th>Shortcodes</th>
                                        <th>Reviewer</th>
                                    </tr>
                                </thead>';
                            
                                foreach($cps_shortcodelist as $sc) {
                                    $key = trim($sc->category);
                                    $count_data = $category_counts[$key] ?? array('api' => 0, 'blog' => 0);
                                    $views_this_month = $class->get_category_views_this_month($key);
                                    $views_total = $class->get_category_views_total($key);
                                
                                    $has_current_article = isset($json->articlelistnewarray[$key]) && !empty($json->articlelistnewarray[$key]);
                                    $article_titles = '';
                                    if ($has_current_article) {
                                        foreach($json->articlelistnewarray[$key] as $dyc1) {
                                            $article_titles .= esc_html($dyc1->title ?? '') . '<br><br>';
                                        }
                                    } else {
                                        $article_titles = '<em>No article this month</em>';
                                    }
                                
                                    // === STRONGEST NORMALIZATION – keeps "What's New in Technology" checked ===
                                    $is_checked = false;
                                    if (is_array($saved_cats) && !empty($saved_cats)) {
                                        $key_clean = trim($key);
                                        foreach ($saved_cats as $saved) {
                                            $saved_clean = trim(strval($saved));
                                            if ($key_clean === $saved_clean || addslashes($key_clean) === $saved_clean || addslashes($saved_clean) === $key_clean) {
                                                $is_checked = true;
                                                break;
                                            }
                                        }
                                    }
                                    ?>
                                    <tr>
                                        <td>
                                            <label class="custom-control custom-checkbox">
                                                <input type="checkbox"
                                                    <?php if ($is_checked) echo ' checked'; ?>
                                                    name="<?php echo esc_attr($key); ?>"
                                                    class="child custom-control-input"
                                                    value="1">
                                                <span class="custom-control-indicator"></span><?php echo esc_html($key); ?>
                                            </label>
                                        </td>
                                        <td><?php echo wp_kses_post($article_titles); ?></td>
                                        <td><?php echo esc_html($sc->startdate ?? 'N/A'); ?></td>
                                        <td><?php echo (int)($count_data['api'] ?? 0); ?></td>
                                        <td><?php echo (int)($count_data['blog'] ?? 0); ?></td>
                                        <td><?php echo esc_html($views_this_month); ?></td>
                                        <td><?php echo esc_html($views_total); ?></td>
                                        <td>
                                            <?php
                                            if ($has_current_article) {
                                                $dyc1 = $json->articlelistnewarray[$key][0];
                                                $pversionofpost = $dyc1->version ?? 0;
                                                $pdpid = $dyc1->id ?? '';
                                                $local_ver = dp_get_local_post_version($pdpid);
                                                if ($local_ver !== false && (int)$pversionofpost > (int)$local_ver) {
                                                    echo '<span style="color:#d9534f;font-weight:bold;">Available</span>';
                                                } else {
                                                    echo esc_html($pversionofpost);
                                                }
                                            } else {
                                                echo '—';
                                            }
                                            ?>
                                        </td>
                                        <td><code>[dynamic-post cat="<?php echo esc_html($key); ?>"]</code></td>
                                        <td>
                                            <?php
                                            $dp_sel_reviewer = isset($dp_category_reviewers[$key]) ? (int) $dp_category_reviewers[$key] : 0;
                                            if (empty($dp_reviewer_pool)) {
                                                echo '<em style="color:#888;">No reviewers yet</em>';
                                            } else {
                                                echo '<select class="dp-cat-reviewer" data-cat="' . esc_attr($key) . '" style="max-width:160px;">';
                                                echo '<option value="0">&mdash; none &mdash;</option>';
                                                foreach ($dp_reviewer_pool as $dp_uid => $dp_uname) {
                                                    echo '<option value="' . (int) $dp_uid . '"' . selected($dp_sel_reviewer, (int) $dp_uid, false) . '>' . esc_html($dp_uname) . '</option>';
                                                }
                                                echo '</select>';
                                            }
                                            ?>
                                        </td>
                                    </tr>
                                    <?php
                                }
                            } else {
                                echo '<thead><tr class="info"><th>Categories</th><th>Articles</th><th>Shortcodes</th></tr></thead>';
                                // === API-HOLD-MODE (June 2026) ===
                                // When the key is Full but no articles are returned right now
                                // (typically the 2nd of the month before the 11:55 PM auto-run,
                                // or just after an upgrade), show a clear hold-mode notice
                                // instead of a bare "No articles found !" — which otherwise
                                // looks like an error. Display-only.
                                $cps_api_type = (isset($class) && is_object($class) && is_callable(array($class, 'get_api_type')))
                                    ? (string) $class->get_api_type() : '';
                                if ($cps_api_type === 'Full API Key') {
                                    echo '<tr class="warning"><td colspan="3"><center><strong>API is in Hold Mode</strong><br>Come back on the 3rd of the month when articles and settings update.</center></td></tr>';
                                } else {
                                    echo '<tr class="danger"><td colspan="3"><center>No articles found !</center></td></tr>';
                                }
                            }
                        ?>
                        </table>
                    </div>
                            <?php if (isset($cps_shortcodelist) && count($cps_shortcodelist) > 0) : ?>
                            <!-- === E-E-A-T Step 3a (June 2026): per-category reviewer controls === -->
                            <div id="dp-reviewer-controls" style="margin:10px 0; padding:10px 12px; background:#f8f9fa; border:1px solid #ddd; border-radius:4px;">
                                <strong>Article reviewers:</strong>
                                <span style="color:#50575e;">assign a WordPress reviewer per category (used later to email a review link on each new article).</span>
                                <div style="margin-top:8px;">
                                    <label>Set all to:
                                        <select id="dp-reviewer-set-all" style="max-width:180px;">
                                            <option value="">&mdash; choose &mdash;</option>
                                            <?php
                                            if (!empty($dp_reviewer_pool)) {
                                                foreach ($dp_reviewer_pool as $dp_uid => $dp_uname) {
                                                    echo '<option value="' . (int) $dp_uid . '">' . esc_html($dp_uname) . '</option>';
                                                }
                                            }
                                            ?>
                                        </select>
                                    </label>
                                    <button type="button" class="button" id="dp-reviewer-apply-all">Apply to all</button>
                                    <button type="button" class="button button-primary" id="dp-reviewer-save">Save Reviewers</button>
                                    <span id="dp-reviewer-save-status" style="margin-left:8px; color:#50575e;"></span>
                                </div>
                                <div style="margin-top:8px;">
                                    <label class="custom-control custom-checkbox">
                                        <input type="checkbox" id="dp-reviewer-digest" class="custom-control-input" value="1" <?php checked(get_option('dp_review_digest', '0'), '1'); ?>>
                                        <span class="custom-control-indicator"></span>
                                        Send one daily digest email per reviewer instead of one email per article (saved with the button above).
                                    </label>
                                </div>
                            </div>                                
                            <script>
                            (function($){
                                $(document).on('click', '#dp-reviewer-apply-all', function(){
                                    var v = $('#dp-reviewer-set-all').val();
                                    if (v === '') { return; }
                                    $('.dp-cat-reviewer').val(v);
                                });
                                $(document).on('click', '#dp-reviewer-save', function(){
                                    var $btn = $(this), map = {};
                                    $('.dp-cat-reviewer').each(function(){
                                        map[$(this).data('cat')] = parseInt($(this).val(), 10) || 0;
                                    });
                                    $btn.prop('disabled', true);
                                    $('#dp-reviewer-save-status').css('color', '#50575e').text('Saving\u2026');
                                    $.post(ajaxurl, {
                                        action: 'dp_save_category_reviewers',
                                        nonce: '<?php echo esc_js(wp_create_nonce('dynamic_post_nonce')); ?>',
                                        reviewers: JSON.stringify(map),
                                        digest: $('#dp-reviewer-digest').is(':checked') ? '1' : '0'
                                    }).done(function(r){
                                        if (r && r.success) {
                                            $('#dp-reviewer-save-status').css('color', '#2e7d32').text(r.data && r.data.message ? r.data.message : 'Saved.');
                                        } else {
                                            $('#dp-reviewer-save-status').css('color', '#b32d2e').text(r && r.data ? r.data : 'Save failed.');
                                        }
                                    }).fail(function(){
                                        $('#dp-reviewer-save-status').css('color', '#b32d2e').text('Save failed (network).');
                                    }).always(function(){
                                        $btn.prop('disabled', false);
                                    });
                                });
                            })(jQuery);
                            </script>
                            <?php endif; ?>
                            <div id="success-message" class="alert alert-success fade in alert-dismissable" role="status" aria-live="polite" aria-atomic="true"></div>
                            <div id="con-refreshButton">
                                <button type="button" id="refreshButton" class="button <?php echo esc_attr($button_color_class); ?>" data-loading-text="<i class='fas fa-refresh fa-spin'></i> Processing articles, Please wait...<strong>Refresh page to see updated columns.</strong>"> Post <?php echo esc_html(date('M')); ?></button>
                                <button type="button" id="postFromStartButton" class="button button-primary <?php echo ($api_type === 'Full API Key') ? '' : 'dynamic-post-free-gray'; ?>"
                                data-loading-text="<i class='fas fa-refresh fa-spin'></i> Posting from Start Date, please wait... This can take a few minutes.<strong> Refresh page to see updated columns.</strong>"
                                <?php echo ($api_type === 'Full API Key' && $json->message == 'Valid Licensed API Key; Articles found') ? '' : 'disabled'; ?>>
                                    Post From Start Date
                                </button>
                                <?php
                                // === PATCH 15 (May 2026): Patch 14 trial button REMOVED ===
                                // The "Try 3-Month Preview" button is gone. New direction:
                                // Free articles accumulate naturally over 4 months via the
                                // regular monthly Post button (above), with rolling-window
                                // deletion of articles older than 4 months.
                                ?>
                                <?php
                                // === PATCH 16 (May 2026): deduplicate upgrade button ===
                                // Was: two independent PHP-if blocks each  rendering
                                // the same button. The first fired on api_type==='Free API Key',
                                // the second fired on $json->message != 'Valid Licensed API Key;
                                // Articles found'. Both conditions were TRUE on Free sites,
                                // producing two identical buttons side-by-side. Now: one union
                                // conditional renders the button at most once. Truth table:
                                //   - Full API + valid articles  → no button (correct)
                                //   - Free API                  → one button (was: two)
                                //   - Invalid/expired key       → one button (unchanged)
                                ?>
                                <?php if ($api_type === 'Free API Key' || $json->message != 'Valid Licensed API Key; Articles found') { ?>
                                    <a href="https://shop.service2client.com/subscribe-now/all/dynamic-content/wordpress-content-seo-plugin-m.html" class="button button-warning" target="_blank" style="margin-left:10px;">Upgrade to Full API to use Post From Start Date + Archives</a>
                                <?php } ?>
                                <?php
                                // === Patch 19D-fix-β-move (May 2026): Reset Ask Grok Limits button RELOCATED ===
                                // The Reset button used to live here. Per design feedback (May 2026)
                                // it was moved to the Status Dashboard panel below where operational
                                // state (circuit breaker, API health, last RSS import) already lives.
                                // The Status Dashboard is the right home for monitoring/reset
                                // controls; this section is for content-action buttons like
                                // "Post Articles" and "Post From Start Date".
                                //
                                // Search for the comment "Phase 19D-fix-β-move" near the Status
                                // Dashboard panel to find the new location.
                                ?>
                            </div>
                        </div>
                    </div>
                    <?php
                        if($json->message == 'Valid Licensed API Key; Articles found')
                        { ?>
                            <div class="panel panel-primary">
                                <h3 class="panel-heading">Article Archives</h3>
                                <div class="panel-body">
                                    <p>Copy &amp; Paste the shortcode in a <strong>page/post</strong> to display articles for the specific month. Example <kbd>( eg. [dynamic-posts cat="Tax and Financial News" month="jan" year="2023"] )</kbd> You can paste multiple shortcodes anywhere on your site.</p>
                                    <div class="table-responsive">
                                        <table class="table table-striped">
                                            <thead>
                                                <tr class="info">
                                                    <th align="left">Categories</th>
                                                    <th align="left">Articles</th>
                                                    <th align="left">Shortcodes</th>
                                                </tr>
                                            </thead>
                                            <?php
                                                foreach($json->articlelistnewarray as $key=> $dyc)
                                                { ?>
                                                    <tr>
                                                        <td><?php echo esc_html($key); ?></td>
                                                        <td>
                                                            <?php
                                                                foreach($dyc as $dyc1)
                                                                {
                                                                    $ptitle = $dyc1->title;
                                                                    $particleshortcode = $dyc1->articleshortcode;
                                                                    ?>
                                                                    <?php echo esc_html($ptitle); ?><br><br>
                                                                    <?php
                                                                }
                                                            ?>
                                                        </td>
                                                        <td><code>[dynamic-posts cat="<?php echo esc_html($key); ?>" month="MONTH" year="YEAR"]</code></td>
                                                    </tr>
                                                <?php
                                                }
                                            ?>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        <?php
                        }
?>
                    <!-- === NEW: RSS Feeds Panel (moved below Article Archives) === -->
                    <!-- === TIER 2 (May 2026): RSS Feeds trial available on Free API ===
                         Was: entire RSS panel was grayed out via .dynamic-post-free-gray
                         CSS class on Free, with a yellow "RSS Feeds are a Full API feature"
                         lockout banner. After Tier 2, Free sites get a trial: 1 enabled
                         feed at a time, max 1 article per processing run. The trial is
                         permanent (no expiration), zero upstream S2C cost (RSS feeds
                         don't touch the DC API). Enforcement is BOTH frontend (visual
                         clamp on the count dropdown via JS) AND backend (validate_rss_feeds
                         in settings.php strips excess enabled flags and clamps count to 1).
                         Backend enforcement is the source of truth; frontend just makes
                         the rule visible to the admin.
                    -->
                    <div class="panel panel-primary">
                        <h3 class="panel-heading">RSS Feeds (v7.0)</h3>
                        <div class="panel-body">
                            <?php if ($is_free) : ?>
                                <!-- === TIER 2 (May 2026): trial banner replaces lockout === -->
                                <div style="margin-bottom:15px; padding:12px; background:#e3f2fd; border:1px solid #90caf9; border-radius:4px;">
                                    <p style="margin:0 0 8px 0;">
                                        <strong><i class="fas fa-flask" style="font-family:'Font Awesome 6 Free' !important; font-weight:900 !important;"></i> Free RSS Feeds Trial Active</strong>
                                        &mdash; You can enable <strong>1 feed</strong> at a time, with up to <strong>1 article per processing run</strong>.
                                        Try any RSS source (financial news, blogs, government feeds, etc.) to see how it imports into your blog.
                                    </p>
                                    <a href="https://shop.service2client.com/subscribe-now/all/dynamic-content/wordpress-content-seo-plugin-m.html"
                                       class="button button-info" target="_blank">
                                        <i class="fas fa-arrow-up" style="font-family:'Font Awesome 6 Free' !important; font-weight:900 !important;"></i> Upgrade for 5 feeds and 10 articles each
                                    </a>
                                </div>
                            <?php endif; ?>
                            <p>Turn individual feeds On/Off below. The plugin pulls current-month articles only and hot-links images (no Media Library import).</p>
                            <!-- === RSS VALIDATION FEEDBACK (May 2026, item #11) ===
                                 Renders any errors added by validate_rss_feeds() in settings.php
                                 (e.g. SSRF-blocked URLs, duplicate-source rejections, malformed
                                 URLs). settings_errors() is WordPress's standard way to surface
                                 sanitize-callback errors; without an explicit call here it never
                                 renders on a custom admin page like this one.
                                 The dp-rss-anchor div is also the scroll target on save-reload. -->
                            <div id="dp-rss-anchor" style="scroll-margin-top:60px;">
                                <?php settings_errors('dynamic_post_rss_feeds'); ?>
                            </div>
                            <!-- === NEW: Duplicate Save Changes button at top of RSS panel (v7.06) === -->
                            <button type="submit" name="submit" class="button button-primary" style="margin-bottom:20px;">Save Changes</button>
                            <?php
                            $rss_feeds = get_option('dynamic_post_rss_feeds', array());
                            $rss_freq = get_option('dynamic_post_rss_frequency', array());
                            $rss_limit = get_option('dynamic_post_rss_limit', array());
                            $rss_map = get_option('dynamic_post_rss_category_map', array());
                            $rss_enabled = get_option('dynamic_post_rss_enabled', array_fill(0, 5, 0));
                            $rss_save_local = get_option('dynamic_post_rss_save_images_locally', array_fill(0, 5, 0));
                            ?>
                            <?php
                            // === TIER-3e (May 2026): tier-aware RSS slot rendering ===
                            // Was: hardcoded 5 slots regardless of tier.
                            // Now: render only the slots the tier allows.
                            //   Free:       1
                            //   Starter:    3
                            //   Pro:        5
                            //   Premium:    8
                            //   Enterprise: -1 (rendered as 20 hard ceiling)
                            //
                            $tier_rss_cap_ui_raw = (isset($class) && is_object($class))
                                ? (int) $class->dp_get_my_cap('rss_feeds')
                                : 5;
                            if ($tier_rss_cap_ui_raw === -1)        { $tier_rss_cap_ui = 20; }
                            elseif ($tier_rss_cap_ui_raw <= 0)      { $tier_rss_cap_ui = 0; }
                            else                                     { $tier_rss_cap_ui = $tier_rss_cap_ui_raw; }
                            ?>
                            <p style="margin-bottom:15px;"><small class="text-muted">
                                Your tier allows up to <strong><?php echo (int) $tier_rss_cap_ui; ?></strong> RSS feed<?php echo ($tier_rss_cap_ui === 1 ? '' : 's'); ?>.
                            </small></p>
                            <!-- === NEW (RSS help): collapsible feed-builder note for IRS/SSA. Help text only — no posts, DB, or importer logic touched. Native <details>/<summary>, no JS; degrades to expanded if unsupported. === -->
                            <details style="margin:0 0 18px 0; border:1px solid #d6d6d6; border-radius:4px; background:#f7f9fc;">
                                <summary style="cursor:pointer; padding:10px 14px; font-weight:600; color:#1d3a5f;">Adding IRS or SSA articles (feed-builder required)</summary>
                                <div style="padding:0 14px 14px 14px; font-size:13px; line-height:1.5;">
                                    <p style="margin:8px 0;">The IRS and Social Security Administration don&rsquo;t publish a ready-made RSS feed the way the FTC and Department of Labor do, so they aren&rsquo;t in the preset list above. You can still add them using a free feed-builder that turns a web page into a feed:</p>
                                    <ol style="margin:8px 0 8px 18px; padding:0;">
                                        <li style="margin-bottom:6px;"><strong>Open a feed-builder.</strong> Go to <a href="https://feed43.com" target="_blank" rel="noopener noreferrer">feed43.com</a> (free, no account needed). For a simpler point-and-click tool, <a href="https://rss.app" target="_blank" rel="noopener noreferrer">rss.app</a> also works, though its free plan is limited to two feeds.</li>
                                        <li style="margin-bottom:6px;"><strong>Point it at the source page</strong> and generate a feed:
                                            <ul style="margin:4px 0 4px 18px;">
                                                <li>IRS Tax Tips &amp; news: <code>https://www.irs.gov/newsroom</code></li>
                                                <li>SSA press releases: <code>https://www.ssa.gov/news/press/releases/</code></li>
                                            </ul>
                                        </li>
                                        <li style="margin-bottom:6px;"><strong>Copy the generated feed URL</strong> (it ends in something like <code>.xml</code>) and <strong>paste it into a Feed URL field</strong> above. Choose your frequency and save.</li>
                                    </ol>
                                    <p style="margin:8px 0; color:#555;">Note: generated feeds are built by reading the agency&rsquo;s web page, so if the agency redesigns that page the feed can stop updating &mdash; if a month comes through empty, just regenerate it. Both agencies&rsquo; content is U.S. government work in the public domain, so you&rsquo;re free to republish it. If a feed is ever unreachable, Dynamic Post skips it that cycle and keeps your existing posts.</p>
                                </div>
                            </details>
                            <?php
                            // === TIER-3e (May 2026): warn if existing saved feeds exceed new cap ===
                            // If admin downgraded tiers and now has feeds beyond their new cap
                            // saved in WP, show a one-time visible warning. Saving will strip
                            // them per validate_rss_feeds. This warning gives admin a chance
                            // to copy the URLs elsewhere before the next save.
                            $saved_rss_count = 0;
                            if (is_array($rss_feeds)) {
                                foreach ($rss_feeds as $feed_check) {
                                    if (!empty($feed_check)) { $saved_rss_count++; }
                                }
                            }
                            if ($saved_rss_count > $tier_rss_cap_ui && $tier_rss_cap_ui > 0) :
                            ?>
                                <div class="alert alert-warning" style="margin-bottom:15px;">
                                    <strong>Heads up:</strong> You have <?php echo (int) $saved_rss_count; ?> RSS feeds saved, but your current tier only allows <?php echo (int) $tier_rss_cap_ui; ?>. The excess feeds are still active for now, but saving any settings on this page will strip the extras.
                                </div>
                            <?php endif; ?>
                            <!-- === NEW (RSS presets): verified public-domain U.S. government feeds. Datalist is referenced by each Feed URL input via list="dp_rss_presets". Field stays a free-text URL input, so validate_rss_feeds() SSRF checks and free-paste are unchanged. IRS/SSA intentionally omitted — not clean native RSS. === -->
                            <datalist id="dp_rss_presets">
                                <option value="https://www.ftc.gov/feeds/press-release-consumer-protection.xml">FTC &ndash; Consumer Protection Press Releases (scam &amp; fraud alerts)</option>
                                <option value="https://www.ftc.gov/feeds/blog-business.xml">FTC &ndash; Business Blog (compliance tips)</option>
                                <option value="https://www.dol.gov/rss/releases.xml">U.S. Dept. of Labor &ndash; News Releases</option>
                                <option value="https://www.investor.gov/introduction-investing/general-resources/news-alerts/alerts-bulletins/rss">SEC &ndash; Investor Alerts &amp; Bulletins (scam alerts &amp; investor education)</option>
                                <option value="https://www.sec.gov/news/pressreleases.rss">SEC &ndash; Press Releases (enforcement &amp; agency news)</option>
                            </datalist>
                            <div class="row">
                            <?php
                            for($i = 0; $i < $tier_rss_cap_ui; $i++){
                                $feed_url = isset($rss_feeds[$i]) ? esc_url($rss_feeds[$i]) : '';
                                $freq = isset($rss_freq[$i]) ? $rss_freq[$i] : 'monthly';
                                $limit = isset($rss_limit[$i]) ? (int)$rss_limit[$i] : 5;
                                $mapped = isset($rss_map[$feed_url]) ? $rss_map[$feed_url] : 'auto';
                                $enabled = isset($rss_enabled[$i]) ? (int)$rss_enabled[$i] : 0;
                                $save_local = isset($rss_save_local[$i]) ? (int)$rss_save_local[$i] : 0;
                            ?>
                            <div class="col-md-6">
                                <div class="panel panel-primary rss-feed-box">
                                    <div class="panel-heading">
                                        <strong>RSS Feed <?php echo esc_html($i+1); ?></strong>
                                    </div>
                                    <div class="panel-body">
                                        <div class="form-group">
                                            <label class="custom-control custom-checkbox">
                                                <input type="checkbox" name="dynamic_post_rss_enabled[<?php echo esc_attr($i); ?>]" class="custom-control-input" value="1" <?php checked(1, $enabled); ?>>
                                                <span class="custom-control-indicator"></span>
                                                Enable this RSS Feed
                                            </label>
                                        </div>
                                        <div class="form-group">
                                            <label>Feed URL</label>
                                            <input type="url" list="dp_rss_presets" name="dynamic_post_rss_feeds[<?php echo esc_attr($i); ?>]" value="<?php echo esc_url($feed_url); ?>" class="form-control" placeholder="https://example.com/feed.rss" />
                                            <small class="text-muted">Click the field to pick a verified government feed, or paste any feed URL.</small>
                                        </div>
                                        <div class="form-group">
                                            <label>Frequency</label><br>
                                            <label class="radio-inline">
                                                <input type="radio" name="dynamic_post_rss_frequency[<?php echo esc_attr($i); ?>]" value="weekly" <?php checked($freq, 'weekly'); ?>> Weekly
                                            </label>
                                            <label class="radio-inline">
                                                <input type="radio" name="dynamic_post_rss_frequency[<?php echo esc_attr($i); ?>]" value="monthly" <?php checked($freq, 'monthly'); ?>> Monthly
                                            </label>
                                        </div>
                                        <div class="form-group">
                                            <label>Max articles to post</label>
                                            <?php if ($is_free) : ?>
                                                <!-- === TIER 2 (May 2026): Free trial locks count to 1 ===
                                                     Render the dropdown as disabled with only value=1 selected.
                                                     Hidden input with the actual name guarantees the form
                                                     submits "1" even though the visible <select> is disabled
                                                     (disabled selects don't submit their value). Backend
                                                     validate_rss_feeds() clamps to 1 anyway as the source of
                                                     truth, but this visual is what the admin sees and can't
                                                     bypass without bypassing form submission entirely. -->
                                                <select class="form-control" disabled>
                                                    <option value="1" selected>1 (Free trial)</option>
                                                </select>
                                                <input type="hidden" name="dynamic_post_rss_limit[<?php echo esc_attr($i); ?>]" value="1">
                                                <small class="text-muted">Free trial &mdash; upgrade to choose up to 10 articles per feed.</small>
                                            <?php else : ?>
                                                <select name="dynamic_post_rss_limit[<?php echo esc_attr($i); ?>]" class="form-control">
                                                    <?php for($n=1; $n<=10; $n++){ ?>
                                                        <option value="<?php echo esc_attr($n); ?>" <?php selected($limit, $n); ?>><?php echo esc_html($n); ?></option>
                                                    <?php } ?>
                                                </select>
                                            <?php endif; ?>
                                        </div>
                                        <div class="form-group">
                                            <label>Map to Category</label>
                                            <select name="dynamic_post_rss_category_map[<?php echo esc_attr($feed_url); ?>]" class="form-control">
                                                <option value="auto" <?php selected($mapped, 'auto'); ?>>Auto (from domain name)</option>
                                                <?php
                                                $dynamic_cat_names = array();
                                                if (isset($json_full->shortcodelist) && is_array($json_full->shortcodelist)) {
                                                    foreach ($json_full->shortcodelist as $sc) {
                                                        if (isset($sc->category)) $dynamic_cat_names[] = $sc->category;
                                                    }
                                                } elseif (isset($json->shortcodelist) && is_array($json->shortcodelist)) {
                                                    foreach ($json->shortcodelist as $sc) {
                                                        if (isset($sc->category)) $dynamic_cat_names[] = $sc->category;
                                                    }
                                                }
                                                $dynamic_cat_names[] = 'Blog';
                                                $dynamic_cat_names = array_unique($dynamic_cat_names);
                                                $all_cats = get_categories(array('hide_empty' => false));
                                                foreach($all_cats as $cat){
                                                    if (in_array($cat->name, $dynamic_cat_names)) continue;
                                                    echo '<option value="' . esc_attr($cat->slug) . '" ' . selected($mapped, $cat->slug, false) . '>' . esc_html($cat->name) . '</option>';
                                                }
                                                ?>
                                            </select>
                                        </div>
                                        <!-- Per-feed Save images locally toggle -->
                                        <div class="form-group" style="margin-top:15px;">
                                            <label class="custom-control custom-checkbox">
                                                <input type="checkbox"
                                                       name="dynamic_post_rss_save_images_locally[<?php echo esc_attr($i); ?>]"
                                                       class="custom-control-input"
                                                       value="1"
                                                       <?php checked(1, $save_local); ?>>
                                                <span class="custom-control-indicator"></span>
                                                Save images locally for this feed
                                            </label>
                                            <p style="margin-top:5px; color:#d9534f; font-size:13px;">
                                                <strong>Warning:</strong> This can cause your site files to grow rapidly.
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <?php
                            }
                            ?>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <div class="modal fade product_view" id="terms_of_service_modal">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <a href="#" data-dismiss="modal" class="class pull-right"><i class="fas fa-times"></i></a>
                    <h3 class="modal-title">Terms of Service</h3>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-12">
                            <h4>Please read our terms of service.</h4>
                            <span>The use of this plugin is subject to the following terms of service:</span><br/><br/>
                            <ul>
                                <li>The Disclaimer at the bottom of the articles has hyperlinks to service2client.com. These hyperlinks may change without notice.</li>
                                <li>You are also agreeing to the Terms of Service for <a href="https://www.service2client.com/terms-and-conditions">Service2Client.com</a></li>
                            </ul>
                        </div>
                    </div>
                    <div class="modal-footer ng-scope">
                        <button class="btn btn-primary" id="agree">Agree</button>
                        <button class="btn btn-warning" id="disagree">Disagree</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script>
        jQuery(document).ready(function($){
                // === v9.9: open a tab from the URL hash. The "Open AoS Tab" button in the
                // AoS Content Refresh admin notice links to ...#areas-of-service; without this
                // a hash link only scrolls and never switches the Bootstrap tab. Runs on load
                // AND on hashchange, so it works whether you arrive fresh or are already on the
                // settings page on another tab. ===
                function dpOpenTabFromHash(){
                    var h = window.location.hash;
                    if (h && jQuery('.nav-tabs a[href="' + h + '"][data-toggle="tab"]').length) {
                        jQuery('.nav-tabs a[href="' + h + '"]').tab('show');
                        var pane = jQuery(h);
                        if (pane.length) { jQuery('html, body').animate({ scrollTop: pane.offset().top - 40 }, 200); }
                    }
                }
                dpOpenTabFromHash();
                jQuery(window).on('hashchange', dpOpenTabFromHash);

                // Refresh Button
                jQuery('#refreshButton').click(function(){
                var api_timeout = "<?php echo esc_js($api_timeout);?>";
                var timeout_msg = "<?php echo esc_js($timeout_msg);?>";
                if(api_timeout==true){
                    alert(timeout_msg);
                    return false;
                }else{
                    var catname = [];
                    $('.child').each(function(i,v){
                        if(this.checked)
                            catname.push(v.name);
                    });
                    if(catname.length){
                        var $this = $(this);
                        $this.button('loading');
                        jQuery.ajax({
                            type: 'POST',
                            url: "<?php echo esc_url( home_url() ) ?>/wp-admin/admin-ajax.php",
                            data : {
                                        data_catgname : catname,
                                        action : 'api_call',
                                        nonce : '<?php echo esc_js(wp_create_nonce("dynamic_post_nonce")); ?>',
                                },
                            success: function(data){
                                $this.button('reset');
                                $('#success-message').html(data).show();
                                $("#success-message").fadeTo(8000, 500).slideUp(500, function(){
                                    $("#success-message").slideUp(500);
                                });
                            }
                        });
                    }
                    else {
                        var date = new Date();
                        if (date.getDate() <= '02'){
                            alert('Dynamic Post will retrieve your articles on the 2nd at 11:55 PM CST')
                        }else{
                            alert('Please select atleast one category to retrive articles !');
                        }
                        return false;
                    }
                }
            });
            // Check API Type on load
            $.ajax({
                type: 'POST',
                url: "<?php echo esc_url( home_url() ) ?>/wp-admin/admin-ajax.php",
                data: {
                    action: 'check_api_type',
                    nonce : '<?php echo esc_js(wp_create_nonce("dynamic_post_nonce")); ?>'
                },
                success: function(data){
                    var $msg = $('.pluging-type.api-key-msg');
                    if (data.indexOf('Full API Key') !== -1) {
                        $msg.html(data.trim());
                        $msg.addClass('label label-success');
                    } else if (data.indexOf('Free API Key') !== -1) {
                        $msg.html(data.trim());
                        $msg.addClass('label label-info');
                    } else {
                        // === FRESH-INSTALL FIX (June 2026) ===
                        // The API check returns no recognized key in THREE
                        // distinct situations: (1) Terms of Service not yet
                        // accepted on a fresh install, (2) a genuinely invalid /
                        // expired key, (3) the API being down ("Unknown API
                        // response"). These must NOT share a message.
                        //   - If ToS has NOT been accepted yet -> show the
                        //     actionable next step. This is gated on the
                        //     terms_of_use option (set only after the admin
                        //     accepts + saves), NOT on the API response, so an
                        //     invalid key or API outage never shows the ToS text.
                        //   - Otherwise -> show the REAL server message
                        //     (Invalid API Key / Unknown API response), unchanged.
                        var tosAccepted = <?php echo get_option('terms_of_use') ? 'true' : 'false'; ?>;
                        if (!tosAccepted) {
                            $msg.html('Accept the Terms of Service then save');
                        } else {
                            $msg.html(data.trim());
                        }
                        $msg.addClass('label label-danger');
                    }
                },
                error: function(){
                    $('.pluging-type.api-key-msg').html('<span style="color:red">Error checking API key</span>');
                }
            });
            // Post From Start Date Button
            jQuery('#postFromStartButton').click(function(){
                console.log('=== Post From Start Date button clicked ===');
                var api_timeout = "<?php echo esc_js($api_timeout);?>";
                var timeout_msg = "<?php echo esc_js($timeout_msg);?>";
                if(api_timeout==true){
                    alert(timeout_msg);
                    return false;
                }else{
                    var catname = [];
                    $('.child').each(function(i,v){
                        if(this.checked)
                            catname.push(v.name);
                    });
                    if(catname.length){
                        var $this = $(this);
                        $this.button('loading');
                        // === CHUNKED Post From Start Date (July 2026): loop one
                        // (category, month) slice per call so a deep archive can't
                        // time out. Close the tab to stop; re-click to resume. ===
                        var dpPfsdNonce = '<?php echo esc_js(wp_create_nonce("dynamic_post_nonce")); ?>';
                        var dpPfsdUrl = "<?php echo esc_url( home_url() ) ?>/wp-admin/admin-ajax.php";
                        $('#success-message').show().html("<i class='fas fa-spinner fa-spin'></i> Starting historical import\u2026");
                        function dpRunSlice(catIndex, monthIndex){
                            jQuery.ajax({
                                type: 'POST',
                                url: dpPfsdUrl,
                                data: {
                                    action: 'api_call_from_start_date_slice',
                                    data_catgname: catname,
                                    cat_index: catIndex,
                                    month_index: monthIndex,
                                    nonce: dpPfsdNonce
                                },
                                success: function(resp){
                                    if(!resp || !resp.success || !resp.data){
                                        $this.button('reset');
                                        $("#success-message").html("<i class='fas fa-exclamation-triangle'></i> Import stopped. Click Post From Start Date again to resume.");
                                        return;
                                    }
                                    var d = resp.data;
                                    if(d.done){
                                        $this.button('reset');
                                        $("#success-message").html("<i class='fas fa-check-circle fa-3'></i> Finished: "+d.processed+" of "+d.total+" processed. Old articles retrieved and updated where newer versions exist. Check Posts->All Posts.");
                                        $("#success-message").fadeTo(9000, 500).slideUp(500, function(){ $("#success-message").slideUp(500); });
                                        return;
                                    }
                                    var pct = d.total ? Math.round((d.processed/d.total)*100) : 0;
                                    $("#success-message").html("<i class='fas fa-spinner fa-spin'></i> Importing\u2026 "+d.processed+" of "+d.total+" ("+pct+"%)"+(d.next_label ? " \u2014 next: "+d.next_label : ""));
                                    dpRunSlice(d.cat_index, d.month_index);
                                },
                                error: function(xhr, status, error){
                                    console.log('PFSD slice error:', status, error, xhr.responseText);
                                    $this.button('reset');
                                    $("#success-message").html("<i class='fas fa-exclamation-triangle'></i> Import interrupted ("+status+"). Click Post From Start Date again to resume where it left off.");
                                }
                            });
                        }
                        dpRunSlice(0, 0);
                    }
                    else {
                        alert('Please select at least one category to retrieve articles from Start Date!');
                        return false;
                    }
                }
            });
            // === PATCH 15 (May 2026): Patch 14 trial JS handler REMOVED ===
            // The #pfsdTrialButton click handler is gone (no button to bind
            // to anyway). New direction: see PATCH 15 notes elsewhere.
            jQuery("#parent").click(function(){
                jQuery(".child").prop("checked", this.checked);
            });
            jQuery('.child').click(function(){
                if (jQuery('.child:checked').length == jQuery('.child').length){
                    jQuery('#parent').prop('checked', true);
                } else {
                    jQuery('#parent').prop('checked', false);
                }
            });
            jQuery("#terms_of_use").click(function (event){
                event.preventDefault();
                jQuery('#terms_of_service_modal').modal({ show: true, backdrop: true });
            });
            jQuery("#agree").click(function (event){
                event.preventDefault();
                jQuery("#terms_of_use").prop("checked", true);
                jQuery("#terms_of_service_modal").modal("hide");
            });
            jQuery("#disagree").click(function (event){
                event.preventDefault();
                jQuery("#terms_of_use").prop("checked", false);
                jQuery("#terms_of_service_modal").modal("hide");
            });
       });
        // === TIER 1A (May 2026): v7.03 JS workaround removed ===
        // Was: gray everything in the Blog Settings wrapper, then JS-scanned
        // for the Terms of Service and Auto Posting labels 3 seconds later
        // and force-ungrayed those two rows by adding .dp-ungray-row.
        //
        // After Tier 1A Change A above, the entire wrapper is no longer
        // grayed for Free API, so there is nothing for this JS to undo.
        // The .dp-ungray-row CSS rule in the <style> block at the top of
        // this file (around line 128) is harmless if no element ever gets
        // the class - leaving it in place for now in case any other panel
        // in this template uses the same trick.
                    jQuery('#refreshCountsNow').click(function(){
                var $this = jQuery(this);
                $this.prop('disabled', true).text('Refreshing...');
                jQuery.ajax({
                    type: 'POST',
                    url: "<?php echo esc_url( home_url() ) ?>/wp-admin/admin-ajax.php",
                    data : { action : 'refresh_dynamic_post_counts' },
                    success: function(data){
                        $this.prop('disabled', false).text('Refresh Counts & RSS Now');
                        jQuery('#status-message').html(data).fadeIn().delay(4000).fadeOut();
                    }
                });
            });
            // === FIXED AJAX HANDLER – sends menu_placement (exact v8.1.1/v8.1.2 style) ===
            jQuery('#installDynamicContentBtn').click(function(){
                var $btn = jQuery(this);
                var $status = jQuery('#install-status');
                var dcKey = jQuery('#dynamic_content_key').val().trim();
                var menuPlacement = jQuery('#dynamic_post_menu_placement').val();

                if (!dcKey) {
                    $status.html('<span style="color:red;">Please enter a Dynamic Content Key</span>');
                    return;
                }
                $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Installing...');
                $status.html('<span style="color:#337ab7;">Contacting Dynamicontent.net...</span>');

                jQuery.ajax({
                    type: 'POST',
                    url: "<?php echo esc_url( home_url() ) ?>/wp-admin/admin-ajax.php",
                    data: {
                        action: 'install_dynamic_content',
                        dc_key: dcKey,
                        menu_placement: menuPlacement,   // ← this was missing
                        nonce: '<?php echo esc_js(wp_create_nonce("install_dynamic_content_nonce")); ?>'
                    },
                    success: function(response){
                        $btn.prop('disabled', false).html('<i class="fas fa-magic"></i> Install News &amp; Tools');
                        $status.html('<span style="color:green;">' + response + '</span>');
                    },
                    error: function(){
                        $btn.prop('disabled', false).html('<i class="fas fa-magic"></i> Install News &amp; Tools');
                        $status.html('<span style="color:red;">Error contacting server</span>');
                    }
                });
            });
            // === NEW v7.5: Handler for the hard-coded 9-page "Install Dynamic Content Pages" button ===
            jQuery('#installDCPagesButton').click(function(){
                var $btn = jQuery(this);
                var $status = jQuery('#status-message');
                $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Creating pages...');
                jQuery.ajax({
                    type: 'POST',
                    url: "<?php echo esc_url( home_url() ) ?>/wp-admin/admin-ajax.php",
                    data: {
                        action: 'install_dynamic_content_pages',
                        nonce: '<?php echo esc_js(wp_create_nonce("dynamic_post_nonce")); ?>'
                    },
                    success: function(response){
                        $btn.prop('disabled', false).html('Install Dynamic Content Pages');
                        if (response.success) {
                            $status.html('<span style="color:green;">' + response.data + '</span>').fadeIn().delay(6000).fadeOut();
                        } else {
                            $status.html('<span style="color:red;">' + response.data + '</span>').fadeIn();
                        }
                    },
                    error: function(){
                        $btn.prop('disabled', false).html('Install Dynamic Content Pages');
                        $status.html('<span style="color:red;">AJAX error – check browser console</span>').fadeIn();
                    }
                });
            });
            // === NEW: Grok AI Generate Article Button Handler (v8.2) ===
            jQuery('#grokGenerateBtn').on('click', function(){
                var $btn = jQuery(this);
                var prompt = jQuery('#grok_prompt').val().trim();
                var length = jQuery('#grok_length').val();
                var category = jQuery('#grok_category').val();
                var post_status = jQuery('#grok_post_status').val();
                var new_category = (category === 'create_new') ? jQuery('#grok_new_category').val().trim() : '';
                if (prompt === '') {
                    alert('Please enter a topic or prompt for Grok AI.');
                    return false;
                }
                if (category === 'create_new' && new_category === '') {
                    alert('Please enter a name for the new category.');
                    return false;
                }
                $btn.button('loading');
                jQuery.ajax({
                    type: 'POST',
                    url: "<?php echo esc_url( home_url() ) ?>/wp-admin/admin-ajax.php",
                    data: {
                        action: 'grok_generate_article',
                        prompt: prompt,
                        length: length,
                        category: category,
                        new_category: new_category,
                        post_status: post_status,
                        nonce: '<?php echo esc_js(wp_create_nonce("dynamic_post_nonce")); ?>'
                    },
                    success: function(response){
                        $btn.button('reset');
                        if (response.success) {
                            jQuery('#success-message').html('<i class="fas fa-check-circle fa-3"></i> ' + response.data.message +
                                '<br><a href="' + response.data.edit_link + '" target="_blank">Edit Article →</a>')
                                .fadeIn().delay(8000).fadeOut();
                        } else {
                            alert('Error: ' + (response.data || 'Unknown error'));
                        }
                    },
                    error: function(){
                        $btn.button('reset');
                        alert('AJAX error – please check your connection and try again.');
                    }
                });
            });
            
            // === NEW: Toggle "Create New Category" input (v8.2) ===
            jQuery('#grok_category').on('change', function(){
                if (jQuery(this).val() === 'create_new') {
                    jQuery('#grok_new_category_wrapper').slideDown(200);
                } else {
                    jQuery('#grok_new_category_wrapper').slideUp(200);
                }
            });
    </script>
</div> <!-- closes Grok tab-pane -->
<div class="clear"></div>
<!-- === CRITICAL CLOSING TAGS – This fixes the floating WordPress footer === -->
            </div> <!-- closes dp-section -->
        </div> <!-- closes wrap -->
    </div> <!-- closes main-plugin-container dynamic-post-admin -->
</div>

<!-- FLOATING PROGRESS BAR FOR LONG BULK OPERATIONS (v8.2.9) -->
<!-- Placed outside all tabs – tabs remain 100% clean -->
<!-- FIXED: Now catches ALL Save Changes buttons (including the one in Blog Settings) -->
<!-- Uses robust text detection that checks BOTH .text() and .val() -->
<div id="dp-floating-progress" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.75); z-index: 9999999; align-items: center; justify-content: center;">
    <div style="background: #fff; padding: 35px 45px; border-radius: 12px; box-shadow: 0 15px 35px rgba(0,0,0,0.3); max-width: 440px; text-align: center;">
        <div class="progress" style="height: 34px; border-radius: 8px; margin-bottom: 20px; background: #f0f0f0; overflow: hidden;">
            <div id="dp-progress-bar-inner" 
                 class="progress-bar progress-bar-striped bg-primary" 
                 role="progressbar" 
                 style="width: 100%; animation: progress-bar-stripes 1s linear infinite;"
                 aria-valuenow="100" aria-valuemin="0" aria-valuemax="100"></div>
        </div>
        <strong id="dp-progress-text" style="font-size: 18px; color: #333;">Processing…</strong>
        <p style="margin: 10px 0 0 0; color: #555; font-size: 14.5px;">Please wait</p>
    </div>
</div>

<style>
@keyframes progress-bar-stripes {
    0%   { background-position: 40px 0; }
    100% { background-position: 0 0; }
}
</style>

<script>
jQuery(document).ready(function($) {
    function showProgress(text) {
        $('#dp-progress-text').text(text);
        $('#dp-floating-progress').css('display', 'flex');
    }

    // Event delegation – catches all buttons reliably (including Blog Settings Save Changes)
    $(document).on('click', 'button, input[type="submit"], .button, .btn', function() {
        var btnText = ($(this).text() || $(this).val() || '').trim().toLowerCase();

        if (btnText.includes('post may') || 
            btnText.includes('post from start date') || 
            btnText.includes('post articles')) {
            showProgress('Processing articles…');
        } 
        else if (btnText.includes('save changes') || btnText.includes('save settings')) {
            showProgress('Saving settings…');
        }
    });

    // Hide when any AJAX finishes
    $(document).ajaxStop(function() {
        $('#dp-floating-progress').hide();
    });
});

// === AJAX click handler for Save Grok Settings button (Patch 9B, change #9, May 2026) ===
// Collects 5 form-backed field values, POSTs to the
// wp_ajax_dp_save_grok_settings endpoint that Patch 9A registered, and
// renders inline success/error feedback next to the button. NO page reload,
// NO form submission, NO interaction with WP Settings API options.php.
// 
// Why this is safe:
//   - Button is type="button" so even if jQuery never binds, the button
//     cannot accidentally submit a parent form.
//   - The 5 field selectors are explicit IDs. We do not iterate any form
//     or pull arbitrary $_POST keys server-side.
//   - Nonce is dynamic_post_nonce, matching Patch 9A's check_ajax_referer.
//   - Error path restores button state so it cannot get stuck in
//     "Saving..." on AJAX timeout/network failure.
//   - Verify Sources is intentionally NOT included here — it remains
//     transient (change #3 design).
//
// 30-second timeout: 5 update_option() calls should complete in tens of
// milliseconds. 30s is a generous ceiling that still rescues the user
// from a hanging request if WP is unresponsive.
// When "Include Sources Section" is turned OFF, also turn OFF "Verify sources".
// One-directional: turning Include Sources ON never auto-enables Verify. (2026-06-22)
jQuery('#grok_include_sources').on('change', function() {
    if (!jQuery(this).is(':checked')) {
        jQuery('#grok_verify_sources_enabled').prop('checked', false);
    }
});
// Accordion per-topic delete (2026-06-22): the X removes that line from the Article Topics box and
// the schedule view. NOT persisted until "Save & Schedule Monthly" is clicked (reload to undo).
jQuery(document).on('click', '.grok-del-topic', function(e) {
    e.preventDefault();
    var topic = (jQuery(this).attr('data-grok-topic') || '').trim();
    var $ta = jQuery('#grok_prompt');
    var lines = ($ta.val() || '').split(/\r\n|\r|\n/);
    for (var i = 0; i < lines.length; i++) {
        if (lines[i].trim() === topic) { lines.splice(i, 1); break; }
    }
    $ta.val(lines.join('\n'));
    jQuery(this).closest('li').remove();
    jQuery('#grok_sched_hint').show();
});

jQuery('#grok_save_settings_btn').on('click', function() {
    var $btn = jQuery(this);
    var $msg = jQuery('#grok_save_settings_msg');
    // Guard (2026-06-22): a scheduled monthly auto-article cannot be set to Publish Immediately —
    // a human must review sources and citations first. (One-time "Generate" is unaffected.)
    if (jQuery('#grok_monthly_recurring_enabled').is(':checked') && jQuery('#grok_post_status').val() === 'publish') {
        $msg.text('\u2716 Since a human has to review sources and citations you can not auto publish immediately, please change to draft or pending review and save again.').css('color', '#c62828').show();
        return;
    }
    var originalHtml = $btn.data('original-html') || $btn.html();
    $btn.data('original-html', originalHtml);
    $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Saving...');
    $msg.hide().removeClass();

    jQuery.ajax({
        url: ajaxurl,
        type: 'POST',
        timeout: 30000,
        data: {
            action: 'dp_save_grok_settings',
            nonce: '<?php echo esc_js(wp_create_nonce("dynamic_post_nonce")); ?>',
            grok_include_sources: jQuery('#grok_include_sources').is(':checked') ? '1' : '0',
            grok_monthly_recurring_enabled: jQuery('#grok_monthly_recurring_enabled').is(':checked') ? '1' : '0',
            grok_monthly_recurring_topic: jQuery('#grok_prompt').val(),
            grok_monthly_recurring_post_status: jQuery('#grok_post_status').val(),
            grok_max_link_age: jQuery('#grok_max_link_age').val(),
            grok_seo_keywords: jQuery('#grok_seo_keywords').val(),
            grok_autoadd_lm: jQuery('#grok_autoadd_linkmaster').is(':checked') ? '1' : '0',
            grok_lm_url: jQuery('#grok_linkmaster_url').val().trim(),
            grok_length: jQuery('#grok_length').val(),
            grok_category: jQuery('#grok_category').val(),
            grok_monthly_recurring_reviewer_uid: (jQuery('#grok_monthly_recurring_reviewer_uid').length ? jQuery('#grok_monthly_recurring_reviewer_uid').val() : '0'),
            grok_monthly_recurring_verify: jQuery('#grok_monthly_recurring_verify').is(':checked') ? '1' : '0',
            grok_preferred_source_domains: jQuery('#grok_preferred_source_domains').val(),
            grok_banned_source_domains: jQuery('#grok_banned_source_domains').val()
        },
        success: function(response) {
            $btn.prop('disabled', false).html(originalHtml);
            if (response && response.success) {
                var msgText = (response.data && response.data.message) ? response.data.message : 'Saved.';
                $msg.text('\u2713 ' + msgText).css('color', '#2e7d32').show();
                // Auto-fade the success message after 4 seconds so the
                // tab returns to a clean state for the next interaction.
                setTimeout(function() { $msg.fadeOut(400); }, 4000);
            } else {
                var errText = (response && response.data) ? response.data : 'Save failed for an unknown reason.';
                $msg.text('\u2716 ' + errText).css('color', '#c62828').show();
            }
        },
        error: function(xhr, status, error) {
            $btn.prop('disabled', false).html(originalHtml);
            var msgText = 'AJAX error - please try again.';
            if (status === 'timeout') {
                msgText = 'Save timed out. WordPress may be slow right now - try again.';
            } else if (xhr && xhr.statusText) {
                msgText = 'Save failed: ' + xhr.statusText;
            }
            $msg.text('\u2716 ' + msgText).css('color', '#c62828').show();
        }
    });
});

jQuery('#grok_generate_btn').on('click', function() {
            // 3d: the field is now a LIST (one topic per line). "Generate now" uses the FIRST non-empty line.
            var grokRaw = jQuery('#grok_prompt').val();
            var grokLines = (grokRaw || '').split(/\r\n|\r|\n/);
            var prompt = '';
            for (var gi = 0; gi < grokLines.length; gi++) {
                if (grokLines[gi].trim() !== '') { prompt = grokLines[gi].trim(); break; }
            }
            if (!prompt) {
                jQuery('#grok_error').text('Please enter at least one topic in the Article Topics box above. (Generate now uses the first line; Save & Schedule Monthly saves the whole list for the monthly run.)').show();
                return;
            }
            // === BUG FIXES (May 2026, item #16) ===
            // 1. Capture original button HTML so we can restore it on
            //    success/error (the previous code never restored the
            //    "Generate Article with Grok AI" text, leaving the button
            //    stuck displaying "Generating...").
            // 2. Use the correct button ID (#grok_generate_btn) on reset
            //    rather than the non-existent #grok_generate_button.
            // 3. Add error/timeout handlers so the spinner doesn't
            //    hang forever if Grok times out or returns non-JSON.
            var $btn = jQuery('#grok_generate_btn');
            var originalHtml = $btn.data('original-html') || $btn.html();
            $btn.data('original-html', originalHtml);
            $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Generating...');

            jQuery.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'grok_generate_article',
                    nonce: '<?php echo esc_js(wp_create_nonce("dynamic_post_nonce")); ?>',
                    prompt: prompt,
                    length: jQuery('#grok_length').val(),
                    category: jQuery('#grok_category').val(),
                    new_category: jQuery('#grok_new_category').val(),
                    post_status: jQuery('#grok_post_status').val(),
                    seo_keywords: jQuery('#grok_seo_keywords').val().trim(),
                    grok_include_sources: jQuery('#grok_include_sources').is(':checked') ? '1' : '0',
                    // === Verify Sources is transient (change #3, May 2026) ===
                    // Read from the checkbox state at click time. Backend
                    // uses this POST value, not any DB option, to decide
                    // Path A vs Path B routing and which counter to
                    // increment.
                    grok_verify_sources: jQuery('#grok_verify_sources_enabled').is(':checked') ? '1' : '0',
                    // === LM-AUTOADD-1 (May 2026): Linkmaster auto-add fields ===
                    grok_autoadd_lm:    jQuery('#grok_autoadd_linkmaster').is(':checked') ? '1' : '0',
                    grok_lm_url:        jQuery('#grok_linkmaster_url').val().trim()
                },
                timeout: 190000,   // 190 seconds (slightly longer than backend)
                success: function(response) {
                    $btn.prop('disabled', false).html(originalHtml);
                    // === GROK-DISPLAY-FIX-1 (May 2026): use existing #grok_result and #grok_error divs ===
                    // Previously this JS targeted #grok_status which DOES NOT EXIST in the template.
                    // Every wp_send_json_error from grok_generate_article was silently swallowed —
                    // including TIER-5c grace-mode messages. The actual existing display elements
                    // are #grok_result (alert-success) at line 2913 and #grok_error (alert-danger)
                    // at line 2915, both with display:none default. We now hide both before
                    // showing the appropriate one so stale content from a previous attempt clears.
                    jQuery('#grok_result').hide().empty();
                    jQuery('#grok_error').hide().empty();
                    if (response && response.success) {
                        var msg = (response.data && response.data.message) ? response.data.message : 'Article generated.';
                        var editLink = (response.data && response.data.edit_link) ? response.data.edit_link : '';
                        var html = msg;
                        if (editLink) {
                            html += ' <a href="' + editLink + '" target="_blank" class="alert-link">Edit Article →</a>';
                        }
                        jQuery('#grok_result').html(html).show();
                    } else {
                        var err = (response && response.data) ? response.data : 'Unknown error';
                        jQuery('#grok_error').html(err).show();
                    }
                },
                error: function(xhr, status, error) {
                    $btn.prop('disabled', false).html(originalHtml);
                    // === GROK-DISPLAY-FIX-1 (May 2026): same fix as success handler ===
                    jQuery('#grok_result').hide().empty();
                    var msg = 'AJAX error - please try again.';
                    if (status === 'timeout') {
                        msg = 'Grok API timed out. Try a shorter prompt or fewer sources.';
                    } else if (xhr && xhr.responseText) {
                        msg = 'Error: ' + (xhr.statusText || status);
                    }
                    jQuery('#grok_error').html(msg).show();
                }
            });
        });
</script>
<script>
// === SCROLL RESTORE AFTER RSS SAVE (May 2026, item #11) ===
// When the settings form posts to options.php and WordPress redirects back
// with ?settings-updated=true, the browser lands at the top of the page.
// Admins who paste an unsafe RSS URL and click Save will scroll past the
// validation error message and assume nothing happened. Auto-scroll the
// browser to the RSS section ONLY when (a) we just came back from a save,
// AND (b) there are validation errors to surface. No scroll on a clean
// save - admins editing non-RSS sections aren't disrupted.
jQuery(document).ready(function($){
    var cameFromSave = (window.location.search.indexOf('settings-updated=true') !== -1);
    if (!cameFromSave) return;
    var $anchor = $('#dp-rss-anchor');
    if (!$anchor.length) return;
    // The settings_errors() output, if any, renders as a child of the
    // anchor (or as a .notice / .settings-error sibling inserted by WP).
    // Look for either pattern.
    var hasErrors = $anchor.find('.notice, .settings-error, .error').length > 0
                  || $anchor.text().trim().length > 0;
    if (hasErrors) {
        // Small delay so any late-rendering WP notices land before scroll.
        setTimeout(function(){
            $anchor[0].scrollIntoView({ behavior: 'smooth', block: 'start' });
        }, 100);
    }
});
</script>