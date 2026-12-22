<template>
    <div v-if="showModal" style="visibility: hidden; position: absolute; width: 1px; height: 1px;"></div>

    <!-- task-2026-06-13-letele2 — NO Teleport needed (position:fixed modal). The old
         teleport worked around a slide-panel transform:translateX(0) trap that is now
         fixed (control-box.scss active→none); #live-edit-app has no transform ancestor
         in any mode (canvas/control-boxes are siblings). See ListLayouts.vue for the
         full rationale. Don't add an ancestor transform on #live-edit-app's chain. -->
    <div v-if="false && showModal" v-on:click="hideModal" class="mw-le-overlay active"></div>

    <Transition
        enter-active-class="animate__animated animate__zoomIn"
        leave-active-class="animate__animated animate__zoomOut"
    >
        <div v-if="showModal"
             class=" mw-setup-wizard-modal active"
             style="animation-duration: .3s;"
             id="mw-setup-wizard-dialog"
             role="dialog"
             aria-labelledby="mw-setup-wizard-title"
        >
            <!-- Wizard Header -->
            <div class="mw-setup-wizard-header">
                <div class="mw-setup-wizard-titlebar">
                    <div class="mw-setup-wizard-heading">
                        <h3 id="mw-setup-wizard-title" class="mw-setup-wizard-title">
                            <Lang>Setup Wizard</Lang>
                        </h3>
                        <span class="mw-setup-wizard-step-count">
                            Step {{ currentStep + 1 }} of {{ steps.length }}
                        </span>
                    </div>

                    <!-- Close Button -->
                    <button
                        type="button"
                        class="mw-le-dialog-close-btn mw-setup-wizard-close"
                        @click="hideModal"
                        aria-label="Close"
                    >
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24"
                             fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                             stroke-linejoin="round" aria-hidden="true">
                            <line x1="18" y1="6" x2="6" y2="18"></line>
                            <line x1="6" y1="6" x2="18" y2="18"></line>
                        </svg>
                    </button>
                </div>

                <!-- Progress -->
                <div class="mw-progress-container">
                    <!-- Step Indicators -->
                    <div class="mw-step-indicators">
                        <div
                            v-for="(step, index) in steps"
                            :key="index"
                            class="mw-step-indicator"
                            :class="{
                                'active': currentStep === index,
                                'completed': completedSteps.has(index) && currentStep !== index
                            }"
                            role="button"
                            tabindex="0"
                            :aria-current="currentStep === index ? 'step' : null"
                            @click="navigateToStep(index)"
                            @keydown.enter.prevent="navigateToStep(index)"
                            @keydown.space.prevent="navigateToStep(index)"
                        >
                            <div class="step-circle">
                                <span v-if="completedSteps.has(index) && currentStep !== index" class="step-check">✓</span>
                                <span v-else>{{ index + 1 }}</span>
                            </div>
                            <div class="step-label">{{ step.title }}</div>
                        </div>
                    </div>

                    <!-- Current Step Info (Mobile Only) -->
                    <div class="mw-current-step-info">
                        <span class="step-counter">{{ currentStep + 1 }} of {{ steps.length }}</span>
                        <span class="step-name">{{ steps[currentStep].title }}</span>
                    </div>
                </div>

                <!-- Progress Bar Track (slim bar pinned to the header's bottom edge) -->
                <div class="mw-progress-track">
                    <div
                        class="mw-progress-fill"
                        :style="{ width: progressPercentage + '%' }"
                    ></div>
                </div>
            </div>

            <!-- Wizard Content -->
            <div class="mw-setup-wizard-content">
                <!-- Website Info Step -->
                <div v-show="currentStep === 0" class="wizard-step-content">
                    <h4 class="wizard-step-title">Website Information</h4>
                    <p class="wizard-step-description">Tell us about your website. You can change this later.</p>
                    <div class="wizard-step-body">
                        <SetupWizardSiteInfo
                            @ai-request-start="handleAIRequestStart"
                            @ai-request-end="handleAIRequestEnd"
                            @form-submit-result="handleFormSubmitResult"
                            @exposeQuickEdit="getQuickEdit"
                        ></SetupWizardSiteInfo>
                    </div>
                </div>

                <!-- Full Styles Step -->
                <div v-show="currentStep === 1" class="wizard-step-content">
                    <h4 class="wizard-step-title">Styles</h4>
                    <p class="wizard-step-description">Pick an overall look. It applies to the preview right away.</p>
                    <div class="wizard-step-body">
                        <TemplateSettings setting="predefined-styles/full-styles"></TemplateSettings>
                    </div>
                </div>

                <!-- Colors Step -->
                <div v-show="currentStep === 2" class="wizard-step-content">
                    <h4 class="wizard-step-title">Colors</h4>
                    <p class="wizard-step-description">Choose a color palette for your website.</p>
                    <div class="wizard-step-body">
                        <TemplateSettings setting="predefined-styles/website-colors"></TemplateSettings>
                    </div>
                </div>

                <!-- Buttons Step -->
                <div v-if="currentStep === 3" class="wizard-step-content">

                    <!-- This in on v-if because if colors change -->

                    <h4 class="wizard-step-title">Buttons</h4>
                    <p class="wizard-step-description">Choose how buttons look across your website.</p>
                    <div class="wizard-step-body">
                        <TemplateSettings setting="predefined-styles/button-styles"></TemplateSettings>
                    </div>
                </div>

                <!-- Fonts Step -->
                <div v-show="currentStep === 4" class="wizard-step-content">
                    <h4 class="wizard-step-title">Fonts</h4>
                    <p class="wizard-step-description">Choose the typography for headings and text.</p>
                    <div class="wizard-step-body">
                        <TemplateSettings setting="predefined-styles/text-styles"></TemplateSettings>
                    </div>
                </div>

            </div>

            <!-- Wizard Navigation: one sticky footer.
                 Previous (secondary) on the left; Skip/Complete (quiet) + Next (primary)
                 on the right. On the last step Complete Setup becomes the primary CTA. -->
            <div class="wizard-navigation">
                <button
                    v-if="currentStep > 0"
                    type="button"
                    @click="previousStep"
                    class="mw-wizard-btn mw-wizard-btn--secondary wizard-navigation-previous"
                >
                    Previous
                </button>

                <div class="wizard-navigation-end">
                    <button
                        type="button"
                        @click="completeWizard"
                        :class="[
                            'mw-wizard-btn',
                            'wizard-navigation-complete',
                            currentStep < steps.length - 1 ? 'mw-wizard-btn--quiet' : 'mw-wizard-btn--primary'
                        ]"
                    >
                        {{ (completedSteps.size > 0 || currentStep === steps.length - 1) ? 'Complete Setup' : 'Skip Setup' }}
                    </button>

                    <button
                        v-if="currentStep < steps.length - 1"
                        type="button"
                        @click="nextStep"
                        class="mw-wizard-btn mw-wizard-btn--primary wizard-navigation-next"
                        :disabled="isAIProcessing"
                    >
                        <span v-if="isAIProcessing">AI Processing...</span>
                        <span v-else> {{ getNextButtonText() }}</span>
                    </button>
                </div>
            </div>
        </div>
    </Transition>

    <div v-if="showModal" v-on:click="hideModal" class="mw-le-dialog-close active"></div>
