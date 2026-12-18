<?php
/**
 * Dynamic Post — PHP Memory Scan  (site-health tool)
 * ---------------------------------------------------------------------------
 * 1) RECORDER (every request, tiny): shutdown hook keeps a rolling MAX real
 *    peak per request type in a transient, applies a 25% safety margin, and if
 *    the margined worst case is in the danger zone it stores a persistent
 *    alert + logs one throttled breadcrumb. (The always-on alert is based on
 *    the REAL measured peak — accurate and cheap.)
 *
 * 2) PROACTIVE NOTICE (admin_notices): danger warning shown on EVERY admin
 *    page, so the admin sees it without visiting this page. During a total OOM
 *    no PHP notice can render — the error-log breadcrumb is the record then.
 *
 * 3) SCAN PAGE (admin-only): real measured peaks (the honest number), a
 *    per-plugin EXPECTED-PEAK estimate (PHP code size x a calibration factor),
 *    a recommended memory_limit for the detected site type, the WP_MEMORY_LIMIT
 *    mismatch check, and a reset button.
 *
 * ON THE PER-PLUGIN ESTIMATE (honest framing): PHP cannot bill runtime memory
 * to a plugin from one request, and code size alone hugely understates heavy
 * plugins (Elementor is ~6 MB of PHP but ~256 MB at runtime). So the per-plugin
 * figure here is an EXPECTED PEAK = code size x DP_MEMSCAN_PEAK_FACTOR, a
 * deliberately CONSERVATIVE projection so an admin provisions enough RAM to
 * keep the site live. It is labeled "expected peak (estimated)", shown next to
 * the REAL measured peak so it is never mistaken for a measurement.
 *
 * SAFETY (per project coding rules):
 *   - No posts touched, no DP settings changed, no article filters registered.
 *   - Cannot affect article visibility or deletion.
 *   - State written: diagnostic keys only (dp_memscan_peaks, dp_memscan_alert,
 *     dp_memscan_logged, user meta dp_memscan_dismissed_level).
 * ---------------------------------------------------------------------------
 */

if ( ! defined( 'ABSPATH' ) ) { exit; } // no direct access

// Free-headroom thresholds (MB, after the safety margin) for the REAL-peak verdict.
if ( ! defined( 'DP_MEMSCAN_GREEN_MB' ) )  { define( 'DP_MEMSCAN_GREEN_MB', 100 ); }
if ( ! defined( 'DP_MEMSCAN_YELLOW_MB' ) ) { define( 'DP_MEMSCAN_YELLOW_MB', 50 ); }
// 25% safety margin on the observed real peak.
if ( ! defined( 'DP_MEMSCAN_MARGIN' ) )    { define( 'DP_MEMSCAN_MARGIN', 1.25 ); }
// Expected-peak calibration: code bytes x this factor ~= runtime peak. Derived
// from Elementor (~6 MB PHP -> ~256 MB runtime). Conservative by design; tune here.
if ( ! defined( 'DP_MEMSCAN_PEAK_FACTOR' ) ) { define( 'DP_MEMSCAN_PEAK_FACTOR', 43 ); }
// How long (hours) viewing the scan suppresses the low-memory redirect, so it
// re-nags until memory is raised but never locks the admin out of wp-admin.
if ( ! defined( 'DP_MEMSCAN_NAG_HOURS' ) )   { define( 'DP_MEMSCAN_NAG_HOURS', 24 ); }
// Settings-page circuit breaker: if the last settings render took longer than
// this many milliseconds, the next load routes to the (light) Memory Scan.
if ( ! defined( 'DP_MEMSCAN_SLOW_MS' ) )     { define( 'DP_MEMSCAN_SLOW_MS', 15000 ); }

if ( ! function_exists( 'dp_memscan_bytes' ) ) {
    function dp_memscan_bytes( $hr ) {
        $hr = trim( (string) $hr );
        if ( $hr === '' ) { return 0; }
        if ( $hr === '-1' ) { return -1; }
        if ( function_exists( 'wp_convert_hr_to_bytes' ) ) { return (int) wp_convert_hr_to_bytes( $hr ); }
        return (int) $hr;
    }
}
if ( ! function_exists( 'dp_memscan_mb' ) ) {
    function dp_memscan_mb( $bytes ) { return round( ( (float) $bytes ) / 1048576, 1 ); }
}
if ( ! function_exists( 'dp_memscan_context' ) ) {
    function dp_memscan_context() {
        if ( defined( 'DOING_CRON' ) && DOING_CRON ) { return 'cron'; }
        if ( ( defined( 'DOING_AJAX' ) && DOING_AJAX ) || ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) ) { return 'ajax'; }
        if ( is_admin() ) { return 'admin'; }
        return 'front';
    }
}
if ( ! function_exists( 'dp_memscan_ceiling_b' ) ) {
    function dp_memscan_ceiling_b() { return dp_memscan_bytes( trim( (string) ini_get( 'memory_limit' ) ) ); }
}
if ( ! function_exists( 'dp_memscan_evaluate' ) ) {
    function dp_memscan_evaluate( $observed_max_b, $ceiling_b ) {
        if ( $ceiling_b === -1 ) { return array( 'level' => 'up', 'free_mb' => 0, 'effective_b' => $observed_max_b, 'unlimited' => true ); }
        $effective_b = (int) round( $observed_max_b * DP_MEMSCAN_MARGIN );
        $free_mb     = dp_memscan_mb( $ceiling_b - $effective_b );
        if ( $free_mb >= DP_MEMSCAN_GREEN_MB )      { $level = 'up'; }
        elseif ( $free_mb >= DP_MEMSCAN_YELLOW_MB ) { $level = 'warn'; }
        else                                        { $level = 'down'; }
        return array( 'level' => $level, 'free_mb' => $free_mb, 'effective_b' => $effective_b, 'unlimited' => false );
    }
}
// Detect the site "shape" for a provisioning recommendation (your table).
if ( ! function_exists( 'dp_memscan_site_type' ) ) {
    function dp_memscan_site_type() {
        $active = (array) get_option( 'active_plugins', array() );
        $has_el = false; $has_woo = false;
        foreach ( $active as $p ) {
            $pl = strtolower( (string) $p );
            if ( strpos( $pl, 'elementor' ) !== false )   { $has_el = true; }
            if ( strpos( $pl, 'woocommerce' ) !== false ) { $has_woo = true; }
        }
        $n = count( $active );
        if ( ( $has_el && $has_woo ) || $n >= 25 ) { return array( 'key' => 'heavy', 'label' => 'Heavy site (page builder + Woo + many plugins)', 'min' => 512, 'max' => 768 ); }
        if ( $has_woo ) { return array( 'key' => 'woo', 'label' => 'WooCommerce store', 'min' => 256, 'max' => 512 ); }
        if ( $has_el )  { return array( 'key' => 'elementor', 'label' => 'Elementor site (with several add-ons)', 'min' => 256, 'max' => 512 ); }
        return array( 'key' => 'simple', 'label' => 'Simple blog / brochure site', 'min' => 128, 'max' => 256 );
    }
}

