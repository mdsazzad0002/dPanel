<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import { router, usePage, useRemember } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import MarkdownContent from '@/Components/MarkdownContent.vue';
import Modal from '@/Components/Modal.vue';
import { usePanelRoute } from '@/theme/composables';

// The panel search (Ctrl+K) with its "Ask AI" mode. The layout opens it through open().
const { t } = useI18n();
const page = usePage();
const { panelRoute, panelToken } = usePanelRoute();

const searchQuery = useRemember('', 'layout.search.query');
const isSearchOpen = ref(false);
const searchInputRef = ref(null);
const searchResultsRef = ref(null);
const activeSearchIndex = ref(0);
const searchResults = ref([]);
const searchLoading = ref(false);
const searchLoaded = ref(false);
let searchDebounceTimer = null;
let searchRequestSeq = 0;

// AI-assisted search — a mode switch inside the same command palette rather
// than a separate surface, so keyword search stays instant/cheap (no LLM call
// per keystroke) and the AI Gateway is only hit on an explicit "Ask AI".
// aiMessages accumulates for as long as the palette stays open, so follow-up
// questions continue the same conversation (multi-turn), not a fresh one-shot.
const aiMode = ref(false);
const aiMessages = ref([]);
const aiInput = ref('');
const aiStreaming = ref(false);
const aiError = ref('');
const aiChatRef = ref(null);
const aiInputRef = ref(null);
let aiAbortController = null;

const userRoles = computed(() => page.props.auth?.roles ?? []);
// AI Gateway chat is open to all authenticated users (see routes/web.php
// ai-gateway prefix group) — the "Ask AI" affordance mirrors that gate.
const canUseAiSearch = computed(() => userRoles.value.length > 0);
// People ask here about the system, so admins get read-only server tools.
const aiServerTools = computed(() => (page.props.auth?.can_use_server_tools ? 'read' : 'off'));
const panelSearchItems = computed(() => Array.isArray(page.props.panelSearch?.items) ? page.props.panelSearch.items : []);

const normalizeSearchText = (value) => String(value ?? '').toLowerCase().trim();

const filteredSearchResults = computed(() => {
    const source = searchLoaded.value ? searchResults.value : panelSearchItems.value;
    return (Array.isArray(source) ? source : [])
        .filter((item) => item && typeof item.href === 'string' && item.href.length > 0)
        .slice(0, 12);
});

const openSearch = async () => {
    isSearchOpen.value = true;
    activeSearchIndex.value = 0;

    await nextTick();
    searchInputRef.value?.focus?.();
    searchInputRef.value?.select?.();
};

defineExpose({ open: openSearch });

const closeSearch = () => {
    isSearchOpen.value = false;
    resetAiChat();
};

const searchEndpoint = computed(() => (route().has('panel.search') ? route('panel.search', { token: panelToken.value }) : ''));

const fetchSearchSuggestions = async () => {
    const endpoint = searchEndpoint.value;
    if (!endpoint || !isSearchOpen.value) return;

    const seq = searchRequestSeq += 1;
    const params = new URLSearchParams({
        q: normalizeSearchText(searchQuery.value),
        limit: '12',
    });

    searchLoading.value = true;
    try {
        const response = await window.axios.get(`${endpoint}?${params.toString()}`, {
            headers: {
                Accept: 'application/json',
            },
        });
        if (seq !== searchRequestSeq) return;

        searchResults.value = Array.isArray(response?.data?.items) ? response.data.items : [];
        searchLoaded.value = true;
    } catch (error) {
        if (seq !== searchRequestSeq) return;
        searchResults.value = [];
        searchLoaded.value = true;
    } finally {
        if (seq === searchRequestSeq) {
            searchLoading.value = false;
        }
    }
};

const queueSearchSuggestions = (delay = 220) => {
    window.clearTimeout(searchDebounceTimer);
    searchDebounceTimer = window.setTimeout(() => {
        fetchSearchSuggestions();
    }, delay);
};

