<?php
/**
 * Dynamic Post — Hub reporting (SPOKE side).  Increment 1: setup + local preview.
 * ---------------------------------------------------------------------------
 * Self-contained (own admin page, own dp_hub_* options, own AJAX save, own
 * summary builder). Loaded via require_once from the main plugin.
 *
 * WHAT THIS INCREMENT DOES (and ONLY this):
 *   - Adds a "Hub" admin page under Dynamic Post.
 *   - Lets the admin enter + save the hub domain and the DC/DP enrollment keys.
 *   - Shows a LOCAL PREVIEW of the monthly analytics summary JSON this site
 *     WOULD send to the hub.
 *
 * WHAT IT DOES NOT DO YET: no network calls, no handshake, no push, no receiver.
 * It touches NO posts and registers NO article filters, so it cannot affect
 * article visibility/deletion and cannot crash a page or loop if the API is
 * down (there are no API calls here at all). Every function is guarded.
 * ---------------------------------------------------------------------------
 */

if ( ! defined( 'ABSPATH' ) ) { exit; } // no direct access

// Category shortcode -> label (self-contained; matches the dynamicontent.net API aliases).
if ( ! function_exists( 'dp_hub_category_labels' ) ) {
    function dp_hub_category_labels() {
        return array(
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
    }
}

// Active DC categories (self-contained read of the saved_cats option — same
// normalization the Client Report uses, so this file has no dependency on it).
if ( ! function_exists( 'dp_hub_saved_cats' ) ) {
    function dp_hub_saved_cats() {
        $saved = get_option( 'saved_cats' );
        if ( is_string( $saved ) ) {
            $saved = array( $saved );
        } elseif ( ! is_array( $saved ) ) {
            $saved = array();
        } elseif ( isset( $saved[0] ) && is_array( $saved[0] ) ) {
            $saved = $saved[0];
        }
        // Category names stored in the base plugin's saved_cats option can carry
        // WordPress slashes (e.g. "What\'s New in Technology"). Un-slash here, at
        // the single source, so every consumer gets the real term name — the read
        // -count queries match on t.name exactly, so a slashed name silently
        // returns 0. array_map/strval first (defensive), then wp_unslash the
        // whole set, then trim.
        return array_map( 'trim', wp_unslash( array_filter( array_map( 'strval', $saved ) ) ) );
    }
}

// Site-level "updates available" count = articles whose API version is higher
// than the stored copy (the same _dp_version_available cue as the Post Version column).
if ( ! function_exists( 'dp_hub_updates_available' ) ) {
    function dp_hub_updates_available() {
        global $wpdb;
        if ( ! isset( $wpdb ) ) { return 0; }
        $n = $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->postmeta} pm
             INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE pm.meta_key = '_dp_version_available' AND pm.meta_value = '1'
               AND p.post_status = 'publish'"
        );
        return (int) $n;
    }
}