/* ============================ 1) RECORDER ============================ */
if ( ! function_exists( 'dp_memscan_record_peak' ) ) {
    function dp_memscan_record_peak() {
        $ctx  = dp_memscan_context();
        $peak = memory_get_peak_usage( true );
        $peaks = get_transient( 'dp_memscan_peaks' );
        if ( ! is_array( $peaks ) ) { $peaks = array(); }
        if ( ! isset( $peaks[ $ctx ] ) || $peak > (int) $peaks[ $ctx ] ) {
            $peaks[ $ctx ] = $peak;
            set_transient( 'dp_memscan_peaks', $peaks, WEEK_IN_SECONDS );
        }
        $observed_max = 0;
        foreach ( $peaks as $p ) { if ( (int) $p > $observed_max ) { $observed_max = (int) $p; } }
        $ceiling_b = dp_memscan_ceiling_b();
        $ev = dp_memscan_evaluate( $observed_max, $ceiling_b );

        // Maintain the 3-metric red_count for the persistent low-memory redirect.
        // Admin context only, and the heavy plugin estimate is cached hourly, so this
        // never adds front-end latency or a per-request plugin-folder scan.
        if ( is_admin() && ! ( defined( 'DOING_AJAX' ) && DOING_AJAX ) ) {
            $est_total = get_transient( 'dp_memscan_est_cache' );
            if ( $est_total === false ) {
                $ranked = array();
                foreach ( dp_memscan_plugin_footprints() as $f ) { $ranked[] = (int) $f['bytes'] * DP_MEMSCAN_PEAK_FACTOR; }
                $est_total = 0;
                foreach ( array( 2, 3, 4 ) as $i ) { if ( isset( $ranked[ $i ] ) ) { $est_total += $ranked[ $i ]; } }
                if ( $est_total === 0 ) { foreach ( $ranked as $r ) { $est_total += (int) $r; } }
                set_transient( 'dp_memscan_est_cache', (int) $est_total, HOUR_IN_SECONDS );
            }
            $ptot = 0; foreach ( $peaks as $pk ) { $ptot += (int) $pk; }
            $rc = ( ( $ev['level'] === 'down' ) ? 1 : 0 )
                + ( ( $ceiling_b !== -1 && (int) $est_total > $ceiling_b ) ? 1 : 0 )
                + ( ( $ceiling_b !== -1 && $ptot > $ceiling_b ) ? 1 : 0 );
            if ( (int) get_option( 'dp_memscan_redcount', -1 ) !== $rc ) { update_option( 'dp_memscan_redcount', $rc, false ); }
        }

        if ( $ev['level'] === 'up' ) { return; }

        $alert = get_option( 'dp_memscan_alert', array() );
        $rank  = array( 'warn' => 1, 'down' => 2 );
        $prev  = isset( $alert['level'], $rank[ $alert['level'] ] ) ? $rank[ $alert['level'] ] : 0;
        $now   = $rank[ $ev['level'] ];
        if ( $now > $prev || ! isset( $alert['peak_b'] ) || $observed_max > (int) $alert['peak_b'] ) {
            update_option( 'dp_memscan_alert', array(
                'level' => $ev['level'], 'peak_b' => $observed_max, 'ceiling_b' => $ceiling_b, 'free_mb' => $ev['free_mb'], 'time' => time(),
            ), false );
            $last_log = (int) get_transient( 'dp_memscan_logged' );
            if ( $last_log === 0 ) {
                error_log( sprintf(
                    'DP-MEMSCAN ALERT (%s): heaviest request %s MB of %s MB, %s MB free after 25%% margin.',
                    strtoupper( $ev['level'] ), dp_memscan_mb( $observed_max ),
                    ( $ceiling_b === -1 ? 'unlimited' : dp_memscan_mb( $ceiling_b ) ), $ev['free_mb']
                ) );
                set_transient( 'dp_memscan_logged', 1, HOUR_IN_SECONDS );
            }
        }
    }
    add_action( 'shutdown', 'dp_memscan_record_peak', PHP_INT_MAX );
}

/* ===================== 2) PROACTIVE ADMIN NOTICE ===================== */
if ( ! function_exists( 'dp_memscan_admin_notice' ) ) {
    function dp_memscan_admin_notice() {
        if ( ! current_user_can( 'manage_options' ) ) { return; }
        $alert = get_option( 'dp_memscan_alert', array() );
        if ( empty( $alert['level'] ) || $alert['level'] === 'up' ) { return; }
        $dismissed = get_user_meta( get_current_user_id(), 'dp_memscan_dismissed_level', true );
        $rank = array( 'warn' => 1, 'down' => 2 );
        if ( $dismissed && isset( $rank[ $dismissed ], $rank[ $alert['level'] ] ) && $rank[ $dismissed ] >= $rank[ $alert['level'] ] ) { return; }
        $class    = ( $alert['level'] === 'down' ) ? 'notice-error' : 'notice-warning';
        $peak_mb  = dp_memscan_mb( (int) $alert['peak_b'] );
        $ceil_mb  = ( (int) $alert['ceiling_b'] === -1 ) ? 'unlimited' : dp_memscan_mb( (int) $alert['ceiling_b'] );
        $scan_url = esc_url( admin_url( 'admin.php?page=dp_memory_scan' ) );
        $dismiss  = esc_url( wp_nonce_url( admin_url( 'admin.php?page=dp_memory_scan&dp_memscan_dismiss=' . $alert['level'] ), 'dp_memscan_dismiss' ) );
        ?>
        <div class="notice <?php echo esc_attr( $class ); ?> is-dismissible">
            <p><strong>Dynamic Post — memory warning:</strong> your site's heaviest request reached <?php echo esc_html( $peak_mb ); ?> MB of <?php echo esc_html( $ceil_mb ); ?> MB, leaving <?php echo esc_html( $alert['free_mb'] ); ?> MB after a 25% safety margin. Low headroom can crash the site under load. <a href="<?php echo $scan_url; ?>">View the Memory Scan</a> &middot; <a href="<?php echo $dismiss; ?>">Dismiss</a></p>
        </div>
        <?php
    }
    add_action( 'admin_notices', 'dp_memscan_admin_notice' );
}

/* ================= dismiss + reset handlers (nonce) ================= */
if ( ! function_exists( 'dp_memscan_handle_actions' ) ) {
    function dp_memscan_handle_actions() {
        if ( ! current_user_can( 'manage_options' ) ) { return; }
        if ( isset( $_GET['dp_memscan_dismiss'] ) && check_admin_referer( 'dp_memscan_dismiss' ) ) {
            $lvl = sanitize_text_field( wp_unslash( $_GET['dp_memscan_dismiss'] ) );
            if ( in_array( $lvl, array( 'warn', 'down' ), true ) ) { update_user_meta( get_current_user_id(), 'dp_memscan_dismissed_level', $lvl ); }
        }
        if ( isset( $_GET['dp_memscan_reset'] ) && check_admin_referer( 'dp_memscan_reset' ) ) {
            delete_transient( 'dp_memscan_peaks' );
            delete_option( 'dp_memscan_alert' );
            delete_user_meta( get_current_user_id(), 'dp_memscan_dismissed_level' );
        }
    }
    add_action( 'admin_init', 'dp_memscan_handle_actions' );
}

/* ================= first-run redirect to Memory Scan ================= */
if ( ! function_exists( 'dp_memscan_first_run_redirect' ) ) {
    function dp_memscan_first_run_redirect() {
        if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) { return; }
        if ( ( defined( 'DOING_AJAX' ) && DOING_AJAX ) || ( defined( 'DOING_CRON' ) && DOING_CRON ) ) { return; }
        if ( isset( $_GET['page'] ) && $_GET['page'] === 'dp_memory_scan' ) { return; } // never loop on the scan page itself

        // Fresh-install one-time redirect.
        if ( get_option( 'dp_first_run' ) ) {
            if ( isset( $_GET['activate-multi'] ) ) { delete_option( 'dp_first_run' ); return; } // don't hijack bulk activation
            delete_option( 'dp_first_run' ); // consume: fire once only
            if ( wp_safe_redirect( admin_url( 'admin.php?page=dp_memory_scan&dp_firstrun=1' ) ) ) { exit; }
            return;
        }

        // Persistent low-memory redirect: only when all 3 of the 3 metrics are red, send
        // the admin to the Memory Scan first, until memory is raised. Driven live by the
        // score (NOT the one-time dp_memscan_first_run flag). Viewing the scan sets a
        // 'seen' suppress so it re-nags until fixed but never locks the admin out, and a
        // user who has dismissed the critical memory notice is never redirected again.
        if ( get_user_meta( get_current_user_id(), 'dp_memscan_dismissed_level', true ) === 'down' ) { return; }
        if ( (int) get_option( 'dp_memscan_redcount', 0 ) >= 3 ) {
            if ( ! get_transient( 'dp_memscan_seen_' . get_current_user_id() ) ) {
                if ( wp_safe_redirect( admin_url( 'admin.php?page=dp_memory_scan&dp_lowmem=1' ) ) ) { exit; }
            }
        }

        // Slow-settings circuit breaker (lowest priority; runs only if neither of the
        // above fired). If the DP settings page's last render exceeded the threshold,
        // route THIS settings-page request to the light Memory Scan instead of the
        // heavy 620 KB template. A one-request bypass ('Load full settings anyway')
        // and the shared 'seen' suppress make sure it can never lock the admin out.
        if ( isset( $_GET['page'] ) && $_GET['page'] === 'dynamic_post'
            && ! isset( $_GET['dp_full_settings'] )
            && (int) get_option( 'dp_settings_last_render_ms', 0 ) > DP_MEMSCAN_SLOW_MS ) {
            if ( ! get_transient( 'dp_memscan_seen_' . get_current_user_id() ) ) {
                if ( wp_safe_redirect( admin_url( 'admin.php?page=dp_memory_scan&dp_slow=1' ) ) ) { exit; }
            }
        }
    }
    add_action( 'admin_init', 'dp_memscan_first_run_redirect' );
}

