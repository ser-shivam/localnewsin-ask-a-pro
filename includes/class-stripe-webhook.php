<?php
/**
 * Stripe webhook endpoint and event router.
 *
 * Owns:
 *   • Endpoint plumbing (request validation, signature verification, idempotency).
 *   • Event routing for the events the plugin cares about.
 *   • Banner-purchase fulfillment from `checkout.session.completed`.
 *
 * Subscription Checkout completions delegate to {@see AAP_Stripe_Handler::finalize_subscription_from_checkout_session()},
 * which is the single source of truth for first-time subscription creation and the corresponding
 * ledger entry.
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class AAP_Stripe_Webhook {
    
    /**
     * Idempotency lock TTL while an event is being processed (seconds).
     */
    const PROCESSING_LOCK_TTL = 300;
    
    /**
     * How long a successfully-processed event id is remembered (seconds).
     */
    const PROCESSED_TTL = DAY_IN_SECONDS;
    
    /**
     * Endpoint query flag — `?aap_stripe_webhook=1`.
     */
    const ENDPOINT_FLAG = 'aap_stripe_webhook';
    
    public function __construct() {
        add_action('init', array($this, 'handle_webhook'));
    }
    
    // ------------------------------------------------------------------
    // Endpoint
    // ------------------------------------------------------------------
    
    /**
     * Webhook entry point — runs on `init` for matching requests only.
     */
    public function handle_webhook() {
        if (!isset($_GET[self::ENDPOINT_FLAG]) || $_GET[self::ENDPOINT_FLAG] !== '1') {
            return;
        }
        
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->respond(405, 'Method not allowed');
        }
        
        $payload = (string) @file_get_contents('php://input');
        if ($payload === '') {
            error_log('AAP Webhook Error: Empty payload received');
            $this->respond(400, 'Missing payload');
        }
        
        $signature = isset($_SERVER['HTTP_STRIPE_SIGNATURE']) ? (string) $_SERVER['HTTP_STRIPE_SIGNATURE'] : '';
        if ($signature === '') {
            error_log('AAP Webhook Error: Missing Stripe signature header');
            $this->respond(400, 'Missing signature');
        }
        
        $payload_decoded = json_decode($payload, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            error_log('AAP Webhook Error: Invalid JSON payload');
            $this->respond(400, 'Invalid payload format');
        }
        
        $stripe_handler = new AAP_Stripe_Handler();
        $event          = $stripe_handler->verify_webhook_signature($payload, $signature);
        
        if (!$event) {
            error_log('AAP Webhook Error: Signature verification failed');
            AAP_Logger::maybe_log('webhook', 'Stripe webhook rejected (signature verification failed)', array(
                'hint' => 'In WP Admin → Ask A Pro settings, paste the signing secret from Stripe → Developers → Webhooks for this exact endpoint URL.',
            ));
            $this->respond(400, 'Invalid signature');
        }
        
        $event_id   = $this->get_event_value($event, 'id');
        $event_type = $this->get_event_value($event, 'type');
        
        AAP_Logger::maybe_log('webhook', 'Stripe webhook verified', array(
            'event_id'   => $event_id,
            'event_type' => $event_type,
        ));
        
        if ($event_id !== '' && $this->is_event_processed($event_id)) {
            error_log('AAP Webhook: Event already processed: ' . $event_id);
            $this->respond(200, 'OK - Already processed');
        }
        
        if ($event_id !== '') {
            $this->mark_event_processing($event_id);
        }
        
        $this->dispatch_event($stripe_handler, $event_type, $this->get_event_data_object($event));
        
        if ($event_id !== '') {
            $this->mark_event_completed($event_id);
        }
        
        $this->respond(200, 'OK');
    }
    
    /**
     * Extract a top-level field from a Stripe event (object or array).
     */
    private function get_event_value($event, $key) {
        if (is_object($event)) {
            return isset($event->$key) ? (string) $event->$key : '';
        }
        return isset($event[$key]) ? (string) $event[$key] : '';
    }
    
    /**
     * Extract `data.object` from a Stripe event.
     */
    private function get_event_data_object($event) {
        if (is_object($event)) {
            return $event->data->object ?? array();
        }
        return $event['data']['object'] ?? array();
    }
    
    /**
     * Send the response and terminate the request.
     */
    private function respond($code, $message) {
        http_response_code((int) $code);
        exit($message);
    }
    
    // ------------------------------------------------------------------
    // Idempotency (per event id)
    // ------------------------------------------------------------------
    
    private function transient_key($event_id) {
        return 'aap_webhook_event_' . md5((string) $event_id);
    }
    
    private function is_event_processed($event_id) {
        return get_transient($this->transient_key($event_id)) === 'completed';
    }
    
    private function mark_event_processing($event_id) {
        set_transient($this->transient_key($event_id), 'processing', self::PROCESSING_LOCK_TTL);
    }
    
    private function mark_event_completed($event_id) {
        set_transient($this->transient_key($event_id), 'completed', self::PROCESSED_TTL);
    }
    
    // ------------------------------------------------------------------
    // Event router
    // ------------------------------------------------------------------
    
    /**
     * Route a verified Stripe event to its handler.
     *
     * @param AAP_Stripe_Handler $handler
     * @param string             $event_type
     * @param object|array       $event_data Stripe `data.object` payload.
     */
    private function dispatch_event($handler, $event_type, $event_data) {
        switch ($event_type) {
            case 'checkout.session.completed':
                $this->handle_checkout_session_completed($handler, $event_data);
                return;
            
            case 'customer.subscription.created':
            case 'customer.subscription.updated':
                $this->handle_subscription_updated($handler, $event_data);
                return;
            
            case 'customer.subscription.deleted':
                $this->handle_subscription_deleted($event_data);
                return;
            
            case 'invoice.payment_succeeded':
                $this->handle_invoice_payment_succeeded($handler, $event_data);
                return;
            
            case 'invoice.payment_failed':
                $this->handle_invoice_payment_failed($event_data);
                return;
        }
    }
    
    // ------------------------------------------------------------------
    // checkout.session.completed
    // ------------------------------------------------------------------
    
    /**
     * Subscriptions and banners both arrive here. Decide which by `mode` + metadata.
     */
    private function handle_checkout_session_completed($handler, $session) {
        $mode     = $this->prop($session, 'mode', '');
        $metadata = $this->prop($session, 'metadata', array());
        $metadata = is_array($metadata) ? $metadata : (array) $metadata;
        
        if ($mode === 'payment' && !empty($metadata['banner_type'])) {
            $this->handle_banner_purchase_completed($session, $metadata);
            return;
        }
        
        $session_id    = $this->prop($session, 'id', '');
        $subscriber_id = isset($metadata['subscriber_id']) ? (int) $metadata['subscriber_id'] : 0;
        
        if ($session_id === '' || strpos($session_id, 'cs_') !== 0) {
            AAP_Logger::maybe_log('webhook', 'checkout.session.completed: missing or invalid session id', array(
                'mode'          => $mode,
                'has_metadata'  => !empty($metadata),
                'subscriber_id' => $subscriber_id,
            ));
            return;
        }
        
        // Single source of truth — same path the success URL takes.
        $ok = $handler->finalize_subscription_from_checkout_session(
            $session_id,
            $subscriber_id > 0 ? $subscriber_id : null
        );
        
        AAP_Logger::maybe_log('webhook', $ok
            ? 'checkout.session.completed: subscription finalized via webhook'
            : 'checkout.session.completed: subscription finalize did not complete (will retry on next webhook or success URL)',
            array(
                'checkout_session_id' => $session_id,
                'subscriber_id'       => $subscriber_id,
                'plan_type'           => isset($metadata['plan_type']) ? (string) $metadata['plan_type'] : '',
            )
        );
    }
    
    // ------------------------------------------------------------------
    // customer.subscription.*
    // ------------------------------------------------------------------
    
    private function handle_subscription_updated($handler, $subscription) {
        $stripe_subscription_id = $this->prop($subscription, 'id', '');
        if ($stripe_subscription_id === '') {
            return;
        }
        $handler->sync_wp_subscription_row_from_stripe($subscription);
    }
    
    private function handle_subscription_deleted($subscription) {
        global $wpdb;
        
        $stripe_subscription_id = $this->prop($subscription, 'id', '');
        if ($stripe_subscription_id === '') {
            return;
        }
        
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}ask_a_pro_subscriptions WHERE stripe_subscription_id = %s LIMIT 1",
            $stripe_subscription_id
        ));
        if (!$row) {
            return;
        }
        
        $cpe = $this->prop($subscription, 'current_period_end', null);
        $expires_at = $cpe ? date('Y-m-d H:i:s', (int) $cpe) : null;
        
        (new AAP_Subscription_Manager())->cancel_subscription((int) $row->id, $expires_at);
        
        AAP_Logger::maybe_log('webhook', 'customer.subscription.deleted: WP row marked cancelled', array(
            'stripe_subscription_id' => $stripe_subscription_id,
            'wp_subscription_id'     => (int) $row->id,
            'expires_at'             => $expires_at,
        ));
    }
    
    // ------------------------------------------------------------------
    // invoice.payment_*
    // ------------------------------------------------------------------
    
    /**
     * Successful renewal / proration invoice → sync WP, then record renewal txn (deduped by invoice id).
     */
    private function handle_invoice_payment_succeeded($handler, $invoice) {
        global $wpdb;
        
        $stripe_subscription_id = $this->extract_subscription_id($invoice);
        if ($stripe_subscription_id === '') {
            return;
        }
        
        // Refresh local row from authoritative Stripe state (covers status + period changes).
        $fresh = $handler->retrieve_subscription($stripe_subscription_id);
        if ($fresh) {
            $handler->sync_wp_subscription_row_from_stripe($fresh);
        }
        
        $invoice_id = $this->prop($invoice, 'id', '');
        $amount     = $this->extract_invoice_paid_amount($invoice);
        if ($invoice_id === '' || $amount <= 0) {
            return;
        }
        
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT id, subscriber_id, plan_type FROM {$wpdb->prefix}ask_a_pro_subscriptions WHERE stripe_subscription_id = %s LIMIT 1",
            $stripe_subscription_id
        ));
        if (!$row) {
            return;
        }
        
        $billing_reason = strtolower((string) $this->prop($invoice, 'billing_reason', ''));
        $is_proration   = ($billing_reason === 'subscription_update');
        
        $description = $is_proration
            ? sprintf(/* translators: %s: plan name */ __('Prorated plan upgrade (%s)', 'localnewsin-ask-a-pro'), ucfirst((string) $row->plan_type))
            : sprintf(/* translators: %s: plan name */ __('Monthly subscription renewal for %s plan', 'localnewsin-ask-a-pro'), ucfirst((string) $row->plan_type));
        
        $payment_intent = $this->extract_invoice_payment_intent_id($invoice);
        
        (new AAP_Transaction_Manager())->record_subscription_renewal(
            (int) $row->subscriber_id,
            (int) $row->id,
            (string) $row->plan_type,
            $amount,
            $invoice_id,
            $description,
            $payment_intent,
            $is_proration
        );
    }
    
    /**
     * Failed renewal → mark the WP subscription past_due so the dashboard can flag it.
     */
    private function handle_invoice_payment_failed($invoice) {
        global $wpdb;
        
        $stripe_subscription_id = $this->extract_subscription_id($invoice);
        if ($stripe_subscription_id === '') {
            return;
        }
        
        $wpdb->update(
            $wpdb->prefix . 'ask_a_pro_subscriptions',
            array('status' => 'past_due'),
            array('stripe_subscription_id' => $stripe_subscription_id),
            array('%s'),
            array('%s')
        );
        
        AAP_Logger::maybe_log('webhook', 'invoice.payment_failed: WP row marked past_due', array(
            'stripe_subscription_id' => $stripe_subscription_id,
        ));
    }
    
    /**
     * Extract sub_… from an invoice payload (string ref or expanded object).
     */
    private function extract_subscription_id($invoice) {
        $ref = $this->prop($invoice, 'subscription', '');
        if (is_string($ref) && $ref !== '') {
            return $ref;
        }
        if (is_object($ref) && isset($ref->id)) {
            return (string) $ref->id;
        }
        if (is_array($ref) && isset($ref['id'])) {
            return (string) $ref['id'];
        }
        return '';
    }
    
    /**
     * Pull the actually-paid amount in dollars from an invoice payload (amount_paid / total fallback).
     */
    private function extract_invoice_paid_amount($invoice) {
        $amount_cents = (int) $this->prop($invoice, 'amount_paid', 0);
        if ($amount_cents <= 0) {
            $amount_cents = (int) $this->prop($invoice, 'total', 0);
        }
        return $amount_cents > 0 ? round($amount_cents / 100, 2) : 0.0;
    }
    
    /**
     * Pull pi_… from an invoice's payment_intent reference.
     */
    private function extract_invoice_payment_intent_id($invoice) {
        $pi = $this->prop($invoice, 'payment_intent', '');
        if (is_array($pi) && isset($pi['id'])) {
            $pi = $pi['id'];
        } elseif (is_object($pi) && isset($pi->id)) {
            $pi = $pi->id;
        }
        return (is_string($pi) && strpos($pi, 'pi_') === 0) ? $pi : '';
    }
    
    // ------------------------------------------------------------------
    // Banner purchase
    // ------------------------------------------------------------------
    
    /**
     * Banner Checkout completed → create the banner row and ledger entry.
     */
    private function handle_banner_purchase_completed($session, array $metadata) {
        $subscriber_id      = isset($metadata['subscriber_id']) ? (int) $metadata['subscriber_id'] : 0;
        $place_id           = isset($metadata['place_id']) ? (int) $metadata['place_id'] : 0;
        $banner_type        = isset($metadata['banner_type']) ? sanitize_text_field((string) $metadata['banner_type']) : '';
        $banner_position    = isset($metadata['banner_position']) ? sanitize_text_field((string) $metadata['banner_position']) : null;
        $payment_intent_id  = $this->prop($session, 'payment_intent', null);
        if (is_array($payment_intent_id) && isset($payment_intent_id['id'])) {
            $payment_intent_id = (string) $payment_intent_id['id'];
        }
        
        if ($subscriber_id <= 0) {
            error_log('AAP Webhook Error: Banner purchase missing subscriber id');
            return;
        }
        
        $amount = 0.0;
        $amount_total = $this->prop($session, 'amount_total', 0);
        if ((int) $amount_total > 0) {
            $amount = round(((int) $amount_total) / 100, 2);
        }
        
        $banner_data = array(
            'image_url'          => isset($metadata['image_url']) ? esc_url_raw((string) $metadata['image_url']) : '',
            'link_url'           => isset($metadata['link_url']) ? esc_url_raw((string) $metadata['link_url']) : '',
            'title'              => isset($metadata['title']) ? sanitize_text_field((string) $metadata['title']) : '',
            'amount'             => $amount,
            'city'               => isset($metadata['city']) ? sanitize_text_field((string) $metadata['city']) : '',
            'booking_start_date' => isset($metadata['booking_start_date']) ? sanitize_text_field((string) $metadata['booking_start_date']) : '',
            'booking_end_date'   => isset($metadata['booking_end_date']) ? sanitize_text_field((string) $metadata['booking_end_date']) : '',
        );
        if ($place_id > 0) {
            $banner_data['place_id'] = $place_id;
        }
        if ($payment_intent_id) {
            $banner_data['payment_intent_id'] = $payment_intent_id;
        }
        
        $banner_manager = new AAP_Banner_Manager();
        $banner_id      = $banner_manager->create_banner($subscriber_id, $banner_type, $banner_position, $banner_data);
        
        if (!$banner_id) {
            error_log('AAP Webhook Error: Failed to create banner for subscriber ID: ' . $subscriber_id);
            AAP_Logger::maybe_log('webhook', 'checkout.session.completed: banner create_banner failed', array(
                'subscriber_id' => $subscriber_id,
                'place_id'      => $place_id,
                'banner_type'   => $banner_type,
            ));
            return;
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
        
        AAP_Logger::maybe_log('webhook', 'checkout.session.completed: banner purchase recorded', array(
            'subscriber_id' => $subscriber_id,
            'banner_id'     => (int) $banner_id,
            'place_id'      => $place_id,
            'banner_type'   => $banner_type,
            'amount'        => $amount,
        ));
        
        do_action('aap_banner_purchased', $subscriber_id, $banner_type);
    }
    
    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------
    
    /**
     * Read a property from a Stripe object/array payload, falling back to a default.
     */
    private function prop($payload, $key, $default = null) {
        if (is_object($payload)) {
            return $payload->$key ?? $default;
        }
        if (is_array($payload)) {
            return $payload[$key] ?? $default;
        }
        return $default;
    }
}
