<?php
/* Plugin Name: ApolloFlow Triage Lab - Elite Edition */

add_action('wp_enqueue_scripts', function() { wp_enqueue_script('jquery'); });

// 1. THE AJAX HANDLER: Now handles Name, Status, and Recovery Time
add_action('wp_ajax_apollo_submit_triage', 'apollo_process_triage');
add_action('wp_ajax_nopriv_apollo_submit_triage', 'apollo_process_triage');

function apollo_process_triage() {
    $status = isset($_POST['status']) ? sanitize_text_field($_POST['status']) : '';
    $name   = isset($_POST['patient_name']) ? sanitize_text_field($_POST['patient_name']) : 'Unknown';
    $stay   = isset($_POST['recovery_days']) ? sanitize_text_field($_POST['recovery_days']) : '0';

    // Only log Critical cases to the Command Centre
    if (strpos($status, 'CRITICAL') === false) {
        wp_send_json_success('STABLE_IGNORED');
        wp_die();
    }

    $stack = get_option('apollo_emergency_stack', []);
    if (!is_array($stack)) { $stack = []; }
    
    if (count($stack) >= 12) { array_shift($stack); }

    // Store as an array with the new data points
    $stack[] = [
        'name'   => $name,
        'status' => $status,
        'stay'   => $stay . ' Days',
        'time'   => current_time('mysql')
    ];
    
    update_option('apollo_emergency_stack', $stack);
    wp_send_json_success();
    wp_die();
}

// 2. THE UI: Now with Patient Name and Recovery Calculation
function apollo_triage_ui() {
    ob_start(); ?>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;700&display=swap');
        
        #apollo-teleport-root {
            position: fixed !important; inset: 0 !important;
            width: 100vw !important; height: 100vh !important;
            background-color: #010409 !important;
            z-index: 99999999 !important;
            display: flex; justify-content: center; align-items: center;
            font-family: 'JetBrains Mono', monospace;
            visibility: hidden; overflow: hidden;
        }

        .ecg-monitor { position: absolute; width: 100% !important; height: 120px; opacity: 0.15; pointer-events: none; left: 0; }
        .pos-top { top: 5%; } .pos-mid { top: 50%; transform: translateY(-50%); } .pos-bot { bottom: 5%; }
        .ecg-line { stroke: #22c55e; stroke-width: 2; fill: none; stroke-dasharray: 2000; stroke-dashoffset: 2000; animation: ecg-flow 6s linear infinite; }
        .processing .ecg-line { animation: ecg-flow 1.2s linear infinite !important; stroke-width: 4; opacity: 0.4; }
        @keyframes ecg-flow { to { stroke-dashoffset: 0; } }

        .triage-console {
            background: #0d1117; padding: 50px; border-radius: 35px;
            width: 90%; max-width: 550px;
            border: 1px solid rgba(56, 189, 248, 0.3);
            box-shadow: 0 0 100px rgba(0,0,0,0.9);
            position: relative; z-index: 100;
        }

        /* NEW NAME FIELD */
        #patient-name {
            width: 100%; background: rgba(255,255,255,0.05);
            border: 1px solid rgba(56, 189, 248, 0.2);
            border-radius: 12px; padding: 15px 20px;
            color: #38bdf8; font-family: inherit;
            margin-bottom: 15px; outline: none;
        }

        #symptom-input {
            width: 100%; height: 150px;
            background: #ffffff !important; color: #010409 !important;
            border: none; border-radius: 16px;
            padding: 25px; font-family: inherit;
            font-size: 16px; margin-bottom: 25px;
            box-sizing: border-box; outline: none;
        }

        .analyze-btn {
            width: 100%; padding: 22px;
            background: #38bdf8; color: #010409;
            border: none; border-radius: 16px;
            font-weight: 800; letter-spacing: 2px;
            cursor: pointer; text-transform: uppercase;
        }
        .analyze-btn:disabled { background: #1e293b; color: #38bdf8; }
    </style>

    <div id="apollo-teleport-root">
        <svg class="ecg-monitor pos-top" viewBox="0 0 1000 40" preserveAspectRatio="none"><path class="ecg-line" d="M0 20 L300 20 L310 10 L320 30 L330 0 L340 40 L350 20 L650 20 L660 10 L670 30 L680 0 L690 40 L700 20 L1000 20" /></svg>
        <svg class="ecg-monitor pos-mid" viewBox="0 0 1000 40" preserveAspectRatio="none"><path class="ecg-line" d="M0 20 L100 20 L110 10 L120 30 L130 0 L140 40 L150 20 L450 20 L460 10 L470 30 L480 0 L490 40 L500 20 L800 20 L810 10 L820 30 L830 0 L840 40 L850 20 L1000 20" /></svg>
        <svg class="ecg-monitor pos-bot" viewBox="0 0 1000 40" preserveAspectRatio="none"><path class="ecg-line" d="M0 20 L500 20 L510 10 L520 30 L530 0 L540 40 L550 20 L1000 20" /></svg>

        <div class="triage-console">
            <h2 style="color:white; letter-spacing:5px; margin-top:0;">APOLLO_TRIAGE</h2>
            <input type="text" id="patient-name" placeholder="IDENTIFY PATIENT...">
            <textarea id="symptom-input" placeholder="WRITE SYMPTOMS..."></textarea>
            <button id="exec-btn" onclick="runTriage()" class="analyze-btn">EXECUTE ANALYSIS</button>
            <div id="triage-res" style="display:none; margin-top:20px; padding:15px; border-radius:12px; font-weight:bold; text-align:center;"></div>
        </div>
    </div>

    <script>
    (function($) {
        $(document).ready(function() {
            $('#apollo-teleport-root').detach().appendTo('body').css('visibility', 'visible');
        });
    })(jQuery);

    function runTriage() {
        const root = document.getElementById('apollo-teleport-root');
        const btn = document.getElementById('exec-btn');
        const res = document.getElementById('triage-res');
        const val = document.getElementById('symptom-input').value.toLowerCase();
        const name = document.getElementById('patient-name').value || 'Anonymous';
        
        if(!val) return;

        root.classList.add('processing');
        btn.disabled = true;
        btn.innerHTML = "CALCULATING RECOVERY...";

        setTimeout(() => {
            // RECOVERY LOGIC
            let recoveryDays = 0;
            let status = 'P3-STABLE';
            
            if (val.includes('shot') || val.includes('bullet')) { recoveryDays = 7; status = 'P1-CRITICAL'; }
            else if (val.includes('stab')) { recoveryDays = 5; status = 'P1-CRITICAL'; }
            else if (val.includes('heart') || val.includes('chest')) { recoveryDays = 10; status = 'P1-CRITICAL'; }
            else if (val.includes('head') || val.includes('breath')) { recoveryDays = 4; status = 'P1-CRITICAL'; }

            root.classList.remove('processing');
            btn.disabled = false;
            btn.innerHTML = "EXECUTE ANALYSIS";
            
            res.innerHTML = "STATUS: " + status + "<br>ESTIMATED RECOVERY: " + recoveryDays + " DAYS";
            res.style.display = 'block';
            res.style.color = (status === 'P1-CRITICAL') ? '#ef4444' : '#38bdf8';

            jQuery.ajax({
                url: '<?php echo admin_url('admin-ajax.php'); ?>',
                type: 'POST',
                data: { 
                    action: 'apollo_submit_triage', 
                    status: status, 
                    patient_name: name,
                    recovery_days: recoveryDays
                }
            });
        }, 1500);
    }
    </script>
    <?php return ob_get_clean();
}
add_shortcode('apollo_triage', 'apollo_triage_ui');