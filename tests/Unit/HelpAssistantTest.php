<?php

namespace Tests\Unit;

use App\Modules\Support\HelpAssistant;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The help assistant: the FAQ match without an AI key, and the AI answer with one. */
class HelpAssistantTest extends TestCase
{
    private function faq(): array
    {
        return [
            (object) ['id' => 1, 'question' => 'How can I pay?', 'answer' => 'By card online or Interac e-Transfer. Drivers don\'t collect cash.'],
            (object) ['id' => 2, 'question' => 'How do I track my order?', 'answer' => 'Enter your tracking code on the Track a delivery page.'],
            (object) ['id' => 3, 'question' => 'What can\'t I send?', 'answer' => 'Nothing dangerous. Partner stores don\'t accept groceries, furniture or liquids.'],
        ];
    }

    public function test_match_ranks_by_shared_words(): void
    {
        $m = HelpAssistant::match('where is my order, how do I track it', $this->faq());
        $this->assertSame(2, $m[0]['id']);
        $this->assertSame(3, HelpAssistant::match('can stores take groceries?', $this->faq())[0]['id']);
        $this->assertSame([], HelpAssistant::match('the and of', $this->faq()));
        $this->assertSame(['parcel', 'box'], HelpAssistant::words('Parcels and boxes'));
    }

    public function test_ai_answer_and_handoff_marker(): void
    {
        config(['services.anthropic.key' => 'k', 'services.anthropic.model' => 'claude-haiku-5-5']);
        Http::fake(['api.anthropic.com/*' => Http::sequence()
            ->push(['content' => [['type' => 'text', 'text' => 'You can pay by card online.']]])
            ->push(['content' => [['type' => 'text', 'text' => 'A person will sort out your refund. '.HelpAssistant::HANDOFF]]])
            ->push([], 500)]);
        $a = app(HelpAssistant::class);
        $r = $this->invoke($a, 'How do I pay?');
        $this->assertSame(['You can pay by card online.', false, 'ai'], [$r['answer'], $r['handoff'], $r['via']]);
        $r = $this->invoke($a, 'I want a refund', [['role' => 'assistant', 'text' => 'Hi'], ['role' => 'user', 'text' => 'hello']]);
        $this->assertTrue($r['handoff']);
        $this->assertStringNotContainsString(HelpAssistant::HANDOFF, $r['answer']);
        Http::assertSent(fn ($req) => $req['messages'][0]['role'] === 'user');
    }

    private function invoke(HelpAssistant $a, string $q, array $history = []): array
    {
        $m = new \ReflectionMethod($a, 'ai');

        return $m->invoke($a, $q, null, $history, $this->faq());
    }
}
