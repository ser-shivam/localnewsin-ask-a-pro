<?php
/**
 * Signup handler class
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Frontend signup processing
 */
class AAP_Signup_Handler {
    
    /**
     * Rate limiting transient prefix
     */
    const RATE_LIMIT_PREFIX = 'aap_rate_limit_';
    
    /**
     * Maximum requests per minute for payment endpoints
     */
    const MAX_PAYMENT_REQUESTS_PER_MINUTE = 5;
    
    /**
     * Constructor
     */
    public function __construct() {
        add_action('wp_ajax_aap_process_signup', array($this, 'process_signup'));
        add_action('wp_ajax_nopriv_aap_process_signup', array($this, 'process_signup'));
        add_action('wp_ajax_aap_purchase_plan', array($this, 'purchase_plan'));
        add_action('wp_ajax_aap_preview_upgrade', array($this, 'preview_upgrade'));
        add_action('wp_ajax_aap_create_checkout', array($this, 'create_checkout'));
        add_action('wp_ajax_nopriv_aap_create_checkout', array($this, 'create_checkout'));
        add_action('wp_ajax_aap_process_banner_purchase', array($this, 'process_banner_purchase'));
        add_action('wp_ajax_nopriv_aap_process_banner_purchase', array($this, 'process_banner_purchase'));
        add_action('wp_ajax_aap_check_banner_availability', array($this, 'check_banner_availability'));
        add_action('wp_ajax_nopriv_aap_check_banner_availability', array($this, 'check_banner_availability'));
        add_action('wp_ajax_aap_get_advertisement_places', array($this, 'get_advertisement_places'));
        add_action('wp_ajax_nopriv_aap_get_advertisement_places', array($this, 'get_advertisement_places'));
        add_action('wp_ajax_aap_check_date_availability', array($this, 'check_date_availability'));
        add_action('wp_ajax_nopriv_aap_check_date_availability', array($this, 'check_date_availability'));
        add_action('wp_ajax_aap_get_booked_dates', array($this, 'get_booked_dates'));
        add_action('wp_ajax_nopriv_aap_get_booked_dates', array($this, 'get_booked_dates'));
        add_action('init', array($this, 'handle_stripe_return'));
    }
    
    /**
     * Check rate limiting for payment endpoints
     * 
     * @param string $action The action being rate limited
     * @param string $identifier User identifier (IP or user ID)
     * @return bool True if rate limited, false if allowed
     */
    private function is_rate_limited($action, $identifier = null) {
        if ($identifier === null) {
            $identifier = $this->get_client_ip();
        }
        
        $transient_key = self::RATE_LIMIT_PREFIX . md5($action . '_' . $identifier);
        $requests = get_transient($transient_key);
        
        if ($requests === false) {
            set_transient($transient_key, 1, 60); // 1 minute window
            return false;
        }
        
        if ($requests >= self::MAX_PAYMENT_REQUESTS_PER_MINUTE) {
            error_log('AAP Rate Limit: ' . $action . ' exceeded for ' . $identifier);
            return true;
        }
        
        set_transient($transient_key, $requests + 1, 60);
        return false;
    }
    