/* ===================== per-plugin code footprint ===================== */
if ( ! function_exists( 'dp_memscan_dir_php_bytes' ) ) {
    function dp_memscan_dir_php_bytes( $dir ) {
        $total = 0;
        if ( ! is_dir( $dir ) ) { return 0; }
        try {
            $it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
            $count = 0;
            foreach ( $it as $file ) {
                if ( ++$count > 50000 ) { break; } // hard guard, never spin
                if ( $file->isFile() && strtolower( $file->getExtension() ) === 'php' ) { $total += (int) $file->getSize(); }
            }
        } catch ( Exception $e ) { return $total; }
        return $total;
    }
}
if ( ! function_exists( 'dp_memscan_plugin_footprints' ) ) {
    function dp_memscan_plugin_footprints() {
        $out    = array();
        $active = (array) get_option( 'active_plugins', array() );
        $base   = defined( 'WP_PLUGIN_DIR' ) ? WP_PLUGIN_DIR : ( defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR . '/plugins' : '' );
        if ( $base === '' ) { return $out; }
        if ( ! function_exists( 'get_plugins' ) ) { require_once ABSPATH . 'wp-admin/includes/plugin.php'; }
        $all = function_exists( 'get_plugins' ) ? get_plugins() : array();
        foreach ( $active as $plugin_file ) {
            $slug_dir = dirname( $plugin_file );
            $path     = ( $slug_dir === '.' ) ? $base . '/' . $plugin_file : $base . '/' . $slug_dir;
            $bytes    = ( $slug_dir === '.' ) ? (int) @filesize( $path ) : dp_memscan_dir_php_bytes( $path );
            $name     = isset( $all[ $plugin_file ]['Name'] ) ? $all[ $plugin_file ]['Name'] : $plugin_file;
            $out[] = array( 'name' => $name, 'bytes' => $bytes );
        }
        usort( $out, function ( $a, $b ) { return $b['bytes'] - $a['bytes']; } );
        return $out;
    }
}

/* ============================ 3) SCAN PAGE ============================ */
if ( ! function_exists( 'dp_memscan_register_menu' ) ) {
    function dp_memscan_register_menu() {
        add_submenu_page( 'dynamic_post', 'Memory Scan', 'Memory Scan', 'manage_options', 'dp_memory_scan', 'dp_memscan_render_page' );
    }
    add_action( 'admin_menu', 'dp_memscan_register_menu', 99 );
}

