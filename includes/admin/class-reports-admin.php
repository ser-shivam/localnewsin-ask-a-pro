<?php
/**
 * Reports admin class
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Reports admin management
 */
class AAP_Reports_Admin {
    
    /**
     * Constructor
     */
    public function __construct() {
        // Removed subscriber menu - Reports are now in frontend dashboard
        // Admin can view all reports through "All Reports" menu
    }
    
    /**
     * Render reports page
     */
    public function render_reports_page() {
        $current_user_id = get_current_user_id();
        
        if (!$current_user_id) {
            echo '<div class="wrap"><p>' . __('You must be logged in to access this page.', 'localnewsin-ask-a-pro') . '</p></div>';
            return;
        }
        
        // Get or create subscriber record
        $subscriber = AAP_Subscription_Manager::get_or_create_subscriber_for_user($current_user_id);
        
        if (!$subscriber) {
            echo '<div class="wrap"><p>' . __('Unable to create subscriber record. Please contact support.', 'localnewsin-ask-a-pro') . '</p></div>';
            return;
        }
        
        // Check if reports are enabled (Platinum plan)
        $subscription_manager = new AAP_Subscription_Manager();
        $subscription = $subscription_manager->get_active_subscription($subscriber->id);
        
        if (!$subscription) {
            echo '<div class="wrap"><p>' . __('You do not have an active subscription.', 'localnewsin-ask-a-pro') . '</p></div>';
            return;
        }
        
        $plan = AAP_Subscription_Manager::get_plan_details($subscription->plan_type);
        
        if (!$plan || !in_array('visibility', $plan['features'])) {
            echo '<div class="wrap"><p>' . __('Reports are only available for Platinum plan subscribers.', 'localnewsin-ask-a-pro') . '</p></div>';
            return;
        }
        
        $api = new AAP_Local_Dominator_API();
        $reports = $api->get_cached_reports($subscriber->id);
        
        include AAP_PLUGIN_DIR . 'admin/views/reports-dashboard.php';
    }
    
    /**
     * AJAX: Refresh reports
     */
    public function ajax_refresh_reports() {
        check_ajax_referer('aap_admin_nonce', 'nonce');
        
        $current_user_id = get_current_user_id();
        
        if (!$current_user_id) {
            wp_send_json_error(array('message' => __('You must be logged in.', 'localnewsin-ask-a-pro')));
        }
        
        // Get or create subscriber record
        $subscriber = AAP_Subscription_Manager::get_or_create_subscriber_for_user($current_user_id);
        
        if (!$subscriber) {
            wp_send_json_error(array('message' => __('Unable to access subscriber record.', 'localnewsin-ask-a-pro')));
        }
        
        // Get business info and keywords
        $business_handler = new AAP_Business_Info_Handler();
        $business_info = $business_handler->get_business_info($subscriber->id);
        
        if (!$business_info || empty($business_info->keywords)) {
            wp_send_json_error(array('message' => __('Business information or keywords not found', 'localnewsin-ask-a-pro')));
        }
        
        $keywords = is_array($business_info->keywords) ? $business_info->keywords : json_decode($business_info->keywords, true);
        
        if (empty($keywords)) {
            wp_send_json_error(array('message' => __('No keywords found', 'localnewsin-ask-a-pro')));
        }
        
        // Limit to 20 keywords
        $keywords = array_slice($keywords, 0, 20);
        
        $api = new AAP_Local_Dominator_API();
        $result = $api->pull_keyword_report($subscriber->id, $keywords);
        
        if ($result) {
            wp_send_json_success(array('message' => __('Reports refreshed successfully', 'localnewsin-ask-a-pro')));
        } else {
            wp_send_json_error(array('message' => __('Failed to refresh reports', 'localnewsin-ask-a-pro')));
        }
    }
}