</template>

<style>
/* ==========================================================================
   Setup Wizard — right-docked panel (Live Edit)
   Layout: header (title + stepper) / scrolling content / sticky footer.
   This block is intentionally unscoped, so html.dark ancestors match as-is.
   ========================================================================== */

/* Panel width token. Declared on <html> so the canvas holder can clear the
   panel through the shared --sidebar-end-size contract (desktop only; the
   mobile :root rule keeps its own 100vw value). */
html.mw-setup-wizard-document {
    --mw-setup-wizard-width: clamp(420px, 34vw, 520px);
}

@media (min-width: 768px) {
    html.mw-setup-wizard-document {
        --sidebar-end-size: var(--mw-setup-wizard-width);
    }
}

.mw-setup-wizard-modal {
    --mw-wiz-primary: #0d6efd;
    --mw-wiz-primary-hover: #0b5ed7;
    --mw-wiz-primary-soft: rgba(13, 110, 253, 0.12);
    --mw-wiz-bg: #ffffff;
    --mw-wiz-surface: #f8fafc;
    --mw-wiz-raised: #ffffff;
    --mw-wiz-border: #e5e7eb;
    --mw-wiz-text: #182433;
    --mw-wiz-muted: #667085;
    --mw-wiz-track: #e9ecef;
    --mw-wiz-pad-x: 24px;
    --dark-bg: #18181b;

    width: var(--mw-setup-wizard-width, 440px);
    max-width: 100vw !important;
    height: 100vh; /* dvh is not supported in older firefox */
    height: 100dvh;
    position: fixed !important;
    top: 0 !important;
    right: 0 !important;
    transform: none !important;
    margin: 0 !important;
    display: flex;
    flex-direction: column;
    z-index: 1050;
    box-sizing: border-box;
    background-color: var(--mw-wiz-bg);
    color: var(--mw-wiz-text);
    border-left: 1px solid var(--mw-wiz-border);
    box-shadow: -12px 0 32px rgba(16, 24, 40, 0.12);
}

