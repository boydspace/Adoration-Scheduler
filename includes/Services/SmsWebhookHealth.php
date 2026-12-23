<?php
namespace AdorationScheduler\Services;

if (!defined('ABSPATH')) exit;

/** Keeps only the latest verified result for each webhook (no payloads or identifiers). */
final class SmsWebhookHealth
{
    private const OUTCOMES = [
        'delivery' => ['updated', 'unchanged', 'ignored', 'error'],
        'stop' => ['withdrawn', 'unmatched', 'ignored', 'error'],
    ];

    public static function record(string $kind, string $outcome): void
    {
        if (!in_array($outcome, self::OUTCOMES[$kind] ?? [], true)) return;
        update_option('adoration_sms_health_' . $kind, [
            'at' => time(),
            'outcome' => $outcome,
        ], false);
    }

    public static function latest(string $kind): array
    {
        if (!isset(self::OUTCOMES[$kind])) return [];
        $entry = get_option('adoration_sms_health_' . $kind, []);
        return is_array($entry) ? $entry : [];
    }
}
