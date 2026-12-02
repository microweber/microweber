<?php

declare(strict_types=1);

namespace Modules\Ai\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Modules\Ai\Models\AgentChat;
use Modules\Ai\Models\AgentChatMessage;
use Modules\Ai\Models\SwarmPlan;
use Modules\Ai\Services\AgentFactory;
use Modules\Ai\Services\SseToolEmitter;
use Modules\Ai\Support\CssVarsHint;
use Modules\Ai\Support\LibrariesHint;
use NeuronAI\Chat\Messages\UserMessage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * SWARM MODE — coordinator → workers, streamed over SSE.
 *
 * A PLANNER (SwarmPlannerAgent) decomposes the brief into ordered PAGE-lanes and
 * LOCKS a global design system; a COORDINATOR applies that design system FIRST
 * (set_css_var + one global apply_css) before any page lane runs; then one
 * LiveEditAgent WORKER per lane builds its page on its OWN AgentChat thread and
 * its OWN mw.ai.liveedit.context. PHASE 1 runs the lanes SEQUENTIALLY but every
 * tool frame is fully lane-tagged, so the wire contract is already what the
 * parallel (Phase 2 AsyncBranchRunner) version will emit — the frontend never
 * changes when we parallelize.
 *
 * ──────────────────────────────────────────────────────────────────────────
 * ASSUMED SseToolEmitter SIGNATURE CHANGE (made by the integrator, NOT here):
 *
 *     public function __construct(
 *         ?\Closure $onToolCall = null,   // NEW: invoked once per tool call with
 *                                         //      the recorded ['tool'=>…,'args'=>…]
 *                                         //      array, for live per-lane progress
 *         ?string   $agentId    = null    // NEW, the LAST optional arg: when set,
 *                                         //      every auto-emitted `tool` frame
 *                                         //      carries "agent_id" => $agentId;
 *                                         //      when null the key is OMITTED
 *                                         //      (legacy single-agent back-compat)
 *     )
 *
 * This controller relies ONLY on:
 *   • new SseToolEmitter()                    → plain writer (existing behaviour);
 *     emit($event, $data) writes one SSE frame of whatever $data I hand it.
 *   • new SseToolEmitter($onToolCall, $agentId) → a lane-tagged observer whose
 *     auto-emitted `tool` frames include agent_id=$agentId and which calls
 *     $onToolCall per tool so I can stream `lane` status:"building" frames.
 *
 * ASSUMED SwarmPlannerAgent CONTRACT (sibling task creates the class):
 *   app(SwarmPlannerAgent::class)->plan(string $brief, array $context = [])
 *     returns { design:{tokens:{…}, summary:string},
 *               lanes:[{agent_id,title,url,order,prompt}] }.
 *   Normalized defensively below so a missing/odd shape degrades gracefully.
 * ──────────────────────────────────────────────────────────────────────────
 */
class SwarmController extends Controller
{
    use CssVarsHint;
    use LibrariesHint;

    /**
     * Agent-swarm streaming build over Server-Sent Events ("swarm mode").
     *
     * Frame sequence emitted (LOCKED contract):
     *   1  event: plan  — {lanes:[{agent_id,title,url,order,summary}], design:{tokens:{…}}}
     *   2  event: tool  — {agent_id:"coordinator", tool:"set_css_var", args:{vars:{…}}}
     *   3  event: tool  — {agent_id:"coordinator", tool:"apply_css",  args:{css:"…"}}
     *   4  per lane, in order:
     *        event: lane — {agent_id, status:"started", built:0, total, title, url}
     *        event: tool — {agent_id, tool, args}            (auto, 0..N, lane-tagged)
     *        event: lane — {agent_id, status:"building", built:n, total}   (0..N)
     *        event: lane — {agent_id, status:"done"|"error", built, total, title, url}
     *   5  event: done  — {lanes:[{agent_id,status,built,url}]}
     *
     * A single saveCanvasAsync() is the FRONTEND's job on the final `done` frame
     * (never per lane) — the backend just emits one `done` after all lanes.
     */
    public function agentSwarmStream(Request $request): StreamedResponse
    {
        $rules = [
            'message' => 'required|string|max:4000',
            'chat_id' => 'sometimes|integer|exists:agent_chats,id',
            'content_id' => 'sometimes|integer',
            'open_url' => 'sometimes|string|max:2000',
            'canvas_html' => 'sometimes|string',
            'css_vars' => 'sometimes|array',
            'selected_element' => 'sometimes|array',
            'selected_layout' => 'sometimes|array',
        ];

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            return new StreamedResponse(function () use ($validator) {
                (new SseToolEmitter())->emit('error', ['message' => $validator->errors()->toArray()]);
            }, 422, $this->sseHeaders());
        }

        $userId = auth()->id();
        $message = (string) $request->input('message');
        $openContentId = (int) $request->input('content_id', 0);
        $openUrl = (string) $request->input('open_url', '');
        $canvasHtml = (string) $request->input('canvas_html', '');
        $cssVars = (array) $request->input('css_vars', []);
        $selectedElement = (array) $request->input('selected_element', []);
        $selectedLayout = (array) $request->input('selected_layout', []);
        $libraries = (array) $request->input('libraries', []);
        $editingTemplate = $this->editingTemplate($openContentId);

        // (1) Bind the live canvas context so the read tools (get_dom, get_css_vars,
        // get_selected_element, …) see the real page the user currently has open.
        // Each worker lane REBINDS this to its own page below; the open page keeps
        // the real DOM, off-canvas lanes get an empty DOM and build via create_content.
        app()->instance('mw.ai.liveedit.context', [
            'dom' => $canvasHtml,
            'edit_fields' => [],
            'computed_styles' => [],
            'css_vars' => $cssVars,
            'selected_element' => $selectedElement,
            'selected_layout' => $selectedLayout,
            'libraries' => $libraries,
        ]);

        $response = new StreamedResponse(function () use (
            $userId, $message, $openContentId, $openUrl, $canvasHtml, $cssVars, $selectedElement, $selectedLayout, $libraries, $editingTemplate
        ) {
            // Plain writer for the controller-authored frames (plan / lane / done /
            // coordinator tool / error). emit() json-encodes + flushes whatever I pass.
            $sse = new SseToolEmitter();

            try {
                // (2) PLAN: run the planner once, emit exactly ONE plan frame. The
                // plan frame exposes a `summary` per lane (never the raw worker
                // prompt) plus the design tokens the coordinator is about to lock.
                $plan = $this->runPlanner($message, [
                    'content_id' => $openContentId,
                    'open_url' => $openUrl,
                    'canvas_html' => $canvasHtml,
                    'css_vars' => $cssVars,
                    'selected_element' => $selectedElement,
                    'selected_layout' => $selectedLayout,
                ]);

                $lanes = $plan['lanes'];
                $tokens = $plan['design']['tokens'];
                $totalLanes = count($lanes);

                // Set the shared site header's brand up front (before lanes run).
                $this->lockHeaderBrand($plan);

                $sse->emit('plan', [
                    'lanes' => array_map(static function (array $lane) {
                        return [
                            'agent_id' => $lane['agent_id'],
                            'title' => $lane['title'],
                            'url' => $lane['url'],
                            'order' => $lane['order'],
                            'summary' => $lane['summary'],
                        ];
                    }, $lanes),
                    'design' => ['tokens' => $tokens],
                ]);

                // (3) COORDINATOR applies the GLOBAL design system FIRST — before any
                // page lane runs — as two agent_id:"coordinator" tool frames. These
                // are controller-authored (no agent), so I build the full {agent_id,
                // tool, args} payload and hand it straight to emit().
                if (!empty($tokens)) {
                    $sse->emit('tool', [
                        'agent_id' => 'coordinator',
                        'tool' => 'set_css_var',
                        'args' => ['vars' => $tokens],
                    ]);
                    $sse->emit('tool', [
                        'agent_id' => 'coordinator',
                        'tool' => 'apply_css',
                        'args' => ['css' => $this->buildGlobalCss($tokens)],
                    ]);
                }

                // Which lane is the page the user currently has OPEN? That one builds
                // live on the canvas with add_section; the rest build off-canvas via
                // create_content. Match by url, else by content_id, else lane order 1.
                $openLaneIndex = $this->resolveOpenLaneIndex($lanes, $openUrl, $openContentId);

                // The final `done` frame aggregates every lane's outcome.
                $doneLanes = [];

                // (4) Run each lane IN ORDER. This combined endpoint is the
                // SEQUENTIAL path (kept for back-compat); the parallel path runs
                // the same runLane() once per process via agentSwarmLaneStream.
                foreach ($lanes as $index => $lane) {
                    $doneLanes[] = $this->runLane(
                        $sse,
                        $lane,
                        $plan,
                        $index === $openLaneIndex,
                        $openContentId,
                        $canvasHtml,
                        [
                            'total_lanes' => $totalLanes,
                            'css_vars' => $cssVars,
                            'selected_element' => $selectedElement,
                            'selected_layout' => $selectedLayout,
                            'libraries' => $libraries,
                            'editing_template' => $editingTemplate,
                        ],
                        $userId
                    );
                }

                // (4b) NAVIGATION — wire the built pages into the header menu.
                $doneLanes[] = $this->buildNavigation($plan, $sse, $openContentId);

                // (4c) QA REVIEWERS — two dedicated agents sweep the OPEN page for
                // colour-blending and spacing defects and fix them in place, after
                // every page lane (and the nav) has run. Parallel path runs these as
                // their own SSE streams; here (sequential) they run in order.
                foreach ($this->qaReviewers() as $reviewer) {
                    $doneLanes[] = $this->runQaLane($sse, $reviewer, $openContentId, $canvasHtml, [
                        'css_vars' => $cssVars,
                        'selected_element' => $selectedElement,
                        'selected_layout' => $selectedLayout,
                        'libraries' => $libraries,
                        'editing_template' => $editingTemplate,
                    ], $userId);
                }

                // (5) ONE final done frame — the frontend fires a single
                // saveCanvasAsync() off this, never per lane.
                $sse->emit('done', ['lanes' => $doneLanes]);
            } catch (\Throwable $e) {
                $sse->emit('error', ['message' => 'Swarm error: ' . $e->getMessage()]);
            }
        }, 200, $this->sseHeaders());

