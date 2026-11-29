<template>
    <div v-if="showModal" style="visibility: hidden; position: absolute; width: 1px; height: 1px;"></div>

    <!-- task-2026-06-13-letele2 — NO Teleport needed (position:fixed modal). The old
         teleport worked around a slide-panel transform:translateX(0) trap that is now
         fixed (control-box.scss active→none); #live-edit-app has no transform ancestor
         in any mode (canvas/control-boxes are siblings). See ListLayouts.vue for the
         full rationale. Don't add an ancestor transform on #live-edit-app's chain. -->
    <div v-if="showModal" v-on:click="showModal = false" class="mw-le-overlay active"></div>

    <Transition
        enter-active-class="animate__animated animate__zoomIn"
        leave-active-class="animate__animated animate__zoomOut"
    >
        <div v-if="showModal"
             class="mw-le-dialog-block mw-font-modal active"
             style="animation-duration: .3s;"
             role="dialog" aria-modal="true" aria-labelledby="mw-fontmgr-title"
        >
            <!-- Header -->
            <header class="mw-fontmgr-head">
                <h2 id="mw-fontmgr-title" class="mw-fontmgr-title">Fonts</h2>
                <button
                    type="button"
                    class="mw-fontmgr-close"
                    @click="showModal = false"
                    aria-label="Close"
                >
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                </button>
            </header>

            <div class="mw-fontmgr-body">
                <!-- Sidebar: search + categories -->
                <aside class="mw-fontmgr-sidebar">
                    <div class="mw-fontmgr-search">
                        <svg class="mw-fontmgr-search-ico" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                        <input
                            v-model="filterKeyword"
                            type="search"
                            class="mw-fontmgr-search-input"
                            :aria-label="'Search fonts'"
                            placeholder="Search fonts…"
                        />
                    </div>

                    <nav class="mw-fontmgr-cats" aria-label="Font categories">
                        <button
                            v-for="(categoryName, categoryKey) in categories"
                            :key="categoryKey"
                            type="button"
                            @click="filterCategorySubmit(categoryKey)"
                            class="mw-fontmgr-cat"
                            :class="{'is-active': categoryKey === filterCategory}"
                            :aria-pressed="categoryKey === filterCategory"
                        >
                            {{ categoryName }}
                        </button>
                    </nav>
                </aside>

                <!-- Font list -->
                <section class="mw-fontmgr-list">
                    <template v-if="fontsLoaded">
                        <div class="mw-fontmgr-rows">
                            <div v-for="font in fontsFiltered" :key="font.family" class="mw-fontmgr-row">
                                <button type="button" class="mw-fontmgr-row-name"
                                        :style="{ fontFamily: `'${font.family}', sans-serif` }"
                                        @click="selectFont(font.family)"
                                        :title="'Use ' + font.family">
                                    {{ font.family }}
                                </button>
                                <button type="button" class="mw-fontmgr-star"
                                        :class="{ 'is-fav': isFavorite(font.family) }"
                                        @click.stop="isFavorite(font.family) ? removeFavorite(font.family) : addFavorite(font.family)"
                                        :aria-label="isFavorite(font.family) ? 'Remove from favorites' : 'Add to favorites'"
                                        :aria-pressed="isFavorite(font.family)">
                                    <svg v-if="isFavorite(font.family)" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M22 10.1c.1-.5-.3-1.1-.8-1.1l-5.7-.8L12.9 3c-.1-.2-.2-.3-.4-.4c-.5-.3-1.1-.1-1.4.4L8.6 8.2L2.9 9c-.3 0-.5.1-.6.3c-.4.4-.4 1 0 1.4l4.1 4l-1 5.7c0 .2 0 .4.1.6c.3.5.9.7 1.4.4l5.1-2.7l5.1 2.7c.1.1.3.1.5.1h.2c.5-.1.9-.6.8-1.2l-1-5.7l4.1-4c.2-.1.3-.3.3-.5z"/></svg>
                                    <svg v-else xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
                                </button>
                            </div>
                        </div>

                        <div v-if="fontsFiltered.length === 0" class="mw-fontmgr-empty">
                            No fonts found matching your criteria.
                        </div>

                        <!-- Pagination -->
                        <nav v-if="totalPages > 1" class="mw-fontmgr-pager" aria-label="Font pagination">
                            <button class="mw-fontmgr-page mw-fontmgr-page--nav" @click="changePage(currentPage - 1)" :disabled="currentPage === 1" aria-label="Previous page">‹</button>
                            <button v-if="getVisiblePages()[0] > 1" class="mw-fontmgr-page" @click="changePage(1)">1</button>
                            <span v-if="getVisiblePages()[0] > 2" class="mw-fontmgr-page-gap">…</span>
                            <button v-for="page in getVisiblePages()" :key="page" class="mw-fontmgr-page"
                                    :class="{ 'is-active': page === currentPage }" @click="changePage(page)">{{ page }}</button>
                            <span v-if="getVisiblePages()[getVisiblePages().length-1] < totalPages - 1" class="mw-fontmgr-page-gap">…</span>
                            <button v-if="getVisiblePages()[getVisiblePages().length-1] < totalPages" class="mw-fontmgr-page" @click="changePage(totalPages)">{{ totalPages }}</button>
                            <button class="mw-fontmgr-page mw-fontmgr-page--nav" @click="changePage(currentPage + 1)" :disabled="currentPage === totalPages" aria-label="Next page">›</button>
                        </nav>
                    </template>

                    <div v-else class="mw-fontmgr-loading">
                        <span class="mw-fontmgr-spinner" aria-hidden="true"></span>
                        <span class="visually-hidden">Loading…</span>
                    </div>
                </section>
            </div>
        </div>
    </Transition>

    <div v-if="showModal" v-on:click="showModal = false" class="mw-le-dialog-close active"></div>
