<template>
    <header data-dp-part="topbar" class="sticky top-0 z-30 border-b border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
        <div class="h-1 bg-indigo-600"></div>
        <div class="flex h-16 items-center justify-between gap-3 px-4 sm:px-6">
            <slot name="toggle" />
            <slot name="search" />
            <slot name="actions" />
        </div>
    </header>
</template>
