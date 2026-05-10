<?php
/**
 * Admin Dashboard view.
 *
 * Linked stat cards (each card jumps to the relevant admin screen), a recent-activity
 * ledger panel, and a system-health strip. All numbers come from
 * AAP_Dashboard::get_stats() so this view stays presentation-only.
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

if (!defined('ABSPATH')) {
    exit;
}

$stats   = AAP_Dashboard::get_stats();
$recents = AAP_Dashboard::get_recent_transactions(10);

$subscribers_url = admin_url('admin.php?page=ask-a-pro-subscribers');
$bookings_url    = admin_url('admin.php?page=ask-a-pro-banner-bookings');
$businesses_url  = admin_url('admin.php?page=ask-a-pro-businesses');
$reports_url     = admin_url('admin.php?page=ask-a-pro-all-reports');
$settings_url    = admin_url('admin.php?page=ask-a-pro-settings');
$places_url      = admin_url('admin.php?page=ask-a-pro-advertisement-places');

// Format helper kept inline so the view stays self-contained.
$fmt_money = static function ($amount) {
    return '$' . number_format((float) $amount, 2);
};
?>
<div class="wrap aap-admin-dashboard">
    <h1><?php esc_html_e('Ask A Pro Dashboard', 'localnewsin-ask-a-pro'); ?></h1>
    
    <p class="aap-dashboard-subtitle">
        <?php esc_html_e('Overview of subscribers, recurring revenue, banner ads, and recent payments.', 'localnewsin-ask-a-pro'); ?>
    </p>
    
    <?php
    // -------- System health strip (only shown when something needs attention) --------
    $health        = $stats['health'];
    $health_issues = array();
    if (empty($health['stripe_keys'])) {
        $health_issues[] = sprintf(
            /* translators: %s: link to Settings → Stripe */
            __('Stripe keys are not configured. <a href="%s">Open Settings</a>.', 'localnewsin-ask-a-pro'),
            esc_url($settings_url . '#tab-stripe')
        );
    }
    if (empty($health['webhook_secret'])) {
        $health_issues[] = sprintf(
            __('Stripe webhook signing secret is not set. Subscription renewals and banner payments may not be recorded automatically. <a href="%s">Configure it</a>.', 'localnewsin-ask-a-pro'),
            esc_url($settings_url . '#tab-stripe')
        );
    }
    if ($health['logging_enabled'] && empty($health['log_dir_writable'])) {
        $health_issues[] = __('Logging is enabled but the log directory is missing or not writable.', 'localnewsin-ask-a-pro');
    }
    if (!empty($health_issues)):
    ?>
    <div class="aap-health-banner notice notice-warning">
        <p><strong><?php esc_html_e('Heads up — some configuration needs attention:', 'localnewsin-ask-a-pro'); ?></strong></p>
        <ul>
            <?php foreach ($health_issues as $msg) : ?>
                <li><?php echo wp_kses_post($msg); ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>
    
    <!-- -------- Top row: subscribers / subscriptions / banners -------- -->
    <div class="aap-dashboard-stats">
        
        <a href="<?php echo esc_url($subscribers_url); ?>" class="aap-stat-card aap-stat-card--link">
            <div class="aap-stat-card__label"><?php esc_html_e('Total subscribers', 'localnewsin-ask-a-pro'); ?></div>
            <div class="aap-stat-card__number"><?php echo number_format((int) $stats['subscribers']['total']); ?></div>
            <div class="aap-stat-card__sub">
                <?php
                printf(
                    /* translators: %s: number of new subscribers in the last 30 days */
                    esc_html__('+%s new in the last 30 days', 'localnewsin-ask-a-pro'),
                    number_format((int) $stats['subscribers']['new_30d'])
                );
                ?>
            </div>
        </a>
        
        <a href="<?php echo esc_url($subscribers_url); ?>" class="aap-stat-card aap-stat-card--link">
            <div class="aap-stat-card__label"><?php esc_html_e('Active subscriptions', 'localnewsin-ask-a-pro'); ?></div>
            <div class="aap-stat-card__number"><?php echo number_format((int) $stats['subscriptions']['active']); ?></div>
            <div class="aap-stat-card__sub aap-stat-card__tiers">
                <span class="aap-tier aap-tier--silver"><?php
                    /* translators: %d: count of silver-tier active subscriptions */
                    printf(esc_html__('Silver %d', 'localnewsin-ask-a-pro'), (int) $stats['subscriptions']['by_tier']['silver']);
                ?></span>
                <span class="aap-tier aap-tier--gold"><?php
                    printf(esc_html__('Gold %d', 'localnewsin-ask-a-pro'), (int) $stats['subscriptions']['by_tier']['gold']);
                ?></span>
                <span class="aap-tier aap-tier--platinum"><?php
                    printf(esc_html__('Platinum %d', 'localnewsin-ask-a-pro'), (int) $stats['subscriptions']['by_tier']['platinum']);
                ?></span>
            </div>
            <?php if ((int) $stats['subscriptions']['cancelling'] > 0) : ?>
                <div class="aap-stat-card__warn">
                    <?php
                    printf(
                        /* translators: %d: count of subs scheduled to cancel at period end */
                        esc_html__('%d scheduled to cancel at period end', 'localnewsin-ask-a-pro'),
                        (int) $stats['subscriptions']['cancelling']
                    );
                    ?>
                </div>
            <?php endif; ?>
        </a>
        
        <a href="<?php echo esc_url($bookings_url); ?>" class="aap-stat-card aap-stat-card--link">
            <div class="aap-stat-card__label"><?php esc_html_e('Active banner ads', 'localnewsin-ask-a-pro'); ?></div>
            <div class="aap-stat-card__number"><?php echo number_format((int) $stats['banners']['active']); ?></div>
            <?php if ((int) $stats['banners']['expiring_soon'] > 0) : ?>
                <div class="aap-stat-card__warn">
                    <?php
                    printf(
                        /* translators: %d: count of banner ads ending in next 7 days */
                        esc_html__('%d ending in the next 7 days', 'localnewsin-ask-a-pro'),
                        (int) $stats['banners']['expiring_soon']
                    );
                    ?>
                </div>
            <?php else : ?>
                <div class="aap-stat-card__sub"><?php esc_html_e('No bookings ending soon', 'localnewsin-ask-a-pro'); ?></div>
            <?php endif; ?>
        </a>
        
    </div>
    
    <!-- -------- Second row: revenue metrics -------- -->
    <div class="aap-dashboard-stats">
        
        <div class="aap-stat-card">
            <div class="aap-stat-card__label">
                <?php esc_html_e('Recurring revenue (MRR)', 'localnewsin-ask-a-pro'); ?>
                <span class="aap-stat-card__hint" title="<?php esc_attr_e('Sum of all active monthly subscriptions at their current plan price. Discounts and proration are not factored in.', 'localnewsin-ask-a-pro'); ?>">?</span>
            </div>
            <div class="aap-stat-card__number"><?php echo esc_html($fmt_money($stats['subscriptions']['mrr'])); ?></div>
            <div class="aap-stat-card__sub"><?php esc_html_e('From active monthly subscriptions', 'localnewsin-ask-a-pro'); ?></div>
        </div>
        
        <div class="aap-stat-card">
            <div class="aap-stat-card__label">
                <?php esc_html_e('Last 30 days revenue', 'localnewsin-ask-a-pro'); ?>
                <span class="aap-stat-card__hint" title="<?php esc_attr_e('Sum of completed transactions in the last 30 days (subscription charges + banner ad payments).', 'localnewsin-ask-a-pro'); ?>">?</span>
            </div>
            <div class="aap-stat-card__number"><?php echo esc_html($fmt_money($stats['revenue']['last_30d'])); ?></div>
            <div class="aap-stat-card__sub">
                <?php
                printf(
                    /* translators: %s: number of transactions */
                    esc_html__('Across %s payments', 'localnewsin-ask-a-pro'),
                    number_format((int) $stats['revenue']['last_30d_count'])
                );
                ?>
            </div>
        </div>
        
        <div class="aap-stat-card">
            <div class="aap-stat-card__label"><?php esc_html_e('All-time revenue', 'localnewsin-ask-a-pro'); ?></div>
            <div class="aap-stat-card__number"><?php echo esc_html($fmt_money($stats['revenue']['all_time'])); ?></div>
            <div class="aap-stat-card__sub"><?php esc_html_e('From the transactions ledger', 'localnewsin-ask-a-pro'); ?></div>
        </div>
        
    </div>
    
    <!-- -------- Recent activity ledger -------- -->
    <h2 class="aap-section-title"><?php esc_html_e('Recent activity', 'localnewsin-ask-a-pro'); ?></h2>
    
    <?php if (empty($recents)) : ?>
        <div class="aap-empty-state">
            <p><?php esc_html_e('No transactions yet — once subscribers start paying, they will show up here.', 'localnewsin-ask-a-pro'); ?></p>
        </div>
    <?php else : ?>
        <table class="widefat striped aap-recent-activity">
            <thead>
                <tr>
                    <th><?php esc_html_e('When', 'localnewsin-ask-a-pro'); ?></th>
                    <th><?php esc_html_e('Subscriber', 'localnewsin-ask-a-pro'); ?></th>
                    <th><?php esc_html_e('Type', 'localnewsin-ask-a-pro'); ?></th>
                    <th><?php esc_html_e('Description', 'localnewsin-ask-a-pro'); ?></th>
                    <th class="aap-col-amount"><?php esc_html_e('Amount', 'localnewsin-ask-a-pro'); ?></th>
                    <th><?php esc_html_e('Status', 'localnewsin-ask-a-pro'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($recents as $tx) :
                    $name = trim((string) ($tx->first_name ?? '') . ' ' . (string) ($tx->last_name ?? ''));
                    if ($name === '') {
                        $name = (string) ($tx->email ?? __('(unknown)', 'localnewsin-ask-a-pro'));
                    }
                    $name_link = $name;
                    if (!empty($tx->user_id)) {
                        $name_link = sprintf(
                            '<a href="%s">%s</a>',
                            esc_url(get_edit_user_link((int) $tx->user_id)),
                            esc_html($name)
                        );
                    } else {
                        $name_link = esc_html($name);
                    }
                    
                    $type      = (string) ($tx->transaction_type ?? '');
                    $type_pretty = ucwords(str_replace('_', ' ', $type));
                    
                    $status      = (string) ($tx->status ?? '');
                    $status_class = 'aap-pill aap-pill--' . sanitize_html_class($status, 'default');
                    
                    $when_iso = (string) ($tx->created_at ?? '');
                    $when_disp = $when_iso !== '' ? mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $when_iso) : '—';
                ?>
                <tr>
                    <td><span title="<?php echo esc_attr($when_iso); ?>"><?php echo esc_html($when_disp); ?></span></td>
                    <td><?php echo $name_link; // already escaped above ?></td>
                    <td><?php echo esc_html($type_pretty !== '' ? $type_pretty : '—'); ?></td>
                    <td>
                        <?php echo esc_html((string) ($tx->description ?? '')); ?>
                        <?php if (!empty($tx->plan_type)) : ?>
                            <span class="aap-tag"><?php echo esc_html(ucfirst((string) $tx->plan_type)); ?></span>
                        <?php endif; ?>
                    </td>
                    <td class="aap-col-amount"><?php echo esc_html($fmt_money($tx->amount ?? 0)); ?></td>
                    <td><span class="<?php echo esc_attr($status_class); ?>"><?php echo esc_html($status); ?></span></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    
    <!-- -------- Quick links -------- -->
    <h2 class="aap-section-title"><?php esc_html_e('Manage', 'localnewsin-ask-a-pro'); ?></h2>
    <div class="aap-quick-links">
        <a href="<?php echo esc_url($subscribers_url); ?>" class="button"><?php esc_html_e('Subscribers', 'localnewsin-ask-a-pro'); ?></a>
        <a href="<?php echo esc_url($businesses_url); ?>" class="button"><?php esc_html_e('All Businesses', 'localnewsin-ask-a-pro'); ?></a>
        <a href="<?php echo esc_url($reports_url); ?>" class="button"><?php esc_html_e('All Reports', 'localnewsin-ask-a-pro'); ?></a>
        <a href="<?php echo esc_url($places_url); ?>" class="button"><?php esc_html_e('Advertisement Places', 'localnewsin-ask-a-pro'); ?></a>
        <a href="<?php echo esc_url($bookings_url); ?>" class="button"><?php esc_html_e('Banner Bookings', 'localnewsin-ask-a-pro'); ?></a>
        <a href="<?php echo esc_url($settings_url); ?>" class="button"><?php esc_html_e('Settings', 'localnewsin-ask-a-pro'); ?></a>
    </div>
</div>
