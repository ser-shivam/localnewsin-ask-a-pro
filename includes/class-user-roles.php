<?php
/**
 * User roles management
 * Handles custom role creation and capabilities
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * User roles class
 */
class AAP_User_Roles {
    
    /**
     * Role name (internal WordPress role identifier)
     */
    const ROLE_NAME = 'ask_a_pro_subscriber';
    
    /**
     * Role display name (shown in WordPress admin)
     */
    const ROLE_DISPLAY_NAME = 'Ask A Pro Subscriber';
    
    /**
     * Initialize
     */
    public static function init() {
        // Add role if it doesn't exist (for existing installations)
        add_action('init', array(__CLASS__, 'maybe_add_role'));
    }
    
    /**
     * Add custom role
     */
    public static function add_role() {
        // Get subscriber capabilities (similar to subscriber but with plugin-specific capabilities)
        $capabilities = self::get_role_capabilities();
        
        add_role(
            self::ROLE_NAME,
            self::ROLE_DISPLAY_NAME,
            $capabilities
        );
    }
    
    /**
     * Maybe add role if it doesn't exist
     */
    public static function maybe_add_role() {
        $role = get_role(self::ROLE_NAME);
        if (!$role) {
            self::add_role();
        } else {
            // Update existing role to ensure it has upload_files capability
            $role->add_cap('upload_files');
        }
    }
    
    /**
     * Get capabilities for the custom role
     *
     * @return array Capabilities
     */
    private static function get_role_capabilities() {
        // Base capabilities (similar to subscriber)
        $capabilities = array(
            'read' => true,
        );
        
        // Allow file uploads for profile pictures
        $capabilities['upload_files'] = true;
        
        // Plugin-specific capabilities
        $capabilities['aap_access_dashboard'] = true;
        $capabilities['aap_manage_faqs'] = true;
        $capabilities['aap_manage_business_info'] = true;
        $capabilities['aap_view_reports'] = true;
        
        return $capabilities;
    }
    
    /**
     * Remove custom role
     */
    public static function remove_role() {
        remove_role(self::ROLE_NAME);
    }
    
    /**
     * Get the role name to use for new subscribers
     * Can be customized via settings
     *
     * @return string Role name
     */
    public static function get_subscriber_role() {
        $custom_role = get_option('aap_subscriber_role', self::ROLE_NAME);
        
        // Validate that the role exists
        if (get_role($custom_role)) {
            return $custom_role;
        }
        
        // Fallback to default
        return self::ROLE_NAME;
    }
    
    /**
     * Assign role to user
     *
     * @param int $user_id User ID
     * @return bool True on success, false on failure
     */
    public static function assign_role($user_id) {
        $role = self::get_subscriber_role();
        $user = get_userdata($user_id);
        
        if (!$user) {
            return false;
        }
        
        // Remove existing roles and assign new one
        $user->set_role($role);
        
        return true;
    }
    
    /**
     * Check if user has plugin subscriber role
     *
     * @param int $user_id User ID
     * @return bool True if user has the role
     */
    public static function is_subscriber($user_id) {
        $user = get_userdata($user_id);
        
        if (!$user) {
            return false;
        }
        
        $role = self::get_subscriber_role();
        return in_array($role, $user->roles, true);
    }
    
    /**
     * Get all users with subscriber role
     *
     * @return array Array of WP_User objects
     */
    public static function get_subscribers() {
        $role = self::get_subscriber_role();
        return get_users(array('role' => $role));
    }
}