html.dark .mw-setup-wizard-modal {
    --mw-wiz-primary-soft: rgba(13, 110, 253, 0.24);
    --mw-wiz-bg: #18181b;
    --mw-wiz-surface: #202024;
    --mw-wiz-raised: rgba(255, 255, 255, 0.12);
    --mw-wiz-border: rgba(255, 255, 255, 0.12);
    --mw-wiz-text: #f4f4f5;
    --mw-wiz-muted: #a1a1aa;
    --mw-wiz-track: rgba(255, 255, 255, 0.14);
    box-shadow: -12px 0 32px rgba(0, 0, 0, 0.5);
}

/* Wizard Header */
.mw-setup-wizard-header {
    flex: 0 0 auto;
    position: relative;
    padding: 12px var(--mw-wiz-pad-x) 0;
    background: var(--mw-wiz-bg);
    border-bottom: 1px solid var(--mw-wiz-border);
}

.mw-setup-wizard-titlebar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    min-height: 44px;
}

.mw-setup-wizard-heading {
    display: flex;
    align-items: baseline;
    flex-wrap: wrap;
    gap: 4px 12px;
    min-width: 0;
}

.mw-setup-wizard-modal .mw-setup-wizard-title {
    margin: 0;
    font-size: 18px;
    line-height: 1.3;
    font-weight: 600;
    color: var(--mw-wiz-text);
}

.mw-setup-wizard-step-count {
    font-size: 13px;
    line-height: 1.3;
    color: var(--mw-wiz-muted);
    white-space: nowrap;
}

.mw-setup-wizard-modal .mw-setup-wizard-close {
    flex: 0 0 auto;
    width: 44px;
    height: 44px;
    margin-right: -12px;
    padding: 0;
    border: none;
    border-radius: 8px;
    background: none;
    color: var(--mw-wiz-muted);
    cursor: pointer;
    transition: background-color 0.15s ease, color 0.15s ease;
}

.mw-setup-wizard-modal .mw-setup-wizard-close:hover {
    background: var(--mw-wiz-surface);
    color: var(--mw-wiz-text);
}

.mw-setup-wizard-modal .mw-setup-wizard-close:focus-visible,
.mw-setup-wizard-modal .mw-step-indicator:focus-visible,
.mw-setup-wizard-modal .mw-wizard-btn:focus-visible {
    outline: 2px solid var(--mw-wiz-primary);
    outline-offset: 2px;
}

/* Progress */
.mw-setup-wizard-modal .mw-progress-container {
    width: 100%;
    margin: 0;
    padding: 12px 0 16px;
}

