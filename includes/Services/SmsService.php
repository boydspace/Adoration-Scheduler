<?php
namespace AdorationScheduler\Services;

if (!defined('ABSPATH')) exit;

use AdorationScheduler\Admin\Pages\SmsSettingsPage;
use AdorationScheduler\Domain\Repositories\SmsLogRepository;
use AdorationScheduler\Public\TwilioSmsStatusHandler;
use AdorationScheduler\Services\Sms\SmsProviderInterface;
use AdorationScheduler\Services\Sms\TwilioSmsProvider;
use AdorationScheduler\Utils\PhoneNumberFormatter;

/**
 * Orchestrates SMS sends — the SMS-side counterpart to
 * EmailService/NotificationService. Not hook-registered; it's a facade
 * called synchronously by whoever wants to send an SMS (currently just
 * ReminderScheduler::send_reminder()), same as EmailService.
 *
 * Provider construction is isolated to provider() so a second provider can
 * be added later by branching there — nothing else in this class, or any
 * caller, needs to know which provider is configured.
 */
class SmsService
{
    /**
     * Sends the 24h reminder text. Expects the same $args shape
     * ReminderScheduler::send_reminder() already builds for the email
     * reminder, plus a 'phone' key. Never throws — best-effort, same
     * posture as the email/reminder call sites that use it.
     *
     * @return bool True if a message was sent (or SMS is simply not
     *   configured/not applicable — callers don't need to distinguish
     *   "off" from "sent"). False only on an actual send failure.
     */
    public static function send_reminder_sms(array $args): bool
    {
        return self::dispatch_reminder_sms($args) !== 'failed';
    }

    /** Immediate outcome only; delivery is recorded separately by Twilio. */
    public static function dispatch_reminder_sms(array $args, string $source = ''): string
    {
        $signup_id = (int)($args['signup_id'] ?? 0);
        $log = $signup_id > 0 ? new SmsLogRepository() : null;
        if (!SmsSettingsPage::is_configured()) {
            $log?->create($signup_id, 'skipped', 'sms_not_configured', $source);
            return 'sms_not_configured';
        }

        // ✅ Per-person opt-in (2026-07-21): the parish-level switch above
        // only means "SMS is available here" — whether THIS person
        // actually wants a text is their own choice, set on
        // [adoration_reminder_preferences] and passed through by
        // ReminderScheduler::send_reminder(). Off by default.
        $to_e164 = PhoneNumberFormatter::to_e164((string)($args['phone'] ?? ''));
        if ($to_e164 === null) {
            $log?->create($signup_id, 'skipped', 'no_valid_phone', $source);
            return 'no_valid_phone';
        }

        if (!SmsConsentService::has_valid_consent($args)) {
            $log?->create($signup_id, 'skipped', 'no_valid_consent', $source);
            return 'no_valid_consent';
        }

        $template = (string) SmsSettingsPage::get_options()['reminder_sms_body'];
        foreach (['slot_start', 'slot_end', 'slot_label'] as $token) {
            if (isset($args[$token])) {
                $args[$token] = self::format_message_times((string)$args[$token]);
            }
        }
        $message  = NotificationService::replace_tokens($template, $args);
        $message  = self::ensure_compliance_text($message);

        // Create the row first so a fast callback can be correlated even
        // before the Twilio API response has come back.
        $id = $log?->create($signup_id, 'pending', '', $source) ?? 0;
        try {
            $result = self::provider()->send($to_e164, $message, $id > 0 ? TwilioSmsStatusHandler::url($id) : '');
        } catch (\Throwable $e) {
            $log?->update_status($id, '', 'failed', 'request_exception');
            throw $e;
        }
        $sid = (string)($result['sid'] ?? '');
        $detail = (string)($result['status'] ?? '');
        $status = SmsLogRepository::classify($detail);
        if (empty($result['success'])) {
            $detail = ($result['failure_type'] ?? '') === 'connection' ? 'connection_failed' : 'request_failed';
            $log?->update_status($id, '', 'failed', $detail, (string)($result['error_code'] ?? ''));
        } else {
            $log?->update_status($id, SmsLogRepository::valid_sid($sid) ? $sid : '', $status ?? 'accepted',
                $status !== null ? $detail : 'api_accepted', (string)($result['error_code'] ?? ''));
        }

        if (empty($result['success'])) {
            \AdorationScheduler\Core\Logger::error('[AdorationScheduler] SMS reminder failed: ' . (string)($result['error'] ?? 'unknown'));
            return 'failed';
        }

        return $status === 'failed' ? 'failed' : 'accepted';
    }

    /**
     * @return array{success: bool, error: string|null}
     */
    public static function send_test(string $to_e164): array
    {
        if (!SmsSettingsPage::is_configured()) {
            return ['success' => false, 'error' => 'SMS reminders are not fully configured yet.'];
        }

        return self::provider()->send($to_e164, 'This is a test message from Adoration Scheduler.');
    }

    private static function provider(): SmsProviderInterface
    {
        $o = SmsSettingsPage::get_options();

        return new TwilioSmsProvider(
            (string) $o['twilio_account_sid'],
            (string) $o['twilio_auth_token'],
            (string) $o['twilio_from_number']
        );
    }

    /** Convert local clock values for display only, without a timezone conversion. */
    private static function format_message_times(string $value): string
    {
        return preg_replace_callback(
            '/(?<![\d:])([01]?\d|2[0-3]):([0-5]\d)(?::[0-5]\d)?(?![\d:]|\s*(?:am|pm)\b)/i',
            static function (array $match): string {
                $hour = (int)$match[1];
                return ($hour % 12 ?: 12) . ':' . $match[2] . ($hour < 12 ? ' AM' : ' PM');
            },
            $value
        ) ?? $value;
    }

    private static function ensure_compliance_text(string $message): string
    {
        $organization = trim((string)SmsSettingsPage::get_options()['consent_organization_name']);
        if ($organization !== '' && stripos($message, $organization) === false) {
            $message = $organization . ': ' . ltrim($message);
        }
        if (stripos($message, 'STOP') === false) {
            $message = rtrim($message) . ' Reply STOP to unsubscribe.';
        }
        return $message;
    }
}