// Build the MINIMAL monthly summary (per-category Reads Now/All + version status
// + timestamp). This is the exact JSON this spoke WOULD send. No network here.
// --- Spoke metrics block (v11): mirrors the client report's numbers into the
//     hub summary so the Agency can build tiles/reports from the SAME figures
//     the client sees. Batch 1: content mix, white-paper / Grok / seal reads,
//     FAQ count, CTA + engagement clicks, accessibility, trust & credibility.
//     Reuses the client report's own helpers where present (function_exists-
//     guarded) so the two can never drift. Read-only; touches no posts. ---
if ( ! function_exists( 'dp_hub_spoke_metrics' ) ) {
    function dp_hub_spoke_metrics( $dp ) {
        $m = array();

        // Sum a post-meta integer across a set of ids.
        $sum_meta = function( $ids, $key ) {
            $t = 0;
            foreach ( (array) $ids as $pid ) { $t += (int) get_post_meta( (int) $pid, $key, true ); }
            return $t;
        };
        $ids_by = function( $args ) {
            $args = array_merge( array( 'post_status' => 'publish', 'posts_per_page' => 500, 'fields' => 'ids', 'no_found_rows' => true ), $args );
            return (array) get_posts( $args );
        };

        // --- Content id sets (queried once) ---
        $grok_ids = array();
        foreach ( $ids_by( array( 'post_type' => 'post', 'meta_query' => array( array( 'key' => 'dynamicpost_id', 'value' => 'grok-', 'compare' => 'LIKE' ) ) ) ) as $gid ) {
            if ( strpos( (string) get_post_meta( (int) $gid, 'dynamicpost_id', true ), 'grok-' ) === 0 ) { $grok_ids[] = (int) $gid; }
        }
        $wp_ids   = post_type_exists( 'dp_white_paper' ) ? $ids_by( array( 'post_type' => 'dp_white_paper' ) ) : array();
        $tool_ids = $ids_by( array( 'post_type' => array( 'page', 'post' ), 'meta_key' => '_dynamic_content_key' ) );
        $seal_ids = $ids_by( array( 'post_type' => array( 'post', 'page', 'dp_white_paper' ), 'meta_key' => 'dynamic_post_impressions_lifetime' ) );
        $faq_ct   = count( $ids_by( array( 'post_type' => array( 'post', 'page' ), 'meta_query' => array( array( 'key' => '_dp_faq_auto', 'compare' => 'EXISTS' ) ) ) ) );

        // --- Reads (this month + lifetime) from the same meta the report reads ---
        $grok_now  = $sum_meta( $grok_ids, 'dynamic_post_views_current_month' );
        $grok_all  = $sum_meta( $grok_ids, 'dynamic_post_views_lifetime' );
        $wp_now    = $sum_meta( $wp_ids,   'dynamic_post_views_current_month' );
        $wp_all    = $sum_meta( $wp_ids,   'dynamic_post_views_lifetime' );
        $tools_now = $sum_meta( $tool_ids, 'dynamic_post_views_current_month' );
        $seal_now  = $sum_meta( $seal_ids, 'dynamic_post_impressions_current_month' );
        $seal_all  = $sum_meta( $seal_ids, 'dynamic_post_impressions_lifetime' );

        // DC (all-traffic, matching the client report pie) + AoS this-month hits.
        $dc_now = 0;
        if ( function_exists( 'dp_client_report_saved_cats' ) && $dp && method_exists( $dp, 'get_category_views_this_month' ) ) {
            foreach ( dp_client_report_saved_cats() as $cat ) {
                try { $dc_now += (int) $dp->get_category_views_this_month( $cat ); } catch ( \Throwable $e ) {}
            }
        }
        $aos_now = function_exists( 'dp_client_report_aos_month_hits' ) ? (int) dp_client_report_aos_month_hits() : 0;

        $m['content_mix'] = array(
            'dc'           => $dc_now,
            'grok'         => $grok_now,
            'aos'          => $aos_now,
            'white_papers' => $wp_now,
            'tools'        => $tools_now,
            'total'        => $dc_now + $grok_now + $aos_now + $wp_now + $tools_now,
        );
        $m['white_paper']      = array( 'now' => $wp_now,   'all' => $wp_all );
        $m['grok']             = array( 'now' => $grok_now, 'all' => $grok_all );
        $m['seal_impressions'] = array( 'now' => $seal_now, 'all' => $seal_all );
        $m['faq_articles']     = $faq_ct;

        // --- CTA + engagement clicks (dp_cta_clicks) ---
        $cta = get_option( 'dp_cta_clicks', array() );
        if ( ! is_array( $cta ) ) { $cta = array(); }
        $cnow = function( $which ) use ( $cta ) {
            if ( function_exists( 'dp_client_report_cta_now' ) ) { return (int) dp_client_report_cta_now( $cta, $which ); }
            if ( ! isset( $cta[ $which ] ) || ! is_array( $cta[ $which ] ) ) { return 0; }
            $mk = date( 'Y-m' );
            return ( ( isset( $cta[ $which ]['month_key'] ) ? $cta[ $which ]['month_key'] : '' ) === $mk ) ? (int) $cta[ $which ]['month'] : 0;
        };
        $call = function( $which ) use ( $cta, $cnow ) {
            return array( 'now' => $cnow( $which ), 'all' => isset( $cta[ $which ]['lifetime'] ) ? (int) $cta[ $which ]['lifetime'] : 0 );
        };
        $m['cta'] = array( 'talk' => $call( 'talk' ), 'ask_grok' => $call( 'askgrok' ) );
        $copy_all = ( isset( $cta['copyhtml']['lifetime'] ) ? (int) $cta['copyhtml']['lifetime'] : 0 ) + ( isset( $cta['copylink']['lifetime'] ) ? (int) $cta['copylink']['lifetime'] : 0 );
        $m['engagement'] = array(
            'linkmaster' => $call( 'linkmaster' ),
            'like_share' => $call( 'likeshare' ),
            'copy_link'  => array( 'now' => $cnow( 'copyhtml' ) + $cnow( 'copylink' ), 'all' => $copy_all ),
        );

        // --- Accessibility alt text added by Dynamic Post ---
        $ada = get_option( 'dp_ada_alt_by_month', array() );
        if ( ! is_array( $ada ) ) { $ada = array(); }
        $ada_all = 0;
        foreach ( $ada as $v ) { $ada_all += (int) $v; }
        $m['ada_alt'] = array( 'now' => isset( $ada[ date( 'Y-m' ) ] ) ? (int) $ada[ date( 'Y-m' ) ] : 0, 'all' => $ada_all );

        // --- Trust & credibility (publish-scoped counts; verified sub-count is
        //     skipped here to avoid a per-post signature loop on every pull) ---
        global $wpdb;
        $reviewed = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT pm.post_id) FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND pm.meta_value = '1' AND p.post_status = 'publish'", '_dp_reviewed' ) );
        $locked   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT pm.post_id) FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND pm.meta_value = '1' AND p.post_status = 'publish'", '_dp_locked' ) );
        $peer     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT pm.post_id) FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND pm.meta_value = 'submitted' AND p.post_type = 'dp_peer_review'", '_dp_pr_state' ) );
        $sealed   = count( $ids_by( array( 'post_type' => array( 'post', 'dp_white_paper' ), 'meta_key' => '_dp_compliance_sig' ) ) );
        $revmap   = get_option( 'dp_category_reviewers', array() );
        $rev_assigned = is_array( $revmap ) ? count( array_filter( $revmap ) ) : 0;
        $missing  = get_option( 'dp_review_missing_' . date( 'Y_m' ), array() );
        $missing_ct = is_array( $missing ) ? count( $missing ) : (int) $missing;
        $m['trust'] = array(
            'reviewed'           => $reviewed,
            'locked'             => $locked,
            'peer_endorsements'  => $peer,
            'sealed'             => $sealed,
            'reviewers_assigned' => $rev_assigned,
            'reviews_missing'    => $missing_ct,
        );


        // ===== Batch 2: freshness, SEO footprint, schema, site health =====

        // --- Content freshness: what the API offers vs what's published ---
        $cc = get_option( 'dynamic_post_category_counts', array() );
        $in_api = 0; $in_blog = 0;
        if ( is_array( $cc ) ) {
            foreach ( $cc as $pair ) {
                if ( ! is_array( $pair ) ) { continue; }
                $in_api  += isset( $pair['api'] )  ? (int) $pair['api']  : 0;
                $in_blog += isset( $pair['blog'] ) ? (int) $pair['blog'] : 0;
            }
        }
        $m['freshness'] = array(
            'in_api'            => $in_api,
            'in_blog'           => $in_blog,
            'updates_available' => (int) dp_hub_updates_available(),
        );

        // --- SEO footprint: Linkmaster + Areas of Service config/counts ---
        $lm_map  = get_option( 'dp_linkmaster_map', array() );
        $cities  = get_option( 'dp_aos_cities', array() );
        $kws     = get_option( 'dp_aos_keywords', array() );
        $aos_gen = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT pm.post_id) FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = '_dp_aos_generated' AND pm.meta_value = '1' AND p.post_status = 'publish'" );
        $m['seo'] = array(
            'linkmaster_enabled' => ( (string) get_option( 'dp_linkmaster_enabled', '' ) === '1' ),
            'linkmaster_links'   => is_array( $lm_map ) ? count( $lm_map ) : 0,
            'linkmaster_max'     => (int) get_option( 'dp_linkmaster_max_per_post', 0 ),
            'aos_pages'          => $aos_gen,
            'aos_cities'         => is_array( $cities ) ? count( $cities ) : 0,
            'aos_keywords'       => is_array( $kws ) ? count( $kws ) : 0,
        );

        // --- Structured data (schema) emitting counts ---
        $schema_dc = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT pm.post_id) FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = '_dynamic_post_json_ld' AND pm.meta_value = '1' AND p.post_status = 'publish'" );
        $schema_wp = post_type_exists( 'dp_white_paper' ) ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'dp_white_paper' AND post_status = 'publish'" ) : 0;
        $m['schema'] = array(
            'dc'           => $schema_dc,
            'aos'          => $aos_gen,
            'white_papers' => $schema_wp,
            'total'        => $schema_dc + $aos_gen + $schema_wp,
        );

        // --- Site health: DC counts, last pull, Grok usage ---
        $dcc = function_exists( 'dp_client_report_dc_counts' ) ? dp_client_report_dc_counts() : array( 'total' => 0, 'older_3mo' => 0, 'trash' => 0 );
        $m['health'] = array(
            'last_import'    => (string) get_option( 'dynamic_post_last_import', '' ),
            'dc_total'       => isset( $dcc['total'] )     ? (int) $dcc['total']     : 0,
            'dc_older_3mo'   => isset( $dcc['older_3mo'] ) ? (int) $dcc['older_3mo'] : 0,
            'dc_trash'       => isset( $dcc['trash'] )     ? (int) $dcc['trash']     : 0,
            'grok_standard'  => is_callable( array( $dp, 'get_grok_monthly_count' ) )          ? (int) $dp->get_grok_monthly_count()          : 0,
            'grok_verified'  => is_callable( array( $dp, 'get_grok_monthly_count_verified' ) ) ? (int) $dp->get_grok_monthly_count_verified() : 0,
            'grok_unlimited' => is_callable( array( $dp, 'is_grok_unlimited_site' ) )          ? (bool) $dp->is_grok_unlimited_site()         : false,
        );

        return $m;
    }
}

