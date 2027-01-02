// Colours of a menu item's icon and of its active row, by the item's `color`.
const colorClasses = {
    blue: {
        bg: 'bg-blue-100 dark:bg-blue-900/40',
        text: 'text-blue-600 dark:text-blue-400',
        border: 'border-blue-500',
        bgLight: 'bg-blue-50 dark:bg-blue-900/20',
    },
    emerald: {
        bg: 'bg-emerald-100 dark:bg-emerald-900/40',
        text: 'text-emerald-600 dark:text-emerald-400',
        border: 'border-emerald-500',
        bgLight: 'bg-emerald-50 dark:bg-emerald-900/20',
    },
    violet: {
        bg: 'bg-violet-100 dark:bg-violet-900/40',
        text: 'text-violet-600 dark:text-violet-400',
        border: 'border-violet-500',
        bgLight: 'bg-violet-50 dark:bg-violet-900/20',
    },
    amber: {
        bg: 'bg-amber-100 dark:bg-amber-900/40',
        text: 'text-amber-600 dark:text-amber-400',
        border: 'border-amber-500',
        bgLight: 'bg-amber-50 dark:bg-amber-900/20',
    },
    cyan: {
        bg: 'bg-cyan-100 dark:bg-cyan-900/40',
        text: 'text-cyan-600 dark:text-cyan-400',
        border: 'border-cyan-500',
        bgLight: 'bg-cyan-50 dark:bg-cyan-900/20',
    },
    indigo: {
        bg: 'bg-indigo-100 dark:bg-indigo-900/40',
        text: 'text-indigo-600 dark:text-indigo-400',
        border: 'border-indigo-500',
        bgLight: 'bg-indigo-50 dark:bg-indigo-900/20',
    },
    rose: {
        bg: 'bg-rose-100 dark:bg-rose-900/40',
        text: 'text-rose-600 dark:text-rose-400',
        border: 'border-rose-500',
        bgLight: 'bg-rose-50 dark:bg-rose-900/20',
    },
    red: {
        bg: 'bg-red-100 dark:bg-red-900/40',
        text: 'text-red-600 dark:text-red-400',
        border: 'border-red-500',
        bgLight: 'bg-red-50 dark:bg-red-900/20',
    },
    teal: {
        bg: 'bg-teal-100 dark:bg-teal-900/40',
        text: 'text-teal-600 dark:text-teal-400',
        border: 'border-teal-500',
        bgLight: 'bg-teal-50 dark:bg-teal-900/20',
    },
    orange: {
        bg: 'bg-orange-100 dark:bg-orange-900/40',
        text: 'text-orange-600 dark:text-orange-400',
        border: 'border-orange-500',
        bgLight: 'bg-orange-50 dark:bg-orange-900/20',
    },
    pink: {
        bg: 'bg-pink-100 dark:bg-pink-900/40',
        text: 'text-pink-600 dark:text-pink-400',
        border: 'border-pink-500',
        bgLight: 'bg-pink-50 dark:bg-pink-900/20',
    },
};

export const menuColor = (item) => colorClasses[item.color] || colorClasses.blue;