</template>

<style>
/* ── Fonts Manager modal (task-2026-11-29 redesign) ───────────────────────────
   Flat, modern, theme-aware. Light defaults + dark overrides for the live-edit
   dark theme (html.dark / html[data-mw-theme="dark"]). Tokens kept inline as
   literals so it renders consistently regardless of which bundle loads it. */
.mw-font-modal {
    --fm-surface: #ffffff;
    --fm-surface-2: #f6f7f9;
    --fm-border: #e6e8ec;
    --fm-text: #182433;
    --fm-text-muted: #6b7280;
    --fm-accent: #182433;
    --fm-hover: rgba(24, 36, 51, 0.05);
    --fm-star: #f5a623;

    max-width: 940px !important;
    max-height: 620px !important;
    width: 92% !important;
    height: 80vh;
    position: fixed !important;
    top: 50% !important;
    left: 50% !important;
    transform: translate(-50%, -50%) !important;
    margin: 0 !important;
    padding: 0 !important;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    background: var(--fm-surface);
    color: var(--fm-text);
    border-radius: 14px;
    box-shadow: 0 24px 60px -12px rgba(0, 0, 0, 0.4), 0 8px 20px -8px rgba(0, 0, 0, 0.25);
}
:is(html.dark, html[data-mw-theme="dark"]) .mw-font-modal {
    --fm-surface: #171c26;
    --fm-surface-2: #1e2430;
    --fm-border: rgba(255, 255, 255, 0.10);
    --fm-text: #e8eaed;
    --fm-text-muted: #9aa3af;
    --fm-accent: #e8eaed;
    --fm-hover: rgba(255, 255, 255, 0.06);
}

/* Header */
.mw-fontmgr-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 16px 20px;
    border-bottom: 1px solid var(--fm-border);
    flex: 0 0 auto;
}
.mw-fontmgr-title {
    margin: 0;
    font-size: 16px;
    font-weight: 600;
    color: var(--fm-text);
}
.mw-fontmgr-close {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 32px;
    height: 32px;
    border: none;
    border-radius: 8px;
    background: transparent;
    color: var(--fm-text-muted);
    cursor: pointer;
    transition: background 0.15s ease, color 0.15s ease;
}
.mw-fontmgr-close:hover { background: var(--fm-hover); color: var(--fm-text); }

