<script setup>
import { computed } from 'vue';
import { lookupVendor, getVendorCategory } from '../utils/macVendor.js';

const props = defineProps({
    mac: {
        type: String,
        default: '',
    },
});

const vendor = computed(() => {
    if (!props.mac) return null;
    return lookupVendor(props.mac);
});

const category = computed(() => {
    return getVendorCategory(vendor.value);
});

const badgeClasses = computed(() => {
    switch (category.value) {
        case 'virtualization':
            return 'bg-purple-100 text-purple-700';
        case 'network':
            return 'bg-blue-100 text-blue-700';
        case 'server':
            return 'bg-green-100 text-green-700';
        default:
            return 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-400';
    }
});
</script>

<template>
    <span
        v-if="vendor"
        class="inline-flex items-center text-xs font-medium rounded-full px-2 py-0.5"
        :class="badgeClasses"
    >{{ vendor }}</span>
</template>