const scrollAiChatToBottom = () => {
    nextTick(() => {
        if (aiChatRef.value) aiChatRef.value.scrollTop = aiChatRef.value.scrollHeight;
    });
};

const resetAiChat = () => {
    aiAbortController?.abort();
    aiAbortController = null;
    aiMode.value = false;
    aiMessages.value = [];
    aiInput.value = '';
    aiError.value = '';
    aiStreaming.value = false;
};

const backToKeywordSearch = () => {
    aiMode.value = false;
};

// Mirrors Chat.vue's SSE parsing (AiGateway/Chat.vue) — same backend event
// protocol (delta/done/error), reused here via axios + onDownloadProgress
// since native EventSource can't POST a request body.
const sendAiMessage = async (text) => {
    const content = text.trim();
    if (!content || aiStreaming.value) return;

    aiMessages.value.push({ role: 'user', content });
    aiMessages.value.push({ role: 'assistant', content: '', tools: [] });
    // The reactive copy, so streamed changes re-render.
    const assistantMessage = aiMessages.value[aiMessages.value.length - 1];
    scrollAiChatToBottom();

    const outgoingMessages = aiMessages.value.slice(0, -1).map((m) => ({ role: m.role, content: m.content }));

    aiStreaming.value = true;
    aiError.value = '';
    aiAbortController = new AbortController();

    let processedLength = 0;
    let sseBuffer = '';

    const handleStreamEvent = (eventName, payload) => {
        if (eventName === 'delta') {
            assistantMessage.content += payload.text;
            scrollAiChatToBottom();
        } else if (eventName === 'tool') {
            const step = assistantMessage.tools.find((t) => t.id === payload.id);
            if (step) Object.assign(step, payload);
            else assistantMessage.tools.push(payload);
            scrollAiChatToBottom();
        } else if (eventName === 'done') {
            assistantMessage.content = payload.content;
        } else if (eventName === 'error') {
            aiError.value = payload.message || t('layout.aiFailed');
            aiMessages.value = aiMessages.value.filter((m) => m !== assistantMessage);
        }
    };

    const onDownloadProgress = (progressEvent) => {
        const fullText = progressEvent.event?.target?.responseText ?? progressEvent.target?.responseText ?? '';
        sseBuffer += fullText.slice(processedLength);
        processedLength = fullText.length;

        let boundary;
        while ((boundary = sseBuffer.indexOf('\n\n')) !== -1) {
            const rawEvent = sseBuffer.slice(0, boundary);
            sseBuffer = sseBuffer.slice(boundary + 2);

            let eventName = 'message';
            let dataLine = '';
            for (const line of rawEvent.split('\n')) {
                if (line.startsWith('event:')) eventName = line.slice(6).trim();
                if (line.startsWith('data:')) dataLine += line.slice(5).trim();
            }
            if (!dataLine) continue;
            try {
                handleStreamEvent(eventName, JSON.parse(dataLine));
            } catch {
                // Boundary landed mid-chunk — the rest arrives on the next tick.
            }
        }
    };

    try {
        // Same endpoint the AI Gateway chat playground (Chat.vue) posts to —
        // context is the only thing that distinguishes this call: it picks the
        // command-palette persona/system-prompt and a separate usage-log tag,
        // not a different route.
        await window.axios.post(panelRoute('ai-gateway.chat.auto.stream'), {
            model: null,
            messages: outgoingMessages,
            context: 'panel_search',
            tools: aiServerTools.value,
        }, {
            signal: aiAbortController.signal,
            responseType: 'text',
            headers: { Accept: 'text/event-stream' },
            onDownloadProgress,
        });
    } catch (error) {
        if (error?.code !== 'ERR_CANCELED' && !aiError.value) {
            aiError.value = t('layout.aiFailed');
        }
    } finally {
        aiStreaming.value = false;
        // Disabling the input while streaming (see template) blurs it — bring
        // the cursor back so the user can keep typing without reclicking.
        nextTick(() => aiInputRef.value?.focus?.());
    }
};