if ( ! function_exists( 'dp_memscan_render_page' ) ) {
    function dp_memscan_render_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Sorry, you are not allowed to manage options for this site.', 'default' ) );
        }

        // Viewing the scan counts as 'seen' — suppresses the low-memory redirect for a window.
        set_transient( 'dp_memscan_seen_' . get_current_user_id(), 1, DP_MEMSCAN_NAG_HOURS * HOUR_IN_SECONDS );

        $php_limit_b = dp_memscan_ceiling_b();
        $unlimited   = ( $php_limit_b === -1 );
        $php_limit_mb= $unlimited ? 0 : dp_memscan_mb( $php_limit_b );
        $wp_limit_b  = defined( 'WP_MEMORY_LIMIT' )     ? dp_memscan_bytes( WP_MEMORY_LIMIT )     : 0;
        $wp_max_b    = defined( 'WP_MAX_MEMORY_LIMIT' ) ? dp_memscan_bytes( WP_MAX_MEMORY_LIMIT ) : 0;

        $peaks = get_transient( 'dp_memscan_peaks' );
        if ( ! is_array( $peaks ) ) { $peaks = array(); }
        $this_ctx = dp_memscan_context();
        $peaks[ $this_ctx ] = max( isset( $peaks[ $this_ctx ] ) ? (int) $peaks[ $this_ctx ] : 0, memory_get_peak_usage( true ) );
        $observed_max = 0;
        foreach ( $peaks as $p ) { if ( (int) $p > $observed_max ) { $observed_max = (int) $p; } }

        // Verdict A: current headroom from the REAL measured peak (the working one).
        $ev      = dp_memscan_evaluate( $observed_max, $php_limit_b );
        if ( $ev['level'] === 'up' )      { $vi = '&#128077;'; $vw = 'Plenty of headroom right now'; $vc = '#2e7d32'; }
        elseif ( $ev['level'] === 'warn' ){ $vi = '&#9888;';   $vw = 'Workable, but tight — consider more headroom'; $vc = '#8a6100'; }
        else                             { $vi = '&#128078;'; $vw = 'Low headroom — raising memory_limit is recommended'; $vc = '#b02020'; }

        // Provisioning recommendation for the detected site type (your table).
        $type = dp_memscan_site_type();
        if ( $unlimited )                       { $prov_col = '#2e7d32'; $prov_txt = 'PHP memory_limit is unlimited (-1) — no ceiling concern.'; }
        elseif ( $php_limit_mb < $type['min'] ) { $prov_col = '#c62828'; $prov_txt = 'Below the recommended minimum for this site type — raising it is advised.'; }
        elseif ( $php_limit_mb < $type['max'] ) { $prov_col = '#8a6100'; $prov_txt = 'Inside the recommended range, but near the low end — extra headroom is safer for spikes.'; }
        else                                    { $prov_col = '#2e7d32'; $prov_txt = 'At or above the recommended range for this site type.'; }

        $footprints = dp_memscan_plugin_footprints();
        $max_est = 0; $total_est = 0;
        foreach ( $footprints as $f ) { $est = (int) $f['bytes'] * DP_MEMSCAN_PEAK_FACTOR; $total_est += $est; if ( $est > $max_est ) { $max_est = $est; } }
        // Highest single estimated peak (rank #1 of the expected-peak chart).
        $highest_est_b = $max_est;
        // Estimate Peak = sum of the 3rd + 4th + 5th highest expected peaks.
        $est_ranked = array();
        foreach ( $footprints as $f ) { $est_ranked[] = (int) $f['bytes'] * DP_MEMSCAN_PEAK_FACTOR; }
        $est_peak_345 = 0;
        foreach ( array( 2, 3, 4 ) as $i ) { if ( isset( $est_ranked[ $i ] ) ) { $est_peak_345 += $est_ranked[ $i ]; } }
        if ( $est_peak_345 === 0 ) { $est_peak_345 = $total_est; } // fallback for < 3 plugins
        // Conservative display total of the measured per-request-type peaks.
        $peaks_total_b = 0;
        foreach ( array( 'front', 'admin', 'ajax', 'cron' ) as $c ) { if ( isset( $peaks[ $c ] ) ) { $peaks_total_b += (int) $peaks[ $c ]; } }
        // === Three metrics, each RED when it would exceed the ceiling ===
        $highest_over  = ( ! $unlimited && $highest_est_b > $php_limit_b );  // worst-case single plugin
        $headroom_red  = ( $ev['level'] === 'down' );                        // measured danger
        $recommend_red = ( ! $unlimited && $est_peak_345 > $php_limit_b );   // estimated peak > limit
        $realpeak_red  = ( ! $unlimited && $peaks_total_b > $php_limit_b );  // summed request peaks > limit
        $all_red       = ( $headroom_red && $recommend_red && $realpeak_red );
        $red_count = (int) $headroom_red + (int) $recommend_red + (int) $realpeak_red;
        update_option( 'dp_memscan_redcount', $red_count, false );
        if ( $red_count >= 3 )     { $sum_icon = '&#128680;'; $sum_title = 'Urgent Warning';       $sum_col = '#b02020'; $sum_bg = '#fbeaea'; $sum_msg = 'This site is at real risk of crashing under load. Increase your PHP memory_limit now — use the wp-config guidance below, or ask your host to raise it.'; }
        elseif ( $red_count === 2 ){ $sum_icon = '&#9888;';   $sum_title = 'Strong Recommendation'; $sum_col = '#c62828'; $sum_bg = '#fdeeee'; $sum_msg = 'Two of the three memory checks are in the red. Strongly consider increasing your PHP memory_limit before the site hits a heavier load.'; }
        elseif ( $red_count === 1 ){ $sum_icon = '&#9888;';   $sum_title = 'Recommended';           $sum_col = '#8a6100'; $sum_bg = '#fff8e5'; $sum_msg = 'One memory check is in the red. Increasing your PHP memory_limit is recommended for more headroom.'; }
        else                       { $sum_icon = '&#128077;'; $sum_title = "You're fine";           $sum_col = '#2e7d32'; $sum_bg = '#edf7ed'; $sum_msg = 'All three memory checks are green. Your site has comfortable memory headroom.'; }
        if ( ! $unlimited ) {
            if ( $recommend_red ) { $prov_col = '#c62828'; $prov_txt = 'At or below the recommended range for this site type.'; }
            else                  { $prov_col = '#2e7d32'; $prov_txt = 'At or above the recommended range for this site type.'; }
        }
        $show_mismatch = ( ! $unlimited && $wp_limit_b > 0 && $php_limit_b > 0 && $wp_limit_b < $php_limit_b );
        $ctx_labels = array( 'front' => 'Front-end page', 'admin' => 'Admin page', 'ajax' => 'AJAX request', 'cron' => 'Cron run' );
        $reset_url  = esc_url( wp_nonce_url( admin_url( 'admin.php?page=dp_memory_scan&dp_memscan_reset=1' ), 'dp_memscan_reset' ) );
        $rows = array(
            'simple'    => array( 'Simple blog / brochure site (5–10 plugins)', '128–256 MB' ),
            'elementor' => array( 'Elementor site (with several add-ons)', '256–512 MB' ),
            'woo'       => array( 'WooCommerce store', '256–512 MB+' ),
            'heavy'     => array( 'Heavy site (page builder + Woo + many plugins)', '512–768 MB+' ),
        );
        ?>
        <div class="wrap">
            <?php
            $ms_logo_path = plugin_dir_path( __FILE__ ) . 'assets/ms-logo.png';
            if ( file_exists( $ms_logo_path ) ) {
                echo '<img src="' . esc_url( plugins_url( 'assets/ms-logo.png', __FILE__ ) ) . '" alt="Memory Scan" style="max-height:56px;width:auto;display:block;margin:12px 0 6px;" />';
            }
            ?>
            <h1>Dynamic Post — PHP Memory Scan</h1>

            <?php if ( isset( $_GET['dp_firstrun'] ) ) : ?>
            <div style="max-width:800px;margin:8px 0 16px;padding:16px 20px;border-left:6px solid #2271b1;background:#f0f6fc;">
                <p style="margin:0 0 8px;font-size:15px;"><strong>Welcome to Dynamic Post!</strong> Before you start, here's a quick memory check for your site — it shows whether there's enough headroom to run smoothly. Review the reading below, then continue.</p>
                <p style="margin:0;"><a href="<?php echo esc_url( admin_url( 'admin.php?page=dynamic_post' ) ); ?>" class="button button-primary button-hero">Continue to Dynamic Post Settings &rarr;</a></p>
            </div>
            <?php endif; ?>

            <?php if ( isset( $_GET['dp_slow'] ) ) : ?>
            <div style="max-width:800px;margin:8px 0 16px;padding:16px 20px;border-left:6px solid #ffb900;background:#fff8e5;">
                <p style="margin:0 0 8px;font-size:15px;"><strong>Your Dynamic Post settings page loaded slowly last time.</strong> That's usually a memory shortage — here's the reading. When there's enough headroom the settings page opens normally again on its own.</p>
                <p style="margin:0;"><a href="<?php echo esc_url( admin_url( 'admin.php?page=dynamic_post&dp_full_settings=1' ) ); ?>" class="button button-primary button-hero">Load full settings anyway &rarr;</a></p>
            </div>
            <?php endif; ?>

            <div style="max-width:820px;margin:8px 0 16px;padding:16px 20px;border-left:6px solid <?php echo esc_attr( $sum_col ); ?>;background:<?php echo esc_attr( $sum_bg ); ?>;">
                <p role="status" aria-live="polite" style="margin:0;font-size:16px;font-weight:700;color:<?php echo esc_attr( $sum_col ); ?>;"><?php echo $sum_icon; // static entity ?> <?php echo esc_html( $sum_title ); ?></p>
                <p style="margin:6px 0 0;color:#333;"><?php echo esc_html( $sum_msg ); ?></p>
                <p style="margin:6px 0 0;color:#777;font-size:12px;"><?php echo esc_html( 'Memory checks in the red: ' . $red_count . ' of 3 (current headroom, recommended for site type, real peak by request).' ); ?></p>
            </div>

            <div style="display:inline-block;min-width:340px;padding:18px 22px;margin:8px 16px 18px 0;border-left:6px solid <?php echo esc_attr( $vc ); ?>;background:#fff;box-shadow:0 1px 1px rgba(0,0,0,.06);vertical-align:top;">
                <div style="font-size:12px;text-transform:uppercase;letter-spacing:.5px;color:#6b7280;">Current headroom (measured)</div>
                <div style="font-size:34px;line-height:1;margin-top:4px;"><?php echo $vi; // static entity ?></div>
                <div style="font-size:15px;font-weight:600;color:<?php echo esc_attr( $vc ); ?>;margin-top:6px;"><?php echo esc_html( $vw ); ?></div>
                <div style="margin-top:6px;color:#555;"><?php echo $unlimited ? 'Unlimited (-1).' : esc_html( 'Heaviest real request ' . dp_memscan_mb( $observed_max ) . ' MB → ' . dp_memscan_mb( $ev['effective_b'] ) . ' MB with 25% margin. You have ' . $php_limit_mb . ' MB. Highest estimated peak of ' . dp_memscan_mb( $highest_est_b ) . ' MB.' ); ?></div>
                <?php if ( $highest_over ) : ?><div style="margin-top:6px;color:#dc3232;font-weight:600;">In the highest-peak scenario this site could crash.</div><?php endif; ?>
            </div>

            <div style="display:inline-block;min-width:340px;padding:18px 22px;margin:8px 0 18px;border-left:6px solid <?php echo esc_attr( $prov_col ); ?>;background:#fff;box-shadow:0 1px 1px rgba(0,0,0,.06);vertical-align:top;">
                <div style="font-size:12px;text-transform:uppercase;letter-spacing:.5px;color:<?php echo esc_attr( $recommend_red ? '#dc3232' : '#888' ); ?>;">Recommended for this site type</div>
                <div style="font-size:15px;font-weight:600;margin-top:6px;"><?php echo esc_html( $type['label'] ); ?></div>
                <div style="margin-top:6px;color:#555;"><?php echo esc_html( 'Recommended: ' . $type['min'] . '–' . $type['max'] . ' MB. Estimate Peak of ' . dp_memscan_mb( $est_peak_345 ) . ' MB. You have ' . ( $unlimited ? 'unlimited' : $php_limit_mb . ' MB' ) . '.' ); ?></div>
                <div style="margin-top:6px;color:<?php echo esc_attr( $prov_col ); ?>;"><?php echo esc_html( $prov_txt ); ?></div>
            </div>

            <h2>Real right now peak by request type <span style="font-weight:normal;color:#777;">(measured — the honest number)</span></h2>
            <table class="widefat striped" style="max-width:520px;">
                <thead><tr><th>Request type</th><th>Peak memory</th></tr></thead>
                <tbody>
                <?php foreach ( array( 'front', 'admin', 'ajax', 'cron' ) as $c ) : ?>
                    <tr><td><?php echo esc_html( $ctx_labels[ $c ] ); ?></td><td><?php echo isset( $peaks[ $c ] ) ? esc_html( dp_memscan_mb( $peaks[ $c ] ) . ' MB' ) : '<em>not seen yet</em>'; ?></td></tr>
                <?php endforeach; ?>
                    <tr><td><strong>Total</strong></td><td><strong<?php echo $realpeak_red ? ' style="color:#dc3232;"' : ''; ?>><?php echo esc_html( $realpeak_red ? ( dp_memscan_mb( $peaks_total_b ) . ' MB is above your ' . $php_limit_mb . ' MB' ) : ( dp_memscan_mb( $peaks_total_b ) . ' MB' ) ); ?></strong></td></tr>
                </tbody>
            </table>
            <p style="color:#777;font-style:italic;max-width:800px;">If front-end says "not seen yet," open a front-end article page and reload. <a href="<?php echo $reset_url; ?>">Reset recorded peaks</a> after changing memory settings.</p>

            <h2>Active plugins — expected peak <span style="font-weight:normal;color:#777;">(estimated, not measured)</span></h2>
            <table class="widefat striped" style="max-width:640px;">
                <thead><tr><th>Plugin</th><th>Expected peak</th><th></th></tr></thead>
                <tbody>
                <?php foreach ( $footprints as $f ) :
                    $est = (int) $f['bytes'] * DP_MEMSCAN_PEAK_FACTOR;
                    $w   = ( $max_est > 0 ) ? (int) round( ( $est / $max_est ) * 100 ) : 0; ?>
                    <tr>
                        <td><?php echo esc_html( $f['name'] ); ?></td>
                        <td><?php echo esc_html( '~' . dp_memscan_mb( $est ) . ' MB' ); ?></td>
                        <td style="width:200px;"><div style="height:12px;background:#e5e5e5;border-radius:3px;overflow:hidden;"><div style="height:12px;width:<?php echo esc_attr( $w ); ?>%;background:#2271b1;"></div></div></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p style="color:#777;font-style:italic;max-width:800px;">Expected peak = PHP code size × <?php echo esc_html( (int) DP_MEMSCAN_PEAK_FACTOR ); ?> (calibrated to Elementor's ~6 MB → ~256 MB runtime). It is a <strong>conservative projection, not a measurement</strong> — deliberately high so you provision enough RAM to keep the site live. It is most accurate for heavy plugins (page builders, SEO suites) and over-estimates light ones, which is the safe direction. The "Current headroom" verdict above uses the real measured peak.</p>

            <h2>Recommended memory by site type</h2>
            <table class="widefat striped" style="max-width:560px;">
                <thead><tr><th>Site type</th><th>Recommended memory_limit</th></tr></thead>
                <tbody>
                <?php foreach ( $rows as $k => $r ) :
                    $hl = ( $k === $type['key'] ) ? ' style="background:#e7f3ff;font-weight:600;"' : ''; ?>
                    <tr<?php echo $hl; ?>><td><?php echo esc_html( $r[0] ) . ( $k === $type['key'] ? ' &nbsp;&larr; your site' : '' ); ?></td><td><?php echo esc_html( $r[1] ); ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>

            <table class="widefat striped" style="max-width:620px;margin-top:14px;">
                <tbody>
                    <tr><td><strong>PHP <code>memory_limit</code> (real ceiling)</strong></td><td><?php echo esc_html( $unlimited ? 'Unlimited (-1)' : $php_limit_mb . ' MB' ); ?></td></tr>
                    <tr><td><code>WP_MEMORY_LIMIT</code> (front-end target)</td><td><?php echo esc_html( $wp_limit_b > 0 ? dp_memscan_mb( $wp_limit_b ) . ' MB' : 'not defined' ); ?></td></tr>
                    <tr><td><code>WP_MAX_MEMORY_LIMIT</code> (admin target)</td><td><?php echo esc_html( $wp_max_b > 0 ? dp_memscan_mb( $wp_max_b ) . ' MB' : 'not defined' ); ?></td></tr>
                    <tr><td>PHP version</td><td><?php echo esc_html( PHP_VERSION ); ?></td></tr>
                </tbody>
            </table>

            <?php if ( $show_mismatch ) : ?>
                <div style="max-width:800px;margin-top:18px;padding:14px 18px;border-left:6px solid #ffb900;background:#fff8e5;">
                    <p style="margin:0 0 6px;"><strong>Heads up:</strong> <code>WP_MEMORY_LIMIT</code> is <?php echo esc_html( dp_memscan_mb( $wp_limit_b ) . ' MB' ); ?>, well below your PHP <code>memory_limit</code> of <?php echo esc_html( $php_limit_mb . ' MB' ); ?>. It isn't hurting you now (WordPress never lowers PHP's limit), but it's a latent floor. DP can't fix this — it's in <code>wp-config.php</code>. Add above <code>/* That's all, stop editing! */</code>:</p>
                    <p style="margin:0;"><code>define( 'WP_MEMORY_LIMIT', '<?php echo esc_html( $unlimited ? '256M' : $php_limit_mb . 'M' ); ?>' );</code></p>
                </div>
            <?php endif; ?>

            <?php if ( function_exists( 'dp_memscan_render_php_eol_section' ) ) { dp_memscan_render_php_eol_section(); } ?>

            <?php if ( function_exists( 'dp_memscan_render_phpcompat_section' ) ) { dp_memscan_render_phpcompat_section(); } ?>

            <p style="margin-top:18px;"><a href="<?php echo esc_url( admin_url( 'admin.php?page=dp_memory_scan' ) ); ?>" class="button button-primary">Run Scan Again</a></p>
        </div>
        <?php
    }
}
/* ==================== 4) DASHBOARD WIDGET ==================== */
if ( ! function_exists( 'dp_memscan_register_dashboard_widget' ) ) {
    function dp_memscan_register_dashboard_widget() {
        if ( ! current_user_can( 'manage_options' ) ) { return; }
        wp_add_dashboard_widget( 'dp_memscan_dashboard_widget', 'Memory Scan', 'dp_memscan_dashboard_widget_render' );
    }
    add_action( 'wp_dashboard_setup', 'dp_memscan_register_dashboard_widget' );
}

