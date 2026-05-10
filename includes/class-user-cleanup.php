<?php
/**
 * User cleanup handler
 * Handles cleanup of plugin data when WordPress users are deleted
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * User cleanup class
 */
class AAP_User_Cleanup {
    
    /**
     * Initialize hooks
     */
    public static function init() {
        // Hook into user deletion
        add_action('delete_user', array(__CLASS__, 'cleanup_user_data'), 10, 2);
        add_action('wpmu_delete_user', array(__CLASS__, 'cleanup_user_data_multisite'), 10, 1);
    }
    
    /**
     * Cleanup plugin data when user is deleted (multisite)
     *
     * @param int $user_id User ID being deleted
     */
    public static function cleanup_user_data_multisite($user_id) {
        self::cleanup_user_data($user_id, null);
    }
    
    /**
     * Cleanup plugin data when user is deleted
     *
     * @param int $user_id User ID being deleted
     * @param int|null $reassign Reassign user ID (if provided, data will be reassigned instead of deleted)
     */
    public static function cleanup_user_data($user_id, $reassign = null) {
        global $wpdb;
        
        // If reassigning, update user_id references instead of deleting
        if ($reassign && $reassign > 0) {
            self::reassign_user_data($user_id, $reassign);
            return;
        }
        
        // Check if auto-delete is enabled
        $auto_delete = get_option('aap_auto_delete_user_data', 0);
        if (!$auto_delete) {
            // Auto-delete is disabled, don't delete data
            return;
        }
        
        // Delete subscriber record and all associated data
        $subscribers_table = $wpdb->prefix . 'ask_a_pro_subscribers';
        $subscriptions_table = $wpdb->prefix . 'ask_a_pro_subscriptions';
        $faqs_table = $wpdb->prefix . 'ask_a_pro_faqs';
        $business_info_table = $wpdb->prefix . 'ask_a_pro_business_info';
        $reports_table = $wpdb->prefix . 'ask_a_pro_reports';
        $banners_table = $wpdb->prefix . 'ask_a_pro_banners';
        
        // Get subscriber ID first
        $subscriber = $wpdb->get_row($wpdb->prepare(
            "SELECT id FROM $subscribers_table WHERE user_id = %d",
            $user_id
        ));
        
        if ($subscriber) {
            $subscriber_id = $subscriber->id;
            
            // Delete all associated data
            $wpdb->delete($subscriptions_table, array('subscriber_id' => $subscriber_id), array('%d'));
            $wpdb->delete($faqs_table, array('subscriber_id' => $subscriber_id), array('%d'));
            $wpdb->delete($business_info_table, array('subscriber_id' => $subscriber_id), array('%d'));
            $wpdb->delete($reports_table, array('subscriber_id' => $subscriber_id), array('%d'));
            $wpdb->delete($banners_table, array('subscriber_id' => $subscriber_id), array('%d'));
            
            // Finally delete the subscriber record
            $wpdb->delete($subscribers_table, array('id' => $subscriber_id), array('%d'));
        } else {
            // Also check by email in case user_id wasn't set
            $user = get_userdata($user_id);
            if ($user && !empty($user->user_email)) {
                $subscriber = $wpdb->get_row($wpdb->prepare(
                    "SELECT id FROM $subscribers_table WHERE email = %s",
                    $user->user_email
                ));
                
                if ($subscriber) {
                    $subscriber_id = $subscriber->id;
                    
                    // Delete all associated data
                    $wpdb->delete($subscriptions_table, array('subscriber_id' => $subscriber_id), array('%d'));
                    $wpdb->delete($faqs_table, array('subscriber_id' => $subscriber_id), array('%d'));
                    $wpdb->delete($business_info_table, array('subscriber_id' => $subscriber_id), array('%d'));
                    $wpdb->delete($reports_table, array('subscriber_id' => $subscriber_id), array('%d'));
                    $wpdb->delete($banners_table, array('subscriber_id' => $subscriber_id), array('%d'));
                    
                    // Finally delete the subscriber record
                    $wpdb->delete($subscribers_table, array('id' => $subscriber_id), array('%d'));
                }
            }
        }
    }
    
    /**
     * Reassign user data to another user
     *
     * @param int $old_user_id Old user ID
     * @param int $new_user_id New user ID
     */
    private static function reassign_user_data($old_user_id, $new_user_id) {
        global $wpdb;
        
        $subscribers_table = $wpdb->prefix . 'ask_a_pro_subscribers';
        
        // Update subscriber user_id
        $wpdb->update(
            $subscribers_table,
            array('user_id' => $new_user_id),
            array('user_id' => $old_user_id),
            array('%d'),
            array('%d')
        );
        
        // Also check by email
        $old_user = get_userdata($old_user_id);
        if ($old_user && !empty($old_user->user_email)) {
            $subscriber = $wpdb->get_row($wpdb->prepare(
                "SELECT id FROM $subscribers_table WHERE email = %s AND (user_id IS NULL OR user_id = 0)",
                $old_user->user_email
            ));
            
            if ($subscriber) {
                $wpdb->update(
                    $subscribers_table,
                    array('user_id' => $new_user_id),
                    array('id' => $subscriber->id),
                    array('%d'),
                    array('%d')
                );
            }
        }
    }
    
    /**
     * Check if a user exists
     *
     * @param int $user_id User ID
     * @return bool True if user exists, false otherwise
     */
    public static function user_exists($user_id) {
        if (!$user_id || $user_id <= 0) {
            return false;
        }
        
        $user = get_userdata($user_id);
        return $user && $user->exists();
    }
    
    /**
     * Manually delete subscriber data by subscriber ID
     *
     * @param int $subscriber_id Subscriber ID
     * @return bool True on success, false on failure
     */
    public static function delete_subscriber_data($subscriber_id) {
        global $wpdb;
        
        if (!$subscriber_id || $subscriber_id <= 0) {
            return false;
        }
        
        $subscriptions_table = $wpdb->prefix . 'ask_a_pro_subscriptions';
        $faqs_table = $wpdb->prefix . 'ask_a_pro_faqs';
        $business_info_table = $wpdb->prefix . 'ask_a_pro_business_info';
        $reports_table = $wpdb->prefix . 'ask_a_pro_reports';
        $banners_table = $wpdb->prefix . 'ask_a_pro_banners';
        $subscribers_table = $wpdb->prefix . 'ask_a_pro_subscribers';
        
        // Delete all associated data
        $wpdb->delete($subscriptions_table, array('subscriber_id' => $subscriber_id), array('%d'));
        $wpdb->delete($faqs_table, array('subscriber_id' => $subscriber_id), array('%d'));
        $wpdb->delete($business_info_table, array('subscriber_id' => $subscriber_id), array('%d'));
        $wpdb->delete($reports_table, array('subscriber_id' => $subscriber_id), array('%d'));
        $wpdb->delete($banners_table, array('subscriber_id' => $subscriber_id), array('%d'));
        
        // Finally delete the subscriber record
        $result = $wpdb->delete($subscribers_table, array('id' => $subscriber_id), array('%d'));
        
        return $result !== false;
    }
}
