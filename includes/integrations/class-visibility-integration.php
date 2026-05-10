<?php
/**
 * Visibility plugin integration class
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Integration with Local Visibility Engine plugin
 */
class AAP_Visibility_Integration {
    
    /**
     * Configure visibility for subscriber
     */
    public function configure_for_subscriber($subscriber_id) {
        // Get business info
        $business_handler = new AAP_Business_Info_Handler();
        $business_info = $business_handler->get_business_info($subscriber_id);
        
        if (!$business_info) {
            return false;
        }
        
        // Get keywords (up to 20)
        $keywords = $business_info->keywords;
        if (empty($keywords) || !is_array($keywords)) {
            return false;
        }
        
        // Limit to 20 keywords
        $keywords = array_slice($keywords, 0, 20);
        
        // Store subscriber-specific visibility settings
        // Use option with subscriber prefix
        $option_key = 'lve_subscriber_' . $subscriber_id . '_keywords';
        update_option($option_key, $keywords);
        
        // Store other business settings
        $settings = array(
            'business_name' => $business_info->business_name,
            'business_address' => $business_info->business_address,
            'business_city' => $business_info->business_city,
            'business_state' => $business_info->business_state,
            'website_url' => $business_info->website_url,
            'gmb_url' => $business_info->gmb_url,
            'latitude' => $business_info->latitude,
            'longitude' => $business_info->longitude
        );
        
        $settings_key = 'lve_subscriber_' . $subscriber_id . '_settings';
        update_option($settings_key, $settings);
        
        return true;
    }
    
    /**
     * Get subscriber keywords
     */
    public function get_subscriber_keywords($subscriber_id) {
        $option_key = 'lve_subscriber_' . $subscriber_id . '_keywords';
        return get_option($option_key, array());
    }
    
    /**
     * Trigger automation for subscriber
     */
    public function trigger_automation($subscriber_id) {
        // Check if Visibility plugin is active
        if (!class_exists('LVE_Session_Manager')) {
            return false;
        }
        
        // Configure visibility first
        if (!$this->configure_for_subscriber($subscriber_id)) {
            return false;
        }
        
        // Get subscriber settings
        $settings_key = 'lve_subscriber_' . $subscriber_id . '_settings';
        $settings = get_option($settings_key, array());
        
        if (empty($settings)) {
            return false;
        }
        
        // Temporarily set global LVE options for this subscriber
        $original_keywords = get_option('lve_search_keywords', array());
        $original_business = array(
            'name' => get_option('lve_business_name', ''),
            'address' => get_option('lve_business_address', ''),
            'city' => get_option('lve_business_city', ''),
            'state' => get_option('lve_business_state', '')
        );
        
        // Set subscriber-specific values
        $keywords = $this->get_subscriber_keywords($subscriber_id);
        update_option('lve_search_keywords', $keywords);
        update_option('lve_business_name', $settings['business_name'] ?? '');
        update_option('lve_business_address', $settings['business_address'] ?? '');
        update_option('lve_business_city', $settings['business_city'] ?? '');
        update_option('lve_business_state', $settings['business_state'] ?? '');
        
        // Trigger session
        $session_manager = new LVE_Session_Manager();
        $device_type = get_option('lve_device_type', 'pc');
        $session_id = 'aap_' . $subscriber_id . '_' . time();
        
        // Run session asynchronously
        wp_schedule_single_event(time(), 'lve_run_session_async', array($session_id, $device_type));
        spawn_cron();
        
        // Restore original settings after a delay
        wp_schedule_single_event(time() + 60, 'aap_restore_lve_settings', array(
            'keywords' => $original_keywords,
            'business' => $original_business
        ));
        
        return true;
    }
}