const startAiChat = () => {
    const query = searchQuery.value.trim();
    if (!query || !canUseAiSearch.value) return;
    aiMode.value = true;
    nextTick(() => aiInputRef.value?.focus?.());
    sendAiMessage(query);
};

const sendAiFollowUp = () => {
    if (aiStreaming.value) return;
    const text = aiInput.value;
    aiInput.value = '';
    sendAiMessage(text);
    nextTick(() => aiInputRef.value?.focus?.());
};

const openSearchResult = (item) => {
    if (!item?.href) return;

    closeSearch();
    router.visit(item.href);
};

const moveSearchSelection = (direction) => {
    const results = filteredSearchResults.value;
    if (!results.length) return;

    const nextIndex = Math.min(
        results.length - 1,
        Math.max(0, activeSearchIndex.value + direction),
    );
    activeSearchIndex.value = nextIndex;
};

const handleSearchKeydown = (event) => {
    if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        openSearch();
        return;
    }

    if (!isSearchOpen.value) {
        return;
    }

    // While chatting, Enter/arrows are plain text-input behavior — the AI
    // input's own @keydown.enter handles sending, not this palette-navigation logic.
    if (aiMode.value) {
        return;
    }

    if (event.key === 'ArrowDown') {
        event.preventDefault();
        moveSearchSelection(1);
        return;
    }

    if (event.key === 'ArrowUp') {
        event.preventDefault();
        moveSearchSelection(-1);
        return;
    }

    if (event.key === 'Enter') {
        event.preventDefault();
        if (!filteredSearchResults.value.length && canUseAiSearch.value && searchQuery.value.trim()) {
            startAiChat();
            return;
        }
        openSearchResult(filteredSearchResults.value[activeSearchIndex.value]);
    }
};

onMounted(() => document.addEventListener('keydown', handleSearchKeydown));
onUnmounted(() => {
    document.removeEventListener('keydown', handleSearchKeydown);
    window.clearTimeout(searchDebounceTimer);
});

watch(searchQuery, () => {
    activeSearchIndex.value = 0;
    if (isSearchOpen.value) {
        queueSearchSuggestions();
    }
});

watch(filteredSearchResults, async (results) => {
    if (!results.length) {
        activeSearchIndex.value = 0;
        return;
    }

    if (activeSearchIndex.value >= results.length) {
        activeSearchIndex.value = results.length - 1;
    }

    await nextTick();
    const activeItem = searchResultsRef.value?.querySelector('[data-search-result-active="true"]');
    activeItem?.scrollIntoView?.({ block: 'nearest' });
});

watch(isSearchOpen, async (open) => {
    if (!open) {
        window.clearTimeout(searchDebounceTimer);
        return;
    }

    searchLoaded.value = false;
    queueSearchSuggestions(0);
    await nextTick();
    searchInputRef.value?.focus?.();
    searchInputRef.value?.select?.();
});
</script>

