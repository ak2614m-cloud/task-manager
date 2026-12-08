<?php

namespace App\Services;

use Anthropic\Client;

// Turns a sentence like "call the bank tomorrow, it's urgent" into task fields
// by asking Claude. Kept in its own class so the tests can swap it for a fake.
class AiTaskParser
{
    public function isConfigured(): bool
    {
        return ! empty(config('services.anthropic.key'));
    }

    /**
     * Returns ['title' => ..., 'description' => ..., 'priority' => ..., 'due_date' => ...]
     * or null if Claude refused or sent something we can't read.
     * API/network problems are thrown as exceptions.
     */
    public function parse(string $text): ?array
    {
        $client = new Client(apiKey: config('services.anthropic.key'));

        $today = now()->format('Y-m-d (l)'); // e.g. 2026-12-08 (Tuesday)

        $prompt = <<<PROMPT
        You help people add tasks to a to-do app. Read the user's note and turn it into one task.

        Today is {$today}. Use it to turn words like "tomorrow" or "next Friday" into a real date.

        Rules:
        - title: short and clear, max 80 characters, starting with a verb if possible.
        - description: any extra details from the note, or null if there are none.
        - priority: "high" if the note sounds urgent or important, "low" if it sounds optional
          or "whenever", otherwise "medium".
        - due_date: YYYY-MM-DD, or null if the note gives no date or deadline.

        User's note:
        {$text}
        PROMPT;

        $message = $client->messages->create(
            model: config('services.anthropic.model'),
            maxTokens: 16000,
            messages: [
                ['role' => 'user', 'content' => $prompt],
            ],
            outputConfig: [
                // This is a simple job, so low effort keeps it fast and cheap
                'effort' => 'low',
                // Structured output: Claude must reply with JSON matching this schema
                'format' => [
                    'type' => 'json_schema',
                    'schema' => [
                        'type' => 'object',
                        'properties' => [
                            'title' => ['type' => 'string'],
                            'description' => ['type' => ['string', 'null']],
                            'priority' => ['type' => 'string', 'enum' => ['low', 'medium', 'high']],
                            'due_date' => ['type' => ['string', 'null']],
                        ],
                        'required' => ['title', 'description', 'priority', 'due_date'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
        );

        // Claude can refuse a request. In that case there is no JSON to read.
        if ($message->stopReason === 'refusal') {
            return null;
        }

        // The reply is a list of blocks. We want the text one.
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $data = json_decode($block->text, true);

                return is_array($data) ? $data : null;
            }
        }

        return null;
    }
}
