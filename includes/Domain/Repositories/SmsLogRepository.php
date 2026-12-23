<?php
namespace AdorationScheduler\Domain\Repositories;

if (!defined('ABSPATH')) exit;

/** Stores only operational metadata, not SMS content or recipient numbers. */
final class SmsLogRepository
{
    public const STATUSES = ['pending', 'skipped', 'accepted', 'delivered', 'failed'];

    public function create(int $signup_id, string $status, string $detail = '', string $source = ''): int
    {
        global $wpdb;
        $now = current_time('mysql', true);
        $ok = $wpdb->insert($wpdb->prefix . 'adoration_sms_log', [
            'signup_id' => $signup_id, 'status' => $status, 'detail' => $detail,
            'source' => in_array($source, ['manual', 'scheduled'], true) ? $source : '',
            'created_at' => $now, 'updated_at' => $now,
        ], ['%d', '%s', '%s', '%s', '%s', '%s']);
        return $ok === 1 ? (int)$wpdb->insert_id : 0;
    }

    public static function valid_sid(string $sid): bool
    {
        return preg_match('/\A(?:SM|MM)[a-fA-F0-9]{32}\z/', $sid) === 1;
    }

    public static function classify(string $provider_status): ?string
    {
        return match ($provider_status) {
            'accepted', 'scheduled', 'queued', 'sending', 'sent' => 'accepted',
            'delivered' => 'delivered',
            'failed', 'undelivered', 'canceled' => 'failed',
            default => null,
        };
    }

    /** Atomic guard: racing API responses and callbacks cannot downgrade a final result. */
    public function update_status(int $id, string $sid, string $status, string $detail, string $error = ''): int|false
    {
        global $wpdb;
        if ($id <= 0 || ($sid !== '' && !self::valid_sid($sid))) return false;
        $error = preg_match('/\A[0-9]{1,12}\z/', $error) ? $error : '';

        return $wpdb->query($wpdb->prepare(
            "UPDATE %i SET message_sid = %s, status = %s, detail = %s, error_code = %s, updated_at = %s
             WHERE id = %d AND (message_sid = '' OR message_sid = %s)
               AND (status IN ('pending', 'accepted') OR (status = 'failed' AND message_sid = '' AND %s <> ''))",
            $wpdb->prefix . 'adoration_sms_log', $sid, $status, $detail, $error,
            current_time('mysql', true), $id, $sid, $sid
        ));
    }

    public function latest_recent_send_id(int $signup_id, int $since): int
    {
        global $wpdb;
        return (int)$wpdb->get_var($wpdb->prepare(
            "SELECT id FROM %i WHERE signup_id = %d AND created_at >= %s
             AND status IN ('pending', 'accepted', 'delivered') ORDER BY id DESC LIMIT 1",
            $wpdb->prefix . 'adoration_sms_log', $signup_id, gmdate('Y-m-d H:i:s', $since)
        ));
    }

    public function recent(string $status = '', int $before = 0, int $signup_id = 0): array
    {
        global $wpdb;
        return (array)$wpdb->get_results($wpdb->prepare(
            "SELECT * FROM %i WHERE (%s = '' OR status = %s) AND (%d = 0 OR id < %d)
             AND (%d = 0 OR signup_id = %d) ORDER BY id DESC LIMIT 51",
            $wpdb->prefix . 'adoration_sms_log', $status, $status, $before, $before, $signup_id, $signup_id
        ), ARRAY_A);
    }

    public function purge_expired(): void
    {
        global $wpdb;
        $wpdb->query($wpdb->prepare(
            'DELETE FROM %i WHERE created_at < %s',
            $wpdb->prefix . 'adoration_sms_log', gmdate('Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS)
        ));
    }
}
