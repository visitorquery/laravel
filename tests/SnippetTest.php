<?php

namespace VisitorQuery\Laravel\Tests;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;

class SnippetTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        Route::middleware('web')->get('/page', fn () => Blade::render('<body>@visitorquery</body>'));
        Route::get('/stateless', fn () => Blade::render('@visitorquery'));
    }

    public function test_it_runs_the_script_with_the_public_key_and_a_stable_random_session_id(): void
    {
        $html = $this->get('/page')->assertOk()->getContent();
        $id = session('visitorquery.session_id');

        $this->assertTrue(Str::isUuid($id));
        $this->assertNotSame(session()->getId(), $id);
        $this->assertStringContainsString('<script src="https://cdn.visitorquery.com/visitorquery.js"></script>', $html);
        $this->assertStringContainsString('window.VisitorQuery.run({"ApiKey":"public-key","SessionId":"'.$id.'"})', $html);

        $this->assertStringContainsString($id, $this->get('/page')->getContent());
    }

    public function test_no_secret_reaches_the_page(): void
    {
        $html = $this->get('/page')->getContent();

        $this->assertStringNotContainsString('dev-key', $html);
        $this->assertStringNotContainsString('private-key', $html);
    }

    public function test_the_session_id_survives_login_and_changes_on_logout(): void
    {
        $this->get('/page');
        $id = session('visitorquery.session_id');

        session()->regenerate();
        $this->assertStringContainsString($id, $this->get('/page')->getContent());

        session()->invalidate();
        $this->assertStringNotContainsString($id, $this->get('/page')->getContent());
    }

    public function test_endpoint_values_are_escaped(): void
    {
        config(['visitorquery.endpoint' => '</script>']);

        $html = $this->get('/page')->getContent();

        $this->assertStringContainsString('"Endpoint":"\u003C\/script\u003E"', $html);
        $this->assertSame(2, substr_count($html, '</script>'));
    }

    public function test_the_csp_nonce_is_added_to_both_tags(): void
    {
        Vite::useCspNonce('abc');

        $this->assertSame(2, substr_count($this->get('/page')->getContent(), 'nonce="abc"'));
    }

    public function test_nothing_is_rendered_when_disabled(): void
    {
        config(['visitorquery.enabled' => false]);

        $this->assertSame('<body></body>', $this->get('/page')->getContent());
    }

    public function test_it_explains_why_it_cannot_run_instead_of_breaking_the_page(): void
    {
        $this->get('/stateless')->assertOk()->assertSee('<!-- VisitorQuery: this request has no session -->', false);

        config(['visitorquery.public_key' => null]);
        $this->get('/page')->assertOk()->assertSee('VISITORQUERY_PUBLIC_KEY is not set')->assertDontSee('<script', false);
    }
}