.mw-setup-wizard-modal .mw-progress-track {
    position: absolute;
    left: 0;
    right: 0;
    bottom: -1px;
    height: 3px;
    margin: 0;
    background-color: var(--mw-wiz-track);
    border-radius: 0;
    overflow: hidden;
}

.mw-setup-wizard-modal .mw-progress-fill {
    height: 100%;
    background: var(--mw-wiz-primary);
    border-radius: 0 3px 3px 0;
    transition: width 0.4s ease;
}

/* Step Indicators — numbered circles joined by a connector line */
.mw-setup-wizard-modal .mw-step-indicators {
    display: flex;
    align-items: flex-start;
    margin: 0 -8px;
    padding: 0;
}

.mw-setup-wizard-modal .mw-step-indicator {
    position: relative;
    flex: 1 1 0;
    min-width: 0;
    min-height: 44px;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
    padding: 2px 2px 0;
    border-radius: 8px;
    cursor: pointer;
}

/* connector from the previous circle to this one */
.mw-setup-wizard-modal .mw-step-indicator::before {
    content: '';
    position: absolute;
    top: 16px; /* 2px padding + half of the 30px circle - 1px */
    left: calc(-50% + 21px);
    right: calc(50% + 21px);
    height: 2px;
    border-radius: 2px;
    background: var(--mw-wiz-track);
    transition: background-color 0.3s ease;
}

.mw-setup-wizard-modal .mw-step-indicator:first-child::before {
    display: none;
}

.mw-setup-wizard-modal .mw-step-indicator.active::before,
.mw-setup-wizard-modal .mw-step-indicator.completed::before {
    background: var(--mw-wiz-primary);
}

.mw-setup-wizard-modal .step-circle {
    position: relative;
    flex: 0 0 auto;
    width: 30px;
    height: 30px;
    margin: 0;
    border-radius: 50%;
    border: 2px solid var(--mw-wiz-track);
    background: var(--mw-wiz-bg);
    color: var(--mw-wiz-muted);
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 600;
    font-size: 13px;
    line-height: 1;
    box-sizing: border-box;
    transition: background-color 0.2s ease, border-color 0.2s ease, color 0.2s ease, box-shadow 0.2s ease;
}

.mw-setup-wizard-modal .step-label {
    max-width: 100%;
    padding: 0 2px;
    font-size: 12px;
    line-height: 1.3;
    font-weight: 500;
    color: var(--mw-wiz-muted);
    text-align: center;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    transition: color 0.2s ease;
}

.mw-setup-wizard-modal .mw-step-indicator.active .step-circle {
    background: var(--mw-wiz-primary);
    border-color: var(--mw-wiz-primary);
    color: #ffffff;
    box-shadow: 0 0 0 4px var(--mw-wiz-primary-soft);
}

.mw-setup-wizard-modal .mw-step-indicator.active .step-label {
    color: var(--mw-wiz-text);
    font-weight: 600;
}

.mw-setup-wizard-modal .mw-step-indicator.completed .step-circle {
    background: var(--mw-wiz-primary-soft);
    border-color: var(--mw-wiz-primary);
    color: var(--mw-wiz-primary);
}

html.dark .mw-setup-wizard-modal .mw-step-indicator.completed .step-circle {
    color: #9ec5fe;
}

.mw-setup-wizard-modal .mw-step-indicator.completed .step-label {
    color: var(--mw-wiz-text);
}

.mw-setup-wizard-modal .mw-step-indicator:hover:not(.active) .step-circle {
    border-color: var(--mw-wiz-primary);
    color: var(--mw-wiz-primary);
}

html.dark .mw-setup-wizard-modal .mw-step-indicator:hover:not(.active) .step-circle {
    color: #9ec5fe;
}

/* Current Step Info (only when the step labels are hidden, see below) */
.mw-setup-wizard-modal .mw-current-step-info {
    display: none;
    margin-top: 12px;
    padding: 0;
    background: none;
    text-align: center;
}

