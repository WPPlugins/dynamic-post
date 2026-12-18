<?php
/**
 * Dynamic Post — Client Report  (Agency C1)
 * ---------------------------------------------------------------------------
 * Own admin page (Memory Scan pattern) under the Dynamic Post menu, so the UI
 * adds NOTHING to the heavy settings-page render. A tiny front-end recorder
 * (template_redirect) also runs on all requests to capture White Paper and
 * Grok-article page hits.
 *
 * Increment 1  : per-category READERSHIP summary (Reads Now / Reads All).
 * Increment 1b : Top articles by 90-day views (PVTRACKER).
 * Increment 1b+: Site Health snapshot (mirrors the DP Health tab).
 * Increment A  : White Paper page hits (Reads Now / Reads All).
 * Increment B  : Grok-article page hits (Reads Now / Reads All).
 * Increment D  : FAQ report (articles that contain an FAQ + their reads).
 * Plus a "Send report now" button that emails the whole report.
 *
 * SAFETY (per project coding rules):
 *   - Reads ONLY local data; makes NO API calls, so it is API-down-safe by
 *     construction and cannot loop (all scans are hard-bounded to 300 posts).
 *   - The front-end recorder only WRITES view-count meta. It cannot make any
 *     article invisible and cannot delete anything.
 *   - It does NOT double-count: DC articles stay with the plugin's own
 *     increment_dynamic_post_views(); AoS pages stay with PVTRACKER; this
 *     recorder handles ONLY White Papers and Grok posts (and explicitly skips
 *     any post carrying the DC JSON-LD flag).
 *   - White Paper / Grok reads use the SAME dynamic_post_views_* meta the DC
 *     counter uses, so the numbers are consistent. The DC category getters
 *     filter on _dynamic_post_json_ld, so those totals are unaffected.
 *   - DC article COUNTS in Site Health read the same READ-ONLY legacy alias
 *     meta keys the plugin already uses (dynamicpost_id + two legacy typo keys),
 *     so the counts MATCH the DP Health tab. Those keys are only ever READ.
 *   - All functions are dp_client_report_* prefixed and function_exists-guarded.
 * ---------------------------------------------------------------------------
 */

if ( ! defined( 'ABSPATH' ) ) { exit; } // no direct access


// --- Self-contained helpers (NO dependency on the plugin core, so this file is a
//     safe single-file drop and can never crash a page if core edits are absent). ---
if ( ! defined( 'DP_CLIENT_REPORT_BOT_REGEX' ) ) {
    define( 'DP_CLIENT_REPORT_BOT_REGEX', '/(bot|spider|crawl|slurp|google|bing|yandex|baidu|duckduck|facebookexternalhit|ahrefs|semrush|mj12|petal|seznam|pinterest|headless|python-requests|curl|wget|monitor|uptime|go-http|okhttp)/i' );
}
if ( ! function_exists( 'dp_client_report_seen_today' ) ) {
    // Per-visitor-per-day dedup so refreshes/double-clicks don't inflate counts.
    // No raw IP is stored — a salted, daily-rotating truncated hash in a 24h transient.
    function dp_client_report_seen_today( $post_id, $bucket ) {
        $post_id = (int) $post_id;
        if ( $post_id <= 0 ) { return false; }
        $ua   = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';
        $ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '';
        $day  = date( 'Y-m-d' );
        $salt = function_exists( 'wp_salt' ) ? wp_salt( 'nonce' ) : 'dp_client_report';
        $hash = substr( md5( $day . '|' . $ip . '|' . $ua . '|' . $salt ), 0, 16 );
        $key  = 'dp_crseen_' . preg_replace( '/[^a-z0-9]/', '', (string) $bucket ) . '_' . $post_id . '_' . $hash;
        if ( get_transient( $key ) ) { return true; }
        set_transient( $key, 1, DAY_IN_SECONDS );
        return false;
    }
}

// --- Menu: add a "Client Report" submenu under the Dynamic Post menu ---
if ( ! function_exists( 'dp_client_report_register_menu' ) ) {
    function dp_client_report_register_menu() {
        add_submenu_page(
            'dynamic_post',
            'Client Report',
            'Client Report',
            'manage_options',
            'dp_client_report',
            'dp_client_report_render_page'
        );
    }
    add_action( 'admin_menu', 'dp_client_report_register_menu', 99 );
}

// --- Front-end recorder: count White Paper + Grok page hits (Reads Now/All). ---
if ( ! function_exists( 'dp_client_report_record_view' ) ) {
    function dp_client_report_record_view() {
      try {
        if ( ! is_singular() ) { return; }
        $pid = (int) get_queried_object_id();
        if ( $pid <= 0 ) { return; }

        // Only two content types are handled here. DC articles are counted by the
        // plugin's own increment_dynamic_post_views(); AoS pages by PVTRACKER.
        $ptype = get_post_type( $pid );
        $track = false;
        if ( $ptype === 'dp_white_paper' ) {
            $track = true;
        } elseif ( $ptype === 'post' ) {
            $dpid = (string) get_post_meta( $pid, 'dynamicpost_id', true );
            // Grok articles carry dynamicpost_id 'grok-{id}'. Belt-and-suspenders:
            // skip any post that also has the DC JSON-LD flag (already DC-counted).
            if ( strpos( $dpid, 'grok-' ) === 0
                && get_post_meta( $pid, '_dynamic_post_json_ld', true ) !== '1' ) {
                $track = true;
            }
        }
        // DC "News & Tools" installed pages (calculators/tools) are marked with
        // _dynamic_content_key by the DC install and are counted by no other recorder.
        // (Monthly DC articles carry dynamicpost_id + JSON-LD, NOT this key, so no overlap.)
        if ( ! $track
            && (string) get_post_meta( $pid, '_dynamic_content_key', true ) !== ''
            && get_post_meta( $pid, '_dynamic_post_json_ld', true ) !== '1' ) {
            $track = true;
        }

        if ( ! $track ) { return; }

        // Bot filter — reuse PVTRACKER's exact regex when available. Empty UA
        // (curl/wget/scripts) is treated as a bot.
        $ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';
        if ( $ua === '' ) { return; }
        if ( preg_match( DP_CLIENT_REPORT_BOT_REGEX, $ua ) ) { return; }

        // Skip logged-in editors so self-views don't pollute the counts.
        if ( is_user_logged_in() && current_user_can( 'edit_posts' ) ) { return; }

        // Per-visitor-per-day dedup (shared with PVTRACKER) so refreshes don't inflate.
        if ( dp_client_report_seen_today( $pid, 'view' ) ) { return; }

        // Increment the same Reads Now / Reads All meta the DC counter uses.
        $lifetime = (int) get_post_meta( $pid, 'dynamic_post_views_lifetime', true );
        update_post_meta( $pid, 'dynamic_post_views_lifetime', $lifetime + 1 );

        $cur_month_key = date( 'Y-m' );
        $stored_month  = get_post_meta( $pid, 'dynamic_post_views_month_key', true );
        if ( $stored_month !== $cur_month_key ) {
            update_post_meta( $pid, 'dynamic_post_views_month_key', $cur_month_key );
            update_post_meta( $pid, 'dynamic_post_views_current_month', 1 );
        } else {
            $current = (int) get_post_meta( $pid, 'dynamic_post_views_current_month', true );
            update_post_meta( $pid, 'dynamic_post_views_current_month', $current + 1 );
        }
      } catch ( \Throwable $e ) {
        // A view counter must NEVER crash a page.
      }
    }
    add_action( 'template_redirect', 'dp_client_report_record_view' );
}

// --- Impressions: count when a peer-review / white-paper / "Reviewed & Approved"
//     seal renders. NON-INVASIVE: it reads the do_shortcode_tag output and the
//     the_content emblem marker only, and ALWAYS returns them unchanged, so it can
//     never alter or break a seal's display. Stored in SEPARATE impressions meta. ---
if ( ! function_exists( 'dp_client_report_mark_impression' ) ) {
    function dp_client_report_mark_impression() {
        if ( is_admin() ) { return; }
        if ( ! is_singular() ) { return; }
        $pid = (int) get_queried_object_id();
        if ( $pid <= 0 ) { return; }

        // One impression per page-view, even if the page shows several seals.
        static $done = array();
        if ( isset( $done[ $pid ] ) ) { return; }

        // Same guards as the page-hit recorder: skip empty-UA/bots and editors.
        $ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';
        if ( $ua === '' ) { return; }
        if ( preg_match( DP_CLIENT_REPORT_BOT_REGEX, $ua ) ) { return; }
        if ( is_user_logged_in() && current_user_can( 'edit_posts' ) ) { return; }

        // Per-visitor-per-day dedup (shared with PVTRACKER) so refreshes don't inflate.
        if ( dp_client_report_seen_today( $pid, 'impr' ) ) { return; }

        $done[ $pid ] = true;

        $lifetime = (int) get_post_meta( $pid, 'dynamic_post_impressions_lifetime', true );
        update_post_meta( $pid, 'dynamic_post_impressions_lifetime', $lifetime + 1 );
        $mk = date( 'Y-m' );
        $sm = get_post_meta( $pid, 'dynamic_post_impressions_month_key', true );
        if ( $sm !== $mk ) {
            update_post_meta( $pid, 'dynamic_post_impressions_month_key', $mk );
            update_post_meta( $pid, 'dynamic_post_impressions_current_month', 1 );
        } else {
            $cur = (int) get_post_meta( $pid, 'dynamic_post_impressions_current_month', true );
            update_post_meta( $pid, 'dynamic_post_impressions_current_month', $cur + 1 );
        }
    }
}

// do_shortcode_tag: mark an impression when a seal shortcode renders.
// MUST return $output unchanged; counting is a wrapped side effect only.
if ( ! function_exists( 'dp_client_report_shortcode_impression' ) ) {
    function dp_client_report_shortcode_impression( $output, $tag, $attr = array(), $m = array() ) {
        try {
            if ( $tag === 'dp_peer_review' || $tag === 'dp_peer_reviews' || $tag === 'dp_white_paper_seal' ) {
                dp_client_report_mark_impression();
            }
        } catch ( \Throwable $e ) {
            // Never let impression counting affect the seal output.
        }
        return $output;
    }
    add_filter( 'do_shortcode_tag', 'dp_client_report_shortcode_impression', 10, 4 );
}

// the_content @17 (right after the emblem is appended at 16): detect the rendered
// "Reviewed & Approved" emblem by its stable marker and mark an impression.
// MUST return $content unchanged.
if ( ! function_exists( 'dp_client_report_emblem_impression' ) ) {
    function dp_client_report_emblem_impression( $content ) {
        try {
            if ( is_string( $content ) && strpos( $content, 'dp-review-emblem' ) !== false ) {
                dp_client_report_mark_impression();
            }
        } catch ( \Throwable $e ) {
            // Never let impression counting affect the content.
        }
        return $content;
    }
    add_filter( 'the_content', 'dp_client_report_emblem_impression', 17 );
}

