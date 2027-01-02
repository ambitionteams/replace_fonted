<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Owner 2026-12-18: client help docs, linked from the footer; every article renders and its buttons point at real routes. */
class DocsTest extends TestCase
{
    public function test_docs_index_and_every_article_render(): void
    {
        $this->get('/')->assertOk()->assertSee(route('docs'), false)->assertSee(route('mcp.page'), false)->assertSee('AI assistants (MCP)');
        $index = $this->get(route('docs'))->assertOk()->assertSee('Help docs');

        foreach (config('docs.articles') as $slug => $article) {
            $this->assertArrayHasKey($article['category'], config('docs.categories'), $slug);
            foreach ($article['links'] ?? [] as [$label, $route]) {
                $this->assertTrue(Route::has($route), "$slug links to missing route $route");
            }
            $index->assertSee(route('docs.show', $slug), false);
            $this->get(route('docs.show', $slug))->assertOk()
                ->assertSee(str_replace(':brand', config('ambition.brand'), $article['title']))
                ->assertDontSee(':brand')->assertDontSee('GST'); // GST only at sign-up and checkout
        }
        // Owner 2027-01-02: the drive commands for Remote Desktop, on and off, each with its own copy button.
        $this->get(route('docs.show', 'windows-rdp'))->assertSee('Recommended, if you need it')
            ->assertSee('data-copy="'.e('reg add "HKLM\SOFTWARE\Microsoft\Terminal Server Client" /v DisableDriveRedirection /t REG_DWORD /d 1 /f').'"', false)
            ->assertSee('/d 0 /f');
        $this->get('/docs/not-a-guide')->assertNotFound();
    }
}