/* Body: sidebar + list */
.mw-fontmgr-body {
    display: flex;
    flex: 1 1 auto;
    min-height: 0;
}
.mw-fontmgr-sidebar {
    flex: 0 0 220px;
    border-right: 1px solid var(--fm-border);
    padding: 16px;
    display: flex;
    flex-direction: column;
    gap: 14px;
    overflow-y: auto;
}

/* Search */
.mw-fontmgr-search {
    position: relative;
    display: flex;
    align-items: center;
}
.mw-fontmgr-search-ico {
    position: absolute;
    left: 10px;
    color: var(--fm-text-muted);
    pointer-events: none;
}
.mw-fontmgr-search-input {
    width: 100%;
    height: 36px;
    padding: 0 10px 0 32px;
    border: 1px solid var(--fm-border);
    border-radius: 8px;
    background: var(--fm-surface-2);
    color: var(--fm-text);
    font-size: 13px;
    outline: none;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
}
.mw-fontmgr-search-input:focus {
    border-color: var(--fm-accent);
    box-shadow: 0 0 0 3px var(--fm-hover);
}
.mw-fontmgr-search-input::placeholder { color: var(--fm-text-muted); }

/* Category list */
.mw-fontmgr-cats {
    display: flex;
    flex-direction: column;
    gap: 2px;
}
.mw-fontmgr-cat {
    display: block;
    width: 100%;
    text-align: left;
    padding: 8px 12px;
    border: none;
    border-radius: 8px;
    background: transparent;
    color: var(--fm-text-muted);
    font-size: 13px;
    font-weight: 500;
    cursor: pointer;
    transition: background 0.12s ease, color 0.12s ease;
}
.mw-fontmgr-cat:hover { background: var(--fm-hover); color: var(--fm-text); }
.mw-fontmgr-cat.is-active {
    background: var(--fm-accent);
    color: var(--fm-surface);
    font-weight: 600;
}

