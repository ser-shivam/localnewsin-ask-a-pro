<?php
/**
 * Business info admin class
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Business information admin
 */
class AAP_Business_Info_Admin {
    
    /**
     * Constructor
     */
    public function __construct() {
        // Removed subscriber menu - Business Info is now in frontend dashboard
        // Admin can view all businesses through "All Businesses" menu
    }
    
    /**
     * Render business info page
     */
    public function render_business_info_page() {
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
        
        $business_handler = new AAP_Business_Info_Handler();
        $business_info = $business_handler->get_business_info($subscriber->id);
        
        include AAP_PLUGIN_DIR . 'admin/views/business-info.php';
    }
    
    /**
     * AJAX: Save business info
     */
    public function ajax_save_business_info() {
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
        
        $business_data = array(
            'business_name' => sanitize_text_field($_POST['business_name'] ?? ''),
            'business_address' => sanitize_textarea_field($_POST['business_address'] ?? ''),
            'business_city' => sanitize_text_field($_POST['business_city'] ?? ''),
            'business_state' => sanitize_text_field($_POST['business_state'] ?? ''),
            'business_zip' => sanitize_text_field($_POST['business_zip'] ?? ''),
            'business_phone' => sanitize_text_field($_POST['business_phone'] ?? ''),
            'website_url' => esc_url_raw($_POST['website_url'] ?? ''),
            'gmb_url' => esc_url_raw($_POST['gmb_url'] ?? ''),
            'keywords' => isset($_POST['keywords']) && is_array($_POST['keywords']) ? array_filter(array_map('sanitize_text_field', $_POST['keywords'])) : array()
        );
        
        // Limit to 20 keywords
        $business_data['keywords'] = array_slice($business_data['keywords'], 0, 20);
        
        $business_handler = new AAP_Business_Info_Handler();
        $result = $business_handler->save_business_info($subscriber->id, $business_data);
        
        if ($result) {
            // Trigger automation if applicable
            do_action('aap_business_info_saved', $subscriber->id);
            
            wp_send_json_success(array('message' => __('Business information saved successfully', 'localnewsin-ask-a-pro')));
        } else {
            wp_send_json_error(array('message' => __('Failed to save business information', 'localnewsin-ask-a-pro')));
        }
    }
}
