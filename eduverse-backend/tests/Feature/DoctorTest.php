<?php

namespace Tests\Feature;

class DoctorTest extends EduverseTestCase
{
    public function test_unsafe_production_config_fails(): void
    {
        $this->app['env'] = 'production';
        config(['app.debug' => true, 'app.url' => 'http://example.uz', 'mail.default' => 'log']);

        $this->artisan('eduverse:doctor')->assertFailed();
    }

    public function test_safe_production_config_passes(): void
    {
        $this->app['env'] = 'production';
        config([
            'app.debug' => false,
            'app.url' => 'https://api.eduverse.uz',
            'eduverse.frontend_url' => 'https://eduverse.uz',
            'eduverse.auth.expose_codes' => false,
            'queue.default' => 'database',
            'mail.default' => 'smtp',
            'mail.from.address' => 'noreply@eduverse.uz',
        ]);

        $this->artisan('eduverse:doctor')->assertSuccessful();
    }

    public function test_local_warnings_do_not_fail(): void
    {
        config(['app.debug' => true, 'mail.default' => 'log']);

        $this->artisan('eduverse:doctor')->assertSuccessful();
    }
}
