<template>
    <!-- Day in light mode, night in dark mode. Colours are in theme.css (.jm-scene). -->
    <svg class="jm-scene block w-full" viewBox="0 0 290 116" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
        <rect class="sky" width="290" height="116" />
        <g class="day">
            <circle cx="219" cy="34" r="22" fill="#fde9b8" opacity=".7" />
            <circle cx="219" cy="34" r="13.5" fill="#f8b93c" />
            <g fill="none" stroke="#5f7488" stroke-width="1.3" stroke-linecap="round"><path d="M168 24q4-4 7 0 3-4 7 0M184 16q3-3 5 0 2-3 5 0" /></g>
        </g>
        <g class="night">
            <path d="M224 20a14 14 0 1 0 9 22 12.5 12.5 0 0 1-9-22Z" fill="#f4f6fb" />
            <g fill="#dbe4ff"><circle cx="24" cy="36" r="1" /><circle cx="74" cy="16" r="1.2" /><circle cx="150" cy="14" r="1" /><circle cx="172" cy="34" r="1.3" /><circle cx="188" cy="18" r=".9" /><circle cx="262" cy="22" r="1.2" /><circle cx="274" cy="52" r=".9" /></g>
        </g>
        <g class="cloud"><path d="M22 27a7 7 0 0 1 3-13 9.5 9.5 0 0 1 18-2 7.5 7.5 0 0 1 12 8 5 5 0 0 1-1 7H22ZM160 48a5.5 5.5 0 0 1 2-10 8 8 0 0 1 15-1 6 6 0 0 1 9 6 4 4 0 0 1-1 5h-25Z" /></g>
        <path class="hill-3" d="M0 76c34-20 62-20 98-6s62-22 104-18 62 20 88 10v54H0V76Z" />
        <path class="hill-2" d="M0 92c40-16 76-12 118-2s76-20 172-8v34H0V92Z" />
        <path class="hill-1" d="M0 106c52-12 92-4 140-6s98-12 150-4v20H0v-10Z" />
        <g fill="#f58a4b"><circle cx="214" cy="98" r="1.3" /><circle cx="246" cy="94" r="1.3" /><circle cx="268" cy="101" r="1.3" /></g>
        <path class="branch" d="M0 92c34-6 74-20 128-32" />
        <path class="branch thin" d="M38 84c8 4 14 8 18 16M88 70c4-6 8-9 14-11" />
        <g class="leaf"><path d="M14 88c-2-8 3-12 9-13 1 7-2 12-9 13ZM44 80c-3-7 1-12 7-13 2 6-1 12-7 13ZM56 100c6-2 10 1 11 6-6 2-10-1-11-6ZM108 62c3-6 8-7 13-4-3 5-8 7-13 4ZM30 88c5 3 6 8 3 12-5-3-6-8-3-12Z" /></g>
        <!-- The bird -->
        <path d="M84 52 60 76l9 1 21-15Z" fill="#1f4b5c" />
        <path d="M78 50c2-12 14-20 26-18 11 2 15 11 12 21-3 11-14 17-25 14-9-2-14-9-13-17Z" fill="#2f8ea3" />
        <path d="M92 52c8-3 20-4 24 0-3 11-14 17-25 14-4-1-3-11 1-14Z" fill="#f2793e" />
        <path d="M76 52c6-8 16-10 24-6-2 10-12 17-25 17-1-4 0-8 1-11Z" fill="#206d82" />
        <path d="M80 56c6-1 12-3 16-7M79 60c6-1 11-3 15-6" stroke="#8fd0da" stroke-width="1" fill="none" stroke-linecap="round" />
        <circle cx="107" cy="40" r="2.2" fill="#10222b" /><circle cx="107.7" cy="39.3" r=".7" fill="#fff" />
        <path d="m116 41 8 2-8 3Z" fill="#f3b13c" />
        <path d="M92 67v5M98 67v4" stroke="#7a4a2b" stroke-width="1.5" stroke-linecap="round" />
    </svg>
</template>
