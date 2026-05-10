<?php
/**
 * Subscription manager class
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Subscription management
 */
class AAP_Subscription_Manager {
    
    /**
     * Plan definitions
     */
    const PLAN_SILVER = 'silver';
    const PLAN_GOLD = 'gold';
    const PLAN_PLATINUM = 'platinum';
    
    /**
     * Get plan details
     */
    public static function get_plan_details($plan_type) {
        // Default plans (fallback)
        $default_plans = array(
            self::PLAN_SILVER => array(
                'name' => 'Ask A Pro - Basic FAQ Silver Plan',
                'price' => 100.00,
                'features' => array('faq'),
                'description' => 'Basic plan with FAQ option to respond to users online'
            ),
            self::PLAN_GOLD => array(
                'name' => 'Ask A Pro + Automation Gold Plan',
                'price' => 200.00,
                'features' => array('faq', 'automation'),
                'description' => 'Upgraded plan with blog plugin built into profile to write blog posts automatically'
            ),
            self::PLAN_PLATINUM => array(
                'name' => 'Ask A Pro + Visibility + Automation Platinum Plan',
                'price' => 300.00,
                'features' => array('faq', 'automation', 'visibility'),
                'description' => 'Best plan with blog plugin and Local Visibility plugin built into profile'
            )
        );
        
        // Try to get from options (admin-managed)
        $stored_plan = get_option('aap_plan_' . $plan_type, null);
        
        if ($stored_plan && is_array($stored_plan)) {
            // Merge with defaults to ensure all fields exist
            $default = isset($default_plans[$plan_type]) ? $default_plans[$plan_type] : array();
            return wp_parse_args($stored_plan, $default);
        }
        
        // Fallback to defaults
        return isset($default_plans[$plan_type]) ? $default_plans[$plan_type] : null;
    }
    
    /**
     * Get all plans
     */
    public static function get_all_plans() {
        return array(
            self::PLAN_SILVER => self::get_plan_details(self::PLAN_SILVER),
            self::PLAN_GOLD => self::get_plan_details(self::PLAN_GOLD),
            self::PLAN_PLATINUM => self::get_plan_details(self::PLAN_PLATINUM)
        );
    }
    
    /**
     * Numeric tier rank for comparing plans (1 = Silver = lowest).
     *
     * @param string|null $plan_type silver|gold|platinum
     * @return int 0 if unknown / none
     */
    public static function get_plan_tier_rank($plan_type) {
        if ($plan_type === null || $plan_type === '') {
            return 0;
        }
        $plan_order = array(
            self::PLAN_SILVER => 1,
            self::PLAN_GOLD => 2,
            self::PLAN_PLATINUM => 3,
        );
        return isset($plan_order[$plan_type]) ? $plan_order[$plan_type] : 0;
    }
    
    /**
     * Whether moving from current plan to target is an upgrade (higher tier).
     */
    public static function is_upgrade_plan_target($current_plan_type, $target_plan_type) {
        $cur = self::get_plan_tier_rank($current_plan_type);
        $tgt = self::get_plan_tier_rank($target_plan_type);
        return $cur > 0 && $tgt > $cur;
    }
    
    /**
     * Whether target plan is a lower tier than current (downgrade).
     */
    public static function is_downgrade_plan_target($current_plan_type, $target_plan_type) {
        $cur = self::get_plan_tier_rank($current_plan_type);
        $tgt = self::get_plan_tier_rank($target_plan_type);
        return $cur > 0 && $tgt > 0 && $tgt < $cur;
    }
    
