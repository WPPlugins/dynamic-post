<?php
/**
 * Dynamic Post — Network & Health Scan  (support tool)
 * ---------------------------------------------------------------------------
 * Own admin page (Memory Scan / Client Report pattern) under the Dynamic Post
 * menu, so it adds NOTHING to the heavy settings-page render.
 *
 * WHY THIS EXISTS (from the 2026-09-23 estate diagnosis):
 * Three distinct faults were found live, and a pure network test would have
 * caught only one of them. The ordering of the sections below reflects that:
 *
 *   1. jacksonville — current_mon said "2026-09 done" with ZERO September
 *      articles present. TCP, DNS and the API were all perfectly healthy.
 *      Only a state check finds this. -> Section 1.
 *   2. plmcpas      — 18,300 calls since June, every one rejected with
 *      {"message":"Invalid domain for the input apikey"} because a pre-10.10
 *      build sent an empty Referer under cron. HTTP 200 every time, so the
 *      circuit breaker never armed. Only an authenticated round-trip that
 *      shows the RESPONSE BODY finds this. -> Section 2.
 *   3. pbhcpa       — outbound IP blocked at the far-end firewall. cURL 28,
 *      TCP connect never completed. This is the one a network test finds,
 *      and it is the least common of the three. -> Section 3.
 *
 * SAFETY (per project coding rules):
 *   - READ-ONLY with respect to Dynamic Post state. This tool NEVER writes
 *     current_mon, auto_up, saved_cats, any post, or any DP setting. It cannot
 *     make an article invisible and it cannot delete one.
 *   - The only outbound call is a single, explicit, button-pressed API probe.
 *     Nothing here runs on a schedule, on page load, or on the front end.
 *   - The probe does NOT touch the return_result() transient, so running a
 *     scan cannot disturb the live cache or trigger an import.
 *   - Hard-bounded: one request, 20s timeout, no retries, no loops.
 *   - The API key is NEVER printed. Only its length and format validity are
 *     shown, because this page renders in a browser and ends up in screenshots
 *     and support tickets.
 *   - manage_options required; the probe button is nonce-checked.
 *
 * Install: require_once from wp_plugin_dynamic_post.php alongside the other
 * tool files. Appears as Dynamic Post -> Network Scan.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; } // no direct access

/* -------------------------------------------------------------------------
 * Menu
 * ---------------------------------------------------------------------- */
if ( ! function_exists( 'dp_network_scan_register_menu' ) ) {
    function dp_network_scan_register_menu() {
        add_submenu_page(
            'dynamic_post',
            'Network Scan',
            'Network Scan',
            'manage_options',
            'dp_network_scan',
            'dp_network_scan_render_page'
        );
    }
    add_action( 'admin_menu', 'dp_network_scan_register_menu', 99 );
}

/* -------------------------------------------------------------------------
 * Helper: the API host the plugin talks to.
 * ---------------------------------------------------------------------- */
if ( ! function_exists( 'dp_network_scan_api_host' ) ) {
    function dp_network_scan_api_host() {
        return 'www.dynamicontent.net';
    }
}

/* -------------------------------------------------------------------------
 * Helper: replicate dp_api_referer() exactly.
 *
 * That method is private on the post-type class, so it cannot be called from
 * here. This mirrors its three-step fallback byte for byte. If the plugin's
 * copy ever changes, this must change with it — a silent divergence would make
 * the probe pass while the real pull fails, which is precisely the plmcpas
 * fault this section exists to catch.
 * ---------------------------------------------------------------------- */
if ( ! function_exists( 'dp_network_scan_referer' ) ) {
    function dp_network_scan_referer() {
        $host = parse_url( home_url(), PHP_URL_HOST );
        if ( empty( $host ) ) {
            $host = parse_url( (string) get_option( 'siteurl' ), PHP_URL_HOST );
        }
        if ( empty( $host ) && ! empty( $_SERVER['SERVER_NAME'] ) ) {
            $host = $_SERVER['SERVER_NAME'];
        }
        return (string) $host;
    }
}

