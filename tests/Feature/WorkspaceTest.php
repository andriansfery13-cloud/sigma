<?php

namespace Tests\Feature;

use App\Domain\Insights;
use App\Domain\Publisher;
use App\Domain\Warning;
use App\Models\Record;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class WorkspaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed();
        $this->actingAs(User::first());
    }

    public function test_pages()
    {
        foreach (explode(' ', 'dashboard contents calendar media inbox categories complaints analytics viral trends alerts reports assistant settings audit export') as $page) {
            $this->get('/'.$page)->assertOk();
        }
    }

    public function test_isolation()
    {
        $id = Record::scoped(1, 'comment')->first()->id;
        $this->post('/switch', ['org' => 2])->assertRedirect();
        $this->post('/action/connect', ['account' => 'Instagram'])->assertSessionHasNoErrors();
        $this->post('/action/ticket', ['account' => 'Instagram', 'id' => $id, 'priority' => 'normal'])->assertNotFound();
        $this->get('/export')->assertDontSee('12500');
        $this->actingAs(User::where('name', 'Viewer')->first())->post('/switch', ['org' => 2])->assertForbidden();
    }

    public function test_viewer()
    {
        $this->actingAs(User::where('name', 'Viewer')->first());
        foreach (['inbox', 'settings', 'export', 'media', 'audit'] as $page) {
            $this->get('/'.$page)->assertForbidden();
        }$this->post('/action/save')->assertForbidden();
    }

    public function test_pipeline()
    {
        $v = ['account' => 'Instagram', 'title' => 'Uji', 'caption' => 'Tes'];
        $this->post('/action/save', $v)->assertSessionHasNoErrors();
        $m = Record::scoped(1, 'content')->firstOrFail();
        $v['id'] = $m->id;
        $this->post('/action/approve', $v)->assertConflict();
        foreach (['submit', 'approve', 'save', 'submit', 'approve', 'schedule'] as $action) {
            $this->post('/action/'.$action, $v + ['due' => now('Asia/Jakarta')->addMinutes(3)->format('Y-m-d\\TH:i')])->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->travel(5)->minutes();
        Publisher::run();
        Publisher::run();
        $this->assertSame('published', $m->refresh()->status);
        $this->assertEquals(1, Record::scoped(1, 'post')->where('data->target', $m->id)->count());
    }

    public function test_ticket()
    {
        $v = ['id' => Record::scoped(1, 'comment')->first()->id, 'account' => 'Instagram', 'priority' => 'tinggi'];
        $this->post('/action/ticket', $v)->assertSessionHasNoErrors();
        $this->post('/action/ticket', $v)->assertSessionHasErrors();
        $v['id'] = Record::scoped(1, 'ticket')->sole()->id;
        foreach (['verified', 'assigned', 'in_progress', 'resolved', 'closed'] as $s) {
            $this->post('/action/transition', $v + ['next' => $s, 'assigned' => 5, 'department' => 'PU', 'note' => 'uji'])->assertRedirect()->assertSessionHasNoErrors();
        }
    }

    public function test_metrics()
    {
        $this->assertNull(Insights::rate(2, 0));
        $x = ['velocity' => 2, 'share' => 1, 'save' => 0];
        $this->assertEquals(50, Insights::score($x, array_fill(0, 20, $x))['score']);
        $this->assertNull(Insights::score($x, array_fill(0, 19, $x))['score']);
    }

    public function test_exports()
    {
        foreach (['pdf' => '%PDF', 'xlsx' => 'PK', 'docx' => 'PK', 'csv' => 'SIGMA'] as $format => $magic) {
            $response = $this->get('/export?format='.$format)->assertOk();
            $this->assertStringContainsString($magic, substr($response->streamedContent(), 0, 100));
        }
    }

    public function test_alert()
    {
        $a = Record::scoped(1, 'account')->where('account', 'Instagram')->first();
        $a->update(['data' => ['threshold' => 1]]);
        Warning::run();
        Warning::run();
        $this->assertEquals(2, Record::scoped(1, 'alert')->count());
    }

    public function test_private_media()
    {
        Storage::fake('local');
        $params = ['account' => 'Instagram', 'rights' => true];
        $this->post('/action/upload', $params + ['file' => UploadedFile::fake()->create('bad.php', 1, 'text/plain')])->assertSessionHasErrors('file');
        $this->post('/action/upload', $params + ['file' => UploadedFile::fake()->image('test.jpg')])->assertSessionHasNoErrors();
        $asset = Record::scoped(1, 'media')->sole();
        $url = URL::temporarySignedRoute('asset.private', now()->addMinutes(10), ['id' => $asset->id]);
        $this->get($url)->assertOk();
        $this->post('/switch', ['org' => 2]);
        $this->get($url)->assertNotFound();
    }

    public function test_category_lifecycle()
    {
        $v = ['account' => 'Instagram', 'title' => 'Uji', 'priority' => 2, 'active' => true];
        $this->post('/action/category', $v)->assertSessionHasNoErrors();
        $m = Record::scoped(1, 'category')->where('data->title', 'Uji')->sole();
        $v['id'] = $m->id;
        $v['active'] = false;
        $this->post('/action/category', $v)->assertSessionHasNoErrors();
        $this->assertEquals('nonaktif', $m->refresh()->status);
        $this->post('/action/remove', $v)->assertSessionHasNoErrors();
        $this->assertModelMissing($m);
    }
}
