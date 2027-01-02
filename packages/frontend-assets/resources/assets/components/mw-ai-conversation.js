import MicroweberBaseClass from "../api-core/services/containers/base-class.js";
import html2canvas from "html2canvas";

/**
 * Live-Edit AI conversation panel — a Claude-style chat that edits the live site.
 *
 * The user talks to the Live-Edit agent (NeuronAI + local Ollama/Kimi) like a
 * design collaborator ("make the headings blue", "rewrite this title"). Each turn
 * streams over Server-Sent Events (MwAi().agentChatStream): the agent's tool calls
 * arrive as they happen and are applied to the real canvas in real time (apply_css,
 * set_text, set_image), so the change is visible immediately and persists through
 * the normal Live-Edit SAVE button. Conversations are backed by history — the
 * drawer lists past chats and reloads them (/api/ai/user-chats + chat-history/{id}).
 */

const CONV_CSS = `
.mw-ai-conv{
    display:flex; flex-direction:column; height:100%; min-height:420px;
    font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;
    font-size:14px; line-height:1.5; color:#182433; letter-spacing:-.006em;
}
html.dark .mw-ai-conv{ color:#e8eaed; }

.mw-ai-conv-head{
    display:flex; align-items:center; justify-content:space-between;
    padding:0 0 12px; gap:8px;
}
.mw-ai-conv-title{ font-weight:600; font-size:13px; display:flex; align-items:center; gap:8px; letter-spacing:-.01em; }
.mw-ai-conv-title svg{ width:17px; height:17px; opacity:.85; }
.mw-ai-conv-head-actions{ display:flex; gap:2px; }
.mw-ai-conv-iconbtn{
    width:36px; height:36px; min-width:36px; border-radius:9px; border:none;
    display:inline-flex; align-items:center; justify-content:center; cursor:pointer;
    background:transparent; color:inherit;
    transition: background-color .15s ease, color .15s ease;
}
.mw-ai-conv-iconbtn:hover{ background:#18243310; }
html.dark .mw-ai-conv-iconbtn:hover{ background:#ffffff14; }
.mw-ai-conv-iconbtn svg{ width:18px; height:18px; opacity:.72; }
.mw-ai-conv-swarm-btn.is-active{ background:#0d6efd; color:#fff; }
.mw-ai-conv-swarm-btn.is-active svg{ opacity:1; fill:currentColor; }
.mw-ai-conv-swarm-btn.is-active:hover{ background:#0b5ed7; }

.mw-ai-conv-thread{
    flex:1 1 auto; overflow-y:auto; padding:4px 2px; display:flex; flex-direction:column; gap:18px;
}
.mw-ai-conv-msg{ display:flex; flex-direction:column; gap:6px; max-width:100%; }
.mw-ai-conv-msg-bubble{
    line-height:1.55; white-space:pre-wrap; word-wrap:break-word;
}
/* User turns: a soft ink pill, right-aligned. */
.mw-ai-conv-msg.user{ align-items:flex-end; }
.mw-ai-conv-msg.user .mw-ai-conv-msg-bubble{
    background:#182433; color:#fff; border-radius:16px 16px 5px 16px;
    padding:9px 13px; max-width:86%;
}
html.dark .mw-ai-conv-msg.user .mw-ai-conv-msg-bubble{ background:#39424f; color:#fff; }
/* Assistant turns: plain text, no bubble (modern agent-UI style). */
.mw-ai-conv-msg.assistant .mw-ai-conv-msg-bubble{
    background:transparent; color:inherit; padding:0; max-width:100%;
}

/* Messages queued while the AI is thinking — muted, right-aligned pills. */
.mw-ai-conv-queue{ display:flex; flex-direction:column; gap:6px; align-items:flex-end; }
.mw-ai-conv-queued{
    align-self:flex-end; max-width:86%; padding:8px 12px; border-radius:14px;
    background:#18243310; color:#182433; opacity:.7; font-size:13px; line-height:1.4;
    border:1px dashed #18243333; white-space:pre-wrap; word-wrap:break-word;
}
html.dark .mw-ai-conv-queued{ background:#ffffff12; color:#e8eaed; border-color:#ffffff2e; }

.mw-ai-conv-edits{ display:flex; flex-direction:column; gap:5px; }
/* task-2026-11-07 — all the tool-call chips for one turn collapse under ONE
   block: a summary pill ("N steps") that expands to the individual chips. */
.mw-ai-conv-edits-group{ align-self:flex-start; max-width:100%; }
.mw-ai-conv-edits-head{
    display:inline-flex; align-items:center; gap:7px; align-self:flex-start;
    padding:5px 11px; border-radius:999px; font-size:12px; font-weight:600;
    background:#18243309; color:#182433; border:1px solid #18243314;
    cursor:pointer; font-family:inherit; line-height:1.3; transition:background-color .15s ease;
}
.mw-ai-conv-edits-head:hover{ background:#18243312; }
html.dark .mw-ai-conv-edits-head{ background:#ffffff0d; color:#dfe3e8; border-color:#ffffff1f; }
html.dark .mw-ai-conv-edits-head:hover{ background:#ffffff16; }
.mw-ai-conv-edits-ic{ font-size:12px; opacity:.85; }
.mw-ai-conv-edits-caret{ margin-left:2px; font-size:10px; opacity:.6; }
.mw-ai-conv-edits-list{ display:flex; flex-direction:column; gap:5px; }
.mw-ai-conv-edits-group.is-collapsed .mw-ai-conv-edits-list{ display:none; }
.mw-ai-conv-edit{
    display:inline-flex; align-items:center; gap:7px; align-self:flex-start;
    padding:5px 11px; border-radius:999px; font-size:12px; font-weight:500;
    background:#18243309; color:#182433; border:1px solid #18243314;
}
html.dark .mw-ai-conv-edit{ background:#ffffff0d; color:#dfe3e8; border-color:#ffffff1f; }
.mw-ai-conv-edit.err{ background:#e6394612; color:#c62030; border-color:#e6394630; }
.mw-ai-conv-edit svg{ width:14px; height:14px; }
.mw-ai-conv-edit code{ font-size:12px; opacity:.85; }
.mw-ai-conv-editwrap{ display:flex; flex-direction:column; gap:4px; align-self:flex-start; max-width:100%; }
.mw-ai-conv-edit{ cursor:pointer; font-family:inherit; text-align:left; }
.mw-ai-conv-caret{ margin-left:4px; font-size:10px; opacity:.6; }
.mw-ai-conv-edit-details{
    margin:0; padding:9px 11px; border-radius:9px; background:#0d1526; color:#cbd5e1;
    font-size:11.5px; line-height:1.45; max-height:220px; overflow:auto; white-space:pre-wrap;
    word-break:break-word; border:1px solid #ffffff14;
}
html:not(.dark) .mw-ai-conv-edit-details{ background:#111827; color:#e5e7eb; }

/* task-2026-11-29 — collapsed internal/system instruction prompt. Same pill
   look as the "N steps" group so an instruction block reads as one scannable
   line until expanded, instead of a full-height wall of text. */
.mw-ai-conv-msg-system{ align-self:flex-start; max-width:100%; }
.mw-ai-conv-system{ align-self:flex-start; }
.mw-ai-conv-system-summary{
    display:inline-flex; align-items:center; gap:7px; list-style:none; cursor:pointer;
    padding:5px 11px; border-radius:999px; font-size:12px; font-weight:600;
    background:#18243309; color:#182433; border:1px solid #18243314;
    font-family:inherit; line-height:1.3; transition:background-color .15s ease;
}
.mw-ai-conv-system-summary::-webkit-details-marker{ display:none; }
.mw-ai-conv-system-summary::before{ content:"⚙"; font-size:12px; opacity:.85; }
.mw-ai-conv-system-summary::after{ content:"▸"; margin-left:2px; font-size:10px; opacity:.6; }
.mw-ai-conv-system[open] .mw-ai-conv-system-summary::after{ content:"▾"; }
.mw-ai-conv-system-summary:hover{ background:#18243312; }
html.dark .mw-ai-conv-system-summary{ background:#ffffff0d; color:#dfe3e8; border-color:#ffffff1f; }
html.dark .mw-ai-conv-system-summary:hover{ background:#ffffff16; }
.mw-ai-conv-system-body{
    margin:6px 0 0; padding:9px 11px; border-radius:9px; background:#0d1526; color:#cbd5e1;
    font-size:11.5px; line-height:1.5; max-height:260px; overflow:auto;
    word-break:break-word; border:1px solid #ffffff14;
}
html:not(.dark) .mw-ai-conv-system-body{ background:#111827; color:#e5e7eb; }

/* offer_choices — the AI presents options as clickable pills. */
.mw-ai-conv-choices{ display:flex; flex-direction:column; gap:8px; align-self:stretch; }
.mw-ai-conv-choices-prompt{ font-size:13px; line-height:1.45; color:#182433; }
html.dark .mw-ai-conv-choices-prompt{ color:#e8eaed; }
.mw-ai-conv-choices-pills{ display:flex; flex-wrap:wrap; gap:7px; }
.mw-ai-conv-choice{
    padding:8px 13px; border-radius:999px; border:1px solid #18243322; background:#18243308;
    color:inherit; cursor:pointer; font-size:12.5px; font-weight:500; text-align:left; font-family:inherit; line-height:1.25;
    transition: background-color .15s ease, border-color .15s ease, color .15s ease, transform .1s ease;
}
.mw-ai-conv-choice:hover{ background:#0d6efd; border-color:#0d6efd; color:#fff; }
.mw-ai-conv-choice:active{ transform:scale(.97); }
.mw-ai-conv-choice.picked{ background:#0d6efd; border-color:#0d6efd; color:#fff; }
.mw-ai-conv-choice:disabled{ opacity:.5; pointer-events:none; }
html.dark .mw-ai-conv-choice{ background:#ffffff0d; border-color:#ffffff26; }
html.dark .mw-ai-conv-choice:hover{ background:#0d6efd; border-color:#0d6efd; color:#fff; }

.mw-ai-conv-empty{
    margin:auto; text-align:center; color:#8a94a3; padding:20px 12px; max-width:280px;
}
.mw-ai-conv-empty svg{
    width:26px; height:26px; margin-bottom:14px; opacity:.9; padding:9px;
    box-sizing:content-box; border-radius:50%; background:#18243308; color:#182433;
}
html.dark .mw-ai-conv-empty svg{ background:#ffffff12; color:#e8eaed; }
.mw-ai-conv-empty-title{ font-size:14px; font-weight:600; color:#182433; margin-bottom:4px; }
html.dark .mw-ai-conv-empty-title{ color:#e8eaed; }
/* Suggestions read as a tidy stacked list of clickable prompts. */
.mw-ai-conv-suggest{ display:flex; flex-direction:column; gap:7px; margin-top:18px; text-align:left; }
.mw-ai-conv-suggest button{
    padding:9px 13px; border-radius:11px; border:1px solid #18243314; background:#18243305;
    color:inherit; cursor:pointer; font-size:12.5px; text-align:left; line-height:1.3;
    transition: background-color .15s ease, border-color .15s ease;
}
.mw-ai-conv-suggest button:hover{ background:#1824330d; border-color:#18243226; }
html.dark .mw-ai-conv-suggest button{ background:#ffffff08; border-color:#ffffff1a; }
html.dark .mw-ai-conv-suggest button:hover{ background:#ffffff14; border-color:#ffffff2e; }

.mw-ai-conv-typing{ display:inline-flex; flex-wrap:nowrap; align-items:center; gap:4px; padding:12px 14px; max-width:none; }
.mw-ai-conv-typing-label{ flex:0 0 auto; white-space:nowrap; font-size:13px; color:#6b7280; font-weight:600; margin-right:6px; }
.mw-ai-conv-typing span{
    width:7px; height:7px; border-radius:50%; background:#9aa3af; animation:mwAiBlink 1.2s infinite both;
}
.mw-ai-conv-typing span:nth-child(2){ animation-delay:.2s; }
.mw-ai-conv-typing span:nth-child(3){ animation-delay:.4s; }
@keyframes mwAiBlink{ 0%,80%,100%{opacity:.25} 40%{opacity:1} }

/* Unified composer: one rounded field that holds the attach button, the
   auto-growing textarea and the circular send button — focus lights the whole
   box (modern chat-composer pattern). */
.mw-ai-conv-form{
    display:flex; align-items:flex-end; gap:4px; margin-top:10px;
    padding:5px 5px 5px 8px;
    border:1px solid #1824331f; border-radius:16px; background:#fff;
    box-shadow:0 1px 2px rgba(24,36,51,.05);
    transition: border-color .15s ease, box-shadow .15s ease;
}
html.dark .mw-ai-conv-form{ background:#22262c; border-color:#ffffff1f; box-shadow:none; }
.mw-ai-conv-form:focus-within{ border-color:#182433; box-shadow:0 0 0 3px #18243310; }
html.dark .mw-ai-conv-form:focus-within{ border-color:#8a94a3; box-shadow:0 0 0 3px #ffffff14; }
.mw-ai-conv-input{
    flex:1 1 auto; resize:none; border:none; background:transparent;
    padding:8px 2px; font-size:14px; line-height:1.45; max-height:140px; min-height:26px;
    color:#182433; font-family:inherit; outline:none;
    overflow-y:auto; scrollbar-width:thin; scrollbar-color:#18243330 transparent;
}
html.dark .mw-ai-conv-input{ color:#e8eaed; }
.mw-ai-conv-input:focus{ outline:none; box-shadow:none; }
.mw-ai-conv-input::placeholder{ color:#9aa3af; }
/* Thin scrollbar with NO up/down arrow buttons (those made the input look
   unfinished on webkit when the placeholder/text overflowed). */
.mw-ai-conv-input::-webkit-scrollbar,
.mw-ai-conv-thread::-webkit-scrollbar{ width:8px; height:8px; }
.mw-ai-conv-input::-webkit-scrollbar-button,
.mw-ai-conv-thread::-webkit-scrollbar-button{ display:none; width:0; height:0; }
.mw-ai-conv-input::-webkit-scrollbar-track,
.mw-ai-conv-thread::-webkit-scrollbar-track{ background:transparent; }
.mw-ai-conv-input::-webkit-scrollbar-thumb,
.mw-ai-conv-thread::-webkit-scrollbar-thumb{ background:#18243326; border-radius:8px; }
html.dark .mw-ai-conv-input::-webkit-scrollbar-thumb,
html.dark .mw-ai-conv-thread::-webkit-scrollbar-thumb{ background:#ffffff2a; }

/* Floating "scroll to latest" arrow — appears when the thread is scrolled up. */
.mw-ai-conv-scrolldown{
    position:absolute; right:16px; bottom:84px; z-index:6;
    width:34px; height:34px; border-radius:50%; border:1px solid #18243320;
    background:#fff; color:#182433; cursor:pointer;
    display:flex; align-items:center; justify-content:center;
    box-shadow:0 2px 10px #18243330;
    opacity:0; transform:translateY(6px) scale(.9); pointer-events:none;
    transition:opacity .18s ease, transform .18s ease;
}
.mw-ai-conv-scrolldown.is-visible{ opacity:1; transform:none; pointer-events:auto; }
.mw-ai-conv-scrolldown:hover{ background:#f4f6f8; }
html.dark .mw-ai-conv-scrolldown{ background:#2a323c; color:#e8eaed; border-color:#ffffff24; box-shadow:0 2px 12px #00000050; }
html.dark .mw-ai-conv-scrolldown:hover{ background:#333c47; }
@media (prefers-reduced-motion: reduce){ .mw-ai-conv-scrolldown{ transition:none; } }
.mw-ai-conv-send{
    width:34px; height:34px; min-width:34px; border-radius:50%; border:none; cursor:pointer;
    background:#182433; color:#fff; display:inline-flex; align-items:center; justify-content:center;
    transition: background-color .15s ease, transform .1s ease, opacity .15s ease;
}
.mw-ai-conv-send:hover{ background:#26364a; }
.mw-ai-conv-send:active{ transform:scale(.94); }
.mw-ai-conv-send:disabled{ opacity:.4; pointer-events:none; }
.mw-ai-conv-send svg{ width:17px; height:17px; }
html.dark .mw-ai-conv-send{ background:#e8eaed; color:#182433; }
html.dark .mw-ai-conv-send:hover{ background:#fff; }

.mw-ai-conv-history{
    position:absolute; inset:0; background:inherit; z-index:5; display:none;
    flex-direction:column; padding:2px; background:#fff;
}
html.dark .mw-ai-conv-history{ background:#1b1e22; }
.mw-ai-conv-history.open{ display:flex; }
.mw-ai-conv-history-item{
    padding:11px 12px; border-radius:10px; cursor:pointer; display:flex; flex-direction:column; gap:2px;
    transition: background-color .15s ease, border-color .15s ease, box-shadow .15s ease, color .15s ease;
}
.mw-ai-conv-history-item:hover{ background:#1824330d; }
html.dark .mw-ai-conv-history-item:hover{ background:#ffffff12; }
.mw-ai-conv-history-item.active{ background:#0a63c814; box-shadow:inset 3px 0 0 #0a63c8; }
.mw-ai-conv-history-item .t{ font-weight:500; display:flex; align-items:center; gap:6px; }
.mw-ai-conv-history-item .t .badge{ font-style:normal; font-size:10px; font-weight:600; text-transform:uppercase; letter-spacing:.04em; color:#0a63c8; background:#0a63c81f; border-radius:5px; padding:1px 6px; }
.mw-ai-conv-history-item .s{ font-size:12px; color:#8a94a3; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.mw-ai-conv-history-list{ overflow-y:auto; flex:1; }

.mw-ai-conv-attachments{ display:flex; flex-wrap:wrap; gap:8px; padding:6px 4px 0; }
.mw-ai-conv-attachments:empty{ display:none; }
.mw-ai-conv-thumb{ position:relative; width:60px; height:60px; border-radius:8px; overflow:hidden; border:1px solid #18243326; }
.mw-ai-conv-thumb img{ width:100%; height:100%; object-fit:cover; }
.mw-ai-conv-thumb button{
    position:absolute; top:-6px; right:-6px; width:20px; height:20px; border-radius:50%;
    border:none; background:#182433; color:#fff; cursor:pointer; font-size:12px; line-height:1;
    display:flex; align-items:center; justify-content:center;
}
.mw-ai-conv-attach-btn{
    width:34px; height:34px; min-width:34px; border:none; background:transparent; cursor:pointer;
    color:#9aa3af; display:inline-flex; align-items:center; justify-content:center; border-radius:9px;
    transition: background-color .15s ease, color .15s ease;
}
.mw-ai-conv-attach-btn:hover{ background:#18243310; color:inherit; }
.mw-ai-conv-attach-btn svg{ width:19px; height:19px; }

/* ── Swarm picker (composer) — pick Single vs Swarm and which agents run ── */
.mw-ai-conv-swarm-picker{ position:relative; flex:0 0 auto; align-self:center; }
.mw-ai-conv-swarm-toggle{
    display:inline-flex; align-items:center; gap:5px; height:32px; padding:0 9px;
    border:1px solid #1824331f; border-radius:9px; background:transparent; color:#4b5563;
    font:inherit; font-size:12px; font-weight:600; cursor:pointer; white-space:nowrap;
    transition:background-color .15s ease, color .15s ease, border-color .15s ease;
}
.mw-ai-conv-swarm-toggle:hover{ background:#18243310; }
.mw-ai-conv-swarm-toggle .bolt{ width:14px; height:14px; }
.mw-ai-conv-swarm-toggle .caret{ width:11px; height:11px; opacity:.6; transition:transform .18s ease; }
.mw-ai-conv-swarm-picker[data-open="1"] .mw-ai-conv-swarm-toggle .caret{ transform:rotate(180deg); }
.mw-ai-conv-swarm-picker.is-swarm .mw-ai-conv-swarm-toggle{ background:#0d6efd; color:#fff; border-color:#0d6efd; }
.mw-ai-conv-swarm-picker.is-swarm .mw-ai-conv-swarm-toggle .caret{ opacity:.9; }
html.dark .mw-ai-conv-swarm-toggle{ border-color:#ffffff24; color:#cbd5e1; }
html.dark .mw-ai-conv-swarm-toggle:hover{ background:#ffffff14; }
.mw-ai-conv-swarm-menu{
    position:absolute; left:0; bottom:calc(100% + 8px); min-width:236px; max-width:300px; z-index:30; padding:6px;
    background:#fff; color:#182433; border:1px solid #18243316; border-radius:12px;
    box-shadow:0 14px 36px rgba(24,36,51,.2); display:none;
}
.mw-ai-conv-swarm-picker[data-open="1"] .mw-ai-conv-swarm-menu{ display:block; }
html.dark .mw-ai-conv-swarm-menu{ background:#23272f; color:#e8eaed; border-color:#ffffff1a; }
.mw-ai-conv-swarm-sec{ font-size:10px; font-weight:700; text-transform:uppercase; letter-spacing:.05em; color:#9aa3af; padding:9px 10px 4px; }
.mw-ai-conv-swarm-row{
    display:flex; align-items:center; gap:10px; width:100%; min-height:40px; padding:7px 10px;
    border:none; border-radius:8px; background:transparent; color:inherit; font:inherit; font-size:13px;
    text-align:left; cursor:pointer; transition:background-color .12s ease;
}
.mw-ai-conv-swarm-row:hover{ background:#18243310; }
html.dark .mw-ai-conv-swarm-row:hover{ background:#ffffff12; }
.mw-ai-conv-swarm-row .lbl{ flex:1 1 auto; min-width:0; font-weight:600; }
.mw-ai-conv-swarm-row .lbl small{ display:block; font-size:11px; font-weight:400; color:#8a94a3; margin-top:1px; }
.mw-ai-conv-swarm-row .tick{ flex:0 0 auto; width:16px; text-align:center; color:#0d6efd; opacity:0; font-weight:700; }
.mw-ai-conv-swarm-row[aria-checked="true"] .tick{ opacity:1; }
.mw-ai-conv-swarm-row .box{
    flex:0 0 auto; width:18px; height:18px; border:1.5px solid #c3c9d2; border-radius:5px;
    display:inline-flex; align-items:center; justify-content:center; color:#fff; font-size:11px; line-height:1;
}
.mw-ai-conv-swarm-row[aria-checked="true"] .box{ background:#0d6efd; border-color:#0d6efd; }
.mw-ai-conv-swarm-row .box span{ opacity:0; }
.mw-ai-conv-swarm-row[aria-checked="true"] .box span{ opacity:1; }
html.dark .mw-ai-conv-swarm-row .box{ border-color:#6b7280; }
.mw-ai-conv-swarm-divider{ height:1px; background:#18243312; margin:5px 4px; }
html.dark .mw-ai-conv-swarm-divider{ background:#ffffff16; }
.mw-ai-conv-swarm-agents.is-hidden{ display:none; }
.mw-ai-conv-msg-images{ display:flex; flex-wrap:wrap; gap:6px; }
.mw-ai-conv-msg-images img{ max-width:180px; max-height:140px; border-radius:10px; border:1px solid #18243322; }

/* Rendered markdown inside assistant bubbles */
.mw-ai-md > *:first-child{ margin-top:0; }
.mw-ai-md > *:last-child{ margin-bottom:0; }
.mw-ai-md p{ margin:0 0 8px; }
.mw-ai-md h1,.mw-ai-md h2,.mw-ai-md h3,.mw-ai-md h4{ margin:10px 0 6px; line-height:1.25; font-weight:700; }
.mw-ai-md h1{ font-size:1.25em; } .mw-ai-md h2{ font-size:1.15em; } .mw-ai-md h3{ font-size:1.05em; } .mw-ai-md h4{ font-size:1em; }
.mw-ai-md ul,.mw-ai-md ol{ margin:4px 0 8px; padding-left:20px; }
.mw-ai-md li{ margin:2px 0; }
.mw-ai-md a{ color:#0a63c8; text-decoration:underline; }
html.dark .mw-ai-md a{ color:#6aa9ff; }
.mw-ai-md code{ background:#18243312; border-radius:4px; padding:1px 5px; font-size:.9em; font-family:ui-monospace,SFMono-Regular,Menlo,monospace; }
html.dark .mw-ai-md code{ background:#ffffff1f; }
.mw-ai-md pre{ background:#0d1526; color:#e5e7eb; border-radius:9px; padding:10px 12px; overflow:auto; margin:6px 0 8px; }
.mw-ai-md pre code{ background:none; padding:0; color:inherit; font-size:.88em; }
.mw-ai-md-table{ border-collapse:collapse; width:100%; margin:6px 0 8px; font-size:.92em; display:block; overflow-x:auto; }
.mw-ai-md-table th,.mw-ai-md-table td{ border:1px solid #18243326; padding:5px 9px; text-align:left; }
.mw-ai-md-table th{ background:#18243310; font-weight:600; }
html.dark .mw-ai-md-table th,html.dark .mw-ai-md-table td{ border-color:#ffffff26; }
html.dark .mw-ai-md-table th{ background:#ffffff14; }
.mw-ai-md strong{ font-weight:700; }

/* task-2026-09-06-darkaudit — the edit/plus icon SVGs ship with NO fill
   attribute (default #000) and icon() is called without {fill:'currentColor'},
   so the header pencil, the empty-state pencil and the "+" (new chat) rendered
   black — invisible on the dark #1F2937 panel. Force the panel's monochrome
   icons to inherit currentColor (which .mw-ai-conv already flips: #182433 light
   / #e8eaed dark). currentColor icons (send/image) are unaffected. */
.mw-ai-conv-title svg, .mw-ai-conv-iconbtn svg, .mw-ai-conv-empty svg,
.mw-ai-conv-attach-btn svg, .mw-ai-conv-send svg, .mw-ai-conv-edit svg{ fill: currentColor; }

/* task-2026-09-06-darkaudit — the error tool-chip had no dark override (only the
   success chip did), so dark red on the dark panel was ~2:1. */
html.dark .mw-ai-conv-edit.err{ background:#e6394622; color:#ff8a93; border-color:#e6394655; }

/* "AI not configured" warning + CTA shown when no provider is set up. */
.mw-ai-conv-setup{
    align-self:stretch; display:flex; flex-direction:column; gap:10px;
    padding:14px 16px; border-radius:10px;
    background:#fff8e6; border:1px solid #f0d58a; color:#7a5800;
}
.mw-ai-conv-setup-text{ font-size:13px; line-height:1.45; }
.mw-ai-conv-setup-cta{
    align-self:flex-start; cursor:pointer; font-family:inherit; font-size:13px; font-weight:600;
    padding:8px 16px; border-radius:8px; border:1px solid transparent;
    background:#0d6efd; color:#ffffff;
}
.mw-ai-conv-setup-cta:hover{ background:#0b5ed7; }
html.dark .mw-ai-conv-setup{ background:#3a2f0a; border-color:#6b5612; color:#f3e3b0; }
html.dark .mw-ai-conv-setup-cta{ background:#3b82f6; color:#ffffff; }
html.dark .mw-ai-conv-setup-cta:hover{ background:#2f6fe0; }
`;