.mw-setup-wizard-modal .step-counter {
    margin-right: 8px;
    font-size: 13px;
    color: var(--mw-wiz-muted);
}

.mw-setup-wizard-modal .step-name {
    font-size: 15px;
    font-weight: 600;
    color: var(--mw-wiz-text);
}

/* Wizard Content — the only scrolling region */
.mw-setup-wizard-content {
    flex: 1 1 auto;
    min-height: 0;
    overflow-y: auto;
    overscroll-behavior: contain;
    padding: 24px var(--mw-wiz-pad-x) 32px;
}

.wizard-step-content {
    padding: 0;
}

.mw-setup-wizard-modal .wizard-step-title {
    margin: 0 0 4px;
    font-size: 20px;
    line-height: 1.3;
    font-weight: 600;
    color: var(--mw-wiz-text);
}

.mw-setup-wizard-modal .wizard-step-description {
    margin: 0 0 20px;
    font-size: 14px;
    line-height: 1.5;
    color: var(--mw-wiz-muted);
}

.mw-setup-wizard-modal .wizard-step-body {
    text-align: start;
}

/* Preset lists render inside an auto-height iframe: keep it flush and let the
   wizard content own the scrolling. */
.mw-setup-wizard-modal .wizard-step-body iframe.preview-iframe {
    display: block;
}

/* Color Preview */
.color-preview {
    width: 40px;
    height: 40px;
    border-radius: 4px;
    cursor: pointer;
    transition: transform 0.2s ease;
}

.color-preview:hover {
    transform: scale(1.1);
}

/* Wizard Navigation — single sticky footer, never overlaps the content */
.mw-setup-wizard-modal .wizard-navigation {
    flex: 0 0 auto;
    margin-top: 0;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 16px var(--mw-wiz-pad-x);
    padding-bottom: calc(16px + env(safe-area-inset-bottom, 0px));
    background: var(--mw-wiz-bg);
    border-top: 1px solid var(--mw-wiz-border);
}

.mw-setup-wizard-modal .wizard-navigation-end {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 8px;
    min-width: 0;
    margin-left: auto;
}

.mw-setup-wizard-modal .mw-wizard-btn {
    flex: 0 1 auto;
    min-height: 44px;
    min-width: 44px;
    padding: 10px 16px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    box-sizing: border-box;
    border: 1px solid transparent;
    border-radius: 8px;
    font-family: inherit;
    font-size: 14px;
    line-height: 1.3;
    font-weight: 600;
    text-align: center;
    cursor: pointer;
    transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
}

.mw-setup-wizard-modal .mw-wizard-btn--primary {
    background: var(--mw-wiz-primary);
    border-color: var(--mw-wiz-primary);
    color: #ffffff;
}

.mw-setup-wizard-modal .mw-wizard-btn--primary:hover:not(:disabled) {
    background: var(--mw-wiz-primary-hover);
    border-color: var(--mw-wiz-primary-hover);
}

.mw-setup-wizard-modal .mw-wizard-btn--secondary {
    background: var(--mw-wiz-bg);
    border-color: var(--mw-wiz-border);
    color: var(--mw-wiz-text);
}

.mw-setup-wizard-modal .mw-wizard-btn--secondary:hover:not(:disabled) {
    background: var(--mw-wiz-surface);
}

.mw-setup-wizard-modal .mw-wizard-btn--quiet {
    padding-left: 12px;
    padding-right: 12px;
    background: transparent;
    color: var(--mw-wiz-muted);
    font-weight: 500;
}

.mw-setup-wizard-modal .mw-wizard-btn--quiet:hover:not(:disabled) {
    background: var(--mw-wiz-surface);
    color: var(--mw-wiz-text);
}

.mw-setup-wizard-modal .mw-wizard-btn:disabled {
    opacity: 0.6;
    cursor: not-allowed;
}

/* Font Section (adapted from original) */
.mw-setup-wizard-content .col-md-4 {
    border-right: 1px solid #eee;
    height: 400px;
    overflow-y: auto;
    padding: 15px;
}