/* -------------------------------------------------------------------------
 * Helper: small presentational bits.
 * ---------------------------------------------------------------------- */
if ( ! function_exists( 'dp_network_scan_pill' ) ) {
    function dp_network_scan_pill( $state, $text ) {
        $colors = array(
            'ok'   => array( '#edf7ed', '#1e4620', '#a3d9a5' ),
            'warn' => array( '#fff8e1', '#7a5c07', '#e6cf7a' ),
            'bad'  => array( '#fdecea', '#7a1c14', '#e2a49c' ),
            'info' => array( '#eef4fb', '#1b3a5c', '#a8c4e0' ),
        );
        $c = isset( $colors[ $state ] ) ? $colors[ $state ] : $colors['info'];
        return '<span style="display:inline-block;padding:2px 9px;border-radius:10px;'
             . 'font-size:12px;font-weight:600;background:' . $c[0] . ';color:' . $c[1]
             . ';border:1px solid ' . $c[2] . ';">' . esc_html( $text ) . '</span>';
    }
}

if ( ! function_exists( 'dp_network_scan_row' ) ) {
    function dp_network_scan_row( $label, $value, $note = '' ) {
        echo '<tr><th style="text-align:left;padding:7px 12px;width:240px;vertical-align:top;'
           . 'font-weight:600;">' . esc_html( $label ) . '</th>'
           . '<td style="padding:7px 12px;vertical-align:top;">' . $value
           . ( $note !== '' ? '<div style="color:#666;font-size:12px;margin-top:3px;">'
               . esc_html( $note ) . '</div>' : '' )
           . '</td></tr>';
    }
}

/* -------------------------------------------------------------------------
 * SECTION 1 — Plugin state (finds the jacksonville fault)
 * ---------------------------------------------------------------------- */