        return $response;
    }

    /**
     * PHASE 2 — PLAN endpoint (JSON). Run the planner ONCE and hand the frontend
     * everything it needs to fan the lanes out as CONCURRENT requests:
     *   { plan_id, lanes:[{agent_id,title,url,order,summary}],
     *     design:{tokens}, coordinator:[{tool,args}, …] }
     *
     * The FULL plan (worker prompts + per-lane thread titles) is kept SERVER-SIDE
     * in the cache under plan_id (never shipped to the client); each lane request
     * (agentSwarmLaneStream) looks it up by plan_id + agent_id. The coordinator
     * frames are the two global design applications the frontend plays once, up
     * front, before the lane streams start — same payloads the sequential stream
     * emits as agent_id:"coordinator" tool frames.
     */
    public function agentSwarmPlan(Request $request): \Illuminate\Http\JsonResponse
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'message' => 'required|string|max:4000',
            'content_id' => 'sometimes|integer',
            'open_url' => 'sometimes|string|max:2000',
            'canvas_html' => 'sometimes|string',
            'css_vars' => 'sometimes|array',
            'selected_element' => 'sometimes|array',
            'selected_layout' => 'sometimes|array',
        ]);
        if ($validator->fails()) {
            return response()->json(['error' => $validator->errors()->toArray()], 422);
        }

        $message = (string) $request->input('message');
        $openContentId = (int) $request->input('content_id', 0);
        $openUrl = (string) $request->input('open_url', '');
        $canvasHtml = (string) $request->input('canvas_html', '');
        $cssVars = (array) $request->input('css_vars', []);

        // Let the planner's read tools see the page the user currently has open.
        app()->instance('mw.ai.liveedit.context', [
            'dom' => $canvasHtml,
            'edit_fields' => [],
            'computed_styles' => [],
            'css_vars' => $cssVars,
            'selected_element' => (array) $request->input('selected_element', []),
            'selected_layout' => (array) $request->input('selected_layout', []),
        ]);

        $plan = $this->runPlanner($message, [
            'content_id' => $openContentId,
            'open_url' => $openUrl,
            'canvas_html' => $canvasHtml,
            'css_vars' => $cssVars,
        ]);

        // Set the shared site header's brand up front — the plan call is the
        // single "once" step in the parallel path, so this runs exactly once.
        $this->lockHeaderBrand($plan);

        $planId = 'swarm_plan_' . substr((string) Str::uuid(), 0, 12);
        // Keep the full plan (with prompts) in the DATABASE for the concurrent
        // lane/nav requests. It must NOT live in the cache: page creation during
        // the build triggers content-save cache invalidation, which would evict
        // it mid-run and fail late lanes with "plan expired or not found".
        SwarmPlan::store($planId, [
            'plan' => $plan,
            'brief' => $message,
            'open_url' => $openUrl,
            'open_content_id' => $openContentId,
            'user_id' => auth()->id(),
        ]);

        $tokens = $plan['design']['tokens'];
        $coordinator = [];
        if (!empty($tokens)) {
            $coordinator[] = ['tool' => 'set_css_var', 'args' => ['vars' => $tokens]];
            $coordinator[] = ['tool' => 'apply_css', 'args' => ['css' => $this->buildGlobalCss($tokens)]];
        }

        return response()->json([
            'plan_id' => $planId,
            'lanes' => array_map(static fn (array $lane) => [
                'agent_id' => $lane['agent_id'],
                'title' => $lane['title'],
                'url' => $lane['url'],
                'order' => $lane['order'],
                'summary' => $lane['summary'],
            ], $plan['lanes']),
            'design' => ['tokens' => $tokens],
            'coordinator' => $coordinator,
        ]);
    }

    /**
     * PHASE 2 — single-LANE SSE stream. One worker, one page, one request — so
     * each lane runs in its OWN php process with its OWN mw.ai.liveedit.context
     * binding: concurrent lanes cannot clobber each other's canvas context (the
     * structural isolation Phase 2 needs; no shared in-process state to race on).
     *
     * Takes plan_id + agent_id (resolved against the server-side plan) plus THIS
     * lane's live canvas context, and emits the lane-tagged started/building/
     * tool/done frames for that one lane. The frontend opens N of these at once
     * (Promise.all) and fires a single saveCanvasAsync() after they all close.
     */
    public function agentSwarmLaneStream(Request $request): StreamedResponse
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'plan_id' => 'required|string|max:64',
            'agent_id' => 'required|string|max:64',
            'content_id' => 'sometimes|integer',
            'open_url' => 'sometimes|string|max:2000',
            'canvas_html' => 'sometimes|string',
            'css_vars' => 'sometimes|array',
            'selected_element' => 'sometimes|array',
            'selected_layout' => 'sometimes|array',
            'is_open_page' => 'sometimes|boolean',
        ]);
        if ($validator->fails()) {
            return new StreamedResponse(function () use ($validator) {
                (new SseToolEmitter())->emit('error', ['message' => $validator->errors()->toArray()]);
            }, 422, $this->sseHeaders());
        }

        $planId = (string) $request->input('plan_id');
        $agentId = (string) $request->input('agent_id');
        $openContentId = (int) $request->input('content_id', 0);
        $openUrl = (string) $request->input('open_url', '');
        $canvasHtml = (string) $request->input('canvas_html', '');
        $cssVars = (array) $request->input('css_vars', []);
        $currentAiCss = (string) $request->input('current_ai_css', '');
        $currentAiPageCss = (string) $request->input('current_ai_page_css', '');
        $selectedElement = (array) $request->input('selected_element', []);
        $selectedLayout = (array) $request->input('selected_layout', []);
        $libraries = (array) $request->input('libraries', []);
        $editingTemplate = $this->editingTemplate($openContentId);
        $isOpenPageReq = $request->has('is_open_page') ? (bool) $request->boolean('is_open_page') : null;
        $userId = auth()->id();

        return new StreamedResponse(function () use (
            $planId, $agentId, $openContentId, $openUrl, $canvasHtml,
            $cssVars, $currentAiCss, $currentAiPageCss, $selectedElement, $selectedLayout, $isOpenPageReq, $userId, $libraries, $editingTemplate
        ) {
            $sse = new SseToolEmitter();

            try {
                $cached = SwarmPlan::fetch($planId);
                if (!is_array($cached) || empty($cached['plan']['lanes'])) {
                    $sse->emit('error', ['message' => 'Swarm plan expired or not found — re-run the plan.']);

                    return;
                }

                $plan = $cached['plan'];
                $lanes = $plan['lanes'];
                $totalLanes = count($lanes);

                // Find this lane in the plan by its agent_id, keeping its index so
                // we can tell whether it is the page the user has open.
                $laneIndex = null;
                foreach ($lanes as $i => $candidate) {
                    if ((string) $candidate['agent_id'] === $agentId) {
                        $laneIndex = $i;
                        break;
                    }
                }
                if ($laneIndex === null) {
                    $sse->emit('error', ['message' => 'Unknown lane: ' . $agentId]);

                    return;
                }

                $lane = $lanes[$laneIndex];
                $openLaneIndex = $this->resolveOpenLaneIndex($lanes, $openUrl, $openContentId);
                $isOpenPage = $isOpenPageReq ?? ($laneIndex === $openLaneIndex);

                $this->runLane(
                    $sse,
                    $lane,
                    $plan,
                    $isOpenPage,
                    $openContentId,
                    $canvasHtml,
                    [
                        'total_lanes' => $totalLanes,
                        'css_vars' => $cssVars,
                        'current_ai_css' => $currentAiCss,
                        'current_ai_page_css' => $currentAiPageCss,
                        'selected_element' => $selectedElement,
                        'selected_layout' => $selectedLayout,
                        'libraries' => $libraries,
                        'editing_template' => $editingTemplate,
                    ],
                    $userId
                );
            } catch (\Throwable $e) {
                $sse->emit('error', ['message' => 'Swarm lane error: ' . $e->getMessage()]);
            }
        }, 200, $this->sseHeaders());
    }

    /**
     * PHASE 2 — NAVIGATION endpoint (JSON). The frontend calls this ONCE after all
     * lane streams close, to wire the built pages into the header menu. Reads the
     * plan from the cache by plan_id and runs the deterministic buildNavigation().
     */
    public function agentSwarmNav(Request $request): \Illuminate\Http\JsonResponse
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'plan_id' => 'sometimes|string|max:64',
            'lanes' => 'sometimes|array',
            'content_id' => 'sometimes|integer',
        ]);
        if ($validator->fails()) {
            return response()->json(['error' => $validator->errors()->toArray()], 422);
        }

        // Prefer the lanes the FRONTEND sends (page title+url) — robust, because
        // creating pages during the build triggers content-save cache invalidation
        // that can evict the server-side plan cache before this runs. Fall back to
        // the cached plan only if the frontend did not pass lanes.
        $lanes = (array) $request->input('lanes', []);
        $openContentId = (int) $request->input('content_id', 0);
        $plan = ['lanes' => $lanes];

        if (empty($lanes)) {
            $cached = SwarmPlan::fetch((string) $request->input('plan_id', ''));
            if (is_array($cached) && !empty($cached['plan']['lanes'])) {
                $plan = $cached['plan'];
                if ($openContentId <= 0) {
                    $openContentId = (int) ($cached['open_content_id'] ?? 0);
                }
            }
        }

        if (empty($plan['lanes'])) {
            return response()->json(['nav' => ['status' => 'skipped', 'built' => 0]]);
        }

        // No SSE emitter here — JSON endpoint; buildNavigation returns the record.
        $record = $this->buildNavigation($plan, null, $openContentId);

        return response()->json(['nav' => $record]);
    }

    /**
     * The two QA reviewers that run as their OWN swarm agents AFTER every page
     * lane has built: a CONTRAST reviewer (colours that blend — white-on-white
     * text, an icon the same colour as its bar, a button label that disappears
     * on its button) and a SPACING reviewer (cramped logos, uneven card gaps,
     * inconsistent section padding, touching elements). Keyed by `focus`.
     *
     * @return array<string, array{agent_id:string,title:string,role:string}>
     */
    protected function qaReviewers(): array
    {
        return [
            // Layout runs first so the structure is right before the spacing and
            // contrast reviewers polish rhythm and colour on top of it.
            'layout' => ['agent_id' => 'qa-layout', 'title' => 'Layout QA', 'role' => 'layout'],
            'contrast' => ['agent_id' => 'qa-contrast', 'title' => 'Contrast QA', 'role' => 'contrast'],
            'spacing' => ['agent_id' => 'qa-spacing', 'title' => 'Spacing QA', 'role' => 'spacing'],
        ];
    }

    /**
     * PHASE 2 — QA reviewer SSE stream. After the page lanes close the frontend
     * opens one of these per reviewer (`focus` = contrast | spacing), each in its
     * OWN php process with its OWN canvas-context binding, exactly like a page
     * lane. The reviewer runs a LiveEdit worker that READS the live page
     * (get_dom / get_css_vars) and FIXES only its own class of defect in place
     * (apply_css) — never deleting, never touching layout/copy (contrast) or
     * colour/copy (spacing). Emits lane-tagged started/building/tool/done frames
     * under its reviewer agent_id so the swarm board shows it as its own agent.
     */
    public function agentSwarmQaStream(Request $request): StreamedResponse
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'focus' => 'required|string|in:contrast,spacing,layout',
            'content_id' => 'sometimes|integer',
            'open_url' => 'sometimes|string|max:2000',
            'canvas_html' => 'sometimes|string',
            'css_vars' => 'sometimes|array',
            'selected_element' => 'sometimes|array',
            'selected_layout' => 'sometimes|array',
        ]);
        if ($validator->fails()) {
            return new StreamedResponse(function () use ($validator) {
                (new SseToolEmitter())->emit('error', ['message' => $validator->errors()->toArray()]);
            }, 422, $this->sseHeaders());
        }

        $focus = (string) $request->input('focus');
        $openContentId = (int) $request->input('content_id', 0);
        $openUrl = (string) $request->input('open_url', '');
        $canvasHtml = (string) $request->input('canvas_html', '');
        $cssVars = (array) $request->input('css_vars', []);
        $currentAiCss = (string) $request->input('current_ai_css', '');
        $currentAiPageCss = (string) $request->input('current_ai_page_css', '');
        $selectedElement = (array) $request->input('selected_element', []);
        $selectedLayout = (array) $request->input('selected_layout', []);
        $libraries = (array) $request->input('libraries', []);
        $editingTemplate = $this->editingTemplate($openContentId);
        $userId = auth()->id();

        return new StreamedResponse(function () use (
            $focus, $openContentId, $openUrl, $canvasHtml, $cssVars, $currentAiCss, $currentAiPageCss,
            $selectedElement, $selectedLayout, $libraries, $editingTemplate, $userId
        ) {
            $sse = new SseToolEmitter();
            try {
                $reviewers = $this->qaReviewers();
                if (!isset($reviewers[$focus])) {
                    $sse->emit('error', ['message' => 'Unknown QA focus: ' . $focus]);

                    return;
                }
                $this->runQaLane($sse, $reviewers[$focus], $openContentId, $canvasHtml, [
                    'css_vars' => $cssVars,
                    'current_ai_css' => $currentAiCss,
                    'current_ai_page_css' => $currentAiPageCss,
                    'selected_element' => $selectedElement,
                    'selected_layout' => $selectedLayout,
                    'libraries' => $libraries,
                    'editing_template' => $editingTemplate,
                ], $userId);
            } catch (\Throwable $e) {
                $sse->emit('error', ['message' => 'Swarm QA error: ' . $e->getMessage()]);
            }
        }, 200, $this->sseHeaders());
    }

    /**
     * Run ONE QA reviewer end to end against the OPEN canvas page: bind the live
     * canvas context, spin up a LiveEdit worker on its own AgentChat thread, and
     * stream the reviewer-tagged started/building/tool/done frames. Mirrors
     * runLane() but with a review-and-fix prompt and a fixed reviewer identity
     * (no page to build — it edits the page the user is watching, in place).
     *
     * @param array{agent_id:string,title:string,role:string} $reviewer
     * @param array{css_vars?:array,selected_element?:array,selected_layout?:array,libraries?:array,editing_template?:string} $ctx
     */
    protected function runQaLane(
        SseToolEmitter $sse,
        array $reviewer,
        int $openContentId,
        string $canvasHtml,
        array $ctx,
        ?int $userId
    ): array {
        $agentId = (string) $reviewer['agent_id'];
        $title = (string) $reviewer['title'];

        $sse->emit('lane', [
            'agent_id' => $agentId,
            'status' => 'started',
            'built' => 0,
            'total' => 1,
            'title' => $title,
            'url' => '',
        ]);

        try {
            // The QA reviewer always works the LIVE open page (the one the user is
            // watching), so it gets the real DOM + the live selection context.
            app()->instance('mw.ai.liveedit.context', [
                'dom' => $canvasHtml,
                'edit_fields' => [],
                'computed_styles' => [],
                'css_vars' => $ctx['css_vars'] ?? [],
                // The QA reviewer works the finished page — give it the current CSS
                // so it can read a rule (get_css) and fix it precisely.
                'current_ai_css' => (string) ($ctx['current_ai_css'] ?? ''),
                'current_ai_page_css' => (string) ($ctx['current_ai_page_css'] ?? ''),
                'selected_element' => $ctx['selected_element'] ?? [],
                'selected_layout' => $ctx['selected_layout'] ?? [],
                'editing_template' => (string) ($ctx['editing_template'] ?? ''),
            ]);

            $agentFactory = app(AgentFactory::class);
            $runId = substr((string) Str::uuid(), 0, 8);
            $qaChat = $agentFactory->createOrGetChat(
                agentType: 'liveedit',
                title: "Swarm[{$runId}] QA · {$title}",
                userId: $userId
            );
            $worker = $agentFactory->agentWithChat($qaChat);

            $built = 0;
            $onToolCall = function (array $call = []) use (&$built, $sse, $agentId) {
                $built++;
                $sse->emit('lane', [
                    'agent_id' => $agentId,
                    'status' => 'building',
                    'built' => $built,
                    'total' => 1,
                ]);
            };
            $qaEmitter = new SseToolEmitter($onToolCall, $agentId);
            $worker->observe($qaEmitter);

            $prompt = $this->buildQaPrompt($reviewer, $openContentId, $canvasHtml);
            $libHint = $this->formatLibrariesHint((array) ($ctx['libraries'] ?? []));
            if ($libHint !== '') {
                $prompt .= "\n\n" . $libHint;
            }
            $cssVarsHint = $this->formatCssVarsHint((array) ($ctx['css_vars'] ?? []));
            if ($cssVarsHint !== '') {
                $prompt .= "\n\n" . $cssVarsHint;
            }

            AgentChatMessage::create([
                'chat_id' => $qaChat->id,
                'role' => 'user',
                'content' => $prompt,
                'metadata' => [
                    'user_id' => $userId,
                    'swarm' => true,
                    'swarm_qa' => $reviewer['role'],
                    'lane_agent_id' => $agentId,
                    'timestamp' => now()->toISOString(),
                ],
            ]);

            $worker->chat(new UserMessage($prompt))->getMessage();

            $fixed = $built > 0 ? $built : count($qaEmitter->all());
            $sse->emit('lane', [
                'agent_id' => $agentId,
                'status' => 'done',
                'built' => $fixed,
                'total' => max(1, $fixed),
                'title' => $title,
                'url' => '',
            ]);

            return ['agent_id' => $agentId, 'status' => 'done', 'built' => $fixed, 'url' => ''];
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error(
                'Swarm QA lane failed [' . $agentId . ']: ' . $e->getMessage(),
                ['exception' => $e]
            );
            $sse->emit('lane', [
                'agent_id' => $agentId,
                'status' => 'error',
                'built' => 0,
                'total' => 1,
                'title' => $title,
                'url' => '',
                'message' => $e->getMessage(),
            ]);

            return ['agent_id' => $agentId, 'status' => 'error', 'built' => 0, 'url' => '', 'message' => $e->getMessage()];
        }
    }

    /**
     * Build the focused review-and-fix prompt for a QA reviewer. One tight job per
     * reviewer: contrast OR spacing, fix in place, never delete, stay off the
     * other reviewer's concern so the two never fight over the same declarations.
     *
     * @param array{agent_id:string,title:string,role:string} $reviewer
     */
    protected function buildQaPrompt(array $reviewer, int $openContentId, string $canvasHtml): string
    {
        // The Layout reviewer is ALLOWED to change layout — but still only via CSS
        // (it never deletes, moves or duplicates DOM, and never rewrites copy).
        $scopeLine = $reviewer['role'] === 'layout'
            ? 'Never delete, move, duplicate DOM or rewrite copy — you restructure LAYOUT with apply_css only (on the container).'
            : 'Never delete, move, duplicate, or restructure anything; never rewrite copy.';

        $head = '[Swarm QA reviewer — you are the "' . $reviewer['title'] . '" agent. The page the user is watching is OPEN LIVE on the canvas'
            . ($openContentId > 0 ? ' (content_id=' . $openContentId . ')' : '')
            . '. First call get_dom (and get_css_vars) to read the REAL current page, then fix ONLY your own class of defect, in place, with apply_css. ' . $scopeLine . ' Touch nothing that is already fine.]';

        if ($reviewer['role'] === 'layout') {
            $job = "\n\n[YOUR JOB — LAYOUT / STRUCTURE. The sections must be visually STRUCTURED, not a flat vertical stack of text.\n"
                . "WORK FAST AND DECISIVELY: the current page markup is already given below as [Current page canvas markup]; read it there — do NOT call get_dom more than once or twice. Then fix EVERY flat section in as few apply_css calls as you can (one container per call), and finish. Do not loop re-reading the page.\n"
                . "ALWAYS make grids with grid-template-columns:repeat(auto-fit,minmax(200px,1fr)) — NEVER fixed pixel columns like repeat(3,250px). This single rule IS the responsiveness: it gives fewer columns as the width shrinks and a single column only when very narrow. DO NOT add an @media(max-width:...) rule that forces grid-template-columns:1fr — the Live-Edit canvas the user watches is NARROWER than a full browser (the chat panel takes part of the width), so a 768px (or similar) breakpoint would wrongly collapse every grid to a vertical stack there and the user would not see the grid at all. Let auto-fit handle every width; add NO max-width media query on these grids.\n"
                . "Find every group of repeated sibling items that is stacked in one column but should be a multi-column grid or horizontal flow, and lay it out properly WITH CSS ONLY (apply_css on the CONTAINER that holds the siblings — if they are separate .element blocks under one region, target that region):\n"
                . "• repeated FEATURE / BENEFIT / SERVICE items (icon + heading + line) stacked vertically -> a responsive card GRID: display:grid; grid-template-columns:repeat(auto-fit,minmax(200px,1fr)); gap:1.5rem; align-items:stretch; and give each item a CARD surface (padding ~1.5rem, a subtle background, border-radius ~12px, a light border or soft shadow) so it reads as a card, with its icon sized up and spaced from the heading;\n"
                . "• numbered STEPS / 'How it works' stacked vertically -> a responsive grid/flow with the number as a badge (circle, accent background);\n"
                . "• STATS / metrics / value props -> an evenly distributed flex/grid row;\n"
                . "• PRICING / plans -> equal-width columns;\n"
                . "• a GALLERY of stacked images -> a responsive image grid (grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); images object-fit:cover, equal radius);\n"
                . "• body content that runs the FULL page width with no max-width -> constrain text blocks to a readable max-width (~1200px) and centre them (margin-inline:auto).\n"
                . "Make EVERY grid responsive — prefer auto-fit/minmax, or add an @media (max-width:768px){ grid-template-columns:1fr } so it stacks cleanly on phones. Align items to a shared baseline. Change ONLY structure/layout CSS (display, grid/flex, grid-template-columns, alignment, and the card's own padding/background/border-radius/shadow) — do NOT touch section-to-section spacing (the Spacing agent owns that) or text colour (the Contrast agent owns that), and never change copy. After your fixes, re-read and confirm each group now reads as a designed layout, not a plain list.]";
        } elseif ($reviewer['role'] === 'contrast') {
            $job = "\n\n[YOUR JOB — COLOUR CONTRAST / BLENDING. Find every place where a foreground colour blends into what is behind it and make it readable.\n"
                . "INSPECT FIRST — do not eyeball it: (a) call get_computed_styles — it lists EVERY button/CTA with its `color`, `background` AND `effectiveBackground` (the real surface behind a transparent/outline button); (b) call get_css to read your own colour rules (the exact selectors to change). Then compare each element's text colour to its effectiveBackground mathematically — if they are the same or near-same (e.g. color rgb(255,255,255) on effectiveBackground rgb(255,255,255) or rgb(255,248,240)), it is INVISIBLE and MUST be fixed.\n"
                . "CHECK EVERY BUTTON — this is the #1 miss: an OUTLINE/GHOST/SECONDARY/LIGHT button (transparent or white fill) whose label is white/light sitting on a white/cream/light section → the label disappears. For each button compare its `color` to its `effectiveBackground`, not to its own transparent fill. A 'light' or 'ghost' button on a light section needs DARK text (and usually a dark or brand border/fill); a ghost button on a dark section needs light text.\n"
                . "Also catch:\n"
                . "• text or a heading the same (or near-same) colour as its background — white/light on white/light, dark on dark;\n"
                . "• HEADER/NAV ICONS that match the bar behind them (search / account / cart / hamburger / close ×);\n"
                . "• a LINK indistinguishable from the body text around it;\n"
                . "• a CARD/CALLOUT/SECTION given a different background whose text still inherits the page colour.\n"
                . "FIX each with apply_css by setting the FOREGROUND for THAT surface: light surface -> text #182433, muted #4b5563; dark surface -> text #ffffff, muted #cbd5e1; keep brand accents where used for emphasis but make sure they read. Target >= 4.5:1 for text, >= 3:1 for large text / icons / UI. Change ONLY colour (and a button's own border/fill where needed to make the label read) — never spacing, layout or copy. After your fixes, call get_computed_styles AGAIN and confirm every button's colour now differs clearly from its effectiveBackground.]";
        } else {
            $job = "\n\n[YOUR JOB — SPACING / ALIGNMENT. Find every spacing mismatch and make the rhythm consistent:\n"
                . "• a LOGO / brand / heading crammed against an edge or not vertically centred in its bar (give it a consistent gutter + centre it);\n"
                . "• inconsistent SECTION PADDING between sections (normalise to one scale — e.g. a clamp-based vertical padding so every section breathes the same);\n"
                . "• uneven GAPS between cards / grid items (use a single gap value);\n"
                . "• elements that TOUCH or are cramped with no breathing room from the one above/below;\n"
                . "• MISALIGNED columns or items that should share a baseline;\n"
                . "• buttons / pills with too little internal padding.\n"
                . "FIX each with apply_css using consistent values (prefer the design tokens / a shared scale over one-off pixels). Change ONLY spacing, alignment and internal padding — never colour, never copy, never delete. Keep every change subtle and consistent with the existing design.]";
        }

        $canvasContext = $this->summarizeCanvas($canvasHtml);
        $ctx = $canvasContext !== '' ? "\n\n[Current page canvas markup]\n" . $canvasContext : '';

        return $head . $job . $ctx;
    }

    /**
     * Run ONE lane end to end: bind its canvas context, spin up a dedicated
     * LiveEdit worker on its own AgentChat thread, stream the lane-tagged
     * started/building/tool/done frames, and return the lane's done record.
     *
     * Shared by the sequential combined stream and the Phase-2 per-process lane
     * stream — the only difference between the two is WHERE the context binding
     * lives (same process, rebound per lane vs. a fresh process per lane).
     *
     * @param array<string, mixed> $lane
     * @param array<string, mixed> $plan
     * @param array{total_lanes?:int,css_vars?:array,selected_element?:array,selected_layout?:array} $ctx
     * @return array<string, mixed> the lane's entry for the final `done` frame
     */
    protected function runLane(
        SseToolEmitter $sse,
        array $lane,
        array $plan,
        bool $isOpenPage,
        int $openContentId,
        string $canvasHtml,
        array $ctx,
        ?int $userId
    ): array {
        $laneAgentId = (string) $lane['agent_id'];
        $totalLanes = (int) ($ctx['total_lanes'] ?? 1);

        $sse->emit('lane', [
            'agent_id' => $laneAgentId,
            'status' => 'started',
            'built' => 0,
            'total' => $totalLanes,
            'title' => $lane['title'],
            'url' => $lane['url'],
        ]);

        try {
            // Bind the canvas context for THIS lane. In the per-process (parallel)
            // path this binding is private to the process, so concurrent lanes do
            // not share — and cannot clobber — it. Only the open page gets the real
            // live DOM (add_section runs live); off-canvas lanes get an empty DOM
            // and build their page through create_content + CRUD.
            app()->instance('mw.ai.liveedit.context', [
                'dom' => $isOpenPage ? $canvasHtml : '',
                'edit_fields' => [],
                'computed_styles' => [],
                'css_vars' => $ctx['css_vars'] ?? [],
                // The open-page lane can read its own current CSS (get_css) to extend
                // it; off-canvas lanes start fresh so they get none.
                'current_ai_css' => $isOpenPage ? (string) ($ctx['current_ai_css'] ?? '') : '',
                'current_ai_page_css' => $isOpenPage ? (string) ($ctx['current_ai_page_css'] ?? '') : '',
                'selected_element' => $isOpenPage ? ($ctx['selected_element'] ?? []) : [],
                'selected_layout' => $isOpenPage ? ($ctx['selected_layout'] ?? []) : [],
                // So create_content in an off-canvas lane makes the new page on the
                // SAME template as the page the build started on (consistent design).
                'editing_template' => (string) ($ctx['editing_template'] ?? ''),
            ]);

            $agentFactory = app(AgentFactory::class);

            // PER-LANE AgentChat thread, unique title per lane, so each worker
            // keeps its own isolated memory/history end to end.
            $laneChat = $agentFactory->createOrGetChat(
                agentType: 'liveedit',
                title: $lane['thread_title'],
                userId: $userId
            );

            $worker = $agentFactory->agentWithChat($laneChat);

            // Lane-tagged emitter: auto tool frames carry this lane's agent_id,
            // and the onToolCall callback streams `building` progress.
            $laneBuilt = 0;
            $onToolCall = function (array $call = []) use (&$laneBuilt, $sse, $laneAgentId, $totalLanes) {
                $laneBuilt++;
                $sse->emit('lane', [
                    'agent_id' => $laneAgentId,
                    'status' => 'building',
                    'built' => $laneBuilt,
                    'total' => $totalLanes,
                ]);
            };
            $laneEmitter = new SseToolEmitter($onToolCall, $laneAgentId);
            $worker->observe($laneEmitter);

            // Seed the lane thread with its brief for traceability.
            AgentChatMessage::create([
                'chat_id' => $laneChat->id,
                'role' => 'user',
                'content' => $lane['prompt'],
                'metadata' => [
                    'user_id' => $userId,
                    'swarm' => true,
                    'lane_agent_id' => $laneAgentId,
                    'timestamp' => now()->toISOString(),
                ],
            ]);

            $lanePrompt = $this->buildLanePrompt($lane, $plan, $isOpenPage, $openContentId, $canvasHtml);
            // Tell the lane worker which JS libraries are loaded on the page so it
            // can drive motion with gsap/ScrollTrigger (see LibrariesHint).
            $libHint = $this->formatLibrariesHint((array) ($ctx['libraries'] ?? []));
            if ($libHint !== '') {
                $lanePrompt .= "\n\n" . $libHint;
            }
            $cssVarsHint = $this->formatCssVarsHint((array) ($ctx['css_vars'] ?? []));
            if ($cssVarsHint !== '') {
                $lanePrompt .= "\n\n" . $cssVarsHint;
            }
            $worker->chat(new UserMessage($lanePrompt))->getMessage();

            $built = $laneBuilt > 0 ? $laneBuilt : count($laneEmitter->all());

            $sse->emit('lane', [
                'agent_id' => $laneAgentId,
                'status' => 'done',
                'built' => $built,
                'total' => $totalLanes,
                'title' => $lane['title'],
                'url' => $lane['url'],
            ]);

            return [
                'agent_id' => $laneAgentId,
                'status' => 'done',
                'built' => $built,
                'url' => $lane['url'],
            ];
        } catch (\Throwable $laneError) {
            \Illuminate\Support\Facades\Log::error(
                'Swarm page lane failed [' . $laneAgentId . ']: ' . $laneError->getMessage(),
                ['url' => $lane['url'] ?? '', 'exception' => $laneError]
            );
            $sse->emit('lane', [
                'agent_id' => $laneAgentId,
                'status' => 'error',
                'built' => 0,
                'total' => $totalLanes,
                'title' => $lane['title'],
                'url' => $lane['url'],
                'message' => $laneError->getMessage(),
            ]);

            return [
                'agent_id' => $laneAgentId,
                'status' => 'error',
                'built' => 0,
                'url' => $lane['url'],
                'message' => $laneError->getMessage(),
            ];
        }
    }

    /**
     * NAVIGATION subagent — runs AFTER the page lanes and wires the built pages
     * into the header menu. Deterministic (not model-driven) so it is reliable:
     * it resolves each planned page by url/title to its content id, then REBUILDS
     * the header_menu fresh (dropping the items accumulated by earlier builds) with
     * one item per page, in reading order, and clears the menu cache so the header
     * re-renders. Emits a lane-tagged frame (agent_id "nav") for the swarm board.
     *
     * @param array<string, mixed> $plan
     * @return array<string, mixed> the nav lane's done record
     */
    protected function buildNavigation(array $plan, ?SseToolEmitter $sse = null, int $openContentId = 0): array
    {
        if ($sse) { $sse->emit('lane', ['agent_id' => 'nav', 'status' => 'started', 'built' => 0, 'total' => 1, 'title' => 'Navigation', 'url' => '']); }
        $built = 0;
        try {
            $lanes = (array) ($plan['lanes'] ?? []);
            $pages = [];
            // The home/open page FIRST, resolved by its real content id — the
            // plan's home-lane url is a slug ("home") that usually does not match
            // the page the build opened on (e.g. "nimbus-home"), so url lookup
            // would miss it. Use its own lane title when we have it.
            if ($openContentId > 0) {
                $oc = \Modules\Content\Models\Content::find($openContentId);
                if ($oc && (int) $oc->is_deleted === 0) {
                    $homeTitle = trim((string) (($lanes[0]['title'] ?? '') ?: $oc->title));
                    $pages[] = ['id' => (int) $oc->id, 'title' => $homeTitle !== '' ? $homeTitle : 'Home'];
                }
            }
            foreach ($lanes as $lane) {
                $lane = (array) $lane;
                $url = trim((string) ($lane['url'] ?? ''), '/ ');
                $title = trim((string) ($lane['title'] ?? ''));
                $c = null;
                if ($url !== '') {
                    $c = \Modules\Content\Models\Content::where('url', $url)->where('is_deleted', 0)->orderBy('id', 'desc')->first();
                }
                if (!$c && $title !== '') {
                    $c = \Modules\Content\Models\Content::where('title', $title)->where('is_deleted', 0)->orderBy('id', 'desc')->first();
                }
                if ($c) {
                    $pages[] = ['id' => (int) $c->id, 'title' => $title !== '' ? $title : (string) $c->title];
                }
            }
            // Dedup by content id, keep reading order.
            $seen = [];
            $ordered = [];
            foreach ($pages as $p) {
                if (!isset($seen[$p['id']])) {
                    $seen[$p['id']] = 1;
                    $ordered[] = $p;
                }
            }

            if (!empty($ordered)) {
                $group = \Modules\Menu\Models\Menu::whereNull('parent_id')->where('title', 'header_menu')->first();
                if (!$group) {
                    $group = \Modules\Menu\Models\Menu::create(['title' => 'header_menu']);
                }
                // Fresh navigation for THIS site: drop the accumulated items and add
                // one link per built page (otherwise every build piles more items on).
                \Modules\Menu\Models\Menu::where('parent_id', $group->id)->delete();
                $pos = 0;
                foreach ($ordered as $p) {
                    $pos++;
                    \Modules\Menu\Models\Menu::create([
                        'parent_id' => $group->id,
                        'title' => $p['title'],
                        'content_id' => $p['id'],
                        'item_type' => 'content',
                        'position' => $pos,
                        'is_active' => 1,
                    ]);
                    $built++;
                }
                // The header menu module caches its items — clear it so the new nav
                // renders instead of the stale cached menu.
                $this->clearMenuCache();
            }

            if ($sse) { $sse->emit('lane', ['agent_id' => 'nav', 'status' => 'done', 'built' => $built, 'total' => 1, 'title' => 'Navigation', 'url' => '']); }

            return ['agent_id' => 'nav', 'status' => 'done', 'built' => $built, 'url' => ''];
        } catch (\Throwable $e) {
            if ($sse) { $sse->emit('lane', ['agent_id' => 'nav', 'status' => 'error', 'built' => 0, 'total' => 1, 'title' => 'Navigation', 'url' => '']); }

            return ['agent_id' => 'nav', 'status' => 'error', 'built' => 0, 'url' => ''];
        }
    }

    /** Clear the Microweber menu cache so a rebuilt menu renders. */
    protected function clearMenuCache(): void
    {
        foreach (['menus', 'menus/global'] as $group) {
            try { app()->cache_manager->delete($group); } catch (\Throwable $e) {}
        }
    }

    /**
     * SSE response headers (mirrors AiController::agentChatStream).
     *
     * @return array<string, string>
     */
    protected function sseHeaders(): array
    {
        return [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
            'Connection' => 'keep-alive',
        ];
    }

    /**
     * The template the build is happening on: the open page's own template, else
     * the site default. Created (off-canvas) pages inherit this so the whole site
     * stays on one template + design.
     */
    protected function editingTemplate(int $openContentId): string
    {
        try {
            if ($openContentId > 0) {
                $c = \Modules\Content\Models\Content::find($openContentId);
                if ($c && !empty($c->active_site_template)) {
                    return (string) $c->active_site_template;
                }
            }
        } catch (\Throwable $e) {
            // fall through to the site default
        }

        try {
            return function_exists('get_option') ? (string) get_option('current_template', 'template') : '';
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * Run the planner and normalize its output into a stable internal shape:
     *   ['design' => ['tokens' => array, 'summary' => string],
     *    'lanes'  => [['agent_id','title','url','order','prompt','summary','thread_title'], …]]
     *
     * Defensive: a missing planner class, a thrown planner, or an odd return
     * shape degrades to a single on-canvas lane so the stream still honours the
     * contract rather than dying.
     */
    protected function runPlanner(string $brief, array $context): array
    {
        $raw = null;
        $plannerClass = \Modules\Ai\Agents\SwarmPlannerAgent::class;

        if (class_exists($plannerClass)) {
            try {
                $planner = app($plannerClass);
                if (method_exists($planner, 'plan')) {
                    $raw = $planner->plan($brief, $context);
                }
            } catch (\Throwable $e) {
                $raw = null;
            }
        }

        return $this->normalizePlan($raw, $brief);
    }

    /**
     * Coerce whatever the planner returned (array | object | JSON string | null)
     * into the internal plan shape, filling sane defaults.
     */
    protected function normalizePlan(mixed $raw, string $brief): array
    {
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : null;
        }
        if (is_object($raw)) {
            $raw = json_decode(json_encode($raw), true) ?: null;
        }

        $design = [];
        $lanesRaw = [];
        if (is_array($raw)) {
            $design = (array) ($raw['design'] ?? []);
            $lanesRaw = (array) ($raw['lanes'] ?? []);
        }

        $tokens = $this->normalizeTokens((array) ($design['tokens'] ?? []));
        $designSummary = trim((string) ($design['summary'] ?? ''));
        $brand = trim((string) ($design['brand'] ?? ''));

        $runId = substr((string) Str::uuid(), 0, 8);
        $lanes = [];
        $order = 0;
        foreach ($lanesRaw as $laneRaw) {
            $laneRaw = (array) $laneRaw;
            $order++;
            $laneOrder = (int) ($laneRaw['order'] ?? $order);
            $title = trim((string) ($laneRaw['title'] ?? ('Page ' . $laneOrder)));
            $url = trim((string) ($laneRaw['url'] ?? Str::slug($title) ?: ('page-' . $laneOrder)));
            $agentId = trim((string) ($laneRaw['agent_id'] ?? ('worker-' . $laneOrder)));
            $prompt = trim((string) ($laneRaw['prompt'] ?? ''));
            if ($prompt === '') {
                $prompt = "Build the \"{$title}\" page ({$url}) for this site.";
            }
            $summary = trim((string) ($laneRaw['summary'] ?? Str::limit($prompt, 140)));

            $lanes[] = [
                'agent_id' => $agentId,
                'title' => $title,
                'url' => $url,
                'order' => $laneOrder,
                'prompt' => $prompt,
                'summary' => $summary,
                // Unique per run so re-runs don't collide on firstOrCreate(title).
                'thread_title' => "Swarm[{$runId}] {$laneOrder}. {$title}",
            ];
        }

        // Fallback: no usable plan → one on-canvas lane that builds from the brief.
        if (empty($lanes)) {
            $lanes[] = [
                'agent_id' => 'worker-1',
                'title' => 'Home',
                'url' => 'home',
                'order' => 1,
                'prompt' => $brief,
                'summary' => Str::limit($brief, 140),
                'thread_title' => "Swarm[{$runId}] 1. Home",
            ];
        }

        // Keep lanes strictly in reading order.
        usort($lanes, static fn ($a, $b) => $a['order'] <=> $b['order']);

        return [
            'design' => ['tokens' => $tokens, 'summary' => $designSummary, 'brand' => $brand],
            'lanes' => $lanes,
        ];
    }

    /**
     * Lock the shared site header BEFORE any lane runs: set the site title to the
     * brand the planner named, so the one global template header (logo + nav that
     * every page shares) carries this build's brand instead of whatever a previous
     * build left in the `website_title` option. The header's COLOURS are handled
     * separately — buildGlobalCss() binds the header/logo/nav to the design tokens,
     * so the shared header is re-styled on every build and never keeps the old
     * template/build palette. No-op when the planner named no brand.
     */
    protected function lockHeaderBrand(array $plan): void
    {
        $brand = trim((string) ($plan['design']['brand'] ?? ''));
        if ($brand === '') {
            return;
        }

        try {
            if (!function_exists('save_option')) {
                return;
            }

            // The site title (used in <title>, some templates' header fallback).
            save_option([
                'option_key' => 'website_title',
                'option_value' => $brand,
                'option_group' => 'website',
            ]);

            // The Logo module renders its OWN per-instance text option, NOT
            // website_title — option_key 'text' under a group that is the logo
            // module's id (e.g. "header-logo-header-layout",
            // "footer-logo-footer-layout"). A previous build's brand lives there,
            // so update every logo-module text option to this build's brand.
            $logoTextGroups = \Illuminate\Support\Facades\DB::table('options')
                ->where('option_key', 'text')
                ->where('option_group', 'like', '%logo%')
                ->pluck('option_group');
            foreach ($logoTextGroups as $group) {
                save_option([
                    'option_key' => 'text',
                    'option_value' => $brand,
                    'option_group' => (string) $group,
                ]);
            }
        } catch (\Throwable $e) {
            // Non-fatal: a failed brand set must never abort the build.
        }
    }

    /**
     * Normalize a token map: trim, ensure each name starts with "--", drop empties.
     *
     * @param array<string, mixed> $tokens
     * @return array<string, string>
     */
    protected function normalizeTokens(array $tokens): array
    {
        $out = [];
        foreach ($tokens as $name => $value) {
            $name = trim((string) $name);
            $value = trim((string) $value);
            if ($name === '' || $value === '') {
                continue;
            }
            if (strncmp($name, '--', 2) !== 0) {
                $name = '--' . ltrim($name, '-');
            }
            $out[$name] = $value;
        }

        return $out;
    }

    /**
     * Build the ONE global apply_css the coordinator ships from the design tokens:
     * a :root block mirroring every token plus a few base element bindings so the
     * design system is visible even where a template doesn't itself read a token.
     *
     * @param array<string, string> $tokens
     */
    protected function buildGlobalCss(array $tokens): string
    {
        $root = ":root {\n";
        foreach ($tokens as $name => $value) {
            $root .= "  {$name}: {$value};\n";
        }
        $root .= "}\n";

        $base = "body { background: var(--mw-background-color, #ffffff); color: var(--mw-body-color, #182433); }\n"
            . "h1, h2, h3, h4, h5, h6 { color: var(--mw-heading-color, inherit); }\n"
            . "a { color: var(--mw-link-color, inherit); }\n";

        // SHARED GLOBAL HEADER / NAV — the template's header (logo + menu) is one
        // piece of chrome shared by every page that no single page lane owns, so
        // the coordinator re-styles it here, once, bound to the design tokens. The
        // global live_edit.css ACCUMULATES across builds, so without this a new
        // build inherits the previous build's header colours (the "header is the
        // old style" bug). !important is deliberate: it overrides the colours an
        // earlier build left in this same file. Brand TEXT is set separately via
        // lockHeaderBrand() (the website_title option the logo module renders).
        //
        // Two layers, because templates split into two camps:
        //  (1) TOKEN-DRIVEN headers (Plain/Big/…) read their own header/footer
        //      chrome tokens (--mw-*header*, --mw-footer-*). A previous build's
        //      stale values for these persist (set_css_var merges per-token), so
        //      we re-derive them from THIS build's main palette.
        //  (2) CLASS-DRIVEN headers — a generic selector pass for templates whose
        //      header isn't token-driven.
        $derivedTokens = ":root {\n"
            . "  --mw-header-background-color: var(--mw-background-color) !important;\n"
            . "  --mw-header-link-color: var(--mw-heading-color) !important;\n"
            . "  --mw-header-link-hover-color: var(--mw-link-color) !important;\n"
            . "  --mw-top-header-background-color: var(--mw-background-color) !important;\n"
            . "  --mw-top-header-link-color: var(--mw-body-color) !important;\n"
            . "  --mw-top-header-link-hover-color: var(--mw-link-color) !important;\n"
            . "  --mw-top-header-button-background-color: var(--mw-primary-color, var(--mw-btn-background-color)) !important;\n"
            . "  --mw-top-header-button-text-color: var(--mw-btn-text-color) !important;\n"
            . "  --mw-footer-background-color: var(--mw-section-background-color, var(--mw-background-color)) !important;\n"
            . "  --mw-footer-link-color: var(--mw-link-color) !important;\n"
            . "  --mw-footer-text-color: var(--mw-paragraph-color, var(--mw-body-color)) !important;\n"
            // The language/currency switcher modules read their OWN surface/text
            // tokens (--mw-surface, --mw-text-color, --mw-text-muted) which the
            // design system doesn't name — map them to the palette so the switcher
            // inherits the template (dark surface + light text) instead of its
            // light-theme fallback (white pill + dark text).
            . "  --mw-surface: var(--mw-section-background-color, var(--mw-background-color)) !important;\n"
            . "  --mw-surface-hover: var(--mw-section-background-color, var(--mw-background-color)) !important;\n"
            . "  --mw-text-color: var(--mw-body-color) !important;\n"
            . "  --mw-text-muted: var(--mw-paragraph-color, var(--mw-body-color)) !important;\n"
            . "}\n";

        // Real Microweber header hooks (what the rendered header actually uses:
        // #mw-header-background bar, #header-logo-header-layout .logo-text, the
        // .menu_element_link nav links, the .mw-lang-switcher, the header icons)
        // — these must match prior builds' own selectors to outrank them, and
        // since this build's apply_css lands LAST in the accumulating file, equal
        // specificity means this build wins. Plus a generic fallback pass for
        // templates whose header isn't built on these exact ids.
        $header = "#mw-header-background, #mw-header-background.header-background { background: var(--mw-background-color) !important; }\n"
            . ".top-header-background, .templates-top-header-menu .top-header-background.header-top { background: var(--mw-background-color) !important; }\n"
            . "#header-logo-header-layout .logo-text, .logo-text { color: var(--mw-heading-color) !important; font-family: var(--mw-heading-font-family, inherit) !important; }\n"
            . "#mw-header-background .navbar-nav .nav-link, #mw-header-background .menu_element_link, .menu_element_link { color: var(--mw-body-color) !important; }\n"
            . "#mw-header-background .menu_element_link:hover, #mw-header-background .navbar-nav .nav-link:hover { color: var(--mw-link-color) !important; }\n"
            . ".btn-search .nav-link, .btn-member .nav-link, .btn-shopping-cart .nav-link { color: var(--mw-link-color) !important; }\n"
            // Top promo/contact bar links — the phone number, email and any
            // other links live there as plain Bootstrap `.nav-link`s whose
            // default (blue) outranks the template's `.header-top a` token rule,
            // so they stay unthemed unless we claim them for the token here.
            . ".header-top .nav-link, .header-top .btn-phone a, .header-top a.nav-link, .top-header-background .nav-link, .templates-top-header-menu .nav-link { color: var(--mw-top-header-link-color, var(--mw-body-color)) !important; }\n"
            . ".header-top .nav-link:hover, .top-header-background .nav-link:hover, .templates-top-header-menu .nav-link:hover { color: var(--mw-top-header-link-hover-color, var(--mw-link-color)) !important; }\n"
            . ".mw-lang-switcher__toggle, .mw-lang-switcher__current { color: var(--mw-body-color) !important; }\n"
            // Language-switcher dropdown items live as <a> inside the header, so a
            // prior build's `#header-layout .nav-item a { color:#d4af37 !important }`
            // bleeds gold onto them and the ACTIVE language. Match that id-level
            // specificity so this build's palette wins (active = the accent colour).
            . "#mw-header-background .mw-lang-switcher__menu, #header-layout .mw-lang-switcher__menu { background: var(--mw-section-background-color, var(--mw-background-color)) !important; }\n"
            . "#mw-header-background a.mw-lang-switcher__item, #header-layout a.mw-lang-switcher__item { color: var(--mw-body-color) !important; }\n"
            . "#mw-header-background a.mw-lang-switcher__item.is-active, #header-layout a.mw-lang-switcher__item.is-active, #mw-header-background a.mw-lang-switcher__item.is-active .mw-lang-switcher__item-name { color: var(--mw-primary-color, var(--mw-link-color)) !important; }\n"
            . "#mw-header-background .mw-lang-switcher__check, #header-layout .mw-lang-switcher__check { color: var(--mw-primary-color, var(--mw-link-color)) !important; }\n"
            // Generic fallback for non-id-based template headers.
            . "header, .mw-template-header, .nav-wrapper, .menu-wrapper, .module-menu { background-color: var(--mw-background-color, transparent) !important; }\n"
            . ".module-logo, .module-logo a, .nav-logo a, .navbar-brand { color: var(--mw-heading-color, inherit) !important; }\n"
            . ".module-menu a, .menu-items a, nav a.nav-link, .mw-nav a { color: var(--mw-link-color, var(--mw-body-color, inherit)) !important; }\n";

        return $root . $base . $derivedTokens . $header;
    }

    /**
     * Assemble the worker's prompt: the lane's own brief plus a preamble that
     * pins the shared design system, the target page, and whether this lane runs
     * live on the open canvas (add_section) or off-canvas (create_content).
     *
     * @param array<string, mixed> $lane
     * @param array<string, mixed> $plan
     */
    protected function buildLanePrompt(array $lane, array $plan, bool $isOpenPage, int $openContentId, string $canvasHtml): string
    {
        $preamble = '[Swarm lane — you are the worker for the "' . $lane['title'] . '" page (url: ' . $lane['url'] . ').';
        if ($isOpenPage) {
            if ($openContentId > 0) {
                $preamble .= ' This page is OPEN in the editor (content_id=' . $openContentId . ').';
            }
            $preamble .= ' Build it LIVE on the canvas with add_section (+ apply_css); it is applied live as you go.'
                . ' The page has already been cleared of the starter template\'s placeholder content, so just BUILD'
                . ' the real "' . $lane['title'] . '" page from the top — do NOT spend tool calls hunting for or'
                . ' deleting old sections; focus every call on building and STYLING your sections.]';
        } else {
            // Off-canvas lane. If a page already exists at this url (e.g. the
            // starter About/Contact pages the main nav links to), EDIT it in place
            // so the menu keeps pointing at the real content. Creating a new page
            // here makes an orphaned duplicate at a timestamped url the nav never
            // links to — the defect this branch exists to avoid.
            $existing = \Modules\Content\Models\Content::where('url', $lane['url'])
                ->where('is_deleted', 0)
                ->orderBy('id')
                ->first();
            if ($existing) {
                $preamble .= ' This page is NOT the open canvas page, but it ALREADY EXISTS'
                    . ' (content_id=' . (int) $existing->id . ', url: ' . $lane['url'] . ') and the main'
                    . ' navigation already links to it. EDIT THAT EXISTING PAGE IN PLACE: call'
                    . ' content_edit with id=' . (int) $existing->id . ' and content_body set to your'
                    . ' complete new "' . $lane['title'] . '" HTML (reusing the shared design classes).'
                    . ' Do NOT call create_content — that would make a duplicate page at a new url the'
                    . ' nav does not link to. You may content_edit again to refine the same page.]';
            } else {
                $preamble .= ' This page is NOT the open canvas page and does NOT exist yet — build it'
                    . ' OFF-CANVAS with create_content (title + url: ' . $lane['url'] . ' + content HTML)'
                    . ' and the content CRUD tools, reusing the shared design classes.]';
            }
        }

        // Every lane styles into the ONE shared GLOBAL layer. The swarm is
        // building a single cohesive site, so page-scoped CSS fragments the
        // design and the look is lost on the other pages.
        $preamble .= "\n\n[STYLE GLOBALLY — use apply_css (the GLOBAL layer, shared by every page) for ALL your "
            . 'CSS, including your own prefixed section classes. Do NOT use apply_page_css: it scopes the styling '
            . 'to this one page, so the rest of the site loses it. set_css_var (tokens) is global too.]';

        $designSummary = trim((string) ($plan['design']['summary'] ?? ''));
        if ($designSummary !== '') {
            $preamble .= "\n\n[SHARED DESIGN SYSTEM (already locked globally by the coordinator — reuse it, do NOT re-pick fonts/colours): "
                . $designSummary . ']';
        }

        $tokens = (array) ($plan['design']['tokens'] ?? []);
        if (!empty($tokens)) {
            $preamble .= "\n\n[Design tokens in effect: " . implode(', ', array_map(
                static fn ($k, $v) => $k . '=' . $v,
                array_keys($tokens),
                array_values($tokens)
            )) . ']';
            // The shared body/paragraph token is tuned for the PAGE background. On
            // a dark-themed page it is light — so any light/white card you add
            // would get near-invisible light text if it just inherits. Force the
            // worker to set surface-local text colours on every block it tints.
            $preamble .= "\n\n[CONTRAST — the body/paragraph tokens above are tuned for the PAGE background. Any card, panel, callout or section you give a DIFFERENT background MUST set its OWN text colours to contrast with THAT background (light surface -> dark text #182433 / muted #4b5563; dark surface -> light text #ffffff / muted #cbd5e1) — never leave a card with only a background and text inheriting the page token. No white/light-grey text on a white card, no dark text on a dark card. Aim >= 4.5:1.]";
        }

        if ($isOpenPage) {
            $canvasContext = $this->summarizeCanvas($canvasHtml);
            if ($canvasContext !== '') {
                $preamble .= "\n\n[Current page canvas markup]\n" . $canvasContext;
            }
        }

        // WORK THE PAGE IN SCOPED PHASES — don't stop at a thin first draft. One
        // lane, several roles done in order, so each page is thorough and finished:
        //  1) STRUCTURE — lay out ALL the sections the brief calls for (hero,
        //     then every supporting section: features/benefits, how-it-works,
        //     proof/stats, gallery/cards, a strong closing CTA). A real page is
        //     typically 5-8 sections, never 1-2.
        //  2) CONTENT — write specific, real copy for every section (headings +
        //     body + button labels); no lorem ipsum, no "coming soon" stubs.
        //  3) EFFECTS — give EVERY section data-mw-reveal (rows of cards get
        //     data-mw-reveal-stagger; hero/background decoration gets
        //     data-mw-parallax) so the page is alive on scroll.
        //  4) QA — re-read what you built (get_dom / your own HTML) and FIX: any
        //     low-contrast or unreadable text (see CONTRAST above), any empty or
        //     placeholder block, any section missing its reveal, anything
        //     off the shared design system. Do NOT delete sections to "redo" —
        //     restyle/rewrite in place. You are done only when the page is
        //     complete, readable and consistent, not after the first section.
        $preamble .= "\n\n[BUILD THOROUGHLY IN PHASES on THIS page: (1) STRUCTURE — all the sections the brief implies (a real page is ~5-8 sections: hero + supporting sections + a closing CTA), not a thin 1-2 section stub; (2) CONTENT — specific real copy everywhere, no lorem/placeholder; (3) EFFECTS — data-mw-reveal on EVERY section (rows get data-mw-reveal-stagger, hero/decoration get data-mw-parallax); (4) QA — re-read your own build and FIX contrast/readability, empty or placeholder blocks, missing reveals, and anything off the design system (restyle in place, never delete to redo). Finish the page completely before you stop.]";

        return $preamble . "\n\n" . $lane['prompt'];
    }

    /**
     * Reduce raw canvas HTML to a compact, model-friendly excerpt (mirrors
     * AiController::summarizeCanvas): strip script/style/svg/comments, collapse
     * whitespace, cap length.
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
     * Pick the lane index that corresponds to the page the user currently has
     * OPEN: match by url first, then fall back to the first lane (order 1).
     *
     * @param list<array<string, mixed>> $lanes
     */
    protected function resolveOpenLaneIndex(array $lanes, string $openUrl, int $openContentId): int
    {
        $openUrl = trim($openUrl, '/ ');
        if ($openUrl !== '') {
            foreach ($lanes as $i => $lane) {
                if (trim((string) $lane['url'], '/ ') === $openUrl) {
                    return $i;
                }
            }
        }

        // Default: the first lane in reading order is the open/home page.
        return 0;
    }
}
