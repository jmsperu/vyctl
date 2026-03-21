<script setup>
import { ref, computed, onMounted, onUnmounted, nextTick } from 'vue';

const emit = defineEmits(['complete']);

const active = ref(false);
const currentStep = ref(0);
const highlightRect = ref(null);

const steps = [
    {
        title: 'Welcome to VyOS UI',
        description: 'A modern web interface for managing your VyOS routers. Let us give you a quick tour of the key features.',
        selector: null,
    },
    {
        title: 'Your Nodes',
        description: 'Manage all your VyOS devices from one place. Add, configure, and switch between routers.',
        selector: '[data-tour="nodes"]',
    },
    {
        title: 'Dashboard',
        description: 'Get a quick overview of system resources, interface status, and BGP sessions at a glance.',
        selector: '[data-tour="dashboard"]',
    },
    {
        title: 'NOC View',
        description: 'Monitor all your nodes in a single grid view. Perfect for network operations centers.',
        selector: '[data-tour="noc"]',
    },
    {
        title: 'Terminal',
        description: 'Access the VyOS CLI directly from your browser. Run any operational or configuration command.',
        selector: '[data-tour="terminal"]',
    },
    {
        title: 'Alerting',
        description: 'Set up alert rules for CPU, memory, BGP state changes, and more. Get notified via Slack, email, or webhooks.',
        selector: '[data-tour="alerting"]',
    },
    {
        title: 'Need Help?',
        description: 'Press Ctrl+K (or Cmd+K) anytime to open the command palette. Quickly navigate to any page or feature.',
        selector: '[data-tour="search"]',
    },
];

const step = computed(() => steps[currentStep.value]);
const isFirst = computed(() => currentStep.value === 0);
const isLast = computed(() => currentStep.value === steps.length - 1);
const progress = computed(() => ((currentStep.value + 1) / steps.length) * 100);

function start() {
    if (localStorage.getItem('vyos_tour_completed') === 'true') return;
    active.value = true;
    currentStep.value = 0;
    nextTick(() => updateHighlight());
}

function forceStart() {
    active.value = true;
    currentStep.value = 0;
    nextTick(() => updateHighlight());
}

function next() {
    if (isLast.value) {
        finish();
    } else {
        currentStep.value++;
        nextTick(() => updateHighlight());
    }
}

function prev() {
    if (currentStep.value > 0) {
        currentStep.value--;
        nextTick(() => updateHighlight());
    }
}

function skip() {
    finish();
}

function finish() {
    active.value = false;
    localStorage.setItem('vyos_tour_completed', 'true');
    emit('complete');
}

function updateHighlight() {
    const selector = step.value?.selector;
    if (!selector) {
        highlightRect.value = null;
        return;
    }
    const el = document.querySelector(selector);
    if (el) {
        const rect = el.getBoundingClientRect();
        highlightRect.value = {
            top: rect.top - 4,
            left: rect.left - 4,
            width: rect.width + 8,
            height: rect.height + 8,
        };
        el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    } else {
        highlightRect.value = null;
    }
}

function tooltipPosition() {
    if (!highlightRect.value) {
        return { top: '50%', left: '50%', transform: 'translate(-50%, -50%)' };
    }
    const rect = highlightRect.value;
    const tooltipWidth = 360;
    const tooltipHeight = 200;

    // Position below or above the highlighted element
    let top = rect.top + rect.height + 16;
    let left = rect.left;

    // If tooltip would go below viewport, place above
    if (top + tooltipHeight > window.innerHeight) {
        top = rect.top - tooltipHeight - 16;
    }

    // Keep within horizontal bounds
    if (left + tooltipWidth > window.innerWidth) {
        left = window.innerWidth - tooltipWidth - 16;
    }
    if (left < 16) left = 16;

    return { top: top + 'px', left: left + 'px' };
}

onMounted(() => {
    start();
    window.addEventListener('resize', updateHighlight);
});

onUnmounted(() => {
    window.removeEventListener('resize', updateHighlight);
});

defineExpose({ forceStart });
</script>

<template>
    <Teleport to="body">
        <div v-if="active" class="fixed inset-0 z-[300]">
            <!-- Backdrop with hole -->
            <div class="fixed inset-0 bg-black/60 transition-opacity duration-300"></div>

            <!-- Highlight ring -->
            <div
                v-if="highlightRect"
                class="fixed rounded-lg ring-4 ring-primary-400 ring-offset-2 bg-transparent z-[301] transition-all duration-300 pointer-events-none"
                :style="{
                    top: highlightRect.top + 'px',
                    left: highlightRect.left + 'px',
                    width: highlightRect.width + 'px',
                    height: highlightRect.height + 'px',
                }"
            ></div>

            <!-- Tooltip -->
            <div
                class="fixed z-[302] w-[360px] max-w-[calc(100vw-32px)] bg-white dark:bg-gray-800 rounded-xl shadow-2xl border border-gray-200 dark:border-gray-700 p-5"
                :style="tooltipPosition()"
            >
                <!-- Progress bar -->
                <div class="w-full h-1 bg-gray-100 dark:bg-gray-700 rounded-full mb-4">
                    <div
                        class="h-full bg-primary-500 rounded-full transition-all duration-300"
                        :style="{ width: progress + '%' }"
                    ></div>
                </div>

                <!-- Step counter -->
                <div class="text-[10px] font-medium text-gray-400 dark:text-gray-500 uppercase tracking-wider mb-2">
                    Step {{ currentStep + 1 }} of {{ steps.length }}
                </div>

                <!-- Title & description -->
                <h3 class="text-lg font-semibold text-gray-900 dark:text-gray-100 mb-2">{{ step.title }}</h3>
                <p class="text-sm text-gray-600 dark:text-gray-400 mb-5">{{ step.description }}</p>

                <!-- Buttons -->
                <div class="flex items-center justify-between">
                    <button
                        @click="skip"
                        class="text-xs text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 transition-colors"
                    >
                        Skip tour
                    </button>
                    <div class="flex items-center gap-2">
                        <button
                            v-if="!isFirst"
                            @click="prev"
                            class="px-3 py-1.5 text-xs font-medium rounded-lg border border-gray-200 dark:border-gray-600 text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-700 transition-colors"
                        >
                            Back
                        </button>
                        <button
                            @click="next"
                            class="px-4 py-1.5 text-xs font-medium rounded-lg bg-primary-600 text-white hover:bg-primary-700 transition-colors"
                        >
                            {{ isLast ? 'Finish' : 'Next' }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>
</template>