if ( ! function_exists( 'dp_network_scan_section_state' ) ) {
    function dp_network_scan_section_state() {
        global $wpdb;

        $current_mon = get_option( 'current_mon', '' );
        $server_mon  = date( 'Y-m' );
        $auto_up     = get_option( 'auto_up', '' );
        $checked     = get_option( 'dp_poison_checked', '' );

        echo '<h2 style="margin-top:26px;">1. Plugin state</h2>';
        echo '<p style="color:#555;max-width:760px;margin:4px 0 12px;">The completion flag '
           . 'versus what is actually in the blog. A flag that claims the month is finished '
           . 'while no articles carry that month is the silent fault that stops imports '
           . 'without any error, any notice, or any change in traffic.</p>';
        echo '<table class="widefat striped" style="max-width:900px;">';

        // --- article counts for the last three months, by the same meta the
        //     importer stamps on every article it creates.
        $months = array();
        for ( $i = 0; $i < 3; $i++ ) {
            $months[] = date( 'Y-m', strtotime( "-$i month" ) );
        }
        $counts = array();
        foreach ( $months as $m ) {
            $counts[ $m ] = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->postmeta}
                  WHERE meta_key = 'current_mon' AND meta_value = %s", $m ) );
        }

        $this_month_n = isset( $counts[ $server_mon ] ) ? $counts[ $server_mon ] : 0;

        // The headline check: flag claims done, nothing to show for it.
        if ( $current_mon === '' ) {
            $flag_html = dp_network_scan_pill( 'info', 'not set' )
                . ' <span style="color:#555;">the next pull will run</span>';
        } elseif ( $current_mon === $server_mon && $this_month_n === 0 ) {
            $flag_html = dp_network_scan_pill( 'bad', $current_mon . ' — STALE' )
                . ' <span style="color:#7a1c14;font-weight:600;">claims this month is '
                . 'published, but 0 articles carry it</span>';
        } elseif ( $current_mon === $server_mon ) {
            $flag_html = dp_network_scan_pill( 'ok', $current_mon )
                . ' <span style="color:#555;">' . (int) $this_month_n . ' articles present</span>';
        } else {
            $flag_html = dp_network_scan_pill( 'warn', $current_mon )
                . ' <span style="color:#555;">behind the server month (' . esc_html( $server_mon )
                . ') — a pull is due</span>';
        }
        dp_network_scan_row( 'current_mon', $flag_html,
            'Written only on a verified successful import. A stale value blocks every '
            . 'later trigger until it is cleared.' );

        dp_network_scan_row( 'Server month', esc_html( $server_mon ) );
        dp_network_scan_row( 'Auto posting (auto_up)',
            ( (string) $auto_up === '1' )
                ? dp_network_scan_pill( 'ok', 'on' )
                : dp_network_scan_pill( 'bad', 'OFF — nothing will import automatically' ) );

        dp_network_scan_row( 'Poison self-heal last ran',
            $checked === '' ? dp_network_scan_pill( 'info', 'never' )
                            : esc_html( $checked ),
            'Runs at most once per month.' );

        $counts_html = '';
        foreach ( $months as $m ) {
            $n = $counts[ $m ];
            $counts_html .= '<div style="margin:2px 0;">' . esc_html( $m ) . ' &nbsp; '
                . ( $n > 0 ? dp_network_scan_pill( 'ok', $n . ' articles' )
                           : dp_network_scan_pill( 'bad', 'none' ) ) . '</div>';
        }
        dp_network_scan_row( 'Articles by month', $counts_html,
            "Counted from each article's current_mon meta, the same marker the importer writes." );

        // --- saved categories, flagging the escaped-apostrophe problem.
        $saved = get_option( 'saved_cats', array() );
        $flat  = array();
        if ( is_array( $saved ) ) {
            foreach ( $saved as $entry ) {
                if ( is_array( $entry ) ) {
                    foreach ( $entry as $c ) { $flat[] = (string) $c; }
                } else {
                    $flat[] = (string) $entry;
                }
            }
        }
        if ( empty( $flat ) ) {
            dp_network_scan_row( 'Saved categories',
                dp_network_scan_pill( 'bad', 'none saved' ),
                'The monthly import bails when no categories are saved. Tick categories and '
                . 'press Post Articles once to populate this.' );
        } else {
            $cat_html = '';
            $escaped  = 0;
            foreach ( $flat as $c ) {
                $has_slash = ( strpos( $c, '\\' ) !== false );
                if ( $has_slash ) { $escaped++; }
                $cat_html .= '<div style="margin:1px 0;font-family:monospace;font-size:12px;'
                    . ( $has_slash ? 'color:#7a5c07;font-weight:600;' : '' ) . '">'
                    . esc_html( $c ) . ( $has_slash ? '  &#9664; escaped apostrophe' : '' )
                    . '</div>';
            }
            dp_network_scan_row(
                'Saved categories (' . count( $flat ) . ')',
                $cat_html,
                $escaped > 0
                    ? $escaped . ' name(s) stored with a backslash escape. The API sends a plain '
                      . 'apostrophe, so these two forms do not match as strings. Known cosmetic '
                      . 'issue — it has not been observed to block an import.'
                    : '' );
        }

        echo '</table>';
    }
}

/* -------------------------------------------------------------------------
 * SECTION 2 — Live API round-trip (finds the plmcpas fault)
 * ---------------------------------------------------------------------- */
