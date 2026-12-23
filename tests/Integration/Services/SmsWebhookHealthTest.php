<?php
namespace AdorationScheduler\Tests\Integration\Services;

use AdorationScheduler\Domain\Repositories\PersonsRepository;
use AdorationScheduler\Domain\Repositories\SmsLogRepository;
use AdorationScheduler\Public\TwilioSmsStatusHandler;
use AdorationScheduler\Public\TwilioSmsWebhookHandler;
use AdorationScheduler\Services\SmsWebhookHealth;
use AdorationScheduler\Tests\Support\AdorationIntegrationTestCase;

final class SmsWebhookHealthTest extends AdorationIntegrationTestCase
{
    public function test_verified_delivery_distinguishes_updates_from_unchanged_rows(): void
    {
        $id = (new SmsLogRepository())->create(123, 'pending');
        $params = ['MessageSid' => 'SM' . str_repeat('a', 32), 'MessageStatus' => 'delivered'];
        $this->assertTrue(TwilioSmsStatusHandler::process_verified_update($id, $params));
        $entry = SmsWebhookHealth::latest('delivery');
        $this->assertGreaterThan(0, $entry['at']);
        $this->assertSame('updated', $entry['outcome']);
        $this->assertSame(['at', 'outcome'], array_keys($entry));
        $this->assertTrue(TwilioSmsStatusHandler::process_verified_update($id, $params));
        $this->assertSame('unchanged', SmsWebhookHealth::latest('delivery')['outcome']);
    }

    public function test_verified_stop_distinguishes_withdrawal_from_no_active_match(): void
    {
        $repo = new PersonsRepository();
        $id = $this->make_person(['phone' => '555-987-6543']);
        $this->assertTrue($repo->record_sms_consent($id, 'test-v1', 'test'));
        $params = ['From' => '+15559876543', 'Body' => 'STOP'];
        $this->assertTrue(TwilioSmsWebhookHandler::process_verified_inbound($params));
        $this->assertFalse($repo->is_sms_reminder_opt_in($repo->find($id)));
        $entry = SmsWebhookHealth::latest('stop');
        $this->assertSame('withdrawn', $entry['outcome']);
        $this->assertSame(['at', 'outcome'], array_keys($entry));
        $this->assertTrue(TwilioSmsWebhookHandler::process_verified_inbound(['Body' => 'HELP']));
        $this->assertSame($entry, SmsWebhookHealth::latest('stop'));
        $this->assertTrue(TwilioSmsWebhookHandler::process_verified_inbound($params));
        $this->assertSame('unmatched', SmsWebhookHealth::latest('stop')['outcome']);
    }
}