export class MwAiConversation extends MicroweberBaseClass {
    constructor(options = {}) {
        super();
        this.settings = Object.assign({ contentId: 0 }, options);
        this.chatId = null;
        this.pending = false;
        this.queue = [];        // messages typed while a turn is streaming, sent in order after it
        this.root = null;
        this.build();
    }

    icon(name) {
        try { return mw.top().app.iconService.icon(name); } catch (e) { return ""; }
    }

    build() {
        const el = document.createElement("div");
        el.className = "mw-ai-conv";
        el.innerHTML = `
            <div class="mw-ai-conv-head">
                <div class="mw-ai-conv-title">${this.icon("magic") || this.icon("edit") || ""}<span>${mw.lang("AI Assistant")}</span></div>
                <div class="mw-ai-conv-head-actions">
                    <button type="button" class="mw-ai-conv-iconbtn mw-ai-conv-history-btn" title="${mw.lang("History")}" aria-label="${mw.lang("History")}">${this.icon("history") || this.icon("list") || "☰"}</button>
                    <button type="button" class="mw-ai-conv-iconbtn mw-ai-conv-new-btn" title="${mw.lang("New chat")}" aria-label="${mw.lang("New chat")}">${this.icon("plus") || "+"}</button>
                </div>
            </div>
            <div class="mw-ai-conv-thread" role="log" aria-live="polite"></div>
            <button type="button" class="mw-ai-conv-scrolldown" title="${mw.lang("Scroll to latest")}" aria-label="${mw.lang("Scroll to latest")}" tabindex="-1"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></button>
            <div class="mw-ai-conv-attachments" aria-label="${mw.lang("Attached reference images")}"></div>
            <form class="mw-ai-conv-form">
                <div class="mw-ai-conv-swarm-picker" data-open="0">
                    <button type="button" class="mw-ai-conv-swarm-toggle" aria-haspopup="true" aria-expanded="false" title="${mw.lang("Choose Single or Swarm, and which agents run")}">
                        <svg class="bolt" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M13 2 4.5 13.5H11l-1 8.5 8.5-11.5H12z"/></svg>
                        <span class="mode-label">${mw.lang("Single")}</span>
                        <svg class="caret" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
                    </button>
                    <div class="mw-ai-conv-swarm-menu" role="menu">
                        <button type="button" class="mw-ai-conv-swarm-row" data-mode="single" role="menuitemradio" aria-checked="true">
                            <span class="lbl">${mw.lang("Fast")}<small>${mw.lang("One agent edits the open page")}</small></span>
                            <span class="tick">✓</span>
                        </button>
                        <button type="button" class="mw-ai-conv-swarm-row" data-mode="swarm" role="menuitemradio" aria-checked="false">
                            <span class="lbl">${mw.lang("Swarm")}<small>${mw.lang("Many agents build the whole site in parallel")}</small></span>
                            <span class="tick">✓</span>
                        </button>
                        <div class="mw-ai-conv-swarm-agents is-hidden">
                            <div class="mw-ai-conv-swarm-divider"></div>
                            <div class="mw-ai-conv-swarm-sec">${mw.lang("QA agents")}</div>
                            <button type="button" class="mw-ai-conv-swarm-row" data-agent="layout" role="menuitemcheckbox" aria-checked="true">
                                <span class="box"><span>✓</span></span>
                                <span class="lbl">${mw.lang("Layout QA")}<small>${mw.lang("Grids & structure")}</small></span>
                            </button>
                            <button type="button" class="mw-ai-conv-swarm-row" data-agent="contrast" role="menuitemcheckbox" aria-checked="true">
                                <span class="box"><span>✓</span></span>
                                <span class="lbl">${mw.lang("Contrast QA")}<small>${mw.lang("Readable colours")}</small></span>
                            </button>
                            <button type="button" class="mw-ai-conv-swarm-row" data-agent="spacing" role="menuitemcheckbox" aria-checked="true">
                                <span class="box"><span>✓</span></span>
                                <span class="lbl">${mw.lang("Spacing QA")}<small>${mw.lang("Consistent rhythm")}</small></span>
                            </button>
                        </div>
                    </div>
                </div>
                <button type="button" class="mw-ai-conv-attach-btn" title="${mw.lang("Attach a reference image")}" aria-label="${mw.lang("Attach a reference image")}">${this.icon("image") || this.icon("image-change") || "🖼"}</button>
                <textarea class="mw-ai-conv-input" rows="1" placeholder="${mw.lang("Ask AI, or paste a design…")}" aria-label="${mw.lang("Message AI assistant")}"></textarea>
                <button type="submit" class="mw-ai-conv-send" disabled aria-label="${mw.lang("Send")}">${this.icon("send") || "→"}</button>
            </form>
            <input type="file" class="mw-ai-conv-file" accept="image/*" multiple style="display:none">
            <div class="mw-ai-conv-history">
                <div class="mw-ai-conv-head">
                    <div class="mw-ai-conv-title">${mw.lang("Chat sessions")}</div>
                    <div class="mw-ai-conv-head-actions">
                        <button type="button" class="mw-ai-conv-iconbtn mw-ai-conv-history-new" title="${mw.lang("New chat")}" aria-label="${mw.lang("New chat")}">${this.icon("plus") || "+"}</button>
                        <button type="button" class="mw-ai-conv-iconbtn mw-ai-conv-history-close" aria-label="${mw.lang("Close")}">${this.icon("close") || "✕"}</button>
                    </div>
                </div>
                <div class="mw-ai-conv-history-list"></div>
            </div>
            <style>${CONV_CSS}</style>
        `;
        el.style.position = "relative";

        this.root = el;
        this.thread = el.querySelector(".mw-ai-conv-thread");
        this.form = el.querySelector(".mw-ai-conv-form");
        this.input = el.querySelector(".mw-ai-conv-input");
        this.sendBtn = el.querySelector(".mw-ai-conv-send");
        this.historyPanel = el.querySelector(".mw-ai-conv-history");
        this.historyList = el.querySelector(".mw-ai-conv-history-list");
        this.attachments = el.querySelector(".mw-ai-conv-attachments");
        this.attachBtn = el.querySelector(".mw-ai-conv-attach-btn");
        this.fileInput = el.querySelector(".mw-ai-conv-file");
        // Swarm picker (composer): mode (single/swarm) + which QA agents run.
        this.swarmPicker = el.querySelector(".mw-ai-conv-swarm-picker");
        this.swarmToggle = el.querySelector(".mw-ai-conv-swarm-toggle");
        this.swarmMenu = el.querySelector(".mw-ai-conv-swarm-menu");
        this.swarmModeLabel = el.querySelector(".mw-ai-conv-swarm-toggle .mode-label");
        this.swarmAgentsBox = el.querySelector(".mw-ai-conv-swarm-agents");
        this._swarmMode = false;
        // Which swarm QA agents are enabled (user-togglable). The page-build and
        // navigation lanes always run; these three are the optional reviewers.
        this._swarmConfig = { qa: { layout: true, contrast: true, spacing: true } };
        this.pendingImages = [];

        // Floating "scroll to latest" arrow: shown when the user scrolls up.
        this.scrollDownBtn = el.querySelector(".mw-ai-conv-scrolldown");
        this.userScrolledUp = false;
        if (this.thread) {
            this.thread.addEventListener("scroll", () => this.onThreadScroll(), { passive: true });
        }
        if (this.scrollDownBtn) {
            this.scrollDownBtn.addEventListener("click", () => this.scrollToLatest());
        }

        this.wire();
        this.renderEmpty();
        return el;
    }

