<?php
/**
 * Reports dashboard view
 *
 * @package LocalNewsIn_Ask_A_Pro
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<div class="wrap">
    <h1><?php _e('My Reports', 'localnewsin-ask-a-pro'); ?></h1>
    
    <p>
        <button id="aap-refresh-reports" class="button button-primary"><?php _e('Refresh Reports', 'localnewsin-ask-a-pro'); ?></button>
    </p>
    
    <div id="aap-reports-list">
        <?php if (empty($reports)): ?>
            <p><?php _e('No reports available. Click "Refresh Reports" to pull the latest data.', 'localnewsin-ask-a-pro'); ?></p>
        <?php else: ?>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th><?php _e('Keyword', 'localnewsin-ask-a-pro'); ?></th>
                        <th><?php _e('Report Date', 'localnewsin-ask-a-pro'); ?></th>
                        <th><?php _e('Data', 'localnewsin-ask-a-pro'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($reports as $report): ?>
                        <tr>
                            <td><strong><?php echo esc_html($report->keyword); ?></strong></td>
                            <td><?php echo date_i18n(get_option('date_format'), strtotime($report->report_date)); ?></td>
                            <td>
                                <?php if (!empty($report->report_data)): ?>
                                    <pre style="max-height: 200px; overflow: auto;"><?php echo esc_html(print_r($report->report_data, true)); ?></pre>
                                <?php else: ?>
                                    <?php _e('No data', 'localnewsin-ask-a-pro'); ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>
