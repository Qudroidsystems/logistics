<?php

namespace App\Modules\Support;

use App\Http\Controllers\FaqController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * The help assistant on the website (/help/assistant) and in the apps. With an AI key set (ANTHROPIC_API_KEY) it
 * answers in its own words, only from the FAQ, the contact details and, for a signed-in customer, their recent
 * orders; without one it finds the closest FAQ answer. Either way it offers a person when it can't help.
 */
class HelpAssistant
{
    public const HANDOFF = '[[PERSON]]';

    /**
     * @param  array<int, array{role:string, text:string}>  $history  earlier turns, oldest first
     * @return array{answer:string, handoff:bool, via:string, faq:array}
     */
    public function answer(string $question, ?int $userId = null, array $history = []): array
    {
        $question = mb_substr(trim($question), 0, 500);
        $faq = FaqController::published();
        $matches = self::match($question, $faq->all());
        if (config('services.anthropic.key')) {
            try {
                return $this->ai($question, $userId, $history, $faq->all()) + ['faq' => array_slice($matches, 0, 2)];
            } catch (Throwable $e) {
                Log::warning('Help assistant AI failed: '.$e->getMessage());
            }
        }
        if ($matches && $matches[0]['score'] >= 0.34) {
            return ['answer' => $matches[0]['answer'], 'handoff' => false, 'via' => 'faq', 'faq' => array_slice($matches, 1, 2)];
        }

        return ['answer' => __('I couldn\'t find an answer to that. A person from our team can help.'), 'handoff' => true, 'via' => 'faq', 'faq' => array_slice($matches, 0, 2)];
    }

    /**
     * Pure: FAQ entries ranked by how many of the question's words they share (question words count double).
     *
     * @return array<int, array{id:int, question:string, answer:string, score:float}>
     */
    public static function match(string $question, array $faq): array
    {
        $words = self::words($question);
        if (! $words) {
            return [];
        }
        $out = [];
        foreach ($faq as $f) {
            $q = self::words($f->question);
            $a = self::words($f->answer);
            $hits = 0.0;
            foreach ($words as $w) {
                $hits += in_array($w, $q, true) ? 2 : (in_array($w, $a, true) ? 1 : 0);
            }
            $score = $hits / (2 * count($words));
            if ($score > 0) {
                $out[] = ['id' => (int) $f->id, 'question' => $f->question, 'answer' => $f->answer, 'score' => round($score, 3)];
            }
        }
        usort($out, fn ($x, $y) => $y['score'] <=> $x['score']);

        return $out;
    }

    /** Pure: the meaningful words, lower case, simple plurals folded. */
    public static function words(string $s): array
    {
        static $stop = ['the', 'a', 'an', 'is', 'are', 'do', 'does', 'i', 'my', 'me', 'you', 'your', 'can', 'to', 'of', 'and', 'or', 'it', 'in', 'on', 'for',
            'how', 'what', 'when', 'where', 'why', 'with', 'be', 'we', 'our', 'at', 'from', 'by', 'this', 'that', 'if', 'get', 'there', 'any'];
        $w = preg_split('/[^a-z0-9]+/', mb_strtolower($s), -1, PREG_SPLIT_NO_EMPTY);
        $w = array_map(fn ($x) => match (true) {
            strlen($x) > 4 && preg_match('/(x|ch|sh|ss)es$/', $x) === 1 => substr($x, 0, -2),
            strlen($x) > 3 && str_ends_with($x, 's') && ! str_ends_with($x, 'ss') => substr($x, 0, -1),
            default => $x,
        }, $w);

        return array_values(array_unique(array_filter($w, fn ($x) => strlen($x) > 1 && ! in_array($x, $stop, true))));
    }

    private function ai(string $question, ?int $userId, array $history, array $faq): array
    {
        try {
            $brand = \App\Models\BrandSetting::forApp('customer')['name'] ?? config('app.name');
        } catch (Throwable) {
            $brand = config('app.name');
        }
        $facts = "FAQ:\n".collect($faq)->map(fn ($f) => "Q: {$f->question}\nA: {$f->answer}")->implode("\n\n");
        $contact = array_filter(['email' => config('booking.contact_email'), 'phone' => config('booking.contact_phone'), 'WhatsApp' => config('booking.whatsapp')]);
        $facts .= "\n\nContact: ".($contact ? collect($contact)->map(fn ($v, $k) => "$k $v")->implode(', ') : 'use the Help page');
        $facts .= "\nCash on delivery: ".(\App\Support\Cash::allowed() ? 'available' : 'not available; every delivery is paid online');
        if ($userId) {
            $orders = DB::table('orders as o')->join('shipments as s', 's.order_id', '=', 'o.id')->where('o.customer_id', $userId)
                ->orderByDesc('o.id')->limit(5)->get(['o.order_number', 's.tracking_code', 's.status', 'o.created_at']);
            $facts .= "\n\nThis customer's recent orders:\n".($orders->isEmpty() ? 'none' : $orders->map(fn ($o) => "{$o->order_number} (tracking {$o->tracking_code}): ".str_replace('_', ' ', $o->status).', booked '.substr((string) $o->created_at, 0, 10))->implode("\n"));
        }
        $system = "You are the help assistant for {$brand}, a delivery company. Answer the customer's question briefly and warmly, in plain words, "
            ."using ONLY the facts below. Never invent prices, times, policies or order details. If the facts don't answer it, or the customer wants a refund, "
            ."a complaint handled, an address changed or anything you can't do, say a person will help and end your reply with ".self::HANDOFF.". "
            ."Never ask for card numbers or passwords."
            .(app()->getLocale() === 'fr' ? ' Reply in French (Canadian French is fine), whatever language the facts are in.' : '')."\n\n".$facts;
        $messages = [];
        foreach (array_slice($history, -6) as $h) {
            $messages[] = ['role' => $h['role'] === 'assistant' ? 'assistant' : 'user', 'content' => mb_substr((string) $h['text'], 0, 1000)];
        }
        $messages[] = ['role' => 'user', 'content' => $question];
        // The API wants turns to alternate, starting with the customer.
        $clean = [];
        foreach ($messages as $m) {
            if ($clean && end($clean)['role'] === $m['role']) {
                $clean[count($clean) - 1]['content'] .= "\n".$m['content'];
            } elseif ($clean || $m['role'] === 'user') {
                $clean[] = $m;
            }
        }
        $r = Http::timeout(25)->withHeaders(['x-api-key' => (string) config('services.anthropic.key'), 'anthropic-version' => '2023-06-01'])
            ->post('https://api.anthropic.com/v1/messages', ['model' => (string) config('services.anthropic.model'), 'max_tokens' => 400, 'system' => $system, 'messages' => $clean]);
        if (! $r->successful()) {
            throw new \RuntimeException('HTTP '.$r->status());
        }
        $text = trim(collect((array) $r->json('content'))->where('type', 'text')->pluck('text')->implode("\n"));
        $handoff = str_contains($text, self::HANDOFF);

        return ['answer' => trim(str_replace(self::HANDOFF, '', $text)) ?: __('A person from our team can help with that.'), 'handoff' => $handoff, 'via' => 'ai'];
    }

    /** A signed-in customer asked for a person: open a help request with the conversation in it. */
    public function handOff(int $userId, array $history): string
    {
        $body = "From the help assistant:\n\n".collect(array_slice($history, -10))->map(fn ($h) => ($h['role'] === 'assistant' ? 'Assistant: ' : 'Customer: ').Str::limit((string) $h['text'], 600))->implode("\n");

        return app(SupportService::class)->open($userId, 'other', $body, null, 'assistant');
    }
}
