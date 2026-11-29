<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Yapay zeka ayarı bütün uygulamanın anahtarlarını değiştirir: uçlar yalnız süper admine açık olmalı (uzman rolleri değil). */
class PkAiSettingsRouteTest extends TestCase
{
    public function test_yapay_zeka_ayari_yalniz_super_admin(): void
    {
        foreach (['GET', 'PATCH'] as $method) {
            $route = Route::getRoutes()->match(request()->create('/api/pk-ai-settings', $method));
            $roles = collect($route->gatherMiddleware())->filter(fn ($m) => is_string($m) && str_starts_with($m, 'web-role:'))->values();

            $this->assertSame(['web-role:super-admin'], $roles->all(), "$method pk-ai-settings");
            $this->assertContains('auth:sanctum', $route->gatherMiddleware());
        }
    }
}