    /**
     * Create subscription
     *
     * @param int|null                       $stripe_subscription_id Stripe subscription id when known.
     * @param string|null                    $stripe_customer_id      Stripe customer id when known.
     * @param array<string, mixed>           $opts                    Optional: record_transaction (bool, default true).
     */
    public function create_subscription($subscriber_id, $plan_type, $stripe_subscription_id = null, $stripe_customer_id = null, $opts = array()) {
        global $wpdb;
        
        $opts = is_array($opts) ? $opts : array();
        $record_ledger = !isset($opts['record_transaction']) || $opts['record_transaction'] !== false;
        
        $plan = self::get_plan_details($plan_type);
        if (!$plan) {
            return false;
        }
        
        $table = $wpdb->prefix . 'ask_a_pro_subscriptions';
        
        // Check if subscription already exists by Stripe ID
        $existing = null;
        if (!empty($stripe_subscription_id)) {
            $existing = $wpdb->get_row($wpdb->prepare(
                "SELECT id, status FROM $table WHERE stripe_subscription_id = %s",
                $stripe_subscription_id
            ));
        }
        
        // If no match by Stripe ID, check for ACTIVE subscription for this subscriber
        // We only update active subscriptions, not cancelled ones
        if (!$existing) {
            $existing = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM $table 
                WHERE subscriber_id = %d 
                AND status = 'active' 
                AND (expires_at IS NULL OR expires_at > NOW())
                ORDER BY created_at DESC 
                LIMIT 1",
                $subscriber_id
            ));
        }
        
        // If exists and is ACTIVE, update it (upgrade/downgrade)
        // If cancelled, we create a new subscription to keep history
        if ($existing && $existing->status === 'active') {
            $old_plan_type = $existing->plan_type;
            $is_upgrade = ($old_plan_type !== $plan_type);
            
            $update_data = array(
                'plan_type' => $plan_type,
                'status' => 'active',
                'amount' => $plan['price'],
                'updated_at' => current_time('mysql')
            );
            $format = array('%s', '%s', '%f', '%s');
            
            if (!empty($stripe_subscription_id)) {
                $update_data['stripe_subscription_id'] = $stripe_subscription_id;
                $format[] = '%s';
            }
            
            if (!empty($stripe_customer_id)) {
                $update_data['stripe_customer_id'] = $stripe_customer_id;
                $format[] = '%s';
            }
            
            // Update expiration if not set or expired
            $expires_at = date('Y-m-d H:i:s', strtotime('+1 month'));
            $update_data['expires_at'] = $expires_at;
            $format[] = '%s';
            
            $wpdb->update(
                $table,
                $update_data,
                array('id' => $existing->id),
                $format,
                array('%d')
            );
            
            // Activate features based on plan
            $this->activate_plan_features($subscriber_id, $plan_type);
            
            // Record transaction for upgrade/downgrade
            if ($is_upgrade && $record_ledger) {
                $transaction_manager = new AAP_Transaction_Manager();
                $transaction_type = $this->is_plan_upgrade($old_plan_type, $plan_type) 
                    ? AAP_Transaction_Manager::TYPE_UPGRADE 
                    : AAP_Transaction_Manager::TYPE_DOWNGRADE;
                
                $transaction_manager->create_transaction(
                    $subscriber_id,
                    $transaction_type,
                    $plan['price'],
                    array(
                        'subscription_id' => $existing->id,
                        'plan_type' => $plan_type,
                        'description' => sprintf(
                            __('Plan %s: %s to %s', 'localnewsin-ask-a-pro'),
                            $transaction_type === AAP_Transaction_Manager::TYPE_UPGRADE ? __('Upgrade', 'localnewsin-ask-a-pro') : __('Downgrade', 'localnewsin-ask-a-pro'),
                            $this->get_plan_name($old_plan_type),
                            $plan['name']
                        )
                    )
                );
            }
            
            return $existing->id;
        }
        
        // Calculate expiration (1 month from now)
        $expires_at = date('Y-m-d H:i:s', strtotime('+1 month'));
        
        $result = $wpdb->insert(
            $table,
            array(
                'subscriber_id' => $subscriber_id,
                'plan_type' => $plan_type,
                'stripe_subscription_id' => $stripe_subscription_id,
                'stripe_customer_id' => $stripe_customer_id,
                'status' => 'active',
                'amount' => $plan['price'],
                'billing_cycle' => 'monthly',
                'started_at' => current_time('mysql'),
                'expires_at' => $expires_at
            ),
            array('%d', '%s', '%s', '%s', '%s', '%f', '%s', '%s', '%s')
        );
        
        if ($result) {
            $subscription_id = $wpdb->insert_id;
            
            // Activate features based on plan
            $this->activate_plan_features($subscriber_id, $plan_type);
            
            // Record transaction for new subscription (Checkout finalize skips this — ledger row added once Checkout succeeds).
            if ($record_ledger) {
                $transaction_manager = new AAP_Transaction_Manager();
                $transaction_manager->create_transaction(
                    $subscriber_id,
                    AAP_Transaction_Manager::TYPE_SUBSCRIPTION,
                    $plan['price'],
                    array(
                        'subscription_id' => $subscription_id,
                        'plan_type' => $plan_type,
                        'stripe_subscription_id' => $stripe_subscription_id,
                        'description' => sprintf(__('Initial subscription payment for %s plan', 'localnewsin-ask-a-pro'), $plan['name'])
                    )
                );
            }
            
            return $subscription_id;
        }
        
        return false;
    }
    
    /**
     * Check if plan is an upgrade
     * 
     * @param string $old_plan Old plan type
     * @param string $new_plan New plan type
     * @return bool True if upgrade, false if downgrade
     */
    private function is_plan_upgrade($old_plan, $new_plan) {
        return self::get_plan_tier_rank($new_plan) > self::get_plan_tier_rank($old_plan);
    }
    
    /**
     * Get plan name
     * 
     * @param string $plan_type Plan type
     * @return string Plan name
     */
    private function get_plan_name($plan_type) {
        $plan = self::get_plan_details($plan_type);
        return $plan ? $plan['name'] : ucfirst($plan_type);
    }
    
    /**
     * Activate plan features
     */
    private function activate_plan_features($subscriber_id, $plan_type) {
        $this->update_plan_features($subscriber_id, $plan_type);
    }
    
    /**
     * Update plan features (public method for admin use)
     */
    public function update_plan_features($subscriber_id, $plan_type) {
        $plan = self::get_plan_details($plan_type);
        
        if (!$plan) {
            return false;
        }
        
        // Get subscriber to find user_id
        global $wpdb;
        $subscribers_table = $wpdb->prefix . 'ask_a_pro_subscribers';
        $subscriber = $wpdb->get_row($wpdb->prepare(
            "SELECT user_id FROM $subscribers_table WHERE id = %d",
            $subscriber_id
        ));
        
        if (!$subscriber || !$subscriber->user_id) {
            return false;
        }
        
        $user_id = $subscriber->user_id;
        
        // Reset all features first
        delete_user_meta($user_id, 'aap_automation_enabled');
        delete_user_meta($user_id, 'aap_visibility_enabled');
        delete_user_meta($user_id, 'aap_faq_enabled');
        
        // Enable features based on plan
        if (in_array('automation', $plan['features'])) {
            update_user_meta($user_id, 'aap_automation_enabled', true);
        }
        
        if (in_array('visibility', $plan['features'])) {
            update_user_meta($user_id, 'aap_visibility_enabled', true);
        }
        
        // FAQ is available for all plans
        update_user_meta($user_id, 'aap_faq_enabled', true);
        
        return true;
    }
    
    /**
     * Get active subscription for subscriber
     * Returns subscriptions that are active OR cancelled but not yet expired
     */
    public function get_active_subscription($subscriber_id) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'ask_a_pro_subscriptions';
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table 
            WHERE subscriber_id = %d 
            AND (
                status IN ('active', 'past_due')
                OR (status = 'cancelled' AND expires_at > NOW())
            )
            AND (expires_at IS NULL OR expires_at > NOW())
            ORDER BY created_at DESC 
            LIMIT 1",
            $subscriber_id
        ));
    }
    
    /**
     * Check if subscription is still valid (not expired)
     * 
     * @param object|null $subscription Subscription object
     * @return bool True if subscription is valid, false otherwise
     */
    public function is_subscription_valid($subscription) {
        if (!$subscription) {
            return false;
        }
        
        // Check if subscription has expired
        if (!empty($subscription->expires_at)) {
            $expires_timestamp = strtotime($subscription->expires_at);
            if ($expires_timestamp && $expires_timestamp <= current_time('timestamp')) {
                return false;
            }
        }
        
        // Valid while actively paying, scheduled cancel (still in paid period), or Stripe retrying payment
        return in_array($subscription->status, array('active', 'cancelled', 'past_due'), true);
    }
    
    /**
     * Cancel subscription (local record).
     *
     * @param int         $subscription_id Local subscriptions table row ID.
     * @param string|null $expires_at       Optional access end (sync with Stripe current_period_end).
     */
    public function cancel_subscription($subscription_id, $expires_at = null) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'ask_a_pro_subscriptions';
        
        $row = array(
            'status' => 'cancelled',
            'cancelled_at' => current_time('mysql'),
            'updated_at' => current_time('mysql'),
        );
        $format = array('%s', '%s', '%s');
        
        if ($expires_at !== null && $expires_at !== '') {
            $row['expires_at'] = $expires_at;
            $format[] = '%s';
        }
        
        return $wpdb->update(
            $table,
            $row,
            array('id' => $subscription_id),
            $format,
            array('%d')
        );
    }
    
    /**
     * Update subscription from Stripe
     *
     * @param array    $data                       May include clear_cancelled_at => true to set cancelled_at to NULL (resume).
     * @param int|null $fallback_subscriber_id    When no row matches $stripe_subscription_id (e.g. new Checkout created a new Stripe sub),
     *                                            update the subscriber's active WP row and attach this Stripe subscription id.
     */
    public function update_subscription_from_stripe($stripe_subscription_id, $data, $fallback_subscriber_id = null) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'ask_a_pro_subscriptions';
        
        $update_data = array();
        $format = array();
        
        if (isset($data['status'])) {
            $update_data['status'] = $data['status'];
            $format[] = '%s';
        }
        
        if (array_key_exists('expires_at', $data) && $data['expires_at'] !== null && $data['expires_at'] !== '') {
            $update_data['expires_at'] = $data['expires_at'];
            $format[] = '%s';
        }
        
        if (!empty($data['clear_cancelled_at'])) {
            $update_data['cancelled_at'] = null;
            $format[] = '%s';
        }
        
        if (!empty($data['plan_type'])) {
            $update_data['plan_type'] = sanitize_text_field($data['plan_type']);
            $format[] = '%s';
        }
        
        if (array_key_exists('amount', $data) && $data['amount'] !== null && $data['amount'] !== '') {
            $update_data['amount'] = round(floatval($data['amount']), 2);
            $format[] = '%f';
        }
        
        if (empty($update_data)) {
            return false;
        }
        
        $update_data['updated_at'] = current_time('mysql');
        $format[] = '%s';
        
        $result = $wpdb->update(
            $table,
            $update_data,
            array('stripe_subscription_id' => $stripe_subscription_id),
            $format,
            array('%s')
        );
        
        if ($result !== false && (int) $result > 0) {
            return (int) $result;
        }
        
        if ($result === false) {
            return false;
        }
        
        // No row matched this Stripe subscription id — attach to subscriber's active subscription (new Checkout = new sub_ id).
        $fallback_subscriber_id = $fallback_subscriber_id !== null ? absint($fallback_subscriber_id) : 0;
        if ($fallback_subscriber_id <= 0) {
            return 0;
        }
        
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT id FROM $table WHERE subscriber_id = %d AND status = 'active' AND (expires_at IS NULL OR expires_at > NOW()) ORDER BY updated_at DESC, id DESC LIMIT 1",
            $fallback_subscriber_id
        ));
        
        if (!$row) {
            return 0;
        }
        
        $fallback_data = $update_data;
        $fallback_format = $format;
        $fallback_data['stripe_subscription_id'] = $stripe_subscription_id;
        $fallback_format[] = '%s';
        
        $result2 = $wpdb->update(
            $table,
            $fallback_data,
            array('id' => (int) $row->id),
            $fallback_format,
            array('%d')
        );
        
        if ($result2 === false) {
            return false;
        }
        
        return (int) $result2;
    }
    
    /**
     * Get or create subscriber for WordPress user
     * 
     * @param int $user_id WordPress user ID
     * @return object|false Subscriber object or false on failure
     */
    public static function get_or_create_subscriber_for_user($user_id) {
        global $wpdb;
        
        if (!$user_id) {
            return false;
        }
        
        $subscribers_table = $wpdb->prefix . 'ask_a_pro_subscribers';
        
        // First, try to get existing subscriber
        $subscriber = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $subscribers_table WHERE user_id = %d",
            $user_id
        ));
        
        if ($subscriber) {
            return $subscriber;
        }
        
        // If not found, try to find by email
        $user = get_userdata($user_id);
        if (!$user || empty($user->user_email)) {
            return false;
        }
        
        $subscriber = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $subscribers_table WHERE email = %s",
            $user->user_email
        ));
        
        if ($subscriber) {
            // Update the subscriber record to link it to this user_id
            $wpdb->update(
                $subscribers_table,
                array('user_id' => $user_id),
                array('id' => $subscriber->id),
                array('%d'),
                array('%d')
            );
            $subscriber->user_id = $user_id;
            return $subscriber;
        }
        
        // If still not found, check if user has an active subscription
        // This handles cases where subscription was created but subscriber record is missing
        // We'll check by looking for subscriptions linked to subscribers with matching email
        $subscriptions_table = $wpdb->prefix . 'ask_a_pro_subscriptions';
        $subscription = $wpdb->get_row($wpdb->prepare(
            "SELECT s.*, sub.id as sub_id, sub.user_id as sub_user_id 
            FROM $subscriptions_table s
            INNER JOIN $subscribers_table sub ON s.subscriber_id = sub.id
            WHERE sub.email = %s AND s.status = 'active' AND (s.expires_at IS NULL OR s.expires_at > NOW())
            ORDER BY s.created_at DESC LIMIT 1",
            $user->user_email
        ));
        
        if ($subscription && isset($subscription->sub_id)) {
            // Found subscription, get the subscriber
            $subscriber = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM $subscribers_table WHERE id = %d",
                $subscription->sub_id
            ));
            
            if ($subscriber) {
                // Update user_id if it's different or missing
                if (empty($subscriber->user_id) || $subscriber->user_id != $user_id) {
                    $wpdb->update(
                        $subscribers_table,
                        array('user_id' => $user_id),
                        array('id' => $subscriber->id),
                        array('%d'),
                        array('%d')
                    );
                    $subscriber->user_id = $user_id;
                }
                return $subscriber;
            }
        }
        
        // Last resort: create a new subscriber record
        $first_name = get_user_meta($user_id, 'first_name', true);
        $last_name = get_user_meta($user_id, 'last_name', true);
        $phone = get_user_meta($user_id, 'phone', true);
        
        $result = $wpdb->insert(
            $subscribers_table,
            array(
                'user_id' => $user_id,
                'email' => $user->user_email,
                'first_name' => $first_name ?: '',
                'last_name' => $last_name ?: '',
                'phone' => $phone ?: '',
                'status' => 'active'
            ),
            array('%d', '%s', '%s', '%s', '%s', '%s')
        );
        
        if ($result) {
            return $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM $subscribers_table WHERE id = %d",
                $wpdb->insert_id
            ));
        }
        
        return false;
    }
}