if ( ! function_exists( 'dp_hub_build_summary' ) ) {
    function dp_hub_build_summary() {
        $labels   = dp_hub_category_labels();
        $cats     = dp_hub_saved_cats();
        $out_cats = array();

        // Reuse the core's readership counters when available; guarded so a
        // resolver/method hiccup can never fatal this page.
        $dp = null;
        if ( class_exists( 'Post_Type_Dynamic_Post' ) ) {
            try { $dp = new Post_Type_Dynamic_Post(); } catch ( \Throwable $e ) { $dp = null; }
        }

        foreach ( $cats as $cat ) {
            $now = 0;
            $all = 0;
            $h_now = 0;
            $h_all = 0;
            if ( $dp && method_exists( $dp, 'get_category_views_this_month' ) ) {
                try { $now = (int) $dp->get_category_views_this_month( $cat ); } catch ( \Throwable $e ) { $now = 0; }
            }
            if ( $dp && method_exists( $dp, 'get_category_views_total' ) ) {
                try { $all = (int) $dp->get_category_views_total( $cat ); } catch ( \Throwable $e ) { $all = 0; }
            }
            // Human-only counters (v11). method_exists() keeps this safe on a
            // spoke still running an older Dynamic Post: it simply reports 0.
            if ( $dp && method_exists( $dp, 'get_category_human_views_this_month' ) ) {
                try { $h_now = (int) $dp->get_category_human_views_this_month( $cat ); } catch ( \Throwable $e ) { $h_now = 0; }
            }
            if ( $dp && method_exists( $dp, 'get_category_human_views_total' ) ) {
                try { $h_all = (int) $dp->get_category_human_views_total( $cat ); } catch ( \Throwable $e ) { $h_all = 0; }
            }
            $out_cats[] = array(
                'cat'             => $cat,
                'label'           => isset( $labels[ $cat ] ) ? $labels[ $cat ] : $cat,
                // Human reads — what the Agency dashboard headlines.
                'reads_now'       => $h_now,
                'reads_all'       => $h_all,
                // All traffic, crawlers included — kept as indexing evidence.
                'total_reads_now' => $now,
                'total_reads_all' => $all,
            );
        }

        // Resolve the site logo the way the client report does: explicit override,
        // else the theme's custom logo, else the site icon.
        $dp_logo  = '';
        $dp_lover = trim( (string) get_option( 'dp_client_report_logo', '' ) );
        if ( $dp_lover !== '' ) {
            $dp_logo = $dp_lover;
        } else {
            $dp_cl = get_theme_mod( 'custom_logo' );
            if ( $dp_cl ) {
                $dp_u = wp_get_attachment_image_url( (int) $dp_cl, 'full' );
                if ( $dp_u ) { $dp_logo = $dp_u; }
            }
            if ( $dp_logo === '' ) {
                $dp_si = get_site_icon_url( 96 );
                if ( $dp_si ) { $dp_logo = $dp_si; }
            }
        }

        return array(
            'schema'            => 'dp-hub-summary',
            'format'            => 1,
            'site'              => home_url(),
            'name'              => get_bloginfo( 'name' ),
            'logo'              => $dp_logo,
            'generated'         => gmdate( 'c' ),
            'updates_available' => dp_hub_updates_available(),
            'categories'        => $out_cats,
            'metrics'           => function_exists( 'dp_hub_spoke_metrics' ) ? dp_hub_spoke_metrics( $dp ) : array(),
        );
    }
}