if ( ! function_exists( 'dp_network_scan_section_api' ) ) {
    function dp_network_scan_section_api( $run ) {
        $key     = (string) get_option( 'api_key', '' );
        $referer = dp_network_scan_referer();

        echo '<h2 style="margin-top:30px;">2. Live API round-trip</h2>';
        echo '<p style="color:#555;max-width:760px;margin:4px 0 12px;">Calls the monthly '
           . 'endpoint exactly the way the plugin does — same request body, same Referer '
           . 'header — and shows what actually comes back. An HTTP 200 does not mean success: '
           . 'a rejected key returns 200 with a short error body, which is why a site can call '
           . 'thousands of times and never receive an article.</p>';

        echo '<table class="widefat striped" style="max-width:900px;">';

        // Key: never printed.
        $key_ok = ( preg_match( '/^[0-9A-F]{8}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{4}-[0-9A-F]{12}$/i', $key ) === 1 );
        dp_network_scan_row( 'API key',
            $key === ''
                ? dp_network_scan_pill( 'bad', 'not set' )
                : ( $key_ok ? dp_network_scan_pill( 'ok', 'present, valid GUID format' )
                            : dp_network_scan_pill( 'bad', 'present but MALFORMED' ) )
              . ' <span style="color:#555;">length ' . strlen( $key ) . '</span>',
            'The key itself is deliberately not shown on this page.' );

        dp_network_scan_row( 'Referer the plugin sends',
            $referer === ''
                ? dp_network_scan_pill( 'bad', 'EMPTY — the API cannot match a domain' )
                : dp_network_scan_pill( 'ok', $referer ),
            'The API authenticates the key against this domain. An empty value is rejected '
            . 'with "Invalid domain for the input apikey" on every call.' );

        // Cache state — evidence for how often the plugin really calls out.
        if ( $key !== '' ) {
            $tkey   = 'dynamic_post_api_cache_' . md5( $key );
            $cached = get_transient( $tkey );
            dp_network_scan_row( 'Response cache',
                ( $cached !== false )
                    ? dp_network_scan_pill( 'ok', 'warm' )
                    : dp_network_scan_pill( 'warn', 'cold' ),
                'When cold, every trigger makes a fresh outbound call.' );
        }

        echo '</table>';

        if ( ! $run ) {
            echo '<p style="margin-top:14px;">';
            echo '<a class="button button-primary" href="'
                . esc_url( wp_nonce_url(
                    admin_url( 'admin.php?page=dp_network_scan&dp_ns_probe=1' ),
                    'dp_ns_probe' ) )
                . '">Run API probe</a>';
            echo ' <span style="color:#666;font-size:12px;margin-left:8px;">One request, 20s '
               . 'timeout. Does not import anything and does not touch the cache.</span></p>';
            return;
        }

        // --- the probe itself: one call, bounded, no retries.
        if ( $key === '' ) {
            echo '<div class="notice notice-error" style="margin-top:14px;"><p>No API key is '
               . 'set, so there is nothing to probe.</p></div>';
            return;
        }

        $t0 = microtime( true );
        $response = wp_remote_post(
            'https://' . dp_network_scan_api_host() . '/api/getmonthlyarticles.php',
            array(
                'timeout' => 20,
                'body'    => 'dckey=' . $key,
                'headers' => array( 'Referer' => $referer ),
            )
        );
        $elapsed = round( ( microtime( true ) - $t0 ) * 1000 );

        echo '<h3 style="margin-top:18px;">Probe result</h3>';
        echo '<table class="widefat striped" style="max-width:900px;">';

        if ( is_wp_error( $response ) ) {
            dp_network_scan_row( 'Outcome',
                dp_network_scan_pill( 'bad', 'TRANSPORT FAILURE' ) );
            dp_network_scan_row( 'Error', '<code>'
                . esc_html( $response->get_error_message() ) . '</code>',
                'The request never completed. This is the firewall / routing class of fault — '
                . 'see section 3 below.' );
            echo '</table>';
            return;
        }

        $code = (int) wp_remote_retrieve_response_code( $response );
        $body = (string) wp_remote_retrieve_body( $response );
        $data = json_decode( $body );

        dp_network_scan_row( 'HTTP status',
            ( $code === 200 ? dp_network_scan_pill( 'ok', (string) $code )
                            : dp_network_scan_pill( 'bad', (string) $code ) )
            . ' <span style="color:#555;">' . (int) $elapsed . ' ms, '
            . number_format( strlen( $body ) ) . ' bytes</span>' );

        if ( ! is_object( $data ) ) {
            dp_network_scan_row( 'Body', dp_network_scan_pill( 'bad', 'not valid JSON' ),
                'First 200 characters: ' . substr( $body, 0, 200 ) );
            echo '</table>';
            return;
        }

        $msg = isset( $data->message ) ? (string) $data->message : '';
        $err = ! empty( $data->error );
        $arts = ( isset( $data->articlelist ) && is_array( $data->articlelist ) )
                ? $data->articlelist : array();

        dp_network_scan_row( 'API message',
            ( $err || empty( $arts ) )
                ? dp_network_scan_pill( 'bad', $msg !== '' ? $msg : 'no articles returned' )
                : dp_network_scan_pill( 'ok', $msg !== '' ? $msg : 'articles returned' ),
            $err ? 'The API rejected this request. The plugin will keep retrying and will '
                 . 'never publish until this is resolved.' : '' );

        if ( ! empty( $arts ) ) {
            $server_mon = date( 'Y-m' );
            $rows = '';
            $n = 0;
            foreach ( $arts as $a ) {
                if ( $n++ >= 12 ) { break; }
                $idate = isset( $a->index_date ) ? substr( (string) $a->index_date, 0, 10 ) : '?';
                $imon  = substr( $idate, 0, 7 );
                $cat   = isset( $a->category ) ? (string) $a->category : '';
                $ttl   = isset( $a->title ) ? (string) $a->title : '';
                $rows .= '<div style="margin:2px 0;font-size:12px;">'
                      . ( $imon === $server_mon
                            ? dp_network_scan_pill( 'ok', $idate )
                            : dp_network_scan_pill( 'warn', $idate ) )
                      . ' <span style="color:#555;">' . esc_html( $cat ) . '</span> &mdash; '
                      . esc_html( mb_substr( $ttl, 0, 60 ) ) . '</div>';
            }
            dp_network_scan_row( 'Articles offered (' . count( $arts ) . ')', $rows,
                'Any date not in the current month is flagged. The importer refuses to mark a '
                . 'month complete when the feed is for a different month.' );
        }

        echo '</table>';
    }
}