if ( ! function_exists( 'dp_memscan_dashboard_widget_render' ) ) {
    function dp_memscan_dashboard_widget_render() {
        $ceiling_b = dp_memscan_ceiling_b();
        $unlimited = ( $ceiling_b === -1 );
        $peaks     = get_transient( 'dp_memscan_peaks' );
        if ( ! is_array( $peaks ) ) { $peaks = array(); }
        $observed_max = 0;
        foreach ( $peaks as $p ) { if ( (int) $p > $observed_max ) { $observed_max = (int) $p; } }
        $scan_url = esc_url( admin_url( 'admin.php?page=dp_memory_scan' ) );

        // No reading recorded yet — invite a page load so the recorder can capture a peak.
        if ( $observed_max === 0 ) {
            echo '<p style="margin:0;color:#555;">Memory Scan is watching your site in the background. Browse a few pages so it can take a reading, then reload the dashboard. <a href="' . $scan_url . '">Open Memory Scan</a></p>';
            return;
        }

        $ev = dp_memscan_evaluate( $observed_max, $ceiling_b );
        if ( $unlimited ) {
            $dot = '#46b450'; $label = 'Unlimited memory — no ceiling concern';
        } elseif ( $ev['level'] === 'up' ) {
            $dot = '#46b450'; $label = 'Healthy — plenty of headroom';
        } elseif ( $ev['level'] === 'warn' ) {
            $dot = '#ffb900'; $label = 'Workable, but tight';
        } else {
            $dot = '#dc3232'; $label = 'Low headroom — raising memory_limit is recommended';
        }
        $peak_mb  = dp_memscan_mb( $observed_max );
        $ceil_txt = $unlimited ? 'unlimited' : ( dp_memscan_mb( $ceiling_b ) . ' MB' );
        ?>
        <p style="margin:0 0 8px;font-size:14px;">
            <span style="display:inline-block;width:12px;height:12px;border-radius:50%;background:<?php echo esc_attr( $dot ); ?>;vertical-align:middle;margin-right:8px;"></span>
            <strong><?php echo esc_html( $label ); ?></strong>
        </p>
        <p style="margin:0 0 8px;color:#555;">Heaviest request so far: <?php echo esc_html( $peak_mb . ' MB' ); ?> of <?php echo esc_html( $ceil_txt ); ?>.</p>
        <p style="margin:0;"><a href="<?php echo $scan_url; ?>">View the full Memory Scan &rarr;</a></p>
        <?php
    }
}
/* ==================== 5) PHP 8.x COMPATIBILITY SCAN ==================== */
/* Read-only. Uses WordPress.org's own Plugins API (the same source WordPress   */
/* uses for update checks and the "View details" popup) to judge whether your   */
/* active plugins look ready for a newer PHP. Bounded, cached weekly, and only   */
/* calls out when the admin clicks the button — a slow or down api.wordpress.org */
/* can never block an admin page or loop.                                        */

