<template>
    <div class="sticky top-0 z-30 px-3 pt-3 sm:px-6">
        <header data-dp-part="topbar" class="flex h-14 items-center justify-between gap-2 rounded-2xl bg-white/90 px-3 shadow-lg shadow-slate-900/5 ring-1 ring-slate-200/70 backdrop-blur-xl dark:bg-slate-900/90 dark:ring-slate-700/70 sm:gap-4">
            <slot name="toggle" />
            <slot name="search" />
            <slot name="actions" />
        </header>
    </div>
</template>