    wire() {
        const autosize = () => {
            this.input.style.height = "auto";
            this.input.style.height = Math.min(this.input.scrollHeight, 140) + "px";
        };
        this.input.addEventListener("input", () => {
            // Enabled whenever there's something to send — even mid-turn, where
            // pressing send QUEUES the message rather than being blocked.
            this.sendBtn.disabled = (!this.input.value.trim() && !this.pendingImages.length);
            autosize();
        });
        this.input.addEventListener("keydown", (e) => {
            if (e.key === "Enter" && !e.shiftKey) {
                e.preventDefault();
                this.form.requestSubmit();
            }
        });
        this.form.addEventListener("submit", (e) => {
            e.preventDefault();
            const v = this.input.value.trim();
            if (v || this.pendingImages.length) {
                if (this.pending) { this.queueMessage(v); } else { this.send(v); }
            }
        });

        this._wireSwarmPicker();
        this.root.querySelector(".mw-ai-conv-new-btn").addEventListener("click", () => this.newChat());
        this.root.querySelector(".mw-ai-conv-history-btn").addEventListener("click", () => this.openHistory());
        this.root.querySelector(".mw-ai-conv-history-close").addEventListener("click", () => this.closeHistory());
        this.root.querySelector(".mw-ai-conv-history-new").addEventListener("click", () => this.newChat());

        // Paste a design screenshot straight into the box to recreate it.
        this.input.addEventListener("paste", (e) => this.handlePaste(e));
        this.attachBtn.addEventListener("click", () => this.fileInput.click());
        this.fileInput.addEventListener("change", () => {
            Array.from(this.fileInput.files || []).forEach((f) => this.addPendingImage(f));
            this.fileInput.value = "";
        });

        // Save before leaving the page: if the AI made edits this session that are
        // not yet persisted, flush a save when the page is about to unload (the
        // model doesn't always call save_page, and edits would otherwise be lost).
        this._beforeUnload = () => {
            if (this._dirty) {
                try { MwAi().saveCanvas(); } catch (e) {}
                this._dirty = false;
            }
        };
        window.addEventListener("beforeunload", this._beforeUnload);

        // Restore the last-used chat so closing/reopening the panel keeps the
        // conversation + its history instead of dropping to an empty new chat.
        // Skipped for a handoff build (settings.freshChat): the async restore
        // would otherwise resolve AFTER autoRun has started the build and
        // overwrite the thread with the previous session's history.
        if (!this.settings.freshChat) {
            this.restoreSession();
        }
    }

    handlePaste(e) {
        const items = (e.clipboardData && e.clipboardData.items) || [];
        let handled = false;
        for (let i = 0; i < items.length; i++) {
            const it = items[i];
            if (it.type && it.type.indexOf("image") === 0) {
                const blob = it.getAsFile();
                if (blob) { this.addPendingImage(blob); handled = true; }
            }
        }
        if (handled) { e.preventDefault(); }
    }

    addPendingImage(blob) {
        if (!blob || this.pendingImages.length >= 4) { return; }
        const reader = new FileReader();
        reader.onload = () => {
            this.pendingImages.push(String(reader.result));
            this.renderAttachments();
            this.sendBtn.disabled = this.pending;
        };
        reader.readAsDataURL(blob);
    }

    renderAttachments() {
        this.attachments.innerHTML = "";
        this.pendingImages.forEach((src, i) => {
            const thumb = document.createElement("div");
            thumb.className = "mw-ai-conv-thumb";
            const img = document.createElement("img");
            img.src = src;
            const rm = document.createElement("button");
            rm.type = "button";
            rm.textContent = "×";
            rm.setAttribute("aria-label", mw.lang("Remove image"));
            rm.addEventListener("click", () => {
                this.pendingImages.splice(i, 1);
                this.renderAttachments();
            });
            thumb.appendChild(img);
            thumb.appendChild(rm);
            this.attachments.appendChild(thumb);
        });
    }

    renderEmpty() {
        const suggestions = [
            mw.lang("Make the headings blue"),
            mw.lang("Use a modern rounded button style"),
            mw.lang("Rewrite the main title"),
        ];
        this.thread.innerHTML = `
            <div class="mw-ai-conv-empty">
                ${this.icon("magic") || this.icon("edit") || ""}
                <div>${mw.lang("Tell the AI how to change your site. Edits apply live — press Save to keep them.")}</div>
                <div class="mw-ai-conv-suggest">
                    ${suggestions.map((s) => `<button type="button">${s}</button>`).join("")}
                </div>
            </div>
        `;
        this.thread.querySelectorAll(".mw-ai-conv-suggest button").forEach((b) => {
            b.addEventListener("click", () => {
                this.input.value = b.textContent;
                this.sendBtn.disabled = false;
                this.input.focus();
            });
        });
    }

    newChat() {
        this.chatId = null;
        this._forgetChat();     // don't snap back to the old thread on the next open
        this.closeHistory();
        this.renderEmpty();
        this.input.value = "";
        this.sendBtn.disabled = true;
        this.input.focus();
    }

    scrollDown(force) {
        if (!this.thread) return;
        // Respect the user's scroll position: auto-stick to the bottom only when
        // they have NOT scrolled up to read. If they did, leave them there and let
        // the floating "scroll to latest" arrow bring them back on demand.
        if (force || !this.userScrolledUp) {
            this.thread.scrollTop = this.thread.scrollHeight;
        }
        this.updateScrollDownBtn();
    }

    // True when the thread is scrolled to (near) its bottom.
    nearBottom() {
        const t = this.thread;
        if (!t) return true;
        return (t.scrollHeight - t.scrollTop - t.clientHeight) < 48;
    }

