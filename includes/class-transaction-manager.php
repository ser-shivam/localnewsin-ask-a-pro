<?php
/**
 * Transaction Manager class
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Transaction management
 */
class AAP_Transaction_Manager {
    
    /**
     * Transaction types
     */
    const TYPE_SUBSCRIPTION = 'subscription';
    const TYPE_SUBSCRIPTION_RENEWAL = 'subscription_renewal';
    const TYPE_BANNER = 'banner';
    const TYPE_UPGRADE = 'upgrade';
    const TYPE_DOWNGRADE = 'downgrade';
    
    /**
     * Create transaction record with duplicate prevention
     * 
     * @param int $subscriber_id Subscriber ID
     * @param string $transaction_type Transaction type
     * @param float $amount Transaction amount
     * @param array $data Additional transaction data
     * @return int|false Transaction ID or false on failure
     */
    public function create_transaction($subscriber_id, $transaction_type, $amount, $data = array()) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'ask_a_pro_transactions';
        
        // Validate inputs
        $subscriber_id = absint($subscriber_id);
        $amount = floatval($amount);
        $transaction_type = sanitize_text_field($transaction_type);
        
        if ($subscriber_id <= 0) {
            error_log('AAP Transaction Error: Invalid subscriber_id');
            return false;
        }
        
        if ($amount < 0) {
            error_log('AAP Transaction Error: Negative amount not allowed');
            return false;
        }
        
        // Validate transaction type
        $allowed_types = array(
            self::TYPE_SUBSCRIPTION,
            self::TYPE_SUBSCRIPTION_RENEWAL,
            self::TYPE_BANNER,
            self::TYPE_UPGRADE,
            self::TYPE_DOWNGRADE
        );
        
        if (!in_array($transaction_type, $allowed_types, true)) {
            error_log('AAP Transaction Error: Invalid transaction type: ' . $transaction_type);
            return false;
        }
        