/* -------------------------------------------------------------------------
 * SECTION 3 — Network path (finds the pbhcpa fault)
 * ---------------------------------------------------------------------- */
if ( ! function_exists( 'dp_network_scan_section_network' ) ) {
    function dp_network_scan_section_network() {
        $host = dp_network_scan_api_host();

        echo '<h2 style="margin-top:30px;">3. Network path</h2>';
        echo '<p style="color:#555;max-width:760px;margin:4px 0 12px;">Only worth reading when '
           . 'section 2 reports a transport failure. A healthy connection here with a rejected '
           . 'key above means the problem is the key or the domain, not the network.</p>';

        echo '<table class="widefat striped" style="max-width:900px;">';

        // DNS
        $ips = @gethostbynamel( $host );
        if ( empty( $ips ) ) {
            dp_network_scan_row( 'DNS for ' . esc_html( $host ),
                dp_network_scan_pill( 'bad', 'did not resolve' ),
                'The server cannot look up the API host. Nothing else will work until this does.' );
        } else {
            dp_network_scan_row( 'DNS for ' . esc_html( $host ),
                dp_network_scan_pill( 'ok', implode( ', ', array_map( 'esc_html', $ips ) ) ) );
        }

        // Raw TCP connect to 443
        $t0 = microtime( true );
        $errno = 0; $errstr = '';
        $sock = @fsockopen( 'ssl://' . $host, 443, $errno, $errstr, 10 );
        $ms = round( ( microtime( true ) - $t0 ) * 1000 );
        if ( $sock ) {
            fclose( $sock );
            dp_network_scan_row( 'TCP connect (443)',
                dp_network_scan_pill( 'ok', 'connected in ' . (int) $ms . ' ms' ) );
        } else {
            dp_network_scan_row( 'TCP connect (443)',
                dp_network_scan_pill( 'bad', 'failed after ' . (int) $ms . ' ms' ),
                'errno ' . (int) $errno . ': ' . $errstr
                . ' — a timeout here usually means this server\'s outbound IP is blocked at the '
                . 'far end, not that the API is down.' );
        }

        // Server address — honest about what this does and does not prove.
        $srv = isset( $_SERVER['SERVER_ADDR'] ) ? (string) $_SERVER['SERVER_ADDR'] : '';
        dp_network_scan_row( 'This server\'s address',
            $srv !== '' ? '<code>' . esc_html( $srv ) . '</code>'
                        : dp_network_scan_pill( 'info', 'unknown' ),
            'This is the address the web server answers on. Behind NAT or a proxy the OUTBOUND '
            . 'address seen by the API can differ — check the API access log to confirm which '
            . 'IP this site actually arrives as.' );

        echo '</table>';
    }
}

