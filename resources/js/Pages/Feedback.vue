<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { ref, computed } from 'vue';

const form = useForm({
    name: '',
    email: '',
    organization: '',
    category: 'general',
    message: '',
    rating: null,
});

const submitted = ref(false);
const hoverRating = ref(0);

function submit() {
    form.post(route('feedback.store'), {
        preserveScroll: true,
        onSuccess: () => {
            submitted.value = true;
            form.reset();
        },
    });
}

const page = usePage();
const flash = computed(() => page.props.flash);

const categories = [
    { value: 'general', label: 'General Feedback' },
    { value: 'bug', label: 'Bug Report' },
    { value: 'feature', label: 'Feature Request' },
    { value: 'question', label: 'Question' },
];
</script>

<template>
    <div class="min-h-screen bg-gray-950 text-white">
        <!-- Nav -->
        <nav class="border-b border-gray-800/50 backdrop-blur-sm bg-gray-950/80 sticky top-0 z-50">
            <div class="max-w-6xl mx-auto px-6 py-4 flex items-center justify-between">
                <Link href="/" class="flex items-center gap-2">
                    <div class="w-8 h-8 rounded-lg bg-primary-600 flex items-center justify-center font-bold text-sm">V</div>
                    <span class="text-lg font-bold">VyCTL</span>
                </Link>
                <div class="flex items-center gap-3">
                    <a href="/#features" class="text-sm text-gray-400 hover:text-white transition hidden sm:block">Features</a>
                    <a href="/#demo" class="text-sm text-gray-400 hover:text-white transition hidden sm:block">Demo</a>
                    <Link :href="route('login')" class="text-sm text-gray-300 hover:text-white px-3 py-1.5 transition">Sign in</Link>
                </div>
            </div>
        </nav>

        <!-- Feedback Form Section -->
        <section class="max-w-2xl mx-auto px-6 py-16">
            <div class="text-center mb-10">
                <h1 class="text-3xl sm:text-4xl font-bold mb-3">We'd love your feedback</h1>
                <p class="text-gray-400">Help us improve VyCTL by sharing your thoughts, reporting bugs, or requesting features.</p>
            </div>

            <!-- Success Message -->
            <div v-if="submitted && flash?.type === 'success'" class="mb-8 bg-green-500/10 border border-green-500/30 rounded-xl p-5 text-center">
                <div class="text-green-400 font-semibold mb-1">Feedback Submitted</div>
                <p class="text-sm text-green-300/80">{{ flash.message }}</p>
                <button @click="submitted = false" class="mt-3 text-sm text-green-400 hover:text-green-300 underline underline-offset-2">
                    Submit another
                </button>
            </div>

            <!-- Form -->
            <form v-if="!submitted" @submit.prevent="submit" class="bg-gray-900/50 border border-gray-800/50 rounded-xl p-6 sm:p-8 space-y-5">
                <!-- Name -->
                <div>
                    <label for="name" class="block text-sm font-medium text-gray-300 mb-1.5">Name <span class="text-red-400">*</span></label>
                    <input
                        id="name"
                        v-model="form.name"
                        type="text"
                        placeholder="Your name"
                        class="w-full bg-gray-800/50 border border-gray-700/50 rounded-lg px-4 py-2.5 text-sm text-white placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-primary-600/50 focus:border-primary-600/50 transition"
                    />
                    <p v-if="form.errors.name" class="text-red-400 text-xs mt-1">{{ form.errors.name }}</p>
                </div>

                <!-- Email -->
                <div>
                    <label for="email" class="block text-sm font-medium text-gray-300 mb-1.5">Email <span class="text-red-400">*</span></label>
                    <input
                        id="email"
                        v-model="form.email"
                        type="email"
                        placeholder="you@example.com"
                        class="w-full bg-gray-800/50 border border-gray-700/50 rounded-lg px-4 py-2.5 text-sm text-white placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-primary-600/50 focus:border-primary-600/50 transition"
                    />
                    <p v-if="form.errors.email" class="text-red-400 text-xs mt-1">{{ form.errors.email }}</p>
                </div>

                <!-- Organization -->
                <div>
                    <label for="organization" class="block text-sm font-medium text-gray-300 mb-1.5">Organization <span class="text-gray-600 text-xs">(optional)</span></label>
                    <input
                        id="organization"
                        v-model="form.organization"
                        type="text"
                        placeholder="Your company or organization"
                        class="w-full bg-gray-800/50 border border-gray-700/50 rounded-lg px-4 py-2.5 text-sm text-white placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-primary-600/50 focus:border-primary-600/50 transition"
                    />
                    <p v-if="form.errors.organization" class="text-red-400 text-xs mt-1">{{ form.errors.organization }}</p>
                </div>

                <!-- Category -->
                <div>
                    <label for="category" class="block text-sm font-medium text-gray-300 mb-1.5">Category <span class="text-red-400">*</span></label>
                    <select
                        id="category"
                        v-model="form.category"
                        class="w-full bg-gray-800/50 border border-gray-700/50 rounded-lg px-4 py-2.5 text-sm text-white focus:outline-none focus:ring-2 focus:ring-primary-600/50 focus:border-primary-600/50 transition"
                    >
                        <option v-for="cat in categories" :key="cat.value" :value="cat.value">{{ cat.label }}</option>
                    </select>
                    <p v-if="form.errors.category" class="text-red-400 text-xs mt-1">{{ form.errors.category }}</p>
                </div>

                <!-- Rating -->
                <div>
                    <label class="block text-sm font-medium text-gray-300 mb-1.5">Rating <span class="text-gray-600 text-xs">(optional)</span></label>
                    <div class="flex items-center gap-1">
                        <button
                            v-for="star in 5"
                            :key="star"
                            type="button"
                            @click="form.rating = form.rating === star ? null : star"
                            @mouseenter="hoverRating = star"
                            @mouseleave="hoverRating = 0"
                            class="p-1 transition"
                        >
                            <svg
                                class="w-7 h-7 transition"
                                :class="(hoverRating || form.rating) >= star ? 'text-yellow-400' : 'text-gray-700'"
                                fill="currentColor"
                                viewBox="0 0 20 20"
                            >
                                <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z" />
                            </svg>
                        </button>
                        <span v-if="form.rating" class="text-xs text-gray-500 ml-2">{{ form.rating }}/5</span>
                    </div>
                    <p v-if="form.errors.rating" class="text-red-400 text-xs mt-1">{{ form.errors.rating }}</p>
                </div>

                <!-- Message -->
                <div>
                    <label for="message" class="block text-sm font-medium text-gray-300 mb-1.5">Message <span class="text-red-400">*</span></label>
                    <textarea
                        id="message"
                        v-model="form.message"
                        rows="5"
                        placeholder="Tell us what you think, report a bug, or request a feature..."
                        class="w-full bg-gray-800/50 border border-gray-700/50 rounded-lg px-4 py-2.5 text-sm text-white placeholder-gray-500 focus:outline-none focus:ring-2 focus:ring-primary-600/50 focus:border-primary-600/50 transition resize-none"
                    ></textarea>
                    <p v-if="form.errors.message" class="text-red-400 text-xs mt-1">{{ form.errors.message }}</p>
                </div>

                <!-- Submit -->
                <button
                    type="submit"
                    :disabled="form.processing"
                    class="w-full bg-primary-600 hover:bg-primary-700 disabled:opacity-50 disabled:cursor-not-allowed px-6 py-3 rounded-lg font-medium transition text-sm"
                >
                    <span v-if="form.processing">Submitting...</span>
                    <span v-else>Submit Feedback</span>
                </button>
            </form>
        </section>

        <!-- Footer -->
        <footer class="border-t border-gray-800/50 bg-gray-950">
            <div class="max-w-6xl mx-auto px-6 py-8 flex flex-col sm:flex-row items-center justify-between gap-4">
                <div class="flex items-center gap-2">
                    <div class="w-6 h-6 rounded bg-primary-600 flex items-center justify-center font-bold text-xs">V</div>
                    <span class="text-sm font-medium">VyCTL</span>
                </div>
                <p class="text-xs text-gray-600">Network router management for VyOS</p>
            </div>
        </footer>
    </div>
</template>
