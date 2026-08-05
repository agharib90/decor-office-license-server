<?php

namespace Tests\Feature;

use Tests\TestCase;

class ProductionPackagingTest extends TestCase
{
    public function test_production_compose_is_immutable_non_root_and_secret_external(): void
    {
        $compose = file_get_contents(base_path('compose.production.yml'));
        $dockerfile = file_get_contents(base_path('Dockerfile'));
        $nginx = file_get_contents(base_path('docker/nginx/production.conf'));

        $this->assertStringContainsString('APP_ENV: production', $compose);
        $this->assertStringContainsString('APP_DEBUG: "false"', $compose);
        $this->assertStringContainsString('read_only: true', $compose);
        $this->assertStringContainsString('cap_drop: [ALL]', $compose);
        $this->assertStringContainsString('no-new-privileges:true', $compose);
        $this->assertStringContainsString('external: true', $compose);
        $this->assertStringNotContainsString('./:/var/www/html', $compose);
        $this->assertStringContainsString('FROM runtime AS production', $dockerfile);
        $this->assertStringContainsString('USER www-data', $dockerfile);
        $this->assertStringContainsString('default-mysql-client', $dockerfile);
        $this->assertStringContainsString('location ^~ /storage/ { return 404; }', $nginx);
        $this->assertStringContainsString('fastcgi_param HTTP_X_FORWARDED_PROTO', $nginx);
    }

    public function test_local_example_uses_the_documented_development_url(): void
    {
        $environment = file_get_contents(base_path('.env.example'));
        $this->assertStringContainsString('APP_URL=http://localhost:7777', $environment);
        $this->assertStringNotContainsString('APP_DEBUG=false', $environment);
    }
}