// --- CTA click tracking (NEW): count clicks on the "Talk to a Professional" and
//     "Ask Grok One Question" article buttons. NON-INVASIVE: a delegated click
//     listener beacons a plugin endpoint; it never modifies the CTA render code.
//     Reader-facing endpoint, so it reuses the shared bot filter + per-visitor-per-day
//     dedup, and stores SITE-WIDE counts only. No nonce (unreliable for logged-out /
//     cached visitors); protected by the bot + dedup guards, and it is non-destructive. ---
if ( ! function_exists( 'dp_client_report_cta_footer_js' ) ) {
    function dp_client_report_cta_footer_js() {
        if ( is_admin() || ! is_singular() ) { return; }
        $pid = (int) get_queried_object_id();
        $url = admin_url( 'admin-ajax.php' );
        ?>
        <script>
        (function(){
            var pid = <?php echo (int) $pid; ?>;
            var url = <?php echo wp_json_encode( $url ); ?>;
            function dpCtaBeacon(which){
                try {
                    var data = new FormData();
                    data.append('action','dp_client_report_cta_click');
                    data.append('cta', which);
                    data.append('pid', pid);
                    if (navigator.sendBeacon) { navigator.sendBeacon(url, data); }
                    else { var x = new XMLHttpRequest(); x.open('POST', url, true); x.send(data); }
                } catch(e){}
            }
            document.addEventListener('click', function(e){
                if ( ! e.target || ! e.target.closest ) { return; }
                var srcLink = e.target.closest('a');
                if ( srcLink && srcLink.closest('.dp-grok-sources') ) { dpCtaBeacon('source'); return; }
                var el = e.target.closest('.dp-talk-button, .dp-ask-grok-button, .dp-internal-link, .dp-likeshare-btn, .dp-ls-copy');
                if (!el) { return; }
                if (el.classList.contains('dp-talk-button')) { dpCtaBeacon('talk'); }
                else if (el.classList.contains('dp-ask-grok-button')) { dpCtaBeacon('askgrok'); }
                else if (el.classList.contains('dp-internal-link')) { dpCtaBeacon('linkmaster'); }
                else if (el.classList.contains('dp-likeshare-btn')) { dpCtaBeacon('likeshare'); }
                else if (el.classList.contains('dp-ls-copy')) { dpCtaBeacon(el.getAttribute('data-target') === 'plain' ? 'copylink' : 'copyhtml'); }
            }, true);
        })();
        </script>
        <?php
    }
    add_action( 'wp_footer', 'dp_client_report_cta_footer_js', 99 );
}

if ( ! function_exists( 'dp_client_report_cta_click' ) ) {
    function dp_client_report_cta_click() {
        $which = isset( $_POST['cta'] ) ? sanitize_key( (string) $_POST['cta'] ) : '';
        $dp_cta_valid = array( 'talk', 'askgrok', 'linkmaster', 'likeshare', 'copyhtml', 'copylink', 'source' );
        if ( ! in_array( $which, $dp_cta_valid, true ) ) { wp_die( '', '', array( 'response' => 204 ) ); }
        $pid = isset( $_POST['pid'] ) ? (int) $_POST['pid'] : 0;

        // Same guards as the recorders: empty-UA / bots, and logged-in editors.
        $ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';
        if ( $ua === '' ) { wp_die( '', '', array( 'response' => 204 ) ); }
        if ( preg_match( DP_CLIENT_REPORT_BOT_REGEX, $ua ) ) { wp_die( '', '', array( 'response' => 204 ) ); }
        if ( is_user_logged_in() && current_user_can( 'edit_posts' ) ) { wp_die( '', '', array( 'response' => 204 ) ); }

        // Per-visitor-per-day dedup so refreshes / double-clicks don't inflate.
        if ( dp_client_report_seen_today( $pid > 0 ? $pid : 1, 'cta_' . $which ) ) {
            wp_die( '', '', array( 'response' => 204 ) );
        }

        // Increment the site-wide counter (monthly + lifetime); not autoloaded.
        $data = get_option( 'dp_cta_clicks', array() );
        if ( ! is_array( $data ) ) { $data = array(); }
        if ( ! isset( $data[ $which ] ) || ! is_array( $data[ $which ] ) ) {
            $data[ $which ] = array( 'month' => 0, 'month_key' => '', 'lifetime' => 0 );
        }
        $data[ $which ]['lifetime'] = (int) $data[ $which ]['lifetime'] + 1;
        $mk = date( 'Y-m' );
        if ( ( isset( $data[ $which ]['month_key'] ) ? $data[ $which ]['month_key'] : '' ) !== $mk ) {
            $data[ $which ]['month_key'] = $mk;
            $data[ $which ]['month'] = 1;
        } else {
            $data[ $which ]['month'] = (int) $data[ $which ]['month'] + 1;
        }
        update_option( 'dp_cta_clicks', $data, false );

        wp_die( '', '', array( 'response' => 204 ) );
    }
    add_action( 'wp_ajax_dp_client_report_cta_click', 'dp_client_report_cta_click' );
    add_action( 'wp_ajax_nopriv_dp_client_report_cta_click', 'dp_client_report_cta_click' );
}

// --- Accessibility alt-text counter (NEW): count featured-image alt text that
//     Dynamic Post sets on the content IT manages. Counts each image ONCE (marked
//     with _dp_ada_alt_counted), in the month first seen with alt present, into the
//     dp_ada_alt_by_month option. Counting only; no visibility/deletion impact.
//     Prospective: images already published are counted the next time their post is
//     saved. Runs at priority 1000, AFTER Dynamic Post's own alt-set (priority 999). ---
if ( ! function_exists( 'dp_client_report_is_dp_managed' ) ) {
    function dp_client_report_is_dp_managed( $post_id ) {
        $post_id = (int) $post_id;
        if ( get_post_type( $post_id ) === 'dp_white_paper' ) { return true; }
        if ( get_post_meta( $post_id, '_dp_aos_generated', true ) === '1' ) { return true; }
        if ( (string) get_post_meta( $post_id, 'dynamicpost_id', true ) !== '' ) { return true; } // DC or Grok
        return false;
    }
}
if ( ! function_exists( 'dp_client_report_ada_count_on_save' ) ) {
    function dp_client_report_ada_count_on_save( $post_id, $post = null, $update = null ) {
        if ( wp_is_post_revision( $post_id ) ) { return; }
        $post_id = (int) $post_id;
        if ( get_post_status( $post_id ) !== 'publish' ) { return; }
        if ( ! dp_client_report_is_dp_managed( $post_id ) ) { return; }
        if ( ! has_post_thumbnail( $post_id ) ) { return; }
        $att = (int) get_post_thumbnail_id( $post_id );
        if ( $att <= 0 ) { return; }
        if ( get_post_meta( $att, '_dp_ada_alt_counted', true ) === '1' ) { return; } // count each image once
        $alt = (string) get_post_meta( $att, '_wp_attachment_image_alt', true );
        if ( trim( $alt ) === '' ) { return; } // only count a real, present alt tag
        update_post_meta( $att, '_dp_ada_alt_counted', '1' );
        $by = get_option( 'dp_ada_alt_by_month', array() );
        if ( ! is_array( $by ) ) { $by = array(); }
        $mk = date( 'Y-m' );
        $by[ $mk ] = ( isset( $by[ $mk ] ) ? (int) $by[ $mk ] : 0 ) + 1;
        update_option( 'dp_ada_alt_by_month', $by, false );
    }
    add_action( 'save_post', 'dp_client_report_ada_count_on_save', 1000, 3 );
}

// --- Normalize the saved category list (mirrors the settings template). ---
if ( ! function_exists( 'dp_client_report_saved_cats' ) ) {
    function dp_client_report_saved_cats() {
        $saved_cats = get_option( 'saved_cats' );
        if ( is_string( $saved_cats ) ) {
            $saved_cats = array( $saved_cats );
        } elseif ( ! is_array( $saved_cats ) ) {
            $saved_cats = array();
        } elseif ( isset( $saved_cats[0] ) && is_array( $saved_cats[0] ) ) {
            $saved_cats = $saved_cats[0];
        }
        // Category names in saved_cats can carry WordPress slashes (e.g.
        // "What\'s New in Technology"); the read-count queries match the term
        // name EXACTLY, so a slashed name silently returns 0. Un-slash here so
        // both this report and the content mix count every category. Mirrors
        // dp_hub_saved_cats() in dp-hub.php.
        return array_map( 'trim', wp_unslash( array_filter( array_map( 'strval', $saved_cats ) ) ) );
    }
}

// --- DC article counts (READ-ONLY legacy aliases; matches DP Health tab). ---
if ( ! function_exists( 'dp_client_report_dc_counts' ) ) {
    function dp_client_report_dc_counts() {
        global $wpdb;
        // READ-ONLY legacy alias support: current code always WRITES 'dynamicpost_id';
        // the two legacy typo keys are only ever READ so DC articles imported by older
        // plugin versions stay counted (mirrors get_dynamicpost_id_meta() + DP Health).
        $keys = "('dynamicpost_id','dynmaicpost_id','dyanmicpost_id')";
        $total = (int) $wpdb->get_var(
            "SELECT COUNT(DISTINCT pm.post_id)
             FROM {$wpdb->postmeta} pm
             INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE pm.meta_key IN {$keys}
               AND p.post_status = 'publish'"
        );
        $cut = gmdate( 'Y-m-d H:i:s', time() - ( 90 * DAY_IN_SECONDS ) );
        $older = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(DISTINCT pm.post_id)
             FROM {$wpdb->postmeta} pm
             INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE pm.meta_key IN {$keys}
               AND p.post_status = 'publish'
               AND p.post_date_gmt < %s",
            $cut
        ) );
        $trash = (int) $wpdb->get_var(
            "SELECT COUNT(DISTINCT pm.post_id)
             FROM {$wpdb->postmeta} pm
             INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE pm.meta_key IN {$keys}
               AND p.post_status = 'trash'"
        );
        return array( 'total' => $total, 'older_3mo' => $older, 'trash' => $trash );
    }
}

// --- Shared two-count reads table (Reads Now / Reads All + totals). ---
if ( ! function_exists( 'dp_client_report_reads_table' ) ) {
    function dp_client_report_reads_table( $first_col, $rows, $show_now = true, $now_label = 'Reads Now', $all_label = 'Reads All' ) {
        $now_total = 0;
        $all_total = 0;
        $html  = '<table cellspacing="0" cellpadding="8" style="border-collapse:collapse; width:100%; max-width:640px;">';
        $html .= '<thead><tr style="background:#337ab7; color:#fff; text-align:left;">'
               . '<th style="padding:8px;">' . esc_html( $first_col ) . '</th>';
        if ( $show_now ) { $html .= '<th style="padding:8px; text-align:right;">' . esc_html( $now_label ) . '</th>'; }
        $html .= '<th style="padding:8px; text-align:right;">' . esc_html( $all_label ) . '</th></tr></thead><tbody>';
        $i = 0;
        foreach ( $rows as $r ) {
            $now_total += (int) $r['now'];
            $all_total += (int) $r['all'];
            $bg   = ( $i % 2 === 0 ) ? '#f8f9fa' : '#ffffff';
            $link = ! empty( $r['url'] )
                ? '<a href="' . esc_url( $r['url'] ) . '">' . esc_html( $r['label'] ) . '</a>'
                : esc_html( $r['label'] );
            $html .= '<tr style="background:' . $bg . ';">'
                   . '<td style="padding:8px; border-bottom:1px solid #eee;">' . $link . '</td>';
            if ( $show_now ) { $html .= '<td style="padding:8px; border-bottom:1px solid #eee; text-align:right;">' . number_format( (int) $r['now'] ) . '</td>'; }
            $html .= '<td style="padding:8px; border-bottom:1px solid #eee; text-align:right;">' . number_format( (int) $r['all'] ) . '</td></tr>';
            $i++;
        }
        $html .= '<tr style="background:#eef3f8; font-weight:bold;"><td style="padding:8px;">Total</td>';
        if ( $show_now ) { $html .= '<td style="padding:8px; text-align:right;">' . number_format( $now_total ) . '</td>'; }
        $html .= '<td style="padding:8px; text-align:right;">' . number_format( $all_total ) . '</td></tr>';
        $html .= '</tbody></table>';
        return $html;
    }
}