.mw-setup-wizard-content .col-md-8 {
    height: 400px;
    overflow-y: auto;
    padding: 15px;
}

/* Form styling improvements */
.form-label {
    font-weight: 500;
    margin-bottom: 0.5rem;

}

.form-control:focus {
    border-color: #0d6efd;
    box-shadow: 0 0 0 0.2rem rgba(0, 123, 255, 0.25);
}

/* Responsive adjustments */
@media (max-width: 767px) {
    /* Full-screen sheet on phones */
    .mw-setup-wizard-modal {
        --mw-wiz-pad-x: 16px;
        width: 100vw;
        border-left: none;
    }

    .mw-setup-wizard-content {
        padding-top: 20px;
        padding-bottom: 24px;
    }
}

@media (max-width: 480px) {
    /* Extra small screens — circles only, the current step is named below */
    .mw-setup-wizard-modal .step-label {
        display: none;
    }

    .mw-setup-wizard-modal .mw-current-step-info {
        display: block;
    }

    .mw-setup-wizard-step-count {
        display: none;
    }

    /* Keep one row: Previous | Skip | Next, each sharing the width */
    .mw-setup-wizard-modal .wizard-navigation {
        gap: 8px;
    }

    .mw-setup-wizard-modal .mw-wizard-btn {
        padding-left: 12px;
        padding-right: 12px;
    }
}

/* Legacy font modal support */
.mw-font-picker-modal-wrapper {
    height: 100%;
    overflow: hidden;
}

/* Compact pagination styles */
.pagination-sm .page-link {
    padding: 0.25rem 0.5rem;
    font-size: 0.875rem;
    min-width: 32px;
    text-align: center;
}

html.mw-setup-wizard-document #live-editor-frame {
    transform: scale(.75);
    width: 133.333%;
    height: 133.333%;
    transform-origin: center top;
    transition: .4s;
}

#wizard-ai-chat .edit-fields-container {
    display: none !important;
}

/* AI Trigger Button Styling */
.wizard-step-content .btn-outline-primary {
    border-color: #0d6efd;
    color: #0d6efd;
    transition: all 0.3s ease;
}

.wizard-step-content .btn-outline-primary:hover {
    background-color: #0d6efd;
    color: white;
    transform: translateY(-1px);
    box-shadow: 0 4px 8px rgba(0, 123, 255, 0.3);
}
</style>

<script>
import TemplateSettings from "../RightSidebar/TemplateSettings/TemplateSettings.vue";
import SetupWizardSiteInfo from "./SetupWizardSiteInfo.vue";
import * as api from "../../../api-core/services/services/preview.service.js";

