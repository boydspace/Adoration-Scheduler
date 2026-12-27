<?php
namespace AdorationScheduler\Tests\Unit\Services;

use AdorationScheduler\Tests\Support\AdorationTestCase;
use AdorationScheduler\EmailDesign as Design;
use Brain\Monkey\Functions;

require_once dirname(__DIR__, 3) . '/includes/Services/EmailDesigner.php';

final class EmailDesignerTest extends AdorationTestCase
{
    public function test_design_is_opt_in_and_preserves_original_mail(): void
    {
        self::assertFalse(Design\email_defaults()['enabled']);
        Functions\when('get_option')->justReturn([]);
        $sent = [];
        Functions\when('wp_mail')->alias(static function (...$args) use (&$sent) {
            $sent[] = $args;
            return true;
        });
        self::assertTrue(Design\email_dispatch('a@example.org','Subject','Body',[]));
        self::assertSame([['a@example.org','Subject','Body',[]]], $sent);
    }

    public function test_invalid_color_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Design\email_design(['header'=>'#000000;background:red']);
    }

    public function test_check_in_link_and_escaped_text(): void
    {
        Functions\when('home_url')->justReturn('https://example.org/');
        Functions\when('wp_parse_url')->alias('parse_url');
        Functions\when('esc_url')->alias(static fn($url) => htmlspecialchars($url, ENT_QUOTES));
        $html = Design\email_plain_markup("<script>test</script>\nhttps://example.org/?checkin=TEST&hour=2",Design\email_defaults());
        self::assertStringContainsString('&lt;script&gt;', $html);
        self::assertStringContainsString('href="https://example.org/?checkin=TEST&amp;hour=2"', $html);
        self::assertStringContainsString('>Check in</a>', $html);
    }
}
