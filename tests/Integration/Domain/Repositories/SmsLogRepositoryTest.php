<?php
namespace AdorationScheduler\Tests\Integration\Domain\Repositories;

use AdorationScheduler\Domain\Repositories\SmsLogRepository;
use AdorationScheduler\Tests\Support\AdorationIntegrationTestCase;

final class SmsLogRepositoryTest extends AdorationIntegrationTestCase
{
    public function test_callback_before_api_response_cannot_be_downgraded(): void
    {
        $repo = new SmsLogRepository();
        $id = $repo->create(123, 'pending');
        $sid = 'SM' . str_repeat('a', 32);
        $this->assertGreaterThan(0, $id);
        $this->assertTrue($repo->update_status($id, $sid, 'delivered', 'delivered'));
        $this->assertTrue($repo->update_status($id, $sid, 'accepted', 'queued'));
        $rows = array_column($repo->recent('delivered'), null, 'id');
        $this->assertSame('delivered', $rows[$id]['detail']);
        $this->assertSame($sid, $rows[$id]['message_sid']);
    }

    public function test_wrong_sid_cannot_update_an_accepted_message(): void
    {
        $repo = new SmsLogRepository();
        $id = $repo->create(124, 'pending');
        $sid = 'SM' . str_repeat('a', 32);
        $repo->update_status($id, $sid, 'accepted', 'queued');
        $repo->update_status($id, 'SM' . str_repeat('b', 32), 'delivered', 'delivered');
        $rows = array_column($repo->recent('accepted'), null, 'id');
        $this->assertSame($sid, $rows[$id]['message_sid']);
        $repo->update_status($id, $sid, 'failed', 'undelivered', '30007');
        $rows = array_column($repo->recent('failed'), null, 'id');
        $this->assertSame('30007', $rows[$id]['error_code']);
    }
}