if ( ! defined( 'DP_MEMSCAN_PHP_TARGET' ) )      { define( 'DP_MEMSCAN_PHP_TARGET', '8.3' ); }
if ( ! defined( 'DP_MEMSCAN_PHPCOMPAT_BATCH' ) ) { define( 'DP_MEMSCAN_PHPCOMPAT_BATCH', 6 ); }

/* Temporary 3s timeout cap applied only around our own lookups. */
if ( ! function_exists( 'dp_memscan_phpcompat_timeout' ) ) {
    function dp_memscan_phpcompat_timeout( $args ) { $args['timeout'] = 3; return $args; }
}

/* Resolve the wordpress.org slug from a plugin file (folder name, or the base
   filename for single-file plugins). */
if ( ! function_exists( 'dp_memscan_plugin_slug' ) ) {
    function dp_memscan_plugin_slug( $plugin_file ) {
        $dir = dirname( $plugin_file );
        if ( $dir === '.' || $dir === '' ) {
            return preg_replace( '/\.php$/', '', basename( $plugin_file ) );
        }
        return $dir;
    }
}

/* Whole months since a date string; null if unknown/unparseable. */
if ( ! function_exists( 'dp_memscan_months_since' ) ) {
    function dp_memscan_months_since( $date_str ) {
        $date_str = trim( (string) $date_str );
        if ( $date_str === '' ) { return null; }
        $ts = strtotime( $date_str );
        if ( $ts === false || $ts <= 0 ) { return null; }
        $diff = time() - $ts;
        if ( $diff < 0 ) { $diff = 0; }
        return (int) floor( $diff / ( 30 * DAY_IN_SECONDS ) );
    }
}

/* One cached lookup. Success + "not found" cache for a week; a transient network
   error caches for an hour so it retries. Never throws; always returns an array. */
if ( ! function_exists( 'dp_memscan_phpcompat_fetch' ) ) {
    function dp_memscan_phpcompat_fetch( $slug ) {
        $key = 'dp_memscan_phpc_' . md5( $slug );
        if ( ! function_exists( 'plugins_api' ) ) { require_once ABSPATH . 'wp-admin/includes/plugin-install.php'; }
        add_filter( 'http_request_args', 'dp_memscan_phpcompat_timeout' );
        $info = plugins_api( 'plugin_information', array(
            'slug'   => $slug,
            'fields' => array(
                'last_updated' => true, 'requires_php' => true, 'tested' => true, 'requires' => true,
                'sections' => false, 'versions' => false, 'ratings' => false, 'rating' => false,
                'reviews' => false, 'banners' => false, 'icons' => false, 'screenshots' => false,
                'active_installs' => false, 'downloadlink' => false, 'donate_link' => false,
            ),
        ) );
        remove_filter( 'http_request_args', 'dp_memscan_phpcompat_timeout' );

        if ( is_wp_error( $info ) ) {
            $msg = strtolower( (string) $info->get_error_message() );
            if ( strpos( $msg, 'not found' ) !== false || strpos( $msg, 'does not exist' ) !== false ) {
                $out = array( 'status' => 'notfound' );
                set_transient( $key, $out, WEEK_IN_SECONDS );
            } else {
                $out = array( 'status' => 'error' );
                set_transient( $key, $out, HOUR_IN_SECONDS );
            }
            return $out;
        }
        $out = array(
            'status'       => 'ok',
            'requires_php' => isset( $info->requires_php ) ? (string) $info->requires_php : '',
            'tested'       => isset( $info->tested ) ? (string) $info->tested : '',
            'last_updated' => isset( $info->last_updated ) ? (string) $info->last_updated : '',
            'latest'       => isset( $info->version ) ? (string) $info->version : '',
        );
        set_transient( $key, $out, WEEK_IN_SECONDS );
        return $out;
    }
}

/* Turn a cached result into a bucket + label + note + colour. */
if ( ! function_exists( 'dp_memscan_phpcompat_classify' ) ) {
    function dp_memscan_phpcompat_classify( $data, $local_req, $current_php, $target ) {
        $green = '#46b450'; $yellow = '#ffb900'; $red = '#dc3232'; $grey = '#888';
        if ( $data === false || ! is_array( $data ) ) {
            return array( 'bucket' => 'unchecked', 'label' => 'Not checked yet', 'note' => 'Use the button below to look this up on WordPress.org.', 'color' => $grey );
        }
        if ( isset( $data['status'] ) && $data['status'] === 'error' ) {
            return array( 'bucket' => 'unverified', 'label' => 'Could not verify', 'note' => 'WordPress.org was unreachable. Try again later, or check the developer site.', 'color' => $yellow );
        }
        if ( isset( $data['status'] ) && $data['status'] === 'notfound' ) {
            return array( 'bucket' => 'unverified', 'label' => 'Not in the WordPress.org directory', 'note' => 'Premium or custom plugin — check the developer site for PHP compatibility.', 'color' => $yellow );
        }
        $req = isset( $data['requires_php'] ) ? (string) $data['requires_php'] : '';
        if ( $req === '' && $local_req !== '' ) { $req = $local_req; }
        if ( $req !== '' && version_compare( $current_php, $req, '<' ) ) {
            return array( 'bucket' => 'risk', 'label' => 'Needs newer PHP', 'note' => 'Requires PHP ' . $req . ' or newer, above this server (' . $current_php . ').', 'color' => $red );
        }
        $months = dp_memscan_months_since( isset( $data['last_updated'] ) ? $data['last_updated'] : '' );
        if ( $months === null ) {
            return array( 'bucket' => 'verify', 'label' => 'Verify before upgrading', 'note' => 'Update date unknown — test on staging before upgrading PHP.', 'color' => $yellow );
        }
        if ( $months > 24 ) {
            $yrs = round( $months / 12, 1 );
            return array( 'bucket' => 'risk', 'label' => 'High risk — not updated in ~' . $yrs . ' yrs', 'note' => 'Abandoned plugins commonly break on PHP 8.x. Deactivate or replace, or test carefully on staging first.', 'color' => $red );
        }
        if ( $months > 12 ) {
            return array( 'bucket' => 'verify', 'label' => 'Aging — updated over a year ago', 'note' => 'Test on staging before upgrading PHP.', 'color' => $yellow );
        }
        if ( $req !== '' && version_compare( $target, $req, '>=' ) ) {
            return array( 'bucket' => 'ready', 'label' => 'Looks ready', 'note' => 'Actively maintained; author lists PHP ' . $req . ' or newer.', 'color' => $green );
        }
        return array( 'bucket' => 'ready', 'label' => 'Looks ready', 'note' => 'Actively maintained (updated within the last year).', 'color' => $green );
    }
}

/* The on-page section. Renders from cache; runs a bounded lookup batch only on
   an explicit, nonce-checked button click. */
