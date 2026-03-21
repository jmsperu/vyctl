import { ref } from 'vue';

const isDark = ref(false);

export function useDarkMode() {
    function toggle() {
        isDark.value = !isDark.value;
        apply();
    }

    function apply() {
        if (isDark.value) {
            document.documentElement.classList.add('dark');
        } else {
            document.documentElement.classList.remove('dark');
        }
        localStorage.setItem('vyos-ui-dark-mode', isDark.value ? 'dark' : 'light');
    }

    function init() {
        const saved = localStorage.getItem('vyos-ui-dark-mode');
        if (saved === 'dark') {
            isDark.value = true;
        } else if (saved === 'light') {
            isDark.value = false;
        } else {
            isDark.value = window.matchMedia('(prefers-color-scheme: dark)').matches;
        }
        apply();
    }

    return { isDark, toggle, init };
}
