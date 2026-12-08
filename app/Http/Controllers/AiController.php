<?php

namespace App\Http\Controllers;

use App\Models\Task;
use App\Services\AiTaskParser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class AiController extends Controller
{
    // POST /api/ai/parse-task  { "text": "remind me to file taxes by friday, urgent" }
    // Returns a draft task. Nothing is saved - the user checks the form and saves it.
    public function parseTask(Request $request, AiTaskParser $parser)
    {
        $request->validate([
            'text' => 'required|string|max:1000',
        ]);

        if (! $parser->isConfigured()) {
            return response()->json(['message' => 'AI is not configured.'], 503);
        }

        try {
            $draft = $parser->parse($request->text);
        } catch (\Throwable $e) {
            Log::warning('Claude request failed: '.$e->getMessage());

            return response()->json(['message' => 'AI is not available right now, please try again later.'], 503);
        }

        // Never trust AI output blindly - check it with the same rules as a normal task
        $validator = Validator::make($draft ?? [], [
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:5000',
            'priority' => ['required', Rule::in(Task::PRIORITIES)],
            'due_date' => 'nullable|date_format:Y-m-d',
        ]);

        if ($draft === null || $validator->fails()) {
            return response()->json(['message' => 'AI could not understand that, please try again.'], 422);
        }

        return response()->json($validator->validated());
    }
}
