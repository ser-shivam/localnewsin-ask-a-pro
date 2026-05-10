<?php
/**
 * Stripe payment handler.
 *
 * Acts as the API gateway between the plugin and Stripe. Responsibilities:
 *   • Issue Stripe API calls (SDK first, REST fallback) for Checkout, Subscriptions,
 *     Invoices, Billing Portal, and Webhook signature verification.
 *   • Map Stripe Subscription payloads to local DB columns.
 *   • Sync the local subscription row from a Stripe payload.
 *   • Finalize a Checkout return so a single ledger row is recorded for it.
 *
 * Webhook event routing intentionally lives in {@see AAP_Stripe_Webhook}.
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class AAP_Stripe_Handler {
    
    /**
     * Plan slugs supported by the plugin.
     */
    const SUPPORTED_PLAN_TYPES = array('silver', 'gold', 'platinum');
    
    /**
     * Stripe statuses that mean "this subscription is over" — locally we mark them cancelled.
     */
    const STRIPE_TERMINAL_STATUSES = array('canceled', 'cancelled', 'unpaid', 'incomplete_expired');
    
    /**
     * Stripe statuses that cannot be self-resumed (need a fresh Checkout).
     */
    const STRIPE_NON_RESUMABLE_STATUSES = array('incomplete', 'paused');
    
    /**
     * Stripe REST API base.
     */
    const STRIPE_API_BASE = 'https://api.stripe.com/v1';
    
    /**
     * Stripe secret key (cached at construction).
     *
     * @var string
     */
    private $secret_key;
    
    /**
     * Whether the bundled Stripe PHP SDK has already been initialized.
     *
     * @var bool|null
     */
    private $sdk_ready = null;
    
    public function __construct() {
        $this->secret_key = (string) get_option('aap_stripe_secret_key', '');
    }
    
    // ------------------------------------------------------------------
    // SDK initialization & low-level HTTP helpers
    // ------------------------------------------------------------------
    
    /**
     * Lazy-load and configure the Stripe PHP SDK if available.
     *
     * @return bool True when the SDK is usable.
     */
    private function init_stripe() {
        if ($this->sdk_ready !== null) {
            return $this->sdk_ready;
        }
        
        if (empty($this->secret_key)) {
            $this->sdk_ready = false;
            return false;
        }
        
        if (!class_exists('Stripe\Stripe')) {
            $stripe_path = AAP_PLUGIN_DIR . 'vendor/stripe/stripe-php/init.php';
            if (file_exists($stripe_path)) {
                require_once $stripe_path;
            }
        }
        
        if (class_exists('Stripe\Stripe')) {
            \Stripe\Stripe::setApiKey($this->secret_key);
            $this->sdk_ready = true;
            return true;
        }
        
        $this->sdk_ready = false;
        return false;
    }
    
    /**
     * Issue a Stripe REST GET and return the decoded body.
     *
     * @param string $path    Endpoint path (e.g. /subscriptions/sub_…).
     * @param array  $args    Query args appended to the URL.
     * @param int    $timeout Request timeout in seconds.
     * @return array|false Decoded body on success, false on transport / HTTP / Stripe error.
     */
    private function api_get($path, array $args = array(), $timeout = 20) {
        if (empty($this->secret_key)) {
            return false;
        }
        
        $url = self::STRIPE_API_BASE . $path;
        if (!empty($args)) {
            $url = add_query_arg($args, $url);
        }
        
        $response = wp_remote_get($url, array(
            'headers' => array('Authorization' => 'Bearer ' . $this->secret_key),
            'timeout' => $timeout,
        ));
        
        return $this->parse_api_response($response, 'GET ' . $path);
    }
    
    /**
     * Issue a Stripe REST POST.
     *
     * @param string $path    Endpoint path.
     * @param array  $body    Form-encoded body.
     * @param int    $timeout Request timeout in seconds.
     * @return array|false Decoded body on success, false otherwise.
     */
    private function api_post($path, array $body, $timeout = 25) {
        if (empty($this->secret_key)) {
            return false;
        }
        
        $response = wp_remote_post(self::STRIPE_API_BASE . $path, array(
            'headers' => array(
                'Authorization' => 'Bearer ' . $this->secret_key,
                'Content-Type'  => 'application/x-www-form-urlencoded',
            ),
            'body'    => $body,
            'timeout' => $timeout,
        ));
        
        return $this->parse_api_response($response, 'POST ' . $path);
    }
    
    /**
     * Normalize a wp_remote_* response into either a decoded array or false.
     */
    private function parse_api_response($response, $context) {
        if (is_wp_error($response)) {
            $this->log_error('Stripe REST transport error: ' . $context, $response->get_error_message());
            return false;
        }
        
        $code = (int) wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);
        
        if ($code !== 200 || !is_array($body) || isset($body['error'])) {
            $msg = isset($body['error']['message']) ? (string) $body['error']['message'] : ('HTTP ' . $code);
            $this->log_error('Stripe REST error: ' . $context, $msg);
            return false;
        }
        
        return $body;
    }
    
    /**
     * Convert any thrown error / exception / message into a string for logs.
     */
    private function describe_error($error) {
        if (is_string($error) || is_numeric($error)) {
            return (string) $error;
        }
        if ($error instanceof Exception) {
            return get_class($error) . ': ' . $error->getMessage();
        }
        return wp_json_encode($error);
    }
    
    /**
     * Centralized error logging — both `error_log` (compat with WP_DEBUG) and the plugin logger.
     *
     * @param string $title   Human-readable title.
     * @param mixed  $error   Throwable / WP_Error / string / array.
     * @param array  $context Optional extra context.
     */
    private function log_error($title, $error = '', array $context = array()) {
        $message = $this->describe_error($error);
        error_log('AAP Stripe: ' . $title . ($message !== '' ? ' — ' . $message : ''));
        
        if (class_exists('AAP_Logger')) {
            AAP_Logger::maybe_log(
                'stripe',
                $title,
                array_merge(array('error' => $message !== '' ? $message : null), $context)
            );
        }
    }
    
    // ------------------------------------------------------------------
    // Checkout sessions
    // ------------------------------------------------------------------
    
    /**
     * Append the Stripe `{CHECKOUT_SESSION_ID}` placeholder so we can resync on return.
     */
    private function append_checkout_success_session_param($success_url) {
        if ($success_url === '' || strpos($success_url, '{CHECKOUT_SESSION_ID}') !== false) {
            return $success_url;
        }
        $glue = (strpos($success_url, '?') !== false) ? '&' : '?';
        return $success_url . $glue . 'aap_cs={CHECKOUT_SESSION_ID}';
    }
    
    /**
     * Create a Checkout Session for a recurring subscription plan.
     *
     * @param string      $plan_type          silver|gold|platinum.
     * @param string      $success_url        Hosted-mode: URL Stripe redirects to after payment.
     *                                        Embedded-mode: used as `return_url` (Stripe redirects
     *                                        the parent window here on completion). The same
     *                                        `{CHECKOUT_SESSION_ID}` placeholder applies.
     * @param string      $cancel_url         Hosted-mode only: URL Stripe redirects to on cancel.
     * @param array       $metadata           Top-level session metadata (subscriber_id, user_id, plan_type, …).
     * @param string|null $stripe_customer_id Optional existing Stripe Customer (cus_…) to reuse a payment profile.
     * @param string      $ui_mode            'embedded' (default — in-app modal) or 'hosted' (legacy redirect).
     * @return \Stripe\Checkout\Session|array|false  Embedded sessions include `client_secret`;
     *                                               hosted sessions include `url`.
     */
    public function create_checkout_session($plan_type, $success_url, $cancel_url, $metadata = array(), $stripe_customer_id = null, $ui_mode = 'embedded') {
        if (empty($this->secret_key)) {
            $this->log_error('create_checkout_session: secret key not configured');
            return false;
        }
        
        $plan = AAP_Subscription_Manager::get_plan_details($plan_type);
        if (!$plan) {
            $this->log_error('create_checkout_session: invalid plan_type', $plan_type);
            return false;
        }
        
        $ui_mode     = $ui_mode === 'hosted' ? 'hosted' : 'embedded';
        $return_url  = $this->append_checkout_success_session_param($success_url);
        
        $sub_metadata = array('plan_type' => $plan_type);
        if (!empty($metadata['subscriber_id'])) {
            $sub_metadata['subscriber_id'] = (string) $metadata['subscriber_id'];
        }
        if (!empty($metadata['user_id'])) {
            $sub_metadata['user_id'] = (string) $metadata['user_id'];
        }
        
        if ($this->init_stripe()) {
            try {
                $session_data = array(
                    'payment_method_types' => array('card'),
                    'mode'                 => 'subscription',
                    'line_items'           => array(array(
                        'price_data' => array(
                            'currency'     => 'usd',
                            'product_data' => array('name' => $plan['name']),
                            'unit_amount'  => (int) round((float) $plan['price'] * 100),
                            'recurring'    => array('interval' => 'month'),
                        ),
                        'quantity' => 1,
                    )),
                    'metadata'          => $metadata,
                    'subscription_data' => array('metadata' => $sub_metadata),
                );
                
                if ($ui_mode === 'embedded') {
                    $session_data['ui_mode']    = 'embedded';
                    $session_data['return_url'] = $return_url;
                } else {
                    $session_data['success_url'] = $return_url;
                    $session_data['cancel_url']  = $cancel_url;
                }
                
                if (!empty($stripe_customer_id)) {
                    $session_data['customer'] = $stripe_customer_id;
                }
                
                return \Stripe\Checkout\Session::create($session_data);
            } catch (Exception $e) {
                $this->log_error('create_checkout_session SDK error', $e);
                return false;
            }
        }
        
        return $this->create_subscription_checkout_session_via_rest($plan, $plan_type, $return_url, $cancel_url, $metadata, $stripe_customer_id, $ui_mode);
    }
    
    /**
     * REST fallback for {@see create_checkout_session()}.
     */
    private function create_subscription_checkout_session_via_rest($plan, $plan_type, $return_url, $cancel_url, $metadata, $stripe_customer_id, $ui_mode) {
        $body = array(
            'payment_method_types[]'                              => 'card',
            'mode'                                                => 'subscription',
            'line_items[0][price_data][currency]'                 => 'usd',
            'line_items[0][price_data][product_data][name]'       => $plan['name'],
            'line_items[0][price_data][unit_amount]'              => (string) (int) round((float) $plan['price'] * 100),
            'line_items[0][price_data][recurring][interval]'      => 'month',
            'line_items[0][quantity]'                             => 1,
            'subscription_data[metadata][plan_type]'              => $plan_type,
        );
        
        if ($ui_mode === 'embedded') {
            $body['ui_mode']    = 'embedded';
            $body['return_url'] = $return_url;
        } else {
            $body['success_url'] = $return_url;
            $body['cancel_url']  = $cancel_url;
        }
        
        if (!empty($metadata['subscriber_id'])) {
            $body['subscription_data[metadata][subscriber_id]'] = (string) $metadata['subscriber_id'];
        }
        if (!empty($metadata['user_id'])) {
            $body['subscription_data[metadata][user_id]'] = (string) $metadata['user_id'];
        }
        if (!empty($stripe_customer_id)) {
            $body['customer'] = $stripe_customer_id;
        }
        foreach ($metadata as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $body['metadata[' . sanitize_key((string) $key) . ']'] = (string) $value;
        }
        
        return $this->api_post('/checkout/sessions', $body, 30);
    }
    
    /**
     * Create a Checkout Session for a banner advertisement (one-time payment).
     *
     * @param string $banner_type top|right.
     * @param float  $amount      Total amount in dollars.
     * @param string $success_url Hosted-mode: URL Stripe redirects to after payment.
     *                            Embedded-mode: used as `return_url` (Stripe redirects the parent
     *                            window here on completion). The same `{CHECKOUT_SESSION_ID}`
     *                            placeholder applies.
     * @param string $cancel_url  Hosted-mode only: URL Stripe redirects to on cancel.
     * @param array  $metadata    Top-level session metadata (subscriber_id, place_id, banner_type, …).
     * @param string $ui_mode     'embedded' (default — in-app modal) or 'hosted' (legacy redirect).
     * @return \Stripe\Checkout\Session|array|false  Embedded sessions include `client_secret`;
     *                                               hosted sessions include `url`.
     */
    public function create_banner_checkout_session($banner_type, $amount, $success_url, $cancel_url, $metadata = array(), $ui_mode = 'embedded') {
        if (empty($this->secret_key)) {
            $this->log_error('create_banner_checkout_session: secret key not configured');
            return false;
        }
        
        $banner_names = array('top' => 'Top Banner', 'right' => 'Right Side Banner');
        $banner_name  = isset($banner_names[$banner_type]) ? $banner_names[$banner_type] : ucfirst((string) $banner_type);
        if ($banner_type === 'right' && isset($metadata['banner_position'])) {
            $banner_name .= ' Spot ' . $metadata['banner_position'];
        }
        $product_name = $banner_name . ' Advertisement';
        
        $ui_mode    = $ui_mode === 'hosted' ? 'hosted' : 'embedded';
        $return_url = $this->append_checkout_success_session_param($success_url);
        
        if ($this->init_stripe()) {
            try {
                $session_data = array(
                    'payment_method_types' => array('card'),
                    'mode'                 => 'payment',
                    'line_items'           => array(array(
                        'price_data' => array(
                            'currency'     => 'usd',
                            'product_data' => array('name' => $product_name),
                            'unit_amount'  => (int) round((float) $amount * 100),
                        ),
                        'quantity' => 1,
                    )),
                    'metadata'             => $metadata,
                );
                
                if ($ui_mode === 'embedded') {
                    $session_data['ui_mode']    = 'embedded';
                    $session_data['return_url'] = $return_url;
                } else {
                    $session_data['success_url'] = $return_url;
                    $session_data['cancel_url']  = $cancel_url;
                }
                
                return \Stripe\Checkout\Session::create($session_data);
            } catch (Exception $e) {
                $this->log_error('create_banner_checkout_session SDK error', $e);
                return false;
            }
        }
        
        $body = array(
            'payment_method_types[]'                          => 'card',
            'mode'                                            => 'payment',
            'line_items[0][price_data][currency]'             => 'usd',
            'line_items[0][price_data][product_data][name]'   => $product_name,
            'line_items[0][price_data][unit_amount]'          => (string) (int) round((float) $amount * 100),
            'line_items[0][quantity]'                         => 1,
        );
        
        if ($ui_mode === 'embedded') {
            $body['ui_mode']    = 'embedded';
            $body['return_url'] = $return_url;
        } else {
            $body['success_url'] = $return_url;
            $body['cancel_url']  = $cancel_url;
        }
        
        foreach ($metadata as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $body['metadata[' . sanitize_key((string) $key) . ']'] = (string) $value;
        }
        
        return $this->api_post('/checkout/sessions', $body, 30);
    }
    
    /**
     * Retrieve a Checkout Session payload as array.
     *
     * @param string $checkout_session_id cs_…
     * @return array|false
     */
    public function retrieve_checkout_session($checkout_session_id) {
        if (empty($this->secret_key) || empty($checkout_session_id)) {
            return false;
        }
        
        if ($this->init_stripe()) {
            try {
                return \Stripe\Checkout\Session::retrieve($checkout_session_id)->toArray();
            } catch (Exception $e) {
                $this->log_error('retrieve_checkout_session SDK error', $e, array('id' => $checkout_session_id));
                return false;
            }
        }
        
        return $this->api_get('/checkout/sessions/' . rawurlencode($checkout_session_id));
    }
    
    // ------------------------------------------------------------------
    // Subscription / Invoice retrieval
    // ------------------------------------------------------------------
    
    /**
     * Retrieve a Stripe Subscription (with items.data.price + latest_invoice expanded).
     *
     * @param string $stripe_subscription_id sub_…
     * @return array|false
     */
    public function retrieve_subscription($stripe_subscription_id) {
        if (empty($this->secret_key) || empty($stripe_subscription_id)) {
            return false;
        }
        
        if ($this->init_stripe()) {
            try {
                $sub = \Stripe\Subscription::retrieve(
                    $stripe_subscription_id,
                    array('expand' => array('items.data.price', 'latest_invoice'))
                );
                return $sub->toArray();
            } catch (Exception $e) {
                $this->log_error('retrieve_subscription SDK error', $e, array('id' => $stripe_subscription_id));
                return false;
            }
        }
        
        return $this->api_get(
            '/subscriptions/' . rawurlencode($stripe_subscription_id),
            array('expand' => array('items.data.price', 'latest_invoice'))
        );
    }
    
    /**
     * Retrieve a Stripe Invoice as array.
     *
     * @param string $invoice_id in_…
     * @return array|false
     */
    public function retrieve_invoice($invoice_id) {
        if (empty($this->secret_key) || empty($invoice_id) || strpos((string) $invoice_id, 'in_') !== 0) {
            return false;
        }
        
        if ($this->init_stripe()) {
            try {
                return \Stripe\Invoice::retrieve($invoice_id)->toArray();
            } catch (Exception $e) {
                $this->log_error('retrieve_invoice SDK error', $e, array('id' => $invoice_id));
                return false;
            }
        }
        
        return $this->api_get('/invoices/' . rawurlencode($invoice_id));
    }
    
    // ------------------------------------------------------------------
    // Subscription lifecycle (cancel / resume / proration upgrade / portal)
    // ------------------------------------------------------------------
    
    /**
     * Schedule cancellation at end of the current billing period (Netflix-style).
     *
     * @param string $stripe_subscription_id sub_…
     * @return array|false Updated subscription payload or false.
     */
    public function cancel_subscription_at_period_end($stripe_subscription_id) {
        return $this->update_subscription_cancel_flag($stripe_subscription_id, true);
    }
    
    /**
     * Undo a scheduled cancellation (resume auto-renew).
     *
     * @param string $stripe_subscription_id sub_…
     * @return array|false Updated subscription payload or false.
     */
    public function resume_subscription_at_period_end($stripe_subscription_id) {
        return $this->update_subscription_cancel_flag($stripe_subscription_id, false);
    }
    
    /**
     * Toggle the `cancel_at_period_end` flag on a Stripe Subscription.
     */
    private function update_subscription_cancel_flag($stripe_subscription_id, $cancel_at_period_end) {
        if (empty($this->secret_key) || empty($stripe_subscription_id)) {
            return false;
        }
        
        if ($this->init_stripe()) {
            try {
                $sub = \Stripe\Subscription::update(
                    $stripe_subscription_id,
                    array('cancel_at_period_end' => (bool) $cancel_at_period_end)
                );
                return $sub->toArray();
            } catch (Exception $e) {
                $this->log_error('update cancel_at_period_end SDK error', $e, array('id' => $stripe_subscription_id));
                return false;
            }
        }
        
        return $this->api_post(
            '/subscriptions/' . rawurlencode($stripe_subscription_id),
            array('cancel_at_period_end' => $cancel_at_period_end ? 'true' : 'false')
        );
    }
    
    /**
     * Stripe Customer Billing Portal — self-service for invoices, payment methods, cancellation.
     *
     * @param string $stripe_customer_id cus_…
     * @param string $return_url         URL to come back to.
     * @return array|false Session payload (includes .url) or false.
     */
    public function create_billing_portal_session($stripe_customer_id, $return_url) {
        if (empty($this->secret_key) || empty($stripe_customer_id) || empty($return_url)) {
            return false;
        }
        
        if ($this->init_stripe()) {
            try {
                $session = \Stripe\BillingPortal\Session::create(array(
                    'customer'   => $stripe_customer_id,
                    'return_url' => $return_url,
                ));
                return $session->toArray();
            } catch (Exception $e) {
                $this->log_error('create_billing_portal_session SDK error', $e);
                return false;
            }
        }
        
        return $this->api_post('/billing_portal/sessions', array(
            'customer'   => $stripe_customer_id,
            'return_url' => $return_url,
        ));
    }
    
    /**
     * Decide what to do when a member clicks "subscribe" again on the same tier.
     *
     * Returns one of:
     *   • `retrieve_failed`          — Stripe could not be reached.
     *   • `resumed`                  — auto-renew was off, now on (no charge).
     *   • `already_renewing`         — auto-renew was already on.
     *   • `needs_new_subscription`   — subscription has ended / cannot be self-resumed.
     *   • `resume_failed`            — Stripe rejected the resume.
     *
     * Syncs the WP subscription row whenever it returns a fresh subscription payload.
     *
     * @param string $stripe_subscription_id sub_…
     * @return array{outcome:string,subscription?:array,checkout_reason?:string,no_charge?:bool}
     */
    public function resolve_subscription_resume_or_restart($stripe_subscription_id) {
        $remote = $this->retrieve_subscription($stripe_subscription_id);
        if (!$remote || empty($remote['id'])) {
            return array('outcome' => 'retrieve_failed');
        }
        
        $stripe_status = strtolower((string) ($remote['status'] ?? ''));
        
        if (in_array($stripe_status, self::STRIPE_TERMINAL_STATUSES, true)) {
            return array(
                'outcome'         => 'needs_new_subscription',
                'checkout_reason' => 'subscription_ended',
                'subscription'    => $remote,
            );
        }
        
        if (in_array($stripe_status, self::STRIPE_NON_RESUMABLE_STATUSES, true)) {
            return array(
                'outcome'         => 'needs_new_subscription',
                'checkout_reason' => 'subscription_not_resumable',
                'subscription'    => $remote,
            );
        }
        
        if ($this->subscription_cancel_at_period_end_from_array($remote)) {
            $updated = $this->resume_subscription_at_period_end($stripe_subscription_id);
            if (!$updated) {
                return array('outcome' => 'resume_failed', 'subscription' => $remote);
            }
            $this->sync_wp_subscription_row_from_stripe($updated);
            return array(
                'outcome'      => 'resumed',
                'subscription' => $updated,
                'no_charge'    => true,
            );
        }
        
        $this->sync_wp_subscription_row_from_stripe($remote);
        return array('outcome' => 'already_renewing', 'subscription' => $remote);
    }
    
    /**
     * Compute the prorated amount Stripe will charge for an upgrade — without actually changing
     * the subscription. Used by the dashboard to show the user the exact dollar amount in the
     * confirm dialog before they authorize the charge.
     *
     * Calls Stripe's "upcoming invoice" preview with the prospective price swap and
     * `subscription_proration_behavior=always_invoice` (matches the real upgrade), then returns
     * the amount the user would owe today.
     *
     * @param string $stripe_subscription_id sub_…
     * @param string $plan_type              Target plan slug (`gold`, `platinum`, …).
     * @return array{
     *     success:bool,
     *     amount_due_cents?:int,
     *     currency?:string,
     *     plan_name?:string,
     *     plan_price?:float,
     *     message?:string,
     *     error_code?:string
     * }
     */
    public function preview_upgrade_proration($stripe_subscription_id, $plan_type) {
        if (empty($this->secret_key) || empty($stripe_subscription_id)) {
            return array(
                'success'    => false,
                'message'    => __('Stripe is not configured.', 'localnewsin-ask-a-pro'),
                'error_code' => 'stripe_not_configured',
            );
        }
        
        $plan = AAP_Subscription_Manager::get_plan_details($plan_type);
        if (!$plan) {
            return array(
                'success'    => false,
                'message'    => __('Invalid plan.', 'localnewsin-ask-a-pro'),
                'error_code' => 'invalid_plan',
            );
        }
        
        $plan_price_cents = (int) round((float) $plan['price'] * 100);
        $plan_name        = (string) $plan['name'];
        
        // Look up the existing subscription item we'll be swapping the price on.
        $sub = $this->retrieve_subscription($stripe_subscription_id);
        if (!is_array($sub) || empty($sub['items']['data'][0]['id'])) {
            return array(
                'success'    => false,
                'message'    => __('Could not load your subscription from Stripe.', 'localnewsin-ask-a-pro'),
                'error_code' => 'subscription_lookup_failed',
            );
        }
        
        $item_id = (string) $sub['items']['data'][0]['id'];
        
        // /invoices/upcoming refuses inline `price_data[product_data]` — it only accepts an existing
        // Product or Price reference. So we create a real Price first (with product_data so Stripe
        // also auto-creates the Product), then pass that Price by ID. Unused Prices are harmless;
        // Stripe doesn't bill for them and they don't surface in the customer's billing.
        $price_id = $this->create_or_get_plan_price($plan_name, $plan_price_cents);
        if ($price_id === '') {
            return array(
                'success'    => false,
                'message'    => __('Stripe could not prepare the new plan price.', 'localnewsin-ask-a-pro'),
                'error_code' => 'price_create_failed',
            );
        }
        
        // SDK-first; REST fallback. Both speak the same /invoices/upcoming endpoint.
        if ($this->init_stripe()) {
            try {
                $preview = \Stripe\Invoice::upcoming(array(
                    'subscription'                    => $stripe_subscription_id,
                    'subscription_items'              => array(array(
                        'id'    => $item_id,
                        'price' => $price_id,
                    )),
                    'subscription_proration_behavior' => 'always_invoice',
                ));
                $preview_array = $preview->toArray();
            } catch (Exception $e) {
                $this->log_error('preview_upgrade_proration SDK error', $e, array(
                    'stripe_subscription_id' => $stripe_subscription_id,
                    'plan_type'              => $plan_type,
                ));
                return array(
                    'success'    => false,
                    'message'    => __('Stripe could not calculate the prorated amount. Please try again.', 'localnewsin-ask-a-pro'),
                    'error_code' => 'preview_sdk_error',
                );
            }
        } else {
            $args = array(
                'subscription'                    => $stripe_subscription_id,
                'subscription_items'              => array(array(
                    'id'    => $item_id,
                    'price' => $price_id,
                )),
                'subscription_proration_behavior' => 'always_invoice',
            );
            $preview_array = $this->api_get('/invoices/upcoming', $args);
            if (!is_array($preview_array)) {
                return array(
                    'success'    => false,
                    'message'    => __('Stripe could not calculate the prorated amount. Please try again.', 'localnewsin-ask-a-pro'),
                    'error_code' => 'preview_rest_error',
                );
            }
        }
        
        // amount_due is what the customer owes today (positive integer in cents). Stripe may also
        // hand back amount_remaining; both should agree for a same-cycle upgrade.
        $amount_due_cents = isset($preview_array['amount_due'])
            ? (int) $preview_array['amount_due']
            : (isset($preview_array['amount_remaining']) ? (int) $preview_array['amount_remaining'] : 0);
        
        $currency = isset($preview_array['currency']) ? strtoupper((string) $preview_array['currency']) : 'USD';
        
        AAP_Logger::maybe_log('stripe', 'Proration upgrade preview', array(
            'stripe_subscription_id' => $stripe_subscription_id,
            'plan_type'              => $plan_type,
            'amount_due_cents'       => $amount_due_cents,
            'currency'               => $currency,
        ));
        
        return array(
            'success'          => true,
            'amount_due_cents' => $amount_due_cents,
            'currency'         => $currency,
            'plan_name'        => $plan_name,
            'plan_price'       => (float) $plan['price'],
        );
    }
    
    /**
     * Create a Stripe Price (and Product) for the given plan tier. Used by the upgrade preview so
     * we can pass a real `price` ID to /invoices/upcoming (which doesn't accept inline product_data).
     *
     * Note: orphan Prices accumulate in Stripe over time but are billing-neutral — Stripe never
     * charges for unused Prices. If this becomes noisy in the dashboard we can cache Price IDs
     * per (plan_name, unit_amount) in WP options.
     *
     * @param string $plan_name        Display name (e.g. "Ask A Pro - Basic FAQ Gold Plan").
     * @param int    $plan_price_cents Plan amount in cents.
     * @return string Price ID, or empty string on failure.
     */
    private function create_or_get_plan_price($plan_name, $plan_price_cents) {
        $plan_price_cents = (int) $plan_price_cents;
        if ($plan_price_cents <= 0) {
            return '';
        }
        
        if ($this->init_stripe()) {
            try {
                $price = \Stripe\Price::create(array(
                    'currency'     => 'usd',
                    'unit_amount'  => $plan_price_cents,
                    'recurring'    => array('interval' => 'month'),
                    'product_data' => array('name' => (string) $plan_name),
                ));
                return isset($price->id) ? (string) $price->id : '';
            } catch (Exception $e) {
                $this->log_error('create_or_get_plan_price SDK error', $e, array(
                    'plan_name'  => (string) $plan_name,
                    'unit_amount'=> $plan_price_cents,
                ));
                return '';
            }
        }
        
        $price = $this->api_post('/prices', array(
            'currency'              => 'usd',
            'unit_amount'           => (string) $plan_price_cents,
            'recurring[interval]'   => 'month',
            'product_data[name]'    => (string) $plan_name,
        ));
        
        return (is_array($price) && !empty($price['id'])) ? (string) $price['id'] : '';
    }
    
    /**
     * Mid-cycle plan upgrade with proration (fair billing).
     *
     * Uses Stripe's `always_invoice` proration so the customer's saved card is charged immediately
     * for the prorated difference (and credited for unused time on the old plan). Combined with
     * `error_if_incomplete`, a card decline / 3DS challenge surfaces as an error and Stripe rolls
     * the subscription back atomically — we never end up with a half-upgraded subscription.
     *
     * @param string $stripe_subscription_id sub_…
     * @param string $plan_type              Target plan slug.
     * @param array  $metadata_extra         Additional metadata to merge onto the subscription.
     * @return array{
     *     success:bool,
     *     subscription?:array,
     *     invoice?:array,
     *     message?:string,
     *     error_code?:string
     * }
     */
    public function upgrade_subscription_with_proration($stripe_subscription_id, $plan_type, $metadata_extra = array()) {
        if (empty($this->secret_key) || empty($stripe_subscription_id)) {
            return array(
                'success' => false,
                'message' => __('Stripe is not configured.', 'localnewsin-ask-a-pro'),
            );
        }
        
        $plan = AAP_Subscription_Manager::get_plan_details($plan_type);
        if (!$plan) {
            return array('success' => false, 'message' => __('Invalid plan.', 'localnewsin-ask-a-pro'));
        }
        
        if ($this->init_stripe()) {
            return $this->upgrade_subscription_with_proration_via_sdk($stripe_subscription_id, $plan, $plan_type, $metadata_extra);
        }
        return $this->upgrade_subscription_with_proration_via_rest($stripe_subscription_id, $plan, $plan_type, $metadata_extra);
    }
    
    /**
     * SDK implementation of {@see upgrade_subscription_with_proration()}.
     */
    private function upgrade_subscription_with_proration_via_sdk($stripe_subscription_id, array $plan, $plan_type, array $metadata_extra) {
        try {
            $sub = \Stripe\Subscription::retrieve($stripe_subscription_id);
            
            if (empty($sub->items->data[0])) {
                return array(
                    'success' => false,
                    'message' => __('This subscription cannot be upgraded automatically. Contact support.', 'localnewsin-ask-a-pro'),
                );
            }
            
            $price = \Stripe\Price::create(array(
                'currency'     => 'usd',
                'unit_amount'  => (int) round((float) $plan['price'] * 100),
                'recurring'    => array('interval' => 'month'),
                'product_data' => array('name' => $plan['name']),
            ));
            
            $existing_meta = array();
            if ($sub->metadata) {
                foreach ($sub->metadata as $k => $v) {
                    $existing_meta[(string) $k] = (string) $v;
                }
            }
            $meta = $this->merge_subscription_metadata($plan_type, $metadata_extra, $existing_meta);
            
            $updated = \Stripe\Subscription::update(
                $stripe_subscription_id,
                array(
                    'items'              => array(array(
                        'id'    => $sub->items->data[0]->id,
                        'price' => $price->id,
                    )),
                    'proration_behavior' => 'always_invoice',
                    'payment_behavior'   => 'error_if_incomplete',
                    'metadata'           => $meta,
                    'expand'             => array('latest_invoice'),
                )
            );
            
            $updated_array = $updated->toArray();
            $invoice_array = $this->extract_expanded_invoice($updated_array);
            
            AAP_Logger::maybe_log('stripe', 'Proration upgrade succeeded (SDK)', array(
                'stripe_subscription_id' => $stripe_subscription_id,
                'plan_type'              => $plan_type,
                'invoice_id'             => isset($invoice_array['id']) ? (string) $invoice_array['id'] : '',
                'amount_paid_cents'      => isset($invoice_array['amount_paid']) ? (int) $invoice_array['amount_paid'] : 0,
            ));
            
            return array(
                'success'      => true,
                'subscription' => $updated_array,
                'invoice'      => $invoice_array,
            );
        } catch (\Stripe\Exception\ApiErrorException $e) {
            return $this->build_upgrade_error_response($e, $stripe_subscription_id, $plan_type);
        } catch (Exception $e) {
            $this->log_error('Proration upgrade exception', $e, array(
                'stripe_subscription_id' => $stripe_subscription_id,
                'plan_type'              => $plan_type,
            ));
            return array(
                'success'    => false,
                'message'    => __('Payment provider error. Please try again.', 'localnewsin-ask-a-pro'),
                'error_code' => 'provider_exception',
            );
        }
    }
    
    /**
     * REST implementation of {@see upgrade_subscription_with_proration()}.
     */
    private function upgrade_subscription_with_proration_via_rest($stripe_subscription_id, array $plan, $plan_type, array $metadata_extra) {
        $sub = $this->api_get('/subscriptions/' . rawurlencode($stripe_subscription_id));
        if (!$sub) {
            return array('success' => false, 'message' => __('Could not load subscription from Stripe.', 'localnewsin-ask-a-pro'));
        }
        
        if (empty($sub['items']['data'][0]['id'])) {
            return array(
                'success' => false,
                'message' => __('This subscription cannot be upgraded automatically.', 'localnewsin-ask-a-pro'),
            );
        }
        
        $price = $this->api_post('/prices', array(
            'currency'              => 'usd',
            'unit_amount'           => (string) (int) round((float) $plan['price'] * 100),
            'recurring[interval]'   => 'month',
            'product_data[name]'    => $plan['name'],
        ));
        
        if (!$price || empty($price['id'])) {
            return array('success' => false, 'message' => __('Stripe price error.', 'localnewsin-ask-a-pro'));
        }
        
        $existing_meta = isset($sub['metadata']) && is_array($sub['metadata']) ? $sub['metadata'] : array();
        $meta = $this->merge_subscription_metadata($plan_type, $metadata_extra, $existing_meta);
        
        $body = array(
            'items[0][id]'       => $sub['items']['data'][0]['id'],
            'items[0][price]'    => $price['id'],
            'proration_behavior' => 'always_invoice',
            'payment_behavior'   => 'error_if_incomplete',
            'expand[0]'          => 'latest_invoice',
        );
        foreach ($meta as $k => $v) {
            $body['metadata[' . $k . ']'] = (string) $v;
        }
        
        $updated = $this->api_post('/subscriptions/' . rawurlencode($stripe_subscription_id), $body, 30);
        
        if (!$updated) {
            AAP_Logger::maybe_log('stripe', 'Proration upgrade failed (REST)', array(
                'stripe_subscription_id' => $stripe_subscription_id,
                'plan_type'              => $plan_type,
            ));
            return array(
                'success'    => false,
                'message'    => __('Your card was declined or could not be charged for the upgrade. Open the billing portal to update your payment method, then try again.', 'localnewsin-ask-a-pro'),
                'error_code' => 'rest_update_failed',
            );
        }
        
        $invoice_array = $this->extract_expanded_invoice($updated);
        
        AAP_Logger::maybe_log('stripe', 'Proration upgrade succeeded (REST)', array(
            'stripe_subscription_id' => $stripe_subscription_id,
            'plan_type'              => $plan_type,
            'invoice_id'             => isset($invoice_array['id']) ? (string) $invoice_array['id'] : '',
            'amount_paid_cents'      => isset($invoice_array['amount_paid']) ? (int) $invoice_array['amount_paid'] : 0,
        ));
        
        return array(
            'success'      => true,
            'subscription' => $updated,
            'invoice'      => $invoice_array,
        );
    }
    
    /**
     * Pull the expanded latest_invoice array from a subscription payload, or fetch it if Stripe
     * returned just an `in_…` reference instead of the expanded object.
     *
     * @param array $subscription_array Stripe Subscription as array (after update).
     * @return array Empty array when no invoice could be resolved.
     */
    private function extract_expanded_invoice(array $subscription_array) {
        $li = $subscription_array['latest_invoice'] ?? null;
        if (is_array($li) && !empty($li['id'])) {
            return $li;
        }
        if (is_string($li) && strpos($li, 'in_') === 0) {
            $fetched = $this->retrieve_invoice($li);
            return is_array($fetched) ? $fetched : array();
        }
        return array();
    }
    
    /**
     * Translate a Stripe API error from a failed Subscription.update into the response we hand
     * back to the caller, with a user-facing message that explains the next step.
     */
    private function build_upgrade_error_response(\Stripe\Exception\ApiErrorException $e, $stripe_subscription_id, $plan_type) {
        $stripe_code = '';
        $stripe_msg  = $e->getMessage();
        $decline_code = '';
        
        if (method_exists($e, 'getError')) {
            $err = $e->getError();
            if (is_object($err)) {
                if (!empty($err->code)) {
                    $stripe_code = (string) $err->code;
                }
                if (!empty($err->decline_code)) {
                    $decline_code = (string) $err->decline_code;
                }
                if (!empty($err->message)) {
                    $stripe_msg = (string) $err->message;
                }
            }
        }
        
        $this->log_error('Proration upgrade API error', $stripe_msg, array(
            'stripe_subscription_id' => $stripe_subscription_id,
            'plan_type'              => $plan_type,
            'stripe_code'            => $stripe_code,
            'decline_code'           => $decline_code,
        ));
        
        return array(
            'success'      => false,
            'message'      => $this->user_friendly_upgrade_error($stripe_code, $stripe_msg),
            'error_code'   => $stripe_code !== '' ? $stripe_code : 'stripe_api_error',
            'decline_code' => $decline_code,
        );
    }
    
    /**
     * Map well-known Stripe error codes to a clear next step. Falls back to the raw Stripe message
     * when the code is unknown so we never silently swallow useful detail.
     */
    private function user_friendly_upgrade_error($stripe_code, $stripe_message) {
        $portal_hint = __('Open the billing portal to update your payment method, then try the upgrade again.', 'localnewsin-ask-a-pro');
        
        switch ($stripe_code) {
            case 'card_declined':
                return __('Your card was declined.', 'localnewsin-ask-a-pro') . ' ' . $portal_hint;
            case 'expired_card':
                return __('Your card on file has expired.', 'localnewsin-ask-a-pro') . ' ' . $portal_hint;
            case 'incorrect_cvc':
                return __('Your card was rejected (CVC mismatch).', 'localnewsin-ask-a-pro') . ' ' . $portal_hint;
            case 'insufficient_funds':
                return __('Your card was declined for insufficient funds.', 'localnewsin-ask-a-pro') . ' ' . $portal_hint;
            case 'authentication_required':
                return __('Your card needs additional authentication before we can charge it.', 'localnewsin-ask-a-pro') . ' ' . $portal_hint;
            case 'processing_error':
                return __('Stripe could not process your card. Please try again in a moment.', 'localnewsin-ask-a-pro');
        }
        
        return $stripe_message !== ''
            ? $stripe_message
            : (__('Stripe could not complete the upgrade.', 'localnewsin-ask-a-pro') . ' ' . $portal_hint);
    }
    
    /**
     * Build the Stripe Subscription metadata for an upgrade — keeps existing keys, overwrites plan_type.
     */
    private function merge_subscription_metadata($plan_type, array $metadata_extra, array $existing_meta) {
        $meta = array('plan_type' => sanitize_text_field((string) $plan_type));
        foreach ($metadata_extra as $k => $v) {
            if ($v === null || $v === '') {
                continue;
            }
            $meta[sanitize_key((string) $k)] = (string) $v;
        }
        foreach ($existing_meta as $k => $v) {
            $key = sanitize_key((string) $k);
            if (!isset($meta[$key])) {
                $meta[$key] = (string) $v;
            }
        }
        return $meta;
    }
    
    /**
     * Record a transaction row after a proration upgrade succeeds (does not rely on webhooks).
     *
     * Caller may pass either a fresh Stripe Subscription array (with `latest_invoice` present) or
     * the new invoice array directly. Either way we only write a row when the invoice is genuinely
     * fresh and paid — i.e. created during this upgrade, not the original first-of-period invoice
     * from a month ago. Webhook `invoice.payment_succeeded` is deduped via stripe_invoice_id.
     *
     * @param int   $subscriber_id
     * @param int   $subscription_db_id
     * @param string $plan_type
     * @param array $stripe_subscription_array Stripe Subscription array, OR an array containing
     *                                         a top-level `invoice` key with the invoice array.
     * @return int|false WP transaction id on insert, false otherwise.
     */
    public function record_proration_upgrade_transaction($subscriber_id, $subscription_db_id, $plan_type, array $stripe_subscription_array) {
        $subscriber_id      = (int) $subscriber_id;
        $subscription_db_id = (int) $subscription_db_id;
        $plan_type          = sanitize_text_field((string) $plan_type);
        
        if ($subscriber_id <= 0 || $subscription_db_id <= 0 || !in_array($plan_type, self::SUPPORTED_PLAN_TYPES, true)) {
            return false;
        }
        
        $invoice = $this->resolve_proration_invoice_for_record($stripe_subscription_array);
        if (!$invoice || empty($invoice['id'])) {
            return false;
        }
        
        $invoice_id  = (string) $invoice['id'];
        $status      = isset($invoice['status']) ? strtolower((string) $invoice['status']) : '';
        $amount_paid = isset($invoice['amount_paid']) ? (int) $invoice['amount_paid'] : 0;
        $created_ts  = isset($invoice['created']) ? (int) $invoice['created'] : 0;
        
        // Only record when Stripe actually pulled money for this upgrade. With `always_invoice`
        // the new invoice is created+paid during the same Subscription.update call, so a fresh
        // `paid` status with positive amount is the signature we want. Anything else (the old
        // first-of-period invoice that lingers as `latest_invoice` under `create_prorations`,
        // or an `open` / `draft` invoice) must NOT spawn a ledger row.
        if ($status !== 'paid' || $amount_paid <= 0) {
            AAP_Logger::maybe_log('stripe', 'Skipped proration upgrade ledger insert (invoice not freshly paid)', array(
                'subscriber_id'     => $subscriber_id,
                'stripe_invoice_id' => $invoice_id,
                'invoice_status'    => $status,
                'amount_paid_cents' => $amount_paid,
            ));
            return false;
        }
        
        // Defensive: make sure the invoice was actually created in this upgrade flow (last 30 min).
        if ($created_ts > 0 && (time() - $created_ts) > 1800) {
            AAP_Logger::maybe_log('stripe', 'Skipped proration upgrade ledger insert (invoice older than 30 minutes)', array(
                'subscriber_id'     => $subscriber_id,
                'stripe_invoice_id' => $invoice_id,
                'invoice_created'   => $created_ts,
            ));
            return false;
        }
        
        $plan        = AAP_Subscription_Manager::get_plan_details($plan_type);
        $plan_label  = $plan ? $plan['name'] : ucfirst($plan_type);
        $amount      = round($amount_paid / 100, 2);
        $description = sprintf(
            /* translators: %s: plan name */
            __('Prorated plan upgrade (%s)', 'localnewsin-ask-a-pro'),
            $plan_label
        );
        
        $payment_intent = '';
        if (!empty($invoice['payment_intent'])) {
            $pi = $invoice['payment_intent'];
            if (is_string($pi) && strpos($pi, 'pi_') === 0) {
                $payment_intent = $pi;
            } elseif (is_array($pi) && !empty($pi['id'])) {
                $payment_intent = (string) $pi['id'];
            }
        }
        
        $txn_manager = new AAP_Transaction_Manager();
        $txn_id = $txn_manager->record_subscription_renewal(
            $subscriber_id,
            $subscription_db_id,
            $plan_type,
            $amount,
            $invoice_id,
            $description,
            $payment_intent,
            true
        );
        
        if ($txn_id) {
            AAP_Logger::maybe_log('stripe', 'Recorded proration upgrade transaction row', array(
                'wp_transaction_id' => $txn_id,
                'subscriber_id'     => $subscriber_id,
                'stripe_invoice_id' => $invoice_id,
                'amount'            => $amount,
                'plan_type'         => $plan_type,
            ));
        }
        return $txn_id;
    }
    
    /**
     * Resolve the invoice array used for proration ledger writes — accepts either an upgrade
     * result with a top-level `invoice`, or a Stripe Subscription with `latest_invoice`.
     */
    private function resolve_proration_invoice_for_record(array $payload) {
        if (!empty($payload['invoice']) && is_array($payload['invoice']) && !empty($payload['invoice']['id'])) {
            return $payload['invoice'];
        }
        
        $li = $payload['latest_invoice'] ?? null;
        if (is_array($li) && !empty($li['id'])) {
            return $li;
        }
        
        $invoice_id = $this->extract_invoice_id($payload);
        if ($invoice_id === '') {
            return null;
        }
        
        $fetched = $this->retrieve_invoice($invoice_id);
        return is_array($fetched) ? $fetched : null;
    }
    
    /**
     * Pull the latest_invoice id (in_…) from a Stripe Subscription payload (string or expanded object).
     */
    private function extract_invoice_id(array $stripe_subscription) {
        $ref = isset($stripe_subscription['latest_invoice']) ? $stripe_subscription['latest_invoice'] : null;
        if (is_string($ref) && strpos($ref, 'in_') === 0) {
            return $ref;
        }
        if (is_array($ref) && !empty($ref['id'])) {
            return (string) $ref['id'];
        }
        return '';
    }
    
    // ------------------------------------------------------------------
    // Mapping (Stripe → WP) — pure transformations
    // ------------------------------------------------------------------
    
    /**
     * Normalize a Stripe Subscription's cancel_at_period_end flag from arbitrary payloads.
     */
    private function subscription_cancel_at_period_end_from_array(array $subscription) {
        if (!array_key_exists('cancel_at_period_end', $subscription)) {
            return false;
        }
        $v = $subscription['cancel_at_period_end'];
        return ($v === true || $v === 1 || $v === '1' || $v === 'true' || $v === 'TRUE');
    }
    
    /**
     * Map a Stripe Subscription object/array to wp_ask_a_pro_subscriptions column updates.
     *
     * Netflix-style: cancel_at_period_end keeps Stripe status "active" until period ends; locally
     * we store status "cancelled" to mean "won't renew, access until expires_at".
     *
     * @param object|array $subscription Stripe Subscription.
     * @return array Update payload accepted by AAP_Subscription_Manager::update_subscription_from_stripe().
     */
    public function map_stripe_subscription_to_wp_updates($subscription) {
        $status               = is_object($subscription) ? $subscription->status : ($subscription['status'] ?? '');
        $cancel_at_period_end = is_object($subscription)
            ? !empty($subscription->cancel_at_period_end)
            : !empty($subscription['cancel_at_period_end']);
        
        $cpe = is_object($subscription)
            ? ($subscription->current_period_end ?? null)
            : ($subscription['current_period_end'] ?? null);
        
        $stripe_status = strtolower((string) $status);
        $updates = array();
        
        if ($cpe) {
            $updates['expires_at'] = date('Y-m-d H:i:s', (int) $cpe);
        }
        
        if (in_array($stripe_status, self::STRIPE_TERMINAL_STATUSES, true)) {
            $updates['status'] = 'cancelled';
        } elseif ($stripe_status === 'past_due') {
            $updates['status'] = 'past_due';
        } elseif (in_array($stripe_status, self::STRIPE_NON_RESUMABLE_STATUSES, true)) {
            $updates['status'] = 'incomplete';
        } elseif ($cancel_at_period_end) {
            $updates['status'] = 'cancelled';
        } else {
            $updates['status']             = 'active';
            $updates['clear_cancelled_at'] = true;
        }
        
        return $this->append_subscription_metadata_plan_updates($subscription, $updates);
    }
    
    /**
     * Infer plan slug from a Stripe Subscription's first recurring price (cents-matched).
     *
     * @param object|array $subscription
     * @return string|null silver|gold|platinum, or null when ambiguous/unknown.
     */
    public function infer_plan_type_from_subscription_line_item($subscription) {
        $price = null;
        
        if (is_object($subscription)) {
            if (!empty($subscription->items->data[0]->price)) {
                $price = $subscription->items->data[0]->price;
            }
        } elseif (is_array($subscription) && !empty($subscription['items']['data'][0]['price'])) {
            $price = $subscription['items']['data'][0]['price'];
        }
        
        if ($price === null || $price === '') {
            return null;
        }
        
        $unit_amount = null;
        $currency    = 'usd';
        
        if (is_object($price)) {
            $unit_amount = isset($price->unit_amount) ? (int) $price->unit_amount : null;
            if (!empty($price->currency)) {
                $currency = strtolower((string) $price->currency);
            }
        } elseif (is_array($price)) {
            if (isset($price['unit_amount'])) {
                $unit_amount = (int) $price['unit_amount'];
            }
            if (!empty($price['currency'])) {
                $currency = strtolower((string) $price['currency']);
            }
        } elseif (is_string($price) && strpos($price, 'price_') === 0) {
            // Need expanded items.data.price; caller should request it. Avoid extra HTTP here.
            return null;
        }
        
        if ($unit_amount === null || $unit_amount <= 0 || $currency !== 'usd') {
            return null;
        }
        
        $match = null;
        foreach (self::SUPPORTED_PLAN_TYPES as $slug) {
            $pd = AAP_Subscription_Manager::get_plan_details($slug);
            if (!$pd || !isset($pd['price'])) {
                continue;
            }
            $cents = (int) round((float) $pd['price'] * 100);
            if ($cents !== $unit_amount) {
                continue;
            }
            if ($match !== null && $match !== $slug) {
                return null;
            }
            $match = $slug;
        }
        
        return $match;
    }
    
    /**
     * Resolve plan slug for WP from Stripe subscription (metadata preferred, else recurring price).
     *
     * @param object|array $subscription
     * @return string Empty string when unknown.
     */
    public function get_subscription_plan_type_for_wp($subscription) {
        $meta = is_object($subscription) ? ($subscription->metadata ?? null) : ($subscription['metadata'] ?? null);
        
        if ($meta !== null) {
            $plan_type = null;
            if (is_object($meta) && isset($meta->plan_type)) {
                $plan_type = $meta->plan_type;
            } elseif (is_array($meta) && isset($meta['plan_type'])) {
                $plan_type = $meta['plan_type'];
            }
            if ($plan_type !== null && $plan_type !== '') {
                $plan_type = sanitize_text_field((string) $plan_type);
                if (in_array($plan_type, self::SUPPORTED_PLAN_TYPES, true)) {
                    return $plan_type;
                }
            }
        }
        
        $inferred = $this->infer_plan_type_from_subscription_line_item($subscription);
        return $inferred !== null ? $inferred : '';
    }
    
    /**
     * Ensure a Stripe Subscription array carries plan_type metadata (mutates in place).
     */
    public function ensure_subscription_array_plan_metadata(array &$subscription, $plan_type) {
        $plan_type = sanitize_text_field((string) $plan_type);
        if (!in_array($plan_type, self::SUPPORTED_PLAN_TYPES, true)) {
            return;
        }
        if (!isset($subscription['metadata']) || !is_array($subscription['metadata'])) {
            $subscription['metadata'] = array();
        }
        if (empty($subscription['metadata']['plan_type'])) {
            $subscription['metadata']['plan_type'] = $plan_type;
        }
    }
    
    /**
     * Merge plan_type / amount from Stripe metadata into the WP update payload.
     */
    private function append_subscription_metadata_plan_updates($subscription, array $updates) {
        $plan_type = $this->get_subscription_plan_type_for_wp($subscription);
        if ($plan_type === '') {
            return $updates;
        }
        
        $updates['plan_type'] = $plan_type;
        $pd = AAP_Subscription_Manager::get_plan_details($plan_type);
        if ($pd && isset($pd['price'])) {
            $updates['amount'] = round((float) $pd['price'], 2);
        }
        return $updates;
    }
    
    // ------------------------------------------------------------------
    // WP sync from Stripe
    // ------------------------------------------------------------------
    
    /**
     * Sync wp_ask_a_pro_subscriptions row from a Stripe subscription payload.
     *
     * @param object|array $stripe_subscription    Stripe Subscription (object or array).
     * @param int|null     $fallback_subscriber_id Used when Stripe minted a brand-new sub_ id and we
     *                                             need to attach it to the subscriber's active WP row.
     * @return bool True when a WP row exists for this Stripe subscription id after the operation.
     */
    public function sync_wp_subscription_row_from_stripe($stripe_subscription, $fallback_subscriber_id = null) {
        global $wpdb;
        
        $sid = is_object($stripe_subscription)
            ? $stripe_subscription->id
            : ($stripe_subscription['id'] ?? '');
        
        if (empty($sid)) {
            return false;
        }
        
        $updates = $this->map_stripe_subscription_to_wp_updates($stripe_subscription);
        
        $subscription_manager = new AAP_Subscription_Manager();
        $fallback = ($fallback_subscriber_id !== null && (int) $fallback_subscriber_id > 0) ? (int) $fallback_subscriber_id : null;
        $result = $subscription_manager->update_subscription_from_stripe($sid, $updates, $fallback);
        
        if ($result === false) {
            return false;
        }
        
        $linked = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}ask_a_pro_subscriptions WHERE stripe_subscription_id = %s LIMIT 1",
            $sid
        ));
        
        if (empty($linked)) {
            return false;
        }
        
        if (!empty($updates['plan_type'])) {
            $row = $wpdb->get_row($wpdb->prepare(
                "SELECT subscriber_id FROM {$wpdb->prefix}ask_a_pro_subscriptions WHERE stripe_subscription_id = %s LIMIT 1",
                $sid
            ));
            if ($row && !empty($row->subscriber_id)) {
                $subscription_manager->update_plan_features((int) $row->subscriber_id, $updates['plan_type']);
                do_action('aap_subscription_activated', (int) $row->subscriber_id, $updates['plan_type']);
            }
        }
        
        return true;
    }
    
    // ------------------------------------------------------------------
    // Checkout finalizer — single source of truth for first-time ledger entries
    // ------------------------------------------------------------------
    
    /**
     * After a successful Checkout (return URL or webhook), reconcile WP state with Stripe:
     *   1. Retrieve the Checkout Session.
     *   2. Confirm it is a subscription session and (optionally) belongs to the expected subscriber.
     *   3. Resolve the Stripe Subscription, ensure plan_type metadata is set.
     *   4. Sync the WP subscription row, creating it on first run if needed.
     *   5. Record the ledger row exactly once (deduped by Checkout Session id, or merged into a
     *      partial row created earlier by another path).
     *
     * @param string   $checkout_session_id    cs_… (Stripe substitutes the `{CHECKOUT_SESSION_ID}` placeholder).
     * @param int|null $expected_subscriber_id Optional: must match `metadata.subscriber_id` on the session.
     * @return bool True when the WP row is in sync after this run.
     */
    public function finalize_subscription_from_checkout_session($checkout_session_id, $expected_subscriber_id = null) {
        if (empty($checkout_session_id) || empty($this->secret_key)) {
            AAP_Logger::maybe_log('checkout', 'finalize: missing session id or Stripe secret', array(
                'expected_subscriber_id' => $expected_subscriber_id,
            ));
            return false;
        }
        
        $session = $this->retrieve_checkout_session($checkout_session_id);
        if (!$session || empty($session['id'])) {
            AAP_Logger::maybe_log('checkout', 'finalize: could not retrieve Checkout Session', array(
                'checkout_session_id'    => $checkout_session_id,
                'expected_subscriber_id' => $expected_subscriber_id,
            ));
            return false;
        }
        
        if (isset($session['mode']) && $session['mode'] !== 'subscription') {
            AAP_Logger::maybe_log('checkout', 'finalize: session mode is not subscription', array(
                'checkout_session_id' => $checkout_session_id,
                'mode'                => (string) $session['mode'],
            ));
            return false;
        }
        
        $meta     = isset($session['metadata']) && is_array($session['metadata']) ? $session['metadata'] : array();
        $meta_sub = isset($meta['subscriber_id']) ? (int) $meta['subscriber_id'] : 0;
        
        if ($expected_subscriber_id !== null && (int) $expected_subscriber_id > 0 && $meta_sub !== (int) $expected_subscriber_id) {
            $this->log_error('finalize: subscriber_id mismatch (session metadata vs return URL)', '', array(
                'checkout_session_id'    => $checkout_session_id,
                'metadata_subscriber_id' => $meta_sub,
                'expected_subscriber_id' => (int) $expected_subscriber_id,
            ));
            AAP_Logger::maybe_log('checkout', 'finalize: subscriber_id mismatch (session vs URL)', array(
                'checkout_session_id'    => $checkout_session_id,
                'metadata_subscriber_id' => $meta_sub,
                'expected_subscriber_id' => (int) $expected_subscriber_id,
            ));
            return false;
        }
        
        $stripe_sub = $this->resolve_subscription_from_session($session);
        if (!$stripe_sub) {
            return false;
        }
        
        $session_plan = $this->resolve_session_plan_type($session, $meta, $stripe_sub);
        $fallback_sid = $meta_sub > 0 ? $meta_sub : ((int) $expected_subscriber_id > 0 ? (int) $expected_subscriber_id : null);
        
        list($sync_ok, $recovered) = $this->sync_or_recover_subscription_row($session, $stripe_sub, $session_plan, $fallback_sid);
        
        if ($sync_ok) {
            $this->record_transaction_from_checkout_completion($session, $stripe_sub, (int) ($fallback_sid ?: 0));
            AAP_Logger::maybe_log(
                'checkout',
                $recovered
                    ? 'finalize: WP subscription linked after creating subscription row from Checkout'
                    : 'finalize: WP subscription synced from Checkout return',
                array(
                    'checkout_session_id'        => $checkout_session_id,
                    'stripe_subscription_id'     => $stripe_sub['id'],
                    'plan_type'                  => $session_plan,
                    'subscriber_id_from_session' => $meta_sub,
                )
            );
            return true;
        }
        
        AAP_Logger::maybe_log('checkout', 'finalize: WP sync failed after recovery', array(
            'checkout_session_id'    => $checkout_session_id,
            'stripe_subscription_id' => $stripe_sub['id'],
            'plan_type'              => $session_plan,
        ));
        
        if ($fallback_sid) {
            $note = sprintf(
                /* translators: %s: Stripe subscription id */
                __('Checkout returned but WordPress could not attach subscription %s after recovery. Confirm Stripe keys and Ask A Pro subscriber id.', 'localnewsin-ask-a-pro'),
                isset($stripe_sub['id']) ? (string) $stripe_sub['id'] : ''
            );
            (new AAP_Transaction_Manager())->record_payment_attempt_failed(
                (int) $fallback_sid,
                $checkout_session_id,
                $session_plan,
                'sync_failed',
                $note
            );
        }
        return false;
    }
    
    /**
     * Resolve the Stripe Subscription referenced by a Checkout Session (handles ref string or expanded object).
     */
    private function resolve_subscription_from_session(array $session) {
        $sub_ref = $session['subscription'] ?? null;
        if ($sub_ref === null || $sub_ref === '') {
            AAP_Logger::maybe_log('checkout', 'finalize: session has no subscription attached yet', array(
                'checkout_session_id' => $session['id'] ?? '',
                'payment_status'      => isset($session['payment_status']) ? (string) $session['payment_status'] : '',
                'status'              => isset($session['status']) ? (string) $session['status'] : '',
            ));
            return null;
        }
        
        if (is_array($sub_ref) && !empty($sub_ref['id'])) {
            return $sub_ref;
        }
        
        if (is_string($sub_ref)) {
            $stripe_sub = $this->retrieve_subscription($sub_ref);
            if ($stripe_sub && !empty($stripe_sub['id'])) {
                return $stripe_sub;
            }
        }
        
        AAP_Logger::maybe_log('checkout', 'finalize: could not load Stripe Subscription', array(
            'checkout_session_id' => $session['id'] ?? '',
            'subscription_ref'    => is_string($sub_ref) ? $sub_ref : 'embedded_object',
        ));
        return null;
    }
    
    /**
     * Resolve the plan slug for a Checkout Session (metadata first, then inferred from price).
     * Also stamps `plan_type` metadata onto the Stripe Subscription array if missing.
     */
    private function resolve_session_plan_type(array $session, array $meta, array &$stripe_sub) {
        $session_plan = isset($meta['plan_type']) ? sanitize_text_field((string) $meta['plan_type']) : '';
        
        if ($session_plan !== '' && in_array($session_plan, self::SUPPORTED_PLAN_TYPES, true)) {
            $this->ensure_subscription_array_plan_metadata($stripe_sub, $session_plan);
            return $session_plan;
        }
        
        $inferred = $this->get_subscription_plan_type_for_wp($stripe_sub);
        if (is_string($inferred) && in_array($inferred, self::SUPPORTED_PLAN_TYPES, true)) {
            $this->ensure_subscription_array_plan_metadata($stripe_sub, $inferred);
            return $inferred;
        }
        
        return '';
    }
    
    /**
     * Sync the WP subscription row, creating it via AAP_Subscription_Manager if first checkout has no row yet.
     *
     * @return array{0: bool, 1: bool} [success, recovered_via_create]
     */
    private function sync_or_recover_subscription_row(array $session, array $stripe_sub, $session_plan, $fallback_sid) {
        $sync_ok = $this->sync_wp_subscription_row_from_stripe($stripe_sub, $fallback_sid);
        if ($sync_ok) {
            return array(true, false);
        }
        
        if (!$fallback_sid || $session_plan === '' || !in_array($session_plan, self::SUPPORTED_PLAN_TYPES, true)) {
            return array(false, false);
        }
        
        $stripe_customer_id = $this->extract_stripe_customer_id($session);
        
        $subscription_manager = new AAP_Subscription_Manager();
        $recovered_id = $subscription_manager->create_subscription(
            (int) $fallback_sid,
            $session_plan,
            (string) $stripe_sub['id'],
            $stripe_customer_id !== '' ? $stripe_customer_id : null,
            array('record_transaction' => false)
        );
        
        if (!$recovered_id) {
            return array(false, false);
        }
        
        $sync_ok = $this->sync_wp_subscription_row_from_stripe($stripe_sub, $fallback_sid);
        return array($sync_ok, true);
    }
    
    /**
     * Pull a cus_… id from a Checkout Session payload (string or expanded object).
     */
    private function extract_stripe_customer_id(array $session) {
        $ref = $session['customer'] ?? '';
        if (is_string($ref) && strpos($ref, 'cus_') === 0) {
            return $ref;
        }
        if (is_array($ref) && !empty($ref['id'])) {
            return (string) $ref['id'];
        }
        return '';
    }
    
    /**
     * After a successful Checkout, ensure exactly one ledger row exists for it.
     *
     * Decides between "subscription / upgrade / downgrade" based on the previous ledger entry, then
     * delegates the actual insert/update to AAP_Transaction_Manager so all SQL stays in one place.
     */
    private function record_transaction_from_checkout_completion(array $session, array $stripe_sub, $subscriber_id_hint) {
        global $wpdb;
        
        $checkout_session_id = isset($session['id']) ? sanitize_text_field((string) $session['id']) : '';
        if ($checkout_session_id === '' || strpos($checkout_session_id, 'cs_') !== 0) {
            return;
        }
        
        $meta          = isset($session['metadata']) && is_array($session['metadata']) ? $session['metadata'] : array();
        $subscriber_id = isset($meta['subscriber_id']) ? (int) $meta['subscriber_id'] : (int) $subscriber_id_hint;
        $stripe_sub_id = isset($stripe_sub['id']) ? (string) $stripe_sub['id'] : '';
        if ($subscriber_id <= 0 || $stripe_sub_id === '') {
            return;
        }
        
        $sub_row = $wpdb->get_row($wpdb->prepare(
            "SELECT id, plan_type FROM {$wpdb->prefix}ask_a_pro_subscriptions WHERE stripe_subscription_id = %s LIMIT 1",
            $stripe_sub_id
        ));
        if (!$sub_row) {
            return;
        }
        
        $new_plan = isset($meta['plan_type'])
            ? sanitize_text_field((string) $meta['plan_type'])
            : sanitize_text_field((string) $sub_row->plan_type);
        if ($new_plan === '') {
            return;
        }
        
        $previous_plan = $this->get_previous_plan_for_subscriber($subscriber_id);
        list($txn_type, $description) = $this->build_checkout_transaction_descriptor($previous_plan, $new_plan);
        
        $amount = $this->extract_session_amount($session, $new_plan);
        $payment_intent = $this->extract_session_payment_intent_id($session);
        
        $txn_manager = new AAP_Transaction_Manager();
        $txn_manager->merge_or_create_subscription_checkout_transaction(array(
            'subscriber_id'            => $subscriber_id,
            'subscription_id'          => (int) $sub_row->id,
            'plan_type'                => $new_plan,
            'transaction_type'         => $txn_type,
            'amount'                   => $amount,
            'description'              => $description,
            'checkout_session_id'      => $checkout_session_id,
            'stripe_payment_intent_id' => $payment_intent,
        ));
    }
    
    /**
     * Most recent successful (non-failed) plan for this subscriber, or '' if none.
     */
    private function get_previous_plan_for_subscriber($subscriber_id) {
        global $wpdb;
        $prev = $wpdb->get_var($wpdb->prepare(
            "SELECT plan_type FROM {$wpdb->prefix}ask_a_pro_transactions
             WHERE subscriber_id = %d AND transaction_type IN ('subscription','upgrade','downgrade') AND COALESCE(status,'') <> 'failed'
             ORDER BY created_at DESC, id DESC LIMIT 1",
            $subscriber_id
        ));
        return $prev ? sanitize_text_field((string) $prev) : '';
    }
    
    /**
     * @return array{0: string, 1: string} [transaction_type, description]
     */
    private function build_checkout_transaction_descriptor($previous_plan, $new_plan) {
        $plan_details = AAP_Subscription_Manager::get_plan_details($new_plan);
        $plan_label   = $plan_details ? $plan_details['name'] : ucfirst($new_plan);
        
        if ($previous_plan !== '' && $previous_plan !== $new_plan) {
            if (AAP_Subscription_Manager::is_upgrade_plan_target($previous_plan, $new_plan)) {
                return array(
                    AAP_Transaction_Manager::TYPE_UPGRADE,
                    sprintf(/* translators: %s: plan name */ __('Plan upgrade via Checkout (%s)', 'localnewsin-ask-a-pro'), $plan_label),
                );
            }
            if (AAP_Subscription_Manager::is_downgrade_plan_target($previous_plan, $new_plan)) {
                return array(
                    AAP_Transaction_Manager::TYPE_DOWNGRADE,
                    sprintf(/* translators: %s: plan name */ __('Plan change via Checkout (%s)', 'localnewsin-ask-a-pro'), $plan_label),
                );
            }
            return array(
                AAP_Transaction_Manager::TYPE_SUBSCRIPTION,
                sprintf(/* translators: %s: plan name */ __('Subscription via Checkout (%s)', 'localnewsin-ask-a-pro'), $plan_label),
            );
        }
        
        return array(
            AAP_Transaction_Manager::TYPE_SUBSCRIPTION,
            sprintf(/* translators: %s: plan name */ __('Subscription payment via Checkout (%s)', 'localnewsin-ask-a-pro'), $plan_label),
        );
    }
    
    /**
     * Pull amount_total (cents) from the session, falling back to the catalog plan price.
     */
    private function extract_session_amount(array $session, $plan_type) {
        if (!empty($session['amount_total'])) {
            $amount = round(((int) $session['amount_total']) / 100, 2);
            if ($amount > 0) {
                return $amount;
            }
        }
        $plan = AAP_Subscription_Manager::get_plan_details($plan_type);
        return $plan && isset($plan['price']) ? (float) $plan['price'] : 0.0;
    }
    
    /**
     * Extract a pi_… payment intent id from a session payload (handles string or expanded object).
     */
    private function extract_session_payment_intent_id(array $session) {
        $pi = $session['payment_intent'] ?? '';
        if (is_array($pi) && isset($pi['id'])) {
            $pi = $pi['id'];
        }
        return (is_string($pi) && strpos($pi, 'pi_') === 0) ? $pi : '';
    }
    
    // ------------------------------------------------------------------
    // User-facing message helpers
    // ------------------------------------------------------------------
    
    /**
     * Localized current_period_end date string for messages.
     */
    public function get_subscription_period_end_local_date(array $subscription, $date_format = null) {
        $cpe = isset($subscription['current_period_end']) ? (int) $subscription['current_period_end'] : 0;
        if ($cpe <= 0) {
            return '';
        }
        $fmt = ($date_format !== null && $date_format !== '') ? $date_format : get_option('date_format');
        return date_i18n($fmt, $cpe);
    }
    
    /**
     * "Auto-renew restored" copy for resume API success.
     */
    public function get_resume_restored_message(array $subscription) {
        $d = $this->get_subscription_period_end_local_date($subscription);
        if ($d !== '') {
            return sprintf(
                /* translators: %s: next billing date */
                __('Auto-renew restored. You were not charged today. Your next billing date is %s.', 'localnewsin-ask-a-pro'),
                $d
            );
        }
        return __('Auto-renew restored. You were not charged today.', 'localnewsin-ask-a-pro');
    }
    
    /**
     * "Already renewing" copy when no resume action was needed.
     */
    public function get_already_renewing_message(array $subscription) {
        $d = $this->get_subscription_period_end_local_date($subscription);
        if ($d !== '') {
            return sprintf(
                /* translators: %s: next billing date */
                __('Your subscription is already set to renew automatically. Next billing date: %s.', 'localnewsin-ask-a-pro'),
                $d
            );
        }
        return __('Your subscription is already set to renew automatically.', 'localnewsin-ask-a-pro');
    }
    
    // ------------------------------------------------------------------
    // Webhook signature verification
    // ------------------------------------------------------------------
    
    /**
     * Verify a Stripe webhook signature and return the decoded event payload.
     *
     * @param string $payload   Raw body.
     * @param string $signature Value of the `Stripe-Signature` request header.
     * @return object|array|false Stripe event (object via SDK, array via REST fallback), or false on failure.
     */
    public function verify_webhook_signature($payload, $signature) {
        $webhook_secret = (string) get_option('aap_stripe_webhook_secret', '');
        
        if ($webhook_secret === '') {
            $this->log_error('Webhook secret not configured');
            return false;
        }
        if (!is_string($signature) || strpos($signature, 't=') === false) {
            $this->log_error('Invalid Stripe-Signature header format');
            return false;
        }
        
        if ($this->init_stripe()) {
            try {
                return \Stripe\Webhook::constructEvent($payload, $signature, $webhook_secret, 300);
            } catch (\Stripe\Exception\SignatureVerificationException $e) {
                $this->log_error('Webhook signature verification failed', $e);
                return false;
            } catch (Exception $e) {
                $this->log_error('Webhook verification exception', $e);
                return false;
            }
        }
        
        return $this->verify_signature_manually($payload, $signature, $webhook_secret);
    }
    
    /**
     * Manual SHA256 HMAC verification of a Stripe-Signature header (REST fallback).
     */
    private function verify_signature_manually($payload, $signature, $secret) {
        $parts = array();
        foreach (explode(',', $signature) as $piece) {
            $kv = explode('=', $piece, 2);
            if (count($kv) === 2) {
                $parts[$kv[0]] = $kv[1];
            }
        }
        
        if (!isset($parts['t'], $parts['v1'])) {
            $this->log_error('Webhook signature missing t or v1');
            return false;
        }
        
        $timestamp = (int) $parts['t'];
        if (abs(time() - $timestamp) > 300) {
            $this->log_error('Webhook timestamp outside 5-minute tolerance');
            return false;
        }
        
        $expected = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
        if (!hash_equals($expected, $parts['v1'])) {
            $this->log_error('Webhook signature mismatch');
            return false;
        }
        
        $event = json_decode($payload, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->log_error('Webhook payload JSON decode failed', json_last_error_msg());
            return false;
        }
        return $event;
    }
}