export default {
    name: 'SetupWizard',
    components: {
        TemplateSettings,
        SetupWizardSiteInfo,
    },

    mounted() {
        const instance = this;        // Initialize setup wizard listener
        mw.app.on('showSetupWizard', (params) => {
            const prompt = (params?.prompt || '').trim();
            this.prompt = prompt;
            this.params = params;
            this.openModal();

        });

        mw.app.on('hideSetupWizard', () => {
            this.hideModal();
        });



         const isDark = mw.top().app.theme.isDark();
        document.querySelectorAll('iframe.preview-iframe[srcdoc]')
            .forEach(frame => frame.contentDocument.documentElement.classList[isDark ? 'add' : 'remove']('dark'))

        mw.top().app.theme.on('change', () => {
            const isDark = mw.top().app.theme.isDark();

            document.querySelectorAll('iframe.preview-iframe[srcdoc]')
            .forEach(frame => frame.contentDocument.documentElement.classList[isDark ? 'add' : 'remove']('dark'))

        })



    },

    data() {
        return {
            showModal: false,
            currentStep: 0,
            steps: [
                {title: 'Website Info', key: 'websiteInfo'},
                {title: 'Styles', key: 'styles'},
                {title: 'Colors', key: 'colors'},
                {title: 'Buttons', key: 'buttons'},
                {title: 'Fonts', key: 'fonts'}
            ],
            params: null,
            prompt: '',
            isAIProcessing: false,
            completedSteps: new Set(),

        }
    },

    computed: {
        progressPercentage() {
            return ((this.currentStep + 1) / this.steps.length) * 100;
        }
    },

    methods: {
        getNextButtonText() {
            if (this.currentStep < this.steps.length - 1) {
                const nextStep = this.steps[this.currentStep + 1];
                switch (nextStep.key) {
                    case 'styles':
                        return 'Select Styles';
                    case 'colors':
                        return 'Select Colors';
                    case 'buttons':
                        return 'Select Buttons';
                    case 'fonts':
                        return 'Select Fonts';
                    default:
                        return 'Next';
                }
            }
            return 'Next';
        },


        getQuickEdit(quickEditInstance) {
            console.log(quickEditInstance)

            if(this.prompt) {
                quickEditInstance.aiChatForm.area.value = this.prompt;
                quickEditInstance.ai(this.prompt);
            }
        },
        pagePreviewToggle: () => {
            //toggle  class to the body 'wizard-preview'

            document.body.classList.toggle('wizard-preview');

            api.pagePreviewToggle()
        },        // Wizard navigation methods
        nextStep() {


            /*
            if (this.currentStep === 0) {


                if(!this.isAIProcessing) {
                     this.triggerSiteInfoFormSubmit();
                }


                return;
            }*/


            if (this.currentStep < this.steps.length - 1) {
                this.completedSteps.add(this.currentStep);
                this.currentStep++;
            }
        },

        previousStep() {
            if (this.currentStep > 0) {
                this.currentStep--;
            }
        },

        navigateToStep(stepIndex) {
            // Allow navigation to any step
            if (stepIndex >= 0 && stepIndex < this.steps.length) {
                this.currentStep = stepIndex;
            }
        },

        // Handle form submit result from SiteInfo component
        handleFormSubmitResult(canAdvance) {


            // If form submission allows advancement and we're on step 0, advance to next step
            if (!canAdvance && this.currentStep === 0) {

                if (this.currentStep < this.steps.length - 1) {

                    this.currentStep++;
                }
            }
        },// AI request handlers
        handleAIRequestStart() {
            this.isAIProcessing = true;
        },

        handleAIRequestEnd() {
            this.isAIProcessing = false;
            this.completedSteps.add(0);
            // Auto-advance to next step after AI completes
            setTimeout(() => {
                this.nextStep();
            }, 1000); // Small delay to show completion
        },        // Trigger form submit in SiteInfo component
        triggerSiteInfoFormSubmit() {
            // Fallback to custom window event
            const event = new CustomEvent('setupWizard.triggerFormSubmit', {
                detail: {step: this.currentStep}
            });
            window.dispatchEvent(event);
        },

        completeWizard() {

            const event = new CustomEvent('setupWizard.complete', {
                detail: {step: this.currentStep, completed: true}

            });

            var canvasWindow = mw.app.canvas.getWindow();
            if(canvasWindow.mw && typeof canvasWindow.mw.drag === 'undefined'){
                btn.classList.remove('btn-loading');
                btn.disabled = false;
                mw.notification.error('Something went wrong with saving the page.',7500);
                return;
            }
            var saved = canvasWindow.mw.drag.save()


            this.hideModal();
        },

        openModal() {
            this.showModal = true;
            this.currentStep = 0;
            this.completedSteps = new Set();
            this.pagePreviewToggle();
            mw.top().doc.documentElement.classList.add('mw-setup-wizard-document');
            mw.top().doc.documentElement.classList.add('live-edit-gui-editor-opened');
            mw.top().controlBox.hideAll()

        },

        hideModal() {
            this.showModal = false;
            this.params = null;
            this.pagePreviewToggle();
            mw.top().doc.documentElement.classList.remove('mw-setup-wizard-document');
            if (!mw.top().controlBox.hasOpened('right')) {
                mw.top().doc.documentElement.classList.remove('live-edit-gui-editor-opened');
            }

        }
    }
}
</script>
