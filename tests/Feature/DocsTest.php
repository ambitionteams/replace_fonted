<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Owner 2026-12-18: client help docs, linked from the footer; every article renders and its buttons point at real routes. */
class DocsTest extends TestCase
{
    public function test_docs_index_and_every_article_render(): void
    {
        $this->get('/')->assertOk()->assertSee(route('docs'), false)->assertSee(route('docs.show', 'ai-assistants'), false)->assertSee('AI assistants (MCP)');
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
        $this->get('/docs/not-a-guide')->assertNotFound();
    }
}
