<?php
namespace AdorationScheduler\Tests\Unit\Regression;

use AdorationScheduler\Core\Plugin;
use AdorationScheduler\Tests\Support\AdorationTestCase;
use Brain\Monkey\Functions;

final class PageAssetsTest extends AdorationTestCase {
    public function test_plain_pages_skip_assets_but_shortcodes_and_redirects_keep_them(): void {
        Functions\when('is_admin')->justReturn(false);
        $post = (object)['post_content'=>'Parish news'];
        Functions\when('get_post')->justReturn($post);
        $this->assertFalse(Plugin::needs_assets());
        $post->post_content = '[adoration_schedule]';
        $this->assertTrue(Plugin::needs_assets());
        $post->post_content = '';
        $_COOKIE['adoration_scheduler_toast'] = 'pending';
        try {
            $this->assertTrue(Plugin::needs_assets());
        } finally {
            unset($_COOKIE['adoration_scheduler_toast']);
        }
    }

    public function test_admin_assets_stay_on_plugin_screens(): void {
        Functions\when('is_admin')->justReturn(true);
        $original = $_GET;
        try {
            $_GET['page'] = 'other_plugin';
            $this->assertFalse(Plugin::needs_assets());
            $_GET['page'] = 'adoration_scheduler_dashboard';
            $this->assertTrue(Plugin::needs_assets());
        } finally {
            $_GET = $original;
        }
    }
}