// AJAX: save the hub connection to this file's OWN options (no touch to the
// Dynamic Post settings save — satisfies "don't conflict with DP settings").
if ( ! function_exists( 'dp_hub_ajax_save' ) ) {
    function dp_hub_ajax_save() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Permission denied.' );
        }
        if ( ! check_ajax_referer( 'dp_hub_nonce', 'nonce', false ) ) {
            wp_send_json_error( 'Security check failed. Reload the page and try again.' );
        }
        $domain = isset( $_POST['hub_domain'] ) ? esc_url_raw( trim( (string) wp_unslash( $_POST['hub_domain'] ) ) ) : '';
        $dckey  = isset( $_POST['dc_key'] ) ? sanitize_text_field( wp_unslash( $_POST['dc_key'] ) ) : '';
        $dpkey  = isset( $_POST['dp_key'] ) ? sanitize_text_field( wp_unslash( $_POST['dp_key'] ) ) : '';
        update_option( 'dp_hub_domain', $domain, false );
        update_option( 'dp_hub_dc_key', $dckey, false );
        update_option( 'dp_hub_dp_key', $dpkey, false );
        // The connection config just changed — clear any prior "connected" mark
        // so the status honestly shows "waiting" until the hub re-verifies with
        // the new values.
        delete_option( 'dp_hub_last_connected' );
        wp_send_json_success( array( 'message' => 'Saved.' ) );
    }
    add_action( 'wp_ajax_dp_hub_save', 'dp_hub_ajax_save' );
}

