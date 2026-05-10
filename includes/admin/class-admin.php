<?php
/**
 * Admin class
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Main admin class
 */
class AAP_Admin {
    
    /**
     * Single instance
     */
    private static $instance = null;
    
    /**
     * Get instance
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Constructor
     */
    private function __construct() {
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));
        add_action('admin_notices', array($this, 'maybe_admin_notice_logging'));
        
        // AJAX handlers
        add_action('wp_ajax_aap_delete_subscriber_data', array($this, 'ajax_delete_subscriber_data'));
        add_action('wp_ajax_aap_update_subscriber_plan', array($this, 'ajax_update_subscriber_plan'));
        add_action('wp_ajax_aap_read_log_file', array($this, 'ajax_read_log_file'));
        add_action('wp_ajax_aap_delete_log_file', array($this, 'ajax_delete_log_file'));
        add_action('wp_ajax_aap_delete_all_log_files', array($this, 'ajax_delete_all_log_files'));
        
        // Initialize admin subclasses (only admin management features)
        new AAP_Dashboard();
        new AAP_Subscription_Admin();
        new AAP_Banner_Admin();
        // Note: FAQ_Admin, Reports_Admin, Business_Info_Admin removed - these are now in frontend dashboard
    }
    
    /**
     * Add admin menu
     */
    public function add_admin_menu() {
        add_menu_page(
            __('Ask A Pro', 'localnewsin-ask-a-pro'),
            __('Ask A Pro', 'localnewsin-ask-a-pro'),
            'manage_options',
            'ask-a-pro',
            array($this, 'render_dashboard'),
            'dashicons-groups',
            30
        );
        
        add_submenu_page(
            'ask-a-pro',
            __('Dashboard', 'localnewsin-ask-a-pro'),
            __('Dashboard', 'localnewsin-ask-a-pro'),
            'manage_options',
            'ask-a-pro',
            array($this, 'render_dashboard')
        );
        
        add_submenu_page(
            'ask-a-pro',
            __('Subscribers', 'localnewsin-ask-a-pro'),
            __('Subscribers', 'localnewsin-ask-a-pro'),
            'manage_options',
            'ask-a-pro-subscribers',
            array($this, 'render_subscribers')
        );
        
        add_submenu_page(
            'ask-a-pro',
            __('All Businesses', 'localnewsin-ask-a-pro'),
            __('All Businesses', 'localnewsin-ask-a-pro'),
            'manage_options',
            'ask-a-pro-businesses',
            array($this, 'render_businesses')
        );
        
        add_submenu_page(
            'ask-a-pro',
            __('All Reports', 'localnewsin-ask-a-pro'),
            __('All Reports', 'localnewsin-ask-a-pro'),
            'manage_options',
            'ask-a-pro-all-reports',
            array($this, 'render_all_reports')
        );
        
        add_submenu_page(
            'ask-a-pro',
            __('Banner Availability', 'localnewsin-ask-a-pro'),
            __('Banner Availability', 'localnewsin-ask-a-pro'),
            'manage_options',
            'ask-a-pro-banner-availability',
            array($this, 'render_banner_availability')
        );
        
        add_submenu_page(
            'ask-a-pro',
            __('Advertisement Places', 'localnewsin-ask-a-pro'),
            __('Advertisement Places', 'localnewsin-ask-a-pro'),
            'manage_options',
            'ask-a-pro-advertisement-places',
            array($this, 'render_advertisement_places')
        );
        
        add_submenu_page(
            'ask-a-pro',
            __('Banner Bookings', 'localnewsin-ask-a-pro'),
            __('Banner Bookings', 'localnewsin-ask-a-pro'),
            'manage_options',
            'ask-a-pro-banner-bookings',
            array($this, 'render_banner_bookings')
        );
        
        add_submenu_page(
            'ask-a-pro',
            __('Settings', 'localnewsin-ask-a-pro'),
            __('Settings', 'localnewsin-ask-a-pro'),
            'manage_options',
            'ask-a-pro-settings',
            array($this, 'render_settings')
        );
    }
    
    /**
     * Render dashboard
     */
    public function render_dashboard() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        include AAP_PLUGIN_DIR . 'admin/views/dashboard.php';
    }
    
    /**
     * Render subscribers
     */
    public function render_subscribers() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        include AAP_PLUGIN_DIR . 'admin/views/subscriber-list.php';
    }
    
    /**
     * Render all businesses (data fetching now lives in the view, mirroring subscriber-list.php).
     */
    public function render_businesses() {
        if (!current_user_can('manage_options')) {
            return;
        }
        include AAP_PLUGIN_DIR . 'admin/views/all-businesses.php';
    }
    
    /**
     * Render all reports
     */
    public function render_all_reports() {
        if (!current_user_can('manage_options')) {
            return;
        }
        // Data fetching now lives in the view (paginated + filterable).
        
        include AAP_PLUGIN_DIR . 'admin/views/all-reports.php';
    }
    
    /**
     * Render banner availability
     */
    public function render_banner_availability() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        include AAP_PLUGIN_DIR . 'admin/views/banner-availability.php';
    }
    
    /**
     * Render advertisement places
     */
    public function render_advertisement_places() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        include AAP_PLUGIN_DIR . 'admin/views/advertisement-places.php';
    }
    
    /**
     * Render banner bookings
     */
    public function render_banner_bookings() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        include AAP_PLUGIN_DIR . 'admin/views/banner-bookings.php';
    }
    
    /**
     * Render settings
     */
    public function render_settings() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        include AAP_PLUGIN_DIR . 'admin/views/settings-page.php';
    }
    
    /**
     * Enqueue admin scripts
     */
    public function enqueue_scripts($hook) {
        if (strpos($hook, 'ask-a-pro') === false) {
            return;
        }
        
        wp_enqueue_style('aap-admin-style', AAP_PLUGIN_URL . 'admin/css/admin.css', array(), AAP_VERSION);
        wp_enqueue_script('aap-admin-script', AAP_PLUGIN_URL . 'admin/js/admin.js', array('jquery'), AAP_VERSION, true);
        
        // Enqueue color picker for settings page
        if ($hook === 'ask-a-pro_page_ask-a-pro-settings') {
            wp_enqueue_style('wp-color-picker');
            wp_enqueue_script('wp-color-picker');
        }
        
        $admin_localize = array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('aap_admin_nonce'),
        );
        
        if ($hook === 'ask-a-pro_page_ask-a-pro-settings') {
            $admin_localize['logReadNonce'] = wp_create_nonce('aap_read_log');
            $admin_localize['logDeleteNonce'] = wp_create_nonce('aap_delete_log');
            $admin_localize['logDeleteAllNonce'] = wp_create_nonce('aap_delete_all_logs');
            $admin_localize['logStrings'] = array(
                'confirmDeleteFile' => __('Delete this log file?', 'localnewsin-ask-a-pro'),
                'confirmDeleteAll' => __('Delete all log files in the log folder? This cannot be undone.', 'localnewsin-ask-a-pro'),
                'couldNotLoad' => __('Could not load the log file.', 'localnewsin-ask-a-pro'),
                'couldNotDelete' => __('Could not delete the file.', 'localnewsin-ask-a-pro'),
                'couldNotDeleteAll' => __('Could not delete all log files.', 'localnewsin-ask-a-pro'),
                'viewLog' => __('View log', 'localnewsin-ask-a-pro'),
                'loading' => __('Loading…', 'localnewsin-ask-a-pro'),
            );
        }
        
        wp_localize_script('aap-admin-script', 'aapAdmin', $admin_localize);
    }
    
    /**
     * Warn when logging is enabled but the log directory is missing or not writable.
     */
    public function maybe_admin_notice_logging() {
        if (!current_user_can('manage_options')) {
            return;
        }
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || strpos((string) $screen->id, 'ask-a-pro') === false) {
            return;
        }
        if (!get_option('aap_enable_logging', 0)) {
            return;
        }
        $logger = AAP_Logger::get_instance();
        $status = $logger->get_status();
        if ($status['directory_exists'] && $status['directory_writable']) {
            return;
        }
        echo '<div class="notice notice-error"><p><strong>' . esc_html__('Ask A Pro logging:', 'localnewsin-ask-a-pro') . '</strong> ';
        if (!$status['directory_exists']) {
            echo esc_html(sprintf(__('Log directory does not exist (%s).', 'localnewsin-ask-a-pro'), $status['log_dir']));
        } elseif (!$status['directory_writable']) {
            echo esc_html(sprintf(__('Log directory is not writable (%s).', 'localnewsin-ask-a-pro'), $status['log_dir']));
        }
        echo '</p></div>';
    }
    
    /**
     * AJAX: read log file (Settings → Logging).
     */
    public function ajax_read_log_file() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'localnewsin-ask-a-pro')), 403);
        }
        check_ajax_referer('aap_read_log', 'nonce');
        $file = isset($_POST['file']) ? wp_basename(wp_unslash((string) $_POST['file'])) : '';
        if ($file === '') {
            wp_send_json_error(array('message' => __('No file specified.', 'localnewsin-ask-a-pro')), 400);
        }
        $logger = AAP_Logger::get_instance();
        $result = $logger->read_log_file_for_admin($file, 1048576);
        if (empty($result['ok'])) {
            $map = array(
                'invalid' => __('Invalid log file name.', 'localnewsin-ask-a-pro'),
                'notfound' => __('Log file not found.', 'localnewsin-ask-a-pro'),
                'read' => __('Could not read the log file.', 'localnewsin-ask-a-pro'),
            );
            $code = isset($result['error']) ? (string) $result['error'] : '';
            $msg = isset($map[$code]) ? $map[$code] : __('Could not read the log file.', 'localnewsin-ask-a-pro');
            wp_send_json_error(array('message' => $msg), 400);
        }
        $content = (string) $result['content'];
        if (!empty($result['truncated']) && (int) $result['file_size'] > 0) {
            $notice = sprintf(
                __("This log is large (total %1\$s). Showing only the last %2\$s.\n\n", 'localnewsin-ask-a-pro'),
                size_format((int) $result['file_size'], 1),
                size_format((int) $result['bytes_shown'], 1)
            );
            $content = $notice . $content;
        }
        wp_send_json_success(array(
            'file_name' => (string) $result['file_name'],
            'file_size' => (int) $result['file_size'],
            'content' => $content,
        ));
    }
    
    /**
     * AJAX: delete one log file.
     */
    public function ajax_delete_log_file() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'localnewsin-ask-a-pro')), 403);
        }
        check_ajax_referer('aap_delete_log', 'nonce');
        $file = isset($_POST['file']) ? wp_basename(wp_unslash((string) $_POST['file'])) : '';
        if ($file === '') {
            wp_send_json_error(array('message' => __('No file specified.', 'localnewsin-ask-a-pro')), 400);
        }
        $logger = AAP_Logger::get_instance();
        $result = $logger->delete_log_file_for_admin($file);
        if (empty($result['ok'])) {
            $map = array(
                'invalid' => __('Invalid file name.', 'localnewsin-ask-a-pro'),
                'notfound' => __('File not found.', 'localnewsin-ask-a-pro'),
                'perm' => __('Directory is not writable.', 'localnewsin-ask-a-pro'),
                'delete' => __('Could not delete the file.', 'localnewsin-ask-a-pro'),
            );
            $code = isset($result['error']) ? (string) $result['error'] : '';
            $msg = isset($map[$code]) ? $map[$code] : __('Could not delete the file.', 'localnewsin-ask-a-pro');
            wp_send_json_error(array('message' => $msg), 400);
        }
        wp_send_json_success(array('file_name' => (string) $result['file_name']));
    }
    
    /**
     * AJAX: delete all log files.
     */
    public function ajax_delete_all_log_files() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'localnewsin-ask-a-pro')), 403);
        }
        check_ajax_referer('aap_delete_all_logs', 'nonce');
        $logger = AAP_Logger::get_instance();
        $result = $logger->delete_all_log_files_for_admin();
        if (empty($result['ok'])) {
            $map = array(
                'nologdir' => __('Log directory is not available.', 'localnewsin-ask-a-pro'),
                'perm' => __('Log directory is not writable.', 'localnewsin-ask-a-pro'),
                'read' => __('Could not read the log directory.', 'localnewsin-ask-a-pro'),
            );
            $code = isset($result['error']) ? (string) $result['error'] : '';
            $msg = isset($map[$code]) ? $map[$code] : __('Could not delete log files.', 'localnewsin-ask-a-pro');
            wp_send_json_error(array('message' => $msg), 400);
        }
        wp_send_json_success(array(
            'deleted' => (int) $result['deleted'],
            'failed' => (int) $result['failed'],
        ));
    }
    
    /**
     * AJAX handler to delete subscriber data
     */
    public function ajax_delete_subscriber_data() {
        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('You do not have permission to perform this action.', 'localnewsin-ask-a-pro')));
        }
        
        // Verify nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'aap_admin_nonce')) {
            wp_send_json_error(array('message' => __('Security check failed.', 'localnewsin-ask-a-pro')));
        }
        
        // Get subscriber ID
        $subscriber_id = isset($_POST['subscriber_id']) ? intval($_POST['subscriber_id']) : 0;
        
        if (!$subscriber_id) {
            wp_send_json_error(array('message' => __('Invalid subscriber ID.', 'localnewsin-ask-a-pro')));
        }
        
        // Delete the data
        $result = AAP_User_Cleanup::delete_subscriber_data($subscriber_id);
        
        if ($result) {
            wp_send_json_success(array('message' => __('Subscriber data deleted successfully.', 'localnewsin-ask-a-pro')));
        } else {
            wp_send_json_error(array('message' => __('Failed to delete subscriber data.', 'localnewsin-ask-a-pro')));
        }
    }
    
    /**
     * AJAX handler to update a subscriber's plan from the Subscribers admin screen.
     *
     * Three modes (the admin chooses per row):
     *   • 'stripe_sync'   — actually call Stripe (proration upgrade for upgrades, cancel-at-period-end
     *                       when plan_type is empty). Refuses downgrades / same-tier changes (Stripe
     *                       doesn't have a single-call downgrade — admins should use the billing portal).
     *   • 'comp'          — DB-only override (grandfathered / comped customers). Stripe is left untouched
     *                       so any existing recurring charge keeps running. Plan features are refreshed.
     *   • 'cancel_stripe' — explicitly cancel an existing Stripe subscription at period end (does not
     *                       touch local plan/features beyond what the webhook will sync back).
     */
    public function ajax_update_subscriber_plan() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('You do not have permission to perform this action.', 'localnewsin-ask-a-pro')));
        }
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'aap_admin_nonce')) {
            wp_send_json_error(array('message' => __('Security check failed.', 'localnewsin-ask-a-pro')));
        }
        
        $subscriber_id = isset($_POST['subscriber_id']) ? intval($_POST['subscriber_id']) : 0;
        $plan_type     = isset($_POST['plan_type']) ? sanitize_text_field($_POST['plan_type']) : '';
        $mode_raw      = isset($_POST['mode']) ? sanitize_key((string) $_POST['mode']) : 'comp';
        $mode          = in_array($mode_raw, array('stripe_sync', 'comp', 'cancel_stripe'), true) ? $mode_raw : 'comp';
        
        if (!$subscriber_id) {
            wp_send_json_error(array('message' => __('Invalid subscriber ID.', 'localnewsin-ask-a-pro')));
        }
        
        $subscription_manager = new AAP_Subscription_Manager();
        $stripe_handler       = new AAP_Stripe_Handler();
        $subscription         = $subscription_manager->get_active_subscription($subscriber_id);
        
        // -----------------------------------------------------------------------------------
        // Mode: Cancel in Stripe (or empty plan + stripe_sync — same effect).
        // -----------------------------------------------------------------------------------
        if ($mode === 'cancel_stripe' || ($plan_type === '' && $mode === 'stripe_sync')) {
            if (!$subscription || empty($subscription->stripe_subscription_id)) {
                wp_send_json_error(array(
                    'message'    => __('No active Stripe subscription found to cancel. Use “Comp / no billing” to clear the local plan instead.', 'localnewsin-ask-a-pro'),
                    'error_code' => 'no_stripe_subscription',
                ));
            }
            $cancelled = $stripe_handler->cancel_subscription_at_period_end($subscription->stripe_subscription_id);
            if ($cancelled === false) {
                wp_send_json_error(array(
                    'message'    => __('Stripe could not schedule the cancellation. Try again or use the Stripe dashboard.', 'localnewsin-ask-a-pro'),
                    'error_code' => 'stripe_cancel_failed',
                ));
            }
            // Mirror the Stripe state back to our row so the UI reflects "scheduled to cancel".
            $stripe_handler->sync_wp_subscription_row_from_stripe(is_array($cancelled) ? $cancelled : (array) $cancelled);
            wp_send_json_success(array(
                'message'   => __('Subscription is scheduled to cancel at the end of the current billing period.', 'localnewsin-ask-a-pro'),
                'plan_type' => $plan_type,
            ));
        }
        
        // -----------------------------------------------------------------------------------
        // Mode: empty plan + comp → cancel locally (legacy admin "No Plan" behavior).
        // -----------------------------------------------------------------------------------
        if ($plan_type === '' && $mode === 'comp') {
            if (!$subscription) {
                wp_send_json_error(array('message' => __('No active subscription found to clear.', 'localnewsin-ask-a-pro')));
            }
            $ok = $subscription_manager->cancel_subscription($subscription->id);
            if (!$ok) {
                wp_send_json_error(array('message' => __('Failed to clear the subscription.', 'localnewsin-ask-a-pro')));
            }
            wp_send_json_success(array(
                'message'   => __('Local subscription cleared. Stripe was not contacted (use “Cancel in Stripe” to stop billing).', 'localnewsin-ask-a-pro'),
                'plan_type' => '',
            ));
        }
        
        // -----------------------------------------------------------------------------------
        // From here on we have a non-empty target plan_type.
        // -----------------------------------------------------------------------------------
        $plan = AAP_Subscription_Manager::get_plan_details($plan_type);
        if (!$plan) {
            wp_send_json_error(array('message' => __('Invalid plan selected.', 'localnewsin-ask-a-pro')));
        }
        
        // -----------------------------------------------------------------------------------
        // Mode: Sync to Stripe — call our proration upgrade (only valid for upgrades).
        // -----------------------------------------------------------------------------------
        if ($mode === 'stripe_sync') {
            if (!$subscription || empty($subscription->stripe_subscription_id)) {
                wp_send_json_error(array(
                    'message'    => __('This subscriber has no Stripe subscription, so we cannot sync to Stripe. Use “Comp / no billing” for a DB-only change.', 'localnewsin-ask-a-pro'),
                    'error_code' => 'no_stripe_subscription',
                ));
            }
            
            $current_plan_type = (string) $subscription->plan_type;
            $is_upgrade        = AAP_Subscription_Manager::is_upgrade_plan_target($current_plan_type, $plan_type);
            
            if (!$is_upgrade) {
                wp_send_json_error(array(
                    'message'    => __('Stripe sync only supports upgrades (silver → gold → platinum). For downgrades or same-tier changes, ask the customer to use the billing portal, or pick “Comp / no billing”.', 'localnewsin-ask-a-pro'),
                    'error_code' => 'stripe_sync_unsupported',
                ));
            }
            
            $upgrade = $stripe_handler->upgrade_subscription_with_proration(
                $subscription->stripe_subscription_id,
                $plan_type,
                array('subscriber_id' => (string) $subscriber_id, 'admin_override' => '1')
            );
            
            if (empty($upgrade['success'])) {
                wp_send_json_error(array(
                    'message'    => !empty($upgrade['message']) ? $upgrade['message'] : __('Stripe could not complete the upgrade.', 'localnewsin-ask-a-pro'),
                    'error_code' => !empty($upgrade['error_code']) ? $upgrade['error_code'] : 'stripe_upgrade_failed',
                ));
            }
            
            // Pull a fresh copy from Stripe so we record the new amount/expiry exactly as Stripe sees it.
            $fresh = $stripe_handler->retrieve_subscription($subscription->stripe_subscription_id);
            if ($fresh) {
                $stripe_handler->ensure_subscription_array_plan_metadata($fresh, $plan_type);
                $stripe_handler->sync_wp_subscription_row_from_stripe($fresh);
                $stripe_handler->record_proration_upgrade_transaction(
                    (int) $subscriber_id,
                    (int) $subscription->id,
                    $plan_type,
                    is_array($fresh) ? array_merge($fresh, array('invoice' => $upgrade['invoice'] ?? array())) : array()
                );
            }
            
            $charged_cents = isset($upgrade['invoice']['amount_paid']) ? (int) $upgrade['invoice']['amount_paid'] : 0;
            $msg = $charged_cents > 0
                ? sprintf(
                    /* translators: 1: target plan name 2: amount charged */
                    __('Upgraded to %1$s. Stripe charged %2$s to the saved card on file.', 'localnewsin-ask-a-pro'),
                    $plan['name'],
                    '$' . number_format($charged_cents / 100, 2)
                )
                : sprintf(
                    /* translators: %s: target plan name */
                    __('Upgraded to %s in Stripe (the prorated charge will appear on the next invoice).', 'localnewsin-ask-a-pro'),
                    $plan['name']
                );
            
            wp_send_json_success(array(
                'message'    => $msg,
                'plan_name'  => $plan['name'],
                'plan_price' => $plan['price'],
                'plan_type'  => $plan_type,
            ));
        }
        
        // -----------------------------------------------------------------------------------
        // Mode: Comp / DB-only override (grandfathered or manual). Does not touch Stripe.
        // -----------------------------------------------------------------------------------
        if ($subscription) {
            global $wpdb;
            $table      = $wpdb->prefix . 'ask_a_pro_subscriptions';
            $expires_at = date('Y-m-d H:i:s', strtotime('+1 month'));
            
            // $wpdb->update returns 0 when the new values match the old (no-op) — that is NOT a
            // failure. Treat strict `false` as failure only.
            $result = $wpdb->update(
                $table,
                array(
                    'plan_type'  => $plan_type,
                    'amount'     => $plan['price'],
                    'status'     => 'active',
                    'expires_at' => $expires_at,
                    'updated_at' => current_time('mysql'),
                ),
                array('id' => $subscription->id),
                array('%s', '%f', '%s', '%s', '%s'),
                array('%d')
            );
            
            if ($result === false) {
                wp_send_json_error(array('message' => __('Failed to update subscription plan.', 'localnewsin-ask-a-pro')));
            }
            
            $subscription_manager->update_plan_features($subscriber_id, $plan_type);
            
            wp_send_json_success(array(
                'message'    => sprintf(
                    /* translators: %s: plan name */
                    __('Plan set to %s (comp / no billing — Stripe was not contacted).', 'localnewsin-ask-a-pro'),
                    $plan['name']
                ),
                'plan_name'  => $plan['name'],
                'plan_price' => $plan['price'],
                'plan_type'  => $plan_type,
            ));
        }
        
        // No existing subscription row — create a comped one.
        $created = $subscription_manager->create_subscription($subscriber_id, $plan_type);
        if (!$created) {
            wp_send_json_error(array('message' => __('Failed to create subscription.', 'localnewsin-ask-a-pro')));
        }
        wp_send_json_success(array(
            'message'    => sprintf(
                /* translators: %s: plan name */
                __('Plan set to %s (comp / no billing — Stripe was not contacted).', 'localnewsin-ask-a-pro'),
                $plan['name']
            ),
            'plan_name'  => $plan['name'],
            'plan_price' => $plan['price'],
            'plan_type'  => $plan_type,
        ));
    }
}
