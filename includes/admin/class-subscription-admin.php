<?php
/**
 * Subscription admin class
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Subscription admin management
 */
class AAP_Subscription_Admin {
    
    /**
     * Constructor
     */
    public function __construct() {
        add_action('wp_ajax_aap_cancel_subscription', array($this, 'ajax_cancel_subscription'));
    }
    
    /**
     * AJAX: Cancel subscription
     */
    public function ajax_cancel_subscription() {
        check_ajax_referer('aap_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Unauthorized', 'localnewsin-ask-a-pro')));
        }
        
        $subscription_id = intval($_POST['subscription_id'] ?? 0);
        
        if (!$subscription_id) {
            wp_send_json_error(array('message' => __('Invalid subscription ID', 'localnewsin-ask-a-pro')));
        }
        
        $subscription_manager = new AAP_Subscription_Manager();
        $result = $subscription_manager->cancel_subscription($subscription_id);
        
        if ($result) {
            wp_send_json_success(array('message' => __('Subscription cancelled successfully', 'localnewsin-ask-a-pro')));
        } else {
            wp_send_json_error(array('message' => __('Failed to cancel subscription', 'localnewsin-ask-a-pro')));
        }
    }
}