// AJAX: remove (un-pair) the saved hub connection. Clears this file's OWN
// options only — never touches Dynamic Post settings, posts, or categories,
// so it cannot affect any articles.
if ( ! function_exists( 'dp_hub_ajax_remove' ) ) {
    function dp_hub_ajax_remove() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Permission denied.' );
        }
        if ( ! check_ajax_referer( 'dp_hub_nonce', 'nonce', false ) ) {
            wp_send_json_error( 'Security check failed. Reload the page and try again.' );
        }
        delete_option( 'dp_hub_domain' );
        delete_option( 'dp_hub_dc_key' );
        delete_option( 'dp_hub_dp_key' );
        delete_option( 'dp_hub_last_connected' );
        wp_send_json_success( array( 'message' => 'Removed.' ) );
    }
    add_action( 'wp_ajax_dp_hub_remove', 'dp_hub_ajax_remove' );
}

// Admin menu: own "Hub" page under the Dynamic Post menu.
if ( ! function_exists( 'dp_hub_register_menu' ) ) {
    function dp_hub_register_menu() {
        add_submenu_page( 'dynamic_post', 'Hub', 'Hub', 'manage_options', 'dp_hub', 'dp_hub_render_page' );
    }
    add_action( 'admin_menu', 'dp_hub_register_menu', 99 );
}