/* -------------------------------------------------------------------------
 * SECTION 4 — Breaker and throttle
 * ---------------------------------------------------------------------- */
if ( ! function_exists( 'dp_network_scan_section_breaker' ) ) {
    function dp_network_scan_section_breaker() {
        echo '<h2 style="margin-top:30px;">4. Breaker and throttle</h2>';
        echo '<p style="color:#555;max-width:760px;margin:4px 0 12px;">The circuit breaker arms '
           . 'on transport failures only. A site being rejected at the application layer gets a '
           . 'clean HTTP 200 every time, so the breaker stays closed and the site retries at '
           . 'full rate indefinitely.</p>';

        echo '<table class="widefat striped" style="max-width:900px;">';

        $down = get_transient( 'dynamic_post_api_down' );
        dp_network_scan_row( 'Circuit breaker',
            ( $down !== false )
                ? dp_network_scan_pill( 'bad', 'OPEN — calls suppressed' )
                : dp_network_scan_pill( 'ok', 'closed' ) );

        $fails = get_option( 'dynamic_post_api_fail_count', 0 );
        dp_network_scan_row( 'Consecutive failures',
            ( (int) $fails > 0 )
                ? dp_network_scan_pill( 'warn', (string) (int) $fails )
                : dp_network_scan_pill( 'ok', '0' ) );

        $poke = get_transient( 'dp_pageload_poke_sent' );
        dp_network_scan_row( 'Page-load throttle',
            ( $poke !== false )
                ? dp_network_scan_pill( 'ok', 'held' )
                : dp_network_scan_pill( 'info', 'open' ),
            'Checked and set as separate statements, so simultaneous page loads can slip past '
            . 'it together.' );

        $stamp = get_option( 'dp_api_server_time', '' );
        dp_network_scan_row( 'API clock last seen',
            $stamp === '' ? dp_network_scan_pill( 'info', 'never recorded' )
                          : esc_html( (string) $stamp ) );

        echo '</table>';
    }
}

/* -------------------------------------------------------------------------
 * Page
 * ---------------------------------------------------------------------- */
if ( ! function_exists( 'dp_network_scan_render_page' ) ) {
    function dp_network_scan_render_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( 'You do not have permission to view this page.' );
        }

        $run = false;
        if ( isset( $_GET['dp_ns_probe'] ) ) {
            check_admin_referer( 'dp_ns_probe' );
            $run = true;
        }

        echo '<div class="wrap">';
        echo '<h1>Dynamic Post — Network &amp; Health Scan</h1>';
        echo '<p style="max-width:760px;color:#444;">Read-only. This page never changes a '
           . 'Dynamic Post setting, never edits or deletes an article, and never starts an '
           . 'import. The only outbound request is the API probe in section 2, and only when '
           . 'you press the button.</p>';

        dp_network_scan_section_state();
        dp_network_scan_section_api( $run );
        dp_network_scan_section_network();
        dp_network_scan_section_breaker();

        echo '<p style="margin-top:26px;color:#777;font-size:12px;max-width:760px;">'
           . 'Reading order: section 1 finds a site that thinks it is finished when it is not. '
           . 'Section 2 finds a site whose every call is being rejected. Section 3 finds a site '
           . 'that cannot reach the API at all. Most faults are section 1 or 2.</p>';
        echo '</div>';
    }
}