    // Fired on user scroll: remember whether they scrolled up (so new messages
    // don't yank them down) and toggle the arrow.
    onThreadScroll() {
        this.userScrolledUp = this.thread ? !this.nearBottom() : false;
        this.updateScrollDownBtn();
    }

    // Show the floating arrow only when scrolled up with more content below.
    updateScrollDownBtn() {
        if (!this.scrollDownBtn || !this.thread) return;
        const overflowing = this.thread.scrollHeight > this.thread.clientHeight + 48;
        this.scrollDownBtn.classList.toggle("is-visible", overflowing && !this.nearBottom());
    }

    // Smooth-scroll to the latest message (the arrow button click).
    scrollToLatest() {
        if (!this.thread) return;
        this.userScrolledUp = false;
        try {
            this.thread.scrollTo({ top: this.thread.scrollHeight, behavior: "smooth" });
        } catch (e) {
            this.thread.scrollTop = this.thread.scrollHeight;
        }
        this.updateScrollDownBtn();
    }

    // Rasterise the live canvas so the AI can SEE the current design. The
    // backend runs this through a vision model and feeds the description to the
    // editing model. Best-effort: bounded height, downscaled, JPEG — and never
    // blocks the turn (returns null on any failure/timeout).
    async captureScreenshot() {
        try {
            const doc = mw.top().app.canvas.getDocument();
            if (!doc || !doc.body) { return null; }
            const maxH = 2200;
            const height = Math.min(doc.body.scrollHeight || maxH, maxH);
            const shot = html2canvas(doc.body, {
                backgroundColor: "#ffffff",
                scale: 0.4,
                useCORS: true,
                allowTaint: true,
                logging: false,
                width: doc.documentElement.clientWidth || 1280,
                height: height,
                windowHeight: height,
            });
            const timeout = new Promise((resolve) => setTimeout(() => resolve(null), 6000));
            const canvas = await Promise.race([shot, timeout]);
            if (!canvas || !canvas.toDataURL) { return null; }
            return canvas.toDataURL("image/jpeg", 0.6);
        } catch (e) {
            return null;
        }
    }

    // True for the AI's own INTERNAL instruction prompts (not user-typed): the
    // self-review critique and the recreation-loop compare prompt. These are sent
    // via agentChatStream() and persisted, so on history reload they'd otherwise
    // render as giant user bubbles. Matched by their fixed opening sentences.
    _isInternalPrompt(text) {
        if (typeof text !== "string") { return false; }
        const t = text.replace(/^\s+/, "");
        return /^CRITIQUE your last change\b/.test(t)
            || /^You are recreating the target design\b/.test(t)
            || /^You are a (?:design|senior) [A-Za-z ]*reviewer\b/.test(t);
    }

    addMessage(role, text, images) {
        // Clear the empty state on first real message.
        const empty = this.thread.querySelector(".mw-ai-conv-empty");
        if (empty) { empty.remove(); }

        const msg = document.createElement("div");
        msg.className = "mw-ai-conv-msg " + role;

        // task-2026-11-29 — internal instruction / system prompts (e.g. the
        // self-review QA checklist) were rendered as a full-height message
        // bubble and clogged the thread. Convention: any message whose text is
        // wrapped in <system>…</system> or <system-reminder>…</system-reminder>
        // is an INSTRUCTION, not conversation — collapse it to a one-line
        // "System prompt ▸" pill the user can expand on demand. Matches the
        // tool-call "N steps" collapse so the thread stays scannable.
        const sysMatch = (typeof text === "string")
            ? text.match(/^\s*<system(?:-reminder)?>([\s\S]*?)<\/system(?:-reminder)?>\s*$/i)
            : null;
        // task-2026-12-24 — the AI also sends INTERNAL instruction prompts that
        // aren't wrapped in <system> tags: the self-review QA critique and the
        // recreation-loop compare prompt. The user never typed these; when the chat
        // history reloads they were rendered as full user bubbles and clogged the
        // thread (e.g. the "CRITIQUE your last change…" wall of text). Detect them
        // and collapse to the same one-line "⚙ Automatic review ▸" pill.
        let collapsedBody = null;
        let collapsedLabel = null;
        if (sysMatch) {
            collapsedBody = sysMatch[1].trim();
            collapsedLabel = mw.lang("System prompt");
        } else if (role === "user" && this._isInternalPrompt(text)) {
            collapsedBody = text.trim();
            collapsedLabel = mw.lang("Automatic review");
        }
        if (collapsedBody !== null) {
            msg.classList.add("mw-ai-conv-msg-system");
            const details = document.createElement("details");
            details.className = "mw-ai-conv-system";
            const summary = document.createElement("summary");
            summary.className = "mw-ai-conv-system-summary";
            summary.textContent = collapsedLabel;
            const body = document.createElement("div");
            body.className = "mw-ai-conv-system-body mw-ai-md";
            body.innerHTML = this.renderMarkdown(collapsedBody);
            details.appendChild(summary);
            details.appendChild(body);
            msg.appendChild(details);
            this.thread.appendChild(msg);
            this.scrollDown();
            return { msg, bubble: body };
        }

        if (images && images.length) {
            const wrap = document.createElement("div");
            wrap.className = "mw-ai-conv-msg-images";
            images.forEach((src) => {
                const im = document.createElement("img");
                im.src = src;
                wrap.appendChild(im);
            });
            msg.appendChild(wrap);
        }
        const bubble = document.createElement("div");
        bubble.className = "mw-ai-conv-msg-bubble";
        // Render the assistant's markdown (bold, lists, tables, code…); keep the
        // user's own message as plain text.
        if (role === "assistant" && text) {
            bubble.classList.add("mw-ai-md");
            bubble.innerHTML = this.renderMarkdown(text);
        } else {
            bubble.textContent = text || "";
        }
        if (text || !images || !images.length) { msg.appendChild(bubble); }
        this.thread.appendChild(msg);
        this.scrollDown();
        return { msg, bubble };
    }

