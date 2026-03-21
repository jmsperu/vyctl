<template>
    <div class="min-h-screen flex items-center justify-center bg-gray-50 dark:bg-gray-900 px-4">
        <div class="w-full max-w-sm">
            <div class="text-center mb-8">
                <div class="inline-flex items-center justify-center w-12 h-12 rounded-xl bg-primary-600 text-white font-bold text-xl mb-3">
                    V
                </div>
                <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">VyCTL</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">Network router management</p>
            </div>
            <slot />
        </div>
    </div>
</template>
