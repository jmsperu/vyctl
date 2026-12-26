import js from '@eslint/js';
import pluginVue from 'eslint-plugin-vue';
import globals from 'globals';

export default [
    {
        ignores: ['public/**', 'vendor/**', 'node_modules/**', 'storage/**', 'bootstrap/cache/**'],
    },
    js.configs.recommended,
    ...pluginVue.configs['flat/essential'],
    {
        files: ['resources/js/**/*.{js,vue}', 'tests/js/**/*.js', '*.js'],
        languageOptions: {
            ecmaVersion: 'latest',
            sourceType: 'module',
            globals: { ...globals.browser, ...globals.node, route: 'readonly' },
        },
        rules: {
            // Inertia page components are named after their route (Index, Show, Dashboard).
            'vue/multi-word-component-names': 'off',
            // Reported, but not a build failure yet: existing code has many of these.
            // `const props = defineProps(...)` is idiomatic even when only the template reads props.
            'no-unused-vars': ['warn', { caughtErrors: 'none', varsIgnorePattern: '^props$' }],
            'no-empty': ['warn', { allowEmptyCatch: true }],
            'vue/no-v-text-v-html-on-component': 'warn',
        },
    },
    {
        files: ['**/*.cjs'],
        languageOptions: {
            sourceType: 'commonjs',
            globals: { ...globals.node },
        },
        rules: {
            'no-unused-vars': ['warn', { caughtErrors: 'none' }],
        },
    },
];