// --- Section: per-category readership (Reads Now / Reads All). ---
if ( ! function_exists( 'dp_client_report_readership_section' ) ) {
    function dp_client_report_readership_section( $dp ) {
        $cats = dp_client_report_saved_cats();
        $html = '<h3 style="margin:18px 0 8px;">Readership by category</h3>';
        if ( empty( $cats ) ) {
            return $html . '<p>No Dynamic Content categories are selected yet. Select categories on the Category Posting Settings tab and post articles first.</p>';
        }
        $rows = array();
        foreach ( $cats as $cat ) {
            $rows[] = array(
                'label' => $cat,
                'url'   => '',
                'now'   => (int) $dp->get_category_views_this_month( $cat ),
                'all'   => (int) $dp->get_category_views_total( $cat ),
            );
        }
        $html .= dp_client_report_reads_table( 'Category', $rows, true );
        $html .= '<p style="margin:8px 0 0; color:#888; font-size:12px;">Reads Now = views this month (resets on the 1st). Reads All = lifetime views since each category&rsquo;s start date. Search bots and humans are both counted.</p>';
        return $html;
    }
}

// --- Section: top articles by 90-day views (Increment 1b, PVTRACKER). ---
if ( ! function_exists( 'dp_client_report_top_section' ) ) {
    function dp_client_report_top_section( $dp, $limit = 10 ) {
        $html = '<h3 style="margin:22px 0 8px;">Top articles (last 90 days)</h3>';
        if ( ! is_callable( array( $dp, 'pvtracker_get_total_views' ) ) ) {
            return ''; // View tracker unavailable -> hide the section entirely.
        }
        $ids = get_posts( array(
            'post_type'      => 'post',
            'post_status'    => 'publish',
            'posts_per_page' => 300,
            'fields'         => 'ids',
            'no_found_rows'  => true,
            'meta_key'       => '_dp_pageviews',
        ) );
        $rows = array();
        foreach ( (array) $ids as $pid ) {
            $v = (int) $dp->pvtracker_get_total_views( $pid );
            if ( $v > 0 ) {
                $rows[] = array( 'id' => (int) $pid, 'views' => $v );
            }
        }
        if ( empty( $rows ) ) {
            return ''; // Nothing to show -> hide the whole section (heading included) rather than print an empty-looking notice on a client-facing page.
        }
        usort( $rows, 'dp_client_report_sort_by_views' );
        $rows = array_slice( $rows, 0, (int) $limit );
        $html .= '<table cellspacing="0" cellpadding="8" style="border-collapse:collapse; width:100%; max-width:640px;">';
        $html .= '<thead><tr style="background:#337ab7; color:#fff; text-align:left;">'
               . '<th style="padding:8px;">Article</th>'
               . '<th style="padding:8px; text-align:right;">Views (90d)</th>'
               . '</tr></thead><tbody>';
        $i = 0;
        foreach ( $rows as $r ) {
            $bg    = ( $i % 2 === 0 ) ? '#f8f9fa' : '#ffffff';
            $title = get_the_title( $r['id'] );
            $url   = get_permalink( $r['id'] );
            $link  = $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title );
            $html .= '<tr style="background:' . $bg . ';">'
                   . '<td style="padding:8px; border-bottom:1px solid #eee;">' . $link . '</td>'
                   . '<td style="padding:8px; border-bottom:1px solid #eee; text-align:right;">' . number_format( (int) $r['views'] ) . '</td>'
                   . '</tr>';
            $i++;
        }
        $html .= '</tbody></table>';
        return $html;
    }
}

// --- usort comparator (named function: PHP 7.0-safe, no arrow fn). ---
if ( ! function_exists( 'dp_client_report_sort_by_views' ) ) {
    function dp_client_report_sort_by_views( $a, $b ) {
        return (int) $b['views'] - (int) $a['views'];
    }
}

// --- Helper: collect Reads Now/All rows for a queried set of post IDs. ---
if ( ! function_exists( 'dp_client_report_rows_for_ids' ) ) {
    function dp_client_report_rows_for_ids( $ids, $now = true ) {
        $rows = array();
        foreach ( (array) $ids as $pid ) {
            $pid  = (int) $pid;
            $rows[] = array(
                'label' => get_the_title( $pid ),
                'url'   => get_permalink( $pid ),
                'now'   => $now ? (int) get_post_meta( $pid, 'dynamic_post_views_current_month', true ) : 0,
                'all'   => (int) get_post_meta( $pid, 'dynamic_post_views_lifetime', true ),
            );
        }
        return $rows;
    }
}

// --- Section: White Paper page hits (Increment A). ---
if ( ! function_exists( 'dp_client_report_white_paper_section' ) ) {
    function dp_client_report_white_paper_section() {
        $html = '<h3 style="margin:22px 0 8px;">White Paper reads</h3>';
        if ( ! post_type_exists( 'dp_white_paper' ) ) {
            return $html . '<p>White Papers are not enabled on this site.</p>';
        }
        $ids = get_posts( array(
            'post_type'      => 'dp_white_paper',
            'post_status'    => 'publish',
            'posts_per_page' => 300,
            'fields'         => 'ids',
            'no_found_rows'  => true,
        ) );
        if ( empty( $ids ) ) {
            return $html . '<p>No published white papers yet.</p>';
        }
        return $html . dp_client_report_reads_table( 'White Paper', dp_client_report_rows_for_ids( $ids, true ), true );
    }
}

// --- Section: Grok-article page hits (Increment B). ---
if ( ! function_exists( 'dp_client_report_grok_section' ) ) {
    function dp_client_report_grok_section() {
        $html = '<h3 style="margin:22px 0 8px;">Grok article reads</h3>';
        $candidates = get_posts( array(
            'post_type'      => 'post',
            'post_status'    => 'publish',
            'posts_per_page' => 300,
            'fields'         => 'ids',
            'no_found_rows'  => true,
            'meta_query'     => array(
                array( 'key' => 'dynamicpost_id', 'value' => 'grok-', 'compare' => 'LIKE' ),
            ),
        ) );
        // 'LIKE' matches anywhere; keep only true 'grok-' PREFIX ids.
        $ids = array();
        foreach ( (array) $candidates as $pid ) {
            $dpid = (string) get_post_meta( (int) $pid, 'dynamicpost_id', true );
            if ( strpos( $dpid, 'grok-' ) === 0 ) { $ids[] = (int) $pid; }
        }
        if ( empty( $ids ) ) {
            return $html . '<p>No Grok-written articles found.</p>';
        }
        return $html . dp_client_report_reads_table( 'Grok article', dp_client_report_rows_for_ids( $ids, true ), true );
    }
}

// --- Section: FAQ report (Increment D). Articles that contain an FAQ. ---
if ( ! function_exists( 'dp_client_report_faq_section' ) ) {
    function dp_client_report_faq_section() {
        $html = '<h3 style="margin:22px 0 8px;">Articles with an FAQ</h3>';
        // FAQ Magic tags host articles with _dp_faq_auto when it inserts an FAQ.
        // (Hand-typed [dc_faq] shortcodes are not tagged, so aren't listed here.)
        $ids = get_posts( array(
            'post_type'      => array( 'post', 'page' ),
            'post_status'    => 'publish',
            'posts_per_page' => 300,
            'fields'         => 'ids',
            'no_found_rows'  => true,
            'meta_query'     => array(
                array( 'key' => '_dp_faq_auto', 'compare' => 'EXISTS' ),
            ),
        ) );
        if ( empty( $ids ) ) {
            return $html . '<p>No articles have an FAQ Magic FAQ yet.</p>';
        }
        // Reads All only (FAQ lives inside its host article's page views).
        $html .= dp_client_report_reads_table( 'Article', dp_client_report_rows_for_ids( $ids, false ), false );
        $html .= '<p style="margin:8px 0 0; color:#888; font-size:12px;">An FAQ is part of its host article, so its reads are the article&rsquo;s reads. Lists articles where FAQ Magic added an FAQ.</p>';
        return $html;
    }
}

// --- Section: endorsement-seal impressions (Increment C). ---
if ( ! function_exists( 'dp_client_report_impressions_section' ) ) {
    function dp_client_report_impressions_section() {
        $html = '<h3 style="margin:22px 0 8px;">Endorsement seal impressions</h3>';
        $ids = get_posts( array(
            'post_type'      => array( 'post', 'page', 'dp_white_paper' ),
            'post_status'    => 'publish',
            'posts_per_page' => 300,
            'fields'         => 'ids',
            'no_found_rows'  => true,
            'meta_key'       => 'dynamic_post_impressions_lifetime',
        ) );
        if ( empty( $ids ) ) {
            return $html . '<p>No endorsement or attestation seals have been shown to visitors yet. (A seal counts an impression each time a page displaying it is viewed.)</p>';
        }
        $rows = array();
        foreach ( (array) $ids as $pid ) {
            $pid = (int) $pid;
            $rows[] = array(
                'label' => get_the_title( $pid ),
                'url'   => get_permalink( $pid ),
                'now'   => (int) get_post_meta( $pid, 'dynamic_post_impressions_current_month', true ),
                'all'   => (int) get_post_meta( $pid, 'dynamic_post_impressions_lifetime', true ),
            );
        }
        $html .= dp_client_report_reads_table( 'Page with a seal', $rows, true, 'Seen this month', 'Seen all' );
        $html .= '<p style="margin:8px 0 0; color:#888; font-size:12px;">Counts pages that displayed a peer-review, white-paper, or &ldquo;Reviewed &amp; Approved&rdquo; seal &mdash; one impression per page view. A seal that is withheld (e.g. a stale review) is not counted.</p>';
        return $html;
    }
}

// --- Section: call-to-action clicks (NEW: Talk to a Professional / Ask Grok). ---
if ( ! function_exists( 'dp_client_report_cta_now' ) ) {
    function dp_client_report_cta_now( $data, $which ) {
        if ( ! isset( $data[ $which ] ) || ! is_array( $data[ $which ] ) ) { return 0; }
        $mk = date( 'Y-m' );
        $stored = isset( $data[ $which ]['month_key'] ) ? $data[ $which ]['month_key'] : '';
        return ( $stored === $mk ) ? (int) $data[ $which ]['month'] : 0;
    }
}
if ( ! function_exists( 'dp_client_report_cta_section' ) ) {
    function dp_client_report_cta_section( $dp ) {
        $data = get_option( 'dp_cta_clicks', array() );
        if ( ! is_array( $data ) ) { $data = array(); }
        $talk_all = isset( $data['talk']['lifetime'] )    ? (int) $data['talk']['lifetime']    : 0;
        $ag_all   = isset( $data['askgrok']['lifetime'] ) ? (int) $data['askgrok']['lifetime'] : 0;
        $rows = array(
            array( 'label' => 'Talk to a Professional (clicked)', 'url' => '', 'now' => dp_client_report_cta_now( $data, 'talk' ),    'all' => $talk_all ),
            array( 'label' => 'Ask Grok One Question (opened)',   'url' => '', 'now' => dp_client_report_cta_now( $data, 'askgrok' ), 'all' => $ag_all ),
        );
        $html  = '<h3 style="margin:22px 0 8px;">Call-to-action clicks</h3>';
        $html .= dp_client_report_reads_table( 'Button', $rows, true, 'This month', 'All time' );
        if ( is_callable( array( $dp, 'get_ask_grok_monthly_count' ) ) ) {
            $submitted = (int) $dp->get_ask_grok_monthly_count();
            $html .= '<p style="margin:8px 0 0; color:#555;">Ask Grok questions <strong>submitted</strong> this month: ' . number_format( $submitted ) . '</p>';
        }
        $html .= '<p style="margin:6px 0 0; color:#888; font-size:12px;">Counts clicks on the article call-to-action buttons (shown after &ldquo;Find Similar Articles&rdquo;). One click per visitor / button / article per day; bots excluded.</p>';
        return $html;
    }
}

