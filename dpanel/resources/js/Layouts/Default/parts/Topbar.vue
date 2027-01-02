<template>
    <header data-dp-part="topbar" class="sticky top-0 z-30 flex h-16 items-center border-b border-slate-200/80 bg-white/90 px-4 backdrop-blur-xl dark:border-slate-800/80 dark:bg-slate-900/90 sm:px-6">
        <div class="flex w-full min-w-0 items-center justify-between gap-2 sm:gap-4">
            <slot name="toggle" />
            <slot name="search" />
            <slot name="actions" />
        </div>
    </header>
</template>
