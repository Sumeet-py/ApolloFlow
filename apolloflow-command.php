<?php
/* Plugin Name: ApolloFlow Command Center */

add_action('admin_menu', function() {
    add_menu_page('ApolloFlow', 'ApolloFlow', 'manage_options', 'apollo-flow', 'apollo_render_dashboard', 'dashicons-heart', 2);
});

add_action('admin_post_reset_apollo', function() {
    delete_option('apollo_emergency_stack');
    wp_redirect(admin_url('admin.php?page=apollo-flow'));
    exit;
});

function apollo_render_dashboard() {
    $stack = get_option('apollo_emergency_stack', []);
    if (!is_array($stack)) { $stack = []; }
    $occupied = count($stack);
    $available = 12 - $occupied;
    ?>
    <style>
        /* CSS REMAINS TOTALLY UNTOUCHED - NO UI DRIFT */
        .apollo-wrap { padding: 20px; font-family: sans-serif; position: relative; background: #f8fafc; min-height: 90vh; }
        .apollo-wrap::before { content: '+'; position: fixed; top: 50%; left: 55%; transform: translate(-50%, -50%); font-size: 800px; color: rgba(239, 68, 68, 0.03); z-index: 0; pointer-events: none; }
        .ecg-svg { width: 80px; height: 25px; vertical-align: middle; margin-left: 10px; }
        .ecg-path { stroke: #22c55e; stroke-width: 3; fill: none; stroke-dasharray: 1000; stroke-dashoffset: 1000; animation: draw 2s linear infinite; }
        @keyframes draw { to { stroke-dashoffset: 0; } }
        
        .stats-row { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 30px; position: relative; z-index: 10; }
        .stat-card { background: white; padding: 40px 20px; border-radius: 15px; text-align: center; box-shadow: 0 4px 6px rgba(0,0,0,0.02); }
        .stat-card h3 { margin: 0; font-size: 14px; color: #1e293b; letter-spacing: 1px; }
        .stat-val { font-size: 64px; font-weight: 900; color: #1e293b; line-height: 1.1; display: block; }
        
        .grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 20px; position: relative; z-index: 10; }
        .bed { background: white; border: 2px solid #e2e8f0; border-radius: 15px; padding: 30px; text-align: center; transition: 0.3s; }
        .grid .bed.is-occupied { animation: emergency-pulse 1s infinite !important; border: 5px solid #ef4444 !important; background: #fee2e2 !important; }
        @keyframes emergency-pulse { 0% { box-shadow: 0 0 0px rgba(239, 68, 68, 0.7); } 50% { box-shadow: 0 0 20px rgba(239, 68, 68, 0.9); } 100% { box-shadow: 0 0 0px rgba(239, 68, 68, 0.7); } }
        
        .bed-no { font-size: 48px; font-weight: 900; color: #1e293b; line-height: 1; }
        .bed-status { font-size: 10px; font-weight: bold; text-transform: uppercase; margin-top: 5px; color: #94a3b8; }
        .is-occupied .bed-status { color: #ef4444; }
        
        .p-name { background: #ef4444; color: white; padding: 4px 8px; border-radius: 6px; font-size: 11px; font-weight: bold; margin-top: 10px; display: inline-block; text-transform: uppercase; }
        .p-stay { font-size: 10px; color: #7f1d1d; font-weight: bold; margin-top: 5px; display: block; }
        .release-btn { background: none; border: none; color: #ef4444; font-size: 10px; text-decoration: underline; cursor: pointer; margin-top: 10px; font-weight: bold; }
        .reset-btn { background: #ef4444; color: white; border: none; padding: 10px 20px; border-radius: 8px; font-weight: bold; cursor: pointer; box-shadow: 0 4px 10px rgba(239, 68, 68, 0.2); }
    </style>

    <div class="apollo-wrap">
        <div id="apollo-dynamic-content">
            <?php apollo_render_inner_content($available, $occupied, $stack); ?>
        </div>
    </div>

    <script>
        // LIVE REFRESH LOGIC
        function apolloRefresh() {
            jQuery.get(ajaxurl, { action: 'apollo_live_update' }, function(html) {
                jQuery('#apollo-dynamic-content').html(html);
            });
        }

        // RESET LOGIC
        function apolloReset() {
            if(confirm('Wipe the Command Center?')) {
                jQuery.post(ajaxurl, { action: 'apollo_reset_system' }, function() { apolloRefresh(); });
            }
        }

        // RELEASE LOGIC
        function apolloRelease(index) {
            jQuery.post(ajaxurl, { action: 'apollo_release_room', room_index: index }, function() { apolloRefresh(); });
        }

        // HEARTBEAT
        setInterval(apolloRefresh, 5000);
    </script>
    <?php
}

// SHARED CONTENT FUNCTION - INCLUDES BUTTONS
function apollo_render_inner_content($available, $occupied, $stack) {
    ?>
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:20px; position:relative; z-index:10;">
        <div>
            <h1 style="font-weight:900; margin:0; display:inline-block; vertical-align:middle;">ApolloFlow Command Center</h1>
            <div style="color:#22c55e; font-size:12px; font-weight:bold; margin-top:5px;">
                SYSTEM LIVE <svg class="ecg-svg" viewBox="0 0 100 40"><path class="ecg-path" d="M0 20 L30 20 L35 10 L40 30 L45 0 L50 40 L55 20 L100 20" /></svg>
            </div>
        </div>
        <button onclick="apolloReset()" class="reset-btn">RESET SYSTEM</button>
    </div>

    <div class="stats-row">
        <div class="stat-card"><h3>AVAILABLE</h3><span class="stat-val"><?php echo $available; ?></span></div>
        <div class="stat-card"><h3>OCCUPIED</h3><span class="stat-val"><?php echo $occupied; ?></span></div>
    </div>

    <div class="grid">
        <?php for ($i = 0; $i < 12; $i++): 
            $data = isset($stack[$i]) ? $stack[$i] : null;
            $is_occupied = !empty($data); ?>
            <div class="bed <?php echo $is_occupied ? 'is-occupied' : ''; ?>">
                <div class="bed-no"><?php echo str_pad($i+1, 2, '0', STR_PAD_LEFT); ?></div>
                <div class="bed-status"><?php echo $is_occupied ? 'OCCUPIED' : 'AVAILABLE'; ?></div>
                <?php if ($is_occupied): ?>
                    <div class="p-name"><?php echo esc_html($data['name']); ?></div>
                    <div class="p-stay">STAY: <?php echo esc_html($data['stay']); ?></div>
                    <button onclick="apolloRelease(<?php echo $i; ?>)" class="release-btn">RELEASE ROOM</button>
                <?php endif; ?>
            </div>
        <?php endfor; ?>
    </div>
    <?php
}

// BACK-END AJAX HOOKS
add_action('wp_ajax_apollo_live_update', function() {
    $stack = get_option('apollo_emergency_stack', []);
    apollo_render_inner_content(12 - count($stack), count($stack), $stack);
    wp_die();
});

add_action('wp_ajax_apollo_reset_system', function() {
    delete_option('apollo_emergency_stack');
    wp_die();
});

add_action('wp_ajax_apollo_release_room', function() {
    $index = intval($_POST['room_index']);
    $stack = get_option('apollo_emergency_stack', []);
    if (isset($stack[$index])) {
        unset($stack[$index]);
        update_option('apollo_emergency_stack', array_values($stack));
    }
    wp_die();
});