if ( ! function_exists( 'dp_memscan_render_phpcompat_section' ) ) {
    function dp_memscan_render_phpcompat_section() {
        if ( ! current_user_can( 'manage_options' ) ) { return; }
        $target  = DP_MEMSCAN_PHP_TARGET;
        $current = PHP_VERSION;

        if ( ! function_exists( 'get_plugins' ) ) { require_once ABSPATH . 'wp-admin/includes/plugin.php'; }
        $all    = function_exists( 'get_plugins' ) ? get_plugins() : array();
        $active = (array) get_option( 'active_plugins', array() );

        // Bounded lookup batch — only on an explicit button click.
        if ( isset( $_GET['dp_memscan_phpcheck'] ) && check_admin_referer( 'dp_memscan_phpcheck' ) ) {
            $budget = (int) DP_MEMSCAN_PHPCOMPAT_BATCH; $ran = 0;
            foreach ( $active as $file ) {
                if ( $ran >= $budget ) { break; }
                $slug = dp_memscan_plugin_slug( $file );
                if ( get_transient( 'dp_memscan_phpc_' . md5( $slug ) ) !== false ) { continue; }
                dp_memscan_phpcompat_fetch( $slug );
                $ran++;
            }
        }

        // Build rows from cache only (never blocks a normal page load).
        $rows = array();
        $counts = array( 'ready' => 0, 'verify' => 0, 'risk' => 0, 'unverified' => 0, 'unchecked' => 0 );
        foreach ( $active as $file ) {
            $slug = dp_memscan_plugin_slug( $file );
            $name = isset( $all[ $file ]['Name'] ) ? $all[ $file ]['Name'] : $file;
            $ver  = isset( $all[ $file ]['Version'] ) ? $all[ $file ]['Version'] : '';
            $lreq = isset( $all[ $file ]['RequiresPHP'] ) ? (string) $all[ $file ]['RequiresPHP'] : '';
            $data = get_transient( 'dp_memscan_phpc_' . md5( $slug ) );
            $c    = dp_memscan_phpcompat_classify( $data, $lreq, $current, $target );
            if ( isset( $counts[ $c['bucket'] ] ) ) { $counts[ $c['bucket'] ]++; }
            $req_disp = ( $lreq !== '' ) ? $lreq : ( ( is_array( $data ) && ! empty( $data['requires_php'] ) ) ? $data['requires_php'] : '—' );
            $upd_disp = ( is_array( $data ) && ! empty( $data['last_updated'] ) ) ? $data['last_updated'] : '—';
            $rows[] = array( 'name' => $name, 'ver' => $ver, 'req' => $req_disp, 'updated' => $upd_disp, 'c' => $c );
        }

        $remaining = (int) $counts['unchecked'];
        $check_url = esc_url( wp_nonce_url( admin_url( 'admin.php?page=dp_memory_scan&dp_memscan_phpcheck=1' ), 'dp_memscan_phpcheck' ) );

        // Summary verdict (risk first, then verify/unverified, then unchecked, then all-ready).
        if ( $counts['risk'] > 0 )                                 { $bcol = '#dc3232'; $bbg = '#fbeaea'; $btitle = 'Action needed before a PHP 8.x upgrade'; $bmsg = $counts['risk'] . ' plugin(s) look high-risk. Deactivate or replace them, or test them carefully on staging, before moving PHP up.'; }
        elseif ( ( $counts['verify'] + $counts['unverified'] ) > 0 ) { $bcol = '#ffb900'; $bbg = '#fff8e5'; $btitle = 'Mostly clear — a few to confirm'; $bmsg = 'Some plugins could not be confirmed from published data. Test them on staging before upgrading PHP.'; }
        elseif ( $remaining > 0 )                                  { $bcol = '#2271b1'; $bbg = '#f0f6fc'; $btitle = 'Ready to check'; $bmsg = 'Click the button below to look your active plugins up on WordPress.org.'; }
        else                                                       { $bcol = '#46b450'; $bbg = '#edf7ed'; $btitle = 'All checked plugins look ready'; $bmsg = 'Every active plugin here looks ready for PHP ' . $target . '. Always confirm on staging — this reads published data, it does not run your plugins.'; }
        ?>
        <h2 style="margin-top:28px;">PHP <?php echo esc_html( $target ); ?> readiness <span style="font-weight:normal;color:#777;">(from WordPress.org published data)</span></h2>

        <div style="max-width:820px;margin:8px 0 14px;padding:14px 18px;border-left:6px solid <?php echo esc_attr( $bcol ); ?>;background:<?php echo esc_attr( $bbg ); ?>;">
            <p style="margin:0;font-size:15px;font-weight:700;color:<?php echo esc_attr( $bcol ); ?>;"><?php echo esc_html( $btitle ); ?></p>
            <p style="margin:6px 0 0;color:#333;"><?php echo esc_html( $bmsg ); ?></p>
            <p style="margin:6px 0 0;color:#777;font-size:12px;"><?php echo esc_html( 'This server runs PHP ' . $current . '. Ready: ' . $counts['ready'] . ' · Verify: ' . ( $counts['verify'] + $counts['unverified'] ) . ' · High-risk: ' . $counts['risk'] . ' · Not checked: ' . $remaining . '.' ); ?></p>
        </div>

        <table class="widefat striped" style="max-width:900px;">
            <thead><tr><th>Plugin</th><th>Installed</th><th>Requires PHP</th><th>Last updated</th><th>Verdict</th></tr></thead>
            <tbody>
            <?php foreach ( $rows as $r ) : $c = $r['c']; ?>
                <tr>
                    <td><?php echo esc_html( $r['name'] ); ?></td>
                    <td><?php echo esc_html( $r['ver'] !== '' ? $r['ver'] : '—' ); ?></td>
                    <td><?php echo esc_html( $r['req'] ); ?></td>
                    <td><?php echo esc_html( $r['updated'] ); ?></td>
                    <td>
                        <span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:<?php echo esc_attr( $c['color'] ); ?>;vertical-align:middle;margin-right:6px;"></span>
                        <strong style="color:<?php echo esc_attr( $c['color'] ); ?>;"><?php echo esc_html( $c['label'] ); ?></strong>
                        <div style="color:#666;font-size:12px;margin-top:2px;"><?php echo esc_html( $c['note'] ); ?></div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <p style="margin-top:10px;">
            <?php if ( $remaining > 0 ) : ?>
                <a href="<?php echo $check_url; ?>" class="button button-primary">Check compatibility on WordPress.org (<?php echo esc_html( $remaining ); ?> left)</a>
                <span style="color:#777;margin-left:8px;">Checks up to <?php echo esc_html( (int) DP_MEMSCAN_PHPCOMPAT_BATCH ); ?> at a time — click again for more.</span>
            <?php else : ?>
                <span style="color:#777;">All active plugins checked. Results are cached and refresh weekly.</span>
            <?php endif; ?>
        </p>

        <p style="color:#777;font-style:italic;max-width:820px;">This uses WordPress.org's published data (declared PHP requirement, WordPress "tested up to," and last-updated date) — it does <strong>not</strong> execute your plugins, so a green verdict is a strong signal, not a guarantee. The only certain test is running the upgrade on staging. Premium and custom plugins are not in the WordPress.org directory and show as "not in the directory" — check the developer's own compatibility notes for those.</p>
        <?php
    }
}
/* ==================== 6) PHP VERSION END-OF-LIFE ADVISORY ==================== */
/* Read-only, no network. Compares the running PHP version against php.net's      */
/* published support schedule (2yr active + 2yr security, aligned to Dec 31 for   */
/* 8.1+). Shows ONLY on the Memory Scan page — never in admin notices or the       */
/* dashboard. The schedule is fixed/published, so a small built-in table is safe. */

if ( ! function_exists( 'dp_memscan_php_eol_table' ) ) {
    function dp_memscan_php_eol_table() {
        // major.minor => array( active-support ends, security-support ends ).
        return array(
            '5.6' => array( '2017-01-19', '2018-12-31' ),
            '7.0' => array( '2018-01-04', '2019-01-10' ),
            '7.1' => array( '2018-12-01', '2019-12-01' ),
            '7.2' => array( '2019-11-30', '2020-11-30' ),
            '7.3' => array( '2020-12-06', '2021-12-06' ),
            '7.4' => array( '2021-11-28', '2022-11-28' ),
            '8.0' => array( '2022-11-26', '2023-11-26' ),
            '8.1' => array( '2023-11-25', '2025-12-31' ),
            '8.2' => array( '2024-12-31', '2026-12-31' ),
            '8.3' => array( '2025-12-31', '2027-12-31' ),
            '8.4' => array( '2026-12-31', '2028-12-31' ),
            '8.5' => array( '2027-12-31', '2029-12-31' ),
        );
    }
}