// --- Section: Accessibility alt-text added (NEW: per-month bars + cumulative line). ---
if ( ! function_exists( 'dp_client_report_ada_section' ) ) {
    function dp_client_report_ada_section() {
        $by = get_option( 'dp_ada_alt_by_month', array() );
        if ( ! is_array( $by ) ) { $by = array(); }
        $total_all = 0;
        foreach ( $by as $v ) { $total_all += (int) $v; }

        // Last 12 month buckets, oldest -> newest.
        $months = array();
        for ( $i = 11; $i >= 0; $i-- ) {
            $months[] = date( 'Y-m', strtotime( "first day of -$i month", current_time( 'timestamp' ) ) );
        }
        $window_sum = 0;
        foreach ( $months as $m ) { $window_sum += isset( $by[ $m ] ) ? (int) $by[ $m ] : 0; }
        $run = $total_all - $window_sum; // cumulative before the window
        $vals = array(); $cum = array(); $maxbar = 1; $maxcum = 1;
        foreach ( $months as $m ) {
            $v = isset( $by[ $m ] ) ? (int) $by[ $m ] : 0;
            $run += $v;
            $vals[] = $v; $cum[] = $run;
            if ( $v > $maxbar ) { $maxbar = $v; }
            if ( $run > $maxcum ) { $maxcum = $run; }
        }

        $html  = '<h3 style="margin:22px 0 8px;">Accessibility &mdash; alt text added by Dynamic Post</h3>';
        $html .= '<p style="margin:0 0 8px;font-size:22px;font-weight:bold;color:#337ab7;">' . number_format( $total_all )
               . ' <span style="font-size:13px;font-weight:normal;color:#666;">image alt-text tags added to date</span></p>';

        // Inline SVG: per-month bars + cumulative line (no external library).
        $W = 600; $H = 220; $padL = 34; $padR = 10; $padT = 12; $padB = 28;
        $plotW = $W - $padL - $padR; $plotH = $H - $padT - $padB;
        $n = count( $months ); $bw = ( $n > 0 ) ? ( $plotW / $n ) : $plotW;
        $svg  = '<svg viewBox="0 0 ' . $W . ' ' . $H . '" width="100%" style="max-width:600px;font-family:Arial,Helvetica,sans-serif;">';
        for ( $i = 0; $i < $n; $i++ ) {
            $bh = ( $maxbar > 0 ) ? ( $vals[ $i ] / $maxbar ) * $plotH : 0;
            $x  = $padL + $i * $bw + $bw * 0.15;
            $y  = $padT + ( $plotH - $bh );
            $svg .= '<rect x="' . round( $x, 1 ) . '" y="' . round( $y, 1 ) . '" width="' . round( $bw * 0.7, 1 ) . '" height="' . round( $bh, 1 ) . '" fill="#9cc3e6"></rect>';
        }
        $pts = '';
        for ( $i = 0; $i < $n; $i++ ) {
            $cx = $padL + $i * $bw + $bw * 0.5;
            $cy = $padT + ( $plotH - ( ( $maxcum > 0 ) ? ( $cum[ $i ] / $maxcum ) * $plotH : 0 ) );
            $pts .= round( $cx, 1 ) . ',' . round( $cy, 1 ) . ' ';
        }
        $svg .= '<polyline points="' . trim( $pts ) . '" fill="none" stroke="#337ab7" stroke-width="2"></polyline>';
        for ( $i = 0; $i < $n; $i++ ) {
            if ( $i % 2 !== 0 && $i !== $n - 1 ) { continue; }
            $lx = $padL + $i * $bw + $bw * 0.5;
            $svg .= '<text x="' . round( $lx, 1 ) . '" y="' . ( $H - 8 ) . '" font-size="10" fill="#888" text-anchor="middle">' . esc_html( date( 'M', strtotime( $months[ $i ] . '-01' ) ) ) . '</text>';
        }
        $svg .= '</svg>';
        $html .= '<div style="margin:6px 0;">' . $svg . '</div>';
        $html .= '<p style="margin:0 0 10px;color:#888;font-size:12px;">Bars = tags added each month; line = running cumulative. Counts featured-image alt text Dynamic Post set on the content it manages, from when tracking began.</p>';

        // Email-safe table (SVG is stripped by some mail clients; the table always shows).
        $html .= '<table cellspacing="0" cellpadding="6" style="border-collapse:collapse;font-size:12px;max-width:600px;"><thead>'
               . '<tr style="background:#337ab7;color:#fff;text-align:left;"><th style="padding:6px;">Month</th>'
               . '<th style="padding:6px;text-align:right;">Added</th><th style="padding:6px;text-align:right;">Cumulative</th></tr></thead><tbody>';
        for ( $i = 0; $i < $n; $i++ ) {
            $bg = ( $i % 2 === 0 ) ? '#f8f9fa' : '#ffffff';
            $html .= '<tr style="background:' . $bg . ';"><td style="padding:6px;">' . esc_html( date( 'M Y', strtotime( $months[ $i ] . '-01' ) ) ) . '</td>'
                   . '<td style="padding:6px;text-align:right;">' . number_format( $vals[ $i ] ) . '</td>'
                   . '<td style="padding:6px;text-align:right;">' . number_format( $cum[ $i ] ) . '</td></tr>';
        }
        $html .= '</tbody></table>';

        // Static disclosed list (NO fabricated counts).
        $html .= '<p style="margin:14px 0 4px;font-weight:bold;">Other accessibility features Dynamic Post applies (structural, applied on render &mdash; not counted):</p>';
        $html .= '<ul style="margin:0 0 6px 18px;color:#444;font-size:13px;">'
               . '<li>Disclaimer wrapped in a <code>&lt;footer role="contentinfo"&gt;</code> landmark</li>'
               . '<li>Article search box uses <code>role="search"</code> with <code>aria-live</code> status updates</li>'
               . '<li><code>aria-label</code> on the &ldquo;Ask Grok&rdquo; and &ldquo;Talk to a Professional&rdquo; buttons</li>'
               . '<li>Citations rendered as accessible HTML superscripts</li>'
               . '<li>Empty inline image <code>alt</code> attributes auto-filled at display time</li>'
               . '</ul>';
        $html .= '<p style="margin:0;color:#888;font-size:12px;">These are accessibility improvements Dynamic Post contributes; they are not a claim of full ADA/WCAG compliance.</p>';
        return $html;
    }
}

// --- Trust signals summary (shown next to the content mix). Total seal
//     impressions match the impressions table (one per page-view, any seal type,
//     so NOT split by type); peer endorsements + compliance-sealed are counts. ---
if ( ! function_exists( 'dp_client_report_trust_signals' ) ) {
    function dp_client_report_trust_signals() {
        global $wpdb;
        // Total seal impressions this month - mirrors dp_client_report_impressions_section().
        $ids = get_posts( array(
            'post_type'      => array( 'post', 'page', 'dp_white_paper' ),
            'post_status'    => 'publish',
            'posts_per_page' => 300,
            'fields'         => 'ids',
            'no_found_rows'  => true,
            'meta_key'       => 'dynamic_post_impressions_lifetime',
        ) );
        $impr = 0;
        foreach ( (array) $ids as $pid ) {
            $impr += (int) get_post_meta( (int) $pid, 'dynamic_post_impressions_current_month', true );
        }
        // Peer endorsements submitted (mirrors the trust section query).
        $peer = (int) $wpdb->get_var(
            "SELECT COUNT(DISTINCT pm.post_id) FROM {$wpdb->postmeta} pm
             INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE pm.meta_key = '_dp_pr_state' AND pm.meta_value = 'submitted' AND p.post_type = 'dp_peer_review'"
        );
        // Compliance-sealed records (mirrors the trust section query).
        $sealed_ids = get_posts( array(
            'post_type'      => array( 'post', 'dp_white_paper' ),
            'post_status'    => 'publish',
            'posts_per_page' => 500,
            'fields'         => 'ids',
            'no_found_rows'  => true,
            'meta_key'       => '_dp_compliance_sig',
        ) );
        return array( 'impressions' => $impr, 'peer' => $peer, 'sealed' => count( (array) $sealed_ids ) );
    }
}

// --- Section: Trust & credibility (NEW: read-only counts of existing meta). ---
if ( ! function_exists( 'dp_client_report_trust_section' ) ) {
    function dp_client_report_trust_section( $dp ) {
        global $wpdb;

        // Locked + Reviewed & Approved articles (value is exactly '1'; '0' is written on unlock).
        $locked = (int) $wpdb->get_var(
            "SELECT COUNT(DISTINCT pm.post_id) FROM {$wpdb->postmeta} pm
             INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE pm.meta_key = '_dp_locked' AND pm.meta_value = '1' AND p.post_status = 'publish'"
        );
        $reviewed = (int) $wpdb->get_var(
            "SELECT COUNT(DISTINCT pm.post_id) FROM {$wpdb->postmeta} pm
             INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE pm.meta_key = '_dp_reviewed' AND pm.meta_value = '1' AND p.post_status = 'publish'"
        );

        // Peer endorsements actually submitted (dp_peer_review CPT, state = submitted).
        $peer = (int) $wpdb->get_var(
            "SELECT COUNT(DISTINCT pm.post_id) FROM {$wpdb->postmeta} pm
             INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE pm.meta_key = '_dp_pr_state' AND pm.meta_value = 'submitted' AND p.post_type = 'dp_peer_review'"
        );

        // Compliance-sealed records + how many still verify (seal matches current content).
        $sealed_ids = get_posts( array(
            'post_type'      => array( 'post', 'dp_white_paper' ),
            'post_status'    => 'publish',
            'posts_per_page' => 500,
            'fields'         => 'ids',
            'no_found_rows'  => true,
            'meta_key'       => '_dp_compliance_sig',
        ) );
        $sealed   = count( (array) $sealed_ids );
        $verified = 0;
        if ( is_callable( array( $dp, 'dp_compliance_verify' ) ) ) {
            foreach ( (array) $sealed_ids as $sid ) {
                if ( $dp->dp_compliance_verify( (int) $sid ) ) { $verified++; }
            }
        }

        // Categories with a reviewer assigned.
        $revmap       = get_option( 'dp_category_reviewers', array() );
        $rev_assigned = is_array( $revmap ) ? count( array_filter( $revmap ) ) : 0;

        // Reviews flagged missing this month.
        $missing    = get_option( 'dp_review_missing_' . date( 'Y_m' ), array() );
        $missing_ct = is_array( $missing ) ? count( $missing ) : (int) $missing;

        $sealed_val = number_format( $sealed );
        if ( $sealed > 0 ) { $sealed_val .= ' <span style="color:#666;">(' . number_format( $verified ) . ' currently verified)</span>'; }

        $rows = array(
            array( 'Reviewed &amp; Approved articles',        number_format( $reviewed ) ),
            array( 'Locked (edit-protected) articles',        number_format( $locked ) ),
            array( 'Peer endorsements displayed',             number_format( $peer ) ),
            array( 'Compliance-sealed records',               $sealed_val ),
            array( 'Categories with a reviewer assigned',     number_format( $rev_assigned ) ),
            array( 'Reviews flagged missing this month',      number_format( $missing_ct ) ),
        );

        $html  = '<h3 style="margin:22px 0 8px;">Trust &amp; credibility</h3>';
        $html .= '<table cellspacing="0" cellpadding="8" style="border-collapse:collapse; width:100%; max-width:640px;"><tbody>';
        $r = 0;
        foreach ( $rows as $pair ) {
            $bg = ( $r % 2 === 0 ) ? '#f8f9fa' : '#ffffff';
            $html .= '<tr style="background:' . $bg . ';">'
                   . '<th style="padding:8px; text-align:left; border-bottom:1px solid #eee; width:60%;">' . $pair[0] . '</th>'
                   . '<td style="padding:8px; border-bottom:1px solid #eee; text-align:right;">' . $pair[1] . '</td>'
                   . '</tr>';
            $r++;
        }
        $html .= '</tbody></table>';
        $html .= '<p style="margin:8px 0 0; color:#888; font-size:12px;">Credibility signals Dynamic Post applies to your content. &ldquo;Verified&rdquo; means a compliance seal still matches the article as published (unchanged since it was sealed).</p>';
        return $html;
    }
}