<template>
    <Modal :show="isSearchOpen" maxWidth="2xl" @close="closeSearch">
        <div v-if="!aiMode" class="border-b border-slate-200 px-4 py-4 dark:border-slate-800">
            <div class="flex items-center gap-3 rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 dark:border-slate-700 dark:bg-slate-950/40">
                <svg class="h-4 w-4 shrink-0 text-slate-400" viewBox="0 0 20 20" fill="currentColor">
                    <path fill-rule="evenodd" d="M8.5 3a5.5 5.5 0 104.19 9.07l3.12 3.12a.75.75 0 101.06-1.06l-3.12-3.12A5.5 5.5 0 008.5 3zm-4 5.5a4 4 0 118 0 4 4 0 01-8 0z" clip-rule="evenodd" />
                </svg>

                <input
                    ref="searchInputRef"
                    v-model="searchQuery"
                    type="text"
                    class="min-w-0 flex-1 border-0 bg-transparent p-0 text-sm text-slate-900 outline-none placeholder:text-slate-400 focus:ring-0 dark:text-slate-100"
                    :placeholder="t('layout.searchPlaceholder')"
                />

                <div class="hidden shrink-0 items-center gap-1 text-[11px] font-semibold uppercase tracking-[0.2em] text-slate-400 sm:flex">
                    <span class="rounded-md border border-slate-200 bg-white px-2 py-1 dark:border-slate-700 dark:bg-slate-900">↑</span>
                    <span class="rounded-md border border-slate-200 bg-white px-2 py-1 dark:border-slate-700 dark:bg-slate-900">↓</span>
                    <span class="rounded-md border border-slate-200 bg-white px-2 py-1 dark:border-slate-700 dark:bg-slate-900">{{ t('layout.enterKey') }}</span>
                </div>
            </div>
        </div>

        <!-- AI chat header -->
        <div v-else class="flex items-center gap-3 border-b border-slate-200 px-4 py-3 dark:border-slate-800">
            <button
                type="button"
                class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800"
                :title="t('layout.backToSearch')"
                @click="backToKeywordSearch"
            >
                <i class="bi bi-arrow-left"></i>
            </button>
            <div class="flex min-w-0 flex-1 items-center gap-2">
                <i class="bi bi-stars text-violet-500"></i>
                <span class="truncate text-sm font-semibold text-slate-900 dark:text-slate-100">{{ t('layout.askAi') }}</span>
            </div>
            <button
                type="button"
                class="shrink-0 text-xs font-medium text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200"
                @click="resetAiChat"
            >
                {{ t('layout.newChat') }}
            </button>
        </div>

        <div v-if="!aiMode" ref="searchResultsRef" class="max-h-[60vh] overflow-y-auto p-3">
            <button
                v-if="canUseAiSearch && searchQuery.trim()"
                type="button"
                class="mb-2 flex w-full items-center gap-3 rounded-2xl border border-violet-200 bg-violet-50 px-4 py-3 text-left transition-all hover:bg-violet-100 dark:border-violet-800/60 dark:bg-violet-950/20 dark:hover:bg-violet-950/40"
                @click="startAiChat"
            >
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-violet-100 text-violet-600 dark:bg-violet-900/40 dark:text-violet-300">
                    <i class="bi bi-stars text-base"></i>
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-sm font-semibold text-violet-900 dark:text-violet-200">{{ t('layout.askAiQuery', { query: searchQuery.trim() }) }}</span>
                    <span class="block truncate text-xs text-violet-600/80 dark:text-violet-400/80">{{ t('layout.askAiHint') }}</span>
                </span>
            </button>

            <div v-if="searchLoading && !filteredSearchResults.length" class="px-4 py-12 text-center text-sm text-slate-500 dark:text-slate-400">
                {{ t('layout.searching') }}
            </div>

            <template v-else-if="filteredSearchResults.length">
                <button
                    v-for="(item, index) in filteredSearchResults"
                    :key="`${item.group}-${item.label}-${item.href}`"
                    type="button"
                    :data-search-result-active="index === activeSearchIndex ? 'true' : null"
                    class="flex w-full items-center gap-3 rounded-2xl border px-4 py-3 text-left transition-all"
                    :class="index === activeSearchIndex
                        ? 'border-blue-400 bg-blue-50 dark:border-blue-500/70 dark:bg-blue-950/30'
                        : 'border-transparent hover:bg-slate-50 dark:hover:bg-slate-800/60'"
                    @mouseenter="activeSearchIndex = index"
                    @click="openSearchResult(item)"
                >
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-300">
                        <i :class="['text-base', item.iconClass || 'bi bi-link-45deg']"></i>
                    </span>

                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-semibold text-slate-900 dark:text-slate-100">
                            {{ item.label }}
                        </span>
                        <span class="block truncate text-xs text-slate-500 dark:text-slate-400">
                            {{ item.hint || item.group || t('layout.openPage') }}
                        </span>
                    </span>

                    <span
                        v-if="item.group"
                        class="shrink-0 rounded-lg border border-slate-200 px-2 py-1 text-[11px] font-semibold uppercase tracking-[0.2em] text-slate-500 dark:border-slate-700 dark:text-slate-300"
                    >
                        {{ item.group }}
                    </span>
                </button>
            </template>

            <div v-else-if="searchLoaded" class="px-4 py-12 text-center text-sm text-slate-500 dark:text-slate-400">
                {{ t('layout.noResults') }}
            </div>
        </div>

        <!-- AI chat body -->
        <template v-else>
            <div ref="aiChatRef" class="max-h-[50vh] min-h-[30vh] space-y-3 overflow-y-auto p-4">
                <div v-for="(message, index) in aiMessages" :key="index" class="flex" :class="message.role === 'user' ? 'justify-end' : 'justify-start'">
                    <div
                        class="max-w-[85%] rounded-2xl px-4 py-2 text-sm"
                        :class="message.role === 'user'
                            ? 'whitespace-pre-wrap bg-violet-600 text-white'
                            : 'bg-slate-100 text-slate-800 dark:bg-slate-800 dark:text-slate-100'"
                    >
                        <template v-if="message.role === 'user'">{{ message.content }}</template>
                        <template v-else>
                            <div v-if="message.tools?.length" class="mb-2 space-y-1">
                                <div v-for="step in message.tools" :key="step.id" class="flex items-center gap-2 text-xs text-slate-500 dark:text-slate-400">
                                    <span v-if="step.status === 'running'" class="inline-block h-2 w-2 flex-shrink-0 animate-pulse rounded-full bg-violet-500"></span>
                                    <i v-else-if="step.status === 'ok'" class="bi bi-check-circle-fill text-emerald-500"></i>
                                    <i v-else class="bi bi-x-circle-fill text-red-500"></i>
                                    <span class="truncate font-mono">{{ step.name }}</span>
                                    <span v-if="step.duration_ms != null" class="shrink-0 opacity-60">{{ (step.duration_ms / 1000).toFixed(1) }}s</span>
                                </div>
                            </div>
                            <span v-if="!message.content && aiStreaming" class="inline-flex items-center gap-1 text-slate-400">
                                <i class="bi bi-three-dots animate-pulse"></i> {{ message.tools?.some((step) => step.status === 'running') ? t('layout.checkingServer') : t('layout.thinking') }}
                            </span>
                            <MarkdownContent v-else :content="message.content" />
                        </template>
                    </div>
                </div>
                <p v-if="aiError" class="text-center text-xs text-red-600">{{ aiError }}</p>
            </div>

            <div class="border-t border-slate-200 px-4 py-3 dark:border-slate-800">
                <div class="flex items-center gap-2 rounded-2xl border border-slate-200 bg-slate-50 px-4 py-2.5 dark:border-slate-700 dark:bg-slate-950/40">
                    <input
                        ref="aiInputRef"
                        v-model="aiInput"
                        type="text"
                        class="min-w-0 flex-1 border-0 bg-transparent p-0 text-sm text-slate-900 outline-none placeholder:text-slate-400 focus:ring-0 dark:text-slate-100"
                        :placeholder="t('layout.followUp')"
                        @keydown.enter.exact.prevent="sendAiFollowUp"
                    />
                    <button
                        type="button"
                        :disabled="aiStreaming || !aiInput.trim()"
                        class="shrink-0 rounded-lg bg-violet-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-violet-700 disabled:cursor-not-allowed disabled:opacity-50"
                        @click="sendAiFollowUp"
                    >
                        <i class="bi bi-send"></i>
                    </button>
                </div>
            </div>
        </template>
    </Modal>
</template>