    // Compact, safe Markdown -> HTML renderer for assistant replies. Escapes all
    // HTML first, then handles fenced code, GFM tables, headings, bold/italic,
    // inline code, links, ordered/unordered lists and paragraphs. No external
    // dependency; output is built from escaped text so it is XSS-safe.
    renderMarkdown(src) {
        const esc = (s) => String(s).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;");
        let s = String(src == null ? "" : src);
        // Strip Kimi's stray <think> tags.
        s = s.replace(/<\/?think>/gi, "").replace(/\r\n/g, "\n");

        // Strip the model's NATIVE in-band tool-call tokens (GLM/Kimi/DeepSeek
        // harmony style): `<|tool_calls_section_begin|> … <|tool_calls_section_end|>`,
        // and per-call `toolName:idx<|tool_call_argument_begin|>{json}<|tool_call_end|>`.
        // These are the raw form of tool calls the agent ALSO emits as structured SSE
        // `tool` frames (which render as collapsed chips). When a model leaks them into
        // its text channel they must never show as prose — they'd dump a wall of JSON
        // args (the "bleeding out of the box" symptom). Remove whole blocks (handling a
        // stream cut mid-block via the `$` fallback), the tool-name:idx prefix that
        // precedes an argument token, then any leftover `<|…|>` sentinel.
        s = s.replace(/<\|tool_calls_section_begin\|>[\s\S]*?(?:<\|tool_calls_section_end\|>|$)/g, "");
        s = s.replace(/[^\s<`]*<\|tool_call_(?:begin|argument_begin)\|>[\s\S]*?(?:<\|tool_call_end\|>|$)/g, "");
        s = s.replace(/<\|[a-z0-9_]+\|>/gi, "");
        s = s.replace(/[ \t]+\n/g, "\n").replace(/\n{3,}/g, "\n\n").trim();

        // Pull out fenced code blocks first so their contents aren't parsed.
        const codeBlocks = [];
        s = s.replace(/```[a-z]*\n?([\s\S]*?)```/gi, (_m, code) => {
            codeBlocks.push(code.replace(/\n$/, ""));
            return " CB" + (codeBlocks.length - 1) + " ";
        });

        s = esc(s);

        // GFM tables: a header row, a |---|---| separator, then body rows.
        s = s.replace(/(?:^\|.*\|[ \t]*\n)(?:^\|[ \t:|-]+\|[ \t]*\n)(?:^\|.*\|[ \t]*\n?)*/gm, (block) => {
            const rows = block.trim().split("\n").map((r) => r.trim());
            const cells = (r) => r.replace(/^\||\|$/g, "").split("|").map((c) => c.trim());
            const head = cells(rows[0]);
            const body = rows.slice(2).map(cells);
            let h = "<table class='mw-ai-md-table'><thead><tr>" + head.map((c) => "<th>" + c + "</th>").join("") + "</tr></thead><tbody>";
            body.forEach((r) => { h += "<tr>" + r.map((c) => "<td>" + c + "</td>").join("") + "</tr>"; });
            return h + "</tbody></table>\n";
        });

        // Headings.
        s = s.replace(/^###### (.*)$/gm, "<h6>$1</h6>")
             .replace(/^##### (.*)$/gm, "<h5>$1</h5>")
             .replace(/^#### (.*)$/gm, "<h4>$1</h4>")
             .replace(/^### (.*)$/gm, "<h3>$1</h3>")
             .replace(/^## (.*)$/gm, "<h2>$1</h2>")
             .replace(/^# (.*)$/gm, "<h1>$1</h1>");

        // Inline: bold, italic, inline code, links.
        s = s.replace(/`([^`]+)`/g, "<code>$1</code>");
        s = s.replace(/\*\*([^*]+)\*\*/g, "<strong>$1</strong>");
        s = s.replace(/__([^_]+)__/g, "<strong>$1</strong>");
        s = s.replace(/(^|[^*])\*([^*\n]+)\*/g, "$1<em>$2</em>");
        s = s.replace(/\[([^\]]+)\]\((https?:\/\/[^)\s]+)\)/g, "<a href=\"$2\" target=\"_blank\" rel=\"noopener\">$1</a>");

        // Lists: group runs of - / * / 1. lines.
        s = s.replace(/(?:^[ \t]*(?:[-*]|\d+\.)[ \t]+.*(?:\n|$))+/gm, (block) => {
            const ordered = /^[ \t]*\d+\./.test(block);
            const items = block.trim().split("\n").map((l) => l.replace(/^[ \t]*(?:[-*]|\d+\.)[ \t]+/, "").trim());
            return "<" + (ordered ? "ol" : "ul") + ">" + items.map((i) => "<li>" + i + "</li>").join("") + "</" + (ordered ? "ol" : "ul") + ">\n";
        });

        // Paragraphs / line breaks for the remaining plain lines.
        s = s.split(/\n{2,}/).map((chunk) => {
            const t = chunk.trim();
            if (!t) { return ""; }
            if (/^<(h\d|ul|ol|table|pre|blockquote)/.test(t)) { return t; }
            return "<p>" + t.replace(/\n/g, "<br>") + "</p>";
        }).join("");

        // Restore code blocks.
        s = s.replace(/ CB(\d+) /g, (_m, i) => "<pre><code>" + esc(codeBlocks[i]) + "</code></pre>");
        return s;
    }

    addTyping(label) {
        const t = document.createElement("div");
        t.className = "mw-ai-conv-msg assistant mw-ai-conv-typing-wrap";
        // An optional label turns the bare three-dot spinner into a captioned
        // status ("Checking your page…") so a slow post-summary pass reads as a
        // deliberate final check, not a turn that finished and then hung.
        const cap = label
            ? `<span class="mw-ai-conv-typing-label">${mw.lang(label)}</span>`
            : "";
        t.innerHTML = `<div class="mw-ai-conv-typing">${cap}<span></span><span></span><span></span></div>`;
        this.thread.appendChild(t);
        this.scrollDown();
        return t;
    }

    editLabel(edit) {
        const t = edit && edit.tool;
        const a = (edit && edit.args) || {};
        if (t === "reference") { return mw.lang("Read the reference design"); }
        if (t === "vision") { return mw.lang("Looked at the page"); }
        if (t === "verify") { return mw.lang("Checking the result for bugs"); }
        if (t === "add_section") { return mw.lang("Added a section"); }
        if (t === "insert_module") { return mw.lang("Inserted module") + (a.type ? " · " + a.type : ""); }
        if (t === "set_module_option") { return mw.lang("Configured module") + (a.key ? " · " + a.key : ""); }
        if (t === "set_custom_field") { return mw.lang("Set custom field") + (a.field ? " · " + a.field : ""); }
        if (t === "create_content") { return mw.lang("Created page") + (a.title ? " · " + a.title : ""); }
        if (t === "create_post") { return mw.lang("Created post") + (a.title ? " · " + a.title : ""); }
        if (t === "add_menu_item") { return mw.lang("Added menu link") + (a.title ? " · " + a.title : ""); }
        if (t === "get_menu") { return mw.lang("Read the menu"); }
        if (t === "edit_menu_item") { return mw.lang("Edited menu item"); }
        if (t === "navigate_to_page") { return mw.lang("Opened page") + (a.url ? " · " + a.url : ""); }
        if (t === "save_page") { return mw.lang("Saved the page"); }
        if (t === "apply_css") { return mw.lang("Applied styles"); }
        if (t === "set_text") { return mw.lang("Updated text") + (a.selector ? " · " + a.selector : ""); }
        if (t === "set_image") { return mw.lang("Replaced image") + (a.selector ? " · " + a.selector : ""); }
        if (t === "generate_image") { return mw.lang("Generated image"); }
        if (t === "get_page_context") { return mw.lang("Read the page"); }
        return t || mw.lang("Edit");
    }

    // A short, human string of the exact tool-call arguments, shown in the
    // collapsible details box so you can verify what actually happened.
    editDetails(edit, result) {
        const a = (edit && edit.args) || {};
        const t = edit && edit.tool;
        const parts = [];
        if (t === "apply_css") { if (a.css) { parts.push(String(a.css)); } }
        else if (t === "add_section") {
            if (a.html) { parts.push(String(a.html)); }
            if (a.css) { parts.push("/* css */\n" + String(a.css)); }
        } else if (t === "set_text") { parts.push((a.selector || "?") + "  →  " + (a.text || "")); }
        else if (t === "set_image") { parts.push((a.selector || "?") + "  →  " + (a.url || "")); }
        else if (t === "insert_module") { parts.push("type: " + (a.type || "?")); }
        else if (t === "set_module_option") { parts.push((a.key || "?") + " = " + (a.value || "")); }
        else if (a && Object.keys(a).length) { try { parts.push(JSON.stringify(a, null, 2)); } catch (e) {} }
        if (result && result.ok === false && result.message) { parts.push("⚠ " + String(result.message)); }
        return parts.join("\n\n").trim();
    }

    // Lazily turn the per-turn edits container into ONE collapsible block: a
    // summary pill ("N steps") + a hidden list holding the individual tool chips.
    // Returns the list the chips are appended to.
    _ensureEditsGroup(container) {
        let list = container.querySelector(":scope > .mw-ai-conv-edits-list");
        if (list) { return list; }
        container.classList.add("mw-ai-conv-edits-group", "is-collapsed");
        const head = document.createElement("button");
        head.type = "button";
        head.className = "mw-ai-conv-edits-head";
        head.innerHTML = '<span class="mw-ai-conv-edits-ic" aria-hidden="true">✦</span>'
            + '<span class="mw-ai-conv-edits-summary"></span>'
            + '<span class="mw-ai-conv-edits-caret" aria-hidden="true">▸</span>';
        list = document.createElement("div");
        list.className = "mw-ai-conv-edits-list";
        container.appendChild(head);
        container.appendChild(list);
        head.addEventListener("click", () => {
            const collapsed = container.classList.toggle("is-collapsed");
            const caret = head.querySelector(".mw-ai-conv-edits-caret");
            if (caret) { caret.textContent = collapsed ? "▸" : "▾"; }
            if (!collapsed) { this.scrollDown(); }
        });
        return list;
    }

    // Render a reloaded chat's tool turns as ONE collapsed "N steps" group (the
    // persisted history keeps no per-tool detail, so the rows are generic — the
    // point is to fold the clutter, matching the live stream's grouping).
    // Prominent "AI isn't set up" warning with a button that takes the user to
    // the admin AI settings page. Raw format: "AI_SETUP_REQUIRED|<url>|<text>".
    renderSetupNotice(raw) {
        const parts = String(raw).split("|");
        const url = parts[1] || "";
        const text = parts.slice(2).join("|") || mw.lang("The AI assistant isn’t set up yet.");
        const box = document.createElement("div");
        box.className = "mw-ai-conv-setup";
        const msg = document.createElement("div");
        msg.className = "mw-ai-conv-setup-text";
        msg.textContent = "⚠ " + text;
        box.appendChild(msg);
        if (url) {
            const cta = document.createElement("button");
            cta.type = "button";
            cta.className = "mw-ai-conv-setup-cta";
            cta.textContent = mw.lang("Open AI Settings");
            cta.addEventListener("click", () => {
                try {
                    const top = (typeof mw !== "undefined" && mw.top) ? mw.top() : null;
                    const w = (top && top.window) ? top.window : window;
                    w.location.href = url;
                } catch (e) { window.location.href = url; }
            });
            box.appendChild(cta);
        }
        this.thread.appendChild(box);
        this.scrollDown();
    }

    addHistoryToolGroup(count) {
        if (!count || count < 1) { return; }
        const container = document.createElement("div");
        container.className = "mw-ai-conv-edits";
        this.thread.appendChild(container);
        const list = this._ensureEditsGroup(container);
        for (let i = 0; i < count; i++) {
            const wrap = document.createElement("div");
            wrap.className = "mw-ai-conv-editwrap";
            const chip = document.createElement("div");
            chip.className = "mw-ai-conv-edit";
            chip.innerHTML = (this.icon("check") || "✓") + "<span>" + mw.lang("Tool call") + "</span>";
            wrap.appendChild(chip);
            list.appendChild(wrap);
        }
        const summary = container.querySelector(":scope > .mw-ai-conv-edits-head .mw-ai-conv-edits-summary");
        if (summary) { summary.textContent = count + " " + mw.lang(count === 1 ? "step" : "steps"); }
    }

    addEdit(container, edit, result) {
        // AI not configured — the backend streams an 'error' whose message is a
        // "AI_SETUP_REQUIRED|<settings-url>|<text>" sentinel. Show a prominent
        // warning with a CTA to the admin AI setup, not a cryptic error chip.
        if (edit && edit.tool === "error" && result && typeof result.message === "string"
            && result.message.indexOf("AI_SETUP_REQUIRED|") === 0) {
            this.renderSetupNotice(result.message);
            return;
        }
        const list = this._ensureEditsGroup(container);
        const ok = !result || result.ok !== false;
        const wrap = document.createElement("div");
        wrap.className = "mw-ai-conv-editwrap";

        const chip = document.createElement("button");
        chip.type = "button";
        chip.className = "mw-ai-conv-edit" + (ok ? "" : " err");
        const ic = ok ? (this.icon("check") || "✓") : (this.icon("close") || "✕");
        const detailText = this.editDetails(edit, result);
        chip.innerHTML = `${ic}<span>${this.editLabel(edit)}</span>`
            + (detailText ? `<span class="mw-ai-conv-caret">▸</span>` : "");
        wrap.appendChild(chip);

        if (detailText) {
            const details = document.createElement("pre");
            details.className = "mw-ai-conv-edit-details";
            details.textContent = detailText;
            details.style.display = "none";
            wrap.appendChild(details);
            chip.addEventListener("click", () => {
                const open = details.style.display !== "none";
                details.style.display = open ? "none" : "block";
                const caret = chip.querySelector(".mw-ai-conv-caret");
                if (caret) { caret.textContent = open ? "▸" : "▾"; }
                if (!open) { this.scrollDown(); }
            });
        } else if (!ok && result && result.message) {
            chip.innerHTML += ` <code>${String(result.message)}</code>`;
        }

        list.appendChild(wrap);
        // Update the summary count, and surface errors by auto-expanding the block.
        const n = list.children.length;
        const summary = container.querySelector(":scope > .mw-ai-conv-edits-head .mw-ai-conv-edits-summary");
        if (summary) { summary.textContent = n + " " + mw.lang(n === 1 ? "step" : "steps"); }
        if (!ok) {
            container.classList.remove("is-collapsed");
            const caret = container.querySelector(":scope > .mw-ai-conv-edits-head .mw-ai-conv-edits-caret");
            if (caret) { caret.textContent = "▾"; }
        }
        this.scrollDown();
    }

    // Render an offer_choices tool call as a prompt + clickable pills. Clicking a
    // pill sends that choice as the user's next message so the agent applies it.
    addChoices(container, edit) {
        const a = (edit && edit.args) || {};
        const prompt = String(a.prompt || "").trim();
        const choices = String(a.choices || "")
            .split(/\r\n|\r|\n|\|/).map((s) => s.trim()).filter(Boolean).slice(0, 8);
        if (!choices.length) { return; }

        const wrap = document.createElement("div");
        wrap.className = "mw-ai-conv-choices";
        if (prompt) {
            const p = document.createElement("div");
            p.className = "mw-ai-conv-choices-prompt";
            p.textContent = prompt;
            wrap.appendChild(p);
        }
        const pills = document.createElement("div");
        pills.className = "mw-ai-conv-choices-pills";
        choices.forEach((c) => {
            const b = document.createElement("button");
            b.type = "button";
            b.className = "mw-ai-conv-choice";
            b.textContent = c;
            b.addEventListener("click", () => {
                if (this.pending) { return; }
                wrap.querySelectorAll(".mw-ai-conv-choice").forEach((x) => { x.disabled = true; });
                b.classList.add("picked");
                this.send(c);
            });
            pills.appendChild(b);
        });
        wrap.appendChild(pills);
        container.appendChild(wrap);
        this.scrollDown();
    }

    setPending(v) {
        this.pending = v;
        // Keep the textarea usable while the AI is thinking so the user can compose
        // (and queue) the next message; the send button just needs some content.
        this.input.disabled = false;
        this.sendBtn.disabled = (!this.input.value.trim() && !this.pendingImages.length);
    }

    // Typed a message mid-turn — hold it and send when the current turn finishes.
    queueMessage(text) {
        const t = String(text || '').trim();
        if (!t && !this.pendingImages.length) { return; }
        this.queue.push({ text: t, images: this.pendingImages.slice() });
        this.pendingImages = [];
        this.renderAttachments();
        this.input.value = '';
        this.input.style.height = 'auto';
        this.sendBtn.disabled = true;
        this.renderQueue();
    }

    // Show queued messages as muted "pending" pills so the user sees what's lined up.
    renderQueue() {
        if (this._queueEl) { this._queueEl.remove(); this._queueEl = null; }
        if (!this.queue.length) { return; }
        const el = document.createElement('div');
        el.className = 'mw-ai-conv-queue';
        this.queue.forEach((q) => {
            const pill = document.createElement('div');
            pill.className = 'mw-ai-conv-queued';
            pill.textContent = '⏳ ' + (q.text || (q.images.length ? mw.lang('Queued image') : ''));
            el.appendChild(pill);
        });
        this.thread.appendChild(el);
        this._queueEl = el;
        this.scrollDown();
    }

    // After a turn ends, send the next queued message (which re-enters send() and
    // chains to the following one on its own completion).
    drainQueue() {
        if (this.pending || !this.queue.length) { return false; }
        const next = this.queue.shift();
        if (this._queueEl) { this._queueEl.remove(); this._queueEl = null; }
        this.renderQueue();
        this.pendingImages = (next.images || []).slice();
        this.renderAttachments();
        this.send(next.text || '');
        return true;
    }

    // Wire the composer swarm picker: open/close the menu, pick Single vs Swarm,
    // and check/uncheck which QA agents run (Grok-style dropdown).
    _wireSwarmPicker() {
        if (!this.swarmPicker || !this.swarmToggle) { return; }
        const closeMenu = () => {
            this.swarmPicker.setAttribute("data-open", "0");
            this.swarmToggle.setAttribute("aria-expanded", "false");
        };
        this._closeSwarmMenu = closeMenu;
        this.swarmToggle.addEventListener("click", (e) => {
            e.stopPropagation();
            const open = this.swarmPicker.getAttribute("data-open") === "1";
            this.swarmPicker.setAttribute("data-open", open ? "0" : "1");
            this.swarmToggle.setAttribute("aria-expanded", open ? "false" : "true");
        });
        // Mode rows (single / swarm).
        this.swarmMenu.querySelectorAll("[data-mode]").forEach((row) => {
            row.addEventListener("click", (e) => {
                e.stopPropagation();
                this.setSwarmMode(row.getAttribute("data-mode") === "swarm");
            });
        });
        // QA agent checkboxes — toggle without closing the menu.
        this.swarmMenu.querySelectorAll("[data-agent]").forEach((row) => {
            row.addEventListener("click", (e) => {
                e.stopPropagation();
                const k = row.getAttribute("data-agent");
                this._swarmConfig.qa[k] = !this._swarmConfig.qa[k];
                row.setAttribute("aria-checked", this._swarmConfig.qa[k] ? "true" : "false");
            });
        });
        // Close on outside click / Escape.
        this._swarmOutside = (e) => { if (!this.swarmPicker.contains(e.target)) { closeMenu(); } };
        document.addEventListener("click", this._swarmOutside);
        this.swarmPicker.addEventListener("keydown", (e) => { if (e.key === "Escape") { closeMenu(); this.swarmToggle.focus(); } });
        this._syncSwarmUI();
    }

    // Tear down document-level listeners when the conversation is replaced.
    destroy() {
        try { if (this._swarmOutside) { document.removeEventListener("click", this._swarmOutside); } } catch (e) {}
        try { if (this._beforeUnload) { window.removeEventListener("beforeunload", this._beforeUnload); } } catch (e) {}
    }

    // Toggle swarm mode (many agents build in parallel).
    toggleSwarm() {
        this.setSwarmMode(!this._swarmMode);
    }

    // Deterministically set swarm mode on/off and re-sync the picker UI.
    // Used both by the picker rows and the Live-Edit auto-run handoff.
    setSwarmMode(on) {
        this._swarmMode = !!on;
        this._syncSwarmUI();
    }

    // Reflect the current mode + agent selection on the composer picker.
    _syncSwarmUI() {
        if (this.swarmPicker) { this.swarmPicker.classList.toggle("is-swarm", this._swarmMode); }
        if (this.swarmModeLabel) { this.swarmModeLabel.textContent = this._swarmMode ? mw.lang("Swarm") : mw.lang("Fast"); }
        if (this.swarmMenu) {
            this.swarmMenu.querySelectorAll("[data-mode]").forEach((r) => {
                r.setAttribute("aria-checked", (r.getAttribute("data-mode") === (this._swarmMode ? "swarm" : "single")) ? "true" : "false");
            });
            this.swarmMenu.querySelectorAll("[data-agent]").forEach((r) => {
                const k = r.getAttribute("data-agent");
                r.setAttribute("aria-checked", this._swarmConfig.qa[k] ? "true" : "false");
            });
        }
        if (this.swarmAgentsBox) { this.swarmAgentsBox.classList.toggle("is-hidden", !this._swarmMode); }
        if (this.input) {
            this.input.setAttribute("placeholder", this._swarmMode
                ? mw.lang("Describe the whole site — the swarm will build every page…")
                : mw.lang("Ask AI, or paste a design…"));
        }
    }

    // The list of QA agent focuses the user has enabled (for the swarm start).
    enabledQaAgents() {
        return Object.keys(this._swarmConfig.qa).filter((k) => this._swarmConfig.qa[k]);
    }

    // Remove the starter template's DEFAULT placeholder sections from the open
    // canvas (the generic "Welcome to your new website" hero, the "Easy to edit /
    // Fully responsive / Made yours" feature columns, and the "Ready to build
    // something great?" CTA). Deterministic + conservative: only removes a section
    // whose text clearly matches a known stub AND that the AI did not build, so a
    // real page the user wants to keep is never touched. Returns the count removed.
    _clearDefaultPlaceholder() {
        var doc = null;
        try { doc = mw.top().app.canvas.getDocument(); } catch (e) { return 0; }
        if (!doc) { return 0; }
        var region = doc.querySelector('.edit.main-content, [field="content"], .main-content') || doc.body;
        var strong = ["welcome to your new website", "ready to build something great"];
        var feature = ["easy to edit", "fully responsive", "made yours"];
        var removed = 0;
        try {
            var sections = region.querySelectorAll("section");
            sections.forEach(function (sec) {
                if (sec.classList.contains("mw-ai-built-section")) { return; } // never AI work
                var txt = (sec.textContent || "").toLowerCase();
                var hit = strong.some(function (m) { return txt.indexOf(m) !== -1; })
                    || feature.filter(function (m) { return txt.indexOf(m) !== -1; }).length >= 2;
                if (hit) { try { sec.remove(); removed++; } catch (e) {} }
            });
        } catch (e) {}
        return removed;
    }

    // ── Live-Edit canvas handoff ──────────────────────────────────────────────
    // The AI build/edit tools (apply_css, add_section, getComputedStyle, save…)
    // operate on the Live-Edit CANVAS iframe (window.MwAi + mw.app.canvas). On a
    // non-canvas surface — the Filament admin panel sidebar — that canvas does
    // not exist, so the agent cannot see the real computed styles and every
    // canvas-coupled lane fails. When the admin "site builder" sidebar is asked
    // to build/edit, we therefore hand off to the Live-Edit page (the only host
    // of the real canvas + save pipeline), carrying the prompt so it auto-runs
    // there against the live DOM.

    // True only when a REAL, loaded Live-Edit canvas document is reachable.
    _hasLiveCanvas() {
        try {
            const c = mw.top().app && mw.top().app.canvas;
            return !!(c && c.getDocument && c.getDocument());
        } catch (e) { return false; }
    }

    // The admin builder sidebar opens with settings.handoff = true. Hand off only
    // when we have no live canvas of our own (i.e. we're NOT already in Live Edit).
    _needsCanvasHandoff() {
        if (!this.settings || !this.settings.handoff) { return false; }
        return !this._hasLiveCanvas();
    }

    // Navigate the top window into Live Edit, carrying the prompt + mode. Live
    // Edit's iframe-page reads mw_ai_prompt/mw_ai_mode and re-opens this chat in
    // canvas mode, auto-running the prompt once the canvas has loaded.
    _handoffToLiveEdit(text, opts) {
        opts = opts || {};
        const prompt = String(text || "").trim();
        let base = (window.mw && mw.settings && (mw.settings.admin_url || mw.settings.adminUrl)) || "/admin/";
        if (base.charAt(base.length - 1) !== "/") { base += "/"; }
        let siteUrl = "/";
        try { if (mw.settings && mw.settings.site_url) { siteUrl = mw.settings.site_url; } } catch (e) {}
        const params = new URLSearchParams();
        params.set("url", siteUrl);
        if (prompt) { params.set("mw_ai_prompt", prompt); }
        params.set("mw_ai_mode", opts.swarm ? "swarm" : "single");
        const target = base + "live-edit?" + params.toString();
        try {
            this.addMessage("assistant", mw.lang("Opening Live Edit to build on the live canvas…"));
        } catch (e) {}
        try { this.setPending(true); } catch (e) {}
        const go = () => {
            try { (mw.top() ? mw.top().win : window).location.href = target; }
            catch (e) { window.location.href = target; }
        };
        // Let the "opening…" bubble paint before the navigation.
        setTimeout(go, 150);
    }

    // Auto-run a prompt once the canvas is ready (the Live-Edit receiving side of
    // the handoff). Enables swarm mode first when requested, then sends.
    autoRun(prompt, opts) {
        opts = opts || {};
        const self = this;
        prompt = String(prompt || "").trim();
        if (!prompt) { return; }
        let tries = 0;
        const attempt = () => {
            tries++;
            // Wait for the live canvas + MwAi to be ready (up to ~15s) so the
            // first turn can actually read/apply against the real DOM.
            const ready = self._hasLiveCanvas() && (typeof window.MwAi === "function" || typeof MwAi === "function");
            if (ready || tries > 150) {
                // Start a FRESH chat so the handoff build is not blocked by a
                // restored thread or a still-pending self-verify loop from a
                // previous session (the conversation auto-restores the last
                // chat on mount, which otherwise leaves pending=true and the
                // auto-sent build turn silently queued → an "empty" chat).
                try { self.setPending(false); } catch (e) {}
                try { self.newChat(); } catch (e) {}
                if (opts.swarm) { try { self.setSwarmMode(true); } catch (e) {} }
                if (self.input) { self.input.value = prompt; }
                try { self.send(prompt); } catch (e) {}
                return;
            }
            setTimeout(attempt, 100);
        };
        attempt();
    }

    // Swarm turn: drive window.mw.aiSwarm (planner -> per-lane workers over one SSE)
    // and render the build board; the router performs ONE save after all lanes done.
    async _sendSwarm(text, ui) {
        const self = this;
        const { turn, editsWrap, typing } = ui;
        // Deterministically strip the starter template's placeholder sections from
        // the OPEN page BEFORE the build, so the open-page lane starts on a clean
        // page and just builds + styles (it used to waste its whole budget trying
        // to delete these un-id'd stubs, so the page came out unstyled).
        try { this._clearDefaultPlaceholder(); } catch (e) {}
        const board = window.mwAiSwarmBoard || null;
        if (board) {
            try { board.mount(editsWrap); } catch (e) {}
        }
        // Live per-agent cursors on the canvas (best-effort; no-op off-canvas).
        const cursors = window.mwAiSwarmCursors || null;
        try {
            const summary = await mw.aiSwarm.start({
                message: text,
                // Which optional QA reviewers the user enabled in the picker.
                qaAgents: this.enabledQaAgents(),
                contextBundle: (function () {
                    // The swarm builds its own request body (it does NOT go through
                    // MwAi().agentChatStream), so it must collect the SAME live-page
                    // context the single agent does — otherwise the lane workers get
                    // no open-page identity (content_id / open_url) and no DOM
                    // (canvas_html), so none of them can edit the page the user has
                    // open: they all build NEW pages via create_content and the
                    // default/open page is left untouched.
                    const ctx = {
                        chat_id: self.chatId || undefined,
                        screenshot: ui.screenshot,
                        reference_images: ui.refImages,
                        agent_type: ui.agentType,
                    };
                    try {
                        const api = MwAi();
                        // Resolve the OPEN page's real content id (settings.contentId
                        // is 0 on the Live-Edit canvas) + its DOM + theme tokens so the
                        // open-page lane edits in place and the others match the design.
                        ctx.content_id = api.canvasContentId() || undefined;
                        ctx.canvas_html = api.collectCanvas();
                        const cvars = api.collectCssVars();
                        if (cvars && Object.keys(cvars).length) { ctx.css_vars = cvars; }
                        // The current AI CSS (split by layer) so the open-page lane +
                        // QA reviewers can read (get_css / get_css_file) and extend the
                        // existing design, not restyle blind.
                        try { const g = api.getAiCssText('global'); if (g) { ctx.current_ai_css = g; } } catch (e) {}
                        try { const p = api.getAiCssText('page'); if (p) { ctx.current_ai_page_css = p; } } catch (e) {}
                        ctx.libraries = api.collectLibraries();
                        const sel = api.capturedSelection ? api.capturedSelection() : null;
                        if (sel && sel.element) { ctx.selected_element = sel.element; }
                        if (sel && sel.layout) { ctx.selected_layout = sel.layout; }
                    } catch (e) {}
                    try { ctx.open_url = mw.top().app.canvas.getDocument().location.href; } catch (e) {}
                    return ctx;
                })(),
                onPlan(plan) {
                    if (plan && plan.chat_id) { self._rememberChat(plan.chat_id); }
                    if (board) { try { board.setPlan(plan); } catch (e) {} }
                    if (cursors) { try { cursors.start(plan); } catch (e) {} }
                    // Follow the growing board (respects a user who scrolled up).
                    self.scrollDown();
                },
                onLane(agentId, status, built, total, meta) {
                    if (board) {
                        try { board.updateLane(agentId, { status: status, built: built, total: total, title: meta && meta.title, url: meta && meta.url, message: meta && meta.message }); } catch (e) {}
                    }
                    if (cursors && (status === "done" || status === "error")) { try { cursors.finishLane(agentId); } catch (e) {} }
                    self.scrollDown();
                },
                onTool(agentId, edit) {
                    self._dirty = true;
                    if (board) { try { board.tool(agentId, edit); } catch (e) {} }
                    if (cursors) { try { cursors.tool(agentId, edit); } catch (e) {} }
                    self.scrollDown();
                },
                onDone(sum) {
                    if (board) { try { board.finish(sum); } catch (e) {} }
                    if (cursors) { try { cursors.finishAll(); } catch (e) {} }
                    self.scrollDown();
                },
                onError(msg) {
                    self.addEdit(editsWrap, { tool: "error" }, { ok: false, message: msg });
                },
            });
            typing.remove();
            const n = (summary && summary.lanes) ? summary.lanes.length : 0;
            const bubble = document.createElement("div");
            bubble.className = "mw-ai-conv-msg-bubble mw-ai-md";
            bubble.innerHTML = this.renderMarkdown(n
                ? (mw.lang("Swarm build complete — ") + n + " " + mw.lang("page(s) built."))
                : mw.lang("Done."));
            turn.appendChild(bubble);
            this.scrollDown();
            self._dirty = false;
        } catch (e) {
            try { typing.remove(); } catch (_e) {}
            self.addEdit(editsWrap, { tool: "error" }, { ok: false, message: String((e && e.message) || e) });
            // A swarm build that errored part-way can leave canvas edits applied but
            // the unsaved flag armed. Persist the open-page canvas + clear the flag so
            // a failed swarm turn doesn't strand work behind the browser's "stay"
            // beforeunload dialog, mirroring the single-agent path. task-2026-12-24.
            try { MwAi().saveCanvas(); } catch (_e) {}
            self._dirty = false;
        } finally {
            this.setPending(false);
        }
    }

    async send(text) {
        // Admin "site builder" surface with no live canvas → hand off to Live
        // Edit (which hosts the real canvas + save pipeline) so the agent can
        // see the computed styles and build on the live DOM. Only redirects when
        // there is something to act on (text or an attached reference image).
        if (this._needsCanvasHandoff() && (String(text || "").trim() || this.pendingImages.length)) {
            return this._handoffToLiveEdit(text, { swarm: this._swarmMode });
        }

        // Consume any pasted/attached reference images for this turn.
        const refImages = this.pendingImages.slice();
        this.pendingImages = [];
        this.renderAttachments();

        this.setPending(true);
        this.addMessage("user", (text || (refImages.length ? mw.lang("Recreate this design") : "")), refImages);
        this.input.value = "";
        this.input.style.height = "auto";

        // The assistant turn: an edits container (filled as tool frames stream in)
        // plus a typing indicator that becomes the reply bubble on done.
        const turn = document.createElement("div");
        turn.className = "mw-ai-conv-msg assistant";
        const editsWrap = document.createElement("div");
        editsWrap.className = "mw-ai-conv-edits";
        turn.appendChild(editsWrap);
        this.thread.appendChild(turn);
        const typing = this.addTyping();

        let anyEdit = false;
        let navigated = false;
        let visualEdit = false;
        let wroteEdit = false; // did the model call a real WRITE tool (not just read)?
        let okEditCount = 0; // successful, non-read edits this turn (gate the corrective retry)
        const failedEdits = []; // WRITE edits that hit NO element (selector miss) — fed back for one correction pass
        const WRITE_TOOLS = ['apply_css','set_css_var','set_text','set_image','set_link','add_section',
            'insert_module','insert_layout','delete_element','move_element','duplicate_element',
            'add_menu_item','edit_menu_item','set_module_option','add_form_field','set_custom_field',
            'create_content','create_post','generate_image'];
        const self = this;

        // Capture what the page looks like now so the AI can see the design
        // (canvas contexts only — e.g. Live Edit; skipped for a non-canvas
        // surface such as the admin panel sidebar).
        const screenshot = (this.settings.canvas !== false) ? await this.captureScreenshot() : null;
        const agentType = this.settings.agentType || "liveedit";

        // Swarm mode: route the whole build through the coordinator (planner +
        // per-lane workers) and render the multi-agent build board instead of the
        // single-agent tool stream. Falls back to the normal path if unavailable.
        if (this._swarmMode && window.mw && mw.aiSwarm) {
            return this._sendSwarm((text || mw.lang("Build this site.")), { turn, editsWrap, typing, refImages, screenshot, agentType });
        }

        try {
            const done = await MwAi().agentChatStream(
                (text || (refImages.length ? "Recreate this design as closely as possible on the page." : "")),
                { chat_id: this.chatId || undefined, content_id: this.settings.contentId || undefined, screenshot: screenshot, reference_images: refImages, agent_type: agentType },
                {
                    onStart(data) {
                        if (data && data.chat_id) { self._rememberChat(data.chat_id); }
                    },
                    onReference(data) {
                        // The AI read the pasted reference design — show a chip.
                        self.addEdit(editsWrap, { tool: "reference" }, { ok: true });
                    },
                    onVision(data) {
                        // The AI looked at a screenshot of the page — show a chip.
                        self.addEdit(editsWrap, { tool: "vision" }, { ok: true });
                    },
                    onTool(edit, result) {
                        // offer_choices isn't a canvas edit — render the options
                        // as clickable pills and wait for the user to pick one.
                        if (edit && edit.tool === "offer_choices") {
                            self.addChoices(turn, edit);
                            return;
                        }
                        anyEdit = true;
                        self._dirty = true;
                        if (edit && edit.tool === "navigate_to_page") { navigated = true; }
                        if (edit && ["apply_css", "add_section", "set_text", "set_image", "insert_module"].indexOf(edit.tool) !== -1) {
                            visualEdit = true;
                        }
                        if (edit && WRITE_TOOLS.indexOf(edit.tool) !== -1 && result && result.ok !== false) { wroteEdit = true; }
                        // Count every successful, non-read edit (edit_html included,
                        // though it is not in WRITE_TOOLS) so a mostly-successful turn
                        // doesn't trigger the corrective retry for a few stray misses.
                        if (edit && edit.tool && edit.tool.indexOf('get_') !== 0
                            && ['offer_choices','reference','vision','verify'].indexOf(edit.tool) === -1
                            && result && result.ok !== false) { okEditCount++; }
                        // Collect recoverable selector-miss failures so the turn can
                        // feed them back once (the model is told "OK" server-side and
                        // never sees these ✗, so it won't self-correct otherwise).
                        // Gate on the selector-miss message (covers set_text, edit_html,
                        // set_image, set_link, set_icon, …) rather than WRITE_TOOLS —
                        // edit_html is NOT in WRITE_TOOLS yet is the #1 miss. Exclude
                        // read tools (get_*) whose miss is not something to re-apply.
                        if (edit && edit.tool && edit.tool.indexOf('get_') !== 0 && result && result.ok === false
                            && /no element for|was not found inside/i.test(String(result.message || ''))) {
                            const m = String(result.message || '');
                            const sel = (edit.args && (edit.args.selector || edit.args.target)) ? String(edit.args.selector || edit.args.target) : '';
                            if (sel && !failedEdits.some(function (f) { return f.tool === edit.tool && f.selector === sel; })) {
                                failedEdits.push({ tool: edit.tool, selector: sel, message: m });
                            }
                        }
                        self.addEdit(editsWrap, edit, result);
                    },
                    onError(msg) {
                        self.addEdit(editsWrap, { tool: "error" }, { ok: false, message: msg });
                    },
                    onDone(data) {
                        if (data && data.chat_id) { self._rememberChat(data.chat_id); }
                    },
                }
            );

            typing.remove();
            const replyText = (done && done.response) ? done.response : mw.lang("Done.");
            const bubble = document.createElement("div");
            bubble.className = "mw-ai-conv-msg-bubble mw-ai-md";
            bubble.innerHTML = this.renderMarkdown(replyText);
            turn.appendChild(bubble);
            this.scrollDown();

            // Auto-save the model's edits so nothing is lost (unless a navigation
            // this turn already saved before leaving the page).
            if (anyEdit && !navigated) {
                if (this.settings.canvas !== false) {
                    try { MwAi().saveCanvas(); } catch (e) {}
                }
                self._dirty = false;
            } else if (navigated) {
                self._dirty = false;
            }

            // "Already done" HALLUCINATION guard. Small local models sometimes call
            // only READ tools (get_dom / get_computed_styles / get_css_vars) and then
            // claim they changed the design — so nothing actually happens. If a turn
            // made NO write edit yet the reply asserts completion, push back ONCE and
            // force it to call the real editing tools. Bounded by _noWriteRetry.
            const claimsDone = /\b(done|i['’]?ve|i have|shifted|changed|updated|applied|made it|set the|adjusted|restyled|improved|recolou?red|added)\b/i.test(replyText);
            if (!wroteEdit && !navigated && !this._noWriteRetry && !this._verifying && claimsDone && String(text || '').trim()) {
                this._noWriteRetry = true;
                try {
                    await this.retryNoWrite(editsWrap, turn);
                } finally {
                    this._noWriteRetry = false;
                }
            }

            // Selector-miss FEEDBACK pass. The server tools always return "OK", so
            // the model never sees that a batch of set_text/edit_html hit no element
            // (the classic "I invented .pizza-hero and edited it" cascade). If any
            // write edit this turn missed its selector, feed the misses back ONCE so
            // the model re-reads the DOM and re-targets real selectors. Runs before
            // verification so the screenshot self-check sees the corrected page.
            //
            // Only fire when the turn landed NOTHING successfully (okEditCount === 0)
            // — i.e. a genuine all-miss cascade. A mostly-successful build with a few
            // stray edit_html misses must NOT spawn a whole second (slow, error-prone)
            // turn: it reads as "it was done, then it restarted and threw errors".
            // task-2027-01-02 (user: "its done then makes second turn and has errors").
            if (okEditCount === 0 && failedEdits.length && !navigated && !this._verifying && !this._failFixRetry && this.settings.canvas !== false) {
                this._failFixRetry = true;
                try {
                    await this.retryFailedEdits(editsWrap, turn, failedEdits);
                } finally {
                    this._failFixRetry = false;
                }
            }

            // Verify by screenshot. When the user pasted a design to recreate,
            // run the autonomous MATCH LOOP: screenshot the result, compare it to
            // the target, fix the differences, and repeat until it matches (or a
            // round cap). Otherwise do the one-round self-check for visual bugs.
            if (!navigated && !this._verifying && this.settings.verify !== false && this.settings.canvas !== false) {
                if (refImages.length) {
                    await this.runRecreationLoop(editsWrap, turn);
                } else if (visualEdit) {
                    await this.runVerification(editsWrap, turn);
                }
            }
        } catch (e) {
            typing.remove();
            this.addEdit(editsWrap, { tool: "error" }, { ok: false, message: String(e && e.message || e) });
            const bubble = document.createElement("div");
            bubble.className = "mw-ai-conv-msg-bubble";
            bubble.textContent = mw.lang("Sorry, something went wrong. Please try again.");
            turn.appendChild(bubble);
            // A tool call (or the stream) failed PART-WAY through the turn. Any edits
            // the AI already applied to the live canvas before the failure are still
            // on the page but were never persisted — and _dirty / mw.askusertostay
            // stay set, so the browser pops its "Leave site? Changes may not be
            // saved" (ask-user-to-stay) dialog. Persist the partial edits and clear
            // the unsaved flag here too, exactly like the success path, so a failed
            // turn never strands unsaved work behind a stay dialog. task-2026-12-24.
            if (anyEdit && !navigated && this.settings.canvas !== false) {
                try { MwAi().saveCanvas(); } catch (_e) {}
            }
            self._dirty = false;
        } finally {
            this.setPending(false);
            this.input.focus();
            // Send anything the user typed while this turn was streaming.
            this.drainQueue();
        }
    }

    // The model claimed it changed the design but called only read tools. Send one
    // corrective turn that forces it to actually call the editing tools, and apply
    // whatever edits come back into the same turn. Guarded so it runs only once.
    async retryNoWrite(editsWrap, turn) {
        const self = this;
        this._verifying = true; // reuse the guard so nested loops don't fire
        const note = document.createElement('div');
        note.className = 'mw-ai-conv-edit';
        note.textContent = '↻ ' + mw.lang('No changes were applied — retrying');
        editsWrap.appendChild(note);
        this.scrollDown();
        let wrote = false;
        const msg = 'STOP — last turn you only INSPECTED the page (get_dom / get_computed_styles / '
            + 'get_css_vars) and did NOT call any editing tool, so the site did not change at all. '
            + 'Do not describe edits you have not made. Now ACTUALLY make the change the user asked '
            + 'for by CALLING THE TOOLS: use set_css_var to shift theme tokens '
            + '(e.g. --mw-primary-color, --mw-btn-background-color, --mw-btn-secondary-background-color, '
            + '--mw-link-color, --mw-heading-color, --mw-background-color, --mw-footer-background-color) '
            + 'and apply_css for anything else. Emit the tool calls now; do not reply with prose only.';
        try {
            const done = await MwAi().agentChatStream(msg, {
                chat_id: this.chatId || undefined,
                content_id: this.settings.contentId || undefined,
            }, {
                onStart(data) { if (data && data.chat_id) { self._rememberChat(data.chat_id); } },
                onTool(edit, result) {
                    if (edit && edit.tool === 'offer_choices') { return; }
                    wrote = true;
                    self._dirty = true;
                    self.addEdit(editsWrap, edit, result);
                },
                onError(msg2) { self.addEdit(editsWrap, { tool: 'error' }, { ok: false, message: msg2 }); },
                onDone(data) { if (data && data.chat_id) { self._rememberChat(data.chat_id); } }
            });
            if (wrote) {
                try { MwAi().saveCanvas(); self._dirty = false; } catch (e) {}
                const extra = (done && done.response) ? done.response : '';
                if (extra) {
                    const b = document.createElement('div');
                    b.className = 'mw-ai-conv-msg-bubble mw-ai-md';
                    b.innerHTML = this.renderMarkdown(extra);
                    turn.appendChild(b);
                }
            }
        } catch (e) {
            self.addEdit(editsWrap, { tool: 'error' }, { ok: false, message: String(e && e.message || e) });
        } finally {
            this._verifying = false;
            this.scrollDown();
        }
        return wrote;
    }

    // Some write edits this turn hit NO element (the model invented selectors /
    // targeted a class a silently-failed structural edit never created). The
    // server told the model "OK" for each, so it cannot self-correct. Feed the
    // misses back ONCE: list the dead selectors and force a get_dom + re-apply on
    // selectors that actually exist. Applies returned edits into the same turn.
    async retryFailedEdits(editsWrap, turn, failedEdits) {
        const self = this;
        this._verifying = true; // reuse the guard so nested loops don't fire
        const note = document.createElement('div');
        note.className = 'mw-ai-conv-edit';
        note.textContent = '↻ ' + mw.lang('Some edits hit no element — re-targeting');
        editsWrap.appendChild(note);
        this.scrollDown();
        let wrote = false;
        const list = failedEdits.slice(0, 12).map(function (f) {
            return '- ' + f.tool + ' ' + f.selector + ' → ' + f.message;
        }).join('\n');
        const msg = 'STOP — ' + failedEdits.length + ' of your last edits hit NO element and changed '
            + 'nothing (the tools reported "OK" to you, but on the live page these selectors matched '
            + 'no element, so the change did not happen):\n' + list + '\n\n'
            + 'These selectors DO NOT EXIST — you likely invented class names (e.g. .pizza-hero, '
            + '.pizza-features, .pizza-cta) or targeted a class a failed structural edit never added. '
            + 'Call get_dom NOW to read the page\'s CURRENT markup, then re-apply each of those changes '
            + 'targeting a selector that ACTUALLY EXISTS in that markup (the real tags/ids/classes the '
            + 'starter ships — e.g. the hero h1/.display-4/.lead, each .col-md-4 h3 and p, the .btn). '
            + 'Do not invent classes; edit the existing elements in place. Emit the tool calls now.';
        try {
            const done = await MwAi().agentChatStream(msg, {
                chat_id: this.chatId || undefined,
                content_id: this.settings.contentId || undefined,
            }, {
                onStart(data) { if (data && data.chat_id) { self._rememberChat(data.chat_id); } },
                onTool(edit, result) {
                    if (edit && edit.tool === 'offer_choices') { return; }
                    wrote = true;
                    self._dirty = true;
                    self.addEdit(editsWrap, edit, result);
                },
                onError(msg2) { self.addEdit(editsWrap, { tool: 'error' }, { ok: false, message: msg2 }); },
                onDone(data) { if (data && data.chat_id) { self._rememberChat(data.chat_id); } }
            });
            if (wrote) {
                try { MwAi().saveCanvas(); self._dirty = false; } catch (e) {}
                const extra = (done && done.response) ? done.response : '';
                if (extra) {
                    const b = document.createElement('div');
                    b.className = 'mw-ai-conv-msg-bubble mw-ai-md';
                    b.innerHTML = this.renderMarkdown(extra);
                    turn.appendChild(b);
                }
            }
        } catch (e) {
            self.addEdit(editsWrap, { tool: 'error' }, { ok: false, message: String(e && e.message || e) });
        } finally {
            this._verifying = false;
            this.scrollDown();
        }
        return wrote;
    }

    // Post-edit self-check: screenshot the result and feed it back to the agent
    // (as a reference image the vision model reads) so it can spot and fix its own
    // visual bugs — invisible/low-contrast text, hidden or missing navigation
    // menus, overlapping/broken layout, unstyled areas — in a single pass. One
    // round only (guarded by _verifying) so it never loops.
    async runVerification(editsWrap, turn) {
        let shot = null;
        try { shot = await this.captureScreenshot(); } catch (e) {}
        if (!shot) { return; }

        this._verifying = true;
        this.addEdit(editsWrap, { tool: "verify" }, { ok: true });
        const typing = this.addTyping("Checking your page…");
        const self = this;

        const verifyMsg = "CRITIQUE your last change like a HARSH design reviewer who assumes it is broken. "
            + "The attached screenshot is EXACTLY how the page looks now — judge only what you SEE, and be "
            + "honest. FIRST, IGNORE THE EDITOR UI: the block/layout handles, the grey '+' / 'Add Layout' "
            + "bars and ghost strips, the selection outlines and any toolbar are part of the EDITOR, NOT the "
            + "page — they vanish on the published site. NEVER restyle, recolour, move, delete or comment on "
            + "them; style only the real page content. Check, in order: (1) IS THE PAGE EMPTY OR BROKEN? Did content disappear — is the page "
            + "now mostly blank/coloured bands with no visible hero, text or sections? If the content is gone "
            + "or collapsed, your last change broke it — you MUST fix or REVERT it. (2) READABILITY: is any "
            + "text invisible or low-contrast (nearly the same colour as its background)? Every text colour "
            + "must clearly contrast its background. Use get_computed_styles to confirm suspect elements. "
            + "(3) NAVIGATION: menus/links hidden, missing or unreadable? (4) LAYOUT: anything overlapping, "
            + "clipped, squashed or pushed off-screen? (5) UNSTYLED default-looking areas that clash. "
            + "List every problem you find, then FIX each with apply_css (global, high-contrast colours) — if "
            + "a rule hid or broke content, remove/override it. NEVER approve a page that is empty, broken or "
            + "unreadable. ONLY if the page is genuinely complete and readable, reply exactly 'Looks good.' "
            + "and make no tool calls.";

        let fixed = false;
        try {
            const done = await MwAi().agentChatStream(
                verifyMsg,
                {
                    chat_id: this.chatId || undefined,
                    content_id: this.settings.contentId || undefined,
                    reference_images: [shot]
                },
                {
                    onStart(data) { if (data && data.chat_id) { self._rememberChat(data.chat_id); } },
                    onReference() { self.addEdit(editsWrap, { tool: "reference" }, { ok: true }); },
                    onTool(edit, result) { fixed = true; self.addEdit(editsWrap, edit, result); },
                    onError(msg) { self.addEdit(editsWrap, { tool: "error" }, { ok: false, message: msg }); },
                    onDone(data) { if (data && data.chat_id) { self._rememberChat(data.chat_id); } }
                }
            );
            typing.remove();
            const txt = (done && done.response) ? done.response : "";
            if (txt) {
                const bubble = document.createElement("div");
                bubble.className = "mw-ai-conv-msg-bubble mw-ai-md";
                bubble.innerHTML = (fixed ? "🔧 " : "✓ ") + this.renderMarkdown(txt);
                turn.appendChild(bubble);
                this.scrollDown();
            }
            if (fixed) { try { MwAi().saveCanvas(); } catch (e) {} }
        } catch (e) {
            typing.remove();
        } finally {
            this._verifying = false;
        }
    }

    // Autonomous recreation MATCH LOOP. Used when the user pasted a design to
    // recreate: after the first build, screenshot the current page, ask the agent
    // to compare it to the target design (which it read from the pasted reference
    // earlier in this conversation) and fix the differences, then repeat. Stops
    // when the agent makes no edits / replies DONE, or after maxRounds. Each round
    // sends the current screenshot via the `screenshot` param so the vision model
    // describes "what the page looks like now" for the text-only editing model.
    async runRecreationLoop(editsWrap, turn, maxRounds = 5) {
        this._verifying = true;
        const self = this;
        const compareMsg = "You are recreating the target design the user pasted earlier in this "
            + "conversation. The attached screenshot is the CURRENT state of the page. IGNORE THE EDITOR UI "
            + "in it — block/layout handles, the grey '+' / 'Add Layout' bars and ghost strips, selection "
            + "outlines and toolbars are the EDITOR, not the page; they disappear on the published site, so "
            + "never recreate, restyle or move them. Compare CURRENT "
            + "to that TARGET design and make them match: if a section is MISSING add it (add_section "
            + "with matching css); if colours/spacing/typography/backgrounds differ fix them (apply_css, "
            + "styles are global and must win); if text differs fix it (set_text). Change only what does "
            + "not match yet — do NOT re-add sections that are already present. When the page already "
            + "closely matches the target, reply exactly 'DONE' and make no tool calls.";

        try {
            for (let round = 0; round < maxRounds; round++) {
                let shot = null;
                try { shot = await this.captureScreenshot(); } catch (e) {}
                if (!shot) { break; }

                this.addEdit(editsWrap, { tool: "verify" }, { ok: true });
                const typing = this.addTyping();
                let fixed = false;
                let reply = "";

                const done = await MwAi().agentChatStream(
                    compareMsg,
                    {
                        chat_id: this.chatId || undefined,
                        content_id: this.settings.contentId || undefined,
                        screenshot: shot
                    },
                    {
                        onStart(data) { if (data && data.chat_id) { self._rememberChat(data.chat_id); } },
                        onVision() { self.addEdit(editsWrap, { tool: "vision" }, { ok: true }); },
                        onTool(edit, result) { fixed = true; self.addEdit(editsWrap, edit, result); },
                        onError(msg) { self.addEdit(editsWrap, { tool: "error" }, { ok: false, message: msg }); },
                        onDone(data) { if (data && data.chat_id) { self._rememberChat(data.chat_id); } }
                    }
                );
                typing.remove();
                reply = (done && done.response) ? done.response : "";
                if (reply) {
                    const bubble = document.createElement("div");
                    bubble.className = "mw-ai-conv-msg-bubble mw-ai-md";
                    bubble.innerHTML = (fixed ? "🔧 " : "✓ ") + this.renderMarkdown(reply);
                    turn.appendChild(bubble);
                    this.scrollDown();
                }
                if (fixed) { try { MwAi().saveCanvas(); } catch (e) {} }

                // Stop when the agent reports a match or makes no further edits.
                if (!fixed || /\bDONE\b/i.test(reply) || /looks good|matches/i.test(reply)) {
                    break;
                }
            }
        } catch (e) {
            // best-effort loop
        } finally {
            this._verifying = false;
        }
    }

    openHistory() {
        this.historyPanel.classList.add("open");
        this.loadChats();
    }

    closeHistory() {
        this.historyPanel.classList.remove("open");
    }

    // Short relative-time label from an ISO timestamp ("5m", "3h", "2d").
    relativeTime(iso) {
        if (!iso) { return ""; }
        const t = Date.parse(iso);
        if (isNaN(t)) { return ""; }
        const s = Math.max(0, Math.floor((Date.now() - t) / 1000));
        if (s < 60) { return mw.lang("just now"); }
        const m = Math.floor(s / 60);
        if (m < 60) { return m + "m"; }
        const h = Math.floor(m / 60);
        if (h < 24) { return h + "h"; }
        return Math.floor(h / 24) + "d";
    }

    loadChats() {
        this.historyList.innerHTML = `<div class="mw-ai-conv-history-item"><span class="s">${mw.lang("Loading…")}</span></div>`;
        const url = mw.settings.site_url + "api/ai/user-chats";
        $.get(url).then((res) => {
            const list = (res && res.data && res.data.data) ? res.data.data : [];
            if (!list.length) {
                this.historyList.innerHTML = `<div class="mw-ai-conv-history-item"><span class="s">${mw.lang("No previous chats — start a new one.")}</span></div>`;
                return;
            }
            this.historyList.innerHTML = "";
            list.forEach((chat) => {
                const item = document.createElement("div");
                item.className = "mw-ai-conv-history-item" + (chat.id === this.chatId ? " active" : "");
                const last = (chat.messages && chat.messages[0]) ? chat.messages[0].content : "";
                const when = this.relativeTime(chat.updated_at || chat.created_at);
                const count = (typeof chat.messages_count !== "undefined") ? chat.messages_count : "";
                const title = (chat.title && chat.title.trim()) ? chat.title : mw.lang("Untitled chat");
                item.innerHTML =
                    `<span class="t">${title}${chat.id === this.chatId ? ' <em class="badge">' + mw.lang("current") + '</em>' : ''}</span>`
                    + `<span class="s">${when}${count !== "" ? " · " + count + " " + mw.lang("msgs") : ""}${last ? " · " + String(last).replace(/\s+/g, " ").slice(0, 48) : ""}</span>`;
                item.addEventListener("click", () => this.loadChat(chat.id));
                this.historyList.appendChild(item);
            });
        }).catch(() => {
            this.historyList.innerHTML = `<div class="mw-ai-conv-history-item"><span class="s">${mw.lang("Could not load chats")}</span></div>`;
        });
    }

    loadChat(id, opts) {
        opts = opts || {};
        const url = mw.settings.site_url + "api/ai/chat-history/" + id;
        $.get(url).then((res) => {
            // A remembered chat may have been deleted (server now answers 200 +
            // success:false instead of a 500). Forget the stale id so it does not
            // keep getting restored, then recover via the fallback / empty state.
            if (res && res.success === false) {
                this._forgetChat();
                if (typeof opts.fallback === "function") { opts.fallback(); return; }
                this.renderEmpty();
                return;
            }
            const data = res && res.data;
            const messages = (data && data.messages && data.messages.data) ? data.messages.data : [];
            this.chatId = id;
            this._rememberChat();               // persist so a close/reopen keeps this session
            this.pendingImages = [];
            this.renderAttachments();
            this.thread.innerHTML = "";
            // Tool-call / tool-result turns are persisted as placeholder messages
            // ("Tool call" / "Tool result", metadata.message_type). Rendering each
            // as its own bubble floods a reloaded chat with empty rows — so FOLD a
            // run of them into ONE collapsed "N steps" group (same affordance the
            // live stream uses), keeping only the real user/assistant messages as
            // bubbles. Internal swarm-lane briefs are hidden too.
            let toolRun = 0;
            const flushToolRun = () => {
                if (toolRun > 0) { this.addHistoryToolGroup(toolRun); toolRun = 0; }
            };
            messages.forEach((m) => {
                const mt = m.metadata && m.metadata.message_type;
                if (mt === "tool_call" || mt === "tool_result") {
                    // Count tool CALLS as the step count (each call has one result).
                    if (mt === "tool_call") { toolRun++; }
                    return;
                }
                // Hide swarm-internal lane briefs (not something the user wrote).
                const isSwarmBrief = m.role === "user" && typeof m.content === "string"
                    && (m.content.indexOf("[Swarm lane") === 0 || (m.metadata && m.metadata.swarm));
                if (isSwarmBrief) { return; }
                flushToolRun();
                if (m.role === "user" || m.role === "assistant") {
                    this.addMessage(m.role, m.content);
                }
            });
            flushToolRun();
            if (!messages.length) { this.renderEmpty(); }
            this.closeHistory();
            if (!opts.silent) { this.input.focus(); }
        }).catch(() => {
            // A remembered chat may have been deleted — fall back rather than error.
            if (typeof opts.fallback === "function") { opts.fallback(); return; }
            if (!opts.silent) { mw.notification && mw.notification.error(mw.lang("Could not load chat")); }
        });
    }

    // --- Session persistence (task-2026-09-24) -----------------------------
    // Closing the AI panel used to lose the current chat: a fresh MwAiConversation
    // starts with chatId=null and shows an empty thread. Remember the last-used
    // chat id in localStorage and, on (re)open, reload it so the history is still
    // there. If the user hasn't been in a chat yet, fall back to their most recent
    // one; New chat clears the memory so it doesn't snap back to the old thread.
    _chatKey() {
        let uid = "";
        try { uid = (mw.settings && (mw.settings.user_id || mw.settings.logged_user_id)) || ""; } catch (e) {}
        return "mw_ai_last_chat" + (uid ? "_" + uid : "");
    }

    _rememberChat(id) {
        if (id) { this.chatId = id; }
        try { if (this.chatId) { localStorage.setItem(this._chatKey(), String(this.chatId)); } } catch (e) {}
    }

    _forgetChat() {
        try { localStorage.removeItem(this._chatKey()); } catch (e) {}
    }

    restoreSession() {
        let saved = null;
        try { saved = localStorage.getItem(this._chatKey()); } catch (e) {}
        const id = saved ? parseInt(saved, 10) : 0;
        if (id) {
            this.loadChat(id, { silent: true, fallback: () => this.loadLatestChat() });
            return;
        }
        this.loadLatestChat();
    }

    loadLatestChat() {
        const url = mw.settings.site_url + "api/ai/user-chats";
        $.get(url).then((res) => {
            const list = (res && res.data && res.data.data) ? res.data.data : [];
            if (list.length && list[0] && list[0].id) {
                this.loadChat(list[0].id, { silent: true });
            }
        }).catch(() => {});
    }
}