// --- Section: Reviewer accountability (NEW: who reviews, who is falling behind). ---
if ( ! function_exists( 'dp_client_report_reviewers_section' ) ) {
    function dp_client_report_reviewers_section() {
        global $wpdb;
        $map = get_option( 'dp_category_reviewers', array() );
        if ( ! is_array( $map ) ) { $map = array(); }

        $missing    = get_option( 'dp_review_missing_' . date( 'Y_m' ), array() );
        $missing_ct = is_array( $missing ) ? count( $missing ) : 0;

        $html = '<h3 style="margin:22px 0 8px;">Reviewer accountability</h3>';

        if ( empty( $map ) ) {
            $html .= '<p>No reviewers are assigned yet. Assign category reviewers on the Article/Blog Settings tab so Dynamic Content articles get a documented E-E-A-T review.</p>';
            if ( $missing_ct > 0 ) {
                $html .= '<p style="color:#b26a00;">' . number_format( $missing_ct ) . ' categor' . ( $missing_ct === 1 ? 'y' : 'ies' ) . ' posted an article this month with no reviewer assigned.</p>';
            }
            return $html;
        }

        $rows = array();
        foreach ( $map as $cat => $uid ) {
            $uid  = (int) $uid;
            $u    = get_userdata( $uid );
            $name = $u ? $u->display_name : ( 'User #' . $uid );
            $reviewed = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p
                 INNER JOIN {$wpdb->postmeta} m1 ON m1.post_id = p.ID AND m1.meta_key = '_dp_reviewed_by' AND m1.meta_value = %s
                 INNER JOIN {$wpdb->postmeta} m2 ON m2.post_id = p.ID AND m2.meta_key = '_dp_reviewed'    AND m2.meta_value = '1'
                 WHERE p.post_status = 'publish'",
                (string) $uid
            ) );
            $pending = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p
                 INNER JOIN {$wpdb->postmeta} m1 ON m1.post_id = p.ID AND m1.meta_key = '_dp_review_pending_uid' AND m1.meta_value = %s
                 INNER JOIN {$wpdb->postmeta} m2 ON m2.post_id = p.ID AND m2.meta_key = '_dp_review_pending'     AND m2.meta_value = '1'
                 WHERE p.post_status = 'publish'",
                (string) $uid
            ) );
            $rows[] = array( 'name' => $name, 'cat' => (string) $cat, 'reviewed' => $reviewed, 'pending' => $pending );
        }

        $html .= '<table cellspacing="0" cellpadding="8" style="border-collapse:collapse; width:100%; max-width:640px;">';
        $html .= '<thead><tr style="background:#337ab7; color:#fff; text-align:left;">'
               . '<th style="padding:8px;">Reviewer</th><th style="padding:8px;">Category</th>'
               . '<th style="padding:8px; text-align:right;">Reviewed</th>'
               . '<th style="padding:8px; text-align:right;">Pending</th></tr></thead><tbody>';
        $i = 0;
        foreach ( $rows as $r ) {
            $bg  = ( $i % 2 === 0 ) ? '#f8f9fa' : '#ffffff';
            $pend_style = ( $r['pending'] > 0 ) ? ' color:#b26a00; font-weight:bold;' : '';
            $html .= '<tr style="background:' . $bg . ';">'
                   . '<td style="padding:8px; border-bottom:1px solid #eee;">' . esc_html( $r['name'] ) . '</td>'
                   . '<td style="padding:8px; border-bottom:1px solid #eee;">' . esc_html( $r['cat'] ) . '</td>'
                   . '<td style="padding:8px; border-bottom:1px solid #eee; text-align:right;">' . number_format( (int) $r['reviewed'] ) . '</td>'
                   . '<td style="padding:8px; border-bottom:1px solid #eee; text-align:right;' . $pend_style . '">' . number_format( (int) $r['pending'] ) . '</td>'
                   . '</tr>';
            $i++;
        }
        $html .= '</tbody></table>';

        // Posting categories with no reviewer assigned.
        $cats = dp_client_report_saved_cats();
        $unassigned = array();
        foreach ( $cats as $c ) { if ( ! isset( $map[ $c ] ) ) { $unassigned[] = $c; } }
        if ( ! empty( $unassigned ) ) {
            $html .= '<p style="margin:8px 0 0; color:#b26a00;">No reviewer assigned for: ' . esc_html( implode( ', ', $unassigned ) ) . '.</p>';
        }
        if ( $missing_ct > 0 ) {
            $html .= '<p style="margin:4px 0 0; color:#b26a00;">' . number_format( $missing_ct ) . ' categor' . ( $missing_ct === 1 ? 'y' : 'ies' ) . ' posted an article this month with no reviewer to notify.</p>';
        }
        $html .= '<p style="margin:8px 0 0; color:#888; font-size:12px;">&ldquo;Pending&rdquo; are articles routed to a reviewer (daily-digest mode) that are not yet reviewed &mdash; a reviewer with pending items has not completed the reviews they were assigned. Internal management view.</p>';
        return $html;
    }
}

// --- Section: Content-mix pie (NEW: share of this month's page-view hits). ---
if ( ! function_exists( 'dp_client_report_sum_month_meta' ) ) {
    function dp_client_report_sum_month_meta( $ids ) {
        $sum = 0;
        foreach ( (array) $ids as $pid ) {
            $sum += (int) get_post_meta( (int) $pid, 'dynamic_post_views_current_month', true );
        }
        return $sum;
    }
}
if ( ! function_exists( 'dp_client_report_aos_month_hits' ) ) {
    function dp_client_report_aos_month_hits() {
        $ids = get_posts( array(
            'post_type'      => array( 'post', 'page' ),
            'post_status'    => 'publish',
            'posts_per_page' => 500,
            'fields'         => 'ids',
            'no_found_rows'  => true,
            'meta_key'       => '_dp_aos_generated',
        ) );
        $prefix = date( 'Y-m' );
        $sum = 0;
        foreach ( (array) $ids as $pid ) {
            $j = get_post_meta( (int) $pid, '_dp_pageviews', true );
            if ( empty( $j ) ) { continue; }
            $v = json_decode( $j, true );
            if ( ! is_array( $v ) ) { continue; }
            foreach ( $v as $day => $ct ) {
                if ( strpos( (string) $day, $prefix ) === 0 ) { $sum += (int) $ct; }
            }
        }
        return $sum;
    }
}
if ( ! function_exists( 'dp_client_report_pie_svg' ) ) {
    function dp_client_report_pie_svg( $slices, $total ) {
        $cx = 95; $cy = 95; $r = 85;
        $svg = '<svg viewBox="0 0 200 200" width="200" height="200" style="vertical-align:top;">';
        if ( $total <= 0 ) { return ''; }
        $angle = -90.0;
        foreach ( $slices as $sl ) {
            if ( $sl['value'] <= 0 ) { continue; }
            $frac  = $sl['value'] / $total;
            if ( $frac >= 0.99999 ) {
                $svg .= '<circle cx="' . $cx . '" cy="' . $cy . '" r="' . $r . '" fill="' . $sl['color'] . '"></circle>';
                continue;
            }
            $sweep = $frac * 360.0;
            $end   = $angle + $sweep;
            $x1 = $cx + $r * cos( deg2rad( $angle ) );
            $y1 = $cy + $r * sin( deg2rad( $angle ) );
            $x2 = $cx + $r * cos( deg2rad( $end ) );
            $y2 = $cy + $r * sin( deg2rad( $end ) );
            $large = ( $sweep > 180 ) ? 1 : 0;
            $svg .= '<path d="M ' . $cx . ' ' . $cy . ' L ' . round( $x1, 2 ) . ' ' . round( $y1, 2 )
                  . ' A ' . $r . ' ' . $r . ' 0 ' . $large . ' 1 ' . round( $x2, 2 ) . ' ' . round( $y2, 2 ) . ' Z" fill="' . $sl['color'] . '"></path>';
            $angle = $end;
        }
        $svg .= '</svg>';
        return $svg;
    }
}
if ( ! function_exists( 'dp_client_report_pie_section' ) ) {
    function dp_client_report_pie_section( $dp, $for_email = false ) {
        // DC = sum of this month's category reads (matches the Readership section).
        $dc = 0;
        foreach ( dp_client_report_saved_cats() as $cat ) {
            $dc += (int) $dp->get_category_views_this_month( $cat );
        }
        // Grok + White Papers = this month's page-hit meta the recorders write.
        $grok_ids = get_posts( array(
            'post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => 300,
            'fields' => 'ids', 'no_found_rows' => true,
            'meta_query' => array( array( 'key' => 'dynamicpost_id', 'value' => 'grok-', 'compare' => 'LIKE' ) ),
        ) );
        $grok_ids2 = array();
        foreach ( (array) $grok_ids as $gid ) {
            if ( strpos( (string) get_post_meta( (int) $gid, 'dynamicpost_id', true ), 'grok-' ) === 0 ) { $grok_ids2[] = (int) $gid; }
        }
        $grok = dp_client_report_sum_month_meta( $grok_ids2 );

        $wp = 0;
        if ( post_type_exists( 'dp_white_paper' ) ) {
            $wp_ids = get_posts( array( 'post_type' => 'dp_white_paper', 'post_status' => 'publish', 'posts_per_page' => 300, 'fields' => 'ids', 'no_found_rows' => true ) );
            $wp = dp_client_report_sum_month_meta( $wp_ids );
        }
        $aos = dp_client_report_aos_month_hits();

        // DC "News & Tools" pages (calculators/tools): this month's page hits.
        $tool_ids = get_posts( array(
            'post_type'      => array( 'page', 'post' ),
            'post_status'    => 'publish',
            'posts_per_page' => 500,
            'fields'         => 'ids',
            'no_found_rows'  => true,
            'meta_key'       => '_dynamic_content_key',
        ) );
        $tools = dp_client_report_sum_month_meta( $tool_ids );

        $slices = array(
            array( 'label' => 'Dynamic Content articles', 'value' => (int) $dc,   'color' => '#337ab7' ),
            array( 'label' => 'Grok articles',            'value' => (int) $grok, 'color' => '#5cb85c' ),
            array( 'label' => 'Areas of Service pages',   'value' => (int) $aos,  'color' => '#f0ad4e' ),
            array( 'label' => 'White Papers',             'value' => (int) $wp,    'color' => '#9b59b6' ),
            array( 'label' => 'Tools &amp; Calculators',  'value' => (int) $tools, 'color' => '#17a2b8' ),
        );
        $total = 0;
        foreach ( $slices as $sl ) { $total += (int) $sl['value']; }

        $html = '<h3 style="margin:6px 0 8px;">Content mix &mdash; where this month\'s reads come from</h3>';
        if ( $total <= 0 ) {
            return $html . '<p>No content page views recorded yet this month.</p>';
        }

        $legend = '<div style="display:inline-block; vertical-align:top; margin-left:14px;">';
        foreach ( $slices as $sl ) {
            $pct = round( ( $sl['value'] / $total ) * 100 );
            $legend .= '<div style="margin:4px 0; font-size:13px;">'
                     . '<span style="display:inline-block; width:12px; height:12px; background:' . $sl['color'] . '; border-radius:2px; margin-right:6px; vertical-align:middle;"></span>'
                     . esc_html( $sl['label'] ) . ' &mdash; <strong>' . number_format( (int) $sl['value'] ) . '</strong> (' . $pct . '%)</div>';
        }
        $legend .= '<div style="margin:8px 0 0; font-size:13px; color:#555;">Total this month: <strong>' . number_format( $total ) . '</strong></div>';
        $legend .= '</div>';

        if ( $for_email ) {
            // Email-safe content-mix chart: an inline-CSS stacked bar of the same slices
            // (email clients strip <svg>, so the on-page SVG pie would vanish). Same data + colors.
            $bar = '<table role="presentation" cellspacing="0" cellpadding="0" style="border-collapse:collapse; width:100%; max-width:520px; margin:4px 0 10px;"><tr>';
            foreach ( $slices as $sl ) {
                if ( (int) $sl['value'] <= 0 ) { continue; }
                $w    = round( ( (int) $sl['value'] / $total ) * 100, 2 );
                $bar .= '<td style="background:' . $sl['color'] . '; width:' . $w . '%; height:26px; line-height:26px; font-size:1px;">&nbsp;</td>';
            }
            $bar .= '</tr></table>';
            // Per-category rows — the color lives in a REAL <td> cell (the one background
            // element email clients render; the empty-<span> swatch in $legend gets stripped
            // by Outlook/Gmail). Each row: color | label | count (percent) | mini-bar. The
            // stacked bar above stays for the whole-picture proportion.
            $rowtbl = '<table role="presentation" cellspacing="0" cellpadding="0" style="border-collapse:collapse; width:100%; max-width:520px; font-size:13px;">';
            foreach ( $slices as $sl ) {
                if ( (int) $sl['value'] <= 0 ) { continue; }
                $pct  = (int) round( ( (int) $sl['value'] / $total ) * 100 );
                $mini = '<table role="presentation" cellspacing="0" cellpadding="0" style="border-collapse:collapse; width:100px;"><tr>'
                      . ( $pct > 0   ? '<td style="background:' . $sl['color'] . '; width:' . $pct . '%; height:10px; font-size:1px; line-height:10px;">&nbsp;</td>' : '' )
                      . ( $pct < 100 ? '<td style="background:#e5e5e5; width:' . ( 100 - $pct ) . '%; height:10px; font-size:1px; line-height:10px;">&nbsp;</td>' : '' )
                      . '</tr></table>';
                $rowtbl .= '<tr>'
                         . '<td style="background:' . $sl['color'] . '; width:14px; font-size:1px; line-height:1px;">&nbsp;</td>'
                         . '<td style="padding:4px 8px;">' . esc_html( $sl['label'] ) . '</td>'
                         . '<td style="padding:4px 8px; text-align:right; white-space:nowrap;"><strong>' . number_format( (int) $sl['value'] ) . '</strong> (' . $pct . '%)</td>'
                         . '<td style="padding:4px 0; width:100px;">' . $mini . '</td>'
                         . '</tr>';
            }
            $rowtbl .= '<tr><td></td><td colspan="3" style="padding:6px 8px 2px; color:#555;">Total this month: <strong>' . number_format( $total ) . '</strong></td></tr>';
            $rowtbl .= '</table>';
            $html .= $bar . $rowtbl;
        } else {
            $html .= '<div style="white-space:nowrap;">' . dp_client_report_pie_svg( $slices, $total ) . $legend . '</div>';
        }
        $html .= '<p style="margin:8px 0 0; color:#888; font-size:12px;">Share of this month&rsquo;s content page views. FAQs are counted inside their host article (a subset of Dynamic Content reads, not a separate slice). Peer-review and attestation seals are measured as impressions &mdash; see Trust &amp; credibility.</p>';
        $dp_tsig = dp_client_report_trust_signals();
        $html .= '<div style="margin:12px 0 0; padding:10px 12px; background:#f6f7f7; border-radius:5px; max-width:640px;">';
        $html .= '<div style="font-size:13px; font-weight:600; color:#333; margin:0 0 3px;">Trust signals this month</div>';
        $html .= '<div style="font-size:13px; color:#555;"><strong>' . number_format( $dp_tsig['impressions'] ) . '</strong> seal impressions <span style="color:#888;">(peer-review, white-paper &amp; reviewed badges shown to visitors)</span> &middot; <strong>' . number_format( $dp_tsig['peer'] ) . '</strong> peer endorsements displayed &middot; <strong>' . number_format( $dp_tsig['sealed'] ) . '</strong> compliance-sealed records</div>';
        $html .= '</div>';
        return $html;
    }
}