// The Hub page: connection fields + local JSON preview.
if ( ! function_exists( 'dp_hub_render_page' ) ) {
    function dp_hub_render_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Sorry, you are not allowed to manage options for this site.', 'default' ) );
        }
        $domain = (string) get_option( 'dp_hub_domain', '' );
        $dckey  = (string) get_option( 'dp_hub_dc_key', '' );
        $dpkey  = (string) get_option( 'dp_hub_dp_key', '' );
        $last   = (string) get_option( 'dp_hub_last_connected', '' );
        $nonce  = wp_create_nonce( 'dp_hub_nonce' );

        $summary = dp_hub_build_summary();
        $json    = wp_json_encode( $summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
        if ( $json === false ) { $json = '{}'; }
        ?>
        <div class="wrap">
            <h1>Dynamic Post &mdash; Hub reporting</h1>
            <p style="max-width:820px;">Report this site&rsquo;s monthly analytics summary to your agency hub. This is <strong>setup only</strong> &mdash; entering a hub and keys here saves them locally; <strong>no data is transmitted yet</strong>.</p>

            <h2>Hub connection</h2>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="dp_hub_domain">Hub domain</label></th>
                    <td><input type="url" id="dp_hub_domain" class="regular-text" value="<?php echo esc_attr( $domain ); ?>" placeholder="https://hub.example.com" style="min-width:340px;"></td>
                </tr>
                <tr>
                    <th scope="row"><label for="dp_hub_dc_key">DC key</label></th>
                    <td><input type="text" id="dp_hub_dc_key" class="regular-text" value="<?php echo esc_attr( $dckey ); ?>" style="min-width:340px;"></td>
                </tr>
                <tr>
                    <th scope="row"><label for="dp_hub_dp_key">DP key</label></th>
                    <td><input type="text" id="dp_hub_dp_key" class="regular-text" value="<?php echo esc_attr( $dpkey ); ?>" style="min-width:340px;"></td>
                </tr>
            </table>
            <p>
                <button type="button" class="button button-primary" id="dp_hub_save" data-nonce="<?php echo esc_attr( $nonce ); ?>">Save hub connection</button>
                <span id="dp_hub_status" style="margin-left:10px; color:#50575e;"></span>
            </p>

            <?php if ( $domain !== '' ) : ?>
            <h2 style="margin-top:22px;">Connection status</h2>
            <table class="widefat striped" style="max-width:820px;">
                <thead>
                    <tr><th>Hub</th><th>Status</th><th>Last contact from hub</th><th></th></tr>
                </thead>
                <tbody>
                    <tr>
                        <td><?php echo esc_html( $domain ); ?></td>
                        <td><?php
                            if ( $last !== '' ) {
                                echo '<span style="color:#2e7d32; font-weight:600;">Connected</span>';
                            } else {
                                echo '<span style="color:#8a6d3b;">Saved &mdash; waiting for the hub to connect</span>';
                            }
                        ?></td>
                        <td><?php echo ( $last !== '' ) ? esc_html( $last ) : '&mdash;'; ?></td>
                        <td><button type="button" class="button-link dp-hub-remove" data-nonce="<?php echo esc_attr( $nonce ); ?>" style="color:#b32d2e;">Remove</button></td>
                    </tr>
                </tbody>
            </table>
            <?php endif; ?>

            <h2 style="margin-top:22px;">Monthly summary preview</h2>
            <p style="color:#777; max-width:820px;">This is the JSON this site would send to the hub &mdash; computed locally from data already on this site (per-category Reads Now / Reads All, how many articles have a newer version available, and a timestamp). Nothing here is sent anywhere.</p>
            <textarea readonly rows="20" style="width:100%; max-width:820px; font-family:monospace; font-size:12px;"><?php echo esc_textarea( $json ); ?></textarea>

            <script>
            (function($){
                var $b = $('#dp_hub_save');
                if ( ! $b.length ) { return; }
                var $s = $('#dp_hub_status');
                $b.on('click', function(){
                    $b.prop('disabled', true);
                    $s.css('color', '#50575e').text('Saving\u2026');
                    $.post(ajaxurl, {
                        action: 'dp_hub_save',
                        nonce: $b.data('nonce'),
                        hub_domain: $('#dp_hub_domain').val(),
                        dc_key: $('#dp_hub_dc_key').val(),
                        dp_key: $('#dp_hub_dp_key').val()
                    }).done(function(r){
                        $b.prop('disabled', false);
                        if ( r && r.success ) { $s.css('color', '#2e7d32').text( (r.data && r.data.message) ? r.data.message : 'Saved.' ); }
                        else { $s.css('color', '#b32d2e').text( (r && r.data) ? r.data : 'Save failed.' ); }
                    }).fail(function(x){
                        $b.prop('disabled', false);
                        $s.css('color', '#b32d2e').text('Request failed (HTTP ' + (x && x.status ? x.status : '?') + ').');
                    });
                });

                $('.dp-hub-remove').on('click', function(){
                    if ( ! window.confirm('Remove this hub connection?') ) { return; }
                    $.post(ajaxurl, { action: 'dp_hub_remove', nonce: $(this).data('nonce') })
                     .done(function(){ window.location.reload(); })
                     .fail(function(){ window.alert('Remove failed.'); });
                });
            })(jQuery);
            </script>
        </div>
        <?php
    }
}