        // One successful Checkout Session row per cs_… (stored in transaction_id)
        if (!empty($data['transaction_id']) && preg_match('/^cs_[A-Za-z0-9_]+$/', (string) $data['transaction_id'])) {
            $existing_cs = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM $table WHERE transaction_id = %s LIMIT 1",
                $data['transaction_id']
            ));
            if ($existing_cs) {
                return (int) $existing_cs;
            }
        }
        
        // Check for duplicate transactions (prevent double-charging)
        if ($this->is_duplicate_transaction($subscriber_id, $transaction_type, $amount, $data)) {
            error_log('AAP Transaction: Duplicate transaction prevented for subscriber ' . $subscriber_id);
            // Return the existing transaction ID instead of creating a new one
            $existing = $this->find_existing_transaction($subscriber_id, $transaction_type, $data);
            return $existing ? $existing->id : false;
        }
        
        $transaction_data = array(
            'subscriber_id' => $subscriber_id,
            'transaction_type' => $transaction_type,
            'amount' => $amount,
            'status' => isset($data['status']) ? sanitize_text_field($data['status']) : 'completed',
            'payment_method' => isset($data['payment_method']) ? sanitize_text_field($data['payment_method']) : 'stripe',
            'created_at' => current_time('mysql')
        );
        
        $format = array('%d', '%s', '%f', '%s', '%s', '%s');
        
        // Optional fields with sanitization
        if (isset($data['transaction_id']) && !empty($data['transaction_id'])) {
            $transaction_data['transaction_id'] = sanitize_text_field($data['transaction_id']);
            $format[] = '%s';
        }
        
        if (isset($data['stripe_payment_intent_id']) && !empty($data['stripe_payment_intent_id'])) {
            $transaction_data['stripe_payment_intent_id'] = sanitize_text_field($data['stripe_payment_intent_id']);
            $format[] = '%s';
        }
        
        if (isset($data['stripe_invoice_id']) && !empty($data['stripe_invoice_id'])) {
            $transaction_data['stripe_invoice_id'] = sanitize_text_field($data['stripe_invoice_id']);
            $format[] = '%s';
        }
        
        if (isset($data['subscription_id']) && $data['subscription_id'] > 0) {
            $transaction_data['subscription_id'] = absint($data['subscription_id']);
            $format[] = '%d';
        }
        
        if (isset($data['banner_id']) && $data['banner_id'] > 0) {
            $transaction_data['banner_id'] = absint($data['banner_id']);
            $format[] = '%d';
        }
        
        if (isset($data['plan_type']) && !empty($data['plan_type'])) {
            $transaction_data['plan_type'] = sanitize_text_field($data['plan_type']);
            $format[] = '%s';
        }
        
        if (isset($data['description']) && !empty($data['description'])) {
            $transaction_data['description'] = sanitize_text_field($data['description']);
            $format[] = '%s';
        }
        
        $result = $wpdb->insert($table, $transaction_data, $format);
        
        if ($result) {
            $transaction_id = $wpdb->insert_id;
            AAP_Logger::maybe_log(
                'transaction',
                'Recorded ledger row',
                array(
                    'wp_transaction_id' => (int) $transaction_id,
                    'subscriber_id'     => $subscriber_id,
                    'transaction_type'  => $transaction_type,
                    'amount'            => $amount,
                )
            );
            return $transaction_id;
        }
        
        error_log('AAP Transaction Error: Failed to insert. SQL Error: ' . $wpdb->last_error);
        AAP_Logger::maybe_log(
            'transaction',
            'Failed to insert ledger row',
            array(
                'subscriber_id'    => $subscriber_id,
                'transaction_type' => $transaction_type,
                'sql_error'        => $wpdb->last_error,
            )
        );
        return false;
    }
    
    /**
     * Check if this is a duplicate transaction
     * 
     * @param int $subscriber_id Subscriber ID
     * @param string $transaction_type Transaction type
     * @param float $amount Transaction amount
     * @param array $data Additional data
     * @return bool True if duplicate exists
     */
    private function is_duplicate_transaction($subscriber_id, $transaction_type, $amount, $data) {
        global $wpdb;
        $table = $wpdb->prefix . 'ask_a_pro_transactions';
        
        // Check by Stripe payment intent ID (most reliable)
        if (!empty($data['stripe_payment_intent_id'])) {
            $existing = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM $table WHERE stripe_payment_intent_id = %s LIMIT 1",
                $data['stripe_payment_intent_id']
            ));
            if ($existing) {
                return true;
            }
        }
        
        // Check by Stripe invoice ID
        if (!empty($data['stripe_invoice_id'])) {
            $existing = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM $table WHERE stripe_invoice_id = %s LIMIT 1",
                $data['stripe_invoice_id']
            ));
            if ($existing) {
                return true;
            }
        }
        
        // Check by banner_id for banner transactions
        if ($transaction_type === self::TYPE_BANNER && !empty($data['banner_id'])) {
            $existing = $wpdb->get_var($wpdb->prepare(
                "SELECT id FROM $table 
                WHERE subscriber_id = %d 
                AND transaction_type = %s 
                AND banner_id = %d 
                LIMIT 1",
                $subscriber_id,
                $transaction_type,
                $data['banner_id']
            ));
            if ($existing) {
                return true;
            }
        }
        
        // Check for very recent identical transactions (within 5 minutes)
        // This catches edge cases where the same payment might be processed twice
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM $table 
            WHERE subscriber_id = %d 
            AND transaction_type = %s 
            AND amount = %f 
            AND created_at >= DATE_SUB(NOW(), INTERVAL 5 MINUTE)
            AND COALESCE(status, '') <> 'failed'
            LIMIT 1",
            $subscriber_id,
            $transaction_type,
            $amount
        ));
        
        return !empty($existing);
    }
    
    /**
     * Find existing transaction
     * 
     * @param int $subscriber_id Subscriber ID
     * @param string $transaction_type Transaction type
     * @param array $data Additional data
     * @return object|null Transaction object or null
     */
    private function find_existing_transaction($subscriber_id, $transaction_type, $data) {
        global $wpdb;
        $table = $wpdb->prefix . 'ask_a_pro_transactions';
        
        if (!empty($data['stripe_payment_intent_id'])) {
            return $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM $table WHERE stripe_payment_intent_id = %s LIMIT 1",
                $data['stripe_payment_intent_id']
            ));
        }
        
        if (!empty($data['stripe_invoice_id'])) {
            return $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM $table WHERE stripe_invoice_id = %s LIMIT 1",
                $data['stripe_invoice_id']
            ));
        }
        
        if (!empty($data['transaction_id'])) {
            return $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM $table WHERE transaction_id = %s LIMIT 1",
                $data['transaction_id']
            ));
        }
        
        if (!empty($data['banner_id'])) {
            return $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM $table WHERE subscriber_id = %d AND banner_id = %d LIMIT 1",
                $subscriber_id,
                $data['banner_id']
            ));
        }
        
        return null;
    }
    
    /**
     * Get transactions for subscriber
     * 
     * @param int $subscriber_id Subscriber ID
     * @param int $limit Number of transactions to return
     * @return array Array of transaction objects
     */
    public function get_subscriber_transactions($subscriber_id, $limit = 50) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'ask_a_pro_transactions';
        
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table 
            WHERE subscriber_id = %d 
            ORDER BY created_at DESC 
            LIMIT %d",
            $subscriber_id,
            $limit
        ));
    }
    
    /**
     * Get transaction by Stripe payment intent ID
     * 
     * @param string $payment_intent_id Stripe payment intent ID
     * @return object|false Transaction object or false
     */
    public function get_transaction_by_payment_intent($payment_intent_id) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'ask_a_pro_transactions';
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table WHERE stripe_payment_intent_id = %s LIMIT 1",
            $payment_intent_id
        ));
    }
    
    /**
     * Get transaction by Stripe invoice ID
     * 
     * @param string $invoice_id Stripe invoice ID
     * @return object|false Transaction object or false
     */
    public function get_transaction_by_invoice($invoice_id) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'ask_a_pro_transactions';
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table WHERE stripe_invoice_id = %s LIMIT 1",
            $invoice_id
        ));
    }
    
    /**
     * Find transaction recorded for a Stripe Checkout Session (transaction_id column holds cs_…).
     *
     * @param string $checkout_session_id cs_…
     * @return object|false
     */
    public function get_transaction_by_checkout_session_id($checkout_session_id) {
        global $wpdb;
        
        $checkout_session_id = sanitize_text_field((string) $checkout_session_id);
        if ($checkout_session_id === '' || strpos($checkout_session_id, 'cs_') !== 0) {
            return false;
        }
        
        $table = $wpdb->prefix . 'ask_a_pro_transactions';
        
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM $table WHERE transaction_id = %s LIMIT 1",
            $checkout_session_id
        ));
    }
    
    /**
     * Ensure exactly one ledger row exists for a successful subscription Checkout.
     *
     * Idempotent and merge-aware:
     *   1. If a row already references this Checkout Session (transaction_id = cs_…), reuse it.
     *   2. Otherwise, if a recent partial row exists (created by webhook/admin/create_subscription)
     *      that does not yet hold a cs_… id, UPDATE it with the full Checkout details so we end up
     *      with a single complete row instead of two.
     *   3. Otherwise, INSERT a new row.
     *
     * @param array<string, mixed> $params {
     *   @type int    $subscriber_id            Local subscriber row id (required).
     *   @type int    $subscription_id          Local subscription row id (required).
     *   @type string $plan_type                silver|gold|platinum (required).
     *   @type string $transaction_type         subscription|upgrade|downgrade (default: subscription).
     *   @type float  $amount                   Charged amount in dollars.
     *   @type string $description              Human-readable description.
     *   @type string $checkout_session_id      cs_… (required).
     *   @type string $stripe_payment_intent_id Optional pi_….
     * }
     * @return int|false Resulting transaction row id, or false on failure.
     */
    public function merge_or_create_subscription_checkout_transaction(array $params) {
        global $wpdb;
        
        $subscriber_id       = isset($params['subscriber_id']) ? absint($params['subscriber_id']) : 0;
        $subscription_id     = isset($params['subscription_id']) ? absint($params['subscription_id']) : 0;
        $plan_type           = isset($params['plan_type']) ? sanitize_text_field((string) $params['plan_type']) : '';
        $transaction_type    = isset($params['transaction_type']) ? sanitize_text_field((string) $params['transaction_type']) : self::TYPE_SUBSCRIPTION;
        $amount              = isset($params['amount']) ? round((float) $params['amount'], 2) : 0.0;
        $description         = isset($params['description']) ? sanitize_text_field((string) $params['description']) : '';
        $checkout_session_id = isset($params['checkout_session_id']) ? sanitize_text_field((string) $params['checkout_session_id']) : '';
        $payment_intent_id   = isset($params['stripe_payment_intent_id']) ? sanitize_text_field((string) $params['stripe_payment_intent_id']) : '';
        
        $allowed_types = array(self::TYPE_SUBSCRIPTION, self::TYPE_UPGRADE, self::TYPE_DOWNGRADE);
        if ($subscriber_id <= 0 || $subscription_id <= 0 || $plan_type === ''
            || !in_array($transaction_type, $allowed_types, true)
            || strpos($checkout_session_id, 'cs_') !== 0) {
            return false;
        }
        
        $existing = $this->get_transaction_by_checkout_session_id($checkout_session_id);
        if ($existing) {
            return (int) $existing->id;
        }
        
        $table = $wpdb->prefix . 'ask_a_pro_transactions';
        
        $merge_id = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM $table
             WHERE subscriber_id = %d AND subscription_id = %d AND plan_type = %s
             AND transaction_type IN ('subscription','upgrade','downgrade')
             AND COALESCE(status, '') <> 'failed'
             AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
             AND (transaction_id IS NULL OR transaction_id = '' OR transaction_id NOT LIKE %s)
             ORDER BY id DESC LIMIT 1",
            $subscriber_id,
            $subscription_id,
            $plan_type,
            'cs\_%'
        ));
        
        if ($merge_id) {
            $update = array(
                'transaction_id'   => $checkout_session_id,
                'description'      => $description,
                'amount'           => $amount,
                'transaction_type' => $transaction_type,
            );
            $formats = array('%s', '%s', '%f', '%s');
            if ($payment_intent_id !== '') {
                $update['stripe_payment_intent_id'] = $payment_intent_id;
                $formats[] = '%s';
            }
            $wpdb->update($table, $update, array('id' => (int) $merge_id), $formats, array('%d'));
            return (int) $merge_id;
        }
        
        $extra = array(
            'subscription_id' => $subscription_id,
            'plan_type'       => $plan_type,
            'description'     => $description,
            'transaction_id'  => $checkout_session_id,
        );
        if ($payment_intent_id !== '') {
            $extra['stripe_payment_intent_id'] = $payment_intent_id;
        }
        
        return $this->create_transaction($subscriber_id, $transaction_type, $amount, $extra);
    }
    
    /**
     * Record a successful subscription renewal triggered by Stripe (invoice.payment_succeeded).
     *
     * Deduped by Stripe invoice id.
     *
     * @param int    $subscriber_id     Local subscriber row id.
     * @param int    $subscription_id   Local subscription row id.
     * @param string $plan_type         silver|gold|platinum.
     * @param float  $amount            Charged amount in dollars.
     * @param string $invoice_id        Stripe invoice id (in_…).
     * @param string $description       Human-readable description.
     * @param string $payment_intent_id Optional pi_….
     * @param bool   $is_proration      True when invoice belongs to a mid-cycle change.
     * @return int|false
     */
    public function record_subscription_renewal($subscriber_id, $subscription_id, $plan_type, $amount, $invoice_id, $description = '', $payment_intent_id = '', $is_proration = false) {
        $subscriber_id     = absint($subscriber_id);
        $subscription_id   = absint($subscription_id);
        $plan_type         = sanitize_text_field((string) $plan_type);
        $invoice_id        = sanitize_text_field((string) $invoice_id);
        $payment_intent_id = sanitize_text_field((string) $payment_intent_id);
        $amount            = round((float) $amount, 2);
        
        if ($subscriber_id <= 0 || $subscription_id <= 0 || $invoice_id === '' || strpos($invoice_id, 'in_') !== 0 || $amount <= 0) {
            return false;
        }
        
        if ($this->get_transaction_by_invoice($invoice_id)) {
            return false;
        }
        
        $extra = array(
            'subscription_id'   => $subscription_id,
            'plan_type'         => $plan_type !== '' ? $plan_type : null,
            'description'       => $description !== '' ? $description : '',
            'stripe_invoice_id' => $invoice_id,
        );
        if ($payment_intent_id !== '') {
            $extra['stripe_payment_intent_id'] = $payment_intent_id;
        }
        
        $type = $is_proration ? self::TYPE_UPGRADE : self::TYPE_SUBSCRIPTION_RENEWAL;
        return $this->create_transaction($subscriber_id, $type, $amount, $extra);
    }
    
    /**
     * Record a failed or abandoned payment attempt for support visibility (does not imply money collected).
     *
     * @param int    $subscriber_id
     * @param string $checkout_session_id cs_… optional
     * @param string $plan_type
     * @param string $reason_short        Short machine-readable reason slug
     * @param string $message             Human-readable detail
     * @return int|false
     */
    public function record_payment_attempt_failed($subscriber_id, $checkout_session_id, $plan_type, $reason_short, $message) {
        $subscriber_id = absint($subscriber_id);
        if ($subscriber_id <= 0) {
            return false;
        }
        
        $plan_type = sanitize_text_field((string) $plan_type);
        $reason_short = sanitize_text_field((string) $reason_short);
        $message = sanitize_text_field((string) $message);
        $checkout_session_id = sanitize_text_field((string) $checkout_session_id);
        
        $detail = $message !== '' ? $message : __('Payment attempt failed', 'localnewsin-ask-a-pro');
        if ($checkout_session_id !== '') {
            $detail .= ' ' . sprintf(/* translators: %s: Checkout Session id */ __('Checkout session: %s.', 'localnewsin-ask-a-pro'), $checkout_session_id);
        }
        if ($reason_short !== '') {
            $detail .= ' (' . $reason_short . ')';
        }
        
        return $this->create_transaction(
            $subscriber_id,
            self::TYPE_SUBSCRIPTION,
            0,
            array(
                'plan_type' => $plan_type !== '' ? $plan_type : null,
                'status' => 'failed',
                'description' => $detail,
                'transaction_id' => 'fail_' . wp_generate_password(14, false, false),
            )
        );
    }
    
    /**
     * Format transaction description
     * 
     * @param object $transaction Transaction object
     * @return string Formatted description
     */
    public function format_transaction_description($transaction) {
        if (!empty($transaction->description)) {
            return $transaction->description;
        }
        
        $descriptions = array(
            self::TYPE_SUBSCRIPTION => __('Subscription Payment', 'localnewsin-ask-a-pro'),
            self::TYPE_SUBSCRIPTION_RENEWAL => __('Subscription Renewal', 'localnewsin-ask-a-pro'),
            self::TYPE_BANNER => __('Banner Advertisement', 'localnewsin-ask-a-pro'),
            self::TYPE_UPGRADE => __('Plan Upgrade', 'localnewsin-ask-a-pro'),
            self::TYPE_DOWNGRADE => __('Plan Downgrade', 'localnewsin-ask-a-pro')
        );
        
        $base_description = isset($descriptions[$transaction->transaction_type]) 
            ? $descriptions[$transaction->transaction_type] 
            : ucfirst(str_replace('_', ' ', $transaction->transaction_type));
        
        if ($transaction->plan_type) {
            $plan = AAP_Subscription_Manager::get_plan_details($transaction->plan_type);
            if ($plan) {
                $base_description .= ' - ' . $plan['name'];
            }
        }
        
        return $base_description;
    }
}