// --- Section: Content freshness (NEW: API-vs-blog counts + version status). ---
if ( ! function_exists( 'dp_client_report_freshness_section' ) ) {
    function dp_client_report_freshness_section() {
        global $wpdb;
        $counts  = get_option( 'dynamic_post_category_counts', array() );
        $updates = (int) $wpdb->get_var(
            "SELECT COUNT(DISTINCT pm.post_id) FROM {$wpdb->postmeta} pm
             INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE pm.meta_key = '_dp_version_available' AND pm.meta_value = '1' AND p.post_status = 'publish'"
        );

        $html = '<h3 style="margin:22px 0 8px;">Content freshness</h3>';
        if ( is_array( $counts ) && ! empty( $counts ) ) {
            $html .= '<table cellspacing="0" cellpadding="8" style="border-collapse:collapse; width:100%; max-width:640px;">';
            $html .= '<thead><tr style="background:#337ab7; color:#fff; text-align:left;">'
                   . '<th style="padding:8px;">Category</th><th style="padding:8px; text-align:right;">In API</th>'
                   . '<th style="padding:8px; text-align:right;">In your blog</th></tr></thead><tbody>';
            $i = 0;
            foreach ( $counts as $cat => $pair ) {
                if ( ! is_array( $pair ) ) { continue; }
                $api  = isset( $pair['api'] ) ? (int) $pair['api'] : 0;
                $blog = isset( $pair['blog'] ) ? (int) $pair['blog'] : 0;
                $bg   = ( $i % 2 === 0 ) ? '#f8f9fa' : '#ffffff';
                $html .= '<tr style="background:' . $bg . ';">'
                       . '<td style="padding:8px; border-bottom:1px solid #eee;">' . esc_html( (string) $cat ) . '</td>'
                       . '<td style="padding:8px; border-bottom:1px solid #eee; text-align:right;">' . number_format( $api ) . '</td>'
                       . '<td style="padding:8px; border-bottom:1px solid #eee; text-align:right;">' . number_format( $blog ) . '</td></tr>';
                $i++;
            }
            $html .= '</tbody></table>';
        } else {
            $html .= '<p>No category counts recorded yet. They populate after the first article retrieval.</p>';
        }
        if ( $updates > 0 ) {
            $html .= '<p style="margin:8px 0 0; color:#b26a00;">' . number_format( $updates ) . ' article' . ( $updates === 1 ? '' : 's' ) . ' show a newer version <strong>Available</strong> (the monthly auto-update has not run yet for them).</p>';
        } else {
            $html .= '<p style="margin:8px 0 0; color:#2e7d32;">All current-month articles are on their latest version.</p>';
        }
        $html .= '<p style="margin:6px 0 0; color:#888; font-size:12px;">&ldquo;In API&rdquo; is what Dynamic Content offers for each category; &ldquo;In your blog&rdquo; is what is currently published on this site.</p>';
        return $html;
    }
}

// --- Section: SEO footprint (NEW: Linkmaster + Areas of Service + FAQ config). ---
if ( ! function_exists( 'dp_client_report_seo_section' ) ) {
    function dp_client_report_seo_section() {
        global $wpdb;
        $lm_map  = get_option( 'dp_linkmaster_map', array() );
        $lm_ct   = is_array( $lm_map ) ? count( $lm_map ) : 0;
        $lm_on   = ( (string) get_option( 'dp_linkmaster_enabled', '' ) === '1' ) ? 'On' : 'Off';
        $lm_max  = (int) get_option( 'dp_linkmaster_max_per_post', 0 );
        $cities  = get_option( 'dp_aos_cities', array() );
        $keywords= get_option( 'dp_aos_keywords', array() );
        $city_ct = is_array( $cities ) ? count( $cities ) : 0;
        $kw_ct   = is_array( $keywords ) ? count( $keywords ) : 0;
        $aos_gen = (int) $wpdb->get_var(
            "SELECT COUNT(DISTINCT pm.post_id) FROM {$wpdb->postmeta} pm
             INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE pm.meta_key = '_dp_aos_generated' AND pm.meta_value = '1' AND p.post_status = 'publish'"
        );
        $faq_ct  = (int) $wpdb->get_var(
            "SELECT COUNT(DISTINCT pm.post_id) FROM {$wpdb->postmeta} pm
             INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE pm.meta_key = '_dp_faq_auto' AND p.post_status = 'publish'"
        );

        $rows = array(
            array( 'Linkmaster', $lm_on . ' &mdash; ' . number_format( $lm_ct ) . ' keyword link' . ( $lm_ct === 1 ? '' : 's' ) . ' mapped' . ( $lm_max > 0 ? ', up to ' . number_format( $lm_max ) . ' per post' : '' ) ),
            array( 'Areas of Service pages', number_format( $aos_gen ) . ' published' ),
            array( 'AoS coverage configured', number_format( $city_ct ) . ' cit' . ( $city_ct === 1 ? 'y' : 'ies' ) . ' &times; ' . number_format( $kw_ct ) . ' service keyword' . ( $kw_ct === 1 ? '' : 's' ) ),
            array( 'Articles with an FAQ', number_format( $faq_ct ) ),
        );
        $html  = '<h3 style="margin:22px 0 8px;">SEO footprint</h3>';
        $html .= '<table cellspacing="0" cellpadding="8" style="border-collapse:collapse; width:100%; max-width:640px;"><tbody>';
        $r = 0;
        foreach ( $rows as $pair ) {
            $bg = ( $r % 2 === 0 ) ? '#f8f9fa' : '#ffffff';
            $html .= '<tr style="background:' . $bg . ';">'
                   . '<th style="padding:8px; text-align:left; border-bottom:1px solid #eee; width:45%;">' . $pair[0] . '</th>'
                   . '<td style="padding:8px; border-bottom:1px solid #eee;">' . $pair[1] . '</td></tr>';
            $r++;
        }
        $html .= '</tbody></table>';
        $html .= '<p style="margin:6px 0 0; color:#888; font-size:12px;">Linkmaster links are applied when a page is viewed, to any content containing your mapped keywords, so they are not counted per post.</p>';
        return $html;
    }
}

// --- Section: Structured data / schema emitting (NEW: honest "emitting" count). ---
if ( ! function_exists( 'dp_client_report_schema_section' ) ) {
    function dp_client_report_schema_section() {
        global $wpdb;
        $dc = (int) $wpdb->get_var(
            "SELECT COUNT(DISTINCT pm.post_id) FROM {$wpdb->postmeta} pm
             INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE pm.meta_key = '_dynamic_post_json_ld' AND pm.meta_value = '1' AND p.post_status = 'publish'"
        );
        $aos = (int) $wpdb->get_var(
            "SELECT COUNT(DISTINCT pm.post_id) FROM {$wpdb->postmeta} pm
             INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
             WHERE pm.meta_key = '_dp_aos_generated' AND pm.meta_value = '1' AND p.post_status = 'publish'"
        );
        $wp = 0;
        if ( post_type_exists( 'dp_white_paper' ) ) {
            $wp = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'dp_white_paper' AND post_status = 'publish'" );
        }
        $total = $dc + $aos + $wp;

        $rows = array(
            array( 'Dynamic Content articles', number_format( $dc ) ),
            array( 'Areas of Service pages',   number_format( $aos ) ),
            array( 'White Papers',             number_format( $wp ) ),
        );
        $html  = '<h3 style="margin:22px 0 8px;">Structured data (schema)</h3>';
        $html .= '<p style="margin:0 0 8px;font-size:18px;font-weight:bold;color:#337ab7;">' . number_format( $total )
               . ' <span style="font-size:13px;font-weight:normal;color:#666;">pages emitting schema markup</span></p>';
        $html .= '<table cellspacing="0" cellpadding="8" style="border-collapse:collapse; width:100%; max-width:640px;"><tbody>';
        $r = 0;
        foreach ( $rows as $pair ) {
            $bg = ( $r % 2 === 0 ) ? '#f8f9fa' : '#ffffff';
            $html .= '<tr style="background:' . $bg . ';">'
                   . '<th style="padding:8px; text-align:left; border-bottom:1px solid #eee; width:60%;">' . $pair[0] . '</th>'
                   . '<td style="padding:8px; border-bottom:1px solid #eee; text-align:right;">' . $pair[1] . '</td></tr>';
            $r++;
        }
        $html .= '</tbody></table>';
        $html .= '<p style="margin:6px 0 0; color:#888; font-size:12px;">Counts pages that output structured-data (JSON-LD) markup for search engines. This confirms the markup is present and shipping; whether a search engine displays a rich result is decided by the search engine.</p>';
        return $html;
    }
}