    /**
     * Get client IP address
     * 
     * @return string Client IP address
     */
    private function get_client_ip() {
        $ip_keys = array('HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR');
        
        foreach ($ip_keys as $key) {
            if (!empty($_SERVER[$key])) {
                $ip = sanitize_text_field($_SERVER[$key]);
                // Handle comma-separated list (X-Forwarded-For)
                if (strpos($ip, ',') !== false) {
                    $ip = trim(explode(',', $ip)[0]);
                }
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }
        
        return '0.0.0.0';
    }
    
    /**
     * Validate email format strictly
     * 
     * @param string $email Email to validate
     * @return bool True if valid, false otherwise
     */
    private function validate_email_strict($email) {
        $email = sanitize_email($email);
        
        if (empty($email)) {
            return false;
        }
        
        // Additional validation beyond WordPress sanitization
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        
        // Check for disposable email domains (basic list)
        $disposable_domains = array('mailinator.com', 'guerrillamail.com', 'tempmail.com', '10minutemail.com');
        $domain = strtolower(substr(strrchr($email, '@'), 1));
        
        if (in_array($domain, $disposable_domains)) {
            return false;
        }
        
        return true;
    }
    
    /**
     * Validate password strength
     * 
     * @param string $password Password to validate
     * @return array Array with 'valid' bool and 'message' string
     */
    private function validate_password_strength($password) {
        if (strlen($password) < 8) {
            return array(
                'valid' => false,
                'message' => __('Password must be at least 8 characters long.', 'localnewsin-ask-a-pro')
            );
        }
        
        // Check for at least one number
        if (!preg_match('/[0-9]/', $password)) {
            return array(
                'valid' => false,
                'message' => __('Password must contain at least one number.', 'localnewsin-ask-a-pro')
            );
        }
        
        // Check for at least one letter
        if (!preg_match('/[a-zA-Z]/', $password)) {
            return array(
                'valid' => false,
                'message' => __('Password must contain at least one letter.', 'localnewsin-ask-a-pro')
            );
        }
        
        return array('valid' => true, 'message' => '');
    }
    
    /**
     * Verify subscriber ownership
     * 
     * @param int $subscriber_id Subscriber ID to verify
     * @param int $user_id User ID to check against
     * @return bool True if user owns the subscriber record
     */
    private function verify_subscriber_ownership($subscriber_id, $user_id) {
        global $wpdb;
        $subscribers_table = $wpdb->prefix . 'ask_a_pro_subscribers';
        
        $subscriber = $wpdb->get_row($wpdb->prepare(
            "SELECT user_id FROM $subscribers_table WHERE id = %d",
            $subscriber_id
        ));
        
        return $subscriber && intval($subscriber->user_id) === intval($user_id);
    }
    
    /**
     * Process signup (registration without payment)
     */
    public function process_signup() {
        // Verify nonce first
        if (!check_ajax_referer('aap_signup_nonce', 'nonce', false)) {
            wp_send_json_error(array('message' => __('Security verification failed. Please refresh the page and try again.', 'localnewsin-ask-a-pro')));
        }
        
        // Rate limiting for signup
        if ($this->is_rate_limited('signup')) {
            wp_send_json_error(array('message' => __('Too many signup attempts. Please wait a minute and try again.', 'localnewsin-ask-a-pro')));
        }
        
        $email = sanitize_email($_POST['email'] ?? '');
        $first_name = sanitize_text_field($_POST['first_name'] ?? '');
        $last_name = sanitize_text_field($_POST['last_name'] ?? '');
        $phone = sanitize_text_field($_POST['phone'] ?? '');
        $password = $_POST['password'] ?? '';
        $password_confirm = $_POST['password_confirm'] ?? '';
        
        // Strict email validation
        if (!$this->validate_email_strict($email)) {
            wp_send_json_error(array('message' => __('Please enter a valid email address.', 'localnewsin-ask-a-pro')));
        }
        
        // Check if user already exists
        $user = get_user_by('email', $email);
        
        if ($user) {
            wp_send_json_error(array('message' => __('An account with this email already exists. Please log in instead.', 'localnewsin-ask-a-pro')));
        }
        
        // Validate password
        if (empty($password)) {
            wp_send_json_error(array('message' => __('Password is required.', 'localnewsin-ask-a-pro')));
        }
        
        // Strong password validation
        $password_validation = $this->validate_password_strength($password);
        if (!$password_validation['valid']) {
            wp_send_json_error(array('message' => $password_validation['message']));
        }
        
        if ($password !== $password_confirm) {
            wp_send_json_error(array('message' => __('Passwords do not match.', 'localnewsin-ask-a-pro')));
        }
        
        // Sanitize name fields - remove any HTML/script tags
        $first_name = wp_strip_all_tags($first_name);
        $last_name = wp_strip_all_tags($last_name);
        $phone = preg_replace('/[^0-9+\-\s()]/', '', $phone); // Only allow phone characters
        
        // Create WordPress user
        $username = $this->generate_username($email);
        $user_id = wp_create_user($username, $password, $email);
        
        if (is_wp_error($user_id)) {
            wp_send_json_error(array('message' => $user_id->get_error_message()));
        }
        
        // Assign custom role
        AAP_User_Roles::assign_role($user_id);
        
        // Update user meta
        if (!empty($first_name)) {
            update_user_meta($user_id, 'first_name', $first_name);
        }
        if (!empty($last_name)) {
            update_user_meta($user_id, 'last_name', $last_name);
        }
        if (!empty($phone)) {
            update_user_meta($user_id, 'phone', $phone);
        }
        
        // Update display name
        $display_name = trim($first_name . ' ' . $last_name);
        if (empty($display_name)) {
            $display_name = $username;
        }
        wp_update_user(array(
            'ID' => $user_id,
            'display_name' => $display_name
        ));
        
        // Create subscriber record
        global $wpdb;
        $subscribers_table = $wpdb->prefix . 'ask_a_pro_subscribers';
        
        $wpdb->insert(
            $subscribers_table,
            array(
                'user_id' => $user_id,
                'email' => $email,
                'first_name' => $first_name,
                'last_name' => $last_name,
                'phone' => $phone,
                'status' => 'active'
            ),
            array('%d', '%s', '%s', '%s', '%s', '%s')
        );
        
        // Auto-login the user
        wp_set_current_user($user_id);
        wp_set_auth_cookie($user_id, true);
        
        // Get dashboard URL
        $dashboard_page_id = get_option('aap_dashboard_page_id', 0);
        if ($dashboard_page_id > 0) {
            $dashboard_url = get_permalink($dashboard_page_id);
        } else {
            // Fallback: Try to find a page with the dashboard shortcode
            $pages = get_pages(array('post_status' => 'publish'));
            $dashboard_url = home_url();
            foreach ($pages as $page) {
                if (has_shortcode($page->post_content, 'ask_a_pro_dashboard')) {
                    $dashboard_url = get_permalink($page->ID);
                    break;
                }
            }
        }
        
        wp_send_json_success(array(
            'message' => __('Account created successfully! Redirecting to your dashboard...', 'localnewsin-ask-a-pro'),
            'dashboard_url' => $dashboard_url
        ));
    }
    
    /**
     * Quote the prorated charge for an upgrade.
     *
     * The dashboard calls this BEFORE actually upgrading so the user sees the exact dollar
     * amount in the confirm dialog. Stripe runs the same `always_invoice` proration math we use
     * during the real upgrade, so the previewed amount and the eventual charged amount agree.
     *
     * Returns: { amount_due_cents, amount_due_display, currency, plan_name, plan_price }.
     */
    public function preview_upgrade() {
        if (!is_user_logged_in()) {
            wp_send_json_error(array(
                'message'    => __('You must be logged in.', 'localnewsin-ask-a-pro'),
                'error_code' => 'not_logged_in',
            ));
        }
        
        if (!check_ajax_referer('aap_signup_nonce', 'nonce', false)) {
            wp_send_json_error(array(
                'message'    => __('Security verification failed. Please refresh the page and try again.', 'localnewsin-ask-a-pro'),
                'error_code' => 'nonce_failed',
            ));
        }
        
        $user_id   = get_current_user_id();
        $plan_type = sanitize_text_field($_POST['plan_type'] ?? '');
        
        if (!in_array($plan_type, array('silver', 'gold', 'platinum'), true)) {
            wp_send_json_error(array(
                'message'    => __('Invalid plan selected.', 'localnewsin-ask-a-pro'),
                'error_code' => 'invalid_plan',
            ));
        }
        
        $subscriber = AAP_Subscription_Manager::get_or_create_subscriber_for_user($user_id);
        if (!$subscriber || (int) $subscriber->user_id !== $user_id) {
            wp_send_json_error(array(
                'message'    => __('Account verification failed.', 'localnewsin-ask-a-pro'),
                'error_code' => 'subscriber_lookup_failed',
            ));
        }
        
        $subscription_manager = new AAP_Subscription_Manager();
        $existing_sub         = $subscription_manager->get_active_subscription($subscriber->id);
        
        if (!$existing_sub
            || !$subscription_manager->is_subscription_valid($existing_sub)
            || empty($existing_sub->stripe_subscription_id)
        ) {
            wp_send_json_error(array(
                'message'    => __('No active subscription found to upgrade.', 'localnewsin-ask-a-pro'),
                'error_code' => 'no_active_subscription',
            ));
        }
        
        $stripe_handler = new AAP_Stripe_Handler();
        
        // Effective current plan (mirrors purchase_plan() so we never preview a non-upgrade).
        $effective_current_plan = '';
        $stripe_remote = $stripe_handler->retrieve_subscription($existing_sub->stripe_subscription_id);
        if ($stripe_remote) {
            $effective_current_plan = $stripe_handler->get_subscription_plan_type_for_wp($stripe_remote);
        }
        if ($effective_current_plan === '' && !empty($existing_sub->plan_type)) {
            $pt = sanitize_text_field((string) $existing_sub->plan_type);
            if (in_array($pt, array('silver', 'gold', 'platinum'), true)) {
                $effective_current_plan = $pt;
            }
        }
        
        if (!AAP_Subscription_Manager::is_upgrade_plan_target($effective_current_plan, $plan_type)) {
            wp_send_json_error(array(
                'message'    => __('This plan is not an upgrade from your current plan.', 'localnewsin-ask-a-pro'),
                'error_code' => 'not_an_upgrade',
            ));
        }
        
        $preview = $stripe_handler->preview_upgrade_proration(
            $existing_sub->stripe_subscription_id,
            $plan_type
        );
        
        if (empty($preview['success'])) {
            wp_send_json_error(array(
                'message'    => !empty($preview['message']) ? $preview['message'] : __('Could not calculate the prorated amount.', 'localnewsin-ask-a-pro'),
                'error_code' => !empty($preview['error_code']) ? $preview['error_code'] : 'preview_failed',
            ));
        }
        
        $amount_due_cents = (int) $preview['amount_due_cents'];
        $currency         = !empty($preview['currency']) ? (string) $preview['currency'] : 'USD';
        $symbol           = $currency === 'USD' ? '$' : '';
        $amount_display   = $symbol . number_format(max(0, $amount_due_cents) / 100, 2) . ($currency === 'USD' ? '' : ' ' . $currency);
        
        wp_send_json_success(array(
            'amount_due_cents'   => $amount_due_cents,
            'amount_due_display' => $amount_display,
            'currency'           => $currency,
            'plan_name'          => (string) $preview['plan_name'],
            'plan_price'         => (float) $preview['plan_price'],
            'plan_price_display' => '$' . number_format((float) $preview['plan_price'], 2),
            'previous_plan'      => $effective_current_plan,
        ));
    }
    
    /**
     * Purchase plan (for logged-in users)
     */
    public function purchase_plan() {
        // Check if user is logged in
        if (!is_user_logged_in()) {
            wp_send_json_error(array('message' => __('You must be logged in to purchase a plan.', 'localnewsin-ask-a-pro')));
        }
        
        // Verify nonce
        if (!check_ajax_referer('aap_signup_nonce', 'nonce', false)) {
            wp_send_json_error(array('message' => __('Security verification failed. Please refresh the page and try again.', 'localnewsin-ask-a-pro')));
        }
        
        $user_id = get_current_user_id();
        
        // Rate limiting for payment requests
        if ($this->is_rate_limited('purchase_plan', 'user_' . $user_id)) {
            wp_send_json_error(array('message' => __('Too many purchase attempts. Please wait a minute and try again.', 'localnewsin-ask-a-pro')));
        }
        
        $plan_type = sanitize_text_field($_POST['plan_type'] ?? '');
        
        // Validate plan type against allowed values
        $allowed_plans = array('silver', 'gold', 'platinum');
        if (empty($plan_type) || !in_array($plan_type, $allowed_plans, true)) {
            wp_send_json_error(array('message' => __('Invalid plan selected.', 'localnewsin-ask-a-pro')));
        }
        
        // Validate plan exists
        $plan = AAP_Subscription_Manager::get_plan_details($plan_type);
        if (!$plan) {
            wp_send_json_error(array('message' => __('Invalid plan selected.', 'localnewsin-ask-a-pro')));
        }
        
        // Validate plan price is positive
        if (!isset($plan['price']) || $plan['price'] <= 0) {
            error_log('AAP Security: Invalid plan price for ' . $plan_type);
            wp_send_json_error(array('message' => __('Invalid plan configuration. Please contact support.', 'localnewsin-ask-a-pro')));
        }
        
        // Get current user and subscriber
        $subscriber = AAP_Subscription_Manager::get_or_create_subscriber_for_user($user_id);
        
        if (!$subscriber) {
            wp_send_json_error(array('message' => __('Unable to access your account. Please contact support.', 'localnewsin-ask-a-pro')));
        }
        
        // Verify subscriber belongs to current user
        if (intval($subscriber->user_id) !== $user_id) {
            error_log('AAP Security: Subscriber ownership mismatch. User: ' . $user_id . ', Subscriber user_id: ' . $subscriber->user_id);
            wp_send_json_error(array('message' => __('Account verification failed. Please contact support.', 'localnewsin-ask-a-pro')));
        }
        
        // Create Stripe checkout session (reuse Stripe Customer when one exists — upgrades / restart checkout)
        $stripe_handler = new AAP_Stripe_Handler();
        $subscription_manager = new AAP_Subscription_Manager();
        $existing_sub = $subscription_manager->get_active_subscription($subscriber->id);
        $stripe_customer_id = ($existing_sub && !empty($existing_sub->stripe_customer_id))
            ? $existing_sub->stripe_customer_id
            : null;
        
        $success_url = add_query_arg(array(
            'aap_success' => '1',
            'plan' => $plan_type,
            'subscriber' => $subscriber->id
        ), home_url());
        
        $cancel_url = add_query_arg(array(
            'aap_cancel' => '1'
        ), home_url());
        
        // Check if Stripe is configured
        $stripe_secret_key = get_option('aap_stripe_secret_key', '');
        if (empty($stripe_secret_key)) {
            wp_send_json_error(array(
                'message' => __('Stripe is not configured. Please contact the site administrator.', 'localnewsin-ask-a-pro'),
                'error_code' => 'stripe_not_configured'
            ));
        }
        
        // Effective tier from Stripe (metadata or recurring price) so WP plan_type drift cannot skip proration.
        $stripe_remote = false;
        $effective_current_plan = '';
        if ($existing_sub && !empty($existing_sub->stripe_subscription_id)) {
            $stripe_remote = $stripe_handler->retrieve_subscription($existing_sub->stripe_subscription_id);
            if ($stripe_remote) {
                $effective_current_plan = $stripe_handler->get_subscription_plan_type_for_wp($stripe_remote);
            }
        }
        if ($effective_current_plan === '' && $existing_sub && !empty($existing_sub->plan_type)) {
            $pt = sanitize_text_field((string) $existing_sub->plan_type);
            if (in_array($pt, array('silver', 'gold', 'platinum'), true)) {
                $effective_current_plan = $pt;
            }
        }
        
        // Existing Stripe subscription + higher tier → upgrade in-place with proration (fair billing).
        if ($existing_sub
            && $subscription_manager->is_subscription_valid($existing_sub)
            && !empty($existing_sub->stripe_subscription_id)
            && AAP_Subscription_Manager::is_upgrade_plan_target($effective_current_plan, $plan_type)
        ) {
            $upgrade_result = $stripe_handler->upgrade_subscription_with_proration(
                $existing_sub->stripe_subscription_id,
                $plan_type,
                array(
                    'subscriber_id' => (string) $subscriber->id,
                    'user_id' => (string) $user_id,
                )
            );
            
            if (!empty($upgrade_result['success'])) {
                $fresh_stripe_sub = $stripe_handler->retrieve_subscription($existing_sub->stripe_subscription_id);
                if ($fresh_stripe_sub) {
                    $stripe_handler->ensure_subscription_array_plan_metadata($fresh_stripe_sub, $plan_type);
                    $stripe_handler->sync_wp_subscription_row_from_stripe($fresh_stripe_sub);
                }
                
                // Prefer the freshly-fetched subscription's latest_invoice; fall back to the
                // expanded invoice the upgrade call returned. Either way, ledger insert is gated
                // by record_proration_upgrade_transaction's `paid` + recency checks.
                $invoice_for_record = !empty($upgrade_result['invoice']) && is_array($upgrade_result['invoice'])
                    ? $upgrade_result['invoice']
                    : array();
                
                $payload_for_txn = array();
                if (is_array($fresh_stripe_sub)) {
                    $payload_for_txn = $fresh_stripe_sub;
                } elseif (!empty($upgrade_result['subscription']) && is_array($upgrade_result['subscription'])) {
                    $payload_for_txn = $upgrade_result['subscription'];
                }
                if (!empty($invoice_for_record)) {
                    $payload_for_txn['invoice'] = $invoice_for_record;
                }
                if (!empty($payload_for_txn)) {
                    $stripe_handler->record_proration_upgrade_transaction(
                        (int) $subscriber->id,
                        (int) $existing_sub->id,
                        $plan_type,
                        $payload_for_txn
                    );
                }
                
                $charged_message = $this->build_proration_upgrade_success_message($invoice_for_record);
                
                AAP_Logger::maybe_log(
                    'signup',
                    'purchase_plan: proration upgrade completed',
                    array(
                        'subscriber_id'           => (int) $subscriber->id,
                        'user_id'                 => $user_id,
                        'plan_type'               => $plan_type,
                        'effective_previous_plan' => $effective_current_plan,
                        'stripe_subscription_id'  => $existing_sub->stripe_subscription_id,
                        'invoice_id'              => isset($invoice_for_record['id']) ? (string) $invoice_for_record['id'] : '',
                        'amount_paid_cents'       => isset($invoice_for_record['amount_paid']) ? (int) $invoice_for_record['amount_paid'] : 0,
                    )
                );
                
                wp_send_json_success(array(
                    'upgraded'           => true,
                    'message'            => $charged_message,
                    'invoice_url'        => isset($invoice_for_record['hosted_invoice_url']) ? esc_url_raw((string) $invoice_for_record['hosted_invoice_url']) : '',
                    'amount_charged'     => isset($invoice_for_record['amount_paid']) ? round(((int) $invoice_for_record['amount_paid']) / 100, 2) : null,
                ));
                return;
            }
            
            $fail_msg = !empty($upgrade_result['message'])
                ? $upgrade_result['message']
                : __('Could not complete prorated upgrade. Try again or contact support.', 'localnewsin-ask-a-pro');
            
            AAP_Logger::maybe_log(
                'signup',
                'purchase_plan: proration upgrade failed',
                array(
                    'subscriber_id'           => (int) $subscriber->id,
                    'user_id'                 => $user_id,
                    'plan_type'               => $plan_type,
                    'effective_previous_plan' => $effective_current_plan,
                    'stripe_subscription_id'  => $existing_sub->stripe_subscription_id,
                    'error_message'           => $fail_msg,
                    'stripe_error_code'       => isset($upgrade_result['error_code']) ? (string) $upgrade_result['error_code'] : '',
                )
            );
            
            wp_send_json_error(array(
                'message'                => $fail_msg,
                'error_code'             => 'upgrade_proration_failed',
                'stripe_error_code'      => isset($upgrade_result['error_code']) ? (string) $upgrade_result['error_code'] : '',
                'show_billing_portal_cta' => true,
            ));
            return;
        }
        
        // Same plan + valid Stripe sub → resume auto-renew in-place when scheduled (no Checkout; Netflix-style).
        $tier_for_resume = $effective_current_plan !== ''
            ? $effective_current_plan
            : (isset($existing_sub->plan_type) ? sanitize_text_field((string) $existing_sub->plan_type) : '');
        if ($existing_sub
            && $subscription_manager->is_subscription_valid($existing_sub)
            && !empty($existing_sub->stripe_subscription_id)
            && $tier_for_resume !== ''
            && $tier_for_resume === $plan_type
            && in_array($tier_for_resume, array('silver', 'gold', 'platinum'), true)
        ) {
            $resolution = $stripe_handler->resolve_subscription_resume_or_restart($existing_sub->stripe_subscription_id);
            
            if ($resolution['outcome'] === 'resumed' && !empty($resolution['subscription']) && is_array($resolution['subscription'])) {
                AAP_Logger::maybe_log(
                    'signup',
                    'purchase_plan: auto-renew resumed via Stripe (no Checkout)',
                    array(
                        'subscriber_id' => (int) $subscriber->id,
                        'user_id' => $user_id,
                        'plan_type' => $plan_type,
                        'stripe_subscription_id' => $existing_sub->stripe_subscription_id,
                    )
                );
                wp_send_json_success(array(
                    'resumed' => true,
                    'message' => $stripe_handler->get_resume_restored_message($resolution['subscription']),
                ));
                return;
            }
            
            if ($resolution['outcome'] === 'already_renewing' && !empty($resolution['subscription']) && is_array($resolution['subscription'])) {
                AAP_Logger::maybe_log(
                    'signup',
                    'purchase_plan: subscription already renewing (no Checkout)',
                    array(
                        'subscriber_id' => (int) $subscriber->id,
                        'user_id' => $user_id,
                        'plan_type' => $plan_type,
                        'stripe_subscription_id' => $existing_sub->stripe_subscription_id,
                    )
                );
                wp_send_json_success(array(
                    'already_active' => true,
                    'message' => $stripe_handler->get_already_renewing_message($resolution['subscription']),
                ));
                return;
            }
            
            if ($resolution['outcome'] === 'retrieve_failed') {
                wp_send_json_error(array(
                    'message' => __('We could not reach Stripe to verify your subscription. Retry shortly, confirm your Stripe keys (test vs live), or use Billing & Invoices → Open billing portal.', 'localnewsin-ask-a-pro'),
                    'error_code' => 'stripe_retrieve_failed',
                ));
                return;
            }
            
            if ($resolution['outcome'] === 'resume_failed') {
                wp_send_json_error(array(
                    'message' => __('Stripe could not turn auto-renew back on. Try Open billing portal or contact support.', 'localnewsin-ask-a-pro'),
                    'error_code' => 'resume_api_failed',
                ));
                return;
            }
            // needs_new_subscription → continue to Checkout below.
        }
        
        // Checkout opens a new subscription at full recurring price; higher tiers must use proration above (effective tier from Stripe + WP fallback).
        $checkout_session = $stripe_handler->create_checkout_session(
            $plan_type,
            $success_url,
            $cancel_url,
            array(
                'subscriber_id' => $subscriber->id,
                'user_id' => $user_id,
                'plan_type' => $plan_type
            ),
            $stripe_customer_id
        );
        
        if (!$checkout_session) {
            AAP_Logger::maybe_log(
                'checkout',
                'purchase_plan: create_checkout_session returned false',
                array(
                    'subscriber_id' => (int) $subscriber->id,
                    'user_id' => $user_id,
                    'plan_type' => $plan_type,
                )
            );
            wp_send_json_error(array(
                'message' => __('Failed to create checkout session. Please check your Stripe configuration or try again later.', 'localnewsin-ask-a-pro'),
                'error_code' => 'checkout_creation_failed'
            ));
        }
        
        list($session_id, $client_secret, $session_url) = $this->extract_checkout_session_fields($checkout_session);
        
        if (empty($client_secret) && empty($session_url)) {
            error_log('AAP Stripe Error: Checkout session created but neither client_secret nor URL is present. Session ID: ' . $session_id);
            AAP_Logger::maybe_log(
                'checkout',
                'purchase_plan: checkout session missing client_secret and hosted URL',
                array(
                    'subscriber_id' => (int) $subscriber->id,
                    'user_id' => $user_id,
                    'plan_type' => $plan_type,
                    'checkout_session_id' => $session_id,
                )
            );
            wp_send_json_error(array(
                'message' => __('Checkout could not be initialized. Please try again or contact support.', 'localnewsin-ask-a-pro'),
                'error_code' => 'missing_checkout_payload'
            ));
        }
        
        $mode = !empty($client_secret) ? 'embedded' : 'hosted';
        
        AAP_Logger::maybe_log(
            'checkout',
            'purchase_plan: Stripe Checkout session created',
            array(
                'subscriber_id' => (int) $subscriber->id,
                'user_id' => $user_id,
                'plan_type' => $plan_type,
                'checkout_session_id' => $session_id,
                'ui_mode' => $mode,
                'stripe_customer_reused' => !empty($stripe_customer_id),
            )
        );
        
        wp_send_json_success(array(
            'session_id'    => $session_id,
            'client_secret' => $client_secret,
            'checkout_url'  => $session_url,
            'mode'          => $mode,
        ));
    }
    
    /**
     * Pull session id / client_secret / hosted url from a Stripe Checkout Session in either form
     * (SDK object or REST array). Empty values are returned as empty strings.
     *
     * @param mixed $session
     * @return array [session_id, client_secret, session_url]
     */
    private function extract_checkout_session_fields($session) {
        if (is_object($session)) {
            return array(
                isset($session->id) ? (string) $session->id : '',
                isset($session->client_secret) ? (string) $session->client_secret : '',
                isset($session->url) ? (string) $session->url : '',
            );
        }
        if (is_array($session)) {
            return array(
                isset($session['id']) ? (string) $session['id'] : '',
                isset($session['client_secret']) ? (string) $session['client_secret'] : '',
                isset($session['url']) ? (string) $session['url'] : '',
            );
        }
        return array('', '', '');
    }
    
    /**
     * Create checkout session
     */
    public function create_checkout() {
        check_ajax_referer('aap_signup_nonce', 'nonce');
        
        $plan_type = sanitize_text_field($_POST['plan_type'] ?? '');
        
        if (empty($plan_type)) {
            wp_send_json_error(array('message' => __('Plan is required.', 'localnewsin-ask-a-pro')));
        }
        
        $plan = AAP_Subscription_Manager::get_plan_details($plan_type);
        if (!$plan) {
            wp_send_json_error(array('message' => __('Invalid plan selected.', 'localnewsin-ask-a-pro')));
        }
        
        $stripe_handler = new AAP_Stripe_Handler();
        
        $success_url = add_query_arg(array(
            'aap_success' => '1',
            'plan' => $plan_type
        ), home_url());
        
        $cancel_url = add_query_arg(array(
            'aap_cancel' => '1'
        ), home_url());
        
        $checkout_session = $stripe_handler->create_checkout_session(
            $plan_type,
            $success_url,
            $cancel_url
        );
        
        if (!$checkout_session) {
            wp_send_json_error(array('message' => __('Failed to create checkout session.', 'localnewsin-ask-a-pro')));
        }
        
        list($session_id, $client_secret, $session_url) = $this->extract_checkout_session_fields($checkout_session);
        
        wp_send_json_success(array(
            'session_id'    => $session_id,
            'client_secret' => $client_secret,
            'checkout_url'  => $session_url,
            'mode'          => !empty($client_secret) ? 'embedded' : 'hosted',
        ));
    }
    
    /**
     * Stripe return URL handler — fired on every `init` request, no-ops unless a Stripe success flag is present.
     *
     * Two flows:
     *   • aap_banner_success=1     — banner one-time payment.
     *   • aap_success=1            — subscription Checkout return.
     *
     * Subscription finalization (subscription row + ledger row) is delegated to
     * {@see AAP_Stripe_Handler::finalize_subscription_from_checkout_session()}, the same
     * code the webhook uses, so we never end up with duplicate transactions.
     */
    public function handle_stripe_return() {
        if (isset($_GET['aap_banner_success']) && $_GET['aap_banner_success'] == '1') {
            $this->handle_banner_success_return();
            return;
        }
        
        if (isset($_GET['aap_success']) && $_GET['aap_success'] == '1') {
            $this->handle_subscription_success_return();
        }
    }
    
    /**
     * Subscription Checkout return URL handler.
     *
     * Responsibilities:
     *   1. Hand off to AAP_Stripe_Handler::finalize_subscription_from_checkout_session() (single source of truth).
     *   2. Auto-login the subscriber.
     *   3. Render the success modal that redirects to the dashboard.
     */
    private function handle_subscription_success_return() {
        $plan_type     = sanitize_text_field($_GET['plan'] ?? '');
        $subscriber_id = intval($_GET['subscriber'] ?? 0);
        if ($subscriber_id <= 0 || $plan_type === '') {
            return;
        }
        
        global $wpdb;
        $subscribers_table = $wpdb->prefix . 'ask_a_pro_subscribers';
        $subscriber        = $wpdb->get_row($wpdb->prepare(
            "SELECT user_id FROM $subscribers_table WHERE id = %d",
            $subscriber_id
        ));
        if (!$subscriber || empty($subscriber->user_id)) {
            return;
        }
        
        $stripe_cs = isset($_GET['aap_cs']) ? sanitize_text_field(wp_unslash($_GET['aap_cs'])) : '';
        if ($stripe_cs !== '' && strpos($stripe_cs, 'cs_') === 0) {
            (new AAP_Stripe_Handler())->finalize_subscription_from_checkout_session($stripe_cs, $subscriber_id);
        } else {
            AAP_Logger::maybe_log(
                'checkout',
                $stripe_cs === ''
                    ? 'Subscription return URL missing aap_cs — sync skipped (configure success URL with {CHECKOUT_SESSION_ID} or rely on webhooks)'
                    : 'Subscription return URL has invalid aap_cs parameter',
                array(
                    'subscriber_id' => $subscriber_id,
                    'plan_type'     => $plan_type,
                )
            );
        }
        
        if (!is_user_logged_in()) {
            wp_set_current_user((int) $subscriber->user_id);
            wp_set_auth_cookie((int) $subscriber->user_id, true);
        }
        
        $message = sprintf(
            /* translators: %s: plan name */
            __('Your %s subscription has been activated.', 'localnewsin-ask-a-pro'),
            ucfirst($plan_type)
        );
        $this->render_payment_success_modal(__('Payment Successful!', 'localnewsin-ask-a-pro'), $message);
    }
    
    /**
     * Banner Checkout return URL handler.
     *
     * The webhook is the primary creator of banner rows. Here we only:
     *   • Reconcile if the webhook is delayed/missing — using the pending-banner transient as the
     *     authoritative metadata snapshot, falling back to retrieving the Stripe Checkout Session.
     *   • Auto-login.
     *   • Render the success modal.
     */
    private function handle_banner_success_return() {
        $banner_type   = sanitize_text_field($_GET['banner_type'] ?? '');
        $subscriber_id = intval($_GET['subscriber'] ?? 0);
        $session_id    = sanitize_text_field($_GET['session_id'] ?? '');
        
        if ($subscriber_id <= 0 || $banner_type === '') {
            return;
        }
        
        global $wpdb;
        $subscribers_table = $wpdb->prefix . 'ask_a_pro_subscribers';
        $subscriber        = $wpdb->get_row($wpdb->prepare(
            "SELECT user_id FROM $subscribers_table WHERE id = %d",
            $subscriber_id
        ));
        if (!$subscriber || empty($subscriber->user_id)) {
            return;
        }
        
        $banner_message = $this->reconcile_banner_purchase($subscriber_id, $banner_type, $session_id);
        
        if (!is_user_logged_in()) {
            wp_set_current_user((int) $subscriber->user_id);
            wp_set_auth_cookie((int) $subscriber->user_id, true);
        }
        
        $this->render_payment_success_modal(__('Payment Successful!', 'localnewsin-ask-a-pro'), $banner_message);
    }
    
    /**
     * Reconcile a banner purchase if the webhook hasn't fired yet.
     *
     * Strategy (most→least preferred source of truth):
     *   1. Pending-banner transient set when Checkout was initiated (richest local snapshot).
     *   2. Stripe Checkout Session retrieved by id.
     *   3. Existing recent banner row created by the webhook in the last 5 minutes.
     *
     * @return string Human-readable message for the success modal.
     */
    private function reconcile_banner_purchase($subscriber_id, $banner_type, $session_id) {
        global $wpdb;
        $banners_table = $wpdb->prefix . 'ask_a_pro_banners';
        
        $pending_key  = 'aap_pending_banner_' . $subscriber_id;
        $pending_data = get_transient($pending_key);
        
        if (is_array($pending_data) && !empty($pending_data['banner_type'])) {
            $banner_id = $this->create_banner_from_array($subscriber_id, $pending_data);
            delete_transient($pending_key);
            if ($banner_id) {
                return __('Your banner advertisement has been purchased successfully!', 'localnewsin-ask-a-pro');
            }
        }
        
        if ($session_id !== '' && strpos($session_id, 'cs_') === 0) {
            $stripe_handler = new AAP_Stripe_Handler();
            $session        = $stripe_handler->retrieve_checkout_session($session_id);
            if (is_array($session)) {
                $banner_id = $this->create_or_link_banner_from_session($subscriber_id, $banner_type, $session);
                if ($banner_id) {
                    return __('Your banner advertisement has been purchased successfully!', 'localnewsin-ask-a-pro');
                }
            }
        }
        
        $recent_banner = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $banners_table
             WHERE subscriber_id = %d AND created_at >= DATE_SUB(NOW(), INTERVAL 5 MINUTE)
             ORDER BY created_at DESC LIMIT 1",
            $subscriber_id
        ));
        if ($recent_banner) {
            $this->ensure_banner_transaction_recorded($subscriber_id, $recent_banner);
            return __('Your banner advertisement has been purchased successfully!', 'localnewsin-ask-a-pro');
        }
        
