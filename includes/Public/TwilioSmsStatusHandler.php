<?php
namespace AdorationScheduler\Public;

use AdorationScheduler\Admin\Pages\SmsSettingsPage;
use AdorationScheduler\Domain\Repositories\SmsLogRepository;
use AdorationScheduler\Services\SmsWebhookHealth;

if (!defined('ABSPATH')) exit;

final class TwilioSmsStatusHandler
{
    public const ACTION = 'adoration_twilio_sms_status';

    public static function register(): void
    {
        add_action('admin_post_nopriv_' . self::ACTION, [self::class, 'handle']);
        add_action('admin_post_' . self::ACTION, [self::class, 'handle']);
    }

    public static function url(int $id): string
    {
        return admin_url('admin-post.php?action=' . self::ACTION . '&sms_log_id=' . $id, 'https');
    }

    public static function handle(): void
    {
        // This is a server-to-server request; the Twilio signature replaces a WP nonce.
        $id = absint($_GET['sms_log_id'] ?? 0);
        $signature = sanitize_text_field(wp_unslash($_SERVER['HTTP_X_TWILIO_SIGNATURE'] ?? ''));
        $params = wp_unslash($_POST);
        $options = SmsSettingsPage::get_options();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || $id === 0
            || !TwilioSmsWebhookHandler::signature_is_valid(self::url($id), $params, $signature, (string)$options['twilio_auth_token'])
            || ($params['AccountSid'] ?? '') !== trim((string)$options['twilio_account_sid'])) {
            status_header(403);
            exit;
        }

        status_header(self::process_verified_update($id, $params) ? 200 : 503);
        exit;
    }

    /** Called only after the incoming request has been verified. */
    public static function process_verified_update(int $id, array $params): bool
    {
        $sid = $params['MessageSid'] ?? '';
        $detail = $params['MessageStatus'] ?? '';
        $error = $params['ErrorCode'] ?? '';
        $status = is_string($detail) ? SmsLogRepository::classify($detail) : null;
        if (is_string($sid) && SmsLogRepository::valid_sid($sid) && $status !== null) {
            $changed = (new SmsLogRepository())->update_status($id, $sid, $status, $detail, is_string($error) ? $error : '');
            SmsWebhookHealth::record('delivery', $changed === false ? 'error' : ($changed > 0 ? 'updated' : 'unchanged'));
            return $changed !== false;
        }
        SmsWebhookHealth::record('delivery', 'ignored');
        return true;
    }
}