// --- Section: Content engagement (NEW: Linkmaster + Like & Share clicks). ---
if ( ! function_exists( 'dp_client_report_engagement_section' ) ) {
    function dp_client_report_engagement_section() {
        $data = get_option( 'dp_cta_clicks', array() );
        if ( ! is_array( $data ) ) { $data = array(); }
        $rows = array(
            array( 'label' => 'Internal links clicked (Linkmaster)', 'url' => '', 'now' => dp_client_report_cta_now( $data, 'linkmaster' ), 'all' => ( isset( $data['linkmaster']['lifetime'] ) ? (int) $data['linkmaster']['lifetime'] : 0 ) ),
            array( 'label' => 'Source links clicked (Grok citations)', 'url' => '', 'now' => dp_client_report_cta_now( $data, 'source' ), 'all' => ( isset( $data['source']['lifetime'] ) ? (int) $data['source']['lifetime'] : 0 ) ),
            array( 'label' => 'Like &amp; Share opened',             'url' => '', 'now' => dp_client_report_cta_now( $data, 'likeshare' ),  'all' => ( isset( $data['likeshare']['lifetime'] ) ? (int) $data['likeshare']['lifetime'] : 0 ) ),
            array( 'label' => 'Copied as website link (HTML)',       'url' => '', 'now' => dp_client_report_cta_now( $data, 'copyhtml' ),   'all' => ( isset( $data['copyhtml']['lifetime'] ) ? (int) $data['copyhtml']['lifetime'] : 0 ) ),
            array( 'label' => 'Copied plain link',                   'url' => '', 'now' => dp_client_report_cta_now( $data, 'copylink' ),   'all' => ( isset( $data['copylink']['lifetime'] ) ? (int) $data['copylink']['lifetime'] : 0 ) ),
        );
        $html  = '<h3 style="margin:22px 0 8px;">Content engagement</h3>';
        $html .= dp_client_report_reads_table( 'Action', $rows, true, 'This month', 'All time' );
        $html .= '<p style="margin:6px 0 0; color:#888; font-size:12px;">Reader interactions with your content (internal links, and the Like &amp; Share box). Counted once per visitor / action / article per day; bots excluded.</p>';
        return $html;
    }
}

// --- Section: Site Health snapshot (mirrors the DP Health tab). ---
if ( ! function_exists( 'dp_client_report_health_section' ) ) {
    function dp_client_report_health_section( $dp ) {
        $counts = dp_client_report_dc_counts();

        $last_import = get_option( 'dynamic_post_last_import', '' );
        $last_pull   = ( $last_import !== '' ) ? $last_import : 'No successful pull recorded yet';

        $now  = current_time( 'timestamp' );
        $year = (int) date( 'Y', $now );
        $mon  = (int) date( 'n', $now );
        $day  = (int) date( 'j', $now );
        if ( $day < 2 ) {
            $next_pull_ts = mktime( 23, 55, 0, $mon, 2, $year );
        } else {
            $nm = $mon + 1; $ny = $year;
            if ( $nm > 12 ) { $nm = 1; $ny++; }
            $next_pull_ts = mktime( 23, 55, 0, $nm, 2, $ny );
        }

        $ver_next   = wp_next_scheduled( 'dynamic_post_daily_version_check' );
        $prune_next = wp_next_scheduled( 'dynamic_post_pvtracker_prune' );
        $fmt = 'M j, Y g:i A';

        $grok_unlimited = is_callable( array( $dp, 'is_grok_unlimited_site' ) ) ? (bool) $dp->is_grok_unlimited_site() : false;
        $grok_std       = is_callable( array( $dp, 'get_grok_monthly_count' ) ) ? (int) $dp->get_grok_monthly_count() : 0;
        $grok_ver       = is_callable( array( $dp, 'get_grok_monthly_count_verified' ) ) ? (int) $dp->get_grok_monthly_count_verified() : 0;
        if ( $grok_unlimited ) {
            $grok_txt = $grok_std . ' standard + ' . $grok_ver . ' verified &mdash; Unlimited (test / internal site)';
        } else {
            $grok_txt = $grok_std . ' standard + ' . $grok_ver . ' verified';
        }

        $rows = array(
            array( 'API last-pulled', esc_html( $last_pull ) ),
            array( 'Total Dynamic Content articles in WP (published)', number_format( (int) $counts['total'] ) ),
            array( 'DC articles older than 3 months still in WP', number_format( (int) $counts['older_3mo'] ) ),
            array( 'DC articles in Trash (will not be re-imported)', number_format( (int) $counts['trash'] ) ),
            array( 'Next monthly article pull', esc_html( date_i18n( 'M j, Y', $next_pull_ts ) ) . ' at 11:55 PM' ),
            array( 'Daily version-check cron &mdash; next run', $ver_next ? esc_html( date_i18n( $fmt, $ver_next ) ) : 'Not scheduled' ),
            array( 'Page-view prune cron &mdash; next run', $prune_next ? esc_html( date_i18n( $fmt, $prune_next ) ) : 'Not scheduled' ),
            array( 'Grok (xAI) usage this month', $grok_txt ),
        );

        $html  = '<h3 style="margin:22px 0 8px;">Site health</h3>';
        $html .= '<table cellspacing="0" cellpadding="8" style="border-collapse:collapse; width:100%; max-width:640px;"><tbody>';
        $r = 0;
        foreach ( $rows as $pair ) {
            $bg = ( $r % 2 === 0 ) ? '#f8f9fa' : '#ffffff';
            $html .= '<tr style="background:' . $bg . ';">'
                   . '<th style="padding:8px; text-align:left; border-bottom:1px solid #eee; width:60%;">' . $pair[0] . '</th>'
                   . '<td style="padding:8px; border-bottom:1px solid #eee;">' . $pair[1] . '</td>'
                   . '</tr>';
            $r++;
        }
        $html .= '</tbody></table>';
        return $html;
    }
}

// --- Build the full report HTML (used by BOTH the page and the email). ---
if ( ! function_exists( 'dp_client_report_build_html' ) ) {
    function dp_client_report_build_html( $for_email = false ) {
        $site  = get_bloginfo( 'name' );
        $month = date_i18n( 'F Y' );

        $html  = '<div style="font-family:Arial,Helvetica,sans-serif; color:#333;">';
        $dp_cr_logo = (string) get_option( 'dp_client_report_logo', '' );
        if ( $dp_cr_logo !== '' ) {
            $html .= '<div style="margin:0 0 10px;"><img src="' . esc_url( $dp_cr_logo ) . '" alt="' . esc_attr( $site ) . '" style="max-height:64px; max-width:280px; height:auto;"></div>';
        } else {
            // Default (all tiers): the site's OWN logo — the theme custom logo (.custom-logo),
            // falling back to the site icon, else just the site name shown below.
            $dp_cr_site_logo = '';
            $dp_cr_logo_id   = get_theme_mod( 'custom_logo' );
            if ( $dp_cr_logo_id ) {
                $dp_cr_site_logo = (string) wp_get_attachment_image_url( $dp_cr_logo_id, 'full' );
            }
            if ( $dp_cr_site_logo === '' && function_exists( 'get_site_icon_url' ) ) {
                $dp_cr_site_logo = (string) get_site_icon_url( 96 );
            }
            if ( $dp_cr_site_logo !== '' ) {
                $html .= '<div style="margin:0 0 10px;"><img src="' . esc_url( $dp_cr_site_logo ) . '" alt="' . esc_attr( $site ) . '" style="max-height:56px; max-width:220px; height:auto;"></div>';
            }
        }
        $html .= '<h2 style="margin:0 0 4px;">' . esc_html( $site ) . '</h2>';
        $html .= '<p style="margin:0 0 6px; color:#666;">Client report &mdash; ' . esc_html( $month ) . '</p>';

        if ( ! class_exists( 'Post_Type_Dynamic_Post' ) ) {
            return $html . '<p>Report data is temporarily unavailable.</p></div>';
        }
        $dp = new Post_Type_Dynamic_Post();

        $html .= dp_client_report_pie_section( $dp, $for_email );
        $html .= dp_client_report_readership_section( $dp );
        $html .= dp_client_report_top_section( $dp );
        $html .= dp_client_report_trust_section( $dp );
        $html .= dp_client_report_reviewers_section();
        $html .= dp_client_report_white_paper_section();
        $html .= dp_client_report_grok_section();
        $html .= dp_client_report_faq_section();
        $html .= dp_client_report_impressions_section();
        $html .= dp_client_report_cta_section( $dp );
        $html .= dp_client_report_engagement_section();
        $html .= dp_client_report_ada_section();
        $html .= dp_client_report_freshness_section();
        $html .= dp_client_report_seo_section();
        $html .= dp_client_report_schema_section();
        $html .= dp_client_report_health_section( $dp );
        // "Powered by Dynamic Post" ALWAYS stays on the base-plugin (spoke) report — on-page
        // and its own email. The logo can differ (Different logo URL, all tiers), but the branding
        // never comes off here. White-label (removing this line) is a DP Agency-only feature,
        // applied only when the HUB composes the report. The client_report_whitelabel cap is read
        // hub-side in DP Agency, NOT here.
        $html .= '<hr style="margin:20px 0 8px; border:none; border-top:1px solid #eee;">';
        $html .= '<p style="margin:0; text-align:center; color:#999; font-size:12px;">Powered by <strong>Dynamic Post</strong></p>';
        $html .= '</div>';
        return $html;
    }
}

