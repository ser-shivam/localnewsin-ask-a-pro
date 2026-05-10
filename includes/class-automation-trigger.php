<?php
/**
 * Automation trigger class
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Automation initiation
 */
class AAP_Automation_Trigger {
    
    /**
     * Constructor
     */
    public function __construct() {
        add_action('aap_subscription_activated', array($this, 'on_subscription_activated'), 10, 2);
        add_action('aap_business_info_saved', array($this, 'on_business_info_saved'), 10, 1);
        add_action('aap_restore_lve_settings', array($this, 'restore_lve_settings'), 10, 1);
    }
    
    /**
     * Handle subscription activation
     */
    public function on_subscription_activated($subscriber_id, $plan_type) {
        $plan = AAP_Subscription_Manager::get_plan_details($plan_type);
        
        if (!$plan) {
            return;
        }
        
        // Configure automation if included in plan
        if (in_array('automation', $plan['features'])) {
            $automation_integration = new AAP_Automation_Integration();
            $automation_integration->configure_for_subscriber($subscriber_id);
        }
        
        // Configure visibility if included in plan
        if (in_array('visibility', $plan['features'])) {
            $visibility_integration = new AAP_Visibility_Integration();
            $visibility_integration->configure_for_subscriber($subscriber_id);
        }
    }
    
    /**
     * Handle business info saved
     */
    public function on_business_info_saved($subscriber_id) {
        // Get active subscription
        $subscription_manager = new AAP_Subscription_Manager();
        $subscription = $subscription_manager->get_active_subscription($subscriber_id);
        
        if (!$subscription) {
            return;
        }
        
        $plan = AAP_Subscription_Manager::get_plan_details($subscription->plan_type);
        
        // Trigger visibility automation if plan includes it
        if ($plan && in_array('visibility', $plan['features'])) {
            $visibility_integration = new AAP_Visibility_Integration();
            
            // Configure visibility settings
            $visibility_integration->configure_for_subscriber($subscriber_id);
            
            // Trigger automation
            $visibility_integration->trigger_automation($subscriber_id);
            
            // Pull reports from Local Dominator API
            $business_handler = new AAP_Business_Info_Handler();
            $business_info = $business_handler->get_business_info($subscriber_id);
            
            if ($business_info && !empty($business_info->keywords)) {
                $keywords = is_array($business_info->keywords) ? $business_info->keywords : json_decode($business_info->keywords, true);
                
                if ($keywords && count($keywords) > 0) {
                    // Limit to 20 keywords
                    $keywords = array_slice($keywords, 0, 20);
                    
                    $api = new AAP_Local_Dominator_API();
                    $api->pull_keyword_report($subscriber_id, $keywords);
                }
            }
        }
    }
    
    /**
     * Restore LVE settings
     */
    public function restore_lve_settings($data) {
        if (isset($data['keywords'])) {
            update_option('lve_search_keywords', $data['keywords']);
        }
        
        if (isset($data['business'])) {
            update_option('lve_business_name', $data['business']['name'] ?? '');
            update_option('lve_business_address', $data['business']['address'] ?? '');
            update_option('lve_business_city', $data['business']['city'] ?? '');
            update_option('lve_business_state', $data['business']['state'] ?? '');
        }
    }
}
