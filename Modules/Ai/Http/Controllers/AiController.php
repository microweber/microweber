<?php

namespace Modules\Ai\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Http\Request;
use Modules\Ai\Facades\Ai;
use Modules\Ai\Facades\AiImages;
use Modules\Ai\Models\AgentChat;
use Modules\Ai\Models\AgentChatMessage;
use Modules\Ai\Services\AgentFactory;
use Modules\Ai\Support\CssVarsHint;
use Modules\Ai\Support\LibrariesHint;
use NeuronAI\Chat\Messages\UserMessage;

class AiController extends Controller
{
    use CssVarsHint;
    use LibrariesHint;

    public function generateImage(Request $request)
    {
        $rules = [
            'messages' => 'required|array',
            'options' => 'sometimes|array',

        ];
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->toArray()
            ], 422);
        }


        $request->validate($rules);


        if (!$request->input('messages')) {
            return response()->json([
                'success' => false,
                'message' => 'Messages are required'
            ], 422);
        }

        $messages = $request->input('messages');
         $validator = \Illuminate\Support\Facades\Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->toArray()
            ], 422);
        }

         $imageUrl = $request->input('url');
        $options = $request->input('options', []);


        if ($imageUrl) {
            $options['image'] = $imageUrl;
        }

        try {
            // Process the image with AI
            $response = AiImages::generateImage($messages, $options);

            $result = [
                'success' => true,
                'data' => $response,

            ];


            // Add the URL to the frontend response if available
            if (isset($response['url'])) {
                $result['url'] = $response['url'];
            }

            return response()->json($result);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => (config('app.debug') ? $e->getMessage() : 'An unexpected error occurred.')
            ], 500);
        }
    }

    public function chat(Request $request)
    {
        $rules = [
            'messages' => 'required|array',
            'messages.*.role' => 'sometimes|string|in:system,user,assistant,function',
            'messages.*.content' => 'sometimes|string',
            'messages.*.name' => 'sometimes|string',
            'options' => 'sometimes|array',
            'options.functions' => 'sometimes|array',
            'options.function_call' => 'sometimes|string',
            'options.model' => 'sometimes|string',
            'options.temperature' => 'sometimes|numeric',
            'options.max_tokens' => 'sometimes|integer',
        ];
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->toArray()
            ], 422);
        }


        $request->validate($rules);


        if (!$request->input('messages')) {
            return response()->json([
                'success' => false,
                'message' => 'Messages are required'
            ], 422);
        }

        $messages = $request->input('messages');
        $options = $request->input('options', []);

        $response = Ai::sendToChat($messages, $options);



        if (is_string($response)) {
            $response = @json_decode($response);
        }

        try {

            return response()->json([
                'success' => true,
                'data' => $response
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => (config('app.debug') ? $e->getMessage() : 'An unexpected error occurred.')
            ], 500);
        }
    }

    /**
     * Rewrite a piece of text according to an instruction.
     *
     * task-2026-09-29-rewrite — the Live Edit text toolbar's ✦ Rewrite used to
     * open the full Quick-AI chat panel and stream the edit there. That is
     * heavyweight for a one-shot "simplify / paraphrase / fix grammar" on a
     * single block, so the toolbar now calls this dedicated endpoint and
     * replaces the selected element's text inline. Returns ONLY the rewritten
     * text (already normalized to a plain string) so the client can drop it
     * straight into the element.
     */
    public function rewriteText(Request $request)
    {
        $rules = [
            'text' => 'required|string|max:20000',
            'instruction' => 'required|string|max:2000',
        ];

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->toArray(),
            ], 422);
        }

        $text = trim((string) $request->input('text'));
        $instruction = trim((string) $request->input('instruction'));

        if ($text === '') {
            return response()->json([
                'success' => false,
                'message' => 'No text to rewrite',
            ], 422);
        }

        $system = 'You are a text rewriting assistant embedded in a website editor. '
            . 'Rewrite the text the user provides according to their instruction. '
            . 'Return ONLY the rewritten text — no preamble, no surrounding quotes, '
            . 'no markdown, no explanation. Preserve the original language of the text '
            . 'and keep it roughly the same length unless the instruction asks otherwise.';

        $messages = [
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => $instruction . "\n\nText:\n" . $text],
        ];

        try {
            $response = Ai::sendToChat($messages, []);

            // sendToChat returns string|array (array for function/tool calls).
            if (is_array($response)) {
                $response = $response['content'] ?? ($response['text'] ?? '');
            }
            $rewritten = is_string($response) ? trim($response) : '';

            // Models sometimes wrap the whole reply in matching quotes — strip a
            // single surrounding pair only (never touch inner apostrophes).
            if (strlen($rewritten) >= 2) {
                $first = $rewritten[0];
                $last = $rewritten[strlen($rewritten) - 1];
                if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                    $rewritten = trim(substr($rewritten, 1, -1));
                }
            }

            if ($rewritten === '') {
                return response()->json([
                    'success' => false,
                    'message' => 'The AI returned an empty response',
                ], 502);
            }

            return response()->json([
                'success' => true,
                'text' => $rewritten,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => (config('app.debug') ? $e->getMessage() : 'An unexpected error occurred.'),
            ], 500);
        }
    }

    /**
     * Chat with AI agent using persistent memory/history
     */
    public function agentChat(Request $request)
    {
        $rules = [
            'message' => 'required|string|max:2000',
            'agent_type' => 'required|string|in:general,content,customer,shop,media,liveedit',
            'chat_id' => 'sometimes|integer|exists:agent_chats,id',
            'chat_title' => 'sometimes|string|max:255',
            'content_id' => 'sometimes|integer',
            'options' => 'sometimes|array',
        ];

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->toArray()
            ], 422);
        }

        try {
            $agentFactory = app(AgentFactory::class);
            $userId = auth()->id();
            $message = $request->input('message');
            $agentType = $request->input('agent_type');
            $chatId = $request->input('chat_id');
            $chatTitle = $request->input('chat_title', 'AI Chat - ' . now()->format('M j, H:i'));

            // Get or create chat
            if ($chatId) {
                $chat = AgentChat::findOrFail($chatId);

                // Verify user has access to this chat
                if ($chat->user_id && $chat->user_id !== $userId) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Unauthorized access to chat'
                    ], 403);
                }
                // Never run a different agent than the surface asked for: if the
                // resumed chat belongs to another agent_type, its (wrong) tool set
                // would be used. Start a fresh chat of the requested type instead.
                if (!empty($agentType) && $chat->agent_type !== $agentType) {
                    $chat = $agentFactory->createOrGetChat(
                        agentType: $agentType,
                        title: $chatTitle,
                        userId: $userId
                    );
                }
            } else {
                $chat = $agentFactory->createOrGetChat(
                    agentType: $agentType,
                    title: $chatTitle,
                    userId: $userId
                );
            }

            // Create agent with chat history
            $agent = $agentFactory->agentWithChat($chat);

            // Collect the tool calls the agent makes this turn. The Live-Edit
            // tools are side-effect-free command emitters; the canvas applies the
            // collected { tool, args } to the real DOM and marks them dirty for the
            // normal Live-Edit SAVE.
            $toolCallCollector = new \Modules\Ai\Services\ToolCallCollector();
            $agent->observe($toolCallCollector);

            // Save user message to database
            $userMessage = AgentChatMessage::create([
                'chat_id' => $chat->id,
                'role' => 'user',
                'content' => $message,
                'metadata' => [
                    'user_id' => $userId,
                    'timestamp' => now()->toISOString(),
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                ],
            ]);

            // Process with agent (which will use chat history). For Live-Edit,
            // prepend the page context so the model knows which page it is editing
            // and can pass content_id to tools that need it.
            $contentId = (int) $request->input('content_id', 0);
            $promptText = $message;
            if ($agentType === 'liveedit' && $contentId > 0) {
                $promptText = "[Live-Edit context: you are editing the page with content_id={$contentId}. Pass this content_id to any tool that needs it.]\n\n" . $message;
            }
            $neuronMessage = new UserMessage($promptText);
            $response = $agent->chat($neuronMessage)->getMessage();

            // Extract response content
            $responseContent = '';
            if ($response instanceof \NeuronAI\Chat\Messages\Message) {
                $responseContent = $this->stripModelControlTokens((string) $response->getContent());
            } elseif (is_string($response)) {
                $responseContent = $this->stripModelControlTokens($response);
            } else {
                $responseContent = 'I processed your message but couldn\'t generate a proper response.';
            }

            // NeuronAI v4 auto-persists the assistant turn to the chat's message
            // store, so we no longer create it here (that produced a duplicate
            // assistant row). Read back the persisted row for its id.
            $assistantMessage = $chat->messages()
                ->where('role', 'assistant')
                ->orderByDesc('id')
                ->first();

            return response()->json([
                'success' => true,
                'data' => [
                    'response' => $responseContent,
                    'chat_id' => $chat->id,
                    'message_id' => $assistantMessage?->id,
                    'agent_type' => $agentType,
                    'chat_title' => $chat->title,
                    'message_count' => $chat->getMessageCount(),
                    // Ordered tool calls this turn: [{tool, args}]. The Live-Edit
                    // canvas applies these to the real DOM (apply_css, etc.).
                    'edits' => $toolCallCollector->all(),
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error processing agent chat: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Streaming Live-Edit chat over Server-Sent Events.
     *
     * The Live-Edit tools are frontend tools: the model calls them, and this
     * endpoint streams each call to the browser as an `event: tool` frame the
     * instant it happens, so the canvas applies the edit live (see mw-ai.js
     * frontendTools). The whole page canvas is passed up as context so the model
     * writes correct selectors. Backend tools/agents are unchanged.
     */
    public function agentChatStream(Request $request)
    {
        $rules = [
            'message' => 'required|string|max:4000',
            'agent_type' => 'sometimes|string|in:general,content,customer,shop,media,liveedit',
            'chat_id' => 'sometimes|integer|exists:agent_chats,id',
            'chat_title' => 'sometimes|string|max:255',
            'content_id' => 'sometimes|integer',
            'canvas_html' => 'sometimes|string',
            'screenshot' => 'sometimes|string',
            'reference_images' => 'sometimes|array|max:4',
            'reference_images.*' => 'string',
        ];

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->toArray(),
            ], 422);
        }

        $userId = auth()->id();
        $message = $request->input('message');
        $agentType = $request->input('agent_type', 'liveedit');
        $chatId = $request->input('chat_id');
        // Title new sessions by their first message so they are recognizable in
        // the resume list; fall back to a timestamp for empty/image-only turns.
        $chatTitle = $request->input('chat_title')
            ?: (trim((string) $message) !== ''
                ? \Illuminate\Support\Str::limit(trim((string) $message), 48)
                : 'Live Edit - ' . now()->format('M j, H:i'));
        $contentId = (int) $request->input('content_id', 0);
        $canvasHtml = (string) $request->input('canvas_html', '');
        $screenshot = (string) $request->input('screenshot', '');
        $referenceImages = (array) $request->input('reference_images', []);
        $lastModule = (array) $request->input('last_module', []);
        $editFields = (array) $request->input('edit_fields', []);
        $computedStyles = (array) $request->input('computed_styles', []);
        $cssVars = (array) $request->input('css_vars', []);
        $currentAiCss = (string) $request->input('current_ai_css', '');
        $currentAiPageCss = (string) $request->input('current_ai_page_css', '');
        $selectedElement = (array) $request->input('selected_element', []);
        $selectedLayout = (array) $request->input('selected_layout', []);
        // JS libraries detected as loaded on the live page (gsap, ScrollTrigger,
        // jQuery, …) so the model can use them in apply_js instead of guessing.
        $libraries = (array) $request->input('libraries', []);
        // The template the open page uses, so create_content makes new pages on the
        // SAME template (consistent design) instead of the site default.
        $editingTemplate = '';
        try {
            if ($contentId > 0) {
                $oc = \Modules\Content\Models\Content::find($contentId);
                if ($oc && !empty($oc->active_site_template)) { $editingTemplate = (string) $oc->active_site_template; }
            }
            if ($editingTemplate === '' && function_exists('get_option')) { $editingTemplate = (string) get_option('current_template', 'template'); }
        } catch (\Throwable $e) {}

        // Bind the live canvas context for this request so the read tools
        // (get_dom, get_edit_fields, get_computed_styles, get_css_vars,
        // get_selected_element, get_selected_layout) can return the real current
        // page state.
        app()->instance('mw.ai.liveedit.context', [
            'dom' => $canvasHtml,
            'edit_fields' => $editFields,
            'computed_styles' => $computedStyles,
            'css_vars' => $cssVars,
            'current_ai_css' => $currentAiCss,
            'current_ai_page_css' => $currentAiPageCss,
            'selected_element' => $selectedElement,
            'selected_layout' => $selectedLayout,
            'libraries' => $libraries,
            'editing_template' => $editingTemplate,
        ]);

        $response = new \Symfony\Component\HttpFoundation\StreamedResponse(function () use (
            $userId, $message, $agentType, $chatId, $chatTitle, $contentId, $canvasHtml, $screenshot, $referenceImages, $lastModule, $libraries, $request,
            // These are read inside the closure body (the Live-Edit preamble builder):
            // $cssVars at formatCssVarsHint() and $selectedElement at the "user has
            // SELECTED an element" hint. Missing from the use() list, $cssVars threw
            // "Undefined variable $cssVars" (promoted to ErrorException → the error
            // chip in the AI chat), and $selectedElement silently fell through its
            // `?? ''` guards so the selected-element context was never sent — "make
            // it red" had no target. Both must be captured here.
            $cssVars, $selectedElement
        ) {
            $emitter = new \Modules\Ai\Services\SseToolEmitter();

            try {
                // Pre-flight: if no AI provider is usable (feature off, or the
                // selected driver needs an API key that isn't set), don't run a
                // doomed agent that fails deep in a provider constructor. Emit a
                // friendly setup notice the chat UI turns into a warning + a CTA
                // to the admin AI settings, instead of a cryptic streamed error.
                if (! $this->aiIsConfigured()) {
                    $emitter->emit('error', ['message' =>
                        'AI_SETUP_REQUIRED|' . $this->aiSettingsUrl() . '|'
                        . 'The AI assistant isn’t set up yet. Configure an AI provider in the admin to start editing with AI.'
                    ]);
                    return;
                }

                $agentFactory = app(AgentFactory::class);

                if ($chatId) {
                    $chat = AgentChat::findOrFail($chatId);
                    if ($chat->user_id && $chat->user_id !== $userId) {
                        $emitter->emit('error', ['message' => 'Unauthorized access to chat']);
                        return;
                    }
                    // Guard against an agent-type MISMATCH on resume. agentWithChat()
                    // builds the agent from the CHAT's stored agent_type, so if the
                    // surface (e.g. the Live-Edit box, agent_type=liveedit) resumed a
                    // chat created by a DIFFERENT agent (e.g. an old 'customer' chat),
                    // it would run that agent's wrong tool set — the model then has only
                    // read-only tools, cannot edit, and (worse) the start event already
                    // reported the requested type. Never run a different agent than the
                    // surface asked for: start a fresh chat of the requested type.
                    if ($agentType !== '' && $chat->agent_type !== $agentType) {
                        $chat = $agentFactory->createOrGetChat(
                            agentType: $agentType,
                            title: $chatTitle,
                            userId: $userId
                        );
                    }
                } else {
                    $chat = $agentFactory->createOrGetChat(
                        agentType: $agentType,
                        title: $chatTitle,
                        userId: $userId
                    );
                }

                $emitter->emit('start', ['chat_id' => $chat->id, 'agent_type' => $agentType]);

                $agent = $agentFactory->agentWithChat($chat);
                $agent->observe($emitter);

                AgentChatMessage::create([
                    'chat_id' => $chat->id,
                    'role' => 'user',
                    'content' => $message,
                    'metadata' => [
                        'user_id' => $userId,
                        'timestamp' => now()->toISOString(),
                        'ip_address' => $request->ip(),
                    ],
                ]);

                // Build the prompt: Live-Edit context + a cleaned excerpt of the
                // real page canvas so the model targets existing selectors.
                $promptText = $message;
                if ($agentType === 'liveedit') {
                    $preamble = '[Live-Edit session';
                    if ($contentId > 0) {
                        $preamble .= " editing content_id={$contentId}";
                    }
                    $preamble .= '. Apply visual/content changes by calling your tools; they run live on the canvas.]';

                    // Tell the model which module it just inserted, so it can target
                    // it with get_module_settings / set_module_option / add_form_field
                    // (the SSE stream is one-way — the model can't read the DOM back).
                    $lmId = trim((string) ($lastModule['id'] ?? ''));
                    if ($lmId !== '') {
                        $lmType = trim((string) ($lastModule['type'] ?? ''));
                        $preamble .= "\n\n[Last inserted module: id={$lmId}"
                            . ($lmType !== '' ? " type={$lmType}" : '')
                            . '. Use this module_id when calling get_module_settings, set_module_option or add_form_field.]';
                    }

                    // Tell the model what the user currently has SELECTED so "this",
                    // "that", "it", "here" resolve to a real target.
                    $selEl = trim((string) ($selectedElement['selector'] ?? ''));
                    if ($selEl !== '') {
                        $selTag = trim((string) ($selectedElement['tag'] ?? ''));
                        $selText = trim((string) ($selectedElement['text'] ?? ''));
                        $preamble .= "\n\n[The user has SELECTED an element: selector={$selEl}"
                            . ($selTag !== '' ? " <{$selTag}>" : '')
                            . ($selText !== '' ? ' text="' . mb_substr($selText, 0, 60) . '"' : '')
                            . '. When the user says "this", "that", "it" or "here", they mean THIS element '
                            . '(or its section — get_selected_layout). Target it with this selector.]';
                    }

                    $canvasContext = $this->summarizeCanvas($canvasHtml);
                    if ($canvasContext !== '') {
                        $preamble .= "\n\n[Current page canvas markup]\n" . $canvasContext;
                    }

                    // Tell the model which JS libraries are actually loaded on the
                    // page so it can drive motion with them (gsap/ScrollTrigger)
                    // instead of a library that isn't there.
                    $libHint = $this->formatLibrariesHint($libraries);
                    if ($libHint !== '') {
                        $preamble .= "\n\n" . $libHint;
                    }

                    // Give the model the active template's design tokens (CSS
                    // variables) + their computed values, so it reuses the theme
                    // palette AND can pick legible text colours for any custom
                    // background it adds instead of inheriting the template default.
                    $cssVarsHint = $this->formatCssVarsHint($cssVars);
                    if ($cssVarsHint !== '') {
                        $preamble .= "\n\n" . $cssVarsHint;
                    }

                    // Reference design: the user pasted/attached screenshot(s) of a
                    // design to recreate. Read them with the vision model into a
                    // concrete build spec for the (text-only) editing model.
                    if (!empty($referenceImages)) {
                        $spec = $this->describeReference($referenceImages, $message);
                        if ($spec !== '') {
                            $emitter->emit('reference', ['spec' => $spec]);
                            $preamble .= "\n\n[REFERENCE DESIGN TO RECREATE — the user pasted a screenshot of the design they want. "
                                . "Rebuild it on the page section by section with add_section (+css) to match this as closely as possible:\n"
                                . $spec . "]";
                        }
                    }

                    // Vision: let the (text-only) editing model "see" the page by
                    // describing a screenshot of the live canvas with a vision model.
                    if ($screenshot !== '') {
                        $visual = $this->describeCanvas($screenshot, $message);
                        if ($visual !== '') {
                            $emitter->emit('vision', ['description' => $visual]);
                            $preamble .= "\n\n[What the page looks like right now, from a screenshot: " . $visual . "]";
                        }
                    }

                    $promptText = $preamble . "\n\n" . $message;
                }

                $neuronMessage = new UserMessage($promptText);
                $result = $agent->chat($neuronMessage)->getMessage();
                $responseContent = $this->neuronMessageText($result);

                // BACKSTOP against half-built pages. The model sometimes ends a
                // BUILD by narrating the next sections as prose ("Now social
                // proof, FAQ and the final CTA.") instead of calling the tools —
                // and a text reply ends NeuronAI's tool loop, so the page is left
                // unfinished. If this turn actually built sections AND the reply
                // reads as "to be continued", nudge the model to keep going (tools
                // only), bounded, until it stops making progress or returns a real
                // completion summary. Scoped to liveedit builds and gated on a
                // build having been underway, so plain tweak requests ("make the
                // hero blue") are NEVER forced to add more sections.
                if ($agentType === 'liveedit') {
                    // A build is "underway/expected" when the model already added a
                    // section this turn, OR the page STARTED empty (a fresh-page
                    // build): then a reply that narrates more work ("Now the FAQ…")
                    // or falsely claims completion ("all seven sections are in
                    // place") while the real add_section count is short means the
                    // page is unfinished. Gated so a tweak on an EXISTING
                    // (non-empty) page is never forced to grow sections.
                    $startedEmpty = mb_strlen(trim($this->summarizeCanvas($canvasHtml))) < 40;
                    for ($attempt = 0; $attempt < 3; $attempt++) {
                        $builtBefore = $this->countEmittedTool($emitter, 'add_section');
                        // A complete landing page is about seven sections (hero →
                        // tagline → benefits → how-it-works → proof → FAQ → final CTA).
                        // Once that many exist the build is DONE — never nudge past it.
                        // Nudging a finished page makes the model start over from the
                        // hero and DUPLICATE the whole page (the "18 steps / two of
                        // every section" bug). The rescue below is only for genuinely
                        // short builds that stopped early.
                        $fullPageReached = $builtBefore >= 7;
                        $buildExpected = $builtBefore > 0 || $startedEmpty;
                        // CONTINUATION — the reply narrates MORE work still to do, which
                        // ends NeuronAI's tool loop mid-build. A plain completion summary
                        // ("the page is built") is NOT continuation and must not, by
                        // itself, trigger a nudge (that was the duplication trigger).
                        $saysMore = preg_match(
                            '/\b(now|next|let me|i\'?ll|i will|building|start(?:ing)? with|remaining|continue|then (?:i|the|add)|moving on)\b/i',
                            $responseContent
                        ) === 1;
                        // A FALSE completion claim ("all seven sections are in place")
                        // only matters while the real section count is still short — it
                        // is paired with $tooFewForBuild below, never acted on alone.
                        $falseDone = preg_match(
                            '/\b(all (?:seven|\d+|the) sections|page is (?:built|complete|ready)|sections are (?:now )?(?:in place|complete|done))\b/i',
                            $responseContent
                        ) === 1;
                        // An empty-started build that produced too few sections is
                        // unfinished even if the model went silent.
                        $tooFewForBuild = $startedEmpty && $builtBefore < 5;
                        // Nudge ONLY a short, unfinished build: never once a full page
                        // exists, and only when the reply narrates more work, falsely
                        // claims done while short, or the empty-start build is too thin.
                        if ($fullPageReached || !$buildExpected
                            || (!$saysMore && !($falseDone && $builtBefore < 7) && !$tooFewForBuild)) {
                            break;
                        }
                        $emitter->emit('continue', ['attempt' => $attempt + 1, 'built' => $builtBefore]);
                        $nudge = new UserMessage(
                            "You have added {$builtBefore} section(s) with add_section so far — "
                            . 'that is the ENTIRE page; nothing else exists yet. Do NOT claim the '
                            . 'page is built. Call add_section NOW for every section still missing, '
                            . 'in order, through the final CTA. Emit only tool calls — no text, no '
                            . 'plan — until every section exists.'
                        );
                        $result = $agent->chat($nudge)->getMessage();
                        $responseContent = $this->neuronMessageText($result);
                        if ($this->countEmittedTool($emitter, 'add_section') === $builtBefore) {
                            break; // the nudge produced no new sections: stop
                        }
                    }
                }

                if ($responseContent === '') {
                    $responseContent = 'Done.';
                }

                $assistantMessage = AgentChatMessage::create([
                    'chat_id' => $chat->id,
                    'role' => 'assistant',
                    'content' => $responseContent,
                    'agent_type' => $agentType,
                    'metadata' => [
                        'processed_by' => $agentType,
                        'timestamp' => now()->toISOString(),
                        'edits' => count($emitter->all()),
                    ],
                    'processed_at' => now(),
                ]);

                $emitter->emit('done', [
                    'response' => $responseContent,
                    'chat_id' => $chat->id,
                    'message_id' => $assistantMessage->id,
                    'agent_type' => $agentType,
                    'chat_title' => $chat->title,
                    // Repeat the ordered tool calls so clients that batch-apply at
                    // the end (rather than live) get the full list.
                    'edits' => $emitter->all(),
                ]);
            } catch (\Throwable $e) {
                $emitter->emit('error', ['message' => 'Error: ' . $e->getMessage()]);
            }
        });

        $response->headers->set('Content-Type', 'text/event-stream');
        $response->headers->set('Cache-Control', 'no-cache');
        $response->headers->set('X-Accel-Buffering', 'no');
        $response->headers->set('Connection', 'keep-alive');

        return $response;
    }

    /**
     * Extract the plain text of a NeuronAI chat result (Message | string | null).
     */
    protected function neuronMessageText(mixed $result): string
    {
        if ($result instanceof \NeuronAI\Chat\Messages\Message) {
            return $this->stripModelControlTokens((string) $result->getContent());
        }
        if (is_string($result)) {
            return $this->stripModelControlTokens($result);
        }
        return '';
    }

    /**
     * Strip a model's NATIVE in-band tool-call tokens from assistant TEXT.
     *
     * Some local/cloud models (GLM/Kimi/DeepSeek harmony style) leak their tool-call
     * format into the text channel instead of (or alongside) the structured call:
     *   toolName:idx<|tool_call_argument_begin|>{json args}<|tool_call_end|>
     *   <|tool_calls_section_begin|> … <|tool_calls_section_end|>
     * Those calls are ALSO parsed into real tool executions (rendered as chips), so
     * the raw tokens are duplicate machinery that would dump a wall of JSON into the
     * chat bubble ("bleeding out of the box"). Strip them HERE so BOTH the stored
     * AgentChatMessage.content (clean history reloads) and the emitted done.response
     * are clean — authoritative, independent of the client bundle version. The client
     * renderMarkdown() strips the same tokens as a second layer. task-2026-12-31.
     */
    protected function stripModelControlTokens(string $s): string
    {
        if ($s === '' || strpos($s, '<|') === false) {
            return $s;
        }
        // Whole tool-calls section (the `$` fallback handles a stream cut mid-block).
        $s = preg_replace('/<\|tool_calls_section_begin\|>.*?(?:<\|tool_calls_section_end\|>|$)/s', '', $s) ?? $s;
        // Per-call block incl. the `toolName:idx` prefix that precedes an argument token.
        $s = preg_replace('/[^\s<`]*<\|tool_call_(?:begin|argument_begin)\|>.*?(?:<\|tool_call_end\|>|$)/s', '', $s) ?? $s;
        // Any leftover sentinel token.
        $s = preg_replace('/<\|[a-z0-9_]+\|>/i', '', $s) ?? $s;
        // Tidy trailing whitespace the removal leaves behind.
        $s = preg_replace('/[ \t]+\n/', "\n", $s) ?? $s;
        $s = preg_replace('/\n{3,}/', "\n\n", $s) ?? $s;
        return trim($s);
    }

    /**
     * Count how many times a given tool fired this turn, per the SSE emitter's
     * recorded calls (used by the build backstop to detect progress).
     */
    protected function countEmittedTool(\Modules\Ai\Services\SseToolEmitter $emitter, string $toolName): int
    {
        $n = 0;
        foreach ($emitter->all() as $call) {
            if (($call['tool'] ?? null) === $toolName) {
                $n++;
            }
        }
        return $n;
    }

    /**
     * Reduce raw canvas HTML to a compact, model-friendly excerpt: strip
     * script/style/svg/comments, collapse whitespace, cap length. Keeps enough
     * structure (tags, classes, ids, text) for the model to write selectors.
     */
    protected function summarizeCanvas(string $html): string
    {
        $html = trim($html);
        if ($html === '') {
            return '';
        }

        $html = preg_replace('#<script\b[^>]*>.*?</script>#is', '', $html) ?? $html;
        $html = preg_replace('#<style\b[^>]*>.*?</style>#is', '', $html) ?? $html;
        $html = preg_replace('#<svg\b[^>]*>.*?</svg>#is', '', $html) ?? $html;
        $html = preg_replace('#<!--.*?-->#s', '', $html) ?? $html;
        $html = preg_replace('/\s+/', ' ', $html) ?? $html;
        $html = trim($html);

        $max = 9000;
        if (mb_strlen($html) > $max) {
            $html = mb_substr($html, 0, $max) . ' …[truncated]';
        }

        return $html;
    }

    /**
     * Describe a screenshot of the live canvas with a vision model so the
     * text-only editing model can "see" the current design.
     *
     * Kimi (the tool-caller) has no vision, so we route the base64 screenshot
     * to a local vision model (gemma3:4b by default) and feed its short
     * description back into the prompt. Best-effort: any failure/timeout returns
     * '' and the turn proceeds on markup context alone.
     */
    protected function describeCanvas(string $screenshot, string $userRequest): string
    {
        $b64 = $screenshot;
        if (str_contains($b64, ',')) {
            // Strip the "data:image/jpeg;base64," prefix.
            $b64 = substr($b64, strpos($b64, ',') + 1);
        }
        if (strlen($b64) < 100) {
            return '';
        }

        $base = rtrim((string) (config('modules.ai.drivers.ollama.url') ?: env('OLLAMA_API_URL', 'http://localhost:11434/api')), '/');
        // Default to a cloud vision model — it is GPU-backed and fast (~1s),
        // whereas a local vision model on a CPU-only host takes minutes and would
        // always hit the timeout below. Override with AI_VISION_MODEL.
        $model = (string) (config('modules.ai.vision_model') ?: env('AI_VISION_MODEL', 'gemma4:cloud'));

        $prompt = "You are looking at a screenshot of a web page that is being edited in a website builder. "
            . "In 3-5 sentences, describe its current visual design: overall layout and sections top-to-bottom, "
            . "the color scheme, typography and spacing, and any obvious visual problems (misalignment, clashing "
            . "colors, unstyled or broken areas). Be concrete. This will help another AI make edits for the "
            . "request: \"" . mb_substr($userRequest, 0, 300) . "\".";

        try {
            $res = \Illuminate\Support\Facades\Http::timeout(25)->post($base . '/generate', [
                'model' => $model,
                'prompt' => $prompt,
                'images' => [$b64],
                'stream' => false,
                'options' => ['temperature' => 0.2],
            ]);
            if ($res->successful()) {
                $text = trim((string) ($res->json('response') ?? ''));
                return mb_substr($text, 0, 1200);
            }
        } catch (\Throwable $e) {
            // best-effort only
        }
        return '';
    }

    /**
     * Read one or more reference screenshots (a design the user pasted to
     * recreate) with the vision model and return a concrete, section-by-section
     * build spec the text-only editing model can follow. Best-effort.
     */
    protected function describeReference(array $images, string $userRequest): string
    {
        $b64s = [];
        foreach ($images as $img) {
            $s = (string) $img;
            if (str_contains($s, ',')) {
                $s = substr($s, strpos($s, ',') + 1);
            }
            if (strlen($s) > 100) {
                $b64s[] = $s;
            }
        }
        if (empty($b64s)) {
            return '';
        }

        $base = rtrim((string) (config('modules.ai.drivers.ollama.url') ?: env('OLLAMA_API_URL', 'http://localhost:11434/api')), '/');
        $model = (string) (config('modules.ai.vision_model') ?: env('AI_VISION_MODEL', 'gemma4:cloud'));

        $prompt = "This is a screenshot of a website design the user wants to recreate. "
            . "Produce a precise build spec another AI can follow to rebuild it. List every section "
            . "from top to bottom; for each section give: the heading text and any eyebrow/label, the "
            . "body/subtitle text, any cards or columns (title + short description), button/link labels, "
            . "the background color (hex), the text color, and the layout (centered / grid-of-N / two-column). "
            . "Then give the overall color palette as hex values and the font style (e.g. modern sans-serif). "
            . "Be concrete and exhaustive; use short lines.";
        if (trim($userRequest) !== '') {
            $prompt .= " User note: \"" . mb_substr($userRequest, 0, 300) . "\".";
        }

        try {
            $res = \Illuminate\Support\Facades\Http::timeout(40)->post($base . '/generate', [
                'model' => $model,
                'prompt' => $prompt,
                'images' => $b64s,
                'stream' => false,
                'options' => ['temperature' => 0.2, 'num_predict' => 900],
            ]);
            if ($res->successful()) {
                return mb_substr(trim((string) ($res->json('response') ?? '')), 0, 4000);
            }
        } catch (\Throwable $e) {
            // best-effort only
        }
        return '';
    }

    /**
     * Get chat history for a specific chat
     */
    public function getChatHistory(Request $request, int $chatId)
    {
        try {
            // A stale / remembered chat id is a benign condition, not a server
            // fault: the client persists the last-opened chat and restores it on
            // open, but that chat may have been deleted, or belong to another
            // site/DB. findOrFail() here turned that into a 500, which the global
            // AJAX error surfacer renders as a red "Internal Server Error" box.
            // Return 200 with success:false so no error box fires; the client
            // forgets the stale id and falls back to the user's latest chat.
            $chat = AgentChat::find($chatId);
            if (! $chat) {
                return response()->json([
                    'success' => false,
                    'code' => 'chat_not_found',
                    'message' => 'Chat not found',
                    'data' => ['messages' => ['data' => []]],
                ]);
            }

            $userId = auth()->id();

            // Verify user has access to this chat
            if ($chat->user_id && $chat->user_id !== $userId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized access to chat'
                ], 403);
            }

            $messages = $chat->messages()
                ->orderBy('created_at')
                ->paginate($request->input('per_page', 50));

            return response()->json([
                'success' => true,
                'data' => [
                    'chat' => $chat,
                    'messages' => $messages,
                    'stats' => [
                        'total_messages' => $chat->getMessageCount(),
                        'user_messages' => $chat->getUserMessageCount(),
                        'assistant_messages' => $chat->getAssistantMessageCount(),
                    ]
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error retrieving chat history: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Is a usable AI provider configured? AI is "ready" only when the feature is
     * enabled AND the selected driver can actually run — i.e. it is a keyless
     * local provider (ollama), or a cloud provider whose API key is set. Used to
     * short-circuit the chat stream with a setup notice instead of crashing in a
     * provider constructor (see BaseAgent::requireProviderKey()).
     */
    protected function aiIsConfigured(): bool
    {
        if (! config('modules.ai.enabled')) {
            return false;
        }

        $driver = (string) config('modules.ai.default_driver');
        if ($driver === '') {
            return false;
        }

        // Local, keyless providers are ready as soon as they are selected.
        if (in_array($driver, ['ollama'], true)) {
            return true;
        }

        $key = config('modules.ai.drivers.' . $driver . '.api_key');

        return is_string($key) && trim($key) !== '';
    }

    /**
     * URL of the admin AI settings page, for the "set up AI" CTA. Falls back to
     * the conventional path if the Filament page can't resolve its URL.
     */
    protected function aiSettingsUrl(): string
    {
        try {
            return \Modules\Ai\Filament\Pages\AiSettingsPage::getUrl();
        } catch (\Throwable $e) {
            return url(rtrim(mw_admin_prefix_url(), '/') . '/ai-settings-page');
        }
    }

    /**
     * List user's chats
     */
    public function getUserChats(Request $request)
    {
        try {
            $userId = auth()->id();
            
            $chats = AgentChat::where('user_id', $userId)
                ->orWhereNull('user_id')
                ->with(['messages' => function($query) {
                    $query->latest()->limit(1);
                }])
                ->withCount('messages')
                ->orderBy('updated_at', 'desc')
                ->paginate($request->input('per_page', 30));

            return response()->json([
                'success' => true,
                'data' => $chats
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error retrieving chats: ' . $e->getMessage()
            ], 500);
        }
    }
}

