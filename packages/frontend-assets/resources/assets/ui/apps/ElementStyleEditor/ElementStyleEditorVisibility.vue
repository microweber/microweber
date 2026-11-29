<template>

    <div class="d-flex">
        <svg class="mw-ese-vis-icon" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none"
             stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/>
            <circle cx="12" cy="12" r="3"/>
        </svg>

        <span class="mw-admin-action-links mw-adm-liveedit-tabs ms-3" :class="{'active': showVisibility }">
            Visibility
        </span>
    </div>

    <!-- @click.stop keeps toggle clicks from bubbling to the wrapper's
         @click="toggleVisibility" (same pattern as the other sections). -->
    <div v-if="showVisibility" @click.stop>
        <div class="mw-ese-visibility">
            <div class="mw-ese-visibility__row" v-for="d in devices" :key="d.key">
                <label class="live-edit-label">{{ d.label }}</label>
                <!-- Horizontal, colour-coded toggle switch: green = visible,
                     gray = hidden (replaces the square eye-icon button). -->
                <button
                    type="button"
                    class="mw-ese-vis-switch"
                    :class="{ 'is-on': visible[d.key] }"
                    role="switch"
                    :aria-checked="visible[d.key] ? 'true' : 'false'"
                    :aria-label="(visible[d.key] ? 'Visible on ' : 'Hidden on ') + d.label"
                    :title="(visible[d.key] ? 'Visible on ' : 'Hidden on ') + d.label"
                    @click="toggleDevice(d.key)">
                    <span class="mw-ese-vis-switch__knob"></span>
                </button>
            </div>
        </div>
    </div>

</template>


<script>
export default {
    data() {
        return {
            showVisibility: false,
            activeNode: null,
            // Per-device hide classes (defined in default.css so they apply on
            // the live site too). "visible" = class NOT present.
            devices: [
                { key: 'desktop', label: 'Desktop', cls: 'mw-visibility-hide-desktop' },
                { key: 'tablet', label: 'Tablet', cls: 'mw-visibility-hide-tablet' },
                { key: 'mobile', label: 'Mobile', cls: 'mw-visibility-hide-mobile' },
            ],
            visible: { desktop: true, tablet: true, mobile: true },
        };
    },

    methods: {
        toggleVisibility() {
            this.showVisibility = !this.showVisibility;
            this.emitter.emit('element-style-editor-show', 'visibility');
        },

        populate(node) {
            if (!node || node.nodeType !== 1) return;
            this.activeNode = node;
            this.devices.forEach((d) => {
                this.visible[d.key] = !node.classList.contains(d.cls);
            });
        },

        toggleDevice(key) {
            const d = this.devices.find((x) => x.key === key);
            if (!d || !this.activeNode) return;
            const nowVisible = !this.visible[key];
            this.visible[key] = nowVisible;
            if (nowVisible) {
                this.activeNode.classList.remove(d.cls);
            } else {
                this.activeNode.classList.add(d.cls);
            }
            try {
                mw.top().app.registerChange(this.activeNode);
            } catch (e) { /* live-edit not ready */ }
        },
    },

    mounted() {
        // Close this section when another one opens (same contract as siblings).
        this.emitter.on('element-style-editor-show', (which) => {
            if (which !== 'visibility') {
                this.showVisibility = false;
            }
        });
        if (this.$root.selectedElement) {
            this.populate(this.$root.selectedElement);
        }
    },

    watch: {
        '$root.selectedElement': {
            handler(el) {
                if (el) this.populate(el);
            },
            deep: true,
        },
    },
};
</script>
