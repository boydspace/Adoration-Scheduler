<?php
namespace AdorationScheduler\Admin\Pages;

use AdorationScheduler\Services\SmsConsentService;
use AdorationScheduler\Utils\PhoneNumberFormatter;

if (!defined('ABSPATH')) exit;

final class PersonSmsConsentPanel
{
    public static function current_status(array $person): string
    {
        $current = PhoneNumberFormatter::to_e164((string)($person['phone'] ?? ''));
        $consented = (string)($person['sms_consent_phone'] ?? '');
        if ($current === null) return 'no_number';
        if (SmsConsentService::has_valid_consent($person)) return 'opted_in';
        if ($consented === $current && !empty($person['sms_opt_out_at'])) return 'opted_out';
        if ($consented !== '' && $consented !== $current) return 'different_number';
        return 'no_consent';
    }

    public static function render(array $person): void
    {
        $statuses = [
            'opted_in' => __('Opted in for the current number', 'adoration-scheduler'),
            'opted_out' => __('Opted out for the current number', 'adoration-scheduler'),
            'different_number' => __('Not opted in — the recorded consent is for a different number', 'adoration-scheduler'),
            'no_number' => __('No valid current phone number', 'adoration-scheduler'),
            'no_consent' => __('No valid consent recorded for the current number', 'adoration-scheduler'),
        ];
        $sources = [
            SmsConsentService::SOURCE_PUBLIC_SIGNUP => __('Public Adoration signup', 'adoration-scheduler'),
            SmsConsentService::SOURCE_REMINDER_PREFERENCES => __('My Adoration reminder preferences', 'adoration-scheduler'),
        ];
        $recorded = !empty($person['sms_consent_at']);
        $last_number = (string)($person['sms_consent_phone'] ?? '');
        $unknown = __('Not recorded', 'adoration-scheduler');
        $rows = [
            __('Current SMS consent', 'adoration-scheduler') => $statuses[self::current_status($person)],
            __('Last consent recorded', 'adoration-scheduler') => self::date_label($person['sms_consent_at'] ?? null),
            __('Consent source', 'adoration-scheduler') => $recorded ? ($sources[$person['sms_consent_source'] ?? ''] ?? $unknown) : $unknown,
            __('Consent number (last four digits)', 'adoration-scheduler') => $last_number !== '' ? substr($last_number, -4) : $unknown,
            __('Disclosure version', 'adoration-scheduler') => $recorded && !empty($person['sms_consent_version']) ? (string)$person['sms_consent_version'] : $unknown,
            __('Opt-out timestamp on record', 'adoration-scheduler') => self::date_label($person['sms_opt_out_at'] ?? null),
        ];
        ?>
        <div class="postbox" style="margin-top:16px; max-width:980px;">
            <div class="postbox-header"><h2 class="hndle"><?php esc_html_e('SMS Consent', 'adoration-scheduler'); ?></h2></div>
            <div class="inside">
                <p><?php esc_html_e('Read-only. An adorer must give consent for their current number. Older records may not identify a number or distinguish an opt-out from saving SMS as off.', 'adoration-scheduler'); ?></p>
                <table class="widefat striped">
                    <tbody>
                    <?php foreach ($rows as $label => $value): ?>
                        <tr><th scope="row"><?php echo esc_html($label); ?></th><td><?php echo esc_html($value); ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php
    }

    private static function date_label(?string $utc): string
    {
        if ($utc === null || $utc === '' || $utc === '0000-00-00 00:00:00') {
            return __('Not recorded', 'adoration-scheduler');
        }
        return get_date_from_gmt($utc, get_option('date_format') . ' ' . get_option('time_format'));
    }
}
