<?php

use App\Models\Task;
use App\Models\User;
use App\Services\AiTaskParser;
use Illuminate\Support\Facades\Http;

// We never call the real Claude API in tests. Instead we replace
// AiTaskParser with a fake that returns whatever the test wants.
function fakeParser(?array $result, bool $configured = true): void
{
    $fake = Mockery::mock(AiTaskParser::class);
    $fake->shouldReceive('isConfigured')->andReturn($configured);
    $fake->shouldReceive('parse')->andReturn($result);

    app()->instance(AiTaskParser::class, $fake);
}

beforeEach(function () {
    $this->token = auth('api')->login(User::factory()->create());
});

test('ai parsing needs a token', function () {
    resetAuth();

    $this->postJson('/api/ai/parse-task', ['text' => 'buy milk'])->assertUnauthorized();
});

test('ai parsing needs some text', function () {
    $this->withToken($this->token)
        ->postJson('/api/ai/parse-task', ['text' => ''])
        ->assertStatus(422);
});

test('ai returns a task draft', function () {
    fakeParser([
        'title' => 'File taxes',
        'description' => null,
        'priority' => 'high',
        'due_date' => '2026-12-11',
    ]);

    $this->withToken($this->token)
        ->postJson('/api/ai/parse-task', ['text' => 'file taxes by friday, urgent'])
        ->assertOk()
        ->assertJson([
            'title' => 'File taxes',
            'priority' => 'high',
            'due_date' => '2026-12-11',
        ]);
});

test('ai draft is not saved as a task', function () {
    fakeParser(['title' => 'Something', 'description' => null, 'priority' => 'low', 'due_date' => null]);

    $this->withToken($this->token)->postJson('/api/ai/parse-task', ['text' => 'something']);

    expect(Task::count())->toBe(0);
});

test('a bad ai answer gives a friendly 422', function () {
    fakeParser(['title' => '', 'description' => null, 'priority' => 'super', 'due_date' => 'next week']);

    $this->withToken($this->token)
        ->postJson('/api/ai/parse-task', ['text' => 'hmm'])
        ->assertStatus(422)
        ->assertJsonPath('message', 'AI could not understand that, please try again.');
});

test('a refused or unreadable ai answer gives a 422', function () {
    fakeParser(null);

    $this->withToken($this->token)
        ->postJson('/api/ai/parse-task', ['text' => 'hmm'])
        ->assertStatus(422);
});

test('ai returns 503 when no api key is set', function () {
    fakeParser(null, configured: false);

    $this->withToken($this->token)
        ->postJson('/api/ai/parse-task', ['text' => 'buy milk'])
        ->assertStatus(503)
        ->assertJsonPath('message', 'AI is not configured.');
});

test('ai returns 503 when the api call fails', function () {
    $fake = Mockery::mock(AiTaskParser::class);
    $fake->shouldReceive('isConfigured')->andReturn(true);
    $fake->shouldReceive('parse')->andThrow(new RuntimeException('network down'));
    app()->instance(AiTaskParser::class, $fake);

    $this->withToken($this->token)
        ->postJson('/api/ai/parse-task', ['text' => 'buy milk'])
        ->assertStatus(503);
});

test('ai parsing is rate limited so nobody can run up the api bill', function () {
    fakeParser(['title' => 'Something', 'description' => null, 'priority' => 'low', 'due_date' => null]);

    for ($i = 0; $i < 10; $i++) {
        $this->withToken($this->token)->postJson('/api/ai/parse-task', ['text' => 'x'])->assertOk();
    }

    $this->withToken($this->token)->postJson('/api/ai/parse-task', ['text' => 'x'])->assertStatus(429);
});

test('gemini is used when only a gemini key is set', function () {
    config(['services.anthropic.key' => null, 'services.gemini.key' => 'test-key']);

    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [[
                'content' => ['parts' => [['text' => '{"title":"Buy milk","description":null,"priority":"low","due_date":null}']]],
            ]],
        ]),
    ]);

    $this->withToken($this->token)
        ->postJson('/api/ai/parse-task', ['text' => 'buy milk'])
        ->assertOk()
        ->assertJson(['title' => 'Buy milk', 'priority' => 'low']);

    Http::assertSent(fn ($request) => $request->hasHeader('x-goog-api-key', 'test-key'));
});

test('a blocked gemini answer gives a 422', function () {
    config(['services.anthropic.key' => null, 'services.gemini.key' => 'test-key']);

    Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['promptFeedback' => ['blockReason' => 'SAFETY']])]);

    $this->withToken($this->token)
        ->postJson('/api/ai/parse-task', ['text' => 'hmm'])
        ->assertStatus(422);
});

test('a gemini server error gives a 503', function () {
    config(['services.anthropic.key' => null, 'services.gemini.key' => 'test-key']);

    Http::fake(['generativelanguage.googleapis.com/*' => Http::response([], 500)]);

    $this->withToken($this->token)
        ->postJson('/api/ai/parse-task', ['text' => 'buy milk'])
        ->assertStatus(503);
});