        return __('Your banner advertisement has been purchased and will be active shortly.', 'localnewsin-ask-a-pro');
    }
    
    /**
     * Create a banner row + ledger entry from the pending-banner transient snapshot.
     *
     * @return int|false Banner row id or false.
     */
    private function create_banner_from_array($subscriber_id, array $data) {
        $banner_manager = new AAP_Banner_Manager();
        $banner_admin   = new AAP_Banner_Admin();
        
        $banner_id = $banner_manager->create_banner(
            $subscriber_id,
            isset($data['banner_type']) ? $data['banner_type'] : '',
            isset($data['banner_position']) ? $data['banner_position'] : null,
            $data
        );
        if (!$banner_id) {
            return false;
        }
        
        $place_id   = isset($data['place_id']) ? (int) $data['place_id'] : 0;
        $place      = $banner_admin->get_place($place_id);
        $place_name = $place ? $place->name : __('Banner Advertisement', 'localnewsin-ask-a-pro');
        
        (new AAP_Transaction_Manager())->create_transaction(
            $subscriber_id,
            AAP_Transaction_Manager::TYPE_BANNER,
            (float) ($data['amount'] ?? 0),
            array(
                'banner_id'   => $banner_id,
                'description' => sprintf(
                    /* translators: 1: place name 2: city */
                    __('Banner advertisement: %1$s (%2$s)', 'localnewsin-ask-a-pro'),
                    $place_name,
                    isset($data['city']) ? (string) $data['city'] : ''
                ),
            )
        );
        
        return $banner_id;
    }
    
    /**
     * If the webhook already created a banner for this payment intent, just ensure the ledger row
     * exists. Otherwise create the banner row from the Stripe Checkout Session payload.
     *
     * @return int|false Banner row id (created or existing), or false on failure.
     */
    private function create_or_link_banner_from_session($subscriber_id, $fallback_banner_type, array $session) {
        global $wpdb;
        $banners_table = $wpdb->prefix . 'ask_a_pro_banners';
        
        $metadata          = isset($session['metadata']) && is_array($session['metadata']) ? $session['metadata'] : array();
        $payment_intent_id = isset($session['payment_intent']) ? $session['payment_intent'] : null;
        if (is_array($payment_intent_id) && isset($payment_intent_id['id'])) {
            $payment_intent_id = (string) $payment_intent_id['id'];
        }
        $amount = isset($session['amount_total']) ? round(((int) $session['amount_total']) / 100, 2) : 0.0;
        
        if ($payment_intent_id) {
            $existing = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM $banners_table WHERE subscriber_id = %d AND payment_intent_id = %s ORDER BY created_at DESC LIMIT 1",
                $subscriber_id,
                $payment_intent_id
            ));
            if ($existing) {
                $this->ensure_banner_transaction_recorded($subscriber_id, $existing);
                return (int) $existing->id;
            }
        }
        
        $place_id        = isset($metadata['place_id']) ? (int) $metadata['place_id'] : 0;
        $banner_type     = isset($metadata['banner_type']) ? sanitize_text_field((string) $metadata['banner_type']) : $fallback_banner_type;
        $banner_position = isset($metadata['banner_position']) ? sanitize_text_field((string) $metadata['banner_position']) : null;
        
        $banner_data = array(
            'image_url'          => isset($metadata['image_url']) ? esc_url_raw((string) $metadata['image_url']) : '',
            'link_url'           => isset($metadata['link_url']) ? esc_url_raw((string) $metadata['link_url']) : '',
            'title'              => isset($metadata['title']) ? sanitize_text_field((string) $metadata['title']) : '',
            'amount'             => $amount,
            'city'               => isset($metadata['city']) ? sanitize_text_field((string) $metadata['city']) : '',
            'booking_start_date' => isset($metadata['booking_start_date']) ? sanitize_text_field((string) $metadata['booking_start_date']) : '',
            'booking_end_date'   => isset($metadata['booking_end_date']) ? sanitize_text_field((string) $metadata['booking_end_date']) : '',
            'payment_intent_id'  => $payment_intent_id,
        );
        if ($place_id > 0) {
            $banner_data['place_id'] = $place_id;
        }
        
        $banner_id = (new AAP_Banner_Manager())->create_banner($subscriber_id, $banner_type, $banner_position, $banner_data);
        if (!$banner_id) {
            return false;
        }
        
        $banner_admin = new AAP_Banner_Admin();
        $place        = $banner_admin->get_place($place_id);
        $place_name   = $place ? $place->name : __('Banner Advertisement', 'localnewsin-ask-a-pro');
        
        (new AAP_Transaction_Manager())->create_transaction(
            $subscriber_id,
            AAP_Transaction_Manager::TYPE_BANNER,
            $amount,
            array(
                'banner_id'                => $banner_id,
                'stripe_payment_intent_id' => $payment_intent_id,
                'description'              => sprintf(
                    /* translators: 1: place name 2: city */
                    __('Banner advertisement: %1$s (%2$s)', 'localnewsin-ask-a-pro'),
                    $place_name,
                    $banner_data['city']
                ),
            )
        );
        
        return $banner_id;
    }
    
    /**
     * Insert a missing banner ledger row when the webhook created the banner but not (yet) the ledger.
     */
    private function ensure_banner_transaction_recorded($subscriber_id, $banner_row) {
        global $wpdb;
        $transactions_table = $wpdb->prefix . 'ask_a_pro_transactions';
        
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM $transactions_table
             WHERE subscriber_id = %d AND banner_id = %d AND transaction_type = 'banner'
             ORDER BY created_at DESC LIMIT 1",
            $subscriber_id,
            (int) $banner_row->id
        ));
        if ($existing) {
            return;
        }
        
        $banner_admin = new AAP_Banner_Admin();
        $place        = $banner_admin->get_place(isset($banner_row->place_id) ? (int) $banner_row->place_id : 0);
        $place_name   = $place ? $place->name : __('Banner Advertisement', 'localnewsin-ask-a-pro');
        
        (new AAP_Transaction_Manager())->create_transaction(
            $subscriber_id,
            AAP_Transaction_Manager::TYPE_BANNER,
            (float) ($banner_row->amount ?? 0),
            array(
                'banner_id'                => (int) $banner_row->id,
                'stripe_payment_intent_id' => $banner_row->payment_intent_id ?? null,
                'description'              => sprintf(
                    /* translators: 1: place name 2: city */
                    __('Banner advertisement: %1$s (%2$s)', 'localnewsin-ask-a-pro'),
                    $place_name,
                    isset($banner_row->city) ? (string) $banner_row->city : ''
                ),
            )
        );
    }
    
    /**
     * Build the success message shown after a prorated upgrade — uses the actual amount Stripe
     * pulled from the saved card so the user sees the real charge, not a vague disclaimer.
     *
     * @param array $invoice Stripe Invoice array (may be empty when we couldn't expand it).
     */
    private function build_proration_upgrade_success_message(array $invoice) {
        $amount_paid_cents = isset($invoice['amount_paid']) ? (int) $invoice['amount_paid'] : 0;
        $currency          = isset($invoice['currency']) ? strtoupper((string) $invoice['currency']) : 'USD';
        
        if ($amount_paid_cents > 0) {
            $amount_display = number_format($amount_paid_cents / 100, 2);
            $symbol         = $currency === 'USD' ? '$' : '';
            $charged        = $symbol . $amount_display . ($currency === 'USD' ? '' : ' ' . $currency);
            
            return sprintf(
                /* translators: %s: dollar amount Stripe charged today */
                __('Upgrade complete. Stripe charged %s to your card on file — the prorated difference for the rest of this billing period (unused time on your previous plan was credited).', 'localnewsin-ask-a-pro'),
                $charged
            );
        }
        
        return __('Upgrade complete. Stripe charged your card on file for the prorated difference for the rest of this billing period (unused time on your previous plan was credited). Check your Stripe receipt for the exact amount.', 'localnewsin-ask-a-pro');
    }
    
    /**
     * Render the post-payment success modal that redirects to the dashboard.
     *
     * @param string $title   Bold heading.
     * @param string $message Body copy below the heading.
     */
    private function render_payment_success_modal($title, $message) {
        $dashboard_url = $this->get_dashboard_url();
        add_action('wp_footer', function () use ($title, $message, $dashboard_url) {
            ?>
            <div id="aap-success-message" style="position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,0.8);z-index:99999;display:flex;align-items:center;justify-content:center;">
                <div style="background:white;padding:40px;border-radius:10px;max-width:500px;text-align:center;">
                    <div style="color:#4CAF50;font-size:48px;margin-bottom:20px;">&#x2713;</div>
                    <h2 style="margin:0 0 10px 0;"><?php echo esc_html($title); ?></h2>
                    <p style="margin:0 0 20px 0;"><?php echo esc_html($message); ?></p>
                    <p style="margin:0 0 20px 0;color:#666;"><?php esc_html_e('Redirecting to your dashboard...', 'localnewsin-ask-a-pro'); ?></p>
                    <a href="<?php echo esc_url($dashboard_url); ?>" class="button button-primary" style="text-decoration:none;"><?php esc_html_e('Go to Dashboard', 'localnewsin-ask-a-pro'); ?></a>
                </div>
            </div>
            <script>
                setTimeout(function() { window.location.href = '<?php echo esc_js($dashboard_url); ?>'; }, 3000);
            </script>
            <?php
        });
    }
    
    /**
     * Resolve the URL of the dashboard page (admin-configured first, shortcode-scan fallback).
     *
     * @return string
     */
    private function get_dashboard_url() {
        $dashboard_page_id = (int) get_option('aap_dashboard_page_id', 0);
        if ($dashboard_page_id > 0) {
            $url = get_permalink($dashboard_page_id);
            if ($url) {
                return $url;
            }
        }
        
        foreach (get_pages(array('post_status' => 'publish')) as $page) {
            if (has_shortcode($page->post_content, 'ask_a_pro_dashboard')) {
                return get_permalink($page->ID);
            }
        }
        
        return add_query_arg('dashboard', '1', home_url());
    }
    
    /**
     * Process banner purchase (updated to use place_id)
     */
    public function process_banner_purchase() {
        // Verify nonce
        if (!check_ajax_referer('aap_signup_nonce', 'nonce', false)) {
            wp_send_json_error(array('message' => __('Security verification failed. Please refresh the page and try again.', 'localnewsin-ask-a-pro')));
        }
        
        // Rate limiting for banner purchases
        if ($this->is_rate_limited('banner_purchase')) {
            wp_send_json_error(array('message' => __('Too many purchase attempts. Please wait a minute and try again.', 'localnewsin-ask-a-pro')));
        }
        
        $email = sanitize_email($_POST['email'] ?? '');
        $first_name = wp_strip_all_tags(sanitize_text_field($_POST['first_name'] ?? ''));
        $last_name = wp_strip_all_tags(sanitize_text_field($_POST['last_name'] ?? ''));
        $phone = preg_replace('/[^0-9+\-\s()]/', '', sanitize_text_field($_POST['phone'] ?? ''));
        $place_id = absint($_POST['place_id'] ?? 0);
        $city = wp_strip_all_tags(sanitize_text_field($_POST['city'] ?? ''));
        $booking_start_date = sanitize_text_field($_POST['booking_start_date'] ?? '');
        $booking_end_date = sanitize_text_field($_POST['booking_end_date'] ?? '');
        $image_url = esc_url_raw($_POST['image_url'] ?? '');
        $link_url = esc_url_raw($_POST['link_url'] ?? '');
        $title = wp_strip_all_tags(sanitize_text_field($_POST['title'] ?? ''));
        
        // If user is logged in and name fields are empty, try to get from user profile
        if (is_user_logged_in() && (empty($first_name) || empty($last_name))) {
            $current_user = wp_get_current_user();
            if (empty($first_name)) {
                $first_name = get_user_meta($current_user->ID, 'first_name', true);
                if (empty($first_name) && !empty($current_user->display_name)) {
                    // Try to extract first name from display name
                    $name_parts = explode(' ', $current_user->display_name);
                    $first_name = $name_parts[0] ?? $current_user->user_login;
                } elseif (empty($first_name)) {
                    $first_name = $current_user->user_login;
                }
            }
            if (empty($last_name)) {
                $last_name = get_user_meta($current_user->ID, 'last_name', true);
                if (empty($last_name) && !empty($current_user->display_name)) {
                    // Try to extract last name from display name
                    $name_parts = explode(' ', $current_user->display_name);
                    $last_name = isset($name_parts[1]) ? $name_parts[1] : '';
                }
            }
        }
        
        // Strict email validation
        if (!$this->validate_email_strict($email)) {
            wp_send_json_error(array('message' => __('Please enter a valid email address.', 'localnewsin-ask-a-pro')));
        }
        
        // Validation (image_url is optional)
        if (!$place_id || empty($city) || empty($booking_start_date) || empty($booking_end_date)) {
            wp_send_json_error(array('message' => __('City, advertisement place, and booking dates are required.', 'localnewsin-ask-a-pro')));
        }
        
        // For non-logged-in users, first_name and last_name are required
        // For logged-in users, we'll use fallback values if empty
        if (!is_user_logged_in() && (empty($first_name) || empty($last_name))) {
            wp_send_json_error(array('message' => __('First name and last name are required.', 'localnewsin-ask-a-pro')));
        }
        
        // Ensure first_name and last_name are not empty (use fallbacks if needed)
        if (empty($first_name)) {
            $first_name = 'User';
        }
        if (empty($last_name)) {
            $last_name = '';
        }
        
        // Validate place_id is a positive integer
        if ($place_id <= 0 || $place_id > 999999) {
            wp_send_json_error(array('message' => __('Invalid advertisement place.', 'localnewsin-ask-a-pro')));
        }
        
        // Get place details
        $banner_admin = new AAP_Banner_Admin();
        $place = $banner_admin->get_place($place_id);
        
        if (!$place) {
            wp_send_json_error(array('message' => __('Invalid advertisement place selected.', 'localnewsin-ask-a-pro')));
        }
        
        // Verify place is active
        if ($place->status !== 'active') {
            wp_send_json_error(array('message' => __('This advertisement place is not currently available.', 'localnewsin-ask-a-pro')));
        }
        
        // Get price for this city
        $monthly_price = $banner_admin->get_place_price($place_id, $city);
        if ($monthly_price <= 0 || $monthly_price > 100000) { // Reasonable price cap
            error_log('AAP Security: Invalid price detected. Place: ' . $place_id . ', City: ' . $city . ', Price: ' . $monthly_price);
            wp_send_json_error(array('message' => __('Invalid price for selected place.', 'localnewsin-ask-a-pro')));
        }
        
        // Validate date format (Y-m-d)
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $booking_start_date) && !strtotime($booking_start_date)) {
            wp_send_json_error(array('message' => __('Invalid start date format.', 'localnewsin-ask-a-pro')));
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $booking_end_date) && !strtotime($booking_end_date)) {
            wp_send_json_error(array('message' => __('Invalid end date format.', 'localnewsin-ask-a-pro')));
        }
        
        // Validate and format dates
        $start_date = date('Y-m-d', strtotime($booking_start_date));
        $end_date = date('Y-m-d', strtotime($booking_end_date));
        
        // Validate dates are real
        if ($start_date === '1970-01-01' || $end_date === '1970-01-01') {
            wp_send_json_error(array('message' => __('Invalid date selected.', 'localnewsin-ask-a-pro')));
        }
        
        if ($start_date > $end_date) {
            wp_send_json_error(array('message' => __('End date must be after start date.', 'localnewsin-ask-a-pro')));
        }
        
        // Validate start date is not in the past
        $today = date('Y-m-d');
        if ($start_date < $today) {
            wp_send_json_error(array('message' => __('Start date cannot be in the past.', 'localnewsin-ask-a-pro')));
        }
        
        // Validate booking period is reasonable (max 2 years)
        $max_end_date = date('Y-m-d', strtotime('+2 years'));
        if ($end_date > $max_end_date) {
            wp_send_json_error(array('message' => __('Booking period cannot exceed 2 years.', 'localnewsin-ask-a-pro')));
        }
        
        // Calculate number of days and months
        $start = new DateTime($start_date);
        $end = new DateTime($end_date);
        $days = $start->diff($end)->days + 1;
        $months = ceil($days / 30); // Round up to nearest month
        $total_price = $monthly_price * $months;
        
        // Check availability using place_id
        $banner_manager = new AAP_Banner_Manager();
        if (!$banner_manager->get_place_availability($place_id, $city, $start_date, $end_date)) {
            wp_send_json_error(array(
                'message' => __('The selected dates are no longer available. Please select different dates.', 'localnewsin-ask-a-pro'),
                'error_code' => 'not_available'
            ));
        }
        
        // Convert place to banner_type/position for backward compatibility
        $banner_type = $place->banner_type === 'side' ? 'right' : $place->banner_type;
        $banner_position = null;
        if ($banner_type === 'right') {
            if (preg_match('/Spot\s+(\d+)/i', $place->name, $matches)) {
                $banner_position = $matches[1];
            } elseif ($place->position === 'right') {
                $banner_position = '1';
            }
        }
        
        // Get or create user
        $user = get_user_by('email', $email);
        
        if (!$user) {
            // Create WordPress user (no password required for banner purchase)
            $username = $this->generate_username($email);
            $user_id = wp_create_user($username, wp_generate_password(12), $email);
            
            if (is_wp_error($user_id)) {
                wp_send_json_error(array('message' => $user_id->get_error_message()));
            }
            
            // Assign custom role
            AAP_User_Roles::assign_role($user_id);
            
            // Update user meta
            update_user_meta($user_id, 'first_name', $first_name);
            update_user_meta($user_id, 'last_name', $last_name);
            if (!empty($phone)) {
                update_user_meta($user_id, 'phone', $phone);
            }
        } else {
            $user_id = $user->ID;
        }
        
        // Create or get subscriber record
        $subscriber = AAP_Subscription_Manager::get_or_create_subscriber_for_user($user_id);
        if (!$subscriber) {
            wp_send_json_error(array('message' => __('Failed to create subscriber record.', 'localnewsin-ask-a-pro')));
        }
        
        // Create Stripe checkout session for banner
        $stripe_handler = new AAP_Stripe_Handler();
        
        // Stripe automatically appends ?session_id=cs_xxx to the success_url
        // So we don't need to add it manually
        $success_url = add_query_arg(array(
            'aap_banner_success' => '1',
            'banner_type' => $banner_type,
            'subscriber' => $subscriber->id
        ), home_url());
        
        $cancel_url = add_query_arg(array(
            'aap_cancel' => '1'
        ), home_url());
        
        // Check if Stripe is configured
        $stripe_secret_key = get_option('aap_stripe_secret_key', '');
        if (empty($stripe_secret_key)) {
            wp_send_json_error(array(
                'message' => __('Stripe is not configured. Please contact the site administrator.', 'localnewsin-ask-a-pro'),
                'error_code' => 'stripe_not_configured'
            ));
        }
        
        // Create checkout session for one-time payment (Stripe Embedded Checkout — mounted in a
        // modal in the parent window; on completion Stripe navigates the parent to return_url
        // which carries `aap_banner_success=1` and is finalized by handle_stripe_return()).
        $checkout_session = $stripe_handler->create_banner_checkout_session(
            $banner_type,
            $total_price, // Total price for all months
            $success_url,
            $cancel_url,
            array(
                'subscriber_id' => $subscriber->id,
                'user_id' => $user_id,
                'place_id' => $place_id,
                'banner_type' => $banner_type,
                'banner_position' => $banner_position,
                'city' => $city,
                'booking_start_date' => $start_date,
                'booking_end_date' => $end_date,
                'image_url' => $image_url,
                'link_url' => $link_url,
                'title' => $title
            ),
            'embedded'
        );
        
        if (!$checkout_session) {
            wp_send_json_error(array(
                'message' => __('Failed to create checkout session. Please check your Stripe configuration or try again later.', 'localnewsin-ask-a-pro'),
                'error_code' => 'checkout_creation_failed'
            ));
        }
        
        list($session_id, $client_secret, $session_url) = $this->extract_checkout_session_fields($checkout_session);
        
        if (empty($client_secret) && empty($session_url)) {
            error_log('AAP Stripe Error: Banner checkout session created but neither client_secret nor URL is present. Session ID: ' . $session_id);
            wp_send_json_error(array(
                'message' => __('Checkout could not be initialized. Please try again or contact support.', 'localnewsin-ask-a-pro'),
                'error_code' => 'missing_checkout_secrets'
            ));
        }
        
        // Store banner data in transient as a fallback for when webhook doesn't fire
        // This data will be used to create the banner on the success page
        $pending_banner_data = array(
            'place_id' => $place_id,
            'banner_type' => $banner_type,
            'banner_position' => $banner_position,
            'city' => $city,
            'booking_start_date' => $start_date,
            'booking_end_date' => $end_date,
            'image_url' => $image_url,
            'link_url' => $link_url,
            'title' => $title,
            'amount' => $total_price,
            'session_id' => $session_id
        );
        
        // Store for 1 hour (enough time for payment)
        set_transient('aap_pending_banner_' . $subscriber->id, $pending_banner_data, HOUR_IN_SECONDS);
        
        error_log('AAP Banner Purchase: Stored pending banner data for subscriber ' . $subscriber->id . ': ' . print_r($pending_banner_data, true));
        
        wp_send_json_success(array(
            'session_id'    => $session_id,
            'client_secret' => $client_secret,
            'checkout_url'  => $session_url, // hosted-mode fallback if client_secret is missing
            'mode'          => !empty($client_secret) ? 'embedded' : 'hosted',
        ));
    }
    
    /**
     * Check banner availability (AJAX endpoint)
     */
    public function check_banner_availability() {
        check_ajax_referer('aap_signup_nonce', 'nonce');
        
        $city = sanitize_text_field($_POST['city'] ?? '');
        $banner_type = sanitize_text_field($_POST['banner_type'] ?? '');
        $banner_position = sanitize_text_field($_POST['banner_position'] ?? '');
        
        if (empty($city) || empty($banner_type)) {
            wp_send_json_error(array('message' => __('City and banner type are required.', 'localnewsin-ask-a-pro')));
        }
        
        if ($banner_type === 'right' && empty($banner_position)) {
            wp_send_json_error(array('message' => __('Banner position is required for side banners.', 'localnewsin-ask-a-pro')));
        }
        
        $banner_manager = new AAP_Banner_Manager();
        $available_months = $banner_manager->get_available_months($city, $banner_type, $banner_position, 12);
        $booked_months = $banner_manager->get_booked_months($city, $banner_type, $banner_position);
        
        wp_send_json_success(array(
            'available_months' => $available_months,
            'booked_months' => $booked_months
        ));
    }
    
    /**
     * Get advertisement places for city
     */
    public function get_advertisement_places() {
        check_ajax_referer('aap_signup_nonce', 'nonce');
        
        $city = sanitize_text_field($_POST['city'] ?? '');
        
        if (empty($city)) {
            wp_send_json_error(array('message' => __('City is required.', 'localnewsin-ask-a-pro')));
        }
        
        $banner_admin = new AAP_Banner_Admin();
        $places = $banner_admin->get_all_places('active');
        
        // Format places with pricing
        $formatted_places = array();
        foreach ($places as $place) {
            $price = $banner_admin->get_place_price($place->id, $city);
            $formatted_places[] = array(
                'id' => $place->id,
                'name' => $place->name,
                'position' => $place->position,
                'banner_type' => $place->banner_type,
                'price' => $price,
                'default_price' => floatval($place->default_price),
                'description' => $place->description
            );
        }
        
        wp_send_json_success(array('places' => $formatted_places));
    }
    
    /**
     * Check date availability
     */
    public function check_date_availability() {
        check_ajax_referer('aap_signup_nonce', 'nonce');
        
        $place_id = intval($_POST['place_id'] ?? 0);
        $city = sanitize_text_field($_POST['city'] ?? '');
        $start_date = sanitize_text_field($_POST['start_date'] ?? '');
        $end_date = sanitize_text_field($_POST['end_date'] ?? '');
        
        if (!$place_id || empty($city) || empty($start_date) || empty($end_date)) {
            wp_send_json_error(array('message' => __('Place ID, city, start date, and end date are required.', 'localnewsin-ask-a-pro')));
        }
        
        $banner_manager = new AAP_Banner_Manager();
        $banner_admin = new AAP_Banner_Admin();
        $place = $banner_admin->get_place($place_id);
        
        if (!$place) {
            wp_send_json_error(array('message' => __('Invalid advertisement place.', 'localnewsin-ask-a-pro')));
        }
        
        // Convert place to banner_type/position for compatibility
        $banner_type = $place->banner_type === 'side' ? 'right' : $place->banner_type;
        $banner_position = null;
        if ($banner_type === 'right') {
            // Extract position from place name or use position field
            if (preg_match('/Spot\s+(\d+)/i', $place->name, $matches)) {
                $banner_position = $matches[1];
            } elseif ($place->position === 'right') {
                $banner_position = '1'; // Default
            }
        }
        
        $is_available = $banner_manager->check_availability($city, $banner_type, $banner_position, $start_date, $end_date);
        
        wp_send_json_success(array(
            'available' => $is_available,
            'message' => $is_available ? __('Dates are available.', 'localnewsin-ask-a-pro') : __('Dates are not available.', 'localnewsin-ask-a-pro')
        ));
    }
    
    /**
     * Get booked dates for calendar
     */
    public function get_booked_dates() {
        check_ajax_referer('aap_signup_nonce', 'nonce');
        
        $place_id = intval($_POST['place_id'] ?? 0);
        $city = sanitize_text_field($_POST['city'] ?? '');
        
        if (!$place_id || empty($city)) {
            wp_send_json_error(array('message' => __('Place ID and city are required.', 'localnewsin-ask-a-pro')));
        }
        
        $banner_manager = new AAP_Banner_Manager();
        $banner_admin = new AAP_Banner_Admin();
        $place = $banner_admin->get_place($place_id);
        
        if (!$place) {
            wp_send_json_error(array('message' => __('Invalid advertisement place.', 'localnewsin-ask-a-pro')));
        }
        
        // Convert place to banner_type/position for compatibility
        $banner_type = $place->banner_type === 'side' ? 'right' : $place->banner_type;
        $banner_position = null;
        if ($banner_type === 'right') {
            if (preg_match('/Spot\s+(\d+)/i', $place->name, $matches)) {
                $banner_position = $matches[1];
            } elseif ($place->position === 'right') {
                $banner_position = '1';
            }
        }
        
        // Get booked months
        $booked_months = $banner_manager->get_booked_months($city, $banner_type, $banner_position);
        
        // Get all booked date ranges for detailed calendar
        global $wpdb;
        $banners_table = $wpdb->prefix . 'ask_a_pro_banners';
        
        $where = array(
            "city = %s",
            "status = 'active'",
            "booking_start_date IS NOT NULL",
            "booking_end_date IS NOT NULL"
        );
        
        if ($place_id) {
            $where[] = "place_id = %d";
            $bookings = $wpdb->get_results($wpdb->prepare(
                "SELECT booking_start_date, booking_end_date FROM $banners_table 
                WHERE " . implode(' AND ', $where) . "
                ORDER BY booking_start_date ASC",
                $city,
                $place_id
            ));
        } else {
            // Fallback to old method
            if ($banner_type) {
                $where[] = "banner_type = %s";
            }
            if ($banner_position) {
                $where[] = "banner_position = %s";
            }
            
            $query_params = array($city);
            if ($banner_type) {
                $query_params[] = $banner_type;
            }
            if ($banner_position) {
                $query_params[] = $banner_position;
            }
            
            $bookings = $wpdb->get_results($wpdb->prepare(
                "SELECT booking_start_date, booking_end_date FROM $banners_table 
                WHERE " . implode(' AND ', $where) . "
                ORDER BY booking_start_date ASC",
                ...$query_params
            ));
        }
        
        // Format dates for calendar
        $booked_dates = array();
        foreach ($bookings as $booking) {
            $start = new DateTime($booking->booking_start_date);
            $end = new DateTime($booking->booking_end_date);
            $current = clone $start;
            
            while ($current <= $end) {
                $booked_dates[] = $current->format('Y-m-d');
                $current->modify('+1 day');
            }
        }
        
        wp_send_json_success(array(
            'booked_months' => $booked_months,
            'booked_dates' => array_unique($booked_dates),
            'booked_ranges' => array_map(function($booking) {
                return array(
                    'start' => $booking->booking_start_date,
                    'end' => $booking->booking_end_date
                );
            }, $bookings)
        ));
    }
    
    /**
     * Generate username from email
     */
    private function generate_username($email) {
        $username = sanitize_user(substr($email, 0, strpos($email, '@')), true);
        
        // Ensure username is unique
        $original_username = $username;
        $counter = 1;
        while (username_exists($username)) {
            $username = $original_username . $counter;
            $counter++;
        }
        
        return $username;
    }
}
