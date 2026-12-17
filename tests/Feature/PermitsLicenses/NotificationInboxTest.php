<?php

namespace Tests\Feature\PermitsLicenses;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationInboxTest extends TestCase
{
    use RefreshDatabase;

    public function test_permits_can_open_an_older_unread_alert_from_the_bell(): void
    {
        $officer = User::factory()->permitsLicenses()->create();
        for ($index = 0; $index <= 50; $index++) {
            $date = now()->subMinutes(51 - $index);
            $officer->notifications()->create([
                'id' => Str::uuid()->toString(),
                'type' => 'workflow_notice',
                'data' => ['title' => $index === 0 ? 'Older permit renewal alert' : "Recent notice {$index}"],
                'created_at' => $date,
                'read_at' => $index === 0 ? null : $date,
            ]);
        }

        $inbox = route('notifications.index');
        $unread = route('notifications.index', ['unread' => 1]);
        $this->actingAs($officer)->getJson(route('notifications.count'))->assertJsonPath('unread', 1);
        $this->get($inbox)->assertOk()->assertDontSee('Older permit renewal alert')->assertSee($unread);
        $this->get(route('notifications.index', ['page' => 2]))->assertOk()->assertSee('Older permit renewal alert');
        $this->get($unread)->assertOk()->assertSee('Older permit renewal alert')->assertDontSee('Recent notice 50');
    }
}