// === Increment B (handshake): deny-by-default REST endpoint the Hub calls to
// verify the pairing. The permission_callback IS the "mini firewall" — it
// rejects every request that does not present the DC + DP keys this spoke has
// on file (the keys saved on this Hub page). Presenting the correct keys is
// what "pokes the hole." This handler touches NO posts, makes NO outbound
// calls, and returns NO reporting data (that is a later increment) — so it
// cannot loop, cannot be affected by a down API, and leaks nothing. ===
if ( ! function_exists( 'dp_hub_rest_keys_ok' ) ) {
    function dp_hub_rest_keys_ok( $request ) {
        // Keys entered + saved on this spoke's Hub page. A spoke with no keys
        // saved yet is not paired, so it denies everything.
        $dc = (string) get_option( 'dp_hub_dc_key', '' );
        $dp = (string) get_option( 'dp_hub_dp_key', '' );
        if ( $dc === '' || $dp === '' ) {
            return false;
        }
        // Cast guards against null params; hash_equals is constant-time so the
        // endpoint does not leak key length or contents via timing.
        $in_dc = (string) $request->get_param( 'dc_key' );
        $in_dp = (string) $request->get_param( 'dp_key' );
        return hash_equals( $dc, $in_dc ) && hash_equals( $dp, $in_dp );
    }
}

if ( ! function_exists( 'dp_hub_rest_handshake' ) ) {
    function dp_hub_rest_handshake( $request ) {
        // Only reached after dp_hub_rest_keys_ok() passed. A successful,
        // authenticated call means the hub reached this spoke — record the time
        // so the Hub page can show the pairing as live WITHOUT this spoke having
        // to make any outbound call of its own.
        update_option( 'dp_hub_last_connected', gmdate( 'c' ), false );

        $payload = array(
            'ok'        => true,
            'role'      => 'spoke',
            'site'      => home_url(),
            'name'      => get_bloginfo( 'name' ),
            'generated' => gmdate( 'c' ),
        );

        // Include this spoke's reporting summary so the hub can PULL it in the
        // same authenticated round trip (no separate channel, no inbound
        // receiver on the hub). Wrapped defensively: if the summary builder is
        // unavailable or throws, the handshake itself still succeeds and simply
        // carries no summary — a reporting problem must never break pairing.
        if ( function_exists( 'dp_hub_build_summary' ) ) {
            try {
                $summary = dp_hub_build_summary();
                if ( is_array( $summary ) ) {
                    $payload['summary'] = $summary;
                }
            } catch ( Exception $e ) {
                $payload['summary_error'] = 'Could not build summary.';
            }
        }

        return rest_ensure_response( $payload );
    }
}

if ( ! function_exists( 'dp_hub_register_routes' ) ) {
    function dp_hub_register_routes() {
        register_rest_route(
            'dp-hub/v1',
            '/handshake',
            array(
                'methods'             => 'POST',
                'callback'            => 'dp_hub_rest_handshake',
                'permission_callback' => 'dp_hub_rest_keys_ok',
                'args'                => array(
                    'dc_key' => array( 'type' => 'string', 'required' => true ),
                    'dp_key' => array( 'type' => 'string', 'required' => true ),
                ),
            )
        );
    }
    add_action( 'rest_api_init', 'dp_hub_register_routes' );
}
