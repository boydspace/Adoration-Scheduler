<?php
namespace AdorationScheduler\Tests\Unit\Services;

use AdorationScheduler\Admin\Pages\PersonSmsConsentPanel;
use AdorationScheduler\Tests\Support\AdorationTestCase;

final class PersonSmsConsentPanelTest extends AdorationTestCase
{
    public function test_current_number_status_distinguishes_consent_withdrawal_and_old_numbers(): void
    {
        $person = [
            'phone' => '(555) 123-4567',
            'sms_consent_phone' => '+15551234567',
            'sms_reminder_opt_in' => 1,
            'sms_consent_at' => '2026-11-17 10:00:00',
            'sms_consent_version' => 'test-v1',
        ];
        $this->assertSame('opted_in', PersonSmsConsentPanel::current_status($person));
        $this->assertSame('different_number', PersonSmsConsentPanel::current_status(array_replace($person, ['phone' => '5551234568'])));
        $this->assertSame('no_number', PersonSmsConsentPanel::current_status(array_replace($person, ['phone' => null])));
        $this->assertSame('no_consent', PersonSmsConsentPanel::current_status(array_replace($person, ['sms_consent_phone' => null])));

        $person['sms_reminder_opt_in'] = 0;
        $person['sms_opt_out_at'] = '2026-11-17 11:00:00';
        $this->assertSame('opted_out', PersonSmsConsentPanel::current_status($person));
        $this->assertSame('different_number', PersonSmsConsentPanel::current_status(array_replace($person, ['phone' => '5551234568'])));
    }
}
