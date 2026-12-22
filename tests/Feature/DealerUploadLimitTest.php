<?php

namespace Tests\Feature;

use App\Models\DealerApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use ReflectionMethod;
use ReflectionProperty;
use Symfony\Component\Console\Input\ArrayInput;
use Tests\TestCase;

class DealerUploadLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_serve_allows_a_full_project_plan_in_one_request(): void
    {
        $serve = clone Artisan::all()['serve'];
        $input = new ArrayInput(['--port' => '8007'], $serve->getDefinition());
        (new ReflectionProperty($serve, 'input'))->setValue($serve, $input);
        $command = (new ReflectionMethod($serve, 'serverCommand'))->invoke($serve);

        $this->assertContains('max_file_uploads='.max(64, (int) ini_get('max_file_uploads')), $command);
        $this->assertContains('127.0.0.1:8007', $command);
    }

    public function test_a_truncated_batch_is_rejected_before_saving_any_files(): void
    {
        $disk = Storage::fake('local');
        $url = route('dnd.dealer-development.store');
        $headers = ['Accept' => 'application/json', 'X-Upload-Count' => '21'];
        $this->actingAs(User::factory()->inventory()->create())->post($url, [], $headers)->assertForbidden();
        $this->actingAs(User::factory()->dnd()->create())->post($url, [
            'payload' => json_encode(['submit_action' => 'progress', 'section' => 'project-plan-billing']),
            'files' => ['pp_soa_statement_2' => UploadedFile::fake()->createWithContent('soa.pdf', "%PDF-1.4\n%%EOF")],
        ], $headers)->assertUnprocessable()->assertJsonValidationErrors('files');
        $this->assertDatabaseCount(DealerApplication::class, 0);
        $this->assertSame([], $disk->allFiles());
    }
}