if ( ! function_exists( 'dp_memscan_php_eol_status' ) ) {
    function dp_memscan_php_eol_status() {
        $v     = PHP_VERSION;
        $parts = explode( '.', $v );
        $mm    = isset( $parts[0], $parts[1] ) ? ( $parts[0] . '.' . $parts[1] ) : $v;
        $table = dp_memscan_php_eol_table();
        $now   = time();

        if ( ! isset( $table[ $mm ] ) ) {
            if ( version_compare( $mm, '5.6', '<' ) ) {
                return array( 'level' => 'eol', 'color' => '#dc3232',
                    'title' => 'PHP ' . $v . ' is long past end of life',
                    'msg'   => 'This PHP version is extremely old and unsupported. Upgrade to a current release (PHP 8.3 or newer) as soon as possible.' );
            }
            return array( 'level' => 'unknown', 'color' => '#2271b1',
                'title' => 'PHP ' . $v,
                'msg'   => 'This is newer than this tool\'s reference list — almost certainly supported. Confirm the end-of-life date at php.net/supported-versions.php.' );
        }

        list( $active_end, $sec_end ) = $table[ $mm ];
        $active_ts = strtotime( $active_end );
        $sec_ts    = strtotime( $sec_end );

        if ( $now > $sec_ts ) {
            return array( 'level' => 'eol', 'color' => '#dc3232',
                'title' => 'PHP ' . $v . ' is end of life',
                'msg'   => 'PHP ' . $mm . ' stopped receiving security patches on ' . date_i18n( 'F j, Y', $sec_ts ) . '. The whole site is running on an unpatched runtime. Upgrade to PHP 8.3 or newer as soon as you can — check the plugin readiness above first, then have your host switch the PHP version.' );
        }
        if ( $now > $active_ts ) {
            $soon = ( $sec_ts - $now ) < ( 182 * DAY_IN_SECONDS );
            if ( $soon ) {
                return array( 'level' => 'warn', 'color' => '#ffb900',
                    'title' => 'PHP ' . $v . ' reaches end of life soon',
                    'msg'   => 'PHP ' . $mm . ' is in security-only support and reaches end of life on ' . date_i18n( 'F j, Y', $sec_ts ) . '. Plan your upgrade to PHP 8.4 now, so the site is not caught on an unpatched version.' );
            }
            return array( 'level' => 'ok', 'color' => '#46b450',
                'title' => 'PHP ' . $v . ' is supported (security fixes only)',
                'msg'   => 'PHP ' . $mm . ' is in security-only support and reaches end of life on ' . date_i18n( 'F j, Y', $sec_ts ) . '. You are fine for now; plan to move to a newer branch before that date.' );
        }
        return array( 'level' => 'ok', 'color' => '#46b450',
            'title' => 'PHP ' . $v . ' is actively supported',
            'msg'   => 'PHP ' . $mm . ' receives bug fixes and security patches until ' . date_i18n( 'F j, Y', $active_ts ) . ', then security fixes until ' . date_i18n( 'F j, Y', $sec_ts ) . '. Nothing to do.' );
    }
}

if ( ! function_exists( 'dp_memscan_render_php_eol_section' ) ) {
    function dp_memscan_render_php_eol_section() {
        if ( ! current_user_can( 'manage_options' ) ) { return; }
        $s = dp_memscan_php_eol_status();
        ?>
        <h2 style="margin-top:28px;">PHP version support <span style="font-weight:normal;color:#777;">(security patch status)</span></h2>
        <div style="max-width:820px;margin:8px 0 14px;padding:14px 18px;border-left:6px solid <?php echo esc_attr( $s['color'] ); ?>;background:#fff;box-shadow:0 1px 1px rgba(0,0,0,.06);">
            <p style="margin:0;font-size:15px;font-weight:700;color:<?php echo esc_attr( $s['color'] ); ?>;">
                <span style="display:inline-block;width:11px;height:11px;border-radius:50%;background:<?php echo esc_attr( $s['color'] ); ?>;vertical-align:middle;margin-right:8px;"></span>
                <?php echo esc_html( $s['title'] ); ?>
            </p>
            <p style="margin:6px 0 0;color:#333;"><?php echo esc_html( $s['msg'] ); ?></p>
            <p style="margin:6px 0 0;color:#777;font-size:12px;">Source: php.net published support schedule. This checks the PHP version this server runs — it does not change it; your host controls the PHP version.</p>
        </div>
        <?php
    }
}
/* ==================== 7) SITE HEALTH INTEGRATION ==================== */
/* Surfaces the PHP-support and memory-headroom verdicts in WordPress'         */
/* own Tools > Site Health screen, where hosts and experienced admins look.    */
/* Read-only; reuses the existing verdict helpers. Two "direct" tests.         */
/* Plain strings (no gettext) to match the rest of this file and stay correct  */
/* in both the standalone and the bundled Dynamic Post copy.                   */

if ( ! function_exists( 'dp_memscan_sitehealth_php_eol' ) ) {
    function dp_memscan_sitehealth_php_eol() {
        $s    = dp_memscan_php_eol_status();
        $scan = esc_url( admin_url( 'admin.php?page=dp_memory_scan' ) );

        if ( $s['level'] === 'eol' )         { $status = 'critical';    $color = 'red'; }
        elseif ( $s['level'] === 'warn' )    { $status = 'recommended'; $color = 'orange'; }
        elseif ( $s['level'] === 'unknown' ) { $status = 'recommended'; $color = 'blue'; }
        else                                 { $status = 'good';        $color = 'green'; }

        return array(
            'label'       => $s['title'],
            'status'      => $status,
            'badge'       => array( 'label' => 'Security', 'color' => $color ),
            'description' => '<p>' . esc_html( $s['msg'] ) . '</p>',
            'actions'     => '<p><a href="' . $scan . '">Open Memory Scan</a> &middot; <a href="https://www.php.net/supported-versions.php" target="_blank" rel="noopener noreferrer">PHP support schedule</a></p>',
            'test'        => 'dp_memscan_php_eol',
        );
    }
}

if ( ! function_exists( 'dp_memscan_sitehealth_memory' ) ) {
    function dp_memscan_sitehealth_memory() {
        $scan      = esc_url( admin_url( 'admin.php?page=dp_memory_scan' ) );
        $ceiling_b = dp_memscan_ceiling_b();
        $peaks     = get_transient( 'dp_memscan_peaks' );
        if ( ! is_array( $peaks ) ) { $peaks = array(); }
        $observed = 0;
        foreach ( $peaks as $p ) { if ( (int) $p > $observed ) { $observed = (int) $p; } }

        if ( $observed === 0 ) {
            return array(
                'label'       => 'PHP memory headroom is not measured yet',
                'status'      => 'good',
                'badge'       => array( 'label' => 'Performance', 'color' => 'gray' ),
                'description' => '<p>Memory Scan has not recorded a peak yet. Browse a few pages and open the heaviest admin task, then reload.</p>',
                'actions'     => '<p><a href="' . $scan . '">Open Memory Scan</a></p>',
                'test'        => 'dp_memscan_memory',
            );
        }

        $ev = dp_memscan_evaluate( $observed, $ceiling_b );
        if ( $ev['level'] === 'down' )     { $status = 'critical';    $color = 'red';    $label = 'Low PHP memory headroom'; }
        elseif ( $ev['level'] === 'warn' ) { $status = 'recommended'; $color = 'orange'; $label = 'PHP memory headroom is tight'; }
        else                               { $status = 'good';        $color = 'green';  $label = 'PHP memory headroom is comfortable'; }

        $ceil_txt = ( $ceiling_b === -1 ) ? 'unlimited' : ( dp_memscan_mb( $ceiling_b ) . ' MB' );
        $desc = 'The heaviest request measured used ' . dp_memscan_mb( $observed ) . ' MB of ' . $ceil_txt
              . ', leaving about ' . $ev['free_mb'] . ' MB after a 25% safety margin. Low headroom can crash the site under load.';

        return array(
            'label'       => $label,
            'status'      => $status,
            'badge'       => array( 'label' => 'Performance', 'color' => $color ),
            'description' => '<p>' . esc_html( $desc ) . '</p>',
            'actions'     => '<p><a href="' . $scan . '">Open Memory Scan</a></p>',
            'test'        => 'dp_memscan_memory',
        );
    }
}

if ( ! function_exists( 'dp_memscan_register_sitehealth_tests' ) ) {
    function dp_memscan_register_sitehealth_tests( $tests ) {
        $tests['direct']['dp_memscan_php_eol'] = array(
            'label' => 'PHP version support',
            'test'  => 'dp_memscan_sitehealth_php_eol',
        );
        $tests['direct']['dp_memscan_memory'] = array(
            'label' => 'PHP memory headroom',
            'test'  => 'dp_memscan_sitehealth_memory',
        );
        return $tests;
    }
    add_filter( 'site_status_tests', 'dp_memscan_register_sitehealth_tests' );
}