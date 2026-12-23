<?php
namespace AdorationScheduler\Admin\Pages;

use AdorationScheduler\Admin\Menu;
use AdorationScheduler\Domain\Repositories\SmsLogRepository;

if (!defined('ABSPATH')) exit;

final class SmsLogPage
{
    public const SLUG = 'adoration_scheduler_sms_log';

    public static function can_view(): bool
    {
        return current_user_can('adoration_manage_settings') || current_user_can('manage_options');
    }

    public static function render(): void
    {
        if (!self::can_view()) {
            wp_die(esc_html__('You do not have permission to view this log.', 'adoration-scheduler'));
        }

        // Read-only filters.
        $status = sanitize_key(wp_unslash($_GET['sms_status'] ?? ''));
        $before = absint($_GET['before'] ?? 0);
        $signup_id = absint($_GET['signup_id'] ?? 0);
        $labels = [
            'pending' => __('Pending', 'adoration-scheduler'),
            'skipped' => __('Skipped', 'adoration-scheduler'),
            'accepted' => __('Accepted by Twilio', 'adoration-scheduler'),
            'delivered' => __('Delivered', 'adoration-scheduler'),
            'failed' => __('Failed', 'adoration-scheduler'),
        ];
        $status = isset($labels[$status]) ? $status : '';
        $rows = (new SmsLogRepository())->recent($status, $before, $signup_id);
        $more = count($rows) > 50;
        $rows = array_slice($rows, 0, 50);
        $base = add_query_arg('page', self::SLUG, admin_url('admin.php'));
        $filtered_base = $signup_id > 0 ? add_query_arg('signup_id', $signup_id, $base) : $base;
        $sources = [
            'manual' => __('Manual', 'adoration-scheduler'),
            'scheduled' => __('Scheduled', 'adoration-scheduler'),
        ];
        $details = [
            'no_valid_phone' => __('No valid phone number', 'adoration-scheduler'),
            'no_valid_consent' => __('No valid consent for this number', 'adoration-scheduler'),
            'sms_not_configured' => __('SMS disabled or not configured', 'adoration-scheduler'),
            'connection_failed' => __('The site did not receive a response from Twilio. Check Twilio before sending again.', 'adoration-scheduler'),
            'request_failed' => __('Twilio returned an error when the site tried to send the text.', 'adoration-scheduler'),
            'request_exception' => __('The site could not complete the send request.', 'adoration-scheduler'),
            'failed' => __('Twilio reported that it could not send the text.', 'adoration-scheduler'),
            'undelivered' => __('Twilio reported that the text could not be delivered.', 'adoration-scheduler'),
            'canceled' => __('The text was canceled before delivery.', 'adoration-scheduler'),
            'invalid_signup' => __('The signup is not confirmed and upcoming on an active schedule.', 'adoration-scheduler'),
            'api_accepted' => __('Twilio API accepted the request', 'adoration-scheduler'),
        ];
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('SMS Delivery Log', 'adoration-scheduler'); ?></h1>
            <?php Menu::render_settings_tabs(self::SLUG); ?>
            <?php if ($signup_id > 0): ?>
                <p>
                    <?php
                    // translators: %d: signup ID.
                    echo esc_html(sprintf(__('SMS history for signup #%d', 'adoration-scheduler'), $signup_id));
                    ?>
                    · <a href="<?php echo esc_url($base); ?>"><?php esc_html_e('View all SMS history', 'adoration-scheduler'); ?></a>
                </p>
            <?php endif; ?>
            <p><?php esc_html_e('New reminder attempts only. Accepted is not a delivery confirmation. Some messages may never receive a delivery receipt. Entries older than 30 days are removed during scheduled cleanup.', 'adoration-scheduler'); ?></p>
            <form method="get">
                <input type="hidden" name="page" value="<?php echo esc_attr(self::SLUG); ?>">
                <?php if ($signup_id > 0): ?><input type="hidden" name="signup_id" value="<?php echo esc_attr($signup_id); ?>"><?php endif; ?>
                <label for="as-sms-status"><?php esc_html_e('Status', 'adoration-scheduler'); ?></label>
                <select name="sms_status" id="as-sms-status">
                    <option value=""><?php esc_html_e('All statuses', 'adoration-scheduler'); ?></option>
                    <?php foreach ($labels as $key => $label): ?>
                        <option value="<?php echo esc_attr($key); ?>" <?php selected($status, $key); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
                <?php submit_button(__('Filter', 'adoration-scheduler'), 'secondary', 'submit', false); ?>
            </form>
            <table class="widefat striped">
                <thead><tr>
                    <?php foreach ([__('Attempt (UTC)', 'adoration-scheduler'), __('Signup ID', 'adoration-scheduler'), __('Source', 'adoration-scheduler'), __('Status', 'adoration-scheduler'), __('Details', 'adoration-scheduler'), __('Twilio Message SID', 'adoration-scheduler')] as $heading): ?>
                        <th scope="col"><?php echo esc_html($heading); ?></th>
                    <?php endforeach; ?>
                </tr></thead>
                <tbody>
                    <?php if (!$rows): ?><tr><td colspan="6"><?php esc_html_e('No matching reminder attempts yet.', 'adoration-scheduler'); ?></td></tr><?php endif; ?>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <td><?php echo esc_html($row['created_at']); ?></td>
                            <td><?php echo esc_html($row['signup_id']); ?></td>
                            <td><?php echo esc_html($sources[$row['source'] ?? ''] ?? __('Not recorded', 'adoration-scheduler')); ?></td>
                            <td><?php echo esc_html($labels[$row['status']] ?? $row['status']); ?></td>
                            <td><?php echo esc_html($details[$row['detail']] ?? $row['detail']); ?>
                                <?php if ($row['error_code'] !== ''): ?>
                                    (<?php echo esc_html($row['error_code']); ?>)
                                <?php endif; ?>
                            </td>
                            <td><code><?php echo esc_html($row['message_sid']); ?></code></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <p>
                <?php if ($before > 0): ?>
                    <a class="button" href="<?php echo esc_url(add_query_arg('sms_status', $status, $filtered_base)); ?>"><?php esc_html_e('Newest', 'adoration-scheduler'); ?></a>
                <?php endif; ?>
                <?php if ($more): ?>
                    <a class="button" href="<?php echo esc_url(add_query_arg(['sms_status' => $status, 'before' => end($rows)['id']], $filtered_base)); ?>"><?php esc_html_e('Older', 'adoration-scheduler'); ?></a>
                <?php endif; ?>
            </p>
        </div>
        <?php
    }
}