// --- Admin page renderer ---
if ( ! function_exists( 'dp_client_report_render_page' ) ) {
    function dp_client_report_render_page() {
        if ( ! current_user_can( 'manage_options' ) ) { return; }
        $preview = dp_client_report_build_html();
        $nonce   = wp_create_nonce( 'dp_client_report_nonce' );
        $cur     = wp_get_current_user();
        $to      = ( $cur && ! empty( $cur->user_email ) ) ? $cur->user_email : get_option( 'admin_email' );
        $cr_enabled   = ( get_option( 'dp_client_report_enabled', '' ) === '1' );
        $cr_recipient = (string) get_option( 'dp_client_report_recipient', '' );
        $cr_dest      = ( $cr_recipient !== '' ) ? $cr_recipient : $to;
        $cr_send_day  = (int) get_option( 'dp_client_report_send_day', 1 );
        $cr_logo      = (string) get_option( 'dp_client_report_logo', '' );
        if ( $cr_send_day < 1 || $cr_send_day > 28 ) { $cr_send_day = 1; }
        $cr_last_sent = (string) get_option( 'dp_client_report_last_sent', '' );
        ?>
        <div class="wrap">
            <style>
            .dp-cr-print-only { display:none; }
            @page { margin: 0.7in; }
            @media print {
                #adminmenumain, #adminmenuback, #adminmenuwrap, #wpadminbar, #wpfooter,
                #screen-meta, #screen-meta-links, .notice, .update-nag, .dp-no-print,
                .dp-cr-print-btn { display:none !important; }
                #wpcontent, #wpbody-content { margin-left:0 !important; padding-left:0 !important; }
                html.wp-toolbar { padding-top:0 !important; }
                .wrap { margin:0 !important; }
                body { background:#fff !important; }
                .dp-cr-report-box { border:0 !important; padding:0 !important; margin:0 !important; max-width:none !important; }
                svg, table { break-inside:avoid; }
            }
            </style>
            <h1 class="dp-no-print">Client Report</h1>
            <p class="dp-no-print">A monthly report for this site, built entirely from data already stored locally (no API calls). Use the button below to send a copy now, or Print / Save as PDF for the full version with charts.</p>
            <button type="button" class="button dp-cr-print-btn" onclick="window.print()" style="margin:0 0 12px;">Print / Save as PDF</button>
            <div class="dp-cr-report-box" style="background:#fff; border:1px solid #ddd; border-radius:6px; padding:18px; max-width:680px; margin:14px 0;">
                <?php
                // Report HTML is built locally; every dynamic value is esc_html()'d /
                // esc_url()'d at build time, so it is echoed as-is (the surrounding
                // table markup is intentional and must not be escaped).
                echo $preview; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                ?>
            </div>
            <div class="dp-no-print">
            <h2 style="margin-top:22px;">Monthly delivery</h2>
            <p>
                <label><input type="checkbox" id="dp_cr_enabled" <?php checked( $cr_enabled ); ?>> Email this report automatically each month</label>
            </p>
            <p>
                <label for="dp_cr_recipient"><strong>Send to:</strong></label><br>
                <input type="email" id="dp_cr_recipient" class="regular-text" value="<?php echo esc_attr( $cr_recipient ); ?>" placeholder="<?php echo esc_attr( $to ); ?>" style="min-width:320px;">
                <br><span style="color:#888;">Leave blank to use your account email (<?php echo esc_html( $to ); ?>).</span>
            </p>
            <p>
                <label for="dp_cr_sendday"><strong>Send on day of month:</strong></label>
                <select id="dp_cr_sendday">
                    <?php for ( $d = 1; $d <= 28; $d++ ) { echo '<option value="' . (int) $d . '"' . selected( $cr_send_day, $d, false ) . '>' . (int) $d . '</option>'; } ?>
                </select>
                <span style="color:#888;">Sends once a month, on or after this day (1&ndash;28).</span>
                <br><span style="color:#888;">Last automatic send: <strong><?php echo $cr_last_sent !== '' ? esc_html( $cr_last_sent ) : 'not yet'; ?></strong></span>
            </p>
            <p>
                <label for="dp_cr_logo"><strong>Different logo URL (optional):</strong></label><br>
                <input type="url" id="dp_cr_logo" class="regular-text" value="<?php echo esc_attr( $cr_logo ); ?>" placeholder="https://example.com/logo.png" style="min-width:320px;">
                <br><span style="color:#888;">Shown at the top of the report and the emailed copy. Leave blank for none.</span>
            </p>
            <p>
                <button type="button" class="button" id="dp_cr_save_btn" data-nonce="<?php echo esc_attr( $nonce ); ?>">Save delivery settings</button>
                <span id="dp_cr_save_status" style="margin-left:10px; color:#50575e;"></span>
            </p>
            <p>
                <button type="button" class="button button-primary" id="dp_client_report_send_btn" data-nonce="<?php echo esc_attr( $nonce ); ?>">
                    Send report now
                </button>
                <span id="dp_client_report_send_status" style="margin-left:10px; color:#50575e;"></span>
            </p>
            <p style="color:#888;">The report is emailed to <strong><?php echo esc_html( $cr_dest ); ?></strong>. This is also who the monthly report will go to once turned on.</p>
            </div><!-- /.dp-no-print -->
        </div>
        <script>
        (function($){
            var $btn = $('#dp_client_report_send_btn');
            if ( ! $btn.length ) { return; }
            var $status = $('#dp_client_report_send_status');
            $btn.on('click', function(){
                $btn.prop('disabled', true);
                $status.css('color', '#50575e').text('Sending\u2026');
                $.post(ajaxurl, {
                    action: 'dp_client_report_send_test',
                    nonce: $btn.data('nonce')
                }).done(function(r){
                    $btn.prop('disabled', false);
                    if ( r && r.success ) {
                        $status.css('color', '#2e7d32').text( (r.data && r.data.message) ? r.data.message : 'Sent.' );
                    } else {
                        $status.css('color', '#b32d2e').text( (r && r.data) ? r.data : 'Send failed.' );
                    }
                }).fail(function(x){
                    $btn.prop('disabled', false);
                    $status.css('color', '#b32d2e').text('Request failed (HTTP ' + (x && x.status ? x.status : '?') + ').');
                });
            });
            var $save = $('#dp_cr_save_btn');
            if ( $save.length ) {
                var $sstatus = $('#dp_cr_save_status');
                $save.on('click', function(){
                    $save.prop('disabled', true);
                    $sstatus.css('color', '#50575e').text('Saving\u2026');
                    $.post(ajaxurl, {
                        action: 'dp_client_report_save_settings',
                        nonce: $save.data('nonce'),
                        enabled: $('#dp_cr_enabled').is(':checked') ? '1' : '0',
                        recipient: $('#dp_cr_recipient').val(),
                        send_day: $('#dp_cr_sendday').val(),
                        logo: $('#dp_cr_logo').val()
                    }).done(function(r){
                        $save.prop('disabled', false);
                        if ( r && r.success ) { $sstatus.css('color', '#2e7d32').text( (r.data && r.data.message) ? r.data.message : 'Saved.' ); }
                        else { $sstatus.css('color', '#b32d2e').text( (r && r.data) ? r.data : 'Save failed.' ); }
                    }).fail(function(x){
                        $save.prop('disabled', false);
                        $sstatus.css('color', '#b32d2e').text('Request failed (HTTP ' + (x && x.status ? x.status : '?') + ').');
                    });
                });
            }
        })(jQuery);
        </script>
        <?php
    }
}

// --- AJAX: email a report to the current admin ---
if ( ! function_exists( 'dp_client_report_ajax_send_test' ) ) {
    function dp_client_report_ajax_send_test() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Permission denied.' );
        }
        if ( ! check_ajax_referer( 'dp_client_report_nonce', 'nonce', false ) ) {
            wp_send_json_error( 'Security check failed. Reload the page and try again.' );
        }
        $cur = wp_get_current_user();
        $admin_to = ( $cur && ! empty( $cur->user_email ) ) ? $cur->user_email : get_option( 'admin_email' );
        $to = (string) get_option( 'dp_client_report_recipient', '' );
        if ( $to === '' ) { $to = $admin_to; }
        if ( empty( $to ) || ! is_email( $to ) ) {
            wp_send_json_error( 'No valid recipient set (and no valid account email to fall back on).' );
        }
        $subject = 'Client Report - ' . get_bloginfo( 'name' ) . ' - ' . date_i18n( 'F Y' );
        $body    = dp_client_report_build_html( true );
        $headers = array( 'Content-Type: text/html; charset=UTF-8' );
        $sent    = wp_mail( $to, $subject, $body, $headers );
        if ( $sent ) {
            wp_send_json_success( array( 'message' => 'Report sent to ' . $to . '.' ) );
        }
        wp_send_json_error( 'The email could not be sent. Check this site\'s email/SMTP configuration.' );
    }
    add_action( 'wp_ajax_dp_client_report_send_test', 'dp_client_report_ajax_send_test' );
}

// --- AJAX: save monthly-delivery settings (Increment 2: recipient + on/off). ---
if ( ! function_exists( 'dp_client_report_ajax_save_settings' ) ) {
    function dp_client_report_ajax_save_settings() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Permission denied.' );
        }
        if ( ! check_ajax_referer( 'dp_client_report_nonce', 'nonce', false ) ) {
            wp_send_json_error( 'Security check failed. Reload the page and try again.' );
        }
        $enabled = ( isset( $_POST['enabled'] ) && $_POST['enabled'] === '1' ) ? '1' : '';
        update_option( 'dp_client_report_enabled', $enabled, false );

        $raw = isset( $_POST['recipient'] ) ? trim( (string) $_POST['recipient'] ) : '';
        if ( $raw === '' ) {
            update_option( 'dp_client_report_recipient', '', false ); // blank = use account email
        } else {
            $email = sanitize_email( $raw );
            if ( ! is_email( $email ) ) {
                wp_send_json_error( 'That does not look like a valid email address.' );
            }
            update_option( 'dp_client_report_recipient', $email, false );
        }

        $send_day = isset( $_POST['send_day'] ) ? (int) $_POST['send_day'] : 1;
        if ( $send_day < 1 || $send_day > 28 ) { $send_day = 1; }
        update_option( 'dp_client_report_send_day', $send_day, false );

        $logo_raw = isset( $_POST['logo'] ) ? trim( (string) $_POST['logo'] ) : '';
        $logo = ( $logo_raw === '' ) ? '' : esc_url_raw( $logo_raw );
        update_option( 'dp_client_report_logo', $logo, false );

        $msg = ( $enabled === '1' ) ? 'Saved. Monthly send is ON.' : 'Saved. Monthly send is OFF.';
        wp_send_json_success( array( 'message' => $msg ) );
    }
    add_action( 'wp_ajax_dp_client_report_save_settings', 'dp_client_report_ajax_save_settings' );
}

// --- Monthly delivery cron (Increment 3): sends the report once a month to the
//     configured recipient. Hung on a daily event that only ACTS on/after the chosen
//     send day, guarded by a per-month "last sent" marker (so it fires once, and still
//     catches a missed day if WP-cron didn't run exactly on the day). API-down-safe
//     (reads only local data); wrapped so a cron run can never fatal; a failed wp_mail
//     is a silent no-op with no retry storm. ---
if ( ! function_exists( 'dp_client_report_cron_run' ) ) {
    function dp_client_report_cron_run() {
        try {
            if ( get_option( 'dp_client_report_enabled', '' ) !== '1' ) { return; } // off
            $send_day = (int) get_option( 'dp_client_report_send_day', 1 );
            if ( $send_day < 1 || $send_day > 28 ) { $send_day = 1; }
            if ( (int) date( 'j' ) < $send_day ) { return; } // not yet the send day this month
            $month_key = date( 'Y-m' );
            if ( get_option( 'dp_client_report_last_sent', '' ) === $month_key ) { return; } // already sent this month

            $to = (string) get_option( 'dp_client_report_recipient', '' );
            if ( $to === '' ) { $to = (string) get_option( 'admin_email', '' ); }
            if ( $to === '' || ! is_email( $to ) ) { return; } // no valid recipient
            if ( ! function_exists( 'dp_client_report_build_html' ) || ! class_exists( 'Post_Type_Dynamic_Post' ) ) { return; }

            $subject = 'Client Report - ' . get_bloginfo( 'name' ) . ' - ' . date_i18n( 'F Y' );
            $body    = dp_client_report_build_html( true );
            $headers = array( 'Content-Type: text/html; charset=UTF-8' );
            wp_mail( $to, $subject, $body, $headers );

            // Mark attempted this month regardless of wp_mail result: the day gate already
            // limits this to one attempt per month, so we never retry-storm.
            update_option( 'dp_client_report_last_sent', $month_key, false );
        } catch ( \Throwable $e ) {
            // A cron run must never fatal.
        }
    }
    add_action( 'dp_client_report_daily', 'dp_client_report_cron_run' );
}
if ( ! function_exists( 'dp_client_report_schedule_cron' ) ) {
    function dp_client_report_schedule_cron() {
        if ( ! wp_next_scheduled( 'dp_client_report_daily' ) ) {
            wp_schedule_event( time(), 'daily', 'dp_client_report_daily' );
        }
    }
    add_action( 'init', 'dp_client_report_schedule_cron' );
}