/* Font list */
.mw-fontmgr-list {
    flex: 1 1 auto;
    min-width: 0;
    display: flex;
    flex-direction: column;
    overflow: hidden;
}
.mw-fontmgr-rows {
    flex: 1 1 auto;
    overflow-y: auto;
    padding: 8px 10px;
}
.mw-fontmgr-row {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 2px 6px;
    border-radius: 8px;
    transition: background 0.1s ease;
}
.mw-fontmgr-row:hover { background: var(--fm-hover); }
.mw-fontmgr-row-name {
    flex: 1 1 auto;
    min-width: 0;
    text-align: left;
    padding: 9px 8px;
    border: none;
    background: transparent;
    color: var(--fm-text);
    font-size: 19px;
    line-height: 1.3;
    cursor: pointer;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.mw-fontmgr-star {
    flex: 0 0 auto;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 32px;
    height: 32px;
    border: none;
    border-radius: 8px;
    background: transparent;
    color: var(--fm-text-muted);
    cursor: pointer;
    opacity: 0.55;
    transition: background 0.12s ease, color 0.12s ease, opacity 0.12s ease;
}
.mw-fontmgr-row:hover .mw-fontmgr-star { opacity: 1; }
.mw-fontmgr-star:hover { background: var(--fm-hover); }
.mw-fontmgr-star.is-fav { color: var(--fm-star); opacity: 1; }

.mw-fontmgr-empty {
    padding: 24px;
    text-align: center;
    color: var(--fm-text-muted);
    font-size: 13px;
}

/* Pagination */
.mw-fontmgr-pager {
    flex: 0 0 auto;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 4px;
    padding: 12px;
    border-top: 1px solid var(--fm-border);
}
.mw-fontmgr-page {
    min-width: 32px;
    height: 32px;
    padding: 0 8px;
    border: 1px solid var(--fm-border);
    border-radius: 8px;
    background: var(--fm-surface);
    color: var(--fm-text);
    font-size: 13px;
    cursor: pointer;
    transition: background 0.12s ease, border-color 0.12s ease;
}
.mw-fontmgr-page:hover:not(:disabled) { background: var(--fm-hover); }
.mw-fontmgr-page.is-active {
    background: var(--fm-accent);
    border-color: var(--fm-accent);
    color: var(--fm-surface);
    font-weight: 600;
}
.mw-fontmgr-page:disabled { opacity: 0.4; cursor: default; }
.mw-fontmgr-page--nav { font-size: 16px; line-height: 1; }
.mw-fontmgr-page-gap { padding: 0 4px; color: var(--fm-text-muted); align-self: flex-end; }

/* Loading */
.mw-fontmgr-loading {
    flex: 1 1 auto;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 48px;
}
.mw-fontmgr-spinner {
    width: 28px;
    height: 28px;
    border: 3px solid var(--fm-border);
    border-top-color: var(--fm-accent);
    border-radius: 50%;
    animation: mw-fontmgr-spin 0.8s linear infinite;
}
@keyframes mw-fontmgr-spin { to { transform: rotate(360deg); } }
</style>

<script>
export default {
    components: {},

    mounted() {
        const instance = this;

        // Initialize font manager listener
        mw.app.on('showFontsManager', (params) => {
            this.showModal = true;
            this.params = params;

            if (params && params.applySelectionToElement) {
                this.applyToSelectedElement = params.applySelectionToElement;
            }

            this.fetchFonts();
        });
        mw.app.on('hideFontsManager', (params) => {
            this.showModal = false;
            this.params = null;
            this.applyToSelectedElement = null;
        });

        // Close on Escape
        document.addEventListener('keyup', function (evt) {
            if (evt.keyCode === 27) {
                instance.showModal = false;
            }
        });
    },

    watch: {
        filterKeyword: function (newValue, oldValue) {
            console.log("filter keyword:" + newValue);
            this.filterFonts();
        },
        filterCategory: function (newValue, oldValue) {
            console.log("filter category:" + newValue);
            this.filterFonts();
        }
    },

    data() {
        return {
            showModal: false,
            filterKeyword: '',
            filterCategory: 'all',
            fonts: [],
            fontsFiltered: [],
            fontsLoaded: false,
            favorites: [],
            categories: {
                'all': 'All',
                'favorites': 'Favorites',
                'cyrillic': 'Cyrillic',
                'latin': 'Latin',
                'sans-serif': 'Sans Serif',
                'handwriting': 'Handwriting',
                'display': 'Display'
            },
            currentPage: 1,
            itemsPerPage: 20,
            totalPages: 1,
            params: null,
            applyToSelectedElement: null
        }
    },

    methods: {
        fetchFonts() {
            this.fontsLoaded = false;

            // Use fetch API to get fonts from the server
            fetch(mw.settings.api_url + 'template/get-fonts')
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        this.fonts = data.data || [];
                        this.fetchFavorites();
                    } else {
                        console.error('Error fetching fonts:', data.message);
                    }
                })
                .catch(error => {
                    console.error('Error fetching fonts:', error);
                });
        },

        fetchFavorites() {
            fetch(mw.settings.api_url + 'template/get-favorite-fonts')
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        this.favorites = data.data || [];
                        this.markFavorites();
                        this.filterFonts();
                        this.fontsLoaded = true;
                    } else {
                        console.error('Error fetching favorite fonts:', data.message);
                    }
                })
                .catch(error => {
                    console.error('Error fetching favorite fonts:', error);
                    this.fontsLoaded = true;
                    this.filterFonts();
                });
        },

        markFavorites() {
            this.fonts = this.fonts.map(font => {
                return {
                    ...font,
                    favorite: this.favorites.includes(font.family)
                };
            });
        },

        filterFonts() {
            let filtered = [...this.fonts];

            // Filter by keyword if present
            if (this.filterKeyword && this.filterKeyword.trim() !== '') {
                const keyword = this.filterKeyword.toLowerCase().trim();
                filtered = filtered.filter(font =>
                    font.family.toLowerCase().includes(keyword)
                );
            }

            // Filter by category if not 'all'
            if (this.filterCategory !== 'all') {
                if (this.filterCategory === 'favorites') {
                    filtered = filtered.filter(font => font.favorite);
                } else {
                    filtered = filtered.filter(font => {
                        if (font.category === this.filterCategory) {
                            return true;
                        }
                        if (font.subsets && font.subsets.includes(this.filterCategory)) {
                            return true;
                        }
                        return false;
                    });
                }
            }

            // Calculate total pages
            this.totalPages = Math.ceil(filtered.length / this.itemsPerPage);
            if (this.currentPage > this.totalPages) {
                this.currentPage = 1;
            }

            // Paginate results
            const startIndex = (this.currentPage - 1) * this.itemsPerPage;
            this.fontsFiltered = filtered.slice(startIndex, startIndex + this.itemsPerPage);

            // Load fonts in view
            this.fontsFiltered.forEach(font => {
                if (mw.top().app.fontManager) {
                    mw.top().app.fontManager.loadNewFontTemp(font.family);
                }
            });
        },

        // Added method to get visible page numbers
        getVisiblePages() {
            const maxVisiblePages = 3; // Show maximum 3 pages in the middle
            let startPage = Math.max(1, this.currentPage - Math.floor(maxVisiblePages / 2));
            let endPage = Math.min(this.totalPages, startPage + maxVisiblePages - 1);

            // Adjust start page if end page is at maximum
            if (endPage === this.totalPages) {
                startPage = Math.max(1, endPage - maxVisiblePages + 1);
            }

            const visiblePages = [];
            for (let i = startPage; i <= endPage; i++) {
                visiblePages.push(i);
            }
            return visiblePages;
        },

        changePage(page) {
            if (page >= 1 && page <= this.totalPages) {
                this.currentPage = page;
                this.filterFonts();
            }
        },

        filterCategorySubmit(category) {
            this.filterCategory = category;
            this.currentPage = 1;
        },

        selectFont(family) {
            if (mw.top().app.fontManager) {
                mw.top().app.fontManager.selectFont(family);
                mw.top().app.fontManager.loadNewFontTemp(family);
            }

            this.showModal = false;
        },

        isFavorite(family) {
            const font = this.fonts.find(f => f.family === family);
            return font && font.favorite;
        },

        addFavorite(family) {
            fetch(mw.settings.api_url + 'template/save-template-fonts', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({fonts: [family]})
            })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        // Update local state
                        const fontIndex = this.fonts.findIndex(f => f.family === family);
                        if (fontIndex !== -1) {
                            this.fonts[fontIndex].favorite = true;
                            if (!this.favorites.includes(family)) {
                                this.favorites.push(family);
                            }
                        }
                        this.filterFonts();
                    }
                })
                .catch(error => {
                    console.error('Error adding favorite:', error);
                });

            // Update locally immediately for better UX
            const fontIndex = this.fonts.findIndex(f => f.family === family);
            if (fontIndex !== -1) {
                this.fonts[fontIndex].favorite = true;
                if (!this.favorites.includes(family)) {
                    this.favorites.push(family);
                }
            }
        },

        removeFavorite(family) {
            fetch(mw.settings.api_url + 'template/remove-favorite-font', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({font: family})
            })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        // Update local state
                        const fontIndex = this.fonts.findIndex(f => f.family === family);
                        if (fontIndex !== -1) {
                            this.fonts[fontIndex].favorite = false;
                        }
                        this.favorites = this.favorites.filter(f => f !== family);
                        this.filterFonts();
                    }
                })
                .catch(error => {
                    console.error('Error removing favorite:', error);
                });

            // Update locally immediately for better UX
            const fontIndex = this.fonts.findIndex(f => f.family === family);
            if (fontIndex !== -1) {
                this.fonts[fontIndex].favorite = false;
            }
            this.favorites = this.favorites.filter(f => f !== family);
        }
    }
}
</script>
